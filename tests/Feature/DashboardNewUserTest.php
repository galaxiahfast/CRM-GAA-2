<?php

namespace Tests\Feature;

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

    public function test_annual_report_opens_as_a_modal_for_the_selected_year(): void
    {
        $role = Role::create(['role' => 'Administrador', 'permission_profile' => Role::PROFILE_ADMINISTRATOR]);
        $user = User::create(['name' => 'Admin', 'email' => 'annual@test.mx', 'password' => Hash::make('secret123'), 'role_id' => $role->id]);
        $customer = Customer::create(['name' => 'Cliente anual', 'rfc' => 'TEST123456789', 'created_by' => $user->id]);

        Livewire::actingAs($user)->test(Dashboard::class)
            ->set('selectedYear', 2025)
            ->call('annualReport', $customer->id)
            ->assertSet('annualReportCustomerId', $customer->id)
            ->assertSee('Desglose anual 2025')
            ->call('closeAnnualReport')
            ->assertSet('annualReportCustomerId', null)
            ->assertDontSee('Desglose anual 2025');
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
