<?php

namespace Tests\Feature;

use App\Models\AccessPermission;
use App\Models\PermissionGroup;
use App\Models\JobPosition;
use App\Models\PhysicalArea;
use App\Models\Role;
use App\Models\User;
use App\Models\UserHierarchyRelation;
use App\Models\UserOrganizationalProfile;
use App\Services\Administracion\OrganizationChartService;
use App\Services\Authorization\PermissionAccessService;
use Database\Seeders\AccessPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class RolePermissionLifecycleTest extends TestCase
{
    use RefreshDatabase;

    public function test_deleting_a_permission_revokes_visibility_and_direct_access_immediately(): void
    {
        $role = Role::create(['role' => 'Rol dinámico']);
        $user = $this->createUser($role, 'dynamic-access@test.mx');
        $permission = AccessPermission::create([
            'key' => 'reports.dynamic.view',
            'name' => 'Ver reporte dinámico',
            'module' => 'Reportes',
        ]);
        $role->accessPermissions()->attach($permission->id);

        Route::middleware(['web', 'auth', 'access.permission:reports.dynamic.view'])
            ->get('/_permission-access-probe', fn () => 'Acceso vigente');

        $access = app(PermissionAccessService::class);

        $this->assertTrue($access->allows($user, 'reports.dynamic.view'));

        $this->actingAs($user)
            ->get('/_permission-access-probe')
            ->assertOk()
            ->assertSee('Acceso vigente');

        $this->assertStringContainsString(
            'Módulo visible',
            Blade::render("@rolePermission('reports.dynamic.view') Módulo visible @endrolePermission")
        );

        $access->deletePermission($permission);

        $this->assertDatabaseMissing('access_permissions', ['id' => $permission->id]);
        $this->assertDatabaseMissing('role_access_permission', [
            'role_id' => $role->id,
            'access_permission_id' => $permission->id,
        ]);
        $this->assertFalse($access->allows($user, 'reports.dynamic.view'));
        $this->assertStringNotContainsString(
            'Módulo visible',
            Blade::render("@rolePermission('reports.dynamic.view') Módulo visible @endrolePermission")
        );

        $this->get('/_permission-access-probe')->assertForbidden();
    }

    public function test_deleting_a_permission_preserves_users_roles_profiles_and_hierarchy(): void
    {
        $superiorRole = Role::create(['role' => 'Superior']);
        $collaboratorRole = Role::create(['role' => 'Colaborador']);
        $superior = $this->createUser($superiorRole, 'superior@test.mx');
        $collaborator = $this->createUser($collaboratorRole, 'collaborator@test.mx');
        $position = JobPosition::create(['name' => 'Auxiliar de auditoría']);
        $area = PhysicalArea::create(['name' => 'Auditoría']);
        $profile = UserOrganizationalProfile::create([
            'user_id' => $collaborator->id,
            'job_position_id' => $position->id,
            'physical_area_id' => $area->id,
            'valid_from' => now()->toDateString(),
            'is_active' => true,
        ]);
        $relation = UserHierarchyRelation::create([
            'subordinate_id' => $collaborator->id,
            'superior_id' => $superior->id,
            'job_position_id' => $position->id,
            'physical_area_id' => $area->id,
        ]);
        $permission = AccessPermission::create([
            'key' => 'organization.sample.view',
            'name' => 'Consulta organizacional',
        ]);
        $collaboratorRole->accessPermissions()->attach($permission->id);

        $before = app(OrganizationChartService::class)->buildChartData();
        $this->assertNotContains($collaborator->id, array_column($before['unassigned'], 'id'));

        app(PermissionAccessService::class)->deletePermission($permission);

        $this->assertDatabaseHas('users', [
            'id' => $collaborator->id,
            'role_id' => $collaboratorRole->id,
        ]);
        $this->assertDatabaseHas('roles', ['id' => $collaboratorRole->id]);
        $this->assertDatabaseHas('user_organizational_profiles', [
            'id' => $profile->id,
            'user_id' => $collaborator->id,
            'is_active' => true,
        ]);
        $this->assertDatabaseHas('user_hierarchy_relations', [
            'id' => $relation->id,
            'subordinate_id' => $collaborator->id,
            'superior_id' => $superior->id,
        ]);

        $after = app(OrganizationChartService::class)->buildChartData();
        $this->assertNotContains($collaborator->id, array_column($after['unassigned'], 'id'));
    }

    public function test_syncing_role_permissions_changes_only_the_role_permission_pivot(): void
    {
        $role = Role::create(['role' => 'Rol sincronizable']);
        $user = $this->createUser($role, 'sync-permissions@test.mx');
        $firstPermission = AccessPermission::create([
            'key' => 'module.first.view',
            'name' => 'Primer módulo',
        ]);
        $secondPermission = AccessPermission::create([
            'key' => 'module.second.view',
            'name' => 'Segundo módulo',
        ]);
        $role->accessPermissions()->attach($firstPermission->id);

        $access = app(PermissionAccessService::class);
        $access->syncRolePermissions($role, [$secondPermission->id]);

        $this->assertFalse($access->allows($user, $firstPermission->key));
        $this->assertTrue($access->allows($user, $secondPermission->key));
        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'role_id' => $role->id,
        ]);
        $this->assertDatabaseHas('roles', ['id' => $role->id]);
        $this->assertDatabaseCount('role_access_permission', 1);
    }

    public function test_auxiliary_profile_inherits_operational_permissions_but_not_administration(): void
    {
        $role = Role::create([
            'role' => 'Auxiliar de auditoría',
            'permission_profile' => Role::PROFILE_AUXILIARY,
        ]);
        $user = $this->createUser($role, 'profile-auxiliary@test.mx');
        $access = app(PermissionAccessService::class);

        $this->assertTrue($access->allows($user, 'activities.manage'));
        $this->assertTrue($access->allows($user, 'time-control.clock.use'));
        $this->assertFalse($access->allows($user, 'administration.roles.manage'));
    }

    public function test_custom_profile_uses_only_selected_permissions(): void
    {
        $role = Role::create([
            'role' => 'Consulta clientes',
            'permission_profile' => Role::PROFILE_CUSTOM,
        ]);
        $user = $this->createUser($role, 'profile-custom@test.mx');
        $viewCustomers = AccessPermission::where('key', 'customers.view')->firstOrFail();

        app(PermissionAccessService::class)->syncRoleAccess(
            $role,
            Role::PROFILE_CUSTOM,
            [$viewCustomers->id]
        );

        $access = app(PermissionAccessService::class);
        $this->assertTrue($access->allows($user, 'customers.view'));
        $this->assertFalse($access->allows($user, 'customers.manage'));
    }

    public function test_catalog_sync_deactivates_removed_keys_without_deleting_history(): void
    {
        $role = Role::create(['role' => 'Histórico', 'permission_profile' => Role::PROFILE_CUSTOM]);
        $permission = AccessPermission::create([
            'key' => 'removed.from.code',
            'name' => 'Permiso retirado',
        ]);
        $role->accessPermissions()->attach($permission->id);

        $this->seed(AccessPermissionSeeder::class);

        $this->assertDatabaseHas('access_permissions', [
            'id' => $permission->id,
            'is_active' => false,
        ]);
        $this->assertDatabaseHas('role_access_permission', [
            'role_id' => $role->id,
            'access_permission_id' => $permission->id,
        ]);
    }

    public function test_role_inherits_current_permissions_from_its_assigned_group(): void
    {
        $viewCustomers = AccessPermission::where('key', 'customers.view')->firstOrFail();
        $manageCustomers = AccessPermission::where('key', 'customers.manage')->firstOrFail();
        $group = PermissionGroup::create(['name' => 'Atención a clientes']);
        $group->permissions()->sync([$viewCustomers->id]);
        $role = Role::create([
            'role' => 'Ejecutivo de cuenta',
            'permission_profile' => Role::PROFILE_CUSTOM,
            'permission_group_id' => $group->id,
        ]);
        $user = $this->createUser($role, 'permission-group@test.mx');

        $this->assertTrue(app(PermissionAccessService::class)->allows($user, 'customers.view'));
        $this->assertFalse(app(PermissionAccessService::class)->allows($user, 'customers.manage'));

        $group->permissions()->sync([$manageCustomers->id]);

        $this->assertFalse((new PermissionAccessService())->allows($user->fresh(), 'customers.view'));
        $this->assertTrue((new PermissionAccessService())->allows($user->fresh(), 'customers.manage'));
    }

    public function test_individual_overrides_take_precedence_over_the_role_package(): void
    {
        $role = Role::create(['role' => 'Auxiliar individual', 'permission_profile' => Role::PROFILE_AUXILIARY]);
        $user = $this->createUser($role, 'individual-access@test.mx');
        $clock = AccessPermission::where('key', 'time-control.clock.use')->firstOrFail();
        $roles = AccessPermission::where('key', 'administration.roles.manage')->firstOrFail();
        $access = app(PermissionAccessService::class);

        $this->assertTrue($access->allows($user, $clock->key));
        $this->assertFalse($access->allows($user, $roles->key));

        $access->syncUserOverrides($user, [$clock->id => false, $roles->id => true]);

        $this->assertFalse($access->allows($user, $clock->key));
        $this->assertTrue($access->allows($user, $roles->key));
    }

    public function test_removing_an_individual_override_restores_the_role_package(): void
    {
        $role = Role::create(['role' => 'Auxiliar restaurable', 'permission_profile' => Role::PROFILE_AUXILIARY]);
        $user = $this->createUser($role, 'restore-access@test.mx');
        $clock = AccessPermission::where('key', 'time-control.clock.use')->firstOrFail();
        $access = app(PermissionAccessService::class);

        $access->syncUserOverrides($user, [$clock->id => false]);
        $this->assertFalse($access->allows($user, $clock->key));

        $access->syncUserOverrides($user, []);
        $this->assertTrue($access->allows($user, $clock->key));
        $this->assertDatabaseMissing('user_access_permission_overrides', ['user_id' => $user->id]);
    }

    private function createUser(Role $role, string $email): User
    {
        return User::create([
            'name' => 'Usuario',
            'email' => $email,
            'password' => Hash::make('secret-password'),
            'role_id' => $role->id,
        ]);
    }
}
