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
        $today = now()->toDateString();
        $entry = TimeEntry::with('intervals')->where('user_id', $aux->id)->firstOrFail();
        $end = $entry->intervals->first()->ended_at->copy()->addMinutes(5)->format('H:i:s');

        Livewire::actingAs($admin)->test(InformeGeneralHoras::class)
            ->call('generateGroupReport', [$aux->id], $today, $today)
            ->call('openActivityEditModal', $entry->id)
            ->set('activityEndTime', $end)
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
            ->set('activityStartTime', $editedStart)
            ->set('activityEndTime', $editedEnd)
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
            ->assertSee('Tiempo efectivo:')
            ->assertSee('01:30:00');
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
            ->assertSee('Tiempo efectivo:')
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
