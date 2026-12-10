-- Task 6 external owner candidate for Livestock and HouseholdBusiness.
-- Candidate only: guarded DDL, no production execution in this task.
-- No business DML, no data repair, no tenant writes.

ALTER TABLE `livestock_facilities`
  ADD COLUMN IF NOT EXISTS `owner_type` ENUM('LOCAL','EXTERNAL') NOT NULL DEFAULT 'LOCAL' AFTER `village_id`,
  ADD COLUMN IF NOT EXISTS `owner_phone` VARCHAR(120) NULL AFTER `owner_type`,
  ADD COLUMN IF NOT EXISTS `external_owner_name` VARCHAR(180) NULL AFTER `household_id`,
  ADD COLUMN IF NOT EXISTS `external_owner_contact` VARCHAR(120) NULL AFTER `external_owner_name`,
  ADD COLUMN IF NOT EXISTS `external_owner_address` VARCHAR(255) NULL AFTER `external_owner_contact`,
  MODIFY COLUMN `household_id` BIGINT UNSIGNED NULL;

CREATE INDEX IF NOT EXISTS `idx_livestock_facility_owner_type`
  ON `livestock_facilities` (`owner_type`);

ALTER TABLE `livestock`
  MODIFY COLUMN `household_id` BIGINT UNSIGNED NULL;

ALTER TABLE `household_business`
  ADD COLUMN IF NOT EXISTS `owner_type` ENUM('LOCAL','EXTERNAL') NOT NULL DEFAULT 'LOCAL' AFTER `village_id`,
  ADD COLUMN IF NOT EXISTS `owner_phone` VARCHAR(120) NULL AFTER `owner_type`,
  ADD COLUMN IF NOT EXISTS `external_owner_name` VARCHAR(180) NULL AFTER `household_id`,
  ADD COLUMN IF NOT EXISTS `external_owner_contact` VARCHAR(120) NULL AFTER `external_owner_name`,
  ADD COLUMN IF NOT EXISTS `external_owner_address` VARCHAR(255) NULL AFTER `external_owner_contact`,
  ADD COLUMN IF NOT EXISTS `area_code` VARCHAR(80) NULL AFTER `address`,
  MODIFY COLUMN `household_id` BIGINT UNSIGNED NULL;

CREATE INDEX IF NOT EXISTS `idx_household_business_owner_type`
  ON `household_business` (`owner_type`);

CREATE INDEX IF NOT EXISTS `idx_household_business_area`
  ON `household_business` (`area_code`);
