<?php
/**
 * Configuración de ejemplo para el configurador de La Banda del Titanic.
 * Copiar este archivo como config.local.php y completar los valores en Hostinger.
 * NO subir config.local.php a GitHub ni compartirlo.
 */
return [
    'app_url' => 'https://configurador.labandadeltitanic.com',
    'admin_email' => 'TU_CORREO_DE_ADMINISTRACION',
    'admin_password_hash' => 'PEGA_AQUI_EL_HASH_BCRYPT_QUE_YA_GENERASTE',

    'db_host' => 'SERVIDOR_MYSQL_DE_HOSTINGER',
    'db_port' => 3306,
    'db_name' => 'NOMBRE_DE_LA_BASE_MYSQL',
    'db_user' => 'USUARIO_MYSQL',
    'db_password' => 'PEGA_AQUI_LA_CONTRASENA_MYSQL',

    'google_maps_api_key' => 'PEGA_AQUI_LA_CLAVE_DE_GOOGLE_MAPS',
    'google_client_id' => 'PEGA_AQUI_EL_CLIENT_ID_OAUTH',
    'google_client_secret' => 'PEGA_AQUI_EL_CLIENT_SECRET_OAUTH',
    'google_redirect_uri' => 'https://configurador.labandadeltitanic.com/auth/google/callback',
    'google_token_encryption_key' => 'PEGA_AQUI_LA_CLAVE_BASE64_DE_32_BYTES',
    'google_drive_root_folder_id' => 'PEGA_AQUI_EL_ID_DE_LA_CARPETA_DE_DRIVE',
    'google_sheet_id' => 'PEGA_AQUI_EL_ID_DE_LA_HOJA_DE_CALCULO',

    'smtp_host' => 'smtp.hostinger.com',
    'smtp_port' => 465,
    'smtp_secure' => true,
    'smtp_user' => 'hola@labandadeltitanic.com',
    'smtp_password' => 'PEGA_AQUI_LA_CONTRASENA_DEL_BUZON',
    'mail_from' => 'La Banda del Titanic <hola@labandadeltitanic.com>',
    'mail_to' => 'hola@labandadeltitanic.com',
];