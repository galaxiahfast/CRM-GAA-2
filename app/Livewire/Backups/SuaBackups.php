<?php

namespace App\Livewire\Backups;

use App\Models\SuaBackupEvent;
use App\Models\SuaBackupFolio;
use App\Models\User;
use App\Services\Backups\SuaBackupCatalog;
use App\Services\Backups\SuaBackupTrash;
use App\Services\Backups\SuaUsbDrives;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;
use Livewire\Attributes\Url;
use Livewire\Component;
use RuntimeException;
use Throwable;

/**
 * Documentos › Respaldos de SUA, en dos apartados (como Gráficos Generales):
 *
 *  - Respaldos: los equipos de la carpeta compartida (una carpeta por persona) con su último respaldo, peso y acceso; los
 *    respaldos del elegido, un mes a la vez (menú con los meses que tienen respaldos); el resumen y la copia a USB.
 *  - Historial: lo que pasó en la carpeta (SuaBackupMonitor) y las descargas, solo del periodo consultado y, si se elige,
 *    de un usuario.
 *
 * La carpeta se vuelve a leer cada «refresh_seconds» mientras la página está abierta.
 */
class SuaBackups extends Component
{
    public const SECTIONS = ['respaldos', 'historial'];

    /** Tope de movimientos del historial en una consulta (con un periodo más corto se ven todos). */
    public const HISTORY_CAP = 500;

    #[Url(as: 'seccion', history: true)]
    public string $section = 'respaldos';

    /** Equipo elegido (su clave, ver SuaBackupCatalog::machine) */
    #[Url(as: 'equipo', history: true)]
    public string $machine = '';

    /** Año de los respaldos del equipo elegido (AAAA); vacío = el actual */
    #[Url(as: 'anio', history: true)]
    public string $year = '';

    /** Mes de los respaldos del equipo elegido (AAAA-MM); vacío = el actual (o, en otro año, el de su último respaldo) */
    #[Url(as: 'mes', history: true)]
    public string $month = '';

    /** Periodo del historial (AAAA-MM-DD) */
    public string $from = '';

    public string $to = '';

    /** Usuario del historial (nombre de su carpeta); vacío = toda la carpeta */
    public string $historyMachine = '';

    public bool $fresh = false;

    /** Memorias USB detectadas; null mientras se buscan (se buscan después de mostrar la página). */
    public ?array $usbDrives = null;

    /** Respaldo que se va a eliminar (su token) y lo que pide la confirmación: contraseña y código del autenticador */
    public ?string $deleteToken = null;

    public string $deletePassword = '';

    public string $deleteTwoFactorCode = '';

    /** Aviso de error (se muestra como en las demás pantallas) y aviso de lo que se hizo */
    public ?string $errorMessage = null;

    public int $errorSeq = 0;

    public ?string $notice = null;

    public function mount(): void
    {
        Gate::authorize('access-system-backups');

        $this->section = in_array($this->section, self::SECTIONS, true) ? $this->section : 'respaldos';
        // El historial empieza con esta semana (del lunes a hoy), como el atajo «Esta semana» del periodo
        $today = $this->today();
        $this->from = $today->copy()->startOfWeek(Carbon::MONDAY)->toDateString();
        $this->to = $today->toDateString();
    }

    public function showSection(string $section): void
    {
        $this->section = in_array($section, self::SECTIONS, true) ? $section : 'respaldos';
    }

    public function selectMachine(string $key): void
    {
        $this->machine = $key;
        $this->year = '';
        $this->month = '';
    }

    /** Al cambiar de año se abre su mes más reciente (en el año actual, el mes actual) */
    public function updatedYear(): void
    {
        $this->month = '';
    }

    public function updatedFrom(): void
    {
        $this->from = $this->validDate($this->from, $this->today()->startOfWeek(Carbon::MONDAY)->toDateString());
    }

    public function updatedTo(): void
    {
        $this->to = $this->validDate($this->to, $this->today()->toDateString());
    }

    /** «Consultar historial»: el periodo queda en orden (si «Desde» es posterior a «Hasta», se intercambian). */
    public function consultHistory(): void
    {
        $this->updatedFrom();
        $this->updatedTo();
        if ($this->from > $this->to) {
            [$this->from, $this->to] = [$this->to, $this->from];
        }
    }

    /** Revisión automática mientras la página está abierta: vuelve a leer la carpeta compartida y las memorias USB. */
    public function poll(SuaUsbDrives $drives): void
    {
        $this->fresh = true;
        if ($this->usbDrives !== null) {
            $this->usbDrives = $drives->detect(true);
        }
    }

    /** Icono de eliminar: pide contraseña y código del autenticador, como «Eliminar» en Gestión de Respaldos. */
    public function openDelete(string $token, SuaBackupCatalog $catalog): void
    {
        Gate::authorize('access-system-backups');
        $this->notice = null;
        $user = auth()->user();
        if ($user === null || blank($user->two_factor_secret) || blank($user->two_factor_confirmed_at)) {
            $this->reportFailure('Para eliminar respaldos, activa y confirma la autenticación en dos pasos en tu perfil.');

            return;
        }
        try {
            $catalog->resolveDownload($token);
        } catch (RuntimeException $exception) {
            $this->reportFailure($exception->getMessage());

            return;
        }
        $this->deleteToken = $token;
        $this->deletePassword = '';
        $this->deleteTwoFactorCode = '';
        $this->resetErrorBag(['deletePassword', 'deleteTwoFactorCode']);
    }

    public function closeDelete(): void
    {
        $this->deleteToken = null;
        $this->deletePassword = '';
        $this->deleteTwoFactorCode = '';
        $this->resetErrorBag(['deletePassword', 'deleteTwoFactorCode']);
    }

    public function deleteBackup(TwoFactorAuthenticationProvider $twoFactor, SuaBackupTrash $trash): void
    {
        Gate::authorize('access-system-backups');
        if ($this->deleteToken === null) {
            return;
        }
        $this->resetErrorBag(['deletePassword', 'deleteTwoFactorCode']);
        $this->validate([
            'deletePassword' => ['required', 'string'],
            'deleteTwoFactorCode' => ['required', 'digits:6'],
        ], [
            'deletePassword.required' => 'Escribe tu contraseña.',
            'deleteTwoFactorCode.required' => 'Escribe el código de tu autenticador.',
            'deleteTwoFactorCode.digits' => 'El código debe tener 6 dígitos.',
        ]);

        $user = auth()->user();
        $rateKey = 'sua-backup-delete:'.($user?->getAuthIdentifier() ?? request()->ip());
        if (RateLimiter::tooManyAttempts($rateKey, 5)) {
            $this->addError('deleteTwoFactorCode', 'Demasiados intentos. Espera '.RateLimiter::availableIn($rateKey).' segundos.');

            return;
        }
        RateLimiter::hit($rateKey, 60);

        if ($user === null || ! Hash::check($this->deletePassword, (string) $user->password)) {
            $this->addError('deletePassword', 'La contraseña no es correcta.');

            return;
        }
        try {
            $validCode = filled($user->two_factor_secret) && filled($user->two_factor_confirmed_at)
                && $twoFactor->verify(decrypt($user->two_factor_secret), $this->deleteTwoFactorCode);
        } catch (Throwable) {
            $validCode = false;
        }
        if (! $validCode) {
            $this->addError('deleteTwoFactorCode', 'El código del autenticador no es correcto.');

            return;
        }

        try {
            $moved = $trash->moveToTrash($this->deleteToken, $user);
        } catch (RuntimeException $exception) {
            $this->closeDelete();
            $this->reportFailure($exception->getMessage());

            return;
        }
        RateLimiter::clear($rateKey);
        $this->closeDelete();
        $this->fresh = true;
        $this->notice = 'Se movió '.$moved['name'].' a la papelera de la carpeta de SUA ('.$moved['to'].'). Se puede recuperar desde ahí.';
    }

    private function reportFailure(string $message): void
    {
        $this->errorMessage = $message;
        $this->errorSeq++;
    }

    public function loadUsb(SuaUsbDrives $drives): void
    {
        $this->usbDrives = $drives->detect(true);
    }

    public function render(SuaBackupCatalog $catalog)
    {
        $data = $catalog->catalog($this->fresh);
        // Los sueltos de una lectura guardada antes de que tuvieran descarga llegan sin token: se completa aquí
        $data['loose'] = collect($data['loose'] ?? [])->map(fn (array $file): array => $file + ['folder' => '', 'token' => $catalog->token($file['name'])])->all();
        $this->fresh = false;
        $machines = $data['machines'];
        $current = collect($machines)->firstWhere('key', $this->machine) ?? ($machines[0] ?? null);
        if ($current !== null) {
            $this->machine = $current['key'];
        }

        // Año y mes: por omisión los actuales; los menús llevan los años y meses con respaldos (y el actual, aunque
        // todavía no tenga) para navegar hacia atrás
        $today = $this->today();
        $currentYear = $today->format('Y');
        $currentMonth = $today->format('Y-m');
        $byMonth = collect($current['backups'] ?? [])
            ->groupBy(fn (array $backup): string => substr($backup['date'], 0, 7))
            ->map(fn ($backups): int => $backups->count());
        if ($this->year === '' && preg_match('/^\d{4}-\d{2}$/', $this->month)) {
            $this->year = substr($this->month, 0, 4);
        }
        $years = $byMonth->keys()->map(fn (string $month): string => substr($month, 0, 4))->push($currentYear)->unique()->sortDesc()->values()
            ->map(fn (string $year): array => ['value' => $year, 'count' => (int) $byMonth->filter(fn (int $count, string $month): bool => str_starts_with($month, $year.'-'))->sum()]);
        if (! $years->contains('value', $this->year)) {
            $this->year = $currentYear;
        }
        $months = $byMonth->filter(fn (int $count, string $month): bool => str_starts_with($month, $this->year.'-'));
        if ($this->year === $currentYear && ! $months->has($currentMonth)) {
            $months->put($currentMonth, 0);
        }
        $months = $months->sortKeysDesc()->map(fn (int $count, string $month): array => ['value' => $month, 'count' => $count])->values();
        if (! $months->contains('value', $this->month)) {
            $this->month = $this->year === $currentYear ? $currentMonth : (string) ($months->first()['value'] ?? '');
        }
        $monthBackups = collect($current['backups'] ?? [])->filter(fn (array $backup): bool => $this->month !== '' && str_starts_with($backup['date'], $this->month))->values()->all();

        return view('livewire.backups.sua-backups', [
            'connected' => $data['connected'],
            'root' => $data['root'],
            'scannedAt' => $data['scanned_at'],
            'machines' => $machines,
            'current' => $current,
            'years' => $years->all(),
            'months' => $months->all(),
            'monthBackups' => $monthBackups,
            'avatars' => $this->avatars($machines),
            // El respaldo a eliminar puede ser del usuario elegido o uno suelto en la raíz
            'pendingDelete' => $this->deleteToken !== null ? collect($current['backups'] ?? [])->merge($data['loose'])->firstWhere('token', $this->deleteToken) : null,
            'staleMonths' => max(1, (int) config('sua-backups.stale_months', 1)),
            'readEvery' => max(30, (int) config('sua-backups.refresh_seconds', 120)),
            'usbEnabled' => (bool) config('sua-backups.usb.enabled', true),
            'usbFolder' => (string) config('sua-backups.usb.folder', 'RESPALDOS SUA'),
            'loose' => $data['loose'],
            'lastFolio' => SuaBackupFolio::query()->max('folio'),
            'watchEnabled' => (bool) config('sua-backups.watch.enabled'),
            'renameEnabled' => (bool) config('sua-backups.watch.rename', true),
            'timezone' => $this->timezone(),
        ] + ($this->section === 'historial' ? $this->history($machines) : []))->layout('layouts.app');
    }

    /** Movimientos del periodo consultado (y del usuario elegido), del más reciente al más antiguo, con su resumen. */
    private function history(array $machines): array
    {
        $zone = $this->timezone();
        $appZone = (string) config('app.timezone');
        $start = Carbon::parse($this->from, $zone)->startOfDay()->timezone($appZone);
        $end = Carbon::parse($this->to, $zone)->endOfDay()->timezone($appZone);
        $query = SuaBackupEvent::query()
            ->whereBetween('occurred_at', [$start, $end])
            ->when($this->historyMachine !== '', fn ($query) => $query->where('machine', $this->historyMachine));

        $counts = (clone $query)->selectRaw('type, COUNT(*) AS total')->groupBy('type')->pluck('total', 'type')->map(fn ($total): int => (int) $total);
        $events = (clone $query)->with('user:id,name,last_name')
            ->orderByDesc('occurred_at')->orderByDesc('id')
            ->limit(self::HISTORY_CAP)
            ->get();

        $count = fn (array $types): int => (int) $counts->only($types)->sum();
        $summary = collect([
            ['Movimientos', (int) $counts->sum()],
            ['Renombrados con folio', $count([SuaBackupEvent::RENAMED])],
            ['Respaldos nuevos', $count([SuaBackupEvent::ADDED])],
            ['Archivos sustituidos', $count([SuaBackupEvent::CHANGED])],
            ['Ya no están', $count([SuaBackupEvent::MISSING, SuaBackupEvent::FOLDER_MISSING])],
            ['Descargas', $count([SuaBackupEvent::DOWNLOADED])],
            ['Avisos de acceso', $count([SuaBackupEvent::DENIED, SuaBackupEvent::OFFLINE, SuaBackupEvent::RENAME_FAILED])],
        ])->sortBy(fn (array $row): string => Str::lower(Str::ascii($row[0])))->values()->all();

        // Usuarios para el filtro: los de la carpeta y los que ya solo están en el historial (su carpeta se borró)
        $people = collect(array_column($machines, 'name'))
            ->merge(SuaBackupEvent::query()->where('machine', '!=', '')->distinct()->pluck('machine'))
            ->unique()->sort(fn (string $a, string $b): int => strnatcasecmp($a, $b))->values();
        $peopleOptions = collect([['value' => '', 'label' => 'Toda la carpeta']])
            ->merge($people->map(fn (string $name): array => ['value' => $name, 'label' => $name]))
            ->all();

        return [
            'history' => $events,
            'historyTotal' => (int) $counts->sum(),
            'historySummary' => $summary,
            'historyPeople' => $peopleOptions,
            'historyCap' => self::HISTORY_CAP,
        ];
    }

    /**
     * Foto de cada usuario: la de su cuenta del CRM (la que subió o su ilustración por defecto) buscándolo por su nombre
     * completo, que es el de su carpeta. Si no tiene cuenta, la ilustración por defecto según su nombre, como en el CRM.
     *
     * @return array<string, string>
     */
    private function avatars(array $machines): array
    {
        if ($machines === []) {
            return [];
        }
        $norm = fn (string $text): string => trim(preg_replace('/\s+/', ' ', Str::lower(Str::ascii($text))));
        $users = User::query()->get();
        $byName = $users->keyBy(fn (User $user): string => $norm($user->name.' '.$user->last_name));
        $avatars = [];
        foreach ($machines as $machine) {
            $folder = $norm($machine['name']);
            $user = $byName->get($folder);
            if ($user === null) {
                // Por palabras: todas las del nombre de la cuenta (al menos tres) están en el de la carpeta, y es una sola
                $words = explode(' ', $folder);
                $matches = $users->filter(function (User $candidate) use ($norm, $words): bool {
                    $own = array_filter(explode(' ', $norm($candidate->name.' '.$candidate->last_name)));

                    return count($own) >= 3 && array_diff($own, $words) === [];
                });
                $user = $matches->count() === 1 ? $matches->first() : null;
            }
            $avatars[$machine['name']] = $user !== null
                ? $user->avatarUrl()
                : (new User)->forceFill(['id' => crc32($machine['name']) % 1000, 'name' => $machine['name']])->defaultAvatarUrl();
        }

        return $avatars;
    }

    private function validDate(string $value, string $fallback): string
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return $fallback;
        }
        try {
            return Carbon::createFromFormat('!Y-m-d', $value)->toDateString() === $value ? $value : $fallback;
        } catch (Throwable) {
            return $fallback;
        }
    }

    private function today(): Carbon
    {
        return now($this->timezone())->startOfDay();
    }

    private function timezone(): string
    {
        return (string) config('time-control.timezone', 'America/Mexico_City');
    }
}
