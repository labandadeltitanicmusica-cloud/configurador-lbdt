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
    // Usa las métricas de Helvetica (incluidas las mayúsculas de IMPORTE) para alinear por el borde real.
    $textWidth = pdf_text_width_points($text, $size);
    return pdf_text_cmd($rightX - $textWidth, $y, $size, $text, $font, $rgb);
}
function pdf_wrapped_lines(string $text, int $maxChars=78): array {
    $text = trim(preg_replace('/\s+/', ' ', $text));
    if ($text === '') return [];
    return explode("\n", wordwrap($text, $maxChars, "\n", true));
}
function pdf_helvetica_width_units(string $text): int {
    static $widths = [
        32=>278,33=>278,34=>355,35=>556,36=>556,37=>889,38=>667,39=>191,40=>333,41=>333,
        42=>389,43=>584,44=>278,45=>333,46=>278,47=>278,
        48=>556,49=>556,50=>556,51=>556,52=>556,53=>556,54=>556,55=>556,56=>556,57=>556,
        58=>278,59=>278,60=>584,61=>584,62=>584,63=>556,64=>1015,
        65=>667,66=>667,67=>722,68=>722,69=>667,70=>611,71=>778,72=>722,73=>278,74=>500,
        75=>667,76=>556,77=>833,78=>722,79=>778,80=>667,81=>778,82=>722,83=>667,84=>611,
        85=>722,86=>667,87=>944,88=>667,89=>667,90=>611,
        91=>278,92=>278,93=>278,94=>469,95=>556,96=>333,
        97=>556,98=>556,99=>500,100=>556,101=>556,102=>278,103=>556,104=>556,105=>222,106=>222,
        107=>500,108=>222,109=>833,110=>556,111=>556,112=>556,113=>556,114=>333,115=>500,116=>278,
        117=>556,118=>500,119=>722,120=>500,121=>500,122=>500,123=>334,124=>260,125=>334,126=>584
    ];
    $encoded = $text;
    if (function_exists('iconv')) {
        $converted = iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $text);
        if ($converted !== false) $encoded = $converted;
    }
    $sum = 0;
    for ($i=0; $i<strlen($encoded); $i++) {
        $code = ord($encoded[$i]);
        $sum += $widths[$code] ?? 556;
    }
    return $sum;
}
function pdf_text_width_points(string $text, int $size): float {
    return pdf_helvetica_width_units($text) * $size / 1000;
}
function pdf_wrap_to_width(string $text, float $maxWidth, int $size): array {
    $words = preg_split('/\\s+/', trim(preg_replace('/\\s+/', ' ', $text))) ?: [];
    $lines = [];
    $line = '';
    foreach ($words as $word) {
        $candidate = $line === '' ? $word : $line.' '.$word;
        if ($line !== '' && pdf_text_width_points($candidate, $size) > $maxWidth) {
            $lines[] = $line;
            $line = $word;
        } else {
            $line = $candidate;
        }
    }
    if ($line !== '') $lines[] = $line;
    return $lines;
}
function pdf_justified_line_cmd(
    float $x, float $y, float $width, int $size, string $text,
    string $font='F1', array $rgb=[0.12,0.13,0.14]
): string {
    $encoded = $text;
    if (function_exists('iconv')) {
        $converted = iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $text);
        if ($converted !== false) $encoded = $converted;
    }
    $spaces = substr_count($encoded, ' ');
    if ($spaces < 1) return pdf_text_cmd($x, $y, $size, $text, $font, $rgb);
    $wordSpace = max(0, ($width - pdf_text_width_points($text, $size)) / $spaces);
    return sprintf(
        "BT /%s %d Tf %.3f Tw %.3f %.3f %.3f rg 1 0 0 1 %.2f %.2f Tm (%s) Tj 0 Tw ET\n",
        $font, $size, $wordSpace, $rgb[0], $rgb[1], $rgb[2], $x, $y, pdf_text($text)
    );
}
function pdf_draw_justified_paragraph(
    string &$cmd, float $x, float $y, int $size, string $text,
    float $width, string $font='F1', array $rgb=[0.12,0.13,0.14],
    float $leading=10, bool $justifyLastLine=false
): float {
    $lines = pdf_wrap_to_width($text, $width, $size);
    $last = count($lines) - 1;
    foreach ($lines as $index => $line) {
        if ($justifyLastLine || $index < $last) {
            $cmd .= pdf_justified_line_cmd($x, $y, $width, $size, $line, $font, $rgb);
        } else {
            $cmd .= pdf_text_cmd($x, $y, $size, $line, $font, $rgb);
        }
        $y -= $leading;
    }
    return $y;
}

function pdf_draw_width_wrapped_text(
    string &$cmd, float $x, float $y, int $size, string $text,
    float $width, string $font='F1', array $rgb=[0.30,0.31,0.32],
    float $leading=12
): float {
    foreach (pdf_wrap_to_width($text, $width, $size) as $line) {
        $cmd .= pdf_text_cmd($x, $y, $size, $line, $font, $rgb);
        $y -= $leading;
    }
    return $y;
}
function pdf_request_form_data(array $request): array {
    $form = $request['form_json'] ?? [];
    if (is_string($form)) {
        $decoded = json_decode($form, true);
        $form = is_array($decoded) ? $decoded : [];
    }
    return is_array($form) ? $form : [];
}
function pdf_selected_extra_items(array $request, array $budget): array {
    $form = pdf_request_form_data($request);
    $selectedText = trim((string)($form['Extras seleccionados'] ?? ''));
    if ($selectedText === '' || $selectedText === 'No se requieren') return [];

    // Prioriza la copia de precios guardada al recibir la solicitud.
    $snapshot = $budget['extra_items'] ?? ($form['Detalle de extras'] ?? []);
    $items = [];
    if (is_array($snapshot)) {
        foreach ($snapshot as $extra) {
            if (!is_array($extra)) continue;
            $name = trim((string)($extra['name'] ?? $extra[0] ?? ''));
            if ($name === '') continue;
            $price = max(0, (float)($extra['price'] ?? $extra[1] ?? 0));
            $items[] = [$name, $price];
        }
    }
    if ($items) {
        $sum = array_sum(array_map(static fn($item) => (float)$item[1], $items));
        $total = (float)($budget['extras'] ?? 0);
        if ($total > 0 && abs($total - $sum) > 0.009) {
            $items[] = ['Ajuste de extras', $total - $sum];
        }
        return $items;
    }

    // Compatibilidad con solicitudes anteriores: recuperar precios desde Extras.
    $selectedNames = array_values(array_filter(array_map('trim', explode(',', $selectedText))));
    $available = function_exists('db_setting') ? (db_setting('ui_extras', []) ?: []) : [];
    $sum = 0.0;
    foreach ($available as $extra) {
        $name = trim((string)($extra['name'] ?? ''));
        if ($name !== '' && in_array($name, $selectedNames, true)) {
            $price = max(0, (float)($extra['price'] ?? 0));
            $items[] = [$name, $price];
            $sum += $price;
        }
    }
    $total = (float)($budget['extras'] ?? 0);
    if (!$items) return [[$selectedText, $total]];

    // En solicitudes antiguas el agregado pudo guardarse a cero aunque existan tarifas.
    if ($total <= 0 && $sum > 0) return $items;
    $difference = $total - $sum;
    if (abs($difference) > 0.009) $items[] = ['Ajuste de extras', $difference];
    return $items;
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

function pdf_draw_labeled_detail(
    string &$cmd, float $x, float $y, int $size, string $label, string $value,
    float $maxWidth=511, float $leading=14
): float {
    // La etiqueta va en negrita; el valor conserva Helvetica normal.
    $labelWidth = pdf_text_width_points($label, $size) + 6.5;
    $cmd .= pdf_text_cmd($x, $y, $size, $label, 'F2', [0.12,0.13,0.14]);
    $valueLines = pdf_wrap_to_width($value, max(40, $maxWidth - $labelWidth), $size);
    if (!$valueLines) $valueLines = ['—'];
    $cmd .= pdf_text_cmd($x + $labelWidth, $y, $size, $valueLines[0], 'F1', [0.12,0.13,0.14]);
    for ($i = 1; $i < count($valueLines); $i++) {
        $cmd .= pdf_text_cmd($x, $y - ($leading * $i), $size, $valueLines[$i], 'F1', [0.12,0.13,0.14]);
    }
    return $y - ($leading * count($valueLines));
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
    $extraItems = pdf_selected_extra_items($request, $budget);
    $savedExtras = (float)($budget['extras'] ?? 0);
    if ($savedExtras <= 0 && $extraItems) {
        $inferredExtras = array_sum(array_map(static fn($item) => (float)($item[1] ?? 0), $extraItems));
        if ($inferredExtras > 0) {
            $budget['extras'] = $inferredExtras;
            if (isset($budget['base']) && is_numeric($budget['base'])) {
                $budget['base'] = (float)$budget['base'] + $inferredExtras;
            }
        }
    }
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
    $issueDateRaw = trim((string)($budget['pdfCreatedAt'] ?? ''));
    try {
        $issueDate = (new DateTimeImmutable($issueDateRaw ?: 'now', new DateTimeZone('Europe/Madrid')))->format('d/m/Y');
    } catch (Throwable $e) {
        $issueDate = (new DateTimeImmutable('now', new DateTimeZone('Europe/Madrid')))->format('d/m/Y');
    }
    $formData = pdf_request_form_data($request);
    $guestCount = (int)($request['guests'] ?? ($formData['Invitados'] ?? 0));
    $spaceType = trim((string)($request['space_type'] ?? ($formData['Tipo de espacio'] ?? '')));
    $spaceLabel = stripos($spaceType, 'exterior') === 0 ? 'Exterior' : 'Interior';
    $documentTitle = 'Presupuesto para '.$couple.' - '.$date;

    $cmd = '';
    // Cabecera corporativa.
    $cmd .= pdf_rect_cmd(0, 744, 595, 98, [0.075,0.082,0.090]);
    $cmd .= pdf_rect_cmd(0, 740, 595, 4, [0.85,0.66,0.31]);
    $cmd .= pdf_text_cmd(42, 803, 18, 'LA BANDA DEL TITANIC', 'F2', [0.96,0.95,0.91]);
    $cmd .= pdf_text_cmd(42, 782, 9, 'Banda de Versiones - Bodas & Eventos', 'F1', [0.83,0.81,0.76]);
    $cmd .= pdf_text_cmd(42, 758, 8, 'hola@labandadeltitanic.com', 'F1', [0.83,0.81,0.76]);
    $cmd .= pdf_text_right_cmd(553, 808, 11, 'PRESUPUESTO #'.$requestId, 'F2', [0.94,0.76,0.43]);
    $cmd .= pdf_text_right_cmd(553, 793, 7, 'Fecha de elaboración: '.$issueDate, 'F1', [0.83,0.81,0.76]);

    // Datos de la celebración: todos los campos mantienen el mismo interlineado.
    $detailY = 708;
    $detailY = pdf_draw_wrapped_text($cmd, 42, $detailY, 15, $couple, 'F2', [0.12,0.13,0.14], 66, 18);
    $detailY -= 1;
    // Etiquetas en negrita y valores en regular, con 14 pt exactos entre líneas.
    $timeValue = ($interventionTime !== '' ? $interventionTime : '—').'*';
    $detailRows = [
        ['Fecha:', $date],
        ['Lugar:', $venue],
        ['Actuación:', $performance],
        ['Hora:', $timeValue]
    ];
    foreach ($detailRows as [$detailLabel, $detailValue]) {
        $detailY = pdf_draw_labeled_detail($cmd, 42, $detailY, 9, $detailLabel, $detailValue, 511, 14);
    }
    $timeLabel = 'Hora:';
    $timeNotice = 'Horario aproximado en base a los horarios proporcionados, pendiente de confirmación exacta.';
    $timeNoticeX = 42 + pdf_text_width_points($timeLabel, 9) + 4 + pdf_text_width_points($timeValue, 9) + 8;
    // Recupera la línea base de Hora para mantener el aviso en esa misma línea.
    $detailY += 14;
    $cmd .= pdf_text_cmd($timeNoticeX, $detailY + 1, 7, $timeNotice, 'F1', [0.40,0.41,0.42]);
    $detailY -= 19;
    $cmd .= pdf_line_cmd(42, $detailY, 553, $detailY, [0.84,0.67,0.35], 1.1);

    // Presupuesto en cinco partidas principales.
    $tableY = $detailY - 22;
    $cmd .= pdf_text_cmd(42, $tableY, 9, 'CONCEPTO', 'F2', [0.42,0.36,0.27]);
    $cmd .= pdf_text_right_cmd(553, $tableY, 9, 'IMPORTE', 'F2', [0.42,0.36,0.27]);
    $cmd .= pdf_line_cmd(42, $tableY-9, 553, $tableY-9, [0.80,0.81,0.82], 0.7);
    $y = $tableY - 29;

    // 1. Banda de Versiones.
    $cmd .= pdf_text_cmd(42, $y, 9, 'Banda de Versiones', 'F1', [0.17,0.18,0.19]);
    $cmd .= pdf_text_right_cmd(553, $y, 9, pdf_money($budget['band'] ?? 0), 'F1', [0.17,0.18,0.19]);
    $cmd .= pdf_line_cmd(42, $y-7, 553, $y-7, [0.91,0.91,0.91], 0.35);
    $y -= 22;

    // 2. Equipos de Sonido e Iluminación.
    $soundLabel = 'Equipos de Sonido & Iluminación - '.$guestCount.' invitados · '.$spaceLabel;
    $soundNextY = pdf_draw_wrapped_text($cmd, 42, $y, 9, $soundLabel, 'F1', [0.17,0.18,0.19], 100, 12);
    $cmd .= pdf_text_right_cmd(553, $y, 9, pdf_money($budget['sound'] ?? 0), 'F1', [0.17,0.18,0.19]);
    $cmd .= pdf_line_cmd(42, $soundNextY+3, 553, $soundNextY+3, [0.91,0.91,0.91], 0.35);
    $y = $soundNextY - 12;

    // 3. Gastos Directos, con el desglose de sus cuatro conceptos.
    $cmd .= pdf_text_cmd(42, $y, 9, 'Gastos Directos', 'F1', [0.17,0.18,0.19]);
    $cmd .= pdf_text_right_cmd(553, $y, 9, pdf_money($directExpenses), 'F1', [0.17,0.18,0.19]);
    $y -= 18;
    $directItems = [
        ['Desplazamiento', (float)($budget['travel'] ?? 0)],
        ['Logística', (float)($budget['log'] ?? 0)],
        ['Alojamiento', (float)($budget['hotel'] ?? 0)],
        ['Dietas', (float)($budget['diet'] ?? 0)]
    ];
    foreach ($directItems as [$label, $amount]) {
        $cmd .= pdf_text_cmd(55, $y, 7, $label, 'F1', [0.40,0.41,0.42]);
        $cmd .= pdf_text_right_cmd(553, $y, 7, pdf_money($amount), 'F1', [0.40,0.41,0.42]);
        $y -= 12;
    }
    $cmd .= pdf_line_cmd(42, $y+4, 553, $y+4, [0.91,0.91,0.91], 0.35);
    $y -= 12;

    // 4. Extras: desglose de los seleccionados cuando los haya.
    $cmd .= pdf_text_cmd(42, $y, 9, 'Extras', 'F1', [0.17,0.18,0.19]);
    $cmd .= pdf_text_right_cmd(553, $y, 9, pdf_money($budget['extras'] ?? 0), 'F1', [0.17,0.18,0.19]);
    $y -= 16;
    foreach ($extraItems as [$extraName, $extraPrice]) {
        $cmd .= pdf_text_cmd(55, $y, 7, (string)$extraName, 'F1', [0.40,0.41,0.42]);
        $cmd .= pdf_text_right_cmd(553, $y, 7, pdf_money($extraPrice), 'F1', [0.40,0.41,0.42]);
        $y -= 12;
    }
    $cmd .= pdf_line_cmd(42, $y+4, 553, $y+4, [0.91,0.91,0.91], 0.35);
    $y -= 10;

    // 5. Descuento por reserva anticipada: explicación en la misma línea.
    $discountLabel = 'Descuento*';
    $discountValue = $discount > 0 ? '-'.pdf_money($discount) : pdf_money(0);
    $cmd .= pdf_text_cmd(42, $y, 9, $discountLabel, 'F1', [0.17,0.18,0.19]);
    $discountNotice = '-10% en el precio de la Banda de Versiones realizando la reserva con más de 6 meses de antelación.';
    $discountNoticeX = 42 + pdf_text_width_points($discountLabel, 9) + 7;
    $cmd .= pdf_text_cmd($discountNoticeX, $y + 1, 7, $discountNotice, 'F1', [0.40,0.41,0.42]);
    $cmd .= pdf_text_right_cmd(553, $y, 9, $discountValue, 'F1', [0.17,0.18,0.19]);
    $y -= 14;

    // Resumen económico.
    $cmd .= pdf_rect_cmd(420, $y-80, 141, 82, [0.96,0.95,0.92]);
    $cmd .= pdf_text_cmd(430, $y-17, 9, 'Base imponible', 'F1', [0.12,0.13,0.14]);
    $cmd .= pdf_text_right_cmd(553, $y-17, 9, pdf_money($base), 'F1', [0.12,0.13,0.14]);
    $cmd .= pdf_text_cmd(430, $y-36, 9, 'IVA ('.number_format($vatRate,0,',','.').'%)', 'F1', [0.12,0.13,0.14]);
    $cmd .= pdf_text_right_cmd(553, $y-36, 9, pdf_money($vat), 'F1', [0.12,0.13,0.14]);
    $cmd .= pdf_line_cmd(430, $y-46, 553, $y-46, [0.78,0.70,0.55], 0.65);
    $cmd .= pdf_text_cmd(430, $y-65, 11, 'TOTAL', 'F2', [0.28,0.22,0.13]);
    $cmd .= pdf_text_right_cmd(553, $y-65, 11, pdf_money($total), 'F2', [0.28,0.22,0.13]);

    // Reserva: texto y desglose del importe de reserva.
    $reserveY = $y - 215;
    $cmd .= pdf_line_cmd(42, $reserveY+128, 553, $reserveY+128, [0.84,0.67,0.35], 1.1);
    $cmd .= pdf_text_cmd(42, $reserveY+109, 9, 'RESERVA', 'F2', [0.42,0.36,0.27]);
    $reservationText = 'Para formalizar la reserva de la fecha será necesario abonar el '.number_format($depositRate,0).' % tras la comprobación de la disponibilidad por nuestra parte y emisión de la factura correspondiente.';
    pdf_draw_width_wrapped_text($cmd, 42, $reserveY+89, 8, $reservationText, 511, 'F1', [0.30,0.31,0.32], 12);
    $vatLabel = 'IVA ('.number_format($vatRate,0,',','.').'%)';
    $cmd .= pdf_text_cmd(430, $reserveY+58, 9, 'Base imponible', 'F1', [0.12,0.13,0.14]);
    $cmd .= pdf_text_right_cmd(553, $reserveY+58, 9, pdf_money($depositBase), 'F1', [0.12,0.13,0.14]);
    $cmd .= pdf_text_cmd(430, $reserveY+42, 9, $vatLabel, 'F1', [0.12,0.13,0.14]);
    $cmd .= pdf_text_right_cmd(553, $reserveY+42, 9, pdf_money($depositVat), 'F1', [0.12,0.13,0.14]);
    $cmd .= pdf_line_cmd(430, $reserveY+32, 553, $reserveY+32, [0.78,0.70,0.55], 0.65);
    $cmd .= pdf_text_cmd(430, $reserveY+18, 11, 'TOTAL', 'F2', [0.12,0.13,0.14]);
    $cmd .= pdf_text_right_cmd(553, $reserveY+18, 11, pdf_money($depositTotal), 'F2', [0.12,0.13,0.14]);

    // Condiciones de pago y reserva.
    $footerY = 83;
    $cmd .= pdf_text_cmd(42, $footerY, 7, 'El 80% restante será abonado la semana previa a la fecha.', 'F1', [0.30,0.31,0.32]);
    $footerY -= 10;
    $cmd .= pdf_text_cmd(42, $footerY, 7, 'Este presupuesto tiene una duración de 30 días desde su emisión.', 'F1', [0.30,0.31,0.32]);
    $footerY -= 10;
    $footerText = 'La fecha no quedará reservada hasta confirmar personalmente la disponibilidad, emitir la factura correspondiente y recibir el justificante del pago de la misma.';
    $footerY = pdf_draw_width_wrapped_text($cmd, 42, $footerY, 7, $footerText, 511, 'F1', [0.30,0.31,0.32], 9);
    $cmd .= pdf_line_cmd(42, 38, 553, 38, [0.84,0.67,0.35], 0.8);
    $cmd .= pdf_text_cmd(42, 23, 7, 'La Banda del Titanic', 'F1', [0.43,0.44,0.45]);
    $cmd .= pdf_text_right_cmd(553, 23, 7, 'Solicitud de presupuesto', 'F1', [0.43,0.44,0.45]);

    $objects = [];
    $objects[] = '<< /Type /Catalog /Pages 2 0 R >>';
    $objects[] = '<< /Type /Pages /Kids [3 0 R] /Count 1 >>';
    $objects[] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 4 0 R /F2 5 0 R >> >> /Contents 7 0 R >>';
    $objects[] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
    $objects[] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';
    $objects[] = '<< /Title ('.pdf_text($documentTitle).') /Author (La Banda del Titanic) /Creator (La Banda del Titanic) >>';
    $objects[] = '<< /Length '.strlen($cmd).">>\nstream\n".$cmd."endstream";
    $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
    $offsets = [0];
    foreach ($objects as $i => $obj) {
        $offsets[] = strlen($pdf);
        $pdf .= ($i+1)." 0 obj\n".$obj."\nendobj\n";
    }
    $xref = strlen($pdf);
    $pdf .= "xref\n0 ".(count($objects)+1)."\n0000000000 65535 f \n";
    for ($i=1; $i<count($offsets); $i++) $pdf .= sprintf('%010d 00000 n ', $offsets[$i])."\n";
    $pdf .= "trailer\n<< /Size ".(count($objects)+1)." /Root 1 0 R /Info 6 0 R >>\nstartxref\n".$xref."\n%%EOF";
    return $pdf;
}
