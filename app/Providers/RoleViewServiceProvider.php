<?php

namespace App\Providers;

use App\Http\Middleware\RoleViewReadOnly;
use App\Models\User;
use App\Services\RoleView\RoleView;
use App\Services\RoleView\WriteTracker;
use Illuminate\Auth\Events\Authenticated;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

use function Livewire\on;

/** Vista de becario: el rol Becario en memoria, y el aviso de «no se guardó» en Livewire. */
class RoleViewServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(RoleView::class);
        $this->app->scoped(WriteTracker::class);
    }

    public function boot(): void
    {
        // Cada vez que se lee la cuenta de la sesión (una vez por petición) se le pone el rol Becario si la vista está encendida
        Event::listen(Authenticated::class, function (Authenticated $event): void {
            if ($event->user instanceof User) {
                app(RoleView::class)->apply($event->user);
            }
        });

        // Si un botón o un campo de Livewire intentó guardar, la pantalla recibe «role-view-blocked» y sale el aviso
        // de que no se guardó (nunca se queda callado).
        Event::listen(QueryExecuted::class, function (QueryExecuted $query): void {
            app(WriteTracker::class)->record($query->sql);
        });
        // Solo cuenta lo que hace la persona: mientras corre el método o el cambio de un campo. No cuenta lo que se guarda al
        // dibujar la pantalla ni los refrescos solos ($refresh de wire:poll), como el chat que marca los mensajes leídos.
        $arm = function (): ?\Closure {
            if (! app(RoleView::class)->active()) {
                return null;
            }
            app(WriteTracker::class)->arm();

            return function (): void {
                app(WriteTracker::class)->disarm();
            };
        };
        on('update', fn () => $arm());
        on('call', fn ($component, $method) => $method === '$refresh' ? null : $arm());
        on('destroy', function ($component, $context): void {
            if (app(RoleView::class)->active() && app(WriteTracker::class)->pull()) {
                $context->pushEffect('dispatches', ['name' => 'role-view-blocked', 'params' => ['message' => RoleViewReadOnly::MESSAGE]]);
            }
        });
    }
}
