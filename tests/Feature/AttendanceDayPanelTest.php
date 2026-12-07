<?php

namespace Tests\Feature;

use App\Livewire\TimeControl\Admin\AttendanceManagement;
use App\Models\Role;
use App\Models\User;
use App\Services\TimeControl\AttendanceSettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Panel de la jornada (Editar / Eliminar) del reloj checador: lo editado individualmente tiene prioridad sobre lo
 * general, y nada se pierde cuando el reloj vuelve a sincronizar o cuando cambian las tarifas generales.
 */
class AttendanceDayPanelTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $aux;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $adminRole = Role::create(['role' => 'Administrador']);
        $this->admin = User::create(['name' => 'Admin', 'email' => 'admin-panel@test.mx', 'password' => Hash::make('x'), 'role_id' => $adminRole->id]);
        $this->aux = User::create(['name' => 'Ana', 'last_name' => 'Panel', 'email' => 'ana-panel@test.mx', 'password' => Hash::make('x'), 'role_id' => $adminRole->id, 'employee_id' => 'EMP-P1']);
        // Viernes 7 de agosto de 2026: entrada y salida (4 horas)
        $this->deviceMark('2026-08-07', '09:00:00');
        $this->deviceMark('2026-08-07', '13:00:00');
    }

    private function deviceMark(string $date, string $time): void
    {
        DB::table('control_de_horas')->insert([
            'employeeID' => 'EMP-P1', 'personName' => 'Ana Panel', 'authDateTime' => $date.' '.$time,
            'authDate' => $date, 'authTime' => $time, 'direction' => 'IN', 'deviceName' => 'Prueba',
        ]);
    }

    private function report()
    {
        return Livewire::actingAs($this->admin)->test(AttendanceManagement::class)
            ->set('userId', $this->aux->id)
            ->set('from', '2026-08-01')
            ->set('to', '2026-08-10')
            ->call('searchAttendance');
    }

    private function override(string $date = '2026-08-07'): array
    {
        return json_decode(Storage::disk('local')->get('checador_settings/EMP-P1.json'), true)['day_overrides'][$date];
    }

    private function row($component, string $date = '2026-08-07'): array
    {
        return collect($component->get('payrollRows'))->firstWhere('fecha', $date);
    }

    public function test_clicking_a_row_opens_the_panel_with_edit_and_delete(): void
    {
        // La fila de la tabla (wire:click="editRow(...)") se comprueba en AttendanceManagementTest con el informe generado.
        $this->report()
            ->call('editRow', '2026-08-07')
            ->assertSet('showAttendanceModal', true)
            ->assertSet('dayPanelSection', 'edit')
            ->assertSet('modalDeviceMarks', ['09:00:00', '13:00:00'])
            ->assertSee('ANA PANEL')
            ->assertSee('Quitar del informe')
            ->assertSee('Quitar ajustes')->assertSee('Nueva jornada')->assertSeeHtml('aria-label="Secciones del formulario"');

        // El bote de la tabla abre el mismo panel en «Eliminar», sin cambiar nada
        $this->report()
            ->call('deleteRow', '2026-08-07')
            ->assertSet('showAttendanceModal', true)
            ->assertSet('dayPanelSection', 'delete')
            ->assertSet('selectedDayExcluded', false);
    }

    public function test_corrected_marks_survive_a_new_sync_of_the_clock(): void
    {
        $this->report()->call('editRow', '2026-08-07')
            ->set('modalMarks', ['09:00:00', '13:00:00', '14:00:00', '18:00:00'])
            ->set('modalChangeComment', 'Faltaba la tarde en el reloj.')
            ->call('saveDayAdjustment')
            ->assertHasNoErrors();

        // El reloj vuelve a sincronizar y trae otra marca para ese día: la corrección se conserva.
        $this->deviceMark('2026-08-07', '15:30:00');
        $component = $this->report();
        $this->assertSame(['09:00:00', '13:00:00', '14:00:00', '18:00:00'], $this->row($component)['marks']);
        $this->assertSame('Corregido', $this->row($component)['estado']);
        $this->assertSame(3, DB::table('control_de_horas')->where('authDate', '2026-08-07')->count());
    }

    public function test_editing_only_the_pay_keeps_following_the_clock_marks(): void
    {
        $this->report()->call('editRow', '2026-08-07')
            ->set('modalExtraBonusAmount', 30)
            ->set('modalChangeComment', 'Bono por apoyo extra.')
            ->call('saveDayAdjustment')
            ->assertHasNoErrors();

        $this->assertNull($this->override()['marks']);
        $this->assertArrayNotHasKey('hourly_rate', $this->override());
        $this->assertSame(30.0, (float) $this->override()['extra_bonus_amount']);

        // Una marca que llega después del reloj sí se ve, porque las marcas no se editaron.
        $this->deviceMark('2026-08-07', '14:00:00');
        $this->deviceMark('2026-08-07', '15:00:00');
        $this->assertSame(['09:00:00', '13:00:00', '14:00:00', '15:00:00'], $this->row($this->report())['marks']);
    }

    public function test_individual_values_win_and_general_changes_do_not_erase_them(): void
    {
        $this->report()->call('editRow', '2026-08-07')
            ->set('modalHourlyRate', 100)
            ->set('modalChangeComment', 'Tarifa especial de ese día.')
            ->call('saveDayAdjustment')
            ->assertHasNoErrors();

        // Cambio de tarifas generales (como desde la ficha o la API): el día editado conserva su tarifa.
        app(AttendanceSettingsService::class)->saveGeneral('EMP-P1', 35, 60);
        $this->aux->refresh();
        $component = $this->report();
        $this->assertSame('$400.00', $this->row($component)['pago_horas']);
        // La comida no se editó: usa la general.
        $this->assertSame(100.0, (float) $this->override()['hourly_rate']);
        $this->assertArrayNotHasKey('bonus_amount', $this->override());
    }

    public function test_the_api_rate_change_does_not_erase_corrected_marks(): void
    {
        $this->report()->call('editRow', '2026-08-07')
            ->set('modalMarks', ['09:00:00', '13:00:00', '14:00:00', '18:00:00'])
            ->set('modalChangeComment', 'Corrección de la tarde.')
            ->call('saveDayAdjustment');

        app(AttendanceSettingsService::class)->saveDayOverride('EMP-P1', '2026-08-07', 50, 40, 'Ajuste por API.', $this->admin->id);

        $this->assertSame(['09:00:00', '13:00:00', '14:00:00', '18:00:00'], $this->override()['marks']);
        $this->assertSame(['09:00:00', '13:00:00', '14:00:00', '18:00:00'], $this->row($this->report())['marks']);
    }

    public function test_a_day_can_be_removed_from_the_report_and_included_again(): void
    {
        $component = $this->report();
        $this->assertSame('$130.00', $component->get('totalsFooter')['general']);

        $component->call('editRow', '2026-08-07')
            ->set('dayPanelSection', 'delete')
            ->call('toggleDayExcluded')
            ->assertHasErrors(['modalChangeComment'])
            ->assertSet('showAttendanceModal', true)
            ->set('modalChangeComment', 'Marca de prueba del equipo.')
            ->call('toggleDayExcluded')
            ->assertHasNoErrors()
            ->assertSet('showAttendanceModal', false);

        $row = $this->row($component);
        $this->assertTrue($row['excluded']);
        $this->assertSame('Quitada del informe', $row['estado']);
        $this->assertSame('$0.00', $component->get('totalsFooter')['general']);
        // Las marcas del reloj siguen intactas
        $this->assertSame(2, DB::table('control_de_horas')->where('authDate', '2026-08-07')->count());

        $component->call('editRow', '2026-08-07')
            ->assertSet('selectedDayExcluded', true)
            ->assertSee('Volver a incluir')
            ->set('modalChangeComment', 'Sí era una jornada real.')
            ->call('toggleDayExcluded')
            ->assertHasNoErrors();
        $this->assertFalse($this->row($component)['excluded']);
        $this->assertSame('$130.00', $component->get('totalsFooter')['general']);
    }

    public function test_clearing_the_adjustments_goes_back_to_the_clock_and_keeps_the_history(): void
    {
        $component = $this->report();
        $component->call('editRow', '2026-08-07')
            ->set('modalMarks', ['09:00:00', '13:00:00', '14:00:00', '18:00:00'])
            ->set('modalHourlyRate', 90)
            ->set('modalChangeComment', 'Corrección.')
            ->call('saveDayAdjustment')
            ->call('editRow', '2026-08-07')
            ->assertSet('selectedDayModified', true)
            ->set('modalChangeComment', 'Se revirtió la corrección.')
            ->call('clearDayAdjustment')
            ->assertHasNoErrors();

        $row = $this->row($component);
        $this->assertSame(['09:00:00', '13:00:00'], $row['marks']);
        $this->assertSame('Correcto', $row['estado']);
        $this->assertSame('$80.00', $row['pago_horas']);
        $this->assertCount(2, $this->override()['history']);
        $this->assertSame('reset', $this->override()['history'][1]['action']);
    }

    public function test_it_does_not_overwrite_a_change_saved_by_someone_else_meanwhile(): void
    {
        $component = $this->report()->call('editRow', '2026-08-07');

        // Otra persona guarda el mismo día mientras este panel sigue abierto
        $this->report()->call('editRow', '2026-08-07')
            ->set('modalExtraBonusAmount', 15)
            ->set('modalChangeComment', 'Cambio de otra persona.')
            ->call('saveDayAdjustment')
            ->assertHasNoErrors();

        $component->set('modalExtraBonusAmount', 99)
            ->set('modalChangeComment', 'Cambio que llegó tarde.')
            ->call('saveDayAdjustment')
            ->assertHasErrors(['modalChangeComment'])
            ->assertDispatched('notify')
            ->assertSet('showAttendanceModal', true);

        $this->assertSame(15.0, (float) $this->override()['extra_bonus_amount']);
    }

    public function test_a_day_added_by_hand_shows_up_even_without_clock_marks(): void
    {
        app(AttendanceSettingsService::class)->saveDayEdit('EMP-P1', '2026-08-06', [
            'hourly_rate' => null, 'bonus_amount' => null, 'extra_bonus_amount' => null, 'daily_pay_amount' => null,
            'marks' => ['09:00:00', '17:00:00'],
        ], 'El reloj no registró el día.', $this->admin->id, []);

        $row = $this->row($this->report(), '2026-08-06');
        $this->assertNotNull($row);
        $this->assertSame(['09:00:00', '17:00:00'], $row['marks']);
        $this->assertSame([], $row['device_marks']);
    }

    public function test_a_fixed_base_pay_replaces_hours_times_rate(): void
    {
        $component = $this->report()->call('editRow', '2026-08-07')
            ->set('modalDailyPayAmount', '250')
            ->assertSet('modalCalculatedBasePay', 250.0)
            ->set('modalChangeComment', 'Pago fijo acordado.')
            ->call('saveDayAdjustment')
            ->assertHasNoErrors();

        $this->assertSame('$250.00', $this->row($component)['pago_horas']);
        $this->assertSame(250.0, (float) $this->override()['daily_pay_amount']);
    }

    public function test_a_damaged_settings_file_is_never_overwritten(): void
    {
        Storage::disk('local')->put('checador_settings/EMP-P1.json', '{dañado');

        $this->report()->call('editRow', '2026-08-07')
            ->set('modalChangeComment', 'Intento de guardar.')
            ->call('saveDayAdjustment')
            ->assertHasErrors(['modalChangeComment'])
            ->assertDispatched('notify')
            ->assertSet('showAttendanceModal', true);

        $this->assertSame('{dañado', Storage::disk('local')->get('checador_settings/EMP-P1.json'));
    }

    public function test_a_whole_new_day_can_be_added_from_the_panel(): void
    {
        $component = $this->report()
            ->call('openAddDay')
            ->assertSet('showAttendanceModal', true)
            ->assertSet('dayPanelSection', 'add')
            ->assertSee('Nueva jornada')
            ->set('newDayDate', '2026-08-06')
            ->set('newDayMarks.0', '09:00:00')
            ->set('newDayMarks.1', '17:00:00')
            ->assertSet('newDayCalculatedTotal', 210.0)
            ->call('saveNewDay')
            ->assertHasErrors(['modalChangeComment'])
            ->set('modalChangeComment', 'El reloj no registró el jueves.')
            ->call('saveNewDay')
            ->assertHasNoErrors()
            ->assertSet('showAttendanceModal', false);

        $row = $this->row($component, '2026-08-06');
        $this->assertSame(['09:00:00', '17:00:00'], $row['marks']);
        $this->assertSame('$210.00', $row['total']);
        $this->assertSame('Corregido', $row['estado']);
        // No se crea nada en el espejo del reloj
        $this->assertSame(0, DB::table('control_de_horas')->where('authDate', '2026-08-06')->count());
    }

    public function test_adding_a_day_that_already_exists_or_is_outside_the_period_is_rejected(): void
    {
        $component = $this->report()->call('openAddDay')
            ->set('newDayDate', '2026-08-07')
            ->set('newDayMarks.0', '09:00:00')
            ->set('newDayMarks.1', '17:00:00')
            ->set('modalChangeComment', 'Intento de duplicar el día.')
            ->call('saveNewDay')
            ->assertHasErrors(['newDayDate'])
            ->assertSet('showAttendanceModal', true)
            ->set('newDayDate', '2026-09-01')
            ->call('saveNewDay')
            ->assertHasErrors(['newDayDate'])
            ->set('newDayMarks.1', '09:00:00')
            ->set('newDayDate', '2026-08-05')
            ->call('saveNewDay')
            ->assertHasErrors(['newDayMarks.1']);

        $this->assertFalse(collect($component->get('payrollRows'))->contains('fecha', '2026-08-05'));
        $this->assertFalse(Storage::disk('local')->exists('checador_settings/EMP-P1.json'));
    }
}
