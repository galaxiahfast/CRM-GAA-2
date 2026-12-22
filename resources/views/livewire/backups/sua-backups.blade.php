@php
    $bytes = static function (int $value): string {
        if ($value <= 0) return '0 B';
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $power = min((int) floor(log($value, 1024)), count($units) - 1);
        return number_format($value / (1024 ** $power), $power === 0 ? 0 : 1).' '.$units[$power];
    };
    // Cada cifra ocupa el mismo ancho (la letra Poppins no es tabular)
    $digits = fn (string $text) => new \Illuminate\Support\HtmlString(preg_replace('/\d/', '<span class="sua-dg">$0</span>', e($text)));
    $longDate = fn (?string $date): string => $date ? \Illuminate\Support\Str::ucfirst(\Illuminate\Support\Carbon::parse($date)->locale('es')->isoFormat('dddd D [de] MMMM [de] YYYY')) : 'Sin respaldos';
    $shortDate = fn (?string $date): string => $date ? \Illuminate\Support\Carbon::parse($date)->format('d/m/Y') : '—';
    $ago = function (?int $days): string {
        if ($days === null) return 'Sin respaldos';
        if ($days <= 0) return 'Hoy';
        if ($days === 1) return 'Ayer';
        return 'Hace '.$days.' días';
    };
    $statusText = ['ok' => 'Al día', 'stale' => 'Atrasado', 'empty' => 'Sin respaldos'];
    $initials = fn (string $name): string => collect(preg_split('/\s+/', trim($name)))->filter()->take(2)->map(fn ($word) => mb_substr($word, 0, 1))->implode('');
    $all = collect($machines);
    $stats = [
        ['Equipos', (string) $all->count()],
        ['Al día', (string) $all->where('status', 'ok')->count()],
        ['Atrasados', (string) $all->where('status', 'stale')->count()],
        ['Sin respaldos', (string) $all->where('status', 'empty')->count()],
        ['Respaldos', (string) $all->sum('count')],
        ['Espacio total', $bytes((int) $all->sum('bytes'))],
    ];
@endphp

{{-- Documentos › Respaldos de SUA, con el diseño de Inicio, Reloj Checador y Gráficos Generales: título de 30px, tarjetas
     con esquinas de 18px y 20px exactos. Arriba los equipos (una carpeta por persona) y abajo los respaldos del elegido. --}}
<div data-panel data-attendance-admin data-sua-backups class="relative isolate min-h-[calc(var(--app-dvh)-123px)] w-full min-w-0 text-[15px]">
    <x-panel-styles />
    @include('livewire.time-control.admin.partials.dash-styles')

    <style>
        [data-sua-backups] .sua-dg { display: inline-block; width: 0.64em; text-align: center; }
        [data-sua-backups] .sua-grid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 20px; }
        @media (max-width: 1279px) { [data-sua-backups] .sua-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
        @media (max-width: 767px) { [data-sua-backups] .sua-grid { grid-template-columns: minmax(0, 1fr); } }
        [data-sua-backups] .sua-avatar { display: grid; height: 50px; width: 50px; flex: none; place-items: center; border-radius: 9999px; background: var(--panel-text); color: var(--panel-surface); font-weight: 600; }
        [data-sua-backups] .sua-card-text { display: flex; min-width: 0; flex: 1; flex-direction: column; gap: 20px; }
        [data-sua-backups] .sua-card-text > span { display: block; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; line-height: 15px; }
        [data-sua-backups] .sua-name { font-weight: 600; }
        [data-sua-backups] :is(.sua-sub, .sua-folder, .sua-muted) { color: var(--dash-muted); }
        /* Estado: verde al día, rojo atrasado y gris sin respaldos */
        [data-sua-backups] .sua-state { display: inline-flex; flex: none; align-items: center; gap: 10px; white-space: nowrap; }
        [data-sua-backups] .sua-state::before { content: ''; height: 10px; width: 10px; border-radius: 9999px; background: currentColor; }
        [data-sua-backups] .sua-state.is-ok { color: var(--dash-green); }
        [data-sua-backups] .sua-state.is-stale { color: #dc2626; }
        [data-sua-backups] .sua-state.is-empty { color: var(--dash-muted); }
        html.module-dark-theme [data-sua-backups] .sua-state.is-stale { color: #f87171; }
        /* Tabla de respaldos: 20px en cada celda; en pantallas angostas se desplaza a los lados, nunca se corta */
        [data-sua-backups] .sua-table { width: 100%; min-width: 720px; table-layout: fixed; border-collapse: separate; border-spacing: 0; line-height: 15px; }
        [data-sua-backups] .sua-table :is(th, td) { padding: 20px; text-align: left; vertical-align: middle; }
        [data-sua-backups] .sua-table th { font-weight: 400; color: var(--dash-muted); }
        [data-sua-backups] .sua-table tbody td { border-top: 1px solid var(--panel-border); }
        [data-sua-backups] .sua-table tbody tr:hover { background: var(--panel-hover); }
        [data-sua-backups] .sua-file { display: flex; min-width: 0; flex-direction: column; gap: 20px; }
        [data-sua-backups] .sua-file > span { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        [data-sua-backups] .sua-download { font-weight: 600; color: var(--dash-green); }
        [data-sua-backups] .sua-download:is(:hover, :focus-visible) { text-decoration: underline; text-underline-offset: 4px; }
        [data-sua-backups] .sua-stat { display: flex; align-items: center; justify-content: space-between; gap: 20px; padding: 20px; line-height: 15px; }
        [data-sua-backups] .sua-stat + .sua-stat { border-top: 1px solid var(--panel-border); }
        [data-sua-backups] .sua-message { display: flex; flex-direction: column; gap: 20px; line-height: calc(.7em + 20px); }
    </style>

    <div class="flex w-full flex-col gap-[50px] p-[20px] sm:p-[50px]">
        <section class="dash-hero">
            <div class="min-w-0">
                <h1 class="dash-title">Respaldos de SUA</h1>
                <p class="dash-sub">Los respaldos de cada equipo en {{ $root }}</p>
            </div>
            <div class="dash-meta">
                <span class="dash-chip sua-muted">Leído a las {{ $digits(\Illuminate\Support\Carbon::parse($scannedAt)->timezone(config('app.timezone'))->format('H:i')) }}</span>
                <button type="button" wire:click="refresh" wire:loading.attr="disabled" wire:target="refresh" class="dash-chip focus:outline-none focus:ring-0">
                    <span wire:loading.remove wire:target="refresh">Actualizar</span>
                    <span wire:loading wire:target="refresh">Leyendo…</span>
                </button>
            </div>
        </section>

        @if (! $connected)
            <section class="dash-card sua-message" role="status" data-testid="sua-offline">
                <p class="dash-h2">No se encontró la carpeta de SUA</p>
                <p class="sua-muted">El servidor no puede leer {{ $root }}. Revisa que la carpeta exista en el equipo donde corre el CRM y que tenga permiso de lectura.</p>
            </section>
        @elseif ($machines === [])
            <section class="dash-card sua-message" role="status" data-testid="sua-empty">
                <p class="dash-h2">Todavía no hay equipos</p>
                <p class="sua-muted">Cada equipo debe tener su propia carpeta dentro de {{ $root }}, con el nombre de la persona.</p>
            </section>
        @else
            <div class="grid items-start gap-[50px] xl:grid-cols-[minmax(0,1fr)_440px]">
                <div class="flex min-w-0 flex-col gap-[50px]">
                    <section aria-label="Equipos" class="min-w-0" x-data="{
                        q: '',
                        names: @js(array_column($machines, 'name')),
                        norm(text) { return String(text || '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, ''); },
                        shows(index) { const words = this.norm(this.q).split(/\s+/).filter(Boolean); return words.every(word => this.norm(this.names[index]).includes(word)); },
                    }">
                        <div class="dash-head">
                            <div class="min-w-0">
                                <h2 class="dash-h2">Equipos</h2>
                                <p class="dash-muted">Cada carpeta es un equipo. Elige uno para ver sus respaldos.</p>
                            </div>
                        </div>
                        <div class="flex flex-col gap-[20px]">
                            @if (count($machines) > 6)
                                <label class="relative block">
                                    <span class="sr-only">Buscar equipo</span>
                                    <svg class="pointer-events-none absolute left-[20px] top-1/2 h-[15px] w-[15px] -translate-y-1/2 text-[var(--dash-muted)]" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="m21 21-4.35-4.35m2.35-5.65a8 8 0 1 1-16 0 8 8 0 0 1 16 0Z"/></svg>
                                    <input type="search" x-model="q" autocomplete="off" placeholder="Buscar equipo..." class="dash-field w-full pl-[50px] pr-[20px] leading-none focus:ring-0">
                                </label>
                            @endif
                            <div class="sua-grid" data-testid="sua-machines">
                                @foreach ($machines as $item)
                                    <button type="button" wire:key="sua-machine-{{ $item['key'] }}" x-show="shows({{ $loop->index }})" wire:click="selectMachine('{{ $item['key'] }}')"
                                        @if ($current && $current['key'] === $item['key']) aria-pressed="true" @else aria-pressed="false" @endif
                                        title="{{ $item['name'] }}" class="attn-person-card {{ $current && $current['key'] === $item['key'] ? 'is-on' : '' }} focus:outline-none focus:ring-0">
                                        <span class="sua-avatar" aria-hidden="true">{{ $initials($item['name']) }}</span>
                                        <span class="sua-card-text">
                                            <span class="sua-name">{{ $item['name'] }}</span>
                                            <span class="sua-sub">{{ $digits($item['count'].' '.($item['count'] === 1 ? 'respaldo' : 'respaldos').' · '.$ago($item['age_days'])) }}</span>
                                            <span class="sua-state is-{{ $item['status'] }}">{{ $statusText[$item['status']] }}</span>
                                        </span>
                                    </button>
                                @endforeach
                            </div>
                        </div>
                    </section>

                    @if ($current)
                        <section aria-label="Respaldos de {{ $current['name'] }}" class="min-w-0" data-testid="sua-backups" wire:key="sua-backups-{{ $current['key'] }}">
                            <div class="dash-head">
                                <div class="min-w-0">
                                    <h2 class="dash-h2">{{ $current['name'] }}</h2>
                                    <p class="dash-muted">Último respaldo: {{ $digits($longDate($current['last_date'])) }}</p>
                                </div>
                                <div class="dash-meta">
                                    <span class="dash-chip">{{ $digits($current['count'].' '.($current['count'] === 1 ? 'respaldo' : 'respaldos')) }}</span>
                                    <span class="dash-chip">{{ $digits($bytes($current['bytes'])) }}</span>
                                </div>
                            </div>
                            @if (! $current['readable'])
                                <p class="dash-card sua-muted" role="status">No se pudo leer toda la carpeta de este equipo; revisa sus permisos.</p>
                            @elseif ($current['backups'] === [])
                                <p class="dash-card sua-muted" role="status">Esta carpeta todavía no tiene respaldos.</p>
                            @else
                                <div class="dash-card min-w-0 !p-0">
                                    <div class="attendance-scrollbar overflow-x-auto">
                                        <table class="sua-table">
                                            <colgroup><col style="width: 22%;"><col><col style="width: 16%;"><col style="width: 16%;"></colgroup>
                                            <thead>
                                                <tr><th scope="col">Fecha</th><th scope="col">Archivo</th><th scope="col">Tamaño</th><th scope="col"><span class="sr-only">Descargar</span></th></tr>
                                            </thead>
                                            <tbody>
                                                @foreach ($current['backups'] as $backup)
                                                    <tr wire:key="sua-file-{{ $backup['token'] }}">
                                                        <td title="{{ $backup['date_source'] === 'name' ? 'Fecha del nombre del respaldo' : 'Fecha de modificación del archivo' }}">{{ $digits($shortDate($backup['date'])) }}</td>
                                                        <td>
                                                            <span class="sua-file">
                                                                <span title="{{ $backup['name'] }}">{{ $backup['name'] }}</span>
                                                                @if ($backup['folder'] !== '')
                                                                    <span class="sua-folder" title="{{ $backup['folder'] }}">{{ $backup['folder'] }}</span>
                                                                @endif
                                                            </span>
                                                        </td>
                                                        <td>{{ $digits($bytes($backup['bytes'])) }}</td>
                                                        <td><a href="{{ route('sua-backups.download', $backup['token']) }}" class="sua-download focus:outline-none focus:ring-0" title="Descargar {{ $backup['name'] }}">Descargar</a></td>
                                                    </tr>
                                                @endforeach
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                                @if ($current['truncated'])
                                    <p class="dash-muted">Se muestran los primeros {{ count($current['backups']) }} archivos de esta carpeta.</p>
                                @endif
                            @endif
                        </section>
                    @endif
                </div>

                <aside class="min-w-0" aria-label="Resumen">
                    <div class="dash-head">
                        <div class="min-w-0">
                            <h2 class="dash-h2">Resumen</h2>
                            <p class="dash-muted">Atrasado: sin respaldo en más de {{ $staleDays }} días.</p>
                        </div>
                    </div>
                    <div class="dash-feed" data-testid="sua-summary">
                        @foreach ($stats as [$label, $value])
                            <div class="sua-stat"><span>{{ $label }}</span><span>{{ $digits($value) }}</span></div>
                        @endforeach
                    </div>
                </aside>
            </div>
        @endif
    </div>
</div>
