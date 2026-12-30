<?php

use App\Http\Controllers\AuditoriaConfirmacionesController;
use App\Http\Controllers\Auth\GoogleLoginController;
use App\Http\Controllers\Auth\PasswordResetLinkController;
use App\Http\Controllers\BackupUploadController;
use App\Http\Controllers\BackupInfrastructureGuideController;
use App\Http\Controllers\BankReconciliationToolController;
use App\Http\Controllers\ContpaqiBackupDownloadController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\EquipmentDeliveryDocumentController;
use App\Http\Controllers\OrganizationChartController;
use App\Http\Controllers\PanelGeneralGuideController;
use App\Http\Controllers\SectionGuideController;
use App\Http\Controllers\SuaBackupDownloadController;
use App\Http\Controllers\TimeEntryController;
use App\Http\Controllers\TechnicalSupportReportController;
// Modelos
use App\Livewire\Administracion\Interns\GestionAuxiliares;
use App\Livewire\Administracion\PanelAdministracion;
// Componentes Locales (Clientes y Administración)
use App\Livewire\Administracion\Relationship\GestionRelacionesJerarquicas;
use App\Livewire\Administracion\Roles\GestionRoles;
use App\Livewire\Administracion\Users\GestionUsuarios;
use App\Livewire\Backups\BackupStorageManager;
use App\Livewire\Backups\SuaBackups;
use App\Livewire\Customer\DetalleCliente;
use App\Livewire\CustomerReport;
use App\Livewire\Profile\UpdateProfileInformationForm;
use App\Livewire\Support\EquipmentDeliveryNotes;
use App\Livewire\Support\QuestionsBot;
use App\Livewire\Support\ServerBackupReports;
use App\Livewire\Support\TicketChat;
use App\Livewire\TimeControl\Admin\AttendanceManagement;
use App\Livewire\TimeControl\Admin\InformeGeneralHoras;
// Componentes Remotos (Control de Horas Complejo)
use App\Livewire\TimeControl\Admin\OrganizationalProfiles;
use App\Livewire\TimeControl\AttendanceClock;
use App\Livewire\TimeControl\MyProductivity;
use App\Livewire\TimeControl\RegistroActividades;
use App\Mail\ReporteSemanal;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;

Route::get('/dashboard/pdf', [DashboardController::class, 'exportPdf'])->name('dashboard.pdf');
Route::post('/dashboard/pdf', [DashboardController::class, 'generatePdf'])->name('dashboard.pdf.generate');

Route::middleware(['auth', 'verified'])->group(function () {
    // Rutas del módulo checador (asistencia biométrica)
    Route::post('/control-horas/consultar', [TimeEntryController::class, 'consultarAsistencia'])->name('control-horas.consultar');
    Route::get('/control-horas/export/{format}', [TimeEntryController::class, 'exportarAsistencia'])->name('control-horas.export');
    Route::post('/control-horas/tarifas-generales', [TimeEntryController::class, 'guardarTarifasGenerales'])->name('control-horas.tarifas-generales');
    Route::post('/control-horas/ajuste-dia', [TimeEntryController::class, 'guardarAjusteDia'])->name('control-horas.ajuste-dia');
});

Route::get('/', function () {
    return auth()->check()
        ? redirect()->route('inicio')
        : redirect()->route('login');
})->name('home');

// Inicio de sesión con Google (solo si hay credenciales y dominios permitidos configurados)
Route::middleware(['guest', 'throttle:10,1'])->group(function () {
    Route::get('/auth/google', [GoogleLoginController::class, 'redirect'])->name('auth.google.redirect');
    Route::get('/auth/google/callback', [GoogleLoginController::class, 'callback'])->name('auth.google.callback');
});

Route::post('/forgot-password', [PasswordResetLinkController::class, 'store'])
    ->middleware(['guest', 'throttle:5,1'])
    ->name('password.email');

Route::get('/dashboard/client-activity-data', [DashboardController::class, 'getClientActivityData'])
    ->name('dashboard.client-activity-data');

Route::get('/time/activity-data', [DashboardController::class, 'getActivityData'])->name('time.activity-data');
Route::get('/time/client-data', [DashboardController::class, 'getClientData'])->name('time.client-data');

Route::middleware([
    'auth:sanctum',
    config('jetstream.auth_session'),
    'verified',
])->group(function () {

    // Mantiene vigente la sesión durante la jornada sin tocar el estado del
    // cronómetro. La fuente de verdad del tiempo permanece en la base de datos.
    Route::get('/session/keep-alive', function () {
        return response()
            ->json(['csrf_token' => csrf_token()])
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
    })->name('session.keep-alive');

    // Pantalla ligera posterior al login. El dashboard conserva su ruta y su
    // carga original para ejecutarse únicamente cuando el usuario lo solicita.
    Route::view('/inicio', 'inicio')->name('inicio');

    // Vista de becario: interruptor del menú de la cuenta para administradores (solo para ver; ver RoleViewReadOnly)
    Route::post('/vista-becario', [\App\Http\Controllers\RoleViewController::class, 'toggle'])->name('role-view.toggle');
    Route::get('/guias/{section}.pdf', SectionGuideController::class)
        ->whereIn('section', ['inicio', 'detalle-cliente', 'panel-control', 'supervision-horas', 'cronometro', 'productividad', 'productividad-detalle', 'chat-soporte', 'preguntas', 'managercontrol', 'managercontrol-detalle', 'managercontrol-asignar', 'reloj-checador', 'reloj-checador-datos', 'reloj-checador-admin', 'administracion', 'respaldos-sua'])
        ->name('section.guide');

    Route::get('/perfiles/{user}', UpdateProfileInformationForm::class)->name('profiles.show');

    // ==========================================
    // DASHBOARD
    // ==========================================
    // Guía en PDF del Panel General (uso del panel y configuración del programador de tareas).
    Route::get('/panel-general/guia.pdf', PanelGeneralGuideController::class)->name('dashboard.guide');

    Route::get('/dashboard/{customerId?}', function () {
        return view('dashboard');
    })->middleware('access.permission:general.dashboard.view')->name('dashboard');

    Route::get('/dashboard/{customerId}/report', CustomerReport::class)->name('dashboard.customer.report');

    // ==========================================
    // SECCIÓN ADMINISTRACIÓN (Seguridad Local Activa)
    // ==========================================

    // Index Administración
    Route::get('/administracion', PanelAdministracion::class)
        ->middleware('access.permission:administration.organization.manage')
        ->name('administracion.index');

    // Organigrama como apartado propio del menú (mismo componente que Administración, en modo organigrama)
    Route::get('/organigrama', PanelAdministracion::class)
        ->middleware('access.permission:administration.organization.manage')
        ->name('organigrama.index');

    // Organigrama en PDF (una hoja, solo nombres)
    Route::get('/organigrama/pdf', [\App\Http\Controllers\OrganizationChartController::class, 'pdf'])
        ->middleware('access.permission:administration.organization.manage')
        ->name('organigrama.pdf');

    // Organigrama - Solo Administrador
    Route::prefix('administracion/org-chart')
        ->middleware('access.permission:administration.organization.manage')
        ->name('administracion.org-chart.')
        ->group(function () {
            Route::get('/', [OrganizationChartController::class, 'index'])->name('index');
            Route::post('/relations', [OrganizationChartController::class, 'store'])->name('store');
            Route::delete('/relations/{relationId}', [OrganizationChartController::class, 'destroy'])->name('destroy');
        });

    // ==========================================
    // GESTIÓN DE USUARIOS
    // ==========================================

    // Lista de usuarios - Administrador y Coordinador
    Route::get('/administracion/users', GestionUsuarios::class)
        ->middleware('access.permission:administration.users.manage')
        ->name('administracion.section');

    // Crear y editar usuario: ya no son páginas aparte. Abren la ficha de usuario (un solo formulario) en Administración.
    Route::get('/administracion/users/create', function () {
        return redirect()->route('administracion.index', array_filter([
            'usuario' => 'nuevo',
            'rol' => request()->query('Intern') ? 'auxiliar' : null,
        ]));
    })->middleware('access.permission:administration.users.manage')
        ->name('administracion.create.users');

    Route::get('/administracion/users/{user}/edit', function (User $user) {
        return redirect()->route('administracion.index', ['usuario' => $user->id]);
    })->middleware('access.permission:administration.users.manage')
        ->name('administracion.edit.users');

    // ==========================================
    // GESTIÓN DE ROLES - Solo Administrador
    // ==========================================

    // Lista de roles
    Route::get('/administracion/roles', GestionRoles::class)
        ->middleware('access.permission:administration.roles.manage')
        ->name('administracion.role');

    // Crear rol
    Route::get('/administracion/create/roles', function () {
        return view('livewire.administracion.roles.create');
    })->middleware('access.permission:administration.roles.manage')
        ->name('administracion.role.create');

    // Editar rol
    Route::get('/administracion/roles/{role}/edit', function (Role $role) {
        return view('livewire.administracion.roles.edit', compact('role'));
    })->middleware('access.permission:administration.roles.manage')
        ->name('administracion.role.edit');

    // ==========================================
    // INTERNS, RELATIONSHIPS & PERMISSIONS
    // ==========================================

    // Interns - Administrador, Coordinador y Contador
    Route::get('/administracion/interns', GestionAuxiliares::class)
        ->middleware('access.permission:administration.assignments.manage')
        ->name('administracion.interns');

    // Relationships - Administrador, Coordinador y Contador
    Route::get('/administracion/relationships', GestionRelacionesJerarquicas::class)
        ->middleware('access.permission:administration.assignments.manage')
        ->name('administracion.relationships');

    // Permissions - Solo Administrador
    Route::get('/administracion/permissions', PanelAdministracion::class)
        ->middleware('access.permission:administration.permissions.manage')
        ->name('administracion.permissions');

    // ==========================================
    // SECCIÓN CLIENTES (Customers)
    // Alta, edición y eliminación de clientes se hacen desde Administración. El listado, "crear" y "editar"
    // ya no tienen pantalla propia: sus direcciones redirigen y se conservan los nombres de ruta.
    // ==========================================
    Route::redirect('/customers', '/dashboard')->name('customers.index');
    Route::get('/customers/{customer}/view', DetalleCliente::class)
        ->middleware('access.permission:customers.view')
        ->name('customers.view');

    Route::redirect('/customers/create', '/administracion')->name('customers.create');
    Route::redirect('/customers/{customer}/edit', '/administracion')->name('customers.edit');

    // ==========================================
    // TEST DE EMAIL INSTITUCIONAL
    // ==========================================
    Route::get('/test-email', function () {
        Mail::to('prueba@datamid.com.mx')->send(new ReporteSemanal);

        return 'Correo enviado con exito';
    })->middleware('access.permission:administration.organization.manage');

    // ==========================================
    // SECCIÓN MÓDULO CONTROL DE HORAS COMPLEJO
    // ==========================================

    // Operativo (Auxiliar / Coordinador / Contador / Administrador)
    Route::get('/time', \App\Livewire\TimeControl\ActivityHub::class)
        ->middleware('access.permission:activities.manage')
        ->name('time.index');

    Route::get('/time/dashboard', \App\Livewire\TimeControl\GeneralCharts::class)
        ->middleware('access.permission:time-control.productivity.view')
        ->name('time.dashboard');

    Route::get('/time/dashboard-data', [DashboardController::class, 'getDashboardData'])
        ->middleware('access.permission:time-control.productivity.view')
        ->name('time.dashboard-data');

    // La productividad ahora vive debajo del cronómetro; los administradores conservan esta página propia.
    Route::get('/time/reports', MyProductivity::class)
        ->middleware(['access.permission:time-control.productivity.view', \App\Http\Middleware\RedirectProductivityToActivityHub::class])
        ->name('time.reports');

    Route::get('/time/attendance', AttendanceClock::class)
        ->middleware('access.permission:time-control.clock.use')
        ->name('time.attendance');

    // Administración del módulo (Solo usuarios con permisos avanzados)
    Route::middleware('access.permission:time-control.supervision.view')->group(function () {
        Route::get('/time/admin', InformeGeneralHoras::class)->name('time.admin.dashboard');
        Route::get('/time/admin/profiles', OrganizationalProfiles::class)->name('time.admin.profiles');
        Route::get('/time/admin/attendance', AttendanceManagement::class)->name('time.admin.attendance');
    });

    // «Actividades en línea» es una pestaña del Cronómetro; la dirección anterior lleva a ella.
    Route::get('/time/admin/online', fn () => redirect()->route('time.admin.dashboard', ['section' => 'online']))
        ->middleware('access.permission:time-control.supervision.view')
        ->name('time.admin.online');

    // Pruebas: lectura (solo lectura) del legacy ManagerControl. Solo Administrador (403 al resto).
    Route::prefix('pruebas/managercontrol')
        ->middleware('can:view-legacy-managercontrol')
        ->name('testing.managercontrol.')
        ->group(function () {
            Route::get('/', \App\Livewire\Testing\ManagerControlHours::class)->name('index');
            Route::get('/reporte.pdf', \App\Http\Controllers\Testing\ManagerControlPdfController::class)->name('pdf');
        });

    // Prueba becarios: cada usuario ve SOLO sus actividades de ManagerControl (nombre con >70 % de coincidencia).
    Route::prefix('prueba-becarios')
        ->middleware('can:view-legacy-own-hours')
        ->name('testing.own-hours.')
        ->group(function () {
            Route::get('/', \App\Livewire\Testing\ManagerControlOwnHours::class)->name('index');
            Route::get('/reporte.pdf', \App\Http\Controllers\Testing\ManagerControlOwnPdfController::class)->name('pdf');
        });

    // Documentos › Respaldos de SUA: lectura de la carpeta de SUA del servidor (una carpeta por equipo), mismo permiso que
    // Gestión de Respaldos.
    Route::prefix('documentos/respaldos-sua')
        ->middleware('can:access-system-backups')
        ->name('sua-backups.')
        ->group(function () {
            Route::get('/', SuaBackups::class)->name('index');
            Route::get('/descargar/{token}', SuaBackupDownloadController::class)
                ->where('token', '[A-Za-z0-9_-]+')
                ->name('download');
        });

    // Respaldos privados por sede y cliente (todos excepto Becarios).
    Route::prefix('actividades/respaldos')
        ->middleware('can:access-system-backups')
        ->name('activity-backups.')
        ->group(function () {
            Route::get('/', BackupStorageManager::class)->name('index');
            Route::get('/guia-configuracion.pdf', BackupInfrastructureGuideController::class)->name('infrastructure-guide');
            Route::get('/servidor/{kind}/{token}', ContpaqiBackupDownloadController::class)
                ->whereIn('kind', ['database', 'archive'])
                ->where('token', '[A-Za-z0-9_-]+')
                ->name('server.download');
            Route::get('/ejemplo', [BackupUploadController::class, 'example'])->name('example');
            Route::post('/uploads', [BackupUploadController::class, 'initialize'])->name('uploads.initialize');
            Route::get('/uploads/{upload}/status', [BackupUploadController::class, 'status'])->name('uploads.status');
            Route::post('/uploads/{upload}/chunks/{index}', [BackupUploadController::class, 'storeChunk'])
                ->whereNumber('index')->middleware('throttle:600,1')->name('uploads.chunks.store');
            Route::post('/uploads/{upload}/complete', [BackupUploadController::class, 'complete'])->name('uploads.complete');
            Route::delete('/uploads/{upload}', [BackupUploadController::class, 'cancel'])->name('uploads.cancel');
            Route::get('/files/{upload}/download', [BackupUploadController::class, 'download'])->name('download');
            Route::get('/files/{upload}/{index}/download', [BackupUploadController::class, 'downloadFile'])
                ->whereNumber('index')->name('files.download');
        });

    // ==========================================
    // CONCILIACION BANCARIA (todos los usuarios autenticados)
    // ==========================================
    Route::prefix('conciliacion-bancaria')
        ->middleware('access.permission:information.bank-reconciliation.{tool}.view')
        ->name('bank-reconciliation.')->group(function () {
        Route::get('/{tool}', [BankReconciliationToolController::class, 'show'])
            ->whereIn('tool', ['ocr', 'bancaria'])
            ->name('show');
        Route::get('/{tool}/contenido', [BankReconciliationToolController::class, 'content'])
            ->whereIn('tool', ['ocr', 'bancaria'])
            ->name('content');
    });

    // ==========================================
    // AUDITORIA - CONFIRMACIONES DE SALDOS (todos los usuarios autenticados)
    // ==========================================
    Route::prefix('confirmaciones')
        ->middleware('access.permission:information.confirmations.view')
        ->name('confirmaciones.')->group(function () {
        Route::get('/{tool}', [AuditoriaConfirmacionesController::class, 'show'])
            ->whereIn('tool', ['confirmaciones'])
            ->name('show');
        Route::get('/{tool}/contenido', [AuditoriaConfirmacionesController::class, 'content'])
            ->whereIn('tool', ['confirmaciones'])
            ->name('content');
    });

    // ==========================================
    // SOPORTE (Disponible para todos los usuarios autenticados)
    // ==========================================
    Route::prefix('soporte')->name('soporte.')->group(function () {
        Route::get('/ticket', TicketChat::class)
            ->middleware('access.permission:support.chat.view')
            ->name('ticket');
        Route::get('/preguntas', QuestionsBot::class)
            ->middleware('access.permission:support.questions.view')
            ->name('preguntas');
        Route::middleware('can:manage-delivery-notes')->group(function () {
            Route::get('/hoja-entrega', EquipmentDeliveryNotes::class)->name('hoja-entrega');
            Route::get('/hoja-entrega/{report}/pdf', [EquipmentDeliveryDocumentController::class, 'pdf'])
                ->name('hoja-entrega.pdf');
            Route::get('/hoja-entrega/{report}/foto', [EquipmentDeliveryDocumentController::class, 'photo'])
                ->name('hoja-entrega.photo');
        });
        Route::get('/reportes-respaldos', ServerBackupReports::class)
            ->middleware('can:manage-backup-reports')
            ->name('reportes-respaldos');
        Route::middleware('can:view-support-reports')->group(function () {
            Route::get('/reportes-tecnicos', [TechnicalSupportReportController::class, 'index'])
                ->name('reportes-tecnicos');
            Route::get('/reportes-tecnicos/historial', [TechnicalSupportReportController::class, 'history'])
                ->name('reportes-tecnicos.history');
            Route::get('/reportes-tecnicos/historial-movimientos', [TechnicalSupportReportController::class, 'movementHistory'])
                ->name('reportes-tecnicos.movements');
            Route::post('/reportes-tecnicos', [TechnicalSupportReportController::class, 'store'])
                ->name('reportes-tecnicos.store');
            Route::post('/reportes-tecnicos/descargar-seleccion', [TechnicalSupportReportController::class, 'downloadSelection'])
                ->name('reportes-tecnicos.download-selection');
            Route::get('/reportes-tecnicos/{report:folio}.pdf', [TechnicalSupportReportController::class, 'pdf'])
                ->withTrashed()
                ->name('reportes-tecnicos.pdf');
            Route::post('/reportes-tecnicos/{report:folio}/restaurar', [TechnicalSupportReportController::class, 'restore'])
                ->withTrashed()
                ->name('reportes-tecnicos.restore');
            Route::delete('/reportes-tecnicos/{report:folio}/definitivo', [TechnicalSupportReportController::class, 'purge'])
                ->withTrashed()
                ->name('reportes-tecnicos.purge');
            Route::delete('/reportes-tecnicos/{report:folio}', [TechnicalSupportReportController::class, 'destroy'])
                ->name('reportes-tecnicos.destroy');
        });
    });
});
