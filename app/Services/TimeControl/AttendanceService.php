<?php

namespace App\Services\TimeControl;

use Carbon\Carbon;
use Illuminate\Support\Collection;

class AttendanceService
{
    public function __construct(
        private AttendanceSettingsService $settingsService,
    ) {}

    /**
     * Procesa registros crudos de asistencia agrupados por día.
     *
     * Con el periodo ($from/$to) también aparecen los días que solo existen por un ajuste (marcas agregadas a mano en un
     * día sin marcas del reloj). Los días quitados del informe no se cuentan; con $includeExcluded se muestran en 0.
     *
     * @param  array{hourly_rate: float, bonus_amount: float, day_overrides: array<string, array<string, mixed>>}  $settings
     */
    public function processPayroll(Collection $records, array $settings, ?string $from = null, ?string $to = null, bool $includeExcluded = false): array
    {
        $diasDict = [];
        $detalles = [];

        foreach ($records as $reg) {
            $detalles[] = [
                'fh' => $reg->auth_datetime,
                'id' => $reg->employee_id,
                'nombre' => $reg->person_name,
                'direction' => $reg->direction,
            ];

            $dateStr = $reg->auth_date;
            $timestamp = Carbon::parse($reg->auth_datetime);

            $diasDict[$dateStr][] = [
                'objeto' => $timestamp,
                'hora_txt' => $timestamp->format('H:i:s'),
            ];
        }

        if ($from !== null && $to !== null) {
            foreach ($this->settingsService->overrideDatesBetween($settings, $from, $to) as $overrideDate) {
                if (! isset($diasDict[$overrideDate]) && $this->settingsService->correctedMarksForDay($settings, $overrideDate)) {
                    $diasDict[$overrideDate] = [];
                }
            }
        }

        krsort($diasDict);

        $resumenNomina = [];
        $totalSegundosPeriodo = 0;
        $totalDecimalPeriodo = 0.0;
        $totalPagoBasePeriodo = 0.0;
        $totalComidaPeriodo = 0.0;
        $totalBonosExtraPeriodo = 0.0;
        $totalGeneralPeriodo = 0.0;

        foreach ($diasDict as $fechaStr => $items) {
            usort($items, fn ($a, $b) => $a['objeto']->timestamp <=> $b['objeto']->timestamp);
            $marcasReloj = array_column($items, 'hora_txt');
            $excluido = $this->settingsService->isDayExcluded($settings, $fechaStr);
            if ($excluido && ! $includeExcluded) {
                continue;
            }

            $correctedMarks = $this->settingsService->correctedMarksForDay($settings, $fechaStr);
            if ($correctedMarks !== null) {
                $items = array_map(fn (string $time) => [
                    'objeto' => Carbon::parse($fechaStr.' '.$time),
                    'hora_txt' => $time,
                ], $correctedMarks);
            }

            $marcasImprimir = array_column($items, 'hora_txt');
            $marcaciones = array_column($items, 'objeto');
            $cantidadMarcaciones = count($marcaciones);
            $tieneImpares = $cantidadMarcaciones % 2 !== 0;
            $esCorrecto = ! $tieneImpares && $cantidadMarcaciones > 0;

            $tiempoNeto = 0;

            if ($esCorrecto) {
                for ($i = 0; $i < $cantidadMarcaciones; $i += 2) {
                    $entrada = $marcaciones[$i];
                    $salida = $marcaciones[$i + 1];

                    if ($salida->greaterThan($entrada)) {
                        $tiempoNeto += abs($salida->diffInSeconds($entrada));
                    }
                }
            }

            $horasDecimal = $esCorrecto ? round($tiempoNeto / 3600, 2) : 0.0;

            $rates = $this->settingsService->resolveForDay($settings, $fechaStr, $esCorrecto);
            $hourlyRate = $rates['hourly_rate'];
            $esFinDeSemana = Carbon::parse($fechaStr)->isWeekend();
            $bonoDia = $esFinDeSemana ? 0.0 : $rates['bonus_amount'];
            $bonoExtraDia = $esCorrecto ? max(0, (float) $rates['extra_bonus_amount']) : 0.0;

            $pagoBase = $esCorrecto
                ? ($rates['daily_pay_amount'] !== null
                    ? round($rates['daily_pay_amount'], 2)
                    : round($horasDecimal * $hourlyRate, 2))
                : 0.0;
            $totalDia = $esCorrecto ? round($pagoBase + $bonoDia + $bonoExtraDia, 2) : 0.0;
            if ($excluido) {
                $pagoBase = 0.0;
                $bonoDia = 0.0;
                $bonoExtraDia = 0.0;
                $totalDia = 0.0;
            }
            $estado = $excluido ? 'Quitada del informe' : ($tieneImpares
                ? ($rates['modified_individual'] ? 'Modificado / Revisar' : 'Impar / Revisar')
                : ($rates['modified_individual'] ? 'Corregido' : 'Correcto'));

            $resumenNomina[] = [
                'fecha' => $fechaStr,
                'neto' => $this->formatearSegundos($tiempoNeto),
                'horas_decimal' => number_format($horasDecimal, 2, '.', ''),
                'pago_horas' => '$'.number_format($pagoBase, 2, '.', ','),
                'comida' => '$'.number_format($bonoDia, 2, '.', ','),
                'bono' => '$'.number_format($bonoExtraDia, 2, '.', ','),
                'total' => '$'.number_format($totalDia, 2, '.', ','),
                'requiere_revision' => $tieneImpares,
                'estado' => $estado,
                'modified_individual' => $rates['modified_individual'],
                'correction_comment' => $rates['comment'],
                'hourly_rate' => $hourlyRate,
                'is_weekend' => $esFinDeSemana,
                'detalles_marcas' => implode(', ', $marcasImprimir),
                'marks' => $marcasImprimir,
                'device_marks' => $marcasReloj,
                'excluded' => $excluido,
                'tiempo_segundos' => $tiempoNeto,
                'pago_base_raw' => $pagoBase,
                'comida_raw' => $bonoDia,
                'bono_raw' => $bonoExtraDia,
                'total_raw' => $totalDia,
            ];

            if ($esCorrecto && ! $excluido) {
                $totalSegundosPeriodo += $tiempoNeto;
                $totalDecimalPeriodo += $horasDecimal;
                $totalPagoBasePeriodo += $pagoBase;
                $totalComidaPeriodo += $bonoDia;
                $totalBonosExtraPeriodo += $bonoExtraDia;
                $totalGeneralPeriodo += $totalDia;
            }
        }

        return [
            'detalles' => $detalles,
            'resumen' => $resumenNomina,
            'settings' => [
                'hourly_rate' => $settings['hourly_rate'],
                'bonus_amount' => $settings['bonus_amount'],
            ],
            'totales_pie' => [
                'tiempo' => $this->formatearSegundos($totalSegundosPeriodo),
                'decimal' => number_format($totalDecimalPeriodo, 2, '.', ''),
                'pago_h' => '$'.number_format($totalPagoBasePeriodo, 2, '.', ','),
                'comida' => '$'.number_format($totalComidaPeriodo, 2, '.', ','),
                'bonos' => '$'.number_format($totalBonosExtraPeriodo, 2, '.', ','),
                'general' => '$'.number_format($totalGeneralPeriodo, 2, '.', ','),
            ],
            'total_general' => '$'.number_format($totalGeneralPeriodo, 2, '.', ','),
        ];
    }

    /**
     * Obtiene registros normalizados de control_de_horas para un empleado y rango.
     */
    public function fetchRecords(string $employeeId, string $from, string $to): Collection
    {
        return \Illuminate\Support\Facades\DB::table('control_de_horas')
            ->where('employeeID', $employeeId)
            ->whereBetween('authDate', [$from, $to])
            ->orderBy('authDateTime', 'asc')
            ->get()
            ->map(fn ($reg) => (object) [
                'auth_datetime' => $reg->authDateTime,
                'employee_id' => $reg->employeeID,
                'person_name' => $reg->personName,
                'direction' => $reg->direction ?? null,
                'auth_date' => $reg->authDate,
            ]);
    }

    private function formatearSegundos(int $segundos): string
    {
        $segundos = max(0, $segundos);

        $h = intdiv($segundos, 3600);
        $m = intdiv($segundos % 3600, 60);
        $s = $segundos % 60;

        return sprintf('%02dh %02dm %02ds', $h, $m, $s);
    }
}
