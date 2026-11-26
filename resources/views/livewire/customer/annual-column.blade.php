{{-- Avance del año: un botón por mes (tres por fila) con el mes, el porcentaje y una barra de avance. Al pasar el puntero se
     marca el borde y aparece la sombra (como las tarjetas de Inicio); al hacer clic el detalle pasa a ese mes, que va en negro.
     Debajo, el mes que se está viendo por servicio. --}}
<section aria-label="Avance del año" class="cd-annual">
    @if ($notFound)
        <p class="cd-muted">No se encontró al cliente.</p>
    @else
        @php
            $serviceIds = $customer->services->pluck('service_id')->unique()->values();
            // Con complementarias el cálculo puede pasar de 100: aquí se muestra como máximo 100%
            $valuesOf = fn (int $number) => $serviceIds->map(fn ($serviceId) => max(0, min(100, (int) ($percentages["{$customer->id}-{$serviceId}-{$number}"] ?? 0))));
            $averageOf = fn (int $number) => (int) round($valuesOf($number)->avg() ?? 0);
            $toneOf = fn (int $value) => $value === 0 ? 'red' : ($value >= 100 ? 'green' : 'amber');
            $complete = collect($months)->filter(fn ($month) => $serviceIds->isNotEmpty() && $averageOf((int) $month['number']) >= 100)->count();
            $current = collect($months)->firstWhere('number', (int) $currentMonth);
        @endphp
        <div class="min-w-0">
            <h2 class="cd-h2">Avance del año</h2>
            <p class="cd-muted">{{ $complete }} de 12 meses completos en {{ $selectedYear }}.</p>
        </div>

        @if ($serviceIds->isEmpty())
            <p class="cd-muted">No tiene servicios contratados.</p>
        @else
            <div class="cd-months">
                @foreach ($months as $month)
                    @php
                        $number = (int) $month['number'];
                        $average = $averageOf($number);
                        $isCurrent = (int) $currentMonth === $number;
                    @endphp
                    <button type="button" wire:key="annual-{{ $number }}" wire:click="pickMonth({{ $number }})" style="--m: {{ $loop->index }}" @class(['cd-month', 'is-on' => $isCurrent])
                        @if ($isCurrent) aria-current="true" @endif aria-label="{{ $month['name'] }}: {{ $average }}%" title="Ver {{ mb_strtolower($month['name']) }}">
                        <span class="cd-month-name">{{ mb_substr($month['name'], 0, 3) }}</span>
                        <span class="cd-month-value">{{ $average }}%</span>
                        <span class="cd-bar" aria-hidden="true"><i class="panel-tone-{{ $toneOf($average) }}" style="width: {{ $average }}%"></i></span>
                    </button>
                @endforeach
            </div>

            @if ($current)
                {{-- El mes que se ve, servicio por servicio: mismas tarjetas que los meses (sin recuadro alrededor) --}}
                <div class="cd-svc-block">
                    <p class="cd-svc-title">{{ $current['name'] }} por servicio</p>
                    <div class="cd-svc-grid">
                        @foreach ($serviceIds as $i => $serviceId)
                            @php
                                $value = $valuesOf((int) $current['number'])[$i];
                                $serviceName = $services[$serviceId]->service ?? 'Servicio';
                            @endphp
                            <div class="cd-month cd-static" style="--m: {{ 12 + $loop->index }}" title="{{ $serviceName }}: {{ $value }}%">
                                <span class="cd-month-name">{{ $serviceName }}</span>
                                <span class="cd-month-value">{{ $value }}%</span>
                                <span class="cd-bar" aria-hidden="true"><i class="panel-tone-{{ $toneOf($value) }}" style="width: {{ $value }}%"></i></span>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif
        @endif
    @endif
</section>
