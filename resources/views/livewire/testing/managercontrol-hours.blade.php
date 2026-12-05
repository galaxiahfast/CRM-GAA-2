{{-- Manager Control con el mismo diseño que Cronómetro: título de 30px, secciones como etiquetas, descargas y personas arriba,
     tablas con esquinas de 18px y 20px exactos. La lógica vive en App\Livewire\Testing\ManagerControlHours. --}}
@php
    $fmt = fn (int $seconds): string => \App\Services\ManagerControl\HoursSummary::format($seconds);
    $pct = fn (int $part, int $whole): int => $whole > 0 ? (int) round($part * 100 / $whole) : 0;
    $digits = fn (string $text) => new \Illuminate\Support\HtmlString(preg_replace('/\d/', '<span class="prod-dg">$0</span>', e($text)));
    $longDate = fn (string $date) => \Illuminate\Support\Carbon::parse($date)->locale('es')->translatedFormat('j \d\e F \d\e Y');
    $padTotal = fn (int $seconds) => sprintf('%03dh %02dm %02ds', intdiv($seconds, 3600), intdiv($seconds % 3600, 60), $seconds % 60);
    $peoplePagerList = view('livewire.time-control.admin.partials.people-page-list')->render();
    $rowBalloonState = view('livewire.time-control.admin.partials.row-balloon-state')->render();
    $readOnlyTitle = 'Solo lectura: agregar, editar y dar de baja se activará cuando se den los permisos de escritura en ManagerControl.';
    $tabs = ['records' => 'Registro de horas', 'productivity' => 'Productividad'] + ($ownMode ? [] : ['links' => 'Asignar usuarios']);
    $pencil = 'm16.9 4.6 2.5 2.5M4 20l4.2-1 10.9-10.9a1.8 1.8 0 0 0-2.5-2.5L5.7 16.5 4 20Z';
@endphp

<div
    data-panel
    data-attendance-admin
    data-productivity
    data-mc-admin
    x-data="{ section: $wire.entangle('section') }"
    class="relative isolate min-h-[calc(var(--app-dvh)-123px)] w-full min-w-0 text-[15px]"
>
    <x-panel-styles />
    @include('partials.loop-video-assets')
    @include('livewire.time-control.admin.partials.dash-styles')

    <style>
        [data-mc-admin] { --prod-green: #15803d; }
        html.module-dark-theme [data-mc-admin] { --prod-green: #4ade80; }
        .prod-dg { display: inline-block; width: 0.64em; text-align: center; }
        [data-productivity] .prod-link { color: var(--prod-green, #15803d); transition: opacity 150ms ease; }
        [data-productivity] .prod-link:hover { opacity: .75; }
        [data-productivity].prod-calendar { z-index: 200000; }
        [data-productivity].prod-calendar.prod-calendar-over-tour { z-index: 300003; }
        [data-productivity].prod-calendar { width: min(320px, calc((100vw - 32px) / var(--app-zoom, 1))); max-height: calc((100dvh - 32px) / var(--app-zoom, 1)); overflow-y: auto; box-shadow: 0 14px 35px rgba(0, 0, 0, .18); }
        [data-productivity].prod-calendar .prod-calendar-day { display: inline-flex; aspect-ratio: 1; align-items: center; justify-content: center; min-width: 0; border: 1px solid transparent; border-radius: 8px; color: var(--panel-text); }
        [data-productivity].prod-calendar .prod-calendar-day:hover { background-color: var(--panel-hover); }
        [data-productivity].prod-calendar .prod-calendar-day.is-outside { opacity: .5; }
        [data-productivity].prod-calendar .prod-calendar-day.is-today { border-color: var(--panel-border); }
        [data-productivity].prod-calendar .prod-calendar-day.is-selected { border-color: var(--panel-accent); background-color: color-mix(in srgb, var(--panel-accent) 14%, var(--panel-surface)); color: var(--panel-accent); opacity: 1; }
        [data-productivity].prod-calendar .panel-option.is-active { background-color: var(--panel-subtle); }
        [data-productivity].prod-calendar[data-mc-calendar] { z-index: 200500; max-height: none; overflow: visible; }
        [data-productivity].prod-calendar .prod-calendar-day.is-marked { color: var(--prod-green); border-color: var(--prod-green); background-color: color-mix(in srgb, var(--prod-green) 12%, var(--panel-surface)); }
        [data-productivity].prod-calendar .prod-calendar-day.is-marked.is-selected { background-color: color-mix(in srgb, var(--prod-green) 28%, var(--panel-surface)); }
        /* Botones cuadrados de 47px para editar y dar de baja; la celda baja su relleno para que la fila mida lo mismo */
        [data-mc-admin] .attn-results-table td.mc-actions { padding-top: 24px; padding-bottom: 24px; }
        [data-mc-admin] .mc-icon-btn { display: inline-grid; box-sizing: border-box; height: 47px; width: 47px; place-items: center; padding: 15px; border: 1px solid var(--panel-border); border-radius: 18px; background: var(--panel-surface); color: var(--panel-text); transition: background-color 150ms ease, opacity 150ms ease; }
        [data-mc-admin] button.mc-icon-btn:hover:not(:disabled) { background: var(--panel-hover); }
        [data-mc-admin] .mc-icon-btn:disabled { cursor: not-allowed; opacity: .4; }
        /* Cada día es un grupo: línea gris entre un día y el siguiente; sus actividades se ven al hacer clic en el encabezado */
        [data-mc-admin] .attn-results-table tbody + tbody tr:first-child td { box-shadow: inset 0 1px 0 var(--panel-border); }
        [data-mc-admin] .attn-results-table tr.prod-day-head { cursor: pointer; }
        [data-mc-admin] .attn-results-table tr.prod-day-head:hover, [data-mc-admin] .attn-results-table tr.mc-activity:hover { background: var(--panel-hover); }
        [data-mc-admin] .attn-results-table tr.mc-activity { background: color-mix(in srgb, var(--panel-text) 3%, transparent); }
        [data-mc-admin] .attn-results-table :is(th, td).mc-left { text-align: left; }
        [data-mc-admin] .mc-clip { display: block; overflow: clip; overflow-clip-margin: 6px; text-overflow: ellipsis; white-space: nowrap; }
        /* Distribuciones: nombre y tiempo en un renglón y, 20px abajo, la barra con su porcentaje */
        [data-mc-admin] .mc-dist-row { display: flex; min-height: 90px; flex-direction: column; justify-content: center; gap: 20px; padding: 20px; border-top: 1px solid var(--panel-border); font-size: 15px; line-height: 15px; }
        [data-mc-admin] .mc-track { height: 6px; flex: 1; overflow: hidden; border-radius: 9999px; background: var(--panel-hover); }
        [data-mc-admin] .mc-fill { height: 100%; border-radius: 9999px; background: var(--panel-text); }
        [data-mc-admin] .mc-initials { display: grid; height: 40px; width: 40px; flex: none; place-items: center; border: 1px solid var(--panel-border); border-radius: 9999px; font-size: 13px; line-height: 13px; }
        .attn-marks-balloon .mc-balloon-line { display: flex; justify-content: space-between; gap: 20px; }
        .attn-marks-balloon .mc-balloon-title { font-weight: 600; }
        .attn-marks-balloon .mc-balloon-warning { color: #b91c1c; }
        .attn-marks-balloon .mc-balloon-btn { box-sizing: border-box; height: 47px; padding: 15px 20px; border: 1px solid var(--panel-text, #000); border-radius: 18px; background: var(--panel-text, #000); color: var(--panel-surface, #fff); font-size: 15px; line-height: 15px; }

        /* Formulario de actividades (mismo estilo que «Agregar usuario» y los formularios de Respaldos): encabezado y pie del color de la
           superficie, secciones separadas solo por líneas, botón principal en azul fuerte, cancelar con contorno azul y cierre en rojo.
           Va teleportado al body, por eso sus reglas cuelgan de [data-mc-modal] y no de la pantalla. */
        [data-mc-modal] { --mc-green: #15803d; --panel-muted: var(--panel-text); }
        html.module-dark-theme [data-mc-modal] { --mc-green: #4ade80; }
        [data-mc-modal] :is(strong, b, th) { font-weight: 400; }
        /* Todas las letras del formulario (título, etiquetas, campos, listas, calendario y botones) miden lo mismo: 15px */
        :is([data-mc-modal], [data-mc-calendar]) :is(h1, h2, h3, h4, h5, p, span, div, label, button, a, input, select, textarea, li, small, td, th), [data-mc-calendar] { font-size: 15px !important; }
        [data-mc-modal] :is(button, label) { cursor: pointer; }
        [data-mc-modal] button:disabled { cursor: not-allowed; opacity: .4; }
        /* Sin línea ni relleno extra entre las secciones de campos: solo los 20px de separación del contenedor; las líneas del encabezado y del pie se conservan */
        /* TODA la distancia del formulario es de 20px: relleno, márgenes, entre etiqueta y caja, entre líneas y dentro de las cajas.
           Los textos (título, subtítulo, etiquetas, párrafos) tienen su caja exacta: de la altura de la mayúscula a la línea base,
           sin el aire que la fuente agrega arriba y abajo. Así los 20px se miden desde el texto real. Requiere text-box (Chrome 133+). */
        @supports (text-box: trim-both cap alphabetic) {
            [data-mc-modal] :is(h1, h3, h4, p, label, span.block) { text-box: trim-both cap alphabetic; line-height: calc(20px + 1cap); }
            /* Con recorte (truncate) las letras con cola (g, p, y) no deben cortarse */
            [data-mc-modal] [class*="truncate"] { overflow: clip; overflow-clip-margin: 6px; }
        }
        /* Cajas de una línea: 20px arriba y abajo del texto (altura de mayúscula) y 20px a los lados; no se remarcan al seleccionarlas */
        [data-mc-modal] .panel-field:not(textarea),
        [data-mc-modal] :is(.mc-modal-primary, .mc-modal-outline) { box-sizing: border-box; height: calc(40px + 1cap + 2px); padding-block: 0; padding-inline: 20px; line-height: 1; }
        [data-mc-modal] :is(input, textarea, button).panel-field:focus,
        [data-mc-modal] :is(input, textarea, button).panel-field:focus-visible { outline: none; box-shadow: none; border-color: var(--panel-border); }
        /* Descripción: texto justificado, 20px entre líneas y 20px entre el borde y el texto */
        [data-mc-modal] textarea.panel-field { resize: none; line-height: calc(20px + 1cap); text-align: justify; padding: calc(20px - 10px) 20px; }
        /* Lo que el formulario llena solo (fecha de hoy y lo que más usa) va en gris hasta que la persona lo elige */
        [data-mc-modal] [data-panel] { --mc-gray: color-mix(in srgb, var(--panel-text) 45%, var(--panel-surface)); }
        [data-mc-modal] [data-mc-auto] :is(input, button, svg, button span) { color: var(--mc-gray) !important; -webkit-text-fill-color: var(--mc-gray); }
        /* Campos bloqueados (ventana de «Dar de baja»): se ven como el formulario, pero no se pueden editar */
        [data-mc-modal] .mc-locked { background-color: var(--panel-subtle); color: var(--panel-text); -webkit-text-fill-color: var(--panel-text); opacity: .75; cursor: not-allowed; }
        [data-mc-modal] .mc-tone-red { color: var(--panel-danger); }
        /* Botones en verde, como los de la pantalla: principal con relleno suave, «Cancelar» solo con contorno */
        [data-mc-modal] .mc-modal-primary,
        [data-mc-modal] .mc-modal-outline { border: 1px solid var(--mc-green); color: var(--mc-green); transition: background-color 150ms ease; }
        [data-mc-modal] .mc-modal-primary { background-color: color-mix(in srgb, var(--mc-green) 12%, var(--panel-surface)); }
        [data-mc-modal] .mc-modal-primary:hover { background-color: color-mix(in srgb, var(--mc-green) 20%, var(--panel-surface)); }
        [data-mc-modal] .mc-modal-outline { background-color: var(--panel-surface); }
        [data-mc-modal] .mc-modal-outline:hover { background-color: color-mix(in srgb, var(--mc-green) 8%, var(--panel-surface)); }
        /* La X va sola: sin caja ni borde */
        [data-mc-modal] .mc-modal-close { color: var(--panel-text); background: none; border: 0; transition: opacity 150ms ease; }
        /* Iconos y textos con acento en negro (blanco en el tema oscuro); solo los títulos van en azul (regla de abajo) */
        [data-mc-modal] .panel-accent { color: var(--panel-text); }
        /* Los títulos del formulario (el principal y los de cada sección) van en azul, como los títulos de los apartados */
        [data-mc-modal] :is(h1, h3, h4).panel-accent { color: var(--panel-accent); }
        [data-mc-modal] .mc-modal-close:hover { opacity: .7; }
        /* Calendario del formulario: flota por encima de todo y mantiene su tamaño completo (nunca se encoge ni lleva scroll) */
        [data-productivity].prod-calendar[data-mc-calendar] { z-index: 200500; max-height: none; overflow: visible; }
        /* Las áreas con scroll propio del panel nunca muestran la barra nativa del navegador (azul, con flechas): solo el indicador del panel,
           que aparece con el puntero encima. Va con !important para que la regla global de scroll delgado no la pise en ningún equipo. */
        [data-productivity] .panel-scroll, [data-mc-modal] .panel-scroll { scrollbar-width: none !important; scrollbar-color: transparent transparent !important; }
        [data-productivity] .panel-scroll::-webkit-scrollbar, [data-mc-modal] .panel-scroll::-webkit-scrollbar { width: 0 !important; height: 0 !important; display: none !important; }
        /* Días con actividades: en verde (se ve igual en el tema claro y en el oscuro) */
        /* Formularios y avisos con el formato de Cronómetro: esquinas de 18px, títulos en negro y botón principal en negro */
        [data-mc-modal] .rounded-xl { border-radius: 18px !important; }
        [data-mc-modal] :is(h1, h3, h4).panel-accent { color: var(--panel-text); font-weight: 600 !important; }
        [data-mc-modal] .mc-modal-primary { border-color: var(--panel-text); background-color: var(--panel-text); color: var(--panel-surface); }
        [data-mc-modal] .mc-modal-primary:hover { background-color: var(--panel-text); opacity: .85; }
        [data-mc-modal] .mc-modal-outline { border-color: var(--panel-border); color: var(--panel-text); }
        [data-mc-modal] .mc-modal-outline:hover { background-color: var(--panel-hover); }
    </style>

    <div class="flex w-full flex-col gap-[50px] p-[20px] sm:p-[50px]">
        <section class="dash-hero">
            <div class="min-w-0">
                <h1 class="dash-title">Manager Control</h1>
                <p class="dash-sub">{{ $ownMode ? 'Tus actividades de ManagerControl' : 'Horas laboradas por colaborador' }} · <a href="{{ route('section.guide', 'managercontrol') }}" title="Descargar la guía de ManagerControl en PDF" class="dash-link focus:outline-none focus:ring-0">Descargar guía PDF</a>@if ($ownMode) · <a href="{{ route('soporte.ticket') }}" class="dash-link focus:outline-none focus:ring-0" data-testid="request-catalog-link">Solicitar agregar nuevo cliente o actividad</a>@endif</p>
            </div>
            <nav class="dash-meta" aria-label="Secciones de Manager Control">
                @foreach ($tabs as $tabKey => $tabLabel)
                    <button type="button" wire:key="mc-tab-{{ $tabKey }}"
                            @if ($tabKey === 'links') @click="$wire.showSection('links')" @else @click="section = '{{ $tabKey }}'" @endif
                            :class="section === '{{ $tabKey }}' ? 'is-on' : ''" :aria-selected="section === '{{ $tabKey }}'"
                            class="dash-chip {{ $section === $tabKey ? 'is-on' : '' }} focus:outline-none focus:ring-0">{{ $tabLabel }}</button>
                @endforeach
            </nav>
        </section>

        <x-error-toast :wire:key="'mc-error-'.$errorSeq" title="No se pudo consultar ManagerControl" :message="$error" />

        @if ($writeNotice)
            <div class="dash-card" role="status" data-testid="write-notice"><span class="dash-t dash-card-text !mt-0">{{ $writeNotice }}</span></div>
        @endif

        {{-- ===== Descargas y colaboradores ===== --}}
        <div class="attn-top" x-show="section !== 'links'" @if ($section === 'links') x-cloak @endif>
            <section aria-label="Descargar y capturar" class="attn-top-downloads">
                <div class="dash-head">
                    <div class="min-w-0">
                        <h2 class="dash-h2">Descargar y capturar</h2>
                        <p class="dash-muted">Descarga los reportes en PDF o agrega una actividad.</p>
                    </div>
                </div>
                <div class="attn-downloads grid grid-cols-[repeat(auto-fill,minmax(190px,1fr))] gap-[20px]">
                    @foreach ([
                        ['label' => 'Reporte de horas', 'description' => 'Formato original de ManagerControl.', 'video' => 'proteccion-cuenta', 'mirror' => false, 'enabled' => $detailLoaded, 'query' => ['from' => $appliedDetailFrom, 'to' => $appliedDetailTo, 'formato' => 'managercontrol']],
                        ['label' => 'Reporte de productividad', 'description' => 'Tiempo por cliente y actividad.', 'video' => 'panel-movil', 'mirror' => true, 'enabled' => $loaded, 'query' => ['from' => $appliedFrom, 'to' => $appliedTo]],
                    ] as $download)
                        @if ($download['enabled'])
                            <a href="{{ route($pdfRoute, $pdfExtra + $download['query']) }}" wire:key="mc-download-{{ $loop->index }}-on" class="dash-card attn-download min-w-0 focus:outline-none focus:ring-0" style="--d: {{ 80 + $loop->index * 60 }}">
                                <x-loop-video :name="$download['video']" class="attn-download-visual {{ $download['mirror'] ? 'is-mirrored' : '' }}" />
                                <span class="dash-t dash-card-title truncate">{{ $download['label'] }}</span>
                                <span class="dash-t dash-card-text attn-download-text">{{ $download['description'] }}</span>
                                <span class="attn-download-foot"><span>Descargar</span></span>
                            </a>
                        @else
                            <button type="button" disabled wire:key="mc-download-{{ $loop->index }}-off" title="Elige un colaborador para descargar el reporte" class="dash-card attn-download min-w-0" style="--d: {{ 80 + $loop->index * 60 }}">
                                <x-loop-video :name="$download['video']" class="attn-download-visual {{ $download['mirror'] ? 'is-mirrored' : '' }}" />
                                <span class="dash-t dash-card-title truncate">{{ $download['label'] }}</span>
                                <span class="dash-t dash-card-text attn-download-text">{{ $download['description'] }}</span>
                                <span class="attn-download-foot"><span>Descargar</span></span>
                            </button>
                        @endif
                    @endforeach
                    <button type="button" wire:key="mc-add-{{ $canWrite ? 'on' : 'off' }}" @if ($canWrite) wire:click="openCreate" @else disabled title="{{ $writeEnabled ? 'Elige un colaborador para agregar una actividad' : $readOnlyTitle }}" @endif
                            class="dash-card attn-download min-w-0 focus:outline-none focus:ring-0" style="--d: 200">
                        <x-loop-video name="compartir-archivo" class="attn-download-visual" />
                        <span class="dash-t dash-card-title truncate">Agregar actividad</span>
                        <span class="dash-t dash-card-text attn-download-text">Captura el tiempo de un día.</span>
                        <span class="attn-download-foot"><span>Agregar</span></span>
                    </button>
                </div>
            </section>

            @unless ($ownMode)
                <section aria-label="Colaboradores" class="attn-top-people">
                    <div class="dash-head">
                        <div class="min-w-0">
                            <h2 class="dash-h2">Colaboradores</h2>
                            <p class="dash-muted">Elige a una persona para ver y editar sus horas.</p>
                        </div>
                    </div>
                    <div class="attn-people" wire:key="mc-people-{{ count($employees) }}" x-data="{
                        q: '',
                        people: @js(array_values($employees)),
                        page: {{ max(0, intdiv((int) max(0, (int) collect($employees)->values()->search(fn ($employee) => (string) $employee['id'] === $employeeId)), 6)) }},
                        norm(text) { return String(text || '').toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, ''); },
                        get matches() { const words = this.norm(this.q).split(/\s+/).filter(Boolean); return this.people.filter(person => words.every(word => this.norm(person.name + ' ' + person.id).includes(word))); },
                        get pages() { return Math.max(1, Math.ceil(this.matches.length / 6)); },
                        get shown() { return this.matches.slice(this.page * 6, this.page * 6 + 6); },
                        initials(name) { return String(name).trim().split(/\s+/).slice(0, 2).map(part => part.charAt(0)).join('').toUpperCase(); },
                        {{ $peoplePagerList }}
                    }">
                        <label class="relative block">
                            <span class="sr-only">Buscar colaborador</span>
                            <svg class="pointer-events-none absolute left-[20px] top-1/2 h-[15px] w-[15px] -translate-y-1/2 text-[var(--dash-muted)]" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="m21 21-4.35-4.35m2.35-5.65a8 8 0 1 1-16 0 8 8 0 0 1 16 0Z"/></svg>
                            <input type="search" x-model="q" @input="page = 0" autocomplete="off" placeholder="Buscar colaborador..." class="dash-field w-full pl-[50px] pr-[20px] leading-none focus:ring-0">
                        </label>
                        <div class="attn-people-grid">
                            <template x-for="person in shown" :key="person.id">
                                <button type="button" @click="$wire.set('employeeId', String(person.id))" :class="String($wire.employeeId) === String(person.id) ? 'is-on' : ''" :aria-pressed="String($wire.employeeId) === String(person.id)" :title="person.name" class="attn-person-card focus:outline-none focus:ring-0">
                                    <span class="mc-initials" x-text="initials(person.name)" aria-hidden="true"></span>
                                    <span class="flex min-w-0 flex-1 flex-col gap-[20px] text-left">
                                        <span class="attn-person-current-name truncate" x-text="person.name"></span>
                                        <span class="attn-person-current-id truncate" x-text="'ID ' + person.id"></span>
                                    </span>
                                </button>
                            </template>
                            <template x-for="slot in Math.max(0, 6 - shown.length)" :key="'empty-' + slot">
                                <span class="attn-person-card is-empty" aria-hidden="true"></span>
                            </template>
                        </div>
                        @include('livewire.time-control.admin.partials.people-pager', ['pagerLabel' => 'Páginas de colaboradores'])
                    </div>
                </section>
            @endunless
        </div>

        {{-- ===== REGISTRO DE HORAS POR DÍA ===== --}}
        <section aria-label="Registro de horas de ManagerControl" class="min-w-0" x-show="section === 'records'" @if ($section !== 'records') x-cloak @endif>
            <div class="dash-head">
                <div class="min-w-0">
                    <h2 class="dash-h2">Registro de horas por día</h2>
                    <p class="dash-muted">Del {{ $longDate($appliedDetailFrom) }} al {{ $longDate($appliedDetailTo) }}. Haz clic en un día para editarlo.</p>
                </div>
                <div class="dash-meta">
                    <span class="dash-chip tabular-nums">Tiempo: {{ $fmt($detail->totalSeconds) }}</span>
                    @if ($canWrite && $detailLoaded && $clock['state'] === 'ok' && $clock['days'] !== [])
                        <button type="button" wire:click="askBalancePeriod" wire:loading.attr="disabled" wire:target="askBalancePeriod" class="dash-chip focus:outline-none focus:ring-0" data-testid="clock-balance-period" title="Reparte la diferencia de cada día entre sus actividades para que las horas decimales del periodo sean las del reloj checador">Cuadrar periodo con el reloj checador</button>
                    @endif
                </div>
            </div>

            <form wire:submit="applyDetailFilters" class="mb-[20px] grid items-end gap-[20px] md:grid-cols-[minmax(0,1fr)_minmax(0,1fr)_220px]">
                <div class="flex min-w-0 flex-col gap-[20px]">
                    <label for="mc-detail-from" class="dash-label">Desde</label>
                    <x-date-picker input-id="mc-detail-from" model="detailFrom" min="2000-01-01" :max="now()->addYear()->format('Y-m-d')" placeholder="Elige la fecha" />
                </div>
                <div class="flex min-w-0 flex-col gap-[20px]">
                    <label for="mc-detail-to" class="dash-label">Hasta</label>
                    <x-date-picker input-id="mc-detail-to" model="detailTo" min="2000-01-01" :max="now()->addYear()->format('Y-m-d')" placeholder="Elige la fecha" />
                </div>
                <button type="submit" wire:loading.attr="disabled" wire:target="applyDetailFilters" class="dash-primary focus:outline-none focus:ring-0">Consultar periodo</button>
            </form>

            @php $dayDates = array_keys($detail->byDay); @endphp
            <div class="flex flex-col gap-[20px]" wire:key="mc-days-{{ $employeeId }}-{{ $appliedDetailFrom }}-{{ $appliedDetailTo }}-{{ count($dayDates) }}"
                 x-data="{
                    openDays: {},
                    days: @js($dayDates),
                    page: 0,
                    pages: {{ max(1, (int) ceil(count($dayDates) / 5)) }},
                    toggleDay(day) { this.openDays = this.openDays[day] ? {} : { [day]: true }; },
                    showDay(day) { if (! day) return; this.openDays = { [day]: true }; this.page = Math.max(0, Math.floor(this.days.indexOf(day) / 5)); },
                    {{ $peoplePagerList }}
                 }" @mc-day-open.window="showDay($event.detail.date)">
                <div class="dash-card attn-results-card min-w-0 !p-0">
                    <div class="attendance-scrollbar attn-results-scroll overflow-x-auto">
                        <table class="attn-results-table" aria-label="Registro de horas por día">
                            <colgroup><col style="width: 27%;"><col style="width: 22%;"><col style="width: 23%;"><col style="width: 15%;"><col style="width: 13%;"></colgroup>
                            <thead>
                                <tr>
                                    <th scope="col" class="mc-left">Día o cliente</th>
                                    <th scope="col">Actividad</th>
                                    <th scope="col">Descripción</th>
                                    <th scope="col">Tiempo</th>
                                    <th scope="col">Acción</th>
                                </tr>
                            </thead>
                            @forelse ($detail->byDay as $date => $dayRows)
                                @php
                                    $dt = \Illuminate\Support\Carbon::parse($date)->locale('es');
                                    $weekday = ['Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb', 'Dom'][$dt->dayOfWeekIso - 1];
                                    $longDay = ucfirst($dt->translatedFormat('l, j \d\e F \d\e Y'));
                                    $mcSeconds = array_sum(array_column($dayRows, 'seconds'));
                                    $clockDay = $clock['days'][$date] ?? null;
                                    $diff = $clockDay !== null && ! $clockDay['review'] ? $mcSeconds - $clockDay['seconds'] : null;
                                    // ManagerControl guarda décimas de hora (6 min): una diferencia menor se considera redondeo y no una advertencia.
                                    $tolerance = 360;
                                    $signed = fn (int $seconds): string => ($seconds < 0 ? '−' : ($seconds > 0 ? '+' : '')).$padTotal(abs($seconds));
                                    $customers = count(array_unique(array_column($dayRows, 'customer')));
                                @endphp
                                <tbody wire:key="mc-day-{{ $date }}" x-show="page === {{ intdiv($loop->index, 5) }}" @if ($loop->index > 4) x-cloak @endif>
                                    <tr class="prod-day-head attendance-row" role="button" tabindex="0" @click="toggleDay('{{ $date }}')" @keydown.enter.prevent="toggleDay('{{ $date }}')" @keydown.space.prevent="toggleDay('{{ $date }}')" :aria-expanded="openDays['{{ $date }}'] ? 'true' : 'false'" aria-label="Mostrar u ocultar las actividades del día">
                                        <td class="mc-left"><span class="mc-clip" title="{{ $longDay }}" data-testid="day-date">{{ $weekday }}, {{ $digits($dt->format('d')) }} de {{ $dt->translatedFormat('F') }} de {{ $digits($dt->format('Y')) }}</span></td>
                                        <td>{{ count($dayRows) }} {{ count($dayRows) === 1 ? 'actividad' : 'actividades' }}</td>
                                        <td>{{ $customers }} {{ $customers === 1 ? 'cliente' : 'clientes' }}</td>
                                        {{-- Con el puntero sobre el tiempo del día sale lo que marca el reloj checador y la diferencia --}}
                                        <td class="tabular-nums" data-testid="clock-balloon-host" x-data="{ {{ $rowBalloonState }} }" @mouseenter="show($el)" @mouseleave="hide()" @scroll.window="open && close()">
                                            {{ $digits($padTotal($mcSeconds)) }}
                                            <template x-teleport="body">
                                                <div x-show="open" x-cloak x-transition:enter="transition-opacity duration-100" x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100" @mouseenter="clearTimeout(timer)" @mouseleave="hide()" @click.stop :style="style" :class="up ? 'is-up' : 'is-down'" class="attn-marks-balloon" role="tooltip" data-testid="clock-balloon">
                                                    <span class="mc-balloon-title">Comparación con el reloj checador</span>
                                                    <span class="attn-marks-balloon-muted">{{ $longDay }}</span>
                                                    @if ($clock['state'] === 'no_user')
                                                        <span class="attn-balloon-comment">Este colaborador no tiene un usuario del CRM asignado, por eso no hay marcas del reloj checador que comparar.</span>
                                                    @elseif ($clock['state'] === 'no_clock_id')
                                                        <span class="attn-balloon-comment">El usuario del CRM de este colaborador no tiene ID de checador asignado.</span>
                                                    @elseif ($clock['state'] === 'error')
                                                        <span class="attn-balloon-comment mc-balloon-warning">No se pudo leer el reloj checador. Inténtalo de nuevo.</span>
                                                    @else
                                                        <span class="mc-balloon-line"><span>Reloj checador</span><span>{{ $clockDay === null ? $digits($padTotal(0)) : ($clockDay['review'] ? 'Marcas incompletas' : $digits($padTotal($clockDay['seconds']))) }}</span></span>
                                                        <span class="mc-balloon-line"><span>ManagerControl</span><span>{{ $digits($padTotal($mcSeconds)) }}</span></span>
                                                        @if ($clockDay === null)
                                                            <span class="mc-balloon-line"><span>Diferencia</span><span>{{ $digits($signed($mcSeconds)) }}</span></span>
                                                            @if ($mcSeconds > 0)
                                                                <span class="attn-balloon-comment mc-balloon-warning" data-testid="clock-warning">Advertencia: el reloj checador no tiene marcas ese día y en ManagerControl hay tiempo capturado.</span>
                                                            @else
                                                                <span class="attn-balloon-comment">El reloj checador no tiene marcas ese día.</span>
                                                            @endif
                                                        @elseif ($clockDay['review'])
                                                            <span class="attn-balloon-comment mc-balloon-warning" data-testid="clock-warning">Advertencia: el reloj checador tiene un número impar de marcas ese día ({{ $clockDay['marks'] }}); hay que revisarlas para poder comparar.</span>
                                                        @else
                                                            <span class="mc-balloon-line"><span>Diferencia</span><span>{{ $digits($signed($diff)) }}</span></span>
                                                            @if (abs($diff) > $tolerance)
                                                                <span class="attn-balloon-comment mc-balloon-warning" data-testid="clock-warning">Advertencia: el tiempo del día no coincide. {{ $diff < 0 ? 'En ManagerControl hay menos tiempo que en el reloj checador.' : 'En ManagerControl hay más tiempo que en el reloj checador.' }}</span>
                                                            @else
                                                                <span class="attn-balloon-comment">Los tiempos coinciden.</span>
                                                            @endif
                                                            @php
                                                                // ManagerControl guarda décimas de hora: se puede cuadrar si la meta en décimas es distinta de lo capturado
                                                                $mcTenths = array_sum(array_map(fn (array $row): int => (int) round($row['hours'] * 10), $dayRows));
                                                                $canBalance = $canWrite && $mcTenths !== \App\Services\ManagerControl\ClockBalancer::dayTarget($clockDay['seconds']);
                                                            @endphp
                                                            @if ($canBalance)
                                                                <button type="button" wire:click="askBalance('{{ $date }}')" @click="close()" class="mc-balloon-btn focus:outline-none focus:ring-0" data-testid="clock-balance">Cuadrar con el reloj checador</button>
                                                            @endif
                                                        @endif
                                                    @endif
                                                </div>
                                            </template>
                                        </td>
                                        <td><svg class="inline-block h-[15px] w-[15px] transition-transform duration-200" :class="openDays['{{ $date }}'] ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="m6 9 6 6 6-6"/></svg></td>
                                    </tr>
                                    @foreach ($dayRows as $row)
                                        <tr class="mc-activity" x-cloak x-show="openDays['{{ $date }}']">
                                            <td class="mc-left"><span class="mc-clip" title="{{ $row['customer'] }}">{{ $row['customer'] }}</span></td>
                                            <td><span class="mc-clip" title="{{ $row['activity'] }}">{{ $row['activity'] }}</span></td>
                                            <td><span class="mc-clip" title="{{ $row['description'] }}">{{ $row['description'] !== '' ? $row['description'] : '—' }}</span></td>
                                            <td class="tabular-nums">{{ $digits($padTotal((int) $row['seconds'])) }}</td>
                                            <td class="mc-actions">
                                                <span class="inline-flex items-center gap-[10px]">
                                                    <button type="button" @if ($canWrite) wire:click="openEdit({{ $row['id'] }})" title="Editar actividad" @else disabled title="{{ $readOnlyTitle }}" @endif class="mc-icon-btn focus:outline-none focus:ring-0" aria-label="Editar actividad"><svg class="h-[15px] w-[15px]" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="{{ $pencil }}"/></svg></button>
                                                    <button type="button" @if ($canWrite) wire:click="askDelete({{ $row['id'] }})" title="Dar de baja" @else disabled title="{{ $readOnlyTitle }}" @endif class="mc-icon-btn focus:outline-none focus:ring-0" aria-label="Dar de baja la actividad"><svg class="h-[15px] w-[15px]" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M6 6l12 12M18 6 6 18"/></svg></button>
                                                </span>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            @empty
                                <tbody><tr><td colspan="5" class="attn-results-empty">{{ $detailLoaded ? 'Sin registros en el periodo.' : 'Elige un colaborador para ver sus horas.' }}</td></tr></tbody>
                            @endforelse
                            @if ($detail->byDay !== [])
                                <tfoot><tr><td class="mc-left">Total</td><td></td><td></td><td class="tabular-nums">{{ $digits($padTotal($detail->totalSeconds)) }}</td><td></td></tr></tfoot>
                            @endif
                        </table>
                    </div>
                </div>
                @if (count($dayDates) > 5)
                    @include('livewire.time-control.admin.partials.people-pager', ['pagerLabel' => 'Páginas de días'])
                @endif
            </div>
        </section>

        {{-- ===== PRODUCTIVIDAD DEL PERIODO ===== --}}
        <section aria-label="Productividad del periodo" class="min-w-0" x-show="section === 'productivity'" @if ($section !== 'productivity') x-cloak @endif>
            <div class="dash-head">
                <div class="min-w-0">
                    <h2 class="dash-h2">Productividad del periodo</h2>
                    <p class="dash-muted">Del {{ $longDate($appliedFrom) }} al {{ $longDate($appliedTo) }}.</p>
                </div>
                <div class="dash-meta"><span class="dash-chip tabular-nums">Tiempo: {{ $fmt($summary->totalSeconds) }}</span></div>
            </div>

            <form wire:submit="applyFilters" class="mb-[20px] grid items-end gap-[20px] md:grid-cols-[minmax(0,1fr)_minmax(0,1fr)_220px]">
                <div class="flex min-w-0 flex-col gap-[20px]">
                    <label for="mc-from" class="dash-label">Desde</label>
                    <x-date-picker input-id="mc-from" model="from" min="2000-01-01" :max="now()->addYear()->format('Y-m-d')" placeholder="Elige la fecha" />
                </div>
                <div class="flex min-w-0 flex-col gap-[20px]">
                    <label for="mc-to" class="dash-label">Hasta</label>
                    <x-date-picker input-id="mc-to" model="to" min="2000-01-01" :max="now()->addYear()->format('Y-m-d')" placeholder="Elige la fecha" />
                </div>
                <button type="submit" wire:loading.attr="disabled" wire:target="applyFilters" class="dash-primary focus:outline-none focus:ring-0">Consultar periodo</button>
            </form>

            <div class="grid items-start gap-[20px] xl:grid-cols-2">
                @foreach (['customer' => ['Distribución por cliente', $summary->byCustomer], 'activity' => ['Distribución por actividad', $summary->byActivity]] as $distKey => [$distTitle, $items])
                    <div class="flex min-w-0 flex-col gap-[20px]" wire:key="mc-dist-{{ $distKey }}-{{ $employeeId }}-{{ $appliedFrom }}-{{ $appliedTo }}-{{ count($items) }}"
                         x-data="{ page: 0, pages: {{ max(1, (int) ceil(count($items) / 5)) }}, {{ $peoplePagerList }} }">
                        <div class="dash-feed">
                            <div class="attn-area-row !border-b-0"><span class="dash-t dash-card-title">{{ $distTitle }}</span></div>
                            @forelse ($items as $name => $seconds)
                                <div class="mc-dist-row" x-show="page === {{ intdiv($loop->index, 5) }}" @if ($loop->index > 4) x-cloak @endif>
                                    <span class="flex items-center justify-between gap-[20px]"><span class="mc-clip min-w-0" title="{{ $name }}">{{ $name }}</span><span class="tabular-nums">{{ $fmt($seconds) }}</span></span>
                                    <span class="flex items-center gap-[20px]"><span class="mc-track"><span class="mc-fill block" style="width: {{ $pct($seconds, $summary->totalSeconds) }}%"></span></span><span class="w-[40px] text-right tabular-nums">{{ $pct($seconds, $summary->totalSeconds) }}%</span></span>
                                </div>
                            @empty
                                <div class="mc-dist-row text-[var(--dash-muted)]">Sin registros en el periodo.</div>
                            @endforelse
                        </div>
                        @if (count($items) > 5)
                            @include('livewire.time-control.admin.partials.people-pager', ['pagerLabel' => 'Páginas de '.mb_strtolower($distTitle)])
                        @endif
                    </div>
                @endforeach
            </div>
        </section>

        {{-- ===== ASIGNAR USUARIOS (solo se arma al abrir su sección: así el resto de la pantalla carga rápido) ===== --}}
        @if (! $ownMode && $section === 'links')
            <section aria-label="Asignar usuarios del CRM a colaboradores de ManagerControl" class="min-w-0" x-show="section === 'links'" x-data="{ legacyEmployees: @js($employees) }">
                <div class="dash-head">
                    <div class="min-w-0">
                        <h2 class="dash-h2">Asignar usuario del CRM</h2>
                        <p class="dash-muted">Haz clic en la última columna para elegir su colaborador; se guarda solo. <a href="{{ route('section.guide', 'managercontrol-asignar') }}" class="dash-link focus:outline-none focus:ring-0">Guía PDF</a></p>
                    </div>
                    <div class="dash-meta" role="status">
                        @if ($linkError)
                            <span class="dash-chip" style="border-color: #b91c1c; color: #b91c1c" data-testid="link-error">{{ $linkError }}</span>
                        @else
                            <span class="dash-chip" data-testid="link-summary">{{ number_format(count($employees)) }} colaboradores en ManagerControl</span>
                        @endif
                    </div>
                </div>

                <div class="flex flex-col gap-[20px]">
                    <div class="flex flex-wrap items-center gap-[20px]">
                        @foreach (['all' => 'Todos', 'assigned' => 'Asignados', 'unassigned' => 'No asignados'] as $filterKey => $filterLabel)
                            <button type="button" wire:click="setLinkFilter('{{ $filterKey }}')" aria-pressed="{{ $linkFilter === $filterKey ? 'true' : 'false' }}" class="dash-chip {{ $linkFilter === $filterKey ? 'is-on' : '' }} focus:outline-none focus:ring-0">{{ $filterLabel }} {{ $linkCounts[$filterKey] }}</button>
                        @endforeach
                        <label class="relative block min-w-[240px] flex-1">
                            <span class="sr-only">Buscar usuario del CRM</span>
                            <svg class="pointer-events-none absolute left-[20px] top-1/2 h-[15px] w-[15px] -translate-y-1/2 text-[var(--dash-muted)]" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="m21 21-4.35-4.35m2.35-5.65a8 8 0 1 1-16 0 8 8 0 0 1 16 0Z"/></svg>
                            <input type="search" wire:model.live.debounce.250ms="linkSearch" autocomplete="off" placeholder="Buscar por nombre o correo..." class="dash-field w-full pl-[50px] pr-[20px] leading-none focus:ring-0">
                        </label>
                        @if (count($linkSuggestions) > 0)
                            <button type="button" wire:click="assignSuggested" wire:loading.attr="disabled" wire:target="assignSuggested" class="dash-chip focus:outline-none focus:ring-0" data-testid="assign-suggested" title="Asigna a cada usuario sin colaborador su coincidencia de nombre (70 % o más y sin empate)">Asignar sugeridos ({{ count($linkSuggestions) }})</button>
                        @endif
                    </div>
                    @if ($linkNotice)<div class="dash-card" role="status" data-testid="link-notice"><span class="dash-t dash-card-text !mt-0">{{ $linkNotice }}</span></div>@endif

                    <div class="dash-card attn-results-card min-w-0 !p-0">
                        <div class="attendance-scrollbar attn-results-scroll overflow-x-auto">
                            <table class="attn-results-table" aria-label="Usuarios del CRM y su colaborador">
                                <colgroup><col style="width: 24%;"><col style="width: 26%;"><col style="width: 15%;"><col style="width: 35%;"></colgroup>
                                <thead><tr><th scope="col" class="mc-left">Usuario del CRM</th><th scope="col">Correo</th><th scope="col">Rol</th><th scope="col">Colaborador de ManagerControl</th></tr></thead>
                                <tbody>
                                    @forelse ($linkPageRows as $row)
                                        <tr wire:key="link-{{ $row['id'] }}" x-data="legacyEmployeePicker($wire.entangle('links.{{ $row['id'] }}'), legacyEmployees, (value) => value ? $wire.saveLink({{ $row['id'] }}) : $wire.removeLink({{ $row['id'] }}), @js($linkSuggestions[$row['id']] ?? null))" @keydown.escape.window="open = false" @click.window="if (open && !$el.contains($event.target) && !$event.target.closest('[data-mc-picker]')) open = false">
                                            <td class="mc-left"><span class="mc-clip" title="{{ $row['name'] }}">{{ $row['name'] }}</span></td>
                                            <td><span class="mc-clip" title="{{ $row['email'] }}">{{ $row['email'] ?: '—' }}</span></td>
                                            <td><span class="mc-clip" title="{{ $row['role'] }}">{{ $row['role'] ?: '—' }}</span></td>
                                            <td class="mc-actions">
                                                <div x-ref="trigger" @click="if (! open) $refs.field.focus()" class="panel-border flex h-[47px] w-full cursor-text items-center gap-[20px] rounded-[18px] border px-[20px] text-left">
                                                    <input type="text" x-ref="field" autocomplete="off" role="combobox" aria-haspopup="listbox" :aria-expanded="open" aria-label="Colaborador de ManagerControl para {{ $row['name'] }}"
                                                        :placeholder="label || (suggested ? 'Sugerido: ' + suggested.name : 'Sin asignar')" :value="open ? q : label"
                                                        @focus="openList()" @click="openList()" @input="q = $event.target.value; active = 0; open = true"
                                                        @keydown.arrow-down.prevent="open = true; move(1)" @keydown.arrow-up.prevent="move(-1)" @keydown.enter.prevent="pick()"
                                                        class="panel-text min-w-0 flex-1 truncate leading-none" style="border:0 !important; box-shadow:none !important; outline:none !important; padding:0 !important; margin:0; background:transparent !important; min-height:0; height:auto; color:inherit; --tw-ring-shadow:0 0 #0000;">
                                                    <button x-show="! value && suggested" x-cloak type="button" tabindex="-1" @click.stop="choose(suggested)" aria-label="Asignar el colaborador sugerido" title="Asignar el colaborador sugerido" class="prod-link shrink-0 leading-none focus:outline-none focus:ring-0" data-testid="accept-suggestion">Asignar</button>
                                                    <button x-show="value" x-cloak type="button" tabindex="-1" @click.stop="choose(null)" aria-label="Quitar asignación" title="Quitar asignación" class="shrink-0 leading-none focus:outline-none focus:ring-0"><svg class="h-[15px] w-[15px]" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M6 6l12 12M18 6 6 18" /></svg></button>
                                                    <button type="button" tabindex="-1" @click="open ? open = false : $refs.field.focus()" aria-label="Mostrar opciones" class="shrink-0 leading-none focus:outline-none focus:ring-0"><svg class="h-[15px] w-[15px] shrink-0 transition-transform" :class="open ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="m6 9 6 6 6-6" /></svg></button>
                                                </div>
                                        <template x-teleport="body">
                                            <div x-cloak x-ref="panel" data-panel data-productivity data-prod-calendar data-mc-picker :style="`left:${left}px;top:${top}px;width:${width}px`" :class="open ? '' : 'hidden'" class="app-zoom-overlay prod-calendar panel-surface panel-border panel-text fixed overflow-hidden rounded-xl border" style="padding:0" role="listbox" aria-label="Elegir colaborador de ManagerControl">
                                                <div data-scroll-on-hover x-data="backupOverlayScroll()" x-effect="open; q; $nextTick(() => update())" class="relative">
                                                    <div x-ref="scroller" @scroll="update()" @mouseenter="update()" @scroll.debounce.150ms="(() => { const rows = [...$el.querySelectorAll('.panel-option')]; if (! rows.length) return; const height = rows[0].offsetHeight; const max = $el.scrollHeight - $el.clientHeight; if ($el.scrollTop <= 2 || max - $el.scrollTop <= 2) return; const target = Math.min(max, Math.round($el.scrollTop / height) * height); if (Math.abs(target - $el.scrollTop) > 2) $el.scrollTo({ top: target, behavior: 'smooth' }); })()" data-row-step=".panel-option" class="panel-scroll relative overflow-y-auto overscroll-contain" style="height: 400px;">
                                                        <template x-for="(employee, index) in open ? filtered : []" :key="employee.id">
                                                            <button type="button" @click="choose(employee)" @mouseenter="active = index" :data-active="active === index" :class="{ 'is-active': active === index }" :aria-selected="String(value) === String(employee.id)" role="option" class="panel-option flex h-[80px] w-full items-center gap-[15px] px-[20px] text-left leading-none focus:outline-none focus:ring-0">
                                                                <span class="min-w-0 flex-1">
                                                                    <span class="block truncate" x-text="employee.name"></span>
                                                                    <span class="mt-[15px] block truncate" x-html="idHtml(employee.id)"></span>
                                                                </span>
                                                            </button>
                                                        </template>
                                                        <p x-show="open && filtered.length === 0" class="p-[20px] leading-none">Sin resultados</p>
                                                    </div>
                                                    <span x-show="visible" x-cloak class="panel-scroll-thumb" style="right: 5px;" :style="`height:${height}px; transform:translateY(${top}px)`" aria-hidden="true"></span>
                                                </div>
                                            </div>
                                        </template>
                                            </td>
                                        </tr>
                                    @empty
                                        <tr><td colspan="4" class="attn-results-empty">Ningún usuario coincide con la búsqueda.</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>

                    @if ($linkLastPage > 1)
                        @php $linkPages = collect([1, ...range(max(1, $linkCurrentPage - 1), min($linkLastPage, $linkCurrentPage + 1)), $linkLastPage])->unique()->sort()->values(); @endphp
                        <nav class="attn-pages" aria-label="Páginas de usuarios">
                            <div class="attn-pages-buttons">
                                <button type="button" wire:click="setLinkPage({{ $linkCurrentPage - 1 }})" @disabled($linkCurrentPage === 1) class="dash-chip shrink-0 focus:outline-none focus:ring-0">Anterior</button>
                                @foreach ($linkPages as $number)
                                    @if ($loop->index > 0 && $number > $linkPages[$loop->index - 1] + 1)<span class="px-[5px] text-[var(--dash-muted)]" aria-hidden="true">…</span>@endif
                                    <button type="button" wire:key="mc-link-page-{{ $number }}" wire:click="setLinkPage({{ $number }})" class="dash-chip min-w-[50px] shrink-0 tabular-nums {{ $number === $linkCurrentPage ? 'is-on' : '' }} focus:outline-none focus:ring-0">{{ $number }}</button>
                                @endforeach
                                <button type="button" wire:click="setLinkPage({{ $linkCurrentPage + 1 }})" @disabled($linkCurrentPage === $linkLastPage) class="dash-chip shrink-0 focus:outline-none focus:ring-0">Siguiente</button>
                            </div>
                        </nav>
                    @endif
                </div>
            </section>
        @endif
    </div>

    {{-- Formulario para agregar o editar una actividad (mismo estilo que «Agregar usuario» y los formularios de Respaldos) --}}
    @if ($formOpen)
        @teleport('body')
            <div wire:key="mc-activity-form">
                <div
                    x-data="{ visible: true, pressedOnBackdrop: false }"
                    x-show="visible"
                    @pointerdown="pressedOnBackdrop = ($event.target === $el)"
                    @click.self="if (pressedOnBackdrop) { $wire.closeForm() } pressedOnBackdrop = false"
                    @keydown.escape.window="if (! document.querySelector('[data-mc-dialog]')) $wire.closeForm()"
                    @wheel.self.prevent
                    @touchmove.self.prevent
                    class="fixed inset-0 z-[200001] flex items-center justify-center bg-black/50 p-[20px]"
                    role="dialog"
                    aria-modal="true"
                    aria-labelledby="mc-form-title"
                    data-mc-modal
                >
                    <div data-panel class="app-zoom-overlay panel-surface panel-border relative flex w-full flex-col overflow-hidden rounded-xl border shadow-2xl" style="max-width: 620px; height: min(620px, calc((100dvh - 40px) / var(--app-zoom, 1))); overscroll-behavior: contain;">
                        <form wire:submit="saveRecord" class="flex min-h-0 flex-1 flex-col">
                            <header class="panel-surface panel-border flex flex-shrink-0 items-center justify-between gap-[15px] border-b p-[20px]">
                                <div class="min-w-0">
                                    <h3 id="mc-form-title" class="panel-accent break-words text-[15px] font-normal leading-none">{{ $editingId ? 'Editar actividad' : 'Agregar actividad' }}</h3>
                                    <p class="mt-[20px]">Se guarda en ManagerControl.</p>
                                </div>
                                <button type="button" wire:click="closeForm" class="mc-modal-close inline-flex h-10 w-10 shrink-0 items-center justify-center focus:outline-none focus:ring-0" aria-label="Cerrar">
                                    <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M6 6l12 12M18 6 6 18"/></svg>
                                </button>
                            </header>

                            <div data-scroll-on-hover x-data="backupOverlayScroll()" x-init="$nextTick(() => { const c = $refs.scroller.firstElementChild; if (c) new ResizeObserver(() => update()).observe(c); })" x-effect="$nextTick(() => update())" class="relative min-h-0 flex-1">
                                <div x-ref="scroller" @scroll="update()" @mouseenter="update()" class="panel-scroll absolute inset-0 overflow-y-auto">
                                    <div class="flex flex-col gap-[20px] p-[20px]">
                                        <section class="mc-modal-section">
                                            <h4 class="panel-accent text-[15px] font-normal leading-none">Datos de la actividad</h4>
                                            <div class="mt-[20px] grid grid-cols-1 gap-[20px] sm:grid-cols-2">
                                                <div class="min-w-0" x-data="productivityDatePicker($wire.entangle('formDate'), @js($formMarks))" @keydown.escape.window="open = false" @click.window="if (open && !$el.contains($event.target) && !$event.target.closest('[data-prod-calendar]')) open = false">
                                                    <span class="mb-[20px] block" id="mc-form-date-label">Fecha</span>
                                                    <button type="button" x-ref="trigger" @click="toggle()" :aria-expanded="open" aria-labelledby="mc-form-date-label" class="mc-field panel-field flex w-full items-center justify-between gap-[10px] rounded-xl border px-[20px] text-left focus:outline-none focus:ring-0">
                                                        <span x-text="formattedValue" class="min-w-0 flex-1 truncate leading-none"></span>
                                                        <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M7 3v4M17 3v4M3 10h18"/></svg>
                                                    </button>
                                                    <template x-teleport="body">
                                                    <div x-cloak data-panel data-productivity data-prod-calendar data-mc-calendar :style="`left:${left}px;top:${top}px;z-index:200500`" :class="open ? '' : 'hidden'" class="app-zoom-overlay prod-calendar panel-surface panel-border panel-text panel-scroll fixed rounded-xl border p-[20px]" role="dialog" aria-label="Seleccionar fecha">
                                                        <div class="mb-[15px] flex items-center justify-between gap-[10px]">
                                                            <strong class="panel-accent font-medium" x-text="monthLabel"></strong>
                                                            <div class="flex gap-[5px]">
                                                                <button type="button" @click="changeMonth(-1)" aria-label="Mes anterior" class="panel-border hover:bg-[color:var(--panel-hover)] h-9 w-9 rounded-lg border">‹</button>
                                                                <button type="button" @click="changeMonth(1)" aria-label="Mes siguiente" class="panel-border hover:bg-[color:var(--panel-hover)] h-9 w-9 rounded-lg border">›</button>
                                                            </div>
                                                        </div>
                                                        <div class="mb-[5px] grid grid-cols-7 text-center text-[15px] panel-muted"><span>Lu</span><span>Ma</span><span>Mi</span><span>Ju</span><span>Vi</span><span>Sá</span><span>Do</span></div>
                                                        <div class="grid grid-cols-7 gap-[2px]">
                                                            <template x-for="day in days" :key="day.key">
                                                                <button type="button" @click="selectDate(day.date)" class="prod-calendar-day text-[15px]" :class="{ 'is-outside': day.outside, 'is-today': isToday(day.date), 'is-marked': day.marked, 'is-selected': value === day.key }" :aria-label="day.date.toLocaleDateString('es-MX', { dateStyle: 'full' }) + (day.marked ? ', con actividades' : '')" x-text="day.date.getDate()"></button>
                                                            </template>
                                                        </div>
                                                    </div>
                                                </template>
                                                </div>
                                                <div class="min-w-0">
                                                    <label for="mc-form-hours" class="mb-[20px] block">Tiempo (horas decimales)</label>
                                                    <input id="mc-form-hours" type="text" inputmode="decimal" autocomplete="off" wire:model="formHours" placeholder="Ej. 2.5" class="mc-field panel-field block w-full rounded-xl border px-[20px] focus:outline-none focus:ring-0">
                                                </div>
                                                <div class="min-w-0 sm:col-span-2" @if (isset($formAuto['customer'])) data-mc-auto @endif>
                                                    <label for="mc-form-customer" class="mb-[20px] block">Cliente</label>
                                                    <x-panel-select id="mc-form-customer" label="Cliente" property="formCustomer" searchable floating rows="4" placeholder="Buscar cliente…"
                                                        :options="collect($formCustomers)->map(fn ($item) => ['value' => (string) $item['id'], 'label' => $item['name'].' · '.(($item['source'] ?? 'managercontrol') === 'crm' ? 'CRM' : 'ManagerControl')])->all()" />
                                                </div>
                                                <div class="min-w-0 sm:col-span-2" @if (isset($formAuto['section'])) data-mc-auto @endif>
                                                    <label for="mc-form-section" class="mb-[20px] block">Cuenta/Concepto</label>
                                                    <x-panel-select id="mc-form-section" label="Cuenta/Concepto" property="formSection" searchable floating rows="4" placeholder="Buscar cuenta o concepto…"
                                                        :options="collect($formSections)->map(fn ($item) => ['value' => (string) $item['id'], 'label' => $item['name'].' · '.(($item['source'] ?? 'managercontrol') === 'crm' ? 'CRM' : 'ManagerControl')])->all()" />
                                                </div>
                                                <div class="min-w-0 sm:col-span-2" @if (isset($formAuto['activity'])) data-mc-auto @endif>
                                                    <label for="mc-form-activity" class="mb-[20px] block">Actividad</label>
                                                    <x-panel-select wire:key="mc-form-activity-{{ $formSection ?: 'all' }}" id="mc-form-activity" label="Actividad" property="formActivity" searchable floating rows="4" placeholder="Buscar actividad…"
                                                        :options="collect($formActivities)->map(fn ($item) => ['value' => (string) $item['id'], 'label' => $item['name'].' · '.(($item['source'] ?? 'managercontrol') === 'crm' ? 'CRM' : 'ManagerControl')])->all()" />
                                                </div>
                                            </div>
                                        </section>

                                        <section class="mc-modal-section">
                                            <h4 class="panel-accent text-[15px] font-normal leading-none">Descripción</h4>
                                            <div class="mt-[20px] grid grid-cols-1 gap-[20px]">
                                                <div class="min-w-0">
                                                    <label for="mc-form-description" class="mb-[20px] block">Qué se hizo en la actividad</label>
                                                    <textarea id="mc-form-description" wire:model="formDescription" rows="5" maxlength="2000" placeholder="Describe la actividad…" class="panel-field block w-full rounded-xl border px-[20px] py-[15px] focus:outline-none focus:ring-0"></textarea>
                                                </div>
                                            </div>
                                        </section>
                                    </div>
                                </div>
                                <span x-show="visible" x-cloak class="panel-scroll-thumb" :style="`height:${height}px; transform:translateY(${top}px)`" aria-hidden="true"></span>
                            </div>

                            <footer class="panel-border flex flex-shrink-0 flex-wrap items-center justify-end gap-[20px] border-t p-[20px]">
                                <button type="button" wire:click="closeForm" class="mc-modal-outline inline-flex h-11 min-w-28 flex-1 items-center justify-center rounded-xl px-[20px] focus:outline-none focus:ring-0 sm:flex-none">Cancelar</button>
                                <button type="submit" wire:loading.attr="disabled" wire:target="saveRecord" class="mc-modal-primary inline-flex h-11 min-w-28 flex-1 items-center justify-center rounded-xl px-[20px] focus:outline-none focus:ring-0 sm:flex-none">{{ $editingId ? 'Guardar cambios' : 'Agregar' }}</button>
                            </footer>
                        </form>
                    </div>
                </div>
            </div>
        @endteleport
    @endif

    {{-- Ventana emergente de errores y confirmaciones (mismo diseño que el formulario) --}}
    @if ($dialog)
        @teleport('body')
            @if (($dialog['kind'] ?? 'error') === 'error')
                {{-- Error: aviso arriba al centro, compacto, del ancho del formulario y sin botones; se va solo a los 3 segundos --}}
                <div wire:key="mc-toast-{{ $dialogSeq }}" data-panel data-productivity x-data x-init="setTimeout(() => $wire.closeDialog(), 3000)" x-transition.opacity.duration.200ms style="background: transparent" class="pointer-events-none fixed inset-x-0 top-[40px] z-[300100] flex justify-center px-[20px]" role="alert" aria-live="assertive" data-mc-toast>
                    <section class="app-zoom-overlay panel-surface relative w-full overflow-hidden rounded-xl border shadow-[0_18px_55px_rgba(0,0,0,0.30)]" style="max-width: 620px; border-color: var(--panel-danger); background-color: var(--panel-danger-soft)">
                        <div class="p-[20px]">
                            <div class="flex items-center gap-[20px]">
                                <svg class="h-5 w-5 shrink-0" style="color: var(--panel-danger)" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 8v5m0 3.5h.01M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z"/></svg>
                                <p class="leading-none" style="color: var(--panel-danger)">{{ $dialog['title'] }}</p>
                            </div>
                            <p class="mt-[20px] leading-[25px]" data-testid="dialog-message">{{ $dialog['message'] ?? '' }}</p>
                        </div>
                    </section>
                </div>
            @else
            <div wire:key="mc-dialog">
                <div
                    x-data="{ pressedOnBackdrop: false }"
                    @pointerdown="pressedOnBackdrop = ($event.target === $el)"
                    @click.self="if (pressedOnBackdrop) { $wire.closeDialog() } pressedOnBackdrop = false"
                    @keydown.escape.window="$wire.closeDialog()"
                    @wheel.self.prevent
                    @touchmove.self.prevent
                    class="fixed inset-0 z-[200700] flex items-center justify-center bg-black/50 p-[20px]"
                    role="alertdialog"
                    aria-modal="true"
                    aria-labelledby="mc-dialog-title"
                    data-mc-modal
                    data-mc-dialog
                >
                    <div data-panel class="app-zoom-overlay panel-surface panel-border relative flex w-full flex-col overflow-hidden rounded-xl border shadow-2xl" style="max-width: 620px; @if (in_array($dialog['kind'] ?? 'error', ['confirm', 'balance'], true)) height: min(620px, calc((100dvh - 40px) / var(--app-zoom, 1))); @else max-height: calc((100dvh - 40px) / var(--app-zoom, 1)); @endif overscroll-behavior: contain;">
                        <header class="panel-surface panel-border flex flex-shrink-0 items-center justify-between gap-[15px] border-b p-[20px]">
                            <div class="min-w-0">
                                <h3 id="mc-dialog-title" class="panel-accent break-words text-[15px] font-normal leading-none">{{ $dialog['title'] }}</h3>
                                <p class="mt-[20px]">{{ $dialog['subtitle'] ?? '' }}</p>
                            </div>
                            <button type="button" wire:click="closeDialog" class="mc-modal-close inline-flex h-10 w-10 shrink-0 items-center justify-center focus:outline-none focus:ring-0" aria-label="Cerrar">
                                <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M6 6l12 12M18 6 6 18"/></svg>
                            </button>
                        </header>
                        @if (in_array($dialog['kind'] ?? 'error', ['confirm', 'balance'], true))
                        <div data-scroll-on-hover x-data="backupOverlayScroll()" x-init="$nextTick(() => { const c = $refs.scroller.firstElementChild; if (c) new ResizeObserver(() => update()).observe(c); })" x-effect="$nextTick(() => update())" class="relative min-h-0 flex-1">
                            <div x-ref="scroller" @scroll="update()" @mouseenter="update()" class="panel-scroll absolute inset-0 overflow-y-auto">
                        @else
                        <div class="panel-scroll min-h-0 flex-1 overflow-y-auto">
                            <div>
                        @endif
                            <div class="flex flex-col gap-[20px] p-[20px]">
                                @if (($dialog['kind'] ?? '') === 'balance')
                                    @php $hoursText = fn (float $hours): string => number_format($hours, 1); @endphp
                                    {{-- Mismas medidas que el formulario de la actividad: 20px entre títulos, renglones y líneas de texto --}}
                                    <section class="mc-modal-section" data-testid="balance-summary">
                                        <h4 class="panel-accent text-[15px] font-normal leading-none">Resumen</h4>
                                        <div class="mt-[20px] flex flex-col gap-[20px]">
                                            @foreach ([['Reloj checador', number_format($dialog['totals']['clock'], 2), false], ['ManagerControl ahora', $hoursText($dialog['totals']['before']), false], ['ManagerControl después de cuadrar', $hoursText($dialog['totals']['after']), true]] as [$label, $value, $accent])
                                                <div class="flex items-start justify-between gap-[20px]">
                                                    <span class="block min-w-0">{{ $label }}</span>
                                                    <span class="block whitespace-nowrap {{ $accent ? 'panel-accent' : '' }}">{{ $digits($value) }} h</span>
                                                </div>
                                            @endforeach
                                        </div>
                                        <p class="mt-[20px] text-justify">ManagerControl guarda décimas de hora (6 minutos): la diferencia se reparte entre las actividades de cada día según el tiempo que ya tenía cada una.</p>
                                    </section>
                                    @foreach ($dialog['days'] as $balanceDay)
                                        <section class="mc-modal-section" data-testid="balance-day">
                                            <h4 class="panel-accent text-[15px] font-normal leading-none">{{ $balanceDay['date'] }}</h4>
                                            <p class="mt-[20px]">Reloj checador {{ $digits(number_format($balanceDay['clock'], 2)) }} h · ManagerControl {{ $digits($hoursText($balanceDay['before'])) }} h → {{ $digits($hoursText($balanceDay['after'])) }} h</p>
                                            <div class="mt-[20px] flex flex-col gap-[20px]">
                                                @foreach ($balanceDay['rows'] as $balanceRow)
                                                    <div class="flex items-start justify-between gap-[20px]">
                                                        <span class="block min-w-0">{{ $balanceRow['customer'] }} · {{ $balanceRow['activity'] }}</span>
                                                        <span class="block whitespace-nowrap {{ abs($balanceRow['from'] - $balanceRow['to']) >= 0.05 ? 'panel-accent' : '' }}">{{ $digits($hoursText($balanceRow['from'])) }} → {{ $digits($hoursText($balanceRow['to'])) }} h</span>
                                                    </div>
                                                @endforeach
                                            </div>
                                        </section>
                                    @endforeach
                                    @if (! empty($dialog['problems']))
                                        <section class="mc-modal-section">
                                            <h4 class="text-[15px] font-normal leading-none" style="color: var(--panel-danger)">Días que no se van a cuadrar</h4>
                                            @foreach ($dialog['problems'] as $problem)
                                                <p class="mt-[20px] text-justify">{{ $problem }}</p>
                                            @endforeach
                                        </section>
                                    @endif
                                @elseif (! empty($dialog['fields']))
                                    @php $locked = $dialog['fields']; @endphp
                                    {{-- Mismo formulario que «Agregar / Editar actividad», pero bloqueado --}}
                                    <section class="mc-modal-section">
                                        <h4 class="panel-accent text-[15px] font-normal leading-none">Datos de la actividad</h4>
                                        <div class="mt-[20px] grid grid-cols-1 gap-[20px] sm:grid-cols-2">
                                            <div class="min-w-0">
                                                <span class="mb-[20px] block">Fecha</span>
                                                <div class="mc-locked panel-field flex w-full items-center rounded-xl border px-[20px]" aria-disabled="true"><span class="min-w-0 flex-1 truncate leading-none">{{ $locked['date'] }}</span></div>
                                            </div>
                                            <div class="min-w-0">
                                                <span class="mb-[20px] block">Tiempo (horas decimales)</span>
                                                <div class="mc-locked panel-field flex w-full items-center rounded-xl border px-[20px]" aria-disabled="true"><span class="min-w-0 flex-1 truncate leading-none">{{ $locked['time'] }}</span></div>
                                            </div>
                                            <div class="min-w-0 sm:col-span-2">
                                                <span class="mb-[20px] block">Cliente</span>
                                                <div class="mc-locked panel-field flex w-full items-center rounded-xl border px-[20px]" aria-disabled="true"><span class="min-w-0 flex-1 truncate leading-none">{{ $locked['customer'] }}</span></div>
                                            </div>
                                            @if ($locked['section'] !== '')
                                                <div class="min-w-0 sm:col-span-2">
                                                    <span class="mb-[20px] block">Cuenta/Concepto</span>
                                                    <div class="mc-locked panel-field flex w-full items-center rounded-xl border px-[20px]" aria-disabled="true"><span class="min-w-0 flex-1 truncate leading-none">{{ $locked['section'] }}</span></div>
                                                </div>
                                            @endif
                                            <div class="min-w-0 sm:col-span-2">
                                                <span class="mb-[20px] block">Actividad</span>
                                                <div class="mc-locked panel-field flex w-full items-center rounded-xl border px-[20px]" aria-disabled="true"><span class="min-w-0 flex-1 truncate leading-none">{{ $locked['activity'] }}</span></div>
                                            </div>
                                        </div>
                                    </section>
                                    <section class="mc-modal-section">
                                        <h4 class="panel-accent text-[15px] font-normal leading-none">Descripción</h4>
                                        <div class="mt-[20px]">
                                            <span class="mb-[20px] block">Qué se hizo en la actividad</span>
                                            <textarea disabled rows="4" class="mc-locked panel-field block w-full rounded-xl border px-[20px]">{{ $locked['description'] }}</textarea>
                                        </div>
                                    </section>
                                @else
                                    <p class="text-justify" role="alert" data-testid="dialog-message">{{ $dialog['message'] ?? '' }}</p>
                                @endif
                            </div>
                            </div>
                            @if (in_array($dialog['kind'] ?? 'error', ['confirm', 'balance'], true))
                                <span x-show="visible" x-cloak class="panel-scroll-thumb" :style="`height:${height}px; transform:translateY(${top}px)`" aria-hidden="true"></span>
                            @endif
                        </div>
                        <footer class="panel-border flex flex-shrink-0 flex-wrap items-center justify-end gap-[20px] border-t p-[20px]">
                            @if (($dialog['kind'] ?? 'error') === 'balance')
                                <button type="button" wire:click="closeDialog" class="mc-modal-outline inline-flex h-11 min-w-28 flex-1 items-center justify-center rounded-xl px-[20px] focus:outline-none focus:ring-0 sm:flex-none">Cancelar</button>
                                <button type="button" wire:click="confirmBalance" wire:loading.attr="disabled" wire:target="confirmBalance" class="mc-modal-primary inline-flex h-11 min-w-28 flex-1 items-center justify-center rounded-xl px-[20px] focus:outline-none focus:ring-0 sm:flex-none" data-testid="balance-confirm">Cuadrar</button>
                            @elseif (($dialog['kind'] ?? 'error') === 'confirm')
                                <button type="button" wire:click="closeDialog" class="mc-modal-outline inline-flex h-11 min-w-28 flex-1 items-center justify-center rounded-xl px-[20px] focus:outline-none focus:ring-0 sm:flex-none">Cancelar</button>
                                <button type="button" wire:click="confirmDelete" wire:loading.attr="disabled" wire:target="confirmDelete" class="mc-modal-primary inline-flex h-11 min-w-28 flex-1 items-center justify-center rounded-xl px-[20px] focus:outline-none focus:ring-0 sm:flex-none">Dar de baja</button>
                            @else
                                <button type="button" wire:click="closeDialog" class="mc-modal-primary inline-flex h-11 min-w-28 flex-1 items-center justify-center rounded-xl px-[20px] focus:outline-none focus:ring-0 sm:flex-none">Entendido</button>
                            @endif
                        </footer>
                    </div>
                </div>
            </div>
            @endif
        @endteleport
    @endif

</div>
