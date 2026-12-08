<?php

namespace Tests\Feature;

use App\Livewire\Administracion\Roles\Form as RoleForm;
use App\Livewire\Administracion\Roles\GestionRoles;
use App\Models\AccessPermission;
use App\Models\PermissionGroup;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\TestCase;

/** Accesos del rol en árbol: se marcan apartados sueltos sin pasar por «Permisos», y el grupo queda como punto de partida. */
class RoleAccessTreeTest extends TestCase
{
    use RefreshDatabase;

    public function test_role_can_keep_its_own_permissions_without_changing_the_shared_group(): void
    {
        $administrator = $this->administrator();
        $first = AccessPermission::create(['key' => 'tree.first', 'name' => 'Primero', 'module' => 'Pruebas']);
        $second = AccessPermission::create(['key' => 'tree.second', 'name' => 'Segundo', 'module' => 'Pruebas']);
        $group = PermissionGroup::create(['name' => 'Compartido', 'description' => 'Grupo de varios roles.']);
        $group->permissions()->sync([$first->id]);
        $role = Role::create(['role' => 'Rol árbol']);
        $role->update(['permission_group_id' => $group->id, 'permission_profile' => Role::PROFILE_CUSTOM]);
        $role->accessPermissions()->sync([$first->id]);

        Livewire::actingAs($administrator)
            ->test(GestionRoles::class, ['embedded' => true, 'initialTab' => 'editar', 'initialRoleId' => $role->id])
            ->assertSeeHtml('role-mod')
            ->set('permissionGroupId', null)
            ->set('permissionIds', [$first->id, $second->id])
            ->call('saveEditedRole')
            ->assertHasNoErrors()
            ->assertDispatched('notify');

        $this->assertDatabaseHas('roles', ['id' => $role->id, 'permission_group_id' => null, 'permission_profile' => Role::PROFILE_CUSTOM]);
        $this->assertDatabaseHas('role_access_permission', ['role_id' => $role->id, 'access_permission_id' => $second->id]);
        // El grupo compartido no cambia
        $this->assertSame([$first->id], $group->permissions()->pluck('access_permissions.id')->map(fn ($id) => (int) $id)->all());
    }

    public function test_role_without_group_needs_at_least_one_permission_and_says_so(): void
    {
        $administrator = $this->administrator();
        AccessPermission::create(['key' => 'tree.only', 'name' => 'Único', 'module' => 'Pruebas']);
        $role = Role::create(['role' => 'Rol vacío']);

        Livewire::actingAs($administrator)
            ->test(GestionRoles::class, ['embedded' => true, 'initialTab' => 'editar', 'initialRoleId' => $role->id])
            ->set('permissionGroupId', null)
            ->set('permissionIds', [])
            ->call('saveEditedRole')
            ->assertHasErrors(['permissionIds'])
            ->assertDispatched('notify', message: 'Marca al menos un apartado o elige un grupo de permisos.', type: 'error');
    }

    public function test_new_role_can_be_created_with_loose_permissions(): void
    {
        $administrator = $this->administrator();
        $permission = AccessPermission::create(['key' => 'tree.new', 'name' => 'Nuevo', 'module' => 'Pruebas']);

        Livewire::actingAs($administrator)
            ->test(RoleForm::class, ['embedded' => true])
            ->set('role', 'Rol suelto')
            ->set('permissionIds', [$permission->id])
            ->call('save')
            ->assertHasNoErrors()
            ->assertDispatched('notify', message: 'Rol agregado.', type: 'success');

        $role = Role::where('role', 'Rol suelto')->firstOrFail();
        $this->assertNull($role->permission_group_id);
        $this->assertDatabaseHas('role_access_permission', ['role_id' => $role->id, 'access_permission_id' => $permission->id]);
    }

    public function test_moving_people_without_choosing_anyone_is_reported(): void
    {
        $administrator = $this->administrator();
        $source = Role::create(['role' => 'Origen']);
        $destination = Role::create(['role' => 'Destino']);

        Livewire::actingAs($administrator)
            ->test(GestionRoles::class, ['embedded' => true, 'initialTab' => 'editar', 'initialRoleId' => $source->id])
            ->set('destinationRoleId', $destination->id)
            ->call('moveSelectedUsers')
            ->assertHasErrors(['selectedUserIds'])
            ->assertDispatched('notify', message: 'Elige al menos a una persona para moverla.', type: 'error');
    }

    private function administrator(): User
    {
        $role = Role::create(['role' => 'Administrador', 'permission_profile' => Role::PROFILE_ADMINISTRATOR]);

        return User::create([
            'name' => 'Administrador',
            'email' => 'tree-admin@test.mx',
            'password' => Hash::make('secret-password'),
            'role_id' => $role->id,
        ]);
    }
}
