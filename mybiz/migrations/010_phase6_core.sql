-- Phase 6 (WS2) — core gaps from the Phase 0–4 cross-check:
--   C26 Awards & Press, F8 review photos (export is code-only).

-- ---------------- C26 Awards & Press
CREATE TABLE award_items (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  site_id INT UNSIGNED NOT NULL,
  title VARCHAR(150) NOT NULL,
  issuer VARCHAR(150) NOT NULL DEFAULT '',
  year SMALLINT UNSIGNED NULL,
  media_id INT UNSIGNED NULL,
  link VARCHAR(500) NOT NULL DEFAULT '',
  sort_order INT NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_award_items_site (site_id, sort_order),
  FOREIGN KEY (site_id) REFERENCES sites(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE press_items (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  site_id INT UNSIGNED NOT NULL,
  outlet VARCHAR(120) NOT NULL,
  headline VARCHAR(200) NOT NULL,
  published_on DATETIME NULL,
  link VARCHAR(500) NOT NULL DEFAULT '',
  media_id INT UNSIGNED NULL,
  sort_order INT NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_press_items_site (site_id, sort_order),
  FOREIGN KEY (site_id) REFERENCES sites(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------- F8 review photos (one optional photo per review; shown only once the review is approved)
ALTER TABLE reviews
  ADD COLUMN media_id INT UNSIGNED NULL AFTER comment,
  ADD KEY idx_reviews_media (media_id);
