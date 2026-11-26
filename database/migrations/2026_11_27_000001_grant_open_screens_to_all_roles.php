<?php

use App\Services\Authorization\AccessPermissionCatalog;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Las pantallas que antes estaban abiertas para cualquier usuario (Panel General, conciliaciones, confirmaciones,
     * soporte, Manager Control personal) se le dan por defecto a TODOS los roles y paquetes que ya existen. Los apartados
     * adicionales (respaldos, documentos, Manager Control del equipo) siguen siendo solo del paquete Administrador y se
     * pueden dar a cualquier persona desde su ficha en «Accesos».
     */
    public function up(): void
    {
        AccessPermissionCatalog::sync();
        AccessPermissionCatalog::grantOpenPermissions();
    }

    public function down(): void
    {
        // Los accesos concedidos no se quitan al revertir.
    }
};
