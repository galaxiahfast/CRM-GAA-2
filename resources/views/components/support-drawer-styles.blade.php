{{-- Panel lateral de Reportes de soporte con las piezas de Organigrama: lo usan la papelera y «Eliminar reporte» --}}
<x-administration-drawer-styles />
@once
<style>
    .support-drawer { width: min(600px, 100vw); color: var(--panel-text, #000); font-size: 15px; overscroll-behavior: contain; }
    @media (min-width: 600px) { .support-drawer { border-radius: 18px 0 0 18px; } }
    .support-drawer-move { transition: transform 300ms cubic-bezier(.16, 1, .3, 1); }
    .support-drawer-out { transform: translate3d(100%, 0, 0); }
    .support-drawer-in { transform: translate3d(0, 0, 0); }
    .support-drawer-icon { display: grid; height: 50px; width: 50px; flex: none; place-items: center; border: 1px solid var(--panel-border, #a1a1aa); border-radius: 9999px; background: var(--panel-surface, #fff); }
    .support-drawer-btn { display: inline-flex; height: 50px; width: 160px; align-items: center; justify-content: center; border: 1px solid var(--panel-border, #a1a1aa); border-radius: 18px; background: var(--panel-surface, #fff); color: var(--panel-text, #000); font-size: 15px; line-height: 1; transition: opacity 150ms ease; }
    .support-drawer-btn.is-close { width: 50px; font-size: 20px; background: transparent; }
    .support-drawer-btn.is-danger { border-color: #dc2626; background: #dc2626; color: #fff; }
    .support-drawer-btn:hover:not(:disabled) { opacity: .85; }
    .support-drawer-btn:disabled { opacity: .5; }
    .support-drawer .adm-box > .adm-item { align-items: center; }
    .support-drawer .adm-sheet .adm-stack[x-show^="tab"] { padding-top: 5px; }
    .support-drawer .support-trash-actions { display: flex; flex: none; gap: 10px; }
    .support-drawer .support-trash-actions .adm-icon-btn { margin: 0; }
    @media (prefers-reduced-motion: reduce) { .support-drawer-move { transition: none; } }
</style>
@endonce
