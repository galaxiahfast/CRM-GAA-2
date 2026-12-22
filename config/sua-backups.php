<?php

return [
    // Carpeta compartida del servidor donde cada equipo deja sus respaldos de SUA: una subcarpeta por equipo (con el
    // nombre de la persona) y, dentro, sus respaldos. Debe ser una ruta de red (UNC) que el equipo donde corre el CRM
    // pueda leer. La aplicación solo la lee: nunca crea, mueve, renombra ni elimina archivos.
    'root' => env('SUA_BACKUP_ROOT', '\\\\Win-8i52fe1nc9l\\SUA'),
    // Un equipo cuyo último respaldo tiene más de estos días se marca como «Atrasado».
    'stale_days' => (int) env('SUA_BACKUP_STALE_DAYS', 7),
    // Profundidad máxima de subcarpetas dentro de cada equipo y tope de archivos por equipo (para no colgar la página).
    'max_depth' => (int) env('SUA_BACKUP_MAX_DEPTH', 4),
    'max_files' => (int) env('SUA_BACKUP_MAX_FILES', 2000),
    // Cada cuántos segundos la página vuelve a leer la carpeta compartida mientras está abierta (también con «Actualizar»).
    'refresh_seconds' => (int) env('SUA_BACKUP_REFRESH_SECONDS', 120),
    // Al abrir la página se reutiliza la última lectura si tiene menos de estos segundos.
    'cache_seconds' => (int) env('SUA_BACKUP_CACHE_SECONDS', 120),
    // Copia a memoria USB (en preparación): se detectan las USB conectadas al equipo donde corre el CRM.
    'usb' => [
        'enabled' => (bool) env('SUA_BACKUP_USB_ENABLED', true),
        // Carpeta que se creará en la USB para guardar las copias, una subcarpeta por equipo.
        'folder' => env('SUA_BACKUP_USB_FOLDER', 'RESPALDOS SUA'),
    ],
];
