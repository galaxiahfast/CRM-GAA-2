{{-- Subir archivos: la carpeta compartida de SUA en una sola tarjeta, como la Estructura de la memoria de Gestión de respaldos
     (y el Explorador de Windows):
     1. Arriba, qué es, cómo se usa y los botones Carpeta nueva y Subir archivos.
     2. Lo que tiene la carpeta abierta.
     3. Atrás, Subir un nivel y la ruta (cada parte lleva a esa carpeta).
     4. La tabla: clic en una carpeta para entrar; en un archivo se copia su ruta. En Acción: descargar, editar (cambiar el
        nombre), mover y eliminar.
     5. Abajo, la zona para arrastrar los respaldos (también se pueden soltar en cualquier parte de la tarjeta).
     A la derecha, qué se puede hacer aquí y qué pide contraseña. --}}
@php
    $openName = count($crumbs) > 1 ? end($crumbs)['name'] : 'Carpeta compartida';
    $folderCount = count($browse['folders']);
    $fileCount = count($browse['files']);
    $folderBytes = (int) collect($browse['files'])->sum('bytes');
    $totalText = collect([
        $folderCount ? $plural($folderCount, 'carpeta', 'carpetas') : null,
        $fileCount ? $plural($fileCount, 'archivo', 'archivos') : null,
        $fileCount ? $bytes($folderBytes) : null,
    ])->filter()->implode(' · ');
    $uploadFailed = 'No se pudo subir. Vuelve a intentarlo; si sigue fallando, revisa la conexión con el servidor.';
    $explorerStats = [
        ['Carpeta abierta', e($openName)],
        ['Carpetas', $digits((string) $folderCount)],
        ['Archivos', $digits((string) $fileCount)],
        ['Peso', $digits($bytes($folderBytes))],
        ['Tope por archivo', $digits($uploadLimitText)],
    ];
    $backIcon = '<svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M19 12H5m0 0 6-6m-6 6 6 6" /></svg>';
    $upIcon = '<svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 19V5m0 0-6 6m6-6 6 6" /></svg>';
    $uploadIcon = '<svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75V16.5M16.5 7.5 12 3m0 0L7.5 7.5M12 3v13.5" /></svg>';
    // Qué se puede hacer aquí, con el mismo icono que lleva en la tarjeta (así se reconoce dónde está cada cosa)
    $howTo = [
        [$uploadIcon, 'Subir', 'Arrastra los respaldos a la tarjeta o usa Subir archivos. Se guardan en la carpeta abierta.'],
        [$folderIcon, 'Carpeta nueva', 'Se crea dentro de la carpeta abierta. Para una persona nueva, créala en SUA con su nombre completo.'],
        [$editIcon, 'Editar', 'En la fila de la carpeta o del archivo: le cambia el nombre sin sacarlo de donde está.'],
        [$moveIcon, 'Mover', 'Lo pasa a otra carpeta, con todo lo que tiene si es una carpeta.'],
        [$trashIcon, 'Eliminar', 'Lo manda a la papelera de la carpeta de SUA, de donde se recupera.'],
        [$downloadIcon, 'Descargar', 'Solo en los archivos: baja una copia a tu equipo.'],
    ];
@endphp
<style>
    /* La tarjeta del explorador: cada parte separada por una línea gris, como la Estructura de la memoria */
    [data-sua-backups] .sua-explorer { overflow: hidden; }
    [data-sua-backups] .sua-explorer > * + * { border-top: 1px solid var(--panel-border); }
    [data-sua-backups] .sua-ex-head { display: flex; flex-wrap: wrap; align-items: center; gap: 20px; padding: 20px; }
    [data-sua-backups] .sua-ex-head > .min-w-0 { flex: 1 1 320px; }
    [data-sua-backups] .sua-ex-head p.dash-muted { line-height: calc(.7em + 20px); }
    [data-sua-backups] .sua-tools { display: flex; flex-wrap: wrap; align-items: center; gap: 20px; margin-left: auto; }
    [data-sua-backups] .sua-tools .dash-primary { display: inline-flex; width: auto; align-items: center; gap: 10px; cursor: pointer; }
    [data-sua-backups] .sua-tools .dash-primary > svg { height: 15px; width: 15px; }
    /* Lo que tiene la carpeta abierta: celdas con líneas a la derecha y abajo (las de la orilla se recortan); si no caben
       en un renglón, las de abajo se estiran para no dejar huecos */
    [data-sua-backups] .sua-ex-stats { display: flex; flex-wrap: wrap; overflow: hidden; }
    [data-sua-backups] .sua-ex-stat { display: flex; min-width: 0; flex: 1 1 170px; flex-direction: column; gap: 20px; padding: 20px; box-shadow: 1px 0 0 var(--panel-border), 0 1px 0 var(--panel-border); }
    [data-sua-backups] .sua-ex-stat > p { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; line-height: 15px; }
    /* Atrás, Subir un nivel y la ruta: la ruta se desliza de lado si es muy larga */
    [data-sua-backups] .sua-ex-bar { display: flex; align-items: center; gap: 20px; padding: 20px; }
    [data-sua-backups] .sua-ex-bar .sua-icon:disabled { cursor: not-allowed; opacity: .45; background: transparent; }
    [data-sua-backups] .sua-address { display: flex; min-width: 0; min-height: 40px; flex: 1 1 auto; align-items: center; gap: 10px; overflow-x: auto; white-space: nowrap; padding: 0 20px; border: 1px solid var(--panel-border); border-radius: 12px; line-height: 15px; scrollbar-width: none; }
    [data-sua-backups] .sua-address::-webkit-scrollbar { display: none; }
    [data-sua-backups] .sua-crumb { flex: none; color: var(--dash-muted); transition: color 150ms ease; }
    [data-sua-backups] button.sua-crumb:is(:hover, :focus-visible) { color: var(--panel-text); text-decoration: underline; text-underline-offset: 4px; }
    [data-sua-backups] .sua-crumb.is-here { color: var(--panel-text); }
    [data-sua-backups] .sua-crumb-sep { flex: none; color: var(--dash-muted); }
    [data-sua-backups] .sua-address-busy { flex: none; margin-left: auto; padding-left: 20px; color: var(--dash-muted); }
    /* Avisos (subido, subiendo, no se pudo) dentro de la tarjeta, abajo de la ruta */
    [data-sua-backups] .sua-ex-note { padding: 20px; line-height: calc(.7em + 20px); overflow-wrap: anywhere; }
    /* La tabla: el nombre a la izquierda (el título en medio) y lo demás centrado */
    [data-sua-backups] .sua-browser { min-width: 640px; }
    [data-sua-backups] .sua-browser :is(th, td):not(:first-child),
    [data-sua-backups] .sua-browser th:first-child { text-align: center; }
    [data-sua-backups] .sua-browser td:not(:first-child) .sua-stack { align-items: center; }
    [data-sua-backups] .sua-browser .sua-actions { justify-content: center; }
    [data-sua-backups] .sua-browser tbody tr { cursor: pointer; }
    [data-sua-backups] .sua-browser tbody tr:focus { outline: none; }
    [data-sua-backups] .sua-browser tbody td { transition: background-color 150ms ease; }
    [data-sua-backups] .sua-browser tbody tr:is(:hover, :focus-visible) td,
    html.module-dark-theme #main-content [data-sua-backups] .sua-browser tbody tr:is(:hover, :focus-visible) td { background: var(--panel-hover) !important; }
    /* Icono de carpeta o de archivo en lugar de la foto: del mismo tamaño y con el borde gris */
    [data-sua-backups] .sua-kind { display: inline-flex; height: 40px; width: 40px; flex: none; align-items: center; justify-content: center; border-radius: 12px; border: 1px solid var(--panel-border); color: var(--panel-text); }
    [data-sua-backups] .sua-kind > svg { height: 18px; width: 18px; }
    /* En las carpetas no hay descargar: su lugar queda vacío para que los demás iconos queden en la misma columna que en los archivos */
    [data-sua-backups] .sua-icon.is-blank { visibility: hidden; }
    /* Carpeta vacía: el aviso en lugar de la tabla */
    [data-sua-backups] .sua-folder-empty { padding: 40px 20px; line-height: calc(.7em + 20px); text-align: center; }
    /* Mientras se abre otra carpeta, la tabla se aclara y no se puede presionar (así se nota que el clic sí se tomó) */
    [data-sua-backups] .sua-ex-list { transition: opacity 150ms ease, background-color 150ms ease; }
    [data-sua-backups] .sua-ex-list.is-busy { opacity: .5; pointer-events: none; }
    /* Zona para arrastrar: al pasar archivos encima cambia el fondo (el borde se queda gris) */
    [data-sua-backups] .sua-ex-drop { padding: 20px; }
    [data-sua-backups] .sua-dropzone { display: flex; flex-direction: column; align-items: center; gap: 20px; padding: 40px 20px; border: 1px dashed var(--panel-border); border-radius: 18px; text-align: center; line-height: calc(.7em + 20px); transition: background-color 150ms ease; }
    [data-sua-backups] .sua-dropzone > svg { height: 24px; width: 24px; color: var(--panel-text); }
    [data-sua-backups] .sua-drop.is-over :is(.sua-ex-list, .sua-dropzone) { background: var(--panel-hover); }
    /* Qué puedes hacer aquí: el icono de la tarjeta y lo que hace */
    [data-sua-backups] .sua-how { display: flex; align-items: flex-start; gap: 20px; padding: 20px; }
    [data-sua-backups] .sua-how + .sua-how { border-top: 1px solid var(--panel-border); }
    [data-sua-backups] .sua-how-text { display: flex; min-width: 0; flex-direction: column; gap: 20px; padding-top: 15px; }
    [data-sua-backups] .sua-how-text > p { line-height: calc(.7em + 20px); overflow-wrap: anywhere; }
    [data-sua-backups] .sua-archivos-notes p { overflow-wrap: anywhere; }
</style>

<div class="sua-layout" wire:key="sua-section-archivos">
    <section aria-label="Subir archivos" class="flex min-w-0 flex-col gap-[50px]" data-testid="sua-archivos">
        @if (! $connected)
            <div class="dash-card sua-message" role="status" data-testid="sua-offline">
                <p class="dash-h2">No se pudo acceder a la carpeta de SUA</p>
                <p class="sua-muted">El CRM no puede leer {{ $root }}. Revisa que el servidor esté encendido, que la carpeta siga compartida y que el equipo del CRM tenga permiso para leer y escribir.</p>
            </div>
        @else
            <div class="sua-drop min-w-0"
                 x-data="{
                     over: 0, uploading: false, progress: 0, sending: '', failed: '',
                     limit: {{ (int) $uploadLimitBytes }}, limitText: @js($uploadLimitText), blocked: @js($blockedExtensions),
                     size(bytes) { return bytes >= 1073741824 ? (bytes / 1073741824).toFixed(1) + ' GB' : (bytes / 1048576).toFixed(1) + ' MB'; },
                     folders(event) {
                         return [...(event.dataTransfer.items || [])].some((item) => item.kind === 'file' && item.webkitGetAsEntry && item.webkitGetAsEntry()?.isDirectory);
                     },
                     {{-- Antes de subir se revisa cada archivo: los que pesan más que el tope del servidor o son programas no se mandan
                          (y se dice cuál y por qué); los demás se suben juntos a la carpeta abierta --}}
                     send(list) {
                         const files = [...(list || [])];
                         if (! files.length || this.uploading) return;
                         const extension = (name) => (name.includes('.') ? name.split('.').pop() : '').toLowerCase();
                         const problems = [];
                         const ready = files.filter((file) => {
                             if (this.blocked.includes(extension(file.name))) { problems.push(file.name + ' no se subió: no se suben programas ni scripts.'); return false; }
                             if (file.size > this.limit) { problems.push(file.name + ' no se subió: pesa ' + this.size(file.size) + ' y el servidor acepta hasta ' + this.limitText + ' por archivo.'); return false; }
                             return true;
                         });
                         this.failed = problems.join(' ');
                         if (! ready.length) return;
                         this.uploading = true; this.progress = 0;
                         this.sending = ready.length === 1 ? ready[0].name : ready.length + ' archivos';
                         $wire.uploadMultiple('uploads', ready,
                             () => { this.uploading = false; },
                             () => { this.uploading = false; this.failed = [this.failed, @js($uploadFailed)].filter(Boolean).join(' '); },
                             (event) => { this.progress = event.detail.progress; });
                     },
                     drop(event) {
                         this.over = 0;
                         if (this.folders(event)) {
                             this.failed = 'No se suben carpetas completas: crea la carpeta con Carpeta nueva, entra a ella y arrastra sus archivos.';
                             return;
                         }
                         this.send(event.dataTransfer.files);
                     },
                 }"
                 :class="{ 'is-over': over > 0 }"
                 @dragenter.prevent="if ([...($event.dataTransfer?.types || [])].includes('Files')) over++"
                 @dragover.prevent
                 @dragleave="over = Math.max(0, over - 1)"
                 @drop.prevent="drop($event)">
                <div class="dash-card sua-explorer min-w-0 !p-0" data-testid="sua-explorer">
                    {{-- 1. Qué es y cómo se usa; los botones para agregar --}}
                    <header class="sua-ex-head">
                        <div class="min-w-0">
                            <h2 class="dash-h2">Carpeta de SUA</h2>
                            <p class="dash-muted">Recórrela como en el Explorador de Windows: haz clic en una carpeta para entrar. Lo que subas se guarda en la carpeta que tengas abierta.</p>
                        </div>
                        <div class="sua-tools">
                            <button type="button" wire:click="openNewFolder" class="dash-chip focus:outline-none focus:ring-0" data-testid="sua-new-folder">Carpeta nueva</button>
                            <label for="sua-upload" class="dash-primary focus-within:outline-none" data-testid="sua-upload-button">{!! $uploadIcon !!}<span>Subir archivos</span></label>
                            <input id="sua-upload" type="file" multiple class="sr-only" @change="send($event.target.files); $event.target.value = ''">
                        </div>
                    </header>

                    {{-- 2. Lo que tiene la carpeta abierta (sin contar lo de sus carpetas) --}}
                    <div class="sua-ex-stats" data-testid="sua-folder-summary">
                        @foreach ($explorerStats as [$label, $value])
                            <div class="sua-ex-stat"><p class="sua-muted">{{ $label }}</p><p @if ($loop->first) title="{{ $folderPath }}" @endif>{!! $value !!}</p></div>
                        @endforeach
                    </div>

                    {{-- 3. Atrás, Subir un nivel y la ruta, como la barra de dirección del Explorador --}}
                    <div class="sua-ex-bar">
                        <button type="button" wire:click="goBack" @disabled($trail === []) class="sua-icon focus:outline-none focus:ring-0" title="Atrás" aria-label="Atrás" data-testid="sua-back">{!! $backIcon !!}</button>
                        <button type="button" wire:click="goUp" @disabled($folder === '') class="sua-icon focus:outline-none focus:ring-0" title="Subir un nivel" aria-label="Subir un nivel" data-testid="sua-up">{!! $upIcon !!}</button>
                        <nav class="sua-address" aria-label="Ruta de la carpeta" title="{{ $folderPath }}" data-testid="sua-crumbs"
                             x-init="$el.scrollLeft = $el.scrollWidth">
                            @foreach ($crumbs as $crumb)
                                @if (! $loop->first)<span class="sua-crumb-sep" aria-hidden="true">›</span>@endif
                                @if ($loop->last)
                                    <span class="sua-crumb is-here" aria-current="page">{{ $crumb['name'] }}</span>
                                @else
                                    <button type="button" wire:click="openFolder(@js($crumb['path']))" class="sua-crumb focus:outline-none focus:ring-0">{{ $crumb['name'] }}</button>
                                @endif
                            @endforeach
                            <span wire:loading.delay wire:target="openFolder, goBack, goUp" class="sua-address-busy" role="status">Abriendo…</span>
                        </nav>
                    </div>

                    {{-- Avisos: lo que se subió, lo que se está subiendo y lo que no se pudo --}}
                    @if ($notice)
                        <p class="sua-ex-note" role="status" data-testid="sua-notice">{{ $notice }}</p>
                    @endif
                    <p x-show="uploading" x-cloak class="sua-ex-note sua-muted" role="status" x-text="progress < 100 ? 'Subiendo ' + sending + '… ' + progress + ' %' : 'Guardando ' + sending + ' en la carpeta de SUA…'"></p>
                    <p x-show="failed" x-cloak x-text="failed" class="sua-ex-note text-red-700" role="alert"></p>

                    {{-- 4. Lo que hay en la carpeta abierta --}}
                    <div class="sua-ex-list" wire:loading.delay.class="is-busy" wire:target="openFolder, goBack, goUp">
                    @if ($folderCount + $fileCount === 0)
                        <p class="sua-folder-empty sua-muted" role="status" data-testid="sua-folder-empty">Esta carpeta está vacía. Arrastra aquí los respaldos o usa Subir archivos.</p>
                    @else
                        <div class="attendance-scrollbar sua-scroll overflow-x-auto">
                            <table class="sua-table sua-browser" data-testid="sua-browser">
                                <colgroup><col><col style="width: 190px;"><col style="width: 260px;"></colgroup>
                                <thead>
                                    <tr><th scope="col">Nombre</th><th scope="col">Modificado</th><th scope="col">Acción</th></tr>
                                </thead>
                                <tbody>
                                    {{-- Carpetas: al dar clic se entra; abajo del nombre, cuántas cosas tiene --}}
                                    @foreach ($browse['folders'] as $item)
                                        <tr wire:key="sua-browse-dir-{{ md5($item['path']) }}" tabindex="0" role="button" aria-label="Abrir la carpeta {{ $item['name'] }}"
                                            wire:click="openFolder(@js($item['path']))" @keydown.enter.prevent="$wire.openFolder(@js($item['path']))" title="Abrir la carpeta">
                                            <td>
                                                <span class="sua-person">
                                                    <span class="sua-kind" aria-hidden="true">{!! $folderIcon !!}</span>
                                                    <span class="sua-stack">
                                                        <span>{{ $item['name'] }}</span>
                                                        <span class="sua-muted">{{ $item['items'] === null ? 'Sin acceso' : ($item['items'] === 0 ? 'Vacía' : $digits($plural($item['items'], 'elemento', 'elementos'))) }}</span>
                                                    </span>
                                                </span>
                                            </td>
                                            <td>{{ $digits($dateTime($item['modified_at'])) }}</td>
                                            <td>
                                                <span class="sua-actions" @click.stop @keydown.enter.stop>
                                                    <span class="sua-icon is-blank" aria-hidden="true"></span>
                                                    <button type="button" wire:click="openFileAction('editar', @js($item['path']))" class="sua-icon focus:outline-none focus:ring-0" title="Editar: cambiar el nombre (pide contraseña y código del autenticador)" aria-label="Cambiar el nombre de la carpeta {{ $item['name'] }}">{!! $editIcon !!}</button>
                                                    <button type="button" wire:click="openFileAction('mover', @js($item['path']))" class="sua-icon focus:outline-none focus:ring-0" title="Mover la carpeta (pide contraseña y código del autenticador)" aria-label="Mover la carpeta {{ $item['name'] }}">{!! $moveIcon !!}</button>
                                                    <button type="button" wire:click="openFileAction('eliminar', @js($item['path']))" class="sua-icon is-danger focus:outline-none focus:ring-0" title="Eliminar la carpeta (va a la papelera; pide contraseña y código del autenticador)" aria-label="Eliminar la carpeta {{ $item['name'] }}">{!! $trashIcon !!}</button>
                                                </span>
                                            </td>
                                        </tr>
                                    @endforeach
                                    {{-- Archivos: el globo con su ruta completa y, al dar clic, se copia; abajo del nombre, lo que pesa --}}
                                    @foreach ($browse['files'] as $item)
                                        @php
                                            $fullPath = $root.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $item['path']);
                                            $tip = ['path' => $fullPath, 'note' => 'Se guardó el '.$dateTime($item['modified_at']).' · '.$bytes($item['bytes'])];
                                        @endphp
                                        <tr wire:key="sua-browse-file-{{ md5($item['path']) }}" @mouseenter="suaTip.show($event, @js($tip))" @mousemove="suaTip.move($event)" @mouseleave="suaTip.hide()" @click="suaTip.copy($event, @js($fullPath))">
                                            <td>
                                                <span class="sua-person">
                                                    <span class="sua-kind" aria-hidden="true">{!! $fileIcon !!}</span>
                                                    <span class="sua-stack">
                                                        <span>{{ $item['name'] }}</span>
                                                        <span class="sua-muted">{{ $digits($bytes($item['bytes'])) }}</span>
                                                    </span>
                                                </span>
                                            </td>
                                            <td>{{ $digits($dateTime($item['modified_at'])) }}</td>
                                            <td>
                                                <span class="sua-actions" @click.stop>
                                                    <a href="{{ route('sua-backups.download', $item['token']) }}" class="sua-icon focus:outline-none focus:ring-0" title="Descargar (se descarga como {{ $downloadAs($item['name']) }})" aria-label="Descargar {{ $item['name'] }}">{!! $downloadIcon !!}</a>
                                                    <button type="button" wire:click="openFileAction('editar', @js($item['path']))" class="sua-icon focus:outline-none focus:ring-0" title="Editar: cambiar el nombre (pide contraseña y código del autenticador)" aria-label="Cambiar el nombre de {{ $item['name'] }}">{!! $editIcon !!}</button>
                                                    <button type="button" wire:click="openFileAction('mover', @js($item['path']))" class="sua-icon focus:outline-none focus:ring-0" title="Mover (pide contraseña y código del autenticador)" aria-label="Mover {{ $item['name'] }}">{!! $moveIcon !!}</button>
                                                    <button type="button" wire:click="openFileAction('eliminar', @js($item['path']))" class="sua-icon is-danger focus:outline-none focus:ring-0" title="Eliminar (va a la papelera; pide contraseña y código del autenticador)" aria-label="Eliminar {{ $item['name'] }}">{!! $trashIcon !!}</button>
                                                </span>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                                <tfoot>
                                    <tr>
                                        <td>Total</td>
                                        <td colspan="2">{{ $digits($totalText) }}</td>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                    @endif
                    </div>

                    {{-- 5. Dónde soltar los respaldos (o dar clic para elegirlos) --}}
                    <div class="sua-ex-drop">
                        <label for="sua-upload" class="sua-dropzone sua-muted cursor-pointer" data-testid="sua-dropzone">
                            {!! $uploadIcon !!}
                            <span x-text="over > 0 ? @js('Suelta los archivos para subirlos a '.$openName) : @js('Arrastra aquí los respaldos para subirlos a '.$openName)">Arrastra aquí los respaldos para subirlos a {{ $openName }}</span>
                            <span>O da clic para elegirlos · Hasta {{ $uploadLimitText }} por archivo</span>
                        </label>
                    </div>
                </div>
            </div>
        @endif
    </section>

    <aside class="sua-aside" aria-label="Qué puedes hacer aquí y cómo funciona">
        <section class="min-w-0">
            <div class="dash-head">
                <div class="min-w-0">
                    <h2 class="dash-h2">Qué puedes hacer aquí</h2>
                    <p class="dash-muted">Cada cosa tiene su botón o su icono en la tarjeta.</p>
                </div>
            </div>
            <div class="dash-feed" data-testid="sua-how-to">
                @foreach ($howTo as [$icon, $title, $text])
                    <div class="sua-how">
                        <span class="sua-kind" aria-hidden="true">{!! $icon !!}</span>
                        <div class="sua-how-text"><p>{{ $title }}</p><p class="sua-muted">{{ $text }}</p></div>
                    </div>
                @endforeach
            </div>
        </section>
        <section class="min-w-0">
            <div class="dash-head">
                <div class="min-w-0">
                    <h2 class="dash-h2">Cómo funciona</h2>
                    <p class="dash-muted">Subir y crear carpetas no quitan nada: se hacen sin contraseña.</p>
                </div>
            </div>
            <div class="dash-feed sua-archivos-notes">
                <p class="sua-usb-drive sua-muted">Editar, mover y eliminar piden tu contraseña y el código del autenticador.</p>
                <p class="sua-usb-drive sua-muted">Nada se borra: eliminar manda la carpeta o el archivo a la papelera de la carpeta de SUA ({{ $root }}\.papelera), de donde se recupera.</p>
                <p class="sua-usb-drive sua-muted">Nunca se escribe encima: si ya hay un archivo con el mismo nombre, el nuevo se guarda como «RESPSUA (2).TBK».</p>
                <p class="sua-usb-drive sua-muted">Todo queda en el Historial con quién lo hizo.</p>
            </div>
        </section>
    </aside>
</div>
