<?php

namespace App\Livewire\Backups;

use App\Models\SuaBackupEvent;
use App\Models\SuaBackupFolio;
use App\Services\Backups\SuaBackupCatalog;
use App\Services\Backups\SuaUsbDrives;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Livewire\Attributes\Url;
use Livewire\Component;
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

    /** Mes de los respaldos del equipo elegido (AAAA-MM); vacío = el de su último respaldo */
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

    /** «Actualizar»: vuelve a leer la carpeta y las USB sin esperar a la caché */
    public function refresh(SuaUsbDrives $drives): void
    {
        $this->fresh = true;
        $this->usbDrives = $drives->detect(true);
    }

    /** Revisión automática mientras la página está abierta: vuelve a leer la carpeta compartida (no las USB). */
    public function poll(): void
    {
        $this->fresh = true;
    }

    public function loadUsb(SuaUsbDrives $drives): void
    {
        $this->usbDrives = $drives->detect(true);
    }

    public function render(SuaBackupCatalog $catalog)
    {
        $data = $catalog->catalog($this->fresh);
        $this->fresh = false;
        $machines = $data['machines'];
        $current = collect($machines)->firstWhere('key', $this->machine) ?? ($machines[0] ?? null);
        if ($current !== null) {
            $this->machine = $current['key'];
        }

        // Meses del equipo elegido, del más reciente al más antiguo, con cuántos respaldos tiene cada uno
        $months = collect($current['backups'] ?? [])
            ->groupBy(fn (array $backup): string => substr($backup['date'], 0, 7))
            ->map(fn ($backups, string $month): array => ['value' => $month, 'count' => $backups->count(), 'bytes' => (int) $backups->sum('bytes')])
            ->sortKeysDesc()
            ->values();
        if (! $months->contains('value', $this->month)) {
            $this->month = (string) ($months->first()['value'] ?? '');
        }
        $monthBackups = collect($current['backups'] ?? [])->filter(fn (array $backup): bool => $this->month !== '' && str_starts_with($backup['date'], $this->month))->values()->all();

        return view('livewire.backups.sua-backups', [
            'connected' => $data['connected'],
            'root' => $data['root'],
            'scannedAt' => $data['scanned_at'],
            'machines' => $machines,
            'current' => $current,
            'months' => $months->all(),
            'monthBackups' => $monthBackups,
            'staleDays' => max(1, (int) config('sua-backups.stale_days', 7)),
            'readEvery' => max(30, (int) config('sua-backups.refresh_seconds', 120)),
            'usbEnabled' => (bool) config('sua-backups.usb.enabled', true),
            'usbFolder' => (string) config('sua-backups.usb.folder', 'RESPALDOS SUA'),
            'loose' => $data['loose'] ?? [],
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
