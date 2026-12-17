{{-- Reloj Checador (administración) con el diseño de Inicio, Organigrama y Panel General: título de 30px, secciones con
     título de 18px y descripción gris, etiquetas (chips) de 50px, tarjetas con borde gris de 1px y esquinas de 18px y 20px
     exactos entre todo. Solo cambia la presentación; la lógica vive en App\Livewire\TimeControl\Admin\AttendanceManagement. --}}
<div
    data-panel
    data-attendance-admin
    data-reloj-admin
    class="relative isolate min-h-[calc(var(--app-dvh)-123px)] w-full min-w-0 overflow-hidden text-[15px]"
    x-data="{
        viewScale: 100,
        isFullscreen: false,
        isCompact: window.innerWidth / window.appAutoScale() < 1024,
        onFullscreen: null,
        reportSearch: '',
        reportFilter: 'all',
        filterMenu: false,
        reportSearchOpened: false,
        resultUserSearch: '',
        voiceListening: false,
        voiceRecognition: null,
        selectedIds: @js(array_values(array_map('intval', $selectedReportUserIds))),
        people: @js($reportUsers->mapWithKeys(fn ($person) => [(int) $person->id => ['name' => trim($person->name.' '.$person->last_name), 'avatar' => $person->avatarUrl(), 'area' => $person->activeOrganizationalProfile?->physicalArea?->name ?? 'Sin área asignada']])),
        get selectedPeople() { return this.selectedIds.map(id => ({ id, ...(this.people[id] ?? { name: 'Persona', avatar: '' }) })); },
        removeSelected(id) { this.selectedIds = this.selectedIds.filter(selected => Number(selected) !== Number(id)); },
        allUserIds: @js($reportUsers->pluck('id')->map(fn ($id) => (int) $id)->values()->all()),

        syncSelection() {
            $wire.set('selectedReportUserIds', [...this.selectedIds], false);
        },
        selectAllUsers() {
            this.selectedIds = [...this.allUserIds];
        },
        clearAllUsers() {
            this.selectedIds = [];
        },
        areAllAreaUsersSelected(areaUserIds) {
            return areaUserIds.length > 0 && areaUserIds.every(id => this.selectedIds.includes(Number(id)));
        },
        toggleAreaUsers(areaUserIds) {
            const ids = areaUserIds.map(Number);
            if (this.areAllAreaUsersSelected(ids)) {
                this.selectedIds = this.selectedIds.filter(id => !ids.includes(Number(id)));
                return;
            }
            this.selectedIds = [...new Set([...this.selectedIds.map(Number), ...ids])];
        },

        datePicker(model) {
            return {
                open: false,
                value: model,
                cursor: new Date(),
                init() { this.setCursorFromValue(); },
                setCursorFromValue() {
                    if (!this.value) return;
                    const [year, month] = String(this.value).split('-').map(Number);
                    if (year && month) this.cursor = new Date(year, month - 1, 1);
                },
                get formattedValue() {
                    if (!this.value) return 'Selecciona una fecha';
                    const [year, month, day] = String(this.value).split('-').map(Number);
                    return new Intl.DateTimeFormat('es-MX', { day: '2-digit', month: '2-digit', year: 'numeric' }).format(new Date(year, month - 1, day));
                },
                get monthLabel() {
                    const label = new Intl.DateTimeFormat('es-MX', { month: 'long', year: 'numeric' }).format(this.cursor);
                    return label.charAt(0).toUpperCase() + label.slice(1);
                },
                get days() {
                    const first = new Date(this.cursor.getFullYear(), this.cursor.getMonth(), 1);
                    const mondayOffset = (first.getDay() + 6) % 7;
                    const start = new Date(first);
                    start.setDate(first.getDate() - mondayOffset);
                    return Array.from({ length: 42 }, (_, index) => {
                        const date = new Date(start);
                        date.setDate(start.getDate() + index);
                        return { date, currentMonth: date.getMonth() === this.cursor.getMonth() };
                    });
                },
                previousMonth() { this.cursor = new Date(this.cursor.getFullYear(), this.cursor.getMonth() - 1, 1); },
                nextMonth() { this.cursor = new Date(this.cursor.getFullYear(), this.cursor.getMonth() + 1, 1); },
                selectDate(date) {
                    const year = date.getFullYear();
                    const month = String(date.getMonth() + 1).padStart(2, '0');
                    const day = String(date.getDate()).padStart(2, '0');
                    this.value = `${year}-${month}-${day}`;
                    this.cursor = new Date(year, date.getMonth(), 1);
                    this.open = false;
                },
                isSelected(date) {
                    const year = date.getFullYear();
                    const month = String(date.getMonth() + 1).padStart(2, '0');
                    const day = String(date.getDate()).padStart(2, '0');
                    return this.value === `${year}-${month}-${day}`;
                },
                isToday(date) { return date.toDateString() === new Date().toDateString(); }
            };
        },

        timePicker(model, pickerId) {
            return {
                open: false,
                pickerId,
                value: model,
                hour: '12',
                minute: '00',
                second: '00',
                period: 'a. m.',
                popoverStyle: '',
                init() {
                    this.syncFromValue();
                    // La hora también puede cambiar desde el servidor (marca sugerida o quitada): el texto la sigue
                    this.$watch('value', () => this.syncFromValue());
                },
                syncFromValue() {
                    const parts = String(this.value || '00:00:00').split(':').map(Number);
                    const hour24 = Number.isFinite(parts[0]) ? parts[0] : 0;
                    this.hour = String((hour24 % 12) || 12).padStart(2, '0');
                    this.minute = String(Number.isFinite(parts[1]) ? parts[1] : 0).padStart(2, '0');
                    this.second = String(Number.isFinite(parts[2]) ? parts[2] : 0).padStart(2, '0');
                    this.period = hour24 >= 12 ? 'p. m.' : 'a. m.';
                },
                normalize(value, min, max) {
                    const number = Math.min(max, Math.max(min, Number.parseInt(String(value).replace(/\D/g, ''), 10) || min));
                    return String(number).padStart(2, '0');
                },
                apply() {
                    this.hour = this.normalize(this.hour, 1, 12);
                    this.minute = this.normalize(this.minute, 0, 59);
                    this.second = this.normalize(this.second, 0, 59);
                    let hour24 = Number(this.hour) % 12;
                    if (this.period === 'p. m.') hour24 += 12;
                    this.value = `${String(hour24).padStart(2, '0')}:${this.minute}:${this.second}`;
                    this.open = false;
                },
                toggle(element) {
                    this.syncFromValue();
                    if (this.open) {
                        this.open = false;
                        return;
                    }
                    const rect = element.getBoundingClientRect();
                    const width = Math.min(360, window.innerWidth - 32);
                    const left = Math.max(16, Math.min(rect.left, window.innerWidth - width - 16));
                    const bottom = Math.max(16, window.innerHeight - rect.top + 10);
                    this.popoverStyle = `left:${left}px;bottom:${bottom}px;width:${width}px`;
                    this.open = true;
                },
                get displayValue() {
                    if (! this.value) return 'Elige la hora';
                    return `${this.hour}:${this.minute}:${this.second} ${this.period}`;
                }
            };
        },


        init() {
            try {
                this.viewScale = 100;
            } catch (error) {}
            this.onFullscreen = () => { this.isFullscreen = document.fullscreenElement === this.$root; };
            document.addEventListener('fullscreenchange', this.onFullscreen);
        },
        destroy() {
            document.removeEventListener('fullscreenchange', this.onFullscreen);
        },
        async toggleFullscreen() {
            if (document.fullscreenElement === this.$root) return document.exitFullscreen();
            if (document.fullscreenElement) await document.exitFullscreen();
            await this.$root.requestFullscreen();
        },
        startVoiceSearch() {
            const SpeechRecognition = window.SpeechRecognition || window.webkitSpeechRecognition;
            if (!SpeechRecognition) return;
            if (this.voiceListening && this.voiceRecognition) {
                this.voiceRecognition.stop();
                return;
            }
            const recognition = new SpeechRecognition();
            this.voiceRecognition = recognition;
            recognition.lang = 'es-MX';
            recognition.interimResults = false;
            recognition.maxAlternatives = 1;
            recognition.onstart = () => this.voiceListening = true;
            recognition.onresult = event => this.reportSearch = event.results[0][0].transcript.trim();
            recognition.onerror = () => this.voiceListening = false;
            recognition.onend = () => {
                this.voiceListening = false;
                this.voiceRecognition = null;
            };
            recognition.start();
        }
     }"
    @resize.window.debounce.150ms="isCompact = window.innerWidth / window.appAutoScale() < 1024"
>
    <x-panel-styles />
    @include('partials.loop-video-assets')

    @include('livewire.time-control.admin.partials.dash-styles')
    @include('livewire.time-control.admin.partials.table-actions-styles')
    <style>
        /* Siete columnas con 20px por lado: si la pantalla es angosta, la tabla se desliza en lugar de encimarse */
        [data-reloj-admin] .attn-results-table.attn-days-table { min-width: 1240px; }
        [data-reloj-admin] .attn-results-table.attn-days-table .attn-mark-more { position: static; }
        /* Becarios (igual que su Manager Control): las descargas ocupan el ancho que deja el periodo (440px) y sus tarjetas
           tienen la forma de las de Inicio; debajo, el resumen del periodo llena el espacio hasta donde termina el periodo.
           Sin la columna de acciones, la tabla necesita menos ancho antes de deslizarse. */
        [data-reloj-admin] .attn-own-top > .attn-top-downloads { flex: 1 1 0; max-width: none; min-width: min(100%, 420px); }
        [data-reloj-admin] .attn-own-top > .attn-top-people { flex: 0 1 440px; max-width: 100%; }
        /* La tarjeta mide lo mismo que las de Inicio: 256px de ancho y 353.5px de alto (ilustración de 185px y texto en dos líneas) */
        [data-reloj-admin] .attn-own-top .attn-downloads { flex: none; align-content: start; grid-template-columns: repeat(auto-fill, 256px); }
        [data-reloj-admin] .attn-own-top .attn-download { min-height: 353.5px; }
        /* Mismo borde que los recuadros de abajo, el periodo y las tarjetas de Inicio (gris claro de 1px, también en oscuro) */
        [data-reloj-admin] .attn-own-top .attn-download, html.module-dark-theme [data-reloj-admin] .attn-own-top .attn-download { border-color: var(--panel-border); }
        [data-reloj-admin] .attn-own-top .attn-download-visual { flex: none; }
        /* El resumen sigue la medida de las tarjetas (hasta 256px por recuadro, cuatro por renglón) y su alto natural: no se estira a todo el ancho ni al alto del periodo */
        [data-reloj-admin] .attn-own-summary { display: grid; grid-template-columns: repeat(4, minmax(0, 256px)); gap: 20px; margin-top: 20px; align-content: start; }
        [data-reloj-admin] .attn-results-table.attn-days-table.is-own { min-width: 1085px; }
        /* Las dos pestañas de becarios («Informe» e «Historial») miden lo mismo */
        [data-reloj-admin] .attn-own-tab { width: 120px; }
        [data-reloj-admin] .attn-results-table.attn-days-table.is-own tbody tr { cursor: default; }
        /* Tabla de becarios: encabezado, jornadas y total con 40px arriba y abajo (los estilos de tablas fijan 20px y filas de 87px) */
        [data-reloj-admin] .attn-results-table.attn-days-table.is-own :is(th, td) { padding-top: 40px !important; padding-bottom: 40px !important; }
        [data-reloj-admin] .attn-results-table.attn-days-table.is-own :is(thead, tbody, tfoot) tr { height: auto !important; }
        /* Las horas decimales entre paréntesis van del mismo color que el tiempo neto */
        [data-reloj-admin] .attn-results-table.attn-days-table.is-own .attn-hours { color: inherit; }
        /* Filas vacías de la última página: mismo alto y líneas que una jornada, sin cambiar de fondo con el puntero */
        [data-reloj-admin] .attn-results-table.attn-days-table.is-own tbody tr.attn-filler-row { background: transparent !important; }
        /* Historial de becarios: el mismo formato que la tabla del informe (40px arriba y abajo, filas vacías sin fondo) */
        /* Resumen de becarios: cada etiqueta va en una sola línea (si no cabe, termina en «…» con el texto completo al pasar el puntero) */
        [data-reloj-admin] .attn-own-summary .attn-tile-label { white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        /* Historial: cada fila ya tiene dos líneas, por eso el relleno de arriba y abajo es de 20px (la tabla del informe usa 40px) */
        [data-reloj-admin] .attn-results-table.attn-history-table.is-own :is(th, td) { padding-top: 20px !important; padding-bottom: 20px !important; }
        /* …salvo el encabezado y el pie, que llevan 40px arriba y abajo como la tabla del informe */
        [data-reloj-admin] .attn-results-table.attn-history-table.is-own :is(thead th, tfoot td) { padding-top: 40px !important; padding-bottom: 40px !important; }
        /* Menú «Filtrar datos» de becarios: todo con la misma letra (15px) y la opción elegida en azul fuerte y negritas */
        [data-reloj-admin] .attn-filter-menu.is-own .attn-filter-label { font-size: 15px; }
        [data-reloj-admin] .attn-filter-menu.is-own .attn-filter-option[aria-selected="true"] { color: #1d4ed8; font-weight: 600; }
        html.module-dark-theme [data-reloj-admin] .attn-filter-menu.is-own .attn-filter-option[aria-selected="true"] { color: #60a5fa; }
        [data-reloj-admin] .attn-results-table.attn-history-table.is-own :is(thead, tbody, tfoot) tr { height: auto !important; }
        [data-reloj-admin] .attn-results-table.attn-history-table.is-own .attn-history-filler tr { background: transparent !important; }

        /* Animación cíclica: un fondo gris suave pasa de un elemento al siguiente, como una ola. Para que sea fluida:
           - solo se anima la opacidad de una capa encima (::before) con su propia capa (will-change), que la mueve la tarjeta
             gráfica sin repintar ni depender del resto de la página (videos, mensajes, Livewire);
           - cada elemento se enciende y se apaga despacio (0.9s y 1.5s) y se cruza con el siguiente, sin saltos;
           - los retrasos son negativos: al abrir la página todos ya van a su ritmo, nadie espera apagado.
           Periodo: 4 atajos (6s). Resumen: 8 recuadros (12s). Tabla: las 5 jornadas de la página (7.5s). Cada turno dura 1.5s. */
        [data-reloj-admin] .attn-own-top .attn-turn::before,
        [data-reloj-admin] .attn-own-summary .attn-turn::before,
        [data-reloj-admin] .attn-days-table.is-own tbody tr.attendance-row > td::before,
        [data-reloj-admin] .attn-history-table.is-own tbody tr.attendance-row > td::before {
            will-change: opacity; backface-visibility: hidden;
            animation-timing-function: ease-in-out; animation-iteration-count: infinite; animation-fill-mode: both;
        }
        [data-reloj-admin] .attn-own-top .attn-range.attn-turn::before { animation-name: attn-own-wave-4; animation-duration: 6s; animation-delay: calc((var(--i, 0) - 4) * 1.5s); }
        [data-reloj-admin] .attn-own-summary .attn-turn::before { animation-name: attn-own-wave-8; animation-duration: 12s; animation-delay: calc((var(--i, 0) - 8) * 1.5s); }
        @keyframes attn-own-wave-4 { 0% { opacity: 0; } 15% { opacity: 1; } 40% { opacity: 0; } 100% { opacity: 0; } }
        @keyframes attn-own-wave-8 { 0% { opacity: 0; } 7.5% { opacity: 1; } 20% { opacity: 0; } 100% { opacity: 0; } }
        /* Tabla: la capa va dentro de cada celda (debajo del texto y sin tapar la línea de arriba); en las filas rojas solo suma un tinte */
        [data-reloj-admin] :is(.attn-days-table, .attn-history-table).is-own tbody tr.attendance-row > td { position: relative; isolation: isolate; }
        [data-reloj-admin] :is(.attn-days-table, .attn-history-table).is-own tbody tr.attendance-row > td::before {
            content: ''; position: absolute; inset: 1px 0 0; z-index: -1; pointer-events: none; opacity: 0;
            background: color-mix(in srgb, var(--panel-text) 5%, transparent);
            animation-name: attn-own-wave-5; animation-duration: 7.5s; animation-delay: calc((var(--i, 0) - 5) * 1.5s);
        }
        @keyframes attn-own-wave-5 { 0% { opacity: 0; } 12% { opacity: 1; } 32% { opacity: 0; } 100% { opacity: 0; } }
        [data-reloj-admin] :is(.attn-days-table, .attn-history-table).is-own tbody tr.attendance-row:hover > td::before { animation-play-state: paused; }
        @media (prefers-reduced-motion: reduce) {
            [data-reloj-admin] .attn-own-top .attn-turn::before, [data-reloj-admin] .attn-own-summary .attn-turn::before,
            [data-reloj-admin] :is(.attn-days-table, .attn-history-table).is-own tbody tr.attendance-row > td::before { animation: none; }
        }
    </style>

    {{-- Sin alto fijado por JavaScript: se quedaba con la medida de antes de ocultar las demás páginas de personas y dejaba un hueco al final --}}
    <div class="w-full">
        <div x-ref="scaled" class="origin-top-left" :style="isCompact ? 'width:100%;transform:none' : 'width:' + (10000 / viewScale) + '%;transform:scale(' + (viewScale / 100) + ')'">
            <div class="flex w-full flex-col gap-[50px] p-[20px] sm:p-[50px]">

                @if (session()->has('message'))
                    <div class="panel-surface panel-tone-green rounded-xl border p-[20px]" style="border-color: currentColor">
                        {{ session('message') }}
                    </div>
                @endif

                @if (session()->has('error') || $errors->any())
                    @teleport('body')
                        <div
                            data-panel
                            wire:key="attendance-error-toast-{{ $errorToastVersion }}-{{ md5((string) (session('error') ?: $errors->first())) }}"
                            x-data="{ visible: true }"
                            x-init="setTimeout(() => visible = false, 4500)"
                            x-show="visible"
                            x-transition:enter="transition ease-out duration-200"
                            x-transition:enter-start="opacity-0 -translate-y-3"
                            x-transition:enter-end="opacity-100 translate-y-0"
                            x-transition:leave="transition ease-in duration-200"
                            x-transition:leave-start="opacity-100 translate-y-0"
                            x-transition:leave-end="opacity-0 -translate-y-3"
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

                {{-- Botón antiguo oculto (se conserva por compatibilidad con atajos que lo buscan por id) --}}
                <div class="admin-attendance-topbar hidden">
                    <button id="attendance-header-download" type="button" wire:click="export('pdf')" wire:loading.attr="disabled" @disabled(! $searched)>Descargar PDF</button>
                    <button type="button" disabled aria-disabled="true">Imprimir</button>
                </div>

                {{-- Cabecera como Inicio y Panel General: título de 30px y descripción con la guía a la izquierda; las tres secciones a la derecha --}}
                <section class="dash-hero">
                    <div class="min-w-0">
                        <h1 class="dash-title">Reloj Checador</h1>
                        @if ($ownMode)
                            <p class="dash-sub">Tus marcas del checador · <a href="{{ route('section.guide', 'reloj-checador') }}" title="Descargar la guía del Reloj Checador en PDF" class="dash-link focus:outline-none focus:ring-0">Descargar guía PDF</a></p>
                        @else
                            <p class="dash-sub">Marcas, ajustes por día y exportación · <a href="{{ route('section.guide', 'reloj-checador-admin') }}" title="Descargar la guía del Reloj Checador de administración en PDF" class="dash-link focus:outline-none focus:ring-0">Descargar guía PDF</a></p>
                        @endif
                    </div>
                    {{-- Becarios: solo dos apartados. «Informe» junta las descargas, el periodo y la tabla de jornadas. --}}
                    @if ($ownMode)
                        <nav class="dash-meta" aria-label="Secciones del informe">
                            <button type="button" wire:click="showResultsSection"
                                    aria-selected="{{ $reportSection === 'results' ? 'true' : 'false' }}" @if ($reportSection === 'results') aria-current="page" @endif
                                    class="dash-chip attn-own-tab {{ $reportSection === 'results' ? 'is-on' : '' }} focus:outline-none focus:ring-0">Informe</button>
                            <button type="button" wire:click="showHistorySection"
                                    aria-selected="{{ $reportSection === 'history' ? 'true' : 'false' }}" @if ($reportSection === 'history') aria-current="page" @endif
                                    class="dash-chip attn-own-tab {{ $reportSection === 'history' ? 'is-on' : '' }} focus:outline-none focus:ring-0">Historial</button>
                        </nav>
                    @else
                    <nav class="dash-meta" aria-label="Secciones del informe">
                        <button type="button" wire:click="showPreparationSection"
                                aria-selected="{{ $reportSection === 'prepare' ? 'true' : 'false' }}" @if ($reportSection === 'prepare') aria-current="page" @endif
                                class="dash-chip {{ $reportSection === 'prepare' ? 'is-on' : '' }} focus:outline-none focus:ring-0">Preparar informe</button>
                        <button type="button" @click="syncSelection(); $wire.showResultsSection()"
                                aria-selected="{{ $reportSection === 'results' ? 'true' : 'false' }}" @if ($reportSection === 'results') aria-current="page" @endif
                                class="dash-chip {{ $reportSection === 'results' ? 'is-on' : '' }} focus:outline-none focus:ring-0">Ver resultados</button>
                        <button type="button" wire:click="showHistorySection"
                                aria-selected="{{ $reportSection === 'history' ? 'true' : 'false' }}" @if ($reportSection === 'history') aria-current="page" @endif
                                class="dash-chip {{ $reportSection === 'history' ? 'is-on' : '' }} focus:outline-none focus:ring-0">Historial de cambios</button>
                    </nav>
                    @endif
                </section>

                {{-- Generar informe con la estructura de Inicio y Panel General: a la izquierda las personas en una lista (como
                     «En línea ahora»), agrupadas por área; al costado (400px) el periodo, el resumen y el botón para generar. --}}
                @if ($reportSection === 'prepare')
                    @php
                        $prepareGroups = $reportUsers->groupBy(fn ($user) => $user->activeOrganizationalProfile?->physicalArea?->name ?? 'Sin área asignada');
                    @endphp
                    <div class="attn-prepare-card grid items-start gap-[50px] xl:grid-cols-[minmax(0,1fr)_440px]">
                        <section aria-label="Personas del informe" class="min-w-0">
                            {{-- Al asignar un ID, la persona entra a «Marcar a todos» sin recargar la página --}}
                            <span hidden wire:key="attendance-people-{{ md5($reportUsers->pluck('id')->join(',')) }}"
                                  x-init="allUserIds = @js($reportUsers->pluck('id')->map(fn ($id) => (int) $id)->values()->all()); people = @js($reportUsers->mapWithKeys(fn ($person) => [(int) $person->id => ['name' => trim($person->name.' '.$person->last_name), 'avatar' => $person->avatarUrl(), 'area' => $person->activeOrganizationalProfile?->physicalArea?->name ?? 'Sin área asignada']]))"></span>
                            <div class="dash-head">
                                <div class="min-w-0">
                                    <h2 class="dash-h2">Personas</h2>
                                    <p class="dash-muted">Marca a quién quieres incluir buscando por su nombre, ID o área, o usando el filtro.</p>
                                </div>
                            </div>

                            {{-- Buscador y, a su lado, cuántas personas van marcadas --}}
                            <div class="mb-[20px] flex flex-wrap items-center gap-[15px]">
<div class="relative min-w-0 flex-1 basis-[260px]" @click.outside="filterMenu = false" @keydown.escape.stop="filterMenu = false">
                                <svg class="pointer-events-none absolute left-[20px] top-1/2 h-[15px] w-[15px] -translate-y-1/2 text-[var(--dash-muted)]" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="m21 21-4.35-4.35m2.35-5.65a8 8 0 1 1-16 0 8 8 0 0 1 16 0Z"/></svg>
                                <input type="search" x-model="reportSearch" autocomplete="off"
                                       @focus="if (!reportSearchOpened) { reportSearch = ''; reportSearchOpened = true }"
                                       placeholder="Buscar persona, ID o área..."
                                       aria-label="Buscar colaborador, ID o área"
                                       class="dash-field w-full pl-[50px] pr-[60px] leading-none focus:ring-0">
                                {{-- Filtro: marcar o quitar a todos y elegir qué personas se ven --}}
                                <button type="button" @click="filterMenu = ! filterMenu" :aria-expanded="filterMenu" aria-haspopup="listbox" title="Filtrar y seleccionar" aria-label="Filtrar y seleccionar"
                                        class="attn-filter-btn focus:outline-none focus:ring-0" :class="reportFilter !== 'all' ? 'is-active' : ''">
                                    <svg class="h-[18px] w-[18px]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M3 5h18l-7 8v5l-4 2v-7L3 5z" /></svg>
                                </button>
                                <div x-show="filterMenu" x-cloak x-transition.opacity.duration.150ms class="attn-filter-menu" role="listbox" aria-label="Filtrar y seleccionar">
                                    <span class="attn-filter-label">Mostrar</span>
                                    <button type="button" role="option" :aria-selected="reportFilter === 'all'" @click="reportFilter = 'all'; filterMenu = false" class="attn-filter-option focus:outline-none focus:ring-0"><span>Todos</span><svg x-show="reportFilter === 'all'" x-cloak class="h-[15px] w-[15px]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m5 13 4 4L19 7" /></svg></button>
                                    <button type="button" role="option" :aria-selected="reportFilter === 'on'" @click="reportFilter = 'on'; filterMenu = false" class="attn-filter-option focus:outline-none focus:ring-0"><span>Marcados</span><svg x-show="reportFilter === 'on'" x-cloak class="h-[15px] w-[15px]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m5 13 4 4L19 7" /></svg></button>
                                    <button type="button" role="option" :aria-selected="reportFilter === 'off'" @click="reportFilter = 'off'; filterMenu = false" class="attn-filter-option focus:outline-none focus:ring-0"><span>Sin marcar</span><svg x-show="reportFilter === 'off'" x-cloak class="h-[15px] w-[15px]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m5 13 4 4L19 7" /></svg></button>
                                    @if ($unlinkedUsers->isNotEmpty())
                                        <button type="button" role="option" :aria-selected="reportFilter === 'noid'" @click="reportFilter = 'noid'; filterMenu = false" class="attn-filter-option focus:outline-none focus:ring-0"><span>Sin ID del checador</span><svg x-show="reportFilter === 'noid'" x-cloak class="h-[15px] w-[15px]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m5 13 4 4L19 7" /></svg></button>
                                    @endif
                                    <span class="attn-filter-label">Seleccionar</span>
                                    <button type="button" @click="selectAllUsers()" @mouseup="filterMenu = false" class="attn-filter-option focus:outline-none focus:ring-0"><span>Marcar a todos</span></button>
                                    <button type="button" @click="clearAllUsers()" @mouseup="filterMenu = false" class="attn-filter-option focus:outline-none focus:ring-0"><span>Quitar a todos</span></button>
                                </div>
                            </div>
                                <span class="dash-chip shrink-0" x-text="selectedIds.length + ' de {{ $reportUsers->count() }} marcadas'">{{ count($selectedReportUserIds) }} de {{ $reportUsers->count() }} marcadas</span>
                                @if ($unlinkedUsers->isNotEmpty())
                                    <button type="button" @click="reportFilter = reportFilter === 'noid' ? 'all' : 'noid'" :aria-pressed="reportFilter === 'noid'" :class="reportFilter === 'noid' ? 'is-on' : ''"
                                            class="dash-chip shrink-0 focus:outline-none focus:ring-0" title="Ver a quienes les falta su ID del checador">{{ $unlinkedUsers->count() }} sin ID</button>
                                @endif
                            </div>

                            <div class="flex flex-col gap-[20px]">
                                @forelse ($prepareGroups as $areaName => $areaUsers)
                                    @php
                                        $areaIds = $areaUsers->pluck('id')->map(fn ($id) => (int) $id)->values()->all();
                                    @endphp
                                    <div class="dash-feed" x-show="reportFilter !== 'noid' && (reportSearch === '' || @js(strtolower($areaName.' '.$areaUsers->map(fn ($user) => trim($user->name.' '.$user->last_name).' '.$user->employee_id)->join(' '))).includes(reportSearch.toLowerCase())) && (reportFilter === 'all' || @js($areaIds).some(id => (reportFilter === 'on') === selectedIds.includes(id)))">
                                        {{-- Encabezado del área: su casilla marca o quita a todas sus personas --}}
                                        <div class="attn-area-row">
                                            <span class="min-w-0 flex-1">
                                                <span class="dash-t dash-card-title truncate">{{ $areaName }}</span>
                                                <span class="dash-t dash-card-text">
                                                    <span x-text="@js($areaIds).filter(id => selectedIds.includes(id)).length"></span> de {{ count($areaIds) }} {{ count($areaIds) === 1 ? 'persona' : 'personas' }}
                                                </span>
                                            </span>
                                            <button type="button"
                                                    @click="toggleAreaUsers(@js($areaIds))"
                                                    :aria-checked="areAllAreaUsersSelected(@js($areaIds))"
                                                    role="checkbox" class="dash-check focus:outline-none focus:ring-0"
                                                    :class="areAllAreaUsersSelected(@js($areaIds)) ? 'is-on' : ''"
                                                    aria-label="Seleccionar a todos los colaboradores de {{ $areaName }}">
                                                <svg x-show="areAllAreaUsersSelected(@js($areaIds))" class="h-3 w-3" viewBox="0 0 20 20" fill="none" stroke="currentColor" aria-hidden="true"><path d="m4 10 4 4 8-8" stroke-linecap="round" stroke-linejoin="round" stroke-width="2.6" /></svg>
                                            </button>
                                        </div>
                                        <div class="attn-pair-grid">
                                        @foreach ($areaUsers as $reportUser)
                                            @php
                                                $reportUserSearch = strtolower(trim($reportUser->name.' '.$reportUser->last_name).' '.$reportUser->employee_id.' '.$areaName);
                                            @endphp
                                            <div x-show="(reportSearch === '' || @js($reportUserSearch).includes(reportSearch.toLowerCase())) && (reportFilter === 'all' || (reportFilter === 'on') === selectedIds.includes({{ (int) $reportUser->id }}))" class="attendance-pick dash-feed-row cursor-pointer" role="button" tabindex="0" @click="Livewire.dispatch('open-user-ficha', { userId: {{ $reportUser->id }}, section: 'clock' })" @keydown.enter.prevent="Livewire.dispatch('open-user-ficha', { userId: {{ $reportUser->id }}, section: 'clock' })" aria-label="Abrir la ficha (Checador) de {{ trim($reportUser->name.' '.$reportUser->last_name) }}">
                                                <div class="flex min-w-0 flex-1 items-center gap-[20px]">
                                                    <img src="{{ $reportUser->avatarUrl() }}" alt="" class="dash-feed-avatar attn-person-avatar" loading="lazy">
                                                    <span class="min-w-0 flex-1">
                                                        <span class="dash-t dash-card-title attn-person-name" title="{{ trim($reportUser->name.' '.$reportUser->last_name) }}">{{ trim($reportUser->name.' '.$reportUser->last_name) }}</span>
                                                        <span class="dash-card-text attn-person-id">ID {{ $reportUser->employee_id }}</span>
                                                    </span>
                                                    <label for="attendance-pick-{{ $reportUser->id }}" @click.stop class="attn-pick-check relative inline-flex shrink-0 cursor-pointer items-center justify-center" title="Incluir en el informe">
                                                        <input id="attendance-pick-{{ $reportUser->id }}" type="checkbox" x-model.number="selectedIds" value="{{ $reportUser->id }}" class="dash-check-input peer h-4 w-4 cursor-pointer appearance-none focus:outline-none focus:ring-0">
                                                        <svg class="pointer-events-none absolute h-3 w-3 text-[var(--panel-surface)] opacity-0 peer-checked:opacity-100" viewBox="0 0 20 20" fill="none" stroke="currentColor" aria-hidden="true"><path d="m4 10 4 4 8-8" stroke-linecap="round" stroke-linejoin="round" stroke-width="2.6" /></svg>
                                                    </label>
                                                </div>
                                            </div>
                                        @endforeach
                                        </div>
                                    </div>
                                @empty
                                    <div class="dash-card" x-show="reportFilter !== 'noid'"><span class="dash-t dash-card-text !mt-0">No hay colaboradores con ID de checador asignado.</span></div>
                                @endforelse

                                {{-- Sin ID: no entran a los informes hasta asignárselo; abren la misma ficha del Organigrama --}}
                                @if ($unlinkedUsers->isNotEmpty())
                                    @php
                                        $unlinkedSearch = fn ($person) => mb_strtolower(trim($person->name.' '.$person->last_name).' '.($person->activeOrganizationalProfile?->physicalArea?->name ?? 'Sin área asignada').' sin id');
                                    @endphp
                                    <div class="dash-feed" wire:key="attendance-unlinked" x-show="(reportFilter === 'all' || reportFilter === 'noid') && (reportSearch === '' || @js($unlinkedUsers->map($unlinkedSearch)->values()).some(text => text.includes(reportSearch.toLowerCase())))">
                                        <div class="attn-area-row">
                                            <span class="min-w-0 flex-1">
                                                <span class="dash-t dash-card-title truncate">Sin ID del checador</span>
                                                <span class="dash-t dash-card-text">{{ $unlinkedUsers->count() }} {{ $unlinkedUsers->count() === 1 ? 'persona' : 'personas' }}. Asígnales su ID para incluirlas en los informes.</span>
                                            </span>
                                        </div>
                                        <div class="attn-pair-grid">
                                        @foreach ($unlinkedUsers as $unlinkedUser)
                                            @php
                                                $unlinkedName = trim($unlinkedUser->name.' '.$unlinkedUser->last_name);
                                            @endphp
                                            <div x-show="reportSearch === '' || @js($unlinkedSearch($unlinkedUser)).includes(reportSearch.toLowerCase())" wire:key="attendance-unlinked-{{ $unlinkedUser->id }}"
                                                 class="attendance-pick dash-feed-row cursor-pointer" role="button" tabindex="0" @click="Livewire.dispatch('open-user-ficha', { userId: {{ $unlinkedUser->id }}, section: 'clock' })" @keydown.enter.prevent="Livewire.dispatch('open-user-ficha', { userId: {{ $unlinkedUser->id }}, section: 'clock' })" aria-label="Asignar el ID del checador a {{ $unlinkedName }}">
                                                <div class="flex min-w-0 flex-1 items-center gap-[20px]">
                                                    <img src="{{ $unlinkedUser->avatarUrl() }}" alt="" class="dash-feed-avatar attn-person-avatar" loading="lazy">
                                                    <span class="min-w-0 flex-1">
                                                        <span class="dash-t dash-card-title attn-person-name" title="{{ $unlinkedName }}">{{ $unlinkedName }}</span>
                                                        <span class="dash-card-text attn-person-id">Sin ID</span>
                                                    </span>
                                                    <span class="attn-pick-check inline-flex shrink-0 items-center justify-center" title="Asignar ID del checador" aria-hidden="true">
                                                        <x-hugeicons-add-01 class="h-[15px] w-[15px]" />
                                                    </span>
                                                </div>
                                            </div>
                                        @endforeach
                                        </div>
                                    </div>
                                @endif
                            </div>
                        </section>

                        {{-- Costado: el periodo, lo que se va a incluir y el botón --}}
                        @include('livewire.time-control.admin.partials.attendance-period', ['periodClass' => 'xl:sticky xl:top-[20px]'])
                    </div>
                @endif

                {{-- Becarios: el «Informe» se ve siempre (con su periodo al costado), aunque aún no haya jornadas consultadas --}}
                @if ($reportSection === 'results' && ($selectionReportIsCurrent || $ownMode))
                    @php
                        $attendanceReportActions = [
                            'individual' => ['label' => 'Reporte individual', 'description' => 'Información de una persona.', 'video' => 'proteccion-cuenta', 'enabled' => count($reportedUserIds) === 1],
                            'group' => ['label' => 'Reporte grupal', 'description' => 'Información de los seleccionados.', 'video' => 'compartir-archivo', 'enabled' => count($reportedUserIds) > 1],
                            'general' => ['label' => 'Reporte general', 'description' => 'Consolidado del periodo.', 'video' => 'panel-movil', 'mirror' => true, 'enabled' => count($reportedUserIds) > 1],
                        ];
                        // Becarios: solo su reporte, y solo cuando el periodo elegido ya se consultó
                        if ($ownMode) {
                            $attendanceReportActions = ['individual' => ['label' => 'Reporte del periodo', 'description' => 'Descarga en PDF tus jornadas del periodo.', 'video' => 'proteccion-cuenta', 'enabled' => $selectionReportIsCurrent && count($reportedUserIds) === 1],
                                // Un clic: los últimos 15 días (el mismo rango que el atajo «Quincena»), sin tener que generar el informe antes
                                'fortnight' => ['label' => 'Reporte de la quincena', 'description' => 'Descarga en PDF tus últimos 15 días.', 'video' => 'compartir-archivo', 'call' => 'exportFortnightReport', 'enabled' => $selectedReportUserIds !== []]];
                        }
                    @endphp
                    @php
                        $activeReportUser = $reportedUsers->firstWhere('id', $activeReportUserId);
                        $peoplePagerList = view('livewire.time-control.admin.partials.people-page-list')->render();
                        // Cada cifra en una caja del mismo ancho (en Poppins un «1» mide menos que un «0»): así horas e importes
                        // quedan alineados de una fila a otra, igual que en la tabla de becarios.
                        $digits = fn ($value) => preg_replace('/\d/', '<span class="attn-dg">$0</span>', e((string) $value));
                        $longPeriodDate = fn ($date) => \Carbon\Carbon::parse($date)->locale('es')->isoFormat('dddd D [de] MMMM [de] YYYY');
                        $resultPeriod = $from === $to ? 'del '.$longPeriodDate($from) : 'del '.$longPeriodDate($from).' al '.$longPeriodDate($to);
                    @endphp
                    @php
                        $reportedIdList = $reportedUsers->pluck('id')->map(fn ($id) => (int) $id)->values();
                        $activeReportIndex = $reportedIdList->search((int) $activeReportUserId);
                        $reportedCount = $reportedIdList->count();
                        $previousReportUserId = $activeReportIndex !== false && $reportedCount >= 3 ? $reportedIdList[($activeReportIndex - 1 + $reportedCount) % $reportedCount] : null;
                        $nextReportUserId = $activeReportIndex !== false && $reportedCount >= 3 ? $reportedIdList[($activeReportIndex + 1) % $reportedCount] : null;
                        $previousReportUser = $previousReportUserId ? $reportedUsers->firstWhere('id', $previousReportUserId) : null;
                        $nextReportUser = $nextReportUserId ? $reportedUsers->firstWhere('id', $nextReportUserId) : null;
                    @endphp
                    <div class="attn-prepare-card grid items-start gap-[50px]">
                    {{-- Arriba: las descargas y, a su lado, las personas del informe (si no caben, bajan a su propio renglón) --}}
                    <div class="attn-top {{ $ownMode ? 'attn-own-top' : '' }}">
                    <section aria-label="Descargar informe" class="attn-top-downloads">
                        <div class="dash-head">
                            <div class="min-w-0">
                                <h2 class="dash-h2">Descargar informe</h2>
                                <p class="dash-muted">{{ $ownMode ? 'Descarga en PDF tus jornadas del periodo consultado.' : 'Descarga en PDF el informe individual, de las seleccionadas o de todo el periodo.' }}</p>
                            </div>
                        </div>
                        {{-- Descargas con el diseño de las tarjetas de Inicio: animación arriba, título, nota y la acción en verde al pie, a 20px --}}
                        <div class="attn-downloads grid grid-cols-[repeat(auto-fill,minmax(190px,1fr))] gap-[20px]">
                            @foreach ($attendanceReportActions as $mode => $action)
                                <button type="button" wire:key="attendance-download-{{ $mode }}" wire:click="{{ $action['call'] ?? "exportSelectionReport('".$mode."')" }}"
                                        @disabled(! $action['enabled'])
                                        class="dash-card attn-download min-w-0 focus:outline-none focus:ring-0" style="--d: {{ 80 + $loop->index * 60 }}">
                                    <x-loop-video :name="$action['video']" class="attn-download-visual {{ ($action['mirror'] ?? false) ? 'is-mirrored' : '' }}" />
                                    <span class="dash-t dash-card-title truncate">{{ $action['label'] }}</span>
                                    <span class="dash-t dash-card-text attn-download-text">{{ $action['description'] }}</span>
                                    <span class="attn-download-foot"><span>Descargar</span></span>
                                </button>
                            @endforeach
                        </div>
                        @if ($ownMode)
                            @php
                                $ownMoney = fn ($value) => (float) str_replace(['$', ','], '', (string) $value);
                                // Promedio por día: el tiempo neto del periodo entre los días con marcas
                                preg_match('/(\d+)h (\d+)m (\d+)s/', (string) ($totalsFooter['tiempo'] ?? ''), $ownTime);
                                $ownSeconds = $ownTime ? (int) $ownTime[1] * 3600 + (int) $ownTime[2] * 60 + (int) $ownTime[3] : 0;
                                $ownAverage = count($payrollRows) > 0 ? intdiv($ownSeconds, count($payrollRows)) : 0;
                                $ownStats = [
                                    ['Tiempo neto', $totalsFooter['tiempo'] ?? '00h 00m 00s'],
                                    ['Días con marcas', (string) count($payrollRows)],
                                    ['Pago por horas', $totalsFooter['pago_h'] ?? '$0.00'],
                                    ['Total', $totalsFooter['general'] ?? '$0.00'],
                                    ['Horas decimales', $totalsFooter['decimal'] ?? '0.00'],
                                    ['Comida + bono', '$'.number_format($ownMoney($totalsFooter['comida'] ?? 0) + $ownMoney($totalsFooter['bonos'] ?? 0), 2)],
                                    ['Promedio por día', sprintf('%02dh %02dm %02ds', intdiv($ownAverage, 3600), intdiv($ownAverage % 3600, 60), $ownAverage % 60)],
                                    ['Días por revisar', (string) collect($payrollRows)->where('requiere_revision', true)->count()],
                                ];
                            @endphp
                            {{-- Becarios: resumen del periodo consultado debajo de la tarjeta, hasta donde termina el periodo --}}
                            <div class="attn-own-summary" aria-label="Resumen del periodo" data-testid="own-summary">
                                @foreach ($ownStats as [$statLabel, $statValue])
                                    <div class="dash-card attn-vcard attn-turn" style="--i: {{ $loop->index }}">
                                        <span class="attn-tile-label" title="{{ $statLabel }}">{{ $statLabel }}</span>
                                        <span class="attn-tile-value">{!! $digits($statValue) !!}</span>
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    </section>

                    @if ($ownMode)
                        @include('livewire.time-control.admin.partials.attendance-period', ['periodClass' => 'attn-top-people'])
                    @else
                    <section aria-label="Personas del informe" class="attn-top-people">
                        <div class="dash-head">
                            <div class="min-w-0">
                                <h2 class="dash-h2">Personas del informe</h2>
                                <p class="dash-muted">Elige de quién quieres ver las jornadas.</p>
                            </div>
                        </div>
                            {{-- Personas del informe en páginas de 6 tarjetas del mismo tamaño (dos columnas de tres) (si faltan, lugares vacíos del mismo tamaño) y,
                                 abajo, el menú de páginas para saltar directo sin pasar una por una. La consultada lleva borde negro. --}}
                            @php
                                $peoplePages = $reportedUsers->values()->chunk(6)->values();
                                $peoplePageCount = max(1, $peoplePages->count());
                                $activePeoplePage = $activeReportIndex !== false ? intdiv((int) $activeReportIndex, 6) : 0;
                            @endphp
                            <div class="attn-people" wire:key="report-people-{{ md5($reportedIdList->implode(',')) }}" x-data="{
                                page: {{ $activePeoplePage }},
                                pages: {{ $peoplePageCount }},
                                {{ $peoplePagerList }}
                            }">
                                <div class="attn-people-grid">
                                    @foreach ($peoplePages as $pageIndex => $pagePeople)
                                        @foreach ($pagePeople as $barUser)
                                            <button type="button" x-show="page === {{ $pageIndex }}" wire:click="selectReportUser({{ $barUser->id }})" wire:key="report-person-{{ $barUser->id }}"
                                                    class="attn-person-card attn-turn {{ $activeReportUserId === $barUser->id ? 'is-on' : '' }} focus:outline-none focus:ring-0"
                                                    @if ($activeReportUserId === $barUser->id) aria-current="true" @endif
                                                    title="{{ trim($barUser->name.' '.$barUser->last_name) }}">
                                                <img src="{{ $barUser->avatarUrl() }}" alt="" class="dash-feed-avatar attn-person-avatar" loading="lazy">
                                                <span class="flex min-w-0 flex-1 flex-col gap-[20px] text-left">
                                                    <span class="attn-person-current-name truncate">{{ trim($barUser->name.' '.$barUser->last_name) }}</span>
                                                    <span class="attn-person-current-id">ID {{ $barUser->employee_id }}</span>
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
                    @endif
                    </div>

                    {{-- Debajo: el informe con su tabla --}}
                    <section aria-label="Informe de asistencia" class="min-w-0">
                        <div class="dash-head">
                            <div class="min-w-0">
                                <h2 class="dash-h2">Informe de asistencia</h2>
                                <p class="dash-muted">Jornadas {{ $resultPeriod }}.</p>
                            </div>
                            @unless ($ownMode)
                            <div class="dash-meta">
                                <button type="button" wire:click="openAddDay" wire:loading.attr="disabled" wire:target="openAddDay" class="dash-chip crono-add focus:outline-none focus:ring-0" title="Agregar un día que el reloj no registró">
                                    <x-hugeicons-add-01 class="h-[15px] w-[15px]" aria-hidden="true" />
                                    <span>Agregar jornada</span>
                                </button>
                            </div>
                            @endunless
                        </div>

                            {{-- Tabla de jornadas con la estructura de la de becarios (tabla real con columnas fijas y pie de totales): crece con
                                 las jornadas, sin scroll vertical. Al hacer clic en una fila se abre el panel de la jornada (Editar / Eliminar). --}}
                            {{-- Las jornadas van de cuatro en cuatro, con el menú de páginas centrado abajo (solo si hay más de cuatro); el pie sigue sumando todas.
                                 Al cambiar de persona, de fechas o de número de jornadas se vuelve a la primera página --}}
                            {{-- Becarios: de cinco en cinco; en la última página, los lugares que faltan quedan como filas vacías del mismo alto --}}
                            @php
                                $daysPerPage = $ownMode ? 5 : 4;
                                $dayCount = count($payrollRows);
                                $fillerRows = $ownMode && $dayCount > 0 ? ($daysPerPage - $dayCount % $daysPerPage) % $daysPerPage : 0;
                                $lastDayPage = max(0, (int) ceil($dayCount / $daysPerPage) - 1);
                            @endphp
                            <div class="flex flex-col gap-[20px]" wire:key="attendance-days-{{ $activeReportUserId }}-{{ $from }}-{{ $to }}-{{ count($payrollRows) }}"
                                 x-data="{ page: 0, pages: {{ max(1, (int) ceil($dayCount / $daysPerPage)) }}, {{ view('livewire.time-control.admin.partials.people-page-list')->render() }} }">
                            <div class="dash-card attn-results-card min-w-0 !p-0">
                                <div x-ref="attendanceTableBody" class="attendance-scrollbar attn-results-scroll overflow-x-auto">
                                    @php
                                        $rowBalloon = view('livewire.time-control.admin.partials.row-balloon-state')->render();
                                    @endphp
                                    <table class="attn-results-table attn-days-table{{ $ownMode ? ' is-own' : '' }}">
                                        <colgroup>
                                            {{-- En porcentaje: Marcas la más ancha, Tiempo después; Acciones fija para sus dos botones (los becarios no la tienen) --}}
                                            @if ($ownMode)
                                                {{-- Becarios: la fecha va completa («Martes 16 de diciembre de 2026»), por eso su columna es más ancha --}}
                                                <col style="width: 24%;"><col style="width: 28%;"><col style="width: 14%;">
                                                <col style="width: 11%;"><col style="width: 11%;"><col style="width: 12%;">
                                            @else
                                            <col style="width: 10%;">
                                            <col style="width: 30%;">
                                            <col style="width: 17%;">
                                            <col style="width: 10%;"><col style="width: 11.5%;"><col style="width: 10%;">
                                            @endif
                                            @unless ($ownMode)
                                                <col style="width: 155px;">
                                            @endunless
                                        </colgroup>
                                        <thead>
                                            <tr>
                                                @foreach (['Fecha' => '', 'Marcas / Chequeos' => '', 'Tiempo neto (horas)' => 'attn-num', ($ownMode ? 'Pago por horas' : 'Pago base') => 'attn-num', 'Comida + bono' => 'attn-num', 'Total del día' => 'attn-num'] + ($ownMode ? [] : ['Acciones' => 'crono-edit-cell']) as $heading => $headingClass)
                                                    <th scope="col" class="{{ $headingClass }}">{{ $heading }}</th>
                                                @endforeach
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @forelse ($payrollRows as $row)
                                                @php
                                                    $rowClass = '';
                                                    if ($row['excluded'] ?? false) {
                                                        $rowClass = 'attendance-row-excluded';
                                                    } elseif ($row['modified_individual'] ?? false) {
                                                        $rowClass = 'attendance-row-modified';
                                                    } elseif ($row['requiere_revision'] ?? false) {
                                                        $rowClass = 'attendance-row-review';
                                                    }
                                                    $attendanceMarks = array_values(array_filter(array_map('trim', explode(',', (string) $row['detalles_marcas']))));
                                                    $money = fn ($value) => (float) str_replace(['$', ','], '', (string) $value);
                                                    $foodAndBonus = '$'.number_format($money($row['comida']) + $money($row['bono']), 2);
                                                    $longDate = \Illuminate\Support\Str::ucfirst(\Carbon\Carbon::parse($row['fecha'])->locale('es')->isoFormat('dddd D [de] MMMM [de] YYYY'));
                                                @endphp
                                                <tr class="attendance-row {{ $rowClass }}" wire:key="attendance-day-{{ $row['fecha'] }}" @if ($ownMode) style="--i: {{ $loop->index % $daysPerPage }}" @endif
                                                    @unless ($ownMode) wire:click="editRow('{{ $row['fecha'] }}')" @keydown.enter.prevent="close(); $wire.editRow('{{ $row['fecha'] }}')" @endunless
                                                    x-show="page === {{ intdiv($loop->index, $daysPerPage) }}" @if ($loop->index >= $daysPerPage) x-cloak @endif
                                                    x-data="{ {{ $rowBalloon }} }" @mouseenter="show($el, $event)" @mousemove="$event.target.closest('.crono-actions') ? close() : (open ? move($event) : show($el, $event))" @mouseleave="hide()" @click="close()"
                                                    @focus="$el.matches(':focus-visible') && show($el)" @blur="hide()" @scroll.window="close()"
                                                    tabindex="0" @if ($ownMode) aria-label="Jornada del {{ $longDate }}" @else role="button" aria-label="Abrir la jornada del {{ $longDate }}" @endif>
                                                    <td class="whitespace-nowrap tabular-nums" data-label="Fecha">{!! $digits($ownMode ? $longDate : $row['fecha']) !!}</td>
                                                    <td data-label="Marcas / Chequeos" data-balloon-anchor>
                                                        @if (count($attendanceMarks) > 0)
                                                            <div class="attn-mark-list">
                                                                {{-- Las 4 marcas en una línea, centradas; con más de 4, «…» a 20px (fuera de la línea, no la mueve) --}}
                                                                <span class="attn-mark-line">
                                                                    @foreach (array_slice($attendanceMarks, 0, 4) as $attendanceMark)
                                                                        <span>{!! $digits($attendanceMark) !!}</span>
                                                                    @endforeach
                                                                    @if (count($attendanceMarks) > 4)
                                                                        <span class="attn-mark-more" aria-hidden="true">…</span>
                                                                    @endif
                                                                </span>
                                                            </div>
                                                        @else
                                                            <span class="text-[var(--dash-muted)]">Sin marcas</span>
                                                        @endif
                                                        <template x-teleport="body">
                                                            <div x-show="open" x-cloak x-transition:enter="transition-opacity duration-100" x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100" @mouseenter="clearTimeout(timer)" @mouseleave="hide()" :style="style" :class="up ? 'is-up' : 'is-down'" class="attn-marks-balloon crono-balloon" role="tooltip">
                                                                <span class="attn-marks-balloon-muted">{{ $longDate }}</span>
                                                                @if (count($attendanceMarks) > 0)
                                                                    <span class="attn-marks-balloon-list {{ count($attendanceMarks) > 8 ? 'is-long' : '' }}">
                                                                        @foreach ($attendanceMarks as $markIndex => $attendanceMark)
                                                                            <span class="{{ $markIndex % 2 === 0 ? 'attn-mark-in' : 'attn-mark-out' }}"><span>Marca {{ $markIndex + 1 }}<span class="sr-only"> ({{ $markIndex % 2 === 0 ? 'Entrada' : 'Salida' }})</span></span><span>{!! $digits($attendanceMark) !!}</span></span>
                                                                        @endforeach
                                                                    </span>
                                                                @endif
                                                                @if (count($attendanceMarks) === 0)
                                                                    <span>Sin marcas</span>
                                                                @endif
                                                            </div>
                                                        </template>
                                                    </td>
                                                    <td class="attn-num" data-label="Tiempo neto (horas)">{!! $digits($row['neto']) !!} <span class="attn-hours">({!! $digits($row['horas_decimal']) !!})</span></td>
                                                    <td class="attn-num" data-label="{{ $ownMode ? 'Pago por horas' : 'Pago base' }}">{!! $digits($row['pago_horas']) !!}</td>
                                                    <td class="attn-num" data-label="Comida + bono">{!! $digits($foodAndBonus) !!}</td>
                                                    <td class="attn-num" data-label="Total del día">{!! $digits($row['total']) !!}</td>
                                                    @unless ($ownMode)
                                                    <td class="crono-edit-cell" data-label="Acciones">
                                                        <span class="crono-actions">
                                                            <button type="button" wire:click.stop="editRow('{{ $row['fecha'] }}')" @click.stop="close()" @keydown.enter.stop
                                                                    class="crono-edit-btn focus:outline-none focus:ring-0" aria-label="Editar la jornada del {{ $longDate }}" title="Editar la jornada">
                                                                <x-hugeicons-pencil-edit-02 class="h-[15px] w-[15px]" aria-hidden="true" />
                                                            </button>
                                                            {{-- Solo abre el panel: ahí se elige, se escribe el motivo y se confirma --}}
                                                            @if ($row['excluded'] ?? false)
                                                                <button type="button" wire:click.stop="deleteRow('{{ $row['fecha'] }}')" @click.stop="close()" @keydown.enter.stop
                                                                        class="crono-edit-btn focus:outline-none focus:ring-0" aria-label="Volver a incluir la jornada del {{ $longDate }}" title="Volver a incluir la jornada">
                                                                    <x-hugeicons-arrow-turn-backward class="h-[15px] w-[15px]" aria-hidden="true" />
                                                                </button>
                                                            @else
                                                                <button type="button" wire:click.stop="deleteRow('{{ $row['fecha'] }}')" @click.stop="close()" @keydown.enter.stop
                                                                        class="crono-edit-btn is-delete focus:outline-none focus:ring-0" aria-label="Eliminar la jornada del {{ $longDate }}" title="Eliminar la jornada">
                                                                    <x-hugeicons-delete-02 class="h-[15px] w-[15px]" aria-hidden="true" />
                                                                </button>
                                                            @endif
                                                        </span>
                                                    </td>
                                                    @endunless
                                                </tr>
                                            @empty
                                                <tr>
                                                    <td colspan="{{ $ownMode ? 6 : 7 }}" class="attn-results-empty">
                                                        @if ($ownMode && $selectedReportUserIds === [])
                                                            Aún no tienes un ID del checador asignado. Pídeselo a administración para ver tus jornadas.
                                                        @elseif ($ownMode)
                                                            No tienes jornadas registradas en el periodo seleccionado.
                                                        @else
                                                            Esta persona no tiene jornadas registradas en el periodo seleccionado.
                                                        @endif
                                                    </td>
                                                </tr>
                                            @endforelse
                                            @for ($filler = 0; $filler < $fillerRows; $filler++)
                                                <tr class="attn-filler-row" aria-hidden="true" wire:key="attendance-day-filler-{{ $filler }}"
                                                    x-show="page === {{ $lastDayPage }}" @if ($lastDayPage > 0) x-cloak @endif>
                                                    @for ($fillerCell = 0; $fillerCell < 6; $fillerCell++)
                                                        <td>&nbsp;</td>
                                                    @endfor
                                                </tr>
                                            @endfor
                                        </tbody>
                                        @if ($searched && count($payrollRows) > 0)
                                            <tfoot>
                                                <tr>
                                                    <td>Total</td>
                                                    <td></td>
                                                    {{-- Becarios: el total solo lleva el tiempo (las horas decimales ya están en su recuadro de arriba) --}}
                                                    <td class="attn-num">{!! $digits($totalsFooter['tiempo'] ?? '00h 00m 00s') !!}@unless ($ownMode) <span class="attn-hours">({!! $digits($totalsFooter['decimal'] ?? '0.00') !!})</span>@endunless</td>
                                                    <td class="attn-num">{!! $digits($totalsFooter['pago_h'] ?? '$0.00') !!}</td>
                                                    <td class="attn-num">{!! $digits('$'.number_format((float) str_replace(['$', ','], '', (string) ($totalsFooter['comida'] ?? 0)) + (float) str_replace(['$', ','], '', (string) ($totalsFooter['bonos'] ?? 0)), 2)) !!}</td>
                                                    <td class="attn-num">{!! $digits($totalsFooter['general'] ?? '$0.00') !!}</td>
                                                    @unless ($ownMode)
                                                        <td class="crono-edit-cell"></td>
                                                    @endunless
                                                </tr>
                                            </tfoot>
                                        @endif
                                    </table>
                                </div>
                            </div>
                            @if (count($payrollRows) > $daysPerPage)
                                @include('livewire.time-control.admin.partials.people-pager', ['pagerLabel' => 'Páginas de jornadas'])
                            @endif
                            </div>

                    </section>
                    </div>
                @endif

                @if ($reportSection === 'history')
                    @php
                        $digits = fn ($value) => preg_replace('/\d/', '<span class="attn-dg">$0</span>', e((string) $value));
                        $historyRows = collect($changeHistory)->map(function ($change) {
                            $change['label'] = match ($change['action'] ?? 'edit') {
                                'reset' => 'Ajustes quitados',
                                'exclude' => 'Quitada del informe',
                                'restore' => 'Vuelta a incluir',
                                default => 'Edición',
                            };
                            $change['search'] = mb_strtolower($change['employee_name'].' '.$change['employee_id'].' '.$change['comment'].' '.$change['admin_name'].' '.$change['date'].' '.$change['label']);

                            $change['person'] = \App\Livewire\TimeControl\Admin\AttendanceManagement::historyPersonKey($change);
                            // La jornada con su fecha completa («Martes 16 de diciembre de 2026»), para la vista de becarios y la búsqueda
                            $change['date_long'] = preg_match('/^\d{2}\/\d{2}\/\d{4}$/', (string) $change['date'])
                                ? \Illuminate\Support\Str::ucfirst(\Carbon\Carbon::createFromFormat('d/m/Y', $change['date'])->locale('es')->isoFormat('dddd D [de] MMMM [de] YYYY'))
                                : (string) $change['date'];
                            $change['search'] .= ' '.mb_strtolower($change['date_long']);
                            // Para el globo: la fecha completa en que se hizo el cambio y, aparte, la hora
                            $changedAt = preg_match('/^\d{2}\/\d{2}\/\d{4} \d{2}:\d{2}$/', (string) $change['changed_at'])
                                ? \Carbon\Carbon::createFromFormat('d/m/Y H:i', $change['changed_at']) : null;
                            $change['changed_long'] = $changedAt ? \Illuminate\Support\Str::ucfirst($changedAt->locale('es')->isoFormat('dddd D [de] MMMM [de] YYYY')) : $change['changed_at'];
                            $change['changed_time'] = $changedAt?->format('H:i');
                            // Qué se modificó, para el filtro de la tabla
                            $change['kinds'] = array_values(array_filter([
                                $change['marks_before'] !== $change['marks_after'] ? 'marks' : null,
                                $change['hourly_rate_before'] !== $change['hourly_rate_after'] ? 'rate' : null,
                                $change['bonus_before'] !== $change['bonus_after'] || $change['extra_bonus_before'] !== $change['extra_bonus_after'] ? 'food' : null,
                            ]));

                            return $change;
                        })->values();
                        $historyPeoplePages = $historyRows->unique('person')->sortBy('employee_name')->values()->chunk(6)->values();
                        $peoplePagerList = view('livewire.time-control.admin.partials.people-page-list')->render();
                        $historyBalloon = view('livewire.time-control.admin.partials.row-balloon-state')->render();
                        $historyFilters = ['all' => 'Todos los cambios', 'marks' => 'Marcas', 'rate' => 'Pago por hora', 'food' => 'Comida + bono'];
                    @endphp
                    {{-- El mismo diseño que «Ver resultados»: arriba las descargas y las personas; debajo, la tabla. Al elegir una
                         persona la tabla muestra solo sus cambios; al volver a elegirla se muestran todos. --}}
                    <div class="attn-prepare-card grid items-start gap-[50px]" x-data="{
                        q: '',
                        person: null,
                        searches: @js($historyRows->pluck('search')),
                        owners: @js($historyRows->pluck('person')),
                        kind: 'all',
                        kinds: @js($historyRows->pluck('kinds')),
                        days: @js($historyRows->map(fn (array $change) => $change['person'].'|'.$change['date'])),
                        {{-- Becarios: el periodo de la derecha filtra por la fecha de la jornada (AAAA-MM-DD, para compararlas como texto) --}}
                        range: @js($ownMode ? ['from' => $from, 'to' => $to] : null),
                        isoDates: @js($historyRows->map(fn (array $change) => preg_match('/^(\d{2})\/(\d{2})\/(\d{4})$/', (string) $change['date'], $parts) ? $parts[3].'-'.$parts[2].'-'.$parts[1] : '')),
                        actions: @js($historyRows->pluck('label')),
                        get visibleChanges() { return this.owners.map((owner, index) => index).filter(index => this.matches(index)); },
                        inRange(index) { return this.range === null || (this.isoDates[index] !== '' && (! this.range.from || this.isoDates[index] >= this.range.from) && (! this.range.to || this.isoDates[index] <= this.range.to)); },
                        matches(index) { return (this.person === null || this.owners[index] === this.person) && (this.kind === 'all' || this.kinds[index].includes(this.kind)) && (this.q === '' || this.searches[index].includes(this.q.toLowerCase())) && this.inRange(index); },
                        page: 0,
                        pages: {{ max(1, $historyPeoplePages->count()) }},
                        {{ $peoplePagerList }}
                    }">
                    <div class="attn-top {{ $ownMode ? 'attn-own-top' : '' }}">
                    <section aria-label="Descargar historial" class="attn-top-downloads">
                        <div class="dash-head">
                            <div class="min-w-0">
                                <h2 class="dash-h2">Descargar historial</h2>
                                <p class="dash-muted">{{ $ownMode ? 'Descarga en PDF las correcciones de tus jornadas, todas o las filtradas.' : 'Descarga en PDF las correcciones de una persona, las filtradas o todas.' }}</p>
                            </div>
                        </div>
                        {{-- La misma rejilla que en «Ver resultados», para que cada tarjeta mida lo mismo en las dos pestañas --}}
                        <div class="attn-downloads grid grid-cols-[repeat(auto-fill,minmax(190px,1fr))] gap-[20px]">
                            {{-- Becarios: todos los cambios son suyos, así que no hay historial individual --}}
                            @unless ($ownMode)
                            <button type="button" disabled x-bind:disabled="person === null" x-on:click="$wire.exportChangeHistory(person)"
                                    class="dash-card attn-download min-w-0 focus:outline-none focus:ring-0" style="--d: 80">
                                <x-loop-video name="proteccion-cuenta" class="attn-download-visual" />
                                <span class="dash-t dash-card-title truncate">Historial individual</span>
                                <span class="dash-t dash-card-text attn-download-text">Cambios de una persona.</span>
                                <span class="attn-download-foot"><span>Descargar</span></span>
                            </button>
                            @endunless
                            <button type="button" wire:click="exportChangeHistory" @disabled(empty($changeHistory))
                                    class="dash-card attn-download min-w-0 focus:outline-none focus:ring-0" style="--d: {{ $ownMode ? 80 : 140 }}">
                                <x-loop-video name="panel-movil" class="attn-download-visual is-mirrored" />
                                <span class="dash-t dash-card-title truncate">{{ $ownMode ? 'Historial completo' : 'Historial general' }}</span>
                                <span class="dash-t dash-card-text attn-download-text">{{ $ownMode ? 'Todos tus cambios.' : 'Todos los cambios consultados.' }}</span>
                                <span class="attn-download-foot"><span>Descargar</span></span>
                            </button>
                            {{-- Lo mismo que se ve en la tabla: junta la persona elegida, el filtro y lo escrito en el buscador (todas sus páginas) --}}
                            <button type="button" x-bind:disabled="! owners.some((owner, index) => matches(index))" @disabled(empty($changeHistory))
                                    x-on:click="$wire.exportFilteredChangeHistory(owners.map((owner, index) => index).filter(index => matches(index)))"
                                    class="dash-card attn-download min-w-0 focus:outline-none focus:ring-0" style="--d: {{ $ownMode ? 140 : 200 }}">
                                <x-loop-video name="compartir-archivo" class="attn-download-visual" />
                                <span class="dash-t dash-card-title truncate">Historial filtrado</span>
                                <span class="dash-t dash-card-text attn-download-text">Los cambios que muestra la tabla.</span>
                                <span class="attn-download-foot"><span>Descargar</span></span>
                            </button>
                        </div>
                        @if ($ownMode)
                            {{-- Becarios: el mismo resumen que en «Informe», calculado con lo que muestra la tabla (periodo, búsqueda y filtro) --}}
                            @php
                                $historyStats = [
                                    ['Cambios', 'visibleChanges.length'],
                                    ['Días corregidos', 'new Set(visibleChanges.map(i => days[i])).size'],
                                    ['Marcas', "visibleChanges.filter(i => kinds[i].includes('marks')).length"],
                                    ['Pago por hora', "visibleChanges.filter(i => kinds[i].includes('rate')).length"],
                                    ['Comida + bono', "visibleChanges.filter(i => kinds[i].includes('food')).length"],
                                    ['Días quitados', "visibleChanges.filter(i => actions[i] === 'Quitada del informe').length"],
                                    ['Ajustes quitados', "visibleChanges.filter(i => actions[i] === 'Ajustes quitados').length"],
                                    ['Vueltas a incluir', "visibleChanges.filter(i => actions[i] === 'Vuelta a incluir').length"],
                                ];
                            @endphp
                            <div class="attn-own-summary" aria-label="Resumen del historial" data-testid="own-history-summary">
                                @foreach ($historyStats as [$statLabel, $statExpression])
                                    <div class="dash-card attn-vcard attn-turn" style="--i: {{ $loop->index }}">
                                        <span class="attn-tile-label" title="{{ $statLabel }}">{{ $statLabel }}</span>
                                        <span class="attn-tile-value" x-html="String({{ $statExpression }}).replace(/[0-9]/g, digit => '<span class=attn-dg>' + digit + '</span>')"></span>
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    </section>

                    @if ($ownMode)
                        @include('livewire.time-control.admin.partials.attendance-period', ['periodClass' => 'attn-top-people', 'periodFilter' => true])
                    @endif
                    @unless ($ownMode)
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
                                        <button type="button" x-show="page === {{ $pageIndex }}" wire:key="history-person-{{ $historyPerson['person'] }}"
                                                x-on:click="person = person === '{{ $historyPerson['person'] }}' ? null : '{{ $historyPerson['person'] }}'"
                                                x-bind:class="person === '{{ $historyPerson['person'] }}' ? 'is-on' : ''"
                                                x-bind:aria-pressed="person === '{{ $historyPerson['person'] }}'"
                                                class="attn-person-card attn-turn focus:outline-none focus:ring-0" title="{{ $historyPerson['employee_name'] }}">
                                            @if (($historyPerson['employee_photo'] ?? '') !== '')
                                                <img src="{{ $historyPerson['employee_photo'] }}" alt="" class="dash-feed-avatar attn-person-avatar" loading="lazy">
                                            @endif
                                            <span class="flex min-w-0 flex-1 flex-col gap-[20px] text-left">
                                                <span class="attn-person-current-name truncate">{{ $historyPerson['employee_name'] }}</span>
                                                <span class="attn-person-current-id">ID {{ $historyPerson['employee_id'] }}</span>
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
                    @endunless
                    </div>

                    {{-- Los cambios van de cuatro en cuatro, con su menú de páginas centrado abajo: así la tabla no crece sin fin.
                         Al buscar o elegir a una persona se vuelve a la primera página --}}
                    <section aria-label="Historial de cambios" class="min-w-0" x-data="{
                        page: 0,
                        perPage: 5,
                        // Pie de la tabla: cuenta lo que dejan ver la búsqueda y los filtros (todas las páginas)
                        get totals() {
                            const list = this.matching;
                            const unique = (values) => new Set(list.map(index => values[index])).size;
                            const word = (amount, one, many) => amount + ' ' + (amount === 1 ? one : many);
                            const changed = (kind) => list.filter(index => this.kinds[index].includes(kind)).length;

                            return [
                                word(unique(this.owners), 'persona', 'personas'),
                                word(unique(this.days), 'jornada', 'jornadas'),
                                word(changed('marks'), 'cambio', 'cambios'),
                                word(changed('rate'), 'cambio', 'cambios'),
                                word(changed('food'), 'cambio', 'cambios'),
                            ];
                        },
                        init() { ['q', 'person', 'kind', 'range'].forEach(name => this.$watch(name, () => this.page = 0)); },
                        get matching() { return this.owners.map((owner, index) => index).filter(index => this.matches(index)); },
                        get pages() { return Math.max(1, Math.ceil(this.matching.length / this.perPage)); },
                        onPage(index) { const position = this.matching.indexOf(index); return position >= this.page * this.perPage && position < (this.page + 1) * this.perPage; },
                        {{ $peoplePagerList }}
                    }">
                        <div class="dash-head">
                            <div class="min-w-0">
                                <h2 class="dash-h2">Historial de cambios</h2>
                                <p class="dash-muted">Pasa el puntero sobre una corrección para ver el motivo y el autor{{ $changeHistoryIsExample ? ' (ejemplo)' : '' }}.</p>
                            </div>
                            {{-- El mismo recuadro sirve de filtro: deja solo los cambios de marcas, de pago por hora o de comida + bono --}}
                            <div class="dash-meta relative" x-data="{ menu: false, labels: @js($historyFilters) }" @click.outside="menu = false" @keydown.escape="menu = false">
                                <button type="button" @click="menu = ! menu" :aria-expanded="menu" aria-haspopup="listbox" title="Filtrar los cambios"
                                        class="dash-chip inline-flex items-center gap-[10px] focus:outline-none focus:ring-0">
                                    <span>Filtrar datos</span>
                                    <span x-cloak x-show="kind !== 'all'" x-text="'· ' + labels[kind]"></span>
                                    <svg class="h-[15px] w-[15px] transition-transform duration-200" :class="menu ? 'rotate-180' : ''" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="m6 9 6 6 6-6"/></svg>
                                </button>
                                <div x-cloak x-show="menu" class="attn-filter-menu{{ $ownMode ? ' is-own' : '' }}" role="listbox" aria-label="Filtrar los cambios">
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
                                    <input type="search" x-model="q" autocomplete="off" placeholder="Buscar por persona, ID, motivo o quién lo cambió" class="dash-field w-full pl-[50px] pr-[20px] leading-none focus:ring-0">
                                </label>
                            @endif

                            <div class="dash-card attn-results-card min-w-0 !p-0">
                                <div class="attendance-scrollbar attn-results-scroll overflow-x-auto">
                                    <table class="attn-results-table attn-history-table{{ $ownMode ? ' is-own' : '' }}">
                                        {{-- Becarios: sin «Persona» (todos los cambios son suyos); el globo del motivo pasa a «Jornada» --}}
                                        <colgroup>
                                            @if ($ownMode)
                                                <col style="width: 28%;"><col style="width: 38%;"><col style="width: 17%;"><col style="width: 17%;">
                                            @else
                                            <col style="width: 21%;"><col style="width: 14%;"><col style="width: 35%;">
                                            <col style="width: 14%;"><col style="width: 16%;">
                                            @endif
                                        </colgroup>
                                        <thead>
                                            <tr>
                                                @unless ($ownMode)
                                                <th scope="col" class="!text-left">Persona</th>
                                                @endunless
                                                <th scope="col">Jornada</th>
                                                <th scope="col">Marcas / Chequeos</th>
                                                <th scope="col">Pago por hora</th>
                                                <th scope="col">Comida + bono</th>
                                            </tr>
                                        </thead>
                                        @forelse ($historyRows as $change)
                                            @php
                                                $money = fn ($value) => '$'.number_format((float) $value, 2);
                                                $markLine = fn (array $marks) => $marks === [] ? ['Sin marcas'] : $marks;
                                                // Comida y bono van sumados en una columna; sin comida registrada antes se dice «Sin valor»
                                                $foodBefore = $change['bonus_before'];
                                                $foodAndBonusBefore = $foodBefore === null && (float) $change['extra_bonus_before'] === 0.0 ? 'Sin valor' : $money((float) $foodBefore + $change['extra_bonus_before']);
                                                $foodAndBonusAfter = $money($change['bonus_after'] + $change['extra_bonus_after']);
                                                $foodTitle = fn ($food, $bonus) => 'comida '.($food === null ? 'sin valor' : $money($food)).' + bono '.$money($bonus);
                                                // Cada columna: [nuevo, anterior, si cambió, detalle del nuevo, detalle del anterior]
                                                $historyValues = [
                                                    [$money($change['hourly_rate_after']), $money($change['hourly_rate_before']), $change['hourly_rate_before'] !== $change['hourly_rate_after'], 'Después', 'Antes'],
                                                    [$foodAndBonusAfter, $foodAndBonusBefore, $change['bonus_before'] !== $change['bonus_after'] || $change['extra_bonus_before'] !== $change['extra_bonus_after'],
                                                        'Después: '.$foodTitle($change['bonus_after'], $change['extra_bonus_after']), 'Antes: '.$foodTitle($foodBefore, $change['extra_bonus_before'])],
                                                ];
                                                $marksChanged = $change['marks_before'] !== $change['marks_after'];
                                            @endphp
                                            <tbody class="attn-history-card" wire:key="attendance-history-{{ $loop->index }}-{{ md5($change['search'].$change['changed_at']) }}"
                                                   x-data="{ {{ $historyBalloon }} }"
                                                   x-show="onPage({{ $loop->index }})" @if ($loop->index > 4) x-cloak @endif>
                                                <tr class="attendance-row" tabindex="0" @mouseenter="show($el)" @mouseleave="hide()" @focus="show($el)" @blur="hide()" @scroll.window="close()"
                                                    @if ($ownMode) :style="'--i: ' + (matching.indexOf({{ $loop->index }}) % perPage)" @endif
                                                    aria-label="Cambio de {{ $change['employee_name'] }}: {{ $change['comment'] }}">
                                                    @php
                                                        $historyBalloonMarkup = view('livewire.time-control.admin.partials.history-balloon', ['change' => $change, 'digits' => $digits])->render();
                                                    @endphp
                                                    @unless ($ownMode)
                                                    <td class="attn-history-person">
                                                        <div class="flex min-w-0 items-center gap-[20px]">
                                                            @if (($change['employee_photo'] ?? '') !== '')
                                                                <img src="{{ $change['employee_photo'] }}" alt="" class="dash-feed-avatar attn-person-avatar" loading="lazy">
                                                            @endif
                                                            <span class="flex min-w-0 flex-1 flex-col gap-[20px]">
                                                                <span class="attn-history-name">{{ $change['employee_name'] }}</span>
                                                                <span class="attn-history-muted">ID {!! $digits($change['employee_id']) !!}</span>
                                                            </span>
                                                        </div>
                                                        {!! $historyBalloonMarkup !!}
                                                    </td>
                                                    @endunless
                                                    <td>
                                                        <span class="attn-history-values">
                                                            <span class="whitespace-nowrap">{!! $digits($ownMode ? $change['date_long'] : $change['date']) !!}</span>
                                                            <span class="attn-history-muted">{{ $change['label'] }}</span>
                                                        </span>
                                                        @if ($ownMode)
                                                            {!! $historyBalloonMarkup !!}
                                                        @endif
                                                    </td>
                                                    <td data-balloon-anchor>
                                                        <span class="attn-history-values">
                                                            <span class="attn-history-line" aria-label="Marcas nuevas: {{ implode(' · ', $change['marks_after']) }}">
                                                                @foreach ($markLine($change['marks_after']) as $mark)
                                                                    <span>{!! $digits($mark) !!}</span>
                                                                @endforeach
                                                            </span>
                                                            @if ($marksChanged)
                                                                <span class="attn-history-line attn-history-old" aria-label="Marcas anteriores: {{ implode(' · ', $change['marks_before']) }}">
                                                                    @foreach ($markLine($change['marks_before']) as $mark)
                                                                        <span>{!! $digits($mark) !!}</span>
                                                                    @endforeach
                                                                </span>
                                                            @endif
                                                        </span>
                                                    </td>
                                                    @foreach ($historyValues as [$after, $before, $changed, $afterTitle, $beforeTitle])
                                                        <td>
                                                            <span class="attn-history-values">
                                                                <span aria-label="{{ $afterTitle }}">{!! $digits($after) !!}</span>
                                                                @if ($changed)
                                                                    <span class="attn-history-old" aria-label="{{ $beforeTitle }}">{!! $digits($before) !!}</span>
                                                                @endif
                                                            </span>
                                                        </td>
                                                    @endforeach
                                                </tr>
                                            </tbody>
                                        @empty
                                            <tbody>
                                                <tr><td colspan="{{ $ownMode ? 4 : 5 }}" class="attn-results-empty">Aún no hay cambios registrados. Las correcciones de jornadas aparecerán aquí.</td></tr>
                                            </tbody>
                                        @endforelse
                                        @if ($historyRows->isNotEmpty())
                                            @if ($ownMode)
                                                {{-- Becarios: la página siempre mide cinco cambios; los lugares que faltan quedan vacíos con el mismo alto --}}
                                                <tbody class="attn-history-filler" aria-hidden="true">
                                                    @for ($filler = 1; $filler <= 5; $filler++)
                                                        <tr x-cloak x-show="matching.length > 0 && {{ $filler }} <= perPage - Math.min(perPage, matching.length - page * perPage)">
                                                            <td><span class="attn-history-values"><span>&nbsp;</span><span>&nbsp;</span></span></td>
                                                            <td></td><td></td><td></td>
                                                        </tr>
                                                    @endfor
                                                </tbody>
                                            @endif
                                            <tbody x-cloak x-show="! owners.some((owner, index) => matches(index))">
                                                <tr><td colspan="{{ $ownMode ? 4 : 5 }}" class="attn-results-empty">Ningún cambio coincide con la búsqueda.</td></tr>
                                            </tbody>
                                            <tfoot class="attn-history-totals" x-cloak x-show="matching.length > 0">
                                                <tr>
                                                    <template x-for="(total, column) in {{ $ownMode ? 'totals.slice(1)' : 'totals' }}" :key="column">
                                                        <td class="tabular-nums" x-html="total.replace(/[0-9]/g, digit => '<span class=attn-dg>' + digit + '</span>')"></td>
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

                {{-- Modal exclusivo para cambiar la vinculación con el checador --}}
                {{-- Panel de la jornada: se abre al hacer clic en una fila (o con «Agregar jornada»). Es el mismo formulario de la
                     ficha del organigrama: pestañas tipo carpeta, campos de 50px, flecha cuando hay más abajo y resumen de errores.
                     «Editar» corrige marcas y pagos del día (lo editado aquí tiene prioridad sobre lo general), «Agregar» da de alta
                     una jornada completa en un día que el reloj no tiene y «Eliminar» quita los ajustes o quita la jornada del informe.
                     Nada de esto borra las marcas del reloj. --}}
                @if($showAttendanceModal)
                    @teleport('body')
                        <div x-data="{ visible: true }" x-show="visible" @keydown.escape.window="if (! document.querySelector('.attendance-time-popover:not([style*=\'display: none\'])')) { visible = false; $wire.closeModal() }"
                             class="fixed inset-0 z-[200001] flex items-stretch justify-end bg-black/25" role="dialog" aria-modal="true" aria-labelledby="attendance-day-title"
                             data-administration-modal="user-details" data-attendance-day-panel>
                            <div id="attendance-edit-modal" data-panel x-data="{ slid: false, pressedInside: false }" x-init="setTimeout(() => slid = true, 40)" :class="{ 'org-in': slid }"
                                 @pointerdown.window.capture="pressedInside = $el.contains($event.target) || !! $event.target.closest('.attendance-time-popover, .app-date-panel')"
                                 @click.outside="if (pressedInside || $event.target.closest('.attendance-time-popover, .app-date-panel')) return; visible = false; $wire.closeModal()"
                                 class="org-user-modal administration-form-panel absolute inset-y-0 right-0 flex h-auto w-full max-w-[720px] flex-col overflow-hidden border-l border-zinc-200 bg-white shadow-2xl"
                                 style="font-size: 15px; overscroll-behavior: contain;">

                                {{-- ===== ENCABEZADO (fijo) ===== --}}
                                <header class="flex flex-shrink-0 items-center justify-between gap-[20px] border-b border-zinc-200 bg-white p-[20px]">
                                    <div class="flex min-w-0 items-center gap-[20px]">
                                        @if ($selectedEmployeePhoto !== '')
                                            <img src="{{ $selectedEmployeePhoto }}" alt="" class="org-form-avatar">
                                        @endif
                                        <div class="flex min-w-0 flex-col">
                                            <h1 id="attendance-day-title" class="truncate text-[15px] font-semibold leading-[20px] text-black" title="{{ $selectedEmployeeName }}" style="margin: 0;">{{ $selectedEmployeeName }}</h1>
                                            <p class="truncate text-[15px] leading-[20px] text-zinc-500" style="margin: 0;">{{ $selectedDate ? 'Jornada del '.\Illuminate\Support\Str::ucfirst(\Carbon\Carbon::parse($selectedDate)->locale('es')->isoFormat('dddd D [de] MMMM [de] YYYY')) : 'Agrega una jornada que el reloj no registró' }}</p>
                                        </div>
                                    </div>
                                    <button type="button" wire:click="closeModal" class="flex h-[50px] w-[50px] shrink-0 items-center justify-center rounded-xl border border-zinc-300 text-xl leading-none text-black transition hover:bg-zinc-100 focus:outline-none focus:ring-0" aria-label="Cerrar">&times;</button>
                                </header>

                                <form @submit.prevent="formSection === 'add' ? $wire.saveNewDay() : $wire.saveDayAdjustment()"
                                      x-data="{ formSection: $wire.entangle('dayPanelSection'), deleteMode: @js($selectedDayModified && ! $selectedDayExcluded ? 'clear' : 'exclude'), fadeTop: false, fadeBottom: false }"
                                      x-effect="formSection; $nextTick(() => setTimeout(() => { const sc = $el.querySelector('[data-form-scroll]'); if (sc) { fadeTop = sc.scrollTop > 2; fadeBottom = sc.scrollHeight - sc.clientHeight - sc.scrollTop > 20; } }, 60))"
                                      :data-fade-top="fadeTop" :data-fade-bottom="fadeBottom" :data-section="formSection" class="flex min-h-0 flex-1 flex-col">
                                    <nav class="grid shrink-0 grid-cols-2 gap-[20px] border-b border-zinc-200 bg-white p-[20px]" aria-label="Secciones del formulario">
                                        @if ($selectedDate)
                                            <button type="button" @click="formSection = 'edit'" :class="formSection === 'edit' ? 'border-black bg-black text-white' : 'border-zinc-300 bg-white text-black hover:bg-zinc-100'" class="h-[50px] rounded-xl border px-[20px] text-[15px] leading-none focus:outline-none focus:ring-0">Editar</button>
                                        @endif
                                        <button type="button" @click="formSection = 'add'" :class="formSection === 'add' ? 'border-black bg-black text-white' : 'border-zinc-300 bg-white text-black hover:bg-zinc-100'" class="h-[50px] rounded-xl border px-[20px] text-[15px] leading-none focus:outline-none focus:ring-0">Agregar</button>
                                        @if ($selectedDate)
                                            <button type="button" @click="formSection = 'delete'" :class="formSection === 'delete' ? 'border-black bg-black text-white' : 'border-zinc-300 bg-white text-black hover:bg-zinc-100'" class="h-[50px] rounded-xl border px-[20px] text-[15px] leading-none focus:outline-none focus:ring-0">Eliminar</button>
                                        @endif
                                    </nav>
                                    <div x-data="backupOverlayScroll()" x-init="$nextTick(() => { const c = $refs.scroller.firstElementChild; if (c) new ResizeObserver(() => update()).observe(c); })" x-effect="$nextTick(() => update())" class="relative min-h-0 flex-1 bg-white">
                                        <div x-ref="scroller" data-form-scroll x-init="const recheck = () => $el.dispatchEvent(new Event('scroll')); new ResizeObserver(recheck).observe($el); if ($el.firstElementChild) new ResizeObserver(recheck).observe($el.firstElementChild)" @scroll="update(); fadeTop = $el.scrollTop > 2; fadeBottom = $el.scrollHeight - $el.clientHeight - $el.scrollTop > 20" @mouseenter="update()" class="administration-form-scrollbar absolute inset-0 overflow-y-auto bg-white" style="overscroll-behavior: contain;">
                                            <div class="p-[20px] text-[15px]">
                                                <div class="flex flex-col gap-[20px]">
                                                    @if ($selectedDayExcluded)
                                                        <p class="org-help !mt-0">Esta jornada está quitada del informe: no se cuenta ni se paga. Puedes volver a incluirla en «Eliminar».</p>
                                                    @endif

                                                    {{-- ===== EDITAR ===== --}}
                                                    @if ($selectedDate)
                                                        <section x-show="formSection === 'edit'" style="--admin-form-gap: 20px;">
                                                            <h2 class="admin-section-title mb-[20px]">Marcas</h2>
                                                            <p class="org-help">Agrega, ordena o elimina marcas. Marcas del reloj: {{ $modalDeviceMarks === [] ? 'ninguna (día agregado a mano)' : implode(' · ', $modalDeviceMarks) }}. Lo que edites aquí se conserva aunque el reloj vuelva a sincronizar.</p>
                                                <div class="grid grid-cols-1 gap-[20px] sm:grid-cols-2">
                                                    @foreach ($modalMarks as $index => $mark)
                                                        <div class="min-w-0" wire:key="attendance-mark-{{ $selectedDate }}-{{ $index }}">
                                                            <label for="attendance-mark-{{ $index }}" class="org-label block text-[15px]">Marca {{ $index + 1 }} ({{ $index % 2 === 0 ? 'Entrada' : 'Salida' }})</label>
                                                            <div class="attn-mark-field">
                                                                <div class="relative min-w-0 flex-1" x-data="timePicker($wire.entangle('modalMarks.{{ $index }}').live, 'attendance-mark-{{ $index }}')" @attendance-time-picker-open.window="if ($event.detail !== pickerId) open = false" @scroll.window.capture="open && floatingScroll($event, $root, $refs.popover, () => open = false)">
                                                                    <button id="attendance-mark-{{ $index }}" type="button" @click.stop="$dispatch('attendance-time-picker-open', pickerId); toggle($el)" class="attn-time-btn flex w-full items-center text-left focus:outline-none focus:ring-0" :aria-expanded="open">
                                                                        <span class="whitespace-nowrap tabular-nums" x-text="displayValue"></span>
                                                                    </button>
                                                                    <template x-teleport="body">
                                                                        <div x-ref="popover" data-panel x-cloak x-show="open" x-transition @click.outside="open = false" :style="popoverStyle" class="attendance-time-popover panel-surface panel-border fixed z-[100100] rounded-xl border p-[20px] shadow-[0_14px_35px_rgba(0,0,0,0.18)]">
                                                                            <div class="grid grid-cols-3 gap-[20px]">
                                                                                @foreach (['hour' => 'Hora', 'minute' => 'Min.', 'second' => 'Seg.'] as $timePart => $timeLabel)
                                                                                    <label class="panel-muted grid gap-[10px]">
                                                                                        <span>{{ $timeLabel }}</span>
                                                                                        <input type="text" inputmode="numeric" maxlength="2" x-model="{{ $timePart }}" class="panel-field h-11 w-full rounded-xl border px-[10px] text-center tabular-nums focus:ring-0">
                                                                                    </label>
                                                                                @endforeach
                                                                            </div>
                                                                            <div class="mt-[20px] flex items-center justify-between gap-[20px]">
                                                                                <div class="panel-border grid h-11 flex-1 grid-cols-2 overflow-hidden rounded-xl border">
                                                                                    @foreach (['a. m.', 'p. m.'] as $timePeriod)
                                                                                        <button type="button" @click="period = @js($timePeriod)" class="h-full px-[10px] focus:outline-none focus:ring-0" :class="period === @js($timePeriod) ? 'panel-button' : 'panel-menu-item'">{{ $timePeriod }}</button>
                                                                                    @endforeach
                                                                                </div>
                                                                                <button type="button" @click="apply()" class="panel-button inline-flex h-11 items-center justify-center gap-[10px] rounded-xl px-[20px] focus:outline-none focus:ring-0">
                                                                                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="m5 12 4 4L19 6"/></svg>
                                                                                    Aplicar
                                                                                </button>
                                                                            </div>
                                                                        </div>
                                                                    </template>
                                                                </div>
                                                                <button type="button" wire:click="removeAttendanceMark({{ $index }})" aria-label="Quitar la marca {{ $index + 1 }}" title="Quitar esta marca" class="attn-mark-remove focus:outline-none focus:ring-0"><svg class="h-[15px] w-[15px]" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 6h18M8 6V4h8v2m-9 0 1 14h8l1-14M10 10v6m4-6v6" /></svg></button>
                                                            </div>
                                                            <x-input-error for="modalMarks.{{ $index }}" class="mt-[20px] text-[15px] leading-[20px]" />
                                                        </div>
                                                    @endforeach
                                                    @php
                                                        $nextMarkIsEntry = count($modalMarks) % 2 === 0;
                                                    @endphp
                                                    <div class="min-w-0" wire:key="attendance-mark-add">
                                                        <p class="org-label block text-[15px]">Marca {{ count($modalMarks) + 1 }} ({{ $nextMarkIsEntry ? 'Entrada' : 'Salida' }})</p>
                                                        <button type="button" wire:click="addAttendanceMark" class="attn-mark-add focus:outline-none focus:ring-0"><svg class="h-[15px] w-[15px] shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 5v14M5 12h14"/></svg><span>Agregar {{ $nextMarkIsEntry ? 'entrada' : 'salida' }}</span></button>
                                                    </div>
                                                </div>
                                                <x-input-error for="modalMarks" class="mt-[20px] text-[15px] leading-[20px]" />
                                                @if (count($modalMarks) % 2 !== 0)
                                                    <p class="org-help attn-day-warning">Las marcas impares requieren revisión: el día no se paga hasta que queden en pares.</p>
                                                @endif
                                                @php
                                                    $markPredictor = app(\App\Services\TimeControl\MissingMarkPredictor::class);
                                                    $suggestion = $this->missingMarkSuggestion();
                                                    $clock = fn (string $time) => \Carbon\Carbon::createFromFormat('H:i:s', $time)->format('h:i:s').(\Carbon\Carbon::createFromFormat('H:i:s', $time)->hour < 12 ? ' a. m.' : ' p. m.');
                                                    $duration = fn (int $seconds) => sprintf('%02dh %02dm %02ds', intdiv($seconds, 3600), intdiv($seconds % 3600, 60), $seconds % 60);
                                                    $workedNow = $markPredictor->workedSeconds($modalMarks);
                                                @endphp
                                                @if ($suggestion)
                                                    <div class="attn-suggestion" wire:key="attendance-suggestion-{{ $suggestion['type'].'-'.$suggestion['time'] }}">
                                                        @if ($suggestion['type'] === 'double')
                                                            <p class="admin-section-title">Parece que una marca está repetida</p>
                                                            <p class="org-text20">{{ $clock($suggestion['label']) }} y {{ $clock($suggestion['time']) }} están a menos de dos minutos.</p>
                                                            <button type="button" wire:click="applyMarkSuggestion" wire:loading.attr="disabled" wire:target="applyMarkSuggestion" class="admin-btn attn-day-add rounded-xl border border-zinc-300 bg-white text-black hover:bg-zinc-100 focus:outline-none focus:ring-0">Quitar la repetida</button>
                                                        @else
                                                            <p class="admin-section-title">Falta: {{ mb_strtolower($suggestion['label']) }} (marca {{ $suggestion['position'] + 1 }})</p>
                                                            <p class="org-text20">Probablemente a las {{ $clock($suggestion['time']) }} Con ella el tiempo trabajado queda en {{ $duration((int) $markPredictor->workedSeconds($suggestion['marks'])) }}.</p>
                                                            <p class="org-help">{{ $suggestion['days'] > 0 ? 'Estimado con '.$suggestion['days'].' '.($suggestion['days'] === 1 ? 'jornada completa' : 'jornadas completas').' de esta persona.' : 'Aún no tiene jornadas completas para comparar: se usa el horario habitual de oficina.' }} Después de agregarla puedes ajustar hora, minutos y segundos.</p>
                                                            <button type="button" wire:click="applyMarkSuggestion" wire:loading.attr="disabled" wire:target="applyMarkSuggestion" class="admin-btn attn-day-add rounded-xl border border-black bg-black text-white focus:outline-none focus:ring-0">Agregar esta marca</button>
                                                        @endif
                                                    </div>
                                                @elseif ($workedNow !== null)
                                                    <p class="org-help">Tiempo trabajado con estas marcas: {{ $duration($workedNow) }}.</p>
                                                @endif
                                                        </section>
                                                        <section x-show="formSection === 'edit'" style="--admin-form-gap: 20px;">
                                                            <h2 class="admin-section-title mb-[20px]">Pago del día</h2>
                                                            <p class="org-help">El pago se calcula con el tiempo neto. Lo que cambies aplica solo a este día; lo que dejes igual usa lo general (${{ number_format((float) $generalHourlyRate, 2) }} por hora y ${{ number_format((float) $generalBonusAmount, 2) }} de comida).</p>
                                                <div class="grid grid-cols-1 gap-[20px] sm:grid-cols-2">
                                                    <div class="min-w-0">
                                                        <label for="attendance-day-rate" class="org-label block text-[15px]">Pago por hora</label>
                                                        <input id="attendance-day-rate" type="number" min="0" step="0.01" wire:model.live.debounce.250ms="modalHourlyRate" class="mt-[20px] block h-[50px] w-full rounded-xl border border-zinc-200 bg-white px-[20px] py-0 text-[15px] leading-[20px] text-black shadow-none outline-none focus:border-zinc-200 focus:outline-none focus:ring-0 disabled:cursor-not-allowed disabled:border-zinc-200 disabled:bg-zinc-100 disabled:text-zinc-400">
                                                        <x-input-error for="modalHourlyRate" class="mt-[20px] text-[15px] leading-[20px]" />
                                                    </div>
                                                    <div class="min-w-0">
                                                        <label for="attendance-day-base" class="org-label block text-[15px]">Pago base fijo · opcional</label>
                                                        <input id="attendance-day-base" type="number" min="0" step="0.01" wire:model.live.debounce.250ms="modalDailyPayAmount" placeholder="Horas × pago por hora" class="mt-[20px] block h-[50px] w-full rounded-xl border border-zinc-200 bg-white px-[20px] py-0 text-[15px] leading-[20px] text-black shadow-none outline-none focus:border-zinc-200 focus:outline-none focus:ring-0 disabled:cursor-not-allowed disabled:border-zinc-200 disabled:bg-zinc-100 disabled:text-zinc-400">
                                                        <x-input-error for="modalDailyPayAmount" class="mt-[20px] text-[15px] leading-[20px]" />
                                                    </div>
                                                    <div class="min-w-0">
                                                        <label for="attendance-day-food" class="org-label block text-[15px]">Comida</label>
                                                        <input id="attendance-day-food" type="number" min="0" step="0.01" wire:model.live.debounce.250ms="modalBonusAmount" @disabled($selectedDateIsWeekend) class="mt-[20px] block h-[50px] w-full rounded-xl border border-zinc-200 bg-white px-[20px] py-0 text-[15px] leading-[20px] text-black shadow-none outline-none focus:border-zinc-200 focus:outline-none focus:ring-0 disabled:cursor-not-allowed disabled:border-zinc-200 disabled:bg-zinc-100 disabled:text-zinc-400">
                                                        <x-input-error for="modalBonusAmount" class="mt-[20px] text-[15px] leading-[20px]" />
                                                    </div>
                                                    <div class="min-w-0">
                                                        <label for="attendance-day-bonus" class="org-label block text-[15px]">Bono del día</label>
                                                        <input id="attendance-day-bonus" type="number" min="0" step="0.01" wire:model.live.debounce.250ms="modalExtraBonusAmount" class="mt-[20px] block h-[50px] w-full rounded-xl border border-zinc-200 bg-white px-[20px] py-0 text-[15px] leading-[20px] text-black shadow-none outline-none focus:border-zinc-200 focus:outline-none focus:ring-0 disabled:cursor-not-allowed disabled:border-zinc-200 disabled:bg-zinc-100 disabled:text-zinc-400">
                                                        <x-input-error for="modalExtraBonusAmount" class="mt-[20px] text-[15px] leading-[20px]" />
                                                    </div>
                                                </div>
                                                @if ($selectedDateIsWeekend)
                                                    <p class="org-help">Los sábados y domingos no generan comida.</p>
                                                @endif
                                                <div class="attn-day-total mt-[20px]">
                                                    <span class="attn-day-muted">Total del día</span>
                                                    <span>${{ number_format($modalCalculatedTotal, 2) }}</span>
                                                </div>
                                                        </section>
                                                    @endif

                                                    {{-- ===== AGREGAR (todo un renglón nuevo) ===== --}}
                                                    <section x-show="formSection === 'add'" x-cloak style="--admin-form-gap: 20px;">
                                                        <h2 class="admin-section-title mb-[20px]">Nueva jornada</h2>
                                                        <p class="org-help">Para un día del periodo que el reloj no registró. Si el día ya está en el informe, corrígelo desde su fila.</p>
                                                        <div class="grid grid-cols-1 gap-[20px] sm:grid-cols-2">
                                                        <div class="min-w-0">
                                                        <label for="attendance-new-day" class="org-label block text-[15px]">Día</label>
                                                        <x-date-picker input-id="attendance-new-day" model="newDayDate" :min="$from" :max="$to" placeholder="Elige el día" class="mt-[20px] block h-[50px] w-full rounded-xl border border-zinc-200 bg-white px-[20px] py-0 text-[15px] leading-[20px] text-black shadow-none outline-none focus:border-zinc-200 focus:outline-none focus:ring-0 disabled:cursor-not-allowed disabled:border-zinc-200 disabled:bg-zinc-100 disabled:text-zinc-400" />
                                                        <x-input-error for="newDayDate" class="mt-[20px] text-[15px] leading-[20px]" />
                                                        </div>
                                                        <div class="min-w-0">
                                                            <p class="org-label block text-[15px]">Periodo del informe</p>
                                                            <p class="attn-day-readonly">{{ \Carbon\Carbon::parse($from)->format('d/m/Y') }} — {{ \Carbon\Carbon::parse($to)->format('d/m/Y') }}</p>
                                                        </div>
                                                        </div>
                                                    </section>
                                                    <section x-show="formSection === 'add'" x-cloak style="--admin-form-gap: 20px;">
                                                        <h2 class="admin-section-title mb-[20px]">Marcas</h2>
                                                <div class="grid grid-cols-1 gap-[20px] sm:grid-cols-2">
                                                    @foreach ($newDayMarks as $index => $mark)
                                                        <div class="min-w-0" wire:key="attendance-new-mark-{{ $index }}">
                                                            <label for="attendance-new-mark-{{ $index }}" class="org-label block text-[15px]">Marca {{ $index + 1 }} ({{ $index % 2 === 0 ? 'Entrada' : 'Salida' }})</label>
                                                            <div class="attn-mark-field">
                                                                <div class="relative min-w-0 flex-1" x-data="timePicker($wire.entangle('newDayMarks.{{ $index }}').live, 'attendance-new-mark-{{ $index }}')" @attendance-time-picker-open.window="if ($event.detail !== pickerId) open = false" @scroll.window.capture="open && floatingScroll($event, $root, $refs.popover, () => open = false)">
                                                                    <button id="attendance-new-mark-{{ $index }}" type="button" @click.stop="$dispatch('attendance-time-picker-open', pickerId); toggle($el)" class="attn-time-btn flex w-full items-center text-left focus:outline-none focus:ring-0" :aria-expanded="open">
                                                                        <span class="whitespace-nowrap tabular-nums" x-text="displayValue"></span>
                                                                    </button>
                                                                    <template x-teleport="body">
                                                                        <div x-ref="popover" data-panel x-cloak x-show="open" x-transition @click.outside="open = false" :style="popoverStyle" class="attendance-time-popover panel-surface panel-border fixed z-[100100] rounded-xl border p-[20px] shadow-[0_14px_35px_rgba(0,0,0,0.18)]">
                                                                            <div class="grid grid-cols-3 gap-[20px]">
                                                                                @foreach (['hour' => 'Hora', 'minute' => 'Min.', 'second' => 'Seg.'] as $timePart => $timeLabel)
                                                                                    <label class="panel-muted grid gap-[10px]">
                                                                                        <span>{{ $timeLabel }}</span>
                                                                                        <input type="text" inputmode="numeric" maxlength="2" x-model="{{ $timePart }}" class="panel-field h-11 w-full rounded-xl border px-[10px] text-center tabular-nums focus:ring-0">
                                                                                    </label>
                                                                                @endforeach
                                                                            </div>
                                                                            <div class="mt-[20px] flex items-center justify-between gap-[20px]">
                                                                                <div class="panel-border grid h-11 flex-1 grid-cols-2 overflow-hidden rounded-xl border">
                                                                                    @foreach (['a. m.', 'p. m.'] as $timePeriod)
                                                                                        <button type="button" @click="period = @js($timePeriod)" class="h-full px-[10px] focus:outline-none focus:ring-0" :class="period === @js($timePeriod) ? 'panel-button' : 'panel-menu-item'">{{ $timePeriod }}</button>
                                                                                    @endforeach
                                                                                </div>
                                                                                <button type="button" @click="apply()" class="panel-button inline-flex h-11 items-center justify-center gap-[10px] rounded-xl px-[20px] focus:outline-none focus:ring-0">
                                                                                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="m5 12 4 4L19 6"/></svg>
                                                                                    Aplicar
                                                                                </button>
                                                                            </div>
                                                                        </div>
                                                                    </template>
                                                                </div>
                                                                <button type="button" wire:click="removeNewDayMark({{ $index }})" aria-label="Quitar la marca {{ $index + 1 }}" title="Quitar esta marca" class="attn-mark-remove focus:outline-none focus:ring-0"><svg class="h-[15px] w-[15px]" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 6h18M8 6V4h8v2m-9 0 1 14h8l1-14M10 10v6m4-6v6" /></svg></button>
                                                            </div>
                                                            <x-input-error for="newDayMarks.{{ $index }}" class="mt-[20px] text-[15px] leading-[20px]" />
                                                        </div>
                                                    @endforeach
                                                    @php
                                                        $nextMarkIsEntry = count($newDayMarks) % 2 === 0;
                                                    @endphp
                                                    <div class="min-w-0" wire:key="attendance-new-mark-add">
                                                        <p class="org-label block text-[15px]">Marca {{ count($newDayMarks) + 1 }} ({{ $nextMarkIsEntry ? 'Entrada' : 'Salida' }})</p>
                                                        <button type="button" wire:click="addNewDayMark" class="attn-mark-add focus:outline-none focus:ring-0"><svg class="h-[15px] w-[15px] shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 5v14M5 12h14"/></svg><span>Agregar {{ $nextMarkIsEntry ? 'entrada' : 'salida' }}</span></button>
                                                    </div>
                                                </div>
                                                <x-input-error for="newDayMarks" class="mt-[20px] text-[15px] leading-[20px]" />
                                                @if (count($newDayMarks) % 2 !== 0)
                                                    <p class="org-help attn-day-warning">Las marcas impares requieren revisión: el día no se paga hasta que queden en pares.</p>
                                                @endif
                                                    </section>
                                                    <section x-show="formSection === 'add'" x-cloak style="--admin-form-gap: 20px;">
                                                        <h2 class="admin-section-title mb-[20px]">Pago del día</h2>
                                                        <p class="org-help">Lo que dejes igual usa lo general (${{ number_format((float) $generalHourlyRate, 2) }} por hora y ${{ number_format((float) $generalBonusAmount, 2) }} de comida).</p>
                                                <div class="grid grid-cols-1 gap-[20px] sm:grid-cols-2">
                                                    <div class="min-w-0">
                                                        <label for="attendance-new-day-rate" class="org-label block text-[15px]">Pago por hora</label>
                                                        <input id="attendance-new-day-rate" type="number" min="0" step="0.01" wire:model.live.debounce.250ms="newDayHourlyRate" class="mt-[20px] block h-[50px] w-full rounded-xl border border-zinc-200 bg-white px-[20px] py-0 text-[15px] leading-[20px] text-black shadow-none outline-none focus:border-zinc-200 focus:outline-none focus:ring-0 disabled:cursor-not-allowed disabled:border-zinc-200 disabled:bg-zinc-100 disabled:text-zinc-400">
                                                        <x-input-error for="newDayHourlyRate" class="mt-[20px] text-[15px] leading-[20px]" />
                                                    </div>
                                                    <div class="min-w-0">
                                                        <label for="attendance-new-day-base" class="org-label block text-[15px]">Pago base fijo · opcional</label>
                                                        <input id="attendance-new-day-base" type="number" min="0" step="0.01" wire:model.live.debounce.250ms="newDayDailyPayAmount" placeholder="Horas × pago por hora" class="mt-[20px] block h-[50px] w-full rounded-xl border border-zinc-200 bg-white px-[20px] py-0 text-[15px] leading-[20px] text-black shadow-none outline-none focus:border-zinc-200 focus:outline-none focus:ring-0 disabled:cursor-not-allowed disabled:border-zinc-200 disabled:bg-zinc-100 disabled:text-zinc-400">
                                                        <x-input-error for="newDayDailyPayAmount" class="mt-[20px] text-[15px] leading-[20px]" />
                                                    </div>
                                                    <div class="min-w-0">
                                                        <label for="attendance-new-day-food" class="org-label block text-[15px]">Comida</label>
                                                        <input id="attendance-new-day-food" type="number" min="0" step="0.01" wire:model.live.debounce.250ms="newDayBonusAmount" @disabled($newDayDate !== '' && \Carbon\Carbon::hasFormat($newDayDate, 'Y-m-d') && \Carbon\Carbon::parse($newDayDate)->isWeekend()) class="mt-[20px] block h-[50px] w-full rounded-xl border border-zinc-200 bg-white px-[20px] py-0 text-[15px] leading-[20px] text-black shadow-none outline-none focus:border-zinc-200 focus:outline-none focus:ring-0 disabled:cursor-not-allowed disabled:border-zinc-200 disabled:bg-zinc-100 disabled:text-zinc-400">
                                                        <x-input-error for="newDayBonusAmount" class="mt-[20px] text-[15px] leading-[20px]" />
                                                    </div>
                                                    <div class="min-w-0">
                                                        <label for="attendance-new-day-bonus" class="org-label block text-[15px]">Bono del día</label>
                                                        <input id="attendance-new-day-bonus" type="number" min="0" step="0.01" wire:model.live.debounce.250ms="newDayExtraBonusAmount" class="mt-[20px] block h-[50px] w-full rounded-xl border border-zinc-200 bg-white px-[20px] py-0 text-[15px] leading-[20px] text-black shadow-none outline-none focus:border-zinc-200 focus:outline-none focus:ring-0 disabled:cursor-not-allowed disabled:border-zinc-200 disabled:bg-zinc-100 disabled:text-zinc-400">
                                                        <x-input-error for="newDayExtraBonusAmount" class="mt-[20px] text-[15px] leading-[20px]" />
                                                    </div>
                                                </div>
                                                @if ($newDayDate !== '' && \Carbon\Carbon::hasFormat($newDayDate, 'Y-m-d') && \Carbon\Carbon::parse($newDayDate)->isWeekend())
                                                    <p class="org-help">Los sábados y domingos no generan comida.</p>
                                                @endif
                                                <div class="attn-day-total mt-[20px]">
                                                    <span class="attn-day-muted">Total del día</span>
                                                    <span>${{ number_format($newDayCalculatedTotal, 2) }}</span>
                                                </div>
                                                    </section>

                                                    {{-- ===== ELIMINAR ===== --}}
                                                    @if ($selectedDate)
                                                        <section x-show="formSection === 'delete'" x-cloak style="--admin-form-gap: 20px;">
                                                            <h2 class="admin-section-title org-title15">¿Qué quieres hacer?</h2>
                                                            <div class="grid grid-cols-2 gap-[20px]">
                                                                <button type="button" @click="deleteMode = 'clear'" :aria-pressed="deleteMode === 'clear'" :class="deleteMode === 'clear' ? 'is-on' : ''" class="org-delete-option focus:outline-none focus:ring-0"><span class="org-delete-radio" aria-hidden="true"></span><span class="min-w-0 truncate">Quitar ajustes</span></button>
                                                                <button type="button" @click="deleteMode = 'exclude'" :aria-pressed="deleteMode === 'exclude'" :class="deleteMode === 'exclude' ? 'is-on' : ''" class="org-delete-option focus:outline-none focus:ring-0"><span class="org-delete-radio" aria-hidden="true"></span><span class="min-w-0 truncate">{{ $selectedDayExcluded ? 'Volver a incluir' : 'Quitar del informe' }}</span></button>
                                                            </div>
                                                            <div class="mt-[20px] flex flex-col gap-[20px]">
                                                                <p x-show="deleteMode === 'clear'" class="org-text20 text-[15px] text-black">{{ $selectedDayModified ? 'El día vuelve a las marcas del reloj y a los pagos generales. El historial se conserva.' : 'Este día no tiene ajustes individuales que quitar.' }}</p>
                                                                <p x-show="deleteMode === 'exclude'" x-cloak class="org-text20 text-[15px] text-black">{{ $selectedDayExcluded ? 'El día vuelve a contarse y a pagarse en el informe.' : 'El día no se cuenta ni se paga (por ejemplo, una marca de prueba). Puedes volver a incluirlo.' }}</p>
                                                                <p class="org-text20 org-after-label text-[15px] text-black">Las marcas del reloj nunca se borran y el cambio queda en el historial.</p>
                                                            </div>
                                                        </section>
                                                    @endif

                                                    {{-- Motivo: sirve para los tres apartados y queda en el historial --}}
                                                    <section style="--admin-form-gap: 20px;">
                                                        <h2 class="admin-section-title mb-[20px]">Motivo del cambio</h2>
                                                        <label for="attendance-change-comment" class="org-label block text-[15px]">Motivo</label>
                                                        <textarea id="attendance-change-comment" rows="3" maxlength="500" wire:model="modalChangeComment" placeholder="Describe por qué se corrige, se agrega, se quita o se vuelve a incluir esta jornada..." class="mt-[20px] block h-[50px] w-full rounded-xl border border-zinc-200 bg-white px-[20px] py-0 text-[15px] leading-[20px] text-black shadow-none outline-none focus:border-zinc-200 focus:outline-none focus:ring-0 disabled:cursor-not-allowed disabled:border-zinc-200 disabled:bg-zinc-100 disabled:text-zinc-400 attn-day-textarea resize-none"></textarea>
                                                        <x-input-error for="modalChangeComment" class="mt-[20px] text-[15px] leading-[20px]" />
                                                    </section>
                                                </div>
                                            </div>
                                        </div>
                                        <span x-show="visible" x-cloak class="administration-form-thumb" :style="`height:${height}px; transform:translateY(${top}px)`" aria-hidden="true"></span>
                                        <button type="button" :class="fadeBottom ? 'is-on' : ''" :tabindex="fadeBottom ? 0 : -1" :aria-hidden="! fadeBottom" @click="$el.parentElement.querySelector('[data-form-scroll]').scrollBy({ top: 250, behavior: 'smooth' })" class="org-scroll-hint focus:outline-none focus:ring-0" title="Hay más abajo" aria-label="Ver más abajo"><svg class="h-[18px] w-[18px]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m6 9 6 6 6-6" /></svg></button>
                                        {{-- Flecha hacia arriba: aparece cuando hay contenido arriba (por ejemplo, al llegar hasta abajo) --}}
                                        <button type="button" :class="fadeTop ? 'is-on' : ''" :tabindex="fadeTop ? 0 : -1" :aria-hidden="! fadeTop" @click="$el.parentElement.querySelector('[data-form-scroll]').scrollBy({ top: -250, behavior: 'smooth' })" class="org-scroll-hint is-up focus:outline-none focus:ring-0" title="Hay más arriba" aria-label="Ver más arriba"><svg class="h-[18px] w-[18px]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m6 15 6-6 6 6" /></svg></button>
                                    </div>

                                    {{-- Resumen de errores: siempre a la vista junto a los botones, aunque el campo con el error esté más arriba --}}
                                    @php
                                        $dayErrors = collect($errors->getMessages())->flatten()->unique();
                                    @endphp
                                    @if ($dayErrors->isNotEmpty())
                                        <div class="flex-shrink-0 border-t border-zinc-200 bg-white px-[20px] pt-[20px]" role="alert">
                                            <p class="text-red-700">No se pudo guardar. Revisa lo siguiente:</p>
                                            <ul class="mt-[20px] flex flex-col gap-[20px]">
                                                @foreach ($dayErrors as $dayError)
                                                    <li class="text-red-700">{{ $dayError }}</li>
                                                @endforeach
                                            </ul>
                                        </div>
                                    @endif

                                    {{-- Botones a la derecha y del mismo ancho, como en la ficha del organigrama --}}
                                    <footer class="flex flex-shrink-0 justify-end gap-[20px] border-t border-zinc-200 bg-white p-[20px]">
                                        <button type="button" wire:click="closeModal" class="admin-btn admin-btn-secondary inline-flex h-[50px] min-w-28 items-center justify-center rounded-xl px-[20px] text-[15px] leading-none transition hover:opacity-90 focus:outline-none focus:ring-0 org-foot-btn">Cancelar</button>
                                        @if ($selectedDate)
                                            <button type="button" x-show="formSection === 'delete' && deleteMode === 'clear'" x-cloak wire:click="clearDayAdjustment" wire:loading.attr="disabled" wire:target="clearDayAdjustment" @disabled(! $selectedDayModified) class="admin-btn admin-btn-primary inline-flex h-[50px] min-w-28 items-center justify-center gap-[20px] rounded-xl px-[20px] text-[15px] leading-none transition hover:opacity-90 focus:outline-none focus:ring-0 disabled:cursor-wait disabled:opacity-60 org-foot-btn org-foot-auto">Quitar ajustes</button>
                                            <button type="button" x-show="formSection === 'delete' && deleteMode === 'exclude'" x-cloak wire:click="toggleDayExcluded" wire:loading.attr="disabled" wire:target="toggleDayExcluded" class="{{ $selectedDayExcluded ? 'admin-btn admin-btn-primary inline-flex h-[50px] min-w-28 items-center justify-center gap-[20px] rounded-xl px-[20px] text-[15px] leading-none transition hover:opacity-90 focus:outline-none focus:ring-0 disabled:cursor-wait disabled:opacity-60 org-foot-btn org-foot-auto' : 'org-delete-btn org-foot-btn bg-red-600 inline-flex items-center justify-center text-[15px] focus:outline-none focus:ring-0' }}">{{ $selectedDayExcluded ? 'Volver a incluir' : 'Quitar día' }}</button>
                                        @endif
                                        <button type="submit" x-show="formSection !== 'delete'" wire:loading.attr="disabled" wire:target="saveDayAdjustment,saveNewDay" class="admin-btn admin-btn-primary inline-flex h-[50px] min-w-28 items-center justify-center gap-[20px] rounded-xl px-[20px] text-[15px] leading-none transition hover:opacity-90 focus:outline-none focus:ring-0 disabled:cursor-wait disabled:opacity-60 org-foot-btn">
                                            <span wire:loading.remove wire:target="saveDayAdjustment,saveNewDay" x-text="formSection === 'add' ? 'Agregar' : 'Guardar'">Guardar</span>
                                            <span wire:loading wire:target="saveDayAdjustment,saveNewDay">Guardando...</span>
                                        </button>
                                    </footer>
                                </form>
                            </div>
                        </div>
                    @endteleport
                @endif
            </div>
        </div>
    </div>

    <!-- Control de pantalla completa (igual que en Panel general, Administración y Reportes de soporte) -->

    {{-- La ficha de usuario es la misma del organigrama (modo «solo ficha»): al hacer clic en una persona se abre en «Checador». --}}
    @push('modals')
        @livewire('administracion.panel-administracion', ['fichaOnly' => true], key('reloj-checador-ficha'))
    @endpush
</div>
