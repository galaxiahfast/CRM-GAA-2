@once
<style>
    /* Panel lateral como el de Cronómetro y Reloj Checador: encabezado en gris, pestañas de carpeta y la hoja en blanco */
    [data-administration-modal] .administration-form-panel:has(.adm-tabs):not(#_) { --adm-gray: color-mix(in srgb, var(--panel-text, #000) 8%, var(--panel-surface, #fff)); background: var(--adm-gray) !important; }
    html.module-dark-theme [data-administration-modal] .administration-form-panel:has(.adm-tabs) { --panel-surface: #09090b; --panel-text: #ffffff; }
    [data-administration-modal] .administration-form-panel:has(.adm-tabs):not(#_) > form { background: transparent !important; }
    [data-administration-modal] .administration-form-panel:has(.adm-tabs):not(#_) header { border: 0 !important; background: var(--adm-gray) !important; }
    [data-administration-modal] .administration-form-panel:has(.adm-tabs):not(#_) .adm-tabs { display: flex; flex-shrink: 0; align-items: flex-end; margin: 0; padding: 0; border: 0 !important; background: var(--adm-gray) !important; }
    [data-administration-modal] .administration-form-panel:has(.adm-tabs) .adm-tab { min-width: 0; flex: 0 1 130px; overflow: hidden; padding: 15px 10px !important; border: 0; border-radius: 20px 20px 0 0; color: var(--panel-text, #000); font-size: 15px; line-height: 20px; text-overflow: ellipsis; white-space: nowrap; transition: background-color 220ms ease; }
    [data-administration-modal] .administration-form-panel:has(.adm-tabs) .adm-tab:nth-child(1) { background: color-mix(in srgb, var(--panel-text, #000) 10%, var(--panel-surface, #fff)); }
    [data-administration-modal] .administration-form-panel:has(.adm-tabs) .adm-tab:nth-child(2) { background: color-mix(in srgb, var(--panel-text, #000) 13%, var(--panel-surface, #fff)); }
    [data-administration-modal] .administration-form-panel:has(.adm-tabs) .adm-tab:nth-child(3) { background: color-mix(in srgb, var(--panel-text, #000) 16%, var(--panel-surface, #fff)); }
    [data-administration-modal] .administration-form-panel:has(.adm-tabs) .adm-tab:nth-child(4) { background: color-mix(in srgb, var(--panel-text, #000) 19%, var(--panel-surface, #fff)); }
    [data-administration-modal] .administration-form-panel:has(.adm-tabs) .adm-tab:hover { background: color-mix(in srgb, var(--panel-text, #000) 20%, var(--panel-surface, #fff)); }
    [data-administration-modal] .administration-form-panel:has(.adm-tabs) .adm-tab.is-on { background: var(--panel-surface, #fff); animation: adm-tab-in 220ms ease; }
    @keyframes adm-tab-in { from { transform: translateY(5px); } }
    /* En celular cada pestaña toma el ancho de su nombre para que ninguno se corte */
    @media (max-width: 639px) { [data-administration-modal] .administration-form-panel:has(.adm-tabs) .adm-tab { flex: 1 1 auto; padding: 15px 4px !important; } }
    [data-administration-modal] .administration-form-panel:has(.adm-tabs) .adm-sheet:not(#_) { overflow: hidden; border-radius: 18px 18px 0 0; background: var(--panel-surface, #fff) !important; }
    [data-administration-modal] .administration-form-panel:has(.adm-tabs) .adm-tabs:has(.adm-tab:first-child.is-on) ~ .adm-sheet:not(#_) { border-top-left-radius: 0; }
    [data-administration-modal] .administration-form-panel:has(.adm-tabs) footer:not(#_) { border: 0 !important; background: var(--panel-surface, #fff) !important; }
    /* El contenido se desvanece arriba y abajo solo cuando hay más por ver (sigue la posición del desplazamiento) */
    @@property --adm-fade-top { syntax: '<length>'; inherits: false; initial-value: 0px; }
    @@property --adm-fade-bottom { syntax: '<length>'; inherits: false; initial-value: 0px; }
    @@keyframes adm-fade-top { from { --adm-fade-top: 0px; } to { --adm-fade-top: 30px; } }
    @@keyframes adm-fade-bottom { from { --adm-fade-bottom: 30px; } to { --adm-fade-bottom: 0px; } }
    @@supports (animation-timeline: scroll()) {
        [data-administration-modal] .administration-form-panel .adm-sheet .administration-form-scrollbar:not(#_):not(#_) { -webkit-mask-image: linear-gradient(to bottom, transparent 0, #000 var(--adm-fade-top), #000 calc(100% - var(--adm-fade-bottom)), transparent 100%) !important; mask-image: linear-gradient(to bottom, transparent 0, #000 var(--adm-fade-top), #000 calc(100% - var(--adm-fade-bottom)), transparent 100%) !important; animation: adm-fade-top linear both, adm-fade-bottom linear both; animation-timeline: scroll(self), scroll(self); animation-range: 0px 30px, calc(100% - 30px) 100%; }
    }
    /* Flechas de desplazamiento */
    [data-administration-modal] .adm-sheet .org-scroll-hint { position: absolute; left: 50%; bottom: 0; z-index: 5; display: grid; height: 40px; width: 40px; place-items: center; border: 1px solid var(--panel-border, #a1a1aa); border-radius: 9999px; background: var(--panel-surface, #fff); color: var(--panel-text, #000); opacity: 0; visibility: hidden; pointer-events: none; transform: translateX(-50%); transition: opacity 200ms ease, visibility 0s linear 200ms; }
    /* Las flechas se mueven 5px hacia el borde: en reposo quedan a 25px y al final del movimiento justo a 20px de las pestañas y de los botones, sin salirse de la hoja (por eso tampoco llevan sombra). */
    [data-administration-modal] .adm-sheet .org-scroll-hint:not(#_) { bottom: 5px; box-shadow: none; }
    [data-administration-modal] .adm-sheet .org-scroll-hint.is-up:not(#_) { top: 25px; bottom: auto; }
    [data-administration-modal] .adm-sheet .org-scroll-hint.is-on { opacity: 1; visibility: visible; pointer-events: auto; transition: opacity 200ms ease, visibility 0s; }

    /* ===== Contenido minimalista (igual en todos los paneles) =====
       Siempre 20px entre las pestañas y el contenido: el área que se desplaza empieza 20px abajo y el pie pone los 20px de abajo. */
    [data-administration-modal] .administration-form-panel:has(.adm-tabs) { --adm-muted: color-mix(in srgb, var(--panel-text, #000) 58%, transparent); --adm-line: var(--panel-border, #a1a1aa); }
    [data-administration-modal] .adm-sheet > [x-ref="scroller"]:not(#_):not(#_) { top: 20px !important; bottom: 0 !important; }
    [data-administration-modal] .adm-sheet > [x-ref="scroller"] > div:not(#_):not(#_) { padding-top: 0 !important; padding-bottom: 0 !important; }
    [data-administration-modal] .adm-sheet > .administration-form-thumb:not(#_) { margin-top: 20px; }
    /* Campos heredados: el texto no se corta dentro de los 47px */
    [data-administration-modal] .adm-sheet :is(input:not([type="checkbox"]):not([type="radio"]):not([type="hidden"]), select):not(#_):not(#_) { padding-top: 0 !important; padding-bottom: 0 !important; line-height: normal !important; border-radius: 18px !important; }
    [data-administration-modal] .adm-sheet select:not(#_):not(#_) { padding-right: 50px !important; }
    /* Buscadores con flecha a la derecha: el texto nunca se encima con la flecha */
    [data-administration-modal] .adm-sheet input:has(~ .admin-picker-chevron):not(#_):not(#_):not(#_) { padding-right: 50px !important; text-overflow: ellipsis; }

    [data-administration-modal] .adm-stack { display: flex; min-width: 0; flex-direction: column; gap: 20px; }
    [data-administration-modal] .adm-block { display: flex; min-width: 0; flex-direction: column; gap: 20px; margin: 0; padding: 0; border: 0; transition: opacity 150ms ease; }
    [data-administration-modal] .adm-block.is-off { opacity: .5; }
    [data-administration-modal] .adm-sheet :is(.adm-block, .adm-field, .adm-box, .adm-stack, .adm-move > div) > *:not(#_):not(#_) { margin-top: 0 !important; margin-bottom: 0 !important; }
    [data-administration-modal] .adm-head { display: flex; min-width: 0; align-items: center; justify-content: space-between; gap: 15px; }
    [data-administration-modal] .adm-sheet .adm-title:not(#_) { margin: 0 !important; font-size: 15px !important; font-weight: 600 !important; line-height: 15px !important; letter-spacing: 0 !important; text-transform: none !important; color: var(--panel-text) !important; }
    [data-administration-modal] .adm-muted { color: var(--adm-muted); line-height: 15px; }
    [data-administration-modal] .adm-grid2 { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 20px; }
    @media (max-width: 639px) { [data-administration-modal] .adm-grid2 { grid-template-columns: minmax(0, 1fr); } }
    [data-administration-modal] .adm-field { display: flex; min-width: 0; flex-direction: column; gap: 15px; }
    [data-administration-modal] .adm-label { display: block; margin: 0; font-size: 15px; line-height: 15px; color: var(--adm-muted); }
    [data-administration-modal] .adm-sheet .adm-input:not(#_):not(#_) { display: block; width: 100%; height: 47px !important; min-height: 47px !important; margin: 0 !important; padding: 0 20px !important; border: 1px solid var(--adm-line) !important; border-radius: 18px !important; background: transparent !important; box-shadow: none !important; font-size: 15px !important; color: var(--panel-text) !important; }
    /* Cuadros de texto largos (todas las ventanas): 20px entre renglones y del texto al borde, y el mismo scroll delgado del panel pegado a la derecha */
    [data-administration-modal] .adm-sheet textarea:not(#_):not(#_):not(#_) { height: auto !important; min-height: calc(3 * (.7em + 20px) + 20px) !important; padding: 10px 20px !important; font-size: 15px !important; line-height: calc(.7em + 20px) !important; resize: none; overflow-y: auto; scrollbar-width: auto !important; scrollbar-color: auto !important; }
    [data-administration-modal] .adm-sheet textarea::-webkit-scrollbar { width: 3px; }
    [data-administration-modal] .adm-sheet textarea::-webkit-scrollbar-track { margin: 18px 0; background: transparent; }
    [data-administration-modal] .adm-sheet textarea::-webkit-scrollbar-thumb { border-radius: 9999px; background: var(--panel-text, #000); }
    [data-administration-modal] .adm-sheet textarea::-webkit-scrollbar-button { display: none; height: 0; }
    @@supports not selector(::-webkit-scrollbar) { [data-administration-modal] .adm-sheet textarea:not(#_):not(#_):not(#_) { scrollbar-width: thin !important; scrollbar-color: var(--panel-text, #000) transparent !important; } }
    /* Al enfocar un campo cambia su color de fondo; el borde se queda gris */
    [data-administration-modal] .adm-sheet .adm-input:focus:not(#_):not(#_) { border-color: var(--adm-line) !important; background: color-mix(in srgb, var(--panel-text, #000) 5%, var(--panel-surface, #fff)) !important; outline: none !important; }
    [data-administration-modal] .adm-sheet .adm-input:disabled:not(#_):not(#_) { opacity: .5; cursor: not-allowed; }
    [data-administration-modal] .adm-sheet fieldset.adm-block:not(#_) { min-width: 0; }

    /* Una sola caja por grupo, con renglones planos adentro (nada de cajas dentro de cajas) */
    [data-administration-modal] .adm-box { display: flex; min-width: 0; flex-direction: column; gap: 20px; padding: 20px; border: 1px solid var(--adm-line); border-radius: 18px; background: var(--panel-surface, #fff); }
    [data-administration-modal] .adm-sheet .adm-box-title:not(#_):not(#_) { display: flex; align-items: center; justify-content: space-between; gap: 15px; margin: 0; font-size: 15px; font-weight: 600; line-height: 15px; color: var(--panel-text); }
    [data-administration-modal] .adm-box-title > span { font-weight: 400; color: var(--adm-muted); }
    [data-administration-modal] .adm-item { display: flex; min-width: 0; align-items: flex-start; gap: 15px; }
    [data-administration-modal] .adm-item-text { display: flex; min-width: 0; flex: 1 1 auto; flex-direction: column; gap: 15px; margin: 0; cursor: inherit; }
    [data-administration-modal] label.adm-item-text { cursor: pointer; }
    [data-administration-modal] .adm-item-name { display: block; min-width: 0; font-size: 15px; line-height: 15px; color: var(--panel-text); }
    [data-administration-modal] .adm-item-desc { display: block; min-width: 0; margin-top: -3px; font-size: 15px; line-height: 20px; color: var(--adm-muted); }
    [data-administration-modal] .adm-clip { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    [data-administration-modal] .adm-state { flex: none; font-size: 15px; line-height: 15px; color: var(--adm-muted); }
    [data-administration-modal] .adm-state.is-on { color: #15803d; }
    html.module-dark-theme [data-administration-modal] .adm-state.is-on { color: #4ade80; }
    [data-administration-modal] .adm-sheet .adm-check:not(#_):not(#_) { -webkit-appearance: none; appearance: none; flex: none; height: 18px; width: 18px; margin: -1.5px 0 0; padding: 0; border: 1px solid var(--adm-line); border-radius: 5px; background: var(--panel-surface, #fff) center / 12px no-repeat; box-shadow: none; cursor: pointer; transition: background-color 150ms ease, border-color 150ms ease; }
    [data-administration-modal] .adm-sheet .adm-check:checked:not(#_):not(#_) { border-color: var(--panel-text); background-color: var(--panel-text); background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 20 20' fill='none' stroke='white' stroke-width='2.6' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='m5 10 3 3 7-7'/%3E%3C/svg%3E"); }
    html.module-dark-theme [data-administration-modal] .adm-sheet .adm-check:checked:not(#_):not(#_) { background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 20 20' fill='none' stroke='black' stroke-width='2.6' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='m5 10 3 3 7-7'/%3E%3C/svg%3E"); }
    [data-administration-modal] .adm-sheet .adm-check:disabled:not(#_):not(#_) { cursor: not-allowed; opacity: .5; }
    [data-administration-modal] .adm-sheet .adm-check:focus-visible:not(#_) { outline: 1px solid var(--panel-text); outline-offset: 2px; }
    [data-administration-modal] .adm-link { flex: none; margin: -10px; padding: 10px; border-radius: 10px; font-size: 15px; font-weight: 500; line-height: 15px; color: #15803d; white-space: nowrap; transition: opacity 150ms ease; }
    html.module-dark-theme [data-administration-modal] .adm-link { color: #4ade80; }
    [data-administration-modal] .adm-link:hover { opacity: .7; }
    [data-administration-modal] .adm-icon-btn { display: grid; flex: none; height: 30px; width: 30px; margin: -7.5px -7.5px -7.5px 0; place-items: center; border-radius: 10px; color: var(--adm-muted); transition: color 150ms ease; }
    [data-administration-modal] .adm-icon-btn:hover, [data-administration-modal] .adm-icon-btn[aria-expanded="true"] { color: var(--panel-text); }
    [data-administration-modal] .adm-sheet .adm-btn:not(#_) { display: inline-flex; flex: none; height: 47px; align-items: center; justify-content: center; padding: 0 20px; border: 1px solid var(--panel-text); border-radius: 18px; background: var(--panel-text); color: var(--panel-surface, #fff); font-size: 15px; line-height: 15px; white-space: nowrap; transition: opacity 150ms ease; }
    [data-administration-modal] .adm-sheet .adm-btn:hover:not(#_) { opacity: .85; }
    [data-administration-modal] .adm-sheet .adm-btn:disabled:not(#_) { opacity: .5; cursor: not-allowed; }
    /* Listas largas dentro de una caja: hasta 300px con el mismo scroll delgado del panel */
    [data-administration-modal] .adm-list { position: relative; min-width: 0; }
    [data-administration-modal] .adm-sheet .adm-list-scroll:not(#_) { display: flex; max-height: 300px; flex-direction: column; gap: 20px; overflow-y: auto; }
    [data-administration-modal] .adm-sheet .adm-list-scroll > div:not(#_):not(#_):not(#_) { padding: 0 20px 0 0 !important; }
    [data-administration-modal] .adm-move { display: flex; min-width: 0; align-items: flex-start; gap: 15px; }
    [data-administration-modal] .adm-move > div { min-width: 0; flex: 1 1 auto; }
    [data-administration-modal] .adm-empty-line { margin: 0; font-size: 15px; line-height: 15px; color: var(--adm-muted); }
    /* Botones para elegir el grupo de permisos: 47px, como los demás */
    [data-administration-modal] .adm-sheet .role-choice:not(#_):not(#_) { display: flex; min-height: 47px; height: 47px; align-items: center; justify-content: space-between; gap: 15px; padding: 0 20px; border-radius: 18px !important; font-size: 15px; line-height: 15px; }
    /* Renglones de texto con 20px visibles entre uno y otro (como en la ficha de usuario): se recorta el renglón a la altura de las letras */
    @@supports (text-box: trim-both cap alphabetic) {
        [data-administration-modal] .adm-sheet :is(.adm-item-name, .adm-item-desc, .adm-box-title, .adm-state, .adm-empty-line, .adm-help-line, .role-mod-name, .role-mod-count):not(#_):not(#_) { line-height: calc(.7em + 20px); text-box: trim-both cap alphabetic; }
        [data-administration-modal] .adm-sheet .adm-box-title > :is(span, button):not(#_):not(#_) { line-height: inherit; }
        [data-administration-modal] .adm-sheet .adm-link:not(#_):not(#_) { line-height: calc(.7em + 20px); text-box: trim-both cap alphabetic; }
        [data-administration-modal] .adm-sheet .adm-item-text:not(#_):not(#_) { gap: 20px; }
        [data-administration-modal] .adm-sheet .adm-item-desc:not(#_):not(#_) { margin-top: 0; }
        /* La casilla (18px) queda centrada con el primer renglón */
        [data-administration-modal] .adm-sheet .adm-check:not(#_):not(#_) { margin-top: calc((.7 * 15px - 18px) / 2); margin-bottom: calc((.7 * 15px - 18px) / 2); }
        /* Lo recortado no debe cortar acentos ni letras con cola (g, p, y) */
        [data-administration-modal] .adm-sheet .adm-clip:not(#_) { overflow: clip; overflow-clip-margin: 6px; }
        /* Listas de personas: caben 5 completas (nada cortado a la mitad) */
        [data-administration-modal] .adm-sheet .adm-list-scroll:not(#_):not(#_) { max-height: calc(10 * .7 * 15px + 9 * 20px + 12px); margin: -6px 0; padding: 6px 0; }
    }
    /* El scroll de las listas va pegado al borde derecho de la caja */
    [data-administration-modal] .adm-sheet .adm-list-scroll > div:not(#_):not(#_):not(#_):not(#_) { padding: 0 !important; }
    [data-administration-modal] .adm-list > .administration-form-thumb:not(#_) { right: -19px; }
    [data-administration-modal] .adm-help-line { margin: 0; font-size: 15px; line-height: 20px; color: var(--adm-muted); }
    /* Casilla a medias: el módulo tiene solo algunos apartados */
    [data-administration-modal] .adm-sheet .adm-check:indeterminate:not(#_):not(#_) { border-color: var(--adm-line); background-color: color-mix(in srgb, var(--panel-text, #000) 12%, var(--panel-surface, #fff)); background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 20 20' fill='none' stroke='black' stroke-width='2.6' stroke-linecap='round'%3E%3Cpath d='M5.5 10h9'/%3E%3C/svg%3E"); }
    html.module-dark-theme [data-administration-modal] .adm-sheet .adm-check:indeterminate:not(#_):not(#_) { background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 20 20' fill='none' stroke='white' stroke-width='2.6' stroke-linecap='round'%3E%3Cpath d='M5.5 10h9'/%3E%3C/svg%3E"); }
    [data-administration-modal] .adm-sheet .adm-check:hover:not(:checked):not(:indeterminate):not(:disabled):not(#_):not(#_) { background-color: color-mix(in srgb, var(--panel-text, #000) 5%, var(--panel-surface, #fff)); }

    /* Accesos del rol en árbol: una caja por módulo que se abre; la casilla del módulo marca o quita todos sus apartados */
    [data-administration-modal] .role-access.is-off { opacity: .5; }
    [data-administration-modal] .role-mod-head { display: flex; min-width: 0; align-items: center; gap: 15px; }
    [data-administration-modal] .adm-sheet .role-mod-toggle:not(#_) { display: flex; min-width: 0; flex: 1 1 auto; align-items: center; gap: 15px; margin: -20px -20px -20px 0; padding: 20px 20px 20px 0; border: 0; border-radius: 0 18px 18px 0; background: transparent; color: var(--panel-text); font-size: 15px; text-align: left; cursor: pointer; }
    [data-administration-modal] .role-mod-name { min-width: 0; flex: 1 1 auto; font-weight: 600; font-size: 15px; line-height: 15px; overflow-wrap: anywhere; }
    [data-administration-modal] .role-mod-count { flex: none; font-size: 15px; line-height: 15px; color: var(--adm-muted); }
    [data-administration-modal] .role-mod-chev { flex: none; height: 16px; width: 16px; margin: -3px 0; color: var(--adm-muted); transition: transform 200ms ease, color 150ms ease; }
    [data-administration-modal] .role-mod.is-open .role-mod-chev, [data-administration-modal] .role-mod-toggle:hover .role-mod-chev { color: var(--panel-text); }
    [data-administration-modal] .role-mod.is-open .role-mod-chev { transform: rotate(180deg); }
    [data-administration-modal] .role-mod { transition: background-color 150ms ease; }
    [data-administration-modal] .role-mod:has(.role-mod-toggle:hover) { background: color-mix(in srgb, var(--panel-text, #000) 3%, var(--panel-surface, #fff)); }
    [data-administration-modal] .role-mod-items { display: flex; min-width: 0; flex-direction: column; gap: 20px; padding-left: 33px; animation: role-mod-in 180ms ease; }
    [data-administration-modal] .role-mod-item { cursor: pointer; }
    [data-administration-modal] .adm-sheet :is(.role-mod-items, .adm-list-scroll, .role-mod, .adm-item-text) > *:not(#_):not(#_):not(#_):not(#_) { margin-top: 0 !important; margin-bottom: 0 !important; }
    @keyframes role-mod-in { from { opacity: 0; transform: translateY(-4px); } to { opacity: 1; transform: none; } }
    /* Todas las ventanas: títulos, etiquetas, ayudas y avisos con el renglón recortado a la altura de las letras.
       Así cualquier separación de 20px (entre renglones, de un título a su etiqueta o de la etiqueta al campo) se ve de 20px. */
    @@supports (text-box: trim-both cap alphabetic) {
        [data-administration-modal] .adm-sheet :is(h2, h3, h4, legend, label, p, .org-label, .adm-label):not(.flex):not(.inline-flex):not(.grid):not(.adm-item):not(.adm-item-text):not(.adm-box-title):not([role="option"] *):not(#_):not(#_):not(#_) { line-height: calc(.7em + 20px) !important; text-box: trim-both cap alphabetic; }
        [data-administration-modal] .adm-sheet :is(h2, h3, h4, legend, label, p):is(.truncate, .adm-clip):not(#_):not(#_):not(#_) { overflow: clip; overflow-clip-margin: 6px; }
        /* Dato a la derecha de una etiqueta o título (por ejemplo «Máximo 255 caracteres»): no agranda el renglón */
        [data-administration-modal] .adm-sheet .adm-head > span:not(#_):not(#_) { line-height: .7em; }
        /* De la etiqueta al campo: 20px */
        [data-administration-modal] .adm-sheet .adm-field:not(#_) { gap: 20px; }
        /* Títulos de caja (nombre a la izquierda y dato a la derecha): un solo renglón del alto de las letras */
        [data-administration-modal] .adm-sheet .adm-box-title:not(#_):not(#_):not(#_), [data-administration-modal] .adm-sheet .adm-box-title > :is(span, button):not(#_):not(#_):not(#_) { line-height: .7em; text-box: none; }
        /* Encabezado de la ventana: nombre y subtítulo a 20px */
        [data-administration-modal] header :is(h1, h1 + p):not(#_):not(#_) { line-height: calc(.7em + 20px) !important; text-box: trim-both cap alphabetic; overflow: clip; overflow-clip-margin: 6px; }
        [data-administration-modal] header div:has(> h1 + p):not(#_):not(#_) { gap: 20px !important; }
    }
    /* Campos de una línea: si el texto es más largo que el campo termina en «…» en vez de chocar con el borde o con la flecha */
    [data-administration-modal] .adm-sheet input:is([type="text"], [type="search"], [type="email"], [type="url"], [type="tel"], :not([type])):not(:focus):not(#_) { text-overflow: ellipsis; }
    [data-administration-modal] .adm-sheet input:has(~ :is(button, svg, span.pointer-events-none)):not([type="checkbox"]):not([type="radio"]):not(#_):not(#_):not(#_) { padding-right: 50px !important; text-overflow: ellipsis; }

    /* Avisos dentro de las ventanas (eliminar, conservar datos): una caja con 20px de relleno y 20px entre renglones */
    [data-administration-modal] .adm-note { display: flex; min-width: 0; flex-direction: column; gap: 20px; margin: 0; padding: 20px; border: 1px solid var(--adm-line); border-radius: 18px; background: color-mix(in srgb, var(--panel-text, #000) 4%, var(--panel-surface, #fff)); font-size: 15px; color: var(--adm-muted); }
    [data-administration-modal] .adm-note.is-danger { border-color: #fecaca; background: #fef2f2; color: #991b1b; }
    html.module-dark-theme [data-administration-modal] .adm-note.is-danger { border-color: rgba(248, 113, 113, .35); background: rgba(127, 29, 29, .25); color: #fecaca; }
    [data-administration-modal] .adm-note-title { font-weight: 600; }
    [data-administration-modal] .adm-note-card { display: flex; min-width: 0; flex-direction: column; gap: 20px; padding: 20px; border: 1px solid var(--adm-line); border-radius: 18px; background: var(--panel-surface, #fff); color: var(--panel-text); }
    [data-administration-modal] .adm-note.is-danger .adm-note-card { border-color: #fecaca; }
    [data-administration-modal] .adm-sheet :is(.adm-note, .adm-note-card) > *:not(#_):not(#_):not(#_) { margin: 0 !important; }
    /* Seguro antes de aplicar cambios que tocan a varias personas */
    @keyframes impactFade { from { opacity: 0; } to { opacity: 1; } }
    @keyframes impactRise { from { opacity: 0; transform: translateY(12px) scale(.98); } to { opacity: 1; transform: none; } }
    [data-administration-modal] .impact-confirm { position: absolute; inset: 0; z-index: 60; display: flex; align-items: center; justify-content: center; padding: 20px; background: color-mix(in srgb, var(--panel-surface, #fff) 78%, transparent); backdrop-filter: blur(3px); animation: impactFade .18s ease-out; font-size: 15px; }
    [data-administration-modal] .impact-confirm-card { display: flex; width: 100%; max-width: 500px; min-width: 0; flex-direction: column; gap: 20px; padding: 20px; border: 1px solid var(--adm-line, #e4e4e7); border-radius: 18px; background: var(--panel-surface, #fff); color: var(--panel-text, #000); box-shadow: 0 24px 60px -24px rgba(0, 0, 0, .35); animation: impactRise .22s cubic-bezier(.2, .8, .2, 1); }
    [data-administration-modal] .impact-confirm-card > *:not(#_):not(#_) { margin: 0; }
    [data-administration-modal] .impact-confirm-icon { display: grid; width: 44px; height: 44px; place-items: center; border-radius: 14px; background: #eef2f8; color: #1A3A6B; }
    [data-administration-modal] .impact-confirm-icon svg { width: 22px; height: 22px; }
    [data-administration-modal] .impact-confirm-card.is-danger .impact-confirm-icon { background: #fef2f2; color: #b91c1c; }
    [data-administration-modal] .impact-confirm-title:not(#_):not(#_):not(#_) { font-weight: 600 !important; }
    [data-administration-modal] .impact-confirm [data-impact-review]:is(:hover, :focus, :focus-visible):not(#_):not(#_) { border-color: var(--adm-line, #e4e4e7) !important; background: color-mix(in srgb, var(--panel-text, #000) 6%, var(--panel-surface, #fff)) !important; outline: none !important; box-shadow: none !important; }
    [data-administration-modal] .impact-confirm [data-impact-review]:not(#_):not(#_) { border: 1px solid var(--adm-line, #e4e4e7) !important; }
    [data-administration-modal] .impact-confirm-text { color: var(--adm-muted, #71717a); }
    [data-administration-modal] .impact-confirm-list { display: flex; flex-direction: column; gap: 20px; margin: 0; padding: 20px; list-style: none; border: 1px solid var(--adm-line, #e4e4e7); border-radius: 18px; background: color-mix(in srgb, var(--panel-text, #000) 3%, var(--panel-surface, #fff)); }
    [data-administration-modal] .impact-confirm-list > li { min-width: 0; margin: 0; white-space: nowrap; text-overflow: ellipsis; }
    [data-administration-modal] .impact-confirm-more { color: var(--adm-muted, #71717a); }
    [data-administration-modal] .impact-confirm-actions { display: flex; justify-content: flex-end; gap: 15px; }
    [data-administration-modal] .impact-confirm-btn:not(#_) { display: inline-flex; height: 50px; min-width: 112px; align-items: center; justify-content: center; padding: 0 20px; border-radius: 18px; font-size: 15px; transition: background-color .15s ease, opacity .15s ease; }
    [data-administration-modal] .impact-confirm-go.is-danger { border: 1px solid #dc2626; background: #dc2626; color: #fff; }
    [data-administration-modal] .impact-confirm-go.is-danger:hover { background: #b91c1c; }
    [data-administration-modal] .impact-confirm-btn:disabled { cursor: wait; opacity: .6; }
    html.module-dark-theme [data-administration-modal] .impact-confirm-icon { background: rgba(255, 255, 255, .08); color: #fff; }
    html.module-dark-theme [data-administration-modal] .impact-confirm-card.is-danger .impact-confirm-icon { background: rgba(127, 29, 29, .35); color: #fecaca; }
    @media (max-width: 520px) { [data-administration-modal] .impact-confirm-btn:not(#_) { flex: 1 1 0; min-width: 0; } }
    @supports (text-box: trim-both cap alphabetic) {
        [data-administration-modal] :is(.impact-confirm-title, .impact-confirm-text, .impact-confirm-list > li):not(#_):not(#_) { line-height: calc(.7em + 20px); text-box: trim-both cap alphabetic; overflow: clip; overflow-clip-margin: 6px; }
    }
</style>
@endonce
