<?php

namespace App\Models;

use App\Core\BaseModel;

final class PublicAsset extends BaseModel
{
    private const REQUIRED_SCHEMA = [
        'public_asset_types' => ['id','village_id','category','name','icon','sort_order','is_active','created_at','updated_at'],
        'public_assets' => ['id','village_id','asset_code','asset_name','type_id','type_name','category','area_code','campus_area','building_area','construction_year','operation_year','address','latitude','longitude','gps_accuracy','gps_updated_at','cover_photo_url','description','managing_unit','manager_name','manager_position','manager_phone','note','status','created_at','updated_at','created_by','updated_by','deleted_at','deleted_by'],
        'public_asset_inventory_groups' => ['id','village_id','name','parent_name','sort_order','is_active','created_at','updated_at'],
        'public_asset_inventory_items' => ['id','village_id','public_asset_id','inventory_code','item_name','group_id','group_name','quantity','estimated_value','unit','purchase_date','warranty_until','condition_status','start_use_date','location_in_asset','manager_name','manager_phone','maintenance_cycle','note','photo_url','status','created_at','updated_at','created_by','updated_by','deleted_at','deleted_by'],
        'public_asset_maintenance_schedules' => ['id','village_id','public_asset_id','inventory_item_id','maintenance_code','title','scheduled_date','completed_at','manager_name','cost','status','note','created_at','updated_at','created_by','updated_by','deleted_at','deleted_by'],
    ];

    private const REQUIRED_INDEXES = [
        'public_asset_types' => ['PRIMARY','uq_public_asset_types_name','idx_public_asset_types_category','idx_public_asset_types_active','idx_public_asset_types_village'],
        'public_assets' => ['PRIMARY','asset_code','idx_public_assets_type','idx_public_assets_area','idx_public_assets_campus_area','idx_public_assets_status','idx_public_assets_location','idx_public_assets_village'],
        'public_asset_inventory_groups' => ['PRIMARY','uq_public_asset_inventory_groups_name','idx_public_asset_inventory_groups_active','idx_public_asset_inventory_groups_parent','idx_public_asset_inventory_groups_village'],
        'public_asset_inventory_items' => ['PRIMARY','uq_public_asset_inventory_code','idx_public_asset_inventory_asset','idx_public_asset_inventory_group','idx_public_asset_inventory_condition','idx_public_asset_inventory_status','idx_public_asset_inventory_items_village'],
        'public_asset_maintenance_schedules' => ['PRIMARY','uq_public_asset_maintenance_code','idx_public_asset_maintenance_asset','idx_public_asset_maintenance_item','idx_public_asset_maintenance_status','idx_public_asset_maintenance_due','idx_public_asset_maintenance_schedules_village'],
    ];

    private const REQUIRED_FOREIGN_KEYS = [
        'public_assets' => [['fk_public_assets_type','type_id','public_asset_types','id']],
        'public_asset_inventory_items' => [
            ['fk_public_asset_inventory_asset','public_asset_id','public_assets','id'],
            ['fk_public_asset_inventory_group','group_id','public_asset_inventory_groups','id'],
        ],
        'public_asset_maintenance_schedules' => [
            ['fk_public_asset_maintenance_asset','public_asset_id','public_assets','id'],
            ['fk_public_asset_maintenance_item','inventory_item_id','public_asset_inventory_items','id'],
        ],
    ];

    private const REQUIRED_ASSET_TYPE_COUNT = 24;
    private const REQUIRED_INVENTORY_GROUP_COUNT = 33;

    public function ensureSchema(): void
    {
        $this->assertSchemaReady();
    }

    private function assertSchemaReady(): void
    {
        foreach (self::REQUIRED_SCHEMA as $table => $columns) {
            if (!$this->tableExists($table)) {
                throw new \RuntimeException('Public Assets schema is not provisioned: missing table ' . $table);
            }
            foreach ($columns as $column) {
                if (!$this->columnExists($table, $column)) {
                    throw new \RuntimeException('Public Assets schema is not provisioned: missing column ' . $table . '.' . $column);
                }
            }
            foreach (self::REQUIRED_INDEXES[$table] ?? [] as $index) {
                if (!$this->indexExists($table, $index)) {
                    throw new \RuntimeException('Public Assets schema is not provisioned: missing index ' . $table . '.' . $index);
                }
            }
        }

        foreach (self::REQUIRED_FOREIGN_KEYS as $table => $foreignKeys) {
            foreach ($foreignKeys as [$constraint, $column, $referencedTable, $referencedColumn]) {
                if (!$this->foreignKeyExists($table, $constraint, $column, $referencedTable, $referencedColumn)) {
                    throw new \RuntimeException('Public Assets schema is not provisioned: missing foreign key ' . $constraint);
                }
            }
        }

        $this->assertCatalogReady();
    }

    private function assertCatalogReady(): void
    {
        $missingTypes = $this->missingAssetTypeCatalogRows();
        if ($missingTypes !== []) {
            throw new \RuntimeException('Public Assets catalogs are not provisioned: missing asset types ' . implode(', ', $missingTypes));
        }

        $missingGroups = $this->missingInventoryGroupCatalogRows();
        if ($missingGroups !== []) {
            throw new \RuntimeException('Public Assets catalogs are not provisioned: missing inventory groups ' . implode(', ', $missingGroups));
        }
    }

    private function tableExists(string $table): bool
    {
        $row = $this->fetchOne('SELECT COUNT(*) AS total FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table', ['table' => $table]);
        return (int)($row['total'] ?? 0) > 0;
    }

    private function indexExists(string $table, string $index): bool
    {
        $row = $this->fetchOne('SELECT COUNT(*) AS total FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table AND INDEX_NAME = :index_name', ['table' => $table, 'index_name' => $index]);
        return (int)($row['total'] ?? 0) > 0;
    }

    private function foreignKeyExists(string $table, string $constraint, string $column, string $referencedTable, string $referencedColumn): bool
    {
        $row = $this->fetchOne('SELECT COUNT(*) AS total FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table AND CONSTRAINT_NAME = :constraint_name AND COLUMN_NAME = :column_name AND REFERENCED_TABLE_NAME = :referenced_table AND REFERENCED_COLUMN_NAME = :referenced_column', ['table' => $table, 'constraint_name' => $constraint, 'column_name' => $column, 'referenced_table' => $referencedTable, 'referenced_column' => $referencedColumn]);
        return (int)($row['total'] ?? 0) > 0;
    }

    private function missingAssetTypeCatalogRows(): array
    {
        $row = $this->fetchOne('SELECT COUNT(*) AS total FROM public_asset_types WHERE is_active=1');
        $total = (int)($row['total'] ?? 0);
        return $total >= self::REQUIRED_ASSET_TYPE_COUNT ? [] : [(string)self::REQUIRED_ASSET_TYPE_COUNT . ' asset types required, found ' . $total];
    }

    private function missingInventoryGroupCatalogRows(): array
    {
        $row = $this->fetchOne('SELECT COUNT(*) AS total FROM public_asset_inventory_groups WHERE is_active=1');
        $total = (int)($row['total'] ?? 0);
        return $total >= self::REQUIRED_INVENTORY_GROUP_COUNT ? [] : [(string)self::REQUIRED_INVENTORY_GROUP_COUNT . ' inventory groups required, found ' . $total];
    }

    public function catalogs(): array
    {
        $this->ensureSchema();
        $types = $this->fetchAll('SELECT id, category, name, icon FROM public_asset_types WHERE is_active=1 ORDER BY sort_order ASC, category ASC, name ASC');
        $areas = $this->fetchAll('SELECT DISTINCT area_code FROM public_assets WHERE status <> "DELETED" AND ' . $this->tenantWhere('public_assets') . ' AND area_code IS NOT NULL AND area_code <> "" ORDER BY area_code ASC', $this->withTenant());
        return [
            'types' => array_map(fn($r) => ['value' => (string)$r['id'], 'label' => (string)$r['name'], 'category' => (string)$r['category'], 'icon' => (string)$r['icon']], $types),
            'areas' => array_map(fn($r) => ['value' => (string)$r['area_code'], 'label' => (string)$r['area_code']], $areas),
            'statuses' => $this->pairs($this->statuses()),
        ];
    }

    public function inventoryCatalogs(): array
    {
        $this->ensureSchema();
        $groups = $this->fetchAll('SELECT id, name, parent_name FROM public_asset_inventory_groups WHERE is_active=1 ORDER BY sort_order ASC, name ASC');
        return [
            'groups' => array_map(fn($r) => ['value' => (string)$r['id'], 'label' => (string)$r['name'], 'parent' => (string)($r['parent_name'] ?? '')], $groups),
            'conditions' => $this->pairs($this->inventoryStatuses()),
            'maintenance_statuses' => $this->pairs($this->maintenanceStatuses()),
            'units' => array_map(fn($v) => ['value' => $v, 'label' => $v], ['cái', 'bộ', 'chiếc', 'máy', 'm²', 'm', 'hộp', 'bình']),
        ];
    }

    public function paginate(array $filters): array
    {
        $this->ensureSchema();
        [$page, $pageSize, $offset] = $this->page((int)($filters['page'] ?? 1), (int)($filters['pageSize'] ?? 20));
        [$where, $params, $order] = $this->where($filters);
        $total = (int)(($this->fetchOne("SELECT COUNT(*) AS total FROM public_assets pa LEFT JOIN public_asset_types pat ON pat.id=pa.type_id $where", $params) ?: [])['total'] ?? 0);
        $rows = $this->assetRows($where, $params, $order, " LIMIT $pageSize OFFSET $offset");
        return $this->paginated(array_map(fn($r) => $this->normalize($r), $rows), $page, $pageSize, $total);
    }

    private function assetRows(string $where, array $params, string $order, string $limit = ''): array
    {
        return $this->fetchAll("SELECT pa.*, COALESCE(pat.name, pa.type_name) AS resolved_type_name, COALESCE(pat.category, pa.category) AS resolved_category, pat.icon AS type_icon FROM public_assets pa LEFT JOIN public_asset_types pat ON pat.id=pa.type_id $where $order$limit", $params);
    }

    public function find(int $id): ?array
    {
        $this->ensureSchema();
        $row = $this->fetchOne('SELECT pa.*, COALESCE(pat.name, pa.type_name) AS resolved_type_name, COALESCE(pat.category, pa.category) AS resolved_category, pat.icon AS type_icon FROM public_assets pa LEFT JOIN public_asset_types pat ON pat.id=pa.type_id WHERE pa.id=:id AND pa.status <> "DELETED" AND ' . $this->tenantWhere('pa', 'public_assets'), $this->withTenant(['id' => $id]));
        return $row ? $this->normalize($row) : null;
    }

    public function upsert(array $data, int $userId, ?int $id = null): array
    {
        $this->ensureSchema();
        $existing = $id ? $this->find($id) : null;
        if ($id && !$existing) throw new \RuntimeException($this->u('Kh\u00f4ng t\u00ecm th\u1ea5y c\u00f4ng tr\u00ecnh'));
        $params = $this->params($data, $userId);
        if ($id) {
            $params['cover_photo_url'] = $this->coverPhotoPath($id);
        }
        if ($id) {
            $params['id'] = $id;
            $this->execute('UPDATE public_assets SET asset_name=:asset_name, type_id=:type_id, type_name=:type_name, category=:category, area_code=:area_code, campus_area=:campus_area, building_area=:building_area, construction_year=:construction_year, operation_year=:operation_year, address=:address, latitude=:latitude, longitude=:longitude, gps_accuracy=:gps_accuracy, gps_updated_at=:gps_updated_at, cover_photo_url=:cover_photo_url, description=:description, managing_unit=:managing_unit, manager_name=:manager_name, manager_position=:manager_position, manager_phone=:manager_phone, note=:note, status=:status, updated_by=:updated_by WHERE id=:id AND ' . $this->tenantWhere('public_assets'), $this->withTenant($params));
            return $this->find($id);
        }
        $params['asset_code'] = $this->nextCode();
        $columns = ['asset_code', 'asset_name', 'type_id', 'type_name', 'category', 'area_code', 'campus_area', 'building_area', 'construction_year', 'operation_year', 'address', 'latitude', 'longitude', 'gps_accuracy', 'gps_updated_at', 'cover_photo_url', 'description', 'managing_unit', 'manager_name', 'manager_position', 'manager_phone', 'note', 'status', 'created_by', 'updated_by'];
        $this->addTenantInsert('public_assets', $columns, $params);
        $newId = $this->insert('INSERT INTO public_assets (' . implode(',', $columns) . ') VALUES (:' . implode(', :', $columns) . ')', $params);
        return $this->find($newId);
    }

    public function softDelete(int $id, int $userId): void
    {
        $this->ensureSchema();
        if (!$this->find($id)) throw new \RuntimeException($this->u('Kh\u00f4ng t\u00ecm th\u1ea5y c\u00f4ng tr\u00ecnh'));
        $this->execute('UPDATE public_assets SET status="DELETED", deleted_at=NOW(), deleted_by=:deleted_by, updated_by=:updated_by WHERE id=:id AND ' . $this->tenantWhere('public_assets'), $this->withTenant(['id' => $id, 'deleted_by' => $userId, 'updated_by' => $userId]));
    }

    public function dashboard(array $filters = []): array
    {
        $this->ensureSchema();
        [$where, $params] = $this->where($filters, false);
        $metrics = $this->fetchOne("SELECT COUNT(*) AS total_assets, COALESCE(SUM(pa.status='ACTIVE'),0) AS active_assets, COALESCE(SUM(pa.status='REPAIRING'),0) AS repairing_assets, COALESCE(SUM(pa.status='SUSPENDED'),0) AS suspended_assets, COALESCE(SUM(pa.status='INACTIVE'),0) AS inactive_assets, COALESCE(SUM(pa.latitude IS NOT NULL AND pa.longitude IS NOT NULL),0) AS located_assets, COALESCE(SUM(pa.campus_area),0) AS total_campus_area, COALESCE(SUM(pa.building_area),0) AS total_building_area FROM public_assets pa LEFT JOIN public_asset_types pat ON pat.id=pa.type_id $where", $params) ?: [];
        return [
            'metrics' => array_map('floatval', $metrics),
            'charts' => [
                'types' => $this->fetchAll("SELECT COALESCE(pat.name, pa.type_name, :unknown) AS label, COUNT(*) AS value FROM public_assets pa LEFT JOIN public_asset_types pat ON pat.id=pa.type_id $where GROUP BY label ORDER BY value DESC LIMIT 12", $params + ['unknown' => $this->u('Ch\u01b0a c\u1eadp nh\u1eadt')]),
                'statuses' => $this->fetchAll("SELECT pa.status AS label, COUNT(*) AS value FROM public_assets pa LEFT JOIN public_asset_types pat ON pat.id=pa.type_id $where GROUP BY pa.status ORDER BY value DESC", $params),
                'areas' => $this->fetchAll("SELECT COALESCE(NULLIF(pa.area_code,''), :unknown) AS label, COUNT(*) AS value FROM public_assets pa LEFT JOIN public_asset_types pat ON pat.id=pa.type_id $where GROUP BY label ORDER BY value DESC LIMIT 12", $params + ['unknown' => $this->u('Ch\u01b0a c\u1eadp nh\u1eadt')]),
                'area_by_type' => $this->fetchAll("SELECT COALESCE(pat.name, pa.type_name, :unknown) AS label, COUNT(*) AS value, COALESCE(SUM(pa.campus_area),0) AS campus_area, COALESCE(SUM(pa.building_area),0) AS building_area FROM public_assets pa LEFT JOIN public_asset_types pat ON pat.id=pa.type_id $where GROUP BY label HAVING campus_area > 0 OR building_area > 0 ORDER BY campus_area DESC LIMIT 12", $params + ['unknown' => $this->u('Ch\u01b0a c\u1eadp nh\u1eadt')]),
                'area_by_category' => $this->fetchAll("SELECT COALESCE(pat.category, pa.category, :unknown) AS label, COUNT(*) AS value, COALESCE(SUM(pa.campus_area),0) AS campus_area, COALESCE(SUM(pa.building_area),0) AS building_area FROM public_assets pa LEFT JOIN public_asset_types pat ON pat.id=pa.type_id $where GROUP BY label HAVING campus_area > 0 OR building_area > 0 ORDER BY campus_area DESC LIMIT 12", $params + ['unknown' => $this->u('Ch\u01b0a c\u1eadp nh\u1eadt')]),
            ],
        ];
    }

    public function gisFeatures(array $filters = []): array
    {
        $filters['located'] = '1';
        $filters['page'] = 1;
        $filters['pageSize'] = 2000;
        return $this->paginate($filters)['items'];
    }

    public function report(string $mode, array $filters = []): array
    {
        if ($mode === 'missing_gps') $filters['located'] = '0';
        if ($mode === 'located') $filters['located'] = '1';

        if ($mode === 'inventory') {
            return $this->inventoryReport($filters);
        }

        $this->ensureSchema();
        [$where, $params, $order] = $this->where($filters);
        $rows = array_map(fn($r) => $this->normalize($r), $this->assetRows($where, $params, $order));
        $title = match ($mode) {
            'missing_gps' => $this->u('Danh s\u00e1ch c\u00f4ng tr\u00ecnh ch\u01b0a c\u00f3 GPS'),
            'located' => $this->u('Danh s\u00e1ch c\u00f4ng tr\u00ecnh \u0111\u00e3 \u0111\u1ecbnh v\u1ecb GPS'),
            default => $this->u('Danh s\u00e1ch c\u00f4ng tr\u00ecnh c\u00f4ng c\u1ed9ng'),
        };

        $report = $this->table($title, [
            'STT',
            $this->u('M\u00e3 c\u00f4ng tr\u00ecnh'),
            $this->u('T\u00ean c\u00f4ng tr\u00ecnh'),
            $this->u('Lo\u1ea1i'),
            $this->u('Nh\u00f3m'),
            $this->u('Khu v\u1ef1c'),
            $this->u('\u0110\u1ecba ch\u1ec9'),
            'Diện tích khuôn viên (m²)',
            'Diện tích xây dựng (m²)',
            $this->u('GPS'),
            $this->u('\u0110\u01a1n v\u1ecb qu\u1ea3n l\u00fd'),
            $this->u('Ng\u01b0\u1eddi qu\u1ea3n l\u00fd'),
            $this->u('Tr\u1ea1ng th\u00e1i'),
        ], array_map(fn($row, $index) => [
            $index + 1,
            $row['asset_code'],
            $row['asset_name'],
            $row['type_name'],
            $row['category'],
            $row['area_code'],
            $row['address'],
            $row['campus_area'],
            $row['building_area'],
            $this->gpsReportText($row),
            $row['managing_unit'],
            trim((string)($row['manager_name'] ?? '') . (($row['manager_phone'] ?? '') !== '' ? ' - ' . $row['manager_phone'] : '')),
            $row['status_label'],
        ], $rows, array_keys($rows)), $filters);
        $report['orientation'] = 'landscape';
        $report['columnWidths'] = [8,18,30,22,22,14,34,18,18,26,28,30,19];
        if ($rows) {
            $total = array_fill(0, count($report['headers']), '');
            $total[2] = 'Tổng cộng ('.count($rows).' công trình)';
            foreach ([7=>'campus_area',8=>'building_area'] as $index=>$field) {
                $values = array_filter(array_column($rows, $field), fn($value)=>$value !== null);
                if ($values) $total[$index] = round(array_sum($values), 2);
            }
            $report['rows'][] = $total;
        }
        return $report;
    }

    public function inventoryList(int $assetId): array
    {
        $this->ensureSchema();
        $asset = $this->find($assetId);
        if (!$asset) throw new \RuntimeException($this->u('Kh\u00f4ng t\u00ecm th\u1ea5y c\u00f4ng tr\u00ecnh'));
        if (!$this->inventoryAllowed($asset)) {
            return [
                'enabled' => false,
                'message' => $this->u('Kh\u00f4ng \u00e1p d\u1ee5ng ki\u1ec3m k\u00ea t\u00e0i s\u1ea3n cho c\u01a1 s\u1edf t\u00f4n gi\u00e1o, t\u00edn ng\u01b0\u1ee1ng'),
                'items' => [],
                'summary' => $this->inventorySummary([]),
            ];
        }
        $rows = $this->fetchAll('SELECT pii.*, pig.name AS resolved_group_name, pig.parent_name FROM public_asset_inventory_items pii LEFT JOIN public_asset_inventory_groups pig ON pig.id=pii.group_id WHERE pii.public_asset_id=:id AND pii.status <> "DELETED" AND ' . $this->tenantWhere('pii', 'public_asset_inventory_items') . ' ORDER BY pii.item_name ASC, pii.id DESC', $this->withTenant(['id' => $assetId]));
        $items = array_map(fn($r) => $this->normalizeInventoryItem($r), $rows);
        return ['enabled' => true, 'items' => $items, 'summary' => $this->inventorySummary($items)];
    }

    public function inventoryDashboard(array $filters = []): array
    {
        $this->ensureSchema();
        $rows = $this->fetchAll('SELECT pii.*, COALESCE(pig.name, pii.group_name) AS resolved_group_name, pa.asset_name FROM public_asset_inventory_items pii INNER JOIN public_assets pa ON pa.id=pii.public_asset_id LEFT JOIN public_asset_inventory_groups pig ON pig.id=pii.group_id WHERE pii.status <> "DELETED" AND pa.status <> "DELETED" AND ' . $this->tenantWhere('pii', 'public_asset_inventory_items') . ' AND ' . $this->tenantWhere('pa', 'public_assets') . ' ORDER BY pii.id DESC', $this->withTenant());
        $items = array_map(fn($r) => $this->normalizeInventoryItem($r), $rows);
        return $this->inventorySummary($items);
    }

    public function findInventoryItem(int $assetId, int $itemId): ?array
    {
        $this->ensureSchema();
        $row = $this->fetchOne('SELECT pii.*, pig.name AS resolved_group_name, pig.parent_name FROM public_asset_inventory_items pii LEFT JOIN public_asset_inventory_groups pig ON pig.id=pii.group_id WHERE pii.public_asset_id=:asset_id AND pii.id=:id AND pii.status <> "DELETED" AND ' . $this->tenantWhere('pii', 'public_asset_inventory_items'), $this->withTenant(['asset_id' => $assetId, 'id' => $itemId]));
        return $row ? $this->normalizeInventoryItem($row) : null;
    }

    public function upsertInventoryItem(int $assetId, array $data, int $userId, ?int $itemId = null): array
    {
        $this->assertInventoryAllowed($assetId);
        $existing = $itemId ? $this->findInventoryItem($assetId, $itemId) : null;
        if ($itemId && !$existing) throw new \RuntimeException($this->u('Kh\u00f4ng t\u00ecm th\u1ea5y t\u00e0i s\u1ea3n ki\u1ec3m k\u00ea'));
        $params = $this->inventoryParams($assetId, $data, $userId, $existing);
        if ($itemId) {
            $params['id'] = $itemId;
            $this->execute('UPDATE public_asset_inventory_items SET inventory_code=:inventory_code, item_name=:item_name, group_id=:group_id, group_name=:group_name, quantity=:quantity, estimated_value=:estimated_value, unit=:unit, purchase_date=:purchase_date, warranty_until=:warranty_until, condition_status=:condition_status, start_use_date=:start_use_date, location_in_asset=:location_in_asset, manager_name=:manager_name, manager_phone=:manager_phone, maintenance_cycle=:maintenance_cycle, note=:note, photo_url=:photo_url, updated_by=:updated_by WHERE id=:id AND public_asset_id=:public_asset_id AND status <> "DELETED" AND ' . $this->tenantWhere('public_asset_inventory_items'), $this->withTenant($params));
            return $this->findInventoryItem($assetId, $itemId);
        }
        $columns = ['public_asset_id', 'inventory_code', 'item_name', 'group_id', 'group_name', 'quantity', 'estimated_value', 'unit', 'purchase_date', 'warranty_until', 'condition_status', 'start_use_date', 'location_in_asset', 'manager_name', 'manager_phone', 'maintenance_cycle', 'note', 'photo_url', 'created_by', 'updated_by'];
        $this->addTenantInsert('public_asset_inventory_items', $columns, $params);
        $id = $this->insert('INSERT INTO public_asset_inventory_items (' . implode(',', $columns) . ') VALUES (:' . implode(', :', $columns) . ')', $params);
        return $this->findInventoryItem($assetId, $id);
    }

    public function softDeleteInventoryItem(int $assetId, int $itemId, int $userId): void
    {
        $this->assertInventoryAllowed($assetId);
        if (!$this->findInventoryItem($assetId, $itemId)) throw new \RuntimeException($this->u('Kh\u00f4ng t\u00ecm th\u1ea5y t\u00e0i s\u1ea3n ki\u1ec3m k\u00ea'));
        $this->execute('UPDATE public_asset_inventory_items SET status="DELETED", deleted_at=NOW(), deleted_by=:user, updated_by=:user WHERE public_asset_id=:asset_id AND id=:id AND ' . $this->tenantWhere('public_asset_inventory_items'), $this->withTenant(['asset_id' => $assetId, 'id' => $itemId, 'user' => $userId]));
    }

    public function setInventoryPhoto(int $assetId, int $itemId, ?string $url, int $userId): ?array
    {
        $this->assertInventoryAllowed($assetId);
        $this->execute('UPDATE public_asset_inventory_items SET photo_url=:url, updated_by=:user WHERE public_asset_id=:asset_id AND id=:id AND status <> "DELETED" AND ' . $this->tenantWhere('public_asset_inventory_items'), $this->withTenant(['asset_id' => $assetId, 'id' => $itemId, 'url' => $this->storedUploadPath((string)$url), 'user' => $userId]));
        return $this->findInventoryItem($assetId, $itemId);
    }

    public function inventoryPhotoPath(int $assetId, int $itemId): ?string
    {
        $row = $this->fetchOne('SELECT photo_url FROM public_asset_inventory_items WHERE public_asset_id=:asset_id AND id=:id AND status <> "DELETED" AND ' . $this->tenantWhere('public_asset_inventory_items'), $this->withTenant(['asset_id' => $assetId, 'id' => $itemId]));
        $rawPath = $row ? (string)($row['photo_url'] ?? '') : '';
        $path = $this->storedUploadPath($rawPath);
        if ($rawPath !== '' && $this->isInventoryPhotoApiPath($rawPath, $assetId, $itemId)) {
            $recovered = $this->latestUploadPathFromAudit('inventory_upload_photo', (string)$itemId);
            if ($recovered) {
                return $recovered;
            }
        }
        return $path ?: null;
    }

    public function maintenanceList(int $assetId): array
    {
        $this->assertInventoryAllowed($assetId);
        $rows = $this->fetchAll('SELECT pams.*, pii.inventory_code, pii.item_name FROM public_asset_maintenance_schedules pams LEFT JOIN public_asset_inventory_items pii ON pii.id=pams.inventory_item_id WHERE pams.public_asset_id=:id AND pams.deleted_at IS NULL AND ' . $this->tenantWhere('pams', 'public_asset_maintenance_schedules') . ' AND (pii.id IS NULL OR ' . $this->tenantWhere('pii', 'public_asset_inventory_items') . ') ORDER BY pams.scheduled_date ASC, pams.id DESC', $this->withTenant(['id' => $assetId]));
        $items = array_map(fn($r) => $this->normalizeMaintenance($r), $rows);
        return ['items' => $items, 'summary' => $this->maintenanceSummary($items)];
    }

    public function findMaintenance(int $assetId, int $maintenanceId): ?array
    {
        $this->ensureSchema();
        $row = $this->fetchOne('SELECT pams.*, pii.inventory_code, pii.item_name FROM public_asset_maintenance_schedules pams LEFT JOIN public_asset_inventory_items pii ON pii.id=pams.inventory_item_id WHERE pams.public_asset_id=:asset_id AND pams.id=:id AND pams.deleted_at IS NULL AND ' . $this->tenantWhere('pams', 'public_asset_maintenance_schedules') . ' AND (pii.id IS NULL OR ' . $this->tenantWhere('pii', 'public_asset_inventory_items') . ')', $this->withTenant(['asset_id' => $assetId, 'id' => $maintenanceId]));
        return $row ? $this->normalizeMaintenance($row) : null;
    }

    public function upsertMaintenance(int $assetId, array $data, int $userId, ?int $maintenanceId = null): array
    {
        $this->assertInventoryAllowed($assetId);
        $existing = $maintenanceId ? $this->findMaintenance($assetId, $maintenanceId) : null;
        if ($maintenanceId && !$existing) throw new \RuntimeException($this->u('Kh\u00f4ng t\u00ecm th\u1ea5y l\u1ecbch b\u1ea3o tr\u00ec'));
        $params = $this->maintenanceParams($assetId, $data, $userId, $existing);
        if ($maintenanceId) {
            $params['id'] = $maintenanceId;
            $this->execute('UPDATE public_asset_maintenance_schedules SET inventory_item_id=:inventory_item_id, maintenance_code=:maintenance_code, title=:title, scheduled_date=:scheduled_date, completed_at=:completed_at, manager_name=:manager_name, cost=:cost, status=:status, note=:note, updated_by=:updated_by WHERE id=:id AND public_asset_id=:public_asset_id AND deleted_at IS NULL AND ' . $this->tenantWhere('public_asset_maintenance_schedules'), $this->withTenant($params));
            return $this->findMaintenance($assetId, $maintenanceId);
        }
        $columns = ['public_asset_id', 'inventory_item_id', 'maintenance_code', 'title', 'scheduled_date', 'completed_at', 'manager_name', 'cost', 'status', 'note', 'created_by', 'updated_by'];
        $this->addTenantInsert('public_asset_maintenance_schedules', $columns, $params);
        $id = $this->insert('INSERT INTO public_asset_maintenance_schedules (' . implode(',', $columns) . ') VALUES (:' . implode(', :', $columns) . ')', $params);
        return $this->findMaintenance($assetId, $id);
    }

    public function softDeleteMaintenance(int $assetId, int $maintenanceId, int $userId): void
    {
        $this->assertInventoryAllowed($assetId);
        if (!$this->findMaintenance($assetId, $maintenanceId)) throw new \RuntimeException($this->u('Kh\u00f4ng t\u00ecm th\u1ea5y l\u1ecbch b\u1ea3o tr\u00ec'));
        $this->execute('UPDATE public_asset_maintenance_schedules SET deleted_at=NOW(), deleted_by=:user, updated_by=:user WHERE public_asset_id=:asset_id AND id=:id AND ' . $this->tenantWhere('public_asset_maintenance_schedules'), $this->withTenant(['asset_id' => $assetId, 'id' => $maintenanceId, 'user' => $userId]));
    }

    private function where(array $filters, bool $withOrder = true): array
    {
        $where = ['pa.status <> "DELETED"', $this->tenantWhere('pa', 'public_assets')];
        $params = $this->withTenant();
        $search = trim((string)($filters['search'] ?? $filters['q'] ?? ''));
        if ($search !== '') {
            $kw = '%' . mb_strtolower($search, 'UTF-8') . '%';
            $where[] = '(LOWER(pa.asset_code) LIKE :q_asset_code OR LOWER(pa.asset_name) LIKE :q_asset_name OR LOWER(pa.address) LIKE :q_address OR LOWER(pa.manager_name) LIKE :q_manager_name OR LOWER(pa.managing_unit) LIKE :q_managing_unit)';
            foreach (['q_asset_code', 'q_asset_name', 'q_address', 'q_manager_name', 'q_managing_unit'] as $key) {
                $params[$key] = $kw;
            }
        }
        foreach (['type_id' => 'pa.type_id', 'area_code' => 'pa.area_code', 'status' => 'pa.status'] as $key => $column) {
            $value = trim((string)($filters[$key] ?? ''));
            if ($value !== '') { $where[] = "$column = :$key"; $params[$key] = $value; }
        }
        $located = trim((string)($filters['located'] ?? ''));
        if ($located === '1') $where[] = 'pa.latitude IS NOT NULL AND pa.longitude IS NOT NULL';
        if ($located === '0') $where[] = '(pa.latitude IS NULL OR pa.longitude IS NULL)';
        foreach (['area_min' => ['pa.campus_area', '>='], 'area_max' => ['pa.campus_area', '<=']] as $key => $rule) {
            $value = trim((string)($filters[$key] ?? ''));
            if ($value !== '' && is_numeric(str_replace(',', '.', $value))) {
                $where[] = $rule[0] . ' ' . $rule[1] . ' :' . $key;
                $params[$key] = (float)str_replace(',', '.', $value);
            }
        }
        $sortMap = ['asset_code' => 'pa.asset_code', 'asset_name' => 'pa.asset_name', 'type_name' => 'resolved_type_name', 'area_code' => 'pa.area_code', 'managing_unit' => 'pa.managing_unit', 'manager_name' => 'pa.manager_name', 'status' => 'pa.status', 'campus_area' => 'pa.campus_area', 'building_area' => 'pa.building_area', 'updated_at' => 'COALESCE(pa.updated_at,pa.created_at)'];
        $result = ['WHERE ' . implode(' AND ', $where), $params];
        if ($withOrder) $result[] = $this->listOrder($filters, $sortMap, 'asset_code', 'ASC', ['pa.id ASC']);
        return $result;
    }

    private function params(array $data, int $userId): array
    {
        $name = trim((string)($data['asset_name'] ?? $data['name'] ?? ''));
        if ($name === '') throw new \RuntimeException($this->u('T\u00ean c\u00f4ng tr\u00ecnh l\u00e0 b\u1eaft bu\u1ed9c'));
        $typeId = (int)($data['type_id'] ?? $data['typeId'] ?? 0);
        $type = $typeId > 0 ? $this->fetchOne('SELECT id, name, category FROM public_asset_types WHERE id=:id AND is_active=1', ['id' => $typeId]) : null;
        $status = strtoupper(trim((string)($data['status'] ?? 'ACTIVE')));
        if (!isset($this->statuses()[$status]) || $status === 'DELETED') $status = 'ACTIVE';
        return [
            'asset_name' => $name,
            'type_id' => $type ? (int)$type['id'] : null,
            'type_name' => $type ? (string)$type['name'] : $this->nullable($data['type_name'] ?? $data['typeName'] ?? ''),
            'category' => $type ? (string)$type['category'] : $this->nullable($data['category'] ?? ''),
            'area_code' => $this->nullable($data['area_code'] ?? $data['areaCode'] ?? ''),
            'campus_area' => $this->positiveNumber($data['campus_area'] ?? $data['campusArea'] ?? null, true, $this->u('Di\u1ec7n t\u00edch khu\u00f4n vi\u00ean ph\u1ea3i l\u00e0 s\u1ed1 d\u01b0\u01a1ng')),
            'building_area' => $this->positiveNumber($data['building_area'] ?? $data['buildingArea'] ?? null, false, $this->u('Di\u1ec7n t\u00edch x\u00e2y d\u1ef1ng ph\u1ea3i l\u00e0 s\u1ed1 d\u01b0\u01a1ng')),
            'construction_year' => $this->year($data['construction_year'] ?? $data['constructionYear'] ?? null, false, $this->u('N\u0103m x\u00e2y d\u1ef1ng kh\u00f4ng h\u1ee3p l\u1ec7')),
            'operation_year' => $this->year($data['operation_year'] ?? $data['operationYear'] ?? null, false, $this->u('N\u0103m \u0111\u01b0a v\u00e0o s\u1eed d\u1ee5ng kh\u00f4ng h\u1ee3p l\u1ec7')),
            'address' => $this->nullable($data['address'] ?? ''),
            'latitude' => $latitude = $this->coord($data['latitude'] ?? null),
            'longitude' => $longitude = $this->coord($data['longitude'] ?? null),
            'gps_accuracy' => $this->nullableNumber($data['gps_accuracy'] ?? $data['gpsAccuracy'] ?? null),
            'gps_updated_at' => ($latitude !== null && $longitude !== null) ? date('Y-m-d H:i:s') : null,
            'cover_photo_url' => null,
            'description' => $this->nullable($data['description'] ?? ''),
            'managing_unit' => $this->nullable($data['managing_unit'] ?? $data['managingUnit'] ?? ''),
            'manager_name' => $this->nullable($data['manager_name'] ?? $data['managerName'] ?? ''),
            'manager_position' => $this->nullable($data['manager_position'] ?? $data['managerPosition'] ?? ''),
            'manager_phone' => $this->nullable($data['manager_phone'] ?? $data['managerPhone'] ?? ''),
            'note' => $this->nullable($data['note'] ?? ''),
            'status' => $status,
            'created_by' => $userId,
            'updated_by' => $userId,
        ];
    }

    private function normalize(array $row): array
    {
        $status = (string)($row['status'] ?? 'ACTIVE');
        return [
            'id' => (int)$row['id'],
            'asset_code' => (string)$row['asset_code'],
            'asset_name' => (string)$row['asset_name'],
            'type_id' => $row['type_id'] !== null ? (int)$row['type_id'] : null,
            'type_name' => (string)($row['resolved_type_name'] ?? $row['type_name'] ?? ''),
            'category' => (string)($row['resolved_category'] ?? $row['category'] ?? ''),
            'type_icon' => (string)($row['type_icon'] ?? 'fa-building-columns'),
            'area_code' => (string)($row['area_code'] ?? ''),
            'campus_area' => $row['campus_area'] !== null && $row['campus_area'] !== '' ? (float)$row['campus_area'] : null,
            'building_area' => $row['building_area'] !== null && $row['building_area'] !== '' ? (float)$row['building_area'] : null,
            'construction_year' => $row['construction_year'] !== null ? (int)$row['construction_year'] : null,
            'operation_year' => $row['operation_year'] !== null ? (int)$row['operation_year'] : null,
            'address' => (string)($row['address'] ?? ''),
            'latitude' => $row['latitude'] !== null && $row['latitude'] !== '' ? (float)$row['latitude'] : null,
            'longitude' => $row['longitude'] !== null && $row['longitude'] !== '' ? (float)$row['longitude'] : null,
            'gps_accuracy' => $row['gps_accuracy'] !== null ? (float)$row['gps_accuracy'] : null,
            'gps_updated_at' => $row['gps_updated_at'] ?? null,
            'cover_photo_url' => $this->coverPhotoUrl($row),
            'description' => (string)($row['description'] ?? ''),
            'managing_unit' => (string)($row['managing_unit'] ?? ''),
            'manager_name' => (string)($row['manager_name'] ?? ''),
            'manager_position' => (string)($row['manager_position'] ?? ''),
            'manager_phone' => (string)($row['manager_phone'] ?? ''),
            'note' => (string)($row['note'] ?? ''),
            'status' => $status,
            'status_label' => $this->statuses()[$status] ?? $status,
            'inventory_enabled' => $this->inventoryAllowed($row),
            'inventory_allowed' => $this->inventoryAllowed($row),
            'created_at' => $row['created_at'] ?? null,
            'updated_at' => $row['updated_at'] ?? null,
        ];
    }

    private function seedTypes(): void
    {
        $items = [
            ['Hành chính','Trụ sở thôn','fa-landmark'], ['Hành chính','Nhà văn hóa','fa-building-columns'], ['Hành chính','Nhà sinh hoạt cộng đồng','fa-people-roof'],
            ['Giáo dục','Trường học','fa-school'], ['Giáo dục','Điểm trường','fa-chalkboard-user'], ['Giáo dục','Nhà trẻ','fa-child-reaching'],
            ['Y tế','Trạm y tế','fa-kit-medical'],
            ['Tôn giáo, tín ngưỡng','Đình','fa-place-of-worship'], ['Tôn giáo, tín ngưỡng','Chùa','fa-vihara'], ['Tôn giáo, tín ngưỡng','Đền','fa-gopuram'], ['Tôn giáo, tín ngưỡng','Miếu','fa-place-of-worship'], ['Tôn giáo, tín ngưỡng','Nhà thờ','fa-church'], ['Tôn giáo, tín ngưỡng','Điểm sinh hoạt tôn giáo','fa-hands-praying'],
            ['Văn hóa - Thể thao','Sân bóng','fa-futbol'], ['Văn hóa - Thể thao','Sân chơi','fa-children'], ['Văn hóa - Thể thao','Khu thể thao','fa-dumbbell'],
            ['Hạ tầng','Cầu','fa-road-bridge'], ['Hạ tầng','Đường','fa-road'], ['Hạ tầng','Trạm điện','fa-bolt'], ['Hạ tầng','Trạm bơm','fa-faucet-drip'], ['Hạ tầng','Hồ chứa nước','fa-water'], ['Hạ tầng','Công trình thủy lợi','fa-person-digging'],
            ['Môi trường','Điểm tập kết rác','fa-recycle'], ['Môi trường','Nhà vệ sinh công cộng','fa-restroom'],
        ];
        $order = 10;
        foreach ($items as [$category, $name, $icon]) {
            if ($this->missingAssetTypeCatalogRows()) throw new \RuntimeException('Public Assets catalog is incomplete. Run provisioning or explicit migration.');
            $order += 10;
        }
    }

    private function nextCode(): string { $row = $this->fetchOne('SELECT MAX(id) AS max_id FROM public_assets WHERE ' . $this->tenantWhere('public_assets'), $this->withTenant()); return 'CT-' . str_pad((string)(((int)($row['max_id'] ?? 0)) + 1), 5, '0', STR_PAD_LEFT); }
    private function seedInventoryGroups(): void
    {
        $items = [
            ['Nội thất', 'Nội thất'], ['Bàn', 'Nội thất'], ['Ghế', 'Nội thất'], ['Tủ', 'Nội thất'], ['Kệ', 'Nội thất'],
            ['Thiết bị điện', 'Thiết bị điện'], ['Quạt', 'Thiết bị điện'], ['Điều hòa', 'Thiết bị điện'], ['Đèn', 'Thiết bị điện'], ['Bình nóng lạnh', 'Thiết bị điện'],
            ['Thiết bị điện tử', 'Thiết bị điện tử'], ['Điện tử', 'Thiết bị điện tử'], ['Máy tính', 'Thiết bị điện tử'], ['Máy in', 'Thiết bị điện tử'], ['Máy chiếu', 'Thiết bị điện tử'], ['Loa', 'Thiết bị điện tử'], ['Amply', 'Thiết bị điện tử'], ['Micro', 'Thiết bị điện tử'], ['Camera', 'Thiết bị điện tử'],
            ['Thiết bị PCCC', 'Thiết bị PCCC'], ['PCCC', 'Thiết bị PCCC'], ['Bình chữa cháy', 'Thiết bị PCCC'], ['Tủ PCCC', 'Thiết bị PCCC'], ['Chuông báo cháy', 'Thiết bị PCCC'],
            ['Thiết bị khác', 'Thiết bị khác'], ['Dụng cụ vệ sinh', 'Thiết bị khác'], ['Thiết bị thể thao', 'Thiết bị khác'], ['Thiết bị y tế', 'Thiết bị khác'], ['Thiết bị văn phòng', 'Thiết bị khác'],
        ];
        $items = array_merge($items, [
            ['Thiết bị', 'Thiết bị khác'],
            ['Máy móc', 'Thiết bị khác'],
            ['Bàn ghế', 'Nội thất'],
            ['Cờ', 'Thiết bị khác'],
        ]);
        $order = 10;
        foreach ($items as [$name, $parent]) {
            if ($this->missingInventoryGroupCatalogRows()) throw new \RuntimeException('Public Assets inventory catalog is incomplete. Run provisioning or explicit migration.');
            $order += 10;
        }
    }

    private function inventoryParams(int $assetId, array $data, int $userId, ?array $existing = null): array
    {
        $name = trim((string)($data['item_name'] ?? $data['itemName'] ?? ''));
        if ($name === '') throw new \RuntimeException($this->u('T\u00ean t\u00e0i s\u1ea3n l\u00e0 b\u1eaft bu\u1ed9c'));
        $groupId = (int)($data['group_id'] ?? $data['groupId'] ?? 0);
        $group = $groupId > 0 ? $this->fetchOne('SELECT id, name FROM public_asset_inventory_groups WHERE id=:id AND is_active=1', ['id' => $groupId]) : null;
        $condition = strtoupper(trim((string)($data['condition_status'] ?? $data['conditionStatus'] ?? 'IN_USE')));
        if (!isset($this->inventoryStatuses()[$condition]) || $condition === 'DELETED') $condition = 'IN_USE';
        $code = trim((string)($data['inventory_code'] ?? $data['inventoryCode'] ?? $existing['inventory_code'] ?? ''));
        if ($code === '') $code = $this->nextInventoryCode($assetId);
        $date = trim((string)($data['start_use_date'] ?? $data['startUseDate'] ?? ''));
        if ($date !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) throw new \RuntimeException($this->u('Ng\u00e0y \u0111\u01b0a v\u00e0o s\u1eed d\u1ee5ng kh\u00f4ng h\u1ee3p l\u1ec7'));
        $purchaseDate = $this->dateOrNull($data['purchase_date'] ?? $data['purchaseDate'] ?? '', $this->u('Ng\u00e0y mua kh\u00f4ng h\u1ee3p l\u1ec7'));
        $warrantyUntil = $this->dateOrNull($data['warranty_until'] ?? $data['warrantyUntil'] ?? '', $this->u('Ng\u00e0y h\u1ebft b\u1ea3o h\u00e0nh kh\u00f4ng h\u1ee3p l\u1ec7'));
        $photoUrl = $existing ? $this->inventoryPhotoPath($assetId, (int)$existing['id']) : null;
        return [
            'public_asset_id' => $assetId,
            'inventory_code' => $code,
            'item_name' => $name,
            'group_id' => $group ? (int)$group['id'] : null,
            'group_name' => $group ? (string)$group['name'] : $this->nullable($data['group_name'] ?? $data['groupName'] ?? ''),
            'quantity' => $this->positiveNumber($data['quantity'] ?? 1, true, $this->u('S\u1ed1 l\u01b0\u1ee3ng t\u00e0i s\u1ea3n ph\u1ea3i l\u00e0 s\u1ed1 d\u01b0\u01a1ng')),
            'estimated_value' => $this->nullableNumber($data['estimated_value'] ?? $data['estimatedValue'] ?? null),
            'unit' => $this->nullable($data['unit'] ?? ''),
            'purchase_date' => $purchaseDate,
            'warranty_until' => $warrantyUntil,
            'condition_status' => $condition,
            'start_use_date' => $date !== '' ? $date : null,
            'location_in_asset' => $this->nullable($data['location_in_asset'] ?? $data['locationInAsset'] ?? ''),
            'manager_name' => $this->nullable($data['manager_name'] ?? $data['managerName'] ?? ''),
            'manager_phone' => $this->nullable($data['manager_phone'] ?? $data['managerPhone'] ?? ''),
            'maintenance_cycle' => $this->nullable($data['maintenance_cycle'] ?? $data['maintenanceCycle'] ?? ''),
            'note' => $this->nullable($data['note'] ?? ''),
            'photo_url' => $photoUrl,
            'created_by' => $userId,
            'updated_by' => $userId,
        ];
    }

    private function normalizeInventoryItem(array $row): array
    {
        $status = (string)($row['condition_status'] ?? 'IN_USE');
        return [
            'id' => (int)$row['id'],
            'public_asset_id' => (int)$row['public_asset_id'],
            'inventory_code' => (string)$row['inventory_code'],
            'item_name' => (string)$row['item_name'],
            'group_id' => $row['group_id'] !== null ? (int)$row['group_id'] : null,
            'group_name' => (string)($row['resolved_group_name'] ?? $row['group_name'] ?? ''),
            'quantity' => (float)($row['quantity'] ?? 0),
            'estimated_value' => $row['estimated_value'] !== null ? (float)$row['estimated_value'] : null,
            'unit' => (string)($row['unit'] ?? ''),
            'purchase_date' => $row['purchase_date'] ?? null,
            'warranty_until' => $row['warranty_until'] ?? null,
            'condition_status' => $status,
            'condition_label' => $this->inventoryStatuses()[$status] ?? $status,
            'start_use_date' => $row['start_use_date'] ?? null,
            'location_in_asset' => (string)($row['location_in_asset'] ?? ''),
            'manager_name' => (string)($row['manager_name'] ?? ''),
            'manager_phone' => (string)($row['manager_phone'] ?? ''),
            'maintenance_cycle' => (string)($row['maintenance_cycle'] ?? ''),
            'note' => (string)($row['note'] ?? ''),
            'photo_url' => $this->inventoryPhotoUrl($row),
            'asset_name' => (string)($row['asset_name'] ?? ''),
            'created_at' => $row['created_at'] ?? null,
            'updated_at' => $row['updated_at'] ?? null,
        ];
    }

    private function inventorySummary(array $items): array
    {
        $summary = ['total_items' => 0, 'total_quantity' => 0, 'total_value' => 0, 'warranty_expiring' => 0, 'by_group' => [], 'by_condition' => [], 'by_asset' => []];
        $warrantyLimit = date('Y-m-d', strtotime('+60 days'));
        foreach ($items as $item) {
            $summary['total_items']++;
            $summary['total_quantity'] += (float)($item['quantity'] ?? 0);
            $summary['total_value'] += (float)($item['estimated_value'] ?? 0);
            if (!empty($item['warranty_until']) && $item['warranty_until'] <= $warrantyLimit) $summary['warranty_expiring']++;
            $group = $item['group_name'] ?: $this->u('Ch\u01b0a c\u00f3 d\u1eef li\u1ec7u');
            $condition = $item['condition_label'] ?? $item['condition_status'] ?? $this->u('Ch\u01b0a c\u00f3 d\u1eef li\u1ec7u');
            $asset = $item['asset_name'] ?: (string)($item['public_asset_id'] ?? '');
            $summary['by_group'][$group] = ($summary['by_group'][$group] ?? 0) + 1;
            $summary['by_condition'][$condition] = ($summary['by_condition'][$condition] ?? 0) + 1;
            $summary['by_asset'][$asset] = ($summary['by_asset'][$asset] ?? 0) + 1;
        }
        $summary['by_group'] = $this->chartRows($summary['by_group']);
        $summary['by_condition'] = $this->chartRows($summary['by_condition']);
        $summary['by_asset'] = $this->chartRows($summary['by_asset']);
        return $summary;
    }

    private function maintenanceParams(int $assetId, array $data, int $userId, ?array $existing = null): array
    {
        $title = trim((string)($data['title'] ?? ''));
        if ($title === '') throw new \RuntimeException($this->u('N\u1ed9i dung b\u1ea3o tr\u00ec l\u00e0 b\u1eaft bu\u1ed9c'));
        $scheduledDate = $this->dateOrNull($data['scheduled_date'] ?? $data['scheduledDate'] ?? '', $this->u('Ng\u00e0y b\u1ea3o tr\u00ec kh\u00f4ng h\u1ee3p l\u1ec7'));
        if ($scheduledDate === null) throw new \RuntimeException($this->u('Ng\u00e0y b\u1ea3o tr\u00ec l\u00e0 b\u1eaft bu\u1ed9c'));
        $status = strtoupper(trim((string)($data['status'] ?? 'SCHEDULED')));
        if (!isset($this->maintenanceStatuses()[$status])) $status = 'SCHEDULED';
        $itemId = (int)($data['inventory_item_id'] ?? $data['inventoryItemId'] ?? 0);
        if ($itemId > 0 && !$this->findInventoryItem($assetId, $itemId)) throw new \RuntimeException($this->u('T\u00e0i s\u1ea3n b\u1ea3o tr\u00ec kh\u00f4ng h\u1ee3p l\u1ec7'));
        $completedAt = $status === 'DONE' ? date('Y-m-d H:i:s') : null;
        if ($existing && $status === 'DONE' && !empty($existing['completed_at'])) $completedAt = $existing['completed_at'];
        return [
            'public_asset_id' => $assetId,
            'inventory_item_id' => $itemId > 0 ? $itemId : null,
            'maintenance_code' => trim((string)($data['maintenance_code'] ?? $data['maintenanceCode'] ?? $existing['maintenance_code'] ?? '')) ?: $this->nextMaintenanceCode($assetId),
            'title' => $title,
            'scheduled_date' => $scheduledDate,
            'completed_at' => $completedAt,
            'manager_name' => $this->nullable($data['manager_name'] ?? $data['managerName'] ?? ''),
            'cost' => $this->nullableNumber($data['cost'] ?? null),
            'status' => $status,
            'note' => $this->nullable($data['note'] ?? ''),
            'created_by' => $userId,
            'updated_by' => $userId,
        ];
    }

    private function normalizeMaintenance(array $row): array
    {
        $status = (string)($row['status'] ?? 'SCHEDULED');
        $isOverdue = $status === 'SCHEDULED' && !empty($row['scheduled_date']) && $row['scheduled_date'] < date('Y-m-d');
        return [
            'id' => (int)$row['id'],
            'public_asset_id' => (int)$row['public_asset_id'],
            'inventory_item_id' => $row['inventory_item_id'] !== null ? (int)$row['inventory_item_id'] : null,
            'inventory_code' => (string)($row['inventory_code'] ?? ''),
            'item_name' => (string)($row['item_name'] ?? ''),
            'maintenance_code' => (string)$row['maintenance_code'],
            'title' => (string)$row['title'],
            'scheduled_date' => $row['scheduled_date'] ?? null,
            'completed_at' => $row['completed_at'] ?? null,
            'manager_name' => (string)($row['manager_name'] ?? ''),
            'cost' => $row['cost'] !== null ? (float)$row['cost'] : null,
            'status' => $status,
            'status_label' => $isOverdue ? $this->u('Qu\u00e1 h\u1ea1n') : ($this->maintenanceStatuses()[$status] ?? $status),
            'is_overdue' => $isOverdue,
            'note' => (string)($row['note'] ?? ''),
            'created_at' => $row['created_at'] ?? null,
            'updated_at' => $row['updated_at'] ?? null,
        ];
    }

    private function maintenanceSummary(array $items): array
    {
        $summary = ['total' => 0, 'scheduled' => 0, 'done' => 0, 'cancelled' => 0, 'overdue' => 0, 'total_cost' => 0];
        foreach ($items as $item) {
            $summary['total']++;
            $status = strtolower((string)($item['status'] ?? 'scheduled'));
            if (isset($summary[$status])) $summary[$status]++;
            if (!empty($item['is_overdue'])) $summary['overdue']++;
            $summary['total_cost'] += (float)($item['cost'] ?? 0);
        }
        return $summary;
    }

    private function chartRows(array $map): array
    {
        arsort($map);
        return array_map(fn($label, $value) => ['label' => (string)$label, 'value' => (int)$value], array_keys($map), array_values($map));
    }

    private function inventoryReport(array $filters): array
    {
        $this->ensureSchema();
        [$where, $params] = $this->where($filters, false);
        $rows = $this->fetchAll("SELECT pa.asset_code, pa.asset_name, pii.inventory_code, pii.item_name, COALESCE(pig.name, pii.group_name) AS group_name, pii.quantity, pii.estimated_value, pii.unit, pii.purchase_date, pii.warranty_until, pii.condition_status, pii.start_use_date, pii.location_in_asset, pii.manager_name, pii.manager_phone, pii.maintenance_cycle, pii.note FROM public_asset_inventory_items pii INNER JOIN public_assets pa ON pa.id=pii.public_asset_id LEFT JOIN public_asset_types pat ON pat.id=pa.type_id LEFT JOIN public_asset_inventory_groups pig ON pig.id=pii.group_id $where AND pii.status <> \"DELETED\" AND " . $this->tenantWhere('pii', 'public_asset_inventory_items') . " ORDER BY pa.asset_code ASC, pii.item_name ASC", $params);
        return $this->table($this->u('Danh s\u00e1ch t\u00e0i s\u1ea3n ki\u1ec3m k\u00ea c\u00f4ng tr\u00ecnh'), [
            $this->u('M\u00e3 c\u00f4ng tr\u00ecnh'),
            $this->u('T\u00ean c\u00f4ng tr\u00ecnh'),
            $this->u('M\u00e3 t\u00e0i s\u1ea3n'),
            $this->u('T\u00ean t\u00e0i s\u1ea3n'),
            $this->u('Nh\u00f3m'),
            $this->u('S\u1ed1 l\u01b0\u1ee3ng'),
            $this->u('Gi\u00e1 tr\u1ecb'),
            $this->u('\u0110\u01a1n v\u1ecb'),
            $this->u('Ng\u00e0y mua'),
            $this->u('B\u1ea3o h\u00e0nh \u0111\u1ebfn'),
            $this->u('T\u00ecnh tr\u1ea1ng'),
            $this->u('Ng\u00e0y \u0111\u01b0a v\u00e0o s\u1eed d\u1ee5ng'),
            $this->u('V\u1ecb tr\u00ed'),
            $this->u('Ng\u01b0\u1eddi qu\u1ea3n l\u00fd'),
            $this->u('Chu k\u1ef3 b\u1ea3o tr\u00ec'),
            $this->u('Ghi ch\u00fa'),
        ], array_map(fn($row) => [
            $row['asset_code'],
            $row['asset_name'],
            $row['inventory_code'],
            $row['item_name'],
            $row['group_name'],
            (float)($row['quantity'] ?? 0),
            (float)($row['estimated_value'] ?? 0),
            $row['unit'],
            $row['purchase_date'] ?? '',
            $row['warranty_until'] ?? '',
            $this->inventoryStatuses()[$row['condition_status'] ?? 'IN_USE'] ?? (string)($row['condition_status'] ?? ''),
            $row['start_use_date'] ?? '',
            $row['location_in_asset'] ?? '',
            trim((string)($row['manager_name'] ?? '') . (($row['manager_phone'] ?? '') !== '' ? ' - ' . $row['manager_phone'] : '')),
            $row['maintenance_cycle'] ?? '',
            $row['note'] ?? '',
        ], $rows), $filters);
    }

    private function assertInventoryAllowed(int $assetId): array
    {
        $asset = $this->find($assetId);
        if (!$asset) throw new \RuntimeException($this->u('Kh\u00f4ng t\u00ecm th\u1ea5y c\u00f4ng tr\u00ecnh'));
        if (!$this->inventoryAllowed($asset)) throw new \RuntimeException($this->u('Kh\u00f4ng \u00e1p d\u1ee5ng ki\u1ec3m k\u00ea t\u00e0i s\u1ea3n cho c\u01a1 s\u1edf t\u00f4n gi\u00e1o, t\u00edn ng\u01b0\u1ee1ng'));
        return $asset;
    }

    private function inventoryAllowed(array $row): bool
    {
        $haystack = $this->plainText(($row['resolved_category'] ?? $row['category'] ?? '') . ' ' . ($row['resolved_type_name'] ?? $row['type_name'] ?? '') . ' ' . ($row['asset_name'] ?? ''));
        foreach (['ton giao', 'tin nguong', 'dinh', 'chua', 'den', 'mieu', 'nha tho', 'thanh that', 'diem sinh hoat ton giao'] as $needle) {
            if (str_contains($haystack, $needle)) return false;
        }
        return true;
    }

    private function plainText(string $value): string
    {
        $value = mb_strtolower($value, 'UTF-8');
        $converted = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $value);
        $value = $converted !== false ? $converted : $value;
        return preg_replace('/[^a-z0-9]+/', ' ', $value) ?: '';
    }

    private function nextInventoryCode(int $assetId): string { $row = $this->fetchOne('SELECT COUNT(*) AS total FROM public_asset_inventory_items WHERE public_asset_id=:id AND ' . $this->tenantWhere('public_asset_inventory_items'), $this->withTenant(['id' => $assetId])); return 'TS' . str_pad((string)$assetId, 5, '0', STR_PAD_LEFT) . '-' . str_pad((string)(((int)($row['total'] ?? 0)) + 1), 3, '0', STR_PAD_LEFT); }
    private function nextMaintenanceCode(int $assetId): string { $row = $this->fetchOne('SELECT COUNT(*) AS total FROM public_asset_maintenance_schedules WHERE public_asset_id=:id AND ' . $this->tenantWhere('public_asset_maintenance_schedules'), $this->withTenant(['id' => $assetId])); return 'BT' . str_pad((string)$assetId, 5, '0', STR_PAD_LEFT) . '-' . str_pad((string)(((int)($row['total'] ?? 0)) + 1), 3, '0', STR_PAD_LEFT); }
    private function maintenanceStatuses(): array { return ['SCHEDULED' => $this->u('Theo k\u1ebf ho\u1ea1ch'), 'DONE' => $this->u('\u0110\u00e3 ho\u00e0n th\u00e0nh'), 'CANCELLED' => $this->u('\u0110\u00e3 h\u1ee7y')]; }
    private function nullable(mixed $value): ?string { $value = trim((string)($value ?? '')); return $value === '' ? null : $value; }
    private function nullableNumber(mixed $value): ?float { $value = trim((string)($value ?? '')); return $value === '' ? null : (float)str_replace(',', '.', $value); }
    private function dateOrNull(mixed $value, string $message): ?string { $value = trim((string)($value ?? '')); if ($value === '') return null; if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) throw new \RuntimeException($message); return $value; }
    private function positiveNumber(mixed $value, bool $required, string $message): ?float { $value = trim((string)($value ?? '')); if ($value === '') { if ($required) throw new \RuntimeException($message); return null; } $number = (float)str_replace(',', '.', $value); if ($number <= 0) throw new \RuntimeException($message); return $number; }
    private function year(mixed $value, bool $required, string $message): ?int { $value = trim((string)($value ?? '')); if ($value === '') { if ($required) throw new \RuntimeException($message); return null; } $year = (int)$value; $current = (int)date('Y') + 1; if ($year < 1800 || $year > $current) throw new \RuntimeException($message); return $year; }
    private function table(string $title, array $headers, array $rows, array $filters): array { return ['title' => $title, 'headers' => $headers, 'rows' => $rows, 'totalRows' => count($rows), 'filters' => $filters, 'generatedAt' => date('c')]; }
    private function areaText(mixed $value): string { $number = (float)($value ?? 0); return $number > 0 ? number_format($number, 2, ',', '.') . ' m2' : ''; }
    private function gpsReportText(array $row): string { return $row['latitude'] !== null && $row['longitude'] !== null ? number_format((float)$row['latitude'], 6, '.', '') . ', ' . number_format((float)$row['longitude'], 6, '.', '') : $this->u('Ch\u01b0a c\u00f3 GPS'); }
    public function setCoverPhoto(int $id, ?string $url, int $userId): ?array { $this->ensureSchema(); $this->execute('UPDATE public_assets SET cover_photo_url=:url, updated_by=:user WHERE id=:id AND status <> "DELETED" AND ' . $this->tenantWhere('public_assets'), $this->withTenant(['id' => $id, 'url' => $this->storedUploadPath((string)$url), 'user' => $userId])); return $this->find($id); }
    private function coord(mixed $value): ?float { $value = trim((string)($value ?? '')); return $value === '' ? null : (float)str_replace(',', '.', $value); }
    private function ensureColumn(string $table, string $column, string $definition): void { if (!$this->columnExists($table, $column)) throw new \RuntimeException("Public Assets schema is missing column {$table}.{$column}. Run provisioning or explicit migration."); }
    public function coverPhotoPath(int $id): ?string
    {
        $row = $this->fetchOne('SELECT cover_photo_url FROM public_assets WHERE id=:id AND status <> "DELETED" AND ' . $this->tenantWhere('public_assets'), $this->withTenant(['id' => $id]));
        $rawPath = $row ? (string)($row['cover_photo_url'] ?? '') : '';
        $path = $this->storedUploadPath($rawPath);
        if ($rawPath !== '' && $this->isCoverPhotoApiPath($rawPath, $id)) {
            $recovered = $this->latestUploadPathFromAudit('upload_photo', (string)$id);
            if ($recovered) {
                return $recovered;
            }
        }
        return $path ?: null;
    }
    private function coverPhotoUrl(array $row): string { $url = $this->storedUploadPath((string)($row['cover_photo_url'] ?? '')); return $url !== null ? '/api/public-assets/' . (int)$row['id'] . '/photo' : ''; }
    private function inventoryPhotoUrl(array $row): string { $url = $this->storedUploadPath((string)($row['photo_url'] ?? '')); return $url !== null ? '/api/public-assets/' . (int)$row['public_asset_id'] . '/inventory/' . (int)$row['id'] . '/photo' : ''; }
    private function isCoverPhotoApiPath(string $path, int $id): bool { return $this->storedUrlPath($path) === '/api/public-assets/' . $id . '/photo'; }
    private function isInventoryPhotoApiPath(string $path, int $assetId, int $itemId): bool { return $this->storedUrlPath($path) === '/api/public-assets/' . $assetId . '/inventory/' . $itemId . '/photo'; }
    private function storedUrlPath(string $value): string
    {
        $value = trim(str_replace('\\', '/', $value));
        if (preg_match('#^https?://#i', $value)) {
            $parts = parse_url($value);
            $value = (string)($parts['path'] ?? '');
        }
        return '/' . ltrim($value, '/');
    }
    private function storedUploadPath(string $value): ?string
    {
        $value = trim(str_replace('\\', '/', $value));
        if ($value === '') return null;
        if (preg_match('#^https?://#i', $value)) {
            $parts = parse_url($value);
            $value = (string)($parts['path'] ?? '');
        }
        $value = rawurldecode($value);
        $value = ltrim($value, '/');
        foreach (['public/uploads/', 'public/', './'] as $prefix) {
            if (str_starts_with($value, $prefix)) $value = substr($value, strlen($prefix));
        }
        if (str_starts_with($value, 'uploads/public-assets/')) return '/' . $value;
        if (str_starts_with($value, 'public-assets/')) return '/uploads/' . $value;
        return null;
    }
    private function latestUploadPathFromAudit(string $action, string $entityId): ?string
    {
        try {
            $rows = $this->fetchAll('SELECT metadata FROM audit_logs WHERE module="public_assets" AND action=:action AND entity_id=:entity_id AND ' . $this->tenantWhere('audit_logs') . ' ORDER BY created_at DESC, id DESC LIMIT 5', $this->withTenant(['action' => $action, 'entity_id' => $entityId]));
        } catch (\Throwable) {
            return null;
        }
        foreach ($rows as $row) {
            $metadata = json_decode((string)($row['metadata'] ?? ''), true);
            $path = is_array($metadata) ? (string)($metadata['file']['file_path'] ?? '') : '';
            if (str_starts_with(ltrim($path, '/'), 'uploads/')) return '/' . ltrim(str_replace('\\', '/', $path), '/');
        }
        return null;
    }
    private function pairs(array $map): array { return array_map(fn($k, $v) => ['value' => $k, 'label' => $v], array_keys($map), array_values($map)); }
    private function statuses(): array { return ['ACTIVE' => $this->u('\u0110ang s\u1eed d\u1ee5ng'), 'REPAIRING' => $this->u('\u0110ang s\u1eeda ch\u1eefa'), 'SUSPENDED' => $this->u('T\u1ea1m ng\u1eebng'), 'INACTIVE' => $this->u('Kh\u00f4ng c\u00f2n s\u1eed d\u1ee5ng'), 'DELETED' => $this->u('\u0110\u00e3 x\u00f3a')]; }
    private function inventoryStatuses(): array { return ['NEW' => $this->u('M\u1edbi'), 'GOOD' => $this->u('T\u1ed1t'), 'IN_USE' => $this->u('\u0110ang s\u1eed d\u1ee5ng'), 'MAINTENANCE' => $this->u('C\u1ea7n b\u1ea3o d\u01b0\u1ee1ng'), 'LIGHT_DAMAGE' => $this->u('H\u1ecfng nh\u1eb9'), 'HEAVY_DAMAGE' => $this->u('H\u1ecfng n\u1eb7ng'), 'NEEDS_REPAIR' => $this->u('C\u1ea7n s\u1eeda ch\u1eefa'), 'LIQUIDATED' => $this->u('Thanh l\u00fd'), 'DELETED' => $this->u('\u0110\u00e3 x\u00f3a')]; }
    private function u(string $value): string { return json_decode('"' . $value . '"') ?: $value; }
}
