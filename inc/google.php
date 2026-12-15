<?php
require_once __DIR__ . '/db.php';
function http_json(string $url, string $method='GET', array $headers=[], ?array $payload=null): array {
    $body=$payload===null?null:json_encode($payload,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    $headers[]='Accept: application/json'; if($body!==null)$headers[]='Content-Type: application/json';
    if(function_exists('curl_init')){
        $ch=curl_init($url);curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_CUSTOMREQUEST=>$method,CURLOPT_HTTPHEADER=>$headers,CURLOPT_TIMEOUT=>25]);if($body!==null)curl_setopt($ch,CURLOPT_POSTFIELDS,$body);$response=curl_exec($ch);$status=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);$err=curl_error($ch);curl_close($ch);if($response===false)throw new RuntimeException('Error de conexión externa: '.$err);return [$status,(string)$response];
    }
    $opts=['http'=>['method'=>$method,'header'=>implode("\r\n",$headers),'timeout'=>25,'ignore_errors'=>true]];if($body!==null)$opts['http']['content']=$body;$ctx=stream_context_create($opts);$response=file_get_contents($url,false,$ctx);$status=0;foreach($http_response_header??[] as $h)if(preg_match('/^HTTP\/\S+\s+(\d+)/',$h,$m))$status=(int)$m[1];return [$status,(string)$response];
}

function http_form(string $url, array $fields): array {
    $body=http_build_query($fields);$headers=['Content-Type: application/x-www-form-urlencoded','Accept: application/json'];
    if(function_exists('curl_init')){$ch=curl_init($url);curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>$body,CURLOPT_HTTPHEADER=>$headers,CURLOPT_TIMEOUT=>25]);$response=curl_exec($ch);$status=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);$err=curl_error($ch);curl_close($ch);if($response===false)throw new RuntimeException('Error al conectar con OAuth de Google: '.$err);return [$status,(string)$response];}
    $ctx=stream_context_create(['http'=>['method'=>'POST','header'=>implode("\r\n",$headers),'content'=>$body,'timeout'=>25,'ignore_errors'=>true]]);$response=file_get_contents($url,false,$ctx);$status=0;foreach($http_response_header??[] as $h)if(preg_match('/^HTTP\/\S+\s+(\d+)/',$h,$m))$status=(int)$m[1];return [$status,(string)$response];
}

function google_encrypt(array $tokens): string {
    $raw=base64_decode((string)cfg('google_token_encryption_key',''),true);if($raw===false||strlen($raw)!==32)throw new RuntimeException('La clave privada de cifrado de Google no es válida (debe ser base64 de 32 bytes).');
    $iv=random_bytes(12);$tag='';$cipher=openssl_encrypt(json_encode($tokens), 'aes-256-gcm',$raw,OPENSSL_RAW_DATA,$iv,$tag);if($cipher===false)throw new RuntimeException('No se pudieron cifrar las credenciales de Google.');return base64_encode($iv.$tag.$cipher);
}
function google_decrypt(string $encoded): array {
    $raw=base64_decode((string)cfg('google_token_encryption_key',''),true);$data=base64_decode($encoded,true);if($raw===false||strlen($raw)!==32||$data===false||strlen($data)<29)throw new RuntimeException('No se pueden descifrar las credenciales Google.');$plain=openssl_decrypt(substr($data,28),'aes-256-gcm',$raw,OPENSSL_RAW_DATA,substr($data,0,12),substr($data,12,16));$tokens=json_decode((string)$plain,true);if(!is_array($tokens))throw new RuntimeException('Las credenciales Google guardadas no son válidas.');return $tokens;
}
function google_store_tokens(array $tokens): void {
    $q=db()->prepare('SELECT encrypted_tokens FROM google_credentials WHERE id=1');$q->execute();$row=$q->fetch();$old=[];if($row){try{$old=google_decrypt($row['encrypted_tokens']);}catch(Throwable $e){error_log('Google token decrypt: '.$e->getMessage());}}
    $merged=array_merge($old,$tokens);$enc=google_encrypt($merged);$s=db()->prepare('INSERT INTO google_credentials(id,encrypted_tokens,connected_email) VALUES(1,?,?) ON DUPLICATE KEY UPDATE encrypted_tokens=VALUES(encrypted_tokens),connected_email=VALUES(connected_email),connected_at=NOW()');$s->execute([$enc,cfg('admin_email')]);
}
function google_tokens(): ?array { $q=db()->query('SELECT encrypted_tokens FROM google_credentials WHERE id=1');$r=$q->fetch();return $r?google_decrypt($r['encrypted_tokens']):null; }
function google_access_token(): string {
    $t=google_tokens();if(!$t||empty($t['access_token']))throw new RuntimeException('Google todavía no está conectado desde el área personal.');
    if(!empty($t['expires_at']) && (int)$t['expires_at']>time()+60)return $t['access_token'];
    if(empty($t['refresh_token']))return $t['access_token'];
    [$status,$raw]=http_form('https://oauth2.googleapis.com/token',['client_id'=>cfg('google_client_id'),'client_secret'=>cfg('google_client_secret'),'refresh_token'=>$t['refresh_token'],'grant_type'=>'refresh_token']);$d=json_decode($raw,true);if($status<200||$status>=300||empty($d['access_token']))throw new RuntimeException('No se pudo renovar la conexión de Google.');$t=array_merge($t,$d,['expires_at'=>time()+(int)($d['expires_in']??3600)]);google_store_tokens($t);return $t['access_token'];
}
function google_api(string $method,string $url,?array $payload=null): array {
    $token=google_access_token();[$status,$raw]=http_json($url,$method,['Authorization: Bearer '.$token],$payload);$data=json_decode($raw,true);if($status<200||$status>=300)throw new RuntimeException('Google API devolvió HTTP '.$status.': '.substr((string)($data['error']['message']??$raw),0,300));return is_array($data)?$data:[];
}
function google_save_oauth_code(string $code): void {
    [$status,$raw]=http_form('https://oauth2.googleapis.com/token',['code'=>$code,'client_id'=>cfg('google_client_id'),'client_secret'=>cfg('google_client_secret'),'redirect_uri'=>cfg('google_redirect_uri'),'grant_type'=>'authorization_code']);$d=json_decode($raw,true);if($status<200||$status>=300||empty($d['access_token']))throw new RuntimeException('Google no ha autorizado la conexión.');$d['expires_at']=time()+(int)($d['expires_in']??3600);google_store_tokens($d);
}
function google_resource_setup(): array {
    $root=(string)cfg('google_drive_root_folder_id','');
    if($root && !str_starts_with($root,'PEGA_AQUI')) {
        try { google_api('GET','https://www.googleapis.com/drive/v3/files/'.rawurlencode($root).'?fields=id,mimeType'); }
        catch(Throwable $e) { error_log('Carpeta raíz configurada no accesible con drive.file; se creará una carpeta propia de la aplicación.'); $root=''; }
    }
    if(!$root || str_starts_with($root,'PEGA_AQUI')) {
        $f=google_api('POST','https://www.googleapis.com/drive/v3/files?fields=id',['name'=>'LA BANDA DEL TITANIC · Configurador','mimeType'=>'application/vnd.google-apps.folder']);
        $root=$f['id']??'';db_put_setting('google_drive_root_folder_id',$root);
    }
    $sheet=(string)cfg('google_sheet_id','');
    if(!$sheet || str_starts_with($sheet,'PEGA_AQUI')) {
        $s=google_api('POST','https://sheets.googleapis.com/v4/spreadsheets',['properties'=>['title'=>'Gestión de eventos – La Banda del Titanic'],'sheets'=>[['properties'=>['title'=>'Solicitudes']],['properties'=>['title'=>'Presupuestos']],['properties'=>['title'=>'Reservas']],['properties'=>['title'=>'Pagos']],['properties'=>['title'=>'Facturas']],['properties'=>['title'=>'Configuración']]]]);
        $sheet=$s['spreadsheetId']??'';db_put_setting('google_sheet_id',$sheet);
    } else {
        $meta=google_api('GET','https://sheets.googleapis.com/v4/spreadsheets/'.rawurlencode($sheet).'?fields=sheets.properties');$existing=[];$requests=[];$first=$meta['sheets'][0]['properties']??null;
        foreach($meta['sheets']??[] as $sh){$pr=$sh['properties']??[];$existing[]=$pr['title']??'';}
        if($first && ($first['title']??'')!=='Solicitudes'){$requests[]=['updateSheetProperties'=>['properties'=>['sheetId'=>$first['sheetId'],'title'=>'Solicitudes'],'fields'=>'title']];$existing[]='Solicitudes';}
        foreach(['Solicitudes','Presupuestos','Reservas','Pagos','Facturas','Configuración'] as $title){if(!in_array($title,$existing,true))$requests[]=['addSheet'=>['properties'=>['title'=>$title]]];}
        if($requests)google_api('POST','https://sheets.googleapis.com/v4/spreadsheets/'.rawurlencode($sheet).':batchUpdate',['requests'=>$requests]);
    }
    if($sheet){google_api('PUT','https://sheets.googleapis.com/v4/spreadsheets/'.rawurlencode($sheet).'/values/'.rawurlencode('Solicitudes!A1:O1').'?valueInputOption=RAW',['values'=>[['ID','Recibida','Pareja','Email','Teléfono','Fecha boda','Hora ceremonia','Hora intervención','Lugar','Modalidad','Invitados','Estado','Datos del formulario','Presupuesto','Datos de facturación']]]);}
    db_put_setting('google_drive_root_folder_id',$root);db_put_setting('google_sheet_id',$sheet);
    return ['root'=>$root,'sheet'=>$sheet];
}
function google_upload_binary(string $folder,string $filename,string $mime,string $content): ?string {
    if(!preg_match('#^[a-z0-9.+-]+/[a-z0-9.+-]+$#i',$mime))throw new InvalidArgumentException('Tipo MIME no válido.');
    $token=google_access_token();$boundary='lbdt_boundary_'.bin2hex(random_bytes(8));
    $metadata=json_encode(['name'=>$filename,'mimeType'=>$mime,'parents'=>[$folder]],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    $body="--$boundary\r\nContent-Type: application/json; charset=UTF-8\r\n\r\n$metadata\r\n--$boundary\r\nContent-Type: $mime\r\n\r\n".$content."\r\n--$boundary--";
    $url='https://www.googleapis.com/upload/drive/v3/files?uploadType=multipart&fields=id';
    $headers=['Authorization: Bearer '.$token,'Content-Type: multipart/related; boundary='.$boundary];
    if(function_exists('curl_init')){
        $ch=curl_init($url);curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>$body,CURLOPT_HTTPHEADER=>$headers,CURLOPT_TIMEOUT=>45]);
        $raw=curl_exec($ch);$status=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);$err=curl_error($ch);curl_close($ch);
        if($raw===false)throw new RuntimeException('Error al subir el archivo a Drive: '.$err);
    }else{
        $ctx=stream_context_create(['http'=>['method'=>'POST','header'=>implode("\r\n",$headers),'content'=>$body,'timeout'=>45,'ignore_errors'=>true]]);
        $raw=file_get_contents($url,false,$ctx);$status=0;foreach($http_response_header??[] as $h)if(preg_match('/^HTTP\/\S+\s+(\d+)/',$h,$m))$status=(int)$m[1];
    }
    $d=json_decode((string)$raw,true);if($status<200||$status>=300)throw new RuntimeException('Google Drive no pudo guardar el archivo.');
    return $d['id']??null;
}

function google_upload_pdf(string $folder,string $filename,string $pdf): ?string {
    $token=google_access_token();$boundary='lbdt_boundary_'.bin2hex(random_bytes(8));$metadata=json_encode(['name'=>$filename,'mimeType'=>'application/pdf','parents'=>[$folder]],JSON_UNESCAPED_UNICODE);$body="--$boundary\r\nContent-Type: application/json; charset=UTF-8\r\n\r\n$metadata\r\n--$boundary\r\nContent-Type: application/pdf\r\n\r\n".$pdf."\r\n--$boundary--";
    $url='https://www.googleapis.com/upload/drive/v3/files?uploadType=multipart&fields=id';$headers=['Authorization: Bearer '.$token,'Content-Type: multipart/related; boundary='.$boundary];
    if(function_exists('curl_init')){$ch=curl_init($url);curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>$body,CURLOPT_HTTPHEADER=>$headers,CURLOPT_TIMEOUT=>45]);$raw=curl_exec($ch);$status=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);$err=curl_error($ch);curl_close($ch);if($raw===false)throw new RuntimeException('Error al subir el PDF a Drive: '.$err);}
    else{$ctx=stream_context_create(['http'=>['method'=>'POST','header'=>implode("\r\n",$headers),'content'=>$body,'timeout'=>45,'ignore_errors'=>true]]);$raw=file_get_contents($url,false,$ctx);$status=0;foreach($http_response_header??[] as $h)if(preg_match('/^HTTP\/\S+\s+(\d+)/',$h,$m))$status=(int)$m[1];}
    $d=json_decode((string)$raw,true);if($status<200||$status>=300)throw new RuntimeException('Google Drive no pudo guardar el PDF.');return $d['id']??null;
}

function google_ensure_request_folder(array $row): ?string {
    if (!google_tokens()) return null;
    $folder = (string)($row['drive_folder_id'] ?? '');
    if ($folder !== '') return $folder;
    $root = (string)db_setting('google_drive_root_folder_id', '');
    if (!$root) $root = (string)cfg('google_drive_root_folder_id', '');
    if (!$root || str_starts_with($root, 'PEGA_AQUI')) {
        $resources = google_resource_setup();
        $root = (string)($resources['root'] ?? '');
    }
    if (!$root) throw new RuntimeException('No se pudo localizar la carpeta raíz de Google Drive.');
    $date = substr((string)$row['wedding_date'], 0, 10);
    $folderName = $date . ' · ' . (string)$row['couple_name'];
    $escapedName = str_replace(["\\", "'"], ["\\\\", "\\'"], $folderName);
    $query = "mimeType='application/vnd.google-apps.folder' and name='".$escapedName."' and trashed=false and '".addslashes($root)."' in parents";
    $found = google_api('GET', 'https://www.googleapis.com/drive/v3/files?q='.rawurlencode($query).'&fields=files(id,name)&pageSize=5');
    $folder = $found['files'][0]['id'] ?? null;
    if (!$folder) {
        $created = google_api('POST', 'https://www.googleapis.com/drive/v3/files?fields=id', [
            'name'=>$folderName,
            'mimeType'=>'application/vnd.google-apps.folder',
            'parents'=>[$root]
        ]);
        $folder = $created['id'] ?? null;
    }
    if (!$folder) throw new RuntimeException('Google Drive no devolvió el identificador de la carpeta de la solicitud.');
    $u = db()->prepare('UPDATE requests SET drive_folder_id=? WHERE id=?');
    $u->execute([$folder, (int)$row['id']]);
    return (string)$folder;
}

function google_upload_text(string $folder, string $filename, string $content, string $mime='text/plain'): ?string {
    $token = google_access_token();
    $boundary = 'lbdt_boundary_' . bin2hex(random_bytes(8));
    $metadata = json_encode(['name'=>$filename,'mimeType'=>$mime,'parents'=>[$folder]], JSON_UNESCAPED_UNICODE);
    $body = "--$boundary\r\nContent-Type: application/json; charset=UTF-8\r\n\r\n$metadata\r\n";
    $body .= "--$boundary\r\nContent-Type: $mime; charset=UTF-8\r\n\r\n".$content."\r\n--$boundary--";
    $url = 'https://www.googleapis.com/upload/drive/v3/files?uploadType=multipart&fields=id';
    $headers = ['Authorization: Bearer '.$token,'Content-Type: multipart/related; boundary='.$boundary];
    if (function_exists('curl_init')) {
        $ch=curl_init($url);
        curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>$body,CURLOPT_HTTPHEADER=>$headers,CURLOPT_TIMEOUT=>45]);
        $raw=curl_exec($ch);$status=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);$err=curl_error($ch);curl_close($ch);
        if($raw===false)throw new RuntimeException('Error al archivar el correo en Drive: '.$err);
    } else {
        $ctx=stream_context_create(['http'=>['method'=>'POST','header'=>implode("\r\n",$headers),'content'=>$body,'timeout'=>45,'ignore_errors'=>true]]);
        $raw=file_get_contents($url,false,$ctx);$status=0;
        foreach($http_response_header??[] as $h)if(preg_match('/^HTTP\/\S+\s+(\d+)/',$h,$m))$status=(int)$m[1];
    }
    $d=json_decode((string)$raw,true);
    if($status<200||$status>=300)throw new RuntimeException('Google Drive no pudo archivar el correo.');
    return $d['id']??null;
}

function google_sync_request_workflow(array $row): void {
    $sheet=google_sheet_id_for_workflow();if(!$sheet)return;
    google_api('PUT','https://sheets.googleapis.com/v4/spreadsheets/'.rawurlencode($sheet).'/values/'.rawurlencode('Solicitudes!A1:O1').'?valueInputOption=RAW',[
        'values'=>[['ID','Recibida','Pareja','Email','Teléfono','Fecha boda','Hora ceremonia','Hora intervención','Lugar','Modalidad','Invitados','Estado','Datos del formulario','Presupuesto','Datos de facturación']]
    ]);
    $sheetRow=(int)($row['sheet_row']??0);
    if($sheetRow<2){
        $sheetRow=google_find_sheet_row($sheet,'Solicitudes!A2:A',(string)$row['id'])??0;
        if($sheetRow>1){$u=db()->prepare('UPDATE requests SET sheet_row=? WHERE id=?');$u->execute([$sheetRow,(int)$row['id']]);}
    }
    $form=json_encode(db_json($row['form_json']??[]),JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    $budget=json_encode(db_json($row['budget_json']??[]),JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    $billing=json_encode(db_json($row['billing_json']??[]),JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    $values=[
        (string)$row['id'],(string)($row['received_at']??''),$row['couple_name']??'',$row['email']??'',$row['phone']??'',
        substr((string)($row['wedding_date']??''),0,10),$row['ceremony_time']??'',$row['intervention_time']??'',
        $row['venue']??'',$row['performance']??'',(string)($row['guests']??''),$row['status']??'',
        $form,$budget,$billing
    ];
    if($sheetRow<2){
        $append=google_api('POST','https://sheets.googleapis.com/v4/spreadsheets/'.rawurlencode($sheet).'/values/'.rawurlencode('Solicitudes!A:O').':append?valueInputOption=USER_ENTERED&insertDataOption=INSERT_ROWS',['values'=>[$values]]);
        $range=$append['updates']['updatedRange']??'';
        if(preg_match('/![A-Z]+(\d+):/',$range,$match))$sheetRow=(int)$match[1];
        if($sheetRow>1){$u=db()->prepare('UPDATE requests SET sheet_row=? WHERE id=?');$u->execute([$sheetRow,(int)$row['id']]);}
    }
    if($sheetRow>1){
        $range='Solicitudes!A'.$sheetRow.':O'.$sheetRow;
        google_api('PUT','https://sheets.googleapis.com/v4/spreadsheets/'.rawurlencode($sheet).'/values/'.rawurlencode($range).'?valueInputOption=RAW',['values'=>[$values]]);
    }
}
function google_ensure_workflow_tabs(string $sheet): void {
    if($sheet==='')return;
    $meta=google_api('GET','https://sheets.googleapis.com/v4/spreadsheets/'.rawurlencode($sheet).'?fields=sheets.properties');
    $existing=[];
    foreach($meta['sheets']??[] as $tab){
        $title=(string)($tab['properties']['title']??'');
        if($title!=='')$existing[]=$title;
    }
    $requests=[];
    foreach(['Solicitudes','Presupuestos','Reservas','Pagos','Facturas','Configuración'] as $title){
        if(!in_array($title,$existing,true))$requests[]=['addSheet'=>['properties'=>['title'=>$title]]];
    }
    if($requests)google_api('POST','https://sheets.googleapis.com/v4/spreadsheets/'.rawurlencode($sheet).':batchUpdate',['requests'=>$requests]);
}

function google_find_sheet_row(string $sheet,string $range,string $key): ?int {
    if($key==='')return null;
    $result=google_api('GET','https://sheets.googleapis.com/v4/spreadsheets/'.rawurlencode($sheet).'/values/'.rawurlencode($range));
    foreach($result['values']??[] as $index=>$cells){
        if((string)($cells[0]??'')===$key)return $index+2;
    }
    return null;
}
function google_sheet_id_for_workflow(): ?string {
    if(!google_tokens())return null;
    $sheet=(string)db_setting('google_sheet_id','');
    if(!$sheet)$sheet=(string)cfg('google_sheet_id','');
    if(!$sheet){$resources=google_resource_setup();$sheet=(string)($resources['sheet']??'');}
    if($sheet!=='')google_ensure_workflow_tabs($sheet);
    return $sheet!==''?$sheet:null;
}
function google_sync_invoice_record(array $document,array $request,array $invoiceData,string $status='Preparada'): void {
    $sheet=google_sheet_id_for_workflow();if(!$sheet)return;
    google_api('PUT','https://sheets.googleapis.com/v4/spreadsheets/'.rawurlencode($sheet).'/values/'.rawurlencode('Facturas!A1:K1').'?valueInputOption=RAW',[
        'values'=>[['ID documento','ID solicitud','Fecha factura','Número de factura','Pareja','NIF/CIF cliente','Base reserva','IVA reserva','Total reserva','Estado','Archivo Drive']]
    ]);
    $values=[
        (string)($document['id']??''),(string)$request['id'],(string)($invoiceData['issue_date']??''),
        (string)($invoiceData['invoice_number']??''),(string)$request['couple_name'],
        (string)($invoiceData['recipient']['tax_id']??''),(string)($invoiceData['reservation_base']??0),
        (string)($invoiceData['reservation_vat']??0),(string)($invoiceData['reservation_total']??0),
        $status,(string)($document['drive_file_id']??'')
    ];
    $sheetRow=(int)($document['sheet_row']??0);
    if($sheetRow<2){
        $sheetRow=google_find_sheet_row($sheet,'Facturas!A2:A',(string)($document['id']??''))??0;
        if($sheetRow>1){$u=db()->prepare('UPDATE request_documents SET sheet_row=? WHERE id=?');$u->execute([$sheetRow,(int)$document['id']]);}
    }
    if($sheetRow<2){
        $append=google_api('POST','https://sheets.googleapis.com/v4/spreadsheets/'.rawurlencode($sheet).'/values/'.rawurlencode('Facturas!A:K').':append?valueInputOption=USER_ENTERED&insertDataOption=INSERT_ROWS',['values'=>[$values]]);
        $range=$append['updates']['updatedRange']??'';
        if(preg_match('/![A-Z]+(\d+):/',$range,$match))$sheetRow=(int)$match[1];
        if($sheetRow>1){$u=db()->prepare('UPDATE request_documents SET sheet_row=? WHERE id=?');$u->execute([$sheetRow,(int)$document['id']]);}
    }
    if($sheetRow>1){
        $range='Facturas!A'.$sheetRow.':K'.$sheetRow;
        google_api('PUT','https://sheets.googleapis.com/v4/spreadsheets/'.rawurlencode($sheet).'/values/'.rawurlencode($range).'?valueInputOption=RAW',['values'=>[$values]]);
    }
}
function google_sync_payment_proof(array $proof,array $request): void {
    $sheet=google_sheet_id_for_workflow();if(!$sheet)return;
    google_api('PUT','https://sheets.googleapis.com/v4/spreadsheets/'.rawurlencode($sheet).'/values/'.rawurlencode('Pagos!A1:I1').'?valueInputOption=RAW',[
        'values'=>[['ID justificante','ID solicitud','Fecha recepción','Pareja','Número de factura','Archivo','Estado','Verificado el','Observaciones']]
    ]);
    $values=[
        (string)($proof['id']??''),(string)$request['id'],(string)($proof['uploaded_at']??''),
        (string)$request['couple_name'],(string)($request['reservation_invoice_number']??''),
        (string)($proof['drive_file_id']??''),(string)($proof['verification_status']??'pending'),
        (string)($proof['verified_at']??''),(string)($proof['admin_note']??'')
    ];
    $sheetRow=(int)($proof['sheet_row']??0);
    if($sheetRow<2){
        $sheetRow=google_find_sheet_row($sheet,'Pagos!A2:A',(string)($proof['id']??''))??0;
        if($sheetRow>1){$u=db()->prepare('UPDATE request_payment_proofs SET sheet_row=? WHERE id=?');$u->execute([$sheetRow,(int)$proof['id']]);}
    }
    if($sheetRow<2){
        $append=google_api('POST','https://sheets.googleapis.com/v4/spreadsheets/'.rawurlencode($sheet).'/values/'.rawurlencode('Pagos!A:I').':append?valueInputOption=USER_ENTERED&insertDataOption=INSERT_ROWS',['values'=>[$values]]);
        $range=$append['updates']['updatedRange']??'';
        if(preg_match('/![A-Z]+(\d+):/',$range,$match))$sheetRow=(int)$match[1];
        if($sheetRow>1){$u=db()->prepare('UPDATE request_payment_proofs SET sheet_row=? WHERE id=?');$u->execute([$sheetRow,(int)$proof['id']]);}
    }
    if($sheetRow>1){
        $range='Pagos!A'.$sheetRow.':I'.$sheetRow;
        google_api('PUT','https://sheets.googleapis.com/v4/spreadsheets/'.rawurlencode($sheet).'/values/'.rawurlencode($range).'?valueInputOption=RAW',['values'=>[$values]]);
    }
}
function google_sync_repertoire_selection(array $selection,array $request): void {
    $sheet=google_sheet_id_for_workflow();if(!$sheet)return;
    google_api('PUT','https://sheets.googleapis.com/v4/spreadsheets/'.rawurlencode($sheet).'/values/'.rawurlencode('Reservas!A1:H1').'?valueInputOption=RAW',[
        'values'=>[['ID solicitud','Fecha boda','Pareja','Número de factura','Fecha selección','Canciones elegidas','Observaciones','Estado']]
    ]);
    $songs=[];
    foreach($selection['selected']??[] as $song){
        if(!is_array($song))continue;
        $songs[]=trim((string)($song['title']??'')).' — '.trim((string)($song['artist']??''));
    }
    $values=[
        (string)$request['id'],substr((string)$request['wedding_date'],0,10),(string)$request['couple_name'],
        (string)($request['reservation_invoice_number']??''),(string)($selection['submitted_at']??''),
        implode("\n",$songs),(string)($selection['notes']??''),(string)($request['status']??'Reserva cobrada')
    ];
    $sheetRow=(int)($selection['sheet_row']??0);
    if($sheetRow<2){
        $sheetRow=google_find_sheet_row($sheet,'Reservas!A2:A',(string)$request['id'])??0;
        if($sheetRow>1){$u=db()->prepare('UPDATE request_song_selections SET sheet_row=? WHERE request_id=?');$u->execute([$sheetRow,(int)$request['id']]);}
    }
    if($sheetRow<2){
        $append=google_api('POST','https://sheets.googleapis.com/v4/spreadsheets/'.rawurlencode($sheet).'/values/'.rawurlencode('Reservas!A:H').':append?valueInputOption=USER_ENTERED&insertDataOption=INSERT_ROWS',['values'=>[$values]]);
        $range=$append['updates']['updatedRange']??'';
        if(preg_match('/![A-Z]+(\d+):/',$range,$match))$sheetRow=(int)$match[1];
        if($sheetRow>1){$u=db()->prepare('UPDATE request_song_selections SET sheet_row=? WHERE request_id=?');$u->execute([$sheetRow,(int)$request['id']]);}
    }
    if($sheetRow>1){
        $range='Reservas!A'.$sheetRow.':H'.$sheetRow;
        google_api('PUT','https://sheets.googleapis.com/v4/spreadsheets/'.rawurlencode($sheet).'/values/'.rawurlencode($range).'?valueInputOption=RAW',['values'=>[$values]]);
    }
}
function google_sync_request(array $row): array {
    $tokens=google_tokens();if(!$tokens)return ['folder'=>null,'sheet_row'=>null];
    $root=(string)db_setting('google_drive_root_folder_id','');
    if(!$root)$root=(string)cfg('google_drive_root_folder_id','');
    if(!$root){$resources=google_resource_setup();$root=(string)($resources['root']??'');}
    if($root==='')return ['folder'=>null,'sheet_row'=>null];
    $date=substr((string)$row['wedding_date'],0,10);$folderName=$date.' · '.$row['couple_name'];
    $query="mimeType='application/vnd.google-apps.folder' and name='".str_replace("'","\\'",$folderName)."' and trashed=false and '".addslashes($root)."' in parents";
    $found=google_api('GET','https://www.googleapis.com/drive/v3/files?q='.rawurlencode($query).'&fields=files(id,name)&pageSize=5');
    $folder=$found['files'][0]['id']??null;
    if(!$folder){
        $created=google_api('POST','https://www.googleapis.com/drive/v3/files?fields=id',['name'=>$folderName,'mimeType'=>'application/vnd.google-apps.folder','parents'=>[$root]]);
        $folder=$created['id']??null;
    }
    try{google_sync_request_workflow($row);}catch(Throwable $e){error_log('Sheets initial request sync '.$row['id'].': '.$e->getMessage());}
    $q=db()->prepare('SELECT sheet_row FROM requests WHERE id=?');$q->execute([(int)$row['id']]);$sheetRow=$q->fetchColumn();
    return ['folder'=>$folder,'sheet_row'=>$sheetRow!==false?(int)$sheetRow:null];
}