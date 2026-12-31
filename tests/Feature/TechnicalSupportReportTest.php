<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\TechnicalSupportReport;
use App\Models\TechnicalSupportReportMovement;
use App\Models\User;
use App\Services\Support\TechnicalSupportReportPdfService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TechnicalSupportReportTest extends TestCase
{
    use RefreshDatabase;

    /** Solo los administradores entran a los reportes de soporte. */
    private function administrator(): User
    {
        $role = Role::query()->firstOrCreate(
            ['role' => 'Administrador'],
            ['permission_profile' => Role::PROFILE_ADMINISTRATOR],
        );

        return User::factory()->create(['role_id' => $role->id]);
    }

    public function test_tulum_accounting_performance_and_excel_report_is_available(): void
    {
        $report = TechnicalSupportReport::query()->where('folio', 'ST-20261106-0023')->firstOrFail();

        $this->assertSame('Tulum Contabilidad', $report->service_recipient);
        $this->assertSame(['command_performance_correction', 'excel_repair'], array_column($report->supports, 'key'));
        $this->assertNull($report->details['contact_email']);

        foreach ($report->supports as $support) {
            $this->assertSame(['Manuel Agustin Kauil Canche'], $support['targets']);
        }

        $this->assertDatabaseHas('technical_support_report_movements', [
            'technical_support_report_id' => $report->id,
            'folio' => 'ST-20261106-0023',
            'action' => TechnicalSupportReportMovement::ACTION_CREATED,
        ]);
    }

    public function test_accounting_network_and_timezone_reports_are_available_with_their_recipients(): void
    {
        $expected = [
            'ST-20261104-0018' => ['Josue Ricardo Puc Pech', 'josucpuc292@gmail.com'],
            'ST-20261104-0019' => ['Jesus Ricardo Pech Ku', 'bc_jesus_pech@gonzalezalonzo.net'],
            'ST-20261104-0020' => ['Alan Alberto Chan Caballero', 'alan.chan@gonzalezalonzo.net'],
            'ST-20261104-0021' => ['Pedro Pablo Tuyub Albornoz', null],
        ];

        foreach ($expected as $folio => [$person, $email]) {
            $report = TechnicalSupportReport::query()->where('folio', $folio)->firstOrFail();

            $this->assertSame('Contabilidad', $report->service_recipient);
            $this->assertSame($email, $report->details['contact_email']);
            $this->assertContains($person, $report->supports[0]['targets']);
            $this->assertDatabaseHas('technical_support_report_movements', [
                'technical_support_report_id' => $report->id,
                'folio' => $folio,
                'action' => TechnicalSupportReportMovement::ACTION_CREATED,
            ]);
        }
    }

    public function test_jesus_report_only_lists_antivirus_and_equipment_sheet_has_no_quote(): void
    {
        $jesus = TechnicalSupportReport::query()->where('folio', 'ST-20261104-0019')->firstOrFail();
        $this->assertSame(['antivirus_web_access'], collect($jesus->supports)->pluck('key')->all());
        $this->assertStringNotContainsString('zona horaria', mb_strtolower($jesus->details['summary']));

        $inventory = TechnicalSupportReport::query()->where('folio', 'ST-20261104-0022')->firstOrFail();
        $this->assertSame('Contabilidad', $inventory->service_recipient);
        $this->assertSame('hardware_inventory', $inventory->details['report_kind']);
        $this->assertCount(8, $inventory->details['hardware_specs']);
        $this->assertSame(['Moo Cuy Ángel Gabriel'], $inventory->supports[0]['targets']);
        $this->assertSame('Moo Cuy Ángel Gabriel', $inventory->details['hardware_specs'][0]['value']);
        $this->assertSame(
            'ST-20261104-0022-caracteristicas-equipo-cotizacion.pdf',
            app(TechnicalSupportReportPdfService::class)->data($inventory)['filename'],
        );
    }

    public function test_report_section_requires_authentication(): void
    {
        $this->get(route('soporte.reportes-tecnicos'))->assertRedirect(route('login'));
    }

    public function test_only_administrators_can_see_or_open_the_support_reports_but_everyone_sees_the_support_chat(): void
    {
        // El rol con id 1 se trata como administrador, así que se crea primero.
        $administratorRole = Role::query()->create([
            'role' => 'Administrador',
            'permission_profile' => Role::PROFILE_ADMINISTRATOR,
        ]);

        foreach (['Coordinador', 'Contador', 'Auxiliar', 'Becario', 'Becario Senior'] as $roleName) {
            $role = Role::query()->firstOrCreate(['role' => $roleName]);
            $user = User::factory()->create(['role_id' => $role->id]);

            $this->actingAs($user)->get(route('soporte.reportes-tecnicos'))->assertForbidden();
            $this->actingAs($user)->get(route('soporte.reportes-tecnicos.history'))->assertForbidden();
            $this->actingAs($user)->get(route('inicio'))
                ->assertOk()
                ->assertDontSee('Genera y consulta reportes de servicios técnicos.')
                ->assertDontSeeHtml('data-sidebar-label="Reportes de Soporte"')
                ->assertSee('Chat de Soporte');
        }

        $administrator = User::factory()->create(['role_id' => $administratorRole->id]);

        $this->actingAs($administrator)->get(route('soporte.reportes-tecnicos'))->assertOk();
        $this->actingAs($administrator)->get(route('inicio'))
            ->assertOk()
            ->assertSee('Genera y consulta reportes de servicios técnicos.')
            ->assertSeeHtml('data-sidebar-label="Reportes de Soporte"')
            ->assertSee('Chat de Soporte');
    }

    public function test_the_sidebar_markup_stays_balanced_for_every_role(): void
    {
        $administratorRole = Role::query()->create([
            'role' => 'Administrador',
            'permission_profile' => Role::PROFILE_ADMINISTRATOR,
        ]);

        $users = [User::factory()->create(['role_id' => $administratorRole->id])];

        foreach (['Coordinador', 'Contador', 'Auxiliar', 'Becario', 'Becario Senior'] as $roleName) {
            $role = Role::query()->firstOrCreate(['role' => $roleName]);
            $users[] = User::factory()->create(['role_id' => $role->id]);
        }

        foreach ($users as $user) {
            $html = $this->actingAs($user)->get(route('inicio'))->assertOk()->getContent();
            $html = preg_replace('#<(script|style)\b.*?</\1>#s', '', $html);

            // Un cierre de más en el menú lateral saca el contenido de la página de su contenedor y la deja en blanco.
            preg_match_all('#<(/?)(div|ul|li|nav|aside)(?![\w-])((?:"[^"]*"|\'[^\']*\'|[^\'">])*)>#', $html, $matches, PREG_SET_ORDER);

            $stack = [];

            foreach ($matches as [$tag, $closing, $name, $attributes]) {
                if (str_ends_with(trim($attributes), '/')) {
                    continue;
                }

                if ($closing === '') {
                    $stack[] = $name;

                    continue;
                }

                $this->assertSame($name, array_pop($stack), 'Cierre </'.$name.'> inesperado para el rol '.($user->role?->role ?? 'sin rol').'.');
            }

            $this->assertSame([], $stack, 'Etiquetas sin cerrar para el rol '.($user->role?->role ?? 'sin rol').'.');
        }
    }

    public function test_authenticated_user_can_open_report_section_and_pdf(): void
    {
        $user = $this->administrator();
        $report = TechnicalSupportReport::query()->firstOrFail();

        $this->actingAs($user)
            ->get(route('soporte.reportes-tecnicos'))
            ->assertOk()
            ->assertSee('Reportes de soporte')
            ->assertSee('Elige a quién atendiste en cada servicio y genera el PDF.')
            ->assertSee('Generar PDF')
            ->assertDontSee('Generar reporte de soporte')
            ->assertDontSee('Selecciona servicios e indica cuántas veces se realizó cada uno.')
            ->assertDontSee('Historial de reportes');

        $this->actingAs($user)
            ->get(route('soporte.reportes-tecnicos.history', ['date' => '2026-10-28']))
            ->assertOk()
            ->assertSee('Historial de reportes')
            ->assertSee('ST-20261028-0012')
            ->assertSee('Departamento o cliente: Auditoría')
            ->assertDontSee('ST-20261023-0007')
            ->assertDontSee('Soporte técnico general');

        $this->actingAs($user)
            ->get(route('soporte.reportes-tecnicos.movements', ['date' => '2026-10-28']))
            ->assertOk()
            ->assertSee('Historial de movimientos')
            ->assertSee('Reporte generado')
            ->assertSee('ST-20261028-0012');

        $this->actingAs($user)
            ->get(route('soporte.reportes-tecnicos.pdf', $report))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    }

    public function test_history_can_be_searched_and_filtered(): void
    {
        $user = $this->administrator();

        $searchResponse = $this->actingAs($user)
            ->get(route('soporte.reportes-tecnicos.history', ['q' => 'Crystal Reports', 'date' => '2026-10-28']))
            ->assertOk();
        $this->assertSame(['ST-20261028-0012'], $searchResponse->viewData('reports')->pluck('folio')->all());

        $recipientResponse = $this->actingAs($user)
            ->get(route('soporte.reportes-tecnicos.history', ['recipient' => 'Auditoría', 'date' => '2026-10-28']))
            ->assertOk();
        $this->assertContains('ST-20261028-0012', $recipientResponse->viewData('reports')->pluck('folio'));
        $this->assertContains('ST-20261028-0011', $recipientResponse->viewData('reports')->pluck('folio'));
        $this->assertNotContains('ST-20261028-0010', $recipientResponse->viewData('reports')->pluck('folio'));

        $targetResponse = $this->actingAs($user)
            ->get(route('soporte.reportes-tecnicos.history', ['target' => 'Noh Chan Claudia Alejandra', 'date' => '2026-10-28']))
            ->assertOk();
        $this->assertSame(
            ['ST-20261028-0011'],
            $targetResponse->viewData('reports')->pluck('folio')->all(),
        );

        $dateResponse = $this->actingAs($user)
            ->get(route('soporte.reportes-tecnicos.history', ['date' => '2026-10-23']))
            ->assertOk()
            ->assertSee('Periodo')
            ->assertDontSee('N.º');
        $this->assertSame(
            ['ST-20261023-0007', 'ST-20261023-0006'],
            $dateResponse->viewData('reports')->pluck('folio')->all(),
        );
    }

    public function test_history_goes_first_and_uses_the_app_pager(): void
    {
        $base = TechnicalSupportReport::query()->firstOrFail();
        for ($number = TechnicalSupportReport::query()->count(); $number < 210; $number++) {
            $base->replicate()->fill(['folio' => sprintf('ST-20260101-%04d', 9000 + $number)])->save();
        }

        $this->actingAs($this->administrator())
            ->get(route('soporte.reportes-tecnicos.history', ['page' => 6, 'from' => '2020-01-01']))
            ->assertOk()
            ->assertSeeInOrder(['>Historial</a>', '>Generar reporte</a>'], false)
            ->assertDontSee('>Movimientos</a>', false)
            ->assertSeeInOrder(['Páginas del historial', 'Anterior', 'Página 1"', '…', 'Página 5"', 'aria-current="page"', 'Página 6"', 'Página 7"', '…', 'Página 11"', 'Siguiente'], false)
            ->assertSee('from=2020-01-01&amp;page=7', false)
            ->assertDontSee('Showing');
    }

    public function test_history_alternates_the_row_color_by_local_day(): void
    {
        $this->travelTo('2027-02-03 18:00:00');
        $base = TechnicalSupportReport::query()->firstOrFail();

        // 03:00 UTC del día 3 todavía es el día 2 en México: comparte color con el de las 16:00 UTC
        foreach (['2027-02-03 17:00:00', '2027-02-03 03:00:00', '2027-02-02 16:00:00', '2027-01-30 16:00:00'] as $index => $issuedAt) {
            $base->replicate()->fill(['folio' => 'ST-20270203-900'.$index, 'issued_at' => $issuedAt])->save();
        }

        $html = $this->actingAs($this->administrator())
            ->get(route('soporte.reportes-tecnicos.history', ['from' => '2027-01-01']))
            ->assertOk()
            ->assertSee('02 feb. 2027 · 21:00')
            ->getContent();

        preg_match_all('/<article[^>]*toggleReport\(\'(ST-20270203-\d+)\'\)[^>]*class="support-row (is-alt-day)?/', $html, $rows);
        $this->assertSame(['ST-20270203-9000', 'ST-20270203-9001', 'ST-20270203-9002', 'ST-20270203-9003'], $rows[1]);
        $this->assertSame(['', 'is-alt-day', 'is-alt-day', ''], $rows[2]);
    }

    public function test_generate_lists_the_services_by_pages_with_a_topic_menu(): void
    {
        $response = $this->actingAs($this->administrator())
            ->get(route('soporte.reportes-tecnicos'))
            ->assertOk()
            ->assertSeeInOrder(['Todos los temas', 'CONTPAQi', 'Windows y equipo'])
            ->assertSee('Páginas de servicios');

        // Todos los servicios siguen en la página, pero al abrir solo se ven los primeros 12
        $tiles = preg_match_all('/<label x-show="shown\.includes[^\n]*/', $response->getContent(), $labels);
        $this->assertSame($response->viewData('catalog')->count(), $tiles);
        $this->assertCount(12, array_filter($labels[0], fn (string $label): bool => ! str_contains($label, 'display: none')));
    }

    public function test_history_can_be_filtered_by_a_from_and_to_period(): void
    {
        $user = $this->administrator();

        // Al entrar se ven los últimos 30 días (hoy incluido, en hora de México), también en Movimientos
        $this->travelTo('2026-11-20 03:00:00');
        foreach (['history', 'movements'] as $tab) {
            $default = $this->actingAs($user)->get(route('soporte.reportes-tecnicos.'.$tab))->assertOk()->assertDontSee('Ver todas las fechas');
            $this->assertSame(['2026-10-21', '2026-11-19'], [$default->viewData('filters')['from'], $default->viewData('filters')['to']]);
        }
        $this->travelBack();

        // Sin periodo se ven todos los reportes, y se conserva al buscar
        $all = $this->actingAs($user)
            ->get(route('soporte.reportes-tecnicos.history', ['periodo' => 'todo']))
            ->assertSee('name="periodo" value="todo"', false)
            ->assertOk()
            ->assertSee('Periodo')
            ->assertSee('Filtrar historial');
        $this->assertSame(['', ''], [$all->viewData('filters')['from'], $all->viewData('filters')['to']]);

        // «Desde» y «Hasta», como en Reloj Checador: la semana del 26 de octubre
        $week = $this->actingAs($user)
            ->get(route('soporte.reportes-tecnicos.history', ['from' => '2026-10-26', 'to' => '2026-11-01']))
            ->assertOk();
        $this->assertSame('2026-10-26', $week->viewData('filters')['from']);
        $this->assertContains('ST-20261028-0012', $week->viewData('reports')->pluck('folio'));
        $this->assertNotContains('ST-20261023-0007', $week->viewData('reports')->pluck('folio'));
        $this->assertGreaterThan($week->viewData('reports')->total(), $all->viewData('reports')->total());

        // Fechas al revés se acomodan solas; una fecha inválida se ignora
        $swapped = $this->actingAs($user)
            ->get(route('soporte.reportes-tecnicos.history', ['from' => '2026-11-01', 'to' => '2026-10-26']))
            ->assertOk();
        $this->assertSame(['2026-10-26', '2026-11-01'], [$swapped->viewData('filters')['from'], $swapped->viewData('filters')['to']]);
        $invalid = $this->actingAs($user)
            ->get(route('soporte.reportes-tecnicos.history', ['from' => 'mañana']))
            ->assertOk();
        $this->assertSame('', $invalid->viewData('filters')['from']);

        $this->actingAs($user)
            ->get(route('soporte.reportes-tecnicos.movements', ['from' => '2026-10-26', 'to' => '2026-11-01']))
            ->assertOk()
            ->assertSee('Filtrar movimientos')
            ->assertSee('ST-20261028-0012');
    }

    public function test_report_can_only_be_deleted_by_an_administrator(): void
    {
        $administratorRole = Role::query()->create([
            'role' => 'Administrador',
            'permission_profile' => Role::PROFILE_ADMINISTRATOR,
        ]);
        $creator = User::factory()->create();
        $otherUser = User::factory()->create();
        $administrator = User::factory()->create(['role_id' => $administratorRole->id]);

        $creatorReport = TechnicalSupportReport::query()->where('folio', 'ST-20261028-0012')->firstOrFail();
        $creatorReport->update(['created_by' => $creator->id]);

        // Solo los administradores entran a los reportes de soporte: ni siquiera quien lo creó puede borrarlo.
        foreach ([$otherUser, $creator] as $user) {
            $this->actingAs($user)
                ->delete(route('soporte.reportes-tecnicos.destroy', $creatorReport))
                ->assertForbidden();
        }

        $this->assertDatabaseHas('technical_support_reports', ['id' => $creatorReport->id]);

        $this->actingAs($administrator)
            ->delete(route('soporte.reportes-tecnicos.destroy', $creatorReport))
            ->assertRedirect();

        $this->assertSoftDeleted('technical_support_reports', [
            'id' => $creatorReport->id,
            'deleted_by' => $administrator->id,
        ]);
        $this->assertDatabaseHas('technical_support_report_movements', [
            'folio' => 'ST-20261028-0012',
            'action' => TechnicalSupportReportMovement::ACTION_DELETED,
            'user_id' => $administrator->id,
            'user_name' => $administrator->name,
            'user_email' => $administrator->email,
        ]);
    }

    public function test_a_deleted_report_is_counted_and_can_be_restored(): void
    {
        $creator = $this->administrator();
        $report = TechnicalSupportReport::query()->where('folio', 'ST-20261028-0012')->firstOrFail();
        $report->update(['created_by' => $creator->id]);

        $this->actingAs($creator)
            ->delete(route('soporte.reportes-tecnicos.destroy', $report))
            ->assertRedirect();

        $trashResponse = $this->actingAs($creator)
            ->get(route('soporte.reportes-tecnicos.history'))
            ->assertOk()
            ->assertSee('Papelera de reciclaje (1)')
            ->assertSee($report->folio);

        $trashedReport = TechnicalSupportReport::onlyTrashed()->whereKey($report->id)->firstOrFail();

        $this->actingAs($creator)
            ->post(route('soporte.reportes-tecnicos.restore', $trashedReport))
            ->assertRedirect();

        $this->assertNotSoftDeleted('technical_support_reports', ['id' => $report->id]);
        $this->assertDatabaseHas('technical_support_report_movements', [
            'folio' => $report->folio,
            'action' => TechnicalSupportReportMovement::ACTION_RESTORED,
            'user_id' => $creator->id,
        ]);

        $this->actingAs($creator)
            ->get(route('soporte.reportes-tecnicos.history'))
            ->assertOk()
            ->assertSee('Papelera de reciclaje (0)');
    }

    public function test_a_trashed_report_can_be_deleted_permanently(): void
    {
        $creator = $this->administrator();
        $report = TechnicalSupportReport::query()->where('folio', 'ST-20261028-0012')->firstOrFail();
        $report->update(['created_by' => $creator->id]);
        $report->delete();

        $this->actingAs($creator)
            ->delete(route('soporte.reportes-tecnicos.purge', $report))
            ->assertRedirect();

        $this->assertDatabaseMissing('technical_support_reports', ['id' => $report->id]);
        $this->assertDatabaseHas('technical_support_report_movements', [
            'folio' => $report->folio,
            'action' => TechnicalSupportReportMovement::ACTION_PURGED,
            'user_id' => $creator->id,
        ]);
    }

    public function test_selected_reports_can_be_downloaded_in_one_zip(): void
    {
        $user = $this->administrator();
        $reports = TechnicalSupportReport::query()
            ->whereIn('folio', ['ST-20261028-0011', 'ST-20261028-0012'])
            ->get()
            ->keyBy('folio');

        $response = $this->actingAs($user)->post(route('soporte.reportes-tecnicos.download-selection'), [
            'report_folios' => $reports->keys()->all(),
        ]);

        $response->assertOk()->assertHeader('content-type', 'application/zip');
        $this->assertStringContainsString('attachment;', (string) $response->headers->get('content-disposition'));

        $archivePath = $response->baseResponse->getFile()->getPathname();
        $archive = new \PharData($archivePath);

        foreach ($reports as $report) {
            $filename = app(TechnicalSupportReportPdfService::class)->data($report)['filename'];
            $this->assertTrue(isset($archive[$filename]));
        }

        unset($archive);
        @unlink($archivePath);
    }

    public function test_authenticated_user_can_generate_a_report_from_selected_supports(): void
    {
        $user = $this->administrator();

        $response = $this->actingAs($user)->post(route('soporte.reportes-tecnicos.store'), [
            'service_recipient' => 'Cliente Externo Ejemplo',
            'supports' => ['contpaqi_contabilidad_server_update', 'office_install'],
            'support_quantities' => [
                'contpaqi_contabilidad_server_update' => 4,
                'office_install' => 2,
            ],
            'support_targets' => [
                'contpaqi_contabilidad_server_update' => "Equipo servidor\nTerminal de pruebas",
                'office_install' => 'María Sinaí Campos Caamal',
            ],
            'versions_applied' => "18.3.1 - Solución fuera de versión\n19.4.0 - Versión final",
        ]);

        $report = TechnicalSupportReport::query()->latest('id')->firstOrFail();

        $response->assertRedirect(route('soporte.reportes-tecnicos.history', ['created' => $report->folio]));
        $this->assertSame($user->id, $report->created_by);
        $this->assertSame('Equipo servidor, María Sinaí Campos Caamal y Terminal de pruebas', $report->service_recipient);
        $this->assertSame('Actualización de servidor de CONTPAQi Contabilidad', $report->supports[0]['title']);
        $this->assertSame(4, $report->supports[0]['quantity']);
        $this->assertSame(['Equipo servidor', 'Terminal de pruebas'], $report->supports[0]['targets']);
        $this->assertSame('Instalación de Microsoft Office', $report->supports[1]['title']);
        $this->assertSame(2, $report->supports[1]['quantity']);
        $this->assertSame(['María Sinaí Campos Caamal'], $report->supports[1]['targets']);
        $this->assertSame(['18.3.1 - Solución fuera de versión', '19.4.0 - Versión final'], $report->details['versions_applied']);
        $this->assertStringStartsWith('ST-', $report->folio);
        $this->assertDatabaseHas('technical_support_report_movements', [
            'technical_support_report_id' => $report->id,
            'folio' => $report->folio,
            'action' => TechnicalSupportReportMovement::ACTION_CREATED,
            'user_id' => $user->id,
        ]);
        $this->assertSame(
            $report->folio.'-act-srv-cont-inst-office.pdf',
            app(TechnicalSupportReportPdfService::class)->data($report)['filename'],
        );

        $this->actingAs($user)
            ->get(route('soporte.reportes-tecnicos.pdf', $report))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    }

    public function test_versions_are_only_saved_for_server_updates(): void
    {
        $user = $this->administrator();

        $this->actingAs($user)->post(route('soporte.reportes-tecnicos.store'), [
            'service_recipient' => 'Nóminas',
            'supports' => ['contpaqi_nominas_update'],
            'support_quantities' => ['contpaqi_nominas_update' => 2],
            'support_targets' => ['contpaqi_nominas_update' => "Equipo Nóminas 1\nEquipo Nóminas 2"],
            'versions_applied' => "19.0.1\n19.4.0",
        ])->assertRedirect();

        $normalUpdate = TechnicalSupportReport::query()->latest('id')->firstOrFail();
        $this->assertSame([], $normalUpdate->details['versions_applied']);

        $this->actingAs($user)->post(route('soporte.reportes-tecnicos.store'), [
            'service_recipient' => 'Nóminas',
            'supports' => ['contpaqi_nominas_server_update'],
            'support_quantities' => ['contpaqi_nominas_server_update' => 1],
            'support_targets' => ['contpaqi_nominas_server_update' => 'Servidor de Nóminas'],
        ])->assertSessionHasErrors('versions_applied');
    }

    public function test_microsoft_365_and_claude_services_can_be_reported(): void
    {
        $user = $this->administrator();

        $this->actingAs($user)->post(route('soporte.reportes-tecnicos.store'), [
            'service_recipient' => 'Contabilidad',
            'supports' => [
                'microsoft_365_refresh',
                'claude_addin_setup',
                'microsoft_store_compatibility_update',
            ],
            'support_quantities' => [
                'microsoft_365_refresh' => 2,
                'claude_addin_setup' => 2,
                'microsoft_store_compatibility_update' => 1,
            ],
            'support_targets' => [
                'microsoft_365_refresh' => "Equipo Contabilidad 1\nEquipo Contabilidad 2",
                'claude_addin_setup' => "Equipo Contabilidad 1\nEquipo Contabilidad 2",
                'microsoft_store_compatibility_update' => 'Equipo Contabilidad 1',
            ],
        ])->assertRedirect();

        $report = TechnicalSupportReport::query()->latest('id')->firstOrFail();

        $this->assertSame(2, $report->supports[0]['quantity']);
        $this->assertSame('Configuración del complemento de Claude en Microsoft 365', $report->supports[1]['title']);
        $this->assertSame(
            $report->folio.'-m365-claude-act-store.pdf',
            app(TechnicalSupportReportPdfService::class)->data($report)['filename'],
        );
    }

    public function test_sql_and_intern_email_services_can_be_reported(): void
    {
        $user = $this->administrator();

        $this->actingAs($user)->post(route('soporte.reportes-tecnicos.store'), [
            'service_recipient' => 'Auditoría',
            'supports' => [
                'sql_server_2012_restore',
                'sql_terminal_access_setup',
                'intern_email_creation',
                'email_setup',
                'email_web_access_limits',
            ],
            'support_quantities' => [
                'sql_server_2012_restore' => 1,
                'sql_terminal_access_setup' => 1,
                'intern_email_creation' => 2,
                'email_setup' => 2,
                'email_web_access_limits' => 2,
            ],
            'support_targets' => [
                'sql_server_2012_restore' => 'Servidor SQL',
                'sql_terminal_access_setup' => 'Terminal Auditoría',
                'intern_email_creation' => "Becario Auditoría 1\nBecario Auditoría 2",
                'email_setup' => "Becario Auditoría 1\nBecario Auditoría 2",
                'email_web_access_limits' => "Becario Auditoría 1\nBecario Auditoría 2",
            ],
        ])->assertRedirect();

        $report = TechnicalSupportReport::query()->latest('id')->firstOrFail();

        $this->assertSame('Restauración de base de datos empresarial en SQL Server 2012', $report->supports[0]['title']);
        $this->assertSame(2, $report->supports[2]['quantity']);
        $this->assertSame(
            $report->folio.'-restaurar-sql2012-acceso-sql-correos-becarios-config-correo-limites-correo.pdf',
            app(TechnicalSupportReportPdfService::class)->data($report)['filename'],
        );
    }

    public function test_computer_printer_connection_can_be_reported(): void
    {
        $user = $this->administrator();

        $this->actingAs($user)
            ->post(route('soporte.reportes-tecnicos.store'), [
                'service_recipient' => 'Jurídico',
                'supports' => ['computer_printer_connection'],
                'support_quantities' => ['computer_printer_connection' => 1],
                'support_targets' => ['computer_printer_connection' => 'Equipo Jurídico'],
            ])
            ->assertRedirect();

        $report = TechnicalSupportReport::query()->latest('id')->firstOrFail();

        $this->assertSame('computer_printer_connection', $report->supports[0]['key']);
        $this->assertSame('Equipo Jurídico', $report->service_recipient);
        $this->assertSame('Conexión de computadora a impresora', $report->supports[0]['title']);
        $this->assertStringContainsString(
            'conexion-impresora',
            app(TechnicalSupportReportPdfService::class)->data($report)['filename'],
        );
    }

    public function test_audit_email_backup_and_migration_services_can_be_reported(): void
    {
        $user = $this->administrator();

        $this->actingAs($user)
            ->post(route('soporte.reportes-tecnicos.store'), [
                'service_recipient' => 'Auditoría',
                'supports' => [
                    'email_local_backup',
                    'email_data_migration',
                    'email_pop_to_imap',
                    'windows_startup_ini_removal',
                ],
                'support_quantities' => [
                    'email_local_backup' => 1,
                    'email_data_migration' => 1,
                    'email_pop_to_imap' => 1,
                    'windows_startup_ini_removal' => 1,
                ],
                'support_targets' => [
                    'email_local_backup' => 'Equipo Auditoría',
                    'email_data_migration' => 'Equipo Auditoría',
                    'email_pop_to_imap' => 'Equipo Auditoría',
                    'windows_startup_ini_removal' => 'Equipo Auditoría',
                ],
            ])
            ->assertRedirect();

        $report = TechnicalSupportReport::query()->latest('id')->firstOrFail();

        $this->assertSame('Equipo Auditoría', $report->service_recipient);
        $this->assertSame('email_local_backup', $report->supports[0]['key']);
        $this->assertSame('Cambio de cuenta de correo de POP a IMAP y sincronización inicial', $report->supports[2]['title']);
        $this->assertSame(
            $report->folio.'-respaldo-correo-migracion-correo-pop-imap-quitar-ini.pdf',
            app(TechnicalSupportReportPdfService::class)->data($report)['filename'],
        );
    }

    public function test_payroll_update_report_lists_people_by_service(): void
    {
        $report = TechnicalSupportReport::query()
            ->where('folio', 'ST-20261022-0002')
            ->firstOrFail();

        $this->assertSame(3, $report->supports[1]['quantity']);
        $this->assertSame([
            'Martín Geovany Polanco Pineda',
            'Axel Bladimir Dzul Pat',
            'Carlos Jesús Campos Yah',
        ], $report->supports[1]['targets']);
        $this->assertSame(4, $report->supports[2]['quantity']);
        $this->assertSame('María Sinaí Campos Caamal', $report->supports[2]['targets'][0]);
        $this->assertSame('linked_spreadsheets_correction', $report->supports[3]['key']);
        $this->assertSame('office_license_activation', $report->supports[4]['key']);
        $this->assertSame(
            $report->folio.'-act-srv-nom-act-nom-act-cont-hojas-vinculadas-act-office.pdf',
            app(TechnicalSupportReportPdfService::class)->data($report)['filename'],
        );
    }

    public function test_microsoft_report_lists_people_by_service(): void
    {
        $report = TechnicalSupportReport::query()
            ->where('folio', 'ST-20261022-0003')
            ->firstOrFail();

        $this->assertSame([
            'Lizet Nayeli Pool Chin',
            'Anastacio May Ku',
        ], $report->supports[0]['targets']);
        $this->assertSame([
            'Lizet Nayeli Pool Chin',
            'Anastacio May Ku',
        ], $report->supports[1]['targets']);
        $this->assertSame(['Josué Ricardo Puc Pech'], $report->supports[2]['targets']);
        $this->assertSame(['Josué Ricardo Puc Pech'], $report->supports[3]['targets']);
        $this->assertSame(['Anastacio May Ku'], $report->supports[4]['targets']);
    }

    public function test_existing_reports_list_the_people_who_received_each_service(): void
    {
        $expectedTargets = [
            'ST-20261022-0004' => ['Noh Chan Claudia Alejandra'],
            'ST-20261022-0005' => ['Perla Naomy Rivero Couoh', 'Josue Ricardo Puc Pech'],
            'ST-20261023-0006' => ['Victor Gabriel Tapia Hernandez'],
            'ST-20261023-0007' => ['Sanchez Coba Caridad Iliana'],
        ];

        foreach ($expectedTargets as $folio => $targets) {
            $report = TechnicalSupportReport::query()->where('folio', $folio)->firstOrFail();

            foreach ($report->supports as $support) {
                $this->assertSame($targets, $support['targets']);
            }
        }
    }

    public function test_accounting_relocation_and_ssd_reports_are_available(): void
    {
        $relocation = TechnicalSupportReport::query()
            ->where('folio', 'ST-20261028-0008')
            ->firstOrFail();
        $ssdMigration = TechnicalSupportReport::query()
            ->where('folio', 'ST-20261028-0009')
            ->firstOrFail();

        $this->assertSame('Contabilidad', $relocation->service_recipient);
        $this->assertSame('computer_relocation', $relocation->supports[0]['key']);
        $this->assertSame('contpaqi_contabilidad_install', $relocation->supports[1]['key']);
        $this->assertSame('contpaqi_nominas_install', $relocation->supports[2]['key']);
        $this->assertSame('windows_contpaqi_compatibility_update', $relocation->supports[3]['key']);
        $this->assertSame(['Carlos Rafael De Jesús Diaz Ruiz'], $relocation->supports[0]['targets']);
        $this->assertSame(
            'ST-20261028-0008-reubicar-equipo-inst-cont-inst-nom-act-windows-contpaqi.pdf',
            app(TechnicalSupportReportPdfService::class)->data($relocation)['filename'],
        );

        $this->assertSame('Contabilidad', $ssdMigration->service_recipient);
        $this->assertSame('ssd_full_backup', $ssdMigration->supports[0]['key']);
        $this->assertSame('ssd_corrected_system_migration', $ssdMigration->supports[1]['key']);
        $this->assertSame('ssd_diagnosis_repair', $ssdMigration->supports[2]['key']);
        $this->assertSame(['Carlos Rafael De Jesús Diaz Ruiz'], $ssdMigration->supports[2]['targets']);
        $this->assertSame(
            'ST-20261028-0009-respaldo-ssd-migracion-ssd-reparar-ssd.pdf',
            app(TechnicalSupportReportPdfService::class)->data($ssdMigration)['filename'],
        );
    }

    public function test_accounting_email_setup_report_is_available(): void
    {
        $report = TechnicalSupportReport::query()
            ->where('folio', 'ST-20261028-0010')
            ->firstOrFail();

        $this->assertSame('Contabilidad', $report->service_recipient);
        $this->assertSame('email_installation', $report->supports[0]['key']);
        $this->assertSame('Instalación de correo electrónico', $report->supports[0]['title']);
        $this->assertSame(1, $report->supports[0]['quantity']);
        $this->assertSame(['Carlos Rafael De Jesús Diaz Ruiz'], $report->supports[0]['targets']);
        $this->assertSame(
            'ST-20261028-0010-inst-correo.pdf',
            app(TechnicalSupportReportPdfService::class)->data($report)['filename'],
        );
    }

    public function test_audit_microsoft_365_report_is_available(): void
    {
        $report = TechnicalSupportReport::query()
            ->where('folio', 'ST-20261028-0011')
            ->firstOrFail();

        $this->assertSame('Auditoría', $report->service_recipient);
        $this->assertSame('microsoft_365_install', $report->supports[0]['key']);
        $this->assertSame('office_license_activation', $report->supports[1]['key']);
        $this->assertSame('claude_addin_activation', $report->supports[2]['key']);

        foreach ($report->supports as $support) {
            $this->assertSame(['Noh Chan Claudia Alejandra'], $support['targets']);
        }

        $this->assertSame(
            'ST-20261028-0011-inst-m365-act-office-act-claude.pdf',
            app(TechnicalSupportReportPdfService::class)->data($report)['filename'],
        );
    }

    public function test_audit_audictamen_crystal_report_is_available(): void
    {
        $report = TechnicalSupportReport::query()
            ->where('folio', 'ST-20261028-0012')
            ->firstOrFail();

        $this->assertSame('Auditoría', $report->service_recipient);
        $this->assertSame('audictamen_crystal_reports_install', $report->supports[0]['key']);
        $this->assertSame(
            'Instalación del componente de Crystal Reports para AUDICTAMEN',
            $report->supports[0]['title'],
        );
        $this->assertSame(['Sanchez Coba Caridad Iliana'], $report->supports[0]['targets']);
        $this->assertSame(
            'ST-20261028-0012-inst-crystal-audictamen.pdf',
            app(TechnicalSupportReportPdfService::class)->data($report)['filename'],
        );
    }

    public function test_accounting_nominas_and_office_report_is_available(): void
    {
        $report = TechnicalSupportReport::query()
            ->where('folio', 'ST-20261030-0013')
            ->firstOrFail();

        $this->assertSame('Contabilidad', $report->service_recipient);
        $this->assertSame(
            [
                'linked_spreadsheets_correction',
                'contpaqi_nominas_reinstall',
                'office_2013_uninstall',
                'office_2019_install',
                'office_2019_activation',
                'excel_addin_persistence',
                'report_linked_files_bug_fix',
            ],
            collect($report->supports)->pluck('key')->all(),
        );

        $catalog = app(TechnicalSupportReportPdfService::class)->catalog();

        foreach ($report->supports as $support) {
            $this->assertSame(1, $support['quantity']);
            $this->assertSame(['Carlos Rafael De Jesús Diaz Ruiz'], $support['targets']);
            $this->assertSame($catalog[$support['key']]['title'], $support['title']);
        }

        $this->assertSame(
            'ST-20261030-0013-hojas-vinculadas-reinst-nom-desinst-office-2013-inst-office-2019-act-office-2019-complemento-excel-archivos-enlazados.pdf',
            app(TechnicalSupportReportPdfService::class)->data($report)['filename'],
        );
        $this->assertDatabaseHas('technical_support_report_movements', [
            'technical_support_report_id' => $report->id,
            'folio' => 'ST-20261030-0013',
            'action' => TechnicalSupportReportMovement::ACTION_CREATED,
        ]);

        $user = $this->administrator();

        $this->actingAs($user)
            ->get(route('soporte.reportes-tecnicos.history', ['date' => '2026-10-30']))
            ->assertOk()
            ->assertSee('ST-20261030-0013')
            ->assertSee('Departamento o cliente: Contabilidad');

        $this->actingAs($user)
            ->get(route('soporte.reportes-tecnicos.pdf', $report))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    }
}
