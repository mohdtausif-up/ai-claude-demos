-- Phase 2 — Monetise & Engage (PRD §16): billing, coupons, engagement modules, notifications, feature flags.

-- ---------------- billing
CREATE TABLE coupons (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(40) NOT NULL UNIQUE,
  type ENUM('percent','fixed','trial') NOT NULL,
  value DECIMAL(10,2) NOT NULL,             -- percent 1-100 | fixed amount | trial days
  plan_id INT UNSIGNED NULL,                -- NULL = any paid plan
  max_redemptions INT UNSIGNED NULL,        -- NULL = unlimited
  redemptions INT UNSIGNED NOT NULL DEFAULT 0,
  expires_at DATETIME NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  note VARCHAR(255) NOT NULL DEFAULT '',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE coupon_redemptions (
  coupon_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (coupon_id, user_id),
  FOREIGN KEY (coupon_id) REFERENCES coupons(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE subscriptions (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  plan_id INT UNSIGNED NOT NULL,
  `interval` ENUM('month','year') NOT NULL DEFAULT 'month',
  status ENUM('trialing','active','past_due','cancelled','expired') NOT NULL,
  gateway VARCHAR(20) NOT NULL DEFAULT 'none',
  gateway_sub_id VARCHAR(120) NULL,
  gateway_customer_id VARCHAR(120) NULL,
  amount DECIMAL(10,2) NOT NULL DEFAULT 0,
  currency VARCHAR(8) NOT NULL DEFAULT 'USD',
  current_period_start DATETIME NOT NULL,
  current_period_end DATETIME NOT NULL,
  cancel_at_period_end TINYINT(1) NOT NULL DEFAULT 0,
  pending_plan_id INT UNSIGNED NULL,        -- scheduled downgrade at period end
  failed_attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
  next_attempt_at DATETIME NULL,
  meta JSON NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_sub_user (user_id, status),
  UNIQUE KEY uq_gateway_sub (gateway, gateway_sub_id),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (plan_id) REFERENCES plans(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE checkouts (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  ref CHAR(32) NOT NULL UNIQUE,
  user_id INT UNSIGNED NOT NULL,
  plan_id INT UNSIGNED NOT NULL,
  `interval` ENUM('month','year') NOT NULL,
  list_amount DECIMAL(10,2) NOT NULL,
  discount DECIMAL(10,2) NOT NULL DEFAULT 0,
  credit DECIMAL(10,2) NOT NULL DEFAULT 0,  -- proration credit from replaced subscription
  amount DECIMAL(10,2) NOT NULL,            -- charged now
  currency VARCHAR(8) NOT NULL,
  coupon_id INT UNSIGNED NULL,
  replaces_subscription_id INT UNSIGNED NULL,
  gateway VARCHAR(20) NOT NULL,
  gateway_session_id VARCHAR(190) NULL,
  status ENUM('pending','completed','failed','expired') NOT NULL DEFAULT 'pending',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE invoices (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  number VARCHAR(30) NULL UNIQUE,
  user_id INT UNSIGNED NOT NULL,
  subscription_id INT UNSIGNED NULL,
  description VARCHAR(255) NOT NULL,
  list_amount DECIMAL(10,2) NOT NULL DEFAULT 0,
  discount DECIMAL(10,2) NOT NULL DEFAULT 0,
  credit DECIMAL(10,2) NOT NULL DEFAULT 0,
  amount DECIMAL(10,2) NOT NULL,
  currency VARCHAR(8) NOT NULL,
  status ENUM('open','paid','failed','refunded','void') NOT NULL DEFAULT 'open',
  period_start DATETIME NULL,
  period_end DATETIME NULL,
  gateway VARCHAR(20) NOT NULL DEFAULT 'none',
  gateway_ref VARCHAR(190) NULL,
  attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
  paid_at DATETIME NULL,
  refunded_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_inv_user (user_id, created_at),
  KEY idx_inv_status (status),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE webhook_events (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  gateway VARCHAR(20) NOT NULL,
  event_id VARCHAR(190) NOT NULL,
  type VARCHAR(80) NOT NULL,
  payload MEDIUMTEXT NOT NULL,
  status ENUM('processed','ignored','failed') NOT NULL DEFAULT 'processed',
  error VARCHAR(500) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_event (gateway, event_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE user_plans ADD COLUMN subscription_id INT UNSIGNED NULL AFTER plan_id;

-- ---------------- engagement content
CREATE TABLE offers (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  site_id INT UNSIGNED NOT NULL,
  title VARCHAR(150) NOT NULL,
  description TEXT NULL,
  code VARCHAR(40) NOT NULL DEFAULT '',
  starts_at DATETIME NULL,
  ends_at DATETIME NULL,
  media_id INT UNSIGNED NULL,
  claims INT UNSIGNED NOT NULL DEFAULT 0,
  sort_order INT NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_offers_site (site_id, sort_order),
  FOREIGN KEY (site_id) REFERENCES sites(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE faqs (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  site_id INT UNSIGNED NOT NULL,
  question VARCHAR(255) NOT NULL,
  answer TEXT NOT NULL,
  sort_order INT NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_faqs_site (site_id, sort_order),
  FOREIGN KEY (site_id) REFERENCES sites(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE announcements (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  site_id INT UNSIGNED NOT NULL,
  message VARCHAR(280) NOT NULL,
  link_url VARCHAR(500) NOT NULL DEFAULT '',
  link_label VARCHAR(60) NOT NULL DEFAULT '',
  style ENUM('info','warning','promo') NOT NULL DEFAULT 'info',
  display ENUM('banner','popup') NOT NULL DEFAULT 'banner',
  starts_at DATETIME NULL,
  ends_at DATETIME NULL,
  sort_order INT NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_ann_site (site_id, sort_order),
  FOREIGN KEY (site_id) REFERENCES sites(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE fanwall_posts (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  site_id INT UNSIGNED NOT NULL,
  visitor_id INT UNSIGNED NOT NULL,
  author_name VARCHAR(100) NOT NULL,
  body VARCHAR(1000) NOT NULL,
  media_id INT UNSIGNED NULL,
  status ENUM('pending','approved','rejected','reported') NOT NULL DEFAULT 'pending',
  is_pinned TINYINT(1) NOT NULL DEFAULT 0,
  verified TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_fw_site (site_id, status, created_at),
  FOREIGN KEY (site_id) REFERENCES sites(id) ON DELETE CASCADE,
  FOREIGN KEY (visitor_id) REFERENCES visitors(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE leads (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  site_id INT UNSIGNED NOT NULL,
  name VARCHAR(100) NOT NULL,
  email VARCHAR(190) NOT NULL DEFAULT '',
  phone VARCHAR(40) NOT NULL DEFAULT '',
  message TEXT NULL,
  data JSON NULL,                           -- custom field answers
  status ENUM('new','contacted','won','closed') NOT NULL DEFAULT 'new',
  note TEXT NULL,
  source VARCHAR(40) NOT NULL DEFAULT 'form',
  ip_hash CHAR(64) NOT NULL DEFAULT '',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_leads_site (site_id, created_at),
  FOREIGN KEY (site_id) REFERENCES sites(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- visitor Google sign-in (V01)
ALTER TABLE visitors
  ADD COLUMN provider_uid VARCHAR(190) NULL AFTER provider,
  ADD COLUMN email VARCHAR(190) NULL AFTER display_name,
  ADD COLUMN avatar_url VARCHAR(500) NULL AFTER email,
  ADD UNIQUE KEY uq_visitor_provider (provider, provider_uid);
ALTER TABLE reviews ADD COLUMN verified TINYINT(1) NOT NULL DEFAULT 0 AFTER status;
ALTER TABLE reactions MODIFY target_type ENUM('page','catalog_item','gallery_item','event','fanwall_post') NOT NULL;

-- ---------------- notification centre (M09)
CREATE TABLE notifications (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  site_id INT UNSIGNED NULL,
  type VARCHAR(40) NOT NULL,
  title VARCHAR(190) NOT NULL,
  body VARCHAR(500) NOT NULL DEFAULT '',
  link VARCHAR(255) NOT NULL DEFAULT '',
  read_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_notif_user (user_id, read_at, created_at),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------- feature flags / staged rollout (A16)
CREATE TABLE feature_flags (
  `key` VARCHAR(60) NOT NULL PRIMARY KEY,
  description VARCHAR(255) NOT NULL DEFAULT '',
  mode ENUM('off','all','percent','users') NOT NULL DEFAULT 'off',
  percent TINYINT UNSIGNED NOT NULL DEFAULT 0,
  user_ids JSON NULL,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
