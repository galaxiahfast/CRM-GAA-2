<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Reports\ReportExportManager;
use App\Services\TimeControl\AttendanceExportService;
use App\Services\TimeControl\AttendanceService;
use App\Services\TimeControl\AttendanceSettingsService;
use App\Services\TimeControl\Exceptions\ActiveEntryException;
use App\Services\TimeControl\Exceptions\NoOrganizationalProfileException;
use App\Services\TimeControl\TimerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TimeEntryController extends Controller
{
    public function __construct(
        private AttendanceService $attendanceService,
        private AttendanceSettingsService $settingsService,
        private AttendanceExportService $exportService,
    ) {}

    /**
     * Inicia un cronómetro vía API.
     */
    public function start(Request $request, TimerService $timer): JsonResponse
    {
        if ($request->user()->isAdmin() || Gate::denies('operate-time-tracking')) {
            abort(403, 'El rol Administrador no puede registrar tiempos.');
        }

        $data = $request->validate([
            'customer_id' => ['required', 'exists:customers,id'],
            'sub_service_id' => ['required', 'exists:sub_services,id'],
        ]);

        try {
            $entry = $timer->playToday($request->user(), $data['customer_id'], $data['sub_service_id']);
        } catch (ActiveEntryException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        } catch (NoOrganizationalProfileException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'message' => 'Actividad iniciada.',
            'time_entry_id' => $entry->id,
        ], 201);
    }

    /**
     * Consulta y procesa el cálculo de horas de un colaborador (Checador).
     */
    public function consultarAsistencia(Request $request): JsonResponse
    {
        $data = $request->validate([
            'employee_id' => ['required', 'string'],
            'user_id' => ['nullable', 'integer', 'exists:users,id'],
            'inicio' => ['required', 'date'],
            'fin' => ['required', 'date'],
            'pago' => ['nullable', 'numeric', 'min:0'],
            'bono' => ['nullable', 'numeric', 'min:0'],
        ]);

        $employeeId = $this->resolveEmployeeId($request, $data['employee_id']);
        $user = $this->resolveAttendanceUser($request, $employeeId, $data['user_id'] ?? null);

        try {
            $resultado = $this->buildPayrollResult(
                $employeeId,
                $data['inicio'],
                $data['fin'],
                isset($data['pago']) ? (float) $data['pago'] : null,
                isset($data['bono']) ? (float) $data['bono'] : null,
                $user,
            );

            return response()->json($resultado, 200);
        } catch (\Exception $e) {
            report($e);

            return response()->json([
                'message' => 'Error al procesar el reporte de asistencia.',
                'reference' => app(\App\Services\Notifications\SystemNotificationService::class)->referenceFor($e),
            ], 500);
        }
    }

    /**
     * Exporta el reporte del checador en TXT, CSV o PDF.
     */
    public function exportarAsistencia(Request $request, string $format, ReportExportManager $reports): StreamedResponse
    {
        $data = $request->validate([
            'employee_id' => ['required', 'string'],
            'user_id' => ['nullable', 'integer', 'exists:users,id'],
            'inicio' => ['required', 'date'],
            'fin' => ['required', 'date'],
        ]);

        $employeeId = $this->resolveEmployeeId($request, $data['employee_id']);
        $user = $this->resolveAttendanceUser($request, $employeeId, $data['user_id'] ?? null);

        $resultado = $this->buildPayrollResult($employeeId, $data['inicio'], $data['fin'], user: $user);

        // El PDF usa el formato de los reportes del CRM, igual que Cronómetro y Manager Control
        if (strtolower($format) === 'pdf') {
            return $reports->download('pdf', $this->exportService->ownMarksReport($resultado, $user, $employeeId, $data['inicio'], $data['fin']));
        }

        $meta = [
            'Colaborador' => $user ? trim($user->name.' '.$user->last_name) : 'ID '.$employeeId,
            'ID Checador' => $employeeId,
            'Periodo' => $data['inicio'].' — '.$data['fin'],
            'Pago por hora general' => '$'.number_format($resultado['settings']['hourly_rate'], 2),
            'Bono general (días correctos)' => '$'.number_format($resultado['settings']['bonus_amount'], 2),
            'Total acumulado' => $resultado['total_general'],
        ];

        return $this->exportService->download($format, $resultado, $meta);
    }

    /**
     * Guarda tarifas generales del colaborador. Los ajustes individuales de cada día se conservan (tienen prioridad).
     */
    public function guardarTarifasGenerales(Request $request): JsonResponse
    {
        abort_unless($request->user()->role_id === 1, 403);

        $data = $request->validate([
            'employee_id' => ['required', 'string'],
            'pago' => ['required', 'numeric', 'min:0'],
            'bono' => ['required', 'numeric', 'min:0'],
        ]);

        $this->settingsService->saveGeneral(
            $data['employee_id'],
            (float) $data['pago'],
            (float) $data['bono'],
        );

        return response()->json(['message' => 'Tarifas generales actualizadas.']);
    }

    /**
     * Guarda tarifa por hora y bono individuales para un día.
     * El campo `pago` se conserva en la API por compatibilidad, pero representa
     * la tarifa por hora; el total se calcula posteriormente con las horas reales.
     */
    public function guardarAjusteDia(Request $request): JsonResponse
    {
        abort_unless($request->user()->role_id === 1, 403);

        $data = $request->validate([
            'employee_id' => ['required', 'string'],
            'fecha' => ['required', 'date'],
            'pago' => ['required', 'numeric', 'min:0'],
            'bono' => ['required', 'numeric', 'min:0'],
            'comentario' => ['required', 'string', 'min:5', 'max:500'],
        ]);

        $this->settingsService->saveDayOverride(
            $data['employee_id'],
            $data['fecha'],
            (float) $data['pago'],
            (float) $data['bono'],
            trim($data['comentario']),
            $request->user()->id,
        );

        return response()->json(['message' => 'Ajuste del día guardado.']);
    }

    private function resolveEmployeeId(Request $request, string $requestedId): string
    {
        $usuarioLogueado = $request->user();

        if ((int) $usuarioLogueado->role_id !== 1) {
            $employeeId = $usuarioLogueado->employee_id;

            if (empty($employeeId)) {
                abort(403, 'Tu usuario no tiene un ID de checador asignado. Contacta al administrador.');
            }

            return $employeeId;
        }

        return $requestedId;
    }

    /** @return array<string, mixed> */
    private function buildPayrollResult(
        string $employeeId,
        string $from,
        string $to,
        ?float $overrideHourly = null,
        ?float $overrideBonus = null,
        ?User $user = null,
    ): array {
        $profile = $user?->activeOrganizationalProfile;

        $profileHourly = $profile ? (float) $profile->hourly_rate : null;
        $profileBonus = $profile ? (float) $profile->food_allowance : null;

        $settings = $this->settingsService->getSettings($employeeId, $profileHourly, $profileBonus);

        if ($overrideHourly !== null) {
            $settings['hourly_rate'] = $overrideHourly;
        }
        if ($overrideBonus !== null) {
            $settings['bonus_amount'] = $overrideBonus;
        }

        $records = $this->attendanceService->fetchRecords($employeeId, $from, $to);

        return $this->attendanceService->processPayroll($records, $settings, $from, $to);
    }

    private function resolveAttendanceUser(Request $request, string $employeeId, ?int $requestedUserId = null): ?User
    {
        $authenticatedUser = $request->user();

        if (! $authenticatedUser->isAdmin()) {
            return $authenticatedUser->loadMissing('activeOrganizationalProfile');
        }

        $users = User::query()
            ->with('activeOrganizationalProfile')
            ->where('employee_id', $employeeId);

        if ($requestedUserId !== null) {
            $selectedUser = (clone $users)->find($requestedUserId);
            abort_unless($selectedUser, 422, 'El usuario seleccionado no corresponde al ID del checador.');

            return $selectedUser;
        }

        $matches = $users->limit(2)->get();
        abort_if($matches->count() > 1, 422, 'Este ID de checador pertenece a varias personas. Selecciona el usuario para continuar.');

        return $matches->first();
    }
}
