<?php

namespace Tests\Feature;

use App\Livewire\TimeControl\Admin\InformeGeneralHoras;
use App\Livewire\TimeControl\MyProductivity;
use App\Models\Customer;
use App\Models\JobPosition;
use App\Models\PhysicalArea;
use App\Models\Role;
use App\Models\Service;
use App\Models\SubService;
use App\Models\TimeEntry;
use App\Models\User;
use App\Models\UserOrganizationalProfile;
use App\Services\Reports\ReportExportManager;
use App\Services\TimeControl\TimeReportService;
use App\Services\TimeControl\TimerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\TestCase;

class TimeReportExportTest extends TestCase
{
    use RefreshDatabase;

    /** @return array{aux: User, admin: User, customer: Customer, sub: SubService} */
    private function seedWithEntry(): array
    {
        $adminRole = Role::create(['role' => 'Administrador']);
        $auxRole = Role::create(['role' => 'Auxiliar']);
        $position = JobPosition::create(['name' => 'Auxiliar de Nómina']);
        $area = PhysicalArea::create(['name' => 'Contabilidad']);

        $aux = User::create([
            'name' => 'Aux', 'last_name' => 'Uno', 'email' => 'aux@test.mx',
            'password' => Hash::make('secret'), 'role_id' => $auxRole->id,
        ]);
        UserOrganizationalProfile::create([
            'user_id' => $aux->id, 'job_position_id' => $position->id,
            'physical_area_id' => $area->id, 'valid_from' => now()->toDateString(),
            'is_active' => true,
        ]);

        $admin = User::create([
            'name' => 'Admin', 'last_name' => 'Root', 'email' => 'admin@test.mx',
            'password' => Hash::make('secret'), 'role_id' => $adminRole->id,
        ]);

        $customer = Customer::create(['name' => 'Cliente A', 'rfc' => 'XAXX010101000', 'created_by' => $aux->id]);
        $service = Service::create(['service' => 'Fiscal']);
        $sub = new SubService(['sub_service' => 'Cálculo de impuestos', 'service_id' => $service->id]);
        $sub->unique_key = 'CALC-IMP';
        $sub->save();

        // Una actividad de 1h registrada hoy.
        $timer = app(TimerService::class);
        Carbon::setTestNow(now()->startOfDay()->addHours(9));
        $entry = $timer->start($aux, $customer->id, $sub->id);
        Carbon::setTestNow(now()->addHour());
        $timer->finish($entry);
        Carbon::setTestNow();

        return compact('aux', 'admin', 'customer', 'sub');
    }

    public function test_my_productivity_defaults_to_the_last_fifteen_days(): void
    {
        ['aux' => $aux] = $this->seedWithEntry();
        $today = now()->toDateString();
        $start = now()->subDays(14)->toDateString();

        Livewire::actingAs($aux)->test(MyProductivity::class)
            ->assertSet('from', $start)
            ->assertSet('to', $today)
            ->assertSet('detailFrom', $start)
            ->assertSet('detailTo', $today);
    }

    public function test_admin_dashboard_preloads_a_collaborator_and_the_last_fifteen_days(): void
    {
        ['admin' => $admin, 'aux' => $aux] = $this->seedWithEntry();

        Livewire::actingAs($admin)->test(InformeGeneralHoras::class)
            ->assertSet('from', now()->subDays(15)->toDateString())
            ->assertSet('to', now()->toDateString())
            ->assertSet('reportSection', 'prepare')
            ->assertSet('selectedCollaboratorIds', [$aux->id])
            ->assertSet('reportedCollaboratorIds', [$aux->id])
            ->assertSet('showResultExamples', true)
            ->assertSet('groupReportIsCurrent', true)
            ->assertSee('Cronómetro')
            ->assertDontSee('Supervisión de Horas')
            ->assertSeeInOrder(['Preparar informe', 'Ver resultados', 'Actividades en línea', 'Historial de cambios'])
            ->assertSeeInOrder(['Periodo', 'Desde', 'Hasta', 'Generar informe', 'Último reporte'])
            ->assertSee('Buscar persona, ID o área...')
            ->assertSee('data-attendance-admin', false)
            ->assertSee('Descargar guía PDF');
    }

    public function test_cronometro_opens_each_tab_and_warns_when_nobody_is_selected(): void
    {
        ['admin' => $admin, 'aux' => $aux] = $this->seedWithEntry();

        Livewire::actingAs($admin)->test(InformeGeneralHoras::class)
            ->call('showResultsSection', [])
            ->assertSet('reportSection', 'prepare')
            ->assertHasErrors('selectedCollaboratorIds')
            ->assertSee('Selecciona al menos un colaborador para generar el informe.')
            ->call('showResultsSection', [$aux->id])
            ->assertSet('reportSection', 'results')
            ->assertHasNoErrors()
            ->call('showOnlineSection')
            ->assertSet('reportSection', 'online')
            ->assertSeeLivewire(\App\Livewire\TimeControl\Admin\ActiveTimers::class)
            ->call('showHistorySection')
            ->assertSeeHtml('perPage: 5')
            ->assertSeeHtml('class="attn-history-totals"')
            ->assertSet('reportSection', 'history')
            ->assertSet('changeHistoryIsExample', true)
            ->assertSee('Vista de ejemplo.')
            ->assertSee('Historial filtrado')
            ->call('exportFilteredChangeHistory', [0, 2])
            ->assertFileDownloaded('historial-cronometro_'.now('America/Mexico_City')->toDateString().'.pdf');

        $this->actingAs($admin)->get(route('time.admin.online'))
            ->assertRedirect(route('time.admin.dashboard', ['section' => 'online']));
    }

    public function test_a_schedule_correction_appears_in_the_change_history(): void
    {
        ['admin' => $admin, 'aux' => $aux] = $this->seedWithEntry();
        Carbon::setTestNow(now()->startOfDay()->addHours(18));
        $today = now()->toDateString();
        $entry = TimeEntry::with('intervals')->where('user_id', $aux->id)->firstOrFail();
        $end = $entry->intervals->first()->ended_at->copy()->addMinutes(5)->format('H:i:s');

        Livewire::actingAs($admin)->test(InformeGeneralHoras::class)
            ->call('generateGroupReport', [$aux->id], $today, $today)
            ->call('openActivityEditModal', $entry->id)
            ->set('activityIntervals.0.end', $end)
            ->set('activityCorrectionComment', 'Olvidó detener el cronómetro.')
            ->call('saveActivityTimes')
            ->assertHasNoErrors()
            ->call('showHistorySection')
            ->assertSet('changeHistoryIsExample', false)
            ->assertSet('changeHistory.0.comment', 'Olvidó detener el cronómetro.')
            ->assertSet('changeHistory.0.kinds', ['end'])
            ->assertSet('changeHistory.0.duration_after', '01:05:00')
            ->assertSee('Olvidó detener el cronómetro.')
            ->assertSee('Modificado por:')
            ->call('exportChangeHistory', 'u'.$aux->id)
            ->assertFileDownloaded('historial-cronometro_'.now('America/Mexico_City')->toDateString().'.pdf');
    }

    public function test_admin_results_show_accounting_examples_until_a_real_report_is_generated(): void
    {
        ['admin' => $admin] = $this->seedWithEntry();
        TimeEntry::query()->delete();

        Livewire::actingAs($admin)->test(InformeGeneralHoras::class)
            ->call('showResultsSection')
            ->assertDontSee('Vista de ejemplo · Contabilidad')
            ->assertSee('Conciliación bancaria')
            ->assertSee('Registro de pólizas')
            ->assertSee('Cierre contable mensual')
            ->assertSee('6 actividades')
            ->assertSee('Total')
            ->assertSee('Vista de ejemplo.')
            ->call('generateGroupReport')
            ->assertSet('showResultExamples', false)
            ->assertDontSee('Vista de ejemplo · Contabilidad');
    }

    public function test_user_report_matches_screen_total(): void
    {
        ['aux' => $aux] = $this->seedWithEntry();
        $today = now()->toDateString();

        $report = app(TimeReportService::class)->userReport($aux, $today, $today);

        $this->assertSame('01:00:00', $report->meta['Horas efectivas en el periodo']);
        $this->assertSame('Mi productividad', $report->title);
    }

    public function test_my_productivity_shows_example_rows_when_the_period_has_no_activity(): void
    {
        ['aux' => $aux] = $this->seedWithEntry();

        Livewire::actingAs($aux)->test(MyProductivity::class)
            ->set('from', '2000-01-01')
            ->set('to', '2000-01-01')
            ->assertSee('Cliente de ejemplo')
            ->assertSee('Actividad de ejemplo');
    }

    public function test_the_activity_detail_has_its_own_period_guide_and_pdf(): void
    {
        ['aux' => $aux] = $this->seedWithEntry();
        $today = now()->toDateString();

        Livewire::actingAs($aux)->test(MyProductivity::class)
            ->assertSet('detailFrom', now()->subDays(14)->toDateString())
            ->assertSet('detailTo', $today)
            ->set('detailFrom', '2000-01-01')
            ->set('detailTo', '2000-01-01')
            ->assertSet('from', now()->subDays(14)->toDateString())
            ->assertSet('to', $today)
            ->assertSeeHtml(route('section.guide', 'productividad-detalle'))
            ->assertSeeHtml('id="prod-d-consult"')
            ->call('exportDetail', 'pdf')
            ->assertFileDownloaded('mi-productividad_2000-01-01_2000-01-01.pdf');

        $this->actingAs($aux)
            ->get(route('section.guide', 'productividad-detalle'))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_my_productivity_offers_its_pdf_guide_and_quick_tour(): void
    {
        ['aux' => $aux] = $this->seedWithEntry();

        Livewire::actingAs($aux)->test(MyProductivity::class)
            ->assertSee('Tutorial rápido')
            ->assertSee('Descargar guía PDF')
            ->assertSeeHtml(route('section.guide', 'productividad'))
            ->assertSeeHtml('id="prod-tour-export"');

        $this->actingAs($aux)
            ->get(route('section.guide', 'productividad'))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_user_can_download_only_the_pdf_report(): void
    {
        ['aux' => $aux] = $this->seedWithEntry();
        $today = now()->toDateString();

        Livewire::actingAs($aux)->test(MyProductivity::class)
            ->assertSee('Descargar reporte PDF')
            ->assertDontSee('>CSV<', false)
            ->assertDontSee('>TXT<', false)
            ->set('from', $today)
            ->set('to', $today)
            ->call('export', 'pdf')
            ->assertFileDownloaded("mi-productividad_{$today}_{$today}.pdf");

        foreach (['csv', 'txt'] as $format) {
            Livewire::actingAs($aux)->test(MyProductivity::class)
                ->call('export', $format)
                ->assertNotFound();
        }
    }

    public function test_admin_export_respects_selected_user(): void
    {
        ['admin' => $admin, 'aux' => $aux] = $this->seedWithEntry();
        $today = now()->toDateString();

        Livewire::actingAs($admin)->test(InformeGeneralHoras::class)
            ->set('userId', $aux->id)
            ->set('from', $today)
            ->set('to', $today)
            ->call('export', 'csv')
            ->assertFileDownloaded("supervision-horas_usuario-{$aux->id}_{$today}_{$today}.csv");
    }

    public function test_admin_can_export_a_selected_group_report(): void
    {
        ['admin' => $admin, 'aux' => $aux] = $this->seedWithEntry();
        $today = now()->toDateString();

        $report = app(TimeReportService::class)->groupReport(collect([$aux]), $today, $today);
        $this->assertSame('Informe general de horas', $report->title);
        $this->assertSame('01:00:00', $report->meta['Horas efectivas totales']);
        $this->assertSame('Detalle de actividades por colaborador y día', collect($report->sections)->last()->title);

        Livewire::actingAs($admin)->test(InformeGeneralHoras::class)
            ->call('selectCollaboratorsByArea', (string) $aux->activeOrganizationalProfile->physical_area_id)
            ->assertSet('selectedCollaboratorIds', [$aux->id])
            ->call('selectCollaboratorsByPosition', (string) $aux->activeOrganizationalProfile->job_position_id)
            ->call('selectCollaboratorsBySuperior', '0');

        Livewire::actingAs($admin)->test(InformeGeneralHoras::class)
            ->set('selectedCollaboratorIds', [$aux->id])
            ->set('from', $today)
            ->set('to', $today)
            ->call('generateGroupReport')
            ->call('exportGroup', 'csv')
            ->assertFileDownloaded("informe-general-horas_{$today}_{$today}.csv");
    }

    public function test_admin_can_edit_activity_times_from_general_report_with_recalculation_and_audit(): void
    {
        ['admin' => $admin, 'aux' => $aux] = $this->seedWithEntry();
        Carbon::setTestNow(now()->startOfDay()->addHours(18));
        $today = now()->toDateString();
        $entry = TimeEntry::with('intervals')->where('user_id', $aux->id)->firstOrFail();
        $editedStart = $entry->intervals->first()->started_at->copy()->subSeconds(30)->format('H:i:s');
        $editedEnd = $entry->intervals->first()->ended_at->copy()->addSeconds(45)->format('H:i:s');
        $correctionReason = 'Corrección validada con precisión de segundos.';

        Livewire::actingAs($admin)->test(InformeGeneralHoras::class)
            ->set('selectedCollaboratorIds', [$aux->id])
            ->set('from', $today)
            ->set('to', $today)
            ->call('generateGroupReport')
            ->call('openActivityEditModal', $entry->id)
            ->assertSet('showActivityEditModal', true)
            ->set('activityIntervals.0.start', $editedStart)
            ->set('activityIntervals.0.end', $editedEnd)
            ->call('saveActivityTimes')
            ->assertHasErrors(['activityCorrectionComment' => 'required'])
            ->set('activityCorrectionComment', $correctionReason)
            ->call('saveActivityTimes')
            ->assertHasNoErrors()
            ->assertSet('showActivityEditModal', false);

        $entry->refresh()->load('intervals', 'audits');

        $this->assertSame(3675, $entry->total_duration_seconds);
        $this->assertSame($editedStart, $entry->intervals->first()->started_at->format('H:i:s'));
        $this->assertSame($editedEnd, $entry->intervals->first()->ended_at->format('H:i:s'));
        $this->assertCount(1, $entry->audits);
        $this->assertSame($admin->id, $entry->audits->first()->admin_id);
        $this->assertSame($correctionReason, $entry->audits->first()->reason);
    }

    public function test_person_panel_lists_and_edits_activities_without_marking_or_generating_a_report(): void
    {
        ['admin' => $admin, 'aux' => $aux] = $this->seedWithEntry();
        Carbon::setTestNow(now()->startOfDay()->addHours(18));
        $today = now()->toDateString();
        $entry = TimeEntry::with('intervals')->where('user_id', $aux->id)->firstOrFail();
        $editedEnd = $entry->intervals->first()->ended_at->copy()->addMinute()->format('H:i:s');

        Livewire::actingAs($admin)->test(InformeGeneralHoras::class)
            ->call('clearGroupSelection')
            ->set('from', $today)
            ->set('to', now()->subDay()->toDateString())
            ->call('openPersonPanel', $aux->id)
            ->assertHasErrors(['to'])
            ->assertSet('panelUserId', null)
            ->set('to', $today)
            ->call('openPersonPanel', $aux->id)
            ->assertHasNoErrors()
            ->assertSet('panelUserId', $aux->id)
            ->assertSet('selectedCollaboratorIds', [])
            ->assertSet('reportSection', 'prepare')
            ->call('openActivityEditModal', $entry->id)
            ->assertSet('showActivityEditModal', true)
            ->set('activityIntervals.0.end', $editedEnd)
            ->set('activityCorrectionComment', 'Corrección desde el panel de la persona.')
            ->call('saveActivityTimes')
            ->assertHasNoErrors()
            ->assertSet('showActivityEditModal', false)
            ->assertSet('panelUserId', $aux->id)
            ->call('closePersonPanel')
            ->assertSet('panelUserId', null);

        $this->assertCount(1, $entry->refresh()->audits);
    }

    public function test_going_to_another_tab_and_back_keeps_the_whole_edit_form_of_the_activity(): void
    {
        ['admin' => $admin, 'aux' => $aux] = $this->seedWithEntry();
        Carbon::setTestNow(now()->startOfDay()->addHours(18));
        $entry = TimeEntry::with('intervals')->where('user_id', $aux->id)->firstOrFail();
        $editedEnd = $entry->intervals->first()->ended_at->copy()->addMinute()->format('H:i:s');

        Livewire::actingAs($admin)->test(InformeGeneralHoras::class)
            ->call('openPersonPanel', $aux->id)
            ->call('openActivityEditModal', $entry->id)
            ->set('activityIntervals.0.end', $editedEnd)
            ->call('showPanelTab', 'add')
            ->assertSet('panelEntryId', $entry->id)
            ->call('showPanelTab', 'edit')
            ->assertSet('showActivityEditModal', true)
            ->assertSet('activityIntervals.0.end', $editedEnd)
            // Si el panel venía de otra pestaña con la actividad elegida, «Editar» abre todos sus datos
            ->call('openActivityDelete', $entry->id)
            ->assertSet('showActivityEditModal', false)
            ->call('showPanelTab', 'edit')
            ->assertSet('showActivityEditModal', true)
            ->assertSet('editingActivityId', $entry->id)
            ->assertSee('Editar actividad')
            // «Ver todas las actividades» suelta la elegida y «Editar» vuelve a la lista
            ->call('showPanelTab', 'delete')
            ->call('showAllActivities')
            ->call('showPanelTab', 'edit')
            ->assertSet('showActivityEditModal', false);

        $this->assertCount(0, $entry->refresh()->audits);
    }

    public function test_the_panel_shows_only_the_latest_interval_until_the_others_are_asked_for(): void
    {
        ['admin' => $admin, 'aux' => $aux] = $this->seedWithEntry();
        Carbon::setTestNow(now()->startOfDay()->addHours(18));
        $entry = TimeEntry::with('intervals')->where('user_id', $aux->id)->firstOrFail();
        $first = $entry->intervals->first();
        $entry->intervals()->create([
            'started_at' => $first->ended_at->copy()->addMinutes(10),
            'ended_at' => $first->ended_at->copy()->addMinutes(20),
            'duration_seconds' => 600,
        ]);

        Livewire::actingAs($admin)->test(InformeGeneralHoras::class)
            ->call('openPersonPanel', $aux->id)
            ->call('openActivityEditModal', $entry->id)
            ->assertSeeHtml('id="activity-start-1"')
            ->assertDontSeeHtml('id="activity-start-0"')
            ->assertSee('Ver el intervalo anterior')
            ->toggle('showAllIntervals')
            ->assertSeeHtml('id="activity-start-0"')
            ->toggle('showAllIntervals')
            // Un error en un intervalo escondido lo deja a la vista
            ->set('activityIntervals.0.start', '')
            ->set('activityCorrectionComment', 'Revisión de un intervalo anterior.')
            ->call('saveActivityTimes')
            ->assertHasErrors(['activityIntervals.0.start'])
            ->assertSeeHtml('id="activity-start-0"')
            ->call('showPanelTab', 'delete')
            ->assertSeeHtml('id="crono-chosen-start-1"')
            ->assertDontSeeHtml('id="crono-chosen-start-0"');
    }

    public function test_person_panel_adds_and_deletes_activities_and_keeps_their_history(): void
    {
        ['admin' => $admin, 'aux' => $aux] = $this->seedWithEntry();
        $existing = TimeEntry::where('user_id', $aux->id)->firstOrFail();
        $day = now()->subDays(2)->toDateString();
        $profile = $aux->activeOrganizationalProfile()->first();

        $panel = Livewire::actingAs($admin)->test(InformeGeneralHoras::class)
            ->call('openPersonPanel', $aux->id)
            ->call('showPanelTab', 'add')
            ->call('submitPanel')
            ->assertHasErrors(['addCustomerId', 'addSubServiceId', 'addIntervals.0.start', 'addIntervals.0.end', 'addReason'])
            ->set('addDate', $day)
            ->set('addCustomerId', $existing->customer_id)
            ->set('addSubServiceId', $existing->sub_service_id)
            ->set('addIntervals.0.start', '10:00')
            ->set('addIntervals.0.end', '09:00')
            ->set('addReason', 'Actividad que no se registró.')
            ->call('submitPanel')
            ->assertHasErrors(['addIntervals.0.end']);

        if (! $profile) {
            // Sin puesto ni área no se puede agregar: el aviso lo dice en lugar de fallar en silencio
            $panel->set('addIntervals.0.end', '11:00')->call('submitPanel')->assertHasErrors(['addActivity']);
            \App\Models\UserOrganizationalProfile::create([
                'user_id' => $aux->id,
                'job_position_id' => $existing->job_position_id_snapshot,
                'physical_area_id' => $existing->physical_area_id_snapshot,
                'is_active' => true,
            ]);
        }

        $panel->set('addIntervals.0.end', '11:30')
            ->call('submitPanel')
            ->assertHasNoErrors()
            ->assertSet('panelTab', 'edit');

        $added = TimeEntry::where('user_id', $aux->id)->whereDate('entry_date', $day)->firstOrFail();
        $this->assertSame(5400, $added->total_duration_seconds);

        $panel->call('showPanelTab', 'add')
            ->set('addDate', $day)
            ->set('addCustomerId', $existing->customer_id)
            ->set('addSubServiceId', $existing->sub_service_id)
            ->set('addIntervals.0.start', '11:00')
            ->set('addIntervals.0.end', '12:00')
            ->set('addReason', 'Horario encimado.')
            ->call('submitPanel')
            ->assertHasErrors(['addIntervals.0.start', 'addSubServiceId'])
            ->call('showPanelTab', 'delete')
            ->call('submitPanel')
            ->assertHasErrors(['deleteActivityIds', 'deleteReason'])
            ->set('deleteActivityIds', [(string) $added->id])
            ->set('deleteReason', 'Se capturó por error.')
            ->call('submitPanel')
            ->assertHasNoErrors()
            ->call('closePersonPanel')
            ->call('showHistorySection')
            ->assertSee('No existía')
            ->assertSee('Eliminada');

        $this->assertNull(TimeEntry::find($added->id));
        $this->assertSame(2, TimeEntry::withTrashed()->findOrFail($added->id)->audits()->count());
    }

    public function test_the_whole_activity_can_be_corrected_without_clashing_with_others(): void
    {
        ['admin' => $admin, 'aux' => $aux] = $this->seedWithEntry();
        Carbon::setTestNow(now()->startOfDay()->addHours(18));
        $today = now()->toDateString();
        $entry = TimeEntry::with('intervals')->where('user_id', $aux->id)->firstOrFail(); // una hora
        $begin = $entry->intervals->first()->started_at;
        $at = fn (int $minutes): string => $begin->copy()->addMinutes($minutes)->format('H:i:s');
        $other = Customer::create(['name' => 'Cliente B', 'rfc' => 'XBXX010101000', 'created_by' => $aux->id]);
        $second = TimeEntry::create(array_merge($entry->only(['user_id', 'sub_service_id', 'role_id_snapshot', 'job_position_id_snapshot', 'physical_area_id_snapshot']), [
            'customer_id' => $other->id, 'entry_date' => $today, 'status' => TimeEntry::STATUS_FINISHED, 'total_duration_seconds' => 3600,
        ]));
        $second->intervals()->create(['started_at' => $today.' 13:00:00', 'ended_at' => $today.' 14:00:00']);

        $panel = Livewire::actingAs($admin)->test(InformeGeneralHoras::class)
            ->call('openPersonPanel', $aux->id)
            ->call('openActivityEditModal', $entry->id)
            ->assertSee('Agregar intervalo')
            ->set('activityCorrectionComment', 'Revisión completa de la actividad.')
            ->call('saveActivityTimes')
            ->assertHasErrors(['activityIntervals'])
            // Misma actividad y cliente que la otra del día: no se permite duplicarla
            ->set('editCustomerId', $other->id)
            ->call('saveActivityTimes')
            ->assertHasErrors(['editSubServiceId'])
            ->set('editCustomerId', $entry->customer_id)
            // Un intervalo nuevo que se encima con la otra actividad, y otro con el propio
            ->call('addActivityInterval')
            ->set('activityIntervals.1.start', '13:30')
            ->set('activityIntervals.1.end', '15:00')
            ->call('saveActivityTimes')
            ->assertHasErrors(['activityIntervals.1.start'])
            ->set('activityIntervals.1.start', $at(30))
            ->set('activityIntervals.1.end', $at(120))
            ->call('saveActivityTimes')
            ->assertHasErrors(['activityIntervals.1.start'])
            ->set('activityIntervals.1.start', $at(120))
            ->set('activityIntervals.1.end', $at(180))
            ->call('saveActivityTimes')
            ->assertHasNoErrors();

        $this->assertSame(7200, $entry->refresh()->total_duration_seconds);
        $this->assertSame(2, $entry->intervals()->count());

        // Quitar el primer intervalo, cambiar de cliente y mover a otro día
        $third = Customer::create(['name' => 'Cliente C', 'rfc' => 'XCXX010101000', 'created_by' => $aux->id]);
        $yesterday = now()->subDay()->toDateString();

        $panel->call('openActivityEditModal', $entry->id)
            ->call('removeActivityInterval', 0)
            ->set('editCustomerId', $third->id)
            ->set('editDate', $yesterday)
            ->set('activityCorrectionComment', 'Era de otro cliente y de ayer.')
            ->call('saveActivityTimes')
            ->assertHasNoErrors()
            ->call('showHistorySection')
            ->assertSet('changeHistory.0.kinds', ['start', 'end', 'detail'])
            ->assertSet('changeHistory.0.details.0', 'Cliente anterior: Cliente A');

        $entry->refresh()->load('intervals');
        $this->assertSame($third->id, $entry->customer_id);
        $this->assertSame($yesterday, $entry->entry_date->toDateString());
        $this->assertSame(3600, $entry->total_duration_seconds);
        $this->assertSame($yesterday.' '.$at(120), $entry->intervals->sole()->started_at->format('Y-m-d H:i:s'));

        // Un intervalo de otra actividad no se puede colar en la petición
        $panel->call('openActivityEditModal', $entry->id)
            ->set('activityIntervals.0.id', $second->intervals()->value('id'))
            ->set('activityCorrectionComment', 'Petición alterada.')
            ->call('saveActivityTimes')
            ->assertStatus(422);

        // Agregar con dos intervalos
        $day = now()->subDays(3)->toDateString();
        Livewire::actingAs($admin)->test(InformeGeneralHoras::class)
            ->call('openPersonAdd', $aux->id)
            ->set('addDate', $day)
            ->set('addCustomerId', $third->id)
            ->set('addSubServiceId', $entry->sub_service_id)
            ->set('addIntervals.0.start', '09:00')
            ->set('addIntervals.0.end', '10:00')
            ->call('addNewInterval')
            ->set('addIntervals.1.start', '09:30')
            ->set('addIntervals.1.end', '11:00')
            ->set('addReason', 'No se registró.')
            ->call('submitPanel')
            ->assertHasErrors(['addIntervals.1.start'])
            ->set('addIntervals.1.start', '10:30')
            ->call('submitPanel')
            ->assertHasNoErrors();

        $added = TimeEntry::where('user_id', $aux->id)->whereDate('entry_date', $day)->sole();
        $this->assertSame(5400, $added->total_duration_seconds);
        $this->assertSame(2, $added->intervals()->count());

        Carbon::setTestNow();
    }

    public function test_results_actions_open_the_panel_ready_to_delete_or_add(): void
    {
        ['admin' => $admin, 'aux' => $aux] = $this->seedWithEntry();
        $today = now()->toDateString();
        $entry = TimeEntry::where('user_id', $aux->id)->firstOrFail();

        Livewire::actingAs($admin)->test(InformeGeneralHoras::class)
            ->set('selectedCollaboratorIds', [$aux->id])
            ->set('from', $today)
            ->set('to', $today)
            ->call('generateGroupReport')
            ->assertSee('Agregar actividad')
            ->assertSee('Acciones')
            ->assertDontSee('window.print()', false)
            ->assertDontSee('Tiempo efectivo:')
            ->assertSee('1 intervalo')
            ->assertSee('1 cliente')
            ->call('openActivityEditModal', $entry->id)
            ->assertSet('panelEntryId', $entry->id)
            ->call('showPanelTab', 'delete')
            ->assertSet('deleteActivityIds', [(string) $entry->id])
            ->assertSee('Vas a eliminar solo esta actividad.')
            ->assertSee('Eliminar actividad')
            ->assertSeeHtml('id="crono-chosen-start-0"')
            ->assertDontSeeHtml('wire:model="deleteActivityIds"')
            ->call('showAllActivities')
            ->assertSet('panelEntryId', null)
            ->assertSet('deleteActivityIds', [])
            ->call('closePersonPanel')
            ->call('openActivityDelete', $entry->id)
            ->assertSet('panelEntryId', $entry->id)
            ->assertSet('panelUserId', $aux->id)
            ->assertSet('panelTab', 'delete')
            ->assertSet('deleteActivityIds', [(string) $entry->id])
            ->call('closePersonPanel')
            ->call('openPersonAdd', $aux->id)
            ->assertSet('panelTab', 'add')
            ->assertSet('addDate', $today);

        // Abrir el panel no elimina nada: falta el motivo y confirmar
        $this->assertNotNull(TimeEntry::find($entry->id));
    }

    public function test_general_report_displays_all_activity_intervals_and_the_effective_daily_total(): void
    {
        ['admin' => $admin, 'aux' => $aux] = $this->seedWithEntry();
        $today = now()->toDateString();
        $entry = TimeEntry::with('intervals')->where('user_id', $aux->id)->firstOrFail();
        $firstInterval = $entry->intervals->first();
        $secondStart = $firstInterval->ended_at->copy()->addMinutes(15);
        $secondEnd = $secondStart->copy()->addMinutes(30);

        $entry->intervals()->create([
            'started_at' => $secondStart,
            'ended_at' => $secondEnd,
        ]);
        $entry->update(['total_duration_seconds' => 5400]);

        $data = app(TimeReportService::class)->adminSupervisionForUsers(
            [$aux->id],
            $today,
            $today,
            collect([$aux]),
        );
        $detail = app(TimeReportService::class)->activityDetailByDay($data['entries'], true, true);

        $this->assertSame(['Colaborador', 'Intervalos', 'Actividad', 'Cliente', 'Tiempo efectivo', 'Puesto profesional', 'Área física', 'Observaciones'], $detail['columns']);
        $this->assertSame('01h 30m 00s', $detail['groups'][0]['total_effective']);
        $this->assertStringContainsString(
            $secondStart->format('H:i:s').' – '.$secondEnd->format('H:i:s'),
            $detail['groups'][0]['rows'][0][1],
        );

        Livewire::actingAs($admin)->test(InformeGeneralHoras::class)
            ->set('selectedCollaboratorIds', [$aux->id])
            ->set('from', $today)
            ->set('to', $today)
            ->call('generateGroupReport')
            ->assertSee('Intervalos')
            ->assertSee('Tiempo efectivo')
            ->assertViewHas('activeResultData', fn (array $data): bool => $data['total'] === 5400);
    }

    public function test_user_report_includes_activity_detail_by_day(): void
    {
        ['aux' => $aux] = $this->seedWithEntry();
        $today = now()->toDateString();

        $report = app(TimeReportService::class)->userReport($aux, $today, $today);
        $detailSection = collect($report->sections)->last();

        $this->assertSame('Detalle de actividades por día', $detailSection->title);
        $this->assertNotNull($detailSection->dayGroups);
        $this->assertCount(1, $detailSection->dayGroups);
        $this->assertSame(now()->format('d/m/Y'), $detailSection->dayGroups[0]['date']);
        $this->assertCount(1, $detailSection->dayGroups[0]['rows']);
        $this->assertSame('01:00:00', $detailSection->dayGroups[0]['rows'][0][4]);
    }

    public function test_admin_can_export_the_three_group_pdf_modes(): void
    {
        ['admin' => $admin, 'aux' => $aux] = $this->seedWithEntry();
        $today = now()->toDateString();

        $batch = app(TimeReportService::class)->individualReportsBatch(collect([$aux]), $today, $today);
        $this->assertSame('Reportes individuales agrupados', $batch->title);
        $this->assertStringContainsString('Reporte individual:', $batch->sections[0]->title);

        $component = Livewire::actingAs($admin)->test(InformeGeneralHoras::class)
            ->set('selectedCollaboratorIds', [$aux->id])
            ->set('from', $today)
            ->set('to', $today)
            ->call('generateGroupReport')
            ->assertSet('reportSection', 'results')
            ->assertSet('activeResultUserId', $aux->id)
            ->assertSeeInOrder(['Personas del informe', 'Detalle de actividades'])
            ->assertSee('Tiempo efectivo')
            ->assertSee('Reporte individual')
            ->assertSee('Reporte grupal')
            ->assertSee('Reporte general')
            ->call('selectResultUser', $aux->id)
            ->assertSet('activeResultUserId', $aux->id);

        $component->call('exportSelectedIndividualReport')
            ->assertFileDownloaded("supervision-horas_usuario-{$aux->id}_{$today}_{$today}.pdf");
        $component->call('exportSelectedIndividualBatch')
            ->assertFileDownloaded("reportes-individuales_{$today}_{$today}.pdf");
        $component->call('exportSelectedGeneralReport')
            ->assertFileDownloaded("informe-general-horas_{$today}_{$today}.pdf");
    }

    public function test_admin_report_includes_activity_detail_respecting_user_filter(): void
    {
        ['admin' => $admin, 'aux' => $aux] = $this->seedWithEntry();
        $today = now()->toDateString();

        $report = app(TimeReportService::class)->adminReport($aux, $today, $today);
        $detailSection = collect($report->sections)->last();

        $this->assertSame('Detalle de actividades por día', $detailSection->title);
        $this->assertNotContains('Colaborador', $detailSection->columns);

        $allReport = app(TimeReportService::class)->adminReport(null, $today, $today);
        $allDetail = collect($allReport->sections)->last();
        $this->assertContains('Colaborador', $allDetail->columns);
    }

    public function test_txt_export_includes_activity_lines(): void
    {
        ['aux' => $aux] = $this->seedWithEntry();
        $today = now()->toDateString();
        $report = app(TimeReportService::class)->userReport($aux, $today, $today);

        $content = app(\App\Services\Reports\Exporters\TxtExporter::class)->render($report);

        $this->assertStringContainsString('Detalle de actividades por día', $content);
        $this->assertStringContainsString('| Cliente: Cliente A | Tiempo: 01:00:00', $content);
    }

    public function test_pdf_export_generates_binary_content(): void
    {
        ['aux' => $aux] = $this->seedWithEntry();
        $today = now()->toDateString();
        $report = app(TimeReportService::class)->userReport($aux, $today, $today);

        $pdf = app(\App\Services\Reports\Exporters\PdfExporter::class)->render($report);

        $this->assertStringStartsWith('%PDF', $pdf);
    }

    public function test_unsupported_format_is_rejected(): void
    {
        ['aux' => $aux] = $this->seedWithEntry();

        $report = app(TimeReportService::class)->userReport($aux, now()->toDateString(), now()->toDateString());

        $this->assertFalse(app(ReportExportManager::class)->supports('xml'));
    }
}
