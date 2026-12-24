<?php

namespace App\Services\Backups;

use App\Models\SuaBackupEntry;
use App\Models\SuaBackupEvent;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * «Eliminar» y «Editar» (reemplazar) un respaldo de SUA desde el CRM (y, desde Archivos, mandar una carpeta completa a la papelera): nada se borra, el archivo se mueve a la papelera de la carpeta compartida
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
            [$path, $relative] = $this->locate($token);
            $bytes = (int) @filesize($path);
            $to = $this->trash($path, $relative);

            SuaBackupEvent::record(SuaBackupEvent::DELETED, [
                'machine' => $this->machineOf($relative), 'relative_path' => $relative, 'folio' => $this->catalog->folioFrom(basename($relative)), 'bytes' => $bytes,
                'message' => 'Se movió a la papelera: '.$to.'. Se puede recuperar desde ahí.', 'user_id' => $user->getKey(),
            ]);
            // La revisión automática no lo anota como «Ya no está»: ya se sabe a dónde fue
            SuaBackupEntry::query()->where('path_hash', SuaBackupEntry::hashFor($relative))->update(['missing_at' => now()]);
            $this->catalog->forget();

            return ['name' => basename($relative), 'from' => $relative, 'to' => $to];
        });
    }

    /**
     * «Editar» un respaldo: el archivo subido toma su lugar con el mismo nombre (conserva su fecha y folio) y el que había se
     * mueve a la papelera, de donde se puede recuperar. Si el nuevo no se puede escribir, el anterior vuelve a su lugar.
     *
     * @return array{name: string, from: string, to: string}
     */
    public function replace(string $token, string $uploadedPath, string $uploadedName, User $user): array
    {
        return Cache::lock('sua-backups:monitor', 60)->block(10, function () use ($token, $uploadedPath, $uploadedName, $user): array {
            [$path, $relative] = $this->locate($token);
            if (! is_file($uploadedPath) || ! is_readable($uploadedPath)) {
                throw new RuntimeException('No se encontró el archivo subido. Vuelve a elegirlo.');
            }
            $previousBytes = (int) @filesize($path);
            $to = $this->trash($path, $relative);
            $trashed = rtrim($this->catalog->root(), '\\/').DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $to);
            if (! $this->write($uploadedPath, $path)) {
                @unlink($path);
                $this->move($trashed, $path);
                throw new RuntimeException('No se pudo guardar el archivo nuevo en la carpeta de SUA. El anterior se quedó en su lugar.');
            }

            clearstatcache(true, $path);
            $bytes = (int) @filesize($path);
            SuaBackupEvent::record(SuaBackupEvent::REPLACED, [
                'machine' => $this->machineOf($relative), 'relative_path' => $relative, 'folio' => $this->catalog->folioFrom(basename($relative)),
                'bytes' => $bytes, 'previous_bytes' => $previousBytes, 'user_id' => $user->getKey(),
                'message' => 'Se reemplazó con '.$uploadedName.'. El anterior está en la papelera: '.$to.'.',
            ]);
            // La revisión automática no lo anota como «Archivo sustituido»: ya se sabe quién lo cambió
            SuaBackupEntry::query()->where('path_hash', SuaBackupEntry::hashFor($relative))
                ->update(['bytes' => $bytes, 'modified_ts' => (int) @filemtime($path), 'missing_at' => null]);
            $this->catalog->forget();

            return ['name' => basename($relative), 'from' => $relative, 'to' => $to];
        });
    }

    /**
     * Manda una carpeta completa (con todo lo que tiene) a la papelera, conservando dónde estaba: «.papelera\MARTIN…\ALUNA».
     *
     * @return array{name: string, from: string, to: string}
     */
    public function moveFolderToTrash(string $relative, User $user): array
    {
        return Cache::lock('sua-backups:monitor', 60)->block(10, function () use ($relative, $user): array {
            $relative = trim(str_replace('\\', '/', $relative), '/');
            $base = realpath($this->catalog->root());
            $path = $relative === '' ? false : realpath($this->catalog->root().DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $relative));
            $prefix = rtrim(str_replace('\\', '/', (string) $base), '/').'/';
            if ($base === false || $path === false || ! is_dir($path)) {
                throw new RuntimeException('La carpeta ya no está en la carpeta compartida.');
            }
            if (! str_starts_with(Str::lower(str_replace('\\', '/', $path)), Str::lower($prefix))
                || Str::lower($relative) === Str::lower($this->folder()) || str_starts_with(Str::lower($relative), Str::lower($this->folder()).'/')) {
                throw new RuntimeException('La ruta solicitada no está permitida.');
            }
            $to = $this->trash($path, $relative, true);
            $machine = $this->catalog->machineOf($relative, true);

            SuaBackupEvent::record(SuaBackupEvent::DELETED, [
                'machine' => $machine, 'relative_path' => $relative, 'user_id' => $user->getKey(),
                'message' => 'Se movió la carpeta, con todo lo que tenía, a la papelera: '.$to.'. Se puede recuperar desde ahí.',
            ]);
            // La revisión automática no anota «Carpeta ya no está» ni cada archivo de adentro como «Ya no está»
            // (un área entera, como NOMINAS, tiene adentro a varias personas: se revisan todas)
            SuaBackupEntry::query()->when($machine !== '', fn ($query) => $query->where('machine', $machine))->whereNull('missing_at')->get()
                ->filter(fn (SuaBackupEntry $row): bool => Str::lower($row->relative_path) === Str::lower($relative) || str_starts_with(Str::lower($row->relative_path), Str::lower($relative).'/'))
                ->each(fn (SuaBackupEntry $row) => $row->forceFill(['missing_at' => now()])->save());
            $this->catalog->forget();

            return ['name' => basename($relative), 'from' => $relative, 'to' => $to];
        });
    }

    /** Ruta real y relativa del archivo de un token (nunca uno que ya está en la papelera). */
    private function locate(string $token): array
    {
        $path = $this->catalog->resolveDownload($token);
        $root = rtrim(str_replace('\\', '/', (string) realpath($this->catalog->root())), '/');
        $relative = trim(substr(str_replace('\\', '/', $path), strlen($root)), '/');
        if ($relative === '' || str_starts_with(Str::lower($relative), Str::lower($this->folder()).'/')) {
            throw new RuntimeException('Ese archivo ya está en la papelera.');
        }

        return [$path, $relative];
    }

    /** Mueve el archivo a la papelera con su misma carpeta y devuelve a dónde fue (relativo a la raíz). */
    private function trash(string $path, string $relative, bool $isDir = false): string
    {
        $directory = dirname($relative) === '.' ? '' : dirname($relative);
        $targetDirectory = $this->catalog->root().DIRECTORY_SEPARATOR.$this->folder().($directory !== '' ? DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $directory) : '');
        if (! is_dir($targetDirectory) && ! @mkdir($targetDirectory, 0775, true) && ! is_dir($targetDirectory)) {
            throw new RuntimeException('No se pudo crear la papelera en la carpeta de SUA. Revisa los permisos del servidor.');
        }

        // Nunca encima de otro archivo de la papelera: «RESPSUA (2).TBK»
        $name = basename($relative);
        $target = $targetDirectory.DIRECTORY_SEPARATOR.$name;
        // (una carpeta no lleva extensión: «12.-DICIEMBRE (2)», no «12 (2).-DICIEMBRE»)
        $stem = $isDir ? $name : pathinfo($name, PATHINFO_FILENAME);
        $extension = $isDir ? '' : pathinfo($name, PATHINFO_EXTENSION);
        for ($copy = 2; file_exists($target); $copy++) {
            $target = $targetDirectory.DIRECTORY_SEPARATOR.$stem.' ('.$copy.')'.($extension !== '' ? '.'.$extension : '');
        }
        if (! $this->move($path, $target)) {
            throw new RuntimeException($isDir ? 'No se pudo mover la carpeta a la papelera. Puede que SUA o alguien tenga abierto un archivo de ella.' : 'No se pudo mover el respaldo a la papelera. Puede que SUA o alguien lo tenga abierto.');
        }

        return trim(substr(str_replace('\\', '/', $target), strlen(rtrim(str_replace('\\', '/', $this->catalog->root()), '/'))), '/');
    }

    /** Un respaldo suelto en la raíz no es de ningún usuario */
    private function machineOf(string $relative): string
    {
        return $this->catalog->machineOf($relative, false);
    }

    protected function write(string $from, string $to): bool
    {
        return ! file_exists($to) && @copy($from, $to);
    }

    protected function move(string $from, string $to): bool
    {
        return ! file_exists($to) && @rename($from, $to);
    }
}
