<?php

namespace Tests\Feature;

use App\Services\TimeControl\MissingMarkPredictor;
use Tests\TestCase;

/** En una jornada impar se estima qué chequeo falta y a qué hora, con las jornadas completas de la persona. */
class MissingMarkPredictorTest extends TestCase
{
    private function history(): array
    {
        return [
            ['weekend' => false, 'marks' => ['09:00:10', '14:00:00', '15:00:00', '18:00:00']],
            ['weekend' => false, 'marks' => ['09:02:00', '14:05:00', '15:05:00', '18:02:00']],
            ['weekend' => false, 'marks' => ['08:58:00', '13:55:00', '14:55:00', '17:58:00']],
        ];
    }

    public function test_it_finds_which_of_the_four_marks_is_missing(): void
    {
        $predictor = new MissingMarkPredictor;
        $cases = [
            'Entrada' => ['14:01:00', '15:00:00', '18:00:00'],
            'Salida a comer' => ['09:00:00', '15:03:00', '18:00:00'],
            'Regreso de comer' => ['09:00:00', '14:10:30', '18:00:00'],
            'Salida' => ['09:00:00', '14:00:00', '15:00:00'],
        ];
        foreach ($cases as $label => $marks) {
            $suggestion = $predictor->predict($marks, $this->history());
            $this->assertSame($label, $suggestion['label']);
            $this->assertCount(4, $suggestion['marks']);
            $sorted = $suggestion['marks'];
            sort($sorted);
            $this->assertSame($sorted, $suggestion['marks'], 'La marca queda en su lugar.');
            $this->assertSame(3, $suggestion['days']);
        }
        // El regreso se calcula con lo que suele durar la comida, a partir de la salida real
        $this->assertSame('15:10:30', $predictor->predict($cases['Regreso de comer'], $this->history())['time']);
    }

    public function test_one_mark_suggests_entry_or_exit(): void
    {
        $this->assertSame('Salida', (new MissingMarkPredictor)->predict(['09:05:00'], $this->history())['label']);
        $this->assertSame('Entrada', (new MissingMarkPredictor)->predict(['17:50:00'], $this->history())['label']);
    }

    public function test_without_history_it_uses_office_hours_and_says_so(): void
    {
        $suggestion = (new MissingMarkPredictor)->predict(['09:00:00'], []);

        $this->assertSame(['18:00:00', 0], [$suggestion['time'], $suggestion['days']]);
    }

    public function test_a_double_punch_is_reported_instead_of_a_missing_mark(): void
    {
        $suggestion = (new MissingMarkPredictor)->predict(['09:00:00', '09:00:40', '18:00:00'], $this->history());

        $this->assertSame(['double', 1], [$suggestion['type'], $suggestion['position']]);
    }

    public function test_even_marks_need_no_suggestion_and_report_the_worked_time(): void
    {
        $this->assertNull((new MissingMarkPredictor)->predict(['09:00:00', '18:00:00'], $this->history()));
        $this->assertSame(8 * 3600 + 5, (new MissingMarkPredictor)->workedSeconds(['09:00:00', '17:00:05']));
        $this->assertNull((new MissingMarkPredictor)->workedSeconds(['09:00:00']));
    }
}
