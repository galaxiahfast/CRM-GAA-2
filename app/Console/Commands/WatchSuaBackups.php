<?php

namespace App\Console\Commands;

use App\Services\Backups\SuaBackupMonitor;
use Illuminate\Console\Command;

class WatchSuaBackups extends Command
{
    protected $signature = 'sua-backups:watch
        {--dry-run : Solo muestra lo que haría: no renombra nada ni guarda el historial}';

    protected $description = 'Anota en el historial los cambios de la carpeta de SUA y renombra cada RESPSUA.TBK con su fecha y folio (nunca borra archivos).';

    public function handle(SuaBackupMonitor $monitor): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $result = $monitor->run($dryRun);

        if ($result['locked']) {
            $this->warn('Ya hay otra revisión en curso.');

            return self::SUCCESS;
        }
        if ($dryRun) {
            $this->comment('Prueba: no se renombró nada ni se guardó el historial.');
        }
        if (! $result['connected']) {
            $this->error('No se pudo leer la carpeta de SUA.');

            return self::FAILURE;
        }

        $this->info($result['entries'].' archivos y carpetas revisados.');
        if ($result['renamed'] !== []) {
            $this->table(['Folio', 'Antes', 'Ahora'], array_map(fn (array $row): array => [$row['folio'], $row['from'], $row['to']], $result['renamed']));
        }
        if ($result['events'] !== []) {
            $this->table(['Historial', 'Ruta', 'Detalle'], array_map(fn (array $row): array => [$row['label'], $row['path'] ?? '', $row['message'] ?? ''], $result['events']));
        } else {
            $this->line('Sin cambios.');
        }

        return self::SUCCESS;
    }
}
