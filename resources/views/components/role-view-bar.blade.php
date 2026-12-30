{{-- Vista de becario: mientras un administrador la tiene encendida, una barra fija abajo al centro dice que está viendo
     el CRM como becario, que es solo para ver, y lleva el botón para volver a la vista de administrador. Si algo intentó
     guardarse (o la vista no se pudo abrir), arriba sale el aviso de «No se guardó» (nunca se queda callado). --}}
@php
    $roleView = app(\App\Services\RoleView\RoleView::class);
    $blockedFlash = session('role_view_blocked');
@endphp
@if (auth()->check() && ($roleView->active() || $blockedFlash))
    <style>
        [data-role-view-bar] { position: fixed; left: 50%; bottom: 20px; z-index: 300050; transform: translateX(-50%); max-width: calc(100vw - 40px); }
        [data-role-view-bar] .imp-bar { display: flex; align-items: center; gap: 20px; padding: 15px 15px 15px 20px; border-radius: 18px; background: #000; color: #fff; box-shadow: 0 18px 55px rgba(0, 0, 0, .30); font-size: 15px; }
        [data-role-view-bar] .imp-bar-text { min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        [data-role-view-bar] .imp-bar-text b { font-weight: 600; }
        [data-role-view-bar] .imp-bar-back { flex-shrink: 0; height: 40px; padding: 0 20px; border-radius: 12px; background: #fff; color: #000; font-weight: 600; white-space: nowrap; transition: background-color .15s; }
        [data-role-view-bar] .imp-bar-back:is(:hover, :focus-visible) { background: #e4e4e7; }
        html.module-dark-theme [data-role-view-bar] .imp-bar { background: #fff; color: #000; }
        html.module-dark-theme [data-role-view-bar] .imp-bar-back { background: #000; color: #fff; }
        html.module-dark-theme [data-role-view-bar] .imp-bar-back:is(:hover, :focus-visible) { background: #27272a; }
        [data-role-view-toast] { position: fixed; inset-inline: 0; top: 40px; z-index: 300100; display: flex; justify-content: center; padding: 0 20px; pointer-events: none; }
        [data-role-view-toast] section { width: 100%; max-width: 620px; padding: 20px; border: 1px solid var(--panel-danger, #dc2626); border-radius: 12px; background: var(--panel-danger-soft, #fef2f2); box-shadow: 0 18px 55px rgba(0, 0, 0, .30); }
        [data-role-view-toast] .imp-toast-title { display: flex; align-items: center; gap: 20px; line-height: 1; color: var(--panel-danger, #dc2626); }
        [data-role-view-toast] .imp-toast-text { margin-top: 20px; line-height: 25px; color: var(--panel-text, #000); }
    </style>

    <div data-role-view-toast data-panel
         x-data="{ text: @js($blockedFlash), timer: null, show(message) { this.text = message; clearTimeout(this.timer); this.timer = setTimeout(() => this.text = null, 6000); } }"
         x-init="text && show(text)"
         x-on:role-view-blocked.window="show($event.detail.message || @js(\App\Http\Middleware\RoleViewReadOnly::MESSAGE))"
         x-show="text" x-cloak x-transition.opacity.duration.200ms role="alert" aria-live="assertive">
        <section class="app-zoom-overlay">
            <p class="imp-toast-title">
                <svg class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 8v5m0 3.5h.01M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z"/></svg>
                No se guardó
            </p>
            <p class="imp-toast-text" x-text="text" data-testid="role-view-blocked-message"></p>
        </section>
    </div>

    @if ($roleView->active())
        <div data-role-view-bar class="app-zoom-overlay" role="status" aria-label="Modo becario">
            <form method="POST" action="{{ route('role-view.toggle') }}" class="imp-bar">
                @csrf
                <svg class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M4.26 10.15A50.6 50.6 0 0 0 1.75 9.5 59.9 59.9 0 0 1 12 3.5a59.9 59.9 0 0 1 10.25 6 50.6 50.6 0 0 0-2.5.65m-15.49 0a50.6 50.6 0 0 1 7.74 3.42 50.6 50.6 0 0 1 7.75-3.42m-15.49 0v5.1a2.25 2.25 0 0 0 1.35 2.06 50 50 0 0 0 6.39 2.49 50 50 0 0 0 6.39-2.49 2.25 2.25 0 0 0 1.36-2.06v-5.1"/></svg>
                <span class="imp-bar-text">Estás en <b>modo becario</b> · solo para ver</span>
                <button type="submit" class="imp-bar-back focus:outline-none focus:ring-0">Volver a administrador</button>
            </form>
        </div>
    @endif
@endif
