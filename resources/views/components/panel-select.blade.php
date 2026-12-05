@props([
    'property' => null,
    'selected' => null,
    'options' => [],
    'id' => null,
    'label' => '',
    'icon' => null,
    'searchable' => false,
    'placeholder' => 'Seleccione…',
    // Con «floating» la lista se pinta fuera de su contenedor (en el body), por encima de todo, y no mueve ni recorta el formulario donde está.
    'floating' => false,
    // Filas visibles a la vez en la lista con buscador (cada fila mide 80px).
    'rows' => 5,
    // El indicador de scroll solo se ve con el puntero encima (por defecto, en las listas flotantes de los formularios).
    'hoverScroll' => false,
    // Lo elegido en negritas con el azul del encabezado, sin cursor mientras no se escribe, se cierra al presionar fuera
    // y la lista crece solo hasta las filas indicadas en «rows».
    'marked' => false,
])

@php
    $list = collect($options)
        ->map(fn ($option) => ['value' => $option['value'], 'label' => (string) $option['label']])
        ->values()
        ->all();

    // Con "property" el valor se sincroniza con Livewire igual que wire:model; sin ella solo avisa la opción elegida
    // con el evento "panel-select" (se usa para los botones que ejecutan un método, como elegir un servicio).
    $initial = $property
        ? '$wire.$entangle('.\Illuminate\Support\Js::from($property).', true)'
        : (string) \Illuminate\Support\Js::from($selected);
@endphp

{{-- Lista desplegable con el diseño de Reportes de soporte y Administración (sustituye al select nativo del navegador). --}}
<div
    x-data="{
        open: false,
        q: '',
        value: {!! $initial !!},
        options: @js($list),
        idHtml(value) { return 'ID ' + String(value).padStart(5, '0').replace(/[0-9]/g, (digit) => `<span style='display:inline-block;width:0.64em;text-align:center'>${digit}</span>`); },
        initials(text) { return String(text || '').trim().split(/\s+/).slice(0, 2).map(word => word.charAt(0)).join('').toUpperCase(); },
        norm(text) { return String(text || '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, ''); },
        get shown() {
            const tokens = this.norm(this.q).split(/\s+/).filter(Boolean);
            return tokens.length ? this.options.filter(option => { const label = this.norm(option.label); return tokens.every(token => label.includes(token)); }) : this.options;
        },
        active: 0,
        uid: 'ps-' + Math.random().toString(36).slice(2),
        left: 16,
        top: 16,
        width: 320,
        init() {
            if (! {{ $floating ? 'true' : 'false' }}) return;
            this.reposition = () => { if (this.open) this.position(); };
            this.onScroll = (event) => {
                if (! this.open) return;
                const list = document.querySelector('[data-panel-select-list=\'' + this.uid + '\']');
                window.floatingScroll(event, this.$root, list, () => { this.open = false; }, () => this.position());
            };
            window.addEventListener('resize', this.reposition);
            document.addEventListener('scroll', this.onScroll, true);
        },
        destroy() {
            if (! this.reposition) return;
            window.removeEventListener('resize', this.reposition);
            document.removeEventListener('scroll', this.onScroll, true);
        },
        // Lista flotante: mismo zoom que la página (se mide en píxeles visibles y se divide entre el zoom); 10px bajo la caja o, si no cabe, encima.
        position() {
            const rect = this.$root.getBoundingClientRect();
            const list = document.querySelector('[data-panel-select-list=\'' + this.uid + '\']');
            // El zoom que de verdad tiene la lista (las pantallas a tamaño real, como el Panel General, la dejan sin zoom)
            const zoom = (list && parseFloat(getComputedStyle(list).zoom)) || parseFloat(getComputedStyle(document.documentElement).getPropertyValue('--app-zoom')) || 1;
            const height = list ? list.getBoundingClientRect().height : {{ $rows * 80 }} * zoom;
            const gap = 10;
            const width = Math.min(rect.width, window.innerWidth - 32);
            const left = Math.max(16, Math.min(rect.left, window.innerWidth - width - 16));
            const wanted = rect.bottom + gap + height < window.innerHeight ? rect.bottom + gap : rect.top - gap - height;
            // Nunca se sale de la pantalla: se mantiene dentro de la ventana con 16px de margen.
            const top = Math.max(16, Math.min(wanted, window.innerHeight - height - 16));
            this.width = width / zoom;
            this.left = left / zoom;
            this.top = top / zoom;
        },
        openList() {
            if (this.open) return;
            this.open = true;
            this.q = '';
            this.active = 0;
            this.$nextTick(() => {
                if ({{ $floating ? 'true' : 'false' }}) this.position();
                const scroller = this.$root.querySelector('.panel-scroll');
                const selected = scroller?.querySelector('[aria-selected=true]');
                // La lista de 5 filas exactas se abre alineada a la fila elegida (sin cortar ninguna).
                if (scroller && selected) scroller.scrollTop = selected.offsetTop;
            });
        },
        move(delta) {
            this.open = true;
            this.active = Math.max(0, Math.min(this.shown.length - 1, this.active + delta));
            this.$nextTick(() => this.$root.querySelector('[data-active=true]')?.scrollIntoView({ block: 'nearest' }));
        },
        pickActive() { const option = this.shown[this.active]; if (option) this.pick(option); },
        get current() { return this.options.find(option => String(option.value) === String(this.value)); },
        toggle() {
            this.open = ! this.open;
            if (! this.open) return;
            this.q = '';
            this.$nextTick(() => {
                if ({{ $floating ? 'true' : 'false' }}) this.position();
                const scroller = this.$root.querySelector('.panel-scroll');
                const selected = scroller?.querySelector('[aria-selected=true]');
                if (scroller && selected) scroller.scrollTop = Math.max(0, selected.offsetTop - (scroller.clientHeight - selected.offsetHeight) / 2);
            });
        },
        pick(option) {
            this.open = false;
            if (String(option.value) !== String(this.value)) {
                this.value = option.value;
                this.$dispatch('panel-select', { value: option.value });
            }
        }
    }"
    @click.outside="if (! $event.target.closest('[data-panel-select-list]')) open = false"
    @if ($marked)
        {{-- Se cierra en cuanto se presiona en cualquier otra parte, aunque ese clic no llegue a completarse o alguien lo detenga --}}
        @pointerdown.document.capture="if (open && ! $root.contains($event.target) && $event.target.closest('[data-panel-select-list]')?.getAttribute('data-panel-select-list') !== uid) { open = false; if ($root.contains(document.activeElement)) document.activeElement.blur(); }"
        @keydown.tab="open = false"
    @endif
    @keydown.escape.window="open = false"
    {{ $attributes->class(['relative', 'is-marked-select' => $marked]) }}
>
    @if ($searchable)
        <div class="panel-field flex w-full items-center gap-[10px] rounded-xl border px-[20px] py-[15px]">
            @if ($icon)
                <svg class="panel-accent h-4 w-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="{{ $icon }}" /></svg>
            @endif
            <input type="text" x-ref="field" autocomplete="off" role="combobox" aria-haspopup="listbox" :aria-expanded="open" @if ($id) id="{{ $id }}" @endif @if ($label) aria-label="{{ $label }}" @endif
                :placeholder="current ? current.label : @js($placeholder)" :value="open ? q : (current ? current.label : '')"
                @focus="openList()" @click="openList()" @input="q = $event.target.value; active = 0; open = true"
                @keydown.arrow-down.prevent="move(1)" @keydown.arrow-up.prevent="move(-1)" @keydown.enter.prevent="pickActive()"
                class="panel-text min-w-0 flex-1 truncate leading-none" style="border:0 !important; box-shadow:none !important; outline:none !important; padding:0 !important; margin:0; background:transparent !important; min-height:0; height:auto; color:inherit; --tw-ring-shadow:0 0 #0000;">
            <button type="button" tabindex="-1" @click="open ? open = false : $refs.field.focus()" aria-label="Mostrar opciones" class="shrink-0 leading-none focus:outline-none focus:ring-0">
                <svg class="h-4 w-4 shrink-0 transition-transform" :class="open ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="m6 9 6 6 6-6" /></svg>
            </button>
        </div>
    @else
        <button type="button" @if ($id) id="{{ $id }}" @endif @click="toggle()" aria-haspopup="listbox" :aria-expanded="open" @if ($label) aria-label="{{ $label }}" @endif
        class="panel-field flex w-full items-center gap-[10px] rounded-xl border px-[20px] py-[15px] text-left leading-none focus:outline-none focus:ring-0">
        @if ($icon)
            <svg class="panel-accent h-4 w-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="{{ $icon }}" /></svg>
        @endif
        <span class="min-w-0 flex-1 truncate" x-text="current ? current.label : ''"></span>
        <svg class="h-4 w-4 shrink-0 transition-transform" :class="open ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="m6 9 6 6 6-6" /></svg>
    </button>
    @endif

    @if ($floating)
    <template x-teleport="body">
    <div x-cloak x-show="open" x-init="$nextTick(() => position())" :data-panel-select-list="uid" data-panel data-productivity :style="{ left: left + 'px', top: top + 'px', width: width + 'px', zIndex: 200600 }" class="app-zoom-overlay panel-surface panel-border fixed overflow-hidden rounded-xl border shadow-2xl" role="listbox">
    @else
    <div x-cloak x-show="open" class="panel-surface panel-border absolute left-0 top-full z-40 mt-[10px] w-full overflow-hidden rounded-xl border" role="listbox">
    @endif
        <div @if ($floating || $hoverScroll) data-scroll-on-hover @endif x-data="backupOverlayScroll()" x-effect="open; q; $nextTick(() => update())" class="relative">
            <div x-ref="scroller" @scroll="update()" @mouseenter="update()" @scroll.debounce.150ms="(() => { if (! $el.hasAttribute('data-row-step')) return; const rows = [...$el.querySelectorAll('.panel-option')]; if (! rows.length) return; const height = rows[0].offsetHeight; const max = $el.scrollHeight - $el.clientHeight; if ($el.scrollTop <= 2 || max - $el.scrollTop <= 2) return; const target = Math.min(max, Math.round($el.scrollTop / height) * height); if (Math.abs(target - $el.scrollTop) > 2) $el.scrollTo({ top: target, behavior: 'smooth' }); })()" :data-row-step="@js($searchable ? '.panel-option' : null)" :style="@js($searchable ? ($marked ? 'max-height: ' : 'height: ').($rows * 80).'px;' : 'max-height: 275px;')" class="panel-scroll relative overflow-y-auto overscroll-contain {{ $marked ? 'is-marked-list' : '' }}">
                <template x-for="(option, index) in shown" :key="option.value">
                    @if ($searchable)
                    <button type="button" role="option" :aria-selected="String(option.value) === String(value)" :data-active="active === index" :class="{ 'is-active': active === index }" @mouseenter="active = index" @click="pick(option)"
                        class="panel-option flex h-[80px] w-full items-center gap-[15px] px-[20px] text-left leading-none focus:outline-none focus:ring-0">
                        <span class="min-w-0 flex-1">
                            <span class="block truncate" x-text="option.label"></span>
                            <span class="mt-[15px] block truncate" x-html="idHtml(option.value)"></span>
                        </span>
                    </button>
                    @else
                    <button type="button" role="option" :aria-selected="String(option.value) === String(value)" :data-active="active === index" :class="{ 'is-active': active === index }" @mouseenter="active = index" @click="pick(option)"
                        class="panel-option block w-full truncate p-[20px] text-left leading-none focus:outline-none focus:ring-0" x-text="option.label"></button>
                    @endif
                </template>
                <p x-show="shown.length === 0" x-cloak class="p-[20px] leading-none">Sin resultados</p>
            </div>
            <span x-show="visible" x-cloak class="panel-scroll-thumb" style="right: 5px;" :style="`height:${height}px; transform:translateY(${top}px)`" aria-hidden="true"></span>
            @if ($marked)
                @once
                    <style>
                        /* Lo elegido en negritas y con el azul del encabezado */
                        .is-marked-list .panel-option[aria-selected="true"], .is-marked-list .panel-option[aria-selected="true"] span { color: var(--panel-accent, #1a3a6b) !important; font-weight: 600 !important; }
                        /* El cursor solo parpadea mientras se escribe para buscar */
                        .is-marked-select input:placeholder-shown, .is-marked-select input[aria-expanded="false"] { caret-color: transparent; cursor: pointer; }
                    </style>
                @endonce
            @endif
        </div>
    </div>
    @if ($floating)</template>@endif
</div>
