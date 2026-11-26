{{-- Aviso emergente común (Organigrama, Detalle del cliente…): tarjeta blanca con borde gris de 1px y esquinas de 18px, arriba al
     centro a 75px del borde de la pantalla, con un círculo de color (verde, rojo o ámbar) y el texto; se va solo a los 3 s.
     Sin zoom propio: si la pantalla queda dentro del zoom de la app, se agrega la clase app-toast-unzoom. --}}
@once
    <style>
        .app-toast { position: fixed; left: 50%; top: 75px; z-index: 200010; display: flex; max-width: calc(100vw - 40px); align-items: center; gap: 15px; padding: 15px 20px 15px 15px; border: 1px solid #a1a1aa; border-radius: 18px; background: #ffffff; color: #18181b; font-size: 15px; line-height: 1.3; box-shadow: 0 0 30px rgba(15, 23, 42, .12); translate: -50% 0; }
        .app-toast-unzoom { zoom: calc(1 / var(--app-zoom, 1)); }
        html.module-dark-theme .app-toast { border-color: #52525b; background: #09090b; color: #ffffff; box-shadow: 0 0 30px rgba(0, 0, 0, .6); }
        .app-toast-icon { display: grid; height: 26px; width: 26px; flex-shrink: 0; place-items: center; border-radius: 9999px; color: #ffffff; }
        .app-toast-icon.is-ok { background: #15803d; }
        .app-toast-icon.is-error { background: #dc2626; }
        .app-toast-icon.is-alert { background: #d97706; }
    </style>
@endonce
