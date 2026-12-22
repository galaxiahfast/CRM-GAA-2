<?php

namespace App\Services\TimeControl;

use Illuminate\Support\Carbon;

/**
 * Días inhábiles: descanso obligatorio de la LFT, Semana Santa y los que agregue el despacho en config/work-calendar.php.
 */
class WorkCalendar
{
    /** @var array<int, array<string, string>> */
    private array $years = [];

    /** Nombre del día inhábil, o null si es un día normal (los domingos se tratan aparte). */
    public function holiday(string|Carbon $date): ?string
    {
        $day = $date instanceof Carbon ? $date : Carbon::parse($date);

        return $this->holidays($day->year)[$day->toDateString()] ?? null;
    }

    /** @return array<string, string> fecha => nombre */
    public function holidays(int $year): array
    {
        if (isset($this->years[$year])) {
            return $this->years[$year];
        }

        $nth = fn (int $month, int $n): string => Carbon::create($year, $month, 1)->nthOfMonth($n, Carbon::MONDAY)->toDateString();
        $days = [
            sprintf('%d-01-01', $year) => 'Año Nuevo',
            $nth(2, 1) => 'Día de la Constitución',
            $nth(3, 3) => 'Natalicio de Benito Juárez',
            sprintf('%d-05-01', $year) => 'Día del Trabajo',
            sprintf('%d-09-16', $year) => 'Día de la Independencia',
            $nth(11, 3) => 'Día de la Revolución',
            sprintf('%d-12-25', $year) => 'Navidad',
        ];
        if ($year >= 2024 && ($year - 2024) % 6 === 0) {
            $days[sprintf('%d-10-01', $year)] = 'Cambio de Poder Ejecutivo';
        }
        if (config('work-calendar.holy_week', true)) {
            $easter = $this->easter($year);
            $days[$easter->copy()->subDays(3)->toDateString()] = 'Jueves Santo';
            $days[$easter->copy()->subDays(2)->toDateString()] = 'Viernes Santo';
        }
        foreach ((array) config('work-calendar.extra', []) as $date => $name) {
            if (is_string($date) && str_starts_with($date, $year.'-')) {
                $days[$date] = (string) $name;
            }
        }
        ksort($days);

        return $this->years[$year] = $days;
    }

    /** Domingo de Pascua (algoritmo anónimo del calendario gregoriano; no depende de la extensión calendar). */
    private function easter(int $year): Carbon
    {
        $a = $year % 19;
        $b = intdiv($year, 100);
        $c = $year % 100;
        $d = intdiv($b, 4);
        $e = $b % 4;
        $f = intdiv($b + 8, 25);
        $g = intdiv($b - $f + 1, 3);
        $h = (19 * $a + $b - $d - $g + 15) % 30;
        $i = intdiv($c, 4);
        $k = $c % 4;
        $l = (32 + 2 * $e + 2 * $i - $h - $k) % 7;
        $m = intdiv($a + 11 * $h + 22 * $l, 451);
        $month = intdiv($h + $l - 7 * $m + 114, 31);
        $day = (($h + $l - 7 * $m + 114) % 31) + 1;

        return Carbon::create($year, $month, $day)->startOfDay();
    }
}
