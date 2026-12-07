<?php

namespace App\Livewire\Administracion\Roles;

use App\Models\PermissionGroup;
use App\Models\Role;
use App\Models\User;
use App\Services\Authorization\PermissionAccessService;
use App\Services\ReferenceDataCache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Throwable;

class GestionRoles extends Component
{
    public $roles = null;

    public $search = '';

    #[Url(as: 'tab')]
    public string $activeTab = 'edit';

    public bool $embedded = false;

    public ?int $editingRoleId = null;

    /** Rol fijo cuando el formulario se abre desde un registro (editar/eliminar). */
    #[Locked]
    public ?int $lockedRoleId = null;

    public string $editingRoleName = '';

    public string $editingRoleDescription = '';

    public ?int $permissionGroupId = null;

    /** @var list<int> */
    public array $permissionIds = [];

    public string $deleteConfirmationName = '';

    public string $deleteConfirmationWord = '';

    public ?int $destinationRoleId = null;

    /** @var list<int> */
    public array $selectedUserIds = [];

    public function mount(bool $embedded = false, string $initialTab = 'edit', ?int $initialRoleId = null)
    {
        $this->embedded = $embedded;
        if ($embedded) {
            $this->activeTab = $initialTab === 'eliminar' ? 'delete' : 'edit';
        }
        if (! in_array($this->activeTab, ['edit', 'delete'], true)) {
            $this->activeTab = 'edit';
        }

        $this->loadRoles();
        if ($initialRoleId && Role::whereKey($initialRoleId)->exists()) {
            $this->selectRole($initialRoleId);
            if ($embedded && (int) $this->editingRoleId === (int) $initialRoleId) {
                $this->lockedRoleId = (int) $initialRoleId;
            }
        }
    }

    /** Pestañas «Editar» y «Eliminar» del panel (lo escrito para confirmar la baja no se arrastra). */
    public function setActiveTab(string $tab): void
    {
        $this->authorizeRoleManagement();
        abort_unless(in_array($tab, ['edit', 'delete'], true), 404);

        $this->activeTab = $tab;
        $this->deleteConfirmationName = '';
        $this->deleteConfirmationWord = '';
        $this->resetValidation();
    }

    public function updatedSearch()
    {
        $this->loadRoles();
    }

    public function deleteRole($id)
    {
        $this->authorizeRoleManagement();
        try {
            if ($this->lockedRoleId !== null) {
                $id = $this->lockedRoleId;
                $this->editingRoleId = $this->lockedRoleId;
            }

            $role_id = Role::find($id);

            if (! $role_id) {
                throw new \Exception('Rol no encontrado.');
            }

            if (in_array($role_id->role, ['Administrador', 'Coordinador', 'Contador', 'Auxiliar'], true)
                || $role_id->users()->exists()) {
                session()->flash('error', 'No se puede eliminar un rol base ni un rol con usuarios asociados.');

                return;
            }

            if ((int) $this->editingRoleId !== (int) $role_id->id) {
                $this->addError('editingRoleId', 'Selecciona el rol antes de eliminarlo.');

                return;
            }

            if ($this->normalizeConfirmation($this->deleteConfirmationName) !== $this->normalizeConfirmation($role_id->role)) {
                $this->addError('deleteConfirmationName', 'Escribe exactamente el nombre del rol.');

                return;
            }

            if (mb_strtoupper(trim($this->deleteConfirmationWord)) !== 'ELIMINAR') {
                $this->addError('deleteConfirmationWord', 'Escribe la palabra ELIMINAR.');

                return;
            }

            $role_id->delete();
            $references = app(ReferenceDataCache::class);
            $references->forgetAdministration();
            $references->forgetOrganizationDashboard();
            session()->flash('success', 'Rol eliminado exitosamente.');

            $this->loadRoles();
            $this->clearRoleSelection();

            if (! $this->embedded) {
                return redirect()->route('administracion.role', ['tab' => 'delete']);
            }
        } catch (\Exception $e) {
            report($e);
            session()->flash('error', 'Ocurrió un error al eliminar el rol: '.$e->getMessage());

            return;
        }
    }

    public function cancel()
    {
        if ($this->embedded) {
            $this->dispatch('role-management-closed');

            return;
        }

        return redirect()->route('administracion.index');
    }

    public function editRole(int $roleId): void
    {
        $this->selectRole($roleId);
    }

    public function updatedEditingRoleId($roleId): void
    {
        if ($this->lockedRoleId !== null && (int) $roleId !== $this->lockedRoleId) {
            $this->editingRoleId = $this->lockedRoleId;

            return;
        }

        if (filled($roleId)) {
            $this->selectRole((int) $roleId);
        } else {
            $this->clearRoleSelection();
        }
    }

    public function selectRole(int $roleId): void
    {
        if ($this->lockedRoleId !== null && $roleId !== $this->lockedRoleId) {
            $roleId = $this->lockedRoleId;
        }

        $role = Role::query()->with('accessPermissions:id')->withCount('users')->findOrFail($roleId);

        $this->editingRoleId = $role->id;
        $this->editingRoleName = $role->role;
        $this->editingRoleDescription = (string) ($role->description ?? '');
        $this->permissionGroupId = $role->permission_group_id ? (int) $role->permission_group_id : null;
        $this->permissionIds = $role->accessPermissions->pluck('id')->map(fn ($id) => (int) $id)->all();
        $this->deleteConfirmationName = '';
        $this->deleteConfirmationWord = '';
        $this->destinationRoleId = null;
        $this->selectedUserIds = [];
        $this->resetValidation();
    }

    public function selectPermissionGroup(int $groupId): void
    {
        $group = PermissionGroup::query()->with('permissions:id')->findOrFail($groupId);

        $this->permissionGroupId = $group->id;
        $this->permissionIds = $group->permissions->pluck('id')->map(fn ($id) => (int) $id)->all();
        $this->resetValidation(['permissionGroupId']);
    }

    public function saveEditedRole(PermissionAccessService $permissions): void
    {
        $this->authorizeRoleManagement();
        if ($this->lockedRoleId !== null) {
            $this->editingRoleId = $this->lockedRoleId;
        }

        abort_unless($this->editingRoleId, 404);

        $role = Role::query()->findOrFail($this->editingRoleId);
        $isSystemRole = in_array($role->role, ['Administrador', 'Coordinador', 'Contador', 'Auxiliar'], true);
        if ($isSystemRole) {
            $this->editingRoleName = $role->role;
        }

        $data = $this->validate([
            'editingRoleName' => [
                'required',
                'string',
                'max:255',
                Rule::unique('roles', 'role')->ignore($role->id),
            ],
            'editingRoleDescription' => ['nullable', 'string', 'max:255'],
            'permissionGroupId' => ['required', 'integer', 'exists:permission_groups,id'],
        ], [
            'permissionGroupId.required' => 'Selecciona el grupo de permisos que tendrá este rol.',
        ]);

        try {
            DB::transaction(function () use ($role, $data, $permissions): void {
                $role->update([
                    'role' => $data['editingRoleName'],
                    'description' => $data['editingRoleDescription'] ?: null,
                ]);
                $permissions->syncRolePermissionGroup($role, (int) $data['permissionGroupId']);
            });

            $references = app(ReferenceDataCache::class);
            $references->forgetAdministration();
            $references->forgetOrganizationDashboard();
            $this->loadRoles();
            $this->selectRole($role->id);
            session()->flash('success', 'Rol y grupo de permisos actualizados correctamente.');
        } catch (Throwable $e) {
            report($e);
            $this->addError('editingRoleId', 'No pudimos actualizar el rol. Inténtalo nuevamente.');
        }
    }

    public function clearRoleSelection(): void
    {
        $this->editingRoleId = null;
        $this->editingRoleName = '';
        $this->editingRoleDescription = '';
        $this->permissionGroupId = null;
        $this->permissionIds = [];
        $this->deleteConfirmationName = '';
        $this->deleteConfirmationWord = '';
        $this->destinationRoleId = null;
        $this->selectedUserIds = [];
        $this->resetValidation();
    }

    public function render()
    {
        $permissionCatalog = app(ReferenceDataCache::class)->permissionCatalog();

        return view('livewire.administracion.roles.gestion-roles', [
            'selectedRole' => $this->editingRoleId
                ? Role::query()->withCount(['users', 'accessPermissions'])->find($this->editingRoleId)
                : null,
            'permissionGroups' => $permissionCatalog['groups'],
            'availablePermissions' => $permissionCatalog['permissions'],
            'assignedUsers' => $this->editingRoleId
                ? User::query()->where('role_id', $this->editingRoleId)->orderBy('name')->orderBy('last_name')->get(['id', 'name', 'last_name', 'email'])
                : collect(),
            'otherUsers' => $this->editingRoleId
                ? User::query()->where(fn ($query) => $query->whereNull('role_id')->orWhere('role_id', '<>', $this->editingRoleId))->orderBy('name')->orderBy('last_name')->get(['id', 'name', 'last_name', 'email'])
                : collect(),
        ])->layout('layouts.app');
    }

    private function loadRoles(): void
    {
        $this->roles = Role::query()
            ->with('permissionGroup:id,name')
            ->withCount(['users', 'accessPermissions'])
            ->orderBy('role')
            ->get();
    }

    public function moveSelectedUsers(): void
    {
        $this->authorizeRoleManagement();
        $data = $this->validate([
            'editingRoleId' => ['required', 'exists:roles,id'],
            'destinationRoleId' => ['required', 'integer', 'exists:roles,id', Rule::notIn([$this->editingRoleId])],
            'selectedUserIds' => ['required', 'array', 'min:1'],
            'selectedUserIds.*' => ['integer', 'exists:users,id'],
        ]);

        $ids = array_values(array_unique(array_map('intval', $data['selectedUserIds'])));
        DB::transaction(function () use ($data, $ids): void {
            User::query()->whereKey($ids)->where('role_id', $data['editingRoleId'])
                ->update(['role_id' => $data['destinationRoleId']]);
        });
        $this->selectedUserIds = [];
        $this->loadRoles();
        $this->selectRole((int) $data['editingRoleId']);
    }

    public function assignUser(int $userId): void
    {
        $this->authorizeRoleManagement();
        abort_unless($this->editingRoleId, 404);
        User::query()->whereKey($userId)
            ->where(fn ($query) => $query->whereNull('role_id')->orWhere('role_id', '<>', $this->editingRoleId))
            ->update(['role_id' => $this->editingRoleId]);
        $this->loadRoles();
    }

    private function authorizeRoleManagement(): void
    {
        abort_unless(auth()->user() && app(PermissionAccessService::class)
            ->allows(auth()->user(), 'administration.roles.manage'), 403);
    }

    private function normalizeConfirmation(?string $value): string
    {
        $value = preg_replace('/\s+/u', ' ', trim((string) $value)) ?? '';

        return mb_strtoupper($value, 'UTF-8');
    }
}
