<?php

namespace Tests\Feature;

use App\Livewire\TimeControl\Admin\AttendanceManagement;
use App\Models\JobPosition;
use App\Models\PhysicalArea;
use App\Models\Role;
use App\Models\User;
use App\Models\UserOrganizationalProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class AttendanceManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_employee_id_suggestions_are_loaded_only_when_the_editor_opens_and_then_cached(): void
    {
        Storage::fake('local');
        Cache::flush();

        $adminRole = Role::create(['role' => 'Administrador']);
        $admin = User::create([
            'name' => 'Admin', 'email' => 'admin-suggestions@test.mx',
            'password' => Hash::make('secret'), 'role_id' => $adminRole->id,
        ]);
        $collaborator = User::create([
            'name' => 'Ana', 'last_name' => 'Rápida', 'email' => 'ana-fast@test.mx',
            'password' => Hash::make('secret'), 'role_id' => $adminRole->id, 'employee_id' => 'EMP-OLD',
        ]);
        DB::table('control_de_horas')->insert([
            'employeeID' => 'EMP-AVAILABLE', 'personName' => 'Persona Disponible',
            'authDateTime' => '2026-08-07 09:00:00', 'authDate' => '2026-08-07',
            'authTime' => '09:00:00', 'direction' => 'IN', 'deviceName' => 'Prueba',
        ]);

        $fallbackReportDate = now()->subDay()->format('d/m/Y H:i');
        DB::enableQueryLog();
        $component = Livewire::actingAs($admin)->test(AttendanceManagement::class);
        $initialSuggestionQueries = collect(DB::getQueryLog())->pluck('query')->filter(
            fn (string $query): bool => str_contains(strtolower($query), 'control_de_horas')
                && str_contains(strtolower($query), 'max(')
        );
        $this->assertCount(0, $initialSuggestionQueries);
        $component->assertDontSeeHtml('wire:model.live="selectedReportUserIds"');
        $component->assertDontSee('Actualización automática');
        $component->assertDontSeeHtml('wire:click="selectAllReportUsers"');
        $component->assertSeeHtml('@click="selectAllUsers()"');
        $component->assertSeeHtml('@click="clearAllUsers()"');
        $component->assertDontSeeHtml('@change="syncSelection()"');
        $component->assertSeeHtml('@submit.prevent="syncSelection(); $wire.generateSelectionReport()"');
        $component->assertSet('lastReportGeneratedAt', $fallbackReportDate);
        $component->assertDontSeeHtml('wire:model.live="modalMarks');
        $component->assertDontSeeHtml('wire:model.live="modalHourlyRate"');
        $component->assertDontSeeHtml('wire:model.live="modalBonusAmount"');
        $component->assertDontSeeHtml('wire:model.live="modalExtraBonusAmount"');

        DB::flushQueryLog();
        $component->call('openEmployeeIdModal', $collaborator->id)
            ->assertSet('employeeIdSuggestionsRequested', false)
            ->assertViewHas('employeeIdSuggestions', fn ($suggestions) => $suggestions->isEmpty());
        $firstOpenQueries = collect(DB::getQueryLog())->pluck('query')->filter(
            fn (string $query): bool => str_contains(strtolower($query), 'control_de_horas')
                && str_contains(strtolower($query), 'max(')
        );
        $this->assertCount(0, $firstOpenQueries);

        DB::flushQueryLog();
        $component->call('loadEmployeeIdSuggestions')
            ->assertSet('employeeIdSuggestionsRequested', true)
            ->assertViewHas('employeeIdSuggestions', fn ($suggestions) => $suggestions->pluck('employeeID')->contains('EMP-AVAILABLE'));
        $firstSuggestionQueries = collect(DB::getQueryLog())->pluck('query')->filter(
            fn (string $query): bool => str_contains(strtolower($query), 'control_de_horas')
                && str_contains(strtolower($query), 'max(')
        );
        $this->assertCount(1, $firstSuggestionQueries);

        DB::flushQueryLog();
        $component->call('closeEmployeeIdModal')
            ->call('openEmployeeIdModal', $collaborator->id)
            ->call('loadEmployeeIdSuggestions');
        $cachedOpenQueries = collect(DB::getQueryLog())->pluck('query')->filter(
            fn (string $query): bool => str_contains(strtolower($query), 'control_de_horas')
                && str_contains(strtolower($query), 'max(')
        );
        DB::disableQueryLog();

        $this->assertCount(0, $cachedOpenQueries);
    }

    public function test_attendance_management_starts_in_preparation_with_the_first_person_selected(): void
    {
        Storage::fake('local');
        $adminRole = Role::create(['role' => 'Administrador']);
        $admin = User::create([
            'name' => 'Admin', 'email' => 'admin-default@test.mx',
            'password' => Hash::make('secret'), 'role_id' => $adminRole->id,
        ]);
        $auxRole = Role::create(['role' => 'Auxiliar']);
        $collaborator = User::create([
            'name' => 'Jorge Armando', 'last_name' => 'Puc Dzib', 'email' => 'armando@test.mx',
            'password' => Hash::make('secret'), 'role_id' => $auxRole->id, 'employee_id' => 'EMP-DEFAULT',
        ]);
        $first = User::create([
            'name' => 'Beatriz', 'last_name' => 'Becaria', 'email' => 'beatriz@test.mx',
            'password' => Hash::make('secret'), 'role_id' => $auxRole->id, 'employee_id' => 'EMP-SECONDARY',
        ]);

        Livewire::actingAs($admin)
            ->test(AttendanceManagement::class)
            ->assertSet('userId', null)
            ->assertSet('from', now()->subDays(15)->toDateString())
            ->assertSet('to', now()->toDateString())
            ->assertSet('selectedReportUserIds', [$first->id])
            ->assertSet('activeReportUserId', null)
            ->assertSet('reportSection', 'prepare')
            ->assertSet('searched', false)
            ->assertDontSee('Reporte individual')
            ->assertSee('Generar informe')
            ->assertSee('Ver resultados')
            ->assertSee('Historial de cambios')
            ->assertSeeHtml('id="attendance-report-from"')
            ->assertSeeHtml('id="attendance-report-to"')
            ->assertSeeHtml('role="checkbox"')
            ->assertSeeHtml('toggleAreaUsers(')
            ->assertSee('JORGE ARMANDO PUC DZIB')
            ->assertSeeHtml('class="attn-area-row"')
            ->assertSeeHtml('class="dash-title">Reloj Checador</h1>')
            ->set('selectedReportUserIds', [])
            ->call('showResultsSection')
            ->assertHasErrors('selectedReportUserIds')
            ->assertSee('Selecciona al menos un colaborador para generar el informe.')
            ->assertSet('reportSection', 'prepare')
            ->set('selectedReportUserIds', [$collaborator->id])
            ->call('showResultsSection')
            ->assertSet('selectionReportIsCurrent', true)
            ->assertSet('reportSection', 'results')
            ->assertSet('activeReportUserId', $collaborator->id)
            ->assertSee('Reporte individual')
            ->assertSeeHtml('class="attn-people"')
            ->assertSeeHtml('attn-person-card is-empty')
            ->assertSeeHtml('attn-downloads grid grid-cols-[repeat(auto-fill,minmax(190px,1fr))] gap-[20px]')
            ->assertSeeHtml('dash-card attn-download')
            ->assertSeeHtml('img/home/proteccion-cuenta.mp4')
            ->call('showHistorySection')
            ->assertSet('reportSection', 'history')
            ->assertSet('changeHistoryIsExample', true)
            ->assertCount('changeHistory', 8)
            ->assertSee('el motivo y el autor (ejemplo).')
            ->assertDontSeeHtml('>Ejemplo</span>')
            ->assertSeeHtml('wire:click="exportChangeHistory"')
            ->assertSeeHtml('attn-results-table attn-history-table')
            ->assertDontSeeHtml('sm:items-center sm:text-center')
            ->assertDontSeeHtml('max-h-[560px]')
            ->assertSeeHtml('attn-history-card')
            ->assertSee('Buscar por persona, ID, motivo o quién lo cambió')
            ->assertSeeHtmlInOrder(['Descargar historial', 'Historial individual', 'Historial general', 'Personas del historial', 'class="attn-people"', 'class="attn-results-table attn-history-table"'])
            ->assertSeeHtml('x-on:click="$wire.exportChangeHistory(person)"')
            ->assertSee('Historial filtrado')
            ->assertSeeHtml('x-on:click="person = null"')
            ->assertSee('Ver todos')
            ->assertSeeHtml('aria-label="Páginas de cambios"')
            ->assertSeeHtml('x-show="onPage(0)"')
            ->assertSeeHtml('perPage: 5')
            ->assertSeeHtml('class="attn-history-totals"')
            ->assertSee('Modificado por:')
            ->assertDontSeeHtml('attn-history-detail')
            ->assertSeeHtml('aria-label="Filtrar los cambios"')
            ->assertSee('Todos los cambios')
            ->tap(function ($component) {
                $person = \App\Livewire\TimeControl\Admin\AttendanceManagement::historyPersonKey($component->get('changeHistory')[0]);
                $component->call('exportChangeHistory', $person)
                    ->assertFileDownloaded('reloj-checador-historial_'.now()->format('Y-m-d').'.pdf');
            })
            ->call('exportChangeHistory')
            ->assertFileDownloaded('reloj-checador-historial_'.now()->format('Y-m-d').'.pdf')
            ->call('exportFilteredChangeHistory', [0, 2])
            ->assertFileDownloaded('reloj-checador-historial_'.now()->format('Y-m-d').'.pdf');
    }

    public function test_an_odd_day_proposes_the_missing_mark_and_only_saves_when_asked(): void
    {
        Storage::fake('local');

        $admin = User::create([
            'name' => 'Admin', 'email' => 'admin-suggest@test.mx', 'password' => Hash::make('secret'),
            'role_id' => Role::create(['role' => 'Administrador'])->id,
        ]);
        $aux = User::create([
            'name' => 'Aux', 'last_name' => 'Dos', 'email' => 'aux-suggest@test.mx', 'password' => Hash::make('secret'),
            'role_id' => Role::create(['role' => 'Auxiliar'])->id, 'employee_id' => 'EMP-200',
        ]);
        $days = [
            '2026-08-05' => ['09:02:10', '14:01:00', '15:03:00', '18:05:00'],
            '2026-08-06' => ['09:04:00', '14:03:00', '15:05:00', '18:07:00'],
            '2026-08-07' => ['09:03:00', '14:00:30', '18:06:00'],
        ];
        foreach ($days as $date => $times) {
            foreach ($times as $index => $time) {
                DB::table('control_de_horas')->insert([
                    'employeeID' => 'EMP-200', 'personName' => 'Aux Dos', 'authDateTime' => $date.' '.$time,
                    'authDate' => $date, 'authTime' => $time, 'direction' => $index % 2 === 0 ? 'IN' : 'OUT', 'deviceName' => 'Prueba',
                ]);
            }
        }

        $component = Livewire::actingAs($admin)->test(AttendanceManagement::class)
            ->set('userId', $aux->id)
            ->set('from', '2026-08-07')
            ->set('to', '2026-08-07')
            ->call('searchAttendance')
            ->call('editRow', '2026-08-07')
            ->assertSee('Falta: regreso de comer (marca 3)')
            ->assertSee('Estimado con 2 jornadas completas de esta persona.')
            ->assertSee('Agregar esta marca')
            ->call('applyMarkSuggestion')
            ->assertDispatched('notify', type: 'success')
            ->assertDontSee('Agregar esta marca')
            ->assertSee('Tiempo trabajado con estas marcas:');

        $marks = $component->get('modalMarks');
        $this->assertCount(4, $marks);
        $this->assertSame(['09:03:00', '14:00:30'], [$marks[0], $marks[1]]);
        $this->assertSame('18:06:00', $marks[3]);
        $this->assertTrue($marks[2] > '14:00:30' && $marks[2] < '18:06:00');

        // Solo es una propuesta: nada se guarda hasta que quien administra lo pida
        Storage::disk('local')->assertMissing('checador_settings/EMP-200.json');

        $component->call('applyMarkSuggestion')->assertDispatched('notify', type: 'error');
    }

    public function test_admin_can_correct_daily_marks_pay_and_bonus_with_comment(): void
    {
        Storage::fake('local');

        $adminRole = Role::create(['role' => 'Administrador']);
        $auxRole = Role::create(['role' => 'Auxiliar']);
        $admin = User::create([
            'name' => 'Admin', 'email' => 'admin-attendance@test.mx',
            'password' => Hash::make('secret'), 'role_id' => $adminRole->id,
        ]);
        $aux = User::create([
            'name' => 'Aux', 'last_name' => 'Uno', 'email' => 'aux-attendance@test.mx',
            'password' => Hash::make('secret'), 'role_id' => $auxRole->id, 'employee_id' => 'EMP-100',
        ]);
        foreach (['09:00:00', '13:00:00', '14:00:00'] as $index => $time) {
            DB::table('control_de_horas')->insert([
                'employeeID' => $aux->employee_id,
                'personName' => 'Aux Uno',
                'authDateTime' => '2026-08-07 '.$time,
                'authDate' => '2026-08-07',
                'authTime' => $time,
                'direction' => $index % 2 === 0 ? 'IN' : 'OUT',
                'deviceName' => 'Prueba',
            ]);
        }

        Livewire::actingAs($admin)->test(AttendanceManagement::class)
            ->set('userId', $aux->id)
            ->set('from', '2026-08-07')
            ->set('to', '2026-08-07')
            ->call('searchAttendance')
            ->call('editRow', '2026-08-07')
            ->assertSet('showAttendanceModal', true)
            // Panel de la jornada pegado a la derecha, con el formato de la ficha del organigrama
            ->assertSeeHtml('data-attendance-day-panel')
            ->assertSeeHtml('data-administration-modal="user-details"')
            ->assertSeeHtml('org-user-modal administration-form-panel')
            ->assertSeeHtml('id="attendance-edit-modal"')
            ->assertSee('Agrega, ordena o elimina marcas.')
            ->assertSee('Las marcas impares requieren revisión')
            ->assertSee('El pago se calcula con el tiempo neto.')
            ->assertSee('Marcas del reloj: 09:00:00 · 13:00:00 · 14:00:00')
            ->assertSee('Quitar del informe')
            ->assertSeeHtml('wire:model.live.debounce.250ms="modalExtraBonusAmount"')
            ->assertSeeHtml('wire:model.live.debounce.250ms="modalDailyPayAmount"')
            ->assertSeeHtml('resize-none')
            ->assertSeeHtml("timePicker(\$wire.entangle('modalMarks.0').live, 'attendance-mark-0')")
            ->assertSeeHtml('whitespace-nowrap tabular-nums')
            ->assertSeeHtml('x-teleport="body"')
            ->assertSeeHtml('attendance-time-popover panel-surface panel-border fixed z-[100100]')
            ->assertSeeHtml('@attendance-time-picker-open.window="if ($event.detail !== pickerId) open = false"')
            ->assertSeeHtml("\$dispatch('attendance-time-picker-open', pickerId); toggle(\$el)")
            ->assertSee('Marca 1 (Entrada)')
            ->assertDontSeeHtml('type="time"')
            ->assertDontSee('El comentario quedará registrado en el historial del día.')
            ->set('modalMarks', ['09:00:00', '13:00:00', '14:00:00', '18:30:15'])
            ->assertDontSee('Marcas completas; la jornada quedará corregida.')
            ->set('modalHourlyRate', 100)
            ->set('modalBonusAmount', 75.25)
            ->assertSet('modalCalculatedBasePay', 850.0)
            ->assertSet('modalCalculatedTotal', 925.25)
            ->set('modalExtraBonusAmount', 25)
            ->assertSet('modalCalculatedTotal', 950.25)
            ->call('saveDayAdjustment')
            ->assertHasErrors(['modalChangeComment' => 'required'])
            ->set('modalChangeComment', 'Se agregó la salida omitida por el dispositivo.')
            ->call('saveDayAdjustment')
            ->assertHasNoErrors()
            ->assertSet('showAttendanceModal', false)
            ->assertSet('payrollRows.0.estado', 'Corregido')
            ->assertSet('payrollRows.0.comida', '$75.25')
            ->assertSet('payrollRows.0.bono', '$25.00')
            ->assertSet('payrollRows.0.total', '$950.25')
            ->assertSet('totalsFooter.comida', '$75.25')
            ->assertSet('totalsFooter.bonos', '$25.00')
            ->assertSet('totalsFooter.general', '$950.25')
            ->call('showHistorySection')
            ->assertSet('reportSection', 'history')
            ->assertSet('changeHistoryLoaded', true)
            ->assertSet('changeHistoryIsExample', false)
            ->assertSee('AUX UNO')
            ->assertSee('Se agregó la salida omitida por el dispositivo.')
            ->assertSee('09:00:00 · 13:00:00 · 14:00:00 · 18:30:15');

        // La tabla conserva el espejo crudo del biométrico; el ajuste se aplica
        // como una capa administrativa persistente sobre el informe.
        $this->assertSame(3, DB::table('control_de_horas')->where('employeeID', 'EMP-100')->where('authDate', '2026-08-07')->count());

        $settings = json_decode(Storage::disk('local')->get('checador_settings/EMP-100.json'), true);
        $override = $settings['day_overrides']['2026-08-07'];
        $this->assertEquals(100.0, $override['hourly_rate']);
        $this->assertArrayNotHasKey('daily_pay_amount', $override);
        $this->assertSame(75.25, $override['bonus_amount']);
        $this->assertEquals(25.0, $override['extra_bonus_amount']);
        $this->assertSame('Se agregó la salida omitida por el dispositivo.', $override['comment']);
        $this->assertSame(['09:00:00', '13:00:00', '14:00:00', '18:30:15'], $override['marks']);
        $this->assertCount(1, $override['history']);

        // Simula otra sincronización del reloj: aunque los datos crudos sigan
        // incompletos, al volver a abrir el informe se conserva la corrección.
        Livewire::actingAs($admin)->test(AttendanceManagement::class)
            ->set('userId', $aux->id)
            ->set('from', '2026-08-07')
            ->set('to', '2026-08-07')
            ->call('searchAttendance')
            ->assertSet('payrollRows.0.estado', 'Corregido')
            ->assertSet('payrollRows.0.neto', '08h 30m 15s')
            ->call('editRow', '2026-08-07')
            ->assertSet('modalBonusAmount', 75.25)
            ->assertSet('modalExtraBonusAmount', 25)
            ->assertSet('modalCalculatedTotal', 950.25)
            ->assertSet('modalMarks', ['09:00:00', '13:00:00', '14:00:00', '18:30:15']);
    }

    public function test_weekends_never_receive_meal_bonus_and_pay_is_calculated_from_hours(): void
    {
        Storage::fake('local');
        $adminRole = Role::create(['role' => 'Administrador']);
        $auxRole = Role::create(['role' => 'Auxiliar']);
        $admin = User::create([
            'name' => 'Admin', 'email' => 'admin-weekend@test.mx',
            'password' => Hash::make('secret'), 'role_id' => $adminRole->id,
        ]);
        $aux = User::create([
            'name' => 'Fin', 'last_name' => 'Semana', 'email' => 'weekend@test.mx',
            'password' => Hash::make('secret'), 'role_id' => $auxRole->id, 'employee_id' => 'EMP-WEEKEND',
        ]);

        foreach (['2026-08-08', '2026-08-09', '2026-08-10'] as $date) {
            foreach (['09:00:00', '13:00:00'] as $index => $time) {
                DB::table('control_de_horas')->insert([
                    'employeeID' => $aux->employee_id,
                    'personName' => 'Fin Semana',
                    'authDateTime' => $date.' '.$time,
                    'authDate' => $date,
                    'authTime' => $time,
                    'direction' => $index === 0 ? 'IN' : 'OUT',
                    'deviceName' => 'Prueba',
                ]);
            }
        }

        $component = Livewire::actingAs($admin)->test(AttendanceManagement::class)
            ->set('userId', $aux->id)
            ->set('from', '2026-08-08')
            ->set('to', '2026-08-10')
            ->call('searchAttendance');

        $rows = collect($component->get('payrollRows'))->keyBy('fecha');
        $this->assertSame('$0.00', $rows['2026-08-08']['comida']);
        $this->assertSame('$0.00', $rows['2026-08-09']['comida']);
        $this->assertSame('$50.00', $rows['2026-08-10']['comida']);
        $this->assertSame('$0.00', $rows['2026-08-08']['bono']);
        $this->assertSame('$0.00', $rows['2026-08-09']['bono']);
        $this->assertSame('$0.00', $rows['2026-08-10']['bono']);

        $component
            ->call('editRow', '2026-08-08')
            ->assertSet('selectedDateIsWeekend', true)
            ->set('modalHourlyRate', 125)
            ->set('modalBonusAmount', 99)
            ->set('modalExtraBonusAmount', 40)
            ->set('modalChangeComment', 'Ajuste de tarifa por hora del sábado.')
            ->call('saveDayAdjustment')
            ->assertHasNoErrors();

        $rows = collect($component->get('payrollRows'))->keyBy('fecha');
        $this->assertSame('$500.00', $rows['2026-08-08']['pago_horas']);
        $this->assertSame('$0.00', $rows['2026-08-08']['comida']);
        $this->assertSame('$40.00', $rows['2026-08-08']['bono']);
        $this->assertSame('$540.00', $rows['2026-08-08']['total']);

        $override = json_decode(Storage::disk('local')->get('checador_settings/EMP-WEEKEND.json'), true)['day_overrides']['2026-08-08'];
        $this->assertEquals(125.0, $override['hourly_rate']);
        $this->assertEquals(0.0, $override['bonus_amount']);
        $this->assertEquals(40.0, $override['extra_bonus_amount']);
        $this->assertArrayNotHasKey('daily_pay_amount', $override);
    }

    public function test_selection_loads_one_person_and_allows_switching_in_group_reports(): void
    {
        Storage::fake('local');
        $adminRole = Role::create(['role' => 'Administrador']);
        $auxRole = Role::create(['role' => 'Auxiliar']);
        $admin = User::create([
            'name' => 'Admin', 'email' => 'admin-reports@test.mx',
            'password' => Hash::make('secret'), 'role_id' => $adminRole->id,
        ]);
        $ana = User::create([
            'name' => 'Ana', 'last_name' => 'Uno', 'email' => 'ana-reports@test.mx',
            'password' => Hash::make('secret'), 'role_id' => $auxRole->id, 'employee_id' => 'EMP-R01',
        ]);
        $beto = User::create([
            'name' => 'Beto', 'last_name' => 'Dos', 'email' => 'beto-reports@test.mx',
            'password' => Hash::make('secret'), 'role_id' => $auxRole->id, 'employee_id' => 'EMP-R02',
        ]);

        foreach ([$ana, $beto] as $user) {
            $times = $user->is($ana)
                ? ['09:00:00', '12:00:00', '12:00:01', '15:00:01', '15:00:02', '18:00:02']
                : ['09:00:00', '18:00:00'];
            foreach ($times as $index => $time) {
                DB::table('control_de_horas')->insert([
                    'employeeID' => $user->employee_id,
                    'personName' => trim($user->name.' '.$user->last_name),
                    'authDateTime' => '2026-08-07 '.$time,
                    'authDate' => '2026-08-07',
                    'authTime' => $time,
                    'direction' => $index % 2 === 0 ? 'IN' : 'OUT',
                    'deviceName' => 'Prueba',
                ]);
            }
        }

        Livewire::actingAs($admin)->test(AttendanceManagement::class)
            ->set('from', '2026-08-07')
            ->set('to', '2026-08-07')
            ->set('selectedReportUserIds', [$ana->id])
            ->call('generateSelectionReport')
            ->assertSet('selectionReportIsCurrent', true)
            ->assertSet('reportSection', 'results')
            ->assertSet('activeReportUserId', $ana->id)
            ->assertSee('Jornadas del viernes 7 de agosto de 2026.')
            ->assertDontSee('marcas, tiempo y pago de cada día')
            ->assertSet('employeeId', 'EMP-R01')
            ->assertSet('selectedEmployeeName', 'ANA UNO')
            ->assertSet('payrollRows.0.neto', '09h 00m 00s')
            ->assertSeeHtml('<span class="attn-dg">1</span><span class="attn-dg">5</span>:<span class="attn-dg">0</span><span class="attn-dg">0</span>:<span class="attn-dg">0</span><span class="attn-dg">1</span>')
            ->assertSeeHtml('Marca 6<span class="sr-only"> (Salida)</span>')
            ->assertDontSeeHtml('Haz clic para editarla o eliminarla.')
            ->assertSeeHtml('class="attn-mark-more"')
            ->assertSee('Reporte individual')
            ->assertDontSee('Elige las fechas y genera los resultados.')
            ->call('showPreparationSection')
            ->assertSet('reportSection', 'prepare')
            ->assertSee('Elige las fechas y genera los resultados.')
            ->assertDontSee('Reporte individual')
            ->call('showResultsSection')
            ->assertSet('reportSection', 'results');

        $groupComponent = Livewire::actingAs($admin)->test(AttendanceManagement::class)
            ->set('from', '2026-08-07')
            ->set('to', '2026-08-07')
            ->set('selectedReportUserIds', [$ana->id, $beto->id])
            ->call('generateSelectionReport')
            ->assertSet('reportSection', 'results')
            ->assertSet('reportedUserIds', [$ana->id, $beto->id])
            ->assertSet('activeReportUserId', $ana->id)
            ->assertSeeHtml('class="attn-people"')
            ->assertSeeHtml('aria-label="Páginas de personas"')
            ->assertSeeHtml('x-ref="attendanceTableBody"')
            ->assertDontSeeHtml('h-[480px]')
            ->assertSeeHtml('class="attn-results-table attn-days-table"')
            ->assertSeeHtml('x-show="page === 0"')
            ->assertDontSeeHtml('aria-label="Páginas de jornadas"')
            ->assertDontSeeHtml('class="attn-row-actions"')
            ->assertSeeHtml('class="attn-mark-list"')
            ->assertDontSeeHtml('<th scope="col">Estado</th>')
            ->assertSeeHtml('<th scope="col" class="attn-num">Comida + bono</th>')
            ->assertSeeHtml('<th scope="col" class="attn-num">Tiempo neto (horas)</th>')
            ->assertDontSeeHtml('<th scope="col">Acciones</th>')
            ->assertSeeHtml("wire:click=\"editRow('2026-08-07')\"")
            ->assertSeeHtml("wire:click.stop=\"editRow('2026-08-07')\"")
            ->assertSeeHtml("wire:click.stop=\"deleteRow('2026-08-07')\"")
            ->assertSeeHtml('<th scope="col" class="">Fecha</th>')
            ->assertSeeHtml('<th scope="col" class="">Marcas / Chequeos</th>')
            ->assertSeeHtml('wire:key="report-person-'.$ana->id.'"')
            ->assertSeeHtml('wire:key="report-person-'.$beto->id.'"')
            ->assertDontSeeHtml('attn-pages-total')
            ->assertSeeHtml('aria-label="Páginas de personas"')
            ->assertDontSeeHtml('scaledHeight')
            ->assertDontSeeHtml('class="attn-legend')
            ->assertSeeHtmlInOrder(['Descargar informe', 'Reporte individual', 'Reporte grupal', 'Reporte general', 'Personas del informe', 'class="attn-people"', 'Informe de asistencia', 'class="attn-results-table attn-days-table"'])
            ->call('selectReportUser', $beto->id)
            ->assertSet('activeReportUserId', $beto->id)
            ->assertSet('employeeId', 'EMP-R02')
            ->assertSet('selectedEmployeeName', 'BETO DOS');

        $groupReport = app(\App\Services\TimeControl\AttendanceExportService::class)->selectionReport(
            'group',
            collect([$ana, $beto]),
            '2026-08-07',
            '2026-08-07',
            app(\App\Services\TimeControl\AttendanceService::class),
            app(\App\Services\TimeControl\AttendanceSettingsService::class),
        );
        $this->assertSame('ANA UNO, BETO DOS', $groupReport->meta['Selección']);
        $this->assertStringContainsString('ANA UNO', $groupReport->sections[0]->title);
        $this->assertSame('Fecha jornada', $groupReport->sections[0]->columns[0]);
        $this->assertSame('Total acumulado', $groupReport->sections[0]->rows[array_key_last($groupReport->sections[0]->rows)][0]);

        foreach (['group' => 'grupal', 'general' => 'general'] as $mode => $filenameMode) {
            $groupComponent
                ->call('exportSelectionReport', $mode)
                ->assertFileDownloaded("reloj-checador-{$filenameMode}_2026-08-07_2026-08-07.pdf");
        }
    }

    public function test_admin_can_change_only_the_related_employee_id_and_active_hours_are_synchronized(): void
    {
        Storage::fake('local');
        $adminRole = Role::create(['role' => 'Administrador']);
        $auxRole = Role::create(['role' => 'Auxiliar']);
        $admin = User::create([
            'name' => 'Admin', 'email' => 'admin-id@test.mx',
            'password' => Hash::make('secret'), 'role_id' => $adminRole->id,
        ]);
        $aux = User::create([
            'name' => 'Clara', 'last_name' => 'Ríos', 'email' => 'clara-id@test.mx',
            'password' => Hash::make('secret'), 'role_id' => $auxRole->id, 'employee_id' => 'EMP-OLD',
        ]);
        $hourlyPosition = JobPosition::create(['name' => 'Auxiliar sincronizado', 'payment_type' => JobPosition::PAYMENT_HOURLY]);
        $area = PhysicalArea::create(['name' => 'Operaciones sincronizadas']);
        UserOrganizationalProfile::create([
            'user_id' => $aux->id,
            'job_position_id' => $hourlyPosition->id,
            'physical_area_id' => $area->id,
            'hourly_rate' => 25,
            'food_allowance' => 50,
            'valid_from' => now()->toDateString(),
            'is_active' => true,
        ]);
        $other = User::create([
            'name' => 'Mario', 'last_name' => 'Luna', 'email' => 'mario-id@test.mx',
            'password' => Hash::make('secret'), 'role_id' => $auxRole->id, 'employee_id' => 'EMP-TAKEN',
        ]);

        foreach (['10:00:00', '12:00:00'] as $index => $time) {
            DB::table('control_de_horas')->insert([
                'employeeID' => 'EMP-NEW',
                'personName' => 'Clara Ríos',
                'authDateTime' => '2026-08-07 '.$time,
                'authDate' => '2026-08-07',
                'authTime' => $time,
                'direction' => $index === 0 ? 'IN' : 'OUT',
                'deviceName' => 'Prueba',
            ]);
        }
        DB::table('control_de_horas')->insert([
            'employeeID' => 'EMP-TAKEN', 'personName' => 'Mario Luna',
            'authDateTime' => '2026-08-07 09:00:00', 'authDate' => '2026-08-07',
            'authTime' => '09:00:00', 'direction' => 'IN', 'deviceName' => 'Prueba',
        ]);

        $component = Livewire::actingAs($admin)->test(AttendanceManagement::class)
            ->set('from', '2026-08-07')
            ->set('to', '2026-08-07')
            ->set('selectedReportUserIds', [$aux->id])
            ->call('generateSelectionReport')
            ->call('openEmployeeIdModal', $aux->id)
            ->assertSet('showEmployeeIdModal', true)
            ->assertSet('editingEmployeeId', 'EMP-OLD')
            ->call('loadEmployeeIdSuggestions')
            ->assertViewHas('employeeIdSuggestions', fn ($suggestions) => $suggestions->pluck('employeeID')->contains('EMP-NEW')
                && $suggestions->pluck('employeeID')->contains('EMP-TAKEN'))
            ->set('editingEmployeeId', 'EMP-NOT-REGISTERED')
            ->call('saveEmployeeId')
            ->assertHasErrors(['editingEmployeeId' => 'exists'])
            ->set('editingEmployeeId', 'EMP-TAKEN')
            ->set('editingHourlyRate', 37.50)
            ->set('editingFoodAllowance', 62.25)
            ->call('saveEmployeeId')
            ->assertHasNoErrors()
            ->assertSet('showEmployeeIdModal', false);

        $this->assertSame('EMP-TAKEN', $aux->fresh()->employee_id);
        $this->assertSame('EMP-TAKEN', $other->fresh()->employee_id);

        $component
            ->call('openEmployeeIdModal', $aux->id)
            ->set('editingEmployeeId', 'EMP-NEW')
            ->set('editingHourlyRate', 37.50)
            ->set('editingFoodAllowance', 62.25)
            ->call('saveEmployeeId')
            ->assertHasNoErrors()
            ->assertSet('showEmployeeIdModal', false)
            ->assertSet('employeeId', 'EMP-NEW')
            ->assertSet('payrollRows.0.neto', '02h 00m 00s');

        $aux->refresh();
        $this->assertSame('EMP-NEW', $aux->employee_id);
        $this->assertSame('37.50', $aux->activeOrganizationalProfile->hourly_rate);
        $this->assertSame('62.25', $aux->activeOrganizationalProfile->food_allowance);
        $settings = json_decode(Storage::disk('local')->get('checador_settings/EMP-NEW.json'), true);
        $this->assertEquals(37.50, $settings['hourly_rate']);
        $this->assertEquals(62.25, $settings['bonus_amount']);
        $this->assertSame('CLARA', $aux->name);
        $this->assertSame('RÍOS', $aux->last_name);
        $this->assertSame('clara-id@test.mx', $aux->email);
        $this->assertSame($auxRole->id, $aux->role_id);
        $this->assertSame('EMP-TAKEN', $other->fresh()->employee_id);
        $this->assertSame(2, DB::table('control_de_horas')->where('employeeID', 'EMP-NEW')->count());
    }
}
