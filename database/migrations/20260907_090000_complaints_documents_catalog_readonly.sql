-- Batch 5B Complaints + Village Documents catalog provisioning.
-- Catalog INSERT only. No DDL, no UPDATE, no DELETE, no dedupe, no business data.
-- Missing-catalog inserts are limited to a single-village tenant database; multi-village
-- missing state must be resolved by an explicit later gate instead of guessed here.

INSERT INTO `complaint_categories` (`village_id`, `code`, `name`, `sort_order`, `is_active`)
SELECT v.`id`, seed.`code`, seed.`name`, seed.`sort_order`, 1
FROM `villages` v
JOIN (SELECT MIN(`id`) AS `id` FROM `villages` HAVING COUNT(*) = 1) current_village
  ON current_village.`id` = v.`id`
JOIN (
  SELECT 'security' AS `code`, 'An ninh trật tự' AS `name`, 10 AS `sort_order` UNION ALL
  SELECT 'environment', 'Vệ sinh môi trường', 20 UNION ALL
  SELECT 'electricity', 'Điện', 30 UNION ALL
  SELECT 'water', 'Nước', 40 UNION ALL
  SELECT 'traffic', 'Giao thông', 50 UNION ALL
  SELECT 'land', 'Đất đai', 60 UNION ALL
  SELECT 'construction', 'Xây dựng', 70 UNION ALL
  SELECT 'noise', 'Tiếng ồn', 80 UNION ALL
  SELECT 'pets', 'Vật nuôi', 90 UNION ALL
  SELECT 'policy', 'Chính sách', 100 UNION ALL
  SELECT 'poor_household', 'Hộ nghèo', 110 UNION ALL
  SELECT 'other', 'Khác', 120
) seed
WHERE NOT EXISTS (
    SELECT 1 FROM `complaint_categories` existing
    WHERE existing.`village_id` = v.`id`
      AND existing.`code` = seed.`code`
  );

INSERT INTO `complaint_priorities` (`village_id`, `code`, `name`, `sort_order`, `is_active`)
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
    SELECT 1 FROM `complaint_priorities` existing
    WHERE existing.`village_id` = v.`id`
      AND existing.`code` = seed.`code`
  );

INSERT INTO `complaint_statuses` (`village_id`, `code`, `name`, `marker_color`, `is_terminal`, `sort_order`, `is_active`)
SELECT v.`id`, seed.`code`, seed.`name`, seed.`marker_color`, seed.`is_terminal`, seed.`sort_order`, 1
FROM `villages` v
JOIN (SELECT MIN(`id`) AS `id` FROM `villages` HAVING COUNT(*) = 1) current_village
  ON current_village.`id` = v.`id`
JOIN (
  SELECT 'NEW' AS `code`, 'Mới tiếp nhận' AS `name`, 'red' AS `marker_color`, 0 AS `is_terminal`, 10 AS `sort_order` UNION ALL
  SELECT 'VERIFYING', 'Đang xác minh', 'yellow', 0, 20 UNION ALL
  SELECT 'PROCESSING', 'Đang xử lý', 'yellow', 0, 30 UNION ALL
  SELECT 'DONE', 'Đã hoàn thành', 'green', 1, 40 UNION ALL
  SELECT 'ESCALATED', 'Đã chuyển cấp trên', 'yellow', 1, 50 UNION ALL
  SELECT 'REJECTED', 'Không đủ điều kiện xử lý', 'red', 1, 60
) seed
WHERE NOT EXISTS (
    SELECT 1 FROM `complaint_statuses` existing
    WHERE existing.`village_id` = v.`id`
      AND existing.`code` = seed.`code`
  );

INSERT INTO `document_categories` (`village_id`, `code`, `name`, `sort_order`, `is_active`)
SELECT v.`id`, seed.`code`, seed.`name`, seed.`sort_order`, 1
FROM `villages` v
JOIN (SELECT MIN(`id`) AS `id` FROM `villages` HAVING COUNT(*) = 1) current_village
  ON current_village.`id` = v.`id`
JOIN (
  SELECT 'notice' AS `code`, 'Thông báo' AS `name`, 10 AS `sort_order` UNION ALL
  SELECT 'decision', 'Quyết định', 20 UNION ALL
  SELECT 'official_dispatch', 'Công văn', 30 UNION ALL
  SELECT 'plan', 'Kế hoạch', 40 UNION ALL
  SELECT 'report', 'Báo cáo', 50 UNION ALL
  SELECT 'minutes', 'Biên bản', 60 UNION ALL
  SELECT 'other', 'Khác', 70
) seed
WHERE NOT EXISTS (
    SELECT 1 FROM `document_categories` existing
    WHERE existing.`village_id` = v.`id`
      AND existing.`code` = seed.`code`
  );
