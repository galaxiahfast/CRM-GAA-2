<?php

namespace Tests\Feature;

use App\Livewire\Backups\SuaBackups;
use App\Models\Role;
use App\Models\User;
use App\Services\Backups\SuaBackupCatalog;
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
        config()->set('sua-backups.stale_days', 7);

        // Carlos: respaldos recientes (uno con la fecha en el nombre y otro dentro de una carpeta con fecha)
        $this->file('CARLOS JESUS CAMPOS YAH/RESPALDO SUA 21-12-2026.zip', 'zip reciente', '2026-12-21 18:00');
        $this->file('CARLOS JESUS CAMPOS YAH/2026-12-15/SUA.MDB', 'mdb', '2026-12-16 09:00');
        $this->file('CARLOS JESUS CAMPOS YAH/desktop.ini', 'oculto', '2026-12-20 09:00');
        // Martín: su último respaldo es de hace más de 7 días; la fecha sale de la de modificación
        $this->file('MARTIN GEOVANY POLANCO PINEDA/respaldo.sua', 'viejo', '2026-12-01 10:00');
        // Un equipo sin respaldos y un archivo suelto en la raíz (no es un equipo)
        File::ensureDirectoryExists($this->root.'/EQUIPO NUEVO');
        $this->file('suelto.txt', 'no es un equipo', '2026-12-20 10:00');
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

        $this->assertSame('2026-12-01', $martin['last_date']);
        $this->assertSame('modified', $martin['backups'][0]['date_source']);
        $this->assertSame('stale', $martin['status']);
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
            ->assertSee(['CARLOS JESUS CAMPOS YAH', 'MARTIN GEOVANY POLANCO PINEDA', 'Al día', 'Atrasado', 'Sin respaldos'])
            ->assertSee('RESPALDO SUA 21-12-2026.zip')
            ->assertDontSee('desktop.ini')
            ->assertDontSee('suelto.txt');

        $catalog = app(SuaBackupCatalog::class)->catalog();
        $martin = $catalog['machines'][2];
        Livewire::actingAs($admin)->test(SuaBackups::class)
            ->call('selectMachine', $martin['key'])
            ->assertSet('machine', $martin['key'])
            ->assertSee('respaldo.sua');

        $response = $this->get(route('sua-backups.download', $catalog['machines'][0]['backups'][0]['token']));
        $response->assertOk();
        $this->assertSame('zip reciente', file_get_contents($response->baseResponse->getFile()->getPathname()));
    }

    public function test_downloads_never_leave_the_machine_folders(): void
    {
        $admin = $this->user('Administrador', 'admin-sua-ruta@datamid.test');
        $catalog = app(SuaBackupCatalog::class);
        File::put(dirname($this->root).'/fuera-'.basename($this->root).'.txt', 'secreto');

        foreach (['suelto.txt', '../fuera-'.basename($this->root).'.txt', 'NO EXISTE/archivo.zip'] as $path) {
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
    }

    public function test_it_explains_when_the_folder_is_missing(): void
    {
        config()->set('sua-backups.root', $this->root.'/no-existe');
        $admin = $this->user('Administrador', 'admin-sua-sin@datamid.test');

        $this->actingAs($admin)->get(route('sua-backups.index'))
            ->assertOk()
            ->assertSee('No se encontró la carpeta de SUA');
    }
}
