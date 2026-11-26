<?php

namespace Tests\Feature;

use App\Livewire\AnnualReportModal;
use App\Livewire\Customer\DetalleCliente;
use App\Livewire\Dashboard;
use App\Models\Customer;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\TestCase;

class DashboardNewUserTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_user_with_a_custom_role_can_open_the_dashboard(): void
    {
        $role = Role::create(['role' => 'Supervisor']);
        $user = User::create([
            'name' => 'Usuario nuevo',
            'email' => 'nuevo@test.mx',
            'password' => Hash::make('secret123'),
            'role_id' => $role->id,
        ]);

        Livewire::actingAs($user)
            ->test(Dashboard::class)
            ->call('loadDashboard')
            ->assertOk()
            ->assertSet('dashboardReady', true)
            ->assertSet('customers', fn ($customers): bool => collect($customers)->isEmpty());
    }

    public function test_guest_is_redirected_to_login_instead_of_receiving_a_server_error(): void
    {
        $this->get('/dashboard')
            ->assertRedirect(route('login'));
    }

    public function test_the_customer_detail_shows_the_year_progress_column_and_picking_a_month_moves_the_detail(): void
    {
        $role = Role::create(['role' => 'Administrador', 'permission_profile' => Role::PROFILE_ADMINISTRATOR]);
        $user = User::create(['name' => 'Admin', 'email' => 'annual@test.mx', 'password' => Hash::make('secret123'), 'role_id' => $role->id]);
        $customer = Customer::create(['name' => 'Cliente anual', 'rfc' => 'TEST123456789', 'created_by' => $user->id]);

        // La columna «Avance del año» va al lado del resumen (ya no es una ventana aparte)
        Livewire::actingAs($user)->test(\App\Livewire\Customer\AnnualColumn::class, ['customerId' => $customer->id, 'year' => 2025, 'currentMonth' => 5])
            ->assertSee('Avance del año')
            ->assertSee('de 12 meses completos en 2025')
            ->call('pickMonth', 3)
            ->assertDispatched('annual-month-picked', month: 3);

        // Al elegir un mes en la columna, el detalle pasa a ese mes
        Livewire::actingAs($user)->test(DetalleCliente::class, ['customer' => $customer->id])
            ->dispatch('annual-month-picked', month: 3)
            ->assertSet('selectedMonth', 3);
    }

    public function test_an_administrator_assigns_and_unassigns_accountants_from_the_customer_form(): void
    {
        $admin = Role::create(['role' => 'Administrador', 'permission_profile' => Role::PROFILE_ADMINISTRATOR]);
        $accountantRole = Role::create(['role' => 'Contador']);
        $auxiliarRole = Role::create(['role' => 'Auxiliar']);
        $user = User::create(['name' => 'Admin', 'email' => 'assign@test.mx', 'password' => Hash::make('secret123'), 'role_id' => $admin->id]);
        $first = User::create(['name' => 'Primero', 'last_name' => 'Contador', 'email' => 'c1@test.mx', 'password' => Hash::make('x'), 'role_id' => $accountantRole->id]);
        $second = User::create(['name' => 'Segundo', 'last_name' => 'Contador', 'email' => 'c2@test.mx', 'password' => Hash::make('x'), 'role_id' => $accountantRole->id]);
        $aux = User::create(['name' => 'Auxiliar', 'last_name' => 'Uno', 'email' => 'aux@test.mx', 'password' => Hash::make('x'), 'role_id' => $auxiliarRole->id]);
        $customer = Customer::create(['name' => 'Cliente', 'rfc' => 'TEST123456789', 'created_by' => $user->id]);
        $customer->accountants()->attach($first->id, ['status' => true]);
        $active = fn () => $customer->accountants()->wherePivot('status', true)->orderBy('users.id')->pluck('users.id')->all();

        $component = Livewire::actingAs($user)->test(DetalleCliente::class, ['customer' => $customer->id])
            ->call('openAssign')
            ->assertSet('assignOpen', true)
            ->assertSet('assignSelected', [(string) $first->id]);

        // La lista trae a todos los contadores y coordinadores (también a quien ya lo atiende), no a los auxiliares
        $this->assertSame([$first->id, $second->id], $component->instance()->assignCandidates()->pluck('id')->all());

        // Marcar al segundo lo asigna
        $component->set('assignSelected', [(string) $first->id, (string) $second->id])->call('saveAssign')->assertSet('assignOpen', false)->assertSet('typeMessage', 'success');
        $this->assertSame([$first->id, $second->id], $active());

        // Desmarcar al primero lo deja inactivo (el historial se conserva)
        $component->call('openAssign')->set('assignSelected', [(string) $second->id])->call('saveAssign')->assertSet('typeMessage', 'success');
        $this->assertSame([$second->id], $active());
        $this->assertDatabaseHas('customer_accountants', ['customer_id' => $customer->id, 'accountant_id' => $first->id, 'status' => 0]);

        // No se puede dejar al cliente sin contador ni asignar a quien no lo es
        $component->call('openAssign')->set('assignSelected', [])->call('saveAssign')->assertSet('typeMessage', 'error');
        $component->set('assignSelected', [(string) $aux->id])->call('saveAssign')->assertSet('typeMessage', 'error');
        $this->assertSame([$second->id], $active());

        // Quien no es administrador no puede abrirlo
        Livewire::actingAs($first)->test(DetalleCliente::class, ['customer' => $customer->id])
            ->call('openAssign')
            ->assertForbidden();
    }

    public function test_dashboard_query_count_does_not_grow_with_the_number_of_customers(): void
    {
        $role = Role::create([
            'role' => 'Administrador',
            'permission_profile' => Role::PROFILE_ADMINISTRATOR,
        ]);
        $user = User::create([
            'name' => 'Administrador de prueba',
            'email' => 'admin-dashboard@test.mx',
            'password' => Hash::make('secret123'),
            'role_id' => $role->id,
        ]);

        Customer::insert(collect(range(1, 30))->map(fn (int $number): array => [
            'name' => 'Cliente '.$number,
            'rfc' => 'TEST'.str_pad((string) $number, 9, '0', STR_PAD_LEFT),
            'created_by' => $user->id,
            'created_at' => now(),
            'updated_at' => now(),
        ])->all());

        $this->actingAs($user);
        $queryCount = 0;
        DB::listen(function () use (&$queryCount): void {
            $queryCount++;
        });

        $dashboard = new Dashboard();
        $dashboard->mount();
        $dashboard->loadDashboard();

        $this->assertTrue($dashboard->dashboardReady);
        $this->assertCount(30, collect($dashboard->customers));
        $this->assertLessThanOrEqual(18, $queryCount, 'El dashboard volvió a introducir consultas N+1.');
    }

    public function test_customer_pages_show_two_rows_and_reset_after_search(): void
    {
        $role = Role::create(['role' => 'Administrador', 'permission_profile' => Role::PROFILE_ADMINISTRATOR]);
        $user = User::create(['name' => 'Admin', 'email' => 'pages@test.mx', 'password' => Hash::make('secret123'), 'role_id' => $role->id]);

        Customer::insert(collect(range(1, 25))->map(fn (int $number): array => [
            'name' => 'Cliente '.$number,
            'rfc' => 'PAG'.str_pad((string) $number, 10, '0', STR_PAD_LEFT),
            'created_by' => $user->id,
            'created_at' => now(),
            'updated_at' => now(),
        ])->all());

        Livewire::actingAs($user)->test(Dashboard::class)
            ->assertSee('Mostrando 1–9 de 25')
            ->assertSee('CLIENTE 1')
            ->assertDontSee('CLIENTE 25')
            ->call('setCustomerPage', 2)
            ->assertSet('customerPage', 2)
            ->assertSee('Mostrando 10–18 de 25')
            ->call('setCustomerPage', 99)
            ->assertSet('customerPage', 3)
            ->assertSee('Mostrando 19–25 de 25')
            ->assertSee('CLIENTE 25')
            ->call('setCustomerColumns', 2)
            ->assertSet('customerColumns', 2)
            ->assertSet('customerPage', 4)
            ->assertSee('Mostrando 19–24 de 25')
            ->set('search', 'Cliente 1')
            ->assertSet('customerPage', 1);
    }
}
