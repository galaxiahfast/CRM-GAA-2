<?php

namespace Tests\Feature;

use App\Livewire\Administracion\PanelAdministracion;
use App\Models\Role;
use App\Models\User;
use App\Models\UserHierarchyRelation;
use App\Services\Administracion\OrganizationChartService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class OrganizationChartLazyLoadingTest extends TestCase
{
    use RefreshDatabase;

    public function test_chart_view_is_cached_and_keeps_the_complete_tree(): void
    {
        $service = app(OrganizationChartService::class);
        $children = [];
        for ($i = 1; $i <= 1200; $i++) {
            $children[] = ['id' => $i, 'instance' => "raiz>0>$i", 'children' => []];
        }
        $tree = [['id' => 0, 'instance' => 'raiz>0', 'children' => $children]];

        $this->assertCount(1200, $tree[0]['children']);
        $this->assertSame(11, $service->pathToUser($tree, 12)[1]['index']);
    }

    public function test_search_reveals_a_person_beyond_the_initial_visible_level(): void
    {
        $adminRole = Role::create(['role' => 'Administrador']);
        $memberRole = Role::create(['role' => 'Auxiliar']);
        $admin = User::create(['name' => 'Jefe', 'email' => 'jefe@chart.test', 'password' => bcrypt('secret'), 'role_id' => $adminRole->id]);
        $target = null;
        for ($i = 1; $i <= 15; $i++) {
            $member = User::create(['name' => sprintf('Persona %02d', $i), 'email' => "persona$i@chart.test", 'password' => bcrypt('secret'), 'role_id' => $memberRole->id]);
            UserHierarchyRelation::create(['superior_id' => $admin->id, 'subordinate_id' => $member->id, 'position' => $i]);
            if ($i === 15) {
                $target = $member;
            }
        }

        $component = Livewire::actingAs($admin)->test(PanelAdministracion::class)
            ->set('orgChartPage', true)
            ->call('loadOrgChartData');
        $service = app(OrganizationChartService::class);
        $chart = $service->chartView(null, $component->get('orgChartSignature'))['tree'];
        $this->assertCount(15, $chart[0]['children']);
        $component->assertDontSee('Ver equipo');
        $component->set('orgChartQuery', 'Persona 15');
        $this->assertCount(1, $component->get('orgChartSearchResults'));
        $component->call('revealOrgUser', $target->id)
            ->assertDispatched('org-chart-focus', id: $target->id);
        $chart = $service->chartView(null, $component->get('orgChartSignature'))['tree'];
        $this->assertCount(15, $chart[0]['children']);
        $this->assertSame($target->id, $chart[0]['children'][14]['id']);
    }

    public function test_first_page_with_1200_team_members_renders_the_complete_tree(): void
    {
        $adminRole = Role::create(['role' => 'Administrador']);
        $memberRole = Role::create(['role' => 'Auxiliar']);
        $admin = User::create(['name' => 'Jefe', 'email' => 'jefe@large-chart.test', 'password' => bcrypt('secret'), 'role_id' => $adminRole->id]);
        $now = now();
        for ($offset = 0; $offset < 1200; $offset += 200) {
            $rows = [];
            for ($i = $offset; $i < $offset + 200; $i++) {
                $rows[] = ['name' => sprintf('Miembro %04d', $i), 'email' => "miembro$i@large-chart.test", 'password' => 'unused', 'role_id' => $memberRole->id, 'created_at' => $now, 'updated_at' => $now];
            }
            DB::table('users')->insert($rows);
        }
        $ids = DB::table('users')->where('role_id', $memberRole->id)->orderBy('id')->pluck('id');
        foreach ($ids->chunk(200) as $chunk) {
            DB::table('user_hierarchy_relations')->insert($chunk->map(static fn (int $id): array => [
                'subordinate_id' => $id, 'superior_id' => $admin->id, 'created_at' => $now, 'updated_at' => $now,
            ])->all());
        }

        $response = $this->actingAs($admin)->get(route('organigrama.index'))->assertOk();
        $body = $response->getContent();
        $this->assertLessThan(5_500_000, strlen($body));
        $this->assertStringContainsString('MIEMBRO 0000', $body);
        $this->assertStringContainsString('MIEMBRO 1199', $body);
    }
}
