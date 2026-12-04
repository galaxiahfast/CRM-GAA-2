<?php

namespace App\Services\TimeControl;

/**
 * Cuando una jornada tiene marcas impares, estima cuál chequeo falta y a qué hora, comparando con las jornadas completas
 * de la misma persona. Es solo una propuesta: quien administra la revisa, la ajusta y decide si guarda.
 */
class MissingMarkPredictor
{
    /** Dos marcas más juntas que esto suelen ser un doble chequeo. */
    private const DOUBLE_SECONDS = 120;

    /** Horario que se usa cuando la persona aún no tiene jornadas completas con las cuales comparar. */
    private const OFFICE = [2 => ['09:00:00', '18:00:00'], 4 => ['09:00:00', '14:00:00', '15:00:00', '18:00:00']];

    /**
     * @param  array<int, string>  $marks  marcas del día (H:i:s)
     * @param  array<int, array{weekend: bool, marks: array<int, string>}>  $history  otras jornadas de la misma persona
     * @return array{type: string, position: int, time: string, label: string, days: int, marks: array<int, string>}|null
     *                                                                                                                  «type» es «missing» (falta una) o «double» (sobra una repetida; «position» es su lugar en «marks»)
     */
    public function predict(array $marks, array $history, bool $weekend = false): ?array
    {
        $known = $this->clean($marks);
        $count = count($known);
        if ($count % 2 === 0) {
            return null;
        }

        $seconds = array_map($this->seconds(...), $known);
        for ($index = 1; $index < $count; $index++) {
            if ($seconds[$index] - $seconds[$index - 1] < self::DOUBLE_SECONDS) {
                return ['type' => 'double', 'position' => $index, 'time' => $known[$index], 'label' => $known[$index - 1], 'days' => 0, 'marks' => $known];
            }
        }

        $target = $count + 1;
        [$typical, $days, $durations] = $this->typicalDay($history, $target, $weekend);
        if ($typical === null) {
            return null;
        }

        // Se prueba la marca que falta en cada lugar y se queda el que mejor acomoda las que sí están
        $best = null;
        for ($position = 0; $position < $target; $position++) {
            $cost = 0;
            foreach ($seconds as $index => $value) {
                $cost += abs($value - $typical[$index < $position ? $index : $index + 1]);
            }
            if ($best === null || $cost < $best[1]) {
                $best = [$position, $cost];
            }
        }
        $position = $best[0];

        $time = $typical[$position];
        // La comida se estima por lo que suele durar, a partir de la marca que sí quedó
        if ($target === 4 && $durations !== null && $position === 2) {
            $time = $seconds[1] + $durations;
        } elseif ($target === 4 && $durations !== null && $position === 1) {
            $time = $seconds[1] - $durations;
        }
        // Nunca fuera de su lugar: después de la anterior y antes de la siguiente
        if ($position > 0 && $time <= $seconds[$position - 1]) {
            $time = $seconds[$position - 1] + 60;
        }
        if ($position < $count && $time >= $seconds[$position]) {
            $time = $seconds[$position] - 60;
        }
        $time = max(0, min(86399, (int) $time));
        if (in_array($time, $seconds, true)) {
            return null;
        }
        $text = sprintf('%02d:%02d:%02d', intdiv($time, 3600), intdiv($time % 3600, 60), $time % 60);
        $complete = $known;
        array_splice($complete, $position, 0, [$text]);

        return ['type' => 'missing', 'position' => $position, 'time' => $text, 'label' => $this->label($position, $target), 'days' => $days, 'marks' => $complete];
    }

    /** Tiempo trabajado en segundos de unas marcas en pares (entrada, salida, …). */
    public function workedSeconds(array $marks): ?int
    {
        $known = $this->clean($marks);
        if ($known === [] || count($known) % 2 !== 0) {
            return null;
        }
        $total = 0;
        for ($index = 0; $index < count($known); $index += 2) {
            $total += max(0, $this->seconds($known[$index + 1]) - $this->seconds($known[$index]));
        }

        return $total;
    }

    /** @return array<int, string> solo las horas completas, en orden */
    public function clean(array $marks): array
    {
        $valid = array_values(array_filter($marks, static fn ($mark): bool => is_string($mark) && preg_match('/^([01]\d|2[0-3]):[0-5]\d:[0-5]\d$/', $mark) === 1));
        sort($valid);

        return $valid;
    }

    /**
     * Hora habitual de cada marca en una jornada de «target» marcas: primero con días del mismo tipo (entre semana o fin de
     * semana); si no hay, con cualquiera; para entrada y salida sirven la primera y la última de cualquier día completo.
     *
     * @return array{0: array<int, int>|null, 1: int, 2: int|null} horas habituales, días usados y duración habitual de la comida
     */
    private function typicalDay(array $history, int $target, bool $weekend): array
    {
        $complete = [];
        foreach ($history as $day) {
            $marks = $this->clean($day['marks'] ?? []);
            if (count($marks) >= 2 && count($marks) % 2 === 0) {
                $complete[] = ['weekend' => (bool) ($day['weekend'] ?? false), 'seconds' => array_map($this->seconds(...), $marks)];
            }
        }
        $same = array_values(array_filter($complete, static fn (array $day): bool => $day['weekend'] === $weekend));
        foreach ([$same, $complete] as $pool) {
            $days = array_values(array_filter($pool, static fn (array $day): bool => count($day['seconds']) === $target));
            if ($target === 2 && $days === []) {
                $days = array_map(static fn (array $day): array => ['seconds' => [$day['seconds'][0], $day['seconds'][count($day['seconds']) - 1]]], $pool);
            }
            if ($days !== []) {
                $typical = [];
                for ($index = 0; $index < $target; $index++) {
                    $typical[] = $this->median(array_map(static fn (array $day): int => $day['seconds'][$index], $days));
                }
                $lunch = $target === 4 ? $this->median(array_map(static fn (array $day): int => $day['seconds'][2] - $day['seconds'][1], $days)) : null;

                return [$typical, count($days), $lunch];
            }
        }
        if (! isset(self::OFFICE[$target])) {
            return [null, 0, null];
        }

        return [array_map($this->seconds(...), self::OFFICE[$target]), 0, $target === 4 ? 3600 : null];
    }

    private function label(int $position, int $target): string
    {
        $names = [2 => ['Entrada', 'Salida'], 4 => ['Entrada', 'Salida a comer', 'Regreso de comer', 'Salida']];

        return $names[$target][$position] ?? ($position % 2 === 0 ? 'Entrada' : 'Salida');
    }

    private function median(array $values): int
    {
        sort($values);
        $middle = intdiv(count($values), 2);

        return count($values) % 2 ? $values[$middle] : intdiv($values[$middle - 1] + $values[$middle], 2);
    }

    private function seconds(string $time): int
    {
        [$hours, $minutes, $seconds] = array_map('intval', explode(':', $time));

        return $hours * 3600 + $minutes * 60 + $seconds;
    }
}
