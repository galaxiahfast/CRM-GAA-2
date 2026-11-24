@php
    $role = auth()->user()->role->role;

    $periodMonth = collect($months ?? [])->firstWhere('number', (int) $selectedMonth);
    $periodLabel = trim(($periodMonth['name'] ?? '').' '.$selectedYear);
@endphp

{{-- Detalle del cliente con el diseño de Inicio, Organigrama y Panel General (tamaño real, Poppins de 15px, títulos de
     sección de 18px, tarjetas con borde gris de 1px y esquinas de 18px, 20px exactos entre todo). Solo cambia la
     presentación; la lógica vive en App\Livewire\Customer\DetalleCliente. --}}
<div
    data-panel
    data-customer-detail
    x-data="{
        viewScale: 90,
        go: false,
        isCompact: window.innerWidth / window.appAutoScale() < 1024,
        back: null,
        scaledHeight: null,
        observer: null,
        init() {
            this.back = this.resolveBack();
            /* La entrada arranca cuando la página y la letra ya cargaron (si no, se ve a tirones); a los 2 s arranca de todos modos */
            const start = () => requestAnimationFrame(() => requestAnimationFrame(() => { this.go = true; }));
            Promise.race([document.fonts?.ready || Promise.resolve(), new Promise((r) => setTimeout(r, 800))]).then(start);
            setTimeout(() => { this.go = true; }, 2000);
            try {
                const saved = Number(null);
                if (saved >= 70 && saved <= 100) this.viewScale = saved;
            } catch (error) {}
            this.$nextTick(() => {
                this.observer = new ResizeObserver(() => this.syncHeight());
                this.observer.observe(this.$refs.scaled);
                this.syncHeight();
            });
        },
        resolveBack() {
            /* Pantalla a la que vuelve la flecha Regresar: la anotada por el Panel general al abrir el cliente o, si no hay, la página anterior que informa el navegador. */
            const sameApp = (href) => {
                try {
                    const url = new URL(href);
                    return url.origin === window.location.origin && url.pathname !== window.location.pathname && !/login|logout/.test(url.pathname) ? url.href : null;
                } catch (error) { return null; }
            };
            try {
                const key = 'customer-detail-return';
                const reloaded = performance.getEntriesByType('navigation')[0]?.type === 'reload';
                const stored = JSON.parse(sessionStorage.getItem(key) || 'null');
                let target = reloaded && stored && stored.path === window.location.pathname ? sameApp(stored.url) : null;
                if (! target) {
                    const marker = JSON.parse(sessionStorage.getItem('customer-detail-back') || 'null');
                    if (marker && Date.now() - marker.at < 30000) target = sameApp(marker.url);
                    if (! target) target = sameApp(document.referrer);
                }
                sessionStorage.removeItem('customer-detail-back');
                if (target) sessionStorage.setItem(key, JSON.stringify({ path: window.location.pathname, url: target }));
                else sessionStorage.removeItem(key);
                return target;
            } catch (error) {
                return sameApp(document.referrer);
            }
        },
        destroy() {
            this.observer?.disconnect();
        },
        jump(id) {
            const target = document.getElementById(id);
            if (! target) return;
            const calm = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
            target.scrollIntoView({ behavior: calm ? 'auto' : 'smooth', block: 'start' });
        },
        copy(text) {
            /* Portapapeles moderno y, si el navegador no lo permite (sitio sin https), el método clásico */
            const fallback = () => {
                try {
                    const area = Object.assign(document.createElement('textarea'), { value: text });
                    area.setAttribute('readonly', '');
                    area.style.cssText = 'position:fixed;opacity:0;left:-9999px';
                    document.body.appendChild(area);
                    area.select();
                    const ok = document.execCommand('copy');
                    area.remove();
                    return ok;
                } catch (error) { return false; }
            };
            if (navigator.clipboard && window.isSecureContext) return navigator.clipboard.writeText(text).then(() => true, () => fallback());
            return Promise.resolve(fallback());
        },
        drop(event, on) {
            const card = event.target.closest?.('.panel-upload');
            if (card) card.classList.toggle('is-drop', on);
        },
        syncHeight() {
            if (this.$refs.scaled) this.scaledHeight = Math.ceil(this.$refs.scaled.offsetHeight * (this.viewScale / 100));
        },
        setScale(value) {
            this.viewScale = Math.min(100, Math.max(70, Number(value) || 90));
            try { localStorage.setItem('customer-detail-view-scale', String(this.viewScale)); } catch (error) {}
            this.$nextTick(() => this.syncHeight());
        },
    }"
    @resize.window.debounce.150ms="isCompact = window.innerWidth / window.appAutoScale() < 1024; syncHeight()"
    @dragover="drop($event, true)" @dragleave="drop($event, false)" @drop="drop($event, false)"
    :class="{ 'cd-go': go }"
    class="relative isolate min-h-[calc((var(--app-dvh)-123px)*var(--app-zoom,1))] w-full min-w-0 text-[15px]"
>
    {{-- Los estilos van a la cabecera de la página (una sola vez): dentro del componente se enviaban completos en cada actualización de Livewire. --}}
    @push('styles')
    <x-panel-styles />
    <style>
        /* Detalle del cliente con el diseño de Inicio, Organigrama y Panel General: tamaño real (sin el zoom de la app),
           letra Poppins de 15px, títulos de sección de 18px, tarjetas con borde gris de 1px y esquinas de 18px y 20px exactos
           entre todo. Al pasar el mouse las tarjetas solo cambian apenas de fondo; los campos no se remarcan. */
        [data-customer-detail] { zoom: calc(1 / var(--app-zoom, 1)); }
        body:has([data-customer-detail]) [data-direct-chat] { right: 50px !important; }
        body:has([data-customer-detail]) [data-direct-chat] .app-zoom-overlay { zoom: 1; }
        body:has([data-customer-detail]) [data-direct-chat] section[aria-label="Mensajes"] { max-height: calc(100dvh - 123px * var(--app-zoom, 1)); }
        @media (max-width: 639px) { body:has([data-customer-detail]) [data-direct-chat] { right: 10px !important; } }
        body:has([data-customer-detail]) [data-panel-select-list].app-zoom-overlay { zoom: 1; }

        [data-panel][data-customer-detail] { --panel-border: #a1a1aa; }
        [data-customer-detail] {
            --cd-green: #15803d;
            --cd-muted: color-mix(in srgb, var(--panel-text) 58%, transparent);
            --cd-soft: color-mix(in srgb, var(--panel-accent) 6%, var(--panel-surface));
            color: var(--panel-text);
        }
        html.module-dark-theme [data-panel][data-customer-detail] {
            --panel-page: #09090b;
            --panel-surface: #09090b;
            --panel-header: #0f0f12;
            --panel-subtle: #0c0c0f;
            --panel-hover: #131316;
            --panel-border: #52525b;
            --panel-text: #ffffff;
            --cd-green: #4ade80;
            --cd-soft: #111116;
            background-color: var(--panel-page);
        }

        /* Cada texto mide lo que sus letras: el margen de 20px es la distancia que se ve */
        [data-customer-detail] :is(h1, h2, p, .cd-t) { margin: 0; text-box: trim-both cap alphabetic; }
        [data-customer-detail] .truncate { overflow: clip; overflow-clip-margin: 10px; }
        [data-customer-detail] .cd-title { font-size: 30px; font-weight: 600; line-height: calc(.7em + 20px); letter-spacing: -.02em; color: var(--panel-text); }
        [data-customer-detail] .cd-sub { margin-top: 20px; font-size: 15px; line-height: calc(.7em + 20px); color: var(--cd-muted); }
        [data-customer-detail] .cd-h2 { font-size: 18px; font-weight: 600; line-height: calc(.7em + 20px); letter-spacing: -.01em; color: var(--panel-text); }
        [data-customer-detail] .cd-muted { font-size: 15px; line-height: calc(.7em + 20px); color: var(--cd-muted); }
        [data-customer-detail] p.cd-muted { margin-top: 20px; }
        [data-customer-detail] .cd-hero { display: flex; flex-wrap: wrap; align-items: flex-end; justify-content: space-between; gap: 20px; }
        /* Título y descripción a la izquierda, etiquetas abajo a la derecha. Las etiquetas (50px) no estiran la fila: así el título
           queda a 50px exactos de lo de arriba y la descripción a 20px de lo de abajo */
        [data-customer-detail] .cd-head { display: grid; grid-template-columns: minmax(0, 1fr) auto; align-items: end; column-gap: 20px; margin-bottom: 20px; }
        [data-customer-detail] .cd-head > .cd-meta { margin-top: -50px; }
        @media (max-width: 767px) { [data-customer-detail] .cd-head { display: flex; flex-direction: column; align-items: flex-start; gap: 20px; } [data-customer-detail] .cd-head > .cd-meta { margin-top: 0; } }
        [data-customer-detail] .cd-meta { display: flex; flex-wrap: wrap; align-items: center; gap: 20px; }

        [data-customer-detail] .cd-chip { display: inline-flex; align-items: center; justify-content: center; gap: 10px; min-height: 50px; padding: 0 20px; border: 1px solid var(--panel-border); border-radius: 18px; background: var(--panel-surface); font-size: 15px; line-height: 1; color: var(--panel-text); white-space: nowrap; transition: background-color 150ms ease; }
        [data-customer-detail] :is(button, a).cd-chip:not(.is-on):hover { background: var(--panel-hover); }
        [data-customer-detail] .cd-chip.is-on { border-color: var(--panel-text); background: var(--panel-text); color: var(--panel-surface); }
        [data-customer-detail] .cd-chip-count { opacity: .6; font-variant-numeric: tabular-nums; }
        [data-customer-detail] .cd-link { color: var(--cd-green); font-weight: 500; transition: opacity 150ms ease; }
        [data-customer-detail] .cd-link:hover { opacity: .7; }
        [data-customer-detail] .cd-danger { color: #dc2626; font-weight: 500; transition: opacity 150ms ease; }
        html.module-dark-theme [data-customer-detail] .cd-danger { color: #f87171; }
        [data-customer-detail] .cd-danger:hover { opacity: .7; }

        [data-customer-detail] .cd-card { border: 1px solid var(--panel-border); border-radius: 18px; background: var(--panel-surface); padding: 20px; transition: background-color 150ms ease; }
        [data-customer-detail] .cd-card:hover { background: var(--panel-hover); }
        html.module-dark-theme [data-customer-detail] .cd-card:hover { background: var(--panel-hover); }
        [data-customer-detail] .cd-card-title { display: block; font-size: 15px; font-weight: 600; line-height: calc(.7em + 20px); color: var(--panel-text); }
        [data-customer-detail] .cd-card-text { display: block; margin-top: 20px; font-size: 15px; line-height: calc(.7em + 20px); color: var(--cd-muted); }
        [data-customer-detail] .cd-avatar { display: grid; height: 50px; width: 50px; flex-shrink: 0; place-items: center; overflow: hidden; border: 1px solid var(--panel-border); border-radius: 9999px; background: var(--cd-soft); font-size: 15px; font-weight: 600; }
        [data-customer-detail] .cd-avatar img { height: 100%; width: 100%; object-fit: cover; }
        [data-customer-detail] .cd-list > li + li { margin-top: 20px; }

        /* Campos (mes, año, servicio): 50px, esquinas de 18px y sin remarcar al pasar el mouse ni al elegirlos */
        [data-customer-detail] .panel-field { min-height: 50px; border: 1px solid var(--panel-border) !important; border-radius: 18px !important; background: var(--panel-surface) !important; box-shadow: none !important; }
        [data-customer-detail] .panel-field:is(:hover, :focus, :focus-within) { border-color: var(--panel-border) !important; outline: none !important; box-shadow: none !important; }

        /* Tarjetas de los PDF (acuse y comprobante) con el mismo borde y esquinas; al pasar el mouse solo cambia el fondo */
        [data-customer-detail] :is(.panel-upload, .cd-files .panel-header) { border-radius: 18px !important; border-color: var(--panel-border) !important; transition: background-color 150ms ease; }
        [data-customer-detail] .panel-upload:hover { background: var(--panel-hover) !important; }
        html.module-dark-theme [data-customer-detail] .panel-upload:hover { background: var(--panel-hover) !important; }

        /* Entrada como en Inicio: cada bloque sube 16px mientras aparece, en cascada (menos de 1 s). Se espera a que cargue la
           página (clase cd-go); las tarjetas nuevas que llegan al cambiar de servicio también entran así */
        @keyframes cd-rise { from { opacity: 0; translate: 0 16px; } to { opacity: 1; translate: 0 0; } }
        [data-customer-detail] .cd-rise { animation: cd-rise 450ms cubic-bezier(.16, 1, .3, 1) both; animation-delay: calc(var(--i, 0) * 80ms); }
        [data-customer-detail] .cd-pop { animation: cd-rise 450ms cubic-bezier(.16, 1, .3, 1) both; animation-delay: calc(var(--d, 0) * 1ms); }
        [data-customer-detail]:not(.cd-go) :is(.cd-rise, .cd-pop) { animation-play-state: paused; }
        /* El aro de avance se llena desde cero */
        @keyframes cd-ring { from { stroke-dasharray: 0 176; } }
        [data-customer-detail].cd-go .cd-ring-fill { animation: cd-ring 900ms cubic-bezier(.16, 1, .3, 1) 300ms both; }

        /* Resumen: cuatro tarjetas del mismo alto (como las de Inicio): zona visual de 150px con un círculo de 90px, título,
           tres líneas grises y la acción al pie, siempre abajo a la derecha */
        [data-customer-detail] .cd-tiles { display: grid; grid-template-columns: repeat(auto-fill, minmax(260px, 1fr)); grid-auto-rows: 1fr; gap: 20px; }
        [data-customer-detail] .cd-tile { display: flex; flex-direction: column; min-width: 0; }
        [data-customer-detail] .cd-visual { display: grid; height: 150px; place-items: center; margin-bottom: 20px; }
        [data-customer-detail] .cd-orb { position: relative; display: grid; height: 90px; width: 90px; place-items: center; overflow: hidden; border-radius: 9999px; background: var(--cd-soft); color: var(--panel-accent); transition: transform 300ms cubic-bezier(.16, 1, .3, 1); }
        [data-customer-detail] .cd-orb-photo { border: 1px solid var(--panel-border); }
        [data-customer-detail] .cd-orb img { height: 100%; width: 100%; object-fit: cover; }
        [data-customer-detail] .cd-icon { height: 40px; width: 40px; }
        [data-customer-detail] .cd-ring { position: absolute; inset: 0; height: 100%; width: 100%; rotate: -90deg; }
        [data-customer-detail] .cd-orb-text { position: relative; font-size: 18px; font-weight: 600; line-height: calc(.7em + 20px); color: var(--panel-text); }
        [data-customer-detail] .cd-tile:hover .cd-orb { transform: scale(1.06); }
        [data-customer-detail] .cd-tile-body { display: flex; flex: 1 1 auto; flex-direction: column; min-width: 0; }
        [data-customer-detail] .cd-tile-foot { display: flex; align-items: center; justify-content: flex-end; margin-top: 20px; }
        [data-customer-detail] .cd-tile-foot > * { line-height: calc(.7em + 20px); text-box: trim-both cap alphabetic; }
        [data-customer-detail] .cd-go-link { display: inline-flex; align-items: center; gap: 8px; font-size: 15px; }
        [data-customer-detail] .cd-go-link > span:last-child { transition: translate 200ms ease; }
        [data-customer-detail] :is(.cd-tile:hover, .cd-go-link:focus-visible) .cd-go-link > span:last-child { translate: 4px 0; }
        [data-customer-detail] .cd-dot { height: 8px; width: 8px; flex-shrink: 0; border-radius: 9999px; background: currentColor; }

        /* Selector de servicio y apartado: dos tarjetas iguales, cada una con título, nota gris y sus etiquetas */
        [data-customer-detail] .cd-pick:hover { background: var(--panel-surface); }
        [data-customer-detail] .cd-chips { display: flex; flex-wrap: wrap; align-items: center; gap: 20px; margin-top: 20px; }
        [data-customer-detail] .cd-chip-empty { color: var(--cd-muted); }
        [data-customer-detail] .cd-chip.is-green { color: var(--cd-green); font-weight: 500; }
        [data-customer-detail] .cd-chip.is-red { color: #dc2626; font-weight: 500; }
        html.module-dark-theme [data-customer-detail] .cd-chip.is-red { color: #f87171; }

        /* Archivos: tarjetas de estado en dos columnas; cabecera con el nombre a la izquierda y la acción a la derecha */
        [data-customer-detail] .cd-files > .grid { align-items: stretch; }
        /* Dos tarjetas de estado por fila solo cuando cada una mide al menos 640px: así los textos de los PDF caben completos */
        [data-customer-detail] .cd-groups { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 640px), 1fr)); gap: 20px; }
        [data-customer-detail] .cd-group { display: flex; flex-direction: column; gap: 20px; }
        [data-customer-detail] .cd-group:hover { background: var(--panel-surface); }
        [data-customer-detail] .cd-group-head { display: flex; align-items: center; justify-content: space-between; gap: 20px; min-width: 0; }
        [data-customer-detail] .cd-group-head > button { line-height: calc(.7em + 20px); }

        /* Tarjetas de los PDF: icono en un círculo suave de 50px y las dos líneas a 20px; al arrastrar un PDF encima cambia el fondo */
        [data-customer-detail] :is(.panel-upload, .cd-files .panel-header) { min-height: 92px; gap: 20px !important; }
        [data-customer-detail] :is(.panel-upload, .cd-files .panel-header) > span:first-child { display: grid; height: 50px; width: 50px; place-items: center; border-radius: 9999px; background: var(--cd-soft); transition: transform 300ms cubic-bezier(.16, 1, .3, 1); }
        [data-customer-detail] .panel-upload:hover > span:first-child { transform: translateY(-2px); }
        [data-customer-detail] :is(.panel-upload, .cd-files .panel-header) .min-w-0 > :is(span, div) { line-height: calc(.7em + 20px) !important; text-box: trim-both cap alphabetic; }
        [data-customer-detail] :is(.panel-upload, .cd-files .panel-header) .mt-\[15px\] { margin-top: 20px !important; }
        /* Dentro de la tarjeta de un estado ya se ve su nombre: se quita la clave repetida («QR ·») para que el texto quepa completo */
        [data-customer-detail] .cd-group-state .panel-upload .min-w-0 > span:first-child > span.panel-muted:first-child { display: none; }
        [data-customer-detail] .panel-upload.is-drop { background: var(--panel-hover) !important; }
        @media (prefers-reduced-motion: reduce) {
            [data-customer-detail] :is(.cd-rise, .cd-pop), [data-customer-detail].cd-go .cd-ring-fill { animation: none; }
            [data-customer-detail] :is(.cd-orb, .cd-go-link > span:last-child, .panel-upload > span:first-child) { transition: none; }
        }

        @media (prefers-reduced-motion: reduce) { [data-customer-detail] :is(.cd-chip, .cd-card, .cd-link, .cd-danger, .panel-upload) { transition: none; } }
    </style>
    @endpush

    <div class="w-full">
        <div x-ref="scaled">
            <main class="flex w-full flex-col gap-[50px] p-[20px] sm:p-[50px]">
                @if (isset($notFound) && $notFound)
                    <section class="cd-card">
                        <x-panel-empty-state subtitle="El cliente que buscas no existe o fue eliminado.">
                            <x-slot name="icon">
                                <svg class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 9v2m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
                            </x-slot>
                            Cliente no encontrado
                            <x-slot name="action">
                                <a href="{{ route('dashboard') }}" class="cd-chip is-on focus:outline-none focus:ring-0">Volver al Panel general</a>
                            </x-slot>
                        </x-panel-empty-state>
                    </section>
                @else
                    @php
                        $fullName = trim($customer->name.' '.($customer->last_name ? $customer->last_name.' '.$customer->maternal_last_name : ''));
                        $initials = mb_strtoupper(mb_substr($customer->name, 0, 2));
                        $tone = $percentage == 0 ? 'red' : ($percentage < 99 ? 'amber' : ($percentage == 100 ? 'green' : 'gray'));
                        $ringLength = 2 * M_PI * 28;
                        $ringFill = $ringLength * max(0, min(100, (float) $percentage)) / 100;
                        $accountants = $customer->accountants->sortByDesc(fn ($accountant) => $accountant->pivot->status);
                        // Contadores asignados: quien consulta como Administrador siempre aparece primero. Se decide por el rol
                        // (no por un usuario fijo), así funciona igual en el servidor local y en el remoto.
                        $viewerId = auth()->id();
                        $accountantItems = $accountants
                            ->map(fn ($accountant) => ['id' => $accountant->id, 'name' => trim(preg_replace('/\s+/', ' ', $accountant->name.' '.$accountant->last_name)), 'active' => (int) $accountant->pivot->status === 1])
                            ->values();
                        if ($role === 'Administrador') {
                            $viewerItem = $accountantItems->firstWhere('id', $viewerId) ?? ['id' => $viewerId, 'name' => trim(preg_replace('/\s+/', ' ', auth()->user()->name.' '.auth()->user()->last_name)), 'active' => true];
                            $accountantItems = $accountantItems->reject(fn ($item) => $item['id'] === $viewerId)->prepend($viewerItem)->values();
                        }
                        $hasContact = $customer->phone || $customer->email || $customer->address;
                    @endphp

                    @error('error')
                        <div class="panel-danger-box rounded-[18px] border p-[20px]" role="alert" x-data="{ show: true }" x-show="show" x-init="setTimeout(() => show = false, 5000)">
                            {{ $message }}
                        </div>
                    @enderror

                    @error('pdfsValidate')
                        <div class="panel-danger-box rounded-[18px] border p-[20px]" role="alert" x-data="{ show: true }" x-show="show" x-init="setTimeout(() => show = false, 5000)">
                            {{ $message }}
                        </div>
                    @enderror

                    @php
                        $hasServices = ! (empty($services) || count($services) === 0);
                        $hasSubServices = $subServicesCustomer && $subServicesCustomer->isNotEmpty();
                        $serviceTotal = $hasServices ? count($serviceRelation) : 0;
                        $selectedServiceName = $hasServices ? optional(collect($serviceRelation)->firstWhere('id', $selectedServiceId))->service : null;
                        $selectedSubServiceName = $selectedSubService->sub_service ?? null;
                        $initialsOf = fn ($name) => mb_strtoupper(mb_substr($name, 0, 1).(($parts = preg_split('/\s+/', trim($name))) && count($parts) > 1 ? mb_substr(end($parts), 0, 1) : mb_substr($name, 1, 1)));
                    @endphp

                    @php
                        $pending = max(0, (int) $totalPdfAvailable - (int) $countPDFs);
                        $statusLabel = $percentage == 0 ? 'Sin avance' : ($percentage >= 100 ? 'Completo' : 'En proceso');
                        $subServiceTotal = $hasSubServices ? $subServicesCustomer->count() : 0;
                        $contactCopy = $customer->email ?: ($customer->phone ? '+'.$customer->codePhone.' '.$customer->phone : null);
                        $shownAccountants = $accountantItems->count() > 3 ? $accountantItems->take(2) : $accountantItems;
                        $extraAccountants = $accountantItems->count() - $shownAccountants->count();
                    @endphp

                    <!-- Cabecera como la de Inicio: nombre grande y datos en gris con la guía en verde; a la derecha, mes y año -->
                    <section class="cd-hero cd-rise" style="--i: 0">
                        <div class="min-w-0">
                            <h1 class="cd-title break-words" title="{{ $fullName }}">{{ $fullName }}</h1>
                            <p class="cd-sub">RFC {{ $customer->rfc }} · {{ $serviceTotal }} {{ $serviceTotal === 1 ? 'servicio contratado' : 'servicios contratados' }} · <a href="{{ route('section.guide', 'detalle-cliente') }}" title="Descargar la guía de Detalle del cliente en PDF" class="cd-link">Descargar guía PDF</a></p>
                        </div>

                        <div class="flex w-full flex-wrap items-center gap-[20px] lg:w-auto">
                            <x-panel-select id="customer-month" label="Mes" property="selectedMonth" floating
                                :options="collect($months)->map(fn ($month) => ['value' => $month['number'], 'label' => $month['name']])->all()"
                                class="min-w-[160px] flex-1 sm:w-48 sm:flex-none" />

                            <x-panel-select id="customer-year" label="Año" property="selectedYear" floating
                                :options="collect($years)->map(fn ($year) => ['value' => $year, 'label' => $year])->all()"
                                class="min-w-[120px] flex-1 sm:w-32 sm:flex-none" />
                        </div>
                    </section>

                    <!-- Resumen: cuatro tarjetas iguales como las de Inicio (círculo de 90px arriba, título, tres líneas y una acción al pie) -->
                    <section aria-label="Resumen del periodo" class="cd-rise" style="--i: 1">
                        <div class="cd-head">
                            <div class="min-w-0">
                                <h2 class="cd-h2">Resumen del periodo</h2>
                                <p class="cd-muted">Avance de {{ $periodLabel !== '' ? $periodLabel : 'este periodo' }}, servicio elegido, contacto y contadores.</p>
                            </div>
                            @if ($selectedServiceId)
                                <div class="cd-meta">
                                    <span class="cd-chip"><span class="cd-dot panel-tone-{{ $tone }}" aria-hidden="true"></span>{{ $statusLabel }}</span>
                                </div>
                            @endif
                        </div>

                        <div class="cd-tiles">
                            <!-- Avance -->
                            <article class="cd-card cd-tile cd-pop" style="--d: 120">
                                <div class="cd-visual">
                                    <div class="cd-orb panel-tone-{{ $tone }}" role="img" aria-label="Avance {{ $percentage }}%">
                                        <svg class="cd-ring" viewBox="0 0 64 64" fill="none" aria-hidden="true">
                                            <circle class="panel-ring-track" cx="32" cy="32" r="28" stroke-width="3" />
                                            <circle class="cd-ring-fill" cx="32" cy="32" r="28" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-dasharray="{{ round($ringFill, 2) }} {{ round($ringLength, 2) }}" />
                                        </svg>
                                        <span class="cd-t cd-orb-text tabular-nums">{{ $percentage }}%</span>
                                    </div>
                                </div>
                                <div class="cd-tile-body">
                                    <span class="cd-t cd-card-title truncate">Avance del periodo</span>
                                    @if ($selectedServiceId)
                                        <span class="cd-t cd-card-text truncate">{{ $countPDFs }} de {{ $totalPdfAvailable }} formatos cargados</span>
                                        <span class="cd-t cd-card-text truncate">{{ $pending === 0 ? 'No falta ningún formato' : 'Faltan '.$pending.' por subir' }}</span>
                                    @else
                                        <span class="cd-t cd-card-text truncate">Sin archivos</span>
                                    @endif
                                    <span class="cd-t cd-card-text truncate">{{ $periodLabel }}</span>
                                </div>
                                <div class="cd-tile-foot">
                                    <a href="#cd-docs" class="cd-link cd-go-link" @click.prevent="jump('cd-docs')">Ver documentos <span aria-hidden="true">→</span></a>
                                </div>
                            </article>

                            <!-- Servicio elegido -->
                            <article class="cd-card cd-tile cd-pop" style="--d: 170">
                                <div class="cd-visual">
                                    <span class="cd-orb" aria-hidden="true">
                                        <svg class="cd-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="1.2"><path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 0 0-3.375-3.375h-1.5A1.125 1.125 0 0 1 13.5 7.125v-1.5a3.375 3.375 0 0 0-3.375-3.375H8.25m0 12.75h7.5m-7.5 3H12M10.5 2.25H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 0 0-9-9Z" /></svg>
                                    </span>
                                </div>
                                <div class="cd-tile-body">
                                    <span class="cd-t cd-card-title truncate">Servicio elegido</span>
                                    <span class="cd-t cd-card-text truncate" title="{{ $selectedServiceName }}">{{ $selectedServiceName ?: 'Sin servicio elegido' }}</span>
                                    <span class="cd-t cd-card-text truncate" title="{{ $selectedSubServiceName }}">{{ $selectedSubServiceName ?: 'Sin apartado elegido' }}</span>
                                    <span class="cd-t cd-card-text truncate">{{ $subServiceTotal }} {{ $subServiceTotal === 1 ? 'apartado contratado' : 'apartados contratados' }}</span>
                                </div>
                                <div class="cd-tile-foot">
                                    <a href="#cd-docs" class="cd-link cd-go-link" @click.prevent="jump('cd-docs')">Cambiar <span aria-hidden="true">→</span></a>
                                </div>
                            </article>

                            <!-- Contacto -->
                            <article class="cd-card cd-tile cd-pop" style="--d: 220">
                                <div class="cd-visual">
                                    <span class="cd-orb cd-orb-photo" aria-hidden="true">
                                        @if ($customer->url_photo)
                                            <img src="{{ asset('storage/photos/' . $customer->url_photo) }}" alt="">
                                        @else
                                            <span class="cd-t cd-orb-text">{{ $initials }}</span>
                                        @endif
                                    </span>
                                </div>
                                <div class="cd-tile-body">
                                    <span class="cd-t cd-card-title truncate">Contacto</span>
                                    <span class="cd-t cd-card-text truncate">{{ $customer->phone ? '+'.$customer->codePhone.' '.$customer->phone : 'Sin teléfono' }}</span>
                                    <span class="cd-t cd-card-text truncate" title="{{ $customer->email }}">{{ $customer->email ?: 'Sin correo' }}</span>
                                    <span class="cd-t cd-card-text truncate" title="{{ $customer->address }}">{{ $customer->address ?: 'Sin dirección' }}</span>
                                </div>
                                <div class="cd-tile-foot">
                                    @if ($contactCopy)
                                        <button type="button" class="cd-link cd-go-link focus:outline-none focus:ring-0" x-data="{ copied: null }"
                                            @click="copy(@js($contactCopy)).then((ok) => { copied = ok; clearTimeout($data.timer); $data.timer = setTimeout(() => copied = null, 1800); })">
                                            {{-- Si el navegador no deja copiar se avisa (nunca falla en silencio) --}}
                                            <span x-text="copied === true ? 'Copiado' : (copied === false ? 'No se pudo copiar' : @js($customer->email ? 'Copiar correo' : 'Copiar teléfono'))">{{ $customer->email ? 'Copiar correo' : 'Copiar teléfono' }}</span>
                                            <span aria-hidden="true" x-text="copied === true ? '✓' : (copied === false ? '×' : '→')">→</span>
                                        </button>
                                    @else
                                        <span class="cd-muted">Sin datos para copiar</span>
                                    @endif
                                </div>
                            </article>

                            <!-- Contadores asignados -->
                            <article class="cd-card cd-tile cd-pop" style="--d: 270">
                                <div class="cd-visual">
                                    <span class="cd-orb" aria-hidden="true">
                                        <svg class="cd-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="1.2"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19.128a9.38 9.38 0 0 0 2.625.372 9.337 9.337 0 0 0 4.121-.952 4.125 4.125 0 0 0-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 0 1 8.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0 1 11.964-3.07M12 6.375a3.375 3.375 0 1 1-6.75 0 3.375 3.375 0 0 1 6.75 0Zm8.25 2.25a2.625 2.625 0 1 1-5.25 0 2.625 2.625 0 0 1 5.25 0Z" /></svg>
                                    </span>
                                </div>
                                <div class="cd-tile-body">
                                    <span class="cd-t cd-card-title truncate">Contadores asignados</span>
                                    @forelse ($shownAccountants as $accountantItem)
                                        <span class="cd-t cd-card-text truncate" title="{{ $accountantItem['name'] }}{{ $accountantItem['active'] ? '' : ' (inactivo)' }}">{{ $accountantItem['name'] }}{{ $accountantItem['active'] ? '' : ' · inactivo' }}</span>
                                    @empty
                                        <span class="cd-t cd-card-text truncate">Sin contadores asignados</span>
                                    @endforelse
                                    @if ($extraAccountants > 0)
                                        <span class="cd-t cd-card-text truncate" title="{{ $accountantItems->slice(2)->pluck('name')->join(', ') }}">y {{ $extraAccountants }} más</span>
                                    @endif
                                </div>
                                <div class="cd-tile-foot">
                                    <span class="cd-muted">{{ $accountantItems->count() }} {{ $accountantItems->count() === 1 ? 'asignado' : 'asignados' }}</span>
                                </div>
                            </article>
                        </div>
                    </section>

                    <!-- Documentos del cliente: dos tarjetas iguales, una para elegir el servicio y otra para el apartado -->
                    <section id="cd-docs" aria-label="Documentos del cliente" class="cd-rise scroll-mt-[50px]" style="--i: 2">
                        <div class="cd-head">
                            <div class="min-w-0">
                                <h2 class="cd-h2">Documentos del cliente</h2>
                                <p class="cd-muted">Elige un servicio y un apartado; después sube el acuse y el comprobante en PDF.</p>
                            </div>
                            @if ($selectedServiceId)
                                <div class="cd-meta">
                                    <span class="cd-chip tabular-nums" title="Formatos que faltan por subir del servicio elegido en el periodo">{{ $pending === 0 ? 'Todo cargado' : 'Pendientes: '.$pending }}</span>
                                </div>
                            @endif
                        </div>

                        @if ($hasServices || $hasSubServices)
                            <div class="hidden gap-[20px] md:grid md:grid-cols-2">
                                <div class="cd-card cd-pick">
                                    <span class="cd-t cd-card-title">1 · Servicio</span>
                                    <span class="cd-t cd-card-text">{{ $serviceTotal }} {{ $serviceTotal === 1 ? 'servicio contratado' : 'servicios contratados' }}</span>
                                    <div class="cd-chips" role="tablist" aria-label="Servicios del cliente">
                                        @foreach ($serviceRelation as $service)
                                            <button type="button" role="tab" wire:key="customer-service-{{ $service->id }}"
                                                wire:click="selectButton({{ $service->id }}, {{ $customer->id }})"
                                                aria-selected="{{ $selectedServiceId === $service->id ? 'true' : 'false' }}"
                                                class="cd-chip {{ $selectedServiceId === $service->id ? 'is-on' : '' }} focus:outline-none focus:ring-0">
                                                <span>{{ $service->service }}</span>
                                                <span class="cd-chip-count" title="Apartados contratados">{{ $serviceCounts[$service->id] ?? 0 }}</span>
                                            </button>
                                        @endforeach
                                    </div>
                                </div>

                                <div class="cd-card cd-pick">
                                    <span class="cd-t cd-card-title">2 · Apartado</span>
                                    <span class="cd-t cd-card-text">{{ $subServiceTotal }} {{ $subServiceTotal === 1 ? 'apartado' : 'apartados' }} {{ $selectedServiceName ? 'de '.$selectedServiceName : 'del servicio' }}</span>
                                    <div class="cd-chips" role="tablist" aria-label="Apartados del servicio">
                                        @forelse ($subServicesCustomer ?? [] as $subService)
                                            <a href="#" role="tab" wire:key="customer-subservice-{{ $subService->id }}"
                                                wire:click.prevent="selectSubServiceButton({{ $subService->id }})"
                                                aria-selected="{{ $selectedSubServices === $subService->id ? 'true' : 'false' }}"
                                                class="cd-chip {{ $selectedSubServices === $subService->id ? 'is-on' : '' }} focus:outline-none focus:ring-0">{{ $subService->sub_service }}</a>
                                        @empty
                                            <span class="cd-chip cd-chip-empty">Sin apartados</span>
                                        @endforelse
                                    </div>
                                </div>
                            </div>

                            <!-- En celular: listas desplegables con el mismo diseño de mes y año -->
                            <div class="flex flex-col gap-[20px] md:hidden">
                                @if ($hasServices)
                                    <x-panel-select id="customer-service" label="Servicio" :selected="$selectedServiceId" floating
                                        :options="collect($serviceRelation)->map(fn ($service) => ['value' => $service->id, 'label' => $service->service])->all()"
                                        x-on:panel-select="$wire.selectButton($event.detail.value, {{ $customer->id }})" />
                                @endif

                                @if ($hasSubServices)
                                    <x-panel-select id="customer-subservice" label="Apartado" :selected="$selectedSubServices" floating
                                        :options="collect($subServicesCustomer)->map(fn ($subService) => ['value' => $subService->id, 'label' => $subService->sub_service])->all()"
                                        x-on:panel-select="$wire.selectSubServiceButton($event.detail.value)" />
                                @endif
                            </div>
                        @endif

                        @unless ($selectedServiceId)
                            <div class="cd-card {{ $hasServices || $hasSubServices ? 'mt-[20px]' : '' }}">
                                <x-panel-empty-state>
                                    <x-slot name="icon">
                                        <svg class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8zM14 2v6h6" /></svg>
                                    </x-slot>
                                    Sin servicios contratados seleccionados
                                </x-panel-empty-state>
                            </div>
                        @endunless
                    </section>

                    <!-- Archivos del apartado: su propia sección con título, descripción y la acción de complementaria a la derecha -->
                    @if ($selectedServiceId)
                        @php
                            $description = $selectedSubService->description ?? '';
                            $showGlobalAction = $selectedSubServiceId !== 1 && $selectedSubServiceId !== 6;
                            $groupCount = $selectedSubServiceId === 1 ? count($states ?? []) : ($selectedSubServiceId === 6 ? count($statements ?? []) : 0);
                            if ($showGlobalAction) {
                                $complementariaFiles = $pdfsDB['complementaria'][$this->selectedSubServiceId] ?? ['acuse' => collect(), 'comprobante' => collect()];
                                $hasComplementaria = $complementariaFiles['acuse']->isNotEmpty() || $complementariaFiles['comprobante']->isNotEmpty();
                                $buttonText = $hasComplementaria || $isComplementaria ? 'Eliminar' : 'Agregar';
                                $isDanger = $isComplementaria || $hasComplementaria;
                            }
                        @endphp
                        <section aria-label="Archivos del apartado" class="cd-rise" style="--i: 3">
                            <div class="cd-head">
                                <div class="min-w-0">
                                    <h2 class="cd-h2">{{ $selectedSubServiceName ?: $selectedServiceName }}</h2>
                                    <p class="cd-muted">{{ $description !== '' ? rtrim($description, '.').'.' : 'Sube el acuse y el comprobante en PDF.' }}</p>
                                </div>
                                <div class="cd-meta">
                                    @if ($showGlobalAction)
                                        <button type="button" wire:click="toggle()"
                                            class="cd-chip {{ $isDanger ? 'is-red' : 'is-green' }} focus:outline-none focus:ring-0">{{ $buttonText }} complementaria</button>
                                    @elseif ($groupCount > 0)
                                        <span class="cd-chip tabular-nums">{{ $groupCount }} {{ $selectedSubServiceId === 1 ? ($groupCount === 1 ? 'estado' : 'estados') : ($groupCount === 1 ? 'declaración' : 'declaraciones') }}</span>
                                    @endif
                                </div>
                            </div>

                            <div class="cd-files">

                                @if ($selectedSubServiceId === 1)
                                    <div class="cd-groups">
                                    @foreach ($states as $key => $state)
                                        @php
                                            $normalFiles = $pdfsDB['normal'][$state->id] ?? [
                                                'acuse' => collect(),
                                                'comprobante' => collect(),
                                            ];
                                            $complementariaFiles = $pdfsDB['complementaria'][$state->id] ?? [
                                                'acuse' => collect(),
                                                'comprobante' => collect(),
                                            ];

                                            $hasComplementaria =
                                                $complementariaFiles['acuse']->isNotEmpty() ||
                                                $complementariaFiles['comprobante']->isNotEmpty();
                                            $isOpen = $this->isStateOpen($state->id);
                                            $buttonText = $hasComplementaria || $isOpen ? 'Eliminar' : 'Agregar';
                                            $isDanger = $isOpen || $hasComplementaria;
                                        @endphp
                                        <section wire:key="customer-state-{{ $state->id }}" class="cd-card cd-group cd-group-state cd-pop" style="--d: {{ 120 + $loop->index * 50 }}">
                                            <div class="cd-group-head">
                                                <span class="cd-t cd-card-title min-w-0 truncate">{{ $state->name }}</span>
                                                <button type="button" wire:click="toggleState({{ $state->id }})"
                                                    class="{{ $isDanger ? 'cd-danger' : 'cd-link' }} {{ $hasComplementaria ? 'cursor-not-allowed' : '' }} cd-t w-fit shrink-0 focus:outline-none focus:ring-0">{{ $buttonText }} complementaria</button>
                                            </div>

                                            <div class="grid gap-[20px] sm:grid-cols-2">
                                                <!-- Archivos Normales -->
                                                <x-format-pdf model="pdfs.normal.acuse" :pdf="$normalFiles['acuse']"
                                                    :successMessage="$successMessage" fileType="Acuse" declarationType="Normal"
                                                    :state="$state" />

                                                <x-format-pdf model="pdfs.normal.comprobante" :pdf="$normalFiles['comprobante']"
                                                    fileType="Comprobante" declarationType="Normal"
                                                    :state="$state" :successMessage="$successMessage" :comprobante-normal-is-visible="$complementariaFiles['acuse']->isEmpty() &&
                                                        $complementariaFiles['comprobante']->isEmpty()" />

                                                <!-- Archivos Complementaria -->
                                                @if ($hasComplementaria || $isOpen)
                                                    <x-format-pdf model="pdfs.complementaria.acuse"
                                                        :pdf="$complementariaFiles['acuse']" fileType="Acuse"
                                                        declarationType="Complementaria" :state="$state" />

                                                    <x-format-pdf model="pdfs.complementaria.comprobante"
                                                        :pdf="$complementariaFiles['comprobante']" fileType="Comprobante"
                                                        declarationType="Complementaria" :state="$state" />
                                                @endif
                                            </div>
                                        </section>
                                    @endforeach
                                    </div>
                                @elseif ($selectedSubServiceId === 6)
                                    <div class="cd-groups">
                                    @foreach ($statements as $statement)
                                        @php
                                            $normalFiles = $pdfsDB['normal'][$statement->id] ?? [
                                                'acuse' => collect(),
                                                'comprobante' => collect(),
                                            ];
                                            $complementariaFiles = $pdfsDB['complementaria'][$statement->id] ?? [
                                                'acuse' => collect(),
                                                'comprobante' => collect(),
                                            ];

                                            $hasComplementaria =
                                                $complementariaFiles['acuse']->isNotEmpty() ||
                                                $complementariaFiles['comprobante']->isNotEmpty();
                                            $isOpen = $this->isStatementOpen($statement->id);
                                            $buttonText = $hasComplementaria || $isOpen ? 'Eliminar' : 'Agregar';
                                            $isDanger = $isOpen || $hasComplementaria;
                                        @endphp
                                        <section wire:key="customer-statement-{{ $statement->id }}" class="cd-card cd-group cd-pop" style="--d: {{ 120 + $loop->index * 50 }}">
                                            <div class="cd-group-head">
                                                <span class="cd-t cd-card-title min-w-0 truncate">{{ $statement->statement }}</span>
                                                <button type="button" wire:click="toggleStatement({{ $statement->id }})"
                                                    class="{{ $isDanger ? 'cd-danger' : 'cd-link' }} {{ $hasComplementaria ? 'cursor-not-allowed' : '' }} cd-t w-fit shrink-0 focus:outline-none focus:ring-0">{{ $buttonText }} complementaria</button>
                                            </div>

                                            <div class="grid gap-[20px] sm:grid-cols-2">
                                                <!-- Archivos Normales -->
                                                <x-format-pdf model="pdfs.normal.acuse" :pdf="$normalFiles['acuse']"
                                                    :successMessage="$successMessage" fileType="Acuse" declarationType="Normal"
                                                    :statement="$statement" />

                                                <x-format-pdf model="pdfs.normal.comprobante" :pdf="$normalFiles['comprobante']"
                                                    fileType="Comprobante" declarationType="Normal"
                                                    :statement="$statement" :successMessage="$successMessage" :comprobante-normal-is-visible="$complementariaFiles['acuse']->isEmpty() &&
                                                        $complementariaFiles['comprobante']->isEmpty()" />

                                                <!-- Archivos Complementaria -->
                                                @if ($hasComplementaria || $isOpen)
                                                    <x-format-pdf model="pdfs.complementaria.acuse"
                                                        :pdf="$complementariaFiles['acuse']" fileType="Acuse"
                                                        declarationType="Complementaria" :statement="$statement" />

                                                    <x-format-pdf model="pdfs.complementaria.comprobante"
                                                        :pdf="$complementariaFiles['comprobante']" fileType="Comprobante"
                                                        declarationType="Complementaria" :statement="$statement" />
                                                @endif
                                            </div>
                                        </section>
                                    @endforeach
                                    </div>
                                @else
                                    @php
                                        $normalFiles = $pdfsDB['normal'][$selectedSubServiceId] ?? [
                                            'acuse' => collect(),
                                            'comprobante' => collect(),
                                        ];
                                        $complementariaFiles = $pdfsDB['complementaria'][$selectedSubServiceId] ?? [
                                            'acuse' => collect(),
                                            'comprobante' => collect(),
                                        ];
                                    @endphp

                                    <div class="grid gap-[20px] sm:grid-cols-2">
                                        <!-- Archivos Normales -->
                                        <x-format-pdf model="pdfs.normal.acuse" :pdf="$normalFiles['acuse']"
                                            :successMessage="$successMessage" fileType="Acuse" declarationType="Normal" />

                                        <x-format-pdf model="pdfs.normal.comprobante" :pdf="$normalFiles['comprobante']"
                                            fileType="Comprobante" declarationType="Normal" :successMessage="$successMessage"
                                            :comprobante-normal-is-visible="$complementariaFiles['acuse']->isEmpty() &&
                                                $complementariaFiles['comprobante']->isEmpty()" />

                                        <!-- Archivos Complementaria -->
                                        @if (
                                            $complementariaFiles['acuse']->isNotEmpty() ||
                                                $complementariaFiles['comprobante']->isNotEmpty() ||
                                                $isComplementaria)
                                            <x-format-pdf model="pdfs.complementaria.acuse" :pdf="$complementariaFiles['acuse']"
                                                fileType="Acuse" declarationType="Complementaria" />

                                            <x-format-pdf model="pdfs.complementaria.comprobante" :pdf="$complementariaFiles['comprobante']"
                                                fileType="Comprobante" declarationType="Complementaria" />
                                        @endif
                                    </div>
                                @endif
                            </div>
                        </section>
                    @endif
                @endif
            </main>
        </div>
    </div>

    @unless (isset($notFound) && $notFound)
        <!-- Subida de PDF en curso (fuera del contenedor escalado para cubrir toda la pantalla) -->
        <div wire:loading wire:target="pdfs.normal.acuse,pdfs.normal.comprobante,pdfs.complementaria.acuse,pdfs.complementaria.comprobante">
            <div role="alert" aria-live="polite" class="fixed inset-0 z-[60] flex items-center justify-center bg-black/40 p-[20px]">
                <div class="panel-surface panel-border flex max-w-[320px] flex-col items-center gap-[20px] rounded-[18px] border p-[20px] text-center shadow-[0_8px_24px_rgba(0,0,0,0.20)]">
                    <span class="relative grid h-14 w-14 place-items-center">
                        <span class="panel-border absolute inset-0 rounded-full border-4"></span>
                        <span class="panel-spinner absolute inset-0 animate-spin rounded-full border-4"></span>
                        <svg class="panel-accent h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8zM14 2v6h6" /></svg>
                    </span>
                    <span class="panel-accent leading-none">Subiendo PDF…</span>
                    <p class="panel-muted leading-snug">Estamos cargando tu archivo de manera segura. Por favor espera un momento.</p>
                </div>
            </div>
        </div>

        @if ($successMessage)
            @php
                $toastTone = match ($typeMessage) {
                    'error' => 'panel-tone-red',
                    'alert' => 'panel-tone-amber',
                    default => 'panel-tone-green',
                };
            @endphp
            <div class="app-zoom-overlay panel-surface panel-border fixed bottom-[30px] right-[20px] z-[70] flex w-[calc(100%-40px)] max-w-sm items-center gap-[20px] rounded-[18px] border p-[20px] shadow-[0_8px_24px_rgba(0,0,0,0.12)] sm:right-[30px] lg:bottom-[100px]"
                role="alert" x-data="{ show: true }" x-show="show"
                x-transition:enter="transition ease-out duration-300"
                x-transition:enter-start="opacity-0 translate-y-2"
                x-transition:enter-end="opacity-100 translate-y-0"
                x-transition:leave="transition ease-in duration-200"
                x-transition:leave-start="opacity-100 translate-y-0"
                x-transition:leave-end="opacity-0 translate-y-2"
                @toast-hidden.window="if ($event.detail.message === @js($successMessage)) show = false"
                x-init="setTimeout(() => {
                    show = false;
                    $wire.set('successMessage', null);
                }, 3000)">
                <span class="{{ $toastTone }} panel-header panel-border grid h-9 w-9 shrink-0 place-items-center rounded-xl border">
                    @if ($iconSVG)
                        @svg($iconSVG, 'h-5 w-5')
                    @endif
                </span>
                <span class="min-w-0 flex-1 leading-snug">{{ $successMessage }}</span>
                <button type="button" aria-label="Cerrar" @click="show = false; $wire.set('successMessage', null);"
                    class="panel-icon-button grid h-9 w-9 shrink-0 place-items-center rounded-xl focus:outline-none focus:ring-0">
                    <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M6 6l12 12M18 6L6 18" /></svg>
                </button>
            </div>
        @endif
    @endunless

</div>
