<?php

/*
 * Calendario laboral que usan las gráficas (días inhábiles).
 *
 * Días de descanso obligatorio de la Ley Federal del Trabajo (art. 74), calculados solos cada año:
 * 1 de enero, primer lunes de febrero, tercer lunes de marzo, 1 de mayo, 16 de septiembre, tercer lunes de noviembre,
 * 1 de octubre cada seis años (cambio de Poder Ejecutivo: 2024, 2030…) y 25 de diciembre. Los domingos no son hábiles.
 */
return [
    // Jueves y Viernes Santo (cambian de fecha cada año): inhábiles para el SAT y en la práctica del despacho
    'holy_week' => env('WORK_CALENDAR_HOLY_WEEK', true),

    // Otros días inhábiles del despacho (vacaciones, puentes): 'AAAA-MM-DD' => 'Nombre'
    'extra' => [
        // '2026-12-24' => 'Nochebuena',
    ],
];
