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

    <style>
        /* Tabla de actividades: textos largos en un renglón con «…» */
        [data-crono-admin] .crono-clip { display: block; overflow: clip; overflow-clip-margin: 6px; text-overflow: ellipsis; white-space: nowrap; }
        [data-crono-admin] .attn-results-table tbody tr.crono-readonly { cursor: help; }
        @media print { [data-crono-admin] .attn-results-table tbody tr.attendance-row { display: table-row !important; } [data-crono-admin] :is(.crono-edit-cell, .crono-edit-col) { display: none !important; } }
        /* Botón para editar cada actividad: cuadrado de 47px (el relleno de la celda baja para que la fila mida lo mismo) */
        [data-crono-admin] .attn-results-table td.crono-edit-cell { padding-top: 24px; padding-bottom: 24px; }
        [data-crono-admin] .crono-edit-btn { display: inline-grid; box-sizing: border-box; height: 47px; width: 47px; place-items: center; padding: 15px; border: 1px solid var(--panel-border); border-radius: 18px; background: var(--panel-surface); color: var(--panel-text); transition: background-color 150ms ease, opacity 150ms ease; }
        [data-crono-admin] .crono-edit-btn:hover:not(:disabled) { background: var(--panel-hover); }
        [data-crono-admin] .crono-edit-btn:disabled { cursor: not-allowed; opacity: .4; }
        /* Panel para corregir el horario: campos y botones de 47px (15px arriba y abajo, 20px a los lados), esquinas de 18px */
        #crono-edit-modal { color: var(--panel-text, #000); background: var(--panel-surface, #fff); font-size: 15px; }
        #crono-edit-modal :is(h2, p, label, span) { margin: 0; font-size: 15px; line-height: calc(.7em + 20px); text-box: trim-both cap alphabetic; }
        #crono-edit-modal h2 { font-weight: 600; }
        #crono-edit-modal .crono-muted { color: color-mix(in srgb, var(--panel-text, #000) 58%, transparent); }
        #crono-edit-modal .crono-error { color: #b91c1c; }
        #crono-edit-modal :is(input, textarea) { width: 100%; border: 1px solid var(--panel-border, #a1a1aa); border-radius: 18px; background: var(--panel-surface, #fff); color: inherit; font-size: 15px; box-shadow: none; }
        #crono-edit-modal :is(input, textarea):focus { outline: none; border-color: var(--panel-border, #a1a1aa); box-shadow: none; }
        #crono-edit-modal input { box-sizing: border-box; height: 47px; padding: 15px 20px; line-height: 15px; }
        #crono-edit-modal textarea { min-height: 110px; padding: 15px 20px; line-height: 20px; resize: none; }
        #crono-edit-modal .crono-btn { display: inline-flex; box-sizing: border-box; height: 47px; align-items: center; justify-content: center; padding: 15px 20px; border: 1px solid var(--panel-border, #a1a1aa); border-radius: 18px; background: var(--panel-surface, #fff); color: var(--panel-text, #000); font-size: 15px; line-height: 15px; transition: background-color 150ms ease, opacity 150ms ease; }
        #crono-edit-modal .crono-btn:hover { background: var(--panel-hover, #f4f4f5); }
        #crono-edit-modal .crono-btn.is-primary { border-color: var(--panel-text, #000); background: var(--panel-text, #000); color: var(--panel-surface, #fff); }
        #crono-edit-modal .crono-btn.is-primary:hover { opacity: .85; }
        #crono-edit-modal .crono-btn:disabled { cursor: wait; opacity: .5; }
        #crono-edit-modal .crono-btn.is-square { width: 47px; padding: 15px; flex-shrink: 0; }
    </style>

    <div class="flex w-full flex-col gap-[50px] p-[20px] sm:p-[50px]">

        @if (session()->has('success'))
            <div class="panel-surface panel-tone-green rounded-xl border p-[20px]" style="border-color: currentColor" role="status">{{ session('success') }}</div>
        @endif

        @if (! $showActivityEditModal && (session()->has('error') || $errors->any()))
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
                            <p class="dash-muted">Marca a quién quieres incluir buscando por su nombre, ID o área, o usando el filtro.</p>
                        </div>
                    </div>

                    <div class="mb-[20px] flex items-center gap-[20px]">
                        <div class="relative min-w-0 flex-1" @click.outside="filterMenu = false" @keydown.escape.stop="filterMenu = false">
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
                                        <label for="crono-pick-{{ $person['id'] }}" wire:key="crono-person-{{ $person['id'] }}" class="attendance-pick dash-feed-row cursor-pointer"
                                               x-show="(reportSearch === '' || @js($searchOf($person)).includes(reportSearch.toLowerCase())) && (reportFilter === 'all' || (reportFilter === 'on') === selectedIds.includes({{ (int) $person['id'] }}))">
                                            <img src="{{ $person['avatar'] ?? '' }}" alt="" class="dash-feed-avatar attn-person-avatar" loading="lazy">
                                            <span class="min-w-0 flex-1">
                                                <span class="dash-t dash-card-title attn-person-name" title="{{ $person['name'] }}">{{ $person['name'] }}</span>
                                                <span class="dash-t dash-card-text truncate">{{ filled($person['employee_id'] ?? null) ? 'ID '.$person['employee_id'] : $person['position_name'] }}</span>
                                            </span>
                                            <span class="attn-pick-check relative inline-flex shrink-0 items-center justify-center">
                                                <input id="crono-pick-{{ $person['id'] }}" type="checkbox" x-model.number="selectedIds" value="{{ $person['id'] }}" class="dash-check-input peer h-4 w-4 cursor-pointer appearance-none focus:outline-none focus:ring-0">
                                                <svg class="pointer-events-none absolute h-3 w-3 text-[var(--panel-surface)] opacity-0 peer-checked:opacity-100" viewBox="0 0 20 20" fill="none" stroke="currentColor" aria-hidden="true"><path d="m4 10 4 4 8-8" stroke-linecap="round" stroke-linejoin="round" stroke-width="2.6" /></svg>
                                            </span>
                                        </label>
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
                                <span class="dash-chip tabular-nums">Tiempo efectivo: {{ $fmt((int) ($activeResultData['total'] ?? 0)) }}</span>
                                <button type="button" onclick="window.print()" class="dash-chip focus:outline-none focus:ring-0">Imprimir</button>
                            </div>
                        </div>

                        <div class="flex flex-col gap-[20px]" wire:key="crono-days-{{ $activeResultUser['id'] }}-{{ $from }}-{{ $to }}-{{ $activityRows->count() }}"
                             x-data="{ page: 0, pages: {{ max(1, (int) ceil($activityRows->count() / 4)) }}, {{ $peoplePagerList }} }">
                            <div class="dash-card attn-results-card min-w-0 !p-0">
                                <div class="attendance-scrollbar attn-results-scroll overflow-x-auto">
                                    <table class="attn-results-table" aria-label="Detalle de actividades por colaborador">
                                        <colgroup>
                                            <col style="width: 12%;"><col style="width: 21%;"><col style="width: 23%;"><col style="width: 21%;"><col style="width: 13%;"><col class="crono-edit-col" style="width: 10%;">
                                        </colgroup>
                                        <thead>
                                            <tr>
                                                @foreach (['Fecha', 'Intervalos', 'Actividad', 'Cliente', 'Tiempo efectivo', 'Editar'] as $heading)
                                                    <th scope="col" @if ($heading === 'Editar') class="crono-edit-cell" @endif>{{ $heading }}</th>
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
                                                    x-data="{ ready: false, {{ $rowBalloonState }} }" @mouseenter="ready = true; show($el)" @mouseleave="hide()" @click="close()"
                                                    @focus="$el.matches(':focus-visible') && (ready = true, show($el))" @blur="hide()" @scroll.window="open && close()" tabindex="0"
                                                    aria-label="{{ $clickable ? 'Corregir el horario de' : 'Actividad' }} {{ $activity['activity'] }} del {{ $dayLong }}">
                                                    <td class="tabular-nums">{!! $digits($activity['date']) !!}</td>
                                                    <td class="tabular-nums" data-balloon-anchor>
                                                        <span class="crono-clip">{!! $digits($activity['intervals'][0] ?? '—') !!}{{ count($activity['intervals']) > 1 ? ' …' : '' }}</span>
                                                        {{-- El globo se crea hasta que se pasa el puntero: con cientos de actividades la página cargaba lenta --}}
                                                        <template x-if="ready">
                                                        <span class="contents">
                                                        <template x-teleport="body">
                                                            <div x-show="open" x-cloak x-transition.opacity.duration.150ms @mouseenter="clearTimeout(timer)" @mouseleave="hide()" :style="style" :class="up ? 'is-up' : 'is-down'" class="attn-marks-balloon" role="tooltip">
                                                                <span class="attn-marks-balloon-muted">{{ $dayLong }}</span>
                                                                <span class="attn-marks-balloon-list {{ count($activity['intervals']) > 8 ? 'is-long' : '' }}">
                                                                    @foreach ($activity['intervals'] as $intervalIndex => $interval)
                                                                        <span><span>Intervalo {{ $intervalIndex + 1 }}</span><span>{!! $digits($interval) !!}</span></span>
                                                                    @endforeach
                                                                </span>
                                                                <span class="attn-balloon-comment">{{ $activity['activity'] }} · {{ $activity['customer'] }}</span>
                                                                <span class="attn-balloon-comment">Puesto: {{ $activity['position'] }}</span>
                                                                <span class="attn-balloon-comment">Área: {{ $activity['area'] }}</span>
                                                                @if ($activity['notes'] !== '—')
                                                                    <span class="attn-balloon-comment">{{ $activity['notes'] }}</span>
                                                                @endif
                                                            </div>
                                                        </template>
                                                        </span>
                                                        </template>
                                                    </td>
                                                    <td><span class="crono-clip">{{ $activity['activity'] }}</span></td>
                                                    <td><span class="crono-clip">{{ $activity['customer'] }}</span></td>
                                                    <td class="attn-num">{!! $digits($activity['time']) !!}</td>
                                                    <td class="crono-edit-cell">
                                                        <button type="button" @if ($clickable) wire:click.stop="openActivityEditModal({{ $activity['entry_id'] }})" @endif @click.stop="close()" @keydown.enter.stop @disabled(! $clickable)
                                                                class="crono-edit-btn focus:outline-none focus:ring-0" aria-label="Editar {{ $activity['activity'] }} del {{ $dayLong }}"
                                                                title="{{ $clickable ? 'Editar el horario' : ($resultIsExample ? 'La vista de ejemplo no se puede editar' : 'No tienes permiso para editar') }}">
                                                            <x-hugeicons-pencil-edit-02 class="h-[15px] w-[15px]" aria-hidden="true" />
                                                        </button>
                                                    </td>
                                                </tr>
                                            @empty
                                                <tr><td colspan="6" class="attn-results-empty">Sin registros en el periodo.</td></tr>
                                            @endforelse
                                        </tbody>
                                        @if ($activityRows->isNotEmpty())
                                            <tfoot>
                                                <tr>
                                                    <td>Total</td>
                                                    <td></td>
                                                    <td>{{ $activeResultActivityCount }} {{ $activeResultActivityCount === 1 ? 'actividad' : 'actividades' }}</td>
                                                    <td></td>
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
                $historyFilters = ['all' => 'Todos los cambios', 'start' => 'Hora de inicio', 'end' => 'Hora de fin'];
            @endphp
            <div class="attn-prepare-card grid items-start gap-[50px]" x-data="{
                q: '',
                person: null,
                searches: @js($historyRows->pluck('search')),
                owners: @js($historyRows->pluck('person')),
                kind: 'all',
                kinds: @js($historyRows->pluck('kinds')),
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
                    perPage: 4,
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
                                            <th scope="col" class="!text-left">Persona</th>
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
                                               x-data="{ {{ $rowBalloonState }} }" x-show="onPage({{ $loop->index }})" @if ($loop->index > 3) x-cloak @endif>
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
                                                        <div x-show="open" x-cloak x-transition.opacity.duration.150ms @mouseenter="clearTimeout(timer)" @mouseleave="hide()" :style="style" :class="up ? 'is-up' : 'is-down'" class="attn-marks-balloon" role="tooltip">
                                                            <span class="attn-marks-balloon-muted">{{ $change['changed_long'] }}</span>
                                                            <span class="attn-balloon-comment">{{ $change['comment'] }}</span>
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

    {{-- Corregir el horario de una actividad: panel a la derecha; el motivo es obligatorio y queda en el historial --}}
    @if ($showActivityEditModal)
        @teleport('body')
            <div class="fixed inset-0 z-[200001] flex items-stretch justify-end bg-black/25" role="dialog" aria-modal="true" aria-labelledby="activity-edit-title" wire:keydown.escape.window="closeActivityEditModal">
                <div id="crono-edit-modal" data-panel x-data @click.outside="if (! $event.target.closest('.app-date-panel')) $wire.closeActivityEditModal()" class="flex h-full w-full max-w-[560px] flex-col shadow-2xl">
                    <header class="flex shrink-0 items-center justify-between gap-[20px] p-[20px]">
                        <div class="flex min-w-0 flex-col gap-[20px]">
                            <h2 id="activity-edit-title">Editar horario de actividad</h2>
                            <p class="crono-muted">{{ $editingActivityName }}</p>
                        </div>
                        <button type="button" wire:click="closeActivityEditModal" aria-label="Cerrar" class="crono-btn is-square focus:outline-none focus:ring-0">&times;</button>
                    </header>
                    <form wire:submit="saveActivityTimes" class="flex min-h-0 flex-1 flex-col">
                        <div class="flex min-h-0 flex-1 flex-col gap-[20px] overflow-y-auto p-[20px]">
                            <p class="crono-muted">La duración efectiva se vuelve a calcular al guardar.</p>
                            <div class="grid grid-cols-1 gap-[20px] sm:grid-cols-2">
                                <div class="flex flex-col gap-[20px]">
                                    <label for="activity-start-time">Hora de inicio</label>
                                    <input id="activity-start-time" type="time" step="1" wire:model="activityStartTime">
                                    @error('activityStartTime') <p class="crono-error" role="alert">{{ $message }}</p> @enderror
                                </div>
                                <div class="flex flex-col gap-[20px]">
                                    <label for="activity-end-time">Hora de fin</label>
                                    <input id="activity-end-time" type="time" step="1" wire:model="activityEndTime">
                                    @error('activityEndTime') <p class="crono-error" role="alert">{{ $message }}</p> @enderror
                                </div>
                            </div>
                            <div class="flex flex-col gap-[20px]">
                                <label for="activity-correction-comment">Motivo de la corrección <span class="crono-error" aria-hidden="true">*</span></label>
                                <textarea id="activity-correction-comment" wire:model="activityCorrectionComment" rows="4" maxlength="500" placeholder="Describe por qué es necesario corregir el horario..."></textarea>
                                @error('activityCorrectionComment')
                                    <p class="crono-error" role="alert">{{ $message }}</p>
                                @else
                                    <p class="crono-muted">Queda guardado en el historial de cambios (máximo 500 caracteres).</p>
                                @enderror
                            </div>
                        </div>
                        <div class="flex shrink-0 justify-end gap-[20px] p-[20px]">
                            <button type="button" wire:click="closeActivityEditModal" class="crono-btn focus:outline-none focus:ring-0">Cancelar</button>
                            <button type="submit" wire:loading.attr="disabled" wire:target="saveActivityTimes" class="crono-btn is-primary focus:outline-none focus:ring-0">
                                <span wire:loading.remove wire:target="saveActivityTimes">Guardar cambios</span>
                                <span wire:loading wire:target="saveActivityTimes">Guardando...</span>
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        @endteleport
    @endif
</div>
