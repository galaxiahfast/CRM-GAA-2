@props([
    'submit',
    'title',
    'subtitle' => null,
    'modalId' => 'administration-form',
    'cancelAction' => 'cancel',
    'carouselStyle' => false,
    // Pestañas del panel: [['label' => ..., 'click' => llamada de Livewire, 'active' => bool], ...]
    'tabs' => [],
])

<div
    x-data="{ visible: true, pressedOnBackdrop: false }"
    x-show="visible"
    @pointerdown="pressedOnBackdrop = ($event.target === $el)"
    @click.self="if (pressedOnBackdrop) { visible = false; $wire.{{ $cancelAction }}() } pressedOnBackdrop = false"
    @click.capture="const button = $event.target.closest('button'); if (button?.getAttribute('wire:click') === @js($cancelAction)) visible = false"
    @keydown.escape.window="if (document.querySelector('[data-impact-confirm]')) return; visible = false; $wire.{{ $cancelAction }}()"
    @wheel.self.prevent
    @touchmove.self.prevent
    class="fixed inset-0 z-[200001] flex items-center justify-center bg-black/45 p-[20px] backdrop-blur-sm"
    role="dialog"
    aria-modal="true"
    aria-labelledby="{{ $modalId }}-title"
    data-administration-modal="{{ $modalId }}"
>
    <x-administration-modal-styles />
    <x-administration-drawer-styles />

    <div
        @class([
            'administration-form-panel relative flex w-full max-w-3xl flex-col overflow-hidden rounded-xl border border-zinc-200 bg-white shadow-2xl',
        ])
        style="max-width: 620px; height: min(620px, calc(100dvh - 40px)); max-height: calc(100dvh - 40px); font-size: 15px; overscroll-behavior: contain;"
    >
        <form wire:submit.prevent="{{ $submit }}" class="flex min-h-0 flex-1 flex-col">
            <header class="flex flex-shrink-0 items-center justify-between gap-[15px] border-b border-zinc-200 bg-white p-[20px]">
                <div class="flex min-w-0 items-center gap-[15px]">
                    <div class="admin-title-icon flex shrink-0 items-center justify-center">
                        {{ $icon }}
                    </div>

                    <div class="flex min-w-0 flex-col gap-[15px]">
                        <h1 id="{{ $modalId }}-title" class="truncate text-[15px] font-semibold leading-none text-black" style="margin: 0;">
                            {{ $title }}
                        </h1>

                        @if ($subtitle)
                            <p class="truncate text-[15px] leading-none text-zinc-500" style="margin: 0;">
                                {{ $subtitle }}
                            </p>
                        @endif
                    </div>
                </div>

                <button
                    type="button"
                    wire:click="{{ $cancelAction }}"
                    class="flex h-10 w-10 shrink-0 items-center justify-center text-xl leading-none text-zinc-500 transition hover:text-black focus:outline-none focus:ring-0"
                    aria-label="Cerrar"
                >
                    &times;
                </button>
            </header>

            @if ($tabs)
                <nav class="adm-tabs" aria-label="Secciones del panel">
                    @foreach ($tabs as $tab)
                        <button type="button" wire:click="{{ $tab['click'] }}" @if ($tab['active']) aria-current="page" @endif class="adm-tab {{ $tab['active'] ? 'is-on' : '' }} focus:outline-none focus:ring-0">{{ $tab['label'] }}</button>
                    @endforeach
                </nav>
            @endif

            @if (isset($navigation))
                <nav @class(['flex flex-shrink-0 border-b border-gray-300 bg-[#F3F3F3] px-5', 'hidden' => $modalId === 'role-form']) aria-label="Secciones del formulario">
                    {{ $navigation }}
                </nav>
            @endif

            {{-- Las mismas flechas de la ficha de usuario: avisan que hay más contenido --}}
            <div x-data="{ hintUp: false, hintDown: false }" class="flex min-h-0 flex-1 flex-col">
            <div x-data="backupOverlayScroll()" x-init="$nextTick(() => { const c = $refs.scroller.firstElementChild; if (c) new ResizeObserver(() => update()).observe(c); })" x-effect="$nextTick(() => update())" class="adm-sheet relative min-h-0 flex-1 bg-white">
            <div x-ref="scroller" x-init="const check = () => { hintUp = $el.scrollTop > 2; hintDown = $el.scrollHeight - $el.clientHeight - $el.scrollTop > 20; }; const watcher = new ResizeObserver(check); watcher.observe($el); if ($el.firstElementChild) watcher.observe($el.firstElementChild); $el.addEventListener('scroll', check, { passive: true })" @scroll="update()" @mouseenter="update()" class="administration-form-scrollbar absolute inset-0 overflow-y-auto bg-white" style="overscroll-behavior: contain;">
                <div class="p-[20px] text-[15px]">
                    {{ $form }}
                </div>
            </div>
            <span x-show="visible" x-cloak class="administration-form-thumb" :style="`height:${height}px; transform:translateY(${top}px)`" aria-hidden="true"></span>
            <button type="button" :class="hintDown ? 'is-on' : ''" :tabindex="hintDown ? 0 : -1" :aria-hidden="! hintDown" @click="$el.parentElement.querySelector('.administration-form-scrollbar').scrollBy({ top: 250, behavior: 'smooth' })" class="org-scroll-hint focus:outline-none focus:ring-0" title="Hay más abajo" aria-label="Ver más abajo"><svg class="h-[18px] w-[18px]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m6 9 6 6 6-6" /></svg></button>
            <button type="button" :class="hintUp ? 'is-on' : ''" :tabindex="hintUp ? 0 : -1" :aria-hidden="! hintUp" @click="$el.parentElement.querySelector('.administration-form-scrollbar').scrollBy({ top: -250, behavior: 'smooth' })" class="org-scroll-hint is-up focus:outline-none focus:ring-0" title="Hay más arriba" aria-label="Ver más arriba"><svg class="h-[18px] w-[18px]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m6 15 6-6 6 6" /></svg></button>
            </div>
            </div>

            <footer class="flex flex-shrink-0 justify-end gap-[20px] border-t border-zinc-200 bg-white p-[20px]">
                {{ $actions }}
            </footer>
        </form>

        {{-- Seguro para cambios que tocan a varias personas --}}
        {{ $overlay ?? '' }}
    </div>
</div>
