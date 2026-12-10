-- Livestock read-only schema contract repair.
-- Current production target: test only, DDL adds the missing facility village index and facility FK.

SET @missing_table := (
  SELECT COUNT(*)
  FROM INFORMATION_SCHEMA.TABLES
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME IN ('livestock_facilities', 'livestock')
) <> 2;

SET @sql := IF(@missing_table, 'SIGNAL SQLSTATE ''45000'' SET MESSAGE_TEXT = ''Livestock schema repair aborted: required table missing''', 'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @orphan_facility_rows := (
  SELECT COUNT(*)
  FROM livestock l
  LEFT JOIN livestock_facilities lf ON lf.id = l.facility_id
  WHERE l.facility_id IS NOT NULL
    AND lf.id IS NULL
);

SET @sql := IF(@orphan_facility_rows > 0, 'SIGNAL SQLSTATE ''45000'' SET MESSAGE_TEXT = ''Livestock schema repair aborted: orphan facility_id rows exist''', 'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @sql := IF(
  (SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'livestock_facilities' AND INDEX_NAME = 'idx_livestock_facility_village') > 0,
  'SELECT 1',
  'ALTER TABLE livestock_facilities ADD INDEX idx_livestock_facility_village (village_id)'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @sql := IF(
  (SELECT COUNT(*) FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'livestock' AND CONSTRAINT_NAME = 'fk_livestock_facility' AND COLUMN_NAME = 'facility_id' AND REFERENCED_TABLE_NAME = 'livestock_facilities' AND REFERENCED_COLUMN_NAME = 'id') > 0,
  'SELECT 1',
  'ALTER TABLE livestock ADD CONSTRAINT fk_livestock_facility FOREIGN KEY (facility_id) REFERENCES livestock_facilities(id) ON DELETE SET NULL'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
