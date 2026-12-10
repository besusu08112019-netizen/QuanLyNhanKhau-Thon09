-- Add nullable structured policy review payloads.
-- Existing review rows are intentionally not backfilled.

CREATE TABLE IF NOT EXISTS `policy_alert_reviews` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `village_id` BIGINT UNSIGNED NOT NULL,
  `citizen_id` BIGINT UNSIGNED NOT NULL,
  `alert_key` VARCHAR(120) NOT NULL,
  `reviewed_at` DATETIME NULL,
  `reviewed_by` BIGINT UNSIGNED NULL,
  `processed_at` DATETIME NULL,
  `processed_by` BIGINT UNSIGNED NULL,
  `result_status` VARCHAR(80) NULL,
  `result_payload_json` JSON NULL,
  `note` TEXT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_policy_alert_reviews_citizen_alert` (`village_id`, `citizen_id`, `alert_key`),
  KEY `idx_policy_alert_reviews_village` (`village_id`),
  KEY `idx_policy_alert_reviews_citizen` (`citizen_id`),
  KEY `idx_policy_alert_reviews_alert_status` (`village_id`, `alert_key`, `result_status`),
  KEY `idx_policy_alert_reviews_workflow` (`village_id`, `alert_key`, `reviewed_at`, `processed_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE `policy_alert_reviews`
  ADD COLUMN IF NOT EXISTS `result_payload_json` JSON NULL AFTER `result_status`;
