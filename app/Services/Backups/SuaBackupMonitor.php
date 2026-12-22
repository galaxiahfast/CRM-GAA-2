<?php

namespace App\Services\Backups;

use App\Models\SuaBackupEntry;
use App\Models\SuaBackupEvent;
use App\Models\SuaBackupFolio;
use FilesystemIterator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use SplFileInfo;
use Throwable;

/**
 * Vigila la carpeta compartida de SUA (config/sua-backups.php › watch), en el servidor, cada minuto:
 *
 *  1. Compara la carpeta con lo que había en la revisión anterior y anota en el historial lo que apareció, cambió, se
 *     movió o desapareció, y las carpetas que se dejaron de poder abrir.
 *  2. Renombra cada «RESPSUA.TBK» con la fecha del respaldo y un folio que nunca se repite
 *     («2026-12-22_F00015_RESPSUA.TBK»), en la misma carpeta, para que el siguiente respaldo no lo sustituya.
 *
 * Nunca borra, copia encima ni mueve archivos a otra carpeta: lo único que cambia en la carpeta es el nombre. No toca un
 * archivo que se sigue escribiendo (modificado hace menos de «settle_seconds» o cuyo tamaño cambia mientras se revisa), y
 * Windows tampoco deja renombrar un archivo que SUA tenga abierto. Si no se puede leer la carpeta, o una parte de ella, no
 * da nada por desaparecido.
 */
class SuaBackupMonitor
{
    private const LOCK = 'sua-backups:monitor';

    public function __construct(private readonly SuaBackupCatalog $catalog) {}

    /**
     * @return array{connected: bool, locked: bool, dry_run: bool, entries: int, renamed: list<array{from: string, to: string, folio: string}>, events: list<array{type: string, label: string, path: ?string, message: ?string}>}
     */
    public function run(bool $dryRun = false): array
    {
        $result = ['connected' => false, 'locked' => false, 'dry_run' => $dryRun, 'entries' => 0, 'renamed' => [], 'events' => []];
        $lock = Cache::lock(self::LOCK, 900);
        if (! $lock->get()) {
            return ['locked' => true] + $result;
        }

        // En una prueba («--dry-run») todo se anota dentro de una transacción que al final se deshace y no se renombra nada
        $connection = DB::connection((new SuaBackupEvent)->getConnectionName());
        if ($dryRun) {
            $connection->beginTransaction();
        }
        $firstEvent = (int) (SuaBackupEvent::query()->max('id') ?? 0);

        try {
            $result = $this->check($dryRun) + $result;
            $result['events'] = SuaBackupEvent::query()->where('id', '>', $firstEvent)->orderBy('id')->get()
                ->map(fn (SuaBackupEvent $event): array => ['type' => $event->type, 'label' => $event->label(), 'path' => $event->relative_path, 'message' => $event->message])
                ->all();
        } finally {
            if ($dryRun) {
                $connection->rollBack();
            }
            $lock->release();
        }

        if (! $dryRun && ($result['events'] !== [] || $result['renamed'] !== [])) {
            $this->catalog->forget();
        }

        return $result;
    }

    private function check(bool $dryRun): array
    {
        $root = $this->catalog->root();
        $reachable = is_dir($root) && is_readable($root) && $this->entries($root) !== null;
        $this->access($reachable, $root);
        if (! $reachable) {
            return ['connected' => false];
        }

        $scan = $this->scan($root);
        $this->compare($scan);
        $renamed = (bool) config('sua-backups.watch.rename', true) ? $this->renameAll($scan, $dryRun) : [];

        return ['connected' => true, 'entries' => count($scan['entries']), 'renamed' => $renamed];
    }

    /** Avisa una sola vez cuando la carpeta compartida deja de estar disponible y cuando vuelve. */
    private function access(bool $reachable, string $root): void
    {
        $last = SuaBackupEvent::query()->whereIn('type', [SuaBackupEvent::OFFLINE, SuaBackupEvent::ONLINE])->latest('id')->value('type');
        if (! $reachable && $last !== SuaBackupEvent::OFFLINE) {
            SuaBackupEvent::record(SuaBackupEvent::OFFLINE, ['message' => 'No se pudo leer '.$root.'. Mientras no haya acceso no se da nada por desaparecido.']);
        } elseif ($reachable && $last === SuaBackupEvent::OFFLINE) {
            SuaBackupEvent::record(SuaBackupEvent::ONLINE, ['message' => 'Se volvió a leer '.$root.'.']);
        }
    }

    /**
     * Recorre la carpeta compartida.
     *
     * @return array{entries: array<string, array{is_dir: bool, bytes: int, mtime: int, denied: bool}>, denied: list<string>, busy: list<string>, truncated: bool}
     */
    private function scan(string $root): array
    {
        $maxDepth = max(1, (int) config('sua-backups.watch.max_depth', 6));
        $maxEntries = max(100, (int) config('sua-backups.watch.max_entries', 20000));
        $settle = max(0, (int) config('sua-backups.watch.settle_seconds', 120));
        $now = now()->getTimestamp();
        $scan = ['entries' => [], 'denied' => [], 'busy' => [], 'truncated' => false];
        $pending = [[$root, 0]];

        while ($pending !== []) {
            [$path, $depth] = array_pop($pending);
            $items = $this->entries($path);
            if ($items === null) {
                $relative = $this->relative($path);
                $scan['denied'][] = $relative;
                if ($relative !== '') {
                    $scan['entries'][$relative]['denied'] = true;
                }

                continue;
            }
            foreach ($items as $item) {
                if ($this->hidden($item->getFilename())) {
                    continue;
                }
                if (count($scan['entries']) >= $maxEntries) {
                    $scan['truncated'] = true;
                    break 2;
                }
                $relative = $this->relative($item->getPathname());
                if ($item->isDir()) {
                    $scan['entries'][$relative] = ['is_dir' => true, 'bytes' => 0, 'mtime' => 0, 'denied' => false];
                    if ($depth < $maxDepth) {
                        $pending[] = [$item->getPathname(), $depth + 1];
                    }
                } elseif ($item->isFile()) {
                    $mtime = (int) $item->getMTime();
                    // Se está escribiendo (o se acaba de escribir): se revisa en la siguiente vuelta
                    if ($now - $mtime < $settle) {
                        $scan['busy'][] = $relative;

                        continue;
                    }
                    $scan['entries'][$relative] = ['is_dir' => false, 'bytes' => (int) $item->getSize(), 'mtime' => $mtime, 'denied' => false];
                }
            }
        }

        return $scan;
    }

    private function compare(array $scan): void
    {
        $now = now();
        /** @var Collection<string, SuaBackupEntry> $known */
        $known = SuaBackupEntry::query()->get()->keyBy('path_hash');
        $starting = $known->isEmpty();
        $added = [];

        foreach ($scan['entries'] as $relative => $info) {
            $hash = SuaBackupEntry::hashFor($relative);
            $row = $known->get($hash);
            $machine = $this->machineOf($relative, $info['is_dir']);
            if ($row === null) {
                $row = SuaBackupEntry::query()->create([
                    'path_hash' => $hash, 'relative_path' => $relative, 'machine' => $machine, 'is_dir' => $info['is_dir'],
                    'bytes' => $info['bytes'], 'modified_ts' => $info['mtime'], 'denied' => $info['denied'],
                    'first_seen_at' => $now, 'last_seen_at' => $now,
                ]);
                $known->put($hash, $row);
                if (! $starting) {
                    $added[$relative] = $row;
                }
                if ($info['denied']) {
                    $this->event(SuaBackupEvent::DENIED, $relative, ['message' => 'La carpeta existe pero no se pudo abrir. Revisa sus permisos en el servidor.']);
                }

                continue;
            }

            if ($row->missing_at !== null) {
                $this->event(SuaBackupEvent::RESTORED, $relative, ['bytes' => $info['is_dir'] ? null : $info['bytes']]);
            } elseif (! $info['is_dir'] && ($row->bytes !== $info['bytes'] || $row->modified_ts !== $info['mtime'])) {
                // Mismo nombre, otro contenido: se guardó encima un respaldo nuevo
                $this->event(SuaBackupEvent::CHANGED, $relative, [
                    'bytes' => $info['bytes'], 'previous_bytes' => $row->bytes,
                    'message' => 'Se guardó encima: antes del '.$this->when($row->modified_ts).', ahora del '.$this->when($info['mtime']).'.',
                ]);
            }
            if ($info['is_dir'] && $row->denied !== $info['denied']) {
                $this->event($info['denied'] ? SuaBackupEvent::DENIED : SuaBackupEvent::READABLE, $relative, $info['denied'] ? ['message' => 'La carpeta existe pero no se pudo abrir. Revisa sus permisos en el servidor.'] : []);
            }
            $row->forceFill([
                'relative_path' => $relative, 'bytes' => $info['bytes'], 'modified_ts' => $info['mtime'], 'denied' => $info['denied'],
                'last_seen_at' => $now, 'missing_at' => null,
            ])->save();
        }

        // Lo que ya no está. Si la lectura quedó incompleta, no se da nada por desaparecido.
        $gone = $scan['truncated'] ? collect() : $known->filter(fn (SuaBackupEntry $row): bool => $row->missing_at === null
            && ! array_key_exists($row->relative_path, $scan['entries'])
            && ! $this->covered($row->relative_path, $scan));

        foreach ($gone as $row) {
            // ¿Es el mismo archivo en otra carpeta (mismo peso y fecha)? Entonces se movió, no se borró.
            $twin = $row->is_dir ? null : collect($added)->first(fn (SuaBackupEntry $new): bool => ! $new->is_dir && $new->bytes === $row->bytes && $new->modified_ts === $row->modified_ts);
            if ($twin !== null) {
                unset($added[$twin->relative_path]);
                $this->event(SuaBackupEvent::MOVED, $twin->relative_path, ['previous_path' => $row->relative_path, 'bytes' => $twin->bytes]);
            } else {
                $this->event($row->is_dir ? SuaBackupEvent::FOLDER_MISSING : SuaBackupEvent::MISSING, $row->relative_path, [
                    'bytes' => $row->is_dir ? null : $row->bytes,
                    'message' => $row->is_dir ? 'La carpeta ya no está en la carpeta compartida.' : 'Ya no está en su carpeta: se borró, se movió o se renombró fuera del CRM.',
                ]);
            }
            $row->forceFill(['missing_at' => $now])->save();
        }

        foreach ($added as $relative => $row) {
            $this->event($row->is_dir ? SuaBackupEvent::FOLDER_ADDED : SuaBackupEvent::ADDED, $relative, ['bytes' => $row->is_dir ? null : $row->bytes]);
        }

        if ($starting && $scan['entries'] !== []) {
            $files = collect($scan['entries'])->reject(fn (array $info): bool => $info['is_dir']);
            SuaBackupEvent::record(SuaBackupEvent::STARTED, [
                'bytes' => (int) $files->sum('bytes'),
                'message' => 'Se registró lo que ya había: '.$this->plural($files->count(), 'archivo', 'archivos').' en '.$this->plural(count($scan['entries']) - $files->count(), 'carpeta', 'carpetas').'.',
            ]);
        }
    }

    /** Renombra cada RESPSUA.TBK con su fecha y folio, del más antiguo al más nuevo. */
    private function renameAll(array $scan, bool $dryRun): array
    {
        $names = collect((array) config('sua-backups.watch.file_names', ['RESPSUA.TBK']))->map(fn ($name): string => Str::lower((string) $name))->all();
        $candidates = collect($scan['entries'])
            ->filter(fn (array $info, string $relative): bool => ! $info['is_dir'] && in_array(Str::lower(basename($relative)), $names, true))
            ->sortBy('mtime');
        if ($candidates->isEmpty()) {
            return [];
        }

        // El siguiente folio nunca repite uno ya usado: ni en la base de datos ni en un nombre de la carpeta
        $fromNames = collect(array_keys($scan['entries']))
            ->map(fn (string $relative): int => preg_match('/(?:^|_)F(\d{3,})_/i', basename($relative), $match) ? (int) $match[1] : 0)
            ->max() ?? 0;
        $folio = max((int) (SuaBackupFolio::query()->max('folio') ?? 0), $fromNames);
        $renamed = [];
        // Una sola espera para todos: después se comprueba que ninguno siguiera cambiando
        $wait = max(0, (int) config('sua-backups.watch.stable_wait_seconds', 2));
        if ($wait > 0) {
            sleep($wait);
        }

        foreach ($candidates as $relative => $info) {
            $path = $this->absolute($relative);
            if (! $this->stable($path, $info)) {
                continue;
            }

            $date = Carbon::createFromTimestamp($info['mtime'])->timezone($this->timezone())->toDateString();
            $directory = dirname($path);
            do {
                $folio++;
                $fileName = $date.'_'.SuaBackupFolio::code($folio).'_'.basename($relative);
            } while (file_exists($directory.DIRECTORY_SEPARATOR.$fileName));
            $target = $directory.DIRECTORY_SEPARATOR.$fileName;
            $targetRelative = $this->relative($target);

            if (! $dryRun && ! $this->move($path, $target, $error)) {
                $folio--;
                // Se avisa una vez; si sigue sin poder, no se repite cada minuto
                $last = SuaBackupEvent::query()->where('relative_path', $relative)->latest('id')->value('type');
                if ($last !== SuaBackupEvent::RENAME_FAILED) {
                    $this->event(SuaBackupEvent::RENAME_FAILED, $relative, ['bytes' => $info['bytes'], 'message' => 'Se intentará de nuevo en la siguiente revisión. '.$error]);
                }

                continue;
            }

            SuaBackupFolio::query()->create([
                'folio' => $folio, 'machine' => $this->machineOf($relative, false), 'original_path' => $relative,
                'file_name' => $fileName, 'relative_path' => $targetRelative, 'bytes' => $info['bytes'],
                'backup_at' => Carbon::createFromTimestamp($info['mtime']), 'renamed_at' => now(),
            ]);
            $this->event(SuaBackupEvent::RENAMED, $targetRelative, ['previous_path' => $relative, 'folio' => $folio, 'bytes' => $info['bytes'], 'message' => 'Antes: '.basename($relative).'. Ahora: '.$fileName.'.']);
            $this->retarget($relative, $targetRelative);
            $renamed[] = ['from' => $relative, 'to' => $targetRelative, 'folio' => SuaBackupFolio::code($folio)];
        }

        return $renamed;
    }

    /** El archivo sigue igual que al revisarlo (no se está escribiendo). */
    private function stable(string $path, array $info): bool
    {
        clearstatcache(true, $path);
        $size = @filesize($path);
        $mtime = @filemtime($path);

        return $size !== false && $mtime !== false && (int) $size === $info['bytes'] && (int) $mtime === $info['mtime'];
    }

    /** Cambia solo el nombre (misma carpeta). Nunca encima de otro archivo. */
    protected function move(string $from, string $to, ?string &$error = null): bool
    {
        if (file_exists($to)) {
            $error = 'Ya existe un archivo con el nombre nuevo.';

            return false;
        }
        $done = @rename($from, $to);
        if (! $done) {
            $error = 'Puede que SUA o alguien lo tenga abierto. '.(error_get_last()['message'] ?? '');
        }

        return $done;
    }

    /** El renglón del inventario pasa a la ruta nueva (no es un archivo que desapareció). */
    private function retarget(string $from, string $to): void
    {
        $toHash = SuaBackupEntry::hashFor($to);
        $row = SuaBackupEntry::query()->where('path_hash', SuaBackupEntry::hashFor($from))->first();
        SuaBackupEntry::query()->where('path_hash', $toHash)->whereKeyNot($row?->getKey())->delete();
        $row?->forceFill(['path_hash' => $toHash, 'relative_path' => $to])->save();
    }

    private function event(string $type, ?string $relative, array $attributes = []): void
    {
        SuaBackupEvent::record($type, ['machine' => $relative !== null ? $this->machineOf($relative, $type === SuaBackupEvent::FOLDER_ADDED || $type === SuaBackupEvent::FOLDER_MISSING || $type === SuaBackupEvent::DENIED || $type === SuaBackupEvent::READABLE) : '', 'relative_path' => $relative] + $attributes);
    }

    /** La ruta está dentro de algo que no se pudo leer o que se está escribiendo: no se sabe si sigue ahí. */
    private function covered(string $relative, array $scan): bool
    {
        if (in_array($relative, $scan['busy'], true)) {
            return true;
        }
        foreach ($scan['denied'] as $denied) {
            if ($denied === '' || $relative === $denied || str_starts_with($relative, $denied.'/')) {
                return true;
            }
        }
        // Más hondo de lo que se revisa
        return substr_count($relative, '/') > max(1, (int) config('sua-backups.watch.max_depth', 6));
    }

    /** Carpeta del usuario a la que pertenece una ruta («» para lo que está suelto en la raíz). */
    private function machineOf(string $relative, bool $isDir): string
    {
        return str_contains($relative, '/') ? Str::before($relative, '/') : ($isDir ? $relative : '');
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

    private function relative(string $path): string
    {
        $root = rtrim(str_replace('\\', '/', $this->catalog->root()), '/');

        return trim(substr(str_replace('\\', '/', $path), strlen($root)), '/');
    }

    private function absolute(string $relative): string
    {
        return $this->catalog->root().DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $relative);
    }

    private function hidden(string $name): bool
    {
        return str_starts_with($name, '.') || str_starts_with($name, '~$') || in_array(Str::lower($name), ['thumbs.db', 'desktop.ini'], true);
    }

    private function when(int $timestamp): string
    {
        return Carbon::createFromTimestamp($timestamp)->timezone($this->timezone())->format('d/m/Y H:i');
    }

    private function timezone(): string
    {
        return (string) config('time-control.timezone', 'America/Mexico_City');
    }

    private function plural(int $count, string $one, string $many): string
    {
        return $count.' '.($count === 1 ? $one : $many);
    }
}
