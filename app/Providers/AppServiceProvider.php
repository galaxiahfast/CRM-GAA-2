<?php

namespace App\Providers;

use App\Models\AccessPermission;
use App\Models\Customer;
use App\Models\JobPosition;
use App\Models\PermissionGroup;
use App\Models\PhysicalArea;
use App\Models\Role;
use App\Models\SubService;
use App\Models\User;
use App\Models\UserOrganizationalProfile;
use App\Observers\UserHierarchyObserver;
use App\Observers\UserOrganizationalProfileHierarchyObserver;
use App\Services\Authorization\PermissionAccessService;
use App\Services\Notifications\SystemNotificationService;
use App\Services\ReferenceDataCache;
use App\Services\Security\RequestMemoizedHasher;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Console\Events\ScheduledTaskFailed;
use Illuminate\Hashing\HashManager;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Throwable;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Una sola instancia por petición comparte los resultados de permisos
        // entre middleware, Gates y navegación sin conservarlos entre usuarios.
        $this->app->scoped(PermissionAccessService::class);

        // Fortify valida la contraseña dos veces al iniciar sesión (una para decidir si pide el segundo
        // factor y otra al autenticar). Se recuerda el resultado de la primera comparación dentro de la
        // petición para no pagar dos veces el costo de bcrypt; las validaciones y el costo no cambian.
        $this->app->extend('hash', fn (HashManager $manager): RequestMemoizedHasher => new RequestMemoizedHasher($manager));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->restoreTulumBackupDefaultsFromStaleConfigCache();

        User::observe(UserHierarchyObserver::class);
        UserOrganizationalProfile::observe(UserOrganizationalProfileHierarchyObserver::class);

        $forgetAdministrationReferences = fn () => app(ReferenceDataCache::class)->forgetAdministration();
        foreach ([JobPosition::class, PhysicalArea::class, Role::class] as $model) {
            $model::saved($forgetAdministrationReferences);
            $model::deleted($forgetAdministrationReferences);
        }

        $forgetPermissionReferences = fn () => app(ReferenceDataCache::class)->forgetPermissionCatalog();
        foreach ([AccessPermission::class, PermissionGroup::class] as $model) {
            $model::saved($forgetPermissionReferences);
            $model::deleted($forgetPermissionReferences);
        }

        $forgetTimeControlReferences = fn () => app(ReferenceDataCache::class)->forgetTimeControl();
        foreach ([Customer::class, SubService::class] as $model) {
            $model::saved($forgetTimeControlReferences);
            $model::deleted($forgetTimeControlReferences);
        }

        $this->registerSystemNotificationListeners();

        // Capa opt-in para módulos con permisos dinámicos. Se mantiene separada
        // de Gate para que el bypass histórico de Administrador no impida revocar
        // una sección cuando su permiso deje de existir.
        Blade::if('rolePermission', function (string $permissionKey): bool {
            return app(PermissionAccessService::class)->allows(auth()->user(), $permissionKey);
        });

        /**
         * 💡 SUPERADMIN BYPASS (Gate::before)
         * Si el usuario es Administrador, saltarse todas las comprobaciones.
         */
        Gate::before(function (User $user, string $ability) {
            // Estos accesos pertenecen al catálogo dinámico y pueden revocarse
            // incluso a un administrador desde la ficha individual.
            if (in_array($ability, [
                'operate-time-tracking',
                'view-time-productivity',
                'view-time-admin',
                'correct-time-tracking',
                'manage-delivery-notes',
                'manage-backup-reports',
                'view-support-reports',
                'access-system-backups',
                'upload-system-backups',
                'manage-system-backups',
                'view-legacy-managercontrol',
                'view-legacy-own-hours',
                'edit-legacy-hours',
            ], true)) {
                return null;
            }

            // Evaluamos tanto por método como por ID de rol clásico (1 = Administrador)
            if ((method_exists($user, 'isAdmin') && $user->isAdmin()) || (int) $user->role_id === 1) {
                return true;
            }
        });

        /**
         * Permiso para operar el reloj de control de tiempos (Cualquier usuario logueado)
         */
        Gate::define('operate-time-tracking', function (User $user) {
            return app(PermissionAccessService::class)->allows($user, 'activities.manage');
        });

        /**
         * Permiso para ver la sección de Productividad
         */
        Gate::define('view-time-productivity', function (User $user) {
            return app(PermissionAccessService::class)->allows($user, 'time-control.productivity.view');
        });

        Gate::define('view-time-admin', fn (User $user): bool => app(PermissionAccessService::class)
            ->allows($user, 'time-control.supervision.view'));

        Gate::define('correct-time-tracking', fn (User $user): bool => app(PermissionAccessService::class)
            ->allows($user, 'time-control.supervision.view'));

        Gate::define('manage-delivery-notes', fn (User $user): bool => app(PermissionAccessService::class)
            ->allows($user, 'documents.delivery-notes.manage'));
        Gate::define('manage-backup-reports', fn (User $user): bool => app(PermissionAccessService::class)
            ->allows($user, 'documents.backup-reports.manage'));
        Gate::define('view-support-reports', fn (User $user): bool => app(PermissionAccessService::class)
            ->allows($user, 'documents.support-reports.manage'));
        Gate::define('access-system-backups', fn (User $user): bool => app(PermissionAccessService::class)
            ->allows($user, 'backups.manage'));
        Gate::define('upload-system-backups', fn (User $user): bool => app(PermissionAccessService::class)
            ->allows($user, 'backups.manage'));
        Gate::define('manage-system-backups', fn (User $user): bool => app(PermissionAccessService::class)
            ->allows($user, 'backups.manage'));
    }

    private function restoreTulumBackupDefaultsFromStaleConfigCache(): void
    {
        $profileKey = 'backup-storage.backup_profiles.tulum-contabilidad';
        $profile = (array) config($profileKey, []);
        $wasUnconfigured = blank($profile['source_root'] ?? null)
            && blank($profile['destination_root'] ?? null);
        $destinationRoot = (string) ($profile['destination_root'] ?? '');
        $usesOldContainerAsRoot = preg_match('~[\\\\/]+RESPALDOS CONTPAQ TULUM$~i', $destinationRoot) === 1;

        if ($wasUnconfigured || $usesOldContainerAsRoot) {
            config()->set($profileKey, array_replace([
                'label' => 'Tulum · Contabilidad',
                'site' => 'tulum',
                'department' => 'contabilidad',
                'source_root' => '\\\\192.168.1.2\\Compac',
                'destination_root' => '\\\\192.168.1.2\\E',
                'container_folder' => 'RESPALDOS CONTPAQ TULUM',
                'destination_label' => 'TULUM CONTABILIDAD',
                'classification' => 'accounting',
                'enabled' => true,
            ], $profile, [
                'source_root' => '\\\\192.168.1.2\\Compac',
                'destination_root' => '\\\\192.168.1.2\\E',
                'container_folder' => 'RESPALDOS CONTPAQ TULUM',
                'enabled' => true,
            ]));
        } elseif (blank($profile['container_folder'] ?? null)) {
            config()->set($profileKey.'.container_folder', 'RESPALDOS CONTPAQ TULUM');
        }

        if (blank(config('backup-storage.sql_catalog.sites.tulum.accounting'))) {
            config()->set('backup-storage.sql_catalog.sites.tulum.accounting', '192.168.1.2\\CONTABILIDAD');
        }
    }

    private function registerSystemNotificationListeners(): void
    {
        Event::listen(Login::class, function (Login $event): void {
            if ($event->user instanceof User) {
                $user = $event->user;
                $ipAddress = request()->ip();
                $userAgent = request()->userAgent();

                app()->terminating(function () use ($user, $ipAddress, $userAgent): void {
                    app(SystemNotificationService::class)->loginSucceeded(
                        $user,
                        $ipAddress,
                        $userAgent,
                    );
                });
            }
        });

        // Al cerrar sesión se pausa la actividad que el usuario tenga en progreso en el Cronómetro
        Event::listen(Logout::class, function (Logout $event): void {
            if ($event->user instanceof User) {
                try {
                    app(\App\Services\TimeControl\TimerService::class)->pauseRunningFor($event->user);
                } catch (Throwable $exception) {
                    report($exception);
                }

                // Deja de aparecer «en línea» en cuanto cierra sesión (sin esperar los minutos de inactividad)
                try {
                    User::query()->whereKey($event->user->getKey())->update(['last_seen_at' => null]);
                    \Illuminate\Support\Facades\Cache::forget('home:online-users');
                } catch (Throwable $exception) {
                    report($exception);
                }
            }
        });

        Event::listen(Failed::class, function (Failed $event): void {
            $eventUser = $event->user instanceof User ? $event->user : null;
            $email = $event->credentials['email'] ?? null;
            $ipAddress = request()->ip();

            app()->terminating(function () use ($eventUser, $email, $ipAddress): void {
                try {
                    $user = $eventUser ?: User::query()->where('email', $email)->first();

                    if ($user) {
                        app(SystemNotificationService::class)->loginFailed($user, $ipAddress);
                    }
                } catch (Throwable) {
                    // El aviso diferido tampoco debe interrumpir la respuesta.
                }
            });
        });

        Event::listen(JobFailed::class, function (JobFailed $event): void {
            app(SystemNotificationService::class)->reportIncident($event->exception, context: [
                'source' => 'queue',
                'connection' => $event->connectionName,
                'queue' => $event->job->getQueue(),
                'job' => $event->job->resolveName(),
            ]);
        });

        Event::listen(ScheduledTaskFailed::class, function (ScheduledTaskFailed $event): void {
            app(SystemNotificationService::class)->reportIncident($event->exception, context: [
                'source' => 'scheduler',
                'task' => $event->task->getSummaryForDisplay(),
            ]);
        });
    }
}
