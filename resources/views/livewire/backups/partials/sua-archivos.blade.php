{{-- Archivos: la carpeta compartida como en el Explorador de Windows. Arriba la ruta (para regresar) y los botones Carpeta
     nueva y Subir respaldos; la tabla con las carpetas y los archivos de la carpeta abierta (al dar clic en una carpeta se
     entra; en un archivo se copia su ruta) y, en Acción, descargar, mover y eliminar. Los respaldos también se suben
     arrastrándolos a cualquier parte de la tabla. A la derecha, lo que tiene la carpeta y cómo funciona. --}}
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
    $browseStats = collect([
        ['Archivos', $digits((string) $fileCount)],
        ['Carpetas', $digits((string) $folderCount)],
        ['Peso de los archivos', $digits($bytes($folderBytes))],
        ['Tope por archivo', $digits($uploadLimitText)],
    ])->sortBy(fn (array $row): string => \Illuminate\Support\Str::lower(\Illuminate\Support\Str::ascii($row[0])))->values()->all();
@endphp
<style>
    /* Como la tabla de usuarios: el nombre a la izquierda (el título en medio) y lo demás centrado */
    [data-sua-backups] .sua-browser { min-width: 600px; }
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
    /* Ruta para regresar: cada carpeta se puede abrir; la abierta va sin enlace */
    /* Es un párrafo como los demás textos grises: 20px abajo del título y, si no cabe, 20px entre renglones */
    [data-sua-backups] .sua-crumbbar { padding: 20px; border-bottom: 1px solid var(--panel-border); }
    [data-sua-backups] .sua-crumbs { font-size: 15px; line-height: calc(.7em + 20px); overflow-wrap: anywhere; }
    /* Carpeta vacía: el aviso abajo de la ruta, dentro de la misma tarjeta */
    [data-sua-backups] .sua-folder-empty { padding: 40px 20px; line-height: calc(.7em + 20px); text-align: center; }
    [data-sua-backups] .sua-crumb-sep { margin: 0 10px; }
    /* Entre la ruta y la tabla, los mismos 20px que en los demás apartados */
    [data-sua-backups] .sua-drop > .dash-head { margin-bottom: 0; align-items: center; }
    /* En las carpetas no hay descargar: su lugar queda vacío para que mover y eliminar queden en la misma columna que en los archivos */
    [data-sua-backups] .sua-icon.is-blank { visibility: hidden; }
    /* Mientras se abre otra carpeta, la tabla se aclara y no se puede presionar (así se nota que el clic sí se tomó) */
    [data-sua-backups] .sua-drop .sua-table-card { transition: opacity 150ms ease, background-color 150ms ease; }
    [data-sua-backups] .sua-drop .is-busy { opacity: .5; pointer-events: none; }
    [data-sua-backups] .sua-archivos-notes p { overflow-wrap: anywhere; }
    [data-sua-backups] .sua-crumb { color: var(--dash-muted); transition: color 150ms ease; }
    [data-sua-backups] button.sua-crumb:is(:hover, :focus-visible) { color: var(--panel-text); text-decoration: underline; text-underline-offset: 4px; }
    [data-sua-backups] .sua-crumb.is-here { color: var(--panel-text); }
    [data-sua-backups] .sua-tools { display: flex; flex-wrap: wrap; align-items: center; gap: 15px; }
    [data-sua-backups] .sua-tools .dash-primary { width: auto; cursor: pointer; }
    /* Al arrastrar archivos encima: cambia el fondo (el borde se queda gris) y el aviso de abajo dice dónde se van a subir */
    [data-sua-backups] .sua-drop .sua-table-card,
    [data-sua-backups] .sua-drop .sua-dropzone { transition: background-color 150ms ease; }
    [data-sua-backups] .sua-drop.is-over :is(.sua-table-card, .sua-dropzone) { background: var(--panel-hover); }
    [data-sua-backups] .sua-dropzone { display: flex; flex-direction: column; align-items: center; gap: 20px; padding: 40px 20px; border: 1px dashed var(--panel-border); border-radius: 18px; text-align: center; line-height: calc(.7em + 20px); }
</style>

<div class="sua-layout" wire:key="sua-section-archivos">
    <section aria-label="Archivos" class="flex min-w-0 flex-col gap-[50px]" data-testid="sua-archivos">
        @if (! $connected)
            <div class="dash-card sua-message" role="status" data-testid="sua-offline">
                <p class="dash-h2">No se pudo acceder a la carpeta de SUA</p>
                <p class="sua-muted">El CRM no puede leer {{ $root }}. Revisa que el servidor esté encendido, que la carpeta siga compartida y que el equipo del CRM tenga permiso para leer y escribir.</p>
            </div>
        @else
            <div class="sua-drop flex min-w-0 flex-col gap-[20px]"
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
                {{-- Ruta de la carpeta abierta y los botones; si no caben a un lado, los botones bajan --}}
                <div class="dash-head sua-head-wrap">
                    <div class="min-w-0">
                        <h2 class="dash-h2">{{ $openName }}</h2>
                    </div>
                    <div class="dash-meta sua-tools">
                        <button type="button" wire:click="openNewFolder" class="dash-chip focus:outline-none focus:ring-0" data-testid="sua-new-folder">Carpeta nueva</button>
                        <label for="sua-upload" class="dash-primary focus-within:outline-none" data-testid="sua-upload-button">Subir respaldos</label>
                        <input id="sua-upload" type="file" multiple class="sr-only" @change="send($event.target.files); $event.target.value = ''">
                    </div>
                </div>

                @if ($notice)
                    <p class="dash-card sua-muted" role="status" data-testid="sua-notice">{{ $notice }}</p>
                @endif
                <p x-show="uploading" x-cloak class="dash-card sua-muted" role="status" x-text="progress < 100 ? 'Subiendo ' + sending + '… ' + progress + ' %' : 'Guardando ' + sending + ' en la carpeta de SUA…'"></p>
                <p wire:loading.delay wire:target="openFolder" class="dash-card sua-muted" role="status">Abriendo la carpeta…</p>
                <p x-show="failed" x-cloak x-text="failed" class="dash-card text-red-700" role="alert"></p>

                {{-- La ruta va arriba dentro de la misma tarjeta que la tabla (como la barra de dirección del Explorador) --}}
                <div class="dash-card sua-table-card min-w-0 !p-0" x-data wire:loading.delay.class="is-busy" wire:target="openFolder">
                    <nav class="sua-crumbbar" aria-label="Ruta de la carpeta" data-testid="sua-crumbs">
                        <p class="sua-crumbs">@foreach ($crumbs as $crumb)@if (! $loop->first)<span class="sua-crumb-sep" aria-hidden="true">›</span>@endif @if ($loop->last)<span class="sua-crumb is-here" aria-current="page">{{ $crumb['name'] }}</span>@else<button type="button" wire:click="openFolder(@js($crumb['path']))" class="sua-crumb focus:outline-none focus:ring-0">{{ $crumb['name'] }}</button>@endif @endforeach</p>
                    </nav>
                @if ($folderCount + $fileCount === 0)
                    <p class="sua-folder-empty sua-muted" role="status" data-testid="sua-folder-empty">Esta carpeta está vacía. Arrastra aquí los respaldos o usa Subir respaldos.</p>
                @else
                        <div class="attendance-scrollbar sua-scroll overflow-x-auto">
                            <table class="sua-table sua-browser" data-testid="sua-browser">
                                <colgroup><col><col style="width: 190px;"><col style="width: 200px;"></colgroup>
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
                                                <span class="sua-actions" @click.stop>
                                                    <span class="sua-icon is-blank" aria-hidden="true"></span>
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

                <label for="sua-upload" class="sua-dropzone sua-muted cursor-pointer" data-testid="sua-dropzone">
                    <span x-text="over > 0 ? @js('Suelta los archivos para subirlos a '.$openName) : @js('Arrastra aquí los respaldos para subirlos a '.$openName)">Arrastra aquí los respaldos para subirlos a {{ $openName }}</span>
                    <span>O da clic para elegirlos · Hasta {{ $uploadLimitText }} por archivo</span>
                </label>
            </div>
        @endif
    </section>

    <aside class="sua-aside" aria-label="Lo que tiene la carpeta y cómo funciona">
        <section class="min-w-0">
            <div class="dash-head">
                <div class="min-w-0">
                    <h2 class="dash-h2">Esta carpeta</h2>
                    <p class="dash-muted">Lo que hay en {{ $openName }}, sin contar lo de sus carpetas.</p>
                </div>
            </div>
            <div class="dash-feed" data-testid="sua-folder-summary">
                @foreach ($browseStats as [$label, $value])
                    <div class="sua-stat"><span>{{ $label }}</span>{{ $value }}</div>
                @endforeach
            </div>
        </section>
        <section class="min-w-0">
            <div class="dash-head">
                <div class="min-w-0">
                    <h2 class="dash-h2">Cómo funciona</h2>
                    <p class="dash-muted">Subir respaldos y crear carpetas no quitan nada: se hacen sin contraseña.</p>
                </div>
            </div>
            <div class="dash-feed sua-archivos-notes">
                <p class="sua-usb-drive sua-muted">Mover y eliminar piden tu contraseña y el código del autenticador.</p>
                <p class="sua-usb-drive sua-muted">Nada se borra: eliminar manda la carpeta o el archivo a la papelera de la carpeta de SUA ({{ $root }}\.papelera), de donde se recupera.</p>
                <p class="sua-usb-drive sua-muted">Nunca se escribe encima: si ya hay un archivo con el mismo nombre, el nuevo se guarda como «RESPSUA (2).TBK».</p>
                <p class="sua-usb-drive sua-muted">Todo queda en el Historial con quién lo hizo.</p>
            </div>
        </section>
    </aside>
</div>
