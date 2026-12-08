<?php

namespace Tests\Feature;

use App\Livewire\Administracion\PanelAdministracion;
use App\Models\AccessPermission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\TestCase;

class AdministrationGuideTest extends TestCase
{
    use RefreshDatabase;

    public function test_administration_links_and_downloads_its_pdf_guide(): void
    {
        $role = Role::create(['role' => 'Gestión organizacional']);
        $role->accessPermissions()->attach(
            AccessPermission::query()->where('key', 'administration.organization.manage')->pluck('id')->all(),
        );
        $user = $this->createUser($role, 'guia-administracion@test.mx');

        Livewire::actingAs($user)
            ->test(PanelAdministracion::class)
            ->assertSeeHtml(route('section.guide', 'administracion'))
            ->assertSee('Descargar guía PDF');

        $this->actingAs($user)
            ->get(route('section.guide', 'administracion'))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_administration_guide_requires_the_administration_permission(): void
    {
        $role = Role::create(['role' => 'Sin administración']);
        $user = $this->createUser($role, 'sin-administracion@test.mx');

        $this->actingAs($user)
            ->get(route('section.guide', 'administracion'))
            ->assertForbidden();
    }

    private function createUser(Role $role, string $email): User
    {
        return User::create([
            'name' => 'Persona de prueba',
            'email' => $email,
            'password' => Hash::make('secret-password'),
            'role_id' => $role->id,
        ]);
    }
}
