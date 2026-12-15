<?php
/** Factura simplificada de la reserva. Los datos del emisor y del receptor se guardan en la solicitud/configuración. */
require_once __DIR__ . '/pdf.php';

function make_reservation_invoice_pdf(array $request, array $invoiceData): string {
    $issuer = is_array($invoiceData['issuer'] ?? null) ? $invoiceData['issuer'] : [];
    $recipient = is_array($invoiceData['recipient'] ?? null) ? $invoiceData['recipient'] : [];
    $number = trim((string)($invoiceData['invoice_number'] ?? ''));
    $issueDate = trim((string)($invoiceData['issue_date'] ?? ''));
    $eventDate = pdf_spanish_date((string)($request['wedding_date'] ?? ''));
    $couple = trim((string)($request['couple_name'] ?? ''));
    $venue = trim((string)($request['venue'] ?? ''));
    $base = max(0, (float)($invoiceData['reservation_base'] ?? 0));
    $vatRate = (float)($invoiceData['vat_rate'] ?? 21);
    $vat = max(0, (float)($invoiceData['reservation_vat'] ?? ($base * $vatRate / 100)));
    $total = max(0, (float)($invoiceData['reservation_total'] ?? ($base + $vat)));
    $reservationRate = (float)($invoiceData['reservation_rate'] ?? 20);
    $iban = trim((string)($issuer['iban'] ?? ''));
    $documentTitle = 'Factura de reserva '.$number.' - '.$couple;

    $issuerName = trim((string)($issuer['legal_name'] ?? ''));
    $issuerTaxId = trim((string)($issuer['tax_id'] ?? ''));
    $issuerAddress = trim((string)($issuer['address'] ?? ''));
    $issuerPostcode = trim((string)($issuer['postcode'] ?? ''));
    $issuerCity = trim((string)($issuer['city'] ?? ''));
    $issuerProvince = trim((string)($issuer['province'] ?? ''));
    $issuerCountry = trim((string)($issuer['country'] ?? 'España'));
    $issuerEmail = trim((string)($issuer['email'] ?? ''));
    $issuerPhone = trim((string)($issuer['phone'] ?? ''));

    $recipientName = trim((string)($recipient['legal_name'] ?? ''));
    $recipientTaxId = trim((string)($recipient['tax_id'] ?? ''));
    $recipientAddress = trim((string)($recipient['address'] ?? ''));
    $recipientPostcode = trim((string)($recipient['postcode'] ?? ''));
    $recipientCity = trim((string)($recipient['city'] ?? ''));
    $recipientProvince = trim((string)($recipient['province'] ?? ''));
    $recipientCountry = trim((string)($recipient['country'] ?? 'España'));

    $cmd = '';
    $cmd .= pdf_rect_cmd(0, 744, 595, 98, [0.075,0.082,0.090]);
    $cmd .= pdf_rect_cmd(0, 740, 595, 4, [0.85,0.66,0.31]);
    $cmd .= pdf_text_cmd(42, 803, 18, 'LA BANDA DEL TITANIC', 'F2', [0.96,0.95,0.91]);
    $cmd .= pdf_text_cmd(42, 782, 9, 'Banda de Versiones - Bodas & Eventos', 'F1', [0.83,0.81,0.76]);
    $cmd .= pdf_text_cmd(42, 758, 8, (string)($issuer['email'] ?? 'hola@labandadeltitanic.com'), 'F1', [0.83,0.81,0.76]);
    $cmd .= pdf_text_right_cmd(553, 808, 13, 'FACTURA', 'F2', [0.94,0.76,0.43]);
    $cmd .= pdf_text_right_cmd(553, 789, 10, 'Nº '.$number, 'F2', [0.96,0.95,0.91]);
    $cmd .= pdf_text_right_cmd(553, 773, 8, 'Fecha: '.$issueDate, 'F1', [0.83,0.81,0.76]);

    $cmd .= pdf_text_cmd(42, 711, 9, 'EMISOR', 'F2', [0.42,0.36,0.27]);
    $cmd .= pdf_text_cmd(315, 711, 9, 'CLIENTE', 'F2', [0.42,0.36,0.27]);
    $iy = 693;
    $cmd .= pdf_draw_width_wrapped_text($cmd, 42, $iy, 9, $issuerName, 235, 'F2', [0.12,0.13,0.14], 12);
    $iy -= 13;
    foreach (array_filter([
        'NIF/CIF: '.$issuerTaxId,
        $issuerAddress,
        trim($issuerPostcode.' '.$issuerCity),
        $issuerProvince,
        $issuerCountry,
        $issuerEmail,
        $issuerPhone
    ]) as $line) {
        $iy = pdf_draw_width_wrapped_text($cmd, 42, $iy, 8, $line, 235, 'F1', [0.30,0.31,0.32], 10);
    }

    $ry = 693;
    $cmd .= pdf_draw_width_wrapped_text($cmd, 315, $ry, 9, $recipientName, 238, 'F2', [0.12,0.13,0.14], 12);
    $ry -= 13;
    foreach (array_filter([
        'NIF/CIF: '.$recipientTaxId,
        $recipientAddress,
        trim($recipientPostcode.' '.$recipientCity),
        $recipientProvince,
        $recipientCountry
    ]) as $line) {
        $ry = pdf_draw_width_wrapped_text($cmd, 315, $ry, 8, $line, 238, 'F1', [0.30,0.31,0.32], 10);
    }

    $cmd .= pdf_line_cmd(42, 597, 553, 597, [0.84,0.67,0.35], 1.0);
    $cmd .= pdf_text_cmd(42, 578, 9, 'CONCEPTO', 'F2', [0.42,0.36,0.27]);
    $cmd .= pdf_text_right_cmd(553, 578, 9, 'BASE IMPONIBLE', 'F2', [0.42,0.36,0.27]);
    $cmd .= pdf_line_cmd(42, 568, 553, 568, [0.80,0.81,0.82], 0.7);
    $description = 'Reserva del '.number_format($reservationRate,0,',','.').'% para la actuación de La Banda del Titanic el '.$eventDate.' · '.$venue;
    $cmd .= pdf_draw_width_wrapped_text($cmd, 42, 546, 9, $description, 350, 'F1', [0.17,0.18,0.19], 12);
    $cmd .= pdf_text_right_cmd(553, 546, 9, pdf_money($base), 'F1', [0.17,0.18,0.19]);
    $cmd .= pdf_line_cmd(42, 520, 553, 520, [0.91,0.91,0.91], 0.35);

    $vatLabel = 'IVA ('.number_format($vatRate,0,',','.').'%)';
    $cmd .= pdf_rect_cmd(385, 397, 168, 91, [0.96,0.95,0.92]);
    $cmd .= pdf_text_cmd(397, 465, 9, 'Base imponible', 'F1', [0.12,0.13,0.14]);
    $cmd .= pdf_text_right_cmd(541, 465, 9, pdf_money($base), 'F1', [0.12,0.13,0.14]);
    $cmd .= pdf_text_cmd(397, 444, 9, $vatLabel, 'F1', [0.12,0.13,0.14]);
    $cmd .= pdf_text_right_cmd(541, 444, 9, pdf_money($vat), 'F1', [0.12,0.13,0.14]);
    $cmd .= pdf_line_cmd(397, 431, 541, 431, [0.78,0.70,0.55], 0.65);
    $cmd .= pdf_text_cmd(397, 411, 11, 'TOTAL', 'F2', [0.12,0.13,0.14]);
    $cmd .= pdf_text_right_cmd(541, 411, 11, pdf_money($total), 'F2', [0.12,0.13,0.14]);

    $cmd .= pdf_text_cmd(42, 472, 9, 'DATOS DE PAGO', 'F2', [0.42,0.36,0.27]);
    $cmd .= pdf_text_cmd(42, 451, 8, 'Forma de pago: transferencia bancaria', 'F1', [0.30,0.31,0.32]);
    if ($iban !== '') {
        $cmd .= pdf_text_cmd(42, 435, 8, 'IBAN: '.$iban, 'F2', [0.12,0.13,0.14]);
    }
    $cmd .= pdf_draw_width_wrapped_text($cmd, 42, 405, 8, 'La fecha quedará cerrada una vez que la reserva haya sido abonada y el ingreso verificado por La Banda del Titanic.', 300, 'F1', [0.40,0.41,0.42], 11);

    $cmd .= pdf_line_cmd(42, 70, 553, 70, [0.84,0.67,0.35], 0.8);
    $cmd .= pdf_text_cmd(42, 53, 7, 'La Banda del Titanic · hola@labandadeltitanic.com', 'F1', [0.43,0.44,0.45]);
    $cmd .= pdf_text_right_cmd(553, 53, 7, 'Factura de reserva', 'F1', [0.43,0.44,0.45]);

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
