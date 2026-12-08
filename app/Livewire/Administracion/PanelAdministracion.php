<?php

namespace App\Livewire\Administracion;

use App\Livewire\Concerns\ConfirmsImpact;
use App\Models\Customer;
use App\Models\AccessPermission;
use App\Models\JobPosition;
use App\Models\PermissionGroup;
use App\Models\PhysicalArea;
use App\Models\Role;
use App\Models\SubService;
use App\Models\User;
use App\Models\UserHierarchyRelation;
use App\Models\UserInterns;
use App\Models\UserOrganizationalProfile;
use App\Services\Administracion\OrganizationChartService;
use App\Services\Authorization\PermissionAccessService;
use App\Services\ReferenceDataCache;
use App\Services\TimeControl\AttendanceSettingsService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\WithFileUploads;

class PanelAdministracion extends Component
{
    use ConfirmsImpact;
    use WithFileUploads;

    /** Foto y portada que el administrador sube a la ficha de otra persona (se aplican al guardar). */
    public $userPhoto = null;

    public $userCover = null;

    public bool $removeUserPhoto = false;

    public bool $removeUserCover = false;

    public $totalUsers = 0;

    public $totalRoles = 0;

    public $totalPermissions = 0;

    public ?int $selectedPhysicalAreaId = null;

    public string $orgChartQuery = '';

    public array $orgChartSearchResults = [];

    /** true cuando el componente se muestra como el apartado «Organigrama» (y no como Administración). */
    public bool $orgChartPage = false;

    /** Solo la ficha de usuario (sin organigrama ni panel), para abrirla desde otras pantallas como el reloj checador. */
    #[Locked]
    public bool $fichaOnly = false;

    /** Sello del directorio que ya tiene la pantalla: el directorio (~180 KB) solo se reenvía cuando cambia. */
    public string $directoryStamp = '';

    /** El árbol se arma después de abrir la pantalla (wire:init), para que el apartado abra al instante aunque haya muchos usuarios. */
    public bool $orgChartLoaded = false;

    /** Sello del organigrama que tiene la pantalla: si en la base cambia (otra persona movió a alguien), se vuelve a dibujar. */
    public string $orgChartSignature = '';

    public ?array $selectedUserDetails = null;

    public ?int $selectedUserId = null;

    public bool $isEditingUser = false;

    /** La ficha de usuario es el único formulario: también sirve para crear (vacía) y para elegir a quién editar o eliminar. */
    public bool $isCreatingUser = false;

    /** «editar» o «eliminar» mientras se elige a la persona en la ficha (botones sin una persona elegida). */
    public ?string $userPickerAction = null;

    public array $userForm = [];

    /** Apartados que la persona podrá ver al guardar (la UI los presenta como una sola lista de casillas). */
    public array $userEffectivePermissionIds = [];

    /** Accesos tal como estaban guardados al abrir la ficha (para «Restablecer»). */
    public array $userSavedPermissionIds = [];

    /** Apartados incluidos por el rol actual; sirve para restaurar el paquete con un botón. */
    public array $userRolePermissionIds = [];

    public string $deleteConfirmationName = '';

    /** Lo escrito en los buscadores de Jefe directo y Subordinados (la búsqueda se hace en el servidor). */
    public string $superiorSearch = '';

    public string $subordinateSearch = '';

    /** Cuántas personas se muestran como máximo en esas listas (más las ya marcadas); con muchas personas hay que buscar. */
    public const HIERARCHY_LIST_LIMIT = 50;

    /** Pestaña abierta en la ficha al editar: data, hierarchy, clock, access o delete (la última, para eliminar). */
    public string $userFormSection = 'data';

    public string $activeTab = 'datos';

    public bool $showUserManagementModal = false;

    public string $userManagementInitialTab = 'crear';

    public ?int $userManagementInitialUserId = null;

    public bool $showRoleManagementModal = false;

    public string $roleManagementInitialTab = 'crear';

    public ?int $roleManagementInitialRoleId = null;

    public bool $showAssignmentModal = false;

    public string $assignmentModalTab = 'crear';

    public ?int $assignmentModalCustomerId = null;

    public int $assignmentModalInstance = 0;

    public bool $showPermissionsModal = false;

    public string $permissionCatalogInitialTab = 'crear';

    public ?int $permissionCatalogInitialRecordId = null;

    public int $permissionCatalogModalInstance = 0;

    public bool $showCustomerManagementModal = false;

    public string $customerManagementInitialTab = 'crear';

    public ?int $customerManagementInitialRecordId = null;

    public int $customerManagementModalInstance = 0;

    public bool $showActivityManagementModal = false;

    public string $activityManagementInitialTab = 'crear';

    public ?int $activityManagementInitialRecordId = null;

    public int $activityManagementModalInstance = 0;

    public bool $showJobPositionModal = false;

    public bool $showPhysicalAreaModal = false;

    public string $newJobPositionName = '';

    public string $newJobPositionPaymentType = JobPosition::PAYMENT_FULL_TIME;

    public string $newPhysicalAreaName = '';

    public string $jobPositionModalTab = 'crear';

    public ?int $selectedJobPositionId = null;

    /** Puesto fijo cuando el formulario se abre desde un registro (editar/eliminar). */
    #[Locked]
    public ?int $lockedJobPositionId = null;

    public string $editJobPositionName = '';

    public string $editJobPositionPaymentType = JobPosition::PAYMENT_FULL_TIME;

    public string $deleteJobPositionConfirmation = '';

    public string $physicalAreaModalTab = 'crear';

    public ?int $selectedPhysicalAreaManagementId = null;

    /** Área fija cuando el formulario se abre desde un registro (editar/eliminar). */
    #[Locked]
    public ?int $lockedPhysicalAreaId = null;

    public string $editPhysicalAreaName = '';

    public string $deletePhysicalAreaConfirmation = '';

    public function setActiveTab(string $tab): void
    {
        $this->activeTab = $tab;
    }

    public function openUserManagement(string $tab, ?int $userId = null): void
    {
        abort_unless(in_array($tab, ['crear', 'editar', 'eliminar'], true), 404);
        abort_unless(app(\App\Services\Authorization\PermissionAccessService::class)
            ->allows(auth()->user(), 'administration.users.manage'), 403);
        if ($userId !== null) {
            abort_unless($tab !== 'crear' && User::whereKey($userId)->exists(), 404);
        }

        // Un solo formulario para todo: la ficha de usuario
        if ($tab === 'crear') {
            $this->startCreatingUser();

            return;
        }
        if ($userId === null) {
            $this->closeUserDetails();
            $this->userPickerAction = $tab;
            $this->selectedUserDetails = ['id' => null, 'name' => $tab === 'editar' ? 'Editar usuario' : 'Eliminar usuario'];

            return;
        }
        $this->selectUser($userId);
        $this->beginEditingUser();
        // Eliminar ya no es una ventana aparte: es la última pestaña de la ficha.
        if ($tab === 'eliminar') {
            $this->userFormSection = 'delete';
        }
    }

    /**
     * Contraseña sugerida para una persona nueva: primer apellido + año actual + punto (ej. «Ortiz2026.»). Sin apellido,
     * vacía los dos campos.
     */
    public function suggestUserPassword(): void
    {
        $firstSurname = preg_split('/\s+/', trim((string) ($this->userForm['last_name'] ?? '')))[0] ?? '';
        $firstSurname = preg_replace('/[^A-Za-z0-9]/', '', \Illuminate\Support\Str::ascii($firstSurname));
        $suggested = $firstSurname === '' ? '' : \Illuminate\Support\Str::ucfirst(\Illuminate\Support\Str::lower($firstSurname)).now()->year.'.';

        $this->userForm['password'] = $suggested;
        $this->userForm['password_confirmation'] = $suggested;
        $this->resetValidation(['userForm.password', 'userForm.password_confirmation']);
    }

    /** Desde «Elegir usuario» de la ficha: abre a esa persona para editarla o eliminarla. */
    public function pickUserForAction(int $userId): void
    {
        $action = $this->userPickerAction ?? 'editar';
        $this->userPickerAction = null;
        $this->openUserManagement($action, $userId);
    }

    /** Ficha vacía para dar de alta a una persona (mismo formulario que editar). */
    public function startCreatingUser(?string $presetRole = null): void
    {
        $this->ensureOrganizationAdministrator();
        abort_unless(app(\App\Services\Authorization\PermissionAccessService::class)
            ->allows(auth()->user(), 'administration.users.manage'), 403);

        $roleId = $presetRole ? Role::query()->where('role', $presetRole)->value('id') : null;
        $this->resetErrorBag();
        $this->closeUserDetails();
        $this->isCreatingUser = true;
        $this->isEditingUser = true;
        $this->selectedUserDetails = ['id' => null, 'name' => 'Nuevo usuario'];
        $this->userForm = [
            'name' => '',
            'last_name' => '',
            'email' => '',
            'birth_date' => null,
            'gender' => null,
            'profile_description' => '',
            'instagram_url' => '',
            'facebook_url' => '',
            'role_id' => $roleId,
            'employee_id' => '',
            'job_position_id' => null,
            'physical_area_id' => null,
            'hourly_rate' => 25,
            'food_allowance' => 50,
            'superior_ids' => [],
            'subordinate_ids' => [],
            'password' => '',
            'password_confirmation' => '',
            'is_auxiliar' => mb_strtolower((string) $presetRole) === 'auxiliar',
            'is_hourly_position' => false,
        ];
        $this->userRolePermissionIds = $roleId
            ? app(PermissionAccessService::class)->permissionIdsForRole(Role::find($roleId))
            : [];
        $this->userEffectivePermissionIds = $this->userRolePermissionIds;
    }

    #[On('user-management-closed')]
    public function closeUserManagement(): void
    {
        $this->showUserManagementModal = false;
        $this->userManagementInitialUserId = null;
    }

    public function openRoleManagement(string $tab, ?int $roleId = null): void
    {
        abort_unless(in_array($tab, ['crear', 'editar', 'eliminar'], true), 404);
        abort_unless(app(\App\Services\Authorization\PermissionAccessService::class)
            ->allows(auth()->user(), 'administration.roles.manage'), 403);
        if ($roleId !== null) {
            abort_unless($tab !== 'crear' && Role::whereKey($roleId)->exists(), 404);
        }

        $this->roleManagementInitialTab = $tab;
        $this->roleManagementInitialRoleId = $roleId;
        $this->showPermissionsModal = false;
        $this->showRoleManagementModal = true;
    }

    public function openPermissionRoleEditor(int $roleId): void
    {
        abort_unless(app(\App\Services\Authorization\PermissionAccessService::class)
            ->allows(auth()->user(), 'administration.roles.manage'), 403);
        abort_unless(Role::whereKey($roleId)->exists(), 404);

        $this->showPermissionsModal = false;
        $this->roleManagementInitialTab = 'editar';
        $this->roleManagementInitialRoleId = $roleId;
        $this->showRoleManagementModal = true;
    }

    /** @param  list<int|string>  $userIds */
    public function assignDirectoryRoleUsers(int $roleId, array $userIds): array
    {
        $this->ensureCanManageRoles();
        $role = Role::query()->findOrFail($roleId);
        $validatedUserIds = $this->validatedDirectoryRoleUserIds($userIds);

        User::query()
            ->whereKey($validatedUserIds)
            ->where('role_id', '<>', $role->id)
            ->update(['role_id' => $role->id]);

        return $this->freshRoleDirectoryCatalog();
    }

    /** @param  list<int|string>  $userIds */
    public function moveDirectoryRoleUsers(int $roleId, array $userIds, int $destinationRoleId): array
    {
        $this->ensureCanManageRoles();
        $role = Role::query()->findOrFail($roleId);
        $destinationRole = Role::query()->findOrFail($destinationRoleId);

        if ((int) $role->id === (int) $destinationRole->id) {
            throw ValidationException::withMessages([
                'destinationRoleId' => 'Selecciona un rol de destino diferente.',
            ]);
        }

        $validatedUserIds = $this->validatedDirectoryRoleUserIds($userIds);

        User::query()
            ->whereKey($validatedUserIds)
            ->where('role_id', $role->id)
            ->update(['role_id' => $destinationRole->id]);

        return $this->freshRoleDirectoryCatalog();
    }

    #[On('role-management-closed')]
    #[On('role-form-closed')]
    #[On('role-form-saved')]
    public function closeRoleManagement(): void
    {
        $this->showRoleManagementModal = false;
    }

    // Alpine puede resolver el cierre del modal anidado contra este componente padre.
    // Mantener la misma acción evita un 500 al cerrar Roles durante una actualización.
    public function cancel(): void
    {
        if ($this->showRoleManagementModal) {
            $this->closeRoleManagement();
        }
    }

    public function openAssignmentModal(string $tab = 'crear', ?int $customerId = null): void
    {
        abort_unless(app(\App\Services\Authorization\PermissionAccessService::class)
            ->allows(auth()->user(), 'administration.assignments.manage'), 403);
        abort_unless(in_array($tab, ['crear', 'editar', 'eliminar', 'relationships', 'interns'], true), 404);
        if ($customerId !== null) {
            abort_unless($tab !== 'crear' && Customer::whereKey($customerId)->exists(), 404);
        }
        $this->assignmentModalTab = $tab;
        $this->assignmentModalCustomerId = $customerId;
        $this->assignmentModalInstance++;
        $this->showAssignmentModal = true;
    }

    public function setAssignmentModalTab(string $tab): void
    {
        abort_unless(in_array($tab, ['crear', 'editar', 'eliminar', 'relationships', 'interns'], true), 404);
        $this->assignmentModalTab = $tab;
    }

    public function closeAssignmentModal(): void
    {
        $this->showAssignmentModal = false;
        $this->assignmentModalCustomerId = null;
    }

    #[On('customer-catalog-updated')]
    #[On('activity-catalog-updated')]
    #[On('permission-catalog-updated')]
    #[On('assignments-updated')]
    public function refreshOrganizationDirectory(): void
    {
        // El render siguiente obtiene el directorio recién invalidado: su sello cambia y se vuelve a enviar.
    }

    public function mount(OrganizationChartService $chartService, bool $fichaOnly = false): void
    {
        if ($fichaOnly) {
            // Se comporta como el organigrama (sin las tarjetas del panel) y no carga el árbol: solo espera a que le pidan una ficha.
            $this->fichaOnly = true;
            $this->orgChartPage = true;

            return;
        }

        $this->totalUsers = User::count();
        $this->totalRoles = Role::count();
        $this->showPermissionsModal = request()->routeIs('administracion.permissions');

        $this->orgChartPage = request()->routeIs('organigrama.index');

        // Las páginas sueltas de crear y editar usuario ahora abren la ficha única (?usuario=nuevo o ?usuario=ID)
        $requestedUser = request()->query('usuario');
        if ($requestedUser !== null && $this->canManageOrganization()) {
            try {
                if ($requestedUser === 'nuevo') {
                    $this->startCreatingUser(request()->query('rol') === 'auxiliar' ? 'Auxiliar' : null);
                } elseif (ctype_digit((string) $requestedUser) && User::whereKey((int) $requestedUser)->exists()) {
                    $this->openUserManagement(request()->query('modo') === 'eliminar' ? 'eliminar' : 'editar', (int) $requestedUser);
                }
            } catch (\Throwable $exception) {
                report($exception);
            }
        }

        // En el Organigrama el árbol llega ya en la primera respuesta: sus datos se guardan en caché (unos 15 ms) y así no
        // hace falta una segunda petición que vuelva a dibujar toda la pantalla ni se ve «Cargando…» con los números en 0.
        if ($this->orgChartPage && $this->canManageOrganization()) {
            try {
                $this->loadOrgChart($chartService);
            } catch (\Throwable $exception) {
                // Si algo falla, se pide después con wire:init como antes
                report($exception);
                $this->orgChartLoaded = false;
            }
        }
    }

    public function loadOrgChartData(OrganizationChartService $chartService): void
    {
        if ($this->orgChartPage && $this->canManageOrganization()) {
            $this->loadOrgChart($chartService);
        }

        $this->orgChartLoaded = true;
    }

    public function openPermissionsModal(string $tab = 'crear', ?int $recordId = null): void
    {
        $this->ensureOrganizationAdministrator();
        abort_unless(in_array($tab, ['crear', 'editar', 'eliminar'], true), 404);
        if ($recordId !== null) {
            abort_unless($tab !== 'crear' && PermissionGroup::whereKey($recordId)->exists(), 404);
        }
        $this->permissionCatalogInitialTab = $tab;
        $this->permissionCatalogInitialRecordId = $recordId;
        $this->permissionCatalogModalInstance++;
        $this->showPermissionsModal = true;
    }

    public function closePermissionsModal(): void
    {
        $this->showPermissionsModal = false;
        $this->permissionCatalogInitialRecordId = null;
    }

    public function openCustomerManagement(string $tab = 'crear', ?int $recordId = null): void
    {
        abort_unless(auth()->user()?->isAdmin(), 403);
        abort_unless(in_array($tab, ['crear', 'editar', 'eliminar'], true), 404);
        if ($recordId !== null) {
            abort_unless($tab !== 'crear' && Customer::whereKey($recordId)->exists(), 404);
        }
        $this->customerManagementInitialTab = $tab;
        $this->customerManagementInitialRecordId = $recordId;
        $this->customerManagementModalInstance++;
        $this->showCustomerManagementModal = true;
    }

    public function openActivityManagement(string $tab = 'crear', ?int $recordId = null): void
    {
        abort_unless(auth()->user()?->isAdmin(), 403);
        abort_unless(in_array($tab, ['crear', 'editar', 'eliminar'], true), 404);
        if ($recordId !== null) {
            abort_unless($tab !== 'crear' && SubService::whereKey($recordId)->exists(), 404);
        }
        $this->activityManagementInitialTab = $tab;
        $this->activityManagementInitialRecordId = $recordId;
        $this->activityManagementModalInstance++;
        $this->showActivityManagementModal = true;
    }

    public function openJobPositionModal(string $tab = 'crear', ?int $positionId = null): void
    {
        $this->ensureOrganizationAdministrator();
        abort_unless(in_array($tab, ['crear', 'editar', 'eliminar'], true), 404);
        $this->showPhysicalAreaModal = false;
        $this->showPermissionsModal = false;
        $this->newJobPositionName = '';
        $this->newJobPositionPaymentType = JobPosition::PAYMENT_FULL_TIME;
        $this->jobPositionModalTab = $tab;
        $this->selectedJobPositionId = null;
        $this->lockedJobPositionId = null;
        $this->editJobPositionName = '';
        $this->editJobPositionPaymentType = JobPosition::PAYMENT_FULL_TIME;
        $this->deleteJobPositionConfirmation = '';
        $this->resetValidation(['newJobPositionName', 'selectedJobPositionId', 'editJobPositionName', 'deleteJobPositionConfirmation']);
        if ($positionId !== null) {
            abort_unless($tab !== 'crear' && JobPosition::whereKey($positionId)->exists(), 404);
            $this->lockedJobPositionId = (int) $positionId;
            $this->updatedSelectedJobPositionId($positionId);
        }
        $this->showJobPositionModal = true;
    }

    public function closeJobPositionModal(): void
    {
        $this->showJobPositionModal = false;
        $this->lockedJobPositionId = null;
        $this->newJobPositionName = '';
        $this->newJobPositionPaymentType = JobPosition::PAYMENT_FULL_TIME;
        $this->selectedJobPositionId = null;
        $this->editJobPositionName = '';
        $this->editJobPositionPaymentType = JobPosition::PAYMENT_FULL_TIME;
        $this->deleteJobPositionConfirmation = '';
        $this->resetValidation(['newJobPositionName', 'selectedJobPositionId', 'editJobPositionName', 'deleteJobPositionConfirmation']);
    }

    public function saveJobPosition(): void
    {
        $this->ensureOrganizationAdministrator();
        $this->newJobPositionName = $this->normalizeCatalogName($this->newJobPositionName);

        $data = $this->validate([
            'newJobPositionName' => ['required', 'string', 'max:255', Rule::unique('job_positions', 'name')],
            'newJobPositionPaymentType' => ['required', Rule::in(JobPosition::paymentTypes())],
        ], [
            'newJobPositionName.required' => 'El nombre del puesto es obligatorio.',
            'newJobPositionName.max' => 'El nombre del puesto no debe exceder los 255 caracteres.',
            'newJobPositionName.unique' => 'Este puesto de trabajo ya existe.',
        ]);

        DB::transaction(function () use ($data): void {
            JobPosition::create([
                'name' => $data['newJobPositionName'],
                'payment_type' => $data['newJobPositionPaymentType'],
            ]);
        });

        $this->closeJobPositionModal();
        $this->forgetOrganizationReferenceData();
        $this->notify('Puesto de trabajo agregado correctamente.');
    }

    public function setJobPositionModalTab(string $tab): void
    {
        $this->ensureOrganizationAdministrator();
        abort_unless(in_array($tab, ['crear', 'editar', 'eliminar'], true), 404);

        $this->jobPositionModalTab = $tab;
        $this->selectedJobPositionId = null;
        $this->editJobPositionName = '';
        $this->editJobPositionPaymentType = JobPosition::PAYMENT_FULL_TIME;
        $this->deleteJobPositionConfirmation = '';
        $this->resetValidation(['selectedJobPositionId', 'editJobPositionName', 'deleteJobPositionConfirmation']);

        if ($this->lockedJobPositionId !== null && $tab !== 'crear') {
            $this->updatedSelectedJobPositionId($this->lockedJobPositionId);
        }
    }

    public function updatedSelectedJobPositionId($positionId): void
    {
        if ($this->lockedJobPositionId !== null && (int) $positionId !== $this->lockedJobPositionId) {
            $this->selectedJobPositionId = $this->lockedJobPositionId;

            return;
        }

        $this->ensureOrganizationAdministrator();

        $this->selectedJobPositionId = filled($positionId) ? (int) $positionId : null;
        $position = $this->selectedJobPositionId
            ? JobPosition::findOrFail($this->selectedJobPositionId)
            : null;
        $this->editJobPositionName = (string) ($position?->name ?? '');
        $this->editJobPositionPaymentType = (string) ($position?->payment_type ?? JobPosition::PAYMENT_FULL_TIME);
        $this->deleteJobPositionConfirmation = '';
        $this->resetValidation(['selectedJobPositionId', 'editJobPositionName', 'deleteJobPositionConfirmation']);
    }

    public function updateJobPosition(OrganizationChartService $chartService): void
    {
        $this->ensureOrganizationAdministrator();
        if ($this->lockedJobPositionId !== null) {
            $this->selectedJobPositionId = $this->lockedJobPositionId;
        }
        $this->editJobPositionName = $this->normalizeCatalogName($this->editJobPositionName);

        $data = $this->validate([
            'selectedJobPositionId' => ['required', 'integer', 'exists:job_positions,id'],
            'editJobPositionName' => ['required', 'string', 'max:255', Rule::unique('job_positions', 'name')->ignore($this->selectedJobPositionId)],
            'editJobPositionPaymentType' => ['required', Rule::in(JobPosition::paymentTypes())],
        ]);

        DB::transaction(function () use ($data): void {
            JobPosition::findOrFail($data['selectedJobPositionId'])->update([
                'name' => $data['editJobPositionName'],
                'payment_type' => $data['editJobPositionPaymentType'],
            ]);

            if ($data['editJobPositionPaymentType'] === JobPosition::PAYMENT_FULL_TIME) {
                UserOrganizationalProfile::query()
                    ->where('job_position_id', $data['selectedJobPositionId'])
                    ->where('is_active', true)
                    ->update(['hourly_rate' => 0, 'food_allowance' => 0]);
            }
        });

        $this->loadOrgChart($chartService);
        $this->forgetOrganizationReferenceData();
        $this->notify('Puesto de trabajo actualizado correctamente.');
    }

    public function deleteJobPosition(OrganizationChartService $chartService): void
    {
        $this->ensureOrganizationAdministrator();
        if ($this->lockedJobPositionId !== null) {
            $this->selectedJobPositionId = $this->lockedJobPositionId;
        }

        $data = $this->validate([
            'selectedJobPositionId' => ['required', 'integer', 'exists:job_positions,id'],
            'deleteJobPositionConfirmation' => ['required', 'string'],
        ], [
            'deleteJobPositionConfirmation.required' => 'Escribe manualmente el nombre exacto del puesto.',
        ]);

        $positionId = $data['selectedJobPositionId'];
        $position = JobPosition::findOrFail($positionId);

        if (mb_strtolower($this->normalizeCatalogName($data['deleteJobPositionConfirmation'])) !== mb_strtolower($this->normalizeCatalogName($position->name))) {
            $this->addError('deleteJobPositionConfirmation', 'El nombre escrito no coincide exactamente con el puesto seleccionado.');

            return;
        }

        if (DB::table('time_entries')->where('job_position_id_snapshot', $positionId)->exists()) {
            $this->addError('selectedJobPositionId', 'No se puede eliminar este puesto porque forma parte del historial de horas.');

            return;
        }

        // Seguro: si alguien tiene este puesto, se avisa a quién se le quita antes de borrarlo.
        $affected = $this->peopleUsingCatalog('job_position_id', $positionId);
        if ($affected !== [] && $this->askImpact(
            'deleteJobPosition',
            $this->peopleLabel(count($affected)).' '.(count($affected) === 1 ? 'quedará' : 'quedarán').' sin puesto',
            'Al eliminar «'.$position->name.'», '.(count($affected) === 1 ? 'esta persona se queda' : 'estas personas se quedan').' sin puesto en el organigrama hasta que les asignes otro. No se puede deshacer.',
            $affected,
            'Sí, eliminar',
            true,
        )) {
            return;
        }

        DB::transaction(function () use ($positionId): void {
            UserOrganizationalProfile::where('job_position_id', $positionId)->update(['job_position_id' => null]);
            UserHierarchyRelation::where('job_position_id', $positionId)->update(['job_position_id' => null]);
            JobPosition::findOrFail($positionId)->delete();
        });

        $this->selectedJobPositionId = null;
        $this->editJobPositionName = '';
        $this->editJobPositionPaymentType = JobPosition::PAYMENT_FULL_TIME;
        $this->deleteJobPositionConfirmation = '';
        $this->loadOrgChart($chartService);
        $this->forgetOrganizationReferenceData();
        $this->notify('Puesto eliminado. Los usuarios relacionados quedaron sin puesto asignado.');
    }

    public function openPhysicalAreaModal(string $tab = 'crear', ?int $areaId = null): void
    {
        $this->ensureOrganizationAdministrator();
        abort_unless(in_array($tab, ['crear', 'editar', 'eliminar'], true), 404);
        $this->showJobPositionModal = false;
        $this->showPermissionsModal = false;
        $this->newPhysicalAreaName = '';
        $this->physicalAreaModalTab = $tab;
        $this->selectedPhysicalAreaManagementId = null;
        $this->lockedPhysicalAreaId = null;
        $this->editPhysicalAreaName = '';
        $this->deletePhysicalAreaConfirmation = '';
        $this->resetValidation('newPhysicalAreaName');
        if ($areaId !== null) {
            abort_unless($tab !== 'crear' && PhysicalArea::whereKey($areaId)->exists(), 404);
            $this->lockedPhysicalAreaId = (int) $areaId;
            $this->updatedSelectedPhysicalAreaManagementId($areaId);
        }
        $this->showPhysicalAreaModal = true;
    }

    public function closePhysicalAreaModal(): void
    {
        $this->showPhysicalAreaModal = false;
        $this->lockedPhysicalAreaId = null;
        $this->newPhysicalAreaName = '';
        $this->selectedPhysicalAreaManagementId = null;
        $this->editPhysicalAreaName = '';
        $this->deletePhysicalAreaConfirmation = '';
        $this->resetValidation(['newPhysicalAreaName', 'selectedPhysicalAreaManagementId', 'editPhysicalAreaName', 'deletePhysicalAreaConfirmation']);
    }

    public function savePhysicalArea(): void
    {
        $this->ensureOrganizationAdministrator();
        $this->newPhysicalAreaName = $this->normalizeCatalogName($this->newPhysicalAreaName);

        $data = $this->validate([
            'newPhysicalAreaName' => ['required', 'string', 'max:255', Rule::unique('physical_areas', 'name')],
        ], [
            'newPhysicalAreaName.required' => 'El nombre del área o departamento es obligatorio.',
            'newPhysicalAreaName.max' => 'El nombre del área no debe exceder los 255 caracteres.',
            'newPhysicalAreaName.unique' => 'Esta área o departamento ya existe.',
        ]);

        DB::transaction(function () use ($data): void {
            PhysicalArea::create(['name' => $data['newPhysicalAreaName']]);
        });

        $this->closePhysicalAreaModal();
        $this->forgetOrganizationReferenceData();
        $this->notify('Área o departamento agregado correctamente.');
    }

    public function setPhysicalAreaModalTab(string $tab): void
    {
        $this->ensureOrganizationAdministrator();
        abort_unless(in_array($tab, ['crear', 'editar', 'eliminar'], true), 404);

        $this->physicalAreaModalTab = $tab;
        $this->selectedPhysicalAreaManagementId = null;
        $this->editPhysicalAreaName = '';
        $this->deletePhysicalAreaConfirmation = '';
        $this->resetValidation(['selectedPhysicalAreaManagementId', 'editPhysicalAreaName', 'deletePhysicalAreaConfirmation']);

        if ($this->lockedPhysicalAreaId !== null && $tab !== 'crear') {
            $this->updatedSelectedPhysicalAreaManagementId($this->lockedPhysicalAreaId);
        }
    }

    public function updatedSelectedPhysicalAreaManagementId($areaId): void
    {
        $this->ensureOrganizationAdministrator();

        if ($this->lockedPhysicalAreaId !== null && (int) $areaId !== $this->lockedPhysicalAreaId) {
            $this->selectedPhysicalAreaManagementId = $this->lockedPhysicalAreaId;

            return;
        }

        $this->selectedPhysicalAreaManagementId = filled($areaId) ? (int) $areaId : null;
        $this->editPhysicalAreaName = $this->selectedPhysicalAreaManagementId
            ? (string) PhysicalArea::findOrFail($this->selectedPhysicalAreaManagementId)->name
            : '';
        $this->deletePhysicalAreaConfirmation = '';
        $this->resetValidation(['selectedPhysicalAreaManagementId', 'editPhysicalAreaName', 'deletePhysicalAreaConfirmation']);
    }

    public function updatePhysicalArea(OrganizationChartService $chartService): void
    {
        $this->ensureOrganizationAdministrator();
        if ($this->lockedPhysicalAreaId !== null) {
            $this->selectedPhysicalAreaManagementId = $this->lockedPhysicalAreaId;
        }
        $this->editPhysicalAreaName = $this->normalizeCatalogName($this->editPhysicalAreaName);

        $data = $this->validate([
            'selectedPhysicalAreaManagementId' => ['required', 'integer', 'exists:physical_areas,id'],
            'editPhysicalAreaName' => ['required', 'string', 'max:255', Rule::unique('physical_areas', 'name')->ignore($this->selectedPhysicalAreaManagementId)],
        ]);

        PhysicalArea::findOrFail($data['selectedPhysicalAreaManagementId'])->update(['name' => $data['editPhysicalAreaName']]);

        $this->loadOrgChart($chartService);
        $this->forgetOrganizationReferenceData();
        $this->notify('Área o departamento actualizado correctamente.');
    }

    public function deletePhysicalArea(OrganizationChartService $chartService): void
    {
        $this->ensureOrganizationAdministrator();
        if ($this->lockedPhysicalAreaId !== null) {
            $this->selectedPhysicalAreaManagementId = $this->lockedPhysicalAreaId;
        }

        $data = $this->validate([
            'selectedPhysicalAreaManagementId' => ['required', 'integer', 'exists:physical_areas,id'],
            'deletePhysicalAreaConfirmation' => ['required', 'string'],
        ], [
            'deletePhysicalAreaConfirmation.required' => 'Escribe manualmente el nombre exacto del área.',
        ]);

        $areaId = $data['selectedPhysicalAreaManagementId'];
        $area = PhysicalArea::findOrFail($areaId);
        if (mb_strtolower(trim($data['deletePhysicalAreaConfirmation'])) !== mb_strtolower(trim((string) $area->name))) {
            $this->addError('deletePhysicalAreaConfirmation', 'El nombre escrito no coincide con el área seleccionada.');

            return;
        }

        if (DB::table('time_entries')->where('physical_area_id_snapshot', $areaId)->exists()) {
            $this->addError('selectedPhysicalAreaManagementId', 'No se puede eliminar esta área porque forma parte del historial de horas.');

            return;
        }

        // Seguro: si alguien trabaja en esta área, se avisa a quién se le quita antes de borrarla.
        $affected = $this->peopleUsingCatalog('physical_area_id', $areaId);
        if ($affected !== [] && $this->askImpact(
            'deletePhysicalArea',
            $this->peopleLabel(count($affected)).' '.(count($affected) === 1 ? 'quedará' : 'quedarán').' sin área',
            'Al eliminar «'.$area->name.'», '.(count($affected) === 1 ? 'esta persona se queda' : 'estas personas se quedan').' sin área en el organigrama hasta que les asignes otra. No se puede deshacer.',
            $affected,
            'Sí, eliminar',
            true,
        )) {
            return;
        }

        DB::transaction(function () use ($areaId): void {
            UserOrganizationalProfile::where('physical_area_id', $areaId)->update(['physical_area_id' => null]);
            UserHierarchyRelation::where('physical_area_id', $areaId)->update(['physical_area_id' => null]);
            PhysicalArea::findOrFail($areaId)->delete();
        });

        $this->selectedPhysicalAreaManagementId = null;
        $this->editPhysicalAreaName = '';
        $this->deletePhysicalAreaConfirmation = '';
        $this->loadOrgChart($chartService);
        $this->forgetOrganizationReferenceData();
        $this->notify('Área eliminada. Los usuarios relacionados quedaron sin área asignada.');
    }

    public function updatedSelectedPhysicalAreaId(OrganizationChartService $chartService): void
    {
        $this->ensureOrganizationAdministrator();
        if ($this->selectedPhysicalAreaId === '' || $this->selectedPhysicalAreaId === 0) {
            $this->selectedPhysicalAreaId = null;
        }

        $this->orgChartQuery = '';
        $this->orgChartSearchResults = [];
        $this->loadOrgChart($chartService);
    }

    private function loadOrgChart(OrganizationChartService $chartService): void
    {
        if ($this->fichaOnly) {
            // Fuera del organigrama no hay árbol que redibujar: se avisa a la pantalla que abrió la ficha para que se actualice.
            $this->dispatch('user-ficha-saved');

            return;
        }

        $this->orgChartLoaded = true;
        $this->orgChartSignature = $chartService->chartSignature();

        // El árbol completo permanece en la caché del servidor. No se guarda como
        // propiedad pública de Livewire porque eso lo serializaba de ida y vuelta en
        // cada clic del formulario, aunque el organigrama no hubiera cambiado.
    }

    public function updatedOrgChartQuery(): void
    {
        $this->ensureOrganizationAdministrator();
        $query = mb_strtolower(\Illuminate\Support\Str::ascii(trim($this->orgChartQuery)));
        $data = app(OrganizationChartService::class)->chartView($this->selectedPhysicalAreaId, $this->orgChartSignature);
        $this->orgChartSearchResults = array_values(array_slice(array_filter($data['people'],
            static fn (array $person): bool => $query === '' || str_contains($person['hay'], $query)
        ), 0, 20));
    }

    public function revealOrgUser(int $userId): void
    {
        $this->ensureOrganizationAdministrator();
        $service = app(OrganizationChartService::class);
        $data = $service->chartView($this->selectedPhysicalAreaId, $service->chartSignature());
        abort_unless($service->pathToUser($data['tree'], $userId) !== null, 404);
        $this->orgChartQuery = '';
        $this->orgChartSearchResults = [];
        $this->loadOrgChart($service);
        $this->dispatch('org-chart-focus', id: $userId);
    }

    /**
     * Sincronía entre pantallas (wire:poll): si el organigrama cambió en la base (otra persona movió, quitó o editó a
     * alguien) se vuelve a dibujar; si no cambió, no se envía nada. Mientras hay un formulario abierto no se toca.
     */
    public function syncOrgChart(): void
    {
        $busy = $this->selectedUserDetails !== null
            || $this->showUserManagementModal
            || $this->showRoleManagementModal
            || $this->showAssignmentModal
            || $this->showPermissionsModal
            || $this->showJobPositionModal
            || $this->showPhysicalAreaModal;

        if (! $this->orgChartPage || ! $this->orgChartLoaded || $busy || ! $this->canManageOrganization()) {
            $this->skipRender();

            return;
        }

        $chartService = app(OrganizationChartService::class);
        if ($chartService->chartSignature() === $this->orgChartSignature) {
            $this->skipRender();

            return;
        }

        $this->loadOrgChart($chartService);
        $this->dispatch('org-chart-synced');
    }

    /**
     * Mover a una persona (con todo su equipo) bajo otro jefe arrastrándola en el organigrama, o asignar a alguien de
     * «Sin asignar» arrastrándolo sobre su jefe. $expectedSuperiorId es el jefe que la pantalla mostraba.
     */
    public function moveUserInChart(int $userId, int $superiorId, $expectedSuperiorId = null): void
    {
        $this->ensureOrganizationAdministrator();
        $chartService = app(OrganizationChartService::class);
        $expected = $expectedSuperiorId === null || $expectedSuperiorId === '' ? null : (int) $expectedSuperiorId;

        try {
            $changed = $chartService->moveUser($userId, $superiorId, $expected);
        } catch (\App\Services\Administracion\OrganizationChartConflict) {
            $this->refreshChartAfterChange($chartService);
            $this->notify('El organigrama cambió mientras lo veías (alguien más lo modificó). Ya se actualizó: revísalo y vuelve a intentarlo.', 'error');

            return;
        } catch (\Illuminate\Database\QueryException $exception) {
            // La base rechazó el cambio (p. ej. falta aplicar una migración): se avisa en lugar de mostrar la página de error
            report($exception);
            $this->refreshChartAfterChange($chartService);
            $this->notify('No se pudo guardar el movimiento en la base de datos. No se cambió nada; avisa a soporte si se repite.', 'error');

            return;
        } catch (ValidationException $exception) {
            $this->refreshChartAfterChange($chartService);
            $this->notify((string) collect($exception->errors())->flatten()->first(), 'error');

            return;
        }

        $this->refreshChartAfterChange($chartService);

        if (! $changed) {
            return;
        }

        $this->dispatch('org-node-moved', id: $userId);
        $names = User::query()->whereKey([$userId, $superiorId])->get(['id', 'name', 'last_name'])->keyBy('id');
        $this->notify(trim(($names[$userId]->name ?? '').' '.($names[$userId]->last_name ?? '')).' ahora reporta a '.trim(($names[$superiorId]->name ?? '').' '.($names[$superiorId]->last_name ?? '')).'.');
    }

    /**
     * Soltar a una persona (con su equipo) sobre otra del organigrama: arriba queda a su cargo ('above'), abajo entra a su
     * equipo ('child') y a un lado queda junto a ella con el mismo jefe ('before' / 'after'). Los jefes esperados son los que
     * la pantalla mostraba; si alguien más cambió el organigrama no se aplica y se vuelve a dibujar.
     */
    public function placeUserInChart(int $userId, int $targetId, string $placement, $expectedSuperiorId = null, $expectedTargetSuperiorId = null): void
    {
        $this->ensureOrganizationAdministrator();
        $chartService = app(OrganizationChartService::class);
        $id = static fn ($value): ?int => $value === null || $value === '' ? null : (int) $value;

        try {
            $result = $chartService->placeUser($userId, $targetId, $placement, $id($expectedSuperiorId), $id($expectedTargetSuperiorId));
        } catch (\App\Services\Administracion\OrganizationChartConflict) {
            $this->refreshChartAfterChange($chartService);
            $this->notify('El organigrama cambió mientras lo veías (alguien más lo modificó). Ya se actualizó: revísalo y vuelve a intentarlo.', 'error');

            return;
        } catch (\Illuminate\Database\QueryException $exception) {
            // La base rechazó el cambio (p. ej. falta aplicar una migración): se avisa en lugar de mostrar la página de error
            report($exception);
            $this->refreshChartAfterChange($chartService);
            $this->notify('No se pudo guardar el movimiento en la base de datos. No se cambió nada; avisa a soporte si se repite.', 'error');

            return;
        } catch (ValidationException $exception) {
            $this->refreshChartAfterChange($chartService);
            $this->notify((string) collect($exception->errors())->flatten()->first(), 'error');

            return;
        }

        $this->refreshChartAfterChange($chartService);

        if (! $result['changed']) {
            return;
        }

        $this->dispatch('org-node-moved', id: $userId);
        $people = User::query()->whereKey(array_filter([$userId, $targetId, $result['superior_id']]))->get(['id', 'name', 'last_name'])->keyBy('id');
        $name = static fn (?int $personId): string => $personId && isset($people[$personId]) ? trim($people[$personId]->name.' '.$people[$personId]->last_name) : '';

        $this->notify(match (true) {
            ! empty($result['shared_leadership']) => $name($userId).' ahora comparte la jefatura y el equipo con '.$name($targetId).'.',
            $placement === 'child' => $name($userId).' ahora reporta a '.$name($targetId).'.',
            $placement === 'above' => $name($userId).' ahora está a cargo de '.$name($targetId).($result['superior_id'] ? ' y reporta a '.$name($result['superior_id']).'.' : ' y encabeza su rama.'),
            $result['previous_superior_id'] === $result['superior_id'] => 'Se reacomodó el equipo de '.$name($result['superior_id']).'.',
            default => $name($userId).' ahora reporta a '.$name($result['superior_id']).', junto a '.$name($targetId).'.',
        });
    }

    /** Arrastrar a una persona del árbol al panel «Sin asignar»: sale del organigrama y su equipo pasa a su jefe. */
    public function removeUserFromChart(int $userId, $expectedSuperiorId = null): void
    {
        $this->ensureOrganizationAdministrator();
        $expected = $expectedSuperiorId === null || $expectedSuperiorId === '' ? null : (int) $expectedSuperiorId;
        $this->removeFromChartAndNotify($userId, $expected, true);
    }

    /** Botón «Solo quitar del organigrama» de la confirmación de la X de cada nodo (no borra a la persona). */
    public function removeSelectedUserFromChart(): void
    {
        $this->ensureOrganizationAdministrator();
        abort_unless($this->selectedUserDetails, 404);

        $userId = (int) $this->selectedUserDetails['id'];
        $this->closeUserDetails();
        $this->removeFromChartAndNotify($userId, null, false);
    }

    private function removeFromChartAndNotify(int $userId, ?int $expectedSuperiorId, bool $checkExpected): void
    {
        $chartService = app(OrganizationChartService::class);

        try {
            $result = $chartService->removeFromChart($userId, $expectedSuperiorId, $checkExpected);
        } catch (\App\Services\Administracion\OrganizationChartConflict) {
            $this->refreshChartAfterChange($chartService);
            $this->notify('El organigrama cambió mientras lo veías (alguien más lo modificó). Ya se actualizó: revísalo y vuelve a intentarlo.', 'error');

            return;
        }

        $this->refreshChartAfterChange($chartService);
        $user = User::query()->find($userId, ['id', 'name', 'last_name']);
        $name = trim(($user->name ?? '').' '.($user->last_name ?? ''));

        if (! empty($result['still_assigned'])) {
            $boss = User::query()->find($result['superior_id'], ['id', 'name', 'last_name']);
            $bossName = trim(($boss->name ?? '').' '.($boss->last_name ?? ''));
            $this->notify($name.' dejó de reportar a '.$bossName.' y conserva su otra jefatura.');

            return;
        }

        $this->notify($name.' salió del organigrama y quedó en «Sin asignar».'.$this->teamMovedMessage($result));
    }

    /** @param  array{superior_id: ?int, moved: int}  $result */
    private function teamMovedMessage(array $result): string
    {
        if ($result['moved'] === 0) {
            return '';
        }

        if ($result['superior_id'] === null) {
            return ' Su equipo directo quedó como cabeza de su propia rama.';
        }

        $boss = User::query()->find($result['superior_id'], ['id', 'name', 'last_name']);

        return ' Su equipo directo ahora reporta a '.trim(($boss->name ?? '').' '.($boss->last_name ?? '')).'.';
    }

    private function refreshChartAfterChange(OrganizationChartService $chartService): void
    {
        $this->loadOrgChart($chartService);
        $references = app(ReferenceDataCache::class);
        $references->forgetManageableUsers();
        $references->forgetOrganizationDashboard();
    }

    public function goToSecction($section)
    {
        $routes = [
            'users' => 'administracion.section',
            'roles' => 'administracion.role',
            'permissions' => 'administracion.permissions',
            'interns' => 'administracion.interns',
            'relationships' => 'administracion.relationships',
        ];

        abort_unless(isset($routes[$section]), 404);

        return redirect()->route($routes[$section]);
    }

    public function selectUser(int $userId): void
    {
        $this->ensureOrganizationAdministrator();

        $user = User::with([
            'role:id,role',
            'activeOrganizationalProfile.jobPosition:id,name,payment_type',
            'activeOrganizationalProfile.physicalArea:id,name',
            'superiors:id,name,last_name,email',
            'subordinates:id,name,last_name,email',
        ])->findOrFail($userId);

        $profile = $user->activeOrganizationalProfile;
        $role = $user->role?->role;

        $this->resetUserImages();
        $this->deleteConfirmationName = '';
        $this->activeTab = 'datos';
        $this->selectedUserId = $user->id;
        $this->isEditingUser = false;
        $this->userForm = [
            'name' => $user->name,
            'last_name' => $user->last_name,
            'email' => mb_strtolower((string) $user->email),
            'birth_date' => $user->birth_date?->format('Y-m-d'),
            'gender' => in_array($user->gender, ['hombre', 'mujer'], true) ? $user->gender : null,
            'profile_description' => (string) $user->profile_description,
            'instagram_url' => (string) $user->instagram_url,
            'facebook_url' => (string) $user->facebook_url,
            'role_id' => $user->role_id,
            'employee_id' => $user->employee_id,
            'job_position_id' => $profile?->job_position_id,
            'physical_area_id' => $profile?->physical_area_id,
            'hourly_rate' => $profile?->hourly_rate,
            'food_allowance' => $profile?->food_allowance,
            'superior_ids' => $user->superiors->pluck('id')->all(),
            'subordinate_ids' => $user->subordinates->pluck('id')->all(),
            'password' => '',
            'password_confirmation' => '',
            'is_auxiliar' => mb_strtolower((string) $role) === 'auxiliar',
            'is_hourly_position' => $profile?->jobPosition?->isHourly() ?? false,
        ];
        $access = app(PermissionAccessService::class);
        $this->userRolePermissionIds = $access->permissionIdsForRole($user->role);
        $effective = array_fill_keys($this->userRolePermissionIds, true);
        foreach ($user->accessPermissionOverrides()->active()->get(['access_permissions.id']) as $permission) {
            if ((bool) $permission->pivot->is_allowed) {
                $effective[(int) $permission->id] = true;
            } else {
                unset($effective[(int) $permission->id]);
            }
        }
        $this->userEffectivePermissionIds = array_map('intval', array_keys($effective));
        $this->userSavedPermissionIds = $this->userEffectivePermissionIds;
        $this->isCreatingUser = false;
        $this->userPickerAction = null;
        $this->selectedUserDetails = [
            'id' => $user->id,
            'name' => trim("{$user->name} {$user->last_name}"),
            'email' => mb_strtolower((string) $user->email),
            'photo' => $user->avatarUrl(),
            'has_photo' => $user->hasProfilePhotoFile(),
            'cover' => $user->profile_cover_path ? \Illuminate\Support\Facades\Storage::disk('public')->url($user->profile_cover_path) : null,
            // Fecha completa si se capturó; si solo hay año (datos anteriores), se muestra el año
            'birth_date' => $user->birth_date
                ? $user->birth_date->locale('es')->translatedFormat('d \\d\\e F \\d\\e Y').' · '.$user->birth_date->age.' años'
                : ($user->birth_year ? $user->birth_year.' · '.$user->approximateAge().' años aprox.' : null),
            'gender' => match ($user->gender) { 'hombre' => 'Hombre', 'mujer' => 'Mujer', default => null },
            'role' => $role,
            'employee_id' => $user->employee_id,
            'created_at' => optional($user->created_at)->format('d/m/Y H:i'),
            'updated_at' => optional($user->updated_at)->format('d/m/Y H:i'),
            'job_position' => $profile?->jobPosition?->name,
            'physical_area' => $profile?->physicalArea?->name,
            'is_auxiliar' => mb_strtolower((string) $role) === 'auxiliar',
            'is_hourly_position' => $profile?->jobPosition?->isHourly() ?? false,
            'hourly_rate' => $profile?->hourly_rate,
            'food_allowance' => $profile?->food_allowance,
            'superiors' => $user->superiors->map(fn (User $person) => trim("{$person->name} {$person->last_name}"))->values()->all(),
            'subordinates' => $user->subordinates->map(fn (User $person) => trim("{$person->name} {$person->last_name}"))->values()->all(),
        ];
    }

    /** @return array<string, string> */
    private function userFormMessages(): array
    {
        return [
            'required' => 'El campo :attribute es obligatorio.',
            'email' => 'El campo :attribute debe ser un correo válido.',
            'max' => 'El campo :attribute no puede tener más de :max caracteres.',
            'min' => 'El campo :attribute debe tener al menos :min.',
            'unique' => 'Ese :attribute ya está en uso.',
            'exists' => 'El :attribute elegido no existe.',
            'numeric' => 'El campo :attribute debe ser un número.',
            'url' => 'El :attribute debe empezar con http:// o https://.',
            'image' => 'La :attribute debe ser una imagen JPG o PNG.',
            'mimes' => 'La :attribute debe ser una imagen JPG o PNG.',
            'confirmed' => 'La confirmación de :attribute no coincide.',
            'array' => 'El campo :attribute no es válido.',
            'distinct' => 'El campo :attribute tiene valores repetidos.',
            'different' => 'El campo :attribute no puede ser la misma persona.',
            'in' => 'El :attribute elegido no está disponible.',
            'date' => 'La :attribute no es una fecha válida.',
            'before' => 'La :attribute debe ser anterior a hoy.',
            'after' => 'La :attribute no es válida.',
            'not_in' => 'El :attribute elegido no está disponible.',
        ];
    }

    /** @return array<string, string> */
    private function userFormAttributes(): array
    {
        return [
            'userForm.name' => 'nombre',
            'userForm.last_name' => 'apellido',
            'userForm.email' => 'correo electrónico',
            'userForm.birth_date' => 'fecha de nacimiento',
            'userForm.gender' => 'sexo',
            'userForm.role_id' => 'rol',
            'userForm.employee_id' => 'ID del reloj checador',
            'userForm.job_position_id' => 'puesto',
            'userForm.physical_area_id' => 'área',
            'userForm.hourly_rate' => 'precio por hora',
            'userForm.food_allowance' => 'apoyo de comida',
            'userForm.password' => 'contraseña',
            'userForm.profile_description' => 'descripción',
            'userForm.instagram_url' => 'enlace de Instagram',
            'userForm.facebook_url' => 'enlace de Facebook',
            'userPhoto' => 'foto',
            'userCover' => 'portada',
            'userForm.superior_ids' => 'jefe',
            'userForm.superior_ids.*' => 'jefe',
            'userForm.subordinate_ids' => 'subordinados',
            'userForm.subordinate_ids.*' => 'subordinado',
        ];
    }

    /** Deja el mensaje en la sesión y además lo muestra como aviso flotante (el panel no pintaba los mensajes de sesión). */
    /**
     * Errores de validación de los formularios del Organigrama: además de marcar el campo, se avisan en la ventana emergente
     * de arriba al centro (como en Inicio); dentro del formulario ya no se escribe el texto del error.
     */
    public function validate($rules = null, $messages = [], $attributes = [])
    {
        try {
            return parent::validate($rules, $messages, $attributes);
        } catch (ValidationException $exception) {
            $message = (string) collect($exception->errors())->flatten()->first();
            if ($this->orgChartPage && $message !== '') {
                $this->notify($message, 'error');
            }

            throw $exception;
        }
    }

    /** No se pudo eliminar: se marca el campo (para las pruebas) y se avisa en la ventana emergente de arriba al centro. */
    private function rejectDelete(string $message): void
    {
        $this->resetErrorBag('deleteConfirmationName');
        $this->addError('deleteConfirmationName', $message);
        $this->notify($message, 'error');
    }

    private function notify(string $message, string $type = 'success'): void
    {
        session()->flash($type, $message);
        $this->dispatch('notify', message: $message, type: $type);
    }

    /** La X de cada nodo: abre al usuario directo en la confirmación de eliminación (se escribe su nombre completo). */
    public function requestDeleteUser(int $userId): void
    {
        $this->selectUser($userId);
        $this->beginEditingUser();
        $this->userFormSection = 'delete';
    }

    /**
     * Abre la ficha de una persona directo en un apartado (por ejemplo «clock» desde el reloj checador). Es la misma ficha del
     * organigrama: así lo que se edita en un lado y en otro vive en un solo lugar.
     */
    #[On('open-user-ficha')]
    public function openUserFicha(int $userId, string $section = 'data'): void
    {
        if (! app(PermissionAccessService::class)->allows(auth()->user(), 'administration.users.manage')) {
            $this->notify('No tienes permiso para editar la ficha de esta persona.', 'error');

            return;
        }

        $this->openUserManagement('editar', $userId);
        if (in_array($section, ['data', 'clock', 'access', 'delete'], true)) {
            $this->userFormSection = $section;
        }
    }

    /** Compatibilidad con los nodos ya renderizados en caché. */
    public function showUserDetails(int $userId): void
    {
        $this->selectUser($userId);
    }

    public function beginEditingUser(): void
    {
        abort_unless($this->selectedUserId, 404);
        $this->ensureOrganizationAdministrator();
        $this->isEditingUser = true;
        $this->userFormSection = 'data';
        $this->deleteConfirmationName = '';
    }

    /** «Cancelar» cierra la ficha sin guardar: ya no regresa a la vista de solo lectura «Detalles del usuario». */
    public function cancelEditingUser(): void
    {
        $this->closeUserDetails();
    }

    public function updatedUserFormRoleId($roleId): void
    {
        $this->userForm['is_auxiliar'] = Role::whereKey($roleId)->where('role', 'Auxiliar')->exists();
        $this->userRolePermissionIds = app(PermissionAccessService::class)->permissionIdsForRole(Role::find((int) $roleId));
        $this->userEffectivePermissionIds = $this->userRolePermissionIds;
    }

    public function restoreUserRolePermissions(): void
    {
        $this->userEffectivePermissionIds = $this->userRolePermissionIds;
    }

    public function selectAllUserPermissions(): void
    {
        $this->userEffectivePermissionIds = AccessPermission::query()->active()->pluck('id')->map(fn ($id): int => (int) $id)->all();
    }

    public function clearUserPermissions(): void
    {
        $this->userEffectivePermissionIds = [];
    }

    /** «Restablecer»: vuelve a los accesos que la persona tenía guardados al abrir la ficha. */
    public function restoreSavedUserPermissions(): void
    {
        $this->userEffectivePermissionIds = $this->userSavedPermissionIds;
    }

    /** Casilla de una carpeta del árbol de accesos: marca o quita todos los apartados que contiene. */
    public function toggleUserPermissionGroup(array $permissionIds, bool $checked): void
    {
        $group = AccessPermission::query()->active()->whereIn('id', array_map('intval', $permissionIds))->pluck('id')->map(fn ($id): int => (int) $id);
        $current = collect($this->userEffectivePermissionIds)->map(fn ($id): int => (int) $id);

        $this->userEffectivePermissionIds = ($checked ? $current->merge($group) : $current->diff($group))->unique()->values()->all();
    }

    public function updatedUserFormJobPositionId($positionId): void
    {
        $this->userForm['is_hourly_position'] = JobPosition::query()
            ->whereKey((int) $positionId)
            ->where('payment_type', JobPosition::PAYMENT_HOURLY)
            ->exists();
    }

    /**
     * Mantiene las dos listas jerárquicas como conjuntos excluyentes durante
     * la edición, antes de que se persista cualquier relación.
     *
     * @param  array<int, int|string>|int|string|null  $superiorIds
     */
    public function updatedUserFormSuperiorIds($superiorIds): void
    {
        $normalizedSuperiorIds = $this->normalizeHierarchyUserIds($superiorIds);
        $normalizedSuperiorIds = array_slice($normalizedSuperiorIds, 0, 2);
        $excludedSubordinateIds = $this->superiorLineageIds($normalizedSuperiorIds);

        $this->userForm['superior_ids'] = $normalizedSuperiorIds;
        $this->userForm['subordinate_ids'] = array_values(array_diff(
            $this->normalizeHierarchyUserIds($this->userForm['subordinate_ids'] ?? []),
            $excludedSubordinateIds
        ));
    }

    public function selectSuperior(int $superiorId): void
    {
        $currentSuperiorIds = $this->normalizeHierarchyUserIds($this->userForm['superior_ids'] ?? []);
        if (count($currentSuperiorIds) >= 2 && ! in_array($superiorId, $currentSuperiorIds, true)) {
            $this->notify('Cada persona puede tener como máximo dos jefes directos.', 'error');

            return;
        }

        $this->updatedUserFormSuperiorIds([...$currentSuperiorIds, $superiorId]);
    }

    public function clearSuperiorSelection(): void
    {
        $this->updatedUserFormSuperiorIds([]);
    }

    /** Casilla de jefe directo: permite hasta dos; volver a marcar una persona quita únicamente esa relación. */
    public function toggleSuperior(int $superiorId): void
    {
        $currentSuperiorIds = $this->normalizeHierarchyUserIds($this->userForm['superior_ids'] ?? []);

        if (in_array($superiorId, $currentSuperiorIds, true)) {
            $this->updatedUserFormSuperiorIds(array_values(array_diff($currentSuperiorIds, [$superiorId])));

            return;
        }

        $this->selectSuperior($superiorId);
    }

    /**
     * Mantiene las dos listas jerárquicas como conjuntos excluyentes durante
     * la edición, antes de que se persista cualquier relación.
     *
     * @param  array<int, int|string>|int|string|null  $subordinateIds
     */
    public function updatedUserFormSubordinateIds($subordinateIds): void
    {
        $excludedSubordinateIds = $this->superiorLineageIds(
            $this->normalizeHierarchyUserIds($this->userForm['superior_ids'] ?? [])
        );
        $normalizedSubordinateIds = array_values(array_diff(
            $this->normalizeHierarchyUserIds($subordinateIds),
            $excludedSubordinateIds
        ));

        $this->userForm['subordinate_ids'] = $normalizedSubordinateIds;
        $this->userForm['superior_ids'] = array_values(array_diff(
            $this->normalizeHierarchyUserIds($this->userForm['superior_ids'] ?? []),
            $normalizedSubordinateIds
        ));
    }

    public function saveSelectedUser(
        OrganizationChartService $chartService,
        AttendanceSettingsService $settingsService,
        PermissionAccessService $permissionAccess,
    ): void {
        $this->ensureOrganizationAdministrator();
        abort_unless($this->selectedUserId || $this->isCreatingUser, 404);

        $creating = $this->isCreatingUser;
        $user = $creating ? null : User::findOrFail($this->selectedUserId);
        $userId = $user?->id ?? 0;
        $this->userForm['email'] = mb_strtolower(trim((string) ($this->userForm['email'] ?? '')));
        if (! filled($this->userForm['birth_date'] ?? null)) {
            $this->userForm['birth_date'] = null;
        }
        if (! in_array($this->userForm['gender'] ?? null, ['hombre', 'mujer'], true)) {
            $this->userForm['gender'] = null;
        }
        foreach (['profile_description', 'instagram_url', 'facebook_url'] as $field) {
            $this->userForm[$field] = trim((string) ($this->userForm[$field] ?? '')) ?: null;
        }
        $isHourlyPosition = JobPosition::query()
            ->whereKey((int) ($this->userForm['job_position_id'] ?? 0))
            ->where('payment_type', JobPosition::PAYMENT_HOURLY)
            ->exists();
        $this->userForm['is_hourly_position'] = $isHourlyPosition;
        $selectedSuperiorIds = $this->normalizeHierarchyUserIds($this->userForm['superior_ids'] ?? []);
        $excludedSubordinateIds = $this->superiorLineageIds($selectedSuperiorIds);
        $rules = [
            'userForm.name' => ['required', 'string', 'max:255'],
            'userForm.last_name' => ['nullable', 'string', 'max:255'],
            'userForm.email' => ['required', 'email', 'max:255', 'unique:users,email'.($user ? ','.$user->id : '')],
            'userForm.birth_date' => ['nullable', 'date', 'before:today', 'after:1900-01-01'],
            'userForm.gender' => ['nullable', Rule::in(['hombre', 'mujer'])],
            'userForm.profile_description' => ['nullable', 'string', 'max:500'],
            'userForm.instagram_url' => ['nullable', 'url:http,https', 'max:2048'],
            'userForm.facebook_url' => ['nullable', 'url:http,https', 'max:2048'],
            'userPhoto' => ['nullable', 'image', 'mimes:jpg,jpeg,png'],
            'userCover' => ['nullable', 'image', 'mimes:jpg,jpeg,png'],
            'userForm.role_id' => ['required', 'exists:roles,id'],
            'userForm.employee_id' => ['nullable', 'string', 'max:50'],
            // Un usuario sin asignar (sin puesto ni área) también debe poder guardarse.
            'userForm.job_position_id' => ['nullable', 'exists:job_positions,id'],
            'userForm.physical_area_id' => ['nullable', 'exists:physical_areas,id'],
            'userForm.hourly_rate' => ['nullable', 'numeric', 'min:0'],
            'userForm.food_allowance' => ['nullable', 'numeric', 'min:0'],
            'userForm.is_auxiliar' => ['boolean'],
            'userForm.is_hourly_position' => ['boolean'],
            // Al crear, la contraseña es obligatoria; al editar, solo si se quiere cambiar. Sin largo mínimo ni máximo.
            'userForm.password' => [$creating ? 'required' : 'nullable', 'string', 'confirmed'],
            'userForm.superior_ids' => ['nullable', 'array', 'max:2'],
            'userForm.superior_ids.*' => [
                'integer',
                'exists:users,id',
                'distinct',
                'not_in:'.$userId,
                Rule::in($this->hierarchyCandidateIds()),
            ],
            'userForm.subordinate_ids' => ['nullable', 'array'],
            'userForm.subordinate_ids.*' => [
                'integer',
                'exists:users,id',
                'distinct',
                'not_in:'.$userId,
                Rule::notIn($excludedSubordinateIds),
                function ($attribute, $value, $fail) use ($userId): void {
                    if (UserHierarchyRelation::query()
                        ->where('subordinate_id', (int) $value)
                        ->where('superior_id', '<>', $userId)
                        ->distinct()
                        ->count('superior_id') >= 2) {
                        $fail('El subordinado ya tiene dos jefes directos asignados.');
                    }
                },
            ],
            'userEffectivePermissionIds' => ['array'],
            // Una sola consulta para todos los permisos (antes era una por cada casilla marcada).
            'userEffectivePermissionIds.*' => ['integer', 'distinct', Rule::in(AccessPermission::query()->active()->pluck('id')->map(fn ($id): int => (int) $id)->all())],
        ];

        try {
            $data = $this->validate($rules, $this->userFormMessages(), $this->userFormAttributes())['userForm'];
        } catch (ValidationException $exception) {
            // El error de un campo puede quedar fuera de la vista dentro del formulario: se avisa siempre arriba.
            $this->dispatch('notify', message: 'No se pudo guardar: '.$exception->validator->errors()->first(), type: 'error');

            throw $exception;
        }

        try {
            $user = DB::transaction(function () use ($user, $data, $isHourlyPosition, $chartService, $creating) {
                $attributes = array_filter([
                    'name' => $data['name'],
                    'last_name' => $data['last_name'] ?? null,
                    'email' => $data['email'],
                    'birth_date' => $data['birth_date'] ?? null,
                    // El año se mantiene para lo que ya lo usa (edad aproximada). Si se borra una fecha capturada, su año también.
                    'birth_year' => filled($data['birth_date'] ?? null) ? (int) substr((string) $data['birth_date'], 0, 4) : ($user?->birth_date ? null : $user?->birth_year),
                    'gender' => $data['gender'] ?? null,
                    'role_id' => $data['role_id'],
                    'employee_id' => filled($data['employee_id'] ?? null) ? trim((string) $data['employee_id']) : null,
                    'password' => filled($data['password'] ?? null) ? $data['password'] : null,
                ], fn ($value, $key) => $key !== 'password' || $value !== null, ARRAY_FILTER_USE_BOTH);

                // Fuera del filtro de arriba: dejar un campo vacío debe borrarlo.
                $attributes['profile_description'] = $data['profile_description'] ?? null;
                $attributes['instagram_url'] = $data['instagram_url'] ?? null;
                $attributes['facebook_url'] = $data['facebook_url'] ?? null;

                if ($creating) {
                    $user = User::query()->forceCreate($attributes + ['email_verified_at' => now()]);
                    // Los auxiliares quedan en la lista de interns, como al crearlos antes desde el formulario aparte
                    if (Role::query()->whereKey($data['role_id'])->where('role', 'Auxiliar')->exists()) {
                        UserInterns::create(['intern_id' => $user->id, 'created_by' => auth()->id()]);
                    }
                } else {
                    $user->update($attributes);
                }

                $user->activeOrganizationalProfile()->updateOrCreate(
                    ['user_id' => $user->id, 'is_active' => true],
                    [
                        'job_position_id' => filled($data['job_position_id'] ?? null) ? (int) $data['job_position_id'] : null,
                        'physical_area_id' => filled($data['physical_area_id'] ?? null) ? (int) $data['physical_area_id'] : null,
                        // SQL Server tiene estas columnas NOT NULL en instalaciones existentes.
                        // Los valores monetarios solo aplican a Auxiliar; los demás usan cero.
                        'hourly_rate' => $isHourlyPosition ? (float) ($data['hourly_rate'] ?? 0) : 0,
                        'food_allowance' => $isHourlyPosition ? (float) ($data['food_allowance'] ?? 0) : 0,
                        'valid_from' => now()->toDateString(),
                    ]
                );

                $this->syncHierarchyRelations(
                    $user,
                    $data['superior_ids'] ?? [],
                    $data['subordinate_ids'] ?? [],
                    $chartService
                );

                return $user;
            });
        } catch (ValidationException $exception) {
            // Por ejemplo, una relación jerárquica que formaría un ciclo: se avisa arriba y no se guarda nada.
            $this->dispatch('notify', message: 'No se pudo guardar: '.$exception->validator->errors()->first(), type: 'error');

            throw $exception;
        } catch (Throwable $exception) {
            report($exception);
            $this->dispatch('notify', message: 'No se pudo guardar el usuario. Inténtalo de nuevo; no se hizo ningún cambio.', type: 'error');
            $this->addError('userForm.name', 'No se pudo guardar el usuario. Inténtalo de nuevo; no se hizo ningún cambio.');

            return;
        }

        if (filled($data['employee_id'] ?? null)) {
            $settingsService->saveGeneral(
                (string) $data['employee_id'],
                (float) ($isHourlyPosition ? ($data['hourly_rate'] ?? 0) : 0),
                (float) ($isHourlyPosition ? ($data['food_allowance'] ?? 0) : 0),
                preserveDayOverrides: true,
            );
        }

        if ($permissionAccess->allows(auth()->user(), 'administration.permissions.manage')) {
            $desiredIds = collect($this->userEffectivePermissionIds)->map(fn ($id): int => (int) $id)->unique();
            // Los accesos se asignan persona por persona: solo se guardan los de la ficha que se está editando
            // (y nunca los propios, para no quitarse acceso a uno mismo).
            if ((int) $user->id !== (int) auth()->id()) {
                $baseIds = collect($permissionAccess->permissionIdsForRole($user->role));
                $allIds = $baseIds->merge($desiredIds)->unique();
                $overrideMap = $allIds->mapWithKeys(function (int $permissionId) use ($baseIds, $desiredIds): array {
                    $baseAllows = $baseIds->contains($permissionId);
                    $desiredAllows = $desiredIds->contains($permissionId);

                    return $baseAllows === $desiredAllows ? [] : [$permissionId => $desiredAllows];
                })->all();
                $permissionAccess->syncUserOverrides($user, $overrideMap);
            }
        }

        $imagesSaved = $this->saveUserImages($user);

        $this->loadOrgChart($chartService);
        // Al actualizar se avisa y se sale del formulario (ya no se queda en la ficha del usuario).
        $this->closeUserDetails();
        $references = app(ReferenceDataCache::class);
        $references->forgetManageableUsers();
        $references->forgetOrganizationDashboard();
        if (! $imagesSaved) {
            $this->dispatch('notify', message: 'Los datos se guardaron, pero no la foto o la portada. Vuelve a subirlas.', type: 'error');

            return;
        }
        $this->notify($creating ? 'Usuario agregado.' : 'Usuario actualizado.');
    }

    private function resetUserImages(): void
    {
        $this->reset(['userPhoto', 'userCover', 'removeUserPhoto', 'removeUserCover']);
    }

    /** La foto y la portada se guardan después de los datos: un fallo del disco no debe deshacer lo ya guardado. */
    private function saveUserImages(User $user): bool
    {
        try {
            if ($this->userPhoto) {
                $user->updateProfilePhoto($this->userPhoto);
            } elseif ($this->removeUserPhoto) {
                $user->deleteProfilePhoto();
            }

            if ($this->userCover || $this->removeUserCover) {
                $previous = $user->profile_cover_path;
                $path = $this->userCover ? $this->userCover->storePublicly('profile-covers', 'public') : null;
                if ($this->userCover && ! $path) {
                    throw new \RuntimeException('No se pudo escribir la portada en el disco.');
                }
                $user->forceFill(['profile_cover_path' => $path])->save();
                if ($previous) {
                    \Illuminate\Support\Facades\Storage::disk('public')->delete($previous);
                }
            }

            return true;
        } catch (Throwable $exception) {
            report($exception);

            return false;
        }
    }

    public function closeUserDetails(): void
    {
        $this->resetUserImages();
        $this->selectedUserDetails = null;
        $this->selectedUserId = null;
        $this->userForm = [];
        $this->userEffectivePermissionIds = [];
        $this->userRolePermissionIds = [];
        $this->isEditingUser = false;
        $this->isCreatingUser = false;
        $this->userPickerAction = null;
        $this->deleteConfirmationName = '';
        $this->userFormSection = 'data';
        $this->activeTab = 'datos';
    }

    public function deleteSelectedUser(OrganizationChartService $chartService): void
    {
        $this->ensureOrganizationAdministrator();
        abort_unless($this->selectedUserDetails, 404);

        $user = User::findOrFail($this->selectedUserDetails['id']);
        $fullName = trim("{$user->name} {$user->last_name}");

        // Los errores salen como aviso emergente arriba al centro (no dentro del formulario)
        $typed = trim((string) preg_replace('/\\s+/', ' ', (string) $this->deleteConfirmationName));
        if ($typed === '') {
            $this->rejectDelete('Escribe el nombre completo del usuario para eliminarlo.');

            return;
        }
        if (mb_strtolower($typed) !== mb_strtolower($fullName)) {
            $this->rejectDelete('Debes escribir el nombre completo exacto del usuario para eliminarlo.');

            return;
        }

        if ($user->id === auth()->id()) {
            $this->rejectDelete('No puedes eliminar tu propio usuario.');

            return;
        }

        // Los ajustes del reloj checador guardan quién los hizo y ese historial no se puede perder: la base de datos no deja
        // borrar a esa persona. Se avisa con claridad (antes salía un error) y se ofrece quitarla solo del organigrama.
        $auditCount = DB::table('time_entry_audits')->where('admin_id', $user->id)->count();
        if ($auditCount > 0) {
            $this->rejectDelete("No se puede eliminar: hizo {$auditCount} ajuste(s) en el reloj checador como administrador y ese historial debe conservarse. Usa «Solo quitar del organigrama» si quieres sacarlo del árbol.");

            return;
        }

        try {
            $result = DB::transaction(function () use ($user, $chartService) {
                // Su equipo directo pasa a reportar a su jefe (el organigrama se ajusta solo) y después se borra.
                $result = $chartService->removeFromChart($user->id);
                UserInterns::where('intern_id', $user->id)->delete();
                DB::table('customer_interns')->where('intern_id', $user->id)->delete();
                $user->delete();

                return $result;
            });
        } catch (Throwable $exception) {
            report($exception);
            $this->refreshChartAfterChange($chartService);
            $this->rejectDelete('No se pudo eliminar al usuario porque tiene registros relacionados que deben conservarse. Usa «Solo quitar del organigrama» si quieres sacarlo del árbol.');

            return;
        }

        $this->closeUserDetails();
        $this->refreshChartAfterChange($chartService);
        $this->notify('Usuario eliminado.'.($this->teamMovedMessage($result) ?: ''));
    }

    /** Nombres de quienes tienen el puesto o el área en su perfil (para el seguro antes de borrar). */
    private function peopleUsingCatalog(string $column, int $id): array
    {
        $userIds = UserOrganizationalProfile::query()->where($column, $id)->pluck('user_id')
            ->merge(UserHierarchyRelation::query()->where($column, $id)->pluck('subordinate_id'))
            ->filter()->unique()->values()->all();

        if ($userIds === []) {
            return [];
        }

        return User::query()->whereKey($userIds)->orderBy('name')->orderBy('last_name')->get(['name', 'last_name'])
            ->map(fn (User $user): string => trim($user->name.' '.$user->last_name))->all();
    }

    private function canManageOrganization(): bool
    {
        return app(\App\Services\Authorization\PermissionAccessService::class)
            ->allows(auth()->user(), 'administration.organization.manage');
    }

    private function ensureOrganizationAdministrator(): void
    {
        abort_unless($this->canManageOrganization(), 403);
    }

    private function normalizeCatalogName(string $name): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $name));
    }

    private function forgetOrganizationReferenceData(): void
    {
        $references = app(ReferenceDataCache::class);
        $references->forgetAdministration();
        $references->forgetOrganizationDashboard();
    }

    private function ensureCanManageRoles(): void
    {
        abort_unless(app(\App\Services\Authorization\PermissionAccessService::class)
            ->allows(auth()->user(), 'administration.roles.manage'), 403);
    }

    /**
     * @param  list<int|string>  $userIds
     * @return list<int>
     */
    private function validatedDirectoryRoleUserIds(array $userIds): array
    {
        $validated = Validator::make(['userIds' => $userIds], [
            'userIds' => ['required', 'array', 'min:1'],
            'userIds.*' => ['required', 'integer', 'distinct', 'exists:users,id'],
        ], [
            'userIds.required' => 'Selecciona al menos un usuario.',
            'userIds.min' => 'Selecciona al menos un usuario.',
        ])->validate();

        $normalizedUserIds = collect($validated['userIds'])
            ->map(fn ($userId): int => (int) $userId)
            ->unique()
            ->values();

        if ($normalizedUserIds->contains((int) auth()->id())) {
            throw ValidationException::withMessages([
                'userIds' => 'No puedes cambiar tu propio rol desde esta pantalla.',
            ]);
        }

        return $normalizedUserIds->all();
    }

    private function freshRoleDirectoryCatalog(): array
    {
        $references = app(ReferenceDataCache::class);
        $references->forgetAdministration();
        $references->forgetOrganizationDashboard();
        $references->forgetManageableUsers();

        return $references->organizationDirectory()['roles'];
    }

    public function render()
    {
        $orgChartData = $this->orgChartLoaded
            ? app(OrganizationChartService::class)->chartView($this->selectedPhysicalAreaId, $this->orgChartSignature)
            : [
                'tree' => [],
                'unassigned' => [],
                'stats' => ['in_tree' => 0, 'relations' => 0, 'total_users' => 0, 'cycles_detected' => 0],
            ];
        $selectedSuperiorIds = $this->normalizeHierarchyUserIds($this->userForm['superior_ids'] ?? []);
        $selectedSubordinateIds = $this->normalizeHierarchyUserIds($this->userForm['subordinate_ids'] ?? []);
        $needsHierarchyCandidates = $this->selectedUserDetails !== null || $this->selectedUserId !== null;
        $hierarchyRelations = $needsHierarchyCandidates
            ? UserHierarchyRelation::query()->get(['subordinate_id', 'superior_id'])
            : collect();
        $excludedSubordinateIds = $this->superiorLineageIds($selectedSuperiorIds, $hierarchyRelations);
        $references = app(ReferenceDataCache::class);
        $administrationReferences = $references->administration();
        // El apartado Organigrama no muestra las tarjetas del panel de
        // Administración. Evitar sus once agregaciones en cada petición del
        // formulario elimina picos periódicos de varios segundos.
        $dashboard = $this->orgChartPage
            ? [
                'onlineUserIds' => collect(),
                'recentUsers' => collect(),
                'areaUserCounts' => collect(),
                'roleUserCounts' => collect(),
                'positionUserCounts' => collect(),
                'customers' => collect(),
                'customerCount' => 0,
                'activities' => collect(),
                'activityCount' => 0,
                'assignmentCounts' => ['relations' => 0, 'interns' => 0],
            ]
            : $references->organizationDashboard();
        if (! $this->orgChartPage) {
            // Calienta el selector de usuarios durante la carga inicial para
            // que abrir Editar o Eliminar no dispare otra consulta remota.
            $references->manageableUsers();
        }
        $onlineUserIds = $dashboard['onlineUserIds']
            ->push((int) auth()->id())
            ->filter()
            ->unique();
        $permissionAccess = app(\App\Services\Authorization\PermissionAccessService::class);
        $currentUser = auth()->user();
        $isAdministrator = $currentUser?->isAdmin() ?? false;
        $directoryAccess = array_filter([
            'users' => $permissionAccess->allows($currentUser, 'administration.users.manage'),
            'roles' => $permissionAccess->allows($currentUser, 'administration.roles.manage'),
            'positions' => $permissionAccess->allows($currentUser, 'administration.organization.manage'),
            'areas' => $permissionAccess->allows($currentUser, 'administration.organization.manage'),
            'permissions' => $permissionAccess->allows($currentUser, 'administration.permissions.manage'),
            'customers' => $isAdministrator && $permissionAccess->allows($currentUser, 'administration.organization.manage'),
            'assignments' => $permissionAccess->allows($currentUser, 'administration.assignments.manage'),
            'activities' => $isAdministrator && $permissionAccess->allows($currentUser, 'administration.organization.manage'),
        ]);
        // En las actualizaciones de Livewire el directorio no se vuelve a calcular ni a enviar (la caja conserva lo que ya tiene).
        $directoryStamp = $this->orgChartPage ? '' : $references->organizationDirectoryStamp();
        $includeDirectory = ! $this->orgChartPage
            && (! request()->hasHeader('X-Livewire') || $directoryStamp !== $this->directoryStamp);
        if (! $this->orgChartPage) {
            $this->directoryStamp = $directoryStamp;
        }
        $organizationDirectory = $includeDirectory
            ? array_intersect_key($references->organizationDirectory(), $directoryAccess)
            : [];

        // Con muchas personas no se dibujan todas: se muestran hasta HIERARCHY_LIST_LIMIT que coincidan con lo escrito,
        // y siempre las ya marcadas. Los totales se cuentan aparte para el filtro «Sin marcar».
        $superiorQuery = $needsHierarchyCandidates
            ? User::query()
                ->whereKeyNot($this->selectedUserId ?: 0)
                ->whereIn('id', $this->hierarchyCandidateIds($hierarchyRelations))
                ->when($selectedSubordinateIds !== [], fn ($query) => $query->whereNotIn('id', $selectedSubordinateIds))
            : null;
        $subordinateQuery = $needsHierarchyCandidates
            ? User::query()
                ->whereKeyNot($this->selectedUserId ?: 0)
                ->when($excludedSubordinateIds !== [], fn ($query) => $query->whereNotIn('id', $excludedSubordinateIds))
                ->where(function ($query): void {
                    $query->has('hierarchyRelationsAsSubordinate', '<', 2)
                        ->orWhereHas('hierarchyRelationsAsSubordinate', function ($query): void {
                            $query->where('superior_id', $this->selectedUserId ?: 0);
                        });
                })
            : null;
        $superiorCandidateTotal = $superiorQuery ? (clone $superiorQuery)->count() : 0;
        $subordinateCandidateTotal = $subordinateQuery ? (clone $subordinateQuery)->count() : 0;
        $superiorCandidates = $superiorQuery
            ? $this->limitedHierarchyCandidates($superiorQuery, $this->superiorSearch, $selectedSuperiorIds)
            : collect();
        $subordinateCandidates = $subordinateQuery
            ? $this->limitedHierarchyCandidates($subordinateQuery, $this->subordinateSearch, $selectedSubordinateIds)
            : collect();
        if ($this->isEditingUser) {
            \App\Services\Authorization\AccessPermissionCatalog::ensure();
        }
        $availableUserPermissions = $this->isEditingUser
            ? AccessPermission::query()->active()->orderBy('module')->orderBy('sort_order')->orderBy('name')->get()
            : collect();

        return view('livewire.administracion.panel-administracion', [
            'orgChartTree' => $orgChartData['tree'],
            'unassignedUsers' => $orgChartData['unassigned'],
            'orgChartStats' => $orgChartData['stats'],
            'onlineUserCount' => $onlineUserIds->count(),
            'recentOrganizationUsers' => $dashboard['recentUsers'],
            'lastOrganizationUserCreatedAt' => $dashboard['recentUsers']->first()?->created_at,
            'organizationAreaUserCounts' => $dashboard['areaUserCounts'],
            'organizationRoleUserCounts' => $dashboard['roleUserCounts'],
            'organizationPositionUserCounts' => $dashboard['positionUserCounts'],
            'organizationCustomers' => $dashboard['customers'],
            'organizationCustomerCount' => $dashboard['customerCount'],
            'organizationActivities' => $dashboard['activities'],
            'organizationActivityCount' => $dashboard['activityCount'],
            'organizationAssignmentCounts' => $dashboard['assignmentCounts'],
            'organizationDirectory' => $organizationDirectory,
            'includeDirectory' => $includeDirectory,
            'directoryStampKey' => $directoryStamp,
            'physicalAreas' => $administrationReferences['physicalAreas'],
            'jobPositions' => $administrationReferences['jobPositions'],
            'roles' => $administrationReferences['roles'],
            'basePermissionProfiles' => $administrationReferences['basePermissionProfiles'],
            // Se precarga con la página para que abrir el formulario no tenga
            // que esperar la agregación del reloj checador.
            // En modo «solo ficha» (reloj checador) la lista de IDs solo se consulta cuando la ficha está abierta.
            'employeeIdSuggestions' => ($this->fichaOnly && $this->selectedUserDetails === null) ? collect() : $references->employeeSuggestions(),
            // Personas para «Elegir usuario» (editar o eliminar sin una persona elegida)
            'pickerUsers' => $this->userPickerAction ? User::query()->orderBy('name')->orderBy('last_name')->get(['id', 'name', 'last_name', 'email', 'profile_photo_path', 'gender']) : collect(),
            // Un jefe debe pertenecer ya al organigrama (tener alguna relación).
            'superiorCandidates' => $superiorCandidates,
            'superiorCandidateTotal' => $superiorCandidateTotal,
            'subordinateCandidateTotal' => $subordinateCandidateTotal,
            'hierarchyListLimit' => self::HIERARCHY_LIST_LIMIT,
            // Un subordinado puede provenir de la lista general, excepto los
            // jefes seleccionados y todos los superiores de su línea de mando.
            'subordinateCandidates' => $subordinateCandidates,
            'availableUserPermissions' => $availableUserPermissions,
        ])->layout('layouts.app');
    }

    /**
     * Hasta HIERARCHY_LIST_LIMIT personas que coinciden con lo buscado (nombre, apellidos o correo), más las ya marcadas.
     *
     * @param  array<int, int>  $selectedIds
     */
    private function limitedHierarchyCandidates(\Illuminate\Database\Eloquent\Builder $query, string $search, array $selectedIds): \Illuminate\Support\Collection
    {
        $term = trim($search);
        $matches = (clone $query)
            ->when($term !== '', function ($query) use ($term): void {
                $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $term).'%';
                $fullName = $query->getConnection()->getDriverName() === 'sqlite' ? "name || ' ' || last_name" : "CONCAT(name, ' ', last_name)";
                $query->where(function ($query) use ($like, $fullName): void {
                    $query->where('name', 'like', $like)
                        ->orWhere('last_name', 'like', $like)
                        ->orWhere('email', 'like', $like)
                        ->orWhereRaw("{$fullName} like ?", [$like]);
                });
            })
            ->orderBy('name')
            ->orderBy('last_name')
            ->limit(self::HIERARCHY_LIST_LIMIT)
            ->get(['id', 'name', 'last_name', 'email']);
        $missingSelected = array_values(array_diff($selectedIds, $matches->pluck('id')->map(fn ($id) => (int) $id)->all()));
        $selected = $missingSelected === []
            ? collect()
            : (clone $query)->whereIn('id', $missingSelected)->get(['id', 'name', 'last_name', 'email']);

        return $selected->concat($matches)->unique('id')->sortBy(fn (User $user) => mb_strtolower($user->name.' '.$user->last_name))->values();
    }

    /**
     * @param  array<int, int|string>|int|string|null  $userIds
     * @return array<int, int>
     */
    private function normalizeHierarchyUserIds($userIds): array
    {
        return array_values(array_unique(array_filter(
            array_map('intval', (array) $userIds),
            fn (int $userId) => $userId > 0 && $userId !== $this->selectedUserId
        )));
    }

    /**
     * @return array<int, int>
     */
    private function hierarchyCandidateIds(?Collection $relations = null): array
    {
        $relations ??= UserHierarchyRelation::query()->get(['subordinate_id', 'superior_id']);

        return $relations
            ->flatMap(fn (UserHierarchyRelation $relation): array => [
                $relation->superior_id,
                $relation->subordinate_id,
            ])
            ->map(fn ($userId) => (int) $userId)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Incluye los jefes directos seleccionados y toda su línea de mando.
     * Las relaciones están orientadas como subordinado -> superior.
     *
     * @param  array<int, int>  $superiorIds
     * @return array<int, int>
     */
    private function superiorLineageIds(array $superiorIds, ?Collection $relations = null): array
    {
        if ($superiorIds === []) {
            return [];
        }

        $relations ??= UserHierarchyRelation::query()->get(['subordinate_id', 'superior_id']);

        $superiorsBySubordinate = [];

        foreach ($relations as $relation) {
            $superiorsBySubordinate[(int) $relation->subordinate_id][] = (int) $relation->superior_id;
        }

        $lineage = [];
        $pendingIds = $superiorIds;

        while ($pendingIds !== []) {
            $currentUserId = array_pop($pendingIds);

            if (isset($lineage[$currentUserId])) {
                continue;
            }

            $lineage[$currentUserId] = true;

            foreach ($superiorsBySubordinate[$currentUserId] ?? [] as $superiorId) {
                if (! isset($lineage[$superiorId])) {
                    $pendingIds[] = $superiorId;
                }
            }
        }

        return array_map('intval', array_keys($lineage));
    }

    /**
     * Ajusta únicamente las relaciones directas del usuario editado: las que no cambian se conservan tal cual (con su
     * lugar dentro del equipo), las que se quitaron se borran y las nuevas se crean.
     * OrganizationChartService conserva la validación contra ciclos.
     *
     * @param  array<int, int|string>  $superiorIds
     * @param  array<int, int|string>  $subordinateIds
     */
    private function syncHierarchyRelations(
        User $user,
        array $superiorIds,
        array $subordinateIds,
        OrganizationChartService $chartService
    ): void {
        $superiorIds = array_values(array_unique(array_map('intval', $superiorIds)));
        $subordinateIds = array_values(array_unique(array_map('intval', $subordinateIds)));

        if (count($superiorIds) > 2) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'userForm.superior_ids' => 'Cada persona puede tener como máximo dos jefes directos.',
            ]);
        }

        if (array_intersect($superiorIds, $subordinateIds)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'userForm.subordinate_ids' => 'Una persona no puede ser jefe y subordinado directo al mismo tiempo.',
            ]);
        }

        UserHierarchyRelation::query()
            ->where('subordinate_id', $user->id)
            ->whereNotIn('superior_id', $superiorIds)
            ->delete();
        UserHierarchyRelation::query()
            ->where('superior_id', $user->id)
            ->whereNotIn('subordinate_id', $subordinateIds)
            ->delete();

        // createRelation devuelve la relación existente sin tocarla.
        foreach ($superiorIds as $superiorId) {
            $chartService->createRelation([
                'subordinate_id' => $user->id,
                'superior_id' => $superiorId,
                'job_position_id' => null,
                'physical_area_id' => null,
            ]);
        }

        foreach ($subordinateIds as $subordinateId) {
            $chartService->createRelation([
                'subordinate_id' => $subordinateId,
                'superior_id' => $user->id,
                'job_position_id' => null,
                'physical_area_id' => null,
            ]);
        }
    }
}
