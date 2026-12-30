<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use App\Services\ManagerControl\WriteConnection;
use App\Services\ManagerControl\WriteDisabled;
use App\Services\RoleView\RoleView;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Livewire\Component;
use Livewire\Livewire;
use Tests\TestCase;

class RoleViewTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role, string $email, string $name = 'Ana'): User
    {
        // El rol con id 1 cuenta como administrador: se reserva ese id antes de crear los demás
        Role::query()->firstOrCreate(['role' => 'Administrador']);
        Role::query()->firstOrCreate(['role' => 'Becario'], ['permission_profile' => Role::PROFILE_AUXILIARY]);
        $user = User::query()->create([
            'name' => $name, 'last_name' => 'Prueba', 'email' => $email,
            'password' => Hash::make('secret'), 'role_id' => Role::query()->firstOrCreate(['role' => $role])->id,
        ]);
        $user->forceFill(['email_verified_at' => now()])->save();

        return $user;
    }

    /** Inicia sesión como en el navegador: la cuenta queda en la sesión y se vuelve a leer en cada petición. */
    private function signIn(User $user): void
    {
        $this->freshAuth();
        $this->withSession([
            Auth::guard('web')->getName() => $user->id,
            // La huella de la contraseña que AuthenticateSession compara (con el guardia web o el de Sanctum)
            'password_hash_web' => $user->getAuthPassword(),
            'password_hash_sanctum' => $user->getAuthPassword(),
        ]);
    }

    /** En el navegador cada petición empieza de cero; en la prueba los guardias recuerdan a quién ya leyeron. */
    private function freshAuth(): void
    {
        $this->app['auth']->forgetGuards();
    }

    private function switchOn(User $admin): void
    {
        $this->signIn($admin);
        $this->post(route('role-view.toggle'))->assertRedirect(route('inicio'));
        $this->freshAuth();
    }

    public function test_only_admins_see_the_switch(): void
    {
        $admin = $this->user('Administrador', 'admin@datamid.test', 'Admin');
        $intern = $this->user('Becario', 'marina@datamid.test', 'Marina');

        $this->signIn($admin);
        $this->get(route('inicio'))->assertOk()->assertSee('Modo becario')->assertSee('aria-checked="false"', false);
        $this->signIn($intern);
        $this->get(route('inicio'))->assertOk()->assertDontSee('Modo becario');
        $this->freshAuth();
        $this->post(route('role-view.toggle'))->assertForbidden();
        $this->assertFalse(session()->has(RoleView::SESSION));
    }

    public function test_switching_on_shows_the_intern_view_without_changing_the_role_in_the_database(): void
    {
        $admin = $this->user('Administrador', 'admin@datamid.test', 'Admin');
        $this->assertTrue(Gate::forUser($admin)->allows('view-any-thing'));

        $this->switchOn($admin);

        $home = $this->get(route('inicio'))->assertOk();
        $home->assertSee('modo becario')->assertSee('Volver a administrador')->assertSee('aria-checked="true"', false);
        $this->assertAuthenticatedAs($admin);
        $current = auth()->user();
        $this->assertFalse($current->isAdmin());
        $this->assertSame('Becario', $current->role->role);
        // Ya no tiene el paso libre del administrador ni entra a Administración
        $this->assertFalse(Gate::forUser($current)->allows('view-any-thing'));
        $this->freshAuth();
        $this->get(route('administracion.index'))->assertForbidden();
        // En la base de datos sigue siendo administrador
        $this->assertTrue($admin->fresh()->isAdmin());
    }

    public function test_switching_off_returns_to_the_admin_view(): void
    {
        $admin = $this->user('Administrador', 'admin@datamid.test', 'Admin');
        $this->switchOn($admin);

        $this->post(route('role-view.toggle'))->assertRedirect(route('inicio'));
        $this->freshAuth();

        $this->assertFalse(session()->has(RoleView::SESSION));
        $this->get(route('inicio'))->assertOk()->assertDontSee('Volver a administrador');
        $this->assertTrue(auth()->user()->isAdmin());
        $this->freshAuth();
        $this->get(route('administracion.index'))->assertOk();
    }

    public function test_nothing_is_saved_in_the_intern_view(): void
    {
        $admin = $this->user('Administrador', 'admin@datamid.test', 'Admin');
        Route::middleware('web')->get('/_test/escribe', function () {
            auth()->user()->forceFill(['profile_description' => 'Cambiado'])->save();
            try {
                app(WriteConnection::class)->insert('INSERT INTO x VALUES (1)', []);
            } catch (WriteDisabled $e) {
                return $e->getMessage();
            }

            return 'escribió en ManagerControl';
        });
        $this->switchOn($admin);

        $this->get('/_test/escribe')->assertOk()->assertSee('no se escribe nada en ManagerControl', false);

        $fresh = $admin->fresh();
        $this->assertNull($fresh->profile_description);
        $this->assertTrue($fresh->isAdmin());
        $this->assertFalse(config('managercontrol.timer_sync.enabled'));
        $this->assertSame('array', config('mail.default'));
    }

    public function test_regular_forms_and_the_profile_are_blocked_with_a_notice(): void
    {
        $admin = $this->user('Administrador', 'admin@datamid.test', 'Admin');
        Route::middleware('web')->post('/_test/formulario', fn () => 'enviado');
        $this->switchOn($admin);

        $this->from(route('inicio'))->post('/_test/formulario')->assertRedirect(route('inicio'))->assertSessionHas('role_view_blocked');
        $this->freshAuth();
        $this->get(route('profile.show'))->assertRedirect(route('inicio'))->assertSessionHas('role_view_blocked');
        $this->freshAuth();
        $this->get(route('inicio'))->assertSee('No se guardó');
    }

    public function test_a_livewire_action_that_tries_to_save_tells_the_screen_it_was_not_saved(): void
    {
        $admin = $this->user('Administrador', 'admin@datamid.test', 'Admin');
        $this->actingAs($admin);
        session()->put(RoleView::SESSION, $admin->id);

        $component = new class extends Component
        {
            public string $q = '';

            public function save(): void
            {
                auth()->user()->forceFill(['profile_description' => 'Cambiado'])->save();
            }

            public function look(): void
            {
                auth()->user()->fresh();
            }

            public function render(): string
            {
                // Como el chat: al dibujarse marca como leído (aunque no haya nada que marcar)
                \App\Models\User::query()->whereKey(0)->update(['profile_description' => 'x']);

                return '<div></div>';
            }
        };

        Livewire::test($component::class)->call('look')->assertNotDispatched('role-view-blocked')
            ->set('q', 'hola')->assertNotDispatched('role-view-blocked')
            ->call('$refresh')->assertNotDispatched('role-view-blocked')
            ->call('save')->assertDispatched('role-view-blocked')
            ->call('look')->assertNotDispatched('role-view-blocked');
    }

    public function test_another_admin_never_inherits_the_view(): void
    {
        $admin = $this->user('Administrador', 'admin@datamid.test', 'Admin');
        $other = $this->user('Administrador', 'otro@datamid.test', 'Otro');
        session()->put(RoleView::SESSION, $admin->id);

        app(RoleView::class)->apply($other);

        $this->assertTrue($other->isAdmin());
        $this->assertFalse(app(RoleView::class)->canToggle($other));
    }
}
