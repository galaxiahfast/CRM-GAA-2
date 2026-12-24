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
    $dateTime = fn (string $value): string => \Illuminate\Support\Carbon::parse($value)->format('d/m/Y H:i');
    $shortDate = fn (?string $date): string => $date ? \Illuminate\Support\Carbon::parse($date)->format('d/m/Y') : '—';
    $ago = function (?int $days): string {
        if ($days === null) return 'Sin respaldos';
        if ($days <= 0) return 'Hoy';
        if ($days === 1) return 'Hace 1 día';
        return 'Hace '.$days.' días';
    };
    $plural = fn (int $count, string $one, string $many): string => $count.' '.($count === 1 ? $one : $many);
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
    $monthOnly = fn (string $month): string => \Illuminate\Support\Str::ucfirst(\Illuminate\Support\Carbon::createFromFormat('!Y-m', $month)->locale('es')->isoFormat('MMMM'));
    $monthName = fn (string $month): string => \Illuminate\Support\Str::ucfirst(\Illuminate\Support\Carbon::createFromFormat('!Y-m', $month)->locale('es')->isoFormat('MMMM [de] YYYY'));
    $folioCode = fn (?int $folio): string => $folio ? \App\Models\SuaBackupFolio::code($folio) : '—';
    // Color de cada movimiento del historial: rojo lo que hay que revisar, ámbar lo sustituido, verde lo que salió bien
    $eventTone = fn (string $type): string => match ($type) {
        'missing', 'folder_missing', 'rename_failed', 'denied', 'offline', 'deleted' => 'is-none',
        'changed', 'replaced' => 'is-partial',
        'renamed', 'added', 'restored', 'readable', 'online', 'usb_copy', 'uploaded', 'name_changed' => 'is-full',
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
    // Iconos de Acción y nombre con el que se descarga (el renombrado «…_F00015_RESPSUA.TBK» vuelve a «RESPSUA.TBK»)
    $downloadIcon = '<svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75V16.5M16.5 12 12 16.5m0 0L7.5 12m4.5 4.5V3"/></svg>';
    $editIcon = '<svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m16.862 4.487 1.687-1.688a1.875 1.875 0 1 1 2.652 2.652L10.582 16.07a4.5 4.5 0 0 1-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 0 1 1.13-1.897l8.932-8.931Zm0 0L19.5 7.125M18 14v4.75A2.25 2.25 0 0 1 15.75 21H5.25A2.25 2.25 0 0 1 3 18.75V8.25A2.25 2.25 0 0 1 5.25 6H10"/></svg>';
    $trashIcon = '<svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m14.74 9-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 0 1-2.244 2.077H8.084a2.25 2.25 0 0 1-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 0 0-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 0 1 3.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 0 0-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 0 0-7.5 0"/></svg>';
    $moveIcon = '<svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M7.5 21 3 16.5m0 0L7.5 12M3 16.5h13.5m0-13.5L21 7.5m0 0L16.5 12M21 7.5H7.5"/></svg>';
    $folderIcon = '<svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M2.25 12.75V12A2.25 2.25 0 0 1 4.5 9.75h15A2.25 2.25 0 0 1 21.75 12v.75m-8.69-6.44-2.12-2.12a1.5 1.5 0 0 0-1.061-.44H4.5A2.25 2.25 0 0 0 2.25 6v12a2.25 2.25 0 0 0 2.25 2.25h15A2.25 2.25 0 0 0 21.75 18V9a2.25 2.25 0 0 0-2.25-2.25h-5.379a1.5 1.5 0 0 1-1.06-.44Z"/></svg>';
    $fileIcon = '<svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 0 0-3.375-3.375h-1.5A1.125 1.125 0 0 1 13.5 7.125v-1.5a3.375 3.375 0 0 0-3.375-3.375H8.25m2.25 0H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 0 0-9-9Z"/></svg>';
    $downloadAs = fn (string $name): string => (string) \Illuminate\Support\Str::of($name)->replaceMatches('/^\d{4}-\d{2}-\d{2}_F\d{3,}_/i', '');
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
        /* Foto de perfil (la de su cuenta del CRM o la ilustración por defecto), con el borde gris de las demás fotos */
        [data-sua-backups] .sua-photo { height: 40px; width: 40px; flex: none; border-radius: 9999px; border: 1px solid var(--panel-border); object-fit: cover; }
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
        /* El encabezado siempre en un renglón: si no cabe, se corta con «…» */
        [data-sua-backups] .sua-table th { font-weight: 400; color: var(--dash-muted); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        [data-sua-backups] .sua-table tbody td { border-top: 1px solid var(--panel-border); }
        /* Las tablas son solo blancas (o negras en el tema oscuro): ni el encabezado, ni las filas, ni el paso del cursor
           llevan gris. La fila elegida se marca con el nombre y las iniciales en azul fuerte. */
        [data-sua-backups] .sua-table :is(thead, tbody, tr, th, td) { background: transparent; }
        html.module-dark-theme #main-content [data-sua-backups] .sua-table :is(thead, tfoot, tbody, tr) { background: transparent !important; }
        [data-sua-backups] .sua-table-card { overflow: hidden; }
        /* Anchos pensados para que el contenido más largo de cada columna («● Sin respaldos», «22/12/2026 19:52»…) quepa
           dentro de sus 20px de margen: nunca toca la línea ni el borde de la tarjeta */
        /* Se acomoda al espacio que deja el menú lateral (no al ancho de la pantalla): el Resumen va a la derecha solo
           si a las tablas les queda su ancho completo; si no, baja debajo y, si cabe, en dos columnas */
        [data-sua-backups] .sua-shell { container: sua / inline-size; }
        [data-sua-backups] .sua-layout { display: grid; min-width: 0; align-items: start; gap: 50px; }
        [data-sua-backups] .sua-aside { display: grid; min-width: 0; align-items: start; gap: 50px; }
        [data-sua-backups] .sua-aside > * { min-width: 0; }
        @container sua (min-width: 860px) {
            [data-sua-backups] .sua-aside { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        }
        @container sua (min-width: 1200px) {
            [data-sua-backups] .sua-layout { grid-template-columns: minmax(0, 1fr) 360px; }
            [data-sua-backups] .sua-aside { grid-template-columns: minmax(0, 1fr); }
        }
        [data-sua-backups] .sua-users { min-width: 560px; }
        /* Usuario mide lo que ocupa el nombre más largo con su foto (370px), sin que le sobre espacio; Respaldos, Peso y
           Coincidencia se reparten lo que queda. (En columnas de tabla Chrome no respeta max() con porcentajes.) */
        [data-sua-backups] .sua-users .sua-w-user { width: 370px; }
        [data-sua-backups] .sua-users .sua-w-date { width: 190px; }
        /* Lo que mide «Coincidencia» con sus 20px a cada lado, para que el encabezado quepa en un renglón */
        [data-sua-backups] .sua-users .sua-w-coin { width: 150px; }
        /* Si la tabla mide menos de 940px (pantallas angostas, o con el Resumen a un lado) se esconden Respaldos y Peso: ya
           aparecen arriba de la tabla de respaldos del usuario elegido. Así nada se sale de su celda */
        [data-sua-backups] .sua-users-box { container: sua-users / inline-size; }
        /* Barra de Usuarios dentro de su tarjeta: el filtro de área y el buscador en la misma fila (abajo en
           pantallas angostas), con 20px alrededor y una línea que la separa de la tabla */
        [data-sua-backups] .sua-users-bar { display: flex; flex-wrap: wrap; align-items: center; gap: 20px; padding: 20px; border-bottom: 1px solid var(--panel-border); }
        /* Los dos buscadores (Usuarios y respaldos del usuario) a la izquierda y del mismo ancho: lo de la derecha mide
           lo mismo en las dos barras (el área, o el año y el mes: 140 + 20 + 200 = 360px) y se queda a la derecha */
        [data-sua-backups] .sua-users-bar > .sua-users-areas,
        [data-sua-backups] .sua-users-bar > .sua-pickers { flex: 0 1 360px; min-width: 0; margin-left: auto; }
        [data-sua-backups] .sua-users-bar > .sua-pickers { flex-wrap: nowrap; }
        [data-sua-backups] .sua-users-bar > .sua-pickers .sua-picker-year { flex: 0 1 140px; }
        [data-sua-backups] .sua-users-bar > .sua-pickers .sua-picker-month { flex: 1 1 200px; }
        /* Si en una barra no hay desplegable, el buscador conserva el mismo ancho que en las otras */
        [data-sua-backups] .sua-users-bar > .sua-users-search:only-child { flex: 0 1 calc(100% - 380px); }
        /* Si no caben en un renglón (300 + 20 + 360 = 680px), lo de la derecha baja y ocupa todo el ancho */
        [data-sua-backups] .sua-users-bar { container-type: inline-size; }
        @container (max-width: 679.98px) {
            [data-sua-backups] .sua-users-bar > .sua-users-areas,
            [data-sua-backups] .sua-users-bar > .sua-pickers { flex-basis: 100%; margin-left: 0; }
            [data-sua-backups] .sua-users-bar > .sua-users-search:only-child { flex-basis: 100%; }
        }
        [data-sua-backups] .sua-users-areas .sua-picker { width: 100%; }
        /* El menú con buscador (usuario del historial) mide lo mismo que los demás menús y que el buscador: 47px */
        [data-sua-backups] .sua-users-bar .panel-field:not(#_) { box-sizing: border-box; height: 47px; padding-top: 0; padding-bottom: 0; }
        [data-sua-backups] .sua-users tfoot td { white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        [data-sua-backups] .sua-users-search { flex: 1 1 300px; min-width: 0; }
        /* Tablas con barra de búsqueda (respaldos del usuario y sueltos): encabezado y pie con 20px arriba y abajo (van más abajo, junto a los de Usuarios, para
           ganarle a los 40px generales); la fila de «ninguno coincide» y el mes sin respaldos, dentro de la tarjeta */
        [data-sua-backups] .sua-barred tbody tr.sua-files-none td { padding-top: 40px; padding-bottom: 40px; text-align: center; }
        [data-sua-backups] .sua-card-empty { padding: 40px 20px; line-height: calc(.7em + 20px); text-align: center; }
        @container sua-users (max-width: 939px) {
            [data-sua-backups] .sua-users .sua-wide { display: none; }
            [data-sua-backups] .sua-users .sua-w-user { width: auto; }
            [data-sua-backups] .sua-users .sua-w-date { width: 26%; }
            [data-sua-backups] .sua-users .sua-w-coin { width: 150px; }
        }
        /* Todo centrado menos el nombre, para que las filas queden alineadas en columna; el título Usuario sí va en medio */
        [data-sua-backups] .sua-users :is(th, td):not(:first-child),
        [data-sua-backups] .sua-users th:first-child { text-align: center; }
        [data-sua-backups] .sua-users td:not(:first-child) .sua-stack { align-items: center; }
        /* Respaldos: encabezados y contenido centrados en su celda, para que todo quede alineado en columna */
        [data-sua-backups] .sua-files :is(th, td) { text-align: center; }
        [data-sua-backups] .sua-files .sua-stack { align-items: center; }
        [data-sua-backups] .sua-files .sua-stack > span { max-width: 100%; }
        [data-sua-backups] .sua-files .sua-actions { justify-content: center; }
        [data-sua-backups] .sua-users tbody tr { cursor: pointer; }
        [data-sua-backups] .sua-users tbody tr.sua-users-none { cursor: default; }
        [data-sua-backups] .sua-users tbody tr.sua-users-none td { padding-top: 40px; padding-bottom: 40px; text-align: center; white-space: normal; line-height: calc(.7em + 20px); }
        [data-sua-backups] .sua-users tbody tr:focus { outline: none; }
        /* La fila elegida se marca con un fondo apenas distinto (en las celdas: así no tapa las esquinas de la tarjeta) */
        [data-sua-backups] .sua-users tbody td { transition: background-color 150ms ease; }
        [data-sua-backups] .sua-users tbody tr.is-on td,
        html.module-dark-theme #main-content [data-sua-backups] .sua-users tbody tr.is-on td { background: var(--panel-hover) !important; }
        [data-sua-backups] .sua-files { min-width: 720px; }
        [data-sua-backups] .sua-files.sua-loose { min-width: 600px; }
        /* Las tablas no retienen la rueda del mouse: con el puntero encima, la página sigue bajando y subiendo */
        [data-sua-backups] .sua-scroll.attendance-scrollbar { overscroll-behavior: auto; }
        /* Cada tabla muestra 5 filas a la vez (Usuarios, 4; suaFit mide el encabezado, esas filas y el pie); con más, las filas
           se desplazan dentro y el encabezado y el Total se quedan fijos. La barra es la fina de 6px en negro (blanco en
           oscuro) de .attendance-scrollbar —sin las propiedades estándar, que en Chrome la cambian por la del sistema— y
           corre solo junto a las filas: empieza debajo del encabezado y termina arriba del Total */
        [data-sua-backups] :is([data-sua-fit], .sua-ex-scroll).attendance-scrollbar { scrollbar-width: auto; scrollbar-color: auto; }
        [data-sua-backups] :is([data-sua-fit], .sua-ex-scroll)::-webkit-scrollbar { width: 3px; height: 3px; }
        /* La barra solo se ve con el puntero dentro de la tabla (o al recorrerla con el teclado); en pantallas táctiles,
           que no tienen puntero, siempre */
        [data-sua-backups] :is([data-sua-fit], .sua-ex-scroll).attendance-scrollbar::-webkit-scrollbar-thumb { background: transparent; }
        [data-sua-backups] :is([data-sua-fit], .sua-ex-scroll).attendance-scrollbar:is(:hover, :focus-within)::-webkit-scrollbar-thumb { background: var(--panel-text); }
        @media (hover: none) {
            [data-sua-backups] :is([data-sua-fit], .sua-ex-scroll).attendance-scrollbar::-webkit-scrollbar-thumb { background: var(--panel-text); }
        }
        /* (sin pie, termina antes de la esquina redondeada de la tarjeta) */
        [data-sua-backups] :is([data-sua-fit], .sua-ex-scroll)::-webkit-scrollbar-track { margin-top: var(--sua-head, 0px); margin-bottom: max(var(--sua-foot, 0px), 20px); }
        [data-sua-backups] [data-sua-fit].is-scrolling { overflow-y: auto; scroll-snap-type: y mandatory; scroll-padding-top: var(--sua-head, 0px); scroll-padding-bottom: var(--sua-foot, 0px); }
        [data-sua-backups] [data-sua-fit].is-scrolling tbody tr { scroll-snap-align: start; }
        /* Las líneas son bordes de verdad (una sombra se ve borrosa y a veces de 2px): cada fila lleva la suya arriba. Al
           desplazar, las filas se acomodan justo debajo del encabezado, así la línea de la primera que se ve es la del
           encabezado; la de la fila que queda debajo del Total se esconde detrás de la línea del pie, en el mismo lugar */
        [data-sua-backups] :is([data-sua-fit].is-scrolling, .sua-ex-scroll) thead th { position: sticky; top: 0; z-index: 2; background: var(--panel-surface); }
        [data-sua-backups] [data-sua-fit].is-scrolling tfoot td { position: sticky; bottom: 0; z-index: 2; background: var(--panel-surface); }
        /* Encabezado y pie con 40px arriba y abajo */
        [data-sua-backups] .sua-table th,
        [data-sua-backups] .sua-table tfoot td { padding-top: 40px; padding-bottom: 40px; }
        /* En Usuarios, 20px (la barra de búsqueda ya le da aire arriba) */
        [data-sua-backups] .sua-users th,
        [data-sua-backups] .sua-users tfoot td,
        [data-sua-backups] .sua-barred th,
        [data-sua-backups] .sua-barred tfoot td { padding-top: 20px; padding-bottom: 20px; }
        /* Pie de Usuarios: una línea lo separa de las filas */
        [data-sua-backups] .sua-users tfoot td { border-top: 1px solid var(--panel-border); }
        [data-sua-backups] :is(.sua-files, .sua-history) tfoot td { border-top: 1px solid var(--panel-border); font-weight: 600; }
        [data-sua-backups] :is(.sua-files, .sua-history) tfoot td:first-child { font-weight: 400; }
        [data-sua-backups] .sua-history tfoot td { white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        /* La fila bajo el puntero cambia un poco de fondo, como la fila elegida de Usuarios */
        [data-sua-backups] .sua-files tbody td { transition: background-color 150ms ease; }
        [data-sua-backups] .sua-files tbody tr:hover td,
        html.module-dark-theme #main-content [data-sua-backups] .sua-files tbody tr:hover td { background: var(--panel-hover) !important; }
        /* Globo con la ruta completa: sigue al puntero, arriba de él */
        [data-sua-backups] :is(.sua-files, .sua-history) tbody tr { cursor: pointer; }
        .sua-balloon { position: fixed; z-index: 120; display: flex; max-width: 560px; flex-direction: column; gap: 20px; padding: 20px; border-radius: 12px; background: #18181b; color: #fff; font-size: 14px; line-height: 20px; pointer-events: none; transform: translate(-50%, calc(-100% - 15px)); box-shadow: 0 10px 30px rgb(0 0 0 / .18); }
        .sua-balloon::after { content: ""; position: absolute; left: 50%; bottom: -6px; height: 12px; width: 12px; background: inherit; transform: translateX(-50%) rotate(45deg); }
        /* Si la ruta se parte en varios renglones, también van 20px entre ellos (el recorte deja el margen de 20px exacto) */
        .sua-balloon-path { overflow-wrap: anywhere; }
        /* Panel lateral del respaldo (como la ficha de Organigrama): entra deslizándose de derecha a izquierda */
        @@keyframes sua-drawer-fade { from { opacity: 0; } to { opacity: 1; } }
        [data-administration-modal="sua-file"] { animation: sua-drawer-fade 240ms ease both; }
        [data-administration-modal="sua-file"] > .sua-drawer { transform: translate3d(100%, 0, 0); transition: transform 300ms cubic-bezier(.16, 1, .3, 1); }
        [data-administration-modal="sua-file"] > .sua-drawer.org-in { transform: translate3d(0, 0, 0); }
        @@media (prefers-reduced-motion: reduce) {
            [data-administration-modal="sua-file"] { animation: none; }
            [data-administration-modal="sua-file"] > .sua-drawer { transition: none; }
        }
        /* Botones del pie como los de la ficha de Organigrama (Cancelar en blanco; Reemplazar en negro; Eliminar en rojo). Van con
           más peso que los estilos compartidos de los modales de Administración, que los pintarían de verde. */
        [data-administration-modal="sua-file"] .sua-drawer footer button.sua-foot-btn:not(#_):not(#_) { display: inline-flex; height: 50px; width: 160px; min-width: 160px; flex: 0 0 160px; align-items: center; justify-content: center; border: 1px solid #d4d4d8 !important; border-radius: 18px; background: #fff !important; color: #000 !important; font-size: 15px; line-height: 1; transition: opacity 150ms ease; }
        [data-administration-modal="sua-file"] .sua-drawer footer button.sua-foot-btn.is-primary:not(#_):not(#_) { border-color: #000 !important; background: #000 !important; color: #fff !important; }
        [data-administration-modal="sua-file"] .sua-drawer footer button.sua-foot-btn.is-danger:not(#_):not(#_) { border-color: #dc2626 !important; background: #dc2626 !important; color: #fff !important; }
        [data-administration-modal="sua-file"] .sua-drawer footer button.sua-foot-btn:hover { opacity: .85; }
        [data-administration-modal="sua-file"] .sua-drawer footer button.sua-foot-btn:disabled { cursor: not-allowed; opacity: .5; }
        html.module-dark-theme [data-administration-modal="sua-file"] .sua-drawer footer button.sua-foot-btn:not(#_):not(#_) { border-color: #3f3f46 !important; background: #09090b !important; color: #fff !important; }
        html.module-dark-theme [data-administration-modal="sua-file"] .sua-drawer footer button.sua-foot-btn.is-primary:not(#_):not(#_) { border-color: #fff !important; background: #fff !important; color: #000 !important; }
        html.module-dark-theme [data-administration-modal="sua-file"] .sua-drawer footer button.sua-foot-btn.is-danger:not(#_):not(#_) { border-color: #dc2626 !important; background: #dc2626 !important; color: #fff !important; }
        /* La × con su recuadro, como en Organigrama */
        [data-administration-modal="sua-file"] .sua-drawer header button[aria-label="Cerrar"]:not(#_):not(#_) { border: 1px solid #d4d4d8 !important; border-radius: 12px !important; color: #000 !important; }
        html.module-dark-theme [data-administration-modal="sua-file"] .sua-drawer header button[aria-label="Cerrar"]:not(#_):not(#_) { border-color: #3f3f46 !important; color: #fff !important; }
        /* Al abrir un panel nada queda en azul: el icono del encabezado va del color del texto (no el azul de Administración)
           y ningún campo se enfoca ni se selecciona solo */
        [data-administration-modal="sua-file"] .admin-title-icon:not(#_):not(#_) { color: var(--panel-text, #000) !important; }
        html.module-dark-theme [data-administration-modal="sua-file"] .admin-title-icon:not(#_):not(#_) { color: #fff !important; }
        /* El scroll de 3px de los paneles y de sus listas, negro como el de las tablas (no el azul de Administración) */
        [data-administration-modal="sua-file"] .administration-form-thumb:not(#_) { background: var(--panel-text, #000); }
        html.module-dark-theme [data-administration-modal="sua-file"] .administration-form-thumb:not(#_) { background: #fff; }
        /* Paneles laterales sencillos: sin líneas horizontales entre bloque y bloque (solo los 20px de siempre) */
        [data-administration-modal="sua-file"] .adm-sheet section:not(#_):not(#_):not(#_) { padding-bottom: 0 !important; border-bottom: 0 !important; }
        /* Ningún texto subrayado en Respaldos de SUA ni en sus paneles (tampoco al pasar el puntero) */
        :is([data-sua-backups], [data-administration-modal="sua-file"]) :is(a, button, span, p):not(#_) { text-decoration: none !important; }
        /* Enlace dentro de un aviso: en negritas y del color del aviso; al pasar el puntero solo se aclara */
        [data-administration-modal="sua-file"] .sua-note-link { font-weight: 600; color: inherit; transition: opacity 150ms ease; }
        [data-administration-modal="sua-file"] .sua-note-link:hover { opacity: .7; }
        /* Elegir archivo: un campo como los demás (47px), con el botón a la izquierda separado por una línea */
        [data-administration-modal="sua-file"] .adm-sheet input.sua-file-input:not(#_):not(#_):not(#_) { padding: 0 20px 0 0 !important; line-height: 45px !important; cursor: pointer; }
        [data-administration-modal="sua-file"] .adm-sheet input.sua-file-input::file-selector-button { height: 45px; margin: 0 20px 0 0; padding: 0 20px; border: 0; border-right: 1px solid var(--adm-line); border-radius: 0; background: transparent; color: var(--panel-text, #000); font: inherit; cursor: pointer; transition: background-color 150ms ease; }
        [data-administration-modal="sua-file"] .adm-sheet input.sua-file-input:hover::file-selector-button { background: color-mix(in srgb, var(--panel-text, #000) 5%, var(--panel-surface, #fff)); }
        [data-administration-modal="sua-file"] .adm-sheet input.sua-file-input:disabled { cursor: not-allowed; }
        [data-administration-modal="sua-file"] .adm-sheet input.sua-file-input:disabled::file-selector-button { cursor: not-allowed; }
        /* Textos de los diálogos de eliminar y reemplazar: las rutas largas se parten y van 20px entre renglones */
        .sua-dialog-text { overflow-wrap: anywhere; line-height: calc(.7em + 20px); }
        @@supports (text-box: trim-both cap alphabetic) {
            .sua-dialog-text { text-box: trim-both cap alphabetic; }
        }
        .sua-balloon :is(.sua-balloon-path, .sua-balloon-note) { line-height: calc(.7em + 20px); }
        @@supports (text-box: trim-both cap alphabetic) {
            .sua-balloon :is(.sua-balloon-path, .sua-balloon-note) { text-box: trim-both cap alphabetic; }
        }
        .sua-balloon-note { color: #a1a1aa; }
        .sua-balloon-note .is-copied { color: #4ade80; }
        html.module-dark-theme .sua-balloon-note .is-copied { color: #15803d; }
        html.module-dark-theme .sua-balloon { background: #fafafa; color: #18181b; }
        html.module-dark-theme .sua-balloon-note { color: #52525b; }
        [data-sua-backups] .sua-history { min-width: 600px; }
        [data-sua-backups] .dash-head.sua-head-wrap { display: flex; flex-wrap: wrap; align-items: flex-end; gap: 20px; }
        [data-sua-backups] .dash-head.sua-head-wrap > .min-w-0 { flex: 0 1 auto; }
        [data-sua-backups] .dash-head.sua-head-wrap > .dash-meta { margin-top: 0; margin-left: auto; }
        /* «Qué pasó» nunca se encima con el Detalle: si no cabe, baja de renglón */
        [data-sua-backups] .sua-history .sua-state { display: block; white-space: normal; line-height: calc(.7em + 20px); }
        /* En el Historial «Qué pasó» va sin colores, del color del texto como lo demás de la tabla */
        [data-sua-backups] .sua-history .sua-state:not(#_) { color: inherit; }
        /* Periodo del historial: si la nota de un atajo no cabe en un renglón, 20px entre renglones (como los demás textos) */
        [data-panel][data-sua-backups] .attn-range :is(.attn-range-title, .attn-range-note) { line-height: calc(.7em + 20px); }
        @@supports (text-box: trim-both cap alphabetic) {
            [data-sua-backups] .sua-history .sua-state,
            [data-panel][data-sua-backups] .attn-range :is(.attn-range-title, .attn-range-note) { text-box: trim-both cap alphabetic; }
        }
        /* Las fechas de Desde y Hasta siempre en un renglón: el campo mide lo mismo que los demás */
        [data-sua-backups] .app-date-trigger > span { min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        [data-sua-backups] .sua-history.is-all { min-width: 660px; }
        [data-sua-backups] td > .sua-line { display: block; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        [data-sua-backups] .sua-person { display: flex; min-width: 0; align-items: center; gap: 20px; }
        /* Renglones de una misma celda: 20px de la base de uno a lo alto de las mayúsculas del siguiente. Cada renglón mide
           15px y la tinta de las mayúsculas unos 11px, así que el hueco entre renglones es de 16px */
        [data-sua-backups] .sua-stack { display: flex; min-width: 0; flex-direction: column; gap: 16px; }
        [data-sua-backups] :is(.sua-person, .sua-stack) > span:not(.sua-state) { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        [data-sua-backups] .sua-strong { font-weight: 600; }
        /* Acciones de cada respaldo: iconos de 40px con borde gris; al pasar el cursor cambia el fondo (descargar) o se pone en rojo (eliminar) */
        [data-sua-backups] .sua-actions { display: flex; align-items: center; gap: 20px; }
        [data-sua-backups] .sua-icon { display: inline-flex; height: 40px; width: 40px; flex: none; align-items: center; justify-content: center; border-radius: 12px; border: 1px solid var(--panel-border); color: var(--panel-text); transition: background-color 150ms ease, color 150ms ease; }
        [data-sua-backups] .sua-icon > svg { height: 18px; width: 18px; }
        [data-sua-backups] .sua-icon:is(:hover, :focus-visible) { background: var(--panel-hover); }
        [data-sua-backups] .sua-icon.is-danger:is(:hover, :focus-visible) { color: #dc2626; }
        html.module-dark-theme [data-sua-backups] .sua-icon.is-danger:is(:hover, :focus-visible) { color: #f87171; }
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
        [data-sua-backups] .sua-pickers { display: flex; flex-wrap: wrap; align-items: center; gap: 20px; }
        [data-sua-backups] .sua-picker-year { width: 140px; max-width: 100%; }
        [data-sua-backups] .sua-picker-month { width: 200px; max-width: 100%; }
    </style>

    @if ($errorMessage)
        <x-error-toast wire:key="sua-error-{{ $errorSeq }}" :title="$errorTitle" :message="$errorMessage" />
    @endif

    {{-- Panel lateral del respaldo, como la ficha de Organigrama: entra deslizándose por la derecha, con pestañas Editar
         (reemplazar el archivo) y Eliminar. Se abre aunque la persona no tenga la autenticación en dos pasos: en ese caso los
         campos quedan apagados y un aviso lleva a su perfil para activarla. --}}
    @php
        $dialog = $pendingDelete ?? $pendingReplace;
        $replacing = $pendingDelete === null && $pendingReplace !== null;
        $dialogAction = $replacing ? 'replaceBackup' : 'deleteBackup';
        $dialogClose = $replacing ? 'closeReplace' : 'closeDelete';
        $dialogExtension = $dialog ? \Illuminate\Support\Str::lower(pathinfo($dialog['name'], PATHINFO_EXTENSION)) : '';
        $dialogOwner = $dialog && collect($current['backups'] ?? [])->contains('token', $dialog['token']) ? $current['name'] : null;
    @endphp
    @if ($section === 'respaldos' && $connected && $fileAction !== null)
        @include('livewire.backups.partials.sua-archivos-drawer')
    @endif
    @if ($dialog)
        @teleport('body')
            <div x-data="{ visible: true }" x-show="visible" @keydown.escape.window="visible = false; $wire.{{ $dialogClose }}()"
                 class="fixed inset-0 z-[200001] flex items-stretch justify-end bg-black/25" role="dialog" aria-modal="true" aria-labelledby="sua-dialog-title"
                 data-administration-modal="sua-file" data-testid="{{ $replacing ? 'sua-replace' : 'sua-delete' }}" wire:key="sua-drawer-{{ $dialog['token'] }}">
                <x-administration-modal-styles />
                <x-administration-drawer-styles />
                <div x-data="{ slid: false, pressedInside: false }" x-init="setTimeout(() => slid = true, 40)" :class="{ 'org-in': slid }"
                     @pointerdown.window.capture="pressedInside = $el.contains($event.target)"
                     @click.outside="if (pressedInside) return; visible = false; $wire.{{ $dialogClose }}()"
                     class="sua-drawer administration-form-panel absolute inset-y-0 right-0 flex h-auto w-full flex-col overflow-hidden border-l border-zinc-200 bg-white shadow-2xl"
                     style="max-width: 600px; font-size: 15px; overscroll-behavior: contain;">
                    {{-- Encabezado: el archivo y de quién es --}}
                    <header class="flex flex-shrink-0 items-center justify-between gap-[20px] border-b border-zinc-200 bg-white p-[20px]">
                        <div class="flex min-w-0 items-center gap-[20px]">
                            <div class="admin-title-icon flex shrink-0 items-center justify-center">
                                <svg class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M19.5 14.25v-2.625a3.375 3.375 0 0 0-3.375-3.375h-1.5A1.125 1.125 0 0 1 13.5 7.125v-1.5a3.375 3.375 0 0 0-3.375-3.375H8.25m2.25 0H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 0 0-9-9Z"/></svg>
                            </div>
                            <div class="flex min-w-0 flex-col">
                                <h1 id="sua-dialog-title" class="truncate text-[15px] font-semibold leading-[20px] text-black" title="{{ $dialog['name'] }}" style="margin: 0;">{{ $dialog['name'] }}</h1>
                                <p class="truncate text-[15px] leading-[20px] text-zinc-500" style="margin: 0;">{{ $dialogOwner ? 'Respaldo de '.$dialogOwner.($dialog['folder'] !== '' ? ' · '.$dialog['folder'] : '') : 'Respaldo suelto en la raíz' }}</p>
                            </div>
                        </div>
                        <button type="button" wire:click="{{ $dialogClose }}" class="flex h-[50px] w-[50px] shrink-0 items-center justify-center rounded-xl border border-zinc-300 text-xl leading-none text-black transition hover:bg-zinc-100 focus:outline-none focus:ring-0" aria-label="Cerrar">&times;</button>
                    </header>

                    {{-- Pestañas de carpeta, como en Organigrama --}}
                    <nav class="adm-tabs" aria-label="Acciones del respaldo">
                        <button type="button" wire:click="switchFileTab('editar')" class="adm-tab {{ $replacing ? 'is-on' : '' }} focus:outline-none focus:ring-0" @if ($replacing) aria-current="page" @endif>Editar</button>
                        <button type="button" wire:click="switchFileTab('eliminar')" class="adm-tab {{ $replacing ? '' : 'is-on' }} focus:outline-none focus:ring-0" @if (! $replacing) aria-current="page" @endif>Eliminar</button>
                    </nav>

                    <div x-data="{ hintUp: false, hintDown: false }" class="flex min-h-0 flex-1 flex-col">
                    <div x-data="backupOverlayScroll()" x-init="$nextTick(() => { const c = $refs.scroller.firstElementChild; if (c) new ResizeObserver(() => update()).observe(c); })" x-effect="$nextTick(() => update())" class="adm-sheet relative min-h-0 flex-1 bg-white">
                    <div x-ref="scroller" x-init="const check = () => { hintUp = $el.scrollTop > 2; hintDown = $el.scrollHeight - $el.clientHeight - $el.scrollTop > 20; }; const watcher = new ResizeObserver(check); watcher.observe($el); if ($el.firstElementChild) watcher.observe($el.firstElementChild); $el.addEventListener('scroll', check, { passive: true })" @scroll="update()" @mouseenter="update()" class="administration-form-scrollbar absolute inset-0 overflow-y-auto bg-white" style="overscroll-behavior: contain;">
                    <div class="p-[20px] text-[15px]">
                            {{-- Como los paneles de Organigrama: bloques con su título, 20px entre todo (los renglones se recortan a la
                                 altura de las letras), sin líneas entre bloque y bloque --}}
                            <div class="adm-stack" wire:key="sua-file-sheet-{{ $replacing ? 'reemplazar' : 'eliminar' }}">
                                <section class="adm-block">
                                    <h2 class="adm-title">{{ $replacing ? 'Reemplazar el archivo' : 'Mandar a la papelera' }}</h2>
                                    <p class="adm-muted sua-dialog-text">
                                        @if ($replacing)
                                            El archivo nuevo toma el lugar de este con el mismo nombre (conserva su fecha y folio). El actual se mueve a la papelera de la carpeta de SUA ({{ $root }}\.papelera) y se puede recuperar.
                                        @else
                                            Se mueve a la papelera de la carpeta de SUA ({{ $root }}\.papelera): deja de verse aquí, pero se puede recuperar.
                                        @endif
                                    </p>
                                    @unless ($twoFactorReady)
                                        <div class="adm-note is-danger" role="alert" data-testid="sua-needs-2fa">
                                            <p class="sua-dialog-text">Para {{ $replacing ? 'reemplazar' : 'eliminar' }} respaldos necesitas la autenticación en dos pasos activa y confirmada.</p>
                                            <p><a href="{{ route('profile.show') }}" class="sua-note-link focus:outline-none focus:ring-0">Activarla en mi perfil</a></p>
                                        </div>
                                    @endunless
                                </section>

                                @if ($replacing)
                                    <section class="adm-block" x-data="{ uploading: false, progress: 0, failed: '' }"
                                             x-on:livewire-upload-start="uploading = true; progress = 0; failed = ''"
                                             x-on:livewire-upload-finish="uploading = false"
                                             x-on:livewire-upload-cancel="uploading = false"
                                             x-on:livewire-upload-error="uploading = false; failed = @js('No se pudo subir el archivo. Revisa que no pese más de '.$uploadLimitText.' y vuelve a intentarlo.')"
                                             x-on:livewire-upload-progress="progress = $event.detail.progress">
                                        <h2 class="adm-title">Archivo nuevo</h2>
                                        <div class="adm-field">
                                            <label for="sua-replace-file" class="adm-label">Archivo</label>
                                            <input id="sua-replace-file" type="file" wire:model="replaceFile" @if ($dialogExtension !== '') accept=".{{ $dialogExtension }}" @endif @disabled(! $twoFactorReady)
                                               class="adm-input sua-file-input">
                                        </div>
                                        <p class="adm-muted sua-dialog-text">{{ $dialogExtension !== '' ? 'Un archivo .'.\Illuminate\Support\Str::upper($dialogExtension).', como el que reemplaza' : 'Un archivo como el que reemplaza' }}, de hasta {{ $uploadLimitText }}.</p>
                                        <p x-show="uploading" x-cloak class="adm-muted">Subiendo… <span x-text="progress + '%'"></span></p>
                                        <p x-show="failed" x-cloak x-text="failed" class="sua-dialog-text text-red-700"></p>
                                        @error('replaceFile')<p class="sua-dialog-text text-red-700">{{ $message }}</p>@enderror
                                    </section>
                                @endif

                                <section @class(['adm-block', 'is-off' => ! $twoFactorReady])>
                                    <h2 class="adm-title">Confirmación</h2>
                                    <div class="adm-field">
                                        <label for="sua-confirm-password" class="adm-label">Contraseña</label>
                                        <input id="sua-confirm-password" type="password" wire:model="deletePassword" autocomplete="current-password" @disabled(! $twoFactorReady) class="adm-input">
                                        @error('deletePassword')<p class="sua-dialog-text text-red-700">{{ $message }}</p>@enderror
                                    </div>
                                    <div class="adm-field">
                                        <label for="sua-confirm-code" class="adm-label">Código del autenticador</label>
                                        <input id="sua-confirm-code" type="text" inputmode="numeric" maxlength="6" wire:model="deleteTwoFactorCode" autocomplete="one-time-code" @disabled(! $twoFactorReady) class="adm-input tracking-[0.2em]">
                                        @error('deleteTwoFactorCode')<p class="sua-dialog-text text-red-700">{{ $message }}</p>@enderror
                                    </div>
                                </section>
                            </div>
                    </div>
                    </div>
                    {{-- Las mismas flechas y el mismo scroll de 3px de los paneles de Organigrama --}}
                    <span x-show="visible" x-cloak class="administration-form-thumb" :style="`height:${height}px; transform:translateY(${top}px)`" aria-hidden="true"></span>
                    <button type="button" :class="hintDown ? 'is-on' : ''" :tabindex="hintDown ? 0 : -1" :aria-hidden="! hintDown" @click="$el.parentElement.querySelector('.administration-form-scrollbar').scrollBy({ top: 250, behavior: 'smooth' })" class="org-scroll-hint focus:outline-none focus:ring-0" title="Hay más abajo" aria-label="Ver más abajo"><svg class="h-[18px] w-[18px]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m6 9 6 6 6-6" /></svg></button>
                    <button type="button" :class="hintUp ? 'is-on' : ''" :tabindex="hintUp ? 0 : -1" :aria-hidden="! hintUp" @click="$el.parentElement.querySelector('.administration-form-scrollbar').scrollBy({ top: -250, behavior: 'smooth' })" class="org-scroll-hint is-up focus:outline-none focus:ring-0" title="Hay más arriba" aria-label="Ver más arriba"><svg class="h-[18px] w-[18px]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m6 15 6-6 6 6" /></svg></button>
                    </div>
                    </div>

                    {{-- Los dos botones, a la derecha y del mismo ancho --}}
                    <footer class="flex flex-shrink-0 justify-end gap-[20px] border-t border-zinc-200 bg-white p-[20px]">
                        <button type="button" wire:click="{{ $dialogClose }}" wire:loading.attr="disabled" wire:target="{{ $dialogAction }}" class="sua-foot-btn focus:outline-none focus:ring-0">Cancelar</button>
                        <button type="button" wire:click="{{ $dialogAction }}" wire:loading.attr="disabled" wire:target="{{ $dialogAction }}, replaceFile" @disabled(! $twoFactorReady)
                                class="sua-foot-btn {{ $replacing ? 'is-primary' : 'is-danger' }} focus:outline-none focus:ring-0"><span wire:loading.remove wire:target="{{ $dialogAction }}">{{ $replacing ? 'Reemplazar' : 'Eliminar' }}</span><span wire:loading wire:target="{{ $dialogAction }}">Verificando…</span></button>
                    </footer>
                </div>
            </div>
        @endteleport
    @endif

    <div class="sua-shell flex w-full flex-col gap-[50px] p-[20px] sm:p-[50px]">
        <section class="dash-hero">
            <div class="min-w-0">
                <h1 class="dash-title">Respaldos de SUA</h1>
                <p class="dash-sub">{{ $root }} · Se actualiza sola cada {{ $everyText }} · <a href="{{ route('section.guide', 'respaldos-sua') }}" title="Descargar la guía de Respaldos de SUA en PDF" class="dash-link focus:outline-none focus:ring-0">Descargar guía PDF</a></p>
            </div>
            <div class="dash-meta">
                <nav class="contents" aria-label="Apartados de Respaldos de SUA">
                    @foreach (['respaldos' => 'Respaldos', 'historial' => 'Historial'] as $sectionKey => $sectionLabel)
                        <button type="button" wire:click="showSection('{{ $sectionKey }}')" wire:key="sua-nav-{{ $sectionKey }}" @if ($section === $sectionKey) aria-current="page" @endif
                                class="dash-chip {{ $section === $sectionKey ? 'is-on' : '' }} focus:outline-none focus:ring-0"><span>{{ $sectionLabel }}</span></button>
                    @endforeach
                </nav>
            </div>
        </section>

        @if ($section === 'respaldos')
        <div class="flex min-w-0 flex-col gap-[50px]">
        <div class="sua-layout" wire:key="sua-section-respaldos">
            <div class="flex min-w-0 flex-col gap-[50px]">
                @if (! $connected)
                    <section class="dash-card sua-message" role="status" data-testid="sua-offline">
                        <p class="dash-h2">No se pudo acceder a la carpeta de SUA</p>
                        <p class="sua-muted">El CRM no puede leer {{ $root }}. Revisa que el servidor esté encendido, que la carpeta siga compartida y que el equipo del CRM tenga permiso para leer y cambiar nombres.</p>
                    </section>
                @elseif ($machines === [])
                    <section class="dash-card sua-message" role="status" data-testid="sua-empty">
                        <p class="dash-h2">Todavía no hay equipos</p>
                        <p class="sua-muted">Cada equipo debe tener su propia carpeta, con el nombre de la persona, dentro de su área: {{ collect(config('sua-backups.areas', []))->keys()->map(fn ($folder) => $root.'\\'.$folder)->implode(', ') }}.</p>
                    </section>
                @else
                    @php $userAreas = collect($areas ?? [])->merge(collect($machines)->pluck('area'))->filter()->unique()->sort(fn (string $a, string $b): int => strcoll(\Illuminate\Support\Str::ascii($a), \Illuminate\Support\Str::ascii($b)))->values()->all(); @endphp
                    <section aria-label="Usuarios" class="min-w-0" x-data="{
                        q: '', area: '',
                        names: @js(array_map(fn (array $item): string => trim($item['name'].' '.($item['area'] ?? '')), $machines)),
                        areas: @js(array_column($machines, 'area')),
                        // Para el pie: respaldos, peso y si quedó asignada a una cuenta, de cada fila
                        counts: @js(array_column($machines, 'count')),
                        sizes: @js(array_column($machines, 'bytes')),
                        assigned: @js(array_map(fn (array $item): bool => (bool) ($owners[$item['name']]['assigned'] ?? false), $machines)),
                        // El Total cuenta solo las filas que se ven (con el área y la búsqueda de ahora)
                        get totals() {
                            const shown = this.names.map((_, index) => index).filter(index => this.shows(index));
                            const sum = list => shown.reduce((total, index) => total + (list[index] || 0), 0);
                            return { users: shown.length, count: sum(this.counts), bytes: sum(this.sizes), assigned: shown.filter(index => this.assigned[index]).length };
                        },
                        // Igual que en PHP: «372.8 MB» y cada cifra del mismo ancho
                        size(value) {
                            if (value <= 0) return '0 B';
                            const units = ['B', 'KB', 'MB', 'GB', 'TB'];
                            const power = Math.min(Math.floor(Math.log(value) / Math.log(1024)), units.length - 1);
                            return (value / 1024 ** power).toLocaleString('en-US', { minimumFractionDigits: power ? 1 : 0, maximumFractionDigits: power ? 1 : 0 }) + ' ' + units[power];
                        },
                        dg(text) { return '<span class=&quot;sua-num&quot;>' + String(text).replace(/\d/g, '<span class=&quot;sua-dg&quot;>$&</span>') + '</span>'; },
                        plural(count, one, many) { return count + ' ' + (count === 1 ? one : many); },
                        // El menú de área avisa lo elegido con «panel-select»; su lista flota fuera de la tarjeta, así que se
                        // escucha en la página y solo se toma si viene de este menú (o de su lista)
                        pickArea(event, wrap) {
                            const select = wrap.querySelector('[x-data]');
                            const list = event.target.closest?.('[data-panel-select-list]');
                            if (select && (select.contains(event.target) || (list && list.getAttribute('data-panel-select-list') === Alpine.$data(select).uid))) this.area = event.detail.value;
                        },
                        norm(text) { return String(text || '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, ''); },
                        shows(index) {
                            if (this.area !== '' && this.areas[index] !== this.area) return false;
                            const words = this.norm(this.q).split(/\s+/).filter(Boolean);
                            return words.every(word => this.norm(this.names[index]).includes(word));
                        },
                    }">
                        <div class="dash-head">
                            <div class="min-w-0">
                                <h2 class="dash-h2">Usuarios</h2>
                                <p class="dash-muted">Una carpeta por persona. Elige una para ver sus respaldos.</p>
                            </div>
                        </div>
                        <div class="flex flex-col gap-[20px]">
                            <div class="dash-card sua-table-card min-w-0 !p-0">
                                {{-- Dentro de la tarjeta, arriba de la tabla: las áreas a la izquierda y el buscador ocupa lo que queda --}}
                                @if (count($userAreas) > 1 || count($machines) > 6)
                                    <div class="sua-users-bar">
                                    {{-- A la izquierda, el buscador (mismo ancho que el de los respaldos del usuario) --}}
                                    @if (count($machines) > 6)
                                        <label class="sua-users-search relative block">
                                            <span class="sr-only">Buscar usuario</span>
                                            <svg class="pointer-events-none absolute left-[20px] top-1/2 h-[15px] w-[15px] -translate-y-1/2 text-[var(--dash-muted)]" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="m21 21-4.35-4.35m2.35-5.65a8 8 0 1 1-16 0 8 8 0 0 1 16 0Z"/></svg>
                                            <input type="search" x-model="q" autocomplete="off" placeholder="Buscar usuario..." class="dash-field w-full pl-[50px] pr-[20px] leading-none focus:ring-0">
                                        </label>
                                    @endif
                                    {{-- A la derecha, el filtro de área (Nóminas, Contabilidad y las que se agreguen después): una lista desplegable --}}
                                    @if (count($userAreas) > 1)
                                        @php
                                            $areaOptions = collect([['value' => '', 'label' => 'Todas las áreas · '.count($machines)]])
                                                ->merge(collect($userAreas)->map(fn (string $area): array => ['value' => $area, 'label' => $area.' · '.collect($machines)->where('area', $area)->count()]))
                                                ->all();
                                        @endphp
                                        <div class="sua-users-areas" data-testid="sua-areas" @panel-select.window="pickArea($event, $el)">
                                            <x-panel-select id="sua-user-area" label="Área" :selected="''" :options="$areaOptions" marked floating class="sua-picker" />
                                        </div>
                                    @endif
                                    </div>
                                @endif
                                <div class="attendance-scrollbar sua-scroll sua-users-box overflow-x-auto" data-sua-fit="4" x-data x-init="$nextTick(() => window.suaFit?.($el, 4))">
                                    <table class="sua-table sua-users" data-testid="sua-users">
                                        <thead>
                                            <tr><th scope="col" class="sua-w-user">Usuario</th><th scope="col" class="sua-w-date">Último respaldo</th><th scope="col" class="sua-wide">Respaldos</th><th scope="col" class="sua-wide">Peso</th><th scope="col" class="sua-w-coin">Coincidencia</th></tr>
                                        </thead>
                                        <tbody>
                                            @foreach ($machines as $item)
                                                @php $on = $current && $current['key'] === $item['key']; @endphp
                                                <tr wire:key="sua-user-{{ $item['key'] }}" x-show="shows({{ $loop->index }})" tabindex="0" role="button" aria-pressed="{{ $on ? 'true' : 'false' }}"
                                                    wire:click="selectMachine('{{ $item['key'] }}')" @keydown.enter.prevent="$wire.selectMachine('{{ $item['key'] }}')" @keydown.space.prevent="$wire.selectMachine('{{ $item['key'] }}')"
                                                    class="{{ $on ? 'is-on' : '' }}">
                                                    <td>
                                                        <span class="sua-person" title="{{ $item['path'] }}">
                                                            <img src="{{ $owners[$item['name']]['avatar'] ?? '' }}" alt="" class="sua-photo" loading="lazy">
                                                            @if (! empty($item['area']))
                                                                <span class="sua-stack" title="{{ $item['name'] }} · {{ $item['path'] }}">
                                                                    <span>{{ $item['name'] }}</span>
                                                                    <span class="sua-muted">{{ $item['area'] }}</span>
                                                                </span>
                                                            @else
                                                                <span title="{{ $item['name'] }} · {{ $item['path'] }}">{{ $item['name'] }}</span>
                                                            @endif
                                                        </span>
                                                    </td>
                                                    @php
                                                        // Con hora, como en la tabla de archivos: la de cuando se guardó, si es del mismo día que la fecha del respaldo
                                                        $lastSaved = $item['last_modified_at'] ?? ($item['backups'][0]['modified_at'] ?? null);
                                                        $lastText = $item['last_date'] && $lastSaved && substr($lastSaved, 0, 10) === $item['last_date']
                                                            ? $dateTime($lastSaved)
                                                            : $shortDate($item['last_date']);
                                                    @endphp
                                                    <td>
                                                        <span class="sua-stack">
                                                            <span>{{ $digits($lastText) }}</span>
                                                            <span class="sua-muted">{{ $digits($ago($item['age_days'])) }}</span>
                                                        </span>
                                                    </td>
                                                    <td class="sua-wide">{{ $digits((string) $item['count']) }}</td>
                                                    <td class="sua-wide">{{ $digits($bytes($item['bytes'])) }}</td>
                                                    @php
                                                        // Qué tanto se parece el nombre de la carpeta al de la cuenta del CRM que más se le parece
                                                        $owner = $owners[$item['name']] ?? ['score' => 0, 'account' => null, 'assigned' => false, 'ties' => []];
                                                        $ownerTitle = match (true) {
                                                            $owner['account'] === null => 'Ninguna cuenta del CRM se parece a esta carpeta',
                                                            $owner['ties'] !== [] => 'Se parece igual a varias cuentas: '.implode(', ', [$owner['account'], ...$owner['ties']]).'. No se le asignó ninguna',
                                                            $owner['assigned'] => 'Cuenta del CRM: '.$owner['account'],
                                                            default => 'Se parece poco a la cuenta '.$owner['account'].'. No se le asignó',
                                                        };
                                                    @endphp
                                                    <td>
                                                        <span class="sua-stack" title="{{ $ownerTitle }}">
                                                            <span>{!! $owner['account'] === null ? '—' : $digits($owner['score'].' %') !!}</span>
                                                            <span class="sua-muted">{{ $owner['account'] === null ? 'Sin cuenta' : ($owner['assigned'] ? 'Asignada' : 'Sin asignar') }}</span>
                                                        </span>
                                                    </td>
                                                </tr>
                                            @endforeach
                                            {{-- Un área sin personas todavía (como Auditoría al crearla) o una búsqueda sin resultados --}}
                                            <tr class="sua-users-none" x-show="totals.users === 0" x-cloak data-testid="sua-users-none">
                                                <td colspan="5" class="sua-muted" x-text="q.trim() !== '' ? 'Nadie coincide con la búsqueda.' : 'Todavía no hay personas en esta área. Crea su carpeta dentro de la del área en el servidor.'"></td>
                                            </tr>
                                        </tbody>
                                        {{-- Total de las filas que se ven: cambia al elegir un área o buscar --}}
                                        <tfoot data-testid="sua-users-total">
                                            <tr>
                                                {{-- Todo en un renglón, para que el pie mida lo mismo que el encabezado --}}
                                                <td x-html="'Total de usuarios: ' + dg(totals.users)">Total de usuarios: {{ $digits((string) count($machines)) }}</td>
                                                <td></td>
                                                <td class="sua-wide" x-html="dg(totals.count)">{{ $digits((string) collect($machines)->sum('count')) }}</td>
                                                <td class="sua-wide" x-html="dg(size(totals.bytes))">{{ $digits($bytes((int) collect($machines)->sum('bytes'))) }}</td>
                                                @php $assignedCount = collect($machines)->filter(fn ($item) => $owners[$item['name']]['assigned'] ?? false)->count(); @endphp
                                                <td x-html="dg(plural(totals.assigned, 'asignada', 'asignadas'))">{{ $digits($plural($assignedCount, 'asignada', 'asignadas')) }}</td>
                                            </tr>
                                        </tfoot>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </section>

                    @if ($current)
                        <section aria-label="Respaldos de {{ $current['name'] }}" class="min-w-0" data-testid="sua-backups" wire:key="sua-backups-{{ $current['key'] }}">
                            <div class="dash-head">
                                <div class="min-w-0">
                                    <h2 class="dash-h2">{{ $current['name'] }}</h2>
                                    <p class="dash-muted">{{ $current['last_date'] ? 'Último respaldo el '.$periodDate($current['last_date']) : 'Sin respaldos' }}</p>
                                </div>
                            </div>
                            <div class="flex flex-col gap-[20px]">
                                @if ($notice)
                                    <p class="dash-card sua-muted" role="status" data-testid="sua-notice">{{ $notice }}</p>
                                @endif
                                @if ($current['access'] === 'none')
                                    <p class="dash-card sua-muted" role="status">No se pudo abrir la carpeta de este usuario: revisa sus permisos en el servidor.</p>
                                @elseif ($current['access'] === 'partial')
                                    <p class="dash-card sua-muted" role="status">No se pudieron abrir {{ $plural(count($current['denied']), 'carpeta', 'carpetas') }}: {{ implode(', ', $current['denied']) }}. Lo demás sí se leyó.</p>
                                @endif
                                @if ($current['access'] !== 'none' && $current['backups'] === [])
                                    <p class="dash-card sua-muted" role="status">Esta carpeta todavía no tiene respaldos.</p>
                                @elseif ($current['backups'] !== [])
                                    @php
                                        $monthCompanies = collect($monthBackups)->pluck('company')->filter()->unique()->count();
                                        $monthBytes = (int) collect($monthBackups)->sum('bytes');
                                    @endphp
                                    {{-- Al pasar el puntero por una fila aparece un globo con la ruta completa del archivo; con un clic en la fila
                                         (fuera de los iconos) se copia esa ruta. El globo es uno solo para toda la página (ver @script al final).
                                         Arriba, dentro de la tarjeta: el año, el mes y un buscador (busca en lo que se ve del mes; al cambiar de
                                         mes o año la tarjeta se dibuja de nuevo y la búsqueda se limpia) --}}
                                    <div class="dash-card sua-table-card min-w-0 !p-0" wire:key="sua-files-card-{{ $current['key'] }}-{{ $month }}" data-testid="sua-files-card" x-data="{
                                        q: '',
                                        norm(text) { return String(text || '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, ''); },
                                        match(text) { const words = this.norm(this.q).split(/\s+/).filter(Boolean); return words.every(word => this.norm(text).includes(word)); },
                                        // Las filas que coinciden con la búsqueda (se leen de la tabla: así siempre son las del mes que se ve)
                                        found() { this.q; return [...this.$root.querySelectorAll('tbody tr[data-search]')].filter(row => this.match(row.dataset.search)); },
                                        get totals() {
                                            const rows = this.found();
                                            return { files: rows.length, companies: new Set(rows.map(row => row.dataset.company).filter(Boolean)).size, bytes: rows.reduce((sum, row) => sum + Number(row.dataset.bytes || 0), 0) };
                                        },
                                        size(value) {
                                            if (value <= 0) return '0 B';
                                            const units = ['B', 'KB', 'MB', 'GB', 'TB'];
                                            const power = Math.min(Math.floor(Math.log(value) / Math.log(1024)), units.length - 1);
                                            return (value / 1024 ** power).toLocaleString('en-US', { minimumFractionDigits: power ? 1 : 0, maximumFractionDigits: power ? 1 : 0 }) + ' ' + units[power];
                                        },
                                        dg(text) { return '<span class=&quot;sua-num&quot;>' + String(text).replace(/\d/g, '<span class=&quot;sua-dg&quot;>$&</span>') + '</span>'; },
                                        plural(count, one, many) { return count + ' ' + (count === 1 ? one : many); },
                                    }">
                                        {{-- Año y mes por separado (por omisión los actuales; con los menús se navega hacia atrás) y el buscador --}}
                                        <div class="sua-users-bar" data-testid="sua-files-bar">
                                            {{-- A la izquierda, el buscador; a la derecha, el año y el mes --}}
                                            @if ($monthBackups !== [])
                                                <label class="sua-users-search relative block">
                                                    <span class="sr-only">Buscar respaldo</span>
                                                    <svg class="pointer-events-none absolute left-[20px] top-1/2 h-[15px] w-[15px] -translate-y-1/2 text-[var(--dash-muted)]" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="m21 21-4.35-4.35m2.35-5.65a8 8 0 1 1-16 0 8 8 0 0 1 16 0Z"/></svg>
                                                    <input type="search" x-model="q" autocomplete="off" placeholder="Buscar archivo o empresa..." class="dash-field w-full pl-[50px] pr-[20px] leading-none focus:ring-0">
                                                </label>
                                            @endif
                                            <div class="sua-pickers">
                                                <x-panel-select id="sua-year" label="Año de los respaldos" property="year" marked floating
                                                    :options="collect($years)->map(fn ($item) => ['value' => $item['value'], 'label' => $item['value']])->all()"
                                                    class="sua-picker-year" />
                                                <x-panel-select id="sua-month" label="Mes de los respaldos" property="month" marked floating
                                                    :options="collect($months)->map(fn ($item) => ['value' => $item['value'], 'label' => $monthOnly($item['value'])])->all()"
                                                    class="sua-picker-month" />
                                            </div>
                                        </div>
                                        @if ($monthBackups === [])
                                            <p class="sua-card-empty sua-muted" role="status" data-testid="sua-month-empty">Sin respaldos en {{ \Illuminate\Support\Str::lower($monthName($month)) }}. Elige otro mes o año para ver los anteriores.</p>
                                        @else
                                        <div class="attendance-scrollbar sua-scroll overflow-x-auto" data-sua-fit="4" x-data x-init="$nextTick(() => window.suaFit?.($el, 4))">
                                            <table class="sua-table sua-files sua-barred">
                                                <colgroup><col style="width: 20%;"><col><col style="width: 14%;"><col style="width: 25%;"></colgroup>
                                                <thead>
                                                    <tr><th scope="col">Fecha</th><th scope="col">Archivo/Empresa</th><th scope="col">Peso</th><th scope="col">Acción</th></tr>
                                                </thead>
                                                <tbody>
                                                    @foreach ($monthBackups as $backup)
                                                        @php
                                                            $sameDay = substr($backup['modified_at'], 0, 10) === $backup['date'];
                                                            $fullPath = $current['path'].DIRECTORY_SEPARATOR.($backup['folder'] !== '' ? str_replace('/', DIRECTORY_SEPARATOR, $backup['folder']).DIRECTORY_SEPARATOR : '').$backup['name'];
                                                            $tip = ['path' => $fullPath, 'note' => ($sameDay ? 'Se guardó el ' : 'La fecha sale del nombre · se guardó el ').$dateTime($backup['modified_at']).' · '.$bytes($backup['bytes'])];
                                                        @endphp
                                                        <tr wire:key="sua-file-{{ $backup['token'] }}" data-search="{{ $backup['name'] }} {{ $backup['company'] ?? 'Sin empresa' }} {{ $dateTime($backup['modified_at']) }}" data-company="{{ $backup['company'] }}" data-bytes="{{ $backup['bytes'] }}" x-show="match($el.dataset.search)" @mouseenter="suaTip.show($event, @js($tip))" @mousemove="suaTip.move($event)" @mouseleave="suaTip.hide()" @click="suaTip.copy($event, @js($fullPath))">
                                                            {{-- Fecha y hora en que se guardó; si el nombre trae otra fecha, manda la del nombre --}}
                                                            <td>{{ $digits($sameDay ? $dateTime($backup['modified_at']) : $shortDate($backup['date'])) }}</td>
                                                            {{-- Arriba el archivo y abajo la empresa --}}
                                                            <td>
                                                                <span class="sua-stack">
                                                                    <span>{{ $backup['name'] }}</span>
                                                                    <span class="sua-folder">{{ $backup['company'] ?? 'Sin empresa' }}</span>
                                                                </span>
                                                            </td>
                                                            <td>{{ $digits($bytes($backup['bytes'])) }}</td>
                                                            <td>
                                                                <span class="sua-actions">
                                                                    <a href="{{ route('sua-backups.download', $backup['token']) }}" class="sua-icon focus:outline-none focus:ring-0" title="Descargar (se descarga como {{ $downloadAs($backup['name']) }})" aria-label="Descargar {{ $backup['name'] }}">
                                                                        {!! $downloadIcon !!}
                                                                    </a>
                                                                    <button type="button" wire:click="openReplace('{{ $backup['token'] }}')" class="sua-icon focus:outline-none focus:ring-0" title="Editar: reemplazar por otro archivo (el actual va a la papelera)" aria-label="Reemplazar {{ $backup['name'] }}">
                                                                        {!! $editIcon !!}
                                                                    </button>
                                                                    <button type="button" wire:click="openDelete('{{ $backup['token'] }}')" class="sua-icon is-danger focus:outline-none focus:ring-0" title="Eliminar (pide contraseña y código del autenticador)" aria-label="Eliminar {{ $backup['name'] }}">
                                                                        {!! $trashIcon !!}
                                                                    </button>
                                                                </span>
                                                            </td>
                                                        </tr>
                                                    @endforeach
                                                    <tr class="sua-files-none" x-show="totals.files === 0" x-cloak data-testid="sua-files-none">
                                                        <td colspan="4" class="sua-muted">Ningún respaldo de este mes coincide con la búsqueda.</td>
                                                    </tr>
                                                </tbody>
                                                {{-- Pie: totales del mes que se ve (con una búsqueda, de lo que coincide) --}}
                                                <tfoot>
                                                    <tr>
                                                        <td>Total</td>
                                                        <td x-html="dg(plural(totals.files, 'archivo', 'archivos')) + ' · ' + dg(plural(totals.companies, 'empresa', 'empresas'))">{{ $digits($plural(count($monthBackups), 'archivo', 'archivos')) }} · {{ $digits($plural($monthCompanies, 'empresa', 'empresas')) }}</td>
                                                        <td x-html="dg(size(totals.bytes))">{{ $digits($bytes($monthBytes)) }}</td>
                                                        <td></td>
                                                    </tr>
                                                </tfoot>
                                            </table>
                                        </div>
                                        @endif
                                    </div>
                                    @if ($current['truncated'])
                                        <p class="dash-muted">Se muestran los primeros {{ count($current['backups']) }} archivos de esta carpeta.</p>
                                    @endif
                                @endif
                            </div>
                        </section>
                    @endif

                    @if ($loose !== [])
                        @php
                            $looseFiles = collect($loose)->sortByDesc('modified_at')->values()->all();
                            $looseOne = count($looseFiles) === 1;
                        @endphp
                        {{-- Respaldos sueltos en la raíz: misma tabla que la de arriba (con globo y clic para copiar): el peso va abajo
                             del nombre y en Acción se descargan o se mandan a la papelera --}}
                        <section aria-label="Respaldos sueltos en la raíz" class="min-w-0" data-testid="sua-loose">
                            <div class="dash-head">
                                <div class="min-w-0">
                                    @php $looseWhere = collect($looseFiles)->every(fn (array $file): bool => $file['folder'] === '') ? 'en la raíz' : 'fuera de la carpeta de una persona'; @endphp
                                    <h2 class="dash-h2">{{ $looseOne ? 'Respaldo suelto '.$looseWhere : count($looseFiles).' respaldos sueltos '.$looseWhere }}</h2>
                                    <p class="dash-muted">{{ $looseOne ? 'Está fuera de las carpetas de las personas: muévelo a la carpeta de quien lo hizo para verlo aquí.' : 'Están fuera de las carpetas de las personas: muévelos a la carpeta de quien los hizo para verlos aquí.' }}</p>
                                </div>
                            </div>
                            @php
                                // Dónde está cada suelto: en la raíz o dentro de un área (Nóminas, Contabilidad…)
                                $placeOf = fn (array $file): string => $file['folder'] === '' ? 'Raíz' : (config('sua-backups.areas.'.mb_strtoupper($file['folder'])) ?? $file['folder']);
                                // Año y mes de cada suelto (de cuando se guardó), para los desplegables; por omisión se ven todos
                                $looseYears = collect($looseFiles)->map(fn (array $file): string => substr($file['modified_at'], 0, 4))->unique()->sortDesc()->values();
                                $looseMonths = collect($looseFiles)->map(fn (array $file): string => substr($file['modified_at'], 5, 2))->unique()->sortDesc()->values();
                                $looseYearOptions = collect([['value' => '', 'label' => 'Todos']])->merge($looseYears->map(fn (string $year): array => ['value' => $year, 'label' => $year]))->all();
                                $looseMonthOptions = collect([['value' => '', 'label' => 'Todos los meses']])->merge($looseMonths->map(fn (string $month): array => ['value' => $month, 'label' => $monthOnly('2000-'.$month)]))->all();
                            @endphp
                            {{-- Igual que Usuarios y los respaldos del usuario: arriba, dentro de la tarjeta, el buscador a la izquierda y
                                 el año y el mes a la derecha; 4 filas a la vez y el Total de lo que coincide --}}
                            <div class="dash-card sua-table-card min-w-0 !p-0" data-testid="sua-loose-card" x-data="{
                                q: '',
                                year: '',
                                month: '',
                                norm(text) { return String(text || '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, ''); },
                                match(row) {
                                    if (this.year !== '' && row.dataset.year !== this.year) return false;
                                    if (this.month !== '' && row.dataset.month !== this.month) return false;
                                    const words = this.norm(this.q).split(/\s+/).filter(Boolean);
                                    return words.every(word => this.norm(row.dataset.search).includes(word));
                                },
                                found() { this.q; this.year; this.month; return [...this.$root.querySelectorAll('tbody tr[data-search]')].filter(row => this.match(row)); },
                                get totals() { const rows = this.found(); return { files: rows.length, bytes: rows.reduce((sum, row) => sum + Number(row.dataset.bytes || 0), 0) }; },
                                // Las listas flotan fuera de la tarjeta: se reconoce cuál de los dos desplegables eligió por su uid
                                pick(event, wrap) {
                                    const list = event.target.closest?.('[data-panel-select-list]');
                                    wrap.querySelectorAll('[data-loose-pick]').forEach(holder => {
                                        const select = holder.querySelector('[x-data]');
                                        if (select && (select.contains(event.target) || (list && list.getAttribute('data-panel-select-list') === Alpine.$data(select).uid))) this[holder.dataset.loosePick] = event.detail.value;
                                    });
                                },
                                size(value) {
                                    if (value <= 0) return '0 B';
                                    const units = ['B', 'KB', 'MB', 'GB', 'TB'];
                                    const power = Math.min(Math.floor(Math.log(value) / Math.log(1024)), units.length - 1);
                                    return (value / 1024 ** power).toLocaleString('en-US', { minimumFractionDigits: power ? 1 : 0, maximumFractionDigits: power ? 1 : 0 }) + ' ' + units[power];
                                },
                                dg(text) { return '<span class=&quot;sua-num&quot;>' + String(text).replace(/\d/g, '<span class=&quot;sua-dg&quot;>$&</span>') + '</span>'; },
                                plural(count, one, many) { return count + ' ' + (count === 1 ? one : many); },
                            }">
                                <div class="sua-users-bar" data-testid="sua-loose-bar">
                                    <label class="sua-users-search relative block">
                                        <span class="sr-only">Buscar respaldo suelto</span>
                                        <svg class="pointer-events-none absolute left-[20px] top-1/2 h-[15px] w-[15px] -translate-y-1/2 text-[var(--dash-muted)]" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="m21 21-4.35-4.35m2.35-5.65a8 8 0 1 1-16 0 8 8 0 0 1 16 0Z"/></svg>
                                        <input type="search" x-model="q" autocomplete="off" placeholder="Buscar archivo o ubicación..." class="dash-field w-full pl-[50px] pr-[20px] leading-none focus:ring-0">
                                    </label>
                                    <div class="sua-pickers" data-testid="sua-loose-pickers" @panel-select.window="pick($event, $el)">
                                        <div class="sua-picker-year" data-loose-pick="year"><x-panel-select id="sua-loose-year" label="Año de los sueltos" :selected="''" :options="$looseYearOptions" marked floating class="w-full" /></div>
                                        <div class="sua-picker-month" data-loose-pick="month"><x-panel-select id="sua-loose-month" label="Mes de los sueltos" :selected="''" :options="$looseMonthOptions" marked floating class="w-full" /></div>
                                    </div>
                                </div>
                                <div class="attendance-scrollbar sua-scroll overflow-x-auto" data-sua-fit="4" x-data x-init="$nextTick(() => window.suaFit?.($el, 4))">
                                    <table class="sua-table sua-files sua-loose sua-barred">
                                        <colgroup><col style="width: 22%;"><col><col style="width: 28%;"></colgroup>
                                        <thead>
                                            <tr><th scope="col">Fecha</th><th scope="col">Archivo/Peso</th><th scope="col">Acción</th></tr>
                                        </thead>
                                        <tbody>
                                            @foreach ($looseFiles as $file)
                                                @php
                                                    $fullPath = $root.DIRECTORY_SEPARATOR.($file['folder'] !== '' ? $file['folder'].DIRECTORY_SEPARATOR : '').$file['name'];
                                                    $tip = ['path' => $fullPath, 'note' => 'Se guardó el '.$dateTime($file['modified_at']).' · '.$bytes($file['bytes'])];
                                                @endphp
                                                <tr wire:key="sua-loose-{{ $file['token'] }}" data-search="{{ $file['name'] }} {{ $dateTime($file['modified_at']) }} {{ $placeOf($file) }}" data-year="{{ substr($file['modified_at'], 0, 4) }}" data-month="{{ substr($file['modified_at'], 5, 2) }}" data-bytes="{{ $file['bytes'] }}" x-show="match($el)" @mouseenter="suaTip.show($event, @js($tip))" @mousemove="suaTip.move($event)" @mouseleave="suaTip.hide()" @click="suaTip.copy($event, @js($fullPath))">
                                                    <td>{{ $digits($dateTime($file['modified_at'])) }}</td>
                                                    {{-- Arriba el archivo y abajo lo que pesa --}}
                                                    <td>
                                                        <span class="sua-stack">
                                                            <span>{{ $file['name'] }}</span>
                                                            <span class="sua-folder">{{ $digits($bytes($file['bytes'])) }}</span>
                                                        </span>
                                                    </td>
                                                    <td>
                                                        <span class="sua-actions">
                                                            <a href="{{ route('sua-backups.download', $file['token']) }}" class="sua-icon focus:outline-none focus:ring-0" title="Descargar (se descarga como {{ $downloadAs($file['name']) }})" aria-label="Descargar {{ $file['name'] }}">{!! $downloadIcon !!}</a>
                                                            <button type="button" wire:click="openReplace('{{ $file['token'] }}')" class="sua-icon focus:outline-none focus:ring-0" title="Editar: reemplazar por otro archivo (el actual va a la papelera)" aria-label="Reemplazar {{ $file['name'] }}">{!! $editIcon !!}</button>
                                                            <button type="button" wire:click="openDelete('{{ $file['token'] }}')" class="sua-icon is-danger focus:outline-none focus:ring-0" title="Eliminar (pide contraseña y código del autenticador)" aria-label="Eliminar {{ $file['name'] }}">{!! $trashIcon !!}</button>
                                                        </span>
                                                    </td>
                                                </tr>
                                            @endforeach
                                            <tr class="sua-files-none" x-show="totals.files === 0" x-cloak data-testid="sua-loose-none">
                                                <td colspan="3" class="sua-muted">Ningún respaldo suelto coincide con la búsqueda.</td>
                                            </tr>
                                        </tbody>
                                        {{-- Pie: totales (con una búsqueda, de lo que coincide) --}}
                                        <tfoot>
                                            <tr>
                                                <td>Total</td>
                                                <td x-html="dg(plural(totals.files, 'archivo', 'archivos')) + ' · ' + dg(size(totals.bytes))">{{ $digits($plural(count($looseFiles), 'archivo', 'archivos')) }} · {{ $digits($bytes((int) collect($looseFiles)->sum('bytes'))) }}</td>
                                                <td></td>
                                            </tr>
                                        </tfoot>
                                    </table>
                                </div>
                            </div>
                        </section>
                    @endif
                @endif
            </div>

            <aside class="sua-aside" aria-label="Resumen y copia a USB">
                <section class="min-w-0">
                    <div class="dash-head">
                        <div class="min-w-0">
                            <h2 class="dash-h2">Resumen</h2>
                            <p class="dash-muted">Se respalda cada mes. Atrasado: pasó {{ $staleMonths === 1 ? 'un mes completo' : $staleMonths.' meses completos' }} sin respaldo.</p>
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
                                <p class="sua-usb-drive sua-muted" role="status">No hay ninguna memoria USB conectada. Al conectarla aparece sola en la siguiente revisión.</p>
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
        {{-- Hasta abajo, la carpeta de SUA para recorrerla, subir respaldos y organizar carpetas --}}
        @if ($connected)
            @include('livewire.backups.partials.sua-archivos')
        @endif
        </div>
        @else
        <div class="sua-layout" wire:key="sua-section-historial">
            <section aria-label="Historial" class="min-w-0" data-testid="sua-history">
                {{-- El periodo y, en el servidor, el aviso, cada uno en un renglón: si no caben junto al menú de usuario, el menú baja --}}
                <div class="dash-head sua-head-wrap">
                    <div class="min-w-0">
                        <h2 class="dash-h2">Historial</h2>
                        <p class="dash-muted">Del {{ $digits($periodDate($from)) }} al {{ $digits($periodDate($to)) }}</p>
                        {{-- Solo donde corre la revisión automática (el servidor); en los demás equipos no se dice nada --}}
                        @if ($watchEnabled && $renameEnabled)
                            <p class="dash-muted">Se revisa cada minuto. Ningún archivo se borra: cada RESPSUA.TBK solo se renombra con su fecha y folio.</p>
                        @elseif ($watchEnabled)
                            <p class="dash-muted">Se revisa cada minuto. Ningún archivo se borra ni se renombra.</p>
                        @endif
                    </div>
                </div>
                {{-- Como las tablas de Respaldos: dentro de la tarjeta, arriba el buscador a la izquierda y el usuario a la derecha;
                     encabezado y pie con 20px, hasta 10 filas a la vez y en el pie los totales de lo que se ve (con una búsqueda, de lo que coincide) --}}
                @php $showUser = $historyMachine === ''; @endphp
                <div class="flex flex-col gap-[20px]">
                    <div class="dash-card sua-table-card min-w-0 !p-0" wire:key="sua-history-card-{{ md5($historyMachine.'|'.$from.'|'.$to) }}" data-testid="sua-history-card" x-data="{
                        q: '',
                        norm(text) { return String(text || '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, ''); },
                        match(text) { const words = this.norm(this.q).split(/\s+/).filter(Boolean); return words.every(word => this.norm(text).includes(word)); },
                        found() { this.q; return [...this.$root.querySelectorAll('tbody tr[data-search]')].filter(row => this.match(row.dataset.search)); },
                        get totals() {
                            const rows = this.found();
                            const count = tone => rows.filter(row => row.dataset.tone === tone).length;
                            return { events: rows.length, people: new Set(rows.map(row => row.dataset.person)).size, good: count('is-full'), partial: count('is-partial'), bad: count('is-none') };
                        },
                        dg(text) { return '<span class=&quot;sua-num&quot;>' + String(text).replace(/\d/g, '<span class=&quot;sua-dg&quot;>$&</span>') + '</span>'; },
                        plural(count, one, many) { return count + ' ' + (count === 1 ? one : many); },
                        tones(t) { return [t.good ? this.plural(t.good, 'bien', 'bien') : null, t.partial ? this.plural(t.partial, 'sustituido', 'sustituidos') : null, t.bad ? this.plural(t.bad, 'por revisar', 'por revisar') : null].filter(Boolean).join(' · ') || '—'; },
                    }">
                        <div class="sua-users-bar" data-testid="sua-history-bar">
                            @if ($history->isNotEmpty())
                                <label class="sua-users-search relative block">
                                    <span class="sr-only">Buscar en el historial</span>
                                    <svg class="pointer-events-none absolute left-[20px] top-1/2 h-[15px] w-[15px] -translate-y-1/2 text-[var(--dash-muted)]" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="m21 21-4.35-4.35M10.5 18a7.5 7.5 0 1 1 0-15 7.5 7.5 0 0 1 0 15Z" /></svg>
                                    <input type="search" x-model="q" autocomplete="off" placeholder="Buscar archivo, usuario o movimiento..." class="dash-field w-full pl-[50px] pr-[20px] leading-none focus:ring-0">
                                </label>
                            @endif
                            <div class="sua-users-areas">
                                <x-panel-select id="sua-history-person" label="Usuario del historial" property="historyMachine" marked floating searchable
                                    :options="$historyPeople" class="sua-picker" />
                            </div>
                        </div>
                        @if ($history->isEmpty())
                            <p class="sua-card-empty sua-muted" role="status">No hubo movimientos en este periodo{{ $historyMachine !== '' ? ' para '.$historyMachine : '' }}. Elige otras fechas y presiona Consultar historial.</p>
                        @else
                            <div class="attendance-scrollbar sua-scroll overflow-x-auto" data-sua-fit="10" x-data x-init="$nextTick(() => window.suaFit?.($el, 10))">
                                <table class="sua-table sua-history sua-barred {{ $showUser ? 'is-all' : '' }}">
                                    <colgroup><col style="width: 175px;">@if ($showUser)<col style="width: 25%;">@endif<col style="width: 20%;"><col></colgroup>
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
                                                // Ruta completa del archivo o carpeta en el servidor (la raíz, si el movimiento es de toda la carpeta):
                                                // debajo del usuario, completa en el globo y se copia al dar clic en la fila
                                                $fullPath = $event->relative_path ? $root.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $event->relative_path) : $root;
                                                $tip = ['path' => $fullPath, 'note' => collect([$event->label(), $event->previous_path ? 'Antes: '.$event->previous_path : null, $event->message])->filter()->implode(' · ')];
                                            @endphp
                                            <tr wire:key="sua-event-{{ $event->id }}" data-search="{{ $event->occurred_at->timezone($timezone)->format('d/m/Y H:i') }} {{ $event->machine !== '' ? basename($event->machine) : 'Raíz' }} {{ $event->label() }} {{ $where }} {{ $before }} {{ $event->message }} {{ $detail }}" data-person="{{ $event->machine }}" data-tone="{{ $eventTone($event->type) }}" x-show="match($el.dataset.search)" @mouseenter="suaTip.show($event, @js($tip))" @mousemove="suaTip.move($event)" @mouseleave="suaTip.hide()" @click="suaTip.copy($event, @js($fullPath))">
                                                <td>{{ $digits($event->occurred_at->timezone($timezone)->format('d/m/Y H:i')) }}</td>
                                                @if ($showUser)
                                                    <td>
                                                        <span class="sua-stack">
                                                            @php $eventArea = str_contains($event->machine, '/') ? (config('sua-backups.areas')[\Illuminate\Support\Str::upper(\Illuminate\Support\Str::before($event->machine, '/'))] ?? null) : null; @endphp
                                                            <span class="{{ $event->machine === '' ? 'sua-muted' : '' }}">{{ $event->machine !== '' ? basename($event->machine) : 'Raíz' }}</span>
                                                            @if ($eventArea)<span class="sua-muted">{{ $eventArea }}</span>@endif
                                                            <span class="sua-muted">{{ $fullPath }}</span>
                                                        </span>
                                                    </td>
                                                @endif
                                                <td><span class="sua-state {{ $eventTone($event->type) }}">{{ $event->label() }}</span></td>
                                                <td>
                                                    <span class="sua-stack">
                                                        <span>{{ $where !== '' ? $where : ($event->message ?? '—') }}</span>
                                                        @if ($before !== '' && $event->type === 'name_changed')
                                                            <span class="sua-muted">Antes se llamaba {{ basename($before) }}</span>
                                                        @elseif ($before !== '' && $event->type !== 'renamed')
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
                                        <tr class="sua-files-none" x-show="totals.events === 0" x-cloak data-testid="sua-history-none">
                                            <td colspan="{{ $showUser ? 4 : 3 }}" class="sua-muted">Ningún movimiento del periodo coincide con la búsqueda.</td>
                                        </tr>
                                    </tbody>
                                    {{-- Pie: cuántos movimientos, de cuántos usuarios y cómo salieron --}}
                                    @php
                                        $toneCount = fn (string $tone): int => $history->filter(fn ($event) => $eventTone($event->type) === $tone)->count();
                                        $toneText = collect([
                                            $toneCount('is-full') ? $toneCount('is-full').' bien' : null,
                                            $toneCount('is-partial') ? $plural($toneCount('is-partial'), 'sustituido', 'sustituidos') : null,
                                            $toneCount('is-none') ? $toneCount('is-none').' por revisar' : null,
                                        ])->filter()->implode(' · ') ?: '—';
                                        $peopleCount = $history->pluck('machine')->unique()->count();
                                    @endphp
                                    <tfoot>
                                        <tr>
                                            <td>Total</td>
                                            @if ($showUser)
                                                <td x-html="dg(plural(totals.people, 'usuario', 'usuarios'))">{{ $digits($plural($peopleCount, 'usuario', 'usuarios')) }}</td>
                                            @endif
                                            <td x-html="dg(plural(totals.events, 'movimiento', 'movimientos'))">{{ $digits($plural($history->count(), 'movimiento', 'movimientos')) }}</td>
                                            <td x-html="dg(tones(totals))">{{ $digits($toneText) }}</td>
                                        </tr>
                                    </tfoot>
                                </table>
                            </div>
                        @endif
                    </div>
                        @if ($historyTotal > $history->count())
                            <p class="dash-muted" role="status">Se muestran los {{ $digits((string) $history->count()) }} movimientos más recientes de {{ $digits((string) $historyTotal) }}. Elige un periodo más corto para ver los demás.</p>
                        @endif
                    </div>
            </section>

            <aside class="sua-aside" aria-label="Periodo y resumen del historial">
                @include('livewire.time-control.admin.partials.attendance-period', [
                    'ownMode' => true, 'periodAction' => 'consultHistory', 'periodButton' => 'Consultar historial',
                    'periodNote' => 'Elige las fechas del historial.',
                    // Sin el día de la semana: ya va arriba en «Del lunes … al miércoles …» y así la fecha cabe en un renglón
                    'periodWeekday' => false,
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
    {{-- Globo de las tablas de respaldos: uno solo, creado una vez al final del body y fuera de lo que Livewire vuelve a dibujar
         (si Livewire lo tocara al actualizarse sola la página, el globo quedaría visible, vacío y trabado). Se esconde sobre los
         iconos de Acción, al salir de la fila, al desplazar la página o una tabla y cuando la fila ya no existe tras una actualización. --}}
    @script
    <script>
        // 5 filas a la vez en cada tabla (ver [data-sua-fit] en los estilos): se vuelve a medir cuando cambian las filas
        // (al elegir otro usuario, filtrar o buscar) o el ancho
        window.suaFit ??= (box, visible = 5) => {
            if (! box || box._suaFit) return;
            let frame = null;
            const fit = () => {
                frame = null;
                const table = box.querySelector('table');
                if (! table) return;
                // (con decimales: así las filas se acomodan exactas bajo el encabezado y no asoma media línea)
                const head = table.tHead?.getBoundingClientRect().height ?? 0;
                const foot = table.tFoot?.getBoundingClientRect().height ?? 0;
                const rows = [...(table.tBodies[0]?.rows ?? [])].filter(row => row.getClientRects().length > 0);
                const more = rows.length > visible;
                box.style.setProperty('--sua-head', head + 'px');
                box.style.setProperty('--sua-foot', foot + 'px');
                box.classList.toggle('is-scrolling', more);
                if (! more) { box.style.maxHeight = ''; return; }
                const shown = rows.slice(0, visible).reduce((sum, row) => sum + row.getBoundingClientRect().height, 0);
                // (más lo que ocupa la barra horizontal, si la hay)
                const bar = box.offsetHeight - box.clientHeight;
                box.style.maxHeight = (head + shown + foot + Math.max(0, bar)) + 'px';
            };
            // (en cuanto termina el cambio, sin esperar al siguiente cuadro de la pantalla)
            const later = () => { frame ??= setTimeout(fit, 0); };
            box._suaFit = { resize: new ResizeObserver(later), changes: new MutationObserver(list => { if (list.some(item => item.target !== box)) later(); }) };
            box._suaFit.resize.observe(box);
            box._suaFit.changes.observe(box, { childList: true, subtree: true, attributes: true, attributeFilter: ['style', 'class'] });
            fit();
        };
        // (data-sua-fit="4": Usuarios muestra 4 filas a la vez; las demás tablas, 5)
        document.querySelectorAll('[data-sua-backups] [data-sua-fit]').forEach(box => window.suaFit(box, Number(box.dataset.suaFit) || 5));

        // La barra de las tablas solo se ve con el puntero dentro (ver los estilos). Chrome no la vuelve a pintar cuando el
        // puntero entra o sale: aquí se le obliga, sin mover lo que ya se había desplazado
        if (! window.suaBarHover) {
            window.suaBarHover = true;
            const repaint = event => {
                const box = event.target;
                if (! (box instanceof Element) || ! box.matches('[data-sua-backups] :is([data-sua-fit], .sua-ex-scroll)')) return;
                const top = box.scrollTop, left = box.scrollLeft;
                box.style.overflow = 'hidden';
                void box.offsetWidth;
                box.style.overflow = '';
                box.scrollTop = top;
                box.scrollLeft = left;
            };
            document.addEventListener('pointerenter', repaint, true);
            document.addEventListener('pointerleave', repaint, true);
        }

        window.suaTip ??= (() => {
            let box, path, note, state, row = null, timer, copied = false;
            const ensure = () => {
                if (box?.isConnected) return;
                box = document.createElement('div');
                box.className = 'sua-balloon';
                box.setAttribute('role', 'tooltip');
                box.style.display = 'none';
                box.innerHTML = '<span class="sua-balloon-path"></span><span class="sua-balloon-note"><span></span> · <span></span></span>';
                path = box.children[0];
                [note, state] = box.children[1].children;
                document.body.appendChild(box);
            };
            const label = () => {
                state.textContent = copied ? 'Ruta copiada' : 'Clic para copiar la ruta';
                state.classList.toggle('is-copied', copied);
            };
            const api = {
                show(event, tip) {
                    ensure();
                    row = event.currentTarget;
                    path.textContent = tip.path;
                    note.textContent = tip.note;
                    copied = false;
                    label();
                    api.move(event);
                },
                // Sobre los iconos de Acción (descargar, editar, eliminar) el globo se esconde; al salir de ellos vuelve
                move(event) {
                    if (!box || !row) return;
                    if (event.target.closest('.sua-actions, a, button')) {
                        box.style.display = 'none';
                        return;
                    }
                    box.style.display = '';
                    box.style.left = `clamp(300px, ${event.clientX}px, calc(100vw - 300px))`;
                    box.style.top = `${event.clientY}px`;
                },
                hide() {
                    row = null;
                    if (box) box.style.display = 'none';
                },
                async copy(event, text) {
                    if (event.target.closest('a, button')) return;
                    try { await navigator.clipboard.writeText(text); } catch (error) {
                        const area = Object.assign(document.createElement('textarea'), { value: text });
                        area.style.position = 'fixed';
                        area.style.opacity = '0';
                        document.body.appendChild(area);
                        area.select();
                        document.execCommand('copy');
                        area.remove();
                    }
                    ensure();
                    copied = true;
                    label();
                    clearTimeout(timer);
                    timer = setTimeout(() => { copied = false; label(); }, 2000);
                },
            };
            addEventListener('scroll', api.hide, { capture: true, passive: true });
            document.addEventListener('livewire:navigating', api.hide);
            Livewire.hook('morphed', () => requestAnimationFrame(() => { if (row && (!row.isConnected || !row.matches(':hover'))) api.hide(); }));
            return api;
        })();
    </script>
    @endscript
</div>
