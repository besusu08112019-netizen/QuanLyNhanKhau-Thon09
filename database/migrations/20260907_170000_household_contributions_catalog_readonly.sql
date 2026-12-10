-- Batch 5C Household Contributions catalog/config readiness.
-- Catalog INSERT only. No DDL, no UPDATE, no DELETE, no business data writes.

SET @batch5c_village_count := (SELECT COUNT(*) FROM `villages`);
SET @batch5c_missing_categories := (
  SELECT COUNT(*)
  FROM (
    SELECT 'CAT01' AS `code` UNION ALL
    SELECT 'CAT02' UNION ALL
    SELECT 'CAT03' UNION ALL
    SELECT 'CAT04' UNION ALL
    SELECT 'CAT05' UNION ALL
    SELECT 'CAT06' UNION ALL
    SELECT 'CAT07' UNION ALL
    SELECT 'CAT08' UNION ALL
    SELECT 'CAT09'
  ) seed
  WHERE NOT EXISTS (
    SELECT 1
    FROM `contribution_categories` existing
    WHERE existing.`code` = seed.`code`
      AND existing.`status` = 'ACTIVE'
  )
);
SET @batch5c_missing_templates := (
  SELECT COUNT(*)
  FROM (SELECT 'WASTE_COLLECTION' AS `template_code`) seed
  WHERE NOT EXISTS (
    SELECT 1
    FROM `contribution_rule_templates` existing
    WHERE existing.`template_code` = seed.`template_code`
      AND existing.`status` = 'ACTIVE'
      AND existing.`unit_type` = 'PERSON'
      AND existing.`amount` = 0
      AND existing.`target_config_json` LIKE '%ALL_PEOPLE%'
  )
);
SET @batch5c_category_conflicts := (
  SELECT COUNT(*)
  FROM (
    SELECT 'CAT01' AS `code` UNION ALL
    SELECT 'CAT02' UNION ALL
    SELECT 'CAT03' UNION ALL
    SELECT 'CAT04' UNION ALL
    SELECT 'CAT05' UNION ALL
    SELECT 'CAT06' UNION ALL
    SELECT 'CAT07' UNION ALL
    SELECT 'CAT08' UNION ALL
    SELECT 'CAT09'
  ) seed
  WHERE EXISTS (
    SELECT 1
    FROM `contribution_categories` existing
    WHERE existing.`code` = seed.`code`
  )
    AND NOT EXISTS (
      SELECT 1
      FROM `contribution_categories` compatible
      WHERE compatible.`code` = seed.`code`
        AND compatible.`status` = 'ACTIVE'
    )
);
SET @batch5c_template_conflicts := (
  SELECT COUNT(*)
  FROM (SELECT 'WASTE_COLLECTION' AS `template_code`) seed
  WHERE EXISTS (
    SELECT 1
    FROM `contribution_rule_templates` existing
    WHERE existing.`template_code` = seed.`template_code`
  )
    AND NOT EXISTS (
      SELECT 1
      FROM `contribution_rule_templates` compatible
      WHERE compatible.`template_code` = seed.`template_code`
        AND compatible.`status` = 'ACTIVE'
        AND compatible.`unit_type` = 'PERSON'
        AND compatible.`amount` = 0
        AND compatible.`target_config_json` LIKE '%ALL_PEOPLE%'
    )
);
SET @batch5c_abort := IF(
  @batch5c_category_conflicts > 0
    OR @batch5c_template_conflicts > 0
    OR ((@batch5c_missing_categories + @batch5c_missing_templates) > 0 AND @batch5c_village_count <> 1),
  1,
  0
);
SET @batch5c_guard_sql := IF(
  @batch5c_abort = 1,
  'SIGNAL SQLSTATE ''45000'' SET MESSAGE_TEXT = ''Batch 5C Household Contributions catalog provisioning conflict or ambiguous village''',
  'SELECT 1'
);
PREPARE batch5c_guard_stmt FROM @batch5c_guard_sql;
EXECUTE batch5c_guard_stmt;
DEALLOCATE PREPARE batch5c_guard_stmt;

INSERT INTO `contribution_categories` (`village_id`, `code`, `name`, `contribution_type`, `unit_type`, `amount`, `unit`, `collection_cycle`, `status`)
SELECT v.`id`, seed.`code`, seed.`name`, seed.`name`, 'HOUSEHOLD', 0, 'VND/ho', 'YEARLY', 'ACTIVE'
FROM `villages` v
JOIN (SELECT MIN(`id`) AS `id` FROM `villages` HAVING COUNT(*) = 1) current_village
  ON current_village.`id` = v.`id`
JOIN (
  SELECT 'CAT01' AS `code`, 'Quỹ vệ sinh' AS `name` UNION ALL
  SELECT 'CAT02', 'Quỹ rác thải' UNION ALL
  SELECT 'CAT03', 'Quỹ an ninh' UNION ALL
  SELECT 'CAT04', 'Quỹ khuyến học' UNION ALL
  SELECT 'CAT05', 'Đóng góp làm đường' UNION ALL
  SELECT 'CAT06', 'Điện chiếu sáng' UNION ALL
  SELECT 'CAT07', 'Nghĩa trang' UNION ALL
  SELECT 'CAT08', 'Nhà văn hóa' UNION ALL
  SELECT 'CAT09', 'Đóng góp khác'
) seed
WHERE NOT EXISTS (
    SELECT 1
    FROM `contribution_categories` existing
    WHERE existing.`village_id` = v.`id`
      AND existing.`code` = seed.`code`
  );

INSERT INTO `contribution_rule_templates` (`village_id`, `template_code`, `category_name`, `contribution_name`, `unit_type`, `amount`, `unit`, `target_config_json`, `exemption_config_json`, `status`)
SELECT v.`id`, 'WASTE_COLLECTION', 'Quỹ rác thải', 'Quỹ rác thải', 'PERSON', 0, 'VNĐ/khẩu',
       '{"conditions":["ALL_PEOPLE"]}',
       '{"person_exemptions":[{"rule":"FIELD_EQUALS","scope":"person","field":"presence_status","value":"AWAY","label":"Người đi vắng"},{"rule":"AGE_GTE","value":80,"label":"Người từ 80 tuổi trở lên"},{"rule":"BOOLEAN_TRUE","scope":"person","field":"disabled_person","label":"Người khuyết tật"},{"rule":"MERITORIOUS","scope":"person","label":"Người thuộc đối tượng chính sách/người có công"},{"rule":"TEXT_ANY_CONTAINS","scope":"person","values":["bộ đội","bo doi","quân nhân","quan nhan","military","soldier"],"label":"Bộ đội đang phục vụ"}],"household_discounts":[{"rule":"BOOLEAN_TRUE","scope":"household","field":"poor_household","percent":50,"label":"Hộ nghèo"},{"rule":"BOOLEAN_TRUE","scope":"household","field":"near_poor_household","percent":50,"label":"Hộ cận nghèo"}]}',
       'ACTIVE'
FROM `villages` v
JOIN (SELECT MIN(`id`) AS `id` FROM `villages` HAVING COUNT(*) = 1) current_village
  ON current_village.`id` = v.`id`
WHERE NOT EXISTS (
    SELECT 1
    FROM `contribution_rule_templates` existing
    WHERE existing.`village_id` = v.`id`
      AND existing.`template_code` = 'WASTE_COLLECTION'
  );
