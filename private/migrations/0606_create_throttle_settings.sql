-- Single-row table (id = 1) holding admin-configurable login throttle limits.
-- admin_security.php inserts the row without timestamps, so created_at/updated_at are nullable.
CREATE TABLE IF NOT EXISTS throttle_settings (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  email_max INT NOT NULL DEFAULT 5,
  ip_max INT NOT NULL DEFAULT 20,
  window_seconds INT NOT NULL DEFAULT 900,
  created_at DATETIME NULL DEFAULT NULL,
  updated_at DATETIME NULL DEFAULT NULL,
  PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
