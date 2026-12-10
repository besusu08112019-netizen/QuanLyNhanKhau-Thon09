-- Explicit Household Business catalog provisioning.
-- Idempotent, additive and data-preserving:
-- - inserts only missing canonical (catalog_type, value) keys
-- - fails on canonical-key metadata conflicts
-- - preserves non-conflicting extra/custom catalog rows
-- - performs no schema DDL, business DML, catalog UPDATE, DELETE, REPLACE, or tenant-scoped writes

INSERT INTO `household_business_catalogs` (`catalog_type`, `value`, `label`, `sort_order`, `status`)
SELECT existing.`catalog_type`, existing.`value`, seed.`label`, seed.`sort_order`, 'ACTIVE'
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
JOIN `household_business_catalogs` existing
  ON existing.`catalog_type` = seed.`catalog_type`
 AND existing.`value` = seed.`value`
WHERE existing.`label` <> seed.`label`
   OR existing.`sort_order` <> seed.`sort_order`
   OR existing.`status` <> 'ACTIVE';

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
    SELECT 1
    FROM `household_business_catalogs` existing
    WHERE existing.`catalog_type` = seed.`catalog_type`
      AND existing.`value` = seed.`value`
);
