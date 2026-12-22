<?php

namespace App\Services\Backups;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Throwable;

/**
 * Memorias USB conectadas al equipo donde corre el CRM: preparación de la copia de los respaldos de SUA a una USB.
 * Solo detecta las unidades y su espacio; todavía no copia nada. Toma las unidades extraíbles y los discos conectados
 * por USB (también los discos externos, que Windows reporta como fijos), nunca la unidad del sistema.
 */
class SuaUsbDrives
{
    /**
     * @return list<array{root: string, label: string, total: int, free: int}>
     */
    public function detect(bool $fresh = false): array
    {
        if (! config('sua-backups.usb.enabled', true) || PHP_OS_FAMILY !== 'Windows' || ! function_exists('shell_exec')) {
            return [];
        }
        if ($fresh) {
            Cache::forget('sua-backups:usb-drives');
        }

        return Cache::remember('sua-backups:usb-drives', 10, fn (): array => $this->parse($this->query()));
    }

    /** Lee las unidades con PowerShell; devuelve el JSON tal cual. */
    protected function query(): string
    {
        $script = <<<'POWERSHELL'
[Console]::OutputEncoding = [System.Text.Encoding]::UTF8
$usb = @{}
try { Get-Partition -ErrorAction Stop | Where-Object { $_.DriveLetter } | ForEach-Object { $disk = Get-Disk -Number $_.DiskNumber -ErrorAction SilentlyContinue; if ($disk -and [string]$disk.BusType -eq 'USB') { $usb[[string]$_.DriveLetter] = $true } } } catch { }
@([System.IO.DriveInfo]::GetDrives() | Where-Object { $_.IsReady -and ($_.DriveType.ToString() -eq 'Removable' -or $usb.ContainsKey($_.Name.Substring(0, 1))) } | ForEach-Object { [pscustomobject]@{ root = $_.Name; label = $_.VolumeLabel; total = $_.TotalSize; free = $_.AvailableFreeSpace } }) | ConvertTo-Json -Compress
POWERSHELL;

        try {
            $encoded = base64_encode(mb_convert_encoding($script, 'UTF-16LE', 'UTF-8'));

            return trim((string) @shell_exec('powershell.exe -NoProfile -NonInteractive -EncodedCommand '.$encoded.' 2>NUL'));
        } catch (Throwable) {
            return '';
        }
    }

    /** @return list<array{root: string, label: string, total: int, free: int}> */
    public function parse(string $json): array
    {
        $decoded = json_decode($json, true);
        if (! is_array($decoded)) {
            return [];
        }
        if (isset($decoded['root'])) {
            $decoded = [$decoded];
        }
        $systemDrive = Str::upper(rtrim((string) (getenv('SystemDrive') ?: 'C:'), '\\/'));

        return collect($decoded)
            ->filter(fn ($drive): bool => is_array($drive) && preg_match('/^[A-Za-z]:[\\\\\/]?$/', (string) ($drive['root'] ?? '')) === 1)
            ->filter(fn (array $drive): bool => Str::upper(substr((string) $drive['root'], 0, 2)) !== $systemDrive)
            ->map(fn (array $drive): array => [
                'root' => Str::upper(substr((string) $drive['root'], 0, 2)).'\\',
                'label' => trim((string) ($drive['label'] ?? '')),
                'total' => max(0, (int) ($drive['total'] ?? 0)),
                'free' => max(0, (int) ($drive['free'] ?? 0)),
            ])
            ->sortBy('root')
            ->values()
            ->all();
    }
}
