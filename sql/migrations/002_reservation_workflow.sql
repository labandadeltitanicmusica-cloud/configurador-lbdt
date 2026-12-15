-- LA BANDA DEL TITANIC · Flujo completo de reserva
-- Migración 002. Ejecutar UNA sola vez, después de la migración 001.
-- No borra solicitudes, presupuestos, documentos, correos ni historial.

ALTER TABLE requests
  ADD COLUMN portal_token_hash CHAR(64) NULL AFTER status,
  ADD COLUMN portal_token_created_at DATETIME NULL AFTER portal_token_hash,
  ADD COLUMN quote_sent_at DATETIME NULL AFTER portal_token_created_at,
  ADD COLUMN quote_expires_at DATETIME NULL AFTER quote_sent_at,
  ADD COLUMN quote_followup_at DATETIME NULL AFTER quote_expires_at,
  ADD COLUMN quote_followup_notified_at DATETIME NULL AFTER quote_followup_at,
  ADD COLUMN availability_initial TINYINT(1) NULL AFTER quote_followup_at,
  ADD COLUMN availability_checked_at DATETIME NULL AFTER availability_initial,
  ADD COLUMN availability_final TINYINT(1) NULL AFTER availability_checked_at,
  ADD COLUMN availability_final_checked_at DATETIME NULL AFTER availability_final,
  ADD COLUMN billing_json JSON NULL AFTER availability_final_checked_at,
  ADD COLUMN reservation_invoice_number VARCHAR(80) NULL AFTER billing_json,
  ADD COLUMN reservation_invoice_sent_at DATETIME NULL AFTER reservation_invoice_number,
  ADD COLUMN last_action_by VARCHAR(20) NULL AFTER reservation_invoice_sent_at,
  ADD COLUMN last_action_at DATETIME NULL AFTER last_action_by,
  ADD COLUMN customer_action_pending TINYINT(1) NOT NULL DEFAULT 0 AFTER last_action_at,
  ADD COLUMN invoice_sheet_row INT NULL AFTER customer_action_pending,
  ADD UNIQUE KEY uq_requests_portal_token_hash (portal_token_hash),
  ADD UNIQUE KEY uq_requests_reservation_invoice_number (reservation_invoice_number),
  ADD KEY idx_requests_quote_expires_at (quote_expires_at),
  ADD KEY idx_requests_quote_followup_at (quote_followup_at);

CREATE TABLE IF NOT EXISTS request_payment_proofs (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  request_id BIGINT UNSIGNED NOT NULL,
  drive_file_id VARCHAR(255) NOT NULL,
  original_filename VARCHAR(255) NOT NULL,
  mime_type VARCHAR(100) NOT NULL,
  file_size_bytes BIGINT UNSIGNED NOT NULL,
  file_sha256 CHAR(64) NOT NULL,
  verification_status VARCHAR(20) NOT NULL DEFAULT 'pending',
  sheet_row INT NULL,
  uploaded_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  verified_at DATETIME NULL,
  verified_by VARCHAR(255) NULL,
  admin_note VARCHAR(500) NULL,
  INDEX idx_payment_proofs_request (request_id, uploaded_at),
  INDEX idx_payment_proofs_status (verification_status),
  CONSTRAINT fk_payment_proofs_request
    FOREIGN KEY (request_id) REFERENCES requests(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS request_song_selections (
  request_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
  selections_json JSON NOT NULL,
  submitted_at DATETIME NULL,
  sheet_row INT NULL,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_song_selections_request
    FOREIGN KEY (request_id) REFERENCES requests(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Añadir puntero de sincronización para que las facturas no dupliquen filas en Sheets.
ALTER TABLE request_documents ADD COLUMN sheet_row INT NULL AFTER drive_file_id;

-- Ampliar el campo para los nuevos nombres de estado.
ALTER TABLE requests MODIFY status VARCHAR(60) NOT NULL DEFAULT 'Solicitud recibida';

-- Recuperar la fecha real de envío para los presupuestos enviados antes de esta migración.
UPDATE requests r
SET r.quote_sent_at = (
  SELECT MAX(e.sent_at)
  FROM request_emails e
  WHERE e.request_id = r.id
    AND e.template_key = 'budget_to_couple'
    AND e.send_status = 'sent'
)
WHERE r.quote_sent_at IS NULL;

-- Establecer los vencimientos de los presupuestos ya enviados sin reiniciar su antigüedad.
UPDATE requests
SET quote_expires_at = DATE_ADD(quote_sent_at, INTERVAL 30 DAY),
    quote_followup_at = DATE_ADD(quote_sent_at, INTERVAL 90 DAY)
WHERE quote_sent_at IS NOT NULL
  AND (quote_expires_at IS NULL OR quote_followup_at IS NULL);

-- Recuperar la comprobación inicial de disponibilidad para presupuestos ya enviados
-- y normalizar únicamente los estados heredados del flujo anterior.
UPDATE requests r
JOIN (
  SELECT request_id, MAX(sent_at) AS last_budget_sent_at
  FROM request_emails
  WHERE template_key = 'budget_to_couple'
    AND send_status = 'sent'
    AND sent_at IS NOT NULL
  GROUP BY request_id
) sent ON sent.request_id = r.id
SET r.availability_initial = 1,
    r.availability_checked_at = COALESCE(r.availability_checked_at, sent.last_budget_sent_at),
    r.status = CASE
      WHEN r.status = 'Enviado' THEN 'Presupuesto enviado'
      WHEN r.status = 'Aceptado' THEN 'Presupuesto aceptado'
      WHEN r.status = 'Rechazado' THEN 'Presupuesto rechazado'
      ELSE r.status
    END
WHERE r.availability_initial IS NULL
  AND r.status IN ('Enviado','Aceptado','Rechazado','Presupuesto enviado');

