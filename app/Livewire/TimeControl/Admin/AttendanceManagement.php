<?php

namespace App\Livewire\TimeControl\Admin;

use App\Models\User;
use App\Services\ReferenceDataCache;
use App\Services\Reports\ReportExportManager;
use App\Services\TimeControl\MissingMarkPredictor;
use App\Services\TimeControl\AttendanceDayChangedException;
use App\Services\TimeControl\AttendanceExportService;
use App\Services\TimeControl\AttendanceService;
use App\Services\TimeControl\AttendanceSettingsService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\On;
use Livewire\Component;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AttendanceManagement extends Component
{
    public $searchCollaborator = '';

    public $userId = null;

    public $from;

    public $to;

    public $searched = false;

    /** @var list<int> */
    public array $selectedReportUserIds = [];

    /** @var list<int> */
    public array $reportedUserIds = [];

    public bool $selectionReportIsCurrent = false;

    public string $reportSection = 'prepare';

    /** @var array<int, array<string, mixed>> */
    public array $changeHistory = [];

    public bool $changeHistoryLoaded = false;

    public bool $changeHistoryIsExample = false;

    public ?int $activeReportUserId = null;

    public ?string $lastReportGeneratedAt = null;

    public int $errorToastVersion = 0;

    public bool $showEmployeeIdModal = false;

    public bool $employeeIdSuggestionsRequested = false;

    public ?int $editingEmployeeUserId = null;

    public string $editingEmployeeName = '';

    public string $editingEmployeePhoto = '';

    public string $editingEmployeeId = '';

    public $editingHourlyRate = 20.00;

    public $editingFoodAllowance = 50.00;

    // Tarifas generales editables por el admin
    public $generalHourlyRate = 20.00;

    public $generalBonusAmount = 50.00;

    public $employeeId = '';

    // Modal de ajuste por día
    public $showAttendanceModal = false;

    public $selectedDate = '';

    public $selectedEmployeeName = '';

    public $modalHourlyRate = 0.00;

    public $modalBonusAmount = 50.00;

    public $modalExtraBonusAmount = 0.00;

    public bool $selectedDateIsWeekend = false;

    public float $modalCalculatedBasePay = 0.0;

    public float $modalCalculatedTotal = 0.0;

    /** @var list<string> */
    public array $modalMarks = [];

    /** Jornadas completas anteriores de la persona consultada: con ellas se estima el chequeo que falta en un día impar. */
    public array $markHistory = [];

    /** @var list<string> */
    public array $originalModalMarks = [];

    public string $modalChangeComment = '';

    /** Panel de la jornada: «edit» (marcas y pagos del día) o «delete» (quitar ajustes o quitar la jornada del informe). */
    public string $dayPanelSection = 'edit';

    /** Pago base fijo del día (opcional): si se llena, reemplaza a horas × pago por hora. */
    public $modalDailyPayAmount = '';

    /** @var list<string> Marcas tal como llegaron del reloj (referencia; nunca se modifican) */
    public array $modalDeviceMarks = [];

    /** Versión del ajuste al abrir el panel: si cambia antes de guardar, otra persona editó el día. */
    public string $dayStamp = '';

    public bool $selectedDayExcluded = false;

    public bool $selectedDayModified = false;

    public string $selectedEmployeePhoto = '';

    // Apartado «Agregar»: una jornada completa en un día que el reloj no tiene
    public string $newDayDate = '';

    /** @var list<string> */
    public array $newDayMarks = ['', ''];

    public $newDayHourlyRate = 0.0;

    public $newDayBonusAmount = 0.0;

    public $newDayExtraBonusAmount = 0.0;

    public $newDayDailyPayAmount = '';

    public float $newDayCalculatedTotal = 0.0;

    /** @var array<int, array<string, mixed>> */
    public $payrollRows = [];

    /** @var array<string, string> */
    public $totalsFooter = [];

    public function mount(): void
    {
        $this->authorizeAccess();
        $this->from = Carbon::now()->subDays(15)->toDateString();
        $this->to = Carbon::now()->toDateString();
        $this->lastReportGeneratedAt = Carbon::now()->subDay()->format('d/m/Y H:i');

        // Entra marcada la primera persona de la lista (el mismo orden por nombre con el que se pintan); se puede quitar
        $firstReportUserId = $this->reportUsersQuery()
            ->orderBy('name')
            ->orderBy('last_name')
            ->value('id');
        $this->selectedReportUserIds = $firstReportUserId !== null ? [(int) $firstReportUserId] : [];
    }

    public function clearCollaborator(): void
    {
        $this->userId = null;
        $this->searchCollaborator = '';
        $this->employeeId = '';
        $this->searched = false;
        $this->payrollRows = [];
        $this->totalsFooter = [];
    }

    public function selectAllReportUsers(): void
    {
        $this->selectedReportUserIds = $this->reportUsersQuery()
            ->orderBy('name')
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
        $this->selectionReportIsCurrent = false;
    }

    public function clearReportSelection(): void
    {
        $this->selectedReportUserIds = [];
        $this->reportedUserIds = [];
        $this->activeReportUserId = null;
        $this->selectionReportIsCurrent = false;
        $this->clearCollaborator();
        $this->resetErrorBag('selectedReportUserIds');
    }

    public function updatedSelectedReportUserIds(): void
    {
        $this->selectionReportIsCurrent = false;
        $this->resetErrorBag('selectedReportUserIds');
    }

    public function updatedFrom(): void
    {
        $this->selectionReportIsCurrent = false;
    }

    public function updatedTo(): void
    {
        $this->selectionReportIsCurrent = false;
    }

    /** Al guardar la ficha del organigrama abierta desde aquí, se vuelve a dibujar con el ID y los pagos nuevos. */
    #[On('user-ficha-saved')]
    public function refreshAfterUserFicha(): void
    {
        app(ReferenceDataCache::class)->forgetEmployeeSuggestions();
    }

    public function openEmployeeIdModal(int $userId, AttendanceSettingsService $settingsService): void
    {
        abort_unless(Gate::allows('view-time-admin'), 403);

        $user = User::query()->with('activeOrganizationalProfile')->findOrFail($userId);

        $this->editingEmployeeUserId = $user->id;
        $this->editingEmployeeName = trim($user->name.' '.$user->last_name);
        $this->editingEmployeePhoto = (string) $user->avatarUrl();
        $this->editingEmployeeId = (string) $user->employee_id;
        $profile = $user->activeOrganizationalProfile;
        $settings = filled($user->employee_id)
            ? $settingsService->getSettings(
                (string) $user->employee_id,
                $profile ? (float) $profile->hourly_rate : null,
                $profile ? (float) $profile->food_allowance : null,
            )
            : [
                'hourly_rate' => $profile ? (float) $profile->hourly_rate : AttendanceSettingsService::DEFAULT_HOURLY_RATE,
                'bonus_amount' => $profile ? (float) $profile->food_allowance : AttendanceSettingsService::DEFAULT_BONUS_AMOUNT,
            ];
        $this->editingHourlyRate = $settings['hourly_rate'];
        $this->editingFoodAllowance = $settings['bonus_amount'];
        $this->employeeIdSuggestionsRequested = false;
        $this->resetErrorBag(['editingEmployeeId', 'editingHourlyRate', 'editingFoodAllowance']);
        $this->showEmployeeIdModal = true;
    }

    public function loadEmployeeIdSuggestions(): void
    {
        abort_unless(Gate::allows('view-time-admin'), 403);

        if ($this->showEmployeeIdModal) {
            $this->employeeIdSuggestionsRequested = true;
        }
    }

    public function closeEmployeeIdModal(): void
    {
        $this->showEmployeeIdModal = false;
        $this->employeeIdSuggestionsRequested = false;
        $this->reset(['editingEmployeeUserId', 'editingEmployeeName', 'editingEmployeePhoto', 'editingEmployeeId']);
        $this->editingHourlyRate = AttendanceSettingsService::DEFAULT_HOURLY_RATE;
        $this->editingFoodAllowance = AttendanceSettingsService::DEFAULT_BONUS_AMOUNT;
        $this->resetErrorBag(['editingEmployeeId', 'editingHourlyRate', 'editingFoodAllowance']);
    }

    public function saveEmployeeId(
        AttendanceService $attendanceService,
        AttendanceSettingsService $settingsService,
    ): void {
        abort_unless(Gate::allows('view-time-admin'), 403);
        abort_unless($this->editingEmployeeUserId, 404);

        $this->editingEmployeeId = trim($this->editingEmployeeId);
        $this->errorToastVersion++;
        $this->validate([
            'editingEmployeeId' => [
                'required',
                'string',
                'max:50',
                Rule::exists('control_de_horas', 'employeeID'),
            ],
            'editingHourlyRate' => ['required', 'numeric', 'min:0'],
            'editingFoodAllowance' => ['required', 'numeric', 'min:0'],
        ], [
            'editingEmployeeId.required' => 'Selecciona o escribe el ID del checador.',
            'editingEmployeeId.exists' => 'El ID indicado no existe en los registros del checador.',
            'editingHourlyRate.required' => 'Indica el pago por hora.',
            'editingHourlyRate.numeric' => 'El pago por hora debe ser un número válido.',
            'editingHourlyRate.min' => 'El pago por hora no puede ser menor a 0.',
            'editingFoodAllowance.required' => 'Indica el pago de comida.',
            'editingFoodAllowance.numeric' => 'El pago de comida debe ser un número válido.',
            'editingFoodAllowance.min' => 'El pago de comida no puede ser menor a 0.',
        ]);

        $user = User::query()->findOrFail($this->editingEmployeeUserId);
        DB::transaction(function () use ($user): void {
            $user->update(['employee_id' => $this->editingEmployeeId]);
            $user->activeOrganizationalProfile()->update([
                'hourly_rate' => (float) $this->editingHourlyRate,
                'food_allowance' => (float) $this->editingFoodAllowance,
            ]);
        });
        $settingsService->saveGeneral(
            $this->editingEmployeeId,
            (float) $this->editingHourlyRate,
            (float) $this->editingFoodAllowance,
            preserveDayOverrides: true,
        );

        $editedUserId = $user->id;
        $this->closeEmployeeIdModal();

        if ($this->activeReportUserId === $editedUserId || $this->userId === $editedUserId) {
            $this->userId = $editedUserId;
            $this->searchAttendance($attendanceService, $settingsService);
        }

        session()->flash('message', 'El ID, pago por hora y comida quedaron sincronizados correctamente.');
    }

    public function generateSelectionReport(
        AttendanceService $attendanceService,
        AttendanceSettingsService $settingsService,
    ): void {
        $this->errorToastVersion++;
        $this->validate([
            'from' => ['required', 'date'],
            'to' => ['required', 'date', 'after_or_equal:from'],
            'selectedReportUserIds' => ['required', 'array', 'min:1'],
            'selectedReportUserIds.*' => ['integer'],
        ], [
            'selectedReportUserIds.required' => 'Selecciona al menos un colaborador para generar el informe.',
            'selectedReportUserIds.min' => 'Selecciona al menos un colaborador para generar el informe.',
        ]);

        $allowedIds = $this->reportUsersQuery()
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
        $this->reportedUserIds = array_values(array_intersect(
            array_values(array_unique(array_map('intval', $this->selectedReportUserIds))),
            $allowedIds,
        ));
        $this->selectionReportIsCurrent = $this->reportedUserIds !== [];

        if ($this->selectionReportIsCurrent) {
            $this->selectReportUser($this->reportedUserIds[0], $attendanceService, $settingsService);
            $this->lastReportGeneratedAt = now()->format('d/m/Y H:i');
            $this->reportSection = 'results';
        }
    }

    public function showPreparationSection(): void
    {
        $this->reportSection = 'prepare';
    }

    public function showResultsSection(
        AttendanceService $attendanceService,
        AttendanceSettingsService $settingsService,
    ): void {
        if (! $this->selectionReportIsCurrent) {
            $this->generateSelectionReport($attendanceService, $settingsService);

            return;
        }

        $this->reportSection = 'results';
    }

    public function showHistorySection(AttendanceSettingsService $settingsService): void
    {
        $this->authorizeAccess();

        if (! $this->changeHistoryLoaded) {
            $employees = $this->reportUsersQuery()
                ->select('id', 'name', 'last_name', 'employee_id', 'profile_photo_path', 'gender')
                ->get();

            $changes = $employees->flatMap(function (User $user) use ($settingsService) {
                return collect($settingsService->changeHistoryForEmployee((string) $user->employee_id))
                    ->map(fn (array $change): array => array_merge($change, [
                        'employee_name' => trim($user->name.' '.$user->last_name),
                        'employee_photo' => $user->avatarUrl(),
                    ]));
            });

            $adminNames = User::query()
                ->whereIn('id', $changes->pluck('admin_id')->filter()->unique()->all())
                ->get(['id', 'name', 'last_name'])
                ->mapWithKeys(fn (User $user): array => [
                    $user->id => trim($user->name.' '.$user->last_name),
                ]);

            $this->changeHistory = $changes
                ->sortByDesc('changed_at')
                ->values()
                ->map(function (array $change) use ($adminNames): array {
                    $changedAt = filled($change['changed_at'] ?? null)
                        ? Carbon::parse($change['changed_at'])->format('d/m/Y H:i')
                        : 'Fecha no disponible';
                    $date = filled($change['date'] ?? null)
                        ? Carbon::parse($change['date'])->format('d/m/Y')
                        : 'Día no disponible';

                    return [
                        'is_example' => false,
                        'employee_name' => (string) ($change['employee_name'] ?? 'Colaborador'),
                        'employee_id' => (string) ($change['employee_id'] ?? ''),
                        'employee_photo' => (string) ($change['employee_photo'] ?? ''),
                        'action' => (string) ($change['action'] ?? 'edit'),
                        'date' => $date,
                        'changed_at' => $changedAt,
                        'admin_name' => $adminNames->get($change['admin_id'] ?? null, 'Administrador'),
                        'comment' => (string) ($change['comment'] ?? 'Sin comentario'),
                        'marks_before' => array_values($change['marks_before'] ?? []),
                        'marks_after' => array_values($change['marks_after'] ?? []),
                        'hourly_rate_before' => (float) ($change['hourly_rate_before'] ?? 0),
                        'hourly_rate_after' => (float) ($change['hourly_rate_after'] ?? 0),
                        'bonus_before' => isset($change['bonus_before']) ? (float) $change['bonus_before'] : null,
                        'bonus_after' => (float) ($change['bonus_after'] ?? 0),
                        'extra_bonus_before' => (float) ($change['extra_bonus_before'] ?? 0),
                        'extra_bonus_after' => (float) ($change['extra_bonus_after'] ?? 0),
                    ];
                })
                ->all();

            if ($this->changeHistory === []) {
                $this->changeHistory = $this->exampleChangeHistory($employees);
                $this->changeHistoryIsExample = true;
            } else {
                $this->changeHistoryIsExample = false;
            }

            $this->changeHistoryLoaded = true;
        }

        $this->reportSection = 'history';
    }

    public function selectReportUser(
        int $userId,
        AttendanceService $attendanceService,
        AttendanceSettingsService $settingsService,
    ): void {
        abort_unless($this->selectionReportIsCurrent && in_array($userId, $this->reportedUserIds, true), 404);

        $this->activeReportUserId = $userId;
        $this->userId = $userId;
        $this->searchAttendance($attendanceService, $settingsService);
    }

    /** Descarga el historial completo o, si se indica una persona, solo sus cambios. */
    public function exportChangeHistory(AttendanceExportService $attendanceExportService, ?string $person = null): StreamedResponse
    {
        $this->authorizeAccess();
        abort_unless($this->changeHistoryLoaded && $this->changeHistory !== [], 422);

        $changes = $person === null
            ? $this->changeHistory
            : array_values(array_filter($this->changeHistory, fn (array $change): bool => self::historyPersonKey($change) === $person));

        abort_unless($changes !== [], 422);
        $this->skipRender();

        return $attendanceExportService->downloadChangeHistory(
            $changes,
            $this->changeHistoryIsExample,
        );
    }

    /** Descarga solo los cambios que la tabla muestra con la persona, el filtro y la búsqueda actuales (por su posición). */
    public function exportFilteredChangeHistory(AttendanceExportService $attendanceExportService, array $indexes = []): StreamedResponse
    {
        $this->authorizeAccess();
        abort_unless($this->changeHistoryLoaded && $this->changeHistory !== [], 422);

        $changes = array_values(array_intersect_key(
            $this->changeHistory,
            array_flip(array_filter($indexes, 'is_int')),
        ));

        abort_unless($changes !== [], 422);
        $this->skipRender();

        return $attendanceExportService->downloadChangeHistory(
            $changes,
            $this->changeHistoryIsExample,
        );
    }

    /** Identifica a la persona de un cambio (ID y nombre, porque dos personas pueden compartir el ID del checador). */
    public static function historyPersonKey(array $change): string
    {
        return md5(($change['employee_id'] ?? '').'|'.($change['employee_name'] ?? ''));
    }

    public function exportSelectionReport(
        string $mode,
        AttendanceService $attendanceService,
        AttendanceSettingsService $settingsService,
        AttendanceExportService $attendanceExportService,
        ReportExportManager $exporter,
    ): StreamedResponse {
        abort_unless($this->selectionReportIsCurrent, 422);

        $users = $this->reportUsersQuery()
            ->whereIn('id', $this->reportedUserIds)
            ->with('activeOrganizationalProfile')
            ->orderBy('name')
            ->orderBy('last_name')
            ->get();

        if ($mode === 'individual' && $users->count() !== 1) {
            $this->errorToastVersion++;
            $this->addError('selectedReportUserIds', 'Selecciona exactamente un colaborador para descargar el informe individual.');
            abort(422);
        }
        if (in_array($mode, ['group', 'general'], true) && $users->count() < 2) {
            $this->errorToastVersion++;
            $this->addError('selectedReportUserIds', 'Selecciona al menos dos colaboradores para descargar este informe.');
            abort(422);
        }
        abort_if($users->isEmpty(), 422);

        $report = $attendanceExportService->selectionReport(
            $mode,
            $users,
            $this->from,
            $this->to,
            $attendanceService,
            $settingsService,
        );
        $this->skipRender();

        return $exporter->download('pdf', $report);
    }

    public function searchAttendance(
        AttendanceService $attendanceService,
        AttendanceSettingsService $settingsService,
    ): void {
        if (! $this->userId) {
            return;
        }

        $user = User::with('activeOrganizationalProfile')->find($this->userId);

        if (! $user || empty($user->employee_id)) {
            session()->flash('error', 'El colaborador no tiene ID de checador asignado.');
            $this->searched = false;

            return;
        }

        $this->employeeId = $user->employee_id;
        $this->selectedEmployeeName = trim($user->name.' '.$user->last_name);

        $profile = $user->activeOrganizationalProfile;
        $profileHourly = $profile ? (float) $profile->hourly_rate : null;
        $profileBonus = $profile ? (float) $profile->food_allowance : null;

        $settings = $settingsService->getSettings($this->employeeId, $profileHourly, $profileBonus);
        $this->generalHourlyRate = $settings['hourly_rate'];
        $this->generalBonusAmount = $settings['bonus_amount'];

        $records = $attendanceService->fetchRecords($this->employeeId, $this->from, $this->to);
        $result = $attendanceService->processPayroll($records, $settings, $this->from, $this->to, includeExcluded: true);

        $this->payrollRows = $result['resumen'];
        $this->totalsFooter = $result['totales_pie'];
        $this->searched = true;
    }

    public function saveGeneralRates(AttendanceSettingsService $settingsService): void
    {
        abort_unless(Gate::allows('view-time-admin'), 403);

        if (empty($this->employeeId)) {
            return;
        }

        $this->errorToastVersion++;
        $this->validate([
            'generalHourlyRate' => 'required|numeric|min:0',
            'generalBonusAmount' => 'required|numeric|min:0',
        ]);

        $settingsService->saveGeneral(
            $this->employeeId,
            (float) $this->generalHourlyRate,
            (float) $this->generalBonusAmount,
            preserveDayOverrides: true,
        );

        $user = User::query()->with('activeOrganizationalProfile')->find($this->userId);
        $user?->activeOrganizationalProfile?->update([
            'hourly_rate' => (float) $this->generalHourlyRate,
            'food_allowance' => (float) $this->generalBonusAmount,
        ]);

        session()->flash('message', 'Tarifas generales aplicadas. Los días con ajuste individual conservan su ajuste.');
        $this->searchAttendance(app(AttendanceService::class), $settingsService);
    }

    public function editRow(string $fecha): void
    {
        abort_unless(Gate::allows('view-time-admin'), 403);

        $row = collect($this->payrollRows)->firstWhere('fecha', $fecha);

        if (! $row || empty($this->employeeId)) {
            $this->dispatch('notify', message: 'No se encontró esa jornada en el informe. Vuelve a generarlo e inténtalo de nuevo.', type: 'error');

            return;
        }

        $settingsService = app(AttendanceSettingsService::class);
        $settings = $settingsService->getSettings($this->employeeId, (float) $this->generalHourlyRate, (float) $this->generalBonusAmount);
        $override = $settings['day_overrides'][$fecha] ?? [];

        $this->selectedDate = $fecha;
        $this->selectedDateIsWeekend = Carbon::parse($fecha)->isWeekend();
        $this->modalHourlyRate = (float) ($row['hourly_rate'] ?? $this->generalHourlyRate);
        $this->modalBonusAmount = $this->selectedDateIsWeekend
            ? 0.0
            // Lo individual del día y, si no hay, lo general (no el importe del renglón: en días impares sale en 0)
            : (float) ($override['bonus_amount'] ?? $this->generalBonusAmount);
        $this->modalExtraBonusAmount = (float) ($override['extra_bonus_amount'] ?? 0.0);
        $this->modalDailyPayAmount = isset($override['daily_pay_amount']) ? (string) $override['daily_pay_amount'] : '';
        $this->modalMarks = array_values($row['marks'] ?? []);
        $this->originalModalMarks = $this->modalMarks;
        $this->modalDeviceMarks = array_values($row['device_marks'] ?? []);
        $this->markHistory = $this->completeDaysAround($fecha, $settings);
        $this->dayStamp = $settingsService->stampForDay($settings, $fecha);
        $this->selectedDayExcluded = (bool) ($row['excluded'] ?? false);
        $this->selectedDayModified = (bool) ($row['modified_individual'] ?? false);
        $this->selectedEmployeePhoto = (string) (User::find($this->userId)?->avatarUrl() ?? '');
        $this->dayPanelSection = 'edit';
        $this->prepareNewDay();
        $this->modalChangeComment = '';
        $this->resetValidation();
        $this->recalculateModalAmounts();
        $this->showAttendanceModal = true;
    }

    /** El bote de la tabla: abre el panel en «Eliminar». No cambia nada hasta confirmar ahí con su motivo. */
    public function deleteRow(string $fecha): void
    {
        $this->editRow($fecha);

        if ($this->showAttendanceModal && $this->selectedDate === $fecha) {
            $this->dayPanelSection = 'delete';
        }
    }

    /** @return array<int, array{weekend: bool, marks: array<int, string>}> jornadas completas de los 120 días anteriores y posteriores cercanos */
    private function completeDaysAround(string $date, array $settings): array
    {
        $from = Carbon::parse($date)->subDays(120)->toDateString();
        $to = Carbon::parse($date)->addDays(30)->toDateString();
        $service = app(AttendanceService::class);
        $rows = $service->processPayroll($service->fetchRecords($this->employeeId, $from, $to), $settings, $from, $to)['resumen'];

        return collect($rows)
            ->filter(fn (array $row): bool => $row['fecha'] !== $date && ! $row['requiere_revision'] && count($row['marks']) >= 2)
            ->map(fn (array $row): array => ['weekend' => (bool) $row['is_weekend'], 'marks' => array_values($row['marks'])])
            ->values()
            ->all();
    }

    /** Qué chequeo parece faltar (o sobrar) en la jornada abierta, según sus marcas actuales. */
    public function missingMarkSuggestion(): ?array
    {
        return $this->selectedDate === '' ? null : app(MissingMarkPredictor::class)->predict($this->modalMarks, $this->markHistory, $this->selectedDateIsWeekend);
    }

    /** Pone la marca estimada (o quita la repetida). No guarda: queda para revisarla, ajustarla y guardar con su motivo. */
    public function applyMarkSuggestion(): void
    {
        abort_unless(Gate::allows('view-time-admin'), 403);

        $suggestion = $this->missingMarkSuggestion();
        if ($suggestion === null) {
            $this->dispatch('notify', message: 'Ya no hay un chequeo por sugerir en esta jornada.', type: 'error');

            return;
        }
        $marks = $suggestion['marks'];
        if ($suggestion['type'] === 'double') {
            array_splice($marks, $suggestion['position'], 1);
        }
        $this->modalMarks = array_values($marks);
        $this->resetValidation();
        $this->recalculateModalAmounts();
        $this->dispatch('notify', message: $suggestion['type'] === 'double' ? 'Se quitó la marca repetida. Revisa y guarda.' : 'Se agregó la marca estimada. Ajústala si hace falta y guarda.', type: 'success');
    }

    public function addAttendanceMark(): void
    {
        $this->modalMarks[] = '';
        $this->recalculateModalAmounts();
    }

    public function removeAttendanceMark(int $index): void
    {
        if (! array_key_exists($index, $this->modalMarks)) {
            return;
        }

        unset($this->modalMarks[$index]);
        $this->modalMarks = array_values($this->modalMarks);
        $this->resetValidation('modalMarks.'.$index);
        $this->recalculateModalAmounts();
    }

    public function updatedModalMarks(): void
    {
        $this->recalculateModalAmounts();
    }

    public function updatedModalHourlyRate(): void
    {
        $this->recalculateModalAmounts();
    }

    public function updatedModalBonusAmount(): void
    {
        $this->recalculateModalAmounts();
    }

    public function updatedModalExtraBonusAmount(): void
    {
        $this->recalculateModalAmounts();
    }

    public function updatedModalDailyPayAmount(): void
    {
        $this->recalculateModalAmounts();
    }

    public function closeModal(): void
    {
        $this->showAttendanceModal = false;
        $this->reset([
            'selectedDate', 'modalMarks', 'markHistory', 'originalModalMarks', 'modalChangeComment',
            'selectedDateIsWeekend', 'modalCalculatedBasePay', 'modalCalculatedTotal', 'modalExtraBonusAmount',
            'modalDailyPayAmount', 'modalDeviceMarks', 'dayStamp', 'selectedDayExcluded', 'selectedDayModified',
            'selectedEmployeePhoto', 'dayPanelSection',
            'newDayDate', 'newDayMarks', 'newDayHourlyRate', 'newDayBonusAmount', 'newDayExtraBonusAmount',
            'newDayDailyPayAmount', 'newDayCalculatedTotal',
        ]);
        $this->resetValidation();
    }

    /**
     * Guarda la edición del día. Lo que se cambie queda como individual de ese día (tiene prioridad); lo que quede igual
     * a lo general se guarda como «usar lo general», así un cambio posterior de la tarifa general sí le llega.
     */
    public function saveDayAdjustment(AttendanceSettingsService $settingsService): void
    {
        abort_unless(Gate::allows('view-time-admin'), 403);

        if (! $this->dayIsOpen()) {
            return;
        }

        $this->modalChangeComment = trim($this->modalChangeComment);
        $this->modalDailyPayAmount = trim((string) $this->modalDailyPayAmount);
        $this->errorToastVersion++;
        $this->validateDayComment([
            'modalHourlyRate' => 'required|numeric|min:0|max:100000',
            'modalBonusAmount' => 'required|numeric|min:0|max:100000',
            'modalExtraBonusAmount' => 'required|numeric|min:0|max:100000',
            'modalDailyPayAmount' => 'nullable|numeric|min:0|max:1000000',
            'modalMarks' => ['required', 'array', 'min:1', 'max:30'],
            'modalMarks.*' => ['required', 'date_format:H:i:s', 'distinct'],
        ]);

        $marks = collect($this->modalMarks)->sort()->values()->all();
        $deviceMarks = collect($this->modalDeviceMarks)->sort()->values()->all();
        $sameAsGeneral = fn ($value, $general): bool => abs((float) $value - (float) $general) < 0.005;
        $fields = [
            'hourly_rate' => $sameAsGeneral($this->modalHourlyRate, $this->generalHourlyRate) ? null : (float) $this->modalHourlyRate,
            'bonus_amount' => $this->selectedDateIsWeekend
                ? 0.0
                : ($sameAsGeneral($this->modalBonusAmount, $this->generalBonusAmount) ? null : (float) $this->modalBonusAmount),
            'extra_bonus_amount' => (float) $this->modalExtraBonusAmount > 0 ? (float) $this->modalExtraBonusAmount : null,
            'daily_pay_amount' => $this->modalDailyPayAmount === '' ? null : (float) $this->modalDailyPayAmount,
            // Si las marcas quedan iguales a las del reloj no se congelan: así una marca que llegue después sí se ve.
            'marks' => $marks === $deviceMarks ? null : $marks,
        ];

        $saved = $this->runDayChange(fn () => $settingsService->saveDayEdit(
            $this->employeeId,
            $this->selectedDate,
            $fields,
            $this->modalChangeComment,
            auth()->id(),
            $this->originalModalMarks,
            $this->dayStamp,
        ));
        if (! $saved) {
            return;
        }

        $message = count($marks) % 2 === 0
            ? 'Jornada corregida y recalculada correctamente.'
            : 'Jornada modificada; aún requiere revisión porque conserva un número impar de marcas.';
        $this->afterDayChange($settingsService, $message);
    }

    /** Abre el panel directo en «Agregar» (botón de la tabla), sin una jornada elegida. */
    public function openAddDay(): void
    {
        abort_unless(Gate::allows('view-time-admin'), 403);

        if (empty($this->employeeId) || ! $this->searched) {
            $this->dispatch('notify', message: 'Primero genera el informe y elige a una persona.', type: 'error');

            return;
        }

        $this->closeModal();
        $this->selectedEmployeePhoto = (string) (User::find($this->userId)?->avatarUrl() ?? '');
        $this->prepareNewDay();
        $this->dayPanelSection = 'add';
        $this->showAttendanceModal = true;
    }

    public function addNewDayMark(): void
    {
        $this->newDayMarks[] = '';
        $this->recalculateNewDayTotal();
    }

    public function removeNewDayMark(int $index): void
    {
        if (! array_key_exists($index, $this->newDayMarks)) {
            return;
        }
        unset($this->newDayMarks[$index]);
        $this->newDayMarks = array_values($this->newDayMarks);
        $this->resetValidation('newDayMarks.'.$index);
        $this->recalculateNewDayTotal();
    }

    public function updated($property): void
    {
        if (is_string($property) && str_starts_with($property, 'newDay')) {
            if ($property === 'newDayDate' && $this->newDayDate !== '' && Carbon::hasFormat($this->newDayDate, 'Y-m-d') && Carbon::parse($this->newDayDate)->isWeekend()) {
                $this->newDayBonusAmount = 0.0;
            }
            $this->recalculateNewDayTotal();
        }
    }

    /** Guarda una jornada nueva (todo un renglón) en un día del periodo que no tiene marcas del reloj. */
    public function saveNewDay(AttendanceSettingsService $settingsService): void
    {
        abort_unless(Gate::allows('view-time-admin'), 403);

        if (empty($this->employeeId) || ! $this->showAttendanceModal) {
            $this->dispatch('notify', message: 'El panel ya no está abierto. Vuelve a abrirlo e inténtalo de nuevo.', type: 'error');

            return;
        }

        $this->modalChangeComment = trim($this->modalChangeComment);
        $this->newDayDailyPayAmount = trim((string) $this->newDayDailyPayAmount);
        $this->errorToastVersion++;
        $this->validate([
            'newDayDate' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$this->from, 'before_or_equal:'.$this->to],
            'newDayMarks' => ['required', 'array', 'min:1', 'max:30'],
            'newDayMarks.*' => ['required', 'date_format:H:i:s', 'distinct'],
            'newDayHourlyRate' => 'required|numeric|min:0|max:100000',
            'newDayBonusAmount' => 'required|numeric|min:0|max:100000',
            'newDayExtraBonusAmount' => 'required|numeric|min:0|max:100000',
            'newDayDailyPayAmount' => 'nullable|numeric|min:0|max:1000000',
            'modalChangeComment' => ['required', 'string', 'min:5', 'max:500'],
        ], [
            'newDayDate.required' => 'Elige el día de la jornada.',
            'newDayDate.after_or_equal' => 'El día debe estar dentro del periodo del informe.',
            'newDayDate.before_or_equal' => 'El día debe estar dentro del periodo del informe.',
            'newDayMarks.required' => 'Agrega al menos una marca.',
            'newDayMarks.min' => 'Agrega al menos una marca.',
            'newDayMarks.*.required' => 'Elige la hora de esta marca o quítala.',
            'newDayMarks.*.date_format' => 'La hora no es válida (usa horas, minutos y segundos).',
            'newDayMarks.*.distinct' => 'Esta marca está repetida.',
            'modalChangeComment.required' => 'Escribe el motivo del cambio; queda en el historial.',
            'modalChangeComment.min' => 'El motivo debe tener al menos 5 caracteres.',
        ], [
            'newDayDate' => 'día', 'newDayHourlyRate' => 'pago por hora', 'newDayBonusAmount' => 'comida',
            'newDayExtraBonusAmount' => 'bono del día', 'newDayDailyPayAmount' => 'pago base fijo', 'modalChangeComment' => 'motivo del cambio',
        ]);

        // Un día que ya está en el informe se corrige desde su fila (así no se pisan las marcas que ya tiene)
        if (collect($this->payrollRows)->contains('fecha', $this->newDayDate)) {
            $message = 'Ese día ya tiene una jornada en el informe: ábrela desde su fila para corregirla.';
            $this->addError('newDayDate', $message);
            $this->dispatch('notify', message: $message, type: 'error');

            return;
        }
        $deviceMarks = app(AttendanceService::class)->fetchRecords($this->employeeId, $this->newDayDate, $this->newDayDate);
        if ($deviceMarks->isNotEmpty()) {
            $message = 'El reloj ya tiene marcas de ese día. Vuelve a generar el informe y corrígelo desde su fila.';
            $this->addError('newDayDate', $message);
            $this->dispatch('notify', message: $message, type: 'error');

            return;
        }

        $settings = $settingsService->getSettings($this->employeeId, (float) $this->generalHourlyRate, (float) $this->generalBonusAmount);
        $isWeekend = Carbon::parse($this->newDayDate)->isWeekend();
        $sameAsGeneral = fn ($value, $general): bool => abs((float) $value - (float) $general) < 0.005;
        $fields = [
            'hourly_rate' => $sameAsGeneral($this->newDayHourlyRate, $this->generalHourlyRate) ? null : (float) $this->newDayHourlyRate,
            'bonus_amount' => $isWeekend ? 0.0 : ($sameAsGeneral($this->newDayBonusAmount, $this->generalBonusAmount) ? null : (float) $this->newDayBonusAmount),
            'extra_bonus_amount' => (float) $this->newDayExtraBonusAmount > 0 ? (float) $this->newDayExtraBonusAmount : null,
            'daily_pay_amount' => $this->newDayDailyPayAmount === '' ? null : (float) $this->newDayDailyPayAmount,
            'marks' => collect($this->newDayMarks)->sort()->values()->all(),
        ];
        $date = $this->newDayDate;
        $marksCount = count($fields['marks']);

        $saved = $this->runDayChange(fn () => $settingsService->saveDayEdit(
            $this->employeeId,
            $date,
            $fields,
            $this->modalChangeComment,
            auth()->id(),
            [],
            $settingsService->stampForDay($settings, $date),
        ));
        if (! $saved) {
            return;
        }

        $this->afterDayChange($settingsService, $marksCount % 2 === 0
            ? 'Jornada agregada al informe.'
            : 'Jornada agregada; requiere revisión porque tiene un número impar de marcas.');
    }

    private function prepareNewDay(): void
    {
        $this->newDayDate = '';
        $this->newDayMarks = ['', ''];
        $this->newDayHourlyRate = (float) $this->generalHourlyRate;
        $this->newDayBonusAmount = (float) $this->generalBonusAmount;
        $this->newDayExtraBonusAmount = 0.0;
        $this->newDayDailyPayAmount = '';
        $this->newDayCalculatedTotal = 0.0;
    }

    private function recalculateNewDayTotal(): void
    {
        $marks = collect($this->newDayMarks)
            ->filter(fn ($mark) => is_string($mark) && preg_match('/^\d{2}:\d{2}:\d{2}$/', $mark))
            ->sort()
            ->values();
        if ($marks->isEmpty() || $marks->count() % 2 !== 0) {
            $this->newDayCalculatedTotal = 0.0;

            return;
        }
        $seconds = 0;
        for ($index = 0; $index < $marks->count(); $index += 2) {
            $start = Carbon::createFromFormat('H:i:s', $marks[$index]);
            $end = Carbon::createFromFormat('H:i:s', $marks[$index + 1]);
            if ($end->greaterThan($start)) {
                $seconds += $start->diffInSeconds($end);
            }
        }
        $dailyPay = trim((string) $this->newDayDailyPayAmount);
        $base = $dailyPay !== '' && is_numeric($dailyPay)
            ? max(0, (float) $dailyPay)
            : round($seconds / 3600, 2) * max(0, (float) $this->newDayHourlyRate);
        $isWeekend = $this->newDayDate !== '' && Carbon::hasFormat($this->newDayDate, 'Y-m-d') && Carbon::parse($this->newDayDate)->isWeekend();
        $meal = $isWeekend ? 0.0 : max(0, (float) $this->newDayBonusAmount);
        $this->newDayCalculatedTotal = round($base + $meal + max(0, (float) $this->newDayExtraBonusAmount), 2);
    }

    /** Quita los ajustes del día: vuelve a las marcas del reloj y a lo general. Queda en el historial. */
    public function clearDayAdjustment(AttendanceSettingsService $settingsService): void
    {
        abort_unless(Gate::allows('view-time-admin'), 403);
        if (! $this->dayIsOpen()) {
            return;
        }
        if (! $this->selectedDayModified) {
            $this->dispatch('notify', message: 'Esta jornada no tiene ajustes individuales que quitar.', type: 'error');

            return;
        }

        $this->modalChangeComment = trim($this->modalChangeComment);
        $this->errorToastVersion++;
        $this->validateDayComment();

        $saved = $this->runDayChange(fn () => $settingsService->clearDayOverride(
            $this->employeeId,
            $this->selectedDate,
            $this->modalChangeComment,
            auth()->id(),
            $this->originalModalMarks,
            $this->dayStamp,
            $this->modalDeviceMarks,
        ));
        if ($saved) {
            $this->afterDayChange($settingsService, 'Se quitaron los ajustes del día: usa las marcas del reloj y los pagos generales.');
        }
    }

    /** Quita la jornada del informe (no se cuenta ni se paga) o la vuelve a incluir. Las marcas del reloj no se borran. */
    public function toggleDayExcluded(AttendanceSettingsService $settingsService): void
    {
        abort_unless(Gate::allows('view-time-admin'), 403);
        if (! $this->dayIsOpen()) {
            return;
        }

        $this->modalChangeComment = trim($this->modalChangeComment);
        $this->errorToastVersion++;
        $this->validateDayComment();

        $exclude = ! $this->selectedDayExcluded;
        $saved = $this->runDayChange(fn () => $settingsService->setDayExcluded(
            $this->employeeId,
            $this->selectedDate,
            $exclude,
            $this->modalChangeComment,
            auth()->id(),
            $this->originalModalMarks,
            $this->dayStamp,
        ));
        if ($saved) {
            $this->afterDayChange($settingsService, $exclude
                ? 'La jornada se quitó del informe. Puedes volver a incluirla desde la misma fila.'
                : 'La jornada volvió a incluirse en el informe.');
        }
    }

    private function dayIsOpen(): bool
    {
        if (empty($this->employeeId) || empty($this->selectedDate) || ! $this->showAttendanceModal) {
            $this->dispatch('notify', message: 'La jornada ya no está abierta. Vuelve a abrirla e inténtalo de nuevo.', type: 'error');

            return false;
        }

        return true;
    }

    /** @param array<string, mixed> $rules */
    private function validateDayComment(array $rules = []): void
    {
        $this->validate($rules + [
            'modalChangeComment' => ['required', 'string', 'min:5', 'max:500'],
        ], [
            'modalChangeComment.required' => 'Escribe el motivo del cambio; queda en el historial.',
            'modalChangeComment.min' => 'El motivo debe tener al menos 5 caracteres.',
            'modalMarks.required' => 'Deja al menos una marca. Para no contar el día usa «Eliminar».',
            'modalMarks.min' => 'Deja al menos una marca. Para no contar el día usa «Eliminar».',
            'modalMarks.*.required' => 'Elige la hora de esta marca o quítala.',
            'modalMarks.*.date_format' => 'La hora no es válida (usa horas, minutos y segundos).',
            'modalMarks.*.distinct' => 'Esta marca está repetida.',
        ], [
            'modalHourlyRate' => 'pago por hora',
            'modalBonusAmount' => 'comida',
            'modalExtraBonusAmount' => 'bono del día',
            'modalDailyPayAmount' => 'pago base fijo',
            'modalMarks' => 'marcas',
            'modalMarks.*' => 'marca',
            'modalChangeComment' => 'motivo del cambio',
        ]);
    }

    /** Ejecuta el guardado y avisa de cualquier error (nunca falla en silencio). */
    private function runDayChange(callable $change): bool
    {
        try {
            $change();

            return true;
        } catch (AttendanceDayChangedException $exception) {
            $this->addError('modalChangeComment', $exception->getMessage());
            $this->dispatch('notify', message: $exception->getMessage(), type: 'error');
        } catch (\Throwable $exception) {
            report($exception);
            $message = 'No se pudo guardar la jornada; no se hizo ningún cambio. Inténtalo de nuevo.';
            $this->addError('modalChangeComment', $message);
            $this->dispatch('notify', message: $message, type: 'error');
        }

        return false;
    }

    private function afterDayChange(AttendanceSettingsService $settingsService, string $message): void
    {
        $this->changeHistory = [];
        $this->changeHistoryLoaded = false;
        $this->changeHistoryIsExample = false;

        $this->closeModal();
        session()->flash('message', $message);
        $this->dispatch('notify', message: $message);
        $this->searchAttendance(app(AttendanceService::class), $settingsService);
    }

    private function recalculateModalAmounts(): void
    {
        $marks = collect($this->modalMarks)
            ->filter(fn ($mark) => is_string($mark) && preg_match('/^\d{2}:\d{2}:\d{2}$/', $mark))
            ->sort()
            ->values();

        if ($marks->isEmpty() || $marks->count() % 2 !== 0) {
            $this->modalCalculatedBasePay = 0.0;
            $this->modalCalculatedTotal = 0.0;

            return;
        }

        $seconds = 0;
        for ($index = 0; $index < $marks->count(); $index += 2) {
            try {
                $start = Carbon::createFromFormat('H:i:s', $marks[$index]);
                $end = Carbon::createFromFormat('H:i:s', $marks[$index + 1]);
            } catch (\Throwable) {
                $this->modalCalculatedBasePay = 0.0;
                $this->modalCalculatedTotal = 0.0;

                return;
            }
            if ($end->greaterThan($start)) {
                $seconds += $start->diffInSeconds($end);
            }
        }

        $decimalHours = round($seconds / 3600, 2);
        $dailyPay = trim((string) $this->modalDailyPayAmount);
        $this->modalCalculatedBasePay = $dailyPay !== '' && is_numeric($dailyPay)
            ? round(max(0, (float) $dailyPay), 2)
            : round($decimalHours * max(0, (float) $this->modalHourlyRate), 2);
        $mealBonus = $this->selectedDateIsWeekend ? 0.0 : max(0, (float) $this->modalBonusAmount);
        $extraBonus = max(0, (float) $this->modalExtraBonusAmount);
        $this->modalCalculatedTotal = round($this->modalCalculatedBasePay + $mealBonus + $extraBonus, 2);
    }

    /** @return array<int, array<string, mixed>> */
    private function exampleChangeHistory($employees): array
    {
        $people = $employees->values();
        $comments = [
            'Se agregó una salida que no registró el dispositivo.',
            'Se corrigió la hora de entrada de la jornada.',
            'Se ajustó el pago por hora autorizado.',
            'Se eliminó una marca duplicada del checador.',
            'Se completaron las marcas de entrada y salida.',
            'Se corrigió el bono de comida del día.',
            'Se ordenaron los chequeos registrados.',
            'Se validó la corrección solicitada por el área.',
        ];

        return collect($comments)->map(function (string $comment, int $index) use ($people): array {
            $employee = $people->isNotEmpty() ? $people[$index % $people->count()] : null;
            $date = now()->subDays($index + 1);
            $marksBefore = $index % 2 === 0
                ? ['09:02:11', '14:03:20', '16:11:04']
                : ['08:55:18', '13:58:42', '14:43:10', '16:06:35'];
            $marksAfter = ['09:02:11', '14:03:20', '14:42:16', '16:11:04'];
            // Dos ejemplos con más de 4 marcas (se ven 4 y «…», y el globo las muestra todas)
            if ($index === 3) {
                $marksBefore = ['09:02:11', '09:02:14', '14:03:20', '14:42:16', '16:11:04'];
            } elseif ($index === 6) {
                $marksBefore = ['09:02:11', '12:30:05', '14:03:20', '11:58:40', '14:42:16', '16:11:04'];
                $marksAfter = ['09:02:11', '11:58:40', '12:30:05', '14:03:20', '14:42:16', '16:11:04'];
            }

            return [
                'is_example' => true,
                'employee_name' => $employee ? trim($employee->name.' '.$employee->last_name) : 'Jorge Armando Puc Dzib',
                'employee_id' => (string) ($employee?->employee_id ?? 'BT003'),
                'employee_photo' => $employee ? $employee->avatarUrl() : '',
                'action' => 'edit',
                'date' => $date->format('d/m/Y'),
                'changed_at' => $date->setTime(16 - ($index % 5), 10 + $index)->format('d/m/Y H:i'),
                'admin_name' => 'Administrador de ejemplo',
                'comment' => $comment,
                'marks_before' => $marksBefore,
                'marks_after' => $marksAfter,
                'hourly_rate_before' => 25.0,
                'hourly_rate_after' => $index % 3 === 0 ? 30.0 : 25.0,
                'bonus_before' => 50.0,
                'bonus_after' => $index % 3 === 1 ? 55.0 : 50.0,
                'extra_bonus_before' => 0.0,
                'extra_bonus_after' => $index % 3 === 2 ? 100.0 : 0.0,
            ];
        })->all();
    }

    public function export(
        string $format,
        AttendanceService $attendanceService,
        AttendanceSettingsService $settingsService,
        AttendanceExportService $exportService,
    ): StreamedResponse {
        abort_unless(! empty($this->employeeId) && $this->searched, 404);

        $user = User::find($this->userId);

        $profile = $user?->activeOrganizationalProfile;
        $settings = $settingsService->getSettings(
            $this->employeeId,
            $profile ? (float) $profile->hourly_rate : null,
            $profile ? (float) $profile->food_allowance : null,
        );

        $records = $attendanceService->fetchRecords($this->employeeId, $this->from, $this->to);
        $result = $attendanceService->processPayroll($records, $settings, $this->from, $this->to);

        $meta = [
            'Colaborador' => $this->selectedEmployeeName,
            'ID Checador' => $this->employeeId,
            'Periodo' => $this->from.' — '.$this->to,
            'Pago por hora general' => '$'.number_format($settings['hourly_rate'], 2),
            'Bono general (días correctos)' => '$'.number_format($settings['bonus_amount'], 2),
            'Total acumulado' => $result['total_general'],
        ];

        return $exportService->download($format, $result, $meta);
    }

    /** Quién puede abrir la pantalla. Los becarios (App\Livewire\TimeControl\AttendanceClock) usan su propio permiso. */
    protected function authorizeAccess(): void
    {
        abort_unless(Gate::allows('view-time-admin'), 403);
    }

    /** Becarios: la misma pantalla, pero solo con sus jornadas, sin editar y con «Informe» e «Historial de cambios». */
    protected function ownMode(): bool
    {
        return false;
    }

    /** Personas que esta pantalla puede consultar: todas las que tienen ID del checador (en modo propio, solo quien entra). */
    protected function reportUsersQuery()
    {
        return User::query()
            ->whereNotNull('employee_id')
            ->where('employee_id', '!=', '');
    }

    public function render(ReferenceDataCache $references)
    {
        $reportUsers = $this->reportUsersQuery()
            ->select('id', 'name', 'last_name', 'employee_id', 'profile_photo_path', 'gender')
            ->with('activeOrganizationalProfile.physicalArea:id,name')
            ->orderBy('name')
            ->orderBy('last_name')
            ->get();

        // Quienes aún no tienen ID del checador (sin contar los bots del CRM): se listan aparte para asignárselo desde aquí
        $unlinkedUsers = $this->ownMode() ? collect() : User::query()
            ->select('id', 'name', 'last_name', 'profile_photo_path', 'gender')
            ->where(fn ($query) => $query->whereNull('employee_id')->orWhere('employee_id', ''))
            ->where('email', 'not like', '%@sistema.local')
            ->with('activeOrganizationalProfile.physicalArea:id,name')
            ->orderBy('name')
            ->orderBy('last_name')
            ->get();

        $reportedUsers = $reportUsers
            ->whereIn('id', $this->reportedUserIds)
            ->values();
        $selectedAreaCount = $reportUsers
            ->whereIn('id', array_map('intval', $this->selectedReportUserIds))
            ->map(fn (User $user) => $user->activeOrganizationalProfile?->physicalArea?->name ?? 'Sin área asignada')
            ->unique()
            ->count();

        // La lista del biométrico no cambia al seleccionar colaboradores. Evita
        // agrupar toda control_de_horas en cada render y cárgala únicamente
        // cuando el editor realmente está abierto.
        $employeeIdSuggestions = collect();
        if ($this->showEmployeeIdModal && $this->employeeIdSuggestionsRequested) {
            $employeeIdSuggestions = $references->employeeSuggestions()
                ->values();
        }

        return view('livewire.time-control.admin.attendance-management', [
            'reportUsers' => $reportUsers,
            'unlinkedUsers' => $unlinkedUsers,
            'reportedUsers' => $reportedUsers,
            'selectedAreaCount' => $selectedAreaCount,
            'employeeIdSuggestions' => $employeeIdSuggestions,
            'ownMode' => $this->ownMode(),
        ])->layout('layouts.app');
    }
}
