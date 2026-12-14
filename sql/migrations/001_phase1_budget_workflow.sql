-- Ampliación del flujo de presupuestos: historial, documentos y correos.
-- Ejecutar UNA sola vez en phpMyAdmin sobre la base de datos del configurador.
-- No borra ni modifica las tablas existentes.

CREATE TABLE IF NOT EXISTS request_events (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  request_id BIGINT UNSIGNED NOT NULL,
  event_type VARCHAR(80) NOT NULL,
  description VARCHAR(500) NOT NULL,
  metadata_json JSON NULL,
  actor_email VARCHAR(255) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_request_events_request (request_id, created_at),
  CONSTRAINT fk_request_events_request
    FOREIGN KEY (request_id) REFERENCES requests(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS request_documents (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  request_id BIGINT UNSIGNED NOT NULL,
  document_type VARCHAR(40) NOT NULL,
  version_no INT NOT NULL DEFAULT 1,
  filename VARCHAR(255) NOT NULL,
  drive_file_id VARCHAR(255) NULL,
  content_json JSON NOT NULL,
  content_hash CHAR(64) NOT NULL,
  file_hash CHAR(64) NOT NULL,
  created_by VARCHAR(255) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uniq_request_document_version (request_id, document_type, version_no),
  INDEX idx_request_documents_request (request_id, document_type, created_at),
  CONSTRAINT fk_request_documents_request
    FOREIGN KEY (request_id) REFERENCES requests(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS request_emails (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  request_id BIGINT UNSIGNED NOT NULL,
  template_key VARCHAR(80) NOT NULL,
  recipient VARCHAR(255) NOT NULL,
  subject VARCHAR(255) NOT NULL,
  body MEDIUMTEXT NOT NULL,
  attachment_document_id BIGINT UNSIGNED NULL,
  drive_file_id VARCHAR(255) NULL,
  send_status VARCHAR(30) NOT NULL DEFAULT 'sent',
  error_text TEXT NULL,
  actor_email VARCHAR(255) NULL,
  sent_at TIMESTAMP NULL DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_request_emails_request (request_id, created_at),
  CONSTRAINT fk_request_emails_request
    FOREIGN KEY (request_id) REFERENCES requests(id) ON DELETE CASCADE,
  CONSTRAINT fk_request_emails_document
    FOREIGN KEY (attachment_document_id) REFERENCES request_documents(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
