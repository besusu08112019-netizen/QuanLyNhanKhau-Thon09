CREATE TABLE IF NOT EXISTS poverty_outside_residents (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  village_id BIGINT UNSIGNED NOT NULL,
  head_name VARCHAR(150) NOT NULL,
  permanent_address VARCHAR(255) NOT NULL,
  local_address VARCHAR(255) NOT NULL,
  poverty_type ENUM('POOR','NEAR_POOR') NOT NULL,
  decision_number VARCHAR(120) NULL,
  note TEXT NULL,
  created_by BIGINT UNSIGNED NOT NULL,
  updated_by BIGINT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  deleted_at DATETIME NULL,
  KEY idx_poverty_outside_village (village_id, deleted_at, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
