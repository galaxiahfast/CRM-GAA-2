<?php

namespace App\Http\Controllers;

use App\Services\Backups\SuaBackupCatalog;
use Illuminate\Support\Facades\Gate;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Descarga un respaldo de SUA (solo lectura: el archivo se entrega tal cual, sin moverlo ni cambiarlo). */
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

        return response()->download($path, basename($path), [
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
