{{-- Estilos de las vistas de becarios (Reloj Checador y Gráficos Generales): resumen en recuadros, bitácora de tarjetas, resumen en
     lista, descargas en renglones, menú de filtro y la animación cíclica en ola. Es solo CSS: se incluye dentro de un <style> de la
     página, después de dash-styles. --}}
        /* El resumen sigue la medida de las tarjetas (hasta 256px por recuadro, cuatro por renglón) y su alto natural: no se estira a todo el ancho ni al alto del periodo */
        [data-attendance-admin] .attn-own-summary { display: grid; grid-template-columns: repeat(4, minmax(0, 256px)); gap: 20px; margin-top: 20px; align-content: start; }
        /* Resumen de becarios: cada etiqueta va en una sola línea (si no cabe, termina en «…» con el texto completo al pasar el puntero) */
        [data-attendance-admin] .attn-own-summary .attn-tile-label { white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        /* Historial de becarios: bitácora. Cada tarjeta lleva la fecha completa, el motivo, lo que cambió (lo anterior tachado) y quién
           lo hizo. Todo a 15px y 20px entre renglones. */
        [data-attendance-admin] .attn-log { display: flex; flex-direction: column; gap: 20px; margin: 0; padding: 0; list-style: none; }
        [data-attendance-admin] .attn-log-card { display: flex; flex-direction: column; gap: 20px; font-size: 15px; line-height: 15px; }
        [data-attendance-admin] .attn-log-card > * { flex-shrink: 0; }
        [data-attendance-admin] .attn-log-head { display: flex; align-items: center; justify-content: space-between; gap: 20px; }
        [data-attendance-admin] .attn-log-date { min-width: 0; white-space: nowrap; font-weight: 600; }
        /* Cada dígito va en su propia caja (attn-dg): el tachado se le pone a cada uno */
        [data-attendance-admin] .attn-log-old:not(.is-same) .attn-dg { text-decoration: line-through; }
        [data-attendance-admin] .attn-log-date .attn-dg { font-weight: inherit !important; }
        [data-attendance-admin] .attn-log-tag { flex-shrink: 0; color: var(--dash-muted); }
        /* Motivo y pie: nunca se cortan; si no caben, pasan a otro renglón con 20px entre líneas (el mismo paso que dash-card-text) */
        [data-attendance-admin] .attn-log-reason, [data-attendance-admin] .attn-log-foot { text-box: trim-both cap alphabetic; line-height: calc(.7em + 20px); }
        [data-attendance-admin] .attn-log-reason { margin: 0; color: var(--dash-muted); }
        /* Las líneas divisorias cruzan la tarjeta de borde a borde (salen los 20px de su relleno) */
        [data-attendance-admin] .attn-log-grid { display: grid; grid-template-columns: minmax(0, 2fr) minmax(0, 1fr) minmax(0, 1fr); gap: 20px; margin: 0 -20px; padding: 20px 20px 0; border-top: 1px solid var(--panel-border); }
        [data-attendance-admin] .attn-log-grid dt { margin-bottom: 20px; color: var(--dash-muted); }
        [data-attendance-admin] .attn-log-grid dd { display: flex; flex-direction: column; gap: 20px; margin: 0; }
        [data-attendance-admin] .attn-log-line { display: flex; flex-wrap: nowrap; gap: 20px; white-space: nowrap; }
        /* Marcas con más de 4: «…» en gris y el globo con todas al pasar el puntero o al enfocar */
        [data-attendance-admin] .attn-log-line .attn-mark-more { line-height: inherit; }
        [data-attendance-admin] .attn-log-more { cursor: default; outline: none; }
        [data-attendance-admin] .attn-log-old { color: var(--dash-muted); }
        /* Se tacha cada valor (no el renglón), para que el «…» de las marcas no salga tachado */
        [data-attendance-admin] .attn-log-old:not(.is-same) > span:not(.attn-mark-more) { text-decoration: line-through; }
        [data-attendance-admin] .attn-log-old.is-same { text-decoration: none; }
        [data-attendance-admin] .attn-log-foot { margin: 0 -20px; padding: 20px 20px 0; border-top: 1px solid var(--panel-border); color: var(--dash-muted); }
        [data-attendance-admin] .attn-log-empty { list-style: none; font-size: 15px; line-height: 15px; color: var(--dash-muted); }
        /* Resumen en lista y descargas en renglones (como «En línea ahora» de Inicio) */
        [data-attendance-admin] .attn-own-stat { position: relative; display: flex; align-items: center; justify-content: space-between; gap: 20px; padding: 20px; font-size: 15px; line-height: 15px; }
        [data-attendance-admin] .attn-own-stat + .attn-own-stat, [data-attendance-admin] .attn-own-download + .attn-own-download { border-top: 1px solid var(--panel-border); }
        [data-attendance-admin] .attn-own-stat::before { content: ''; position: absolute; inset: 0; z-index: -1; background: var(--panel-hover); opacity: 0; will-change: opacity;
            animation: attn-own-wave-8 12s ease-in-out infinite both; animation-delay: calc((var(--i, 0) - 8) * 1.5s); }
        [data-attendance-admin] .attn-own-stats { position: relative; isolation: isolate; }
        [data-attendance-admin] .attn-own-download { font-size: 15px; line-height: 15px; }
        [data-attendance-admin] .attn-own-download:disabled { cursor: default; background: transparent; }
        [data-attendance-admin] .attn-own-download-icon { display: inline-flex; width: 50px; height: 50px; flex-shrink: 0; align-items: center; justify-content: center; border: 1px solid var(--panel-border); border-radius: 14px; }
        [data-attendance-admin] .attn-own-download-title { font-weight: 600; }
        [data-attendance-admin] .attn-own-download-text { color: var(--dash-muted); }
        [data-attendance-admin] .attn-own-download-go { flex-shrink: 0; font-weight: 500; color: var(--attn-download-green, var(--dash-green)); }
        [data-attendance-admin] .attn-own-download:disabled .attn-own-download-go { color: var(--dash-muted); }
        @media (prefers-reduced-motion: reduce) { [data-attendance-admin] .attn-own-stat::before { animation: none; } }
        /* Menú «Filtrar datos» de becarios: todo con la misma letra (15px) y la opción elegida en azul fuerte y negritas */
        [data-attendance-admin] .attn-filter-menu.is-own .attn-filter-label { font-size: 15px; }
        [data-attendance-admin] .attn-filter-menu.is-own .attn-filter-option[aria-selected="true"] { color: #1e3a8a; font-weight: 600; }
        html.module-dark-theme [data-attendance-admin] .attn-filter-menu.is-own .attn-filter-option[aria-selected="true"] { color: #60a5fa; }

        /* Animación cíclica: un fondo gris suave pasa de un elemento al siguiente, como una ola. Para que sea fluida:
           - solo se anima la opacidad de una capa encima (::before) con su propia capa (will-change), que la mueve la tarjeta
             gráfica sin repintar ni depender del resto de la página (videos, mensajes, Livewire);
           - cada elemento se enciende y se apaga despacio (0.9s y 1.5s) y se cruza con el siguiente, sin saltos;
           - los retrasos son negativos: al abrir la página todos ya van a su ritmo, nadie espera apagado.
           Periodo: 4 atajos (6s). Resumen: 8 recuadros (12s). Tablas: 5 filas (7.5s). Cada turno dura 1.5s. */
        [data-attendance-admin] :is(.attn-own-top, .attn-own-period) .attn-turn::before,
        [data-attendance-admin] .attn-own-summary .attn-turn::before {
            will-change: opacity; backface-visibility: hidden;
            animation-timing-function: ease-in-out; animation-iteration-count: infinite; animation-fill-mode: both;
        }
        [data-attendance-admin] :is(.attn-own-top, .attn-own-period) .attn-range.attn-turn::before { animation-name: attn-own-wave-4; animation-duration: 6s; animation-delay: calc((var(--i, 0) - 4) * 1.5s); }
        [data-attendance-admin] .attn-own-summary .attn-turn::before { animation-name: attn-own-wave-8; animation-duration: 12s; animation-delay: calc((var(--i, 0) - 8) * 1.5s); }
        @keyframes attn-own-wave-4 { 0% { opacity: 0; } 15% { opacity: 1; } 40% { opacity: 0; } 100% { opacity: 0; } }
        @keyframes attn-own-wave-5 { 0% { opacity: 0; } 12% { opacity: 1; } 32% { opacity: 0; } 100% { opacity: 0; } }
        @keyframes attn-own-wave-8 { 0% { opacity: 0; } 7.5% { opacity: 1; } 20% { opacity: 0; } 100% { opacity: 0; } }
        @media (prefers-reduced-motion: reduce) {
            [data-attendance-admin] :is(.attn-own-top, .attn-own-period) .attn-turn::before, [data-attendance-admin] .attn-own-summary .attn-turn::before { animation: none; }
        }
