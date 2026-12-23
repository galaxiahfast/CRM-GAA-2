<?php

namespace Tests\Feature;

use App\Livewire\Backups\SuaBackups;
use App\Models\Role;
use App\Models\SuaBackupEntry;
use App\Models\SuaBackupEvent;
use App\Models\SuaBackupFolio;
use App\Models\User;
use App\Services\Backups\SuaBackupCatalog;
use App\Services\Backups\SuaBackupMonitor;
use App\Services\Backups\SuaUsbDrives;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;
use Livewire\Livewire;
use Tests\TestCase;

/** Renombrado con fecha y folio e historial de la carpeta de SUA. Siempre sobre una carpeta temporal. */
class SuaBackupMonitorTest extends TestCase
{
    use RefreshDatabase;

    private string $root;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(now()->setDate(2026, 12, 22)->setTime(18, 0));
        $this->root = storage_path('framework/testing/sua-watch-'.uniqid());
        config()->set('sua-backups.root', $this->root);
        config()->set('sua-backups.cache_seconds', 0);
        config()->set('sua-backups.watch.rename', true);
        config()->set('sua-backups.watch.settle_seconds', 120);
        config()->set('sua-backups.watch.stable_wait_seconds', 0);
        config()->set('time-control.timezone', 'America/Mexico_City');

        // Axel respalda directo en su carpeta; Martín, por empresa y mes; y hay uno suelto en la raíz
        $this->file('AXEL BLADIMIR DZUL PAT/RESPSUA.TBK', 'axel', '2026-12-22 15:08');
        $this->file('MARTIN GEOVANY POLANCO PINEDA/ALUNA/11.-NOVIEMBRE/RESPSUA.TBK', 'aluna', '2026-11-06 16:14');
        $this->file('MARTIN GEOVANY POLANCO PINEDA/VIVA ZAPATA/1.-ENERO/RESPSUA.TBK', 'viva zapata', '2026-03-02 14:52');
        $this->file('MARTIN GEOVANY POLANCO PINEDA/notas.txt', 'no es de SUA', '2026-12-01 12:00');
        $this->file('RESPSUA.TBK', 'suelto', '2026-12-22 14:32');

        $this->app->instance(SuaUsbDrives::class, new class extends SuaUsbDrives
        {
            public function detect(bool $fresh = false): array
            {
                return [];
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
        // Las horas de la prueba son de UTC (la zona de la aplicación en las pruebas)
        touch($path, strtotime($modified.' UTC'));
    }

    private function files(): array
    {
        return collect(File::allFiles($this->root))
            ->map(fn ($file) => str_replace('\\', '/', $file->getRelativePathname()))
            ->sort()->values()->all();
    }

    private function monitor(): SuaBackupMonitor
    {
        return app(SuaBackupMonitor::class);
    }

    private function admin(): User
    {
        $role = Role::query()->firstOrCreate(['role' => 'Administrador'], ['permission_profile' => Role::PROFILE_ADMINISTRATOR]);

        return User::query()->create([
            'name' => 'Admin', 'last_name' => 'Prueba', 'email' => 'admin-sua@example.test', 'email_verified_at' => now(),
            'password' => Hash::make('secret'), 'role_id' => $role->id,
        ]);
    }

    public function test_every_respsua_is_renamed_with_its_date_and_a_folio_and_nothing_is_deleted(): void
    {
        $result = $this->monitor()->run();

        // Del más antiguo al más nuevo; la fecha es la del respaldo en la hora de México
        $this->assertSame([
            '2026-12-22_F00003_RESPSUA.TBK',
            'AXEL BLADIMIR DZUL PAT/2026-12-22_F00004_RESPSUA.TBK',
            'MARTIN GEOVANY POLANCO PINEDA/ALUNA/11.-NOVIEMBRE/2026-11-06_F00002_RESPSUA.TBK',
            'MARTIN GEOVANY POLANCO PINEDA/VIVA ZAPATA/1.-ENERO/2026-03-02_F00001_RESPSUA.TBK',
            'MARTIN GEOVANY POLANCO PINEDA/notas.txt',
        ], $this->files());
        $this->assertSame('viva zapata', File::get($this->root.'/MARTIN GEOVANY POLANCO PINEDA/VIVA ZAPATA/1.-ENERO/2026-03-02_F00001_RESPSUA.TBK'));
        $this->assertCount(4, $result['renamed']);

        $this->assertSame(4, SuaBackupFolio::query()->count());
        $folio = SuaBackupFolio::query()->where('folio', 2)->firstOrFail();
        $this->assertSame('MARTIN GEOVANY POLANCO PINEDA', $folio->machine);
        $this->assertSame('MARTIN GEOVANY POLANCO PINEDA/ALUNA/11.-NOVIEMBRE/RESPSUA.TBK', $folio->original_path);

        // El inicio del historial registra lo que ya había (sin un «Respaldo nuevo» por cada archivo) y cada renombrado
        $this->assertSame(1, SuaBackupEvent::query()->where('type', SuaBackupEvent::STARTED)->count());
        $this->assertSame(0, SuaBackupEvent::query()->where('type', SuaBackupEvent::ADDED)->count());
        $this->assertSame(4, SuaBackupEvent::query()->where('type', SuaBackupEvent::RENAMED)->count());
        $loose = SuaBackupEvent::query()->where('type', SuaBackupEvent::RENAMED)->where('folio', 3)->firstOrFail();
        $this->assertSame('', $loose->machine);
        $this->assertSame('RESPSUA.TBK', $loose->previous_path);

        // La siguiente revisión no ve nada desaparecido (los renombrados no son archivos borrados)
        $this->monitor()->run();
        $this->assertSame(0, SuaBackupEvent::query()->whereIn('type', [SuaBackupEvent::MISSING, SuaBackupEvent::ADDED])->count());
    }

    public function test_a_backup_still_being_written_waits_for_the_next_check(): void
    {
        $this->file('AXEL BLADIMIR DZUL PAT/EMPRESA/RESPSUA.TBK', 'se está escribiendo', '2026-12-22 17:59');
        $this->monitor()->run();

        $this->assertFileExists($this->root.'/AXEL BLADIMIR DZUL PAT/EMPRESA/RESPSUA.TBK');
        $this->assertFalse(SuaBackupEntry::query()->where('relative_path', 'AXEL BLADIMIR DZUL PAT/EMPRESA/RESPSUA.TBK')->exists());

        $this->travel(3)->minutes();
        $this->monitor()->run();

        $this->assertFileExists($this->root.'/AXEL BLADIMIR DZUL PAT/EMPRESA/2026-12-22_F00005_RESPSUA.TBK');
        $this->assertSame(1, SuaBackupEvent::query()->where('type', SuaBackupEvent::ADDED)->count());
    }

    public function test_folios_never_repeat_one_already_in_the_folder(): void
    {
        $this->file('AXEL BLADIMIR DZUL PAT/2026-12-01_F00040_RESPSUA.TBK', 'renombrado antes', '2026-12-01 12:00');
        $this->monitor()->run();

        $this->assertFileExists($this->root.'/AXEL BLADIMIR DZUL PAT/2026-12-22_F00044_RESPSUA.TBK');
        $this->assertFileExists($this->root.'/AXEL BLADIMIR DZUL PAT/2026-12-01_F00040_RESPSUA.TBK');
        $this->assertSame(44, (int) SuaBackupFolio::query()->max('folio'));
    }

    public function test_the_history_tells_what_appeared_changed_moved_and_disappeared(): void
    {
        config()->set('sua-backups.watch.rename', false);
        $this->monitor()->run();

        // Alguien guardó encima, otro movió un respaldo, otro borró uno y se creó una carpeta nueva
        $this->file('AXEL BLADIMIR DZUL PAT/RESPSUA.TBK', 'axel nuevo y más grande', '2026-12-22 16:30');
        File::ensureDirectoryExists($this->root.'/MARTIN GEOVANY POLANCO PINEDA/ALUNA/12.-DICIEMBRE');
        rename($this->root.'/MARTIN GEOVANY POLANCO PINEDA/ALUNA/11.-NOVIEMBRE/RESPSUA.TBK', $this->root.'/MARTIN GEOVANY POLANCO PINEDA/ALUNA/12.-DICIEMBRE/RESPSUA.TBK');
        File::delete($this->root.'/MARTIN GEOVANY POLANCO PINEDA/notas.txt');
        $this->file('CARLOS JESUS CAMPOS YAH/RESPSUA.TBK', 'carlos', '2026-12-22 15:14');
        $this->monitor()->run();

        $types = SuaBackupEvent::query()->where('type', '!=', SuaBackupEvent::STARTED)->pluck('type', 'relative_path')->all();
        $this->assertSame(SuaBackupEvent::CHANGED, $types['AXEL BLADIMIR DZUL PAT/RESPSUA.TBK']);
        $this->assertSame(SuaBackupEvent::MOVED, $types['MARTIN GEOVANY POLANCO PINEDA/ALUNA/12.-DICIEMBRE/RESPSUA.TBK']);
        $this->assertSame(SuaBackupEvent::MISSING, $types['MARTIN GEOVANY POLANCO PINEDA/notas.txt']);
        $this->assertSame(SuaBackupEvent::ADDED, $types['CARLOS JESUS CAMPOS YAH/RESPSUA.TBK']);
        $this->assertSame(SuaBackupEvent::FOLDER_ADDED, $types['CARLOS JESUS CAMPOS YAH']);
        $this->assertSame(SuaBackupEvent::FOLDER_ADDED, $types['MARTIN GEOVANY POLANCO PINEDA/ALUNA/12.-DICIEMBRE']);
        $this->assertSame('MARTIN GEOVANY POLANCO PINEDA', SuaBackupEvent::query()->where('type', SuaBackupEvent::MOVED)->value('machine'));
        $this->assertStringContainsString('Se guardó encima', SuaBackupEvent::query()->where('type', SuaBackupEvent::CHANGED)->value('message'));

        // Si vuelve a aparecer, se anota
        $this->file('MARTIN GEOVANY POLANCO PINEDA/notas.txt', 'no es de SUA', '2026-12-01 12:00');
        $this->monitor()->run();
        $this->assertSame(1, SuaBackupEvent::query()->where('type', SuaBackupEvent::RESTORED)->count());
    }

    public function test_nothing_is_reported_missing_when_a_folder_or_the_share_cannot_be_read(): void
    {
        config()->set('sua-backups.watch.rename', false);
        $this->monitor()->run();

        // Martín se queda sin permiso: no se da por borrado lo que hay dentro, solo se avisa una vez
        $blocked = new class(app(SuaBackupCatalog::class)) extends SuaBackupMonitor
        {
            protected function entries(string $path): ?array
            {
                return str_ends_with(str_replace('\\', '/', $path), 'MARTIN GEOVANY POLANCO PINEDA') ? null : parent::entries($path);
            }
        };
        $blocked->run();
        $blocked->run();
        $this->assertSame(1, SuaBackupEvent::query()->where('type', SuaBackupEvent::DENIED)->count());
        $this->assertSame(0, SuaBackupEvent::query()->whereIn('type', [SuaBackupEvent::MISSING, SuaBackupEvent::FOLDER_MISSING])->count());

        $this->monitor()->run();
        $this->assertSame(1, SuaBackupEvent::query()->where('type', SuaBackupEvent::READABLE)->count());

        // Sin la carpeta compartida: un aviso, y nada desaparece
        config()->set('sua-backups.root', $this->root.'-no-existe');
        $this->monitor()->run();
        $this->monitor()->run();
        $this->assertSame(1, SuaBackupEvent::query()->where('type', SuaBackupEvent::OFFLINE)->count());
        config()->set('sua-backups.root', $this->root);
        $this->monitor()->run();
        $this->assertSame(1, SuaBackupEvent::query()->where('type', SuaBackupEvent::ONLINE)->count());
        $this->assertSame(0, SuaBackupEvent::query()->whereIn('type', [SuaBackupEvent::MISSING, SuaBackupEvent::FOLDER_MISSING])->count());
    }

    public function test_a_file_that_cannot_be_renamed_is_kept_and_reported_once(): void
    {
        $failing = new class(app(SuaBackupCatalog::class)) extends SuaBackupMonitor
        {
            protected function move(string $from, string $to, ?string &$error = null): bool
            {
                $error = 'Está abierto.';

                return false;
            }
        };
        $failing->run();
        $failing->run();

        $this->assertFileExists($this->root.'/AXEL BLADIMIR DZUL PAT/RESPSUA.TBK');
        $this->assertSame(0, SuaBackupFolio::query()->count());
        $this->assertSame(4, SuaBackupEvent::query()->where('type', SuaBackupEvent::RENAME_FAILED)->count());

        // Cuando ya se puede, toma el primer folio (los intentos fallidos no gastan folios)
        $this->monitor()->run();
        $this->assertFileExists($this->root.'/MARTIN GEOVANY POLANCO PINEDA/VIVA ZAPATA/1.-ENERO/2026-03-02_F00001_RESPSUA.TBK');
    }

    public function test_a_dry_run_changes_nothing(): void
    {
        $before = $this->files();
        $this->artisan('sua-backups:watch', ['--dry-run' => true])
            ->expectsOutputToContain('Prueba: no se renombró nada')
            ->assertSuccessful();

        $this->assertSame($before, $this->files());
        $this->assertSame(0, SuaBackupEvent::query()->count());
        $this->assertSame(0, SuaBackupEntry::query()->count());
        $this->assertSame(0, SuaBackupFolio::query()->count());
    }

    public function test_the_watch_is_only_scheduled_where_it_is_enabled(): void
    {
        $this->assertFalse((bool) config('sua-backups.watch.enabled'));
        Artisan::call('schedule:list');
        $this->assertStringNotContainsString('sua-backups:watch', Artisan::output());
    }

    public function test_the_page_shows_folio_company_history_and_loose_files_and_downloads_as_respsua(): void
    {
        $this->monitor()->run();
        $admin = $this->admin();
        $catalog = app(SuaBackupCatalog::class)->forRoot($this->root);
        $martin = collect($catalog->catalog(true)['machines'])->firstWhere('name', 'MARTIN GEOVANY POLANCO PINEDA');
        $aluna = collect($martin['backups'])->firstWhere('folio', 2);
        $this->assertSame('ALUNA', $aluna['company']);
        $this->assertSame('2026-11-06', $aluna['date']);
        $this->assertNull(collect($martin['backups'])->firstWhere('name', 'notas.txt')['company']);

        $this->actingAs($admin);
        // Respaldos: un mes a la vez (por omisión el año y mes actuales), con un menú de años y otro de meses
        Livewire::test(SuaBackups::class, ['machine' => $martin['key']])
            ->assertSet('year', '2026')
            ->assertSet('month', '2026-12')
            ->assertSee(['Año de los respaldos', 'Mes de los respaldos', 'Diciembre', 'Noviembre', 'Marzo'])
            ->assertSee('notas.txt')
            ->assertDontSee('ALUNA')
            ->assertSee('Respaldo suelto en la raíz')
            ->assertSee('Último folio')
            ->assertDontSee('Renombrado con folio')
            ->set('month', '2026-11')
            ->assertSee(['F00002', 'ALUNA'])
            ->assertDontSee('notas.txt')
            // Historial: en su propio apartado, solo del periodo consultado (por omisión, esta semana)
            ->call('showSection', 'historial')
            ->assertSet('from', '2026-12-21')
            ->assertSet('to', '2026-12-22')
            ->assertSee(['Inicio del historial', 'Renombrado con folio', 'Raíz', 'Consultar historial'])
            ->assertDontSee(['la revisión automática está apagada', 'Se revisa cada minuto'])
            // Debajo del usuario, la ruta completa del archivo en el servidor; la fila muestra el globo y copia la ruta al dar clic
            ->assertSee($this->root.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, 'MARTIN GEOVANY POLANCO PINEDA/ALUNA/11.-NOVIEMBRE/2026-11-06_F00002_RESPSUA.TBK'))
            ->assertSee(['suaTip.show($event', 'suaTip.copy($event'], false)
            ->set('historyMachine', 'MARTIN GEOVANY POLANCO PINEDA')
            ->assertDontSee('Inicio del historial')
            ->assertSee('ALUNA/11.-NOVIEMBRE/2026-11-06_F00002_RESPSUA.TBK')
            ->set('from', '2026-12-31')
            ->set('to', '2026-12-01')
            ->call('consultHistory')
            ->assertSet('from', '2026-12-01')
            ->assertSet('to', '2026-12-31')
            ->set('from', '2026-01-01')
            ->set('to', '2026-01-31')
            ->call('consultHistory')
            ->assertSee('No hubo movimientos en este periodo');

        $this->get(route('sua-backups.download', $aluna['token']))
            ->assertOk()
            ->assertDownload('RESPSUA.TBK');
        $download = SuaBackupEvent::query()->where('type', SuaBackupEvent::DOWNLOADED)->firstOrFail();
        $this->assertSame($admin->id, $download->user_id);
        $this->assertSame(2, $download->folio);
        $this->assertSame('MARTIN GEOVANY POLANCO PINEDA', $download->machine);
        $this->assertSame(['2026-12-22_F00003_RESPSUA.TBK', 'AXEL BLADIMIR DZUL PAT/2026-12-22_F00004_RESPSUA.TBK'], array_slice($this->files(), 0, 2));
    }

    public function test_a_user_is_up_to_date_until_a_whole_month_passes_without_a_backup(): void
    {
        File::deleteDirectory($this->root);
        // Hoy es 22 de diciembre: el de noviembre sigue al día (el de diciembre puede hacerse hasta el 31); el de octubre no
        $this->file('AXEL BLADIMIR DZUL PAT/RESPSUA.TBK', 'nov', '2026-11-01 12:00');
        $this->file('CARLOS JESUS CAMPOS YAH/RESPSUA.TBK', 'oct', '2026-10-31 12:00');
        $this->file('MARTIN GEOVANY POLANCO PINEDA/RESPSUA.TBK', 'dic', '2026-12-02 12:00');

        $status = fn () => collect(app(SuaBackupCatalog::class)->catalog(true)['machines'])->pluck('status', 'name')->all();
        $this->assertSame(['AXEL BLADIMIR DZUL PAT' => 'ok', 'CARLOS JESUS CAMPOS YAH' => 'stale', 'MARTIN GEOVANY POLANCO PINEDA' => 'ok'], $status());

        // El 1 de enero, noviembre ya quedó un mes completo atrás
        $this->travelTo(now()->setDate(2027, 1, 1)->setTime(12, 0));
        $this->assertSame('stale', $status()['AXEL BLADIMIR DZUL PAT']);
        $this->assertSame('ok', $status()['MARTIN GEOVANY POLANCO PINEDA']);
    }

    public function test_each_user_shows_the_photo_of_their_crm_account_or_a_default_one(): void
    {
        $admin = $this->admin();
        $carlos = User::query()->create([
            'name' => 'CARLOS JESUS', 'last_name' => 'CAMPOS YAH', 'email' => 'carlos-sua@example.test', 'email_verified_at' => now(),
            'password' => Hash::make('secret'), 'role_id' => $admin->role_id,
        ]);
        File::ensureDirectoryExists($this->root.'/CARLOS JESUS CAMPOS YAH');

        $html = $this->actingAs($admin)->get(route('sua-backups.index'))->assertOk()->getContent();
        $this->assertStringContainsString('src="'.$carlos->avatarUrl().'"', $html);
        // Sin cuenta en el CRM: la ilustración por defecto, nunca las iniciales
        $this->assertSame(3, substr_count($html, 'class="sua-photo"'));
        $this->assertStringNotContainsString('sua-avatar', $html);
    }

    public function test_deleting_asks_for_password_and_authenticator_and_moves_the_file_to_the_trash(): void
    {
        $admin = $this->admin();
        $catalog = app(SuaBackupCatalog::class);
        $axel = collect($catalog->catalog(true)['machines'])->firstWhere('name', 'AXEL BLADIMIR DZUL PAT');
        $token = $axel['backups'][0]['token'];

        // Sin autenticación en dos pasos el diálogo se ve (con el aviso y el enlace al perfil), pero no se puede eliminar
        Livewire::actingAs($admin)->test(SuaBackups::class, ['machine' => $axel['key']])
            ->call('openDelete', $token)
            ->assertSet('deleteToken', $token)
            ->assertSee(['Mandar a la papelera', 'necesitas la autenticación en dos pasos', 'Activarla en mi perfil'])
            // Panel lateral como el de Organigrama, con pestañas Editar y Eliminar
            ->assertSeeHtml(['data-administration-modal="sua-file"', 'class="adm-tabs"', "switchFileTab('editar')"])
            ->assertSeeHtml(route('profile.show'))
            ->set('deletePassword', 'secret')->set('deleteTwoFactorCode', '123456')
            ->call('deleteBackup')
            ->assertHasErrors('deleteTwoFactorCode')
            ->assertSet('deleteToken', $token);
        $this->assertFileExists($this->root.'/AXEL BLADIMIR DZUL PAT/RESPSUA.TBK');

        $admin->forceFill(['two_factor_secret' => encrypt('SECRETO'), 'two_factor_confirmed_at' => now()])->save();
        $this->app->instance(TwoFactorAuthenticationProvider::class, new class implements TwoFactorAuthenticationProvider
        {
            public function generateSecretKey() { return 'SECRETO'; }

            public function qrCodeUrl($companyName, $companyEmail, $secret) { return ''; }

            public function verify($secret, $code) { return $secret === 'SECRETO' && $code === '123456'; }
        });

        $page = Livewire::actingAs($admin)->test(SuaBackups::class, ['machine' => $axel['key']])
            ->call('openDelete', $token)
            ->assertSet('deleteToken', $token)
            ->assertSee(['Mandar a la papelera', 'Código del autenticador'])
            ->set('deletePassword', 'equivocada')->set('deleteTwoFactorCode', '123456')
            ->call('deleteBackup')
            ->assertHasErrors('deletePassword')
            ->set('deletePassword', 'secret')->set('deleteTwoFactorCode', '000000')
            ->call('deleteBackup')
            ->assertHasErrors('deleteTwoFactorCode');
        $this->assertFileExists($this->root.'/AXEL BLADIMIR DZUL PAT/RESPSUA.TBK');

        $page->set('deleteTwoFactorCode', '123456')
            ->call('deleteBackup')
            ->assertHasNoErrors()
            ->assertSet('deleteToken', null)
            ->assertSee('a la papelera');

        // No se borra: queda en la papelera con su carpeta, y en el historial con quién lo eliminó
        $this->assertFileDoesNotExist($this->root.'/AXEL BLADIMIR DZUL PAT/RESPSUA.TBK');
        $this->assertSame('axel', File::get($this->root.'/.papelera/AXEL BLADIMIR DZUL PAT/RESPSUA.TBK'));
        $event = SuaBackupEvent::query()->where('type', SuaBackupEvent::DELETED)->firstOrFail();
        $this->assertSame($admin->id, $event->user_id);
        $this->assertSame('AXEL BLADIMIR DZUL PAT', $event->machine);
        // La papelera no es un usuario y la revisión automática no lo anota como «Ya no está»
        $this->assertNotContains('.papelera', array_column($catalog->catalog(true)['machines'], 'name'));
        $this->monitor()->run();
        $this->assertSame(0, SuaBackupEvent::query()->where('type', SuaBackupEvent::MISSING)->count());

        // Un respaldo suelto en la raíz también va a la papelera (a su raíz) y queda sin usuario en el historial
        $loose = $catalog->catalog(true)['loose'][0];
        Livewire::actingAs($admin)->test(SuaBackups::class)
            ->call('openDelete', $loose['token'])
            ->assertSet('deleteToken', $loose['token'])
            ->assertSee(['Mandar a la papelera', $loose['name'], 'Respaldo suelto en la raíz'])
            ->set('deletePassword', 'secret')->set('deleteTwoFactorCode', '123456')
            ->call('deleteBackup')
            ->assertHasNoErrors()
            ->assertSet('deleteToken', null);
        $this->assertFileDoesNotExist($this->root.'/'.$loose['name']);
        $this->assertSame('suelto', File::get($this->root.'/.papelera/'.$loose['name']));
        $this->assertSame('', SuaBackupEvent::query()->where('type', SuaBackupEvent::DELETED)->where('relative_path', $loose['name'])->value('machine'));
    }

    public function test_editing_replaces_the_file_and_keeps_the_old_one_in_the_trash(): void
    {
        $admin = $this->admin();
        // Primero la revisión automática (renombra con folio); se reemplaza el respaldo ya renombrado
        $this->monitor()->run();
        $catalog = app(SuaBackupCatalog::class);
        $axel = collect($catalog->catalog(true)['machines'])->firstWhere('name', 'AXEL BLADIMIR DZUL PAT');
        $backup = $axel['backups'][0];
        $path = $this->root.'/AXEL BLADIMIR DZUL PAT/'.$backup['name'];
        $this->twoFactor($admin);

        $page = Livewire::actingAs($admin)->test(SuaBackups::class, ['machine' => $axel['key']])
            ->assertSeeHtml("openReplace('".$backup['token']."')")
            ->call('openReplace', $backup['token'])
            ->assertSet('replaceToken', $backup['token'])
            ->assertSee(['Reemplazar el archivo', 'Archivo nuevo', 'conserva su fecha y folio', 'Respaldo de AXEL BLADIMIR DZUL PAT'])
            // Las pestañas cambian entre Eliminar y Editar con el mismo archivo
            ->call('switchFileTab', 'eliminar')
            ->assertSet('deleteToken', $backup['token'])->assertSet('replaceToken', null)
            ->assertSee('Mandar a la papelera')
            ->call('switchFileTab', 'editar')
            ->assertSet('replaceToken', $backup['token'])->assertSet('deleteToken', null)
            // Debe ser del mismo tipo que el que reemplaza
            ->set('replaceFile', UploadedFile::fake()->createWithContent('otro.zip', 'zip'))
            ->set('deletePassword', 'secret')->set('deleteTwoFactorCode', '123456')
            ->call('replaceBackup')
            ->assertHasErrors('replaceFile');
        $this->assertSame('axel', File::get($path));

        $page->set('replaceFile', UploadedFile::fake()->createWithContent('RESPSUA.TBK', 'axel nuevo'))
            ->call('replaceBackup')
            ->assertHasNoErrors()
            ->assertSet('replaceToken', null)
            ->assertSee('Se reemplazó');

        // El nuevo queda con el mismo nombre y el anterior en la papelera; el historial dice quién lo reemplazó
        $this->assertSame('axel nuevo', File::get($path));
        $this->assertSame('axel', File::get($this->root.'/.papelera/AXEL BLADIMIR DZUL PAT/'.$backup['name']));
        $event = SuaBackupEvent::query()->where('type', SuaBackupEvent::REPLACED)->firstOrFail();
        $this->assertSame($admin->id, $event->user_id);
        $this->assertSame('AXEL BLADIMIR DZUL PAT', $event->machine);
        // La revisión automática no lo cuenta como «Archivo sustituido»
        $this->monitor()->run();
        $this->assertSame(0, SuaBackupEvent::query()->where('type', SuaBackupEvent::CHANGED)->count());
    }

    private function twoFactor(User $user): void
    {
        $user->forceFill(['two_factor_secret' => encrypt('SECRETO'), 'two_factor_confirmed_at' => now()])->save();
        $this->app->instance(TwoFactorAuthenticationProvider::class, new class implements TwoFactorAuthenticationProvider
        {
            public function generateSecretKey() { return 'SECRETO'; }

            public function qrCodeUrl($companyName, $companyEmail, $secret) { return ''; }

            public function verify($secret, $code) { return $secret === 'SECRETO' && $code === '123456'; }
        });
    }

    public function test_backup_dates_use_mexico_time_not_utc(): void
    {
        File::deleteDirectory($this->root);
        // 1 de diciembre a las 03:00 UTC = 30 de noviembre a las 21:00 en México
        $this->file('AXEL BLADIMIR DZUL PAT/RESPSUA.TBK', 'nov', '2026-12-01 03:00');

        $backup = collect(app(SuaBackupCatalog::class)->catalog(true)['machines'])->firstWhere('name', 'AXEL BLADIMIR DZUL PAT')['backups'][0];
        $this->assertSame('2026-11-30', $backup['date']);
        $this->assertSame('2026-11-30 21:00', $backup['modified_at']);
    }

    public function test_backups_open_on_the_current_year_and_month_and_can_go_back(): void
    {
        $admin = $this->admin();
        $martin = collect(app(SuaBackupCatalog::class)->catalog(true)['machines'])->firstWhere('name', 'MARTIN GEOVANY POLANCO PINEDA');
        $this->travelTo(now()->setDate(2027, 1, 10)->setTime(12, 0));

        // En enero de 2027 todavía no hay respaldos: se abre enero vacío y el menú de años lleva 2027 y 2026
        $page = Livewire::actingAs($admin)->test(SuaBackups::class, ['machine' => $martin['key']])
            ->assertSet('year', '2027')
            ->assertSet('month', '2027-01')
            ->assertSee('Sin respaldos en enero de 2027')
            ->assertSee(['2027', '2026']);

        // Al elegir 2026 se abre su mes más reciente con respaldos
        $page->set('year', '2026')
            ->assertSet('month', '2026-12')
            ->assertDontSee('Sin respaldos en')
            ->set('month', '2026-11')
            ->assertSee('ALUNA');
    }
}

