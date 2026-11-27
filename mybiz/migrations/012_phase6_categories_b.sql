-- Phase 6 / WS4 — category modules B (PRD §15.2): salon, gym, photographer/real estate, temple/NGO.
-- Collection tables are named after their feature.json collection keys (see Collections::spec()).

-- ---------------- Salon / Spa / Clinic: before & after
CREATE TABLE before_after_items (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  site_id INT UNSIGNED NOT NULL,
  label VARCHAR(80) NOT NULL DEFAULT '',
  before_media_id INT UNSIGNED NOT NULL,
  after_media_id INT UNSIGNED NOT NULL,
  note VARCHAR(200) NOT NULL DEFAULT '',
  sort_order INT NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_bai_site (site_id, sort_order),
  FOREIGN KEY (site_id) REFERENCES sites(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------- Gym / Yoga / Coaching: batch start dates
CREATE TABLE batches (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  site_id INT UNSIGNED NOT NULL,
  title VARCHAR(120) NOT NULL,
  start_date DATETIME NOT NULL,
  seats_total INT UNSIGNED NULL,
  seats_left INT UNSIGNED NULL,
  schedule VARCHAR(80) NOT NULL DEFAULT '',
  status ENUM('open','full') NOT NULL DEFAULT 'open',
  sort_order INT NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_batches_site (site_id, start_date),
  FOREIGN KEY (site_id) REFERENCES sites(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------- Photographer / Real estate: property listings + photos
CREATE TABLE property_listings (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  site_id INT UNSIGNED NOT NULL,
  title VARCHAR(120) NOT NULL,
  listing_type ENUM('sale','rent') NOT NULL DEFAULT 'sale',
  price DECIMAL(14,2) NULL,
  price_note VARCHAR(80) NOT NULL DEFAULT '',
  area VARCHAR(40) NOT NULL DEFAULT '',
  bedrooms SMALLINT UNSIGNED NULL,
  location VARCHAR(120) NOT NULL DEFAULT '',
  status ENUM('available','under_offer','sold','let') NOT NULL DEFAULT 'available',
  description TEXT NULL,
  cover_media_id INT UNSIGNED NULL,
  sort_order INT NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_props_site (site_id, sort_order),
  FOREIGN KEY (site_id) REFERENCES sites(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE property_photos (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  site_id INT UNSIGNED NOT NULL,
  property_id INT UNSIGNED NOT NULL,
  media_id INT UNSIGNED NOT NULL,
  caption VARCHAR(190) NOT NULL DEFAULT '',
  sort_order INT NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_pp_property (property_id, sort_order),
  FOREIGN KEY (site_id) REFERENCES sites(id) ON DELETE CASCADE,
  FOREIGN KEY (property_id) REFERENCES property_listings(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------- Photographer / Freelancer: case studies + photos
CREATE TABLE case_studies (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  site_id INT UNSIGNED NOT NULL,
  title VARCHAR(120) NOT NULL,
  client_type VARCHAR(80) NOT NULL DEFAULT '',
  challenge TEXT NULL,
  approach TEXT NULL,
  result TEXT NULL,
  cover_media_id INT UNSIGNED NULL,
  sort_order INT NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_cases_site (site_id, sort_order),
  FOREIGN KEY (site_id) REFERENCES sites(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE case_photos (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  site_id INT UNSIGNED NOT NULL,
  case_id INT UNSIGNED NOT NULL,
  media_id INT UNSIGNED NOT NULL,
  caption VARCHAR(190) NOT NULL DEFAULT '',
  sort_order INT NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_cp_case (case_id, sort_order),
  FOREIGN KEY (site_id) REFERENCES sites(id) ON DELETE CASCADE,
  FOREIGN KEY (case_id) REFERENCES case_studies(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------- Make the new sections visible by default for the categories that use them (existing installs).
UPDATE categories SET default_features = JSON_ARRAY_APPEND(default_features, '$', 'before_after')
 WHERE `key` = 'salon' AND NOT JSON_CONTAINS(default_features, '"before_after"');
UPDATE categories SET default_features = JSON_ARRAY_APPEND(default_features, '$', 'health_badges')
 WHERE `key` = 'salon' AND NOT JSON_CONTAINS(default_features, '"health_badges"');
UPDATE categories SET default_features = JSON_ARRAY_APPEND(default_features, '$', 'batches')
 WHERE `key` = 'gym' AND NOT JSON_CONTAINS(default_features, '"batches"');
UPDATE categories SET default_features = JSON_ARRAY_APPEND(default_features, '$', 'trial_booking')
 WHERE `key` = 'gym' AND NOT JSON_CONTAINS(default_features, '"trial_booking"');
UPDATE categories SET default_features = JSON_ARRAY_APPEND(default_features, '$', 'property_listings')
 WHERE `key` = 'freelancer' AND NOT JSON_CONTAINS(default_features, '"property_listings"');
UPDATE categories SET default_features = JSON_ARRAY_APPEND(default_features, '$', 'case_study')
 WHERE `key` = 'freelancer' AND NOT JSON_CONTAINS(default_features, '"case_study"');
UPDATE categories SET default_features = JSON_ARRAY_APPEND(default_features, '$', 'donation')
 WHERE `key` = 'community' AND NOT JSON_CONTAINS(default_features, '"donation"');
UPDATE categories SET default_features = JSON_ARRAY_APPEND(default_features, '$', 'volunteer_signup')
 WHERE `key` = 'community' AND NOT JSON_CONTAINS(default_features, '"volunteer_signup"');
