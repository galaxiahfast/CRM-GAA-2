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
             data-administration-modal="sua-file" data-testid="sua-file-{{ $fileAction }}" wire:key="sua-file-drawer-{{ $fileAction }}-{{ md5($fileTarget) }}">
            <x-administration-modal-styles />
            <x-administration-drawer-styles />
            <style>
                /* Carpetas a donde se puede mover: una lista con buscador; la elegida con un fondo apenas distinto */
                .sua-title-icon > svg { height: 24px; width: 24px; }
                .sua-dest-list { max-height: 400px; overflow-y: auto; border: 1px solid var(--adm-line, #a1a1aa); border-radius: 18px; overscroll-behavior: contain; }
                /* Con más peso que los estilos compartidos de los modales de Administración (que cambian los botones) */
                [data-administration-modal="sua-file"] .sua-drawer button.sua-dest:not(#_):not(#_) { display: flex; width: 100%; min-height: 0; height: auto; flex-direction: column; align-items: stretch; gap: 20px; margin: 0; padding: 20px; border: 0; border-radius: 0; background: transparent; color: #000; font-size: 15px; font-weight: 400; line-height: 15px; text-align: left; box-shadow: none; transition: background-color 150ms ease; }
                [data-administration-modal="sua-file"] .sua-drawer button.sua-dest + button.sua-dest:not(#_):not(#_) { border-top: 1px solid #e4e4e7; }
                [data-administration-modal="sua-file"] .sua-drawer button.sua-dest:is(:hover, :focus-visible):not(#_):not(#_) { background: #fafafa; outline: none; }
                [data-administration-modal="sua-file"] .sua-drawer button.sua-dest.is-on:not(#_):not(#_) { background: #f4f4f5; }
                .sua-dest > span { display: block; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; line-height: 15px; }
                @@supports (text-box: trim-both cap alphabetic) {
                    .sua-dest > span { line-height: calc(.7em + 20px); text-box: trim-both cap alphabetic; overflow: clip; overflow-clip-margin: 6px; }
                }
                [data-administration-modal="sua-file"] .sua-dest-list > p { margin: 0; padding: 20px; }
                .sua-dest-path { color: #71717a; }
                html.module-dark-theme .sua-dest-list { border-color: #3f3f46; }
                html.module-dark-theme [data-administration-modal="sua-file"] .sua-drawer button.sua-dest:not(#_):not(#_) { color: #fff; }
                html.module-dark-theme [data-administration-modal="sua-file"] .sua-drawer button.sua-dest + button.sua-dest:not(#_):not(#_) { border-top-color: #3f3f46; }
                html.module-dark-theme [data-administration-modal="sua-file"] .sua-drawer button.sua-dest:is(:hover, :focus-visible):not(#_):not(#_) { background: #18181b; }
                html.module-dark-theme [data-administration-modal="sua-file"] .sua-drawer button.sua-dest.is-on:not(#_):not(#_) { background: #27272a; }
                html.module-dark-theme .sua-dest-path { color: #a1a1aa; }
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

                <div class="adm-sheet relative min-h-0 flex-1 bg-white">
                    <div class="administration-form-scrollbar h-full overflow-y-auto">
                        {{-- Como los paneles de Organigrama: bloques con su título, 20px entre todo y una línea entre bloque y bloque --}}
                        <div class="adm-stack p-[20px] text-[15px]">
                            @if ($creating)
                                <section class="adm-block">
                                    <h2 class="adm-title">Crear una carpeta</h2>
                                    <p class="adm-muted sua-dialog-text">Se crea dentro de {{ $newFolderPath }}. Para una persona nueva, créala en la raíz con su nombre completo, como las demás.</p>
                                    <div class="adm-field">
                                        <label for="sua-folder-name" class="adm-label">Nombre</label>
                                        <input id="sua-folder-name" type="text" wire:model="newFolderName" wire:keydown.enter="createFolder" maxlength="150" autocomplete="off" x-init="$nextTick(() => $el.focus())" class="adm-input">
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
                                        {{-- Al abrir queda elegido el nombre sin la extensión, para escribir encima sin borrar el .TBK --}}
                                        <input id="sua-new-name" type="text" wire:model="newName" value="{{ $newName }}" maxlength="150" autocomplete="off" class="adm-input"
                                               x-init="$nextTick(() => { $el.focus(); const dot = @js($isDir) ? -1 : $el.value.lastIndexOf('.'); $el.setSelectionRange(0, dot > 0 ? dot : $el.value.length); })">
                                        @error('newName')<p class="sua-dialog-text text-red-700">{{ $message }}</p>@enderror
                                        <p class="adm-muted sua-dialog-text">Sin estos caracteres: \ / : * ? " &lt; &gt; | y sin empezar con punto.@unless ($isDir) Deja la extensión (.TBK, .ZIP…) para que SUA lo reconozca.@endunless</p>
                                    </div>
                                </section>
                            @elseif ($moving)
                                <section class="adm-block"
                                         x-data="{ q: '', options: @js($moveOptions), norm(text) { return String(text || '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, ''); },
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
                                        <div class="sua-dest-list" role="listbox" aria-label="Carpeta a donde se mueve" data-testid="sua-move-options">
                                            <template x-for="option in shown" :key="option.value">
                                                <button type="button" role="option" :aria-selected="$wire.moveTo === option.value" :class="{ 'is-on': $wire.moveTo === option.value }"
                                                        @click="$wire.set('moveTo', option.value, false)" class="sua-dest focus:outline-none focus:ring-0">
                                                    <span x-text="option.value === @js(\App\Livewire\Backups\SuaBackups::ROOT_CHOICE) ? option.label : option.label.split('\\').pop()"></span>
                                                    <span class="sua-dest-path" x-text="option.value === @js(\App\Livewire\Backups\SuaBackups::ROOT_CHOICE) ? @js($root) : @js($root.'\\') + option.label"></span>
                                                </button>
                                            </template>
                                            <p x-show="shown.length === 0" x-cloak class="adm-muted">Ninguna carpeta se llama así.</p>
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

                <footer class="flex flex-shrink-0 justify-end gap-[20px] border-t border-zinc-200 bg-white p-[20px]">
                    <button type="button" wire:click="closeFileAction" wire:loading.attr="disabled" wire:target="{{ $fileSubmit }}" class="sua-foot-btn focus:outline-none focus:ring-0">Cancelar</button>
                    <button type="button" wire:click="{{ $fileSubmit }}" wire:loading.attr="disabled" wire:target="{{ $fileSubmit }}" @disabled($needsIdentity && ! $twoFactorReady)
                            class="sua-foot-btn {{ $fileAction === 'eliminar' ? 'is-danger' : 'is-primary' }} focus:outline-none focus:ring-0" data-testid="sua-file-submit"><span wire:loading.remove wire:target="{{ $fileSubmit }}">{{ $fileButton }}</span><span wire:loading wire:target="{{ $fileSubmit }}">{{ $needsIdentity ? 'Verificando…' : 'Creando…' }}</span></button>
                </footer>
            </div>
        </div>
    @endteleport
@endif
