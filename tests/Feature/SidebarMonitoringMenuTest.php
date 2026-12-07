<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Menú lateral: en "Monitoreo" van Cronómetro, Reloj Checador, Manager Control y Gráficos Generales; después, el apartado
 * desplegable Control de Actividades para quien tiene algo dentro.
 */
class SidebarMonitoringMenuTest extends TestCase
{
    use RefreshDatabase;

    private function userWithRole(string $roleName, string $email): User
    {
        $role = Role::query()->firstOrCreate(['role' => $roleName]);
        $user = User::query()->create([
            'name' => str($roleName)->before(' ')->value(),
            'last_name' => 'Prueba',
            'email' => $email,
            'password' => Hash::make('secret'),
            'role_id' => $role->id,
        ]);
        $user->forceFill(['email_verified_at' => now()])->save();

        return $user;
    }

    private function sidebar(User $user): string
    {
        return $this->flushSession()->actingAs($user)->get(route('profile.show'))->assertOk()->getContent();
    }

    public function test_the_section_is_called_monitoring_and_the_old_name_is_gone(): void
    {
        $html = $this->sidebar($this->userWithRole('Auxiliar', 'aux-menu@datamid.test'));

        $this->assertStringContainsString('>Monitoreo<', $html);
        $this->assertStringNotContainsString('>Actividades<', $html);
    }

    public function test_the_groups_use_capitalized_names(): void
    {
        $html = $this->sidebar($this->userWithRole('Auxiliar', 'aux-names@datamid.test'));

        $this->assertStringContainsString('>Control de Actividades<', $html);
        $this->assertStringNotContainsString('>Control de horas<', $html);
        $this->assertStringNotContainsString('>Control de actividades<', $html);
    }

    public function test_regular_users_get_hours_first_and_then_activities_with_their_items_in_order(): void
    {
        $html = $this->sidebar($this->userWithRole('Auxiliar', 'aux-groups@datamid.test'));

        $monitoring = strpos($html, '>Monitoreo<');
        $activities = strpos($html, '>Control de Actividades<');
        $this->assertNotFalse($monitoring);
        $this->assertNotFalse($activities);
        $this->assertGreaterThan($monitoring, $activities);

        // El Reloj Checador va antes que Control de Actividades
        $clock = strpos($html, '>Reloj Checador<');
        $this->assertNotFalse($clock);
        $this->assertLessThan($activities, $clock);

        // Gráficos Generales va fuera del apartado, antes; dentro queda Cronómetro (con Productividad en la misma página)
        $panel = strpos($html, '>Gráficos Generales<');
        $this->assertNotFalse($panel);
        $this->assertLessThan($activities, $panel);
        $this->assertNotFalse(strpos($html, '>Cronómetro<', $activities));
        $this->assertStringNotContainsString('>Productividad<', $html);

        // Cada apartado se abre y se cierra por separado y recuerda su estado
        $this->assertStringContainsString("sidebarOpenGet('time-activities')", $html);
    }

    public function test_administrators_see_the_charts_next_to_managercontrol_and_no_empty_group(): void
    {
        $html = $this->sidebar($this->userWithRole('Administrador', 'admin-groups@datamid.test'));

        // Cronómetro del equipo, Reloj Checador, Manager Control y Gráficos Generales, en ese orden y al mismo nivel
        $stopwatch = strpos($html, '>Cronómetro<', strpos($html, '>Monitoreo<'));
        $clock = strpos($html, '>Reloj Checador<');
        $manager = strpos($html, '>Manager Control<');
        $panel = strpos($html, '>Gráficos Generales<');
        $this->assertNotFalse($stopwatch);
        $this->assertNotFalse($panel);
        $this->assertLessThan($clock, $stopwatch);
        $this->assertLessThan($manager, $clock);
        $this->assertLessThan($panel, $manager);

        // Al administrador no le queda nada dentro del apartado: no se muestra vacío
        $this->assertStringNotContainsString('>Control de Actividades<', $html);
        $this->assertStringNotContainsString('Supervisión de Horas', $html);
    }

    public function test_the_backup_management_link_is_only_for_administrators(): void
    {
        $this->assertStringContainsString('>Gestión de Respaldos<', $this->sidebar($this->userWithRole('Administrador', 'admin-backup-menu@datamid.test')));

        foreach (['Coordinador', 'Contador', 'Auxiliar', 'Becario', 'Becario Senior'] as $index => $roleName) {
            $html = $this->sidebar($this->userWithRole($roleName, 'menu-'.$index.'@datamid.test'));
            $this->assertStringNotContainsString('>Gestión de Respaldos<', $html, $roleName);
        }
    }
}
