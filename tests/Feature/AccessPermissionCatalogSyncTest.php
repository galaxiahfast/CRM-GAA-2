<?php

namespace Tests\Feature;

use App\Models\AccessPermission;
use App\Models\Role;
use App\Models\User;
use App\Services\Authorization\AccessPermissionCatalog;
use App\Services\Authorization\PermissionAccessService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AccessPermissionCatalogSyncTest extends TestCase
{
    use RefreshDatabase;

    public function test_missing_catalog_permissions_are_created_with_the_defaults_the_roles_already_had(): void
    {
        $admin = Role::create(['role' => 'Administrador']);
        $becario = Role::create(['role' => 'Becario']);

        AccessPermission::query()->whereIn('key', ['general.dashboard.view', 'backups.manage'])->delete();
        AccessPermissionCatalog::forget();

        $created = AccessPermissionCatalog::sync();

        $this->assertSame(2, $created);
        $dashboard = AccessPermission::where('key', 'general.dashboard.view')->firstOrFail();
        $backups = AccessPermission::where('key', 'backups.manage')->firstOrFail();

        // Pantalla que antes estaba abierta para cualquiera: todos los roles la conservan (incluido Becario).
        $this->assertDatabaseHas('role_access_permission', ['role_id' => $admin->id, 'access_permission_id' => $dashboard->id]);
        $this->assertDatabaseHas('role_access_permission', ['role_id' => $becario->id, 'access_permission_id' => $dashboard->id]);
        // Apartado solo de administradores: el becario no lo recibe por defecto.
        $this->assertDatabaseHas('role_access_permission', ['role_id' => $admin->id, 'access_permission_id' => $backups->id]);
        $this->assertDatabaseMissing('role_access_permission', ['role_id' => $becario->id, 'access_permission_id' => $backups->id]);
    }

    public function test_an_existing_permission_is_never_granted_again_to_a_role_that_lost_it(): void
    {
        $becario = Role::create(['role' => 'Becario']);
        AccessPermission::query()->where('key', 'general.dashboard.view')->delete();
        AccessPermissionCatalog::sync();
        $dashboard = AccessPermission::where('key', 'general.dashboard.view')->firstOrFail();
        $this->assertDatabaseHas('role_access_permission', ['role_id' => $becario->id, 'access_permission_id' => $dashboard->id]);

        // Alguien se lo quita a propósito: una nueva sincronización no se lo devuelve.
        DB::table('role_access_permission')->where(['role_id' => $becario->id, 'access_permission_id' => $dashboard->id])->delete();
        AccessPermissionCatalog::sync();

        $this->assertDatabaseMissing('role_access_permission', ['role_id' => $becario->id, 'access_permission_id' => $dashboard->id]);
    }

    public function test_checking_access_creates_the_missing_permissions_without_running_migrations(): void
    {
        $becario = Role::create(['role' => 'Becario']);
        $user = User::create([
            'name' => 'Beca', 'last_name' => 'Rio', 'email' => 'becario-catalogo@test.mx',
            'password' => Hash::make('secret-password'), 'role_id' => $becario->id,
        ]);

        // Servidor actualizado sin migrar: el apartado nuevo todavía no existe en la base de datos.
        AccessPermission::query()->where('key', 'general.dashboard.view')->delete();
        AccessPermissionCatalog::forget();

        $this->assertTrue(app(PermissionAccessService::class)->allows($user, 'general.dashboard.view'));
        $this->assertDatabaseHas('access_permissions', ['key' => 'general.dashboard.view', 'is_active' => true]);
    }
}
