@php
    $fmt = fn (int $seconds): string => sprintf('%03dh %02dm %02ds', intdiv(max(0, $seconds), 3600), intdiv(max(0, $seconds) % 3600, 60), max(0, $seconds) % 60);
    // Cada cifra ocupa el mismo ancho (la letra Poppins no es tabular), igual que en Cronómetro y Manager Control
    $digits = fn (string $text) => new \Illuminate\Support\HtmlString(preg_replace('/\d/', '<span class="prod-dg">$0</span>', e($text)));
    $longDate = fn (string $date): string => \Illuminate\Support\Carbon::parse($date)->locale('es')->translatedFormat('j \d\e F \d\e Y');
    // Becarios: fecha completa con el día de la semana («Miércoles 16 de diciembre de 2026»), como en su Reloj Checador
    $fullDate = fn (string $date): string => \Illuminate\Support\Str::ucfirst(\Illuminate\Support\Carbon::parse($date)->locale('es')->isoFormat('dddd D [de] MMMM [de] YYYY'));
    $hms = fn (int $seconds): string => sprintf('%02dh %02dm %02ds', intdiv(max(0, $seconds), 3600), intdiv(max(0, $seconds) % 3600, 60), max(0, $seconds) % 60);
    $messages = [
        'no_user' => 'Elige un colaborador para ver sus gráficas.',
        'no_employee' => $isAdmin ? 'Este usuario del CRM no tiene un colaborador de ManagerControl asignado.' : 'Tu usuario no tiene un colaborador de ManagerControl asignado.',
        'no_clock_id' => $isAdmin ? 'Este usuario no tiene ID del reloj checador. Asígnalo en Reloj Checador.' : 'Tu usuario no tiene ID del reloj checador asignado.',
        'error' => 'No se pudo consultar la información. Inténtalo de nuevo en unos minutos.',
    ];
    $sections = ['cron' => 'Cronómetro', 'clock' => 'Reloj Checador'] + ($mcAllowed ? ['mc' => 'Manager Control'] : []) + ['history' => 'Historial de consultas'];
    $person = $subject ? trim($subject->name.' '.($subject->last_name ?? '')) : null;
@endphp

@assets
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.7/dist/chart.umd.min.js"></script>
@endassets

{{-- Gráficos Generales con el diseño de Cronómetro, Reloj Checador y Manager Control: título de 30px con las pestañas a la
     derecha, botones de 47px, tarjetas con esquinas de 18px y 20px exactos. Una pestaña por fuente (con la misma persona y el
     mismo periodo) y el historial de consultas. --}}
<div
    data-panel
    data-attendance-admin
    data-general-charts
    class="relative isolate min-h-[calc(var(--app-dvh)-123px)] w-full min-w-0 text-[15px]"
>
    <x-panel-styles />
    @include('livewire.time-control.admin.partials.dash-styles')

    <style>
        /* Cada cifra ocupa el mismo ancho */
        [data-general-charts] .prod-dg { display: inline-block; width: 0.64em; text-align: center; }
        [data-general-charts] .attn-people-grid { grid-template-columns: repeat(4, minmax(0, 1fr)); }
        @media (max-width: 1100px) { [data-general-charts] .attn-people-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
        /* Colaboradores: las 3 filas miden lo mismo que una tarjeta (20 + foto de 40 o dos renglones de 15 con 20 entre ellos + 20 + bordes),
           también las de recuadros vacíos; en el teléfono (una columna) los vacíos se esconden */
        [data-general-charts] #gc-user .attn-people-grid { grid-auto-rows: minmax(92px, 1fr); }
        [data-general-charts] #gc-user .attn-people-grid .attn-person-card.is-empty { min-height: 92px; }
        [data-general-charts] .gc-card { display: flex; flex-direction: column; }
        /* Los botones de los apartados (Cronómetro, Reloj Checador…) al mismo nivel que el título y el subtítulo; solo en
           pantallas angostas bajan */
        @media (min-width: 1024px) { [data-general-charts] .dash-hero { flex-wrap: nowrap; } [data-general-charts] .dash-hero > nav { flex-shrink: 0; } }
        [data-general-charts] .gc-tabs { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 20px; padding: 20px; }
        [data-general-charts] :is(.gc-tablist, .gc-filters) { display: flex; flex-wrap: wrap; gap: 20px; }
        [data-general-charts] .gc-filters > * { width: 260px; max-width: 100%; }
        [data-general-charts] :is(.gc-filters, .gc-view) .panel-field { box-sizing: border-box; height: 47px; padding-top: 0; padding-bottom: 0; border-radius: 18px; }
        /* Medidas del módulo: 50px entre bloques, 20px dentro de cada uno y 15px entre botones juntos o entre un texto y su dato */
        [data-general-charts] :is(.gc-filters, .gc-view) .panel-field { gap: 15px; }
        /* Encabezado de la gráfica: los contadores van a la derecha y, si no caben, bajan; la descripción no se parte */
        [data-general-charts] .gc-chart-area { position: relative; display: flex; min-height: 460px; flex-direction: column; }
        [data-general-charts] .gc-pane { display: flex; min-height: 0; flex: 1; flex-direction: column; padding: 0 20px 20px; }
        /* El lienzo nunca ensancha la página: si la ventana se angosta, se recorta mientras la gráfica se vuelve a dibujar */
        [data-general-charts] .gc-canvas-box { position: relative; min-width: 0; min-height: 420px; flex: 1; overflow: hidden; }
        [data-general-charts] .gc-canvas-box canvas { position: absolute; inset: 0; }
        /* El tema oscuro general invierte los canvas; estas gráficas ya toman sus colores del tema, así que no se invierten */
        html.module-dark-theme [data-general-charts] .gc-canvas-box canvas { filter: none !important; }
        [data-general-charts] .gc-empty { position: absolute; inset: 0; display: flex; align-items: center; justify-content: center; pointer-events: none; }
        /* Aviso de «sin datos»: recuadro con el fondo de la tarjeta sobre la cuadrícula, 20px entre renglones */
        [data-general-charts] .gc-empty-box { display: flex; max-width: 360px; flex-direction: column; align-items: center; gap: 20px; padding: 30px 40px; border: 1px solid var(--panel-border); border-radius: 18px; background: var(--panel-surface); text-align: center; color: var(--dash-muted); }
        [data-general-charts] .gc-empty-title { font-weight: 600; color: var(--panel-text); }
        [data-general-charts] :is(.gc-empty-title, .gc-empty-text) { text-box: trim-both cap alphabetic; line-height: calc(.7em + 20px); }
        [data-general-charts] .gc-message { display: flex; flex: 1; align-items: center; justify-content: center; padding: 20px; text-align: center; color: var(--dash-muted); }
        /* Historial de consultas: celdas de 20px, un renglón por dato y todo centrado salvo la persona */
        [data-general-charts] .gc-history { min-width: 1240px; }
        [data-general-charts] .gc-history :is(th, td) { padding: 20px; text-align: center; vertical-align: middle; white-space: nowrap; }
        [data-general-charts] .gc-history tbody td:first-child:not([colspan]) { text-align: left; }
        [data-general-charts] .gc-history tbody tr:nth-child(even) { background: var(--dash-soft); }
        [data-general-charts] .gc-history .gc-stack { display: flex; min-width: 0; flex-direction: column; gap: 20px; }
        [data-general-charts] .gc-history .gc-clip { display: block; overflow: clip; overflow-clip-margin: 4px; text-overflow: ellipsis; }
        [data-general-charts] .gc-muted { color: var(--dash-muted); }
        @include('livewire.time-control.admin.partials.own-styles')
        /* Becarios: la bitácora de consultas reparte sus columnas por igual (Cronómetro, Reloj Checador y Manager Control) */
        [data-general-charts] .gc-own-history .attn-log-grid { grid-template-columns: repeat(var(--gc-cols, 3), minmax(0, 1fr)); }
        /* El periodo consultado puede ser largo: si no cabe, pasa a otro renglón con 20px entre líneas */
        [data-general-charts] .gc-own-history .attn-log-date.gc-own-period { white-space: normal; text-box: trim-both cap alphabetic; line-height: calc(.7em + 20px); }
        [data-general-charts] .gc-own-history .attn-log-date .prod-dg { font-weight: inherit; }
        /* Becarios: los recuadros con acción se tocan (cambian de fondo al pasar o enfocar; el borde sigue gris) */
        /* Becarios: los recuadros de resumen van a la derecha, debajo del periodo, en dos columnas */
        [data-general-charts] .gc-own .attn-own-summary { grid-template-columns: repeat(2, minmax(0, 1fr)); margin-top: 0; }
        [data-general-charts] .gc-own-box { width: 100%; text-align: left; font: inherit; color: inherit; cursor: pointer; transition: background-color 150ms ease; }
        [data-general-charts] .gc-own-box:is(:hover, :focus-visible) { background: var(--panel-hover); }
        /* Becarios: pestañas y filtros encima de la tarjeta; la tarjeta lleva solo la gráfica, con 20px alrededor, y crece hasta
           el alto del periodo para que «Detalle del día» y «Resumen» empiecen a la misma altura */
        [data-general-charts] .gc-own .gc-tabs { padding: 0; margin-bottom: 20px; }
        /* La vista y los dos filtros en un solo renglón de tres columnas iguales que llenan el ancho de la gráfica (en pantallas
           medianas ya no queda «Por día» sola arriba y los filtros sueltos debajo); en celular, una debajo de otra */
        [data-general-charts] .gc-own .gc-tabs { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 20px; }
        [data-general-charts] .gc-own .gc-filters { display: contents; }
        [data-general-charts] .gc-own :is(.gc-filters > *, .gc-view) { width: auto; min-width: 0; max-width: none; }
        @media (max-width: 639px) { [data-general-charts] .gc-own .gc-tabs { grid-template-columns: minmax(0, 1fr); } }
        [data-general-charts] .gc-own-chart > .gc-card { flex: 1 1 auto; }
        [data-general-charts] .gc-own .gc-chart-area { flex: 1 1 auto; min-height: 420px; }
        [data-general-charts] .gc-own .gc-pane { padding: 20px; }
        [data-general-charts] .gc-own .gc-canvas-box { min-height: 380px; }
        /* «Detalle del día»: el día en negritas y cada actividad con su cliente debajo; la fecha y el tiempo del día con 40px
           arriba y abajo */
        [data-general-charts] .attn-own-stat.gc-day-big { padding-top: 40px; padding-bottom: 40px; }
        /* Línea divisoria también debajo de «Tiempo del día»: las filas de actividades salen después de un <template>, así que
           la regla general «fila + fila» no las alcanza */
        [data-general-charts] .gc-day-list > template + .attn-own-stat { border-top: 1px solid var(--panel-border); }
        [data-general-charts] .gc-day-date { font-weight: 600; }
        [data-general-charts] .gc-day-date .prod-dg { font-weight: inherit; }
        [data-general-charts] .gc-day-flag { flex-shrink: 0; font-weight: 400; color: var(--dash-muted); }
        [data-general-charts] .gc-day-label { display: flex; min-width: 0; flex: 1; flex-direction: column; gap: 20px; }
        [data-general-charts] .gc-day-label > span { display: block; }
        [data-general-charts] :is(.gc-day-client, .gc-day-none) { color: var(--dash-muted); }
        [data-general-charts] .gc-day-more { width: 100%; font: inherit; color: #1e3a8a; font-weight: 600; cursor: pointer; text-align: left; }
        [data-general-charts] .gc-day-more:is(:hover, :focus-visible) { background: var(--panel-hover); }
        html.module-dark-theme [data-general-charts] .gc-day-more { color: #60a5fa; }
        /* Historial del becario: «Abrir en» con un enlace por fuente */
        [data-general-charts] .gc-open { display: flex; flex-wrap: wrap; align-items: center; column-gap: 20px; }
        [data-general-charts] .gc-open-link { font: inherit; font-weight: 600; color: #1e3a8a; cursor: pointer; text-box: trim-both cap alphabetic; }
        [data-general-charts] .gc-open-link:is(:hover, :focus-visible) { text-decoration: underline; text-underline-offset: 4px; }
        html.module-dark-theme [data-general-charts] .gc-open-link { color: #60a5fa; }
    </style>

    <div class="flex w-full flex-col gap-[50px] p-[20px] sm:p-[50px]">
        <section class="dash-hero">
            <div class="min-w-0">
                <h1 class="dash-title">Gráficos Generales</h1>
                <p class="dash-sub">{{ $isAdmin ? 'El tiempo del equipo en gráficas' : 'Tu tiempo en gráficas' }} · <ahref="{{ route('section.guide', 'panel-control') }}" title="Descargar la guía de Gráficos Generales en PDF" class="dash-link focus:outline-none focus:ring-0">Descargar guía PDF</a></p>
            </div>
            <nav class="dash-meta" aria-label="Secciones de las gráficas">
                @foreach ($sections as $sectionKey => $sectionLabel)
                    <button type="button" wire:click="showSection('{{ $sectionKey }}')" wire:key="gc-nav-{{ $sectionKey }}" @if ($section === $sectionKey) aria-current="page" @endif
                            class="dash-chip {{ $section === $sectionKey ? 'is-on' : '' }} focus:outline-none focus:ring-0">{{ $sectionLabel }}</button>
                @endforeach
            </nav>
        </section>

        @if ($historyFailed)
            <x-error-toast wire:key="gc-history-error-{{ $errorSeq }}" title="No se guardó la consulta" message="Las gráficas se muestran, pero esta consulta no quedó en el historial." />
        @endif
        @if ($queryMissing)
            <x-error-toast wire:key="gc-query-error-{{ $errorSeq }}" title="No se pudo abrir la consulta" message="Esa consulta ya no está en el historial." />
        @endif

        @if ($isAdmin && $section !== 'history')
            <section id="gc-user" wire:key="gc-user" aria-label="Colaboradores" class="min-w-0">
                <div class="dash-head">
                    <div class="min-w-0">
                        <h2 class="dash-h2">Colaboradores</h2>
                        <p class="dash-muted">Elige a una persona para ver sus gráficas.</p>
                    </div>
                </div>
                <div class="attn-people" wire:key="gc-people-{{ count($users) }}" x-data="{
                    q: '',
                    people: @js($users),
                    page: 0,
                    // 3 filas por página: 4 columnas (12 personas), o 2 columnas en pantallas angostas (6)
                    cols: 4,
                    get perPage() { return this.cols * 3; },
                    fit() { this.cols = window.matchMedia('(max-width: 1100px)').matches ? 2 : 4; },
                    init() {
                        this.fit();
                        // Empieza en la página de la persona elegida
                        const at = this.people.findIndex(person => person.value === @js($userId));
                        this.page = at > 0 ? Math.floor(at / this.perPage) : 0;
                        window.matchMedia('(max-width: 1100px)').addEventListener('change', () => { const first = this.page * this.perPage; this.fit(); this.page = Math.min(Math.floor(first / this.perPage), this.pages - 1); });
                    },
                    norm(text) { return String(text || '').toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, ''); },
                    get matches() { const words = this.norm(this.q).split(/\s+/).filter(Boolean); return this.people.filter(person => words.every(word => this.norm(person.label + ' ' + person.code).includes(word))); },
                    get pages() { return Math.max(1, Math.ceil(this.matches.length / this.perPage)); },
                    get shown() { return this.matches.slice(this.page * this.perPage, this.page * this.perPage + this.perPage); },
                    // Recuadros vacíos para completar las 3 filas: así la lista mide siempre lo mismo, aunque solo coincida una persona
                    get blanks() { return Math.max(0, this.perPage - this.shown.length); },
                    {{ view('livewire.time-control.admin.partials.people-page-list')->render() }}
                }">
                    <label class="relative block">
                        <span class="sr-only">Buscar colaborador</span>
                        <svg class="pointer-events-none absolute left-[20px] top-1/2 h-[15px] w-[15px] -translate-y-1/2 text-[var(--dash-muted)]" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="m21 21-4.35-4.35m2.35-5.65a8 8 0 1 1-16 0 8 8 0 0 1 16 0Z"/></svg>
                        <input type="search" x-model="q" @input="page = 0" autocomplete="off" placeholder="Buscar colaborador o ID..." class="dash-field w-full pl-[50px] pr-[20px] leading-none focus:ring-0">
                    </label>
                    <div class="attn-people-grid">
                        <template x-for="person in shown" :key="person.value">
                            <button type="button" @click="$wire.set('userId', person.value)" :class="$wire.userId === person.value ? 'is-on' : ''" :aria-pressed="$wire.userId === person.value" :title="person.label" class="attn-person-card focus:outline-none focus:ring-0">
                                <img :src="person.avatar" alt="" class="dash-feed-avatar attn-person-avatar" loading="lazy">
                                <span class="flex min-w-0 flex-1 flex-col gap-[20px] text-left">
                                    <span class="attn-person-current-name truncate" x-text="person.label"></span>
                                    <span class="attn-person-current-id truncate" x-text="person.code"></span>
                                </span>
                            </button>
                        </template>
                        <template x-for="blank in blanks" :key="'gc-blank-' + blank">
                            <span class="attn-person-card is-empty" aria-hidden="true"></span>
                        </template>
                    </div>
                    @include('livewire.time-control.admin.partials.people-pager', ['pagerLabel' => 'Páginas de colaboradores'])
                </div>
            </section>
        @endif

        @if ($section !== 'history')
            @php
                $title = $sections[$section];
                $tabs = $section === 'clock' ? ['day' => 'Por día', 'weeks' => 'Por semana'] : ['day' => 'Por día', 'clients' => 'Por cliente', 'activities' => 'Por actividad'];
                $paneNames = ['day' => 'de tiempo por día', 'weeks' => 'de tiempo por semana', 'clients' => 'de tiempo por cliente', 'activities' => 'de tiempo por actividad'];
            @endphp
            @if (! $isAdmin)
                @php
                    // Resumen del becario: lo que muestra la gráfica «Por día» (con su filtro de cliente y actividad)
                    $ok = $data['state'] === 'ok';
                    $dayValues = $ok ? ($data['day']['values'] ?? []) : [];
                    $dayTotal = $ok ? (int) ($data['day']['total'] ?? 0) : 0;
                    $daysWithTime = count(array_filter($dayValues, fn ($value) => $value > 0));
                    // Los domingos ya no vienen; los inhábiles sin tiempo tampoco cuentan como días del periodo
                    $dayOff = $ok ? ($data['day']['off'] ?? []) : [];
                    $offDays = count(array_filter(array_keys($dayValues), fn ($index) => ! empty($dayOff[$index]) && $dayValues[$index] === 0));
                    $workDays = count($dayValues) - $offDays;
                    $stat = fn ($value) => $ok ? $digits((string) $value) : '—';
                    $statTime = fn (int $seconds) => $ok ? $digits($hms($seconds)) : '—';
                    // Cada recuadro con acción la dice en «title»: elige un día de la gráfica (y lo abre en «Detalle del día») o
                    // cambia de pestaña. Los que recorren varios días avanzan uno por clic.
                    $toDay = fn (string $action, string $hint) => ['$dispatch(\'gc-day-action\', { action: \''.$action.'\' })', $hint];
                    $toTab = fn (string $tabKey, string $hint) => ['tab = \''.$tabKey.'\'', $hint];
                    $ownStats = $section === 'clock'
                        ? [
                            ['Tiempo total', $statTime($dayTotal), null],
                            ['Días con marcas', $stat($data['worked'] ?? 0), $toDay('worked', 'Recorre los días con marcas')],
                            ['Promedio por día', $statTime($daysWithTime ? intdiv($dayTotal, $daysWithTime) : 0), null],
                            ['Día con más tiempo', $statTime($dayValues ? max($dayValues) : 0), $toDay('max', 'Abre el día con más tiempo')],
                            ['Días por revisar', $stat($data['review'] ?? 0), $toDay('review', 'Recorre los días por revisar')],
                            ['Semanas', $stat(count($data['weeks']['labels'] ?? [])), $toTab('weeks', 'Muestra el tiempo por semana')],
                            ['Días del periodo', $stat($workDays), null],
                            ['Días sin marcas', $stat(max(0, $workDays - (int) ($data['worked'] ?? 0))), $toDay('empty', 'Recorre los días sin marcas')],
                        ]
                        : [
                            ['Tiempo total', $statTime($dayTotal), null],
                            ['Días con tiempo', $stat($daysWithTime), $toDay('worked', 'Recorre los días con tiempo')],
                            ['Promedio por día', $statTime($daysWithTime ? intdiv($dayTotal, $daysWithTime) : 0), null],
                            ['Día con más tiempo', $statTime($dayValues ? max($dayValues) : 0), $toDay('max', 'Abre el día con más tiempo')],
                            ['Clientes', $stat(count($data['clientOptions'] ?? [])), $toTab('clients', 'Muestra el tiempo por cliente')],
                            ['Actividades', $stat(count($data['activityOptions'] ?? [])), $toTab('activities', 'Muestra el tiempo por actividad')],
                            ['Días del periodo', $stat($workDays), null],
                            ['Días sin tiempo', $stat(max(0, $workDays - $daysWithTime)), $toDay('empty', 'Recorre los días sin tiempo')],
                        ];
                    // «Detalle del día»: empieza en el último día con tiempo (o el último del periodo)
                    $dayDates = $ok ? ($data['day']['isoDates'] ?? []) : [];
                    $lastWithTime = collect($dayValues)->filter(fn ($value) => $value > 0)->keys()->last();
                    $dayState = [
                        'dates' => $dayDates,
                        'labels' => array_map($fullDate, $dayDates),
                        'values' => $dayValues,
                        'review' => $data['day']['review'] ?? [],
                        'off' => $dayOff,
                        'details' => (object) ($ok ? ($data['details'] ?? []) : []),
                        'start' => $lastWithTime ?? max(0, count($dayDates) - 1),
                    ];
                @endphp
                {{-- Becarios: el diseño de su Reloj Checador, Inicio y Panel General, en dos renglones alineados. Arriba, la gráfica
                     (pestañas y filtros afuera de la tarjeta, como «Informe de clientes») crece hasta el alto del periodo; abajo,
                     «Detalle del día» y el resumen empiezan a la misma altura. En pantallas angostas va todo en una columna. --}}
                <section id="gc-{{ $section }}" aria-label="{{ $title }}" class="gc-own grid items-start gap-[50px] xl:grid-cols-[minmax(0,1fr)_440px]" x-data="{ tab: 'day', dayIso: null }" data-gc-pick wire:key="gc-section-{{ $section }}">
                    <div class="gc-own-chart flex min-w-0 flex-col xl:self-stretch">
                        <div class="dash-head">
                            <div class="min-w-0">
                                <h2 class="dash-h2">{{ $title }}</h2>
                                <p class="dash-muted">Del {{ $fullDate($from) }} al {{ $fullDate($to) }}@if ($section === 'mc' && ! empty($data['employee'])) · {{ $data['employee'] }}@endif</p>
                            </div>
                        </div>
                        @include('livewire.time-control.admin.partials.general-chart-card', ['ownLayout' => true])
                    </div>
                    <aside class="min-w-0" aria-label="Periodo">
                        @include('livewire.time-control.admin.partials.attendance-period', [
                            'ownMode' => true, 'periodClass' => 'attn-own-period', 'periodAction' => 'apply',
                            'periodButton' => 'Consultar periodo', 'periodNote' => 'Elige las fechas y consulta tus gráficas.',
                        ])
                    </aside>
                    @if ($ok && $dayDates)
                        @include('livewire.time-control.admin.partials.general-chart-day')
                    @endif
                    {{-- Siempre en la columna derecha, aunque no haya detalle del día --}}
                    <section aria-label="Resumen de {{ $title }}" class="min-w-0 xl:col-start-2">
                        <div class="dash-head dash-head-stack">
                            <div class="min-w-0">
                                <h2 class="dash-h2">Resumen</h2>
                                <p class="dash-muted">Toca un recuadro para explorarlo.</p>
                            </div>
                        </div>
                        <div class="attn-own-summary" data-testid="gc-own-summary">
                            @foreach ($ownStats as [$statLabel, $statValue, $statAction])
                                @if ($statAction && $ok)
                                    <button type="button" @click="{{ $statAction[0] }}" title="{{ $statAction[1] }}" class="dash-card attn-vcard attn-turn gc-own-box focus:outline-none focus:ring-0" style="--i: {{ $loop->index }}">
                                        <span class="attn-tile-label">{{ $statLabel }}</span>
                                        <span class="attn-tile-value">{{ $statValue }}</span>
                                    </button>
                                @else
                                    <div class="dash-card attn-vcard attn-turn" style="--i: {{ $loop->index }}">
                                        <span class="attn-tile-label" title="{{ $statLabel }}">{{ $statLabel }}</span>
                                        <span class="attn-tile-value">{{ $statValue }}</span>
                                    </div>
                                @endif
                            @endforeach
                        </div>
                    </section>
                </section>
            @else
            <section id="gc-{{ $section }}" aria-label="{{ $title }}" class="min-w-0" x-data="{ tab: 'day' }" wire:key="gc-section-{{ $section }}">
                <div class="dash-head dash-head-wrap">
                    <div class="min-w-0">
                        <h2 class="dash-h2">{{ $title }}</h2>
                        <p class="dash-muted">Del {{ $longDate($from) }} al {{ $longDate($to) }}@if ($section === 'mc' && ! empty($data['employee'])) · {{ $data['employee'] }}@elseif ($person) · {{ $person }}@endif</p>
                    </div>
                    <div class="dash-meta">
                        @if ($section === 'clock' && $data['state'] === 'ok')
                            <span class="dash-chip">Días con marcas: <span>{{ $digits((string) $data['worked']) }}</span></span>
                            <span class="dash-chip" title="Les falta alguna marca. En la gráfica por día se marcan con «Por revisar», o sin barra si no suman tiempo">Días por revisar: <span>{{ $digits((string) $data['review']) }}</span></span>
                        @endif
                        <span class="dash-chip">Total del periodo: <span class="whitespace-nowrap">{{ $digits($fmt($data['total'])) }}</span></span>
                    </div>
                </div>

                {{-- «Desde» y «Hasta» a un lado de su fecha (no encima), para que el periodo ocupe un solo renglón --}}
                <div class="mb-[20px] grid items-center gap-[20px] xl:grid-cols-[minmax(0,1fr)_minmax(0,1fr)_220px]">
                    @foreach (['from' => 'Desde', 'to' => 'Hasta'] as $dateProp => $dateLabel)
                        <div class="flex min-w-0 items-center gap-[20px]" wire:key="gc-date-{{ $dateProp }}">
                            <label for="gc-{{ $dateProp }}" class="dash-label shrink-0 whitespace-nowrap">{{ $dateLabel }}</label>
                            <div class="min-w-0 flex-1">
                                <x-date-picker input-id="gc-{{ $dateProp }}" model="{{ $dateProp }}" min="2000-01-01" :max="now()->addYear()->format('Y-m-d')" placeholder="Elige la fecha" />
                            </div>
                        </div>
                    @endforeach
                    <button type="button" wire:click="apply" wire:loading.attr="disabled" wire:target="apply" class="dash-primary focus:outline-none focus:ring-0">Consultar periodo</button>
                </div>

                @include('livewire.time-control.admin.partials.general-chart-card')
            </section>
            @endif
        @else
            @php
                $time = fn (?int $seconds) => $seconds === null ? '—' : $digits($fmt($seconds));
                $searches = array_map(fn ($row) => mb_strtolower($row['person'].' '.$row['code'].' '.$row['viewer'].' '.$row['when'].' '.$row['from'].' '.$row['to']), $history);
            @endphp
            @if (! $isAdmin)
                @php
                    // Becarios: bitácora de consultas (como el Historial de su Reloj Checador)
                    $parseDay = fn (string $date) => \Illuminate\Support\Carbon::createFromFormat('d/m/Y', $date);
                    $ownRows = array_map(function (array $row) use ($parseDay, $fullDate) {
                        $when = \Illuminate\Support\Carbon::createFromFormat('d/m/Y H:i', $row['when']);
                        $row['days'] = (int) $parseDay($row['from'])->diffInDays($parseDay($row['to'])) + 1;
                        $row['when_iso'] = $when->toDateString();
                        $row['when_long'] = $fullDate($when->toDateString());
                        $row['when_time'] = $when->format('H:i');
                        $row['from_long'] = $fullDate($parseDay($row['from'])->toDateString());
                        $row['to_long'] = $fullDate($parseDay($row['to'])->toDateString());

                        return $row;
                    }, $history);
                    $sources = ['cron' => 'Cronómetro', 'clock' => 'Reloj Checador'] + ($mcAllowed ? ['mc' => 'Manager Control'] : []);
                @endphp
                <div class="gc-own-history grid items-start gap-[50px] xl:grid-cols-[minmax(0,1fr)_440px]" wire:key="gc-history-{{ count($history) }}" x-data="{
                    q: '',
                    page: 0,
                    perPage: 5,
                    range: @js(['from' => $from, 'to' => $to]),
                    searches: @js(array_map(fn ($row) => mb_strtolower($row['from'].' '.$row['to'].' '.$row['when'].' '.$row['from_long'].' '.$row['to_long'].' '.$row['when_long']), $ownRows)),
                    whenIso: @js(array_column($ownRows, 'when_iso')),
                    whenLong: @js(array_column($ownRows, 'when_long')),
                    days: @js(array_column($ownRows, 'days')),
                    norm(text) { return String(text || '').toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, ''); },
                    matches(index) {
                        const words = this.norm(this.q).split(/\s+/).filter(Boolean);
                        const day = this.whenIso[index];
                        return words.every(word => this.norm(this.searches[index]).includes(word)) && (! this.range.from || day >= this.range.from) && (! this.range.to || day <= this.range.to);
                    },
                    get matching() { return this.searches.map((text, index) => index).filter(index => this.matches(index)); },
                    get pages() { return Math.max(1, Math.ceil(this.matching.length / this.perPage)); },
                    onPage(index) { const position = this.matching.indexOf(index); return position >= this.page * this.perPage && position < (this.page + 1) * this.perPage; },
                    get averageDays() { const list = this.matching; return list.length ? Math.round(list.reduce((sum, index) => sum + this.days[index], 0) / list.length) : 0; },
                    get longestDays() { return this.matching.reduce((most, index) => Math.max(most, this.days[index]), 0); },
                    init() { ['q', 'range'].forEach(name => this.$watch(name, () => this.page = 0)); },
                    {{ view('livewire.time-control.admin.partials.people-page-list')->render() }}
                }">
                    <section aria-label="Historial de consultas" class="min-w-0">
                        <div class="dash-head">
                            <div class="min-w-0">
                                <h2 class="dash-h2">Historial de consultas</h2>
                                <p class="dash-muted">Cada periodo que consultaste, con el tiempo que mostraba cada fuente.</p>
                            </div>
                        </div>
                        <div class="flex flex-col gap-[20px]">
                            @if ($history !== [])
                                <label class="relative block">
                                    <span class="sr-only">Buscar en el historial</span>
                                    <svg class="pointer-events-none absolute left-[20px] top-1/2 h-[15px] w-[15px] -translate-y-1/2 text-[var(--dash-muted)]" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="m21 21-4.35-4.35m2.35-5.65a8 8 0 1 1-16 0 8 8 0 0 1 16 0Z"/></svg>
                                    <input type="search" x-model="q" autocomplete="off" placeholder="Buscar por fecha" class="dash-field w-full pl-[50px] pr-[20px] leading-none focus:ring-0">
                                </label>
                            @endif
                            <ol class="attn-log" aria-label="Consultas">
                                @forelse ($ownRows as $row)
                                    <li class="attn-log-item" wire:key="gc-query-{{ $row['id'] }}" x-show="onPage({{ $loop->index }})" @if ($loop->index > 4) x-cloak @endif>
                                        <article class="dash-card attn-log-card" aria-label="Consulta del {{ $row['when_long'] }}">
                                            <header class="attn-log-head">
                                                <span class="flex min-w-0 flex-1 flex-col gap-[20px]">
                                                    <span class="attn-log-date gc-own-period">Del {{ $digits($row['from_long']) }} al {{ $digits($row['to_long']) }}</span>
                                                    <p class="attn-log-reason">Consultada el {{ $digits($row['when_long']) }} a las {{ $digits($row['when_time']) }}</p>
                                                </span>
                                                <span class="attn-log-tag">{{ $digits((string) $row['days']) }} {{ $row['days'] === 1 ? 'día' : 'días' }}</span>
                                            </header>
                                            <dl class="attn-log-grid" style="--gc-cols: {{ count($sources) }}">
                                                @foreach ($sources as $sourceKey => $sourceLabel)
                                                    <div class="min-w-0">
                                                        <dt>{{ $sourceLabel }}</dt>
                                                        <dd><span class="attn-log-line"><span>{{ $row[$sourceKey] === null ? 'Sin dato' : $digits($hms($row[$sourceKey])) }}</span></span></dd>
                                                    </div>
                                                @endforeach
                                            </dl>
                                            {{-- Vuelve a abrir este periodo en la gráfica de cada fuente --}}
                                            <footer class="attn-log-foot gc-open">
                                                <span>Abrir en</span>
                                                @foreach ($sources as $sourceKey => $sourceLabel)
                                                    <button type="button" wire:click="openQuery({{ $row['id'] }}, '{{ $sourceKey }}')" title="Ver este periodo en {{ $sourceLabel }}" class="gc-open-link focus:outline-none focus:ring-0">{{ $sourceLabel }}</button>
                                                @endforeach
                                            </footer>
                                        </article>
                                    </li>
                                @empty
                                    <li class="dash-card attn-log-empty">Todavía no hay consultas. Elige un periodo y presiona «Consultar periodo».</li>
                                @endforelse
                                @if ($history !== [])
                                    <li x-cloak x-show="matching.length === 0" class="dash-card attn-log-empty">Ninguna consulta coincide con las fechas o la búsqueda.</li>
                                @endif
                            </ol>
                            @include('livewire.time-control.admin.partials.people-pager', ['pagerLabel' => 'Páginas del historial'])
                        </div>
                    </section>

                    <aside class="flex min-w-0 flex-col gap-[50px]" aria-label="Periodo y resumen">
                        @include('livewire.time-control.admin.partials.attendance-period', [
                            'ownMode' => true, 'periodClass' => 'attn-own-period', 'periodFilter' => true,
                            'periodNote' => 'Elige las fechas y filtra tus consultas.',
                        ])
                        <section aria-label="Resumen del historial" data-testid="gc-own-history-summary" class="min-w-0">
                            <div class="dash-head dash-head-stack">
                                <div class="min-w-0">
                                    <h2 class="dash-h2">Resumen</h2>
                                    <p class="dash-muted">Lo que muestra la bitácora.</p>
                                </div>
                            </div>
                            <div class="dash-feed attn-own-stats">
                                @foreach ([['Consultas', 'matching.length'], ['Días por consulta', 'averageDays'], ['Periodo más largo', "longestDays + (longestDays === 1 ? ' día' : ' días')"], ['Última consulta', "matching.length ? whenLong[matching[0]] : 'Sin consultas'"]] as [$statLabel, $statExpression])
                                    <div class="attn-own-stat" style="--i: {{ $loop->index * 2 }}">
                                        <span>{{ $statLabel }}</span>
                                        <span class="tabular-nums" x-html="String({{ $statExpression }}).replace(/[0-9]/g, digit => '<span class=prod-dg>' + digit + '</span>')"></span>
                                    </div>
                                @endforeach
                            </div>
                        </section>
                    </aside>
                </div>
            @else
            <section aria-label="Historial de consultas" class="min-w-0" wire:key="gc-history-{{ count($history) }}" x-data="{
                q: '',
                page: 0,
                searches: @js($searches),
                subjects: @js(array_column($history, 'subject')),
                norm(text) { return String(text || '').toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, ''); },
                get matching() { const words = this.norm(this.q).split(/\s+/).filter(Boolean); return this.searches.map((text, index) => index).filter(index => words.every(word => this.norm(this.searches[index]).includes(word))); },
                get pages() { return Math.max(1, Math.ceil(this.matching.length / 5)); },
                get people() { return new Set(this.matching.map(index => this.subjects[index])).size; },
                onPage(index) { const position = this.matching.indexOf(index); return position >= this.page * 5 && position < (this.page + 1) * 5; },
                {{ view('livewire.time-control.admin.partials.people-page-list')->render() }}
            }">
                <div class="dash-head">
                    <div class="min-w-0">
                        <h2 class="dash-h2">Historial de consultas</h2>
                        <p class="dash-muted">Cada periodo consultado, con los totales que mostraba en ese momento.</p>
                    </div>
                </div>
                <div class="flex flex-col gap-[20px]">
                    @if ($history !== [])
                        <label class="relative block">
                            <span class="sr-only">Buscar en el historial</span>
                            <svg class="pointer-events-none absolute left-[20px] top-1/2 h-[15px] w-[15px] -translate-y-1/2 text-[var(--dash-muted)]" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="m21 21-4.35-4.35m2.35-5.65a8 8 0 1 1-16 0 8 8 0 0 1 16 0Z"/></svg>
                            <input type="search" x-model="q" @input="page = 0" autocomplete="off" placeholder="Buscar por persona, fecha o quién consultó" class="dash-field w-full pl-[50px] pr-[20px] leading-none focus:ring-0">
                        </label>
                    @endif
                    <div class="dash-card attn-results-card min-w-0 !p-0">
                        <div class="attendance-scrollbar overflow-x-auto">
                            <table class="attn-results-table gc-history">
                                <colgroup><col style="width: 28%;"><col style="width: 13%;"><col style="width: 14%;"><col style="width: 14%;"><col style="width: 14%;"><col style="width: 17%;"></colgroup>
                                <thead>
                                    <tr><th scope="col">Persona</th><th scope="col">Periodo</th><th scope="col">Cronómetro</th><th scope="col">Reloj Checador</th><th scope="col">Manager Control</th><th scope="col">Consultó</th></tr>
                                </thead>
                                <tbody>
                                    @forelse ($history as $row)
                                        <tr wire:key="gc-query-{{ $row['id'] }}" x-show="onPage({{ $loop->index }})" @if ($loop->index > 4) x-cloak @endif>
                                            <td>
                                                <div class="flex min-w-0 items-center gap-[20px]">
                                                    <img src="{{ $row['avatar'] }}" alt="" class="dash-feed-avatar attn-person-avatar" loading="lazy">
                                                    <span class="gc-stack flex-1"><span class="gc-clip" title="{{ $row['person'] }}">{{ $row['person'] }}</span><span class="gc-muted gc-clip">{{ $row['code'] }}</span></span>
                                                </div>
                                            </td>
                                            <td><span class="gc-stack"><span>{{ $digits($row['from']) }}</span><span>{{ $digits($row['to']) }}</span></span></td>
                                            <td>{{ $time($row['cron']) }}</td>
                                            <td>{{ $time($row['clock']) }}</td>
                                            <td>{{ $time($row['mc']) }}</td>
                                            <td><span class="gc-stack"><span class="gc-clip" title="{{ $row['viewer'] }}">{{ $row['viewer'] }}</span><span class="gc-muted">{{ $digits($row['when']) }}</span></span></td>
                                        </tr>
                                    @empty
                                        <tr><td colspan="6" class="gc-muted" style="text-align: center;">Todavía no hay consultas. Elige un periodo y presiona Consultar periodo.</td></tr>
                                    @endforelse
                                </tbody>
                                @if ($history !== [])
                                    <tfoot>
                                        <tr>
                                            <td x-text="people + (people === 1 ? ' persona' : ' personas')"></td>
                                            <td x-text="matching.length + (matching.length === 1 ? ' consulta' : ' consultas')"></td>
                                            <td colspan="4"></td>
                                        </tr>
                                    </tfoot>
                                @endif
                            </table>
                        </div>
                    </div>
                    @include('livewire.time-control.admin.partials.people-pager', ['pagerLabel' => 'Páginas del historial'])
                </div>
            </section>
            @endif
        @endif
    </div>
</div>
