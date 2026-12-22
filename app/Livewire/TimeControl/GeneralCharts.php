<?php

namespace App\Livewire\TimeControl;

use App\Models\GeneralChartQuery;
use App\Models\TimeEntry;
use App\Models\User;
use App\Services\ManagerControl\ClockComparison;
use App\Services\ManagerControl\LegacyEmployeeResolver;
use App\Services\ManagerControl\ManagerControlException;
use App\Services\ManagerControl\ManagerControlRepository;
use App\Services\TimeControl\WorkCalendar;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;

/**
 * Gráficos Generales: una sola pantalla con las gráficas del Cronómetro, del Reloj Checador y de ManagerControl (una pestaña por
 * fuente, con la misma persona y el mismo periodo) y el historial de las consultas hechas. Los datos de las tres fuentes solo se
 * leen; lo único que se guarda es el historial de consultas.
 */
class GeneralCharts extends Component
{
    private const SECTIONS = ['cron', 'clock', 'mc', 'history'];

    /** Colaborador del CRM que se grafica (solo lo elige el administrador; los demás se ven a sí mismos). */
    public string $userId = '';

    /** Pestaña visible. */
    public string $section = 'cron';

    public string $from = '';

    public string $to = '';

    // Filtros de la gráfica «Por día» del Cronómetro y de ManagerControl (vacío = todos).
    public string $cronClient = '';

    public string $cronActivity = '';

    public string $mcClient = '';

    public string $mcActivity = '';

    /** Cambia con cada consulta para que el aviso emergente de error vuelva a mostrarse. */
    public int $errorSeq = 0;

    /** No se pudo guardar la consulta en el historial: se avisa en pantalla. */
    public bool $historyFailed = false;
    /** La consulta que se quiso abrir desde el historial ya no existe (se avisa con un error). */
    public bool $queryMissing = false;

    public function mount(): void
    {
        abort_unless(Gate::allows('view-time-productivity'), 403);

        $this->from = $this->defaultFrom();
        $this->to = $this->today();

        // El administrador empieza con el colaborador que más tiempo registró en el periodo.
        if ($this->isAdmin()) {
            $busiest = TimeEntry::query()
                ->whereDate('entry_date', '>=', $this->from)->whereDate('entry_date', '<=', $this->to)
                ->selectRaw('user_id, SUM(total_duration_seconds) AS seconds')
                ->groupBy('user_id')
                ->orderByDesc('seconds')
                ->value('user_id');
            $this->userId = $busiest ? (string) $busiest : '';
        }
    }

    public function updatedFrom(): void
    {
        $this->from = $this->validDate($this->from, $this->defaultFrom());
    }

    public function updatedTo(): void
    {
        $this->to = $this->validDate($this->to, $this->today());
    }

    public function showSection(string $section): void
    {
        $this->section = in_array($section, self::SECTIONS, true) ? $section : 'cron';
        $this->historyFailed = false;
        $this->queryMissing = false;
        $this->errorSeq++;
    }

    /** Al cambiar de colaborador se limpian los filtros (los clientes y actividades son otros) y queda en el historial. */
    public function updatedUserId(): void
    {
        if (! $this->isAdmin()) {
            $this->userId = '';

            return;
        }
        $this->resetFilters();
        $this->remember();
    }

    public function apply(): void
    {
        if ($this->from > $this->to) {
            [$this->from, $this->to] = [$this->to, $this->from];
        }
        $this->resetFilters();
        $employeeId = $this->mcEmployee()['employee']['id'] ?? null;
        if ($employeeId !== null) {
            Cache::forget($this->mcCacheKey((int) $employeeId));
        }
        $this->remember();
    }

    /**
     * Abre en las gráficas el periodo de una consulta del historial (solo las que la persona puede ver), en la fuente
     * elegida. No crea otra consulta: la del historial ya existe.
     */
    public function openQuery(int $id, string $source = 'cron'): void
    {
        $query = $this->visibleQueries()->find($id);
        if ($query === null) {
            $this->queryMissing = true;
            $this->errorSeq++;

            return;
        }
        if ($this->isAdmin()) {
            $this->userId = (string) $query->subject_user_id;
        }
        $this->from = $query->date_from->toDateString();
        $this->to = $query->date_to->toDateString();
        $this->resetFilters();
        $this->showSection(in_array($source, ['cron', 'clock', 'mc'], true) ? $source : 'cron');
    }

    public function render()
    {
        $subject = $this->subject();
        $users = $this->isAdmin()
            // Sin los bots del CRM: no registran tiempo
            ? User::query()->where('email', 'not like', '%@sistema.local')->orderBy('name')->orderBy('last_name')
                ->get(['id', 'name', 'last_name', 'employee_id', 'profile_photo_path', 'gender'])
                ->map(fn (User $user) => [
                    'value' => (string) $user->id,
                    'label' => trim($user->name.' '.($user->last_name ?? '')),
                    'code' => filled($user->employee_id) ? 'ID '.$user->employee_id : 'Sin ID',
                    'avatar' => (string) $user->avatarUrl(),
                ])
                ->values()
                ->all()
            : [];

        $mcAllowed = $this->mcAllowed();
        if ($this->section === 'mc' && ! $mcAllowed) {
            $this->section = 'cron';
        }

        return view('livewire.time-control.general-charts', [
            'isAdmin' => $this->isAdmin(),
            'users' => $users,
            'subject' => $subject,
            'mcAllowed' => $mcAllowed,
            // Solo se consulta la fuente que se está viendo
            'data' => match ($this->section) {
                'clock' => $this->clockData($subject),
                'mc' => $this->mcData(),
                'history' => null,
                default => $this->cronData($subject),
            },
            'history' => $this->section === 'history' ? $this->historyRows() : [],
        ])->layout('layouts.app');
    }

    private function resetFilters(): void
    {
        $this->cronClient = $this->cronActivity = $this->mcClient = $this->mcActivity = '';
        $this->historyFailed = false;
        $this->errorSeq++;
    }

    /** Guarda la consulta. Repetir la misma que la anterior solo actualiza su fecha y sus totales. */
    private function remember(): void
    {
        $subject = $this->subject();
        if ($subject === null) {
            return;
        }

        try {
            $clock = $this->clockDays($subject);
            $mc = $this->mcData();
            $values = [
                'user_id' => (int) auth()->id(),
                'subject_user_id' => $subject->id,
                'date_from' => $this->from,
                'date_to' => $this->to,
                'cron_seconds' => (int) array_sum(array_column($this->cronRows($subject), 'seconds')),
                'clock_seconds' => $clock['state'] === 'ok' ? (int) array_sum(array_column($clock['days'], 'seconds')) : null,
                'mc_seconds' => $mc['state'] === 'ok' ? $mc['total'] : null,
            ];
            $last = GeneralChartQuery::query()->where('user_id', auth()->id())->latest('updated_at')->latest('id')->first();
            if ($last && (int) $last->subject_user_id === $subject->id && $last->date_from->toDateString() === $this->from && $last->date_to->toDateString() === $this->to) {
                $last->fill($values)->touch();

                return;
            }
            GeneralChartQuery::query()->create($values);
        } catch (\Throwable $e) {
            report($e);
            $this->historyFailed = true;
        }
    }

    /** El administrador ve todas las consultas; los demás, solo las suyas. */
    private function visibleQueries()
    {
        return GeneralChartQuery::query()->when(! $this->isAdmin(), fn ($query) => $query->where('user_id', auth()->id())->where('subject_user_id', auth()->id()));
    }

    /** Las 100 consultas más recientes, listas para la tabla. */
    private function historyRows(): array
    {
        $name = fn (?User $user) => $user ? trim($user->name.' '.($user->last_name ?? '')) : 'Usuario no disponible';

        return $this->visibleQueries()->with(['viewer', 'subject'])->latest('updated_at')->latest('id')->limit(100)->get()
            ->map(function (GeneralChartQuery $query) use ($name) {
                $when = $query->updated_at->copy()->setTimezone($this->timezone());

                return [
                    'id' => $query->id,
                    'person' => $name($query->subject),
                    'code' => filled($query->subject?->employee_id) ? 'ID '.$query->subject->employee_id : 'Sin ID',
                    'avatar' => (string) $query->subject?->avatarUrl(),
                    'subject' => (int) $query->subject_user_id,
                    'viewer' => $name($query->viewer),
                    'when' => $when->format('d/m/Y H:i'),
                    'from' => $query->date_from->format('d/m/Y'),
                    'to' => $query->date_to->format('d/m/Y'),
                    'cron' => $query->cron_seconds,
                    'clock' => $query->clock_seconds,
                    'mc' => $query->mc_seconds,
                ];
            })
            ->all();
    }

    /** Usuario del CRM que se grafica: el propio, o el que eligió el administrador. */
    private function subject(): ?User
    {
        if (! $this->isAdmin()) {
            return auth()->user();
        }

        return ctype_digit($this->userId) ? User::query()->find((int) $this->userId) : null;
    }

    /** @return list<array{date: string, client_key: string, client: string, activity_key: string, activity: string, seconds: int}> */
    private function cronRows(User $user): array
    {
        return TimeEntry::query()
            ->where('user_id', $user->id)
            ->whereDate('entry_date', '>=', $this->from)->whereDate('entry_date', '<=', $this->to)
            ->with(['intervals', 'customer', 'subService'])
            ->get()
            ->map(fn (TimeEntry $entry) => [
                'date' => $entry->entry_date->format('Y-m-d'),
                'client_key' => (string) $entry->customer_id,
                'client' => (string) ($entry->customer->name ?? 'Sin cliente'),
                'activity_key' => (string) $entry->sub_service_id,
                'activity' => (string) ($entry->subService->sub_service ?? 'Sin actividad'),
                'seconds' => (int) $entry->calculateEffectiveSeconds(),
            ])
            ->all();
    }

    private function cronData(?User $user): array
    {
        $rows = $user ? $this->cronRows($user) : [];

        return $this->charts($rows, $this->cronClient, $this->cronActivity) + ['state' => $user ? 'ok' : 'no_user'];
    }

    /**
     * Lo que marca el reloj checador cada día (mismo cálculo que el módulo Reloj Checador). Solo lectura.
     *
     * @return array{state: string, days: array<string, array{seconds: int, review: bool, marks: int}>}
     */
    private function clockDays(?User $user): array
    {
        try {
            return app(ClockComparison::class)->days($user, $this->from, $this->to);
        } catch (\Throwable $e) {
            report($e);

            return ['state' => 'error', 'days' => []];
        }
    }

    /** Gráficas del Reloj Checador: tiempo por día (los días por revisar se marcan) y por semana. */
    private function clockData(?User $user): array
    {
        $clock = $this->clockDays($user);
        $days = $clock['days'];
        $rows = array_map(fn (string $date) => ['date' => $date, 'seconds' => $days[$date]['seconds']], array_keys($days));
        $day = $this->perDay(collect($rows));
        $day['review'] = array_map(fn (string $date) => (bool) ($days[$date]['review'] ?? false), $day['isoDates']);

        $weeks = [];
        foreach ($day['isoDates'] as $index => $date) {
            $monday = Carbon::parse($date)->startOfWeek(Carbon::MONDAY);
            // «key»: el primer día de la semana dentro del periodo, para abrir su detalle al tocar la barra
            $weeks[$monday->toDateString()] ??= ['label' => 'Semana del '.$monday->format('d/m'), 'key' => $date, 'seconds' => 0];
            $weeks[$monday->toDateString()]['seconds'] += $day['values'][$index];
        }

        return [
            'state' => $clock['state'],
            'total' => $day['total'],
            'day' => $day,
            'weeks' => ['kind' => 'rank', 'filter' => 'week', 'labels' => array_column($weeks, 'label'), 'values' => array_column($weeks, 'seconds'), 'keys' => array_column($weeks, 'key'), 'total' => $day['total']],
            'worked' => count(array_filter($days, fn (array $row) => $row['marks'] > 0)),
            'review' => count(array_filter($day['review'])),
            // Detalle de cada día: la hora de cada chequeo
            'details' => array_map(fn (array $row) => ['times' => $row['times'] ?? [], 'review' => (bool) $row['review']], $days),
        ];
    }

    private function mcAllowed(): bool
    {
        return $this->isAdmin() ? Gate::allows('view-legacy-managercontrol') : Gate::allows('view-legacy-own-hours');
    }

    /** @return array{status: string, employee: ?array{id: int, name: string}} */
    private function mcEmployee(): array
    {
        $subject = $this->subject();
        if (! $this->mcAllowed()) {
            return ['status' => 'no_access', 'employee' => null];
        }
        if ($subject === null) {
            return ['status' => 'no_user', 'employee' => null];
        }

        try {
            return app(LegacyEmployeeResolver::class)->forUser($subject);
        } catch (ManagerControlException $e) {
            report($e);

            return ['status' => 'error', 'employee' => null];
        }
    }

    private function mcCacheKey(int $employeeId, ?string $from = null, ?string $to = null): string
    {
        return 'general-charts:mc:'.hash('sha256', serialize([config('managercontrol.host'), config('managercontrol.database'), $employeeId, $from ?? $this->from, $to ?? $this->to]));
    }

    /** Horas de ManagerControl de un colaborador en un rango (se guardan 60 segundos para no repetir la consulta). */
    private function mcRows(int $employeeId, string $from, string $to): array
    {
        $legacy = Cache::remember($this->mcCacheKey($employeeId, $from, $to), now()->addSeconds(60),
            fn (): array => app(ManagerControlRepository::class)->workedHours($employeeId, $from, $to));

        return array_map(fn (array $row) => [
            'date' => $row['date'],
            'client_key' => $row['customer'],
            'client' => $row['customer'],
            'activity_key' => $row['activity'],
            'activity' => $row['activity'],
            'seconds' => (int) $row['seconds'],
        ], $legacy);
    }

    private function mcData(): array
    {
        $match = $this->mcEmployee();
        $employee = $match['employee'] ?? null;
        $state = $employee ? 'ok' : ($match['status'] === 'no_access' || $match['status'] === 'no_user' || $match['status'] === 'error' ? $match['status'] : 'no_employee');
        $rows = [];

        if ($employee) {
            try {
                $rows = $this->mcRows((int) $employee['id'], $this->from, $this->to);
            } catch (ManagerControlException $e) {
                report($e);
                $state = 'error';
            }
        }

        return $this->charts($rows, $this->mcClient, $this->mcActivity) + ['state' => $state, 'employee' => $employee['name'] ?? null];
    }

    /**
     * Las tres gráficas del Cronómetro o de ManagerControl y las opciones de sus filtros.
     *
     * @param  list<array{date: string, client_key: string, client: string, activity_key: string, activity: string, seconds: int}>  $rows
     */
    private function charts(array $rows, string $client, string $activity): array
    {
        $rows = collect($rows);
        $total = (int) $rows->sum('seconds');

        $clients = $rows->groupBy('client_key')
            ->map(fn ($group, $key) => ['value' => (string) $key, 'label' => $group->first()['client'], 'seconds' => (int) $group->sum('seconds')])
            ->sortByDesc('seconds')->values();
        $activities = $rows->groupBy('activity_key')
            ->map(fn ($group, $key) => ['value' => (string) $key, 'label' => $group->first()['activity'], 'seconds' => (int) $group->sum('seconds')])
            ->sortByDesc('seconds')->values();

        // Los filtros por cliente y actividad solo afectan a la gráfica «Por día»
        $filter = fn ($collection) => $collection
            ->when($client !== '', fn ($c) => $c->where('client_key', $client))
            ->when($activity !== '', fn ($c) => $c->where('activity_key', $activity));
        $filtered = $filter($rows);

        return [
            'total' => $total,
            'day' => $this->perDay($filtered),
            // «filter» y «keys»: al tocar una barra del becario se filtra «Por día» por ese cliente o esa actividad
            'clients' => $this->ranking($clients, $total) + ['filter' => 'Client'],
            'activities' => $this->ranking($activities, $total) + ['filter' => 'Activity'],
            'clientOptions' => $clients->map(fn ($c) => ['value' => $c['value'], 'label' => $c['label']])->all(),
            'activityOptions' => $activities->map(fn ($a) => ['value' => $a['value'], 'label' => $a['label']])->all(),
            // Detalle de cada día (con el mismo filtro que «Por día»): cliente y actividad sumados, de más a menos tiempo
            'details' => $filtered->groupBy('date')
                ->map(fn ($day) => $day->groupBy(fn ($row) => $row['client_key'].'|'.$row['activity_key'])
                    ->map(fn ($group) => ['client' => $group->first()['client'], 'activity' => $group->first()['activity'], 'seconds' => (int) $group->sum('seconds')])
                    ->sortByDesc('seconds')->values()->all())
                ->all(),
        ];
    }

    /**
     * Todos los días del periodo, también los domingos y los que no tienen tiempo. Los inhábiles (y los domingos) llevan su
     * nombre en «off»: sin tiempo no cuentan como días del periodo.
     */
    private function perDay($rows): array
    {
        $calendar = app(WorkCalendar::class);
        $byDate = $rows->groupBy('date')->map(fn ($group) => (int) $group->sum('seconds'));
        $labels = [];
        $values = [];
        $isoDates = [];
        $off = [];
        for ($day = Carbon::parse($this->from); $day->lte(Carbon::parse($this->to)); $day->addDay()) {
            $seconds = (int) ($byDate[$day->toDateString()] ?? 0);
            $labels[] = $day->format('d/m');
            $isoDates[] = $day->toDateString();
            $values[] = $seconds;
            $off[] = $calendar->holiday($day) ?? ($day->isSunday() ? 'Domingo' : null);
        }
        $total = array_sum($values);
        // El promedio no cuenta los domingos ni los inhábiles sin tiempo
        $counted = count(array_filter(array_keys($values), fn ($i) => $values[$i] > 0 || $off[$i] === null));

        return [
            'kind' => 'day',
            // Para nombrar las semanas desde la actual («Esta semana», «Semana pasada»…)
            'today' => $this->today(),
            'labels' => $labels,
            'isoDates' => $isoDates,
            'values' => $values,
            'off' => $off,
            'average' => $counted > 0 ? (int) round($total / $counted) : 0,
            'total' => $total,
        ];
    }

    /** Las 10 primeras posiciones y el resto sumado en «Otros», para que la gráfica se lea completa. */
    private function ranking($items, int $total): array
    {
        $top = $items->take(10);
        $rest = (int) $items->skip(10)->sum('seconds');
        $labels = $top->pluck('label')->all();
        $values = $top->pluck('seconds')->map(fn ($s) => (int) $s)->all();
        $keys = $top->map(fn ($item) => isset($item['value']) ? (string) $item['value'] : null)->all();
        if ($rest > 0) {
            $labels[] = 'Otros ('.($items->count() - 10).')';
            $values[] = $rest;
            $keys[] = null;
        }

        return ['kind' => 'rank', 'labels' => $labels, 'values' => $values, 'keys' => $keys, 'total' => $total];
    }

    private function isAdmin(): bool
    {
        return (bool) auth()->user()?->isAdmin();
    }

    private function defaultFrom(): string
    {
        return Carbon::parse($this->today())->subDays(14)->toDateString();
    }

    private function validDate(string $value, string $fallback): string
    {
        return Carbon::hasFormat($value, 'Y-m-d') ? $value : $fallback;
    }

    private function today(): string
    {
        return Carbon::now($this->timezone())->toDateString();
    }

    private function timezone(): string
    {
        $timezone = (string) config('app.timezone', 'America/Mexico_City');

        return $timezone === 'UTC' ? 'America/Mexico_City' : $timezone;
    }
}
