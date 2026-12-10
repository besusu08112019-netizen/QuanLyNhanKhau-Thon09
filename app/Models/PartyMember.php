<?php

namespace App\Models;

use App\Core\BaseModel;
use App\Policies\AgePolicy;

final class PartyMember extends BaseModel
{
    private const MEMBER_TYPE_COUNTS_SQL = "COALESCE(SUM(pm.member_type='OFFICIAL'),0) AS official,
        COALESCE(SUM(pm.member_type='PROBATIONARY'),0) AS probationary";

    private static array $schemaReady = [];

    public const MEMBER_TYPES = [
        'OFFICIAL' => 'Đảng viên chính thức',
        'PROBATIONARY' => 'Đảng viên dự bị',
    ];

    public const STATUS_LABELS = [
        'ACTIVE' => 'Đang sinh hoạt',
        'TRANSFERRED_OUT' => 'Chuyển sinh hoạt đi',
        'TRANSFERRED_IN' => 'Chuyển sinh hoạt đến',
        'EXEMPT' => 'Miễn sinh hoạt',
        'TEMP_EXEMPT' => 'Tạm miễn sinh hoạt',
        'RETIRED' => 'Nghỉ hưu',
        'DECEASED' => 'Từ trần',
        'LEFT_PARTY' => 'Ra khỏi Đảng',
        'DELETED' => 'Đã xóa',
    ];

    public const PARTY_STATUS_LABELS = [
        'ACTIVE' => 'Đang sinh hoạt tại chi bộ',
        'TEMPORARY' => 'Sinh hoạt tạm thời',
        'EXEMPT' => 'Miễn sinh hoạt Đảng',
        'AWAY' => 'Đi làm ăn xa',
        'TRANSFERRED' => 'Chuyển sinh hoạt Đảng',
        'LEFT_PARTY' => 'Ra khỏi Đảng',
        'DECEASED' => 'Từ trần',
    ];

    private const ACTIVE_PARTY_STATUSES = ['ACTIVE', 'TEMPORARY'];
    private const LEGACY_STATUS_MAP = [
        'TRANSFERRED_OUT' => 'TRANSFERRED',
        'TRANSFERRED_IN' => 'TEMPORARY',
        'TEMP_EXEMPT' => 'EXEMPT',
        'RETIRED' => 'EXEMPT',
    ];

    public function ensureSchema(): void
    {
        $this->assertSchemaReady();
    }

    private function assertSchemaReady(): void
    {
        $database = (string) (($this->fetchOne('SELECT DATABASE() AS name') ?: [])['name'] ?? '');
        if ($database !== '' && isset(self::$schemaReady[$database])) {
            return;
        }

        $requiredColumns = [
            'party_members' => [
                'id',
                'village_id',
                'citizen_id',
                'person_id',
                'full_name',
                'date_of_birth',
                'gender',
                'identity_number',
                'address',
                'phone',
                'party_member_code',
                'party_card_number',
                'joined_party_date',
                'official_party_date',
                'branch_name',
                'parent_party_org',
                'party_position',
                'government_position',
                'education_level',
                'professional_level',
                'political_theory_level',
                'member_type',
                'activity_status',
                'party_status',
                'status_changed_at',
                'status_reason',
                'decision_number',
                'decision_date',
                'transfer_to',
                'note',
                'medal_status',
                'award_date',
                'award_decision',
                'award_note',
                'status',
                'created_at',
                'updated_at',
                'deleted_at',
                'created_by',
                'updated_by',
                'deleted_by',
            ],
            'party_member_medal_awards' => [
                'id',
                'village_id',
                'party_member_id',
                'medal_years',
                'eligible_date',
                'award_date',
                'award_decision',
                'award_note',
                'created_at',
                'updated_at',
                'created_by',
                'updated_by',
            ],
        ];

        foreach ($requiredColumns as $table => $columns) {
            if (!$this->tableExists($table)) {
                $this->schemaNotReady('missing table ' . $table);
            }
            foreach ($columns as $column) {
                if (!$this->columnExists($table, $column)) {
                    $this->schemaNotReady('missing column ' . $table . '.' . $column);
                }
            }
        }

        $requiredIndexes = [
            'party_members' => [
                'idx_party_members_person' => ['village_id', 'person_id'],
                'idx_party_members_medal' => ['village_id', 'medal_status'],
                'idx_party_members_village' => ['village_id'],
            ],
            'party_member_medal_awards' => [
                'idx_party_medal_awards_member' => ['village_id', 'party_member_id'],
            ],
        ];

        foreach ($requiredIndexes as $table => $indexes) {
            foreach ($indexes as $index => $columns) {
                if (!$this->indexExists($table, $index, $columns)) {
                    $this->schemaNotReady('missing or incompatible index ' . $table . '.' . $index);
                }
            }
        }

        if ($database !== '') {
            self::$schemaReady[$database] = true;
        }
    }

    private function tableExists(string $table): bool
    {
        $row = $this->fetchOne(
            'SELECT COUNT(*) AS total FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table',
            ['table' => $table]
        );
        return (int) ($row['total'] ?? 0) > 0;
    }

    private function indexExists(string $table, string $index, array $columns): bool
    {
        $rows = $this->fetchAll(
            'SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table AND INDEX_NAME = :index ORDER BY SEQ_IN_INDEX',
            ['table' => $table, 'index' => $index]
        );
        return array_map(fn($row) => (string) $row['COLUMN_NAME'], $rows) === $columns;
    }

    private function schemaNotReady(string $reason): void
    {
        throw new \RuntimeException('Party Members schema is not ready; controlled migration/provisioning required: ' . $reason);
    }

    public function catalogs(): array
    {
        $this->ensureSchema();

        return [
            'member_types' => $this->options(self::MEMBER_TYPES),
            'statuses' => $this->options(self::PARTY_STATUS_LABELS),
            'branches' => $this->distinctOptions('branch_name'),
            'positions' => $this->distinctOptions('party_position'),
            'political_theory_levels' => $this->distinctOptions('political_theory_level'),
        ];
    }

    public function paginate(array $filters): array
    {
        $this->ensureSchema();
        [$page, $pageSize, $offset] = $this->page((int) ($filters['page'] ?? 1), (int) ($filters['pageSize'] ?? 20));
        [$where, $params, $order] = $this->where($filters);
        $counts = $this->fetchOne('SELECT COUNT(*) AS total, ' . self::MEMBER_TYPE_COUNTS_SQL . ' ' . $this->memberFrom() . " $where", $params) ?? [];
        $total = (int) ($counts['total'] ?? 0);
        $rows = $this->fetchAll($this->selectSql() . " $where $order LIMIT $pageSize OFFSET $offset", $params);
        $rows = array_map(fn($row) => $this->normalize($row), $rows);
        $histories = $this->badgeMilestones($rows);
        foreach ($rows as &$row) {
            $items = $histories[$row['id']];
            $row['badge_award_count'] = count(array_filter($items, static fn(array $item): bool => $item['award_date'] !== null));
            foreach ($items as $item) {
                if ($item['medal_years'] !== $row['party_years']) continue;
                $row['badge_award_date'] = $item['award_date'];
                $row['badge_award_automatic'] = $item['automatic'];
                break;
            }
        }
        unset($row);
        return $this->paginated($rows, $page, $pageSize, $total, [
            'memberTypeCounts' => [
                'official' => (int) ($counts['official'] ?? 0),
                'probationary' => (int) ($counts['probationary'] ?? 0),
            ],
        ]);
    }

    public function find(int $id, bool $includeDeleted = false): ?array
    {
        $this->ensureSchema();
        $where = ['pm.id=:id', $this->memberScope()];
        if (!$includeDeleted) $where[] = 'pm.status <> "DELETED"';
        $row = $this->fetchOne($this->selectSql() . ' WHERE ' . implode(' AND ', $where), $this->withTenant(['id' => $id]));
        return $row ? $this->normalize($row) : null;
    }

    public function badgeHistory(int $id): ?array
    {
        $row = $this->find($id);
        if (!$row) return null;
        return ['id' => $id, 'full_name' => $row['full_name'], 'party_years' => $row['party_years'], 'items' => $this->badgeMilestones([$row])[$id]];
    }

    private function badgeMilestones(array $members): array
    {
        if (!$members) return [];
        $params = [];
        foreach (array_column($members, 'id') as $i => $id) $params['member_' . $i] = $id;
        $ids = ':' . implode(', :', array_keys($params));
        $params = $this->withTenant($params);
        $awards = [];
        foreach ($this->fetchAll('SELECT party_member_id, medal_years, award_date FROM party_member_medal_awards
            WHERE party_member_id IN (' . $ids . ') AND ' . $this->tenantWhere('party_member_medal_awards'), $params) as $award) {
            $awards[(int) $award['party_member_id']][(int) $award['medal_years']] = $award['award_date'];
        }
        $overrides = [];
        foreach ($this->fetchAll("SELECT entity_id, metadata FROM audit_logs
            WHERE module='party_members' AND action='badge_receipt' AND entity_id IN ($ids) AND "
            . $this->tenantWhere('audit_logs') . ' ORDER BY id DESC', $params) as $event) {
            $metadata = json_decode($event['metadata'] ?? '', true);
            if (!isset($metadata['medal_years']) || !array_key_exists('award_date', $metadata)) continue;
            $overrides[(int) $event['entity_id']][(int) $metadata['medal_years']] ??= $metadata['award_date'] === null;
        }

        $histories = [];
        foreach ($members as $row) {
            $id = $row['id'];
            $histories[$id] = $this->resolveBadgeMilestones($row, $awards[$id] ?? [], $overrides[$id] ?? []);
        }
        return $histories;
    }

    private function resolveBadgeMilestones(array $row, array $awards, array $overrides): array
    {
        $items = [];
        foreach ($awards as $years => $date) {
            $items[$years] = ['medal_years' => $years, 'award_date' => $date, 'automatic' => false];
            if (!empty($row['joined_party_date']) && $date < $this->badgeAnniversary($row['joined_party_date'], $years)) {
                $items[$years]['early'] = true;
            }
        }
        for ($years = AgePolicy::PARTY_BADGE_MIN_YEARS; $years <= ($row['party_years'] ?? 0); $years += AgePolicy::PARTY_BADGE_INTERVAL_YEARS) {
            if (isset($items[$years])) continue;
            $date = null;
            if (!($overrides[$years] ?? false) && in_array($row['party_status'], self::ACTIVE_PARTY_STATUSES, true)) {
                $anniversary = $this->badgeAnniversary($row['joined_party_date'], $years);
                if ($anniversary < $row['badge_reference_date']) $date = $anniversary;
            }
            $items[$years] = ['medal_years' => $years, 'award_date' => $date, 'automatic' => $date !== null];
        }
        $currentYears = $row['party_years'];
        if ($currentYears !== null) {
            $next = max(AgePolicy::PARTY_BADGE_MIN_YEARS,
                (intdiv($currentYears, AgePolicy::PARTY_BADGE_INTERVAL_YEARS) + 1) * AgePolicy::PARTY_BADGE_INTERVAL_YEARS);
            $window = $this->earlyBadgeWindow($row['joined_party_date'], $next);
            if ($window && $row['badge_reference_date'] >= $window['early_from']) {
                $items[$next] = ($items[$next] ?? ['medal_years' => $next, 'award_date' => null, 'automatic' => false]) + $window;
            }
        }
        ksort($items, SORT_NUMERIC);
        return array_values($items);
    }

    private function badgeAnniversary(string $date, int $years): string
    {
        $start = new \DateTimeImmutable($date);
        $year = (int) $start->format('Y') + $years;
        $month = (int) $start->format('m');
        $lastDay = (int) $start->setDate($year, $month, 1)->format('t');
        return $start->setDate($year, $month, min((int) $start->format('d'), $lastDay))->format('Y-m-d');
    }

    private function earlyBadgeWindow(string $joined, int $years): ?array
    {
        if ($years < 30 || $years > 95 || $years % 5 !== 0) return null;
        $anniversary = $this->badgeAnniversary($joined, $years);
        return [
            'eligible_date' => $anniversary,
            'early_from' => $this->badgeAnniversary($anniversary, $years >= 70 ? -2 : -1),
        ];
    }

    private function validateBadgeDate(array $row, int $years, ?string $date, bool $alreadyRecorded): void
    {
        $anniversary = $this->badgeAnniversary($row['joined_party_date'], $years);
        if ($date === null) {
            if ($row['party_years'] >= $years || $alreadyRecorded) return;
        } elseif ($date >= $anniversary && $row['party_years'] >= $years) {
            return;
        } else {
            $window = $this->earlyBadgeWindow($row['joined_party_date'], $years);
            if ($window && $date >= $window['early_from'] && $date < $anniversary) return;
        }
        throw new \InvalidArgumentException('Ngày nhận nằm ngoài khoảng thời gian được xét tặng sớm của mốc Huy hiệu này.');
    }

    public function saveBadgeReceipt(int $id, int $years, ?string $date, int $userId): array
    {
        $this->ensureSchema();
        $params = $this->withTenant(['id' => $id, 'years' => $years]);
        $member = $this->fetchOne('SELECT pm.id FROM party_members pm WHERE pm.id=:id AND '
            . $this->tenantWhere('pm', 'party_members') . ' FOR UPDATE', $params);
        $row = $member ? $this->find($id) : null;
        if (!$row || $row['party_years'] === null
            || $years < AgePolicy::PARTY_BADGE_MIN_YEARS
            || $years % AgePolicy::PARTY_BADGE_INTERVAL_YEARS !== 0) {
            throw new \InvalidArgumentException('Mốc Huy hiệu đã thay đổi hoặc hồ sơ không còn thuộc danh sách. Hãy tải lại.');
        }
        $where = 'party_member_id=:id AND medal_years=:years AND ' . $this->tenantWhere('party_member_medal_awards');
        $before = $this->fetchOne('SELECT * FROM party_member_medal_awards WHERE ' . $where, $params);
        $this->validateBadgeDate($row, $years, $date, $before !== null);
        if ($date === null) {
            $this->execute('DELETE FROM party_member_medal_awards WHERE ' . $where, $params);
        } else {
            $this->execute(
                'INSERT INTO party_member_medal_awards (village_id, party_member_id, medal_years, eligible_date, award_date, created_by, updated_by)
                 VALUES (:village_id, :id, :years, DATE_ADD(:joined, INTERVAL :years YEAR), :award_date, :user, :user)
                 ON DUPLICATE KEY UPDATE award_date=VALUES(award_date), updated_by=VALUES(updated_by)',
                $params + ['joined' => $row['joined_party_date'], 'award_date' => $date, 'user' => $userId]
            );
        }
        return ['before' => $before, 'award_date' => $date];
    }

    public function searchCitizens(string $query, int $limit = 10): array
    {
        $this->ensureSchema();
        $query = trim($query);
        if (mb_strlen($query) < 2) return [];
        $keyword = '%' . mb_strtolower($query, 'UTF-8') . '%';
        $rows = $this->fetchAll(
            'SELECT c.id, c.citizen_code, c.full_name, c.date_of_birth, c.gender, c.identity_number, c.phone, h.household_code, h.address
             FROM citizens c
             INNER JOIN households h ON h.id=c.household_id
             LEFT JOIN party_members pm ON pm.citizen_id=c.id AND pm.village_id=c.village_id
             WHERE c.status <> "DELETED" AND ' . $this->activeHouseholdWhere('h') . '
               AND pm.id IS NULL
               AND ' . $this->tenantWhere('c', 'citizens') . ' AND ' . $this->tenantWhere('h', 'households') . '
               AND (LOWER(c.full_name) LIKE :q OR LOWER(c.citizen_code) LIKE :q OR LOWER(COALESCE(c.identity_number,"")) LIKE :q OR LOWER(h.household_code) LIKE :q)
             ORDER BY c.full_name ASC, c.citizen_code ASC
             LIMIT ' . max(1, min(20, $limit)),
            $this->withTenant(['q' => $keyword])
        );
        return array_map(fn($row) => [
            'id' => (int) $row['id'],
            'citizen_code' => (string) ($row['citizen_code'] ?? ''),
            'full_name' => (string) ($row['full_name'] ?? ''),
            'date_of_birth' => $row['date_of_birth'] ?? null,
            'age' => $this->age($row['date_of_birth'] ?? null),
            'gender' => (string) ($row['gender'] ?? ''),
            'identity_number' => (string) ($row['identity_number'] ?? ''),
            'phone' => (string) ($row['phone'] ?? ''),
            'household_code' => (string) ($row['household_code'] ?? ''),
            'address' => (string) ($row['address'] ?? ''),
        ], $rows);
    }

    public function upsert(array $data, int $userId, ?int $id = null): array
    {
        $this->ensureSchema();
        if ($id && !$this->find($id)) throw new \RuntimeException('Không tìm thấy hồ sơ Đảng viên');
        $params = $this->params($data, $userId, $id);
        if ($id) {
            $params['id'] = $id;
            $this->execute(
                'UPDATE party_members SET full_name=:full_name, date_of_birth=:date_of_birth, gender=:gender, identity_number=:identity_number, phone=:phone, address=:address, party_card_number=:party_card_number, joined_party_date=:joined_party_date, official_party_date=:official_party_date, branch_name=:branch_name, parent_party_org=:parent_party_org, party_position=:party_position, government_position=:government_position, education_level=:education_level, professional_level=:professional_level, political_theory_level=:political_theory_level, member_type=:member_type, activity_status=:activity_status, party_status=:party_status, status_changed_at=:status_changed_at, status_reason=:status_reason, decision_number=:decision_number, decision_date=:decision_date, transfer_to=:transfer_to, note=:note, updated_by=:user WHERE id=:id AND ' . $this->tenantWhere('party_members'),
                $this->withTenant($params)
            );
            $row = $this->find($id);
        } else {
            $columns = ['citizen_id','full_name','date_of_birth','gender','identity_number','phone','address','party_card_number','joined_party_date','official_party_date','branch_name','parent_party_org','party_position','government_position','education_level','professional_level','political_theory_level','member_type','activity_status','party_status','status_changed_at','status_reason','decision_number','decision_date','transfer_to','note','status','created_by','updated_by'];
            $insert = $params + ['status' => 'ACTIVE', 'created_by' => $userId, 'updated_by' => $userId];
            $this->addTenantInsert('party_members', $columns, $insert);
            $newId = $this->insert('INSERT INTO party_members (' . implode(',', $columns) . ') VALUES (:' . implode(',:', $columns) . ')', $insert);
            $row = $this->find($newId);
        }
        $this->syncCitizenPartyFlag((int) $params['citizen_id'], $this->isCurrentPartyMember($params['party_status']), $userId);
        return $row ?: [];
    }

    public function softDelete(int $id, int $userId): void
    {
        $this->ensureSchema();
        $row = $this->find($id);
        if (!$row) throw new \RuntimeException('Không tìm thấy hồ sơ Đảng viên');
        $this->execute('UPDATE party_members SET party_status="LEFT_PARTY", activity_status="LEFT_PARTY", status_changed_at=CURDATE(), status_reason=COALESCE(status_reason,"Chuyển thao tác xóa thành trạng thái ra khỏi Đảng"), updated_by=:updated_by WHERE id=:id AND ' . $this->tenantWhere('party_members'), $this->withTenant(['id' => $id, 'updated_by' => $userId]));
        $this->syncCitizenPartyFlag((int) $row['citizen_id'], false, $userId);
    }

    public function restore(int $id, int $userId): array
    {
        $this->ensureSchema();
        $row = $this->find($id, true);
        if (!$row) throw new \RuntimeException('Không tìm thấy hồ sơ Đảng viên');
        $this->execute('UPDATE party_members SET status="ACTIVE", deleted_at=NULL, deleted_by=NULL, updated_by=:user WHERE id=:id AND ' . $this->tenantWhere('party_members'), $this->withTenant(['id' => $id, 'user' => $userId]));
        $this->syncCitizenPartyFlag((int) $row['citizen_id'], $this->isCurrentPartyMember($row['party_status'] ?? 'ACTIVE'), $userId);
        return $this->find($id) ?: [];
    }

    public function dashboard(array $filters = []): array
    {
        $this->ensureSchema();
        [$where, $params] = $this->where($filters, false, true);
        $badgeDue = $this->badgeDueCondition();
        $row = $this->fetchOne(
            'SELECT COUNT(*) AS total, ' . self::MEMBER_TYPE_COUNTS_SQL . ",
                COALESCE(SUM(CASE WHEN COALESCE(c.gender,pm.gender)='Nam' THEN 1 ELSE 0 END),0) AS male,
                COALESCE(SUM(CASE WHEN COALESCE(c.gender,pm.gender)='Nữ' THEN 1 ELSE 0 END),0) AS female,
                COALESCE(SUM(CASE WHEN pm.party_status='AWAY' THEN 1 ELSE 0 END),0) AS away,
                COALESCE(SUM(CASE WHEN pm.party_status='EXEMPT' THEN 1 ELSE 0 END),0) AS exempt,
                COALESCE(SUM(CASE WHEN pm.party_status='TRANSFERRED' THEN 1 ELSE 0 END),0) AS transferred,
                COALESCE(SUM(CASE WHEN $badgeDue THEN 1 ELSE 0 END),0) AS badge_due
             " . $this->memberFrom() . " $where",
            $params
        ) ?: [];
        return array_map('intval', [
            'total' => $row['total'] ?? 0,
            'official' => $row['official'] ?? 0,
            'probationary' => $row['probationary'] ?? 0,
            'male' => $row['male'] ?? 0,
            'female' => $row['female'] ?? 0,
            'away' => $row['away'] ?? 0,
            'exempt' => $row['exempt'] ?? 0,
            'transferred' => $row['transferred'] ?? 0,
            'badge_due' => $row['badge_due'] ?? 0,
        ]);
    }

    public function charts(array $filters = []): array
    {
        $this->ensureSchema();
        [$where, $params] = $this->where($filters, false, true);
        $age = $this->memberAgeSql();
        $from = $this->memberFrom();
        return [
            'age' => $this->fetchAll("SELECT CASE WHEN $age IS NULL THEN 'Chưa cập nhật' WHEN $age < " . AgePolicy::PARTY_MEMBER_AGE_UNDER_30_MAX_EXCLUSIVE . " THEN 'Dưới 30' WHEN $age < " . AgePolicy::PARTY_MEMBER_AGE_30_39_MAX_EXCLUSIVE . " THEN '30-39' WHEN $age < " . AgePolicy::PARTY_MEMBER_AGE_40_49_MAX_EXCLUSIVE . " THEN '40-49' WHEN $age < " . AgePolicy::PARTY_MEMBER_AGE_50_59_MAX_EXCLUSIVE . " THEN '50-59' ELSE '60+' END AS label, COUNT(*) AS value $from $where GROUP BY label ORDER BY MIN($age)", $params),
            'gender' => $this->fetchAll("SELECT COALESCE(NULLIF(COALESCE(c.gender,pm.gender),''),'Khác') AS label, COUNT(*) AS value $from $where GROUP BY label ORDER BY value DESC", $params),
            'branch' => $this->fetchAll("SELECT COALESCE(NULLIF(pm.branch_name,''),'Chưa cập nhật') AS label, COUNT(*) AS value $from $where GROUP BY label ORDER BY value DESC, label LIMIT 12", $params),
        ];
    }

    public function report(string $mode, array $filters = []): array
    {
        if ($mode === 'official') $filters['member_type'] = 'OFFICIAL';
        if ($mode === 'probationary') $filters['member_type'] = 'PROBATIONARY';
        if ($mode === 'status') $filters['party_status'] = 'ALL';
        $this->ensureSchema();
        [$where, $params, $order] = $this->where($filters);
        $items = array_map(fn($row) => $this->normalize($row), $this->fetchAll($this->selectSql() . " $where $order", $params));
        $title = match ($mode) {
            'branch' => 'Báo cáo Đảng viên theo chi bộ',
            'age' => 'Báo cáo Đảng viên theo độ tuổi',
            'gender' => 'Báo cáo Đảng viên theo giới tính',
            'position' => 'Báo cáo Đảng viên theo chức vụ',
            'official' => 'Danh sách Đảng viên chính thức',
            'probationary' => 'Danh sách Đảng viên dự bị',
            'status' => 'Báo cáo tình trạng sinh hoạt Đảng',
            default => 'Danh sách Đảng viên',
        };
        $rows = [];
        foreach ($items as $index => $r) {
            $rows[] = [
                $index + 1,
                $r['full_name'],
                trim((string) ($r['party_card_number'] ?? '')),
                $r['branch_name'],
                $r['party_position'],
                $r['member_type_label'],
                $r['party_status_label'],
                $this->date($r['status_changed_at'] ?? null),
                $r['status_reason'] ?? '',
                $this->date($r['joined_party_date']),
                $this->date($r['official_party_date']),
                $r['gender'],
                $this->date($r['date_of_birth']),
            ];
        }
        return [
            'title' => $title,
            'headers' => ['STT','Họ tên','Số thẻ Đảng viên','Chi bộ','Chức vụ','Loại Đảng viên','Trạng thái','Ngày đổi trạng thái','Lý do','Ngày vào Đảng','Ngày chính thức','Giới tính','Ngày sinh'],
            'rows' => $rows,
            'totalRows' => count($items),
            'filters' => $filters,
            'summary' => $mode === 'status' ? $this->statusSummary($filters) : ['Tổng số Đảng viên' => count($items)],
            'meta' => [
                'period_label' => $this->filterSummary($filters),
                'report_date' => 'Ngày xuất: ' . date('d/m/Y H:i:s'),
            ],
            'orientation' => 'landscape',
            'generatedAt' => date('c')
        ];
    }

    private function selectSql(): string
    {
        return 'SELECT pm.*, c.citizen_code, COALESCE(c.full_name, pm.full_name) AS full_name,
            COALESCE(c.date_of_birth, pm.date_of_birth) AS date_of_birth, COALESCE(c.gender, pm.gender) AS gender,
            COALESCE(c.identity_number, pm.identity_number) AS identity_number, COALESCE(c.phone, pm.phone) AS phone,
            c.education_level AS citizen_education_level, h.household_code, COALESCE(h.address, pm.address) AS address, h.area_code, '
            . $this->partyYearsSql() . ' AS party_years, CURDATE() AS badge_reference_date,
            (SELECT award.award_date FROM party_member_medal_awards award
             WHERE award.village_id=pm.village_id AND award.party_member_id=pm.id
               AND award.medal_years=' . $this->partyYearsSql() . ') AS badge_award_date,
            (SELECT COUNT(*) FROM party_member_medal_awards award
             WHERE award.village_id=pm.village_id AND award.party_member_id=pm.id) AS badge_award_count '
            . $this->memberFrom();
    }

    private function memberFrom(): string
    {
        return 'FROM party_members pm
            LEFT JOIN citizens c ON c.id=pm.citizen_id
            LEFT JOIN households h ON h.id=c.household_id';
    }

    private function memberScope(): string
    {
        return $this->tenantWhere('pm', 'party_members') . ' AND (pm.citizen_id IS NULL OR ('
            . $this->activeHouseholdWhere('h') . ' AND ' . $this->tenantWhere('c', 'citizens') . ' AND '
            . $this->tenantWhere('h', 'households') . '))';
    }

    private function memberAgeSql(): string
    {
        return str_replace('c.date_of_birth', 'COALESCE(c.date_of_birth, pm.date_of_birth)', AgePolicy::ageSql('c'));
    }

    private function partyYearsSql(): string
    {
        return AgePolicy::yearsSinceSql('pm.joined_party_date');
    }

    private function badgeDueCondition(): string
    {
        $years = $this->partyYearsSql();
        return "$years >= " . AgePolicy::PARTY_BADGE_MIN_YEARS
            . " AND MOD($years, " . AgePolicy::PARTY_BADGE_INTERVAL_YEARS . ')=0';
    }

    private function where(array $filters, bool $withOrder = true, bool $activeOnly = false): array
    {
        $badgeDue = ($filters['badge_due'] ?? '') === '1';
        $activeOnly = $activeOnly || $badgeDue;
        $where = ['pm.status <> "DELETED"', '(pm.citizen_id IS NULL OR c.status <> "DELETED")', $this->memberScope()];
        $params = $this->withTenant();
        $search = trim((string) ($filters['search'] ?? $filters['q'] ?? ''));
        if ($search !== '') {
            $params['q'] = '%' . mb_strtolower($search, 'UTF-8') . '%';
            $where[] = '(LOWER(COALESCE(c.full_name,pm.full_name)) LIKE :q OR LOWER(c.citizen_code) LIKE :q OR LOWER(COALESCE(c.identity_number,pm.identity_number,"")) LIKE :q OR LOWER(COALESCE(pm.party_card_number,"")) LIKE :q OR LOWER(COALESCE(pm.branch_name,"")) LIKE :q)';
        }
        foreach (['branch_name' => ['branch','branch_name'], 'party_position' => ['position','party_position'], 'gender' => ['gender'], 'member_type' => ['member_type','memberType'], 'party_status' => ['party_status','partyStatus','activity_status','activityStatus','status']] as $column => $keys) {
            $value = $this->filterValue($filters, $keys);
            if ($value === '') continue;
            if ($activeOnly && $column === 'party_status') continue;
            if ($column === 'party_status' && strtoupper($value) === 'ALL') continue;
            $qualified = $column === 'gender' ? 'COALESCE(c.gender, pm.gender)' : 'pm.' . $column;
            $param = preg_replace('/[^a-z_]/', '', $column);
            $where[] = $qualified . ' = :' . $param;
            $params[$param] = $column === 'gender' ? $value : ($column === 'party_status' ? $this->normalizePartyStatus($value) : strtoupper($value));
            if (in_array($column, ['branch_name', 'party_position'], true)) $params[$param] = $value;
        }
        if ($activeOnly || !$this->hasPartyStatusFilter($filters)) {
            $where[] = 'pm.party_status IN ("' . implode('","', self::ACTIVE_PARTY_STATUSES) . '")';
        }
        if ($badgeDue) $where[] = $this->badgeDueCondition();
        $ageFrom = trim((string) ($filters['age_from'] ?? $filters['ageFrom'] ?? ''));
        if ($ageFrom !== '') { $where[] = $this->memberAgeSql() . ' >= :age_from'; $params['age_from'] = (int) $ageFrom; }
        $ageTo = trim((string) ($filters['age_to'] ?? $filters['ageTo'] ?? ''));
        if ($ageTo !== '') { $where[] = $this->memberAgeSql() . ' <= :age_to'; $params['age_to'] = (int) $ageTo; }
        $sortMap = ['full_name' => 'COALESCE(c.full_name, pm.full_name)', 'party_card_number' => 'pm.party_card_number', 'branch_name' => 'pm.branch_name', 'party_position' => 'pm.party_position', 'member_type' => 'pm.member_type', 'activity_status' => 'pm.party_status', 'party_status' => 'pm.party_status', 'joined_party_date' => 'pm.joined_party_date'];
        $result = ['WHERE ' . implode(' AND ', $where), $params];
        if ($withOrder) $result[] = $this->listOrder($filters, $sortMap, 'full_name', 'ASC', ['pm.id DESC']);
        return $result;
    }

    private function params(array $data, int $userId, ?int $id): array
    {
        $current = $id ? $this->find($id) : null;
        $external = $id ? $current['citizen_id'] === null : ($data['member_source'] ?? '') === 'external';
        $citizenId = $external ? null : (int) ($id ? $current['citizen_id'] : ($data['citizen_id'] ?? $data['citizenId'] ?? 0));
        if ($external) {
            $profile = $data + ($current ?? []);
            if ($this->nullable($profile['full_name'] ?? null) === null) throw new \InvalidArgumentException('Họ tên là bắt buộc đối với đảng viên ngoài thôn');
        } else {
            if ($citizenId <= 0) throw new \InvalidArgumentException('Vui lòng chọn nhân khẩu trong thôn');
            $profile = $this->fetchOne('SELECT c.full_name, c.date_of_birth, c.gender, c.identity_number, c.phone, h.address FROM citizens c INNER JOIN households h ON h.id=c.household_id WHERE c.id=:id AND c.status <> "DELETED" AND ' . $this->activeHouseholdWhere('h') . ' AND ' . $this->tenantWhere('c', 'citizens') . ' AND ' . $this->tenantWhere('h', 'households'), $this->withTenant(['id' => $citizenId]));
            if (!$profile) throw new \RuntimeException('Không tìm thấy nhân khẩu');
            $duplicate = $this->fetchOne('SELECT id FROM party_members WHERE citizen_id=:citizen_id AND ' . $this->tenantWhere('party_members') . ' AND (:id=0 OR id<>:id) LIMIT 1', $this->withTenant(['citizen_id' => $citizenId, 'id' => (int) ($id ?? 0)]));
            if ($duplicate) throw new \RuntimeException('Nhân khẩu này đã có hồ sơ Đảng viên');
        }
        $joined = $this->dateOrNull($data['joined_party_date'] ?? $data['joinedPartyDate'] ?? null);
        $branch = $this->nullable($data['branch_name'] ?? $data['branchName'] ?? null);
        if ($external && ($joined === null || $branch === null)) throw new \InvalidArgumentException('Vui lòng nhập chi bộ và ngày vào Đảng');
        $memberType = strtoupper(trim((string) ($data['member_type'] ?? $data['memberType'] ?? 'OFFICIAL')));
        if (!isset(self::MEMBER_TYPES[$memberType])) $memberType = 'OFFICIAL';
        $partyStatus = $this->normalizePartyStatus($data['party_status'] ?? $data['partyStatus'] ?? $data['activity_status'] ?? $data['activityStatus'] ?? ($current['party_status'] ?? 'ACTIVE'));
        $statusChangedAt = $this->dateOrNull($data['status_changed_at'] ?? $data['statusChangedAt'] ?? null);
        if (!$id || !$current || ($current['party_status'] ?? 'ACTIVE') !== $partyStatus) {
            $statusChangedAt = $statusChangedAt ?: date('Y-m-d');
        } else {
            $statusChangedAt = $statusChangedAt ?: ($current['status_changed_at'] ?? null);
        }
        return [
            'citizen_id' => $citizenId,
            'full_name' => $this->nullable($profile['full_name']),
            'date_of_birth' => $this->dateOrNull($profile['date_of_birth'] ?? null),
            'gender' => $this->nullable($profile['gender'] ?? null),
            'identity_number' => $this->nullable($profile['identity_number'] ?? null),
            'phone' => $this->nullable($profile['phone'] ?? null),
            'address' => $this->nullable($profile['address'] ?? null),
            'party_card_number' => $this->nullable($data['party_card_number'] ?? $data['partyCardNumber'] ?? null),
            'joined_party_date' => $joined,
            'official_party_date' => $this->dateOrNull($data['official_party_date'] ?? $data['officialPartyDate'] ?? null),
            'branch_name' => $branch,
            'parent_party_org' => $this->nullable($data['parent_party_org'] ?? $data['parentPartyOrg'] ?? null),
            'party_position' => $this->nullable($data['party_position'] ?? $data['partyPosition'] ?? null),
            'government_position' => $this->nullable($data['government_position'] ?? $data['governmentPosition'] ?? null),
            'education_level' => $this->nullable($data['education_level'] ?? $data['educationLevel'] ?? null),
            'professional_level' => $this->nullable($data['professional_level'] ?? $data['professionalLevel'] ?? null),
            'political_theory_level' => $this->nullable($data['political_theory_level'] ?? $data['politicalTheoryLevel'] ?? null),
            'member_type' => $memberType,
            'activity_status' => $partyStatus,
            'party_status' => $partyStatus,
            'status_changed_at' => $statusChangedAt,
            'status_reason' => $this->nullable($data['status_reason'] ?? $data['statusReason'] ?? null),
            'decision_number' => $this->nullable($data['decision_number'] ?? $data['decisionNumber'] ?? null),
            'decision_date' => $this->dateOrNull($data['decision_date'] ?? $data['decisionDate'] ?? null),
            'transfer_to' => $this->nullable($data['transfer_to'] ?? $data['transferTo'] ?? null),
            'note' => $this->nullable($data['note'] ?? null),
            'user' => $userId,
        ];
    }

    private function filterSummary(array $filters): string
    {
        $labels = [];
        $map = [
            'branch_name' => 'Chi bộ',
            'member_type' => 'Loại Đảng viên',
            'party_status' => 'Trạng thái',
            'party_position' => 'Chức vụ',
            'gender' => 'Giới tính',
            'age_from' => 'Tuổi từ',
            'age_to' => 'Tuổi đến',
            'search' => 'Từ khóa',
        ];
        foreach ($map as $key => $label) {
            $value = trim((string) ($filters[$key] ?? $filters[lcfirst(str_replace(' ', '', ucwords(str_replace('_', ' ', $key))))] ?? ''));
            if ($value === '') continue;
            if ($key === 'member_type') $value = self::MEMBER_TYPES[strtoupper($value)] ?? $value;
            if ($key === 'party_status') $value = self::PARTY_STATUS_LABELS[$this->normalizePartyStatus($value)] ?? $value;
            $labels[] = $label . ': ' . $value;
        }
        return $labels ? 'Điều kiện lọc: ' . implode('; ', $labels) : 'Điều kiện lọc: Tất cả Đảng viên';
    }

    private function normalize(array $row): array
    {
        $row['id'] = (int) $row['id'];
        $row['citizen_id'] = $row['citizen_id'] !== null ? (int) $row['citizen_id'] : null;
        $row['member_source'] = $row['citizen_id'] === null ? 'external' : 'resident';
        $row['age'] = $this->age($row['date_of_birth'] ?? null);
        $row['party_years'] = isset($row['party_years']) && (int) $row['party_years'] >= 0 ? (int) $row['party_years'] : null;
        $row['badge_award_count'] = (int) ($row['badge_award_count'] ?? 0);
        $row['member_type_label'] = self::MEMBER_TYPES[$row['member_type'] ?? 'OFFICIAL'] ?? (string) ($row['member_type'] ?? '');
        $row['party_status'] = $this->normalizePartyStatus($row['party_status'] ?? $row['activity_status'] ?? 'ACTIVE');
        $row['party_status_label'] = self::PARTY_STATUS_LABELS[$row['party_status']] ?? (string) $row['party_status'];
        $row['activity_status'] = $row['party_status'];
        $row['activity_status_label'] = $row['party_status_label'];
        $row['photo_url'] = null;
        return $row;
    }

    private function syncCitizenPartyFlag(int $citizenId, bool $enabled, int $userId): void
    {
        if ($citizenId <= 0) return;
        $this->execute('UPDATE citizens SET party_member=:party_member, updated_by=:updated_by WHERE id=:id AND ' . $this->tenantWhere('citizens'), $this->withTenant(['id' => $citizenId, 'party_member' => $enabled ? 1 : 0, 'updated_by' => $userId]));
    }

    private function normalizePartyStatus(mixed $value): string
    {
        $status = strtoupper(trim((string) ($value ?? 'ACTIVE')));
        $status = self::LEGACY_STATUS_MAP[$status] ?? $status;
        return isset(self::PARTY_STATUS_LABELS[$status]) ? $status : 'ACTIVE';
    }

    private function hasPartyStatusFilter(array $filters): bool
    {
        foreach (['party_status', 'partyStatus', 'activity_status', 'activityStatus', 'status'] as $key) {
            if (trim((string) ($filters[$key] ?? '')) !== '') return true;
        }
        return false;
    }

    private function isCurrentPartyMember(mixed $status): bool
    {
        return in_array($this->normalizePartyStatus($status), self::ACTIVE_PARTY_STATUSES, true);
    }

    private function statusSummary(array $filters): array
    {
        $summary = array_fill_keys(array_values(self::PARTY_STATUS_LABELS), 0);
        $statusFilters = $filters;
        $statusFilters['party_status'] = 'ALL';
        [$where, $params] = $this->where($statusFilters, false);
        $rows = $this->fetchAll('SELECT pm.party_status, COUNT(*) AS total ' . $this->memberFrom() . " $where GROUP BY pm.party_status", $params);
        foreach ($rows as $row) {
            $status = $this->normalizePartyStatus($row['party_status'] ?? 'ACTIVE');
            $summary[self::PARTY_STATUS_LABELS[$status]] = (int) ($row['total'] ?? 0);
        }
        return $summary;
    }

    private function distinctOptions(string $column): array
    {
        $rows = $this->fetchAll('SELECT DISTINCT ' . $column . ' AS value FROM party_members WHERE status <> "DELETED" AND ' . $this->tenantWhere('party_members') . ' AND ' . $column . ' IS NOT NULL AND TRIM(' . $column . ') <> "" ORDER BY ' . $column . ' ASC LIMIT 100', $this->withTenant());
        return array_map(fn($row) => ['value' => (string) $row['value'], 'label' => (string) $row['value']], $rows);
    }

    private function activeHouseholdWhere(string $alias): string
    {
        return $alias . '.status NOT IN ("DELETED","ENDED","MERGED","TRANSFERRED_OUT","MOVED_OUT","INACTIVE")';
    }

    private function options(array $labels, array $exclude = []): array
    {
        return array_values(array_map(fn($key) => ['value' => $key, 'label' => $labels[$key]], array_filter(array_keys($labels), fn($key) => !in_array($key, $exclude, true))));
    }

    private function filterValue(array $filters, array $keys): string
    {
        foreach ($keys as $key) {
            $value = trim((string) ($filters[$key] ?? ''));
            if ($value !== '') return $value;
        }
        return '';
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

    private function age(mixed $date): ?int
    {
        return AgePolicy::ageFromDate(is_scalar($date) ? (string) $date : null);
    }

    private function date(?string $value): string
    {
        if (!$value || !preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $value, $m)) return '';
        return $m[3] . '/' . $m[2] . '/' . $m[1];
    }
}
