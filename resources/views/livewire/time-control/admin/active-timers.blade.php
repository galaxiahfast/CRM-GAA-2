{{-- Pestaña «Actividades en línea» del Cronómetro: una fila por persona con el cronómetro corriendo. Usa los estilos
     compartidos (dash-* y attn-results-*) de la pantalla que la contiene. --}}
<div wire:poll.3s.visible="refreshActiveTimers" class="min-w-0">
    <section aria-label="Actividades en línea">
        <div class="dash-head">
            <div class="min-w-0 flex-1">
                <h2 class="dash-h2">Personas con cronómetro activo</h2>
                <p class="dash-muted crono-oneline" title="La lista muestra qué está haciendo cada quien y cuánto lleva y se actualiza sola cada 3 segundos.">La lista muestra qué está haciendo cada quien y cuánto lleva y se actualiza sola cada 3 segundos.</p>
            </div>
        </div>

        <style>
            /* Tabla de actividades en línea; el globo muestra persona, actividad, cliente e intervalos completos */
            [data-attendance-admin] .attn-results-table.crono-online-table { min-width: 940px; }
            [data-attendance-admin] .attn-results-table.crono-online-table :is(th, td) { text-align: left; }
            [data-attendance-admin] .attn-results-table.crono-online-table :is(th, td).is-center { text-align: center; }
            [data-attendance-admin] .attn-results-table.crono-online-table tbody tr.attendance-row { cursor: pointer; }
            [data-attendance-admin] .crono-oneline { overflow: clip; overflow-clip-margin: 8px; text-overflow: ellipsis; white-space: nowrap; }
            /* La hora de fin y «en curso» ocupan lo mismo: todos los intervalos del globo quedan del mismo ancho */
            .attn-marks-balloon.crono-online-balloon .crono-end { display: inline-block; width: 75px; text-align: center; white-space: nowrap; }
            /* Siempre un solo renglón: lo que no cabe termina en «…» y completo sale en el globo */
            [data-attendance-admin] .crono-online-table .crono-cell { display: block; min-width: 0; overflow: clip; overflow-clip-margin: 6px; line-height: 15px; text-overflow: ellipsis; white-space: nowrap; }
            /* Globo con 20px de borde y 20px entre renglones; un texto que baja de renglón conserva esos 20px */
            .attn-marks-balloon.crono-online-balloon { pointer-events: none; }
            .attn-marks-balloon.crono-online-balloon :is(.crono-wrap, .attn-marks-balloon-list > span > span:last-child) { margin-block: -10px; line-height: 35px; overflow-wrap: anywhere; }
            .attn-marks-balloon.crono-online-balloon .attn-marks-balloon-list > span > span:last-child { text-align: right; }
        </style>

        @php
            $canCorrect = auth()->user()->can('correct-time-tracking');
            $headings = ['Persona', 'Actividad', 'Cliente', 'Intervalos', 'Tiempo', ...($canCorrect ? ['Acciones'] : [])];
            $rowBalloonState = view('livewire.time-control.admin.partials.row-balloon-state')->render();
            $peoplePagerList = view('livewire.time-control.admin.partials.people-page-list')->render();
            $perPage = 6;
            $pageCount = max(1, (int) ceil(count($activeTimers) / $perPage));
        @endphp

        <div class="flex flex-col gap-[20px]" wire:key="crono-online-{{ count($activeTimers) }}"
             x-data="{ page: 0, pages: {{ $pageCount }}, person: {}, maxWidth: 340, {{ $peoplePagerList }} {{ $rowBalloonState }} }" @scroll.window="open && close()">
            <div class="dash-card attn-results-card min-w-0 !p-0">
                <div class="attendance-scrollbar attn-results-scroll overflow-x-auto">
                    <table class="attn-results-table crono-online-table" aria-label="Personas con cronómetro activo">
                        <colgroup>
                            <col style="width: 23%;"><col style="width: 19%;"><col style="width: 18%;"><col style="width: 300px;"><col style="width: 115px;">
                            @if ($canCorrect)<col style="width: 222px;">@endif
                        </colgroup>
                        <thead>
                            <tr>
                                @foreach ($headings as $heading)
                                    <th scope="col" @class(['is-center' => ! in_array($heading, ['Persona', 'Actividad', 'Cliente'], true)])>{{ $heading }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($activeTimers as $timer)
                                @php
                                    $details = [
                                        'name' => $timer['name'],
                                        'activity' => $timer['activity'],
                                        'customer' => $timer['customer'],
                                        'intervals' => $timer['intervals'],
                                    ];
                                    $open = "\$dispatch('open-running-activity', { entryId: ".(int) $timer['id'].", tab: ";
                                @endphp
                                <tr wire:key="active-timer-{{ $timer['id'] }}" data-active-timer class="attendance-row" tabindex="0"
                                    x-show="page === {{ intdiv($loop->index, $perPage) }}" @if ($loop->index >= $perPage) style="display: none" @endif
                                    @if ($canCorrect) wire:click="{{ $open }}'edit' })" @keydown.enter.self="$el.click()" @endif @click="close()"
                                    @mouseenter="person = @js($details); show($el, $event)" @mouseleave="hide()"
                                    @mousemove="$event.target.closest('.crono-actions') ? close() : (open ? move($event) : (person = @js($details), show($el, $event)))"
                                    @focus="$el.matches(':focus-visible') && (person = @js($details), show($el))" @blur="hide()"
                                    aria-label="{{ $timer['name'] }}: {{ $timer['activity'] }}">
                                    <td>
                                        <div class="flex min-w-0 items-center gap-[20px]">
                                            <img src="{{ $timer['photo_url'] }}" alt="" class="dash-feed-avatar attn-person-avatar" loading="lazy">
                                            <span class="crono-cell flex-1">{{ $timer['name'] }}</span>
                                        </div>
                                    </td>
                                    <td><span class="crono-cell">{{ $timer['activity'] }}</span></td>
                                    <td><span class="crono-cell">{{ $timer['customer'] }}</span></td>
                                    <td class="is-center tabular-nums" data-balloon-anchor>
                                        {{-- Solo los dos intervalos más recientes, en una línea; todos salen en el globo --}}
                                        <div class="attn-mark-list">
                                            <span class="attn-mark-line">
                                                @foreach ($timer['recent'] as $mark)
                                                    <span>{!! preg_replace('/\d/', '<span class="attn-dg">$0</span>', e($mark)) !!}</span>
                                                @endforeach
                                            </span>
                                        </div>
                                    </td>
                                    <td class="is-center">
                                        {{-- Cada cifra ocupa el mismo ancho: el contador avanza sin mover nada --}}
                                        <span wire:ignore wire:key="active-elapsed-{{ $timer['id'] }}-{{ $showingDemoTimers ? 'demo' : md5(implode('|', $timer['marks'])) }}" class="whitespace-nowrap"
                                              x-data="{
                                                  seconds: {{ (int) $timer['elapsed_seconds'] }},
                                                  interval: null,
                                                  init() { this.interval = setInterval(() => this.seconds++, 1000) },
                                                  destroy() { clearInterval(this.interval) },
                                                  formatted() { return [Math.floor(this.seconds / 3600), Math.floor((this.seconds % 3600) / 60), this.seconds % 60].map(part => String(part).padStart(2, '0')).join(':'); },
                                                  digits() { return this.formatted().replace(/\d/g, digit => '<span class=attn-dg>' + digit + '</span>'); },
                                              }" x-html="digits()"></span>
                                    </td>
                                    @if ($canCorrect)
                                        <td class="is-center">
                                            <span class="crono-actions">
                                                <button type="button" wire:click.stop="{{ $open }}'edit' })" @click.stop="close()" @keydown.enter.stop class="crono-edit-btn focus:outline-none focus:ring-0" aria-label="Editar la actividad de {{ $timer['name'] }}" title="Editar la actividad">
                                                    <x-hugeicons-pencil-edit-02 class="h-[15px] w-[15px]" aria-hidden="true" />
                                                </button>
                                                <button type="button" wire:click.stop="{{ $open }}'pause' })" @click.stop="close()" @keydown.enter.stop class="crono-edit-btn focus:outline-none focus:ring-0" aria-label="Pausar la actividad de {{ $timer['name'] }}" title="Pausar el cronómetro">
                                                    <x-hugeicons-pause class="h-[15px] w-[15px]" aria-hidden="true" />
                                                </button>
                                                <button type="button" wire:click.stop="{{ $open }}'delete' })" @click.stop="close()" @keydown.enter.stop class="crono-edit-btn is-delete focus:outline-none focus:ring-0" aria-label="Eliminar la actividad de {{ $timer['name'] }}" title="Eliminar la actividad">
                                                    <x-hugeicons-delete-02 class="h-[15px] w-[15px]" aria-hidden="true" />
                                                </button>
                                            </span>
                                        </td>
                                    @endif
                                </tr>
                            @empty
                                <tr><td colspan="{{ count($headings) }}" class="attn-results-empty is-center">No hay cronómetros activos. Cuando alguien inicie una actividad aparecerá aquí automáticamente.</td></tr>
                            @endforelse
                        </tbody>
                        @if (count($activeTimers) > 0)
                            @php
                                $timers = collect($activeTimers);
                                $totals = [
                                    [$timers->pluck('user_id')->unique()->count(), 'persona', 'personas'],
                                    [$timers->pluck('activity')->unique()->count(), 'actividad', 'actividades'],
                                    [$timers->pluck('customer')->reject(fn (string $customer) => $customer === 'Sin cliente asignado')->unique()->count(), 'cliente', 'clientes'],
                                    [$timers->sum(fn (array $timer) => count($timer['intervals'])), 'intervalo', 'intervalos'],
                                ];
                                // En los ejemplos locales las horas se recalculan solas: ahí el contador no se reinicia
                                $totalsKey = md5($timers->map(fn (array $timer) => $timer['id'].($showingDemoTimers ? '' : ':'.implode('|', $timer['marks'])))->implode(';'));
                            @endphp
                            <tfoot>
                                <tr>
                                    @foreach ($totals as [$amount, $one, $many])
                                        <td @class(['is-center' => $loop->last])><span class="crono-cell">{{ $amount }} {{ $amount === 1 ? $one : $many }}</span></td>
                                    @endforeach
                                    <td class="is-center">
                                        {{-- Tiempo de todos juntos: avanza un segundo por cada cronómetro que corre --}}
                                        <span wire:ignore wire:key="active-total-{{ $totalsKey }}" class="whitespace-nowrap"
                                              x-data="{
                                                  seconds: {{ (int) $timers->sum('elapsed_seconds') }},
                                                  interval: null,
                                                  init() { this.interval = setInterval(() => this.seconds += {{ $timers->count() }}, 1000) },
                                                  destroy() { clearInterval(this.interval) },
                                                  formatted() { return [Math.floor(this.seconds / 3600), Math.floor((this.seconds % 3600) / 60), this.seconds % 60].map(part => String(part).padStart(2, '0')).join(':'); },
                                                  digits() { return this.formatted().replace(/\d/g, digit => '<span class=attn-dg>' + digit + '</span>'); },
                                              }" x-html="digits()"></span>
                                    </td>
                                    @if ($canCorrect)<td></td>@endif
                                </tr>
                            </tfoot>
                        @endif
                    </table>
                </div>
            </div>

            @if (count($activeTimers) > $perPage)
                @include('livewire.time-control.admin.partials.people-pager', ['pagerLabel' => 'Páginas de personas activas'])
            @endif

            <template x-teleport="body">
                <div x-show="open" x-cloak x-transition:enter="transition-opacity duration-100" x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100" @mouseenter="clearTimeout(timer)" @mouseleave="hide()" :style="style" :class="up ? 'is-up' : 'is-down'" class="attn-marks-balloon crono-online-balloon" role="tooltip">
                    <span class="crono-wrap" x-text="person.name"></span>
                    <span class="crono-wrap" x-text="person.activity"></span>
                    <span class="crono-wrap attn-marks-balloon-muted" x-text="person.customer"></span>
                    <span class="attn-marks-balloon-list" :class="(person.intervals || []).length > 6 && 'is-long'">
                        <template x-for="(interval, index) in (person.intervals || [])" :key="index">
                            <span><span x-html="'Intervalo ' + String(index + 1).replace(/\d/g, digit => '<span class=attn-dg>' + digit + '</span>')"></span><span x-html="interval.split(' – ').map(part => part.replace(/\d/g, digit => '<span class=attn-dg>' + digit + '</span>')).join(' – <span class=crono-end>') + '</span>'"></span></span>
                        </template>
                    </span>
                </div>
            </template>
        </div>
    </section>
</div>
