CREATE TABLE IF NOT EXISTS `policy_subject_types` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `village_id` BIGINT UNSIGNED NOT NULL,
  `code` VARCHAR(80) NOT NULL,
  `name` VARCHAR(160) NOT NULL,
  `description` TEXT NULL,
  `display_order` INT NOT NULL DEFAULT 0,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at` DATETIME NULL,
  `created_by` BIGINT UNSIGNED NULL,
  `updated_by` BIGINT UNSIGNED NULL,
  `deleted_by` BIGINT UNSIGNED NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_policy_subject_types_village_code` (`village_id`, `code`),
  KEY `idx_policy_subject_types_village_active` (`village_id`, `is_active`, `deleted_at`),
  KEY `idx_policy_subject_types_order` (`village_id`, `display_order`, `name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `citizen_policy_records` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `village_id` BIGINT UNSIGNED NOT NULL,
  `citizen_id` BIGINT UNSIGNED NOT NULL,
  `policy_type_id` BIGINT UNSIGNED NOT NULL,
  `benefit_level` VARCHAR(160) NULL,
  `decision_number` VARCHAR(120) NULL,
  `decision_date` DATE NULL,
  `issuing_authority` VARCHAR(180) NULL,
  `benefit_start_date` DATE NOT NULL,
  `benefit_end_date` DATE NULL,
  `status` VARCHAR(20) NOT NULL DEFAULT 'ACTIVE',
  `note` TEXT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at` DATETIME NULL,
  `created_by` BIGINT UNSIGNED NULL,
  `updated_by` BIGINT UNSIGNED NULL,
  `deleted_by` BIGINT UNSIGNED NULL,
  PRIMARY KEY (`id`),
  KEY `fk_citizen_policy_citizen` (`citizen_id`),
  KEY `fk_citizen_policy_type` (`policy_type_id`),
  KEY `idx_citizen_policy_village_type_status` (`village_id`, `policy_type_id`, `status`),
  KEY `idx_citizen_policy_citizen_type` (`village_id`, `citizen_id`, `policy_type_id`, `status`),
  KEY `idx_citizen_policy_dates` (`village_id`, `benefit_start_date`, `benefit_end_date`),
  CONSTRAINT `fk_citizen_policy_citizen` FOREIGN KEY (`citizen_id`) REFERENCES `citizens` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_citizen_policy_type` FOREIGN KEY (`policy_type_id`) REFERENCES `policy_subject_types` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `policy_subject_attachments` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `village_id` BIGINT UNSIGNED NOT NULL,
  `record_id` BIGINT UNSIGNED NOT NULL,
  `file_type` VARCHAR(60) NOT NULL DEFAULT 'OTHER',
  `original_name` VARCHAR(255) NOT NULL,
  `file_path` VARCHAR(500) NOT NULL,
  `mime_type` VARCHAR(120) NOT NULL,
  `file_size` BIGINT UNSIGNED NOT NULL DEFAULT 0,
  `uploaded_by` BIGINT UNSIGNED NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `deleted_at` DATETIME NULL,
  `deleted_by` BIGINT UNSIGNED NULL,
  PRIMARY KEY (`id`),
  KEY `fk_policy_attachments_record` (`record_id`),
  KEY `idx_policy_attachments_record` (`village_id`, `record_id`, `deleted_at`),
  CONSTRAINT `fk_policy_attachments_record` FOREIGN KEY (`record_id`) REFERENCES `citizen_policy_records` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `policy_subject_change_logs` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `village_id` BIGINT UNSIGNED NOT NULL,
  `record_id` BIGINT UNSIGNED NULL,
  `citizen_id` BIGINT UNSIGNED NULL,
  `policy_type_id` BIGINT UNSIGNED NULL,
  `action` VARCHAR(40) NOT NULL,
  `before_json` JSON NULL,
  `after_json` JSON NULL,
  `actor_user_id` BIGINT UNSIGNED NULL,
  `ip_address` VARCHAR(64) NULL,
  `user_agent` VARCHAR(255) NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_policy_logs_record` (`village_id`, `record_id`),
  KEY `idx_policy_logs_citizen` (`village_id`, `citizen_id`),
  KEY `idx_policy_logs_created` (`village_id`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `policy_alert_reviews` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `village_id` BIGINT UNSIGNED NOT NULL,
  `citizen_id` BIGINT UNSIGNED NOT NULL,
  `alert_key` VARCHAR(80) NOT NULL,
  `reviewed_at` DATETIME NULL,
  `reviewed_by` BIGINT UNSIGNED NULL,
  `processed_at` DATETIME NULL,
  `processed_by` BIGINT UNSIGNED NULL,
  `result_status` VARCHAR(40) NULL,
  `note` TEXT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_policy_alert_reviews_citizen_key` (`citizen_id`, `alert_key`),
  KEY `idx_policy_alert_reviews_key` (`alert_key`),
  KEY `idx_policy_alert_reviews_processed` (`processed_at`),
  KEY `idx_policy_alert_reviews_village` (`village_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE `policy_alert_reviews`
  ADD COLUMN IF NOT EXISTS `village_id` BIGINT UNSIGNED NOT NULL DEFAULT 1 AFTER `id`;

ALTER TABLE `policy_alert_reviews`
  ADD COLUMN IF NOT EXISTS `result_status` VARCHAR(40) NULL AFTER `processed_by`;

CREATE INDEX IF NOT EXISTS `idx_policy_alert_reviews_village`
  ON `policy_alert_reviews` (`village_id`);

INSERT INTO `policy_subject_types` (`village_id`, `code`, `name`, `display_order`, `is_active`) VALUES
((SELECT `id` FROM `villages` WHERE `code` = 'default' LIMIT 1), 'MERITORIOUS_PERSON', 'Nguoi co cong', 10, 1),
((SELECT `id` FROM `villages` WHERE `code` = 'default' LIMIT 1), 'WOUNDED_SOLDIER', 'Thuong binh', 20, 1),
((SELECT `id` FROM `villages` WHERE `code` = 'default' LIMIT 1), 'SICK_SOLDIER', 'Benh binh', 30, 1),
((SELECT `id` FROM `villages` WHERE `code` = 'default' LIMIT 1), 'MARTYR', 'Liet si', 40, 1),
((SELECT `id` FROM `villages` WHERE `code` = 'default' LIMIT 1), 'MARTYR_RELATIVE', 'Than nhan liet si', 50, 1),
((SELECT `id` FROM `villages` WHERE `code` = 'default' LIMIT 1), 'CHEMICAL_WARFARE_VICTIM', 'Nguoi hoat dong khang chien bi nhiem chat doc hoa hoc', 60, 1),
((SELECT `id` FROM `villages` WHERE `code` = 'default' LIMIT 1), 'SOCIAL_ASSISTANCE', 'Doi tuong bao tro xa hoi', 70, 1),
((SELECT `id` FROM `villages` WHERE `code` = 'default' LIMIT 1), 'DISABLED_PERSON', 'Nguoi khuyet tat', 80, 1)
ON DUPLICATE KEY UPDATE
  `name` = VALUES(`name`),
  `display_order` = VALUES(`display_order`),
  `is_active` = VALUES(`is_active`),
  `deleted_at` = NULL;
