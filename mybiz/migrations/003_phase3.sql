-- Phase 3 — Growth & Pro Tools (PRD §16).

-- Category packs: specialised fields/labels via config JSON; same base schema (§17.1 principle 3).
ALTER TABLE categories ADD COLUMN config JSON NULL AFTER starter;
ALTER TABLE catalog_items ADD COLUMN attrs JSON NULL AFTER tags;
ALTER TABLE events ADD COLUMN attrs JSON NULL AFTER link;

-- Testimonials highlight (C17)
ALTER TABLE reviews ADD COLUMN is_featured TINYINT(1) NOT NULL DEFAULT 0 AFTER verified;

-- Downloads (C22): media can be a document
ALTER TABLE media
  ADD COLUMN kind ENUM('image','file') NOT NULL DEFAULT 'image' AFTER site_id,
  ADD COLUMN filename VARCHAR(190) NOT NULL DEFAULT '' AFTER path;

CREATE TABLE team_members (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  site_id INT UNSIGNED NOT NULL,
  name VARCHAR(100) NOT NULL,
  role VARCHAR(100) NOT NULL DEFAULT '',
  bio TEXT NULL,
  media_id INT UNSIGNED NULL,
  badge VARCHAR(20) NOT NULL DEFAULT '',
  instagram VARCHAR(500) NOT NULL DEFAULT '',
  linkedin VARCHAR(500) NOT NULL DEFAULT '',
  attrs JSON NULL,
  sort_order INT NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_team_site (site_id, sort_order),
  FOREIGN KEY (site_id) REFERENCES sites(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE videos (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  site_id INT UNSIGNED NOT NULL,
  title VARCHAR(150) NOT NULL DEFAULT '',
  url VARCHAR(500) NOT NULL,
  sort_order INT NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_videos_site (site_id, sort_order),
  FOREIGN KEY (site_id) REFERENCES sites(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE downloads (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  site_id INT UNSIGNED NOT NULL,
  title VARCHAR(150) NOT NULL,
  description VARCHAR(255) NOT NULL DEFAULT '',
  media_id INT UNSIGNED NOT NULL,
  sort_order INT NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_dl_site (site_id, sort_order),
  FOREIGN KEY (site_id) REFERENCES sites(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE pricing_plans (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  site_id INT UNSIGNED NOT NULL,
  name VARCHAR(100) NOT NULL,
  price DECIMAL(12,2) NULL,
  period VARCHAR(30) NOT NULL DEFAULT '',
  features TEXT NULL,
  is_highlighted TINYINT(1) NOT NULL DEFAULT 0,
  cta_label VARCHAR(40) NOT NULL DEFAULT '',
  cta_url VARCHAR(500) NOT NULL DEFAULT '',
  sort_order INT NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_pp_site (site_id, sort_order),
  FOREIGN KEY (site_id) REFERENCES sites(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE countdowns (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  site_id INT UNSIGNED NOT NULL,
  title VARCHAR(150) NOT NULL,
  target_at DATETIME NOT NULL,
  message_after VARCHAR(200) NOT NULL DEFAULT '',
  link_url VARCHAR(500) NOT NULL DEFAULT '',
  link_label VARCHAR(60) NOT NULL DEFAULT '',
  sort_order INT NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_cd_site (site_id, sort_order),
  FOREIGN KEY (site_id) REFERENCES sites(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Reservation / appointment / availability requests (C23)
CREATE TABLE reservations (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  site_id INT UNSIGNED NOT NULL,
  name VARCHAR(100) NOT NULL,
  email VARCHAR(190) NOT NULL DEFAULT '',
  phone VARCHAR(40) NOT NULL DEFAULT '',
  date DATE NOT NULL,
  time TIME NULL,
  end_date DATE NULL,
  party_size SMALLINT UNSIGNED NULL,
  service VARCHAR(120) NOT NULL DEFAULT '',
  message TEXT NULL,
  status ENUM('requested','confirmed','declined','cancelled','completed') NOT NULL DEFAULT 'requested',
  owner_note TEXT NULL,
  ip_hash CHAR(64) NOT NULL DEFAULT '',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_res_site (site_id, date),
  FOREIGN KEY (site_id) REFERENCES sites(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Revision history & restore (M07)
CREATE TABLE revisions (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  site_id INT UNSIGNED NOT NULL,
  label VARCHAR(120) NOT NULL DEFAULT '',
  snapshot LONGTEXT NOT NULL,
  size INT UNSIGNED NOT NULL DEFAULT 0,
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_rev_site (site_id, created_at),
  FOREIGN KEY (site_id) REFERENCES sites(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Owner referral programme (G12)
ALTER TABLE users
  ADD COLUMN referral_code VARCHAR(12) NULL UNIQUE AFTER avatar_url,
  ADD COLUMN referred_by INT UNSIGNED NULL AFTER referral_code;
CREATE TABLE referrals (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  referrer_id INT UNSIGNED NOT NULL,
  referred_id INT UNSIGNED NOT NULL UNIQUE,
  status ENUM('pending','rewarded','rejected') NOT NULL DEFAULT 'pending',
  reward_days SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  rewarded_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_ref_referrer (referrer_id),
  FOREIGN KEY (referrer_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (referred_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
ALTER TABLE user_plans MODIFY source ENUM('manual','payment','trial','referral') NOT NULL DEFAULT 'manual';

-- Admin roles (A09) & broadcasts (A10)
ALTER TABLE admins MODIFY role ENUM('super','support','finance','moderator') NOT NULL DEFAULT 'super';
CREATE TABLE broadcasts (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  title VARCHAR(190) NOT NULL,
  body TEXT NOT NULL,
  link VARCHAR(255) NOT NULL DEFAULT '',
  audience JSON NOT NULL,
  send_email TINYINT(1) NOT NULL DEFAULT 0,
  recipients INT UNSIGNED NOT NULL DEFAULT 0,
  sent_by_admin_id INT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
