<?php

namespace Tests\Feature;

use App\Services\Administracion\OrganizationChartPdfService;
use Tests\TestCase;

/** El organigrama en PDF siempre cabe en una sola hoja, con foto y nombre. */
class OrganizationChartPdfTest extends TestCase
{
    private function person(int $id, array $children = [], array $partners = []): array
    {
        return ['id' => $id, 'name' => "Persona {$id}", 'first_name' => "Persona {$id}", 'last_name' => 'Apellido Largo', 'children' => $children, 'partners' => $partners];
    }

    public function test_a_large_chart_with_a_shared_leadership_fits_in_one_page(): void
    {
        $id = 10;
        $teams = [];
        for ($team = 0; $team < 12; $team++) {
            $members = [];
            for ($member = 0; $member < 8; $member++) {
                $members[] = $this->person($id++);
            }
            $teams[] = $this->person($id++, $members);
        }
        $tree = [$this->person(1, $teams, [$this->person(2)])];

        $service = new OrganizationChartPdfService;
        $sheet = $service->layout($tree);
        $this->assertCount(110, $sheet['people']);
        foreach ($sheet['people'] as $index => [$x, $y, $width, $height]) {
            foreach (array_slice($sheet['people'], $index + 1) as [$otherX, $otherY, $otherWidth, $otherHeight]) {
                $this->assertFalse($x < $otherX + $otherWidth && $otherX < $x + $width && $y < $otherY + $otherHeight && $otherY < $y + $height, 'Nadie se encima.');
            }
            $this->assertTrue($x >= 54 && $x + $width <= $sheet['pageWidth'] - 54 && $y >= 90 && $y + $height <= $sheet['pageHeight'] - 54, 'Todo dentro de los márgenes del reporte de soporte.');
            $this->assertLessThanOrEqual(OrganizationChartPdfService::footerArtLeft($sheet['pageWidth'], $sheet['pageHeight'], $y + $height), $x + $width, 'Nadie queda sobre las franjas del pie.');
        }

        $pdf = $service->make($tree);
        $pdf->output();
        $this->assertSame(1, $pdf->getDomPDF()->getCanvas()->get_page_count());
    }

    public function test_a_team_hangs_centred_under_its_boss_with_air_and_long_positions_take_two_rows(): void
    {
        $member = fn (int $id): array => $this->person($id) + ['job_position' => 'Becario de Contabilidad'];
        $sheet = (new OrganizationChartPdfService)->layout([$this->person(1, [$member(2), $member(3), $member(4)])]);
        [$boss, $first, $second] = $sheet['people'];

        $this->assertEqualsWithDelta($boss[0], $first[0], 0.01, 'El equipo queda justo debajo de su jefe.');
        $this->assertSame(['Becario de', 'Contabilidad'], $first[7]);
        $this->assertGreaterThanOrEqual(11 * $sheet['scale'], $second[1] - ($first[1] + $first[3]), 'Hay aire entre una persona y la siguiente.');
    }

    public function test_an_empty_chart_still_downloads(): void
    {
        $this->assertStringStartsWith('%PDF', (new OrganizationChartPdfService)->make([])->output());
    }
}
