<?php

namespace App\Services\Authorization;

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Mantiene la tabla access_permissions al día con el catálogo de config/access-permissions.php.
 *
 * - Lee el archivo directamente (no config()), para que una configuración en caché de un despliegue anterior
 *   no deje la tabla sin los apartados nuevos.
 * - Un apartado NUEVO se crea con sus accesos por defecto: los roles/paquetes que ya tenían esa pantalla abierta
 *   (roles => '*' significa todos) y los paquetes «Administración completa» / «Operación auxiliar».
 * - Un apartado que ya existe solo actualiza su nombre/módulo/descripción: nunca vuelve a darle acceso a un rol al
 *   que alguien se lo quitó a propósito.
 */
class AccessPermissionCatalog
{
    private static bool $checked = false;

    /** @return array<int, array<string, mixed>> */
    public static function definitions(): array
    {
        $file = config_path('access-permissions.php');
        $config = is_file($file) ? require $file : [];

        return (array) ($config['catalog'] ?? []);
    }

    /** Crea los apartados que falten con sus accesos por defecto. Devuelve cuántos creó. */
    public static function sync(): int
    {
        $created = 0;

        DB::transaction(function () use (&$created): void {
            foreach (self::definitions() as $definition) {
                $fields = Arr::only($definition, ['name', 'module', 'description', 'sort_order']);
                $existingId = DB::table('access_permissions')->where('key', $definition['key'])->value('id');

                if ($existingId) {
                    DB::table('access_permissions')->where('id', $existingId)->update($fields + ['updated_at' => now()]);

                    continue;
                }

                $permissionId = DB::table('access_permissions')->insertGetId(
                    ['key' => $definition['key'], 'is_active' => true, 'created_at' => now(), 'updated_at' => now()] + $fields
                );
                $created++;
                self::grantDefaults($permissionId, $definition);
            }
        });

        return $created;
    }

    /**
     * Da a TODOS los roles y paquetes los apartados marcados con roles => '*' (pantallas que antes estaban abiertas
     * para cualquier usuario). Es idempotente y solo agrega; se usa una vez al actualizar.
     */
    public static function grantOpenPermissions(): void
    {
        DB::transaction(function (): void {
            foreach (self::definitions() as $definition) {
                if (($definition['roles'] ?? null) !== '*') {
                    continue;
                }

                $permissionId = DB::table('access_permissions')->where('key', $definition['key'])->value('id');
                if ($permissionId) {
                    self::grantDefaults((int) $permissionId, $definition);
                }
            }
        });
    }

    /** Si falta algún apartado del catálogo en la base de datos, lo crea (una comprobación barata por petición). */
    public static function ensure(): void
    {
        if (self::$checked) {
            return;
        }
        self::$checked = true;

        try {
            $flag = 'access-permissions.catalog.complete';
            if (Cache::get($flag)) {
                return;
            }

            $keys = array_column(self::definitions(), 'key');
            if ($keys !== [] && DB::table('access_permissions')->whereIn('key', $keys)->count() < count($keys)) {
                self::sync();
            }

            Cache::put($flag, true, now()->addMinutes(10));
        } catch (Throwable) {
            // La tabla puede no existir todavía (durante las migraciones): se reintenta en la siguiente petición.
            self::$checked = false;
        }
    }

    /** Para pruebas y comandos: vuelve a comprobar el catálogo. */
    public static function forget(): void
    {
        self::$checked = false;
        Cache::forget('access-permissions.catalog.complete');
    }

    /** @param array<string, mixed> $definition */
    private static function grantDefaults(int $permissionId, array $definition): void
    {
        $everyone = ($definition['roles'] ?? null) === '*';
        $roleIds = $everyone
            ? DB::table('roles')->pluck('id')
            : DB::table('roles')->whereIn('role', (array) ($definition['roles'] ?? []))->pluck('id');

        foreach ($roleIds as $roleId) {
            DB::table('role_access_permission')->insertOrIgnore([
                'role_id' => $roleId,
                'access_permission_id' => $permissionId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $groupIds = $everyone
            ? DB::table('permission_groups')->pluck('id')
            : collect((array) ($definition['profiles'] ?? []))
                ->map(fn (string $profile): ?string => match ($profile) {
                    'administrator' => 'Administración completa',
                    'auxiliary' => 'Operación auxiliar',
                    default => null,
                })
                ->filter()
                ->map(fn (string $name) => DB::table('permission_groups')->where('name', $name)->value('id'))
                ->filter();

        foreach ($groupIds as $groupId) {
            DB::table('permission_group_access_permission')->insertOrIgnore([
                'permission_group_id' => $groupId,
                'access_permission_id' => $permissionId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }
}
