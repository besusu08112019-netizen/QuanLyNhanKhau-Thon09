-- Association and local chapter membership. Identity always references citizens.
CREATE TABLE IF NOT EXISTS association_organizations (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  village_id BIGINT UNSIGNED NOT NULL,
  code VARCHAR(60) NOT NULL,
  name VARCHAR(180) NOT NULL,
  organization_type VARCHAR(60) NOT NULL DEFAULT 'ASSOCIATION',
  status VARCHAR(20) NOT NULL DEFAULT 'ACTIVE',
  sort_order INT NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_association_org_village_code (village_id, code),
  KEY idx_association_org_village_status (village_id, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS association_memberships (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  village_id BIGINT UNSIGNED NOT NULL,
  citizen_id BIGINT UNSIGNED NOT NULL,
  organization_id BIGINT UNSIGNED NOT NULL,
  membership_code VARCHAR(80) NULL,
  card_number VARCHAR(80) NULL,
  position_name VARCHAR(180) NULL,
  joined_date DATE NULL,
  status VARCHAR(30) NOT NULL DEFAULT 'ACTIVE',
  note TEXT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  deleted_at DATETIME NULL,
  created_by BIGINT UNSIGNED NULL,
  updated_by BIGINT UNSIGNED NULL,
  deleted_by BIGINT UNSIGNED NULL,
  UNIQUE KEY uq_association_membership (village_id, citizen_id, organization_id),
  UNIQUE KEY uq_association_membership_code (village_id, organization_id, membership_code),
  KEY idx_association_membership_citizen (village_id, citizen_id),
  KEY idx_association_membership_org_status (village_id, organization_id, status),
  CONSTRAINT fk_association_membership_citizen FOREIGN KEY (citizen_id) REFERENCES citizens(id) ON DELETE RESTRICT,
  CONSTRAINT fk_association_membership_org FOREIGN KEY (organization_id) REFERENCES association_organizations(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO association_organizations (village_id, code, name, organization_type, sort_order)
VALUES
  (1, 'FARMERS_UNION', 'Hội Nông dân', 'ASSOCIATION', 10),
  (1, 'WOMEN_UNION', 'Hội Liên hiệp Phụ nữ', 'ASSOCIATION', 20),
  (1, 'VETERANS_UNION', 'Hội Cựu chiến binh', 'ASSOCIATION', 30),
  (1, 'YOUTH_UNION', 'Đoàn Thanh niên', 'ASSOCIATION', 40);

INSERT IGNORE INTO permissions (role, module, action, allowed, updated_by)
SELECT role_name, 'associations', action_name, allowed, NULL
FROM (
  SELECT 'OFFICER' role_name, 'read' action_name, 1 allowed UNION ALL
  SELECT 'OFFICER', 'create', 1 UNION ALL
  SELECT 'OFFICER', 'update', 1 UNION ALL
  SELECT 'OFFICER', 'delete', 1 UNION ALL
  SELECT 'OFFICER', 'export', 1 UNION ALL
  SELECT 'VIEWER', 'read', 1
) seed;

INSERT IGNORE INTO association_organizations (village_id, code, name, organization_type, status, sort_order)
SELECT v.id, source.code, source.name, source.organization_type, source.status, source.sort_order
FROM villages v
JOIN association_organizations source ON source.village_id = 1 AND source.organization_type = 'ASSOCIATION'
WHERE v.status IN ('ACTIVE', 'READY') AND v.id <> 1;
