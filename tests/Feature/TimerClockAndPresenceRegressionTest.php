<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\JobPosition;
use App\Models\PhysicalArea;
use App\Models\Role;
use App\Models\Service;
use App\Models\SubService;
use App\Models\TimeEntry;
use App\Models\User;
use App\Models\UserOrganizationalProfile;
use App\Services\TimeControl\TimerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * El cronómetro no debe pararse solo ni «regresar» su tiempo:
 * - El aviso de presencia del navegador debe llegar más seguido que el margen con el que se pausa por ausencia.
 * - Una actividad en progreso cuenta solo su tiempo real aunque el servidor tenga la hora en UTC.
 */
class TimerClockAndPresenceRegressionTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function seedData(): array
    {
        Role::create(['role' => 'Administrador']);
        $user = User::create(['name' => 'Ana', 'last_name' => 'Pérez', 'email' => 'ana-crono@test.mx', 'password' => Hash::make('secret'), 'role_id' => Role::create(['role' => 'Auxiliar'])->id]);
        $user->forceFill(['email_verified_at' => now()])->save();
        UserOrganizationalProfile::create([
            'user_id' => $user->id, 'job_position_id' => JobPosition::create(['name' => 'Auxiliar'])->id,
            'physical_area_id' => PhysicalArea::create(['name' => 'Contabilidad'])->id, 'valid_from' => '2026-01-01', 'is_active' => true,
        ]);
        $customer = Customer::create(['name' => 'Cliente A', 'rfc' => 'XAXX010101000', 'created_by' => $user->id]);
        $sub = new SubService(['sub_service' => 'Contabilidad', 'service_id' => Service::create(['service' => 'Fiscal'])->id]);
        $sub->unique_key = 'CONTA';
        $sub->save();

        return [$user, $customer, $sub];
    }

    public function test_a_running_activity_counts_only_its_real_time_with_the_server_clock_in_utc(): void
    {
        config(['app.timezone' => 'UTC']);
        date_default_timezone_set('UTC');
        [$user, $customer, $sub] = $this->seedData();

        Carbon::setTestNow('2026-11-14 15:00:00'); // 09:00 en México
        $entry = app(TimerService::class)->start($user, $customer->id, $sub->id);

        Carbon::setTestNow('2026-11-14 15:10:00'); // diez minutos después, sin pausar
        $this->assertSame(600, $entry->fresh()->load('intervals')->calculateEffectiveSeconds());

        // Al pausar se guarda exactamente lo mismo que se veía corriendo (no salta ni regresa)
        $paused = app(TimerService::class)->pause($entry->fresh());
        $this->assertSame(600, $paused->total_duration_seconds);
    }

    public function test_the_presence_ping_arrives_more_often_than_the_pause_margin(): void
    {
        $script = (string) file_get_contents(resource_path('js/app.js'));
        $this->assertSame(1, preg_match('/const SESSION_KEEP_ALIVE_INTERVAL\s*=\s*([\d\s*]+);/', $script, $match));
        // El intervalo se escribe como producto (por ejemplo «45 * 1000» o «5 * 60 * 1000»), en milisegundos
        $pingSeconds = (int) (array_product(array_map('intval', preg_split('/\s*\*\s*/', trim($match[1])))) / 1000);

        // Peor caso: el aviso llega cada $pingSeconds, la presencia se escribe si tiene más de 30 s y el programador
        // revisa cada minuto. Todo eso debe caber holgadamente en el margen; si no, el cronómetro se pausa solo
        // con la página abierta y su tiempo «regresa» a la última vez que se vio a la persona.
        $graceSeconds = (int) config('time-control.presence_grace_minutes', 3) * 60;
        $this->assertLessThan($graceSeconds, $pingSeconds + 30 + 60, "El aviso de presencia cada {$pingSeconds} s no alcanza para el margen de {$graceSeconds} s.");
    }

    public function test_an_open_page_keeps_the_activity_running_for_hours(): void
    {
        [$user, $customer, $sub] = $this->seedData();
        $timer = app(TimerService::class);

        Carbon::setTestNow('2026-11-14 15:00:00');
        $entry = $timer->start($user, $customer->id, $sub->id);

        // La página queda abierta sin tocarla: solo llega el aviso de presencia cada 45 s; el programador corre cada minuto
        for ($second = 0; $second <= 2 * 3600; $second += 15) {
            Carbon::setTestNow(Carbon::parse('2026-11-14 15:00:00')->addSeconds($second));
            if ($second % 45 === 0) {
                $this->actingAs($user)->getJson(route('session.keep-alive'))->assertOk();
                $user->refresh();
            }
            if ($second % 60 === 0) {
                $timer->pauseAbandoned();
            }
        }

        $this->assertSame(TimeEntry::STATUS_IN_PROGRESS, $entry->fresh()->status);
    }
}
