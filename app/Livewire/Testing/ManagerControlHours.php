<?php

namespace App\Livewire\Testing;

use App\Models\ManagerControlEmployeeLink;
use App\Models\User;
use App\Services\ManagerControl\ClockBalancer;
use App\Services\ManagerControl\ClockComparison;
use App\Services\ManagerControl\HoursSummary;
use App\Services\ManagerControl\ManagerControlException;
use App\Services\ManagerControl\ManagerControlRepository;
use App\Services\ManagerControl\ManagerControlWriter;
use App\Services\ManagerControl\NameMatcher;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Pruebas: horas laboradas del legacy ManagerControl, en modo ESTRICTAMENTE de solo lectura.
 * Solo Administrador. No escribe nada, ni en el legacy ni en la base del CRM.
 */
class ManagerControlHours extends Component
{
    public string $employeeId = '';

    public string $from;

    public string $to;

    public bool $loaded = false;

    public ?string $error = null;

    /** Cambia con cada error nuevo para que el aviso emergente vuelva a mostrarse aunque el texto sea el mismo. */
    public int $errorSeq = 0;

    // Periodo realmente consultado (el PDF y los encabezados usan este, no el que se está editando).
    public string $appliedFrom = '';

    public string $appliedTo = '';

    // El detalle por día tiene su propio periodo (independiente del de arriba), como en Mi productividad.
    public string $detailFrom;

    public string $detailTo;

    public string $appliedDetailFrom = '';

    public string $appliedDetailTo = '';

    public bool $detailLoaded = false;

    // Asignación usuario del CRM => colaborador de ManagerControl (id elegido en cada fila).
    public array $links = [];

    public ?string $linkNotice = null;

    public ?string $linkError = null;

    // Filtros del bloque de asignación: todos | assigned | unassigned, y búsqueda por nombre o correo.
    public string $linkFilter = 'all';

    public string $linkSearch = '';

    public int $linkPage = 1;

    private const LINKS_PER_PAGE = 5;

    // Sección visible: prepare | records | productivity | history | links (esta última solo para el administrador)
    public string $section = 'prepare';

    /** Personas del informe generado: en «Ver resultados» solo se muestran ellas. */
    #[Locked]
    public array $selectedEmployeeIds = [];

    // Captura (agregar / editar) de una actividad en ManagerControl. Solo funciona con la escritura habilitada.
    public bool $formOpen = false;

    public ?int $editingId = null;

    /** Cómo estaba el registro al abrir «Editar» (para no sobrescribir cambios hechos desde el escritorio). */
    #[Locked]
    public ?array $editingOriginal = null;

    public string $formDate = '';

    public string $formCustomer = '';

    public string $formActivity = '';

    // «Cuenta/Concepto» (sección): agrupa las actividades como en la app de escritorio; solo sirve para elegir y no se guarda en el registro.
    public string $formSection = '';

    /** Campos que el formulario llenó solo (cliente, cuenta y actividad que más usa): se ven en gris hasta que la persona los elige. */
    #[Locked]
    public array $formAuto = [];

    /** Días (Y-m-d) en que el colaborador ya tiene actividades: se pintan en verde en el calendario del formulario. */
    #[Locked]
    public array $formMarks = [];

    public string $formHours = '';

    public string $formDescription = '';

    /** Ventana emergente (error o confirmación) con el diseño del panel; nunca se falla en silencio. */
    #[Locked]
    public ?array $dialog = null;

    #[Locked]
    public ?int $deleteId = null;

    /** Metas (fecha => décimas de hora) del cuadre con el reloj checador que espera confirmación. */
    #[Locked]
    public ?array $balanceTargets = null;

    /** Cada error nuevo lleva su propio aviso (de 5 segundos), aunque el anterior siga a la vista. */
    #[Locked]
    public int $dialogSeq = 0;

    public ?string $writeNotice = null;

    public function mount(): void
    {
        $this->authorizeAccess();
        $this->section = $this->allowedSection((string) request()->query('section', 'prepare'));
        $this->to = $this->today();
        $this->from = Carbon::parse($this->to)->subDays(14)->toDateString(); // hoy y 14 días previos = 15 días
        $this->appliedFrom = $this->from;
        $this->appliedTo = $this->to;
        $this->detailFrom = $this->appliedDetailFrom = $this->from;
        $this->detailTo = $this->appliedDetailTo = $this->to;

        if (! $this->ownMode()) {
            // Todas las filas empiezan con valor ('' = sin asignar) para que el selector de cada fila pueda enlazarse.
            $this->links = User::query()->orderBy('name')->orderBy('last_name')->limit(300)->pluck('id')->mapWithKeys(fn ($id): array => [$id => ''])->all();
            foreach (ManagerControlEmployeeLink::query()->pluck('legacy_employee_id', 'user_id') as $userId => $legacyId) {
                $this->links[$userId] = (string) $legacyId;
            }

            $this->selectBusiestEmployee();
        }
    }

    /** Al entrar se elige a quien más registros tiene en el periodo y se cargan las dos tablas (sin pulsar nada). */
    private function selectBusiestEmployee(): void
    {
        try {
            $repository = app(ManagerControlRepository::class);
            $known = array_column($this->employees, 'id');
            foreach ($repository->topEmployeeIds($this->from, $this->to) as $id) {
                if (in_array($id, $known, true)) {
                    $this->employeeId = (string) $id;
                    $this->selectedEmployeeIds = [(int) $id];
                    $this->applyFilters();
                    $this->applyDetailFilters();

                    return;
                }
            }
        } catch (ManagerControlException $e) {
            $this->reportFailure($e);
        }
    }

    public function saveLink(int $userId): void
    {
        $this->authorizeAdminOnly();
        $this->linkNotice = $this->linkError = null;

        $legacyId = (string) ($this->links[$userId] ?? '');
        if (! ctype_digit($legacyId) || (int) $legacyId < 1) {
            $this->linkError = 'Elija un colaborador de ManagerControl para asignar.';

            return;
        }
        $user = User::query()->find($userId);
        if ($user === null) {
            $this->linkError = 'El usuario del CRM ya no existe.';

            return;
        }

        try {
            $employee = collect(app(ManagerControlRepository::class)->employees())->firstWhere('id', (int) $legacyId);
        } catch (ManagerControlException $e) {
            $this->reportFailure($e);

            return;
        }
        if ($employee === null) {
            $this->linkError = 'El colaborador elegido no existe en ManagerControl.';

            return;
        }
        ManagerControlEmployeeLink::query()->updateOrCreate(
            ['user_id' => $userId],
            ['legacy_employee_id' => $employee['id'], 'legacy_employee_name' => $employee['name']],
        );
        $this->links[$userId] = (string) $employee['id'];
    }

    /** Asigna de una vez a todos los usuarios sin colaborador su coincidencia de nombre (70 % o más y sin empate). Solo escribe en la base del CRM. */
    public function assignSuggested(): void
    {
        $this->authorizeAdminOnly();
        $this->linkNotice = $this->linkError = null;
        try {
            $employees = $this->employees;
        } catch (ManagerControlException $e) {
            $this->reportFailure($e);

            return;
        }
        [, , , $suggestions] = $this->linkRows($employees);
        $count = 0;
        foreach ($suggestions as $userId => $employee) {
            ManagerControlEmployeeLink::query()->updateOrCreate(['user_id' => $userId], ['legacy_employee_id' => $employee['id'], 'legacy_employee_name' => $employee['name']]);
            $this->links[$userId] = (string) $employee['id'];
            $count++;
        }
        $this->linkNotice = $count === 0
            ? 'No hay coincidencias de nombre para asignar.'
            : ($count === 1 ? 'Se asignó 1 usuario con su coincidencia de nombre.' : "Se asignaron {$count} usuarios con su coincidencia de nombre.");
    }

    public function showSection(string $section): void
    {
        $this->authorizeAccess();
        $this->section = $this->allowedSection($section);
    }

    public function updatedSection(): void
    {
        $this->section = $this->allowedSection($this->section);
    }

    private function allowedSection(string $section): string
    {
        // Becarios: «Informe» (periodo, registro por día y productividad en una sola vista) e «Historial de cambios».
        $sections = $this->ownMode() ? ['records', 'history'] : ['prepare', 'records', 'productivity', 'history', 'links'];

        return in_array($section, $sections, true) ? $section : 'records';
    }

    /** «Generar informe»: consulta el periodo elegido para las personas marcadas y abre los resultados. */
    public function generateReport(array $ids = []): void
    {
        $this->authorizeAccess();

        if (! $this->ownMode()) {
            $known = array_map('intval', array_column($this->employees, 'id'));
            $ids = array_values(array_intersect(array_unique(array_map('intval', $ids)), $known));
            if ($ids === []) {
                $this->error = 'Marca al menos a una persona antes de generar el informe.';
                $this->errorSeq++;

                return;
            }
            $this->selectedEmployeeIds = $ids;
            if (! in_array((int) $this->employeeId, $ids, true)) {
                $this->employeeId = (string) $ids[0];
            }
        }

        $this->detailFrom = $this->from;
        $this->detailTo = $this->to;
        $this->applyFilters();
        $this->applyDetailFilters();
        $this->section = 'records';
    }

    /** Altas, ediciones y bajas hechas desde el CRM (bitácora propia; ManagerControl no se consulta para esto). */
    private function historyRows(array $employees): array
    {
        $query = DB::table('managercontrol_audits')->orderByDesc('id')->limit(200);
        if ($this->ownMode()) {
            $query->where('legacy_employee_id', $this->employeeForQuery() ?? 0);
        }
        $audits = $query->get();
        $actors = User::query()->whereIn('id', $audits->pluck('user_id')->filter()->unique())->get(['id', 'name', 'last_name'])->keyBy('id');
        $names = array_column($employees, 'name', 'id');

        return $audits->map(function ($audit) use ($actors, $names): array {
            $data = (array) json_decode((string) $audit->payload, true);
            $actor = $actors->get($audit->user_id);

            return [
                'id' => (int) $audit->id,
                'when' => Carbon::parse($audit->created_at)->format('d/m/Y H:i'),
                'actor' => $actor ? trim($actor->name.' '.$actor->last_name) : '—',
                'action' => ['create' => 'Agregó', 'update' => 'Editó', 'delete' => 'Dio de baja'][$audit->action] ?? $audit->action,
                'employee' => $names[(int) $audit->legacy_employee_id] ?? ($this->ownMode() ? (string) $this->matchedName() : 'ID '.$audit->legacy_employee_id),
                'date' => isset($data['date']) ? Carbon::parse($data['date'])->format('d/m/Y') : '—',
                'hours' => isset($data['hours']) ? (string) $data['hours'] : '—',
                'description' => (string) ($data['description'] ?? '') ?: '—',
            ];
        })->all();
    }

    public function updatedLinkSearch(): void
    {
        $this->linkPage = 1;
    }

    public function setLinkPage(int $page): void
    {
        $this->authorizeAdminOnly();
        $this->linkPage = max(1, $page);
    }

    public function setLinkFilter(string $filter): void
    {
        $this->authorizeAdminOnly();
        $this->linkPage = 1;
        $this->linkFilter = in_array($filter, ['all', 'assigned', 'unassigned'], true) ? $filter : 'all';
    }

    public function removeLink(int $userId): void
    {
        $this->authorizeAdminOnly();
        $this->linkNotice = $this->linkError = null;

        ManagerControlEmployeeLink::query()->where('user_id', $userId)->delete();
        $this->links[$userId] = '';
    }

    private function authorizeAdminOnly(): void
    {
        abort_unless(! $this->ownMode() && Gate::allows('view-legacy-managercontrol'), 403);
    }

    /** @return list<array{id: int, name: string, email: string, role: string}> */
    private function linkUsers(): array
    {
        $rows = [];
        foreach (User::query()->with('role:id,role')->orderBy('name')->orderBy('last_name')->limit(300)->get(['id', 'name', 'last_name', 'email', 'role_id']) as $user) {
            $rows[] = ['id' => $user->id, 'name' => trim($user->name.' '.$user->last_name), 'email' => (string) $user->email, 'role' => (string) ($user->role?->role ?? '')];
        }

        return $rows;
    }

    private function suggestionCacheKey(): string
    {
        return 'managercontrol:link-suggestions';
    }

    /**
     * Coincidencia de nombre (70 % o más y sin empate). Se calculan una sola vez para todos los usuarios;
     * al asignar uno solo se filtra el resultado, sin repetir la comparación de todos los nombres.
     *
     * @param  list<array{id: int, name: string}>  $users
     * @param  array<int, string>  $saved
     * @param  list<array{id: int, name: string}>  $employees
     * @return array<int, array{id: int, name: string}>
     */
    private function linkSuggestions(array $users, array $saved, array $employees): array
    {
        $key = $this->suggestionCacheKey().':'.md5(json_encode([array_map(fn ($u) => [$u['id'], $u['name']], $users), array_map(fn ($e) => [$e['id'], $e['name']], $employees)]));

        $matches = Cache::remember($key, now()->addMinutes(5), function () use ($users, $employees): array {
            $matcher = new NameMatcher;
            $result = [];
            foreach ($users as $user) {
                $match = $matcher->bestMatch($user['name'], $employees);
                if ($match['status'] === 'match') {
                    $result[$user['id']] = ['id' => $match['employee']['id'], 'name' => $match['employee']['name']];
                }
            }

            return $result;
        });

        return array_filter($matches, fn (int $userId): bool => ! isset($saved[$userId]), ARRAY_FILTER_USE_KEY);
    }

    /** @return array{0: list<array<string, mixed>>, 1: array<int, string>, 2: array<string, int>, 3: array<int, array{id: int, name: string}>} */
    private function linkRows(array $employees): array
    {
        $saved = ManagerControlEmployeeLink::query()->pluck('legacy_employee_name', 'user_id')->all();
        $rows = $this->linkUsers();
        $suggestions = $employees === [] ? [] : $this->linkSuggestions($rows, $saved, $employees);

        $counts = ['all' => count($rows), 'assigned' => count(array_filter($rows, fn (array $r): bool => isset($saved[$r['id']])))];
        $counts['unassigned'] = $counts['all'] - $counts['assigned'];

        $needle = Str::lower(Str::ascii(trim($this->linkSearch)));
        $rows = array_values(array_filter($rows, function (array $row) use ($saved, $needle): bool {
            $isAssigned = isset($saved[$row['id']]);
            if (($this->linkFilter === 'assigned' && ! $isAssigned) || ($this->linkFilter === 'unassigned' && $isAssigned)) {
                return false;
            }

            return $needle === '' || str_contains(Str::lower(Str::ascii($row['name'].' '.$row['email'])), $needle);
        }));

        return [$rows, $saved, $counts, $suggestions];
    }

    protected function authorizeAccess(): void
    {
        abort_unless(Gate::allows('view-legacy-managercontrol'), 403);
    }

    protected function ownMode(): bool
    {
        return false;
    }

    protected function matchedName(): ?string
    {
        return null;
    }

    /** Colaborador de ManagerControl a consultar (null si no hay uno válido). */
    protected function employeeForQuery(): ?int
    {
        return ctype_digit($this->employeeId) && (int) $this->employeeId >= 1 ? (int) $this->employeeId : null;
    }

    /** Al elegir un colaborador se consultan solos el periodo de arriba y el del detalle (no hay que pulsar Consultar). */
    public function updatedEmployeeId(): void
    {
        if ($this->ownMode()) {
            return;
        }
        if ($this->employeeForQuery() === null) {
            $this->loaded = $this->detailLoaded = false;
            $this->error = null;

            return;
        }

        $this->detailFrom = $this->from;
        $this->detailTo = $this->to;
        $this->applyFilters();
        $this->applyDetailFilters();
    }

    /** ¿Se puede capturar para el colaborador que se está viendo? (escritura habilitada + permiso sobre ese colaborador) */
    protected function canWrite(): bool
    {
        $employeeId = $this->employeeForQuery();

        return $employeeId !== null
            && app(ManagerControlWriter::class)->enabled()
            && Gate::allows('edit-legacy-hours', $employeeId);
    }

    private function guardWrite(): ?int
    {
        $this->authorizeAccess();
        $employeeId = $this->employeeForQuery();
        if ($employeeId === null) {
            $this->fail('Falta elegir a la persona', 'Elige primero al colaborador para poder capturar su actividad.');

            return null;
        }
        abort_unless(Gate::allows('edit-legacy-hours', $employeeId), 403);
        if (! app(ManagerControlWriter::class)->enabled()) {
            $this->fail('ManagerControl está en solo lectura', 'La captura se activará cuando se den los permisos de escritura en ManagerControl.');

            return null;
        }

        return $employeeId;
    }

    public function openCreate(): void
    {
        $employeeId = $this->guardWrite();
        if ($employeeId === null) {
            return;
        }
        $this->editingId = null;
        $this->editingOriginal = null;
        $this->formDate = $this->today();
        $this->formCustomer = $this->formActivity = $this->formSection = $this->formHours = $this->formDescription = '';
        $this->dialog = null;
        $this->rememberLastCapture($employeeId);
        $this->formAuto = array_filter([
            'customer' => $this->formCustomer !== '',
            'section' => $this->formSection !== '',
            'activity' => $this->formActivity !== '',
        ]);
        $this->loadMarks($employeeId);
        $this->formOpen = true;
    }

    /** Deja elegidos el cliente, la cuenta y la actividad que más usa (la fecha, el tiempo y la descripción van en blanco). */
    private function rememberLastCapture(int $employeeId): void
    {
        try {
            $repository = app(ManagerControlRepository::class);
            $last = Cache::remember($this->auxiliaryCacheKey('last-capture', $employeeId), now()->addSeconds(30),
                fn (): ?array => $repository->mostUsedCapture($employeeId));
            if ($last === null) {
                return;
            }
            $customerKnown = in_array($last['customer_id'], array_column($repository->catalog('customers'), 'id'), true);
            $activity = collect($repository->catalog('activities'))->firstWhere('id', $last['activity_id']);
            if ($customerKnown) {
                $this->formCustomer = (string) $last['customer_id'];
            }
            if ($activity !== null) {
                $this->formActivity = (string) $activity['id'];
                $this->formSection = (string) ($activity['section_id'] ?? '');
            }
        } catch (ManagerControlException $e) {
            // Es solo una comodidad: si falla, el formulario abre vacío y el error real se mostrará al guardar.
            Log::warning('ManagerControl (última captura): '.$e->getMessage());
        }
    }

    private function loadMarks(int $employeeId): void
    {
        try {
            $from = Carbon::parse($this->today())->subDays(400)->toDateString();
            $to = Carbon::parse($this->today())->addDays(60)->toDateString();
            $this->formMarks = Cache::remember($this->auxiliaryCacheKey('activity-dates', $employeeId, $from, $to), now()->addSeconds(30),
                fn (): array => app(ManagerControlRepository::class)->activityDates($employeeId, $from, $to));
        } catch (ManagerControlException $e) {
            $this->formMarks = [];
            Log::warning('ManagerControl (días con actividad): '.$e->getMessage());
        }
    }

    public function updatedFormCustomer(): void
    {
        unset($this->formAuto['customer']);
    }

    /** Al elegir otra cuenta/concepto, la actividad elegida se limpia si ya no pertenece a ella. */
    public function updatedFormSection(): void
    {
        unset($this->formAuto['section']);
        if ($this->formSection === '' || $this->formActivity === '') {
            return;
        }
        $activity = collect($this->catalogSafe('activities'))->firstWhere('id', (int) $this->formActivity);
        if ($activity === null || (string) ($activity['section_id'] ?? '') !== $this->formSection) {
            $this->formActivity = '';
            unset($this->formAuto['activity']);
        }
    }

    /** Al elegir una actividad se ajusta su cuenta/concepto. */
    public function updatedFormActivity(): void
    {
        unset($this->formAuto['activity'], $this->formAuto['section']);
        $activity = collect($this->catalogSafe('activities'))->firstWhere('id', (int) $this->formActivity);
        if ($activity !== null) {
            $this->formSection = (string) ($activity['section_id'] ?? '');
        }
    }

    public function openEdit(int $recordId): void
    {
        $employeeId = $this->guardWrite();
        if ($employeeId === null) {
            return;
        }
        $row = collect($this->cachedHours($employeeId, $this->appliedDetailFrom, $this->appliedDetailTo))->firstWhere('id', $recordId);
        if ($row === null) {
            $this->fail('Registro no disponible', 'Ese registro ya no está en el periodo consultado. Vuelve a consultar la tabla.');

            return;
        }
        $this->editingId = $recordId;
        $this->editingOriginal = ['date' => $row['date'], 'customer_id' => $row['customer_id'], 'activity_id' => $row['activity_id'], 'hours' => $row['hours'], 'description_raw' => $row['description_raw'] ?? $row['description']];
        $this->formDate = $row['date'];
        $this->formCustomer = (string) $row['customer_id'];
        $this->formActivity = (string) $row['activity_id'];
        $this->formSection = (string) (collect($this->catalogSafe('activities'))->firstWhere('id', $row['activity_id'])['section_id'] ?? '');
        $this->formHours = rtrim(rtrim(number_format((float) $row['hours'], 2, '.', ''), '0'), '.');
        $this->formDescription = $row['description'];
        $this->dialog = null;
        $this->formAuto = [];
        $this->loadMarks($employeeId);
        $this->formOpen = true;
    }

    public function closeForm(): void
    {
        $this->formOpen = false;
        $this->dialog = null;
    }

    public function closeDialog(): void
    {
        $this->dialog = null;
        $this->deleteId = null;
        $this->balanceTargets = null;
    }

    /**
     * Cuadrar un día con el reloj checador (botón del globo del tiempo del día): muestra cómo quedaría cada actividad
     * antes de escribir nada.
     */
    public function askBalance(string $date): void
    {
        $employeeId = $this->guardWrite();
        if ($employeeId === null) {
            return;
        }
        $clockDay = $this->clockComparison($employeeId)['days'][$date] ?? null;
        if ($clockDay === null || $clockDay['review']) {
            $this->fail('No se puede cuadrar ese día', $clockDay === null
                ? 'El reloj checador no tiene marcas ese día.'
                : 'El reloj checador tiene un número impar de marcas ese día; primero hay que revisarlas.');

            return;
        }
        $this->openBalanceDialog([$date => ClockBalancer::dayTarget($clockDay['seconds'])], $employeeId, [$date => $clockDay['seconds']]);
    }

    /**
     * Cuadrar todo el periodo del detalle: cada día con marcas completas y actividades en ManagerControl. El redondeo se
     * arrastra de un día a otro para que el total del periodo en horas decimales sea el mismo que el del reloj checador.
     */
    public function askBalancePeriod(): void
    {
        $employeeId = $this->guardWrite();
        if ($employeeId === null) {
            return;
        }
        $clock = $this->clockComparison($employeeId);
        if ($clock['state'] !== 'ok') {
            $this->fail('No se puede cuadrar el periodo', 'No hay marcas del reloj checador para comparar con este colaborador.');

            return;
        }
        try {
            $mcDays = collect($this->cachedHours($employeeId, $this->appliedDetailFrom, $this->appliedDetailTo))->groupBy('date');
        } catch (ManagerControlException $e) {
            $this->fail('No se pudo leer ManagerControl', $e->getMessage());

            return;
        }
        $seconds = collect($clock['days'])
            ->filter(fn (array $day, string $date): bool => ! $day['review'] && $mcDays->has($date))
            ->map(fn (array $day): int => $day['seconds'])
            ->all();
        if ($seconds === []) {
            $this->fail('No hay días para cuadrar', 'En el periodo no hay días con marcas completas en el reloj checador y actividades en ManagerControl.');

            return;
        }
        $this->openBalanceDialog(ClockBalancer::periodTargets($seconds), $employeeId, $seconds);
    }

    /** @param array<string, int> $targets @param array<string, int> $clockSeconds */
    private function openBalanceDialog(array $targets, int $employeeId, array $clockSeconds): void
    {
        $balancer = app(ClockBalancer::class);
        $days = [];
        $problems = [];
        foreach ($targets as $date => $target) {
            $long = ucfirst(Carbon::parse($date)->locale('es')->translatedFormat('l, j \d\e F \d\e Y'));
            try {
                $rows = $balancer->preview($employeeId, $date, $target);
            } catch (ManagerControlException $e) {
                $problems[] = $long.': '.$e->getMessage();
                unset($targets[$date]);

                continue;
            }
            $before = round(array_sum(array_column($rows, 'from')), 1);
            $after = round(array_sum(array_column($rows, 'to')), 1);
            if (abs($before - $after) < 0.05) {
                unset($targets[$date]);

                continue;
            }
            $days[] = ['date' => $long, 'clock' => round($clockSeconds[$date] / 3600, 2), 'before' => $before, 'after' => $after, 'rows' => $rows];
        }

        if ($targets === []) {
            if ($problems !== []) {
                $this->fail('No se puede cuadrar', implode(' ', $problems));
            } else {
                $this->writeNotice = count($clockSeconds) === 1 ? 'Ese día ya cuadra con el reloj checador.' : 'El periodo ya cuadra con el reloj checador.';
            }

            return;
        }

        $this->balanceTargets = $targets;
        $this->dialog = [
            'kind' => 'balance',
            'title' => 'Cuadrar con el reloj checador',
            'subtitle' => 'Así quedarán las actividades en ManagerControl. Nada se guarda hasta que confirmes.',
            'days' => $days,
            'problems' => $problems,
            'totals' => [
                'clock' => round(array_sum(array_intersect_key($clockSeconds, $targets)) / 3600, 2),
                'before' => round(array_sum(array_column($days, 'before')), 1),
                'after' => round(array_sum(array_column($days, 'after')), 1),
            ],
        ];
    }

    public function confirmBalance(): void
    {
        $targets = $this->balanceTargets ?? [];
        $this->closeDialog();
        $employeeId = $this->guardWrite();
        if ($employeeId === null || $targets === []) {
            return;
        }
        $balancer = app(ClockBalancer::class);
        $done = 0;
        try {
            foreach ($targets as $date => $target) {
                $balancer->apply($employeeId, (string) $date, (int) $target, auth()->user());
                $done++;
            }
        } catch (ManagerControlException $e) {
            $this->forgetCachedHours($employeeId);
            $this->fail('No se pudo terminar de cuadrar', ($done > 0 ? "Se cuadraron {$done} de ".count($targets).' días. ' : '').$e->getMessage());
            Log::warning('ManagerControl (cuadrar con el reloj checador): '.$e->getMessage());

            return;
        }
        $this->forgetCachedHours($employeeId);
        $this->writeNotice = $done === 1 ? 'El día quedó cuadrado con el reloj checador.' : "Se cuadraron {$done} días con el reloj checador.";
    }

    private function fail(string $title, string $message): void
    {
        $this->dialogSeq++;
        $this->dialog = ['kind' => 'error', 'title' => $title, 'subtitle' => 'Revisa el dato e inténtalo de nuevo.', 'message' => $message];
    }

    public function saveRecord(): void
    {
        $employeeId = $this->guardWrite();
        if ($employeeId === null) {
            return;
        }
        $data = ['date' => $this->formDate, 'customer_id' => $this->formCustomer, 'activity_id' => $this->formActivity, 'hours' => $this->formHours, 'description' => $this->formDescription];
        try {
            $writer = app(ManagerControlWriter::class);
            $this->editingId === null
                ? $writer->create($employeeId, $data, auth()->user())
                : $writer->update($this->editingId, $employeeId, $data, auth()->user(), $this->editingOriginal);
        } catch (ManagerControlException $e) {
            // Se muestra en una ventana emergente; nunca falla en silencio.
            $this->fail('No se pudo guardar la actividad', $e->getMessage());
            Log::warning('ManagerControl (captura): '.$e->getMessage());

            return;
        }
        $this->writeNotice = $this->editingId === null ? 'Actividad agregada en ManagerControl.' : 'Actividad actualizada en ManagerControl.';
        $this->forgetCachedHours($employeeId);
        // La tabla muestra solo los encabezados de cada día: se despliega el día que se acaba de guardar para verlo.
        $this->dispatch('mc-day-open', date: $this->formDate);
        $this->formOpen = false;
        $this->editingId = null;
        $this->formMarks = [];
    }

    /** Pide confirmación (con el diseño del panel) antes de dar de baja una actividad. */
    public function askDelete(int $recordId): void
    {
        $employeeId = $this->guardWrite();
        if ($employeeId === null) {
            return;
        }
        $row = collect($this->cachedHours($employeeId, $this->appliedDetailFrom, $this->appliedDetailTo))->firstWhere('id', $recordId);
        if ($row === null) {
            $this->fail('Registro no disponible', 'Ese registro ya no está en el periodo consultado. Vuelve a consultar la tabla.');

            return;
        }
        $repository = app(ManagerControlRepository::class);
        try {
            $activity = collect($repository->catalog('activities'))->firstWhere('id', $row['activity_id']);
            $sectionName = collect($repository->catalog('sections'))->firstWhere('id', $activity['section_id'] ?? 0)['name'] ?? '';
        } catch (ManagerControlException) {
            $sectionName = '';
        }
        $this->deleteId = $recordId;
        // La ventana se ve como el formulario de la actividad, pero bloqueado: solo se puede dar de baja o cancelar.
        $minutes = (int) round($row['seconds'] / 60);
        $this->dialog = [
            'kind' => 'confirm',
            'title' => 'Dar de baja la actividad',
            'subtitle' => 'Dejará de contar en ManagerControl y en los reportes.',
            'fields' => [
                'date' => Carbon::parse($row['date'])->format('d/m/y'),
                'time' => rtrim(rtrim(number_format($minutes / 60, 2, '.', ''), '0'), '.'),
                'customer' => $row['customer'],
                'section' => $sectionName,
                'activity' => $row['activity'],
                'description' => $row['description'],
            ],
        ];
    }

    public function confirmDelete(): void
    {
        $recordId = $this->deleteId;
        $this->closeDialog();
        // Si se llegó desde «Editar», ese formulario se cierra: su actividad ya no existirá
        $this->formOpen = false;
        $employeeId = $this->guardWrite();
        if ($employeeId === null || $recordId === null) {
            return;
        }
        try {
            app(ManagerControlWriter::class)->delete($recordId, $employeeId, auth()->user());
            $this->forgetCachedHours($employeeId);
            $this->writeNotice = 'Actividad dada de baja en ManagerControl.';
        } catch (ManagerControlException $e) {
            $this->fail('No se pudo dar de baja la actividad', $e->getMessage());
            Log::warning('ManagerControl (baja): '.$e->getMessage());
        }
    }

    public function updatedDetailFrom(): void
    {
        $this->detailFrom = Carbon::hasFormat($this->detailFrom, 'Y-m-d') ? $this->detailFrom : Carbon::parse($this->detailTo)->subDays(14)->toDateString();
    }

    public function updatedDetailTo(): void
    {
        $this->detailTo = Carbon::hasFormat($this->detailTo, 'Y-m-d') ? $this->detailTo : $this->today();
    }

    public function applyDetailFilters(): void
    {
        $this->authorizeAccess();

        if ($this->detailFrom > $this->detailTo) {
            [$this->detailFrom, $this->detailTo] = [$this->detailTo, $this->detailFrom];
        }
        if ($this->employeeForQuery() === null) {
            $this->detailLoaded = false;
            $this->error = $this->ownMode() ? null : 'Seleccione un colaborador antes de consultar.';
            $this->errorSeq++;

            return;
        }

        $this->error = null;
        $this->appliedDetailFrom = $this->detailFrom;
        $this->appliedDetailTo = $this->detailTo;
        Cache::forget($this->hoursCacheKey($this->employeeForQuery(), $this->appliedDetailFrom, $this->appliedDetailTo));
        $this->detailLoaded = true;
    }

    public function updatedFrom(): void
    {
        $this->from = Carbon::hasFormat($this->from, 'Y-m-d') ? $this->from : Carbon::parse($this->to)->subDays(14)->toDateString();
    }

    public function updatedTo(): void
    {
        $this->to = Carbon::hasFormat($this->to, 'Y-m-d') ? $this->to : $this->today();
    }

    public function applyFilters(): void
    {
        $this->authorizeAccess();

        if ($this->from > $this->to) {
            [$this->from, $this->to] = [$this->to, $this->from];
        }
        if ($this->employeeForQuery() === null) {
            $this->loaded = false;
            $this->error = $this->ownMode() ? null : 'Seleccione un colaborador antes de consultar.';
            $this->errorSeq++;

            return;
        }

        $this->error = null;
        $this->appliedFrom = $this->from;
        $this->appliedTo = $this->to;
        Cache::forget($this->hoursCacheKey($this->employeeForQuery(), $this->appliedFrom, $this->appliedTo));
        $this->loaded = true;
    }

    #[Computed]
    public function employees(): array
    {
        try {
            return app(ManagerControlRepository::class)->employees();
        } catch (ManagerControlException $e) {
            $this->reportFailure($e);

            return [];
        }
    }

    private function hoursCacheKey(int $employeeId, string $from, string $to): string
    {
        return $this->auxiliaryCacheKey('hours', $employeeId, $from, $to);
    }

    private function auxiliaryCacheKey(string $kind, int $employeeId, string $from = '', string $to = ''): string
    {
        return 'managercontrol:ui-'.$kind.':'.hash('sha256', serialize([
            config('managercontrol.host'), config('managercontrol.database'), config('managercontrol.schema'),
            config('managercontrol.company_id'), config('managercontrol.exercise_id'), $employeeId, $from, $to,
        ]));
    }

    private function cachedHours(int $employeeId, string $from, string $to): array
    {
        return Cache::remember($this->hoursCacheKey($employeeId, $from, $to), now()->addSeconds(15),
            fn (): array => app(ManagerControlRepository::class)->workedHours($employeeId, $from, $to));
    }

    private function forgetCachedHours(int $employeeId): void
    {
        Cache::forget($this->hoursCacheKey($employeeId, $this->appliedFrom, $this->appliedTo));
        Cache::forget($this->hoursCacheKey($employeeId, $this->appliedDetailFrom, $this->appliedDetailTo));
        Cache::forget($this->auxiliaryCacheKey('last-capture', $employeeId));
        Cache::forget($this->auxiliaryCacheKey('activity-dates', $employeeId,
            Carbon::parse($this->today())->subDays(400)->toDateString(), Carbon::parse($this->today())->addDays(60)->toDateString()));
    }

    public function render()
    {
        $summary = HoursSummary::fromRows([]);
        $detail = HoursSummary::fromRows([]);
        $employeeId = $this->employeeForQuery();
        try {
            if ($employeeId !== null && $this->loaded) {
                $summary = HoursSummary::fromRows($this->cachedHours($employeeId, $this->appliedFrom, $this->appliedTo));
            }
            if ($employeeId !== null && $this->detailLoaded) {
                $samePeriod = $this->loaded && $this->appliedFrom === $this->appliedDetailFrom && $this->appliedTo === $this->appliedDetailTo;
                $detail = $samePeriod
                    ? $summary
                    : HoursSummary::fromRows($this->cachedHours($employeeId, $this->appliedDetailFrom, $this->appliedDetailTo));
            }
        } catch (ManagerControlException $e) {
            $this->reportFailure($e);
            $this->loaded = $this->detailLoaded = false;
        }

        $employees = $this->ownMode() ? [] : $this->employees;
        // La lista de usuarios solo se arma cuando se está viendo: con cientos de cuentas hacía lenta toda la pantalla
        [$linkRows, , $linkCounts, $linkSuggestions] = $this->ownMode() || $this->section !== 'links'
            ? [[], [], ['all' => 0, 'assigned' => 0, 'unassigned' => 0], []]
            : $this->linkRows($employees);
        $linkLastPage = max(1, (int) ceil(count($linkRows) / self::LINKS_PER_PAGE));
        $linkCurrentPage = max(1, min($this->linkPage, $linkLastPage));

        return view('livewire.testing.managercontrol-hours', [
            'linkPageRows' => array_slice($linkRows, ($linkCurrentPage - 1) * self::LINKS_PER_PAGE, self::LINKS_PER_PAGE),
            'linkLastPage' => $linkLastPage,
            'linkCurrentPage' => $linkCurrentPage,
            'linkCounts' => $linkCounts,
            'linkSuggestions' => $linkSuggestions,
            'historyRows' => $this->section === 'history' ? $this->historyRows($employees) : [],
            'summary' => $summary,
            'detail' => $detail,
            'employees' => $employees,
            'ownMode' => $this->ownMode(),
            'matchedName' => $this->matchedName(),
            'pdfRoute' => $this->ownMode() ? 'testing.own-hours.pdf' : 'testing.managercontrol.pdf',
            'pdfExtra' => $this->ownMode() ? [] : ['employee' => $this->employeeId],
            'canWrite' => $this->canWrite(),
            'writeEnabled' => app(ManagerControlWriter::class)->enabled(),
            'formCustomers' => $this->formOpen ? $this->catalogSafe('customers') : [],
            'formActivities' => $this->formOpen ? $this->activitiesForForm() : [],
            'formSections' => $this->formOpen ? $this->sectionsForForm() : [],
            'clock' => $this->clockComparison($employeeId),
        ])->layout('layouts.app');
    }

    /**
     * Tiempo del reloj checador por día en el periodo del detalle, para el globo informativo que lo compara con ManagerControl.
     * Si falla la lectura, el globo lo dice (nunca se queda en silencio).
     *
     * @return array{state: string, days: array<string, array{seconds: int, review: bool, marks: int}>}
     */
    private function clockComparison(?int $employeeId): array
    {
        if ($employeeId === null || ! $this->detailLoaded) {
            return ['state' => 'ok', 'days' => []];
        }
        try {
            $service = app(ClockComparison::class);
            $user = $this->ownMode() ? auth()->user() : $service->userForLegacyEmployee($employeeId);

            // Con estimate, un día con chequeos impares se compara con el chequeo que falta pronosticado (como en Reloj Checador)
            return $service->days($user, $this->appliedDetailFrom, $this->appliedDetailTo, true);
        } catch (\Throwable $e) {
            Log::warning('ManagerControl (reloj checador): '.$e->getMessage());

            return ['state' => 'error', 'days' => []];
        }
    }

    /** Actividades de la cuenta/concepto elegida (todas si aún no se elige cuenta). */
    private function activitiesForForm(): array
    {
        $all = $this->catalogSafe('activities');
        if ($this->formSection === '') {
            return $all;
        }

        return array_values(array_filter($all, fn (array $activity): bool => (string) ($activity['section_id'] ?? '') === $this->formSection));
    }

    /** Cuentas/conceptos que tienen actividades. */
    private function sectionsForForm(): array
    {
        $withActivities = array_unique(array_column($this->catalogSafe('activities'), 'section_id'));

        return array_values(array_filter($this->catalogSafe('sections'), fn (array $section): bool => in_array($section['id'], $withActivities, true)));
    }

    // Nunca se silencia un error: se muestra al administrador y se registra sin datos sensibles.
    /** @return list<array{id: int, name: string, section_id?: int}> */
    private function catalogSafe(string $key): array
    {
        try {
            return app(ManagerControlRepository::class)->catalog($key);
        } catch (ManagerControlException $e) {
            $this->fail('No se pudo leer ManagerControl', $e->getMessage());

            return [];
        }
    }

    protected function reportFailure(ManagerControlException $e): void
    {
        $this->error = $e->getMessage();
        $this->errorSeq++;
        Log::warning('ManagerControl (solo lectura): '.$e->getMessage());
    }

    private function today(): string
    {
        $timezone = (string) config('app.timezone', 'America/Mexico_City');

        return Carbon::now($timezone === 'UTC' ? 'America/Mexico_City' : $timezone)->toDateString();
    }
}
