<?php

namespace App\Services\ManagerControl;

use App\Models\ManagerControlEmployeeLink;
use App\Models\User;
use App\Services\TimeControl\AttendanceService;
use App\Services\TimeControl\AttendanceSettingsService;
use App\Services\TimeControl\MissingMarkPredictor;

/**
 * Tiempo que cada día marca el reloj checador del CRM (tabla control_de_horas, por ID de checador del usuario), para compararlo
 * con el tiempo capturado en ManagerControl. Solo lectura: usa el mismo cálculo del módulo Reloj Checador (marcas por pares,
 * con las correcciones de día ya guardadas), así lo que se ve aquí coincide con lo que se ve allá.
 */
class ClockComparison
{
    public function __construct(private readonly AttendanceService $attendance, private readonly AttendanceSettingsService $settings) {}

    /**
     * Usuario del CRM asignado a un colaborador de ManagerControl. Un colaborador puede estar en varias cuentas:
     * se usa la primera que tenga ID de checador (si ninguna lo tiene, la primera).
     */
    public function userForLegacyEmployee(int $legacyEmployeeId): ?User
    {
        $users = ManagerControlEmployeeLink::query()->with('user')->where('legacy_employee_id', $legacyEmployeeId)->orderBy('id')->get()->pluck('user')->filter();

        return $users->first(fn (User $user): bool => filled(trim((string) $user->employee_id))) ?? $users->first();
    }

    /**
     * @return array{state: string, days: array<string, array{seconds: int, review: bool, marks: int, times: list<string>}>}
     *                                                                                                  state: ok | no_user | no_clock_id
     */
    public function days(?User $user, string $from, string $to, bool $estimate = false): array
    {
        if ($user === null) {
            return ['state' => 'no_user', 'days' => []];
        }
        $clockId = trim((string) $user->employee_id);
        if ($clockId === '') {
            return ['state' => 'no_clock_id', 'days' => []];
        }

        $profile = $user->loadMissing('activeOrganizationalProfile')->activeOrganizationalProfile;
        $settings = $this->settings->getSettings(
            $clockId,
            $profile ? (float) $profile->hourly_rate : null,
            $profile ? (float) $profile->food_allowance : null,
        );
        $result = $this->attendance->processPayroll($this->attendance->fetchRecords($clockId, $from, $to), $settings, $from, $to);

        // Jornadas completas de la persona: con ellas se pronostica el chequeo que falta en un día impar
        $history = $estimate
            ? collect($result['resumen'])
                ->filter(fn (array $row): bool => ! $row['requiere_revision'] && count($row['marks']) >= 2)
                ->map(fn (array $row): array => ['weekend' => (bool) $row['is_weekend'], 'marks' => array_values($row['marks'])])
                ->values()->all()
            : [];
        $predictor = new MissingMarkPredictor;

        $days = [];
        foreach ($result['resumen'] as $row) {
            $day = [
                'seconds' => (int) $row['tiempo_segundos'],
                'review' => (bool) $row['requiere_revision'],
                'marks' => count($row['marks']),
                // Horas de cada chequeo (HH:MM), para mostrar el detalle del día
                'times' => array_values(array_map(fn ($time): string => substr((string) $time, 0, 5), $row['marks'])),
                'estimated' => false,
            ];
            if ($estimate && $day['review'] && ! ($row['excluded'] ?? false)) {
                $guess = $predictor->predict(array_values($row['marks']), $history, (bool) $row['is_weekend']);
                if ($guess !== null) {
                    $marks = $guess['marks'];
                    if ($guess['type'] === 'double') {
                        array_splice($marks, $guess['position'], 1);
                    }
                    $worked = $predictor->workedSeconds($marks);
                    if ($worked !== null && $worked > 0) {
                        $day['seconds'] = $worked;
                        $day['review'] = false;
                        $day['estimated'] = true;
                        $day['guess'] = $guess['type'] === 'double' ? 'Se ignoró un chequeo repetido' : $guess['label'].' estimada a las '.substr($guess['time'], 0, 5);
                    }
                }
            }
            $days[(string) $row['fecha']] = $day;
        }

        return ['state' => 'ok', 'days' => $days];
    }
}
