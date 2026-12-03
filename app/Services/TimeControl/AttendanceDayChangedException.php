<?php

namespace App\Services\TimeControl;

use RuntimeException;

/** Otra persona guardó cambios en la misma jornada mientras se editaba: no se guarda para no pisar su trabajo. */
class AttendanceDayChangedException extends RuntimeException
{
}
