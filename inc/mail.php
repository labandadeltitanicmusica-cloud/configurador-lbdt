<?php
require_once __DIR__ . '/pdf.php';

function default_email_templates(): array {
    return [
        'admin_new_request' => [
            'subject' => 'Música. {{nombre_pareja}} - {{fecha_boda}}, {{provincia}}',
            'body' => "Ha llegado una nueva solicitud al configurador.\n\nSolicitud: #{{id_solicitud}}\nPareja: {{nombre_pareja}}\nEmail: {{email}}\nTeléfono: {{telefono}}\nFecha de la boda: {{fecha_boda}}\nLugar: {{lugar}}\nModalidad: {{modalidad}}\nInvitados: {{invitados}}\n\nAccede al área personal para revisar los datos y preparar el presupuesto:\n{{enlace_area_personal}}\n\nLa fecha no está reservada. La disponibilidad debe confirmarse manualmente."
        ],
        'request_received' => [
            'subject' => 'Hemos recibido vuestra solicitud · La Banda del Titanic',
            'body' => "Hola {{nombre_pareja}},\n\n¡Gracias por pensar en La Banda del Titanic para vuestra celebración! Hemos recibido correctamente vuestra solicitud para el {{fecha_boda}} en {{lugar}}.\n\nVamos a revisar los detalles y comprobar nuestra disponibilidad. Os responderemos personalmente. Este mensaje no es un presupuesto ni supone la reserva de la fecha.\n\nPodéis consultar el estado de vuestra solicitud desde este enlace privado:\n{{enlace_portal}}\n\nUn saludo,\nLa Banda del Titanic"
        ],
        'portal_quote_accepted_admin' => [
            'subject' => 'Presupuesto aceptado · {{nombre_pareja}} · {{fecha_boda}}',
            'body' => "La pareja ha aceptado el presupuesto.\n\nSolicitud: #{{id_solicitud}}\nPareja: {{nombre_pareja}}\nFecha: {{fecha_boda}}\nLugar: {{lugar}}\n\nDebes volver a comprobar personalmente la disponibilidad antes de confirmar la fecha y solicitar los datos de facturación.\n\nÁrea personal: {{enlace_area_personal}}"
        ],
        'portal_quote_rejected_admin' => [
            'subject' => 'Presupuesto rechazado · {{nombre_pareja}} · {{fecha_boda}}',
            'body' => "La pareja ha rechazado el presupuesto.\n\nSolicitud: #{{id_solicitud}}\nPareja: {{nombre_pareja}}\nFecha: {{fecha_boda}}\nLugar: {{lugar}}\n\nEl expediente queda marcado como rechazado.\n\nÁrea personal: {{enlace_area_personal}}"
        ],
        'budget_to_couple' => [
            'subject' => 'Vuestro presupuesto · La Banda del Titanic',
            'body' => "Hola {{nombre_pareja}},\n\nMuchas gracias por contar con La Banda del Titanic para vuestra celebración.\n\nOs adjuntamos el presupuesto personalizado para vuestra boda. Podéis consultar el documento y comunicar vuestra aceptación o rechazo desde vuestro espacio privado:\n{{enlace_portal}}\n\nEste presupuesto tiene una duración de 30 días desde su emisión. La fecha no quedará reservada hasta que confirmemos de nuevo la disponibilidad y se complete el proceso de reserva.\n\n¡Muchas gracias!\nLa Banda del Titanic"
        ],
        'availability_yes' => [
            'subject' => 'Disponibilidad confirmada para vuestra boda · La Banda del Titanic',
            'body' => "Hola {{nombre_pareja}},\n\n¡Buenas noticias! Después de volver a comprobar nuestra agenda, seguimos teniendo disponibilidad para vuestra fecha, {{fecha_boda}}, en {{lugar}}.\n\nPara continuar con la reserva, necesitamos que completéis vuestros datos de facturación desde vuestro espacio privado:\n{{enlace_portal}}\n\nLa fecha quedará cerrada cuando recibamos y verifiquemos el pago de la reserva.\n\nUn saludo,\nLa Banda del Titanic"
        ],
        'availability_no' => [
            'subject' => 'Disponibilidad para vuestra boda · La Banda del Titanic',
            'body' => "Hola {{nombre_pareja}},\n\nMuchas gracias por vuestro interés y por pensar en La Banda del Titanic.\n\nLamentablemente, no tenemos disponibilidad para vuestra fecha, {{fecha_boda}}. Sentimos no poder acompañaros en esta ocasión y os agradecemos mucho que hayáis contado con nosotros.\n\nUn abrazo,\nLa Banda del Titanic"
        ],
        'availability_no_after_acceptance' => [
            'subject' => 'Actualización sobre la disponibilidad de vuestra boda · La Banda del Titanic',
            'body' => "Hola {{nombre_pareja}},\n\nMuchas gracias por vuestra aceptación del presupuesto. Al volver a comprobar nuestra agenda, lamentablemente la fecha ya no está disponible. Sentimos mucho no poder acompañaros en esta ocasión.\n\nOs agradecemos de verdad que hayáis contado con La Banda del Titanic.\n\nUn abrazo,\nLa Banda del Titanic"
        ],
        'portal_billing_received_admin' => [
            'subject' => 'Datos de facturación recibidos · {{nombre_pareja}} · {{fecha_boda}}',
            'body' => "La pareja ha completado los datos de facturación.\n\nSolicitud: #{{id_solicitud}}\nPareja: {{nombre_pareja}}\nFecha: {{fecha_boda}}\nNombre o razón social: {{billing_legal_name}}\nNIF/CIF: {{billing_tax_id}}\nDirección: {{billing_address}}\nCódigo postal: {{billing_postcode}}\nLocalidad: {{billing_city}}\nProvincia: {{billing_province}}\nPaís: {{billing_country}}\n\nRevisa estos datos y prepara la factura de la reserva.\nÁrea personal: {{enlace_area_personal}}"
        ],
        'reservation_invoice_to_couple' => [
            'subject' => 'Factura de reserva nº {{numero_factura}} · La Banda del Titanic',
            'body' => "Hola {{nombre_pareja}},\n\nOs adjuntamos la factura correspondiente a la reserva de vuestra fecha, {{fecha_boda}}.\n\nImporte de la reserva: {{total_reserva}}\nNúmero de factura: {{numero_factura}}\n\nPodéis consultar la factura y aportar el justificante de transferencia desde vuestro espacio privado:\n{{enlace_portal}}\n\nIBAN para la transferencia: {{iban}}\n\nLa fecha quedará cerrada cuando comprobemos que el importe se ha recibido correctamente en nuestra cuenta.\n\nMuchas gracias,\nLa Banda del Titanic"
        ],
        'payment_proof_rejected_to_couple' => [
            'subject' => 'Necesitamos revisar el justificante de la reserva · La Banda del Titanic',
            'body' => "Hola {{nombre_pareja}},\n\nHemos revisado el justificante que nos habéis enviado, pero necesitamos que nos facilitéis uno nuevo o una aclaración.\n\nMotivo: {{motivo}}\n\nPodéis volver a subirlo desde vuestro espacio privado:\n{{enlace_portal}}\n\nLa reserva todavía no está confirmada; os avisaremos cuando podamos verificar el ingreso.\n\nUn saludo,\nLa Banda del Titanic"
        ],
        'reservation_confirmed_repertoire' => [
            'subject' => '¡Reserva confirmada! · La Banda del Titanic',
            'body' => "Hola {{nombre_pareja}},\n\n¡Ya hemos recibido correctamente el importe de la reserva y vuestra fecha queda cerrada! Muchas gracias por confiar en La Banda del Titanic.\n\nAhora podéis empezar a preparar el repertorio desde vuestro espacio privado:\n{{enlace_portal}}\n\n{{indicaciones_repertorio}}\n\n¡Tenemos muchas ganas de acompañaros en vuestro gran día!\nLa Banda del Titanic"
        ],
        'repertoire_received_admin' => [
            'subject' => 'Selección de repertorio recibida · {{nombre_pareja}} · {{fecha_boda}}',
            'body' => "La pareja ha enviado o actualizado su selección de repertorio.\n\nSolicitud: #{{id_solicitud}}\nPareja: {{nombre_pareja}}\nFecha: {{fecha_boda}}\n\nCanciones seleccionadas:\n{{canciones_seleccionadas}}\n\nObservaciones:\n{{observaciones}}\n\nRevisa la selección desde el área personal:\n{{enlace_area_personal}}"
        ],
        'portal_payment_proof_received_admin' => [
            'subject' => 'Justificante de reserva recibido · {{nombre_pareja}} · {{fecha_boda}}',
            'body' => "La pareja ha subido un justificante de transferencia para la reserva.\n\nSolicitud: #{{id_solicitud}}\nPareja: {{nombre_pareja}}\nFecha: {{fecha_boda}}\nFactura: {{numero_factura}}\nImporte de reserva: {{total_reserva}}\nArchivo: {{nombre_archivo}}\n\nComprueba el ingreso real en la cuenta bancaria antes de marcar la reserva como cobrada.\nÁrea personal: {{enlace_area_personal}}"
        ],
        'invoice_details' => [
            'subject' => 'Datos para la factura de reserva · La Banda del Titanic',
            'body' => "Hola {{nombre_pareja}},\n\nPara preparar la factura correspondiente a la reserva, necesitamos que completéis vuestros datos de facturación en este formulario seguro:\n{{enlace_datos_facturacion}}\n\nRevisaremos la información antes de emitir la factura.\n\nMuchas gracias,\nLa Banda del Titanic"
        ]
    ];
}

function get_email_templates(): array {
    $defaults = default_email_templates();
    $stored = db_setting('mail_templates', []);
    $templates = array_replace_recursive($defaults, is_array($stored) ? $stored : []);
    // Actualiza el asunto inicial antiguo sin sobrescribir una personalización del administrador.
    if (($templates['admin_new_request']['subject'] ?? '') === 'Nueva solicitud de presupuesto · {{nombre_pareja}}') {
        $templates['admin_new_request']['subject'] = $defaults['admin_new_request']['subject'];
    }
    return $templates;
}

function render_email_template(string $template, array $variables): string {
    $replace = [];
    foreach ($variables as $key => $value) {
        $replace['{{' . $key . '}}'] = (string)$value;
    }
    return strtr($template, $replace);
}


function lbdt_format_date($date): string {
    try { return (new DateTimeImmutable((string)$date))->format('d/m/Y'); }
    catch (Throwable $e) { return (string)$date; }
}
function lbdt_province_from_venue(string $venue): string {
    $known = [
        'A Coruña','Álava','Albacete','Alicante','Almería','Asturias','Ávila','Badajoz','Barcelona',
        'Bizkaia','Burgos','Cáceres','Cádiz','Cantabria','Castellón','Ciudad Real','Córdoba','Cuenca',
        'Gipuzkoa','Girona','Granada','Guadalajara','Huelva','Huesca','Illes Balears','Jaén','La Rioja',
        'Las Palmas','León','Lleida','Lugo','Madrid','Málaga','Murcia','Navarra','Ourense','Palencia',
        'Pontevedra','Salamanca','Santa Cruz de Tenerife','Segovia','Sevilla','Soria','Tarragona',
        'Teruel','Toledo','Valencia','Valladolid','Zamora','Zaragoza','Ceuta','Melilla'
    ];
    $haystack = function_exists('mb_strtolower') ? mb_strtolower($venue, 'UTF-8') : strtolower($venue);
    foreach ($known as $province) {
        $position = function_exists('mb_stripos')
            ? mb_stripos($haystack, $province, 0, 'UTF-8')
            : stripos($haystack, $province);
        if ($position !== false) return $province;
    }
    $parts = array_values(array_filter(array_map('trim', explode(',', $venue))));
    while ($parts) {
        $last = (string)end($parts);
        $lastLower = function_exists('mb_strtolower') ? mb_strtolower($last, 'UTF-8') : strtolower($last);
        if (!in_array($lastLower, ['españa','spain','es'], true)) break;
        array_pop($parts);
    }
    return $parts ? (string)end($parts) : 'Provincia por confirmar';
}

function smtp_read($fp): string {
    $out = '';
    while (($line = fgets($fp, 515)) !== false) {
        $out .= $line;
        if (isset($line[3]) && $line[3] === ' ') break;
    }
    return $out;
}
function smtp_expect($fp, array $codes): string {
    $r = smtp_read($fp);
    $code = (int)substr($r, 0, 3);
    if (!in_array($code, $codes, true)) throw new RuntimeException('Servidor de correo: ' . trim($r));
    return $r;
}
function smtp_cmd($fp, string $cmd, array $codes): string {
    fwrite($fp, $cmd . "\r\n");
    return smtp_expect($fp, $codes);
}

/**
 * Envía un mensaje de texto sin adjuntos.
 * Los mensajes a las parejas se activarán en la fase de aprobación del presupuesto.
 */
function smtp_send_message(string $to, string $subject, string $body, string $replyTo = '', array $attachments = []): bool {
    $host = (string)cfg('smtp_host', '');
    $user = (string)cfg('smtp_user', '');
    $pass = (string)cfg('smtp_password', '');
    if (!$host || !$user || !$pass || str_starts_with($pass, 'PEGA_AQUI')) return false;

    $from = $user;
    if (preg_match('/<([^>]+)>/', (string)cfg('mail_from', ''), $m)) $from = $m[1];
    if (!filter_var($from, FILTER_VALIDATE_EMAIL) || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
        throw new RuntimeException('Remitente o destinatario SMTP no válido.');
    }
    if ($replyTo && !filter_var($replyTo, FILTER_VALIDATE_EMAIL)) $replyTo = '';

    $port = (int)cfg('smtp_port', 465);
    $secure = (bool)cfg('smtp_secure', true);
    $target = ($secure ? 'ssl://' : 'tcp://') . $host . ':' . $port;
    $fp = stream_socket_client($target, $errno, $errstr, 20, STREAM_CLIENT_CONNECT);
    if (!$fp) throw new RuntimeException('No se pudo conectar al servidor de correo: ' . $errstr);
    stream_set_timeout($fp, 20);

    try {
        smtp_expect($fp, [220]);
        smtp_cmd($fp, 'EHLO configurador.labandadeltitanic.com', [250]);
        if (!$secure) {
            smtp_cmd($fp, 'STARTTLS', [220]);
            if (!stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                throw new RuntimeException('No se pudo activar TLS para el correo.');
            }
            smtp_cmd($fp, 'EHLO configurador.labandadeltitanic.com', [250]);
        }
        smtp_cmd($fp, 'AUTH LOGIN', [334]);
        smtp_cmd($fp, base64_encode($user), [334]);
        smtp_cmd($fp, base64_encode($pass), [235]);
        smtp_cmd($fp, 'MAIL FROM:<' . $from . '>', [250]);
        smtp_cmd($fp, 'RCPT TO:<' . $to . '>', [250, 251]);
        smtp_cmd($fp, 'DATA', [354]);

        $safeSubject = trim(str_replace(["\r", "\n"], '', $subject));
        $encodedSubject = '=?UTF-8?B?' . base64_encode($safeSubject) . '?=';
        $headers = "From: " . (string)cfg('mail_from', $from) . "\r\n";
        $headers .= "To: " . $to . "\r\n";
        if ($replyTo) $headers .= "Reply-To: " . $replyTo . "\r\n";
        $headers .= "Subject: " . $encodedSubject . "\r\n";
        $headers .= "MIME-Version: 1.0\r\n";
        $normalizedBody = str_replace(["\r\n", "\r"], "\n", $body);
        $normalizedBody = str_replace("\n", "\r\n", $normalizedBody);
        if ($attachments) {
            $boundary = '=_LBDT_' . bin2hex(random_bytes(12));
            $headers .= 'Content-Type: multipart/mixed; boundary="' . $boundary . '"' . "\r\n\r\n";
            $message = '--' . $boundary . "\r\n";
            $message .= "Content-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: 8bit\r\n\r\n";
            $message .= $normalizedBody . "\r\n";
            foreach ($attachments as $attachment) {
                $filename = (string)($attachment['filename'] ?? 'documento.pdf');
                $asciiFilename = function_exists('iconv') ? iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $filename) : $filename;
                $asciiFilename = preg_replace('/[^A-Za-z0-9._-]/', '_', (string)$asciiFilename);
                $mime = (string)($attachment['mime'] ?? 'application/octet-stream');
                $content = (string)($attachment['content'] ?? '');
                $message .= '--' . $boundary . "\r\n";
                $message .= 'Content-Type: ' . $mime . '; name="' . $asciiFilename . '"' . "\r\n";
                $message .= "Content-Transfer-Encoding: base64\r\n";
                $message .= 'Content-Disposition: attachment; filename="' . $asciiFilename . '"' . "\r\n\r\n";
                $message .= chunk_split(base64_encode($content), 76, "\r\n") . "\r\n";
            }
            $message .= '--' . $boundary . "--\r\n";
        } else {
            $headers .= "Content-Type: text/plain; charset=UTF-8\r\n";
            $headers .= "Content-Transfer-Encoding: 8bit\r\n\r\n";
            $message = $normalizedBody . "\r\n";
        }
        $message = $headers . $message;
        $message = preg_replace('/(^|\r\n)\./', '$1..', $message);
        fwrite($fp, $message . ".\r\n");
        smtp_expect($fp, [250]);
        smtp_cmd($fp, 'QUIT', [221]);
        return true;
    } finally {
        fclose($fp);
    }
}

function send_templated_email(string $templateKey, string $to, array $variables, array $overrides = [], array $attachments = []): bool {
    $templates = get_email_templates();
    $template = $templates[$templateKey] ?? null;
    if (!is_array($template)) throw new RuntimeException('No se encuentra la plantilla de correo solicitada.');
    $subjectTemplate = (string)($overrides['subject'] ?? $template['subject'] ?? '');
    $bodyTemplate = (string)($overrides['body'] ?? $template['body'] ?? '');
    return smtp_send_message(
        $to,
        render_email_template($subjectTemplate, $variables),
        render_email_template($bodyTemplate, $variables),
        (string)($variables['email'] ?? ''),
        $attachments
    );
}

function smtp_send_request(array $r): bool {
    $templates = get_email_templates();
    $template = $templates['admin_new_request'];
    $variables = [
        'id_solicitud' => $r['id'] ?? '',
        'nombre_pareja' => $r['couple_name'] ?? '',
        'email' => $r['email'] ?? '',
        'telefono' => $r['phone'] ?? '',
        'fecha_boda' => lbdt_format_date($r['wedding_date'] ?? ''),
        'provincia' => lbdt_province_from_venue((string)($r['venue'] ?? '')),
        'lugar' => $r['venue'] ?? '',
        'modalidad' => $r['performance'] ?? '',
        'invitados' => $r['guests'] ?? '',
        'enlace_area_personal' => rtrim((string)cfg('app_url', ''), '/') . '/'
    ];
    $to = (string)cfg('admin_email', cfg('mail_to', ''));
    return send_templated_email('admin_new_request', $to, $variables, $template);
}
