-- Batch 3B GIS read-only schema contract.
-- Schema-only, additive/idempotent repair for household GIS provisioning gaps.
-- No business DML, no geometry rewrite, no village_id backfill.

ALTER TABLE households
  ADD COLUMN IF NOT EXISTS google_map_url VARCHAR(255) NULL AFTER location_source;

ALTER TABLE households
  ADD COLUMN IF NOT EXISTS location_note TEXT NULL AFTER google_map_url;

SET @gis_need_location_source := (
  SELECT COUNT(1)
  FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'households'
    AND COLUMN_NAME = 'location_source'
    AND (
      LOWER(COLUMN_TYPE) <> 'enum(''manual'',''gps'')'
      OR IS_NULLABLE <> 'YES'
      OR COLUMN_DEFAULT IS NOT NULL
    )
);
SET @gis_sql := IF(
  @gis_need_location_source > 0,
  'ALTER TABLE households MODIFY COLUMN location_source ENUM(''MANUAL'',''GPS'') NULL DEFAULT NULL',
  'DO 0'
);
PREPARE gis_stmt FROM @gis_sql;
EXECUTE gis_stmt;
DEALLOCATE PREPARE gis_stmt;

SET @gis_need_location_updated_by := (
  SELECT COUNT(1)
  FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'households'
    AND COLUMN_NAME = 'location_updated_by'
    AND (
      LOWER(COLUMN_TYPE) <> 'bigint(20)'
      OR IS_NULLABLE <> 'YES'
    )
);
SET @gis_sql := IF(
  @gis_need_location_updated_by > 0,
  'ALTER TABLE households MODIFY COLUMN location_updated_by BIGINT NULL',
  'DO 0'
);
PREPARE gis_stmt FROM @gis_sql;
EXECUTE gis_stmt;
DEALLOCATE PREPARE gis_stmt;
