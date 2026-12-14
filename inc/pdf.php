<?php
/** PDF sencillo de propuesta (no es factura fiscal), sin dependencias externas. */
function pdf_text(string $text): string {
    $text = str_replace(["\r", "\n", "\t"], ' ', $text);
    if (function_exists('iconv')) $text = iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $text) ?: $text;
    return str_replace(['\\','(',')'], ['\\\\','\\(','\\)'], $text);
}
function make_budget_pdf(array $request, array $budget): string {
    $money = fn($n) => number_format((float)$n, 2, ',', '.') . " EUR";
    $base = max(0, (float)($budget['base'] ?? ((float)($budget['band']??0)+(float)($budget['sound']??0)+(float)($budget['travel']??0)+(float)($budget['log']??0)+(float)($budget['diet']??0)+(float)($budget['hotel']??0)+(float)($budget['extras']??0)-(float)($budget['discount']??0))));
    $vatRate=(float)($budget['vatRate']??21); $vat=$base*$vatRate/100; $total=$base+$vat; $deposit=$total*((float)($budget['depositRate']??20)/100);
    $distanceKm=(float)($request['distance_km']??($budget['km']??0));
    $lines=[
        ['LA BANDA DEL TITANIC',true],['PROPUESTA DE PRESUPUESTO · NO ES FACTURA FISCAL',false],['',false],
        ['Pareja: '.($request['couple_name']??''),false],['Fecha: '.substr((string)($request['wedding_date']??''),0,10),false],
        ['Celebracion: '.($request['venue']??''),false],['Actuacion: '.($request['performance']??''),false],['',false],
        ['CONCEPTO                                      IMPORTE',true],
        ['Banda de versiones                        '.$money($budget['band']??0),false],
        ['Sonido e iluminacion                      '.$money($budget['sound']??0),false],
        ['Desplazamiento                            '.$money($budget['travel']??0),false],
        ['Distancia calculada por Google Maps: '.number_format($distanceKm,2,',','.').' km por carretera desde Plaza de Castilla (solo ida)',false],
        ['Logistica                                  '.$money($budget['log']??0),false],
        ['Dietas                                     '.$money($budget['diet']??0),false],
        ['Alojamiento                                '.$money($budget['hotel']??0),false],
        ['Extras                                     '.$money($budget['extras']??0),false],
        ['Descuento                                 -'.$money($budget['discount']??0),false],['',false],
        ['Base imponible                            '.$money($base),true],['IVA ('.number_format($vatRate,2,',','.').' %)                          '.$money($vat),false],
        ['TOTAL                                      '.$money($total),true],
        ['Anticipo orientativo (20 % IVA incluido)   '.$money($deposit),true],['',false],
        ['La fecha no queda reservada hasta que La Banda del Titanic confirme',false],
        ['personalmente la disponibilidad y la pareja acepte la propuesta.',false],['',false],
        ['La Banda del Titanic · Desarrollado por Guille Manzanares',false],
    ];
    $content="BT\n/F1 17 Tf\n50 790 Td\n";
    $first=true;
    foreach($lines as [$line,$bold]){
        if($first){$first=false;}else{$content.="0 -25 Td\n";}
        $content.=($bold?"/F2 10 Tf\n":"/F1 10 Tf\n").'('.pdf_text($line).") Tj\n";
    }
    $content.="ET\n";
    $objects=[];
    $objects[]='<< /Type /Catalog /Pages 2 0 R >>';
    $objects[]='<< /Type /Pages /Kids [3 0 R] /Count 1 >>';
    $objects[]='<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 4 0 R /F2 5 0 R >> >> /Contents 6 0 R >>';
    $objects[]='<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
    $objects[]='<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';
    $objects[]='<< /Length '.strlen($content)." >>\nstream\n".$content."endstream";
    $pdf="%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";$offsets=[0];
    foreach($objects as $i=>$obj){$offsets[]=strlen($pdf);$pdf.=($i+1)." 0 obj\n".$obj."\nendobj\n";}
    $xref=strlen($pdf);$pdf.="xref\n0 ".(count($objects)+1)."\n0000000000 65535 f \n";
    for($i=1;$i<count($offsets);$i++)$pdf.=sprintf('%010d 00000 n ', $offsets[$i])."\n";
    $pdf.="trailer\n<< /Size ".(count($objects)+1)." /Root 1 0 R >>\nstartxref\n$xref\n%%EOF";
    return $pdf;
}