<?php

namespace App\Services\RoleView;

use App\Models\Role;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * «Vista de becario»: un interruptor en el menú de la cuenta con el que un administrador ve el CRM como lo ve un
 * becario (menús, permisos y pantallas) sin cambiar de cuenta. Sigue siendo él mismo y su rol en la base de datos no
 * cambia: solo en memoria, durante cada petición, su cuenta lleva el rol Becario. Mientras dura es solo para ver
 * (RoleViewReadOnly deshace lo que se intente guardar).
 */
class RoleView
{
    /** Guarda el id del administrador que encendió la vista, para que nadie más la herede. */
    public const SESSION = 'role_view.intern_for';

    public function active(): bool
    {
        return session()->has(self::SESSION);
    }

    /** Solo un administrador de verdad (o él mismo, ya en la vista de becario) ve el interruptor. */
    public function canToggle(?User $user): bool
    {
        if (! $user instanceof User) {
            return false;
        }

        return $this->active() ? (int) session(self::SESSION) === (int) $user->id : $user->isAdmin();
    }

    /** El rol que se muestra: Becario (o, si se le cambió el nombre, el primer rol con el perfil de auxiliar). */
    public function internRole(): ?Role
    {
        return Role::query()->where('role', 'Becario')->first()
            ?? Role::query()->where('permission_profile', Role::PROFILE_AUXILIARY)->orderBy('id')->first();
    }

    public function enable(Request $request): bool
    {
        $user = $request->user();
        $role = $this->internRole();

        if (! $user instanceof User || ! $user->isAdmin() || ! $role) {
            return false;
        }

        $request->session()->put(self::SESSION, $user->id);
        $this->apply($user);

        return true;
    }

    public function disable(Request $request): void
    {
        $request->session()->forget(self::SESSION);
    }

    /**
     * Pone el rol Becario en la cuenta solo en memoria: role_id queda como «original», así que aunque algo guarde a la
     * persona, su rol real nunca se escribe. Sin sus excepciones individuales: ve exactamente lo de un becario.
     */
    public function apply(User $user): void
    {
        if ($user->previewingRole || ! $this->active() || (int) session(self::SESSION) !== (int) $user->id) {
            return;
        }

        $role = $this->internRole();
        if (! $role) {
            return;
        }

        $user->setAttribute('role_id', $role->id);
        $user->syncOriginalAttribute('role_id');
        $user->setRelation('role', $role);
        $user->previewingRole = true;
    }
}
