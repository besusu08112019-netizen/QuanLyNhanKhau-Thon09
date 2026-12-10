-- Rural Clean Water explicit schema/provisioning migration.
-- Operator-controlled upgrade path only. Do not run from GET/read requests.

CREATE TABLE IF NOT EXISTS `rural_clean_water` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `village_id` BIGINT UNSIGNED NOT NULL,
  `household_id` BIGINT UNSIGNED NOT NULL,
  `connection_type` ENUM('PIPED','BOREHOLE_WELL','DUG_WELL','WELL','RAINWATER','PURCHASED','OTHER') NOT NULL DEFAULT 'PIPED',
  `water_supply_form` ENUM('CENTRALIZED','HOUSEHOLD_SCALE','OTHER') NULL,
  `water_source` VARCHAR(255) NULL,
  `provider_name` VARCHAR(255) NULL,
  `meter_number` VARCHAR(120) NULL,
  `has_water_meter` ENUM('YES','NO','NOT_APPLICABLE') NOT NULL DEFAULT 'NOT_APPLICABLE',
  `contract_number` VARCHAR(120) NULL,
  `installed_date` DATE NULL,
  `monthly_usage_m3` DECIMAL(12,2) NOT NULL DEFAULT 0,
  `monthly_fee` DECIMAL(14,2) NOT NULL DEFAULT 0,
  `is_clean_standard` TINYINT(1) NOT NULL DEFAULT 0,
  `clean_water_status` ENUM('COMPLIANT','NON_COMPLIANT','UNKNOWN') NOT NULL DEFAULT 'UNKNOWN',
  `hygienic_water_status` ENUM('YES','NO','UNKNOWN') NOT NULL DEFAULT 'UNKNOWN',
  `last_test_date` DATE NULL,
  `test_result` VARCHAR(120) NULL,
  `verification_basis` ENUM('TEST_RESULT','PROVIDER_CONFIRMATION','AUTHORITY_LIST','OTHER','NONE') NOT NULL DEFAULT 'NONE',
  `confirmation_date` DATE NULL,
  `confirmation_agency` VARCHAR(255) NULL,
  `status` ENUM('ACTIVE','INACTIVE','NEEDS_REPAIR','DISCONNECTED','DELETED') NOT NULL DEFAULT 'ACTIVE',
  `note` TEXT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  `created_by` BIGINT UNSIGNED NULL,
  `updated_by` BIGINT UNSIGNED NULL,
  `deleted_at` DATETIME NULL,
  `deleted_by` BIGINT UNSIGNED NULL,
  PRIMARY KEY (`id`),
  KEY `idx_rural_clean_water_village` (`village_id`),
  KEY `idx_rural_clean_water_household` (`household_id`),
  KEY `idx_rural_clean_water_type` (`connection_type`),
  KEY `idx_rural_clean_water_standard` (`is_clean_standard`),
  KEY `idx_rural_clean_water_status` (`status`),
  KEY `idx_rural_clean_water_supply_form` (`water_supply_form`),
  KEY `idx_rural_clean_water_clean_status` (`clean_water_status`),
  KEY `idx_rural_clean_water_hygienic` (`hygienic_water_status`),
  CONSTRAINT `fk_rural_clean_water_household` FOREIGN KEY (`household_id`) REFERENCES `households` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE `rural_clean_water`
  ADD COLUMN IF NOT EXISTS `water_supply_form` ENUM('CENTRALIZED','HOUSEHOLD_SCALE','OTHER') NULL AFTER `connection_type`,
  ADD COLUMN IF NOT EXISTS `clean_water_status` ENUM('COMPLIANT','NON_COMPLIANT','UNKNOWN') NOT NULL DEFAULT 'UNKNOWN' AFTER `is_clean_standard`,
  ADD COLUMN IF NOT EXISTS `hygienic_water_status` ENUM('YES','NO','UNKNOWN') NOT NULL DEFAULT 'UNKNOWN' AFTER `clean_water_status`,
  ADD COLUMN IF NOT EXISTS `has_water_meter` ENUM('YES','NO','NOT_APPLICABLE') NOT NULL DEFAULT 'NOT_APPLICABLE' AFTER `meter_number`,
  ADD COLUMN IF NOT EXISTS `verification_basis` ENUM('TEST_RESULT','PROVIDER_CONFIRMATION','AUTHORITY_LIST','OTHER','NONE') NOT NULL DEFAULT 'NONE' AFTER `test_result`,
  ADD COLUMN IF NOT EXISTS `confirmation_date` DATE NULL AFTER `verification_basis`,
  ADD COLUMN IF NOT EXISTS `confirmation_agency` VARCHAR(255) NULL AFTER `confirmation_date`;

ALTER TABLE `rural_clean_water`
  MODIFY COLUMN `connection_type` ENUM('PIPED','BOREHOLE_WELL','DUG_WELL','WELL','RAINWATER','PURCHASED','OTHER') NOT NULL DEFAULT 'PIPED';

CREATE INDEX IF NOT EXISTS `idx_rural_clean_water_village` ON `rural_clean_water` (`village_id`);
CREATE INDEX IF NOT EXISTS `idx_rural_clean_water_household` ON `rural_clean_water` (`household_id`);
CREATE INDEX IF NOT EXISTS `idx_rural_clean_water_type` ON `rural_clean_water` (`connection_type`);
CREATE INDEX IF NOT EXISTS `idx_rural_clean_water_standard` ON `rural_clean_water` (`is_clean_standard`);
CREATE INDEX IF NOT EXISTS `idx_rural_clean_water_status` ON `rural_clean_water` (`status`);
CREATE INDEX IF NOT EXISTS `idx_rural_clean_water_supply_form` ON `rural_clean_water` (`water_supply_form`);
CREATE INDEX IF NOT EXISTS `idx_rural_clean_water_clean_status` ON `rural_clean_water` (`clean_water_status`);
CREATE INDEX IF NOT EXISTS `idx_rural_clean_water_hygienic` ON `rural_clean_water` (`hygienic_water_status`);

INSERT INTO `permissions` (`role`, `module`, `action`, `allowed`)
VALUES
('SUPER_ADMIN','rural_clean_water','read',1),
('SUPER_ADMIN','rural_clean_water','create',1),
('SUPER_ADMIN','rural_clean_water','update',1),
('SUPER_ADMIN','rural_clean_water','delete',1),
('SUPER_ADMIN','rural_clean_water','export',1),
('SUPER_ADMIN','rural_clean_water','print',1),
('ADMIN','rural_clean_water','read',1),
('ADMIN','rural_clean_water','create',1),
('ADMIN','rural_clean_water','update',1),
('ADMIN','rural_clean_water','delete',1),
('ADMIN','rural_clean_water','export',1),
('ADMIN','rural_clean_water','print',1),
('OFFICER','rural_clean_water','read',1),
('OFFICER','rural_clean_water','create',1),
('OFFICER','rural_clean_water','update',1),
('OFFICER','rural_clean_water','export',1),
('OFFICER','rural_clean_water','print',1),
('VIEWER','rural_clean_water','read',1)
ON DUPLICATE KEY UPDATE `allowed` = VALUES(`allowed`);
