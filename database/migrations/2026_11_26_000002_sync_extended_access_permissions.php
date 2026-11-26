<?php

use App\Services\Authorization\AccessPermissionCatalog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Crea los apartados nuevos con sus accesos por defecto. Lee config/access-permissions.php directamente, así que
        // funciona aunque el servidor tenga la configuración en caché de una versión anterior.
        AccessPermissionCatalog::sync();
    }

    public function down(): void
    {
        DB::table('access_permissions')
            ->whereIn('key', [
                'general.dashboard.view',
                'manager-control.own.view',
                'manager-control.team.view',
                'backups.manage',
                'information.bank-reconciliation.bancaria.view',
                'information.bank-reconciliation.ocr.view',
                'information.confirmations.view',
                'documents.delivery-notes.manage',
                'documents.support-reports.manage',
                'documents.backup-reports.manage',
                'support.questions.view',
                'support.chat.view',
            ])
            ->update(['is_active' => false, 'updated_at' => now()]);
    }
};
