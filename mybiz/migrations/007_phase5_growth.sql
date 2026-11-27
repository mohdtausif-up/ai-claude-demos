-- Phase 5 — Growth & experiments (PRD §15.3 G11, G14, G20; §15.4 V06).

-- ---------------- G14 A/B test on the hero (cookie-free: bucketing uses the daily-salted IP hash)
CREATE TABLE experiments (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  site_id INT UNSIGNED NOT NULL,
  target ENUM('hero') NOT NULL DEFAULT 'hero',
  status ENUM('running','ended') NOT NULL DEFAULT 'running',
  split_pct TINYINT UNSIGNED NOT NULL DEFAULT 50,
  min_sample INT UNSIGNED NOT NULL DEFAULT 200,
  b_tagline VARCHAR(160) NOT NULL DEFAULT '',
  b_cover_media_id INT UNSIGNED NULL,
  a_snapshot JSON NULL,
  winner ENUM('A','B') NULL,
  decided_by ENUM('auto','owner','timeout') NULL,
  started_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  ended_at DATETIME NULL,
  created_by INT UNSIGNED NULL,
  KEY idx_exp_site_status (site_id, status),
  KEY idx_exp_status (status),
  FOREIGN KEY (site_id) REFERENCES sites(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------- G11 Visitor referral programme
CREATE TABLE referral_programs (
  site_id INT UNSIGNED NOT NULL PRIMARY KEY,
  enabled TINYINT(1) NOT NULL DEFAULT 0,
  reward_text VARCHAR(160) NOT NULL DEFAULT '',
  per_code_limit INT UNSIGNED NOT NULL DEFAULT 5,
  site_cap INT UNSIGNED NOT NULL DEFAULT 100,
  require_sign_in TINYINT(1) NOT NULL DEFAULT 1,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (site_id) REFERENCES sites(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE referral_codes (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  site_id INT UNSIGNED NOT NULL,
  visitor_id INT UNSIGNED NOT NULL,
  code CHAR(8) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_ref_code (site_id, code),
  UNIQUE KEY uq_ref_owner (site_id, visitor_id),
  FOREIGN KEY (site_id) REFERENCES sites(id) ON DELETE CASCADE,
  FOREIGN KEY (visitor_id) REFERENCES visitors(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE referral_redemptions (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  site_id INT UNSIGNED NOT NULL,
  code_id INT UNSIGNED NOT NULL,
  redeemer_key CHAR(64) NOT NULL,
  ip_hash CHAR(64) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_ref_redeemer (site_id, redeemer_key),
  KEY idx_ref_code (code_id),
  FOREIGN KEY (site_id) REFERENCES sites(id) ON DELETE CASCADE,
  FOREIGN KEY (code_id) REFERENCES referral_codes(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------- V06 Web Push
CREATE TABLE push_subscriptions (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  site_id INT UNSIGNED NOT NULL,
  visitor_id INT UNSIGNED NULL,
  endpoint VARCHAR(512) NOT NULL,
  endpoint_hash CHAR(64) NOT NULL,
  p256dh VARCHAR(190) NOT NULL,
  auth VARCHAR(64) NOT NULL,
  status ENUM('active','expired') NOT NULL DEFAULT 'active',
  failures TINYINT UNSIGNED NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  last_sent_at DATETIME NULL,
  UNIQUE KEY uq_push_endpoint (site_id, endpoint_hash),
  KEY idx_push_site_status (site_id, status),
  FOREIGN KEY (site_id) REFERENCES sites(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE push_campaigns (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  site_id INT UNSIGNED NOT NULL,
  title VARCHAR(100) NOT NULL,
  body VARCHAR(255) NOT NULL DEFAULT '',
  url VARCHAR(255) NOT NULL DEFAULT '',
  recipients INT UNSIGNED NOT NULL DEFAULT 0,
  delivered INT UNSIGNED NOT NULL DEFAULT 0,
  failed INT UNSIGNED NOT NULL DEFAULT 0,
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_push_campaign_site (site_id, created_at),
  FOREIGN KEY (site_id) REFERENCES sites(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------- G20 Sponsored placement in the directory (manual / admin-granted; no card data)
CREATE TABLE sponsorships (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  site_id INT UNSIGNED NOT NULL,
  status ENUM('requested','approved','rejected','cancelled') NOT NULL DEFAULT 'requested',
  starts_at DATETIME NOT NULL,
  ends_at DATETIME NOT NULL,
  amount_minor INT UNSIGNED NOT NULL DEFAULT 0,
  currency CHAR(3) NOT NULL DEFAULT 'USD',
  note VARCHAR(255) NOT NULL DEFAULT '',
  requested_by INT UNSIGNED NULL,
  decided_by INT UNSIGNED NULL,
  decided_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_spon_window (status, starts_at, ends_at),
  KEY idx_spon_site (site_id),
  FOREIGN KEY (site_id) REFERENCES sites(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
