<?php

namespace App\Http\Controllers;

use App\Models\SuaBackupEvent;
use App\Services\Backups\SuaBackupCatalog;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

/**
 * Descarga un respaldo de SUA (el archivo se entrega tal cual, sin moverlo ni cambiarlo) y lo anota en el historial. Un
 * respaldo renombrado por el CRM («2026-12-22_F00015_RESPSUA.TBK») se descarga como «RESPSUA.TBK», listo para restaurar.
 */
class SuaBackupDownloadController extends Controller
{
    public function __invoke(string $token, SuaBackupCatalog $catalog): BinaryFileResponse
    {
        Gate::authorize('access-system-backups');

        try {
            $path = $catalog->resolveDownload($token);
        } catch (RuntimeException $exception) {
            abort(404, $exception->getMessage());
        }

        $relative = trim(Str::after(str_replace('\\', '/', $path), str_replace('\\', '/', (string) realpath($catalog->root()))), '/');
        $name = $catalog->downloadName(basename($path));
        try {
            SuaBackupEvent::record(SuaBackupEvent::DOWNLOADED, [
                'machine' => str_contains($relative, '/') ? Str::before($relative, '/') : '',
                'relative_path' => $relative,
                'folio' => $catalog->folioFrom(basename($path)),
                'bytes' => (int) @filesize($path),
                'message' => 'Se descargó como '.$name.'.',
                'user_id' => auth()->id(),
            ]);
        } catch (Throwable $exception) {
            // El historial no debe impedir la descarga, pero el error queda en el registro del servidor
            report($exception);
        }

        return response()->download($path, $name, [
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
