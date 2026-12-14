<?php
/** Generador de propuestas PDF con identidad visual de La Banda del Titanic. */
function pdf_text(string $text): string {
    $text = str_replace(["\r", "\n", "\t"], ' ', $text);
    if (function_exists('iconv')) {
        $converted = iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $text);
        if ($converted !== false) $text = $converted;
    }
    return str_replace(['\\','(',')'], ['\\\\','\\(','\\)'], $text);
}
function pdf_money($value): string {
    return number_format((float)$value, 2, ',', '.') . " €";
}
function pdf_text_cmd(float $x, float $y, int $size, string $text, string $font='F1', array $rgb=[0.12,0.13,0.14]): string {
    return sprintf(
        "BT /%s %d Tf %.3f %.3f %.3f rg 1 0 0 1 %.2f %.2f Tm (%s) Tj ET\n",
        $font, $size, $rgb[0], $rgb[1], $rgb[2], $x, $y, pdf_text($text)
    );
}
function pdf_rect_cmd(float $x, float $y, float $w, float $h, array $rgb): string {
    return sprintf("q %.3f %.3f %.3f rg %.2f %.2f %.2f %.2f re f Q\n", $rgb[0], $rgb[1], $rgb[2], $x, $y, $w, $h);
}
function pdf_line_cmd(float $x1, float $y1, float $x2, float $y2, array $rgb=[0.82,0.83,0.84], float $width=0.6): string {
    return sprintf("q %.3f %.3f %.3f RG %.2f w %.2f %.2f m %.2f %.2f l S Q\n", $rgb[0], $rgb[1], $rgb[2], $width, $x1, $y1, $x2, $y2);
}
function pdf_wrapped_lines(string $text, int $maxChars=78): array {
    $text = trim(preg_replace('/\s+/', ' ', $text));
    if ($text === '') return [];
    return explode("\n", wordwrap($text, $maxChars, "\n", true));
}
function make_budget_pdf(array $request, array $budget): string {
    $money = 'pdf_money';
    $base = max(0, (float)($budget['base'] ?? (
        (float)($budget['band']??0)+(float)($budget['sound']??0)+(float)($budget['travel']??0)+
        (float)($budget['log']??0)+(float)($budget['diet']??0)+(float)($budget['hotel']??0)+
        (float)($budget['extras']??0)-(float)($budget['discount']??0)
    )));
    $vatRate = (float)($budget['vatRate'] ?? 21);
    $vat = $base * $vatRate / 100;
    $total = $base + $vat;
    $depositRate = (float)($budget['depositRate'] ?? 20);
    $depositBase = $base * $depositRate / 100;
    $depositVat = $depositBase * $vatRate / 100;
    $depositTotal = $depositBase + $depositVat;
    $balanceBase = max(0, $base - $depositBase);
    $balanceVat = max(0, $vat - $depositVat);
    $balanceTotal = $balanceBase + $balanceVat;
    $distanceKm = (float)($request['distance_km'] ?? ($budget['km'] ?? 0));
    $date = (string)($request['wedding_date'] ?? '');
    try { $date = (new DateTimeImmutable($date))->format('d/m/Y'); } catch (Throwable $e) {}

    $cmd = '';
    // Cabecera corporativa.
    $cmd .= pdf_rect_cmd(0, 744, 595, 98, [0.075,0.082,0.090]);
    $cmd .= pdf_rect_cmd(0, 740, 595, 4, [0.85,0.66,0.31]);
    $cmd .= pdf_text_cmd(42, 803, 18, 'LA BANDA DEL TITANIC', 'F2', [0.96,0.95,0.91]);
    $cmd .= pdf_text_cmd(42, 782, 9, 'MUSICA EN DIRECTO PARA VUESTRO GRAN DIA', 'F1', [0.83,0.81,0.76]);
    $cmd .= pdf_text_cmd(405, 803, 11, 'PROPUESTA ECONOMICA', 'F2', [0.94,0.76,0.43]);
    $cmd .= pdf_text_cmd(405, 783, 8, 'PRESUPUESTO #'.(string)($request['id'] ?? ''), 'F1', [0.90,0.89,0.85]);

    $cmd .= pdf_text_cmd(42, 708, 15, 'Propuesta para '.(string)($request['couple_name'] ?? ''), 'F2', [0.12,0.13,0.14]);
    $cmd .= pdf_text_cmd(42, 686, 9, 'Fecha de celebracion: '.$date, 'F1');
    $cmd .= pdf_text_cmd(42, 670, 9, 'Lugar: '.(string)($request['venue'] ?? ''), 'F1');
    $cmd .= pdf_text_cmd(42, 654, 9, 'Actuacion: '.(string)($request['performance'] ?? '').' · Hora: '.(string)($request['intervention_time'] ?? '—'), 'F1');
    $cmd .= pdf_line_cmd(42, 638, 553, 638, [0.84,0.67,0.35], 1.1);

    // Tabla de partidas.
    $cmd .= pdf_text_cmd(42, 617, 9, 'CONCEPTO', 'F2', [0.42,0.36,0.27]);
    $cmd .= pdf_text_cmd(462, 617, 9, 'IMPORTE', 'F2', [0.42,0.36,0.27]);
    $cmd .= pdf_line_cmd(42, 608, 553, 608, [0.80,0.81,0.82], 0.7);
    $items = [
        ['Banda de versiones', (float)($budget['band'] ?? 0)],
        ['Equipos de sonido e iluminacion', (float)($budget['sound'] ?? 0)],
        ['Desplazamiento', (float)($budget['travel'] ?? 0)],
        ['Logistica', (float)($budget['log'] ?? 0)],
        ['Dietas', (float)($budget['diet'] ?? 0)],
        ['Alojamiento', (float)($budget['hotel'] ?? 0)],
        ['Extras', (float)($budget['extras'] ?? 0)]
    ];
    $y = 588;
    foreach ($items as [$label, $amount]) {
        $cmd .= pdf_text_cmd(42, $y, 9, $label, 'F1', [0.17,0.18,0.19]);
        $cmd .= pdf_text_cmd(462, $y, 9, $money($amount), 'F1', [0.17,0.18,0.19]);
        $cmd .= pdf_line_cmd(42, $y-7, 553, $y-7, [0.91,0.91,0.91], 0.35);
        $y -= 22;
        if ($label === 'Desplazamiento') {
            $distance = number_format($distanceKm, 2, ',', '.');
            $cmd .= pdf_text_cmd(52, $y, 7, 'Distancia calculada por Google Maps: '.$distance.' km por carretera desde Plaza de Castilla (solo ida).', 'F1', [0.40,0.41,0.42]);
            $y -= 18;
        }
    }
    if ((float)($budget['discount'] ?? 0) > 0) {
        $cmd .= pdf_text_cmd(42, $y, 9, 'Descuento', 'F1', [0.17,0.18,0.19]);
        $cmd .= pdf_text_cmd(462, $y, 9, '-'.$money((float)$budget['discount']), 'F1', [0.17,0.18,0.19]);
        $cmd .= pdf_line_cmd(42, $y-7, 553, $y-7, [0.91,0.91,0.91], 0.35);
        $y -= 24;
    }

    // Totales.
    $cmd .= pdf_rect_cmd(345, $y-70, 208, 82, [0.96,0.95,0.92]);
    $cmd .= pdf_text_cmd(358, $y-10, 9, 'Base imponible', 'F1');
    $cmd .= pdf_text_cmd(469, $y-10, 9, $money($base), 'F1');
    $cmd .= pdf_text_cmd(358, $y-29, 9, 'IVA ('.number_format($vatRate,2,',','.').' %)', 'F1');
    $cmd .= pdf_text_cmd(469, $y-29, 9, $money($vat), 'F1');
    $cmd .= pdf_line_cmd(358, $y-38, 540, $y-38, [0.78,0.70,0.55], 0.65);
    $cmd .= pdf_text_cmd(358, $y-57, 11, 'TOTAL', 'F2', [0.28,0.22,0.13]);
    $cmd .= pdf_text_cmd(469, $y-57, 11, $money($total), 'F2', [0.28,0.22,0.13]);

    // Anticipo separado: porcentaje de la base imponible + IVA aplicable.
    $boxY = $y - 166;
    $cmd .= pdf_rect_cmd(42, $boxY, 511, 76, [0.12,0.13,0.14]);
    $cmd .= pdf_rect_cmd(42, $boxY+72, 511, 4, [0.85,0.66,0.31]);
    $cmd .= pdf_text_cmd(57, $boxY+53, 10, 'ANTICIPO PARA LA RESERVA · '.number_format($depositRate,0).' % DE LA BASE IMPONIBLE', 'F2', [0.95,0.78,0.48]);
    $cmd .= pdf_text_cmd(57, $boxY+34, 8, 'Base del anticipo: '.$money($depositBase), 'F1', [0.95,0.94,0.91]);
    $cmd .= pdf_text_cmd(57, $boxY+18, 8, 'IVA del anticipo ('.number_format($vatRate,2,',','.').' %): '.$money($depositVat), 'F1', [0.95,0.94,0.91]);
    $cmd .= pdf_text_cmd(365, $boxY+27, 12, 'TOTAL: '.$money($depositTotal), 'F2', [0.95,0.78,0.48]);

    $footerY = max(48, $boxY - 38);
    $cmd .= pdf_text_cmd(42, $footerY, 8, 'El 80 % restante y su calendario de pago se trataran posteriormente de forma individual.', 'F1', [0.30,0.31,0.32]);
    $cmd .= pdf_text_cmd(42, $footerY-15, 8, 'La fecha no queda reservada hasta confirmar personalmente la disponibilidad y completar la reserva.', 'F1', [0.30,0.31,0.32]);
    $cmd .= pdf_line_cmd(42, 38, 553, 38, [0.84,0.67,0.35], 0.8);
    $cmd .= pdf_text_cmd(42, 23, 7, 'La Banda del Titanic · Desarrollado por Guille Manzanares', 'F1', [0.43,0.44,0.45]);

    $objects = [];
    $objects[] = '<< /Type /Catalog /Pages 2 0 R >>';
    $objects[] = '<< /Type /Pages /Kids [3 0 R] /Count 1 >>';
    $objects[] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 4 0 R /F2 5 0 R >> >> /Contents 6 0 R >>';
    $objects[] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
    $objects[] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';
    $objects[] = '<< /Length '.strlen($cmd)." >>\nstream\n".$cmd."endstream";
    $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
    $offsets = [0];
    foreach ($objects as $i => $obj) {
        $offsets[] = strlen($pdf);
        $pdf .= ($i+1)." 0 obj\n".$obj."\nendobj\n";
    }
    $xref = strlen($pdf);
    $pdf .= "xref\n0 ".(count($objects)+1)."\n0000000000 65535 f \n";
    for ($i=1; $i<count($offsets); $i++) $pdf .= sprintf('%010d 00000 n ', $offsets[$i])."\n";
    $pdf .= "trailer\n<< /Size ".(count($objects)+1)." /Root 1 0 R >>\nstartxref\n".$xref."\n%%EOF";
    return $pdf;
}
