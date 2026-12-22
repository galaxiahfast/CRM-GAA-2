<?php

namespace Tests\Unit;

use App\Services\TimeControl\WorkCalendar;
use Tests\TestCase;

/** Días inhábiles (LFT y Semana Santa) de Gráficos Generales. */
class WorkCalendarTest extends TestCase
{
    public function test_the_official_rest_days_and_holy_week_are_calculated_each_year(): void
    {
        $holidays = (new WorkCalendar)->holidays(2026);

        $this->assertSame('Día de la Constitución', $holidays['2026-02-02']);
        $this->assertSame('Natalicio de Benito Juárez', $holidays['2026-03-16']);
        $this->assertSame('Jueves Santo', $holidays['2026-04-02']);
        $this->assertSame('Viernes Santo', $holidays['2026-04-03']);
        $this->assertSame('Día de la Revolución', $holidays['2026-11-16']);
        $this->assertSame('Navidad', $holidays['2026-12-25']);
        $this->assertArrayNotHasKey('2026-10-01', $holidays);
        $this->assertSame('Cambio de Poder Ejecutivo', (new WorkCalendar)->holiday('2030-10-01'));
    }
}
