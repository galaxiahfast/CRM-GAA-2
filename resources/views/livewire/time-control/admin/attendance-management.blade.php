{{-- Reloj Checador (administración) con el diseño de Inicio, Organigrama y Panel General: título de 30px, secciones con
     título de 18px y descripción gris, etiquetas (chips) de 50px, tarjetas con borde gris de 1px y esquinas de 18px y 20px
     exactos entre todo. Solo cambia la presentación; la lógica vive en App\Livewire\TimeControl\Admin\AttendanceManagement. --}}
<div
    data-panel
    data-attendance-admin
    class="relative isolate min-h-[calc(var(--app-dvh)-123px)] w-full min-w-0 overflow-hidden text-[15px]"
    x-data="{
        viewScale: 100,
        isFullscreen: false,
        isCompact: window.innerWidth / window.appAutoScale() < 1024,
        scaledHeight: null,
        observer: null,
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
                init() { this.syncFromValue(); },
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
            this.$nextTick(() => {
                this.observer = new ResizeObserver(() => this.syncHeight());
                this.observer.observe(this.$refs.scaled);
                this.syncHeight();
            });
        },
        destroy() {
            this.observer?.disconnect();
            document.removeEventListener('fullscreenchange', this.onFullscreen);
        },
        syncHeight() {
            if (this.$refs.scaled) this.scaledHeight = Math.ceil(this.$refs.scaled.offsetHeight * (this.viewScale / 100));
        },
        setScale(value) {
            this.viewScale = Math.min(100, Math.max(70, Number(value) || 100));
            try { localStorage.setItem('admin-attendance-view-scale', String(this.viewScale)); } catch (error) {}
            this.$nextTick(() => this.syncHeight());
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
    @resize.window.debounce.150ms="isCompact = window.innerWidth / window.appAutoScale() < 1024; syncHeight()"
>
    <x-panel-styles />

    <style>
        /* Desplazamiento fino con el color de acento del panel */
        .attendance-scrollbar,
        .attendance-results-body-scroll {
            scrollbar-width: thin;
            scrollbar-color: var(--panel-accent) transparent;
            overscroll-behavior: contain;
        }
        .attendance-scrollbar::-webkit-scrollbar,
        .attendance-results-body-scroll::-webkit-scrollbar { width: 6px; height: 6px; }
        .attendance-scrollbar::-webkit-scrollbar-track,
        .attendance-results-body-scroll::-webkit-scrollbar-track { background: transparent; }
        .attendance-scrollbar::-webkit-scrollbar-thumb,
        .attendance-results-body-scroll::-webkit-scrollbar-thumb { background: var(--panel-accent); border-radius: 9999px; }

        /* Tabla de jornadas: columnas fijas con desplazamiento horizontal sincronizado */
        .attendance-results-row {
            display: grid;
            width: 1740px;
            grid-template-columns: 130px 150px 340px 190px 160px 150px 130px 130px 160px 200px;
        }
        .attendance-results-cell {
            position: relative;
            display: flex;
            align-items: center;
            justify-content: center;
            min-width: 0;
            padding: 0 15px;
            text-align: center;
            font-size: 17px;
            line-height: 1.3;
        }
        .attendance-table-head .attendance-results-cell { font-size: 16px; }
        .attendance-results-cell:not(:last-child)::after {
            content: '';
            position: absolute;
            right: 0;
            top: 50%;
            width: 1px;
            height: 20px;
            background: var(--panel-border);
            transform: translateY(-50%);
        }
        .attendance-row:hover { background-color: var(--panel-subtle); }
        .attendance-row-modified,
        .attendance-row-modified:hover {
            background-color: color-mix(in srgb, var(--panel-accent) 8%, transparent);
            box-shadow: inset 4px 0 0 var(--panel-accent);
        }
        .attendance-row-review,
        .attendance-row-review:hover {
            background-color: var(--panel-danger-soft);
            box-shadow: inset 4px 0 0 var(--panel-danger);
        }
        .attendance-pill {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            border: 1px solid color-mix(in srgb, currentColor 45%, transparent);
            border-radius: 9999px;
            padding: 3px 12px;
            white-space: nowrap;
        }
        .attendance-dot {
            display: inline-block;
            height: 10px;
            width: 10px;
            flex-shrink: 0;
            border-radius: 9999px;
            background-color: currentColor;
        }
        /* Casillas: la palomita la dibuja el icono de cada tarjeta; el plugin de formularios no debe rellenar el cuadro */
        [data-attendance-admin] input[type="checkbox"].panel-field:checked {
            background-color: var(--panel-surface);
            background-image: none;
            border-color: var(--panel-border);
        }
        #attendance-edit-modal input[type="number"] { appearance: textfield; -moz-appearance: textfield; }
        #attendance-edit-modal input[type="number"]::-webkit-inner-spin-button,
        #attendance-edit-modal input[type="number"]::-webkit-outer-spin-button { margin: 0; -webkit-appearance: none; }

        /* Respuesta al pasar el cursor y al seleccionar */
        [data-panel] button.panel-field { cursor: pointer; transition: background-color 150ms ease; }
        [data-panel] button.panel-field:hover { background-color: var(--panel-hover); }
        .attendance-pick { transition: background-color 150ms ease; }
        .attendance-pick:hover { background-color: var(--panel-hover); }
        .attendance-pick:has(input:checked) { background-color: color-mix(in srgb, var(--panel-accent) 8%, transparent); }
        .attendance-pick:has(input:checked):hover { background-color: color-mix(in srgb, var(--panel-accent) 14%, transparent); }

        /* Botón principal: en tema oscuro usa el azul de marca en lugar de blanco */
        html.module-dark-theme [data-panel] .panel-button { background-color: #1A3A6B; color: #ffffff; }
        html.module-dark-theme [data-panel] .panel-button:hover { background-color: #234b88; }
        [data-panel] .panel-button:disabled { cursor: not-allowed; opacity: .6; }

        /* Celular y tablet: cada jornada se muestra como una tarjeta, sin desplazamiento horizontal */
        @media (max-width: 1023px) {
            .attendance-table-head,
            .attendance-table-hscroll { display: none !important; }
            .attendance-table-body { height: auto !important; overflow: visible !important; }
            .attendance-table-inner { width: auto !important; min-height: 0 !important; }
            .attendance-table-empty { height: auto !important; padding-top: 30px; padding-bottom: 30px; }
            .attendance-results-row {
                width: auto;
                height: auto !important;
                grid-template-columns: repeat(2, minmax(0, 1fr));
                gap: 15px 20px;
                padding: 20px;
            }
            .attendance-results-cell { flex-direction: column; align-items: flex-start; justify-content: flex-start; padding: 0; text-align: left; }
            .attendance-results-cell::after { display: none; }
            .attendance-results-cell:empty { display: none; }
            .attendance-results-cell[data-label]::before { content: attr(data-label); display: block; margin-bottom: 5px; color: var(--panel-muted); }
            .attendance-results-row > :nth-child(1) { order: 10; grid-column: 1 / -1; }
            .attendance-results-row > :nth-child(1)::before { display: none !important; }
            .attendance-results-row > :nth-child(2) { order: 1; }
            .attendance-results-row > :nth-child(10) { order: 2; }
            .attendance-results-row > :nth-child(3) { order: 3; grid-column: 1 / -1; }
            .attendance-results-row > :nth-child(4) { order: 4; }
            .attendance-results-row > :nth-child(5) { order: 5; }
            .attendance-results-row > :nth-child(6) { order: 6; }
            .attendance-results-row > :nth-child(7) { order: 7; }
            .attendance-results-row > :nth-child(8) { order: 8; }
            .attendance-results-row > :nth-child(9) { order: 9; }
            .attendance-cell-marks > div { flex-wrap: wrap !important; justify-content: flex-start !important; gap: 5px 10px !important; }
            .attendance-table-total .attendance-cell-total-title { grid-column: 1 / -1; }
            .attendance-results-cell .panel-icon-button { height: 40px; width: 40px; }
        }
        @media (max-width: 639px) {
            .attendance-export-bar > button { justify-content: flex-start; }
            .attendance-pick label { gap: 10px; padding-left: 15px; padding-right: 0; }
            .attendance-pick .truncate,
            [data-attendance-admin] .panel-header .truncate { overflow: visible; text-overflow: clip; white-space: normal; }
        }
        /* Mismo formato que Cronómetro, Chat de soporte y Gestión de Respaldos: botones con 20px de relleno, iconos de 15px
           y verde para lo principal. */
        [data-attendance-admin] { --attn-green: #15803d; }
        html.module-dark-theme [data-attendance-admin] { --attn-green: #4ade80; }
        [data-attendance-admin] .admin-attn-btn { display: inline-flex; align-items: center; justify-content: center; gap: 10px; padding: 20px; border: 1px solid var(--panel-border); border-radius: 12px; background: var(--panel-surface); color: var(--panel-text); line-height: 1; white-space: nowrap; transition: background-color 150ms ease, border-color 150ms ease, color 150ms ease; }
        [data-attendance-admin] .admin-attn-btn:hover { background: var(--panel-subtle); }
        [data-attendance-admin] .admin-attn-btn[aria-selected="true"] { border-color: var(--attn-green); background: color-mix(in srgb, var(--attn-green) 12%, var(--panel-surface)); color: var(--attn-green); }
        [data-attendance-admin] .admin-attn-btn-danger { color: var(--panel-danger); }
        [data-attendance-admin] .admin-attn-btn:focus { outline: none; box-shadow: none; }
        [data-attendance-admin] .panel-button:not(.admin-attn-btn) { border: 1px solid var(--attn-green); background: color-mix(in srgb, var(--attn-green) 12%, var(--panel-surface)); color: var(--attn-green); }
        [data-attendance-admin] .panel-button:not(.admin-attn-btn):hover:not(:disabled) { background: color-mix(in srgb, var(--attn-green) 20%, var(--panel-surface)); }
        /* La tarjeta «Preparar informe» mide lo que queda de pantalla (sin hueco abajo); el enlace de la guía en verde */
        [data-attendance-admin] .attn-link { color: var(--attn-green); transition: opacity 150ms ease; }
        [data-attendance-admin] .attn-link:hover { opacity: .75; }
        @media (min-width: 1024px) { [data-attendance-admin] .attn-prepare-card { min-height: 600px; } }

        /* ===== Diseño de Inicio / Organigrama / Panel General ===== */
        [data-attendance-admin] { zoom: calc(1 / var(--app-zoom, 1)); --panel-border: #a1a1aa; --panel-hover: #f1f1f4; --dash-green: #15803d; --dash-muted: #6b6b6b; --dash-soft: color-mix(in srgb, var(--panel-accent) 6%, var(--panel-surface)); color: var(--panel-text); }
        html.module-dark-theme [data-attendance-admin] { --panel-page: #09090b; --panel-surface: #09090b; --panel-header: #0f0f12; --panel-subtle: #0c0c0f; --panel-hover: #131316; --panel-border: #52525b; --panel-text: #ffffff; --dash-green: #4ade80; --dash-muted: #949494; --dash-soft: #111116; background-color: var(--panel-page); }
        [data-attendance-admin] :is(h1, h2, h3, p, .dash-t) { margin: 0; text-box: trim-both cap alphabetic; }
        [data-attendance-admin] .dash-title { font-size: 30px; font-weight: 600; line-height: calc(.7em + 20px); letter-spacing: -.02em; }
        [data-attendance-admin] .dash-sub { margin-top: 20px; font-size: 15px; line-height: calc(.7em + 20px); color: var(--dash-muted); }
        [data-attendance-admin] .dash-h2 { font-size: 18px; font-weight: 600; line-height: calc(.7em + 20px); letter-spacing: -.01em; }
        [data-attendance-admin] .dash-muted { font-size: 15px; line-height: calc(.7em + 20px); color: var(--dash-muted); }
        [data-attendance-admin] p.dash-muted { margin-top: 20px; }
        [data-attendance-admin] .dash-head { display: grid; grid-template-columns: minmax(0, 1fr) auto; align-items: end; column-gap: 20px; margin-bottom: 20px; }
        [data-attendance-admin] .dash-head > .dash-meta { margin-top: -50px; }
        @media (max-width: 767px) { [data-attendance-admin] .dash-head { display: flex; flex-direction: column; align-items: flex-start; gap: 20px; } [data-attendance-admin] .dash-head > .dash-meta { margin-top: 0; } }
        [data-attendance-admin] .dash-hero { display: flex; flex-wrap: wrap; align-items: flex-end; justify-content: space-between; gap: 20px; }
        [data-attendance-admin] .dash-meta { display: flex; flex-wrap: wrap; align-items: center; gap: 20px; }
        [data-attendance-admin] .dash-chip { display: inline-flex; align-items: center; justify-content: center; gap: 10px; min-height: 50px; padding: 0 20px; border: 1px solid var(--panel-border); border-radius: 18px; background: var(--panel-surface); font-size: 15px; line-height: 1; color: var(--panel-text); white-space: nowrap; transition: border-color 150ms ease, background-color 150ms ease; }
        [data-attendance-admin] button.dash-chip:hover:not(:disabled) { border-color: var(--panel-text); }
        [data-attendance-admin] .dash-chip.is-on { border-color: var(--panel-text); background: var(--panel-text); color: var(--panel-surface); }
        [data-attendance-admin] .dash-chip:disabled { opacity: .4; cursor: default; }
        [data-attendance-admin] .dash-link { color: var(--dash-green); font-weight: 500; }
        [data-attendance-admin] .dash-card { border: 1px solid var(--panel-border); border-radius: 18px; background: var(--panel-surface); padding: 20px; transition: background-color 150ms ease; }
        [data-attendance-admin] .dash-card.is-link { cursor: pointer; }
        [data-attendance-admin] .dash-card.is-link:hover:not(:disabled) { background: var(--panel-hover); }
        [data-attendance-admin] .dash-card-title { display: block; font-size: 15px; font-weight: 600; line-height: calc(.7em + 20px); }
        [data-attendance-admin] .dash-card-text { display: block; margin-top: 20px; font-size: 15px; line-height: calc(.7em + 20px); color: var(--dash-muted); }
        [data-attendance-admin] .dash-label { font-size: 15px; line-height: 15px; color: var(--dash-muted); }
        [data-attendance-admin] .truncate { overflow: clip; overflow-clip-margin: 10px; }
        [data-attendance-admin] .dash-avatar { display: grid; height: 50px; width: 50px; flex-shrink: 0; place-items: center; overflow: hidden; border: 1px solid var(--panel-border); border-radius: 9999px; background: var(--dash-soft); font-size: 15px; font-weight: 600; }
        [data-attendance-admin] .dash-icon-btn { display: grid; height: 36px; width: 36px; place-items: center; border-radius: 12px; color: var(--dash-muted); transition: color 150ms ease, background-color 150ms ease; }
        [data-attendance-admin] .dash-icon-btn:hover { color: var(--panel-text); background: var(--panel-hover); }
        /* Campos de 50px con esquinas de 18px; al pasar el puntero solo el contorno en negro */
        [data-attendance-admin] .dash-field { min-height: 50px; border: 1px solid var(--panel-border) !important; border-radius: 18px !important; background: var(--panel-surface) !important; color: var(--panel-text); box-shadow: none !important; transition: border-color 150ms ease; }
        [data-attendance-admin] .dash-field:hover { border-color: var(--panel-text) !important; }
        [data-attendance-admin] .dash-field:focus { outline: none !important; box-shadow: none !important; }
        [data-attendance-admin] .dash-field::placeholder { color: var(--dash-muted); }
        /* Botón principal en negro (blanco en oscuro), 50px y esquinas de 18px, como «Guardar» del organigrama */
        [data-attendance-admin] .dash-primary { display: inline-flex; min-height: 50px; width: 100%; align-items: center; justify-content: center; gap: 10px; padding: 0 20px; border: 1px solid var(--panel-text); border-radius: 18px; background: var(--panel-text); color: var(--panel-surface); font-size: 15px; line-height: 1; transition: opacity 150ms ease; }
        [data-attendance-admin] .dash-primary:hover:not(:disabled) { opacity: .85; }
        [data-attendance-admin] .dash-primary:disabled { opacity: .5; cursor: wait; }
        /* Calendario flotante como las listas de Inicio */
        [data-attendance-admin] .dash-popover { border: 1px solid var(--panel-border); border-radius: 18px; background: var(--panel-surface); box-shadow: 0 0 30px rgba(15, 23, 42, .12); }
        [data-attendance-admin] .dash-day { border-color: transparent; transition: background-color 150ms ease; }
        [data-attendance-admin] .dash-day:hover { background: var(--panel-hover); }
        [data-attendance-admin] .dash-day.is-today { border-color: var(--panel-border); }
        [data-attendance-admin] .dash-day.is-out { color: var(--dash-muted); opacity: .6; }
        [data-attendance-admin] .dash-day.is-on { border-color: var(--panel-text); background: var(--panel-text); color: var(--panel-surface); }
        /* Casillas negras con esquinas redondeadas, como en el organigrama */
        [data-attendance-admin] .dash-check { display: inline-grid; height: 16px; width: 16px; flex-shrink: 0; place-items: center; border: 1.5px solid var(--panel-text); border-radius: 5px; background: var(--panel-surface); color: var(--panel-surface); }
        [data-attendance-admin] .dash-check.is-on { background: var(--panel-text); }
        [data-attendance-admin] input.dash-check-input { border: 1.5px solid var(--panel-text) !important; border-radius: 5px !important; background: var(--panel-surface) !important; }
        [data-attendance-admin] input.dash-check-input:checked { background: var(--panel-text) !important; }
        /* Tarjetas de personas: al pasar el puntero solo el fondo gris claro; la elegida con el contorno en negro */
        [data-attendance-admin] .attendance-pick { transition: background-color 150ms ease, border-color 150ms ease; }
        [data-attendance-admin] .attendance-pick:hover { background: var(--panel-hover); }
        [data-attendance-admin] .attendance-pick:has(input:checked) { border-color: var(--panel-text); background: var(--panel-surface); }
        [data-attendance-admin] .attendance-pick:has(input:checked):hover { background: var(--panel-hover); }
        /* Lista de personas del informe y renglones del historial como «En línea ahora» de Inicio */
        [data-attendance-admin] .dash-feed { overflow: hidden; border: 1px solid var(--panel-border); border-radius: 18px; background: var(--panel-surface); }
        [data-attendance-admin] .dash-feed-row { display: flex; align-items: center; gap: 20px; padding: 20px; transition: background-color 150ms ease; }
        [data-attendance-admin] .dash-feed-row:hover, [data-attendance-admin] .dash-feed-row.is-on { background: var(--panel-hover); }
        [data-attendance-admin] .dash-history-row + .dash-history-row { border-top: 1px solid var(--panel-border); }
        /* Tabla: encabezado en blanco con letra seminegrita, renglones con línea fina y fondo gris claro al pasar el puntero */
        [data-attendance-admin] .attendance-results-cell { font-size: 15px; }
        [data-attendance-admin] .attendance-table-head .attendance-results-cell { font-size: 15px; }
        [data-attendance-admin] .attendance-row:hover { background-color: var(--panel-hover); }
        [data-attendance-admin] .attendance-row-modified, [data-attendance-admin] .attendance-row-modified:hover { background-color: color-mix(in srgb, #1A3A6B 7%, transparent); box-shadow: inset 4px 0 0 #1A3A6B; }
        [data-attendance-admin] .attendance-row-review, [data-attendance-admin] .attendance-row-review:hover { background-color: color-mix(in srgb, #dc2626 7%, transparent); box-shadow: inset 4px 0 0 #dc2626; }
        [data-attendance-admin] .attendance-pill { gap: 10px; min-height: 36px; padding: 0 15px; border: 1px solid var(--panel-border); border-radius: 18px; background: var(--panel-surface); color: var(--panel-text); }
        [data-attendance-admin] .attendance-pill::before { content: ''; height: 8px; width: 8px; border-radius: 9999px; background: currentColor; }
        [data-attendance-admin] .attendance-pill.is-ok::before, [data-attendance-admin] .attendance-dot.is-ok { background: #15803d; }
        [data-attendance-admin] .attendance-pill.is-review::before, [data-attendance-admin] .attendance-dot.is-review { background: #dc2626; }
        [data-attendance-admin] .attendance-pill.is-fixed::before, [data-attendance-admin] .attendance-dot.is-fixed { background: #1A3A6B; }
        [data-attendance-admin] .attendance-dot { height: 8px; width: 8px; }
        /* Barras de desplazamiento finas en negro (blanco en oscuro), como en Panel General */
        [data-attendance-admin] :is(.attendance-scrollbar, .attendance-results-body-scroll) { scrollbar-color: var(--panel-text) transparent; }
        [data-attendance-admin] :is(.attendance-scrollbar, .attendance-results-body-scroll)::-webkit-scrollbar-thumb { background: var(--panel-text); }
        /* Generar informe: lista de personas como «En línea ahora» (foto de 50px, nombre e ID, casilla a la derecha) */
        [data-attendance-admin] .dash-feed-avatar { height: 50px; width: 50px; flex: none; border-radius: 9999px; object-fit: cover; }
        [data-attendance-admin] .attn-area-row { display: flex; align-items: center; gap: 20px; padding: 20px; border-bottom: 1px solid var(--panel-border); }
        [data-attendance-admin] .attendance-pick:has(input:checked) { background: var(--panel-hover); }
        /* El lápiz para cambiar el ID solo aparece al pasar el puntero por la persona */
        [data-attendance-admin] .dash-head.dash-head-stack { display: flex; flex-direction: column; align-items: flex-start; gap: 20px; }
        [data-attendance-admin] .dash-head.dash-head-stack > .dash-meta { margin-top: 0; }
        /* Resumen del costado: tres renglones con la etiqueta en gris y el valor a la derecha, separados por líneas finas */
        [data-attendance-admin] .attn-summary { border-top: 1px solid var(--panel-border); }
        [data-attendance-admin] .attn-summary-row { display: flex; align-items: center; justify-content: space-between; gap: 20px; padding: 20px 0; border-bottom: 1px solid var(--panel-border); font-size: 15px; line-height: 15px; }
        [data-attendance-admin] .attn-summary-row > span { color: var(--dash-muted); }
        [data-attendance-admin] .attn-summary-row > strong { font-weight: 600; text-align: right; }
        /* Filtro dentro del buscador (como el del organigrama): botón de 40px y menú con «Mostrar» y «Seleccionar» */
        [data-attendance-admin] .attn-filter-btn { position: absolute; right: 5px; top: 5px; display: grid; height: 37px; width: 37px; place-items: center; border-radius: 14px; color: var(--panel-text); transition: background-color 150ms ease; }
        [data-attendance-admin] .attn-filter-btn:hover, [data-attendance-admin] .attn-filter-btn.is-active { background: var(--panel-hover); }
        [data-attendance-admin] .attn-filter-menu { position: absolute; right: 0; top: calc(100% + 10px); z-index: 30; width: 240px; overflow: hidden; border: 1px solid var(--panel-border); border-radius: 18px; background: var(--panel-surface); box-shadow: 0 0 30px rgba(15, 23, 42, .12); }
        [data-attendance-admin] .attn-filter-label { display: block; padding: 20px 20px 5px; font-size: 13px; line-height: 13px; color: var(--dash-muted); }
        [data-attendance-admin] .attn-filter-option { display: flex; width: 100%; align-items: center; justify-content: space-between; gap: 20px; padding: 15px 20px; text-align: left; font-size: 15px; line-height: 18px; transition: background-color 150ms ease; }
        [data-attendance-admin] .attn-filter-option:hover, [data-attendance-admin] .attn-filter-option[aria-selected="true"] { background: var(--panel-hover); }
        /* El nombre va en un solo renglón y, si no cabe, termina en «…» (así todos los recuadros miden lo mismo); la foto mide 40px */
        [data-attendance-admin] .attn-person-name { overflow: clip; overflow-clip-margin: 6px; text-overflow: ellipsis; white-space: nowrap; } /* el recorte deja 6px de margen para que no se corten acentos ni la parte baja de las letras */
        [data-attendance-admin] .attn-person-avatar { height: 40px; width: 40px; }
        /* El lápiz para cambiar el ID va pegado al ID (pequeño) y no le quita ancho al nombre */
        [data-attendance-admin] .attn-person-id { text-box: trim-both cap alphabetic; }
        /* El check tiene su propia zona (36px) para marcar sin abrir la ventana; el resto del recuadro abre la configuración del checador */
        [data-attendance-admin] .attendance-pick .attn-pick-check { height: 36px; width: 36px; margin: -10px -10px -10px 0; }
        [data-attendance-admin] .attendance-pick:focus-visible { outline: 2px solid var(--panel-text); outline-offset: 2px; }
        /* Personas en pares (dos columnas por área) */
        [data-attendance-admin] .attn-pair-grid { display: grid; grid-template-columns: repeat(1, minmax(0, 1fr)); }
        @media (min-width: 768px) { [data-attendance-admin] .attn-pair-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
        @media (min-width: 1280px) { [data-attendance-admin] .attn-pair-grid { grid-template-columns: repeat(3, minmax(0, 1fr)); } }
        /* Cada persona en su propio recuadro (borde gris, 18px) con 20px entre ellos; la foto con borde */
        [data-attendance-admin] .attn-pair-grid { gap: 20px; padding: 20px; }
        [data-attendance-admin] .attn-pair-grid > .attendance-pick { min-width: 0; border: 1px solid var(--panel-border); border-radius: 18px; }
        [data-attendance-admin] .attn-person-avatar { border: 1px solid var(--panel-border); }
        /* Atajos de periodo: etiquetas pequeñas (40px) */
        [data-attendance-admin] .attn-preset { display: inline-flex; min-height: 40px; align-items: center; justify-content: center; padding: 0 10px; white-space: nowrap; border: 1px solid var(--panel-border); border-radius: 14px; background: var(--panel-surface); font-size: 15px; line-height: 1; transition: border-color 150ms ease; }
        [data-attendance-admin] .attn-preset:hover { border-color: var(--panel-text); }
        /* Lista de marcadas en el costado */
        [data-attendance-admin] .attn-selected-row { display: flex; align-items: center; gap: 15px; font-size: 15px; line-height: 18px; }
        /* Cuadros del resumen: etiqueta gris arriba y el valor grande sin negritas; entran subiendo en cascada como en Panel General */
        [data-attendance-admin] .attn-tile { animation: dash-rise 450ms cubic-bezier(.16, 1, .3, 1) both; animation-delay: calc(var(--d, 0) * 1ms); }
        [data-attendance-admin] .dash-card.attn-tile { display: flex; min-width: 0; flex-direction: column; gap: 20px; }
        [data-attendance-admin] .attn-tile-label { font-size: 15px; line-height: 15px; color: var(--panel-text); }
        [data-attendance-admin] .attn-tile-value { display: block; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; color: var(--dash-muted); font-size: 15px; font-weight: 400; line-height: 15px; font-variant-numeric: tabular-nums; letter-spacing: -.01em; }
        [data-panel][data-attendance-admin] .attn-tile .attn-tile-value > span { display: inline-block; font-size: 15px; line-height: 15px; }
        [data-panel][data-attendance-admin] .attn-tile .attn-tile-value > span.attn-tile-of { margin-left: 5px; font-size: 15px; line-height: 15px; color: inherit; }
        [data-attendance-admin] .dash-feed .attn-selected-row { gap: 15px; padding: 15px 20px; font-size: 15px; line-height: 18px; }
        @keyframes dash-rise { from { opacity: 0; translate: 0 16px; } to { opacity: 1; translate: 0 0; } }
        @media (prefers-reduced-motion: reduce) { [data-attendance-admin] .attn-tile { animation: none; } }
        /* Calendario de la app dentro del reloj checador: el campo con el formato de los demás (50px, borde gris, 18px) */
        [data-attendance-admin] .app-date-trigger { font-size: 15px; line-height: 15px; color: var(--panel-text); transition: border-color 150ms ease; }
        [data-attendance-admin] .app-date-trigger:hover { border-color: var(--panel-text); }
        /* Mismo formato que los campos del organigrama: 15px arriba y abajo del texto de 15px, 20px a los lados y 47px de alto
           (relleno real, se ve en el inspector). Aplica a campos, calendarios, atajos, etiquetas y botones de esta pantalla. */
        [data-panel][data-attendance-admin] :is(.dash-field, .app-date-trigger, .attn-preset, .dash-chip, .dash-primary) { box-sizing: border-box !important; height: 47px !important; min-height: 47px !important; padding-top: 15px !important; padding-bottom: 15px !important; font-size: 15px !important; line-height: 15px !important; }
        [data-panel][data-attendance-admin] :is(.app-date-trigger, .attn-preset, .dash-chip, .dash-primary) { padding-left: 20px !important; padding-right: 20px !important; }
        [data-panel][data-attendance-admin] .attn-preset { border-radius: 18px; }
        [data-panel][data-attendance-admin] input.dash-field { padding-left: 50px !important; }
        /* Atajos de periodo como cuadros (2 × 2): ícono, nombre y qué fechas toma; al pasar el puntero el fondo gris claro y el elegido con borde negro */
        [data-attendance-admin] .attn-range { display: flex; min-width: 0; flex-direction: column; align-items: flex-start; justify-content: flex-start; gap: 20px; padding: 20px; border: 1px solid var(--panel-border); border-radius: 18px; background: var(--panel-surface); color: var(--panel-text); text-align: left; transition: background-color 150ms ease, border-color 150ms ease; }
        [data-attendance-admin] .attn-range > svg { margin-bottom: auto; color: var(--dash-muted); transition: color 150ms ease; }
        [data-attendance-admin] .attn-range:hover { background: var(--panel-hover); }
        [data-attendance-admin] .attn-range.is-on { border-color: var(--panel-text); }
        [data-attendance-admin] .attn-range.is-on > svg { color: var(--panel-text); }
        [data-panel][data-attendance-admin] .attn-range .attn-range-title { font-size: 15px; line-height: 15px; }
        [data-panel][data-attendance-admin] .attn-range .attn-range-note { font-size: 15px; line-height: 15px; color: var(--dash-muted); }
        /* Animaciones que se repiten (suaves) para que el costado no se vea estático */
        [data-attendance-admin] .attn-range { position: relative; }
        /* Cuadros del resumen: el fondo gris claro pasa de uno al siguiente (1.5 s cada uno) y vuelve a empezar */
        [data-attendance-admin] .dash-card.attn-vcard { display: flex; min-width: 0; flex-direction: column; gap: 20px; }
        [data-attendance-admin] .attn-turn { position: relative; isolation: isolate; }
        [data-attendance-admin] .attn-turn::before { content: ''; position: absolute; inset: 0; z-index: -1; border-radius: inherit; background: var(--panel-hover); opacity: 0; pointer-events: none; animation: attn-turn 12s ease-in-out infinite; animation-delay: calc(var(--i, 0) * 1.5s); }
        @keyframes attn-turn { 0%, 100% { opacity: 0; } 3%, 10% { opacity: 1; } 12.5% { opacity: 0; } }
        @media (prefers-reduced-motion: reduce) { [data-attendance-admin] .attn-turn::before { animation: none; } }
        /* «Ver resultados» con el formato de Panel General: tabla sin negritas ni líneas divisorias, personas en recuadros con foto y descargas al costado */
        [data-attendance-admin] .attendance-results-cell { font-weight: 400; }
        [data-attendance-admin] .attendance-results-cell::after { display: none; }
        [data-attendance-admin] .attendance-table-head .attendance-results-cell { color: var(--dash-muted); }
        [data-attendance-admin] .attendance-row:hover { background: var(--panel-hover); }
        [data-attendance-admin] .attendance-row-modified, [data-attendance-admin] .attendance-row-modified:hover,
        [data-attendance-admin] .attendance-row-review, [data-attendance-admin] .attendance-row-review:hover { box-shadow: none; }
        [data-attendance-admin] .attn-legend { font-size: 15px; line-height: 15px; color: var(--dash-muted); }
        [data-attendance-admin] .attn-result-person { display: flex; min-width: 0; flex-shrink: 0; align-items: center; gap: 20px; padding: 20px; border: 1px solid var(--panel-border); border-radius: 18px; background: var(--panel-surface); transition: background-color 150ms ease, border-color 150ms ease; }
        [data-attendance-admin] .attn-result-person:hover { background: var(--panel-hover); }
        [data-attendance-admin] .attn-result-person.is-on { border-color: var(--panel-text); }
        [data-attendance-admin] .attendance-export-bar .dash-card.is-link { transition: background-color 150ms ease; }
        /* Tabla de jornadas (estructura de la de becarios, formato de Panel General): crece con las jornadas, sin scroll vertical */
        [data-attendance-admin] .attn-results-card { overflow: hidden; }
        [data-attendance-admin] .attn-results-table { width: 100%; min-width: 960px; table-layout: fixed; border-collapse: separate; border-spacing: 0; font-size: 15px; line-height: 15px; }
        [data-attendance-admin] .attn-results-table :is(th, td) { padding: 20px 10px; font-weight: 400; text-align: center; vertical-align: middle; white-space: nowrap; }
        [data-attendance-admin] .attn-results-table :is(th, td):first-child { padding-left: 20px; }
        [data-attendance-admin] .attn-results-table :is(th, td):last-child { padding-right: 20px; }
        [data-attendance-admin] .attn-results-table thead th { color: var(--dash-muted); white-space: nowrap; }
        [data-attendance-admin] .attn-results-table tbody tr { transition: background-color 150ms ease; }
        [data-attendance-admin] .attn-results-table tbody tr.attendance-row:hover { background: var(--panel-hover); }
        [data-attendance-admin] .attn-results-table tfoot td { white-space: nowrap; }
        [data-attendance-admin] .attn-results-table .attn-results-empty { padding: 50px 20px; color: var(--dash-muted); }
        /* Acciones una encima de otra (no ocupan ancho) */
        [data-attendance-admin] .attn-row-actions { display: flex; flex-direction: column; align-items: center; gap: 5px; }
        /* Marcas una debajo de otra (máximo 4); si hay más, «…» y un globo con todas al pasar el puntero */
        [data-attendance-admin] .attn-mark-list { display: inline-flex; flex-direction: column; align-items: center; gap: 10px; font-variant-numeric: tabular-nums; outline: none; }
        [data-attendance-admin] .attn-mark-list[x-data] { cursor: help; }
        [data-attendance-admin] .attn-mark-more { line-height: 10px; color: var(--dash-muted); }
        .attn-marks-balloon { position: fixed; z-index: 200001; display: flex; flex-direction: column; gap: 20px; max-height: calc(100dvh - 120px); overflow-y: auto; padding: 20px; border: 1px solid #a1a1aa; border-radius: 18px; background: var(--panel-surface, #fff); color: var(--panel-text, #000); font-family: Poppins, ui-sans-serif, system-ui, sans-serif; font-size: 15px; line-height: 15px; box-shadow: 0 0 30px rgba(15, 23, 42, .12); }
        html.module-dark-theme .attn-marks-balloon { border-color: #52525b; box-shadow: 0 0 30px rgba(0, 0, 0, .6); }
        .attn-marks-balloon-muted { color: color-mix(in srgb, var(--panel-text, #000) 58%, transparent); }
        .attn-marks-balloon-list { display: flex; flex-direction: column; gap: 20px; }
        .attn-marks-balloon-list > span { display: flex; justify-content: space-between; gap: 20px; }
        /* Filas de jornadas: toda la fila abre el panel; las quitadas del informe se ven en gris */
        [data-attendance-admin] .attn-results-table tbody tr.attendance-row { cursor: pointer; }
        [data-attendance-admin] .attn-results-table tbody tr.attendance-row:focus-visible { outline: 2px solid var(--panel-text); outline-offset: -2px; }
        [data-attendance-admin] .attendance-row-excluded td { color: var(--dash-muted); text-decoration: line-through; }
        [data-attendance-admin] .attendance-dot.is-excluded { color: #a1a1aa; }
        /* Panel de la jornada: usa los estilos de la ficha del organigrama; aquí solo lo propio (hora, quitar marca, total) */
        [data-attendance-day-panel] .attn-day-muted { color: color-mix(in srgb, var(--panel-text, #000) 58%, transparent); }
        #attendance-edit-modal .attn-time-btn { height: 50px; min-height: 50px; padding: 0 20px !important; border: 1px solid var(--panel-border, #a1a1aa); border-radius: 18px; background: var(--panel-surface, #fff); color: var(--panel-text, #000); font-size: 15px; line-height: 20px; transition: border-color 150ms ease; }
        #attendance-edit-modal .attn-time-btn:hover { border-color: var(--panel-text, #000); }
        #attendance-edit-modal .attn-day-icon { display: grid; height: 50px; width: 50px; flex-shrink: 0; place-items: center; border: 1px solid var(--panel-border, #a1a1aa); border-radius: 18px; background: var(--panel-surface, #fff); color: var(--panel-text, #000); transition: background-color 150ms ease; }
        #attendance-edit-modal .attn-day-icon:hover { background: var(--panel-hover, #f4f4f5); }
        #attendance-edit-modal .attn-day-add { width: auto; }
        #attendance-edit-modal .attn-day-total { display: flex; min-height: 50px; align-items: center; justify-content: space-between; gap: 20px; padding: 15px 20px; border: 1px solid var(--panel-border, #a1a1aa); border-radius: 18px; line-height: 20px; }
        #attendance-edit-modal textarea.attn-day-textarea { height: auto !important; min-height: 110px; padding-top: 15px !important; padding-bottom: 15px !important; }
        /* Panel de la jornada: formato exacto del CRM. Botones y campos con 15px de relleno arriba y abajo y 20px a los lados
           (alto 47px con el borde); los botones de solo ícono son cuadrados con 15px por lado. Los textos se recortan al alto
           de la letra y sus renglones quedan a 20px, así entre un texto y lo que sigue hay 20px aunque ocupe varias líneas. */
        #attendance-edit-modal#attendance-edit-modal :is(input:not([type="checkbox"]):not([type="radio"]), select, .app-date-trigger, .attn-time-btn, .admin-btn, .org-delete-btn, nav[aria-label="Secciones del formulario"] > button) { height: auto !important; min-height: 0 !important; padding: 15px 20px !important; font-size: 15px !important; line-height: 15px !important; }
        /* Los campos de texto del navegador toman el alto de la letra (más de 15px): se fija en 47px para que el relleno sea 15/20 */
        #attendance-edit-modal#attendance-edit-modal :is(input:not([type="checkbox"]):not([type="radio"]), select, .app-date-trigger) { height: 47px !important; }
        #attendance-edit-modal#attendance-edit-modal .app-date-trigger { margin-top: 0 !important; }
        #attendance-edit-modal#attendance-edit-modal .attn-day-warning { color: #b91c1c !important; }
        #attendance-edit-modal#attendance-edit-modal textarea { height: auto !important; min-height: 0 !important; padding: 15px 20px !important; font-size: 15px !important; line-height: 20px !important; }
        #attendance-edit-modal#attendance-edit-modal :is(.attn-day-icon, header button[aria-label="Cerrar"]) { height: 47px !important; width: 47px !important; min-height: 0 !important; min-width: 0 !important; padding: 15px !important; line-height: 15px !important; }
        #attendance-edit-modal#attendance-edit-modal .attn-time-btn > span, #attendance-edit-modal#attendance-edit-modal .app-date-trigger > span { line-height: 15px; }
        #attendance-edit-modal#attendance-edit-modal :is(h1, h2, p, label, .org-help, .org-text20, .attn-day-total > span, li) { line-height: calc(.7em + 20px) !important; text-box: trim-both cap alphabetic; }
        #attendance-edit-modal#attendance-edit-modal header .flex-col { gap: 20px !important; }
        #attendance-edit-modal#attendance-edit-modal section p.org-text20 { margin: 0 !important; }
        /* El área con scroll ya empieza 20px abajo del borde blanco (regla de la ficha): el contenido no lleva otro relleno arriba */
        #attendance-edit-modal#attendance-edit-modal [data-form-scroll] { top: 14px !important; }
        #attendance-edit-modal#attendance-edit-modal [data-form-scroll] > div { padding-top: 6px !important; padding-bottom: 20px !important; }
        #attendance-edit-modal#attendance-edit-modal .org-delete-option { height: 47px !important; padding: 0 20px !important; }
        #attendance-edit-modal#attendance-edit-modal .attn-day-total { min-height: 0; padding: 15px 20px; }
        #attendance-edit-modal#attendance-edit-modal .attn-day-total > span { line-height: 15px !important; text-box: none; }
        /* Orden de los apartados del panel: cada apartado y cada campo son columnas con 20px exactos entre sus partes
           (título, texto, etiqueta, campo, botón y avisos); así nada queda pegado ni con espacio de más. */
        #attendance-edit-modal#attendance-edit-modal [data-form-scroll] section { display: flex; flex-direction: column; gap: 20px; }
        #attendance-edit-modal#attendance-edit-modal [data-form-scroll] section[style*="display: none"] { display: none !important; }
        #attendance-edit-modal#attendance-edit-modal [data-form-scroll] section > *,
        #attendance-edit-modal#attendance-edit-modal [data-form-scroll] section .min-w-0 > *,
        #attendance-edit-modal#attendance-edit-modal [data-form-scroll] section .min-w-0 > .flex > * { margin-top: 0 !important; margin-bottom: 0 !important; }
        #attendance-edit-modal#attendance-edit-modal [data-form-scroll] section .min-w-0 { display: flex; flex-direction: column; gap: 20px; }
        #attendance-edit-modal#attendance-edit-modal [data-form-scroll] section .attn-day-add { align-self: flex-start; }
        /* Marcas: en pares (Entrada | Salida) y el botón para quitar dentro del campo, a la derecha (37px, como el filtro del buscador) */
        #attendance-edit-modal#attendance-edit-modal .attn-mark-field { position: relative; }
        /* Dentro del campo también 20px: el texto, 20px, el ícono de quitar (15px) y 20px hasta el borde */
        #attendance-edit-modal#attendance-edit-modal .attn-mark-field .attn-time-btn.attn-time-btn { padding-right: 55px !important; }
        #attendance-edit-modal#attendance-edit-modal .attn-mark-remove { position: absolute; top: 0; right: 0; z-index: 1; display: grid; height: 47px; width: 55px; place-items: center; padding: 0 20px; border-radius: 0 18px 18px 0; color: var(--org-muted, #71717a); transition: color 150ms ease; }
        #attendance-edit-modal#attendance-edit-modal .attn-mark-remove:hover { color: #b91c1c; }
        /* Espacio para agregar una marca: mismo tamaño que un campo, borde punteado, ícono y texto a 20px */
        #attendance-edit-modal#attendance-edit-modal .attn-mark-add { display: flex; width: 100%; height: 47px; align-items: center; gap: 20px; padding: 15px 20px; border: 1px dashed var(--panel-border, #a1a1aa); border-radius: 18px; background: transparent; color: var(--org-muted, #71717a); font-size: 15px; line-height: 15px; transition: background-color 150ms ease, color 150ms ease, border-color 150ms ease; }
        #attendance-edit-modal#attendance-edit-modal .attn-mark-add:hover { border-color: var(--panel-text, #000); background: var(--panel-surface, #fff); color: var(--panel-text, #000); }
        /* Dato fijo (periodo): con forma de campo, sin poder editarse */
        #attendance-edit-modal#attendance-edit-modal .attn-day-readonly { display: flex; height: 47px; align-items: center; padding: 15px 20px; border: 1px solid var(--panel-border, #a1a1aa); border-radius: 18px; background: color-mix(in srgb, var(--panel-text, #000) 4%, var(--panel-surface, #fff)); color: var(--org-muted, #71717a); line-height: 15px !important; text-box: none; }
        /* Motivo: dentro del campo los renglones también van a 20px (renglón de 30.5px = letra + 20px); el relleno se ajusta para
           que el texto quede a 15px del borde de arriba y de abajo y a 20px de los lados */
        #attendance-edit-modal#attendance-edit-modal textarea { line-height: calc(.7em + 20px) !important; padding: 5px 20px !important; min-height: 102px !important; }
        /* Entre lo último del formulario y los botones de abajo: 20px (los da el pie), sin relleno extra */
        #attendance-edit-modal#attendance-edit-modal [data-form-scroll] > div { padding-bottom: 0 !important; }
        /* Historial de cambios: tarjetas con borde gris de 18px, datos en recuadros (etiqueta gris y valor), 20px entre todo */
        [data-attendance-admin] .attn-history-comment { font-size: 15px; line-height: calc(.7em + 20px); text-align: justify; }
        [data-attendance-admin] .attn-history-item { display: flex; min-width: 0; flex-direction: column; gap: 20px; padding: 20px; border: 1px solid var(--panel-border); border-radius: 18px; }
        [data-attendance-admin] .attn-history-label { color: var(--dash-muted); font-size: 15px; line-height: calc(.7em + 20px); text-box: trim-both cap alphabetic; }
        [data-attendance-admin] .attn-history-value { font-size: 15px; line-height: calc(.7em + 20px); text-box: trim-both cap alphabetic; font-variant-numeric: tabular-nums; overflow-wrap: anywhere; }
        /* Flechas del formulario a 20px de su borde: la de arriba del borde blanco, la de abajo del final del área */
        #attendance-edit-modal#attendance-edit-modal .org-scroll-hint.is-up { top: 20px; }
        #attendance-edit-modal#attendance-edit-modal .org-scroll-hint:not(.is-up) { bottom: 20px; }
        /* Textos largos del panel justificados para que se vean ordenados */
        #attendance-edit-modal#attendance-edit-modal :is(.org-help, .org-text20) { text-align: justify; }
        /* Tabla de jornadas con las mismas líneas que las tarjetas de «Preparar informe» (encabezado del área y sus filas):
           una línea gris debajo del encabezado, entre cada fila y arriba del pie de totales; sin fondos de color */
        [data-attendance-admin] .attn-results-table thead th { box-shadow: inset 0 -1px 0 var(--panel-border); }
        [data-attendance-admin] .attn-results-table tbody tr + tr td { box-shadow: inset 0 1px 0 var(--panel-border); }
        [data-attendance-admin] .attn-results-table tfoot td { box-shadow: inset 0 1px 0 var(--panel-border); }
        /* Encabezado, jornadas y pie del mismo alto (90px): 20px arriba y abajo y dos renglones de 15px con 20px entre ellos.
           Las marcas van de dos en dos; las líneas se dibujan por dentro para no sumar alto. */
        [data-attendance-admin] .attn-results-table :is(thead, tbody, tfoot) tr { height: 95px; }
        /* Encabezado, filas y pie: 40px arriba y abajo (95px de alto con el renglón de 15px) */
        [data-attendance-admin] .attn-results-table :is(th, td) { padding-top: 40px; padding-bottom: 40px; line-height: 15px; }
        [data-attendance-admin] .attn-results-table .attn-mark-list { display: inline-flex; flex-direction: column; align-items: center; justify-content: center; gap: 20px; }
        [data-attendance-admin] .attn-results-table .attn-mark-line { display: flex; align-items: center; justify-content: center; gap: 20px; white-space: nowrap; line-height: 15px; }
        [data-attendance-admin] .attn-results-table .attn-mark-line { position: relative; }
        [data-attendance-admin] .attn-results-table .attn-mark-more { position: absolute; left: calc(100% + 20px); line-height: 15px; }
        /* Cifras alineadas: cada dígito ocupa el mismo ancho */
        [data-attendance-admin] .attn-dg { display: inline-block; width: 0.64em; text-align: center; }
        /* Una línea por jornada (55px: 20px + 15px + 20px). Cifras alineadas a la derecha en tiempo e importes */
        /* Cifras centradas pero alineadas: cada valor va en un bloque del mismo ancho (centrado en su columna) y alineado a
           la derecha dentro de él, así pesos, centavos, horas y minutos quedan uno debajo del otro */
        [data-attendance-admin] .attn-results-table :is(th, td).attn-num { text-align: center; white-space: nowrap; }
        [data-attendance-admin] .attn-results-table .attn-hours { color: var(--dash-muted); }
        [data-attendance-admin] .attn-results-table .attn-mark-list { display: inline-flex; flex-direction: row; }
        .attn-marks-balloon .attn-dg { display: inline-block; width: 0.64em; text-align: center; }
        /* Barra de la persona consultada: anterior | persona (con su lista) | siguiente; todo de 20px y campos de 47px */
        [data-attendance-admin] .attn-person-bar { position: relative; display: flex; align-items: stretch; gap: 20px; }
        [data-attendance-admin] .attn-person-step { display: grid; width: 47px; flex-shrink: 0; place-items: center; border: 1px solid var(--panel-border); border-radius: 18px; background: var(--panel-surface); color: var(--panel-text); transition: background-color 150ms ease, opacity 150ms ease; }
        [data-attendance-admin] .attn-person-step:not(:disabled):hover { background: var(--panel-hover); }
        [data-attendance-admin] .attn-person-step:disabled { cursor: not-allowed; opacity: .4; }
        [data-attendance-admin] .attn-person-current { display: flex; min-width: 0; flex: 1; align-items: center; gap: 20px; padding: 20px; border: 1px solid var(--panel-text); border-radius: 18px; background: var(--panel-surface); color: var(--panel-text); transition: background-color 150ms ease; }
        [data-attendance-admin] .attn-person-current:hover { background: var(--panel-hover); }
        [data-attendance-admin] .attn-person-current-name { font-size: 15px; line-height: 15px; font-weight: 600; }
        [data-attendance-admin] .attn-person-current-id { font-size: 15px; line-height: 15px; color: var(--dash-muted); }
        [data-attendance-admin] .attn-person-menu { position: absolute; top: calc(100% + 10px); left: 0; right: 0; z-index: 60; display: flex; flex-direction: column; gap: 20px; padding: 20px; border: 1px solid var(--panel-border); border-radius: 18px; background: var(--panel-surface); box-shadow: 0 14px 35px rgba(0, 0, 0, .12); }
        /* Tres personas: flechas de 47px a los lados y tres tarjetas iguales; la de en medio con borde negro */
        [data-attendance-admin] .attn-person-bar { display: grid; grid-template-columns: 47px repeat(3, minmax(0, 1fr)) 47px; }
        [data-attendance-admin] .attn-person-card { display: flex; min-width: 0; align-items: center; gap: 20px; padding: 20px; border: 1px solid var(--panel-border); border-radius: 18px; background: var(--panel-surface); color: var(--panel-text); text-align: left; transition: background-color 150ms ease, border-color 150ms ease; }
        [data-attendance-admin] button.attn-person-card:hover { background: var(--panel-hover); }
        [data-attendance-admin] .attn-person-card.is-on { border-color: var(--panel-text); }
        [data-attendance-admin] .attn-person-card.is-empty { visibility: hidden; }
        @media (max-width: 767px) { [data-attendance-admin] .attn-person-bar { grid-template-columns: 47px minmax(0, 1fr) 47px; } [data-attendance-admin] .attn-person-card:not(.is-on) { display: none; } }
        /* Una persona: su tarjeta a todo el ancho. Dos: lado a lado. Tres o más: flechas y tres tarjetas */
        [data-attendance-admin] .attn-person-bar.is-single { grid-template-columns: minmax(0, 1fr); }
        [data-attendance-admin] .attn-person-bar.is-pair { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        @media (max-width: 767px) { [data-attendance-admin] .attn-person-bar.is-pair { grid-template-columns: minmax(0, 1fr); } [data-attendance-admin] .attn-person-bar.is-pair .attn-person-card { display: flex; } }
        /* Personas en páginas: 3 tarjetas iguales (o lugares vacíos del mismo tamaño) y el menú de páginas abajo, a 20px */
        [data-attendance-admin] .attn-people { display: flex; flex-direction: column; gap: 20px; }
        [data-attendance-admin] .attn-people-grid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 20px; }
        [data-attendance-admin] .attn-people-grid .attn-person-card.is-empty { visibility: visible; min-height: 82px; border-style: dashed; background: transparent; }
        [data-attendance-admin] .attn-pages { display: flex; max-width: 100%; align-items: center; justify-content: center; gap: 10px; overflow-x: auto; }
        [data-attendance-admin] .attn-pages .dash-chip.is-on { border-color: var(--panel-text); background: var(--panel-text); color: var(--panel-surface); }
        [data-attendance-admin] .attn-page-btn { display: grid; height: 47px; min-width: 47px; place-items: center; padding: 15px; border: 1px solid var(--panel-border); border-radius: 18px; background: var(--panel-surface); color: var(--panel-text); font-size: 15px; line-height: 15px; font-variant-numeric: tabular-nums; transition: background-color 150ms ease, border-color 150ms ease, opacity 150ms ease; }
        [data-attendance-admin] .attn-page-btn:not(:disabled):hover { background: var(--panel-hover); }
        [data-attendance-admin] .attn-page-btn.is-on { border-color: var(--panel-text); background: var(--panel-text); color: var(--panel-surface); }
        [data-attendance-admin] .attn-page-btn:disabled { cursor: not-allowed; opacity: .4; }
        @media (max-width: 767px) { [data-attendance-admin] .attn-people-grid { grid-template-columns: minmax(0, 1fr); } [data-attendance-admin] .attn-people-grid .attn-person-card.is-empty { display: none !important; } }
    </style>

    <div class="w-full" :style="(!isCompact && scaledHeight) ? 'height:' + scaledHeight + 'px' : null">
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
                        <p class="dash-sub">Marcas, ajustes por día y exportación · <a href="{{ route('section.guide', 'reloj-checador-admin') }}" title="Descargar la guía del Reloj Checador de administración en PDF" class="dash-link focus:outline-none focus:ring-0">Descargar guía PDF</a></p>
                    </div>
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
                </section>

                {{-- Generar informe con la estructura de Inicio y Panel General: a la izquierda las personas en una lista (como
                     «En línea ahora»), agrupadas por área; al costado (400px) el periodo, el resumen y el botón para generar. --}}
                @if ($reportSection === 'prepare')
                    @php
                        $prepareGroups = $reportUsers->groupBy(fn ($user) => $user->activeOrganizationalProfile?->physicalArea?->name ?? 'Sin área asignada');
                    @endphp
                    <div class="attn-prepare-card grid items-start gap-[50px] xl:grid-cols-[minmax(0,1fr)_440px]">
                        <section aria-label="Personas del informe" class="min-w-0">
                            <div class="dash-head">
                                <div class="min-w-0">
                                    <h2 class="dash-h2">Personas</h2>
                                    <p class="dash-muted">Marca a las personas que quieres incluir en el informe. Puedes buscarlas por nombre, ID o área, o usar el filtro para marcar a todos.</p>
                                </div>
                            </div>

                            {{-- Buscador y, a su lado, cuántas personas van marcadas --}}
                            <div class="mb-[20px] flex items-center gap-[20px]">
<div class="relative min-w-0 flex-1" @click.outside="filterMenu = false" @keydown.escape.stop="filterMenu = false">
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
                                    <span class="attn-filter-label">Seleccionar</span>
                                    <button type="button" @click="selectAllUsers()" @mouseup="filterMenu = false" class="attn-filter-option focus:outline-none focus:ring-0"><span>Marcar a todos</span></button>
                                    <button type="button" @click="clearAllUsers()" @mouseup="filterMenu = false" class="attn-filter-option focus:outline-none focus:ring-0"><span>Quitar a todos</span></button>
                                </div>
                            </div>
                                <span class="dash-chip shrink-0" x-text="selectedIds.length + ' de {{ $reportUsers->count() }} marcadas'">{{ count($selectedReportUserIds) }} de {{ $reportUsers->count() }} marcadas</span>
                            </div>

                            <div class="flex flex-col gap-[20px]">
                                @forelse ($prepareGroups as $areaName => $areaUsers)
                                    @php
                                        $areaIds = $areaUsers->pluck('id')->map(fn ($id) => (int) $id)->values()->all();
                                    @endphp
                                    <div class="dash-feed" x-show="(reportSearch === '' || @js(strtolower($areaName.' '.$areaUsers->map(fn ($user) => trim($user->name.' '.$user->last_name).' '.$user->employee_id)->join(' '))).includes(reportSearch.toLowerCase())) && (reportFilter === 'all' || @js($areaIds).some(id => (reportFilter === 'on') === selectedIds.includes(id)))">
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
                                    <div class="dash-card"><span class="dash-t dash-card-text !mt-0">No hay colaboradores con ID de checador asignado.</span></div>
                                @endforelse
                            </div>
                        </section>

                        {{-- Costado: el periodo, lo que se va a incluir y el botón --}}
                        <section aria-label="Periodo del informe" class="min-w-0 xl:sticky xl:top-[20px]">
                            <div class="dash-head dash-head-stack">
                                <div class="min-w-0">
                                    <h2 class="dash-h2">Periodo</h2>
                                    <p class="dash-muted">Elige las fechas y genera los resultados.</p>
                                </div>
                            </div>
                            <form @submit.prevent="syncSelection(); $wire.generateSelectionReport()" class="flex flex-col gap-[20px]">
                                {{-- Fechas del informe en un cuadro: atajos arriba y, debajo, «Desde» y «Hasta» con el calendario de la app --}}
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
                                    {{-- Atajos de periodo: cuatro cuadros en dos filas y dos columnas; el que coincide con las fechas elegidas queda marcado --}}
                                    <div class="grid grid-cols-2 gap-[20px]">
                                        <button type="button" @click="apply('week')" :aria-pressed="isActive('week')" :class="isActive('week') ? 'is-on' : ''" style="--i: 0" class="attn-range attn-turn focus:outline-none focus:ring-0">
                                            <span class="attn-range-title">Esta semana</span>
                                            <span class="attn-range-note">Del lunes a hoy</span>
                                        </button>
                                        <button type="button" @click="apply('fortnight')" :aria-pressed="isActive('fortnight')" :class="isActive('fortnight') ? 'is-on' : ''" style="--i: 1" class="attn-range attn-turn focus:outline-none focus:ring-0">
                                            <span class="attn-range-title">Quincena</span>
                                            <span class="attn-range-note">Los últimos 15 días</span>
                                        </button>
                                        <button type="button" @click="apply('month')" :aria-pressed="isActive('month')" :class="isActive('month') ? 'is-on' : ''" style="--i: 2" class="attn-range attn-turn focus:outline-none focus:ring-0">
                                            <span class="attn-range-title">Este mes</span>
                                            <span class="attn-range-note">Del día 1 a hoy</span>
                                        </button>
                                        <button type="button" @click="apply('last-month')" :aria-pressed="isActive('last-month')" :class="isActive('last-month') ? 'is-on' : ''" style="--i: 3" class="attn-range attn-turn focus:outline-none focus:ring-0">
                                            <span class="attn-range-title">Mes pasado</span>
                                            <span class="attn-range-note">El mes completo</span>
                                        </button>
                                    </div>
                                    <div class="flex flex-col gap-[20px]">
                                        <label for="attendance-report-from" class="dash-label">Desde</label>
                                        <x-date-picker input-id="attendance-report-from" model="from" min="2020-01-01" :max="now()->addYear()->format('Y-m-d')" placeholder="Elige la fecha" />
                                    </div>
                                    <div class="flex flex-col gap-[20px]">
                                        <label for="attendance-report-to" class="dash-label">Hasta</label>
                                        <x-date-picker input-id="attendance-report-to" model="to" min="2020-01-01" :max="now()->addYear()->format('Y-m-d')" placeholder="Elige la fecha" />
                                    </div>
                                    <button type="submit" wire:loading.attr="disabled" wire:target="generateSelectionReport" :disabled="selectedIds.length === 0" class="dash-primary focus:outline-none focus:ring-0">
                                        <svg wire:loading wire:target="generateSelectionReport" class="h-[15px] w-[15px] animate-spin" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/><path class="opacity-90" fill="currentColor" d="M4 12a8 8 0 0 1 8-8v4a4 4 0 0 0-4 4H4Z"/></svg>
                                        Generar informe
                                    </button>
                                    <span class="dash-t dash-card-text !mt-0 text-center" x-show="selectedIds.length === 0">Marca al menos a una persona.</span>
                                </div>

                                {{-- Resumen dentro de su propio recuadro (como el de las fechas): cuatro cuadros; el fondo gris recorre los atajos y luego estos --}}
                                <div class="dash-card attn-tile" style="--d: 60">
                                <div class="grid grid-cols-2 gap-[20px]" x-data="{
                                    parse(value) { const [y, m, d] = String(value || '').split('-').map(Number); return y ? new Date(y, m - 1, d) : null; },
                                    get days() { const from = this.parse($wire.from), to = this.parse($wire.to); return from && to && to >= from ? Math.round((to - from) / 86400000) + 1 : 0; },
                                    get areas() { return new Set(selectedPeople.map(person => person.area)).size; },
                                    fmt(value) { const date = this.parse(value); return date ? String(date.getDate()).padStart(2, '0') + '/' + String(date.getMonth() + 1).padStart(2, '0') + '/' + date.getFullYear() : '—'; },
                                }">
                                    <div class="dash-card attn-vcard attn-turn" style="--i: 4">
                                        <span class="attn-tile-label">Personas</span>
                                        <span class="attn-tile-value"><span x-text="selectedIds.length" x-effect="selectedIds.length; $el.animate([{ opacity: .2, transform: 'translateY(6px)' }, { opacity: 1, transform: 'none' }], { duration: 300, easing: 'cubic-bezier(.16, 1, .3, 1)' })">{{ count($selectedReportUserIds) }}</span><span class="attn-tile-of"> de {{ $reportUsers->count() }}</span></span>
                                    </div>
                                    <div class="dash-card attn-vcard attn-turn" style="--i: 5">
                                        <span class="attn-tile-label">Áreas</span>
                                        <span class="attn-tile-value" x-text="areas" x-effect="areas; $el.animate([{ opacity: .2, transform: 'translateY(6px)' }, { opacity: 1, transform: 'none' }], { duration: 300, easing: 'cubic-bezier(.16, 1, .3, 1)' })">{{ $selectedAreaCount }}</span>
                                    </div>
                                    <div class="dash-card attn-vcard attn-turn" style="--i: 6">
                                        <span class="attn-tile-label">Días</span>
                                        <span class="attn-tile-value" x-text="days" x-effect="days; $el.animate([{ opacity: .2, transform: 'translateY(6px)' }, { opacity: 1, transform: 'none' }], { duration: 300, easing: 'cubic-bezier(.16, 1, .3, 1)' })"></span>
                                    </div>
                                    <div class="dash-card attn-vcard attn-turn" style="--i: 7">
                                        <span class="attn-tile-label">Último reporte</span>
                                        <span class="attn-tile-value">{{ $lastReportGeneratedAt ?? 'Aún no generado' }}</span>
                                    </div>
                                    </div>
                                </div>

                            </form>
                        </section>
                    </div>
                @endif

                @if ($selectionReportIsCurrent && $reportSection === 'results')
                    @php
                        $attendanceReportActions = [
                            'individual' => ['label' => 'Reporte individual', 'description' => 'Información de una persona', 'enabled' => count($reportedUserIds) === 1],
                            'group' => ['label' => 'Reporte grupal', 'description' => 'Información de los seleccionados', 'enabled' => count($reportedUserIds) > 1],
                            'general' => ['label' => 'Reporte general', 'description' => 'Consolidado del periodo', 'enabled' => count($reportedUserIds) > 1],
                        ];
                    @endphp
                    @php
                        $activeReportUser = $reportedUsers->firstWhere('id', $activeReportUserId);
                        // Cada cifra en una caja del mismo ancho (en Poppins un «1» mide menos que un «0»): así horas e importes
                        // quedan alineados de una fila a otra, igual que en la tabla de becarios.
                        $digits = fn ($value) => preg_replace('/\d/', '<span class="attn-dg">$0</span>', e((string) $value));
                        $resultPeriod = \Carbon\Carbon::parse($from)->format('d/m/Y').' — '.\Carbon\Carbon::parse($to)->format('d/m/Y');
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
                    <section aria-label="Informe de asistencia" class="min-w-0">
                        <div class="dash-head">
                            <div class="min-w-0">
                                <h2 class="dash-h2">Informe de asistencia</h2>
                                <p class="dash-muted">Jornadas del {{ $resultPeriod }}: marcas, tiempo y pago de cada día.</p>
                            </div>
                            <div class="dash-meta">
                                <button type="button" wire:click="openAddDay" wire:loading.attr="disabled" wire:target="openAddDay" class="dash-chip inline-flex items-center gap-[10px] focus:outline-none focus:ring-0" title="Agregar un día que el reloj no registró">
                                    <svg class="h-[15px] w-[15px]" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 5v14M5 12h14"/></svg>
                                    Agregar jornada
                                </button>
                            </div>
                        </div>

                        {{-- Personas del informe en páginas de 3 tarjetas del mismo tamaño (si faltan, lugares vacíos del mismo tamaño) y,
                             abajo, el menú de páginas para saltar directo sin pasar una por una. La consultada lleva borde negro. --}}
                        @php
                            $peoplePages = $reportedUsers->values()->chunk(3)->values();
                            $peoplePageCount = max(1, $peoplePages->count());
                            $activePeoplePage = $activeReportIndex !== false ? intdiv((int) $activeReportIndex, 3) : 0;
                        @endphp
                        <div class="attn-people" x-data="{
                            page: {{ $activePeoplePage }},
                            pages: {{ $peoplePageCount }},
                            get pageList() {
                                const keep = new Set([0, this.pages - 1, this.page - 1, this.page, this.page + 1]);
                                if (this.page <= 2) [0, 1, 2].forEach(i => keep.add(i));
                                if (this.page >= this.pages - 3) [this.pages - 3, this.pages - 2, this.pages - 1].forEach(i => keep.add(i));
                                const shown = [...keep].filter(i => i >= 0 && i < this.pages).sort((x, y) => x - y);
                                const list = [];
                                shown.forEach((i, k) => { if (k > 0 && i > shown[k - 1] + 1) list.push(-1 - k); list.push(i); });
                                return list;
                            },
                        }">
                            <div class="attn-people-grid">
                                @foreach ($peoplePages as $pageIndex => $pagePeople)
                                    @foreach ($pagePeople as $barUser)
                                        <button type="button" x-show="page === {{ $pageIndex }}" wire:click="selectReportUser({{ $barUser->id }})" wire:key="report-person-{{ $barUser->id }}"
                                                class="attn-person-card {{ $activeReportUserId === $barUser->id ? 'is-on' : '' }} focus:outline-none focus:ring-0"
                                                @if ($activeReportUserId === $barUser->id) aria-current="true" @endif
                                                title="{{ trim($barUser->name.' '.$barUser->last_name) }}">
                                            <img src="{{ $barUser->avatarUrl() }}" alt="" class="dash-feed-avatar attn-person-avatar" loading="lazy">
                                            <span class="flex min-w-0 flex-1 flex-col gap-[20px] text-left">
                                                <span class="attn-person-current-name truncate">{{ trim($barUser->name.' '.$barUser->last_name) }}</span>
                                                <span class="attn-person-current-id">ID {{ $barUser->employee_id }}</span>
                                            </span>
                                        </button>
                                    @endforeach
                                    @for ($emptySlot = $pagePeople->count(); $emptySlot < 3; $emptySlot++)
                                        <span x-show="page === {{ $pageIndex }}" class="attn-person-card is-empty" aria-hidden="true"></span>
                                    @endfor
                                @endforeach
                            </div>
                            {{-- Paginador como el de Panel General: Anterior, números (primera, última y las cercanas, con «…» entre ellas) y
                                 Siguiente. Se muestra siempre, aunque haya una sola página. --}}
                            <nav class="attn-pages" aria-label="Páginas de personas">
                                <button type="button" @click="page = Math.max(0, page - 1)" :disabled="page === 0" class="dash-chip shrink-0 focus:outline-none focus:ring-0" aria-label="Página anterior">Anterior</button>
                                <template x-for="item in pageList" :key="item">
                                    <span class="contents">
                                        <span x-show="item < 0" class="px-[5px] text-[var(--dash-muted)]" aria-hidden="true">…</span>
                                        <button type="button" x-show="item >= 0" @click="page = item" :class="page === item ? 'is-on' : ''" :aria-current="page === item ? 'page' : null"
                                                class="dash-chip min-w-[50px] shrink-0 tabular-nums focus:outline-none focus:ring-0" :aria-label="'Página ' + (item + 1)" x-text="item + 1"></button>
                                    </span>
                                </template>
                                <button type="button" @click="page = Math.min(pages - 1, page + 1)" :disabled="page === pages - 1" class="dash-chip shrink-0 focus:outline-none focus:ring-0" aria-label="Página siguiente">Siguiente</button>
                            </nav>
                        </div>

                    </section>

                    {{-- Jornadas a todo el ancho (debajo del resumen y de Personas) y, al final, las descargas en fila --}}
                    <section aria-label="Jornadas del periodo" class="min-w-0">
                            {{-- Tabla de jornadas con la estructura de la de becarios (tabla real con columnas fijas y pie de totales): crece con
                                 las jornadas, sin scroll vertical. Al hacer clic en una fila se abre el panel de la jornada (Editar / Eliminar). --}}
                            <div class="dash-card attn-results-card min-w-0 !p-0">
                                <div x-ref="attendanceTableBody" class="attendance-scrollbar attn-results-scroll overflow-x-auto">
                                    <table class="attn-results-table">
                                        <colgroup>
                                            {{-- En porcentaje, así se reparten igual en cualquier pantalla: Marcas la más ancha, Tiempo después y las otras cuatro iguales --}}
                                            <col style="width: 12.25%;">
                                            <col style="width: 35%;">
                                            <col style="width: 16%;">
                                            <col style="width: 12.25%;"><col style="width: 12.25%;"><col style="width: 12.25%;">
                                        </colgroup>
                                        <thead>
                                            <tr>
                                                @foreach (['Fecha' => '', 'Marcas / Chequeos' => '', 'Tiempo neto (horas)' => 'attn-num', 'Pago base' => 'attn-num', 'Comida + bono' => 'attn-num', 'Total del día' => 'attn-num'] as $heading => $headingClass)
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
                                                <tr class="attendance-row {{ $rowClass }}" wire:key="attendance-day-{{ $row['fecha'] }}"
                                                    wire:click="editRow('{{ $row['fecha'] }}')" @keydown.enter.prevent="$wire.editRow('{{ $row['fecha'] }}')"
                                                    tabindex="0" role="button" aria-label="Abrir la jornada del {{ $longDate }}"
                                                    title="{{ ($row['excluded'] ?? false) ? 'Quitada del informe: haz clic para revisarla o volver a incluirla' : 'Haz clic para editar o eliminar esta jornada' }}">
                                                    <td class="whitespace-nowrap tabular-nums" data-label="Fecha">{!! $digits($row['fecha']) !!}</td>
                                                    <td data-label="Marcas / Chequeos" title="{{ $row['detalles_marcas'] }}">
                                                        @if (count($attendanceMarks) > 0)
                                                            <div class="attn-mark-list" @if (count($attendanceMarks) > 4)
                                                                 x-data="{ open: false, timer: null, style: '', up: false,
                                                                     show() { clearTimeout(this.timer); const r = this.$el.getBoundingClientRect(); this.up = r.top > 360; const w = Math.min(320, window.innerWidth - 40); const left = Math.max(20, Math.min(r.left + r.width / 2 - w / 2, window.innerWidth - w - 20)); this.style = `left:${left}px;width:${w}px;` + (this.up ? `bottom:${window.innerHeight - r.top + 15}px;` : `top:${r.bottom + 15}px;`); this.open = true; },
                                                                     hide() { clearTimeout(this.timer); this.timer = setTimeout(() => this.open = false, 200); } }"
                                                                 @mouseenter="show()" @mouseleave="hide()" @scroll.window="open = false" tabindex="0" @focus="show()" @blur="hide()"
                                                                 aria-label="Ver las {{ count($attendanceMarks) }} marcas del día" @endif>
                                                                {{-- Las 4 marcas en una línea, centradas; con más de 4, «…» a 20px (fuera de la línea, no la mueve) y el globo con todas --}}
                                                                <span class="attn-mark-line">
                                                                    @foreach (array_slice($attendanceMarks, 0, 4) as $attendanceMark)
                                                                        <span>{!! $digits($attendanceMark) !!}</span>
                                                                    @endforeach
                                                                    @if (count($attendanceMarks) > 4)
                                                                        <span class="attn-mark-more" aria-hidden="true">…</span>
                                                                    @endif
                                                                </span>
                                                                @if (count($attendanceMarks) > 4)
                                                                    <template x-teleport="body">
                                                                        <div x-show="open" x-cloak x-transition.opacity.duration.150ms @mouseenter="clearTimeout(timer)" @mouseleave="hide()" :style="style" class="attn-marks-balloon" role="tooltip">
                                                                            <span class="attn-marks-balloon-title">Marcas del reloj checador</span>
                                                                            <span class="attn-marks-balloon-muted">{{ $longDate }}</span>
                                                                            <span class="attn-marks-balloon-list">
                                                                                @foreach ($attendanceMarks as $markIndex => $attendanceMark)
                                                                                    <span><span>Marca {{ $markIndex + 1 }} ({{ $markIndex % 2 === 0 ? 'Entrada' : 'Salida' }})</span><span>{!! $digits($attendanceMark) !!}</span></span>
                                                                                @endforeach
                                                                            </span>
                                                                            <span class="attn-marks-balloon-muted">{{ count($attendanceMarks) }} marcas en la jornada</span>
                                                                        </div>
                                                                    </template>
                                                                @endif
                                                            </div>
                                                        @else
                                                            <span class="text-[var(--dash-muted)]">Sin marcas</span>
                                                        @endif
                                                    </td>
                                                    <td class="attn-num" data-label="Tiempo neto (horas)">{!! $digits($row['neto']) !!} <span class="attn-hours">({!! $digits($row['horas_decimal']) !!})</span></td>
                                                    <td class="attn-num" data-label="Pago base">{!! $digits($row['pago_horas']) !!}</td>
                                                    <td class="attn-num" data-label="Comida + bono" title="Comida {{ $row['comida'] }} + bono {{ $row['bono'] }}">{!! $digits($foodAndBonus) !!}</td>
                                                    <td class="attn-num" data-label="Total del día">{!! $digits($row['total']) !!}</td>
                                                </tr>
                                            @empty
                                                <tr>
                                                    <td colspan="6" class="attn-results-empty">Esta persona no tiene jornadas registradas en el periodo seleccionado.</td>
                                                </tr>
                                            @endforelse
                                        </tbody>
                                        @if ($searched && count($payrollRows) > 0)
                                            <tfoot>
                                                <tr>
                                                    <td>Total</td>
                                                    <td></td>
                                                    <td class="attn-num">{!! $digits($totalsFooter['tiempo'] ?? '00h 00m 00s') !!} <span class="attn-hours">({!! $digits($totalsFooter['decimal'] ?? '0.00') !!})</span></td>
                                                    <td class="attn-num">{!! $digits($totalsFooter['pago_h'] ?? '$0.00') !!}</td>
                                                    <td class="attn-num">{!! $digits('$'.number_format((float) str_replace(['$', ','], '', (string) ($totalsFooter['comida'] ?? 0)) + (float) str_replace(['$', ','], '', (string) ($totalsFooter['bonos'] ?? 0)), 2)) !!}</td>
                                                    <td class="attn-num">{!! $digits($totalsFooter['general'] ?? '$0.00') !!}</td>
                                                </tr>
                                            </tfoot>
                                        @endif
                                    </table>
                                </div>
                            </div>

                        @if ($searched)
                            <div class="attn-legend mt-[20px] flex flex-wrap items-center gap-[20px]">
                                <span class="inline-flex items-center gap-[10px]"><span class="attendance-dot is-ok"></span>Día correcto</span>
                                <span class="inline-flex items-center gap-[10px]"><span class="attendance-dot is-review"></span>Impar / Revisar</span>
                                <span class="inline-flex items-center gap-[10px]"><span class="attendance-dot is-fixed"></span>Ajuste individual</span>
                                <span class="inline-flex items-center gap-[10px]"><span class="attendance-dot is-excluded"></span>Quitada del informe</span>
                            </div>
                        @endif
                        <div class="dash-head mt-[50px]">
                            <div class="min-w-0">
                                <h2 class="dash-h2">Descargas</h2>
                                <p class="dash-muted">Exporta el informe en Excel.</p>
                            </div>
                        </div>
                        {{-- Descargas como tarjetas, igual que las de Inicio --}}
                        <div class="attendance-export-bar grid grid-cols-1 gap-[20px] sm:grid-cols-3">
                            @foreach ($attendanceReportActions as $mode => $action)
                                <button type="button" wire:click="exportSelectionReport('{{ $mode }}')"
                                        @disabled(! $action['enabled'])
                                        class="dash-card is-link flex min-w-0 items-center gap-[20px] text-left focus:outline-none focus:ring-0 disabled:cursor-not-allowed disabled:opacity-50">
                                    <svg class="h-[15px] w-[15px] shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 3v12m0 0 4-4m-4 4-4-4M5 21h14"/></svg>
                                    <span class="min-w-0">
                                        <span class="dash-t dash-card-title truncate">{{ $action['label'] }}</span>
                                        <span class="dash-t dash-card-text truncate">{{ $action['description'] }}</span>
                                    </span>
                                </button>
                            @endforeach
                        </div>
                    </section>
                    </div>
                @endif

                @if ($reportSection === 'history')
                    <section aria-label="Historial de cambios">
                        <div class="dash-head">
                            <div class="min-w-0">
                                <h2 class="dash-h2">Historial de cambios</h2>
                                <p class="dash-muted">Consulta las correcciones realizadas en las jornadas.</p>
                            </div>
                            <div class="dash-meta">
                                <span class="dash-chip">{{ $changeHistoryIsExample ? 'Vista de ejemplo' : count($changeHistory).' '.(count($changeHistory) === 1 ? 'cambio registrado' : 'cambios registrados') }}</span>
                                <button type="button" wire:click="exportChangeHistory" wire:loading.attr="disabled" wire:target="exportChangeHistory" @disabled(empty($changeHistory)) class="dash-chip focus:outline-none focus:ring-0">
                                    <svg wire:loading wire:target="exportChangeHistory" class="h-[15px] w-[15px] animate-spin" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/><path class="opacity-90" fill="currentColor" d="M4 12a8 8 0 0 1 8-8v4a4 4 0 0 0-4 4H4Z"/></svg>
                                    Descargar PDF
                                </button>
                            </div>
                        </div>

                        {{-- Cambios como tarjetas (formato de Inicio y Panel General): sin líneas divisorias ni negritas, 20px entre todo;
                             arriba un buscador para encontrar rápido por persona, ID, motivo o quién hizo el cambio. --}}
                        <div class="flex flex-col gap-[20px]" x-data="{ q: '' }">
                            @if (count($changeHistory) > 0)
                                <label class="relative block">
                                    <span class="sr-only">Buscar en el historial</span>
                                    <svg class="pointer-events-none absolute left-[20px] top-1/2 h-[15px] w-[15px] -translate-y-1/2 text-[var(--dash-muted)]" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="m21 21-4.35-4.35m2.35-5.65a8 8 0 1 1-16 0 8 8 0 0 1 16 0Z"/></svg>
                                    <input type="search" x-model="q" autocomplete="off" placeholder="Buscar por persona, ID, motivo o quién lo cambió" class="dash-field w-full pl-[50px] pr-[20px] leading-none focus:ring-0">
                                </label>
                            @endif
                            @forelse ($changeHistory as $change)
                                @php
                                    $historyMarksBefore = array_values(array_slice($change['marks_before'], 0, 4));
                                    $historyMarksAfter = array_values(array_slice($change['marks_after'], 0, 4));
                                    $historyAction = match ($change['action'] ?? 'edit') {
                                        'reset' => 'Ajustes quitados',
                                        'exclude' => 'Quitada del informe',
                                        'restore' => 'Vuelta a incluir',
                                        default => 'Edición',
                                    };
                                    $historySearch = mb_strtolower($change['employee_name'].' '.$change['employee_id'].' '.$change['comment'].' '.$change['admin_name'].' '.$change['date'].' '.$historyAction);
                                @endphp
                                <article class="dash-card attn-tile attn-history-card flex min-w-0 flex-col gap-[20px] text-left" style="--d: {{ min($loop->index, 8) * 60 }}"
                                         x-show="q === '' || @js($historySearch).includes(q.toLowerCase())">
                                    <div class="flex min-w-0 items-center gap-[20px]">
                                        @if (($change['employee_photo'] ?? '') !== '')
                                            <img src="{{ $change['employee_photo'] }}" alt="" class="dash-feed-avatar attn-person-avatar" loading="lazy">
                                        @endif
                                        <div class="flex min-w-0 flex-1 flex-col gap-[20px]">
                                            <h3 class="dash-t dash-card-title truncate">{{ $change['employee_name'] }}</h3>
                                            <p class="dash-t dash-card-text !mt-0 truncate">ID {{ $change['employee_id'] }} · Jornada del {{ $change['date'] }}</p>
                                        </div>
                                        <span class="dash-chip shrink-0">{{ $historyAction }}</span>
                                    </div>
                                    <p class="dash-t attn-history-comment">{{ $change['comment'] }}</p>
                                    <div class="grid grid-cols-1 gap-[20px] sm:grid-cols-2 xl:grid-cols-4">
                                        <div class="attn-history-item">
                                            <span class="attn-history-label">Marcas</span>
                                            <span class="attn-history-value">{{ $historyMarksBefore === [] ? 'Sin marcas' : implode(' · ', $historyMarksBefore) }}@if (count($change['marks_before']) > 4) · …@endif</span>
                                            <span class="attn-history-value">→ {{ $historyMarksAfter === [] ? 'Sin marcas' : implode(' · ', $historyMarksAfter) }}@if (count($change['marks_after']) > 4) · …@endif</span>
                                        </div>
                                        <div class="attn-history-item">
                                            <span class="attn-history-label">Pago por hora</span>
                                            <span class="attn-history-value">${{ number_format($change['hourly_rate_before'], 2) }} → ${{ number_format($change['hourly_rate_after'], 2) }}</span>
                                        </div>
                                        <div class="attn-history-item">
                                            <span class="attn-history-label">Comida</span>
                                            <span class="attn-history-value">{{ $change['bonus_before'] === null ? 'Sin valor' : '$'.number_format($change['bonus_before'], 2) }} → ${{ number_format($change['bonus_after'], 2) }}</span>
                                        </div>
                                        <div class="attn-history-item">
                                            <span class="attn-history-label">Bono</span>
                                            <span class="attn-history-value">${{ number_format($change['extra_bonus_before'], 2) }} → ${{ number_format($change['extra_bonus_after'], 2) }}</span>
                                        </div>
                                    </div>
                                    <p class="dash-t dash-card-text !mt-0">Por {{ $change['admin_name'] }} · {{ $change['changed_at'] }}</p>
                                </article>
                            @empty
                                <div class="dash-card flex min-h-[300px] flex-col items-center justify-center gap-[20px] text-center">
                                    <h3 class="dash-t dash-card-title">Aún no hay cambios registrados</h3>
                                    <p class="dash-t dash-card-text !mt-0">Las correcciones de jornadas aparecerán aquí.</p>
                                </div>
                            @endforelse
                        </div>
                    </section>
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
                                      x-data="{ formSection: $wire.entangle('dayPanelSection'), deleteMode: @js($selectedDayModified ? 'clear' : 'exclude'), fadeTop: false, fadeBottom: false }"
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
