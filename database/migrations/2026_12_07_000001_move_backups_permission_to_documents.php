<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** «Gestión de Respaldos» ahora está en Documentos: sus accesos se agrupan igual que en el menú. */
    public function up(): void
    {
        DB::table('access_permissions')->where('key', 'backups.manage')->update(['module' => 'Documentos']);
    }

    public function down(): void
    {
        DB::table('access_permissions')->where('key', 'backups.manage')->update(['module' => 'Monitoreo']);
    }
};
