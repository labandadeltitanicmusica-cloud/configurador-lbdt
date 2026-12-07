# La Banda del Titanic · Configurador PHP para Hostinger Premium

Esta versión está adaptada al alojamiento compartido Premium: **PHP + MySQL + Apache**, sin Node.js, npm ni proceso de compilación. Se conserva la interfaz pública y el área personal de la vista previa v11.

## Estado

Es una versión de prelanzamiento. No debe utilizarse para aceptar reservas reales hasta completar las pruebas de Hostinger descritas al final. No confirma disponibilidad automáticamente: La Banda del Titanic revisa cada solicitud y responde manualmente.

## Contenido del paquete

- `index.html`: formulario público y área personal.
- `api.php`: API JSON, sesión, autenticación, solicitudes y ajustes.
- `auth-google.php`: conexión OAuth de Google.
- `inc/db.php`: acceso PDO a MySQL.
- `inc/google.php`: Places/Routes, OAuth, Drive y Sheets mediante API REST.
- `inc/mail.php`: aviso por SMTP Hostinger con PDF adjunto.
- `inc/pdf.php`: PDF sencillo de propuesta, no factura fiscal.
- `config.example.php`: plantilla de configuración sin contraseñas.
- `.htaccess`: rutas `/api/`, callback OAuth y protección de archivos privados.
- `sql/schema.sql`: esquema MySQL existente.
- `setup-tools.php`: utilidad temporal que genera hash de contraseña y clave AES; debe eliminarse tras usarla.

## Instalación en Hostinger Premium

1. Abre el Administrador de archivos del sitio `configurador.labandadeltitanic.com`.
2. Entra en la carpeta raíz del sitio (la carpeta en la que debe quedar el `index.html` de ese subdominio).
3. Sube el ZIP y extráelo directamente en esa carpeta. Al terminar, `index.html`, `.htaccess` y `api.php` deben estar en el mismo nivel.
4. Comprueba en Hostinger que PHP 8.2 o superior está seleccionado y que la extensión PDO MySQL está activada.
5. En el Administrador de archivos, duplica `config.example.php` y llama a la copia `config.local.php`.
6. Edita **solo `config.local.php`** con los valores de la sección siguiente. Nunca subas ese archivo a GitHub.
7. Abre `https://configurador.labandadeltitanic.com/api/health`. Cuando la configuración y las tablas estén correctas debe devolver `ok:true` y `db:true`.

## Configuración privada (`config.local.php`)

Completa las claves del array PHP, respetando comillas y comas:

- `app_url`: `https://configurador.labandadeltitanic.com`
- `admin_email`: correo con el que entrarás en el área personal.
- `admin_password_hash`: hash bcrypt generado con `setup-tools.php`.
- `db_host`, `db_port`, `db_name`, `db_user`, `db_password`: datos de la base MySQL que ya creaste en Hostinger.
- `google_maps_api_key`: clave de servidor con Places API (New) y Routes API habilitadas.
- `google_client_id`, `google_client_secret`: cliente OAuth Web que ya creaste en Google Cloud.
- `google_redirect_uri`: `https://configurador.labandadeltitanic.com/auth/google/callback`
- `google_token_encryption_key`: clave base64 de 32 bytes generada por `setup-tools.php`.
- `google_drive_root_folder_id`, `google_sheet_id`: identificadores de tu carpeta de Drive y hoja de cálculo. La aplicación creará sus propias carpetas si la carpeta indicada no es accesible desde el permiso OAuth `drive.file`.
- `smtp_host`: `smtp.hostinger.com`
- `smtp_port`: `465`
- `smtp_secure`: `true`
- `smtp_user`: `hola@labandadeltitanic.com`
- `smtp_password`: contraseña del buzón de correo.
- `mail_from`: `La Banda del Titanic <hola@labandadeltitanic.com>`
- `mail_to`: `hola@labandadeltitanic.com`

### Crear hash y clave de Google

Tras subir los archivos, abre temporalmente `https://configurador.labandadeltitanic.com/setup-tools.php`, introduce una contraseña nueva de al menos 12 caracteres y copia los dos resultados a `config.local.php`. **Después elimina `setup-tools.php` del Administrador de archivos.** No compartas la contraseña ni el archivo privado.

Si conservas el hash anterior, puedes reutilizarlo. La clave AES debe ser nueva y mantenerse estable: si se cambia después de guardar tokens OAuth, la aplicación no podrá descifrarlos.

## Base de datos

La aplicación utiliza las tablas `requests`, `app_settings`, `google_credentials` y `document_log` del esquema inicial que ya importaste. No vuelvas a importar ni borrar las tablas que contienen datos. Si falta alguna, importa únicamente el SQL en una base vacía o pide revisar primero el estado de phpMyAdmin.

## Google

En Google Cloud deben estar habilitadas Places API (New), Routes API, Drive API y Sheets API. La URI OAuth debe coincidir exactamente con `google_redirect_uri`. Una vez el sitio funcione, entra en Área personal y pulsa «Conectar Google Drive y Sheets».

## Pruebas obligatorias antes de compartir el formulario

- `/api/health` devuelve `ok:true` y `db:true`.
- Se puede iniciar y cerrar sesión; las llamadas `/api/admin/*` sin sesión dan 401.
- Places devuelve sugerencias reales y Routes mide la distancia de carretera desde Plaza de Castilla.
- El servidor vuelve a calcular distancia y presupuesto antes de guardar la solicitud; no confía en el importe calculado por el navegador.
- Una solicitud de prueba aparece en MySQL y el aviso SMTP llega a `hola@labandadeltitanic.com` con PDF adjunto.
- Google OAuth conecta, crea/usa la carpeta autorizada, sube el PDF y añade una fila a la pestaña Solicitudes.
- Los textos, preguntas, precios y extras se guardan y persisten al recargar.
- Los importes, IVA, descuento y anticipo se comprueban manualmente con varios casos.
- Se prueba una copia de seguridad y su restauración.

Hasta completar estas comprobaciones, no enlaces el botón de la web principal al configurador para recibir solicitudes reales.