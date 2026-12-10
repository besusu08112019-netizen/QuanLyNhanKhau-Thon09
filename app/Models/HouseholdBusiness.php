<?php

namespace App\Models;

use App\Core\BaseModel;
use RuntimeException;

final class HouseholdBusiness extends BaseModel
{
    public const TYPE_LABELS = [
        'RESIDENT' => 'Hộ dân',
        'PRODUCTION' => 'Hộ sản xuất',
        'BUSINESS' => 'Hộ kinh doanh',
        'BOTH' => 'Hộ sản xuất và kinh doanh',
    ];

    private const CATALOGS = [
        'economic_type' => ['Sản xuất nông nghiệp','Trồng trọt','Chăn nuôi','Nuôi trồng thủy sản','Lâm nghiệp','Tiểu thủ công nghiệp','Thương mại','Dịch vụ','Xây dựng','Vận tải','Chế biến thực phẩm','Kinh doanh online','Khác'],
        'main_product' => ['Lúa','Rau','Hoa','Cây ăn quả','Gia súc','Gia cầm','Thủy sản','Gỗ','May mặc','Tạp hóa','Nhà hàng','Dịch vụ','Khác'],
        'business_scale' => ['Hộ cá thể','Tổ hợp tác','Hợp tác xã','Doanh nghiệp tư nhân','Công ty TNHH','Công ty cổ phần','Khác'],
        'image_category' => ['Mặt tiền','Khu sản xuất','Nhà xưởng','Máy móc','Kho hàng','Biển hiệu','Khác'],
        'document_category' => ['Giấy phép kinh doanh','Mã số thuế','Giấy chứng nhận ATTP','Chứng nhận OCOP','VietGAP','GlobalGAP','Hồ sơ khác'],
        'ocop_star' => ['3 sao','4 sao','5 sao'],
    ];

    public function ensureSchema(): void
    {
        $this->assertSchemaReady();
    }

    private function assertSchemaReady(): void
    {
        $requiredColumns = $this->requiredColumns();
        foreach (array_keys($requiredColumns) as $table) {
            if (!$this->tableExists($table)) {
                throw new RuntimeException('Household Business schema is not provisioned: missing table ' . $table);
            }
        }

        foreach ($requiredColumns as $table => $columns) {
            $missing = array_values(array_filter($columns, fn(string $column): bool => !$this->columnExists($table, $column)));
            if ($missing !== []) {
                throw new RuntimeException('Household Business schema is not provisioned: missing columns ' . $table . '.' . implode(', ' . $table . '.', $missing));
            }
        }

        $contractDrift = $this->columnContractDrift();
        if ($contractDrift !== []) {
            throw new RuntimeException('Household Business schema is not provisioned: column contract drift ' . implode('; ', $contractDrift));
        }

        foreach ($this->requiredIndexes() as $table => $indexes) {
            $missing = array_values(array_filter($indexes, fn(string $index): bool => !$this->indexExists($table, $index)));
            if ($missing !== []) {
                throw new RuntimeException('Household Business schema is not provisioned: missing indexes ' . $table . '.' . implode(', ' . $table . '.', $missing));
            }
        }

        if (!$this->foreignKeyExists('household_business', 'fk_household_business_household', 'household_id', 'households', 'id')) {
            throw new RuntimeException('Household Business schema is not provisioned: missing foreign key fk_household_business_household');
        }
        if (!$this->foreignKeyExists('household_business_files', 'fk_hb_files_business', 'household_business_id', 'household_business', 'id')) {
            throw new RuntimeException('Household Business schema is not provisioned: missing foreign key fk_hb_files_business');
        }

        $catalogDrift = $this->catalogReadinessDrift();
        if ($catalogDrift !== []) {
            throw new RuntimeException('Household Business catalogs are not provisioned: ' . implode('; ', $catalogDrift));
        }
    }

    public function catalogs(): array
    {
        $this->ensureSchema();
        $rows = $this->fetchAll('SELECT hbc.catalog_type, hbc.value, hbc.label FROM household_business_catalogs hbc WHERE hbc.status="ACTIVE" ORDER BY hbc.catalog_type, hbc.sort_order, hbc.label');
        $out = [];
        foreach (array_keys(self::CATALOGS) as $type) $out[$type] = [];
        foreach ($rows as $row) $out[$row['catalog_type']][] = ['value' => $row['value'], 'label' => $row['label']];
        $out['business_type'] = array_map(fn($code, $label) => ['value' => $code, 'label' => $label], array_keys(self::TYPE_LABELS), array_values(self::TYPE_LABELS));
        return $out;
    }

    public function paginate(array $filters): array
    {
        $this->ensureSchema();
        [$page, $pageSize, $offset] = $this->page((int) ($filters['page'] ?? 1), (int) ($filters['pageSize'] ?? 20));
        [$where, $params, $order] = $this->where($filters);
        $total = (int) (($this->fetchOne("SELECT COUNT(*) AS total FROM household_business hb LEFT JOIN households h ON h.id = hb.household_id AND " . $this->tenantWhere('h', 'households') . " $where", $params) ?: [])['total'] ?? 0);
        $rows = $this->fetchAll(
            "SELECT hb.*, h.id AS household_id_real, h.household_code, h.head_citizen_name, h.phone AS household_phone, h.address AS household_address, h.area_code AS household_area_code, h.latitude AS household_latitude, h.longitude AS household_longitude, COALESCE(v.total_members,0) AS member_count
             FROM household_business hb
             LEFT JOIN households h ON h.id = hb.household_id AND " . $this->tenantWhere('h', 'households') . "
             LEFT JOIN v_household_member_counts v ON v.household_id = h.id
             $where
             $order
             LIMIT $pageSize OFFSET $offset",
            $params
        );
        return $this->paginated(array_map(fn($row) => $this->normalize($row), $rows), $page, $pageSize, $total);
    }

    public function paginateHouseholds(array $filters): array
    {
        return $this->paginate($filters);
    }

    public function findHouseholdSummary(int $householdId): ?array
    {
        $this->ensureSchema();
        $items = $this->householdSummaries([$householdId], true);
        return $items[0] ?? null;
    }

    private function householdSummaries(array $householdIds, bool $includeFiles = false): array
    {
        $householdIds = array_values(array_unique(array_filter(array_map('intval', $householdIds), fn($id) => $id > 0)));
        if (!$householdIds) return [];
        $params = $this->withTenant();
        $placeholders = [];
        foreach ($householdIds as $index => $id) {
            $key = 'hh_' . $index;
            $placeholders[] = ':' . $key;
            $params[$key] = $id;
        }
        $in = implode(',', $placeholders);
        $households = $this->fetchAll(
            "SELECT h.id AS household_id_real, h.household_code, h.head_citizen_name, h.phone AS household_phone, h.address AS household_address, h.area_code AS household_area_code, h.latitude AS household_latitude, h.longitude AS household_longitude, COALESCE(v.total_members,0) AS member_count
             FROM households h
             LEFT JOIN v_household_member_counts v ON v.household_id = h.id
             WHERE h.id IN ($in) AND h.status NOT IN ('DELETED','ENDED','MERGED','TRANSFERRED_OUT','MOVED_OUT','INACTIVE') AND " . $this->tenantWhere('h', 'households'),
            $params
        );
        $activityRows = $this->fetchAll(
            "SELECT hb.*, h.id AS household_id_real, h.household_code, h.head_citizen_name, h.phone AS household_phone, h.address AS household_address, h.area_code AS household_area_code, h.latitude AS household_latitude, h.longitude AS household_longitude, COALESCE(v.total_members,0) AS member_count
             FROM household_business hb
             INNER JOIN households h ON h.id = hb.household_id
             LEFT JOIN v_household_member_counts v ON v.household_id = h.id
             WHERE hb.household_id IN ($in) AND hb.status <> 'DELETED' AND " . $this->tenantWhere('hb', 'household_business') . " AND " . $this->tenantWhere('h', 'households') . "
             ORDER BY hb.household_id ASC, COALESCE(hb.updated_at, hb.created_at) DESC, hb.id DESC",
            $params
        );
        $activitiesByHousehold = [];
        foreach ($activityRows as $row) {
            $activity = $this->normalize($row);
            if ($includeFiles) $activity['files'] = $this->files((int) $activity['id']);
            $activitiesByHousehold[(int) $activity['household_id']][] = $activity;
        }
        $out = [];
        foreach ($households as $household) {
            $activities = $activitiesByHousehold[(int) $household['household_id_real']] ?? [];
            if (!$activities) continue;
            $out[] = $this->normalizeHouseholdSummary($household, $activities);
        }
        return $out;
    }

    public function find(int $id): ?array
    {
        $this->ensureSchema();
        $row = $this->fetchOne(
            'SELECT hb.*, h.id AS household_id_real, h.household_code, h.head_citizen_name, h.phone AS household_phone, h.address AS household_address, h.area_code AS household_area_code, h.latitude AS household_latitude, h.longitude AS household_longitude,
                    COALESCE(v.total_members,0) AS member_count
             FROM household_business hb
             LEFT JOIN households h ON h.id = hb.household_id AND ' . $this->tenantWhere('h', 'households') . '
             LEFT JOIN v_household_member_counts v ON v.household_id = h.id
             WHERE hb.id = :id AND hb.status <> "DELETED" AND ((hb.owner_type="LOCAL" AND h.id IS NOT NULL AND h.status <> "DELETED") OR hb.owner_type="EXTERNAL") AND ' . $this->tenantWhere('hb', 'household_business'),
            $this->withTenant(['id' => $id])
        );
        return $row ? $this->normalize($row) : null;
    }

    public function findByHousehold(int $householdId): ?array
    {
        $rows = $this->findAllByHousehold($householdId);
        return $rows[0] ?? null;
    }

    public function findAllByHousehold(int $householdId): array
    {
        $this->ensureSchema();
        $rows = $this->fetchAll(
            'SELECT hb.*, h.id AS household_id_real, h.household_code, h.head_citizen_name, h.phone AS household_phone, h.address AS household_address, h.area_code AS household_area_code, h.latitude AS household_latitude, h.longitude AS household_longitude, COALESCE(v.total_members,0) AS member_count
             FROM household_business hb
             INNER JOIN households h ON h.id = hb.household_id
             LEFT JOIN v_household_member_counts v ON v.household_id = h.id
             WHERE hb.household_id = :id AND hb.status <> "DELETED" AND h.status NOT IN ("DELETED","ENDED","MERGED","TRANSFERRED_OUT","MOVED_OUT","INACTIVE") AND ' . $this->tenantWhere('hb', 'household_business') . ' AND ' . $this->tenantWhere('h', 'households') . '
             ORDER BY COALESCE(hb.updated_at, hb.created_at) DESC, hb.id DESC',
            $this->withTenant(['id' => $householdId])
        );
        return array_map(fn($row) => $this->normalize($row), $rows);
    }

    public function searchHouseholds(string $query, int $limit = 10): array
    {
        $this->ensureSchema();
        $query = trim($query);
        if (mb_strlen($query) < 2) return [];
        $keyword = '%' . mb_strtolower($query, 'UTF-8') . '%';
        $rows = $this->fetchAll(
            'SELECT h.id, h.household_code, h.head_citizen_name, h.address, h.phone, h.latitude, h.longitude, COALESCE(bc.business_count,0) AS business_count
             FROM households h
             LEFT JOIN (
                SELECT hb.household_id, COUNT(*) AS business_count
                FROM household_business hb
                WHERE hb.status <> "DELETED" AND ' . $this->tenantWhere('hb', 'household_business') . '
                GROUP BY hb.household_id
             ) bc ON bc.household_id = h.id
             WHERE h.status NOT IN ("DELETED","ENDED","MERGED","TRANSFERRED_OUT","MOVED_OUT","INACTIVE")
               AND ' . $this->tenantWhere('h', 'households') . '
               AND (
                    LOWER(h.household_code) LIKE :household_code
                 OR LOWER(h.head_citizen_name) LIKE :head_name
                 OR LOWER(h.address) LIKE :address
               )
             ORDER BY h.household_code ASC
             LIMIT ' . max(1, min(20, $limit)),
            $this->withTenant(['household_code' => $keyword, 'head_name' => $keyword, 'address' => $keyword])
        );
        return array_map(fn($row) => [
            'id' => (int) $row['id'],
            'household_code' => (string) $row['household_code'],
            'head_citizen_name' => (string) $row['head_citizen_name'],
            'householder_name' => (string) $row['head_citizen_name'],
            'address' => (string) ($row['address'] ?? ''),
            'phone' => (string) ($row['phone'] ?? ''),
            'latitude' => $row['latitude'] !== null && $row['latitude'] !== '' ? (float) $row['latitude'] : null,
            'longitude' => $row['longitude'] !== null && $row['longitude'] !== '' ? (float) $row['longitude'] : null,
            'business_count' => (int) ($row['business_count'] ?? 0),
            'has_business' => (int) ($row['business_count'] ?? 0) > 0,
        ], $rows);
    }

    public function upsert(array $data, int $userId, ?int $id = null): array
    {
        $this->ensureSchema();
        $params = $this->params($data, $userId);
        $before = $id ? $this->find($id) : null;
        if ($id && !$before) throw new \RuntimeException('Không tìm thấy thông tin hộ sản xuất/kinh doanh');
        if ($id) $params['id'] = $id;

        if ($id) {
            $this->execute(
                'UPDATE household_business SET owner_type=:owner_type,owner_phone=:owner_phone,household_id=:household_id,external_owner_name=:external_owner_name,external_owner_contact=:external_owner_contact,external_owner_address=:external_owner_address,business_type=:business_type,economic_type=:economic_type,main_products=:main_products,business_scale=:business_scale,is_ocop=:is_ocop,ocop_product=:ocop_product,ocop_star=:ocop_star,food_safety_certified=:food_safety_certified,food_safety_certificate_no=:food_safety_certificate_no,food_safety_expired_date=:food_safety_expired_date,social_insurance=:social_insurance,insured_workers=:insured_workers,business_name=:business_name,owner_name=:owner_name,production_sector=:production_sector,business_sector=:business_sector,business_license=:business_license,license_date=:license_date,license_place=:license_place,tax_code=:tax_code,start_date=:start_date,worker_count=:worker_count,annual_revenue=:annual_revenue,phone=:phone,email=:email,address=:address,area_code=:area_code,latitude=:latitude,longitude=:longitude,gps_source=:gps_source,status=:status,note=:note,updated_by=:user WHERE id=:id',
                $params
            );
            return $this->find($id);
        }

        $insertParams = $params;
        $insertParams['created_by'] = $userId;
        $insertParams['updated_by'] = $userId;
        unset($insertParams['user']);
        $columns = ['owner_type','owner_phone','household_id','external_owner_name','external_owner_contact','external_owner_address','business_type','economic_type','main_products','business_scale','is_ocop','ocop_product','ocop_star','food_safety_certified','food_safety_certificate_no','food_safety_expired_date','social_insurance','insured_workers','business_name','owner_name','production_sector','business_sector','business_license','license_date','license_place','tax_code','start_date','worker_count','annual_revenue','phone','email','address','area_code','latitude','longitude','gps_source','status','note','created_by','updated_by'];
        $this->addTenantInsert('household_business', $columns, $insertParams);
        $insertSql = 'INSERT INTO household_business (' . implode(',', $columns) . ') VALUES (:' . implode(',:', $columns) . ')';
        $this->debugSql('household_business.insert', $insertSql, $insertParams);
        $newId = $this->insert($insertSql, $insertParams);
        return $this->find($newId);
    }

    public function softDelete(int $id, int $userId): void
    {
        $this->ensureSchema();
        if (!$this->find($id)) throw new \RuntimeException('Không tìm thấy thông tin hộ sản xuất/kinh doanh');
        $deleteSql = 'UPDATE household_business SET status="DELETED", deleted_at=NOW(), deleted_by=:deleted_by, updated_by=:updated_by WHERE id=:id';
        $deleteParams = ['id' => $id, 'deleted_by' => $userId, 'updated_by' => $userId];
        $this->debugSql('household_business.delete', $deleteSql, $deleteParams);
        $this->execute($deleteSql, $deleteParams);
    }

    public function members(int $householdId): array
    {
        return $this->fetchAll('SELECT p.id, p.citizen_code, p.full_name, p.relationship, p.gender, p.date_of_birth, p.identity_number, p.phone, p.residency_status, p.presence_status FROM citizens p WHERE p.household_id = :id AND ' . (new PopulationStatistics())->currentCitizenCondition('p') . ' ORDER BY CASE WHEN p.relationship = "' . \App\Policies\HouseholdRelationPolicy::HEAD . '" THEN 0 ELSE 1 END, p.full_name', ['id' => $householdId]);
    }

    public function dashboard(array $filters = []): array
    {
        $this->ensureSchema();
        [$where, $params] = $this->where($filters);
        $row = $this->fetchOne(
            "SELECT
                COUNT(DISTINCT CASE WHEN hb.owner_type='LOCAL' THEN hb.household_id END) AS economic_households,
                COUNT(DISTINCT CASE WHEN hb.owner_type='EXTERNAL' THEN hb.id END) AS external_owner_establishments,
                COUNT(*) AS establishment_total,
                COUNT(DISTINCT CASE WHEN hb.business_type = \"PRODUCTION\" AND hb.owner_type='LOCAL' THEN hb.household_id END) AS production_households,
                COUNT(DISTINCT CASE WHEN hb.business_type = \"BUSINESS\" AND hb.owner_type='LOCAL' THEN hb.household_id END) AS business_households,
                COUNT(DISTINCT CASE WHEN hb.business_type = \"BOTH\" AND hb.owner_type='LOCAL' THEN hb.household_id END) AS both_households,
                COALESCE(SUM(hb.worker_count),0) AS workers,
                COUNT(DISTINCT CASE WHEN hb.is_ocop=1 AND hb.owner_type='LOCAL' THEN hb.household_id END) AS ocop_households,
                COUNT(DISTINCT CASE WHEN hb.food_safety_certified=1 AND hb.owner_type='LOCAL' THEN hb.household_id END) AS food_safety_households,
                COUNT(DISTINCT CASE WHEN hb.social_insurance=1 AND hb.owner_type='LOCAL' THEN hb.household_id END) AS social_insurance_households,
                COALESCE(SUM(hb.insured_workers),0) AS insured_workers
             FROM household_business hb
             LEFT JOIN households h ON h.id = hb.household_id AND " . $this->tenantWhere('h', 'households') . "
             $where",
            $params
        ) ?: [];
        return [
            'economic_households' => (int) ($row['economic_households'] ?? 0),
            'external_owner_establishments' => (int) ($row['external_owner_establishments'] ?? 0),
            'establishment_total' => (int) ($row['establishment_total'] ?? 0),
            'production_households' => (int) ($row['production_households'] ?? 0),
            'business_households' => (int) ($row['business_households'] ?? 0),
            'production_business_households' => (int) ($row['both_households'] ?? 0),
            'business_worker_total' => (int) ($row['workers'] ?? 0),
            'ocop_households' => (int) ($row['ocop_households'] ?? 0),
            'food_safety_households' => (int) ($row['food_safety_households'] ?? 0),
            'social_insurance_households' => (int) ($row['social_insurance_households'] ?? 0),
            'insured_worker_total' => (int) ($row['insured_workers'] ?? 0),
        ];
    }

    public function charts(array $filters = []): array
    {
        $this->ensureSchema();
        [$where, $params] = $this->where($filters);
        return [
            'types' => $this->fetchAll("SELECT hb.business_type AS code, hb.business_type AS label, COUNT(*) AS value FROM household_business hb LEFT JOIN households h ON h.id = hb.household_id AND ".$this->tenantWhere('h', 'households')." $where GROUP BY hb.business_type ORDER BY hb.business_type", $params),
            'economicTypes' => $this->fetchAll("SELECT COALESCE(NULLIF(hb.economic_type,\"\"),CONVERT(UNHEX('4368C6B0612063E1BAAD70206E68E1BAAD74') USING utf8mb4)) AS label, COUNT(*) AS value FROM household_business hb LEFT JOIN households h ON h.id = hb.household_id AND ".$this->tenantWhere('h', 'households')." $where GROUP BY label ORDER BY value DESC, label LIMIT 10", $params),
            'sectors' => $this->fetchAll("SELECT COALESCE(NULLIF(hb.production_sector,\"\"), NULLIF(hb.business_sector,\"\"), CONVERT(UNHEX('4368C6B0612063E1BAAD70206E68E1BAAD74') USING utf8mb4)) AS label, COUNT(*) AS value FROM household_business hb LEFT JOIN households h ON h.id = hb.household_id AND ".$this->tenantWhere('h', 'households')." $where GROUP BY label ORDER BY value DESC, label LIMIT 10", $params),
            'scales' => $this->fetchAll("SELECT COALESCE(NULLIF(hb.business_scale,\"\"),CONVERT(UNHEX('4368C6B0612063E1BAAD70206E68E1BAAD74') USING utf8mb4)) AS label, COUNT(*) AS value FROM household_business hb LEFT JOIN households h ON h.id = hb.household_id AND ".$this->tenantWhere('h', 'households')." $where GROUP BY label ORDER BY value DESC, label LIMIT 10", $params),
            'statuses' => $this->fetchAll("SELECT hb.status AS label, COUNT(*) AS value FROM household_business hb LEFT JOIN households h ON h.id = hb.household_id AND ".$this->tenantWhere('h', 'households')." $where GROUP BY hb.status ORDER BY hb.status", $params),
            'ocop' => $this->fetchAll("SELECT CASE WHEN hb.is_ocop=1 THEN \"Tham gia OCOP\" ELSE CONVERT(UNHEX('4B68C3B46E67204F434F50') USING utf8mb4) END AS label, COUNT(*) AS value FROM household_business hb LEFT JOIN households h ON h.id = hb.household_id AND ".$this->tenantWhere('h', 'households')." $where GROUP BY hb.is_ocop ORDER BY hb.is_ocop DESC", $params),
            'ocopStars' => $this->fetchAll("SELECT CONCAT(hb.ocop_star,\" sao\") AS label, COUNT(*) AS value FROM household_business hb LEFT JOIN households h ON h.id = hb.household_id AND ".$this->tenantWhere('h', 'households')." $where AND hb.is_ocop=1 AND hb.ocop_star IS NOT NULL GROUP BY hb.ocop_star ORDER BY hb.ocop_star", $params),
            'foodSafety' => $this->fetchAll("SELECT CASE WHEN hb.food_safety_certified=1 THEN CONVERT(UNHEX('43C3B32041545450') USING utf8mb4) ELSE CONVERT(UNHEX('4368C6B0612063C3B32041545450') USING utf8mb4) END AS label, COUNT(*) AS value FROM household_business hb LEFT JOIN households h ON h.id = hb.household_id AND ".$this->tenantWhere('h', 'households')." $where GROUP BY hb.food_safety_certified ORDER BY hb.food_safety_certified DESC", $params),
            'socialInsurance' => $this->fetchAll("SELECT CASE WHEN hb.social_insurance=1 THEN CONVERT(UNHEX('43C3B32042485848') USING utf8mb4) ELSE CONVERT(UNHEX('4368C6B0612063C3B32042485848') USING utf8mb4) END AS label, COUNT(*) AS value FROM household_business hb LEFT JOIN households h ON h.id = hb.household_id AND ".$this->tenantWhere('h', 'households')." $where GROUP BY hb.social_insurance ORDER BY hb.social_insurance DESC", $params),
            'workers' => $this->fetchAll("SELECT CASE WHEN hb.worker_count=0 THEN \"0\" WHEN hb.worker_count<=2 THEN \"1-2\" WHEN hb.worker_count<=5 THEN \"3-5\" WHEN hb.worker_count<=10 THEN \"6-10\" ELSE CONVERT(UNHEX('5472C3AA6E203130') USING utf8mb4) END AS label, COUNT(*) AS value FROM household_business hb LEFT JOIN households h ON h.id = hb.household_id AND ".$this->tenantWhere('h', 'households')." $where GROUP BY label ORDER BY MIN(hb.worker_count)", $params),
        ];
    }
    public function report(string $mode, array $filters = []): array
    {
        $filters['pageSize'] = 100;
        $filters['page'] = 1;
        if ($mode === 'production') $filters['business_type'] = 'PRODUCTION';
        if ($mode === 'business') $filters['business_type'] = 'BUSINESS';
        if ($mode === 'gis') $filters['located'] = '1';
        if ($mode === 'ocop') $filters['ocop'] = '1';
        if ($mode === 'food_safety') $filters['food_safety'] = '1';
        if ($mode === 'social_insurance') $filters['social_insurance'] = '1';
        if ($mode === 'household_summary') return $this->householdSummaryReport($filters);
        $rows = $mode === 'establishments' ? $this->paginate($filters)['items'] : $this->paginateHouseholds($filters)['items'];
        $title = match ($mode) {
            'production' => 'Danh sách hộ sản xuất',
            'business' => 'Danh sách hộ kinh doanh',
            'sector' => 'Báo cáo hộ sản xuất/kinh doanh theo ngành nghề',
            'status' => 'Báo cáo hộ sản xuất/kinh doanh theo trạng thái',
            'gis' => 'Báo cáo hộ sản xuất/kinh doanh theo khu vực GIS',
            'ocop' => 'Báo cáo hộ OCOP',
            'food_safety' => 'Báo cáo hộ có chứng nhận ATTP',
            'social_insurance' => 'Báo cáo hộ tham gia BHXH',
            'economic_type' => 'Báo cáo theo loại hình kinh tế',
            'scale' => 'Báo cáo theo quy mô hoạt động',
            'product' => 'Báo cáo theo sản phẩm chính',
            default => 'Danh sách hộ sản xuất và kinh doanh',
        };
        $body = array_map(fn($r) => [$r['household_code'], $r['head_citizen_name'], $r['business_name'], $r['business_type_label'], $r['economic_type'], $r['business_scale'], $r['sector_label'], (int) ($r['business_count'] ?? 1), implode(', ', $r['main_products']), $r['worker_count'], $r['is_ocop'] ? trim(($r['ocop_product'] ?: 'OCOP') . ' ' . ($r['ocop_star'] ? $r['ocop_star'] . ' sao' : '')) : 'Khong', $r['food_safety_certified'] ? ($r['food_safety_certificate_no'] ?: 'Co') : 'Khong', $r['social_insurance'] ? ((int) $r['insured_workers'] . ' lao dong') : 'Khong', $r['status_label']], $rows);
        return $this->table($title, ['Ma ho','Chu ho','Ten co so','Loai hinh','Loai hinh kinh te','Quy mo','Nganh nghe','So hoat dong','San pham chinh','Lao dong','OCOP','ATTP','BHXH','Trang thai'], $body, $filters);
    }

    private function where(array $filters): array
    {
        $where = ['hb.status <> "DELETED"', $this->tenantWhere('hb', 'household_business'), '((hb.owner_type="LOCAL" AND h.id IS NOT NULL AND h.status NOT IN ("DELETED","ENDED","MERGED","TRANSFERRED_OUT","MOVED_OUT","INACTIVE")) OR hb.owner_type="EXTERNAL")'];
        $params = $this->withTenant();
        $search = trim((string) ($filters['search'] ?? $filters['q'] ?? ''));
        if ($search !== '') {
            $searchKeyword = '%' . mb_strtolower($search, 'UTF-8') . '%';
            $searchColumns = [
                'h.household_code' => 'q_household_code',
                'h.head_citizen_name' => 'q_head_name',
                'h.address' => 'q_address',
                'hb.business_name' => 'q_business_name',
                'hb.owner_name' => 'q_owner_name',
                'hb.production_sector' => 'q_production_sector',
                'hb.business_sector' => 'q_business_sector',
                'hb.phone' => 'q_phone',
                'hb.owner_phone' => 'q_owner_phone',
                'hb.external_owner_name' => 'q_external_owner_name',
                'hb.external_owner_contact' => 'q_external_owner_contact',
                'hb.tax_code' => 'q_tax_code',
                'hb.economic_type' => 'q_economic_type',
                'hb.business_scale' => 'q_business_scale',
                'hb.main_products' => 'q_main_products',
            ];
            $parts = [];
            foreach ($searchColumns as $column => $param) {
                $parts[] = "LOWER($column) LIKE :$param";
                $params[$param] = $searchKeyword;
            }
            $where[] = '(' . implode(' OR ', $parts) . ')';
        }
        $type = $this->businessType($filters['business_type'] ?? $filters['businessType'] ?? '');
        if ($type !== '') {
            $where[] = 'hb.business_type = :business_type';
            $params['business_type'] = $type;
        }
        foreach (['economic_type' => 'economic_type', 'business_scale' => 'business_scale'] as $input => $column) {
            $value = trim((string) ($filters[$input] ?? ''));
            if ($value !== '') { $where[] = "hb.$column = :$input"; $params[$input] = $value; }
        }
        $product = trim((string) ($filters['product'] ?? ''));
        if ($product !== '') { $where[] = 'hb.main_products LIKE :product'; $params['product'] = '%' . $product . '%'; }
        foreach (['ocop' => 'is_ocop', 'food_safety' => 'food_safety_certified', 'social_insurance' => 'social_insurance'] as $filter => $column) {
            $value = trim((string) ($filters[$filter] ?? ''));
            if ($value === '1' || $value === '0') $where[] = "COALESCE(hb.$column,0) = " . (int) $value;
        }
        $sector = trim((string) ($filters['sector'] ?? ''));
        if ($sector !== '') {
            $sectorKeyword = '%' . mb_strtolower($sector, 'UTF-8') . '%';
            $where[] = '(LOWER(hb.production_sector) LIKE :sector_production OR LOWER(hb.business_sector) LIKE :sector_business)';
            $params['sector_production'] = $sectorKeyword;
            $params['sector_business'] = $sectorKeyword;
        }
        $status = strtoupper(trim((string) ($filters['status'] ?? '')));
        if ($status !== '') {
            $where[] = 'hb.status = :status';
            $params['status'] = $status;
        }
        $ownerType = strtoupper(trim((string) ($filters['owner_type'] ?? $filters['ownerType'] ?? '')));
        if (in_array($ownerType, ['LOCAL','EXTERNAL'], true)) {
            $where[] = 'hb.owner_type = :owner_type';
            $params['owner_type'] = $ownerType;
        }
        foreach (['license' => 'business_license', 'tax' => 'tax_code'] as $filter => $column) {
            $value = trim((string) ($filters[$filter] ?? ''));
            if ($value === '1') $where[] = "hb.$column IS NOT NULL AND hb.$column <> ''";
            if ($value === '0') $where[] = "(hb.$column IS NULL OR hb.$column = '')";
        }
        $located = trim((string) ($filters['located'] ?? ''));
        if ($located === '1') $where[] = '((hb.gps_source = "activity" AND hb.latitude IS NOT NULL AND hb.longitude IS NOT NULL) OR (hb.gps_source <> "activity" AND h.latitude IS NOT NULL AND h.longitude IS NOT NULL))';
        if ($located === '0') $where[] = '((hb.gps_source = "activity" AND (hb.latitude IS NULL OR hb.longitude IS NULL)) OR (hb.gps_source <> "activity" AND (h.latitude IS NULL OR h.longitude IS NULL)))';
        $sortMap = [
            'household_code' => 'COALESCE(h.household_code, "")',
            'head_citizen_name' => 'COALESCE(h.head_citizen_name, hb.external_owner_name, hb.owner_name, "")',
            'business_name' => 'hb.business_name',
            'business_type' => 'hb.business_type',
            'economic_type' => 'hb.economic_type',
            'business_scale' => 'hb.business_scale',
            'sector' => 'COALESCE(NULLIF(hb.production_sector,""), NULLIF(hb.business_sector,""))',
            'worker_count' => 'hb.worker_count',
            'status' => 'hb.status',
            'address' => 'COALESCE(NULLIF(hb.address,""), h.address)',
        ];
        return ['WHERE ' . implode(' AND ', $where), $params, $this->listOrder($filters, $sortMap, 'household_code', 'ASC', ['h.household_code ASC', 'hb.id ASC'])];
    }

    private function householdOrder(array $filters): string
    {
        $sortMap = [
            'household_code' => 'h.household_code',
            'head_citizen_name' => 'h.head_citizen_name',
            'business_name' => 'business_name_sort',
            'business_type' => 'business_type_sort',
            'economic_type' => 'economic_type_sort',
            'business_scale' => 'business_scale_sort',
            'sector' => 'sector_sort',
            'worker_count' => 'worker_count',
            'status' => 'status_sort',
            'updated_at' => 'activity_updated_at',
            'address' => 'h.address',
        ];
        return $this->listOrder($filters, $sortMap, 'household_code', 'ASC', ['h.household_code ASC', 'h.id ASC']);
    }

    private function normalizeHouseholdSummary(array $household, array $activities): array
    {
        $types = [];
        $economicTypes = [];
        $scales = [];
        $sectors = [];
        $names = [];
        $products = [];
        $workerCount = 0;
        $insuredWorkers = 0;
        $isOcop = false;
        $foodSafety = false;
        $socialInsurance = false;
        $lat = $household['household_latitude'] ?? null;
        $lng = $household['household_longitude'] ?? null;
        $updatedAt = null;
        foreach ($activities as $activity) {
            if (!empty($activity['business_type_label'])) $types[$activity['business_type_label']] = true;
            if (!empty($activity['economic_type'])) $economicTypes[$activity['economic_type']] = true;
            if (!empty($activity['business_scale'])) $scales[$activity['business_scale']] = true;
            if (!empty($activity['sector_label'])) $sectors[$activity['sector_label']] = true;
            if (!empty($activity['business_name'])) $names[$activity['business_name']] = true;
            foreach (($activity['main_products'] ?? []) as $product) if ($product !== '') $products[$product] = true;
            $workerCount += (int) ($activity['worker_count'] ?? 0);
            $insuredWorkers += (int) ($activity['insured_workers'] ?? 0);
            $isOcop = $isOcop || !empty($activity['is_ocop']);
            $foodSafety = $foodSafety || !empty($activity['food_safety_certified']);
            $socialInsurance = $socialInsurance || !empty($activity['social_insurance']);
            if (($lat === null || $lat === '') && !empty($activity['latitude'])) $lat = $activity['latitude'];
            if (($lng === null || $lng === '') && !empty($activity['longitude'])) $lng = $activity['longitude'];
            $candidate = $activity['updated_at'] ?: $activity['created_at'];
            if ($candidate && (!$updatedAt || strcmp((string) $candidate, (string) $updatedAt) > 0)) $updatedAt = $candidate;
        }
        $first = $activities[0];
        return [
            'id' => (int) ($household['household_id_real'] ?? 0),
            'household_id' => (int) ($household['household_id_real'] ?? 0),
            'household_code' => (string) ($household['household_code'] ?? ''),
            'head_citizen_name' => (string) ($household['head_citizen_name'] ?? ''),
            'business_name' => implode(', ', array_keys($names)) ?: (string) ($household['head_citizen_name'] ?? ''),
            'business_type' => (string) ($first['business_type'] ?? ''),
            'business_type_label' => implode(', ', array_keys($types)),
            'economic_type' => implode(', ', array_keys($economicTypes)),
            'business_scale' => implode(', ', array_keys($scales)),
            'sector_label' => implode(', ', array_keys($sectors)),
            'main_products' => array_keys($products),
            'worker_count' => $workerCount,
            'insured_workers' => $insuredWorkers,
            'is_ocop' => $isOcop,
            'ocop_star' => null,
            'food_safety_certified' => $foodSafety,
            'social_insurance' => $socialInsurance,
            'phone' => (string) ($first['phone'] ?: ($household['household_phone'] ?? '')),
            'address' => (string) ($household['household_address'] ?? ''),
            'latitude' => $lat !== null && $lat !== '' ? (float) $lat : null,
            'longitude' => $lng !== null && $lng !== '' ? (float) $lng : null,
            'status' => (string) ($first['status'] ?? 'ACTIVE'),
            'status_label' => (string) ($first['status_label'] ?? ''),
            'area_code' => (string) ($household['area_code'] ?? $household['household_area_code'] ?? ''),
            'member_count' => (int) ($household['member_count'] ?? 0),
            'business_count' => count($activities),
            'activities' => array_values($activities),
            'created_at' => $first['created_at'] ?? null,
            'updated_at' => $updatedAt,
        ];
    }

    private function params(array $data, int $userId): array
    {
        $ownerType = strtoupper(trim((string) ($data['owner_type'] ?? $data['ownerType'] ?? 'LOCAL')));
        if (!in_array($ownerType, ['LOCAL','EXTERNAL'], true)) $ownerType = 'LOCAL';
        $householdId = (int) ($data['household_id'] ?? $data['householdId'] ?? 0);
        if ($ownerType === 'LOCAL' && $householdId <= 0) throw new \RuntimeException('Hộ gia đình là bắt buộc');
        if ($ownerType === 'LOCAL' && !$this->fetchOne('SELECT h.id FROM households h WHERE h.id = :id AND h.status <> "DELETED" AND ' . $this->tenantWhere('h', 'households'), $this->withTenant(['id' => $householdId]))) throw new \RuntimeException('Không tìm thấy hộ gia đình liên kết');
        if ($ownerType === 'EXTERNAL') $householdId = 0;
        $externalName = trim((string) ($data['external_owner_name'] ?? $data['externalOwnerName'] ?? $data['owner_name'] ?? $data['ownerName'] ?? ''));
        if ($ownerType === 'EXTERNAL' && $externalName === '') throw new \RuntimeException('Ten chu the ben ngoai la bat buoc');
        $externalContact = $this->nullable($data['owner_phone'] ?? $data['ownerPhone'] ?? $data['external_owner_contact'] ?? $data['externalOwnerContact'] ?? $data['phone'] ?? null);
        $externalAddress = $this->nullable($data['external_owner_address'] ?? $data['externalOwnerAddress'] ?? $data['address'] ?? null);
        $areaCode = $this->nullable($data['area_code'] ?? $data['areaCode'] ?? null);
        if ($ownerType === 'EXTERNAL' && $externalContact === null) throw new \RuntimeException('So dien thoai chu the ben ngoai la bat buoc');
        if ($ownerType === 'EXTERNAL' && $externalAddress === null) throw new \RuntimeException('Dia chi chu the ben ngoai la bat buoc');
        if ($ownerType === 'EXTERNAL' && $areaCode === null) throw new \RuntimeException('Khu vuc hoat dong la bat buoc');
        $workerCount = max(0, (int) ($data['worker_count'] ?? $data['workerCount'] ?? 0));
        $isOcop = $this->boolValue($data['is_ocop'] ?? $data['isOcop'] ?? 0);
        $ocopStar = $isOcop ? (int) ($data['ocop_star'] ?? $data['ocopStar'] ?? 0) : null;
        if ($isOcop && !in_array($ocopStar, [3,4,5], true)) throw new \RuntimeException('Số sao OCOP phải là 3, 4 hoặc 5');
        $foodSafety = $this->boolValue($data['food_safety_certified'] ?? $data['foodSafetyCertified'] ?? 0);
        $socialInsurance = $this->boolValue($data['social_insurance'] ?? $data['socialInsurance'] ?? 0);
        $insuredWorkers = max(0, (int) ($data['insured_workers'] ?? $data['insuredWorkers'] ?? 0));
        if (!$socialInsurance) $insuredWorkers = 0;
        if ($workerCount > 0 && $insuredWorkers > $workerCount) throw new \RuntimeException('Số lao động tham gia BHXH không được lớn hơn tổng số lao động');
        return [
            'owner_type' => $ownerType,
            'owner_phone' => $ownerType === 'EXTERNAL' ? $externalContact : null,
            'household_id' => $ownerType === 'LOCAL' ? $householdId : null,
            'external_owner_name' => $ownerType === 'EXTERNAL' ? $externalName : null,
            'external_owner_contact' => $ownerType === 'EXTERNAL' ? $externalContact : null,
            'external_owner_address' => $ownerType === 'EXTERNAL' ? $externalAddress : null,
            'business_type' => $this->businessType($data['business_type'] ?? $data['businessType'] ?? 'RESIDENT') ?: 'RESIDENT',
            'economic_type' => $this->catalogValue('economic_type', $data['economic_type'] ?? $data['economicType'] ?? null),
            'main_products' => json_encode($this->products($data['main_products'] ?? $data['mainProducts'] ?? []), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'business_scale' => $this->catalogValue('business_scale', $data['business_scale'] ?? $data['businessScale'] ?? null),
            'is_ocop' => $isOcop ? 1 : 0,
            'ocop_product' => $isOcop ? $this->nullable($data['ocop_product'] ?? $data['ocopProduct'] ?? null) : null,
            'ocop_star' => $isOcop ? $ocopStar : null,
            'food_safety_certified' => $foodSafety ? 1 : 0,
            'food_safety_certificate_no' => $foodSafety ? $this->nullable($data['food_safety_certificate_no'] ?? $data['foodSafetyCertificateNo'] ?? null) : null,
            'food_safety_expired_date' => $foodSafety ? $this->dateOrNull($data['food_safety_expired_date'] ?? $data['foodSafetyExpiredDate'] ?? null) : null,
            'social_insurance' => $socialInsurance ? 1 : 0,
            'insured_workers' => $insuredWorkers,
            'business_name' => $this->nullable($data['business_name'] ?? $data['businessName'] ?? null),
            'owner_name' => $this->nullable($data['owner_name'] ?? $data['ownerName'] ?? null),
            'production_sector' => $this->nullable($data['production_sector'] ?? $data['productionSector'] ?? null),
            'business_sector' => $this->nullable($data['business_sector'] ?? $data['businessSector'] ?? $data['sector'] ?? null),
            'business_license' => $this->nullable($data['business_license'] ?? $data['businessLicense'] ?? null),
            'license_date' => $this->dateOrNull($data['license_date'] ?? $data['licenseDate'] ?? null),
            'license_place' => $this->nullable($data['license_place'] ?? $data['licensePlace'] ?? null),
            'tax_code' => $this->nullable($data['tax_code'] ?? $data['taxCode'] ?? null),
            'start_date' => $this->dateOrNull($data['start_date'] ?? $data['startDate'] ?? null),
            'worker_count' => $workerCount,
            'annual_revenue' => isset($data['annual_revenue']) || isset($data['annualRevenue']) ? (float) ($data['annual_revenue'] ?? $data['annualRevenue'] ?? 0) : null,
            'phone' => $this->nullable($data['phone'] ?? null),
            'email' => $this->nullable($data['email'] ?? null),
            'address' => $this->nullable($data['address'] ?? null),
            'area_code' => $areaCode,
            'latitude' => $this->gpsSource($data) === 'activity' ? $this->coordinateOrNull($data['latitude'] ?? null, -90, 90) : null,
            'longitude' => $this->gpsSource($data) === 'activity' ? $this->coordinateOrNull($data['longitude'] ?? null, -180, 180) : null,
            'gps_source' => $this->gpsSource($data),
            'status' => in_array(strtoupper((string) ($data['status'] ?? 'ACTIVE')), ['ACTIVE','INACTIVE','SUSPENDED'], true) ? strtoupper((string) ($data['status'] ?? 'ACTIVE')) : 'ACTIVE',
            'note' => $this->nullable($data['note'] ?? null),
            'user' => $userId,
        ];
    }

    private function tableExists(string $table): bool
    {
        $row = $this->fetchOne('SELECT COUNT(*) AS total FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table', ['table' => $table]);
        return (int) ($row['total'] ?? 0) > 0;
    }

    private function indexExists(string $table, string $index): bool
    {
        $row = $this->fetchOne('SELECT COUNT(*) AS total FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table AND INDEX_NAME = :index', ['table' => $table, 'index' => $index]);
        return (int) ($row['total'] ?? 0) > 0;
    }

    private function foreignKeyExists(string $table, string $constraint, string $column, string $referencedTable, string $referencedColumn): bool
    {
        $row = $this->fetchOne(
            'SELECT COUNT(*) AS total FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table AND CONSTRAINT_NAME = :constraint_name AND COLUMN_NAME = :column_name AND REFERENCED_TABLE_NAME = :referenced_table AND REFERENCED_COLUMN_NAME = :referenced_column',
            ['table' => $table, 'constraint_name' => $constraint, 'column_name' => $column, 'referenced_table' => $referencedTable, 'referenced_column' => $referencedColumn]
        );
        return (int) ($row['total'] ?? 0) > 0;
    }

    private function requiredColumns(): array
    {
        return [
            'household_business' => [
                'id','village_id','owner_type','owner_phone','household_id','external_owner_name','external_owner_contact','external_owner_address','business_type','economic_type','main_products','business_scale','is_ocop','ocop_product','ocop_star',
                'food_safety_certified','food_safety_certificate_no','food_safety_expired_date','social_insurance','insured_workers',
                'business_name','owner_name','production_sector','business_sector','business_license','license_date','license_place','tax_code','start_date',
                'worker_count','annual_revenue','phone','email','address','area_code','latitude','longitude','gps_source','status','note',
                'created_at','updated_at','created_by','updated_by','deleted_at','deleted_by',
            ],
            'household_business_catalogs' => ['id','catalog_type','value','label','sort_order','status','created_at','updated_at'],
            'household_business_files' => ['id','household_business_id','file_kind','category','original_name','stored_name','file_path','mime_type','file_size','status','created_at','created_by','deleted_at','deleted_by'],
        ];
    }

    private function requiredIndexes(): array
    {
        return [
            'household_business' => ['PRIMARY','idx_household_business_owner_type','idx_household_business_household','idx_household_business_type','idx_household_business_status','idx_household_business_sector','idx_household_business_license','idx_household_business_tax','idx_household_business_area','idx_household_business_location','idx_household_business_village'],
            'household_business_catalogs' => ['PRIMARY','uq_hb_catalog','idx_hb_catalog_type'],
            'household_business_files' => ['PRIMARY','idx_hb_files_business','idx_hb_files_category'],
        ];
    }

    private function columnContractDrift(): array
    {
        $contracts = [
            'household_business' => [
                'village_id' => ['bigint unsigned', 'NO', null],
                'owner_type' => ["enum('LOCAL','EXTERNAL')", 'NO', 'LOCAL'],
                'owner_phone' => ['varchar(120)', 'YES', null],
                'household_id' => ['bigint unsigned', 'YES', null],
                'external_owner_name' => ['varchar(180)', 'YES', null],
                'external_owner_contact' => ['varchar(120)', 'YES', null],
                'external_owner_address' => ['varchar(255)', 'YES', null],
                'business_type' => ["enum('RESIDENT','PRODUCTION','BUSINESS','BOTH')", 'NO', 'RESIDENT'],
                'economic_type' => ['varchar(120)', 'YES', null],
                'main_products' => ['text', 'YES', null],
                'business_scale' => ['varchar(120)', 'YES', null],
                'is_ocop' => ['tinyint(1)', 'NO', '0'],
                'ocop_star' => ['tinyint unsigned', 'YES', null],
                'food_safety_certified' => ['tinyint(1)', 'NO', '0'],
                'social_insurance' => ['tinyint(1)', 'NO', '0'],
                'insured_workers' => ['int unsigned', 'NO', '0'],
                'worker_count' => ['int unsigned', 'NO', '0'],
                'annual_revenue' => ['decimal(18,2)', 'YES', null],
                'area_code' => ['varchar(80)', 'YES', null],
                'latitude' => ['decimal(10,8)', 'YES', null],
                'longitude' => ['decimal(11,8)', 'YES', null],
                'gps_source' => ["enum('household','activity')", 'NO', 'household'],
                'status' => ["enum('ACTIVE','INACTIVE','SUSPENDED','DELETED')", 'NO', 'ACTIVE'],
            ],
            'household_business_catalogs' => [
                'catalog_type' => ['varchar(50)', 'NO', null],
                'value' => ['varchar(150)', 'NO', null],
                'label' => ['varchar(150)', 'NO', null],
                'sort_order' => ['int unsigned', 'NO', '0'],
                'status' => ["enum('ACTIVE','INACTIVE')", 'NO', 'ACTIVE'],
            ],
            'household_business_files' => [
                'household_business_id' => ['bigint unsigned', 'NO', null],
                'file_kind' => ["enum('IMAGE','DOCUMENT')", 'NO', null],
                'file_size' => ['bigint unsigned', 'NO', '0'],
                'status' => ["enum('ACTIVE','DELETED')", 'NO', 'ACTIVE'],
            ],
        ];
        $drift = [];
        foreach ($contracts as $table => $columns) {
            foreach ($columns as $column => [$type, $nullable, $default]) {
                $row = $this->fetchOne(
                    'SELECT COLUMN_TYPE AS column_type, IS_NULLABLE AS is_nullable, COLUMN_DEFAULT AS column_default FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table AND COLUMN_NAME = :column',
                    ['table' => $table, 'column' => $column]
                );
                if (!$row) {
                    $drift[] = "$table.$column missing";
                    continue;
                }
                $actualType = $this->normalizeColumnType((string) $row['column_type']);
                $actualNullable = (string) $row['is_nullable'];
                $actualDefault = $row['column_default'] === null ? null : trim((string) $row['column_default'], "'");
                if ($actualDefault === 'NULL') {
                    $actualDefault = null;
                }
                if ($actualType !== $this->normalizeColumnType($type) || $actualNullable !== $nullable || $actualDefault !== $default) {
                    $drift[] = "$table.$column";
                }
            }
        }
        return $drift;
    }

    private function normalizeColumnType(string $type): string
    {
        $normalized = strtolower(trim($type));
        return preg_replace('/\b(tinyint|smallint|mediumint|int|bigint)\(\d+\)/', '$1', $normalized) ?? $normalized;
    }

    private function catalogReadinessDrift(): array
    {
        $drift = [];
        foreach (self::CATALOGS as $type => $values) {
            foreach ($values as $index => $label) {
                $row = $this->fetchOne(
                    'SELECT label, sort_order, status FROM household_business_catalogs WHERE catalog_type=:type AND value=:value',
                    ['type' => $type, 'value' => $label]
                );
                if (!$row) {
                    $drift[] = "missing $type:$label";
                    continue;
                }
                if ((string) $row['label'] !== $label || (int) $row['sort_order'] !== $index + 1 || (string) $row['status'] !== 'ACTIVE') {
                    $drift[] = "conflict $type:$label";
                }
            }
        }
        return $drift;
    }

    private function householdSummaryReport(array $filters): array
    {
        [$where, $params] = $this->where($filters);
        $rows = $this->fetchAll(
            'SELECT COALESCE(h.household_code,"") AS household_code,
                    COALESCE(NULLIF(h.head_citizen_name,""), NULLIF(hb.external_owner_name,""), NULLIF(hb.owner_name,""), "") AS head_citizen_name,
                    COALESCE(NULLIF(hb.address,""), NULLIF(hb.external_owner_address,""), NULLIF(h.address,""), "") AS address,
                    COUNT(hb.id) AS activity_count,
                    COALESCE(SUM(hb.worker_count),0) AS worker_count,
                    GROUP_CONCAT(CONCAT(COALESCE(NULLIF(hb.business_name,""),CONVERT(UNHEX("4368C6B06120C491E1BAB7742074C3AA6E") USING utf8mb4)), " - ", COALESCE(NULLIF(hb.economic_type,""), NULLIF(hb.production_sector,""), NULLIF(hb.business_sector,""), CONVERT(UNHEX("4368C6B0612063E1BAAD70206E68E1BAAD74") USING utf8mb4))) ORDER BY hb.id SEPARATOR "; ") AS activities
             FROM household_business hb
             LEFT JOIN households h ON h.id = hb.household_id AND ' . $this->tenantWhere('h', 'households') . '
             ' . $where . '
             GROUP BY COALESCE(h.id, hb.id), h.household_code, h.head_citizen_name, hb.external_owner_name, hb.owner_name, h.address, hb.address, hb.external_owner_address
             ORDER BY COALESCE(h.household_code, hb.external_owner_name, hb.business_name, hb.id) ASC
             LIMIT 100',
            $params
        );
        $body = array_map(fn($r) => [$r['household_code'], $r['head_citizen_name'], $r['address'], (int) $r['activity_count'], $r['activities'], (int) $r['worker_count']], $rows);
        return $this->table('Báo cáo hộ có hoạt động kinh tế', ['Mã hộ','Chủ hộ','Địa chỉ','Số hoạt động','Hoạt động kinh tế','Tổng lao động'], $body, $filters);
    }

    private function debugSql(string $context, string $sql, array $params): void
    {
        if (!$this->debugEnabled()) return;
        error_log('[HOUSEHOLD_BUSINESS_SQL] ' . json_encode(['context' => $context, 'param_keys' => array_keys($params)], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    private function debugEnabled(): bool
    {
        $value = strtolower((string) (getenv('APP_DEBUG') ?: ''));
        return in_array($value, ['1', 'true', 'yes', 'on'], true);
    }

    private function gpsSource(array $data): string
    {
        $source = strtolower(trim((string) ($data['gps_source'] ?? $data['gpsSource'] ?? 'household')));
        return $source === 'activity' ? 'activity' : 'household';
    }

    private function normalize(array $row): array
    {
        $type = $this->businessType($row['business_type'] ?? '') ?: 'RESIDENT';
        $sector = trim((string) ($row['production_sector'] ?? '')) ?: trim((string) ($row['business_sector'] ?? ''));
        $activityLat = $row['latitude'] ?? null;
        $activityLng = $row['longitude'] ?? null;
        $gpsSource = strtolower((string) ($row['gps_source'] ?? 'household')) === 'activity' ? 'activity' : 'household';
        $lat = $gpsSource === 'activity' ? $activityLat : ($row['household_latitude'] ?? null);
        $lng = $gpsSource === 'activity' ? $activityLng : ($row['household_longitude'] ?? null);
        if (($lat === null || $lat === '') && ($lng === null || $lng === '') && $gpsSource === 'activity') {
            $lat = $row['household_latitude'] ?? null;
            $lng = $row['household_longitude'] ?? null;
        }
        return [
            'id' => isset($row['id']) ? (int) $row['id'] : null,
            'owner_type' => (string) ($row['owner_type'] ?? 'LOCAL'),
            'is_external_owner' => (string) ($row['owner_type'] ?? 'LOCAL') === 'EXTERNAL',
            'owner_phone' => (string) ($row['owner_phone'] ?? $row['external_owner_contact'] ?? ''),
            'household_id' => ($row['household_id'] ?? $row['household_id_real'] ?? null) !== null ? (int) ($row['household_id'] ?? $row['household_id_real']) : null,
            'household_code' => (string) ($row['household_code'] ?? ''),
            'head_citizen_name' => (string) ($row['head_citizen_name'] ?? ''),
            'external_owner_name' => (string) ($row['external_owner_name'] ?? ''),
            'external_owner_contact' => (string) ($row['external_owner_contact'] ?? $row['owner_phone'] ?? ''),
            'external_owner_address' => (string) ($row['external_owner_address'] ?? ''),
            'business_type' => $type,
            'business_type_label' => self::TYPE_LABELS[$type] ?? $type,
            'economic_type' => (string) ($row['economic_type'] ?? ''),
            'main_products' => $this->decodeProducts($row['main_products'] ?? ''),
            'business_scale' => (string) ($row['business_scale'] ?? ''),
            'is_ocop' => (int) ($row['is_ocop'] ?? 0) === 1,
            'ocop_product' => (string) ($row['ocop_product'] ?? ''),
            'ocop_star' => $row['ocop_star'] !== null && $row['ocop_star'] !== '' ? (int) $row['ocop_star'] : null,
            'food_safety_certified' => (int) ($row['food_safety_certified'] ?? 0) === 1,
            'food_safety_certificate_no' => (string) ($row['food_safety_certificate_no'] ?? ''),
            'food_safety_expired_date' => $row['food_safety_expired_date'] ?? null,
            'social_insurance' => (int) ($row['social_insurance'] ?? 0) === 1,
            'insured_workers' => (int) ($row['insured_workers'] ?? 0),
            'business_name' => (string) ($row['business_name'] ?? ''),
            'owner_name' => (string) ($row['owner_name'] ?? $row['external_owner_name'] ?? $row['head_citizen_name'] ?? ''),
            'production_sector' => (string) ($row['production_sector'] ?? ''),
            'business_sector' => (string) ($row['business_sector'] ?? ''),
            'sector_label' => $sector,
            'business_license' => (string) ($row['business_license'] ?? ''),
            'license_date' => $row['license_date'] ?? null,
            'license_place' => (string) ($row['license_place'] ?? ''),
            'tax_code' => (string) ($row['tax_code'] ?? ''),
            'start_date' => $row['start_date'] ?? null,
            'worker_count' => (int) ($row['worker_count'] ?? 0),
            'annual_revenue' => $row['annual_revenue'] ?? null,
            'phone' => (string) ($row['phone'] ?? $row['owner_phone'] ?? $row['external_owner_contact'] ?? $row['household_phone'] ?? ''),
            'email' => (string) ($row['email'] ?? ''),
            'address' => (string) ($row['address'] ?? $row['external_owner_address'] ?? $row['household_address'] ?? ''),
            'gps_source' => $gpsSource,
            'gps_source_label' => $gpsSource === 'activity' ? 'GPS riêng' : 'GPS hộ gia đình',
            'activity_latitude' => $activityLat !== null && $activityLat !== '' ? (float) $activityLat : null,
            'activity_longitude' => $activityLng !== null && $activityLng !== '' ? (float) $activityLng : null,
            'household_latitude' => ($row['household_latitude'] ?? null) !== null && ($row['household_latitude'] ?? '') !== '' ? (float) $row['household_latitude'] : null,
            'household_longitude' => ($row['household_longitude'] ?? null) !== null && ($row['household_longitude'] ?? '') !== '' ? (float) $row['household_longitude'] : null,
            'latitude' => $lat !== null && $lat !== '' ? (float) $lat : null,
            'longitude' => $lng !== null && $lng !== '' ? (float) $lng : null,
            'status' => (string) ($row['status'] ?? 'ACTIVE'),
            'status_label' => $this->statusLabel($row['status'] ?? 'ACTIVE'),
            'note' => (string) ($row['note'] ?? ''),
            'area_code' => (string) ($row['area_code'] ?? $row['household_area_code'] ?? ''),
            'member_count' => (int) ($row['member_count'] ?? 0),
            'created_at' => $row['created_at'] ?? null,
            'updated_at' => $row['updated_at'] ?? null,
        ];
    }

    public function files(int $businessId, string $kind = ''): array
    {
        $this->ensureSchema();
        $params = $this->withTenant(['id' => $businessId]);
        $where = 'hbf.household_business_id=:id AND hbf.status="ACTIVE" AND hb.status <> "DELETED" AND ' . $this->tenantWhere('hb', 'household_business') . ' AND ((hb.owner_type="LOCAL" AND h.id IS NOT NULL AND h.status <> "DELETED") OR hb.owner_type="EXTERNAL")';
        if ($kind !== '') { $where .= ' AND hbf.file_kind=:kind'; $params['kind'] = strtoupper($kind); }
        return array_map(fn($r) => $this->normalizeFile($r), $this->fetchAll("SELECT hbf.*, u.display_name AS uploaded_by_name, u.email AS uploaded_by_email FROM household_business_files hbf INNER JOIN household_business hb ON hb.id=hbf.household_business_id LEFT JOIN households h ON h.id=hb.household_id AND " . $this->tenantWhere('h', 'households') . " LEFT JOIN users u ON u.id=hbf.created_by WHERE $where ORDER BY hbf.created_at DESC, hbf.id DESC", $params));
    }

    public function file(int $fileId): ?array
    {
        $this->ensureSchema();
        $row = $this->fetchOne('SELECT hbf.*, hb.household_id FROM household_business_files hbf INNER JOIN household_business hb ON hb.id=hbf.household_business_id LEFT JOIN households h ON h.id=hb.household_id AND ' . $this->tenantWhere('h', 'households') . ' WHERE hbf.id=:id AND hbf.status="ACTIVE" AND hb.status <> "DELETED" AND ' . $this->tenantWhere('hb', 'household_business') . ' AND ((hb.owner_type="LOCAL" AND h.id IS NOT NULL AND h.status <> "DELETED") OR hb.owner_type="EXTERNAL")', $this->withTenant(['id' => $fileId]));
        return $row ? $this->normalizeFile($row) : null;
    }

    public function addFile(int $businessId, string $kind, string $category, array $stored, array $file, string $mime, int $userId): array
    {
        $this->ensureSchema();
        if (!$this->find($businessId)) throw new \RuntimeException('Không tìm thấy hồ sơ sản xuất/kinh doanh');
        $kind = strtoupper($kind) === 'IMAGE' ? 'IMAGE' : 'DOCUMENT';
        $category = $this->catalogValue($kind === 'IMAGE' ? 'image_category' : 'document_category', $category) ?: 'Khác';
        $id = $this->insert('INSERT INTO household_business_files (household_business_id,file_kind,category,original_name,stored_name,file_path,mime_type,file_size,created_by) VALUES (:business,:kind,:category,:original,:stored,:path,:mime,:size,:user)', ['business' => $businessId, 'kind' => $kind, 'category' => $category, 'original' => (string) ($file['name'] ?? ''), 'stored' => $stored['stored_name'], 'path' => $stored['file_path'], 'mime' => $mime, 'size' => (int) ($file['size'] ?? 0), 'user' => $userId]);
        return $this->file($id) ?: ['id' => $id];
    }

    public function deleteFile(int $fileId, int $userId): ?array
    {
        $this->ensureSchema();
        $before = $this->file($fileId);
        if (!$before) return null;
        $this->execute('UPDATE household_business_files SET status="DELETED", deleted_at=NOW(), deleted_by=:user WHERE id=:id', ['id' => $fileId, 'user' => $userId]);
        return $before;
    }

    private function normalizeFile(array $row): array
    {
        return ['id' => (int) $row['id'], 'household_business_id' => (int) $row['household_business_id'], 'file_kind' => (string) $row['file_kind'], 'category' => (string) $row['category'], 'original_name' => (string) $row['original_name'], 'stored_name' => (string) $row['stored_name'], 'file_path' => (string) $row['file_path'], 'mime_type' => (string) $row['mime_type'], 'file_size' => (int) $row['file_size'], 'created_at' => $row['created_at'] ?? null, 'created_by' => isset($row['created_by']) ? (int) $row['created_by'] : null, 'uploaded_by' => (string) ($row['uploaded_by_name'] ?? $row['uploaded_by_email'] ?? '')];
    }

    private function catalogValue(string $type, mixed $value): ?string
    {
        $text = $this->nullable($value);
        if ($text === null) return null;
        $row = $this->fetchOne('SELECT hbc.value FROM household_business_catalogs hbc WHERE hbc.catalog_type=:type AND hbc.value=:value AND hbc.status="ACTIVE"', ['type' => $type, 'value' => $text]);
        return $row ? (string) $row['value'] : $text;
    }

    private function products(mixed $value): array
    {
        if (is_string($value)) {
            $decoded = json_decode($value, true);
            $value = is_array($decoded) ? $decoded : preg_split('/[,;\n]+/u', $value);
        }
        if (!is_array($value)) $value = [];
        $items = [];
        foreach ($value as $item) { $text = trim((string) $item); if ($text !== '' && !in_array($text, $items, true)) $items[] = mb_substr($text, 0, 120); }
        return array_slice($items, 0, 30);
    }

    private function decodeProducts(mixed $value): array { return $this->products((string) $value); }
    private function boolValue(mixed $value): bool { return in_array(strtolower(trim((string) $value)), ['1','true','yes','on','co','có'], true); }

    private function table(string $title, array $headers, array $rows, array $filters): array
    {
        return ['title' => $title, 'headers' => $headers, 'rows' => $rows, 'filters' => $filters, 'totalRows' => count($rows), 'generatedAt' => date('c')];
    }

    private function businessType(mixed $value): string
    {
        $text = strtoupper(trim((string) $value));
        return match ($text) {
            'RESIDENT', 'HO_DAN', 'HODAN' => 'RESIDENT',
            'PRODUCTION', 'SAN_XUAT', 'HOSANXUAT' => 'PRODUCTION',
            'BUSINESS', 'KINH_DOANH', 'HOKINHDOANH' => 'BUSINESS',
            'BOTH', 'PRODUCTION_BUSINESS', 'SAN_XUAT_KINH_DOANH' => 'BOTH',
            default => '',
        };
    }

    private function statusLabel(mixed $value): string
    {
        return ['ACTIVE' => 'Đang hoạt động', 'INACTIVE' => 'Ngừng hoạt động', 'SUSPENDED' => 'Tạm ngừng', 'DELETED' => 'Đã xóa'][strtoupper((string) $value)] ?? (string) $value;
    }

    private function nullable(mixed $value): ?string
    {
        $text = trim((string) ($value ?? ''));
        return $text === '' ? null : $text;
    }

    private function dateOrNull(mixed $value): ?string
    {
        $text = trim((string) ($value ?? ''));
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $text) ? $text : null;
    }

    private function coordinateOrNull(mixed $value, float $min, float $max): ?float
    {
        if ($value === null || $value === '') return null;
        if (!is_numeric($value)) return null;
        $number = (float) $value;
        return $number >= $min && $number <= $max ? round($number, 8) : null;
    }
}
