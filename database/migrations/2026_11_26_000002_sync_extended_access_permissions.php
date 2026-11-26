<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function (): void {
            foreach (config('access-permissions.catalog', []) as $definition) {
                DB::table('access_permissions')->updateOrInsert(
                    ['key' => $definition['key']],
                    Arr::only($definition, ['name', 'module', 'description', 'sort_order']) + [
                        'is_active' => true,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ],
                );

                $permissionId = DB::table('access_permissions')->where('key', $definition['key'])->value('id');
                $roleIds = DB::table('roles')->whereIn('role', $definition['roles'] ?? [])->pluck('id');

                foreach ($roleIds as $roleId) {
                    DB::table('role_access_permission')->insertOrIgnore([
                        'role_id' => $roleId,
                        'access_permission_id' => $permissionId,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }

                foreach ($definition['profiles'] ?? [] as $profile) {
                    $groupName = match ($profile) {
                        'administrator' => 'Administración completa',
                        'auxiliary' => 'Operación auxiliar',
                        default => null,
                    };
                    $groupId = $groupName
                        ? DB::table('permission_groups')->where('name', $groupName)->value('id')
                        : null;

                    if ($groupId) {
                        DB::table('permission_group_access_permission')->insertOrIgnore([
                            'permission_group_id' => $groupId,
                            'access_permission_id' => $permissionId,
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                    }
                }
            }
        });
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
