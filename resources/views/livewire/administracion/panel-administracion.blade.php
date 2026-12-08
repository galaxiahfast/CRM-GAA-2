@php
    $role = auth()->user()->role->role;
    $roleId = (int) auth()->user()->role_id;
    $permissionAccess = app(\App\Services\Authorization\PermissionAccessService::class);
    $canManageOrganization = $permissionAccess->allows(auth()->user(), 'administration.organization.manage');
    $canManageUsers = $permissionAccess->allows(auth()->user(), 'administration.users.manage');
    $canManageRoles = $permissionAccess->allows(auth()->user(), 'administration.roles.manage');
    $canManagePermissions = $permissionAccess->allows(auth()->user(), 'administration.permissions.manage');
    $canManageAssignments = $permissionAccess->allows(auth()->user(), 'administration.assignments.manage');

    $missingLabels = [
        'superior' => 'Sin jefe',
        'job_position' => 'Sin puesto',
        'physical_area' => 'Sin área',
    ];

    // Asegurar que $orgChartStats y $orgChartTree nunca sean null
    $orgChartStats = $orgChartStats ?? ['in_tree' => 0, 'relations' => 0, 'total_users' => 0, 'cycles_detected' => 0];
    $orgChartTree = $orgChartTree ?? [];

    // El árbol es la parte más pesada de la respuesta. Mientras se trabaja en
    // la ficha de una persona el navegador conserva el que ya tiene y Livewire
    // recibe únicamente el panel lateral. Al guardar o borrar cambia el sello
    // y el árbol se reemplaza completo.
    $livewireMethod = data_get(request()->input('components.0.calls.0'), 'method');
    $skipOrgTreeMarkup = request()->hasHeader('X-Livewire')
        && ! in_array($livewireMethod, ['saveSelectedUser', 'deleteSelectedUser'], true)
        && (($selectedUserDetails ?? null) !== null
            || ($isEditingUser ?? false)
            || in_array($livewireMethod, [
                'openUserManagement', 'selectUser', 'beginEditingUser', 'pickUserForAction',
                'cancelEditingUser', 'closeUserDetails', 'restoreUserRolePermissions',
                'selectAllUserPermissions', 'clearUserPermissions', 'toggleSuperior',
                'suggestUserPassword', 'updatedUserFormRoleId', 'updatedUserFormJobPositionId',
                'updatedUserFormSuperiorIds', 'updatedUserFormSubordinateIds',
            ], true));
    $orgTreeFrameKey = sha1(($orgChartSignature ?? '').'|'.(string) ($selectedPhysicalAreaId ?? 'all'));

@endphp

<div
    x-data="{
        administrationView: 'directory',
        viewScale: 100,
        scaledContentHeight: null,
        scaleObserver: null,
        init() {
            this.$nextTick(() => window.dispatchEvent(new CustomEvent('organization-chart-shown')));
            this.$nextTick(() => {
                if (! this.$refs.scaledMain) return;
                this.scaleObserver = new ResizeObserver(() => this.syncScaledContentHeight());
                this.scaleObserver.observe(this.$refs.scaledMain);
                this.syncScaledContentHeight();
            });
        },
        destroy() {
            this.scaleObserver?.disconnect();
        },
        syncScaledContentHeight() {
            this.$nextTick(() => {
                if (this.$refs.scaledMain) {
                    this.scaledContentHeight = Math.ceil(this.$refs.scaledMain.offsetHeight * (this.viewScale / 100));
                }
            });
        },
        zoomOut() {
            this.viewScale = Math.max(70, this.viewScale - 5);
            this.syncScaledContentHeight();
        },
        zoomIn() {
            this.viewScale = Math.min(100, this.viewScale + 5);
            this.syncScaledContentHeight();
        },
        selectAdministrationView(view) {
            this.administrationView = view;
            if (view === 'organization') {
                this.$nextTick(() => window.dispatchEvent(new CustomEvent('organization-chart-shown')));
            }
        },
    }"
    data-panel
    data-home
    @if ($fichaOnly) data-org-ficha-host @endif
    class="administration-monochrome {{ $fichaOnly ? 'app-zoom-overlay' : 'relative min-h-[calc(var(--app-dvh)-123px)] w-full min-w-0 overflow-hidden bg-white' }} text-[15px] text-zinc-700"
>
    {{-- Los estilos van a la cabecera de la página (una sola vez): dentro del componente se enviaban completos en cada actualización de Livewire. --}}
    @push('styles')
        <x-panel-styles />
        <x-home-styles />
        <x-administration-modal-styles />
        @unless ($orgChartPage)
            @include('livewire.time-control.admin.partials.dash-styles')
            @include('livewire.time-control.admin.partials.table-actions-styles')
            <style>
                /* Administración: el diseño de las demás pantallas. Las reglas antiguas del panel fijan todo en 15px; aquí
                   los títulos recuperan su tamaño. */
                [data-admin-directory] { --administration-field-border: var(--panel-border); }
                .administration-monochrome [data-admin-directory] h1.dash-title { font-size: 30px !important; }
                .administration-monochrome [data-admin-directory] h2.dash-h2 { font-size: 18px !important; }
                /* Apartados a la derecha (como «En línea ahora» de Inicio) cuando hay espacio; si no, la lista desplegable de arriba */
                [data-admin-directory] { container: adm-root / inline-size; }
                [data-admin-directory] .adm-layout { display: grid; grid-template-columns: minmax(0, 1fr); align-items: start; gap: 50px; }
                [data-admin-directory] .adm-side { display: none; min-width: 0; flex-direction: column; }
                /* Mismo corte que Inicio (pantallas de 1280px o más, columna de 400px): así las tarjetas tienen el mismo ancho en las dos páginas */
                @media (min-width: 1280px) {
                    [data-admin-directory] .adm-layout { grid-template-columns: minmax(0, 1fr) 400px; }
                    [data-admin-directory] .adm-side { display: flex; }
                    [data-admin-directory] .adm-sections { display: none; }
                }
                @media (max-width: 767px) { [data-admin-directory] .dash-head.dash-head-wrap { align-items: stretch; } }
                [data-admin-directory] .dash-head.adm-side-head { display: flex; flex-direction: column; align-items: flex-start; gap: 20px; }
                [data-admin-directory] .dash-head.adm-side-head > .dash-meta { margin-top: 0; }
                /* El total y Agregar van a la derecha del título sin agrandar el encabezado (como en Panel General); si no caben junto a la descripción, bajan a su propia fila y la descripción nunca se corta */
                [data-admin-directory] .adm-layout > section { container: adm-main / inline-size; }
                [data-admin-directory] .adm-layout > section > .dash-head p.dash-muted { white-space: normal; }
                @container adm-main (min-width: 620px) {
                    [data-admin-directory] .adm-layout > section > .dash-head { display: grid; grid-template-columns: minmax(0, 1fr) auto; align-items: end; column-gap: 20px; }
                    [data-admin-directory] .adm-layout > section > .dash-head > .dash-meta { margin-top: -50px; }
                }
                @container adm-main (min-width: 520px) and (max-width: 619.98px) {
                    [data-admin-directory] .adm-layout > section > .dash-head { display: flex; flex-direction: column; align-items: stretch; gap: 20px; }
                    [data-admin-directory] .adm-layout > section > .dash-head > .dash-meta { margin-top: 0; justify-content: flex-end; }
                }
                [data-admin-directory] .adm-tools .adm-search { flex: 1 1 180px; min-width: 0; }
                /* El filtro mide lo mismo que una tarjeta y se separa 20px, como las tarjetas de abajo */
                [data-admin-directory] .adm-tools { gap: 20px; }
                [data-admin-directory] .adm-filter { position: relative; flex: none; width: calc((100% - (var(--cols, 4) - 1) * 20px) / var(--cols, 4)); }
                [data-admin-directory] .adm-filter-btn { display: flex; width: 100%; align-items: center; gap: 15px; }
                /* Filtro activo y buscador enfocado: cambian de color, nunca el borde a negro */
                [data-admin-directory] .adm-filter-btn.is-filtered { background: var(--panel-hover); }
                [data-admin-directory] .dash-field:is(:hover, :focus):not(#_) { border-color: var(--panel-border) !important; }
                [data-admin-directory] .dash-field:focus:not(#_) { background: var(--panel-hover) !important; }
                [data-admin-directory] .adm-filter-menu { left: 0; right: auto; width: 100%; }
                @media (max-width: 639px) { [data-admin-directory] .adm-filter { width: 100%; } }
                [data-admin-directory] .adm-side-list { display: flex; flex-direction: column; overflow: hidden; border: 1px solid var(--panel-border); border-radius: 18px; background: var(--panel-surface); }
                [data-admin-directory] .adm-side-row { display: flex; width: 100%; min-width: 0; align-items: center; gap: 15px; padding: 20px; text-align: left; color: var(--panel-text); transition: background-color 150ms ease; animation: adm-side-drop 450ms cubic-bezier(.16, 1, .3, 1) both; animation-delay: calc(var(--i, 0) * 60ms); }
                [data-admin-directory] .adm-side-row:hover, [data-admin-directory] .adm-side-row.is-on { background: var(--panel-hover); }
                [data-admin-directory] .adm-side-icon { display: grid; height: 50px; width: 50px; flex: none; place-items: center; border: 1px solid var(--panel-border); border-radius: 9999px; background: var(--panel-surface); color: var(--panel-text); transition: background-color 200ms ease, color 200ms ease, border-color 200ms ease; }
                /* El círculo de cada apartado también tiene el brillo que recorre la vuelta, desfasado fila por fila; orillas y punta suavizadas para que gire liso */
                [data-admin-directory] .adm-side-icon { position: relative; }
                [data-admin-directory] .adm-side-icon::after { content: ''; position: absolute; inset: -1px; border-radius: 9999px; background: conic-gradient(from 0deg, transparent 0 60%, rgba(0, 0, 0, .5) 96%, transparent 100%); -webkit-mask: radial-gradient(farthest-side, transparent calc(100% - 2.5px), #000 calc(100% - 1.5px), #000 calc(100% - .75px), transparent 100%); mask: radial-gradient(farthest-side, transparent calc(100% - 2.5px), #000 calc(100% - 1.5px), #000 calc(100% - .75px), transparent 100%); will-change: rotate; animation: adm-ring-sweep 2.8s linear infinite; animation-delay: calc(var(--i, 0) * -350ms); pointer-events: none; }
                html.module-dark-theme [data-admin-directory] .adm-side-icon::after, [data-admin-directory] .adm-side-row.is-on .adm-side-icon::after { background: conic-gradient(from 0deg, transparent 0 60%, rgba(255, 255, 255, .6) 96%, transparent 100%); }
                html.module-dark-theme [data-admin-directory] .adm-side-row.is-on .adm-side-icon::after { background: conic-gradient(from 0deg, transparent 0 60%, rgba(0, 0, 0, .5) 96%, transparent 100%); }
                [data-admin-directory] .adm-side-row.is-on .adm-side-icon { border-color: var(--panel-text); background: var(--panel-text); color: var(--panel-surface); }
                [data-admin-directory] .adm-side-text { display: flex; min-width: 0; flex: 1 1 auto; flex-direction: column; gap: 15px; }
                [data-admin-directory] .adm-side-name { font-weight: 600; line-height: 15px; }
                [data-admin-directory] .adm-side-meta { line-height: 20px; color: var(--dash-muted); }
                [data-admin-directory] .adm-side-meta + .adm-side-meta { margin-top: -5px; line-height: 15px; }
                [data-admin-directory] .adm-side-clip { overflow: hidden; white-space: nowrap; text-overflow: ellipsis; }
                /* Nombre, descripción y total del apartado: 20px visibles entre renglones */
                @supports (text-box: trim-both cap alphabetic) {
                    [data-admin-directory] .adm-side-text:not(#_) { gap: 20px; }
                    [data-admin-directory] :is(.adm-side-name, .adm-side-meta):not(#_):not(#_) { margin-top: 0; line-height: calc(.7em + 20px); text-box: trim-both cap alphabetic; }
                    [data-admin-directory] .adm-side-clip:not(#_) { overflow: clip; overflow-clip-margin: 6px; }
                }
                @keyframes adm-side-drop { from { opacity: 0; transform: translateY(-8px); } to { opacity: 1; transform: none; } }
                @media (prefers-reduced-motion: reduce) { [data-admin-directory] .adm-side-row { animation: none; } }
                /* Selector de sección */
                [data-admin-directory] .adm-hero-actions { display: flex; flex-wrap: wrap; align-items: center; gap: 15px; }
                @media (max-width: 639px) { [data-admin-directory] .adm-hero-actions { width: 100%; flex-direction: column; align-items: stretch; } [data-admin-directory] .adm-hero-actions .adm-add { justify-content: center; } }
                [data-admin-directory] .adm-sections { position: relative; flex-shrink: 0; }
                [data-admin-directory] .adm-section-btn { display: flex; width: 260px; align-items: center; justify-content: space-between; gap: 15px; }
                [data-admin-directory] .adm-section-menu { width: 260px; max-height: min(420px, 60vh); overflow-y: auto; }
                @media (max-width: 639px) { [data-admin-directory] .adm-sections, [data-admin-directory] .adm-section-btn, [data-admin-directory] .adm-section-menu { width: 100%; } }
                /* Las tablas se ajustan al ancho: sin desplazamiento lateral; al angostarse se ocultan columnas */
                /* Tarjetas de la sección: columnas de 240px como mínimo, como en Panel General */
                [data-admin-directory] .adm-cards-box { container-type: inline-size; }
                [data-admin-directory] .adm-cards { display: grid; grid-template-columns: repeat(var(--cols, 4), minmax(0, 1fr)); gap: 20px; margin: 0; padding: 0; list-style: none; }
                [data-admin-directory] .adm-card { display: flex; min-width: 0; flex-direction: column; padding: 20px; border: 1px solid var(--panel-border); border-radius: 18px; background: var(--panel-surface); color: var(--panel-text); line-height: 15px; cursor: pointer; animation: adm-side-drop 450ms cubic-bezier(.16, 1, .3, 1) both; animation-delay: calc(var(--d, 0) * 1ms); transition: background-color 150ms ease; }
                [data-admin-directory] .adm-card:hover { background: var(--panel-hover); }
                /* Aro de 90px con la foto, las iniciales o el conteo, y debajo el dato que se recorre con las flechas */
                /* Mismo alto y ancho que las tarjetas de Inicio: columnas de 220px como mínimo y 353px de alto; el aro queda centrado en el espacio de arriba */
                [data-admin-directory] .adm-card { min-height: 353.5px; }
                [data-admin-directory] .adm-visual { position: relative; display: flex; min-width: 0; flex: 1 1 auto; flex-direction: column; align-items: center; justify-content: center; gap: 20px; padding: 0; }
                [data-admin-directory] .adm-ring { position: relative; display: grid; height: 90px; width: 90px; flex: none; place-items: center; border-radius: 9999px; }
                [data-admin-directory] .adm-ring svg { position: absolute; inset: 0; height: 100%; width: 100%; rotate: -90deg; }
                [data-admin-directory] .adm-ring circle { fill: none; stroke-width: 5; }
                [data-admin-directory] .adm-ring-track { stroke: #e5e7eb; }
                html.module-dark-theme [data-admin-directory] .adm-ring-track { stroke: #3f3f46; }
                [data-admin-directory] .adm-ring-fill { stroke-linecap: round; stroke-dasharray: 289; stroke-dashoffset: 289; }
                [data-admin-directory] .adm-ring-photo { height: 66px; width: 66px; border-radius: 9999px; object-fit: cover; transition: scale 200ms ease; }
                [data-admin-directory] .adm-card:hover .adm-ring-photo { scale: 1.06; }
                [data-admin-directory] .adm-ring-text { font-weight: 600; }
                /* Siempre, un brillo suave recorre la vuelta (como en Panel General); en cero además el número respira */
                [data-admin-directory] .adm-ring::after { content: ''; position: absolute; inset: 1.35px; border-radius: 9999px; background: conic-gradient(from 0deg, transparent 0 70%, rgba(0, 0, 0, .14) 100%); -webkit-mask: radial-gradient(farthest-side, transparent calc(100% - 4.5px), #000 calc(100% - 4.5px)); mask: radial-gradient(farthest-side, transparent calc(100% - 4.5px), #000 calc(100% - 4.5px)); animation: adm-ring-sweep 2.8s linear infinite; pointer-events: none; }
                [data-admin-directory] .adm-ring.is-zero .adm-ring-text { animation: adm-zero-breathe 2.8s ease-in-out infinite; }
                @keyframes adm-zero-breathe { 0%, 100% { opacity: 1; } 50% { opacity: .55; } }
                html.module-dark-theme [data-admin-directory] .adm-ring::after { background: conic-gradient(from 0deg, transparent 0 70%, rgba(255, 255, 255, .22) 100%); }
                @keyframes adm-ring-sweep { to { rotate: 360deg; } }
                [data-admin-directory] .adm-slide { max-width: 100%; }
                [data-admin-directory] .adm-arrow { position: absolute; top: calc(50% - 17.5px); display: flex; padding: 10px; translate: 0 -50%; border-radius: 10px; color: var(--dash-muted); transition: color 150ms ease; }
                [data-admin-directory] .adm-arrow:hover { color: var(--panel-text); }
                [data-admin-directory] .adm-arrow.is-prev { left: -10px; }
                [data-admin-directory] .adm-arrow.is-next { right: -10px; }
                [data-admin-directory] .adm-card-text { display: flex; min-width: 0; flex-direction: column; gap: 20px; margin-top: 20px; }
                [data-admin-directory] .adm-name { font-weight: 600; }
                [data-admin-directory] .adm-clip { display: block; min-width: 0; overflow: clip; overflow-clip-margin: 6px; text-overflow: ellipsis; white-space: nowrap; }
                [data-admin-directory] .adm-sub { color: var(--dash-muted); }
                /* Al pie: eliminar a la izquierda y el enlace verde a la derecha */
                [data-admin-directory] .adm-card-foot { display: flex; height: 15px; align-items: center; justify-content: flex-end; margin-top: 20px; }
                [data-admin-directory] .adm-open { margin: -10px; padding: 10px; border-radius: 10px; font-weight: 500; line-height: 15px; color: #15803d; white-space: nowrap; transition: opacity 150ms ease; }
                html.module-dark-theme [data-admin-directory] .adm-open { color: #4ade80; }
                [data-admin-directory] .adm-open:hover { opacity: .7; }
                [data-admin-directory] .adm-add { display: inline-flex; align-items: center; gap: 15px; }
                [data-admin-directory] .adm-count { cursor: default; }
                @media (max-width: 639px) { [data-admin-directory] .dash-meta { width: 100%; } [data-admin-directory] .dash-meta .dash-chip { width: 100%; justify-content: center; } }
                [data-admin-directory] .adm-empty { margin: 0; padding: 50px 20px; border: 1px dashed var(--panel-border); border-radius: 18px; text-align: center; color: var(--dash-muted); }
                @media (prefers-reduced-motion: reduce) { [data-admin-directory] :is(.adm-card, .adm-ring-fill, .adm-ring-text), [data-admin-directory] .adm-ring::after, [data-admin-directory] .adm-side-icon::after { animation: none; } }
                /* ===== Ventanas de Administración: panel lateral como la ficha de usuario ===== */
                body:has([data-admin-directory]) [data-administration-modal]:not([data-administration-modal="user-details"]) { justify-content: flex-end !important; align-items: stretch !important; padding: 0 !important; background: rgba(33, 33, 33, .25) !important; backdrop-filter: none !important; zoom: calc(1 / var(--app-zoom, 1)); }
                body:has([data-admin-directory]) [data-administration-modal]:not([data-administration-modal="user-details"]) .administration-form-panel { --panel-surface: #ffffff; --panel-text: #000000; --panel-subtle: #fafafa; --panel-hover: #f4f4f5; width: min(600px, 100vw) !important; max-width: min(600px, 100vw) !important; height: 100% !important; max-height: 100% !important; border-right-width: 0 !important; border-radius: 18px 0 0 18px !important; animation: adm-drawer-in 300ms cubic-bezier(.16, 1, .3, 1); font-family: inherit; }
                html.module-dark-theme body:has([data-admin-directory]) [data-administration-modal]:not([data-administration-modal="user-details"]) .administration-form-panel { --panel-surface: #09090b; --panel-text: #ffffff; --panel-subtle: #0c0c0f; --panel-hover: #131316; }
                @keyframes adm-drawer-in { from { transform: translate3d(100%, 0, 0); } to { transform: translate3d(0, 0, 0); } }
                /* Panel vacío que se desliza al instante mientras llega el de verdad; el de verdad entra ya puesto, sin repetir la animación */
                html[data-adm-instant] body:has([data-admin-directory]) [data-administration-modal] .administration-form-panel:not(#_) { animation: none !important; }
                html[data-adm-instant] [data-administration-modal="user-details"]:not(#_) { animation: none !important; }
                html[data-adm-instant] [data-administration-modal="user-details"] > .org-user-modal:not(#_) { transform: none !important; transition: none !important; }
                /* Al abrir, el panel de verdad reemplaza al vacío sin repetir animaciones de pestaña ni de contenido: no parece que se recargue */
                html[data-adm-opening] [data-administration-modal] :is(.adm-tab, form section, .adm-sheet .administration-form-scrollbar > div):not(#_):not(#_) { animation: none !important; }
                .adm-ghost { position: fixed; inset: 0; z-index: 200000; display: flex; justify-content: flex-end; background: rgba(33, 33, 33, .25); font-family: inherit; animation: adm-ghost-fade 200ms ease both; }
                .adm-ghost-panel { --g-surface: #ffffff; --g-text: #000000; display: flex; width: min(600px, 100vw); height: 100%; flex-direction: column; overflow: hidden; border: 1px solid #a1a1aa; border-right-width: 0; border-radius: 18px 0 0 18px; background: color-mix(in srgb, var(--g-text) 8%, var(--g-surface)); box-shadow: 0 0 30px rgba(15, 23, 42, .12); animation: adm-drawer-in 300ms cubic-bezier(.16, 1, .3, 1) both; }
                html.module-dark-theme .adm-ghost-panel { --g-surface: #09090b; --g-text: #ffffff; border-color: #52525b; }
                .adm-ghost span { display: block; height: 15px; flex: none; border-radius: 9999px; background: color-mix(in srgb, var(--g-text) 10%, transparent); animation: adm-ghost-pulse 1.2s ease-in-out infinite; }
                .adm-ghost span.is-soft { opacity: .6; }
                .adm-ghost-head { display: flex; flex-direction: column; gap: 15px; padding: 20px; }
                .adm-ghost-tabs { display: flex; }
                .adm-ghost-tabs span:not(#_) { width: 130px; height: 50px; border-radius: 20px 20px 0 0; animation: none; opacity: 1; background: color-mix(in srgb, var(--g-text) 13%, var(--g-surface)); }
                .adm-ghost-tabs span:first-child:not(#_) { background: var(--g-surface); }
                .adm-ghost-tabs span:nth-child(3):not(#_) { background: color-mix(in srgb, var(--g-text) 16%, var(--g-surface)); }
                .adm-ghost-sheet { display: flex; flex: 1 1 auto; flex-direction: column; gap: 15px; padding: 20px; border-radius: 0 18px 0 0; background: var(--g-surface); }
                .adm-ghost-sheet span.is-field { height: 47px; width: 100%; margin-bottom: 5px; border-radius: 18px; }
                @keyframes adm-ghost-fade { from { opacity: 0; } }
                @keyframes adm-ghost-pulse { 50% { opacity: .45; } }
                @media (max-width: 639px) { .adm-ghost-panel { width: 100vw; border-width: 0; border-radius: 0; } }
                @media (prefers-reduced-motion: reduce) { .adm-ghost, .adm-ghost-panel, .adm-ghost span { animation: none !important; } }
                @media (prefers-reduced-motion: reduce) { body:has([data-admin-directory]) [data-administration-modal]:not([data-administration-modal="user-details"]) .administration-form-panel { animation: none; } }
                /* La ficha de usuario mide lo mismo que los demás paneles */
                body:has([data-admin-directory]) [data-administration-modal="user-details"] > .administration-form-panel:not(#_) { max-width: 600px !important; }
                @media (max-width: 639px) { body:has([data-admin-directory]) [data-administration-modal]:not([data-administration-modal="user-details"]) .administration-form-panel { width: 100vw !important; max-width: 100vw !important; border-left-width: 0 !important; border-radius: 0 !important; } }
                /* Sin líneas divisorias: solo el aire de 20px */
                body:has([data-admin-directory]) [data-administration-modal]:not([data-administration-modal="user-details"]) .administration-form-panel :is(header, footer, nav) { border: 0 !important; }
                body:has([data-admin-directory]) [data-administration-modal]:not([data-administration-modal="user-details"]) .administration-form-panel section:not(:last-child) { border-bottom: 0 !important; padding-bottom: 0 !important; }
                body:has([data-admin-directory]) [data-administration-modal]:not([data-administration-modal="user-details"]) .administration-form-panel .administration-form-scrollbar [class*="space-y-5"] > * + *:not(#_) { margin-top: 20px !important; }
                body:has([data-admin-directory]) [data-administration-modal]:not([data-administration-modal="user-details"]) .administration-form-panel section h2, body:has([data-admin-directory]) [data-administration-modal]:not([data-administration-modal="user-details"]) .administration-form-panel legend { font-size: 15px !important; font-weight: 600 !important; color: var(--panel-text) !important; }
                body:has([data-admin-directory]) [data-administration-modal]:not([data-administration-modal="user-details"]) .administration-form-panel h3 { font-weight: 600 !important; color: var(--panel-text) !important; }
                /* Botones del pie: del mismo ancho; el principal en negro y el de eliminar en rojo */
                body:has([data-admin-directory]) [data-administration-modal]:not([data-administration-modal="user-details"]) .administration-form-panel footer { gap: 15px !important; }
                body:has([data-admin-directory]) [data-administration-modal]:not([data-administration-modal="user-details"]) .administration-form-panel footer button { display: inline-flex; height: 47px !important; min-width: 160px !important; align-items: center; justify-content: center; gap: 15px; padding: 0 20px !important; border: 1px solid var(--panel-border) !important; border-radius: 18px !important; background: var(--panel-surface) !important; color: var(--panel-text) !important; white-space: nowrap; transition: border-color 150ms ease, opacity 150ms ease !important; }
                body:has([data-admin-directory]) [data-administration-modal]:not([data-administration-modal="user-details"]) .administration-form-panel footer button:not([type="submit"]):not(.admin-btn-primary):not([class*="bg-red"]):hover { border-color: var(--panel-border) !important; background: color-mix(in srgb, var(--panel-text, #000) 5%, var(--panel-surface, #fff)) !important; }
                body:has([data-admin-directory]) [data-administration-modal]:not([data-administration-modal="user-details"]) .administration-form-panel footer button:is([type="submit"], .admin-btn-primary):not([class*="bg-red"]) { border-color: var(--panel-text) !important; background: var(--panel-text) !important; color: var(--panel-surface) !important; }
                body:has([data-admin-directory]) [data-administration-modal]:not([data-administration-modal="user-details"]) .administration-form-panel footer button[class*="bg-red"] { border-color: #dc2626 !important; color: #dc2626 !important; }
                body:has([data-admin-directory]) [data-administration-modal]:not([data-administration-modal="user-details"]) .administration-form-panel footer button:disabled { opacity: .5; cursor: not-allowed; }
                @media (max-width: 479px) { body:has([data-admin-directory]) [data-administration-modal]:not([data-administration-modal="user-details"]) .administration-form-panel footer button { min-width: 0 !important; flex: 1 1 0; } }
                /* Campos: 47px, esquinas de 18px y borde negro al escribir */
                body:has([data-admin-directory]) [data-administration-modal]:not([data-administration-modal="user-details"]) .administration-form-panel :is(input:not([type="checkbox"]):not([type="radio"]):not([type="hidden"]), select) { height: 47px !important; min-height: 47px !important; font-size: 15px !important; transition: border-color 150ms ease; }
                body:has([data-admin-directory]) [data-administration-modal]:not([data-administration-modal="user-details"]) .administration-form-panel textarea { padding-top: 15px !important; padding-bottom: 15px !important; font-size: 15px !important; }
                body:has([data-admin-directory]) [data-administration-modal]:not([data-administration-modal="user-details"]) .administration-form-panel :is(input:not([type="checkbox"]):not([type="radio"]), select, textarea):is(:focus, :focus-visible, [aria-expanded="true"]):not(#_):not(#_) { border-color: var(--panel-border) !important; background-color: color-mix(in srgb, var(--panel-text, #000) 5%, var(--panel-surface, #fff)) !important; outline: none !important; box-shadow: none !important; }
                body:has([data-admin-directory]) [data-administration-modal]:not([data-administration-modal="user-details"]) .administration-form-panel :is(input[type="checkbox"], input[type="radio"]) { accent-color: #000000; color: #000000 !important; }
                html.module-dark-theme body:has([data-admin-directory]) [data-administration-modal]:not([data-administration-modal="user-details"]) .administration-form-panel :is(input[type="checkbox"], input[type="radio"]) { accent-color: #ffffff; color: #3f3f46 !important; }
                /* Listas, tarjetas y opciones con las mismas esquinas; lo elegido se marca en negro */
                body:has([data-admin-directory]) [data-administration-modal]:not([data-administration-modal="user-details"]) .administration-form-panel :is(.role-choice, .role-user-box, .role-access-group, .role-notice, .permission-access-card, [role="listbox"], [class*="rounded-xl"]:not(button), [class*="rounded-lg"]) { border-radius: 18px !important; }
                body:has([data-admin-directory]) [data-administration-modal]:not([data-administration-modal="user-details"]) .administration-form-panel :is(.role-choice, .role-user-box, .role-access-group, .permission-access-card) { border-color: var(--panel-border) !important; }
                body:has([data-admin-directory]) [data-administration-modal]:not([data-administration-modal="user-details"]) .administration-form-panel .role-choice { min-height: 50px; padding: 10px 20px; }
                body:has([data-admin-directory]) [data-administration-modal]:not([data-administration-modal="user-details"]) .administration-form-panel .role-choice:hover:not(:disabled):not([aria-pressed="true"]) { border-color: var(--panel-border) !important; background: color-mix(in srgb, var(--panel-text, #000) 5%, var(--panel-surface, #fff)) !important; }
                body:has([data-admin-directory]) [data-administration-modal]:not([data-administration-modal="user-details"]) .administration-form-panel .role-choice[aria-pressed="true"] { border-color: var(--panel-text) !important; background: var(--panel-text) !important; color: var(--panel-surface) !important; }
                body:has([data-admin-directory]) [data-administration-modal]:not([data-administration-modal="user-details"]) .administration-form-panel .role-choice[aria-pressed="true"] * { color: var(--panel-surface) !important; }
                body:has([data-admin-directory]) [data-administration-modal]:not([data-administration-modal="user-details"]) .administration-form-panel .role-choice:not([aria-pressed="true"]) .role-choice-count, body:has([data-admin-directory]) [data-administration-modal]:not([data-administration-modal="user-details"]) .administration-form-panel .role-access-count { color: var(--org-muted) !important; }
                /* El cuerpo en blanco, igual que encabezado y pie; las tarjetas de personas con 20px y 15px entre nombre y correo */
                body:has([data-admin-directory]) [data-administration-modal]:not([data-administration-modal="user-details"]) .administration-form-panel :is(form > div.relative, .administration-form-scrollbar):not(#_) { background: var(--panel-surface) !important; }
                body:has([data-admin-directory]) [data-administration-modal]:not([data-administration-modal="user-details"]) .administration-form-panel fieldset > label[class*="cursor-pointer"]:not(#_) { min-width: 0; padding: 20px !important; border: 1px solid var(--panel-border) !important; border-radius: 18px !important; background: var(--panel-surface) !important; transition: border-color 150ms ease; }
                body:has([data-admin-directory]) [data-administration-modal]:not([data-administration-modal="user-details"]) .administration-form-panel fieldset > label[class*="cursor-pointer"]:has(input:checked):not(#_) { border-color: var(--panel-border) !important; background: color-mix(in srgb, var(--panel-text, #000) 5%, var(--panel-surface, #fff)) !important; }
                body:has([data-admin-directory]) [data-administration-modal]:not([data-administration-modal="user-details"]) .administration-form-panel fieldset > label[class*="cursor-pointer"] > span > span { line-height: 20px !important; font-size: 15px !important; }
                body:has([data-admin-directory]) [data-administration-modal]:not([data-administration-modal="user-details"]) .administration-form-panel fieldset > label[class*="cursor-pointer"] > span > span + span { margin-top: 15px !important; color: var(--org-muted) !important; }
                body:has([data-admin-directory]) [data-administration-modal]:not([data-administration-modal="user-details"]) .administration-form-panel span[class*="rounded-full"][class*="bg-[#DCE9F8]"]:not(#_) { padding: 0 !important; background: transparent !important; font-size: 15px !important; color: var(--org-muted) !important; }
                body:has([data-admin-directory]) [data-administration-modal]:not([data-administration-modal="user-details"]) .administration-form-panel .role-user-row:hover { background: var(--panel-hover) !important; }
                body:has([data-admin-directory]) [data-administration-modal]:not([data-administration-modal="user-details"]) .administration-form-panel .role-user-box { scrollbar-color: #000000 transparent; }
                body:has([data-admin-directory]) [data-administration-modal]:not([data-administration-modal="user-details"]) .administration-form-panel .role-user-box::-webkit-scrollbar-thumb, body:has([data-admin-directory]) [data-administration-modal]:not([data-administration-modal="user-details"]) .administration-form-panel .administration-form-thumb { background: #000000; }
                html.module-dark-theme body:has([data-admin-directory]) [data-administration-modal]:not([data-administration-modal="user-details"]) .administration-form-panel .administration-form-thumb { background: #ffffff; }
            </style>
        @endunless
    @endpush

    <x-toast-styles />
    {{-- Aviso flotante (Usuario actualizado., errores de los formularios, etc.) con el diseño de Inicio: tarjeta blanca con borde
         gris de 1px y esquinas de 18px, a 50px del borde de arriba de la pantalla y centrada; baja suave y se va sola a los 3 s. --}}
    <div
        x-data="{ show: false, text: '', kind: 'success', timer: null }"
        @notify.window="text = $event.detail.message; kind = $event.detail.type || 'success'; show = true; clearTimeout(timer); timer = setTimeout(() => show = false, 3000)"
        x-show="show"
        x-transition:enter="transition ease-out duration-200"
        x-transition:enter-start="opacity-0 -translate-y-2"
        x-transition:enter-end="opacity-100 translate-y-0"
        x-transition:leave="transition ease-in duration-150"
        x-transition:leave-start="opacity-100"
        x-transition:leave-end="opacity-0"
        x-cloak
        role="status"
        aria-live="polite"
        class="app-toast app-toast-unzoom"
        style="display: none;"
    >
        <span class="app-toast-icon" :class="kind === 'error' ? 'is-error' : 'is-ok'" aria-hidden="true">
            <svg x-show="kind !== 'error'" class="h-[14px] w-[14px]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12.5l4.5 4.5L19 7.5" /></svg>
            <svg x-show="kind === 'error'" class="h-[14px] w-[14px]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.6" stroke-linecap="round"><path d="M12 7v6M12 17h.01" /></svg>
        </span>
        <span x-text="text"></span>
    </div>

    @push('styles')
    <style hidden>
        .administration-monochrome,
        .administration-monochrome > section,
        .administration-monochrome > section > div {
            background-color: #ffffff !important;
        }
        .administration-monochrome {
            --administration-field-border: #e4e4e7;
            color: #3f3f46;
            font-size: 15px;
        }
        .administration-monochrome:has([data-administration-modal]) {
            z-index: 200000;
            overflow: visible !important;
        }
        .administration-monochrome main:has([data-administration-modal]) {
            width: 100% !important;
            margin-left: 0 !important;
            transform: none !important;
        }
        .administration-monochrome [data-administration-modal] :where(section, fieldset, article) {
            border-color: #e4e4e7 !important;
            background-color: #ffffff !important;
        }
        .administration-monochrome [data-administration-modal] :where(h1, h2, h3, label, strong, legend) {
            color: #18181b !important;
        }
        .administration-monochrome :where(p, span, button, input, select, option, label, th, td, h2, h3, small) {
            font-size: 15px !important;
        }
        .administration-monochrome h1 {
            font-size: 20px !important;
        }
        .administration-monochrome .bg-white,
        .administration-monochrome .bg-white\/55,
        .administration-monochrome .bg-white\/60,
        .administration-monochrome .bg-white\/70,
        .administration-monochrome .bg-white\/75,
        .administration-monochrome .bg-white\/80 {
            background-color: #ffffff !important;
        }
        .administration-monochrome button,
        .administration-monochrome input,
        .administration-monochrome select,
        .administration-monochrome textarea {
            box-shadow: none;
        }
        .administration-monochrome button:focus,
        .administration-monochrome button:focus-visible,
        .administration-monochrome input:focus,
        .administration-monochrome input:focus-visible,
        .administration-monochrome select:focus,
        .administration-monochrome select:focus-visible,
        .administration-monochrome textarea:focus,
        .administration-monochrome textarea:focus-visible {
            outline: none !important;
            box-shadow: none !important;
            --tw-ring-shadow: 0 0 #0000 !important;
            --tw-ring-offset-shadow: 0 0 #0000 !important;
        }
        .administration-monochrome input:focus,
        .administration-monochrome input:focus-visible,
        .administration-monochrome select:focus,
        .administration-monochrome select:focus-visible,
        .administration-monochrome textarea:focus,
        .administration-monochrome textarea:focus-visible {
            border-color: var(--administration-field-border) !important;
        }
        html body div.administration-monochrome input:focus,
        html body div.administration-monochrome input:focus-visible,
        html body div.administration-monochrome select:focus,
        html body div.administration-monochrome select:focus-visible,
        html body div.administration-monochrome textarea:focus,
        html body div.administration-monochrome textarea:focus-visible {
            border-color: var(--administration-field-border) !important;
            outline: none !important;
            box-shadow: none !important;
            --tw-ring-color: transparent !important;
            --tw-ring-offset-shadow: 0 0 #0000 !important;
            --tw-ring-shadow: 0 0 #0000 !important;
        }
        /* Siempre se ven exactamente 4 tarjetas: el desplazamiento se detiene en el borde de cada una. */
        .unassigned-users-scrollbar { scroll-snap-type: y mandatory; scroll-padding: 15px 0; }
        .unassigned-users-scrollbar li { scroll-snap-align: start; }
        .unassigned-users-scrollbar {
            overscroll-behavior: contain;
        }
        /* Barras de desplazamiento en negro en esta pantalla (en blanco con el tema oscuro), con el mismo grosor de siempre */
        html:has(.administration-monochrome), html:has(.administration-monochrome) * { scrollbar-color: #000 transparent !important; }
        html.module-dark-theme:has(.administration-monochrome), html.module-dark-theme:has(.administration-monochrome) * { scrollbar-color: #fff transparent !important; }
        html:has(.administration-monochrome)::-webkit-scrollbar-thumb, html:has(.administration-monochrome) *::-webkit-scrollbar-thumb { background-color: #000 !important; }
        html.module-dark-theme:has(.administration-monochrome)::-webkit-scrollbar-thumb, html.module-dark-theme:has(.administration-monochrome) *::-webkit-scrollbar-thumb { background-color: #fff !important; }
        /* Barras hechas a mano (listas, buscadores, formularios, avisos y menú lateral) también en negro */
        html:has(.administration-monochrome) :is(.panel-scroll-thumb, .administration-form-thumb, .administration-record-scroll-thumb, .notification-scroll-thumb, .sidebar-overlay-scrollbar, .sidebar-search-overlay-scrollbar) { background: #000 !important; }
        html.module-dark-theme:has(.administration-monochrome) :is(.panel-scroll-thumb, .administration-form-thumb, .administration-record-scroll-thumb, .notification-scroll-thumb, .sidebar-overlay-scrollbar, .sidebar-search-overlay-scrollbar) { background: #fff !important; }
        .administration-monochrome *::-webkit-scrollbar,
        html:has(.administration-monochrome)::-webkit-scrollbar,
        body:has(.administration-monochrome)::-webkit-scrollbar {
            width: 3px;
            height: 3px;
        }
        .administration-monochrome *::-webkit-scrollbar-track,
        html:has(.administration-monochrome)::-webkit-scrollbar-track,
        body:has(.administration-monochrome)::-webkit-scrollbar-track {
            border: 0;
            background: transparent !important;
            box-shadow: none !important;
        }
        .administration-monochrome *::-webkit-scrollbar-thumb,
        html:has(.administration-monochrome)::-webkit-scrollbar-thumb,
        body:has(.administration-monochrome)::-webkit-scrollbar-thumb {
            border: 0;
            border-radius: 9999px;
            background: #000 !important;
        }
        html.module-dark-theme .administration-monochrome *::-webkit-scrollbar-thumb { background: #fff !important; }
        .administration-monochrome *::-webkit-scrollbar-button,
        html:has(.administration-monochrome)::-webkit-scrollbar-button,
        body:has(.administration-monochrome)::-webkit-scrollbar-button {
            display: none;
            width: 0;
            height: 0;
        }
        .administration-monochrome *::-webkit-scrollbar-corner,
        html:has(.administration-monochrome)::-webkit-scrollbar-corner,
        body:has(.administration-monochrome)::-webkit-scrollbar-corner {
            background: transparent;
        }

        .administration-modal-scrollbar {
            scrollbar-width: thin;
            scrollbar-color: #1A3A6B #F3F3F3;
        }
        .administration-modal-scrollbar::-webkit-scrollbar { width: 6px; }
        .administration-modal-scrollbar::-webkit-scrollbar-track { background: #F3F3F3; border-radius: 9999px; }
        .administration-modal-scrollbar::-webkit-scrollbar-thumb { background: #1A3A6B; border-radius: 9999px; }
        /* Listas de jefe y subordinados: mismo diseño que las listas del panel (filas de 20px, sin líneas ni grises). */
        .org-user-modal .hierarchy-selection-list { max-height: 264px; overflow-y: auto; overflow-x: hidden; overscroll-behavior: contain; }
        .org-pick-box { border: 1px solid #d4d4d8; border-radius: 0.75rem; background-color: transparent; }
        html.module-dark-theme .org-pick-box { border-color: #27272a; }
        .org-pick-row { transition: background-color 150ms ease; }
        .org-pick-row:hover { background-color: #f4f4f5; }
        html.module-dark-theme .org-pick-row:hover { background-color: #131316; }
        .org-pick-row input { accent-color: #000000; }
        html.module-dark-theme .org-pick-row input { accent-color: #ffffff; }
        .org-pick-row .org-pick-name { color: inherit; }
        .org-pick-row:has(input:checked) .org-pick-name { color: #000000; }
        html.module-dark-theme .org-pick-row:has(input:checked) .org-pick-name { color: #ffffff; }
        /* Campos y valores del formulario: en el modo oscuro usan el fondo de la página (no el gris), con borde fino. */
        html.module-dark-theme #main-content .org-user-modal :is(input:not([type="checkbox"]):not([type="radio"]), select, textarea, [role="combobox"]),
        html.module-dark-theme #main-content .org-user-modal [class*="bg-white"]:not(.org-user-modal) {
            background-color: #09090b !important;
            border-color: #27272a !important;
            color: #ffffff !important;
        }
        html.module-dark-theme #main-content .org-user-modal :is(input, select, textarea):disabled { background-color: #0f0f12 !important; }

        /* Conectores del organigrama: línea de 2px, centrada exactamente en cada tarjeta, con esquinas redondeadas de 12px
           en la primera y la última rama. Cada .org-child mide lo que su tarjeta más 14px a cada lado, así las barras de
           hermanos se tocan sin huecos. */
        [data-panel] { --org-line: #a8b0bd; }
        html.module-dark-theme [data-panel] { --org-line: #3f3f46; }
        /* Mismas líneas que Inicio: 1px en gris #a1a1aa (#52525b en oscuro) para bordes de tarjetas, paneles, campos y para
           las líneas que unen a cada jefe con su equipo */
        #organigrama-principal { --panel-border: #a1a1aa; --org-line: #a1a1aa; }
        html.module-dark-theme #organigrama-principal { --panel-border: #52525b; --org-line: #52525b; }
        .org-stem { width: 1px; height: 24px; background: var(--org-line); flex-shrink: 0; }
        .org-children { display: flex; align-items: flex-start; justify-content: center; }
        .org-child { position: relative; display: flex; flex-direction: column; align-items: center; padding: 24px 14px 0; }
        .org-child::before, .org-child::after { content: ''; position: absolute; top: 0; height: 24px; box-sizing: border-box; }
        .org-child::before { left: 0; right: calc(50% - 1px); border-top: 1px solid var(--org-line); }
        .org-child::after { left: calc(50% - 1px); right: 0; border-top: 1px solid var(--org-line); border-left: 1px solid var(--org-line); }
        .org-child:only-child::before { display: none; }
        .org-child:only-child::after { border-top: 0; }
        .org-child:first-child:not(:only-child)::before { display: none; }
        .org-child:first-child:not(:only-child)::after { border-top-left-radius: 12px; }
        .org-child:last-child:not(:only-child)::after { display: none; }
        .org-child:last-child:not(:only-child)::before { border-right: 1px solid var(--org-line); border-top-right-radius: 12px; }
        /* Con el script, las líneas se dibujan en la capa SVG (siguen a las tarjetas mientras se deslizan) y estas quedan
           solo como espacio entre niveles */
        .org-svg-lines .org-stem { background: transparent; }
        .org-svg-lines .org-child::before, .org-svg-lines .org-child::after { display: none; }
        /* Líneas entre jefes y equipos: tramos con borde de 1px, igual que el borde de las tarjetas. El navegador ajusta los
           bordes a píxeles completos, así todas se ven del mismo grosor con cualquier zoom (una línea SVG de 1px con zoom
           queda en fracciones de píxel y unas se ven más gruesas o claras que otras). */
        .org-lines { position: absolute; left: 0; top: 0; z-index: 5; width: 0; height: 0; overflow: visible; pointer-events: none; }
        .org-ln { position: absolute; box-sizing: content-box; border: 0 solid var(--org-line); }
        .org-ln-v { width: 0; border-left-width: 1px; }
        .org-ln-h { height: 0; border-top-width: 1px; }
        .org-ln-l { border-top-width: 1px; border-left-width: 1px; border-top-left-radius: 12px; }
        .org-ln-r { border-top-width: 1px; border-right-width: 1px; border-top-right-radius: 12px; }
        .org-ln.is-dim { opacity: .35; }
        .org-ln.is-preview { border-color: var(--org-flow); border-style: dashed; }
        @keyframes org-line-wave {
            0% { border-color: var(--org-line); opacity: 1; }
            42% { border-color: var(--org-flow); opacity: .8; }
            100% { border-color: var(--org-line); opacity: 1; }
        }
        .org-lines.is-growing .org-ln:not(.is-preview):not(.is-dim) { animation: org-line-wave 850ms ease-out both; }

        /* Jefaturas de otra área (al filtrar por área): borde punteado y tono distinto para ubicar la rama. */
        .org-node.org-node-outside { border-style: dashed; border-color: #64748b; background-color: var(--panel-subtle); }
        /* Al buscar a alguien o al terminar de moverlo, su tarjeta se marca un momento con un anillo verde que se desvanece */
        /* Parpadea tres veces (en 2.4 s) con un anillo verde, para que se note bien cuál es */
        @keyframes org-node-flash {
            0%, 30%, 60%, 100% { border-color: var(--panel-border); box-shadow: 0 0 0 0 transparent; }
            12%, 42%, 72% { border-color: var(--org-flow); box-shadow: 0 0 0 8px color-mix(in srgb, var(--org-flow) 30%, transparent); }
        }
        .org-node.org-node-flash { animation: org-node-flash 2.4s ease-in-out 1; }

        /* ===== Organigrama tipo Blender =====
           El árbol ocupa todo el espacio bajo la barra superior, sobre una cuadrícula de puntos que se mueve y se acerca
           con él. Encima van paneles flotantes con el diseño de Inicio: bordes de 18px, texto de 15px, 20px entre todo y
           la misma sombra pareja alrededor. */
        [data-panel] { --org-canvas: #f4f4f5; --org-dot: #d4d4d8; --org-muted: color-mix(in srgb, var(--panel-text) 58%, transparent); }
        html.module-dark-theme [data-panel] { --org-canvas: #0b0b0e; --org-dot: #27272a; }
        #organigrama-principal { zoom: calc(1 / var(--app-zoom, 1)); }
        /* El chat «Mensajes» al mismo tamaño que en Inicio y Panel General (sin el zoom de la app): 400px de ancho y 20px de relleno */
        body:has(#organigrama-principal) [data-direct-chat] { right: 50px !important; }
        body:has(#organigrama-principal) [data-direct-chat] .app-zoom-overlay { zoom: 1; }
        body:has(#organigrama-principal) [data-direct-chat] section[aria-label="Mensajes"] { max-height: calc(100dvh - 123px * var(--app-zoom, 1)); }
        @media (max-width: 639px) { body:has(#organigrama-principal) [data-direct-chat] { right: 10px !important; } }
        /* Mismo diseño al pasar el puntero que en Panel General:
           - Tarjetas del árbol, renglones de las listas y opciones: solo el fondo gris claro (sin marcar el borde ni sombra).
           - Botones y campos con borde (herramientas, pantalla completa, buscador): solo el contorno en negro. */
        :is(.org-pick-row, .org-picker-row, button.org-row, .org-list .org-row, button.org-option, .org-un-row, .org-node) { transition: background-color 150ms ease, border-color 150ms ease !important; }
        :is(.org-pick-row, .org-picker-row, button.org-row, .org-list .org-row, button.org-option, .org-un-row, .org-node):hover { background: #f1f1f4 !important; }
        html.module-dark-theme :is(.org-pick-row, .org-picker-row, button.org-row, .org-list .org-row, button.org-option, .org-un-row, .org-node):hover { background: #131316 !important; }
        .org-node:hover, html.module-dark-theme .org-node:hover { border-color: var(--panel-border) !important; box-shadow: none !important; }
        :is(.org-tool-btn, #fullscreen-toggle, .org-field) { transition: border-color 150ms ease !important; }
        :is(.org-tool-btn, #fullscreen-toggle):hover { border-color: var(--panel-border) !important; background-color: color-mix(in srgb, var(--panel-text, #000) 5%, var(--panel-surface, #fff)) !important; }
        .org-viewport {
            height: calc((var(--app-dvh) - 123px) * var(--app-zoom, 1));
            min-height: 560px;
            background-color: var(--org-canvas);
            background-image: radial-gradient(circle, var(--org-dot) 1.2px, transparent 1.3px);
            background-size: 24px 24px;
        }
        .org-panel {
            z-index: 30;
            padding: 20px;
            border: 1px solid var(--panel-border);
            border-radius: 18px;
            background: var(--panel-surface);
            color: var(--panel-text);
            box-shadow: 0 0 30px rgba(15, 23, 42, .12);
        }
        html.module-dark-theme .org-panel { box-shadow: 0 0 30px rgba(0, 0, 0, .6); }
        .org-panel-title-box { width: 380px; max-width: calc(100% - 40px); }
        /* Títulos como los de Inicio (15px, seminegrita); !important porque la regla monocroma del módulo fuerza 15px */
        [data-panel] .org-panel :is(h1, h2).org-title, .org-title { margin-bottom: 0; font-size: 15px !important; font-weight: 600 !important; line-height: 1.3; letter-spacing: -.01em; color: var(--panel-text); }
        .org-panel .org-gap { margin-top: 20px; }
        .org-subtitle { margin: 0; font-size: 15px; font-weight: 600; line-height: 1.3; color: var(--panel-text); }
        .org-muted { color: var(--org-muted); }
        .org-gap { margin-top: 20px; }
        .org-panel :is(p, span, h1, h2) { margin-bottom: 0; }
        .org-divider { border-color: var(--panel-border); }
        .org-chip { display: inline-flex; align-items: center; border: 1px solid var(--panel-border); border-radius: 18px; padding: 15px 20px; background: var(--panel-surface); line-height: 1.3; white-space: nowrap; }
        .org-swatch { display: inline-block; height: 12px; width: 12px; flex-shrink: 0; border-radius: 4px; margin: -1px 0; vertical-align: 0; }
        /* Los textos de los paneles miden lo que sus letras: así los 20px entre ellos son exactos */
        .org-panel :is(h1, h2, p) { text-box: trim-both cap alphabetic; }
        .org-panel p { line-height: calc(.7em + 20px); }
        .org-info { width: 320px; max-width: calc(100vw - 40px); }
        /* Mismo diseño que las tarjetas de Inicio: título de 16px en seminegrita y texto gris de 15px; 20px entre todo y entre líneas */
        [data-panel] .org-panel :is(h1, h2).org-card-title { margin: 0 0 0 0; font-size: 15px !important; font-weight: 600 !important; line-height: calc(.7em + 20px); color: var(--panel-text); }
        [data-panel] .org-panel p.org-card-text { margin: 20px 0 0; font-size: 15px !important; line-height: calc(.7em + 20px); color: var(--org-muted); }
        [data-panel] .org-panel :is(h1, h2).org-card-title.org-card-gap { margin-top: 20px; }
        /* Barra de herramientas: campos y botones del mismo alto (50px) y redondeo que las etiquetas de Inicio */
        .org-field { display: block; height: 50px; border: 1px solid var(--panel-border); border-radius: 18px; background: var(--panel-surface); color: var(--panel-text); padding: 0 20px; line-height: 1; box-shadow: 0 0 30px rgba(15, 23, 42, .12); }
        .org-field::placeholder { color: var(--org-muted); opacity: 1; }
        /* Al pasar el puntero, los campos de la barra (buscador y áreas) y el buscador de «Personas sin asignar» no marcan su borde; solo al hacer clic. */
        .org-field:hover:not(:focus):not([aria-expanded="true"]) { border-color: var(--panel-border) !important; }
        .org-field:focus { outline: none !important; box-shadow: 0 0 30px rgba(15, 23, 42, .12) !important; border-color: color-mix(in srgb, var(--panel-text) 45%, var(--panel-border)) !important; }
        .org-tool-btn { position: relative; display: grid; height: 50px; width: 50px; flex-shrink: 0; place-items: center; border: 1px solid var(--panel-border); border-radius: 18px; background: var(--panel-surface); color: var(--panel-text); box-shadow: 0 0 30px rgba(15, 23, 42, .12); transition: background-color 150ms ease; }
        .org-tool-btn:hover { background: var(--panel-hover, var(--panel-subtle)); }
        .org-tool-badge { position: absolute; top: -8px; right: -8px; min-width: 22px; height: 22px; padding: 0 6px; border-radius: 9999px; background: #15803d; color: #fff; font-size: 12px !important; line-height: 22px; text-align: center; }
        html.module-dark-theme .org-tool-badge { background: #4ade80; color: #052e16; }
        #fullscreen-toggle { width: 50px !important; height: 50px !important; border-radius: 18px !important; background: var(--panel-surface) !important; box-shadow: 0 0 30px rgba(15, 23, 42, .12) !important; }
        /* Panel lateral de «Sin asignar» (como el panel lateral de Blender) */
        .org-side { top: 90px; bottom: 100px; width: 400px; max-width: calc(100% - 40px); overflow: hidden; }
        /* Lo que se corta con «…» no recorta las letras que bajan o suben de la línea (g, j, p, q, y, acentos); min-width: 0
           para que en las filas flexibles el texto respete su ancho y no se encime sobre lo de al lado */
        .org-side .truncate { overflow: clip; overflow-clip-margin: 10px; min-width: 0; }

        /* Listas (resultados de búsqueda, áreas y «Sin asignar") con el formato de «En línea ahora» de Inicio: renglones con
           20px de relleno separados por una línea fina, foto de 50x50 con su borde pegado, nombre en seminegrita y datos en
           gris con 20px entre ellos */
        .org-picker-row + .org-picker-row { border-top: 1px solid var(--panel-border); }
        .org-picker-row:hover { background: var(--panel-subtle); }
        .org-row { display: flex; width: 100%; align-items: center; gap: 20px; padding: 20px; margin: 0; text-align: left; transition: background-color 150ms ease; }
        :is(.org-list > li + li, #search-results > .org-row + .org-row) .org-row, #search-results > .org-row + .org-row { border-top: 1px solid var(--panel-border); }
        button.org-row:hover, .org-list .org-row:hover { background: var(--panel-subtle); }
        .org-avatar { display: grid; height: 50px; width: 50px; flex-shrink: 0; place-items: center; border: 1px solid var(--panel-border); border-radius: 9999px; background: var(--panel-surface); color: var(--panel-text); font-size: 15px !important; object-fit: cover; }
        .org-row-text { min-width: 0; flex: 1 1 auto; }
        .org-row-name, .org-row-meta { display: block; line-height: calc(.7em + 20px); text-box: trim-both cap alphabetic; white-space: nowrap; overflow: clip; overflow-clip-margin: 10px; text-overflow: ellipsis; }
        .org-row-name { font-weight: 600 !important; color: var(--panel-text); }
        .org-row-meta { margin-top: 20px; color: var(--org-muted); }
        .org-option { display: block; width: 100%; padding: 20px; text-align: left; line-height: 1; text-box: trim-both cap alphabetic; white-space: nowrap; overflow: clip; overflow-clip-margin: 10px; text-overflow: ellipsis; transition: background-color 150ms ease; }
        .org-option + .org-option, template + .org-option { border-top: 1px solid var(--panel-border); }
        button.org-option:hover { background: var(--panel-subtle); }
        /* El elegido se señala en azul: en áreas la elegida (por defecto «Todas las áreas") y en el buscador la persona que
           se está viendo (por defecto la que encabeza el árbol) */
        .org-option[aria-selected="true"], #search-results > .org-row.is-selected .org-row-name { color: #1A3A6B !important; font-weight: 600 !important; }
        html.module-dark-theme :is(.org-option[aria-selected="true"], #search-results > .org-row.is-selected .org-row-name) { color: #60a5fa !important; }
        /* El indicador de scroll queda dentro de las esquinas redondeadas (5px del borde, 18px arriba y abajo) */
        .org-thumb { right: 0 !important; }
        /* Con la lista de búsqueda cerrada su indicador de scroll nunca se ve (no se queda flotando junto al campo) */
        #search-results[style*="display: none"] ~ .org-thumb, #search-results:not([style*="display: block"]) ~ .org-thumb { display: none !important; }

        /* Todas las filas miden lo mismo (lo largo termina en «…») y respetan sus 20px de relleno: el alto es el del contenido
           (tres textos con 20px entre ellos) más el relleno. Cada lista muestra solo filas completas y el scroll se detiene en
           cada una: el buscador 3 personas y las áreas 6; «Sin asignar» las que quepan en el panel (lo calcula el script). */
        #search-results > .org-row { box-sizing: content-box; height: calc(.7em * 3 + 40px); scroll-snap-align: start; }
        /* «Personas sin asignar»: mismo diseño que las listas de la ficha: cajas de texto de 15px, 18px entre líneas y 20px de relleno (20 + 15 + 18 + 15 + 18 + 15 + 20 = 121px). */
        .org-un-row { box-sizing: border-box; height: var(--org-un-row, 121px); scroll-snap-align: start; }
        /* Con content-box el ancho no incluye el relleno: la fila mide el ancho de la lista menos sus 20px de cada lado */
        #search-results > .org-row { width: calc(100% - 40px); }
        .org-option { box-sizing: content-box; height: .7em; scroll-snap-align: start; }
        /* Los desplegables (buscador y áreas) van sin líneas entre filas */
        #search-results > .org-row + .org-row, #physical-area-results .org-option + .org-option, #physical-area-results template + .org-option { border-top: 0 !important; }
        #search-results { max-height: none !important; height: auto; scroll-snap-type: y mandatory; }
        #physical-area-results { max-height: none !important; scroll-snap-type: y mandatory; }
        .org-side-list { scroll-snap-type: y mandatory; }
        /* «Personas sin asignar»: panel lateral como la ficha de usuario (pegado al borde derecho, de arriba a abajo y con las esquinas izquierdas redondeadas). */
        .org-side { position: fixed !important; top: 0 !important; right: 0 !important; bottom: 0 !important; left: auto !important; width: min(var(--org-side-w), 100vw) !important; max-width: none !important; height: 100dvh !important; z-index: 200000; border-right-width: 0 !important; border-radius: 18px 0 0 18px !important; }

        /* Mientras se arrastra: el panel se reduce a un recuadro abajo al centro, solo con el lugar para soltar */
        .org-side.org-side-mini { top: auto !important; bottom: 20px !important; left: 20px !important; right: 20px !important; width: fit-content !important; max-width: calc(100vw - 40px) !important; height: auto !important; margin: 0 auto; border: 2px dashed var(--panel-border) !important; border-radius: 18px !important; animation: org-rise 220ms cubic-bezier(.16, 1, .3, 1) both !important; }
        .org-side.org-side-mini > :not(.org-side-drop) { display: none !important; }
        .org-side.org-side-mini > .org-side-drop { display: block; margin: 0; border: 0; background: transparent; }

        /* Verde de Inicio para lo que se puede soltar y para la vista previa; anillo y fondo suaves de las tarjetas de Inicio */
        [data-panel] { --org-flow: #15803d; --org-ring: color-mix(in srgb, var(--panel-accent) 35%, var(--panel-border)); --org-soft: color-mix(in srgb, var(--panel-accent) 6%, var(--panel-surface)); }
        html.module-dark-theme [data-panel] { --org-flow: #4ade80; --org-soft: #111116; }

        /* ===== Tarjetas del árbol con el diseño de Inicio =====
           Foto de 50px con el nombre a un lado (como «En línea ahora»), puesto y área en gris y un pie con la conexión y las
           acciones. 20px de relleno y 20px entre cada texto: cada texto mide lo que sus letras, así la distancia es exacta. */
        .org-node { position: relative; display: flex; width: 280px; flex-shrink: 0; flex-direction: column; padding: 0; border: 1px solid var(--panel-border); border-radius: 18px; background: var(--panel-surface); color: var(--panel-text); text-align: left; cursor: pointer; transition: background-color 150ms ease; }
        .org-node:hover { background: var(--panel-hover); }
        html.module-dark-theme .org-node:hover { background: var(--panel-hover); }
        .org-node-head { display: flex; min-width: 0; align-items: center; gap: 20px; padding: 20px 20px 0; }
        .org-node-avatar { position: relative; flex-shrink: 0; }
        .org-node-avatar > img, .org-node-avatar > .org-node-initials { display: grid; height: 50px; width: 50px; place-items: center; border: 1px solid var(--panel-border); border-radius: 9999px; background: var(--panel-header); color: var(--panel-text); object-fit: cover; }
        .org-node-online { position: absolute; right: 2px; bottom: 2px; height: 10px; width: 10px; border: 2px solid var(--panel-surface); border-radius: 9999px; background: #10b981; }
        .org-node-names { display: block; min-width: 0; flex: 1 1 auto; }
        .org-node :is(.org-node-name, .org-node-line, .org-node-presence) { display: block; line-height: calc(.7em + 20px); text-box: trim-both cap alphabetic; white-space: nowrap; overflow: clip; overflow-clip-margin: 10px; text-overflow: ellipsis; }
        .org-node .org-node-name { font-weight: 600; color: var(--panel-text); }
        .org-node .org-node-name + .org-node-name { margin-top: 20px; }
        .org-node-body { display: block; min-width: 0; padding: 20px; }
        .org-node .org-node-line { color: var(--org-muted); }
        .org-node .org-node-line + .org-node-line { margin-top: 20px; }
        .org-node .org-node-line.is-warn { color: #b45309; }
        html.module-dark-theme .org-node .org-node-line.is-warn { color: #fbbf24; }
        .org-node-foot { display: block; margin-top: auto; padding: 20px 90px 20px 20px; border-top: 1px solid var(--panel-border); }
        .org-node .org-node-presence { color: var(--org-muted); }
        .org-node .org-node-presence.is-online { color: var(--org-flow); }
        .org-node-actions { position: absolute; right: 20px; bottom: 17px; z-index: 20; display: flex; gap: 20px; }
        .org-node-actions > * { display: grid; height: 16px; width: 16px; place-items: center; color: var(--org-muted); transition: color 150ms ease; }
        .org-node-actions > :hover { color: var(--panel-text); }
        .org-node-actions > .org-node-delete:hover { color: #dc2626; }
        .org-drag-handle { cursor: grab; }
        /* Jefatura compartida: dos tarjetas lado a lado unidas por una barra de la que sale un solo equipo (arriba, la misma barra
           recibe la línea de su jefe) */
        .org-unit { display: flex; align-items: stretch; gap: 20px; padding-bottom: 20px; }
        .org-unit-member { position: relative; display: flex; }
        .org-unit-member > .org-card-slot { display: flex; }
        .org-unit::after, .org-child > .visual-node-wrapper > .org-unit::before { content: ''; position: absolute; left: 140px; right: 140px; height: 20px; box-sizing: border-box; border: 1px solid var(--org-line, var(--panel-border)); pointer-events: none; }
        .org-unit::after { bottom: 0; border-top: 0; border-radius: 0 0 12px 12px; }
        .org-child > .visual-node-wrapper > .org-unit { padding-top: 20px; }
        .org-child > .visual-node-wrapper > .org-unit::before { top: 0; border-bottom: 0; border-radius: 12px 12px 0 0; }
        .org-unit-member.org-dragging-member { opacity: .35; transition: opacity 200ms ease; }
        /* La ola dura una sola vez cuando aparece una rama; no mantiene animaciones permanentes en cientos de tarjetas. */
        @keyframes org-node-in { from { opacity: 0; translate: 0 8px; } to { opacity: 1; translate: 0 0; } }
        @keyframes org-node-wave {
            0%, 100% { border-color: var(--panel-border); background-color: var(--panel-surface); box-shadow: 0 0 0 0 transparent; }
            42% { border-color: var(--org-flow); background-color: color-mix(in srgb, var(--org-flow) 5%, var(--panel-surface)); box-shadow: 0 0 0 7px color-mix(in srgb, var(--org-flow) 13%, transparent); }
        }

        /* ===== Mover personas =====
           Se arrastra la tarjeta (de su asa o dejándola presionada) o una fila de «Sin asignar». Mientras se arrastra aparece en
           el árbol un hueco punteado justo donde quedaría: arriba de una tarjeta queda a cargo de esa persona, abajo entra a su
           equipo y a los lados queda junto a ella. Su rama original se atenúa y lo demás se acomoda deslizándose. */
        .org-is-dragging, .org-is-dragging * { cursor: grabbing !important; }
        .org-is-dragging .org-node:hover { border-color: var(--panel-border); box-shadow: none; background: var(--panel-surface); }
        .visual-node-wrapper.org-dragging .relative { opacity: .35; transition: opacity 200ms ease; }
        .org-node.org-drop-target { border-color: var(--org-flow) !important; box-shadow: 0 0 0 4px color-mix(in srgb, var(--org-flow) 18%, transparent) !important; }
        .org-node.org-drop-bad { border-color: #dc2626 !important; box-shadow: 0 0 0 4px rgba(220, 38, 38, .16) !important; }
        /* El hueco: mismo tamaño que una tarjeta, borde punteado verde, fondo verde muy suave y quién quedará ahí */
        .org-node.org-ph-card { border: 2px dashed var(--org-flow); background: color-mix(in srgb, var(--org-flow) 7%, var(--panel-surface)); cursor: grabbing; box-shadow: none !important; }
        .org-ph-card .org-ph-text { display: block; padding: 20px; color: var(--org-flow); font-weight: 500; line-height: calc(.7em + 20px); text-box: trim-both cap alphabetic; white-space: nowrap; overflow: clip; overflow-clip-margin: 10px; text-overflow: ellipsis; }
        @keyframes org-ph-saving { 50% { background-color: color-mix(in srgb, var(--org-flow) 15%, var(--panel-surface)); } }
        .org-node.org-ph-card.is-saving { animation: org-ph-saving 1.1s ease-in-out infinite; }
        /* Tarjeta que sigue al cursor (va fuera del organigrama: el script le copia los colores del tema) */
        .org-un-row.is-dragging-row { opacity: .4; }
        .org-drag-ghost { transform-origin: 0 0; }
        .org-drag-ghost { position: fixed; left: 0; top: 0; z-index: 200005; display: flex; width: 320px; align-items: center; gap: 20px; padding: 20px; border: 1px solid var(--panel-border, #d4d4d8); border-radius: 18px; background: var(--panel-surface, #fff); color: var(--panel-text, #18181b); font-family: inherit; font-size: 15px; pointer-events: none; box-shadow: 0 22px 48px -20px rgba(15, 23, 42, .5); will-change: transform; transition: border-color 150ms ease; }
        .org-drag-ghost .org-ghost-avatar { display: grid; height: 50px; width: 50px; flex-shrink: 0; place-items: center; border: 1px solid var(--panel-border, #d4d4d8); border-radius: 9999px; background: var(--panel-header, #f4f4f5); object-fit: cover; }
        .org-drag-ghost .org-ghost-text { display: block; min-width: 0; flex: 1 1 auto; }
        .org-drag-ghost :is(.org-ghost-name, .org-ghost-hint) { display: block; line-height: calc(.7em + 20px); text-box: trim-both cap alphabetic; }
        .org-drag-ghost .org-ghost-name { font-weight: 600; white-space: nowrap; overflow: clip; overflow-clip-margin: 10px; text-overflow: ellipsis; }
        .org-drag-ghost .org-ghost-hint { margin-top: 20px; color: var(--org-muted, #71717a); transition: color 150ms ease; }
        .org-drag-ghost[data-state="ok"] { border-color: var(--org-flow, #15803d); }
        .org-drag-ghost[data-state="ok"] .org-ghost-hint { color: var(--org-flow, #15803d); }
        .org-drag-ghost[data-state="bad"] { border-color: #dc2626; }
        .org-drag-ghost[data-state="bad"] .org-ghost-hint { color: #dc2626; }

        /* ===== Panel «Sin asignar» con el diseño de Inicio =====
           Encabezado como las secciones de Inicio (título de 18px, texto gris y etiqueta con el total), un buscador y la lista
           como «En línea ahora»: filas de 20px separadas por una línea fina, foto de 50px, nombre en seminegrita y datos en
           gris. Las acciones de cada fila aparecen al pasar el puntero. */
        .org-side-head .org-title, .org-side-head .org-gap { margin: 0 !important; padding: 0; line-height: 15px !important; }
        .org-side-head .org-gap { margin-top: 18px !important; }
        .org-side-head { display: block; padding: 20px; border-bottom: 1px solid var(--panel-border) !important; }
        .org-side-head-top { display: flex; align-items: flex-start; justify-content: space-between; gap: 20px; }
        .org-side-close { display: grid; height: 50px; width: 50px; flex-shrink: 0; place-items: center; border: 1px solid var(--panel-border); border-radius: 18px; background: var(--panel-surface); color: var(--panel-text); font-size: 20px; line-height: 20px; transition: background-color 150ms ease; }
        .org-side-close:hover { background: var(--panel-subtle); }
        .org-side .org-side-search { width: 100%; margin-top: 20px; box-shadow: none !important; }
        .org-un-row { position: relative; display: flex; align-items: center; gap: 20px; padding: 20px; cursor: grab; transition: background-color 150ms ease, opacity 150ms ease; }
        .org-un-row:hover { background: var(--org-soft); }
        .org-un-row .org-avatar { background: var(--panel-header); }
        .org-un-text { display: block; min-width: 0; flex: 1 1 auto; }
        .org-un-text > span { display: block; line-height: 15px; white-space: nowrap; overflow: clip; overflow-clip-margin: 10px; text-overflow: ellipsis; }
        .org-un-text > .org-un-name { font-weight: 600; color: var(--panel-text); }
        .org-un-text > .org-un-meta { margin-top: 18px; color: var(--org-muted); }
        /* Las acciones flotan sobre el final de la fila (no le quitan espacio al nombre) y aparecen al pasar el puntero */
                .org-un-actions { display: flex; flex-shrink: 0; flex-direction: column; align-items: center; gap: 20px; opacity: .55; transition: opacity 150ms ease; }
        .org-un-row:hover .org-un-actions, .org-un-row:focus-within .org-un-actions { opacity: 1; }
        .org-un-actions > button { display: grid; height: 16px; width: 16px; place-items: center; color: var(--org-muted); transition: background-color 150ms ease, color 150ms ease; }
        .org-un-actions > button:hover { background: var(--panel-surface); color: var(--panel-text); }
        .org-un-actions > button.is-danger:hover { color: #dc2626; }
        .org-un-row.is-hidden { opacity: .5; }
        .org-side-empty { display: block; padding: 20px; text-align: center; color: var(--org-muted); line-height: 20px; }
        /* Al arrastrar a alguien del árbol aparece arriba de la lista el lugar para soltarlo y sacarlo del organigrama */
        .org-side-drop { display: none; margin: 20px 20px 0; padding: 20px; border: 2px dashed var(--panel-border); border-radius: 18px; color: var(--org-muted); text-align: center; line-height: calc(.7em + 20px); text-box: trim-both cap alphabetic; transition: border-color 150ms ease, background-color 150ms ease, color 150ms ease; }
        .org-drag-from-tree .org-side-drop { display: block; }
        .org-side.org-drop-zone { border-color: var(--org-flow) !important; }
        .org-side.org-drop-zone .org-side-drop { border-color: var(--org-flow); background: color-mix(in srgb, var(--org-flow) 7%, var(--panel-surface)); color: var(--org-flow); }
        @keyframes org-row-in { from { opacity: 0; translate: 0 -8px; } to { opacity: 1; translate: 0 0; } }
        .org-list > li.org-row-new { animation: org-row-in 380ms cubic-bezier(.16, 1, .3, 1) both; }

        /* Botones de la barra: se resaltan al pasar el puntero y al presionarlos */
        .org-tool-btn, #fullscreen-toggle { transition: background-color 150ms ease, border-color 150ms ease !important; }

        @media (prefers-reduced-motion: reduce) {
            .org-ready .visual-node-wrapper > .relative { animation: none; }
            .org-ready .visual-node-wrapper > .relative > .org-node, .org-lines.is-growing .org-ln { animation: none !important; }
            .org-node, .org-un-row, .org-un-actions, .org-drag-ghost { transition: none !important; }
            .org-node.org-ph-card.is-saving, .org-list > li.org-row-new { animation: none; }
        }

        /* Formularios abiertos desde el Organigrama con el diseño de Inicio: borde de 1px gris #a1a1aa con esquinas de 18px,
           título de 16px en seminegrita y subtítulo gris con 20px exactos entre ellos (cada texto mide lo que sus letras),
           campos de 50px con esquinas de 18px y botones como las etiquetas de Inicio (el principal en negro). */
        :is(.org-user-modal, body:has(#organigrama-principal, [data-org-ficha-host], [data-admin-directory]) [data-administration-modal] .administration-form-panel) { --panel-border: #a1a1aa; --org-muted: color-mix(in srgb, var(--panel-text) 58%, transparent); border: 1px solid var(--panel-border) !important; border-radius: 18px !important; background: var(--panel-surface) !important; box-shadow: 0 0 30px rgba(15, 23, 42, .12) !important; }
        html.module-dark-theme :is(.org-user-modal, body:has(#organigrama-principal, [data-org-ficha-host], [data-admin-directory]) [data-administration-modal] .administration-form-panel) { --panel-border: #52525b; box-shadow: 0 0 30px rgba(0, 0, 0, .6) !important; }
        /* El panel se dibuja fuera del escalado general de la aplicación: 20px en CSS son 20px visibles. */
        [data-administration-modal="user-details"] { zoom: calc(1 / var(--app-zoom, 1)); }
        body:has(#organigrama-principal, [data-org-ficha-host], [data-admin-directory]) [data-administration-modal="user-details"] > .org-user-modal.administration-form-panel { position: absolute !important; inset: 0 0 0 auto !important; width: min(var(--org-drawer-w), 100vw) !important; max-width: var(--org-drawer-w) !important; height: 100% !important; min-height: 100% !important; max-height: 100% !important; border: 1px solid var(--panel-border) !important; border-right-width: 0 !important; border-radius: 18px 0 0 18px !important; }
        :is(.org-user-modal, body:has(#organigrama-principal, [data-org-ficha-host], [data-admin-directory]) [data-administration-modal] .administration-form-panel) :is(header, footer, .border-t, .border-b, hr) { border-color: var(--panel-border) !important; }
        :is(.org-user-modal, body:has(#organigrama-principal, [data-org-ficha-host], [data-admin-directory]) [data-administration-modal] .administration-form-panel) > header, :is(.org-user-modal, body:has(#organigrama-principal, [data-org-ficha-host], [data-admin-directory]) [data-administration-modal] .administration-form-panel) > form > footer, :is(.org-user-modal, body:has(#organigrama-principal, [data-org-ficha-host], [data-admin-directory]) [data-administration-modal] .administration-form-panel) > footer { padding: 20px !important; }
        :is(.org-user-modal, body:has(#organigrama-principal, [data-org-ficha-host], [data-admin-directory]) [data-administration-modal] .administration-form-panel) header :is(h1, p) { padding: 0 !important; line-height: 20px !important; overflow: hidden !important; }
        :is(.org-user-modal, body:has(#organigrama-principal, [data-org-ficha-host], [data-admin-directory]) [data-administration-modal] .administration-form-panel) header h1 { font-size: 15px !important; font-weight: 600 !important; color: var(--panel-text) !important; }
        :is(.org-user-modal, body:has(#organigrama-principal, [data-org-ficha-host], [data-admin-directory]) [data-administration-modal] .administration-form-panel) header p { font-size: 15px !important; color: var(--org-muted) !important; }
        :is(.org-user-modal, body:has(#organigrama-principal, [data-org-ficha-host], [data-admin-directory]) [data-administration-modal] .administration-form-panel) header .flex-col { gap: 20px !important; }
        :is(.org-user-modal, body:has(#organigrama-principal, [data-org-ficha-host], [data-admin-directory]) [data-administration-modal] .administration-form-panel) .admin-title-icon { display: none !important; }
        :is(.org-user-modal, body:has(#organigrama-principal, [data-org-ficha-host], [data-admin-directory]) [data-administration-modal] .administration-form-panel) header button[aria-label="Cerrar"], :is(.org-user-modal, body:has(#organigrama-principal, [data-org-ficha-host], [data-admin-directory]) [data-administration-modal] .administration-form-panel) header button[wire\:click="closeUserDetails"] { display: grid !important; height: 50px !important; width: 50px !important; padding: 0 !important; place-items: center; flex-shrink: 0; border: 1px solid var(--panel-border) !important; border-radius: 18px !important; background: var(--panel-surface) !important; color: var(--panel-text) !important; font-size: 20px !important; line-height: 20px !important; min-width: 50px; min-height: 50px; transition: background-color 150ms ease; }
        :is(.org-user-modal, body:has(#organigrama-principal, [data-org-ficha-host], [data-admin-directory]) [data-administration-modal] .administration-form-panel) header button[aria-label="Cerrar"]:hover, :is(.org-user-modal, body:has(#organigrama-principal, [data-org-ficha-host], [data-admin-directory]) [data-administration-modal] .administration-form-panel) header button[wire\:click="closeUserDetails"]:hover { background: var(--panel-hover, var(--panel-subtle)) !important; }
        :is(.org-user-modal, body:has(#organigrama-principal, [data-org-ficha-host], [data-admin-directory]) [data-administration-modal] .administration-form-panel) .admin-section-title { margin-top: 0; font-size: 15px !important; font-weight: 600 !important; line-height: 20px !important; color: var(--panel-text) !important; }
        :is(.org-user-modal, body:has(#organigrama-principal, [data-org-ficha-host], [data-admin-directory]) [data-administration-modal] .administration-form-panel) :is(label, [id$="-label"]) { font-weight: 400 !important; color: var(--org-muted) !important; }
        :is(.org-user-modal, body:has(#organigrama-principal, [data-org-ficha-host], [data-admin-directory]) [data-administration-modal] .administration-form-panel) :is(input:not([type="checkbox"]):not([type="radio"]), select, textarea, .org-detail-value, .app-date-trigger) { min-height: 50px; border: 1px solid var(--panel-border) !important; border-radius: 18px !important; padding-left: 20px !important; padding-right: 20px !important; background: var(--panel-surface) !important; color: var(--panel-text) !important; box-shadow: none !important; }
        :is(.org-user-modal, body:has(#organigrama-principal, [data-org-ficha-host], [data-admin-directory]) [data-administration-modal] .administration-form-panel) :is(input, select, textarea):disabled { color: var(--org-muted) !important; }
        /* Valores: si el texto ocupa varias líneas, 20px entre ellas; con una sola línea el recuadro mide 50px */
        :is(.org-user-modal, body:has(#organigrama-principal, [data-org-ficha-host], [data-admin-directory]) [data-administration-modal] .administration-form-panel) .org-detail-value { display: block; margin-top: 20px; padding-top: 15px !important; padding-bottom: 15px !important; line-height: 20px !important; overflow-wrap: anywhere; cursor: default; }
        :is(.org-user-modal, body:has(#organigrama-principal, [data-org-ficha-host], [data-admin-directory]) [data-administration-modal] .administration-form-panel) .admin-btn { display: inline-flex; height: 50px !important; align-items: center; justify-content: center; gap: 20px; min-width: 0 !important; padding: 0 20px !important; border: 1px solid var(--panel-border) !important; border-radius: 18px !important; background: var(--panel-surface) !important; color: var(--panel-text) !important; line-height: 20px !important; transition: border-color 150ms ease, opacity 150ms ease !important; }
        :is(.org-user-modal, body:has(#organigrama-principal, [data-org-ficha-host], [data-admin-directory]) [data-administration-modal] .administration-form-panel) .admin-btn:not(.admin-btn-primary):hover { opacity: 1 !important; border-color: var(--panel-border) !important; background: color-mix(in srgb, var(--panel-text, #000) 5%, var(--panel-surface, #fff)) !important; }
        :is(.org-user-modal, body:has(#organigrama-principal, [data-org-ficha-host], [data-admin-directory]) [data-administration-modal] .administration-form-panel) .admin-btn-primary { border-color: var(--panel-text) !important; background: var(--panel-text) !important; color: var(--panel-surface) !important; }
        :is(.org-user-modal, body:has(#organigrama-principal, [data-org-ficha-host], [data-admin-directory]) [data-administration-modal] .administration-form-panel) .admin-btn-primary:hover { opacity: .85 !important; }
        :is(.org-user-modal, body:has(#organigrama-principal, [data-org-ficha-host], [data-admin-directory]) [data-administration-modal] .administration-form-panel) button[class*="bg-red"] { padding: 15px 20px !important; border-radius: 18px !important; line-height: 1.3 !important; }
        :is(.org-user-modal, body:has(#organigrama-principal, [data-org-ficha-host], [data-admin-directory]) [data-administration-modal] .administration-form-panel) .org-choice { padding: 20px !important; border: 1px solid var(--panel-border) !important; border-radius: 18px !important; background: var(--panel-surface) !important; }
        /* Textos de las secciones como en Inicio: miden lo que sus letras y quedan a 20px exactos de lo demás */
        :is(.org-user-modal, body:has(#organigrama-principal, [data-org-ficha-host], [data-admin-directory]) [data-administration-modal] .administration-form-panel) :is(section, .org-choice) > p { margin: 0 !important; line-height: 20px !important; color: var(--org-muted) !important; }
        :is(.org-user-modal, body:has(#organigrama-principal, [data-org-ficha-host], [data-admin-directory]) [data-administration-modal] .administration-form-panel) :is(section, .org-choice) > p + p { margin-top: 20px !important; }
        :is(.org-user-modal, body:has(#organigrama-principal, [data-org-ficha-host], [data-admin-directory]) [data-administration-modal] .administration-form-panel) :is(section, .org-choice) > p span.text-red-700 { color: #b91c1c; font-weight: 600; }
        :is(.org-user-modal, body:has(#organigrama-principal, [data-org-ficha-host], [data-admin-directory]) [data-administration-modal] .administration-form-panel) .org-choice + .org-choice { margin-top: 20px !important; }
        /* Todo a 20px exactos: relleno del cuerpo, entre secciones (sin líneas), entre etiqueta y campo y entre campos. Cada
           texto mide lo que sus letras, así la distancia que se ve es exactamente la del margen. */
        :is(.org-user-modal, body:has(#organigrama-principal, [data-org-ficha-host], [data-admin-directory]) [data-administration-modal] .administration-form-panel) section:not(:last-child) { border-bottom: 0 !important; padding-bottom: 0 !important; }
        :is(.org-user-modal, body:has(#organigrama-principal, [data-org-ficha-host], [data-admin-directory]) [data-administration-modal] .administration-form-panel) section + section { margin-top: 0 !important; }
        :is(.org-user-modal, body:has(#organigrama-principal, [data-org-ficha-host], [data-admin-directory]) [data-administration-modal] .administration-form-panel) [x-ref="scroller"] > div.p-\[20px\] { padding: 20px !important; }
        :is(.org-user-modal, body:has(#organigrama-principal, [data-org-ficha-host], [data-admin-directory]) [data-administration-modal] .administration-form-panel) .org-label { display: block; margin-bottom: 0 !important; font-weight: 400 !important; line-height: 20px !important; color: var(--org-muted) !important; }
        :is(.org-user-modal, body:has(#organigrama-principal, [data-org-ficha-host], [data-admin-directory]) [data-administration-modal] .administration-form-panel) .org-label + :is(input, select, textarea, div, p) { margin-top: 20px !important; }
        :is(.org-user-modal, body:has(#organigrama-principal, [data-org-ficha-host], [data-admin-directory]) [data-administration-modal] .administration-form-panel) .org-detail-value.org-detail-value, :is(.org-user-modal, body:has(#organigrama-principal, [data-org-ficha-host], [data-admin-directory]) [data-administration-modal] .administration-form-panel) .org-detail-value * { color: var(--panel-text) !important; }
        :is(.org-user-modal, body:has(#organigrama-principal, [data-org-ficha-host], [data-admin-directory]) [data-administration-modal] .administration-form-panel) .org-help { margin: 20px 0 0 !important; line-height: 20px !important; color: var(--org-muted) !important; }
        /* Ayudas de varios renglones: 20px entre renglones, igual que «Marca a una sola persona…» (sin cambiar las que ya lo hacen con org-text20) */
        :is(.org-user-modal, body:has(#organigrama-principal, [data-org-ficha-host], [data-admin-directory]) [data-administration-modal] .administration-form-panel) .org-help:not(.org-text20) { line-height: calc(.7em + 20px) !important; text-box: trim-both cap alphabetic; }
        :is(.org-user-modal, body:has(#organigrama-principal, [data-org-ficha-host], [data-admin-directory]) [data-administration-modal] .administration-form-panel) .org-help.adm-help-inline { margin: 0 !important; }
        /* Listas para elegir jefe y subordinados: como «Personas sin asignar» (sin líneas, nombre en seminegrita y correo gris;
           lo elegido en el azul del encabezado) */
        :is(.org-user-modal, body:has(#organigrama-principal, [data-org-ficha-host], [data-admin-directory]) [data-administration-modal] .administration-form-panel) .org-pick-box { border: 1px solid var(--panel-border) !important; border-radius: 18px !important; }
        /* Una sola medida en las listas del formulario: relleno y separaciones de 20px, sin medios espacios de 10px. */
        :is(.org-user-modal, body:has(#organigrama-principal, [data-org-ficha-host], [data-admin-directory]) [data-administration-modal] .administration-form-panel) .org-pick-row { border: 0 !important; padding: 20px !important; }
        :is(.org-user-modal, body:has(#organigrama-principal, [data-org-ficha-host], [data-admin-directory]) [data-administration-modal] .administration-form-panel) .hierarchy-selection-list > div { scroll-snap-align: start; height: 88px !important; min-height: 88px !important; padding: 0 !important; margin: 0 !important; }
        :is(.org-user-modal, body:has(#organigrama-principal, [data-org-ficha-host], [data-admin-directory]) [data-administration-modal] .administration-form-panel) .hierarchy-selection-list > div > .org-pick-row { height: 88px !important; min-height: 88px !important; }
        :is(.org-user-modal, body:has(#organigrama-principal, [data-org-ficha-host], [data-admin-directory]) [data-administration-modal] .administration-form-panel) .hierarchy-selection-list { height: 264px !important; min-height: 264px !important; max-height: 264px !important; border: 0 !important; overflow-y: auto !important; position: relative; overscroll-behavior: contain; scroll-snap-type: y mandatory; }
        :is(.org-user-modal, body:has(#organigrama-principal, [data-org-ficha-host], [data-admin-directory]) [data-administration-modal] .administration-form-panel) .org-pick-row:hover { background: var(--panel-subtle) !important; }
        :is(.org-user-modal, body:has(#organigrama-principal, [data-org-ficha-host], [data-admin-directory]) [data-administration-modal] .administration-form-panel) .org-pick-row input { accent-color: #000000; }
        :is(.org-user-modal, body:has(#organigrama-principal, [data-org-ficha-host], [data-admin-directory]) [data-administration-modal] .administration-form-panel) .org-pick-text { display: flex; min-width: 0; flex: 1 1 auto; flex-direction: column; gap: 18px; }
        :is(.org-user-modal, body:has(#organigrama-principal, [data-org-ficha-host], [data-admin-directory]) [data-administration-modal] .administration-form-panel) .org-pick-text > span { display: block; line-height: 15px; white-space: nowrap; overflow: clip; overflow-clip-margin: 4px; text-overflow: ellipsis; }
        :is(.org-user-modal, body:has(#organigrama-principal, [data-org-ficha-host], [data-admin-directory]) [data-administration-modal] .administration-form-panel) .org-pick-name { font-weight: 600 !important; color: var(--panel-text) !important; }
        :is(.org-user-modal, body:has(#organigrama-principal, [data-org-ficha-host], [data-admin-directory]) [data-administration-modal] .administration-form-panel) .org-pick-mail { margin-top: 0 !important; color: var(--org-muted); }
        /* Texto de 15px con cajas exactas (15px de alto): 20px de aire entre nombre y correo y 20px entre una persona y la siguiente; la fila mide 20 + 15 + 18 + 15 + 20 = 88px (relleno de 20px arriba y abajo y 18px entre nombre y correo), sin márgenes ni líneas divisorias. */
        body:has(#organigrama-principal, [data-org-ficha-host], [data-admin-directory]) [data-administration-modal="user-details"] label.org-pick-row { height: 88px !important; min-height: 88px !important; margin: 0 !important; }
        body:has(#organigrama-principal, [data-org-ficha-host], [data-admin-directory]) [data-administration-modal="user-details"] .org-pick-box { border: 1px solid var(--panel-border) !important; border-radius: 18px !important; }
        /* En el organigrama la barra de la página no se dibuja nunca (la página sigue desplazándose igual): así los paneles laterales quedan pegados al borde derecho y, al abrirlos o cerrarlos, el contenido de atrás no se mueve. */
        html:has(#organigrama-principal) { scrollbar-width: none; }
        html:has(#organigrama-principal)::-webkit-scrollbar { display: none; width: 0; }
        body:has(#organigrama-principal, [data-org-ficha-host], [data-admin-directory]) [data-administration-modal="user-details"] .administration-form-panel :is(section, div) > p.org-text20, body:has(#organigrama-principal, [data-org-ficha-host], [data-admin-directory]) [data-administration-modal="user-details"] .administration-form-panel section p.org-text20 { margin-top: 0 !important; margin-bottom: 0 !important; line-height: calc(.7em + 20px) !important; text-box: trim-both cap alphabetic; }
        body:has(#organigrama-principal, [data-org-ficha-host], [data-admin-directory]) [data-administration-modal="user-details"] .administration-form-panel section h2.org-title15 { margin-top: 0 !important; margin-bottom: 20px !important; line-height: 15px !important; }
        body:has(#organigrama-principal, [data-org-ficha-host], [data-admin-directory]) [data-administration-modal="user-details"] .administration-form-panel :is(section, div) > p.org-text20.org-after-label { margin-top: 20px !important; }
        .org-form-avatar { display: block; height: 50px; width: 50px; flex-shrink: 0; border: 1px solid var(--panel-border, #a1a1aa); border-radius: 9999px; object-fit: cover; background: var(--panel-header, #fff); }
        .org-empty-state { display: grid; height: 100%; min-height: 90px; place-items: center; padding: 20px; text-align: center; font-size: 15px; line-height: 20px; color: var(--org-muted, #71717a); }
        /* Encabezado de la ficha de usuario: cajas de texto de 15px y 18px entre el nombre y el subtítulo. */
        body:has(#organigrama-principal, [data-org-ficha-host], [data-admin-directory]) [data-administration-modal="user-details"] .org-user-modal.administration-form-panel > header .flex-col { gap: 18px !important; }
        body:has(#organigrama-principal, [data-org-ficha-host], [data-admin-directory]) [data-administration-modal="user-details"] .org-user-modal.administration-form-panel > header :is(h1, p) { line-height: 15px !important; }
        /* Ficha de usuario: líneas solo debajo de las pestañas y encima de los botones de guardar; el encabezado no lleva línea. Entre el encabezado y las pestañas hay 20px, y entre las pestañas y la línea otros 20px. */
        body:has(#organigrama-principal, [data-org-ficha-host], [data-admin-directory]) [data-administration-modal="user-details"] .org-user-modal.administration-form-panel header { border: 0 !important; }
        body:has(#organigrama-principal, [data-org-ficha-host], [data-admin-directory]) [data-administration-modal="user-details"] .org-user-modal.administration-form-panel footer { border-width: 0 !important; position: relative; }
        body:has(#organigrama-principal, [data-org-ficha-host], [data-admin-directory]) [data-administration-modal="user-details"] .org-user-modal.administration-form-panel > header :is(h1, p) { padding: 0 !important; margin: 0 !important; overflow: clip !important; overflow-clip-margin: 4px; }
        .org-module-toggle > span:first-child { overflow: clip; overflow-clip-margin: 4px; }
        /* Lista del ID del checador: las filas se detienen completas (nunca a medias) y el alto es un número exacto de filas. */
        .employee-picker-scroll { scroll-snap-type: y mandatory; }
        .employee-picker-scroll > [role="option"] { scroll-snap-align: start; }
        /* Todos los campos de la ficha miden 50px de alto (los selectores con buscador salían de 55px) y tienen el mismo borde de 1px y esquinas de 18px que «Buscar colaborador». */
        body:has(#organigrama-principal, [data-org-ficha-host], [data-admin-directory]) [data-administration-modal="user-details"] .org-user-modal :is(input:not([type="checkbox"]):not([type="radio"]):not([type="hidden"]), select, .app-date-trigger, .org-access-actions-btn) { height: 47px !important; min-height: 47px !important; padding-top: 15px !important; padding-bottom: 15px !important; padding-left: 20px !important; line-height: 15px !important; box-sizing: border-box !important; border-width: 1px !important; }
        /* Campos: 20px a los lados y 15px arriba y abajo del texto de 15px: relleno real de 15px arriba y abajo y alto de 47px (15 + 15 + 15 + borde) para que el navegador no agrande el renglón. */
        /* Al hacer clic en un campo su borde se marca en negro (sin aro ni sombra); al solo pasar el puntero no cambia nada. El texto mide 15px en todo el apartado. */
        body:has(#organigrama-principal, [data-org-ficha-host], [data-admin-directory]) [data-administration-modal="user-details"] .org-user-modal :is(input:not([type="checkbox"]):not([type="radio"]):not([type="hidden"]), select, textarea, .app-date-trigger) { transition: border-color 150ms ease; font-size: 15px !important; }
        body:has(#organigrama-principal, [data-org-ficha-host], [data-admin-directory]) [data-administration-modal="user-details"] .org-user-modal :is(input:not([type="checkbox"]):not([type="radio"]):not([type="hidden"]), select, textarea, .app-date-trigger):is(:focus, :focus-visible, [aria-expanded="true"]):not(#_):not(#_) { border-color: var(--panel-border) !important; background-color: color-mix(in srgb, var(--panel-text, #000) 5%, var(--panel-surface, #fff)) !important; box-shadow: none !important; outline: none !important; --tw-ring-shadow: 0 0 #0000 !important; --tw-ring-offset-shadow: 0 0 #0000 !important; }
        /* Botones de la ficha: relleno real de 15px arriba y abajo y 20px a los lados (15 + 18 de texto + 15 + 2 de borde = 50px de alto), no un alto fijo con relleno en 0. */
        body:has(#organigrama-principal, [data-org-ficha-host], [data-admin-directory]) [data-administration-modal="user-details"] .org-user-modal .admin-btn { height: auto !important; min-height: 0 !important; padding: 15px 20px !important; line-height: 18px !important; box-sizing: border-box; }
        /* Botones del pie: los dos miden lo mismo (160px) y van a la derecha. */
        body:has(#organigrama-principal, [data-org-ficha-host], [data-admin-directory]) [data-administration-modal="user-details"] .org-user-modal .org-foot-btn { width: 160px !important; min-width: 160px !important; flex: 0 0 160px; }
        /* Pestañas «Información» y «Accesos»: no ocupan todo el ancho; las dos miden 160px, como los botones del pie. */
        /* En vez de líneas, el contenido se desvanece al llegar a las pestañas y al pie (20px de degradado): se nota dónde termina el área que se desplaza sin dibujar una raya. */
        body:has(#organigrama-principal, [data-org-ficha-host], [data-admin-directory]) [data-administration-modal="user-details"] .org-user-modal.administration-form-panel footer::before { content: ''; position: absolute; left: 0; right: 0; height: 20px; z-index: 5; pointer-events: none; }
        body:has(#organigrama-principal, [data-org-ficha-host], [data-admin-directory]) [data-administration-modal="user-details"] .org-user-modal.administration-form-panel footer::before { bottom: calc(100% + 20px); background: linear-gradient(to top, var(--panel-surface), transparent); opacity: 0; transition: opacity 150ms ease; }
        /* El desvanecido solo aparece cuando hay contenido escondido de ese lado: al abrir la ficha (arriba del todo) no se difumina nada. */
        body:has(#organigrama-principal, [data-org-ficha-host], [data-admin-directory]) [data-administration-modal="user-details"] .org-user-modal form[data-fade-bottom="true"] footer::before { opacity: 1; }
        /* PRUEBA: sin desvanecido, el contenido se corta de golpe en el borde del área que se desplaza. Para volver al desvanecido basta con borrar esta regla. */
        body:has(#organigrama-principal, [data-org-ficha-host], [data-admin-directory]) [data-administration-modal="user-details"] .org-user-modal.administration-form-panel footer::before { display: none !important; }
        /* El contenido es un bloque blanco con las esquinas de abajo redondeadas; dentro, el área que se desplaza deja 20px arriba y 20px abajo. */
        body:has(#organigrama-principal, [data-org-ficha-host], [data-admin-directory]) [data-administration-modal="user-details"] .org-user-modal.administration-form-panel form { background-color: color-mix(in srgb, var(--panel-text) 8%, var(--panel-surface)) !important; }
        body:has(#organigrama-principal, [data-org-ficha-host], [data-admin-directory]) [data-administration-modal="user-details"] .org-user-modal.administration-form-panel form > div.relative.flex-1 { margin: 0; background: var(--panel-surface) !important; border-radius: 18px 18px 0 0; }
        body:has(#organigrama-principal, [data-org-ficha-host], [data-admin-directory]) [data-administration-modal="user-details"] .org-user-modal form > div.relative.flex-1 > [x-ref="scroller"] { top: 20px !important; bottom: 0 !important; border-radius: 0; }
        /* Con la primera pestaña activa, la esquina de arriba a la izquierda del bloque blanco va recta para unirse con la pestaña. */
        /* Con otra pestaña activa, la primera pestaña se prolonga 18px hacia abajo (detrás del bloque blanco) con su mismo color, también al pasar el puntero: así el hueco de la esquina redondeada es del color de la pestaña. */
        /* Desvanecido de 20px arriba y abajo del contenido, solo cuando hay más contenido por ver (no aparece de primeras). */
        body:has(#organigrama-principal, [data-org-ficha-host], [data-admin-directory]) [data-administration-modal="user-details"] .org-user-modal.administration-form-panel form { --fade-top: 0px; --fade-bottom: 0px; }
        body:has(#organigrama-principal, [data-org-ficha-host], [data-admin-directory]) [data-administration-modal="user-details"] .org-user-modal.administration-form-panel form[data-fade-top="true"] { --fade-top: 20px; }
        body:has(#organigrama-principal, [data-org-ficha-host], [data-admin-directory]) [data-administration-modal="user-details"] .org-user-modal.administration-form-panel form[data-fade-bottom="true"] { --fade-bottom: 20px; }
        body:has(#organigrama-principal, [data-org-ficha-host], [data-admin-directory]) [data-administration-modal="user-details"] .org-user-modal.administration-form-panel form > div.relative.flex-1 > [x-ref="scroller"] { -webkit-mask-image: linear-gradient(to bottom, transparent 0, #000 var(--fade-top), #000 calc(100% - var(--fade-bottom)), transparent 100%); mask-image: linear-gradient(to bottom, transparent 0, #000 var(--fade-top), #000 calc(100% - var(--fade-bottom)), transparent 100%); }
        body:has(#organigrama-principal, [data-org-ficha-host], [data-admin-directory]) [data-administration-modal="user-details"] .org-user-modal form > div.relative.flex-1 > .administration-form-thumb { margin-top: 20px; }
        body:has(#organigrama-principal, [data-org-ficha-host], [data-admin-directory]) [data-administration-modal="user-details"] .org-user-modal form > div.relative.flex-1 [x-ref="scroller"] > div { padding-top: 0 !important; padding-bottom: 0 !important; }
        /* DISEÑO DE CARPETA: encabezado, pestañas y pie en un gris un poco más marcado (8%) y el contenido en blanco con las esquinas de abajo redondeadas, sin líneas. La pestaña activa es blanca, de lados rectos y esquinas de arriba curvas (20px), y se apoya directo sobre el contenido. Las distancias no cambian (20px entre el título y las pestañas, entre la pestaña y el contenido, y entre el contenido y el pie). */
        body:has(#organigrama-principal, [data-org-ficha-host], [data-admin-directory]) [data-administration-modal="user-details"] .org-user-modal.administration-form-panel header { background-color: color-mix(in srgb, var(--panel-text) 8%, var(--panel-surface)) !important; }
        body:has(#organigrama-principal, [data-org-ficha-host], [data-admin-directory]) [data-administration-modal="user-details"] .org-user-modal.administration-form-panel form > footer { background-color: var(--panel-surface) !important; }
        body:has(#organigrama-principal, [data-org-ficha-host], [data-admin-directory]) [data-administration-modal="user-details"] .org-user-modal.administration-form-panel > header { box-shadow: 0 1px 0 0 color-mix(in srgb, var(--panel-text) 8%, var(--panel-surface)) !important; position: relative; z-index: 1; }
        /* El texto de cada pestaña todas las pestañas miden lo mismo y miden 130px (lo que «Información» con 20px a cada lado); el primer botón va pegado al borde. */
        @keyframes org-tab-pop { from { transform: translateY(5px); } to { transform: translateY(0); } }
        /* Al cambiar de pestaña el contenido sube 6px; nunca aparece desvanecido */
        @keyframes org-section-in { from { transform: translateY(6px); } to { transform: none; } }
        body:has(#organigrama-principal, [data-org-ficha-host], [data-admin-directory]) [data-administration-modal="user-details"] .org-user-modal.administration-form-panel form section[x-show]:not([style*="display: none"]) { animation: org-section-in 240ms ease; }
        /* Pestañas pegadas, una al lado de la otra, cada una con su gris sólido (de más claro a más oscuro hacia la derecha). */
        /* Animación al cambiar de pestaña. */
                                /* En el encabezado y el pie grises, el botón «×», «Cancelar» y la foto no llevan fondo: se ve el gris de atrás (conservan su borde). */
        body:has(#organigrama-principal, [data-org-ficha-host], [data-admin-directory]) [data-administration-modal="user-details"] .org-user-modal.administration-form-panel > header button[aria-label="Cerrar"], body:has(#organigrama-principal, [data-org-ficha-host], [data-admin-directory]) [data-administration-modal="user-details"] .org-user-modal.administration-form-panel > header button[wire\:click="closeUserDetails"], body:has(#organigrama-principal, [data-org-ficha-host], [data-admin-directory]) [data-administration-modal="user-details"] .org-user-modal.administration-form-panel > header .org-form-avatar, body:has(#organigrama-principal, [data-org-ficha-host], [data-admin-directory]) [data-administration-modal="user-details"] .org-user-modal.administration-form-panel form > footer .admin-btn:not(.admin-btn-primary) { background: transparent !important; }
        body:has(#organigrama-principal, [data-org-ficha-host], [data-admin-directory]) [data-administration-modal="user-details"] .org-user-modal.administration-form-panel > header button[aria-label="Cerrar"]:hover, body:has(#organigrama-principal, [data-org-ficha-host], [data-admin-directory]) [data-administration-modal="user-details"] .org-user-modal.administration-form-panel > header button[wire\:click="closeUserDetails"]:hover, body:has(#organigrama-principal, [data-org-ficha-host], [data-admin-directory]) [data-administration-modal="user-details"] .org-user-modal.administration-form-panel form > footer .admin-btn:not(.admin-btn-primary):hover { background: color-mix(in srgb, var(--panel-text) 6%, transparent) !important; }
        /* Al pasar el puntero, los bordes de los campos y de los botones claros no se marcan en negro. */
        body:has(#organigrama-principal, [data-org-ficha-host], [data-admin-directory]) [data-administration-modal="user-details"] .org-user-modal :is(input:not([type="checkbox"]):not([type="radio"]):not([type="hidden"]), select, textarea, .app-date-trigger):hover:not(:focus):not([aria-expanded="true"]), body:has(#organigrama-principal, [data-org-ficha-host], [data-admin-directory]) [data-administration-modal="user-details"] .org-user-modal .admin-btn:not(.admin-btn-primary):hover { border-color: var(--panel-border) !important; }
        /* Flecha abajo en el centro del contenido mientras hay más por ver: indica que se puede desplazar (al hacer clic baja un poco). */
        .org-scroll-hint { position: absolute; left: 50%; bottom: 20px; z-index: 5; display: grid; height: 40px; width: 40px; place-items: center; border: 1px solid var(--panel-border); border-radius: 9999px; background: var(--panel-surface); color: var(--panel-text); box-shadow: 0 0 20px rgba(15, 23, 42, .15); transform: translateX(-50%); animation: org-scroll-hint 1.6s ease-in-out infinite; opacity: 0; visibility: hidden; pointer-events: none; transition: opacity 200ms ease, visibility 0s linear 200ms, background-color 150ms ease; }
        .org-scroll-hint.is-on { opacity: 1; visibility: visible; pointer-events: auto; transition: opacity 200ms ease, visibility 0s, background-color 150ms ease; }
        .org-scroll-hint:hover { background: var(--panel-subtle); }
        @keyframes org-scroll-hint { 0%, 100% { transform: translate(-50%, 0); } 50% { transform: translate(-50%, 5px); } }
        /* La misma flecha arriba (apunta hacia arriba y sube un poco) cuando hay contenido por encima */
        .org-scroll-hint.is-up { top: 20px; bottom: auto; animation-name: org-scroll-hint-up; }
        @keyframes org-scroll-hint-up { 0%, 100% { transform: translate(-50%, 0); } 50% { transform: translate(-50%, -5px); } }
        /* Accesos como directorio: carpetas con flecha para mostrar/ocultar, casilla para marcar todo lo de adentro y líneas guía como un árbol de archivos. */
        /* Árbol de accesos con 20px en todo: [flecha 16px] 20px [casilla] 20px [ícono] 20px [texto de 15px], 20px entre una fila y la siguiente.
           Cada nivel se mete hasta la columna de la casilla de su carpeta; la línea vertical baja del centro de la flecha de la carpeta y termina
           en el último elemento; los apartados (sin flecha) dejan ese hueco para que su casilla quede en su propia columna. */
        .org-tree { padding: 0; }
        .org-tree .org-tree-row { position: relative; display: flex; align-items: center; gap: 20px; min-height: 0; padding: 0; font-size: 15px; line-height: 15px; cursor: default; }
        .org-tree .org-tree-toggle { display: grid; height: 16px; width: 16px; flex-shrink: 0; place-items: center; margin: 0; padding: 0; border-radius: 5px; color: var(--panel-text); }
        .org-tree .org-tree-toggle:hover { background: var(--panel-subtle); }
        .org-tree .org-tree-chevron { height: 16px; width: 16px; transition: transform 200ms ease; }
        .org-tree .org-tree-chevron.is-open { transform: rotate(90deg); }
        .org-tree .org-tree-row > input[type="checkbox"] { margin: 0; }
        .org-tree .org-tree-icon { height: 16px; width: 16px; flex-shrink: 0; color: var(--panel-text); }
        .org-tree .org-tree-label { min-width: 0; flex: 1; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .org-tree .org-tree-root .org-tree-label { font-weight: 600; }
        .org-tree .org-module-count { line-height: 15px; }
        .org-tree .org-pick-text { padding: 0 !important; }
        .org-tree .org-tree-children { position: relative; margin-left: 8px; }
        .org-tree .org-tree-node > .org-tree-children { margin-left: 36px; }
        .org-tree .org-tree-children > :is(.org-tree-node, .org-tree-leaf) { position: relative; padding-top: 20px; }
        .org-tree .org-tree-children > :is(.org-tree-node, .org-tree-leaf)::after { content: ''; position: absolute; left: 0; top: 0; bottom: 0; border-left: 1px solid var(--panel-border); pointer-events: none; }
        .org-tree .org-tree-children > :is(.org-tree-node, .org-tree-leaf):last-child::after { bottom: auto; height: 28px; }
        /* 10px entre las líneas y las flechas/casillas: la línea vertical empieza 10px debajo de la flecha de su carpeta y la horizontal termina 10px antes. */
        .org-tree .org-tree-children > :is(.org-tree-node, .org-tree-leaf):first-child::after { top: 10px; }
        .org-tree .org-tree-children > :is(.org-tree-node, .org-tree-leaf):first-child:last-child::after { height: 18px; }
        .org-tree .org-tree-children > .org-tree-node > .org-tree-row { padding-left: 28px; }
        .org-tree .org-tree-children > .org-tree-node > .org-tree-row::before { content: ''; position: absolute; left: 0; top: 8px; width: 18px; border-top: 1px solid var(--panel-border); pointer-events: none; }
        .org-tree .org-tree-children > label.org-tree-leaf.access-permission-row { align-items: flex-start; margin: 0 !important; padding: 20px 0 0 64px !important; cursor: pointer; }
        .org-tree .org-tree-children > .org-tree-leaf::before { content: ''; position: absolute; left: 0; top: 28px; width: 54px; border-top: 1px solid var(--panel-border); pointer-events: none; }
        /* Etiquetas de la ficha con caja de 15px (sin interlineado extra): entre la etiqueta y su campo quedan exactamente 20px. */
        body:has(#organigrama-principal, [data-org-ficha-host], [data-admin-directory]) [data-administration-modal="user-details"] .org-user-modal label.org-label { line-height: 15px !important; }
        body:has(#organigrama-principal, [data-org-ficha-host], [data-admin-directory]) [data-administration-modal="user-details"] .org-user-modal label.org-delete-label { margin-top: 20px !important; }
        /* Cada fila es un recuadro con solo la casilla, el texto y el contador; la flecha y las líneas van afuera.
           Las líneas horizontales llegan al centro del recuadro y quedan a 10px de la flecha o del recuadro. */
        /* Todos los recuadros del árbol miden lo mismo (47px: 15px arriba y abajo, texto de 15px y borde), con la casilla centrada.
           La descripción de cada apartado ya no ocupa lugar: aparece en una burbuja al pasar el puntero. */
        .org-tree .org-tree-box, .org-tree .org-tree-leaf .org-tree-box { height: 47px; align-items: center !important; box-sizing: border-box; }
        .org-tree .org-tree-box > input[type="checkbox"] { height: 15px !important; width: 15px !important; margin: 0 !important; }
        .org-tree .org-tree-box .org-pick-name { line-height: 15px !important; }
        .org-tree .org-tree-box[data-tip] { position: relative; }
        .org-tree .org-tree-box[data-tip]::after { content: attr(data-tip); position: absolute; left: 20px; right: 20px; bottom: calc(100% + 10px); z-index: 30; width: max-content; max-width: calc(100% - 40px); padding: 15px 20px; border-radius: 14px; background: var(--panel-text); color: var(--panel-surface); font-size: 15px; font-weight: 400; line-height: 18px; white-space: normal; box-shadow: 0 10px 30px rgba(15, 23, 42, .2); opacity: 0; visibility: hidden; transform: translateY(4px); transition: opacity 150ms ease, transform 150ms ease, visibility 0s linear 150ms; pointer-events: none; }
        .org-tree .org-tree-box[data-tip]::before { content: ''; position: absolute; left: 30px; bottom: calc(100% + 4px); z-index: 31; border: 6px solid transparent; border-top-color: var(--panel-text); border-bottom: 0; opacity: 0; visibility: hidden; transition: opacity 150ms ease, visibility 0s linear 150ms; pointer-events: none; }
        .org-tree .org-tree-box[data-tip]:hover::after, .org-tree .org-tree-box[data-tip]:hover::before { opacity: 1; visibility: visible; transform: none; transition: opacity 150ms ease, transform 150ms ease, visibility 0s; }
        /* 10px entre la flecha y el recuadro. */
        .org-tree .org-tree-row:has(> .org-tree-toggle) { gap: 10px; }
        .org-tree .org-tree-box { display: flex; min-width: 0; flex: 1; align-items: center; gap: 20px; padding: 15px 20px; border: 1px solid var(--panel-border); border-radius: 18px; background: var(--panel-surface); }
        .org-tree .org-tree-leaf .org-tree-box { align-items: flex-start; transition: background-color 150ms ease; }
        .org-tree .org-tree-leaf:hover .org-tree-box { background: var(--panel-subtle); }
        .org-tree .org-tree-children > label.org-tree-leaf.access-permission-row { align-items: stretch; padding: 20px 0 0 28px !important; }
        .org-tree .org-tree-children > .org-tree-node > .org-tree-row::before { top: 50%; width: 18px; }
        .org-tree .org-tree-children > label.org-tree-leaf.access-permission-row::before { top: calc(50% + 10px); width: 18px; }
        .org-tree .org-tree-children > .org-tree-node:last-child::after { height: calc(20px + 24px); }
        .org-tree .org-tree-children > label.org-tree-leaf.access-permission-row:last-child::after { height: calc(50% + 10px); }
        .org-tree .org-tree-children > :is(.org-tree-node, .org-tree-leaf):first-child::after { top: -5px; }
        .org-tree .org-tree-children > .org-tree-node:first-child:last-child::after { height: calc(25px + 24px); }
        .org-tree .org-tree-children > label.org-tree-leaf.access-permission-row:first-child:last-child::after { height: calc(50% + 15px); }
        /* Pestaña Eliminar: las dos opciones son recuadros como las filas de Accesos (47px, borde redondeado) con una casilla redonda. */
        .org-delete-option { display: flex; height: 47px; min-width: 0; align-items: center; gap: 20px; padding: 0 20px; border: 1px solid var(--panel-border); border-radius: 18px; background: var(--panel-surface); color: var(--panel-text); font-size: 15px; line-height: 15px; text-align: left; transition: background-color 150ms ease, border-color 150ms ease; }
        .org-delete-option:hover { background: color-mix(in srgb, var(--panel-text, #000) 5%, var(--panel-surface, #fff)); }
        /* Opción elegida: cambia de color, el borde se queda gris */
        .org-delete-option.is-on { background: color-mix(in srgb, var(--panel-text, #000) 5%, var(--panel-surface, #fff)); }
        .org-delete-option .org-delete-radio { position: relative; height: 15px; width: 15px; flex-shrink: 0; border: 1.5px solid var(--panel-text); border-radius: 9999px; }
        .org-delete-option.is-on .org-delete-radio::after { content: ''; position: absolute; inset: 2.5px; border-radius: 9999px; background: var(--panel-text); }
        body:has(#organigrama-principal, [data-org-ficha-host], [data-admin-directory]) [data-administration-modal="user-details"] .org-user-modal .org-delete-option span { font-weight: inherit !important; }
        /* Renglón de 20px en los textos recortados (opciones de Eliminar y filas de Accesos) para que no se corten las letras con colita (g, p, y); el recuadro sigue midiendo 47px. */
        body:has(#organigrama-principal, [data-org-ficha-host], [data-admin-directory]) [data-administration-modal="user-details"] .org-user-modal :is(.org-delete-option span, .org-tree .org-tree-label, .org-tree .org-tree-box .org-pick-name) { line-height: 20px !important; }
        /* «Quitar del organigrama» en el pie mide lo que su texto. */
        body:has(#organigrama-principal, [data-org-ficha-host], [data-admin-directory]) [data-administration-modal="user-details"] .org-user-modal footer .org-foot-btn.org-foot-auto { width: auto !important; min-width: 160px !important; flex: 0 0 auto !important; white-space: nowrap; }
        /* Los desplegables «Selección» y «Vista» no suman margen propio: solo los 20px de su contenedor. */
        body:has(#organigrama-principal, [data-org-ficha-host], [data-admin-directory]) [data-administration-modal="user-details"] .org-user-modal .org-access-actions-btn { margin: 0 !important; }
        /* Desplegable «Acciones rápidas»: el botón tiene el formato de los campos y el menú ocupa el mismo ancho. */
        body:has(#organigrama-principal, [data-org-ficha-host], [data-admin-directory]) [data-administration-modal="user-details"] .org-user-modal .org-access-actions-btn { display: flex !important; align-items: center; gap: 20px; cursor: pointer; }
        .org-access-actions .org-access-actions-menu { left: 0; right: 0; width: auto; }
        /* Jefe directo / Subordinados: la lista no ocupa espacio; se despliega bajo el buscador al hacer clic en él y se cierra al hacer clic fuera. */
        .org-search-filter .org-pick-drop { position: absolute !important; left: 0; right: 0; top: calc(100% + 10px); z-index: 25; margin: 0 !important; background: var(--panel-surface) !important; box-shadow: 0 0 30px rgba(15, 23, 42, .12); }
        body:has(#organigrama-principal, [data-org-ficha-host], [data-admin-directory]) [data-administration-modal="user-details"] .org-pick-summary { margin-top: 20px; line-height: 20px; }
        /* Buscador con filtro: el campo ocupa el ancho disponible y a su derecha va el botón de filtro (Todos / Marcados / Sin marcar), igual que en el directorio. */
        .org-search-filter { display: flex; align-items: flex-end; gap: 20px; }
        .org-search-filter > input { flex: 1 1 auto; min-width: 0; }
        body:has(#organigrama-principal, [data-org-ficha-host], [data-admin-directory]) [data-administration-modal="user-details"] .org-user-modal .org-search-filter .org-filter-btn { flex: none; width: 200px; height: 47px !important; justify-content: space-between; gap: 15px; margin: 0 !important; }
        body:has(#organigrama-principal, [data-org-ficha-host], [data-admin-directory]) [data-administration-modal="user-details"] .org-user-modal .org-search-filter .org-filter-btn.is-filtered { background-color: color-mix(in srgb, var(--panel-text, #000) 5%, var(--panel-surface, #fff)) !important; }
        .org-search-filter .org-filter-menu { width: 200px; }
        /* Foto y portada: en celular una debajo de otra; desde 640px en dos columnas parejas, cada pieza en su renglón (sin huecos dobles cuando falta alguna) */
        .adm-img-grid { display: grid; grid-template-columns: minmax(0, 1fr); row-gap: 20px; }
        .adm-img-grid > *:not(#_):not(#_):not(#_) { margin: 0 !important; }
        @media (min-width: 640px) {
            .adm-img-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); column-gap: 20px; row-gap: 0; }
            .adm-img-grid > *:not(#_):not(#_):not(#_):not(#_) { grid-column: var(--c); grid-row: var(--r); margin-top: 20px !important; }
            .adm-img-grid > [style*="--r: 1;"]:not(#_):not(#_):not(#_):not(#_) { margin-top: 0 !important; }
            .adm-img-grid > .adm-img-note { align-self: center; }
        }
        /* Si abajo no cabe la lista (o el menú del filtro), se abre hacia arriba: nunca se corta ni alarga el desplazamiento del panel */
        .org-search-filter :is(.org-pick-drop, .org-filter-menu).is-up:not(#_) { top: auto !important; bottom: calc(47px + 10px) !important; }
        @media (max-width: 639.98px) { .org-search-filter .org-pick-drop.is-up:not(#_) { bottom: calc(47px + 20px + 47px + 10px) !important; } }
        @media (max-width: 639.98px) {
            .org-search-filter { flex-direction: column; align-items: stretch; }
            body:has(#organigrama-principal, [data-org-ficha-host], [data-admin-directory]) [data-administration-modal="user-details"] .org-user-modal .org-search-filter .org-filter-btn { width: 100%; }
            .org-search-filter .org-filter-menu { left: 0; width: auto; }
        }
        .org-filter-menu { position: absolute; right: 0; top: calc(100% + 10px); z-index: 30; width: 220px; overflow: hidden; border: 1px solid var(--panel-border); border-radius: 18px; background: var(--panel-surface); box-shadow: 0 0 30px rgba(15, 23, 42, .12); }
        body:has(#organigrama-principal, [data-org-ficha-host], [data-admin-directory]) [data-administration-modal="user-details"] .org-user-modal .org-filter-menu .org-filter-option { display: flex !important; width: 100%; height: auto !important; align-items: center; justify-content: space-between; gap: 20px; padding: 15px 20px !important; border: 0 !important; border-radius: 0 !important; background: transparent; color: var(--panel-text) !important; text-align: left; font-size: 15px; line-height: 18px !important; transition: background-color 150ms ease; }
        body:has(#organigrama-principal, [data-org-ficha-host], [data-admin-directory]) [data-administration-modal="user-details"] .org-user-modal .org-filter-menu .org-filter-option:is(:hover, [aria-selected="true"]) { background: var(--panel-subtle); }
        /* Casillas con las esquinas redondeadas. */
        [data-administration-modal="user-details"] input[type="checkbox"] { border-radius: 5px !important; }
        /* Casillas en negro (en blanco en el tema oscuro). */
        [data-administration-modal="user-details"] input[type="checkbox"] { accent-color: #000 !important; color: #000 !important; }
        html.module-dark-theme [data-administration-modal="user-details"] input[type="checkbox"] { accent-color: #fff !important; color: #52525b !important; }
        .org-module-toggle { display: flex; width: 100%; align-items: center; gap: 20px; padding: 15px 20px; background: var(--panel-subtle); color: var(--panel-text); font-size: 15px; font-weight: 600; line-height: 20px; text-align: left; transition: background-color 150ms ease; }
        .org-module-toggle:hover { background: var(--panel-hover, var(--panel-subtle)); }
        .org-module-count { display: grid; flex-shrink: 0; grid-template-columns: 20px auto 20px; column-gap: 5px; line-height: 20px; font-weight: 400; color: var(--org-muted, #71717a); }
        .org-module-count > :first-child { text-align: right; }
        .org-module-count > :last-child { text-align: left; }
        .org-module-toggle .org-module-chevron { height: 15px !important; width: 15px !important; }
        .org-module-chevron { transition: transform 150ms ease; }
        .org-module-chevron.is-open { transform: rotate(180deg); }
        :is(.org-user-modal, body:has(#organigrama-principal, [data-org-ficha-host], [data-admin-directory]) [data-administration-modal] .administration-form-panel) .org-pick-row:has(input:checked) .org-pick-name { color: #000000 !important; }
        html.module-dark-theme :is(.org-user-modal, body:has(#organigrama-principal, [data-org-ficha-host], [data-admin-directory]) [data-administration-modal] .administration-form-panel) .org-pick-row:has(input:checked) .org-pick-name { color: #ffffff !important; }
        /* Los errores van en la ventana emergente de arriba al centro: dentro del formulario no se repiten */
        .org-user-modal p.text-red-600, body:has(#organigrama-principal, [data-org-ficha-host]) [data-administration-modal] p.text-red-600 { display: none !important; }
        :is(.org-user-modal, body:has(#organigrama-principal, [data-org-ficha-host], [data-admin-directory]) [data-administration-modal] .administration-form-panel) footer button.org-delete-btn.org-delete-btn { border-color: #dc2626 !important; background: #dc2626 !important; color: #fff !important; }
        :is(.org-user-modal, body:has(#organigrama-principal, [data-org-ficha-host], [data-admin-directory]) [data-administration-modal] .administration-form-panel) footer button.org-delete-btn.org-delete-btn:hover { opacity: .85; }
        /* Botón de eliminar en el pie: como los demás botones, en rojo */
        .org-user-modal .org-delete-btn { padding: 15px 20px; border: 1px solid #dc2626; border-radius: 18px; background: #dc2626; color: #fff; line-height: 1.3; transition: opacity 150ms ease; }
        .org-user-modal .org-delete-btn:hover { opacity: .85; }
        .org-user-modal .org-choice p { color: var(--org-muted); line-height: 20px; }

        /* Entrada fluida: el árbol aparece ya centrado (si el script no corre, aparece igual a los 2 s) y los paneles suben
           10px mientras aparecen, en cascada y rápido */
        #org-tree-wrapper { opacity: 0; transition: opacity 260ms ease-out; animation: org-show-late 0s 2s forwards; }
        .org-ready #org-tree-wrapper { opacity: 1; animation: none; }
        @keyframes org-show-late { to { opacity: 1; } }
        @keyframes org-rise { from { opacity: 0; translate: 0 10px; } to { opacity: 1; translate: 0 0; } }
        .org-toolbar, .org-side { animation: org-rise 320ms cubic-bezier(.16, 1, .3, 1) both; }
        /* Anchos de los paneles laterales: la ficha de usuario necesita 600px para que quepa su subtítulo; «Personas sin asignar» es más angosto. */
        :root { --org-drawer-w: 600px; --org-side-w: 480px; }
        .org-toolbar { animation-delay: 60ms; }
        /* Paneles laterales («Personas sin asignar» y ficha de usuario): entran deslizándose de derecha a izquierda, sin aparecer de golpe. */
        @keyframes org-slide-in { from { transform: translate3d(100%, 0, 0); } to { transform: translate3d(0, 0, 0); } }
        @keyframes org-fade-in { from { opacity: 0; } to { opacity: 1; } }
        .org-side { animation: org-slide-in 420ms cubic-bezier(.16, 1, .3, 1) both !important; animation-delay: 0ms !important; }
        [data-administration-modal="user-details"] { animation: org-fade-in 240ms ease both; }
        /* La ficha arranca fuera de la pantalla y se desliza cuando ya terminó de armarse (si arrancara antes, el navegador ocupado la mostraría ya puesta, de golpe). */
        [data-administration-modal="user-details"] > .org-user-modal { transform: translate3d(100%, 0, 0); transition: transform 300ms cubic-bezier(.16, 1, .3, 1); }
        [data-administration-modal="user-details"] > .org-user-modal.org-in { transform: translate3d(0, 0, 0); }
        @media (prefers-reduced-motion: reduce) {
            #org-tree-wrapper { transition: none; }
            .org-toolbar, .org-side, [data-administration-modal="user-details"] { animation: none !important; }
            [data-administration-modal="user-details"] > .org-user-modal { transition: none !important; }
        }
        /* Pantallas angostas: la barra va abajo (en dos filas: campos arriba y botones abajo), los menús se abren hacia arriba
           y el panel de «Sin asignar» queda encima del árbol sin tapar la barra */
        @media (max-width: 1023px) {
            .org-toolbar { top: auto !important; bottom: 20px; left: 20px; right: 20px !important; flex-wrap: wrap; justify-content: flex-end; }
            .org-toolbar > div:not(.relative):first-child, .org-toolbar > div.w-\[240px\] { flex: 1 1 200px; }
            .org-drop { top: auto !important; bottom: calc(100% + 10px) !important; }
        }

        /* Estilo para el contenedor en modo fullscreen */
        body.org-chart-fullscreen {
            overflow: hidden;
        }
        body.org-chart-fullscreen #org-tree-container {
            position: fixed !important;
            inset: 0 !important;
            z-index: 9000 !important;
            /* El Organigrama ya va sin el zoom de la app, así que ocupa la ventana completa con 100vw x 100vh */
            width: 100vw !important;
            max-height: none !important;
            height: 100vh !important;
            border-radius: 0 !important;
            border: none !important;
            padding: 0 !important;
        }

        /* Botón fullscreen: cuadrado y sin contorno azul en hover/focus */
        #fullscreen-toggle {
            outline: none !important;
            box-shadow: none !important;
            border: 1px solid var(--panel-border);
            width: 47px;
            height: 47px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 0.5rem;
            background-color: var(--panel-surface);
            color: var(--panel-text);
            transition: background-color 0.2s;
        }
        #fullscreen-toggle:hover,
        #fullscreen-toggle:focus,
        #fullscreen-toggle:active {
            outline: none !important;
            box-shadow: none !important;
            border-color: var(--panel-border);
            background-color: var(--panel-hover, var(--panel-subtle));
        }
        #fullscreen-toggle svg {
            width: 24px;
            height: 24px;
            color: var(--panel-text);
        }

        /* Contenedor del mensaje sin datos ocupa todo el espacio */
        .org-tree-empty {
            display: flex;
            align-items: center;
            justify-content: center;
            width: 100%;
            height: 100%;
            min-height: 400px;
            color: #6b7280;
            font-size: 15px;
            text-align: center;
        }
        .organization-module-card {
            opacity: var(--carousel-opacity, 1);
            transform: translate3d(var(--carousel-edge-shift, 0px), 0, var(--carousel-depth, 0px)) scale(var(--carousel-scale, 1)) rotateY(var(--carousel-rotation, 0deg));
            transform-origin: center center;
            transform-style: preserve-3d;
            transition: transform 90ms linear, opacity 90ms linear;
            flex: 0 0 390px;
            width: 390px;
            min-width: 390px !important;
            max-width: 390px;
            border-radius: 10px !important;
            box-shadow: none;
            background-color: rgba(255, 255, 255, 0.48) !important;
            background-image:
                linear-gradient(135deg, rgba(255, 255, 255, 0.68), rgba(255, 255, 255, 0.24) 48%, rgba(255, 255, 255, 0.50)),
                radial-gradient(circle, rgba(26, 58, 107, 0.13) 0.7px, transparent 0.8px);
            background-size: 100% 100%, 11px 11px;
            background-position: 0 0;
            backdrop-filter: blur(14px) saturate(135%);
            -webkit-backdrop-filter: blur(14px) saturate(135%);
            scroll-snap-align: center;
            cursor: default !important;
        }
        .organization-carousel-frame {
            container-type: inline-size;
            justify-content: stretch;
            min-width: 777px;
        }
        .organization-card-carousel {
            flex: 1 1 auto;
            width: 100%;
            max-width: none;
            padding-inline: max(0px, calc((100% - 390px) / 2));
            scrollbar-width: none;
            scroll-behavior: auto;
            scroll-snap-type: none;
            perspective: 1400px;
            perspective-origin: center center;
            touch-action: pan-y;
            overscroll-behavior-x: none;
        }
        .organization-card-carousel::-webkit-scrollbar {
            display: none;
        }
        .organization-module-card footer button {
            width: 100%;
            height: 100%;
            min-height: 52px;
            cursor: pointer;
            touch-action: manipulation;
            user-select: none;
            -webkit-tap-highlight-color: transparent;
        }

        /* Tema oscuro: misma paleta que Reportes de soporte. El fondo de la pantalla es el de la página
           (sin bloque blanco ni pastilla oscura en el encabezado), los textos azul oscuro pasan al azul claro
           y las líneas y campos usan el gris de las demás pantallas. */
        html.module-dark-theme #main-content div.administration-monochrome {
            --administration-field-border: #3f3f46;
            background-color: var(--panel-page) !important;
        }
        html.module-dark-theme #main-content .administration-monochrome section.m-0,
        html.module-dark-theme #main-content .administration-monochrome section.m-0 > div {
            background-color: transparent !important;
        }
        html.module-dark-theme #main-content .administration-monochrome [class~="text-[#1A3A6B]"],
        html.module-dark-theme #main-content .administration-monochrome [class~="hover:text-[#1A3A6B]"]:hover {
            color: #6aa9ff !important;
        }
        html.module-dark-theme #main-content .administration-monochrome [class~="text-[#1A3A6B]"][class~="hover:text-black"]:hover {
            color: #fafafa !important;
        }
        html.module-dark-theme #main-content .administration-monochrome [class~="hover:text-red-600"]:hover {
            color: #f87171 !important;
        }
        html.module-dark-theme #main-content .administration-monochrome [class~="text-emerald-700"] {
            color: #4ade80 !important;
        }
        html.module-dark-theme #main-content .administration-monochrome [class*="border-[#d4d4d8]"] {
            border-color: #3f3f46 !important;
        }
        html.module-dark-theme #main-content .administration-monochrome [class*="bg-zinc-100"] {
            background-color: #202023 !important;
        }
        html.module-dark-theme #main-content .administration-monochrome [class~="hover:bg-zinc-50"] {
            background-color: #18181b !important;
        }
        html.module-dark-theme #main-content .administration-monochrome [class~="hover:bg-zinc-50"]:hover {
            background-color: #26262b !important;
        }
    </style>
    @endpush

    @unless ($fichaOnly)
    <div class="w-full">
    <main x-ref="scaledMain" class="flex w-full min-w-0 flex-col {{ $orgChartPage ? 'gap-0 p-0' : 'gap-[50px] p-[20px] sm:p-[50px]' }}">
    <!-- Cabecera: mismo patrón que el inicio (en el organigrama no se muestra: el título va en un panel flotante) -->
    <section data-page-header @class(['flex min-h-[75px] shrink-0 flex-wrap items-center justify-between gap-x-[20px] gap-y-[15px]', '!hidden' => $orgChartPage || $canManageOrganization])>
        <div class="flex min-w-0 max-w-full items-center gap-[15px]">
            <span class="panel-surface panel-border panel-text grid h-[50px] w-[50px] shrink-0 place-items-center rounded-xl border">
                <svg class="h-[30px] w-[30px]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19.128a9.38 9.38 0 0 0 2.625.372 9.337 9.337 0 0 0 4.121-.952 4.125 4.125 0 0 0-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 0 1 8.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0 1 11.964-3.07M12 6.375a3.375 3.375 0 1 1-6.75 0 3.375 3.375 0 0 1 6.75 0Zm8.25 2.25a2.625 2.625 0 1 1-5.25 0 2.625 2.625 0 0 1 5.25 0Z" /></svg>
            </span>
            <div class="min-w-0">
                <h1 class="panel-accent break-words text-xl font-normal leading-none tracking-tight">{{ $orgChartPage ? 'Organigrama' : 'Administración' }}</h1>
                <p class="mt-[15px] leading-none">{{ $orgChartPage ? 'Estructura jerárquica: líneas de mando y niveles de supervisión.' : 'Gestiona colaboradores, roles, permisos y la estructura organizacional.' }}</p>
            </div>
        </div>
        <div class="w-full min-w-0 lg:w-auto lg:text-right">
            <p class="panel-accent leading-none">Organización</p>
            <p class="mt-[15px] flex items-center gap-[10px] leading-none lg:justify-end"><span class="h-2 w-2 shrink-0 rounded-full bg-emerald-500"></span>Sincronizado en tiempo real</p>
        </div>
    </section>

    <section class="hidden">
            @if (false)
        <div x-show="administrationView === 'carousel'" class="organization-carousel-frame relative mt-[36px] flex w-full items-center" x-data="{ move(direction) { window.organizationCarouselMove($refs.track, direction) } }">
            <button type="button" @click="move(-1)" class="absolute left-0 top-1/2 z-30 flex h-12 w-12 -translate-y-1/2 items-center justify-center rounded-full bg-[#1A3A6B] text-white focus:outline-none focus:ring-0" aria-label="Ver tarjetas anteriores">
                <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="m15 18-6-6 6-6" /></svg>
            </button>
            <div x-ref="track" data-organization-sortable role="menu" aria-label="Opciones de administración" class="organization-card-carousel flex min-w-0 flex-1 flex-nowrap gap-5 overflow-x-auto" style="align-items: flex-start;">
            @if ($canManageUsers)
                <article data-organization-module="users" class="organization-module-card flex h-[520px] w-full min-w-[350px] cursor-grab flex-col overflow-hidden rounded-[22px] bg-white active:cursor-grabbing">
                    <header class="grid h-[108px] shrink-0 grid-cols-[minmax(0,1fr)_auto] items-center gap-[20px] bg-[#1A3A6B] px-[24px]">
                            <div class="flex min-w-0 items-center gap-[15px]">
                                <span class="flex h-[52px] w-[52px] shrink-0 items-center justify-center rounded-2xl border border-white/15 bg-white/10 text-white"><x-feathericon-users class="h-6 w-6" /></span>
                                <div class="min-w-0">
                                    <h2 class="truncate text-[21px] font-bold leading-none text-white">Usuarios</h2>
                                    <p class="mt-[8px] whitespace-nowrap text-[13px] font-medium text-[#C9E1FF]">Aprovisionamiento</p>
                                </div>
                            </div>
                            <span class="whitespace-nowrap rounded-lg border border-emerald-300/40 bg-emerald-500/20 px-3 py-1.5 text-[12px] font-semibold text-emerald-100"><span class="mr-1.5 inline-block h-2 w-2 rounded-full bg-emerald-400"></span>{{ $onlineUserCount }} en línea</span>
                    </header>

                    <div class="flex min-h-0 flex-1 flex-col gap-[20px] p-[24px]">
                        <p class="text-[14px] font-medium leading-[1.75] text-[#1F4677]">Crea colaboradores y administra sus accesos, cuentas y perfiles laborales en tiempo real.</p>

                        <div class="flex flex-col gap-[20px]">
                            <div class="grid min-w-0 grid-cols-[auto_minmax(0,1fr)] items-center gap-[15px]">
                                <div class="flex shrink-0 -space-x-2">
                                    @foreach ($recentOrganizationUsers as $recentUser)
                                        @php
                                            $recentNameParts = array_values(array_filter(preg_split('/\s+/', trim($recentUser->name.' '.$recentUser->last_name))));
                                            $recentInitials = collect(array_slice($recentNameParts, 0, 2))->map(fn ($part) => mb_strtoupper(mb_substr($part, 0, 1)))->implode('');
                                        @endphp
                                        <span class="flex h-9 w-9 items-center justify-center rounded-full border-2 border-white bg-[#1A3A6B] text-[11px] font-bold text-white" title="{{ trim($recentUser->name.' '.$recentUser->last_name) }}">{{ $recentInitials ?: '?' }}</span>
                                    @endforeach
                                    @if (($totalUsers ?? 0) > $recentOrganizationUsers->count())
                                        <span class="flex h-9 min-w-9 items-center justify-center rounded-full border-2 border-white bg-[#DCEAFF] px-1 text-[11px] font-bold text-[#1A3A6B]">+{{ ($totalUsers ?? 0) - $recentOrganizationUsers->count() }}</span>
                                    @endif
                                </div>
                                <div class="min-w-0"><strong class="block truncate text-[14px] text-[#102A52]">{{ $totalRoles ?? 0 }} roles configurados</strong><span class="mt-[5px] block truncate text-[12px] font-medium text-[#55749D]">Última alta {{ $lastOrganizationUserCreatedAt ? $lastOrganizationUserCreatedAt->locale('es')->diffForHumans() : 'sin registro' }}</span></div>
                            </div>
                            <div class="grid grid-cols-3 gap-[8px]">
                                @forelse ($organizationAreaUserCounts as $areaUserCount)
                                    <span class="truncate rounded-lg border border-[#B7CEEA] bg-[#EEF5FF] px-[10px] py-[9px] text-center text-[11px] font-medium uppercase text-[#1F4D86]" title="{{ $areaUserCount->users_count }} {{ $areaUserCount->name }}">{{ $areaUserCount->users_count }} {{ $areaUserCount->name }}</span>
                                @empty
                                    <span class="col-span-3 rounded-lg border border-[#B7CEEA] bg-[#EEF5FF] px-[10px] py-[9px] text-center text-[11px] font-medium text-[#1F4D86]">Sin áreas asignadas</span>
                                @endforelse
                            </div>
                        </div>
                    </div>

                    <footer class="grid h-[72px] shrink-0 grid-cols-3 bg-[#1A3A6B] px-[10px] py-[10px]">
                        <button type="button" wire:click="openUserManagement('crear')" class="inline-flex min-w-0 items-center justify-center gap-[10px] rounded-lg px-[10px] text-[13px] font-semibold text-white focus:outline-none focus:ring-0">
                            <svg class="h-[17px] w-[17px] shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 5v14M5 12h14" /></svg>
                            <span>Crear</span>
                        </button>
                        <button type="button" wire:click="openUserManagement('editar')" class="inline-flex min-w-0 items-center justify-center gap-[10px] rounded-lg px-[10px] text-[13px] font-semibold text-white focus:outline-none focus:ring-0">
                            <svg class="h-[16px] w-[16px] shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="m15 5 4 4L8 20H4v-4L15 5z" /></svg>
                            <span>Editar</span>
                        </button>
                        <button type="button" wire:click="openUserManagement('eliminar')" class="inline-flex min-w-0 items-center justify-center gap-[10px] rounded-lg px-[10px] text-[13px] font-semibold text-white focus:outline-none focus:ring-0">
                            <svg class="h-[16px] w-[16px] shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M5 7h14M9 7V4h6v3m-8 0 1 13h8l1-13M10 11v5m4-5v5" /></svg>
                            <span>Eliminar</span>
                        </button>
                    </footer>
                </article>
            @endif

            @if ($canManageRoles)
                <article data-organization-module="roles" class="organization-module-card flex h-[520px] w-full min-w-[350px] cursor-grab flex-col overflow-hidden rounded-[22px] bg-white active:cursor-grabbing">
                    <header class="grid h-[108px] shrink-0 grid-cols-[minmax(0,1fr)_auto] items-center gap-[20px] bg-[#1A3A6B] px-[24px]">
                        <div class="flex min-w-0 items-center gap-[15px]">
                            <span class="flex h-[52px] w-[52px] shrink-0 items-center justify-center rounded-2xl border border-white/15 bg-white/10 text-white"><x-feathericon-lock class="h-6 w-6" /></span>
                            <div class="min-w-0"><h2 class="truncate text-[21px] font-bold leading-none text-white">Roles</h2><p class="mt-[8px] whitespace-nowrap text-[13px] font-medium text-[#C9E1FF]">Responsabilidades</p></div>
                        </div>
                        <span class="whitespace-nowrap rounded-lg border border-white/15 bg-white/10 px-3 py-1.5 text-[12px] font-semibold text-white">{{ $totalRoles ?? 0 }} perfiles</span>
                    </header>
                    <div class="flex min-h-0 flex-1 flex-col gap-[20px] p-[24px]">
                        <p class="text-[14px] font-medium leading-[1.75] text-[#1F4677]">Define responsabilidades, alcances jerárquicos y niveles de acceso para cada perfil.</p>
                        <div class="space-y-[10px]">
                            @forelse ($organizationRoleUserCounts as $listedRole)
                                <div class="flex min-w-0 items-center gap-3" title="{{ $listedRole->role }}: {{ $listedRole->users_count }} personas">
                                    <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-[#1A3A6B] text-[11px] font-bold text-white">{{ mb_strtoupper(mb_substr($listedRole->role, 0, 2)) }}</span>
                                    <div class="min-w-0 flex-1"><div class="flex items-center justify-between gap-2 text-[11px] font-semibold text-[#1F4D86]"><span class="truncate uppercase">{{ $listedRole->role }}</span><span>{{ $listedRole->users_count }} pers.</span></div><div class="mt-1.5 h-1.5 overflow-hidden rounded-full bg-[#DCE9F8]"><span class="block h-full rounded-full bg-[#4C78B2]" style="width: {{ min(100, max(14, $listedRole->users_count * 10)) }}%"></span></div></div>
                                </div>
                            @empty
                                <span class="block rounded-lg border border-dashed border-[#B7CEEA] px-[12px] py-[10px] text-center text-[11px] font-medium text-[#1F4D86]">Sin perfiles configurados</span>
                            @endforelse
                        </div>
                        @if ($roles->count() > 4)<p class="text-[12px] font-semibold text-[#55749D]">+{{ $roles->count() - 4 }} perfiles adicionales</p>@endif
                    </div>
                    <footer class="grid h-[72px] shrink-0 grid-cols-3 bg-[#1A3A6B] px-[10px] py-[10px]">
                        <button type="button" wire:click="openRoleManagement('crear')" class="inline-flex items-center justify-center gap-[10px] rounded-lg px-[10px] text-[13px] font-semibold text-white focus:outline-none"><span class="text-[18px] font-normal">+</span><span>Crear</span></button>
                        <button type="button" wire:click="openRoleManagement('editar')" class="inline-flex items-center justify-center gap-[10px] rounded-lg px-[10px] text-[13px] font-semibold text-white focus:outline-none"><svg class="h-[16px] w-[16px]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="m15 5 4 4L8 20H4v-4L15 5z" /></svg><span>Editar</span></button>
                        <button type="button" wire:click="openRoleManagement('eliminar')" class="inline-flex items-center justify-center gap-[10px] rounded-lg px-[10px] text-[13px] font-semibold text-white focus:outline-none"><svg class="h-[16px] w-[16px]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M5 7h14M9 7V4h6v3m-8 0 1 13h8l1-13M10 11v5m4-5v5" /></svg><span>Eliminar</span></button>
                    </footer>
                </article>
            @endif

            <article data-organization-module="positions" class="organization-module-card flex h-[520px] w-full min-w-[350px] cursor-grab flex-col overflow-hidden rounded-[22px] bg-white active:cursor-grabbing">
                <header class="grid h-[108px] shrink-0 grid-cols-[minmax(0,1fr)_auto] items-center gap-[20px] bg-[#1A3A6B] px-[24px]">
                    <div class="flex min-w-0 items-center gap-[15px]">
                        <span class="flex h-[52px] w-[52px] shrink-0 items-center justify-center rounded-2xl border border-white/15 bg-white/10 text-white"><svg class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M3 21h18M5 21V7l7-4 7 4v14M9 21v-6h6v6" /></svg></span>
                        <div class="min-w-0"><h2 class="truncate text-[21px] font-bold leading-none text-white">Puestos</h2><p class="mt-[8px] whitespace-nowrap text-[13px] font-medium text-[#C9E1FF]">Estructura operativa</p></div>
                    </div>
                    <span class="whitespace-nowrap rounded-lg border border-white/15 bg-white/10 px-3 py-1.5 text-[12px] font-semibold text-white">{{ $jobPositions->count() }} definidos</span>
                </header>
                <div class="flex min-h-0 flex-1 flex-col gap-[20px] p-[24px]">
                    <p class="text-[14px] font-medium leading-[1.75] text-[#1F4677]">Crea y organiza los puestos operativos, junto con su modalidad de compensación.</p>
                    <div class="relative space-y-[9px] pl-[18px] before:absolute before:bottom-2 before:left-[6px] before:top-2 before:w-px before:bg-[#B7CEEA]">
                        @forelse ($organizationPositionUserCounts as $listedPosition)
                            <div class="relative flex min-w-0 items-center gap-3 rounded-lg bg-[#EEF5FF]/80 px-3 py-[9px] text-[11px] text-[#1F4D86] before:absolute before:-left-[17px] before:h-[11px] before:w-[11px] before:rounded-full before:border-[3px] before:border-[#F7FAFE] before:bg-[#4C78B2]" title="{{ $listedPosition->name }}: {{ $listedPosition->users_count }} personas"><span class="flex-1 truncate font-semibold uppercase">{{ $listedPosition->name }}</span><span class="rounded-full bg-white px-2 py-0.5 font-bold text-[#102A52]">{{ $listedPosition->users_count }}</span></div>
                        @empty
                            <span class="block rounded-lg border border-dashed border-[#B7CEEA] px-[12px] py-[10px] text-center text-[11px] font-medium text-[#1F4D86]">Sin puestos configurados</span>
                        @endforelse
                    </div>
                    @if ($jobPositions->count() > 4)<p class="text-[12px] font-semibold text-[#55749D]">+{{ $jobPositions->count() - 4 }} puestos adicionales</p>@endif
                </div>
                <footer class="grid h-[72px] shrink-0 grid-cols-3 bg-[#1A3A6B] px-[10px] py-[10px]">
                    <button type="button" aria-label="Agregar Puesto Operativo" wire:click="openJobPositionModal('crear')" class="inline-flex items-center justify-center gap-[10px] rounded-lg px-[10px] text-[13px] font-semibold text-white focus:outline-none focus:ring-0"><span class="text-[18px] font-normal">+</span><span>Crear</span></button>
                    <button type="button" wire:click="openJobPositionModal('editar')" class="inline-flex items-center justify-center gap-[10px] rounded-lg px-[10px] text-[13px] font-semibold text-white focus:outline-none focus:ring-0"><svg class="h-[16px] w-[16px]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="m15 5 4 4L8 20H4v-4L15 5z" /></svg><span>Editar</span></button>
                    <button type="button" wire:click="openJobPositionModal('eliminar')" class="inline-flex items-center justify-center gap-[10px] rounded-lg px-[10px] text-[13px] font-semibold text-white focus:outline-none focus:ring-0"><svg class="h-[16px] w-[16px]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M5 7h14M9 7V4h6v3m-8 0 1 13h8l1-13M10 11v5m4-5v5" /></svg><span>Eliminar</span></button>
                </footer>
            </article>

            <article data-organization-module="areas" class="organization-module-card flex h-[520px] w-full min-w-[350px] cursor-grab flex-col overflow-hidden rounded-[22px] bg-white active:cursor-grabbing">
                <header class="grid h-[108px] shrink-0 grid-cols-[minmax(0,1fr)_auto] items-center gap-5 bg-[#1A3A6B] px-6"><div class="flex min-w-0 items-center gap-[15px]"><span class="flex h-[52px] w-[52px] shrink-0 items-center justify-center rounded-2xl border border-white/15 bg-white/10 text-white"><svg class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M4 20V8l8-4 8 4v12M8 11h.01M12 11h.01M16 11h.01M8 15h.01M12 15h.01M16 15h.01" /></svg></span><div class="min-w-0"><h2 class="text-[21px] font-bold leading-none text-white">Áreas</h2><p class="mt-2 whitespace-nowrap text-[13px] font-medium text-[#C9E1FF]">Divisiones organizacionales</p></div></div><span class="whitespace-nowrap rounded-lg border border-white/15 bg-white/10 px-3 py-1.5 text-[12px] font-semibold text-white">{{ $physicalAreas->count() }} áreas</span></header>
                <div class="flex min-h-0 flex-1 flex-col gap-5 p-6"><p class="text-[14px] font-medium leading-[1.75] text-[#1F4677]">Organiza departamentos, unidades y equipos dentro de la estructura corporativa.</p><div class="relative grid grid-cols-2 gap-x-5 gap-y-4 before:absolute before:left-1/2 before:top-5 before:h-[calc(100%-40px)] before:w-px before:bg-[#CADBEF]">@forelse ($organizationAreaUserCounts as $listedArea)<div class="relative z-10 flex min-w-0 flex-col items-center text-center"><span class="flex h-10 w-10 items-center justify-center rounded-full border-4 border-[#F7FAFE] bg-[#DCE9F8] text-[12px] font-bold text-[#1A3A6B]">{{ $listedArea->users_count }}</span><span class="mt-1.5 max-w-full truncate text-[11px] font-semibold uppercase text-[#1F4D86]">{{ $listedArea->name }}</span></div>@empty<span class="col-span-2 rounded-lg border border-dashed border-[#B7CEEA] px-3 py-[10px] text-center text-[11px] font-medium text-[#1F4D86]">Sin personas asignadas</span>@endforelse</div>@if ($physicalAreas->count() > 3)<p class="text-center text-[12px] font-semibold text-[#55749D]">{{ $physicalAreas->count() }} nodos en la estructura</p>@endif</div>
                <footer class="grid h-[72px] shrink-0 grid-cols-3 bg-[#1A3A6B] px-[10px] py-[10px]"><button type="button" wire:click="openPhysicalAreaModal('crear')" class="inline-flex items-center justify-center gap-2 text-[13px] font-semibold text-white"><span class="text-lg">+</span>Crear<span class="sr-only">Agregar &Aacute;rea</span></button><button type="button" wire:click="openPhysicalAreaModal('editar')" class="inline-flex items-center justify-center gap-2 text-[13px] font-semibold text-white"><svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="m15 5 4 4L8 20H4v-4L15 5z" /></svg>Editar</button><button type="button" wire:click="openPhysicalAreaModal('eliminar')" class="inline-flex items-center justify-center gap-2 text-[13px] font-semibold text-white"><svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M5 7h14M9 7V4h6v3m-8 0 1 13h8l1-13" /></svg>Eliminar</button></footer>
            </article>

            @if ($canManagePermissions)
                <article data-organization-module="permissions" class="organization-module-card flex h-[520px] w-full min-w-[350px] cursor-grab flex-col overflow-hidden rounded-[22px] bg-white active:cursor-grabbing">
                    <header class="grid h-[108px] shrink-0 grid-cols-[minmax(0,1fr)_auto] items-center gap-5 bg-[#1A3A6B] px-6"><div class="flex min-w-0 items-center gap-[15px]"><span class="flex h-[52px] w-[52px] shrink-0 items-center justify-center rounded-2xl border border-white/15 bg-white/10 text-white"><x-feathericon-shield class="h-6 w-6" /></span><div><h2 class="text-[21px] font-bold leading-none text-white">Permisos</h2><p class="mt-2 whitespace-nowrap text-[13px] font-medium text-[#C9E1FF]">Seguridad y accesos</p></div></div><span class="whitespace-nowrap rounded-lg border border-white/15 bg-white/10 px-3 py-1.5 text-[12px] font-semibold text-white">{{ $totalPermissions }} reglas</span></header>
                    <div class="flex min-h-0 flex-1 flex-col gap-5 p-6"><p class="text-[14px] font-medium leading-[1.75] text-[#1F4677]">Consulta y administra la matriz de acceso disponible para cada perfil.</p><div class="flex items-center justify-center gap-5"><div class="relative flex h-[118px] w-[118px] shrink-0 items-center justify-center rounded-full border-[10px] border-[#DCE9F8] bg-white/60"><div class="text-center"><x-feathericon-shield class="mx-auto h-6 w-6 text-[#1A3A6B]" /><strong class="mt-1 block text-[20px] text-[#102A52]">{{ $totalPermissions }}</strong><span class="text-[9px] font-semibold uppercase tracking-wider text-[#55749D]">reglas</span></div><span class="absolute bottom-0 right-0 h-5 w-5 rounded-full border-4 border-white bg-emerald-500"></span></div><div class="space-y-3 text-[11px] text-[#55749D]"><p><strong class="block text-[18px] text-[#102A52]">{{ $totalRoles }}</strong>Roles protegidos</p><p><strong class="block text-[18px] text-[#102A52]">{{ count($basePermissionProfiles) }}</strong>Perfiles base</p></div></div><p class="text-center text-[12px] font-semibold text-[#1F4D86]">Control por rol habilitado</p></div>
                    <footer class="grid h-[72px] shrink-0 grid-cols-3 bg-[#1A3A6B] p-[10px]"><livewire:administracion.permissions.catalog-manager :card-actions="true" :key="'permission-card-actions'" /></footer>
                </article>
            @endif

            @if ($canManageAssignments)
                <article data-organization-module="assignments" class="organization-module-card flex h-[520px] w-full min-w-[350px] cursor-grab flex-col overflow-hidden rounded-[22px] bg-white active:cursor-grabbing">
                    <header class="grid h-[108px] shrink-0 grid-cols-[minmax(0,1fr)_auto] items-center gap-5 bg-[#1A3A6B] px-6"><div class="flex min-w-0 items-center gap-[15px]"><span class="flex h-[52px] w-[52px] shrink-0 items-center justify-center rounded-2xl border border-white/15 bg-white/10 text-white"><x-feathericon-git-merge class="h-6 w-6" /></span><div><h2 class="text-[21px] font-bold leading-none text-white">Asignaciones</h2><p class="mt-2 whitespace-nowrap text-[13px] font-medium text-[#C9E1FF]">Relaciones de trabajo</p></div></div><span class="whitespace-nowrap rounded-lg border border-white/15 bg-white/10 px-3 py-1.5 text-[12px] font-semibold text-white">Vinculado</span></header>
                    <div class="flex min-h-0 flex-1 flex-col gap-5 p-6"><p class="text-[14px] font-medium leading-[1.75] text-[#1F4677]">Relaciona responsables, auxiliares y equipos dentro de la operación.</p><div class="relative flex items-start justify-between px-2 py-5 before:absolute before:left-[58px] before:right-[58px] before:top-[52px] before:h-px before:bg-[#AFC8E6]"><div class="relative z-10 text-center"><span class="flex h-16 w-16 items-center justify-center rounded-full bg-[#1A3A6B] text-[21px] font-bold text-white">{{ $organizationAssignmentCounts['relations'] }}</span><span class="mt-2 block text-[11px] font-semibold text-[#55749D]">Relaciones</span></div><span class="absolute left-1/2 top-[52px] z-10 flex h-8 w-8 -translate-x-1/2 -translate-y-1/2 items-center justify-center rounded-full border border-[#B7CEEA] bg-[#F7FAFE] text-[#4C78B2]"><svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.7" d="M7 8 3 12l4 4m10-8 4 4-4 4M4 12h16" /></svg></span><div class="relative z-10 text-center"><span class="flex h-16 w-16 items-center justify-center rounded-full bg-[#DCE9F8] text-[21px] font-bold text-[#102A52]">{{ $organizationAssignmentCounts['interns'] }}</span><span class="mt-2 block text-[11px] font-semibold text-[#55749D]">Auxiliares</span></div></div></div>
                    <footer class="grid h-[72px] shrink-0 grid-cols-3 bg-[#1A3A6B] p-[10px]"><livewire:administracion.relationship.gestion-relaciones-jerarquicas :card-actions="true" :key="'assignment-card-actions'" /><button type="button" wire:click="openAssignmentModal('relationships')" class="hidden" tabindex="-1" aria-hidden="true"></button></footer>
                </article>
            @endif

            @if (auth()->user()->isAdmin())
                <article data-organization-module="customers" class="organization-module-card flex h-[520px] w-full min-w-[350px] cursor-grab flex-col overflow-hidden rounded-[22px] bg-white active:cursor-grabbing">
                    <header class="grid h-[108px] shrink-0 grid-cols-[minmax(0,1fr)_auto] items-center gap-5 bg-[#1A3A6B] px-6"><div class="flex min-w-0 items-center gap-[15px]"><span class="flex h-[52px] w-[52px] shrink-0 items-center justify-center rounded-2xl border border-white/15 bg-white/10 text-white"><x-feathericon-users class="h-6 w-6" /></span><div><h2 class="text-[21px] font-bold leading-none text-white">Clientes</h2><p class="mt-2 whitespace-nowrap text-[13px] font-medium text-[#C9E1FF]">Directorio corporativo</p></div></div><span class="whitespace-nowrap rounded-lg border border-white/15 bg-white/10 px-3 py-1.5 text-[12px] font-semibold text-white">{{ $organizationCustomerCount }} activos</span></header>
                    <div class="flex min-h-0 flex-1 flex-col gap-5 p-6">
                        <p class="text-[14px] font-medium leading-[1.75] text-[#1F4677]">Administra el directorio de clientes y conserva sus relaciones operativas.</p>
                        <div class="space-y-2">
                            @forelse ($organizationCustomers->take(3) as $customer)
                                @php
                                    $customerName = trim($customer->name.' '.$customer->last_name);
                                @endphp
                                <div class="flex min-w-0 items-center gap-3 border-b border-[#DCE9F8] pb-2" title="{{ $customerName }}">
                                    <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-[#DCE9F8] text-[11px] font-bold text-[#1A3A6B]">{{ mb_strtoupper(mb_substr($customerName, 0, 2)) }}</span>
                                    <span class="min-w-0 flex-1 truncate text-[11px] font-semibold uppercase text-[#1F4D86]">{{ $customerName }}</span>
                                    <span class="h-2 w-2 shrink-0 rounded-full bg-emerald-400"></span>
                                </div>
                            @empty
                                <span class="block rounded-lg border border-dashed border-[#B7CEEA] px-3 py-[10px] text-center text-[11px] text-[#1F4D86]">Sin clientes registrados</span>
                            @endforelse
                        </div>
                        @if ($organizationCustomerCount > 3)
                            <p class="text-[12px] font-semibold text-[#55749D]">+{{ $organizationCustomerCount - 3 }} clientes en el directorio</p>
                        @endif
                    </div>
                    <footer class="grid h-[72px] shrink-0 grid-cols-3 bg-[#1A3A6B] p-[10px]"><livewire:customer.catalog-manager :card-actions="true" :key="'customer-card-actions'" /></footer>
                </article>
                <article data-organization-module="activities" class="organization-module-card flex h-[520px] w-full min-w-[350px] cursor-grab flex-col overflow-hidden rounded-[22px] bg-white active:cursor-grabbing">
                    <header class="grid h-[108px] shrink-0 grid-cols-[minmax(0,1fr)_auto] items-center gap-5 bg-[#1A3A6B] px-6"><div class="flex min-w-0 items-center gap-[15px]"><span class="flex h-[52px] w-[52px] shrink-0 items-center justify-center rounded-2xl border border-white/15 bg-white/10 text-white"><svg class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 6v6l4 2m5-2a9 9 0 11-18 0 9 9 0 0118 0z" /></svg></span><div><h2 class="text-[21px] font-bold leading-none text-white">Actividades</h2><p class="mt-2 whitespace-nowrap text-[13px] font-medium text-[#C9E1FF]">Catálogo operativo</p></div></div><span class="whitespace-nowrap rounded-lg border border-white/15 bg-white/10 px-3 py-1.5 text-[12px] font-semibold text-white">{{ $organizationActivityCount }} activas</span></header>
                    <div class="flex min-h-0 flex-1 flex-col gap-5 p-6"><p class="text-[14px] font-medium leading-[1.75] text-[#1F4677]">Configura las actividades disponibles para el registro y control de horas.</p><div class="relative space-y-3 pl-7 before:absolute before:bottom-2 before:left-[10px] before:top-2 before:w-px before:bg-[#B7CEEA]">@forelse ($organizationActivities as $activity)<div class="relative min-w-0 before:absolute before:-left-[25px] before:top-[1px] before:h-[15px] before:w-[15px] before:rounded-full before:border-4 before:border-[#F7FAFE] before:bg-[#4C78B2]" title="{{ $activity->sub_service }}"><span class="block truncate text-[11px] font-semibold uppercase text-[#1F4D86]">{{ $activity->sub_service }}</span><span class="mt-0.5 block text-[10px] text-[#7892B3]">Disponible para registro</span></div>@empty<span class="block rounded-lg border border-dashed border-[#B7CEEA] px-3 py-[10px] text-center text-[11px] text-[#1F4D86]">Sin actividades registradas</span>@endforelse</div>@if ($organizationActivityCount > 4)<p class="text-[12px] font-semibold text-[#55749D]">+{{ $organizationActivityCount - 4 }} actividades en catálogo</p>@endif</div>
                    <footer class="grid h-[72px] shrink-0 grid-cols-3 bg-[#1A3A6B] p-[10px]"><livewire:time-control.activity-catalog-manager :card-actions="true" :key="'activity-card-actions'" /></footer>
                </article>
            @endif
            </div>
            <button type="button" @click="move(1)" class="absolute right-0 top-1/2 z-30 flex h-12 w-12 -translate-y-1/2 items-center justify-center rounded-full bg-[#1A3A6B] text-white focus:outline-none focus:ring-0" aria-label="Ver tarjetas siguientes">
                <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="m9 18 6-6-6-6" /></svg>
            </button>
        </div>
        <div x-show="administrationView === 'carousel'" class="mt-[50px] flex flex-wrap items-center justify-between gap-3 p-0 text-[10px] font-medium text-[#55749D]">
            <div class="flex flex-wrap items-center gap-4"><span class="inline-flex items-center gap-2"><span class="h-1.5 w-1.5 rounded-full bg-emerald-500"></span>Centro organizacional activo</span><span class="text-[#A8BAD2]">•</span><span>Sincronización en tiempo real</span><span class="text-[#A8BAD2]">•</span><span>Última validación RBAC: {{ now()->format('H:i') }}</span></div>
            <span class="font-semibold text-[#102A52]">Protocolo de seguridad: RBAC</span>
        </div>
        @endif
    </section>

    @endunless

    {{-- La información jerárquica solamente se entrega a administradores. --}}
    @if ($canManageOrganization)
    @unless ($fichaOnly)

    @unless ($orgChartPage)
    {{-- wire:ignore: en las actualizaciones el directorio no se envía y la caja conserva su contenido; al cambiar la versión se reemplaza. --}}
    <div wire:ignore wire:key="administration-organization-directory-slot-{{ $directoryStampKey }}">
        @if ($includeDirectory)
            @include('livewire.administracion.partials.organization-directory')
        @endif
    </div>
    @endunless

    @if ($orgChartPage)
    {{-- Organigrama a pantalla completa, como el visor de Blender: el árbol ocupa todo el espacio (se mueve y se acerca) y
         la información va en paneles flotantes encima, con el diseño de Inicio (bordes de 18px, texto de 15px, 20px entre todo). --}}
    {{-- wire:poll: cada 120 s se compara el sello del organigrama; si otra persona lo cambió se vuelve a dibujar solo (si no, no se envía nada) --}}
    {{-- wire:ignore.self en el contenedor y en el árbol: sus clases y su posición las maneja el script (acercar, mover, animar)
         y Livewire no debe reiniciarlas al volver a dibujar; lo de adentro sí se actualiza. --}}
    {{-- Íconos de las tarjetas del organigrama, una sola vez para todas (cada tarjeta los usa con <use>). --}}
    <svg width="0" height="0" class="absolute" aria-hidden="true" focusable="false"><defs><symbol id="org-i-drag" viewBox="0 0 24 24"><g fill="currentColor"><circle cx="9" cy="6" r="1.6" /><circle cx="15" cy="6" r="1.6" /><circle cx="9" cy="12" r="1.6" /><circle cx="15" cy="12" r="1.6" /><circle cx="9" cy="18" r="1.6" /><circle cx="15" cy="18" r="1.6" /></g></symbol><symbol id="org-i-x" viewBox="0 0 24 24"><path fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" /></symbol></defs></svg>
    <div id="organigrama-principal" data-area="{{ $selectedPhysicalAreaId }}" @unless ($orgChartLoaded) wire:init="loadOrgChartData" @endunless wire:poll.120s.visible="syncOrgChart">
        <div id="org-tree-container" wire:ignore.self class="org-viewport relative overflow-hidden" style="touch-action: none;">

                    <!-- CONTENIDO PRINCIPAL: árbol o mensaje sin datos (profesional) -->
                    @if (! $orgChartLoaded)
                        <div class="org-tree-empty">
                            <span>Cargando organigrama…</span>
                        </div>
                    @elseif (count($orgChartTree) > 0)
                        <div wire:key="org-tree-frame-{{ $orgTreeFrameKey }}">
                            <div id="org-tree-wrapper" wire:ignore.self class="relative origin-top-left" style="transform: scale(1) translate(0px, 0px); cursor: grab; width: max-content; min-width: 1000px; padding: 20px;">
                                <div wire:ignore data-org-tree-static>
                                    @unless ($skipOrgTreeMarkup)
                                        {{-- Líneas entre jefes y equipos: las dibuja el script según dónde está cada tarjeta, Livewire no las toca --}}
                                        <div class="org-lines" aria-hidden="true"></div>
                                        <div data-org-roots class="flex items-start justify-center gap-6" style="min-width: max-content;">
                                            @foreach ($orgChartTree as $rootNode)
                                                <x-administracion.organigrama-node :node="$rootNode" :depth="0" :order="$loop->index" />
                                            @endforeach
                                        </div>
                                    @endunless
                                </div>
                            </div>
                        </div>
                    @else
                        <div class="org-tree-empty">
                            <span>No se encontraron nodos para el filtro seleccionado.</span>
                        </div>
                    @endif


            {{-- Barra de herramientas (arriba a la derecha): buscar, filtrar por área, información, pantalla completa y sin asignar --}}
            <div data-org-panel class="org-toolbar absolute right-[20px] top-[20px] flex items-start gap-[20px]" style="z-index: 40;">
                <!-- Buscador -->
                        <div style="position: relative; width: 400px; max-width: 100%; flex: 0 1 400px;">
                            <input 
                                id="node-search-input"
                                type="text" 
                                placeholder="Buscar colaborador..."
                                class="org-field"
                                wire:model.live.debounce.300ms="orgChartQuery"
                                style="width: 100%; outline: 0 !important; box-shadow: none !important; transition: none; position: relative; z-index: 30;"
                                autocomplete="off"
                            >
                            <div x-data="backupOverlayScroll()" data-scroll-on-hover class="org-drop" style="position: absolute; top: calc(100% + 10px); left: 0; right: 0; z-index: 100;">
                                <div
                                    id="search-results" x-ref="scroller" @scroll="update()" @mouseenter="update()" data-scroll-top-offset="18" data-scroll-bottom-offset="18"
                                    class="administration-form-scrollbar org-panel !p-0"
                                    style="max-height: 300px; overflow-y: auto; overflow-x: hidden; {{ trim($orgChartQuery) === '' ? 'display: none;' : '' }}"
                                >
                                    @forelse ($orgChartSearchResults as $person)
                                        <button type="button" class="search-result-item org-row" wire:click="revealOrgUser({{ $person['id'] }})">
                                            @if ($person['photo'])<img src="{{ $person['photo'] }}" alt="" class="org-avatar">@else<span class="org-avatar">{{ $person['initials'] }}</span>@endif
                                            <span class="org-row-text"><span class="org-row-name">{{ $person['name'] }}</span><span class="org-row-meta">{{ $person['email'] }}</span></span>
                                        </button>
                                    @empty
                                        <div class="org-row org-muted">No se encontraron resultados</div>
                                    @endforelse
                                </div>
                                <span x-show="visible" x-cloak class="administration-form-thumb org-thumb" :style="`height:${height}px; transform:translateY(${top}px)`" aria-hidden="true"></span>
                            </div>
                        </div>

                        <!-- Filtro por área con búsqueda -->
                        <div class="relative w-[240px]" x-data="{
                                open: false, query: '', selected: @js((string) ($selectedPhysicalAreaId ?? '')),
                                areas: @js($physicalAreas->map(fn ($area) => ['id' => (string) $area->id, 'name' => $area->name])->values()),
                                get filteredAreas() { const term = this.query.toLocaleLowerCase().trim(); return term ? this.areas.filter(area => area.name.toLocaleLowerCase().includes(term)) : this.areas; },
                                choose(id) { this.selected = id; this.query = ''; this.open = false; $wire.set('selectedPhysicalAreaId', id); }
                            }" @click.away="open = false; query = ''" @keydown.escape.window="open = false; query = ''">
                            <input id="physical-area-filter" x-ref="areaInput" type="text" x-model="query" @focus="open = true" @input="open = true"
                                :placeholder="selected && !open ? (areas.find(area => area.id === selected)?.name || 'Todas las áreas') : 'Todas las áreas'"
                                class="org-field w-full pr-[48px]"
                                autocomplete="off" aria-label="Buscar o filtrar por área">
                            <button type="button" @click="open = !open; if (open) $nextTick(() => $refs.areaInput.focus())"
                                class="absolute inset-y-0 right-0 flex w-10 items-center justify-center focus:outline-none" tabindex="-1" aria-label="Mostrar áreas">
                                <svg class="h-4 w-4 transition-transform" :class="open ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="m19 9-7 7-7-7" /></svg>
                            </button>
                            <div x-cloak x-show="open" class="org-panel org-drop absolute left-0 right-0 top-[calc(100%+10px)] overflow-hidden !p-0" style="z-index: 100;"
                                x-data="backupOverlayScroll()" data-scroll-on-hover x-effect="open; $nextTick(() => update())">
                                <div x-ref="scroller" @scroll="update()" @mouseenter="update()" id="physical-area-results" data-scroll-top-offset="18" data-scroll-bottom-offset="18" class="administration-form-scrollbar max-h-[300px] overflow-y-auto overflow-x-hidden">
                                <button type="button" @mousedown.prevent="choose('')" :aria-selected="selected === ''" class="org-option">Todas las áreas</button>
                                <template x-for="area in filteredAreas" :key="area.id"><button type="button" @mousedown.prevent="choose(area.id)" :aria-selected="selected === area.id" x-text="area.name" class="org-option"></button></template>
                                <div x-show="filteredAreas.length === 0" class="org-option org-muted">No se encontraron áreas</div>
                                </div>
                                <span x-show="visible" x-cloak class="administration-form-thumb org-thumb" :style="`height:${height}px; transform:translateY(${top}px)`" aria-hidden="true"></span>
                            </div>
                        </div>

                {{-- Información: al presionarlo se despliegan la ayuda para moverse y la leyenda de colores --}}
                <div class="relative" x-data="{ open: false }" @click.outside="open = false" @keydown.escape.window="open = false">
                    <button type="button" class="org-tool-btn" @click="open = ! open" :aria-expanded="open" title="Información" aria-label="Información del organigrama">
                        <svg class="h-[22px] w-[22px]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m11.25 11.25.041-.02a.75.75 0 0 1 1.063.852l-.708 2.836a.75.75 0 0 0 1.063.853l.041-.021M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9-3.75h.008v.008H12V8.25Z" /></svg>
                    </button>
                    <div x-cloak x-show="open" class="org-panel org-info org-drop absolute right-0 top-[calc(100%+10px)]" style="z-index: 100;">
                        <h1 class="org-card-title">Organigrama</h1>
                        <p class="org-card-text">Estructura jerárquica: líneas de mando y niveles de supervisión.</p>
                        <p class="org-card-text">{{ $totalUsers ?? 0 }} usuarios · {{ $orgChartStats['in_tree'] ?? 0 }} en el árbol · {{ $orgChartStats['relations'] ?? 0 }} relaciones · {{ $totalRoles ?? 0 }} roles</p>
                        @if (($orgChartStats['cycles_detected'] ?? 0) > 0)
                            <p class="org-card-text !text-red-600">Se detectaron {{ $orgChartStats['cycles_detected'] }} ciclo(s) en las relaciones; se omiten las ramas circulares.</p>
                        @endif
                        <h2 class="org-card-title org-card-gap">Cómo moverte</h2>
                        <p class="org-card-text">Arrastra para mover el organigrama.</p>
                        <p class="org-card-text">Usa la rueda del ratón para acercar o alejar.</p>
                        <p class="org-card-text">Haz doble clic para volver a centrarlo.</p>
                    </div>
                </div>
                        <!-- BOTÓN DE PANTALLA COMPLETA (cuadrado, sin borde azul) -->
                        <button id="fullscreen-toggle" type="button"
                            aria-label="Alternar pantalla completa">
                            <!-- Icono expandir (visible por defecto) -->
                            <svg id="fullscreen-icon-expand" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M8 3H3v5M16 3h5v5M8 21H3v-5M16 21h5v-5" />
                            </svg>
                            <!-- Icono comprimir (oculto por defecto) - inverso exacto del expandir -->
                            <svg id="fullscreen-icon-compress" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2" style="display: none;">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M4 9h5V4M20 9h-5V4M4 15h5v5M20 15h-5v5" />
                            </svg>
                        </button>
                {{-- Descargar: una hoja carta solo con los nombres (respeta el área elegida) --}}
                <a href="{{ route('organigrama.pdf', array_filter(['physical_area_id' => $selectedPhysicalAreaId])) }}" class="org-tool-btn grid place-items-center focus:outline-none focus:ring-0" title="Descargar organigrama en PDF" aria-label="Descargar organigrama en PDF">
                    <svg class="h-[22px] w-[22px]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 3v12m0 0 4.5-4.5M12 15l-4.5-4.5M4.5 19.5h15" /></svg>
                </a>
                <button type="button" data-unassigned-toggle class="org-tool-btn" @click="$dispatch('org-toggle-unassigned')" title="Usuarios sin asignar" aria-label="Mostrar u ocultar usuarios sin asignar">
                    <svg class="h-[22px] w-[22px]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19.128a9.38 9.38 0 0 0 2.625.372 9.337 9.337 0 0 0 4.121-.952 4.125 4.125 0 0 0-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 0 1 8.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0 1 11.964-3.07M12 6.375a3.375 3.375 0 1 1-6.75 0 3.375 3.375 0 0 1 6.75 0Zm8.25 2.25a2.625 2.625 0 1 1-5.25 0 2.625 2.625 0 0 1 5.25 0Z" /></svg>
                    <span class="org-tool-badge">{{ count($unassignedUsers) }}</span>
                </button>
            </div>

            {{-- Panel lateral (a la derecha, plegable): usuarios sin asignar --}}
            {{-- Mientras se arrastra a alguien el panel se recoge para ver todo el organigrama (si la persona viene del árbol queda
                 solo un recuadro abajo para soltarla y sacarla); al terminar vuelve a mostrarse como estaba --}}
            <aside x-cloak data-org-panel class="org-panel org-side absolute right-[20px] flex flex-col !p-0" aria-label="Usuarios sin asignar"
                x-data="{
                    open: false,
                    mini: false,
                    fromTree: false,
                    q: '',
                    matches(haystack) { const term = this.q.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().trim(); return ! term || haystack.includes(term); },
                }"
                x-show="mini ? fromTree : open"
                :class="{ 'org-side-mini': mini }"
                @org-toggle-unassigned.window="open = ! open"
                @org-drag-start.window="fromTree = $event.detail?.source === 'tree'; mini = true"
                @org-drag-end.window="setTimeout(() => mini = false, 0)"
                @click.outside="if (open && ! mini && ! $event.target.closest('[data-unassigned-toggle], [data-administration-modal], .org-user-modal')) open = false">
                {{-- Encabezado como las secciones de Inicio: título, texto gris y etiqueta con el total; debajo, el buscador --}}
                <header class="org-side-head shrink-0">
                    <div class="org-side-head-top">
                        <div class="min-w-0">
                            <h2 class="org-title">Personas sin asignar</h2>
                            <p class="org-muted org-gap">Arrástralas hacia el organigrama.</p>
                        </div>
                        <button type="button" @click="open = false" class="org-side-close focus:outline-none focus:ring-0" aria-label="Cerrar">&times;</button>
                    </div>
                    @if ($orgChartLoaded && count($unassignedUsers) > 3)
                        <input type="search" x-model="q" class="org-field org-side-search" placeholder="Buscar por nombre o correo" aria-label="Buscar en sin asignar" autocomplete="off">
                    @endif
                </header>
                {{-- Lugar para soltar a alguien del árbol (solo se ve mientras se arrastra desde el árbol) --}}
                <p class="org-side-drop shrink-0">Suelta aquí para sacarla del organigrama</p>
                <div x-data="backupOverlayScroll()" data-scroll-on-hover x-init="$nextTick(() => { const c = $refs.scroller.firstElementChild; if (c) new ResizeObserver(() => update()).observe(c); })" x-effect="$nextTick(() => update())" class="relative min-h-0 flex-1">
                <div x-ref="scroller" @scroll="update()" @mouseenter="update()" data-scroll-top-offset="0" data-scroll-bottom-offset="18" class="administration-form-scrollbar org-side-list overflow-y-auto" x-init="window.orgFitLists && window.orgFitLists()">
                <div>
                    @if (! $orgChartLoaded)
                        <p class="org-side-empty">Cargando usuarios…</p>
                    @elseif (count($unassignedUsers) > 0)
                        @php
                            $unassignedHaystacks = array_map(static fn (array $person): string => \Illuminate\Support\Str::lower(\Illuminate\Support\Str::ascii($person['name'].' '.mb_strtolower((string) $person['email']))), $unassignedUsers);
                        @endphp
                        <ul class="org-list" style="display: flex; flex-direction: column; margin: 0; padding: 0; list-style: none;">
                            @foreach ($unassignedUsers as $user)
                                @php
                                    $nameParts = array_values(array_filter(preg_split('/\s+/', trim((string) $user['name']))));
                                    $initials = implode('', array_map(
                                        static fn (string $part): string => mb_strtoupper(mb_substr($part, 0, 1)),
                                        array_slice($nameParts, 0, 2)
                                    ));
                                    $initials = $initials !== '' ? $initials : '?';
                                    $email = mb_strtolower((string) $user['email']);
                                    $createdAt = ! empty($user['created_at']) ? \Carbon\Carbon::parse($user['created_at'])->locale('es') : null;
                                    // Lo que le falta para quedar en el organigrama, en una frase corta
                                    $missingLabels = array_values(array_filter(array_map(
                                        static fn (string $key): ?string => ['superior' => 'jefe', 'job_position' => 'puesto', 'physical_area' => 'área'][$key] ?? null,
                                        (array) ($user['missing'] ?? ['superior'])
                                    )));
                                    $missingText = count($missingLabels) > 1
                                        ? 'Falta '.implode(', ', array_slice($missingLabels, 0, -1)).' y '.end($missingLabels)
                                        : 'Falta '.($missingLabels[0] ?? 'jefe');
                                    $haystack = \Illuminate\Support\Str::lower(\Illuminate\Support\Str::ascii($user['name'].' '.$email));
                                    $userId = (int) $user['id'];
                                @endphp
                                <li wire:key="unassigned-user-{{ $userId }}" style="list-style: none;" x-show="matches(@js($haystack))">
                                    <div class="org-un-row" data-unassigned-id="{{ $userId }}" data-photo="{{ $user['photo'] ?? '' }}" data-name="{{ $user['name'] }}" data-initials="{{ $initials }}"
                                        title="{{ $user['name'] }} · {{ $createdAt ? 'en el sistema desde hace '.$createdAt->diffForHumans(now(), true) : 'fecha de alta no disponible' }}">
                                        @if (! empty($user['photo']))
                                            <img src="{{ $user['photo'] }}" alt="" class="org-avatar" loading="lazy">
                                        @else
                                            <span class="org-avatar">{{ $initials }}</span>
                                        @endif
                                        <span class="org-un-text">
                                            <span class="org-un-name">{{ $user['name'] }}</span>
                                            <span class="org-un-meta">{{ $email }}</span>
                                            <span class="org-un-meta">{{ $missingText }}</span>
                                        </span>
                                        <span class="org-un-actions">
                                            <button type="button" wire:click="openUserManagement('editar', {{ $userId }})" class="focus:outline-none focus:ring-0" aria-label="Editar {{ $user['name'] }}" title="Editar">
                                                <svg class="h-[16px] w-[16px]" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="m15 5 4 4L8 20H4v-4L15 5z" /></svg>
                                            </button>
                                            <button type="button" wire:click="openUserManagement('eliminar', {{ $userId }})" class="is-danger focus:outline-none focus:ring-0" aria-label="Eliminar {{ $user['name'] }}" title="Eliminar">
                                                <svg class="h-[16px] w-[16px]" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M5 7h14M9 7V4h6v3m-8 0 1 13h8l1-13M10 11v5m4-5v5" /></svg>
                                            </button>
                                        </span>
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                        <p class="org-side-empty" x-cloak x-show="q && ! @js($unassignedHaystacks).some((haystack) => matches(haystack))">No se encontró a nadie.</p>
                    @else
                        <p class="org-side-empty">Todas las personas tienen jefe, puesto y área.</p>
                    @endif
                </div>
                </div>
                <span x-show="visible" x-cloak class="administration-form-thumb org-thumb" :style="`height:${height}px; transform:translateY(${top}px)`" aria-hidden="true"></span>
                </div>
            </aside>
        </div>
    </div>
    @endif
    </main>
    </div>

    {{-- Crear, editar y eliminar usuarios se hace en la ficha de usuario (un solo formulario). --}}

    @if ($showRoleManagementModal)
        @if ($roleManagementInitialTab === 'crear')
            <livewire:administracion.roles.form
                :embedded="true"
                :key="'organization-role-create'"
            />
        @else
            <livewire:administracion.roles.gestion-roles
                :embedded="true"
                :initial-tab="$roleManagementInitialTab"
                :initial-role-id="$roleManagementInitialRoleId"
                :key="'organization-role-management-'.$roleManagementInitialTab.'-'.($roleManagementInitialRoleId ?? 'list')"
            />
        @endif
    @endif

    @if ($showAssignmentModal)
        <livewire:administracion.relationship.gestion-relaciones-jerarquicas
            :auto-open="true"
            :mode="$assignmentModalTab"
            :initial-customer-id="$assignmentModalCustomerId"
            :key="'organization-relationships-form-'.$assignmentModalInstance"
        />
    @endif

    {{-- ============================================================ --}}
    {{-- MODAL PARA AGREGAR PUESTO DE TRABAJO                        --}}
    {{-- ============================================================ --}}
    @if ($showJobPositionModal)
        @php
            $jobPositionDisabled = ! filled($selectedJobPositionId);
            $jobPositionModalTitle = match ($jobPositionModalTab) {
                'editar' => 'Editar puesto operativo',
                'eliminar' => 'Eliminar puesto operativo',
                default => 'Crear puesto operativo',
            };
        @endphp
        @php
            $record = $lockedJobPositionId ? ', '.(int) $lockedJobPositionId : '';
            $drawerTabs = [
                ['label' => 'Editar', 'click' => "openJobPositionModal('editar'{$record})", 'active' => $jobPositionModalTab === 'editar'],
                ['label' => 'Agregar', 'click' => "openJobPositionModal('crear')", 'active' => $jobPositionModalTab === 'crear'],
                ['label' => 'Eliminar', 'click' => "openJobPositionModal('eliminar'{$record})", 'active' => $jobPositionModalTab === 'eliminar'],
            ];
        @endphp
        <x-administration-form-modal
            wire:key="job-position-management-modal"
            submit="saveJobPosition"
            cancel-action="closeJobPositionModal"
            :tabs="$drawerTabs"
            modal-id="job-position-form"
            :title="$jobPositionModalTitle"
            subtitle="Administra las posiciones organizacionales."
            :carousel-style="true"
        >
            <x-slot name="icon">
                <svg class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 7h-4V5a2 2 0 00-2-2h-4a2 2 0 00-2 2v2H4a2 2 0 00-2 2v8a2 2 0 002 2h16a2 2 0 002-2V9a2 2 0 00-2-2zM10 7V5h4v2m-2 4v4" />
                </svg>
            </x-slot>

            <x-slot name="form">
                @if ($jobPositionModalTab === 'crear')
                    <section class="rounded-xl border border-[#CAD7E7] p-5">
                        <h2 class="mb-[10px] text-[13px] font-bold uppercase leading-5 tracking-[.12em] text-[#1A3A6B]">Datos del puesto</h2>
                        <label for="new-job-position-name" class="block text-[15px] font-medium text-gray-700">Nombre del puesto</label>
                        <input id="new-job-position-name" type="text" maxlength="255" autocomplete="off" wire:model.defer="newJobPositionName" class="mt-[10px] block w-full rounded-lg border border-[#B7CEEA] bg-transparent px-[20px] py-[15px] leading-none text-[15px] text-[#102A52] shadow-none outline-none focus:border-[#B7CEEA] focus:outline-none focus:ring-0" placeholder="Ej. Contador Senior" autofocus>
                        <x-input-error for="newJobPositionName" class="mt-2 text-[15px]" />
                        <fieldset class="mt-[15px]">
                            <legend class="block text-[15px] font-medium text-gray-700">Tipo de pago</legend>
                            <div class="mt-[10px] grid grid-cols-1 gap-[10px] sm:grid-cols-2">
                                <label class="flex cursor-pointer items-center gap-[10px] rounded-lg border border-[#B7CEEA] bg-transparent p-3 text-[#102A52]">
                                    <input type="radio" value="full_time" wire:model="newJobPositionPaymentType" class="h-4 w-4 border-[#B7CEEA] text-[#1A3A6B] focus:ring-0"> Tiempo completo
                                </label>
                                <label class="flex cursor-pointer items-center gap-[10px] rounded-lg border border-[#B7CEEA] bg-transparent p-3 text-[#102A52]">
                                    <input type="radio" value="hourly" wire:model="newJobPositionPaymentType" class="h-4 w-4 border-[#B7CEEA] text-[#1A3A6B] focus:ring-0"> Pago por hora
                                </label>
                            </div>
                            <x-input-error for="newJobPositionPaymentType" class="mt-2 text-[15px]" />
                        </fieldset>
                    </section>
                @elseif ($jobPositionModalTab === 'editar')
                    <div class="flex flex-col gap-5">
                        <section class="rounded-xl border border-[#CAD7E7] p-5">
                            <h2 class="mb-[10px] text-[13px] font-bold uppercase leading-5 tracking-[.12em] text-[#1A3A6B]">Seleccionar puesto</h2>
                            <label for="edit-job-position-id" class="block text-[15px] font-medium text-gray-700">Puesto operativo</label>
                            <x-administration-search-picker
                                input-id="edit-job-position-id"
                                :disabled="$lockedJobPositionId !== null"
                                model="selectedJobPositionId"
                                :selected="$selectedJobPositionId"
                                :items="$jobPositions->map(fn ($position) => ['id' => $position->id, 'label' => $position->name, 'meta' => $position->payment_type === 'hourly' ? 'Pago por hora' : 'Tiempo completo'])"
                                placeholder="Buscar puesto..."
                                empty-message="No se encontraron puestos."
                            />
                            <x-input-error for="selectedJobPositionId" class="mt-2 text-[15px]" />
                        </section>

                        <section class="rounded-xl border p-5 transition-colors {{ $jobPositionDisabled ? 'border-[#D5DDE8] bg-[#F1F3F6] opacity-75' : 'border-[#CAD7E7] bg-transparent' }}">
                            <h2 class="mb-[10px] text-[13px] font-bold uppercase leading-5 tracking-[.12em] {{ $jobPositionDisabled ? 'text-[#8290A3]' : 'text-[#1A3A6B]' }}">Datos del puesto</h2>
                            <div>
                                <label for="edit-job-position-name" class="block text-[15px] font-medium text-gray-700">Nuevo nombre</label>
                                <input id="edit-job-position-name" type="text" maxlength="255" wire:model.defer="editJobPositionName" @disabled($jobPositionDisabled) class="mt-[10px] block w-full rounded-lg border border-[#B7CEEA] bg-transparent px-[20px] py-[15px] leading-none text-[15px] text-[#102A52] outline-none focus:border-[#B7CEEA] focus:ring-0 disabled:cursor-not-allowed disabled:border-[#D5DDE8] disabled:bg-[#E8EBF0] disabled:text-[#98A4B3]">
                                <x-input-error for="editJobPositionName" class="mt-2 text-[15px]" />
                            </div>
                            <fieldset class="mt-[15px]" @disabled($jobPositionDisabled)>
                                <legend class="block text-[15px] font-medium text-gray-700">Tipo de pago</legend>
                                <div class="mt-[10px] grid grid-cols-1 gap-[10px] sm:grid-cols-2">
                                    <label class="flex cursor-pointer items-center gap-[10px] rounded-lg border border-[#B7CEEA] bg-transparent p-3 text-[15px] text-[#102A52]">
                                        <input type="radio" value="full_time" wire:model="editJobPositionPaymentType" class="h-4 w-4 border-[#B7CEEA] text-[#1A3A6B] focus:ring-0"> Tiempo completo
                                    </label>
                                    <label class="flex cursor-pointer items-center gap-[10px] rounded-lg border border-[#B7CEEA] bg-transparent p-3 text-[15px] text-[#102A52]">
                                        <input type="radio" value="hourly" wire:model="editJobPositionPaymentType" class="h-4 w-4 border-[#B7CEEA] text-[#1A3A6B] focus:ring-0"> Pago por hora
                                    </label>
                                </div>
                                <x-input-error for="editJobPositionPaymentType" class="mt-2 text-[15px]" />
                            </fieldset>
                        </section>
                    </div>
                @else
                    <div class="flex flex-col gap-5">
                        <section class="rounded-xl border border-[#CAD7E7] p-5">
                            <h2 class="mb-[10px] text-[13px] font-bold uppercase leading-5 tracking-[.12em] text-[#1A3A6B]">Seleccionar puesto</h2>
                            <label for="delete-job-position-id" class="block text-[15px] font-medium text-gray-700">Puesto operativo</label>
                            <x-administration-search-picker
                                input-id="delete-job-position-id"
                                :disabled="$lockedJobPositionId !== null"
                                model="selectedJobPositionId"
                                :selected="$selectedJobPositionId"
                                :items="$jobPositions->map(fn ($position) => ['id' => $position->id, 'label' => $position->name, 'meta' => $position->payment_type === 'hourly' ? 'Pago por hora' : 'Tiempo completo'])"
                                placeholder="Buscar puesto..."
                                empty-message="No se encontraron puestos."
                            />
                            <x-input-error for="selectedJobPositionId" class="mt-2 text-[15px]" />
                        </section>

                        <section class="rounded-xl border p-5 transition-colors {{ $jobPositionDisabled ? 'border-[#D5DDE8] bg-[#F1F3F6] opacity-75' : 'border-[#CAD7E7] bg-transparent' }}">
                            <h2 class="mb-[10px] text-[13px] font-bold uppercase leading-5 tracking-[.12em] {{ $jobPositionDisabled ? 'text-[#8290A3]' : 'text-[#1A3A6B]' }}">Confirmar eliminación</h2>
                            <label for="delete-job-position-confirmation" class="block text-[15px] font-medium text-gray-700">Escribe manualmente el nombre exacto</label>
                            <input id="delete-job-position-confirmation" type="text" wire:model.defer="deleteJobPositionConfirmation" @disabled($jobPositionDisabled) autocomplete="off" placeholder="{{ $jobPositionDisabled ? 'Selecciona primero un puesto' : 'Nombre exacto del puesto' }}" class="mt-[10px] block w-full rounded-lg border border-[#B7CEEA] bg-transparent px-[20px] py-[15px] leading-none text-[15px] text-[#102A52] outline-none focus:border-[#B7CEEA] focus:ring-0 disabled:cursor-not-allowed disabled:border-[#D5DDE8] disabled:bg-[#E8EBF0] disabled:text-[#98A4B3]">
                            <x-input-error for="deleteJobPositionConfirmation" class="mt-2 text-[15px]" />
                        </section>
                    </div>
                @endif
            </x-slot>

            <x-slot name="actions">
                @if ($jobPositionModalTab === 'crear')
                <button type="button" wire:click="closeJobPositionModal"
                    class="admin-btn admin-btn-secondary inline-flex min-w-28 items-center justify-center rounded-xl px-[20px] py-[15px] text-[15px] transition hover:opacity-90 focus:outline-none focus:ring-0">
                    Cancelar
                </button>
                <button type="submit" wire:loading.attr="disabled" wire:target="saveJobPosition"
                    class="admin-btn admin-btn-primary inline-flex min-w-28 items-center justify-center gap-[10px] rounded-xl px-[20px] py-[15px] text-[15px] transition hover:opacity-90 focus:outline-none focus:ring-0 disabled:cursor-wait disabled:opacity-60">
                    <svg wire:loading wire:target="saveJobPosition" class="h-4 w-4 animate-spin" fill="none" viewBox="0 0 24 24" aria-hidden="true">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" />
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z" />
                    </svg>
                    <span wire:loading.remove wire:target="saveJobPosition">Guardar</span>
                    <span wire:loading wire:target="saveJobPosition">Guardando...</span>
                </button>
                @else
                    <button type="button" wire:click="closeJobPositionModal"
                        class="admin-btn admin-btn-secondary inline-flex min-w-28 items-center justify-center rounded-xl px-[20px] py-[15px] text-[15px] transition hover:opacity-90 focus:outline-none focus:ring-0">
                        Cancelar
                    </button>
                    @if ($jobPositionModalTab === 'editar')
                        <button type="button" wire:click="updateJobPosition" wire:loading.attr="disabled" wire:target="updateJobPosition" @disabled($jobPositionDisabled)
                            class="admin-btn admin-btn-primary inline-flex min-w-28 items-center justify-center rounded-xl px-[20px] py-[15px] text-[15px] transition hover:opacity-90 focus:outline-none focus:ring-0 disabled:cursor-not-allowed disabled:opacity-50">
                            Actualizar
                        </button>
                    @else
                        <button type="button" wire:click="deleteJobPosition" wire:loading.attr="disabled" wire:target="deleteJobPosition" @disabled($jobPositionDisabled)
                            class="inline-flex min-w-28 items-center justify-center rounded-xl border border-red-600 bg-red-600/10 px-[20px] py-[15px] text-[15px] text-red-600 transition hover:opacity-90 focus:outline-none focus:ring-0 disabled:cursor-not-allowed disabled:opacity-50">
                            Eliminar
                        </button>
                    @endif
                @endif
            </x-slot>
            <x-slot name="overlay"><x-admin-impact-confirm :prompt="$impactPrompt" /></x-slot>
        </x-administration-form-modal>
    @endif

    {{-- ============================================================ --}}
    {{-- MODAL PARA AGREGAR ÁREA / DEPARTAMENTO                      --}}
    {{-- ============================================================ --}}
    @if ($showPhysicalAreaModal)
        @php
            $physicalAreaDisabled = ! filled($selectedPhysicalAreaManagementId);
            $physicalAreaModalTitle = match ($physicalAreaModalTab) {
                'editar' => 'Editar área o departamento',
                'eliminar' => 'Eliminar área o departamento',
                default => 'Crear área o departamento',
            };
        @endphp
        @php
            $record = $lockedPhysicalAreaId ? ', '.(int) $lockedPhysicalAreaId : '';
            $drawerTabs = [
                ['label' => 'Editar', 'click' => "openPhysicalAreaModal('editar'{$record})", 'active' => $physicalAreaModalTab === 'editar'],
                ['label' => 'Agregar', 'click' => "openPhysicalAreaModal('crear')", 'active' => $physicalAreaModalTab === 'crear'],
                ['label' => 'Eliminar', 'click' => "openPhysicalAreaModal('eliminar'{$record})", 'active' => $physicalAreaModalTab === 'eliminar'],
            ];
        @endphp
        <x-administration-form-modal
            wire:key="physical-area-management-modal"
            submit="savePhysicalArea"
            cancel-action="closePhysicalAreaModal"
            :tabs="$drawerTabs"
            modal-id="physical-area-form"
            :title="$physicalAreaModalTitle"
            subtitle="Administra las unidades organizacionales."
            :carousel-style="true"
        >
            <x-slot name="icon">
                <svg class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 21h18M5 21V5a2 2 0 012-2h6a2 2 0 012 2v16m4 0V9a2 2 0 00-2-2h-2M8 7h4m-4 4h4m-4 4h4" />
                </svg>
            </x-slot>

            <x-slot name="form">
                @if ($physicalAreaModalTab === 'crear')
                    <section class="rounded-xl border border-[#CAD7E7] p-5">
                        <h2 class="mb-[10px] text-[13px] font-bold uppercase leading-5 tracking-[.12em] text-[#1A3A6B]">Datos del área</h2>
                        <label for="new-physical-area-name" class="block text-[15px] font-medium text-gray-700">Nombre del área o departamento</label>
                        <input id="new-physical-area-name" type="text" maxlength="255" autocomplete="off" wire:model.defer="newPhysicalAreaName" class="mt-[10px] block w-full rounded-lg border border-[#B7CEEA] bg-transparent px-[20px] py-[15px] leading-none text-[15px] text-[#102A52] shadow-none outline-none focus:border-[#B7CEEA] focus:outline-none focus:ring-0" placeholder="Ej. Auditoría" autofocus>
                        <x-input-error for="newPhysicalAreaName" class="mt-2 text-[15px]" />
                    </section>
                @elseif ($physicalAreaModalTab === 'editar')
                    <div class="flex flex-col gap-5">
                        <section class="rounded-xl border border-[#CAD7E7] p-5">
                            <h2 class="mb-[10px] text-[13px] font-bold uppercase leading-5 tracking-[.12em] text-[#1A3A6B]">Seleccionar área</h2>
                            <label for="edit-physical-area-id" class="block text-[15px] font-medium text-gray-700">Área o departamento</label>
                            <x-administration-search-picker
                                input-id="edit-physical-area-id"
                                :disabled="$lockedPhysicalAreaId !== null"
                                model="selectedPhysicalAreaManagementId"
                                :selected="$selectedPhysicalAreaManagementId"
                                :items="$physicalAreas->map(fn ($area) => ['id' => $area->id, 'label' => $area->name])"
                                placeholder="Buscar área o departamento..."
                                empty-message="No se encontraron áreas."
                            />
                            <x-input-error for="selectedPhysicalAreaManagementId" class="mt-2 text-[15px]" />
                        </section>
                        <section class="rounded-xl border p-5 transition-colors {{ $physicalAreaDisabled ? 'border-[#D5DDE8] bg-[#F1F3F6] opacity-75' : 'border-[#CAD7E7] bg-transparent' }}">
                            <h2 class="mb-[10px] text-[13px] font-bold uppercase leading-5 tracking-[.12em] {{ $physicalAreaDisabled ? 'text-[#8290A3]' : 'text-[#1A3A6B]' }}">Datos del área</h2>
                            <label for="edit-physical-area-name" class="block text-[15px] font-medium text-gray-700">Nuevo nombre</label>
                            <input id="edit-physical-area-name" type="text" maxlength="255" wire:model.defer="editPhysicalAreaName" @disabled($physicalAreaDisabled) class="mt-[10px] block w-full rounded-lg border border-[#B7CEEA] bg-transparent px-[20px] py-[15px] leading-none text-[15px] text-[#102A52] outline-none focus:border-[#B7CEEA] focus:ring-0 disabled:cursor-not-allowed disabled:border-[#D5DDE8] disabled:bg-[#E8EBF0] disabled:text-[#98A4B3]">
                            <x-input-error for="editPhysicalAreaName" class="mt-2 text-[15px]" />
                        </section>
                    </div>
                @else
                    <div class="flex flex-col gap-5">
                        <section class="rounded-xl border border-[#CAD7E7] p-5">
                            <h2 class="mb-[10px] text-[13px] font-bold uppercase leading-5 tracking-[.12em] text-[#1A3A6B]">Seleccionar área</h2>
                            <label for="delete-physical-area-id" class="block text-[15px] font-medium text-gray-700">Área o departamento</label>
                            <x-administration-search-picker
                                input-id="delete-physical-area-id"
                                :disabled="$lockedPhysicalAreaId !== null"
                                model="selectedPhysicalAreaManagementId"
                                :selected="$selectedPhysicalAreaManagementId"
                                :items="$physicalAreas->map(fn ($area) => ['id' => $area->id, 'label' => $area->name])"
                                placeholder="Buscar área o departamento..."
                                empty-message="No se encontraron áreas."
                            />
                            <x-input-error for="selectedPhysicalAreaManagementId" class="mt-2 text-[15px]" />
                        </section>
                        <section class="rounded-xl border p-5 transition-colors {{ $physicalAreaDisabled ? 'border-[#D5DDE8] bg-[#F1F3F6] opacity-75' : 'border-[#CAD7E7] bg-transparent' }}">
                            <h2 class="mb-[10px] text-[13px] font-bold uppercase leading-5 tracking-[.12em] {{ $physicalAreaDisabled ? 'text-[#8290A3]' : 'text-[#1A3A6B]' }}">Confirmar eliminación</h2>
                            <label for="delete-physical-area-confirmation" class="block text-[15px] font-medium text-gray-700">Escribe manualmente el nombre exacto</label>
                            <input id="delete-physical-area-confirmation" type="text" wire:model.defer="deletePhysicalAreaConfirmation" @disabled($physicalAreaDisabled) autocomplete="off" placeholder="{{ $physicalAreaDisabled ? 'Selecciona primero un área' : 'Nombre exacto del área' }}" class="mt-[10px] block w-full rounded-lg border border-[#B7CEEA] bg-transparent px-[20px] py-[15px] leading-none text-[15px] text-[#102A52] outline-none focus:border-[#B7CEEA] focus:ring-0 disabled:cursor-not-allowed disabled:border-[#D5DDE8] disabled:bg-[#E8EBF0] disabled:text-[#98A4B3]">
                            <x-input-error for="deletePhysicalAreaConfirmation" class="mt-2 text-[15px]" />
                        </section>
                    </div>
                @endif
            </x-slot>

            <x-slot name="actions">
                @if ($physicalAreaModalTab === 'crear')
                <button type="button" wire:click="closePhysicalAreaModal"
                    class="admin-btn admin-btn-secondary inline-flex min-w-28 items-center justify-center rounded-xl px-[20px] py-[15px] text-[15px] transition hover:opacity-90 focus:outline-none focus:ring-0">
                    Cancelar
                </button>
                <button type="submit" wire:loading.attr="disabled" wire:target="savePhysicalArea"
                    class="admin-btn admin-btn-primary inline-flex min-w-28 items-center justify-center gap-[10px] rounded-xl px-[20px] py-[15px] text-[15px] transition hover:opacity-90 focus:outline-none focus:ring-0 disabled:cursor-wait disabled:opacity-60">
                    <svg wire:loading wire:target="savePhysicalArea" class="h-4 w-4 animate-spin" fill="none" viewBox="0 0 24 24" aria-hidden="true">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" />
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z" />
                    </svg>
                    <span wire:loading.remove wire:target="savePhysicalArea">Guardar</span>
                    <span wire:loading wire:target="savePhysicalArea">Guardando...</span>
                </button>
                @else
                    <button type="button" wire:click="closePhysicalAreaModal"
                        class="admin-btn admin-btn-secondary inline-flex min-w-28 items-center justify-center rounded-xl px-[20px] py-[15px] text-[15px] transition hover:opacity-90 focus:outline-none focus:ring-0">
                        Cancelar
                    </button>
                    @if ($physicalAreaModalTab === 'editar')
                        <button type="button" wire:click="updatePhysicalArea" wire:loading.attr="disabled" wire:target="updatePhysicalArea" @disabled($physicalAreaDisabled)
                            class="admin-btn admin-btn-primary inline-flex min-w-28 items-center justify-center rounded-xl px-[20px] py-[15px] text-[15px] transition hover:opacity-90 focus:outline-none focus:ring-0 disabled:cursor-not-allowed disabled:opacity-50">
                            Actualizar
                        </button>
                    @else
                        <button type="button" wire:click="deletePhysicalArea" wire:loading.attr="disabled" wire:target="deletePhysicalArea" @disabled($physicalAreaDisabled)
                            class="inline-flex min-w-28 items-center justify-center rounded-xl border border-red-600 bg-red-600/10 px-[20px] py-[15px] text-[15px] text-red-600 transition hover:opacity-90 focus:outline-none focus:ring-0 disabled:cursor-not-allowed disabled:opacity-50">
                            Eliminar
                        </button>
                    @endif
                @endif
            </x-slot>
            <x-slot name="overlay"><x-admin-impact-confirm :prompt="$impactPrompt" /></x-slot>
        </x-administration-form-modal>
    @endif

    {{-- ============================================================ --}}
    {{-- MODAL INFORMATIVO DE PERMISOS VIGENTES --}}
    {{-- ============================================================ --}}
    @if ($showPermissionsModal)
        <livewire:administracion.permissions.catalog-manager :auto-open="true" :initial-tab="$permissionCatalogInitialTab" :initial-record-id="$permissionCatalogInitialRecordId" :key="'permission-catalog-direct-'.$permissionCatalogModalInstance" />
        <span class="hidden" data-administration-modal="permissions" wire:click.self="closePermissionsModal" aria-hidden="true"></span>
        <span class="hidden" data-permission-role="Administrador" aria-hidden="true"></span>
        <span class="hidden" data-permission-role="Auxiliar" aria-hidden="true"></span>
    @endif

    @if ($showCustomerManagementModal)
        <livewire:customer.catalog-manager :auto-open="true" :initial-tab="$customerManagementInitialTab" :initial-record-id="$customerManagementInitialRecordId" :key="'customer-catalog-direct-'.$customerManagementModalInstance" />
    @endif

    @if ($showActivityManagementModal)
        <livewire:time-control.activity-catalog-manager :auto-open="true" :initial-tab="$activityManagementInitialTab" :initial-record-id="$activityManagementInitialRecordId" :key="'activity-catalog-direct-'.$activityManagementModalInstance" />
    @endif

    @if (false && $showPermissionsModal)
        @php
            $permissionProfiles = $basePermissionProfiles;
        @endphp

        <div
            x-data="{ visible: true }"
            x-show="visible"
            wire:click.self="closePermissionsModal"
            @click.self="visible = false"
            @click.capture="const button = $event.target.closest('button'); if (button?.getAttribute('wire:click') === 'closePermissionsModal') visible = false"
            @keydown.escape.window="visible = false; $wire.closePermissionsModal()"
            class="fixed inset-0 z-[200001] flex items-center justify-center bg-black/45 p-[20px] backdrop-blur-sm"
            role="dialog"
            aria-modal="true"
            aria-labelledby="permissions-modal-title"
            data-administration-modal="permissions"
        >
            <div
                class="administration-form-panel relative flex w-full max-w-3xl flex-col overflow-hidden rounded-xl border border-zinc-200 bg-white shadow-2xl"
                style="height: min(86vh, 760px); max-height: 86vh; font-size: 15px; overscroll-behavior: contain;"
            >
                <header class="flex flex-shrink-0 items-center justify-between gap-[15px] border-b border-zinc-200 bg-white p-[20px]">
                    <div class="flex min-w-0 items-center gap-[15px]">
                        <div class="admin-title-icon flex shrink-0 items-center justify-center">
                            <svg class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z" />
                            </svg>
                        </div>
                        <div class="flex min-w-0 flex-col gap-[15px]">
                            <h1 id="permissions-modal-title" class="truncate text-[15px] leading-none text-black" style="margin: 0;">
                                Gestionar permisos
                            </h1>
                            <p class="truncate text-[15px] leading-none text-black" style="margin: 0;">
                                Accesos vigentes de Administrador y Auxiliar
                            </p>
                        </div>
                    </div>

                    <button
                        type="button"
                        wire:click="closePermissionsModal"
                        class="flex h-10 w-10 shrink-0 items-center justify-center text-xl leading-none text-zinc-500 transition hover:text-black focus:outline-none focus:ring-0"
                        aria-label="Cerrar"
                    >
                        &times;
                    </button>
                </header>

                <div x-data="backupOverlayScroll()" x-init="$nextTick(() => { const c = $refs.scroller.firstElementChild; if (c) new ResizeObserver(() => update()).observe(c); })" x-effect="$nextTick(() => update())" class="relative min-h-0 flex-1 bg-white">
                <div x-ref="scroller" @scroll="update()" @mouseenter="update()" class="administration-form-scrollbar absolute inset-0 overflow-y-auto bg-white" style="overscroll-behavior: contain;">
                    <div class="flex flex-col gap-[20px] p-[20px] text-[15px]">
                        <div class="rounded-xl border border-zinc-200 bg-transparent p-[20px]">
                            <div class="flex items-start gap-[15px]">
                                <svg class="admin-title-icon h-5 w-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                                </svg>
                                <div class="min-w-0">
                                    <p class="leading-none">Configuración de acceso actual</p>
                                    <p class="mt-[7.5px] -mb-[7.5px] text-[15px] leading-[30px]">
                                        Esta vista refleja las reglas vigentes del sistema. La autorización continúa protegida por sus políticas y middleware actuales.
                                    </p>
                                </div>
                            </div>
                        </div>

                        <div class="grid grid-cols-1 gap-[20px] md:grid-cols-2">
                            @foreach ($permissionProfiles as $roleName => $profile)
                                @if ($roles->contains('role', $roleName))
                                    <article class="flex min-w-0 flex-col rounded-xl border border-zinc-200 bg-transparent p-[20px]" data-permission-role="{{ $roleName }}">
                                        <div class="min-w-0 border-b border-zinc-200 pb-[20px]">
                                            <h3 class="admin-section-title truncate text-[15px] leading-none" title="{{ $roleName }}">{{ $roleName }}</h3>
                                            <span class="mt-[15px] inline-flex max-w-full text-[15px] leading-none">
                                                {{ $profile['label'] }}
                                            </span>
                                            <p class="mt-[7.5px] -mb-[7.5px] text-[15px] leading-[30px]">{{ $profile['description'] }}</p>
                                        </div>

                                        <ul class="mt-[20px] flex flex-col gap-[15px]" aria-label="Permisos de {{ $roleName }}">
                                            @foreach ($profile['permissions'] as $permission)
                                                <li class="flex min-w-0 items-center gap-[10px] rounded-xl border border-zinc-200 bg-transparent px-[20px] py-[15px]">
                                                    <span class="admin-title-icon flex h-5 w-5 shrink-0 items-center justify-center rounded-full border border-current">
                                                        <svg class="h-3 w-3" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M5 13l4 4L19 7" />
                                                        </svg>
                                                    </span>
                                                    <span class="min-w-0 truncate text-[15px] leading-none" title="{{ $permission }}">{{ $permission }}</span>
                                                </li>
                                            @endforeach
                                        </ul>
                                        @php($permissionRole = $roles->firstWhere('role', $roleName))
                                        <button type="button" wire:click="openPermissionRoleEditor({{ $permissionRole->id }})" class="admin-btn admin-btn-primary mt-[20px] inline-flex items-center justify-center gap-[10px] rounded-xl px-[20px] py-[15px] text-[15px] leading-none transition hover:opacity-90 focus:outline-none focus:ring-0">
                                            <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="m15 5 4 4L8 20H4v-4L15 5z" /></svg>
                                            Editar {{ $roleName }}
                                        </button>
                                    </article>
                                @endif
                            @endforeach
                        </div>

                        <section class="rounded-xl border border-zinc-200 bg-transparent p-[20px]">
                            <h3 class="text-[13px] font-bold uppercase leading-5 tracking-[.12em] text-[#1A3A6B]">Grupos de permisos</h3>
                            <div class="mt-[20px] grid grid-cols-1 gap-[20px] sm:grid-cols-2">
                                <button type="button" wire:click="openRoleManagement('crear')" class="admin-btn admin-btn-secondary inline-flex items-center justify-center gap-[10px] rounded-xl px-[20px] py-[15px] text-[15px] transition hover:opacity-90 focus:outline-none focus:ring-0">
                                    <span class="text-lg">+</span> Agregar grupo
                                </button>
                                <button type="button" wire:click="openRoleManagement('eliminar')" class="admin-btn admin-btn-secondary inline-flex items-center justify-center gap-[10px] rounded-xl px-[20px] py-[15px] text-[15px] transition hover:opacity-90 focus:outline-none focus:ring-0">
                                    Administrar o eliminar grupos
                                </button>
                            </div>
                        </section>
                    </div>
                </div>
                <span x-show="visible" x-cloak class="administration-form-thumb" :style="`height:${height}px; transform:translateY(${top}px)`" aria-hidden="true"></span>
                </div>

                <footer class="flex flex-shrink-0 justify-end gap-[20px] border-t border-zinc-200 bg-white p-[20px]">
                    <button
                        type="button"
                        wire:click="closePermissionsModal"
                        class="admin-btn admin-btn-secondary inline-flex min-w-28 items-center justify-center rounded-xl px-[20px] py-[15px] text-[15px] transition hover:opacity-90 focus:outline-none focus:ring-0"
                    >
                        Cerrar
                    </button>
                </footer>
            </div>
        </div>
    @endif

    @endunless

    {{-- ============================================================ --}}
{{-- ============================================================ --}}
{{-- MODAL DE USUARIO --}}
{{-- ============================================================ --}}
{{-- La ficha aparece una sola vez, ya con todos sus datos (sin ventana intermedia de carga). --}}
@if ($selectedUserDetails)
    {{-- Variables de estilo del formulario (en línea, para no mezclarse con otros bloques de PHP del panel). --}}
    @php($detailName = $selectedUserDetails['name'] ?? 'Usuario')
    @php($detailInput = 'mt-[20px] block h-[50px] w-full rounded-xl border border-zinc-200 bg-white px-[20px] py-0 text-[15px] leading-[20px] text-black shadow-none outline-none focus:border-zinc-200 focus:outline-none focus:ring-0 disabled:cursor-not-allowed disabled:border-zinc-200 disabled:bg-zinc-100 disabled:text-zinc-400')
    @php($detailLabel = 'org-label block text-[15px]')
    @php($detailValue = 'org-detail-value w-full text-[15px]')
    @php($detailSecondaryButton = 'admin-btn admin-btn-secondary inline-flex h-[50px] min-w-28 items-center justify-center rounded-xl px-[20px] text-[15px] leading-none transition hover:opacity-90 focus:outline-none focus:ring-0')
    @php($detailPrimaryButton = 'admin-btn admin-btn-primary inline-flex h-[50px] min-w-28 items-center justify-center gap-[20px] rounded-xl px-[20px] text-[15px] leading-none transition hover:opacity-90 focus:outline-none focus:ring-0 disabled:cursor-wait disabled:opacity-60')
    <div x-data="{ visible: true }" x-show="visible" @click.capture="const button = $event.target.closest('button'); if (button?.getAttribute('wire:click') === 'closeUserDetails') visible = false" @keydown.escape.window="visible = false; $wire.closeUserDetails()" class="fixed inset-0 z-[200001] flex items-stretch justify-end bg-black/25" role="dialog" aria-modal="true" aria-labelledby="user-details-title" data-administration-modal="user-details">
        {{-- Mismo marco que el modal de Usuarios: blanco, bordes grises, 20px de relleno. --}}
        <div x-data="{ slid: false, pressedInside: false }" x-init="setTimeout(() => slid = true, 40)" :class="{ 'org-in': slid }" @pointerdown.window.capture="pressedInside = $el.contains($event.target)" @click.outside="if (pressedInside || $event.target.closest('.app-date-panel, [role=listbox]')) return; visible = false; $wire.closeUserDetails()" class="org-user-modal administration-form-panel absolute inset-y-0 right-0 flex h-auto w-full max-w-[720px] flex-col overflow-hidden border-l border-zinc-200 bg-white shadow-2xl" style="font-size: 15px; overscroll-behavior: contain;">

            {{-- ===== ENCABEZADO (fijo) ===== --}}
            <header class="flex flex-shrink-0 items-center justify-between gap-[20px] border-b border-zinc-200 bg-white p-[20px]">
                <div class="flex min-w-0 items-center gap-[20px]">
                    @if (! empty($selectedUserDetails['photo']))
                        <img src="{{ $selectedUserDetails['photo'] }}" alt="" class="org-form-avatar">
                    @endif
                    <div class="admin-title-icon flex shrink-0 items-center justify-center">
                        <svg class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M16 7a4 4 0 1 1-8 0 4 4 0 0 1 8 0ZM5 21a7 7 0 0 1 14 0" />
                        </svg>
                    </div>
                    <div class="flex min-w-0 flex-col">
                        <h1 id="user-details-title" class="truncate text-[15px] font-semibold leading-[20px] text-black" title="{{ $detailName }}" style="margin: 0;">{{ $detailName }}</h1>
                        <p class="truncate text-[15px] leading-[20px] text-zinc-500" style="margin: 0;">{{ $userPickerAction ? 'Elige a la persona que quieres '.($userPickerAction === 'eliminar' ? 'eliminar' : 'editar').'.' : ($isCreatingUser ? 'Captura los datos de la nueva persona.' : ($isEditingUser ? 'Actualiza sus datos y los apartados del menú' : 'Detalles del usuario')) }}</p>
                    </div>
                </div>
                <button type="button" wire:click="closeUserDetails" class="flex h-[50px] w-[50px] shrink-0 items-center justify-center rounded-xl border border-zinc-300 text-xl leading-none text-black transition hover:bg-zinc-100 focus:outline-none focus:ring-0" aria-label="Cerrar">&times;</button>
            </header>

            @if ($userPickerAction)
                {{-- ===== ELEGIR A LA PERSONA ===== --}}
                <div class="flex min-h-0 flex-1 flex-col" x-data="{ q: '' }">
                    <div class="shrink-0 border-b border-zinc-200 p-[20px]">
                        <input type="search" x-model="q" placeholder="Buscar por nombre o correo..." aria-label="Buscar persona" class="{{ $detailInput }} !mt-0" autofocus>
                    </div>
                    <div x-data="backupOverlayScroll()" class="relative min-h-0 flex-1">
                        <div x-ref="scroller" @scroll="update()" @mouseenter="update()" data-scroll-top-offset="18" data-scroll-bottom-offset="18" class="administration-form-scrollbar h-full overflow-y-auto" style="max-height: 60vh;">
                            @foreach ($pickerUsers as $pickerUser)
                                @php($pickerName = trim($pickerUser->name.' '.$pickerUser->last_name))
                                <button type="button" wire:key="picker-user-{{ $pickerUser->id }}" wire:click="pickUserForAction({{ $pickerUser->id }})"
                                    x-show="! q || @js(mb_strtolower($pickerName.' '.$pickerUser->email)).includes(q.toLowerCase().trim())"
                                    class="org-row org-picker-row">
                                    <img src="{{ $pickerUser->avatarUrl() }}" alt="" class="org-avatar">
                                    <span class="org-row-text">
                                        <span class="org-row-name">{{ $pickerName }}</span>
                                        <span class="org-row-meta">{{ mb_strtolower((string) $pickerUser->email) }}</span>
                                    </span>
                                </button>
                            @endforeach
                        </div>
                        <span x-show="visible" x-cloak class="administration-form-thumb org-thumb" :style="`height:${height}px; transform:translateY(${top}px)`" aria-hidden="true"></span>
                    </div>
                    <footer class="flex flex-shrink-0 justify-end gap-[20px] border-t border-zinc-200 bg-white p-[20px]">
                        <button type="button" wire:click="closeUserDetails" class="{{ $detailSecondaryButton }}">Cancelar</button>
                    </footer>
                </div>
            @elseif ($isEditingUser)
                {{-- ===== FORMULARIO (crear y editar) ===== --}}
                <form wire:submit="saveSelectedUser" novalidate x-data="{ formSection: $wire.entangle('userFormSection'), deleteMode: 'remove', fadeTop: false, fadeBottom: false }" x-effect="formSection; $nextTick(() => setTimeout(() => { const sc = $el.querySelector('[data-form-scroll]'); if (sc) { fadeTop = sc.scrollTop > 2; fadeBottom = sc.scrollHeight - sc.clientHeight - sc.scrollTop > 20; } }, 60))" :data-fade-top="fadeTop" :data-fade-bottom="fadeBottom" :data-section="formSection" class="flex min-h-0 flex-1 flex-col">
                    <x-administration-drawer-styles />
                    <nav class="adm-tabs" aria-label="Secciones del formulario">
                        <button type="button" @click="formSection = 'data'" :class="{ 'is-on': formSection === 'data' }" class="adm-tab focus:outline-none focus:ring-0">Información</button>
                        <button type="button" @click="formSection = 'clock'" :class="{ 'is-on': formSection === 'clock' }" class="adm-tab focus:outline-none focus:ring-0">Checador</button>
                        @if ($canManagePermissions)
                            <button type="button" @click="formSection = 'access'" :class="{ 'is-on': formSection === 'access' }" class="adm-tab focus:outline-none focus:ring-0">Accesos</button>
                        @endif
                        @unless ($isCreatingUser)
                            <button type="button" @click="formSection = 'delete'" :class="{ 'is-on': formSection === 'delete' }" class="adm-tab focus:outline-none focus:ring-0">Eliminar</button>
                        @endunless
                    </nav>
                    <div x-data="backupOverlayScroll()" x-init="$nextTick(() => { const c = $refs.scroller.firstElementChild; if (c) new ResizeObserver(() => update()).observe(c); })" x-effect="$nextTick(() => update())" class="adm-sheet relative min-h-0 flex-1 bg-white">
                        <div x-ref="scroller" data-form-scroll x-init="const recheck = () => $el.dispatchEvent(new Event('scroll')); new ResizeObserver(recheck).observe($el); if ($el.firstElementChild) new ResizeObserver(recheck).observe($el.firstElementChild)" @scroll="update(); fadeTop = $el.scrollTop > 2; fadeBottom = $el.scrollHeight - $el.clientHeight - $el.scrollTop > 20" @mouseenter="update()" class="administration-form-scrollbar absolute inset-0 overflow-y-auto bg-white" style="overscroll-behavior: contain;">
                            <div class="p-[20px] text-[15px]">
                                <div class="flex flex-col gap-[20px]">
                                    <section x-show="formSection === 'data'" style="--admin-form-gap: 20px;">
                                        <h2 class="admin-section-title mb-[20px]">Datos personales</h2>
                                        <div class="grid grid-cols-1 gap-[20px] sm:grid-cols-2">
                                            <div class="min-w-0">
                                                <label for="edit-name" class="{{ $detailLabel }}">Nombre(s)</label>
                                                <input id="edit-name" type="text" class="{{ $detailInput }}" wire:model="userForm.name">
                                                <x-input-error for="userForm.name" class="mt-[20px] text-[15px] leading-[20px]" />
                                            </div>
                                            <div class="min-w-0">
                                                <label for="edit-last-name" class="{{ $detailLabel }}">Apellidos</label>
                                                <input id="edit-last-name" type="text" class="{{ $detailInput }}" wire:model="userForm.last_name">
                                                <x-input-error for="userForm.last_name" class="mt-[20px] text-[15px] leading-[20px]" />
                                            </div>
                                            <div class="min-w-0 sm:col-span-2">
                                                <label for="edit-email" class="{{ $detailLabel }}">Correo electrónico</label>
                                                <input id="edit-email" type="email" class="{{ $detailInput }}" wire:model="userForm.email">
                                                <x-input-error for="userForm.email" class="mt-[20px] text-[15px] leading-[20px]" />
                                            </div>
                                            <div class="min-w-0">
                                                <label for="edit-birth-date" class="{{ $detailLabel }}">Fecha de nacimiento · opcional</label>
                                                <x-date-picker input-id="edit-birth-date" model="userForm.birth_date" placeholder="Elige la fecha" class="{{ $detailInput }}" />
                                                <x-input-error for="userForm.birth_date" class="mt-[20px] text-[15px] leading-[20px]" />
                                            </div>
                                            <div class="min-w-0">
                                                <label for="edit-gender" class="{{ $detailLabel }}">Sexo · opcional</label>
                                                <x-administration-search-picker style="margin-top: 20px;" input-id="edit-gender" model="userForm.gender" :selected="$userForm['gender'] ?? ''" :items="[['id' => '', 'label' => 'Sin especificar'], ['id' => 'hombre', 'label' => 'Hombre'], ['id' => 'mujer', 'label' => 'Mujer']]" placeholder="Sin especificar" />
                                                <x-input-error for="userForm.gender" class="mt-[20px] text-[15px] leading-[20px]" />
                                            </div>
                                        </div>
                                    </section>

                                    <section x-show="formSection === 'data'" style="--admin-form-gap: 20px;">
                                        <h2 class="admin-section-title mb-[20px]">Perfil público</h2>
                                        <div class="grid grid-cols-1 gap-[20px] sm:grid-cols-2">
                                            @php($profileImages = [
                                                ['model' => 'userPhoto', 'remove' => 'removeUserPhoto', 'label' => 'Foto · opcional', 'noun' => 'foto', 'current' => ($selectedUserDetails['has_photo'] ?? false) ? ($selectedUserDetails['photo'] ?? null) : null, 'file' => $userPhoto, 'removing' => $removeUserPhoto, 'shape' => 'h-[80px] w-[80px] rounded-full'],
                                                ['model' => 'userCover', 'remove' => 'removeUserCover', 'label' => 'Portada · opcional', 'noun' => 'portada', 'current' => $selectedUserDetails['cover'] ?? null, 'file' => $userCover, 'removing' => $removeUserCover, 'shape' => 'h-[80px] w-full rounded-xl'],
                                            ])
                                            @foreach ($profileImages as $i => $image)
                                                @php($profileImages[$i]['preview'] = $image['file'] && $image['file']->isPreviewable() ? $image['file']->temporaryUrl() : ($image['removing'] ? null : $image['current']))
                                            @endforeach
                                            {{-- Foto y portada en columnas parejas; el aviso de cada imagen ocupa el hueco que deja la otra junto a «Quitar», así no queda espacio en blanco --}}
                                            <div class="adm-img-grid min-w-0 sm:col-span-2" wire:key="admin-profile-images-{{ md5(collect($profileImages)->pluck('preview')->join('|')) }}" x-data="{ broken: { userPhoto: false, userCover: false } }">
                                                @foreach ($profileImages as $i => $image)
                                                    @php($col = $i + 1)
                                                    @php($otherCol = 2 - $i)
                                                    @php($preview = $image['preview'])
                                                    @php($otherHasRemove = (bool) $profileImages[1 - $i]['preview'])
                                                    @php($noteCol = ! $preview ? $col : ($otherHasRemove ? $col : $otherCol))
                                                    @php($noteRow = ! $preview || ! $otherHasRemove ? 4 : 5)
                                                    <span class="{{ $detailLabel }}" style="--c: {{ $col }}; --r: 1;">{{ $image['label'] }}</span>
                                                    @if ($preview)
                                                        <img src="{{ $preview }}" alt="Vista de la {{ $image['noun'] }}" x-on:error="broken.{{ $image['model'] }} = true" x-show="! broken.{{ $image['model'] }}" style="--c: {{ $col }}; --r: 2;" class="border border-zinc-200 object-cover {{ $image['shape'] }}">
                                                    @endif
                                                    <label class="{{ $detailSecondaryButton }} inline-flex w-full cursor-pointer items-center justify-center" style="--c: {{ $col }}; --r: 3;">
                                                        <span wire:loading.remove wire:target="{{ $image['model'] }}">{{ $preview ? 'Cambiar' : 'Subir' }} {{ $image['noun'] }}</span>
                                                        <span wire:loading wire:target="{{ $image['model'] }}">Subiendo…</span>
                                                        <input type="file" accept="image/png,image/jpeg" wire:model="{{ $image['model'] }}" x-on:change="$wire.set('{{ $image['remove'] }}', false, false)" x-on:livewire-upload-error="$dispatch('notify', { message: 'No se pudo subir la {{ $image['noun'] }}. Intenta con otra imagen JPG o PNG.', type: 'error' })" class="sr-only">
                                                    </label>
                                                    @if ($preview)
                                                        <button type="button" x-on:click="$wire.set('{{ $image['model'] }}', null, false); $wire.set('{{ $image['remove'] }}', true)" class="{{ $detailSecondaryButton }} w-full" style="--c: {{ $col }}; --r: 4;">Quitar {{ $image['noun'] }}</button>
                                                        <p class="org-help adm-img-note" x-show="broken.{{ $image['model'] }}" x-cloak style="--c: {{ $noteCol }}; --r: {{ $noteRow }};">No se encontró el archivo de la {{ $image['noun'] }}. Sube otra o quítala.</p>
                                                    @elseif ($image['removing'] && $image['current'])
                                                        <p class="org-help adm-img-note" style="--c: {{ $col }}; --r: 4;">Se quitará al guardar.</p>
                                                    @endif
                                                    @error($image['model'])
                                                        <p class="text-[15px] leading-[20px] text-red-600" style="--c: {{ $col }}; --r: 6;">{{ $message }}</p>
                                                    @enderror
                                                @endforeach
                                            </div>
                                            <div class="min-w-0 sm:col-span-2">
                                                <label for="edit-description" class="{{ $detailLabel }}">Descripción · opcional</label>
                                                <textarea id="edit-description" rows="3" maxlength="500" class="{{ $detailInput }}" wire:model="userForm.profile_description"></textarea>
                                                <x-input-error for="userForm.profile_description" class="mt-[20px] text-[15px] leading-[20px]" />
                                            </div>
                                            <div class="min-w-0">
                                                <label for="edit-instagram" class="{{ $detailLabel }}">Instagram · opcional</label>
                                                <input id="edit-instagram" type="url" placeholder="https://instagram.com/…" class="{{ $detailInput }}" wire:model="userForm.instagram_url">
                                                <x-input-error for="userForm.instagram_url" class="mt-[20px] text-[15px] leading-[20px]" />
                                            </div>
                                            <div class="min-w-0">
                                                <label for="edit-facebook" class="{{ $detailLabel }}">Facebook · opcional</label>
                                                <input id="edit-facebook" type="url" placeholder="https://facebook.com/…" class="{{ $detailInput }}" wire:model="userForm.facebook_url">
                                                <x-input-error for="userForm.facebook_url" class="mt-[20px] text-[15px] leading-[20px]" />
                                            </div>
                                        </div>
                                    </section>

                                    <section x-show="formSection === 'data'" style="--admin-form-gap: 20px;">
                                        <h2 class="admin-section-title mb-[20px]">Perfil organizacional</h2>
                                        <div class="grid grid-cols-1 gap-[20px] sm:grid-cols-2">
                                            <div class="min-w-0 sm:col-span-2">
                                                <label for="edit-role" class="{{ $detailLabel }}">Rol en el sistema</label>
                                                <x-administration-search-picker style="margin-top: 20px;" input-id="edit-role" model="userForm.role_id" :selected="$userForm['role_id'] ?? null" :items="$roles->map(fn ($availableRole) => ['id' => $availableRole->id, 'label' => $availableRole->role])" placeholder="Buscar rol..." empty-message="No se encontraron roles." />
                                                <x-input-error for="userForm.role_id" class="mt-[20px] text-[15px] leading-[20px]" />
                                            </div>
                                            <div class="min-w-0">
                                                <label for="edit-position" class="{{ $detailLabel }}">Puesto de trabajo</label>
                                                <x-administration-search-picker style="margin-top: 20px;" input-id="edit-position" model="userForm.job_position_id" :selected="$userForm['job_position_id'] ?? null" :items="$jobPositions->map(fn ($position) => ['id' => $position->id, 'label' => $position->name, 'meta' => $position->payment_type === 'hourly' ? 'Pago por hora' : 'Tiempo completo'])" placeholder="Buscar puesto..." empty-message="No se encontraron puestos." />
                                                <x-input-error for="userForm.job_position_id" class="mt-[20px] text-[15px] leading-[20px]" />
                                            </div>
                                            <div class="min-w-0">
                                                <label for="edit-area" class="{{ $detailLabel }}">Área / departamento · opcional</label>
                                                <x-administration-search-picker style="margin-top: 20px;" input-id="edit-area" model="userForm.physical_area_id" :selected="$userForm['physical_area_id'] ?? null" :items="$physicalAreas->map(fn ($area) => ['id' => $area->id, 'label' => $area->name])" placeholder="Buscar área o departamento..." empty-message="No se encontraron áreas." clear-label="Sin área" />
                                                <x-input-error for="userForm.physical_area_id" class="mt-[20px] text-[15px] leading-[20px]" />
                                            </div>
                                        </div>
                                    </section>

                                    <section x-show="formSection === 'clock'" style="--admin-form-gap: 20px;">
                                        <h2 class="admin-section-title mb-[20px]">Configuración del checador{{ ($userForm['is_hourly_position'] ?? false) ? ' y nómina' : '' }}</h2>
                                        <div class="grid grid-cols-1 gap-[20px] sm:grid-cols-2">
                                            <div class="min-w-0 sm:col-span-2">
                                                <label for="edit-employee-id" class="{{ $detailLabel }}">ID del reloj checador · opcional</label>
                                                {{-- Lista flotante (igual que los demás selectores): se dibuja encima de todo y nunca la corta el formulario.
                                                     El campo acepta también un ID que no esté en la lista. --}}
                                                <div
                                                    class="relative mt-[20px]"
                                                    x-data="{
                                                        open: false,
                                                        search: @js((string) ($userForm['employee_id'] ?? '')),
                                                        style: '',
                                                        place() {
                                                            const rect = this.$refs.input.getBoundingClientRect();
                                                            const rowHeight = this.$refs.list?.querySelector('[role=option]')?.offsetHeight || 55;
                                                            const visible = [...(this.$refs.list?.querySelectorAll('[role=option]') || [])].filter((row) => row.style.display !== 'none').length;
                                                            const wanted = Math.max(1, Math.min(visible || 1, 5)) * rowHeight;
                                                            const below = window.innerHeight - rect.bottom - 18, above = rect.top - 18;
                                                            const up = below < Math.min(wanted, rowHeight * 3) && above > below;
                                                            const height = Math.min(wanted, Math.max(1, Math.floor((up ? above : below) / rowHeight)) * rowHeight);
                                                            const top = up ? rect.top - 10 - height - 2 : rect.bottom + 10;
                                                            this.style = `position: fixed; left: ${rect.left}px; top: ${top}px; width: ${rect.width}px; --picker-max: ${height}px; z-index: 200100;`;
                                                        },
                                                        show() { this.open = true; this.$nextTick(() => this.place()); },
                                                        pick(id) { this.search = id; $wire.set('userForm.employee_id', id); this.open = false; },
                                                    }"
                                                    @click.outside="if (! ($refs.list && $refs.list.contains($event.target))) open = false"
                                                    @keydown.escape.window="open = false"
                                                    @scroll.window.capture="open && floatingScroll($event, $root, $refs.list, () => open = false, () => place())"
                                                    @resize.window="if (open) place()"
                                                >
                                                    <input
                                                        id="edit-employee-id"
                                                        x-ref="input"
                                                        type="text"
                                                        autocomplete="off"
                                                        maxlength="50"
                                                        class="{{ $detailInput }} !mt-0 pr-12"
                                                        wire:model="userForm.employee_id"
                                                        x-model="search"
                                                        @input="show()"
                                                        @focus="show()"
                                                        @click="show()"
                                                        aria-autocomplete="list"
                                                        aria-controls="employee-id-suggestions"
                                                        x-bind:aria-expanded="open"
                                                    >
                                                    <button type="button" class="admin-picker-chevron absolute inset-y-0 right-0 flex w-[48px] items-center justify-center focus:outline-none focus:ring-0" @click="open ? open = false : show()" aria-label="Mostrar sugerencias del reloj checador">
                                                        <svg class="h-4 w-4" x-bind:class="open ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="m19 9-7 7-7-7" /></svg>
                                                    </button>

                                                    <template x-teleport="body">
                                                        <div id="employee-id-suggestions" x-ref="list" x-cloak x-show="open" :style="style" data-panel class="panel-border overflow-hidden rounded-xl border" role="listbox">
                                                            <div x-data="backupOverlayScroll()" x-effect="open; search; $nextTick(() => update())" class="relative">
                                                                <div x-ref="scroller" @scroll="update()" @mouseenter="update()" class="administration-form-scrollbar employee-picker-scroll overflow-y-auto overscroll-contain" style="max-height: var(--picker-max, 16rem);">
                                                                    @foreach ($employeeIdSuggestions as $employeeIdSuggestion)
                                                                        <button
                                                                            type="button"
                                                                            data-employee-id="{{ $employeeIdSuggestion->employeeID }}"
                                                                            data-person-name="{{ $employeeIdSuggestion->personName ?: 'Nombre no disponible' }}"
                                                                            x-show="!search || $el.dataset.employeeId.toLowerCase().includes(String(search).toLowerCase()) || $el.dataset.personName.toLowerCase().includes(String(search).toLowerCase())"
                                                                            @click="pick($el.dataset.employeeId)"
                                                                            class="panel-option flex w-full min-w-0 items-center justify-between gap-[20px] p-[20px] text-left leading-none focus:outline-none"
                                                                            role="option"
                                                                        >
                                                                            <span class="min-w-0 flex-1 truncate leading-none" title="{{ $employeeIdSuggestion->personName ?: 'Nombre no disponible' }}">{{ $employeeIdSuggestion->personName ?: 'Nombre no disponible' }}</span>
                                                                            <span class="shrink-0 text-right leading-none">{{ $employeeIdSuggestion->employeeID }}</span>
                                                                        </button>
                                                                    @endforeach
                                                                </div>
                                                                <span x-show="visible" x-cloak class="administration-form-thumb" :style="`height:${height}px; transform:translateY(${top}px)`" aria-hidden="true"></span>
                                                            </div>
                                                        </div>
                                                    </template>
                                                </div>
                                                <p class="org-help org-text20 org-after-label">Selecciona un ID registrado; la sugerencia muestra el nombre detectado por el checador.</p>
                                                <x-input-error for="userForm.employee_id" class="mt-[20px] text-[15px] leading-[20px]" />
                                            </div>

                                            @if ($userForm['is_hourly_position'] ?? false)
                                                <div class="min-w-0">
                                                    <label for="edit-hourly-rate" class="{{ $detailLabel }}">Precio por hora · opcional</label>
                                                    <input id="edit-hourly-rate" type="number" step="0.01" class="{{ $detailInput }}" wire:model="userForm.hourly_rate">
                                                    <x-input-error for="userForm.hourly_rate" class="mt-[20px] text-[15px] leading-[20px]" />
                                                </div>
                                                <div class="min-w-0">
                                                    <label for="edit-food-allowance" class="{{ $detailLabel }}">Apoyo por día · opcional</label>
                                                    <input id="edit-food-allowance" type="number" step="0.01" class="{{ $detailInput }}" wire:model="userForm.food_allowance">
                                                    <x-input-error for="userForm.food_allowance" class="mt-[20px] text-[15px] leading-[20px]" />
                                                </div>
                                            @endif
                                        </div>
                                    </section>

                                    @if ($canManagePermissions)
                                    <section x-show="formSection === 'access'" x-data="{ openModule: null }" style="--admin-form-gap: 20px;">
                                        <h2 class="admin-section-title org-title15">Accesos individuales</h2>
                                        @if ((int) $selectedUserId === (int) auth()->id())
                                            <p class="org-help !mt-0">Por seguridad no puedes modificar tus propios accesos desde esta ficha.</p>
                                        @else
                                            <p class="org-text20 text-[15px] text-zinc-500">Aquí aparecen todos los apartados disponibles para Administradores y Becarios. Marca solamente los que podrá ver esta persona.</p>
                                            {{-- Dos desplegables: «Selección» (qué accesos quedan marcados) y «Vista» (mostrar u ocultar las carpetas). --}}
                                            <div class="mt-[20px] grid grid-cols-2 gap-[20px]">
                                                <div class="org-access-actions relative" x-data="{ menu: false }" @click.outside="menu = false" @keydown.escape.stop="menu = false">
                                                    <button type="button" @click="menu = ! menu" :aria-expanded="menu" aria-haspopup="menu" class="{{ $detailInput }} org-access-actions-btn focus:outline-none focus:ring-0">
                                                        <span class="min-w-0 flex-1 truncate text-left">Selección</span>
                                                        <svg class="h-5 w-5 shrink-0 transition-transform duration-200" :class="menu ? 'rotate-180' : ''" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m6 9 6 6 6-6" /></svg>
                                                    </button>
                                                    <div x-show="menu" x-cloak x-transition.opacity.duration.150ms class="org-filter-menu org-access-actions-menu" role="menu">
                                                        <button type="button" role="menuitem" @click="menu = false; $wire.restoreSavedUserPermissions()" class="org-filter-option focus:outline-none"><span>Restablecer como estaba</span></button>
                                                        <button type="button" role="menuitem" @click="menu = false; $wire.restoreUserRolePermissions()" class="org-filter-option focus:outline-none"><span>Usar el paquete del rol</span></button>
                                                        <button type="button" role="menuitem" @click="menu = false; $wire.selectAllUserPermissions()" class="org-filter-option focus:outline-none"><span>Seleccionar todo</span></button>
                                                        <button type="button" role="menuitem" @click="menu = false; $wire.clearUserPermissions()" class="org-filter-option focus:outline-none"><span>Quitar todo</span></button>
                                                    </div>
                                                </div>
                                                <div class="org-access-actions relative" x-data="{ menu: false }" @click.outside="menu = false" @keydown.escape.stop="menu = false">
                                                    <button type="button" @click="menu = ! menu" :aria-expanded="menu" aria-haspopup="menu" class="{{ $detailInput }} org-access-actions-btn focus:outline-none focus:ring-0">
                                                        <span class="min-w-0 flex-1 truncate text-left">Vista</span>
                                                        <svg class="h-5 w-5 shrink-0 transition-transform duration-200" :class="menu ? 'rotate-180' : ''" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m6 9 6 6 6-6" /></svg>
                                                    </button>
                                                    <div x-show="menu" x-cloak x-transition.opacity.duration.150ms class="org-filter-menu org-access-actions-menu" role="menu">
                                                        <button type="button" role="menuitem" @click="menu = false; $dispatch('org-tree-expand', true)" class="org-filter-option focus:outline-none"><span>Mostrar todo</span></button>
                                                        <button type="button" role="menuitem" @click="menu = false; $dispatch('org-tree-expand', false)" class="org-filter-option focus:outline-none"><span>Ocultar todo</span></button>
                                                    </div>
                                                </div>
                                            </div>
                                            {{-- Accesos como un directorio: «Todos los apartados» contiene una carpeta por módulo y cada carpeta sus apartados. Cada carpeta se muestra u oculta con su flecha y su casilla marca o quita todo lo que contiene. --}}
                                            @php($permissionModules = $availableUserPermissions->groupBy(fn ($permission) => $permission->module ?: 'General')->sortKeysUsing(fn ($a, $b) => strcmp(\Illuminate\Support\Str::lower(\Illuminate\Support\Str::ascii($a)), \Illuminate\Support\Str::lower(\Illuminate\Support\Str::ascii($b)))))
                                            <div class="org-tree mt-[20px]" x-data="{ rootOpen: true, open: {}, count: 0, total: {{ $availableUserPermissions->count() }}, refresh() { this.count = this.$el.querySelectorAll('input[data-permission]:checked').length }, setAll(value) { this.rootOpen = true; const next = {}; this.$el.querySelectorAll('[data-module-index]').forEach((el) => next[el.dataset.moduleIndex] = value); this.open = next } }" @org-tree-expand.window="setAll($event.detail)" x-init="refresh()" @change="refresh()" x-effect="$wire.userEffectivePermissionIds; $nextTick(() => refresh())">
                                                <div class="org-tree-row org-tree-root">
                                                    <button type="button" @click="rootOpen = ! rootOpen" :aria-expanded="rootOpen" class="org-tree-toggle focus:outline-none focus:ring-0" aria-label="Mostrar u ocultar todos los apartados"><svg class="org-tree-chevron" :class="rootOpen ? 'is-open' : ''" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m9 6 6 6-6 6" /></svg></button>
                                                    <div class="org-tree-box">
                                                        <input type="checkbox" :checked="total > 0 && count === total" @click.prevent="count === total ? $wire.clearUserPermissions() : $wire.selectAllUserPermissions()" class="h-4 w-4 shrink-0 focus:outline-none focus:ring-0" aria-label="Marcar o quitar todos los apartados">
                                                        <span class="org-tree-label">Todos los apartados</span>
                                                        <span class="org-module-count"><span x-text="count"></span><span>de</span><span x-text="total"></span></span>
                                                    </div>
                                                </div>
                                                <div x-show="rootOpen" class="org-tree-children">
                                                    @foreach ($permissionModules as $module => $modulePermissions)
                                                        <div wire:key="permission-module-{{ $loop->index }}" data-module-index="{{ $loop->index }}" class="org-tree-node" x-data="{ mCount: 0, mTotal: {{ $modulePermissions->count() }}, ids: @js($modulePermissions->pluck('id')->map(fn ($id) => (int) $id)->values()), mRefresh() { this.mCount = this.$el.querySelectorAll('input[data-permission]:checked').length } }" x-init="mRefresh()" @change="mRefresh()" x-effect="$wire.userEffectivePermissionIds; $nextTick(() => mRefresh())">
                                                            <div class="org-tree-row">
                                                                <button type="button" @click="open[{{ $loop->index }}] = ! open[{{ $loop->index }}]" :aria-expanded="!! open[{{ $loop->index }}]" class="org-tree-toggle focus:outline-none focus:ring-0" aria-label="Mostrar u ocultar {{ $module }}"><svg class="org-tree-chevron" :class="open[{{ $loop->index }}] ? 'is-open' : ''" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m9 6 6 6-6 6" /></svg></button>
                                                                <div class="org-tree-box">
                                                                    <input type="checkbox" :checked="mCount === mTotal" @click.prevent="$wire.toggleUserPermissionGroup(ids, mCount !== mTotal)" class="h-4 w-4 shrink-0 focus:outline-none focus:ring-0" aria-label="Marcar o quitar todo {{ $module }}">
                                                                    <span class="org-tree-label">{{ $module }}</span>
                                                                    <span class="org-module-count"><span x-text="mCount"></span><span>de</span><span x-text="mTotal"></span></span>
                                                                </div>
                                                            </div>
                                                            <div x-show="open[{{ $loop->index }}]" x-cloak class="org-tree-children">
                                                                @foreach ($modulePermissions as $permission)
                                                                    <label wire:key="user-permission-{{ $permission->id }}" class="org-tree-row org-tree-leaf access-permission-row">
                                                                        <span class="org-tree-box" @if ($permission->description) data-tip="{{ $permission->description }}" @endif>
                                                                            <input type="checkbox" data-permission value="{{ $permission->id }}" wire:model="userEffectivePermissionIds" class="h-4 w-4 shrink-0 focus:outline-none focus:ring-0">
                                                                            <span class="org-pick-text">
                                                                                <span class="org-pick-name">{{ $permission->name }}</span>
                                                                            </span>
                                                                        </span>
                                                                    </label>
                                                                @endforeach
                                                            </div>
                                                        </div>
                                                    @endforeach
                                                </div>
                                            </div>
                                        @endif
                                    </section>
                                    @endif

                                    <section x-show="formSection === 'data'" style="--admin-form-gap: 20px;">
                                        <h2 class="admin-section-title mb-[20px]">Contraseña</h2>
                                        <div class="grid grid-cols-1 gap-[20px] sm:grid-cols-2">
                                            <div class="min-w-0">
                                                <label for="edit-password" class="{{ $detailLabel }}">{{ $isCreatingUser ? 'Contraseña' : 'Nueva contraseña (opcional)' }}</label>
                                                <input id="edit-password" type="password" autocomplete="new-password" class="{{ $detailInput }}" wire:model="userForm.password">
                                                <x-input-error for="userForm.password" class="mt-[20px] text-[15px] leading-[20px]" />
                                            </div>
                                            <div class="min-w-0">
                                                <label for="edit-password-confirmation" class="{{ $detailLabel }}">Confirmar contraseña</label>
                                                <input id="edit-password-confirmation" type="password" autocomplete="new-password" class="{{ $detailInput }}" wire:model="userForm.password_confirmation">
                                                <x-input-error for="userForm.password_confirmation" class="mt-[20px] text-[15px] leading-[20px]" />
                                            </div>
                                            @if ($isCreatingUser)
                                                <div class="min-w-0 sm:col-span-2 grid grid-cols-1 items-center gap-[20px] sm:grid-cols-2">
                                                    <button type="button" wire:click="suggestUserPassword" class="{{ $detailSecondaryButton }} w-full">Usar contraseña sugerida</button>
                                                    <p class="org-help adm-help-inline">Primer apellido + año + punto (por ejemplo, Ortiz{{ now()->year }}.).</p>
                                                </div>
                                            @endif
                                        </div>
                                    </section>

                                    <section x-show="formSection === 'data'" style="--admin-form-gap: 20px;">
                                        <h2 class="admin-section-title mb-[20px]">Jerarquía del despacho</h2>
                                        @php($supSelected = array_map('intval', (array) ($userForm['superior_ids'] ?? [])))
                                        @php($subSelected = array_map('intval', (array) ($userForm['subordinate_ids'] ?? [])))
                                        @php($supMarked = $superiorCandidates->whereIn('id', $supSelected)->count())
                                        @php($subMarked = $subordinateCandidates->whereIn('id', $subSelected)->count())
                                        <div class="flex flex-col gap-[20px]">
                                            <div class="min-w-0" x-data="{ q: '', f: 'all', menu: false, open: false, empty: false, check() { setTimeout(() => { const rows = [...this.$el.querySelectorAll('#edit-superiors > div')]; this.empty = rows.length > 0 && ! rows.some((row) => row.style.display !== 'none'); }, 30); }, up: false, place() { const box = this.$root.querySelector('.org-search-filter'), sheet = this.$root.closest('[data-form-scroll]'); if (! box || ! sheet) return; const r = box.getBoundingClientRect(), s = sheet.getBoundingClientRect(), need = (this.open ? 266 : 160) + 30; const below = s.bottom - r.bottom, above = r.top - s.top; this.up = below < need && above > below; } }" x-effect="q; f; check(); if (open || menu) $nextTick(() => place())">
                                                <span id="edit-superiors-label" class="{{ $detailLabel }}" style="line-height: 15px !important;">Jefe directo</span>
                                                <p class="org-help org-text20 org-after-label">Marca a una sola persona; vuelve a marcarla para quitarla. Debe estar asignada al organigrama.</p>
                                                <div class="org-search-filter relative" @click.outside="menu = false; open = false" @keydown.escape.stop="menu = false; open = false">
                                                    <input type="search" x-model="q" wire:model.live.debounce.300ms="superiorSearch" @input="open = true; check()" @focus="open = true; menu = false" @click="open = true; menu = false" placeholder="Buscar por nombre o correo…" aria-label="Buscar persona" class="{{ $detailInput }} org-search-filter-input">
                                                    <button type="button" @click="menu = ! menu; open = false" :aria-expanded="menu" aria-haspopup="listbox" :class="{ 'is-filtered': f !== 'all' }" class="{{ $detailSecondaryButton }} org-filter-btn focus:outline-none focus:ring-0" title="Filtrar la lista">
                                                        <span x-text="{ all: 'Todos', on: 'Marcados', off: 'Sin marcar' }[f]">Todos</span>
                                                        <svg class="h-[15px] w-[15px] shrink-0 transition-transform duration-150" :class="{ 'rotate-180': menu }" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m6 9 6 6 6-6" /></svg>
                                                    </button>
                                                    <div x-show="menu" x-cloak class="org-filter-menu" :class="{ 'is-up': up }" role="listbox" aria-label="Mostrar">
                                                        <button type="button" role="option" :aria-selected="f === 'all'" @click="f = 'all'; menu = false; check()" class="org-filter-option focus:outline-none"><span>Todos</span><svg x-show="f === 'all'" x-cloak class="h-[15px] w-[15px]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m5 13 4 4L19 7" /></svg></button>
                                                        <button type="button" role="option" :aria-selected="f === 'on'" @click="f = 'on'; menu = false; check()" class="org-filter-option focus:outline-none"><span>Marcados ({{ $supMarked }})</span><svg x-show="f === 'on'" x-cloak class="h-[15px] w-[15px]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m5 13 4 4L19 7" /></svg></button>
                                                        <button type="button" role="option" :aria-selected="f === 'off'" @click="f = 'off'; menu = false; check()" class="org-filter-option focus:outline-none"><span>Sin marcar ({{ $superiorCandidateTotal - $supMarked }})</span><svg x-show="f === 'off'" x-cloak class="h-[15px] w-[15px]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m5 13 4 4L19 7" /></svg></button>
                                                    </div>
                                                <div x-data="backupOverlayScroll()" x-effect="q; f; $nextTick(() => update())" x-show="open" x-cloak x-transition.opacity.duration.150ms :class="{ 'is-up': up }" class="org-pick-box org-pick-drop overflow-hidden">
                                                    <div id="edit-superiors" x-ref="scroller" @scroll="update()" @mouseenter="update()" class="hierarchy-selection-list administration-form-scrollbar block w-full text-[15px]" role="group" aria-labelledby="edit-superiors-label">
                                                        @forelse ($superiorCandidates as $superiorCandidate)
                                                            <div wire:key="superior-candidate-{{ $superiorCandidate->id }}" x-show="(!q || @js(mb_strtolower(trim($superiorCandidate->name.' '.$superiorCandidate->last_name).' '.$superiorCandidate->email)).includes(q.toLowerCase().trim())) && (f === 'all' || (f === 'on') === @js(in_array((int) $superiorCandidate->id, $supSelected, true)))">
                                                                <label class="org-pick-row flex cursor-pointer items-center gap-[20px] text-left">
                                                                    <input type="checkbox" value="{{ $superiorCandidate->id }}" wire:click="toggleSuperior({{ $superiorCandidate->id }})" @checked(in_array($superiorCandidate->id, $userForm['superior_ids'] ?? [])) class="h-4 w-4 shrink-0 focus:outline-none focus:ring-0">
                                                                    <span class="org-pick-text" title="{{ trim($superiorCandidate->name.' '.$superiorCandidate->last_name) }} — {{ mb_strtolower((string) $superiorCandidate->email) }}"><span class="org-pick-name">{{ trim($superiorCandidate->name.' '.$superiorCandidate->last_name) }}</span><span class="org-pick-mail">{{ mb_strtolower((string) $superiorCandidate->email) }}</span></span>
                                                                </label>
                                                            </div>
                                                        @empty
                                                            <p class="org-empty-state">No hay colaboradores asignados al organigrama.</p>
                                                        @endforelse
                                                        @if ($superiorCandidateTotal > $superiorCandidates->count())<p class="org-empty-state">Se muestran {{ $superiorCandidates->count() }} de {{ $superiorCandidateTotal }}. Escribe para buscar a los demás.</p>@endif
                                                        <p x-show="empty" x-cloak class="org-empty-state">No se encontró a nadie.</p>
                                                    </div>
                                                    <span x-show="visible" x-cloak class="administration-form-thumb" :style="`height:${height}px; transform:translateY(${top}px)`" aria-hidden="true"></span>
                                                </div>
                                                </div>
                                                <p x-show="! open" class="org-help org-pick-summary">@php($marked = $superiorCandidates->whereIn('id', $supSelected)->map(fn ($u) => trim($u->name.' '.$u->last_name)))@if ($marked->isEmpty())Nadie marcado.@else Marcados: {{ $marked->join(', ') }}@endif</p>
                                                <x-input-error for="userForm.superior_ids" class="mt-[20px] text-[15px] leading-[20px]" />
                                            </div>

                                            <div class="min-w-0" x-data="{ q: '', f: 'all', menu: false, open: false, empty: false, check() { setTimeout(() => { const rows = [...this.$el.querySelectorAll('#edit-subordinates > div')]; this.empty = rows.length > 0 && ! rows.some((row) => row.style.display !== 'none'); }, 30); }, up: false, place() { const box = this.$root.querySelector('.org-search-filter'), sheet = this.$root.closest('[data-form-scroll]'); if (! box || ! sheet) return; const r = box.getBoundingClientRect(), s = sheet.getBoundingClientRect(), need = (this.open ? 266 : 160) + 30; const below = s.bottom - r.bottom, above = r.top - s.top; this.up = below < need && above > below; } }" x-effect="q; f; check(); if (open || menu) $nextTick(() => place())">
                                                <span id="edit-subordinates-label" class="{{ $detailLabel }}" style="line-height: 15px !important;">Subordinados directos</span>
                                                <p class="org-help org-text20 org-after-label">Solo aparecen personas sin jefe o que ya te reportan directamente.</p>
                                                <div class="org-search-filter relative" @click.outside="menu = false; open = false" @keydown.escape.stop="menu = false; open = false">
                                                    <input type="search" x-model="q" wire:model.live.debounce.300ms="subordinateSearch" @input="open = true; check()" @focus="open = true; menu = false" @click="open = true; menu = false" placeholder="Buscar por nombre o correo…" aria-label="Buscar persona" class="{{ $detailInput }} org-search-filter-input">
                                                    <button type="button" @click="menu = ! menu; open = false" :aria-expanded="menu" aria-haspopup="listbox" :class="{ 'is-filtered': f !== 'all' }" class="{{ $detailSecondaryButton }} org-filter-btn focus:outline-none focus:ring-0" title="Filtrar la lista">
                                                        <span x-text="{ all: 'Todos', on: 'Marcados', off: 'Sin marcar' }[f]">Todos</span>
                                                        <svg class="h-[15px] w-[15px] shrink-0 transition-transform duration-150" :class="{ 'rotate-180': menu }" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m6 9 6 6 6-6" /></svg>
                                                    </button>
                                                    <div x-show="menu" x-cloak class="org-filter-menu" :class="{ 'is-up': up }" role="listbox" aria-label="Mostrar">
                                                        <button type="button" role="option" :aria-selected="f === 'all'" @click="f = 'all'; menu = false; check()" class="org-filter-option focus:outline-none"><span>Todos</span><svg x-show="f === 'all'" x-cloak class="h-[15px] w-[15px]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m5 13 4 4L19 7" /></svg></button>
                                                        <button type="button" role="option" :aria-selected="f === 'on'" @click="f = 'on'; menu = false; check()" class="org-filter-option focus:outline-none"><span>Marcados ({{ $subMarked }})</span><svg x-show="f === 'on'" x-cloak class="h-[15px] w-[15px]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m5 13 4 4L19 7" /></svg></button>
                                                        <button type="button" role="option" :aria-selected="f === 'off'" @click="f = 'off'; menu = false; check()" class="org-filter-option focus:outline-none"><span>Sin marcar ({{ $subordinateCandidateTotal - $subMarked }})</span><svg x-show="f === 'off'" x-cloak class="h-[15px] w-[15px]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m5 13 4 4L19 7" /></svg></button>
                                                    </div>
                                                <div x-data="backupOverlayScroll()" x-effect="q; f; $nextTick(() => update())" x-show="open" x-cloak x-transition.opacity.duration.150ms :class="{ 'is-up': up }" class="org-pick-box org-pick-drop overflow-hidden">
                                                    <div id="edit-subordinates" x-ref="scroller" @scroll="update()" @mouseenter="update()" class="hierarchy-selection-list administration-form-scrollbar block w-full text-[15px]" role="group" aria-labelledby="edit-subordinates-label">
                                                        @forelse ($subordinateCandidates as $subordinateCandidate)
                                                            <div wire:key="subordinate-candidate-{{ $subordinateCandidate->id }}" x-show="(!q || @js(mb_strtolower(trim($subordinateCandidate->name.' '.$subordinateCandidate->last_name).' '.$subordinateCandidate->email)).includes(q.toLowerCase().trim())) && (f === 'all' || (f === 'on') === @js(in_array((int) $subordinateCandidate->id, $subSelected, true)))">
                                                                <label class="org-pick-row flex cursor-pointer items-center gap-[20px] text-left">
                                                                    <input type="checkbox" value="{{ $subordinateCandidate->id }}" wire:model.live="userForm.subordinate_ids" class="h-4 w-4 shrink-0 focus:outline-none focus:ring-0">
                                                                    <span class="org-pick-text" title="{{ trim($subordinateCandidate->name.' '.$subordinateCandidate->last_name) }} — {{ mb_strtolower((string) $subordinateCandidate->email) }}"><span class="org-pick-name">{{ trim($subordinateCandidate->name.' '.$subordinateCandidate->last_name) }}</span><span class="org-pick-mail">{{ mb_strtolower((string) $subordinateCandidate->email) }}</span></span>
                                                                </label>
                                                            </div>
                                                        @empty
                                                            <p class="org-empty-state">No hay colaboradores disponibles.</p>
                                                        @endforelse
                                                        @if ($subordinateCandidateTotal > $subordinateCandidates->count())<p class="org-empty-state">Se muestran {{ $subordinateCandidates->count() }} de {{ $subordinateCandidateTotal }}. Escribe para buscar a los demás.</p>@endif
                                                        <p x-show="empty" x-cloak class="org-empty-state">No se encontró a nadie.</p>
                                                    </div>
                                                    <span x-show="visible" x-cloak class="administration-form-thumb" :style="`height:${height}px; transform:translateY(${top}px)`" aria-hidden="true"></span>
                                                </div>
                                                </div>
                                                <p x-show="! open" class="org-help org-pick-summary">@php($marked = $subordinateCandidates->whereIn('id', $subSelected)->map(fn ($u) => trim($u->name.' '.$u->last_name)))@if ($marked->isEmpty())Nadie marcado.@else Marcados: {{ $marked->join(', ') }}@endif</p>
                                                <x-input-error for="userForm.subordinate_ids" class="mt-[20px] text-[15px] leading-[20px]" />
                                            </div>
                                        </div>
                                    </section>

                                    @unless ($isCreatingUser)
                                        {{-- Última pestaña: quitar del organigrama (no borra nada) o eliminar a la persona escribiendo su nombre completo. --}}
                                        <section x-show="formSection === 'delete'" x-cloak style="--admin-form-gap: 20px;">
                                            {{-- Primero se elige qué hacer (como las filas de Accesos); abajo solo aparece lo de esa opción y el botón del pie cambia (negro para quitar, rojo para eliminar). --}}
                                            @php($deleteSuperior = $selectedUserDetails['superiors'][0] ?? null)
                                            @php($deleteTeam = count($selectedUserDetails['subordinates'] ?? []))
                                            <h2 class="admin-section-title org-title15">¿Qué quieres hacer?</h2>
                                            <div class="grid grid-cols-2 gap-[20px]">
                                                <button type="button" @click="deleteMode = 'remove'" :aria-pressed="deleteMode === 'remove'" :class="deleteMode === 'remove' ? 'is-on' : ''" class="org-delete-option focus:outline-none focus:ring-0"><span class="org-delete-radio" aria-hidden="true"></span><span class="min-w-0 truncate">Quitar del organigrama</span></button>
                                                <button type="button" @click="deleteMode = 'delete'" :aria-pressed="deleteMode === 'delete'" :class="deleteMode === 'delete' ? 'is-on' : ''" class="org-delete-option focus:outline-none focus:ring-0"><span class="org-delete-radio" aria-hidden="true"></span><span class="min-w-0 truncate">Eliminar del sistema</span></button>
                                            </div>
                                            <div class="mt-[20px]">
                                                <p x-show="deleteMode === 'remove'" class="org-text20 text-[15px] text-black">{{ $detailName }} sale del árbol y queda en «Sin asignar». No se borra ningún dato y después puedes volver a acomodarlo arrastrándolo.</p>
                                                <p x-show="deleteMode === 'delete'" x-cloak class="org-text20 text-[15px] text-black">Esta acción no se puede deshacer: {{ $detailName }} se borra del sistema por completo.</p>
                                                <p class="org-text20 org-after-label text-[15px] text-black">
                                                    @if ($deleteTeam > 0)
                                                        Su equipo directo ({{ $deleteTeam }} {{ $deleteTeam === 1 ? 'persona' : 'personas' }}) pasará a reportar a <span class="font-semibold">{{ $deleteSuperior ?: 'nadie (quedará sin jefe)' }}</span>.
                                                    @else
                                                        No tiene equipo directo a su cargo: nadie más cambia de jefe.
                                                    @endif
                                                </p>
                                                <div x-show="deleteMode === 'delete'" x-cloak>
                                                    <p class="org-text20 org-after-label text-[15px] text-black">Para confirmar, escribe su nombre completo: <span class="font-semibold text-red-700">{{ $detailName }}</span></p>
                                                    <label for="delete-user-confirmation" class="org-delete-label {{ $detailLabel }}">Nombre completo</label>
                                                    <input id="delete-user-confirmation" type="text" autocomplete="off" wire:model="deleteConfirmationName" @keydown.enter.prevent="$wire.deleteSelectedUser()" class="{{ $detailInput }}" placeholder="Nombre completo del usuario">
                                                </div>
                                            </div>
                                        </section>
                                    @endunless
                                </div>
                            </div>
                        </div>
                        <span x-show="visible" x-cloak class="administration-form-thumb" :style="`height:${height}px; transform:translateY(${top}px)`" aria-hidden="true"></span>
                        <button type="button" :class="fadeBottom ? 'is-on' : ''" :tabindex="fadeBottom ? 0 : -1" :aria-hidden="! fadeBottom" @click="$el.parentElement.querySelector('[data-form-scroll]').scrollBy({ top: 250, behavior: 'smooth' })" class="org-scroll-hint focus:outline-none focus:ring-0" title="Hay más abajo" aria-label="Ver más abajo"><svg class="h-[18px] w-[18px]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m6 9 6 6 6-6" /></svg></button>
                        {{-- Flecha hacia arriba: aparece cuando hay contenido arriba (por ejemplo, al llegar hasta abajo) --}}
                        <button type="button" :class="fadeTop ? 'is-on' : ''" :tabindex="fadeTop ? 0 : -1" :aria-hidden="! fadeTop" @click="$el.parentElement.querySelector('[data-form-scroll]').scrollBy({ top: -250, behavior: 'smooth' })" class="org-scroll-hint is-up focus:outline-none focus:ring-0" title="Hay más arriba" aria-label="Ver más arriba"><svg class="h-[18px] w-[18px]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m6 15 6-6 6 6" /></svg></button>
                    </div>

                    {{-- Resumen de errores: siempre a la vista junto al botón, aunque el campo con el error esté más arriba en el formulario --}}
                    @php($saveErrors = collect($errors->getMessages())->except('deleteConfirmationName')->flatten()->unique())
                    @if ($saveErrors->isNotEmpty())
                        <div class="flex-shrink-0 border-t border-zinc-200 bg-white px-[20px] pt-[20px]" role="alert">
                            <p class="text-red-700">No se pudo guardar. Revisa lo siguiente:</p>
                            <ul class="mt-[20px] flex flex-col gap-[20px]">
                                @foreach ($saveErrors as $message)
                                    <li class="text-red-700">{{ $message }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    {{-- Los dos botones, a la derecha y del mismo ancho --}}
                    <footer class="flex flex-shrink-0 justify-end gap-[20px] border-t border-zinc-200 bg-white p-[20px]">
                        <button type="button" wire:click="closeUserDetails" class="{{ $detailSecondaryButton }} org-foot-btn">Cancelar</button>
                        @unless ($isCreatingUser)
                            <button type="button" x-show="formSection === 'delete' && deleteMode === 'remove'" x-cloak wire:click="removeSelectedUserFromChart" wire:loading.attr="disabled" wire:target="removeSelectedUserFromChart" class="{{ $detailPrimaryButton }} org-foot-btn org-foot-auto">Quitar del organigrama</button>
                            <button type="button" x-show="formSection === 'delete' && deleteMode === 'delete'" x-cloak wire:click="deleteSelectedUser" wire:loading.attr="disabled" wire:target="deleteSelectedUser" class="org-delete-btn org-foot-btn bg-red-600 inline-flex items-center justify-center text-[15px] focus:outline-none focus:ring-0">Eliminar</button>
                        @endunless
                        <button type="submit" x-show="formSection !== 'delete'" wire:loading.attr="disabled" wire:target="saveSelectedUser" class="{{ $detailPrimaryButton }} org-foot-btn">
                            <svg wire:loading wire:target="saveSelectedUser" class="h-4 w-4 animate-spin" fill="none" viewBox="0 0 24 24" aria-hidden="true">
                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" />
                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z" />
                            </svg>
                            <span wire:loading.remove wire:target="saveSelectedUser">Guardar</span>
                            <span wire:loading wire:target="saveSelectedUser">Guardando...</span>
                        </button>
                    </footer>
                </form>
            @else
                {{-- Sin menú de pestañas: los datos se ven aquí y la eliminación se pide con la X de cada nodo. --}}

                {{-- ===== CONTENIDO CON SCROLL ===== --}}
                <div x-data="backupOverlayScroll()" x-init="$nextTick(() => { const c = $refs.scroller.firstElementChild; if (c) new ResizeObserver(() => update()).observe(c); })" x-effect="$nextTick(() => update())" class="relative min-h-0 flex-1 bg-white">
                    <div x-ref="scroller" @scroll="update()" @mouseenter="update()" class="administration-form-scrollbar absolute inset-0 overflow-y-auto bg-white" style="overscroll-behavior: contain;">
                        <div class="p-[20px] text-[15px]">
                            @if ($activeTab === 'datos')
                                <div class="flex flex-col gap-[20px]">
                                    <section style="--admin-form-gap: 20px;">
                                        <h2 class="admin-section-title mb-[20px]">Datos generales</h2>
                                        <div class="grid grid-cols-1 gap-[20px] sm:grid-cols-2">
                                            <div class="min-w-0 sm:col-span-2">
                                                <span class="{{ $detailLabel }}">Nombre completo</span>
                                                <div class="{{ $detailValue }}">{{ $selectedUserDetails['name'] ?? 'N/A' }}</div>
                                            </div>
                                            <div class="min-w-0 sm:col-span-2">
                                                <span class="{{ $detailLabel }}">Correo electrónico</span>
                                                <div class="{{ $detailValue }}">{{ isset($selectedUserDetails['email']) ? mb_strtolower((string) $selectedUserDetails['email']) : 'N/A' }}</div>
                                            </div>
                                            <div class="min-w-0">
                                                <span class="{{ $detailLabel }}">Fecha de nacimiento</span>
                                                <div class="{{ $detailValue }}">{{ $selectedUserDetails['birth_date'] ?? 'No registrada' }}</div>
                                            </div>
                                            <div class="min-w-0">
                                                <span class="{{ $detailLabel }}">Sexo</span>
                                                <div class="{{ $detailValue }}">{{ $selectedUserDetails['gender'] ?? 'Sin especificar' }}</div>
                                            </div>
                                            <div class="min-w-0">
                                                <span class="{{ $detailLabel }}">Rol en el sistema</span>
                                                <div class="{{ $detailValue }}">{{ $selectedUserDetails['role'] ?: 'Sin rol' }}</div>
                                            </div>
                                            <div class="min-w-0">
                                                <span class="{{ $detailLabel }}">ID del checador</span>
                                                <div class="{{ $detailValue }}">{{ $selectedUserDetails['employee_id'] ?: 'No asignado' }}</div>
                                            </div>
                                            <div class="min-w-0">
                                                <span class="{{ $detailLabel }}">Fecha de creación</span>
                                                <div class="{{ $detailValue }}">{{ $selectedUserDetails['created_at'] ?? 'N/A' }}</div>
                                            </div>
                                            <div class="min-w-0">
                                                <span class="{{ $detailLabel }}">Última actualización</span>
                                                <div class="{{ $detailValue }}">{{ $selectedUserDetails['updated_at'] ?? 'N/A' }}</div>
                                            </div>
                                            <div class="min-w-0 sm:col-span-2">
                                                <span class="{{ $detailLabel }}">Contraseña</span>
                                                <div class="{{ $detailValue }}">••••••••</div>
                                            </div>
                                        </div>
                                    </section>

                                    <section style="--admin-form-gap: 20px;">
                                        <h2 class="admin-section-title mb-[20px]">Organizacional</h2>
                                        <div class="grid grid-cols-1 gap-[20px] sm:grid-cols-2">
                                            <div class="min-w-0">
                                                <span class="{{ $detailLabel }}">Puesto de trabajo</span>
                                                <div class="{{ $detailValue }}">{{ $selectedUserDetails['job_position'] ?: 'Sin asignar' }}</div>
                                            </div>
                                            <div class="min-w-0">
                                                <span class="{{ $detailLabel }}">Área / departamento</span>
                                                <div class="{{ $detailValue }}">{{ $selectedUserDetails['physical_area'] ?: 'Sin asignar' }}</div>
                                            </div>
                                            <div class="min-w-0 sm:col-span-2">
                                                <span class="{{ $detailLabel }}">Jefes directos</span>
                                                <div class="{{ $detailValue }}">
                                                    @if (count($selectedUserDetails['superiors'] ?? []) > 0)
                                                        {{ implode(', ', $selectedUserDetails['superiors']) }}
                                                    @else
                                                        <span>Sin jefe asignado</span>
                                                    @endif
                                                </div>
                                            </div>
                                            <div class="min-w-0 sm:col-span-2">
                                                <span class="{{ $detailLabel }}">Subordinados directos</span>
                                                <div class="{{ $detailValue }}">
                                                    @if (count($selectedUserDetails['subordinates'] ?? []) > 0)
                                                        {{ implode(', ', $selectedUserDetails['subordinates']) }}
                                                    @else
                                                        <span>Sin subordinados</span>
                                                    @endif
                                                </div>
                                            </div>
                                        </div>
                                    </section>

                                    @if ($selectedUserDetails['is_hourly_position'] ?? false)
                                        <section style="--admin-form-gap: 20px;">
                                            <h2 class="admin-section-title mb-[20px]">Datos de auxiliar</h2>
                                            <div class="grid grid-cols-1 gap-[20px] sm:grid-cols-2">
                                                <div class="min-w-0">
                                                    <span class="{{ $detailLabel }}">Precio por hora</span>
                                                    <div class="{{ $detailValue }}">${{ number_format((float) ($selectedUserDetails['hourly_rate'] ?? 0), 2) }}</div>
                                                </div>
                                                <div class="min-w-0">
                                                    <span class="{{ $detailLabel }}">Apoyo económico por día</span>
                                                    <div class="{{ $detailValue }}">${{ number_format((float) ($selectedUserDetails['food_allowance'] ?? 0), 2) }}</div>
                                                </div>
                                            </div>
                                        </section>
                                    @endif
                                </div>
                            @elseif ($activeTab === 'eliminar')
                                {{-- Lo más común es solo sacarlo del árbol: no se borra nada y su equipo pasa a su jefe --}}
                                <div>
                                    <h2 class="admin-section-title mb-[20px]">Solo quitar del organigrama</h2>
                                    <p class="-mt-[7.5px] -mb-[7.5px] text-[15px]">{{ $detailName }} sale del árbol y queda en «Sin asignar»; su equipo directo pasa a reportar a su jefe. No se borra ningún dato y después puedes volver a acomodarlo arrastrándolo.</p>
                                    <button type="button" wire:click="removeSelectedUserFromChart" wire:loading.attr="disabled" wire:target="removeSelectedUserFromChart" class="{{ $detailPrimaryButton }} mt-[20px] w-full">Solo quitar del organigrama</button>
                                </div>
                                <section class="mt-[20px]" style="--admin-form-gap: 20px;">
                                    <h2 class="admin-section-title mb-[20px]">¿Estás seguro de eliminar este usuario?</h2>
                                    <p class="-mt-[7.5px] -mb-[7.5px] text-[15px] leading-[30px] text-black">Esta acción es irreversible y eliminará permanentemente al usuario del sistema. Su equipo directo pasará a reportar a su jefe.</p>
                                    <p class="mt-[12.5px] -mb-[7.5px] text-[15px] leading-[30px] text-black">Para confirmar, escribe el nombre completo del usuario: <span class="text-red-700">{{ $detailName }}</span></p>
                                    <label for="delete-user-confirmation" class="mt-[20px] {{ $detailLabel }}">Nombre completo</label>
                                    <input id="delete-user-confirmation" type="text" autocomplete="off" wire:model="deleteConfirmationName" class="{{ $detailInput }}" placeholder="Nombre completo del usuario">
                                </section>
                            @endif
                        </div>
                    </div>
                    <span x-show="visible" x-cloak class="administration-form-thumb" :style="`height:${height}px; transform:translateY(${top}px)`" aria-hidden="true"></span>
                </div>

                {{-- ===== PIE CON BOTONES (fijo) ===== --}}
                <footer class="flex flex-shrink-0 justify-end gap-[20px] border-t border-zinc-200 bg-white p-[20px]">
                    <button type="button" wire:click="closeUserDetails" class="{{ $detailSecondaryButton }}">Cerrar</button>
                    @if ($activeTab === 'eliminar')
                        <button type="button" wire:click="deleteSelectedUser" wire:loading.attr="disabled" wire:target="deleteSelectedUser" class="org-delete-btn bg-red-600 inline-flex items-center justify-center text-[15px] focus:outline-none focus:ring-0">Eliminar usuario</button>
                    @endif
                    @if ($activeTab === 'datos')
                        <button type="button" wire:click="beginEditingUser" class="{{ $detailPrimaryButton }}">
                            <svg class="h-4 w-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" /></svg>
                            Editar
                        </button>
                    @endif
                </footer>
            @endif
        </div> {{-- fin contenedor principal --}}
    </div> {{-- fin fixed overlay --}}
@endif
    @endif
</div>

@push('scripts')
<script>
    // Ajuste de altura de las tarjetas del organigrama. Va aquí (y no en cada tarjeta) porque el árbol llega después de
    // abrir la pantalla y los scripts que llegan en una actualización de Livewire no se ejecutan.
    // Iguala el alto de las tarjetas. Si el organigrama está oculto (x-show) la medición da 0 y
    // dejaba todas las tarjetas en 0px (contenido desbordado); ahora no se fija nada en ese caso
    // y se vuelve a calcular en cuanto el organigrama se muestra o cambia de tamaño.
    window.equalizeNodeHeights = window.equalizeNodeHeights || function () {
        const cards = document.querySelectorAll('.js-org-card');
        if (cards.length === 0) return;

        cards.forEach(card => { card.style.height = 'auto'; });

        let maxHeight = 0;
        cards.forEach(card => { maxHeight = Math.max(maxHeight, card.offsetHeight); });

        if (maxHeight === 0) return;

        cards.forEach(card => { card.style.height = `${maxHeight}px`; });
        // Las líneas del organigrama se vuelven a trazar con las alturas nuevas
        window.dispatchEvent(new CustomEvent('org-cards-measured'));
    };

    window.bindOrgEqualizer = window.bindOrgEqualizer || function () {
        const container = document.getElementById('organigrama-principal');
        window.orgEqualizerObserver?.disconnect();
        if (!container) return;

        let scheduled = false;
        window.orgEqualizerObserver = new ResizeObserver(() => {
            if (scheduled) return;
            scheduled = true;
            requestAnimationFrame(() => { scheduled = false; window.equalizeNodeHeights(); });
        });
        window.orgEqualizerObserver.observe(container);
        window.equalizeNodeHeights();
    };

    if (!window.orgEqualizerReady) {
        window.orgEqualizerReady = true;
        document.addEventListener('livewire:navigated', () => window.bindOrgEqualizer());
        document.addEventListener('livewire:initialized', () => window.bindOrgEqualizer());
        window.addEventListener('DOMContentLoaded', () => window.bindOrgEqualizer());
        if (document.readyState !== 'loading') window.bindOrgEqualizer();
    }

    // Listas del organigrama que muestran solo filas completas: el buscador 3 personas, las áreas 6 y «Sin asignar» las
    // que quepan entre su encabezado y 100px antes del borde inferior. El alto se suma fila por fila (con sus líneas).
    window.orgFitLists = window.orgFitLists || function () {
        const fit = (scroller, maxRows, maxHeight = Infinity) => {
            if (!scroller) return;
            const rows = [...scroller.querySelectorAll(':scope > .org-row, :scope > .org-option, .org-list > li')].filter((row) => row.offsetParent);
            let value = '';
            if (rows.length > 0) {
                let height = 0;
                for (let i = 0; i < rows.length && i < maxRows; i++) {
                    if (height + rows[i].offsetHeight > maxHeight && i > 0) break;
                    height += rows[i].offsetHeight;
                }
                const style = getComputedStyle(scroller);
                value = `${height + parseFloat(style.paddingTop) + parseFloat(style.paddingBottom) + parseFloat(style.borderTopWidth) + parseFloat(style.borderBottomWidth)}px`;
            }
            // Solo si cambia (si no, el observador de cambios volvería a llamar sin fin)
            if (scroller.style.height !== value) {
                scroller.style.height = value;
                // Se abrió o se cerró: el indicador de scroll se vuelve a calcular (al cerrarse desaparece y ya no se
                // queda flotando, y al volver a abrir solo aparece cuando el puntero está encima)
                if (value === '') scroller.closest('[data-scroll-on-hover]')?.dispatchEvent(new Event('mouseleave'));
                scroller.dispatchEvent(new Event('scroll'));
            }
        };
        fit(document.getElementById('search-results'), 3);
        fit(document.getElementById('physical-area-results'), 6);
        const side = document.querySelector('.org-side');
        const list = side ? side.querySelector('.org-side-list') : null;
        if (side && list && side.offsetParent) {
            const wrapper = list.closest('[data-scroll-on-hover]');
            const used = [...side.children].filter((child) => child !== wrapper && child.offsetParent).reduce((sum, child) => {
                const style = getComputedStyle(child);
                return sum + child.offsetHeight + parseFloat(style.marginTop) + parseFloat(style.marginBottom);
            }, 0);
            const available = Math.max(side.clientHeight - used, 0);
            const rows = [...list.querySelectorAll('.org-un-row')].filter((row) => row.offsetParent).length;
            // Solo filas completas y la lista llega hasta el borde de abajo: las filas se reparten el alto sobrante (121px como mínimo).
            const fitRows = Math.max(1, Math.floor(available / 121));
            const rowHeight = rows >= fitRows ? Math.floor(available / fitRows) : 121;
            list.style.setProperty('--org-un-row', rowHeight + 'px');
            fit(list, fitRows, available);
        }
    };
    if (!window.orgFitListsReady) {
        window.orgFitListsReady = true;
        let fitFrame = null;
        const schedule = () => { cancelAnimationFrame(fitFrame); fitFrame = requestAnimationFrame(() => window.orgFitLists()); };
        window.addEventListener('resize', schedule);
        document.addEventListener('input', schedule, true);
        document.addEventListener('focusin', schedule, true);
        document.addEventListener('click', () => setTimeout(schedule, 0), true);
        new MutationObserver(schedule).observe(document.documentElement, { childList: true, subtree: true, attributes: true, attributeFilter: ['style', 'class'] });
    }

    // Se arranca en cuanto el árbol está en la página (este script va al final), sin esperar a que terminen de cargar todos
    // los demás scripts: así el organigrama aparece centrado al instante.
    const orgChartBoot = function() {
        const container = document.getElementById('org-tree-container');
        // El contenido del árbol lo vuelve a dibujar Livewire (al filtrar por área, por ejemplo) y el elemento cambia:
        // siempre se consulta el vigente para que mover y acercar sigan funcionando después de filtrar.
        const wrapper = {
            get style() { return (document.getElementById('org-tree-wrapper') || { style: {} }).style; },
            getBoundingClientRect() { return (document.getElementById('org-tree-wrapper') || document.createElement('div')).getBoundingClientRect(); },
        };

        if (!container) return;

        let isPanning = false;
        let didDrag = false;
        let panStartedOnNode = false;
        let startX, startY, startTranslateX, startTranslateY;
        let scale = 1;
        let translateX = 0, translateY = 0;
        let userMovedView = false;
        // Píxeles de pantalla por píxel interno (la app aplica un zoom a todo el contenido)
        const unit = () => (container.offsetWidth ? container.getBoundingClientRect().width / container.offsetWidth : 1);

        function updateTransform() {
            // El desplazamiento en pantalla cae en píxeles completos: así bordes y líneas de 1px se ven nítidos y del mismo grosor
            const snap = (value) => Math.round(value * scale) / scale;
            wrapper.style.transform = `scale(${scale}) translate(${snap(translateX)}px, ${snap(translateY)}px)`;
            const grid = 24 * scale;
            container.style.backgroundSize = `${grid}px ${grid}px`;
            container.style.backgroundPosition = `${translateX * scale}px ${translateY * scale}px`;
        }

        // Vista inicial: el nodo principal (el primero del árbol; si hay varios arriba, el primero) queda centrado en horizontal
        // en el recuadro del organigrama (#org-tree-container) y su borde de arriba a 20px exactos de la barra del buscador. Se mide con la posición de maquetación (offset), no
        // con la que se ve en pantalla: así la animación de entrada (las tarjetas suben 8px) y el zoom no alteran el cálculo.
        function resetView() {
            userMovedView = false;
            const treeEl = document.getElementById('org-tree-wrapper');
            // La cabeza del árbol: una tarjeta o la jefatura compartida completa
            const root = treeEl ? (treeEl.querySelector('[data-org-roots] > .visual-node-wrapper > .relative') || treeEl.querySelector('.org-node')) : null;
            scale = 1;
            translateX = 0;
            translateY = 0;
            if (root) {
                let x = 0, y = 0, el = root;
                while (el && el !== treeEl) { x += el.offsetLeft; y += el.offsetTop; el = el.offsetParent; }
                const u = unit();
                const containerRect = container.getBoundingClientRect();
                const bar = container.querySelector('.org-toolbar');
                // En pantallas angostas la barra baja al pie del recuadro: entonces el nodo queda a 20px del borde de arriba
                const barBottom = bar ? (bar.getBoundingClientRect().bottom - containerRect.top) / u : 50;
                const top = barBottom < container.clientHeight / 2 ? barBottom + 20 : 20;
                if (el === treeEl) {
                    translateX = container.clientWidth / 2 - treeEl.offsetLeft - (x + root.offsetWidth / 2);
                    translateY = top - treeEl.offsetTop - y;
                } else {
                    // Respaldo (no debería pasar): medir en pantalla con el árbol sin mover
                    updateTransform();
                    const wrapperRect = treeEl.getBoundingClientRect();
                    const nodeRect = root.getBoundingClientRect();
                    translateX = (containerRect.width / 2 - ((nodeRect.left + nodeRect.width / 2) - wrapperRect.left)) / u;
                    translateY = top - (nodeRect.top - wrapperRect.top) / u;
                }
            }
            updateTransform();
            autoView = { scale, x: translateX, y: translateY };
        }

        // Si la pantalla cambia de tamaño (o terminan de cargar las letras o las tarjetas) mientras nadie ha movido ni acercado
        // el organigrama, el primer nodo se vuelve a centrar: nunca queda descentrado. Una vez que la persona lo mueve, se respeta.
        let autoView = null;
        const recenterIfUntouched = () => {
            if (autoView && !userMovedView && scale === autoView.scale && translateX === autoView.x && translateY === autoView.y && !isPanning) resetView();
        };
        if (window.ResizeObserver) {
            const viewObserver = new ResizeObserver(() => requestAnimationFrame(recenterIfUntouched));
            viewObserver.observe(container);
            const treeElement = document.getElementById('org-tree-wrapper');
            if (treeElement) viewObserver.observe(treeElement);
        }
        document.fonts?.ready.then(() => requestAnimationFrame(recenterIfUntouched));
        // Durante los primeros segundos (fotos, letras y alturas de tarjetas que terminan de cargar) se comprueba seguido
        window.addEventListener('load', () => requestAnimationFrame(recenterIfUntouched));
        const settleChecks = setInterval(recenterIfUntouched, 150);
        setTimeout(() => clearInterval(settleChecks), 4000);
        // El zoom automático de la aplicación (--app-zoom) se calcula al cargar y al cambiar el tamaño de la ventana: cambia el
        // tamaño de todo sin que el recuadro del organigrama lo avise, así que también se vigila.
        window.addEventListener('resize', () => requestAnimationFrame(recenterIfUntouched));
        new MutationObserver(() => requestAnimationFrame(recenterIfUntouched)).observe(document.documentElement, { attributes: true, attributeFilter: ['style', 'class'] });

        // Tras cada actualización de Livewire: si cambió el filtro de área (o el árbol acaba de llegar) se parte de la vista
        // inicial; si no (alguien movió a una persona, o el organigrama se sincronizó), se conserva el movimiento y el zoom y
        // las tarjetas se deslizan a su nuevo lugar junto con sus líneas.
        const currentArea = () => document.getElementById('organigrama-principal')?.dataset.area || '';
        let lastArea = currentArea();
        let hadTree = Boolean(document.querySelector('#org-tree-wrapper .org-node'));
        let settleTimer = null;
        // Las tarjetas aparecen por nivel al abrir el organigrama (o al cambiar de área); después ya no
        const replayEntry = () => {
            container.classList.remove('org-settled');
            clearTimeout(settleTimer);
            settleTimer = setTimeout(() => { container.classList.add('org-settled'); drawLines(); }, 1800);
            // Las tarjetas suben 8px mientras aparecen: las líneas las siguen cuadro por cuadro para quedar pegadas a ellas
            if (typeof animateLines === 'function') animateLines(1450);
        };
        const afterLivewireUpdate = () => {
            isPanning = false;
            didDrag = false;
            panStartedOnNode = false;
            // Primero se igualan las alturas de las tarjetas y después se centra, para medir el nodo ya con su tamaño final.
            if (window.equalizeNodeHeights) window.equalizeNodeHeights();
            const area = currentArea();
            const hasTree = Boolean(document.querySelector('#org-tree-wrapper .org-node'));
            if (area !== lastArea || (hasTree && !hadTree)) {
                lastArea = area;
                flipBefore = null;
                landing = null;
                resetView();
                replayEntry();
                drawLines();
            } else {
                updateTransform();
                playFlip();
                animateNewOrgNodes();
            }
            hadTree = hasTree;
        };
        // Al entrar: se igualan las alturas, se centra el árbol y entonces aparece con un fundido (nunca se ve el salto)
        const reveal = () => {
            if (container.classList.contains('org-ready')) return;
            container.classList.add('org-ready');
            replayEntry();
        };
        requestAnimationFrame(() => {
            if (window.equalizeNodeHeights) window.equalizeNodeHeights();
            resetView();
            drawLines();
            requestAnimationFrame(reveal);
        });
        // Solo las actualizaciones de este componente (el chat y otros que se actualizan solos no deben soltar un arrastre)
        const rootId = container.closest('[wire\\:id]')?.getAttribute('wire:id');
        const ours = (component) => !rootId || !component || component.id === rootId;
        const hookLivewire = () => {
            window.Livewire?.hook('morph', ({ component } = {}) => { if (ours(component)) beforeMorph(); });
            window.Livewire?.hook('morphed', ({ component } = {}) => {
                if (!ours(component)) return;
                afterLivewireUpdate();
                reveal();
            });
            // Quien sale del árbol entra a «Sin asignar» deslizándose
            window.Livewire?.hook('morph.added', ({ el } = {}) => {
                if (el instanceof Element && el.matches('.org-list > li')) el.classList.add('org-row-new');
            });
        };
        if (window.Livewire) hookLivewire(); else document.addEventListener('livewire:init', hookLivewire);
        window.addEventListener('blur', () => { isPanning = false; });

        function centerNode(nodeElement) {
            resetView();
            userMovedView = true;
            
            requestAnimationFrame(() => {
                const wrapperRect = wrapper.getBoundingClientRect();
                const nodeRect = nodeElement.getBoundingClientRect();
                
                const u = unit();
                const nodeCenterX = ((nodeRect.left + nodeRect.width / 2) - wrapperRect.left) / u;
                const nodeCenterY = ((nodeRect.top + nodeRect.height / 2) - wrapperRect.top) / u;

                const containerRect = container.getBoundingClientRect();
                const targetX = (containerRect.width / u / 2) - (nodeCenterX * scale);
                const targetY = (containerRect.height / u / 2) - (nodeCenterY * scale);
                
                translateX = targetX;
                translateY = targetY;
                updateTransform();
            });
        }

        container.addEventListener('wheel', function(e) {
            if (e.target.closest('#search-results') || e.target.closest('.search-result-item') || e.target.closest('#physical-area-results') || e.target.closest('[data-org-panel]')) {
                return;
            }
            
            e.preventDefault();
            userMovedView = true;
            const rect = container.getBoundingClientRect();
            const u = unit();
            const mouseX = (e.clientX - rect.left) / u;
            const mouseY = (e.clientY - rect.top) / u;
            const delta = e.deltaY > 0 ? 0.9 : 1.1;
            const newScale = Math.min(Math.max(scale * delta, 0.3), 3);
            translateX += mouseX / newScale - mouseX / scale;
            translateY += mouseY / newScale - mouseY / scale;
            scale = newScale;
            updateTransform();
            // Si se acerca o aleja mientras se arrastra a alguien, se vuelve a ver qué hay bajo el puntero
            if (nodeDrag && !hitFrame) hitFrame = requestAnimationFrame(evaluateDrop);
        }, { passive: false });

        container.addEventListener('mousedown', function(e) {
            if (e.button !== 0 || nodeDrag || e.target.closest('#node-search-input, #search-results, .search-result-item, #physical-area-filter, #physical-area-results, #fullscreen-toggle, [data-org-panel], .org-node-actions')) {
                return;
            }

            const node = e.target.closest('.org-node');
            if (!node && e.target.closest('button, a, input, select, textarea')) {
                return;
            }

            isPanning = true;
            didDrag = false;
            panStartedOnNode = Boolean(node);
            startX = e.clientX;
            startY = e.clientY;
            startTranslateX = translateX;
            startTranslateY = translateY;
            wrapper.style.cursor = 'grabbing';
        });

        window.addEventListener('mousemove', function(e) {
            if (!isPanning || nodeDrag) return;
            const dx = e.clientX - startX;
            const dy = e.clientY - startY;
            if (!didDrag && Math.hypot(dx, dy) < 5) return;
            didDrag = true;
            userMovedView = true;
            const k = unit() * scale;
            translateX = startTranslateX + dx / k;
            translateY = startTranslateY + dy / k;
            updateTransform();
        });

        window.addEventListener('mouseup', function() {
            if (isPanning) {
                isPanning = false;
                wrapper.style.cursor = 'grab';
            }
        });

        container.addEventListener('click', function(e) {
            if (didDrag && panStartedOnNode && e.target.closest('.org-node')) {
                e.preventDefault();
                e.stopImmediatePropagation();
                didDrag = false;
                panStartedOnNode = false;
            }
        }, true);

        container.addEventListener('selectstart', function(e) {
            if (isPanning) e.preventDefault();
        });

        container.addEventListener('dblclick', function(e) {
            if (e.target.closest('[data-org-panel]')) return;
            e.preventDefault();
            resetView();
        });

        // ============================================================
        // La búsqueda se resuelve en el servidor; sólo se envían 20 resultados y la rama elegida.
        window.addEventListener('organization-chart-shown', () => requestAnimationFrame(updateTransform));
        window.addEventListener('org-chart-focus', (event) => {
            const id = Number(event.detail?.id);
            requestAnimationFrame(() => {
                const card = document.querySelector(`#org-tree-wrapper .org-node[data-id="${id}"]`);
                if (!card) return;
                centerNode(card);
                card.classList.remove('org-node-flash');
                void card.offsetWidth;
                card.classList.add('org-node-flash');
            });
        });

        // ============================================================
        // LÍNEAS: se dibujan en una capa SVG según dónde está cada tarjeta, así siguen a las tarjetas mientras se deslizan
        // ============================================================
        const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        const SVG_NS = 'http://www.w3.org/2000/svg';
        const EASE = 'cubic-bezier(.22, .61, .36, 1)';
        const SLIDE_MS = 300;   // el árbol abre (o cierra) el hueco de la vista previa
        const SETTLE_MS = 460;  // al terminar de mover a alguien, todo se desliza a su lugar
        let linesFrame = null;
        let linesUntil = 0;
        let linesTimer = null;
        let lineSettleTimer = null;
        let lineWaveTimer = null;

        // Posición de un elemento dentro del árbol, en píxeles del propio árbol (sin el zoom ni el movimiento aplicados)
        function treeBox(treeEl) {
            const box = treeEl.getBoundingClientRect();
            const k = treeEl.offsetWidth ? box.width / treeEl.offsetWidth : 1;
            return (el) => {
                const r = el.getBoundingClientRect();
                return { x: (r.left - box.left) / k, y: (r.top - box.top) / k, w: r.width / k, h: r.height / k };
            };
        }

        const slotOf = (wrapperEl) => (wrapperEl ? wrapperEl.querySelector(':scope > .relative') : null);
        const cardOf = (wrapperEl) => (wrapperEl ? wrapperEl.querySelector(':scope > .relative > .org-node, :scope > .org-unit') : null);

        // Cada línea baja del jefe, cruza por la barra (con esquinas de 12px en los extremos) y baja a la persona
        function drawLines() {
            const treeEl = document.getElementById('org-tree-wrapper');
            const layer = treeEl ? treeEl.querySelector('.org-lines') : null;
            if (!treeEl || !layer || !treeEl.offsetWidth) return;
            container.classList.add('org-svg-lines');
            const pos = treeBox(treeEl);

            // Cada tramo: [tipo de línea, clase de forma, left, top, width, height]. El borde de 1px va centrado en la medida.
            const groups = { preview: [], dim: [], line: [] };
            const vertical = (kind, x, y1, y2) => { if (y2 > y1) groups[kind].push(['org-ln-v', x - 0.5, y1, 0, y2 - y1]); };
            const walk = (wrapperEl) => {
                const kids = [...wrapperEl.querySelectorAll(':scope > .org-children > .org-child > .visual-node-wrapper')];
                const card = cardOf(wrapperEl);
                if (card && kids.length) {
                    const p = pos(card);
                    const px = p.x + p.w / 2;
                    const pb = p.y + p.h;
                    const fromPreview = wrapperEl.classList.contains('org-ph-wrapper');
                    const items = kids.map((kid) => {
                        const kidCard = cardOf(kid);
                        if (!kidCard) return null;
                        const r = pos(kidCard);
                        const kind = fromPreview || kid.classList.contains('org-ph-wrapper') ? 'preview' : (kid.closest('.org-dragging') ? 'dim' : 'line');
                        return { cx: r.x + r.w / 2, top: r.y, kind };
                    }).filter(Boolean);
                    if (items.length) {
                        const barY = pb + (Math.min(...items.map((item) => item.top)) - pb) / 2;
                        // Un solo tronco y una sola barra por jefe y tipo de línea: nada se pinta dos veces encima
                        ['preview', 'dim', 'line'].forEach((kind) => {
                            const own = items.filter((item) => item.kind === kind);
                            if (!own.length) return;
                            const side = own.filter((item) => Math.abs(item.cx - px) >= 1);
                            const straight = own.some((item) => Math.abs(item.cx - px) < 1);
                            if (straight) vertical(kind, px, pb, Math.max(...own.filter((item) => Math.abs(item.cx - px) < 1).map((item) => item.top)));
                            if (!side.length) return;
                            if (!straight) vertical(kind, px, pb, barY);
                            const left = side.filter((item) => item.cx < px);
                            const right = side.filter((item) => item.cx > px);
                            const minX = left.length ? Math.min(...left.map((item) => item.cx)) : px;
                            const maxX = right.length ? Math.max(...right.map((item) => item.cx)) : px;
                            // Esquinas redondeadas de 12px en las ramas de los extremos
                            const radius = (item) => Math.max(0, Math.min(12, Math.abs(item.cx - px), item.top - barY));
                            const leftEnd = left.find((item) => item.cx === minX);
                            const rightEnd = right.find((item) => item.cx === maxX);
                            const rl = leftEnd ? radius(leftEnd) : 0;
                            const rr = rightEnd ? radius(rightEnd) : 0;
                            const x1 = minX + rl;
                            const x2 = maxX - rr;
                            if (x2 > x1) groups[kind].push(['org-ln-h', x1, barY - 0.5, x2 - x1, 0]);
                            side.forEach((item) => {
                                if (item === leftEnd && rl) {
                                    groups[kind].push(['org-ln-l', item.cx - 0.5, barY - 0.5, rl, rl]);
                                    vertical(kind, item.cx, barY + rl, item.top);
                                } else if (item === rightEnd && rr) {
                                    groups[kind].push(['org-ln-r', item.cx - rr - 0.5, barY - 0.5, rr, rr]);
                                    vertical(kind, item.cx, barY + rr, item.top);
                                } else {
                                    vertical(kind, item.cx, barY, item.top);
                                }
                            });
                        });
                    }
                }
                kids.forEach(walk);
            };
            treeEl.querySelectorAll('[data-org-tree-static] > div > .visual-node-wrapper').forEach(walk);

            // Primero la vista previa y lo atenuado; encima las líneas normales (donde se enciman se ve la normal)
            const ordered = [
                ...groups.preview.map((seg) => [seg, ' is-preview']),
                ...groups.dim.map((seg) => [seg, ' is-dim']),
                ...groups.line.map((seg) => [seg, '']),
            ];
            while (layer.childElementCount > ordered.length) layer.lastElementChild.remove();
            ordered.forEach(([[shape, x, y, w, h], extra], index) => {
                let el = layer.children[index];
                if (!el) {
                    el = document.createElement('span');
                    layer.append(el);
                }
                const cls = 'org-ln ' + shape + extra;
                if (el.className !== cls) el.className = cls;
                // A píxeles completos: una línea de 1px en medio píxel se reparte en dos y se ve más gruesa y clara que el
                // borde de las tarjetas
                const px = (value) => Math.round(value);
                const css = `left:${px(x)}px;top:${px(y)}px;` + (shape === 'org-ln-v' ? `height:${px(h)}px` : shape === 'org-ln-h' ? `width:${px(w)}px` : `width:${px(w)}px;height:${px(h)}px`);
                if (el.dataset.css !== css) { el.style.cssText = css; el.dataset.css = css; }
            });
        }
        function animateLines(ms) {
            linesUntil = Math.max(linesUntil, performance.now() + ms);
            // Trazo final aunque el navegador pause la animación (ventana en segundo plano): las líneas no se quedan a medias
            clearTimeout(lineSettleTimer);
            lineSettleTimer = setTimeout(drawLines, linesUntil - performance.now() + 60);
            if (linesFrame) return;
            const tick = () => {
                drawLines();
                linesFrame = performance.now() < linesUntil ? requestAnimationFrame(tick) : null;
            };
            linesFrame = requestAnimationFrame(tick);
        }
        function scheduleLines(delay = 60) {
            clearTimeout(linesTimer);
            linesTimer = setTimeout(drawLines, delay);
        }
        window.addEventListener('resize', () => scheduleLines(150));
        window.addEventListener('org-cards-measured', () => scheduleLines(0));
        if (document.fonts?.ready) document.fonts.ready.then(() => { if (window.equalizeNodeHeights) window.equalizeNodeHeights(); scheduleLines(0); });

        // ============================================================
        // DESLIZAR: cada tarjeta va de donde estaba a su nuevo lugar (el árbol se acomoda solo, sin saltos)
        // ============================================================
        let flipBefore = null;  // dónde estaba cada tarjeta antes de volver a dibujar el árbol
        let instancesBeforeMorph = null;
        let landing = null;     // persona que se acaba de mover: dónde quedó su hueco y qué se esperaba

        const slots = () => [...document.querySelectorAll('#org-tree-wrapper .visual-node-wrapper > .relative')];
        const slotKey = (slot) => {
            const card = slot.querySelector(':scope > .org-node, :scope > .org-unit-member .org-node:not(.org-ph-card)');
            if (!card) return null;
            return card.classList.contains('org-ph-card') ? 'ph' : card.dataset.id;
        };
        function measureSlots() {
            const map = new Map();
            slots().forEach((slot) => {
                const key = slotKey(slot);
                if (key && !map.has(key)) map.set(key, slot.getBoundingClientRect());
            });
            return map;
        }
        function rememberPositions() {
            // También sin animaciones: sirve para que la vista no brinque al volver a dibujar
            flipBefore = measureSlots();
        }
        const stopSlides = () => slots().forEach((slot) => slot.getAnimations().forEach((animation) => {
            if (animation.id === 'org-slide' || animation.id === 'org-ph-in') animation.cancel();
        }));

        function slideFrom(first, ms) {
            stopSlides();
            if (!first || reduceMotion) {
                drawLines();
                return;
            }
            const k = unit() * scale;
            const slides = [];
            slots().forEach((slot) => {
                const key = slotKey(slot);
                const was = key ? first.get(key) : null;
                if (!was) return;
                const now = slot.getBoundingClientRect();
                const dx = (was.left - now.left) / k;
                const dy = (was.top - now.top) / k;
                if (Math.abs(dx) < 0.5 && Math.abs(dy) < 0.5) return;
                const slide = slot.animate([{ transform: `translate(${dx}px, ${dy}px)` }, { transform: 'translate(0, 0)' }], { duration: ms, easing: EASE });
                slide.id = 'org-slide';
                slides.push(slide.finished);
            });
            animateLines(ms + 40);
            // Y un trazo justo cuando las tarjetas terminan de llegar, aunque la animación arranque tarde
            Promise.all(slides).then(drawLines, () => {});
        }

        // Deja una tarjeta en el mismo punto de la pantalla después de reacomodar el árbol (se mueve el lienzo, no ella):
        // así lo que está bajo el puntero no se escapa mientras se arrastra
        function anchorTo(slot, rect) {
            if (!slot || !rect) return;
            const now = slot.getBoundingClientRect();
            const k = unit() * scale;
            translateX += (rect.left - now.left) / k;
            translateY += (rect.top - now.top) / k;
            updateTransform();
        }

        function playFlip() {
            const first = flipBefore;
            const land = landing;
            flipBefore = null;
            landing = null;
            if (land) {
                const card = document.querySelector(`#org-tree-wrapper .org-node[data-id="${land.id}"]`);
                let ok = false;
                if (land.placement === 'remove') {
                    ok = !card;
                } else if (card) {
                    ok = land.expectSuperior === null ? superiorIdOf(card) === null : superiorsOf(card).includes(land.expectSuperior);
                    if (ok && land.placement === 'above') {
                        const target = document.querySelector(`#org-tree-wrapper .org-node[data-id="${land.targetId}"]`);
                        ok = Boolean(target) && superiorIdOf(target) === land.id;
                    }
                }
                // Si quedó donde se soltó, su tarjeta se queda justo en el hueco y el resto se acomoda a su alrededor; si no se
                // pudo (alguien más cambió el organigrama), regresa deslizándose a su lugar
                if (ok && card && land.rect) anchorTo(card.parentElement, land.rect);
                else if (land.anchorId && first) anchorTo(slotOfId(land.anchorId), first.get(String(land.anchorId)));
            } else if (first) {
                // Cambio que llegó de otra pantalla (o de un formulario): la tarjeta más cercana al centro de la vista se queda
                // en su lugar y lo demás se acomoda a su alrededor, así la vista no brinca
                const box = container.getBoundingClientRect();
                const centerX = box.left + box.width / 2;
                const centerY = box.top + box.height / 2;
                const nearest = [...first.entries()]
                    .filter(([key]) => key !== 'ph')
                    .map(([key, rect]) => [key, rect, Math.hypot(rect.left + rect.width / 2 - centerX, rect.top + rect.height / 2 - centerY)])
                    .sort((a, b) => a[2] - b[2])
                    .find(([key]) => slotOfId(key));
                if (nearest) anchorTo(slotOfId(nearest[0]), nearest[1]);
            }
            slideFrom(first, SETTLE_MS);
        }

        function animateNewOrgNodes() {
            const before = instancesBeforeMorph;
            instancesBeforeMorph = null;
            if (!before) return [];
            const newcomers = [...document.querySelectorAll('#org-tree-wrapper .visual-node-wrapper[data-org-instance]')]
                .filter((el) => !before.has(el.dataset.orgInstance));
            if (!newcomers.length || reduceMotion || !container.classList.contains('org-settled')) return newcomers;
            let order = 0;
            newcomers.forEach((wrapperEl) => {
                const cardSlot = wrapperEl.querySelector(':scope > .relative');
                if (!cardSlot) return;
                const card = cardSlot.querySelector(':scope > .org-node');
                const delay = Math.min(order++, 8) * 65;
                cardSlot.animate([
                    { opacity: 0, transform: 'translateY(14px)' },
                    { opacity: 1, transform: 'translateY(0)' },
                ], { duration: 480, delay, easing: EASE, fill: 'backwards' });
                if (card) {
                    const style = getComputedStyle(card);
                    const base = style.borderColor;
                    const surface = style.backgroundColor;
                    const flow = getComputedStyle(container).getPropertyValue('--org-flow').trim() || '#15803d';
                    card.animate([
                        { borderColor: base, backgroundColor: surface, boxShadow: '0 0 0 0 transparent' },
                        { borderColor: flow, backgroundColor: `color-mix(in srgb, ${flow} 5%, ${surface})`, boxShadow: `0 0 0 7px color-mix(in srgb, ${flow} 13%, transparent)` },
                        { borderColor: base, backgroundColor: surface, boxShadow: '0 0 0 0 transparent' },
                    ], { duration: 900, delay: delay + 80, easing: 'ease-out' });
                }
            });
            const lines = document.querySelector('#org-tree-wrapper .org-lines');
            if (lines) {
                lines.classList.remove('is-growing');
                void lines.offsetWidth;
                lines.classList.add('is-growing');
                clearTimeout(lineWaveTimer);
                lineWaveTimer = setTimeout(() => lines.classList.remove('is-growing'), 1000);
            }
            animateLines(1000);
            return newcomers;
        }

        function flashNode(id) {
            const card = document.querySelector(`#org-tree-wrapper .org-node[data-id="${id}"]`);
            if (!card) return;
            card.classList.remove('org-node-flash');
            void card.offsetWidth;
            card.classList.add('org-node-flash');
            setTimeout(() => card.classList.remove('org-node-flash'), 2600);
        }
        window.addEventListener('org-node-moved', (event) => {
            const id = event.detail?.id ?? (Array.isArray(event.detail) ? event.detail[0]?.id : null);
            if (id) setTimeout(() => flashNode(id), 260);
        });

        // ============================================================
        // MOVER PERSONAS: se arrastra una tarjeta (de su asa, o dejándola presionada un momento) o una fila de «Sin
        // asignar». En el árbol aparece un hueco punteado donde quedaría: arriba de una tarjeta queda a cargo de esa
        // persona, abajo entra a su equipo y a los lados queda junto a ella. Al soltar en «Sin asignar» sale del árbol.
        // ============================================================
        let nodePress = null;   // presión del botón que todavía no se convierte en arrastre
        let nodeDrag = null;    // arrastre en curso
        let preview = null;     // hueco de la vista previa: { targetId, placement, wrapper, restore }
        let pending = null;     // movimiento enviado que espera la respuesta
        let suppressNodeClick = false;
        let edgeFrame = null;
        let hitFrame = null;
        let marked = null;
        let lastPointer = { x: 0, y: 0 };

        const wireComponent = () => {
            const root = container.closest('[wire\\:id]');
            return root && window.Livewire ? window.Livewire.find(root.getAttribute('wire:id')) : null;
        };
        // Tarjeta «de verdad» más cercana hacia arriba (los huecos de la vista previa no cuentan)
        const realWrapperFrom = (el) => {
            let wrapperEl = el ? el.closest('.visual-node-wrapper') : null;
            while (wrapperEl && wrapperEl.classList.contains('org-ph-wrapper')) wrapperEl = wrapperEl.parentElement ? wrapperEl.parentElement.closest('.visual-node-wrapper') : null;
            return wrapperEl;
        };
        // Jefe que la pantalla muestra para una tarjeta (null si es la cabeza de su rama)
        const superiorIdOf = (card) => (card && card.dataset.superior ? parseInt(card.dataset.superior) : null);
        const superiorsOf = (card) => (card && card.dataset.superiors ? card.dataset.superiors.split(',').map((id) => parseInt(id)) : []);
        const slotOfId = (id) => document.querySelector(`#org-tree-wrapper .org-node[data-id="${id}"]`)?.closest('.visual-node-wrapper')?.querySelector(':scope > .relative') || null;
        // Compañera de al lado dentro del mismo equipo (sin contar el hueco de la vista previa)
        const neighbourChild = (childEl, direction) => {
            let el = childEl ? childEl[direction] : null;
            while (el && el.classList.contains('org-ph-child')) el = el[direction];
            return el;
        };

        const HINTS = {
            above: (name) => `Quedará a cargo de ${name}`,
            child: (name) => `Quedará en el equipo de ${name}`,
            before: (name) => `Quedará junto a ${name}`,
            after: (name) => `Quedará junto a ${name}`,
        };
        const DEFAULT_HINT = 'Suéltala arriba, abajo o a un lado de otra persona';

        function startPress(e, info) {
            nodePress = { ...info, x: e.clientX, y: e.clientY, timer: null };
            if (info.longPress) {
                // Dejar presionada la tarjeta un momento sin moverla convierte el gesto en «mover persona» (si se mueve
                // antes, es el gesto normal de mover el organigrama)
                nodePress.timer = setTimeout(() => {
                    if (nodePress && !nodeDrag) beginNodeDrag(nodePress, lastPointer);
                }, 320);
            }
        }

        container.addEventListener('mousedown', function(e) {
            if (e.button !== 0 || nodeDrag || pending) return;
            lastPointer = { x: e.clientX, y: e.clientY };
            const handle = e.target.closest('.org-drag-handle');
            if (handle) {
                const card = handle.closest('.org-card-slot')?.querySelector(':scope > .org-node');
                if (!card) return;
                e.preventDefault();
                startPress(e, { source: 'tree', card, id: parseInt(card.dataset.id), from: superiorIdOf(card), longPress: false });
                return;
            }
            const row = e.target.closest('[data-unassigned-id]');
            if (row && !e.target.closest('button, a, input')) {
                e.preventDefault();
                startPress(e, { source: 'unassigned', row, id: parseInt(row.dataset.unassignedId), from: null, longPress: false });
                return;
            }
            const card = e.target.closest('#org-tree-wrapper .org-node');
            if (card && card.dataset.id) {
                startPress(e, { source: 'tree', card, id: parseInt(card.dataset.id), from: superiorIdOf(card), longPress: true });
            }
        }, true);

        function avatarElement(photo, initials, className) {
            const avatar = photo ? document.createElement('img') : document.createElement('span');
            avatar.className = className;
            if (photo) {
                avatar.src = photo;
                avatar.alt = '';
            } else {
                avatar.textContent = initials || '?';
            }
            return avatar;
        }

        // Tarjeta que sigue al cursor: va en el body (fuera del organigrama), así que se le copian los colores del tema
        function buildGhost(drag) {
            const ghost = document.createElement('div');
            ghost.className = 'org-drag-ghost';
            const styles = getComputedStyle(container);
            ['--panel-surface', '--panel-border', '--panel-text', '--panel-header', '--org-flow', '--org-muted'].forEach((name) => {
                const value = styles.getPropertyValue(name);
                if (value) ghost.style.setProperty(name, value);
            });
            const text = document.createElement('span');
            text.className = 'org-ghost-text';
            const nameEl = document.createElement('span');
            nameEl.className = 'org-ghost-name';
            nameEl.textContent = drag.name;
            const hint = document.createElement('span');
            hint.className = 'org-ghost-hint';
            text.append(nameEl, hint);
            ghost.append(avatarElement(drag.photo, drag.initials, 'org-ghost-avatar'), text);
            return { ghost, hint };
        }

        // Hueco de la vista previa: del mismo tamaño que una tarjeta, con la foto y el nombre de quien quedará ahí
        function buildPlaceholder(drag) {
            const wrapperEl = document.createElement('div');
            wrapperEl.className = 'visual-node-wrapper org-ph-wrapper flex flex-col items-center';
            const slot = document.createElement('div');
            slot.className = 'relative z-10';
            const card = document.createElement('div');
            card.className = 'org-node org-ph-card';
            card.style.height = `${drag.cardHeight}px`;
            const head = document.createElement('span');
            head.className = 'org-node-head';
            const avatarWrap = document.createElement('span');
            avatarWrap.className = 'org-node-avatar';
            avatarWrap.append(avatarElement(drag.photo, drag.initials, drag.photo ? '' : 'org-node-initials'));
            const names = document.createElement('span');
            names.className = 'org-node-names';
            const nameEl = document.createElement('span');
            nameEl.className = 'org-node-name';
            nameEl.textContent = drag.name;
            names.append(nameEl);
            head.append(avatarWrap, names);
            const text = document.createElement('span');
            text.className = 'org-ph-text';
            text.textContent = drag.teamSize > 0 ? 'Aquí quedará con su equipo' : 'Aquí quedará';
            card.append(head, text);
            slot.append(card);
            wrapperEl.append(slot);
            return wrapperEl;
        }

        // Pone el hueco en el árbol (con los mismos contenedores que una tarjeta real) y devuelve cómo quitarlo
        function applyPreview(drag, targetCard, placement, shared) {
            const targetWrapper = targetCard.closest('.visual-node-wrapper');
            const ph = buildPlaceholder(drag);
            const make = (className) => Object.assign(document.createElement('div'), { className });
            const undo = [];
            if (shared) {
                // Compartir jefatura: el hueco va pegado a su futuro compañero, como quedará (los dos lado a lado con un solo
                // equipo debajo), y no como otra cabeza al otro extremo del árbol
                const targetSlot = targetCard.closest('.org-card-slot');
                const unit = make('relative z-10 org-unit org-ph-unit');
                const own = make('org-unit-member');
                const guest = make('org-unit-member org-ph-member');
                const guestSlot = ph.firstElementChild;
                guestSlot.classList.add('org-card-slot');
                guest.append(guestSlot);
                targetWrapper.insertBefore(unit, targetSlot);
                own.append(targetSlot);
                if (placement === 'before') unit.append(guest, own); else unit.append(own, guest);
                return { slot: guest, anchor: targetSlot, restore: () => { targetWrapper.insertBefore(targetSlot, unit); unit.remove(); } };
            }
            if (placement === 'child') {
                let kids = targetWrapper.querySelector(':scope > .org-children');
                if (!kids) {
                    const stem = make('org-stem');
                    kids = make('org-children');
                    targetWrapper.append(stem, kids);
                    const created = kids;
                    undo.push(() => { stem.remove(); created.remove(); });
                }
                const child = make('org-child org-ph-child');
                child.append(ph);
                kids.append(child);
                undo.push(() => child.remove());
            } else if (placement === 'before' || placement === 'after') {
                const own = targetWrapper.parentElement;
                if (own && own.matches('[data-org-roots]')) {
                    own.insertBefore(ph, placement === 'before' ? targetWrapper : targetWrapper.nextSibling);
                    undo.push(() => ph.remove());
                } else {
                    const child = make('org-child org-ph-child');
                    child.append(ph);
                    own.parentElement.insertBefore(child, placement === 'before' ? own : own.nextSibling);
                    undo.push(() => child.remove());
                }
            } else {
                // Arriba: el hueco ocupa su lugar y la persona (con toda su rama) baja a su equipo
                const parent = targetWrapper.parentElement;
                const stem = make('org-stem');
                const kids = make('org-children');
                const child = make('org-child');
                parent.insertBefore(ph, targetWrapper);
                child.append(targetWrapper);
                kids.append(child);
                ph.append(stem, kids);
                undo.push(() => { parent.insertBefore(targetWrapper, ph); ph.remove(); });
            }
            return { slot: slotOf(ph), anchor: null, restore: () => undo.reverse().forEach((fn) => fn()) };
        }

        function setPreview(targetCard, placement, shared = false) {
            const targetId = parseInt(targetCard.dataset.id);
            if (preview && preview.targetId === targetId && preview.placement === placement) return;
            const first = reduceMotion ? null : measureSlots();
            // Lo que se queda quieto bajo el puntero: la tarjeta señalada (o la jefatura completa si ya era compartida)
            const anchorSlot = targetCard.closest('.org-ph-unit') ? targetCard.closest('.org-card-slot') : targetCard.closest('.visual-node-wrapper').querySelector(':scope > .relative');
            const anchorRect = anchorSlot.getBoundingClientRect();
            const travelling = Boolean(preview);
            stopSlides();
            if (preview) preview.restore();
            preview = { targetId, placement, ...applyPreview(nodeDrag, targetCard, placement, shared) };
            anchorTo(anchorSlot, anchorRect);
            slideFrom(first, SLIDE_MS);
            // Si ya había un hueco, se desliza al nuevo lugar; si no, aparece suave
            if (!travelling && !reduceMotion) {
                preview.slot.animate([{ opacity: 0, transform: 'scale(.94)' }, { opacity: 1, transform: 'scale(1)' }], { duration: 220, easing: EASE }).id = 'org-ph-in';
            }
        }

        function clearPreview(animate = true) {
            if (!preview) return;
            const first = animate && !reduceMotion ? measureSlots() : null;
            const anchorSlot = preview.anchor || slotOfId(preview.targetId);
            const anchorRect = anchorSlot ? anchorSlot.getBoundingClientRect() : null;
            stopSlides();
            preview.restore();
            preview = null;
            if (animate) {
                anchorTo(anchorSlot, anchorRect);
                slideFrom(first, SLIDE_MS);
            } else {
                drawLines();
            }
        }

        function mark(el, className) {
            if (marked && (marked.el !== el || marked.className !== className)) marked.el.classList.remove(marked.className);
            marked = el ? { el, className } : null;
            if (el) el.classList.add(className);
        }

        function beginNodeDrag(press, point) {
            clearTimeout(press.timer);
            isPanning = false;
            const source = press.source;
            const el = source === 'tree' ? press.card : press.row;
            const branch = source === 'tree' ? press.card.closest('.visual-node-wrapper') : null;
            // Su propia rama (ella y su equipo) no puede recibirla
            const blocked = new Set([press.id]);
            const member = source === 'tree' ? press.card.closest('.org-unit-member') : null;
            const team = branch ? (member ? branch.querySelectorAll(':scope > .org-children .org-node[data-id]') : branch.querySelectorAll('.org-node[data-id]')) : [];
            team.forEach((card) => blocked.add(parseInt(card.dataset.id)));
            const sample = document.querySelector('#org-tree-wrapper .js-org-card');

            nodeDrag = {
                ...press,
                name: el.dataset.name || '',
                initials: el.dataset.initials || '?',
                photo: (source === 'tree' ? press.card.dataset.photo : press.row.dataset.photo) || '',
                origin: (source === 'tree' ? press.card.parentElement : press.row).getBoundingClientRect(),
                cardHeight: (source === 'tree' ? press.card.offsetHeight : sample?.offsetHeight) || 200,
                teamSize: blocked.size - 1,
                branch: member ? null : branch,
                member,
                blocked,
                drop: null,
                zone: false,
            };
            Object.assign(nodeDrag, buildGhost(nodeDrag));
            nodePress = null;
            document.body.append(nodeDrag.ghost);
            if (!reduceMotion) nodeDrag.ghost.animate([{ opacity: 0, scale: '.94' }, { opacity: 1, scale: '1' }], { duration: 160, easing: EASE });
            nodeDrag.branch?.classList.add('org-dragging');
            member?.classList.add('org-dragging-member');
            press.row?.classList.add('is-dragging-row');
            container.classList.add('org-is-dragging');
            if (source === 'tree') container.classList.add('org-drag-from-tree');
            window.dispatchEvent(new CustomEvent('org-drag-start', { detail: { source } }));
            placeGhost(point);
            showHint('', DEFAULT_HINT);
            drawLines();
            evaluateDrop();
            edgeFrame = requestAnimationFrame(edgePan);
        }

        function placeGhost(point) {
            if (nodeDrag) nodeDrag.ghost.style.transform = `translate(${point.x + 18}px, ${point.y + 18}px)`;
        }

        function showHint(state, message) {
            if (!nodeDrag) return;
            nodeDrag.ghost.dataset.state = state;
            if (nodeDrag.hint.textContent !== message) nodeDrag.hint.textContent = message;
        }

        function nearPreview(point) {
            if (!preview) return false;
            return [preview.slot, slotOfId(preview.targetId)].some((el) => {
                if (!el) return false;
                const r = el.getBoundingClientRect();
                return point.x > r.left - 40 && point.x < r.right + 40 && point.y > r.top - 40 && point.y < r.bottom + 40;
            });
        }

        // Tarjeta que queda justo a un lado del puntero (a menos de 150px y a su misma altura): soltar ahí es ponerla junto a ella
        function cardBeside(point, drag) {
            let best = { card: null, beside: null, gap: 150 };
            document.querySelectorAll('#org-tree-wrapper .org-node[data-id]').forEach((card) => {
                if (drag.blocked.has(parseInt(card.dataset.id))) return;
                const r = card.getBoundingClientRect();
                if (point.y < r.top || point.y > r.bottom) return;
                const gap = point.x < r.left ? r.left - point.x : point.x - r.right;
                if (gap >= 0 && gap < best.gap) best = { card, beside: point.x < r.left ? 'before' : 'after', gap };
            });
            return best;
        }

        // Qué pasaría al soltar aquí: se calcula una vez por cuadro con lo que está bajo el puntero
        function evaluateDrop() {
            hitFrame = null;
            const drag = nodeDrag;
            if (!drag) return;
            const point = lastPointer;
            const under = document.elementFromPoint(point.x, point.y);
            const side = under ? under.closest('.org-side') : null;
            container.querySelector('.org-side.org-drop-zone')?.classList.remove('org-drop-zone');
            drag.zone = false;

            if (side) {
                clearPreview();
                drag.drop = null;
                mark(null);
                if (drag.source === 'tree') {
                    side.classList.add('org-drop-zone');
                    drag.zone = true;
                    showHint('ok', drag.teamSize > 0 ? 'Saldrá del organigrama y su equipo pasará a su jefe' : 'Saldrá del organigrama');
                } else {
                    showHint('', 'Suéltala sobre el organigrama');
                }
                return;
            }

            // Sobre su propio hueco: todo se queda como está
            if (preview && under && preview.slot.contains(under)) return;

            let card = under ? under.closest('#org-tree-wrapper .org-node') : null;
            let beside = null;
            if (!card && under && container.contains(under) && !under.closest('[data-org-panel]') && !(preview && nearPreview(point))) {
                ({ card, beside } = cardBeside(point, drag));
            }
            if (card && card.dataset.id && !card.classList.contains('org-ph-card')) {
                const id = parseInt(card.dataset.id);
                if (id === drag.id) {
                    clearPreview();
                    drag.drop = null;
                    mark(null);
                    showHint('', DEFAULT_HINT);
                    return;
                }
                if (drag.blocked.has(id)) {
                    clearPreview();
                    drag.drop = null;
                    mark(card, 'org-drop-bad');
                    showHint('bad', 'No puede quedar dentro de su propio equipo');
                    return;
                }
                const r = card.getBoundingClientRect();
                const rx = (point.x - r.left) / r.width;
                const ry = (point.y - r.top) / r.height;
                const targetSuperior = superiorIdOf(card);
                let placement = 'child';
                if (beside) placement = beside;
                else if (ry < 0.25) placement = 'above';
                else if (rx < 0.3) placement = 'before';
                else if (rx > 0.7) placement = 'after';

                // Lo que no cambiaría nada no muestra hueco
                const ownChild = drag.branch && drag.branch.parentElement.classList.contains('org-child') ? drag.branch.parentElement : null;
                const targetChild = card.closest('.visual-node-wrapper').parentElement;
                // Sobre su propio jefe: pasa al final de su equipo (si ya es la última, no cambia nada)
                const unchanged = (placement === 'child' && id === drag.from && ownChild && ! neighbourChild(ownChild, 'nextElementSibling'))
                    || (placement === 'before' && ownChild && neighbourChild(targetChild, 'previousElementSibling') === ownChild)
                    || (placement === 'after' && ownChild && neighbourChild(targetChild, 'nextElementSibling') === ownChild);
                if (unchanged) {
                    clearPreview();
                    drag.drop = null;
                    mark(null);
                    showHint('', 'Ya está en ese lugar');
                    return;
                }

                const sharedLeadership = targetSuperior === null && (placement === 'before' || placement === 'after');
                if (sharedLeadership) {
                    const unit = card.closest('.org-unit:not(.org-ph-unit)');
                    const together = unit && unit.querySelector(`.org-node[data-id="${drag.id}"]`);
                    if (together || unit) {
                        clearPreview();
                        drag.drop = null;
                        mark(card, together ? 'org-drop-target' : 'org-drop-bad');
                        showHint(together ? '' : 'bad', together ? 'Ya comparten la jefatura' : 'Esa jefatura ya tiene dos jefes');
                        return;
                    }
                }

                mark(card, 'org-drop-target');
                drag.drop = { targetId: id, placement, targetSuperior };
                setPreview(card, placement, sharedLeadership);
                showHint('ok', sharedLeadership
                    ? `Compartirá la jefatura y el equipo con ${card.dataset.name}`
                    : (placement === 'child' && id === drag.from ? `Quedará al final del equipo de ${card.dataset.name}` : HINTS[placement](card.dataset.name)));
                return;
            }

            // Fuera de las tarjetas: el hueco se queda mientras el puntero siga cerca de él o de su tarjeta
            if (nearPreview(point)) return;
            clearPreview();
            drag.drop = null;
            mark(null);
            showHint('', DEFAULT_HINT);
        }

        // Cerca de las orillas el organigrama se recorre solo, para llevar a la persona a una rama que no se ve
        function edgePan() {
            if (!nodeDrag) return;
            const rect = container.getBoundingClientRect();
            const margin = 60;
            const speed = 12;
            let vx = 0;
            let vy = 0;
            if (lastPointer.x < rect.left + margin) vx = speed;
            else if (lastPointer.x > rect.right - margin) vx = -speed;
            if (lastPointer.y < rect.top + margin) vy = speed;
            else if (lastPointer.y > rect.bottom - margin) vy = -speed;
            const overPanel = document.elementFromPoint(lastPointer.x, lastPointer.y)?.closest('[data-org-panel]');
            if ((vx || vy) && !overPanel) {
                const k = unit() * scale;
                translateX += vx / k;
                translateY += vy / k;
                updateTransform();
                if (!hitFrame) hitFrame = requestAnimationFrame(evaluateDrop);
            }
            edgeFrame = requestAnimationFrame(edgePan);
        }

        // La tarjeta que seguía al cursor vuela a donde va (su hueco, «Sin asignar» o de regreso a su lugar) y se desvanece
        function flyGhost(ghost, rect, instant) {
            if (instant || reduceMotion || !rect) {
                ghost.remove();
                return;
            }
            const from = ghost.getBoundingClientRect();
            const shrink = Math.max(0.6, Math.min(1, rect.width / from.width));
            const flight = ghost.animate([
                { transform: `translate(${from.left}px, ${from.top}px)`, opacity: 1 },
                { transform: `translate(${rect.left}px, ${rect.top}px) scale(${shrink})`, opacity: 0 },
            ], { duration: 260, easing: EASE, fill: 'forwards' });
            flight.onfinish = () => ghost.remove();
            setTimeout(() => ghost.remove(), 500);
        }

        function endNodeDrag(drop, instant = false) {
            const drag = nodeDrag;
            if (!drag) return;
            nodeDrag = null;
            cancelAnimationFrame(edgeFrame);
            if (hitFrame) cancelAnimationFrame(hitFrame);
            hitFrame = null;
            mark(null);
            container.querySelector('.org-side.org-drop-zone')?.classList.remove('org-drop-zone');
            container.classList.remove('org-is-dragging', 'org-drag-from-tree');
            suppressNodeClick = true;
            setTimeout(() => { suppressNodeClick = false; }, 0);

            const wire = wireComponent();
            const action = drop && wire ? (drag.zone ? 'remove' : (drag.drop && preview ? 'place' : null)) : null;
            const release = () => {
                drag.branch?.classList.remove('org-dragging');
                drag.member?.classList.remove('org-dragging-member');
                drag.row?.classList.remove('is-dragging-row');
                window.dispatchEvent(new CustomEvent('org-drag-end'));
            };

            if (!action) {
                // Se cancela: la tarjeta regresa a su lugar y el hueco se cierra
                flyGhost(drag.ghost, drag.origin, instant);
                release();
                clearPreview(!instant);
                return;
            }

            let request;
            if (action === 'place') {
                const phSlot = preview.slot;
                phSlot.querySelector('.org-ph-card')?.classList.add('is-saving');
                flyGhost(drag.ghost, phSlot.getBoundingClientRect(), false);
                const { targetId, placement, targetSuperior } = drag.drop;
                pending = { id: drag.id, placement, targetId, expectSuperior: placement === 'child' ? targetId : targetSuperior, anchorId: targetId };
                request = wire.call('placeUserInChart', drag.id, targetId, placement, drag.from, targetSuperior);
            } else {
                flyGhost(drag.ghost, container.querySelector('.org-side-drop')?.getBoundingClientRect() || null, false);
                pending = { id: drag.id, placement: 'remove', anchorId: drag.from };
                request = wire.call('removeUserFromChart', drag.id, drag.from);
            }
            Promise.resolve(request).finally(() => {
                // Si no llegó la respuesta (sin conexión), se deshace la vista previa
                if (pending) {
                    pending = null;
                    clearPreview();
                }
                release();
                drawLines();
            });
        }

        function cancelNodeDrag() {
            if (nodePress) { clearTimeout(nodePress.timer); nodePress = null; }
            if (nodeDrag) endNodeDrag(false);
        }

        // Justo antes de que Livewire vuelva a dibujar: se guarda dónde está cada tarjeta (la persona movida, en su hueco) y
        // se quita la vista previa, para que Livewire compare contra el árbol original
        function beforeMorph() {
            if (nodeDrag) endNodeDrag(false, true);
            if (nodePress) { clearTimeout(nodePress.timer); nodePress = null; }
            instancesBeforeMorph = new Set([...document.querySelectorAll('#org-tree-wrapper .visual-node-wrapper[data-org-instance]')].map((el) => el.dataset.orgInstance));
            rememberPositions();
            if (pending) {
                const phSlot = preview ? preview.slot : null;
                landing = { ...pending, rect: phSlot ? phSlot.getBoundingClientRect() : null };
                if (flipBefore && landing.rect) flipBefore.set(String(pending.id), landing.rect);
                pending = null;
            }
            stopSlides();
            if (preview) {
                preview.restore();
                preview = null;
            }
        }

        window.addEventListener('mousemove', (e) => {
            lastPointer = { x: e.clientX, y: e.clientY };
            if (nodeDrag) {
                placeGhost(lastPointer);
                if (!hitFrame) hitFrame = requestAnimationFrame(evaluateDrop);
                return;
            }
            if (!nodePress) return;
            const distance = Math.hypot(e.clientX - nodePress.x, e.clientY - nodePress.y);
            if (nodePress.longPress) {
                // Se movió antes de cumplir el tiempo: es el gesto de mover el organigrama
                if (distance > 6) { clearTimeout(nodePress.timer); nodePress = null; }
            } else if (distance > 4) {
                beginNodeDrag(nodePress, lastPointer);
            }
        });
        window.addEventListener('mouseup', () => {
            if (nodePress) { clearTimeout(nodePress.timer); nodePress = null; }
            if (nodeDrag) endNodeDrag(true);
        });
        window.addEventListener('keydown', (e) => { if (e.key === 'Escape' && nodeDrag) endNodeDrag(false); });
        window.addEventListener('blur', () => cancelNodeDrag());
        // Al soltar no se abre la ficha de la persona (el clic que dispara el navegador se descarta)
        container.addEventListener('click', (e) => {
            if (suppressNodeClick) { e.preventDefault(); e.stopImmediatePropagation(); suppressNodeClick = false; }
        }, true);

        // ============================================================
        // BOTÓN DE PANTALLA COMPLETA
        // ============================================================
        const fullscreenBtn = document.getElementById('fullscreen-toggle');
        const iconExpand = document.getElementById('fullscreen-icon-expand');
        const iconCompress = document.getElementById('fullscreen-icon-compress');

        if (fullscreenBtn && container) {
            const setFullscreenMode = function(isFullscreen) {
                document.body.classList.toggle('org-chart-fullscreen', isFullscreen);
                iconExpand.style.display = isFullscreen ? 'none' : 'block';
                iconCompress.style.display = isFullscreen ? 'block' : 'none';
                fullscreenBtn.setAttribute('aria-label', isFullscreen ? 'Salir de pantalla completa' : 'Ver en pantalla completa');
                if (isFullscreen) setTimeout(resetView, 100);
            };

            fullscreenBtn.addEventListener('click', function() {
                setFullscreenMode(!document.body.classList.contains('org-chart-fullscreen'));
            });

            document.addEventListener('keydown', function(e) {
                if (e.key === 'Escape' && document.body.classList.contains('org-chart-fullscreen')) {
                    setFullscreenMode(false);
                }
            });
        }
    };
    if (document.getElementById('org-tree-container')) orgChartBoot(); else document.addEventListener('DOMContentLoaded', orgChartBoot);
</script>
@endpush
