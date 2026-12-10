-- Finance + Work Calendar/Work Task explicit catalog readiness.
-- Idempotent and data-preserving:
-- - inserts only missing canonical catalog keys
-- - fails on business-semantic catalog conflicts
-- - preserves duplicate/custom rows and presentation metadata variants

SET @batch1_finance_fund_compatible := (
  SELECT COUNT(*) FROM `finance_funds`
  WHERE `fund_code` = 'GENERAL' AND `status` = 'ACTIVE'
);
SET @batch1_finance_fund_conflict := (
  SELECT COUNT(*) FROM `finance_funds`
  WHERE `fund_code` = 'GENERAL' AND `status` <> 'ACTIVE'
);
SET @batch1_finance_category_compatible := (
  SELECT COUNT(*) FROM (
    SELECT 'CONTRIBUTION' AS `code`, 'INCOME' AS `transaction_type` UNION ALL
    SELECT 'SUPPORT', 'INCOME' UNION ALL
    SELECT 'OTHER_INCOME', 'INCOME' UNION ALL
    SELECT 'COMMUNITY_ACTIVITY', 'EXPENSE' UNION ALL
    SELECT 'PUBLIC_ASSET_MAINTENANCE', 'EXPENSE' UNION ALL
    SELECT 'ENVIRONMENT', 'EXPENSE' UNION ALL
    SELECT 'OTHER_EXPENSE', 'EXPENSE'
  ) seed
  WHERE EXISTS (
    SELECT 1 FROM `finance_categories` existing
    WHERE existing.`code` = seed.`code`
      AND existing.`transaction_type` = seed.`transaction_type`
      AND existing.`is_active` = 1
  )
);
SET @batch1_finance_category_conflict := (
  SELECT COUNT(*) FROM (
    SELECT seed.`code`
    FROM (
      SELECT 'CONTRIBUTION' AS `code`, 'INCOME' AS `transaction_type` UNION ALL
      SELECT 'SUPPORT', 'INCOME' UNION ALL
      SELECT 'OTHER_INCOME', 'INCOME' UNION ALL
      SELECT 'COMMUNITY_ACTIVITY', 'EXPENSE' UNION ALL
      SELECT 'PUBLIC_ASSET_MAINTENANCE', 'EXPENSE' UNION ALL
      SELECT 'ENVIRONMENT', 'EXPENSE' UNION ALL
      SELECT 'OTHER_EXPENSE', 'EXPENSE'
    ) seed
    JOIN `finance_categories` existing ON existing.`code` = seed.`code`
    GROUP BY seed.`code`, seed.`transaction_type`
    HAVING SUM(existing.`transaction_type` = seed.`transaction_type` AND existing.`is_active` = 1) = 0
  ) conflicts
);
SET @batch1_calendar_category_compatible := (
  SELECT COUNT(*) FROM (
    SELECT 'meeting' AS `code` UNION ALL
    SELECT 'conference' UNION ALL
    SELECT 'duty' UNION ALL
    SELECT 'vaccination' UNION ALL
    SELECT 'gift_distribution' UNION ALL
    SELECT 'party_meeting' UNION ALL
    SELECT 'union_activity' UNION ALL
    SELECT 'other'
  ) seed
  WHERE EXISTS (
    SELECT 1 FROM `calendar_event_categories` existing
    WHERE existing.`code` = seed.`code` AND existing.`is_active` = 1
  )
);
SET @batch1_calendar_category_conflict := (
  SELECT COUNT(*) FROM (
    SELECT seed.`code`
    FROM (
      SELECT 'meeting' AS `code` UNION ALL
      SELECT 'conference' UNION ALL
      SELECT 'duty' UNION ALL
      SELECT 'vaccination' UNION ALL
      SELECT 'gift_distribution' UNION ALL
      SELECT 'party_meeting' UNION ALL
      SELECT 'union_activity' UNION ALL
      SELECT 'other'
    ) seed
    JOIN `calendar_event_categories` existing ON existing.`code` = seed.`code`
    GROUP BY seed.`code`
    HAVING SUM(existing.`is_active` = 1) = 0
  ) conflicts
);
SET @batch1_work_task_category_compatible := (
  SELECT COUNT(*) FROM (
    SELECT 'fund_collection' AS `code` UNION ALL
    SELECT 'household_check' UNION ALL
    SELECT 'gift_distribution' UNION ALL
    SELECT 'environment_cleanup' UNION ALL
    SELECT 'patrol' UNION ALL
    SELECT 'public_asset_check' UNION ALL
    SELECT 'production_check' UNION ALL
    SELECT 'other'
  ) seed
  WHERE EXISTS (
    SELECT 1 FROM `work_task_categories` existing
    WHERE existing.`code` = seed.`code` AND existing.`is_active` = 1
  )
);
SET @batch1_work_task_priority_compatible := (
  SELECT COUNT(*) FROM (
    SELECT 'URGENT' AS `code` UNION ALL
    SELECT 'HIGH' UNION ALL
    SELECT 'NORMAL' UNION ALL
    SELECT 'LOW'
  ) seed
  WHERE EXISTS (
    SELECT 1 FROM `work_task_priorities` existing
    WHERE existing.`code` = seed.`code` AND existing.`is_active` = 1
  )
);
SET @batch1_work_task_status_compatible := (
  SELECT COUNT(*) FROM (
    SELECT 'NEW' AS `code`, 0 AS `progress_percent`, 0 AS `is_terminal` UNION ALL
    SELECT 'ASSIGNED', 10, 0 UNION ALL
    SELECT 'IN_PROGRESS', 50, 0 UNION ALL
    SELECT 'WAITING', 50, 0 UNION ALL
    SELECT 'DONE', 100, 1 UNION ALL
    SELECT 'CANCELLED', 0, 1
  ) seed
  WHERE EXISTS (
    SELECT 1 FROM `work_task_statuses` existing
    WHERE existing.`code` = seed.`code`
      AND existing.`progress_percent` = seed.`progress_percent`
      AND existing.`is_terminal` = seed.`is_terminal`
      AND existing.`is_active` = 1
  )
);
SET @batch1_work_task_conflict := (
  (SELECT COUNT(*) FROM (
    SELECT seed.`code` FROM (
      SELECT 'fund_collection' AS `code` UNION ALL
      SELECT 'household_check' UNION ALL
      SELECT 'gift_distribution' UNION ALL
      SELECT 'environment_cleanup' UNION ALL
      SELECT 'patrol' UNION ALL
      SELECT 'public_asset_check' UNION ALL
      SELECT 'production_check' UNION ALL
      SELECT 'other'
    ) seed JOIN `work_task_categories` existing ON existing.`code` = seed.`code`
      GROUP BY seed.`code` HAVING SUM(existing.`is_active` = 1) = 0
  ) conflicts)
  +
  (SELECT COUNT(*) FROM (
    SELECT seed.`code` FROM (
      SELECT 'URGENT' AS `code` UNION ALL
      SELECT 'HIGH' UNION ALL
      SELECT 'NORMAL' UNION ALL
      SELECT 'LOW'
    ) seed JOIN `work_task_priorities` existing ON existing.`code` = seed.`code`
      GROUP BY seed.`code` HAVING SUM(existing.`is_active` = 1) = 0
  ) conflicts)
  +
  (SELECT COUNT(*) FROM (
    SELECT seed.`code` FROM (
      SELECT 'NEW' AS `code`, 0 AS `progress_percent`, 0 AS `is_terminal` UNION ALL
      SELECT 'ASSIGNED', 10, 0 UNION ALL
      SELECT 'IN_PROGRESS', 50, 0 UNION ALL
      SELECT 'WAITING', 50, 0 UNION ALL
      SELECT 'DONE', 100, 1 UNION ALL
      SELECT 'CANCELLED', 0, 1
    ) seed JOIN `work_task_statuses` existing ON existing.`code` = seed.`code`
      GROUP BY seed.`code`, seed.`progress_percent`, seed.`is_terminal`
      HAVING SUM(existing.`progress_percent` = seed.`progress_percent` AND existing.`is_terminal` = seed.`is_terminal` AND existing.`is_active` = 1) = 0
  ) conflicts)
);

SET @batch1_missing_catalog_count := (
  IF(@batch1_finance_fund_compatible > 0, 0, 1)
  + (7 - @batch1_finance_category_compatible)
  + (8 - @batch1_calendar_category_compatible)
  + (8 - @batch1_work_task_category_compatible)
  + (4 - @batch1_work_task_priority_compatible)
  + (6 - @batch1_work_task_status_compatible)
);
SET @batch1_catalog_conflict_count := @batch1_finance_fund_conflict + @batch1_finance_category_conflict + @batch1_calendar_category_conflict + @batch1_work_task_conflict;
SET @batch1_village_count := (SELECT COUNT(*) FROM `villages`);

SET @batch1_sql := IF(@batch1_catalog_conflict_count > 0, 'SELECT * FROM `__batch1_catalog_conflict_detected__`', 'DO 0');
PREPARE batch1_stmt FROM @batch1_sql;
EXECUTE batch1_stmt;
DEALLOCATE PREPARE batch1_stmt;

SET @batch1_sql := IF(@batch1_missing_catalog_count > 0 AND @batch1_village_count <> 1, 'SELECT * FROM `__batch1_requires_exactly_one_village_for_catalog_insert__`', 'DO 0');
PREPARE batch1_stmt FROM @batch1_sql;
EXECUTE batch1_stmt;
DEALLOCATE PREPARE batch1_stmt;

INSERT INTO `finance_funds` (`village_id`, `fund_code`, `name`, `opening_balance`, `status`)
SELECT v.`id`, 'GENERAL', 'Quỹ chung', 0, 'ACTIVE'
FROM `villages` v
JOIN (SELECT MIN(`id`) AS `id` FROM `villages` HAVING COUNT(*) = 1) current_village
  ON current_village.`id` = v.`id`
WHERE NOT EXISTS (SELECT 1 FROM `finance_funds` existing WHERE existing.`fund_code` = 'GENERAL');

INSERT INTO `finance_categories` (`village_id`, `code`, `name`, `transaction_type`, `sort_order`, `is_active`)
SELECT v.`id`, seed.`code`, seed.`name`, seed.`transaction_type`, seed.`sort_order`, 1
FROM `villages` v
JOIN (SELECT MIN(`id`) AS `id` FROM `villages` HAVING COUNT(*) = 1) current_village
  ON current_village.`id` = v.`id`
JOIN (
  SELECT 'CONTRIBUTION' AS `code`, 'Thu dong gop' AS `name`, 'INCOME' AS `transaction_type`, 10 AS `sort_order` UNION ALL
  SELECT 'SUPPORT', 'Thu ho tro', 'INCOME', 20 UNION ALL
  SELECT 'OTHER_INCOME', 'Thu khac', 'INCOME', 90 UNION ALL
  SELECT 'COMMUNITY_ACTIVITY', 'Chi hoat dong cong dong', 'EXPENSE', 10 UNION ALL
  SELECT 'PUBLIC_ASSET_MAINTENANCE', 'Chi bao tri cong trinh tai san', 'EXPENSE', 20 UNION ALL
  SELECT 'ENVIRONMENT', 'Chi ve sinh moi truong', 'EXPENSE', 30 UNION ALL
  SELECT 'OTHER_EXPENSE', 'Chi khac', 'EXPENSE', 90
) seed
WHERE NOT EXISTS (
    SELECT 1 FROM `finance_categories` existing
    WHERE existing.`code` = seed.`code`
  );

INSERT INTO `calendar_event_categories` (`village_id`, `code`, `name`, `color`, `sort_order`, `is_active`)
SELECT v.`id`, seed.`code`, seed.`name`, seed.`color`, seed.`sort_order`, 1
FROM `villages` v
JOIN (SELECT MIN(`id`) AS `id` FROM `villages` HAVING COUNT(*) = 1) current_village
  ON current_village.`id` = v.`id`
JOIN (
  SELECT 'meeting' AS `code`, 'Họp' AS `name`, '#0d6efd' AS `color`, 10 AS `sort_order` UNION ALL
  SELECT 'conference', 'Hội nghị', '#6610f2', 20 UNION ALL
  SELECT 'duty', 'Trực', '#198754', 30 UNION ALL
  SELECT 'vaccination', 'Tiêm chủng', '#20c997', 40 UNION ALL
  SELECT 'gift_distribution', 'Phát quà', '#fd7e14', 50 UNION ALL
  SELECT 'party_meeting', 'Sinh hoạt Chi bộ', '#dc3545', 60 UNION ALL
  SELECT 'union_activity', 'Sinh hoạt đoàn thể', '#6f42c1', 70 UNION ALL
  SELECT 'other', 'Khác', '#6c757d', 80
) seed
WHERE NOT EXISTS (
    SELECT 1 FROM `calendar_event_categories` existing
    WHERE existing.`code` = seed.`code`
  );

INSERT INTO `work_task_categories` (`village_id`, `code`, `name`, `sort_order`, `is_active`)
SELECT v.`id`, seed.`code`, seed.`name`, seed.`sort_order`, 1
FROM `villages` v
JOIN (SELECT MIN(`id`) AS `id` FROM `villages` HAVING COUNT(*) = 1) current_village
  ON current_village.`id` = v.`id`
JOIN (
  SELECT 'fund_collection' AS `code`, 'Thu quỹ' AS `name`, 10 AS `sort_order` UNION ALL
  SELECT 'household_check', 'Kiểm tra hộ', 20 UNION ALL
  SELECT 'gift_distribution', 'Phát quà', 30 UNION ALL
  SELECT 'environment_cleanup', 'Vệ sinh môi trường', 40 UNION ALL
  SELECT 'patrol', 'Tuần tra', 50 UNION ALL
  SELECT 'public_asset_check', 'Kiểm tra công trình', 60 UNION ALL
  SELECT 'production_check', 'Kiểm tra sản xuất', 70 UNION ALL
  SELECT 'other', 'Khác', 80
) seed
WHERE NOT EXISTS (
    SELECT 1 FROM `work_task_categories` existing
    WHERE existing.`code` = seed.`code`
  );

INSERT INTO `work_task_priorities` (`village_id`, `code`, `name`, `sort_order`, `is_active`)
SELECT v.`id`, seed.`code`, seed.`name`, seed.`sort_order`, 1
FROM `villages` v
JOIN (SELECT MIN(`id`) AS `id` FROM `villages` HAVING COUNT(*) = 1) current_village
  ON current_village.`id` = v.`id`
JOIN (
  SELECT 'URGENT' AS `code`, 'Khẩn cấp' AS `name`, 10 AS `sort_order` UNION ALL
  SELECT 'HIGH', 'Cao', 20 UNION ALL
  SELECT 'NORMAL', 'Bình thường', 30 UNION ALL
  SELECT 'LOW', 'Thấp', 40
) seed
WHERE NOT EXISTS (
    SELECT 1 FROM `work_task_priorities` existing
    WHERE existing.`code` = seed.`code`
  );

INSERT INTO `work_task_statuses` (`village_id`, `code`, `name`, `progress_percent`, `is_terminal`, `sort_order`, `is_active`)
SELECT v.`id`, seed.`code`, seed.`name`, seed.`progress_percent`, seed.`is_terminal`, seed.`sort_order`, 1
FROM `villages` v
JOIN (SELECT MIN(`id`) AS `id` FROM `villages` HAVING COUNT(*) = 1) current_village
  ON current_village.`id` = v.`id`
JOIN (
  SELECT 'NEW' AS `code`, 'Mới tạo' AS `name`, 0 AS `progress_percent`, 0 AS `is_terminal`, 10 AS `sort_order` UNION ALL
  SELECT 'ASSIGNED', 'Đã giao', 10, 0, 20 UNION ALL
  SELECT 'IN_PROGRESS', 'Đang thực hiện', 50, 0, 30 UNION ALL
  SELECT 'WAITING', 'Tạm dừng/chờ xử lý', 50, 0, 40 UNION ALL
  SELECT 'DONE', 'Đã hoàn thành', 100, 1, 50 UNION ALL
  SELECT 'CANCELLED', 'Đã hủy', 0, 1, 60
) seed
WHERE NOT EXISTS (
    SELECT 1 FROM `work_task_statuses` existing
    WHERE existing.`code` = seed.`code`
  );
