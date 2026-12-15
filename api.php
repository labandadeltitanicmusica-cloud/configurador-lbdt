<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/inc/db.php';
require_once __DIR__ . '/inc/google.php';
require_once __DIR__ . '/inc/pdf.php';
require_once __DIR__ . '/inc/invoice.php';
require_once __DIR__ . '/inc/mail.php';

ini_set('display_errors','0'); error_reporting(E_ALL);
$https=(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off') || (($_SERVER['HTTP_X_FORWARDED_PROTO']??'')==='https');
session_name('lbdt.sid');session_set_cookie_params(['lifetime'=>0,'path'=>'/','secure'=>$https,'httponly'=>true,'samesite'=>'Lax']);session_start();
header('Cache-Control: no-store');header('X-Content-Type-Options: nosniff');header('Referrer-Policy: strict-origin-when-cross-origin');
function out($data,int $status=200): never { http_response_code($status);header('Content-Type: application/json; charset=utf-8');echo json_encode($data,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);exit; }
function body_json(): array { $raw=file_get_contents('php://input');$d=json_decode($raw?:'{}',true);return is_array($d)?$d:[]; }
function clean_s($v,int $max=1000): string { $s=trim((string)($v??''));return function_exists('mb_substr')?mb_substr($s,0,$max):substr($s,0,$max); }
function rate_ok(string $bucket,int $limit,int $window): bool { $ip=$_SERVER['REMOTE_ADDR']??'unknown';$file=sys_get_temp_dir().'/lbdt_rl_'.hash('sha256',$bucket.'|'.$ip);$fp=fopen($file,'c+');if(!$fp)return true;flock($fp,LOCK_EX);$data=json_decode(stream_get_contents($fp),true);$now=time();if(!is_array($data)||($now-(int)($data['start']??0))>$window)$data=['start'=>$now,'count'=>0];$data['count']++;ftruncate($fp,0);rewind($fp);fwrite($fp,json_encode($data));fflush($fp);flock($fp,LOCK_UN);fclose($fp);return $data['count']<=$limit; }
function admin_required(): void { if(empty($_SESSION['admin']['email']))out(['error'=>'Necesitas iniciar sesión'],401); }
function same_origin(): void { $origin=$_SERVER['HTTP_ORIGIN']??'';if($origin){$expected=rtrim((string)cfg('app_url',''),'/');if($expected&&rtrim($origin,'/')!==$expected)out(['error'=>'Origen no autorizado'],403);} }
function map_request(string $url,string $method,array $payload): array { $headers=['X-Goog-Api-Key: '.cfg('google_maps_api_key'),'X-Goog-FieldMask: '.($method==='POST'&&str_contains($url,'autocomplete')?'suggestions.placePrediction.placeId,suggestions.placePrediction.text':'routes.distanceMeters')];[$status,$raw]=http_json($url,$method,$headers,$payload);$d=json_decode($raw,true);if($status<200||$status>=300)throw new RuntimeException('Google Maps no disponible.');return is_array($d)?$d:[]; }
function default_budget_prices(): array {
    return ['cocktail'=>2000,'bar'=>2000,'both'=>3500,'sound'=>600,'km'=>1.2,'vat'=>21,'deposit'=>20,'discount'=>10,'longKm'=>300,'diet'=>150,'dietExtra'=>100,'hotel'=>300,'hardPct'=>20,'medium'=>100,'hard'=>200,'tier1'=>200,'tier2'=>400,'tier3'=>600];
}
function default_invoice_details(): array {
    return ['legal_name'=>'','tax_id'=>'','address'=>'','postcode'=>'','city'=>'','province'=>'','country'=>'España','email'=>'hola@labandadeltitanic.com','phone'=>'','iban'=>''];
}
function lbdt_reservation_amounts(array $budget): array {
    $baseBudget=max(0,(float)($budget['base']??0));
    $rate=max(0,(float)($budget['depositRate']??20));
    $vatRate=max(0,(float)($budget['vatRate']??21));
    $reservationBase=round($baseBudget*$rate/100,2);
    $reservationVat=round($reservationBase*$vatRate/100,2);
    return ['reservation_rate'=>$rate,'vat_rate'=>$vatRate,'reservation_base'=>$reservationBase,'reservation_vat'=>$reservationVat,'reservation_total'=>round($reservationBase+$reservationVat,2)];
}

function lbdt_normalize_budget_totals(array $budget): array {
    $lineKeys=['band','sound','travel','log','diet','hotel','extras'];
    $subtotal=0.0;
    foreach($lineKeys as $key)$subtotal+=max(0,(float)($budget[$key]??0));
    $discount=max(0,(float)($budget['discount']??0));
    $base=round(max(0,$subtotal-$discount),2);
    $prices=array_merge(default_budget_prices(),db_setting('ui_prices',[])?:[]);
    $vatRate=max(0,(float)($budget['vatRate']??$prices['vat']??21));
    $depositRate=max(0,min(100,(float)($budget['depositRate']??$prices['deposit']??20)));
    $vat=round($base*$vatRate/100,2);
    $total=round($base+$vat,2);
    $depositBase=round($base*$depositRate/100,2);
    $depositVat=round($depositBase*$vatRate/100,2);
    $budget['base']=$base;
    $budget['vatRate']=$vatRate;
    $budget['vat']=$vat;
    $budget['total']=$total;
    $budget['depositRate']=$depositRate;
    $budget['depositBase']=$depositBase;
    $budget['depositVat']=$depositVat;
    $budget['deposit']=round($depositBase+$depositVat,2);
    return $budget;
}
function lbdt_invoice_pdf_filename(string $number): string {
    $ascii=function_exists('iconv')?iconv('UTF-8','ASCII//TRANSLIT//IGNORE',$number):$number;
    $safe=preg_replace('/[^A-Za-z0-9._-]+/','-',(string)$ascii);
    return 'Factura-reserva-'.trim((string)$safe,'-_.').'.pdf';
}
function calculate_server_budget(array $b, array $f, float $km): array {
    $p=array_merge(default_budget_prices(), db_setting('ui_prices',[]) ?: []);
    $performance=strtolower(clean_s($b['performance']??'',40));
    $band=$performance==='ambas' || $performance==='both' ? (float)$p['both'] : (($performance==='barra libre'||$performance==='barra')?(float)$p['bar']:(float)$p['cocktail']);
    $guests=(int)$b['guests'];$sound=(float)$p['sound'];if($guests>=200&&$guests<=299)$sound+=(float)$p['tier1'];elseif($guests>=300&&$guests<=399)$sound+=(float)$p['tier2'];elseif($guests>=400&&$guests<=500)$sound+=(float)$p['tier3'];
    $cocktail=in_array($performance,['ambas','both','cóctel','cocktail'],true);$barra=in_array($performance,['ambas','both','barra libre','barra'],true);$time=(string)$b['ceremony_time'];$long=$km>(float)$p['longKm'];
    $mainDiet=$long&&((($time<'14:00')&&$cocktail)||(($time>='16:00')&&$barra));
    $availability=(string)($b['availability']??'');$has4=(preg_match('/4\s*horas|más de 4|mas de 4/i',$availability)===1);
    $diet=($mainDiet?(float)$p['diet']:0)+(($long&&$has4&&($cocktail||$barra))?(float)$p['dietExtra']:0);$hotel=$mainDiet?(float)$p['hotel']:0;
    $access=(string)$b['access_level'];$log=$access==='Complicado'?(float)$p['hard']:($access==='Medio'?(float)$p['medium']:0);
    if($access==='Complicado'){$factor=1+(float)$p['hardPct']/100;$diet*=$factor;$hotel*=$factor;}
    $extrasTotal=0;$extraItems=[];$extrasAvailable=db_setting('ui_extras',[])?:[];$selected=trim((string)($f['Extras seleccionados']??''));$names=$selected==='No se requieren'||$selected===''?[]:array_values(array_unique(array_filter(array_map('trim',explode(',',$selected)))));foreach($extrasAvailable as $e){$name=trim((string)($e['name']??''));if($name!==''&&in_array($name,$names,true)){$price=max(0,(float)($e['price']??0));$extraItems[]=['name'=>$name,'price'=>$price];$extrasTotal+=$price;}}
    $travel=$km*(float)$p['km'];$pre=$band+$sound+$travel+$log+$diet+$hotel+$extrasTotal;
    $wedding=new DateTimeImmutable($b['wedding_date'].' 12:00:00',new DateTimeZone('Europe/Madrid'));$limit=(new DateTimeImmutable('now',new DateTimeZone('Europe/Madrid')))->modify('+6 months');$discount=$wedding>$limit?$band*(float)$p['discount']/100:0;
    $base=max(0,$pre-$discount);$vatRate=(float)$p['vat'];$vat=$base*$vatRate/100;$total=$base+$vat;$deposit=$total*(float)$p['deposit']/100;
    return ['band'=>$band,'sound'=>$sound,'travel'=>$travel,'log'=>$log,'diet'=>$diet,'hotel'=>$hotel,'extras'=>$extrasTotal,'extra_items'=>$extraItems,'discount'=>$discount,'base'=>$base,'vatRate'=>$vatRate,'total'=>$total,'km'=>$km,'depositRate'=>(float)$p['deposit'],'deposit'=>$deposit,'vat'=>$vat];
}
function finish_request(array $b): array {
    $pdo=db();$f=$b['formData']??[];$required=['couple_name','email','phone','wedding_date','ceremony_time','venue','guests','performance','space_type','access_level','availability'];
    foreach($required as $k)if(!clean_s($b[$k]??'',1000))throw new InvalidArgumentException('Falta el campo obligatorio: '.$k);
    if(!filter_var($b['email'],FILTER_VALIDATE_EMAIL))throw new InvalidArgumentException('El correo no parece válido.');
    if((int)$b['guests']<1||(int)$b['guests']>500)throw new InvalidArgumentException('El presupuesto automático admite entre 1 y 500 invitados.');
    $dt=DateTime::createFromFormat('!Y-m-d',$b['wedding_date']);if(!$dt||$dt->format('Y-m-d')!==$b['wedding_date']||!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/',$b['ceremony_time']))throw new InvalidArgumentException('Fecha u hora no válida.');
    if(!is_array($f))throw new InvalidArgumentException('Datos del formulario no válidos.');
    // El servidor vuelve a calcular kilómetros y presupuesto; no confía en el importe del navegador.
    $key=(string)cfg('google_maps_api_key','');if(!$key||str_starts_with($key,'PEGA_AQUI'))throw new RuntimeException('Falta configurar Google Maps para validar el desplazamiento.');
    $route=map_request('https://routes.googleapis.com/directions/v2:computeRoutes','POST',['origin'=>['address'=>'Plaza de Castilla, Madrid, España'],'destination'=>['address'=>clean_s($b['venue'],250)],'travelMode'=>'DRIVE','routingPreference'=>'TRAFFIC_UNAWARE','languageCode'=>'es','units'=>'METRIC']);$meters=$route['routes'][0]['distanceMeters']??null;if(!is_numeric($meters))throw new InvalidArgumentException('Google Maps no ha encontrado una ruta en coche para ese destino.');$km=round(((float)$meters)/10)/100;$budget=calculate_server_budget($b,$f,$km);$f['Detalle de extras']=$budget['extra_items']??[];$b['distance_km']=$km;
    // El portal usa un token aleatorio de 256 bits; solo se guarda su hash.
    $portalToken=bin2hex(random_bytes(32));$portalTokenHash=hash('sha256',$portalToken);
    // Guardar solicitud. La disponibilidad se confirma manualmente por la banda.
    $sql='INSERT INTO requests(couple_name,organizer_name,email,phone,wedding_date,ceremony_time,intervention_time,venue,ceremony_venue,guests,performance,access_level,space_type,availability,distance_km,form_json,budget_json,portal_token_hash,portal_token_created_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,UTC_TIMESTAMP())';
    $q=$pdo->prepare($sql);$q->execute([clean_s($b['couple_name'],255),clean_s($b['organizer_name']??'',255)?:null,clean_s($b['email'],255),clean_s($b['phone'],80),$b['wedding_date'],$b['ceremony_time'],clean_s($b['intervention_time']??'',5)?:null,clean_s($b['venue'],1000),clean_s($b['ceremony_venue']??'',1000)?:null,(int)$b['guests'],clean_s($b['performance'],40),clean_s($b['access_level'],40),clean_s($b['space_type'],120),clean_s($b['availability'],180),$km,json_encode($f,JSON_UNESCAPED_UNICODE),json_encode($budget,JSON_UNESCAPED_UNICODE),$portalTokenHash]);
    $id=(int)$pdo->lastInsertId();$q=$pdo->prepare('SELECT * FROM requests WHERE id=?');$q->execute([$id]);$row=$q->fetch();
    request_event($id,'request_received','Solicitud recibida desde el formulario público.');
    $driveFolder=null;$sheetRow=null;
    try{$sync=google_sync_request($row);$driveFolder=$sync['folder'];$sheetRow=$sync['sheet_row'];$u=$pdo->prepare('UPDATE requests SET drive_folder_id=?,sheet_row=? WHERE id=?');$u->execute([$driveFolder,$sheetRow,$id]);}catch(Throwable $e){error_log('Sincronización Google pendiente: '.$e->getMessage());}
    $emailSent=false;try{$emailSent=smtp_send_request($row);if($emailSent)request_event($id,'admin_notification_sent','Aviso de nueva solicitud enviado al administrador.');}catch(Throwable $e){error_log('Aviso de correo pendiente: '.$e->getMessage());}
    $portalEmailSent=false;
    try{
        $rowForPortal=get_request_row($id)??$row;
        $templates=get_email_templates();$tpl=$templates['request_received']??[];
        $vars=[
            'nombre_pareja'=>$row['couple_name'],'fecha_boda'=>lbdt_format_date($row['wedding_date']),
            'lugar'=>$row['venue'],'provincia'=>lbdt_province_from_venue((string)$row['venue']),
            'email'=>$row['email'],'telefono'=>$row['phone'],'invitados'=>$row['guests'],
            'modalidad'=>$row['performance'],'id_solicitud'=>$id,
            'enlace_area_personal'=>rtrim((string)cfg('app_url',''),'/').'/',
            'enlace_portal'=>rtrim((string)cfg('app_url',''),'/').'/#portal='.$portalToken
        ];
        $subject=render_email_template((string)($tpl['subject']??'Hemos recibido vuestra solicitud · La Banda del Titanic'),$vars);
        $body=render_email_template((string)($tpl['body']??'Hola {{nombre_pareja}}, hemos recibido vuestra solicitud. Consultadla aquí: {{enlace_portal}}'),$vars);
        $portalEmailSent=smtp_send_message((string)$row['email'],$subject,$body,(string)cfg('admin_email',cfg('mail_to','')));
        if($portalEmailSent){
            $driveMailId=lbdt_archive_portal_email($rowForPortal,'Correo-acuse-solicitud.txt',$subject,$body);
            $emailId=lbdt_record_email($id,'request_received',(string)$row['email'],$subject,$body,$driveMailId,null,'Sistema');
            request_event($id,'portal_access_email_sent','Acuse de recibo y enlace privado enviados a la pareja.',['email_id'=>$emailId,'drive_file_id'=>$driveMailId],'Sistema');
        } else {
            request_event($id,'portal_access_email_pending','No se pudo enviar automáticamente el enlace privado a la pareja; requiere reenvío manual.',['recipient'=>$row['email']],'Sistema');
        }
    }catch(Throwable $e){error_log('Acuse y enlace privado pendientes para solicitud '.$id.': '.$e->getMessage());request_event($id,'portal_access_email_pending','No se pudo completar el envío del enlace privado a la pareja.',['reason'=>$e->getMessage()],'Sistema');}
    return ['ok'=>true,'id'=>$id,'googleSynced'=>(bool)$driveFolder,'emailSent'=>$emailSent,'portalEmailSent'=>$portalEmailSent,'notice'=>'Solicitud registrada. La confirmación de disponibilidad se realizará manualmente.'];
}


function request_event(int $requestId, string $type, string $description, array $metadata=[], ?string $actorOverride=null): void {
    $actor=$actorOverride ?? (string)($_SESSION['admin']['email']??'Sistema');
    $q=db()->prepare('INSERT INTO request_events(request_id,event_type,description,metadata_json,actor_email) VALUES(?,?,?,?,?)');
    $q->execute([$requestId,$type,clean_s($description,500),json_encode($metadata,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),$actor]);
}

function lbdt_set_request_status(int $requestId, string $status, string $eventType='', string $description='', array $metadata=[], string $actor='admin'): void {
    $pending=$actor==='couple'?1:0;
    $q=db()->prepare('UPDATE requests SET status=?,last_action_by=?,last_action_at=UTC_TIMESTAMP(),customer_action_pending=? WHERE id=?');
    $q->execute([$status,$actor,$pending,$requestId]);
    if($eventType!=='' && $description!=='') request_event($requestId,$eventType,$description,$metadata,$actor==='system'?'Sistema':($actor==='couple'?'Pareja':null));
}

function lbdt_process_quote_deadlines(): void {
    // Solo caduca presupuestos enviados que siguen esperando respuesta.
    $q=db()->query("SELECT id,quote_sent_at,quote_expires_at,quote_followup_at FROM requests WHERE status='Presupuesto enviado' AND quote_expires_at IS NOT NULL AND quote_expires_at<=UTC_TIMESTAMP()");
    $expired=$q->fetchAll();
    foreach($expired as $row){
        $id=(int)$row['id'];
        $u=db()->prepare("UPDATE requests SET status='Presupuesto caducado',last_action_by='system',last_action_at=UTC_TIMESTAMP() WHERE id=? AND status='Presupuesto enviado' AND quote_expires_at<=UTC_TIMESTAMP()");
        $u->execute([$id]);
        if($u->rowCount()>0){
            request_event($id,'budget_expired','El presupuesto ha caducado al cumplirse 30 días desde su envío.',['quote_sent_at'=>$row['quote_sent_at'],'quote_expires_at'=>$row['quote_expires_at']],'Sistema');
            $r=get_request_row($id);
            if($r){try{google_sync_request_workflow($r);}catch(Throwable $e){error_log('Sheets quote expiry sync request '.$id.': '.$e->getMessage());}}
        }
    }
}
function get_request_row(int $id): ?array {
    $q=db()->prepare('SELECT * FROM requests WHERE id=?');$q->execute([$id]);$row=$q->fetch();
    return $row ?: null;
}
function lbdt_find_request_by_portal_token(string $token): ?array {
    $token=strtolower(trim($token));
    if(!preg_match('/^[a-f0-9]{64}$/',$token))return null;
    $hash=hash('sha256',$token);
    $q=db()->prepare('SELECT * FROM requests WHERE portal_token_hash=? LIMIT 1');$q->execute([$hash]);$row=$q->fetch();
    return $row ?: null;
}
function lbdt_expire_portal_quote_if_needed(array &$row): bool {
    if(($row['status']??'')!=='Presupuesto enviado' || empty($row['quote_expires_at']))return false;
    $id=(int)$row['id'];
    $q=db()->prepare("UPDATE requests SET status='Presupuesto caducado',last_action_by='system',last_action_at=UTC_TIMESTAMP() WHERE id=? AND status='Presupuesto enviado' AND quote_expires_at<=UTC_TIMESTAMP()");
    $q->execute([$id]);
    if($q->rowCount()>0){
        request_event($id,'budget_expired','El presupuesto ha caducado al cumplirse 30 días desde su envío.',['quote_sent_at'=>$row['quote_sent_at']??null,'quote_expires_at'=>$row['quote_expires_at']],'Sistema');
        $row=get_request_row($id)??$row;
        try{google_sync_request_workflow($row);}catch(Throwable $e){error_log('Sheets portal expiry sync request '.$id.': '.$e->getMessage());}
        return true;
    }
    return false;
}
function lbdt_archive_portal_email(array $row,string $filename,string $subject,string $body): ?string {
    try{
        $folder=google_ensure_request_folder($row);
        if($folder)return google_upload_text($folder,$filename,"Para: ".$row['email']."\nAsunto: ".$subject."\nEnviado: ".gmdate('c')."\n\n".$body);
    }catch(Throwable $e){error_log('Portal email archive request '.(int)$row['id'].': '.$e->getMessage());}
    return null;
}
function lbdt_record_email(int $requestId,string $templateKey,string $recipient,string $subject,string $body,?string $driveFileId=null,?int $documentId=null,string $actor='Sistema'): int {
    $q=db()->prepare("INSERT INTO request_emails(request_id,template_key,recipient,subject,body,attachment_document_id,drive_file_id,send_status,actor_email,sent_at) VALUES(?,?,?,?,?,?,?,'sent',?,UTC_TIMESTAMP())");
    $q->execute([$requestId,$templateKey,$recipient,$subject,$body,$documentId,$driveFileId,$actor]);
    return (int)db()->lastInsertId();
}
function request_budget_hash(array $budget): string {
    return hash('sha256',json_encode($budget,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
}

function correct_legacy_band_discount(array &$row): void {
    if (!isset($row['budget_json'])) return;
    $budget = db_json($row['budget_json']);
    if (!is_array($budget) || !$budget) return;

    $band = (float)($budget['band'] ?? 0);
    $sound = (float)($budget['sound'] ?? 0);
    $travel = (float)($budget['travel'] ?? 0);
    $log = (float)($budget['log'] ?? 0);
    $diet = (float)($budget['diet'] ?? 0);
    $hotel = (float)($budget['hotel'] ?? 0);
    $extras = (float)($budget['extras'] ?? 0);
    $preDiscount = $band + $sound + $travel + $log + $diet + $hotel + $extras;

    static $prices = null;
    if ($prices === null) $prices = array_merge(default_budget_prices(), db_setting('ui_prices', []) ?: []);
    $discountRate = (float)($prices['discount'] ?? 10);
    if ($discountRate <= 0 || $band <= 0) return;

    $weddingDate = (string)($row['wedding_date'] ?? '');
    try {
        $wedding = new DateTimeImmutable($weddingDate.' 12:00:00', new DateTimeZone('Europe/Madrid'));
    } catch (Throwable $e) {
        return;
    }
    $limit = (new DateTimeImmutable('now', new DateTimeZone('Europe/Madrid')))->modify('+6 months');
    $correctDiscount = $wedding > $limit ? $band * $discountRate / 100 : 0.0;
    $legacyDiscount = $preDiscount * $discountRate / 100;
    $storedDiscount = (float)($budget['discount'] ?? 0);

    // Solo corregimos el importe que coincide con la antigua fórmula global
    // y cuya base guardada demuestra que no se ha editado después a mano.
    if (abs($storedDiscount - $legacyDiscount) > 0.02) return;
    if (abs($storedDiscount - $correctDiscount) <= 0.02) return;
    $legacyBase = max(0, $preDiscount - $legacyDiscount);
    if (isset($budget['base']) && abs((float)$budget['base'] - $legacyBase) > 0.05) return;

    $newBase = max(0, $preDiscount - $correctDiscount);
    $vatRate = (float)($budget['vatRate'] ?? $prices['vat'] ?? 21);
    $vat = $newBase * $vatRate / 100;
    $total = $newBase + $vat;
    $depositRate = (float)($budget['depositRate'] ?? $prices['deposit'] ?? 20);
    $depositBase = $newBase * $depositRate / 100;
    $depositVat = $depositBase * $vatRate / 100;

    $budget['discount'] = $correctDiscount;
    $budget['base'] = $newBase;
    $budget['vat'] = $vat;
    $budget['total'] = $total;
    $budget['depositRate'] = $depositRate;
    $budget['depositBase'] = $depositBase;
    $budget['depositVat'] = $depositVat;
    $budget['deposit'] = $depositBase + $depositVat;

    $encoded = json_encode($budget, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    $q = db()->prepare('UPDATE requests SET budget_json=? WHERE id=?');
    $q->execute([$encoded, (int)$row['id']]);
    $row['budget_json'] = $budget;
    request_event(
        (int)$row['id'],
        'legacy_discount_corrected',
        'Descuento antiguo corregido: ahora se aplica solo sobre Banda de Versiones.',
        ['previous_discount'=>$storedDiscount,'correct_discount'=>$correctDiscount]
    );
    try {
        google_sync_request_workflow($row);
    } catch (Throwable $e) {
        error_log('Sheets legacy discount sync request '.(int)$row['id'].': '.$e->getMessage());
    }
}
function lbdt_budget_pdf_filename(array $request): string {
    $couple = trim((string)($request['couple_name'] ?? 'Pareja'));
    $date = (string)($request['wedding_date'] ?? '');
    try {
        $date = (new DateTimeImmutable($date))->format('d-m-Y');
    } catch (Throwable $e) {
        $date = 'fecha';
    }
    $raw = 'Presupuesto para '.$couple.' - '.$date;
    $ascii = function_exists('iconv') ? iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $raw) : $raw;
    if ($ascii === false) $ascii = $raw;
    $safe = preg_replace('/[^A-Za-z0-9._ -]+/', '', $ascii);
    $safe = trim(preg_replace('/\s+/', ' ', (string)$safe), " .-_");
    return ($safe !== '' ? $safe : 'Presupuesto').'.pdf';
}

$path=trim((string)($_GET['path']??''),'/');$method=$_SERVER['REQUEST_METHOD']??'GET';$b=body_json();
try {
    if(in_array($method,['POST','PUT','PATCH','DELETE'],true))same_origin();
    if($path==='health'&&$method==='GET'){db()->query('SELECT 1');out(['ok'=>true,'db'=>true]);}
    if($path==='public/config'&&$method==='GET'){
        $out=['texts'=>db_setting('ui_texts',[]),'questions'=>db_setting('ui_questions',[])];
        $extras=db_setting('ui_extras',[['name'=>'Extra 1','price'=>0],['name'=>'Extra 2','price'=>0],['name'=>'Extra 3','price'=>0],['name'=>'Extra 4','price'=>0]]);
        $out['extras']=array_values(array_map(static fn($e)=>['name'=>clean_s($e['name']??'',80)],is_array($extras)?$extras:[]));
        out($out);
    }
    if($path==='maps/autocomplete'&&$method==='GET'){
        if(!rate_ok('maps',25,60))out(['error'=>'Has realizado demasiadas búsquedas seguidas.'],429);
        $input=clean_s($_GET['input']??'',180);if(strlen($input)<3)out(['suggestions'=>[]]);$key=(string)cfg('google_maps_api_key','');if(!$key||str_starts_with($key,'PEGA_AQUI'))out(['error'=>'El buscador de lugares aún no está conectado.'],503);
        $data=map_request('https://places.googleapis.com/v1/places:autocomplete','POST',['input'=>$input,'languageCode'=>'es','regionCode'=>'ES']);$suggestions=[];foreach($data['suggestions']??[] as $s){$p=$s['placePrediction']??[];if(!empty($p['placeId'])&&!empty($p['text']['text']))$suggestions[]=['placeId'=>$p['placeId'],'text'=>$p['text']['text']];}out(['suggestions'=>$suggestions]);
    }
    if($path==='auth/me'&&$method==='GET')out(['authenticated'=>!empty($_SESSION['admin']['email']),'email'=>!empty($_SESSION['admin']['email'])?cfg('admin_email'):null]);
    if($path==='auth/login'&&$method==='POST'){
        if(!rate_ok('login',8,900))out(['error'=>'Demasiados intentos. Espera 15 minutos antes de volver a intentarlo.'],429);
        $email=strtolower(clean_s($b['email']??'',255));$pass=(string)($b['password']??'');$admin=strtolower((string)cfg('admin_email',''));$hash=(string)cfg('admin_password_hash','');if(!$admin||!$hash||str_starts_with($hash,'PEGA_AQUI')||!hash_equals($admin,$email)||!password_verify($pass,$hash))out(['error'=>'Correo o contraseña incorrectos'],401);
        session_regenerate_id(true);$_SESSION['admin']=['email'=>$email];out(['ok'=>true]);
    }
    if($path==='auth/logout'&&$method==='POST'){admin_required();$_SESSION=[];if(ini_get('session.use_cookies')){$p=session_get_cookie_params();setcookie(session_name(),'',time()-42000,$p['path'],$p['domain'],$p['secure'],$p['httponly']);}session_destroy();out(['ok'=>true]);}
    if($path==='portal/summary'&&$method==='GET'){
        $token=clean_s($_GET['token']??'',64);$row=lbdt_find_request_by_portal_token($token);if(!$row)out(['error'=>'El enlace privado no es válido.'],404);
        lbdt_expire_portal_quote_if_needed($row);
        $doc=db()->prepare("SELECT version_no,filename,created_at FROM request_documents WHERE request_id=? AND document_type='budget' ORDER BY version_no DESC LIMIT 1");
        $doc->execute([(int)$row['id']]);$latest=$doc->fetch()?:null;
        $invoice=db()->prepare("SELECT version_no,filename,created_at FROM request_documents WHERE request_id=? AND document_type='reservation_invoice' ORDER BY version_no DESC LIMIT 1");
        $invoice->execute([(int)$row['id']]);$latestInvoice=$invoice->fetch()?:null;
        $proof=db()->prepare("SELECT id,verification_status,uploaded_at,original_filename FROM request_payment_proofs WHERE request_id=? ORDER BY uploaded_at DESC,id DESC LIMIT 1");
        $proof->execute([(int)$row['id']]);$latestProof=$proof->fetch()?:null;
        $canRespond=($row['status']==='Presupuesto enviado' && !empty($row['quote_expires_at']));
        $canUploadProof=in_array((string)$row['status'],['Factura de reserva enviada','Justificante pendiente de corrección'],true) && !empty($row['reservation_invoice_sent_at']);
        $invoiceData=[];
        if($latestInvoice){
            $invoiceContent=db()->prepare("SELECT content_json FROM request_documents WHERE request_id=? AND document_type='reservation_invoice' ORDER BY version_no DESC LIMIT 1");
            $invoiceContent->execute([(int)$row['id']]);$invoiceData=db_json($invoiceContent->fetchColumn());
        }
        $songQuery=db()->prepare('SELECT selections_json,submitted_at,sheet_row FROM request_song_selections WHERE request_id=? LIMIT 1');
        $songQuery->execute([(int)$row['id']]);$selectionRow=$songQuery->fetch()?:null;
        $selection=$selectionRow?db_json($selectionRow['selections_json']):[];
        $repertoireSongs=[];$repertoireSettings=[];
        if((string)$row['status']==='Reserva cobrada'){
            $repertoireSettings=db_setting('ui_repertoire_settings',[])?:[];
            $catalogue=db_setting('ui_repertoire',[])?:[];
            foreach(is_array($catalogue)?$catalogue:[] as $song){
                if(is_array($song) && ($song['enabled']??true) && trim((string)($song['title']??''))!=='')
                    $repertoireSongs[]=['id'=>(string)($song['id']??''),'title'=>(string)$song['title'],'artist'=>(string)($song['artist']??''),'spotify_url'=>(string)($song['spotify_url']??'')];
            }
        }
        out([
            'id'=>(int)$row['id'],'couple_name'=>$row['couple_name'],'wedding_date'=>$row['wedding_date'],
            'venue'=>$row['venue'],'status'=>$row['status'],'quote_sent_at'=>$row['quote_sent_at'],
            'quote_expires_at'=>$row['quote_expires_at'],'has_budget'=>(bool)$latest,
            'budget_version'=>$latest?(int)$latest['version_no']:null,
            'can_respond'=>$canRespond,'billing_received'=>!empty($row['billing_json']),
            'has_invoice'=>(bool)$latestInvoice,'invoice_version'=>$latestInvoice?(int)$latestInvoice['version_no']:null,
            'invoice_number'=>$row['reservation_invoice_number']??null,'invoice_sent'=>!empty($row['reservation_invoice_sent_at']),
            'reservation_total'=>$invoiceData['reservation_total']??null,'has_payment_proof'=>(bool)$latestProof,
            'payment_proof_status'=>$latestProof['verification_status']??null,'can_upload_proof'=>$canUploadProof,
            'can_select_repertoire'=>(string)$row['status']==='Reserva cobrada',
            'repertoire_songs'=>$repertoireSongs,'repertoire_settings'=>$repertoireSettings,
            'repertoire_selection'=>$selection,'repertoire_submitted_at'=>$selectionRow['submitted_at']??null
        ]);
    }
    if($path==='portal/budget.pdf'&&$method==='GET'){
        $token=clean_s($_GET['token']??'',64);$row=lbdt_find_request_by_portal_token($token);if(!$row){http_response_code(404);exit;}
        if(empty($row['quote_sent_at'])){http_response_code(404);exit;}
        $q=db()->prepare("SELECT content_json,filename FROM request_documents WHERE request_id=? AND document_type='budget' ORDER BY version_no DESC LIMIT 1");
        $q->execute([(int)$row['id']]);$doc=$q->fetch();if(!$doc){http_response_code(404);exit;}
        $budget=db_json($doc['content_json']);$pdf=make_budget_pdf($row,$budget);
        header('Content-Type: application/pdf');header('Content-Length: '.strlen($pdf));
        header('Content-Disposition: inline; filename="'.str_replace('"','',(string)$doc['filename']).'"');
        echo $pdf;exit;
    }
    if($path==='portal/reservation-invoice.pdf'&&$method==='GET'){
        $token=clean_s($_GET['token']??'',64);$row=lbdt_find_request_by_portal_token($token);if(!$row){http_response_code(404);exit;}
        if(empty($row['reservation_invoice_sent_at'])){http_response_code(404);exit;}
        $q=db()->prepare("SELECT content_json,filename FROM request_documents WHERE request_id=? AND document_type='reservation_invoice' ORDER BY version_no DESC LIMIT 1");
        $q->execute([(int)$row['id']]);$doc=$q->fetch();if(!$doc){http_response_code(404);exit;}
        $pdf=make_reservation_invoice_pdf($row,db_json($doc['content_json']));
        header('Content-Type: application/pdf');header('Content-Length: '.strlen($pdf));
        header('Content-Disposition: inline; filename="'.str_replace('"','',(string)$doc['filename']).'"');
        echo $pdf;exit;
    }
    if($path==='portal/quote-response'&&$method==='POST'){
        $token=clean_s($b['token']??'',64);$response=clean_s($b['response']??'',12);
        if(!in_array($response,['accept','reject'],true))out(['error'=>'Respuesta no válida.'],400);
        $row=lbdt_find_request_by_portal_token($token);if(!$row)out(['error'=>'El enlace privado no es válido.'],404);
        lbdt_expire_portal_quote_if_needed($row);
        if(($row['status']??'')!=='Presupuesto enviado')out(['error'=>'Este presupuesto ya no admite respuestas desde el portal. Actualizad la página para ver su estado.'],409);
        $status=$response==='accept'?'Presupuesto aceptado':'Presupuesto rechazado';
        lbdt_set_request_status((int)$row['id'],$status,$response==='accept'?'budget_accepted_by_couple':'budget_rejected_by_couple',$response==='accept'?'La pareja ha aceptado el presupuesto desde su área privada.':'La pareja ha rechazado el presupuesto desde su área privada.',['response'=>$response],'couple');
        $updated=get_request_row((int)$row['id'])??$row;
        try{
            $key=$response==='accept'?'portal_quote_accepted_admin':'portal_quote_rejected_admin';
            $templates=get_email_templates();$tpl=$templates[$key]??[];
            $vars=['nombre_pareja'=>$row['couple_name'],'fecha_boda'=>lbdt_format_date($row['wedding_date']),'lugar'=>$row['venue'],'email'=>$row['email'],'id_solicitud'=>$row['id'],'enlace_area_personal'=>rtrim((string)cfg('app_url',''),'/').'/'];
            $subject=render_email_template((string)($tpl['subject']??($response==='accept'?'Presupuesto aceptado':'Presupuesto rechazado')),$vars);
            $body=render_email_template((string)($tpl['body']??('La pareja ha respondido: '.$response)),$vars);
            $adminEmail=(string)cfg('admin_email',cfg('mail_to',''));
            $sent=smtp_send_message($adminEmail,$subject,$body,(string)$row['email']);
            if($sent){
                $driveMailId=lbdt_archive_portal_email($updated,($response==='accept'?'Aviso-presupuesto-aceptado.txt':'Aviso-presupuesto-rechazado.txt'),$subject,$body);
                $emailId=lbdt_record_email((int)$row['id'],$key,$adminEmail,$subject,$body,$driveMailId,null,'Sistema');
                request_event((int)$row['id'],'portal_action_admin_notified','Administración notificada de la respuesta de la pareja.',['email_id'=>$emailId,'response'=>$response],'Sistema');
            }else{
                request_event((int)$row['id'],'portal_action_admin_notification_pending','La respuesta de la pareja está registrada, pero no se pudo enviar el aviso por correo a administración.',['response'=>$response],'Sistema');
            }
        }catch(Throwable $e){error_log('Portal action notification request '.(int)$row['id'].': '.$e->getMessage());}
        try{google_sync_request_workflow($updated);}catch(Throwable $e){error_log('Sheets portal response sync request '.(int)$row['id'].': '.$e->getMessage());}
        out(['ok'=>true,'status'=>$status]);
    }

    if($path==='requests'&&$method==='POST'){if(!rate_ok('request',12,3600))out(['error'=>'Se ha alcanzado el límite temporal de solicitudes.'],429);try{$res=finish_request($b);out($res,201);}catch(InvalidArgumentException $e){out(['error'=>$e->getMessage()],400);}}

    if($path==='portal/repertoire'&&$method==='POST'){
        $token=clean_s($b['token']??'',64);$row=lbdt_find_request_by_portal_token($token);if(!$row)out(['error'=>'El enlace privado no es válido.'],404);
        if((string)$row['status']!=='Reserva cobrada')out(['error'=>'El selector de repertorio estará disponible cuando la reserva esté cobrada.'],409);
        $ids=$b['song_ids']??[];if(!is_array($ids))out(['error'=>'La selección de canciones no es válida.'],400);
        $ids=array_values(array_unique(array_filter(array_map(static fn($v)=>clean_s($v,100),$ids))));
        if(!$ids)out(['error'=>'Seleccionad al menos una canción antes de enviar el repertorio.'],400);
        $settings=db_setting('ui_repertoire_settings',[])?:[];$max=max(0,(int)($settings['maxSelections']??0));
        if($max>0 && count($ids)>$max)out(['error'=>'Podéis seleccionar como máximo '.$max.' canciones.'],400);
        $catalogue=db_setting('ui_repertoire',[])?:[];$available=[];
        foreach(is_array($catalogue)?$catalogue:[] as $song){
            if(is_array($song) && ($song['enabled']??true)){
                $songId=clean_s($song['id']??'',100);
                if($songId!=='')$available[$songId]=[
                    'id'=>$songId,'title'=>clean_s($song['title']??'',160),'artist'=>clean_s($song['artist']??'',160),
                    'spotify_url'=>filter_var((string)($song['spotify_url']??''),FILTER_VALIDATE_URL)?clean_s($song['spotify_url'],500):''
                ];
            }
        }
        $selected=[];
        foreach($ids as $songId){if(!isset($available[$songId]))out(['error'=>'La selección incluye una canción que ya no está disponible. Actualizad la página.'],409);$selected[]=$available[$songId];}
        $notes=clean_s($b['notes']??'',2000);$selectionData=['selected'=>$selected,'notes'=>$notes];
        $id=(int)$row['id'];$json=json_encode($selectionData,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
        $save=db()->prepare('INSERT INTO request_song_selections(request_id,selections_json,submitted_at) VALUES(?,?,UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE selections_json=VALUES(selections_json),submitted_at=UTC_TIMESTAMP()');
        $save->execute([$id,$json]);
        lbdt_set_request_status($id,'Reserva cobrada','repertoire_selection_received','La pareja ha enviado o actualizado su selección de repertorio.',['selected_count'=>count($selected)],'couple');
        $updated=get_request_row($id)??$row;
        $selectionQuery=db()->prepare('SELECT submitted_at,sheet_row FROM request_song_selections WHERE request_id=?');
        $selectionQuery->execute([$id]);$selectionMeta=$selectionQuery->fetch()?:[];
        $selectionRow=['request_id'=>$id,'selected'=>$selected,'notes'=>$notes,'submitted_at'=>$selectionMeta['submitted_at']??gmdate('Y-m-d H:i:s'),'sheet_row'=>$selectionMeta['sheet_row']??null];
        try{
            $folder=google_ensure_request_folder($updated);
            if($folder)google_upload_text($folder,'Seleccion-repertorio-'.gmdate('Ymd-His').'.json',json_encode($selectionData,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_PRETTY_PRINT),'application/json');
        }catch(Throwable $e){error_log('Repertoire Drive archive request '.$id.': '.$e->getMessage());}
        $mailSent=false;
        try{
            $templates=get_email_templates();$tpl=$templates['repertoire_received_admin']??[];
            $lines=array_map(static fn($song)=>$song['title'].' — '.$song['artist'],$selected);
            $vars=['nombre_pareja'=>$row['couple_name'],'fecha_boda'=>lbdt_format_date($row['wedding_date']),
                'id_solicitud'=>$id,'canciones_seleccionadas'=>implode("\n",$lines),'observaciones'=>$notes?:'Sin observaciones',
                'enlace_area_personal'=>rtrim((string)cfg('app_url',''),'/').'/'];
            $subject=render_email_template((string)($tpl['subject']??'Selección de repertorio recibida · '.$row['couple_name']),$vars);
            $body=render_email_template((string)($tpl['body']??'La pareja ha enviado su repertorio. '.$vars['canciones_seleccionadas']),$vars);
            $adminEmail=(string)cfg('admin_email',cfg('mail_to',''));
            $mailSent=smtp_send_message($adminEmail,$subject,$body,(string)$row['email']);
            if($mailSent){
                $mailDrive=lbdt_archive_portal_email($updated,'Aviso-repertorio-recibido.txt',$subject,$body);
                $emailId=lbdt_record_email($id,'repertoire_received_admin',$adminEmail,$subject,$body,$mailDrive,null,'Sistema');
                request_event($id,'repertoire_admin_notified','Administración notificada de la recepción del repertorio.',['email_id'=>$emailId],'Sistema');
            }else{
                request_event($id,'repertoire_admin_notification_pending','La selección de repertorio está guardada, pero no se pudo enviar el aviso a administración.',['recipient'=>$adminEmail],'Sistema');
            }
        }catch(Throwable $e){error_log('Repertoire admin notification request '.$id.': '.$e->getMessage());}
        $selectionRow['submitted_at']=gmdate('Y-m-d H:i:s');
        try{google_sync_repertoire_selection($selectionRow,$updated);}catch(Throwable $e){error_log('Sheets repertoire sync request '.$id.': '.$e->getMessage());}
        try{google_sync_request_workflow($updated);}catch(Throwable $e){error_log('Sheets repertoire status sync request '.$id.': '.$e->getMessage());}
        out(['ok'=>true,'status'=>'Reserva cobrada','selected_count'=>count($selected),'adminEmailSent'=>$mailSent]);
    }

    if($path==='portal/payment-proof'&&$method==='POST'){
        $token=clean_s($b['token']??'',64);$row=lbdt_find_request_by_portal_token($token);if(!$row)out(['error'=>'El enlace privado no es válido.'],404);
        if(!in_array((string)$row['status'],['Factura de reserva enviada','Justificante pendiente de corrección'],true) || empty($row['reservation_invoice_sent_at']))out(['error'=>'Primero debe estar enviada la factura de reserva.'],409);
        $mime=strtolower(clean_s($b['mime_type']??'',100));
        $allowed=['application/pdf'=>'pdf','image/jpeg'=>'jpg','image/png'=>'png'];
        if(!isset($allowed[$mime]))out(['error'=>'Solo se admiten archivos PDF, JPG o PNG.'],400);
        $encoded=(string)($b['content_base64']??'');$content=base64_decode($encoded,true);
        if($content===false || $content==='')out(['error'=>'El archivo no se ha podido leer.'],400);
        $size=strlen($content);if($size>5*1024*1024)out(['error'=>'El archivo supera el límite de 5 MB.'],413);
        $valid=$mime==='application/pdf'?str_starts_with($content,'%PDF-'):($mime==='image/png'?substr($content,0,8)==="\x89PNG\r\n\x1a\n":substr($content,0,3)==="\xFF\xD8\xFF");
        if(!$valid)out(['error'=>'El contenido del archivo no coincide con su formato.'],400);
        $originalName=clean_s($b['filename']??('justificante.'.$allowed[$mime]),255);
        $ascii=function_exists('iconv')?iconv('UTF-8','ASCII//TRANSLIT//IGNORE',$originalName):$originalName;
        $safe=preg_replace('/[^A-Za-z0-9._-]+/','-',(string)$ascii);
        $filename='Justificante-reserva-'.$row['id'].'-'.gmdate('Ymd-His').'.'.$allowed[$mime];
        try{
            $folder=google_ensure_request_folder($row);
            if(!$folder)out(['error'=>'Google Drive no está conectado. No podemos guardar el justificante todavía.'],503);
            $driveId=google_upload_binary($folder,$filename,$mime,$content);
            if(!$driveId)out(['error'=>'Google Drive no ha devuelto el identificador del archivo.'],503);
        }catch(Throwable $e){error_log('Payment proof Drive upload request '.(int)$row['id'].': '.$e->getMessage());out(['error'=>'No se pudo guardar el justificante en Google Drive. Inténtalo de nuevo o contacta con nosotros.'],503);}
        $id=(int)$row['id'];$hash=hash('sha256',$content);
        $ins=db()->prepare("INSERT INTO request_payment_proofs(request_id,drive_file_id,original_filename,mime_type,file_size_bytes,file_sha256,verification_status) VALUES(?,?,?,?,?,?, 'pending')");
        $ins->execute([$id,$driveId,$originalName,$mime,$size,$hash]);$proofId=(int)db()->lastInsertId();
        lbdt_set_request_status($id,'Justificante recibido','payment_proof_uploaded','La pareja ha subido el justificante de pago de la reserva.',['proof_id'=>$proofId,'drive_file_id'=>$driveId,'filename'=>$originalName,'size'=>$size],'couple');
        $updated=get_request_row($id)??$row;
        $mailSent=false;
        try{
            $templates=get_email_templates();$tpl=$templates['portal_payment_proof_received_admin']??[];
            $vars=['nombre_pareja'=>$row['couple_name'],'fecha_boda'=>lbdt_format_date($row['wedding_date']),
                'id_solicitud'=>$id,'numero_factura'=>$row['reservation_invoice_number']??'','total_reserva'=>'',
                'nombre_archivo'=>$originalName,'enlace_area_personal'=>rtrim((string)cfg('app_url',''),'/').'/'];
            $subject=render_email_template((string)($tpl['subject']??'Justificante de reserva recibido · '.$row['couple_name']),$vars);
            $body=render_email_template((string)($tpl['body']??'La pareja ha subido el justificante de la solicitud #'.$id.'. Comprueba el ingreso real.'),$vars);
            $adminEmail=(string)cfg('admin_email',cfg('mail_to',''));
            $mailSent=smtp_send_message($adminEmail,$subject,$body,(string)$row['email']);
            if($mailSent){
                $mailDrive=lbdt_archive_portal_email($updated,'Aviso-justificante-recibido.txt',$subject,$body);
                $mailId=lbdt_record_email($id,'portal_payment_proof_received_admin',$adminEmail,$subject,$body,$mailDrive,null,'Sistema');
                request_event($id,'payment_proof_admin_notified','Administración notificada de la recepción del justificante.',['email_id'=>$mailId,'proof_id'=>$proofId,'drive_file_id'=>$mailDrive],'Sistema');
            }else{
                request_event($id,'payment_proof_admin_notification_pending','Justificante recibido, pero no se pudo enviar el aviso por correo a administración.',['proof_id'=>$proofId],'Sistema');
            }
        }catch(Throwable $e){error_log('Payment proof admin notification request '.$id.': '.$e->getMessage());}
        $proofRow=['id'=>$proofId,'request_id'=>$id,'drive_file_id'=>$driveId,'original_filename'=>$originalName,'mime_type'=>$mime,'file_size_bytes'=>$size,'file_sha256'=>$hash,'verification_status'=>'pending','uploaded_at'=>gmdate('Y-m-d H:i:s'),'sheet_row'=>null];
        try{google_sync_payment_proof($proofRow,$updated);}catch(Throwable $e){error_log('Sheets proof sync request '.$id.': '.$e->getMessage());}
        try{google_sync_request_workflow($updated);}catch(Throwable $e){error_log('Sheets proof request status sync '.$id.': '.$e->getMessage());}
        out(['ok'=>true,'status'=>'Justificante recibido','proof_id'=>$proofId,'adminEmailSent'=>$mailSent]);
    }

    if($path==='portal/billing-details'&&$method==='POST'){
        $token=clean_s($b['token']??'',64);$row=lbdt_find_request_by_portal_token($token);if(!$row)out(['error'=>'El enlace privado no es válido.'],404);
        if((string)$row['status']!=='Disponibilidad confirmada')out(['error'=>'Primero debemos confirmar la disponibilidad de la fecha. Actualizad el espacio privado.'],409);
        $incoming=$b['billing']??[];if(!is_array($incoming))out(['error'=>'Los datos de facturación no son válidos.'],400);
        $billing=[
            'legal_name'=>clean_s($incoming['legal_name']??'',180),
            'tax_id'=>clean_s($incoming['tax_id']??'',30),
            'address'=>clean_s($incoming['address']??'',240),
            'postcode'=>clean_s($incoming['postcode']??'',20),
            'city'=>clean_s($incoming['city']??'',120),
            'province'=>clean_s($incoming['province']??'',120),
            'country'=>clean_s($incoming['country']??'España',80)
        ];
        foreach(['legal_name'=>'Nombre o razón social','tax_id'=>'NIF/CIF','address'=>'Dirección fiscal','postcode'=>'Código postal','city'=>'Localidad','province'=>'Provincia','country'=>'País'] as $key=>$label){
            if($billing[$key]==='')out(['error'=>'Completa el campo obligatorio: '.$label.'.'],400);
        }
        $id=(int)$row['id'];
        $u=db()->prepare("UPDATE requests SET billing_json=?,status='Datos de facturación recibidos',last_action_by='couple',last_action_at=UTC_TIMESTAMP(),customer_action_pending=1 WHERE id=? AND status='Disponibilidad confirmada'");
        $u->execute([json_encode($billing,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),$id]);
        if($u->rowCount()<1)out(['error'=>'Los datos ya se han recibido o la solicitud ha cambiado de estado. Actualizad la página.'],409);
        $updated=get_request_row($id)??$row;
        $billingDriveId=null;
        try{
            $folder=google_ensure_request_folder($updated);
            if($folder)$billingDriveId=google_upload_text($folder,'Datos-de-facturacion.txt',json_encode($billing,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_PRETTY_PRINT));
        }catch(Throwable $e){error_log('Billing details Drive archive request '.$id.': '.$e->getMessage());}
        request_event($id,'billing_details_received','La pareja ha enviado sus datos de facturación desde el espacio privado.',['billing'=>$billing,'drive_file_id'=>$billingDriveId],'Pareja');
        $mailSent=false;
        try{
            $templates=get_email_templates();$tpl=$templates['portal_billing_received_admin']??[];
            $vars=[
                'nombre_pareja'=>$row['couple_name'],'fecha_boda'=>lbdt_format_date($row['wedding_date']),
                'lugar'=>$row['venue'],'id_solicitud'=>$id,'enlace_area_personal'=>rtrim((string)cfg('app_url',''),'/').'/',
                'billing_legal_name'=>$billing['legal_name'],'billing_tax_id'=>$billing['tax_id'],
                'billing_address'=>$billing['address'],'billing_postcode'=>$billing['postcode'],
                'billing_city'=>$billing['city'],'billing_province'=>$billing['province'],'billing_country'=>$billing['country']
            ];
            $subject=render_email_template((string)($tpl['subject']??'Datos de facturación recibidos · '.$row['couple_name']),$vars);
            $body=render_email_template((string)($tpl['body']??'Se han recibido los datos de facturación de la solicitud #'.$id.'.'),$vars);
            $adminEmail=(string)cfg('admin_email',cfg('mail_to',''));
            $mailSent=smtp_send_message($adminEmail,$subject,$body,(string)$row['email']);
            if($mailSent){
                $driveMailId=lbdt_archive_portal_email($updated,'Aviso-datos-facturacion-recibidos.txt',$subject,$body);
                $emailId=lbdt_record_email($id,'portal_billing_received_admin',$adminEmail,$subject,$body,$driveMailId,null,'Sistema');
                request_event($id,'billing_admin_notified','Administración notificada de la recepción de los datos de facturación.',['email_id'=>$emailId,'drive_file_id'=>$driveMailId],'Sistema');
            }else{
                request_event($id,'billing_admin_notification_pending','Los datos fiscales están guardados, pero no se pudo enviar el aviso por correo a administración.',['recipient'=>$adminEmail],'Sistema');
            }
        }catch(Throwable $e){error_log('Billing details notification request '.$id.': '.$e->getMessage());}
        try{google_sync_request_workflow($updated);}catch(Throwable $e){error_log('Sheets billing details sync request '.$id.': '.$e->getMessage());}
        out(['ok'=>true,'status'=>'Datos de facturación recibidos','adminEmailSent'=>$mailSent]);
    }

    if(str_starts_with($path,'admin/'))admin_required();
    if($path==='admin/requests'&&$method==='GET'){
        lbdt_process_quote_deadlines();
        $rows=db()->query('SELECT * FROM requests ORDER BY received_at DESC LIMIT 500')->fetchAll();
        $nowUtc=new DateTimeImmutable('now',new DateTimeZone('UTC'));
        $latest=db()->prepare("SELECT id,version_no,drive_file_id,content_hash,file_hash,created_at FROM request_documents WHERE request_id=? AND document_type='budget' ORDER BY version_no DESC LIMIT 1");
        $latestInvoice=db()->prepare("SELECT id,version_no,drive_file_id,filename,created_at FROM request_documents WHERE request_id=? AND document_type='reservation_invoice' ORDER BY version_no DESC LIMIT 1");
        $latestProof=db()->prepare("SELECT id,drive_file_id,original_filename,mime_type,file_size_bytes,verification_status,uploaded_at,verified_at,admin_note FROM request_payment_proofs WHERE request_id=? ORDER BY uploaded_at DESC,id DESC LIMIT 1");
        $latestSelection=db()->prepare("SELECT selections_json,submitted_at,sheet_row FROM request_song_selections WHERE request_id=? LIMIT 1");
        foreach($rows as &$r){
            correct_legacy_band_discount($r);
            $r['form_json']=db_json($r['form_json']);$r['budget_json']=db_json($r['budget_json']);$r['billing_json']=db_json($r['billing_json']??null);
            $latest->execute([(int)$r['id']]);$doc=$latest->fetch()?:null;
            $r['latestInvoice']=$latestInvoice->execute([(int)$r['id']])===false?null:($latestInvoice->fetch()?:null);
            $latestProof->execute([(int)$r['id']]);$r['latest_payment_proof']=$latestProof->fetch()?:null;
            $latestSelection->execute([(int)$r['id']]);$selectionRow=$latestSelection->fetch()?:null;
            $r['repertoire_selection']=$selectionRow?db_json($selectionRow['selections_json']):null;
            $r['repertoire_submitted_at']=$selectionRow['submitted_at']??null;
            $r['customer_action_pending']=(bool)($r['customer_action_pending']??0);
            $r['latest_budget_document']=$doc;
            $r['budget_matches_latest_pdf']=$doc ? hash_equals((string)$doc['content_hash'],request_budget_hash($r['budget_json'])) : false;
            $r['province']=lbdt_province_from_venue((string)$r['venue']);
            $followupAt=!empty($r['quote_followup_at'])?new DateTimeImmutable((string)$r['quote_followup_at'],new DateTimeZone('UTC')):null;
            $r['quote_followup_due']=($r['status']==='Presupuesto caducado' && $followupAt instanceof DateTimeImmutable && $nowUtc >= $followupAt);
        }
        out($rows);
    }
    if($path==='admin/settings'&&$method==='GET'){$out=[];$q=db()->query("SELECT setting_key,setting_json FROM app_settings WHERE setting_key LIKE 'ui_%'");foreach($q as $r)$out[substr($r['setting_key'],3)]=db_json($r['setting_json']);$out['prices']=array_merge(default_budget_prices(),$out['prices']??[]);$out['invoice_details']=array_merge(default_invoice_details(),is_array($out['invoice_details']??null)?$out['invoice_details']:[]);out($out);}
    if($path==='admin/settings/prices/reset'&&$method==='POST'){$prices=default_budget_prices();db_put_setting('ui_prices',$prices);out(['prices'=>$prices]);}
    if($path==='admin/email-templates'&&$method==='GET')out(['templates'=>get_email_templates()]);
    if($path==='admin/email-templates'&&$method==='PUT'){
        $incoming=$b['templates']??null;if(!is_array($incoming))out(['error'=>'Plantillas de correo no válidas.'],400);
        $templates=get_email_templates();
        foreach($templates as $key=>$tpl){$candidate=$incoming[$key]??[];if(!is_array($candidate))$candidate=[];$templates[$key]=['subject'=>clean_s($candidate['subject']??$tpl['subject'],200),'body'=>clean_s($candidate['body']??$tpl['body'],8000)];}
        db_put_setting('mail_templates',$templates);out(['ok'=>true,'templates'=>$templates]);
    }
    if(preg_match('#^admin/settings/(texts|questions|prices|extras|invoice_details|repertoire|repertoire_settings)$#',$path,$m)&&$method==='PUT'){$v=$b['value']??null;if(!is_array($v))out(['error'=>'Configuración no válida'],400);db_put_setting('ui_'.$m[1],$v);out(['ok'=>true]);}
    if(preg_match('#^admin/requests/(\\d+)/verify-reservation-payment$#',$path,$m)&&$method==='POST'){
        $id=(int)$m[1];$row=get_request_row($id);if(!$row)out(['error'=>'No se encuentra la solicitud.'],404);
        if((string)$row['status']!=='Justificante recibido')out(['error'=>'No hay un justificante pendiente de revisión para esta solicitud.'],409);
        $proofId=(int)($b['proof_id']??0);$verified=filter_var($b['verified']??false,FILTER_VALIDATE_BOOLEAN);
        $note=clean_s($b['note']??'',500);
        $latest=db()->prepare('SELECT * FROM request_payment_proofs WHERE request_id=? ORDER BY uploaded_at DESC,id DESC LIMIT 1');
        $latest->execute([$id]);$proof=$latest->fetch();
        if(!$proof || (int)$proof['id']!==$proofId)out(['error'=>'El justificante seleccionado ya no es el más reciente. Actualiza la solicitud.'],409);
        if((string)$proof['verification_status']!=='pending')out(['error'=>'Este justificante ya ha sido revisado.'],409);
        $admin=(string)($_SESSION['admin']['email']??'');
        if($verified){
            $u=db()->prepare("UPDATE request_payment_proofs SET verification_status='verified',verified_at=UTC_TIMESTAMP(),verified_by=?,admin_note=? WHERE id=?");
            $u->execute([$admin,$note,$proofId]);
            lbdt_set_request_status($id,'Reserva cobrada','reservation_payment_verified','Administración ha comprobado que el importe de la reserva se ha recibido en la cuenta bancaria.',['proof_id'=>$proofId,'drive_file_id'=>$proof['drive_file_id']],'admin');
            $updated=get_request_row($id)??$row;
            $token=bin2hex(random_bytes(32));
            $templates=get_email_templates();$tpl=$templates['reservation_confirmed_repertoire']??[];
            $repertoireSettings=db_setting('ui_repertoire_settings',[])?:[];
            $instructions=trim((string)($repertoireSettings['instructions']??'Acceded al espacio privado para seleccionar los temas de vuestra celebración.'));
            $vars=['nombre_pareja'=>$row['couple_name'],'fecha_boda'=>lbdt_format_date($row['wedding_date']),
                'lugar'=>$row['venue'],'numero_factura'=>$row['reservation_invoice_number']??'',
                'enlace_portal'=>rtrim((string)cfg('app_url',''),'/').'/#portal='.$token,
                'enlace_area_personal'=>rtrim((string)cfg('app_url',''),'/').'/',
                'indicaciones_repertorio'=>$instructions];
            $subject=render_email_template((string)($tpl['subject']??'¡Reserva confirmada! · La Banda del Titanic'),$vars);
            $body=render_email_template((string)($tpl['body']??'Hola {{nombre_pareja}}, hemos recibido correctamente la reserva. Podéis seleccionar el repertorio aquí: {{enlace_portal}}. {{indicaciones_repertorio}}'),$vars);
            $sent=false;
            try{$sent=smtp_send_message((string)$row['email'],$subject,$body,(string)cfg('admin_email',cfg('mail_to','')));}
            catch(Throwable $e){error_log('Reservation paid confirmation email request '.$id.': '.$e->getMessage());}
            if($sent){
                $tokenUpdate=db()->prepare('UPDATE requests SET portal_token_hash=?,portal_token_created_at=UTC_TIMESTAMP() WHERE id=?');
                $tokenUpdate->execute([hash('sha256',$token),$id]);
                $mailDrive=lbdt_archive_portal_email($updated,'Correo-reserva-confirmada-y-repertorio.txt',$subject,$body);
                $emailId=lbdt_record_email($id,'reservation_confirmed_repertoire',(string)$row['email'],$subject,$body,$mailDrive,null,'Sistema');
                request_event($id,'reservation_confirmation_email_sent','Confirmación de cobro y acceso al selector de repertorio enviados a la pareja.',['email_id'=>$emailId,'drive_file_id'=>$mailDrive],'Sistema');
            }else{
                request_event($id,'reservation_confirmation_email_pending','El cobro está verificado y la fecha está cerrada, pero no se pudo enviar el correo de confirmación y repertorio. Requiere reenvío.',['recipient'=>$row['email']],'Sistema');
            }
            $proof['verification_status']='verified';$proof['verified_at']=gmdate('Y-m-d H:i:s');$proof['verified_by']=$admin;$proof['admin_note']=$note;
            try{google_sync_payment_proof($proof,$updated);}catch(Throwable $e){error_log('Sheets proof verification sync request '.$id.': '.$e->getMessage());}
            try{google_sync_request_workflow($updated);}catch(Throwable $e){error_log('Sheets reservation paid status sync request '.$id.': '.$e->getMessage());}
            out(['ok'=>true,'status'=>'Reserva cobrada','confirmationEmailSent'=>$sent]);
        }
        if($note==='')$note='Necesitamos un justificante más claro o completo para poder verificar el ingreso.';
        $u=db()->prepare("UPDATE request_payment_proofs SET verification_status='rejected',verified_at=UTC_TIMESTAMP(),verified_by=?,admin_note=? WHERE id=?");
        $u->execute([$admin,$note,$proofId]);
        lbdt_set_request_status($id,'Justificante pendiente de corrección','payment_proof_rejected','Administración ha solicitado un nuevo justificante o una aclaración.',['proof_id'=>$proofId,'note'=>$note],'admin');
        $updated=get_request_row($id)??$row;
        $token=bin2hex(random_bytes(32));
        $templates=get_email_templates();$tpl=$templates['payment_proof_rejected_to_couple']??[];
        $vars=['nombre_pareja'=>$row['couple_name'],'fecha_boda'=>lbdt_format_date($row['wedding_date']),
            'motivo'=>$note,'enlace_portal'=>rtrim((string)cfg('app_url',''),'/').'/#portal='.$token,
            'enlace_area_personal'=>rtrim((string)cfg('app_url',''),'/').'/'];
        $subject=render_email_template((string)($tpl['subject']??'Necesitamos revisar el justificante de la reserva'),$vars);
        $body=render_email_template((string)($tpl['body']??'Hola {{nombre_pareja}}, necesitamos un nuevo justificante: {{motivo}}. Subidlo desde aquí: {{enlace_portal}}'),$vars);
        $sent=false;
        try{$sent=smtp_send_message((string)$row['email'],$subject,$body,(string)cfg('admin_email',cfg('mail_to','')));}
        catch(Throwable $e){error_log('Reservation proof correction email request '.$id.': '.$e->getMessage());}
        if($sent){
            $tokenUpdate=db()->prepare('UPDATE requests SET portal_token_hash=?,portal_token_created_at=UTC_TIMESTAMP() WHERE id=?');
            $tokenUpdate->execute([hash('sha256',$token),$id]);
            $mailDrive=lbdt_archive_portal_email($updated,'Correo-nuevo-justificante-solicitado.txt',$subject,$body);
            $emailId=lbdt_record_email($id,'payment_proof_rejected_to_couple',(string)$row['email'],$subject,$body,$mailDrive,null,'Sistema');
            request_event($id,'payment_proof_correction_email_sent','Petición de nuevo justificante enviada a la pareja.',['email_id'=>$emailId,'drive_file_id'=>$mailDrive],'Sistema');
        }else{
            request_event($id,'payment_proof_correction_email_pending','No se pudo enviar la petición de nuevo justificante a la pareja.',['recipient'=>$row['email']],'Sistema');
        }
        $proof['verification_status']='rejected';$proof['verified_at']=gmdate('Y-m-d H:i:s');$proof['verified_by']=$admin;$proof['admin_note']=$note;
        try{google_sync_payment_proof($proof,$updated);}catch(Throwable $e){error_log('Sheets proof rejection sync request '.$id.': '.$e->getMessage());}
        try{google_sync_request_workflow($updated);}catch(Throwable $e){error_log('Sheets proof correction status sync request '.$id.': '.$e->getMessage());}
        out(['ok'=>true,'status'=>'Justificante pendiente de corrección','emailSent'=>$sent]);
    }

    if(preg_match('#^admin/requests/(\d+)/availability/(initial-yes|initial-no)$#',$path,$m)&&$method==='POST'){
        $id=(int)$m[1];$action=$m[2];$row=get_request_row($id);if(!$row)out(['error'=>'No se encuentra la solicitud.'],404);
        $allowedInitial=['Pendiente','Solicitud recibida','En revisión','En preparación','Presupuesto preparado'];
        if(!in_array((string)$row['status'],$allowedInitial,true) || $row['availability_initial']!==null)out(['error'=>'La comprobación inicial de disponibilidad ya se ha realizado o la solicitud ha avanzado de fase.'],409);
        if($action==='initial-yes'){
            $u=db()->prepare('UPDATE requests SET availability_initial=1,availability_checked_at=UTC_TIMESTAMP() WHERE id=?');$u->execute([$id]);
            lbdt_set_request_status($id,'Disponibilidad comprobada','initial_availability_yes','Administración ha comprobado que inicialmente hay disponibilidad.',['availability'=>true],'admin');
            $updated=get_request_row($id);if($updated){try{google_sync_request_workflow($updated);}catch(Throwable $e){error_log('Sheets initial availability sync request '.$id.': '.$e->getMessage());}}
            out(['ok'=>true,'status'=>'Disponibilidad comprobada']);
        }
        $subject=clean_s($b['subject']??'',200);$body=clean_s($b['body']??'',8000);
        if(!$subject||!$body)out(['error'=>'El asunto y el mensaje son obligatorios.'],400);
        $variables=[
            'nombre_pareja'=>$row['couple_name'],'fecha_boda'=>lbdt_format_date($row['wedding_date']),
            'lugar'=>$row['venue'],'provincia'=>lbdt_province_from_venue((string)$row['venue']),
            'email'=>$row['email'],'telefono'=>$row['phone'],'invitados'=>$row['guests'],
            'modalidad'=>$row['performance'],'id_solicitud'=>$id,
            'enlace_area_personal'=>rtrim((string)cfg('app_url',''),'/').'/'
        ];
        $sent=send_templated_email('availability_no',(string)$row['email'],$variables,['subject'=>$subject,'body'=>$body]);
        if(!$sent)out(['error'=>'El servidor SMTP no está configurado o no ha enviado el correo.'],503);
        $driveMailId=null;
        try{
            $folder=google_ensure_request_folder($row);
            if($folder)$driveMailId=google_upload_text($folder,'Correo-fecha-no-disponible.txt',"Para: ".$row['email']."\nAsunto: ".$subject."\nEnviado: ".date('c')."\n\n".$body);
        }catch(Throwable $e){error_log('Email archive availability request '.$id.': '.$e->getMessage());}
        $ins=db()->prepare("INSERT INTO request_emails(request_id,template_key,recipient,subject,body,drive_file_id,send_status,actor_email,sent_at) VALUES(?,'availability_no',?,?,?,?,'sent',?,NOW())");
        $ins->execute([$id,$row['email'],$subject,$body,$driveMailId,(string)($_SESSION['admin']['email']??'')]);
        $emailId=(int)db()->lastInsertId();
        $u=db()->prepare("UPDATE requests SET availability_initial=0,availability_checked_at=UTC_TIMESTAMP() WHERE id=?");$u->execute([$id]);
        lbdt_set_request_status($id,'Fecha no disponible','initial_availability_no','Respuesta de no disponibilidad enviada; no se ha generado presupuesto.',['email_id'=>$emailId,'drive_file_id'=>$driveMailId],'admin');
        $updated=get_request_row($id);if($updated){try{google_sync_request_workflow($updated);}catch(Throwable $e){error_log('Sheets no-availability sync request '.$id.': '.$e->getMessage());}}
        out(['ok'=>true,'sent'=>true,'status'=>'Fecha no disponible','driveEmailSaved'=>(bool)$driveMailId]);
    }

    if(preg_match('#^admin/requests/(\\d+)/availability/(final-yes|final-no)$#',$path,$m)&&$method==='POST'){
        $id=(int)$m[1];$action=$m[2];$row=get_request_row($id);if(!$row)out(['error'=>'No se encuentra la solicitud.'],404);
        if((string)$row['status']!=='Presupuesto aceptado')out(['error'=>'Esta segunda comprobación solo está disponible después de que la pareja acepte el presupuesto.'],409);
        $subject=clean_s($b['subject']??'',200);$body=clean_s($b['body']??'',8000);
        if(!$subject||!$body)out(['error'=>'El asunto y el mensaje son obligatorios.'],400);
        $portalToken=null;$templateKey=$action==='final-yes'?'availability_yes':'availability_no_after_acceptance';
        $vars=[
            'nombre_pareja'=>$row['couple_name'],'fecha_boda'=>lbdt_format_date($row['wedding_date']),
            'lugar'=>$row['venue'],'provincia'=>lbdt_province_from_venue((string)$row['venue']),
            'email'=>$row['email'],'telefono'=>$row['phone'],'invitados'=>$row['guests'],
            'modalidad'=>$row['performance'],'id_solicitud'=>$id,
            'enlace_area_personal'=>rtrim((string)cfg('app_url',''),'/').'/'
        ];
        if($action==='final-yes'){
            $portalToken=bin2hex(random_bytes(32));
            $vars['enlace_portal']=rtrim((string)cfg('app_url',''),'/').'/#portal='.$portalToken;
            $vars['enlace_datos_facturacion']=$vars['enlace_portal'];
        }
        $sent=send_templated_email($templateKey,(string)$row['email'],$vars,['subject'=>$subject,'body'=>$body]);
        if(!$sent)out(['error'=>'El servidor SMTP no está configurado o no ha enviado el correo.'],503);
        if($portalToken!==null){
            $tokenUpdate=db()->prepare('UPDATE requests SET portal_token_hash=?,portal_token_created_at=UTC_TIMESTAMP() WHERE id=?');
            $tokenUpdate->execute([hash('sha256',$portalToken),$id]);
        }
        $driveMailId=lbdt_archive_portal_email($row,$action==='final-yes'?'Correo-disponibilidad-confirmada.txt':'Correo-fecha-no-disponible-tras-aceptacion.txt',$subject,$body);
        $emailId=lbdt_record_email($id,$templateKey,(string)$row['email'],$subject,$body,$driveMailId,null,(string)($_SESSION['admin']['email']??'Sistema'));
        if($action==='final-yes'){
            $u=db()->prepare('UPDATE requests SET availability_final=1,availability_final_checked_at=UTC_TIMESTAMP() WHERE id=?');$u->execute([$id]);
            lbdt_set_request_status($id,'Disponibilidad confirmada','final_availability_yes','Disponibilidad comprobada de nuevo y confirmada a la pareja.',['email_id'=>$emailId,'drive_file_id'=>$driveMailId],'admin');
            $newStatus='Disponibilidad confirmada';
        }else{
            $u=db()->prepare('UPDATE requests SET availability_final=0,availability_final_checked_at=UTC_TIMESTAMP() WHERE id=?');$u->execute([$id]);
            lbdt_set_request_status($id,'Fecha no disponible tras aceptación','final_availability_no','La fecha dejó de estar disponible después de que la pareja aceptara el presupuesto.',['email_id'=>$emailId,'drive_file_id'=>$driveMailId],'admin');
            $newStatus='Fecha no disponible tras aceptación';
        }
        $updated=get_request_row($id);if($updated){try{google_sync_request_workflow($updated);}catch(Throwable $e){error_log('Sheets final availability sync request '.$id.': '.$e->getMessage());}}
        out(['ok'=>true,'sent'=>true,'status'=>$newStatus,'driveEmailSaved'=>(bool)$driveMailId]);
    }

    if(preg_match('#^admin/requests/(\d+)/status$#',$path,$m)&&$method==='PUT'){
        $status=clean_s($b['status']??'',60);
        $allowed=['Solicitud recibida','Presupuesto preparado','Fecha no disponible','Presupuesto enviado','Presupuesto caducado','Presupuesto rechazado','Presupuesto aceptado','Disponibilidad confirmada','Fecha no disponible tras aceptación','Datos de facturación recibidos','Factura de reserva enviada','Justificante recibido','Justificante pendiente de corrección','Reserva cobrada','Pendiente','En revisión','En preparación','PDF generado','Enviado','Aceptado','Rechazado','Reservado'];
        if(!in_array($status,$allowed,true))out(['error'=>'Estado no válido'],400);
        $id=(int)$m[1];lbdt_set_request_status($id,$status,'status_changed','Estado actualizado manualmente por administración.',['status'=>$status],'admin');
        $row=get_request_row($id);if($row){try{google_sync_request_workflow($row);}catch(Throwable $e){error_log('Sheets status sync request '.$id.': '.$e->getMessage());}}
        out(['ok'=>true,'status'=>$status]);
    }
    if(preg_match('#^admin/requests/(\\d+)/reservation-invoice/generate$#',$path,$m)&&$method==='POST'){
        $id=(int)$m[1];$row=get_request_row($id);if(!$row)out(['error'=>'No se encuentra la solicitud.'],404);
        if(!in_array((string)$row['status'],['Datos de facturación recibidos','Factura de reserva enviada'],true))out(['error'=>'La factura solo puede prepararse después de recibir los datos de facturación.'],409);
        if(!empty($row['reservation_invoice_sent_at']))out(['error'=>'La factura ya se ha enviado. Para evitar duplicar numeración o documentos, no se puede generar otra desde aquí.'],409);
        $billing=db_json($row['billing_json']??null);if(!$billing)out(['error'=>'No hay datos de facturación guardados para esta solicitud.'],409);
        $budget=lbdt_normalize_budget_totals(db_json($row['budget_json']??[]));
        $issuer=array_merge(default_invoice_details(),db_setting('ui_invoice_details',[])?:[]);
        foreach(['legal_name'=>'razón social del emisor','tax_id'=>'NIF/CIF del emisor','address'=>'dirección fiscal del emisor','postcode'=>'código postal del emisor','city'=>'localidad del emisor','province'=>'provincia del emisor','country'=>'país del emisor','email'=>'correo del emisor','iban'=>'IBAN'] as $key=>$label){
            if(trim((string)($issuer[$key]??''))==='')out(['error'=>'Completa primero los datos de facturación de la banda: '.$label.'.'],409);
        }
        $number=clean_s($b['invoice_number']??'',80);
        if($number==='')out(['error'=>'Introduce el número de factura.'],400);
        if(!preg_match('/^[A-Za-z0-9][A-Za-z0-9\\/._-]{0,79}$/',$number))out(['error'=>'El número de factura contiene caracteres no permitidos.'],400);
        $existing=db()->prepare('SELECT id,reservation_invoice_number FROM requests WHERE reservation_invoice_number=? AND id<>? LIMIT 1');
        $existing->execute([$number,$id]);if($existing->fetch())out(['error'=>'Ese número de factura ya está asignado a otra solicitud.'],409);
        $amounts=lbdt_reservation_amounts($budget);
        if($amounts['reservation_total']<=0)out(['error'=>'El importe de la reserva calculado es cero. Revisa primero el presupuesto.'],409);
        $invoiceData=[
            'invoice_number'=>$number,
            'issue_date'=>(new DateTimeImmutable('now',new DateTimeZone('Europe/Madrid')))->format('d/m/Y'),
            'issuer'=>$issuer,'recipient'=>$billing,
            'reservation_rate'=>$amounts['reservation_rate'],'vat_rate'=>$amounts['vat_rate'],
            'reservation_base'=>$amounts['reservation_base'],'reservation_vat'=>$amounts['reservation_vat'],'reservation_total'=>$amounts['reservation_total'],
            'budget_base'=>(float)($budget['base']??0),'budget_total'=>(float)($budget['total']??0)
        ];
        $candidateJson=json_encode($invoiceData,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
        $candidateHash=hash('sha256',$candidateJson);
        $prior=db()->prepare("SELECT * FROM request_documents WHERE request_id=? AND document_type='reservation_invoice' ORDER BY version_no DESC LIMIT 1");
        $prior->execute([$id]);$existingDoc=$prior->fetch();
        if($existingDoc){
            $existingInvoice=db_json($existingDoc['content_json']);
            $sameNumber=(string)($existingInvoice['invoice_number']??'')===$number;
            $sameContent=hash_equals((string)$existingDoc['content_hash'],$candidateHash);
            if($sameNumber && $sameContent){
                out(['ok'=>true,'invoiceNumber'=>$number,'version'=>(int)$existingDoc['version_no'],'documentId'=>(int)$existingDoc['id'],'filename'=>$existingDoc['filename'],'driveSaved'=>(bool)$existingDoc['drive_file_id'],'pdfUrl'=>'/api/admin/requests/'.$id.'/reservation-invoice.pdf?version='.(int)$existingDoc['version_no'],'amounts'=>$amounts,'alreadyGenerated'=>true]);
            }
            try{google_sync_invoice_record($existingDoc,$row,$existingInvoice,'Sustituida antes del envío');}
            catch(Throwable $e){error_log('Sheets superseded invoice sync request '.$id.': '.$e->getMessage());}
        }
        $pdf=make_reservation_invoice_pdf($row,$invoiceData);$fileHash=hash('sha256',$pdf);
        $contentJson=json_encode($invoiceData,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
        $contentHash=hash('sha256',$contentJson);
        $q=db()->prepare("SELECT COALESCE(MAX(version_no),0)+1 AS next_version FROM request_documents WHERE request_id=? AND document_type='reservation_invoice'");
        $q->execute([$id]);$version=(int)$q->fetchColumn();
        $filename=lbdt_invoice_pdf_filename($number);
        if($version>1)$filename=substr($filename,0,-4).'-v'.$version.'.pdf';
        $driveId=null;
        try{$folder=google_ensure_request_folder($row);if($folder)$driveId=google_upload_pdf($folder,$filename,$pdf);}
        catch(Throwable $e){error_log('Reservation invoice Drive upload request '.$id.': '.$e->getMessage());}
        $ins=db()->prepare("INSERT INTO request_documents(request_id,document_type,version_no,filename,drive_file_id,content_json,content_hash,file_hash,created_by) VALUES(?,'reservation_invoice',?,?,?,?,?,?,?)");
        $ins->execute([$id,$version,$filename,$driveId,$contentJson,$contentHash,$fileHash,(string)($_SESSION['admin']['email']??'')]);
        $documentId=(int)db()->lastInsertId();
        $u=db()->prepare('UPDATE requests SET reservation_invoice_number=? WHERE id=?');$u->execute([$number,$id]);
        request_event($id,'reservation_invoice_generated','Factura de reserva generada · nº '.$number.' · versión '.$version,['version'=>$version,'document_id'=>$documentId,'drive_file_id'=>$driveId,'amounts'=>$amounts]);
        $updated=get_request_row($id)??$row;
        try{google_sync_invoice_record(['id'=>$documentId,'version_no'=>$version,'drive_file_id'=>$driveId,'sheet_row'=>null],$updated,$invoiceData,'Preparada');}
        catch(Throwable $e){error_log('Sheets invoice sync request '.$id.': '.$e->getMessage());}
        out(['ok'=>true,'invoiceNumber'=>$number,'version'=>$version,'documentId'=>$documentId,'filename'=>$filename,'driveSaved'=>(bool)$driveId,'pdfUrl'=>'/api/admin/requests/'.$id.'/reservation-invoice.pdf?version='.$version,'amounts'=>$amounts]);
    }
    if(preg_match('#^admin/requests/(\\d+)/send-reservation-invoice$#',$path,$m)&&$method==='POST'){
        $id=(int)$m[1];$row=get_request_row($id);if(!$row)out(['error'=>'No se encuentra la solicitud.'],404);
        if(!in_array((string)$row['status'],['Datos de facturación recibidos','Factura de reserva enviada'],true))out(['error'=>'La solicitud no está preparada para enviar la factura.'],409);
        $q=db()->prepare("SELECT * FROM request_documents WHERE request_id=? AND document_type='reservation_invoice' ORDER BY version_no DESC LIMIT 1");
        $q->execute([$id]);$doc=$q->fetch();if(!$doc)out(['error'=>'Genera primero la factura y revisa su PDF.'],409);
        $invoiceData=db_json($doc['content_json']);$pdf=make_reservation_invoice_pdf($row,$invoiceData);
        if(!hash_equals((string)$doc['file_hash'],hash('sha256',$pdf)))out(['error'=>'La factura no coincide con la versión guardada. Regenera el documento antes de enviarlo.'],409);
        $subject=clean_s($b['subject']??'',200);$body=clean_s($b['body']??'',8000);
        if(!$subject||!$body)out(['error'=>'El asunto y el mensaje son obligatorios.'],400);
        $token=bin2hex(random_bytes(32));
        $vars=[
            'nombre_pareja'=>$row['couple_name'],'fecha_boda'=>lbdt_format_date($row['wedding_date']),
            'lugar'=>$row['venue'],'numero_factura'=>$invoiceData['invoice_number']??$row['reservation_invoice_number'],
            'total_reserva'=>pdf_money($invoiceData['reservation_total']??0),'iban'=>$invoiceData['issuer']['iban']??'',
            'id_solicitud'=>$id,'enlace_area_personal'=>rtrim((string)cfg('app_url',''),'/').'/',
            'enlace_portal'=>rtrim((string)cfg('app_url',''),'/').'/#portal='.$token
        ];
        $sent=send_templated_email('reservation_invoice_to_couple',(string)$row['email'],$vars,['subject'=>$subject,'body'=>$body],
            [['filename'=>$doc['filename'],'mime'=>'application/pdf','content'=>$pdf]]);
        if(!$sent)out(['error'=>'El servidor SMTP no está configurado o no ha enviado el correo.'],503);
        $tokenUpdate=db()->prepare('UPDATE requests SET portal_token_hash=?,portal_token_created_at=UTC_TIMESTAMP() WHERE id=?');
        $tokenUpdate->execute([hash('sha256',$token),$id]);
        $driveMailId=lbdt_archive_portal_email($row,'Correo-factura-reserva-'.$doc['version_no'].'.txt',$subject,$body);
        $emailId=lbdt_record_email($id,'reservation_invoice_to_couple',(string)$row['email'],$subject,$body,$driveMailId,(int)$doc['id'],(string)($_SESSION['admin']['email']??''));
        lbdt_set_request_status($id,'Factura de reserva enviada','reservation_invoice_sent','Factura de reserva enviada a la pareja.',['invoice_number'=>$invoiceData['invoice_number']??'','document_version'=>(int)$doc['version_no'],'email_id'=>$emailId,'drive_file_id'=>$driveMailId],'admin');
        $u=db()->prepare('UPDATE requests SET reservation_invoice_sent_at=UTC_TIMESTAMP() WHERE id=?');$u->execute([$id]);
        $updated=get_request_row($id);if($updated){
            try{google_sync_request_workflow($updated);}catch(Throwable $e){error_log('Sheets invoice send sync request '.$id.': '.$e->getMessage());}
            try{google_sync_invoice_record($doc,$updated,$invoiceData,'Enviada');}catch(Throwable $e){error_log('Sheets invoice sent sync request '.$id.': '.$e->getMessage());}
        }
        out(['ok'=>true,'sent'=>true,'status'=>'Factura de reserva enviada','driveEmailSaved'=>(bool)$driveMailId]);
    }
    if(preg_match('#^admin/requests/(\\d+)/reservation-invoice.pdf$#',$path,$m)&&$method==='GET'){
        $id=(int)$m[1];$row=get_request_row($id);if(!$row){http_response_code(404);exit;}
        $version=(int)($_GET['version']??0);
        if($version>0){
            $q=db()->prepare("SELECT content_json,filename FROM request_documents WHERE request_id=? AND document_type='reservation_invoice' AND version_no=?");
            $q->execute([$id,$version]);
        }else{
            $q=db()->prepare("SELECT content_json,filename FROM request_documents WHERE request_id=? AND document_type='reservation_invoice' ORDER BY version_no DESC LIMIT 1");
            $q->execute([$id]);
        }
        $doc=$q->fetch();if(!$doc){http_response_code(404);exit;}
        $pdf=make_reservation_invoice_pdf($row,db_json($doc['content_json']));
        header('Content-Type: application/pdf');header('Content-Length: '.strlen($pdf));
        $download=($_GET['download']??'')==='1';header('Content-Disposition: '.($download?'attachment':'inline').'; filename="'.str_replace('"','',$doc['filename']).'"');
        echo $pdf;exit;
    }
    if(preg_match('#^admin/requests/(\\d+)/acknowledge-customer-action$#',$path,$m)&&$method==='POST'){
        $id=(int)$m[1];$row=get_request_row($id);if(!$row)out(['error'=>'No se encuentra la solicitud.'],404);
        $u=db()->prepare('UPDATE requests SET customer_action_pending=0 WHERE id=? AND customer_action_pending=1');
        $u->execute([$id]);
        if($u->rowCount()>0)request_event($id,'customer_action_reviewed','Administración ha revisado la última acción de la pareja.',['status'=>$row['status']]);
        out(['ok'=>true,'reviewed'=>true]);
    }
    if(preg_match('#^admin/requests/(\d+)/communications$#',$path,$m)&&$method==='GET'){
        $q=db()->prepare('SELECT id,template_key,recipient,subject,body,send_status,drive_file_id,sent_at,created_at FROM request_emails WHERE request_id=? ORDER BY created_at ASC,id ASC');
        $q->execute([(int)$m[1]]);out($q->fetchAll());
    }
    if(preg_match('#^admin/requests/(\d+)/history$#',$path,$m)&&$method==='GET'){
        $q=db()->prepare('SELECT event_type,description,metadata_json,actor_email,created_at FROM request_events WHERE request_id=? ORDER BY created_at ASC,id ASC');
        $q->execute([(int)$m[1]]);$events=$q->fetchAll();foreach($events as &$event)$event['metadata_json']=db_json($event['metadata_json']);out($events);
    }
    if(preg_match('#^admin/requests/(\d+)/send-budget$#',$path,$m)&&$method==='POST'){
        $id=(int)$m[1];$row=get_request_row($id);if(!$row)out(['error'=>'No se encuentra la solicitud.'],404);
        $quoteEditableStatuses=['Disponibilidad comprobada','Presupuesto preparado','Presupuesto enviado','En preparación','PDF generado'];
        if(!in_array((string)$row['status'],$quoteEditableStatuses,true))out(['error'=>'El presupuesto ya no está en una fase que permita enviarlo o reenviarlo. Revisa el estado de la solicitud.'],409);
        if((int)($row['availability_initial']??0)!==1)out(['error'=>'Antes de generar y enviar un presupuesto debes marcar que inicialmente hay disponibilidad.'],409);
        $q=db()->prepare("SELECT * FROM request_documents WHERE request_id=? AND document_type='budget' ORDER BY version_no DESC LIMIT 1");$q->execute([$id]);$doc=$q->fetch();
        if(!$doc)out(['error'=>'Primero debes generar el PDF del presupuesto.'],409);
        $currentBudget=db_json($row['budget_json']);$currentHash=request_budget_hash($currentBudget);
        if(!hash_equals((string)$doc['content_hash'],$currentHash))out(['error'=>'Has modificado el presupuesto después de generar el PDF. Guarda los cambios y genera una nueva versión antes de enviarlo.'],409);
        $budget=db_json($doc['content_json']);$pdf=make_budget_pdf($row,$budget);
        if(!hash_equals((string)$doc['file_hash'],hash('sha256',$pdf)))out(['error'=>'No se ha podido validar la versión del PDF. Genera de nuevo el documento.'],409);
        $subject=clean_s($b['subject']??'',200);$body=clean_s($b['body']??'',8000);
        if(!$subject||!$body)out(['error'=>'El asunto y el mensaje del correo son obligatorios.'],400);
        $portalToken=bin2hex(random_bytes(32));
        $variables=[
            'nombre_pareja'=>$row['couple_name'],'fecha_boda'=>lbdt_format_date($row['wedding_date']),
            'lugar'=>$row['venue'],'provincia'=>lbdt_province_from_venue((string)$row['venue']),
            'email'=>$row['email'],'telefono'=>$row['phone'],'invitados'=>$row['guests'],
            'modalidad'=>$row['performance'],'id_solicitud'=>$id,
            'enlace_area_personal'=>rtrim((string)cfg('app_url',''),'/').'/',
            'enlace_portal'=>rtrim((string)cfg('app_url',''),'/').'/#portal='.$portalToken
        ];
        $sent=send_templated_email('budget_to_couple',(string)$row['email'],$variables,
            ['subject'=>$subject,'body'=>$body],
            [['filename'=>$doc['filename'],'mime'=>'application/pdf','content'=>$pdf]]
        );
        if(!$sent)out(['error'=>'El servidor SMTP no está configurado o no ha enviado el correo.'],503);
        // El enlace nuevo se activa solo después de confirmar el envío SMTP.
        $tokenUpdate=db()->prepare('UPDATE requests SET portal_token_hash=?,portal_token_created_at=UTC_TIMESTAMP() WHERE id=?');
        $tokenUpdate->execute([hash('sha256',$portalToken),$id]);
        $driveMailId=null;
        try{
            $folder=google_ensure_request_folder($row);
            if($folder){
                $archive="Para: ".$row['email']."\nAsunto: ".$subject."\nEnviado: ".date('c')."\n\n".$body;
                $driveMailId=google_upload_text($folder,'Correo-presupuesto-v'.$doc['version_no'].'.txt',$archive);
            }
        }catch(Throwable $e){error_log('Email archive Drive request '.$id.': '.$e->getMessage());}
        $actor=(string)($_SESSION['admin']['email']??'');
        $ins=db()->prepare("INSERT INTO request_emails(request_id,template_key,recipient,subject,body,attachment_document_id,drive_file_id,send_status,actor_email,sent_at) VALUES(?,'budget_to_couple',?,?,?,?,?,'sent',?,NOW())");
        $ins->execute([$id,$row['email'],$subject,$body,(int)$doc['id'],$driveMailId,$actor]);
        $u=db()->prepare("UPDATE requests SET status='Presupuesto enviado',quote_sent_at=UTC_TIMESTAMP(),quote_expires_at=DATE_ADD(UTC_TIMESTAMP(),INTERVAL 30 DAY),quote_followup_at=DATE_ADD(UTC_TIMESTAMP(),INTERVAL 90 DAY),last_action_by='admin',last_action_at=UTC_TIMESTAMP() WHERE id=?");$u->execute([$id]);
        request_event($id,'budget_email_sent','Presupuesto enviado a la pareja con PDF adjunto.',['document_version'=>(int)$doc['version_no'],'email_id'=>(int)db()->lastInsertId(),'valid_days'=>30,'followup_days'=>90]);
        $row=get_request_row($id);if($row){try{google_sync_request_workflow($row);}catch(Throwable $e){error_log('Sheets email status update: '.$e->getMessage());}}
        out(['ok'=>true,'sent'=>true,'status'=>'Presupuesto enviado','driveEmailSaved'=>(bool)$driveMailId]);
    }
    if(preg_match('#^admin/requests/(\d+)/budget$#',$path,$m)&&$method==='PUT'){
        $budget=$b['budget']??null;if(!is_array($budget))out(['error'=>'Presupuesto no válido'],400);
        $id=(int)$m[1];$existingRow=get_request_row($id);if(!$existingRow)out(['error'=>'No se encuentra la solicitud.'],404);
        $quoteEditableStatuses=['Disponibilidad comprobada','Presupuesto preparado','Presupuesto enviado','En preparación','PDF generado'];
        if(!in_array((string)$existingRow['status'],$quoteEditableStatuses,true))out(['error'=>'El presupuesto no se puede modificar después de aceptar, rechazar, caducar o cerrar la solicitud.'],409);
        if((int)($existingRow['availability_initial']??0)!==1)out(['error'=>'Primero debes comprobar que inicialmente hay disponibilidad.'],409);
        $budget=lbdt_normalize_budget_totals($budget);
        $q=db()->prepare('UPDATE requests SET budget_json=? WHERE id=?');
        $q->execute([json_encode($budget,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),$id]);
        $row=get_request_row($id);
        if($row && in_array((string)$row['status'],['Pendiente','Solicitud recibida','En revisión','En preparación','PDF generado','Presupuesto preparado','Disponibilidad comprobada'],true)){
            lbdt_set_request_status($id,'Presupuesto preparado','budget_updated','Presupuesto interno guardado o modificado.',['status'=>'Presupuesto preparado'],'admin');
            $row=get_request_row($id);
        } else {
            request_event($id,'budget_updated','Presupuesto interno guardado o modificado.');
        }if($row){try{google_sync_request_workflow($row);}catch(Throwable $e){error_log('Sheets budget update: '.$e->getMessage());}}
        out(['ok'=>true]);
    }
    if(preg_match('#^admin/requests/(\d+)/generate-pdf$#',$path,$m)&&$method==='POST'){
        $id=(int)$m[1];$row=get_request_row($id);if(!$row)out(['error'=>'No se encuentra la solicitud.'],404);
        $quoteEditableStatuses=['Disponibilidad comprobada','Presupuesto preparado','Presupuesto enviado','En preparación','PDF generado'];
        if(!in_array((string)$row['status'],$quoteEditableStatuses,true))out(['error'=>'No se puede generar o modificar el presupuesto en el estado actual de la solicitud.'],409);
        if((int)($row['availability_initial']??0)!==1)out(['error'=>'Antes de generar el PDF debes marcar que inicialmente hay disponibilidad.'],409);
        $budget=lbdt_normalize_budget_totals(db_json($row['budget_json']));
        $budget['pdfCreatedAt']=(new DateTimeImmutable('now',new DateTimeZone('Europe/Madrid')))->format('Y-m-d');
        $contentJson=json_encode($budget,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
        $budgetUpdate=db()->prepare('UPDATE requests SET budget_json=? WHERE id=?');
        $budgetUpdate->execute([$contentJson,$id]);
        $row['budget_json']=$budget;
        $contentHash=hash('sha256',$contentJson);$pdf=make_budget_pdf($row,$budget);$fileHash=hash('sha256',$pdf);
        $q=db()->prepare("SELECT COALESCE(MAX(version_no),0)+1 AS next_version FROM request_documents WHERE request_id=? AND document_type='budget'");
        $q->execute([$id]);$version=(int)$q->fetchColumn();$filename=lbdt_budget_pdf_filename($row);$driveId=null;
        try{$folder=google_ensure_request_folder($row);if($folder)$driveId=google_upload_pdf($folder,$filename,$pdf);}
        catch(Throwable $e){error_log('PDF Drive upload request '.$id.': '.$e->getMessage());}
        $actor=(string)($_SESSION['admin']['email']??'');
        $ins=db()->prepare("INSERT INTO request_documents(request_id,document_type,version_no,filename,drive_file_id,content_json,content_hash,file_hash,created_by) VALUES(?,'budget',?,?,?,?,?,?,?)");
        $ins->execute([$id,$version,$filename,$driveId,$contentJson,$contentHash,$fileHash,$actor]);
        $documentId=(int)db()->lastInsertId();
        $rowBefore=get_request_row($id);
        if($rowBefore && in_array((string)$rowBefore['status'],['Pendiente','Solicitud recibida','En revisión','En preparación','PDF generado','Presupuesto preparado','Disponibilidad comprobada'],true)){
            lbdt_set_request_status($id,'Presupuesto preparado','budget_pdf_generated','PDF de presupuesto generado · versión '.$version,['version'=>$version,'document_id'=>$documentId,'drive_file_id'=>$driveId,'status'=>'Presupuesto preparado'],'admin');
        } else {
            request_event($id,'budget_pdf_generated','PDF de presupuesto generado · versión '.$version,['version'=>$version,'document_id'=>$documentId,'drive_file_id'=>$driveId]);
        }
        $row=get_request_row($id);if($row){try{google_sync_request_workflow($row);}catch(Throwable $e){error_log('Sheets PDF status update: '.$e->getMessage());}}
        out(['ok'=>true,'version'=>$version,'documentId'=>$documentId,'filename'=>$filename,'driveSaved'=>(bool)$driveId,'driveFileId'=>$driveId,'budgetHash'=>$contentHash]);
    }
    if(preg_match('#^admin/requests/(\d+)/pdf$#',$path,$m)&&$method==='GET'){
        $id=(int)$m[1];$r=get_request_row($id);if(!$r){http_response_code(404);exit;}
        $version=(int)($_GET['version']??0);
        if($version>0){
            $q=db()->prepare("SELECT content_json,filename FROM request_documents WHERE request_id=? AND document_type='budget' AND version_no=?");
            $q->execute([$id,$version]);$doc=$q->fetch();if(!$doc){http_response_code(404);exit;}
            $budget=db_json($doc['content_json']);$filename=$doc['filename'];
        }else{$budget=db_json($r['budget_json']);$filename=lbdt_budget_pdf_filename($r);}
        $pdf=make_budget_pdf($r,$budget);header('Content-Type: application/pdf');header('Content-Length: '.strlen($pdf));
        $download=($_GET['download']??'')==='1';header('Content-Disposition: '.($download?'attachment':'inline').'; filename="'.str_replace('"','',$filename).'"');
        echo $pdf;exit;
    }
    if($path==='admin/google-status'&&$method==='GET'){$q=db()->query('SELECT id FROM google_credentials WHERE id=1')->fetch();out(['connected'=>(bool)$q]);}
    if($path==='admin/google/connect'&&$method==='GET'){header('Location: /auth/google/start',true,302);exit;}
    out(['error'=>'Ruta no encontrada'],404);
} catch(Throwable $e) { error_log('LBDT API '.$path.': '.$e->getMessage());out(['error'=>'Se ha producido un error. Comprueba la configuración del sitio o inténtalo de nuevo.'],500); }