<?php

namespace App\Http\Controllers;

use App\Services\RoleView\RoleView;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** El interruptor «Vista de becario» del menú de la cuenta: lo enciende o lo apaga y lleva a Inicio. */
class RoleViewController extends Controller
{
    public function toggle(Request $request, RoleView $roleView): RedirectResponse
    {
        abort_unless($roleView->canToggle($request->user()), 403);

        if ($roleView->active()) {
            $roleView->disable($request);

            return redirect()->route('inicio');
        }

        if (! $roleView->enable($request)) {
            return back()->with('role_view_blocked', 'No se pudo abrir el modo becario: no hay un rol «Becario» en Administración › Roles.');
        }

        return redirect()->route('inicio');
    }
}
