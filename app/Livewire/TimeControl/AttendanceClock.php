<?php

namespace App\Livewire\TimeControl;

use App\Livewire\TimeControl\Admin\AttendanceManagement;
use App\Services\Reports\ReportExportManager;
use App\Services\TimeControl\AttendanceExportService;
use App\Services\TimeControl\AttendanceService;
use App\Services\TimeControl\AttendanceSettingsService;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Reloj Checador de becarios: la misma pantalla y el mismo diseño que el del administrador, pero solo con las jornadas
 * de quien entra, sin editar ni agregar jornadas, y con dos apartados: «Informe» e «Historial de cambios».
 * La persona NUNCA se toma de datos enviados por el navegador: las propiedades que la identifican están bloqueadas.
 */
class AttendanceClock extends AttendanceManagement
{
    #[Locked]
    public $userId = null;

    #[Locked]
    public $employeeId = '';

    /** @var list<int> */
    #[Locked]
    public array $selectedReportUserIds = [];

    /** @var list<int> */
    #[Locked]
    public array $reportedUserIds = [];

    #[Locked]
    public ?int $activeReportUserId = null;

    #[Locked]
    public array $changeHistory = [];

    #[Locked]
    public bool $changeHistoryLoaded = false;

    #[Locked]
    public bool $changeHistoryIsExample = false;

    public function mount(): void
    {
        parent::mount();

        // Se consulta de inmediato el periodo inicial: no hay a nadie que elegir.
        $this->reportSection = 'results';
        if ($this->selectedReportUserIds !== []) {
            $this->generateSelectionReport(app(AttendanceService::class), app(AttendanceSettingsService::class));
        }
    }

    protected function authorizeAccess(): void
    {
        abort_unless(Gate::allows('operate-time-tracking'), 403);
    }

    protected function ownMode(): bool
    {
        return true;
    }

    protected function reportUsersQuery()
    {
        return parent::reportUsersQuery()->whereKey(auth()->id());
    }

    /** Becarios: no hay «Preparar informe»; el periodo vive dentro del «Informe». */
    public function showPreparationSection(): void
    {
        $this->reportSection = 'results';
    }

    public function generateSelectionReport(
        AttendanceService $attendanceService,
        AttendanceSettingsService $settingsService,
    ): void {
        $this->selectedReportUserIds = $this->reportUsersQuery()->pluck('id')->map(fn ($id) => (int) $id)->all();

        if ($this->selectedReportUserIds === []) {
            $this->reportSection = 'results';

            return;
        }

        parent::generateSelectionReport($attendanceService, $settingsService);
    }

    /** «Reporte de la quincena»: con un clic, el PDF de los últimos 15 días (el rango del atajo «Quincena»), sin generar antes el informe. */
    public function exportFortnightReport(
        AttendanceService $attendanceService,
        AttendanceSettingsService $settingsService,
        AttendanceExportService $attendanceExportService,
        ReportExportManager $exporter,
    ): StreamedResponse {
        $users = $this->reportUsersQuery()->with('activeOrganizationalProfile')->get();
        abort_if($users->isEmpty(), 422);

        $report = $attendanceExportService->selectionReport(
            'individual',
            $users,
            now()->subDays(15)->toDateString(),
            now()->toDateString(),
            $attendanceService,
            $settingsService,
        );
        $this->skipRender();

        return $exporter->download('pdf', $report);
    }
}
