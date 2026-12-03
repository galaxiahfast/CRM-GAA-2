<?php

namespace Tests\Feature;

use App\Livewire\Administracion\PanelAdministracion;
use App\Models\JobPosition;
use App\Models\PhysicalArea;
use App\Models\Role;
use App\Models\User;
use App\Models\UserHierarchyRelation;
use App\Models\UserOrganizationalProfile;
use App\Services\Administracion\OrganizationChartService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class OrganizationChartTest extends TestCase
{
    use RefreshDatabase;

    private function seedRoles(): array
    {
        $adminRole = Role::create(['role' => 'Administrador']);
        $contadorRole = Role::create(['role' => 'Contador']);
        $auxRole = Role::create(['role' => 'Auxiliar']);

        return compact('adminRole', 'contadorRole', 'auxRole');
    }

    private function createUser(Role $role, string $email, string $name): User
    {
        return User::create([
            'name' => $name,
            'email' => $email,
            'password' => Hash::make('secret'),
            'role_id' => $role->id,
        ]);
    }

    private function assignProfile(User $user, JobPosition $position, PhysicalArea $area): void
    {
        UserOrganizationalProfile::create([
            'user_id' => $user->id,
            'job_position_id' => $position->id,
            'physical_area_id' => $area->id,
            'valid_from' => now()->toDateString(),
            'is_active' => true,
        ]);
    }

    public function test_builds_contaduria_hierarchy_tree(): void
    {
        ['contadorRole' => $contadorRole, 'auxRole' => $auxRole] = $this->seedRoles();

        $contadorPos = JobPosition::create(['name' => 'Contador']);
        $auxPos = JobPosition::create(['name' => 'Auxiliar Contable']);
        $becarioPos = JobPosition::create(['name' => 'Becario']);
        $area = PhysicalArea::create(['name' => 'Contabilidad']);

        $contador = $this->createUser($contadorRole, 'contador@test.mx', 'Contador');
        $auxiliar = $this->createUser($auxRole, 'aux@test.mx', 'Auxiliar');
        $becario = $this->createUser($auxRole, 'becario@test.mx', 'Becario');

        $this->assignProfile($contador, $contadorPos, $area);
        $this->assignProfile($auxiliar, $auxPos, $area);
        $this->assignProfile($becario, $becarioPos, $area);

        $service = app(OrganizationChartService::class);
        $service->createRelation([
            'subordinate_id' => $auxiliar->id,
            'superior_id' => $contador->id,
            'job_position_id' => $auxPos->id,
            'physical_area_id' => $area->id,
        ]);
        $service->createRelation([
            'subordinate_id' => $becario->id,
            'superior_id' => $auxiliar->id,
            'job_position_id' => $becarioPos->id,
            'physical_area_id' => $area->id,
        ]);

        $data = $service->buildChartData($area->id);

        $this->assertCount(1, $data['tree']);
        $this->assertSame($contador->id, $data['tree'][0]['id']);
        $this->assertCount(1, $data['tree'][0]['children']);
        $this->assertSame($auxiliar->id, $data['tree'][0]['children'][0]['id']);
        $this->assertSame($becario->id, $data['tree'][0]['children'][0]['children'][0]['id']);
    }

    public function test_area_filter_keeps_other_area_bosses_marked_as_outside(): void
    {
        ['contadorRole' => $contadorRole, 'auxRole' => $auxRole] = $this->seedRoles();

        $bossPos = JobPosition::create(['name' => 'Director']);
        $auxPos = JobPosition::create(['name' => 'Auxiliar Contable']);
        $otherPos = JobPosition::create(['name' => 'Auxiliar de Nómina']);
        $direction = PhysicalArea::create(['name' => 'Dirección']);
        $accounting = PhysicalArea::create(['name' => 'Contabilidad']);

        $boss = $this->createUser($contadorRole, 'director@test.mx', 'Director');
        $accountant = $this->createUser($auxRole, 'conta@test.mx', 'Persona Contabilidad');
        $outsider = $this->createUser($auxRole, 'otro@test.mx', 'Persona Dirección');

        $this->assignProfile($boss, $bossPos, $direction);
        $this->assignProfile($accountant, $auxPos, $accounting);
        $this->assignProfile($outsider, $otherPos, $direction);

        $service = app(OrganizationChartService::class);
        foreach ([[$accountant, $auxPos, $accounting], [$outsider, $otherPos, $direction]] as [$person, $position, $area]) {
            $service->createRelation([
                'subordinate_id' => $person->id,
                'superior_id' => $boss->id,
                'job_position_id' => $position->id,
                'physical_area_id' => $area->id,
            ]);
        }

        $data = $service->buildChartData($accounting->id);

        // Se ve a las personas de Contabilidad y, para ubicar la rama, al jefe de otra área (marcado); no a sus demás subordinados.
        $this->assertCount(1, $data['tree']);
        $this->assertSame($boss->id, $data['tree'][0]['id']);
        $this->assertTrue($data['tree'][0]['out_of_area']);
        $this->assertCount(1, $data['tree'][0]['children']);
        $this->assertSame($accountant->id, $data['tree'][0]['children'][0]['id']);
        $this->assertFalse($data['tree'][0]['children'][0]['out_of_area']);
    }

    public function test_lists_unassigned_users_missing_superior_or_profile(): void
    {
        ['adminRole' => $adminRole, 'auxRole' => $auxRole] = $this->seedRoles();
        $area = PhysicalArea::create(['name' => 'Contabilidad']);
        $position = JobPosition::create(['name' => 'Contador']);

        $rootBoss = $this->createUser($adminRole, 'root@test.mx', 'Director');
        $this->assignProfile($rootBoss, $position, $area);

        $complete = $this->createUser($adminRole, 'complete@test.mx', 'Completo');
        $this->assignProfile($complete, $position, $area);

        $noProfile = $this->createUser($auxRole, 'noprofile@test.mx', 'Sin Perfil');
        $noBoss = $this->createUser($auxRole, 'noboss@test.mx', 'Sin Jefe');
        $this->assignProfile($noBoss, $position, $area);

        $service = app(OrganizationChartService::class);
        $service->createRelation([
            'subordinate_id' => $complete->id,
            'superior_id' => $rootBoss->id,
            'job_position_id' => $position->id,
            'physical_area_id' => $area->id,
        ]);

        $data = $service->buildChartData();

        $unassignedIds = collect($data['unassigned'])->pluck('id')->all();

        $this->assertContains($noProfile->id, $unassignedIds);
        $this->assertContains($noBoss->id, $unassignedIds);
        $this->assertNotContains($complete->id, $unassignedIds);
    }

    public function test_tree_render_is_safe_when_cycles_exist_in_database(): void
    {
        ['contadorRole' => $contadorRole, 'auxRole' => $auxRole] = $this->seedRoles();

        $userA = $this->createUser($contadorRole, 'cycle-a@test.mx', 'Usuario A');
        $userB = $this->createUser($auxRole, 'cycle-b@test.mx', 'Usuario B');

        UserHierarchyRelation::insert([
            [
                'subordinate_id' => $userB->id,
                'superior_id' => $userA->id,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'subordinate_id' => $userA->id,
                'superior_id' => $userB->id,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $service = app(OrganizationChartService::class);
        $data = $service->buildChartData();

        $this->assertGreaterThan(0, $data['stats']['cycles_detected']);
        $this->assertNotEmpty($data['tree']);
    }

    public function test_two_superiors_of_the_same_team_are_drawn_together_in_a_single_tree(): void
    {
        // Dos jefes con equipo en común son un solo nodo (lado a lado) con el equipo dibujado una sola vez.
        $service = app(OrganizationChartService::class);
        $node = fn (int $id): array => ['id' => $id, 'name' => 'Persona '.$id, 'email' => $id.'@test.mx', 'children' => []];
        $userMap = [1 => $node(1), 2 => $node(2), 3 => $node(3), 4 => $node(4)];

        $method = new \ReflectionMethod($service, 'buildTreeFromUserMap');
        $method->setAccessible(true);
        $tree = $method->invoke($service, $userMap, [3 => [1, 2], 4 => [3]], [1 => [3], 2 => [3], 3 => [4]], [1, 2, 3, 4]);

        $this->assertCount(1, $tree);
        $this->assertSame(1, $tree[0]['id']);
        $this->assertSame([2], array_column($tree[0]['partners'], 'id'));
        $this->assertCount(1, $tree[0]['children']);
        $this->assertSame(3, $tree[0]['children'][0]['id']);
        $this->assertSame(4, $tree[0]['children'][0]['children'][0]['id']);

        $count = new \ReflectionMethod($service, 'countNodesInTree');
        $count->setAccessible(true);
        $this->assertSame(4, $count->invoke($service, $tree));
        $this->assertNotNull($service->pathToUser($tree, 2), 'El segundo jefe también se puede localizar.');

        // Un segundo jefe sin jefe propio se pone junto al otro aunque esté más abajo (no abre otro árbol)
        $userMap[5] = $node(5);
        $tree = $method->invoke($service, $userMap, [2 => [1], 5 => [1], 3 => [2, 4]], [1 => [2, 5], 2 => [3], 4 => [3]], [1, 2, 3, 4, 5]);
        $this->assertCount(1, $tree);
        $this->assertSame(2, $tree[0]['children'][0]['id']);
        $this->assertSame([4], array_column($tree[0]['children'][0]['partners'], 'id'));
    }

    public function test_superiors_from_different_branches_keep_their_own_branch(): void
    {
        $service = app(OrganizationChartService::class);
        $node = fn (int $id): array => ['id' => $id, 'name' => 'Persona '.$id, 'email' => $id.'@test.mx', 'children' => []];
        $userMap = [1 => $node(1), 2 => $node(2), 3 => $node(3), 4 => $node(4)];

        $method = new \ReflectionMethod($service, 'buildTreeFromUserMap');
        $method->setAccessible(true);
        // 2 depende de 1; 4 depende de 2; 3 es de 1 y también de 4 (distinto nivel): nada se encima ni hace círculos
        $tree = $method->invoke($service, $userMap, [2 => [1], 4 => [2], 3 => [1, 4]], [1 => [2, 3], 2 => [4], 4 => [3]], [1, 2, 3, 4]);

        $this->assertCount(1, $tree);
        $this->assertSame([], $tree[0]['partners']);
        $instances = [];
        array_walk_recursive($tree, function ($value, $key) use (&$instances): void {
            if ($key === 'instance') {
                $instances[] = $value;
            }
        });
        $this->assertSame(count($instances), count(array_unique($instances)));
    }

    public function test_prevents_circular_hierarchy(): void
    {
        ['contadorRole' => $contadorRole, 'auxRole' => $auxRole] = $this->seedRoles();

        $userA = $this->createUser($contadorRole, 'a@test.mx', 'Usuario A');
        $userB = $this->createUser($auxRole, 'b@test.mx', 'Usuario B');

        $service = app(OrganizationChartService::class);
        $service->createRelation([
            'subordinate_id' => $userB->id,
            'superior_id' => $userA->id,
        ]);

        $this->expectException(ValidationException::class);
        $service->createRelation([
            'subordinate_id' => $userA->id,
            'superior_id' => $userB->id,
        ]);
    }

    public function test_deleting_superior_detaches_subordinates(): void
    {
        ['contadorRole' => $contadorRole, 'auxRole' => $auxRole] = $this->seedRoles();

        $boss = $this->createUser($contadorRole, 'boss@test.mx', 'Jefe');
        $subordinate = $this->createUser($auxRole, 'sub@test.mx', 'Subordinado');

        $service = app(OrganizationChartService::class);
        $service->createRelation([
            'subordinate_id' => $subordinate->id,
            'superior_id' => $boss->id,
        ]);

        $boss->delete();

        $this->assertDatabaseMissing('user_hierarchy_relations', [
            'subordinate_id' => $subordinate->id,
            'superior_id' => $boss->id,
        ]);

        $data = $service->buildChartData();
        $unassignedIds = collect($data['unassigned'])->pluck('id')->all();
        $this->assertContains($subordinate->id, $unassignedIds);
    }

    public function test_deactivating_superior_profile_detaches_subordinates(): void
    {
        ['contadorRole' => $contadorRole, 'auxRole' => $auxRole] = $this->seedRoles();
        $area = PhysicalArea::create(['name' => 'Contabilidad']);
        $position = JobPosition::create(['name' => 'Contador']);

        $boss = $this->createUser($contadorRole, 'boss2@test.mx', 'Jefe');
        $subordinate = $this->createUser($auxRole, 'sub2@test.mx', 'Subordinado');

        $bossProfile = UserOrganizationalProfile::create([
            'user_id' => $boss->id,
            'job_position_id' => $position->id,
            'physical_area_id' => $area->id,
            'valid_from' => now()->toDateString(),
            'is_active' => true,
        ]);

        UserOrganizationalProfile::create([
            'user_id' => $subordinate->id,
            'job_position_id' => $position->id,
            'physical_area_id' => $area->id,
            'valid_from' => now()->toDateString(),
            'is_active' => true,
        ]);

        $service = app(OrganizationChartService::class);
        $service->createRelation([
            'subordinate_id' => $subordinate->id,
            'superior_id' => $boss->id,
        ]);

        $bossProfile->update(['is_active' => false]);

        $this->assertSame(0, UserHierarchyRelation::count());
    }

    public function test_organigrama_arrives_with_the_tree_in_the_first_response(): void
    {
        ['adminRole' => $adminRole] = $this->seedRoles();
        $admin = $this->createUser($adminRole, 'admin-org@test.mx', 'Admin');

        // El árbol llega en la primera respuesta (sus datos están en caché): sin «Cargando…» ni una segunda petición
        $this->actingAs($admin)
            ->get(route('organigrama.index'))
            ->assertOk()
            ->assertDontSee('Cargando organigrama')
            ->assertDontSee('wire:init="loadOrgChartData"', false)
            ->assertSee('ADMIN');

        // Si por algo no se cargó al abrir, todavía se puede pedir después
        Livewire::actingAs($admin)
            ->test(PanelAdministracion::class)
            ->set('orgChartPage', true)
            ->call('loadOrgChartData')
            ->assertSet('orgChartLoaded', true);
    }

    public function test_administracion_index_still_loads(): void
    {
        ['adminRole' => $adminRole] = $this->seedRoles();

        $admin = User::create([
            'name' => 'Admin',
            'email' => 'admin@test.mx',
            'password' => Hash::make('secret'),
            'role_id' => $adminRole->id,
        ]);

        $this->actingAs($admin)
            ->get('/administracion')
            ->assertOk()
            ->assertDontSee('Carrusel')
            ->assertSee('Organigrama')
            ->assertSee('Secciones administrativas')
            ->assertDontSee('Listado general')
            ->assertSee('Directorio de colaboradores y su perfil organizacional.')
            ->assertSee('ADMIN')
            ->assertDontSee('Auditada');
    }

    public function test_user_edit_modal_lists_existing_attendance_ids_with_their_names(): void
    {
        ['adminRole' => $adminRole, 'auxRole' => $auxRole] = $this->seedRoles();

        $administrator = $this->createUser($adminRole, 'admin-attendance-id@test.mx', 'Administrador');
        $subject = $this->createUser($auxRole, 'subject-attendance-id@test.mx', 'Usuario Editado');

        DB::table('control_de_horas')->insert([
            'employeeID' => 'BIO-77',
            'personName' => 'Persona del Checador',
            'authDateTime' => now(),
        ]);

        Livewire::actingAs($administrator)
            ->test(PanelAdministracion::class)
            ->call('selectUser', $subject->id)
            ->call('beginEditingUser')
            ->assertSee('BIO-77')
            ->assertSee('Persona del Checador');
    }

    public function test_organization_payment_values_are_synchronized_with_attendance_settings(): void
    {
        Storage::fake('local');
        ['adminRole' => $adminRole, 'auxRole' => $auxRole] = $this->seedRoles();
        $position = JobPosition::create(['name' => 'Auxiliar por hora', 'payment_type' => JobPosition::PAYMENT_HOURLY]);
        $area = PhysicalArea::create(['name' => 'Operaciones']);
        $administrator = $this->createUser($adminRole, 'admin-sync@test.mx', 'Administrador');
        $subject = $this->createUser($auxRole, 'subject-sync@test.mx', 'Persona Sincronizada');
        $subject->update(['employee_id' => 'BIO-SYNC']);
        $this->assignProfile($subject, $position, $area);

        Livewire::actingAs($administrator)
            ->test(PanelAdministracion::class)
            ->call('selectUser', $subject->id)
            ->call('beginEditingUser')
            ->set('userForm.hourly_rate', 44.75)
            ->set('userForm.food_allowance', 58.50)
            ->call('saveSelectedUser')
            ->assertHasNoErrors();

        $settings = json_decode(Storage::disk('local')->get('checador_settings/BIO-SYNC.json'), true);
        $this->assertEquals(44.75, $settings['hourly_rate']);
        $this->assertEquals(58.50, $settings['bonus_amount']);
    }

    public function test_editing_hierarchy_lists_exclude_the_same_person_from_the_opposite_relation(): void
    {
        ['adminRole' => $adminRole, 'contadorRole' => $contadorRole, 'auxRole' => $auxRole] = $this->seedRoles();
        $area = PhysicalArea::create(['name' => 'Contabilidad']);
        $position = JobPosition::create(['name' => 'Contador']);

        $administrator = $this->createUser($adminRole, 'admin-hierarchy@test.mx', 'Administrador');
        $subject = $this->createUser($auxRole, 'subject@test.mx', 'Usuario Editado');
        $candidate = $this->createUser($contadorRole, 'candidate@test.mx', 'Candidato Organigrama');
        $member = $this->createUser($auxRole, 'member@test.mx', 'Miembro Organigrama');

        foreach ([$subject, $candidate, $member] as $user) {
            $this->assignProfile($user, $position, $area);
        }

        app(OrganizationChartService::class)->createRelation([
            'subordinate_id' => $member->id,
            'superior_id' => $candidate->id,
        ]);

        Livewire::actingAs($administrator)
            ->test(PanelAdministracion::class)
            ->call('selectUser', $subject->id)
            ->set('userForm.subordinate_ids', [$candidate->id])
            ->set('userForm.superior_ids', [$candidate->id])
            ->assertSet('userForm.superior_ids', [$candidate->id])
            ->assertSet('userForm.subordinate_ids', []);
    }

    public function test_editing_excludes_a_superiors_ancestors_from_subordinate_selection(): void
    {
        ['adminRole' => $adminRole, 'contadorRole' => $contadorRole, 'auxRole' => $auxRole] = $this->seedRoles();

        $administrator = $this->createUser($adminRole, 'admin-lineage@test.mx', 'Administrador');
        $subject = $this->createUser($auxRole, 'subject-lineage@test.mx', 'Usuario Editado');
        $director = $this->createUser($contadorRole, 'director@test.mx', 'Director');
        $manager = $this->createUser($contadorRole, 'manager@test.mx', 'Gerente');
        $member = $this->createUser($auxRole, 'member-lineage@test.mx', 'Miembro Organigrama');

        $service = app(OrganizationChartService::class);
        $service->createRelation([
            'subordinate_id' => $manager->id,
            'superior_id' => $director->id,
        ]);
        $service->createRelation([
            'subordinate_id' => $member->id,
            'superior_id' => $manager->id,
        ]);

        Livewire::actingAs($administrator)
            ->test(PanelAdministracion::class)
            ->call('selectUser', $subject->id)
            ->set('userForm.superior_ids', [$manager->id])
            ->set('userForm.subordinate_ids', [$director->id])
            ->assertSet('userForm.superior_ids', [$manager->id])
            ->assertSet('userForm.subordinate_ids', []);
    }

    public function test_editing_keeps_two_selected_superiors(): void
    {
        ['adminRole' => $adminRole, 'contadorRole' => $contadorRole, 'auxRole' => $auxRole] = $this->seedRoles();

        $administrator = $this->createUser($adminRole, 'admin-multiple@test.mx', 'Administrador');
        $subject = $this->createUser($auxRole, 'subject-multiple@test.mx', 'Usuario Editado');
        $director = $this->createUser($contadorRole, 'director-multiple@test.mx', 'Director');
        $manager = $this->createUser($contadorRole, 'manager-multiple@test.mx', 'Gerente');
        $member = $this->createUser($auxRole, 'member-multiple@test.mx', 'Miembro Organigrama');

        $service = app(OrganizationChartService::class);
        $service->createRelation([
            'subordinate_id' => $manager->id,
            'superior_id' => $director->id,
        ]);
        $service->createRelation([
            'subordinate_id' => $member->id,
            'superior_id' => $manager->id,
        ]);

        Livewire::actingAs($administrator)
            ->test(PanelAdministracion::class)
            ->call('selectUser', $subject->id)
            ->set('userForm.superior_ids', [$manager->id, $director->id])
            ->assertSet('userForm.superior_ids', [$manager->id, $director->id]);
    }

    public function test_service_accepts_two_superiors_and_rejects_a_third_for_the_same_subordinate(): void
    {
        ['contadorRole' => $contadorRole, 'auxRole' => $auxRole] = $this->seedRoles();

        $firstBoss = $this->createUser($contadorRole, 'first-boss@test.mx', 'Primer Jefe');
        $secondBoss = $this->createUser($contadorRole, 'second-boss@test.mx', 'Segundo Jefe');
        $thirdBoss = $this->createUser($contadorRole, 'third-boss@test.mx', 'Tercer Jefe');
        $subordinate = $this->createUser($auxRole, 'single-boss@test.mx', 'Subordinado');
        $service = app(OrganizationChartService::class);

        $service->createRelation([
            'subordinate_id' => $subordinate->id,
            'superior_id' => $firstBoss->id,
        ]);

        $service->createRelation([
            'subordinate_id' => $subordinate->id,
            'superior_id' => $secondBoss->id,
        ]);

        $this->assertDatabaseHas('user_hierarchy_relations', [
            'subordinate_id' => $subordinate->id,
            'superior_id' => $firstBoss->id,
        ]);
        $this->assertDatabaseHas('user_hierarchy_relations', [
            'subordinate_id' => $subordinate->id,
            'superior_id' => $secondBoss->id,
        ]);

        $this->expectException(ValidationException::class);

        $service->createRelation([
            'subordinate_id' => $subordinate->id,
            'superior_id' => $thirdBoss->id,
        ]);
    }

    public function test_editing_offers_a_subordinate_with_one_boss_for_a_shared_leadership(): void
    {
        ['adminRole' => $adminRole, 'contadorRole' => $contadorRole, 'auxRole' => $auxRole] = $this->seedRoles();

        $administrator = $this->createUser($adminRole, 'admin-candidates@test.mx', 'Administrador');
        $firstBoss = $this->createUser($contadorRole, 'assigned-boss@test.mx', 'Jefe Actual');
        $secondBoss = $this->createUser($contadorRole, 'editing-boss@test.mx', 'Jefe Editado');
        $assignedSubordinate = $this->createUser($auxRole, 'assigned-subordinate@test.mx', 'Subordinado Ocupado');
        $availableSubordinate = $this->createUser($auxRole, 'available-subordinate@test.mx', 'Subordinado Disponible');

        app(OrganizationChartService::class)->createRelation([
            'subordinate_id' => $assignedSubordinate->id,
            'superior_id' => $firstBoss->id,
        ]);

        Livewire::actingAs($administrator)
            ->test(PanelAdministracion::class)
            ->call('selectUser', $secondBoss->id)
            ->assertViewHas('subordinateCandidates', function ($candidates) use ($assignedSubordinate, $availableSubordinate): bool {
                return $candidates->contains('id', $assignedSubordinate->id)
                    && $candidates->contains('id', $availableSubordinate->id);
            });
    }

    public function test_editing_rejects_a_superior_who_is_not_part_of_the_organization_chart(): void
    {
        ['adminRole' => $adminRole, 'contadorRole' => $contadorRole, 'auxRole' => $auxRole] = $this->seedRoles();
        $area = PhysicalArea::create(['name' => 'Contabilidad']);
        $position = JobPosition::create(['name' => 'Contador']);

        $administrator = $this->createUser($adminRole, 'admin-validation@test.mx', 'Administrador');
        $subject = $this->createUser($auxRole, 'subject-validation@test.mx', 'Usuario Editado');
        $chartSuperior = $this->createUser($contadorRole, 'chart-superior@test.mx', 'Jefe Organigrama');
        $chartMember = $this->createUser($auxRole, 'chart-member@test.mx', 'Miembro Organigrama');
        $outsideUser = $this->createUser($contadorRole, 'outside@test.mx', 'Usuario Sin Organigrama');

        foreach ([$subject, $chartSuperior, $chartMember, $outsideUser] as $user) {
            $this->assignProfile($user, $position, $area);
        }

        app(OrganizationChartService::class)->createRelation([
            'subordinate_id' => $chartMember->id,
            'superior_id' => $chartSuperior->id,
        ]);

        Livewire::actingAs($administrator)
            ->test(PanelAdministracion::class)
            ->call('selectUser', $subject->id)
            ->set('userForm.superior_ids', [$outsideUser->id])
            ->call('saveSelectedUser')
            ->assertHasErrors('userForm.superior_ids.0');
    }
}
