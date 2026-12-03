<?php

namespace Tests\Feature;

use App\Livewire\Administracion\PanelAdministracion;
use App\Models\Role;
use App\Models\User;
use App\Models\UserHierarchyRelation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class AdminUserFullEditTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        $role = Role::firstOrCreate(['role' => 'Administrador'], ['description' => 'Administrador', 'permission_profile' => Role::PROFILE_ADMINISTRATOR]);

        return User::factory()->create(['role_id' => $role->id]);
    }

    private function registered(): User
    {
        $this->post('/register', ['name' => 'nuevo', 'last_name' => 'ingreso prueba', 'email' => 'nuevo@datamid.test', 'password' => 'abc', 'terms' => 'on'])->assertSessionHasNoErrors();
        auth()->logout();

        return User::where('email', 'nuevo@datamid.test')->firstOrFail();
    }

    public function test_a_person_who_registers_can_enter_and_open_the_profile(): void
    {
        $user = $this->registered();

        $this->assertSame('NUEVO', $user->name);
        $this->assertSame('ingreso prueba', mb_strtolower($user->last_name));
        $this->get('/register')->assertSee('name="last_name"', false);
        $this->assertSame('Becario', $user->role->role);
        $this->assertTrue(Hash::check('abc', $user->password));
        $this->actingAs($user)->get('/dashboard')->assertOk();
        $this->actingAs($user)->get('/user/profile')->assertOk();
    }

    public function test_the_administrator_can_edit_everything_of_a_newly_registered_person(): void
    {
        Storage::fake('public');
        $admin = $this->admin();
        $user = $this->registered();

        Livewire::actingAs($admin)->test(PanelAdministracion::class)
            ->call('openUserManagement', 'editar', $user->id)
            ->assertSee('Perfil público')
            ->set('userForm.last_name', 'Pérez López')
            ->set('userForm.email', 'otro@datamid.test')
            ->set('userForm.birth_date', '1999-05-04')
            ->set('userForm.profile_description', 'Apoya en contabilidad.')
            ->set('userForm.instagram_url', 'https://instagram.com/nuevo')
            ->set('userForm.facebook_url', 'https://facebook.com/nuevo')
            ->set('userForm.password', 'nueva')
            ->set('userForm.password_confirmation', 'nueva')
            ->set('userPhoto', UploadedFile::fake()->image('foto.jpg', 200, 200))
            ->set('userCover', UploadedFile::fake()->image('portada.png', 600, 200))
            ->call('saveSelectedUser')
            ->assertHasNoErrors()
            ->assertDispatched('notify', message: 'Usuario actualizado.', type: 'success');

        $user->refresh();
        $this->assertSame('PÉREZ LÓPEZ', mb_strtoupper($user->last_name));
        $this->assertSame('otro@datamid.test', $user->email);
        $this->assertSame('Apoya en contabilidad.', $user->profile_description);
        $this->assertSame('https://instagram.com/nuevo', $user->instagram_url);
        $this->assertSame(1999, (int) $user->birth_year);
        $this->assertTrue(Hash::check('nueva', $user->password));
        Storage::disk('public')->assertExists([$user->profile_photo_path, $user->profile_cover_path]);

        // Vaciar y quitar también debe guardarse.
        Livewire::actingAs($admin)->test(PanelAdministracion::class)
            ->call('openUserManagement', 'editar', $user->id)
            ->set('userForm.birth_date', null)
            ->set('userForm.profile_description', '')
            ->set('userForm.instagram_url', '')
            ->set('removeUserPhoto', true)
            ->set('removeUserCover', true)
            ->call('saveSelectedUser')
            ->assertHasNoErrors();

        $user->refresh();
        $this->assertNull($user->birth_date);
        $this->assertNull($user->birth_year);
        $this->assertNull($user->profile_description);
        $this->assertNull($user->instagram_url);
        $this->assertNull($user->profile_photo_path);
        $this->assertNull($user->profile_cover_path);
        $this->assertTrue(Hash::check('nueva', $user->password));
    }

    public function test_a_wrong_link_is_reported_and_nothing_is_saved(): void
    {
        $admin = $this->admin();
        $user = $this->registered();

        Livewire::actingAs($admin)->test(PanelAdministracion::class)
            ->call('openUserManagement', 'editar', $user->id)
            ->set('userForm.instagram_url', 'mi usuario')
            ->call('saveSelectedUser')
            ->assertHasErrors('userForm.instagram_url')
            ->assertDispatched('notify', type: 'error');

        $this->assertNull($user->fresh()->instagram_url);
    }

    public function test_editing_a_person_keeps_their_place_in_the_team(): void
    {
        $admin = $this->admin();
        $user = $this->registered();
        $boss = $this->admin();
        $teammate = User::factory()->create(['role_id' => $user->role_id]);
        $mine = UserHierarchyRelation::create(['subordinate_id' => $user->id, 'superior_id' => $boss->id, 'position' => 0]);
        UserHierarchyRelation::create(['subordinate_id' => $teammate->id, 'superior_id' => $boss->id, 'position' => 1]);

        Livewire::actingAs($admin)->test(PanelAdministracion::class)
            ->call('openUserManagement', 'editar', $user->id)
            ->set('userForm.last_name', 'Pérez')
            ->call('saveSelectedUser')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('user_hierarchy_relations', ['id' => $mine->id, 'position' => 0]);
        $this->assertDatabaseCount('user_hierarchy_relations', 2);

        Livewire::actingAs($admin)->test(PanelAdministracion::class)
            ->call('openUserManagement', 'editar', $user->id)
            ->set('userForm.superior_ids', [])
            ->call('saveSelectedUser')
            ->assertHasNoErrors();

        $this->assertDatabaseMissing('user_hierarchy_relations', ['id' => $mine->id]);
        $this->assertDatabaseCount('user_hierarchy_relations', 1);
    }
}
