<?php

namespace Tests\Feature;

use App\Livewire\Administracion\PanelAdministracion;
use App\Livewire\TimeControl\Admin\AttendanceManagement;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\TestCase;

/** La ficha de usuario del organigrama se usa también en el reloj checador (modo «solo ficha»), sin copias. */
class FichaCompartidaRelojTest extends TestCase
{
    use RefreshDatabase;

    public function test_solo_ficha_no_dibuja_el_organigrama_y_abre_la_ficha_en_checador(): void
    {
        $role = Role::create(['role' => 'Administrador']);
        $admin = User::create(['name' => 'Admin', 'last_name' => 'Uno', 'email' => 'admin-ficha@test.mx', 'password' => Hash::make('x'), 'role_id' => $role->id]);
        $person = User::create(['name' => 'Ana', 'last_name' => 'Reloj', 'email' => 'ana-ficha@test.mx', 'password' => Hash::make('x'), 'role_id' => $role->id, 'employee_id' => 'EMP-7']);

        $component = Livewire::actingAs($admin)->test(PanelAdministracion::class, ['fichaOnly' => true])
            ->assertSet('fichaOnly', true)
            ->assertSet('orgChartLoaded', false)
            ->assertDontSeeHtml('id="organigrama-principal"')
            ->assertSeeHtml('data-org-ficha-host');

        $component->dispatch('open-user-ficha', userId: $person->id, section: 'clock')
            ->assertSet('selectedUserId', $person->id)
            ->assertSet('userFormSection', 'clock')
            ->assertSeeHtml('data-administration-modal="user-details"')
            ->assertSee('Configuración del checador')
            ->assertDontSeeHtml('id="organigrama-principal"');
    }

    public function test_el_reloj_checador_abre_la_ficha_del_organigrama_al_hacer_clic_en_la_persona(): void
    {
        $role = Role::create(['role' => 'Administrador']);
        $admin = User::create(['name' => 'Admin', 'last_name' => 'Dos', 'email' => 'admin-reloj@test.mx', 'password' => Hash::make('x'), 'role_id' => $role->id, 'employee_id' => 'EMP-1']);

        $this->actingAs($admin)->get('/time/admin/attendance')
            ->assertOk()
            ->assertSee("Livewire.dispatch('open-user-ficha', { userId: {$admin->id}, section: 'clock' })", false)
            ->assertSee('data-org-ficha-host', false)
            ->assertDontSee('attn-edit-id', false);
    }

    public function test_quien_no_tiene_id_aparece_aparte_y_se_le_asigna_desde_su_ficha(): void
    {
        $role = Role::create(['role' => 'Administrador']);
        $admin = User::create(['name' => 'Admin', 'last_name' => 'Tres', 'email' => 'admin-sinid@test.mx', 'password' => Hash::make('x'), 'role_id' => $role->id, 'employee_id' => 'EMP-1']);
        // Usuario incompleto a propósito: sin ID, sin puesto, sin área y sin perfil
        $person = User::create(['name' => 'Beto', 'last_name' => 'Pendiente', 'email' => 'beto-sinid@test.mx', 'password' => Hash::make('x'), 'role_id' => $role->id]);
        User::create(['name' => 'Robot', 'last_name' => 'Del Sistema', 'email' => 'robot@sistema.local', 'password' => Hash::make('x'), 'role_id' => $role->id]);

        Livewire::actingAs($admin)->test(AttendanceManagement::class)
            ->assertViewHas('unlinkedUsers', fn ($users) => $users->pluck('id')->all() === [$person->id])
            ->assertSee('Sin ID del checador')
            ->assertSee('1 sin ID')
            ->assertSeeHtml("Livewire.dispatch('open-user-ficha', { userId: {$person->id}, section: 'clock' })");

        Livewire::actingAs($admin)->test(PanelAdministracion::class, ['fichaOnly' => true])
            ->dispatch('open-user-ficha', userId: $person->id, section: 'clock')
            ->set('userForm.employee_id', 'EMP-22')
            ->call('saveSelectedUser')
            ->assertHasNoErrors()
            ->assertDispatched('user-ficha-saved');

        $this->assertSame('EMP-22', $person->fresh()->employee_id);

        Livewire::actingAs($admin)->test(AttendanceManagement::class)
            ->assertViewHas('unlinkedUsers', fn ($users) => $users->isEmpty())
            ->assertViewHas('reportUsers', fn ($users) => $users->contains('id', $person->id))
            ->assertDontSee('Sin ID del checador');
    }
}
