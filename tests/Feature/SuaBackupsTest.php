<?php

namespace Tests\Feature;

use App\Livewire\Backups\SuaBackups;
use App\Models\Role;
use App\Models\User;
use App\Services\Backups\SuaBackupCatalog;
use App\Services\Backups\SuaUsbDrives;
use App\Services\Backups\SuaUserMatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\TestCase;

class SuaBackupsTest extends TestCase
{
    use RefreshDatabase;

    private string $root;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(now()->setDate(2026, 12, 22)->setTime(12, 0));
        $this->root = storage_path('framework/testing/sua-'.uniqid());
        config()->set('sua-backups.root', $this->root);
        config()->set('sua-backups.cache_seconds', 0);
        config()->set('sua-backups.stale_months', 1);

        // Carlos: respaldos recientes (uno con la fecha en el nombre y otro dentro de una carpeta con fecha)
        $this->file('CARLOS JESUS CAMPOS YAH/RESPALDO SUA 21-12-2026.zip', 'zip reciente', '2026-12-21 18:00');
        $this->file('CARLOS JESUS CAMPOS YAH/2026-12-15/SUA.MDB', 'mdb', '2026-12-16 09:00');
        $this->file('CARLOS JESUS CAMPOS YAH/desktop.ini', 'oculto', '2026-12-20 09:00');
        // Martín: pasó un mes completo (noviembre) sin respaldo; la fecha sale de la de modificación
        $this->file('MARTIN GEOVANY POLANCO PINEDA/respaldo.sua', 'viejo', '2026-10-15 10:00');
        // Un equipo sin respaldos y un archivo suelto en la raíz (no es un equipo)
        File::ensureDirectoryExists($this->root.'/EQUIPO NUEVO');
        $this->file('suelto.txt', 'no es un equipo', '2026-12-20 10:00');

        // Nunca consulta las unidades reales: una USB «KINGSTON» de 16 GB con 10 GB libres
        $this->app->instance(SuaUsbDrives::class, new class extends SuaUsbDrives
        {
            public function detect(bool $fresh = false): array
            {
                return $this->parse('{"root":"E:\\\\","label":"KINGSTON","total":17179869184,"free":10737418240}');
            }
        });
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->root);
        parent::tearDown();
    }

    private function file(string $relative, string $content, string $modified): void
    {
        $path = $this->root.'/'.$relative;
        File::ensureDirectoryExists(dirname($path));
        File::put($path, $content);
        touch($path, strtotime($modified));
    }

    private function user(string $roleName, string $email): User
    {
        $role = Role::query()->firstOrCreate(['role' => $roleName], [
            'permission_profile' => $roleName === 'Administrador' ? Role::PROFILE_ADMINISTRATOR : Role::PROFILE_CUSTOM,
        ]);

        return User::query()->create([
            'name' => $roleName,
            'last_name' => 'Prueba',
            'email' => $email,
            'email_verified_at' => now(),
            'password' => Hash::make('secret'),
            'role_id' => $role->id,
        ]);
    }

    public function test_each_folder_is_a_machine_with_its_backups_newest_first(): void
    {
        $catalog = app(SuaBackupCatalog::class)->catalog();

        $this->assertTrue($catalog['connected']);
        $this->assertSame(['CARLOS JESUS CAMPOS YAH', 'EQUIPO NUEVO', 'MARTIN GEOVANY POLANCO PINEDA'], array_column($catalog['machines'], 'name'));

        [$carlos, $empty, $martin] = $catalog['machines'];
        $this->assertSame(2, $carlos['count']);
        $this->assertSame(['2026-12-21', '2026-12-15'], array_column($carlos['backups'], 'date'));
        $this->assertSame(['name', 'name'], array_column($carlos['backups'], 'date_source'));
        $this->assertSame('2026-12-15', $carlos['backups'][1]['folder']);
        $this->assertSame('ok', $carlos['status']);
        $this->assertSame(1, $carlos['age_days']);

        $this->assertSame('empty', $empty['status']);
        $this->assertSame(0, $empty['count']);

        $this->assertSame('2026-10-15', $martin['last_date']);
        $this->assertSame('modified', $martin['backups'][0]['date_source']);
        $this->assertSame('stale', $martin['status']);

        // Se pudo leer todo, y cada usuario trae su peso total
        $this->assertSame(['full', 'full', 'full'], array_column($catalog['machines'], 'access'));
        $this->assertSame(strlen('zip reciente') + strlen('mdb'), $carlos['bytes']);
        $this->assertSame('RESPALDO SUA 21-12-2026.zip', $carlos['last_name']);
        // La hora del último respaldo (para mostrarla junto a su fecha en la tabla de usuarios)
        $this->assertSame($carlos['backups'][0]['modified_at'], $carlos['last_modified_at']);
        $this->assertSame($this->root.DIRECTORY_SEPARATOR.'MARTIN GEOVANY POLANCO PINEDA', $martin['path']);
    }

    public function test_people_inside_nominas_and_contabilidad_are_read_with_their_area(): void
    {
        File::deleteDirectory($this->root);
        $this->file('NOMINAS/AXEL BLADIMIR DZUL PAT/ALUNA/2026-12-20_F00001_RESPSUA.TBK', 'nomina', '2026-12-20 10:00:00');
        $this->file('CONTABILIDAD/ANASTACIO MAY KU/RESPSUA.TBK', 'conta', '2026-12-21 10:00:00');
        File::ensureDirectoryExists($this->root.'/CONTABILIDAD/LIZET NAYELI POOL CHIN');
        $this->file('NOMINAS/SUELTO.TBK', 'suelto', '2026-12-19 10:00:00');
        $this->file('RESPSUA.TBK', 'raiz', '2026-12-18 10:00:00');
        $this->file('EQUIPO SIN AREA/RESPSUA.TBK', 'otro', '2026-12-17 10:00:00');
        // Un área recién creada, todavía sin personas
        File::ensureDirectoryExists($this->root.'/AUDITORIA');

        $catalog = app(SuaBackupCatalog::class);
        $data = $catalog->catalog(true);

        // Las áreas no son personas: cada carpeta de adentro sí (y una carpeta de la raíz que no es área sigue siendo una)
        $this->assertSame(['ANASTACIO MAY KU', 'AXEL BLADIMIR DZUL PAT', 'EQUIPO SIN AREA', 'LIZET NAYELI POOL CHIN'], array_column($data['machines'], 'name'));
        $this->assertSame(['Contabilidad', 'Nóminas', null, 'Contabilidad'], array_column($data['machines'], 'area'));
        // El área sin personas también se anota (para poder elegirla en el filtro), pero no es una persona
        $this->assertEqualsCanonicalizing(['Nóminas', 'Contabilidad', 'Auditoría'], $data['areas']);
        $this->assertSame(['CONTABILIDAD/ANASTACIO MAY KU', 'NOMINAS/AXEL BLADIMIR DZUL PAT', 'EQUIPO SIN AREA', 'CONTABILIDAD/LIZET NAYELI POOL CHIN'], array_column($data['machines'], 'owner'));
        // (el área se reconoce sin importar mayúsculas)
        $this->assertSame('Nóminas', $catalog->areaOf('nominas'));
        $this->assertNull($catalog->areaOf('EQUIPO SIN AREA'));
        [, $axel] = $data['machines'];
        $this->assertSame(1, $axel['count']);
        $this->assertSame('ALUNA', $axel['backups'][0]['folder']);
        $this->assertSame($this->root.DIRECTORY_SEPARATOR.'NOMINAS'.DIRECTORY_SEPARATOR.'AXEL BLADIMIR DZUL PAT', $axel['path']);
        // Se descarga igual que antes
        $this->assertSame(realpath($this->root.'/NOMINAS/AXEL BLADIMIR DZUL PAT/ALUNA/2026-12-20_F00001_RESPSUA.TBK'), realpath($catalog->resolveDownload($axel['backups'][0]['token'])));

        // Lo suelto en un área o en la raíz no es de nadie: va con los sueltos
        $loose = collect($data['loose'])->mapWithKeys(fn (array $file): array => [$file['folder'].'/'.$file['name'] => $file]);
        $this->assertEqualsCanonicalizing(['NOMINAS/SUELTO.TBK', '/RESPSUA.TBK'], $loose->keys()->all());
        $this->assertSame(realpath($this->root.'/NOMINAS/SUELTO.TBK'), realpath($catalog->resolveDownload($loose['NOMINAS/SUELTO.TBK']['token'])));

        // De quién es cada ruta (lo que se anota en el historial)
        $this->assertSame('NOMINAS/AXEL BLADIMIR DZUL PAT', $catalog->machineOf('NOMINAS/AXEL BLADIMIR DZUL PAT/ALUNA/RESPSUA.TBK', false));
        $this->assertSame('NOMINAS/AXEL BLADIMIR DZUL PAT', $catalog->machineOf('NOMINAS/AXEL BLADIMIR DZUL PAT', true));
        $this->assertSame('', $catalog->machineOf('NOMINAS', true));
        $this->assertSame('', $catalog->machineOf('NOMINAS/SUELTO.TBK', false));
        $this->assertSame('EQUIPO SIN AREA', $catalog->machineOf('EQUIPO SIN AREA/RESPSUA.TBK', false));
        $this->assertSame('', $catalog->machineOf('RESPSUA.TBK', false));

        // En la página: el área bajo el nombre y un botón por área para ver solo a sus personas
        $admin = $this->user('Administrador', 'admin-areas@datamid.test');
        Livewire::actingAs($admin)->test(SuaBackups::class)
            ->assertSee(['AXEL BLADIMIR DZUL PAT', 'ANASTACIO MAY KU', 'Nóminas', 'Contabilidad'])
            // El filtro de área es una lista desplegable (sus opciones van en el código de la página)
            ->assertSeeHtml(['data-testid="sua-areas"', 'id="sua-user-area"', 'Todas las \\\\u00e1reas \\\\u00b7 4', 'Contabilidad \\\\u00b7 2', 'N\\\\u00f3minas \\\\u00b7 1', 'Auditor\\\\u00eda \\\\u00b7 0', 'data-testid="sua-users-none"'])
            ->assertSee('Una carpeta por persona. Elige una para ver sus respaldos.')
            ->assertSeeHtml('Total de usuarios: <span class="sua-num"><span class="sua-dg">4</span></span>')
            ->assertSee('respaldos sueltos fuera de la carpeta de una persona');
    }

    public function test_it_reports_folders_that_could_not_be_opened(): void
    {
        $catalog = new class extends SuaBackupCatalog
        {
            protected function entries(string $path): ?array
            {
                $path = str_replace('\\', '/', $path);

                return str_ends_with($path, '/2026-12-15') || str_ends_with($path, '/MARTIN GEOVANY POLANCO PINEDA') ? null : parent::entries($path);
            }
        };

        [$carlos, , $martin] = $catalog->catalog(true)['machines'];
        $this->assertSame('partial', $carlos['access']);
        $this->assertSame(['CARLOS JESUS CAMPOS YAH/2026-12-15'], $carlos['denied']);
        $this->assertSame(1, $carlos['count']);
        $this->assertSame('none', $martin['access']);
        $this->assertFalse($martin['readable']);
    }

    public function test_usb_drives_are_parsed_without_the_system_drive(): void
    {
        $drives = (new SuaUsbDrives)->parse('[{"root":"C:\\\\","label":"","total":1,"free":1},{"root":"F:\\\\","label":" USB ","total":"200","free":"50"},{"root":"\\\\\\\\red\\\\x","label":"","total":1,"free":1}]');

        $this->assertSame([['root' => 'F:\\', 'label' => 'USB', 'total' => 200, 'free' => 50]], $drives);
        $this->assertSame([], (new SuaUsbDrives)->parse('no es json'));
    }

    public function test_dates_are_read_from_common_backup_names(): void
    {
        $catalog = app(SuaBackupCatalog::class);

        $this->assertSame('2026-12-21', $catalog->dateFrom('SUA 21-12-2026.zip'));
        $this->assertSame('2026-12-21', $catalog->dateFrom('sua_2026_12_21.zip'));
        $this->assertSame('2026-12-21', $catalog->dateFrom('RESPALDO20261221.rar'));
        $this->assertSame('2026-12-21', $catalog->dateFrom('respaldo 21.12.26'));
        $this->assertNull($catalog->dateFrom('SUA.MDB'));
        $this->assertNull($catalog->dateFrom('respaldo 31-02-2026'));
    }

    public function test_the_page_lists_machines_and_downloads_their_backups(): void
    {
        $admin = $this->user('Administrador', 'admin-sua@datamid.test');

        $this->actingAs($admin)->get(route('sua-backups.index'))
            ->assertOk()
            ->assertSee('Respaldos de SUA')
            ->assertSee(['Usuarios', 'Último respaldo', 'Peso', 'Acceso correcto', 'Se actualiza sola cada 2 minutos', 'Descargar guía PDF'])
            ->assertSee(['CARLOS JESUS CAMPOS YAH', 'MARTIN GEOVANY POLANCO PINEDA', 'Al día', 'Atrasado', 'Sin respaldos'])
            // «Hace 1 día» (no «Ayer») y la fecha de modificación con su hora
            ->assertSeeHtml('Hace <span class="sua-dg">1</span> día')
            ->assertDontSee('Ayer')
            // Se guardó a las 18:00 UTC: en la hora de México son las 12:00
            ->assertSeeHtml('<span class="sua-dg">1</span><span class="sua-dg">2</span>:<span class="sua-dg">0</span><span class="sua-dg">0</span>')
            ->assertSee('Archivo/Empresa')
            // Pie con los totales y, al pasar el puntero por una fila, un globo con la ruta completa
            ->assertSeeHtml('<tfoot>')
            ->assertSee('Total')
            // (un solo globo para toda la página, creado por el script del componente fuera de lo que Livewire vuelve a dibujar)
            ->assertDontSee('x-show="tip"', false)
            ->assertSee(['@mouseenter="suaTip.show($event', '@mouseleave="suaTip.hide()"', '@click="suaTip.copy($event'], false)
            ->assertSee(['window.suaTip', 'sua-balloon', 'Clic para copiar la ruta'], false)
            // Sin columna Folio: el folio ya va en el nombre del archivo
            ->assertDontSeeHtml('<th scope="col">Folio</th>')
            // Una sola columna de fecha (con hora) y «Acción» sobre los iconos
            ->assertSee('Acción')
            // («Modificado» solo en la tarjeta Carpeta de SUA, hasta abajo)
            ->assertSeeHtmlInOrder(['data-testid="sua-loose"', 'data-testid="sua-archivos"', '<th scope="col">Modificado</th>'])
            // Sin columna Acceso/Estado: el Resumen ya cuenta cuántos están al día, atrasados y con acceso correcto
            ->assertDontSee(['Acceso/Estado', 'sua-light'], false)
            ->assertSee('wire:poll.120s="poll"', false)
            ->assertSee(['Copiar a USB', 'En preparación', 'Buscando memorias USB'])
            // Se actualiza sola: sin «Revisado a las» ni «Actualizar»
            ->assertDontSee(['Revisado a las', 'Actualizar'])
            ->assertSee('Se actualiza sola cada 2 minutos')
            ->assertSee('RESPALDO SUA 21-12-2026.zip')
            // Sin la línea de la ruta de la carpeta: la ruta de cada archivo está en el globo de su fila
            ->assertDontSee('Copiar ruta')
            ->assertDontSee('desktop.ini')
            // El archivo suelto en la raíz no es de nadie: va en su propia tabla (con pie y globo), sin descarga
            ->assertSee(['Respaldo suelto en la raíz', 'suelto.txt'])
            ->assertSeeHtml('sua-files sua-loose')
            // Peso abajo del nombre y, en vez de la columna Peso, Acción con descargar y eliminar
            ->assertSeeInOrder(['data-testid="sua-loose"', '<th scope="col">Fecha</th>', '<th scope="col">Archivo/Peso</th>', '<th scope="col">Acción</th>',
                'suelto.txt', 'sua-folder', route('sua-backups.download', app(SuaBackupCatalog::class)->token('suelto.txt')), "openDelete('".app(SuaBackupCatalog::class)->token('suelto.txt')."')",
                'Total', '<span class="sua-dg">1</span> archivo'], false);

        $catalog = app(SuaBackupCatalog::class)->catalog();
        $martin = $catalog['machines'][2];
        Livewire::actingAs($admin)->test(SuaBackups::class)
            ->call('selectMachine', $martin['key'])
            ->assertSet('machine', $martin['key'])
            // Se abre en el mes actual; su último respaldo es de octubre: se llega con el menú de meses
            ->assertSee('Sin respaldos en diciembre de 2026')
            ->set('month', '2026-10')
            ->assertSee('respaldo.sua')
            ->call('poll')
            ->call('loadUsb')
            ->assertSee(['E:\\ · KINGSTON', 'Caben todos', 'Libre']);

        $response = $this->get(route('sua-backups.download', $catalog['machines'][0]['backups'][0]['token']));
        $response->assertOk();
        $this->assertSame('zip reciente', file_get_contents($response->baseResponse->getFile()->getPathname()));
    }

    public function test_each_folder_is_matched_to_the_crm_account_with_the_closest_name(): void
    {
        $matcher = app(SuaUserMatcher::class);

        // El mismo nombre, sin importar acentos, mayúsculas ni el orden de las palabras
        $this->assertSame(100, $matcher->score('MARTIN GEOVANY POLANCO PINEDA', 'Martín Geovany Polanco Pineda'));
        $this->assertSame(100, $matcher->score('POLANCO PINEDA MARTIN GEOVANY', 'Martín Geovany Polanco Pineda'));
        // Una letra de más cuenta casi completa; menos palabras en la cuenta, menos parecido
        $this->assertSame(95, $matcher->score('MARTIN GEOVANY POLANCO PINEDA', 'Martín Geovanny Polanco Pineda'));
        $this->assertSame(86, $matcher->score('MARTIN GEOVANY POLANCO PINEDA', 'Martín Polanco Pineda'));
        $this->assertSame(67, $matcher->score('MARTIN GEOVANY POLANCO PINEDA', 'Martín Polanco'));
        // «de», «la», etc. no cuentan
        $this->assertSame(0, $matcher->score('EQUIPO DE RECEPCION', 'Rosa de la Cruz'));

        $make = fn (string $name, string $last): User => (new User)->forceFill(['name' => $name, 'last_name' => $last]);
        $users = collect([$make('Martín', 'Polanco Pineda'), $make('Carlos Jesús', 'Campos Yah'), $make('Carlos', 'Campos Uc')]);

        $martin = $matcher->match('MARTIN GEOVANY POLANCO PINEDA', $users);
        $this->assertSame('MARTÍN POLANCO PINEDA', $matcher->accountName($martin['user']));
        $this->assertSame(86, $martin['score']);

        $this->assertSame(100, $matcher->match('CARLOS JESUS CAMPOS YAH', $users)['score']);

        // Se parece poco: se dice a quién, pero no se le asigna
        $low = $matcher->match('PEDRO CAMPOS', $users);
        $this->assertNull($low['user']);
        $this->assertLessThan(SuaUserMatcher::ASSIGN_FROM, $low['score']);

        // Dos cuentas igual de parecidas: no se le asigna a ninguna
        $tie = $matcher->match('CARLOS CAMPOS', collect([$make('Carlos', 'Campos Yah'), $make('Carlos', 'Campos Uc')]));
        $this->assertNull($tie['user']);
        $this->assertSame(['CARLOS CAMPOS UC'], $tie['ties']);

        $this->assertSame(['user' => null, 'best' => null, 'score' => 0, 'ties' => []], $matcher->match('EQUIPO DE RECEPCION', $users));
    }

    public function test_the_users_table_shows_how_close_each_folder_is_to_its_account(): void
    {
        $admin = $this->user('Administrador', 'admin-sua-coincidencia@datamid.test');
        User::query()->create([
            'name' => 'Martín', 'last_name' => 'Polanco Pineda', 'email' => 'martin-sua@datamid.test',
            'email_verified_at' => now(), 'password' => Hash::make('secret'), 'role_id' => $admin->role_id,
        ]);

        $this->actingAs($admin)->get(route('sua-backups.index'))
            ->assertOk()
            ->assertSeeHtml('<th scope="col" class="sua-w-coin">Coincidencia</th>')
            ->assertSee(['Cuenta del CRM: MARTÍN POLANCO PINEDA', 'Asignada', 'Ninguna cuenta del CRM se parece a esta carpeta', 'Sin cuenta'])
            ->assertSeeHtml('<span class="sua-dg">8</span><span class="sua-dg">6</span> %');
    }

    public function test_summary_rows_are_in_alphabetical_order(): void
    {
        $admin = $this->user('Administrador', 'admin-sua-resumen@datamid.test');
        $html = $this->actingAs($admin)->get(route('sua-backups.index'))->assertOk()->getContent();
        preg_match_all('/<div class="sua-stat"><span>([^<]+)<\/span>/u', $html, $matches);

        $this->assertSame(['Acceso correcto', 'Al día', 'Atrasados', 'Carpeta compartida', 'Equipos', 'Peso total', 'Respaldos', 'Sin respaldos', 'Último folio'], $matches[1]);
    }

    public function test_downloads_never_leave_the_shared_folder(): void
    {
        $admin = $this->user('Administrador', 'admin-sua-ruta@datamid.test');
        $catalog = app(SuaBackupCatalog::class);
        File::put(dirname($this->root).'/fuera-'.basename($this->root).'.txt', 'secreto');
        $this->file('desktop.ini', 'oculto', '2026-12-20 10:00');

        // Un respaldo suelto en la raíz sí se descarga (y queda en el historial sin usuario)
        $this->actingAs($admin)->get(route('sua-backups.download', $catalog->token('suelto.txt')))->assertOk()->assertDownload('suelto.txt');
        $this->assertSame('', \App\Models\SuaBackupEvent::query()->where('relative_path', 'suelto.txt')->value('machine'));

        // Nunca fuera de la carpeta compartida, ni los archivos ocultos de la raíz
        foreach (['desktop.ini', '../fuera-'.basename($this->root).'.txt', 'NO EXISTE/archivo.zip'] as $path) {
            $this->actingAs($admin)->get(route('sua-backups.download', $catalog->token($path)))->assertNotFound();
        }
        File::delete(dirname($this->root).'/fuera-'.basename($this->root).'.txt');
    }

    public function test_only_people_with_backup_access_can_open_it(): void
    {
        $intern = $this->user('Becario', 'becario-sua@datamid.test');
        $token = app(SuaBackupCatalog::class)->token('CARLOS JESUS CAMPOS YAH/RESPALDO SUA 21-12-2026.zip');

        $this->actingAs($intern)->get(route('sua-backups.index'))->assertForbidden();
        $this->actingAs($intern)->get(route('sua-backups.download', $token))->assertForbidden();
        $this->actingAs($intern)->get(route('section.guide', 'respaldos-sua'))->assertForbidden();
    }

    public function test_the_guide_pdf_downloads(): void
    {
        $admin = $this->user('Administrador', 'admin-sua-guia@datamid.test');

        $response = $this->actingAs($admin)->get(route('section.guide', 'respaldos-sua'));
        $response->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $response->getContent());
        $this->assertStringContainsString('respaldos-de-sua', (string) $response->headers->get('Content-Disposition'));
    }

    public function test_it_explains_when_the_folder_is_missing(): void
    {
        config()->set('sua-backups.root', $this->root.'/no-existe');
        $admin = $this->user('Administrador', 'admin-sua-sin@datamid.test');

        $this->actingAs($admin)->get(route('sua-backups.index'))
            ->assertOk()
            ->assertSee(['No se pudo acceder a la carpeta de SUA', 'Sin acceso']);
    }
}
