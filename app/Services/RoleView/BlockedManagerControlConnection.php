<?php

namespace App\Services\RoleView;

use App\Services\ManagerControl\CatalogInsertConnection;
use App\Services\ManagerControl\WriteConnection;
use App\Services\ManagerControl\WriteDisabled;

/**
 * Mientras un administrador está en la vista de becario, ManagerControl (otro servidor, fuera de la base del CRM) no recibe
 * ninguna escritura: todo intento termina en el mismo aviso de solo lectura que ya muestran sus pantallas.
 */
class BlockedManagerControlConnection implements CatalogInsertConnection, WriteConnection
{
    public const MESSAGE = 'Estás en modo becario: no se escribe nada en ManagerControl. Vuelve a administrador para hacer cambios.';

    public function insert(string $sql, array $bindings = []): int
    {
        throw new WriteDisabled(self::MESSAGE);
    }

    public function update(string $sql, array $bindings): int
    {
        throw new WriteDisabled(self::MESSAGE);
    }

    public function diagnostics(): array
    {
        throw new WriteDisabled(self::MESSAGE);
    }

    public function assertReady(): void
    {
        throw new WriteDisabled(self::MESSAGE);
    }
}
