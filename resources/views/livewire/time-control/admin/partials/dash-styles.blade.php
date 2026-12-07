{{-- Estilos compartidos por Reloj Checador y Cronómetro (administración). Van acotados a [data-attendance-admin] --}}
    <style>
        /* Desplazamiento fino con el color de acento del panel */
        .attendance-scrollbar,
        .attendance-results-body-scroll {
            scrollbar-width: thin;
            scrollbar-color: var(--panel-accent) transparent;
            overscroll-behavior: contain;
        }
        .attendance-scrollbar::-webkit-scrollbar,
        .attendance-results-body-scroll::-webkit-scrollbar { width: 6px; height: 6px; }
        .attendance-scrollbar::-webkit-scrollbar-track,
        .attendance-results-body-scroll::-webkit-scrollbar-track { background: transparent; }
        .attendance-scrollbar::-webkit-scrollbar-thumb,
        .attendance-results-body-scroll::-webkit-scrollbar-thumb { background: var(--panel-accent); border-radius: 9999px; }

        /* Tabla de jornadas: columnas fijas con desplazamiento horizontal sincronizado */
        .attendance-results-row {
            display: grid;
            width: 1740px;
            grid-template-columns: 130px 150px 340px 190px 160px 150px 130px 130px 160px 200px;
        }
        .attendance-results-cell {
            position: relative;
            display: flex;
            align-items: center;
            justify-content: center;
            min-width: 0;
            padding: 0 15px;
            text-align: center;
            font-size: 17px;
            line-height: 1.3;
        }
        .attendance-table-head .attendance-results-cell { font-size: 16px; }
        .attendance-results-cell:not(:last-child)::after {
            content: '';
            position: absolute;
            right: 0;
            top: 50%;
            width: 1px;
            height: 20px;
            background: var(--panel-border);
            transform: translateY(-50%);
        }
        .attendance-row:hover { background-color: var(--panel-subtle); }
        .attendance-row-modified,
        .attendance-row-modified:hover {
            background-color: color-mix(in srgb, var(--panel-accent) 8%, transparent);
            box-shadow: inset 4px 0 0 var(--panel-accent);
        }
        .attendance-row-review,
        .attendance-row-review:hover {
            background-color: var(--panel-danger-soft);
            box-shadow: inset 4px 0 0 var(--panel-danger);
        }
        .attendance-pill {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            border: 1px solid color-mix(in srgb, currentColor 45%, transparent);
            border-radius: 9999px;
            padding: 3px 12px;
            white-space: nowrap;
        }
        /* Casillas: la palomita la dibuja el icono de cada tarjeta; el plugin de formularios no debe rellenar el cuadro */
        [data-attendance-admin] input[type="checkbox"].panel-field:checked {
            background-color: var(--panel-surface);
            background-image: none;
            border-color: var(--panel-border);
        }
        #attendance-edit-modal input[type="number"] { appearance: textfield; -moz-appearance: textfield; }
        #attendance-edit-modal input[type="number"]::-webkit-inner-spin-button,
        #attendance-edit-modal input[type="number"]::-webkit-outer-spin-button { margin: 0; -webkit-appearance: none; }

        /* Respuesta al pasar el cursor y al seleccionar */
        [data-panel] button.panel-field { cursor: pointer; transition: background-color 150ms ease; }
        [data-panel] button.panel-field:hover { background-color: var(--panel-hover); }
        .attendance-pick { transition: background-color 150ms ease; }
        .attendance-pick:hover { background-color: var(--panel-hover); }
        .attendance-pick:has(input:checked) { background-color: color-mix(in srgb, var(--panel-accent) 8%, transparent); }
        .attendance-pick:has(input:checked):hover { background-color: color-mix(in srgb, var(--panel-accent) 14%, transparent); }

        /* Botón principal: en tema oscuro usa el azul de marca en lugar de blanco */
        html.module-dark-theme [data-panel] .panel-button { background-color: #1A3A6B; color: #ffffff; }
        html.module-dark-theme [data-panel] .panel-button:hover { background-color: #234b88; }
        [data-panel] .panel-button:disabled { cursor: not-allowed; opacity: .6; }

        /* Celular y tablet: cada jornada se muestra como una tarjeta, sin desplazamiento horizontal */
        @media (max-width: 1023px) {
            .attendance-table-head,
            .attendance-table-hscroll { display: none !important; }
            .attendance-table-body { height: auto !important; overflow: visible !important; }
            .attendance-table-inner { width: auto !important; min-height: 0 !important; }
            .attendance-table-empty { height: auto !important; padding-top: 30px; padding-bottom: 30px; }
            .attendance-results-row {
                width: auto;
                height: auto !important;
                grid-template-columns: repeat(2, minmax(0, 1fr));
                gap: 15px 20px;
                padding: 20px;
            }
            .attendance-results-cell { flex-direction: column; align-items: flex-start; justify-content: flex-start; padding: 0; text-align: left; }
            .attendance-results-cell::after { display: none; }
            .attendance-results-cell:empty { display: none; }
            .attendance-results-cell[data-label]::before { content: attr(data-label); display: block; margin-bottom: 5px; color: var(--panel-muted); }
            .attendance-results-row > :nth-child(1) { order: 10; grid-column: 1 / -1; }
            .attendance-results-row > :nth-child(1)::before { display: none !important; }
            .attendance-results-row > :nth-child(2) { order: 1; }
            .attendance-results-row > :nth-child(10) { order: 2; }
            .attendance-results-row > :nth-child(3) { order: 3; grid-column: 1 / -1; }
            .attendance-results-row > :nth-child(4) { order: 4; }
            .attendance-results-row > :nth-child(5) { order: 5; }
            .attendance-results-row > :nth-child(6) { order: 6; }
            .attendance-results-row > :nth-child(7) { order: 7; }
            .attendance-results-row > :nth-child(8) { order: 8; }
            .attendance-results-row > :nth-child(9) { order: 9; }
            .attendance-cell-marks > div { flex-wrap: wrap !important; justify-content: flex-start !important; gap: 5px 10px !important; }
            .attendance-table-total .attendance-cell-total-title { grid-column: 1 / -1; }
            .attendance-results-cell .panel-icon-button { height: 40px; width: 40px; }
        }
        @media (max-width: 639px) {
            .attendance-pick label { gap: 10px; padding-left: 15px; padding-right: 0; }
            .attendance-pick .truncate,
            [data-attendance-admin] .panel-header .truncate { overflow: visible; text-overflow: clip; white-space: normal; }
        }
        /* Mismo formato que Cronómetro, Chat de soporte y Gestión de Respaldos: botones con 20px de relleno, iconos de 15px
           y verde para lo principal. */
        [data-attendance-admin] { --attn-green: #15803d; }
        html.module-dark-theme [data-attendance-admin] { --attn-green: #4ade80; }
        [data-attendance-admin] .admin-attn-btn { display: inline-flex; align-items: center; justify-content: center; gap: 10px; padding: 20px; border: 1px solid var(--panel-border); border-radius: 12px; background: var(--panel-surface); color: var(--panel-text); line-height: 1; white-space: nowrap; transition: background-color 150ms ease, border-color 150ms ease, color 150ms ease; }
        [data-attendance-admin] .admin-attn-btn:hover { background: var(--panel-subtle); }
        [data-attendance-admin] .admin-attn-btn[aria-selected="true"] { border-color: var(--attn-green); background: color-mix(in srgb, var(--attn-green) 12%, var(--panel-surface)); color: var(--attn-green); }
        [data-attendance-admin] .admin-attn-btn-danger { color: var(--panel-danger); }
        [data-attendance-admin] .admin-attn-btn:focus { outline: none; box-shadow: none; }
        [data-attendance-admin] .panel-button:not(.admin-attn-btn) { border: 1px solid var(--attn-green); background: color-mix(in srgb, var(--attn-green) 12%, var(--panel-surface)); color: var(--attn-green); }
        [data-attendance-admin] .panel-button:not(.admin-attn-btn):hover:not(:disabled) { background: color-mix(in srgb, var(--attn-green) 20%, var(--panel-surface)); }
        /* La tarjeta «Preparar informe» mide lo que queda de pantalla (sin hueco abajo); el enlace de la guía en verde */
        [data-attendance-admin] .attn-link { color: var(--attn-green); transition: opacity 150ms ease; }
        [data-attendance-admin] .attn-link:hover { opacity: .75; }
        @media (min-width: 1024px) { [data-attendance-admin] .attn-prepare-card { min-height: 600px; } }

        /* ===== Diseño de Inicio / Organigrama / Panel General ===== */
        [data-attendance-admin] { zoom: calc(1 / var(--app-zoom, 1)); --panel-border: #a1a1aa; --panel-hover: #f1f1f4; --dash-green: #15803d; --dash-muted: #6b6b6b; --dash-soft: color-mix(in srgb, var(--panel-accent) 6%, var(--panel-surface)); color: var(--panel-text); }
        html.module-dark-theme [data-attendance-admin] { --panel-page: #09090b; --panel-surface: #09090b; --panel-header: #0f0f12; --panel-subtle: #0c0c0f; --panel-hover: #131316; --panel-border: #52525b; --panel-text: #ffffff; --dash-green: #4ade80; --dash-muted: #949494; --dash-soft: #111116; background-color: var(--panel-page); }
        [data-attendance-admin] :is(h1, h2, h3, p, .dash-t) { margin: 0; text-box: trim-both cap alphabetic; }
        [data-attendance-admin] .dash-title { font-size: 30px; font-weight: 600; line-height: calc(.7em + 20px); letter-spacing: -.02em; }
        [data-attendance-admin] .dash-sub { margin-top: 20px; font-size: 15px; line-height: calc(.7em + 20px); color: var(--dash-muted); }
        [data-attendance-admin] .dash-h2 { font-size: 18px; font-weight: 600; line-height: calc(.7em + 20px); letter-spacing: -.01em; }
        [data-attendance-admin] .dash-muted { font-size: 15px; line-height: calc(.7em + 20px); color: var(--dash-muted); }
        [data-attendance-admin] p.dash-muted { margin-top: 20px; }
        [data-attendance-admin] .dash-head { display: grid; grid-template-columns: minmax(0, 1fr) auto; align-items: end; column-gap: 20px; margin-bottom: 20px; }
        [data-attendance-admin] .dash-head > .dash-meta { margin-top: -50px; }
        @media (max-width: 767px) { [data-attendance-admin] .dash-head { display: flex; flex-direction: column; align-items: flex-start; gap: 20px; } [data-attendance-admin] .dash-head > .dash-meta { margin-top: 0; } }
        [data-attendance-admin] .dash-hero { display: flex; flex-wrap: wrap; align-items: flex-end; justify-content: space-between; gap: 20px; }
        [data-attendance-admin] .dash-meta { display: flex; flex-wrap: wrap; align-items: center; gap: 15px; }
        [data-attendance-admin] .dash-chip { display: inline-flex; align-items: center; justify-content: center; gap: 15px; min-height: 50px; padding: 0 20px; border: 1px solid var(--panel-border); border-radius: 18px; background: var(--panel-surface); font-size: 15px; line-height: 1; color: var(--panel-text); white-space: nowrap; transition: border-color 150ms ease, background-color 150ms ease; }
        [data-attendance-admin] button.dash-chip:hover:not(:disabled):not(.is-on) { background: var(--panel-hover); }
        [data-attendance-admin] .dash-chip.is-on { border-color: var(--panel-text); background: var(--panel-text); color: var(--panel-surface); }
        [data-attendance-admin] .dash-chip:disabled { opacity: .4; cursor: default; }
        [data-attendance-admin] .dash-link { color: var(--dash-green); font-weight: 500; }
        [data-attendance-admin] .dash-card { border: 1px solid var(--panel-border); border-radius: 18px; background: var(--panel-surface); padding: 20px; transition: background-color 150ms ease; }
        [data-attendance-admin] .dash-card.is-link { cursor: pointer; }
        [data-attendance-admin] .dash-card.is-link:hover:not(:disabled) { background: var(--panel-hover); }
        [data-attendance-admin] .dash-card-title { display: block; font-size: 15px; font-weight: 600; line-height: calc(.7em + 20px); }
        [data-attendance-admin] .dash-card-text { display: block; margin-top: 20px; font-size: 15px; line-height: calc(.7em + 20px); color: var(--dash-muted); }
        [data-attendance-admin] .dash-label { font-size: 15px; line-height: 15px; color: var(--dash-muted); }
        [data-attendance-admin] .truncate { overflow: clip; overflow-clip-margin: 10px; }
        [data-attendance-admin] .dash-avatar { display: grid; height: 50px; width: 50px; flex-shrink: 0; place-items: center; overflow: hidden; border: 1px solid var(--panel-border); border-radius: 9999px; background: var(--dash-soft); font-size: 15px; font-weight: 600; }
        [data-attendance-admin] .dash-icon-btn { display: grid; height: 36px; width: 36px; place-items: center; border-radius: 12px; color: var(--dash-muted); transition: color 150ms ease, background-color 150ms ease; }
        [data-attendance-admin] .dash-icon-btn:hover { color: var(--panel-text); background: var(--panel-hover); }
        /* Campos de 50px con esquinas de 18px; al pasar el puntero solo cambia el fondo, sin contorno negro */
        [data-attendance-admin] .dash-field { min-height: 50px; border: 1px solid var(--panel-border) !important; border-radius: 18px !important; background: var(--panel-surface) !important; color: var(--panel-text); box-shadow: none !important; transition: border-color 150ms ease; }
        [data-attendance-admin] .dash-field:hover { background: var(--panel-hover) !important; }
        [data-attendance-admin] .dash-field:focus { outline: none !important; box-shadow: none !important; }
        [data-attendance-admin] .dash-field::placeholder { color: var(--dash-muted); }
        /* Botón principal en negro (blanco en oscuro), 50px y esquinas de 18px, como «Guardar» del organigrama */
        [data-attendance-admin] .dash-primary { display: inline-flex; min-height: 50px; width: 100%; align-items: center; justify-content: center; gap: 15px; padding: 0 20px; border: 1px solid var(--panel-text); border-radius: 18px; background: var(--panel-text); color: var(--panel-surface); font-size: 15px; line-height: 1; transition: opacity 150ms ease; }
        [data-attendance-admin] .dash-primary:hover:not(:disabled) { opacity: .85; }
        [data-attendance-admin] .dash-primary:disabled { opacity: .5; cursor: wait; }
        /* Calendario flotante como las listas de Inicio */
        [data-attendance-admin] .dash-popover { border: 1px solid var(--panel-border); border-radius: 18px; background: var(--panel-surface); box-shadow: 0 0 30px rgba(15, 23, 42, .12); }
        [data-attendance-admin] .dash-day { border-color: transparent; transition: background-color 150ms ease; }
        [data-attendance-admin] .dash-day:hover { background: var(--panel-hover); }
        [data-attendance-admin] .dash-day.is-today { border-color: var(--panel-border); }
        [data-attendance-admin] .dash-day.is-out { color: var(--dash-muted); opacity: .6; }
        [data-attendance-admin] .dash-day.is-on { border-color: var(--panel-text); background: var(--panel-text); color: var(--panel-surface); }
        /* Casillas negras con esquinas redondeadas, como en el organigrama */
        [data-attendance-admin] .dash-check { display: inline-grid; height: 16px; width: 16px; flex-shrink: 0; place-items: center; border: 1.5px solid var(--panel-text); border-radius: 5px; background: var(--panel-surface); color: var(--panel-surface); }
        [data-attendance-admin] .dash-check.is-on { background: var(--panel-text); }
        [data-attendance-admin] input.dash-check-input { border: 1.5px solid var(--panel-text) !important; border-radius: 5px !important; background: var(--panel-surface) !important; }
        [data-attendance-admin] input.dash-check-input:checked { background: var(--panel-text) !important; }
        /* Tarjetas de personas: al pasar el puntero solo el fondo gris claro; la marcada se distingue por su casilla y el fondo, sin contorno negro */
        [data-attendance-admin] .attendance-pick { transition: background-color 150ms ease, border-color 150ms ease; }
        [data-attendance-admin] .attendance-pick:hover { background: var(--panel-hover); }
        [data-attendance-admin] .attendance-pick:has(input:checked) { background: var(--panel-surface); }
        [data-attendance-admin] .attendance-pick:has(input:checked):hover { background: var(--panel-hover); }
        /* Lista de personas del informe y renglones del historial como «En línea ahora» de Inicio */
        [data-attendance-admin] .dash-feed { overflow: hidden; border: 1px solid var(--panel-border); border-radius: 18px; background: var(--panel-surface); }
        [data-attendance-admin] .dash-feed-row { display: flex; align-items: center; gap: 20px; padding: 20px; transition: background-color 150ms ease; }
        [data-attendance-admin] .dash-feed-row:hover, [data-attendance-admin] .dash-feed-row.is-on { background: var(--panel-hover); }
        [data-attendance-admin] .dash-history-row + .dash-history-row { border-top: 1px solid var(--panel-border); }
        /* Tabla: encabezado en blanco con letra seminegrita, renglones con línea fina y fondo gris claro al pasar el puntero */
        [data-attendance-admin] .attendance-results-cell { font-size: 15px; }
        [data-attendance-admin] .attendance-table-head .attendance-results-cell { font-size: 15px; }
        [data-attendance-admin] .attendance-row:hover { background-color: var(--panel-hover); }
        [data-attendance-admin] .attendance-row-modified, [data-attendance-admin] .attendance-row-modified:hover { background-color: color-mix(in srgb, #1A3A6B 7%, transparent); box-shadow: inset 4px 0 0 #1A3A6B; }
        [data-attendance-admin] .attendance-row-review, [data-attendance-admin] .attendance-row-review:hover { background-color: color-mix(in srgb, #dc2626 7%, transparent); box-shadow: inset 4px 0 0 #dc2626; }
        [data-attendance-admin] .attendance-pill { gap: 10px; min-height: 36px; padding: 0 15px; border: 1px solid var(--panel-border); border-radius: 18px; background: var(--panel-surface); color: var(--panel-text); }
        [data-attendance-admin] .attendance-pill::before { content: ''; height: 8px; width: 8px; border-radius: 9999px; background: currentColor; }
        [data-attendance-admin] .attendance-pill.is-ok::before { background: #15803d; }
        [data-attendance-admin] .attendance-pill.is-review::before { background: #dc2626; }
        [data-attendance-admin] .attendance-pill.is-fixed::before { background: #1A3A6B; }
        /* Barras de desplazamiento finas en negro (blanco en oscuro), como en Panel General */
        [data-attendance-admin] :is(.attendance-scrollbar, .attendance-results-body-scroll) { scrollbar-color: var(--panel-text) transparent; }
        [data-attendance-admin] :is(.attendance-scrollbar, .attendance-results-body-scroll)::-webkit-scrollbar-thumb { background: var(--panel-text); }
        /* Generar informe: lista de personas como «En línea ahora» (foto de 50px, nombre e ID, casilla a la derecha) */
        [data-attendance-admin] .dash-feed-avatar { height: 50px; width: 50px; flex: none; border-radius: 9999px; object-fit: cover; }
        [data-attendance-admin] .attn-area-row { display: flex; align-items: center; gap: 20px; padding: 20px; border-bottom: 1px solid var(--panel-border); }
        [data-attendance-admin] .attendance-pick:has(input:checked) { background: var(--panel-hover); }
        /* El lápiz para cambiar el ID solo aparece al pasar el puntero por la persona */
        [data-attendance-admin] .dash-head.dash-head-wrap { display: flex; flex-wrap: wrap; align-items: flex-end; justify-content: space-between; gap: 20px; }
        [data-attendance-admin] .dash-head.dash-head-wrap > .dash-meta { margin-top: 0; }
        @media (min-width: 768px) { [data-attendance-admin] .dash-head-wrap p.dash-muted { white-space: nowrap; } }
        [data-attendance-admin] .dash-head.dash-head-stack { display: flex; flex-direction: column; align-items: flex-start; gap: 20px; }
        [data-attendance-admin] .dash-head.dash-head-stack > .dash-meta { margin-top: 0; }
        /* Resumen del costado: tres renglones con la etiqueta en gris y el valor a la derecha, separados por líneas finas */
        [data-attendance-admin] .attn-summary { border-top: 1px solid var(--panel-border); }
        [data-attendance-admin] .attn-summary-row { display: flex; align-items: center; justify-content: space-between; gap: 20px; padding: 20px 0; border-bottom: 1px solid var(--panel-border); font-size: 15px; line-height: 15px; }
        [data-attendance-admin] .attn-summary-row > span { color: var(--dash-muted); }
        [data-attendance-admin] .attn-summary-row > strong { font-weight: 600; text-align: right; }
        /* Filtro dentro del buscador (como el del organigrama): botón de 40px y menú con «Mostrar» y «Seleccionar» */
        [data-attendance-admin] .attn-filter-btn { position: absolute; right: 5px; top: 5px; display: grid; height: 37px; width: 37px; place-items: center; border-radius: 14px; color: var(--panel-text); transition: background-color 150ms ease; }
        [data-attendance-admin] .attn-filter-btn:hover, [data-attendance-admin] .attn-filter-btn.is-active { background: var(--panel-hover); }
        [data-attendance-admin] .attn-filter-menu { position: absolute; right: 0; top: calc(100% + 10px); z-index: 30; width: 240px; overflow: hidden; padding: 5px 0; border: 1px solid var(--panel-border); border-radius: 18px; background: var(--panel-surface); box-shadow: 0 0 30px rgba(15, 23, 42, .12); }
        /* Mismo paso en todo el menú: 30px entre un texto y el siguiente y 20px contra los bordes de arriba y abajo */
        [data-attendance-admin] .attn-filter-label { display: block; padding: 15px 20px; font-size: 13px; line-height: 15px; color: var(--dash-muted); }
        [data-attendance-admin] .attn-filter-option { display: flex; width: 100%; align-items: center; justify-content: space-between; gap: 20px; padding: 15px 20px; text-align: left; font-size: 15px; line-height: 15px; transition: background-color 150ms ease; }
        [data-attendance-admin] .attn-filter-option:hover, [data-attendance-admin] .attn-filter-option[aria-selected="true"] { background: var(--panel-hover); }
        /* El nombre va en un solo renglón y, si no cabe, termina en «…» (así todos los recuadros miden lo mismo); la foto mide 40px */
        [data-attendance-admin] .attn-person-name { overflow: clip; overflow-clip-margin: 6px; text-overflow: ellipsis; white-space: nowrap; } /* el recorte deja 6px de margen para que no se corten acentos ni la parte baja de las letras */
        [data-attendance-admin] .attn-person-avatar { height: 40px; width: 40px; }
        /* El lápiz para cambiar el ID va pegado al ID (pequeño) y no le quita ancho al nombre */
        [data-attendance-admin] .attn-person-id { text-box: trim-both cap alphabetic; }
        /* El check tiene su propia zona (36px) para marcar sin abrir la ventana; el resto del recuadro abre la configuración del checador */
        [data-attendance-admin] .attendance-pick .attn-pick-check { height: 36px; width: 36px; margin: -10px -10px -10px 0; }
        [data-attendance-admin] .attendance-pick:focus { outline: none; }
        [data-attendance-admin] .attendance-pick:focus-visible { background: var(--panel-hover); }
        /* Personas de cada área: tantas columnas como quepan sin apretar el nombre (cada recuadro, mínimo 230px) */
        [data-attendance-admin] .attn-pair-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(230px, 100%), 1fr)); }
        /* Cada persona en su propio recuadro (borde gris, 18px) con 20px entre ellos; la foto con borde */
        [data-attendance-admin] .attn-pair-grid { gap: 20px; padding: 20px; }
        [data-attendance-admin] .attn-pair-grid > .attendance-pick { min-width: 0; border: 1px solid var(--panel-border); border-radius: 18px; }
        [data-attendance-admin] .attn-person-avatar { border: 1px solid var(--panel-border); }
        /* Atajos de periodo: etiquetas pequeñas (40px) */
        [data-attendance-admin] .attn-preset { display: inline-flex; min-height: 40px; align-items: center; justify-content: center; padding: 0 10px; white-space: nowrap; border: 1px solid var(--panel-border); border-radius: 14px; background: var(--panel-surface); font-size: 15px; line-height: 1; transition: border-color 150ms ease; }
        [data-attendance-admin] .attn-preset:hover { background: var(--panel-hover); }
        /* Lista de marcadas en el costado */
        [data-attendance-admin] .attn-selected-row { display: flex; align-items: center; gap: 15px; font-size: 15px; line-height: 18px; }
        /* Cuadros del resumen: etiqueta gris arriba y el valor grande sin negritas; entran subiendo en cascada como en Panel General */
        [data-attendance-admin] .attn-tile { animation: dash-rise 450ms cubic-bezier(.16, 1, .3, 1) both; animation-delay: calc(var(--d, 0) * 1ms); }
        [data-attendance-admin] .dash-card.attn-tile { display: flex; min-width: 0; flex-direction: column; gap: 20px; }
        [data-attendance-admin] .attn-tile-label { font-size: 15px; line-height: 15px; color: var(--panel-text); }
        [data-attendance-admin] .attn-tile-value { display: block; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; color: var(--dash-muted); font-size: 15px; font-weight: 400; line-height: 15px; font-variant-numeric: tabular-nums; letter-spacing: -.01em; }
        [data-panel][data-attendance-admin] .attn-tile .attn-tile-value > span { display: inline-block; font-size: 15px; line-height: 15px; }
        [data-panel][data-attendance-admin] .attn-tile .attn-tile-value > span.attn-tile-of { margin-left: 5px; font-size: 15px; line-height: 15px; color: inherit; }
        [data-attendance-admin] .dash-feed .attn-selected-row { gap: 15px; padding: 15px 20px; font-size: 15px; line-height: 18px; }
        @keyframes dash-rise { from { opacity: 0; translate: 0 16px; } to { opacity: 1; translate: 0 0; } }
        @media (prefers-reduced-motion: reduce) { [data-attendance-admin] .attn-tile { animation: none; } }
        /* Calendario de la app dentro del reloj checador: el campo con el formato de los demás (50px, borde gris, 18px) */
        [data-attendance-admin] .app-date-trigger { font-size: 15px; line-height: 15px; color: var(--panel-text); transition: border-color 150ms ease; }
        [data-attendance-admin] .app-date-trigger:hover { background: var(--panel-hover); }
        /* Mismo formato que los campos del organigrama: 15px arriba y abajo del texto de 15px, 20px a los lados y 47px de alto
           (relleno real, se ve en el inspector). Aplica a campos, calendarios, atajos, etiquetas y botones de esta pantalla. */
        [data-panel][data-attendance-admin] :is(.dash-field, .app-date-trigger, .attn-preset, .dash-chip, .dash-primary) { box-sizing: border-box !important; height: 47px !important; min-height: 47px !important; padding-top: 15px !important; padding-bottom: 15px !important; font-size: 15px !important; line-height: 15px !important; }
        [data-panel][data-attendance-admin] :is(.app-date-trigger, .attn-preset, .dash-chip, .dash-primary) { padding-left: 20px !important; padding-right: 20px !important; }
        [data-panel][data-attendance-admin] .attn-preset { border-radius: 18px; }
        [data-panel][data-attendance-admin] input.dash-field { padding-left: 50px !important; }
        /* Atajos de periodo como cuadros (2 × 2): ícono, nombre y qué fechas toma; al pasar el puntero el fondo gris claro y el elegido en un gris más marcado (sin borde negro) */
        [data-attendance-admin] .attn-range { display: flex; min-width: 0; flex-direction: column; align-items: flex-start; justify-content: flex-start; gap: 20px; padding: 20px; border: 1px solid var(--panel-border); border-radius: 18px; background: var(--panel-surface); color: var(--panel-text); text-align: left; transition: background-color 150ms ease, border-color 150ms ease; }
        [data-attendance-admin] .attn-range > svg { margin-bottom: auto; color: var(--dash-muted); transition: color 150ms ease; }
        [data-attendance-admin] .attn-range:hover { background: var(--panel-hover); }
        [data-attendance-admin] .attn-range.is-on, [data-attendance-admin] .attn-range.is-on:hover { background: #e4e4e7; }
        html.module-dark-theme [data-attendance-admin] .attn-range.is-on, html.module-dark-theme [data-attendance-admin] .attn-range.is-on:hover { background: #27272a; }
        [data-attendance-admin] .attn-range.is-on::before { display: none; }
        [data-attendance-admin] .attn-range.is-on > svg { color: var(--panel-text); }
        [data-panel][data-attendance-admin] .attn-range .attn-range-title { font-size: 15px; line-height: 15px; }
        [data-panel][data-attendance-admin] .attn-range .attn-range-note { font-size: 15px; line-height: 15px; color: var(--dash-muted); }
        /* Animaciones que se repiten (suaves) para que el costado no se vea estático */
        [data-attendance-admin] .attn-range { position: relative; }
        /* Cuadros del resumen: el fondo gris claro pasa de uno al siguiente (1.5 s cada uno) y vuelve a empezar */
        [data-attendance-admin] .dash-card.attn-vcard { display: flex; min-width: 0; flex-direction: column; gap: 20px; }
        [data-attendance-admin] .attn-turn { position: relative; isolation: isolate; }
        [data-attendance-admin] .attn-turn::before { content: ''; position: absolute; inset: 0; z-index: -1; border-radius: inherit; background: var(--panel-hover); opacity: 0; pointer-events: none; animation: attn-turn 12s ease-in-out infinite; animation-delay: calc(var(--i, 0) * 1.5s); }
        @keyframes attn-turn { 0%, 100% { opacity: 0; } 3%, 10% { opacity: 1; } 12.5% { opacity: 0; } }
        @media (prefers-reduced-motion: reduce) { [data-attendance-admin] .attn-turn::before { animation: none; } }
        /* «Ver resultados» con el formato de Panel General: tabla sin negritas ni líneas divisorias, personas en recuadros con foto y descargas al costado */
        [data-attendance-admin] .attendance-results-cell { font-weight: 400; }
        [data-attendance-admin] .attendance-results-cell::after { display: none; }
        [data-attendance-admin] .attendance-table-head .attendance-results-cell { color: var(--dash-muted); }
        [data-attendance-admin] .attendance-row:hover { background: var(--panel-hover); }
        [data-attendance-admin] .attendance-row-modified, [data-attendance-admin] .attendance-row-modified:hover,
        [data-attendance-admin] .attendance-row-review, [data-attendance-admin] .attendance-row-review:hover { box-shadow: none; }
        [data-attendance-admin] .attn-result-person { display: flex; min-width: 0; flex-shrink: 0; align-items: center; gap: 20px; padding: 20px; border: 1px solid var(--panel-border); border-radius: 18px; background: var(--panel-surface); transition: background-color 150ms ease, border-color 150ms ease; }
        [data-attendance-admin] .attn-result-person:hover { background: var(--panel-hover); }
        [data-attendance-admin] .attn-result-person.is-on { border-color: var(--panel-text); }
        [data-attendance-admin] .attn-download { display: flex; flex-direction: column; align-items: stretch; text-align: left; transition: background-color 150ms ease; animation: attn-download-rise 450ms cubic-bezier(.16, 1, .3, 1) backwards; animation-delay: calc(var(--d, 0) * 1ms); }
        /* Colores de las tarjetas de Inicio: contorno gris más marcado, fondo gris al pasar el puntero y la acción en verde */
        [data-attendance-admin] .attn-download { border-color: #a1a1aa; --attn-download-green: #15803d; }
        html.module-dark-theme [data-attendance-admin] .attn-download { border-color: #52525b; --attn-download-green: #4ade80; }
        [data-attendance-admin] .attn-download-text { flex: 1 1 auto; }
        [data-attendance-admin] .attn-download-foot { display: inline-flex; align-items: center; gap: 10px; margin-top: 20px; align-self: flex-end; font-size: 15px; font-weight: 500; line-height: 15px; color: var(--attn-download-green); }
        [data-attendance-admin] .attn-download-foot > span { font-weight: inherit; text-box: trim-both cap alphabetic; }
        [data-attendance-admin] .attn-download:disabled .attn-download-foot { color: var(--dash-muted); }
        [data-attendance-admin] .attn-download:enabled:hover { background: #f1f1f4; }
        html.module-dark-theme [data-attendance-admin] .attn-download:enabled:hover { background: #131316; }
        [data-attendance-admin] .attn-download:focus-visible { border-color: var(--panel-text); }
        [data-attendance-admin] .attn-download:disabled { cursor: not-allowed; opacity: .5; }
        [data-attendance-admin] .attn-download-visual { flex: 1 0 auto; height: 185px; margin-bottom: 20px; }
        /* Las tres animaciones miran hacia la derecha: la del reporte general viene al revés y se refleja */
        [data-attendance-admin] .attn-download-visual.is-mirrored video { transform: scaleX(-1); }
        @keyframes attn-download-rise { from { translate: 0 16px; opacity: 0; } }
        @media (prefers-reduced-motion: reduce) { [data-attendance-admin] .attn-download { animation: none; } }
        /* Tabla de jornadas (estructura de la de becarios, formato de Panel General): crece con las jornadas, sin scroll vertical */
        [data-attendance-admin] .attn-results-card { overflow: hidden; }
        [data-attendance-admin] .attn-results-table { width: 100%; min-width: 960px; table-layout: fixed; border-collapse: separate; border-spacing: 0; font-size: 15px; line-height: 15px; }
        [data-attendance-admin] .attn-results-table :is(th, td) { padding: 20px 10px; font-weight: 400; text-align: center; vertical-align: middle; white-space: nowrap; }
        [data-attendance-admin] .attn-results-table :is(th, td):first-child { padding-left: 20px; }
        [data-attendance-admin] .attn-results-table :is(th, td):last-child { padding-right: 20px; }
        [data-attendance-admin] .attn-results-table thead th { color: var(--dash-muted); white-space: nowrap; }
        [data-attendance-admin] .attn-results-table tbody tr { transition: background-color 150ms ease; }
        [data-attendance-admin] .attn-results-table tbody tr.attendance-row:hover { background: var(--panel-hover); }
        [data-attendance-admin] .attn-results-table tfoot td { white-space: nowrap; }
        [data-attendance-admin] .attn-results-table .attn-results-empty { padding: 50px 20px; color: var(--dash-muted); }
        /* Acciones una encima de otra (no ocupan ancho) */
        [data-attendance-admin] .attn-row-actions { display: flex; flex-direction: column; align-items: center; gap: 5px; }
        /* Marcas una debajo de otra (máximo 4); si hay más, «…» y un globo con todas al pasar el puntero */
        [data-attendance-admin] .attn-mark-list { display: inline-flex; flex-direction: column; align-items: center; gap: 10px; font-variant-numeric: tabular-nums; outline: none; }
        [data-attendance-admin] .attn-mark-more { line-height: 10px; color: var(--dash-muted); }
        .attn-marks-balloon { position: fixed; z-index: 200001; display: flex; flex-direction: column; gap: 20px; padding: 20px; border: 1px solid #a1a1aa; border-radius: 18px; background: var(--panel-surface, #fff); color: var(--panel-text, #000); font-family: Poppins, ui-sans-serif, system-ui, sans-serif; font-size: 15px; line-height: 15px; box-shadow: 0 0 30px rgba(15, 23, 42, .12); }
        html.module-dark-theme .attn-marks-balloon { border-color: #52525b; box-shadow: 0 0 30px rgba(0, 0, 0, .6); }
        .attn-marks-balloon-muted { color: color-mix(in srgb, var(--panel-text, #000) 58%, transparent); }
        .attn-marks-balloon-list { display: flex; flex-direction: column; gap: 20px; }
        /* Solo con muchas marcas la lista se desplaza dentro del globo */
        .attn-marks-balloon-list.is-long { max-height: max(90px, calc(100dvh - 520px)); overflow-y: auto; padding-right: 10px; }
        /* Piquito que apunta a la fila: abajo si el globo sale por encima, arriba si sale por debajo */
        .attn-marks-balloon::after { content: ''; position: absolute; left: calc(var(--tip, 50%) - 8px); width: 14px; height: 14px; border: solid #a1a1aa; background: var(--panel-surface, #fff); transform: rotate(45deg); }
        .attn-marks-balloon.is-up::after { bottom: -8px; border-width: 0 1px 1px 0; }
        .attn-marks-balloon.is-down::after { top: -8px; border-width: 1px 0 0 1px; }
        html.module-dark-theme .attn-marks-balloon::after { border-color: #52525b; }
        .attn-marks-balloon-list > span { display: flex; justify-content: space-between; gap: 20px; }
        /* Filas de jornadas: toda la fila abre el panel; las quitadas del informe se ven en gris */
        [data-attendance-admin] .attn-results-table tbody tr.attendance-row { cursor: pointer; }
        [data-attendance-admin] .attn-results-table tbody tr.attendance-row:focus { outline: none; }
        [data-attendance-admin] .attn-results-table tbody tr.attendance-row:focus-visible { background: var(--panel-hover); }
        [data-attendance-admin] .attendance-row-excluded td { color: var(--dash-muted); text-decoration: line-through; }
        /* Panel de la jornada: usa los estilos de la ficha del organigrama; aquí solo lo propio (hora, quitar marca, total) */
        #attendance-edit-modal .attn-suggestion { display: flex; flex-direction: column; gap: 20px; padding: 20px; border: 1px solid var(--panel-border, #a1a1aa); border-radius: 18px; }
        #attendance-edit-modal#attendance-edit-modal .attn-suggestion > * { margin: 0 !important; }
        /* La tabla no retiene la rueda del mouse: con el puntero encima, la página sigue bajando y subiendo */
        [data-attendance-admin] .attn-results-scroll.attendance-scrollbar { overscroll-behavior: auto; }
        [data-attendance-day-panel] .attn-day-muted { color: color-mix(in srgb, var(--panel-text, #000) 58%, transparent); }
        #attendance-edit-modal .attn-time-btn { height: 50px; min-height: 50px; padding: 0 20px !important; border: 1px solid var(--panel-border, #a1a1aa); border-radius: 18px; background: var(--panel-surface, #fff); color: var(--panel-text, #000); font-size: 15px; line-height: 20px; transition: border-color 150ms ease; }
        #attendance-edit-modal .attn-time-btn:hover { border-color: var(--panel-text, #000); }
        #attendance-edit-modal .attn-day-icon { display: grid; height: 50px; width: 50px; flex-shrink: 0; place-items: center; border: 1px solid var(--panel-border, #a1a1aa); border-radius: 18px; background: var(--panel-surface, #fff); color: var(--panel-text, #000); transition: background-color 150ms ease; }
        #attendance-edit-modal .attn-day-icon:hover { background: var(--panel-hover, #f4f4f5); }
        #attendance-edit-modal .attn-day-add { width: auto; }
        #attendance-edit-modal .attn-day-total { display: flex; min-height: 50px; align-items: center; justify-content: space-between; gap: 20px; padding: 15px 20px; border: 1px solid var(--panel-border, #a1a1aa); border-radius: 18px; line-height: 20px; }
        #attendance-edit-modal textarea.attn-day-textarea { height: auto !important; min-height: 110px; padding-top: 15px !important; padding-bottom: 15px !important; }
        /* Panel de la jornada: formato exacto del CRM. Botones y campos con 15px de relleno arriba y abajo y 20px a los lados
           (alto 47px con el borde); los botones de solo ícono son cuadrados con 15px por lado. Los textos se recortan al alto
           de la letra y sus renglones quedan a 20px, así entre un texto y lo que sigue hay 20px aunque ocupe varias líneas. */
        #attendance-edit-modal#attendance-edit-modal :is(input:not([type="checkbox"]):not([type="radio"]), select, .app-date-trigger, .attn-time-btn, .admin-btn, .org-delete-btn, nav[aria-label="Secciones del formulario"] > button) { height: auto !important; min-height: 0 !important; padding: 15px 20px !important; font-size: 15px !important; line-height: 15px !important; }
        /* Los campos de texto del navegador toman el alto de la letra (más de 15px): se fija en 47px para que el relleno sea 15/20 */
        #attendance-edit-modal#attendance-edit-modal :is(input:not([type="checkbox"]):not([type="radio"]), select, .app-date-trigger) { height: 47px !important; }
        #attendance-edit-modal#attendance-edit-modal .app-date-trigger { margin-top: 0 !important; }
        #attendance-edit-modal#attendance-edit-modal .attn-day-warning { color: #b91c1c !important; }
        #attendance-edit-modal#attendance-edit-modal textarea { height: auto !important; min-height: 0 !important; padding: 15px 20px !important; font-size: 15px !important; line-height: 20px !important; }
        #attendance-edit-modal#attendance-edit-modal :is(.attn-day-icon, header button[aria-label="Cerrar"]) { height: 47px !important; width: 47px !important; min-height: 0 !important; min-width: 0 !important; padding: 15px !important; line-height: 15px !important; }
        #attendance-edit-modal#attendance-edit-modal .attn-time-btn > span, #attendance-edit-modal#attendance-edit-modal .app-date-trigger > span { line-height: 15px; }
        #attendance-edit-modal#attendance-edit-modal :is(h1, h2, p, label, .org-help, .org-text20, .attn-day-total > span, li) { line-height: calc(.7em + 20px) !important; text-box: trim-both cap alphabetic; }
        #attendance-edit-modal#attendance-edit-modal header .flex-col { gap: 20px !important; }
        #attendance-edit-modal#attendance-edit-modal section p.org-text20 { margin: 0 !important; }
        /* El área con scroll ya empieza 20px abajo del borde blanco (regla de la ficha): el contenido no lleva otro relleno arriba */
        #attendance-edit-modal#attendance-edit-modal [data-form-scroll] { top: 14px !important; }
        #attendance-edit-modal#attendance-edit-modal [data-form-scroll] > div { padding-top: 6px !important; padding-bottom: 20px !important; }
        #attendance-edit-modal#attendance-edit-modal .org-delete-option { height: 47px !important; padding: 0 20px !important; }
        #attendance-edit-modal#attendance-edit-modal .attn-day-total { min-height: 0; padding: 15px 20px; }
        #attendance-edit-modal#attendance-edit-modal .attn-day-total > span { line-height: 15px !important; text-box: none; }
        /* Orden de los apartados del panel: cada apartado y cada campo son columnas con 20px exactos entre sus partes
           (título, texto, etiqueta, campo, botón y avisos); así nada queda pegado ni con espacio de más. */
        #attendance-edit-modal#attendance-edit-modal [data-form-scroll] section { display: flex; flex-direction: column; gap: 20px; }
        #attendance-edit-modal#attendance-edit-modal [data-form-scroll] section[style*="display: none"] { display: none !important; }
        #attendance-edit-modal#attendance-edit-modal [data-form-scroll] section > *,
        #attendance-edit-modal#attendance-edit-modal [data-form-scroll] section .min-w-0 > *,
        #attendance-edit-modal#attendance-edit-modal [data-form-scroll] section .min-w-0 > .flex > * { margin-top: 0 !important; margin-bottom: 0 !important; }
        #attendance-edit-modal#attendance-edit-modal [data-form-scroll] section .min-w-0 { display: flex; flex-direction: column; gap: 20px; }
        #attendance-edit-modal#attendance-edit-modal [data-form-scroll] section .attn-day-add { align-self: flex-start; }
        /* Marcas: en pares (Entrada | Salida) y el botón para quitar dentro del campo, a la derecha (37px, como el filtro del buscador) */
        #attendance-edit-modal#attendance-edit-modal .attn-mark-field { position: relative; }
        /* Dentro del campo también 20px: el texto, 20px, el ícono de quitar (15px) y 20px hasta el borde */
        #attendance-edit-modal#attendance-edit-modal .attn-mark-field .attn-time-btn.attn-time-btn { padding-right: 55px !important; }
        #attendance-edit-modal#attendance-edit-modal .attn-mark-remove { position: absolute; top: 0; right: 0; z-index: 1; display: grid; height: 47px; width: 55px; place-items: center; padding: 0 20px; border-radius: 0 18px 18px 0; color: var(--org-muted, #71717a); transition: color 150ms ease; }
        #attendance-edit-modal#attendance-edit-modal .attn-mark-remove:hover { color: #b91c1c; }
        /* Espacio para agregar una marca: mismo tamaño que un campo, borde punteado, ícono y texto a 20px */
        #attendance-edit-modal#attendance-edit-modal .attn-mark-add { display: flex; width: 100%; height: 47px; align-items: center; gap: 20px; padding: 15px 20px; border: 1px dashed var(--panel-border, #a1a1aa); border-radius: 18px; background: transparent; color: var(--org-muted, #71717a); font-size: 15px; line-height: 15px; transition: background-color 150ms ease, color 150ms ease, border-color 150ms ease; }
        #attendance-edit-modal#attendance-edit-modal .attn-mark-add:hover { border-color: var(--panel-text, #000); background: var(--panel-surface, #fff); color: var(--panel-text, #000); }
        /* Dato fijo (periodo): con forma de campo, sin poder editarse */
        #attendance-edit-modal#attendance-edit-modal .attn-day-readonly { display: flex; height: 47px; align-items: center; padding: 15px 20px; border: 1px solid var(--panel-border, #a1a1aa); border-radius: 18px; background: color-mix(in srgb, var(--panel-text, #000) 4%, var(--panel-surface, #fff)); color: var(--org-muted, #71717a); line-height: 15px !important; text-box: none; }
        /* Motivo: dentro del campo los renglones también van a 20px (renglón de 30.5px = letra + 20px); el relleno se ajusta para
           que el texto quede a 15px del borde de arriba y de abajo y a 20px de los lados */
        #attendance-edit-modal#attendance-edit-modal textarea { line-height: calc(.7em + 20px) !important; padding: 5px 20px !important; min-height: 102px !important; }
        /* Entre lo último del formulario y los botones de abajo: 20px (los da el pie), sin relleno extra */
        #attendance-edit-modal#attendance-edit-modal [data-form-scroll] > div { padding-bottom: 0 !important; }
        /* Historial de cambios con la misma tabla que «Ver resultados»: una fila por cambio, centrada. Lo que cambió muestra
           el valor nuevo arriba y, a 20px, el anterior en gris y tachado. Al pasar el puntero en la fila se abre el motivo y quién lo hizo.
           Cada cambio es un tbody, así que la línea gris también separa un cambio del siguiente */
        [data-attendance-admin] .attn-results-table.attn-history-table .attn-history-muted { color: var(--dash-muted); }
        [data-attendance-admin] .attn-results-table.attn-history-table td.attn-history-person { text-align: left; }
        [data-attendance-admin] .attn-history-table .attn-history-name { display: block; overflow: clip; overflow-clip-margin: 6px; text-overflow: ellipsis; white-space: nowrap; }
        [data-attendance-admin] .attn-history-table .attn-history-values { display: flex; flex-direction: column; align-items: center; gap: 20px; font-variant-numeric: tabular-nums; }
        [data-attendance-admin] .attn-history-table .attn-history-line { display: flex; flex-wrap: wrap; justify-content: center; column-gap: 20px; row-gap: 20px; max-width: 360px; }
        [data-attendance-admin] .attn-history-table .attn-history-old { color: var(--dash-muted); text-decoration: line-through; }
        [data-attendance-admin] .attn-history-table .attn-history-old .attn-dg { text-decoration: line-through; }
        [data-attendance-admin] .attn-results-table.attn-history-table tbody tr.attendance-row { cursor: help; }
        .attn-marks-balloon .attn-balloon-comment { margin-block: -10px; line-height: 35px; overflow-wrap: anywhere; } /* 35px = renglón de 15px + 20px, el mismo paso que la lista */
        .attn-marks-balloon-list > span > span:first-child { white-space: nowrap; }
        /* Entrada en verde y salida en rojo (el texto «Entrada/Salida» queda solo para lectores de pantalla) */
        .attn-marks-balloon-list > .attn-mark-in { color: #166534; }
        .attn-marks-balloon-list > .attn-mark-out { color: #991b1b; }
        html.module-dark-theme .attn-marks-balloon-list > .attn-mark-in { color: #4ade80; }
        html.module-dark-theme .attn-marks-balloon-list > .attn-mark-out { color: #f87171; }
        /* Flechas del formulario a 20px de su borde: la de arriba del borde blanco, la de abajo del final del área */
        #attendance-edit-modal#attendance-edit-modal .org-scroll-hint.is-up { top: 20px; }
        #attendance-edit-modal#attendance-edit-modal .org-scroll-hint:not(.is-up) { bottom: 20px; }
        /* Textos largos del panel justificados para que se vean ordenados */
        #attendance-edit-modal#attendance-edit-modal :is(.org-help, .org-text20) { text-align: justify; }
        /* Tabla de jornadas con las mismas líneas que las tarjetas de «Preparar informe» (encabezado del área y sus filas):
           una línea gris arriba de cada fila (la de la primera separa el encabezado) y arriba del pie de totales; sin fondos de color.
           El encabezado no dibuja la suya: al cambiar de página se juntaba con la de la primera fila visible y se veía más gruesa */
        [data-attendance-admin] .attn-results-table tbody td { box-shadow: inset 0 1px 0 var(--panel-border); }
        [data-attendance-admin] .attn-results-table tfoot td { box-shadow: inset 0 1px 0 var(--panel-border); }
        /* Encabezado, jornadas y pie del mismo alto (90px): 20px arriba y abajo y dos renglones de 15px con 20px entre ellos.
           Las marcas van de dos en dos; las líneas se dibujan por dentro para no sumar alto. */
        [data-attendance-admin] .attn-results-table :is(thead, tbody, tfoot) tr { height: 95px; }
        /* Encabezado, filas y pie: 40px arriba y abajo (95px de alto con el renglón de 15px) */
        [data-attendance-admin] .attn-results-table :is(th, td) { padding-top: 40px; padding-bottom: 40px; line-height: 15px; }
        [data-attendance-admin] .attn-results-table .attn-mark-list { display: inline-flex; flex-direction: column; align-items: center; justify-content: center; gap: 20px; }
        [data-attendance-admin] .attn-results-table .attn-mark-line { display: flex; align-items: center; justify-content: center; gap: 20px; white-space: nowrap; line-height: 15px; }
        [data-attendance-admin] .attn-results-table .attn-mark-line { position: relative; }
        [data-attendance-admin] .attn-results-table .attn-mark-more { position: absolute; left: calc(100% + 20px); line-height: 15px; }
        /* Cifras alineadas: cada dígito ocupa el mismo ancho */
        [data-attendance-admin] .attn-dg { display: inline-block; width: 0.64em; text-align: center; }
        /* Una línea por jornada (55px: 20px + 15px + 20px). Cifras alineadas a la derecha en tiempo e importes */
        /* Cifras centradas pero alineadas: cada valor va en un bloque del mismo ancho (centrado en su columna) y alineado a
           la derecha dentro de él, así pesos, centavos, horas y minutos quedan uno debajo del otro */
        [data-attendance-admin] .attn-results-table :is(th, td).attn-num { text-align: center; white-space: nowrap; }
        [data-attendance-admin] .attn-results-table .attn-hours { color: var(--dash-muted); }
        [data-attendance-admin] .attn-results-table .attn-mark-list { display: inline-flex; flex-direction: row; }
        .attn-marks-balloon .attn-dg { display: inline-block; width: 0.64em; text-align: center; }
        /* Barra de la persona consultada: anterior | persona (con su lista) | siguiente; todo de 20px y campos de 47px */
        [data-attendance-admin] .attn-person-bar { position: relative; display: flex; align-items: stretch; gap: 20px; }
        [data-attendance-admin] .attn-person-step { display: grid; width: 47px; flex-shrink: 0; place-items: center; border: 1px solid var(--panel-border); border-radius: 18px; background: var(--panel-surface); color: var(--panel-text); transition: background-color 150ms ease, opacity 150ms ease; }
        [data-attendance-admin] .attn-person-step:not(:disabled):hover { background: var(--panel-hover); }
        [data-attendance-admin] .attn-person-step:disabled { cursor: not-allowed; opacity: .4; }
        [data-attendance-admin] .attn-person-current { display: flex; min-width: 0; flex: 1; align-items: center; gap: 20px; padding: 20px; border: 1px solid var(--panel-text); border-radius: 18px; background: var(--panel-surface); color: var(--panel-text); transition: background-color 150ms ease; }
        [data-attendance-admin] .attn-person-current:hover { background: var(--panel-hover); }
        [data-attendance-admin] .attn-person-current-name { font-size: 15px; line-height: 15px; font-weight: 600; }
        [data-attendance-admin] .attn-person-current-id { font-size: 15px; line-height: 15px; color: var(--dash-muted); }
        [data-attendance-admin] .attn-person-menu { position: absolute; top: calc(100% + 10px); left: 0; right: 0; z-index: 60; display: flex; flex-direction: column; gap: 20px; padding: 20px; border: 1px solid var(--panel-border); border-radius: 18px; background: var(--panel-surface); box-shadow: 0 14px 35px rgba(0, 0, 0, .12); }
        /* Tres personas: flechas de 47px a los lados y tres tarjetas iguales; la de en medio con borde negro */
        [data-attendance-admin] .attn-person-bar { display: grid; grid-template-columns: 47px repeat(3, minmax(0, 1fr)) 47px; }
        [data-attendance-admin] .attn-person-card { display: flex; min-width: 0; align-items: center; gap: 20px; padding: 20px; border: 1px solid var(--panel-border); border-radius: 18px; background: var(--panel-surface); color: var(--panel-text); text-align: left; transition: background-color 150ms ease, border-color 150ms ease; }
        [data-attendance-admin] button.attn-person-card:hover { background: var(--panel-hover); }
        /* La persona consultada se distingue solo con fondo gris (un tono más marcado que el de la animación), sin borde negro */
        [data-attendance-admin] .attn-person-card.is-on, [data-attendance-admin] button.attn-person-card.is-on:hover { background: #e4e4e7; }
        html.module-dark-theme [data-attendance-admin] .attn-person-card.is-on, html.module-dark-theme [data-attendance-admin] button.attn-person-card.is-on:hover { background: #27272a; }
        /* El mismo cambio de color de «Periodo»: las personas de la página se van encendiendo una tras otra cada 1.5s.
           El turno sale del lugar que ocupa en la página (6 por página, 9s la vuelta) */
        [data-attendance-admin] .attn-people-grid .attn-turn::before { animation-name: attn-turn-six; animation-duration: 9s; }
        @keyframes attn-turn-six { 0%, 100% { opacity: 0; } 4%, 13.333% { opacity: 1; } 16.667% { opacity: 0; } }
        [data-attendance-admin] .attn-people-grid .attn-turn:nth-child(6n+2)::before { animation-delay: 1.5s; }
        [data-attendance-admin] .attn-people-grid .attn-turn:nth-child(6n+3)::before { animation-delay: 3s; }
        [data-attendance-admin] .attn-people-grid .attn-turn:nth-child(6n+4)::before { animation-delay: 4.5s; }
        [data-attendance-admin] .attn-people-grid .attn-turn:nth-child(6n+5)::before { animation-delay: 6s; }
        [data-attendance-admin] .attn-people-grid .attn-turn:nth-child(6n)::before { animation-delay: 7.5s; }
        @media (prefers-reduced-motion: reduce) { [data-attendance-admin] .attn-people-grid .attn-turn::before { animation: none; } }
        [data-attendance-admin] .attn-person-card.is-empty { visibility: hidden; }
        @media (max-width: 767px) { [data-attendance-admin] .attn-person-bar { grid-template-columns: 47px minmax(0, 1fr) 47px; } [data-attendance-admin] .attn-person-bar .attn-person-card:not(.is-on) { display: none; } }
        /* Una persona: su tarjeta a todo el ancho. Dos: lado a lado. Tres o más: flechas y tres tarjetas */
        [data-attendance-admin] .attn-person-bar.is-single { grid-template-columns: minmax(0, 1fr); }
        [data-attendance-admin] .attn-person-bar.is-pair { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        @media (max-width: 767px) { [data-attendance-admin] .attn-person-bar.is-pair { grid-template-columns: minmax(0, 1fr); } [data-attendance-admin] .attn-person-bar.is-pair .attn-person-card { display: flex; } }
        /* Personas en páginas: 3 tarjetas iguales (o lugares vacíos del mismo tamaño) y el menú de páginas abajo, a 20px */
        [data-attendance-admin] .attn-people { display: flex; flex-direction: column; gap: 20px; }
        [data-attendance-admin] .attn-people-grid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 20px; }
        [data-attendance-admin] .attn-people-grid .attn-person-card.is-empty { visibility: visible; min-height: 82px; border-style: dashed; background: transparent; }
        [data-attendance-admin] .attn-pages { display: flex; justify-content: center; }
        [data-attendance-admin] .attn-pages-buttons { display: flex; max-width: 100%; align-items: center; justify-content: safe center; gap: 15px; overflow-x: auto; }
        [data-attendance-admin] .attn-pages .dash-chip.is-on { border-color: var(--panel-text); background: var(--panel-text); color: var(--panel-surface); }
        [data-attendance-admin] .attn-page-btn { display: grid; height: 47px; min-width: 47px; place-items: center; padding: 15px; border: 1px solid var(--panel-border); border-radius: 18px; background: var(--panel-surface); color: var(--panel-text); font-size: 15px; line-height: 15px; font-variant-numeric: tabular-nums; transition: background-color 150ms ease, border-color 150ms ease, opacity 150ms ease; }
        [data-attendance-admin] .attn-page-btn:not(:disabled):hover { background: var(--panel-hover); }
        [data-attendance-admin] .attn-page-btn.is-on { border-color: var(--panel-text); background: var(--panel-text); color: var(--panel-surface); }
        [data-attendance-admin] .attn-page-btn:disabled { cursor: not-allowed; opacity: .4; }
        @media (max-width: 767px) { [data-attendance-admin] .attn-people-grid { grid-template-columns: minmax(0, 1fr); } [data-attendance-admin] .attn-people-grid .attn-person-card.is-empty { display: none !important; } }
        /* Descargas y personas en el mismo renglón: las personas ocupan lo que sobra, en dos columnas de tres y a la altura de las tarjetas */
        [data-attendance-admin] .attn-top { display: flex; flex-wrap: wrap; align-items: stretch; gap: 50px; }
        [data-attendance-admin] .attn-top-downloads { display: flex; flex: 1 1 620px; flex-direction: column; max-width: 720px; min-width: 0; }
        [data-attendance-admin] .attn-top-downloads .attn-downloads { flex: 1 1 auto; } /* las tarjetas llegan hasta donde termina el bloque de personas */
        [data-attendance-admin] .attn-top-people { display: flex; flex: 1 1 440px; flex-direction: column; min-width: 0; container-type: inline-size; }
        [data-attendance-admin] .attn-top-people .attn-people { flex: 1 1 auto; }
        [data-attendance-admin] .attn-top-people .attn-person-card { padding-block: 15px; }
        [data-attendance-admin] .attn-top-people .attn-people-grid { flex: 1 1 auto; grid-template-columns: repeat(2, minmax(0, 1fr)); grid-auto-rows: minmax(82px, 1fr); }
        @container (max-width: 419px) { [data-attendance-admin] .attn-top-people .attn-people-grid { grid-template-columns: minmax(0, 1fr); grid-auto-rows: auto; } [data-attendance-admin] .attn-top-people .attn-person-card.is-empty { display: none !important; } }
        /* El nombre va en un renglón y termina en «…» si no cabe (el margen del recorte evita cortar acentos) */
        [data-attendance-admin] .attn-person-card .attn-person-current-name { display: block; max-width: 100%; overflow: clip; overflow-clip-margin: 6px; text-overflow: ellipsis; white-space: nowrap; }
        /* Columna angosta: «Anterior» y «Siguiente» pasan a flechas y los números se compactan */
        [data-attendance-admin] .attn-page-arrow { display: none; }
        @container (max-width: 489px) { [data-attendance-admin] .attn-top-people .attn-pages-buttons { gap: 5px; } }
        @container (max-width: 409px) { [data-attendance-admin] .attn-top-people .attn-pages .dash-chip { min-width: 36px !important; padding-inline: 8px !important; } }
        @media (max-width: 479px) { [data-attendance-admin] .attn-pages-buttons { gap: 5px; } [data-attendance-admin] .attn-pages .dash-chip { min-width: 36px !important; padding-inline: 8px !important; } }
        @container (max-width: 519px) { [data-attendance-admin] .attn-top-people .attn-page-word { display: none; } [data-attendance-admin] .attn-top-people .attn-page-arrow { display: inline; } [data-attendance-admin] .attn-top-people .attn-pages .dash-chip { min-width: 36px; padding-inline: 8px; justify-content: center; } [data-attendance-admin] .attn-top-people .attn-person-card { gap: 10px; padding-inline: 15px; } }
    </style>
