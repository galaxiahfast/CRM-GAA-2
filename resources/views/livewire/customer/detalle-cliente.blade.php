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
        viewScale: 100,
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
            this.viewScale = Math.min(100, Math.max(70, Number(value) || 100));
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

        [data-customer-detail] .cd-chip { display: inline-flex; align-items: center; justify-content: center; gap: 10px; min-height: 50px; padding: 0 20px; border: 1px solid var(--panel-border); border-radius: 18px; background: var(--panel-surface); font-size: 15px; line-height: 1; color: var(--panel-text); white-space: nowrap; transition: border-color 150ms ease; }
        [data-customer-detail] :is(button, a).cd-chip:not(.is-on):hover { border-color: var(--panel-text); }
        /* Dos columnas como en Inicio: contenido a la izquierda y «Avance del año» (400px) a la derecha, a 50px */
        [data-customer-detail] .cd-columns { display: grid; gap: 50px; align-items: start; }
        @media (min-width: 1280px) { [data-customer-detail] .cd-columns { grid-template-columns: minmax(0, 1fr) 400px; } }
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

        /* ===== Ajustes con el diseño de Inicio ===== */
        [data-customer-detail] { --cd-ring: color-mix(in srgb, var(--panel-accent) 35%, var(--panel-border)); --cd-shadow: 0 0 20px rgba(15, 23, 42, .12); }
        html.module-dark-theme [data-customer-detail] { --cd-shadow: 0 0 20px rgba(0, 0, 0, .6); }
        /* Mes y año: como en Panel General, al pasar el puntero el contorno se pone negro (al abrirlos o escribir sigue gris) */
        [data-customer-detail] .panel-field, [data-customer-detail] .panel-field:is(:hover, :focus, :focus-visible, :active, [aria-expanded="true"]) { border-color: var(--panel-border) !important; outline: none !important; box-shadow: none !important; }
        [data-customer-detail] .panel-field:hover { border-color: var(--panel-text) !important; }

        /* Resumen: como las tarjetas de Inicio. Cuatro en una fila cuando cada una mide al menos 225px (columna de 960px); si no, dos, todas del
           mismo alto; zona visual de 150px en blanco con esquinas de 12px; título de 16px, tres líneas grises y la acción en
           verde sin flecha. Al pasar el puntero se marca el borde y aparece la sombra (el fondo no cambia). */
        [data-customer-detail] .cd-summary { container-type: inline-size; }
        /* Tarjetas de 245px (el ancho de las de Inicio) (no se estiran a lo ancho): las que quepan en una fila, pegadas a la izquierda */
        [data-customer-detail] .cd-tiles { grid-template-columns: repeat(auto-fill, minmax(0, 245px)); justify-content: start; grid-auto-rows: 1fr; }
        /* En celular las tarjetas ocupan todo el ancho (una por fila) */
        @media (max-width: 599px) { [data-customer-detail] .cd-tiles { grid-template-columns: minmax(0, 1fr); } }
        [data-customer-detail] .cd-tile { transition: background-color 150ms ease; }
        [data-customer-detail] .cd-tile:hover, html.module-dark-theme [data-customer-detail] .cd-tile:hover { background: var(--panel-hover); }
        [data-customer-detail] .cd-visual { border-radius: 12px; background: #ffffff; }
        html.module-dark-theme [data-customer-detail] .cd-visual { background: var(--panel-surface); }
        [data-customer-detail] .cd-tile .cd-card-title { font-size: 16px; }

        /* Avance del año: un botón por mes (tres por fila) con el mes, el porcentaje y una barra de avance; el mes que se está
           viendo va en negro. Debajo, el mes elegido por servicio. */
        [data-customer-detail] .cd-months { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 20px; margin-top: 20px; }
        [data-customer-detail] .cd-month { display: flex; min-width: 0; flex-direction: column; align-items: stretch; padding: 20px; border: 1px solid var(--panel-border); border-radius: 18px; background: var(--panel-surface); text-align: left; cursor: pointer; transition: border-color 180ms ease, box-shadow 180ms ease, background-color 180ms ease; }
        [data-customer-detail] button.cd-month:hover { background: var(--panel-hover); }
        [data-customer-detail] .cd-month > :is(.cd-month-name, .cd-month-value) { display: block; line-height: calc(.7em + 20px); text-box: trim-both cap alphabetic; white-space: nowrap; }
        [data-customer-detail] .cd-month-name { font-size: 15px; color: var(--cd-muted); }
        [data-customer-detail] .cd-month-value { margin-top: 20px; font-size: 18px; font-weight: 600; font-variant-numeric: tabular-nums; color: var(--panel-text); }
        [data-customer-detail] .cd-bar { display: block; height: 4px; width: 100%; margin-top: 20px; overflow: hidden; border-radius: 9999px; background: color-mix(in srgb, var(--panel-border) 45%, transparent); }
        [data-customer-detail] .cd-bar > i { display: block; height: 100%; border-radius: inherit; background: currentColor; transition: width 600ms cubic-bezier(.16, 1, .3, 1); }
        [data-customer-detail] .cd-month.is-on { border-color: var(--panel-text); background: var(--panel-text); }
        [data-customer-detail] button.cd-month.is-on:hover { background: var(--panel-text); border-color: var(--panel-text); }
        [data-customer-detail] .cd-month.is-on .cd-month-name { color: color-mix(in srgb, var(--panel-surface) 70%, transparent); }
        [data-customer-detail] .cd-month.is-on .cd-month-value { color: var(--panel-surface); }
        [data-customer-detail] .cd-month.is-on .cd-bar { background: color-mix(in srgb, var(--panel-surface) 25%, transparent); }

        /* Animación del avance del año: los meses suben en cascada y sus barras se llenan desde cero; al pasar el puntero el mes
           se eleva apenas. (fill-mode «backwards»: al terminar manda el estilo normal, así el hover y el cambio de mes funcionan.) */
        /* Animación sin fin del avance del año: una ola lenta recorre los meses y, apenas llega al último, vuelve a empezar desde el primero: cada mes tiñe 2 s, uno tras otro cada 0.45 s, en un ciclo de 7 s (12 × 0.45 + 2 ≈ 7). Los porcentajes
           y las barras se quedan quietos. El tinte va en una capa aparte para no pelear con el color del hover. */
        @keyframes cd-m-wave { 0%, 27%, 100% { opacity: 0; } 13.5% { opacity: 1; } }
        [data-customer-detail] .cd-month { position: relative; transition: border-color 180ms ease, background-color 180ms ease; }
        [data-customer-detail] .cd-month::before { content: ''; position: absolute; inset: 0; border-radius: inherit; background: color-mix(in srgb, var(--panel-accent) 9%, transparent); opacity: 0; pointer-events: none; animation: cd-m-wave 7s ease-in-out infinite; animation-delay: calc(var(--m, 0) * 450ms); }
        [data-customer-detail] .cd-month.is-on::before { display: none; }
        [data-customer-detail]:not(.cd-go) .cd-month::before { animation-play-state: paused; }
        [data-customer-detail] .cd-month > .cd-month-name { overflow: clip; overflow-clip-margin: 10px; text-overflow: ellipsis; }
        /* Desglose del mes por servicio: título y las mismas tarjetas de los meses (dos por fila), sin recuadro alrededor */
        [data-customer-detail] .cd-svc-block { margin-top: 20px; }
        [data-customer-detail] .cd-svc-title { font-size: 16px; font-weight: 600; line-height: calc(.7em + 20px); color: var(--panel-text); }
        [data-customer-detail] .cd-svc-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 20px; margin-top: 20px; }
        [data-customer-detail] .cd-month.cd-static { cursor: default; }
        [data-customer-detail] .cd-month.cd-static:hover { border-color: var(--panel-border); box-shadow: none; }
        @media (prefers-reduced-motion: reduce) { [data-customer-detail] .cd-month::before { animation: none !important; } [data-customer-detail] .cd-month::before { display: none; } }

        /* Con el formulario de contadores abierto, la página de atrás no se mueve: el scroll solo es de la lista */
        html:has(.cd-assign-overlay), body:has(.cd-assign-overlay) { overflow: hidden !important; }
        .cd-assign-overlay { overscroll-behavior: contain; }

        /* PDF: tarjetas con borde normal (no punteado); al pasar el puntero se marca el borde y aparece la sombra; si falta el
           archivo, a la derecha va el botón «Subir PDF» */
        [data-customer-detail] .panel-upload { border-style: solid !important; transition: background-color 150ms ease !important; }
        [data-customer-detail] .panel-upload:hover, html.module-dark-theme [data-customer-detail] .panel-upload:hover { background: var(--panel-hover) !important; border-color: var(--panel-border) !important; box-shadow: none; }
        [data-customer-detail] .panel-upload.is-drop { background: var(--cd-soft) !important; }
        /* Texto de las tarjetas de PDF como el de las demás tarjetas: el nombre del formato en seminegrita (lo que lo acompaña, en gris
           y normal) y el botón «Subir PDF» también en seminegrita */
        [data-customer-detail] .panel-upload .cd-up-text > span:first-child { font-weight: 600 !important; color: var(--panel-text) !important; }
        [data-customer-detail] .panel-upload .cd-up-text > span:first-child .panel-muted { font-weight: 400 !important; color: var(--cd-muted) !important; }
        [data-customer-detail] .panel-upload .cd-upload-cta { font-weight: 600 !important; }
        /* Línea «Pendiente»: su caja mide solo sus letras (sin medio interlineado abajo), así el bloque de texto queda centrado con el
           icono y el botón y las distancias son las de 20px */
        [data-customer-detail] .panel-upload .cd-up-text > span:last-child { display: flex; align-items: center; gap: 10px; margin-top: 20px !important; line-height: 1 !important; }
        [data-customer-detail] .panel-upload .cd-up-text > span:last-child > span { display: block; line-height: 1; text-box: trim-both cap alphabetic; }
        /* Responsivo: si en la tarjeta no caben el icono, el texto y el botón, el botón baja a su propia línea y ocupa todo el ancho
           (el texto gana casi todo el espacio sobrante cuando sí caben juntos) */
        [data-customer-detail] .panel-upload { flex-wrap: wrap; }
        [data-customer-detail] .panel-upload > .cd-up-text { flex: 1000 1 170px; min-width: 0; }
        [data-customer-detail] .cd-upload-cta { display: inline-flex; min-height: 50px; flex: 1 0 auto; justify-content: center; align-items: center; padding: 0 20px; border: 1px solid var(--panel-border); border-radius: 18px; background: var(--panel-surface); color: var(--panel-text); font-size: 15px; line-height: 1; white-space: nowrap; transition: border-color 150ms ease; }
        [data-customer-detail] .cd-upload-cta:hover { border-color: var(--panel-text); }
        @media (prefers-reduced-motion: reduce) { [data-customer-detail] :is(.cd-tile, .cd-month, .cd-bar > i, .panel-upload, .cd-upload-cta) { transition: none !important; } }

        /* Acciones al pie de las cuatro tarjetas: mismo renglón y mismo verde (sin permiso para asignar, el total va en gris) */
        [data-customer-detail] .cd-tile-foot { min-height: calc(.7em + 20px); }
        [data-customer-detail] .cd-tile-foot > :is(.cd-go-link, .cd-muted) { display: inline-flex; align-items: center; margin: 0; line-height: calc(.7em + 20px); text-box: trim-both cap alphabetic; font-size: 15px; font-weight: 500; }
        [data-customer-detail] .cd-tile-foot .cd-go-link span { font-weight: inherit; }
        [data-customer-detail] .cd-muted-text { color: var(--cd-muted); font-weight: 400 !important; }


        /* Formulario de contadores: mismo formato que los formularios del Organigrama. Borde de 1px gris, esquinas de 18px,
           20px de relleno y entre todo, título de 16px en seminegrita, lista exacta de 3 filas completas con las filas a 20px
           una de otra (cada fila 10px arriba y abajo) y el indicador de scroll solo con el puntero encima. */
        .cd-assign { --cd-line: #a1a1aa; --cd-muted: color-mix(in srgb, var(--panel-text, #18181b) 58%, transparent); display: flex; max-height: calc(100dvh - 40px); width: 100%; max-width: 520px; flex-direction: column; overflow: hidden; border: 1px solid var(--cd-line); border-radius: 18px; background: var(--panel-surface, #fff); color: var(--panel-text, #18181b); box-shadow: 0 0 30px rgba(15, 23, 42, .12); }
        html.module-dark-theme .cd-assign { --panel-surface: #09090b; --panel-text: #ffffff; --panel-subtle: #0c0c0f; --panel-hover: #131316; --cd-line: #52525b; box-shadow: 0 0 30px rgba(0, 0, 0, .6); }
        .cd-assign :is(h2, p) { margin: 0; text-box: trim-both cap alphabetic; }
        .cd-assign-head { display: flex; align-items: flex-start; justify-content: space-between; gap: 20px; padding: 20px; border-bottom: 1px solid var(--cd-line); }
        .cd-assign-title { font-size: 16px; font-weight: 600; line-height: calc(.7em + 20px); color: var(--panel-text, #18181b); }
        .cd-assign-sub { margin-top: 20px !important; font-size: 15px; line-height: calc(.7em + 20px); color: var(--cd-muted); }
        .cd-assign-x { display: grid; height: 50px; width: 50px; flex-shrink: 0; place-items: center; border: 1px solid var(--cd-line); border-radius: 18px; background: var(--panel-surface, #fff); color: var(--panel-text, #18181b); font-size: 20px; line-height: 10px; transition: border-color 150ms ease; }
        .cd-assign-x:hover { border-color: var(--panel-text, #18181b); }
        .cd-assign-body { min-height: 0; flex: 1 1 auto; padding: 20px; }
        .cd-assign-input { display: block; width: 100%; min-height: 50px; padding: 0 20px; border: 1px solid var(--cd-line); border-radius: 18px; background: var(--panel-surface, #fff); color: var(--panel-text, #18181b); font-size: 15px; box-shadow: none; }
        .cd-assign-help { margin-top: 20px !important; font-size: 15px; line-height: calc(.7em + 20px); color: var(--cd-muted); }
        .cd-pick-box { margin-top: 20px; border: 1px solid var(--cd-line); border-radius: 18px; }
        .cd-pick-list { max-height: calc(61px * 3 + 20px); overflow-y: auto; overflow-x: hidden; overscroll-behavior: contain; scroll-snap-type: y mandatory; scrollbar-width: none; border-top: 10px solid var(--panel-surface, #fff); border-bottom: 10px solid var(--panel-surface, #fff); }
        .cd-pick-list::-webkit-scrollbar { display: none; }
        .cd-pick-row { display: flex; box-sizing: content-box; height: 41px; cursor: pointer; align-items: center; gap: 20px; padding: 10px 20px; scroll-snap-align: start; transition: background-color 150ms ease; }
        .cd-pick-row:hover { background: var(--panel-subtle, #f4f4f5); }
        .cd-pick-check { height: 16px; width: 16px; flex-shrink: 0; accent-color: #1A3A6B; }
        .cd-pick-text { display: block; min-width: 0; flex: 1 1 auto; }
        .cd-pick-text > span { display: block; line-height: calc(.7em + 20px); text-box: trim-both cap alphabetic; white-space: nowrap; overflow: clip; overflow-clip-margin: 10px; text-overflow: ellipsis; }
        .cd-assign .cd-pick-name { font-size: 15px; font-weight: 600 !important; text-transform: uppercase; color: var(--panel-text, #18181b); }
        .cd-pick-mail { margin-top: 20px; font-size: 15px; color: var(--cd-muted); }
        .cd-pick-row:has(input:checked) .cd-pick-name { color: #1A3A6B; }
        html.module-dark-theme .cd-pick-row:has(input:checked) .cd-pick-name { color: #60a5fa; }
        .cd-pick-empty { padding: 20px; font-size: 15px; line-height: calc(.7em + 20px); color: var(--cd-muted); }
        .cd-assign-foot { display: flex; justify-content: flex-end; gap: 20px; padding: 20px; border-top: 1px solid var(--cd-line); }
        .cd-assign-btn { display: inline-flex; align-items: center; justify-content: center; padding: 15px 20px; border: 1px solid var(--cd-line); border-radius: 18px; background: var(--panel-surface, #fff); color: var(--panel-text, #18181b); font-size: 15px; line-height: 1.3; transition: border-color 150ms ease, opacity 150ms ease; }
        .cd-assign-btn:hover { border-color: var(--panel-text, #18181b); }
        .cd-assign-btn.is-primary { border-color: var(--panel-text, #18181b); background: var(--panel-text, #18181b); color: var(--panel-surface, #fff); }
        .cd-assign-btn.is-primary:hover { opacity: .85; }
        @media (prefers-reduced-motion: reduce) { .cd-assign-x, .cd-pick-row, .cd-assign-btn { transition: none; } }


        /* Declaraciones cargadas: 12 meses compactos y el panel lateral del mes, con 20px entre todo */
        [data-customer-detail] .cd-decl-months { display: grid; grid-template-columns: repeat(auto-fill, minmax(150px, 1fr)); gap: 20px; }
        [data-customer-detail] .cd-month-tile { display: flex; min-width: 0; height: 47px; align-items: center; justify-content: space-between; gap: 10px; padding: 15px 20px; border: 1px solid var(--panel-border); border-radius: 18px; background: var(--panel-surface); color: var(--panel-text); font-size: 15px; line-height: 15px; transition: background-color 150ms ease, border-color 150ms ease; }
        [data-customer-detail] .cd-month-tile:hover { background: var(--panel-hover); border-color: var(--panel-text); }
        [data-customer-detail] .cd-month-tile.is-on { border-color: var(--panel-text); }
        [data-customer-detail] .cd-month-tile.is-empty { color: var(--cd-muted); }
        [data-customer-detail] .cd-month-count { font-variant-numeric: tabular-nums; font-weight: 600; }
        [data-customer-detail] .cd-month-tile.is-empty .cd-month-count { font-weight: 400; }
        [data-panel][data-customer-detail].cd-drawer-layer { position: fixed; inset: 0; z-index: 200000; display: flex; justify-content: flex-end; min-height: 0; padding: 0; background: transparent; font-size: 15px; }
        [data-customer-detail] .cd-drawer-shade { position: absolute; inset: 0; background: rgba(15, 23, 42, .35); animation: cd-shade-in 200ms ease both; }
        [data-customer-detail] .cd-drawer { position: relative; display: flex; width: min(720px, 100%); height: 100%; flex-direction: column; border-left: 1px solid var(--panel-border); border-radius: 18px 0 0 18px; background: var(--panel-surface); color: var(--panel-text); animation: cd-drawer-in 320ms cubic-bezier(.16, 1, .3, 1) both; }
        [data-customer-detail] .cd-drawer-head { display: flex; align-items: center; justify-content: space-between; gap: 20px; padding: 20px; }
        [data-customer-detail] .cd-drawer-body { display: flex; min-height: 0; flex: 1; flex-direction: column; gap: 20px; overflow-y: auto; padding: 0 20px; scrollbar-width: thin; }
        [data-customer-detail] .cd-drawer-foot { display: flex; padding: 20px; }
        [data-customer-detail] .cd-drawer-empty { margin: 0 !important; }
        @keyframes cd-drawer-in { from { transform: translateX(40px); opacity: 0; } to { transform: none; opacity: 1; } }
        @keyframes cd-shade-in { from { opacity: 0; } to { opacity: 1; } }
        @media (prefers-reduced-motion: reduce) { [data-customer-detail] :is(.cd-drawer, .cd-drawer-shade) { animation: none; } }
        [data-customer-detail] .cd-decl-row { display: flex; flex-shrink: 0; flex-direction: column; gap: 20px; padding: 20px; border: 1px solid var(--panel-border); border-radius: 18px; background: var(--panel-surface); transition: background-color 150ms ease; }
        [data-customer-detail] .cd-decl-row:hover { background: var(--panel-hover); }
        [data-customer-detail] .cd-decl-path { overflow-wrap: anywhere; }
        [data-customer-detail] .cd-decl-actions { display: flex; flex-wrap: wrap; align-items: center; gap: 20px; }
        [data-customer-detail] .cd-chip-danger { color: #dc2626; }
        [data-customer-detail] .cd-chip-danger:not(:disabled):hover { border-color: #dc2626 !important; }
        [data-customer-detail] .cd-chip-danger.is-strong { border-color: #dc2626; background: #dc2626; color: #fff; }
        html.module-dark-theme [data-customer-detail] .cd-chip-danger:not(.is-strong) { color: #f87171; }
        [data-customer-detail] .cd-chip:disabled { cursor: not-allowed; opacity: .5; }
    </style>
    @endpush

    @push('scripts')
        <script>
            // Al abrir o recargar el detalle la página empieza siempre hasta arriba (el navegador, por defecto, regresa al punto donde
            // se había quedado). Solo aplica aquí: al salir con la navegación interna se devuelve el comportamiento normal.
            if ('scrollRestoration' in history) {
                history.scrollRestoration = 'manual';
                document.addEventListener('livewire:navigate', () => { history.scrollRestoration = 'auto'; }, { once: true });
            }
            window.scrollTo(0, 0);
            window.addEventListener('load', () => window.scrollTo(0, 0), { once: true });
        </script>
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

                    <!-- Dos columnas como en Inicio: a la izquierda el resumen, los documentos y los archivos; a la derecha el avance de
                         cada mes del año -->
                    <div class="cd-columns">
                    <div class="flex min-w-0 flex-col gap-[50px]">
                    <!-- Resumen: cuatro tarjetas iguales como las de Inicio (círculo de 90px arriba, título, tres líneas y una acción al pie) -->
                    <section aria-label="Resumen del periodo" class="cd-rise cd-summary" style="--i: 1">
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
                            @php
                                // «Avance del periodo» está oculta; poner en true para volver a mostrarla
                                $showProgressTile = false;
                            @endphp
                            @if ($showProgressTile)
                            <!-- Avance -->
                            <article class="cd-card cd-tile cd-pop" style="--d: 120">
                                <div class="cd-visual">
                                    <x-loop-video name="actualizacion-archivos" />
                                </div>
                                <div class="cd-tile-body">
                                    <span class="cd-t cd-card-title truncate">Avance del periodo</span>
                                    @if ($selectedServiceId)
                                        <span class="cd-t cd-card-text truncate">{{ $percentage }}% completado</span>
                                        <span class="cd-t cd-card-text truncate">{{ $countPDFs }} de {{ $totalPdfAvailable }} formatos cargados</span>
                                        <span class="cd-t cd-card-text truncate">{{ $pending === 0 ? 'No falta ningún formato' : 'Faltan '.$pending.' por subir' }}</span>
                                    @else
                                        <span class="cd-t cd-card-text truncate">Sin archivos</span>
                                    @endif
                                </div>
                                <div class="cd-tile-foot">
                                    <a href="#cd-docs" class="cd-link cd-go-link" @click.prevent="jump('cd-docs')">Ver documentos</a>
                                </div>
                            </article>

                            @endif

                            <!-- Servicio elegido -->
                            <article class="cd-card cd-tile cd-pop" style="--d: 170">
                                <div class="cd-visual">
                                    <x-loop-video name="compartir-archivo" />
                                </div>
                                <div class="cd-tile-body">
                                    <span class="cd-t cd-card-title truncate">Servicio elegido</span>
                                    <span class="cd-t cd-card-text truncate" title="{{ $selectedServiceName }}">{{ $selectedServiceName ?: 'Sin servicio elegido' }}</span>
                                    <span class="cd-t cd-card-text truncate" title="{{ $selectedSubServiceName }}">{{ $selectedSubServiceName ?: 'Sin apartado elegido' }}</span>
                                    <span class="cd-t cd-card-text truncate">{{ $subServiceTotal }} {{ $subServiceTotal === 1 ? 'apartado contratado' : 'apartados contratados' }}</span>
                                </div>
                                <div class="cd-tile-foot">
                                    <a href="#cd-docs" class="cd-link cd-go-link" @click.prevent="jump('cd-docs')">Cambiar</a>
                                </div>
                            </article>

                            <!-- Contacto -->
                            <article class="cd-card cd-tile cd-pop" style="--d: 220">
                                <div class="cd-visual">
                                    <x-loop-video name="buscar" />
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
                                            <span aria-hidden="true" x-show="copied !== null" x-cloak x-text="copied === true ? '✓' : '×'"></span>
                                        </button>
                                    @else
                                        <span class="cd-muted">Sin datos para copiar</span>
                                    @endif
                                </div>
                            </article>

                            <!-- Contadores asignados -->
                            <article class="cd-card cd-tile cd-pop" style="--d: 270">
                                <div class="cd-visual">
                                    <x-loop-video name="proteccion-cuenta" />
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
                                    @if ($this->canAssignAccountants())
                                        <button type="button" wire:click="openAssign" class="cd-link cd-go-link focus:outline-none focus:ring-0">Asignar contador</button>
                                    @else
                                        <span class="cd-go-link cd-muted-text">{{ $accountantItems->count() }} {{ $accountantItems->count() === 1 ? 'asignado' : 'asignados' }}</span>
                                    @endif
                                </div>
                            </article>
                        </div>
                    </section>

                    <!-- Documentos del cliente: dos tarjetas iguales, una para elegir el servicio y otra para el apartado -->
                    <section id="cd-docs" aria-label="Documentos del cliente" class="cd-rise scroll-mt-[50px]" style="--i: 2"
                             x-data x-on:cd-scroll-to-docs.window="$nextTick(() => $el.scrollIntoView({ behavior: 'smooth', block: 'start' }))">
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
                                    <span class="cd-t cd-card-title">Servicio</span>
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
                                    <span class="cd-t cd-card-title">Apartado</span>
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

                    {{-- Declaraciones cargadas, sin ocupar altura: los 12 meses del año elegido con cuántos PDF tiene cada uno. Al apretar un mes
                         se abre a la derecha su panel, donde cada PDF se ve, se reemplaza o se elimina, o se agrega otro. --}}
                    @php
                        $declarationMonths = collect($this->uploadedDeclarations())->keyBy('month');
                        $declarationTotal = $declarationMonths->sum(fn ($group) => count($group['files']));
                        $monthList = collect($months)->values();
                    @endphp
                    <section id="cd-uploaded" aria-label="Declaraciones cargadas" class="cd-rise" style="--i: 4">
                        <div class="cd-head">
                            <div class="min-w-0">
                                <h2 class="cd-h2">Declaraciones cargadas</h2>
                                <p class="cd-muted">Elige un mes de {{ $selectedYear }} para ver, reemplazar, eliminar o agregar sus PDF.</p>
                            </div>
                            <div class="cd-meta">
                                <span class="cd-chip tabular-nums">{{ $declarationTotal }} {{ $declarationTotal === 1 ? 'archivo' : 'archivos' }}</span>
                            </div>
                        </div>

                        <div class="cd-decl-months">
                            @foreach ($monthList as $monthItem)
                                @php
                                    $number = (int) $monthItem['number'];
                                    $group = $declarationMonths->get($number);
                                    $count = $group ? count($group['files']) : 0;
                                    $missing = $group['missing'] ?? 0;
                                @endphp
                                <button type="button" wire:key="cd-month-tile-{{ $selectedYear }}-{{ $number }}" wire:click="openDeclarations({{ $number }})"
                                        @class(['cd-month-tile focus:outline-none focus:ring-0', 'is-empty' => $count === 0, 'is-on' => (int) $selectedMonth === $number])
                                        title="{{ $monthItem['name'] }}: {{ $count }} {{ $count === 1 ? 'archivo' : 'archivos' }}@if ($missing) ({{ $missing }} no está en el servidor)@endif">
                                    <span class="truncate">{{ $monthItem['name'] }}</span>
                                    <span @class(['cd-month-count', 'cd-danger' => $missing > 0])>{{ $count }}</span>
                                </button>
                            @endforeach
                        </div>

                        @if ($declarationsMonth)
                            @php
                                $openGroup = $declarationMonths->get($declarationsMonth);
                                $openName = optional($monthList->firstWhere('number', $declarationsMonth))['name'] ?? '';
                                $openFiles = $openGroup['files'] ?? [];
                            @endphp
                            @teleport('body')
                                <div data-panel data-customer-detail class="cd-drawer-layer" wire:key="cd-drawer"
                                     x-data="{
                                        busy: null,
                                        confirming: null,
                                        replaceFile(event, id) {
                                            const file = event.target.files[0];
                                            event.target.value = '';
                                            if (! file) return;
                                            this.busy = id;
                                            this.$wire.upload('replacementPdf', file,
                                                () => this.$wire.replaceDeclaration(id).finally(() => this.busy = null),
                                                () => { this.busy = null; this.$wire.replacementUploadFailed(); });
                                        },
                                     }"
                                     @keydown.escape.window="$wire.closeDeclarations()">
                                    <div class="cd-drawer-shade" wire:click="closeDeclarations" aria-hidden="true"></div>
                                    <aside class="cd-drawer" role="dialog" aria-modal="true" aria-label="PDF de {{ $openName }} {{ $selectedYear }}">
                                        <header class="cd-drawer-head">
                                            <div class="min-w-0">
                                                <h2 class="cd-h2 truncate">{{ $openName }} {{ $selectedYear }}</h2>
                                                <p class="cd-muted">{{ count($openFiles) }} {{ count($openFiles) === 1 ? 'archivo cargado' : 'archivos cargados' }}</p>
                                            </div>
                                            <button type="button" wire:click="closeDeclarations" class="cd-chip shrink-0 focus:outline-none focus:ring-0">Cerrar</button>
                                        </header>

                                        <div class="cd-drawer-body">
                                            @forelse ($openFiles as $declaration)
                                                <article wire:key="cd-decl-file-{{ $declaration['id'] }}" class="cd-decl-row">
                                                    <div class="flex min-w-0 flex-col">
                                                        <span class="cd-t cd-card-title truncate">@if ($declaration['section']){{ $declaration['section'] }} · @endif{{ ucfirst($declaration['kind']) }}</span>
                                                        <span class="cd-t cd-card-text truncate" title="{{ $declaration['original_name'] }}">{{ $declaration['sub_service'] ?? $declaration['service'] ?? 'Sin apartado' }} · {{ $declaration['original_name'] }}</span>
                                                        <span class="cd-t cd-card-text truncate tabular-nums">Subido el {{ $declaration['uploaded_at'] }}@if ($declaration['user']) por {{ $declaration['user'] }}@endif @if ($declaration['size'] !== null)· {{ $declaration['size'] >= 1048576 ? number_format($declaration['size'] / 1048576, 1).' MB' : max(1, (int) ceil($declaration['size'] / 1024)).' KB' }}@endif</span>
                                                        <span class="cd-t cd-card-text cd-decl-path" title="{{ $declaration['server_path'] }}">@unless ($declaration['exists'])<span class="cd-danger">No está en el servidor:</span> @endunless{{ $declaration['server_path'] }}</span>
                                                    </div>
                                                    <div class="cd-decl-actions">
                                                        <template x-if="confirming !== {{ $declaration['id'] }}">
                                                            <div class="contents">
                                                                @if ($declaration['url'])
                                                                    <a href="{{ $declaration['url'] }}" target="_blank" rel="noopener" class="cd-chip focus:outline-none focus:ring-0">Ver</a>
                                                                @endif
                                                                <label class="cd-chip cursor-pointer" :class="busy === {{ $declaration['id'] }} ? 'pointer-events-none opacity-60' : ''" title="Subir un PDF que reemplace a este">
                                                                    <span x-text="busy === {{ $declaration['id'] }} ? 'Subiendo…' : 'Reemplazar'">Reemplazar</span>
                                                                    <input type="file" accept="application/pdf,.pdf" class="sr-only" :disabled="busy !== null" @change="replaceFile($event, {{ $declaration['id'] }})">
                                                                </label>
                                                                <button type="button" @click="confirming = {{ $declaration['id'] }}" :disabled="busy !== null" class="cd-chip cd-chip-danger focus:outline-none focus:ring-0">Eliminar</button>
                                                            </div>
                                                        </template>
                                                        <template x-if="confirming === {{ $declaration['id'] }}">
                                                            <div class="contents">
                                                                <span class="cd-muted">¿Eliminar este PDF?</span>
                                                                <button type="button" @click="confirming = null" class="cd-chip focus:outline-none focus:ring-0">Cancelar</button>
                                                                <button type="button" wire:click="deleteDeclaration({{ $declaration['id'] }})" @click="confirming = null" wire:loading.attr="disabled" class="cd-chip cd-chip-danger is-strong focus:outline-none focus:ring-0">Sí, eliminar</button>
                                                            </div>
                                                        </template>
                                                    </div>
                                                </article>
                                            @empty
                                                <p class="cd-muted cd-drawer-empty">Aún no hay PDF cargados en {{ $openName }}.</p>
                                            @endforelse
                                        </div>

                                        <footer class="cd-drawer-foot">
                                            <button type="button" wire:click="addDeclarationInMonth({{ $declarationsMonth }})" class="cd-chip is-on w-full focus:outline-none focus:ring-0"><svg class="h-[15px] w-[15px]" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 5v14M5 12h14"/></svg> Agregar PDF en {{ $openName }}</button>
                                        </footer>
                                    </aside>
                                </div>
                            @endteleport
                        @endif
                    </section>
                    </div>

                    <div class="cd-rise min-w-0" style="--i: 2">
                        <livewire:customer.annual-column :customer-id="$customer->id" :year="$selectedYear" :current-month="$selectedMonth" :key="'annual-column-'.$customer->id.'-'.$selectedYear" />
                    </div>
                    </div>
                @endif
            </main>
        </div>
    </div>


    {{-- Contadores del cliente: formulario como los del Organigrama. Lista exacta (3 personas completas) con casillas: lo marcado
         es lo que atiende al cliente; se marca para asignar y se desmarca para quitar, y todo se guarda junto. --}}
    @if ($assignOpen && $customer)
        @php
            $candidates = $this->assignCandidates();
        @endphp
        <div class="cd-assign-overlay fixed inset-0 z-[200001] flex items-center justify-center p-[20px] backdrop-blur-sm" style="background: rgba(0, 0, 0, .45);"
            x-data x-on:keydown.escape.window="$wire.closeAssign()" x-on:click.self="$wire.closeAssign()" role="dialog" aria-modal="true" aria-labelledby="assign-title">
            <form wire:submit="saveAssign" data-panel data-customer-detail class="app-zoom-overlay cd-assign">
                <header class="cd-assign-head">
                    <div class="min-w-0">
                        <h2 id="assign-title" class="cd-assign-title">Contadores del cliente</h2>
                        <p class="cd-assign-sub">Marca a quienes atienden a {{ $customer->name }}.</p>
                    </div>
                    <button type="button" wire:click="closeAssign" class="cd-assign-x focus:outline-none focus:ring-0" aria-label="Cerrar">&times;</button>
                </header>

                <div class="cd-assign-body">
                    <input type="search" wire:model.live.debounce.200ms="assignSearch" placeholder="Buscar por nombre o correo" aria-label="Buscar contador" autocomplete="off" class="cd-assign-input focus:outline-none focus:ring-0">
                    <p class="cd-assign-help">{{ count($assignSelected) }} {{ count($assignSelected) === 1 ? 'seleccionado' : 'seleccionados' }}. Debe quedar al menos uno.</p>

                    <div x-data="backupOverlayScroll()" data-scroll-on-hover x-effect="$nextTick(() => update())" class="cd-pick-box relative overflow-hidden">
                        <div x-ref="scroller" @scroll="update()" @mouseenter="update()" class="cd-pick-list panel-scroll" role="group" aria-label="Contadores y coordinadores">
                            @forelse ($candidates as $candidate)
                                <label wire:key="assign-{{ $candidate->id }}" class="cd-pick-row">
                                    <input type="checkbox" value="{{ $candidate->id }}" wire:model="assignSelected" class="cd-pick-check focus:outline-none focus:ring-0">
                                    <span class="cd-pick-text" title="{{ trim($candidate->name.' '.$candidate->last_name) }} — {{ mb_strtolower((string) $candidate->email) }}">
                                        <span class="cd-pick-name">{{ trim($candidate->name.' '.$candidate->last_name) }}</span>
                                        <span class="cd-pick-mail">{{ mb_strtolower((string) $candidate->email) }}</span>
                                    </span>
                                </label>
                            @empty
                                <p class="cd-pick-empty">No hay nadie con ese nombre o correo.</p>
                            @endforelse
                        </div>
                        <span x-show="visible" x-cloak class="panel-scroll-thumb" style="right: 0;" :style="`height:${height}px; transform:translateY(${top}px)`" aria-hidden="true"></span>
                    </div>
                </div>

                <footer class="cd-assign-foot">
                    <button type="button" wire:click="closeAssign" class="cd-assign-btn focus:outline-none focus:ring-0">Cancelar</button>
                    <button type="submit" wire:loading.attr="disabled" wire:target="saveAssign" class="cd-assign-btn is-primary focus:outline-none focus:ring-0">Guardar cambios</button>
                </footer>
            </form>
        </div>
    @endif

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
            <x-toast-styles />
            <div class="app-toast" role="alert" x-data="{ show: true }" x-show="show"
                x-transition:enter="transition ease-out duration-200"
                x-transition:enter-start="opacity-0 -translate-y-2"
                x-transition:enter-end="opacity-100 translate-y-0"
                x-transition:leave="transition ease-in duration-150"
                x-transition:leave-start="opacity-100"
                x-transition:leave-end="opacity-0"
                @toast-hidden.window="if ($event.detail.message === @js($successMessage)) show = false"
                x-init="setTimeout(() => { show = false; $wire.set('successMessage', null); }, 3000)">
                <span class="app-toast-icon {{ $typeMessage === 'error' ? 'is-error' : ($typeMessage === 'alert' ? 'is-alert' : 'is-ok') }}" aria-hidden="true">
                    @if ($typeMessage === 'success' || ! $typeMessage)
                        <svg class="h-[14px] w-[14px]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12.5l4.5 4.5L19 7.5" /></svg>
                    @else
                        <svg class="h-[14px] w-[14px]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.6" stroke-linecap="round"><path d="M12 7v6M12 17h.01" /></svg>
                    @endif
                </span>
                <span>{{ $successMessage }}</span>
            </div>
        @endif
    @endunless

</div>
