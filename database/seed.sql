-- Multi-tenant administrative management seed data
-- Import after database/schema.sql.


INSERT INTO `villages` (`code`, `name`, `unit_name`, `commune_name`, `domain`, `subdomain`, `status`) VALUES
('default', 'Ten thon', 'Ten don vi', 'Ten xa', NULL, NULL, 'ACTIVE')
ON DUPLICATE KEY UPDATE `name` = VALUES(`name`), `unit_name` = VALUES(`unit_name`), `commune_name` = VALUES(`commune_name`);


INSERT INTO `settings` (`village_id`, `setting_key`, `setting_value`) VALUES
((SELECT `id` FROM `villages` WHERE `code` = 'default' LIMIT 1), 'unitName', ''),
((SELECT `id` FROM `villages` WHERE `code` = 'default' LIMIT 1), 'hamletName', ''),
((SELECT `id` FROM `villages` WHERE `code` = 'default' LIMIT 1), 'communeName', ''),
((SELECT `id` FROM `villages` WHERE `code` = 'default' LIMIT 1), 'systemName', 'He thong Quan ly Hanh chinh'),
((SELECT `id` FROM `villages` WHERE `code` = 'default' LIMIT 1), 'address', ''),
((SELECT `id` FROM `villages` WHERE `code` = 'default' LIMIT 1), 'phone', ''),
((SELECT `id` FROM `villages` WHERE `code` = 'default' LIMIT 1), 'email', ''),
((SELECT `id` FROM `villages` WHERE `code` = 'default' LIMIT 1), 'website', ''),
((SELECT `id` FROM `villages` WHERE `code` = 'default' LIMIT 1), 'logoUrl', ''),
((SELECT `id` FROM `villages` WHERE `code` = 'default' LIMIT 1), 'backgroundUrl', ''),
((SELECT `id` FROM `villages` WHERE `code` = 'default' LIMIT 1), 'backgroundImages', ''),
((SELECT `id` FROM `villages` WHERE `code` = 'default' LIMIT 1), 'themeColor', '#0b6b3a'),
((SELECT `id` FROM `villages` WHERE `code` = 'default' LIMIT 1), 'backgroundColor', '#eef3f8'),
((SELECT `id` FROM `villages` WHERE `code` = 'default' LIMIT 1), 'backupSchedule', 'DAILY'),
((SELECT `id` FROM `villages` WHERE `code` = 'default' LIMIT 1), 'reportSigner', ''),
((SELECT `id` FROM `villages` WHERE `code` = 'default' LIMIT 1), 'reportTitlePrefix', 'Quan ly nhan khau'),
((SELECT `id` FROM `villages` WHERE `code` = 'default' LIMIT 1), 'supportEmail', ''),
((SELECT `id` FROM `villages` WHERE `code` = 'default' LIMIT 1), 'maintenanceMessage', '')
ON DUPLICATE KEY UPDATE `setting_value` = VALUES(`setting_value`);

INSERT INTO `permissions` (`role`, `module`, `action`, `allowed`) VALUES
('ADMIN','dashboard','read',1),('ADMIN','household','read',1),('ADMIN','household','create',1),('ADMIN','household','update',1),('ADMIN','household','delete',1),('ADMIN','citizen','read',1),('ADMIN','citizen','create',1),('ADMIN','citizen','update',1),('ADMIN','citizen','delete',1),('ADMIN','movement','read',1),('ADMIN','movement','create',1),('ADMIN','movement','update',1),('ADMIN','movement','delete',1),('ADMIN','report','read',1),('ADMIN','report','export',1),('ADMIN','pdf','read',1),('ADMIN','pdf','export',1),('ADMIN','import','read',1),('ADMIN','import','create',1),('ADMIN','backup','read',1),('ADMIN','backup','create',1),('ADMIN','backup','update',1),('ADMIN','user','read',1),('ADMIN','user','create',1),('ADMIN','user','update',1),('ADMIN','user','delete',1),('ADMIN','permission','read',1),('ADMIN','permission','update',1),('ADMIN','logs','read',1),('ADMIN','settings','read',1),('ADMIN','settings','update',1),
('OFFICER','dashboard','read',1),('OFFICER','household','read',1),('OFFICER','household','create',1),('OFFICER','household','update',1),('OFFICER','household','delete',1),('OFFICER','citizen','read',1),('OFFICER','citizen','create',1),('OFFICER','citizen','update',1),('OFFICER','citizen','delete',1),('OFFICER','movement','read',1),('OFFICER','movement','create',1),('OFFICER','movement','update',1),('OFFICER','report','read',1),('OFFICER','report','export',1),('OFFICER','pdf','read',1),('OFFICER','pdf','export',1),('OFFICER','import','read',1),('OFFICER','import','create',1),
('VIEWER','dashboard','read',1),('VIEWER','household','read',1),('VIEWER','citizen','read',1),('VIEWER','report','read',1)
ON DUPLICATE KEY UPDATE `allowed` = VALUES(`allowed`);

-- Community Organizations canonical capability catalog.
INSERT INTO `association_organizations` (`village_id`, `code`, `name`, `organization_type`, `sort_order`)
SELECT v.`id`, seed.`code`, seed.`name`, 'ASSOCIATION', seed.`sort_order`
FROM `villages` v
JOIN (
  SELECT 'FARMERS_UNION' AS `code`, 'Hội Nông dân' AS `name`, 10 AS `sort_order` UNION ALL
  SELECT 'WOMEN_UNION', 'Hội Liên hiệp Phụ nữ', 20 UNION ALL
  SELECT 'VETERANS_UNION', 'Hội Cựu chiến binh', 30 UNION ALL
  SELECT 'YOUTH_UNION', 'Đoàn Thanh niên', 40
) seed
WHERE v.`status` IN ('ACTIVE', 'READY')
  AND NOT EXISTS (
    SELECT 1
    FROM `association_organizations` existing
    WHERE existing.`village_id` = v.`id`
      AND existing.`code` = seed.`code`
  );

INSERT INTO `permissions` (`role`, `module`, `action`, `allowed`)
VALUES
('ADMIN','household_business','read',1),
('ADMIN','household_business','create',1),
('ADMIN','household_business','update',1),
('ADMIN','household_business','delete',1),
('OFFICER','household_business','read',1),
('OFFICER','household_business','create',1),
('OFFICER','household_business','update',1),
('VIEWER','household_business','read',1)
ON DUPLICATE KEY UPDATE `allowed` = VALUES(`allowed`);

-- Household Business canonical catalogs.
INSERT INTO `household_business_catalogs` (`catalog_type`, `value`, `label`, `sort_order`)
SELECT seed.`catalog_type`, seed.`value`, seed.`label`, seed.`sort_order`
FROM (
  SELECT 'economic_type' AS `catalog_type`, 'Sản xuất nông nghiệp' AS `value`, 'Sản xuất nông nghiệp' AS `label`, 1 AS `sort_order` UNION ALL
  SELECT 'economic_type', 'Trồng trọt', 'Trồng trọt', 2 UNION ALL
  SELECT 'economic_type', 'Chăn nuôi', 'Chăn nuôi', 3 UNION ALL
  SELECT 'economic_type', 'Nuôi trồng thủy sản', 'Nuôi trồng thủy sản', 4 UNION ALL
  SELECT 'economic_type', 'Lâm nghiệp', 'Lâm nghiệp', 5 UNION ALL
  SELECT 'economic_type', 'Tiểu thủ công nghiệp', 'Tiểu thủ công nghiệp', 6 UNION ALL
  SELECT 'economic_type', 'Thương mại', 'Thương mại', 7 UNION ALL
  SELECT 'economic_type', 'Dịch vụ', 'Dịch vụ', 8 UNION ALL
  SELECT 'economic_type', 'Xây dựng', 'Xây dựng', 9 UNION ALL
  SELECT 'economic_type', 'Vận tải', 'Vận tải', 10 UNION ALL
  SELECT 'economic_type', 'Chế biến thực phẩm', 'Chế biến thực phẩm', 11 UNION ALL
  SELECT 'economic_type', 'Kinh doanh online', 'Kinh doanh online', 12 UNION ALL
  SELECT 'economic_type', 'Khác', 'Khác', 13 UNION ALL
  SELECT 'main_product', 'Lúa', 'Lúa', 1 UNION ALL
  SELECT 'main_product', 'Rau', 'Rau', 2 UNION ALL
  SELECT 'main_product', 'Hoa', 'Hoa', 3 UNION ALL
  SELECT 'main_product', 'Cây ăn quả', 'Cây ăn quả', 4 UNION ALL
  SELECT 'main_product', 'Gia súc', 'Gia súc', 5 UNION ALL
  SELECT 'main_product', 'Gia cầm', 'Gia cầm', 6 UNION ALL
  SELECT 'main_product', 'Thủy sản', 'Thủy sản', 7 UNION ALL
  SELECT 'main_product', 'Gỗ', 'Gỗ', 8 UNION ALL
  SELECT 'main_product', 'May mặc', 'May mặc', 9 UNION ALL
  SELECT 'main_product', 'Tạp hóa', 'Tạp hóa', 10 UNION ALL
  SELECT 'main_product', 'Nhà hàng', 'Nhà hàng', 11 UNION ALL
  SELECT 'main_product', 'Dịch vụ', 'Dịch vụ', 12 UNION ALL
  SELECT 'main_product', 'Khác', 'Khác', 13 UNION ALL
  SELECT 'business_scale', 'Hộ cá thể', 'Hộ cá thể', 1 UNION ALL
  SELECT 'business_scale', 'Tổ hợp tác', 'Tổ hợp tác', 2 UNION ALL
  SELECT 'business_scale', 'Hợp tác xã', 'Hợp tác xã', 3 UNION ALL
  SELECT 'business_scale', 'Doanh nghiệp tư nhân', 'Doanh nghiệp tư nhân', 4 UNION ALL
  SELECT 'business_scale', 'Công ty TNHH', 'Công ty TNHH', 5 UNION ALL
  SELECT 'business_scale', 'Công ty cổ phần', 'Công ty cổ phần', 6 UNION ALL
  SELECT 'business_scale', 'Khác', 'Khác', 7 UNION ALL
  SELECT 'image_category', 'Mặt tiền', 'Mặt tiền', 1 UNION ALL
  SELECT 'image_category', 'Khu sản xuất', 'Khu sản xuất', 2 UNION ALL
  SELECT 'image_category', 'Nhà xưởng', 'Nhà xưởng', 3 UNION ALL
  SELECT 'image_category', 'Máy móc', 'Máy móc', 4 UNION ALL
  SELECT 'image_category', 'Kho hàng', 'Kho hàng', 5 UNION ALL
  SELECT 'image_category', 'Biển hiệu', 'Biển hiệu', 6 UNION ALL
  SELECT 'image_category', 'Khác', 'Khác', 7 UNION ALL
  SELECT 'document_category', 'Giấy phép kinh doanh', 'Giấy phép kinh doanh', 1 UNION ALL
  SELECT 'document_category', 'Mã số thuế', 'Mã số thuế', 2 UNION ALL
  SELECT 'document_category', 'Giấy chứng nhận ATTP', 'Giấy chứng nhận ATTP', 3 UNION ALL
  SELECT 'document_category', 'Chứng nhận OCOP', 'Chứng nhận OCOP', 4 UNION ALL
  SELECT 'document_category', 'VietGAP', 'VietGAP', 5 UNION ALL
  SELECT 'document_category', 'GlobalGAP', 'GlobalGAP', 6 UNION ALL
  SELECT 'document_category', 'Hồ sơ khác', 'Hồ sơ khác', 7 UNION ALL
  SELECT 'ocop_star', '3 sao', '3 sao', 1 UNION ALL
  SELECT 'ocop_star', '4 sao', '4 sao', 2 UNION ALL
  SELECT 'ocop_star', '5 sao', '5 sao', 3
) seed
WHERE NOT EXISTS (
    SELECT 1 FROM `household_business_catalogs` existing
    WHERE existing.`catalog_type` = seed.`catalog_type`
      AND existing.`value` = seed.`value`
  );

INSERT INTO `permissions` (`role`, `module`, `action`, `allowed`)
VALUES
('ADMIN','agricultural_land','read',1),
('ADMIN','agricultural_land','create',1),
('ADMIN','agricultural_land','update',1),
('ADMIN','agricultural_land','delete',1),
('ADMIN','agricultural_land','export',1),
('ADMIN','agricultural_land','print',1),
('OFFICER','agricultural_land','read',1),
('VIEWER','agricultural_land','read',1)
ON DUPLICATE KEY UPDATE `allowed` = VALUES(`allowed`);

-- Agricultural Land canonical usage types.
INSERT INTO `land_usage_types` (`village_id`, `code`, `name`, `display_order`, `is_active`)
SELECT v.`id`, seed.`code`, seed.`name`, seed.`display_order`, 1
FROM `villages` v
JOIN (SELECT MIN(`id`) AS `id` FROM `villages` HAVING COUNT(*) = 1) current_village
  ON current_village.`id` = v.`id`
JOIN (
  SELECT 'LUA' AS `code`, 'Lúa' AS `name`, 10 AS `display_order` UNION ALL
  SELECT 'NGO', 'Ngô', 20 UNION ALL
  SELECT 'LAC', 'Lạc', 30 UNION ALL
  SELECT 'RAU_MAU', 'Rau màu', 40 UNION ALL
  SELECT 'HOA_MAU', 'Hoa màu', 50 UNION ALL
  SELECT 'CAY_AN_QUA', 'Cây ăn quả', 60 UNION ALL
  SELECT 'CAY_LAU_NAM', 'Cây lâu năm', 70 UNION ALL
  SELECT 'THUY_SAN', 'Nuôi trồng thủy sản', 80 UNION ALL
  SELECT 'KHAC', 'Khác', 90
) seed
WHERE NOT EXISTS (
    SELECT 1 FROM `land_usage_types` existing
    WHERE existing.`village_id` = v.`id`
      AND existing.`code` = seed.`code`
  );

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



-- Defense Security canonical defaults.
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

-- Public Assets canonical catalogs.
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
WHERE NOT EXISTS (
    SELECT 1 FROM `public_asset_types` existing
    WHERE existing.`name` = seed.`name`
  );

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
WHERE NOT EXISTS (
    SELECT 1 FROM `public_asset_inventory_groups` existing
    WHERE existing.`name` = seed.`name`
  );

-- Batch 1 Finance + Work Calendar/Work Task canonical catalogs for fresh provisioning.
-- Insert-only provisioning; no permission rows and no business rows.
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

-- Batch 5B Complaints + Village Documents canonical catalogs for fresh provisioning.
-- Insert-only provisioning; no business rows, no duplicate legacy rows, and no catalog updates.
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

-- Batch 5C Household Contributions canonical catalogs for fresh provisioning.
-- Insert-only provisioning; no campaigns, payments, receipts, or business rows.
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
    SELECT 1 FROM `contribution_categories` existing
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
    SELECT 1 FROM `contribution_rule_templates` existing
    WHERE existing.`village_id` = v.`id`
      AND existing.`template_code` = 'WASTE_COLLECTION'
  );
