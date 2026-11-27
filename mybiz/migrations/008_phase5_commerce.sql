-- Phase 5 — Commerce, marketplace & regional (PRD §16 Phase 5; Phase 2 leftovers: Razorpay/PayPal, tax invoices).

-- ---------------- Tax invoices (owner tax profile; snapshot copied onto each invoice)
CREATE TABLE tax_profiles (
  user_id INT UNSIGNED NOT NULL PRIMARY KEY,
  legal_name VARCHAR(190) NOT NULL DEFAULT '',
  billing_address VARCHAR(500) NOT NULL DEFAULT '',
  registration_number VARCHAR(40) NOT NULL DEFAULT '',   -- e.g. GSTIN / VAT ID; format checked loosely only
  tax_label VARCHAR(20) NOT NULL DEFAULT 'GST',
  tax_rate DECIMAL(5,2) NOT NULL DEFAULT 0,              -- percent; prices are treated as tax-inclusive
  sac_code VARCHAR(20) NOT NULL DEFAULT '',              -- HSN / SAC / service code (optional)
  place_of_supply VARCHAR(80) NOT NULL DEFAULT '',
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE invoices
  ADD COLUMN tax_rate DECIMAL(5,2) NOT NULL DEFAULT 0 AFTER credit,
  ADD COLUMN tax_amount DECIMAL(10,2) NOT NULL DEFAULT 0 AFTER tax_rate,
  ADD COLUMN tax_label VARCHAR(20) NOT NULL DEFAULT '' AFTER tax_amount,
  ADD COLUMN tax_number VARCHAR(40) NOT NULL DEFAULT '' AFTER tax_label,
  ADD COLUMN legal_name VARCHAR(190) NOT NULL DEFAULT '' AFTER tax_number,
  ADD COLUMN billing_address VARCHAR(500) NOT NULL DEFAULT '' AFTER legal_name,
  ADD COLUMN sac_code VARCHAR(20) NOT NULL DEFAULT '' AFTER billing_address,
  ADD COLUMN place_of_supply VARCHAR(80) NOT NULL DEFAULT '' AFTER sac_code;

-- ---------------- Gateway plan cache (Razorpay plans / PayPal billing plans are created once per price)
CREATE TABLE gateway_plans (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  gateway VARCHAR(20) NOT NULL,
  price_key VARCHAR(80) NOT NULL,                        -- currency:interval:minor-amount
  gateway_plan_id VARCHAR(190) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_gateway_plan (gateway, price_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------- A12 Template marketplace
CREATE TABLE designer_profiles (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL UNIQUE,
  display_name VARCHAR(100) NOT NULL,
  contact_email VARCHAR(190) NOT NULL,
  website VARCHAR(255) NOT NULL DEFAULT '',
  status ENUM('active','suspended') NOT NULL DEFAULT 'active',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE marketplace_templates (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  designer_id INT UNSIGNED NOT NULL,
  title VARCHAR(100) NOT NULL,
  description VARCHAR(255) NOT NULL DEFAULT '',
  layout JSON NOT NULL,                                  -- {"hero": "center|split|cover", "cards": "grid|list"}
  tier ENUM('free','premium') NOT NULL DEFAULT 'premium',
  preview_media_id INT UNSIGNED NULL,
  status ENUM('draft','submitted','approved','rejected','published','unpublished') NOT NULL DEFAULT 'draft',
  review_note VARCHAR(500) NOT NULL DEFAULT '',
  revenue_share_pct DECIMAL(5,2) NOT NULL DEFAULT 70,    -- designer's share, set by admin at approval; data only (no payouts)
  template_id INT UNSIGNED NULL,                         -- the templates row created on publish (owners pick it)
  submitted_at DATETIME NULL,
  reviewed_at DATETIME NULL,
  reviewed_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_mt_designer (designer_id, status),
  KEY idx_mt_status (status),
  FOREIGN KEY (designer_id) REFERENCES designer_profiles(id) ON DELETE CASCADE,
  FOREIGN KEY (template_id) REFERENCES templates(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------- Orders-lite: cart-less order requests with status tracking
CREATE TABLE order_requests (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  site_id INT UNSIGNED NOT NULL,
  ref CHAR(11) NOT NULL UNIQUE,                          -- customer-facing reference, e.g. OR-7K2M9QXA
  customer_name VARCHAR(100) NOT NULL,
  phone VARCHAR(40) NOT NULL DEFAULT '',
  phone_digits VARCHAR(20) NOT NULL DEFAULT '',          -- normalised for tracking lookups
  email VARCHAR(190) NOT NULL DEFAULT '',
  items JSON NOT NULL,                                   -- [{"title": "...", "qty": 2, "catalog_item_id": 12 | null}]
  notes VARCHAR(1000) NOT NULL DEFAULT '',
  pickup_at DATETIME NULL,
  status ENUM('new','confirmed','ready','completed','cancelled') NOT NULL DEFAULT 'new',
  owner_note VARCHAR(500) NOT NULL DEFAULT '',
  ip_hash CHAR(64) NOT NULL DEFAULT '',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_or_site_status (site_id, status, created_at),
  KEY idx_or_phone (site_id, phone_digits),
  FOREIGN KEY (site_id) REFERENCES sites(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
