<?php

namespace App\Livewire\Backups;

use App\Services\Backups\SuaBackupCatalog;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Documentos › Respaldos de SUA: los equipos de la carpeta de SUA del servidor (una carpeta por persona) y los respaldos
 * de cada uno, con su fecha, tamaño y descarga. Solo lectura.
 */
class SuaBackups extends Component
{
    /** Equipo elegido (su clave, ver SuaBackupCatalog::machine) */
    #[Url(as: 'equipo', history: true)]
    public string $machine = '';

    public bool $fresh = false;

    public function mount(): void
    {
        Gate::authorize('access-system-backups');
    }

    public function selectMachine(string $key): void
    {
        $this->machine = $key;
    }

    /** «Actualizar»: vuelve a leer la carpeta sin esperar a la caché */
    public function refresh(): void
    {
        $this->fresh = true;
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

        return view('livewire.backups.sua-backups', [
            'connected' => $data['connected'],
            'root' => $data['root'],
            'scannedAt' => $data['scanned_at'],
            'machines' => $machines,
            'current' => $current,
            'staleDays' => max(1, (int) config('sua-backups.stale_days', 7)),
        ])->layout('layouts.app');
    }
}
