@props([
    'items' => [],
    'model',
    'selected' => null,
    'placeholder' => 'Buscar...',
    'emptyMessage' => 'No se encontraron resultados.',
    'inputId' => null,
    'danger' => false,
    'placement' => 'auto',
    'resultsId' => null,
    'disabled' => false,
    'clearLabel' => null,
])

@php
    $pickerId = $inputId ?: 'search-picker-'.str_replace(['.', '[', ']'], '-', $model);
    $pickerResultsId = $resultsId ?: $pickerId.'-results';
    $normalizedItems = collect($items)->map(static fn ($item) => [
        'id' => (string) data_get($item, 'id'),
        'label' => (string) data_get($item, 'label'),
        'meta' => (string) data_get($item, 'meta', ''),
        'disabled' => (bool) data_get($item, 'disabled', false),
    ])->values();
    $selectedItem = $normalizedItems->firstWhere('id', (string) $selected);
    // La clave debe permanecer estable. Cambiarla con la selección desmontaba
    // el nodo que Alpine teletransporta y Livewire conservaba referencias a un
    // componente ya eliminado.
    $pickerWireKey = $pickerId;
@endphp

<div
    wire:key="{{ $pickerWireKey }}"
    class="relative mt-[10px]"
    {{ $attributes->only('style') }}
    x-data="{
        open: false,
        query: '',
        typed: false,
        selectedId: @js(filled($selected) ? (string) $selected : null),
        selectedLabel: @js($selectedItem['label'] ?? ''),
        options: @js($normalizedItems),
        preferredPlacement: @js($placement),
        dropdownStyle: '',
        normalize(value) {
            return String(value ?? '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLocaleLowerCase('es');
        },
        get filteredOptions() {
            const term = this.normalize(this.query).trim();
            return term === '' ? this.options : this.options.filter(option => this.normalize(`${option.label} ${option.meta}`).includes(term));
        },
        openList() {
            if (this.$refs.input.disabled || this.open) return;
            // Al abrir el campo queda vacío para buscar (si no se elige nada, vuelve lo que tenía) y la lista llega hasta la opción actual.
            this.query = '';
            this.typed = false;
            this.$refs.input.value = '';
            this.open = true;
            this.$nextTick(() => {
                this.$refs.input.focus();
                this.positionList();
                setTimeout(() => {
                    const current = this.$refs.results?.querySelector('[role=option][aria-selected=true]');
                    const scroller = current?.closest('.overflow-y-auto');
                    if (! current || ! scroller) return;
                    const offset = current.getBoundingClientRect().top - scroller.getBoundingClientRect().top + scroller.scrollTop;
                    scroller.scrollTop = Math.max(0, offset - (scroller.clientHeight - current.offsetHeight) / 2);
                }, 30);
            });
        },
        positionList() {
            const rect = this.$refs.input.getBoundingClientRect();
            const gap = 10;
            const itemHeight = this.$refs.results?.querySelector('[role=option]')?.offsetHeight || 55;
            const wanted = Math.max(1, Math.min(this.filteredOptions.length, 5)) * itemHeight;
            // Dentro de una ventana lateral, el espacio se mide hasta el pie (Cancelar / Guardar) y el encabezado: así la lista nunca queda tapada
            const box = this.$root.closest('.administration-form-scrollbar')?.getBoundingClientRect();
            const limitBottom = box ? Math.min(window.innerHeight, box.bottom) : window.innerHeight;
            const limitTop = box ? Math.max(0, box.top) : 0;
            const below = limitBottom - rect.bottom - gap - 8;
            const above = rect.top - limitTop - gap - 8;
            const opensAbove = this.preferredPlacement === 'top' || (this.preferredPlacement === 'auto' && below < Math.min(wanted, itemHeight * 3) && above > below);
            const space = opensAbove ? above : below;
            const height = Math.min(wanted, Math.max(1, Math.floor(space / itemHeight)) * itemHeight);
            const top = opensAbove ? rect.top - gap - height - 2 : rect.bottom + gap;
            this.dropdownStyle = `position: fixed; left: ${rect.left}px; top: ${top}px; width: ${rect.width}px; --picker-max: ${height + 2}px; z-index: 200100;`;
        },
        closeList() {
            this.query = '';
            this.typed = false;
            this.open = false;
            this.$nextTick(() => this.$refs.input.value = this.selectedLabel);
        },
        clearSelection() {
            this.selectedId = null;
            this.selectedLabel = '';
            this.query = '';
            this.open = false;
            this.$nextTick(() => this.$refs.input.value = '');
            $wire.set(@js($model), null);
        },
        choose(option) {
            if (option.disabled) return;
            this.selectedId = option.id;
            this.selectedLabel = option.label;
            this.query = '';
            this.typed = false;
            this.open = false;
            this.$nextTick(() => this.$refs.input.value = option.label);
            $wire.set(@js($model), option.id);
        }
    }"
    @click.outside="closeList()"
    @keydown.escape.window="closeList()"
    @scroll.window.capture="open && floatingScroll($event, $root, $refs.results, () => closeList(), () => positionList())"
    @resize.window="if (open) positionList()"
>
    <input
        id="{{ $pickerId }}"
        x-ref="input"
        type="search"
        autocomplete="off"
        :value="open ? query : selectedLabel"
        @focus="openList()"
        @click="openList()"
        @input="query = $event.target.value; typed = true; open = true; $nextTick(() => positionList())"
        @keydown.enter.prevent="if (filteredOptions.length) choose(filteredOptions[0])"
        @keydown.arrow-down.prevent="open = true; $nextTick(() => $refs.results?.querySelector('[role=option]')?.focus())"
        @disabled($disabled)
        placeholder="{{ $placeholder }}"
        class="block w-full rounded-xl border bg-white py-[15px] pl-[20px] pr-[48px] text-[15px] leading-none text-gray-800 shadow-none outline-none focus:outline-none focus:ring-0 disabled:cursor-not-allowed disabled:border-[#D5DDE8] disabled:bg-[#F1F3F6] disabled:text-[#98A4B3] {{ $danger ? 'border-red-300' : 'border-[#d4d4d8]' }}"
        role="combobox"
        aria-autocomplete="list"
        aria-controls="{{ $pickerResultsId }}"
        :aria-expanded="open"
    >

    <button type="button" @click="open ? closeList() : openList()" @disabled($disabled) class="admin-picker-chevron absolute inset-y-0 right-0 flex w-[48px] items-center justify-center focus:outline-none focus:ring-0 disabled:cursor-not-allowed disabled:opacity-40" aria-label="Mostrar todas las sugerencias">
        <svg class="h-4 w-4" :class="open ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="m19 9-7 7-7-7" /></svg>
    </button>

    <template x-teleport="body">
        <div id="{{ $pickerResultsId }}" x-ref="results" x-cloak x-show="open" :style="dropdownStyle" data-panel class="admin-picker-results panel-border overflow-hidden rounded-xl border" role="listbox">
            <div x-data="backupOverlayScroll()" x-effect="open; filteredOptions.length; $nextTick(() => update())" class="relative">
                <div x-ref="scroller" @scroll="update()" @mouseenter="update()" class="administration-form-scrollbar overflow-y-auto overscroll-contain" style="max-height: var(--picker-max, 16rem);">
                    @if ($clearLabel)
                        <button type="button" x-show="selectedId && ! query" @click="clearSelection()" class="panel-option flex w-full min-w-0 items-center gap-[20px] p-[20px] text-left leading-none focus:outline-none" role="option">
                            <span class="min-w-0 flex-1 truncate leading-none">{{ $clearLabel }}</span>
                        </button>
                    @endif
                    @foreach ($normalizedItems as $option)
                        <button type="button"
                            data-item-id="{{ $option['id'] }}"
                            data-employee-id="{{ $option['id'] }}"
                            data-person-name="{{ $option['meta'] }}"
                            x-show="filteredOptions.some(option => String(option.id) === @js($option['id']))"
                            @click="choose(@js($option))"
                            @keydown.enter.prevent="choose(@js($option))"
                            @disabled($option['disabled'])
                            class="panel-option flex w-full min-w-0 items-center justify-between gap-[20px] p-[20px] text-left leading-none focus:outline-none {{ $option['disabled'] ? 'cursor-not-allowed opacity-50' : '' }}"
                            role="option"
                            :aria-selected="String(selectedId) === @js($option['id'])">
                            <span class="min-w-0 flex-1 truncate leading-none">{{ $option['label'] }}</span>
                            @if ($option['meta'] !== '')
                                <span class="max-w-[45%] shrink-0 truncate leading-none">{{ $option['meta'] }}</span>
                            @endif
                        </button>
                    @endforeach
                    <p x-show="filteredOptions.length === 0" class="truncate p-[20px] text-center leading-none">{{ $emptyMessage }}</p>
                </div>
                <span x-show="visible" x-cloak class="administration-form-thumb" :style="`height:${height}px; transform:translateY(${top}px)`" aria-hidden="true"></span>
            </div>
        </div>
    </template>
</div>
