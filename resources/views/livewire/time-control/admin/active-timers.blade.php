{{-- Pestaña «Actividades en línea» del Cronómetro: una tarjeta por persona con el cronómetro corriendo. Usa los estilos
     compartidos (dash-*) de la pantalla que la contiene. --}}
<div wire:poll.3s.visible="refreshActiveTimers" class="min-w-0">
    <section aria-label="Actividades en línea">
        <div class="dash-head">
            <div class="min-w-0">
                <h2 class="dash-h2">Personas con cronómetro activo</h2>
                <p class="dash-muted">Qué está haciendo cada quien y cuánto lleva; la lista se actualiza sola cada 3 segundos.</p>
            </div>
            <div class="dash-meta">
                <span class="dash-chip inline-flex items-center gap-[10px]">
                    <span class="h-[10px] w-[10px] rounded-full bg-emerald-500" aria-hidden="true"></span>
                    {{ $showingDemoTimers ? 'Ejemplo local' : 'Sincronización activa' }}
                </span>
                <span class="dash-chip">{{ count($activeTimers) }} {{ count($activeTimers) === 1 ? 'persona activa' : 'personas activas' }}</span>
            </div>
        </div>

        <div class="grid grid-cols-[repeat(auto-fill,minmax(min(360px,100%),1fr))] gap-[20px]">
            @forelse ($activeTimers as $timer)
                @php
                    $details = [
                        'Puesto' => $timer['position'],
                        'Área' => $timer['area'],
                        'Jefe directo' => collect($timer['superiors'])->pluck('name')->join(', ') ?: 'Sin jefe asignado',
                        'Subordinados' => collect($timer['subordinates'])->pluck('name')->join(', ') ?: 'Sin subordinados directos',
                    ];
                @endphp
                <article wire:key="active-timer-{{ $timer['id'] }}" data-active-timer class="dash-card flex min-w-0 flex-col gap-[20px]">
                    <div class="flex min-w-0 items-center gap-[20px]">
                        @if ($timer['photo_url'])
                            <img src="{{ $timer['photo_url'] }}" alt="" class="dash-feed-avatar">
                        @else
                            <span class="dash-avatar" aria-hidden="true">{{ $timer['initials'] }}</span>
                        @endif
                        <span class="min-w-0 flex-1">
                            <span class="dash-t dash-card-title truncate" title="{{ $timer['name'] }}">{{ $timer['name'] }}</span>
                            <span class="dash-t dash-card-text truncate" title="{{ $timer['email'] }}">{{ $timer['email'] }}</span>
                        </span>
                    </div>

                    <div class="dash-card flex min-w-0 items-center gap-[20px]">
                        <span class="min-w-0 flex-1">
                            <span class="dash-t dash-card-title truncate" title="{{ $timer['activity'] }}">{{ $timer['activity'] }}</span>
                            <span class="dash-t dash-card-text truncate" title="{{ $timer['customer'] }}">{{ $timer['customer'] }}</span>
                        </span>
                        <span wire:ignore class="shrink-0 text-right"
                              x-data="{
                                  seconds: {{ (int) $timer['elapsed_seconds'] }},
                                  interval: null,
                                  init() { this.interval = setInterval(() => this.seconds++, 1000) },
                                  destroy() { clearInterval(this.interval) },
                                  formatted() { return [Math.floor(this.seconds / 3600), Math.floor((this.seconds % 3600) / 60), this.seconds % 60].map(part => String(part).padStart(2, '0')).join(':'); },
                              }">
                            <span class="dash-t dash-card-title tabular-nums" x-text="formatted()"></span>
                            <span class="dash-t dash-card-text">Desde {{ $timer['started_at'] }}</span>
                        </span>
                    </div>

                    <div class="grid grid-cols-2 gap-[20px]">
                        @foreach ($details as $label => $value)
                            <span class="min-w-0">
                                <span class="dash-t dash-card-title">{{ $label }}</span>
                                <span class="dash-t dash-card-text truncate" title="{{ $value }}">{{ $value }}</span>
                            </span>
                        @endforeach
                    </div>
                </article>
            @empty
                <div class="dash-card col-span-full flex flex-col items-center gap-[20px] py-[50px] text-center">
                    <span class="dash-t dash-card-title">No hay cronómetros activos</span>
                    <span class="dash-t dash-card-text !mt-0">Cuando alguien inicie una actividad aparecerá aquí automáticamente.</span>
                </div>
            @endforelse
        </div>
    </section>
</div>
