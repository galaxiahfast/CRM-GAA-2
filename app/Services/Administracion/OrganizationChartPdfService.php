<?php

namespace App\Services\Administracion;

use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as DomPdf;
use Illuminate\Support\Facades\File;

/**
 * Organigrama en PDF con la foto, el nombre y el puesto de cada persona (sin recuadros), siempre en una hoja carta y con
 * el encabezado, logo, pie y márgenes del reporte de soporte.
 *
 * Es un árbol: cada jefatura arriba y su equipo debajo. Un equipo sin nadie a cargo baja en columna colgado de una guía a la
 * izquierda; las ramas se arriman entre sí aprovechando el espacio libre. Se prueban las dos orientaciones y varios
 * acomodos y se usa el que deja la letra más grande.
 */
class OrganizationChartPdfService
{
    // Márgenes de la hoja, los mismos del reporte de soporte (@page { margin: 90pt 54pt 54pt })
    private const MARGIN_TOP = 90.0;

    private const MARGIN_SIDE = 54.0;

    private const MARGIN_BOTTOM = 54.0;

    private const HEADING = 50.0;  // alto del título y la descripción, antes del árbol

    private const FOOTER_AIR = 18.0; // entre el árbol y el margen de abajo, para no rozar la franja del pie

    // Medidas «naturales» en puntos (después se escalan todas juntas para que quepan en la hoja)
    private const FONT = 8.0;

    private const LINE = 9.6;      // alto de un renglón de texto

    private const ROLE_LINE = 9.0; // renglón del puesto, en gris y un poco más chico

    private const PHOTO = 27.0;

    private const TEXT_GAP = 3.0;  // entre la foto y el nombre

    private const COLUMN = 92.0;   // ancho que ocupa cada persona

    private const CHARS = 19;      // letras que caben por renglón

    private const LEVEL = 28.0;    // espacio entre niveles (con aire completo)

    private const DROP = 12.0;     // de la barra de un equipo a sus fotos

    private const STEP = 12.0;     // entre dos personas de la misma columna (con aire completo)

    private const ELBOW = 6.0;     // alto del quiebre que lleva la línea del jefe a la guía de su columna

    private const RAIL = 4.0;      // posición de la guía de una columna

    private const GAP = 10.0;      // aire mínimo entre ramas vecinas

    // Cuánto del aire vertical se usa y cuánto «cuesta» apretarlo: se prefiere holgado aunque la letra baje un poco
    private const AIR = [[1.0, 1.0], [0.72, 0.95], [0.45, 0.9]];

    /**
     * @param  array<int, array>  $tree  árbol de OrganizationChartService::buildChartData
     * @param  array<int, string>  $photos  ruta en disco de la foto de cada persona (por id)
     */
    public function make(array $tree, ?string $areaName = null, array $photos = []): DomPdf
    {
        File::ensureDirectoryExists(storage_path('fonts'));
        $sheet = $this->layout($tree);
        $images = [];
        foreach ($sheet['people'] as $person) {
            $id = $person[4];
            if (! array_key_exists($id, $images)) {
                $images[$id] = isset($photos[$id]) ? $this->roundPhoto($photos[$id]) : null;
            }
        }

        return Pdf::loadView('pdf.organization-chart', $sheet + [
            'images' => $images,
            'areaName' => $areaName,
            'total' => count($images),
            'date' => ucfirst(now()->timezone(config('support.timezone', 'America/Mexico_City'))->locale('es')->isoFormat('D [de] MMMM [de] YYYY')),
            'logo' => $this->dataUri(public_path('img/delivery-notes/datamid-logo.png')),
            'headerDecoration' => $this->dataUri(public_path('img/delivery-notes/datamid-header.png')),
            'footerDecoration' => $this->dataUri(public_path('img/delivery-notes/datamid-footer.png')),
        ])->setPaper('letter', $sheet['landscape'] ? 'landscape' : 'portrait');
    }

    /**
     * Acomodo final ya escalado y centrado en la hoja. Cada persona es [x, y, ancho, alto, id, renglones, iniciales, puesto].
     *
     * @return array{landscape: bool, scale: float, font: float, line: float, photo: float, textGap: float, people: array, lines: array, pageWidth: float, pageHeight: float}
     */
    public function layout(array $tree): array
    {
        $plans = [];
        foreach (self::AIR as [$air, $airScore]) {
            foreach ([4, 6, 9, 14, 24] as $stack) {
                foreach ([1, 2, 4, 6] as $group) {
                    foreach ([0, 12, 9, 7, 5] as $wrap) {
                        $options = ['stack' => $stack, 'group' => $group, 'wrap' => $wrap, 'wrapped' => false, 'grouped' => false,
                            'level' => self::LEVEL * $air, 'step' => self::STEP * $air];
                        $roots = [];
                        foreach ($tree as $root) {
                            $roots[] = $this->plan($root, $options);
                        }
                        $width = max([1.0, ...array_column($roots, 'w')]);
                        $forest = $this->emptyPlan();
                        $y = 0.0;
                        foreach ($roots as $root) {
                            $this->merge($forest, $root, ($width - $root['w']) / 2, $y);
                            $y += $root['h'] + $options['level'];
                        }
                        // Con la misma letra se prefiere el árbol derecho: sin filas partidas ni personas apiladas
                        $penalty = ($options['wrapped'] ? 0.82 : 1.0) * ($options['grouped'] ? 0.95 : 1.0) * $airScore;
                        $plans[] = ['w' => $width, 'h' => max(1.0, $y - $options['level']), 'people' => $forest['people'], 'lines' => $forest['lines'], 'penalty' => $penalty];
                    }
                }
            }
        }

        $best = null;
        foreach ([true, false] as $landscape) {
            [$pageWidth, $pageHeight] = $landscape ? [792.0, 612.0] : [612.0, 792.0];
            // Zona libre entre el encabezado y la franja del pie
            $top = self::MARGIN_TOP + self::HEADING;
            $width = $pageWidth - self::MARGIN_SIDE * 2;
            $height = $pageHeight - $top - self::MARGIN_BOTTOM - self::FOOTER_AIR;
            foreach ($plans as $plan) {
                $scale = min(1.35, $width / $plan['w'], $height / $plan['h']);
                if ($best !== null && $scale * $plan['penalty'] <= $best['score'] + 0.001) {
                    continue;
                }
                // Que nadie quede sobre las franjas del adorno de abajo a la derecha
                while ($scale > 0.05 && $this->touchesFooterArt($plan, $scale, $pageWidth, $pageHeight, $top)) {
                    $scale *= 0.985;
                }
                $score = $scale * $plan['penalty'];
                if ($best === null || $score > $best['score'] + 0.001) {
                    $best = compact('landscape', 'scale', 'score', 'plan', 'pageWidth', 'pageHeight', 'top');
                }
            }
        }

        $scale = $best['scale'];
        [$left, $top] = $this->origin($best['plan'], $scale, $best['pageWidth'], $best['pageHeight'], $best['top']);
        $place = fn (array $item): array => [$left + $item[0] * $scale, $top + $item[1] * $scale, $item[2] * $scale, $item[3] * $scale];

        return [
            'landscape' => $best['landscape'],
            'scale' => $scale,
            'font' => self::FONT * $scale,
            'line' => self::LINE * $scale,
            'roleLine' => self::ROLE_LINE * $scale,
            'photo' => self::PHOTO * $scale,
            'textGap' => self::TEXT_GAP * $scale,
            'pageWidth' => $best['pageWidth'],
            'pageHeight' => $best['pageHeight'],
            'marginTop' => self::MARGIN_TOP,
            'marginSide' => self::MARGIN_SIDE,
            'people' => array_map(fn (array $person): array => [...$place($person), $person[4], $person[5], $person[6], $person[7]], $best['plan']['people']),
            'lines' => array_map($place, $best['plan']['lines']),
        ];
    }

    /** @return array{0: float, 1: float} esquina donde empieza el árbol: centrado, y un poco más abajo si sobra alto */
    private function origin(array $plan, float $scale, float $pageWidth, float $pageHeight, float $top): array
    {
        $spare = $pageHeight - $top - self::MARGIN_BOTTOM - self::FOOTER_AIR - $plan['h'] * $scale;

        return [($pageWidth - $plan['w'] * $scale) / 2, $top + min(18.0, max(0.0, $spare / 2))];
    }

    private function touchesFooterArt(array $plan, float $scale, float $pageWidth, float $pageHeight, float $top): bool
    {
        [$left, $top] = $this->origin($plan, $scale, $pageWidth, $pageHeight, $top);
        foreach ($plan['people'] as [$x, $y, $w, $h]) {
            if ($left + ($x + $w) * $scale > self::footerArtLeft($pageWidth, $pageHeight, $top + ($y + $h) * $scale)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Hasta dónde se puede escribir hacia la derecha a cierta altura sin pisar las franjas diagonales de la imagen del pie
     * (1275×378, a todo lo ancho y pegada abajo). Las medidas son las de la propia imagen.
     */
    public static function footerArtLeft(float $pageWidth, float $pageHeight, float $y): float
    {
        $unit = $pageWidth / 1275;
        $row = ($y - ($pageHeight - 378 * $unit)) / $unit;
        if ($row <= 36) {
            return $pageWidth;
        }

        return (1272 - (min($row, 262.0) - 36) * 0.6) * $unit - 3.0;
    }

    /**
     * Una jefatura con todo lo que tiene debajo, en coordenadas propias desde (0, 0). «anchor» es el punto de arriba por donde
     * la conecta su jefe y «center» el centro de su cabeza.
     */
    private function plan(array $node, array &$options): array
    {
        $head = $this->head($node);
        $children = $node['children'] ?? [];
        if ($children === []) {
            return $head;
        }

        $leaves = array_values(array_filter($children, fn (array $child): bool => $this->isLeaf($child)));
        $blocks = [];
        if (count($leaves) === count($children)) {
            foreach (array_chunk($children, $options['stack']) as $chunk) {
                $blocks[] = count($children) === 1 ? $this->head($chunk[0]) : $this->column($chunk, $options['step']);
            }
        } elseif ($options['group'] > 1 && count($leaves) > 3) {
            // Muchas personas sin equipo entre ramas con equipo: van al final, repartidas parejo en columnas
            foreach ($children as $child) {
                if (! $this->isLeaf($child)) {
                    $blocks[] = $this->plan($child, $options);
                }
            }
            $columns = (int) ceil(count($leaves) / $options['group']);
            $options['grouped'] = true;
            foreach (array_chunk($leaves, (int) ceil(count($leaves) / $columns)) as $chunk) {
                $blocks[] = count($chunk) === 1 ? $this->head($chunk[0]) : $this->column($chunk, $options['step']);
            }
        } else {
            foreach ($children as $child) {
                $blocks[] = $this->plan($child, $options);
            }
        }

        // Si el equipo es muy ancho se parte en filas
        $rows = [$blocks];
        if ($options['wrap'] > 0) {
            $limit = $options['wrap'] * self::COLUMN;
            if ($this->pack($blocks)['w'] > $limit) {
                $rows = [];
                $row = [];
                foreach ($blocks as $block) {
                    if ($row !== [] && $this->pack([...$row, $block])['w'] > $limit) {
                        $rows[] = $row;
                        $row = [];
                    }
                    $row[] = $block;
                }
                $rows[] = $row;
                if (count($rows) > 1) {
                    $options['wrapped'] = true;
                }
            }
        }

        $packed = array_map(fn (array $row): array => $this->pack($row), $rows);
        $result = $this->emptyPlan();
        $childTop = $head['h'] + $options['level'];
        $drop = min(self::DROP, $options['level'] / 2);

        if (count($packed) === 1) {
            $row = $packed[0];
            $anchor = (min($row['anchors']) + max($row['anchors'])) / 2;
            // La cabeza queda centrada sobre su equipo; si sobresale, se recorre todo
            $shift = max(0.0, $head['w'] / 2 - $anchor);
            $anchor += $shift;
            $this->merge($result, $head, $anchor - $head['w'] / 2, 0.0);
            $this->merge($result, $row, $shift, $childTop);
            $anchors = array_map(static fn (float $x): float => $x + $shift, $row['anchors']);
            $bar = $childTop - $drop;
            $this->vertical($result, $anchor, $head['h'], $bar);
            $this->horizontal($result, min([$anchor, ...$anchors]), max([$anchor, ...$anchors]), $bar);
            foreach ($anchors as $x) {
                $this->vertical($result, $x, $bar, $childTop);
            }
            $width = max($shift + $row['w'], $anchor + $head['w'] / 2);
            $height = $childTop + $row['h'];
        } else {
            // Varias filas: la bajada va por la orilla izquierda para no cruzar personas
            $margin = 12.0;
            $width = max($head['w'], $margin + max(array_column($packed, 'w')));
            $anchor = $width / 2;
            $spine = self::RAIL;
            $this->merge($result, $head, $anchor - $head['w'] / 2, 0.0);
            $top = $childTop;
            $this->vertical($result, $anchor, $head['h'], $childTop - $drop);
            $lastBar = $childTop - $drop;
            foreach ($packed as $index => $row) {
                $offset = $margin + ($width - $margin - $row['w']) / 2;
                $this->merge($result, $row, $offset, $top);
                $anchors = array_map(static fn (float $x): float => $x + $offset, $row['anchors']);
                $lastBar = $top - $drop;
                $this->horizontal($result, $spine, max($index === 0 ? [$anchor, ...$anchors] : $anchors), $lastBar);
                foreach ($anchors as $x) {
                    $this->vertical($result, $x, $lastBar, $top);
                }
                $top += $row['h'] + $options['level'];
            }
            $this->vertical($result, $spine, $childTop - $drop, $lastBar);
            $height = $top - $options['level'];
        }

        return ['w' => $width, 'h' => $height, 'anchor' => $anchor, 'center' => $anchor] + $result;
    }

    /**
     * Pone ramas vecinas una junto a otra, tan cerca como se pueda sin encimarse (una persona sin equipo puede quedar sobre el
     * espacio libre de la rama de al lado).
     *
     * @return array{w: float, h: float, anchors: array<int, float>, people: array, lines: array}
     */
    private function pack(array $blocks): array
    {
        $offsets = [];
        foreach ($blocks as $index => $block) {
            $offset = $index === 0 ? 0.0 : $offsets[$index - 1] + $blocks[$index - 1]['center'] + self::COLUMN - $block['center'];
            for ($previous = 0; $previous < $index; $previous++) {
                $offset = max($offset, $offsets[$previous] + $this->needed($blocks[$previous], $block));
            }
            $offsets[$index] = $offset;
        }
        // Cada una se arrima a la de su derecha para que no queden huecos entre hermanos
        for ($index = count($blocks) - 2; $index >= 0; $index--) {
            $target = $offsets[$index + 1] + $blocks[$index + 1]['center'] - self::COLUMN - $blocks[$index]['center'];
            for ($next = $index + 1; $next < count($blocks); $next++) {
                $target = min($target, $offsets[$next] - $this->needed($blocks[$index], $blocks[$next]));
            }
            $offsets[$index] = max($offsets[$index], $target);
        }

        $result = $this->emptyPlan();
        $min = INF;
        $max = 0.0;
        foreach ($blocks as $index => $block) {
            foreach ([...$block['people'], ...$block['lines']] as $item) {
                $min = min($min, $offsets[$index] + $item[0]);
                $max = max($max, $offsets[$index] + $item[0] + $item[2]);
            }
        }
        $anchors = [];
        $height = 0.0;
        foreach ($blocks as $index => $block) {
            $this->merge($result, $block, $offsets[$index] - $min, 0.0);
            $anchors[] = $offsets[$index] - $min + $block['anchor'];
            $height = max($height, $block['h']);
        }

        return ['w' => $max - $min, 'h' => $height, 'anchors' => $anchors] + $result;
    }

    /** Separación mínima entre los orígenes de dos ramas (la segunda a la derecha) para que nada se encime. */
    private function needed(array $left, array $right): float
    {
        $needed = -INF;
        foreach ([...$left['people'], ...$left['lines']] as $a) {
            foreach ([...$right['people'], ...$right['lines']] as $b) {
                if ($a[1] < $b[1] + $b[3] + 6.0 && $b[1] < $a[1] + $a[3] + 6.0) {
                    $needed = max($needed, $a[0] + $a[2] - $b[0] + self::GAP);
                }
            }
        }

        return $needed;
    }

    /** La cabeza: una persona o la jefatura compartida lado a lado, unida por una línea. */
    private function head(array $node): array
    {
        $result = $this->emptyPlan();
        $members = [$node, ...($node['partners'] ?? [])];
        $width = count($members) * self::COLUMN;
        $height = 0.0;
        $centers = [];
        foreach ($members as $index => $member) {
            $height = max($height, $this->person($result, $member, $index * self::COLUMN, 0.0));
            $centers[] = $index * self::COLUMN + self::COLUMN / 2;
        }
        if (count($members) > 1) {
            foreach ($centers as $x) {
                $this->vertical($result, $x, $height + 1.0, $height + 7.0);
            }
            $this->horizontal($result, min($centers), max($centers), $height + 7.0);
            $height += 7.0;
        }

        return ['w' => $width, 'h' => $height, 'anchor' => $width / 2, 'center' => $width / 2] + $result;
    }

    /**
     * Personas sin nadie a cargo, una bajo otra, colgadas de una guía a la izquierda. La columna se conecta por su centro (así
     * queda justo debajo de su jefe) y la línea quiebra hacia la guía.
     */
    private function column(array $people, float $step): array
    {
        $result = $this->emptyPlan();
        $this->horizontal($result, self::RAIL, self::COLUMN / 2, 0.35);
        $y = self::ELBOW;
        $middle = 0.0;
        foreach ($people as $person) {
            $middle = $y + self::PHOTO / 2;
            $this->horizontal($result, self::RAIL, (self::COLUMN - self::PHOTO) / 2 - 3.0, $middle);
            $y += $this->person($result, $person, 0.0, $y) + $step;
        }
        $this->vertical($result, self::RAIL, 0.0, $middle);

        return ['w' => self::COLUMN, 'h' => $y - $step, 'anchor' => self::COLUMN / 2, 'center' => self::COLUMN / 2] + $result;
    }

    /** Foto con el nombre, los apellidos y el puesto debajo. Devuelve el alto que ocupa. */
    private function person(array &$plan, array $person, float $x, float $y): float
    {
        $first = trim((string) ($person['first_name'] ?? $person['name'] ?? ''));
        $last = trim((string) ($person['last_name'] ?? ''));
        $rows = [...$this->wrapName($this->titleCase($first)), ...$this->wrapName($this->titleCase($last))];
        $role = trim((string) ($person['job_position'] ?? ''));
        // Un puesto largo baja a un segundo renglón en vez de estirarse hasta la persona de al lado
        $roles = $this->wrapName($role);
        $height = self::PHOTO + self::TEXT_GAP + max(1, count($rows)) * self::LINE + count($roles) * self::ROLE_LINE;
        $initials = mb_strtoupper(mb_substr($first, 0, 1).mb_substr($last, 0, 1));
        // Entre columnas vecinas queda aire: el espacio de la persona es un poco menor que su columna
        $plan['people'][] = [$x + 4.0, $y, self::COLUMN - 8.0, $height, (int) ($person['id'] ?? 0), $rows, $initials !== '' ? $initials : '?', $roles];

        return $height;
    }

    /** Los nombres se guardan en mayúsculas; en la hoja se leen mejor «Así», con las partículas y siglas como se escriben. */
    private function titleCase(string $text): string
    {
        $words = preg_split('/\s+/u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        foreach ($words as $index => $word) {
            if (in_array(trim($word, '()'), ['CRM', 'BOT', 'TI', 'RH'], true)) {
                continue;
            }
            $lower = mb_strtolower($word);
            $words[$index] = $index > 0 && in_array($lower, ['de', 'del', 'la', 'las', 'los', 'y'], true) ? $lower : mb_convert_case($lower, MB_CASE_TITLE);
        }

        return implode(' ', $words);
    }

    /** @return array<int, string> a lo más dos renglones, recortados a lo que cabe */
    private function wrapName(string $text): array
    {
        $rows = [];
        foreach (preg_split('/\s+/u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $word) {
            $last = count($rows) - 1;
            if ($last >= 0 && mb_strlen($rows[$last].' '.$word) <= self::CHARS) {
                $rows[$last] .= ' '.$word;
            } else {
                $rows[] = $word;
            }
        }
        if (count($rows) > 2) {
            $rows = [$rows[0], implode(' ', array_slice($rows, 1))];
        }

        return array_map(static fn (string $row): string => mb_strlen($row) > self::CHARS ? rtrim(mb_substr($row, 0, self::CHARS - 1)).'…' : $row, $rows);
    }

    private function isLeaf(array $node): bool
    {
        return ($node['children'] ?? []) === [] && ($node['partners'] ?? []) === [];
    }

    /** @return array{people: array, lines: array} */
    private function emptyPlan(): array
    {
        return ['people' => [], 'lines' => []];
    }

    private function merge(array &$into, array $from, float $x, float $y): void
    {
        foreach (['people', 'lines'] as $kind) {
            foreach ($from[$kind] as $item) {
                $item[0] += $x;
                $item[1] += $y;
                $into[$kind][] = $item;
            }
        }
    }

    private function vertical(array &$plan, float $x, float $from, float $to): void
    {
        if ($to > $from) {
            $plan['lines'][] = [$x - 0.35, $from, 0.7, $to - $from];
        }
    }

    private function horizontal(array &$plan, float $from, float $to, float $y): void
    {
        if ($to > $from) {
            $plan['lines'][] = [$from - 0.35, $y - 0.35, $to - $from + 0.7, 0.7];
        }
    }

    /**
     * La foto recortada al centro en un círculo sobre blanco (el PDF no sabe redondear imágenes) y reducida, para que el
     * archivo pese poco. Si no se puede leer, se muestran las iniciales.
     */
    private function roundPhoto(string $path): ?string
    {
        $info = is_file($path) ? @getimagesize($path) : false;
        if (! $info || $info[0] * $info[1] > 40_000_000) {
            return null;
        }
        $source = @imagecreatefromstring((string) file_get_contents($path));
        if (! $source) {
            return null;
        }

        $size = 132;
        $side = min(imagesx($source), imagesy($source));
        $image = imagecreatetruecolor($size, $size);
        imagefill($image, 0, 0, imagecolorallocate($image, 255, 255, 255));
        imagecopyresampled($image, $source, 0, 0, intdiv(imagesx($source) - $side, 2), intdiv(imagesy($source) - $side, 2), $size, $size, $side, $side);

        // Fuera del círculo blanco y un aro gris de un píxel y medio, con el borde suavizado
        $radius = $size / 2;
        for ($y = 0; $y < $size; $y++) {
            for ($x = 0; $x < $size; $x++) {
                $distance = hypot($x + 0.5 - $radius, $y + 0.5 - $radius);
                if ($distance <= $radius - 3.0) {
                    continue;
                }
                $color = imagecolorat($image, $x, $y);
                $pixel = [($color >> 16) & 255, ($color >> 8) & 255, $color & 255];
                $ring = max(0.0, min(1.0, $distance - ($radius - 3.0)));
                $outside = max(0.0, min(1.0, $distance - ($radius - 1.0)));
                foreach ($pixel as $channel => $value) {
                    $value = $value * (1 - $ring) + 180 * $ring;
                    $pixel[$channel] = (int) round($value * (1 - $outside) + 255 * $outside);
                }
                imagesetpixel($image, $x, $y, ($pixel[0] << 16) | ($pixel[1] << 8) | $pixel[2]);
            }
        }

        ob_start();
        imagejpeg($image, null, 90);

        return 'data:image/jpeg;base64,'.base64_encode((string) ob_get_clean());
    }

    private function dataUri(string $path): ?string
    {
        if (! is_file($path)) {
            return null;
        }

        return 'data:'.(mime_content_type($path) ?: 'image/png').';base64,'.base64_encode((string) file_get_contents($path));
    }
}
