<?php

namespace Tests\Feature;

use App\Livewire\Backups\SuaBackups;
use App\Models\Role;
use App\Models\SuaBackupEvent;
use App\Models\User;
use App\Services\Backups\SuaBackupMonitor;
use App\Services\Backups\SuaFileManager;
use App\Services\Backups\SuaUsbDrives;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

/** Respaldos de SUA › Archivos: entrar a carpetas, crear, subir, mover y mandar a la papelera. Siempre sobre una carpeta temporal. */
class SuaFileManagerTest extends TestCase
{
    use RefreshDatabase;

    private string $root;

    private const MARTIN = 'MARTIN GEOVANY POLANCO PINEDA';

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(now()->setDate(2026, 12, 22)->setTime(18, 0));
        $this->root = storage_path('framework/testing/sua-files-'.uniqid());
        config()->set('sua-backups.root', $this->root);
        config()->set('sua-backups.cache_seconds', 0);
        config()->set('sua-backups.watch.settle_seconds', 120);
        config()->set('sua-backups.watch.stable_wait_seconds', 0);
        // La revisión automática solo lleva el inventario (sin renombrar con folio): así se ve qué anota y qué no
        config()->set('sua-backups.watch.rename', false);
        config()->set('time-control.timezone', 'America/Mexico_City');

        $this->file('AXEL BLADIMIR DZUL PAT/RESPSUA.TBK', 'axel', '2026-12-22 15:08');
        $this->file(self::MARTIN.'/ALUNA/11.-NOVIEMBRE/2026-11-06_F00002_RESPSUA.TBK', 'aluna', '2026-11-06 16:14');
        $this->file(self::MARTIN.'/VIVA ZAPATA/1.-ENERO/RESPSUA.TBK', 'viva zapata', '2026-03-02 14:52');
        $this->file(self::MARTIN.'/desktop.ini', 'oculto', '2026-12-01 12:00');
        $this->file('.papelera/viejo.TBK', 'en la papelera', '2026-12-01 12:00');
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
        touch($path, strtotime($modified.' UTC'));
    }

    private function admin(): User
    {
        $role = Role::query()->firstOrCreate(['role' => 'Administrador'], ['permission_profile' => Role::PROFILE_ADMINISTRATOR]);

        return User::query()->create([
            'name' => 'Admin', 'last_name' => 'Prueba', 'email' => 'admin-sua-files@example.test', 'email_verified_at' => now(),
            'password' => Hash::make('secret'), 'role_id' => $role->id,
        ]);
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

    private function page(User $user)
    {
        return Livewire::actingAs($user)->test(SuaBackups::class);
    }

    public function test_the_shared_folder_is_browsed_like_windows_explorer(): void
    {
        $page = $this->page($this->admin())
            ->assertSee(['Subir archivos', 'Carpeta de SUA', 'Recórrela como en el Explorador de Windows', 'Carpeta nueva', 'arrastra los respaldos a la tabla o encima de una carpeta', 'piden tu contraseña y el código del autenticador', 'Copiar la ruta', 'AXEL BLADIMIR DZUL PAT', self::MARTIN, 'RESPSUA.TBK'])
            // La papelera y los archivos ocultos no se ven
            ->assertDontSee('viejo.TBK')
            // Sin los recuadros de datos ni el recuadro para arrastrar
            ->assertDontSee(['Tope por archivo', 'Arrastra aquí los respaldos']);
        $this->assertSame(['AXEL BLADIMIR DZUL PAT', self::MARTIN], array_column($page->viewData('browse')['folders'], 'name'));

        // La ruta se escribe como en la barra de dirección: completa, empezando con el nombre de la carpeta compartida o solo lo de adentro
        $base = basename(str_replace('\\', '/', $this->root));
        $page->call('goTo', $this->root.'\\'.self::MARTIN.'\\ALUNA')->assertSet('folder', self::MARTIN.'/ALUNA')
            ->call('goTo', $base.'\\AXEL BLADIMIR DZUL PAT')->assertSet('folder', 'AXEL BLADIMIR DZUL PAT')
            ->call('goTo', mb_strtolower(self::MARTIN).'/aluna/11.-noviembre/')->assertSet('folder', self::MARTIN.'/ALUNA/11.-NOVIEMBRE')
            ->call('goTo', $base)->assertSet('folder', '')
            // Una que no existe (o fuera de la carpeta compartida) no cambia de carpeta y avisa
            ->call('openFolder', self::MARTIN);
        foreach ([self::MARTIN.'\\NO EXISTE', 'C:\\Windows', '..\\..', '.papelera'] as $wrong) {
            $page->call('goTo', $wrong)->assertSet('folder', self::MARTIN)->assertSet('errorTitle', 'No se pudo abrir la carpeta');
        }
        $page->call('goTo', '');
        $this->assertSame('', $page->get('folder'));

        // Se entra a una carpeta: la ruta para regresar y lo que tiene, primero las carpetas
        // (Atrás también recuerda las rutas escritas; desde aquí se empieza sin historial)
        $page->set('trail', [])->call('openFolder', self::MARTIN)
            ->assertSet('folder', self::MARTIN)
            ->assertSeeInOrder(['ALUNA', 'VIVA ZAPATA'])
            ->assertSee(['<span class="sua-dg">1</span> elemento</span>', 'Abrir la carpeta ALUNA'], false)
            ->assertDontSee('desktop.ini')
            ->call('openFolder', self::MARTIN.'/ALUNA/11.-NOVIEMBRE')
            ->assertSee(['2026-11-06_F00002_RESPSUA.TBK', 'suaTip.copy($event'])
            ->assertSeeInOrder(['SUA', self::MARTIN, 'ALUNA', '11.-NOVIEMBRE'], false)
            // Subir un nivel y Atrás, como en el Explorador
            ->call('goUp')->assertSet('folder', self::MARTIN.'/ALUNA')
            ->call('goBack')->assertSet('folder', self::MARTIN.'/ALUNA/11.-NOVIEMBRE')
            ->call('goBack')->assertSet('folder', self::MARTIN)
            ->call('goBack')->assertSet('folder', '')->assertSet('trail', [])
            ->call('goBack')->assertSet('folder', '')
            ->call('goUp')->assertSet('folder', '')
            // La casa lleva a SUA, con las carpetas de todos, desde donde sea
            ->call('openFolder', self::MARTIN.'/ALUNA/11.-NOVIEMBRE')->call('goHome')->assertSet('folder', '')
            ->assertSee(['AXEL BLADIMIR DZUL PAT', self::MARTIN]);

        // Nunca fuera de la carpeta compartida ni dentro de la papelera
        foreach (['../', self::MARTIN.'/../..', '.papelera', 'C:\\Windows'] as $outside) {
            $page->call('openFolder', $outside)->assertSet('folder', '')->assertSet('errorTitle', 'No se pudo abrir la carpeta');
        }
        // Una carpeta que ya no está (en la dirección de la página) abre la más cercana que siga
        Livewire::actingAs($this->admin2())->withQueryParams(['carpeta' => self::MARTIN.'/NO EXISTE'])
            ->test(SuaBackups::class)
            ->assertSet('folder', self::MARTIN)
            ->assertSet('errorTitle', 'La carpeta ya no está');
    }

    private function admin2(): User
    {
        return User::query()->where('email', 'admin-sua-files@example.test')->first() ?? $this->admin();
    }

    public function test_a_folder_is_created_without_a_password_and_with_a_valid_name(): void
    {
        $admin = $this->admin();
        $page = $this->page($admin)->call('openFolder', self::MARTIN)
            ->call('openNewFolder')
            ->assertSet('fileAction', 'carpeta')
            ->assertSee(['Crear una carpeta', 'Dentro de '.$this->root])
            ->assertDontSee('Código del autenticador');

        foreach (['', '   ', 'ALUNA', 'MAL/NOMBRE', 'con:dos puntos', '.oculta', 'CON'] as $bad) {
            $page->set('newFolderName', $bad)->call('createFolder')->assertHasErrors('newFolderName');
        }
        $this->assertDirectoryDoesNotExist($this->root.'/'.self::MARTIN.'/MAL');

        $page->set('newFolderName', '  MEXICO   PACIFIC ')->call('createFolder')
            ->assertHasNoErrors()
            ->assertSet('fileAction', null)
            ->assertSee(['Se creó la carpeta MEXICO PACIFIC', 'MEXICO PACIFIC']);
        $this->assertDirectoryExists($this->root.'/'.self::MARTIN.'/MEXICO PACIFIC');
        $event = SuaBackupEvent::query()->where('type', SuaBackupEvent::FOLDER_ADDED)->sole();
        $this->assertSame([self::MARTIN, self::MARTIN.'/MEXICO PACIFIC', $admin->id], [$event->machine, $event->relative_path, $event->user_id]);

        // Icono de agregar de una fila: la carpeta se crea dentro de esa carpeta, sin entrar a ella
        $page->assertSee(['Agregar en la carpeta ALUNA', 'data-testid="sua-add"'], false)
            ->call('openNewFolder', self::MARTIN.'/ALUNA')
            ->assertSet('newFolderParent', self::MARTIN.'/ALUNA')
            ->assertSee('Dentro de '.$this->root.DIRECTORY_SEPARATOR.self::MARTIN.DIRECTORY_SEPARATOR.'ALUNA')
            ->set('newFolderName', '12.-DICIEMBRE')->call('createFolder')
            ->assertHasNoErrors()->assertSet('folder', self::MARTIN)->assertSet('newFolderParent', '');
        $this->assertDirectoryExists($this->root.'/'.self::MARTIN.'/ALUNA/12.-DICIEMBRE');
        // Una carpeta que no existe (o fuera) no abre el panel
        $page->call('openNewFolder', '../afuera')->assertSet('fileAction', null)->assertSet('errorTitle', 'No se pudo crear la carpeta');
    }

    public function test_backups_are_uploaded_to_the_open_folder_and_never_over_another_file(): void
    {
        $admin = $this->admin();
        // La revisión automática ya lleva inventario: lo que sube el CRM no lo vuelve a anotar como «Respaldo nuevo»
        app(SuaBackupMonitor::class)->run();
        $page = $this->page($admin)->call('openFolder', 'AXEL BLADIMIR DZUL PAT');

        $page->set('uploads', [
            UploadedFile::fake()->createWithContent('RESPSUA.TBK', 'axel nuevo'),
            UploadedFile::fake()->createWithContent('RESPALDO DICIEMBRE.zip', 'zip'),
            UploadedFile::fake()->createWithContent('programa.exe', 'no'),
        ])
            ->assertSet('uploads', [])
            ->assertSee(['Se subieron 2 archivos', 'se guardó como RESPSUA (2).TBK', 'RESPALDO DICIEMBRE.zip'])
            ->assertSet('errorTitle', 'No se pudo subir un archivo');
        $this->assertStringContainsString('programa.exe', $page->get('errorMessage'));

        // El que ya estaba no se tocó; el nuevo quedó con otro nombre y el .exe no se subió
        $folder = $this->root.'/AXEL BLADIMIR DZUL PAT';
        $this->assertSame('axel', File::get($folder.'/RESPSUA.TBK'));
        $this->assertSame('axel nuevo', File::get($folder.'/RESPSUA (2).TBK'));
        $this->assertSame('zip', File::get($folder.'/RESPALDO DICIEMBRE.zip'));
        $this->assertFileDoesNotExist($folder.'/programa.exe');
        $uploaded = SuaBackupEvent::query()->where('type', SuaBackupEvent::UPLOADED)->orderBy('id')->get();
        $this->assertSame(['AXEL BLADIMIR DZUL PAT/RESPSUA (2).TBK', 'AXEL BLADIMIR DZUL PAT/RESPALDO DICIEMBRE.zip'], $uploaded->pluck('relative_path')->all());
        $this->assertSame([$admin->id], $uploaded->pluck('user_id')->unique()->values()->all());

        // Soltados encima de una carpeta de la tabla: van a esa carpeta (y la siguiente subida, otra vez a la abierta)
        $page->call('openFolder', self::MARTIN)
            ->set('uploadTarget', self::MARTIN.'/ALUNA')
            ->set('uploads', [UploadedFile::fake()->createWithContent('RESPSUA.TBK', 'en aluna')])
            ->assertSet('uploadTarget', '')
            ->assertSee('Se subió RESPSUA.TBK a '.$this->root.DIRECTORY_SEPARATOR.self::MARTIN.DIRECTORY_SEPARATOR.'ALUNA.');
        $this->assertSame('en aluna', File::get($this->root.'/'.self::MARTIN.'/ALUNA/RESPSUA.TBK'));
        $page->set('uploads', [UploadedFile::fake()->createWithContent('LEEME.txt', 'aqui')]);
        $this->assertSame('aqui', File::get($this->root.'/'.self::MARTIN.'/LEEME.txt'));
        // Nunca fuera de la carpeta compartida
        $page->set('uploadTarget', '../afuera')->set('uploads', [UploadedFile::fake()->createWithContent('x.TBK', 'x')])
            ->assertSet('errorTitle', 'No se pudo subir un archivo');
        $this->assertFileDoesNotExist(dirname($this->root).'/afuera/x.TBK');

        $this->travel(1)->days();
        app(SuaBackupMonitor::class)->run();
        $this->assertSame(0, SuaBackupEvent::query()->where('type', SuaBackupEvent::ADDED)->count());
    }

    public function test_the_row_tabs_switch_inside_the_same_panel_without_redrawing_it(): void
    {
        $admin = $this->admin();
        app(SuaBackupMonitor::class)->run();
        $page = $this->page($admin)->call('openFolder', self::MARTIN)
            ->call('openFileAction', 'mover', self::MARTIN.'/VIVA ZAPATA')
            ->assertSee(['data-testid="sua-file-mover"', 'wire:key="sua-file-drawer"'], false)
            ->call('switchFileAction', 'editar')
            ->assertSet('fileAction', 'editar')->assertSet('fileTarget', self::MARTIN.'/VIVA ZAPATA')
            ->assertSee(['data-testid="sua-file-editar"', 'wire:key="sua-file-drawer"'], false)->assertDontSee('data-testid="sua-file-mover"', false)
            ->call('switchFileAction', 'eliminar')
            ->assertSet('fileAction', 'eliminar')
            ->assertSee(['data-testid="sua-file-eliminar"', 'wire:key="sua-file-drawer"'], false)->assertDontSee('data-testid="sua-file-editar"', false)
            ->call('switchFileAction', 'mover')
            ->assertSee('data-testid="sua-file-mover"', false);
        // El panel conserva su llave al cambiar de pestaña (así Livewire no lo quita y lo vuelve a poner, que hacía parpadear el fondo)
        $this->assertSame(1, substr_count($page->html(), 'wire:key="sua-file-drawer"'));
    }

    public function test_moving_asks_for_password_and_authenticator_and_never_into_itself_or_over_something(): void
    {
        $admin = $this->admin();
        app(SuaBackupMonitor::class)->run();
        $page = $this->page($admin)->call('openFolder', self::MARTIN)
            ->call('openFileAction', 'mover', self::MARTIN.'/VIVA ZAPATA')
            ->assertSet('fileAction', 'mover')
            ->assertSee(['Mover a otra carpeta', 'Código del autenticador', 'sua-needs-2fa'], false)
            // A dónde: cualquier carpeta menos la suya, ella misma y las de adentro
            ->assertSee('Buscar carpeta');
        $this->assertSame(['/', 'AXEL BLADIMIR DZUL PAT', self::MARTIN.'/ALUNA', self::MARTIN.'/ALUNA/11.-NOVIEMBRE'], array_column($page->viewData('moveOptions'), 'value'));

        // Sin la autenticación en dos pasos no se mueve
        $page->set('moveTo', 'AXEL BLADIMIR DZUL PAT')->set('deletePassword', 'secret')->set('deleteTwoFactorCode', '123456')
            ->call('moveItem')->assertHasErrors('deleteTwoFactorCode');
        $this->assertDirectoryExists($this->root.'/'.self::MARTIN.'/VIVA ZAPATA');

        $this->twoFactor($admin);
        $page->set('deleteTwoFactorCode', '000000')->call('moveItem')->assertHasErrors('deleteTwoFactorCode');
        $page->set('deleteTwoFactorCode', '123456')->call('moveItem')
            ->assertHasNoErrors()
            ->assertSet('fileAction', null)
            ->assertSee('Se movió la carpeta VIVA ZAPATA a '.$this->root.DIRECTORY_SEPARATOR.'AXEL BLADIMIR DZUL PAT');
        $this->assertSame('viva zapata', File::get($this->root.'/AXEL BLADIMIR DZUL PAT/VIVA ZAPATA/1.-ENERO/RESPSUA.TBK'));
        $this->assertDirectoryDoesNotExist($this->root.'/'.self::MARTIN.'/VIVA ZAPATA');
        $event = SuaBackupEvent::query()->where('type', SuaBackupEvent::MOVED)->sole();
        $this->assertSame(['AXEL BLADIMIR DZUL PAT', 'AXEL BLADIMIR DZUL PAT/VIVA ZAPATA', self::MARTIN.'/VIVA ZAPATA', $admin->id], [$event->machine, $event->relative_path, $event->previous_path, $event->user_id]);

        // La revisión automática no lo anota otra vez (ni «Se movió» ni «Ya no está» ni «Respaldo nuevo»)
        $this->travel(1)->days();
        app(SuaBackupMonitor::class)->run();
        $this->assertSame(1, SuaBackupEvent::query()->where('type', SuaBackupEvent::MOVED)->count());
        $this->assertSame(0, SuaBackupEvent::query()->whereIn('type', [SuaBackupEvent::MISSING, SuaBackupEvent::FOLDER_MISSING, SuaBackupEvent::ADDED, SuaBackupEvent::FOLDER_ADDED])->count());

        // Nunca dentro de sí misma ni encima de algo con el mismo nombre
        $files = app(SuaFileManager::class);
        $this->assertThrows(fn () => $files->move(self::MARTIN, self::MARTIN.'/ALUNA', $admin), RuntimeException::class, 'dentro de sí misma');
        $this->file(self::MARTIN.'/RESPSUA.TBK', 'otro', '2026-12-20 10:00');
        $this->assertThrows(fn () => $files->move('RESPSUA.TBK', self::MARTIN, $admin), RuntimeException::class, 'ya hay algo llamado RESPSUA.TBK');
        $this->assertSame('suelto', File::get($this->root.'/RESPSUA.TBK'));
        $this->assertThrows(fn () => $files->move('../x', '', $admin), RuntimeException::class, 'no es válida');
    }

    public function test_editing_renames_a_folder_or_a_file_where_it_is_with_password_and_authenticator(): void
    {
        $admin = $this->admin();
        app(SuaBackupMonitor::class)->run();
        $page = $this->page($admin)->call('openFolder', self::MARTIN)
            ->call('openFileAction', 'editar', self::MARTIN.'/ALUNA')
            ->assertSet('fileAction', 'editar')->assertSet('newName', 'ALUNA')
            ->assertSee(['Cambiar el nombre', 'Nombre nuevo', 'Código del autenticador', 'Guardar nombre']);

        // El mismo nombre no se guarda; sin la autenticación en dos pasos tampoco
        $page->call('renameItem')->assertHasErrors('newName');
        $page->set('newName', 'ALUNA 2026')->set('deletePassword', 'secret')->set('deleteTwoFactorCode', '123456')
            ->call('renameItem')->assertHasErrors('deleteTwoFactorCode');
        $this->assertDirectoryExists($this->root.'/'.self::MARTIN.'/ALUNA');

        // Las pestañas cambian entre Editar, Mover y Eliminar con la misma carpeta
        $page->call('switchFileAction', 'mover')->assertSet('fileAction', 'mover')->call('switchFileAction', 'editar')->assertSet('fileTarget', self::MARTIN.'/ALUNA');

        $this->twoFactor($admin);
        $page->set('newName', 'VIVA ZAPATA')->call('renameItem')->assertHasErrors('newName');
        $page->set('newName', 'ALUNA 2026')->call('renameItem')
            ->assertHasNoErrors()
            ->assertSet('fileAction', null)
            ->assertSee('La carpeta ALUNA ahora se llama ALUNA 2026.');
        $this->assertSame('aluna', File::get($this->root.'/'.self::MARTIN.'/ALUNA 2026/11.-NOVIEMBRE/2026-11-06_F00002_RESPSUA.TBK'));
        $this->assertDirectoryDoesNotExist($this->root.'/'.self::MARTIN.'/ALUNA');
        $event = SuaBackupEvent::query()->where('type', SuaBackupEvent::NAME_CHANGED)->sole();
        $this->assertSame([self::MARTIN, self::MARTIN.'/ALUNA 2026', self::MARTIN.'/ALUNA', $admin->id, 'Nombre cambiado'], [$event->machine, $event->relative_path, $event->previous_path, $event->user_id, $event->label()]);

        // La revisión automática no lo anota otra vez
        $this->travel(1)->days();
        app(SuaBackupMonitor::class)->run();
        $this->assertSame(0, SuaBackupEvent::query()->whereIn('type', [SuaBackupEvent::MISSING, SuaBackupEvent::FOLDER_MISSING, SuaBackupEvent::ADDED, SuaBackupEvent::FOLDER_ADDED, SuaBackupEvent::MOVED])->count());

        // Un archivo: nunca como programa ni encima de otro; solo mayúsculas sí se puede
        $files = app(SuaFileManager::class);
        $this->assertThrows(fn () => $files->rename('RESPSUA.TBK', 'RESPSUA.EXE', $admin), RuntimeException::class, 'programa o script');
        $this->file('OTRO.TBK', 'otro', '2026-12-20 10:00');
        $this->assertThrows(fn () => $files->rename('RESPSUA.TBK', 'OTRO.TBK', $admin), RuntimeException::class, 'ya hay otro archivo llamado OTRO.TBK');
        $this->assertSame('suelto', File::get($this->root.'/RESPSUA.TBK'));
        $files->rename('RESPSUA.TBK', 'respsua.tbk', $admin);
        $this->assertContains('respsua.tbk', scandir($this->root));
        $this->assertNotContains('RESPSUA.TBK', scandir($this->root));
        $this->assertSame('suelto', File::get($this->root.'/respsua.tbk'));
        $this->assertThrows(fn () => $files->rename('', 'X', $admin), RuntimeException::class);
    }

    public function test_deleting_a_folder_moves_it_with_everything_to_the_trash(): void
    {
        $admin = $this->admin();
        app(SuaBackupMonitor::class)->run();
        $this->twoFactor($admin);
        $page = $this->page($admin)->call('openFolder', self::MARTIN)
            ->call('openFileAction', 'eliminar', self::MARTIN.'/ALUNA')
            ->assertSee(['Mandar a la papelera', 'con todo lo que tiene'])
            // Las pestañas cambian entre Mover y Eliminar con la misma carpeta
            ->call('switchFileAction', 'mover')->assertSet('fileAction', 'mover')->assertSet('fileTarget', self::MARTIN.'/ALUNA')
            ->call('switchFileAction', 'eliminar')
            ->set('deletePassword', 'equivocada')->set('deleteTwoFactorCode', '123456')
            ->call('trashItem')->assertHasErrors('deletePassword');
        $this->assertDirectoryExists($this->root.'/'.self::MARTIN.'/ALUNA');

        $page->set('deletePassword', 'secret')->call('trashItem')
            ->assertHasNoErrors()
            ->assertSee('a la papelera de la carpeta de SUA (.papelera/'.self::MARTIN.'/ALUNA)');
        $this->assertDirectoryDoesNotExist($this->root.'/'.self::MARTIN.'/ALUNA');
        $this->assertSame('aluna', File::get($this->root.'/.papelera/'.self::MARTIN.'/ALUNA/11.-NOVIEMBRE/2026-11-06_F00002_RESPSUA.TBK'));
        $event = SuaBackupEvent::query()->where('type', SuaBackupEvent::DELETED)->sole();
        $this->assertSame([self::MARTIN, self::MARTIN.'/ALUNA', $admin->id], [$event->machine, $event->relative_path, $event->user_id]);

        // Un archivo también va a la papelera (y otra carpeta con el mismo nombre no se encima en la papelera)
        File::ensureDirectoryExists($this->root.'/'.self::MARTIN.'/ALUNA');
        $files = app(SuaFileManager::class);
        $again = $files->moveToTrash(self::MARTIN.'/ALUNA', $admin);
        $this->assertSame('.papelera/'.self::MARTIN.'/ALUNA (2)', $again['to']);
        $loose = $files->moveToTrash('RESPSUA.TBK', $admin);
        $this->assertFalse($loose['is_dir']);
        $this->assertSame('suelto', File::get($this->root.'/.papelera/RESPSUA.TBK'));

        $this->travel(1)->days();
        app(SuaBackupMonitor::class)->run();
        $this->assertSame(0, SuaBackupEvent::query()->whereIn('type', [SuaBackupEvent::MISSING, SuaBackupEvent::FOLDER_MISSING])->count());
        // La raíz y la papelera nunca se eliminan
        $this->assertThrows(fn () => $files->moveToTrash('', $admin), RuntimeException::class);
        $this->assertThrows(fn () => $files->moveToTrash('.papelera', $admin), RuntimeException::class);
    }

    public function test_only_people_with_backup_access_can_use_it(): void
    {
        $role = Role::query()->firstOrCreate(['role' => 'Invitado'], ['permission_profile' => Role::PROFILE_CUSTOM]);
        $guest = User::query()->create([
            'name' => 'Invitado', 'last_name' => 'Prueba', 'email' => 'guest-sua-files@example.test', 'email_verified_at' => now(),
            'password' => Hash::make('secret'), 'role_id' => $role->id,
        ]);
        Livewire::actingAs($guest)->test(SuaBackups::class)->assertForbidden();
    }
}
