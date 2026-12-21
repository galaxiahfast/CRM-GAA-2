{{-- Historial del becario (Reloj Checador): una bitácora en lugar de la tabla del «Informe», para que las dos pestañas no se vean
     iguales. A la izquierda, cada corrección es una tarjeta (fecha completa, motivo, qué cambió y quién lo
     hizo); a la derecha, el periodo, el resumen en lista y las descargas en renglones. Usa el estado del Alpine que la envuelve
     (q, kind, range, matches…) y las variables del historial: $historyRows, $digits, $historyFilters, $changeHistory. --}}
@php
    $money = fn ($value) => '$'.number_format((float) $value, 2);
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
<div class="attn-own-history grid items-start gap-[50px] xl:grid-cols-[minmax(0,1fr)_440px]">
    <section aria-label="Historial de cambios" class="min-w-0" x-data="{
        page: 0,
        perPage: 5,
        init() { ['q', 'kind', 'range'].forEach(name => this.$watch(name, () => this.page = 0)); },
        get matching() { return this.owners.map((owner, index) => index).filter(index => this.matches(index)); },
        get pages() { return Math.max(1, Math.ceil(this.matching.length / this.perPage)); },
        onPage(index) { const position = this.matching.indexOf(index); return position >= this.page * this.perPage && position < (this.page + 1) * this.perPage; },
        {{ $peoplePagerList }}
    }">
        <div class="dash-head">
            <div class="min-w-0">
                <h2 class="dash-h2">Historial de cambios</h2>
                <p class="dash-muted">Cada corrección de tus jornadas, de la más reciente a la más antigua{{ $changeHistoryIsExample ? ' (ejemplo)' : '' }}.</p>
            </div>
            {{-- Filtro: deja solo los cambios de marcas, de pago por hora o de comida + bono --}}
            <div class="dash-meta relative" x-data="{ menu: false, labels: @js($historyFilters) }" @click.outside="menu = false" @keydown.escape="menu = false">
                <button type="button" @click="menu = ! menu" :aria-expanded="menu" aria-haspopup="listbox" title="Filtrar los cambios"
                        class="dash-chip inline-flex items-center gap-[10px] focus:outline-none focus:ring-0">
                    <span>Filtrar datos</span>
                    <span x-cloak x-show="kind !== 'all'" x-text="'· ' + labels[kind]"></span>
                    <svg class="h-[15px] w-[15px] transition-transform duration-200" :class="menu ? 'rotate-180' : ''" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="m6 9 6 6 6-6"/></svg>
                </button>
                <div x-cloak x-show="menu" class="attn-filter-menu is-own" role="listbox" aria-label="Filtrar los cambios">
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
                    <input type="search" x-model="q" autocomplete="off" placeholder="Buscar por fecha, motivo o quién lo cambió" class="dash-field w-full pl-[50px] pr-[20px] leading-none focus:ring-0">
                </label>
            @endif

            {{-- Bitácora: una tarjeta por corrección; cinco por página --}}
            @php
                // Globo de las marcas (el mismo de la tabla de «Informe»): con más de 4 marcas se ven 4 y «…»
                $markBalloon = view('livewire.time-control.admin.partials.row-balloon-state')->render();
            @endphp
            <ol class="attn-log" aria-label="Correcciones">
                @forelse ($historyRows as $change)
                    @php
                        $foodBefore = $change['bonus_before'];
                        $foodAndBonusBefore = $foodBefore === null && (float) $change['extra_bonus_before'] === 0.0 ? 'Sin valor' : $money((float) $foodBefore + $change['extra_bonus_before']);
                        // Cada bloque: [título, líneas nuevas, líneas anteriores, si cambió]
                        $logBlocks = [
                            ['Marcas / Chequeos', $change['marks_after'] === [] ? ['Sin marcas'] : $change['marks_after'], $change['marks_before'] === [] ? ['Sin marcas'] : $change['marks_before'], $change['marks_before'] !== $change['marks_after']],
                            ['Pago por hora', [$money($change['hourly_rate_after'])], [$money($change['hourly_rate_before'])], $change['hourly_rate_before'] !== $change['hourly_rate_after']],
                            ['Comida + bono', [$money($change['bonus_after'] + $change['extra_bonus_after'])], [$foodAndBonusBefore], $change['bonus_before'] !== $change['bonus_after'] || $change['extra_bonus_before'] !== $change['extra_bonus_after']],
                        ];
                    @endphp
                    <li class="attn-log-item" wire:key="attendance-log-{{ $loop->index }}-{{ md5($change['search'].$change['changed_at']) }}"
                        x-show="onPage({{ $loop->index }})" @if ($loop->index > 4) x-cloak @endif
                        :style="'--i: ' + (matching.indexOf({{ $loop->index }}) % perPage)">
                        <article class="dash-card attn-log-card" aria-label="Corrección del {{ $change['date_long'] }}">
                            {{-- Arriba: fecha y motivo a la izquierda; el tipo de cambio a la derecha, centrado en esa franja --}}
                            <header class="attn-log-head">
                                <span class="flex min-w-0 flex-1 flex-col gap-[20px]">
                                    <span class="attn-log-date">{!! $digits($change['date_long']) !!}</span>
                                    <p class="attn-log-reason">{{ $change['comment'] }}</p>
                                </span>
                                <span class="attn-log-tag">{{ $change['label'] }}</span>
                            </header>
                            <dl class="attn-log-grid">
                                @foreach ($logBlocks as [$blockTitle, $after, $before, $changed])
                                    @php
                                        // Marcas: máximo 4 por renglón; con más, «…» al final y el globo con todas al pasar el puntero
                                        $isMarks = $loop->first;
                                        $hasMore = $isMarks && (count($after) > 4 || ($changed && count($before) > 4));
                                    @endphp
                                    <div class="min-w-0">
                                        <dt>{{ $blockTitle }}</dt>
                                        <dd @if ($hasMore) class="attn-log-more" tabindex="0" x-data="{ {{ $markBalloon }} }" @mouseenter="show($el, $event)" @mousemove="open ? move($event) : show($el, $event)" @mouseleave="hide()"
                                            @focus="$el.matches(':focus-visible') && show($el)" @blur="hide()" @scroll.window="close()" @endif>
                                            <span class="attn-log-line" aria-label="{{ $blockTitle }} después: {{ implode(' · ', $after) }}">
                                                @foreach ($isMarks ? array_slice($after, 0, 4) : $after as $value)<span>{!! $digits($value) !!}</span>@endforeach
                                                @if ($isMarks && count($after) > 4)<span class="attn-mark-more" aria-hidden="true">…</span>@endif
                                            </span>
                                            {{-- Lo anterior, tachado; si no cambió se deja el renglón vacío para que todas las tarjetas midan igual --}}
                                            <span class="attn-log-line attn-log-old {{ $changed ? '' : 'is-same' }}" @if ($changed) aria-label="{{ $blockTitle }} antes: {{ implode(' · ', $before) }}" @else aria-hidden="true" @endif>
                                                @if ($changed)
                                                    @foreach ($isMarks ? array_slice($before, 0, 4) : $before as $value)<span>{!! $digits($value) !!}</span>@endforeach
                                                    @if ($isMarks && count($before) > 4)<span class="attn-mark-more" aria-hidden="true">…</span>@endif
                                                @else
                                                    <span>Sin cambio</span>
                                                @endif
                                            </span>
                                            @if ($hasMore)
                                                <template x-teleport="body">
                                                    <div x-show="open" x-cloak x-transition:enter="transition-opacity duration-100" x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100" @mouseenter="clearTimeout(timer)" @mouseleave="hide()" :style="style" :class="up ? 'is-up' : 'is-down'" class="attn-marks-balloon crono-balloon" role="tooltip">
                                                        <span class="attn-marks-balloon-muted">{{ $change['date_long'] }}</span>
                                                        @foreach (array_filter(['Ahora' => $after, 'Antes' => $changed ? $before : null]) as $balloonTitle => $balloonMarks)
                                                            <span class="attn-marks-balloon-muted">{{ $balloonTitle }}</span>
                                                            <span class="attn-marks-balloon-list {{ count($balloonMarks) > 8 ? 'is-long' : '' }}">
                                                                @foreach ($balloonMarks as $markIndex => $mark)
                                                                    <span class="{{ $markIndex % 2 === 0 ? 'attn-mark-in' : 'attn-mark-out' }}"><span>Marca {{ $markIndex + 1 }}</span><span>{!! $digits($mark) !!}</span></span>
                                                                @endforeach
                                                            </span>
                                                        @endforeach
                                                    </div>
                                                </template>
                                            @endif
                                        </dd>
                                    </div>
                                @endforeach
                            </dl>
                            <footer class="attn-log-foot">
                                Modificado por {{ $change['admin_name'] }} · {!! $digits($change['changed_long']) !!}@if ($change['changed_time']) a las {!! $digits($change['changed_time']) !!}@endif
                            </footer>
                        </article>
                    </li>
                @empty
                    <li class="dash-card attn-log-empty">Aún no hay cambios registrados. Las correcciones de tus jornadas aparecerán aquí.</li>
                @endforelse
                @if ($historyRows->isNotEmpty())
                    <li x-cloak x-show="matching.length === 0" class="dash-card attn-log-empty">Ningún cambio coincide con las fechas, la búsqueda o el filtro.</li>
                @endif
            </ol>

            @include('livewire.time-control.admin.partials.people-pager', ['pagerLabel' => 'Páginas de cambios'])
        </div>
    </section>

    <aside class="flex min-w-0 flex-col gap-[50px]" aria-label="Periodo, descargas y resumen">
        @include('livewire.time-control.admin.partials.attendance-period', ['periodClass' => 'attn-own-period', 'periodFilter' => true])

        <section aria-label="Descargar historial" class="min-w-0">
            <div class="dash-head dash-head-stack">
                <div class="min-w-0">
                    <h2 class="dash-h2">Descargar</h2>
                    <p class="dash-muted">Tus correcciones en PDF.</p>
                </div>
            </div>
            <div class="dash-feed">
                <button type="button" wire:click="exportChangeHistory" @disabled(empty($changeHistory)) class="dash-feed-row attn-own-download w-full text-left focus:outline-none focus:ring-0">
                    <span class="attn-own-download-icon" aria-hidden="true">
                        <svg class="h-[20px] w-[20px]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.6"><path stroke-linecap="round" stroke-linejoin="round" d="M7 3h7l5 5v13H7V3Zm7 0v5h5M10 13h6M10 17h6"/></svg>
                    </span>
                    <span class="flex min-w-0 flex-1 flex-col gap-[20px]">
                        <span class="attn-own-download-title">Historial completo</span>
                        <span class="attn-own-download-text">Todos tus cambios.</span>
                    </span>
                    <span class="attn-own-download-go">Descargar</span>
                </button>
                <button type="button" x-bind:disabled="! owners.some((owner, index) => matches(index))" @disabled(empty($changeHistory))
                        x-on:click="$wire.exportFilteredChangeHistory(owners.map((owner, index) => index).filter(index => matches(index)))"
                        class="dash-feed-row attn-own-download w-full text-left focus:outline-none focus:ring-0">
                    <span class="attn-own-download-icon" aria-hidden="true">
                        <svg class="h-[20px] w-[20px]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.6"><path stroke-linecap="round" stroke-linejoin="round" d="M3 5h18l-7 8v5l-4 2v-7L3 5z"/></svg>
                    </span>
                    <span class="flex min-w-0 flex-1 flex-col gap-[20px]">
                        <span class="attn-own-download-title">Historial filtrado</span>
                        <span class="attn-own-download-text">Lo que muestra la bitácora.</span>
                    </span>
                    <span class="attn-own-download-go">Descargar</span>
                </button>
            </div>
        </section>

        {{-- Resumen en lista (no en recuadros, como en «Informe»): cuenta lo que muestra la bitácora --}}
        <section aria-label="Resumen del historial" data-testid="own-history-summary" class="min-w-0">
            <div class="dash-head dash-head-stack">
                <div class="min-w-0">
                    <h2 class="dash-h2">Resumen</h2>
                    <p class="dash-muted">Lo que muestra la bitácora.</p>
                </div>
            </div>
            <div class="dash-feed attn-own-stats">
                @foreach ($historyStats as [$statLabel, $statExpression])
                    <div class="attn-own-stat" style="--i: {{ $loop->index }}">
                        <span>{{ $statLabel }}</span>
                        <span class="tabular-nums" x-html="String({{ $statExpression }}).replace(/[0-9]/g, digit => '<span class=attn-dg>' + digit + '</span>')"></span>
                    </div>
                @endforeach
            </div>
        </section>
    </aside>
</div>
