<?php

namespace Tests\Feature;

use App\Livewire\Administracion\PanelAdministracion;
use App\Models\JobPosition;
use App\Models\PhysicalArea;
use App\Models\Role;
use App\Models\User;
use App\Models\UserHierarchyRelation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * El organigrama debe seguir siendo rápido con muchas personas: se arma con 1000 (en la base de pruebas, no en la real)
 * y se revisa cuántas consultas y cuánto HTML genera abrir la pantalla, cargar el árbol y abrir/editar la ficha.
 */
class OrganigramaPerformanceTest extends TestCase
{
    use RefreshDatabase;

    private const PEOPLE = 1000;

    /** @return array{admin: User, sample: User} */
    private function bigChart(): array
    {
        $admin = Role::create(['role' => 'Administrador']);
        $roles = collect(['Contador', 'Auxiliar', 'Becario'])->map(fn ($name) => Role::create(['role' => $name]));
        $positions = collect(range(1, 12))->map(fn ($i) => JobPosition::create(['name' => "Puesto {$i}"]));
        $areas = collect(range(1, 8))->map(fn ($i) => PhysicalArea::create(['name' => "Área {$i}"]));

        $password = Hash::make('x');
        $now = now();
        $rows = [];
        for ($i = 1; $i <= self::PEOPLE; $i++) {
            $rows[] = [
                'name' => "Persona{$i}", 'last_name' => "Apellido{$i}", 'email' => "persona{$i}@datamid.test",
                'password' => $password, 'role_id' => $i === 1 ? $admin->id : $roles[$i % 3]->id,
                'created_at' => $now, 'updated_at' => $now,
            ];
        }
        foreach (array_chunk($rows, 200) as $chunk) {
            DB::table('users')->insert($chunk);
        }
        $ids = User::query()->orderBy('id')->pluck('id')->all();

        $profiles = [];
        $relations = [];
        foreach ($ids as $index => $id) {
            $profiles[] = [
                'user_id' => $id, 'job_position_id' => $positions[$index % 12]->id, 'physical_area_id' => $areas[$index % 8]->id,
                'valid_from' => $now->toDateString(), 'is_active' => true, 'created_at' => $now, 'updated_at' => $now,
            ];
            // Árbol de 5 hijos por jefe (unos 5 niveles); 50 personas quedan sin asignar.
            if ($index > 0 && $index < self::PEOPLE - 50) {
                $relations[] = [
                    'subordinate_id' => $id, 'superior_id' => $ids[intdiv($index - 1, 5)],
                    'job_position_id' => $positions[$index % 12]->id, 'physical_area_id' => $areas[$index % 8]->id,
                    'created_at' => $now, 'updated_at' => $now,
                ];
            }
        }
        foreach (array_chunk($profiles, 200) as $chunk) {
            DB::table('user_organizational_profiles')->insert($chunk);
        }
        foreach (array_chunk($relations, 200) as $chunk) {
            DB::table((new UserHierarchyRelation())->getTable())->insert($chunk);
        }

        return ['admin' => User::find($ids[0]), 'sample' => User::find($ids[40])];
    }

    /** @return array{0: float, 1: int, 2: mixed} milisegundos, consultas y resultado */
    private function measure(callable $step): array
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $start = microtime(true);
        $result = $step();
        $ms = (microtime(true) - $start) * 1000;
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();

        return [$ms, $queries, $result];
    }

    public function test_the_chart_stays_fast_with_a_thousand_people(): void
    {
        ['admin' => $admin, 'sample' => $sample] = $this->bigChart();
        $report = [];

        // Primera visita: calienta cachés (catálogo de permisos, referencias); se mide la segunda, que es la normal.
        $this->actingAs($admin)->get(route('organigrama.index'));
        [$ms, $q, $response] = $this->measure(fn () => $this->actingAs($admin)->get(route('organigrama.index')));
        $response->assertOk();
        $report['Abrir /organigrama'] = [$ms, $q, strlen($response->getContent())];

        $component = Livewire::actingAs($admin)->test(PanelAdministracion::class)->set('orgChartPage', true);
        [$ms, $q] = $this->measure(fn () => $component->call('loadOrgChartData'));
        $report['Cargar el árbol'] = [$ms, $q, strlen($component->html())];
        if (getenv('ORG_DUMP')) { file_put_contents(storage_path('logs/organigrama-arbol.html'), $component->html()); }

        [$ms, $q] = $this->measure(fn () => $component->call('selectUser', $sample->id));
        $report['Abrir la ficha'] = [$ms, $q, strlen($component->html())];

        [$ms, $q] = $this->measure(fn () => $component->call('beginEditingUser'));
        $report['Editar la ficha'] = [$ms, $q, strlen($component->html())];

        [$ms, $q] = $this->measure(fn () => $component->set('userForm.name', 'Otro nombre'));
        $report['Escribir en un campo'] = [$ms, $q, strlen($component->html())];

        [$ms, $q] = $this->measure(fn () => $component->call('closeUserDetails'));
        $report['Cerrar la ficha'] = [$ms, $q, strlen($component->html())];

        $lines = [str_pad('Paso', 24).str_pad('ms', 10).str_pad('consultas', 12).'HTML'];
        foreach ($report as $step => [$ms, $q, $bytes]) {
            $lines[] = str_pad($step, 24).str_pad(number_format($ms, 0), 10).str_pad((string) $q, 12).number_format($bytes / 1024, 0).' KB';
        }
        // Resumen para revisar a mano (no se sube al repositorio).
        file_put_contents(storage_path('logs/organigrama-rendimiento.txt'), implode("\n", $lines)."\n");

        // Ningún paso debe hacer una consulta por persona (con 1000 personas eso serían cientos).
        foreach ($report as $step => [, $q]) {
            $this->assertLessThan(60, $q, "{$step} hace {$q} consultas con ".self::PEOPLE.' personas.');
        }
    }
}
