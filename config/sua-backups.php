<?php

return [
    // Carpeta compartida del servidor donde cada equipo deja sus respaldos de SUA: una subcarpeta por equipo (con el
    // nombre de la persona) y, dentro, sus respaldos. Debe ser una ruta de red (UNC) que el equipo donde corre el CRM
    // pueda leer y, para renombrar los respaldos (ver «watch»), cambiar de nombre. El CRM nunca borra, mueve a otra
    // carpeta ni sustituye archivos.
    'root' => env('SUA_BACKUP_ROOT', '\\\\Win-8i52fe1nc9l\\SUA'),
    // Áreas: carpetas de la raíz que agrupan a las personas (SUA\NOMINAS\<persona>, SUA\CONTABILIDAD\<persona>,
    // SUA\AUDITORIA\<persona>). Para agregar otra, crea su carpeta en la raíz y ponla aquí. Cada
    // persona es una carpeta dentro de su área; una carpeta de la raíz que no sea un área se sigue leyendo como persona.
    // Nombre de la carpeta (sin distinguir mayúsculas) => nombre que se muestra.
    'areas' => [
        'NOMINAS' => 'Nóminas',
        'CONTABILIDAD' => 'Contabilidad',
        'AUDITORIA' => 'Auditoría',
    ],
    // Se respalda una vez al mes. Un equipo está «Al día» si su último respaldo es de este mes o de los «stale_months»
    // anteriores; «Atrasado» cuando pasó un mes completo sin respaldo (con 1: el 1 de enero, si el último fue de noviembre).
    'stale_months' => (int) env('SUA_BACKUP_STALE_MONTHS', 1),
    // Profundidad máxima de subcarpetas dentro de cada equipo y tope de archivos por equipo (para no colgar la página).
    'max_depth' => (int) env('SUA_BACKUP_MAX_DEPTH', 4),
    'max_files' => (int) env('SUA_BACKUP_MAX_FILES', 2000),
    // Cada cuántos segundos la página vuelve a leer la carpeta compartida mientras está abierta (también con «Actualizar»).
    'refresh_seconds' => (int) env('SUA_BACKUP_REFRESH_SECONDS', 120),
    // Al abrir la página se reutiliza la última lectura si tiene menos de estos segundos.
    'cache_seconds' => (int) env('SUA_BACKUP_CACHE_SECONDS', 120),
    // Vigilancia de la carpeta (en el servidor, cada minuto con el programador de tareas de Laravel):
    // - anota en el historial lo que aparece, se sustituye, se mueve o desaparece, y las carpetas sin acceso;
    // - renombra cada RESPSUA.TBK con la fecha del respaldo y un folio («2026-12-22_F00015_RESPSUA.TBK»), en la misma
    //   carpeta, para que el siguiente respaldo no lo sustituya.
    // Por omisión solo está encendida en producción (APP_ENV=production): así una computadora de desarrollo que lea la
    // misma carpeta compartida no renombra nada. Se puede forzar con SUA_BACKUP_WATCH_ENABLED=true o false.
    'watch' => [
        'enabled' => (bool) env('SUA_BACKUP_WATCH_ENABLED', env('APP_ENV', 'production') === 'production'),
        // Con false solo se anota el historial, sin renombrar
        'rename' => (bool) env('SUA_BACKUP_RENAME', true),
        // Nombres que SUA usa siempre al respaldar (sin distinguir mayúsculas)
        'file_names' => ['RESPSUA.TBK'],
        // Un archivo modificado hace menos de estos segundos se sigue escribiendo: se revisa en la siguiente vuelta
        'settle_seconds' => (int) env('SUA_BACKUP_SETTLE_SECONDS', 120),
        // Antes de renombrar se espera esto y se comprueba que el tamaño y la fecha no hayan cambiado
        'stable_wait_seconds' => (int) env('SUA_BACKUP_STABLE_WAIT_SECONDS', 2),
        'max_depth' => (int) env('SUA_BACKUP_WATCH_MAX_DEPTH', 6),
        'max_entries' => (int) env('SUA_BACKUP_WATCH_MAX_ENTRIES', 20000),
    ],
    // «Eliminar» desde el CRM mueve el respaldo a esta carpeta dentro de la carpeta compartida (se puede recuperar). Pide
    // la contraseña y el código del autenticador (autenticación en dos pasos) de quien elimina.
    'trash_folder' => env('SUA_BACKUP_TRASH_FOLDER', '.papelera'),
    // Copia a memoria USB (en preparación): se detectan las USB conectadas al equipo donde corre el CRM.
    'usb' => [
        'enabled' => (bool) env('SUA_BACKUP_USB_ENABLED', true),
        // Carpeta que se creará en la USB para guardar las copias, una subcarpeta por equipo.
        'folder' => env('SUA_BACKUP_USB_FOLDER', 'RESPALDOS SUA'),
    ],
];
