<?php
require_once __DIR__ . '/config.php';require_once __DIR__ . '/inc/db.php';require_once __DIR__ . '/inc/google.php';
$https=(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off')||($_SERVER['HTTP_X_FORWARDED_PROTO']??'')==='https';session_name('lbdt.sid');session_set_cookie_params(['lifetime'=>0,'path'=>'/','secure'=>$https,'httponly'=>true,'samesite'=>'Lax']);session_start();
if(empty($_SESSION['admin']['email'])){http_response_code(401);exit('Inicia sesión en el área personal antes de conectar Google.');}
$action=$_GET['action']??'';$client=(string)cfg('google_client_id','');$secret=(string)cfg('google_client_secret','');$redirect=(string)cfg('google_redirect_uri','');
if(!$client||!$secret||!$redirect||str_starts_with($client,'PEGA_AQUI')){http_response_code(503);exit('Faltan las credenciales OAuth de Google en config.local.php.');}
if($action==='start'){
  $state=bin2hex(random_bytes(24));$_SESSION['google_oauth_state']=$state;
  $params=['client_id'=>$client,'redirect_uri'=>$redirect,'response_type'=>'code','scope'=>implode(' ',['https://www.googleapis.com/auth/drive.file','https://www.googleapis.com/auth/spreadsheets']),'access_type'=>'offline','prompt'=>'consent','include_granted_scopes'=>'true','state'=>$state];
  header('Location: https://accounts.google.com/o/oauth2/v2/auth?'.http_build_query($params),true,302);exit;
}
if($action==='callback'){
  if(!isset($_GET['state'],$_SESSION['google_oauth_state'])||!hash_equals($_SESSION['google_oauth_state'],(string)$_GET['state'])){http_response_code(400);exit('Estado OAuth no válido. Vuelve a iniciar la conexión desde el área personal.');}
  unset($_SESSION['google_oauth_state']);if(isset($_GET['error'])){http_response_code(400);exit('Google no ha autorizado la conexión.');}
  try{google_save_oauth_code((string)($_GET['code']??''));google_resource_setup();header('Location: /?google=connected',true,302);exit;}catch(Throwable $e){error_log('OAuth callback: '.$e->getMessage());http_response_code(500);exit('No se pudo completar la conexión con Google. Comprueba las credenciales y los permisos.');}
}
http_response_code(404);exit('Ruta no encontrada.');