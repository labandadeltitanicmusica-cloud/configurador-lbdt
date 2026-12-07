CREATE TABLE IF NOT EXISTS requests (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  received_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  couple_name VARCHAR(255) NOT NULL,
  organizer_name VARCHAR(255) NULL,
  email VARCHAR(255) NOT NULL,
  phone VARCHAR(80) NOT NULL,
  wedding_date DATE NOT NULL,
  ceremony_time VARCHAR(5) NOT NULL,
  intervention_time VARCHAR(5) NULL,
  venue TEXT NOT NULL,
  ceremony_venue TEXT NULL,
  guests INT NOT NULL,
  performance VARCHAR(40) NOT NULL,
  access_level VARCHAR(40) NOT NULL,
  space_type VARCHAR(120) NOT NULL,
  availability VARCHAR(180) NOT NULL,
  distance_km DECIMAL(9,2) NULL,
  form_json JSON NOT NULL,
  budget_json JSON NOT NULL,
  status VARCHAR(40) NOT NULL DEFAULT 'Pendiente',
  drive_folder_id VARCHAR(255) NULL,
  sheet_row INT NULL,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_wedding_date (wedding_date), INDEX idx_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS app_settings (
  setting_key VARCHAR(120) PRIMARY KEY,
  setting_json JSON NOT NULL,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS google_credentials (
  id TINYINT UNSIGNED PRIMARY KEY DEFAULT 1,
  encrypted_tokens MEDIUMTEXT NOT NULL,
  connected_email VARCHAR(255) NULL,
  connected_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CHECK (id = 1)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS document_log (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  request_id BIGINT UNSIGNED NOT NULL,
  document_type VARCHAR(40) NOT NULL,
  version_no INT NOT NULL DEFAULT 1,
  drive_file_id VARCHAR(255) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (request_id) REFERENCES requests(id),
  UNIQUE KEY uniq_doc_version (request_id, document_type, version_no)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;