<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Organigrama</title>
    <style>
        @page { margin: 0; }
        * { color: #18181b; font-family: Helvetica, Arial, sans-serif; font-weight: 400; }
        .title { font-weight: 700; }
        .muted { color: #71717a; }
        body { margin: 0; padding: 0; }
        .abs { position: absolute; }
        .line { position: absolute; background: #71717a; }
        .initials { position: absolute; border: 0.7pt solid #b4b4b4; background: #f4f4f5; text-align: center; }
        .name { position: absolute; text-align: center; white-space: nowrap; }
    </style>
</head>
<body>
    {{-- Mismo formato que el reporte de soporte: adorno arriba a la izquierda, logo arriba a la derecha y franja al pie --}}
    @if ($headerDecoration)<img class="abs" style="top: 0; left: 0; width: 108pt;" src="{{ $headerDecoration }}" alt="">@endif
    @if ($logo)<img class="abs" style="top: {{ $marginTop - 62 }}pt; left: {{ $pageWidth - $marginSide - 120 }}pt; width: 120pt;" src="{{ $logo }}" alt="DataMID">@endif
    @if ($footerDecoration)<img class="abs" style="top: {{ $pageHeight - $pageWidth * 378 / 1275 - 0.5 }}pt; left: 0; width: {{ $pageWidth }}pt;" src="{{ $footerDecoration }}" alt="">@endif

    {{-- El texto empieza en el margen del reporte: título y descripción a la izquierda; total y fecha a la derecha --}}
    <div class="abs title" style="top: {{ $marginTop }}pt; left: {{ $marginSide }}pt; width: {{ $pageWidth - $marginSide * 2 }}pt; font-size: 16pt; line-height: 20pt;">Organigrama{{ $areaName ? ' · '.$areaName : '' }}</div>
    <div class="abs" style="top: {{ $marginTop + 24 }}pt; left: {{ $marginSide }}pt; width: {{ $pageWidth - $marginSide * 2 }}pt; font-size: 9pt; line-height: 12pt;">Quién encabeza cada equipo y quiénes lo integran.</div>
    <div class="abs muted" style="top: {{ $marginTop + 4 }}pt; left: {{ $marginSide }}pt; width: {{ $pageWidth - $marginSide * 2 }}pt; font-size: 9pt; line-height: 12pt; text-align: right;">{{ $date }}</div>
    <div class="abs muted" style="top: {{ $marginTop + 24 }}pt; left: {{ $marginSide }}pt; width: {{ $pageWidth - $marginSide * 2 }}pt; font-size: 9pt; line-height: 12pt; text-align: right;">{{ $total }} {{ $total === 1 ? 'colaborador' : 'colaboradores' }}</div>

    @foreach ($lines as [$x, $y, $w, $h])
        <div class="line" style="left: {{ round($x, 2) }}pt; top: {{ round($y, 2) }}pt; width: {{ round(max($w, 0.6), 2) }}pt; height: {{ round(max($h, 0.6), 2) }}pt;"></div>
    @endforeach

    @foreach ($people as [$x, $y, $w, $h, $id, $rows, $initials, $roles])
        @php($left = round($x + ($w - $photo) / 2, 2))
        @if (! empty($images[$id]))
            <img class="abs" style="left: {{ $left }}pt; top: {{ round($y, 2) }}pt; width: {{ round($photo, 2) }}pt; height: {{ round($photo, 2) }}pt;" src="{{ $images[$id] }}" alt="">
        @else
            <div class="initials" style="left: {{ $left }}pt; top: {{ round($y, 2) }}pt; width: {{ round($photo - 1.4, 2) }}pt; height: {{ round($photo - 1.4, 2) }}pt; border-radius: {{ round($photo / 2, 2) }}pt; font-size: {{ round($font * 1.15, 2) }}pt; line-height: {{ round($photo - 3, 2) }}pt;">{{ $initials }}</div>
        @endif
        @foreach ($rows as $index => $row)
            <div class="name" style="left: {{ round($x - 3, 2) }}pt; width: {{ round($w + 6, 2) }}pt; top: {{ round($y + $photo + $textGap + $index * $line - 1 * $scale, 2) }}pt; font-size: {{ round($font, 2) }}pt; line-height: {{ round($line, 2) }}pt; height: {{ round($line, 2) }}pt;">{{ $row }}</div>
        @endforeach
        @foreach ($roles as $index => $role)
            <div class="name muted" style="left: {{ round($x - 3, 2) }}pt; width: {{ round($w + 6, 2) }}pt; top: {{ round($y + $photo + $textGap + max(1, count($rows)) * $line + $index * $roleLine - 1 * $scale, 2) }}pt; font-size: {{ round($font * 0.88, 2) }}pt; line-height: {{ round($roleLine, 2) }}pt; height: {{ round($roleLine, 2) }}pt;">{{ $role }}</div>
        @endforeach
    @endforeach

    @if ($people === [])
        <div class="abs" style="top: {{ $marginTop + 60 }}pt; left: {{ $marginSide }}pt; font-size: 9pt;">Aún no hay personas acomodadas en el organigrama.</div>
    @endif
</body>
</html>
