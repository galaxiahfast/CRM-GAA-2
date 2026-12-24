<?php

namespace App\Services\Backups;

use App\Models\SuaBackupEntry;
use App\Models\SuaBackupEvent;
use App\Models\User;
use FilesystemIterator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use RuntimeException;
use SplFileInfo;
use Throwable;

/**
 * Documentos › Respaldos de SUA › Archivos: la carpeta compartida como en el Explorador de Windows. Se entra a las carpetas,
 * se crean carpetas, se suben respaldos y se mueven o mandan a la papelera carpetas y archivos.
 *
 *  - Nunca se escribe encima de nada: un archivo subido con un nombre que ya existe se guarda como «RESPSUA (2).TBK», y
 *    mover a donde ya hay algo con el mismo nombre no se hace.
 *  - Nada se borra: «Eliminar» mueve a la papelera de la carpeta compartida (ver SuaBackupTrash), de donde se recupera.
 *  - Cada ruta que llega de la página se revisa: nunca fuera de la carpeta compartida, ni las ocultas ni la papelera.
 *  - Todo queda en el historial con quién lo hizo, y el inventario de la revisión automática se pone al día para que no lo
 *    vuelva a anotar como «Respaldo nuevo», «Se movió» o «Ya no está».
 */
class SuaFileManager
{
    /** Lo que no se sube a la carpeta de respaldos: programas y scripts que se podrían ejecutar desde ahí */
    public const BLOCKED_EXTENSIONS = ['exe', 'bat', 'cmd', 'com', 'msi', 'msp', 'scr', 'pif', 'cpl', 'dll', 'sys', 'ps1', 'psm1', 'vbs', 'vbe', 'js', 'jse', 'wsf', 'wsh', 'hta', 'lnk', 'reg', 'jar', 'php', 'phar', 'sh', 'py'];

    public const MAX_NAME = 150;

    /** Tope de carpetas que se ofrecen como destino al mover (para no colgar la página) */
    public const MAX_FOLDERS = 3000;

    /** Nombres que Windows no deja usar */
    private const RESERVED = ['con', 'prn', 'aux', 'nul', 'com1', 'com2', 'com3', 'com4', 'com5', 'com6', 'com7', 'com8', 'com9', 'lpt1', 'lpt2', 'lpt3', 'lpt4', 'lpt5', 'lpt6', 'lpt7', 'lpt8', 'lpt9'];

    public function __construct(private readonly SuaBackupCatalog $catalog, private readonly SuaBackupTrash $trash) {}

    public function root(): string
    {
        return $this->catalog->root();
    }

    /**
     * Ruta relativa limpia («MARTIN…/ALUNA»; «» es la raíz). Nunca «..», partes vacías, ocultas (como la papelera) ni
     * caracteres que Windows no acepta.
     */
    public function clean(string $relative): string
    {
        $relative = trim(str_replace('\\', '/', $relative), '/');
        if ($relative === '') {
            return '';
        }
        $parts = explode('/', $relative);
        foreach ($parts as $part) {
            if ($part === '' || $part === '.' || $part === '..' || $this->hidden($part) || preg_match('/[\x00-\x1F<>:"|?*]/', $part) === 1) {
                throw new RuntimeException('La carpeta no es válida.');
            }
        }

        return implode('/', $parts);
    }

    /** Ruta en el servidor para mostrar (\\Win-8i52fe1nc9l\SUA\MARTIN…\ALUNA) */
    public function display(string $relative): string
    {
        return $relative === '' ? $this->root() : $this->root().DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $relative);
    }

    /** Carpeta de una ruta («MARTIN…/ALUNA/RESPSUA.TBK» → «MARTIN…/ALUNA»; en la raíz, «») */
    public function parent(string $relative): string
    {
        $parent = dirname($relative);

        return $parent === '.' || $parent === '' ? '' : str_replace('\\', '/', $parent);
    }

    /**
     * Lo que hay en una carpeta: primero las carpetas y luego los archivos, por nombre.
     *
     * @return array{path: string, folders: list<array{name: string, path: string, items: ?int, modified_at: string}>, files: list<array{name: string, path: string, bytes: int, modified_at: string, token: string}>}
     */
    public function list(string $relative): array
    {
        $relative = $this->clean($relative);
        $directory = $this->resolve($relative, true);
        $items = $this->entries($directory);
        if ($items === null) {
            throw new RuntimeException('No se pudo abrir '.$this->display($relative).'. Revisa sus permisos en el servidor.');
        }

        $folders = [];
        $files = [];
        foreach ($items as $item) {
            $name = $item->getFilename();
            if ($this->hidden($name)) {
                continue;
            }
            $path = $relative === '' ? $name : $relative.'/'.$name;
            if ($item->isDir()) {
                $children = $this->entries($item->getPathname());
                $folders[] = [
                    'name' => $name, 'path' => $path,
                    'items' => $children === null ? null : count(array_filter($children, fn (SplFileInfo $child): bool => ! $this->hidden($child->getFilename()))),
                    'modified_at' => $this->when((int) $item->getMTime()),
                ];
            } elseif ($item->isFile()) {
                $files[] = [
                    'name' => $name, 'path' => $path, 'bytes' => (int) $item->getSize(),
                    'modified_at' => $this->when((int) $item->getMTime()), 'token' => $this->catalog->token($path),
                ];
            }
        }
        $byName = fn (array $a, array $b): int => strnatcasecmp($a['name'], $b['name']);
        usort($folders, $byName);
        usort($files, $byName);

        return ['path' => $relative, 'folders' => $folders, 'files' => $files];
    }

    /**
     * Todas las carpetas (para elegir a dónde mover), de la raíz hacia adentro y por nombre.
     *
     * @return list<string>
     */
    public function folders(): array
    {
        $maxDepth = max(1, (int) config('sua-backups.watch.max_depth', 6));
        $found = [];
        $walk = function (string $relative, int $depth) use (&$walk, &$found, $maxDepth): void {
            $items = $this->entries($this->display($relative));
            if ($items === null) {
                return;
            }
            $names = [];
            foreach ($items as $item) {
                if ($item->isDir() && ! $this->hidden($item->getFilename())) {
                    $names[] = $item->getFilename();
                }
            }
            natcasesort($names);
            foreach ($names as $name) {
                if (count($found) >= self::MAX_FOLDERS) {
                    return;
                }
                $path = $relative === '' ? $name : $relative.'/'.$name;
                $found[] = $path;
                if ($depth < $maxDepth) {
                    $walk($path, $depth + 1);
                }
            }
        };
        $walk('', 1);

        return $found;
    }

    /** Nombre válido para una carpeta o un archivo, o RuntimeException con lo que está mal. */
    public function validName(string $name, string $what = 'El nombre'): string
    {
        $name = trim(preg_replace('/\s+/u', ' ', $name) ?? '');
        $name = rtrim($name, '. ');
        if ($name === '') {
            throw new RuntimeException('Escribe un nombre.');
        }
        if (preg_match('/[\x00-\x1F<>:"\/\\\\|?*]/', $name) === 1) {
            throw new RuntimeException($what.' no puede llevar estos caracteres: \ / : * ? " < > |');
        }
        if ($this->hidden($name)) {
            throw new RuntimeException($what.' no puede empezar con punto ni con ~$: se esconden en la carpeta compartida.');
        }
        if (in_array(Str::lower(pathinfo($name, PATHINFO_FILENAME)), self::RESERVED, true)) {
            throw new RuntimeException('Windows no deja usar el nombre '.$name.'.');
        }
        if (mb_strlen($name) > self::MAX_NAME) {
            throw new RuntimeException($what.' es muy largo (más de '.self::MAX_NAME.' letras).');
        }

        return $name;
    }

    /** ¿Se puede subir un archivo con este nombre? (no programas ni scripts) */
    public function allowedFile(string $name): bool
    {
        return ! in_array(Str::lower(pathinfo($name, PATHINFO_EXTENSION)), self::BLOCKED_EXTENSIONS, true);
    }

    /** Crea una carpeta dentro de otra. Devuelve su ruta relativa. */
    public function createFolder(string $parent, string $name, User $user): string
    {
        $name = $this->validName($name, 'El nombre de la carpeta');

        return $this->locked(function () use ($parent, $name, $user): string {
            $parent = $this->clean($parent);
            $this->resolve($parent, true);
            $relative = $parent === '' ? $name : $parent.'/'.$name;
            $target = $this->display($relative);
            if (file_exists($target)) {
                throw new RuntimeException('En '.$this->display($parent).' ya hay una carpeta o un archivo llamado '.$name.'.');
            }
            if (! @mkdir($target, 0775) && ! is_dir($target)) {
                throw new RuntimeException('No se pudo crear la carpeta '.$name.'. Revisa los permisos del servidor.');
            }

            SuaBackupEvent::record(SuaBackupEvent::FOLDER_ADDED, [
                'machine' => $this->machineOf($relative, true), 'relative_path' => $relative, 'user_id' => $user->getKey(),
                'message' => 'Se creó desde el CRM.',
            ]);
            $this->remember($relative, true, $target);
            $this->catalog->forget();

            return $relative;
        });
    }

    /**
     * Guarda un archivo subido en una carpeta. Nunca encima de otro: si ya hay uno con ese nombre se guarda como
     * «RESPSUA (2).TBK».
     *
     * @return array{name: string, path: string, renamed: bool, bytes: int}
     */
    public function upload(string $parent, string $uploadedPath, string $originalName, User $user): array
    {
        $name = $this->validName(basename(str_replace('\\', '/', $originalName)), 'El nombre del archivo');
        if (! $this->allowedFile($name)) {
            throw new RuntimeException('No se suben archivos .'.Str::upper(pathinfo($name, PATHINFO_EXTENSION)).' (programas o scripts) a la carpeta de respaldos.');
        }
        if (! is_file($uploadedPath) || ! is_readable($uploadedPath)) {
            throw new RuntimeException('No se encontró '.$name.' después de subirlo. Vuelve a intentarlo.');
        }

        return $this->locked(function () use ($parent, $name, $uploadedPath, $user): array {
            $parent = $this->clean($parent);
            $directory = $this->resolve($parent, true);
            $final = $this->freeName($directory, $name);
            $target = $directory.DIRECTORY_SEPARATOR.$final;
            if (! @copy($uploadedPath, $target)) {
                @unlink($target);
                throw new RuntimeException('No se pudo guardar '.$name.' en '.$this->display($parent).'. Revisa los permisos del servidor y el espacio libre.');
            }
            clearstatcache(true, $target);
            $relative = $parent === '' ? $final : $parent.'/'.$final;
            $bytes = (int) @filesize($target);

            SuaBackupEvent::record(SuaBackupEvent::UPLOADED, [
                'machine' => $this->machineOf($relative, false), 'relative_path' => $relative, 'bytes' => $bytes, 'user_id' => $user->getKey(),
                'message' => $final === $name ? 'Se subió desde el CRM.' : 'Se subió desde el CRM como '.$final.': ya había un '.$name.' en esa carpeta.',
            ]);
            $this->remember($relative, false, $target);
            $this->catalog->forget();

            return ['name' => $final, 'path' => $relative, 'renamed' => $final !== $name, 'bytes' => $bytes];
        });
    }

    /**
     * Mueve una carpeta o un archivo a otra carpeta, con el mismo nombre.
     *
     * @return array{name: string, from: string, to: string, is_dir: bool}
     */
    public function move(string $relative, string $destination, User $user): array
    {
        return $this->locked(function () use ($relative, $destination, $user): array {
            $relative = $this->clean($relative);
            $destination = $this->clean($destination);
            if ($relative === '') {
                throw new RuntimeException('Elige una carpeta o un archivo.');
            }
            $source = $this->resolve($relative, null);
            $isDir = is_dir($source);
            $this->resolve($destination, true);
            $name = basename($relative);
            if ($destination === $this->parent($relative)) {
                throw new RuntimeException($name.' ya está en '.$this->display($destination).'. Elige otra carpeta.');
            }
            if ($isDir && ($this->same($destination, $relative) || $this->inside($destination, $relative))) {
                throw new RuntimeException('Una carpeta no se puede mover dentro de sí misma.');
            }
            $to = $destination === '' ? $name : $destination.'/'.$name;
            if (file_exists($this->display($to))) {
                throw new RuntimeException('En '.$this->display($destination).' ya hay algo llamado '.$name.'. Cámbiale el nombre o elige otra carpeta.');
            }
            if (! @rename($source, $this->display($to))) {
                throw new RuntimeException('No se pudo mover '.$name.'. Puede que SUA o alguien tenga abierto '.($isDir ? 'un archivo de la carpeta' : 'el archivo').'.');
            }

            SuaBackupEvent::record(SuaBackupEvent::MOVED, [
                'machine' => $this->machineOf($to, $isDir), 'relative_path' => $to, 'previous_path' => $relative, 'user_id' => $user->getKey(),
                'bytes' => $isDir ? null : (int) @filesize($this->display($to)),
                'message' => 'Se movió desde el CRM.',
            ]);
            $this->retarget($relative, $to);
            $this->catalog->forget();

            return ['name' => $name, 'from' => $relative, 'to' => $to, 'is_dir' => $isDir];
        });
    }

    /**
     * Cambia el nombre de una carpeta o de un archivo sin sacarlo de donde está. Nunca escribe encima de otro: si ya hay
     * algo con ese nombre, no se cambia. Un archivo no puede quedar como programa (.EXE, .BAT…).
     *
     * @return array{name: string, from: string, to: string, is_dir: bool}
     */
    public function rename(string $relative, string $newName, User $user): array
    {
        return $this->locked(function () use ($relative, $newName, $user): array {
            $relative = $this->clean($relative);
            if ($relative === '') {
                throw new RuntimeException('Elige una carpeta o un archivo.');
            }
            $source = $this->resolve($relative, null);
            $isDir = is_dir($source);
            $name = $this->validName($newName, $isDir ? 'El nombre de la carpeta' : 'El nombre del archivo');
            $old = basename($relative);
            if ($name === $old) {
                throw new RuntimeException('Es el mismo nombre que ya tiene. Escribe otro.');
            }
            if (! $isDir && ! $this->allowedFile($name)) {
                throw new RuntimeException('El archivo no puede quedar como programa o script (.'.Str::upper(pathinfo($name, PATHINFO_EXTENSION)).').');
            }
            $parent = $this->parent($relative);
            $to = $parent === '' ? $name : $parent.'/'.$name;
            $target = $this->display($to);
            // En Windows «aluna» y «ALUNA» son el mismo: si solo cambian mayúsculas, se pasa por un nombre de paso
            $caseOnly = Str::lower($name) === Str::lower($old);
            if (! $caseOnly && file_exists($target)) {
                throw new RuntimeException('En '.$this->display($parent).' ya hay '.($isDir ? 'algo' : 'otro archivo').' llamado '.$name.'. Escribe otro nombre.');
            }
            $done = $caseOnly
                ? (@rename($source, $step = $source.'.crm-'.Str::random(6)) && (@rename($step, $target) || (@rename($step, $source) && false)))
                : @rename($source, $target);
            if (! $done) {
                throw new RuntimeException('No se pudo cambiar el nombre de '.$old.'. Puede que SUA o alguien tenga abierto '.($isDir ? 'un archivo de la carpeta' : 'el archivo').'.');
            }

            SuaBackupEvent::record(SuaBackupEvent::NAME_CHANGED, [
                'machine' => $this->machineOf($to, $isDir), 'relative_path' => $to, 'previous_path' => $relative, 'user_id' => $user->getKey(),
                'bytes' => $isDir ? null : (int) @filesize($target),
                'message' => 'Se cambió el nombre desde el CRM (antes: '.$old.').',
            ]);
            $this->retarget($relative, $to);
            $this->catalog->forget();

            return ['name' => $name, 'from' => $relative, 'to' => $to, 'is_dir' => $isDir];
        });
    }

    /**
     * Manda una carpeta (con todo lo que tiene) o un archivo a la papelera de la carpeta compartida.
     *
     * @return array{name: string, to: string, is_dir: bool}
     */
    public function moveToTrash(string $relative, User $user): array
    {
        $relative = $this->clean($relative);
        if ($relative === '') {
            throw new RuntimeException('Elige una carpeta o un archivo.');
        }
        $path = $this->resolve($relative, null);
        if (is_file($path)) {
            $moved = $this->trash->moveToTrash($this->catalog->token($relative), $user);

            return ['name' => $moved['name'], 'to' => $moved['to'], 'is_dir' => false];
        }

        $moved = $this->trash->moveFolderToTrash($relative, $user);

        return ['name' => $moved['name'], 'to' => $moved['to'], 'is_dir' => true];
    }

    /** Ruta real comprobada (que exista y quede dentro de la carpeta compartida); $dir: true carpeta, false archivo, null cualquiera */
    private function resolve(string $relative, ?bool $dir): string
    {
        $base = realpath($this->root());
        if ($base === false) {
            throw new RuntimeException('No se pudo acceder a la carpeta de SUA ('.$this->root().').');
        }
        if ($relative === '') {
            return $base;
        }
        $path = realpath($this->display($relative));
        if ($path === false || ($dir === true && ! is_dir($path)) || ($dir === false && ! is_file($path))) {
            throw new RuntimeException(basename($relative).' ya no está en '.$this->display($this->parent($relative)).'. Se volvió a leer la carpeta.');
        }
        if (! str_starts_with($this->normalize($path), $this->normalize($base).'/')) {
            throw new RuntimeException('La ruta solicitada no está permitida.');
        }

        return $path;
    }

    /** «RESPSUA.TBK» → «RESPSUA (2).TBK», «RESPSUA (3).TBK»… si ya existe */
    private function freeName(string $directory, string $name): string
    {
        $final = $name;
        $stem = pathinfo($name, PATHINFO_FILENAME);
        $extension = pathinfo($name, PATHINFO_EXTENSION);
        for ($copy = 2; file_exists($directory.DIRECTORY_SEPARATOR.$final); $copy++) {
            $final = $stem.' ('.$copy.')'.($extension !== '' ? '.'.$extension : '');
        }

        return $final;
    }

    /** Lo que hace el CRM no lo vuelve a anotar la revisión automática (solo si ya lleva inventario) */
    private function remember(string $relative, bool $isDir, string $path): void
    {
        if (! SuaBackupEntry::query()->exists()) {
            return;
        }
        clearstatcache(true, $path);
        SuaBackupEntry::query()->updateOrCreate(['path_hash' => SuaBackupEntry::hashFor($relative)], [
            'relative_path' => $relative, 'machine' => $this->machineOf($relative, $isDir), 'is_dir' => $isDir,
            'bytes' => $isDir ? 0 : (int) @filesize($path), 'modified_ts' => $isDir ? 0 : (int) @filemtime($path), 'denied' => false,
            'first_seen_at' => now(), 'last_seen_at' => now(), 'missing_at' => null,
        ]);
    }

    /** El inventario pasa a la ruta nueva (la carpeta y todo lo que tiene dentro) */
    private function retarget(string $from, string $to): void
    {
        // Todo lo de adentro es del mismo usuario (su carpeta); se filtra aquí sin LIKE. Un área entera (NOMINAS) tiene a
        // varias personas: se revisan todas
        $owner = $this->machineOf($from, true);
        $rows = SuaBackupEntry::query()->when($owner !== '', fn ($query) => $query->where('machine', $owner))->get();
        foreach ($rows as $row) {
            if (! $this->same($row->relative_path, $from) && ! $this->inside($row->relative_path, $from)) {
                continue;
            }
            $path = $to.substr($row->relative_path, strlen($from));
            $hash = SuaBackupEntry::hashFor($path);
            SuaBackupEntry::query()->where('path_hash', $hash)->whereKeyNot($row->getKey())->delete();
            $row->forceFill(['path_hash' => $hash, 'relative_path' => $path, 'machine' => $this->machineOf($path, $row->is_dir)])->save();
        }
    }

    private function locked(callable $callback): mixed
    {
        return Cache::lock('sua-backups:monitor', 120)->block(10, $callback);
    }

    private function same(string $a, string $b): bool
    {
        return $this->normalize($a) === $this->normalize($b);
    }

    /** ¿$path está dentro de la carpeta $folder? */
    private function inside(string $path, string $folder): bool
    {
        return $folder === '' || str_starts_with($this->normalize($path), $this->normalize($folder).'/');
    }

    private function machineOf(string $relative, bool $isDir): string
    {
        return $this->catalog->machineOf($relative, $isDir);
    }

    /**
     * @return list<SplFileInfo>|null
     */
    protected function entries(string $path): ?array
    {
        try {
            return iterator_to_array(new FilesystemIterator($path, FilesystemIterator::SKIP_DOTS), false);
        } catch (Throwable) {
            return null;
        }
    }

    private function hidden(string $name): bool
    {
        return str_starts_with($name, '.') || str_starts_with($name, '~$') || in_array(Str::lower($name), ['thumbs.db', 'desktop.ini'], true);
    }

    private function normalize(string $path): string
    {
        $path = rtrim(str_replace('\\', '/', $path), '/');

        return PHP_OS_FAMILY === 'Windows' ? Str::lower($path) : $path;
    }

    private function when(int $timestamp): string
    {
        return Carbon::createFromTimestamp($timestamp)->timezone((string) config('time-control.timezone', 'America/Mexico_City'))->format('Y-m-d H:i:s');
    }
}
