{{-- Tarjeta de la gráfica de Gráficos Generales (pestañas Por día / Por cliente / Por actividad o Por semana, filtros y lienzo).
     La usan la vista del administrador y la del becario; necesita $section, $title, $tabs, $paneNames, $data, $messages y
     $errorSeq, y el estado Alpine «tab» de la sección que la incluye. Con $ownLayout (becarios) las pestañas y los filtros van
     afuera, encima de la tarjeta, como «Informe de clientes» del Panel General, y la tarjeta lleva solo la gráfica. --}}
@php $ownLayout = $ownLayout ?? false; @endphp
@unless ($ownLayout)
<div class="dash-card gc-card min-w-0 !p-0">
@endunless
    <div class="gc-tabs">
        @if ($ownLayout)
            {{-- Becarios: la vista (Por día, Por cliente…) es una lista como los filtros, para no llenar la barra de botones.
                 Sigue el estado Alpine «tab», así que también cambia al tocar un recuadro del resumen o una semana. --}}
            <div class="gc-view">
                <x-panel-select id="gc-{{ $section }}-view" label="Gráfica de {{ $title }}" selected="day" floating x-modelable="value" x-model="tab"
                    :options="collect($tabs)->map(fn ($tabLabel, $tabKey) => ['value' => $tabKey, 'label' => $tabLabel])->values()->all()" />
            </div>
        @else
            <div class="gc-tablist" role="tablist" aria-label="Gráficas de {{ $title }}">
                @foreach ($tabs as $tabKey => $tabLabel)
                    <button type="button" role="tab" @click="tab = '{{ $tabKey }}'" :aria-selected="tab === '{{ $tabKey }}' ? 'true' : 'false'" :class="tab === '{{ $tabKey }}' ? 'is-on' : ''" class="dash-chip focus:outline-none focus:ring-0">{{ $tabLabel }}</button>
                @endforeach
            </div>
        @endif
        @if ($section !== 'clock' && $data['state'] === 'ok')
            <div x-show="tab === 'day'" class="gc-filters">
                <x-panel-select id="gc-{{ $section }}-client" label="Cliente" property="{{ $section }}Client" searchable floating hover-scroll placeholder="Buscar cliente…"
                    :options="array_merge([['value' => '', 'label' => 'Todos los clientes']], $data['clientOptions'])" />
                <x-panel-select id="gc-{{ $section }}-activity" label="Actividad" property="{{ $section }}Activity" searchable floating hover-scroll placeholder="Buscar actividad…"
                    :options="array_merge([['value' => '', 'label' => 'Todas las actividades']], $data['activityOptions'])" />
            </div>
        @endif
    </div>
@if ($ownLayout)
<div class="dash-card gc-card min-w-0 !p-0">
@endif
    <div class="gc-chart-area">
        @if ($data['state'] === 'ok')
            @foreach (array_keys($tabs) as $paneKey)
                <div x-show="tab === '{{ $paneKey }}'" class="gc-pane" wire:key="gc-pane-{{ $section }}-{{ $paneKey }}">
                    <div wire:key="gc-{{ $section }}-{{ $paneKey }}-{{ md5(json_encode($data[$paneKey])) }}" wire:ignore x-data="generalChart(@js($data[$paneKey]))" class="gc-canvas-box">
                        <canvas x-ref="canvas" role="img" aria-label="Gráfica {{ $paneNames[$paneKey] }}"></canvas>
                        @if ($paneKey === 'day')
                            {{-- Periodos largos: solo se ven las semanas que caben (20px entre fecha y fecha) y se cambia con las flechas --}}
                            <button type="button" x-show="paged && ! empty" x-cloak @click="prev()" :disabled="! canPrev" :style="{ top: arrowTop + 'px' }" aria-label="Semanas anteriores" title="Semanas anteriores" class="dash-chip gc-day-arrow gc-page-arrow is-prev focus:outline-none focus:ring-0" :class="place === 'bottom' && 'is-bottom'">
                                <svg class="h-[15px] w-[15px]" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="m15 18-6-6 6-6"/></svg>
                            </button>
                            {{-- Abajo (celular o ventana angosta): entre las dos flechas, las fechas que se ven --}}
                            <span x-show="paged && ! empty && place === 'bottom'" x-cloak x-text="rangeText" :style="{ top: arrowTop + 'px' }" class="gc-page-range tabular-nums" aria-live="polite"></span>
                            <button type="button" x-show="paged && ! empty" x-cloak @click="next()" :disabled="! canNext" :style="{ top: arrowTop + 'px' }" aria-label="Semanas siguientes" title="Semanas siguientes" class="dash-chip gc-day-arrow gc-page-arrow is-next focus:outline-none focus:ring-0" :class="place === 'bottom' && 'is-bottom'">
                                <svg class="h-[15px] w-[15px]" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="m9 18 6-6-6-6"/></svg>
                            </button>
                        @endif
                        {{-- Sin datos en el periodo, o la gráfica no se pudo cargar: un aviso al centro, nunca la tarjeta en blanco --}}
                        <div x-show="empty || failed" class="gc-empty" role="status">
                            <div class="gc-empty-box">
                                <svg class="h-[30px] w-[30px]" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.6" d="M3 3v18h18M7 15l4-4 3 3 5-6"/></svg>
                                <p class="gc-empty-title" x-text="failed ? 'No se pudo cargar la gráfica' : 'No hay datos en este periodo'"></p>
                                <p class="gc-empty-text" x-text="failed ? 'Revisa tu conexión a internet y vuelve a cargar la página.' : 'Elige otras fechas en Periodo o cambia el filtro.'"></p>
                            </div>
                        </div>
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
