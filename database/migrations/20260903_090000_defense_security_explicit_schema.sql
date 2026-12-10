-- Defense Security explicit schema/provisioning repair.
-- Additive and idempotent: no DROP, TRUNCATE, table recreation, settings dedupe, or ID remap.
-- Existing legacy settings uniqueness is intentionally not changed because some production tenants have duplicate NULL applied_year rows.

-- Defense Security canonical schema.
CREATE TABLE IF NOT EXISTS `defense_security_settings` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `village_id` BIGINT UNSIGNED NOT NULL,
  `setting_key` VARCHAR(80) NOT NULL,
  `setting_value` VARCHAR(255) NOT NULL,
  `applied_year` INT NULL,
  `applied_year_key` INT AS (COALESCE(`applied_year`, 0)) STORED,
  `note` VARCHAR(255) NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_defense_setting_scope` (`village_id`, `setting_key`, `applied_year_key`),
  KEY `idx_defense_setting_village` (`village_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `defense_nvqs_records` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `village_id` BIGINT UNSIGNED NOT NULL,
  `citizen_id` BIGINT UNSIGNED NOT NULL,
  `recruitment_year` INT NOT NULL,
  `registered_status` ENUM('YES','NO') NOT NULL DEFAULT 'NO',
  `registration_date` DATE NULL,
  `preliminary_status` ENUM('NOT_UPDATED','PENDING','PASSED','FAILED') NOT NULL DEFAULT 'NOT_UPDATED',
  `preliminary_date` DATE NULL,
  `medical_exam_status` ENUM('NOT_UPDATED','PENDING','PASSED','FAILED') NOT NULL DEFAULT 'NOT_UPDATED',
  `medical_exam_date` DATE NULL,
  `health_classification` VARCHAR(80) NULL,
  `eligibility_status` ENUM('UNKNOWN','ELIGIBLE','INELIGIBLE','DEFERRED','EXEMPT') NOT NULL DEFAULT 'UNKNOWN',
  `deferment_reason` VARCHAR(255) NULL,
  `exemption_reason` VARCHAR(255) NULL,
  `selection_status` ENUM('NOT_SELECTED','SELECTED','ENLISTED') NOT NULL DEFAULT 'NOT_SELECTED',
  `order_received` TINYINT(1) NOT NULL DEFAULT 0,
  `enlistment_date` DATE NULL,
  `enlistment_unit` VARCHAR(255) NULL,
  `active_service` TINYINT(1) NOT NULL DEFAULT 0,
  `discharge_date` DATE NULL,
  `discharge_unit` VARCHAR(255) NULL,
  `completed_service` TINYINT(1) NOT NULL DEFAULT 0,
  `status` ENUM('ACTIVE','DELETED') NOT NULL DEFAULT 'ACTIVE',
  `note` TEXT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  `created_by` BIGINT UNSIGNED NULL,
  `updated_by` BIGINT UNSIGNED NULL,
  `deleted_at` DATETIME NULL,
  `deleted_by` BIGINT UNSIGNED NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_defense_nvqs_year` (`village_id`, `citizen_id`, `recruitment_year`),
  KEY `idx_defense_nvqs_citizen` (`citizen_id`),
  KEY `idx_defense_nvqs_year` (`village_id`, `recruitment_year`),
  CONSTRAINT `fk_defense_nvqs_citizen` FOREIGN KEY (`citizen_id`) REFERENCES `citizens`(`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `defense_militia_records` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `village_id` BIGINT UNSIGNED NOT NULL,
  `citizen_id` BIGINT UNSIGNED NOT NULL,
  `militia_type` ENUM('CORE','MOBILE','ON_SITE','SPECIALIZED','OTHER') NOT NULL DEFAULT 'CORE',
  `position_name` VARCHAR(120) NULL,
  `unit_name` VARCHAR(255) NULL,
  `joined_date` DATE NULL,
  `ended_date` DATE NULL,
  `training_name` VARCHAR(255) NULL,
  `training_date` DATE NULL,
  `training_result` VARCHAR(255) NULL,
  `participation_status` ENUM('ACTIVE','PAUSED','COMPLETED','ENDED') NOT NULL DEFAULT 'ACTIVE',
  `reason` VARCHAR(255) NULL,
  `note` TEXT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  `created_by` BIGINT UNSIGNED NULL,
  `updated_by` BIGINT UNSIGNED NULL,
  `deleted_at` DATETIME NULL,
  `deleted_by` BIGINT UNSIGNED NULL,
  `status` ENUM('ACTIVE','DELETED') NOT NULL DEFAULT 'ACTIVE',
  PRIMARY KEY (`id`),
  KEY `idx_defense_militia_village` (`village_id`),
  KEY `idx_defense_militia_citizen` (`citizen_id`),
  CONSTRAINT `fk_defense_militia_citizen` FOREIGN KEY (`citizen_id`) REFERENCES `citizens`(`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `defense_security_force_records` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `village_id` BIGINT UNSIGNED NOT NULL,
  `citizen_id` BIGINT UNSIGNED NOT NULL,
  `team_name` VARCHAR(255) NOT NULL,
  `position_code` ENUM('LEADER','DEPUTY','MEMBER') NOT NULL DEFAULT 'MEMBER',
  `joined_date` DATE NULL,
  `ended_date` DATE NULL,
  `area_in_charge` VARCHAR(255) NULL,
  `participation_status` ENUM('ACTIVE','PAUSED','ENDED') NOT NULL DEFAULT 'ACTIVE',
  `reason` VARCHAR(255) NULL,
  `note` TEXT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  `created_by` BIGINT UNSIGNED NULL,
  `updated_by` BIGINT UNSIGNED NULL,
  `deleted_at` DATETIME NULL,
  `deleted_by` BIGINT UNSIGNED NULL,
  `status` ENUM('ACTIVE','DELETED') NOT NULL DEFAULT 'ACTIVE',
  PRIMARY KEY (`id`),
  KEY `idx_defense_security_force_village` (`village_id`),
  KEY `idx_defense_security_force_citizen` (`citizen_id`),
  KEY `idx_defense_security_force_team` (`village_id`, `team_name`),
  CONSTRAINT `fk_defense_security_force_citizen` FOREIGN KEY (`citizen_id`) REFERENCES `citizens`(`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `defense_security_records` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `village_id` BIGINT UNSIGNED NOT NULL,
  `citizen_id` BIGINT UNSIGNED NOT NULL,
  `record_type` ENUM('CRIMINAL_RECORD','ADMINISTRATIVE_RECORD','WATCHLIST') NOT NULL DEFAULT 'WATCHLIST',
  `classification` VARCHAR(120) NULL,
  `summary` TEXT NULL,
  `legal_basis` VARCHAR(255) NULL,
  `decision_number` VARCHAR(120) NULL,
  `issuing_authority` VARCHAR(255) NULL,
  `occurred_date` DATE NULL,
  `start_date` DATE NULL,
  `completion_date` DATE NULL,
  `source` VARCHAR(255) NULL,
  `measures` TEXT NULL,
  `result` TEXT NULL,
  `current_status` ENUM('ACTIVE','MONITORING','COMPLETED','CLOSED') NOT NULL DEFAULT 'ACTIVE',
  `next_review_date` DATE NULL,
  `note` TEXT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  `created_by` BIGINT UNSIGNED NULL,
  `updated_by` BIGINT UNSIGNED NULL,
  `deleted_at` DATETIME NULL,
  `deleted_by` BIGINT UNSIGNED NULL,
  `status` ENUM('ACTIVE','DELETED') NOT NULL DEFAULT 'ACTIVE',
  PRIMARY KEY (`id`),
  KEY `idx_defense_security_records_village` (`village_id`),
  KEY `idx_defense_security_records_citizen` (`citizen_id`),
  KEY `idx_defense_security_records_type` (`village_id`, `record_type`),
  KEY `idx_defense_security_records_review` (`village_id`, `next_review_date`, `current_status`),
  CONSTRAINT `fk_defense_security_records_citizen` FOREIGN KEY (`citizen_id`) REFERENCES `citizens`(`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `defense_security_record_logs` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `village_id` BIGINT UNSIGNED NOT NULL,
  `record_id` BIGINT UNSIGNED NOT NULL,
  `event_date` DATE NOT NULL,
  `event_type` VARCHAR(120) NULL,
  `content` TEXT NOT NULL,
  `result` TEXT NULL,
  `next_review_date` DATE NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `created_by` BIGINT UNSIGNED NULL,
  `status` ENUM('ACTIVE','DELETED') NOT NULL DEFAULT 'ACTIVE',
  PRIMARY KEY (`id`),
  KEY `idx_defense_security_record_logs_village` (`village_id`),
  KEY `idx_defense_security_record_logs_record` (`record_id`),
  CONSTRAINT `fk_defense_security_record_logs_record` FOREIGN KEY (`record_id`) REFERENCES `defense_security_records`(`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `defense_security_incident_types` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `village_id` BIGINT UNSIGNED NOT NULL,
  `code` VARCHAR(60) NOT NULL,
  `name` VARCHAR(180) NOT NULL,
  `description` VARCHAR(255) NULL,
  `display_order` INT NOT NULL DEFAULT 0,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_defense_security_incident_type` (`village_id`, `code`),
  KEY `idx_defense_security_incident_types_village` (`village_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `defense_security_incidents` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `village_id` BIGINT UNSIGNED NOT NULL,
  `incident_code` VARCHAR(80) NOT NULL,
  `incident_type_code` VARCHAR(60) NOT NULL,
  `occurred_date` DATE NOT NULL,
  `occurred_time` TIME NULL,
  `location` VARCHAR(255) NULL,
  `area_code` VARCHAR(120) NULL,
  `summary` TEXT NOT NULL,
  `asset_description` TEXT NULL,
  `estimated_damage` DECIMAL(15,2) NULL,
  `reporter_name` VARCHAR(180) NULL,
  `receiving_agency` VARCHAR(255) NULL,
  `handling_direction` TEXT NULL,
  `result` TEXT NULL,
  `incident_status` ENUM('NEW','VERIFYING','PROCESSING','COORDINATING','TRANSFERRED','RESOLVED','CLOSED','OTHER') NOT NULL DEFAULT 'NEW',
  `note` TEXT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  `created_by` BIGINT UNSIGNED NULL,
  `updated_by` BIGINT UNSIGNED NULL,
  `deleted_at` DATETIME NULL,
  `deleted_by` BIGINT UNSIGNED NULL,
  `status` ENUM('ACTIVE','DELETED') NOT NULL DEFAULT 'ACTIVE',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_defense_security_incident_code` (`village_id`, `incident_code`),
  KEY `idx_defense_security_incidents_village` (`village_id`),
  KEY `idx_defense_security_incidents_type` (`village_id`, `incident_type_code`),
  KEY `idx_defense_security_incidents_date` (`village_id`, `occurred_date`),
  KEY `idx_defense_security_incidents_status` (`village_id`, `incident_status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `defense_security_incident_people` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `village_id` BIGINT UNSIGNED NOT NULL,
  `incident_id` BIGINT UNSIGNED NOT NULL,
  `citizen_id` BIGINT UNSIGNED NULL,
  `role_code` ENUM('REPORTER','AFFECTED','WITNESS','REPORTED','RELATED','OTHER') NOT NULL DEFAULT 'RELATED',
  `external_name` VARCHAR(180) NULL,
  `external_contact` VARCHAR(120) NULL,
  `description` VARCHAR(255) NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `created_by` BIGINT UNSIGNED NULL,
  `status` ENUM('ACTIVE','DELETED') NOT NULL DEFAULT 'ACTIVE',
  PRIMARY KEY (`id`),
  KEY `idx_defense_security_incident_people_village` (`village_id`),
  KEY `idx_defense_security_incident_people_incident` (`incident_id`),
  KEY `idx_defense_security_incident_people_citizen` (`citizen_id`),
  CONSTRAINT `fk_defense_security_incident_people_incident` FOREIGN KEY (`incident_id`) REFERENCES `defense_security_incidents`(`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_defense_security_incident_people_citizen` FOREIGN KEY (`citizen_id`) REFERENCES `citizens`(`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `defense_security_incident_logs` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `village_id` BIGINT UNSIGNED NOT NULL,
  `incident_id` BIGINT UNSIGNED NOT NULL,
  `event_at` DATETIME NOT NULL,
  `event_type` VARCHAR(120) NULL,
  `content` TEXT NOT NULL,
  `new_status` ENUM('NEW','VERIFYING','PROCESSING','COORDINATING','TRANSFERRED','RESOLVED','CLOSED','OTHER') NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `created_by` BIGINT UNSIGNED NULL,
  `status` ENUM('ACTIVE','DELETED') NOT NULL DEFAULT 'ACTIVE',
  PRIMARY KEY (`id`),
  KEY `idx_defense_security_incident_logs_village` (`village_id`),
  KEY `idx_defense_security_incident_logs_incident` (`incident_id`),
  CONSTRAINT `fk_defense_security_incident_logs_incident` FOREIGN KEY (`incident_id`) REFERENCES `defense_security_incidents`(`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Idempotent seed repair for existing Defense Security installations.
INSERT INTO `defense_security_settings` (`village_id`, `setting_key`, `setting_value`, `applied_year`)
SELECT v.`id`, seed.`setting_key`, seed.`setting_value`, NULL
FROM `villages` v
JOIN (
  SELECT 'nvqs_warning_age' AS `setting_key`, '16' AS `setting_value` UNION ALL
  SELECT 'nvqs_registration_age', '17' UNION ALL
  SELECT 'nvqs_call_age', '18' UNION ALL
  SELECT 'nvqs_follow_end_age', '25' UNION ALL
  SELECT 'nvqs_extended_follow_end_age', '27' UNION ALL
  SELECT 'nvqs_warning_months_before', '12'
) seed
WHERE v.`status` IN ('ACTIVE','READY')
  AND NOT EXISTS (
    SELECT 1 FROM `defense_security_settings` existing
    WHERE existing.`village_id` = v.`id`
      AND existing.`setting_key` = seed.`setting_key`
      AND existing.`applied_year` IS NULL
  );

INSERT INTO `defense_security_incident_types` (`village_id`, `code`, `name`, `display_order`, `is_active`)
SELECT v.`id`, seed.`code`, seed.`name`, seed.`display_order`, 1
FROM `villages` v
JOIN (
  SELECT 'THEFT' AS `code`, 'Mất trộm/trộm cắp' AS `name`, 10 AS `display_order` UNION ALL
  SELECT 'PROPERTY_LOSS', 'Mất tài sản', 11 UNION ALL
  SELECT 'FIGHT', 'Đánh nhau/gây gổ', 12 UNION ALL
  SELECT 'DISTURBANCE', 'Gây rối trật tự', 13 UNION ALL
  SELECT 'CONFLICT', 'Mâu thuẫn', 14 UNION ALL
  SELECT 'FAMILY_CONFLICT', 'Mâu thuẫn gia đình', 15 UNION ALL
  SELECT 'PROPERTY_DAMAGE', 'Hủy hoại tài sản', 16 UNION ALL
  SELECT 'NOISE', 'Phản ánh tiếng ồn', 17 UNION ALL
  SELECT 'SUSPICIOUS_PERSON', 'Người lạ/người có biểu hiện nghi vấn', 18 UNION ALL
  SELECT 'OTHER', 'Vụ việc khác', 19
) seed
WHERE v.`status` IN ('ACTIVE','READY')
ON DUPLICATE KEY UPDATE
  `name` = VALUES(`name`),
  `display_order` = VALUES(`display_order`),
  `is_active` = VALUES(`is_active`);
