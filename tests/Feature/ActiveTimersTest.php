<?php

namespace Tests\Feature;

use App\Livewire\TimeControl\Admin\ActiveTimers;
use App\Livewire\TimeControl\Admin\InformeGeneralHoras;
use App\Models\Customer;
use App\Models\JobPosition;
use App\Models\PhysicalArea;
use App\Models\Role;
use App\Models\Service;
use App\Models\SubService;
use App\Models\TimeEntry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;
use Tests\TestCase;

class ActiveTimersTest extends TestCase
{
    use RefreshDatabase;

    public function test_online_supervision_replaces_activity_corrections(): void
    {
        $this->assertTrue(Route::has('time.admin.online'));
        $this->assertFalse(Route::has('time.admin.corrections'));
    }

    public function test_supervisor_sees_only_running_timers_with_operational_activity(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-08-11 13:30:00', config('time-control.timezone')));

        $administratorRole = Role::create([
            'role' => 'Administrador',
            'permission_profile' => Role::PROFILE_ADMINISTRATOR,
        ]);
        $auxiliaryRole = Role::create([
            'role' => 'Auxiliar',
            'permission_profile' => Role::PROFILE_AUXILIARY,
        ]);
        $position = JobPosition::create(['name' => 'Auxiliar contable']);
        $area = PhysicalArea::create(['name' => 'Contabilidad']);

        $administrator = $this->user('Administrador', 'admin-online@example.test', $administratorRole);
        $superior = $this->user('Jefa Directa', 'jefa-online@example.test', $auxiliaryRole);
        $activeUser = $this->user('Ana Activa', 'ana-online@example.test', $auxiliaryRole);
        $subordinate = $this->user('Luis Subordinado', 'luis-online@example.test', $auxiliaryRole);
        $pausedUser = $this->user('Usuario Pausado', 'pausado-online@example.test', $auxiliaryRole);

        $activeUser->superiors()->attach($superior->id, [
            'job_position_id' => $position->id,
            'physical_area_id' => $area->id,
        ]);
        $subordinate->superiors()->attach($activeUser->id, [
            'job_position_id' => $position->id,
            'physical_area_id' => $area->id,
        ]);

        $customer = Customer::create([
            'name' => 'Cliente en línea',
            'rfc' => 'XAXX010101000',
            'created_by' => $administrator->id,
        ]);
        $service = Service::create(['service' => 'Contabilidad']);
        $activity = SubService::create([
            'sub_service' => 'Conciliación bancaria',
            'service_id' => $service->id,
            'unique_key' => 'ACTIVE-TIMER-TEST',
        ]);

        $activeEntry = $this->entry(
            $activeUser,
            $customer,
            $activity,
            $administratorRole,
            $position,
            $area,
            TimeEntry::STATUS_IN_PROGRESS
        );
        $activeEntry->intervals()->create([
            'started_at' => Carbon::now(config('time-control.timezone'))->subMinutes(15),
        ]);

        $pausedEntry = $this->entry(
            $pausedUser,
            $customer,
            $activity,
            $administratorRole,
            $position,
            $area,
            TimeEntry::STATUS_PAUSED
        );
        $pausedEntry->intervals()->create([
            'started_at' => Carbon::now(config('time-control.timezone'))->subMinutes(30),
            'ended_at' => Carbon::now(config('time-control.timezone'))->subMinutes(10),
        ]);

        Livewire::actingAs($administrator)
            ->test(ActiveTimers::class)
            ->assertSet('activeTimers.0.name', 'ANA ACTIVA')
            ->assertSet('activeTimers.0.activity', 'Conciliación bancaria')
            ->assertSet('activeTimers.0.customer', 'Cliente en línea')
            ->assertSet('activeTimers.0.position', 'Auxiliar contable')
            ->assertSet('activeTimers.0.elapsed_seconds', 900)
            ->assertCount('activeTimers', 1)
            ->assertSee('Personas con cronómetro activo')
            ->assertSee('wire:poll.3s.visible="refreshActiveTimers"', false)
            ->assertSee('wire:ignore', false)
            ->assertDontSee('Sincronización activa')
            ->assertDontSee('persona activa')
            ->assertSee('1 persona')
            ->assertSee('1 intervalo')
            ->assertDontSee('Jefe directo')
            ->assertDontSee('Desde')
            ->assertSee('Intervalos')
            ->assertDontSee('Usuario Pausado');

        Carbon::setTestNow();
    }

    public function test_a_forgotten_timer_can_be_edited_paused_or_deleted_from_the_online_tab(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-08-11 18:30:00', config('time-control.timezone')));

        $role = Role::create(['role' => 'Administrador', 'permission_profile' => Role::PROFILE_ADMINISTRATOR]);
        $auxiliary = Role::create(['role' => 'Auxiliar', 'permission_profile' => Role::PROFILE_AUXILIARY]);
        $position = JobPosition::create(['name' => 'Auxiliar contable']);
        $area = PhysicalArea::create(['name' => 'Contabilidad']);
        $admin = $this->user('Administrador', 'admin-pausa@example.test', $role);
        $person = $this->user('Ana Olvido', 'ana-olvido@example.test', $auxiliary);
        $customer = Customer::create(['name' => 'Cliente en línea', 'rfc' => 'XAXX010101000', 'created_by' => $admin->id]);
        $service = Service::create(['service' => 'Contabilidad']);
        $activity = SubService::create(['sub_service' => 'Conciliación bancaria', 'service_id' => $service->id, 'unique_key' => 'PAUSE-TEST']);

        $running = function () use ($person, $customer, $activity, $role, $position, $area): TimeEntry {
            $entry = $this->entry($person, $customer, $activity, $role, $position, $area, TimeEntry::STATUS_IN_PROGRESS);
            $entry->update(['entry_date' => '2026-08-11']);
            foreach ([['08:00:00', '09:00:00'], ['09:15:00', '10:00:00'], ['10:30:00', null]] as [$from, $to]) {
                $entry->intervals()->create(['started_at' => '2026-08-11 '.$from, 'ended_at' => $to ? '2026-08-11 '.$to : null]);
            }

            return $entry;
        };
        $entry = $running();

        Livewire::actingAs($admin)->test(ActiveTimers::class)
            ->assertSet('activeTimers.0.marks', ['08:00 am', '09:00 am', '09:15 am', '10:00 am', '10:30 am'])
            ->assertSet('activeTimers.0.recent', ['09:15 am', '10:00 am', '10:30 am'])
            ->assertSet('activeTimers.0.intervals.2', '10:30 am – en curso')
            ->assertSee('Intervalos')
            ->assertDontSee('attn-mark-more', false)
            ->assertSee('open-running-activity', false);

        $panel = Livewire::actingAs($admin)->test(InformeGeneralHoras::class)
            // El periodo del informe no incluye ese día: la que está corriendo se atiende de todos modos
            ->set('from', '2026-07-01')
            ->set('to', '2026-07-02')
            ->call('openRunningActivity', $entry->id)
            ->assertSet('panelEntryId', $entry->id)
            ->assertSet('editingRunning', true)
            ->assertSee('Pausar')
            // Se pueden corregir todos los intervalos; el abierto solo en su inicio
            ->assertSet('activityIntervals.0.start', '08:00:00')
            ->assertSet('activityIntervals.1.end', '10:00:00')
            ->assertSet('activityIntervals.2.open', true)
            ->set('activityIntervals.1.end', '10:45')
            ->set('activityCorrectionComment', 'La pausa fue más corta.')
            ->call('submitPanel')
            ->assertHasErrors(['activityIntervals.1.end'])
            // El intervalo en curso no se puede quitar
            ->call('removeActivityInterval', 2)
            ->assertCount('activityIntervals', 3)
            ->set('activityIntervals.1.end', '10:15')
            ->call('submitPanel')
            ->assertHasNoErrors()
            ->call('showHistorySection')
            ->assertSet('changeHistory.0.range_before', '08:00:00 – 10:00:00')
            ->assertSet('changeHistory.0.range_after', '08:00:00 – 10:15:00')
            ->assertSet('changeHistory.0.kinds', ['end'])
            ->call('openRunningActivity', $entry->id)
            ->set('activityIntervals.0.start', '07:45')
            ->set('activityCorrectionComment', 'Empezó antes de encenderlo.')
            ->call('submitPanel')
            ->assertHasNoErrors();

        $this->assertSame('07:45:00', $entry->intervals()->orderBy('started_at')->first()->started_at->format('H:i:s'));
        $this->assertNull($entry->intervals()->orderByDesc('id')->first()->ended_at);

        $panel->call('openRunningActivity', $entry->id, 'pause')
            ->assertSet('panelTab', 'pause')
            ->set('pauseTime', '10:00')
            ->set('pauseReason', 'Olvidó apagarlo.')
            ->call('submitPanel')
            ->assertHasErrors(['pauseTime'])
            ->set('pauseTime', '19:00')
            ->call('submitPanel')
            ->assertHasErrors(['pauseTime'])
            ->set('pauseTime', '12:00')
            ->call('submitPanel')
            ->assertHasNoErrors()
            ->assertSet('panelUserId', null);

        $entry->refresh();
        $this->assertSame(TimeEntry::STATUS_PAUSED, $entry->status);
        $this->assertSame('12:00:00', $entry->intervals()->orderByDesc('id')->first()->ended_at->format('H:i:s'));
        $this->assertSame((75 + 60 + 90) * 60, $entry->total_duration_seconds);
        $this->assertSame(3, $entry->audits()->count());

        // Un intervalo de en medio también se corrige, y el historial muestra justo ese
        Livewire::actingAs($admin)->test(InformeGeneralHoras::class)
            ->set('from', '2026-08-11')
            ->set('to', '2026-08-11')
            ->call('openPersonPanel', $person->id)
            ->call('openActivityEditModal', $entry->id)
            ->assertSet('editingRunning', false)
            ->set('activityIntervals.1.start', '08:30')
            ->set('activityCorrectionComment', 'Regresó antes de la pausa.')
            ->call('saveActivityTimes')
            ->assertHasErrors(['activityIntervals.1.start'])
            ->set('activityIntervals.1.start', '09:20')
            ->call('saveActivityTimes')
            ->assertHasNoErrors()
            ->call('showHistorySection')
            ->assertSet('changeHistory.0.range_before', '09:15:00 – 10:15:00')
            ->assertSet('changeHistory.0.range_after', '09:20:00 – 10:15:00')
            ->assertSet('changeHistory.0.kinds', ['start']);

        // Ya detenida, avisa en vez de abrir
        $panel->call('openRunningActivity', $entry->id)
            ->assertHasErrors(['activityEdit'])
            ->assertSet('panelUserId', null);

        $forgotten = $running();

        $panel->call('openRunningActivity', $forgotten->id, 'delete')
            ->assertSet('deleteActivityIds', [(string) $forgotten->id])
            ->set('deleteReason', 'Se encendió por error.')
            ->call('submitPanel')
            ->assertHasNoErrors();

        $this->assertNull(TimeEntry::find($forgotten->id));
        $this->assertSame(0, TimeEntry::withTrashed()->findOrFail($forgotten->id)->intervals()->whereNull('ended_at')->count());

        Carbon::setTestNow();
    }

    private function user(string $name, string $email, Role $role): User
    {
        return User::create([
            'name' => $name,
            'email' => $email,
            'password' => Hash::make('secret'),
            'role_id' => $role->id,
        ]);
    }

    private function entry(
        User $user,
        Customer $customer,
        SubService $activity,
        Role $role,
        JobPosition $position,
        PhysicalArea $area,
        int $status
    ): TimeEntry {
        return TimeEntry::create([
            'user_id' => $user->id,
            'customer_id' => $customer->id,
            'sub_service_id' => $activity->id,
            'role_id_snapshot' => $role->id,
            'job_position_id_snapshot' => $position->id,
            'physical_area_id_snapshot' => $area->id,
            'entry_date' => now()->toDateString(),
            'status' => $status,
            'total_duration_seconds' => 0,
        ]);
    }
}
