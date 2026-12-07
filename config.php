<?php
// Carga de configuración privada. En producción, config.local.php contiene las claves del propietario.
$local = __DIR__ . '/config.local.php';
$config = file_exists($local) ? require $local : require __DIR__ . '/config.example.php';
if (!is_array($config)) { http_response_code(500); exit('Configuración no válida.'); }
function cfg(string $key, $default = null) { global $config; return $config[$key] ?? $default; }