<?php

namespace App\Services\TimeControl;

use Carbon\Carbon;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Persistencia de tarifas generales y ajustes por día del checador.
 * Usa archivos JSON en storage — no altera tablas de la base de datos.
 *
 * Prioridad: lo editado individualmente para un día gana; lo que no se editó usa lo general del colaborador.
 * Los ajustes son una capa aparte del espejo del biométrico (control_de_horas): sincronizar el reloj nunca los borra.
 */
class AttendanceSettingsService
{
    public const DEFAULT_HOURLY_RATE = 20.0;

    public const DEFAULT_BONUS_AMOUNT = 50.0;

    /** Versión del formato de un ajuste por día. Sin ella, el ajuste es anterior y se lee con las reglas viejas. */
    private const OVERRIDE_FORMAT = 2;

    private const STORAGE_DIR = 'checador_settings';

    /**
     * @return array{hourly_rate: float, bonus_amount: float, day_overrides: array<string, array<string, mixed>>}
     */
    public function getSettings(string $employeeId, ?float $profileHourly = null, ?float $profileBonus = null): array
    {
        try {
            $stored = $this->readFile($employeeId);
        } catch (RuntimeException $exception) {
            // Para consultar no se detiene la pantalla; el error queda en el registro y guardar sigue bloqueado.
            report($exception);
            $stored = [];
        }

        $hourly = $profileHourly
            ?? $stored['hourly_rate']
            ?? self::DEFAULT_HOURLY_RATE;

        $bonus = $profileBonus
            ?? $stored['bonus_amount']
            ?? self::DEFAULT_BONUS_AMOUNT;

        return [
            'hourly_rate' => (float) $hourly,
            'bonus_amount' => (float) $bonus,
            'day_overrides' => $stored['day_overrides'] ?? [],
        ];
    }

    /**
     * Guarda las tarifas generales. Por defecto conserva los ajustes individuales de cada día (tienen prioridad);
     * solo se descartan si se pide explícitamente.
     */
    public function saveGeneral(
        string $employeeId,
        float $hourlyRate,
        float $bonusAmount,
        bool $preserveDayOverrides = true,
    ): void {
        $this->mutate($employeeId, function (array $stored) use ($hourlyRate, $bonusAmount, $preserveDayOverrides): array {
            return [
                'hourly_rate' => round($hourlyRate, 2),
                'bonus_amount' => round($bonusAmount, 2),
                'day_overrides' => $preserveDayOverrides ? ($stored['day_overrides'] ?? []) : [],
            ];
        });
    }

    /**
     * Ajuste de tarifa por hora y bono de comida de un día (usado por la API). Conserva lo que ya tenía el día y no
     * toca sus marcas salvo que se manden: antes una edición sin marcas dejaba el día vacío.
     *
     * @param  list<string>  $marksBefore
     * @param  list<string>|null  $marksAfter  null = conservar las marcas corregidas que ya tuviera el día
     */
    public function saveDayOverride(
        string $employeeId,
        string $date,
        float $hourlyRate,
        float $bonusAmount,
        string $comment,
        ?int $adminId = null,
        array $marksBefore = [],
        ?array $marksAfter = null,
        ?float $extraBonusAmount = null,
    ): void {
        $this->mutate($employeeId, function (array $stored) use ($date, $hourlyRate, $bonusAmount, $comment, $adminId, $marksBefore, $marksAfter, $extraBonusAmount): array {
            $previous = $stored['day_overrides'][$date] ?? [];
            $fields = [
                'hourly_rate' => $hourlyRate,
                'bonus_amount' => $bonusAmount,
                'extra_bonus_amount' => $extraBonusAmount ?? ($previous['extra_bonus_amount'] ?? null),
                'daily_pay_amount' => $previous['daily_pay_amount'] ?? null,
                'marks' => $marksAfter ?? (array_key_exists('marks', $previous) ? $previous['marks'] : null),
            ];

            return $this->withDayChange($stored, $date, 'edit', $fields, $comment, $adminId, $marksBefore, $previous['excluded'] ?? false);
        });
    }

    /**
     * Guarda la edición completa de un día desde el panel. Cada campo en null significa «usar lo general» (o, en las
     * marcas, «usar las del reloj»). Si $expectedStamp no coincide, otra persona cambió el día y no se guarda nada.
     *
     * @param  array{hourly_rate: ?float, bonus_amount: ?float, extra_bonus_amount: ?float, daily_pay_amount: ?float, marks: ?list<string>}  $fields
     * @param  list<string>  $marksBefore
     */
    public function saveDayEdit(
        string $employeeId,
        string $date,
        array $fields,
        string $comment,
        ?int $adminId,
        array $marksBefore,
        ?string $expectedStamp = null,
    ): void {
        $this->mutate($employeeId, function (array $stored) use ($date, $fields, $comment, $adminId, $marksBefore, $expectedStamp): array {
            $this->guardStamp($stored, $date, $expectedStamp);
            $previous = $stored['day_overrides'][$date] ?? [];

            return $this->withDayChange($stored, $date, 'edit', $fields, $comment, $adminId, $marksBefore, (bool) ($previous['excluded'] ?? false));
        });
    }

    /** Quita los ajustes del día: vuelve a las marcas del reloj y a lo general. El historial se conserva. */
    public function clearDayOverride(string $employeeId, string $date, string $comment, ?int $adminId, array $marksBefore, ?string $expectedStamp = null, array $deviceMarks = []): void
    {
        $this->mutate($employeeId, function (array $stored) use ($date, $comment, $adminId, $marksBefore, $expectedStamp, $deviceMarks): array {
            $this->guardStamp($stored, $date, $expectedStamp);
            $empty = ['hourly_rate' => null, 'bonus_amount' => null, 'extra_bonus_amount' => null, 'daily_pay_amount' => null, 'marks' => null, 'history_marks_after' => $deviceMarks];

            return $this->withDayChange($stored, $date, 'reset', $empty, $comment, $adminId, $marksBefore, false);
        });
    }

    /** Quita la jornada del informe (no se cuenta ni se paga) o la vuelve a incluir. Las marcas del reloj no se borran. */
    public function setDayExcluded(string $employeeId, string $date, bool $excluded, string $comment, ?int $adminId, array $marksBefore, ?string $expectedStamp = null): void
    {
        $this->mutate($employeeId, function (array $stored) use ($date, $excluded, $comment, $adminId, $marksBefore, $expectedStamp): array {
            $this->guardStamp($stored, $date, $expectedStamp);
            $previous = $stored['day_overrides'][$date] ?? [];
            $fields = [];
            foreach (['hourly_rate', 'bonus_amount', 'extra_bonus_amount', 'daily_pay_amount', 'marks'] as $key) {
                $fields[$key] = $this->isCurrentFormat($previous) || $key !== 'marks'
                    ? ($previous[$key] ?? null)
                    : $this->correctedMarksForDay(['day_overrides' => [$date => $previous]], $date);
            }

            return $this->withDayChange($stored, $date, $excluded ? 'exclude' : 'restore', $fields, $comment, $adminId, $marksBefore, $excluded);
        });
    }

    /** Marca de versión del ajuste del día (para saber si alguien más lo cambió mientras se editaba). */
    public function stampForDay(array $settings, string $date): string
    {
        return (string) ($settings['day_overrides'][$date]['modified_at'] ?? '');
    }

    /** @return list<string> Días (Y-m-d) con ajuste dentro del periodo; sirve para mostrar días que el reloj no tiene. */
    public function overrideDatesBetween(array $settings, string $from, string $to): array
    {
        return collect(array_keys($settings['day_overrides'] ?? []))
            ->map(fn ($date): string => (string) $date)
            ->filter(fn (string $date): bool => preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1 && $date >= $from && $date <= $to)
            ->values()
            ->all();
    }

    public function isDayExcluded(array $settings, string $date): bool
    {
        return (bool) ($settings['day_overrides'][$date]['excluded'] ?? false);
    }

    /**
     * Devuelve las marcas administrativas del día cuando existe una corrección.
     *
     * @return list<string>|null
     */
    public function correctedMarksForDay(array $settings, string $date): ?array
    {
        $override = $settings['day_overrides'][$date] ?? null;
        if (! is_array($override)) {
            return null;
        }
        $marks = $override['marks'] ?? null;

        // Compatibilidad con correcciones hechas antes de que las marcas se guardaran como valor principal: el historial ya
        // contenía el resultado. Solo aplica a ajustes viejos; en los nuevos, sin marcas significa «usar las del reloj».
        if (! is_array($marks) && ! $this->isCurrentFormat($override) && is_array($override['history'] ?? null)) {
            $history = $override['history'];
            $lastChange = end($history);
            $marks = is_array($lastChange) ? ($lastChange['marks_after'] ?? null) : null;
            if (is_array($marks) && $marks === []) {
                $marks = null;
            }
        }

        if (! is_array($marks)) {
            return null;
        }

        return collect($marks)
            ->filter(fn ($mark) => is_string($mark) && preg_match('/^\d{2}:\d{2}:\d{2}$/', $mark))
            ->sort()
            ->values()
            ->all();
    }

    /**
     * Devuelve el historial persistido de correcciones de un colaborador.
     *
     * @return list<array<string, mixed>>
     */
    public function changeHistoryForEmployee(string $employeeId): array
    {
        try {
            $dayOverrides = $this->readFile($employeeId)['day_overrides'] ?? [];
        } catch (RuntimeException $exception) {
            report($exception);
            $dayOverrides = [];
        }
        $changes = [];

        foreach ($dayOverrides as $date => $override) {
            if (! is_array($override)) {
                continue;
            }

            foreach (($override['history'] ?? []) as $change) {
                if (! is_array($change)) {
                    continue;
                }

                $changes[] = array_merge($change, [
                    'date' => (string) $date,
                    'employee_id' => $employeeId,
                ]);
            }
        }

        return $changes;
    }

    /**
     * Resuelve tarifa y bono para un día concreto: primero lo individual del día y, si no hay, lo general.
     *
     * @return array{hourly_rate: float, bonus_amount: float, extra_bonus_amount: float, daily_pay_amount: ?float, modified_individual: bool, comment: ?string, excluded: bool}
     */
    public function resolveForDay(array $settings, string $date, bool $isCorrecto): array
    {
        $override = $settings['day_overrides'][$date] ?? [];
        $override = is_array($override) ? $override : [];

        $hourlyRate = $override['hourly_rate'] ?? $settings['hourly_rate'];
        $bonusAmount = $isCorrecto
            ? ($override['bonus_amount'] ?? $settings['bonus_amount'])
            : 0.0;

        return [
            'hourly_rate' => (float) $hourlyRate,
            'bonus_amount' => (float) $bonusAmount,
            'extra_bonus_amount' => (float) ($override['extra_bonus_amount'] ?? 0.0),
            'daily_pay_amount' => isset($override['daily_pay_amount']) ? (float) $override['daily_pay_amount'] : null,
            'modified_individual' => (bool) ($override['modified_individual'] ?? false),
            'comment' => isset($override['comment']) ? (string) $override['comment'] : null,
            'excluded' => (bool) ($override['excluded'] ?? false),
        ];
    }

    /**
     * Aplica un cambio a un día y deja constancia en su historial.
     *
     * @param  array<string, mixed>  $stored
     * @param  array<string, mixed>  $fields
     * @return array<string, mixed>
     */
    private function withDayChange(array $stored, string $date, string $action, array $fields, string $comment, ?int $adminId, array $marksBefore, bool $excluded): array
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1) {
            throw new RuntimeException('La fecha del ajuste no es válida.');
        }

        $isWeekend = Carbon::parse($date)->isWeekend();
        $clean = fn ($value): ?float => $value === null || $value === '' ? null : round(max(0, (float) $value), 2);
        $hourly = $clean($fields['hourly_rate'] ?? null);
        // Regla del negocio: sábados y domingos no generan bono de comida.
        $bonus = $isWeekend && ($fields['bonus_amount'] ?? null) !== null ? 0.0 : $clean($fields['bonus_amount'] ?? null);
        $extra = $clean($fields['extra_bonus_amount'] ?? null);
        $dailyPay = $clean($fields['daily_pay_amount'] ?? null);
        $marks = isset($fields['marks']) && is_array($fields['marks'])
            ? collect($fields['marks'])->map(fn ($mark): string => (string) $mark)->sort()->values()->all()
            : null;

        $dayOverrides = $stored['day_overrides'] ?? [];
        $previous = is_array($dayOverrides[$date] ?? null) ? $dayOverrides[$date] : [];
        $history = is_array($previous['history'] ?? null) ? $previous['history'] : [];
        $general = (float) ($stored['hourly_rate'] ?? self::DEFAULT_HOURLY_RATE);
        $history[] = [
            'action' => $action,
            'admin_id' => $adminId,
            'comment' => $comment,
            'changed_at' => now()->toIso8601String(),
            'marks_before' => array_values($marksBefore),
            'marks_after' => $marks ?? array_values($fields['history_marks_after'] ?? $marksBefore),
            'hourly_rate_before' => $previous['hourly_rate'] ?? $general,
            'hourly_rate_after' => $hourly ?? $general,
            'bonus_before' => $previous['bonus_amount'] ?? null,
            'bonus_after' => $bonus,
            'extra_bonus_before' => $previous['extra_bonus_amount'] ?? 0.0,
            'extra_bonus_after' => $extra ?? 0.0,
            'daily_pay_before' => $previous['daily_pay_amount'] ?? null,
            'daily_pay_after' => $dailyPay,
            'excluded_before' => (bool) ($previous['excluded'] ?? false),
            'excluded_after' => $excluded,
        ];

        $hasIndividual = $hourly !== null || $bonus !== null || $extra !== null || $dailyPay !== null || $marks !== null;
        $entry = [
            'format' => self::OVERRIDE_FORMAT,
            // Las marcas corregidas son una capa administrativa sobre el espejo del biométrico: guardarlas aquí evita que
            // la sincronización vuelva a mostrar las marcas originales del dispositivo.
            'marks' => $marks,
            'modified_individual' => $hasIndividual,
            'excluded' => $excluded,
            'comment' => $comment,
            'modified_by' => $adminId,
            'modified_at' => now()->format('Y-m-d\TH:i:s.uP'),
            'history' => $history,
        ];
        foreach (['hourly_rate' => $hourly, 'bonus_amount' => $bonus, 'extra_bonus_amount' => $extra, 'daily_pay_amount' => $dailyPay] as $key => $value) {
            if ($value !== null) {
                $entry[$key] = $value;
            }
        }
        $dayOverrides[$date] = $entry;

        return [
            'hourly_rate' => $stored['hourly_rate'] ?? self::DEFAULT_HOURLY_RATE,
            'bonus_amount' => $stored['bonus_amount'] ?? self::DEFAULT_BONUS_AMOUNT,
            'day_overrides' => $dayOverrides,
        ];
    }

    /** @param array<string, mixed> $stored */
    private function guardStamp(array $stored, string $date, ?string $expectedStamp): void
    {
        if ($expectedStamp === null) {
            return;
        }
        $current = (string) ($stored['day_overrides'][$date]['modified_at'] ?? '');
        if ($current !== $expectedStamp) {
            throw new AttendanceDayChangedException('Otra persona cambió esta jornada mientras la editabas. Ciérrala y vuelve a abrirla para ver los datos nuevos; no se guardó nada.');
        }
    }

    /** @param array<string, mixed> $override */
    private function isCurrentFormat(array $override): bool
    {
        return (int) ($override['format'] ?? 0) >= self::OVERRIDE_FORMAT;
    }

    /**
     * Lee, cambia y escribe el archivo del colaborador con un candado: dos guardados al mismo tiempo no se pisan. La
     * escritura es atómica (archivo temporal y luego se reemplaza) para que un error a medias no deje el archivo roto.
     */
    private function mutate(string $employeeId, callable $change): void
    {
        $disk = Storage::disk('local');
        $disk->makeDirectory(self::STORAGE_DIR);
        $path = $this->pathFor($employeeId);
        $lockPath = $disk->path($path.'.lock');
        $lock = @fopen($lockPath, 'c');
        if ($lock === false) {
            throw new RuntimeException('No se pudo preparar el guardado del ajuste del checador.');
        }

        try {
            if (! flock($lock, LOCK_EX)) {
                throw new RuntimeException('No se pudo bloquear el archivo del checador para guardar.');
            }
            $data = $change($this->readFile($employeeId));
            $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
            $temporary = $path.'.tmp';
            if (! $disk->put($temporary, $json)) {
                throw new RuntimeException('No se pudo escribir el ajuste del checador.');
            }
            if ($disk->exists($path)) {
                $disk->delete($path);
            }
            if (! $disk->move($temporary, $path)) {
                throw new RuntimeException('No se pudo guardar el ajuste del checador.');
            }
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    /** @return array<string, mixed> */
    private function readFile(string $employeeId): array
    {
        $path = $this->pathFor($employeeId);

        if (! Storage::disk('local')->exists($path)) {
            return [];
        }

        $contents = Storage::disk('local')->get($path);
        $decoded = json_decode((string) $contents, true);

        if (! is_array($decoded)) {
            // Un archivo dañado no debe tomarse como «sin ajustes»: al guardar encima se perderían todos.
            throw new RuntimeException('El archivo de ajustes del checador del ID '.$employeeId.' está dañado; no se modificó.');
        }

        return $decoded;
    }

    private function pathFor(string $employeeId): string
    {
        $safeId = preg_replace('/[^a-zA-Z0-9_\-]/', '_', $employeeId) ?: 'unknown';

        return self::STORAGE_DIR.'/'.$safeId.'.json';
    }
}
