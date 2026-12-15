<?php

namespace App\Models;

use App\Core\BaseModel;
use RuntimeException;

final class Livestock extends BaseModel
{
    public const ANIMAL_TYPES = ["Tr\u{00E2}u","B\u{00F2}","D\u{00EA}","L\u{1EE3}n","Ch\u{00F3}","G\u{00E0}","V\u{1ECB}t","Ngan","Th\u{1ECF}","Chim","Kh\u{00E1}c"];
    public const FACILITY_TYPES = ["HOUSEHOLD"=>"H\u{1ED9} ch\u{0103}n nu\u{00F4}i","SMALL_FARM"=>"Gia tr\u{1EA1}i/c\u{01A1} s\u{1EDF} ch\u{0103}n nu\u{00F4}i","FARM"=>"Trang tr\u{1EA1}i ch\u{0103}n nu\u{00F4}i"];
    public const ANIMAL_GROUPS = [
        "PIG_SOW"=>["animal_type"=>"L\u{1EE3}n","label"=>"L\u{1EE3}n n\u{00E1}i"],
        "PIG_BOAR"=>["animal_type"=>"L\u{1EE3}n","label"=>"L\u{1EE3}n \u{0111}\u{1EF1}c gi\u{1ED1}ng","legacy"=>true],
        "PIGLET"=>["animal_type"=>"L\u{1EE3}n","label"=>"L\u{1EE3}n con theo m\u{1EB9}"],
        "PIG_MEAT"=>["animal_type"=>"L\u{1EE3}n","label"=>"L\u{1EE3}n th\u{1ECB}t"],
        "UNCLASSIFIED"=>["animal_type"=>"L\u{1EE3}n","label"=>"Ch\u{01B0}a ph\u{00E2}n lo\u{1EA1}i","legacy"=>true],
        "DOG_GUARD"=>["animal_type"=>"Ch\u{00F3}","label"=>"Ch\u{00F3} nu\u{00F4}i gi\u{1EEF} nh\u{00E0}"],
        "DOG_PET"=>["animal_type"=>"Ch\u{00F3}","label"=>"Ch\u{00F3} c\u{1EA3}nh"],
        "DOG_OTHER"=>["animal_type"=>"Ch\u{00F3}","label"=>"Ch\u{00F3} nu\u{00F4}i kh\u{00E1}c"],
    ];
    private const PIG_HOUSING = [
        'CLOSED'=>'Chuồng kín sử dụng quạt thông gió',
        'OPEN'=>'Chuồng hở bán tự nhiên',
        'BOTH'=>'Cả hai loại chuồng',
    ];
    private const PIG_CREATE_GROUPS = ['PIG_SOW','PIGLET','PIG_MEAT'];
    private const PIG_LEGACY_GROUPS = ['UNCLASSIFIED','PIG_BOAR'];
    private const DOG_GROUPS = ['DOG_GUARD','DOG_PET','DOG_OTHER'];
    public const DISEASE_LABELS = ["NONE"=>"Kh\u{00F4}ng c\u{00F3} d\u{1ECB}ch","SUSPECTED"=>"Nghi d\u{1ECB}ch","INFECTED"=>"C\u{00F3} d\u{1ECB}ch b\u{1EC7}nh","RECOVERED"=>"\u{0110}\u{00E3} x\u{1EED} l\u{00FD}"];
    public const STATUS_LABELS = ["ACTIVE"=>"\u{0110}ang ho\u{1EA1}t \u{0111}\u{1ED9}ng","PAUSED"=>"T\u{1EA1}m d\u{1EEB}ng","INACTIVE"=>"Ng\u{1EEB}ng ho\u{1EA1}t \u{0111}\u{1ED9}ng","DELETED"=>"\u{0110}\u{00E3} x\u{00F3}a"];

    public function ensureSchema(): void
    {
        $this->assertSchemaReady();
    }

    private function assertSchemaReady(): void
    {
        foreach (array_keys($this->requiredColumnContracts()) as $table) {
            if (!$this->tableExists($table)) {
                throw new RuntimeException('Livestock schema is not provisioned: missing table ' . $table);
            }
        }
        foreach ($this->requiredColumnContracts() as $table => $columns) {
            foreach ($columns as $column => $expected) {
                $actual = $this->columnContract($table, $column);
                if ($actual === null) {
                    throw new RuntimeException('Livestock schema is not provisioned: missing column ' . $table . '.' . $column);
                }
                if ($actual !== $expected) {
                    throw new RuntimeException('Livestock schema is not provisioned: column contract drift ' . $table . '.' . $column);
                }
            }
        }
        foreach ($this->requiredIndexes() as $table => $indexes) {
            foreach ($indexes as $index => $columns) {
                if (!$this->indexExists($table, $index, $columns)) {
                    throw new RuntimeException('Livestock schema is not provisioned: missing index ' . $table . '.' . $index);
                }
            }
        }
        foreach ($this->requiredForeignKeys() as $table => $foreignKeys) {
            foreach ($foreignKeys as $foreignKey) {
                if (!$this->foreignKeyExists($table, ...$foreignKey)) {
                    throw new RuntimeException('Livestock schema is not provisioned: missing foreign key ' . $foreignKey[0]);
                }
            }
        }
    }

    public function catalogs(): array
    {
        $this->ensureSchema();
        $activeStatuses = array_filter(self::STATUS_LABELS, fn($k) => $k !== 'DELETED', ARRAY_FILTER_USE_KEY);
        $selectableFacilityTypes = array_intersect_key(self::FACILITY_TYPES, array_flip(['HOUSEHOLD', 'FARM']));
        return [
            'animal_types'=>array_map(fn($v)=>['value'=>$v,'label'=>$v], self::ANIMAL_TYPES),
            'animal_groups'=>array_map(fn($k,$v)=>['value'=>$k,'label'=>$v['label'],'animal_type'=>$v['animal_type'],'legacy'=>!empty($v['legacy']),'selectable'=>empty($v['legacy'])], array_keys(self::ANIMAL_GROUPS), array_values(self::ANIMAL_GROUPS)),
            'facility_types'=>array_map(fn($k,$v)=>['value'=>$k,'label'=>$v], array_keys($selectableFacilityTypes), array_values($selectableFacilityTypes)),
            'disease_statuses'=>array_map(fn($k,$v)=>['value'=>$k,'label'=>$v], array_keys(self::DISEASE_LABELS), array_values(self::DISEASE_LABELS)),
            'statuses'=>array_map(fn($k,$v)=>['value'=>$k,'label'=>$v], array_keys($activeStatuses), array_values($activeStatuses)),
            'areas'=>$this->areaCatalog(),
        ];
    }

    public function paginate(array $filters): array
    {
        $this->ensureSchema();
        [$page,$pageSize,$offset] = $this->page((int)($filters['page'] ?? 1), (int)($filters['pageSize'] ?? 20));
        [$where,$params,$having,$order] = $this->facilityWhere($filters);
        $sql = $this->facilitySql($where, $having);
        $total = (int)(($this->fetchOne("SELECT COUNT(*) AS total FROM ($sql) x", $params) ?: [])['total'] ?? 0);
        $rows = $this->fetchAll($sql . " $order LIMIT $pageSize OFFSET $offset", $params);
        return $this->paginated(array_map(fn($r)=>$this->normalizeFacility($r), $rows), $page, $pageSize, $total);
    }

    public function find(int $id): ?array
    {
        $this->ensureSchema();
        $row = $this->fetchOne($this->facilitySql('WHERE lf.id=:id AND lf.status <> "DELETED" AND '.$this->tenantWhere('lf','livestock_facilities'), '') . ' LIMIT 1', $this->withTenant(['id'=>$id]));
        if ($row) return $this->normalizeFacility($row);
        $legacy = $this->fetchOne('SELECT facility_id FROM livestock WHERE id=:id AND status <> "DELETED" AND '.$this->tenantWhere('livestock'), $this->withTenant(['id'=>$id]));
        return $legacy ? $this->find((int)$legacy['facility_id']) : null;
    }

    public function lockFacility(int $id): ?array
    {
        $locked = $this->fetchOne('SELECT id FROM livestock_facilities WHERE id=:id AND status <> "DELETED" AND '
            .$this->tenantWhere('livestock_facilities').' FOR UPDATE', $this->withTenant(['id'=>$id]));
        return $locked ? $this->find($id) : null;
    }

    public function historyState(array $row): array
    {
        $groups = [];
        foreach ($row['groups'] ?? [] as $g) {
            $label = trim((string)($g['group_label'] ?? $g['animal_type'] ?? ''));
            $breed = trim((string)($g['breed'] ?? ''));
            if ($breed !== '') $label .= ' ('.$breed.')';
            $groups[$label] = ($groups[$label] ?? 0) + (int)($g['quantity'] ?? 0);
        }
        ksort($groups);
        $state = [
            'id'=>(int)$row['id'], 'pig_housing_label'=>$row['pig_housing_label'] ?? '', 'household_id'=>(int)($row['household_id'] ?? 0),
            'head_citizen_name'=>trim((string)($row['head_citizen_name'] ?? '')),
            'owner_name'=>trim((string)(($row['owner_type'] ?? '') === 'EXTERNAL'
                ? ($row['external_owner_name'] ?? $row['owner_name'] ?? '') : ($row['owner_name'] ?? ''))),
            'facility_type_label'=>$row['facility_type_label'] ?? '',
            'farming_area_m2'=>isset($row['farming_area_m2']) ? (float)$row['farming_area_m2'] : null,
            'total_quantity'=>(int)($row['total_quantity'] ?? array_sum($groups)),
            'animals'=>$row['animals'] ?? $groups,
        ];
        return $state;
    }

    private function changes(array $before, array $after): array
    {
        $fields = ['head_citizen_name'=>'Chủ hộ','owner_name'=>'Chủ cơ sở','facility_type_label'=>'Loại hình','pig_housing_label'=>'Kiểu chuồng nuôi lợn',
            'farming_area_m2'=>'Diện tích cơ sở/trang trại','total_quantity'=>'Tổng đàn'];
        $changes = [];
        foreach ($fields as $key=>$label) {
            $old = $before[$key] ?? null;
            $new = $after[$key] ?? null;
            if ($old === $new) continue;
            $unit = $key === 'farming_area_m2' ? 'm²' : ($key === 'total_quantity' ? 'con' : '');
            $changes[] = [$label,$old,$new,$unit];
        }
        $from = $before['animals'] ?? [];
        $to = $after['animals'] ?? [];
        foreach (array_keys($from + $to) as $label) {
            $old = $from[$label] ?? 0;
            $new = $to[$label] ?? 0;
            if ($old !== $new) $changes[] = [$label,$old,$new,'con'];
        }
        return $changes;
    }

    public function history(array $row, int $page): array
    {
        $id = (int)$row['id'];
        $current = $this->historyState($row);
        $household = $current['household_id'];
        $linked = $household > 0;
        $skip = ($page - 1) * 20;
        $items = [];
        $cursor = PHP_INT_MAX;
        do {
            $logs = $this->fetchAll("SELECT id,module,action,created_at,metadata FROM audit_logs WHERE "
                .$this->tenantWhere('audit_logs')." AND id < :cursor AND (
                (module='livestock' AND entity_id=:entity AND action IN ('create','update','inspect'))
                OR (module='household' AND entity_id=:household AND action IN ('update','head_name')
                    AND created_at >= :since)) ORDER BY id DESC LIMIT 100",
                $this->withTenant(['entity'=>(string)$id,'household'=>(string)$household,
                    'since'=>$row['created_at'] ?? '1970-01-01','cursor'=>$cursor]));
            foreach ($logs as $log) {
                $cursor = (int)$log['id'];
                $data = json_decode($log['metadata'] ?? '', true);
                $before = $data['before'] ?? [];
                $after = $data['after'] ?? [];
                if (!is_array($before) || !is_array($after)) continue;
                if ($log['module'] === 'household') {
                    if (!$linked || !array_key_exists('head_citizen_name',$before) || !array_key_exists('head_citizen_name',$after)) continue;
                    $changes = $this->changes(['head_citizen_name'=>trim((string)$before['head_citizen_name'])],
                        ['head_citizen_name'=>trim((string)$after['head_citizen_name'])]);
                } else {
                    if ((int)($after['id'] ?? 0) !== $id) continue;
                    $after = $this->historyState($after);
                    if ($log['action'] === 'update') {
                        if ((int)($before['id'] ?? 0) !== $id) continue;
                        $before = $this->historyState($before);
                        if ($before['household_id'] !== $household) $linked = false;
                        $changes = $this->changes($before,$after);
                    } else {
                        if ($log['action'] === 'create') $linked = false;
                        $changes = [];
                    }
                }
                if (!$changes && !in_array($log['action'],['create','inspect'],true)) continue;
                if ($skip > 0) { --$skip; continue; }
                $items[] = ['action'=>$log['action'],'created_at'=>$log['created_at'],'changes'=>$changes,
                    'snapshot'=>$changes ? null : $after];
                if (count($items) > 20) break 2;
            }
        } while (count($logs) === 100);
        return ['current'=>$current,'items'=>array_slice($items,0,20),'more'=>count($items)>20];
    }


    public function findByHousehold(int $householdId): array
    {
        $this->ensureSchema();
        $rows = $this->fetchAll($this->facilitySql('WHERE lf.owner_type="LOCAL" AND lf.household_id=:household_id AND lf.status <> "DELETED" AND '.$this->tenantWhere('lf','livestock_facilities'), '') . ' ORDER BY lf.facility_type DESC, lf.id DESC', $this->withTenant(['household_id'=>$householdId]));
        return array_map(fn($r)=>$this->normalizeFacility($r), $rows);
    }
    public function searchHouseholds(string $query, int $limit = 10): array
    {
        $this->ensureSchema();
        $query = trim($query);
        if (mb_strlen($query) < 2) return [];
        $keyword = '%' . mb_strtolower($query, 'UTF-8') . '%';
        $rows = $this->fetchAll('SELECT h.id,h.household_code,h.head_citizen_name,h.address,h.area_code,h.phone,h.latitude,h.longitude,COALESCE(lc.facility_count,0) AS livestock_count FROM households h LEFT JOIN (SELECT household_id,COUNT(*) AS facility_count FROM livestock_facilities WHERE status <> "DELETED" AND '.$this->tenantWhere('livestock_facilities').' GROUP BY household_id) lc ON lc.household_id=h.id WHERE h.status NOT IN ("DELETED","ENDED","MERGED","TRANSFERRED_OUT","MOVED_OUT","INACTIVE") AND '.$this->tenantWhere('h','households').' AND (LOWER(h.household_code) LIKE :code OR LOWER(h.head_citizen_name) LIKE :head OR LOWER(h.address) LIKE :address) ORDER BY h.household_code ASC LIMIT '.max(1,min(20,$limit)), $this->withTenant(['code'=>$keyword,'head'=>$keyword,'address'=>$keyword]));
        return array_map(fn($r)=>['id'=>(int)$r['id'],'household_code'=>(string)$r['household_code'],'head_citizen_name'=>(string)$r['head_citizen_name'],'address'=>(string)($r['address']??''),'area_code'=>(string)($r['area_code']??''),'phone'=>(string)($r['phone']??''),'latitude'=>$r['latitude']!==null&&$r['latitude']!==''?(float)$r['latitude']:null,'longitude'=>$r['longitude']!==null&&$r['longitude']!==''?(float)$r['longitude']:null,'livestock_count'=>(int)($r['livestock_count']??0)], $rows);
    }

    public function upsert(array $data, int $userId, ?int $id = null): array
    {
        $this->ensureSchema();
        $facility = $this->facilityParams($data, $userId);
        $groups = $this->groupParamsList($data, $id);
        if (!in_array($this->pigType(), array_column($groups,'animal_type'), true)) $data['pig_housing'] = '';
        $facility['note'] = $this->storeFacilityDetails($data, $facility['note'], $id);
        if ($id && !$this->facilityExists($id)) throw new RuntimeException('Khong tim thay co so chan nuoi');
        if ($id) {
            $facility['id'] = $id;
            $this->execute('UPDATE livestock_facilities SET owner_type=:owner_type, owner_phone=:owner_phone, household_id=:household_id, external_owner_name=:external_owner_name, external_owner_contact=:external_owner_contact, external_owner_address=:external_owner_address, owner_name=:owner_name, facility_name=:facility_name, facility_type=:facility_type, location=:location, area_code=:area_code, farming_area_m2=:farming_area_m2, status=:status, note=:note, updated_by=:user WHERE id=:id AND '.$this->tenantWhere('livestock_facilities'), $this->withTenant($facility));
            $this->replaceGroups($id, $facility['household_id'], $groups, $userId);
            return $this->find($id);
        }
        $columns = ['owner_type','owner_phone','household_id','external_owner_name','external_owner_contact','external_owner_address','owner_name','facility_name','facility_type','location','area_code','farming_area_m2','status','note','created_by','updated_by'];
        $insert = $facility + ['created_by'=>$userId,'updated_by'=>$userId];
        unset($insert['user']);
        $this->addTenantInsert('livestock_facilities', $columns, $insert);
        $newId = $this->insert('INSERT INTO livestock_facilities ('.implode(',',$columns).') VALUES (:'.implode(',:',$columns).')', $insert);
        $this->replaceGroups($newId, $facility['household_id'], $groups, $userId);
        return $this->find($newId);
    }

    public function softDelete(int $id, int $userId): void
    {
        $this->ensureSchema();
        if (!$this->facilityExists($id)) throw new RuntimeException('Khong tim thay co so chan nuoi');
        $this->execute('UPDATE livestock_facilities SET status="DELETED", deleted_at=NOW(), deleted_by=:user, updated_by=:user WHERE id=:id AND '.$this->tenantWhere('livestock_facilities'), $this->withTenant(['id'=>$id,'user'=>$userId]));
        $this->execute('UPDATE livestock SET status="DELETED", deleted_at=NOW(), deleted_by=:user, updated_by=:user WHERE facility_id=:id AND '.$this->tenantWhere('livestock'), $this->withTenant(['id'=>$id,'user'=>$userId]));
    }

    public function dashboard(array $filters = []): array
    {
        $this->ensureSchema();
        [$where,$params] = $this->groupWhere($filters);
        $row = $this->fetchOne("SELECT COUNT(DISTINCT CASE WHEN lf.owner_type='LOCAL' THEN l.household_id END) AS livestock_households, COUNT(DISTINCT CASE WHEN lf.owner_type='EXTERNAL' THEN lf.id END) AS external_owner_facilities, COUNT(DISTINCT lf.id) AS facility_total, COUNT(DISTINCT CASE WHEN lf.facility_type='FARM' THEN lf.id END) AS farm_total, COALESCE(SUM(l.quantity),0) AS livestock_total, COALESCE(SUM(CASE WHEN l.animal_type=" . $this->pigSql() . " THEN l.quantity ELSE 0 END),0) AS pig_total, COALESCE(SUM(CASE WHEN l.animal_group='PIG_SOW' THEN l.quantity ELSE 0 END),0) AS pig_sow_total, COALESCE(SUM(CASE WHEN l.animal_group='PIG_MEAT' THEN l.quantity ELSE 0 END),0) AS pig_meat_total, COALESCE(SUM(CASE WHEN l.animal_group='PIGLET' THEN l.quantity ELSE 0 END),0) AS piglet_total, COALESCE(SUM(CASE WHEN l.animal_group='PIG_BOAR' THEN l.quantity ELSE 0 END),0) AS pig_boar_total, COUNT(DISTINCT CASE WHEN l.animal_type=" . $this->pigSql() . " AND lf.owner_type='LOCAL' THEN l.household_id END) AS pig_households, COUNT(DISTINCT CASE WHEN l.animal_type=" . $this->pigSql() . " AND lf.facility_type='FARM' THEN lf.id END) AS pig_farms, COALESCE(SUM(CASE WHEN l.animal_type=" . $this->dogSql() . " THEN l.quantity ELSE 0 END),0) AS dog_total, COUNT(DISTINCT CASE WHEN l.animal_type=" . $this->dogSql() . " AND lf.owner_type='LOCAL' THEN l.household_id END) AS dog_households, COALESCE(SUM(CASE WHEN l.animal_type=" . $this->dogSql() . " AND l.vaccinated=1 THEN l.quantity ELSE 0 END),0) AS dog_vaccinated_total, COALESCE(SUM(CASE WHEN l.animal_type=" . $this->dogSql() . " AND l.vaccinated=0 THEN l.quantity ELSE 0 END),0) AS dog_unrecorded_vaccination_total, COUNT(DISTINCT CASE WHEN l.vaccinated=1 AND lf.owner_type='LOCAL' THEN l.household_id END) AS vaccinated_households, COUNT(DISTINCT CASE WHEN l.disease_status='INFECTED' AND lf.owner_type='LOCAL' THEN l.household_id END) AS disease_households FROM livestock l INNER JOIN livestock_facilities lf ON lf.id=l.facility_id LEFT JOIN households h ON h.id=lf.household_id AND ".$this->tenantWhere('h','households')." $where", $params) ?: [];
        return array_map('intval', ['livestock_households'=>$row['livestock_households']??0,'external_owner_facilities'=>$row['external_owner_facilities']??0,'facility_total'=>$row['facility_total']??0,'farm_total'=>$row['farm_total']??0,'livestock_total'=>$row['livestock_total']??0,'pig_total'=>$row['pig_total']??0,'pig_sow_total'=>$row['pig_sow_total']??0,'pig_meat_total'=>$row['pig_meat_total']??0,'piglet_total'=>$row['piglet_total']??0,'pig_boar_total'=>$row['pig_boar_total']??0,'pig_households'=>$row['pig_households']??0,'pig_farms'=>$row['pig_farms']??0,'dog_total'=>$row['dog_total']??0,'dog_households'=>$row['dog_households']??0,'dog_vaccinated_total'=>$row['dog_vaccinated_total']??0,'dog_unrecorded_vaccination_total'=>$row['dog_unrecorded_vaccination_total']??0,'vaccinated_households'=>$row['vaccinated_households']??0,'disease_households'=>$row['disease_households']??0]);
    }

    public function charts(array $filters = []): array
    {
        $this->ensureSchema();
        [$where,$params] = $this->groupWhere($filters);
        return [
            'types'=>$this->fetchAll("SELECT l.animal_type AS label,COALESCE(SUM(l.quantity),0) AS value FROM livestock l INNER JOIN livestock_facilities lf ON lf.id=l.facility_id LEFT JOIN households h ON h.id=lf.household_id AND ".$this->tenantWhere('h','households')." $where GROUP BY l.animal_type ORDER BY value DESC,l.animal_type", $params),
            'groups'=>$this->fetchAll("SELECT COALESCE(NULLIF(l.animal_group,''),'UNCLASSIFIED') AS code,COALESCE(SUM(l.quantity),0) AS value FROM livestock l INNER JOIN livestock_facilities lf ON lf.id=l.facility_id LEFT JOIN households h ON h.id=lf.household_id AND ".$this->tenantWhere('h','households')." $where GROUP BY code ORDER BY value DESC", $params),
            'areas'=>$this->fetchAll("SELECT COALESCE(NULLIF(lf.area_code,''),NULLIF(h.area_code,''),'Chua phan khu') AS label,COALESCE(SUM(l.quantity),0) AS value FROM livestock l INNER JOIN livestock_facilities lf ON lf.id=l.facility_id LEFT JOIN households h ON h.id=lf.household_id AND ".$this->tenantWhere('h','households')." $where GROUP BY label ORDER BY value DESC,label LIMIT 20", $params),
        ];
    }

    public function topHouseholds(array $filters = []): array
    {
        $this->ensureSchema();
        [$where,$params] = $this->groupWhere($filters);
        $rows = $this->fetchAll("SELECT h.id AS household_id,h.household_code,h.head_citizen_name,COUNT(DISTINCT lf.id) AS facility_count,COALESCE(SUM(l.quantity),0) AS livestock_total FROM livestock l INNER JOIN livestock_facilities lf ON lf.id=l.facility_id INNER JOIN households h ON h.id=lf.household_id AND ".$this->tenantWhere('h','households')." $where AND lf.owner_type='LOCAL' GROUP BY h.id,h.household_code,h.head_citizen_name ORDER BY livestock_total DESC,facility_count DESC LIMIT 10", $params);
        return array_map(fn($r)=>['household_id'=>(int)$r['household_id'],'household_code'=>(string)$r['household_code'],'head_citizen_name'=>(string)$r['head_citizen_name'],'facility_count'=>(int)$r['facility_count'],'livestock_total'=>(int)$r['livestock_total']], $rows);
    }

    public function report(string $mode, array $filters = []): array
    {
        if ($mode === 'pig_farms') { $filters['animal_type']=$this->pigType(); $filters['facility_type']='FARM'; }
        if ($mode === 'pig_sow') $filters['animal_group']='PIG_SOW';
        if ($mode === 'pig_meat') $filters['animal_group']='PIG_MEAT';
        if ($mode === 'pig_sow_and_meat') { $filters['has_pig_sow']='1'; $filters['has_pig_meat']='1'; }
        if ($mode === 'vaccinated') $filters['vaccinated']='1';
        if ($mode === 'unvaccinated') $filters['vaccinated']='0';
        if ($mode === 'disease') $filters['disease_status']='INFECTED';
        $this->ensureSchema();
        [$where,$params,$having,$order] = $this->facilityWhere($filters);
        $records = $this->fetchAll($this->facilitySql($where, $having)." $order", $params);
        $rows = array_map(fn($row)=>$this->normalizeFacility($row), $records);
        $title = match($mode) { 'pig_farms'=>'Danh sach trang trai lon', 'pig_sow'=>'Danh sach ho nuoi lon nai', 'pig_meat'=>'Danh sach ho nuoi lon thit', 'pig_sow_and_meat'=>'Danh sach ho vua nuoi lon nai vua nuoi lon thit', 'by_type'=>'Tong dan theo loai vat nuoi', default=>'Danh sách cơ sở chăn nuôi' };
        return $this->facilityReport($title, $rows, $filters);
    }

    private function facilityReport(string $title, array $facilities, array $filters): array
    {
        $headers = ['Họ tên chủ hộ','Tên cơ sở','Khu vực/xóm cũ','Loại hình','Kiểu chuồng lợn',
            'Diện tích cơ sở (m²)','Bể biogas (m²)','Bể lắng (m²)','Lợn nái','Lợn con theo mẹ',
            'Lợn thịt','Tổng đàn lợn','Vật nuôi khác','Tổng đàn','Địa điểm','Trạng thái','Ghi chú'];
        $rows = [];
        $group = $filters['animal_group'] ?? '';
        $animal = $filters['animal_type'] ?? '';
        $filtered = $group !== '' || $animal !== '';
        if ($filtered) $headers[] = 'Số con theo bộ lọc';
        $totals = array_fill(0, count($headers), '');
        $housing = ['CLOSED'=>0,'OPEN'=>0,'BOTH'=>0,'UNKNOWN'=>0];
        foreach ($facilities as $r) {
            $other = [];
            foreach ($r['groups'] as $g) {
                if ($g['animal_type'] !== $this->pigType() || !in_array($g['animal_group'], self::PIG_CREATE_GROUPS, true)) {
                    $other[] = $g['group_label'].' ('.$g['quantity'].')';
                }
            }
            $hasPig = in_array($this->pigType(), $r['animal_types'], true);
            $kind = $r['pig_housing'];
            if ($hasPig) ++$housing[isset(self::PIG_HOUSING[$kind]) ? $kind : 'UNKNOWN'];
            $row = [
                $r['head_citizen_name'] ?: $r['owner_name'], $r['facility_name'] ?: $r['owner_name'],
                $r['area_code'], $r['facility_type_label'], $hasPig ? (self::PIG_HOUSING[$kind] ?? 'Chưa ghi nhận') : '',
                $r['farming_area_m2'], $r['biogas_area_m2'], $r['settling_area_m2'],
                $r['pig_sow_total'], $r['piglet_total'], $r['pig_meat_total'], $r['pig_total'],
                implode('; ', $other), $r['total_quantity'], $r['location'], $r['status_label'], $r['note'],
            ];
            $numeric = [5,6,7,8,9,10,11,13];
            if ($filtered) {
                $matches = array_filter($r['groups'], fn($g)=>$group !== ''
                    ? $g['animal_group'] === $group : $g['animal_type'] === $animal);
                $row[] = array_sum(array_column($matches,'quantity'));
                $numeric[] = count($row)-1;
            }
            foreach ($numeric as $i) {
                if ($row[$i] !== null) $totals[$i] = round((float)$totals[$i] + $row[$i], 2);
            }
            $rows[] = $row;
        }
        $count = count($rows);
        if ($count) {
            $totals[0] = 'Tổng cộng';
            $totals[1] = $count.' cơ sở';
            $totals[4] = sprintf('Kín: %d; Hở: %d; Cả hai: %d; Chưa ghi nhận: %d', ...array_values($housing));
            $rows[] = $totals;
        }
        $report = $this->table($title, $headers, $rows, $filters);
        $report['totalRows'] = $count;
        $report['orientation'] = 'landscape';
        $report['columnWidths'] = [24,25,14,21,30,17,16,15,11,14,11,14,23,12,32,19,32];
        if ($filtered) $report['columnWidths'][] = 15;
        return $report;
    }


    private function facilitySql(string $where, string $having): string
    {
        $detail = "GROUP_CONCAT(CONCAT(l.id, CHAR(31), l.animal_type, CHAR(31), COALESCE(l.animal_group,''), CHAR(31), COALESCE(l.breed,''), CHAR(31), l.quantity, CHAR(31), l.vaccinated, CHAR(31), COALESCE(l.vaccine_date,''), CHAR(31), l.disease_status, CHAR(31), COALESCE(l.barn_area,''), CHAR(31), COALESCE(l.note,'')) ORDER BY l.animal_type,l.animal_group,l.id SEPARATOR 0x1E) AS group_blob";
        return "SELECT lf.*,h.household_code,h.head_citizen_name,h.phone AS household_phone,h.address AS household_address,h.area_code AS household_area_code,h.latitude,h.longitude,COUNT(l.id) AS group_count,COALESCE(SUM(l.quantity),0) AS total_quantity,COALESCE(SUM(CASE WHEN l.animal_type=" . $this->pigSql() . " THEN l.quantity ELSE 0 END),0) AS pig_total,COALESCE(SUM(CASE WHEN l.animal_group='PIG_SOW' THEN l.quantity ELSE 0 END),0) AS pig_sow_total,COALESCE(SUM(CASE WHEN l.animal_group='PIG_BOAR' THEN l.quantity ELSE 0 END),0) AS pig_boar_total,COALESCE(SUM(CASE WHEN l.animal_group='PIGLET' THEN l.quantity ELSE 0 END),0) AS piglet_total,COALESCE(SUM(CASE WHEN l.animal_group='PIG_MEAT' THEN l.quantity ELSE 0 END),0) AS pig_meat_total,COALESCE(SUM(CASE WHEN l.animal_type=" . $this->dogSql() . " THEN l.quantity ELSE 0 END),0) AS dog_total,COALESCE(SUM(CASE WHEN l.animal_type=" . $this->dogSql() . " AND l.vaccinated=1 THEN l.quantity ELSE 0 END),0) AS dog_vaccinated_total,COALESCE(SUM(CASE WHEN l.animal_type=" . $this->dogSql() . " AND l.vaccinated=0 THEN l.quantity ELSE 0 END),0) AS dog_unrecorded_vaccination_total,GROUP_CONCAT(DISTINCT l.animal_type ORDER BY l.animal_type SEPARATOR ', ') AS animal_types,$detail FROM livestock_facilities lf LEFT JOIN households h ON h.id=lf.household_id AND ".$this->tenantWhere('h','households')." LEFT JOIN livestock l ON l.facility_id=lf.id AND l.status <> 'DELETED' AND ".$this->tenantWhere('l','livestock')." $where GROUP BY lf.id,lf.village_id,lf.owner_type,lf.household_id,lf.external_owner_name,lf.external_owner_contact,lf.external_owner_address,lf.owner_name,lf.facility_name,lf.facility_type,lf.location,lf.area_code,lf.farming_area_m2,lf.status,lf.note,lf.created_at,lf.updated_at,lf.created_by,lf.updated_by,lf.deleted_at,lf.deleted_by,h.household_code,h.head_citizen_name,h.phone,h.address,h.area_code,h.latitude,h.longitude $having";
    }

    private function facilityWhere(array $filters): array
    {
        [$where,$params] = $this->facilityBaseWhere($filters);
        $having = [];
        if (!empty($filters['has_pig_sow'])) $having[]='pig_sow_total > 0';
        if (!empty($filters['has_pig_meat'])) $having[]='pig_meat_total > 0';
        if (!empty($filters['has_piglet'])) $having[]='piglet_total > 0';
        if (!empty($filters['has_pig_boar'])) $having[]='pig_boar_total > 0';
        $sortMap = ['household_code'=>'h.household_code','owner_name'=>'lf.owner_name','facility_type'=>'lf.facility_type','facility_name'=>'lf.facility_name','total_quantity'=>'total_quantity','status'=>'lf.status','updated_at'=>'COALESCE(lf.updated_at,lf.created_at)'];
        return ['WHERE '.implode(' AND ',$where), $params, $having ? 'HAVING '.implode(' AND ',$having) : '', $this->listOrder($filters,$sortMap,'household_code','ASC',['lf.id DESC'])];
    }

    private function facilityBaseWhere(array $filters): array
    {
        $where = ['lf.status <> "DELETED"',$this->tenantWhere('lf','livestock_facilities'),"((lf.owner_type='LOCAL' AND h.id IS NOT NULL AND h.status NOT IN ('DELETED','ENDED','MERGED','TRANSFERRED_OUT','MOVED_OUT','INACTIVE')) OR lf.owner_type='EXTERNAL')"];
        $params = $this->withTenant();
        $search = trim((string)($filters['search'] ?? $filters['q'] ?? ''));
        if ($search !== '') { $params['search']='%'.mb_strtolower($search,'UTF-8').'%'; $where[]='(LOWER(h.household_code) LIKE :search OR LOWER(h.head_citizen_name) LIKE :search OR LOWER(h.address) LIKE :search OR LOWER(lf.owner_name) LIKE :search OR LOWER(lf.external_owner_name) LIKE :search OR LOWER(lf.external_owner_contact) LIKE :search OR LOWER(lf.facility_name) LIKE :search OR LOWER(lf.location) LIKE :search)'; }
        $facilityType = strtoupper(trim((string)($filters['facility_type'] ?? $filters['facilityType'] ?? '')));
        if ($facilityType !== '') { $where[]='lf.facility_type=:facility_type'; $params['facility_type']=$facilityType; }
        $status = strtoupper(trim((string)($filters['status'] ?? '')));
        if ($status !== '') { $where[]='lf.status=:status'; $params['status']=$status; }
        $ownerType = strtoupper(trim((string)($filters['owner_type'] ?? $filters['ownerType'] ?? '')));
        if (in_array($ownerType, ['LOCAL','EXTERNAL'], true)) { $where[]='lf.owner_type=:owner_type'; $params['owner_type']=$ownerType; }
        $householdId = (int)($filters['household_id'] ?? $filters['householdId'] ?? 0);
        if ($householdId > 0) { $where[]='lf.owner_type="LOCAL" AND lf.household_id=:household_id'; $params['household_id']=$householdId; }
        $area = trim((string)($filters['area_code'] ?? $filters['areaCode'] ?? ''));
        if ($area !== '') { $where[]='(lf.area_code=:area_code OR ((lf.area_code IS NULL OR lf.area_code="") AND h.area_code=:area_code))'; $params['area_code']=$area; }
        $animalType = trim((string)($filters['animal_type'] ?? $filters['animalType'] ?? ''));
        if ($animalType !== '') { $where[]='EXISTS (SELECT 1 FROM livestock lx WHERE lx.facility_id=lf.id AND lx.status <> "DELETED" AND lx.animal_type=:animal_type AND '.$this->tenantWhere('lx','livestock').')'; $params['animal_type']=$animalType; }
        $animalGroup = strtoupper(trim((string)($filters['animal_group'] ?? $filters['animalGroup'] ?? '')));
        if ($animalGroup !== '') { $where[]='EXISTS (SELECT 1 FROM livestock lg WHERE lg.facility_id=lf.id AND lg.status <> "DELETED" AND lg.animal_group=:animal_group AND '.$this->tenantWhere('lg','livestock').')'; $params['animal_group']=$animalGroup; }
        $vaccinated = (string)($filters['vaccinated'] ?? '');
        if ($vaccinated === '1' || $vaccinated === '0') {
            $where[]='EXISTS (SELECT 1 FROM livestock lv WHERE lv.facility_id=lf.id AND lv.status <> "DELETED" AND lv.vaccinated=:vaccinated AND '.$this->tenantWhere('lv','livestock').($animalType !== '' ? ' AND lv.animal_type=:animal_type' : '').($animalGroup !== '' ? ' AND lv.animal_group=:animal_group' : '').')';
            $params['vaccinated']=(int)$vaccinated;
        }
        return [$where,$params];
    }

    private function groupWhere(array $filters): array
    {
        [$where,$params] = $this->facilityBaseWhere($filters);
        $where[]='l.status <> "DELETED"'; $where[]=$this->tenantWhere('l','livestock');
        $disease = strtoupper(trim((string)($filters['disease_status'] ?? $filters['diseaseStatus'] ?? '')));
        if ($disease !== '') { $where[]='l.disease_status=:disease_status'; $params['disease_status']=$disease; }
        $vaccinated = trim((string)($filters['vaccinated'] ?? ''));
        if ($vaccinated === '1' || $vaccinated === '0') $where[]='l.vaccinated='.(int)$vaccinated;
        return ['WHERE '.implode(' AND ',$where), $params];
    }

    private function facilityParams(array $data, int $userId): array
    {
        $ownerType = strtoupper(trim((string)($data['owner_type'] ?? $data['ownerType'] ?? 'LOCAL')));
        if (!in_array($ownerType, ['LOCAL','EXTERNAL'], true)) $ownerType = 'LOCAL';
        $householdId = (int)($data['household_id'] ?? $data['householdId'] ?? 0);
        $household = null;
        if ($ownerType === 'LOCAL') {
            if ($householdId <= 0) throw new RuntimeException('Ho gia dinh la bat buoc');
            $household = $this->fetchOne('SELECT id,head_citizen_name,address,area_code FROM households h WHERE h.id=:id AND '.$this->tenantWhere('h','households').' AND h.status NOT IN ("DELETED","ENDED","MERGED","TRANSFERRED_OUT","MOVED_OUT","INACTIVE")', $this->withTenant(['id'=>$householdId]));
            if (!$household) throw new RuntimeException('Khong tim thay ho gia dinh');
        } else {
            $householdId = 0;
        }
        $area = trim((string)($data['area_code'] ?? $data['areaCode'] ?? ''));
        $manual = $ownerType === 'EXTERNAL' || ($data['area_mode'] ?? '') === 'manual';
        if ($ownerType === 'LOCAL' && ($data['area_mode'] ?? '') === 'household') $area = '';
        if ($manual && $area === '') throw new RuntimeException('Vui lòng nhập khu vực của cơ sở');
        if ($ownerType === 'LOCAL' && $area === (string)($household['area_code'] ?? '')) $area = '';
        if (mb_strlen($area) > 80) throw new RuntimeException('Khu vực tối đa 80 ký tự');
        $externalName = trim((string)($data['external_owner_name'] ?? $data['externalOwnerName'] ?? $data['owner_name'] ?? $data['ownerName'] ?? ''));
        if ($ownerType === 'EXTERNAL' && $externalName === '') throw new RuntimeException('Ten chu the ben ngoai la bat buoc');
        $type = strtoupper(trim((string)($data['facility_type'] ?? $data['facilityType'] ?? 'HOUSEHOLD')));
        if (!isset(self::FACILITY_TYPES[$type])) $type='HOUSEHOLD';
        $status = strtoupper(trim((string)($data['status'] ?? 'ACTIVE')));
        if (!isset(self::STATUS_LABELS[$status]) || $status === 'DELETED') $status='ACTIVE';
        $externalPhone = trim((string)($data['owner_phone'] ?? $data['ownerPhone'] ?? $data['external_owner_contact'] ?? $data['externalOwnerContact'] ?? $data['phone'] ?? '')) ?: null;
        return ['owner_type'=>$ownerType,'owner_phone'=>$ownerType === 'EXTERNAL' ? $externalPhone : null,'household_id'=>$ownerType === 'LOCAL' ? $householdId : null,'external_owner_name'=>$ownerType === 'EXTERNAL' ? $externalName : null,'external_owner_contact'=>$ownerType === 'EXTERNAL' ? $externalPhone : null,'external_owner_address'=>$ownerType === 'EXTERNAL' ? (trim((string)($data['external_owner_address'] ?? $data['externalOwnerAddress'] ?? $data['address'] ?? '')) ?: null) : null,'owner_name'=>trim((string)($data['owner_name'] ?? $data['ownerName'] ?? $externalName ?: ($household['head_citizen_name'] ?? ''))) ?: null,'facility_name'=>trim((string)($data['facility_name'] ?? $data['facilityName'] ?? '')) ?: null,'facility_type'=>$type,'location'=>trim((string)($data['location'] ?? $data['address'] ?? ($household['address'] ?? ''))) ?: null,'area_code'=>$area === '' ? null : $area,'farming_area_m2'=>$this->nullableDecimal($data['farming_area_m2'] ?? $data['farmingAreaM2'] ?? null),'status'=>$status,'note'=>trim((string)($data['facility_note'] ?? $data['facilityNote'] ?? $data['note'] ?? '')) ?: null,'user'=>$userId];
    }

    private function groupParamsList(array $data, ?int $facilityId = null): array
    {
        $raw = $data['groups'] ?? $data['animal_groups'] ?? null;
        if (is_string($raw)) $raw = json_decode($raw, true);
        $groups = is_array($raw) ? $raw : [['animal_type'=>$data['animal_type'] ?? $data['animalType'] ?? '', 'animal_group'=>$data['animal_group'] ?? $data['animalGroup'] ?? null, 'breed'=>$data['breed'] ?? '', 'quantity'=>$data['quantity'] ?? 0, 'vaccinated'=>$data['vaccinated'] ?? 0, 'vaccine_date'=>$data['vaccine_date'] ?? $data['vaccineDate'] ?? null, 'disease_status'=>$data['disease_status'] ?? $data['diseaseStatus'] ?? 'NONE', 'barn_area'=>$data['barn_area'] ?? $data['barnArea'] ?? '', 'note'=>$data['group_note'] ?? null]];
        $existingLegacy = $facilityId ? $this->existingLegacyGroups($facilityId) : [];
        $out=[];
        foreach ($groups as $item) {
            if (!is_array($item)) continue;
            $animalType = trim((string)($item['animal_type'] ?? $item['animalType'] ?? ''));
            if ($animalType === '') continue;
            if (!in_array($animalType, self::ANIMAL_TYPES, true)) throw new RuntimeException('Loai vat nuoi khong hop le');
            $group = strtoupper(trim((string)($item['animal_group'] ?? $item['animalGroup'] ?? '')));
            if ($animalType === $this->pigType()) {
                $allowed = array_merge(self::PIG_CREATE_GROUPS, array_intersect(self::PIG_LEGACY_GROUPS, $existingLegacy));
                if (!in_array($group, $allowed, true)) throw new RuntimeException('Nhom lon khong hop le');
            } elseif ($animalType === $this->dogType()) {
                if (!in_array($group, self::DOG_GROUPS, true)) throw new RuntimeException('Muc dich nuoi cho khong hop le');
            } else {
                $group = '';
            }
            $disease = strtoupper(trim((string)($item['disease_status'] ?? $item['diseaseStatus'] ?? 'NONE')));
            if (!isset(self::DISEASE_LABELS[$disease])) $disease='NONE';
            $out[]=['animal_type'=>$animalType,'animal_group'=>$group ?: null,'breed'=>trim((string)($item['breed'] ?? '')) ?: null,'quantity'=>max(0,(int)($item['quantity'] ?? 0)),'unit'=>trim((string)($item['unit'] ?? 'con')) ?: 'con','vaccinated'=>!empty($item['vaccinated']) && $item['vaccinated'] !== '0' ? 1 : 0,'vaccine_date'=>trim((string)($item['vaccine_date'] ?? $item['vaccineDate'] ?? '')) ?: null,'disease_status'=>$disease,'barn_area'=>trim((string)($item['barn_area'] ?? $item['barnArea'] ?? '')) ?: null,'note'=>trim((string)($item['note'] ?? '')) ?: null];
        }
        if (!$out) throw new RuntimeException('Can nhap it nhat mot nhom vat nuoi');
        return $out;
    }
    private function replaceGroups(int $facilityId, ?int $householdId, array $groups, int $userId): void
    {
        $this->execute('UPDATE livestock SET status="DELETED", deleted_at=NOW(), deleted_by=:user, updated_by=:user WHERE facility_id=:facility_id AND '.$this->tenantWhere('livestock'), $this->withTenant(['facility_id'=>$facilityId,'user'=>$userId]));
        foreach ($groups as $group) {
            $columns = ['facility_id','household_id','animal_type','animal_group','breed','quantity','unit','vaccinated','vaccine_date','disease_status','barn_area','status','note','created_by','updated_by'];
            $params = $group + ['facility_id'=>$facilityId,'household_id'=>$householdId,'status'=>'ACTIVE','created_by'=>$userId,'updated_by'=>$userId];
            $this->addTenantInsert('livestock', $columns, $params);
            $this->insert('INSERT INTO livestock ('.implode(',',$columns).') VALUES (:'.implode(',:',$columns).')', $params);
        }
    }

    private function existingLegacyGroups(int $facilityId): array
    {
        $rows = $this->fetchAll('SELECT DISTINCT animal_group FROM livestock WHERE facility_id=:facility_id AND status <> "DELETED" AND animal_group IN ("UNCLASSIFIED","PIG_BOAR") AND '.$this->tenantWhere('livestock'), $this->withTenant(['facility_id'=>$facilityId]));
        return array_values(array_filter(array_map(fn($r)=>strtoupper((string)($r['animal_group'] ?? '')), $rows)));
    }

    // Keep existing plain-text notes readable. Only facilities with measurements need structured storage.
    private function facilityDetails(?string $stored): array
    {
        $details = ['note'=>$stored ?? '', 'biogas_area_m2'=>null, 'settling_area_m2'=>null, 'pig_housing'=>''];
        if (!str_starts_with($stored ?? '', '{"livestock_details_v1":')) return $details;
        $record = json_decode($stored, true)['livestock_details_v1'] ?? null;
        if (!is_array($record) || !is_string($record['note'] ?? null)) return $details;
        return array_intersect_key($record, $details) + $details;
    }

    private function storeFacilityDetails(array $data, ?string $note, ?int $id): ?string
    {
        $fields = ['biogas_area_m2'=>'bể biogas', 'settling_area_m2'=>'bể lắng'];
        $previous = [];
        if ($id && (array_diff_key($fields, $data) || !array_key_exists('pig_housing', $data))) {
            $row = $this->fetchOne('SELECT note FROM livestock_facilities WHERE id=:id AND '
                .$this->tenantWhere('livestock_facilities'), $this->withTenant(['id'=>$id]));
            $previous = $this->facilityDetails($row['note'] ?? null);
        }
        $housing = trim((string)($data['pig_housing'] ?? $previous['pig_housing'] ?? ''));
        if ($housing !== '' && !isset(self::PIG_HOUSING[$housing])) throw new RuntimeException('Kiểu chuồng nuôi lợn không hợp lệ.');
        $record = ['note'=>$note ?? '', 'pig_housing'=>$housing];
        foreach ($fields as $field=>$label) {
            $value = array_key_exists($field, $data) ? $data[$field] : ($previous[$field] ?? null);
            $text = str_replace(',', '.', trim((string)$value));
            if ($text !== '' && !preg_match('/^[0-9]{1,10}(?:[.][0-9]{1,2})?$/D', $text)) {
                throw new RuntimeException('Diện tích '.$label.' phải từ 0 m² và có tối đa 2 chữ số thập phân.');
            }
            $record[$field] = $text === '' ? null : (float)$text;
        }
        if ($housing === '' && $record['biogas_area_m2'] === null && $record['settling_area_m2'] === null
            && !str_starts_with($note ?? '', '{"livestock_details_v1":')) return $note;
        $encoded = json_encode(['livestock_details_v1'=>$record], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        if (strlen($encoded) > 65535) throw new RuntimeException('Ghi chú cơ sở quá dài.');
        return $encoded;
    }

    private function normalizeFacility(array $row): array
    {
        $details = $this->facilityDetails($row['note'] ?? null);
        $details['pig_housing_label'] = self::PIG_HOUSING[$details['pig_housing']] ?? '';
        $groups = $this->parseGroupBlob((string)($row['group_blob'] ?? ''));
        return $details + ['id'=>(int)$row['id'],'facility_id'=>(int)$row['id'],'owner_type'=>(string)($row['owner_type'] ?? 'LOCAL'),'is_external_owner'=>(string)($row['owner_type'] ?? 'LOCAL') === 'EXTERNAL','owner_phone'=>(string)($row['owner_phone'] ?? $row['external_owner_contact'] ?? ''),'household_id'=>$row['household_id'] !== null ? (int)$row['household_id'] : null,'household_code'=>(string)($row['household_code'] ?? ''),'head_citizen_name'=>(string)($row['head_citizen_name'] ?? ''),'external_owner_name'=>(string)($row['external_owner_name'] ?? ''),'external_owner_contact'=>(string)($row['external_owner_contact'] ?? $row['owner_phone'] ?? ''),'external_owner_address'=>(string)($row['external_owner_address'] ?? ''),'owner_name'=>(string)($row['owner_name'] ?? $row['external_owner_name'] ?? $row['head_citizen_name'] ?? ''),'facility_name'=>(string)($row['facility_name'] ?? ''),'facility_type'=>(string)($row['facility_type'] ?? 'HOUSEHOLD'),'facility_type_label'=>self::FACILITY_TYPES[$row['facility_type'] ?? 'HOUSEHOLD'] ?? "H\u{1ED9} ch\u{0103}n nu\u{00F4}i",'location'=>(string)($row['location'] ?? $row['external_owner_address'] ?? $row['household_address'] ?? ''),'address'=>(string)($row['external_owner_address'] ?? $row['household_address'] ?? ''),'phone'=>(string)($row['owner_phone'] ?? $row['external_owner_contact'] ?? $row['household_phone'] ?? ''),'household_area_code'=>(string)($row['household_area_code'] ?? ''),'area_override'=>trim((string)($row['area_code'] ?? '')) !== '' && (string)$row['area_code'] !== (string)($row['household_area_code'] ?? ''),'area_code'=>(string)(trim((string)($row['area_code'] ?? '')) !== '' ? $row['area_code'] : ($row['household_area_code'] ?? '')),'farming_area_m2'=>$row['farming_area_m2']!==null&&$row['farming_area_m2']!==''?(float)$row['farming_area_m2']:null,'animal_types'=>array_values(array_unique(array_map(fn($g)=>$g['animal_type'],$groups))),'animal_summary'=>$this->animalSummary($groups),'group_summary'=>implode('; ',array_map(fn($g)=>$g['group_label'].': '.$g['quantity'],$groups)),'group_count'=>(int)($row['group_count'] ?? count($groups)),'total_quantity'=>(int)($row['total_quantity'] ?? array_sum(array_column($groups,'quantity'))),'quantity'=>(int)($row['total_quantity'] ?? 0),'pig_total'=>(int)($row['pig_total'] ?? 0),'pig_sow_total'=>(int)($row['pig_sow_total'] ?? 0),'pig_boar_total'=>(int)($row['pig_boar_total'] ?? 0),'piglet_total'=>(int)($row['piglet_total'] ?? 0),'pig_meat_total'=>(int)($row['pig_meat_total'] ?? 0),'dog_total'=>(int)($row['dog_total'] ?? 0),'dog_vaccinated_total'=>(int)($row['dog_vaccinated_total'] ?? 0),'dog_unrecorded_vaccination_total'=>(int)($row['dog_unrecorded_vaccination_total'] ?? 0),'status'=>(string)($row['status'] ?? 'ACTIVE'),'status_label'=>self::STATUS_LABELS[$row['status'] ?? 'ACTIVE'] ?? "\u{0110}ang ho\u{1EA1}t \u{0111}\u{1ED9}ng",'latitude'=>$row['latitude']!==null&&$row['latitude']!==''?(float)$row['latitude']:null,'longitude'=>$row['longitude']!==null&&$row['longitude']!==''?(float)$row['longitude']:null,'created_at'=>$row['created_at'] ?? null,'updated_at'=>$row['updated_at'] ?? null,'groups'=>$groups];
    }

    private function parseGroupBlob(string $blob): array
    {
        if ($blob === '') return [];
        $groups=[];
        foreach (explode(chr(30), $blob) as $part) {
            $p = explode(chr(31), $part, 10);
            if (count($p) < 10) continue;
            [$id,$type,$group,$breed,$qty,$vaccinated,$vaccineDate,$disease,$barn,$note] = $p;
            $groups[] = ['id'=>(int)$id,'animal_type'=>$type,'animal_group'=>$group ?: null,'group_label'=>$this->groupLabel($type,$group),'breed'=>$breed,'quantity'=>(int)$qty,'unit'=>'con','vaccinated'=>(int)$vaccinated===1,'vaccine_date'=>$vaccineDate ?: null,'disease_status'=>$disease,'disease_status_label'=>self::DISEASE_LABELS[$disease] ?? "Kh\u{00F4}ng c\u{00F3} d\u{1ECB}ch",'barn_area'=>$barn,'note'=>$note];
        }
        return $groups;
    }

    private function animalSummary(array $groups): string
    {
        $totals=[];
        foreach ($groups as $g) $totals[$g['animal_type']] = ($totals[$g['animal_type']] ?? 0) + (int)$g['quantity'];
        return implode(', ', array_map(fn($type,$qty)=>$type.': '.$qty, array_keys($totals), array_values($totals)));
    }

    private function groupLabel(string $animalType, ?string $group): string
    {
        if ($group && isset(self::ANIMAL_GROUPS[$group])) return self::ANIMAL_GROUPS[$group]['label'];
        return $animalType;
    }

    private function facilityExists(int $id): bool
    {
        return (bool)$this->fetchOne('SELECT id FROM livestock_facilities WHERE id=:id AND status <> "DELETED" AND '.$this->tenantWhere('livestock_facilities'), $this->withTenant(['id'=>$id]));
    }

    private function areaCatalog(): array
    {
        return $this->fetchAll('SELECT area_code AS value,area_code AS label FROM households
            WHERE COALESCE(area_code,"") <> "" AND '.$this->tenantWhere('households').'
            UNION SELECT area_code,area_code FROM livestock_facilities
            WHERE status <> "DELETED" AND COALESCE(area_code,"") <> "" AND '.$this->tenantWhere('livestock_facilities').'
            ORDER BY label', $this->withTenant());
    }

    private function nullableDecimal(mixed $value): ?float
    {
        if ($value === null || trim((string)$value) === '') return null;
        return max(0, (float)$value);
    }

    private function requiredColumnContracts(): array
    {
        return [
            'livestock_facilities' => [
                'id' => 'bigint(20) unsigned|NO|NULL|auto_increment',
                'village_id' => 'bigint(20) unsigned|YES|NULL|',
                'owner_type' => "enum('local','external')|NO|LOCAL|",
                'owner_phone' => 'varchar(120)|YES|NULL|',
                'household_id' => 'bigint(20) unsigned|YES|NULL|',
                'external_owner_name' => 'varchar(180)|YES|NULL|',
                'external_owner_contact' => 'varchar(120)|YES|NULL|',
                'external_owner_address' => 'varchar(255)|YES|NULL|',
                'owner_name' => 'varchar(160)|YES|NULL|',
                'facility_name' => 'varchar(180)|YES|NULL|',
                'facility_type' => "enum('household','small_farm','farm')|NO|HOUSEHOLD|",
                'location' => 'varchar(255)|YES|NULL|',
                'area_code' => 'varchar(80)|YES|NULL|',
                'farming_area_m2' => 'decimal(12,2)|YES|NULL|',
                'status' => "enum('active','paused','inactive','deleted')|NO|ACTIVE|",
                'note' => 'text|YES|NULL|',
                'created_at' => 'datetime|NO|current_timestamp()|',
                'updated_at' => 'datetime|YES|NULL|on update current_timestamp()',
                'created_by' => 'bigint(20) unsigned|YES|NULL|',
                'updated_by' => 'bigint(20) unsigned|YES|NULL|',
                'deleted_at' => 'datetime|YES|NULL|',
                'deleted_by' => 'bigint(20) unsigned|YES|NULL|',
            ],
            'livestock' => [
                'id' => 'bigint(20) unsigned|NO|NULL|auto_increment',
                'village_id' => 'bigint(20) unsigned|NO|1|',
                'facility_id' => 'bigint(20) unsigned|YES|NULL|',
                'household_id' => 'bigint(20) unsigned|YES|NULL|',
                'animal_type' => 'varchar(80)|NO|NULL|',
                'animal_group' => 'varchar(80)|YES|NULL|',
                'breed' => 'varchar(120)|YES|NULL|',
                'quantity' => 'int(10) unsigned|NO|0|',
                'unit' => 'varchar(30)|NO|con|',
                'vaccinated' => 'tinyint(1)|NO|0|',
                'vaccine_date' => 'date|YES|NULL|',
                'disease_status' => "enum('none','suspected','infected','recovered')|NO|NONE|",
                'barn_area' => 'varchar(255)|YES|NULL|',
                'status' => "enum('active','paused','inactive','deleted')|NO|ACTIVE|",
                'note' => 'text|YES|NULL|',
                'created_at' => 'datetime|NO|current_timestamp()|',
                'updated_at' => 'datetime|YES|NULL|on update current_timestamp()',
                'created_by' => 'bigint(20) unsigned|YES|NULL|',
                'updated_by' => 'bigint(20) unsigned|YES|NULL|',
                'deleted_at' => 'datetime|YES|NULL|',
                'deleted_by' => 'bigint(20) unsigned|YES|NULL|',
            ],
        ];
    }

    private function requiredIndexes(): array
    {
        return [
            'livestock_facilities' => [
                'idx_livestock_facility_village' => ['village_id'],
                'idx_livestock_facility_owner_type' => ['owner_type'],
                'idx_livestock_facility_household' => ['household_id'],
                'idx_livestock_facility_type' => ['facility_type'],
                'idx_livestock_facility_status' => ['status'],
                'idx_livestock_facility_area' => ['area_code'],
            ],
            'livestock' => [
                'idx_livestock_village' => ['village_id'],
                'idx_livestock_facility' => ['facility_id'],
                'idx_livestock_household' => ['household_id'],
                'idx_livestock_animal_type' => ['animal_type'],
                'idx_livestock_animal_group' => ['animal_group'],
                'idx_livestock_status' => ['status'],
                'idx_livestock_vaccinated' => ['vaccinated'],
            ],
        ];
    }

    private function requiredForeignKeys(): array
    {
        return [
            'livestock_facilities' => [
                ['fk_livestock_facility_household', 'household_id', 'households', 'id', 'RESTRICT'],
            ],
            'livestock' => [
                ['fk_livestock_household', 'household_id', 'households', 'id', 'RESTRICT'],
                ['fk_livestock_facility', 'facility_id', 'livestock_facilities', 'id', 'SET NULL'],
            ],
        ];
    }

    private function tableExists(string $table): bool
    {
        $row = $this->fetchOne('SELECT COUNT(*) AS total FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=:table', ['table' => $table]);
        return (int)($row['total'] ?? 0) > 0;
    }

    private function columnContract(string $table, string $column): ?string
    {
        $row = $this->fetchOne('SELECT COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT, EXTRA FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=:table AND COLUMN_NAME=:column', ['table' => $table, 'column' => $column]);
        if (!$row) return null;
        $default = $row['COLUMN_DEFAULT'];
        if (is_string($default) && strlen($default) >= 2 && $default[0] === "'" && substr($default, -1) === "'") {
            $default = substr($default, 1, -1);
        }
        return strtolower((string)$row['COLUMN_TYPE']) . '|' . strtoupper((string)$row['IS_NULLABLE']) . '|' . ($default === null ? 'NULL' : (string)$default) . '|' . strtolower((string)$row['EXTRA']);
    }

    private function indexExists(string $table, string $index, array $columns): bool
    {
        $rows = $this->fetchAll('SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=:table AND INDEX_NAME=:index ORDER BY SEQ_IN_INDEX', ['table' => $table, 'index' => $index]);
        return array_map(fn($row) => (string)$row['COLUMN_NAME'], $rows) === $columns;
    }

    private function foreignKeyExists(string $table, string $constraint, string $column, string $referencedTable, string $referencedColumn, string $deleteRule): bool
    {
        $row = $this->fetchOne(
            'SELECT rc.DELETE_RULE FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE kcu INNER JOIN INFORMATION_SCHEMA.REFERENTIAL_CONSTRAINTS rc ON rc.CONSTRAINT_SCHEMA=kcu.CONSTRAINT_SCHEMA AND rc.CONSTRAINT_NAME=kcu.CONSTRAINT_NAME WHERE kcu.TABLE_SCHEMA=DATABASE() AND kcu.TABLE_NAME=:table AND kcu.CONSTRAINT_NAME=:constraint_name AND kcu.COLUMN_NAME=:column_name AND kcu.REFERENCED_TABLE_NAME=:referenced_table AND kcu.REFERENCED_COLUMN_NAME=:referenced_column',
            ['table' => $table, 'constraint_name' => $constraint, 'column_name' => $column, 'referenced_table' => $referencedTable, 'referenced_column' => $referencedColumn]
        );
        return strtoupper((string)($row['DELETE_RULE'] ?? '')) === $deleteRule;
    }

    private function pigType(): string
    {
        return "L\u{1EE3}n";
    }

    private function pigSql(): string
    {
        return $this->db->quote($this->pigType());
    }

    private function dogType(): string
    {
        return "Ch\u{00F3}";
    }

    private function dogSql(): string
    {
        return $this->db->quote($this->dogType());
    }
    private function table(string $title, array $headers, array $rows, array $filters): array
    {
        return ['title'=>$title,'headers'=>$headers,'rows'=>$rows,'totalRows'=>count($rows),'filters'=>$filters,'generatedAt'=>date('c')];
    }
}
