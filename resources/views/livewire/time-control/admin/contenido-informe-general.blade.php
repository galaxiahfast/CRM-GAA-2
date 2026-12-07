{{-- Cronómetro (administración) con el mismo diseño que el Reloj Checador: título de 30px, las cuatro pestañas como
     etiquetas, secciones con título de 18px y descripción gris, tarjetas con borde gris y esquinas de 18px y 20px exactos.
     La lógica vive en App\Livewire\TimeControl\Admin\InformeGeneralHoras. --}}
@php
    $directory = collect($groupUsers)->values();
    $peoplePagerList = view('livewire.time-control.admin.partials.people-page-list')->render();
    $rowBalloonState = view('livewire.time-control.admin.partials.row-balloon-state')->render();
    // Cada cifra en una caja del mismo ancho: así las horas quedan alineadas de una fila a otra
    $digits = fn ($value) => preg_replace('/\d/', '<span class="attn-dg">$0</span>', e((string) $value));
    $longDate = fn (\Carbon\Carbon $date) => $date->locale('es')->isoFormat('dddd D [de] MMMM [de] YYYY');
    $parseDay = fn (string $value) => preg_match('/^\d{2}\/\d{2}\/\d{4}$/', $value) ? \Carbon\Carbon::createFromFormat('d/m/Y', $value) : null;
    $fmt = fn (int $seconds) => sprintf('%02d:%02d:%02d', intdiv(max(0, $seconds), 3600), intdiv(max(0, $seconds) % 3600, 60), max(0, $seconds) % 60);
    $sectionTabs = [
        'prepare' => ['label' => 'Preparar informe', 'click' => 'wire:click="showPreparationSection"'],
        'results' => ['label' => 'Ver resultados', 'click' => '@click="$wire.showResultsSection([...selectedIds])"'],
        'online' => ['label' => 'Actividades en línea', 'click' => 'wire:click="showOnlineSection"'],
        'history' => ['label' => 'Historial de cambios', 'click' => 'wire:click="showHistorySection"'],
    ];
@endphp

<div
    data-panel
    data-attendance-admin
    data-crono-admin
    class="relative isolate min-h-[calc(var(--app-dvh)-123px)] w-full min-w-0 overflow-hidden text-[15px]"
    x-data="{
        reportSearch: '',
        reportFilter: 'all',
        filterMenu: false,
        selectedIds: @js(array_values(array_map('intval', $selectedCollaboratorIds))),
        allUserIds: @js($directory->pluck('id')->map(fn ($id) => (int) $id)->values()->all()),
        selectAllUsers() { this.selectedIds = [...this.allUserIds]; },
        clearAllUsers() { this.selectedIds = []; },
        areAllAreaUsersSelected(ids) { return ids.length > 0 && ids.every(id => this.selectedIds.includes(Number(id))); },
        toggleAreaUsers(ids) {
            ids = ids.map(Number);
            this.selectedIds = this.areAllAreaUsersSelected(ids)
                ? this.selectedIds.filter(id => ! ids.includes(Number(id)))
                : [...new Set([...this.selectedIds.map(Number), ...ids])];
        },
    }"
>
    <x-panel-styles />
    @include('partials.loop-video-assets')
    @include('livewire.time-control.admin.partials.dash-styles')

    @include('livewire.time-control.admin.partials.table-actions-styles')

    <style>
        /* Tabla de actividades: textos largos en un renglón con «…» */
        [data-crono-admin] .crono-clip { display: block; overflow: clip; overflow-clip-margin: 6px; text-overflow: ellipsis; white-space: nowrap; }
        [data-crono-admin] .attn-results-table tbody tr.crono-readonly { cursor: help; }
        @media print { [data-crono-admin] .attn-results-table tbody tr.attendance-row { display: table-row !important; } [data-crono-admin] :is(.crono-edit-cell, .crono-edit-col) { display: none !important; } }
        /* Panel lateral de la persona: el mismo diseño que la ficha del Organigrama (encabezado y pestañas en gris,
           contenido en blanco, campos de 47px, botones del pie de 160px y esquinas de 18px, sin líneas) */
        .crono-drawer { animation: crono-fade 240ms ease both; }
        #crono-person-modal { --crono-line: #a1a1aa; --crono-gray: color-mix(in srgb, var(--panel-text, #000) 8%, var(--panel-surface, #fff)); --crono-soft: color-mix(in srgb, var(--panel-text, #000) 58%, transparent); width: min(600px, 100vw); border: 1px solid var(--crono-line); border-right-width: 0; border-radius: 18px 0 0 18px; background: var(--crono-gray); color: var(--panel-text, #000); font-size: 15px; box-shadow: 0 0 30px rgba(15, 23, 42, .12); overflow: hidden; animation: crono-slide 420ms cubic-bezier(.16, 1, .3, 1) both; }
        html.module-dark-theme #crono-person-modal { --crono-line: #52525b; }
        @keyframes crono-fade { from { opacity: 0; } }
        @keyframes crono-slide { from { transform: translate3d(100%, 0, 0); } }
        @media (prefers-reduced-motion: reduce) { .crono-drawer, #crono-person-modal { animation: none; } }
        #crono-person-modal :is(h2, h3, p, label) { margin: 0; font-size: 15px; font-weight: 400; line-height: 20px; }
        #crono-person-modal :is(h2, h3) { font-weight: 600; }
        #crono-person-modal .crono-muted, #crono-person-modal label { color: var(--crono-soft); }
        #crono-person-modal .crono-error { color: #b91c1c; }
        #crono-person-modal .crono-head { display: flex; flex-shrink: 0; align-items: center; gap: 20px; padding: 20px; }
        #crono-person-modal .crono-head :is(h2, p) { overflow: clip; overflow-clip-margin: 4px; line-height: 15px; text-overflow: ellipsis; white-space: nowrap; }
        #crono-person-modal .crono-avatar { height: 50px; width: 50px; flex-shrink: 0; border: 1px solid var(--crono-line); border-radius: 9999px; background: var(--panel-surface, #fff); object-fit: cover; }
        #crono-person-modal .crono-close { display: grid; height: 50px; width: 50px; flex-shrink: 0; place-items: center; border: 1px solid var(--crono-line); border-radius: 18px; background: var(--panel-surface, #fff); font-size: 20px; line-height: 20px; transition: background-color 150ms ease; }
        #crono-person-modal .crono-close:hover { background: var(--panel-hover, #f4f4f5); }
        #crono-person-modal .crono-tabs { display: flex; flex-shrink: 0; align-items: flex-end; }
        #crono-person-modal .crono-tab { width: 130px; padding: 15px 20px; border-radius: 20px 20px 0 0; font-size: 15px; line-height: 20px; white-space: nowrap; transition: background-color 220ms ease; }
        #crono-person-modal .crono-tab:nth-child(1) { background: color-mix(in srgb, var(--panel-text, #000) 10%, var(--panel-surface, #fff)); }
        #crono-person-modal .crono-tab:nth-child(2) { background: color-mix(in srgb, var(--panel-text, #000) 13%, var(--panel-surface, #fff)); }
        #crono-person-modal .crono-tab:nth-child(3) { background: color-mix(in srgb, var(--panel-text, #000) 16%, var(--panel-surface, #fff)); }
        #crono-person-modal .crono-tab:nth-child(4) { background: color-mix(in srgb, var(--panel-text, #000) 19%, var(--panel-surface, #fff)); }
        #crono-person-modal .crono-tab:hover { background: color-mix(in srgb, var(--panel-text, #000) 20%, var(--panel-surface, #fff)); }
        #crono-person-modal .crono-tab.is-on { background: var(--panel-surface, #fff); animation: crono-tab 220ms ease; }
        @keyframes crono-tab { from { transform: translateY(5px); } }
        #crono-person-modal .crono-sheet { display: flex; min-height: 0; flex: 1 1 0%; flex-direction: column; border-radius: 18px; background: var(--panel-surface, #fff); }
        #crono-person-modal .crono-sheet.is-first { border-top-left-radius: 0; }
        #crono-person-modal .crono-body { display: flex; min-height: 0; flex: 1 1 0%; flex-direction: column; gap: 20px; overflow-y: auto; margin-top: 20px; padding: 0 20px; overscroll-behavior: contain; }
        /* Abajo, lo que sigue se desvanece suave en lugar de cortarse de golpe (solo mientras hay más por ver) */
        @property --crono-fade { syntax: '<length>'; inherits: false; initial-value: 0px; }
        #crono-person-modal .crono-body { -webkit-mask-image: linear-gradient(to top, transparent 0, #000 var(--crono-fade)); mask-image: linear-gradient(to top, transparent 0, #000 var(--crono-fade)); transition: --crono-fade 200ms ease; }
        #crono-person-modal .crono-body.has-more-down { --crono-fade: 40px; }
        /* Corte parejo: al desplazar, arriba siempre empieza un campo completo (nunca queda uno a medias) */
        #crono-person-modal .crono-body { position: relative; scroll-snap-type: y mandatory; }
        #crono-person-modal .crono-body > *, #crono-person-modal .crono-body .crono-box { scroll-snap-align: start; }
        /* Lo que falta para que también el final empiece parejo se lo queda el recuadro del motivo (o un respiro al final) */
        #crono-person-modal .crono-body > .crono-field:last-child textarea { height: calc(110px + var(--even-extra, 0px)); }
        #crono-person-modal .crono-body:not(:has(> .crono-field:last-child textarea))::after { content: ''; flex: 0 0 var(--even-extra, 0px); margin-top: -20px; }
        /* Al llegar al final, el último texto queda a 20px de los botones (sin el aire de más de su renglón) */
        #crono-person-modal .crono-body > .crono-field:last-child { overflow: clip; }
        #crono-person-modal .app-time-trigger { border-color: var(--crono-line); }
        /* Flechas a 20px: la de arriba del borde blanco; la de abajo de los botones (esos 20px ya los da el pie) */
        #crono-person-modal .app-arrow.is-up { top: 20px; }
        #crono-person-modal .app-arrow.is-down { bottom: 0; }
        /* Con el panel abierto, la página de atrás no se desplaza ni muestra su barra */
        html:has(.crono-drawer), html:has(.crono-drawer) body { overflow: hidden; }
        #crono-person-modal .crono-body > * { flex-shrink: 0; }
        #crono-person-modal .crono-field { display: flex; min-width: 0; flex-direction: column; gap: 20px; }
        #crono-person-modal :is(input:not([type="checkbox"]), textarea, .app-date-trigger, .panel-field) { box-sizing: border-box; width: 100%; min-height: 47px; border: 1px solid var(--crono-line); border-radius: 18px; background: var(--panel-surface, #fff); color: inherit; font-size: 15px; box-shadow: none; transition: border-color 150ms ease; }
        #crono-person-modal :is(input:not([type="checkbox"]), .app-date-trigger) { height: 47px; padding: 15px 20px; line-height: 15px; }
        #crono-person-modal .panel-field { height: 47px; padding: 0 20px; }
        /* Un intervalo por renglón: inicio, fin y su bote; todo a 20px */
        #crono-person-modal .crono-interval { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1fr) 47px; align-items: end; gap: 20px; }
        #crono-person-modal .crono-interval-remove { display: grid; height: 47px; width: 47px; place-items: center; border: 1px solid var(--crono-line); border-radius: 18px; background: var(--panel-surface, #fff); color: #dc2626; transition: border-color 150ms ease, opacity 150ms ease; }
        #crono-person-modal .crono-interval-remove:hover:not(:disabled) { border-color: #dc2626; }
        #crono-person-modal .crono-interval-remove:disabled { cursor: not-allowed; opacity: .35; }
        #crono-person-modal .crono-interval-add { display: flex; height: 47px; flex-shrink: 0; align-items: center; justify-content: center; gap: 20px; padding: 15px 20px; border: 1px dashed var(--crono-line); border-radius: 18px; color: var(--org-muted, #71717a); font-size: 15px; line-height: 15px; transition: border-color 150ms ease, color 150ms ease; }
        #crono-person-modal .crono-interval-add:hover:not(:disabled) { border-color: var(--panel-text, #000); color: var(--panel-text, #000); }
        @media (max-width: 639px) {
            #crono-person-modal .crono-interval { grid-template-columns: minmax(0, 1fr) 47px; }
            #crono-person-modal .crono-interval > .crono-field { grid-column: 1; }
            #crono-person-modal .crono-interval-remove { grid-column: 2; grid-row: 1 / span 2; }
        }
        /* Solo lectura (en «Eliminar» y «Pausar»): inicio y fin sin el bote */
        #crono-person-modal .crono-interval.is-readonly { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        #crono-person-modal .crono-interval.is-readonly > .crono-field { grid-column: auto; }
        /* Un texto que baja de renglón conserva los 20px entre renglones */
        #crono-person-modal .crono-body p.crono-muted { margin-block: -10px; line-height: 35px; }
        #crono-person-modal input:disabled { cursor: not-allowed; background: color-mix(in srgb, var(--panel-text, #000) 4%, var(--panel-surface, #fff)); color: var(--org-muted, #71717a); }
        #crono-person-modal .panel-field input { height: 45px; min-height: 0; border: 0; padding: 0; }
        #crono-person-modal textarea { min-height: 110px; padding: 15px 20px; line-height: 20px; resize: none; }
        #crono-person-modal :is(input:not([type="checkbox"]), textarea, .app-date-trigger):focus, #crono-person-modal .panel-field:focus-within { outline: none; border-color: var(--crono-line) !important; box-shadow: none !important; }
        #crono-person-modal .panel-field input:focus { border: 0; }
        /* Cada actividad en un recuadro; en «Eliminar» todo el recuadro marca su casilla */
        #crono-person-modal .crono-box { display: flex; align-items: center; gap: 20px; padding: 20px; border: 1px solid var(--crono-line); border-radius: 18px; transition: border-color 150ms ease, background-color 150ms ease; }
        #crono-person-modal label.crono-box { cursor: pointer; color: inherit; }
        #crono-person-modal label.crono-box:has(input:checked) { border-color: #dc2626; }
        #crono-person-modal label.crono-box.is-disabled { cursor: not-allowed; opacity: .5; }
        #crono-person-modal label.crono-box input { height: 18px; width: 18px; flex-shrink: 0; border: 1px solid var(--crono-line); border-radius: 5px; accent-color: #dc2626; color: #dc2626; box-shadow: none; }
        #crono-person-modal .crono-title { display: block; font-weight: 600; line-height: 20px; }
        #crono-person-modal .crono-line { display: block; margin-top: 20px; line-height: 20px; }
        #crono-person-modal .crono-btn { display: inline-flex; flex-shrink: 0; align-items: center; justify-content: center; gap: 10px; padding: 15px 20px; border: 1px solid var(--crono-line); border-radius: 18px; background: var(--panel-surface, #fff); color: var(--panel-text, #000); font-size: 15px; line-height: 18px; transition: border-color 150ms ease, opacity 150ms ease; }
        #crono-person-modal .crono-btn:hover:not(:disabled) { border-color: var(--panel-text, #000); }
        #crono-person-modal .crono-btn.is-primary { border-color: var(--panel-text, #000); background: var(--panel-text, #000); color: var(--panel-surface, #fff); }
        #crono-person-modal .crono-btn.is-danger { border-color: #dc2626; background: #dc2626; color: #fff; }
        #crono-person-modal .crono-btn:is(.is-primary, .is-danger):hover:not(:disabled) { opacity: .85; }
        #crono-person-modal .crono-btn:disabled { cursor: not-allowed; opacity: .4; }
        #crono-person-modal .crono-foot { display: flex; flex-shrink: 0; justify-content: flex-end; gap: 20px; padding: 20px; }
        #crono-person-modal .crono-foot .crono-btn { width: 160px; }
    </style>

    <div class="flex w-full flex-col gap-[50px] p-[20px] sm:p-[50px]">

        @if (session()->has('success'))
            <div class="panel-surface panel-tone-green rounded-xl border p-[20px]" style="border-color: currentColor" role="status">{{ session('success') }}</div>
        @endif

        @if (! $panelPerson && (session()->has('error') || $errors->any()))
            @teleport('body')
                <div
                    data-panel
                    wire:key="crono-error-toast-{{ $errorToastVersion }}-{{ md5((string) (session('error') ?: $errors->first())) }}"
                    x-data="{ visible: true }"
                    x-init="setTimeout(() => visible = false, 4500)"
                    x-show="visible"
                    x-transition.opacity.duration.200ms
                    class="app-zoom-overlay panel-surface fixed left-1/2 top-[20px] z-[200000] flex w-[calc(100%-40px)] max-w-xl -translate-x-1/2 items-center gap-[15px] rounded-xl border px-[20px] py-[15px] shadow-[0_14px_40px_rgba(0,0,0,0.20)]"
                    style="border-color: var(--panel-danger-line); color: var(--panel-danger)"
                    role="alert"
                >
                    <svg class="h-5 w-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 9v4m0 4h.01M10.3 3.6 2.6 17a2 2 0 0 0 1.74 3h15.32a2 2 0 0 0 1.74-3L13.7 3.6a2 2 0 0 0-3.4 0Z"/></svg>
                    <span class="min-w-0 flex-1">{{ session('error') ?: $errors->first() }}</span>
                    <button type="button" @click="visible = false" aria-label="Cerrar notificación" class="panel-icon-button inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-lg focus:outline-none focus:ring-0">
                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18 18 6M6 6l12 12"/></svg>
                    </button>
                </div>
            @endteleport
        @endif

        <section class="dash-hero">
            <div class="min-w-0">
                <h1 class="dash-title">Cronómetro</h1>
                <p class="dash-sub">Informes de horas, actividad en vivo y correcciones · <a href="{{ route('section.guide', 'supervision-horas') }}" title="Descargar la guía del Cronómetro del equipo en PDF" class="dash-link focus:outline-none focus:ring-0">Descargar guía PDF</a></p>
            </div>
            <nav class="dash-meta" aria-label="Secciones del cronómetro">
                @foreach ($sectionTabs as $sectionKey => $tab)
                    <button type="button" {!! $tab['click'] !!} wire:key="crono-tab-{{ $sectionKey }}"
                            aria-selected="{{ $reportSection === $sectionKey ? 'true' : 'false' }}" @if ($reportSection === $sectionKey) aria-current="page" @endif
                            class="dash-chip {{ $reportSection === $sectionKey ? 'is-on' : '' }} focus:outline-none focus:ring-0">{{ $tab['label'] }}</button>
                @endforeach
            </nav>
        </section>

        {{-- ===== PREPARAR INFORME: personas por área a la izquierda; periodo y resumen al costado ===== --}}
        @if ($reportSection === 'prepare')
            <div class="attn-prepare-card grid items-start gap-[50px] xl:grid-cols-[minmax(0,1fr)_440px]">
                <section aria-label="Personas del informe" class="min-w-0">
                    <div class="dash-head">
                        <div class="min-w-0">
                            <h2 class="dash-h2">Personas</h2>
                            <p class="dash-muted">Marca la casilla para incluir a alguien o toca su recuadro para ver y editar sus actividades.</p>
                        </div>
                    </div>

                    <div class="mb-[20px] flex flex-wrap items-center gap-[15px]">
                        <div class="relative min-w-0 flex-1 basis-[260px]" @click.outside="filterMenu = false" @keydown.escape.stop="filterMenu = false">
                            <svg class="pointer-events-none absolute left-[20px] top-1/2 h-[15px] w-[15px] -translate-y-1/2 text-[var(--dash-muted)]" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="m21 21-4.35-4.35m2.35-5.65a8 8 0 1 1-16 0 8 8 0 0 1 16 0Z"/></svg>
                            <input type="search" x-model="reportSearch" autocomplete="off" placeholder="Buscar persona, ID o área..." aria-label="Buscar colaborador, ID o área" class="dash-field w-full pl-[50px] pr-[60px] leading-none focus:ring-0">
                            <button type="button" @click="filterMenu = ! filterMenu" :aria-expanded="filterMenu" aria-haspopup="listbox" title="Filtrar y seleccionar" aria-label="Filtrar y seleccionar"
                                    class="attn-filter-btn focus:outline-none focus:ring-0" :class="reportFilter !== 'all' ? 'is-active' : ''">
                                <svg class="h-[18px] w-[18px]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M3 5h18l-7 8v5l-4 2v-7L3 5z" /></svg>
                            </button>
                            <div x-show="filterMenu" x-cloak x-transition.opacity.duration.150ms class="attn-filter-menu" role="listbox" aria-label="Filtrar y seleccionar">
                                <span class="attn-filter-label">Mostrar</span>
                                @foreach (['all' => 'Todos', 'on' => 'Marcados', 'off' => 'Sin marcar'] as $filterKey => $filterLabel)
                                    <button type="button" role="option" :aria-selected="reportFilter === '{{ $filterKey }}'" @click="reportFilter = '{{ $filterKey }}'; filterMenu = false" class="attn-filter-option focus:outline-none focus:ring-0"><span>{{ $filterLabel }}</span><svg x-show="reportFilter === '{{ $filterKey }}'" x-cloak class="h-[15px] w-[15px]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m5 13 4 4L19 7" /></svg></button>
                                @endforeach
                                <span class="attn-filter-label">Seleccionar</span>
                                <button type="button" @click="selectAllUsers()" @mouseup="filterMenu = false" class="attn-filter-option focus:outline-none focus:ring-0"><span>Marcar a todos</span></button>
                                <button type="button" @click="clearAllUsers()" @mouseup="filterMenu = false" class="attn-filter-option focus:outline-none focus:ring-0"><span>Quitar a todos</span></button>
                            </div>
                        </div>
                        <span class="dash-chip shrink-0" x-text="selectedIds.length + ' de {{ $directory->count() }} marcadas'">{{ count($selectedCollaboratorIds) }} de {{ $directory->count() }} marcadas</span>
                    </div>

                    <div class="flex flex-col gap-[20px]">
                        @forelse ($directory->groupBy('area_name') as $areaName => $areaUsers)
                            @php
                                $areaIds = $areaUsers->pluck('id')->map(fn ($id) => (int) $id)->values()->all();
                                $searchOf = fn (array $person) => mb_strtolower($person['name'].' '.($person['employee_id'] ?? '').' '.($person['position_name'] ?? '').' '.$areaName);
                                $areaSearch = $areaUsers->map($searchOf)->join(' ');
                            @endphp
                            <div class="dash-feed" wire:key="crono-area-{{ md5((string) $areaName) }}" x-show="(reportSearch === '' || @js($areaSearch).includes(reportSearch.toLowerCase())) && (reportFilter === 'all' || @js($areaIds).some(id => (reportFilter === 'on') === selectedIds.includes(id)))">
                                <div class="attn-area-row">
                                    <span class="min-w-0 flex-1">
                                        <span class="dash-t dash-card-title truncate">{{ $areaName }}</span>
                                        <span class="dash-t dash-card-text"><span x-text="@js($areaIds).filter(id => selectedIds.includes(id)).length"></span> de {{ count($areaIds) }} {{ count($areaIds) === 1 ? 'persona' : 'personas' }}</span>
                                    </span>
                                    <button type="button" @click="toggleAreaUsers(@js($areaIds))" :aria-checked="areAllAreaUsersSelected(@js($areaIds))" role="checkbox"
                                            class="dash-check focus:outline-none focus:ring-0" :class="areAllAreaUsersSelected(@js($areaIds)) ? 'is-on' : ''" aria-label="Seleccionar a todos los colaboradores de {{ $areaName }}">
                                        <svg x-show="areAllAreaUsersSelected(@js($areaIds))" class="h-3 w-3" viewBox="0 0 20 20" fill="none" stroke="currentColor" aria-hidden="true"><path d="m4 10 4 4 8-8" stroke-linecap="round" stroke-linejoin="round" stroke-width="2.6" /></svg>
                                    </button>
                                </div>
                                <div class="attn-pair-grid">
                                    @foreach ($areaUsers as $person)
                                        <div wire:key="crono-person-{{ $person['id'] }}" class="attendance-pick dash-feed-row cursor-pointer" role="button" tabindex="0"
                                             wire:click="openPersonPanel({{ (int) $person['id'] }})" wire:keydown.enter.self="openPersonPanel({{ (int) $person['id'] }})"
                                             wire:loading.class="opacity-60" wire:target="openPersonPanel({{ (int) $person['id'] }})" aria-label="Ver y editar las actividades de {{ $person['name'] }}"
                                             x-show="(reportSearch === '' || @js($searchOf($person)).includes(reportSearch.toLowerCase())) && (reportFilter === 'all' || (reportFilter === 'on') === selectedIds.includes({{ (int) $person['id'] }}))">
                                            <div class="flex min-w-0 flex-1 items-center gap-[20px]">
                                                <img src="{{ $person['avatar'] ?? '' }}" alt="" class="dash-feed-avatar attn-person-avatar" loading="lazy">
                                                <span class="min-w-0 flex-1">
                                                    <span class="dash-t dash-card-title attn-person-name" title="{{ $person['name'] }}">{{ $person['name'] }}</span>
                                                    <span class="dash-t dash-card-text truncate">{{ filled($person['employee_id'] ?? null) ? 'ID '.$person['employee_id'] : $person['position_name'] }}</span>
                                                </span>
                                                <label for="crono-pick-{{ $person['id'] }}" onclick="event.stopPropagation()" class="attn-pick-check relative inline-flex shrink-0 cursor-pointer items-center justify-center" title="Incluir en el informe">
                                                    <input id="crono-pick-{{ $person['id'] }}" type="checkbox" x-model.number="selectedIds" value="{{ $person['id'] }}" aria-label="Incluir a {{ $person['name'] }} en el informe" class="dash-check-input peer h-4 w-4 cursor-pointer appearance-none focus:outline-none focus:ring-0">
                                                    <svg class="pointer-events-none absolute h-3 w-3 text-[var(--panel-surface)] opacity-0 peer-checked:opacity-100" viewBox="0 0 20 20" fill="none" stroke="currentColor" aria-hidden="true"><path d="m4 10 4 4 8-8" stroke-linecap="round" stroke-linejoin="round" stroke-width="2.6" /></svg>
                                                </label>
                                            </div>
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        @empty
                            <div class="dash-card"><span class="dash-t dash-card-text !mt-0">No hay colaboradores disponibles.</span></div>
                        @endforelse
                    </div>
                </section>

                <section aria-label="Periodo del informe" class="min-w-0 xl:sticky xl:top-[20px]">
                    <div class="dash-head dash-head-stack">
                        <div class="min-w-0">
                            <h2 class="dash-h2">Periodo</h2>
                            <p class="dash-muted">Elige las fechas y genera los resultados.</p>
                        </div>
                    </div>
                    <form @submit.prevent="$wire.generateGroupReport([...selectedIds])" class="flex flex-col gap-[20px]">
                        <div class="dash-card attn-tile flex flex-col gap-[20px]" style="--d: 0" x-data="{
                            iso(date) { return date.getFullYear() + '-' + String(date.getMonth() + 1).padStart(2, '0') + '-' + String(date.getDate()).padStart(2, '0'); },
                            range(key) {
                                const now = new Date(), today = new Date(now.getFullYear(), now.getMonth(), now.getDate());
                                if (key === 'week') { const from = new Date(today); from.setDate(today.getDate() - ((today.getDay() + 6) % 7)); return [from, today]; }
                                if (key === 'fortnight') { const from = new Date(today); from.setDate(today.getDate() - 15); return [from, today]; }
                                if (key === 'month') return [new Date(today.getFullYear(), today.getMonth(), 1), today];
                                return [new Date(today.getFullYear(), today.getMonth() - 1, 1), new Date(today.getFullYear(), today.getMonth(), 0)];
                            },
                            apply(key) { const [from, to] = this.range(key); $wire.set('from', this.iso(from)); $wire.set('to', this.iso(to)); },
                            isActive(key) { const [from, to] = this.range(key); return $wire.from === this.iso(from) && $wire.to === this.iso(to); },
                        }">
                            <div class="grid grid-cols-2 gap-[20px]">
                                @foreach (['week' => ['Esta semana', 'Del lunes a hoy'], 'fortnight' => ['Quincena', 'Los últimos 15 días'], 'month' => ['Este mes', 'Del día 1 a hoy'], 'last-month' => ['Mes pasado', 'El mes completo']] as $rangeKey => [$rangeTitle, $rangeNote])
                                    <button type="button" @click="apply('{{ $rangeKey }}')" :aria-pressed="isActive('{{ $rangeKey }}')" :class="isActive('{{ $rangeKey }}') ? 'is-on' : ''" style="--i: {{ $loop->index }}" class="attn-range attn-turn focus:outline-none focus:ring-0">
                                        <span class="attn-range-title">{{ $rangeTitle }}</span>
                                        <span class="attn-range-note">{{ $rangeNote }}</span>
                                    </button>
                                @endforeach
                            </div>
                            <div class="flex flex-col gap-[20px]">
                                <label for="crono-from" class="dash-label">Desde</label>
                                <x-date-picker input-id="crono-from" model="from" min="2020-01-01" :max="now()->addYear()->format('Y-m-d')" placeholder="Elige la fecha" />
                            </div>
                            <div class="flex flex-col gap-[20px]">
                                <label for="crono-to" class="dash-label">Hasta</label>
                                <x-date-picker input-id="crono-to" model="to" min="2020-01-01" :max="now()->addYear()->format('Y-m-d')" placeholder="Elige la fecha" />
                            </div>
                            <button type="submit" wire:loading.attr="disabled" wire:target="generateGroupReport" :disabled="selectedIds.length === 0" class="dash-primary focus:outline-none focus:ring-0">
                                <svg wire:loading wire:target="generateGroupReport" class="h-[15px] w-[15px] animate-spin" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/><path class="opacity-90" fill="currentColor" d="M4 12a8 8 0 0 1 8-8v4a4 4 0 0 0-4 4H4Z"/></svg>
                                Generar informe
                            </button>
                            <span class="dash-t dash-card-text !mt-0 text-center" x-cloak x-show="selectedIds.length === 0">Marca al menos a una persona.</span>
                        </div>

                        @php
                            $lastReportDate = preg_match('/^\d{2}\/\d{2}\/\d{4} \d{2}:\d{2}$/', (string) $lastReportGeneratedAt)
                                ? \Carbon\Carbon::createFromFormat('d/m/Y H:i', $lastReportGeneratedAt) : null;
                            $lastReportLong = $lastReportDate
                                ? \Illuminate\Support\Str::ucfirst($lastReportDate->locale('es')->isoFormat('dddd D [de] MMMM [de] YYYY, HH:mm'))
                                : 'Aún no generado';
                        @endphp
                        <div class="dash-card attn-tile" style="--d: 60">
                            <div class="grid grid-cols-2 gap-[20px]" x-data="{
                                parse(value) { const [y, m, d] = String(value || '').split('-').map(Number); return y ? new Date(y, m - 1, d) : null; },
                                get days() { const from = this.parse($wire.from), to = this.parse($wire.to); return from && to && to >= from ? Math.round((to - from) / 86400000) + 1 : 0; },
                            }">
                                <div class="dash-card attn-vcard attn-turn" style="--i: 4">
                                    <span class="attn-tile-label">Personas</span>
                                    <span class="attn-tile-value"><span x-text="selectedIds.length">{{ count($selectedCollaboratorIds) }}</span><span class="attn-tile-of"> de {{ $directory->count() }}</span></span>
                                </div>
                                <div class="dash-card attn-vcard attn-turn" style="--i: 5">
                                    <span class="attn-tile-label">Días</span>
                                    <span class="attn-tile-value" x-text="days"></span>
                                </div>
                                <div class="dash-card attn-vcard attn-turn col-span-2" style="--i: 6">
                                    <span class="attn-tile-label">Último reporte</span>
                                    <span class="attn-tile-value">{{ $lastReportLong }}</span>
                                </div>
                            </div>
                        </div>
                    </form>
                </section>
            </div>
        @endif

        {{-- ===== VER RESULTADOS: descargas y personas arriba; debajo, las actividades ===== --}}
        @if ($reportSection === 'results')
            @if (! $groupReportIsCurrent || ! $activeResultUser)
                <div class="dash-card"><span class="dash-t dash-card-text !mt-0">Genera un informe en «Preparar informe» para consultar sus resultados y descargas.</span></div>
            @else
                @php
                    $reported = collect($reportedGroupUsers)->values();
                    $activeIndex = $reported->search(fn (array $person) => (int) $person['id'] === (int) $activeResultUser['id']);
                    $reportPages = $reported->chunk(6)->values();
                    $downloads = [
                        'individual' => ['method' => 'exportSelectedIndividualReport', 'label' => 'Reporte individual', 'description' => 'Información de una persona.', 'video' => 'proteccion-cuenta', 'mirror' => false, 'enabled' => $reported->count() === 1],
                        'group' => ['method' => 'exportSelectedIndividualBatch', 'label' => 'Reporte grupal', 'description' => 'Información de los seleccionados.', 'video' => 'compartir-archivo', 'mirror' => false, 'enabled' => $reported->isNotEmpty()],
                        'general' => ['method' => 'exportSelectedGeneralReport', 'label' => 'Reporte general', 'description' => 'Consolidado del periodo.', 'video' => 'panel-movil', 'mirror' => true, 'enabled' => $reported->isNotEmpty()],
                    ];
                    $activityRows = collect($activeResultActivityDetail['groups'])->flatMap(fn (array $day) => collect($day['rows'])->values()->map(fn (array $row, int $index) => [
                        'date' => $day['date'],
                        'entry_id' => (int) ($day['entry_ids'][$index] ?? 0),
                        'intervals' => array_values(array_filter(array_map('trim', explode('|', (string) ($row[0] ?? ''))))),
                        'activity' => (string) ($row[1] ?? '—'),
                        'customer' => (string) ($row[2] ?? '—'),
                        'time' => (string) ($row[3] ?? '—'),
                        'position' => (string) ($row[4] ?? '—'),
                        'area' => (string) ($row[5] ?? '—'),
                        'notes' => (string) ($row[6] ?? '—'),
                    ]))->values();
                    $canCorrect = ! $resultIsExample && auth()->user()->can('correct-time-tracking');
                    $period = $from === $to
                        ? 'del '.$longDate(\Carbon\Carbon::parse($from))
                        : 'del '.$longDate(\Carbon\Carbon::parse($from)).' al '.$longDate(\Carbon\Carbon::parse($to));
                @endphp
                <div class="attn-prepare-card grid items-start gap-[50px]" wire:key="crono-results-{{ $groupReportVersion }}">
                    <div class="attn-top">
                        <section aria-label="Descargar informe" class="attn-top-downloads">
                            <div class="dash-head">
                                <div class="min-w-0">
                                    <h2 class="dash-h2">Descargar informe</h2>
                                    <p class="dash-muted">Descarga en PDF el informe individual, de las seleccionadas o de todo el periodo.</p>
                                </div>
                            </div>
                            <div class="attn-downloads grid grid-cols-[repeat(auto-fill,minmax(190px,1fr))] gap-[20px]">
                                @foreach ($downloads as $mode => $download)
                                    <button type="button" data-export-{{ $mode }} wire:key="crono-download-{{ $mode }}" wire:click="{{ $download['method'] }}" @disabled(! $download['enabled'])
                                            class="dash-card attn-download min-w-0 focus:outline-none focus:ring-0" style="--d: {{ 80 + $loop->index * 60 }}">
                                        <x-loop-video :name="$download['video']" class="attn-download-visual {{ $download['mirror'] ? 'is-mirrored' : '' }}" />
                                        <span class="dash-t dash-card-title truncate">{{ $download['label'] }}</span>
                                        <span class="dash-t dash-card-text attn-download-text">{{ $download['description'] }}</span>
                                        <span class="attn-download-foot"><span>Descargar</span></span>
                                    </button>
                                @endforeach
                            </div>
                        </section>

                        <section aria-label="Personas del informe" class="attn-top-people">
                            <div class="dash-head">
                                <div class="min-w-0">
                                    <h2 class="dash-h2">Personas del informe</h2>
                                    <p class="dash-muted">Elige de quién quieres ver las actividades.</p>
                                </div>
                            </div>
                            <div class="attn-people" wire:key="crono-people-{{ md5($reported->pluck('id')->implode(',')) }}" x-data="{ page: {{ $activeIndex !== false ? intdiv((int) $activeIndex, 6) : 0 }}, pages: {{ max(1, $reportPages->count()) }}, {{ $peoplePagerList }} }">
                                <div class="attn-people-grid">
                                    @foreach ($reportPages as $pageIndex => $pagePeople)
                                        @foreach ($pagePeople as $person)
                                            @php $isActive = (int) $activeResultUser['id'] === (int) $person['id']; @endphp
                                            <button type="button" x-show="page === {{ $pageIndex }}" wire:click="selectResultUser({{ $person['id'] }})" wire:key="crono-report-person-{{ $person['id'] }}"
                                                    class="attn-person-card attn-turn {{ $isActive ? 'is-on' : '' }} focus:outline-none focus:ring-0" @if ($isActive) aria-current="true" @endif title="{{ $person['name'] }}">
                                                <img src="{{ $person['avatar'] ?? '' }}" alt="" class="dash-feed-avatar attn-person-avatar" loading="lazy">
                                                <span class="flex min-w-0 flex-1 flex-col gap-[20px] text-left">
                                                    <span class="attn-person-current-name truncate">{{ $person['name'] }}</span>
                                                    <span class="attn-person-current-id truncate">{{ filled($person['employee_id'] ?? null) ? 'ID '.$person['employee_id'] : $person['position_name'] }}</span>
                                                </span>
                                            </button>
                                        @endforeach
                                        @for ($emptySlot = $pagePeople->count(); $emptySlot < 6; $emptySlot++)
                                            <span x-show="page === {{ $pageIndex }}" class="attn-person-card is-empty" aria-hidden="true"></span>
                                        @endfor
                                    @endforeach
                                </div>
                                @include('livewire.time-control.admin.partials.people-pager')
                            </div>
                        </section>
                    </div>

                    <section aria-label="Detalle de actividades" class="min-w-0">
                        <div class="dash-head">
                            <div class="min-w-0">
                                <h2 class="dash-h2">Detalle de actividades</h2>
                                <p class="dash-muted">Actividades {{ $period }}. Cierres automáticos: {{ $activeResultData['autoClosedCount'] ?? 0 }}.@if ($resultIsExample) Vista de ejemplo.@endif</p>
                            </div>
                            <div class="dash-meta">
                                @can('correct-time-tracking')
                                    <button type="button" wire:click="openPersonAdd({{ (int) $activeResultUser['id'] }})" wire:loading.attr="disabled" wire:target="openPersonAdd" class="dash-chip crono-add focus:outline-none focus:ring-0">
                                        <x-hugeicons-add-01 class="h-[15px] w-[15px]" aria-hidden="true" />
                                        <span>Agregar actividad</span>
                                    </button>
                                @endcan
                            </div>
                        </div>

                        <div class="flex flex-col gap-[20px]" wire:key="crono-days-{{ $activeResultUser['id'] }}-{{ $from }}-{{ $to }}-{{ $activityRows->count() }}"
                             x-data="{ page: 0, pages: {{ max(1, (int) ceil($activityRows->count() / 4)) }}, {{ $peoplePagerList }} }">
                            <div class="dash-card attn-results-card min-w-0 !p-0">
                                <div class="attendance-scrollbar attn-results-scroll overflow-x-auto">
                                    <table class="attn-results-table" aria-label="Detalle de actividades por colaborador">
                                        <colgroup>
                                            <col style="width: 12%;"><col style="width: 19%;"><col style="width: 22%;"><col style="width: 20%;"><col style="width: 13%;"><col class="crono-edit-col" style="width: 14%;">
                                        </colgroup>
                                        <thead>
                                            <tr>
                                                @foreach (['Fecha', 'Intervalos', 'Actividad', 'Cliente', 'Tiempo efectivo', 'Acciones'] as $heading)
                                                    <th scope="col" @if ($heading === 'Acciones') class="crono-edit-cell" @endif>{{ $heading }}</th>
                                                @endforeach
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @forelse ($activityRows as $activity)
                                                @php
                                                    $day = $parseDay($activity['date']);
                                                    $dayLong = $day ? \Illuminate\Support\Str::ucfirst($longDate($day)) : $activity['date'];
                                                    $clickable = $canCorrect && $activity['entry_id'] > 0;
                                                @endphp
                                                <tr class="attendance-row {{ $clickable ? '' : 'crono-readonly' }}" wire:key="crono-activity-{{ $activity['entry_id'] }}-{{ $loop->index }}"
                                                    @if ($clickable) wire:click="openActivityEditModal({{ $activity['entry_id'] }})" @keydown.enter.prevent="close(); $wire.openActivityEditModal({{ $activity['entry_id'] }})" role="button" @endif
                                                    x-show="page === {{ intdiv($loop->index, 4) }}" @if ($loop->index > 3) x-cloak @endif
                                                    x-data="{ ready: false, {{ $rowBalloonState }} }" @mouseenter="ready = true; show($el, $event)" @mousemove="$event.target.closest('.crono-actions') ? close() : (open ? move($event) : show($el, $event))" @mouseleave="hide()" @click="close()"
                                                    @focus="$el.matches(':focus-visible') && (ready = true, show($el))" @blur="hide()" @scroll.window="open && close()" tabindex="0"
                                                    aria-label="{{ $clickable ? 'Corregir el horario de' : 'Actividad' }} {{ $activity['activity'] }} del {{ $dayLong }}">
                                                    <td class="tabular-nums">{!! $digits($activity['date']) !!}</td>
                                                    <td class="tabular-nums" data-balloon-anchor>
                                                        <span class="crono-clip">{!! $digits($activity['intervals'][0] ?? '—') !!}{{ count($activity['intervals']) > 1 ? ' …' : '' }}</span>
                                                        {{-- El globo se crea hasta que se pasa el puntero: con cientos de actividades la página cargaba lenta --}}
                                                        <template x-if="ready">
                                                        <span class="contents">
                                                        <template x-teleport="body">
                                                            <div x-show="open" x-cloak x-transition:enter="transition-opacity duration-100" x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100" @mouseenter="clearTimeout(timer)" @mouseleave="hide()" :style="style" :class="up ? 'is-up' : 'is-down'" class="attn-marks-balloon crono-balloon" role="tooltip">
                                                                <span class="attn-marks-balloon-muted">{{ $dayLong }}</span>
                                                                <span class="attn-marks-balloon-list {{ count($activity['intervals']) > 8 ? 'is-long' : '' }}">
                                                                    @foreach ($activity['intervals'] as $intervalIndex => $interval)
                                                                        <span><span>Intervalo {{ $intervalIndex + 1 }}</span><span>{!! $digits($interval) !!}</span></span>
                                                                    @endforeach
                                                                </span>
                                                                <span class="crono-balloon-line">{{ $activity['activity'] }}</span>
                                                                <span class="crono-balloon-line attn-marks-balloon-muted">{{ $activity['customer'] }}</span>
                                                                <span class="crono-balloon-line attn-marks-balloon-muted">{{ $activity['position'] }} · {{ $activity['area'] }}</span>
                                                            </div>
                                                        </template>
                                                        </span>
                                                        </template>
                                                    </td>
                                                    <td><span class="crono-clip">{{ $activity['activity'] }}</span></td>
                                                    <td><span class="crono-clip">{{ $activity['customer'] }}</span></td>
                                                    <td class="attn-num">{!! $digits($activity['time']) !!}</td>
                                                    <td class="crono-edit-cell">
                                                        <span class="crono-actions">
                                                        <button type="button" @if ($clickable) wire:click.stop="openActivityEditModal({{ $activity['entry_id'] }})" @endif @click.stop="close()" @keydown.enter.stop @disabled(! $clickable)
                                                                class="crono-edit-btn focus:outline-none focus:ring-0" aria-label="Editar {{ $activity['activity'] }} del {{ $dayLong }}"
                                                                title="{{ $clickable ? 'Editar el horario' : ($resultIsExample ? 'La vista de ejemplo no se puede editar' : 'No tienes permiso para editar') }}">
                                                            <x-hugeicons-pencil-edit-02 class="h-[15px] w-[15px]" aria-hidden="true" />
                                                        </button>
                                                        <button type="button" @if ($clickable) wire:click.stop="openActivityDelete({{ $activity['entry_id'] }})" @endif @click.stop="close()" @keydown.enter.stop @disabled(! $clickable)
                                                                class="crono-edit-btn is-delete focus:outline-none focus:ring-0" aria-label="Eliminar {{ $activity['activity'] }} del {{ $dayLong }}"
                                                                title="{{ $clickable ? 'Eliminar la actividad' : ($resultIsExample ? 'La vista de ejemplo no se puede eliminar' : 'No tienes permiso para eliminar') }}">
                                                            <x-hugeicons-delete-02 class="h-[15px] w-[15px]" aria-hidden="true" />
                                                        </button>
                                                        </span>
                                                    </td>
                                                </tr>
                                            @empty
                                                <tr><td colspan="6" class="attn-results-empty">Sin registros en el periodo.</td></tr>
                                            @endforelse
                                        </tbody>
                                        @if ($activityRows->isNotEmpty())
                                            <tfoot>
                                                <tr>
                                                    @php
                                                        $intervalTotal = $activityRows->sum(fn (array $activity) => count($activity['intervals']));
                                                        $customerTotal = $activityRows->pluck('customer')->reject(fn (string $customer) => $customer === '—')->unique()->count();
                                                    @endphp
                                                    <td>Total</td>
                                                    <td>{{ $intervalTotal }} {{ $intervalTotal === 1 ? 'intervalo' : 'intervalos' }}</td>
                                                    <td>{{ $activeResultActivityCount }} {{ $activeResultActivityCount === 1 ? 'actividad' : 'actividades' }}</td>
                                                    <td>{{ $customerTotal }} {{ $customerTotal === 1 ? 'cliente' : 'clientes' }}</td>
                                                    <td class="attn-num">{!! $digits($fmt((int) ($activeResultData['total'] ?? 0))) !!}</td>
                                                    <td class="crono-edit-cell"></td>
                                                </tr>
                                            </tfoot>
                                        @endif
                                    </table>
                                </div>
                            </div>
                            @if ($activityRows->count() > 4)
                                @include('livewire.time-control.admin.partials.people-pager', ['pagerLabel' => 'Páginas de actividades'])
                            @endif
                        </div>
                    </section>
                </div>
            @endif
        @endif

        {{-- ===== ACTIVIDADES EN LÍNEA ===== --}}
        @if ($reportSection === 'online')
            <livewire:time-control.admin.active-timers :key="'crono-online'" />
        @endif

        {{-- ===== HISTORIAL DE CAMBIOS: el mismo diseño que en el Reloj Checador ===== --}}
        @if ($reportSection === 'history')
            @php
                $historyRows = collect($changeHistory)->map(function (array $change) use ($longDate) {
                    $changedAt = preg_match('/^\d{2}\/\d{2}\/\d{4} \d{2}:\d{2}$/', (string) $change['changed_at'])
                        ? \Carbon\Carbon::createFromFormat('d/m/Y H:i', $change['changed_at']) : null;
                    $change['changed_long'] = $changedAt ? \Illuminate\Support\Str::ucfirst($longDate($changedAt)) : $change['changed_at'];
                    $change['changed_time'] = $changedAt?->format('H:i');
                    $change['search'] = mb_strtolower(implode(' ', [$change['employee_name'], $change['employee_id'], $change['comment'], $change['admin_name'], $change['date'], $change['activity'], $change['customer']]));

                    return $change;
                })->values();
                $historyPeoplePages = $historyRows->unique('person')->sortBy('employee_name')->values()->chunk(6)->values();
                $historyFilters = ['all' => 'Todos los cambios', 'start' => 'Hora de inicio', 'end' => 'Hora de fin', 'detail' => 'Cliente, actividad o fecha', 'added' => 'Actividades agregadas', 'removed' => 'Actividades eliminadas'];
            @endphp
            <div class="attn-prepare-card grid items-start gap-[50px]" x-data="{
                q: '',
                person: null,
                searches: @js($historyRows->pluck('search')),
                owners: @js($historyRows->pluck('person')),
                kind: 'all',
                kinds: @js($historyRows->pluck('kinds')),
                activities: @js($historyRows->pluck('activity')),
                days: @js($historyRows->pluck('date')),
                {{-- Cuánto tiempo sumó o quitó cada cambio, en segundos --}}
                deltas: @js($historyRows->map(fn (array $change) => collect([$change['duration_after'], $change['duration_before']])
                    ->map(fn (string $clock) => collect(explode(':', $clock))->reduce(fn (int $total, string $part) => $total * 60 + (int) $part, 0))
                    ->pipe(fn ($seconds) => $seconds[0] - $seconds[1]))),
                matches(index) { return (this.person === null || this.owners[index] === this.person) && (this.kind === 'all' || this.kinds[index].includes(this.kind)) && (this.q === '' || this.searches[index].includes(this.q.toLowerCase())); },
                page: 0,
                pages: {{ max(1, $historyPeoplePages->count()) }},
                {{ $peoplePagerList }}
            }">
                <div class="attn-top">
                    <section aria-label="Descargar historial" class="attn-top-downloads">
                        <div class="dash-head">
                            <div class="min-w-0">
                                <h2 class="dash-h2">Descargar historial</h2>
                                <p class="dash-muted">Descarga en PDF las correcciones de una persona, las filtradas o todas.</p>
                            </div>
                        </div>
                        <div class="attn-downloads grid grid-cols-[repeat(auto-fill,minmax(190px,1fr))] gap-[20px]">
                            <button type="button" disabled x-bind:disabled="person === null" x-on:click="$wire.exportChangeHistory(person)" class="dash-card attn-download min-w-0 focus:outline-none focus:ring-0" style="--d: 80">
                                <x-loop-video name="proteccion-cuenta" class="attn-download-visual" />
                                <span class="dash-t dash-card-title truncate">Historial individual</span>
                                <span class="dash-t dash-card-text attn-download-text">Cambios de una persona.</span>
                                <span class="attn-download-foot"><span>Descargar</span></span>
                            </button>
                            <button type="button" wire:click="exportChangeHistory" @disabled($historyRows->isEmpty()) class="dash-card attn-download min-w-0 focus:outline-none focus:ring-0" style="--d: 140">
                                <x-loop-video name="panel-movil" class="attn-download-visual is-mirrored" />
                                <span class="dash-t dash-card-title truncate">Historial general</span>
                                <span class="dash-t dash-card-text attn-download-text">Todos los cambios consultados.</span>
                                <span class="attn-download-foot"><span>Descargar</span></span>
                            </button>
                            <button type="button" x-bind:disabled="! owners.some((owner, index) => matches(index))" @disabled($historyRows->isEmpty())
                                    x-on:click="$wire.exportFilteredChangeHistory(owners.map((owner, index) => index).filter(index => matches(index)))"
                                    class="dash-card attn-download min-w-0 focus:outline-none focus:ring-0" style="--d: 200">
                                <x-loop-video name="compartir-archivo" class="attn-download-visual" />
                                <span class="dash-t dash-card-title truncate">Historial filtrado</span>
                                <span class="dash-t dash-card-text attn-download-text">Los cambios que muestra la tabla.</span>
                                <span class="attn-download-foot"><span>Descargar</span></span>
                            </button>
                        </div>
                    </section>

                    <section aria-label="Personas del historial" class="attn-top-people">
                        <div class="dash-head">
                            <div class="min-w-0">
                                <h2 class="dash-h2">Personas del historial</h2>
                                <p class="dash-muted">Elige a una persona para ver solo sus cambios.</p>
                            </div>
                            <div class="dash-meta">
                                <button type="button" disabled x-bind:disabled="person === null" x-on:click="person = null" class="dash-chip focus:outline-none focus:ring-0">Ver todos</button>
                            </div>
                        </div>
                        <div class="attn-people">
                            <div class="attn-people-grid">
                                @foreach ($historyPeoplePages as $pageIndex => $pagePeople)
                                    @foreach ($pagePeople as $historyPerson)
                                        <button type="button" x-show="page === {{ $pageIndex }}" wire:key="crono-history-person-{{ $historyPerson['person'] }}"
                                                x-on:click="person = person === '{{ $historyPerson['person'] }}' ? null : '{{ $historyPerson['person'] }}'"
                                                x-bind:class="person === '{{ $historyPerson['person'] }}' ? 'is-on' : ''"
                                                x-bind:aria-pressed="person === '{{ $historyPerson['person'] }}'"
                                                class="attn-person-card attn-turn focus:outline-none focus:ring-0" title="{{ $historyPerson['employee_name'] }}">
                                            @if ($historyPerson['employee_photo'] !== '')
                                                <img src="{{ $historyPerson['employee_photo'] }}" alt="" class="dash-feed-avatar attn-person-avatar" loading="lazy">
                                            @endif
                                            <span class="flex min-w-0 flex-1 flex-col gap-[20px] text-left">
                                                <span class="attn-person-current-name truncate">{{ $historyPerson['employee_name'] }}</span>
                                                <span class="attn-person-current-id">{{ $historyPerson['employee_id'] !== '' ? 'ID '.$historyPerson['employee_id'] : 'Sin ID' }}</span>
                                            </span>
                                        </button>
                                    @endforeach
                                    @for ($emptySlot = $pagePeople->count(); $emptySlot < 6; $emptySlot++)
                                        <span x-show="page === {{ $pageIndex }}" class="attn-person-card is-empty" aria-hidden="true"></span>
                                    @endfor
                                @endforeach
                                @if ($historyPeoplePages->isEmpty())
                                    @for ($emptySlot = 0; $emptySlot < 6; $emptySlot++)
                                        <span class="attn-person-card is-empty" aria-hidden="true"></span>
                                    @endfor
                                @endif
                            </div>
                            @include('livewire.time-control.admin.partials.people-pager')
                        </div>
                    </section>
                </div>

                <section aria-label="Historial de cambios" class="min-w-0" x-data="{
                    page: 0,
                    perPage: 5,
                    // Pie de la tabla: cuenta lo que dejan ver la búsqueda y los filtros (todas las páginas)
                    get totals() {
                        const list = this.matching;
                        const unique = (values) => new Set(list.map(index => values[index])).size;
                        const word = (amount, one, many) => amount + ' ' + (amount === 1 ? one : many);
                        const seconds = list.reduce((sum, index) => sum + this.deltas[index], 0);
                        const size = Math.abs(seconds);
                        const clock = [Math.floor(size / 3600), Math.floor((size % 3600) / 60), size % 60].map(part => String(part).padStart(2, '0')).join(':');

                        return [
                            word(unique(this.owners), 'persona', 'personas'),
                            word(unique(this.activities), 'actividad', 'actividades'),
                            word(list.length, 'cambio', 'cambios'),
                            (seconds < 0 ? '−' : (seconds > 0 ? '+' : '')) + clock,
                            word(unique(this.days), 'jornada', 'jornadas'),
                        ];
                    },
                    init() { ['q', 'person', 'kind'].forEach(name => this.$watch(name, () => this.page = 0)); },
                    get matching() { return this.owners.map((owner, index) => index).filter(index => this.matches(index)); },
                    get pages() { return Math.max(1, Math.ceil(this.matching.length / this.perPage)); },
                    onPage(index) { const position = this.matching.indexOf(index); return position >= this.page * this.perPage && position < (this.page + 1) * this.perPage; },
                    {{ $peoplePagerList }}
                }">
                    <div class="dash-head">
                        <div class="min-w-0">
                            <h2 class="dash-h2">Historial de cambios</h2>
                            <p class="dash-muted">Consulta los horarios corregidos; pasa el puntero sobre uno para ver el motivo y quién lo hizo.@if ($changeHistoryIsExample) Vista de ejemplo.@endif</p>
                        </div>
                        <div class="dash-meta relative" x-data="{ menu: false, labels: @js($historyFilters) }" @click.outside="menu = false" @keydown.escape="menu = false">
                            <button type="button" @click="menu = ! menu" :aria-expanded="menu" aria-haspopup="listbox" title="Filtrar los cambios" class="dash-chip inline-flex items-center gap-[10px] focus:outline-none focus:ring-0">
                                <span>Filtrar datos</span>
                                <span x-cloak x-show="kind !== 'all'" x-text="'· ' + labels[kind]"></span>
                                <svg class="h-[15px] w-[15px] transition-transform duration-200" :class="menu ? 'rotate-180' : ''" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="m6 9 6 6 6-6"/></svg>
                            </button>
                            <div x-cloak x-show="menu" class="attn-filter-menu" role="listbox" aria-label="Filtrar los cambios">
                                <span class="attn-filter-label">Mostrar</span>
                                @foreach ($historyFilters as $filterKey => $filterLabel)
                                    <button type="button" role="option" @click="kind = '{{ $filterKey }}'; menu = false" :aria-selected="kind === '{{ $filterKey }}'" class="attn-filter-option focus:outline-none focus:ring-0">{{ $filterLabel }}</button>
                                @endforeach
                            </div>
                        </div>
                    </div>

                    <div class="flex flex-col gap-[20px]">
                        @if ($historyRows->isNotEmpty())
                            <label class="relative block">
                                <span class="sr-only">Buscar en el historial</span>
                                <svg class="pointer-events-none absolute left-[20px] top-1/2 h-[15px] w-[15px] -translate-y-1/2 text-[var(--dash-muted)]" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="m21 21-4.35-4.35m2.35-5.65a8 8 0 1 1-16 0 8 8 0 0 1 16 0Z"/></svg>
                                <input type="search" x-model="q" autocomplete="off" placeholder="Buscar por persona, actividad, motivo o quién lo cambió" class="dash-field w-full pl-[50px] pr-[20px] leading-none focus:ring-0">
                            </label>
                        @endif

                        <div class="dash-card attn-results-card min-w-0 !p-0">
                            <div class="attendance-scrollbar attn-results-scroll overflow-x-auto">
                                <table class="attn-results-table attn-history-table">
                                    <colgroup>
                                        <col style="width: 23%;"><col style="width: 21%;"><col style="width: 28%;"><col style="width: 13%;"><col style="width: 15%;">
                                    </colgroup>
                                    <thead>
                                        <tr>
                                            <th scope="col">Persona</th>
                                            <th scope="col">Actividad</th>
                                            <th scope="col">Horario</th>
                                            <th scope="col">Tiempo efectivo</th>
                                            <th scope="col">Jornada</th>
                                        </tr>
                                    </thead>
                                    @forelse ($historyRows as $change)
                                        @php
                                            $scheduleChanged = $change['range_before'] !== $change['range_after'];
                                            $timeChanged = $change['duration_before'] !== $change['duration_after'];
                                        @endphp
                                        <tbody class="attn-history-card" wire:key="crono-history-{{ $loop->index }}-{{ md5($change['search'].$change['changed_at']) }}"
                                               x-data="{ {{ $rowBalloonState }} }" x-show="onPage({{ $loop->index }})" @if ($loop->index > 4) x-cloak @endif>
                                            <tr class="attendance-row" tabindex="0" @mouseenter="show($el)" @mouseleave="hide()" @focus="show($el)" @blur="hide()" @scroll.window="close()"
                                                aria-label="Cambio de {{ $change['employee_name'] }}: {{ $change['comment'] }}">
                                                <td class="attn-history-person">
                                                    <div class="flex min-w-0 items-center gap-[20px]">
                                                        @if ($change['employee_photo'] !== '')
                                                            <img src="{{ $change['employee_photo'] }}" alt="" class="dash-feed-avatar attn-person-avatar" loading="lazy">
                                                        @endif
                                                        <span class="flex min-w-0 flex-1 flex-col gap-[20px]">
                                                            <span class="attn-history-name">{{ $change['employee_name'] }}</span>
                                                            <span class="attn-history-muted">{!! $change['employee_id'] !== '' ? 'ID '.$digits($change['employee_id']) : 'Sin ID' !!}</span>
                                                        </span>
                                                    </div>
                                                    <template x-teleport="body">
                                                        <div x-show="open" x-cloak x-transition:enter="transition-opacity duration-100" x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100" @mouseenter="clearTimeout(timer)" @mouseleave="hide()" :style="style" :class="up ? 'is-up' : 'is-down'" class="attn-marks-balloon" role="tooltip">
                                                            <span class="attn-marks-balloon-muted">{{ $change['changed_long'] }}</span>
                                                            <span class="attn-balloon-comment">{{ $change['comment'] }}</span>
                                                            @foreach ($change['details'] ?? [] as $detail)
                                                                <span class="attn-balloon-comment">{{ $detail }}</span>
                                                            @endforeach
                                                            <span class="attn-balloon-comment">Modificado por: {{ $change['admin_name'] }}</span>
                                                            @if ($change['changed_time'])
                                                                <span class="attn-balloon-comment">Hora: {!! $digits($change['changed_time']) !!}</span>
                                                            @endif
                                                        </div>
                                                    </template>
                                                </td>
                                                <td>
                                                    <span class="attn-history-values">
                                                        <span class="crono-clip max-w-full">{{ $change['activity'] }}</span>
                                                        <span class="attn-history-muted crono-clip max-w-full">{{ $change['customer'] }}</span>
                                                    </span>
                                                </td>
                                                <td data-balloon-anchor>
                                                    <span class="attn-history-values">
                                                        <span aria-label="Horario nuevo">{!! $digits($change['range_after']) !!}</span>
                                                        @if ($scheduleChanged)
                                                            <span class="attn-history-old" aria-label="Horario anterior">{!! $digits($change['range_before']) !!}</span>
                                                        @endif
                                                    </span>
                                                </td>
                                                <td>
                                                    <span class="attn-history-values">
                                                        <span aria-label="Después">{!! $digits($change['duration_after']) !!}</span>
                                                        @if ($timeChanged)
                                                            <span class="attn-history-old" aria-label="Antes">{!! $digits($change['duration_before']) !!}</span>
                                                        @endif
                                                    </span>
                                                </td>
                                                <td>{!! $digits($change['date']) !!}</td>
                                            </tr>
                                        </tbody>
                                    @empty
                                        <tbody><tr><td colspan="5" class="attn-results-empty">Aún no hay cambios registrados. Las correcciones de horario aparecerán aquí.</td></tr></tbody>
                                    @endforelse
                                    @if ($historyRows->isNotEmpty())
                                        <tbody x-cloak x-show="! owners.some((owner, index) => matches(index))">
                                            <tr><td colspan="5" class="attn-results-empty">Ningún cambio coincide con la búsqueda.</td></tr>
                                        </tbody>
                                        <tfoot class="attn-history-totals" x-cloak x-show="matching.length > 0">
                                            <tr>
                                                <template x-for="(total, column) in totals" :key="column">
                                                    <td class="tabular-nums" :title="column === 3 ? 'Tiempo que sumaron o quitaron estos cambios' : null" x-html="total.replace(/[0-9]/g, digit => '<span class=attn-dg>' + digit + '</span>')"></td>
                                                </template>
                                            </tr>
                                        </tfoot>
                                    @endif
                                </table>
                            </div>
                        </div>

                        @include('livewire.time-control.admin.partials.people-pager', ['pagerLabel' => 'Páginas de cambios'])
                    </div>
                </section>
            </div>
        @endif
    </div>

    {{-- Panel de una persona (como la ficha del Organigrama): editar, agregar o eliminar sus actividades. Se abre al tocar
         su recuadro en «Preparar informe» o una actividad en «Ver resultados». --}}
    @if ($panelPerson)
        @php
            $canCorrectPanel = auth()->user()->can('correct-time-tracking');
            $panelTabs = ['edit' => 'Editar'] + ($canCorrectPanel ? ['add' => 'Agregar', 'delete' => 'Eliminar'] + ($panelLive ? ['pause' => 'Pausar'] : []) : []);
            $panelPeriod = \Carbon\Carbon::parse($from)->format('d/m/Y').' al '.\Carbon\Carbon::parse($to)->format('d/m/Y');
            // El formulario de edición se conserva mientras se visitan las otras pestañas; solo se pinta en «Editar»
            $editingForm = $showActivityEditModal && $panelTab === 'edit';
            $panelForm = $editingForm ? 'saveActivityTimes' : (['add' => 'addActivity', 'delete' => 'deleteActivities', 'pause' => $panelLive ? 'pauseRunningActivity' : null][$panelTab] ?? null);
            $panelSubmit = ['saveActivityTimes' => 'Guardar', 'addActivity' => 'Agregar', 'deleteActivities' => 'Eliminar', 'pauseRunningActivity' => 'Pausar'];
            // Si el panel se abrió con una actividad ya elegida, «Volver» no aplica
            $panelBack = $editingForm && ! $panelEntryId;
            // Los errores se muestran junto al botón: el campo puede haber quedado fuera de la vista
            $panelErrors = collect($errors->getMessages())->flatten()->unique();
        @endphp
        @teleport('body')
            <div wire:key="crono-person-panel-{{ $panelPerson['id'] }}" class="crono-drawer fixed inset-0 z-[199000] flex items-stretch justify-end bg-black/25" role="dialog" aria-modal="true" aria-labelledby="crono-person-title"
                 x-data="{ outside: false, floating() { return [...document.querySelectorAll('[data-panel-select-list], [data-app-time], .app-date-panel')].some(list => getComputedStyle(list).display !== 'none'); } }"
                 @pointerdown.window.capture="outside = $event.target === $el && ! floating()" @click="if (outside && $event.target === $el) $wire.closePersonPanel(); outside = false"
                 wire:keydown.escape.window="closePersonPanel">
                <div id="crono-person-modal" data-panel class="flex h-full flex-col">
                    <header class="crono-head">
                        <img src="{{ $panelPerson['avatar'] ?? '' }}" alt="" class="crono-avatar">
                        <div class="flex min-w-0 flex-1 flex-col gap-[18px]">
                            <h2 id="crono-person-title">{{ $panelPerson['name'] }}</h2>
                            <p class="crono-muted">{{ filled($panelPerson['employee_id'] ?? null) ? 'ID '.$panelPerson['employee_id'].' · ' : '' }}{{ $panelPerson['position_name'] }}</p>
                        </div>
                        <button type="button" wire:click="closePersonPanel" aria-label="Cerrar" class="crono-close focus:outline-none focus:ring-0">&times;</button>
                    </header>

                    <nav class="crono-tabs" aria-label="Secciones del panel">
                        @foreach ($panelTabs as $tabKey => $tabLabel)
                            <button type="button" wire:click="showPanelTab('{{ $tabKey }}')" wire:key="crono-panel-tab-{{ $tabKey }}" @if ($panelTab === $tabKey) aria-current="page" @endif
                                    class="crono-tab {{ $panelTab === $tabKey ? 'is-on' : '' }} focus:outline-none focus:ring-0">{{ $tabLabel }}</button>
                        @endforeach
                    </nav>

                    <form wire:submit="submitPanel" novalidate class="crono-sheet {{ $panelTab === 'edit' ? 'is-first' : '' }}">
                        <div class="relative flex min-h-0 flex-1 flex-col" wire:key="crono-panel-body-{{ $panelTab }}-{{ $editingForm ? $editingActivityId : 'list' }}">
                        <div class="crono-body" data-arrow-scroll data-even-cut>
                            @if ($editingForm)
                                <h3>Editar actividad</h3>
                                <p class="crono-muted">{{ $editingRunning ? 'Sigue en curso: el fin del intervalo abierto se pone con «Pausar».' : 'La duración se vuelve a calcular al guardar.' }}</p>
                                <div class="crono-field">
                                    <label for="crono-edit-customer">Cliente</label>
                                    <x-panel-select id="crono-edit-customer" marked :rows="4" label="Cliente" property="editCustomerId" :options="$panelCustomers" searchable floating placeholder="Busca el cliente" />
                                </div>
                                <div class="crono-field">
                                    <label for="crono-edit-activity">Actividad</label>
                                    <x-panel-select id="crono-edit-activity" marked :rows="4" label="Actividad" property="editSubServiceId" :options="$panelActivities" searchable floating placeholder="Busca la actividad" />
                                </div>
                                <div class="crono-field">
                                    <label for="crono-edit-date">Fecha</label>
                                    <x-date-picker input-id="crono-edit-date" model="editDate" min="2020-01-01" :max="now(config('time-control.timezone'))->format('Y-m-d')" placeholder="Elige la fecha" />
                                </div>
                                @php
                                    $latest = array_key_last($activityIntervals);
                                    // Un error en un intervalo anterior los muestra todos: nada falla fuera de la vista
                                    $hiddenError = collect($errors->keys())->contains(fn ($key) => preg_match('/^activityIntervals\.(\d+)\./', $key, $found) === 1 && (int) $found[1] !== $latest);
                                    $everyInterval = $showAllIntervals || $hiddenError;
                                @endphp
                                @if (count($activityIntervals) > 1 && ! $hiddenError)
                                    <button type="button" wire:key="crono-intervals-toggle-edit" wire:click="$toggle('showAllIntervals')" wire:loading.attr="disabled" class="crono-btn focus:outline-none focus:ring-0">
                                        {{ $everyInterval ? 'Ver solo el más reciente' : (count($activityIntervals) === 2 ? 'Ver el intervalo anterior' : 'Ver los '.(count($activityIntervals) - 1).' intervalos anteriores') }}
                                    </button>
                                @endif
                                @foreach ($activityIntervals as $index => $interval)
                                    @continue(! $everyInterval && $index !== $latest)
                                    @php $suffix = count($activityIntervals) > 1 ? ' '.($index + 1) : ''; @endphp
                                    <div class="crono-interval" wire:key="crono-interval-{{ $editingActivityId }}-{{ $interval['key'] }}-{{ $index }}">
                                        <div class="crono-field">
                                            <label for="activity-start-{{ $index }}">Inicio{{ $suffix }}{{ ($interval['day'] ?? '') !== '' ? ' · '.$interval['day'] : '' }}</label>
                                            <x-time-field input-id="activity-start-{{ $index }}" model="activityIntervals.{{ $index }}.start" label="Hora de inicio" />
                                        </div>
                                        <div class="crono-field">
                                            <label for="activity-end-{{ $index }}">Fin{{ $suffix }}</label>
                                            @if ($interval['open'])
                                                <input id="activity-end-{{ $index }}" type="text" value="En curso" disabled>
                                            @else
                                                <x-time-field input-id="activity-end-{{ $index }}" model="activityIntervals.{{ $index }}.end" label="Hora de fin" />
                                            @endif
                                        </div>
                                        <button type="button" wire:click="removeActivityInterval({{ $index }})" class="crono-interval-remove focus:outline-none focus:ring-0"
                                                @disabled($interval['open'] || count($activityIntervals) < 2)
                                                aria-label="Quitar el intervalo {{ $index + 1 }}" title="{{ $interval['open'] ? 'El intervalo en curso se cierra con «Pausar»' : (count($activityIntervals) < 2 ? 'La actividad necesita al menos un intervalo' : 'Quitar este intervalo') }}">
                                            <x-hugeicons-delete-02 class="h-[15px] w-[15px]" aria-hidden="true" />
                                        </button>
                                    </div>
                                @endforeach
                                <button type="button" wire:click="addActivityInterval" wire:loading.attr="disabled" wire:target="addActivityInterval" class="crono-interval-add focus:outline-none focus:ring-0">
                                    <x-hugeicons-add-01 class="h-[15px] w-[15px]" aria-hidden="true" /> Agregar intervalo
                                </button>
                                <div class="crono-field">
                                    <label for="activity-correction-comment">Motivo de la corrección</label>
                                    <textarea id="activity-correction-comment" wire:model="activityCorrectionComment" rows="4" maxlength="500" placeholder="Describe por qué es necesario corregir el horario..."></textarea>
                                    <p class="crono-muted">Queda guardado en el historial de cambios.</p>
                                </div>
                            @elseif ($panelTab === 'add')
                                <h3>Nueva actividad</h3>
                                <div class="crono-field">
                                    <label for="crono-add-date">Fecha</label>
                                    <x-date-picker input-id="crono-add-date" model="addDate" min="2020-01-01" :max="now(config('time-control.timezone'))->format('Y-m-d')" placeholder="Elige la fecha" />
                                </div>
                                <div class="crono-field">
                                    <label for="crono-add-customer">Cliente</label>
                                    <x-panel-select id="crono-add-customer" marked :rows="4" label="Cliente" property="addCustomerId" :options="$panelCustomers" searchable floating placeholder="Busca el cliente" />
                                </div>
                                <div class="crono-field">
                                    <label for="crono-add-activity">Actividad</label>
                                    <x-panel-select id="crono-add-activity" marked :rows="4" label="Actividad" property="addSubServiceId" :options="$panelActivities" searchable floating placeholder="Busca la actividad" />
                                </div>
                                @foreach ($addIntervals as $index => $interval)
                                    @php $suffix = count($addIntervals) > 1 ? ' '.($index + 1) : ''; @endphp
                                    <div class="crono-interval" wire:key="crono-add-interval-{{ $interval['key'] }}-{{ $index }}">
                                        <div class="crono-field">
                                            <label for="crono-add-start-{{ $index }}">Inicio{{ $suffix }}</label>
                                            <x-time-field input-id="crono-add-start-{{ $index }}" model="addIntervals.{{ $index }}.start" label="Hora de inicio" />
                                        </div>
                                        <div class="crono-field">
                                            <label for="crono-add-end-{{ $index }}">Fin{{ $suffix }}</label>
                                            <x-time-field input-id="crono-add-end-{{ $index }}" model="addIntervals.{{ $index }}.end" label="Hora de fin" />
                                        </div>
                                        <button type="button" wire:click="removeNewInterval({{ $index }})" class="crono-interval-remove focus:outline-none focus:ring-0"
                                                @disabled(count($addIntervals) < 2) aria-label="Quitar el intervalo {{ $index + 1 }}" title="{{ count($addIntervals) < 2 ? 'La actividad necesita al menos un intervalo' : 'Quitar este intervalo' }}">
                                            <x-hugeicons-delete-02 class="h-[15px] w-[15px]" aria-hidden="true" />
                                        </button>
                                    </div>
                                @endforeach
                                <button type="button" wire:click="addNewInterval" wire:loading.attr="disabled" wire:target="addNewInterval" class="crono-interval-add focus:outline-none focus:ring-0">
                                    <x-hugeicons-add-01 class="h-[15px] w-[15px]" aria-hidden="true" /> Agregar intervalo
                                </button>
                                <div class="crono-field">
                                    <label for="crono-add-reason">Motivo</label>
                                    <textarea id="crono-add-reason" wire:model="addReason" rows="4" maxlength="500" placeholder="Describe por qué se agrega esta actividad..."></textarea>
                                    <p class="crono-muted">Queda guardado en el historial de cambios.</p>
                                </div>
                            @else
                                @php
                                    // «Eliminar» y «Pausar» con una actividad elegida: sus datos, con los mismos campos que «Editar»
                                    $chosen = $panelEntryId && in_array($panelTab, ['delete', 'pause'], true) ? ($panelDays[0]['rows'][0] ?? null) : null;
                                @endphp
                                @if ($chosen)
                                    <h3>{{ $panelTab === 'delete' ? 'Eliminar actividad' : 'Pausar actividad' }}</h3>
                                    <p class="crono-muted">{{ $panelTab === 'delete' ? 'Vas a eliminar solo esta actividad.' : 'Detén el cronómetro de esta actividad.' }}</p>
                                    @foreach (['customer' => 'Cliente', 'activity' => 'Actividad', 'date' => 'Fecha'] as $field => $fieldLabel)
                                        <div class="crono-field" wire:key="crono-chosen-{{ $panelTab }}-{{ $field }}">
                                            <label for="crono-chosen-{{ $field }}">{{ $fieldLabel }}</label>
                                            <input id="crono-chosen-{{ $field }}" type="text" value="{{ $chosen[$field] }}" title="{{ $chosen[$field] }}" class="truncate" disabled>
                                        </div>
                                    @endforeach
                                    @if (count($chosen['intervals']) > 1)
                                        <button type="button" wire:key="crono-intervals-toggle-{{ $panelTab }}" wire:click="$toggle('showAllIntervals')" wire:loading.attr="disabled" class="crono-btn focus:outline-none focus:ring-0">
                                            {{ $showAllIntervals ? 'Ver solo el más reciente' : (count($chosen['intervals']) === 2 ? 'Ver el intervalo anterior' : 'Ver los '.(count($chosen['intervals']) - 1).' intervalos anteriores') }}
                                        </button>
                                    @endif
                                    @foreach ($chosen['intervals'] as $index => $interval)
                                        @continue(! $showAllIntervals && $index !== array_key_last($chosen['intervals']))
                                        @php $suffix = count($chosen['intervals']) > 1 ? ' '.($index + 1) : ''; @endphp
                                        <div class="crono-interval is-readonly" wire:key="crono-chosen-{{ $panelTab }}-interval-{{ $index }}">
                                            <div class="crono-field">
                                                <label for="crono-chosen-start-{{ $index }}">Inicio{{ $suffix }}{{ $interval['day'] !== '' ? ' · '.$interval['day'] : '' }}</label>
                                                <input id="crono-chosen-start-{{ $index }}" type="text" value="{{ $interval['start'] }}" class="tabular-nums" disabled>
                                            </div>
                                            <div class="crono-field">
                                                <label for="crono-chosen-end-{{ $index }}">Fin{{ $suffix }}</label>
                                                <input id="crono-chosen-end-{{ $index }}" type="text" value="{{ $interval['end'] }}" class="tabular-nums" disabled>
                                            </div>
                                        </div>
                                    @endforeach
                                @else
                                    @if ($panelEntryId)
                                        <p class="crono-muted">{{ ['delete' => 'Vas a eliminar solo esta actividad.', 'pause' => 'Detén el cronómetro de esta actividad.'][$panelTab] ?? 'Actividad elegida.' }}</p>
                                    @else
                                        <p class="crono-muted">{{ $panelTab === 'delete' ? 'Marca las actividades que quieres eliminar,' : 'Actividades' }} del {{ $panelPeriod }}.</p>
                                    @endif
                                    @forelse ($panelDays as $day)
                                        <div class="flex flex-col gap-[20px]" wire:key="crono-panel-{{ $panelTab }}-day-{{ $day['day'] }}">
                                            <div class="flex items-center justify-between gap-[20px]">
                                                <h3>{{ $day['label'] }}</h3>
                                                @unless ($panelEntryId)
                                                    <span class="crono-muted tabular-nums">{{ $day['total'] }}</span>
                                                @endunless
                                            </div>
                                            @foreach ($day['rows'] as $row)
                                                @if ($panelTab === 'delete')
                                                    <label class="crono-box" wire:key="crono-panel-delete-{{ $row['id'] }}">
                                                        <span class="min-w-0 flex-1">
                                                            <span class="crono-title">{{ $row['activity'] }}</span>
                                                            <span class="crono-muted crono-line">{{ $row['customer'] }}</span>
                                                            <span class="crono-muted crono-line tabular-nums">{{ $row['range'] }} · {{ $row['duration'] }}</span>
                                                        </span>
                                                        <input type="checkbox" wire:model="deleteActivityIds" value="{{ $row['id'] }}">
                                                    </label>
                                                @else
                                                    <div class="crono-box" wire:key="crono-panel-entry-{{ $row['id'] }}">
                                                        <span class="min-w-0 flex-1">
                                                            <span class="crono-title">{{ $row['activity'] }}</span>
                                                            <span class="crono-muted crono-line">{{ $row['customer'] }}</span>
                                                            <span class="crono-muted crono-line tabular-nums">{{ $row['range'] }} · {{ $row['duration'] }}</span>
                                                        </span>
                                                        @if ($canCorrectPanel && $panelTab === 'edit')
                                                            <button type="button" wire:click="openActivityEditModal({{ $row['id'] }})" wire:loading.attr="disabled" wire:target="openActivityEditModal({{ $row['id'] }})"
                                                                    class="crono-btn focus:outline-none focus:ring-0" title="Editar la actividad">Editar</button>
                                                        @endif
                                                    </div>
                                                @endif
                                            @endforeach
                                        </div>
                                    @empty
                                        <div class="crono-box flex-col text-center">
                                            <h3>Sin actividades en este periodo</h3>
                                            <p class="crono-muted">Cambia las fechas en «Periodo» o agrega una actividad.</p>
                                        </div>
                                    @endforelse
                                @endif
                                @if ($panelTab === 'pause' && $panelLive)
                                    <div class="crono-field">
                                        <label for="crono-pause-time">Hora en que se detuvo</label>
                                        <x-time-field input-id="crono-pause-time" model="pauseTime" label="Hora en que se detuvo" />
                                        <p class="crono-muted">Si olvidó apagarlo, escribe la hora real en que terminó.</p>
                                    </div>
                                    <div class="crono-field">
                                        <label for="crono-pause-reason">Motivo</label>
                                        <textarea id="crono-pause-reason" wire:model="pauseReason" rows="4" maxlength="500" placeholder="Describe por qué se pausa..."></textarea>
                                        <p class="crono-muted">Queda guardado en el historial de cambios.</p>
                                    </div>
                                @endif
                                @if ($panelEntryId && $panelEntryId > 0)
                                    <button type="button" wire:click="showAllActivities" class="crono-btn self-start focus:outline-none focus:ring-0">Ver todas las actividades</button>
                                @endif
                                @if ($panelTab === 'delete' && $panelDays !== [])
                                    <div class="crono-field">
                                        <label for="crono-delete-reason">Motivo de la eliminación</label>
                                        <textarea id="crono-delete-reason" wire:model="deleteReason" rows="4" maxlength="500" placeholder="Describe por qué se eliminan..."></textarea>
                                        <p class="crono-muted">{{ $panelLive ? 'El cronómetro se detiene. ' : '' }}Dejan de contar en los informes y quedan en el historial de cambios.</p>
                                    </div>
                                @endif
                            @endif
                        </div>
                            <x-scroll-arrows />
                        </div>

                        @if ($panelErrors->isNotEmpty())
                            <div class="flex shrink-0 flex-col gap-[20px] px-[20px] pt-[20px]" role="alert">
                                @foreach ($panelErrors as $message)
                                    <p class="crono-error">{{ $message }}</p>
                                @endforeach
                            </div>
                        @endif

                        <footer class="crono-foot">
                            <button type="button" wire:click="{{ $panelBack ? 'closeActivityEditModal' : 'closePersonPanel' }}" class="crono-btn focus:outline-none focus:ring-0">{{ $panelBack ? 'Volver' : ($panelForm ? 'Cancelar' : 'Cerrar') }}</button>
                            @if ($panelForm)
                                <button type="submit" wire:key="crono-panel-submit-{{ $panelForm }}" wire:loading.attr="disabled" wire:target="submitPanel"
                                        @disabled($panelForm === 'deleteActivities' && $panelDays === [])
                                        class="crono-btn {{ $panelForm === 'deleteActivities' ? 'is-danger' : 'is-primary' }} focus:outline-none focus:ring-0">
                                    <svg wire:loading wire:target="submitPanel" class="h-[15px] w-[15px] animate-spin" fill="none" viewBox="0 0 24 24" aria-hidden="true"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/><path class="opacity-90" fill="currentColor" d="M4 12a8 8 0 0 1 8-8v4a4 4 0 0 0-4 4H4Z"/></svg>
                                    {{ $panelSubmit[$panelForm] }}
                                </button>
                            @endif
                        </footer>
                    </form>
                </div>
            </div>
        @endteleport
    @endif
</div>
