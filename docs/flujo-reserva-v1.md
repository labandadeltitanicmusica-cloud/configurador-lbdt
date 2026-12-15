# Flujo de reserva · Especificación de la gran actualización

## Principios de trabajo
- Desarrollar en la rama `feature/flujo-reserva-completo`; no modificar producción ni la rama `main` durante las pruebas.
- Conservar el PDF de presupuesto v7 y la lógica de precios ya aprobada.
- Integrar en esta entrega los precios/desglose de extras preparados previamente.
- No sustituir `config.php`, `config.local.php`, `.htaccess`, credenciales ni modificar el transporte SMTP existente.
- Cualquier correo a la pareja se registra en `request_emails`; cualquier acción relevante se registra en `request_events`.
- El acceso de cada pareja se hará mediante un token aleatorio de alta entropía; la base de datos guardará solo su hash.
- Ninguna fecha se marcará como reservada por aceptar un presupuesto, enviar un justificante o generar una factura. Solo después de que administración verifique el cobro.

## Estados y colores
| Estado | Color | Quién debe actuar |
|---|---|---|
| Solicitud recibida | Rojo | Administración |
| Disponibilidad comprobada | Naranja | Novios (presupuesto pendiente de envío/lectura o respuesta según acción) |
| Fecha no disponible | Gris | Cerrado |
| Presupuesto enviado | Naranja | Novios |
| Presupuesto caducado | Morado | Seguimiento |
| Presupuesto rechazado | Marrón | Cerrado |
| Presupuesto aceptado | Rojo | Administración |
| Disponibilidad confirmada | Naranja | Novios |
| Fecha no disponible tras aceptación | Gris | Cerrado |
| Datos de facturación recibidos | Rojo | Administración |
| Factura de reserva enviada | Naranja | Novios |
| Justificante recibido | Rojo | Administración |
| Justificante pendiente de corrección | Naranja | Novios |
| Reserva cobrada | Verde | Cerrado / siguiente fase de repertorio |

El aviso de seguimiento de 90 días será una marca secundaria sobre el estado de presupuesto caducado; no sustituirá su color morado. Los estados de cierre no se reabrirán por un acceso o consulta posterior al portal.

## Flujo funcional
1. El formulario público guarda la solicitud y genera el acceso privado de la pareja. Se notifica a administración y se envía a la pareja un acuse con su enlace privado.
2. Administración revisa disponibilidad inicial:
   - No disponible: envía respuesta específica y el estado queda gris; no genera PDF ni presupuesto.
   - Disponible: marca la revisión, prepara y valida importes, genera y revisa el PDF.
3. Al enviar el presupuesto, se registra fecha de emisión/envío, se calcula caducidad a 30 días y seguimiento a 90 días. La pareja puede aceptar o rechazar desde su portal.
4. Rechazo: estado marrón. Aceptación: estado rojo para revisión de administración.
5. Administración vuelve a comprobar disponibilidad:
   - Ya no disponible: responde y cierra en gris.
   - Disponible: confirma y solicita datos de facturación. Estado naranja.
6. La pareja completa el formulario seguro de facturación. Estado rojo.
7. Administración genera y envía la factura de reserva (diseño PDF de factura queda para la fase posterior acordada; el número será introducido manualmente por administración). Estado naranja.
8. La pareja sube el justificante. Se almacena en Google Drive y se registra su huella/tipo/tamaño; estado rojo.
9. Administración comprueba el ingreso real:
   - Correcto: marca la reserva cobrada, estado verde, y envía un único correo de confirmación con acceso al selector de repertorio e indicaciones.
   - Incorrecto/incompleto: solicita sustitución del justificante y estado naranja.
10. Tras recibir el repertorio, se registra el envío/selección en el historial y queda disponible para gestión interna.

## Caducidad y seguimiento
- Los 30 días empiezan en la fecha efectiva de emisión/envío del presupuesto, no en la fecha de boda.
- Al cumplirse 30 días sin respuesta, se muestra «Presupuesto caducado» en morado.
- A los 90 días desde el envío, aparece la marca «Contactar de nuevo».
- Ni la caducidad ni la marca de 90 días envían correos automáticos.
- Si la pareja vuelve a contactar, administración puede revisar el caso y generar una nueva versión con nueva fecha de emisión y vigencia.

## Documentos
- Presupuesto: mantener estilo aprobado v7; debajo de «PRESUPUESTO #n» añadir «Fecha de elaboración: dd/mm/aaaa» y en el pie «Este presupuesto tiene una duración de 30 días desde su emisión».
- Cambiar «anticipo» por «reserva» en los textos visibles, correos y documentos, manteniendo el cálculo del 20 % de base imponible + IVA al 21 %.
- Factura de la reserva: crear en una fase posterior. Administración introduce manualmente únicamente el número de factura; los demás datos e importes se rellenan desde la solicitud, los datos fiscales y el presupuesto.

## Fases de implementación y pruebas
A. Modelo de datos y estados; migración 002 aditiva, sin borrar datos.
B. Acciones de administración y caducidad/seguimiento.
C. Portal privado de pareja, aceptación/rechazo, datos fiscales y justificante.
D. PDF v7 actualizado, correos integrados y prueba SMTP controlada.
E. Confirmación verde y selector de repertorio (requiere incorporar catálogo real de canciones y reglas de selección).
F. Factura de reserva PDF en iteración posterior.
G. Empaquetado Hostinger y pruebas de restauración/instalación.


## Google Drive y Google Sheets: continuidad y archivo
- Se reutilizarán la conexión OAuth, carpeta raíz de Drive, hoja de cálculo y carpetas por solicitud que ya existen. No se volverán a crear recursos ni se sustituirán identificadores.
- Cada solicitud conservará su carpeta individual existente con nombre basado en fecha y pareja. Dentro se archivarán versiones del presupuesto, copia de cada correo enviado, datos/documentos de facturación, PDF de factura, justificante de pago, repertorio y documentos de cierre.
- Los nombres de archivo llevarán tipo de documento, número de solicitud y versión cuando corresponda. Las operaciones deben ser idempotentes: al reintentar un envío o sincronización no se crearán copias duplicadas.
- Se actualizarán las pestañas ya previstas en la hoja existente: Solicitudes, Presupuestos, Reservas, Pagos, Facturas y Configuración. Se conservarán el ID de la hoja y las filas actuales; cualquier ampliación de columnas se hará sin borrar información ni reconstruir la hoja.
- El historial de acciones y correos de MySQL será la fuente operativa; Drive será el archivo de documentos y copias de comunicaciones; Sheets ofrecerá una vista de seguimiento y organización. Se mantendrá la sincronización de estado, fechas y enlaces/identificadores.

## Limpieza de comunicaciones de prueba actuales
- El usuario ha autorizado eliminar los correos de prueba asociados a las dos solicitudes que actualmente existen.
- El alcance será borrar únicamente los registros de comunicaciones de prueba de esas dos solicitudes en el historial interno (`request_emails`) y sus copias archivadas en las carpetas correspondientes de Drive, cuando se identifiquen de forma inequívoca.
- No se eliminarán las dos solicitudes, presupuestos ni sus datos, ni se alterarán otras carpetas/archivos/filas de Sheets.
- Esta limpieza no puede retirar mensajes ya entregados de buzones de correo externos. La eliminación de registros internos y copias de Drive se ejecutará mediante una operación controlada con los IDs de las dos solicitudes, antes de publicar la actualización; no se asumirán ni inventarán IDs.

## Criterios de aceptación
- Los precios y extras históricos no se recalculan con precios nuevos cuando existen instantáneas de la solicitud.
- El presupuesto conserva una sola página A4 y el estilo v7.
- Una petición sin disponibilidad no crea ni envía presupuesto.
- La pareja solo ve su propia solicitud con el token válido.
- No se puede marcar «Reserva cobrada» desde el portal de la pareja.
- El justificante nunca equivale a dinero recibido.
- Aceptación, rechazo, caducidad y seguimiento quedan registrados con fecha y actor.
- Los correos son editables desde administración y quedan archivados en el historial.
