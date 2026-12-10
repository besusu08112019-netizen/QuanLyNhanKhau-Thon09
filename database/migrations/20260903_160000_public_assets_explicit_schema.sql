-- Public Assets explicit schema/catalog migration.
-- Operator-controlled upgrade path only. Do not execute from GET/read requests.

CREATE TABLE IF NOT EXISTS `public_asset_types` (
  `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `village_id` BIGINT UNSIGNED NOT NULL DEFAULT 1,
  `category` VARCHAR(120) NOT NULL,
  `name` VARCHAR(180) NOT NULL,
  `icon` VARCHAR(80) NOT NULL DEFAULT 'fa-building-columns',
  `sort_order` INT NOT NULL DEFAULT 0,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_public_asset_types_name` (`name`),
  KEY `idx_public_asset_types_category` (`category`),
  KEY `idx_public_asset_types_active` (`is_active`),
  KEY `idx_public_asset_types_village` (`village_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `public_assets` (
  `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `village_id` BIGINT UNSIGNED NOT NULL DEFAULT 1,
  `asset_code` VARCHAR(40) NOT NULL UNIQUE,
  `asset_name` VARCHAR(255) NOT NULL,
  `type_id` BIGINT UNSIGNED NULL,
  `type_name` VARCHAR(180) NULL,
  `category` VARCHAR(120) NULL,
  `area_code` VARCHAR(80) NULL,
  `campus_area` DECIMAL(14,2) NULL,
  `building_area` DECIMAL(14,2) NULL,
  `construction_year` SMALLINT UNSIGNED NULL DEFAULT NULL,
  `operation_year` SMALLINT UNSIGNED NULL DEFAULT NULL,
  `address` VARCHAR(500) NULL,
  `latitude` DECIMAL(11,8) NULL,
  `longitude` DECIMAL(11,8) NULL,
  `gps_accuracy` DECIMAL(10,2) NULL,
  `gps_updated_at` DATETIME NULL,
  `cover_photo_url` VARCHAR(500) NULL,
  `description` TEXT NULL,
  `managing_unit` VARCHAR(255) NULL,
  `manager_name` VARCHAR(255) NULL,
  `manager_position` VARCHAR(255) NULL,
  `manager_phone` VARCHAR(80) NULL,
  `note` TEXT NULL,
  `status` ENUM('ACTIVE','REPAIRING','SUSPENDED','INACTIVE','DELETED') NOT NULL DEFAULT 'ACTIVE',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  `created_by` BIGINT UNSIGNED NULL,
  `updated_by` BIGINT UNSIGNED NULL,
  `deleted_at` DATETIME NULL,
  `deleted_by` BIGINT UNSIGNED NULL,
  KEY `idx_public_assets_type` (`type_id`),
  KEY `idx_public_assets_area` (`area_code`),
  KEY `idx_public_assets_campus_area` (`campus_area`),
  KEY `idx_public_assets_status` (`status`),
  KEY `idx_public_assets_location` (`latitude`, `longitude`),
  KEY `idx_public_assets_village` (`village_id`),
  CONSTRAINT `fk_public_assets_type` FOREIGN KEY (`type_id`) REFERENCES `public_asset_types` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE `public_assets`
  ADD COLUMN IF NOT EXISTS `construction_year` SMALLINT UNSIGNED NULL DEFAULT NULL AFTER `building_area`,
  ADD COLUMN IF NOT EXISTS `operation_year` SMALLINT UNSIGNED NULL DEFAULT NULL AFTER `construction_year`,
  ADD COLUMN IF NOT EXISTS `gps_updated_at` DATETIME NULL AFTER `gps_accuracy`,
  ADD COLUMN IF NOT EXISTS `manager_position` VARCHAR(255) NULL AFTER `manager_name`;

CREATE TABLE IF NOT EXISTS `public_asset_inventory_groups` (
  `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `village_id` BIGINT UNSIGNED NOT NULL DEFAULT 1,
  `name` VARCHAR(180) NOT NULL,
  `parent_name` VARCHAR(180) NULL,
  `sort_order` INT NOT NULL DEFAULT 0,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_public_asset_inventory_groups_name` (`name`),
  KEY `idx_public_asset_inventory_groups_active` (`is_active`),
  KEY `idx_public_asset_inventory_groups_parent` (`parent_name`),
  KEY `idx_public_asset_inventory_groups_village` (`village_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `public_asset_inventory_items` (
  `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `village_id` BIGINT UNSIGNED NOT NULL DEFAULT 1,
  `public_asset_id` BIGINT UNSIGNED NOT NULL,
  `inventory_code` VARCHAR(60) NOT NULL,
  `item_name` VARCHAR(255) NOT NULL,
  `group_id` BIGINT UNSIGNED NULL,
  `group_name` VARCHAR(180) NULL,
  `quantity` DECIMAL(14,2) NOT NULL DEFAULT 1,
  `estimated_value` DECIMAL(15,2) NULL,
  `unit` VARCHAR(80) NULL,
  `purchase_date` DATE NULL,
  `warranty_until` DATE NULL,
  `condition_status` ENUM('NEW','GOOD','IN_USE','MAINTENANCE','LIGHT_DAMAGE','HEAVY_DAMAGE','NEEDS_REPAIR','LIQUIDATED','DELETED') NOT NULL DEFAULT 'IN_USE',
  `start_use_date` DATE NULL,
  `location_in_asset` VARCHAR(255) NULL,
  `manager_name` VARCHAR(255) NULL,
  `manager_phone` VARCHAR(80) NULL,
  `maintenance_cycle` VARCHAR(120) NULL,
  `note` TEXT NULL,
  `photo_url` VARCHAR(500) NULL,
  `status` ENUM('ACTIVE','DELETED') NOT NULL DEFAULT 'ACTIVE',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  `created_by` BIGINT UNSIGNED NULL,
  `updated_by` BIGINT UNSIGNED NULL,
  `deleted_at` DATETIME NULL,
  `deleted_by` BIGINT UNSIGNED NULL,
  UNIQUE KEY `uq_public_asset_inventory_code` (`inventory_code`),
  KEY `idx_public_asset_inventory_asset` (`public_asset_id`),
  KEY `idx_public_asset_inventory_group` (`group_id`),
  KEY `idx_public_asset_inventory_condition` (`condition_status`),
  KEY `idx_public_asset_inventory_status` (`status`),
  KEY `idx_public_asset_inventory_items_village` (`village_id`),
  CONSTRAINT `fk_public_asset_inventory_asset` FOREIGN KEY (`public_asset_id`) REFERENCES `public_assets` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_public_asset_inventory_group` FOREIGN KEY (`group_id`) REFERENCES `public_asset_inventory_groups` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE `public_asset_inventory_items`
  ADD COLUMN IF NOT EXISTS `estimated_value` DECIMAL(15,2) NULL AFTER `quantity`,
  ADD COLUMN IF NOT EXISTS `purchase_date` DATE NULL AFTER `unit`,
  ADD COLUMN IF NOT EXISTS `warranty_until` DATE NULL AFTER `purchase_date`,
  ADD COLUMN IF NOT EXISTS `manager_name` VARCHAR(255) NULL AFTER `location_in_asset`,
  ADD COLUMN IF NOT EXISTS `manager_phone` VARCHAR(80) NULL AFTER `manager_name`,
  ADD COLUMN IF NOT EXISTS `maintenance_cycle` VARCHAR(120) NULL AFTER `manager_phone`;

CREATE TABLE IF NOT EXISTS `public_asset_maintenance_schedules` (
  `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `village_id` BIGINT UNSIGNED NOT NULL DEFAULT 1,
  `public_asset_id` BIGINT UNSIGNED NOT NULL,
  `inventory_item_id` BIGINT UNSIGNED NULL,
  `maintenance_code` VARCHAR(60) NOT NULL,
  `title` VARCHAR(255) NOT NULL,
  `scheduled_date` DATE NOT NULL,
  `completed_at` DATETIME NULL,
  `manager_name` VARCHAR(255) NULL,
  `cost` DECIMAL(15,2) NULL,
  `status` ENUM('SCHEDULED','DONE','CANCELLED') NOT NULL DEFAULT 'SCHEDULED',
  `note` TEXT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  `created_by` BIGINT UNSIGNED NULL,
  `updated_by` BIGINT UNSIGNED NULL,
  `deleted_at` DATETIME NULL,
  `deleted_by` BIGINT UNSIGNED NULL,
  UNIQUE KEY `uq_public_asset_maintenance_code` (`maintenance_code`),
  KEY `idx_public_asset_maintenance_asset` (`public_asset_id`),
  KEY `idx_public_asset_maintenance_item` (`inventory_item_id`),
  KEY `idx_public_asset_maintenance_status` (`status`),
  KEY `idx_public_asset_maintenance_due` (`scheduled_date`),
  KEY `idx_public_asset_maintenance_schedules_village` (`village_id`),
  CONSTRAINT `fk_public_asset_maintenance_asset` FOREIGN KEY (`public_asset_id`) REFERENCES `public_assets` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_public_asset_maintenance_item` FOREIGN KEY (`inventory_item_id`) REFERENCES `public_asset_inventory_items` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `public_asset_types` (`village_id`, `category`, `name`, `icon`, `sort_order`, `is_active`)
SELECT v.`id`, seed.`category`, seed.`name`, seed.`icon`, seed.`sort_order`, 1
FROM `villages` v
JOIN (SELECT MIN(`id`) AS `id` FROM `villages` HAVING COUNT(*) = 1) current_village
  ON current_village.`id` = v.`id`
JOIN (
  SELECT 'Hành chính' AS `category`, 'Trụ sở thôn' AS `name`, 'fa-landmark' AS `icon`, 10 AS `sort_order` UNION ALL
  SELECT 'Hành chính', 'Nhà văn hóa', 'fa-building-columns', 20 UNION ALL
  SELECT 'Hành chính', 'Nhà sinh hoạt cộng đồng', 'fa-people-roof', 30 UNION ALL
  SELECT 'Giáo dục', 'Trường học', 'fa-school', 40 UNION ALL
  SELECT 'Giáo dục', 'Điểm trường', 'fa-chalkboard-user', 50 UNION ALL
  SELECT 'Giáo dục', 'Nhà trẻ', 'fa-child-reaching', 60 UNION ALL
  SELECT 'Y tế', 'Trạm y tế', 'fa-kit-medical', 70 UNION ALL
  SELECT 'Tôn giáo, tín ngưỡng', 'Đình', 'fa-place-of-worship', 80 UNION ALL
  SELECT 'Tôn giáo, tín ngưỡng', 'Chùa', 'fa-vihara', 90 UNION ALL
  SELECT 'Tôn giáo, tín ngưỡng', 'Đền', 'fa-gopuram', 100 UNION ALL
  SELECT 'Tôn giáo, tín ngưỡng', 'Miếu', 'fa-place-of-worship', 110 UNION ALL
  SELECT 'Tôn giáo, tín ngưỡng', 'Nhà thờ', 'fa-church', 120 UNION ALL
  SELECT 'Tôn giáo, tín ngưỡng', 'Điểm sinh hoạt tôn giáo', 'fa-hands-praying', 130 UNION ALL
  SELECT 'Văn hóa - Thể thao', 'Sân bóng', 'fa-futbol', 140 UNION ALL
  SELECT 'Văn hóa - Thể thao', 'Sân chơi', 'fa-children', 150 UNION ALL
  SELECT 'Văn hóa - Thể thao', 'Khu thể thao', 'fa-dumbbell', 160 UNION ALL
  SELECT 'Hạ tầng', 'Cầu', 'fa-road-bridge', 170 UNION ALL
  SELECT 'Hạ tầng', 'Đường', 'fa-road', 180 UNION ALL
  SELECT 'Hạ tầng', 'Trạm điện', 'fa-bolt', 190 UNION ALL
  SELECT 'Hạ tầng', 'Trạm bơm', 'fa-faucet-drip', 200 UNION ALL
  SELECT 'Hạ tầng', 'Hồ chứa nước', 'fa-water', 210 UNION ALL
  SELECT 'Hạ tầng', 'Công trình thủy lợi', 'fa-person-digging', 220 UNION ALL
  SELECT 'Môi trường', 'Điểm tập kết rác', 'fa-recycle', 230 UNION ALL
  SELECT 'Môi trường', 'Nhà vệ sinh công cộng', 'fa-restroom', 240
) seed
WHERE NOT EXISTS (SELECT 1 FROM `public_asset_types` existing WHERE existing.`name` = seed.`name`);

INSERT INTO `public_asset_inventory_groups` (`village_id`, `name`, `parent_name`, `sort_order`, `is_active`)
SELECT v.`id`, seed.`name`, seed.`parent_name`, seed.`sort_order`, 1
FROM `villages` v
JOIN (SELECT MIN(`id`) AS `id` FROM `villages` HAVING COUNT(*) = 1) current_village
  ON current_village.`id` = v.`id`
JOIN (
  SELECT 'Nội thất' AS `name`, 'Nội thất' AS `parent_name`, 10 AS `sort_order` UNION ALL
  SELECT 'Bàn', 'Nội thất', 20 UNION ALL
  SELECT 'Ghế', 'Nội thất', 30 UNION ALL
  SELECT 'Tủ', 'Nội thất', 40 UNION ALL
  SELECT 'Kệ', 'Nội thất', 50 UNION ALL
  SELECT 'Thiết bị điện', 'Thiết bị điện', 60 UNION ALL
  SELECT 'Quạt', 'Thiết bị điện', 70 UNION ALL
  SELECT 'Điều hòa', 'Thiết bị điện', 80 UNION ALL
  SELECT 'Đèn', 'Thiết bị điện', 90 UNION ALL
  SELECT 'Bình nóng lạnh', 'Thiết bị điện', 100 UNION ALL
  SELECT 'Thiết bị điện tử', 'Thiết bị điện tử', 110 UNION ALL
  SELECT 'Điện tử', 'Thiết bị điện tử', 120 UNION ALL
  SELECT 'Máy tính', 'Thiết bị điện tử', 130 UNION ALL
  SELECT 'Máy in', 'Thiết bị điện tử', 140 UNION ALL
  SELECT 'Máy chiếu', 'Thiết bị điện tử', 150 UNION ALL
  SELECT 'Loa', 'Thiết bị điện tử', 160 UNION ALL
  SELECT 'Amply', 'Thiết bị điện tử', 170 UNION ALL
  SELECT 'Micro', 'Thiết bị điện tử', 180 UNION ALL
  SELECT 'Camera', 'Thiết bị điện tử', 190 UNION ALL
  SELECT 'Thiết bị PCCC', 'Thiết bị PCCC', 200 UNION ALL
  SELECT 'PCCC', 'Thiết bị PCCC', 210 UNION ALL
  SELECT 'Bình chữa cháy', 'Thiết bị PCCC', 220 UNION ALL
  SELECT 'Tủ PCCC', 'Thiết bị PCCC', 230 UNION ALL
  SELECT 'Chuông báo cháy', 'Thiết bị PCCC', 240 UNION ALL
  SELECT 'Thiết bị khác', 'Thiết bị khác', 250 UNION ALL
  SELECT 'Dụng cụ vệ sinh', 'Thiết bị khác', 260 UNION ALL
  SELECT 'Thiết bị thể thao', 'Thiết bị khác', 270 UNION ALL
  SELECT 'Thiết bị y tế', 'Thiết bị khác', 280 UNION ALL
  SELECT 'Thiết bị văn phòng', 'Thiết bị khác', 290 UNION ALL
  SELECT 'Thiết bị', 'Thiết bị khác', 300 UNION ALL
  SELECT 'Máy móc', 'Thiết bị khác', 310 UNION ALL
  SELECT 'Bàn ghế', 'Nội thất', 320 UNION ALL
  SELECT 'Cờ', 'Thiết bị khác', 330
) seed
WHERE NOT EXISTS (SELECT 1 FROM `public_asset_inventory_groups` existing WHERE existing.`name` = seed.`name`);
