<?php

namespace App\Http\Controllers;

use App\Services\Authorization\PermissionAccessService;
use App\Services\Support\SupportGuidePdfService;
use Symfony\Component\HttpFoundation\Response;

class SectionGuideController extends Controller
{
    public function __invoke(string $section, SupportGuidePdfService $guide, PermissionAccessService $permissions): Response
    {
        $categories = [
            'inicio' => 'inicio',
            'detalle-cliente' => 'detalle_cliente',
            'panel-control' => 'panel_control_horas',
            'supervision-horas' => 'supervision_horas',
            'cronometro' => 'cronometro',
            'productividad' => 'productividad',
            'productividad-detalle' => 'productividad_detalle',
            'chat-soporte' => 'chat_soporte',
            'preguntas' => 'preguntas',
            'managercontrol' => 'managercontrol',
            'managercontrol-detalle' => 'managercontrol_detalle',
            'managercontrol-asignar' => 'managercontrol_asignar',
            'reloj-checador' => 'reloj_checador',
            'reloj-checador-datos' => 'reloj_checador_datos',
            'reloj-checador-admin' => 'reloj_checador_admin',
            'administracion' => 'administracion',
            'respaldos-sua' => 'respaldos_sua',
        ];

        abort_unless(isset($categories[$section]), 404);

        if ($section === 'panel-control') {
            abort_unless($permissions->allows(auth()->user(), 'time-control.productivity.view'), 403);
        } elseif (in_array($section, ['managercontrol', 'managercontrol-detalle'], true)) {
            abort_unless(\Illuminate\Support\Facades\Gate::any(['view-legacy-managercontrol', 'view-legacy-own-hours']), 403);
        } elseif ($section === 'managercontrol-asignar') {
            abort_unless(\Illuminate\Support\Facades\Gate::allows('view-legacy-managercontrol'), 403);
        } elseif (in_array($section, ['reloj-checador', 'reloj-checador-datos'], true)) {
            abort_unless(\Illuminate\Support\Facades\Gate::allows('operate-time-tracking'), 403);
        } elseif (in_array($section, ['supervision-horas', 'reloj-checador-admin'], true)) {
            abort_unless($permissions->allows(auth()->user(), 'time-control.supervision.view'), 403);
        } elseif ($section === 'respaldos-sua') {
            abort_unless(\Illuminate\Support\Facades\Gate::allows('access-system-backups'), 403);
        } elseif ($section === 'administracion') {
            abort_unless($permissions->allows(auth()->user(), 'administration.organization.manage'), 403);
        }

        $pdf = $guide->generate($categories[$section]);
        abort_if($pdf === null, 404);

        return response($pdf['content'], 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$pdf['filename'].'"',
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
