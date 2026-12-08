@php
    $inputClasses = 'mt-[10px] block h-11 w-full rounded-lg border border-[#B7CEEA] bg-transparent px-3 text-[15px] text-[#102A52] shadow-none outline-none focus:border-[#B7CEEA] focus:outline-none focus:ring-0 disabled:cursor-not-allowed disabled:border-[#D5DDE8] disabled:bg-[#E8EBF0] disabled:text-[#98A4B3]';
    $textareaClasses = 'mt-[10px] block w-full rounded-lg border border-[#B7CEEA] bg-transparent px-3 py-3 text-[15px] text-[#102A52] shadow-none outline-none focus:border-[#B7CEEA] focus:outline-none focus:ring-0';
    $activityModalTitle = match ($activeTab) {
        'editar' => 'Editar actividad',
        'eliminar' => 'Eliminar actividad',
        default => 'Crear actividad',
    };
    $activityFieldsDisabled = $activeTab === 'editar' && ! filled($selectedActivityId);
@endphp

<div @class(['col-span-3 grid h-full grid-cols-3' => $cardActions])>
    @if ($cardActions)
        @foreach (['crear' => 'Crear', 'editar' => 'Editar', 'eliminar' => 'Eliminar'] as $tab => $label)
            <button type="button" wire:click="openModal('{{ $tab }}')" wire:loading.attr="disabled" wire:target="openModal" class="inline-flex items-center justify-center gap-[9px] rounded-lg px-2 text-[13px] font-semibold text-white focus:outline-none focus:ring-0 disabled:cursor-wait">
                @if ($tab === 'crear')<span class="text-[18px] font-normal">+</span>@elseif ($tab === 'editar')<svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="m15 5 4 4L8 20H4v-4L15 5z" /></svg>@else<svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M5 7h14M9 7V4h6v3m-8 0 1 13h8l1-13M10 11v5m4-5v5" /></svg>@endif
                <span>{{ $label }}</span>
                @if ($tab === 'crear')<span class="sr-only">Agregar Actividad</span>@endif
            </button>
        @endforeach
    @else
    <button
        type="button"
        role="menuitem"
        wire:click="openModal"
        wire:loading.attr="disabled"
        wire:target="openModal"
        @click="open = false"
        class="flex w-full items-center gap-3 rounded-lg px-4 py-3 text-left text-[15px] font-medium text-gray-700 transition hover:bg-gray-50 hover:text-[#1A3A6B] focus:outline-none focus:ring-0 disabled:cursor-wait disabled:opacity-60"
    >
        <svg class="h-5 w-5 shrink-0 text-[#1A3A6B]" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 6v6l4 2m5-2a9 9 0 11-18 0 9 9 0 0118 0z" />
        </svg>
        <span>Agregar Actividad</span>
    </button>
    @endif

    @if ($showModal)
        @teleport('body')
            <div>
                <x-administration-form-modal :tabs="[ ['label' => 'Editar', 'click' => 'setActiveTab(\'editar\')', 'active' => $activeTab === 'editar'], ['label' => 'Agregar', 'click' => 'setActiveTab(\'crear\')', 'active' => $activeTab === 'crear'], ['label' => 'Eliminar', 'click' => 'setActiveTab(\'eliminar\')', 'active' => $activeTab === 'eliminar'], ]"
                    submit="save"
                    cancel-action="closeModal"
                    modal-id="activity-catalog-management"
                    :title="$activityModalTitle"
                    subtitle="Administra el catálogo operativo disponible en Control de Horas."
                    :carousel-style="true"
                >
                    <x-slot name="icon">
                        <svg class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 6v6l4 2m5-2a9 9 0 11-18 0 9 9 0 0118 0z" />
                        </svg>
                    </x-slot>

                    <x-slot name="form">
                        <div class="space-y-5">
                            @if ($notice)
                                <div class="rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-[15px] text-emerald-800" role="status">
                                    {{ $notice }}
                                </div>
                            @endif

                            @error('catalog')
                                <div class="rounded-xl border border-red-200 bg-red-50 p-4 text-[15px] text-red-700" role="alert">
                                    {{ $message }}
                                </div>
                            @enderror

                            @if (in_array($activeTab, ['editar', 'eliminar'], true))
                                <section class="rounded-xl border border-[#CAD7E7] p-5">
                                    <h2 class="mb-[10px] text-[13px] font-bold uppercase leading-5 tracking-[.12em] text-[#1A3A6B]">Seleccionar actividad</h2>
                                    <label for="managed-activity-id" class="block text-[15px] font-medium text-gray-700">Actividad</label>
                                    @php
                                        $activityOptions = $activities->map(function ($activity) {
                                            $category = $activity->service?->service ?? 'Sin categoría';

                                            return [
                                                'id' => (int) $activity->id,
                                                'name' => (string) $activity->sub_service,
                                                'category' => $category,
                                                'label' => $activity->sub_service.' — '.$category.($activity->isProtectedCatalogEntry() ? ' (actividad base)' : ''),
                                            ];
                                        })->values();
                                        $selectedActivityLabel = $selectedActivity
                                            ? $selectedActivity->sub_service.' — '.($selectedActivity->service?->service ?? 'Sin categoría').($selectedActivity->isProtectedCatalogEntry() ? ' (actividad base)' : '')
                                            : '';
                                    @endphp
                                    <div
                                        wire:key="activity-catalog-picker-{{ $activeTab }}"
                                        data-catalog-search="activity"
                                        class="relative mt-[10px]"
                                        x-data="{
                                            open: false,
                                            query: '',
                                            selectedId: @js($selectedActivityId),
                                            selectedLabel: @js($selectedActivityLabel),
                                            options: @js($activityOptions),
                                            normalize(value) {
                                                return String(value ?? '')
                                                    .normalize('NFD')
                                                    .replace(/[\u0300-\u036f]/g, '')
                                                    .toLocaleLowerCase('es');
                                            },
                                            get filteredOptions() {
                                                const term = this.normalize(this.query).trim();

                                                if (!term) return this.options;

                                                return this.options.filter((option) =>
                                                    this.normalize(option.name).includes(term)
                                                    || this.normalize(option.category).includes(term)
                                                );
                                            },
                                            openList() {
                                                this.query = '';
                                                this.open = true;
                                                this.$nextTick(() => this.$refs.searchInput.focus());
                                            },
                                            closeList() {
                                                this.query = '';
                                                this.open = false;
                                            },
                                            choose(option) {
                                                this.selectedId = option.id;
                                                this.selectedLabel = option.label;
                                                this.query = '';
                                                this.open = false;
                                            },
                                        }"
                                        @click.outside="closeList()"
                                        @activity-catalog-updated.window="if ($event.detail.action === 'deleted') { options = options.filter(option => String(option.id) !== String($event.detail.activityId)); selectedId = null; selectedLabel = ''; query = ''; open = false; }"
                                    >
                                        <input
                                            id="managed-activity-id"
                                            @disabled($lockedRecordId !== null)
                                            x-ref="searchInput"
                                            type="text"
                                            autocomplete="off"
                                            placeholder="Buscar por actividad o categoría..."
                                            class="block h-11 w-full rounded-lg border border-[#B7CEEA] bg-transparent px-3 pr-12 text-[15px] text-[#102A52] shadow-none focus:border-[#B7CEEA] focus:outline-none focus:ring-0"
                                            x-bind:value="open ? query : selectedLabel"
                                            @focus="openList()"
                                            @click="openList()"
                                            @input="query = $event.target.value; open = true; if (selectedId !== null) { selectedId = null; selectedLabel = ''; $wire.set('selectedActivityId', null); }"
                                            @keydown.escape.prevent="closeList(); $el.blur()"
                                            @keydown.arrow-down.prevent="open = true; $nextTick(() => $refs.results?.querySelector('[role=option]')?.focus())"
                                            role="combobox"
                                            aria-autocomplete="list"
                                            aria-controls="managed-activity-results"
                                            x-bind:aria-expanded="open"
                                        >

                                        <button
                                            type="button"
                                            class="absolute inset-y-0 right-0 flex w-12 items-center justify-center text-gray-500 hover:text-[#1A3A6B] focus:outline-none focus:ring-0"
                                            @click="open ? closeList() : openList()"
                                            @disabled($lockedRecordId !== null)
                                            aria-label="Mostrar todas las actividades"
                                            x-bind:aria-expanded="open"
                                        >
                                            <svg class="h-4 w-4" x-bind:class="open ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                                            </svg>
                                        </button>

                                        <div
                                            id="managed-activity-results"
                                            x-ref="results"
                                            wire:ignore
                                            x-cloak
                                            x-show="open"
                                            class="administration-form-scrollbar absolute z-[70] mt-2 max-h-60 w-full overflow-y-auto overscroll-contain rounded-xl border border-gray-200 bg-white p-1.5 shadow-lg"
                                            role="listbox"
                                            aria-label="Actividades disponibles"
                                        >
                                            <template x-for="option in filteredOptions" x-bind:key="option.id">
                                                <button
                                                    type="button"
                                                    class="flex w-full min-w-0 items-start rounded-lg px-4 py-3 text-left hover:bg-blue-50 focus:bg-blue-50 focus:outline-none focus:ring-0"
                                                    role="option"
                                                    x-bind:aria-selected="String(selectedId) === String(option.id)"
                                                    @click="choose(option); $wire.set('selectedActivityId', option.id)"
                                                    @keydown.escape.prevent="closeList(); $refs.searchInput.focus()"
                                                >
                                                    <span class="min-w-0 flex-1">
                                                        <span class="block truncate text-[15px] font-medium text-gray-800" x-text="option.name"></span>
                                                        <span class="mt-1 block truncate text-[15px] text-gray-500" x-text="option.category"></span>
                                                    </span>
                                                    <svg x-show="String(selectedId) === String(option.id)" class="ml-3 mt-0.5 h-5 w-5 shrink-0 text-[#1A3A6B]" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
                                                    </svg>
                                                </button>
                                            </template>

                                            <p x-show="filteredOptions.length === 0" class="px-4 py-4 text-[15px] text-gray-500">
                                                No se encontraron actividades con esa búsqueda.
                                            </p>
                                        </div>
                                    </div>
                                    <x-input-error for="selectedActivityId" class="mt-2 text-[15px]" />
                                </section>
                            @endif

                            @if (in_array($activeTab, ['crear', 'editar'], true))
                                <section class="rounded-xl border p-5 transition-colors {{ $activityFieldsDisabled ? 'border-[#D5DDE8] bg-[#F1F3F6] opacity-75' : 'border-[#CAD7E7] bg-transparent' }}">
                                    <div class="mb-[10px]">
                                        <h3 class="text-[13px] font-bold uppercase leading-5 tracking-[.12em] {{ $activityFieldsDisabled ? 'text-[#8290A3]' : 'text-[#1A3A6B]' }}">Información de la actividad</h3>
                                    </div>

                                    <fieldset class="space-y-5" @disabled($activityFieldsDisabled)>
                                        <div>
                                            <label for="activity-name" class="block text-[15px] font-medium text-gray-700">Nombre</label>
                                            <input id="activity-name" type="text" maxlength="255" wire:model.defer="name" class="{{ $inputClasses }}" autocomplete="off" placeholder="Ej. Revisión de declaraciones">
                                            <x-input-error for="name" class="mt-2 text-[15px]" />
                                        </div>

                                        <div>
                                            <label for="activity-service" class="block text-[15px] font-medium text-gray-700">Categoría de servicio</label>
                                            @php
                                                $serviceOptions = $services->map(fn ($service) => [
                                                    'id' => (int) $service->id,
                                                    'label' => (string) $service->service,
                                                ])->values();
                                                $selectedServiceLabel = $services->firstWhere('id', $serviceId)?->service ?? '';
                                                $serviceSelectionDisabled = $activityFieldsDisabled || ($activeTab === 'editar' && $selectedActivity?->isProtectedCatalogEntry());
                                            @endphp
                                            <div
                                                wire:key="activity-service-picker-{{ $activeTab }}-{{ $selectedActivityId ?? 'new' }}"
                                                data-catalog-search="service"
                                                class="relative mt-[10px]"
                                                x-data="{
                                                    open: false,
                                                    query: '',
                                                    selectedId: @js($serviceId),
                                                    selectedLabel: @js($selectedServiceLabel),
                                                    disabled: @js($serviceSelectionDisabled),
                                                    options: @js($serviceOptions),
                                                    normalize(value) {
                                                        return String(value ?? '')
                                                            .normalize('NFD')
                                                            .replace(/[\u0300-\u036f]/g, '')
                                                            .toLocaleLowerCase('es');
                                                    },
                                                    get filteredOptions() {
                                                        const term = this.normalize(this.query).trim();

                                                        return term
                                                            ? this.options.filter((option) => this.normalize(option.label).includes(term))
                                                            : this.options;
                                                    },
                                                    openList() {
                                                        if (this.disabled) return;

                                                        this.query = '';
                                                        this.open = true;
                                                        this.$nextTick(() => this.$refs.searchInput.focus());
                                                    },
                                                    closeList() {
                                                        this.query = '';
                                                        this.open = false;
                                                    },
                                                    choose(option) {
                                                        this.selectedId = option.id;
                                                        this.selectedLabel = option.label;
                                                        this.query = '';
                                                        this.open = false;
                                                    },
                                                }"
                                                @click.outside="closeList()"
                                                @activity-catalog-updated.window="if ($event.detail.action === 'created') { selectedId = null; selectedLabel = ''; query = ''; open = false; }"
                                            >
                                                <input
                                                    id="activity-service"
                                                    x-ref="searchInput"
                                                    type="text"
                                                    autocomplete="off"
                                                    placeholder="Buscar una categoría..."
                                                    class="block h-11 w-full rounded-lg border border-gray-300 bg-[#F3F3F3] px-3 pr-12 text-[15px] text-gray-800 shadow-none focus:border-[#1A3A6B] focus:outline-none focus:ring-0 disabled:cursor-not-allowed disabled:bg-gray-200 disabled:text-gray-500"
                                                    x-bind:disabled="disabled"
                                                    x-bind:value="open ? query : selectedLabel"
                                                    @focus="openList()"
                                                    @click="openList()"
                                                    @input="query = $event.target.value; open = true; if (selectedId !== null) { selectedId = null; selectedLabel = ''; $wire.set('serviceId', null, false); }"
                                                    @keydown.escape.prevent="closeList(); $el.blur()"
                                                    @keydown.arrow-down.prevent="open = true; $nextTick(() => $refs.results?.querySelector('[role=option]')?.focus())"
                                                    role="combobox"
                                                    aria-autocomplete="list"
                                                    aria-controls="activity-service-results"
                                                    x-bind:aria-expanded="open"
                                                >

                                                <button
                                                    type="button"
                                                    class="absolute inset-y-0 right-0 flex w-12 items-center justify-center text-gray-500 hover:text-[#1A3A6B] focus:outline-none focus:ring-0 disabled:cursor-not-allowed disabled:text-gray-400"
                                                    x-bind:disabled="disabled"
                                                    @click="open ? closeList() : openList()"
                                                    aria-label="Mostrar todas las categorías"
                                                    x-bind:aria-expanded="open"
                                                >
                                                    <svg class="h-4 w-4" x-bind:class="open ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                                                    </svg>
                                                </button>

                                                <div
                                                    id="activity-service-results"
                                                    x-ref="results"
                                                    wire:ignore
                                                    x-cloak
                                                    x-show="open"
                                                    class="administration-form-scrollbar absolute z-[70] mt-2 max-h-60 w-full overflow-y-auto overscroll-contain rounded-xl border border-gray-200 bg-white p-1.5 shadow-lg"
                                                    role="listbox"
                                                    aria-label="Categorías disponibles"
                                                >
                                                    <template x-for="option in filteredOptions" x-bind:key="option.id">
                                                        <button
                                                            type="button"
                                                            class="flex w-full min-w-0 items-center rounded-lg px-4 py-3 text-left hover:bg-blue-50 focus:bg-blue-50 focus:outline-none focus:ring-0"
                                                            role="option"
                                                            x-bind:aria-selected="String(selectedId) === String(option.id)"
                                                            @click="choose(option); $wire.set('serviceId', option.id, false)"
                                                            @keydown.escape.prevent="closeList(); $refs.searchInput.focus()"
                                                        >
                                                            <span class="min-w-0 flex-1 truncate text-[15px] font-medium text-gray-800" x-text="option.label"></span>
                                                            <svg x-show="String(selectedId) === String(option.id)" class="ml-3 h-5 w-5 shrink-0 text-[#1A3A6B]" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
                                                            </svg>
                                                        </button>
                                                    </template>

                                                    <p x-show="filteredOptions.length === 0" class="px-4 py-4 text-[15px] text-gray-500">
                                                        No se encontraron categorías con esa búsqueda.
                                                    </p>
                                                </div>
                                            </div>
                                            <x-input-error for="serviceId" class="mt-2 text-[15px]" />
                                            @if ($activeTab === 'editar' && $selectedActivity?->isProtectedCatalogEntry())
                                                <p class="mt-[20px] text-[15px] text-zinc-500">La categoría se conserva porque esta actividad participa en procesos base del sistema.</p>
                                            @endif
                                        </div>

                                        <div>
                                            <label for="activity-description" class="block text-[15px] font-medium text-gray-700">Descripción</label>
                                            <textarea id="activity-description" rows="4" maxlength="255" wire:model.defer="description" class="{{ $textareaClasses }}" placeholder="Describe brevemente el alcance de la actividad."></textarea>
                                            <x-input-error for="description" class="mt-2 text-[15px]" />
                                        </div>
                                    </fieldset>
                                </section>
                            @endif

                            @if ($activeTab === 'eliminar')
                                <div class="adm-note is-danger">
                                    <p class="adm-note-title">Eliminación protegida</p>
                                    <p>La actividad solo se eliminará si no es una actividad base y no tiene registros históricos de tiempo ni archivos de clientes asociados.</p>
                                    @if ($selectedActivity)
                                        <div class="adm-note-card">
                                            <p>{{ $selectedActivity->sub_service }}</p>
                                            <p>Categoría: {{ $selectedActivity->service?->service ?? 'Sin categoría' }}</p>
                                        </div>
                                    @endif
                                </div>
                                <section class="rounded-xl border border-[#CAD7E7] p-5">
                                    <h2 class="mb-[10px] text-[13px] font-bold uppercase leading-5 tracking-[.12em] text-[#1A3A6B]">Confirmar eliminación</h2>
                                    <label for="activity-delete-confirmation" class="block text-[15px] font-medium text-gray-700">Escribe el nombre de la actividad para confirmar</label>
                                    <input id="activity-delete-confirmation" type="text" wire:model.defer="deleteConfirmation" class="{{ $inputClasses }}" autocomplete="off" onpaste="return false" ondrop="return false" placeholder="{{ $selectedActivity ? 'Nombre exacto' : 'Selecciona primero una actividad' }}" @disabled(! $selectedActivity || $selectedActivity->isProtectedCatalogEntry())>
                                    <x-input-error for="deleteConfirmation" class="mt-2 text-[15px]" />
                                </section>
                            @endif
                        </div>
                    </x-slot>

                    <x-slot name="actions">
                        <button type="button" wire:click="closeModal" class="admin-btn admin-btn-secondary inline-flex min-w-28 items-center justify-center rounded-xl px-[20px] py-[15px] text-[15px] transition hover:opacity-90 focus:outline-none focus:ring-0">
                            Cancelar
                        </button>
                        <button
                            type="submit"
                            wire:loading.attr="disabled"
                            wire:target="save"
                            @disabled(($activeTab === 'editar' && ! $selectedActivityId) || ($activeTab === 'eliminar' && (! $selectedActivityId || $selectedActivity?->isProtectedCatalogEntry())))
                            class="inline-flex min-w-28 items-center justify-center rounded-xl px-[20px] py-[15px] text-[15px] transition focus:outline-none focus:ring-0 disabled:cursor-wait disabled:opacity-60 {{ $activeTab === 'eliminar' ? 'border border-red-600 bg-red-600/10 text-red-600' : 'admin-btn admin-btn-primary' }}"
                        >
                            <span wire:loading.remove wire:target="save">
                                {{ $activeTab === 'crear' ? 'Guardar' : ($activeTab === 'editar' ? 'Guardar cambios' : 'Eliminar') }}
                            </span>
                            <span wire:loading wire:target="save">Procesando...</span>
                        </button>
                    </x-slot>
                    <x-slot name="overlay"><x-admin-impact-confirm :prompt="$impactPrompt" /></x-slot>
                </x-administration-form-modal>
            </div>
        @endteleport
    @endif
</div>
