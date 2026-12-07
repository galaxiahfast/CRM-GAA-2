{{-- Tablas del Cronómetro, del Reloj Checador, de Manager Control y de Administración: celdas de 20px, encabezado y pie parejos, y los botones de acciones --}}
<style>
        /* Botón para editar cada actividad: cuadrado de 47px (el relleno de la celda baja para que la fila mida lo mismo) */
        :is([data-crono-admin], [data-reloj-admin], [data-mc-admin], [data-admin-directory]) .attn-results-table td.crono-edit-cell { padding-top: 24px; padding-bottom: 24px; }
        :is([data-crono-admin], [data-reloj-admin], [data-mc-admin], [data-admin-directory]) .crono-edit-btn { display: inline-grid; box-sizing: border-box; height: 47px; width: 47px; place-items: center; padding: 15px; border: 1px solid var(--panel-border); border-radius: 18px; background: var(--panel-surface); color: var(--panel-text); transition: background-color 150ms ease, opacity 150ms ease; }
        :is([data-crono-admin], [data-reloj-admin], [data-mc-admin], [data-admin-directory]) .crono-edit-btn:hover:not(:disabled) { background: var(--panel-hover); }
        :is([data-crono-admin], [data-reloj-admin], [data-mc-admin], [data-admin-directory]) .crono-edit-btn:disabled { cursor: not-allowed; opacity: .4; }
        /* Globo de cada actividad: compacto, con 15px entre los datos */
        .attn-marks-balloon.crono-balloon { pointer-events: none; } /* es solo informativo: no tapa el ratón y al pasar a otro renglón se quita */
        .attn-marks-balloon.crono-balloon .crono-balloon-line { display: block; margin-block: -10px; line-height: 35px; overflow-wrap: anywhere; } /* 35px = renglón de 15px + 20px: aunque baje de renglón conserva los 20px */
        /* Editar y eliminar, juntos en la misma celda */
        :is([data-crono-admin], [data-reloj-admin], [data-mc-admin], [data-admin-directory]) .crono-actions { display: inline-flex; gap: 20px; }
        /* Todas las celdas con 20px por los cuatro lados; lo que se recorta es el contenido («…») */
        :is([data-crono-admin], [data-reloj-admin], [data-mc-admin], [data-admin-directory]) .attn-results-table :is(th, td) { box-sizing: border-box; padding: 20px !important; }
        :is([data-crono-admin], [data-reloj-admin], [data-mc-admin], [data-admin-directory]) .attn-results-table :is(thead, tbody, tfoot) tr { height: auto !important; }
        :is([data-crono-admin], [data-reloj-admin], [data-mc-admin], [data-admin-directory]) .attn-results-table td .crono-clip { max-width: 100%; }
        /* Encabezado y pie del mismo alto que las filas, con sus títulos centrados */
        :is([data-crono-admin], [data-reloj-admin], [data-mc-admin], [data-admin-directory]) .attn-results-table :is(thead, tfoot) tr { height: 87px !important; }
        :is([data-crono-admin], [data-reloj-admin], [data-mc-admin], [data-admin-directory]) .attn-results-table.attn-history-table :is(thead, tfoot) tr { height: 90px !important; }
        :is([data-crono-admin], [data-reloj-admin], [data-mc-admin], [data-admin-directory]) .attn-results-table :is(thead th, tfoot td) { text-align: center !important; vertical-align: middle; }
        :is([data-crono-admin], [data-reloj-admin], [data-mc-admin], [data-admin-directory]) .crono-edit-btn.is-delete { color: #b91c1c; }
        :is([data-crono-admin], [data-reloj-admin], [data-mc-admin], [data-admin-directory]) .crono-add { display: inline-flex; align-items: center; gap: 15px; }
</style>
