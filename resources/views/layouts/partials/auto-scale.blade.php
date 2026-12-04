<script>
    // Zoom automático según el tamaño de la ventana, igual en el login y dentro de la app, para que todo se vea igual
    // en cualquier pantalla: el diseño se toma como un lienzo de 1800x950 y, si la ventana es más pequeña (en ancho o
    // en alto), todo se reduce de forma proporcional. Nunca baja del 85% (las vistas ya se ven al 90%, así que el contenido queda siempre por encima del ~76%): por debajo de ese punto ya no se encoge más y
    // aparece el scroll (horizontal y vertical). En celular (menos de 640px) no hay zoom de lienzo.
    window.appAutoScale = function () {
        var width = window.innerWidth;
        var height = window.innerHeight;

        return width < 640 ? 1 : Math.min(1, Math.max(0.85, Math.min(width / 1800, height / 950)));
    };

    // El contenido de las vistas se ve siempre a tamaño real; este factor es solo el del marco (menú lateral y encabezado),
    // que las páginas necesitan en CSS (--app-frame) para calcular cuánto alto les queda debajo del encabezado.
    window.appApplyZoom = function () {
        document.documentElement.style.setProperty('--app-frame', String(window.appAutoScale() * (window.appFrameBase || 1)));
    };
    window.appApplyZoom();
    window.addEventListener('resize', window.appApplyZoom, { passive: true });
</script>
