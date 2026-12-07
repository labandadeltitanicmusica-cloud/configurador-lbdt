<?php
require_once __DIR__ . '/pdf.php';
function smtp_read($fp): string { $out=''; while(($line=fgets($fp,515))!==false){$out.=$line;if(isset($line[3])&&$line[3]===' ')break;}return $out; }
function smtp_expect($fp,array $codes): string { $r=smtp_read($fp);$code=(int)substr($r,0,3);if(!in_array($code,$codes,true))throw new RuntimeException('Servidor de correo: '.trim($r));return $r; }
function smtp_cmd($fp,string $cmd,array $codes): string { fwrite($fp,$cmd."\r\n");return smtp_expect($fp,$codes); }
function smtp_send_request(array $r): void {
    $host=(string)cfg('smtp_host','');$user=(string)cfg('smtp_user','');$pass=(string)cfg('smtp_password','');
    if(!$host||!$user||!$pass||str_starts_with($pass,'PEGA_AQUI'))return;
    $port=(int)cfg('smtp_port',465);$secure=(bool)cfg('smtp_secure',true);$target=($secure?'ssl://':'tcp://').$host.':'.$port;
    $fp=stream_socket_client($target,$errno,$errstr,20,STREAM_CLIENT_CONNECT);if(!$fp)throw new RuntimeException('No se pudo conectar al servidor de correo: '.$errstr);stream_set_timeout($fp,20);
    try{
        smtp_expect($fp,[220]);smtp_cmd($fp,'EHLO configurador.labandadeltitanic.com',[250]);
        if(!$secure){smtp_cmd($fp,'STARTTLS',[220]);if(!stream_socket_enable_crypto($fp,true,STREAM_CRYPTO_METHOD_TLS_CLIENT))throw new RuntimeException('No se pudo activar TLS para el correo.');smtp_cmd($fp,'EHLO configurador.labandadeltitanic.com',[250]);}
        smtp_cmd($fp,'AUTH LOGIN',[334]);smtp_cmd($fp,base64_encode($user),[334]);smtp_cmd($fp,base64_encode($pass),[235]);
        $from=$user;if(preg_match('/<([^>]+)>/',(string)cfg('mail_from',''),$m))$from=$m[1];$to=(string)cfg('mail_to','');if(!$to)$to=(string)cfg('admin_email','');
        if(!filter_var($from,FILTER_VALIDATE_EMAIL)||!filter_var($to,FILTER_VALIDATE_EMAIL))throw new RuntimeException('Remitente o destinatario SMTP no válido.');
        smtp_cmd($fp,'MAIL FROM:<'.$from.'>',[250]);smtp_cmd($fp,'RCPT TO:<'.$to.'>',[250,251]);smtp_cmd($fp,'DATA',[354]);
        $boundary='lbdt_'.bin2hex(random_bytes(12));$subject='Nueva solicitud de presupuesto · '.($r['couple_name']??'La Banda del Titanic');$subject='=?UTF-8?B?'.base64_encode($subject).'?=';
        $body="Nueva solicitud #".$r['id']."\r\nPareja: ".$r['couple_name']."\r\nCorreo: ".$r['email']."\r\nTeléfono: ".$r['phone']."\r\nFecha: ".$r['wedding_date']."\r\nLugar: ".$r['venue']."\r\nModalidad: ".$r['performance']."\r\nInvitados: ".$r['guests']."\r\n\r\nConsulta todos los datos en el área personal. La disponibilidad debe confirmarse manualmente.";
        $pdf=make_budget_pdf($r,db_json($r['budget_json']??[]));$filename='Presupuesto-orientativo-'.$r['id'].'.pdf';
        $message="From: ".(string)cfg('mail_from',$from)."\r\nTo: $to\r\nReply-To: ".$r['email']."\r\nSubject: $subject\r\nMIME-Version: 1.0\r\nContent-Type: multipart/mixed; boundary=\"$boundary\"\r\n\r\n";
        $message.="--$boundary\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: 8bit\r\n\r\n".$body."\r\n\r\n";
        $message.="--$boundary\r\nContent-Type: application/pdf; name=\"$filename\"\r\nContent-Transfer-Encoding: base64\r\nContent-Disposition: attachment; filename=\"$filename\"\r\n\r\n".chunk_split(base64_encode($pdf))."\r\n--$boundary--\r\n";
        fwrite($fp,str_replace(["\r\n.","\n."],["\r\n..","\n.."],$message)."\r\n.\r\n");smtp_expect($fp,[250]);smtp_cmd($fp,'QUIT',[221]);
    }finally{fclose($fp);}
}