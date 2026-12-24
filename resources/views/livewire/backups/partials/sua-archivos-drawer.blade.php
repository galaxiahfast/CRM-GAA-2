{{-- Panel lateral de Archivos, como el del respaldo (y la ficha de Organigrama): entra deslizándose por la derecha.
     - Carpeta nueva: solo el nombre (no pide contraseña: no quita nada).
     - Editar | Mover | Eliminar (pestañas, sobre la misma carpeta o archivo): cambiarle el nombre, a dónde se mueve, o mandarlo
       a la papelera; los tres piden contraseña y código del autenticador. --}}
@php
    $creating = $fileAction === 'carpeta';
    $moving = $fileAction === 'mover';
    $renaming = $fileAction === 'editar';
    $item = $fileItem;
    $fileTitle = $creating ? 'Carpeta nueva' : ($item['name'] ?? '');
    $fileSubtitle = $creating
        ? 'Dentro de '.$newFolderPath
        : (($item['is_dir'] ?? false)
            ? 'Carpeta · '.($item['items'] === null ? 'sin acceso' : ($item['items'] === 0 ? 'vacía' : $plural($item['items'], 'elemento', 'elementos'))).' · en '.$folderPath
            : 'Archivo · '.$bytes((int) ($item['bytes'] ?? 0)).' · en '.$folderPath);
    $fileSubmit = $creating ? 'createFolder' : ($renaming ? 'renameItem' : ($moving ? 'moveItem' : 'trashItem'));
    $fileButton = $creating ? 'Crear' : ($renaming ? 'Guardar nombre' : ($moving ? 'Mover' : 'Eliminar'));
    $verb = $renaming ? 'cambiar el nombre de' : ($moving ? 'mover' : 'eliminar');
    $rowTabs = ['editar' => 'Editar', 'mover' => 'Mover', 'eliminar' => 'Eliminar'];
    $needsIdentity = ! $creating;
@endphp
@if ($creating || $item !== null)
    @teleport('body')
        <div x-data="{ visible: true }" x-show="visible" @keydown.escape.window="visible = false; $wire.closeFileAction()"
             class="fixed inset-0 z-[200001] flex items-stretch justify-end bg-black/25" role="dialog" aria-modal="true" aria-labelledby="sua-file-title"
             data-administration-modal="sua-file" data-testid="sua-file-{{ $fileAction }}" wire:key="sua-file-drawer">
            <x-administration-modal-styles />
            <x-administration-drawer-styles />
            <style>
                /* Icono del encabezado */
                .sua-title-icon > svg { height: 24px; width: 24px; }
                /* Carpeta a donde se mueve: casilla redonda (se elige una sola). Mientras no se elige ninguna, el navegador las da
                   por «indeterminadas» y Organigrama las pinta con un guion: aquí se ven vacías */
                [data-administration-modal="sua-file"] .adm-sheet .adm-check.sua-move-radio:not(#_):not(#_) { border-radius: 9999px; }
                [data-administration-modal="sua-file"] .adm-sheet .adm-check.sua-move-radio:indeterminate:not(:checked):not(#_):not(#_) { border-color: var(--adm-line); background-color: var(--panel-surface, #fff); background-image: none; }
                html.module-dark-theme [data-administration-modal="sua-file"] .adm-sheet .adm-check.sua-move-radio:indeterminate:not(:checked):not(#_):not(#_) { background-color: #09090b; }
                [data-administration-modal="sua-file"] .adm-sheet .adm-list .adm-item { cursor: pointer; }
            </style>
            <div x-data="{ slid: false, pressedInside: false }" x-init="setTimeout(() => slid = true, 40)" :class="{ 'org-in': slid }"
                 @pointerdown.window.capture="pressedInside = $el.contains($event.target)"
                 @click.outside="if (pressedInside) return; visible = false; $wire.closeFileAction()"
                 class="sua-drawer administration-form-panel absolute inset-y-0 right-0 flex h-auto w-full flex-col overflow-hidden border-l border-zinc-200 bg-white shadow-2xl"
                 style="max-width: 600px; font-size: 15px; overscroll-behavior: contain;">
                <header class="flex flex-shrink-0 items-center justify-between gap-[20px] border-b border-zinc-200 bg-white p-[20px]">
                    <div class="flex min-w-0 items-center gap-[20px]">
                        <div class="admin-title-icon sua-title-icon flex shrink-0 items-center justify-center">{!! $creating || ($item['is_dir'] ?? false) ? $folderIcon : $fileIcon !!}</div>
                        <div class="flex min-w-0 flex-col">
                            <h1 id="sua-file-title" class="truncate text-[15px] font-semibold leading-[20px] text-black" title="{{ $fileTitle }}" style="margin: 0;">{{ $fileTitle }}</h1>
                            <p class="truncate text-[15px] leading-[20px] text-zinc-500" title="{{ $fileSubtitle }}" style="margin: 0;">{{ $fileSubtitle }}</p>
                        </div>
                    </div>
                    <button type="button" wire:click="closeFileAction" class="flex h-[50px] w-[50px] shrink-0 items-center justify-center rounded-xl border border-zinc-300 text-xl leading-none text-black transition hover:bg-zinc-100 focus:outline-none focus:ring-0" aria-label="Cerrar">&times;</button>
                </header>

                {{-- Pestañas de carpeta, como en Organigrama (al crear una carpeta, una sola) --}}
                <nav class="adm-tabs" aria-label="Acciones de {{ $fileTitle }}">
                    @if ($creating)
                        <button type="button" class="adm-tab is-on focus:outline-none focus:ring-0" aria-current="page">Crear</button>
                    @else
                        @foreach ($rowTabs as $tabKey => $tabLabel)
                            <button type="button" wire:click="switchFileAction('{{ $tabKey }}')" class="adm-tab {{ $fileAction === $tabKey ? 'is-on' : '' }} focus:outline-none focus:ring-0" @if ($fileAction === $tabKey) aria-current="page" @endif>{{ $tabLabel }}</button>
                        @endforeach
                    @endif
                </nav>

                <div x-data="{ hintUp: false, hintDown: false }" class="flex min-h-0 flex-1 flex-col">
                <div x-data="backupOverlayScroll()" x-init="$nextTick(() => { const c = $refs.scroller.firstElementChild; if (c) new ResizeObserver(() => update()).observe(c); })" x-effect="$nextTick(() => update())" class="adm-sheet relative min-h-0 flex-1 bg-white">
                <div x-ref="scroller" x-init="const check = () => { hintUp = $el.scrollTop > 2; hintDown = $el.scrollHeight - $el.clientHeight - $el.scrollTop > 20; }; const watcher = new ResizeObserver(check); watcher.observe($el); if ($el.firstElementChild) watcher.observe($el.firstElementChild); $el.addEventListener('scroll', check, { passive: true })" @scroll="update()" @mouseenter="update()" class="administration-form-scrollbar absolute inset-0 overflow-y-auto bg-white" style="overscroll-behavior: contain;">
                <div class="p-[20px] text-[15px]">
                        {{-- Como los paneles de Organigrama: bloques con su título, 20px entre todo, sin líneas entre bloque y bloque --}}
                        <div class="adm-stack" wire:key="sua-file-sheet-{{ $fileAction }}-{{ md5($fileTarget) }}">
                            @if ($creating)
                                <section class="adm-block">
                                    <h2 class="adm-title">Crear una carpeta</h2>
                                    <p class="adm-muted sua-dialog-text">Se crea dentro de {{ $newFolderPath }}. Para una persona nueva, créala en la raíz con su nombre completo, como las demás.</p>
                                    <div class="adm-field">
                                        <label for="sua-folder-name" class="adm-label">Nombre</label>
                                        <input id="sua-folder-name" type="text" wire:model="newFolderName" wire:keydown.enter="createFolder" maxlength="150" autocomplete="off" class="adm-input">
                                        @error('newFolderName')<p class="sua-dialog-text text-red-700">{{ $message }}</p>@enderror
                                        <p class="adm-muted sua-dialog-text">Sin estos caracteres: \ / : * ? " &lt; &gt; | y sin empezar con punto.</p>
                                    </div>
                                </section>
                            @elseif ($renaming)
                                @php($isDir = (bool) ($item['is_dir'] ?? false))
                                <section class="adm-block">
                                    <h2 class="adm-title">Cambiar el nombre</h2>
                                    <p class="adm-muted sua-dialog-text">{{ $isDir ? 'La carpeta se queda donde está, con todo lo que tiene' : 'El archivo se queda en la misma carpeta' }}; solo cambia su nombre. Si ya hay algo que se llame igual, no se cambia.</p>
                                    <div class="adm-field">
                                        <label for="sua-new-name" class="adm-label">Nombre nuevo</label>
                                        <input id="sua-new-name" type="text" wire:model="newName" value="{{ $newName }}" maxlength="150" autocomplete="off" class="adm-input">
                                        @error('newName')<p class="sua-dialog-text text-red-700">{{ $message }}</p>@enderror
                                        <p class="adm-muted sua-dialog-text">Sin estos caracteres: \ / : * ? " &lt; &gt; | y sin empezar con punto.@unless ($isDir) Deja la extensión (.TBK, .ZIP…) para que SUA lo reconozca.@endunless</p>
                                    </div>
                                </section>
                            @elseif ($moving)
                                <section class="adm-block"
                                         x-data="{ q: '', options: @js($moveOptions),
                                                   where(option) { if (option.value === @js(\App\Livewire\Backups\SuaBackups::ROOT_CHOICE)) return @js($root); return 'En ' + [@js($crumbs[0]['name'])].concat(option.label.split('\\').slice(0, -1)).join(' › '); },
                                                   norm(text) { return String(text || '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, ''); },
                                                   get shown() { const tokens = this.norm(this.q).split(/\s+/).filter(Boolean); return tokens.length ? this.options.filter((option) => tokens.every((token) => this.norm(option.label).includes(token))) : this.options; } }">
                                    <h2 class="adm-title">Mover a otra carpeta</h2>
                                    <p class="adm-muted sua-dialog-text">{{ ($item['is_dir'] ?? false) ? 'La carpeta se mueve con todo lo que tiene' : 'El archivo se mueve' }} y con el mismo nombre. Si en la carpeta elegida ya hay algo con ese nombre, no se mueve.</p>
                                    <div class="adm-field">
                                        <label for="sua-move-search" class="adm-label">Buscar carpeta</label>
                                        <input id="sua-move-search" type="search" x-model="q" autocomplete="off" placeholder="Escribe parte del nombre" class="adm-input">
                                    </div>
                                    @if ($moveOptions === [])
                                        <p class="adm-muted sua-dialog-text">No hay otra carpeta a donde moverlo.</p>
                                    @else
                                        {{-- Como las listas de Organigrama: una caja, cada carpeta con su casilla, el nombre y abajo dónde está;
                                             sin líneas entre una y otra, 5 completas a la vez y el mismo scroll de 3px --}}
                                        <div class="adm-box" data-testid="sua-move-options">
                                            <p class="adm-box-title">Carpetas <span x-text="shown.length === 1 ? '1 carpeta' : shown.length + ' carpetas'"></span></p>
                                            <div class="adm-list" x-data="backupOverlayScroll()" x-effect="shown; $nextTick(() => update())">
                                                <div x-ref="scroller" @scroll="update()" @mouseenter="update()" class="administration-form-scrollbar adm-list-scroll" role="radiogroup" aria-label="Carpeta a donde se mueve">
                                                    <template x-for="(option, index) in shown" :key="option.value">
                                                        <div class="adm-item">
                                                            <input type="radio" name="sua-move-to" class="adm-check sua-move-radio" :id="'sua-move-to-' + index" :value="option.value"
                                                                   :checked="$wire.moveTo === option.value" @change="$wire.set('moveTo', option.value, false)">
                                                            <label :for="'sua-move-to-' + index" class="adm-item-text" :title="where(option)">
                                                                <span class="adm-item-name adm-clip" x-text="option.value === @js(\App\Livewire\Backups\SuaBackups::ROOT_CHOICE) ? option.label : option.label.split('\\').pop()"></span>
                                                                <span class="adm-item-desc adm-clip" x-text="where(option)"></span>
                                                            </label>
                                                        </div>
                                                    </template>
                                                    <p x-show="shown.length === 0" x-cloak class="adm-empty-line">Ninguna carpeta se llama así.</p>
                                                </div>
                                                <span x-show="visible" x-cloak class="administration-form-thumb" :style="`height:${height}px; transform:translateY(${top}px)`" aria-hidden="true"></span>
                                            </div>
                                        </div>
                                    @endif
                                    @error('moveTo')<p class="sua-dialog-text text-red-700">{{ $message }}</p>@enderror
                                </section>
                            @else
                                <section class="adm-block">
                                    <h2 class="adm-title">Mandar a la papelera</h2>
                                    <p class="adm-muted sua-dialog-text">
                                        @if ($item['is_dir'] ?? false)
                                            La carpeta, con todo lo que tiene, se mueve a la papelera de la carpeta de SUA ({{ $root }}\.papelera): deja de verse aquí, pero se puede recuperar.
                                        @else
                                            Se mueve a la papelera de la carpeta de SUA ({{ $root }}\.papelera): deja de verse aquí, pero se puede recuperar.
                                        @endif
                                    </p>
                                </section>
                            @endif

                            @if ($needsIdentity)
                                @unless ($twoFactorReady)
                                    <div class="adm-note is-danger" role="alert" data-testid="sua-needs-2fa">
                                        <p class="sua-dialog-text">Para {{ $verb }} carpetas y archivos necesitas la autenticación en dos pasos activa y confirmada.</p>
                                        <p><a href="{{ route('profile.show') }}" class="sua-note-link focus:outline-none focus:ring-0">Activarla en mi perfil</a></p>
                                    </div>
                                @endunless
                                <section @class(['adm-block', 'is-off' => ! $twoFactorReady])>
                                    <h2 class="adm-title">Confirmación</h2>
                                    <div class="adm-field">
                                        <label for="sua-file-password" class="adm-label">Contraseña</label>
                                        <input id="sua-file-password" type="password" wire:model="deletePassword" autocomplete="current-password" @disabled(! $twoFactorReady) class="adm-input">
                                        @error('deletePassword')<p class="sua-dialog-text text-red-700">{{ $message }}</p>@enderror
                                    </div>
                                    <div class="adm-field">
                                        <label for="sua-file-code" class="adm-label">Código del autenticador</label>
                                        <input id="sua-file-code" type="text" inputmode="numeric" maxlength="6" wire:model="deleteTwoFactorCode" autocomplete="one-time-code" @disabled(! $twoFactorReady) class="adm-input tracking-[0.2em]">
                                        @error('deleteTwoFactorCode')<p class="sua-dialog-text text-red-700">{{ $message }}</p>@enderror
                                    </div>
                                </section>
                            @endif
                        </div>
                </div>
                </div>
                {{-- Las mismas flechas y el mismo scroll de 3px de los paneles de Organigrama --}}
                <span x-show="visible" x-cloak class="administration-form-thumb" :style="`height:${height}px; transform:translateY(${top}px)`" aria-hidden="true"></span>
                <button type="button" :class="hintDown ? 'is-on' : ''" :tabindex="hintDown ? 0 : -1" :aria-hidden="! hintDown" @click="$el.parentElement.querySelector('.administration-form-scrollbar').scrollBy({ top: 250, behavior: 'smooth' })" class="org-scroll-hint focus:outline-none focus:ring-0" title="Hay más abajo" aria-label="Ver más abajo"><svg class="h-[18px] w-[18px]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m6 9 6 6 6-6" /></svg></button>
                <button type="button" :class="hintUp ? 'is-on' : ''" :tabindex="hintUp ? 0 : -1" :aria-hidden="! hintUp" @click="$el.parentElement.querySelector('.administration-form-scrollbar').scrollBy({ top: -250, behavior: 'smooth' })" class="org-scroll-hint is-up focus:outline-none focus:ring-0" title="Hay más arriba" aria-label="Ver más arriba"><svg class="h-[18px] w-[18px]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m6 15 6-6 6 6" /></svg></button>
                </div>
                </div>

                <footer class="flex flex-shrink-0 justify-end gap-[20px] border-t border-zinc-200 bg-white p-[20px]">
                    <button type="button" wire:click="closeFileAction" wire:loading.attr="disabled" wire:target="{{ $fileSubmit }}" class="sua-foot-btn focus:outline-none focus:ring-0">Cancelar</button>
                    <button type="button" wire:click="{{ $fileSubmit }}" wire:loading.attr="disabled" wire:target="{{ $fileSubmit }}" @disabled($needsIdentity && ! $twoFactorReady)
                            class="sua-foot-btn {{ $fileAction === 'eliminar' ? 'is-danger' : 'is-primary' }} focus:outline-none focus:ring-0" data-testid="sua-file-submit"><span wire:loading.remove wire:target="{{ $fileSubmit }}">{{ $fileButton }}</span><span wire:loading wire:target="{{ $fileSubmit }}">{{ $needsIdentity ? 'Verificando…' : 'Creando…' }}</span></button>
                </footer>
            </div>
        </div>
    @endteleport
@endif
