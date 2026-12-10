-- Agricultural Land explicit schema/catalog convergence.
-- Idempotent, additive, and tenant-safe. Do not run as part of GET/read paths.

SET @agland_zone_input_unit_needs_modify := (
  SELECT COUNT(*)
  FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'agricultural_land_zones'
    AND COLUMN_NAME = 'input_unit'
    AND NOT (
      COLUMN_TYPE = 'enum(''m2'',''sao'',''mau'',''ha'')'
      AND IS_NULLABLE = 'NO'
      AND COLUMN_DEFAULT = 'm2'
    )
);
SET @agland_sql := IF(
  @agland_zone_input_unit_needs_modify > 0,
  'ALTER TABLE `agricultural_land_zones` MODIFY COLUMN `input_unit` ENUM(''m2'',''sao'',''mau'',''ha'') NOT NULL DEFAULT ''m2''',
  'DO 0'
);
PREPARE agland_stmt FROM @agland_sql;
EXECUTE agland_stmt;
DEALLOCATE PREPARE agland_stmt;

SET @agland_settings_default_unit_needs_modify := (
  SELECT COUNT(*)
  FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'agricultural_land_settings'
    AND COLUMN_NAME = 'default_unit'
    AND NOT (
      COLUMN_TYPE = 'enum(''m2'',''sao'',''mau'',''ha'')'
      AND IS_NULLABLE = 'NO'
      AND COLUMN_DEFAULT = 'mau'
    )
);
SET @agland_sql := IF(
  @agland_settings_default_unit_needs_modify > 0,
  'ALTER TABLE `agricultural_land_settings` MODIFY COLUMN `default_unit` ENUM(''m2'',''sao'',''mau'',''ha'') NOT NULL DEFAULT ''mau''',
  'DO 0'
);
PREPARE agland_stmt FROM @agland_sql;
EXECUTE agland_stmt;
DEALLOCATE PREPARE agland_stmt;

SET @agland_settings_sao_needs_add := (
  SELECT COUNT(*) = 0
  FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'agricultural_land_settings'
    AND COLUMN_NAME = 'sao_m2'
);
SET @agland_sql := IF(
  @agland_settings_sao_needs_add,
  'ALTER TABLE `agricultural_land_settings` ADD COLUMN `sao_m2` DECIMAL(10,2) NOT NULL DEFAULT 360 AFTER `default_unit`',
  'DO 0'
);
PREPARE agland_stmt FROM @agland_sql;
EXECUTE agland_stmt;
DEALLOCATE PREPARE agland_stmt;

SET @agland_settings_mau_needs_add := (
  SELECT COUNT(*) = 0
  FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'agricultural_land_settings'
    AND COLUMN_NAME = 'mau_m2'
);
SET @agland_sql := IF(
  @agland_settings_mau_needs_add,
  'ALTER TABLE `agricultural_land_settings` ADD COLUMN `mau_m2` DECIMAL(10,2) NOT NULL DEFAULT 3600 AFTER `sao_m2`',
  'DO 0'
);
PREPARE agland_stmt FROM @agland_sql;
EXECUTE agland_stmt;
DEALLOCATE PREPARE agland_stmt;

SET @agland_usage_type_exact_count := (
  SELECT COUNT(*)
  FROM (
    SELECT 'LUA' AS `code`, 'Lúa' AS `name`, 10 AS `display_order`, 1 AS `is_active` UNION ALL
    SELECT 'NGO', 'Ngô', 20, 1 UNION ALL
    SELECT 'LAC', 'Lạc', 30, 1 UNION ALL
    SELECT 'RAU_MAU', 'Rau màu', 40, 1 UNION ALL
    SELECT 'HOA_MAU', 'Hoa màu', 50, 1 UNION ALL
    SELECT 'CAY_AN_QUA', 'Cây ăn quả', 60, 1 UNION ALL
    SELECT 'CAY_LAU_NAM', 'Cây lâu năm', 70, 1 UNION ALL
    SELECT 'THUY_SAN', 'Nuôi trồng thủy sản', 80, 1 UNION ALL
    SELECT 'KHAC', 'Khác', 90, 1
  ) seed
  WHERE EXISTS (
    SELECT 1
    FROM `land_usage_types` existing
    WHERE existing.`code` = seed.`code`
      AND existing.`name` = seed.`name`
      AND existing.`display_order` = seed.`display_order`
      AND existing.`is_active` = seed.`is_active`
  )
);

SET @agland_usage_type_missing_count := 9 - @agland_usage_type_exact_count;

SET @agland_usage_type_conflict_count := (
  SELECT COUNT(*)
  FROM (
    SELECT 'LUA' AS `code`, 'Lúa' AS `name`, 10 AS `display_order`, 1 AS `is_active` UNION ALL
    SELECT 'NGO', 'Ngô', 20, 1 UNION ALL
    SELECT 'LAC', 'Lạc', 30, 1 UNION ALL
    SELECT 'RAU_MAU', 'Rau màu', 40, 1 UNION ALL
    SELECT 'HOA_MAU', 'Hoa màu', 50, 1 UNION ALL
    SELECT 'CAY_AN_QUA', 'Cây ăn quả', 60, 1 UNION ALL
    SELECT 'CAY_LAU_NAM', 'Cây lâu năm', 70, 1 UNION ALL
    SELECT 'THUY_SAN', 'Nuôi trồng thủy sản', 80, 1 UNION ALL
    SELECT 'KHAC', 'Khác', 90, 1
  ) seed
  INNER JOIN `land_usage_types` existing
    ON existing.`code` = seed.`code`
  WHERE existing.`name` <> seed.`name`
     OR existing.`display_order` <> seed.`display_order`
     OR existing.`is_active` <> seed.`is_active`
);

SET @agland_village_count := (SELECT COUNT(*) FROM `villages`);
SET @agland_sql := IF(
  @agland_usage_type_missing_count > 0 AND @agland_village_count <> 1,
  'SELECT * FROM `__agricultural_land_requires_exactly_one_village__`',
  'DO 0'
);
PREPARE agland_stmt FROM @agland_sql;
EXECUTE agland_stmt;
DEALLOCATE PREPARE agland_stmt;

SET @agland_sql := IF(
  @agland_usage_type_conflict_count > 0,
  'SELECT * FROM `__agricultural_land_catalog_conflict_detected__`',
  'DO 0'
);
PREPARE agland_stmt FROM @agland_sql;
EXECUTE agland_stmt;
DEALLOCATE PREPARE agland_stmt;

INSERT INTO `land_usage_types` (`village_id`, `code`, `name`, `display_order`, `is_active`)
SELECT v.`id`, seed.`code`, seed.`name`, seed.`display_order`, seed.`is_active`
FROM `villages` v
JOIN (SELECT MIN(`id`) AS `id` FROM `villages` HAVING COUNT(*) = 1) current_village
  ON current_village.`id` = v.`id`
JOIN (
  SELECT 'LUA' AS `code`, 'Lúa' AS `name`, 10 AS `display_order`, 1 AS `is_active` UNION ALL
  SELECT 'NGO', 'Ngô', 20, 1 UNION ALL
  SELECT 'LAC', 'Lạc', 30, 1 UNION ALL
  SELECT 'RAU_MAU', 'Rau màu', 40, 1 UNION ALL
  SELECT 'HOA_MAU', 'Hoa màu', 50, 1 UNION ALL
  SELECT 'CAY_AN_QUA', 'Cây ăn quả', 60, 1 UNION ALL
  SELECT 'CAY_LAU_NAM', 'Cây lâu năm', 70, 1 UNION ALL
  SELECT 'THUY_SAN', 'Nuôi trồng thủy sản', 80, 1 UNION ALL
  SELECT 'KHAC', 'Khác', 90, 1
) seed
WHERE @agland_usage_type_missing_count > 0
  AND NOT EXISTS (
    SELECT 1
    FROM `land_usage_types` existing
    WHERE existing.`village_id` = v.`id`
      AND existing.`code` = seed.`code`
  );
