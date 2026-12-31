<?php

namespace Tests\Feature;

use App\Livewire\TimeControl\GeneralCharts;
use App\Models\GeneralChartQuery;
use App\Models\Customer;
use App\Models\JobPosition;
use App\Models\PhysicalArea;
use App\Models\ManagerControlEmployeeLink;
use App\Models\Role;
use App\Models\Service;
use App\Models\SubService;
use App\Models\TimeEntry;
use App\Models\User;
use App\Services\ManagerControl\ReadOnlyConnection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\TestCase;

class GeneralChartsTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role, string $email): User
    {
        // El rol con id 1 cuenta como administrador: se reserva ese id antes de crear los demás
        Role::query()->firstOrCreate(['role' => 'Administrador']);
        $user = User::query()->create([
            'name' => 'Ana', 'last_name' => 'Gráficas', 'email' => $email,
            'password' => Hash::make('secret'), 'role_id' => Role::query()->firstOrCreate(['role' => $role])->id,
        ]);
        $user->forceFill(['email_verified_at' => now()])->save();

        return $user;
    }

    private function fakeManagerControl(array $hours = []): void
    {
        $this->app->instance(ReadOnlyConnection::class, new class($hours) implements ReadOnlyConnection
        {
            public function __construct(private array $hours) {}

            public function select(string $sql, array $bindings = []): array
            {
                return str_contains($sql, 'AS work_date') ? $this->hours : [];
            }

            public function diagnostics(): array
            {
                return [];
            }
        });
    }

    private function entry(User $user, int $daysAgo, int $seconds, string $customer = 'Cliente Uno', string $activity = 'Contabilidad'): void
    {
        $service = Service::query()->firstOrCreate(['service' => 'General']);
        $sub = SubService::query()->firstOrCreate(['sub_service' => $activity], ['service_id' => $service->id, 'unique_key' => 'gc-'.md5($activity)]);
        $client = Customer::query()->firstOrCreate(['name' => $customer], ['rfc' => 'XA'.strtoupper(substr(md5($customer), 0, 10))]);
        $date = Carbon::now(config('app.timezone') === 'UTC' ? 'America/Mexico_City' : config('app.timezone'))->subDays($daysAgo)->setTime(9, 0);
        $entry = TimeEntry::query()->create([
            'user_id' => $user->id, 'role_id_snapshot' => $user->role_id, 'job_position_id_snapshot' => JobPosition::query()->firstOrCreate(['name' => 'Auxiliar'])->id, 'physical_area_id_snapshot' => PhysicalArea::query()->firstOrCreate(['name' => 'Contabilidad'])->id, 'customer_id' => $client->id, 'sub_service_id' => $sub->id,
            'entry_date' => $date->toDateString(), 'status' => TimeEntry::STATUS_PAUSED, 'total_duration_seconds' => $seconds,
        ]);
        $entry->intervals()->create(['started_at' => $date, 'ended_at' => $date->copy()->addSeconds($seconds)]);
    }

    public function test_the_page_has_one_tab_for_each_source_and_one_for_the_history(): void
    {
        $this->fakeManagerControl([
            ['record_id' => 1, 'work_date' => now()->toDateString(), 'customer' => 'Cliente MC', 'activity' => 'Nómina', 'description' => '', 'hours' => '1.5', 'customer_id' => 5, 'activity_id' => 6],
        ]);
        $user = $this->user('Auxiliar', 'graficas@datamid.test');
        ManagerControlEmployeeLink::query()->create(['user_id' => $user->id, 'legacy_employee_id' => 9, 'legacy_employee_name' => 'ANA GRAFICAS']);
        $this->entry($user, 1, 3600);
        $this->entry($user, 0, 1800, 'Cliente Dos', 'Impuestos');

        $component = Livewire::actingAs($user)->test(GeneralCharts::class)->assertOk();
        $html = $component->html();

        $this->assertSame(1, substr_count($html, '<h1'));
        $this->assertStringContainsString('Gráficos Generales', $html);
        foreach (['Cronómetro', 'Reloj Checador', 'Manager Control', 'Historial de consultas'] as $tab) {
            $component->assertSee($tab);
        }
        $this->assertStringNotContainsString('Tutorial rápido', $html);
        $component->call('showSection', 'mc')->assertSee('ANA GRAFICAS');
        // Sin zoom, sin descargar PDF ni imprimir
        $this->assertStringNotContainsString('dashboardZoomRange', $html);
        $this->assertStringNotContainsString('Imprimir', $html);
        $this->assertStringNotContainsString('downloadPdfBtn', $html);
    }

    public function test_the_stopwatch_charts_add_up_the_time_by_day_client_and_activity(): void
    {
        // Miércoles 16 de diciembre de 2026: el periodo va del 2 al 16 y tiene dos domingos (6 y 13) sin tiempo
        $this->travelTo(Carbon::parse('2026-12-16 12:00', 'America/Mexico_City'));
        $this->fakeManagerControl();
        $user = $this->user('Auxiliar', 'datos@datamid.test');
        $this->entry($user, 1, 3600);
        $this->entry($user, 0, 1800, 'Cliente Dos', 'Impuestos');

        $component = Livewire::actingAs($user)->test(GeneralCharts::class);
        $cron = $component->viewData('data');

        $this->assertSame(5400, $cron['total']);
        // Los domingos también aparecen en la gráfica, marcados como inhábiles
        $this->assertCount(15, $cron['day']['values']);
        $sunday = array_search('2026-12-13', $cron['day']['isoDates'], true);
        $this->assertNotFalse($sunday);
        $this->assertContains('2026-12-06', $cron['day']['isoDates']);
        $this->assertSame('Domingo', $cron['day']['off'][$sunday]);
        $this->assertSame([3600, 1800], array_slice($cron['day']['values'], -2));
        // Sin pronóstico de los días siguientes
        $this->assertArrayNotHasKey('forecast', $cron['day']);
        $this->assertSame(['Cliente Uno', 'Cliente Dos'], $cron['clients']['labels']);
        $this->assertSame(['Contabilidad', 'Impuestos'], $cron['activities']['labels']);

        // El filtro por cliente solo afecta a la gráfica por día
        $client = (string) Customer::query()->where('name', 'Cliente Dos')->value('id');
        $filtered = $component->set('cronClient', $client)->viewData('data');
        $this->assertSame(1800, $filtered['day']['total']);
        $this->assertSame(5400, $filtered['total']);
    }

    public function test_each_consultation_is_saved_once(): void
    {
        $this->fakeManagerControl();
        $user = $this->user('Auxiliar', 'historial@datamid.test');
        $this->entry($user, 1, 3600);

        $component = Livewire::actingAs($user)->test(GeneralCharts::class);
        $this->assertSame(0, GeneralChartQuery::query()->count());

        // Repetir la misma consulta no la duplica
        $component->call('apply')->call('apply')->assertSet('historyFailed', false);
        $this->assertSame(1, GeneralChartQuery::query()->count());
        $query = GeneralChartQuery::query()->first();
        $this->assertSame(3600, $query->cron_seconds);
        // Sin ID del checador ni colaborador de ManagerControl: esos totales quedan vacíos
        $this->assertNull($query->clock_seconds);
        $this->assertNull($query->mc_seconds);

        $from = Carbon::parse($component->get('to'))->subDays(2)->toDateString();
        $component->set('from', $from)->call('apply');
        $this->assertSame(2, GeneralChartQuery::query()->count());

        $component->call('showSection', 'history')->assertSee('Historial de consultas')->assertViewHas('history', fn (array $rows) => count($rows) === 2);
    }

    public function test_non_admins_do_not_see_the_consultations_of_others(): void
    {
        $this->fakeManagerControl();
        $other = $this->user('Auxiliar', 'ajeno@datamid.test');
        $user = $this->user('Auxiliar', 'curioso@datamid.test');
        GeneralChartQuery::query()->create(['user_id' => $other->id, 'subject_user_id' => $other->id, 'date_from' => '2026-01-01', 'date_to' => '2026-01-02']);

        $component = Livewire::actingAs($user)->test(GeneralCharts::class)->call('showSection', 'history');
        $this->assertSame([], $component->viewData('history'));
    }

    public function test_the_clock_tab_explains_when_the_user_has_no_clock_id(): void
    {
        $this->fakeManagerControl();
        $user = $this->user('Auxiliar', 'sin-reloj@datamid.test');

        Livewire::actingAs($user)->test(GeneralCharts::class)->call('showSection', 'clock')
            ->assertSee('Tu usuario no tiene ID del reloj checador asignado.');
    }

    public function test_managercontrol_card_explains_when_the_user_has_no_collaborator(): void
    {
        $this->fakeManagerControl();
        $user = $this->user('Auxiliar', 'sin-mc@datamid.test');

        Livewire::actingAs($user)->test(GeneralCharts::class)->call('showSection', 'mc')
            ->assertSee('Tu usuario no tiene un colaborador de ManagerControl asignado.');
    }

    public function test_non_admins_only_see_their_own_time(): void
    {
        $this->fakeManagerControl();
        $user = $this->user('Auxiliar', 'propio@datamid.test');
        $other = $this->user('Auxiliar', 'otro@datamid.test');
        $this->entry($other, 0, 7200);

        $component = Livewire::actingAs($user)->test(GeneralCharts::class)->set('userId', (string) $other->id);

        $this->assertSame(0, $component->viewData('data')['total']);
    }

    public function test_interns_see_the_design_of_their_clock(): void
    {
        $this->fakeManagerControl();
        $user = $this->user('Auxiliar', 'disenio@datamid.test');
        $this->entry($user, 1, 3600);
        $this->entry($user, 0, 1800, 'Cliente Dos', 'Impuestos');

        Livewire::actingAs($user)->test(GeneralCharts::class)
            ->assertSeeHtml('data-testid="gc-own-summary"')
            // Sin contador de días junto al título de la sección
            ->assertDontSeeHtml('data-testid="gc-own-count"')
            ->assertDontSee('2 días con tiempo')
            // Lo elegido en las listas va en negritas con el azul del encabezado
            ->assertSeeHtml('is-marked-select')
            // La vista de la gráfica es una lista (no tres botones) que sigue el estado «tab»
            ->assertSeeHtml('id="gc-cron-view"')
            ->assertSeeHtml('x-model="tab"')
            ->assertDontSeeHtml('role="tablist"')
            ->assertSee(['Tiempo total', 'Días con tiempo', 'Promedio por día', 'Día con más tiempo', 'Clientes', 'Actividades', 'Días sin tiempo'])
            ->assertSee(['Periodo', 'Consultar periodo', 'Elige las fechas y consulta tus gráficas.'])
            ->assertSeeHtml('@submit.prevent="$wire.apply()"')
            // Fecha completa del periodo, con el día de la semana
            ->assertSee('Del '.\Illuminate\Support\Str::ucfirst(now()->subDays(14)->locale('es')->isoFormat('dddd')))
            ->call('showSection', 'clock')
            ->assertSee(['Días con marcas', 'Días por revisar', 'Semanas', 'Días sin marcas']);

        GeneralChartQuery::query()->create(['user_id' => $user->id, 'subject_user_id' => $user->id, 'date_from' => now()->subDays(3)->toDateString(), 'date_to' => now()->toDateString(), 'cron_seconds' => 5400]);
        Livewire::actingAs($user)->test(GeneralCharts::class)->call('showSection', 'history')
            ->assertSeeHtml('<ol class="attn-log" aria-label="Consultas">')
            ->assertSeeHtml('data-testid="gc-own-history-summary"')
            ->assertSeeHtml('<span class="prod-dg">4</span> días')
            ->assertSee(['Consultada el', 'Filtrar historial', 'Días por consulta'])
            ->assertDontSeeHtml('<table class="attn-results-table gc-history">');
    }

    public function test_interns_can_explore_each_day_and_reopen_a_consultation(): void
    {
        $this->fakeManagerControl();
        $user = $this->user('Auxiliar', 'explora@datamid.test');
        $this->entry($user, 1, 3600);
        $this->entry($user, 1, 1200, 'Cliente Dos', 'Impuestos');
        $this->entry($user, 0, 1800, 'Cliente Dos', 'Impuestos');

        $component = Livewire::actingAs($user)->test(GeneralCharts::class);
        $data = $component->viewData('data');
        $yesterday = now()->subDay()->toDateString();

        // Detalle del día: cliente y actividad de cada día, de más a menos tiempo
        $this->assertSame([
            ['client' => 'Cliente Uno', 'activity' => 'Contabilidad', 'seconds' => 3600],
            ['client' => 'Cliente Dos', 'activity' => 'Impuestos', 'seconds' => 1200],
        ], $data['details'][$yesterday]);
        // Cada barra de cliente o de actividad lleva su clave, para filtrar al tocarla
        $client = (string) Customer::query()->where('name', 'Cliente Dos')->value('id');
        $this->assertSame('Client', $data['clients']['filter']);
        $this->assertContains($client, $data['clients']['keys']);
        $this->assertSame('Activity', $data['activities']['filter']);
        $component->assertSeeHtml('data-testid="gc-own-day"')
            ->assertSee(['Detalle del día', 'Tiempo del día'])
            ->assertDontSee('Frente al promedio')
            // Sin flechas: el día se elige tocando su barra
            ->assertSee('Toca una barra de la gráfica para ver su día.')
            ->assertDontSeeHtml('aria-label="Día anterior"')
            ->assertDontSeeHtml('gc-page-arrow')
            ->assertSeeHtml('data-gc-pick')
            ->assertSeeHtml('title="Abre el día con más tiempo"')
            ->assertSeeHtml('title="Muestra el tiempo por cliente"');

        // Abrir una consulta del historial: carga su periodo en la fuente elegida, sin crear otra consulta
        $query = GeneralChartQuery::query()->create(['user_id' => $user->id, 'subject_user_id' => $user->id, 'date_from' => now()->subDays(5)->toDateString(), 'date_to' => now()->subDays(2)->toDateString(), 'cron_seconds' => 0]);
        $component->call('showSection', 'history')
            ->assertSee('Abrir en')
            ->assertSeeHtml('wire:click="openQuery('.$query->id.', \'clock\')"')
            ->call('openQuery', $query->id, 'clock')
            ->assertSet('section', 'clock')
            ->assertSet('from', $query->date_from->toDateString())
            ->assertSet('to', $query->date_to->toDateString())
            ->assertSet('queryMissing', false);
        $this->assertSame(1, GeneralChartQuery::query()->count());

        // Una consulta ajena (o borrada) no se abre y se avisa
        $other = $this->user('Auxiliar', 'ajena@datamid.test');
        $foreign = GeneralChartQuery::query()->create(['user_id' => $other->id, 'subject_user_id' => $other->id, 'date_from' => '2026-01-01', 'date_to' => '2026-01-02']);
        $component->call('openQuery', $foreign->id, 'cron')
            ->assertSet('queryMissing', true)
            ->assertSet('from', $query->date_from->toDateString())
            ->assertSee('No se pudo abrir la consulta');
    }

    public function test_administrators_keep_their_design(): void
    {
        $this->fakeManagerControl();
        $admin = $this->user('Administrador', 'jefa@datamid.test');

        Livewire::actingAs($admin)->test(GeneralCharts::class)
            ->assertSee(['Colaboradores', 'Consultar periodo'])
            ->assertDontSeeHtml('data-testid="gc-own-summary"')
            ->call('showSection', 'history')
            ->assertSeeHtml('<table class="attn-results-table gc-history">')
            ->assertDontSeeHtml('<ol class="attn-log" aria-label="Consultas">');
    }

    public function test_the_route_opens_the_new_page(): void
    {
        $this->fakeManagerControl();
        $user = $this->user('Auxiliar', 'ruta@datamid.test');

        $this->actingAs($user)->get(route('time.dashboard'))->assertOk()->assertSeeLivewire(GeneralCharts::class);
    }

    public function test_the_compressed_page_loads_without_waiting_for_the_chart_cdn(): void
    {
        $this->fakeManagerControl();
        $user = $this->user('Auxiliar', 'gzip@datamid.test');

        // Como un navegador: pide la página comprimida. Chart.js ya no se baja de internet en la cabecera (la página no
        // se dibujaba hasta terminar esa descarga): viene con el CRM y se carga aparte desde resources/js/general-charts.js.
        $response = $this->actingAs($user)->get(route('time.dashboard'), ['Accept-Encoding' => 'gzip, deflate, br'])->assertOk();
        $this->assertSame('gzip', $response->headers->get('Content-Encoding'));
        $html = gzdecode((string) $response->getContent());
        $this->assertIsString($html);
        $this->assertStringNotContainsString('cdn.jsdelivr.net', $html);
        $this->assertStringContainsString('No hay datos en este periodo', $html);
        $this->assertStringContainsString("import('chart.js/auto')", (string) file_get_contents(resource_path('js/general-charts.js')));
    }
}
