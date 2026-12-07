@php
    $fmt = fn (int $seconds): string => sprintf('%03dh %02dm %02ds', intdiv(max(0, $seconds), 3600), intdiv(max(0, $seconds) % 3600, 60), max(0, $seconds) % 60);
    // Cada cifra ocupa el mismo ancho (la letra Poppins no es tabular), igual que en Cronómetro y Manager Control
    $digits = fn (string $text) => new \Illuminate\Support\HtmlString(preg_replace('/\d/', '<span class="prod-dg">$0</span>', e($text)));
    $longDate = fn (string $date): string => \Illuminate\Support\Carbon::parse($date)->locale('es')->translatedFormat('j \d\e F \d\e Y');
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
        [data-general-charts] .gc-card { display: flex; flex-direction: column; }
        [data-general-charts] .gc-tabs { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 20px; padding: 20px; }
        [data-general-charts] :is(.gc-tablist, .gc-filters) { display: flex; flex-wrap: wrap; gap: 20px; }
        [data-general-charts] .gc-filters > * { width: 260px; max-width: 100%; }
        [data-general-charts] .gc-filters .panel-field { box-sizing: border-box; height: 47px; padding-top: 0; padding-bottom: 0; border-radius: 18px; }
        /* Medidas del módulo: 50px entre bloques, 20px dentro de cada uno y 15px entre botones juntos o entre un texto y su dato */
        [data-general-charts] .gc-filters .panel-field { gap: 15px; }
        /* Encabezado de la gráfica: los contadores van a la derecha y, si no caben, bajan; la descripción no se parte */
        [data-general-charts] .gc-chart-area { position: relative; display: flex; min-height: 460px; flex-direction: column; }
        [data-general-charts] .gc-pane { display: flex; min-height: 0; flex: 1; flex-direction: column; padding: 0 20px 20px; }
        /* El lienzo nunca ensancha la página: si la ventana se angosta, se recorta mientras la gráfica se vuelve a dibujar */
        [data-general-charts] .gc-canvas-box { position: relative; min-width: 0; min-height: 420px; flex: 1; overflow: hidden; }
        [data-general-charts] .gc-canvas-box canvas { position: absolute; inset: 0; }
        /* El tema oscuro general invierte los canvas; estas gráficas ya toman sus colores del tema, así que no se invierten */
        html.module-dark-theme [data-general-charts] .gc-canvas-box canvas { filter: none !important; }
        [data-general-charts] .gc-empty { position: absolute; inset: 0; display: flex; align-items: center; justify-content: center; pointer-events: none; color: var(--dash-muted); }
        [data-general-charts] .gc-message { display: flex; flex: 1; align-items: center; justify-content: center; padding: 20px; text-align: center; color: var(--dash-muted); }
        /* Historial de consultas: celdas de 20px, un renglón por dato y todo centrado salvo la persona */
        [data-general-charts] .gc-history { min-width: 1240px; }
        [data-general-charts] .gc-history :is(th, td) { padding: 20px; text-align: center; vertical-align: middle; white-space: nowrap; }
        [data-general-charts] .gc-history tbody td:first-child:not([colspan]) { text-align: left; }
        [data-general-charts] .gc-history tbody tr:nth-child(even) { background: var(--dash-soft); }
        [data-general-charts] .gc-history .gc-stack { display: flex; min-width: 0; flex-direction: column; gap: 20px; }
        [data-general-charts] .gc-history .gc-clip { display: block; overflow: clip; overflow-clip-margin: 4px; text-overflow: ellipsis; }
        [data-general-charts] .gc-muted { color: var(--dash-muted); }
    </style>

    <div class="flex w-full flex-col gap-[50px] p-[20px] sm:p-[50px]">
        <section class="dash-hero">
            <div class="min-w-0">
                <h1 class="dash-title">Gráficos Generales</h1>
                <p class="dash-sub">Tiempo del Cronómetro, del Reloj Checador y de ManagerControl · <a href="{{ route('section.guide', 'panel-control') }}" title="Descargar la guía de Gráficos Generales en PDF" class="dash-link focus:outline-none focus:ring-0">Descargar guía PDF</a></p>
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
                    page: {{ intdiv((int) collect($users)->search(fn ($person) => $person['value'] === $userId), 8) }},
                    norm(text) { return String(text || '').toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, ''); },
                    get matches() { const words = this.norm(this.q).split(/\s+/).filter(Boolean); return this.people.filter(person => words.every(word => this.norm(person.label + ' ' + person.code).includes(word))); },
                    get pages() { return Math.max(1, Math.ceil(this.matches.length / 8)); },
                    get shown() { return this.matches.slice(this.page * 8, this.page * 8 + 8); },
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
            <section id="gc-{{ $section }}" aria-label="{{ $title }}" class="min-w-0" x-data="{ tab: 'day' }" wire:key="gc-section-{{ $section }}">
                <div class="dash-head dash-head-wrap">
                    <div class="min-w-0">
                        <h2 class="dash-h2">{{ $title }}</h2>
                        <p class="dash-muted">Del {{ $longDate($from) }} al {{ $longDate($to) }}@if ($section === 'mc' && ! empty($data['employee'])) · {{ $data['employee'] }}@elseif ($person) · {{ $person }}@endif</p>
                    </div>
                    <div class="dash-meta">
                        @if ($section === 'clock' && $data['state'] === 'ok')
                            <span class="dash-chip">Días con marcas: <span>{{ $digits((string) $data['worked']) }}</span></span>
                            <span class="dash-chip" title="Les falta alguna marca. En la gráfica por día se ven en gris, o sin barra si no suman tiempo">Días por revisar: <span>{{ $digits((string) $data['review']) }}</span></span>
                        @endif
                        <span class="dash-chip">Total del periodo: <span class="whitespace-nowrap">{{ $digits($fmt($data['total'])) }}</span></span>
                    </div>
                </div>

                <div class="mb-[20px] grid items-end gap-[20px] xl:grid-cols-[minmax(0,1fr)_minmax(0,1fr)_220px]">
                    @foreach (['from' => 'Desde', 'to' => 'Hasta'] as $dateProp => $dateLabel)
                        <div class="flex min-w-0 flex-col gap-[20px]" wire:key="gc-date-{{ $dateProp }}">
                            <label for="gc-{{ $dateProp }}" class="dash-label">{{ $dateLabel }}</label>
                            <x-date-picker input-id="gc-{{ $dateProp }}" model="{{ $dateProp }}" min="2000-01-01" :max="now()->addYear()->format('Y-m-d')" placeholder="Elige la fecha" />
                        </div>
                    @endforeach
                    <button type="button" wire:click="apply" wire:loading.attr="disabled" wire:target="apply" class="dash-primary focus:outline-none focus:ring-0">Consultar periodo</button>
                </div>

                <div class="dash-card gc-card min-w-0 !p-0">
                    <div class="gc-tabs">
                        <div class="gc-tablist" role="tablist" aria-label="Gráficas de {{ $title }}">
                            @foreach ($tabs as $tabKey => $tabLabel)
                                <button type="button" role="tab" @click="tab = '{{ $tabKey }}'" :aria-selected="tab === '{{ $tabKey }}' ? 'true' : 'false'" :class="tab === '{{ $tabKey }}' ? 'is-on' : ''" class="dash-chip focus:outline-none focus:ring-0">{{ $tabLabel }}</button>
                            @endforeach
                        </div>
                        @if ($section !== 'clock' && $data['state'] === 'ok')
                            <div x-show="tab === 'day'" class="gc-filters">
                                <x-panel-select id="gc-{{ $section }}-client" label="Cliente" property="{{ $section }}Client" searchable floating hover-scroll placeholder="Buscar cliente…"
                                    :options="array_merge([['value' => '', 'label' => 'Todos los clientes']], $data['clientOptions'])" />
                                <x-panel-select id="gc-{{ $section }}-activity" label="Actividad" property="{{ $section }}Activity" searchable floating hover-scroll placeholder="Buscar actividad…"
                                    :options="array_merge([['value' => '', 'label' => 'Todas las actividades']], $data['activityOptions'])" />
                            </div>
                        @endif
                    </div>
                    <div class="gc-chart-area">
                        @if ($data['state'] === 'ok')
                            @foreach (array_keys($tabs) as $paneKey)
                                <div x-show="tab === '{{ $paneKey }}'" class="gc-pane" wire:key="gc-pane-{{ $section }}-{{ $paneKey }}">
                                    <div wire:key="gc-{{ $section }}-{{ $paneKey }}-{{ md5(json_encode($data[$paneKey])) }}" wire:ignore x-data="generalChart(@js($data[$paneKey]))" class="gc-canvas-box">
                                        <canvas x-ref="canvas" role="img" aria-label="Gráfica {{ $paneNames[$paneKey] }}"></canvas>
                                        <p x-show="empty" class="gc-empty">Sin tiempo registrado en el periodo.</p>
                                    </div>
                                </div>
                            @endforeach
                        @elseif ($data['state'] === 'error')
                            <x-error-toast wire:key="gc-{{ $section }}-error-{{ $errorSeq }}" title="No se pudo consultar {{ $title }}" :message="$messages['error']" />
                            <div class="gc-message" role="status" data-testid="gc-{{ $section }}-message"></div>
                        @else
                            <div class="gc-message" role="status" data-testid="gc-{{ $section }}-message">
                                <p class="leading-[30px]">{{ $messages[$data['state']] ?? $messages['error'] }}</p>
                            </div>
                        @endif
                    </div>
                </div>
            </section>
        @else
            @php
                $time = fn (?int $seconds) => $seconds === null ? '—' : $digits($fmt($seconds));
                $searches = array_map(fn ($row) => mb_strtolower($row['person'].' '.$row['code'].' '.$row['viewer'].' '.$row['when'].' '.$row['from'].' '.$row['to']), $history);
            @endphp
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
    </div>
</div>
