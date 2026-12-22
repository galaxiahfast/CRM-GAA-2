<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Menú lateral: en "Monitoreo" van Cronómetro, Reloj Checador, Manager Control y Gráficos Generales, todos al mismo nivel
 * (ya no hay un apartado desplegable Control de Actividades).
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

    public function test_the_old_group_names_are_gone(): void
    {
        $html = $this->sidebar($this->userWithRole('Auxiliar', 'aux-names@datamid.test'));

        $this->assertStringNotContainsString('>Control de Actividades<', $html);
        $this->assertStringNotContainsString('>Control de horas<', $html);
        $this->assertStringNotContainsString('>Control de actividades<', $html);
        $this->assertStringNotContainsString("sidebarOpenGet('time-activities')", $html);
    }

    public function test_regular_users_get_their_items_at_the_same_level_and_in_order(): void
    {
        $html = $this->sidebar($this->userWithRole('Auxiliar', 'aux-groups@datamid.test'));

        // Cronómetro (con Productividad en la misma página), Reloj Checador y Gráficos Generales, en ese orden
        $monitoring = strpos($html, '>Monitoreo<');
        $stopwatch = strpos($html, '>Cronómetro<', $monitoring);
        $clock = strpos($html, '>Reloj Checador<');
        $panel = strpos($html, '>Gráficos Generales<');
        $this->assertNotFalse($monitoring);
        $this->assertNotFalse($stopwatch);
        $this->assertNotFalse($clock);
        $this->assertNotFalse($panel);
        $this->assertLessThan($clock, $stopwatch);
        $this->assertLessThan($panel, $clock);
        $this->assertStringContainsString('href="'.route('time.index').'"', $html);
        $this->assertStringNotContainsString('>Productividad<', $html);

        // Ya no van dentro de un submenú
        $this->assertStringNotContainsString('dynamic-sub-menu', substr($html, $monitoring, strpos($html, '>Información<') - $monitoring));
    }

    public function test_people_get_their_managercontrol_after_the_clock_and_not_inside_a_group(): void
    {
        // El primer usuario de la base cuenta como administrador: se crea antes para que el Auxiliar sea uno más
        $this->userWithRole('Administrador', 'first-admin-groups@datamid.test');
        $html = $this->sidebar($this->userWithRole('Auxiliar', 'own-hours-groups@datamid.test'));

        $this->assertStringContainsString('href="'.route('testing.own-hours.index').'"', $html);

        $monitoring = strpos($html, '>Monitoreo<');
        $clock = strpos($html, '>Reloj Checador<', $monitoring);
        $manager = strpos($html, '>Manager Control<', $monitoring);
        $panel = strpos($html, '>Gráficos Generales<', $monitoring);
        $this->assertNotFalse($manager);
        $this->assertLessThan($manager, $clock);
        if ($panel !== false) {
            $this->assertLessThan($panel, $manager);
        }
        $this->assertStringNotContainsString('>Control de Actividades<', $html);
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
