{{-- Carpeta de SUA (al final de Respaldos): la carpeta compartida como en el Explorador de Windows.
     - Arriba, fuera de la tarjeta, el título y cómo se usa.
     - En la tarjeta: Atrás, Subir un nivel, Ir a SUA (la casa: las carpetas de todos), la ruta (se puede copiar o escribir otra, como la barra de dirección) y, en la misma
       línea, Carpeta nueva y Subir archivos, que actúan en la carpeta abierta.
     - La tabla: clic en una carpeta para entrar; en un archivo se copia su ruta. En Acción: agregar (en las carpetas: subir
       archivos o crear una carpeta ahí) o descargar (en los archivos), editar (cambiar el nombre), mover y eliminar.
     - Para subir basta con soltar los archivos en la tabla (a la carpeta abierta) o encima de una carpeta (a esa carpeta). --}}
@php
    // El nombre de la carpeta abierta, el mismo que en la ruta (la raíz es «SUA»)
    $openName = end($crumbs)['name'];
    $folderCount = count($browse['folders']);
    $fileCount = count($browse['files']);
    $folderBytes = (int) collect($browse['files'])->sum('bytes');
    $totalText = collect([
        $folderCount ? $plural($folderCount, 'carpeta', 'carpetas') : null,
        $fileCount ? $plural($fileCount, 'archivo', 'archivos') : null,
        $fileCount ? $bytes($folderBytes) : null,
    ])->filter()->implode(' · ');
    // Año y mes de lo que hay en la carpeta abierta (de cuando se modificó), para los desplegables; por omisión se ve todo
    $exItems = collect($browse['folders'])->merge($browse['files']);
    $exYearOptions = collect([['value' => '', 'label' => 'Todos']])
        ->merge($exItems->map(fn (array $item): string => substr((string) $item['modified_at'], 0, 4))->filter()->unique()->sortDesc()->values()->map(fn (string $year): array => ['value' => $year, 'label' => $year]))->all();
    $exMonthOptions = collect([['value' => '', 'label' => 'Todos los meses']])
        ->merge($exItems->map(fn (array $item): string => substr((string) $item['modified_at'], 5, 2))->filter()->unique()->sortDesc()->values()->map(fn (string $month): array => ['value' => $month, 'label' => $monthOnly('2000-'.$month)]))->all();
    $uploadFailed = 'No se pudo subir. Vuelve a intentarlo; si sigue fallando, revisa la conexión con el servidor.';
    $backIcon = '<svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M19 12H5m0 0 6-6m-6 6 6 6" /></svg>';
    $upIcon = '<svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 19V5m0 0-6 6m6-6 6 6" /></svg>';
    $uploadIcon = '<svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75V16.5M16.5 7.5 12 3m0 0L7.5 7.5M12 3v13.5" /></svg>';
    $homeIcon = '<svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m2.25 12 8.954-8.955a1.126 1.126 0 0 1 1.591 0L21.75 12M4.5 9.75v10.125c0 .621.504 1.125 1.125 1.125H9.75v-4.875c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125V21h4.125c.621 0 1.125-.504 1.125-1.125V9.75M8.25 21h8.25" /></svg>';
    $plusIcon = '<svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" /></svg>';
    $copyIcon = '<svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M15.75 17.25v3.375c0 .621-.504 1.125-1.125 1.125h-9.75a1.125 1.125 0 0 1-1.125-1.125V7.875c0-.621.504-1.125 1.125-1.125H6.75a9.06 9.06 0 0 1 1.5.124m7.5 10.376h3.375c.621 0 1.125-.504 1.125-1.125V11.25c0-4.46-3.243-8.161-7.5-8.876a9.06 9.06 0 0 0-1.5-.124H9.375c-.621 0-1.125.504-1.125 1.125v3.5m7.5 10.375H9.375a1.125 1.125 0 0 1-1.125-1.125v-9.25m12 6.625v-1.875a3.375 3.375 0 0 0-3.375-3.375h-1.5a1.125 1.125 0 0 1-1.125-1.125v-1.5a3.375 3.375 0 0 0-3.375-3.375H8.25" /></svg>';
@endphp
<style>
    /* La tarjeta: la barra (ruta y botones) y la tabla, separadas por una línea gris */
    [data-sua-backups] .sua-explorer { position: relative; overflow: hidden; }
    [data-sua-backups] .sua-explorer > :not(.sua-drop-hint) + * { border-top: 1px solid var(--panel-border); }
    [data-sua-backups] .sua-archivos-head p.dash-muted { line-height: calc(.7em + 20px); }
    /* Atrás, Subir un nivel, la ruta y los botones en una línea, todos del alto de los botones y campos del panel (47px); si no caben, los botones bajan */
    [data-sua-backups] .sua-ex-bar { display: flex; flex-wrap: wrap; align-items: center; gap: 20px; padding: 20px; }
    [data-sua-backups] .sua-ex-nav { display: flex; min-width: 0; flex: 1 1 420px; align-items: center; gap: 20px; }
    [data-sua-backups] .sua-ex-bar .sua-icon { height: 47px; width: 47px; border-radius: 18px; }
    [data-sua-backups] .sua-ex-bar .sua-icon:disabled { cursor: not-allowed; opacity: .45; background: transparent; }
    [data-sua-backups] .sua-tools { display: flex; flex-wrap: wrap; align-items: center; gap: 20px; margin-left: auto; }
    [data-sua-backups] .sua-tools .dash-primary { display: inline-flex; width: auto; align-items: center; gap: 10px; cursor: pointer; }
    [data-sua-backups] .sua-tools .dash-primary > svg { height: 15px; width: 15px; }
    /* La ruta: como la barra de dirección del Explorador. Cada parte lleva a esa carpeta; clic en el espacio libre (o en copiar) para escribir o copiar la ruta */
    [data-sua-backups] .sua-address { display: flex; min-width: 0; height: 47px; flex: 1 1 auto; align-items: center; border: 1px solid var(--panel-border); border-radius: 18px; line-height: 15px; transition: background-color 150ms ease; }
    [data-sua-backups] .sua-address:focus-within { background: var(--panel-hover); }
    [data-sua-backups] .sua-crumbline { display: flex; min-width: 0; height: 100%; flex: 1 1 auto; align-items: center; gap: 10px; overflow-x: auto; white-space: nowrap; padding: 0 20px; cursor: text; scrollbar-width: none; }
    [data-sua-backups] .sua-crumbline::-webkit-scrollbar { display: none; }
    [data-sua-backups] .sua-path-input { min-width: 0; height: 100%; flex: 1 1 auto; padding: 0 20px; border: 0; background: transparent; color: var(--panel-text); font-size: 15px; outline: none; box-shadow: none; }
    [data-sua-backups] .sua-path-input:focus { outline: none; box-shadow: none; }
    [data-sua-backups] .sua-address-copy { display: inline-flex; height: 100%; flex: none; align-items: center; padding: 0 20px; color: var(--dash-muted); transition: color 150ms ease; }
    [data-sua-backups] .sua-address-copy:is(:hover, :focus-visible) { color: var(--panel-text); }
    [data-sua-backups] .sua-address-copy > svg { height: 18px; width: 18px; }
    [data-sua-backups] .sua-crumb { flex: none; color: var(--dash-muted); transition: color 150ms ease; }
    [data-sua-backups] button.sua-crumb:is(:hover, :focus-visible) { color: var(--panel-text); text-decoration: underline; text-underline-offset: 4px; }
    [data-sua-backups] .sua-crumb.is-here { color: var(--panel-text); }
    [data-sua-backups] .sua-crumb-sep { flex: none; color: var(--dash-muted); }
    [data-sua-backups] .sua-address-busy { flex: none; margin-left: auto; padding-left: 20px; color: var(--dash-muted); }
    /* Avisos (subido, subiendo, no se pudo) dentro de la tarjeta, abajo de la ruta */
    [data-sua-backups] .sua-ex-note { padding: 20px; line-height: calc(.7em + 20px); overflow-wrap: anywhere; }
    /* La tabla: el nombre a la izquierda (el título en medio) y lo demás centrado */
    [data-sua-backups] .sua-browser { min-width: 640px; }
    [data-sua-backups] .sua-browser :is(th, td):not(:first-child) { text-align: center; }
    /* «Nombre» arriba de los nombres (después del icono de 40px y sus 20px), no flotando en medio de la columna */
    [data-sua-backups] .sua-browser th:first-child { padding-left: 80px; text-align: left; }
    /* Pie (.sua-ex-foot): una línea lo separa de las filas; «Total» a la izquierda y la cuenta a la derecha, bajo los iconos */
    [data-sua-backups] .sua-browser td:not(:first-child) .sua-stack { align-items: center; }
    [data-sua-backups] .sua-browser .sua-actions { justify-content: center; }
    [data-sua-backups] .sua-browser tbody tr { cursor: pointer; }
    [data-sua-backups] .sua-browser tbody tr:focus { outline: none; }
    [data-sua-backups] .sua-browser tbody td { transition: background-color 150ms ease; }
    [data-sua-backups] .sua-browser tbody tr:is(:hover, :focus-visible, .is-target) td,
    html.module-dark-theme #main-content [data-sua-backups] .sua-browser tbody tr:is(:hover, :focus-visible, .is-target) td { background: var(--panel-hover) !important; }
    /* Icono de carpeta o de archivo en lugar de la foto: del mismo tamaño y con el borde gris */
    [data-sua-backups] .sua-kind { display: inline-flex; height: 40px; width: 40px; flex: none; align-items: center; justify-content: center; border-radius: 12px; border: 1px solid var(--panel-border); color: var(--panel-text); }
    [data-sua-backups] .sua-kind > svg { height: 18px; width: 18px; }
    /* En las carpetas no hay descargar: su lugar queda vacío para que los demás iconos queden en la misma columna que en los archivos */
    [data-sua-backups] .sua-icon.is-blank { visibility: hidden; }
    /* Barra del buscador, el año y el mes (la misma de Usuarios), abajo de la ruta: con sus 20px por lado. Dentro de su bloque, una
       sola línea gris entre la barra, la tabla y el Total, como entre la ruta y lo demás */
    [data-sua-backups] .sua-ex-filters { border-bottom: 0; }
    [data-sua-backups] .sua-explorer > [data-testid="sua-ex-filter"] > * + * { border-top: 1px solid var(--panel-border); }
    /* Encabezado y pie con 20px arriba y abajo, como en las otras tablas */
    [data-sua-backups] .sua-browser th { padding-top: 20px; padding-bottom: 20px; }
    [data-sua-backups] .sua-browser tbody tr.sua-files-none { cursor: default; }
    [data-sua-backups] .sua-browser tbody tr.sua-files-none td { padding-top: 40px; padding-bottom: 40px; text-align: center; }
    /* Siempre del mismo alto, se abra la carpeta que se abra: el encabezado (55px: 20px arriba y abajo) y 4 filas de 87px
       (403px), como Usuarios y las otras tablas. Con más de 5, las filas se desplazan dentro (y se acomodan de fila en fila) y el encabezado se
       queda fijo; el Total va abajo, fuera del scroll, siempre en el mismo lugar */
    [data-sua-backups] .sua-ex-list { --sua-ex-height: 403px; --sua-head: 55px; }
    [data-sua-backups] .sua-ex-scroll { height: var(--sua-ex-height); overflow: auto; overscroll-behavior: contain; scroll-snap-type: y mandatory; scroll-padding-top: var(--sua-head); }
    [data-sua-backups] .sua-ex-scroll tbody tr { scroll-snap-align: start; }
    [data-sua-backups] .sua-ex-foot { display: flex; align-items: center; justify-content: space-between; gap: 20px; padding: 20px; line-height: 15px; }
    /* Carpeta vacía: el aviso en lugar de la tabla, del mismo alto */
    [data-sua-backups] .sua-folder-empty { display: flex; height: var(--sua-ex-height); align-items: center; justify-content: center; padding: 20px; line-height: calc(.7em + 20px); text-align: center; }
    /* Mientras se abre otra carpeta, la tabla se aclara y no se puede presionar (así se nota que el clic sí se tomó) */
    [data-sua-backups] .sua-ex-list { transition: opacity 150ms ease, background-color 150ms ease; }
    [data-sua-backups] .sua-ex-list.is-busy { opacity: .5; pointer-events: none; }
    /* Menú del icono de agregar de una carpeta (Subir archivos aquí / Crear carpeta aquí), junto al icono */
    [data-sua-backups] .sua-add-menu { position: fixed; z-index: 60; display: flex; min-width: 240px; flex-direction: column; overflow: hidden; border: 1px solid var(--panel-border); border-radius: 18px; background: var(--panel-surface); box-shadow: 0 14px 40px rgba(0, 0, 0, .14); }
    [data-sua-backups] .sua-add-menu > button { display: flex; align-items: center; gap: 15px; padding: 20px; color: var(--panel-text); line-height: 15px; text-align: left; white-space: nowrap; transition: background-color 150ms ease; }
    [data-sua-backups] .sua-add-menu > button + button { border-top: 1px solid var(--panel-border); }
    [data-sua-backups] .sua-add-menu > button:is(:hover, :focus-visible) { background: var(--panel-hover); outline: none; }
    [data-sua-backups] .sua-add-menu > button > svg { height: 18px; width: 18px; flex: none; }
    [data-sua-backups] .sua-icon.is-on { background: var(--panel-hover); }
    /* Al arrastrar archivos encima: la tabla cambia de fondo (o solo la carpeta de abajo) y un aviso dice a dónde se suben */
    [data-sua-backups] .sua-drop.is-over:not(.is-on-folder) .sua-ex-list { background: var(--panel-hover); }
    [data-sua-backups] .sua-drop-hint { position: absolute; left: 50%; bottom: 20px; z-index: 2; max-width: calc(100% - 40px); transform: translateX(-50%); padding: 20px; border: 1px solid var(--panel-border); border-radius: 18px; background: var(--panel-surface); line-height: 15px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; pointer-events: none; box-shadow: 0 14px 40px rgba(0, 0, 0, .12); }
</style>

<section aria-label="Carpeta de SUA" class="min-w-0" data-testid="sua-archivos" wire:key="sua-explorer">
    <div class="dash-head sua-archivos-head">
        <div class="min-w-0">
            <h2 class="dash-h2">Carpeta de SUA</h2>
            <p class="dash-muted">Recórrela como en el Explorador de Windows: clic en una carpeta para entrar. Para subir, arrastra los respaldos a la tabla o encima de una carpeta (hasta {{ $uploadLimitText }} por archivo). Editar, mover y eliminar piden tu contraseña y el código del autenticador.</p>
        </div>
    </div>
    <div class="sua-drop min-w-0"
         x-data="{
             menu: { open: false, path: '', name: '', top: 0, right: 0 }, rowPath: '', rowName: '',
             {{-- Icono de agregar de una carpeta: el menú sale abajo del icono, alineado a su derecha --}}
             openMenu(event, path, name) {
                 const box = event.currentTarget.getBoundingClientRect();
                 const again = this.menu.open && this.menu.path === path;
                 this.menu = { open: ! again, path, name, top: Math.round(box.bottom + 10), right: Math.round(document.documentElement.clientWidth - box.right) };
             },
             uploadHere() {
                 this.rowPath = this.menu.path; this.rowName = this.menu.name; this.menu.open = false;
                 this.$refs.rowUpload.click();
             },
             over: 0, overPath: '', overName: '', uploading: false, progress: 0, sending: '', failed: '', openName: @js($openName),
             limit: {{ (int) $uploadLimitBytes }}, limitText: @js($uploadLimitText), blocked: @js($blockedExtensions),
             size(bytes) { return bytes >= 1073741824 ? (bytes / 1073741824).toFixed(1) + ' GB' : (bytes / 1048576).toFixed(1) + ' MB'; },
             folders(event) {
                 return [...(event.dataTransfer.items || [])].some((item) => item.kind === 'file' && item.webkitGetAsEntry && item.webkitGetAsEntry()?.isDirectory);
             },
             {{-- Antes de subir se revisa cada archivo: los que pesan más que el tope del servidor o son programas no se mandan
                  (y se dice cuál y por qué); los demás se suben juntos a la carpeta abierta o a la carpeta sobre la que se soltaron --}}
             send(list, path = '', name = '') {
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
                 this.sending = (ready.length === 1 ? ready[0].name : ready.length + ' archivos') + ' a ' + (name || this.openName);
                 $wire.set('uploadTarget', path, false);
                 $wire.uploadMultiple('uploads', ready,
                     () => { this.uploading = false; },
                     () => { this.uploading = false; this.failed = [this.failed, @js($uploadFailed)].filter(Boolean).join(' '); },
                     (event) => { this.progress = event.detail.progress; });
             },
             {{-- La fila de carpeta que está debajo del cursor (al soltar ahí, se sube a esa carpeta) --}}
             track(event) {
                 const row = event.target.closest('[data-drop-folder]');
                 this.overPath = row ? row.dataset.dropFolder : '';
                 this.overName = row ? row.dataset.dropName : '';
             },
             drop(event) {
                 const path = this.overPath, name = this.overName;
                 this.over = 0; this.overPath = ''; this.overName = '';
                 if (this.folders(event)) {
                     this.failed = 'No se suben carpetas completas: crea la carpeta con Carpeta nueva, entra a ella y arrastra sus archivos.';
                     return;
                 }
                 this.send(event.dataTransfer.files, path, name);
             },
         }"
         :class="{ 'is-over': over > 0, 'is-on-folder': over > 0 && overPath !== '' }"
         @dragenter.prevent="if ([...($event.dataTransfer?.types || [])].includes('Files')) over++"
         @dragover.prevent="track($event)"
         @dragleave="over = Math.max(0, over - 1); if (over === 0) { overPath = ''; overName = ''; }"
         @drop.prevent="drop($event)"
         @keydown.escape.window="menu.open = false" @scroll.window="menu.open = false" @resize.window="menu.open = false">
        <div class="dash-card sua-explorer min-w-0 !p-0" data-testid="sua-explorer">
            {{-- Atrás, Subir un nivel, la ruta y, donde se está parado, Carpeta nueva y Subir archivos --}}
            <div class="sua-ex-bar">
                <div class="sua-ex-nav">
                    <button type="button" wire:click="goBack" @disabled($trail === []) class="sua-icon focus:outline-none focus:ring-0" title="Atrás" aria-label="Atrás" data-testid="sua-back">{!! $backIcon !!}</button>
                    <button type="button" wire:click="goUp" @disabled($folder === '') class="sua-icon focus:outline-none focus:ring-0" title="Subir un nivel" aria-label="Subir un nivel" data-testid="sua-up">{!! $upIcon !!}</button>
                    <button type="button" wire:click="goHome" @disabled($folder === '') class="sua-icon focus:outline-none focus:ring-0" title="Ir a {{ $crumbs[0]['name'] }}: las carpetas de todos" aria-label="Ir a {{ $crumbs[0]['name'] }}, las carpetas de todos" data-testid="sua-home">{!! $homeIcon !!}</button>
                    <div class="sua-address" wire:key="sua-address-{{ md5($folderPath) }}"
                         x-data="{ editing: false, value: @js($folderPath),
                                   edit() { this.editing = true; this.$nextTick(() => { this.$refs.path.focus(); this.$refs.path.select(); }); },
                                   reset() { this.editing = false; this.value = @js($folderPath); } }">
                        <nav x-show="! editing" class="sua-crumbline" aria-label="Ruta de la carpeta" data-testid="sua-crumbs" title="Clic aquí para escribir o copiar la ruta"
                             x-init="$el.scrollLeft = $el.scrollWidth" @click.self="edit()">
                            @foreach ($crumbs as $crumb)
                                @if (! $loop->first)<span class="sua-crumb-sep" aria-hidden="true" @click="edit()">›</span>@endif
                                @if ($loop->last)
                                    <span class="sua-crumb is-here" aria-current="page" @click="edit()">{{ $crumb['name'] }}</span>
                                @else
                                    <button type="button" wire:click="openFolder(@js($crumb['path']))" class="sua-crumb focus:outline-none focus:ring-0">{{ $crumb['name'] }}</button>
                                @endif
                            @endforeach
                            <span wire:loading.delay wire:target="openFolder, goBack, goUp, goTo, goHome" class="sua-address-busy" role="status">Abriendo…</span>
                        </nav>
                        {{-- La ruta completa como texto: se copia, o se escribe otra y Enter para ir; Esc regresa --}}
                        <input x-show="editing" x-cloak x-ref="path" x-model="value" type="text" spellcheck="false" autocomplete="off" class="sua-path-input"
                               aria-label="Escribe la ruta de una carpeta y presiona Enter" data-testid="sua-path-input"
                               @keydown.enter.prevent="editing = false; $wire.goTo(value)" @keydown.escape.prevent="reset()" @blur="reset()">
                        <button type="button" class="sua-address-copy focus:outline-none focus:ring-0" title="Copiar la ruta" aria-label="Copiar la ruta {{ $folderPath }}"
                                @mousedown.prevent @click="suaTip.copy($event, @js($folderPath))">{!! $copyIcon !!}</button>
                    </div>
                </div>
                <div class="sua-tools">
                    <button type="button" wire:click="openNewFolder" class="dash-chip focus:outline-none focus:ring-0" title="Crear una carpeta en {{ $openName }}" data-testid="sua-new-folder">Carpeta nueva</button>
                    <label for="sua-upload" class="dash-primary focus-within:outline-none" title="Subir archivos a {{ $openName }}" data-testid="sua-upload-button">{!! $uploadIcon !!}<span>Subir archivos</span></label>
                    <input id="sua-upload" type="file" multiple class="sr-only" @change="send($event.target.files); $event.target.value = ''">
                </div>
            </div>

            {{-- Avisos: lo que se subió, lo que se está subiendo y lo que no se pudo --}}
            @if ($folderNotice)
                <p class="sua-ex-note" role="status" data-testid="sua-folder-notice">{{ $folderNotice }}</p>
            @endif
            <p x-show="uploading" x-cloak class="sua-ex-note sua-muted" role="status" x-text="progress < 100 ? 'Subiendo ' + sending + '… ' + progress + ' %' : 'Guardando ' + sending + '…'"></p>
            <p x-show="failed" x-cloak x-text="failed" class="sua-ex-note text-red-700" role="alert"></p>

            {{-- Buscador (nombre o fecha) a la izquierda y año y mes a la derecha, como en las otras tablas. Se limpian al abrir otra
                 carpeta (el bloque se dibuja de nuevo) y el Total cuenta lo que coincide --}}
            <div wire:key="sua-ex-filter-{{ md5($folder) }}" data-testid="sua-ex-filter" x-data="{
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
                get totals() {
                    const rows = this.found();
                    const files = rows.filter(row => row.dataset.kind === 'file');
                    return { all: rows.length, folders: rows.length - files.length, files: files.length, bytes: files.reduce((sum, row) => sum + Number(row.dataset.bytes || 0), 0) };
                },
                get totalText() {
                    const t = this.totals;
                    if (t.all === 0) return 'Ninguno coincide';
                    return [t.folders ? this.plural(t.folders, 'carpeta', 'carpetas') : '', t.files ? this.plural(t.files, 'archivo', 'archivos') : '', t.files ? this.size(t.bytes) : ''].filter(Boolean).join(' · ');
                },
                {{-- Las listas flotan fuera de la tarjeta: se reconoce cuál de los dos desplegables eligió por su uid --}}
                pick(event, wrap) {
                    const list = event.target.closest?.('[data-panel-select-list]');
                    wrap.querySelectorAll('[data-ex-pick]').forEach(holder => {
                        const select = holder.querySelector('[x-data]');
                        if (select && (select.contains(event.target) || (list && list.getAttribute('data-panel-select-list') === Alpine.$data(select).uid))) this[holder.dataset.exPick] = event.detail.value;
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
            @if ($folderCount + $fileCount > 0)
                <div class="sua-users-bar sua-ex-filters" data-testid="sua-ex-filters">
                    <label class="sua-users-search relative block">
                        <span class="sr-only">Buscar en {{ $openName }}</span>
                        <svg class="pointer-events-none absolute left-[20px] top-1/2 h-[15px] w-[15px] -translate-y-1/2 text-[var(--dash-muted)]" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="m21 21-4.35-4.35m2.35-5.65a8 8 0 1 1-16 0 8 8 0 0 1 16 0Z"/></svg>
                        <input type="search" x-model="q" autocomplete="off" placeholder="Buscar carpeta o archivo..." class="dash-field w-full pl-[50px] pr-[20px] leading-none focus:ring-0">
                    </label>
                    <div class="sua-pickers" @panel-select.window="pick($event, $el)">
                        <div class="sua-picker-year" data-ex-pick="year"><x-panel-select id="sua-ex-year" label="Año" :selected="''" :options="$exYearOptions" marked floating class="w-full" /></div>
                        <div class="sua-picker-month" data-ex-pick="month"><x-panel-select id="sua-ex-month" label="Mes" :selected="''" :options="$exMonthOptions" marked floating class="w-full" /></div>
                    </div>
                </div>
            @endif
            {{-- Lo que hay en la carpeta abierta --}}
            <div class="sua-ex-list" wire:loading.delay.class="is-busy" wire:target="openFolder, goBack, goUp, goTo, goHome">
            @if ($folderCount + $fileCount === 0)
                <p class="sua-folder-empty sua-muted" role="status" data-testid="sua-folder-empty">Esta carpeta está vacía. Arrastra aquí los respaldos o usa Subir archivos.</p>
            @else
                <div class="attendance-scrollbar sua-scroll sua-ex-scroll" wire:key="sua-ex-scroll-{{ md5($folder) }}">
                    <table class="sua-table sua-browser" data-testid="sua-browser">
                        <colgroup><col><col style="width: 190px;"><col style="width: 260px;"></colgroup>
                        <thead>
                            <tr><th scope="col">Nombre</th><th scope="col">Modificado</th><th scope="col">Acción</th></tr>
                        </thead>
                        <tbody>
                            {{-- Carpetas: al dar clic se entra; abajo del nombre, cuántas cosas tiene --}}
                            @foreach ($browse['folders'] as $item)
                                <tr wire:key="sua-browse-dir-{{ md5($item['path']) }}" data-kind="folder" data-search="{{ $item['name'] }} {{ $dateTime($item['modified_at']) }}" data-year="{{ substr((string) $item['modified_at'], 0, 4) }}" data-month="{{ substr((string) $item['modified_at'], 5, 2) }}" x-show="match($el)" tabindex="0" role="button" aria-label="Abrir la carpeta {{ $item['name'] }}"
                                    data-drop-folder="{{ $item['path'] }}" data-drop-name="{{ $item['name'] }}" :class="{ 'is-target': overPath === @js($item['path']) }"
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
                                            <button type="button" @click="openMenu($event, @js($item['path']), @js($item['name']))" :class="{ 'is-on': menu.open && menu.path === @js($item['path']) }"
                                                    class="sua-icon focus:outline-none focus:ring-0" title="Agregar en {{ $item['name'] }}: subir archivos o crear una carpeta" aria-label="Agregar en la carpeta {{ $item['name'] }}" aria-haspopup="menu" data-testid="sua-add">{!! $plusIcon !!}</button>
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
                                <tr wire:key="sua-browse-file-{{ md5($item['path']) }}" data-kind="file" data-search="{{ $item['name'] }} {{ $dateTime($item['modified_at']) }}" data-year="{{ substr((string) $item['modified_at'], 0, 4) }}" data-month="{{ substr((string) $item['modified_at'], 5, 2) }}" data-bytes="{{ $item['bytes'] }}" x-show="match($el)" @mouseenter="suaTip.show($event, @js($tip))" @mousemove="suaTip.move($event)" @mouseleave="suaTip.hide()" @click="suaTip.copy($event, @js($fullPath))">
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
                            <tr class="sua-files-none" x-show="totals.all === 0" x-cloak data-testid="sua-ex-none">
                                <td colspan="3" class="sua-muted">Nada en esta carpeta coincide con la búsqueda.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            @endif
            </div>
            {{-- Pie: siempre al fondo de la tarjeta, haya una fila o muchas (con una búsqueda, cuenta lo que coincide) --}}
            <div class="sua-ex-foot" data-testid="sua-folder-total"><span>Total</span><span @if ($folderCount + $fileCount > 0) x-html="dg(totalText)" @endif>{{ $folderCount + $fileCount === 0 ? 'Vacía' : $digits($totalText) }}</span></div>
            </div>


            {{-- Menú del icono de agregar de una carpeta --}}
            <div x-show="menu.open" x-cloak x-transition.opacity.duration.150ms class="sua-add-menu" role="menu" :style="`top:${menu.top}px; right:${menu.right}px`"
                 @click.outside="if (! $event.target.closest('[data-testid=sua-add]')) menu.open = false">
                <button type="button" role="menuitem" @click="uploadHere()">{!! $uploadIcon !!}<span x-text="'Subir archivos a ' + menu.name"></span></button>
                <button type="button" role="menuitem" @click="menu.open = false; $wire.openNewFolder(menu.path)">{!! $folderIcon !!}<span x-text="'Crear una carpeta en ' + menu.name"></span></button>
            </div>
            <input x-ref="rowUpload" type="file" multiple class="sr-only" tabindex="-1" aria-hidden="true" @change="send($event.target.files, rowPath, rowName); $event.target.value = ''">

            {{-- Mientras se arrastran archivos: a dónde se van a subir --}}
            <p x-show="over > 0" x-cloak class="sua-drop-hint" role="status" x-text="'Suelta para subir a ' + (overName || openName)"></p>
        </div>
    </div>
</section>
