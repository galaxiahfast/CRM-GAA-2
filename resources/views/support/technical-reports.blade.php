<x-app-layout>
    {{-- Reportes de soporte con el diseño de administración de Cronómetro, Reloj Checador y Respaldos de SUA: título de
         30px, secciones como etiquetas (chips) de 50px, títulos de 18px con descripción gris, tarjetas con borde gris de 1px
         y esquinas de 18px, tablas solo blancas (o negras) y 20px entre todo; 50px entre bloques. Solo cambia la
         presentación; la lógica vive en App\Http\Controllers\TechnicalSupportReportController. --}}
    <x-panel-styles />
    @include('livewire.time-control.admin.partials.dash-styles')

    <style>
        [data-panel] { --support-hover: var(--panel-subtle); }
        html.module-dark-theme [data-panel] { --support-hover: var(--panel-hover); }

        /* Respuesta al pasar el cursor, al seleccionar y al deshabilitar */
        .support-report-page :is(button:not(:disabled), label, summary, [role="tab"]),
        [data-support-modal] :is(button:not(:disabled), label),
        [data-support-dropdown] :is(button:not(:disabled), label) { cursor: pointer; }
        .support-report-page :is(button, input):disabled,
        [data-support-modal] :is(button, input):disabled,
        [data-support-dropdown] :is(button, input):disabled { cursor: not-allowed; }
        .support-report-page :is(.panel-button, .panel-button-secondary):disabled,
        [data-support-modal] :is(.panel-button, .panel-button-secondary):disabled { opacity: .4; }

        /* Botón principal: en tema oscuro usa el azul de marca en lugar de blanco */
        html.module-dark-theme .support-report-page .panel-button,
        html.module-dark-theme [data-support-modal] .panel-button { background-color: #1A3A6B; color: #ffffff; }
        html.module-dark-theme .support-report-page .panel-button:hover:not(:disabled),
        html.module-dark-theme [data-support-modal] .panel-button:hover:not(:disabled) { background-color: #234b88; }

        /* Acción principal del reporte: el verde de Gestión de Respaldos. */
        .support-report-page .support-report-primary { background-color: #15803d; color: #ffffff; transition: background-color 150ms ease; }
        .support-report-page .support-report-primary:hover:not(:disabled) { background-color: #166534; }
        .support-report-page .support-report-primary:disabled { opacity: .4; }
        .support-report-page .support-report-header-action > button { color: #15803d; }
        html.module-dark-theme .support-report-page .support-report-header-action > button { color: #4ade80; }

        /* Pestañas (enlaces): la activa toma el color de acento */
        .support-report-page .panel-tab[aria-current="page"] { color: var(--panel-accent); }

        /* Opciones deshabilitadas de las listas: sin resaltado al pasar el cursor */
        html [data-support-dropdown] .panel-option:disabled:hover { background-color: var(--panel-surface); }

        /* Botones de icono de eliminar: toman el rojo del panel al pasar el cursor */
        .panel-icon-button.support-icon-danger:hover { color: var(--panel-danger); }

        /* Campos que abren una lista: respuesta al pasar el cursor */
        .support-trigger { transition: background-color 150ms ease; }
        .support-trigger:hover:not(:disabled) { background-color: var(--support-hover); }

        /* Casillas */
        [data-panel] input[type="checkbox"].support-checkbox {
            appearance: auto;
            -webkit-appearance: checkbox;
            height: 16px;
            width: 16px;
            flex-shrink: 0;
            accent-color: var(--panel-accent);
            background-image: none;
        }
        [data-panel] input[type="checkbox"].support-checkbox:focus,
        [data-panel] input[type="checkbox"].support-checkbox:focus-visible { outline: none; box-shadow: none; }

        /* Casilla dibujada de la lista de personas */
        .support-check {
            border-color: var(--panel-border);
            background-color: var(--panel-surface);
            color: transparent;
        }
        .support-check-on {
            border-color: var(--panel-accent);
            background-color: var(--panel-accent);
            color: #ffffff;
        }
        html.module-dark-theme [data-panel] .support-check-on { color: #09090b; }

        /* Filas de las tablas: resaltado al pasar el cursor y al estar seleccionadas */
        .support-row { transition: background-color 150ms ease; }
        .support-row:not(.is-selected):hover { background-color: var(--support-hover); }
        .support-row.is-selected { background-color: color-mix(in srgb, var(--panel-accent) 8%, transparent); }
        .support-row.is-selected:hover { background-color: color-mix(in srgb, var(--panel-accent) 14%, transparent); }

        /* Fechas de la columna izquierda, como en Gestión de Respaldos. */
        .support-date { transition: background-color 150ms ease; }
        .support-date:not(.is-selected):hover { background-color: var(--support-hover); }
        .support-date.is-selected { background-color: var(--panel-header); color: var(--panel-accent); }

        /* Indicador de scroll de la lista de fechas: gris, fino y separado del borde para no parecer una marca de selección */
        .support-date-scroll .panel-scroll-thumb {
            right: 3px;
            width: 2px;
            background: color-mix(in srgb, var(--panel-muted) 65%, transparent);
        }

        /* Las listas llenan la tarjeta: la última línea queda bajo el borde de la tarjeta (sin doble línea) */
        .support-flush { margin-bottom: -1px; }

        /* Cantidad sin flechas */
        .support-quantity-input { appearance: textfield; -moz-appearance: textfield; text-align: center; }
        .support-quantity-input::-webkit-inner-spin-button,
        .support-quantity-input::-webkit-outer-spin-button { margin: 0; appearance: none; -webkit-appearance: none; }

        /* Tabla de servicios.
           Celular: casilla a la izquierda y, a su derecha, servicio, personas y cantidad apilados.
           Tablet: casilla, servicio y cantidad en una línea y las personas debajo.
           Escritorio: cuatro columnas. */
        .support-service-grid {
            display: grid;
            grid-template-columns: 60px minmax(0, 1fr);
        }
        .support-service-grid > * { min-width: 0; }
        .support-service-grid > .support-check-cell { grid-column: 1; grid-row: 1 / span 3; border-right: 1px solid var(--panel-border); }
        .support-service-grid > .support-name-cell { grid-column: 2; grid-row: 1; }
        .support-service-grid > .support-people-cell { grid-column: 2; grid-row: 2; border-top: 1px solid var(--panel-border); }
        .support-service-grid > .support-qty-cell { grid-column: 2; grid-row: 3; border-top: 1px solid var(--panel-border); }
        .support-service-head { display: none; }

        @media (min-width: 640px) {
            .support-service-grid { grid-template-columns: 60px minmax(0, 1fr) 150px; }
            .support-service-row { min-height: 85px; }
            .support-service-grid > .support-check-cell { grid-column: auto; grid-row: auto; }
            .support-service-grid > .support-name-cell { grid-column: auto; grid-row: auto; border-right: 1px solid var(--panel-border); }
            .support-service-grid > .support-people-cell { grid-column: 1 / -1; grid-row: auto; order: 5; }
            .support-service-grid > .support-qty-cell { grid-column: auto; grid-row: auto; border-top: 0; justify-content: center; }
            .support-service-head { display: grid; }
            .support-service-head > .support-head-check,
            .support-service-head > .support-head-name { border-right: 1px solid var(--panel-border); }
            .support-service-head > .support-head-people { display: none; }
        }

        @media (min-width: 900px) {
            .support-service-grid { grid-template-columns: 60px minmax(0, 1fr) minmax(0, 1fr) 150px; }
            .support-service-grid > .support-people-cell { grid-column: auto; order: 0; border-top: 0; border-right: 1px solid var(--panel-border); }
            .support-service-head > .support-head-people { display: block; border-right: 1px solid var(--panel-border); }
        }


        .support-versions-grid { display: grid; gap: 20px; }
        @media (min-width: 900px) {
            .support-versions-grid { grid-template-columns: 300px minmax(0, 1fr); }
        }

        /* ===== Diseño de administración (Cronómetro, Reloj Checador, Respaldos de SUA) ===== */
        [data-support-reports] a.dash-chip:hover:not(.is-on) { background: var(--panel-hover); }
        /* En celular, «Anterior» y «Siguiente» pasan a flechas para que el paginador quepa completo */
        @media (max-width: 479px) { [data-support-reports] .attn-page-word { display: none; } [data-support-reports] .attn-page-arrow { display: inline; } }
        [data-support-reports] .dash-meta .dash-primary { width: auto; }
        [data-support-reports] .dash-primary:disabled { opacity: .4; cursor: not-allowed; }
        [data-support-reports] .support-head { display: flex; flex-wrap: wrap; align-items: flex-end; justify-content: space-between; gap: 20px; margin-bottom: 20px; }
        [data-support-reports] .support-head > .dash-meta { margin-top: 0; }
        [data-support-reports] .support-head-count { color: var(--dash-muted); font-weight: 400; }
        [data-support-reports] .support-chip-count { white-space: nowrap; }
        /* Tablas y listas solo blancas (o negras en el tema oscuro): sin gris en los encabezados y sin texto azul */
        [data-support-reports] .dash-card :is(.panel-header, .panel-surface) { background: transparent; }
        [data-support-reports] .dash-card .panel-accent { color: var(--panel-text); }
        [data-support-reports] .dash-card .support-head-row { color: var(--dash-muted); }
        /* Sin líneas verticales entre columnas (como las tablas de Respaldos de SUA): solo las horizontales entre filas */
        [data-support-reports] .dash-card :is(.support-service-grid, .support-service-head, .support-head-row, article) > * { border-right-width: 0 !important; }
        [data-support-reports] .support-row:not(.is-selected):hover,
        [data-support-reports] .support-row.is-selected,
        [data-support-reports] .support-row.is-selected:hover,
        [data-support-reports] .support-date:not(.is-selected):hover { background-color: var(--panel-hover); }
        [data-support-reports] .support-date.is-selected { background-color: var(--panel-hover); color: var(--panel-text); }
        [data-support-reports] .support-muted { color: var(--dash-muted); }
        /* Campos con la forma de los de administración: 47px de alto y esquinas de 18px; al enfocar cambia el fondo, no el borde */
        [data-support-reports] :is(.panel-field, .support-trigger):not(textarea) { height: 47px; border-radius: 18px; }
        [data-support-reports] textarea.panel-field { border-radius: 18px; }
        [data-support-reports] .panel-field:focus { background-color: var(--panel-hover); }
        [data-support-reports] input[type="checkbox"].support-checkbox { accent-color: var(--panel-text); }
        [data-support-reports] .support-search-icon { color: var(--dash-muted); }
        /* Recuadros de servicios (como los de personas de Reloj Checador): título en dos renglones y descripción en dos */
        [data-support-reports] .support-service-tiles { grid-template-columns: repeat(auto-fill, minmax(min(260px, 100%), 1fr)); }
        [data-support-reports] .support-service-tile { align-items: flex-start; }
        [data-support-reports] .support-service-tile .attn-pick-check { margin-top: -10px; }
        [data-support-reports] :is(.support-tile-title, .support-tile-text) { display: -webkit-box; overflow: hidden; -webkit-box-orient: vertical; -webkit-line-clamp: 2; white-space: normal; text-box: none; line-height: 22px; }
        [data-support-reports] .support-tile-text { margin-top: 10px; }
        [data-support-reports] .support-service-tile.is-disabled { opacity: .45; cursor: not-allowed; }
        [data-support-reports] .support-picked + .support-picked { border-top: 1px solid var(--panel-border); padding-top: 20px; }
        [data-support-reports] .support-picked-title { color: var(--panel-text); line-height: 20px; }
        [data-support-reports] .support-quantity-input { flex: none; width: 70px !important; padding-left: 10px !important; padding-right: 10px !important; }
        [data-support-reports] .attn-tile-value[title] { white-space: nowrap; }
        /* Tablas dentro de su tarjeta: altura natural, sin desplazamiento interno */
        [data-support-reports] .support-table-rows > article:last-child { border-bottom-width: 0; }
        /* Historial: los reportes de un mismo día comparten fondo; al cambiar de día alterna entre blanco y un gris muy suave */
        [data-support-reports] :is(.support-row, .support-move).is-alt-day { background-color: color-mix(in srgb, var(--panel-text) 3.5%, transparent); }
        [data-support-reports] .support-row:not(.is-selected):hover { background-color: color-mix(in srgb, var(--panel-text) 6%, transparent); }
        [data-support-reports] .support-row:is(.is-selected, .is-selected:hover) { background-color: color-mix(in srgb, var(--panel-text) 10%, transparent); }
        /* Todas las filas miden lo mismo (tres líneas con 20px arriba y abajo), tengan o no «Personas o equipos» */
        @media (min-width: 900px) { [data-support-reports] .support-row { height: 108px; } [data-support-reports] .support-move { height: 81px; } }
        @media (min-width: 900px) { [data-support-reports] .support-moves-grid { grid-template-columns: repeat(4, minmax(0, 1fr)); } }
        [data-support-reports] .support-topic-menu { left: 0; right: auto; width: max(100%, 300px); max-width: calc(100vw - 40px); }
        /* Indicador de desplazamiento separado del borde de la tarjeta */
        [data-support-reports] .dash-card .panel-scroll-thumb { right: 5px; }
    </style>

    <div
        data-panel
        data-attendance-admin
        data-support-reports
        class="support-report-page relative isolate min-h-[calc(var(--app-dvh)-123px)] w-full min-w-0 overflow-hidden text-[15px]"
        x-data="{
            viewScale: 100,
            isFullscreen: false,
            isCompact: window.innerWidth / window.appAutoScale() < 1024,
            scaledHeight: null,
            listFit: null,
            observer: null,
            get effScale() {
                return this.isCompact ? 100 : this.viewScale;
            },
            init() {
                try {
                    const saved = Number(null);
                    if (saved >= 70 && saved <= 100) this.viewScale = saved;
                } catch (error) {}
                this.$nextTick(() => {
                    this.observer = new ResizeObserver(() => this.refresh());
                    this.observer.observe(this.$refs.scaled);
                    this.refresh();
                });
            },
            destroy() {
                this.observer?.disconnect();
            },
            refresh() {
                this.fitList();
                this.syncHeight();
            },
            syncHeight() {
                if (this.$refs.scaled) this.scaledHeight = Math.ceil(this.$refs.scaled.offsetHeight * (this.viewScale / 100));
            },
            fitList() {
                // Generar reporte, Historial y Movimientos: la tarjeta llena la pantalla (con el mismo espacio abajo que arriba)
                // y sus listas se desplazan por dentro, así las tres tienen siempre la misma altura.
                const el = this.$root.querySelector('[data-fit-card]');
                if (!el || this.isCompact) { this.listFit = null; return; }
                const k = this.viewScale / 100;
                const rootTop = document.fullscreenElement === this.$root ? 0 : this.$root.getBoundingClientRect().top + window.scrollY;
                const offset = el.getBoundingClientRect().top - this.$root.getBoundingClientRect().top;
                const bottom = parseFloat(getComputedStyle(this.$refs.scaled.querySelector('main')).paddingBottom) || 0;
                const room = window.innerHeight - rootTop - offset - bottom * k;
                const fit = Math.max(Number(el.dataset.fitMin) || 520, Math.floor(room / k) - 1);
                if (fit !== this.listFit) this.listFit = fit;
            },
            setScale(value) {
                this.viewScale = Math.min(100, Math.max(70, Number(value) || 100));
                try { localStorage.setItem('support-reports-view-scale', String(this.viewScale)); } catch (error) {}
                this.$nextTick(() => this.refresh());
            },
            async toggleFullscreen(container) {
                if (document.fullscreenElement === container) return document.exitFullscreen();
                if (document.fullscreenElement) await document.exitFullscreen();
                await container.requestFullscreen();
            }
        }"
        @fullscreenchange.window="isFullscreen = document.fullscreenElement === $root; $nextTick(() => refresh())"
        @resize.window.debounce.150ms="isCompact = window.innerWidth / window.appAutoScale() < 1024; refresh()"
    >
        <div class="w-full" :style="(!isCompact && scaledHeight) ? 'height:' + scaledHeight + 'px' : null">
            <div x-ref="scaled" class="origin-top-left" :style="isCompact ? 'width:100%;transform:none' : 'width:' + (10000 / viewScale) + '%;transform:scale(' + (viewScale / 100) + ')'">
                <main class="flex w-full flex-col gap-[50px] p-[20px] sm:p-[50px]">
                    {{-- Cabecera como Reloj Checador: título y descripción a la izquierda; los apartados y la papelera a la derecha --}}
                    <section class="dash-hero">
                        <div class="min-w-0">
                            <h1 class="dash-title">Reportes de soporte</h1>
                            <p class="dash-sub">Historial y generación de reportes de servicios técnicos</p>
                        </div>
                        <nav class="dash-meta" aria-label="Secciones de reportes de soporte">
                            <a href="{{ route('soporte.reportes-tecnicos.history') }}" @if ($activeTab === 'history') aria-current="page" @endif class="dash-chip {{ $activeTab === 'history' ? 'is-on' : '' }} focus:outline-none focus:ring-0">Historial</a>
                            <a href="{{ route('soporte.reportes-tecnicos') }}" @if ($activeTab === 'generate') aria-current="page" @endif class="dash-chip {{ $activeTab === 'generate' ? 'is-on' : '' }} focus:outline-none focus:ring-0">Generar reporte</a>
                            <x-support-report-trash :reports="$trashedReports" chip />
                        </nav>
                    </section>

                    @if (session('status'))
                        <div class="dash-card leading-tight" role="status">{{ session('status') }}</div>
                    @endif

                    @if ($activeTab === 'generate')
                    @php
                        $servicesPerPage = 12;
                        $firstServices = $catalogGroups->flatten(1)->take($servicesPerPage)->pluck('key')->all();
                    @endphp
                    <section class="min-w-0"
                x-data="{
                    query: '',
                    filter: 'all',
                    filterMenu: false,
                    topic: '',
                    topicMenu: false,
                    // El buscador, el tema y el filtro deciden qué servicios quedan; se ven de 12 en 12
                    perPage: {{ $servicesPerPage }},
                    page: 0,
                    pages: 1,
                    total: 0,
                    shown: [],
                    @include('livewire.time-control.admin.partials.people-page-list')
                    refreshShown() {
                        const term = this.normalize(this.query.trim());
                        const list = this.catalog.filter(item => (!this.topic || item.group === this.topic)
                            && (this.filter === 'all' || (this.filter === 'on') === this.selected.includes(item.key))
                            && (!term || item.norm.includes(term)));
                        const pages = Math.max(1, Math.ceil(list.length / this.perPage));
                        const page = Math.min(this.page, pages - 1);
                        this.total = list.length;
                        this.pages = pages;
                        this.page = page;
                        this.shown = list.slice(page * this.perPage, (page + 1) * this.perPage).map(item => item.key);
                    },
                    groupCount(keys) {
                        return keys.filter(key => this.selected.includes(key)).length;
                    },
                    groupVisible(keys) {
                        return keys.some(key => this.shown.includes(key));
                    },
                    peopleTotal() {
                        return new Set(this.selected.flatMap(key => this.people(key))).size;
                    },
                    selected: @js(old('supports', [])),
                    quantities: @js(old('support_quantities', [])),
                    targets: @js(old('support_targets', [])),
                    catalog: @js($catalogGroups->flatten(1)->values()),
                    directory: @js($peopleDirectory->values()->all()),
                    init() {
                        this.directory = this.directory.map(person => ({ ...person, norm: this.normalize(person.name) }));
                        this.quantities = Object.assign({}, this.quantities);
                        this.targets = Object.assign({}, this.targets);
                        this.catalog.forEach(item => {
                            item.norm = this.normalize(item.title + ' ' + item.description);
                            if (! this.selected.includes(item.key)) this.quantities[item.key] = 0;
                        });
                        ['query', 'topic', 'filter'].forEach(name => this.$watch(name, () => { this.page = 0; this.refreshShown(); }));
                        ['page', 'selected'].forEach(name => this.$watch(name, () => this.refreshShown()));
                        this.refreshShown();
                    },
                    normalize(value) {
                        return value.toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '');
                    },
                    syncRow(key) {
                        if (this.selected.includes(key)) {
                            if (! this.quantities[key]) this.quantities[key] = 1;
                        } else {
                            this.quantities[key] = 0;
                            this.targets[key] = '';
                        }
                    },
                    hasServerUpdate() {
                        return this.selected.some(key => key.endsWith('_server_update'));
                    },
                    itemFor(key) {
                        return this.catalog.find(item => item.key === key) || { key: key, title: key, description: '' };
                    },
                    people(key) {
                        return String(this.targets[key] ?? '').split(/\r\n|\r|\n/).map(value => value.trim()).filter(Boolean);
                    },
                    maxPeople(key) {
                        return Math.max(1, parseInt(this.quantities[key], 10) || 1);
                    },
                    overLimit(key) {
                        return this.people(key).length > this.maxPeople(key);
                    },
                    hasOverLimit() {
                        return this.selected.some(key => this.overLimit(key));
                    },
                    hasPeople() {
                        return this.selected.some(key => this.people(key).length > 0);
                    },
                    canSubmit() {
                        return this.selected.length > 0 && this.hasPeople() && ! this.hasOverLimit();
                    },
                    recipient() {
                        const byName = new Map(this.directory.map(person => [person.norm, person]));
                        const groups = new Map();
                        const clients = new Map();
                        this.selected.flatMap(key => this.people(key)).forEach(name => {
                            const person = byName.get(this.normalize(name));
                            if (person && person.type === 'user' && person.group) groups.set(this.normalize(person.group), person.group);
                            else clients.set(this.normalize(name), name);
                        });
                        const sorter = (a, b) => a.localeCompare(b, 'es', { sensitivity: 'base', numeric: true });
                        const parts = [...[...groups.values()].sort(sorter), ...[...clients.values()].sort(sorter)];
                        return parts.length > 1 ? parts.slice(0, -1).join(', ') + ' y ' + parts[parts.length - 1] : (parts[0] || '');
                    }
                }"
                    >
                        <form method="POST" action="{{ route('soporte.reportes-tecnicos.store') }}" class="grid items-start gap-[50px] xl:grid-cols-[minmax(0,1fr)_440px]">
                            @csrf

                            {{-- Como «Personas» de Reloj Checador: los servicios por tema, en recuadros con su casilla --}}
                            <section aria-label="Servicios del reporte" class="min-w-0">
                                <div class="dash-head">
                                    <div class="min-w-0">
                                        <h2 class="dash-h2">Servicios</h2>
                                        <p class="dash-muted">Marca los servicios que realizaste (hasta 8) buscando por su nombre o eligiendo un tema.</p>
                                    </div>
                                </div>

                                <div class="mb-[20px] flex flex-wrap items-center gap-[15px]">
                                    <div class="relative min-w-0 flex-1 basis-[260px]" @click.outside="filterMenu = false" @keydown.escape.stop="filterMenu = false">
                                        <svg class="pointer-events-none absolute left-[20px] top-1/2 h-[15px] w-[15px] -translate-y-1/2 text-[var(--dash-muted)]" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="m21 21-4.35-4.35m2.35-5.65a8 8 0 1 1-16 0 8 8 0 0 1 16 0Z"/></svg>
                                        <input type="search" x-model="query" autocomplete="off" placeholder="Buscar instalación, CONTPAQi, correo, Office..." aria-label="Buscar servicios de soporte" class="dash-field w-full pl-[50px] pr-[60px] leading-none focus:ring-0">
                                        <button type="button" @click="filterMenu = ! filterMenu" :aria-expanded="filterMenu" aria-haspopup="listbox" title="Filtrar y seleccionar" aria-label="Filtrar y seleccionar" class="attn-filter-btn focus:outline-none focus:ring-0" :class="filter !== 'all' ? 'is-active' : ''">
                                            <svg class="h-[18px] w-[18px]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M3 5h18l-7 8v5l-4 2v-7L3 5z" /></svg>
                                        </button>
                                        <div x-show="filterMenu" x-cloak x-transition.opacity.duration.150ms class="attn-filter-menu" role="listbox" aria-label="Filtrar y seleccionar">
                                            <span class="attn-filter-label">Mostrar</span>
                                            <button type="button" role="option" :aria-selected="filter === 'all'" @click="filter = 'all'; filterMenu = false" class="attn-filter-option focus:outline-none focus:ring-0"><span>Todos</span><svg x-show="filter === 'all'" x-cloak class="h-[15px] w-[15px]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m5 13 4 4L19 7"/></svg></button>
                                            <button type="button" role="option" :aria-selected="filter === 'on'" @click="filter = 'on'; filterMenu = false" class="attn-filter-option focus:outline-none focus:ring-0"><span>Marcados</span><svg x-show="filter === 'on'" x-cloak class="h-[15px] w-[15px]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m5 13 4 4L19 7"/></svg></button>
                                            <button type="button" role="option" :aria-selected="filter === 'off'" @click="filter = 'off'; filterMenu = false" class="attn-filter-option focus:outline-none focus:ring-0"><span>Sin marcar</span><svg x-show="filter === 'off'" x-cloak class="h-[15px] w-[15px]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m5 13 4 4L19 7"/></svg></button>
                                            <span class="attn-filter-label">Seleccionar</span>
                                            <button type="button" @click="selected.forEach(key => { quantities[key] = 0; targets[key] = ''; }); selected = []; filterMenu = false" class="attn-filter-option focus:outline-none focus:ring-0"><span>Quitar a todos</span></button>
                                        </div>
                                    </div>
                                    <div class="relative w-full sm:w-[220px]" @click.outside="topicMenu = false" @keydown.escape.stop="topicMenu = false">
                                        <button type="button" @click="topicMenu = ! topicMenu" :aria-expanded="topicMenu" aria-haspopup="listbox" aria-label="Elegir tema" class="panel-field support-trigger flex h-11 w-full items-center justify-between gap-[10px] rounded-xl border px-[20px] text-left leading-none outline-none focus:outline-none focus:ring-0">
                                            <span class="min-w-0 flex-1 truncate" x-text="topic || 'Todos los temas'">Todos los temas</span>
                                            <svg class="h-4 w-4 shrink-0 transition-transform" :class="topicMenu ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="m6 9 6 6 6-6" /></svg>
                                        </button>
                                        <div x-show="topicMenu" x-cloak x-transition.opacity.duration.150ms class="attn-filter-menu support-topic-menu" role="listbox" aria-label="Temas">
                                            <button type="button" role="option" :aria-selected="topic === ''" @click="topic = ''; topicMenu = false" class="attn-filter-option focus:outline-none focus:ring-0"><span>Todos los temas</span><span class="support-muted">{{ $catalog->count() }}</span></button>
                                            @foreach ($catalogGroups as $groupName => $groupItems)
                                                <button type="button" role="option" :aria-selected="topic === @js($groupName)" @click="topic = @js($groupName); topicMenu = false" class="attn-filter-option focus:outline-none focus:ring-0"><span>{{ $groupName }}</span><span class="support-muted">{{ $groupItems->count() }}</span></button>
                                            @endforeach
                                        </div>
                                    </div>
                                    <span class="dash-chip shrink-0" x-text="`${selected.length} de 8 marcados`">0 de 8 marcados</span>
                                </div>

                                <div class="flex flex-col gap-[20px]">
                                    @foreach ($catalogGroups as $groupName => $groupItems)
                                        @php
                                            $groupKeys = $groupItems->pluck('key')->values()->all();
                                        @endphp
                                        <div class="dash-feed" x-show="groupVisible(@js($groupKeys))" @if (! array_intersect($groupKeys, $firstServices)) style="display: none" @endif>
                                            <div class="attn-area-row">
                                                <span class="min-w-0 flex-1">
                                                    <span class="dash-t dash-card-title truncate">{{ $groupName }}</span>
                                                    <span class="dash-t dash-card-text"><span x-text="groupCount(@js($groupKeys))">0</span> de {{ count($groupKeys) }} {{ count($groupKeys) === 1 ? 'servicio' : 'servicios' }}</span>
                                                </span>
                                            </div>
                                            <div class="attn-pair-grid support-service-tiles">
                                                @foreach ($groupItems as $service)
                                                    <label x-show="shown.includes(@js($service['key']))" @if (! in_array($service['key'], $firstServices, true)) style="display: none" @endif
                                                           :class="selected.length >= 8 && ! selected.includes(@js($service['key'])) ? 'is-disabled' : ''"
                                                           class="attendance-pick dash-feed-row support-service-tile cursor-pointer" title="{{ $service['title'] }}">
                                                        <span class="min-w-0 flex-1">
                                                            <span class="dash-t dash-card-title support-tile-title">{{ $service['title'] }}</span>
                                                            <span class="dash-card-text support-tile-text">{{ $service['description'] }}</span>
                                                        </span>
                                                        <span class="attn-pick-check relative inline-flex shrink-0 cursor-pointer items-center justify-center">
                                                            <input type="checkbox" value="{{ $service['key'] }}" x-model="selected" @change="$nextTick(() => syncRow(@js($service['key'])))" :disabled="selected.length >= 8 && ! selected.includes(@js($service['key']))" aria-label="{{ $service['title'] }}" class="support-service-checkbox dash-check-input peer h-4 w-4 cursor-pointer appearance-none focus:outline-none focus:ring-0">
                                                            <svg class="pointer-events-none absolute h-3 w-3 text-[var(--panel-surface)] opacity-0 peer-checked:opacity-100" viewBox="0 0 20 20" fill="none" stroke="currentColor" aria-hidden="true"><path d="m4 10 4 4 8-8" stroke-linecap="round" stroke-linejoin="round" stroke-width="2.6" /></svg>
                                                        </span>
                                                    </label>
                                                @endforeach
                                            </div>
                                        </div>
                                    @endforeach
                                    <div class="dash-card" x-show="total === 0" x-cloak><span class="dash-t dash-card-text !mt-0">No hay servicios que coincidan con la búsqueda.</span></div>
                                    <div x-show="pages > 1">@include('livewire.time-control.admin.partials.people-pager', ['pagerLabel' => 'Páginas de servicios'])</div>
                                </div>
                            </section>

                            {{-- Como «Periodo» de Reloj Checador: a quién se atendió en cada servicio marcado y el botón; debajo, el resumen --}}
                            <section aria-label="Resumen del reporte" class="min-w-0 xl:sticky xl:top-[20px]">
                                <div class="dash-head dash-head-stack">
                                    <div class="min-w-0">
                                        <h2 class="dash-h2">Resumen</h2>
                                        <p class="dash-muted">Elige a quién atendiste en cada servicio y genera el PDF.</p>
                                    </div>
                                </div>
                                <div class="flex flex-col gap-[20px]">
                                    <div class="dash-card attn-tile flex flex-col gap-[20px]" style="--d: 0">
                                        @foreach (array_merge($errors->get('supports'), $errors->get('supports.*') ? array_merge(...array_values($errors->get('supports.*'))) : [], $errors->get('support_targets'), $errors->get('support_targets.*') ? array_merge(...array_values($errors->get('support_targets.*'))) : []) as $message)
                                            <span class="dash-t dash-card-text panel-tone-red !mt-0">{{ $message }}</span>
                                        @endforeach
                                        <span x-show="selected.length === 0" class="dash-t dash-card-text !mt-0">Aún no hay servicios marcados.</span>
                                        <template x-for="key in selected" :key="key">
                                            <div x-data="{ item: itemFor(key) }" class="support-picked flex flex-col gap-[20px]">
                                                <span class="dash-label support-picked-title" x-text="item.title"></span>
                                                <div class="flex items-center gap-[15px]">
                                                    <input type="hidden" name="supports[]" :value="key">
                                                    <textarea hidden :name="`support_targets[${key}]`" x-model="targets[key]"></textarea>
                                                    <x-support-people-picker class="min-w-0 flex-1" />
                                                    <span class="shrink-0 leading-none" :class="overLimit(key) ? 'panel-tone-red' : 'support-muted'" x-text="`${people(key).length} de`">0 de</span>
                                                    <input type="number" min="1" max="999" :name="`support_quantities[${key}]`" x-model.number="quantities[key]" :style="overLimit(key) ? 'border-color: var(--panel-danger) !important;' : ''" aria-label="Cantidad" title="Cantidad: máximo de personas atendidas" class="support-quantity-input dash-field w-[64px] shrink-0 text-center focus:ring-0">
                                                </div>
                                            </div>
                                        </template>
                                        <div x-show="hasServerUpdate()" x-cloak class="flex flex-col gap-[20px]">
                                            <label for="support-versions" class="dash-label">Versiones aplicadas (una por línea)</label>
                                            <textarea id="support-versions" name="versions_applied" rows="3" placeholder="18.3.1&#10;19.0.1&#10;19.4.0" class="panel-field block w-full resize-y rounded-xl border px-[20px] py-[15px] focus:ring-0">{{ old('versions_applied') }}</textarea>
                                            @error('versions_applied')<span class="dash-t dash-card-text panel-tone-red !mt-0">{{ $message }}</span>@enderror
                                        </div>
                                        <button type="submit" :disabled="! canSubmit()" class="dash-primary focus:outline-none focus:ring-0">Generar PDF</button>
                                        <span class="dash-t dash-card-text !mt-0 text-center" :class="hasOverLimit() ? 'panel-tone-red' : ''" x-show="! canSubmit()" x-text="hasOverLimit() ? 'Hay servicios con más personas que su cantidad.' : (selected.length === 0 ? 'Marca al menos un servicio.' : 'Elige al menos una persona o cliente.')"></span>
                                    </div>

                                    @php
                                        $lastReportLong = $lastReportAt
                                            ? \Illuminate\Support\Str::ucfirst(\Carbon\Carbon::parse($lastReportAt)->timezone(config('support.timezone', 'America/Mexico_City'))->locale('es')->isoFormat('dddd D [de] MMMM [de] YYYY, HH:mm'))
                                            : 'Aún no generado';
                                    @endphp
                                    <div class="dash-card attn-tile" style="--d: 60">
                                        <div class="grid grid-cols-2 gap-[20px]">
                                            <div class="dash-card attn-vcard">
                                                <span class="attn-tile-label">Servicios</span>
                                                <span class="attn-tile-value"><span x-text="selected.length">0</span><span class="attn-tile-of">de 8</span></span>
                                            </div>
                                            <div class="dash-card attn-vcard">
                                                <span class="attn-tile-label">Personas</span>
                                                <span class="attn-tile-value" x-text="peopleTotal()">0</span>
                                            </div>
                                            <div class="dash-card attn-vcard col-span-2">
                                                <span class="attn-tile-label">Destinatario</span>
                                                <span class="attn-tile-value" :title="recipient()" x-text="recipient() || 'Se llenará al elegir personas'">Se llenará al elegir personas</span>
                                            </div>
                                            <div class="dash-card attn-vcard col-span-2">
                                                <span class="attn-tile-label">Último reporte</span>
                                                <span class="attn-tile-value">{{ $lastReportLong }}</span>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </section>
                        </form>
                    </section>
                    @elseif ($activeTab === 'history')
                    <section class="min-w-0"
                x-data="{
                    confirmDelete: null,
                    deleteFolioText: '',
                    deleteWordText: '',
                    canDelete() {
                        return this.confirmDelete !== null
                            && this.deleteFolioText.trim().toUpperCase() === String(this.confirmDelete.folio).toUpperCase()
                            && this.deleteWordText.trim().toUpperCase() === 'ELIMINAR';
                    },
                    selectedReports: [],
                    pdfUrl: @js(route('soporte.reportes-tecnicos.pdf', ['report' => '__FOLIO__'])),
                    viewSelection() {
                        this.selectedReports.forEach(folio => window.open(this.pdfUrl.replace('__FOLIO__', encodeURIComponent(folio)), '_blank', 'noopener'));
                    },
                    pageFolios: @js($reports->pluck('folio')->values()),
                    allPageSelected() {
                        return this.pageFolios.length > 0 && this.pageFolios.every(folio => this.selectedReports.includes(folio));
                    },
                    togglePage() {
                        if (this.allPageSelected()) {
                            this.selectedReports = this.selectedReports.filter(folio => !this.pageFolios.includes(folio));
                            return;
                        }

                        this.selectedReports = [...new Set([...this.selectedReports, ...this.pageFolios])];
                    },
                    toggleReport(folio) {
                        this.selectedReports = this.selectedReports.includes(folio)
                            ? this.selectedReports.filter(selected => selected !== folio)
                            : [...this.selectedReports, folio];
                    }
                }"
                    >
                        <div class="grid items-start gap-[50px] xl:grid-cols-[minmax(0,1fr)_440px]">
                            <section aria-label="Historial de reportes" class="min-w-0">
                                <div class="dash-head">
                                    <div class="min-w-0">
                                        <h2 class="dash-h2">Historial de reportes <span class="support-head-count">({{ $reports->total() }})</span></h2>
                                        <p class="dash-muted">Consulta, filtra o descarga los documentos generados.</p>
                                    </div>
                                </div>
                                <form method="GET" action="{{ route('soporte.reportes-tecnicos.history') }}" class="mb-[20px] flex flex-wrap items-center gap-[15px]">
                                    @foreach (['from' => $filters['from'], 'to' => $filters['to'], 'periodo' => $filters['from'].$filters['to'] === '' ? 'todo' : ''] as $field => $fieldValue)
                                        @if ($fieldValue !== '')
                                            <input type="hidden" name="{{ $field }}" value="{{ $fieldValue }}">
                                        @endif
                                    @endforeach
                                    <x-support-folio-search name="q" :value="$filters['search']" :options="$folioOptions" placeholder="Buscar folio o servicio..." class="min-w-0 flex-1 basis-[220px]" />
                                    <x-support-select name="recipient" :value="$filters['recipient']" :options="$recipientOptions" all-label="Todos los departamentos" class="w-full sm:w-[220px]" />
                                    <x-support-select name="target" :value="$filters['target']" :options="$targetOptions" all-label="Todas las personas" class="w-full sm:w-[220px]" />
                                    @if ($filters['search'] !== '' || $filters['recipient'] !== '' || $filters['target'] !== '')
                                        <a href="{{ route('soporte.reportes-tecnicos.history', array_filter(['from' => $filters['from'], 'to' => $filters['to'], 'periodo' => $filters['from'].$filters['to'] === '' ? 'todo' : ''], fn ($value) => $value !== '')) }}" class="dash-chip shrink-0 focus:outline-none focus:ring-0">Limpiar</a>
                                    @endif
                                </form>
                                <div class="dash-card support-table-card overflow-hidden !p-0">
                                <div class="support-head-row panel-border hidden shrink-0 border-b leading-none min-[900px]:grid min-[900px]:grid-cols-[50px_185px_minmax(0,1fr)_150px] lg:grid-cols-[60px_210px_minmax(0,1fr)_200px]">
                                        <label class="panel-border flex cursor-pointer items-center justify-center border-r p-[20px]" title="Seleccionar página">
                                            <input type="checkbox" :checked="allPageSelected()" @change="togglePage()" class="support-checkbox" aria-label="Seleccionar página">
                                        </label>
                                        <div class="panel-border border-r p-[20px] text-center">Folio y fecha</div>
                                        <div class="panel-border border-r p-[20px]">Servicios y destinatario</div>
                                        <div class="p-[20px] text-center">Acciones</div>
                                </div>
                                    <div class="support-table-rows">
                                    @forelse ($reports as $report)
                                            @php
                                                $issuedAt = $report->issued_at->timezone(config('support.timezone', 'America/Mexico_City'))->locale('es');
                                                $isAltDay = $loop->first ? false : ($issuedAt->isSameDay($previousIssuedAt) ? $isAltDay : ! $isAltDay);
                                                $previousIssuedAt = $issuedAt;
                                                $supportSummary = collect($report->supports)
                                                    ->map(fn ($support) => $support['title'].' ('.((int) ($support['quantity'] ?? 1)).')')
                                                    ->join(', ');
                                                $targetSummary = collect($report->supports)
                                                    ->flatMap(fn ($support) => $support['targets'] ?? [])
                                                    ->filter()
                                                    ->unique()
                                                    ->join(', ');
                                            @endphp
                                            <article @click="if (!$event.target.closest('a, button, input, label')) toggleReport('{{ $report->folio }}')" :class="selectedReports.includes(@js($report->folio)) ? 'is-selected' : ''" class="support-row {{ $isAltDay ? 'is-alt-day' : '' }} panel-border grid min-h-[77px] cursor-pointer grid-cols-[60px_minmax(0,1fr)] border-b min-[900px]:grid-cols-[50px_185px_minmax(0,1fr)_150px] lg:grid-cols-[60px_210px_minmax(0,1fr)_200px]">
                                                <div class="panel-border row-span-3 flex items-start justify-center border-r p-[20px] min-[900px]:row-span-1 min-[900px]:items-center">
                                                    <input type="checkbox" value="{{ $report->folio }}" x-model="selectedReports" @click.stop class="support-checkbox" aria-label="Seleccionar {{ $report->folio }}">
                                                </div>
                                                <div class="panel-border col-start-2 flex min-w-0 flex-col justify-center border-b p-[20px] min-[900px]:col-start-auto min-[900px]:border-b-0 min-[900px]:border-r min-[900px]:text-center">
                                                    <span class="panel-accent block leading-none">{{ $report->folio }}</span>
                                                    <span class="support-muted mt-[5px] block leading-none">{{ $issuedAt->translatedFormat('d M Y · H:i') }}</span>
                                                </div>
                                                <div class="panel-border col-start-2 flex min-w-0 flex-col justify-center border-b p-[20px] min-[900px]:col-start-auto min-[900px]:border-b-0 min-[900px]:border-r">
                                                    <span class="panel-accent block break-words leading-tight min-[900px]:truncate" title="{{ $supportSummary }}">{{ $supportSummary }}</span>
                                                    <span class="support-muted mt-[5px] block break-words leading-tight min-[900px]:truncate" title="Departamento o cliente: {{ $report->service_recipient }}">Departamento o cliente: {{ $report->service_recipient }}</span>
                                                    @if ($targetSummary !== '')
                                                        <span class="support-muted mt-[5px] block break-words leading-tight min-[900px]:truncate" title="Personas o equipos: {{ $targetSummary }}">Personas o equipos: {{ $targetSummary }}</span>
                                                    @endif
                                                </div>
                                                <div class="col-start-2 flex items-center justify-start gap-[10px] px-[20px] py-[10px] min-[900px]:col-start-auto min-[900px]:justify-center min-[900px]:gap-[5px] min-[900px]:px-[10px] lg:gap-[10px] lg:p-[20px]">
                                                    <a @click.stop href="{{ route('soporte.reportes-tecnicos.pdf', $report) }}" target="_blank" rel="noopener" class="panel-icon-button flex h-11 w-11 shrink-0 items-center justify-center rounded-xl focus:outline-none focus:ring-0" aria-label="Ver {{ $report->folio }}" title="Ver"><svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M2 12s4-7 10-7 10 7 10 7-4 7-10 7S2 12 2 12Zm10 3a3 3 0 1 0 0-6 3 3 0 0 0 0 6Z"/></svg></a>
                                                    <a @click.stop href="{{ route('soporte.reportes-tecnicos.pdf', ['report' => $report, 'download' => 1]) }}" class="panel-icon-button flex h-11 w-11 shrink-0 items-center justify-center rounded-xl focus:outline-none focus:ring-0" aria-label="Descargar {{ $report->folio }}" title="Descargar"><svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M4 16v4h16v-4M12 4v12m0 0 4-4m-4 4-4-4"/></svg></a>
                                                    @if (auth()->user()?->isAdmin() || (int) $report->created_by === (int) auth()->id())
                                                        <button type="button" @click.stop="deleteFolioText = ''; deleteWordText = ''; confirmDelete = { folio: @js($report->folio), url: @js(route('soporte.reportes-tecnicos.destroy', $report)) }" class="panel-icon-button support-icon-danger flex h-11 w-11 shrink-0 items-center justify-center rounded-xl focus:outline-none focus:ring-0" aria-label="Eliminar {{ $report->folio }}" title="Eliminar"><svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M5 7h14M9 7V4h6v3m-8 0 1 13h8l1-13M10 11v5m4-5v5"/></svg></button>
                                                    @endif
                                                </div>
                                            </article>
                                        @empty
                                            <div class="panel-muted grid h-full min-h-[260px] place-items-center p-[20px] text-center leading-tight">No hay reportes que coincidan con los filtros.</div>
                                        @endforelse
                                    </div>
                                </div>
                                @include('support.partials.pager', ['paginator' => $reports, 'pagerLabel' => 'Páginas del historial'])
                            </section>

                            {{-- Como «Periodo» de Reloj Checador: atajos, «Desde» y «Hasta» con el calendario de la app y el botón --}}
                            <section aria-label="Periodo" class="min-w-0 xl:sticky xl:top-[20px]">
                                <div class="dash-head dash-head-stack">
                                    <div class="min-w-0">
                                        <h2 class="dash-h2">Periodo</h2>
                                        <p class="dash-muted">Elige las fechas y filtra los reportes.</p>
                                    </div>
                                </div>
                                <div class="flex flex-col gap-[20px]">
                                    <form method="GET" action="{{ route('soporte.reportes-tecnicos.history') }}" class="dash-card attn-tile flex flex-col gap-[20px]" style="--d: 0" x-data="{
                                        from: @js($filters['from']),
                                        to: @js($filters['to']),
                                        iso(date) { return date.getFullYear() + '-' + String(date.getMonth() + 1).padStart(2, '0') + '-' + String(date.getDate()).padStart(2, '0'); },
                                        range(key) {
                                            const now = new Date(), today = new Date(now.getFullYear(), now.getMonth(), now.getDate());
                                            if (key === 'week') { const from = new Date(today); from.setDate(today.getDate() - ((today.getDay() + 6) % 7)); return [from, today]; }
                                            if (key === 'fortnight') { const from = new Date(today); from.setDate(today.getDate() - 15); return [from, today]; }
                                            if (key === 'thirty') { const from = new Date(today); from.setDate(today.getDate() - 29); return [from, today]; }
                                            if (key === 'month') return [new Date(today.getFullYear(), today.getMonth(), 1), today];
                                            return [new Date(today.getFullYear(), today.getMonth() - 1, 1), new Date(today.getFullYear(), today.getMonth(), 0)];
                                        },
                                        apply(key) { const [from, to] = this.range(key); this.from = this.iso(from); this.to = this.iso(to); },
                                        isActive(key) { const [from, to] = this.range(key); return this.from === this.iso(from) && this.to === this.iso(to); },
                                    }">
                                        @foreach (['q' => $filters['search'], 'recipient' => $filters['recipient'], 'target' => $filters['target']] as $field => $fieldValue)
                                            @if ($fieldValue !== '')
                                                <input type="hidden" name="{{ $field }}" value="{{ $fieldValue }}">
                                            @endif
                                        @endforeach
                                        <div class="grid grid-cols-2 gap-[20px]">
                                            <button type="button" @click="apply('thirty')" :aria-pressed="isActive('thirty')" :class="isActive('thirty') ? 'is-on' : ''" class="attn-range attn-turn col-span-2 focus:outline-none focus:ring-0"><span class="attn-range-title">Últimos 30 días</span><span class="attn-range-note">Lo que se ve al entrar</span></button>
                                            <button type="button" @click="apply('week')" :aria-pressed="isActive('week')" :class="isActive('week') ? 'is-on' : ''" class="attn-range attn-turn focus:outline-none focus:ring-0"><span class="attn-range-title">Esta semana</span><span class="attn-range-note">Del lunes a hoy</span></button>
                                            <button type="button" @click="apply('fortnight')" :aria-pressed="isActive('fortnight')" :class="isActive('fortnight') ? 'is-on' : ''" class="attn-range attn-turn focus:outline-none focus:ring-0"><span class="attn-range-title">Quincena</span><span class="attn-range-note">Los últimos 15 días</span></button>
                                            <button type="button" @click="apply('month')" :aria-pressed="isActive('month')" :class="isActive('month') ? 'is-on' : ''" class="attn-range attn-turn focus:outline-none focus:ring-0"><span class="attn-range-title">Este mes</span><span class="attn-range-note">Del día 1 a hoy</span></button>
                                            <button type="button" @click="apply('last-month')" :aria-pressed="isActive('last-month')" :class="isActive('last-month') ? 'is-on' : ''" class="attn-range attn-turn focus:outline-none focus:ring-0"><span class="attn-range-title">Mes pasado</span><span class="attn-range-note">El mes completo</span></button>
                                        </div>
                                        <div class="flex flex-col gap-[20px]">
                                            <label for="support-from" class="dash-label">Desde</label>
                                            <x-date-picker input-id="support-from" name="from" :value="$filters['from']" x-model="from" min="2020-01-01" :max="now()->format('Y-m-d')" placeholder="Todas las fechas" />
                                        </div>
                                        <div class="flex flex-col gap-[20px]">
                                            <label for="support-to" class="dash-label">Hasta</label>
                                            <x-date-picker input-id="support-to" name="to" :value="$filters['to']" x-model="to" min="2020-01-01" :max="now()->format('Y-m-d')" placeholder="Todas las fechas" />
                                        </div>
                                        <button type="submit" class="dash-primary focus:outline-none focus:ring-0">Filtrar historial</button>
                                    </form>

                                    <div class="dash-card attn-tile" style="--d: 60">
                                        <div class="grid grid-cols-2 gap-[20px]">
                                            <div class="dash-card attn-vcard">
                                                <span class="attn-tile-label">Reportes</span>
                                                <span class="attn-tile-value">{{ $reports->total() }}</span>
                                            </div>
                                            <div class="dash-card attn-vcard">
                                                <span class="attn-tile-label">Marcados</span>
                                                <span class="attn-tile-value" x-text="selectedReports.length">0</span>
                                            </div>
                                            <button type="button" x-cloak x-show="selectedReports.length > 0" @click="viewSelection()" class="dash-chip col-span-2 w-full focus:outline-none focus:ring-0"><span x-text="`Ver selección (${selectedReports.length})`">Ver selección (0)</span></button>
                                            <form x-cloak x-show="selectedReports.length > 0" method="POST" action="{{ route('soporte.reportes-tecnicos.download-selection') }}" class="col-span-2">
                                                @csrf
                                                <template x-for="folio in selectedReports" :key="folio">
                                                    <input type="hidden" name="report_folios[]" :value="folio">
                                                </template>
                                                <button type="submit" :disabled="selectedReports.length === 0" class="dash-primary focus:outline-none focus:ring-0"><span x-text="`Descargar selección (${selectedReports.length})`">Descargar selección (0)</span></button>
                                            </form>

                                            <div class="dash-card attn-vcard col-span-2">
                                                <span class="attn-tile-label">Último reporte</span>
                                                <span class="attn-tile-value">{{ $lastReportAt ? \Illuminate\Support\Str::ucfirst(\Carbon\Carbon::parse($lastReportAt)->timezone(config('support.timezone', 'America/Mexico_City'))->locale('es')->isoFormat('dddd D [de] MMMM [de] YYYY, HH:mm')) : 'Aún no hay' }}</span>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </section>
                        </div>

                        <template x-teleport="body">
                            <div data-support-modal x-cloak x-show="confirmDelete" @keydown.escape.window="confirmDelete = null" class="fixed inset-0 z-[200001] flex items-center justify-center bg-black/50 p-[20px]" role="dialog" aria-modal="true" aria-labelledby="support-delete-title">
                                <div data-panel :style="{ transform: `scale(${effScale / 100})` }" @click.outside="confirmDelete = null" class="panel-surface panel-border flex w-full max-w-[620px] flex-col overflow-hidden rounded-xl border shadow-2xl" style="max-height: calc(100dvh - 40px);">
                                    <header class="panel-header panel-border flex shrink-0 items-center justify-between gap-[15px] border-b p-[20px]">
                                        <div class="flex min-w-0 items-center gap-[15px]">
                                            <span class="panel-surface panel-border panel-text grid h-10 w-10 shrink-0 place-items-center rounded-xl border">
                                                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M5 7h14M9 7V4h6v3m-8 0 1 13h8l1-13M10 11v5m4-5v5"/></svg>
                                            </span>
                                            <div class="min-w-0">
                                                <h3 id="support-delete-title" class="panel-accent truncate leading-none">Eliminar reporte</h3>
                                                <p class="mt-[10px] leading-tight sm:truncate">Se enviará a la papelera de reciclaje.</p>
                                            </div>
                                        </div>
                                        <button type="button" @click="confirmDelete = null" aria-label="Cerrar" class="panel-icon-button inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-lg focus:outline-none focus:ring-0">
                                            <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18 18 6M6 6l12 12"/></svg>
                                        </button>
                                    </header>

                                    <form method="POST" :action="confirmDelete?.url" @submit="if (! canDelete()) $event.preventDefault()" class="flex min-h-0 flex-1 flex-col overflow-y-auto">
                                        @csrf
                                        @method('DELETE')

                                        <div class="p-[20px]">
                                            <section class="panel-border border-b pb-[20px]">
                                                <h2 class="leading-none">Reporte seleccionado</h2>
                                                <p class="panel-accent mt-[15px] leading-none" x-text="confirmDelete?.folio"></p>
                                            </section>

                                            <section class="pt-[20px]">
                                                <h2 class="leading-none">Verificación</h2>

                                                <label class="mt-[15px] block">
                                                    <span class="block leading-none">Escribe el folio exacto del reporte</span>
                                                    <input type="text" x-model="deleteFolioText" autocomplete="new-password" onpaste="return false" class="panel-field mt-[10px] block h-11 w-full rounded-xl border px-[20px] uppercase focus:ring-0" placeholder="Folio del reporte...">
                                                </label>

                                                <label class="mt-[20px] block">
                                                    <span class="block leading-none">Escribe ELIMINAR</span>
                                                    <input type="text" x-model="deleteWordText" autocomplete="new-password" onpaste="return false" class="panel-field mt-[10px] block h-11 w-full rounded-xl border px-[20px] uppercase focus:ring-0" placeholder="ELIMINAR">
                                                </label>
                                            </section>
                                        </div>

                                        <div class="panel-border mt-auto flex justify-end gap-[10px] border-t p-[20px]">
                                            <button type="button" @click="confirmDelete = null" class="panel-button-secondary inline-flex h-11 items-center justify-center rounded-xl px-[20px] leading-none focus:outline-none focus:ring-0">Cancelar</button>
                                            <button type="submit" :disabled="! canDelete()" class="panel-button inline-flex h-11 items-center justify-center rounded-xl px-[20px] leading-none focus:outline-none focus:ring-0">Eliminar</button>
                                        </div>
                                    </form>
                                </div>
                            </div>
                        </template>
                    </section>
                    @else
                    <section class="min-w-0">
                        <div class="grid items-start gap-[50px] xl:grid-cols-[minmax(0,1fr)_440px]">
                            <section aria-label="Historial de movimientos" class="min-w-0">
                                <div class="dash-head">
                                    <div class="min-w-0">
                                        <h2 class="dash-h2">Historial de movimientos <span class="support-head-count">({{ $movements->total() }})</span></h2>
                                        <p class="dash-muted">Registro permanente de reportes generados y eliminados.</p>
                                    </div>
                                </div>
                                <form method="GET" action="{{ route('soporte.reportes-tecnicos.movements') }}" class="mb-[20px] flex flex-wrap items-center gap-[15px]">
                                    @foreach (['from' => $filters['from'], 'to' => $filters['to'], 'periodo' => $filters['from'].$filters['to'] === '' ? 'todo' : ''] as $field => $fieldValue)
                                        @if ($fieldValue !== '')
                                            <input type="hidden" name="{{ $field }}" value="{{ $fieldValue }}">
                                        @endif
                                    @endforeach
                                    <x-support-folio-search name="q" :value="$filters['search']" :options="$folioOptions" placeholder="Buscar folio o usuario..." class="min-w-0 flex-1 basis-[220px]" />
                                    <x-support-select name="action" :value="$filters['action']" :options="$actionOptions" all-label="Todos los movimientos" class="w-full sm:w-[220px]" />
                                    <x-support-select name="user" :value="$filters['user']" :options="$userOptions" all-label="Todos los usuarios" class="w-full sm:w-[220px]" />
                                    @if ($filters['search'] !== '' || $filters['action'] !== '' || $filters['user'] !== '')
                                        <a href="{{ route('soporte.reportes-tecnicos.movements', array_filter(['from' => $filters['from'], 'to' => $filters['to'], 'periodo' => $filters['from'].$filters['to'] === '' ? 'todo' : ''], fn ($value) => $value !== '')) }}" class="dash-chip shrink-0 focus:outline-none focus:ring-0">Limpiar</a>
                                    @endif
                                </form>
                                <div class="dash-card support-table-card overflow-hidden !p-0">
                                <div class="support-head-row panel-border hidden support-moves-grid shrink-0 border-b leading-none min-[900px]:grid">
                                        <div class="panel-border border-r p-[20px]">Movimiento</div>
                                        <div class="panel-border border-r p-[20px]">Folio</div>
                                        <div class="panel-border border-r p-[20px]">Usuario</div>
                                        <div class="p-[20px]">Fecha y hora</div>
                                </div>
                                    <div class="support-table-rows">
                                    @forelse ($movements as $movement)
                                            @php
                                                $occurredAt = $movement->occurred_at->timezone(config('support.timezone', 'America/Mexico_City'))->locale('es');
                                                $isAltDay = $loop->first ? false : ($occurredAt->isSameDay($previousOccurredAt) ? $isAltDay : ! $isAltDay);
                                                $previousOccurredAt = $occurredAt;
                                                $isDeleted = in_array($movement->action, [\App\Models\TechnicalSupportReportMovement::ACTION_DELETED, \App\Models\TechnicalSupportReportMovement::ACTION_PURGED], true);
                                                $movementLabel = match ($movement->action) {
                                                    \App\Models\TechnicalSupportReportMovement::ACTION_DELETED => 'Reporte eliminado',
                                                    \App\Models\TechnicalSupportReportMovement::ACTION_RESTORED => 'Reporte restaurado',
                                                    \App\Models\TechnicalSupportReportMovement::ACTION_PURGED => 'Borrado definitivo',
                                                    default => 'Reporte generado',
                                                };
                                                $actorName = $movement->user_name ?: $movement->user?->name ?: 'Usuario no disponible';
                                                $actorEmail = $movement->user_email ?: $movement->user?->email;
                                            @endphp
                                            <article class="support-move {{ $isAltDay ? 'is-alt-day' : '' }} support-moves-grid panel-border grid min-h-[77px] grid-cols-1 border-b min-[640px]:grid-cols-2">
                                                <div class="panel-border flex min-w-0 items-center border-b p-[20px] min-[640px]:border-r min-[900px]:border-b-0">
                                                    <span class="block min-w-0 truncate whitespace-nowrap leading-none {{ $isDeleted ? 'panel-tone-red' : 'panel-accent' }}" title="{{ $movementLabel }}">{{ $movementLabel }}</span>
                                                </div>
                                                <div class="panel-border flex min-w-0 items-center border-b p-[20px] min-[900px]:border-b-0 min-[900px]:border-r">
                                                    <span class="panel-accent block min-w-0 truncate whitespace-nowrap leading-none tabular-nums" title="{{ $movement->folio }}">{{ $movement->folio }}</span>
                                                </div>
                                                <div class="panel-border flex min-w-0 flex-col justify-center border-b p-[20px] min-[640px]:border-b-0 min-[640px]:border-r">
                                                    <span class="panel-accent block truncate leading-none" title="{{ $actorName }}">{{ $actorName }}</span>
                                                    @if ($actorEmail)
                                                        <span class="support-muted mt-[10px] block truncate lowercase leading-none" title="{{ $actorEmail }}">{{ $actorEmail }}</span>
                                                    @endif
                                                </div>
                                                <div class="flex flex-col items-start justify-center p-[20px] leading-none tabular-nums">
                                                <span class="block">{{ $occurredAt->translatedFormat('d M Y') }}</span>
                                                <span class="support-muted mt-[10px] block">{{ $occurredAt->format('H:i') }}</span>
                                            </div>
                                            </article>
                                        @empty
                                            <div class="panel-muted grid h-full min-h-[260px] place-items-center p-[20px] text-center leading-tight">No hay movimientos que coincidan con los filtros.</div>
                                        @endforelse
                                    </div>
                                </div>
                                @include('support.partials.pager', ['paginator' => $movements, 'pagerLabel' => 'Páginas de movimientos'])
                            </section>

                            {{-- Como «Periodo» de Reloj Checador: atajos, «Desde» y «Hasta» con el calendario de la app y el botón --}}
                            <section aria-label="Periodo" class="min-w-0 xl:sticky xl:top-[20px]">
                                <div class="dash-head dash-head-stack">
                                    <div class="min-w-0">
                                        <h2 class="dash-h2">Periodo</h2>
                                        <p class="dash-muted">Elige las fechas y filtra los movimientos.</p>
                                    </div>
                                </div>
                                <div class="flex flex-col gap-[20px]">
                                    <form method="GET" action="{{ route('soporte.reportes-tecnicos.movements') }}" class="dash-card attn-tile flex flex-col gap-[20px]" style="--d: 0" x-data="{
                                        from: @js($filters['from']),
                                        to: @js($filters['to']),
                                        iso(date) { return date.getFullYear() + '-' + String(date.getMonth() + 1).padStart(2, '0') + '-' + String(date.getDate()).padStart(2, '0'); },
                                        range(key) {
                                            const now = new Date(), today = new Date(now.getFullYear(), now.getMonth(), now.getDate());
                                            if (key === 'week') { const from = new Date(today); from.setDate(today.getDate() - ((today.getDay() + 6) % 7)); return [from, today]; }
                                            if (key === 'fortnight') { const from = new Date(today); from.setDate(today.getDate() - 15); return [from, today]; }
                                            if (key === 'thirty') { const from = new Date(today); from.setDate(today.getDate() - 29); return [from, today]; }
                                            if (key === 'month') return [new Date(today.getFullYear(), today.getMonth(), 1), today];
                                            return [new Date(today.getFullYear(), today.getMonth() - 1, 1), new Date(today.getFullYear(), today.getMonth(), 0)];
                                        },
                                        apply(key) { const [from, to] = this.range(key); this.from = this.iso(from); this.to = this.iso(to); },
                                        isActive(key) { const [from, to] = this.range(key); return this.from === this.iso(from) && this.to === this.iso(to); },
                                    }">
                                        @foreach (['q' => $filters['search'], 'action' => $filters['action'], 'user' => $filters['user']] as $field => $fieldValue)
                                            @if ($fieldValue !== '')
                                                <input type="hidden" name="{{ $field }}" value="{{ $fieldValue }}">
                                            @endif
                                        @endforeach
                                        <div class="grid grid-cols-2 gap-[20px]">
                                            <button type="button" @click="apply('thirty')" :aria-pressed="isActive('thirty')" :class="isActive('thirty') ? 'is-on' : ''" class="attn-range attn-turn col-span-2 focus:outline-none focus:ring-0"><span class="attn-range-title">Últimos 30 días</span><span class="attn-range-note">Lo que se ve al entrar</span></button>
                                            <button type="button" @click="apply('week')" :aria-pressed="isActive('week')" :class="isActive('week') ? 'is-on' : ''" class="attn-range attn-turn focus:outline-none focus:ring-0"><span class="attn-range-title">Esta semana</span><span class="attn-range-note">Del lunes a hoy</span></button>
                                            <button type="button" @click="apply('fortnight')" :aria-pressed="isActive('fortnight')" :class="isActive('fortnight') ? 'is-on' : ''" class="attn-range attn-turn focus:outline-none focus:ring-0"><span class="attn-range-title">Quincena</span><span class="attn-range-note">Los últimos 15 días</span></button>
                                            <button type="button" @click="apply('month')" :aria-pressed="isActive('month')" :class="isActive('month') ? 'is-on' : ''" class="attn-range attn-turn focus:outline-none focus:ring-0"><span class="attn-range-title">Este mes</span><span class="attn-range-note">Del día 1 a hoy</span></button>
                                            <button type="button" @click="apply('last-month')" :aria-pressed="isActive('last-month')" :class="isActive('last-month') ? 'is-on' : ''" class="attn-range attn-turn focus:outline-none focus:ring-0"><span class="attn-range-title">Mes pasado</span><span class="attn-range-note">El mes completo</span></button>
                                        </div>
                                        <div class="flex flex-col gap-[20px]">
                                            <label for="support-from" class="dash-label">Desde</label>
                                            <x-date-picker input-id="support-from" name="from" :value="$filters['from']" x-model="from" min="2020-01-01" :max="now()->format('Y-m-d')" placeholder="Todas las fechas" />
                                        </div>
                                        <div class="flex flex-col gap-[20px]">
                                            <label for="support-to" class="dash-label">Hasta</label>
                                            <x-date-picker input-id="support-to" name="to" :value="$filters['to']" x-model="to" min="2020-01-01" :max="now()->format('Y-m-d')" placeholder="Todas las fechas" />
                                        </div>
                                        <button type="submit" class="dash-primary focus:outline-none focus:ring-0">Filtrar movimientos</button>
                                    </form>

                                    <div class="dash-card attn-tile" style="--d: 60">
                                        <div class="grid grid-cols-2 gap-[20px]">
                                            <div class="dash-card attn-vcard">
                                                <span class="attn-tile-label">Movimientos</span>
                                                <span class="attn-tile-value">{{ $movements->total() }}</span>
                                            </div>
                                            <div class="dash-card attn-vcard">
                                                <span class="attn-tile-label">En esta página</span>
                                                <span class="attn-tile-value">{{ $movements->count() }}</span>
                                            </div>

                                            <div class="dash-card attn-vcard col-span-2">
                                                <span class="attn-tile-label">Último movimiento</span>
                                                <span class="attn-tile-value">{{ $lastMovementAt ? \Illuminate\Support\Str::ucfirst(\Carbon\Carbon::parse($lastMovementAt)->timezone(config('support.timezone', 'America/Mexico_City'))->locale('es')->isoFormat('dddd D [de] MMMM [de] YYYY, HH:mm')) : 'Aún no hay' }}</span>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </section>
                        </div>
                    </section>
                    @endif
                </main>
            </div>
        </div>

        <!-- Control de pantalla completa (igual que en Panel general, Administración, Reloj Checador y Reporte de respaldos) -->
        <div class="no-print panel-surface panel-border fixed bottom-[30px] right-[30px] z-30 hidden items-center gap-[10px] rounded-xl border px-[15px] py-[10px] shadow-[0_8px_24px_rgba(0,0,0,0.10)] lg:flex">
            <button type="button" @click="toggleFullscreen($root)" class="panel-icon-button inline-flex h-8 w-8 items-center justify-center rounded-lg outline-none focus:ring-0" :title="isFullscreen ? 'Salir de pantalla completa' : 'Pantalla completa'" :aria-label="isFullscreen ? 'Salir de pantalla completa' : 'Ver Reportes de soporte en pantalla completa'">
                <svg x-show="!isFullscreen" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M8 3H3v5M16 3h5v5M21 16v5h-5M3 16v5h5"/></svg>
                <svg x-show="isFullscreen" x-cloak class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M8 3v5H3M16 3v5h5M21 16h-5v5M3 16h5v5"/></svg>
            </button>
        </div>
    </div>
</x-app-layout>
