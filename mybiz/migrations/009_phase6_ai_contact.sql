-- Phase 6 WS1 — Contact us (paid plans/features while online payments are off).

CREATE TABLE contact_requests (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  ref CHAR(11) NOT NULL UNIQUE,
  name VARCHAR(120) NOT NULL,
  email VARCHAR(190) NOT NULL,
  business_name VARCHAR(160) NOT NULL DEFAULT '',
  phone VARCHAR(30) NOT NULL DEFAULT '',
  plan_key VARCHAR(40) NOT NULL DEFAULT '',
  feature_key VARCHAR(40) NOT NULL DEFAULT '',
  message TEXT NOT NULL,
  user_id INT UNSIGNED NULL,
  status ENUM('new','contacted','closed') NOT NULL DEFAULT 'new',
  admin_notes TEXT NULL,
  ip_hash CHAR(64) NOT NULL DEFAULT '',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_contact_status (status, created_at),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
