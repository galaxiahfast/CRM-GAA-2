<?php

namespace App\Livewire\Backups;

use App\Models\SuaBackupEvent;
use App\Models\SuaBackupFolio;
use App\Services\Backups\SuaBackupCatalog;
use App\Services\Backups\SuaUsbDrives;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Documentos › Respaldos de SUA: los equipos de la carpeta compartida de SUA (una carpeta por persona), con su último
 * respaldo, peso y si se pudo leer todo, y los respaldos de cada uno con su descarga. Solo lectura. La carpeta se vuelve
 * a leer cada «refresh_seconds» mientras la página está abierta. Prepara la copia a USB detectando las memorias conectadas.
 * Abajo, el historial (SuaBackupMonitor): renombrados con folio, respaldos nuevos, sustituidos, movidos o que ya no están,
 * y las descargas; del usuario elegido o de toda la carpeta.
 */
class SuaBackups extends Component
{
    /** Equipo elegido (su clave, ver SuaBackupCatalog::machine) */
    #[Url(as: 'equipo', history: true)]
    public string $machine = '';

    public bool $fresh = false;

    /** Memorias USB detectadas; null mientras se buscan (se buscan después de mostrar la página). */
    public ?array $usbDrives = null;

    /** Historial de toda la carpeta (true) o solo del usuario elegido (false) */
    public bool $historyAll = false;

    public int $historyLimit = 20;

    public function mount(): void
    {
        Gate::authorize('access-system-backups');
    }

    public function selectMachine(string $key): void
    {
        $this->machine = $key;
        $this->historyLimit = 20;
    }

    public function showHistory(bool $all): void
    {
        $this->historyAll = $all;
        $this->historyLimit = 20;
    }

    public function moreHistory(): void
    {
        $this->historyLimit = min(500, $this->historyLimit + 20);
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

        $history = SuaBackupEvent::query()->with('user:id,name,last_name')
            ->when(! $this->historyAll, fn ($query) => $query->where('machine', $current['name'] ?? ''))
            ->orderByDesc('occurred_at')->orderByDesc('id')
            ->limit($this->historyLimit + 1)
            ->get();

        return view('livewire.backups.sua-backups', [
            'connected' => $data['connected'],
            'root' => $data['root'],
            'scannedAt' => $data['scanned_at'],
            'machines' => $machines,
            'current' => $current,
            'staleDays' => max(1, (int) config('sua-backups.stale_days', 7)),
            'readEvery' => max(30, (int) config('sua-backups.refresh_seconds', 120)),
            'usbEnabled' => (bool) config('sua-backups.usb.enabled', true),
            'usbFolder' => (string) config('sua-backups.usb.folder', 'RESPALDOS SUA'),
            'loose' => $data['loose'] ?? [],
            'history' => $history->take($this->historyLimit),
            'historyMore' => $history->count() > $this->historyLimit,
            'lastFolio' => SuaBackupFolio::query()->max('folio'),
            'watchEnabled' => (bool) config('sua-backups.watch.enabled'),
            'renameEnabled' => (bool) config('sua-backups.watch.rename', true),
            'timezone' => (string) config('time-control.timezone', 'America/Mexico_City'),
        ])->layout('layouts.app');
    }
}
