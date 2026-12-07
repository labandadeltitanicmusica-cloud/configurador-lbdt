<?php
require_once __DIR__ . '/../config.php';
function db(): PDO {
    static $pdo = null;
    if ($pdo instanceof PDO) return $pdo;
    $host = (string)cfg('db_host', ''); $name = (string)cfg('db_name', '');
    $user = (string)cfg('db_user', ''); $pass = (string)cfg('db_password', '');
    if (!$host || !$name || !$user || !$pass || str_starts_with($pass, 'PEGA_AQUI')) {
        throw new RuntimeException('Falta completar la configuración privada de MySQL en config.local.php.');
    }
    $dsn = 'mysql:host=' . $host . ';port=' . (int)cfg('db_port',3306) . ';dbname=' . $name . ';charset=utf8mb4';
    $pdo = new PDO($dsn, $user, $pass, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES=>false]);
    return $pdo;
}
function db_json($value) { if (is_array($value) || is_object($value)) return $value; if (!is_string($value) || $value==='') return []; $decoded=json_decode($value,true); return json_last_error()===JSON_ERROR_NONE?$decoded:[]; }
function db_setting(string $key, $default=null) { $s=db()->prepare('SELECT setting_json FROM app_settings WHERE setting_key=?');$s->execute([$key]);$r=$s->fetch();return $r?db_json($r['setting_json']):$default; }
function db_put_setting(string $key, $value): void { $s=db()->prepare('INSERT INTO app_settings(setting_key,setting_json) VALUES(?,?) ON DUPLICATE KEY UPDATE setting_json=VALUES(setting_json)');$s->execute([$key,json_encode($value,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)]); }