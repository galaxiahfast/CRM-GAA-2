<?php

namespace App\Http\Middleware;

use App\Services\ManagerControl\CatalogInsertConnection;
use App\Services\ManagerControl\WriteConnection;
use App\Services\RoleView\BlockedManagerControlConnection;
use App\Services\RoleView\RoleView;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * La vista de becario es solo para ver. Mientras un administrador la tiene encendida:
 * - cada petición corre dentro de una transacción que se deshace al terminar, así que nada de lo que se haga
 *   (iniciar el cronómetro, checar, mandar un mensaje, marcar algo como leído…) queda guardado;
 * - ManagerControl, los correos, las tareas en cola y el envío del Cronómetro quedan apagados (están fuera de la
 *   base del CRM y no se podrían deshacer);
 * - los formularios normales (no Livewire) no se envían y el perfil (foto, contraseña) no se abre.
 * El interruptor para volver y cerrar sesión sí funcionan, fuera de la transacción.
 */
class RoleViewReadOnly
{
    /** Rutas que sí corren fuera de la transacción. */
    private const PASS_THROUGH = ['role-view.toggle', 'logout'];

    /** Pantallas de la cuenta: aquí se cambian la foto, la contraseña o la verificación en dos pasos. */
    private const BLOCKED_PAGES = ['profile.show', 'api-tokens.index'];

    public const MESSAGE = 'Estás en modo becario, que es solo para ver: nada se guarda. Vuelve a administrador para hacer cambios.';

    public function __construct(private RoleView $roleView) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->hasSession() || ! $this->roleView->active() || $request->routeIs(...self::PASS_THROUGH)) {
            return $next($request);
        }

        $this->switchOffOutsideWrites();

        if ($request->routeIs(...self::BLOCKED_PAGES)) {
            return redirect()->route('inicio')->with('role_view_blocked', 'Tu perfil no se abre en modo becario: ahí se cambian tu foto, tu contraseña y tu acceso.');
        }

        $livewire = $request->routeIs('livewire.update', 'livewire.upload-file', 'livewire.preview-file');

        if (! $livewire && ! $request->isMethodSafe()) {
            return $request->expectsJson()
                ? response()->json(['message' => self::MESSAGE], 403)
                : back()->with('role_view_blocked', self::MESSAGE);
        }

        $connection = DB::connection();
        $level = $connection->transactionLevel();
        $connection->beginTransaction();

        try {
            return $next($request);
        } finally {
            // Se deshace todo, incluso si quedó alguna transacción de la página abierta por un error
            if ($connection->transactionLevel() > $level) {
                $connection->rollBack($level);
            }
        }
    }

    private function switchOffOutsideWrites(): void
    {
        config([
            'managercontrol.write.enabled' => false,
            'managercontrol.timer_sync.enabled' => false,
            'managercontrol.catalog_write.enabled' => false,
            'mail.default' => 'array',
            // Las tareas en cola (avisos, envíos) se descartan
            'queue.connections.role-view' => ['driver' => 'null'],
            'queue.default' => 'role-view',
        ]);

        app()->instance(WriteConnection::class, new BlockedManagerControlConnection);
        app()->instance(CatalogInsertConnection::class, new BlockedManagerControlConnection);
    }
}
