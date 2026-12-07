# La Banda del Titanic · Configurador Hostinger · PRELANZAMIENTO

**No desplegar para recibir solicitudes reales todavía.** Esta entrega elimina las distancias de fincas ficticias y deja implementadas las llamadas de servidor a Google Places y Google Routes, pero las conexiones externas requieren claves y pruebas desde las cuentas del propietario.

## Qué contiene esta versión

- Interfaz pública basada en la vista previa v11 y el logotipo incrustado.
- Aplicación Node.js 20+ con Express.
- Autenticación administrativa del lado servidor con bcrypt, sesiones MySQL, cookies HttpOnly y limitación de intentos.
- Rutas administrativas protegidas en servidor.
- Registro de solicitudes y ajustes editables en MySQL.
- Ajustes públicos de textos, precios y extras leídos desde MySQL.
- Buscador de lugares conectado a la API REST de Google Places (requiere `GOOGLE_MAPS_API_KEY`).
- Distancia por carretera, solo ida, desde Plaza de Castilla mediante Google Routes (requiere la misma clave y API habilitada).
- Preparación de OAuth de Drive/Sheets, PDFs y aviso interno SMTP.

## Lo que NO está terminado ni probado

1. No se ha conectado una clave real de Google Maps ni se ha probado con facturación/API activada en el proyecto Google del propietario.
2. No se ha completado la conexión OAuth real con Drive/Sheets. La primera sincronización crea el libro y añade solicitudes a la pestaña Solicitudes; **no existe todavía sincronización bidireccional**.
3. No se ha probado la base MySQL real de Hostinger ni la restauración de copias.
4. No se ha probado SMTP real de Hostinger.
5. El área administrativa todavía requiere una revisión funcional completa: edición de todos los campos/opciones, versiones de presupuestos, flujos de aceptación/reserva/anticipos y documentos.
6. El PDF generado es una propuesta inicial de revisión, no una factura fiscal.
7. Los cálculos de presupuesto deben validarse y reforzarse en servidor antes de aceptar solicitudes públicas. No debe tratarse el importe enviado por el navegador como definitivo.
8. No se ha realizado una auditoría de seguridad ni una prueba de carga.

La aplicación no confirma disponibilidad ni formaliza reservas. La disponibilidad se confirma manualmente por La Banda del Titanic.

## Variables de entorno

Usa `.env.example` como referencia de nombres, **no lo subas como `.env` con valores ficticios**. Hostinger debe recibir valores reales desde su panel de variables:

- `NODE_ENV=production`
- `APP_URL=https://configurador.labandadeltitanic.com`
- `SESSION_SECRET`: secreto aleatorio largo.
- `ADMIN_EMAIL`: correo autorizado.
- `ADMIN_PASSWORD_HASH`: hash bcrypt generado localmente con `npm run hash-password`.
- `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASSWORD`: datos de la base MySQL del plan Premium.
- `GOOGLE_MAPS_API_KEY`: clave de servidor con Places API y Routes API habilitadas y restricciones apropiadas.
- `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET`, `GOOGLE_REDIRECT_URI=https://configurador.labandadeltitanic.com/auth/google/callback`.
- `GOOGLE_TOKEN_ENCRYPTION_KEY`: clave base64 de 32 bytes.
- `SMTP_HOST`, `SMTP_PORT`, `SMTP_SECURE`, `SMTP_USER`, `SMTP_PASSWORD`, `MAIL_FROM`, `MAIL_TO`.

No introducir secretos en el chat, HTML ni en el repositorio.

## Base de datos

Crear una base MySQL y un usuario con permisos desde el panel de Hostinger. Ejecutar `sql/schema.sql` en esa base antes de arrancar la aplicación. La tabla de sesiones se crea automáticamente al iniciar el servidor.

## Google Cloud

En el proyecto Google Cloud del propietario, habilitar Places API (New), Routes API, Google Drive API y Google Sheets API. Configurar OAuth como aplicación web y añadir exactamente esta URI de redirección:

`https://configurador.labandadeltitanic.com/auth/google/callback`

La clave de Maps debe mantenerse exclusivamente en el servidor. Configurar cuotas y alertas de facturación.

## Pruebas obligatorias antes de publicar

- `/api/health` devuelve `ok:true` y `db:true`.
- El acceso de administrador funciona y las rutas `/api/admin/*` devuelven 401 sin sesión.
- El buscador sugiere lugares reales y la ruta calcula kilómetros por carretera desde Plaza de Castilla.
- Una solicitud de prueba se guarda en MySQL y llega al correo interno.
- Drive crea carpeta y PDF; Sheets recibe la fila; el estado no se confirma automáticamente.
- Los cambios de textos, preguntas, precios y extras sobreviven a cerrar sesión y recargar.
- PDF, presupuesto, IVA y anticipo coinciden con los importes comprobados manualmente.
- Copia de seguridad y restauración probadas.

## Estructura

- `public/index.html`: interfaz pública y área personal.
- `src/server.js`: servidor, API y autenticación.
- `src/db.js`: conexión MySQL.
- `src/security.js`: cifrado de tokens OAuth.
- `src/google.js`: OAuth, Drive y Sheets (sin sincronización bidireccional).
- `src/pdf.js`: PDF inicial.
- `sql/schema.sql`: tablas de la aplicación.
- `.env.example`: nombres de variables, sin secretos.