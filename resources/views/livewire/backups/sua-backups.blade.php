@php
    $bytes = static function (int $value): string {
        if ($value <= 0) return '0 B';
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $power = min((int) floor(log($value, 1024)), count($units) - 1);
        return number_format($value / (1024 ** $power), $power === 0 ? 0 : 1).' '.$units[$power];
    };
    // Cada cifra ocupa el mismo ancho (la letra Poppins no es tabular). Todo va dentro de un solo <span>: así, dentro de
    // una etiqueta flexible (con espacio entre sus elementos), las cifras no se separan entre sí.
    $digits = fn (string $text) => new \Illuminate\Support\HtmlString('<span class="sua-num">'.preg_replace('/\d/', '<span class="sua-dg">$0</span>', e($text)).'</span>');
    $longDate = fn (?string $date): string => $date ? \Illuminate\Support\Str::ucfirst(\Illuminate\Support\Carbon::parse($date)->locale('es')->isoFormat('dddd D [de] MMMM [de] YYYY')) : 'Sin respaldos';
    $shortDate = fn (?string $date): string => $date ? \Illuminate\Support\Carbon::parse($date)->format('d/m/Y') : '—';
    $dateTime = fn (string $value): string => \Illuminate\Support\Carbon::parse($value)->format('d/m/Y H:i');
    $ago = function (?int $days): string {
        if ($days === null) return 'Sin respaldos';
        if ($days <= 0) return 'Hoy';
        if ($days === 1) return 'Ayer';
        return 'Hace '.$days.' días';
    };
    $plural = fn (int $count, string $one, string $many): string => $count.' '.($count === 1 ? $one : $many);
    $statusText = ['ok' => 'Al día', 'stale' => 'Atrasado', 'empty' => 'Sin respaldos'];
    $accessText = ['full' => 'Correcto', 'partial' => 'Incompleto', 'none' => 'Sin acceso'];
    $initials = fn (string $name): string => collect(preg_split('/\s+/', trim($name)))->filter()->take(2)->map(fn ($word) => mb_substr($word, 0, 1))->implode('');
    $all = collect($machines);
    $totalBytes = (int) $all->sum('bytes');
    $fullAccess = $all->where('access', 'full')->count();
    $everyText = $readEvery % 60 === 0 ? $plural(intdiv($readEvery, 60), 'minuto', 'minutos') : $readEvery.' segundos';
    $stats = [
        ['Equipos', (string) $all->count()],
        ['Al día', (string) $all->where('status', 'ok')->count()],
        ['Atrasados', (string) $all->where('status', 'stale')->count()],
        ['Sin respaldos', (string) $all->where('status', 'empty')->count()],
        ['Respaldos', (string) $all->sum('count')],
        ['Peso total', $bytes($totalBytes)],
        ['Acceso correcto', $fullAccess.' de '.$all->count()],
        ['Último folio', $lastFolio ? \App\Models\SuaBackupFolio::code((int) $lastFolio) : '—'],
    ];
    $periodDate = fn (string $date): string => \Illuminate\Support\Carbon::parse($date)->locale('es')->isoFormat('dddd D [de] MMMM [de] YYYY');
    $monthName = fn (string $month): string => \Illuminate\Support\Str::ucfirst(\Illuminate\Support\Carbon::createFromFormat('!Y-m', $month)->locale('es')->isoFormat('MMMM [de] YYYY'));
    $folioCode = fn (?int $folio): string => $folio ? \App\Models\SuaBackupFolio::code($folio) : '—';
    // Color de cada movimiento del historial: rojo lo que hay que revisar, ámbar lo sustituido, verde lo que salió bien
    $eventTone = fn (string $type): string => match ($type) {
        'missing', 'folder_missing', 'rename_failed', 'denied', 'offline' => 'is-none',
        'changed' => 'is-partial',
        'renamed', 'added', 'restored', 'readable', 'online', 'usb_copy' => 'is-full',
        default => '',
    };
    $inside = fn (?string $path, string $machine): string => $path === null ? '' : ($machine !== '' && str_starts_with($path, $machine.'/') ? substr($path, strlen($machine) + 1) : $path);
    // Filas del resumen en orden alfabético (sin distinguir acentos ni mayúsculas)
    $stats = collect($stats)
        ->map(fn (array $row): array => [$row[0], $digits($row[1])])
        ->push(['Carpeta compartida', new \Illuminate\Support\HtmlString('<span class="sua-state '.($connected ? 'is-full">Conectada' : 'is-none">Sin acceso').'</span>')])
        ->sortBy(fn (array $row): string => \Illuminate\Support\Str::lower(\Illuminate\Support\Str::ascii($row[0])))
        ->values()
        ->all();
@endphp

{{-- Documentos › Respaldos de SUA, con el diseño de Inicio, Reloj Checador y Gráficos Generales: título de 30px, tarjetas
     con esquinas de 18px y 20px exactos. Arriba los usuarios (una carpeta por persona) con su último respaldo, peso y
     acceso; abajo los respaldos del elegido; a la derecha el resumen y la copia a USB (en preparación). --}}
<div data-panel data-attendance-admin data-sua-backups class="relative isolate min-h-[calc(var(--app-dvh)-123px)] w-full min-w-0 text-[15px]"
    wire:poll.{{ $readEvery }}s="poll">
    <x-panel-styles />
    @include('livewire.time-control.admin.partials.dash-styles')

    <style>
        [data-sua-backups] .sua-num { white-space: nowrap; }
        [data-sua-backups] .sua-dg { display: inline-block; width: 0.64em; text-align: center; }
        [data-sua-backups] .sua-avatar { display: grid; height: 40px; width: 40px; flex: none; place-items: center; border-radius: 9999px; background: var(--panel-text); color: var(--panel-surface); font-size: 13px !important; font-weight: 600; }
        [data-sua-backups] :is(.sua-muted, .sua-folder) { color: var(--dash-muted); }
        /* Estado y acceso, solo con el color del texto (sin punto): verde correcto, rojo atrasado o sin acceso, ámbar incompleto y gris sin respaldos */
        [data-sua-backups] .sua-state { display: inline-flex; flex: none; align-items: center; white-space: nowrap; }
        [data-sua-backups] .sua-state:is(.is-ok, .is-full) { color: var(--dash-green); }
        [data-sua-backups] .sua-state:is(.is-stale, .is-none) { color: #dc2626; }
        [data-sua-backups] .sua-state.is-partial { color: #b45309; }
        [data-sua-backups] .sua-state.is-empty { color: var(--dash-muted); }
        html.module-dark-theme [data-sua-backups] .sua-state:is(.is-stale, .is-none) { color: #f87171; }
        html.module-dark-theme [data-sua-backups] .sua-state.is-partial { color: #fbbf24; }
        /* Tablas: 20px en cada celda; en pantallas angostas se desplazan a los lados, nunca se cortan */
        [data-sua-backups] .sua-table { width: 100%; table-layout: fixed; border-collapse: separate; border-spacing: 0; line-height: 15px; }
        [data-sua-backups] .sua-table :is(th, td) { padding: 20px; text-align: left; vertical-align: middle; }
        [data-sua-backups] .sua-table th { font-weight: 400; color: var(--dash-muted); white-space: nowrap; }
        [data-sua-backups] .sua-table tbody td { border-top: 1px solid var(--panel-border); }
        /* Las tablas son solo blancas (o negras en el tema oscuro): ni el encabezado, ni las filas, ni el paso del cursor
           llevan gris. La fila elegida se marca con el nombre y las iniciales en azul fuerte. */
        [data-sua-backups] .sua-table :is(thead, tbody, tr, th, td) { background: transparent; }
        html.module-dark-theme #main-content [data-sua-backups] .sua-table :is(thead, tfoot, tbody, tr) { background: transparent !important; }
        [data-sua-backups] .sua-table-card { overflow: hidden; }
        /* Anchos pensados para que el contenido más largo de cada columna («● Sin respaldos», «22/12/2026 19:52»…) quepa
           dentro de sus 20px de margen: nunca toca la línea ni el borde de la tarjeta */
        [data-sua-backups] .sua-users { min-width: 1000px; }
        [data-sua-backups] .sua-users tbody tr { cursor: pointer; }
        [data-sua-backups] .sua-users tbody tr:focus { outline: none; }
        [data-sua-backups] .sua-users .sua-strong { transition: color 150ms ease; }
        [data-sua-backups] .sua-users .sua-avatar { transition: background-color 150ms ease; }
        [data-sua-backups] .sua-users tbody tr:is(:hover, :focus-visible, .is-on) .sua-strong { color: var(--panel-accent); }
        [data-sua-backups] .sua-users tbody tr.is-on .sua-avatar { background: var(--panel-accent); color: #fff; }
        html.module-dark-theme [data-sua-backups] .sua-users tbody tr.is-on .sua-avatar { color: #09090b; }
        [data-sua-backups] .sua-files { min-width: 1000px; }
        [data-sua-backups] .sua-history { min-width: 700px; }
        [data-sua-backups] .sua-history.is-all { min-width: 860px; }
        [data-sua-backups] td > .sua-line { display: block; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        [data-sua-backups] .sua-person { display: flex; min-width: 0; align-items: center; gap: 20px; }
        [data-sua-backups] .sua-path { overflow-wrap: anywhere; }
        [data-sua-backups] .sua-copy.is-done { border-color: var(--dash-green); color: var(--dash-green); }
        [data-sua-backups] .sua-stack { display: flex; min-width: 0; flex-direction: column; gap: 20px; }
        [data-sua-backups] :is(.sua-person, .sua-stack) > span:not(.sua-avatar):not(.sua-state) { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        [data-sua-backups] .sua-strong { font-weight: 600; }
        [data-sua-backups] .sua-download { font-weight: 600; color: var(--dash-green); }
        [data-sua-backups] .sua-download:is(:hover, :focus-visible) { text-decoration: underline; text-underline-offset: 4px; }
        [data-sua-backups] .sua-stat { display: flex; align-items: center; justify-content: space-between; gap: 20px; padding: 20px; line-height: 15px; }
        [data-sua-backups] .sua-stat + .sua-stat { border-top: 1px solid var(--panel-border); }
        [data-sua-backups] .sua-message { display: flex; flex-direction: column; gap: 20px; line-height: calc(.7em + 20px); }
        [data-sua-backups] .sua-usb-drive { display: flex; flex-direction: column; gap: 20px; padding: 20px; line-height: 15px; }
        /* Avisos de varios renglones: 20px entre renglones, igual que los textos del panel */
        [data-sua-backups] :is(p.sua-usb-drive, p.dash-card) { line-height: calc(.7em + 20px); }
        [data-sua-backups] .sua-usb-drive + .sua-usb-drive { border-top: 1px solid var(--panel-border); }
        [data-sua-backups] .sua-meter { height: 6px; overflow: hidden; border-radius: 9999px; background: var(--panel-hover); }
        [data-sua-backups] .sua-meter > span { display: block; height: 100%; border-radius: inherit; background: var(--panel-text); }
        [data-sua-backups] .dash-primary:disabled { cursor: not-allowed; }
        /* Menús de mes (respaldos) y de usuario (historial): mismo ancho, sin salirse en pantallas angostas */
        [data-sua-backups] .sua-picker { width: 300px; max-width: 100%; }
    </style>

    <div class="flex w-full flex-col gap-[50px] p-[20px] sm:p-[50px]">
        <section class="dash-hero">
            <div class="min-w-0">
                <h1 class="dash-title">Respaldos de SUA</h1>
                <p class="dash-sub">{{ $root }} · Se revisa cada {{ $everyText }} · <a href="{{ route('section.guide', 'respaldos-sua') }}" title="Descargar la guía de Respaldos de SUA en PDF" class="dash-link focus:outline-none focus:ring-0">Descargar guía PDF</a></p>
            </div>
            <div class="dash-meta">
                <nav class="contents" aria-label="Apartados de Respaldos de SUA">
                    @foreach (['respaldos' => 'Respaldos', 'historial' => 'Historial'] as $sectionKey => $sectionLabel)
                        <button type="button" wire:click="showSection('{{ $sectionKey }}')" wire:key="sua-nav-{{ $sectionKey }}" @if ($section === $sectionKey) aria-current="page" @endif
                                class="dash-chip {{ $section === $sectionKey ? 'is-on' : '' }} focus:outline-none focus:ring-0"><span>{{ $sectionLabel }}</span></button>
                    @endforeach
                </nav>
                <span class="dash-chip sua-muted" title="Última vez que se leyó la carpeta compartida"><span>Revisado a las {{ $digits(\Illuminate\Support\Carbon::parse($scannedAt)->timezone(config('app.timezone'))->format('H:i')) }}</span></span>
                <button type="button" wire:click="refresh" wire:loading.attr="disabled" wire:target="refresh" class="dash-chip focus:outline-none focus:ring-0">
                    <span wire:loading.remove wire:target="refresh">Actualizar</span>
                    <span wire:loading wire:target="refresh">Revisando…</span>
                </button>
            </div>
        </section>

        @if ($section === 'respaldos')
        <div class="grid items-start gap-[50px] xl:grid-cols-[minmax(0,1fr)_400px]" wire:key="sua-section-respaldos">
            <div class="flex min-w-0 flex-col gap-[50px]">
                @if (! $connected)
                    <section class="dash-card sua-message" role="status" data-testid="sua-offline">
                        <p class="dash-h2">No se pudo acceder a la carpeta de SUA</p>
                        <p class="sua-muted">El CRM no puede leer {{ $root }}. Revisa que el servidor esté encendido, que la carpeta siga compartida y que el equipo del CRM tenga permiso para leer y cambiar nombres.</p>
                    </section>
                @elseif ($machines === [])
                    <section class="dash-card sua-message" role="status" data-testid="sua-empty">
                        <p class="dash-h2">Todavía no hay equipos</p>
                        <p class="sua-muted">Cada equipo debe tener su propia carpeta dentro de {{ $root }}, con el nombre de la persona.</p>
                    </section>
                @else
                    <section aria-label="Usuarios" class="min-w-0" x-data="{
                        q: '',
                        names: @js(array_column($machines, 'name')),
                        norm(text) { return String(text || '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, ''); },
                        shows(index) { const words = this.norm(this.q).split(/\s+/).filter(Boolean); return words.every(word => this.norm(this.names[index]).includes(word)); },
                    }">
                        <div class="dash-head">
                            <div class="min-w-0">
                                <h2 class="dash-h2">Usuarios</h2>
                                <p class="dash-muted">Cada carpeta es el equipo de una persona. Elige una fila para ver sus respaldos.</p>
                            </div>
                        </div>
                        <div class="flex flex-col gap-[20px]">
                            @if (count($machines) > 6)
                                <label class="relative block">
                                    <span class="sr-only">Buscar usuario</span>
                                    <svg class="pointer-events-none absolute left-[20px] top-1/2 h-[15px] w-[15px] -translate-y-1/2 text-[var(--dash-muted)]" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="m21 21-4.35-4.35m2.35-5.65a8 8 0 1 1-16 0 8 8 0 0 1 16 0Z"/></svg>
                                    <input type="search" x-model="q" autocomplete="off" placeholder="Buscar usuario..." class="dash-field w-full pl-[50px] pr-[20px] leading-none focus:ring-0">
                                </label>
                            @endif
                            <div class="dash-card sua-table-card min-w-0 !p-0">
                                <div class="attendance-scrollbar overflow-x-auto">
                                    <table class="sua-table sua-users" data-testid="sua-users">
                                        <colgroup><col><col style="width: 17%;"><col style="width: 12%;"><col style="width: 11%;"><col style="width: 14%;"><col style="width: 16%;"></colgroup>
                                        <thead>
                                            <tr><th scope="col">Usuario</th><th scope="col">Último respaldo</th><th scope="col">Respaldos</th><th scope="col">Peso</th><th scope="col">Acceso</th><th scope="col">Estado</th></tr>
                                        </thead>
                                        <tbody>
                                            @foreach ($machines as $item)
                                                @php $on = $current && $current['key'] === $item['key']; @endphp
                                                <tr wire:key="sua-user-{{ $item['key'] }}" x-show="shows({{ $loop->index }})" tabindex="0" role="button" aria-pressed="{{ $on ? 'true' : 'false' }}"
                                                    wire:click="selectMachine('{{ $item['key'] }}')" @keydown.enter.prevent="$wire.selectMachine('{{ $item['key'] }}')" @keydown.space.prevent="$wire.selectMachine('{{ $item['key'] }}')"
                                                    class="{{ $on ? 'is-on' : '' }}">
                                                    <td>
                                                        <span class="sua-person" title="{{ $item['path'] }}">
                                                            <span class="sua-avatar" aria-hidden="true">{{ $initials($item['name']) }}</span>
                                                            <span class="sua-strong" title="{{ $item['name'] }} · {{ $item['path'] }}">{{ $item['name'] }}</span>
                                                        </span>
                                                    </td>
                                                    <td>
                                                        <span class="sua-stack">
                                                            <span>{{ $digits($shortDate($item['last_date'])) }}</span>
                                                            <span class="sua-muted">{{ $digits($ago($item['age_days'])) }}</span>
                                                        </span>
                                                    </td>
                                                    <td>{{ $digits((string) $item['count']) }}</td>
                                                    <td>{{ $digits($bytes($item['bytes'])) }}</td>
                                                    <td><span class="sua-state is-{{ $item['access'] }}" @if ($item['denied'] !== []) title="Sin acceso: {{ implode(', ', $item['denied']) }}" @endif>{{ $accessText[$item['access']] }}</span></td>
                                                    <td><span class="sua-state is-{{ $item['status'] }}">{{ $statusText[$item['status']] }}</span></td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </section>

                    @if ($loose !== [])
                        <section class="dash-card sua-message" role="status" data-testid="sua-loose">
                            <p class="dash-h2">{{ count($loose) === 1 ? 'Hay un respaldo suelto en la raíz' : 'Hay '.count($loose).' respaldos sueltos en la raíz' }}</p>
                            <p class="sua-muted">No es de ningún usuario porque está fuera de las carpetas de las personas, en {{ $root }}. Muévelo a la carpeta de quien lo hizo para verlo aquí y poder descargarlo.</p>
                            @foreach ($loose as $file)
                                <p>{{ $file['name'] }} · {{ $digits($bytes($file['bytes'])) }} · {{ $digits($dateTime($file['modified_at'])) }}</p>
                            @endforeach
                        </section>
                    @endif

                    @if ($current)
                        <section aria-label="Respaldos de {{ $current['name'] }}" class="min-w-0" data-testid="sua-backups" wire:key="sua-backups-{{ $current['key'] }}">
                            <div class="dash-head">
                                <div class="min-w-0">
                                    <h2 class="dash-h2">{{ $current['name'] }}</h2>
                                    <p class="dash-muted">Último respaldo: {{ $digits($longDate($current['last_date'])) }}</p>
                                    <p class="dash-muted sua-path" data-testid="sua-path">Carpeta: {{ $current['path'] }}</p>
                                </div>
                                <div class="dash-meta" x-data="{
                                    done: false,
                                    async copy(text) {
                                        try { await navigator.clipboard.writeText(text) } catch (e) {
                                            const area = Object.assign(document.createElement('textarea'), { value: text });
                                            area.style.position = 'fixed'; area.style.opacity = '0';
                                            document.body.appendChild(area); area.select(); document.execCommand('copy'); area.remove();
                                        }
                                        this.done = true; clearTimeout(this.timer); this.timer = setTimeout(() => this.done = false, 2000);
                                    },
                                }">
                                    @if (count($months) > 0)
                                        <x-panel-select id="sua-month" label="Mes de los respaldos" property="month" marked floating
                                            :options="collect($months)->map(fn ($item) => ['value' => $item['value'], 'label' => $monthName($item['value']).' · '.$plural($item['count'], 'respaldo', 'respaldos')])->all()"
                                            class="sua-picker" />
                                    @endif
                                    <button type="button" class="dash-chip sua-copy focus:outline-none focus:ring-0" :class="done && 'is-done'" @click="copy(@js($current['path']))" title="Copiar la ruta de la carpeta">
                                        <span x-text="done ? 'Ruta copiada' : 'Copiar ruta'">Copiar ruta</span>
                                    </button>
                                    <span class="dash-chip">{{ $digits($plural($current['count'], 'respaldo', 'respaldos')) }}</span>
                                    <span class="dash-chip">{{ $digits($bytes($current['bytes'])) }}</span>
                                </div>
                            </div>
                            <div class="flex flex-col gap-[20px]">
                                @if ($current['access'] === 'none')
                                    <p class="dash-card sua-muted" role="status">No se pudo abrir la carpeta de este usuario: revisa sus permisos en el servidor.</p>
                                @elseif ($current['access'] === 'partial')
                                    <p class="dash-card sua-muted" role="status">No se pudieron abrir {{ $plural(count($current['denied']), 'carpeta', 'carpetas') }}: {{ implode(', ', $current['denied']) }}. Lo demás sí se leyó.</p>
                                @endif
                                @if ($current['access'] !== 'none' && $current['backups'] === [])
                                    <p class="dash-card sua-muted" role="status">Esta carpeta todavía no tiene respaldos.</p>
                                @elseif ($current['backups'] !== [])
                                    <div class="dash-card sua-table-card min-w-0 !p-0">
                                        <div class="attendance-scrollbar overflow-x-auto">
                                            <table class="sua-table sua-files">
                                                <colgroup><col style="width: 13%;"><col style="width: 11%;"><col style="width: 16%;"><col><col style="width: 11%;"><col style="width: 17%;"><col style="width: 12%;"></colgroup>
                                                <thead>
                                                    <tr><th scope="col">Fecha</th><th scope="col">Folio</th><th scope="col">Empresa</th><th scope="col">Archivo</th><th scope="col">Peso</th><th scope="col">Modificado</th><th scope="col"><span class="sr-only">Descargar</span></th></tr>
                                                </thead>
                                                <tbody>
                                                    @foreach ($monthBackups as $backup)
                                                        <tr wire:key="sua-file-{{ $backup['token'] }}">
                                                            <td title="{{ $backup['date_source'] === 'name' ? 'Fecha del nombre del respaldo' : 'Fecha de modificación del archivo' }}">{{ $digits($shortDate($backup['date'])) }}</td>
                                                            <td class="{{ $backup['folio'] ? '' : 'sua-muted' }}" title="{{ $backup['folio'] ? 'Folio que le puso el CRM al renombrarlo' : 'Todavía sin folio' }}">{{ $digits($folioCode($backup['folio'])) }}</td>
                                                            <td><span class="sua-line {{ $backup['company'] ? '' : 'sua-muted' }}" title="{{ $backup['company'] ?? 'Sin carpeta de empresa' }}">{{ $backup['company'] ?? '—' }}</span></td>
                                                            <td>
                                                                <span class="sua-stack">
                                                                    <span title="{{ $current['path'].DIRECTORY_SEPARATOR.($backup['folder'] !== '' ? str_replace('/', DIRECTORY_SEPARATOR, $backup['folder']).DIRECTORY_SEPARATOR : '').$backup['name'] }}">{{ $backup['name'] }}</span>
                                                                    @if ($backup['folder'] !== '')
                                                                        <span class="sua-folder" title="{{ $backup['folder'] }}">{{ $backup['folder'] }}</span>
                                                                    @endif
                                                                </span>
                                                            </td>
                                                            <td>{{ $digits($bytes($backup['bytes'])) }}</td>
                                                            <td>{{ $digits($dateTime($backup['modified_at'])) }}</td>
                                                            <td><a href="{{ route('sua-backups.download', $backup['token']) }}" class="sua-download focus:outline-none focus:ring-0" title="Descargar {{ $backup['name'] }} (se descarga como {{ \Illuminate\Support\Str::of($backup['name'])->replaceMatches('/^\d{4}-\d{2}-\d{2}_F\d{3,}_/i', '') }})">Descargar</a></td>
                                                        </tr>
                                                    @endforeach
                                                </tbody>
                                            </table>
                                        </div>
                                    </div>
                                    @php $monthInfo = collect($months)->firstWhere('value', $month); @endphp
                                    @if ($monthInfo)
                                        <p class="dash-muted" data-testid="sua-month-total">{{ $monthName($month) }}: {{ $digits($plural($monthInfo['count'], 'respaldo', 'respaldos')) }} · {{ $digits($bytes($monthInfo['bytes'])) }}@if (count($months) > 1) · Elige otro mes arriba para ver los demás.@endif</p>
                                    @endif
                                    @if ($current['truncated'])
                                        <p class="dash-muted">Se muestran los primeros {{ count($current['backups']) }} archivos de esta carpeta.</p>
                                    @endif
                                @endif
                            </div>
                        </section>
                    @endif
                @endif
            </div>

            <aside class="flex min-w-0 flex-col gap-[50px]" aria-label="Resumen y copia a USB">
                <section class="min-w-0">
                    <div class="dash-head">
                        <div class="min-w-0">
                            <h2 class="dash-h2">Resumen</h2>
                            <p class="dash-muted">Atrasado: sin respaldo en más de {{ $staleDays }} días.</p>
                        </div>
                    </div>
                    <div class="dash-feed" data-testid="sua-summary">
                        @foreach ($stats as [$label, $value])
                            <div class="sua-stat"><span>{{ $label }}</span>{{ $value }}</div>
                        @endforeach
                    </div>
                </section>

                @if ($usbEnabled)
                    <section class="min-w-0" data-testid="sua-usb" wire:init="loadUsb">
                        <div class="dash-head">
                            <div class="min-w-0">
                                <h2 class="dash-h2">Copiar a USB</h2>
                                <p class="dash-muted">En preparación · Memorias USB conectadas al equipo del CRM.</p>
                            </div>
                        </div>
                        <div class="dash-feed">
                            @if ($usbDrives === null)
                                <p class="sua-usb-drive sua-muted" role="status">Buscando memorias USB…</p>
                            @elseif ($usbDrives === [])
                                <p class="sua-usb-drive sua-muted" role="status">No hay ninguna memoria USB conectada. Conéctala y presiona Actualizar.</p>
                            @else
                                @foreach ($usbDrives as $drive)
                                    @php
                                        $used = $drive['total'] > 0 ? (int) round(($drive['total'] - $drive['free']) * 100 / $drive['total']) : 0;
                                        $fits = $drive['free'] >= $totalBytes;
                                    @endphp
                                    <div class="sua-usb-drive" wire:key="sua-usb-{{ $drive['root'] }}">
                                        <span class="flex items-center justify-between gap-[20px]">
                                            <span class="sua-strong">{{ $drive['root'] }} {{ $drive['label'] !== '' ? '· '.$drive['label'] : '' }}</span>
                                            <span class="sua-state {{ $fits ? 'is-full' : 'is-none' }}">{{ $fits ? 'Caben todos' : 'No caben todos' }}</span>
                                        </span>
                                        <span class="sua-meter" aria-hidden="true"><span style="width: {{ $used }}%;"></span></span>
                                        <span class="sua-muted">Libre {{ $digits($bytes($drive['free'])) }} de {{ $digits($bytes($drive['total'])) }}</span>
                                    </div>
                                @endforeach
                            @endif
                        </div>
                        <p class="dash-muted">Se copiarán en la carpeta {{ $usbFolder }} de la USB, una por usuario ({{ $digits($bytes($totalBytes)) }} en total).</p>
                        <button type="button" disabled class="dash-primary mt-[20px]" title="La copia a USB se activará en la siguiente etapa">Copiar a USB</button>
                    </section>
                @endif
            </aside>
        </div>
        @else
        <div class="grid items-start gap-[50px] xl:grid-cols-[minmax(0,1fr)_400px]" wire:key="sua-section-historial">
            <section aria-label="Historial" class="min-w-0" data-testid="sua-history">
                <div class="dash-head">
                    <div class="min-w-0">
                        <h2 class="dash-h2">Historial</h2>
                        <p class="dash-muted">Del {{ $digits($periodDate($from)) }} al {{ $digits($periodDate($to)) }}</p>
                        @if (! $watchEnabled)
                            <p class="dash-muted">En este equipo la revisión automática está apagada: el renombrado con folio y el historial funcionan en el servidor.</p>
                        @elseif ($renameEnabled)
                            <p class="dash-muted">Se revisa cada minuto. Ningún archivo se borra: cada RESPSUA.TBK solo se renombra con su fecha y folio.</p>
                        @else
                            <p class="dash-muted">Se revisa cada minuto. Ningún archivo se borra ni se renombra.</p>
                        @endif
                    </div>
                    <div class="dash-meta">
                        <x-panel-select id="sua-history-person" label="Usuario del historial" property="historyMachine" marked floating searchable
                            :options="$historyPeople" class="sua-picker" />
                    </div>
                </div>
                @if ($history->isEmpty())
                    <p class="dash-card sua-muted" role="status">No hubo movimientos en este periodo{{ $historyMachine !== '' ? ' para '.$historyMachine : '' }}. Elige otras fechas y presiona Consultar historial.</p>
                @else
                    @php $showUser = $historyMachine === ''; @endphp
                    <div class="flex flex-col gap-[20px]">
                        <div class="dash-card sua-table-card min-w-0 !p-0">
                            <div class="attendance-scrollbar overflow-x-auto">
                                <table class="sua-table sua-history {{ $showUser ? 'is-all' : '' }}">
                                    <colgroup><col style="width: 19%;">@if ($showUser)<col style="width: 20%;">@endif<col style="width: 22%;"><col></colgroup>
                                    <thead>
                                        <tr><th scope="col">Fecha y hora</th>@if ($showUser)<th scope="col">Usuario</th>@endif<th scope="col">Qué pasó</th><th scope="col">Detalle</th></tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($history as $event)
                                            @php
                                                $who = $event->user ? trim($event->user->name.' '.$event->user->last_name) : null;
                                                $where = $inside($event->relative_path, $event->machine);
                                                $before = $inside($event->previous_path, $event->machine);
                                                $detail = collect([
                                                    $event->folio ? 'Folio '.$folioCode($event->folio) : null,
                                                    $event->bytes !== null ? $bytes($event->bytes) : null,
                                                    $event->previous_bytes !== null ? 'antes '.$bytes($event->previous_bytes) : null,
                                                    $who ? 'por '.$who : null,
                                                ])->filter()->implode(' · ');
                                            @endphp
                                            <tr wire:key="sua-event-{{ $event->id }}">
                                                <td>{{ $digits($event->occurred_at->timezone($timezone)->format('d/m/Y H:i')) }}</td>
                                                @if ($showUser)
                                                    <td><span class="sua-line {{ $event->machine === '' ? 'sua-muted' : '' }}" title="{{ $event->machine ?: 'Raíz de la carpeta compartida' }}">{{ $event->machine ?: 'Raíz' }}</span></td>
                                                @endif
                                                <td><span class="sua-state {{ $eventTone($event->type) }}">{{ $event->label() }}</span></td>
                                                <td>
                                                    <span class="sua-stack" title="{{ collect([$event->relative_path, $event->previous_path ? 'Antes: '.$event->previous_path : null, $event->message])->filter()->implode(' · ') }}">
                                                        <span>{{ $where !== '' ? $where : ($event->message ?? '—') }}</span>
                                                        @if ($before !== '' && $event->type !== 'renamed')
                                                            <span class="sua-muted">Antes en {{ $before }}</span>
                                                        @elseif ($where !== '' && $event->message)
                                                            <span class="sua-muted">{{ $event->message }}</span>
                                                        @endif
                                                        @if ($detail !== '')
                                                            <span class="sua-muted">{{ $digits($detail) }}</span>
                                                        @endif
                                                    </span>
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </div>
                        @if ($historyTotal > $history->count())
                            <p class="dash-muted" role="status">Se muestran los {{ $digits((string) $history->count()) }} movimientos más recientes de {{ $digits((string) $historyTotal) }}. Elige un periodo más corto para ver los demás.</p>
                        @endif
                    </div>
                @endif
            </section>

            <aside class="flex min-w-0 flex-col gap-[50px]" aria-label="Periodo y resumen del historial">
                @include('livewire.time-control.admin.partials.attendance-period', [
                    'ownMode' => true, 'periodAction' => 'consultHistory', 'periodButton' => 'Consultar historial',
                    'periodNote' => 'Elige las fechas del historial.',
                ])
                <section class="min-w-0" aria-label="Resumen del historial">
                    <div class="dash-head">
                        <div class="min-w-0">
                            <h2 class="dash-h2">Resumen</h2>
                            <p class="dash-muted">Lo que pasó en el periodo{{ $historyMachine !== '' ? ' con este usuario' : '' }}.</p>
                        </div>
                    </div>
                    <div class="dash-feed" data-testid="sua-history-summary">
                        @foreach ($historySummary as [$label, $value])
                            <div class="sua-stat"><span>{{ $label }}</span>{{ $digits((string) $value) }}</div>
                        @endforeach
                    </div>
                </section>
            </aside>
        </div>
        @endif
    </div>
</div>
