@php
    $role = auth()->user()->role->role;
    $canManageCustomers = app(\App\Services\Authorization\PermissionAccessService::class)
        ->allows(auth()->user(), 'customers.manage');
@endphp

{{-- Panel General con el diseño de Inicio y Organigrama: letra Poppins, título de 30px, secciones con título de 18px y
     descripción gris, tarjetas con borde gris de 1px y esquinas de 18px, 20px exactos entre todo y, al pasar el mouse, solo
     el borde en negro. Solo cambia la presentación; la lógica vive en App\Livewire\Dashboard. --}}
<div
    data-panel
    data-dashboard
    x-data="{
        openCustomer(url) {
            /* Anota esta pantalla para que la flecha Regresar del cliente vuelva aquí aunque el navegador no informe la página anterior. */
            try { sessionStorage.setItem('customer-detail-back', JSON.stringify({ url: window.location.href, at: Date.now() })); } catch (error) {}
            window.location.href = url;
        },
    }"
    class="relative isolate min-h-[calc((var(--app-dvh)-123px)*var(--app-zoom,1))] w-full min-w-0 text-[15px]"
>
    {{-- Los estilos van a la cabecera de la página (una sola vez): dentro del componente se enviaban completos en cada actualización de Livewire. --}}
    @push('styles')
    <x-panel-styles />

    <style>
        /* Siempre a tamaño real, como Inicio: se compensa el zoom de la aplicación para que 20px se vean como 20px */
        [data-dashboard] { zoom: calc(1 / var(--app-zoom, 1)); }
        /* Barras de desplazamiento en negro en esta pantalla (en blanco con el tema oscuro), con el mismo grosor de siempre */
        html:has([data-dashboard]), html:has([data-dashboard]) * { scrollbar-color: #000 transparent !important; }
        html.module-dark-theme:has([data-dashboard]), html.module-dark-theme:has([data-dashboard]) * { scrollbar-color: #fff transparent !important; }
        html:has([data-dashboard])::-webkit-scrollbar-thumb, html:has([data-dashboard]) *::-webkit-scrollbar-thumb { background-color: #000 !important; }
        html.module-dark-theme:has([data-dashboard])::-webkit-scrollbar-thumb, html.module-dark-theme:has([data-dashboard]) *::-webkit-scrollbar-thumb { background-color: #fff !important; }
        /* Barras hechas a mano (listas, buscadores, formularios, avisos y menú lateral) también en negro */
        html:has([data-dashboard]) :is(.panel-scroll-thumb, .administration-form-thumb, .administration-record-scroll-thumb, .notification-scroll-thumb, .sidebar-overlay-scrollbar, .sidebar-search-overlay-scrollbar) { background: #000 !important; }
        html.module-dark-theme:has([data-dashboard]) :is(.panel-scroll-thumb, .administration-form-thumb, .administration-record-scroll-thumb, .notification-scroll-thumb, .sidebar-overlay-scrollbar, .sidebar-search-overlay-scrollbar) { background: #fff !important; }
        body:has([data-dashboard]) [data-direct-chat] { right: 50px !important; }
        body:has([data-dashboard]) [data-direct-chat] .app-zoom-overlay { zoom: 1; }
        body:has([data-dashboard]) [data-direct-chat] section[aria-label="Mensajes"] { max-height: calc(100dvh - 123px * var(--app-zoom, 1)); }
        @media (max-width: 639px) { body:has([data-dashboard]) [data-direct-chat] { right: 10px !important; } }
        /* Las listas flotantes de mes y año también a tamaño real, igual que el campo del que salen */
        body:has([data-dashboard]) [data-panel-select-list].app-zoom-overlay { zoom: 1; }

        /* Colores de Inicio: texto negro (blanco en oscuro), gris al 58 % para lo secundario, bordes #a1a1aa y verde en enlaces */
        [data-panel][data-dashboard] { --panel-border: #a1a1aa; }
        [data-dashboard] {
            --dash-green: #15803d;
            --dash-muted: color-mix(in srgb, var(--panel-text) 58%, transparent);
            --dash-soft: color-mix(in srgb, var(--panel-accent) 6%, var(--panel-surface));
            color: var(--panel-text);
        }
        html.module-dark-theme [data-panel][data-dashboard] {
            --panel-page: #09090b;
            --panel-surface: #09090b;
            --panel-header: #0f0f12;
            --panel-subtle: #0c0c0f;
            --panel-hover: #131316;
            --panel-border: #52525b;
            --panel-text: #ffffff;
            --dash-green: #4ade80;
            --dash-soft: #111116;
            background-color: var(--panel-page);
        }

        /* Cada texto mide lo que sus letras (sin interlineado arriba ni abajo): el margen de 20px es la distancia que se ve */
        [data-dashboard] :is(h1, h2, p, .dash-t) { margin: 0; text-box: trim-both cap alphabetic; }
        [data-dashboard] .dash-title { font-size: 30px; font-weight: 600; line-height: calc(.7em + 20px); letter-spacing: -.02em; color: var(--panel-text); }
        [data-dashboard] .dash-sub { margin-top: 20px; font-size: 15px; line-height: calc(.7em + 20px); color: var(--dash-muted); }
        [data-dashboard] .dash-h2 { font-size: 18px; font-weight: 600; line-height: calc(.7em + 20px); letter-spacing: -.01em; color: var(--panel-text); }
        [data-dashboard] .dash-muted { font-size: 15px; line-height: calc(.7em + 20px); color: var(--dash-muted); }
        [data-dashboard] p.dash-muted { margin-top: 20px; }
        /* Título y descripción a la izquierda, etiquetas abajo a la derecha. Las etiquetas (50px) no estiran la fila: así el título
           queda a 50px exactos de lo de arriba y la descripción a 20px de lo de abajo */
        [data-dashboard] .dash-head { display: grid; grid-template-columns: minmax(0, 1fr) auto; align-items: end; column-gap: 20px; margin-bottom: 20px; }
        [data-dashboard] .dash-head > .dash-meta { margin-top: -50px; }
        @media (max-width: 767px) { [data-dashboard] .dash-head { display: flex; flex-direction: column; align-items: flex-start; gap: 20px; } [data-dashboard] .dash-head > .dash-meta { margin-top: 0; } }
        [data-dashboard] .dash-hero { display: flex; flex-wrap: wrap; align-items: flex-end; justify-content: space-between; gap: 20px; }
        [data-dashboard] .dash-meta { display: flex; flex-wrap: wrap; align-items: center; gap: 20px; }

        /* Etiquetas (chips) como las de Inicio; la elegida en negro */
        [data-dashboard] .dash-chip { display: inline-flex; align-items: center; justify-content: center; gap: 10px; min-height: 50px; padding: 0 20px; border: 1px solid var(--panel-border); border-radius: 18px; background: var(--panel-surface); font-size: 15px; line-height: 1; color: var(--panel-text); white-space: nowrap; transition: border-color 150ms ease; }
        [data-dashboard] button.dash-chip:hover:not(:disabled), [data-dashboard] a.dash-chip:hover { border-color: var(--panel-text); }
        [data-dashboard] .dash-chip.is-on { border-color: var(--panel-text); background: var(--panel-text); color: var(--panel-surface); }
        [data-dashboard] .dash-chip:disabled { opacity: .4; cursor: default; }
        [data-dashboard] .dash-link { color: var(--dash-green); font-weight: 500; transition: opacity 150ms ease; }
        [data-dashboard] .dash-link:hover { opacity: .7; }

        /* Tarjetas: borde gris de 1px, esquinas de 18px, 20px de relleno; al pasar el mouse solo el borde se vuelve negro */
        [data-dashboard] .dash-card { border: 1px solid var(--panel-border); border-radius: 18px; background: var(--panel-surface); padding: 20px; transition: border-color 150ms ease; }
        [data-dashboard] .dash-card.is-link { cursor: pointer; transition: background-color 150ms ease; }
        /* Al pasar el mouse el fondo cambia apenas (el borde no cambia) */
        [data-dashboard] .dash-card.is-link:hover { background: var(--panel-hover); }
        html.module-dark-theme [data-dashboard] .dash-card.is-link:hover { background: var(--panel-hover); }
        /* El borde no cambia al pasar el mouse; solo con el teclado (Tab) se marca la tarjeta enfocada */
        [data-dashboard] .dash-card.is-link:focus { outline: none; }
        [data-dashboard] .dash-card.is-link:focus-visible { border-color: var(--panel-text); }
        [data-dashboard] .dash-card-title { display: block; font-size: 15px; font-weight: 600; line-height: calc(.7em + 20px); color: var(--panel-text); }
        [data-dashboard] .dash-card-text { display: block; margin-top: 20px; font-size: 15px; line-height: calc(.7em + 20px); color: var(--dash-muted); }
        [data-dashboard] .dash-stat { display: block; margin-top: 20px; font-size: 15px; font-weight: 600; line-height: calc(.7em + 20px); font-variant-numeric: tabular-nums; }
        [data-dashboard] .dash-avatar { display: grid; height: 50px; width: 50px; flex-shrink: 0; place-items: center; overflow: hidden; border: 1px solid var(--panel-border); border-radius: 9999px; background: var(--dash-soft); font-size: 15px; font-weight: 600; }
        [data-dashboard] .dash-avatar img { height: 100%; width: 100%; object-fit: cover; }
        [data-dashboard] .dash-divider { border-top: 1px solid var(--panel-border); padding-top: 20px; }
        [data-dashboard] .dash-icon-btn { display: grid; height: 36px; width: 36px; place-items: center; border-radius: 12px; color: var(--dash-muted); transition: color 150ms ease; }
        [data-dashboard] .dash-icon-btn:hover { color: var(--panel-text); }

        /* Campos de 50px con esquinas de 18px; al pasar el mouse o escribir, el borde en negro (sin sombras) */
        /* Los textos recortados con «…» no cortan la parte de abajo de las letras (la caja del texto mide solo sus letras) */
        [data-dashboard] .truncate { overflow: clip; overflow-clip-margin: 10px; }
        [data-dashboard] .dash-field, [data-dashboard] .panel-field { min-height: 50px; border: 1px solid var(--panel-border) !important; border-radius: 18px !important; background: var(--panel-surface) !important; box-shadow: none !important; transition: border-color 150ms ease; }
        /* Los campos no se remarcan al pasar el mouse ni al elegirlos: el borde sigue gris */
        [data-dashboard] :is(.dash-field, .panel-field):is(:hover, :focus, :focus-within) { border-color: var(--panel-border) !important; outline: none !important; box-shadow: none !important; }
        [data-dashboard] .dash-field::placeholder { color: var(--dash-muted); }

        /* Tarjetas del resumen como las de Inicio: zona de 150px con la animación, y entran subiendo en cascada al cargar */
        [data-dashboard] .dash-tcard-visual { height: 150px; margin-bottom: 20px; }
        @keyframes dash-rise { from { opacity: 0; translate: 0 16px; } to { opacity: 1; translate: 0 0; } }
        [data-dashboard] .dash-tcard { animation: dash-rise 450ms cubic-bezier(.16, 1, .3, 1) both; animation-delay: calc(var(--d, 0) * 1ms); }
        @media (prefers-reduced-motion: reduce) { [data-dashboard] .dash-tcard { animation: none; } }
        @media (prefers-reduced-motion: reduce) { [data-dashboard] :is(.dash-chip, .dash-card, .dash-field, .panel-field, .dash-link, .dash-icon-btn) { transition: none; } }
    </style>
    @endpush

    <main class="flex w-full flex-col gap-[50px] p-[20px] sm:p-[50px]">
        @if (! $dashboardReady)
            <div class="animate-pulse flex flex-col gap-[50px]" role="status" aria-label="Cargando panel">
                <div class="flex flex-col gap-[20px]">
                    <div class="panel-header h-[30px] w-64 max-w-full rounded-[18px]"></div>
                    <div class="panel-header h-[15px] w-96 max-w-full rounded-[18px]"></div>
                </div>
                <div class="grid grid-cols-1 gap-[20px] lg:grid-cols-3">
                    <div class="dash-card h-[253px]"></div>
                    <div class="dash-card h-[253px]"></div>
                    <div class="dash-card h-[253px]"></div>
                </div>
                <div class="dash-card h-[420px]"></div>
                <span class="sr-only">Cargando información del dashboard...</span>
            </div>
        @else
            @php
                $periodMonth = collect($months)->firstWhere('number', (int) $selectedMonth);
                $periodLabel = trim(($periodMonth['name'] ?? '').' '.$selectedYear);
            @endphp

            <!-- Cabecera: título y subtítulo a la izquierda; mes y año a la derecha -->
            <section class="dash-hero">
                <div class="min-w-0">
                    <h1 class="dash-title">Panel General</h1>
                    {{-- Como en Inicio: texto corto y la guía en PDF al lado. Si las rutas están en caché y aún no la incluyen, el enlace se oculta. --}}
                    <p class="dash-sub">Archivos de los contadores por cliente
                        @if (\Illuminate\Support\Facades\Route::has('dashboard.guide'))· <a href="{{ route('dashboard.guide') }}" title="Descargar la guía del Panel General en PDF" class="dash-link focus:outline-none focus:ring-0">Descargar guía PDF</a>@endif</p>
                </div>

                <div class="flex w-full flex-wrap items-center gap-[20px] lg:w-auto">
                    <x-panel-select id="dashboard-month" label="Mes" property="selectedMonth" floating
                        :options="collect($months)->map(fn ($item) => ['value' => $item['number'], 'label' => $item['name']])->all()"
                        class="min-w-[160px] flex-1 sm:w-48 sm:flex-none" />

                    <x-panel-select id="dashboard-year" label="Año" property="selectedYear" floating
                        :options="collect($years)->map(fn ($year) => ['value' => $year, 'label' => $year])->all()"
                        class="min-w-[120px] flex-1 sm:w-32 sm:flex-none" />
                </div>
            </section>

            <!-- Resumen de archivos: una tarjeta por indicador -->
            @if ($canManageCustomers)
                @php
                    $monthName = mb_strtolower($periodMonth['name'] ?? 'el mes elegido');
                    $stats = [
                        ['label' => 'Archivos mensuales subidos', 'video' => 'lanzamiento-aplicacion', 'lead' => 'En '.$monthName, 'verb' => ['los contadores subieron', 'los contadores subieron']],
                        ['label' => 'Archivos anuales subidos', 'video' => 'buscar', 'lead' => 'En '.$selectedYear, 'verb' => ['los contadores subieron', 'los contadores subieron']],
                        ['label' => 'Archivos totales', 'video' => 'billetera-movil', 'lead' => 'En total', 'verb' => ['los contadores han subido', 'los contadores han subido']],
                    ];
                    $statValues = [$totalFilesMonth, $totalFilesYear, $totalFiles];
                @endphp

                <section aria-label="Resumen de archivos">
                    <div class="dash-head">
                        <div class="min-w-0">
                            <h2 class="dash-h2">Resumen de archivos</h2>
                            <p class="dash-muted">Archivos que subieron los contadores para el control de los clientes.</p>
                        </div>
                        @if ($periodLabel !== '')
                            <div class="dash-meta">
                                <span class="dash-chip">Periodo: {{ $periodLabel }}</span>
                            </div>
                        @endif
                    </div>

                    <div class="grid grid-cols-1 gap-[20px] lg:grid-cols-3">
                        @foreach ($stats as $index => $stat)
                            {{-- Tarjeta como las de Inicio: animación arriba, luego título, número y nota, a 20px --}}
                            <div class="dash-card dash-tcard min-w-0" style="--d: {{ 80 + $index * 60 }}">
                                <x-loop-video :name="$stat['video']" class="dash-tcard-visual" />
                                <span class="dash-t dash-card-title truncate">{{ $stat['label'] }}</span>
                                {{-- El número es parte de la frase, con la misma letra que el resto: «En octubre los contadores subieron 0 archivos.» --}}
                                @php $statCount = (int) $statValues[$index]; @endphp
                                <span class="dash-t dash-card-text">{{ $stat['lead'] }} {{ $stat['verb'][$statCount === 1 ? 0 : 1] }} {{ number_format($statCount) }} {{ $statCount === 1 ? 'archivo' : 'archivos' }}.</span>
                            </div>
                        @endforeach
                    </div>
                </section>
            @endif

            <!-- Informe de clientes -->
            @php
                $filteredCustomers = $this->filteredCustomers;
                $customerCount = $filteredCustomers->count();
                $customersPerPage = $this->customersPerPage();
                $lastCustomerPage = max(1, (int) ceil($customerCount / $customersPerPage));
                $currentCustomerPage = max(1, min($customerPage, $lastCustomerPage));
                $firstCustomer = ($currentCustomerPage - 1) * $customersPerPage + 1;
                $lastCustomer = min($currentCustomerPage * $customersPerPage, $customerCount);
                $customerPages = collect([1, ...range(max(1, $currentCustomerPage - 2), min($lastCustomerPage, $currentCustomerPage + 2)), $lastCustomerPage])->unique()->sort()->values();
            @endphp

            <section aria-label="Informe de clientes">
                <div class="dash-head">
                    <div class="min-w-0">
                        <h2 class="dash-h2">Informe de clientes</h2>
                        <p class="dash-muted">Avance del control de cada cliente por servicio, según los archivos de sus contadores.</p>
                    </div>
                    <div class="dash-meta">
                        <span class="dash-chip tabular-nums">{{ $customerCount }} {{ $customerCount === 1 ? 'cliente' : 'clientes' }}</span>
                    </div>
                </div>

                <!-- Estatus a la izquierda y buscador a la derecha -->
                <div class="mb-[20px] flex flex-wrap items-center justify-between gap-[20px]">
                    <div class="flex flex-wrap items-center gap-[20px]" role="tablist" aria-label="Estatus de los clientes">
                        <button type="button" role="tab" wire:click.prevent="customersPorcentageIncomplete"
                            aria-selected="{{ $filterType === 'incomplete' ? 'true' : 'false' }}"
                            class="dash-chip {{ $filterType === 'incomplete' ? 'is-on' : '' }} focus:outline-none focus:ring-0">Incompletos</button>

                        <button type="button" role="tab" wire:click.prevent="customersPorcentageComplete"
                            aria-selected="{{ $filterType === 'complete' ? 'true' : 'false' }}"
                            class="dash-chip {{ $filterType === 'complete' ? 'is-on' : '' }} focus:outline-none focus:ring-0">Completos</button>
                    </div>

                    @if ($this->customers->isNotEmpty())
                        <div class="relative w-full sm:w-[320px]">
                            <label for="dashboard-search" class="sr-only">Buscar cliente</label>
                            <svg class="pointer-events-none absolute left-[20px] top-1/2 h-[16px] w-[16px] -translate-y-1/2" style="color: var(--dash-muted)" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="m21 21-4.35-4.35M17 11a6 6 0 11-12 0 6 6 0 0112 0z" /></svg>
                            <input id="dashboard-search" wire:model.live.debounce.500ms="search" type="search" autocomplete="off" placeholder="Buscar cliente o RFC..."
                                class="dash-field w-full py-0 pl-[46px] pr-[20px] leading-none" style="color: var(--panel-text)">
                        </div>
                    @endif
                </div>

                <div id="dashboard-customer-list" class="scroll-mt-[20px] transition-opacity" x-on:dashboard-page-changed.window="document.getElementById('dashboard-customer-list')?.scrollIntoView({ behavior: 'smooth', block: 'start' })" wire:loading.class="opacity-60" wire:target="search,selectedMonth,selectedYear,customersPorcentageIncomplete,customersPorcentageComplete,setCustomerPage,setCustomerColumns">
                    @if ($this->customers->isEmpty())
                        <div class="dash-card">
                            @if ($canManageCustomers)
                                <x-panel-empty-state subtitle="No se encontraron clientes para gestionar">
                                    <x-slot name="icon">
                                        <svg class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM5 21a7 7 0 0114 0" /></svg>
                                    </x-slot>
                                    No hay clientes
                                    <x-slot name="action">
                                        <button type="button" wire:click="redirectToCreateCustomer" class="dash-chip is-on focus:outline-none focus:ring-0">Agregar</button>
                                    </x-slot>
                                </x-panel-empty-state>
                            @else
                                <x-panel-empty-state>
                                    <x-slot name="icon">
                                        <svg class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM5 21a7 7 0 0114 0" /></svg>
                                    </x-slot>
                                    Sin clientes asignados
                                </x-panel-empty-state>
                            @endif
                        </div>
                    @elseif ($filteredCustomers->isEmpty())
                        <div class="dash-card">
                            <x-panel-empty-state>
                                <x-slot name="icon">
                                    @if ($filterType === 'complete')
                                        <svg class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9 12.75 11.25 15 15 9.75M21 12a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
                                    @else
                                        <svg class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 6v6l4 2m5-2a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
                                    @endif
                                </x-slot>
                                Sin clientes con estatus {{ $filterType === 'complete' ? 'Completo' : 'Incompleto' }}
                            </x-panel-empty-state>
                        </div>
                    @else
                        <div class="grid grid-cols-[repeat(auto-fill,minmax(min(100%,280px),1fr))] gap-[20px] xl:grid-cols-[repeat(auto-fill,minmax(min(100%,320px),1fr))]"
                            x-data="{ columns: @js($customerColumns), observer: null,
                                syncColumns() {
                                    const width = Math.max(0, this.$el.clientWidth);
                                    const minimum = window.matchMedia('(min-width: 1280px)').matches ? 320 : 280;
                                    const columns = Math.max(1, Math.floor((width + 20) / (minimum + 20)));
                                    if (columns !== this.columns) { this.columns = columns; this.$wire.setCustomerColumns(columns); }
                                },
                                init() { this.observer = new ResizeObserver(() => this.syncColumns()); this.observer.observe(this.$el); this.syncColumns(); },
                                destroy() { this.observer?.disconnect(); }
                            }">
                            @foreach ($filteredCustomers->forPage($currentCustomerPage, $customersPerPage) as $customer)
                                @php
                                    $uniqueServiceIds = $customer->services->pluck('service_id')->unique();
                                    $displayName = mb_strtoupper(trim(preg_replace('/\s+/', ' ', $customer['name'].' '.$customer['last_name'].' '.$customer['maternal_last_name'])));
                                @endphp
                                <div wire:key="dashboard-customer-{{ $customer->id }}" role="link" tabindex="0" @click="openCustomer(@js(route('customers.view', $customer->id)))" @keydown.enter="openCustomer(@js(route('customers.view', $customer->id)))"
                                    class="dash-card is-link relative flex min-w-0 flex-col gap-[20px]">
                                    @if ($customer->services->isNotEmpty())
                                        <div data-card-actions @click.stop @keydown.enter.stop class="absolute right-[12px] top-[12px] z-10">
                                            <x-dropdown align="right" width="48" content-classes="panel-surface panel-border border p-[5px] !rounded-[18px]" dropdown-classes="!top-full !mt-[10px] !rounded-[18px]">
                                                <x-slot name="trigger">
                                                    <button type="button" wire:click.prevent aria-label="Opciones del cliente" class="dash-icon-btn cursor-pointer focus:outline-none focus:ring-0">
                                                        @svg('feathericon-more-vertical', 'h-[18px] w-[18px]')
                                                    </button>
                                                </x-slot>

                                                <x-slot name="content">
                                                    <button type="button" wire:click.prevent='annualReport({{ $customer->id }})'
                                                        class="panel-tab block w-full rounded-[14px] bg-transparent p-[20px] text-left leading-none focus:outline-none focus:ring-0">Resumen anual</button>
                                                </x-slot>
                                            </x-dropdown>
                                        </div>
                                    @endif

                                    <div class="flex items-center gap-[20px] {{ $customer->services->isNotEmpty() ? 'pr-[36px]' : '' }}">
                                        <span class="dash-avatar" aria-hidden="true">
                                            @if ($customer['url_photo'])
                                                <img src="{{ asset('storage/photos/' . $customer['url_photo']) }}" alt="" loading="lazy">
                                            @else
                                                {{ mb_strtoupper(mb_substr($customer['name'], 0, 2)) }}
                                            @endif
                                        </span>

                                        <div class="min-w-0" title="{{ $displayName }}">
                                            <span class="dash-t dash-card-title truncate">{{ $displayName }}</span>
                                            <span class="dash-t dash-card-text truncate">{{ mb_strtoupper((string) $customer['rfc']) }}</span>
                                        </div>
                                    </div>

                                    @if ($customer->services->isNotEmpty())
                                        {{-- Dos aros por vez. Todos los clientes llevan las flechas: con dos servicios o menos quedan inactivas (sin abrir el cliente al pulsarlas). --}}
                                        @php $servicePages = $uniqueServiceIds->values()->chunk(2)->values(); @endphp
                                        <div class="dash-divider flex items-center" x-data="{ page: 0, last: {{ $servicePages->count() - 1 }} }">
                                            <button type="button" @click.stop="if (page > 0) page--" :aria-disabled="page === 0" aria-label="Servicios anteriores"
                                                :class="page === 0 ? 'cursor-default opacity-40' : ''"
                                                class="dash-link inline-flex h-[20px] w-[20px] shrink-0 items-center justify-center focus:outline-none focus:ring-0">
                                                <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M15.75 19.5 8.25 12l7.5-7.5" /></svg>
                                            </button>

                                            <div class="min-w-0 flex-1">
                                                @foreach ($servicePages as $pageIndex => $pageServices)
                                                    <div x-show="page === {{ $pageIndex }}" @if ($pageIndex > 0) x-cloak @endif class="flex justify-center gap-x-[20px]">
                                                        @foreach ($pageServices as $serviceId)
                                                            @php
                                                                $inService = $this->services[$serviceId] ?? null;
                                                                $percentageKey = "{$customer->id}-{$serviceId}";
                                                            @endphp
                                                            <div class="flex w-[90px] flex-col items-center justify-between gap-[20px] text-center">
                                                                <div class="flex h-[45px] w-full items-end justify-center">
                                                                    <span class="-my-[7.5px] line-clamp-2 leading-[30px]" style="color: var(--dash-muted)" title="{{ $inService?->service ?? 'Sin servicio' }}">{{ $inService?->service ?? 'Sin servicio' }}</span>
                                                                </div>
                                                                <x-radial-progress :month="$this->selectedMonth" :customerId="$customer->id"
                                                                    :percentageKey="$percentageKey" :serviceId="$serviceId" />
                                                            </div>
                                                        @endforeach

                                                        {{-- Siempre dos aros por página: si falta uno, queda con guiones --}}
                                                        @for ($emptySlot = $pageServices->count(); $emptySlot < 2; $emptySlot++)
                                                            <div class="flex w-[90px] flex-col items-center justify-between gap-[20px] text-center" aria-hidden="true">
                                                                <div class="flex h-[45px] w-full items-center justify-center">
                                                                    <span class="leading-none" style="color: var(--dash-muted)">--</span>
                                                                </div>
                                                                <div class="radial-progress relative flex items-center justify-center">
                                                                    <svg width="56" height="56" viewBox="0 0 100 100" class="-rotate-90 transform">
                                                                        <circle cx="50" cy="50" r="46" stroke="#e5e7eb" stroke-width="8" fill="none" />
                                                                    </svg>
                                                                    <span class="percentage-text absolute" style="color: var(--dash-muted)">--</span>
                                                                </div>
                                                            </div>
                                                        @endfor
                                                    </div>
                                                @endforeach
                                            </div>

                                            <button type="button" @click.stop="if (page < last) page++" :aria-disabled="page === last" aria-label="Servicios siguientes"
                                                :class="page === last ? 'cursor-default opacity-40' : ''"
                                                class="dash-link inline-flex h-[20px] w-[20px] shrink-0 items-center justify-center focus:outline-none focus:ring-0">
                                                <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="m8.25 4.5 7.5 7.5-7.5 7.5" /></svg>
                                            </button>
                                        </div>
                                    @else
                                        <div class="dash-divider">
                                            <span class="dash-t block font-semibold" style="line-height: calc(.7em + 20px)">Sin servicios contratados</span>
                                            <span class="dash-t dash-card-text">Este cliente aún no tiene servicios activos.</span>
                                        </div>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>

                @if ($customerCount > $customersPerPage)
                    <nav class="mt-[20px] flex flex-wrap items-center justify-between gap-[20px]" aria-label="Páginas del informe de clientes">
                        <span class="dash-muted whitespace-nowrap tabular-nums">Mostrando {{ $firstCustomer }}–{{ $lastCustomer }} de {{ $customerCount }}</span>
                        <div class="flex max-w-full items-center gap-[10px] overflow-x-auto" role="group" aria-label="Seleccionar página">
                            <button type="button" wire:click="setCustomerPage({{ $currentCustomerPage - 1 }})" @disabled($currentCustomerPage === 1)
                                class="dash-chip shrink-0" aria-label="Página anterior">Anterior</button>
                            @php $previousCustomerPage = 0; @endphp
                            @foreach ($customerPages as $page)
                                @if ($previousCustomerPage && $page > $previousCustomerPage + 1)
                                    <span class="px-[5px]" style="color: var(--dash-muted)" aria-hidden="true">…</span>
                                @endif
                                <button type="button" wire:click="setCustomerPage({{ $page }})" @if ($page === $currentCustomerPage) aria-current="page" @endif
                                    class="dash-chip {{ $page === $currentCustomerPage ? 'is-on' : '' }} min-w-[50px] shrink-0 tabular-nums" aria-label="Página {{ $page }}">{{ $page }}</button>
                                @php $previousCustomerPage = $page; @endphp
                            @endforeach
                            <button type="button" wire:click="setCustomerPage({{ $currentCustomerPage + 1 }})" @disabled($currentCustomerPage === $lastCustomerPage)
                                class="dash-chip shrink-0" aria-label="Página siguiente">Siguiente</button>
                        </div>
                    </nav>
                @endif
            </section>
        @endif
    </main>

    @if ($annualReportCustomerId)
        @livewire('annual-report-modal', ['customerId' => $annualReportCustomerId, 'year' => $selectedYear], key('annual-report-'.$annualReportCustomerId.'-'.$selectedYear))
    @endif

</div>
