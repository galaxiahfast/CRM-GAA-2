<?php

namespace App\Livewire\Concerns;

use App\Models\AccessPermission;
use Livewire\Attributes\Locked;

/**
 * Seguro para cambios que afectan a varias personas: antes de aplicar, el panel muestra qué se va a tocar
 * y espera un «Sí, aplicar». La confirmación vive en el servidor, así que no se puede saltar desde el navegador.
 */
trait ConfirmsImpact
{
    /** ['action', 'title', 'message', 'items', 'confirm', 'danger'] mientras se espera la confirmación. */
    #[Locked]
    public ?array $impactPrompt = null;

    #[Locked]
    public bool $impactConfirmed = false;

    public function confirmImpact(): void
    {
        $action = $this->impactPrompt['action'] ?? null;
        $this->impactPrompt = null;

        if (! is_string($action) || ! method_exists($this, $action)) {
            return;
        }

        $this->impactConfirmed = true;

        try {
            app()->call([$this, $action]);
        } finally {
            $this->impactConfirmed = false;
        }
    }

    public function cancelImpact(): void
    {
        $this->impactPrompt = null;
        $this->impactConfirmed = false;
    }

    /**
     * Devuelve true cuando hay que detenerse a preguntar; false cuando ya se confirmó y se puede seguir.
     *
     * @param  array<int, string>  $items
     */
    protected function askImpact(string $action, string $title, string $message, array $items = [], string $confirm = 'Sí, aplicar', bool $danger = false): bool
    {
        if ($this->impactConfirmed) {
            return false;
        }

        $this->impactPrompt = [
            'action' => $action,
            'title' => $title,
            'message' => $message,
            'items' => array_values(array_slice($items, 0, 8)),
            'more' => max(0, count($items) - 8),
            'confirm' => $confirm,
            'danger' => $danger,
        ];

        return true;
    }

    protected function peopleLabel(int $count): string
    {
        return $count === 1 ? '1 persona' : "{$count} personas";
    }

    /**
     * Renglones «Se agrega: …» / «Se quita: …» entre dos juegos de apartados (solo los activos).
     *
     * @param  array<int|string, mixed>  $before
     * @param  array<int|string, mixed>  $after
     * @return list<string>
     */
    protected function describePermissionChanges(array $before, array $after): array
    {
        $normalize = fn (array $ids): array => collect($ids)->filter(fn ($id) => is_numeric($id))->map(fn ($id) => (int) $id)->unique()->values()->all();
        $before = $normalize($before);
        $after = $normalize($after);
        $added = array_diff($after, $before);
        $removed = array_diff($before, $after);

        if ($added === [] && $removed === []) {
            return [];
        }

        $names = AccessPermission::query()->active()->whereKey([...$added, ...$removed])
            ->orderBy('module')->orderBy('sort_order')->get(['id', 'name', 'module'])
            ->mapWithKeys(fn ($permission) => [(int) $permission->id => trim(($permission->module ? $permission->module.' · ' : '').$permission->name)]);

        return [
            ...collect($added)->filter(fn ($id) => $names->has($id))->map(fn ($id) => 'Se agrega: '.$names[$id])->sort()->values()->all(),
            ...collect($removed)->filter(fn ($id) => $names->has($id))->map(fn ($id) => 'Se quita: '.$names[$id])->sort()->values()->all(),
        ];
    }
}
