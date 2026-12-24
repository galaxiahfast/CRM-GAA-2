<?php

namespace App\Services\Backups;

use FilesystemIterator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use RuntimeException;
use SplFileInfo;
use Throwable;

/**
 * Catálogo de solo lectura de los respaldos de SUA (config/sua-backups.php). Cada subcarpeta de la raíz es un equipo (con el
 * nombre de la persona) y cada archivo dentro de ella, en cualquier subcarpeta, es un respaldo. La fecha del respaldo sale
 * de su nombre o del de su carpeta («21-12-2026», «2026-12-21», «20261221»…) y, si no la trae, de su fecha de modificación.
 * Nunca escribe en la carpeta: solo la recorre y entrega archivos para descargar (el renombrado con folio y el historial
 * los hace SuaBackupMonitor). Los archivos sueltos en la raíz, fuera de cualquier usuario, se listan aparte en «loose».
 */
class SuaBackupCatalog
{
    private ?string $root = null;

    public function forRoot(?string $root): self
    {
        $clone = clone $this;
        $clone->root = $root;

        return $clone;
    }

    public function root(): string
    {
        return rtrim((string) ($this->root ?? config('sua-backups.root', '\\\\Win-8i52fe1nc9l\\SUA')), '\\/');
    }

    /**
     * @return array{connected: bool, root: string, scanned_at: string, machines: list<array>}
     */
    public function catalog(bool $fresh = false): array
    {
        $key = $this->cacheKey();
        if ($fresh) {
            Cache::forget($key);
        }

        return Cache::remember($key, max(0, (int) config('sua-backups.cache_seconds', 120)), fn (): array => $this->scan());
    }

    /** Olvida la última lectura (después de renombrar, la página debe ver los nombres nuevos). */
    public function forget(): void
    {
        Cache::forget($this->cacheKey());
    }

    /** Las fechas de los respaldos van en la hora de México (la del CRM), no en UTC */
    private function timezone(): string
    {
        return (string) config('time-control.timezone', config('app.timezone'));
    }

    private function cacheKey(): string
    {
        // (v2: con áreas; así no se usa una lectura guardada antes de que existieran)
        return 'sua-backups:catalog:v3:'.hash('sha256', $this->normalize($this->root()));
    }

    /** Nombre con el que se descarga: el renombrado «2026-12-22_F00015_RESPSUA.TBK» vuelve a «RESPSUA.TBK», como lo espera SUA para restaurar. */
    public function downloadName(string $fileName): string
    {
        return preg_match('/^\d{4}-\d{2}-\d{2}_F\d{3,}_(.+)$/i', $fileName, $match) ? $match[1] : $fileName;
    }

    /** Folio de un nombre renombrado por el CRM («…_F00015_…» → 15), o null. */
    public function folioFrom(string $fileName): ?int
    {
        return preg_match('/(?:^|_)F(\d{3,})_/i', $fileName, $match) ? (int) $match[1] : null;
    }

    /** Empresa de la subcarpeta: la primera carpeta que no es un mes o un año («ALUNA/11.-NOVIEMBRE» → «ALUNA»). */
    public function companyFrom(string $folder): ?string
    {
        foreach (array_filter(explode('/', $folder), fn (string $part): bool => trim($part) !== '') as $part) {
            if (! $this->isPeriod($part)) {
                return trim($part);
            }
        }

        return null;
    }

    private function isPeriod(string $part): bool
    {
        $text = Str::lower(Str::ascii(trim($part)));
        $months = 'enero|febrero|marzo|abril|mayo|junio|julio|agosto|septiembre|setiembre|octubre|noviembre|diciembre';

        return preg_match('/^\d{1,2}\s*[.\-_ )]*\s*('.$months.')?$/', $text) === 1
            || preg_match('/^(\d{1,2}\s*[.\-_ )]*\s*)?('.$months.')(\s*[-_ ]?\s*\d{2,4})?$/', $text) === 1
            || preg_match('/^(20\d{2})$/', $text) === 1
            || $this->dateFrom($text) !== null;
    }

    /** Ruta real del archivo de un token de descarga, o RuntimeException si no existe o queda fuera de la raíz. */
    public function resolveDownload(string $token): string
    {
        if ($token === '' || preg_match('/^[A-Za-z0-9_-]+$/', $token) !== 1) {
            throw new RuntimeException('El enlace de descarga no es válido.');
        }
        $relative = base64_decode(strtr($token, '-_', '+/').str_repeat('=', (4 - strlen($token) % 4) % 4), true);
        if (! is_string($relative) || $relative === '' || str_contains($relative, "\0")) {
            throw new RuntimeException('El enlace de descarga no es válido.');
        }

        $base = realpath($this->root());
        $candidate = realpath($this->root().DIRECTORY_SEPARATOR.str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $relative));
        if ($base === false || $candidate === false || ! is_file($candidate)) {
            throw new RuntimeException('El respaldo ya no está disponible.');
        }
        // Solo archivos dentro de la raíz: en la carpeta de un equipo o sueltos en ella (nunca fuera, ni los ocultos de la raíz)
        $prefix = $this->normalize($base).'/';
        $path = $this->normalize($candidate);
        $inside = substr($path, strlen($prefix));
        if (! str_starts_with($path, $prefix) || (! str_contains($inside, '/') && $this->hidden(basename($candidate)))) {
            throw new RuntimeException('La ruta solicitada no está permitida.');
        }

        return $candidate;
    }

    public function token(string $relativePath): string
    {
        return rtrim(strtr(base64_encode($relativePath), '+/', '-_'), '=');
    }

    /** Áreas configuradas: carpeta en mayúsculas => nombre que se muestra («NOMINAS» => «Nóminas») */
    public function areas(): array
    {
        return collect((array) config('sua-backups.areas', []))
            ->mapWithKeys(fn ($label, $folder): array => [Str::upper((string) $folder) => (string) $label])->all();
    }

    /** Nombre del área si la carpeta de la raíz es una («nominas» => «Nóminas»); si no, null */
    public function areaOf(string $folder): ?string
    {
        return $this->areas()[Str::upper($folder)] ?? null;
    }

    /**
     * De quién es una ruta: la carpeta de la persona, con su área si la tiene («NOMINAS/AXEL…/ALUNA/RESPSUA.TBK» →
     * «NOMINAS/AXEL…»; «AXEL…/RESPSUA.TBK» → «AXEL…»). El área sola y lo suelto en la raíz o en un área no son de nadie: «».
     */
    public function machineOf(string $relative, bool $isDir): string
    {
        $parts = array_values(array_filter(explode('/', str_replace('\\', '/', $relative)), fn (string $part): bool => $part !== ''));
        if ($parts === []) {
            return '';
        }
        if ($this->areaOf($parts[0]) !== null) {
            // Dentro del área: la persona es la segunda carpeta (un archivo suelto en el área no es de nadie)
            return count($parts) >= 3 || (count($parts) === 2 && $isDir) ? $parts[0].'/'.$parts[1] : '';
        }

        return count($parts) >= 2 || $isDir ? $parts[0] : '';
    }

    /** Nombre de la persona de una ruta de dueño («NOMINAS/AXEL…» → «AXEL…») */
    public function personOf(string $machine): string
    {
        return $machine === '' ? '' : basename(str_replace('\\', '/', $machine));
    }

    private function scan(): array
    {
        $root = $this->root();
        $result = ['connected' => false, 'root' => $root, 'scanned_at' => now()->toIso8601String(), 'machines' => [], 'loose' => [], 'areas' => []];
        if (! is_dir($root) || ! is_readable($root)) {
            return $result;
        }
        $result['connected'] = true;

        try {
            $folders = new FilesystemIterator($root, FilesystemIterator::SKIP_DOTS);
        } catch (Throwable) {
            $result['connected'] = false;

            return $result;
        }

        foreach ($folders as $folder) {
            /** @var SplFileInfo $folder */
            if ($this->hidden($folder->getFilename())) {
                continue;
            }
            // Un respaldo suelto en la raíz no es de nadie: va en su propia tabla (se puede descargar o mandar a la papelera)
            if ($folder->isFile()) {
                $result['loose'][] = $this->loose($folder, '');

                continue;
            }
            if (! $folder->isDir()) {
                continue;
            }
            $area = $this->areaOf($folder->getFilename());
            if ($area === null) {
                $result['machines'][] = $this->machine($folder, null, null);

                continue;
            }
            // Un área (NOMINAS, CONTABILIDAD, AUDITORIA): cada carpeta de adentro es una persona; un archivo suelto en el área va
            // con los sueltos. El área se anota aunque todavía no tenga a nadie, para poder elegirla en el filtro
            $result['areas'][] = $area;
            foreach ($this->entries($folder->getPathname()) ?? [] as $entry) {
                if ($this->hidden($entry->getFilename())) {
                    continue;
                }
                if ($entry->isFile()) {
                    $result['loose'][] = $this->loose($entry, $folder->getFilename());
                } elseif ($entry->isDir()) {
                    $result['machines'][] = $this->machine($entry, $folder->getFilename(), $area);
                }
            }
        }
        usort($result['machines'], fn (array $a, array $b): int => strnatcasecmp($a['name'], $b['name']) ?: strnatcasecmp((string) $a['area'], (string) $b['area']));

        return $result;
    }

    /** Archivo suelto en la raíz ($folder «») o en un área ($folder «NOMINAS») */
    private function loose(SplFileInfo $file, string $folder): array
    {
        $relative = ($folder !== '' ? $folder.'/' : '').$file->getFilename();

        return ['name' => $file->getFilename(), 'folder' => $folder, 'token' => $this->token($relative),
            'bytes' => (int) $file->getSize(), 'folio' => $this->folioFrom($file->getFilename()),
            'modified_at' => Carbon::createFromTimestamp($file->getMTime())->timezone($this->timezone())->format('Y-m-d H:i')];
    }

    /** Una persona: su carpeta en la raíz ($areaFolder null) o dentro de un área */
    private function machine(SplFileInfo $folder, ?string $areaFolder, ?string $area): array
    {
        $name = $folder->getFilename();
        // La ruta de la persona dentro de la carpeta compartida («NOMINAS/AXEL…» o, sin área, «AXEL…»)
        $owner = $areaFolder !== null ? $areaFolder.'/'.$name : $name;
        $backups = [];
        $denied = [];
        $truncated = false;
        $maxFiles = max(1, (int) config('sua-backups.max_files', 2000));
        $maxDepth = max(0, (int) config('sua-backups.max_depth', 4));

        // Recorre la carpeta del equipo y anota cada carpeta que no se pudo abrir (sin permiso o desconectada)
        $walk = function (string $path, int $depth) use (&$walk, &$backups, &$denied, &$truncated, $maxFiles, $maxDepth, $owner): void {
            $entries = $this->entries($path);
            if ($entries === null) {
                $denied[] = $this->relative($path);

                return;
            }
            foreach ($entries as $entry) {
                if ($truncated || $this->hidden($entry->getFilename())) {
                    continue;
                }
                if ($entry->isDir()) {
                    if ($depth < $maxDepth) {
                        $walk($entry->getPathname(), $depth + 1);
                    }
                } elseif ($entry->isFile()) {
                    if (count($backups) >= $maxFiles) {
                        $truncated = true;

                        continue;
                    }
                    $backups[] = $this->backup($entry, $owner);
                }
            }
        };
        $walk($folder->getPathname(), 0);

        // Del más reciente al más antiguo
        usort($backups, fn (array $a, array $b): int => [$b['date'], $b['modified_at']] <=> [$a['date'], $a['modified_at']]);
        $last = $backups[0] ?? null;
        // Se respalda una vez al mes: está al día si su último respaldo es de este mes o del anterior (el de este mes
        // puede hacerse hasta el último día). Atrasado cuando pasó un mes completo sin respaldo.
        $months = max(1, (int) config('sua-backups.stale_months', 1));
        $today = Carbon::parse(now($this->timezone())->toDateString());
        $stale = $last !== null && Carbon::parse($last['date'])->startOfMonth()->lt($today->copy()->startOfMonth()->subMonthsNoOverflow($months));
        $age = $last ? (int) Carbon::parse($last['date'])->startOfDay()->diffInDays($today, false) : null;
        $rootDenied = in_array($this->relative($folder->getPathname()), $denied, true);

        return [
            'key' => $this->token($owner),
            'name' => $name,
            // Área (Nóminas, Contabilidad) y la ruta de su carpeta dentro de la compartida (lo que se anota en el historial)
            'area' => $area,
            'owner' => $owner,
            // Ruta completa de la carpeta del usuario, para encontrarla en el servidor
            'path' => $this->root().DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $owner),
            // full: se leyó todo · partial: alguna subcarpeta no se pudo abrir · none: la carpeta del equipo no se pudo abrir
            'access' => $rootDenied ? 'none' : ($denied === [] ? 'full' : 'partial'),
            'denied' => $denied,
            'readable' => ! $rootDenied,
            'truncated' => $truncated,
            'count' => count($backups),
            'bytes' => array_sum(array_column($backups, 'bytes')),
            'last_date' => $last['date'] ?? null,
            'last_modified_at' => $last['modified_at'] ?? null,
            'last_name' => $last['name'] ?? null,
            'last_bytes' => $last['bytes'] ?? 0,
            'age_days' => $age,
            // ok: respaldo de este mes o del anterior · stale: pasó un mes completo sin respaldo · empty: sin respaldos
            'status' => $last === null ? 'empty' : ($stale ? 'stale' : 'ok'),
            'backups' => $backups,
        ];
    }

    private function backup(SplFileInfo $file, string $machine): array
    {
        $relative = $this->relative($file->getPathname());
        $inside = Str::after(str_replace('\\', '/', $relative), $machine.'/');
        $folder = str_contains($inside, '/') ? Str::beforeLast($inside, '/') : '';
        $modified = Carbon::createFromTimestamp($file->getMTime())->timezone($this->timezone());
        // La fecha del nombre del archivo manda; si no trae, la de su carpeta; si tampoco, la de modificación
        $date = $this->dateFrom($file->getFilename()) ?? ($folder !== '' ? $this->dateFrom($folder) : null);

        return [
            'name' => $file->getFilename(),
            'folder' => $folder,
            'company' => $folder !== '' ? $this->companyFrom($folder) : null,
            'folio' => $this->folioFrom($file->getFilename()),
            'extension' => Str::lower($file->getExtension()),
            'bytes' => (int) $file->getSize(),
            'date' => $date ?? $modified->toDateString(),
            'date_source' => $date ? 'name' : 'modified',
            'modified_at' => $modified->format('Y-m-d H:i'),
            'token' => $this->token($relative),
        ];
    }

    /** Fecha AAAA-MM-DD escrita en un nombre: 2026-12-21, 21-12-2026, 21.12.2026, 21_12_26, 20261221 o 21122026. */
    public function dateFrom(string $text): ?string
    {
        $patterns = [
            '/(?<!\d)(?<y>20\d{2})[-_. ](?<m>\d{1,2})[-_. ](?<d>\d{1,2})(?!\d)/',
            '/(?<!\d)(?<d>\d{1,2})[-_. ](?<m>\d{1,2})[-_. ](?<y>20\d{2}|\d{2})(?!\d)/',
            '/(?<!\d)(?<y>20\d{2})(?<m>\d{2})(?<d>\d{2})(?!\d)/',
            '/(?<!\d)(?<d>\d{2})(?<m>\d{2})(?<y>20\d{2})(?!\d)/',
        ];
        foreach ($patterns as $pattern) {
            if (preg_match_all($pattern, $text, $matches, PREG_SET_ORDER) < 1) {
                continue;
            }
            foreach (array_reverse($matches) as $match) {
                $year = (int) $match['y'];
                $year = $year < 100 ? 2000 + $year : $year;
                if (checkdate((int) $match['m'], (int) $match['d'], $year)) {
                    return sprintf('%04d-%02d-%02d', $year, (int) $match['m'], (int) $match['d']);
                }
            }
        }

        return null;
    }

    /**
     * Contenido de una carpeta, o null si no se pudo abrir (sin permiso, ruta de red caída…).
     *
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

    /** Ruta relativa a la raíz (con «/» y conservando mayúsculas: el nombre del equipo se muestra tal cual). */
    private function relative(string $path): string
    {
        $root = rtrim(str_replace('\\', '/', $this->root()), '/');

        return ltrim(substr(str_replace('\\', '/', $path), strlen($root)), '/');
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
}
