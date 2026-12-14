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
function pdf_text_right_cmd(float $rightX, float $y, int $size, string $text, string $font='F1', array $rgb=[0.12,0.13,0.14]): string {
    // Ancho aproximado de los caracteres usados en importes Helvetica/Helvetica-Bold.
    $widths = [
        '0'=>556,'1'=>556,'2'=>556,'3'=>556,'4'=>556,'5'=>556,'6'=>556,'7'=>556,'8'=>556,'9'=>556,
        ','=>278,'.'=>278,' '=>278,'€'=>556,'-'=>333
    ];
    $encoded = $text;
    if (function_exists('iconv')) {
        $converted = iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $text);
        if ($converted !== false) $encoded = $converted;
    }
    $units = 0;
    $chars = preg_split('//u', $encoded, -1, PREG_SPLIT_NO_EMPTY);
    if ($chars === false) $chars = str_split($encoded);
    foreach ($chars as $char) $units += $widths[$char] ?? 556;
    $textWidth = ($units / 1000) * $size;
    return pdf_text_cmd($rightX - $textWidth, $y, $size, $text, $font, $rgb);
}
function pdf_wrapped_lines(string $text, int $maxChars=78): array {
    $text = trim(preg_replace('/\s+/', ' ', $text));
    if ($text === '') return [];
    return explode("\n", wordwrap($text, $maxChars, "\n", true));
}
function pdf_draw_wrapped_text(
    string &$cmd,
    float $x,
    float $y,
    int $size,
    string $text,
    string $font='F1',
    array $rgb=[0.12,0.13,0.14],
    int $maxChars=90,
    float $leading=12
): float {
    foreach (pdf_wrapped_lines($text, $maxChars) as $line) {
        $cmd .= pdf_text_cmd($x, $y, $size, $line, $font, $rgb);
        $y -= $leading;
    }
    return $y;
}
function pdf_spanish_date(string $value): string {
    if (trim($value) === '') return '—';
    try {
        $date = new DateTimeImmutable($value);
    } catch (Throwable $e) {
        return $value;
    }
    $months = [
        1=>'enero', 2=>'febrero', 3=>'marzo', 4=>'abril',
        5=>'mayo', 6=>'junio', 7=>'julio', 8=>'agosto',
        9=>'septiembre', 10=>'octubre', 11=>'noviembre', 12=>'diciembre'
    ];
    return (int)$date->format('j').' de '.$months[(int)$date->format('n')].' de '.$date->format('Y');
}
function make_budget_pdf(array $request, array $budget): string {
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

    $directExpenses =
        (float)($budget['travel'] ?? 0) +
        (float)($budget['log'] ?? 0) +
        (float)($budget['hotel'] ?? 0) +
        (float)($budget['diet'] ?? 0);
    $discount = max(0, (float)($budget['discount'] ?? 0));
    $date = pdf_spanish_date((string)($request['wedding_date'] ?? ''));
    $couple = trim((string)($request['couple_name'] ?? ''));
    $venue = trim((string)($request['venue'] ?? ''));
    $performance = trim((string)($request['performance'] ?? ''));
    $interventionTime = trim((string)($request['intervention_time'] ?? ''));
    $requestId = (string)($request['id'] ?? '');

    $cmd = '';
    // Cabecera corporativa.
    $cmd .= pdf_rect_cmd(0, 744, 595, 98, [0.075,0.082,0.090]);
    $cmd .= pdf_rect_cmd(0, 740, 595, 4, [0.85,0.66,0.31]);
    $cmd .= pdf_text_cmd(42, 803, 18, 'LA BANDA DEL TITANIC', 'F2', [0.96,0.95,0.91]);
    $cmd .= pdf_text_cmd(42, 782, 9, 'Banda de Versiones - Bodas & Eventos', 'F1', [0.83,0.81,0.76]);
    $cmd .= pdf_text_cmd(405, 803, 11, 'PRESUPUESTO #'.$requestId, 'F2', [0.94,0.76,0.43]);

    // Datos de la celebración.
    $detailY = 708;
    $detailY = pdf_draw_wrapped_text($cmd, 42, $detailY, 15, $couple, 'F2', [0.12,0.13,0.14], 66, 18);
    $detailY -= 1;
    $cmd .= pdf_text_cmd(42, $detailY, 9, 'Fecha: '.$date, 'F1');
    $detailY -= 16;
    $detailY = pdf_draw_wrapped_text($cmd, 42, $detailY, 9, 'Lugar: '.$venue, 'F1', [0.12,0.13,0.14], 94, 12);
    $detailY -= 1;
    $detailY = pdf_draw_wrapped_text($cmd, 42, $detailY, 9, 'Actuación: '.$performance, 'F1', [0.12,0.13,0.14], 94, 12);
    $detailY = pdf_draw_wrapped_text($cmd, 42, $detailY, 9, 'Hora: '.($interventionTime !== '' ? $interventionTime : '—').'*', 'F1', [0.12,0.13,0.14], 94, 12);
    $detailY -= 1;
    $detailY = pdf_draw_wrapped_text(
        $cmd, 52, $detailY, 8,
        '* Horario aproximado en base a los horarios proporcionados, pendiente de confirmación exacta.',
        'F1', [0.40,0.41,0.42], 112, 10
    );
    $detailY -= 5;
    $cmd .= pdf_line_cmd(42, $detailY, 553, $detailY, [0.84,0.67,0.35], 1.1);

    // Presupuesto en cinco partidas principales.
    $tableY = $detailY - 22;
    $cmd .= pdf_text_cmd(42, $tableY, 9, 'CONCEPTO', 'F2', [0.42,0.36,0.27]);
    $cmd .= pdf_text_cmd(462, $tableY, 9, 'IMPORTE', 'F2', [0.42,0.36,0.27]);
    $cmd .= pdf_line_cmd(42, $tableY-9, 553, $tableY-9, [0.80,0.81,0.82], 0.7);
    $y = $tableY - 29;

    // 1. Banda de Versiones.
    $cmd .= pdf_text_cmd(42, $y, 9, 'Banda de Versiones', 'F1', [0.17,0.18,0.19]);
    $cmd .= pdf_text_right_cmd(553, $y, 9, pdf_money($budget['band'] ?? 0), 'F1', [0.17,0.18,0.19]);
    $cmd .= pdf_line_cmd(42, $y-7, 553, $y-7, [0.91,0.91,0.91], 0.35);
    $y -= 22;

    // 2. Equipos de Sonido e Iluminación.
    $cmd .= pdf_text_cmd(42, $y, 9, 'Equipos de Sonido & Iluminación', 'F1', [0.17,0.18,0.19]);
    $cmd .= pdf_text_right_cmd(553, $y, 9, pdf_money($budget['sound'] ?? 0), 'F1', [0.17,0.18,0.19]);
    $cmd .= pdf_line_cmd(42, $y-7, 553, $y-7, [0.91,0.91,0.91], 0.35);
    $y -= 22;

    // 3. Gastos Directos, con el desglose de sus cuatro conceptos.
    $cmd .= pdf_text_cmd(42, $y, 9, 'Gastos Directos', 'F2', [0.17,0.18,0.19]);
    $cmd .= pdf_text_right_cmd(553, $y, 9, pdf_money($directExpenses), 'F2', [0.17,0.18,0.19]);
    $y -= 18;
    $directItems = [
        ['Desplazamiento', (float)($budget['travel'] ?? 0)],
        ['Logística', (float)($budget['log'] ?? 0)],
        ['Alojamiento', (float)($budget['hotel'] ?? 0)],
        ['Dietas', (float)($budget['diet'] ?? 0)]
    ];
    foreach ($directItems as [$label, $amount]) {
        $cmd .= pdf_text_cmd(55, $y, 8, $label, 'F1', [0.40,0.41,0.42]);
        $cmd .= pdf_text_right_cmd(553, $y, 8, pdf_money($amount), 'F1', [0.40,0.41,0.42]);
        $y -= 14;
    }
    $cmd .= pdf_line_cmd(42, $y+4, 553, $y+4, [0.91,0.91,0.91], 0.35);
    $y -= 12;

    // 4. Extras.
    $cmd .= pdf_text_cmd(42, $y, 9, 'Extras', 'F1', [0.17,0.18,0.19]);
    $cmd .= pdf_text_right_cmd(553, $y, 9, pdf_money($budget['extras'] ?? 0), 'F1', [0.17,0.18,0.19]);
    $cmd .= pdf_line_cmd(42, $y-7, 553, $y-7, [0.91,0.91,0.91], 0.35);
    $y -= 22;

    // 5. Descuento por reserva anticipada: detalle pequeño solo cuando se aplica.
    $discountLabel = $discount > 0 ? 'Descuento*' : 'Descuento';
    $discountValue = $discount > 0 ? '-'.pdf_money($discount) : pdf_money(0);
    $cmd .= pdf_text_cmd(42, $y, 9, $discountLabel, 'F1', [0.17,0.18,0.19]);
    $cmd .= pdf_text_right_cmd(553, $y, 9, $discountValue, 'F1', [0.17,0.18,0.19]);
    $y -= 14;
    $y = pdf_draw_wrapped_text(
        $cmd, 52, $y, 7,
        '* -10% en el precio de la Banda de Versiones realizando la reserva con más de 6 meses de antelación.',
        'F1', [0.40,0.41,0.42], 65, 9
    );
    // Separación visual para que la nota no invada el recuadro de totales.
    $y -= 12;

    // Resumen económico.
    $cmd .= pdf_rect_cmd(345, $y-72, 208, 82, [0.96,0.95,0.92]);
    $cmd .= pdf_text_cmd(358, $y-9, 9, 'Base imponible', 'F2', [0.12,0.13,0.14]);
    $cmd .= pdf_text_right_cmd(540, $y-9, 9, pdf_money($base), 'F2', [0.12,0.13,0.14]);
    $cmd .= pdf_text_cmd(358, $y-28, 9, 'IVA ('.number_format($vatRate,2,',','.').' %)', 'F1');
    $cmd .= pdf_text_right_cmd(540, $y-28, 9, pdf_money($vat), 'F1');
    $cmd .= pdf_line_cmd(358, $y-38, 540, $y-38, [0.78,0.70,0.55], 0.65);
    $cmd .= pdf_text_cmd(358, $y-57, 11, 'TOTAL', 'F2', [0.28,0.22,0.13]);
    $cmd .= pdf_text_right_cmd(540, $y-57, 11, pdf_money($total), 'F2', [0.28,0.22,0.13]);

    // Reserva: texto y anticipo desglosado en blanco.
    $reserveY = $y - 215;
    $cmd .= pdf_rect_cmd(42, $reserveY, 511, 132, [0.12,0.13,0.14]);
    $cmd .= pdf_rect_cmd(42, $reserveY+128, 511, 4, [0.85,0.66,0.31]);
    $cmd .= pdf_text_cmd(57, $reserveY+109, 11, 'RESERVA', 'F2', [0.95,0.78,0.48]);
    $reservationText = 'Para la reserva de la fecha será necesario realizar un anticipo del '.number_format($depositRate,0).' % tras la comprobación de la disponibilidad de la fecha por nuestra parte y emisión de la factura correspondiente.';
    pdf_draw_wrapped_text($cmd, 57, $reserveY+89, 8, $reservationText, 'F1', [0.95,0.94,0.91], 104, 11);
    $cmd .= pdf_text_cmd(57, $reserveY+53, 8, 'Base del anticipo', 'F1', [0.95,0.94,0.91]);\n    $cmd .= pdf_text_right_cmd(538, $reserveY+53, 8, pdf_money($depositBase), 'F1', [0.95,0.94,0.91]);
    $cmd .= pdf_text_cmd(57, $reserveY+39, 8, 'IVA del anticipo', 'F1', [0.95,0.94,0.91]);\n    $cmd .= pdf_text_right_cmd(538, $reserveY+39, 8, pdf_money($depositVat), 'F1', [0.95,0.94,0.91]);
    $cmd .= pdf_text_cmd(57, $reserveY+23, 9, 'Total del anticipo', 'F2', [0.95,0.94,0.91]);\n    $cmd .= pdf_text_right_cmd(538, $reserveY+23, 9, pdf_money($depositTotal), 'F2', [0.95,0.94,0.91]);

    // Condiciones de pago y reserva.
    $footerY = $reserveY - 25;
    $cmd .= pdf_text_cmd(42, $footerY, 8, 'El 80 % restante será abonado la semana previa a la fecha.', 'F1', [0.30,0.31,0.32]);
    $footerY -= 15;
    $footerY = pdf_draw_wrapped_text(
        $cmd, 42, $footerY, 8,
        'La fecha no quedará reservada hasta confirmar personalmente la disponibilidad, emitir la factura correspondiente y recibir el justificante del pago de la misma.',
        'F1', [0.30,0.31,0.32], 112, 10
    );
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
