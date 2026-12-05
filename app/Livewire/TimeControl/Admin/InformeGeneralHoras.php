<?php

namespace App\Livewire\TimeControl\Admin;

use App\Models\Customer;
use App\Models\SubService;
use App\Models\User;
use App\Models\TimeEntry;
use App\Models\TimeEntryAudit;
use App\Services\Reports\ReportData;
use App\Services\Reports\ReportExportManager;
use App\Services\Reports\ReportSection;
use App\Services\TimeControl\TimeReportService;
use App\Services\TimeControl\TimerService;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;
use Symfony\Component\HttpFoundation\StreamedResponse;

class InformeGeneralHoras extends Component
{
    public string $from;

    public string $to;

    public ?int $userId = null;

    public string $searchCollaborator = '';

    /** Estado aislado del nuevo informe consolidado. */
    public string $activeReportTab = 'group';

    /** Pestaña visible: prepare (preparar), results (resultados), online (en línea) o history (historial). */
    public string $reportSection = 'prepare';

    private const SECTIONS = ['prepare', 'results', 'online', 'history'];

    /** @var list<array<string, mixed>> Correcciones de horario, de la más reciente a la más antigua. */
    public array $changeHistory = [];

    public bool $changeHistoryLoaded = false;

    public bool $changeHistoryIsExample = false;

    /** Cambia en cada intento fallido para que el aviso vuelva a aparecer aunque el texto sea el mismo. */
    public int $errorToastVersion = 0;

    /** @var list<int> */
    public array $selectedCollaboratorIds = [];

    /** @var list<int> Colaboradores de la última consulta grupal confirmada. */
    public array $reportedCollaboratorIds = [];

    public bool $groupReportIsCurrent = false;

    public int $groupReportVersion = 0;

    public ?string $lastReportGeneratedAt = null;

    public ?int $activeResultUserId = null;

    public bool $showResultExamples = true;

    /**
     * Directorio liviano para el selector grupal. Se hidrata una vez al montar
     * el componente y se usa en memoria durante los cambios de casillas.
     *
     * @var list<array<string, mixed>>
     */
    public array $groupCollaboratorDirectory = [];

    // 🆕 Propiedades añadidas para el control de Modificaciones y Bonos
    public bool $showModal = false;
    public ?int $selectedUserId = null;
    public string $selectedUserName = '';
    public string $entryDate;
    public $totalHours = 0;
    public $dailyBonus = 0;
    public string $bonusReason = '';

    /** Persona cuyo panel de actividades está abierto en «Preparar informe». */
    #[Locked]
    public ?int $panelUserId = null;

    /** Actividad elegida en la tabla: mientras la haya, el panel muestra solo esa. */
    #[Locked]
    public ?int $panelEntryId = null;

    /** Pestaña del panel de la persona: edit (editar), add (agregar), delete (eliminar) o pause (pausar, solo en curso). */
    public string $panelTab = 'edit';

    private const PANEL_TABS = ['edit', 'add', 'delete', 'pause'];

    public string $pauseTime = '';

    public string $pauseReason = '';

    public string $addDate = '';

    public ?int $addCustomerId = null;

    public ?int $addSubServiceId = null;

    /** @var list<array{key:string, start:string, end:string}> Intervalos de la actividad que se va a agregar. */
    public array $addIntervals = [];

    public string $addReason = '';

    /** @var list<int|string> Actividades marcadas para eliminar. */
    public array $deleteActivityIds = [];

    public string $deleteReason = '';

    public bool $showActivityEditModal = false;

    /** En el panel solo se ve el intervalo más reciente; los anteriores, cuando se piden. */
    public bool $showAllIntervals = false;

    public ?int $editingActivityId = null;

    public string $editingActivityName = '';

    /** @var list<array{key:string, id:int, start:string, end:string, open:bool, day:string}> Intervalos de la actividad que se edita (id 0: recién agregado). */
    public array $activityIntervals = [];

    /** @var list<int> Intervalos que tenía la actividad al abrirla. */
    #[Locked]
    public array $editingIntervalIds = [];

    public string $editDate = '';

    public $editCustomerId = null;

    public $editSubServiceId = null;

    public string $activityCorrectionComment = '';

    /** La actividad que se edita sigue corriendo: su intervalo abierto no tiene hora de fin. */
    #[Locked]
    public bool $editingRunning = false;

    public function mount(): void
    {
        abort_unless(Gate::allows('view-time-admin'), 403);
        // Rango predeterminado de fechas
        $this->from = Carbon::now($this->moduleTimezone())->subDays(15)->toDateString();
        $this->to = $this->localToday();
        $this->activeReportTab = 'group';
        $section = (string) request()->query('section', 'prepare');
        $this->reportSection = in_array($section, self::SECTIONS, true) ? $section : 'prepare';
        $this->groupCollaboratorDirectory = $this->groupCollaborators()->map(fn (User $user) => [
            'id' => $user->id,
            'name' => trim($user->name.' '.($user->last_name ?? '')),
            'avatar' => $user->avatarUrl(),
            'employee_id' => $user->employee_id,
            'area_id' => $user->activeOrganizationalProfile?->physical_area_id,
            'area_name' => $user->activeOrganizationalProfile?->physicalArea?->name ?? 'Sin área asignada',
            'position_id' => $user->activeOrganizationalProfile?->job_position_id,
            'position_name' => $user->activeOrganizationalProfile?->jobPosition?->name ?? 'Sin puesto asignado',
            'superiors' => $user->superiors->map(fn (User $superior) => [
                'id' => $superior->id,
                'name' => trim($superior->name.' '.($superior->last_name ?? '')),
            ])->values()->all(),
        ])->all();

        // Entra marcada la primera persona de la lista (como en el Reloj Checador); se puede quitar
        $first = collect($this->groupCollaboratorDirectory)->first();

        if ($first !== null) {
            $defaultIds = [(int) $first['id']];
            $this->selectedCollaboratorIds = $defaultIds;
            $this->reportedCollaboratorIds = $defaultIds;
            $this->activeResultUserId = $defaultIds[0];
            $this->groupReportIsCurrent = true;
            $this->groupReportVersion = 1;
            $this->lastReportGeneratedAt = Carbon::now($this->moduleTimezone())->format('d/m/Y H:i');
        }

        if ($this->reportSection === 'history') {
            $this->loadChangeHistory();
        }
    }

    public function selectCollaborator(int $id, string $fullName): void
    {
        $this->userId = $id;
        $this->searchCollaborator = $fullName;
    }

    public function clearCollaborator(): void
    {
        $this->reset(['userId', 'searchCollaborator']);
    }

    public function showIndividualReport(): void
    {
        $this->activeReportTab = 'individual';
    }

    public function showGroupReport(): void
    {
        $this->activeReportTab = 'group';
    }

    public function showPreparationSection(): void
    {
        $this->reportSection = 'prepare';
    }

    /**
     * Abre «Ver resultados». Si llega la selección de la pantalla y ya no coincide con el último informe,
     * se genera de nuevo (sin nadie marcado se queda donde está y avisa).
     *
     * @param  list<int|string>|null  $collaboratorIds
     */
    public function showResultsSection(?array $collaboratorIds = null): void
    {
        if ($collaboratorIds !== null) {
            $wanted = collect($collaboratorIds)->map(fn ($id) => (int) $id)->unique()->sort()->values()->all();
            $reported = collect($this->reportedCollaboratorIds)->map(fn ($id) => (int) $id)->sort()->values()->all();

            if (! $this->groupReportIsCurrent || $wanted === [] || $wanted !== $reported) {
                $this->generateGroupReport($collaboratorIds);

                return;
            }
        }

        $this->reportSection = 'results';
    }

    public function showOnlineSection(): void
    {
        $this->reportSection = 'online';
    }

    public function showHistorySection(): void
    {
        abort_unless(Gate::allows('view-time-admin'), 403);

        $this->loadChangeHistory();
        $this->reportSection = 'history';
    }

    public function exportChangeHistory(ReportExportManager $exporter, ?string $person = null): StreamedResponse
    {
        abort_unless(Gate::allows('view-time-admin'), 403);

        $this->loadChangeHistory();
        $changes = $person === null
            ? $this->changeHistory
            : array_values(array_filter($this->changeHistory, fn (array $change): bool => $change['person'] === $person));

        return $this->downloadChanges($exporter, $changes);
    }

    /** Descarga solo los cambios que la tabla muestra con la persona, el filtro y la búsqueda actuales (por su posición). */
    public function exportFilteredChangeHistory(ReportExportManager $exporter, array $indexes = []): StreamedResponse
    {
        abort_unless(Gate::allows('view-time-admin'), 403);

        $this->loadChangeHistory();

        return $this->downloadChanges($exporter, array_values(array_intersect_key(
            $this->changeHistory,
            array_flip(array_filter($indexes, 'is_int')),
        )));
    }

    public function selectResultUser(int $userId): void
    {
        abort_unless(in_array($userId, array_map('intval', $this->reportedCollaboratorIds), true), 404);

        $this->activeResultUserId = $userId;
    }

    public function selectAllCollaborators(): void
    {
        $this->selectedCollaboratorIds = $this->groupDirectory()->pluck('id')->map(fn ($id) => (int) $id)->all();
        $this->groupReportIsCurrent = false;
    }

    public function clearGroupSelection(): void
    {
        $this->selectedCollaboratorIds = [];
        $this->groupReportIsCurrent = false;
    }

    /**
     * Confirma una instantánea explícita del selector para el reporte.
     * Los IDs pueden venir directamente del estado local del selector para
     * evitar depender de la hidratación diferida de cientos de checkboxes.
     *
     * @param  list<int|string>|null  $collaboratorIds
     */
    public function generateGroupReport(?array $collaboratorIds = null, ?string $from = null, ?string $to = null): void
    {
        if ($from !== null) {
            $this->from = $from;
        }

        if ($to !== null) {
            $this->to = $to;
        }

        if ($collaboratorIds !== null) {
            $allowedIds = $this->groupDirectory()->pluck('id')->map(fn ($id) => (int) $id)->all();
            $this->selectedCollaboratorIds = array_values(array_intersect(
                array_values(array_unique(array_filter(array_map('intval', $collaboratorIds)))),
                $allowedIds,
            ));
        }

        $this->groupReportIsCurrent = false;
        $this->reportedCollaboratorIds = [];
        $this->resetErrorBag();
        $this->errorToastVersion++;

        $this->validatePeriod();

        $this->reportedCollaboratorIds = array_values(array_unique(array_map('intval', $this->selectedCollaboratorIds)));

        if ($this->reportedCollaboratorIds === []) {
            $this->addError('selectedCollaboratorIds', 'Selecciona al menos un colaborador para generar el informe.');
            return;
        }

        $this->groupReportVersion++;
        $this->groupReportIsCurrent = true;
        $this->showResultExamples = false;
        $this->activeResultUserId = in_array((int) $this->activeResultUserId, $this->reportedCollaboratorIds, true)
            ? $this->activeResultUserId
            : ($this->reportedCollaboratorIds[0] ?? null);
        $this->lastReportGeneratedAt = Carbon::now($this->moduleTimezone())->format('d/m/Y H:i');
        $this->reportSection = 'results';
    }

    public function selectCollaboratorsByArea(int|string $areaId): void
    {
        $areaId = (int) $areaId;
        if ($areaId <= 0) {
            return;
        }

        $this->addToGroupSelection($this->groupDirectory()
            ->where('area_id', $areaId)->pluck('id')->all());
    }

    public function toggleCollaboratorsByArea(int|string $areaId, bool|string $selected): void
    {
        $areaId = (int) $areaId;
        if ($areaId <= 0) {
            return;
        }

        $areaUserIds = $this->groupDirectory()->where('area_id', $areaId)
            ->pluck('id')->map(fn ($id) => (int) $id)->all();
        $selected = filter_var($selected, FILTER_VALIDATE_BOOLEAN);

        $this->selectedCollaboratorIds = $selected
            ? array_values(array_unique(array_merge($this->selectedCollaboratorIds, $areaUserIds)))
            : array_values(array_diff(array_map('intval', $this->selectedCollaboratorIds), $areaUserIds));
        $this->groupReportIsCurrent = false;
    }

    public function selectCollaboratorsByPosition(int|string $positionId): void
    {
        $positionId = (int) $positionId;
        if ($positionId <= 0) {
            return;
        }

        $this->addToGroupSelection($this->groupDirectory()
            ->where('position_id', $positionId)->pluck('id')->all());
    }

    public function selectCollaboratorsBySuperior(int|string $superiorId): void
    {
        $superiorId = (int) $superiorId;
        if ($superiorId <= 0) {
            return;
        }

        $this->addToGroupSelection($this->groupDirectory()
            ->filter(fn (array $user) => collect($user['superiors'])->contains('id', $superiorId))->pluck('id')->all());
    }

    // 🆕 Abre el modal de ajuste cargando o sugiriendo datos iniciales
    public function openAdjustModal(int $userId): void
    {
        abort_unless(Gate::allows('view-time-admin'), 403);

        $user = User::findOrFail($userId);
        $this->selectedUserId = $user->id;
        $this->selectedUserName = $user->name . ' ' . $user->last_name;
        
        $this->entryDate = $this->localToday();
        $this->totalHours = 8.00; 
        $this->dailyBonus = 0.00;
        $this->bonusReason = '';

        $this->showModal = true;
    }

    // 🆕 Guarda la corrección, horas manuales y bonos en la base de datos
    public function saveAdjustment(): void
    {
        abort_unless(Gate::allows('view-time-admin'), 403);

        $this->validate([
            'selectedUserId' => 'required|exists:users,id',
            'entryDate' => 'required|date',
            'totalHours' => 'required|numeric|min:0|max:24',
            'dailyBonus' => 'required|numeric|min:0',
            'bonusReason' => 'nullable|required_if:dailyBonus,>,0|string|max:255',
        ], [
            'bonusReason.required_if' => 'Debe especificar el motivo del bono asignado.',
        ]);

        try {
            DB::transaction(function () {
                TimeEntry::updateOrCreate(
                    [
                        'user_id' => $this->selectedUserId,
                        'date' => $this->entryDate,
                    ],
                    [
                        'total_hours' => $this->totalHours,
                        'bonus' => $this->dailyBonus,
                        'bonus_reason' => $this->bonusReason,
                    ]
                );
            });

            session()->flash('success', 'Ajuste operativo y bonificación aplicados correctamente.');
            $this->showModal = false;
        } catch (\Exception $e) {
            report($e);
            session()->flash('error', 'Error al procesar el ajuste: ' . $e->getMessage());
        }
    }

    /** Abre el panel lateral con las actividades de una persona en el periodo elegido (marcar su casilla va aparte). */
    public function openPersonPanel(int $userId): void
    {
        abort_unless(Gate::allows('view-time-admin'), 403);
        abort_unless($this->groupDirectory()->contains('id', $userId), 404);

        $this->resetErrorBag();
        $this->errorToastVersion++;
        $this->validatePeriod();

        $this->resetPanelForms();
        $this->closeActivityEditModal();
        $this->panelEntryId = null;
        $this->panelUserId = $userId;
        $this->panelTab = 'edit';
    }

    public function closePersonPanel(): void
    {
        $this->closeActivityEditModal();
        $this->resetPanelForms();
        $this->reset(['panelUserId', 'panelEntryId', 'panelTab']);
    }

    public function showPanelTab(string $tab): void
    {
        abort_unless($this->panelUserId !== null && in_array($tab, self::PANEL_TABS, true), 404);
        abort_unless($tab === 'edit' || Gate::allows('correct-time-tracking'), 403);
        abort_unless($tab !== 'pause' || $this->panelIsLive(), 404);

        // La actividad que se estaba editando sigue siendo la elegida al cambiar de pestaña, y su formulario se
        // conserva (con lo que ya se hubiera cambiado) para cuando se vuelva a «Editar»
        if ($this->showActivityEditModal) {
            $this->panelEntryId = $this->editingActivityId;
        }

        $this->resetErrorBag();
        $this->showAllIntervals = false;
        $this->panelTab = $tab;

        // Con una actividad elegida, «Editar» muestra de una vez todos sus datos
        if ($tab === 'edit' && ! $this->showActivityEditModal && $this->panelEntryId !== null && Gate::allows('correct-time-tracking')) {
            if ($this->panelEntryId < 0 || TimeEntry::query()->whereKey($this->panelEntryId)->exists()) {
                $this->openActivityEditModal($this->panelEntryId);
            } else {
                $this->panelEntryId = null;
                $this->addError('activityEdit', 'Esa actividad ya no existe.');
            }
        }

        if ($tab === 'delete' && $this->panelEntryId !== null) {
            $this->deleteActivityIds = [(string) $this->panelEntryId];
        }

        if ($tab === 'add' && $this->addDate === '') {
            $this->addDate = min($this->to, $this->localToday());
        }

        if ($tab === 'add' && $this->addIntervals === []) {
            $this->addNewInterval();
        }

        if ($tab === 'pause' && $this->pauseTime === '') {
            $this->pauseTime = TimeEntry::moduleNowAsStored()->format('H:i:s');
        }
    }

    /** Desde «Actividades en línea»: abre el panel de la persona con la actividad que está corriendo. */
    #[On('open-running-activity')]
    public function openRunningActivity(int $entryId, string $tab = 'edit'): void
    {
        abort_unless(Gate::allows('correct-time-tracking'), 403);
        abort_unless(in_array($tab, ['edit', 'delete', 'pause'], true), 404);

        $this->resetErrorBag();
        $this->errorToastVersion++;

        if ($entryId < 0) {
            abort_unless(ActiveTimers::demoTimer($entryId) !== null, 404);
            $userId = $entryId;
        } else {
            $entry = TimeEntry::query()
                ->whereKey($entryId)
                ->whereHas('intervals', fn ($intervals) => $intervals->whereNull('ended_at'))
                ->first();

            if (! $entry) {
                $this->addError('activityEdit', 'Esa actividad ya se detuvo; la lista se actualiza en un momento.');
                $this->dispatch('active-timers-changed');

                return;
            }

            $userId = (int) $entry->user_id;
        }

        $this->closeActivityEditModal();
        $this->resetPanelForms();
        $this->panelUserId = $userId;
        $this->panelEntryId = $entryId;
        $this->panelTab = 'edit';

        if ($tab === 'edit') {
            $this->openActivityEditModal($entryId);
        } else {
            $this->showPanelTab($tab);
        }
    }

    /** Cierra el cronómetro que alguien dejó corriendo, a la hora en que de verdad terminó. */
    public function pauseRunningActivity(TimerService $timer): void
    {
        abort_unless(Gate::allows('correct-time-tracking') && $this->panelEntryId !== null, 403);

        $this->resetErrorBag();
        $this->errorToastVersion++;
        $this->pauseReason = trim($this->pauseReason);
        $this->pauseTime = $this->withSeconds($this->pauseTime);

        $this->validate([
            'pauseTime' => ['required', 'date_format:H:i:s'],
            'pauseReason' => ['required', 'string', 'min:5', 'max:500'],
        ], [
            'pauseTime.required' => 'Escribe la hora en que se detuvo.',
            'pauseTime.date_format' => 'La hora no es válida.',
            'pauseReason.required' => 'Escribe el motivo.',
            'pauseReason.min' => 'El motivo debe tener al menos 5 caracteres.',
            'pauseReason.max' => 'El motivo no puede pasar de 500 caracteres.',
        ]);

        $entry = $this->editableReportedEntry($this->panelEntryId);
        $open = $entry->intervals->whereNull('ended_at')->sortByDesc('id')->first();

        if (! $open || (int) $entry->status !== TimeEntry::STATUS_IN_PROGRESS) {
            $this->addError('pauseTime', 'La actividad ya no está en curso.');

            return;
        }

        $start = $open->started_at->format('Y-m-d H:i:s');
        $end = $open->started_at->format('Y-m-d').' '.$this->pauseTime;

        if ($end <= $start) {
            $this->addError('pauseTime', 'La hora debe ser posterior a las '.substr($start, 11).', cuando empezó a correr.');

            return;
        }

        if ($end > TimeEntry::moduleNowAsStored()->format('Y-m-d H:i:s')) {
            $this->addError('pauseTime', 'Esa hora todavía no llega.');

            return;
        }

        DB::transaction(function () use ($timer, $entry, $end): void {
            $old = $this->activitySnapshot($entry);
            $timer->pauseAt($entry, \Illuminate\Support\Carbon::parse($end, (string) config('time-control.timezone', 'America/Mexico_City')));

            $entry->audits()->create([
                'admin_id' => auth()->id(),
                'old_values' => $old,
                'new_values' => $this->activitySnapshot($entry->fresh('intervals')),
                'reason' => $this->pauseReason,
            ]);
        });

        $time = substr($end, 11, 5);
        $this->closePersonPanel();
        $this->finishPanelChange('El cronómetro se pausó a las '.$time.'.');
    }

    private function panelIsLive(): bool
    {
        if ($this->panelEntryId === null) {
            return false;
        }

        return $this->panelEntryId < 0 || TimeEntry::query()
            ->whereKey($this->panelEntryId)
            ->whereHas('intervals', fn ($intervals) => $intervals->whereNull('ended_at'))
            ->exists();
    }

    /** Quita la actividad elegida y vuelve a mostrar todas las del periodo. */
    public function showAllActivities(): void
    {
        $this->closeActivityEditModal();
        $this->panelEntryId = null;
        $this->deleteActivityIds = [];
        $this->panelTab = $this->panelTab === 'pause' ? 'edit' : $this->panelTab;
        $this->resetErrorBag();
    }

    /** «Agregar actividad» en «Ver resultados»: abre el panel de la persona directamente en la pestaña Agregar. */
    public function openPersonAdd(int $userId): void
    {
        abort_unless(Gate::allows('correct-time-tracking'), 403);

        $this->openPersonPanel($userId);
        $this->showPanelTab('add');
    }

    /** El bote de basura de una actividad: abre «Eliminar» con ella marcada; falta el motivo y confirmar. */
    public function openActivityDelete(int $entryId): void
    {
        abort_unless(Gate::allows('correct-time-tracking'), 403);

        $this->resetErrorBag();
        $this->errorToastVersion++;

        $entry = $this->editableReportedEntry($entryId);

        $this->closeActivityEditModal();
        $this->resetPanelForms();
        $this->panelUserId = (int) $entry->user_id;
        $this->panelEntryId = (int) $entry->id;
        $this->panelTab = 'delete';
        $this->deleteActivityIds = [(string) $entry->id];
    }

    /** El botón principal del panel: guarda, agrega o elimina según la pestaña abierta. */
    public function submitPanel(): void
    {
        if ($this->panelUserId !== null && $this->panelUserId < 0) {
            $this->resetErrorBag();
            $this->addError('panelDemo', 'Es una persona de ejemplo: aquí no se guarda ni se elimina nada.');
        } elseif ($this->showActivityEditModal && $this->panelTab === 'edit') {
            $this->saveActivityTimes();
        } elseif ($this->panelTab === 'add') {
            $this->addActivity();
        } elseif ($this->panelTab === 'delete') {
            $this->deleteActivities();
        } elseif ($this->panelTab === 'pause') {
            $this->pauseRunningActivity(app(TimerService::class));
        }
    }

    /** Otro intervalo en la actividad que se va a agregar. */
    public function addNewInterval(): void
    {
        abort_unless(Gate::allows('correct-time-tracking'), 403);

        $this->addIntervals[] = ['key' => Str::random(8), 'start' => '', 'end' => ''];
    }

    public function removeNewInterval(int $index): void
    {
        abort_unless(Gate::allows('correct-time-tracking'), 403);

        if (count($this->addIntervals) > 1 && isset($this->addIntervals[$index])) {
            array_splice($this->addIntervals, $index, 1);
            $this->resetErrorBag();
        }
    }

    /** Otro intervalo en la actividad que se está editando; se guarda hasta presionar Guardar. */
    public function addActivityInterval(): void
    {
        abort_unless(Gate::allows('correct-time-tracking') && $this->showActivityEditModal, 403);

        $this->showAllIntervals = true;
        $this->activityIntervals[] = ['key' => 'n'.Str::random(8), 'id' => 0, 'start' => '', 'end' => '', 'open' => false,
            // La fecha solo se escribe cuando los demás intervalos también la llevan (actividad de varios días)
            'day' => collect($this->activityIntervals)->contains(fn ($row): bool => ($row['day'] ?? '') !== '') ? $this->shortDay($this->editDate) : ''];
    }

    /** Quita un intervalo de la lista; el que sigue en curso se cierra con «Pausar» y la actividad conserva al menos uno. */
    public function removeActivityInterval(int $index): void
    {
        abort_unless(Gate::allows('correct-time-tracking') && $this->showActivityEditModal, 403);

        if (! isset($this->activityIntervals[$index]) || count($this->activityIntervals) < 2 || ! empty($this->activityIntervals[$index]['open'])) {
            return;
        }

        array_splice($this->activityIntervals, $index, 1);
        $this->resetErrorBag();
    }

    private function shortDay(string $date): string
    {
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) ? substr($date, 8, 2).'/'.substr($date, 5, 2) : '';
    }

    /** Agrega una actividad ya terminada a la persona del panel; queda anotada en el historial de cambios. */
    public function addActivity(): void
    {
        abort_unless(Gate::allows('correct-time-tracking') && $this->panelUserId !== null, 403);

        $this->resetErrorBag();
        $this->errorToastVersion++;
        $this->addReason = trim($this->addReason);
        $this->addIntervals = array_values(array_map(function ($row): array {
            $row = (array) $row;

            return [
                'key' => (string) ($row['key'] ?? Str::random(8)),
                'start' => $this->withSeconds((string) ($row['start'] ?? '')),
                'end' => $this->withSeconds((string) ($row['end'] ?? '')),
            ];
        }, $this->addIntervals));

        $this->validate([
            'addDate' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.$this->localToday()],
            'addCustomerId' => ['required', 'integer', Rule::exists('customers', 'id')->whereNull('deleted_at')],
            'addSubServiceId' => ['required', 'integer', Rule::exists('sub_services', 'id')],
            'addIntervals' => ['required', 'array', 'min:1', 'max:30'],
            'addIntervals.*.start' => ['required', 'date_format:H:i:s'],
            'addIntervals.*.end' => ['required', 'date_format:H:i:s'],
            'addReason' => ['required', 'string', 'min:5', 'max:500'],
        ], [
            'addDate.required' => 'Elige la fecha de la actividad.',
            'addDate.date_format' => 'La fecha de la actividad no es válida.',
            'addDate.before_or_equal' => 'La fecha no puede ser posterior a hoy.',
            'addCustomerId.required' => 'Elige el cliente.',
            'addCustomerId.exists' => 'El cliente elegido ya no está disponible.',
            'addSubServiceId.required' => 'Elige la actividad.',
            'addSubServiceId.exists' => 'La actividad elegida ya no está disponible.',
            'addIntervals.required' => 'Agrega al menos un intervalo.',
            'addIntervals.max' => 'Son demasiados intervalos para una sola actividad.',
            'addIntervals.*.start.required' => 'Escribe la hora de inicio de cada intervalo.',
            'addIntervals.*.start.date_format' => 'Una hora de inicio no es válida.',
            'addIntervals.*.end.required' => 'Escribe la hora de fin de cada intervalo.',
            'addIntervals.*.end.date_format' => 'Una hora de fin no es válida.',
            'addReason.required' => 'Escribe el motivo.',
            'addReason.min' => 'El motivo debe tener al menos 5 caracteres.',
            'addReason.max' => 'El motivo no puede pasar de 500 caracteres.',
        ]);

        $schedule = [];

        foreach ($this->addIntervals as $index => $row) {
            $schedule[] = [
                'number' => $index + 1,
                'start' => $this->addDate.' '.$row['start'],
                'end' => $this->addDate.' '.$row['end'],
                'changed' => true,
                'startField' => 'addIntervals.'.$index.'.start',
                'endField' => 'addIntervals.'.$index.'.end',
            ];
        }

        $this->checkSchedule((int) $this->panelUserId, $schedule);
        $this->checkRepeatedActivity((int) $this->panelUserId, $this->addDate, (int) $this->addCustomerId, (int) $this->addSubServiceId, 'addSubServiceId');

        if ($this->getErrorBag()->isNotEmpty()) {
            return;
        }

        $user = User::with('activeOrganizationalProfile')->findOrFail($this->panelUserId);
        $profile = $user->activeOrganizationalProfile;

        if (! $user->role_id || ! $profile?->job_position_id || ! $profile?->physical_area_id) {
            $this->addError('addActivity', 'Esta persona no tiene rol, puesto y área asignados. Complétalos en su ficha antes de agregarle actividades.');

            return;
        }

        DB::transaction(function () use ($user, $profile, $schedule): void {
            $entry = TimeEntry::create([
                'user_id' => $user->id,
                'customer_id' => $this->addCustomerId,
                'sub_service_id' => $this->addSubServiceId,
                'role_id_snapshot' => $user->role_id,
                'job_position_id_snapshot' => $profile->job_position_id,
                'physical_area_id_snapshot' => $profile->physical_area_id,
                'entry_date' => $this->addDate,
                'status' => TimeEntry::STATUS_FINISHED,
                'sort_order' => 1 + (int) TimeEntry::where('user_id', $user->id)->whereDate('entry_date', $this->addDate)->max('sort_order'),
                'total_duration_seconds' => 0,
            ]);
            foreach (collect($schedule)->sortBy('start') as $interval) {
                $entry->intervals()->create(['started_at' => $interval['start'], 'ended_at' => $interval['end']]);
            }
            $entry->load('intervals');
            $entry->total_duration_seconds = $entry->calculateEffectiveSeconds();
            $entry->save();

            $entry->audits()->create([
                'admin_id' => auth()->id(),
                'old_values' => ['total_duration_seconds' => 0, 'status' => TimeEntry::STATUS_FINISHED, 'intervals' => []],
                'new_values' => $this->activitySnapshot($entry) + ['action' => 'added'],
                'reason' => $this->addReason,
            ]);
        });

        // Si la fecha queda fuera del periodo, se amplía para que la actividad recién agregada se vea
        $this->from = min($this->from, $this->addDate);
        $this->to = max($this->to, $this->addDate);
        $this->showResultExamples = false;
        $this->resetPanelForms();
        $this->closeActivityEditModal();
        $this->panelEntryId = null;
        $this->panelTab = 'edit';
        $this->finishPanelChange('La actividad se agregó.');
    }

    /** Elimina las actividades marcadas: dejan de contar, pero se conservan junto con su historial. */
    public function deleteActivities(): void
    {
        abort_unless(Gate::allows('correct-time-tracking') && $this->panelUserId !== null, 403);

        $this->resetErrorBag();
        $this->errorToastVersion++;
        $this->deleteReason = trim($this->deleteReason);

        $this->validate([
            'deleteActivityIds' => ['required', 'array', 'min:1'],
            'deleteReason' => ['required', 'string', 'min:5', 'max:500'],
        ], [
            'deleteActivityIds.required' => 'Marca al menos una actividad.',
            'deleteActivityIds.min' => 'Marca al menos una actividad.',
            'deleteReason.required' => 'Escribe el motivo de la eliminación.',
            'deleteReason.min' => 'El motivo debe tener al menos 5 caracteres.',
            'deleteReason.max' => 'El motivo no puede pasar de 500 caracteres.',
        ]);

        $entries = collect($this->deleteActivityIds)->map(fn ($id) => (int) $id)->unique()
            ->map(fn (int $id): TimeEntry => $this->editableReportedEntry($id))
            ->values();

        abort_unless($entries->every(fn (TimeEntry $entry): bool => (int) $entry->user_id === $this->panelUserId), 404);

        DB::transaction(function () use ($entries): void {
            foreach ($entries as $entry) {
                $old = $this->activitySnapshot($entry);

                // Si seguía corriendo, primero se detiene el cronómetro
                if ($entry->intervals->contains(fn ($interval) => $interval->ended_at === null)) {
                    app(TimerService::class)->pause($entry);
                }

                $entry->audits()->create([
                    'admin_id' => auth()->id(),
                    'old_values' => $old,
                    'new_values' => ['total_duration_seconds' => 0, 'status' => (int) $entry->status, 'intervals' => [], 'action' => 'deleted'],
                    'reason' => $this->deleteReason,
                ]);
                $entry->delete();
            }
        });

        $count = $entries->count();
        $this->resetPanelForms();

        // Si se abrió desde una actividad de la tabla, ya no queda nada que mostrar
        if ($this->panelEntryId !== null) {
            $this->closePersonPanel();
        }

        $this->finishPanelChange($count === 1 ? 'La actividad se eliminó.' : 'Se eliminaron '.$count.' actividades.');
    }

    private function finishPanelChange(string $message): void
    {
        $this->changeHistoryLoaded = false;
        $this->dispatch('active-timers-changed');

        if ($this->reportSection === 'history') {
            $this->loadChangeHistory();
        }

        session()->flash('success', $message);
        $this->dispatch('notify', message: $message);
    }

    private function resetPanelForms(): void
    {
        $this->reset(['addDate', 'addCustomerId', 'addSubServiceId', 'addIntervals', 'addReason', 'deleteActivityIds', 'deleteReason', 'pauseTime', 'pauseReason']);
        $this->resetValidation();
    }

    /** El campo de hora del navegador omite los segundos cuando son cero. */
    private function withSeconds(string $time): string
    {
        return preg_match('/^\d{2}:\d{2}$/', $time) ? $time.':00' : $time;
    }

    public function openActivityEditModal(int $entryId): void
    {
        abort_unless(Gate::allows('correct-time-tracking'), 403);

        $this->resetErrorBag();
        $this->errorToastVersion++;
        $this->showAllIntervals = false;

        if ($entryId < 0) {
            $demo = ActiveTimers::demoTimer($entryId);
            abort_unless($demo !== null && $this->panelUserId === $entryId, 404);

            $this->panelTab = 'edit';
            $this->editingActivityId = $entryId;
            $this->editingActivityName = $demo['activity'];
            $this->editDate = $this->localToday();
            $this->editCustomerId = 0;
            $this->editSubServiceId = 0;
            $this->editingIntervalIds = [];
            $this->activityIntervals = array_map(fn (array $interval, int $index): array => [
                'key' => 'demo'.$index,
                'day' => '',
                'id' => -1 - $index,
                'start' => $interval[0].':00',
                'end' => $interval[1] === null ? '' : $interval[1].':00',
                'open' => $interval[1] === null,
            ], $demo['times'], array_keys($demo['times']));
            $this->activityCorrectionComment = '';
            $this->editingRunning = true;
            $this->showActivityEditModal = true;

            return;
        }

        $entry = $this->editableReportedEntry($entryId);
        $intervals = $this->orderedIntervals($entry);

        if ($intervals->isEmpty()) {
            $this->addError('activityEdit', 'La actividad no tiene horarios que corregir.');

            return;
        }

        $this->resetValidation();
        if ($this->panelUserId === null) {
            $this->panelEntryId = (int) $entry->id;
        }
        $this->panelUserId = (int) $entry->user_id;
        $this->panelTab = 'edit';
        $this->editingActivityId = $entry->id;
        $this->editingActivityName = $entry->subService?->sub_service ?? 'Actividad';
        $this->editDate = $entry->entry_date->toDateString();
        $this->editCustomerId = (int) $entry->customer_id;
        $this->editSubServiceId = (int) $entry->sub_service_id;
        $this->editingIntervalIds = $intervals->map(fn ($interval): int => (int) $interval->id)->all();
        // Casi siempre todo ocurre en un día; si no, cada intervalo dice el suyo
        $manyDays = $intervals->map(fn ($interval): string => $interval->started_at->toDateString())->push($this->editDate)->unique()->count() > 1;
        $this->activityIntervals = $intervals->map(fn ($interval): array => [
            'key' => 'i'.$interval->id,
            'day' => $manyDays ? $this->shortDay($interval->started_at->toDateString()) : '',
            'id' => (int) $interval->id,
            'start' => $interval->started_at->format('H:i:s'),
            'end' => $interval->ended_at?->format('H:i:s') ?? '',
            'open' => $interval->ended_at === null,
        ])->all();
        $this->editingRunning = $intervals->contains(fn ($interval): bool => $interval->ended_at === null);
        $this->activityCorrectionComment = '';
        $this->showActivityEditModal = true;
    }

    public function closeActivityEditModal(): void
    {
        $this->reset([
            'showActivityEditModal', 'showAllIntervals', 'editingActivityId', 'editingActivityName',
            'activityIntervals', 'activityCorrectionComment', 'editingRunning', 'editingIntervalIds', 'editDate', 'editCustomerId', 'editSubServiceId',
        ]);
        $this->resetValidation();
    }

    public function saveActivityTimes(): void
    {
        abort_unless(Gate::allows('correct-time-tracking'), 403);

        $this->resetErrorBag();
        $this->activityCorrectionComment = trim($this->activityCorrectionComment);
        $this->activityIntervals = array_values(array_map(function ($row): array {
            $row = (array) $row;

            return [
                'key' => (string) ($row['key'] ?? Str::random(8)),
                'day' => (string) ($row['day'] ?? ''),
                'id' => (int) ($row['id'] ?? 0),
                'start' => $this->withSeconds((string) ($row['start'] ?? '')),
                'end' => $this->withSeconds((string) ($row['end'] ?? '')),
                'open' => (bool) ($row['open'] ?? false),
            ];
        }, $this->activityIntervals));

        $this->validate([
            'editingActivityId' => ['required', 'integer'],
            'editDate' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.$this->localToday()],
            'editCustomerId' => ['required', 'integer'],
            'editSubServiceId' => ['required', 'integer'],
            'activityIntervals' => ['required', 'array', 'min:1', 'max:60'],
            'activityIntervals.*.start' => ['required', 'date_format:H:i:s'],
            'activityIntervals.*.end' => ['nullable', 'date_format:H:i:s'],
            'activityCorrectionComment' => ['required', 'string', 'min:5', 'max:500'],
        ], [
            'editDate.required' => 'Elige la fecha de la actividad.',
            'editDate.date_format' => 'La fecha de la actividad no es válida.',
            'editDate.before_or_equal' => 'La fecha no puede ser posterior a hoy.',
            'editCustomerId.required' => 'Elige el cliente.',
            'editSubServiceId.required' => 'Elige la actividad.',
            'activityIntervals.required' => 'La actividad necesita al menos un intervalo.',
            'activityIntervals.max' => 'Son demasiados intervalos para una sola actividad.',
            'activityIntervals.*.start.required' => 'Escribe la hora de inicio de cada intervalo.',
            'activityIntervals.*.start.date_format' => 'La hora de inicio debe incluir horas, minutos y segundos.',
            'activityIntervals.*.end.date_format' => 'La hora de fin debe incluir horas, minutos y segundos.',
            'activityCorrectionComment.required' => 'Escribe el motivo de la corrección.',
            'activityCorrectionComment.min' => 'El motivo debe tener al menos 5 caracteres.',
            'activityCorrectionComment.max' => 'El motivo no puede pasar de 500 caracteres.',
        ]);

        $entry = $this->editableReportedEntry((int) $this->editingActivityId);

        DB::transaction(function () use ($entry): void {
            // Se bloquea mientras se revisa y se guarda, para que nadie la cambie a la mitad
            TimeEntry::query()->whereKey($entry->id)->lockForUpdate()->first();
            $entry->refresh()->load('intervals');
            $intervals = $this->orderedIntervals($entry);
            $current = $intervals->map(fn ($interval): int => (int) $interval->id)->sort()->values()->all();
            $opened = collect($this->editingIntervalIds)->sort()->values()->all();

            // Si mientras tanto se pausó, se reanudó o cambiaron sus intervalos, no se pisa nada
            if ($current !== $opened || $intervals->contains(fn ($interval): bool => $interval->ended_at === null) !== $this->editingRunning) {
                $this->addError('activityIntervals', 'La actividad cambió mientras la editabas; ciérrala y vuelve a abrirla.');

                return;
            }

            $this->applyActivityCorrection($entry, $intervals);
        });

        if ($this->getErrorBag()->isNotEmpty()) {
            return;
        }

        $this->closeActivityEditModal();
        $this->changeHistoryLoaded = false;
        $this->dispatch('active-timers-changed');
        $message = 'La actividad se actualizó y las horas efectivas fueron recalculadas.';
        session()->flash('success', $message);
        $this->dispatch('notify', message: $message);
    }

    private function orderedIntervals(TimeEntry $entry): \Illuminate\Support\Collection
    {
        return $entry->intervals
            ->sortBy(fn ($interval): string => $interval->started_at->format('Y-m-d H:i:s').sprintf('%020d', $interval->id))
            ->values();
    }

    /**
     * Revisa todo lo que se cambió (cliente, actividad, fecha, intervalos nuevos, corregidos y quitados) y, solo si nada
     * choca, lo guarda con su historial.
     */
    private function applyActivityCorrection(TimeEntry $entry, \Illuminate\Support\Collection $intervals): void
    {
        $oldValues = $this->activitySnapshot($entry);
        $oldDate = $entry->entry_date->toDateString();
        $customerId = (int) $this->editCustomerId;
        $subServiceId = (int) $this->editSubServiceId;
        $customerChanged = $customerId !== (int) $entry->customer_id;
        $activityChanged = $subServiceId !== (int) $entry->sub_service_id;
        $dateChanged = $this->editDate !== $oldDate;
        // Al cambiar la fecha, todos los intervalos se recorren los mismos días
        $shift = (int) round(Carbon::parse($oldDate, 'UTC')->diffInDays(Carbon::parse($this->editDate, 'UTC'), false));
        $stored = fn ($time): ?string => $time?->format('Y-m-d H:i:s');

        if ($customerChanged && ! Customer::query()->whereKey($customerId)->whereNull('deleted_at')->exists()) {
            $this->addError('editCustomerId', 'El cliente elegido ya no está disponible.');
        }

        if ($activityChanged && ! SubService::query()->whereKey($subServiceId)->exists()) {
            $this->addError('editSubServiceId', 'La actividad elegida ya no está disponible.');
        }

        $byId = $intervals->keyBy(fn ($interval): int => (int) $interval->id);
        $kept = [];
        $schedule = [];
        $plan = [];

        foreach ($this->activityIntervals as $index => $row) {
            $interval = $row['id'] === 0 ? null : $byId->get($row['id']);

            // Un intervalo ajeno o repetido solo puede venir de una petición alterada
            abort_if($row['id'] !== 0 && (! $interval || isset($kept[$row['id']])), 422, 'Los intervalos no corresponden a la actividad.');

            $open = $interval !== null && $interval->ended_at === null;
            $label = count($this->activityIntervals) > 1 ? 'Intervalo '.($index + 1).': ' : '';

            if (! $open && $row['end'] === '') {
                $this->addError('activityIntervals.'.$index.'.end', $label.'escribe la hora de fin.');
            }

            if ($interval) {
                $kept[$row['id']] = true;
                $start = $stored($interval->started_at->copy()->addDays($shift)->setTimeFromTimeString($row['start']));
                $end = $open || $row['end'] === '' ? null : $stored($interval->ended_at->copy()->addDays($shift)->setTimeFromTimeString($row['end']));
                $changed = $start !== $stored($interval->started_at) || $end !== $stored($interval->ended_at);
            } else {
                $start = $this->editDate.' '.$row['start'];
                $end = $row['end'] === '' ? null : $this->editDate.' '.$row['end'];
                $changed = true;
            }

            if (! $open && $end === null) {
                continue;
            }

            $schedule[] = [
                'number' => $index + 1,
                'start' => $start,
                'end' => $end,
                'changed' => $changed,
                'startField' => 'activityIntervals.'.$index.'.start',
                'endField' => 'activityIntervals.'.$index.'.end',
            ];
            $plan[] = [$interval, $start, $end, $changed];
        }

        $removed = $intervals->reject(fn ($interval): bool => isset($kept[(int) $interval->id]));

        if ($removed->contains(fn ($interval): bool => $interval->ended_at === null)) {
            $this->addError('activityIntervals', 'El intervalo en curso no se quita; ciérralo con «Pausar».');
        }

        $this->checkSchedule((int) $entry->user_id, $schedule, (int) $entry->id);

        if ($customerChanged || $activityChanged || $dateChanged) {
            $this->checkRepeatedActivity((int) $entry->user_id, $this->editDate, $customerId, $subServiceId, 'editSubServiceId', (int) $entry->id);
        }

        if ($this->getErrorBag()->isNotEmpty()) {
            return;
        }

        if (! $customerChanged && ! $activityChanged && ! $dateChanged && $removed->isEmpty() && ! collect($plan)->contains(fn (array $item): bool => $item[3])) {
            $this->addError('activityIntervals', 'Todavía no cambiaste nada.');

            return;
        }

        $removed->each->delete();

        foreach ($plan as [$interval, $start, $end, $changed]) {
            if (! $interval) {
                $entry->intervals()->create(['started_at' => $start, 'ended_at' => $end]);
            } elseif ($changed) {
                $interval->started_at = $start;
                $interval->ended_at = $end;
                $interval->save();
            }
        }

        if ($dateChanged) {
            $entry->entry_date = $this->editDate;
            $entry->sort_order = 1 + (int) TimeEntry::where('user_id', $entry->user_id)->whereDate('entry_date', $this->editDate)->max('sort_order');
        }

        $entry->customer_id = $customerId;
        $entry->sub_service_id = $subServiceId;
        $entry->load('intervals');
        $entry->total_duration_seconds = $entry->calculateEffectiveSeconds();
        $entry->save();

        $entry->audits()->create([
            'admin_id' => auth()->id(),
            'old_values' => $oldValues,
            'new_values' => $this->activitySnapshot($entry->fresh('intervals')),
            'reason' => $this->activityCorrectionComment,
        ]);

        // Si la nueva fecha queda fuera del periodo, se amplía para que la actividad siga a la vista
        if ($dateChanged) {
            $this->from = min($this->from, $this->editDate);
            $this->to = max($this->to, $this->editDate);
        }
    }

    /**
     * Que ningún horario choque: el fin después del inicio, nada en el futuro, sin encimarse entre sí ni con otras
     * actividades de la persona. Lo que ya estaba guardado y no se tocó no se vuelve a juzgar.
     *
     * @param  list<array{number:int, start:string, end:?string, changed:bool, startField:string, endField:string}>  $schedule  Horas «Y-m-d H:i:s»; sin fin: sigue en curso.
     */
    private function checkSchedule(int $userId, array $schedule, ?int $exceptEntryId = null): void
    {
        $now = TimeEntry::moduleNowAsStored()->format('Y-m-d H:i:s');
        $many = count($schedule) > 1;
        $fail = fn (string $field, int $number, string $message) => $this->addError($field, $many ? 'Intervalo '.$number.': '.Str::lcfirst($message) : $message);
        $valid = [];

        foreach ($schedule as $interval) {
            ['number' => $number, 'start' => $start, 'end' => $end] = $interval;

            if ($end !== null && $end <= $start) {
                $fail($interval['endField'], $number, 'La hora de fin debe ser posterior a la hora de inicio.');

                continue;
            }

            if ($interval['changed'] && $start > $now) {
                $fail($interval['startField'], $number, 'La hora de inicio todavía no llega.');

                continue;
            }

            if ($interval['changed'] && $end !== null && $end > $now) {
                $fail($interval['endField'], $number, 'La hora de fin todavía no llega.');

                continue;
            }

            $valid[] = $interval;

            if (! $interval['changed']) {
                continue;
            }

            $clash = TimeEntry::query()
                ->where('user_id', $userId)
                ->when($exceptEntryId, fn ($query) => $query->whereKeyNot($exceptEntryId))
                ->whereHas('intervals', fn ($others) => $others
                    ->where('started_at', '<', $end ?? $now)
                    ->where(fn ($range) => $range->whereNull('ended_at')->orWhere('ended_at', '>', $start)))
                ->with('subService:id,sub_service')
                ->first();

            if ($clash) {
                $fail($interval['startField'], $number, 'Se empalma con «'.($clash->subService?->sub_service ?? 'otra actividad').'» del '.$clash->entry_date->format('d/m/Y').'.');
            }
        }

        // Entre sí: en orden de inicio, cada uno debe empezar cuando ya terminaron los anteriores
        usort($valid, fn (array $a, array $b): int => [$a['start'], $a['number']] <=> [$b['start'], $b['number']]);
        $longest = null;

        foreach ($valid as $interval) {
            if ($longest !== null && ($longest['end'] === null || $interval['start'] < $longest['end']) && ($interval['changed'] || $longest['changed'])) {
                if ($interval['changed']) {
                    $fail($interval['startField'], $interval['number'], 'Se encima con el intervalo '.$longest['number'].'.');
                } else {
                    $fail($longest['endField'], $longest['number'], 'Se encima con el intervalo '.$interval['number'].'.');
                }
            }

            if ($longest === null || ($longest['end'] !== null && ($interval['end'] === null || $interval['end'] > $longest['end']))) {
                $longest = $interval;
            }
        }
    }

    /** Como en el cronómetro, cada día hay una sola actividad por cliente: no se permite dejar dos iguales. */
    private function checkRepeatedActivity(int $userId, string $date, int $customerId, int $subServiceId, string $field, ?int $exceptEntryId = null): void
    {
        $repeated = TimeEntry::query()
            ->where('user_id', $userId)
            ->whereDate('entry_date', $date)
            ->where('customer_id', $customerId)
            ->where('sub_service_id', $subServiceId)
            ->when($exceptEntryId, fn ($query) => $query->whereKeyNot($exceptEntryId))
            ->exists();

        if ($repeated) {
            $this->addError($field, 'Ese día ya tiene esa actividad con ese cliente. Edita esa y agrégale ahí el intervalo.');
        }
    }

    public function export(string $format, TimeReportService $reports, ReportExportManager $exporter): StreamedResponse
    {
        abort_unless(Gate::allows('view-time-admin'), 403);

        $user = $this->userId ? User::find($this->userId) : null;
        $report = $reports->adminReport($user, $this->from, $this->to);

        $this->skipRender();

        return $exporter->download($format, $report);
    }

    public function exportGroup(string $format, TimeReportService $reports, ReportExportManager $exporter): StreamedResponse
    {
        abort_unless(Gate::allows('view-time-admin'), 403);

        $ids = $this->reportedGroupDirectory()->pluck('id')->all();
        $users = User::whereIn('id', $ids)
            ->with([
                'activeOrganizationalProfile.jobPosition:id,name',
                'activeOrganizationalProfile.physicalArea:id,name',
            ])
            ->orderBy('name')
            ->get(['id', 'name', 'last_name', 'employee_id']);
        if (! $this->groupReportIsCurrent || $users->isEmpty()) {
            $this->addError('selectedCollaboratorIds', 'Selecciona al menos un colaborador para descargar el informe grupal.');
            abort(422);
        }

        $this->skipRender();

        return $exporter->download($format, $reports->groupReport($users, $this->from, $this->to));
    }

    public function exportSelectedIndividualReport(TimeReportService $reports, ReportExportManager $exporter): StreamedResponse
    {
        $users = $this->exportableReportedUsers();

        if ($users->count() !== 1) {
            $this->addError('selectedCollaboratorIds', 'Selecciona exactamente un colaborador para descargar su reporte individual.');
            abort(422);
        }

        $this->skipRender();

        return $exporter->download('pdf', $reports->adminReport($users->first(), $this->from, $this->to));
    }

    public function exportSelectedIndividualBatch(TimeReportService $reports, ReportExportManager $exporter): StreamedResponse
    {
        $users = $this->exportableReportedUsers();
        $this->skipRender();

        return $exporter->download('pdf', $reports->individualReportsBatch($users, $this->from, $this->to));
    }

    public function exportSelectedGeneralReport(TimeReportService $reports, ReportExportManager $exporter): StreamedResponse
    {
        $users = $this->exportableReportedUsers();
        $this->skipRender();

        return $exporter->download('pdf', $reports->groupReport($users, $this->from, $this->to));
    }

    public function render(TimeReportService $reports, ReportExportManager $exporter)
    {
        $groupUsers = $this->groupDirectory();
        $selectedGroupUsers = $this->selectedGroupDirectory();
        $reportedGroupUsers = $this->reportedGroupDirectory();
        $activeResultUser = $reportedGroupUsers->firstWhere('id', $this->activeResultUserId)
            ?? $reportedGroupUsers->first();
        // Las actividades solo se consultan en «Ver resultados»: en las demás pestañas no se ven
        $showsResults = $this->reportSection === 'results';
        $activeResultData = $showsResults && $this->groupReportIsCurrent && $activeResultUser
            ? $reports->adminSupervisionForUsers([(int) $activeResultUser['id']], $this->from, $this->to)
            : ['entries' => collect(), 'total' => 0, 'autoClosedCount' => 0];
        $activeResultActivityDetail = $showsResults && $activeResultUser
            ? $reports->activityDetailByDay($activeResultData['entries'], false, true)
            : ['columns' => [], 'groups' => []];
        $resultIsExample = $showsResults
            && $this->showResultExamples
            && $activeResultUser
            && mb_strtolower((string) ($activeResultUser['area_name'] ?? '')) === 'contabilidad'
            && $activeResultActivityDetail['groups'] === [];

        if ($resultIsExample) {
            $activeResultActivityDetail = $this->accountingActivityExamples();
            $activeResultData['total'] = 47700;
            $activeResultData['autoClosedCount'] = 0;
        }
        $activeResultActivityCount = collect($activeResultActivityDetail['groups'])
            ->sum(fn (array $group) => count($group['rows'] ?? []));

        $panelPerson = $this->panelUserId !== null ? ($groupUsers->firstWhere('id', $this->panelUserId) ?? $this->outsidePanelPerson()) : null;
        $showsAddForm = $panelPerson !== null && ($this->panelTab === 'add' || $this->showActivityEditModal);

        $panelCustomers = $showsAddForm
            ? Customer::query()->whereNull('deleted_at')->orderBy('name')->get(['id', 'name', 'last_name'])
                ->map(fn (Customer $customer): array => ['value' => (int) $customer->id, 'label' => trim($customer->name.' '.$customer->last_name)])
                ->sortBy(fn (array $option): string => mb_strtolower($option['label']))->values()->all()
            : [];
        $panelActivities = $showsAddForm
            ? SubService::query()->orderBy('sub_service')->get(['id', 'sub_service'])
                ->map(fn (SubService $activity): array => ['value' => (int) $activity->id, 'label' => $activity->sub_service])->all()
            : [];

        if ($showsAddForm && $this->showActivityEditModal) {
            [$panelCustomers, $panelActivities] = $this->withEditedOptions($panelCustomers, $panelActivities);
        }

        return view('livewire.time-control.admin.informe-general-horas', [
            'panelPerson' => $panelPerson,
            'panelLive' => $panelPerson !== null && $this->panelIsLive(),
            'panelDays' => $panelPerson ? $this->personPanelDays($reports) : [],
            'panelCustomers' => $panelCustomers,
            'panelActivities' => $panelActivities,
            'exportFormats' => $exporter->formats(),
            'groupUsers' => $groupUsers,
            'selectedGroupUsers' => $selectedGroupUsers,
            'reportedGroupUsers' => $reportedGroupUsers,
            'activeResultUser' => $activeResultUser,
            'activeResultData' => $activeResultData,
            'activeResultActivityDetail' => $activeResultActivityDetail,
            'activeResultActivityCount' => $activeResultActivityCount,
            'resultIsExample' => $resultIsExample,
        ])->layout('layouts.app');
    }

    /**
     * El cliente y la actividad que ya tiene se muestran aunque estén dados de baja (o sean los de una persona de ejemplo).
     *
     * @return array{0:list<array{value:int, label:string}>, 1:list<array{value:int, label:string}>}
     */
    private function withEditedOptions(array $customers, array $activities): array
    {
        $demo = (int) $this->editingActivityId < 0 ? ActiveTimers::demoTimer((int) $this->editingActivityId) : null;
        $entry = $demo ? null : TimeEntry::query()->find($this->editingActivityId);

        if (! $demo && ! $entry) {
            return [$customers, $activities];
        }

        $snapshot = $demo ? ['customer_id' => 0, 'customer' => $demo['customer'], 'sub_service_id' => 0, 'activity' => $demo['activity']] : $this->activitySnapshot($entry->load('intervals'));

        if (! in_array($snapshot['customer_id'], array_column($customers, 'value'), true)) {
            array_unshift($customers, ['value' => $snapshot['customer_id'], 'label' => $snapshot['customer']]);
        }

        if (! in_array($snapshot['sub_service_id'], array_column($activities, 'value'), true)) {
            array_unshift($activities, ['value' => $snapshot['sub_service_id'], 'label' => $snapshot['activity']]);
        }

        return [$customers, $activities];
    }

    /** Lee las correcciones de horario guardadas; sin ninguna, muestra una vista de ejemplo. */
    private function loadChangeHistory(): void
    {
        if ($this->changeHistoryLoaded) {
            return;
        }

        $audits = TimeEntryAudit::query()
            ->with(['admin', 'timeEntry.user', 'timeEntry.subService:id,sub_service', 'timeEntry.customer:id,name'])
            ->latest('created_at')
            ->latest('id')
            ->get();

        $this->changeHistory = $audits->map(function (TimeEntryAudit $audit): array {
            $entry = $audit->timeEntry;
            $user = $entry?->user;
            $old = (array) $audit->old_values;
            $new = (array) $audit->new_values;

            $record = $this->changeRecord([
                'is_example' => false,
                'person' => 'u'.(int) $user?->id,
                'employee_name' => $user ? trim($user->name.' '.$user->last_name) : 'Colaborador no disponible',
                'employee_id' => (string) ($user?->employee_id ?? ''),
                'employee_photo' => $user ? $user->avatarUrl() : '',
                'date' => $entry?->entry_date ? Carbon::parse($entry->entry_date)->format('d/m/Y') : 'Día no disponible',
                'activity' => $entry?->subService?->sub_service ?? 'Actividad no disponible',
                'customer' => $entry?->customer?->name ?? 'Sin cliente asignado',
                'changed_at' => $audit->created_at?->copy()->timezone($this->moduleTimezone())->format('d/m/Y H:i') ?? 'Fecha no disponible',
                'admin_name' => $audit->admin ? trim($audit->admin->name.' '.$audit->admin->last_name) : 'Administrador',
                'comment' => (string) $audit->reason,
            ], (array) ($old['intervals'] ?? []), (array) ($new['intervals'] ?? []),
                (int) ($old['total_duration_seconds'] ?? 0), (int) ($new['total_duration_seconds'] ?? 0));

            // Cliente, actividad o fecha que se cambiaron: el valor anterior sale en el globo
            $details = [];

            foreach (['activity' => ['sub_service_id', 'Actividad anterior'], 'customer' => ['customer_id', 'Cliente anterior'], 'entry_date' => ['entry_date', 'Fecha anterior']] as $name => [$key, $title]) {
                if (isset($old[$key], $new[$key]) && $old[$key] != $new[$key]) {
                    $details[] = $title.': '.($name === 'entry_date' ? Carbon::parse($old[$name])->format('d/m/Y') : $old[$name]);
                }
            }

            if ($details !== []) {
                $record['details'] = $details;
                $record['kinds'][] = 'detail';
            }

            // Las altas y las bajas no tienen horario «anterior» o «nuevo»
            return match ($new['action'] ?? null) {
                'added' => array_replace($record, ['range_before' => 'No existía', 'intervals_before' => ['No existía'], 'kinds' => ['added']]),
                'deleted' => array_replace($record, ['range_after' => 'Eliminada', 'intervals_after' => ['Eliminada'], 'kinds' => ['removed']]),
                default => $record,
            };
        })->values()->all();

        $this->changeHistoryIsExample = $this->changeHistory === [];

        if ($this->changeHistoryIsExample) {
            $this->changeHistory = $this->exampleChangeHistory();
        }

        $this->changeHistoryLoaded = true;
    }

    /** Completa un cambio con los horarios de antes y de después y con lo que se modificó (para el filtro). */
    private function changeRecord(array $change, array $oldIntervals, array $newIntervals, int $oldSeconds, int $newSeconds): array
    {
        $time = fn ($value): string => filled($value) ? Carbon::parse($value)->format('H:i:s') : '—';
        $lines = fn (array $intervals): array => array_values(array_map(
            fn (array $interval): string => $time($interval['started_at'] ?? null).' – '.$time($interval['ended_at'] ?? null),
            $intervals,
        ));
        $duration = fn (int $seconds): string => sprintf('%02d:%02d:%02d', intdiv(max(0, $seconds), 3600), intdiv(max(0, $seconds) % 3600, 60), max(0, $seconds) % 60);
        $start = fn (array $intervals) => collect($intervals)->pluck('started_at')->filter()->min();
        $end = fn (array $intervals) => collect($intervals)->pluck('ended_at')->filter()->max();
        $times = fn (array $intervals, string $key): array => collect($intervals)->pluck($key)->filter()->map($time)->sort()->values()->all();

        // En la tabla va solo de la primera hora de inicio a la última de fin; el PDF lleva todos los intervalos
        $range = fn (array $intervals): string => $intervals === [] ? 'Sin horario' : $time($start($intervals)).' – '.$time($end($intervals));

        $before = $lines($oldIntervals);
        $after = $lines($newIntervals);
        $rangeBefore = $range($oldIntervals);
        $rangeAfter = $range($newIntervals);

        // Si solo cambió algo en medio, en lugar del horario completo (que sería igual) va el intervalo corregido
        if ($rangeBefore === $rangeAfter && $before !== $after) {
            $only = function (array $own, array $other, string $none): string {
                $different = array_values(array_diff($own, $other));

                return $different === [] ? $none : $different[0].(count($different) > 1 ? ' …' : '');
            };
            [$rangeBefore, $rangeAfter] = [$only($before, $after, 'No existía'), $only($after, $before, 'Quitado')];
        }

        return $change + [
            'details' => [],
            'range_before' => $rangeBefore,
            'range_after' => $rangeAfter,
            'intervals_before' => $before,
            'intervals_after' => $after,
            'duration_before' => $duration($oldSeconds),
            'duration_after' => $duration($newSeconds),
            'kinds' => array_values(array_filter([
                $times($oldIntervals, 'started_at') !== $times($newIntervals, 'started_at') ? 'start' : null,
                $times($oldIntervals, 'ended_at') !== $times($newIntervals, 'ended_at') ? 'end' : null,
            ])),
        ];
    }

    /** @return list<array<string, mixed>> */
    private function exampleChangeHistory(): array
    {
        $comments = [
            'Olvidó detener el cronómetro al salir a comer.',
            'Inició la actividad antes de encender el cronómetro.',
            'Se ajustó la hora de cierre autorizada.',
            'El equipo se apagó y la actividad quedó abierta.',
            'Se corrigió la hora de inicio de la actividad.',
            'Se validó la corrección solicitada por el área.',
        ];
        $activities = ['Conciliación bancaria', 'Registro de pólizas', 'Revisión de facturas', 'Cálculo de impuestos'];
        $now = Carbon::now($this->moduleTimezone());
        $directory = $this->groupDirectory()->take(8)->values();

        if ($directory->isEmpty()) {
            return [];
        }

        return collect($comments)->map(function (string $comment, int $index) use ($directory, $activities, $now): array {
            $person = $directory[$index % $directory->count()];
            $day = $now->copy()->subDays($index + 1);
            $at = fn (string $hour): string => $day->toDateString().' '.$hour;
            $movesStart = $index % 3 !== 0;
            $movesEnd = $index % 3 !== 1;
            $old = [['started_at' => $at('09:00:00'), 'ended_at' => $at('11:00:00')]];
            $new = [['started_at' => $at($movesStart ? '08:45:00' : '09:00:00'), 'ended_at' => $at($movesEnd ? '11:30:00' : '11:00:00')]];

            return $this->changeRecord([
                'is_example' => true,
                'person' => 'u'.(int) $person['id'],
                'employee_name' => $person['name'],
                'employee_id' => (string) ($person['employee_id'] ?? ''),
                'employee_photo' => (string) ($person['avatar'] ?? ''),
                'date' => $day->format('d/m/Y'),
                'activity' => $activities[$index % count($activities)],
                'customer' => 'Cliente de ejemplo',
                'changed_at' => $day->copy()->setTime(17, 10 + $index)->format('d/m/Y H:i'),
                'admin_name' => 'Administrador',
                'comment' => $comment,
            ], $old, $new, 7200, 7200 + ($movesStart ? 900 : 0) + ($movesEnd ? 1800 : 0));
        })->all();
    }

    /** @param list<array<string, mixed>> $changes */
    private function downloadChanges(ReportExportManager $exporter, array $changes): StreamedResponse
    {
        abort_unless($changes !== [], 422);

        $example = $this->changeHistoryIsExample ? ' (ejemplo)' : '';
        $rows = array_map(fn (array $change): array => [
            $change['employee_name'],
            $change['date'],
            $change['activity'].' · '.$change['customer'],
            implode(' | ', $change['intervals_after']).' ('.$change['duration_after'].')',
            implode(' | ', $change['intervals_before']).' ('.$change['duration_before'].')'.(empty($change['details']) ? '' : ' · '.implode(' · ', $change['details'])),
            $change['comment'],
            $change['admin_name'].' · '.$change['changed_at'],
        ], $changes);

        $this->skipRender();

        return $exporter->download('pdf', new ReportData(
            title: 'Historial de cambios del cronómetro'.$example,
            filenameBase: 'historial-cronometro_'.$this->localToday(),
            meta: ['Cambios incluidos' => (string) count($rows)],
            sections: [new ReportSection(
                'Correcciones de horario',
                ['Persona', 'Jornada', 'Actividad y cliente', 'Horario nuevo', 'Horario anterior', 'Motivo', 'Modificado por'],
                $rows,
            )],
        ));
    }

    /** @return array{columns:list<string>, groups:list<array<string, mixed>>} */
    private function accountingActivityExamples(): array
    {
        $today = Carbon::now($this->moduleTimezone());

        return [
            'columns' => ['Intervalos', 'Actividad', 'Cliente', 'Tiempo efectivo', 'Puesto profesional', 'Área física', 'Observaciones'],
            'groups' => [
                [
                    'date' => $today->format('d/m/Y'),
                    'entry_ids' => [0, 0, 0],
                    'total_effective' => '06h 30m 00s',
                    'rows' => [
                        ['09:00:00 – 11:15:00', 'Conciliación bancaria', 'Cliente Norte', '02:15:00', 'Auxiliar contable', 'Contabilidad', '—'],
                        ['11:30:00 – 13:00:00', 'Registro de pólizas', 'Cliente Centro', '01:30:00', 'Auxiliar contable', 'Contabilidad', '—'],
                        ['14:00:00 – 16:45:00', 'Revisión de facturas', 'Cliente Norte', '02:45:00', 'Auxiliar contable', 'Contabilidad', '—'],
                    ],
                ],
                [
                    'date' => $today->copy()->subDay()->format('d/m/Y'),
                    'entry_ids' => [0, 0, 0],
                    'total_effective' => '06h 45m 00s',
                    'rows' => [
                        ['08:55:00 – 10:55:00', 'Cálculo de impuestos', 'Cliente Sur', '02:00:00', 'Auxiliar contable', 'Contabilidad', '—'],
                        ['11:10:00 – 13:25:00', 'Cuentas por pagar', 'Cliente Centro', '02:15:00', 'Auxiliar contable', 'Contabilidad', '—'],
                        ['14:10:00 – 16:40:00', 'Cierre contable mensual', 'Cliente Sur', '02:30:00', 'Auxiliar contable', 'Contabilidad', '—'],
                    ],
                ],
            ],
        ];
    }

    private function validatePeriod(): void
    {
        $this->validate([
            'from' => ['required', 'date'],
            'to' => ['required', 'date', 'after_or_equal:from'],
        ], [
            'from.required' => 'Elige la fecha «Desde» del informe.',
            'from.date' => 'La fecha «Desde» no es válida.',
            'to.required' => 'Elige la fecha «Hasta» del informe.',
            'to.date' => 'La fecha «Hasta» no es válida.',
            'to.after_or_equal' => 'La fecha «Hasta» no puede ser anterior a «Desde».',
        ]);
    }

    /** Quien no sale en la lista de colaboradores (un administrador con el cronómetro corriendo o un ejemplo local). */
    private function outsidePanelPerson(): ?array
    {
        if ($this->panelUserId < 0) {
            $demo = ActiveTimers::demoTimer($this->panelUserId);

            return $demo ? ['id' => $demo['user_id'], 'name' => $demo['name'], 'avatar' => $demo['photo_url'], 'employee_id' => null, 'position_name' => $demo['position']] : null;
        }

        $user = User::with('activeOrganizationalProfile.jobPosition:id,name')->find($this->panelUserId);

        return $user ? [
            'id' => (int) $user->id,
            'name' => trim($user->name.' '.($user->last_name ?? '')),
            'avatar' => $user->avatarUrl(),
            'employee_id' => $user->employee_id,
            'position_name' => $user->activeOrganizationalProfile?->jobPosition?->name ?? 'Sin puesto asignado',
        ] : null;
    }

    /** La hora como la muestra el selector del panel: «09:35:00 a. m.». */
    private function panelClock(\DateTimeInterface $time): string
    {
        return $time->format('h:i:s').($time->format('H') < 12 ? ' a. m.' : ' p. m.');
    }

    /** La actividad de ejemplo, con la forma que usa el panel. */
    private function demoPanelDays(): array
    {
        $demo = $this->panelEntryId !== null ? ActiveTimers::demoTimer($this->panelEntryId) : null;

        if (! $demo) {
            return [];
        }

        $day = Carbon::now($this->moduleTimezone());
        $duration = sprintf('%02d:%02d:%02d', intdiv($demo['elapsed_seconds'], 3600), intdiv($demo['elapsed_seconds'] % 3600, 60), $demo['elapsed_seconds'] % 60);

        $date = \Illuminate\Support\Str::ucfirst($day->locale('es')->isoFormat('D [de] MMMM [de] YYYY'));
        $intervals = array_map(fn (array $interval): array => [
            'day' => '',
            'start' => $this->panelClock(Carbon::parse($interval[0])),
            'end' => $interval[1] === null ? 'En curso' : $this->panelClock(Carbon::parse($interval[1])),
        ], $demo['times']);

        return [[
            'day' => $day->toDateString(),
            'label' => \Illuminate\Support\Str::ucfirst($day->locale('es')->isoFormat('dddd D [de] MMMM')),
            'total' => $duration,
            'rows' => [[
                'id' => $demo['id'], 'activity' => $demo['activity'], 'customer' => $demo['customer'],
                'range' => $demo['start'].' – en curso', 'duration' => $duration, 'running' => true,
                'date' => $date, 'intervals' => $intervals,
            ]],
        ]];
    }

    /**
     * Actividades de la persona del panel, agrupadas por día (el más reciente primero).
     *
     * @return list<array<string, mixed>>
     */
    private function personPanelDays(TimeReportService $reports): array
    {
        if ($this->panelUserId !== null && $this->panelUserId < 0) {
            return $this->demoPanelDays();
        }

        if ($this->panelUserId === null || strtotime($this->from) === false || strtotime($this->to) === false) {
            return [];
        }

        $clock = fn (int $seconds): string => sprintf('%02d:%02d:%02d', intdiv(max(0, $seconds), 3600), intdiv(max(0, $seconds) % 3600, 60), max(0, $seconds) % 60);

        // La actividad elegida se lee directo: la que está corriendo puede quedar fuera del periodo
        $entries = $this->panelEntryId !== null
            ? TimeEntry::query()->whereKey($this->panelEntryId)->where('user_id', $this->panelUserId)->with(['intervals', 'subService:id,sub_service', 'customer:id,name'])->get()
            : $reports->adminSupervisionForUsers([$this->panelUserId], $this->from, $this->to)['entries'];

        return $entries
            ->map(function (TimeEntry $entry) use ($clock): array {
                $intervals = $entry->intervals->sortBy('started_at')->values();
                $first = $intervals->first();
                $last = $intervals->sortByDesc('id')->first();
                $day = Carbon::parse($entry->entry_date);
                $running = $last !== null && $last->ended_at === null;
                $seconds = $running ? $entry->calculateEffectiveSeconds() : (int) $entry->total_duration_seconds;

                return [
                    'id' => (int) $entry->id,
                    'day' => $day->toDateString(),
                    'day_label' => \Illuminate\Support\Str::ucfirst($day->locale('es')->isoFormat('dddd D [de] MMMM')),
                    'sort' => $first?->started_at?->format('Y-m-d H:i:s') ?? '',
                    'activity' => $entry->subService?->sub_service ?? 'Actividad no disponible',
                    'customer' => $entry->customer?->name ?? 'Sin cliente asignado',
                    'range' => ($first?->started_at?->format('H:i') ?? '—').' – '.($last?->ended_at?->format('H:i') ?? 'en curso'),
                    'seconds' => $seconds,
                    'duration' => $clock($seconds),
                    'running' => $running,
                    'date' => \Illuminate\Support\Str::ucfirst($day->locale('es')->isoFormat('D [de] MMMM [de] YYYY')),
                    'intervals' => $intervals->map(fn ($interval): array => [
                        'day' => $interval->started_at->toDateString() === $day->toDateString() ? '' : $this->shortDay($interval->started_at->toDateString()),
                        'start' => $this->panelClock($interval->started_at),
                        'end' => $interval->ended_at ? $this->panelClock($interval->ended_at) : 'En curso',
                    ])->all(),
                ];
            })
            ->sortBy([['day', 'desc'], ['sort', 'asc']])
            ->groupBy('day')
            ->map(fn (Collection $rows): array => [
                'day' => $rows->first()['day'],
                'label' => $rows->first()['day_label'],
                'total' => $clock((int) $rows->sum('seconds')),
                'rows' => $rows->values()->all(),
            ])
            ->values()
            ->all();
    }

    /** @return Collection<int, User> */
    private function groupCollaborators(): Collection
    {
        return User::query()
            ->whereDoesntHave('role', fn ($q) => $q->where('role', 'Administrador'))
            ->with([
                'activeOrganizationalProfile.jobPosition:id,name',
                'activeOrganizationalProfile.physicalArea:id,name',
                'superiors:id,name,last_name',
            ])
            ->orderBy('name')
            ->orderBy('last_name')
            ->get();
    }

    /** @return Collection<int, array{id:int, name:string}> */
    private function groupDirectory(): Collection
    {
        return collect($this->groupCollaboratorDirectory);
    }

    /** @return Collection<int, array{id:int, name:string}> */
    private function selectedGroupDirectory(): Collection
    {
        $ids = array_map('intval', $this->selectedCollaboratorIds);

        return $this->groupDirectory()->whereIn('id', $ids)->values();
    }

    /** @return Collection<int, array{id:int, name:string}> */
    private function reportedGroupDirectory(): Collection
    {
        return $this->groupDirectory()->whereIn('id', array_map('intval', $this->reportedCollaboratorIds))->values();
    }

    /** @return Collection<int, User> */
    private function exportableReportedUsers(): Collection
    {
        abort_unless(Gate::allows('view-time-admin'), 403);

        $ids = $this->reportedGroupDirectory()->pluck('id')->all();
        $users = User::whereIn('id', $ids)
            ->with([
                'activeOrganizationalProfile.jobPosition:id,name',
                'activeOrganizationalProfile.physicalArea:id,name',
            ])
            ->orderBy('name')
            ->get(['id', 'name', 'last_name']);

        if (! $this->groupReportIsCurrent || $users->isEmpty()) {
            $this->addError('selectedCollaboratorIds', 'Genera el informe con al menos un colaborador antes de descargarlo.');
            abort(422);
        }

        return $users;
    }

    /** @param list<int> $ids */
    private function addToGroupSelection(array $ids): void
    {
        $this->selectedCollaboratorIds = array_values(array_unique(array_merge(
            array_map('intval', $this->selectedCollaboratorIds),
            array_map('intval', $ids),
        )));
        $this->groupReportIsCurrent = false;
    }

    private function localToday(): string
    {
        return Carbon::now($this->moduleTimezone())->toDateString();
    }

    private function moduleTimezone(): string
    {
        $timezone = (string) config('app.timezone', 'America/Mexico_City');

        return $timezone === 'UTC' ? 'America/Mexico_City' : $timezone;
    }

    private function editableReportedEntry(int $entryId): TimeEntry
    {
        // Se pueden editar las actividades del informe generado y las de la persona con el panel abierto
        $userIds = $this->groupReportIsCurrent ? array_map('intval', $this->reportedCollaboratorIds) : [];

        if ($this->panelUserId !== null) {
            $userIds[] = $this->panelUserId;
        }

        abort_unless($userIds !== [], 404);

        $timezone = $this->moduleTimezone();
        $start = Carbon::parse($this->from, $timezone)->startOfDay();
        $end = Carbon::parse($this->to, $timezone)->endOfDay();

        return TimeEntry::query()
            ->whereKey($entryId)
            ->whereIn('user_id', array_values(array_unique($userIds)))
            ->where(function ($query) use ($start, $end) {
                // La que está corriendo se puede atender aunque quede fuera del periodo
                $query->whereBetween('entry_date', [$start->toDateString(), $end->toDateString()])
                    ->orWhereHas('intervals', fn ($intervals) => $intervals->whereNull('ended_at'))
                    ->orWhereHas('intervals', fn ($intervals) => $intervals
                        ->where('started_at', '<=', $end->toDateTimeString())
                        ->where(fn ($range) => $range->whereNull('ended_at')->orWhere('ended_at', '>=', $start->toDateTimeString())));
            })
            ->with(['intervals', 'subService:id,sub_service'])
            ->firstOrFail();
    }

    private function activitySnapshot(TimeEntry $entry): array
    {
        $customer = Customer::withoutGlobalScopes()->find($entry->customer_id);

        return [
            'entry_date' => $entry->entry_date?->toDateString(),
            'customer_id' => (int) $entry->customer_id,
            'customer' => $customer ? trim($customer->name.' '.$customer->last_name) : 'Sin cliente asignado',
            'sub_service_id' => (int) $entry->sub_service_id,
            'activity' => (string) (SubService::withoutGlobalScopes()->whereKey($entry->sub_service_id)->value('sub_service') ?? 'Actividad no disponible'),
            'total_duration_seconds' => (int) $entry->total_duration_seconds,
            'status' => (int) $entry->status,
            'intervals' => $entry->intervals->map(fn ($interval) => [
                'id' => $interval->id,
                'started_at' => optional($interval->started_at)->toDateTimeString(),
                'ended_at' => optional($interval->ended_at)?->toDateTimeString(),
            ])->values()->all(),
        ];
    }
}
