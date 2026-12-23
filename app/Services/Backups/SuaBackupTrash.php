<?php

namespace App\Services\Backups;

use App\Models\SuaBackupEntry;
use App\Models\SuaBackupEvent;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * «Eliminar» un respaldo de SUA desde el CRM: no lo borra, lo mueve a la papelera de la carpeta compartida
 * (config sua-backups.trash_folder, «.papelera»), conservando su carpeta («.papelera\MARTIN…\ALUNA\…»), para poder
 * recuperarlo. La papelera empieza con punto: la página y la revisión automática no la cuentan como un usuario.
 * Queda en el historial quién lo eliminó y a dónde fue.
 */
class SuaBackupTrash
{
    public function __construct(private readonly SuaBackupCatalog $catalog) {}

    public function folder(): string
    {
        return trim((string) config('sua-backups.trash_folder', '.papelera'), '\\/') ?: '.papelera';
    }

    /**
     * @return array{name: string, from: string, to: string}
     */
    public function moveToTrash(string $token, User $user): array
    {
        return Cache::lock('sua-backups:monitor', 60)->block(10, function () use ($token, $user): array {
            $path = $this->catalog->resolveDownload($token);
            $root = rtrim(str_replace('\\', '/', (string) realpath($this->catalog->root())), '/');
            $relative = trim(substr(str_replace('\\', '/', $path), strlen($root)), '/');
            if ($relative === '' || str_starts_with(Str::lower($relative), Str::lower($this->folder()).'/')) {
                throw new RuntimeException('Ese archivo ya está en la papelera.');
            }

            $directory = dirname($relative) === '.' ? '' : dirname($relative);
            $targetDirectory = $this->catalog->root().DIRECTORY_SEPARATOR.$this->folder().($directory !== '' ? DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $directory) : '');
            if (! is_dir($targetDirectory) && ! @mkdir($targetDirectory, 0775, true) && ! is_dir($targetDirectory)) {
                throw new RuntimeException('No se pudo crear la papelera en la carpeta de SUA. Revisa los permisos del servidor.');
            }

            // Nunca encima de otro archivo de la papelera: «RESPSUA (2).TBK»
            $name = basename($relative);
            $target = $targetDirectory.DIRECTORY_SEPARATOR.$name;
            for ($copy = 2; file_exists($target); $copy++) {
                $target = $targetDirectory.DIRECTORY_SEPARATOR.pathinfo($name, PATHINFO_FILENAME).' ('.$copy.')'.(pathinfo($name, PATHINFO_EXTENSION) !== '' ? '.'.pathinfo($name, PATHINFO_EXTENSION) : '');
            }

            $bytes = (int) @filesize($path);
            if (! $this->move($path, $target)) {
                throw new RuntimeException('No se pudo mover el respaldo a la papelera. Puede que SUA o alguien lo tenga abierto.');
            }

            $to = trim(substr(str_replace('\\', '/', $target), strlen(rtrim(str_replace('\\', '/', $this->catalog->root()), '/'))), '/');
            // Un respaldo suelto en la raíz no es de ningún usuario
            $machine = str_contains($relative, '/') ? Str::before($relative, '/') : '';
            SuaBackupEvent::record(SuaBackupEvent::DELETED, [
                'machine' => $machine, 'relative_path' => $relative, 'folio' => $this->catalog->folioFrom($name), 'bytes' => $bytes,
                'message' => 'Se movió a la papelera: '.$to.'. Se puede recuperar desde ahí.', 'user_id' => $user->getKey(),
            ]);
            // La revisión automática no lo anota como «Ya no está»: ya se sabe a dónde fue
            SuaBackupEntry::query()->where('path_hash', SuaBackupEntry::hashFor($relative))->update(['missing_at' => now()]);
            $this->catalog->forget();

            return ['name' => $name, 'from' => $relative, 'to' => $to];
        });
    }

    protected function move(string $from, string $to): bool
    {
        return ! file_exists($to) && @rename($from, $to);
    }
}
