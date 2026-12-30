<?php

namespace App\Services\Authorization;

use App\Models\AccessPermission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class PermissionAccessService
{
    /** @var array<string, bool> */
    private array $requestPermissionResults = [];

    /** @var array<string, array<string, true>> */
    private array $requestPermissionKeys = [];

    /** @var array<int, array<string, bool>> */
    private array $requestUserOverrides = [];

    public function permissionKeysForProfile(string $profile): array
    {
        return collect(config('access-permissions.catalog', []))
            ->filter(fn (array $definition): bool => in_array($profile, $definition['profiles'] ?? [], true))
            ->pluck('key')
            ->filter()
            ->values()
            ->all();
    }

    /** @return array<int, int> */
    public function permissionIdsForRole(?Role $role): array
    {
        if (! $role) {
            return [];
        }

        AccessPermissionCatalog::ensure();

        if ($role->permission_group_id) {
            return DB::table('permission_group_access_permission as group_permission')
                ->join('access_permissions as access_permission', 'access_permission.id', '=', 'group_permission.access_permission_id')
                ->where('group_permission.permission_group_id', (int) $role->permission_group_id)
                ->where('access_permission.is_active', true)
                ->pluck('access_permission.id')->map(fn ($id): int => (int) $id)->all();
        }

        $profile = $role->permission_profile;
        $hasExplicitCustomPermissions = $profile === Role::PROFILE_CUSTOM && $role->accessPermissions()->exists();
        if ((! $profile || ($profile === Role::PROFILE_CUSTOM && ! $hasExplicitCustomPermissions)) && $role->role === 'Administrador') {
            $profile = Role::PROFILE_ADMINISTRATOR;
        } elseif ((! $profile || ($profile === Role::PROFILE_CUSTOM && ! $hasExplicitCustomPermissions)) && $role->role === 'Auxiliar') {
            $profile = Role::PROFILE_AUXILIARY;
        }

        if (in_array($profile, [Role::PROFILE_ADMINISTRATOR, Role::PROFILE_AUXILIARY], true)) {
            return AccessPermission::query()->active()->whereIn('key', $this->permissionKeysForProfile($profile))->pluck('id')->map(fn ($id): int => (int) $id)->all();
        }

        return $role->accessPermissions()->active()->pluck('access_permissions.id')->map(fn ($id): int => (int) $id)->all();
    }

    /**
     * Comprueba siempre contra el estado actual de la base de datos.
     * No usa la relación Eloquent precargada para evitar accesos obsoletos
     * después de desactivar o eliminar un permiso.
     */
    public function allows(?User $user, string $permissionKey): bool
    {
        $permissionKey = trim($permissionKey);

        if (! $user || ! $user->role_id || $permissionKey === '') {
            return false;
        }

        // Si el servidor se actualizó sin migrar (o con configuración en caché), los apartados nuevos se crean solos.
        AccessPermissionCatalog::ensure();

        // Una excepción individual siempre prevalece sobre el paquete del rol. Se cargan
        // todas las excepciones de la persona en una sola consulta por petición.
        $userOverrides = $this->requestUserOverrides[(int) $user->id]
            ??= DB::table('user_access_permission_overrides as user_override')
                ->join('access_permissions as access_permission', 'access_permission.id', '=', 'user_override.access_permission_id')
                ->where('user_override.user_id', (int) $user->id)
                ->where('access_permission.is_active', true)
                ->pluck('user_override.is_allowed', 'access_permission.key')
                ->map(fn ($allowed): bool => (bool) $allowed)
                ->all();

        // En la vista de becario no cuentan las excepciones del administrador: ve exactamente lo que ve un becario
        if (! $user->previewingRole && array_key_exists($permissionKey, $userOverrides)) {
            return $userOverrides[$permissionKey];
        }

        $role = $user->role;
        $profile = $role?->permission_profile;

        if ($role?->permission_group_id) {
            $groupCacheKey = 'group|'.(int) $role->permission_group_id;
            $activeKeys = $this->requestPermissionKeys[$groupCacheKey]
                ??= DB::table('access_permissions as access_permission')
                    ->join('permission_group_access_permission as group_permission', 'group_permission.access_permission_id', '=', 'access_permission.id')
                    ->where('group_permission.permission_group_id', (int) $role->permission_group_id)
                    ->where('access_permission.is_active', true)
                    ->pluck('access_permission.key')
                    ->mapWithKeys(fn (string $key): array => [$key => true])
                    ->all();

            return isset($activeKeys[$permissionKey]);
        }

        // Compatibilidad para instalaciones donde los roles base ya existían
        // antes de agregar permission_profile.
        $hasExplicitCustomPermissions = $profile === Role::PROFILE_CUSTOM
            && $role?->accessPermissions()->exists();

        if ((! $profile || ($profile === Role::PROFILE_CUSTOM && ! $hasExplicitCustomPermissions)) && $role?->role === 'Administrador') {
            $profile = Role::PROFILE_ADMINISTRATOR;
        } elseif ((! $profile || ($profile === Role::PROFILE_CUSTOM && ! $hasExplicitCustomPermissions)) && $role?->role === 'Auxiliar') {
            $profile = Role::PROFILE_AUXILIARY;
        }

        $cacheKey = (int) $user->role_id.'|'.($profile ?: Role::PROFILE_CUSTOM).'|'.$permissionKey;

        if (array_key_exists($cacheKey, $this->requestPermissionResults)) {
            return $this->requestPermissionResults[$cacheKey];
        }

        if (in_array($profile, [Role::PROFILE_ADMINISTRATOR, Role::PROFILE_AUXILIARY], true)) {
            if (! in_array($permissionKey, $this->permissionKeysForProfile($profile), true)) {
                return $this->requestPermissionResults[$cacheKey] = false;
            }

            $profileCacheKey = 'profile|'.$profile;
            $activeKeys = $this->requestPermissionKeys[$profileCacheKey]
                ??= AccessPermission::query()
                    ->active()
                    ->whereIn('key', $this->permissionKeysForProfile($profile))
                    ->pluck('key')
                    ->mapWithKeys(fn (string $key): array => [$key => true])
                    ->all();

            return $this->requestPermissionResults[$cacheKey] = isset($activeKeys[$permissionKey]);
        }

        $roleCacheKey = 'role|'.(int) $user->role_id;
        $activeKeys = $this->requestPermissionKeys[$roleCacheKey]
            ??= DB::table('access_permissions as access_permission')
                ->join(
                    'role_access_permission as role_permission',
                    'role_permission.access_permission_id',
                    '=',
                    'access_permission.id'
                )
                ->where('role_permission.role_id', (int) $user->role_id)
                ->where('access_permission.is_active', true)
                ->pluck('access_permission.key')
                ->mapWithKeys(fn (string $key): array => [$key => true])
                ->all();

        return $this->requestPermissionResults[$cacheKey] = isset($activeKeys[$permissionKey]);
    }

    /**
     * Sincroniza únicamente permisos activos y existentes.
     */
    public function syncRolePermissions(Role $role, array $permissionIds): void
    {
        $normalizedIds = collect($permissionIds)
            ->filter(fn ($permissionId) => is_numeric($permissionId))
            ->map(fn ($permissionId) => (int) $permissionId)
            ->filter(fn (int $permissionId) => $permissionId > 0)
            ->unique()
            ->values();

        $validPermissionIds = AccessPermission::query()
            ->active()
            ->whereKey($normalizedIds)
            ->pluck('id')
            ->all();

        $role->accessPermissions()->sync($validPermissionIds);
        $role->unsetRelation('accessPermissions');
        $this->flushRequestCache();
    }

    public function syncRoleAccess(Role $role, string $profile, array $permissionIds = []): void
    {
        $profile = in_array($profile, Role::permissionProfiles(), true)
            ? $profile
            : Role::PROFILE_CUSTOM;

        $role->update(['permission_profile' => $profile, 'permission_group_id' => null]);

        if ($profile !== Role::PROFILE_CUSTOM) {
            $permissionIds = AccessPermission::query()
                ->active()
                ->whereIn('key', $this->permissionKeysForProfile($profile))
                ->pluck('id')
                ->all();
        }

        $this->syncRolePermissions($role, $permissionIds);
    }

    public function syncRolePermissionGroup(Role $role, int $permissionGroupId): void
    {
        $permissionIds = DB::table('permission_group_access_permission')
            ->where('permission_group_id', $permissionGroupId)
            ->pluck('access_permission_id')
            ->all();

        $role->update([
            'permission_profile' => Role::PROFILE_CUSTOM,
            'permission_group_id' => $permissionGroupId,
        ]);
        $this->syncRolePermissions($role, $permissionIds);
    }

    /**
     * @param array<int|string, bool|int|string> $overrides permission_id => permitido
     */
    public function syncUserOverrides(User $user, array $overrides): void
    {
        $normalized = collect($overrides)
            ->filter(fn ($allowed, $permissionId): bool => is_numeric($permissionId) && in_array($allowed, [true, false, 1, 0, '1', '0'], true))
            ->mapWithKeys(fn ($allowed, $permissionId): array => [(int) $permissionId => ['is_allowed' => (bool) $allowed]])
            ->all();

        $validIds = AccessPermission::query()->active()->whereKey(array_keys($normalized))->pluck('id')->all();
        $user->accessPermissionOverrides()->sync(array_intersect_key($normalized, array_flip($validIds)));
        $user->unsetRelation('accessPermissionOverrides');
        $this->flushRequestCache();
    }

    /**
     * La FK en cascada elimina solo los pivotes rol-permiso. No existe
     * ninguna relación de borrado desde un permiso hacia usuarios.
     */
    public function deletePermission(AccessPermission $permission): void
    {
        DB::transaction(function () use ($permission): void {
            $permission->delete();
        });

        $this->flushRequestCache();
    }

    private function flushRequestCache(): void
    {
        $this->requestPermissionResults = [];
        $this->requestPermissionKeys = [];
        $this->requestUserOverrides = [];
    }
}
