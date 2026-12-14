<?php
require_once __DIR__ . '/pdf.php';

function default_email_templates(): array {
    return [
        'admin_new_request' => [
            'subject' => 'Nueva solicitud de presupuesto · {{nombre_pareja}}',
            'body' => "Ha llegado una nueva solicitud al configurador.\n\nSolicitud: #{{id_solicitud}}\nPareja: {{nombre_pareja}}\nEmail: {{email}}\nTeléfono: {{telefono}}\nFecha de la boda: {{fecha_boda}}\nLugar: {{lugar}}\nModalidad: {{modalidad}}\nInvitados: {{invitados}}\n\nAccede al área personal para revisar los datos y preparar el presupuesto:\n{{enlace_area_personal}}\n\nLa fecha no está reservada. La disponibilidad debe confirmarse manualmente."
        ],
        'budget_to_couple' => [
            'subject' => 'Vuestra propuesta · La Banda del Titanic',
            'body' => "Hola {{nombre_pareja}},\n\nMuchas gracias por contar con La Banda del Titanic para vuestra celebración.\n\nOs adjuntamos la propuesta personalizada para vuestra boda. En el documento encontraréis el detalle de los servicios y las condiciones económicas.\n\nCuando la hayáis revisado, podéis comunicarnos vuestra conformidad mediante el enlace incluido en este correo. La fecha no quedará reservada hasta que confirmemos la disponibilidad y completemos el proceso de reserva.\n\n¡Muchas gracias!\nLa Banda del Titanic"
        ],
        'availability_yes' => [
            'subject' => 'Disponibilidad para vuestra boda · La Banda del Titanic',
            'body' => "Hola {{nombre_pareja}},\n\n¡Buenas noticias! Tenemos disponibilidad para vuestra fecha, {{fecha_boda}}, en {{lugar}}.\n\nPara continuar con el proceso de reserva, necesitamos que nos facilitéis los datos de facturación a través del siguiente enlace:\n{{enlace_datos_facturacion}}\n\nLa reserva quedará formalizada cuando completemos los pasos y condiciones que os indicaremos.\n\nUn saludo,\nLa Banda del Titanic"
        ],
        'availability_no' => [
            'subject' => 'Disponibilidad para vuestra boda · La Banda del Titanic',
            'body' => "Hola {{nombre_pareja}},\n\nMuchas gracias por vuestro interés y por pensar en La Banda del Titanic.\n\nLamentablemente, no tenemos disponibilidad para vuestra fecha, {{fecha_boda}}. Sentimos no poder acompañaros en esta ocasión y os agradecemos mucho que hayáis contado con nosotros.\n\nUn abrazo,\nLa Banda del Titanic"
        ],
        'invoice_details' => [
            'subject' => 'Datos para la factura de reserva · La Banda del Titanic',
            'body' => "Hola {{nombre_pareja}},\n\nPara preparar la factura correspondiente a la reserva, necesitamos que completéis vuestros datos de facturación en este formulario seguro:\n{{enlace_datos_facturacion}}\n\nRevisaremos la información antes de emitir la factura.\n\nMuchas gracias,\nLa Banda del Titanic"
        ]
    ];
}

function get_email_templates(): array {
    $stored = db_setting('mail_templates', []);
    return array_replace_recursive(default_email_templates(), is_array($stored) ? $stored : []);
}

function render_email_template(string $template, array $variables): string {
    $replace = [];
    foreach ($variables as $key => $value) {
        $replace['{{' . $key . '}}'] = (string)$value;
    }
    return strtr($template, $replace);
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
function smtp_send_message(string $to, string $subject, string $body, string $replyTo = ''): bool {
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
        $headers .= "Content-Type: text/plain; charset=UTF-8\r\n";
        $headers .= "Content-Transfer-Encoding: 8bit\r\n\r\n";
        $normalizedBody = str_replace(["\r\n", "\r"], "\n", $body);
        $normalizedBody = str_replace("\n", "\r\n", $normalizedBody);
        $message = $headers . $normalizedBody . "\r\n";
        $message = preg_replace('/(^|\r\n)\./', '$1..', $message);
        fwrite($fp, $message . ".\r\n");
        smtp_expect($fp, [250]);
        smtp_cmd($fp, 'QUIT', [221]);
        return true;
    } finally {
        fclose($fp);
    }
}

function send_templated_email(string $templateKey, string $to, array $variables, array $overrides = []): bool {
    $templates = get_email_templates();
    $template = $templates[$templateKey] ?? null;
    if (!is_array($template)) throw new RuntimeException('No se encuentra la plantilla de correo solicitada.');
    $subjectTemplate = (string)($overrides['subject'] ?? $template['subject'] ?? '');
    $bodyTemplate = (string)($overrides['body'] ?? $template['body'] ?? '');
    return smtp_send_message(
        $to,
        render_email_template($subjectTemplate, $variables),
        render_email_template($bodyTemplate, $variables),
        (string)($variables['email'] ?? '')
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
        'fecha_boda' => $r['wedding_date'] ?? '',
        'lugar' => $r['venue'] ?? '',
        'modalidad' => $r['performance'] ?? '',
        'invitados' => $r['guests'] ?? '',
        'enlace_area_personal' => rtrim((string)cfg('app_url', ''), '/') . '/'
    ];
    $to = (string)cfg('admin_email', cfg('mail_to', ''));
    return send_templated_email('admin_new_request', $to, $variables, $template);
}
