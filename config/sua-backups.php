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
    'cache_seconds' => (int) env('SUA_BACKUP_CACHE_SECONDS', 120),
];
