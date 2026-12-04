<?php

namespace App\Livewire\TimeControl\Admin;

use App\Models\User;
use App\Models\TimeEntry;
use App\Models\TimeEntryAudit;
use App\Services\Reports\ReportData;
use App\Services\Reports\ReportExportManager;
use App\Services\Reports\ReportSection;
use App\Services\TimeControl\TimeReportService;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;
use Illuminate\Support\Collection;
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

    public bool $showActivityEditModal = false;

    public ?int $editingActivityId = null;

    public string $editingActivityName = '';

    public string $activityStartTime = '';

    public string $activityEndTime = '';

    public string $activityCorrectionComment = '';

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

    public function openActivityEditModal(int $entryId): void
    {
        abort_unless(Gate::allows('correct-time-tracking'), 403);

        $this->resetErrorBag();
        $this->errorToastVersion++;

        $entry = $this->editableReportedEntry($entryId);
        $intervals = $entry->intervals->sortBy('started_at')->values();
        $first = $intervals->first();
        $last = $intervals->sortByDesc('id')->first();

        if (! $first || ! $last || ! $last->ended_at) {
            $this->addError('activityEdit', 'La actividad debe estar finalizada antes de corregir sus horas.');
            return;
        }

        $this->resetValidation();
        $this->editingActivityId = $entry->id;
        $this->editingActivityName = $entry->subService?->sub_service ?? 'Actividad';
        $this->activityStartTime = $first->started_at->format('H:i:s');
        $this->activityEndTime = $last->ended_at->format('H:i:s');
        $this->activityCorrectionComment = '';
        $this->showActivityEditModal = true;
    }

    public function closeActivityEditModal(): void
    {
        $this->reset([
            'showActivityEditModal', 'editingActivityId', 'editingActivityName',
            'activityStartTime', 'activityEndTime', 'activityCorrectionComment',
        ]);
        $this->resetValidation();
    }

    public function saveActivityTimes(): void
    {
        abort_unless(Gate::allows('correct-time-tracking'), 403);

        $this->activityCorrectionComment = trim($this->activityCorrectionComment);

        $this->validate([
            'editingActivityId' => ['required', 'integer'],
            'activityStartTime' => ['required', 'date_format:H:i:s'],
            'activityEndTime' => ['required', 'date_format:H:i:s'],
            'activityCorrectionComment' => ['required', 'string', 'min:5', 'max:500'],
        ], [
            'activityStartTime.required' => 'Escribe la hora de inicio.',
            'activityStartTime.date_format' => 'La hora de inicio debe incluir horas, minutos y segundos.',
            'activityEndTime.required' => 'Escribe la hora de fin.',
            'activityEndTime.date_format' => 'La hora de fin debe incluir horas, minutos y segundos.',
            'activityCorrectionComment.required' => 'Escribe el motivo de la corrección.',
            'activityCorrectionComment.min' => 'El motivo debe tener al menos 5 caracteres.',
            'activityCorrectionComment.max' => 'El motivo no puede pasar de 500 caracteres.',
        ]);

        $entry = $this->editableReportedEntry((int) $this->editingActivityId);
        $oldValues = $this->activitySnapshot($entry);

        DB::transaction(function () use ($entry, $oldValues): void {
            $entry->refresh()->load('intervals');
            $intervals = $entry->intervals->sortBy('started_at')->values();
            $first = $intervals->first();
            $last = $intervals->sortByDesc('id')->first();

            abort_unless($first && $last && $last->ended_at, 422, 'La actividad ya no está disponible para edición.');

            // Conserva la fecha y zona horaria con las que Eloquent hidrató el
            // intervalo; el input solamente reemplaza la porción de hora.
            $newStart = $first->started_at->copy()->setTimeFromTimeString($this->activityStartTime);
            $newEnd = $last->ended_at->copy()->setTimeFromTimeString($this->activityEndTime);

            if ($newEnd->lessThanOrEqualTo($newStart)) {
                $this->addError('activityEndTime', 'La hora de fin debe ser posterior a la hora de inicio.');
                return;
            }
            if ($first->ended_at && $newStart->greaterThanOrEqualTo($first->ended_at)) {
                $this->addError('activityStartTime', 'La hora de inicio debe ser anterior al cierre de su primer intervalo.');
                return;
            }
            if ($newEnd->lessThanOrEqualTo($last->started_at)) {
                $this->addError('activityEndTime', 'La hora de fin debe ser posterior al inicio de su último intervalo.');
                return;
            }

            $first->started_at = $newStart;
            $first->save();
            $last->ended_at = $newEnd;
            $last->save();

            $entry->load('intervals');
            $entry->total_duration_seconds = $entry->calculateEffectiveSeconds();
            $entry->save();

            $entry->audits()->create([
                'admin_id' => auth()->id(),
                'old_values' => $oldValues,
                'new_values' => $this->activitySnapshot($entry->fresh('intervals')),
                'reason' => $this->activityCorrectionComment,
            ]);
        });

        if ($this->getErrorBag()->isNotEmpty()) {
            return;
        }

        $this->closeActivityEditModal();
        $this->changeHistoryLoaded = false;
        $message = 'La actividad se actualizó y las horas efectivas fueron recalculadas.';
        session()->flash('success', $message);
        $this->dispatch('notify', message: $message);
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

        return view('livewire.time-control.admin.informe-general-horas', [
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

            return $this->changeRecord([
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

        // En la tabla va solo de la primera hora de inicio a la última de fin; el PDF lleva todos los intervalos
        $range = fn (array $intervals): string => $intervals === [] ? 'Sin horario' : $time($start($intervals)).' – '.$time($end($intervals));

        return $change + [
            'range_before' => $range($oldIntervals),
            'range_after' => $range($newIntervals),
            'intervals_before' => $lines($oldIntervals),
            'intervals_after' => $lines($newIntervals),
            'duration_before' => $duration($oldSeconds),
            'duration_after' => $duration($newSeconds),
            'kinds' => array_values(array_filter([
                $start($oldIntervals) !== $start($newIntervals) ? 'start' : null,
                $end($oldIntervals) !== $end($newIntervals) ? 'end' : null,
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
            implode(' | ', $change['intervals_before']).' ('.$change['duration_before'].')',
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
        abort_unless($this->groupReportIsCurrent && $this->reportedCollaboratorIds !== [], 404);

        $timezone = $this->moduleTimezone();
        $start = Carbon::parse($this->from, $timezone)->startOfDay();
        $end = Carbon::parse($this->to, $timezone)->endOfDay();

        return TimeEntry::query()
            ->whereKey($entryId)
            ->whereIn('user_id', array_map('intval', $this->reportedCollaboratorIds))
            ->where(function ($query) use ($start, $end) {
                $query->whereBetween('entry_date', [$start->toDateString(), $end->toDateString()])
                    ->orWhereHas('intervals', fn ($intervals) => $intervals
                        ->where('started_at', '<=', $end->toDateTimeString())
                        ->where(fn ($range) => $range->whereNull('ended_at')->orWhere('ended_at', '>=', $start->toDateTimeString())));
            })
            ->with(['intervals', 'subService:id,sub_service'])
            ->firstOrFail();
    }

    private function activitySnapshot(TimeEntry $entry): array
    {
        return [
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
