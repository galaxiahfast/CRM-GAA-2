<?php

namespace Tests\Feature;

use App\Livewire\TimeControl\AttendanceClock;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Tests\TestCase;

/** Reloj Checador de becarios: el diseño del administrador, pero solo con las jornadas propias y sin editar. */
class AttendanceClockOwnTest extends TestCase
{
    use RefreshDatabase;

    private User $ana;

    private User $beto;

    private string $day;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');

        $auxRole = Role::create(['role' => 'Auxiliar']);
        $this->ana = User::create([
            'name' => 'Ana', 'last_name' => 'Propia', 'email' => 'ana-own@test.mx',
            'password' => Hash::make('secret'), 'role_id' => $auxRole->id, 'employee_id' => 'EMP-OWN1',
        ]);
        $this->beto = User::create([
            'name' => 'Beto', 'last_name' => 'Ajeno', 'email' => 'beto-own@test.mx',
            'password' => Hash::make('secret'), 'role_id' => $auxRole->id, 'employee_id' => 'EMP-OWN2',
        ]);

        $this->day = now()->subDay()->toDateString();
        foreach ([[$this->ana, ['09:00:00', '17:00:00']], [$this->beto, ['08:00:00', '16:00:00']]] as [$user, $times]) {
            foreach ($times as $index => $time) {
                DB::table('control_de_horas')->insert([
                    'employeeID' => $user->employee_id,
                    'personName' => trim($user->name.' '.$user->last_name),
                    'authDateTime' => $this->day.' '.$time,
                    'authDate' => $this->day,
                    'authTime' => $time,
                    'direction' => $index % 2 === 0 ? 'IN' : 'OUT',
                    'deviceName' => 'Prueba',
                ]);
            }
        }
    }

    public function test_the_intern_sees_only_their_own_days_with_the_admin_design(): void
    {
        Livewire::actingAs($this->ana)->test(AttendanceClock::class)
            ->assertSet('reportSection', 'results')
            ->assertSet('selectionReportIsCurrent', true)
            ->assertSet('activeReportUserId', $this->ana->id)
            ->assertSet('employeeId', 'EMP-OWN1')
            ->assertSet('payrollRows.0.neto', '08h 00m 00s')
            // Fecha completa en la tabla: «Martes 16 de diciembre de 2026» (cada dígito va en su propio span)
            ->assertSeeHtml(\Illuminate\Support\Str::ucfirst(now()->subDay()->locale('es')->isoFormat('dddd')).' <span class="attn-dg">')
            ->assertSeeHtml(' de '.now()->subDay()->locale('es')->isoFormat('MMMM').' de <span class="attn-dg">')
            ->assertSee('Tus marcas del checador')
            ->assertSee('Informe')
            ->assertSeeHtml('focus:ring-0">Historial</button>')
            ->assertSee('Reporte del periodo')
            ->assertSee('Reporte de la quincena')
            ->assertSeeHtml('wire:click="exportFortnightReport"')
            ->assertSee('Informe de asistencia')
            ->assertSeeHtml('data-testid="own-summary"')
            ->assertSee('Pago por horas')
            ->assertSee(['Horas decimales', 'Comida + bono', 'Promedio por día', 'Días por revisar'])
            ->assertSeeHtml('aria-label="Periodo del informe"')
            ->assertSeeHtml('@submit.prevent="$wire.generateSelectionReport()"')
            ->assertDontSeeHtml('wire:click="showPreparationSection"')
            ->assertDontSee('Personas del informe')
            ->assertDontSee('Agregar jornada')
            ->assertDontSee('Reporte grupal')
            ->assertDontSee('Último reporte')
            ->assertDontSee('BETO')
            ->assertDontSeeHtml('editRow(')
            ->assertDontSeeHtml('deleteRow(')
            // Las horas decimales van en la jornada (una) y no en el total
            ->tap(fn ($component) => $this->assertSame(1, substr_count($component->html(), 'class="attn-hours"')))
            // Una jornada: las otras cuatro de la página quedan como filas vacías
            ->tap(fn ($component) => $this->assertSame(4, substr_count($component->html(), 'class="attn-filler-row"')));
    }

    public function test_the_intern_cannot_switch_to_another_person_from_the_browser(): void
    {
        foreach (['userId' => $this->beto->id, 'selectedReportUserIds' => [$this->beto->id], 'reportedUserIds' => [$this->beto->id], 'employeeId' => 'EMP-OWN2'] as $property => $value) {
            try {
                Livewire::actingAs($this->ana)->test(AttendanceClock::class)->set($property, $value);
                $this->fail("Se pudo cambiar {$property} desde el navegador.");
            } catch (CannotUpdateLockedPropertyException) {
                $this->addToAssertionCount(1);
            }
        }

        $component = Livewire::actingAs($this->ana)->test(AttendanceClock::class);
        $component->call('selectReportUser', $this->beto->id)->assertStatus(404);
        Livewire::actingAs($this->ana)->test(AttendanceClock::class)->call('generateSelectionReport')
            ->assertSet('reportedUserIds', [$this->ana->id])
            ->assertSet('employeeId', 'EMP-OWN1');
    }

    public function test_the_intern_cannot_edit_days_or_rates(): void
    {
        Livewire::actingAs($this->ana)->test(AttendanceClock::class)
            ->call('editRow', $this->day)->assertForbidden();
        Livewire::actingAs($this->ana)->test(AttendanceClock::class)
            ->call('saveGeneralRates')->assertForbidden();
        Livewire::actingAs($this->ana)->test(AttendanceClock::class)
            ->call('openAddDay')->assertForbidden();
    }

    public function test_the_change_history_only_lists_the_intern(): void
    {
        Livewire::actingAs($this->ana)->test(AttendanceClock::class)
            ->call('showHistorySection')
            ->assertSet('reportSection', 'history')
            ->assertSee('Historial completo')
            ->assertSee('Filtrar historial')
            ->assertSeeHtml('data-testid="own-history-summary"')
            ->assertSee(['Días corregidos', 'Pago por hora', 'Comida + bono', 'Días quitados', 'Vueltas a incluir'])
            ->assertSeeHtml('<ol class="attn-log" aria-label="Correcciones">')
            ->assertSee(['Modificado por', 'Resumen', 'Lo que muestra la bitácora.'])
            // Con más de 4 marcas se ven 4 y «…»; el globo las muestra todas (antes y ahora)
            ->assertSeeHtml('<span class="attn-mark-more" aria-hidden="true">…</span>')
            ->assertSeeHtml('<span class="attn-marks-balloon-muted">Antes</span>')
            ->assertSeeHtml('<span>Marca 6</span>')
            ->assertDontSeeHtml('<table class="attn-results-table attn-history-table')
            ->assertDontSeeHtml('<th scope="col" class="!text-left">Persona</th>')
            ->assertSeeHtml('aria-label="Periodo del informe"')
            ->assertSeeHtml('range = { from: $wire.from, to: $wire.to }')
            ->assertSeeHtml('this.inRange(index); }')
            ->assertSee('ANA PROPIA')
            ->assertDontSee('Personas del historial')
            ->assertDontSee('Historial individual')
            ->assertDontSee('BETO');
    }

    public function test_an_intern_without_a_clock_id_gets_a_clear_message(): void
    {
        $this->ana->forceFill(['employee_id' => null])->save();

        Livewire::actingAs($this->ana)->test(AttendanceClock::class)
            ->assertSet('reportSection', 'results')
            ->assertSet('selectionReportIsCurrent', false)
            ->assertSee('Aún no tienes un ID del checador asignado')
            ->assertDontSee('BETO');
    }

    public function test_the_fortnight_report_downloads_with_one_click(): void
    {
        Livewire::actingAs($this->ana)->test(AttendanceClock::class)
            ->call('exportFortnightReport')
            ->assertFileDownloaded();
    }

    public function test_the_fortnight_report_needs_a_clock_id(): void
    {
        $this->ana->forceFill(['employee_id' => null])->save();

        Livewire::actingAs($this->ana)->test(AttendanceClock::class)
            ->call('exportFortnightReport')
            ->assertStatus(422);
    }
}
