-- LA BANDA DEL TITANIC · Flujo completo de reserva
-- Migración 002. Ejecutar UNA sola vez, después de la migración 001.
-- No borra solicitudes, presupuestos, documentos, correos ni historial.

ALTER TABLE requests
  ADD COLUMN portal_token_hash CHAR(64) NULL AFTER status,
  ADD COLUMN portal_token_created_at DATETIME NULL AFTER portal_token_hash,
  ADD COLUMN quote_sent_at DATETIME NULL AFTER portal_token_created_at,
  ADD COLUMN quote_expires_at DATETIME NULL AFTER quote_sent_at,
  ADD COLUMN quote_followup_at DATETIME NULL AFTER quote_expires_at,
  ADD COLUMN availability_initial TINYINT(1) NULL AFTER quote_followup_at,
  ADD COLUMN availability_checked_at DATETIME NULL AFTER availability_initial,
  ADD COLUMN billing_json JSON NULL AFTER availability_checked_at,
  ADD COLUMN reservation_invoice_number VARCHAR(80) NULL AFTER billing_json,
  ADD COLUMN reservation_invoice_sent_at DATETIME NULL AFTER reservation_invoice_number,
  ADD COLUMN last_action_by VARCHAR(20) NULL AFTER reservation_invoice_sent_at,
  ADD COLUMN last_action_at DATETIME NULL AFTER last_action_by,
  ADD UNIQUE KEY uq_requests_portal_token_hash (portal_token_hash),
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
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_song_selections_request
    FOREIGN KEY (request_id) REFERENCES requests(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
