<?php

namespace Tests\Feature;

use App\Livewire\Administracion\Permissions\CatalogManager as PermissionCatalogManager;
use App\Livewire\Administracion\Roles\GestionRoles;
use App\Models\AccessPermission;
use App\Models\PermissionGroup;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\TestCase;

/** Seguro: los cambios que tocan a varias personas se muestran y esperan un «Sí, aplicar» antes de guardarse. */
class ImpactConfirmationTest extends TestCase
{
    use RefreshDatabase;

    public function test_changing_the_accesses_of_a_role_with_people_asks_first(): void
    {
        $administrator = $this->administrator();
        $first = AccessPermission::create(['key' => 'impact.first', 'name' => 'Primero', 'module' => 'Pruebas']);
        $second = AccessPermission::create(['key' => 'impact.second', 'name' => 'Segundo', 'module' => 'Pruebas']);
        $role = Role::create(['role' => 'Becario', 'permission_profile' => Role::PROFILE_CUSTOM]);
        $role->accessPermissions()->sync([$first->id]);
        $this->person('becario-1@test.mx', $role);
        $this->person('becario-2@test.mx', $role);

        $component = Livewire::actingAs($administrator)
            ->test(GestionRoles::class, ['embedded' => true, 'initialTab' => 'editar', 'initialRoleId' => $role->id])
            ->set('permissionGroupId', null)
            ->set('permissionIds', [$second->id])
            ->call('saveEditedRole')
            ->assertHasNoErrors()
            ->assertSet('impactPrompt.title', 'Este cambio afecta a 2 personas')
            ->assertSet('impactPrompt.items', ['Se agrega: Pruebas · Segundo', 'Se quita: Pruebas · Primero'])
            ->assertSeeHtml('role="alertdialog"');

        // Nada cambia mientras no se confirme.
        $this->assertDatabaseMissing('role_access_permission', ['role_id' => $role->id, 'access_permission_id' => $second->id]);

        $component->call('cancelImpact')->assertSet('impactPrompt', null)->assertDontSeeHtml('role="alertdialog"');
        $this->assertDatabaseHas('role_access_permission', ['role_id' => $role->id, 'access_permission_id' => $first->id]);

        $component
            ->call('saveEditedRole')
            ->call('confirmImpact')
            ->assertHasNoErrors()
            ->assertSet('impactPrompt', null)
            ->assertDispatched('notify', message: 'Rol y accesos actualizados.', type: 'success');

        $this->assertDatabaseHas('role_access_permission', ['role_id' => $role->id, 'access_permission_id' => $second->id]);
        $this->assertDatabaseMissing('role_access_permission', ['role_id' => $role->id, 'access_permission_id' => $first->id]);
    }

    public function test_saving_a_role_without_access_changes_does_not_ask(): void
    {
        $administrator = $this->administrator();
        $first = AccessPermission::create(['key' => 'impact.same', 'name' => 'Igual', 'module' => 'Pruebas']);
        $role = Role::create(['role' => 'Sin cambios', 'permission_profile' => Role::PROFILE_CUSTOM]);
        $role->accessPermissions()->sync([$first->id]);
        $this->person('igual@test.mx', $role);

        Livewire::actingAs($administrator)
            ->test(GestionRoles::class, ['embedded' => true, 'initialTab' => 'editar', 'initialRoleId' => $role->id])
            ->set('permissionGroupId', null)
            ->set('permissionIds', [$first->id])
            ->set('editingRoleDescription', 'Solo cambia la descripción')
            ->call('saveEditedRole')
            ->assertSet('impactPrompt', null)
            ->assertDispatched('notify', message: 'Rol y accesos actualizados.', type: 'success');
    }

    public function test_moving_people_to_another_role_asks_first(): void
    {
        $administrator = $this->administrator();
        $source = Role::create(['role' => 'Origen']);
        $destination = Role::create(['role' => 'Destino']);
        $person = $this->person('mover@test.mx', $source, 'Ana', 'Pérez');

        $component = Livewire::actingAs($administrator)
            ->test(GestionRoles::class, ['embedded' => true, 'initialTab' => 'editar', 'initialRoleId' => $source->id])
            ->set('selectedUserIds', [$person->id])
            ->set('destinationRoleId', $destination->id)
            ->call('moveSelectedUsers')
            ->assertSet('impactPrompt.title', 'Mover 1 persona a «Destino»')
            ->assertSet('impactPrompt.items', ['ANA PÉREZ']);

        $this->assertSame($source->id, (int) $person->fresh()->role_id);

        $component->call('confirmImpact')->assertDispatched('notify', message: 'Se movió 1 persona a «Destino».', type: 'success');
        $this->assertSame($destination->id, (int) $person->fresh()->role_id);
    }

    public function test_editing_a_shared_permission_group_asks_before_changing_its_roles(): void
    {
        $administrator = $this->administrator();
        $first = AccessPermission::create(['key' => 'group.first', 'name' => 'Clientes', 'module' => 'Pruebas']);
        $second = AccessPermission::create(['key' => 'group.second', 'name' => 'Reportes', 'module' => 'Pruebas']);
        $group = PermissionGroup::create(['name' => 'Equipo contable']);
        $group->permissions()->sync([$first->id]);
        foreach (['Contador', 'Auxiliar'] as $index => $name) {
            $role = Role::create(['role' => $name, 'permission_group_id' => $group->id, 'permission_profile' => Role::PROFILE_CUSTOM]);
            $role->accessPermissions()->sync([$first->id]);
            $this->person("grupo-{$index}@test.mx", $role);
        }

        $component = Livewire::actingAs($administrator)
            ->test(PermissionCatalogManager::class)
            ->call('openFromDirectory', 'editar', $group->id)
            ->set('permissionIds', [$first->id, $second->id])
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('impactPrompt.title', 'Este cambio afecta a 2 personas')
            ->assertSet('impactPrompt.items', ['Se agrega: Pruebas · Reportes']);

        $this->assertDatabaseMissing('permission_group_access_permission', ['permission_group_id' => $group->id, 'access_permission_id' => $second->id]);

        $component->call('confirmImpact')->assertHasNoErrors()->assertSet('impactPrompt', null);
        $this->assertDatabaseHas('permission_group_access_permission', ['permission_group_id' => $group->id, 'access_permission_id' => $second->id]);
        $this->assertSame(2, \DB::table('role_access_permission')->where('access_permission_id', $second->id)->count());
    }

    public function test_the_confirmation_cannot_be_skipped_from_the_browser(): void
    {
        $administrator = $this->administrator();
        $role = Role::create(['role' => 'Protegido']);

        $this->expectException(\Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException::class);

        Livewire::actingAs($administrator)
            ->test(GestionRoles::class, ['embedded' => true, 'initialTab' => 'editar', 'initialRoleId' => $role->id])
            ->set('impactConfirmed', true);
    }

    private function person(string $email, Role $role, string $name = 'Persona', string $lastName = 'Prueba'): User
    {
        return User::create([
            'name' => $name,
            'last_name' => $lastName,
            'email' => $email,
            'password' => Hash::make('secret-password'),
            'role_id' => $role->id,
        ]);
    }

    private function administrator(): User
    {
        $role = Role::create(['role' => 'Administrador', 'permission_profile' => Role::PROFILE_ADMINISTRATOR]);

        return User::create([
            'name' => 'Administrador',
            'email' => 'impact-admin@test.mx',
            'password' => Hash::make('secret-password'),
            'role_id' => $role->id,
        ]);
    }
}
