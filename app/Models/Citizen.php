<?php

namespace App\Models;

use App\Config\CitizenPolicyDefaults;
use App\Core\BaseModel;
use App\Models\PolicyAlert;
use App\Policies\AgePolicy;
use App\Policies\HouseholdRelationPolicy;
use App\Policies\InsurancePolicy;
use App\Services\HouseholdCategoryService;
use App\Services\HealthInsuranceEligibilityService;
use App\Services\StudentStatusService;

final class Citizen extends BaseModel
{
    private bool $healthInsuranceSchemaEnsured = false;
    private ?PopulationStatistics $statistics = null;
    private ?HealthInsuranceEligibilityService $healthInsuranceEligibility = null;
    private const POLITICAL_FIELDS = [
        'party_member' => 'Đảng viên',
        'youth_union_member' => 'Đoàn viên Thanh niên',
        'women_union_member' => 'Hội viên Hội Phụ nữ',
        'farmers_union_member' => 'Hội viên Hội Nông dân',
        'veterans_union_member' => 'Hội viên Hội Cựu chiến binh',
        'elderly_union_member' => 'Hội viên Hội Người cao tuổi',
    ];

    private const POLICY_FIELDS = [
        'martyr_relative' => 'Thân nhân liệt sĩ',
        'wounded_soldier' => 'Thương binh',
        'sick_soldier' => 'Bệnh binh',
        'chemical_warfare_victim' => 'Người hoạt động kháng chiến bị nhiễm chất độc hóa học',
        'imprisoned_resistance_activist' => 'Người hoạt động kháng chiến bị địch bắt tù, đày',
        'youth_volunteer' => 'Thanh niên xung phong',
        'resistance_hero' => 'Anh hùng LLVTND / Anh hùng Lao động thời kỳ kháng chiến',
        'revolutionary_activist' => 'Người hoạt động cách mạng',
    ];

    private const SOCIAL_SECURITY_FIELDS = [
        'disabled_person' => 'Người khuyết tật',
        'social_assistance' => 'Đang hưởng trợ cấp xã hội',
    ];

    private const HEALTH_INSURANCE_FIELDS = [
        'has_health_insurance' => 'BHYT',
    ];

    private const HEALTH_INSURANCE_DETAIL_COLUMNS = ['health_insurance_number','health_insurance_group','health_insurance_start_date','health_insurance_end_date','health_insurance_facility'];
    private const TEMPORARY_RESIDENCE_COLUMNS = ['temporary_residence_start_date','temporary_residence_end_date'];

    private const HEALTH_INSURANCE_GROUPS = [
        'Hộ gia đình', 'Hộ trung bình', 'Hộ nghèo', 'Hộ cận nghèo', 'Người nghèo', 'Cận nghèo', InsurancePolicy::YOUNG_CHILD_GROUP, InsurancePolicy::STUDENT_GROUP,
        'Người lao động', 'Người hưởng lương hưu', 'Người có công', 'Người cao tuổi', InsurancePolicy::DISABILITY_GROUP, 'Khác',
    ];

    private const LABOR_FIELDS = [
        'employed' => 'Có việc làm',
        'unemployed' => 'Thất nghiệp',
        'freelance_labor' => 'Lao động tự do',
        'out_province_labor' => 'Lao động ngoài tỉnh',
        'foreign_labor' => 'Lao động nước ngoài',
        'not_attending_school' => 'Chưa đi học',
        'pupil' => 'Học sinh',
        'student' => 'Sinh viên',
        'retired' => 'Nghỉ hưu',
    ];

    public static function extendedFields(): array
    {
        return self::POLITICAL_FIELDS + self::POLICY_FIELDS + self::SOCIAL_SECURITY_FIELDS + self::HEALTH_INSURANCE_FIELDS + self::LABOR_FIELDS;
    }

    public static function healthInsuranceGroups(): array
    {
        return self::HEALTH_INSURANCE_GROUPS;
    }

    public function countMatching(array $filters): int
    {
        [$where, $params] = $this->where($filters);
        return (int) ($this->fetchOne("SELECT COUNT(*) AS total FROM citizens c INNER JOIN households h ON h.id=c.household_id $where", $params)['total'] ?? 0);
    }

    public function paginate(array $filters): array
    {
        $this->ensureHealthInsuranceSchema();
        [$page, $pageSize, $offset] = $this->page((int) ($filters['page'] ?? 1), (int) ($filters['pageSize'] ?? 20));
        [$sqlWhere, $params] = $this->where($filters);
        $total = (int) $this->fetchOne("SELECT COUNT(*) AS total FROM citizens c INNER JOIN households h ON h.id=c.household_id $sqlWhere", $params)['total'];
        $baseColumns = [
            'c.id', 'c.citizen_code', 'c.household_id', 'c.full_name', 'c.gender', 'c.date_of_birth',
            'c.identity_number', 'c.relationship', 'c.ethnicity', 'c.religion', 'c.occupation', 'c.phone',
            'c.residency_status', 'c.current_address', 'c.education_level', 'c.marital_status',
            'c.life_status', 'c.presence_status', 'c.status',
        ];
        foreach ($this->activeExtendedColumns() as $column) {
            $baseColumns[] = 'c.' . $column;
        }
        foreach ($this->activeHealthInsuranceColumns() as $column) {
            $baseColumns[] = 'c.' . $column;
        }
        foreach ($this->activeTemporaryResidenceColumns() as $column) {
            $baseColumns[] = 'c.' . $column;
        }
        $healthInsuranceCategorySql = $this->healthInsuranceCategoryLabelSql('c');
        $baseColumns[] = '(' . InsurancePolicy::confirmedPolicyConditionSql('c', $this->columnExists('citizens', 'has_health_insurance')) . ') AS health_insurance_policy_confirmed';
        $baseColumns[] = '(' . $this->age70HealthInsuranceReviewScopeSql('c') . ') AS age_70_health_insurance_review_scope';
        $baseColumns[] = '(' . $this->age70HealthInsuranceReviewResultSql('c') . ') AS age_70_health_insurance_review_result';
        $baseColumns[] = '(' . $this->actualHealthInsuranceCoverageSql('c') . ') AS health_insurance_actual_record';
        $baseColumns[] = $this->statistics()->healthInsuranceCoverageStatusSql('c') . ' AS health_insurance_coverage_status';
        $baseColumns[] = '(' . $this->statistics()->schoolInsuranceProfileSql('c') . ') AS health_insurance_school_profile';
        $baseColumns[] = $this->statistics()->nextConfirmedSchoolDateSql('c') . ' AS school_future_from';
        $baseColumns[] = $this->statistics()->nextConfirmedSchoolDateSql('c', true) . ' AS school_future_to';
        $baseColumns[] = '(' . $this->ageRuleHealthInsuranceRecordSql('c') . ') AS health_insurance_age_rule_record';
        $baseColumns[] = '((' . $this->ageRuleHealthInsuranceRecordSql('c') . ') AND NOT (' . $this->actualHealthInsuranceCoverageSql('c') . ')) AS health_insurance_age_rule_only';
        $baseColumns[] = '(' . $healthInsuranceCategorySql . ') AS health_insurance_category_label';
        $baseColumns[] = 'MD5(' . $healthInsuranceCategorySql . ') AS health_insurance_category_key';
        $baseColumns[] = '(' . $this->temporaryResidenceStatusSql('c') . ') AS temporary_residence_status';
        $baseColumns[] = 'h.household_code';
        if ($this->columnExists('households', 'area_code')) $baseColumns[] = 'h.area_code';
        $baseColumns[] = 'h.address AS household_address';
        $baseColumns[] = 'h.head_citizen_name';
        $orderBy = $this->personOrderSql($filters);
        $items = $this->fetchAll('SELECT ' . implode(', ', $baseColumns) . " FROM citizens c INNER JOIN households h ON h.id=c.household_id $sqlWhere ORDER BY $orderBy LIMIT $pageSize OFFSET $offset", $params);
        $items = array_map(fn($row) => $this->withHealthInsuranceExpiryWarning($row), $items);
        $meta = ['metrics' => $this->statistics()->metrics()];
        if ($this->boolValue($filters['healthInsuranceActual'] ?? $filters['health_insurance_actual'] ?? 0) === 1) {
            $meta['breakdown'] = $this->healthInsuranceCategoryBreakdown($filters);
            $meta['healthInsuranceBreakdown'] = $meta['breakdown'];
        }
        return $this->paginated($items, $page, $pageSize, $total, $meta);
    }

    public function findByIdentity(string $identity): ?array
    {
        $this->ensureHealthInsuranceSchema();
        $identity = trim($identity);
        if ($identity === '') return null;
        return $this->fetchOne('SELECT c.*, h.household_code, h.address AS household_address, h.head_citizen_name FROM citizens c INNER JOIN households h ON h.id=c.household_id WHERE c.identity_number=:identity AND c.status <> "DELETED" AND ' . $this->tenantWhere('c', 'citizens'), $this->withTenant(['identity' => $identity]));
    }

    public function find(int $id): ?array
    {
        $this->ensureHealthInsuranceSchema();
        $confirmedPolicy = InsurancePolicy::confirmedPolicyConditionSql('c', $this->columnExists('citizens', 'has_health_insurance'));
        $row = $this->fetchOne('SELECT c.*, h.household_code, h.address AS household_address, h.head_citizen_name, COALESCE(v.total_members,0) AS member_count_real, COALESCE(v.at_home_count,0) AS at_home_count, COALESCE(v.away_count,0) AS away_count, NULL AS birth_place, NULL AS hometown, NULL AS workplace, NULL AS note, NULL AS photo_url, NULLIF(c.father_name, "") AS father_display_name, NULLIF(c.mother_name, "") AS mother_display_name, (' . $confirmedPolicy . ') AS health_insurance_policy_confirmed, (' . $this->age70HealthInsuranceReviewScopeSql('c') . ') AS age_70_health_insurance_review_scope, (' . $this->age70HealthInsuranceReviewResultSql('c') . ') AS age_70_health_insurance_review_result, (' . $this->actualHealthInsuranceCoverageSql('c') . ') AS health_insurance_actual_record, (' . $this->ageRuleHealthInsuranceRecordSql('c') . ') AS health_insurance_age_rule_record, ((' . $this->ageRuleHealthInsuranceRecordSql('c') . ') AND NOT (' . $this->actualHealthInsuranceCoverageSql('c') . ')) AS health_insurance_age_rule_only, (' . $this->temporaryResidenceStatusSql('c') . ') AS temporary_residence_status FROM citizens c INNER JOIN households h ON h.id=c.household_id LEFT JOIN v_household_member_counts v ON v.household_id=h.id WHERE c.id=:id AND c.status <> "DELETED" AND ' . $this->tenantWhere('c', 'citizens'), $this->withTenant(['id' => $id]));
        if (!$row) return null;
        $row['household_health_insurance_periods'] = $this->healthInsuranceEligibility()->householdCardPeriods($id);
        $row['medium_health_insurance_periods'] = array_values(array_filter($row['household_health_insurance_periods'], static fn(array $period): bool =>
            $period['health_insurance_group'] === HealthInsuranceEligibilityService::legacyGroupForType(HealthInsuranceEligibilityService::TYPE_MEDIUM_HOUSEHOLD)));
        return $this->withHealthInsuranceExpiryWarning($row);
    }

    public function relationshipReview(array $filters = []): array
    {
        [$page, $pageSize, $offset] = $this->page((int) ($filters['page'] ?? 1), (int) ($filters['pageSize'] ?? 50));
        $unresolved = HouseholdRelationPolicy::unresolvedRelationships();
        $placeholders = $this->quotedRelationshipList($unresolved);
        $currentCitizen = $this->statistics()->currentCitizenCondition('c');
        $currentMember = $this->statistics()->currentCitizenCondition('cm');
        $householdCondition = $this->statistics()->householdCondition('h');
        $where = ["c.relationship IN ($placeholders)", $currentCitizen, $householdCondition, $this->tenantWhere('c', 'citizens'), $this->tenantWhere('h', 'households')];
        $params = $this->withTenant();
        $priority = strtoupper((string) ($filters['priority'] ?? $filters['filter'] ?? 'ALL'));
        if ($priority === 'TWO_MEMBER_HOUSEHOLD') { $where[] = 'COALESCE(mc.current_member_count,0) = 2'; }
        elseif ($priority === 'ELDERLY_TWO_MEMBER_HOUSEHOLD') { $where[] = 'COALESCE(mc.current_member_count,0) = 2 AND COALESCE(mc.elderly_member_count,0) = 2'; }
        elseif ($priority === 'MULTI_MEMBER_HOUSEHOLD') { $where[] = 'COALESCE(mc.current_member_count,0) <> 2'; }
        elseif ($priority === 'HEAD_KNOWN') { $where[] = 'h.head_citizen_id IS NOT NULL'; }
        elseif ($priority === 'HEAD_NEEDS_REVIEW') { $where[] = 'h.head_citizen_id IS NULL'; }
        $sqlWhere = 'WHERE ' . implode(' AND ', $where);
        $memberSubquery = "SELECT cm.household_id, COUNT(*) AS current_member_count, SUM(CASE WHEN cm.date_of_birth IS NOT NULL AND cm.date_of_birth <= DATE_SUB(CURDATE(), INTERVAL 60 YEAR) THEN 1 ELSE 0 END) AS elderly_member_count FROM citizens cm WHERE $currentMember AND " . $this->tenantWhere('cm', 'citizens') . ' GROUP BY cm.household_id';
        $baseSql = "FROM citizens c INNER JOIN households h ON h.id = c.household_id LEFT JOIN ($memberSubquery) mc ON mc.household_id = h.id $sqlWhere";
        $total = (int) ($this->fetchOne("SELECT COUNT(*) AS total $baseSql", $params)['total'] ?? 0);
        $priorityRows = $this->fetchAll("SELECT COALESCE(mc.current_member_count,0) AS members, COALESCE(mc.elderly_member_count,0) AS elderly, COUNT(*) AS total $baseSql GROUP BY members, elderly", $params);
        $priorities = ['all' => $total, 'two_member_household' => 0, 'elderly_two_member_household' => 0, 'multi_member_household' => 0, 'head_known' => 0, 'head_needs_review' => 0];
        foreach ($priorityRows as $row) { $count = (int) $row['total']; $members = (int) $row['members']; $elderly = (int) $row['elderly']; if ($members === 2) $priorities['two_member_household'] += $count; if ($members === 2 && $elderly === 2) $priorities['elderly_two_member_household'] += $count; if ($members !== 2) $priorities['multi_member_household'] += $count; }
        $headRows = $this->fetchAll("SELECT CASE WHEN h.head_citizen_id IS NULL THEN 'head_needs_review' ELSE 'head_known' END AS head_state, COUNT(*) AS total $baseSql GROUP BY head_state", $params);
        foreach ($headRows as $row) $priorities[(string) $row['head_state']] = (int) $row['total'];
        $headJoin = 'LEFT JOIN citizens review_head ON review_head.id = h.head_citizen_id AND review_head.household_id = h.id AND review_head.status <> "DELETED" AND ' . $this->tenantWhere('review_head', 'citizens');
        $detailSql = "FROM citizens c INNER JOIN households h ON h.id = c.household_id $headJoin LEFT JOIN ($memberSubquery) mc ON mc.household_id = h.id $sqlWhere";
        $items = $this->fetchAll("SELECT c.id, c.citizen_code, c.household_id, c.full_name, c.gender, c.date_of_birth, c.relationship, c.life_status, c.residency_status, c.presence_status, c.status, CASE WHEN c.date_of_birth <= CURDATE() AND YEAR(c.date_of_birth) > 0 THEN TIMESTAMPDIFF(YEAR, c.date_of_birth, CURDATE()) END AS age, h.household_code, h.area_code, h.head_citizen_id, COALESCE(NULLIF(review_head.full_name, ''), h.head_citizen_name) AS head_citizen_name, CASE WHEN review_head.date_of_birth <= CURDATE() AND YEAR(review_head.date_of_birth) > 0 THEN review_head.date_of_birth END AS head_date_of_birth, CASE WHEN review_head.date_of_birth <= CURDATE() THEN TIMESTAMPDIFF(YEAR, review_head.date_of_birth, CURDATE()) END AS head_age, COALESCE(mc.current_member_count,0) AS current_member_count, COALESCE(mc.elderly_member_count,0) AS elderly_member_count $detailSql ORDER BY h.household_code, c.full_name, c.id LIMIT $pageSize OFFSET $offset", $params);
        $groups = [];
        foreach ($items as $item) {
            $key = (int) $item['household_id'];
            if (!isset($groups[$key])) {
                $groups[$key] = [
                    'household_id' => $key,
                    'household_code' => $item['household_code'],
                    'area_code' => $item['area_code'],
                    'head_citizen_id' => isset($item['head_citizen_id']) ? (int) $item['head_citizen_id'] : null,
                    'head_citizen_name' => $item['head_citizen_name'],
                    'head_date_of_birth' => $item['head_date_of_birth'],
                    'head_age' => isset($item['head_age']) ? (int) $item['head_age'] : null,
                    'current_member_count' => (int) $item['current_member_count'],
                    'elderly_member_count' => (int) $item['elderly_member_count'],
                    'priority' => $this->relationshipReviewPriority($item),
                    'citizens' => [],
                ];
            }
            $groups[$key]['citizens'][] = $item;
        }
        return ['items' => $items, 'total' => $total, 'page' => $page, 'pageSize' => $pageSize, 'priorities' => $priorities, 'groups' => array_values($groups), 'relationshipOptions' => HouseholdRelationPolicy::standardRelationships(), 'unresolvedRelationships' => $unresolved];
    }

    public function relationshipReviewCitizen(int $id): ?array { return $this->findCurrentForRelationshipReview($id); }

    public function confirmRelationship(int $id, string $relationship, int $userId, bool $reviewInvalid = false): array
    {
        $before = $this->findCurrentForRelationshipReview($id);
        if (!$before) throw new \RuntimeException('CITIZEN_NOT_CURRENT');
        if (!HouseholdRelationPolicy::isCanonicalRelationship($relationship)) throw new \RuntimeException('INVALID_RELATIONSHIP_OPTION');
        $normalized = HouseholdRelationPolicy::normalizeRelationship($relationship, $before['gender'] ?? null);
        $current = trim((string) ($before['relationship'] ?? ''));
        $unresolved = HouseholdRelationPolicy::isUnresolved($current);
        $eligible = $reviewInvalid
            ? $current !== '' && !$unresolved && !HouseholdRelationPolicy::isCanonicalRelationship($current)
            : $unresolved;
        if (!$eligible) throw new \RuntimeException('RELATIONSHIP_ALREADY_RESOLVED');
        $this->lockHouseholdsForUpdate([(int) $before['household_id']]);
        $this->ensureRelationshipReviewHeadGuard($before, $normalized);
        $this->execute('UPDATE citizens SET relationship = :relationship, updated_by = :user WHERE id = :id AND ' . $this->tenantWhere('citizens'), $this->withTenant(['relationship' => $normalized, 'user' => $userId, 'id' => $id]));
        $this->syncHouseholdHead((int) $before['household_id'], $userId);
        return $this->findCurrentForRelationshipReview((int) $id) ?: ['id' => $id, 'relationship' => $normalized];
    }

    private function findCurrentForRelationshipReview(int $id): ?array
    {
        return $this->fetchOne('SELECT c.*, h.household_code, h.head_citizen_id, h.head_citizen_name FROM citizens c INNER JOIN households h ON h.id = c.household_id WHERE c.id = :id AND ' . $this->statistics()->currentCitizenCondition('c') . ' AND ' . $this->statistics()->householdCondition('h') . ' AND ' . $this->tenantWhere('c', 'citizens') . ' AND ' . $this->tenantWhere('h', 'households'), $this->withTenant(['id' => $id]));
    }
    public function create(array $data, int $userId): array
    {
        $this->ensureHealthInsuranceSchema();
        $ownsTransaction = !$this->db->inTransaction();
        if ($ownsTransaction) $this->db->beginTransaction();
        try {
            $row = $this->createWithCode($data, $userId);
            if ($ownsTransaction) $this->db->commit();
            return $row;
        } catch (\Throwable $e) {
            if ($ownsTransaction && $this->db->inTransaction()) $this->db->rollBack();
            throw $e;
        }
    }

    private function createWithCode(array $data, int $userId): array
    {
        $params = $this->params($data, $userId);
        $params['code'] = (new \App\Services\PopulationCodeSequence())->nextCitizenCode();
        $this->ensureUniqueIdentity($params['identity']);
        $this->ensureSingleHead((int) $params['household_id'], null, $params['relationship']);
        $columns = ['citizen_code','household_id','full_name','gender','date_of_birth','identity_number','identity_issue_date','identity_issue_place','relationship','ethnicity','religion','occupation','father_name','mother_name','phone','residency_status','current_address','education_level','marital_status','life_status','presence_status','status','created_by'];
        $values = [':code',':household_id',':full_name',':gender',':dob',':identity',':issue_date',':issue_place',':relationship',':ethnicity',':religion',':occupation',':father_name',':mother_name',':phone',':residency',':current_address',':education',':marital',':life',':presence','"ACTIVE"',':user'];
        foreach ($this->activeExtendedColumns() as $column) { $columns[] = $column; $values[] = ':' . $column; }
        foreach ($this->activeHealthInsuranceColumns() as $column) { $columns[] = $column; $values[] = ':' . $column; }
        foreach ($this->activeTemporaryResidenceColumns() as $column) { $columns[] = $column; $values[] = ':' . $column; }
        $this->addTenantInsert('citizens', $columns, $params);
        if (in_array('village_id', $columns, true)) $values[] = ':village_id';
        $id = $this->insert('INSERT INTO citizens (' . implode(',', $columns) . ') VALUES (' . implode(',', $values) . ')', $params);
        $this->syncHouseholdHead((int) $params['household_id'], $userId);
        $this->syncHealthInsuranceEligibility($id, $userId);
        return $this->find($id);
    }

    public function update(int $id, array $data, int $userId): array
    {
        $startedTransaction = !$this->db->inTransaction();
        if ($startedTransaction) $this->db->beginTransaction();
        try {
            $this->ensureHealthInsuranceSchema();
            $this->lockCitizenForUpdate($id);
            $before = $this->find($id);
            if (!$before) throw new \RuntimeException('Không tìm thấy nhân khẩu');
            $params = $this->params($data, $userId, $before); $params['id'] = $id;
            $params['code'] = (string) $before['citizen_code'];
            $this->lockHouseholdsForUpdate([(int) $before['household_id'], (int) $params['household_id']]);
            $this->ensureUniqueIdentity($params['identity'], $id);
            if ($params['relationship'] === HouseholdRelationPolicy::HEAD) $this->endDeceasedHeadRoles((int) $params['household_id'], $id, $userId);
            $this->ensureSingleHead((int) $params['household_id'], $id, $params['relationship']);
            $sets = ['citizen_code=:code','household_id=:household_id','full_name=:full_name','gender=:gender','date_of_birth=:dob','identity_number=:identity','identity_issue_date=:issue_date','identity_issue_place=:issue_place','relationship=:relationship','ethnicity=:ethnicity','religion=:religion','occupation=:occupation','father_name=:father_name','mother_name=:mother_name','phone=:phone','residency_status=:residency','current_address=:current_address','education_level=:education','marital_status=:marital','life_status=:life','presence_status=:presence','updated_by=:user'];
            foreach ($this->activeExtendedColumns() as $column) $sets[] = $column . '=:' . $column;
            foreach ($this->activeHealthInsuranceColumns() as $column) $sets[] = $column . '=:' . $column;
            foreach ($this->activeTemporaryResidenceColumns() as $column) $sets[] = $column . '=:' . $column;
            $this->execute('UPDATE citizens SET ' . implode(',', $sets) . ' WHERE id=:id AND ' . $this->tenantWhere('citizens'), $this->withTenant($params));
            $this->syncHouseholdHead((int) $before['household_id'], $userId);
            $this->syncHouseholdHead((int) $params['household_id'], $userId);
            $this->syncHealthInsuranceEligibility($id, $userId);
            $row = $this->find($id);
            if ($startedTransaction) $this->db->commit();
            return $row;
        } catch (\Throwable $e) {
            if ($startedTransaction && $this->db->inTransaction()) $this->db->rollBack();
            throw $e;
        }
    }

    public function updatePresenceStatus(int $id, string $status, int $userId): void
    {
        $this->execute(
            'UPDATE citizens SET presence_status=:presence, updated_by=:user WHERE id=:id AND '
                . $this->statistics()->currentCitizenCondition('citizens') . ' AND ' . $this->tenantWhere('citizens'),
            $this->withTenant(['id' => $id, 'presence' => $status, 'user' => $userId])
        );
    }

    public function updateHealthInsurance(array $before, int $coverage, ?string $expiry, int $userId): array
    {
        $this->ensureHealthInsuranceSchema();
        $params = ['id' => (int) $before['id'], 'user' => $userId];
        $input = ['has_health_insurance' => $coverage];
        if ($expiry !== null) $input['health_insurance_end_date'] = $expiry;
        $this->applyHealthInsuranceParams($params, $input, $before, $before['occupation'] ?? null);
        $columns = ['has_health_insurance', ...$this->activeHealthInsuranceColumns()];
        $sets = array_map(static fn(string $column): string => "$column=:$column", $columns);
        $this->execute('UPDATE citizens SET updated_by=:user,' . implode(',', $sets)
            . ' WHERE id=:id AND ' . $this->tenantWhere('citizens'), $this->withTenant($params));
        $this->syncHealthInsuranceEligibility($params['id'], $userId);
        return $this->find($params['id']);
    }

    public function updateProfileField(int $id, string $field, string $value, int $userId): void
    {
        if (!in_array($field, ['phone', 'occupation'], true)) throw new \InvalidArgumentException('Unsupported citizen field');
        $this->execute("UPDATE citizens SET $field=:value, updated_by=:user WHERE id=:id AND " . $this->tenantWhere('citizens'),
            $this->withTenant(['id' => $id, 'value' => $value, 'user' => $userId]));
    }

    public function syncHeadPhoneToHousehold(array $citizen, int $userId, bool $allowClear = false): void
    {
        $phone = trim((string) ($citizen['phone'] ?? ''));
        if (($phone === '' && !$allowClear) || ($citizen['relationship'] ?? '') !== HouseholdRelationPolicy::HEAD) return;
        $phone = $phone === '' ? null : $phone;

        $household = $this->statistics()->householdCondition('households');
        $current = $this->statistics()->currentCitizenCondition('c');
        $citizenTenant = $this->tenantWhere('c', 'citizens');
        $this->execute(
            "UPDATE households SET phone=:phone, updated_by=:user
             WHERE id=:household_id AND $household
               AND (phone <> :phone OR (phone IS NULL AND :phone IS NOT NULL) OR (phone IS NOT NULL AND :phone IS NULL))
               AND " . $this->tenantWhere('households') . "
               AND :head_id=(
                   SELECT c.id FROM citizens c
                   WHERE c.household_id=households.id AND c.relationship=:head_relationship
                     AND $current AND $citizenTenant
                   ORDER BY c.id LIMIT 1
               )
               AND EXISTS (
                   SELECT 1 FROM citizens c WHERE c.id=:head_id
                     AND (c.phone=:phone OR (c.phone IS NULL AND :phone IS NULL))
                     AND $citizenTenant
               )",
            $this->withTenant([
                'phone' => $phone,
                'user' => $userId,
                'household_id' => (int) $citizen['household_id'],
                'head_id' => (int) $citizen['id'],
                'head_relationship' => HouseholdRelationPolicy::HEAD,
            ])
        );
    }

    public function findForUpdate(int $id): ?array
    {
        $this->lockCitizenForUpdate($id);
        return $this->find($id);
    }

    public function softDelete(int $id, int $userId): void
    {
        $person = $this->find($id);
        if (!$person) throw new \RuntimeException('Không tìm thấy nhân khẩu');
        $activeMovements = (int) $this->fetchOne('SELECT COUNT(*) AS total FROM movements WHERE citizen_id = :id AND status <> "DELETED" AND ' . $this->tenantWhere('movements'), $this->withTenant(['id' => $id]))['total'];
        if ($activeMovements > 0) throw new \RuntimeException('Nhân khẩu đang có dữ liệu biến động liên quan. Vui lòng xử lý dữ liệu liên kết trước khi xóa.');
        $this->execute('UPDATE citizens SET status="DELETED", deleted_at=NOW(), deleted_by=:user WHERE id=:id AND ' . $this->tenantWhere('citizens'), $this->withTenant(['id' => $id, 'user' => $userId]));
        $this->syncHouseholdHead((int) $person['household_id'], $userId);
    }

    public function bulkSoftDelete(array $ids, int $userId): int
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), fn($id) => $id > 0)));
        if (!$ids) throw new \RuntimeException('Chưa chọn nhân khẩu cần xóa');
        $this->db->beginTransaction();
        try {
            foreach ($ids as $id) $this->softDelete($id, $userId);
            $this->db->commit();
            return count($ids);
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $e;
        }
    }

    public function restore(int $id, int $userId): void
    {
        $this->execute('UPDATE citizens SET status="ACTIVE", deleted_at=NULL, deleted_by=NULL, updated_by=:user WHERE id=:id AND ' . $this->tenantWhere('citizens'), $this->withTenant(['id' => $id, 'user' => $userId]));
        $person = $this->find($id);
        if ($person) $this->syncHouseholdHead((int) $person['household_id'], $userId);
    }

    private function where(array $filters): array
    {
        $isTemporaryAbsence = ($filters['presenceStatus'] ?? '') === 'AWAY';
        $isMovedOut = ($filters['presenceStatus'] ?? '') === 'MOVED_OUT' || ($filters['residencyStatus'] ?? '') === 'TRANSFERRED_OUT';
        $lifeStatus = strtoupper(trim((string) ($filters['status'] ?? $filters['lifeStatus'] ?? $filters['life_status'] ?? '')));
        $includeHistorical = $this->boolValue($filters['includeHistorical'] ?? $filters['include_historical'] ?? 0) === 1 || $lifeStatus === 'DECEASED';
        $where = $isTemporaryAbsence
            ? [$this->statistics()->temporaryAbsenceCitizenCondition('c'), $this->statistics()->temporaryAbsenceHouseholdCondition('h')]
            : ($isMovedOut || $includeHistorical
                ? [$this->statistics()->historicalCitizenCondition('c'), $this->statistics()->historicalHouseholdCondition('h')]
                : [$this->statistics()->citizenCondition('c'), $this->statistics()->householdCondition('h')]);
        $params = $this->withTenant();
        $where[] = $this->tenantWhere('c', 'citizens');
        $where[] = $this->tenantWhere('h', 'households');
        if ($lifeStatus !== '') { $where[] = 'c.life_status = :life_status'; $params['life_status'] = $lifeStatus; }
        if (!empty($filters['presenceStatus']) && !$isTemporaryAbsence) { $where[] = 'c.presence_status = :presence_status'; $params['presence_status'] = $filters['presenceStatus']; }
        if (!empty($filters['residencyStatus'])) { $where[] = 'c.residency_status = :residency_status'; $params['residency_status'] = $filters['residencyStatus']; }
        $this->addTemporaryResidenceWhere($where, $params, $filters);
        if (!empty($filters['householdId'])) { $where[] = '(h.household_code = :household OR c.household_id = :household_id)'; $params['household'] = $filters['householdId']; $params['household_id'] = (int) $filters['householdId']; }
        $this->addAreaCodeWhere($where, $params, $filters);
        $category = $this->categoryKey($filters['household_type'] ?? $filters['householdType'] ?? $filters['category'] ?? '');
        if ($category !== '') $this->addCategoryWhere($where, $params, $category);
        $meritoriousFilter = $filters['meritorious_person'] ?? $filters['meritoriousPerson'] ?? null;
        if ($meritoriousFilter !== null && $meritoriousFilter !== '') {
            $where[] = $this->meritoriousPolicyCondition('c', $this->boolValue($meritoriousFilter) === 1);
        }
        $policyTypes = [
            'wounded_soldier' => 'WOUNDED_SOLDIER',
            'sick_soldier' => 'SICK_SOLDIER',
            'chemical_warfare_victim' => 'CHEMICAL_WARFARE_VICTIM',
            'disabled_person' => 'DISABLED_PERSON',
        ];
        foreach ($policyTypes as $column => $type) {
            $value = $filters[$column] ?? $filters[$this->camel($column)] ?? null;
            if ($value === null || $value === '') continue;
            $conditions = [];
            if ($this->columnExists('citizens', $column)) $conditions[] = "COALESCE(c.$column, 0) = 1";
            if ($this->tableExists('citizen_policy_records') && $this->tableExists('policy_subject_types')) {
                $recordTenant = $this->tenantWhere('policy_record', 'citizen_policy_records');
                $typeTenant = $this->tenantWhere('policy_type', 'policy_subject_types');
                $conditions[] = "EXISTS (
                    SELECT 1 FROM citizen_policy_records policy_record
                    INNER JOIN policy_subject_types policy_type ON policy_type.id = policy_record.policy_type_id
                    WHERE policy_record.citizen_id = c.id AND policy_type.code = '$type'
                      AND policy_record.status = 'ACTIVE'
                      AND policy_record.deleted_at IS NULL AND policy_type.deleted_at IS NULL
                      AND $recordTenant AND $typeTenant
                )";
            }
            $condition = $conditions ? '(' . implode(' OR ', $conditions) . ')' : '0=1';
            $where[] = $this->boolValue($value) ? $condition : 'NOT (' . $condition . ')';
        }
        foreach (array_diff($this->activeExtendedColumns(), array_keys($policyTypes)) as $column) {
            $value = $filters[$column] ?? $filters[$this->camel($column)] ?? null;
            if ($value !== null && $value !== '') {
                if ($column === 'pupil') {
                    $where[] = ((int) $this->boolValue($value) === 1 ? '' : 'NOT ') . StudentStatusService::studentSql('c');
                } else {
                    $where[] = 'c.' . $column . ' = :' . $column; $params[$column] = $this->boolValue($value);
                }
            }
        }
        if (!empty($filters['gender'])) { $where[] = 'c.gender = :gender'; $params['gender'] = $filters['gender']; }
        if (!empty($filters['ethnicity'])) { $where[] = 'c.ethnicity LIKE :ethnicity'; $params['ethnicity'] = '%' . $filters['ethnicity'] . '%'; }
        if (!empty($filters['religion'])) { $where[] = 'c.religion LIKE :religion'; $params['religion'] = '%' . $filters['religion'] . '%'; }
        if (!empty($filters['occupation'])) { $where[] = 'c.occupation LIKE :occupation'; $params['occupation'] = '%' . $filters['occupation'] . '%'; }
        if (!empty($filters['maritalStatus'])) { $where[] = 'c.marital_status = :marital_status'; $params['marital_status'] = $filters['maritalStatus']; }
        if (!empty($filters['educationLevel'])) { $where[] = 'c.education_level = :education_level'; $params['education_level'] = $filters['educationLevel']; }
        if (!empty($filters['workplace']) && $this->columnExists('citizens', 'workplace')) { $where[] = 'c.workplace LIKE :workplace'; $params['workplace'] = '%' . $filters['workplace'] . '%'; }
        if (!empty($filters['nationality']) && $this->columnExists('citizens', 'nationality')) { $where[] = 'c.nationality LIKE :nationality'; $params['nationality'] = '%' . $filters['nationality'] . '%'; }
        if (!empty($filters['bloodType']) && $this->columnExists('citizens', 'blood_type')) { $where[] = 'c.blood_type = :blood_type'; $params['blood_type'] = $filters['bloodType']; }
        if (!empty($filters['ageFrom'])) { $where[] = AgePolicy::ageSql('c') . ' >= :age_from'; $params['age_from'] = (int) $filters['ageFrom']; }
        if (!empty($filters['ageTo'])) { $where[] = AgePolicy::ageSql('c') . ' <= :age_to'; $params['age_to'] = (int) $filters['ageTo']; }
        $birthYearFrom = $filters['birthYearFrom'] ?? $filters['birth_year_from'] ?? '';
        $birthYearTo = $filters['birthYearTo'] ?? $filters['birth_year_to'] ?? '';
        if ($birthYearFrom !== '') { $where[] = 'c.date_of_birth >= :birth_year_from_date'; $params['birth_year_from_date'] = sprintf('%04d-01-01', (int) $birthYearFrom); }
        if ($birthYearTo !== '') { $where[] = 'c.date_of_birth < :birth_year_to_exclusive'; $params['birth_year_to_exclusive'] = sprintf('%04d-01-01', (int) $birthYearTo + 1); }
        if (!empty($filters['policyAlert'])) {
            $condition = PolicyAlert::filterCondition((string) $filters['policyAlert'], 'c');
            if ($condition) $where[] = $condition;
        }
        $policyReviewCondition = $this->policyReviewResultCondition(
            (string) ($filters['policyReviewAlert'] ?? $filters['policy_review_alert'] ?? ''),
            (string) ($filters['policyReviewResult'] ?? $filters['policy_review_result'] ?? ''),
            'c'
        );
        if ($policyReviewCondition !== '') $where[] = $policyReviewCondition;
        if ($this->boolValue($filters['healthInsuranceActual'] ?? $filters['health_insurance_actual'] ?? 0) === 1) {
            $where[] = '(' . $this->actualHealthInsuranceCoverageSql('c') . ')';
        }
        $coverage = (string) ($filters['healthInsuranceCoverage'] ?? '');
        if (in_array($coverage, ['effective', 'expired', 'pending', 'not_recorded'], true)) {
            $where[] = $this->statistics()->healthInsuranceCoverageStatusSql('c') . ' = :coverage_status';
            $params['coverage_status'] = $coverage;
        } elseif ($coverage === 'future') {
            $where[] = $this->statistics()->healthInsuranceFutureSql('c');
        }
        if ($this->boolValue($filters['healthInsuranceSchool'] ?? 0) === 1) {
            $where[] = $this->statistics()->schoolInsuranceProfileSql('c');
        }
        $healthInsuranceCategory = trim((string) ($filters['healthInsuranceCategory'] ?? $filters['health_insurance_category'] ?? ''));
        if ($healthInsuranceCategory !== '') {
            $where[] = '(' . $this->actualHealthInsuranceCoverageSql('c') . ')';
            $where[] = 'MD5(' . $this->healthInsuranceCategoryLabelSql('c') . ') = :health_insurance_category';
            $params['health_insurance_category'] = $healthInsuranceCategory;
        }
        if ($this->boolValue($filters['socialAssistanceReceiving'] ?? $filters['social_assistance_receiving'] ?? 0) === 1) {
            $where[] = '(' . $this->socialAssistanceReceivingSql('c') . ')';
        }
        $expiryFilter = $this->normalizeExpiryFilter($filters['healthInsuranceExpiry'] ?? $filters['health_insurance_expiry'] ?? $filters['bhytExpiry'] ?? $filters['bhyt_expiry'] ?? '');
        if ($expiryFilter !== '') {
            $condition = $expiryFilter === 'missing_expiry'
                ? '(' . $this->actualHealthInsuranceCoverageSql('c') . ') AND c.health_insurance_end_date IS NULL'
                : InsurancePolicy::expiryFilterConditionSql(
                    $expiryFilter,
                    'c',
                    $this->columnExists('citizens', 'has_health_insurance'),
                    $this->columnExists('citizens', 'health_insurance_end_date')
                );
            if ($condition) $where[] = $condition;
        }
        if (!empty($filters['search'])) {
            $mapped = $this->searchFlag((string) $filters['search']);
            if ($mapped === '__meritorious_policy__') {
                $where[] = $this->meritoriousPolicyCondition('c');
            } elseif ($mapped && $this->columnExists('citizens', $mapped)) {
                $where[] = 'c.' . $mapped . ' = 1';
            } else {
                $q = '%' . $filters['search'] . '%';
                $searchColumns = ['c.citizen_code LIKE :q_code', 'c.full_name LIKE :q_name', 'c.identity_number LIKE :q_identity'];
                $params['q_code'] = $q; $params['q_name'] = $q; $params['q_identity'] = $q;
                if ($this->columnExists('citizens', 'personal_id')) { $searchColumns[] = 'c.personal_id LIKE :q_personal_id'; $params['q_personal_id'] = $q; }
                if ($this->columnExists('citizens', 'national_id')) { $searchColumns[] = 'c.national_id LIKE :q_national_id'; $params['q_national_id'] = $q; }
                $where[] = '(' . implode(' OR ', $searchColumns) . ')';
            }
        }
        return ['WHERE ' . implode(' AND ', $where), $params];
    }

    private function personOrderSql(array $filters): string
    {
        $expiryFilter = $this->normalizeExpiryFilter($filters['healthInsuranceExpiry'] ?? $filters['health_insurance_expiry'] ?? $filters['bhytExpiry'] ?? $filters['bhyt_expiry'] ?? '');
        if (in_array($expiryFilter, ['expiring_30', 'expiring_15', 'expires_today'], true)) {
            return 'c.health_insurance_end_date ASC, h.household_code, CASE WHEN c.relationship=\'Chủ hộ\' THEN 0 ELSE 1 END, c.full_name';
        }
        if ($expiryFilter === 'expired') {
            return 'c.health_insurance_end_date DESC, h.household_code, CASE WHEN c.relationship=\'Chủ hộ\' THEN 0 ELSE 1 END, c.full_name';
        }
        if ($expiryFilter === 'missing_expiry') {
            return '(c.health_insurance_start_date IS NULL) ASC, (NULLIF(TRIM(COALESCE(c.health_insurance_group,\'\')),\'\') IS NULL) ASC, (NULLIF(TRIM(COALESCE(c.health_insurance_number,\'\')),\'\') IS NULL) ASC, h.household_code, CASE WHEN c.relationship=\'Chủ hộ\' THEN 0 ELSE 1 END, c.full_name';
        }
        return 'h.household_code, CASE WHEN c.relationship=\'Chủ hộ\' THEN 0 ELSE 1 END, c.full_name';
    }

    private function withHealthInsuranceExpiryWarning(array $row): array
    {
        if (InsurancePolicy::isStudentGroup($row['health_insurance_group'] ?? null)) {
            $row['health_insurance_group'] = InsurancePolicy::STUDENT_GROUP;
        }
        if ((int) ($row['has_health_insurance'] ?? 0) === 1) {
            $row['health_insurance_number'] = InsurancePolicy::personalIdentifier($row['identity_number'] ?? null)
                ?? $row['health_insurance_number'] ?? null;
        }
        $warning = InsurancePolicy::expiryWarningForCitizen($row);
        $row['health_insurance_expiry_status'] = $warning['expiry_status'];
        $row['health_insurance_days_remaining'] = $warning['days_remaining'];
        $row['health_insurance_expiry_label'] = $warning['expiry_label'];
        $row['health_insurance_expiry_level'] = $warning['expiry_level'];
        $row['expiry_status'] = $warning['expiry_status'];
        $row['days_remaining'] = $warning['days_remaining'];
        $row['expiry_label'] = $warning['expiry_label'];
        return $row;
    }

    private function normalizeExpiryFilter(mixed $value): string
    {
        $key = strtolower(trim((string) $value));
        $key = str_replace(['-', ' '], '_', $key);
        if ($key === 'missing_expiry') return $key;
        return in_array($key, ['expiring_30', 'expiring_15', 'expires_today', 'expired', 'unknown', 'indefinite'], true) ? $key : '';
    }

    private function policyReviewResultCondition(string $alertKey, string $resultStatus, string $alias): string
    {
        if (!$this->tableExists('policy_alert_reviews') || !$this->columnExists('policy_alert_reviews', 'result_status')) return '';
        $alertKey = preg_replace('/[^a-z0-9_]/', '', strtolower(trim($alertKey)));
        $resultStatus = preg_replace('/[^A-Z_]/', '', strtoupper(trim($resultStatus)));
        $allowedAlerts = [
            'age_70' => ['age_70', 'age_70_health_insurance_missing'],
            'age_70_health_insurance_missing' => ['age_70_health_insurance_missing'],
            'age_75_social_assistance_legacy_missing_record' => ['age_75_social_assistance_legacy_missing_record'],
        ];
        $allowedResults = [
            'RECEIVING_HEALTH_INSURANCE',
            'NOT_RECEIVING_HEALTH_INSURANCE',
            'RECEIVING_SOCIAL_ASSISTANCE',
            'ELIGIBLE_NOT_RECEIVING',
            'NOT_ELIGIBLE',
        ];
        if (!isset($allowedAlerts[$alertKey]) || !in_array($resultStatus, $allowedResults, true)) return '';
        $keys = '"' . implode('","', $allowedAlerts[$alertKey]) . '"';
        return 'EXISTS (SELECT 1 FROM policy_alert_reviews par WHERE par.citizen_id = ' . $alias . '.id AND par.alert_key IN (' . $keys . ') AND par.result_status = "' . $resultStatus . '" AND ' . $this->tenantWhere('par', 'policy_alert_reviews') . ')';
    }

    private function age70HealthInsuranceReviewScopeSql(string $alias): string
    {
        return AgePolicy::reachedAgeConditionSql($alias, AgePolicy::BHYT_DEFAULT_AGE);
    }

    private function age70HealthInsuranceReviewResultSql(string $alias): string
    {
        if (!$this->tableExists('policy_alert_reviews') || !$this->columnExists('policy_alert_reviews', 'result_status')) return '"PENDING"';
        return 'COALESCE((SELECT par.result_status FROM policy_alert_reviews par WHERE par.citizen_id = ' . $alias . '.id AND par.alert_key IN ("age_70","age_70_health_insurance_missing") AND COALESCE(par.result_status,"") <> "" AND ' . $this->tenantWhere('par', 'policy_alert_reviews') . ' ORDER BY par.updated_at DESC, par.id DESC LIMIT 1), "PENDING")';
    }

    private function actualHealthInsuranceCoverageSql(string $alias): string
    {
        return $this->statistics()->effectiveHealthInsuranceSql($alias);
    }

    private function healthInsuranceCategoryBreakdown(array $filters): array
    {
        $breakdownFilters = $filters;
        $breakdownFilters['healthInsuranceActual'] = 1;
        unset($breakdownFilters['healthInsuranceCategory'], $breakdownFilters['health_insurance_category'], $breakdownFilters['page'], $breakdownFilters['pageSize']);
        [$sqlWhere, $params] = $this->where($breakdownFilters);
        $labelSql = $this->healthInsuranceCategoryLabelSql('c');
        $rows = $this->fetchAll(
            'SELECT MD5(' . $labelSql . ') AS category_key, ' . $labelSql . ' AS label, COUNT(DISTINCT c.id) AS total '
            . "FROM citizens c INNER JOIN households h ON h.id=c.household_id $sqlWhere "
            . 'GROUP BY label ORDER BY total DESC, label ASC',
            $params
        );
        return array_values(array_filter(array_map(static fn($row) => [
            'key' => (string) ($row['category_key'] ?? ''),
            'label' => (string) ($row['label'] ?? 'Chưa xác định diện'),
            'count' => (int) ($row['total'] ?? 0),
        ], $rows), static fn($row) => $row['count'] > 0));
    }

    private function healthInsuranceCategoryLabelSql(string $alias): string
    {
        $recordCategory = $this->healthInsuranceRecordCategoryLabelSql($alias);
        $legacyCategory = 'NULLIF(TRIM(COALESCE(' . $alias . '.health_insurance_group,"")),"")';
        $baseCategory = 'COALESCE(' . $recordCategory . ', ' . $legacyCategory . ', "Chưa xác định diện")';
        $householdBasedCoverage = '((' . $baseCategory . ' IN ("Hộ gia đình","Hộ trung bình") OR ' . $this->householdMediumHealthInsuranceRecordSql($alias) . ') AND NOT (' . $this->higherPriorityHealthInsuranceRecordSql($alias) . '))';
        return 'CASE WHEN ' . InsurancePolicy::seniorCategorySql($alias)
            . ' AND (COALESCE(' . $alias . '.has_health_insurance,0)=1 OR (' . $recordCategory . ') IS NOT NULL)'
            . ' THEN "' . InsurancePolicy::SENIOR_GROUP . '" WHEN ' . InsurancePolicy::enrolledConditionSql($alias) . ' AND ' . InsurancePolicy::disabilityGroupSql($alias)
            . ' THEN "' . InsurancePolicy::DISABILITY_GROUP . '" WHEN (' . $this->householdMediumConditionSql('h') . ') AND ' . $householdBasedCoverage . ' THEN "Hộ trung bình" ELSE ' . $baseCategory . ' END';
    }

    private function healthInsuranceRecordCategoryLabelSql(string $alias): string
    {
        if (!$this->tableExists('citizen_health_insurance_records')) return 'NULL';
        $typeLabel = $this->columnExists('citizen_health_insurance_records', 'insurance_type')
            ? 'CASE hir_cat.insurance_type '
                . 'WHEN "POLICY" THEN "Chính sách" '
                . 'WHEN "STUDENT" THEN "Học sinh - Sinh viên" '
                . 'WHEN "DISABLED_PERSON" THEN "Người khuyết tật" '
                . 'WHEN "MEDIUM_HOUSEHOLD" THEN "Hộ trung bình" '
                . 'WHEN "POOR_HOUSEHOLD" THEN "Hộ nghèo" '
                . 'WHEN "NEAR_POOR_HOUSEHOLD" THEN "Hộ cận nghèo" '
                . 'WHEN "HOUSEHOLD_MEDIUM" THEN "Hộ trung bình" '
                . 'WHEN "HOUSEHOLD_MEDIUM_PURCHASE" THEN "Hộ trung bình" '
                . 'WHEN "HOUSEHOLD" THEN "Hộ gia đình" '
                . 'WHEN "HOUSEHOLD_FAMILY" THEN "Hộ gia đình" '
                . 'ELSE NULLIF(TRIM(hir_cat.insurance_type),"") END'
            : 'NULL';
        $sourceLabel = $this->columnExists('citizen_health_insurance_records', 'insurance_source')
            ? 'CASE hir_cat.insurance_source '
                . 'WHEN "HOUSEHOLD_MEDIUM" THEN "Hộ trung bình" '
                . 'WHEN "POLICY_RECORD" THEN COALESCE(' . $typeLabel . ', "Chính sách") '
                . 'WHEN "MANUAL" THEN COALESCE(' . $typeLabel . ', "Thủ công") '
                . 'ELSE COALESCE(' . $typeLabel . ', NULLIF(TRIM(hir_cat.insurance_source),"")) END'
            : $typeLabel;
        $tenantWhere = $this->tenantWhere('hir_cat', 'citizen_health_insurance_records');
        return '(SELECT ' . $sourceLabel . ' FROM citizen_health_insurance_records hir_cat '
            . 'WHERE hir_cat.citizen_id = ' . $alias . '.id '
            . 'AND hir_cat.status="ACTIVE" AND hir_cat.deleted_at IS NULL '
            . 'AND hir_cat.effective_from <= CURDATE() '
            . 'AND (hir_cat.effective_to IS NULL OR hir_cat.effective_to >= CURDATE()) '
            . 'AND hir_cat.insurance_source IN ("POLICY_RECORD","MANUAL","HOUSEHOLD_MEDIUM_PURCHASE","DISABILITY_ANNUAL","SCHOOL_CONFIRMED") '
            . 'AND ' . $tenantWhere . ' '
            . 'ORDER BY FIELD(hir_cat.insurance_source,"SCHOOL_CONFIRMED","DISABILITY_ANNUAL","POLICY_RECORD","MANUAL","HOUSEHOLD_MEDIUM_PURCHASE"), hir_cat.effective_from DESC, hir_cat.id DESC LIMIT 1)';
    }

    private function householdMediumConditionSql(string $householdAlias = 'h'): string
    {
        return (new HouseholdCategoryService())->condition(HouseholdCategoryService::MEDIUM, $householdAlias) ?: '0=1';
    }

    private function higherPriorityHealthInsuranceRecordSql(string $alias): string
    {
        if (!$this->tableExists('citizen_health_insurance_records')) return '0=1';
        return 'EXISTS (SELECT 1 FROM citizen_health_insurance_records hir_priority WHERE hir_priority.citizen_id = ' . $alias . '.id '
            . 'AND hir_priority.status="ACTIVE" AND hir_priority.deleted_at IS NULL '
            . 'AND hir_priority.effective_from <= CURDATE() '
            . 'AND (hir_priority.effective_to IS NULL OR hir_priority.effective_to >= CURDATE()) '
            . 'AND hir_priority.insurance_type IN ("POLICY","OTHER") '
            . 'AND hir_priority.insurance_source IN ("POLICY_RECORD","MANUAL") '
            . 'AND ' . $this->tenantWhere('hir_priority', 'citizen_health_insurance_records') . ')';
    }

    private function householdMediumHealthInsuranceRecordSql(string $alias): string
    {
        if (!$this->tableExists('citizen_health_insurance_records')) return '0=1';
        return 'EXISTS (SELECT 1 FROM citizen_health_insurance_records hir_medium WHERE hir_medium.citizen_id = ' . $alias . '.id '
            . 'AND hir_medium.status="ACTIVE" AND hir_medium.deleted_at IS NULL '
            . 'AND hir_medium.effective_from <= CURDATE() '
            . 'AND (hir_medium.effective_to IS NULL OR hir_medium.effective_to >= CURDATE()) '
            . 'AND hir_medium.insurance_source = "HOUSEHOLD_MEDIUM" '
            . 'AND ' . $this->tenantWhere('hir_medium', 'citizen_health_insurance_records') . ')';
    }

    private function ageRuleHealthInsuranceRecordSql(string $alias): string
    {
        if (!$this->tableExists('citizen_health_insurance_records')) return '0=1';
        return 'EXISTS (SELECT 1 FROM citizen_health_insurance_records hir_age WHERE hir_age.citizen_id = ' . $alias . '.id AND hir_age.insurance_type="POLICY" AND hir_age.insurance_source="AGE_RULE" AND hir_age.status="ACTIVE" AND hir_age.deleted_at IS NULL AND hir_age.effective_from <= CURDATE() AND (hir_age.effective_to IS NULL OR hir_age.effective_to >= CURDATE()) AND ' . $this->tenantWhere('hir_age', 'citizen_health_insurance_records') . ')';
    }

    private function socialAssistanceReceivingSql(string $alias): string
    {
        $record = $this->tableExists('citizen_policy_records') && $this->tableExists('policy_subject_types')
            ? 'EXISTS (SELECT 1 FROM citizen_policy_records cpr INNER JOIN policy_subject_types pst ON pst.id = cpr.policy_type_id WHERE cpr.citizen_id = ' . $alias . '.id AND cpr.status IN ("ACTIVE","PAUSED") AND cpr.deleted_at IS NULL AND pst.deleted_at IS NULL AND COALESCE(pst.is_active,1)=1 AND pst.code="SOCIAL_ASSISTANCE" AND ' . $this->tenantWhere('cpr', 'citizen_policy_records') . ' AND ' . $this->tenantWhere('pst', 'policy_subject_types') . ')'
            : '0=1';
        $review = $this->tableExists('policy_alert_reviews') && $this->columnExists('policy_alert_reviews', 'result_status')
            ? 'EXISTS (SELECT 1 FROM policy_alert_reviews par_btxh WHERE par_btxh.citizen_id = ' . $alias . '.id AND par_btxh.alert_key="age_75_social_assistance_legacy_missing_record" AND par_btxh.result_status="RECEIVING_SOCIAL_ASSISTANCE" AND ' . $this->tenantWhere('par_btxh', 'policy_alert_reviews') . ')'
            : '0=1';
        return '((' . $record . ') OR (' . $review . '))';
    }

    private function params(array $data, int $userId, ?array $fallback = null): array
    {
        $household = new Household();
        $householdKey = $data['householdId'] ?? $data['householdCode'] ?? $fallback['household_id'] ?? '';
        $householdRow = is_numeric($householdKey) ? $household->find((int) $householdKey) : $household->findByCode((string) $householdKey);
        if (!$householdRow) throw new \RuntimeException('Không tìm thấy Mã hộ');
        $fullName = trim((string) ($data['fullName'] ?? $data['full_name'] ?? $fallback['full_name'] ?? ''));
        $dob = $this->nullableDateWithMessage($data['dateOfBirth'] ?? $data['date_of_birth'] ?? $fallback['date_of_birth'] ?? null, 'Ngày sinh không hợp lệ');
        if ($fullName === '') throw new \RuntimeException('Họ và tên là bắt buộc');
        if ($dob === null) throw new \RuntimeException('Ngày sinh không hợp lệ');
        $studentDefaults = $fallback === null ? StudentStatusService::defaultFieldsForDateOfBirth((string) $dob) : [];
        $occupationDefault = $fallback === null ? InsurancePolicy::defaultOccupationForDateOfBirth((string) $dob) : null;
        $params = [
            'code' => strtoupper(trim((string) ($data['citizenCode'] ?? $data['citizen_code'] ?? $fallback['citizen_code'] ?? ''))),
            'household_id' => (int) $householdRow['id'],
            'full_name' => $fullName,
            'gender' => in_array(($data['gender'] ?? $fallback['gender'] ?? 'Khác'), ['Nam','Nữ','Khác'], true) ? ($data['gender'] ?? $fallback['gender'] ?? 'Khác') : 'Khác',
            'dob' => $dob,
            'identity' => trim((string) ($data['identityNumber'] ?? $data['identity_number'] ?? $fallback['identity_number'] ?? '')) ?: null,
            'issue_date' => $data['identityIssueDate'] ?? $data['identity_issue_date'] ?? $fallback['identity_issue_date'] ?? null,
            'issue_place' => trim((string) ($data['identityIssuePlace'] ?? $data['identity_issue_place'] ?? $fallback['identity_issue_place'] ?? '')) ?: null,
            'relationship' => $this->relationship($data['relationship'] ?? $data['memberType'] ?? $data['member_type'] ?? $fallback['relationship'] ?? HouseholdRelationPolicy::OTHER_RELATIVE, $data['gender'] ?? $fallback['gender'] ?? null),
            'ethnicity' => trim((string) ($data['ethnicity'] ?? $fallback['ethnicity'] ?? '')) ?: null,
            'religion' => trim((string) ($data['religion'] ?? $fallback['religion'] ?? '')) ?: null,
            'occupation' => trim((string) ($data['occupation'] ?? $fallback['occupation'] ?? $occupationDefault ?? '')) ?: null,
            'father_name' => $this->nullableString($data['fatherName'] ?? $data['father_name'] ?? $fallback['father_name'] ?? null, 255),
            'mother_name' => $this->nullableString($data['motherName'] ?? $data['mother_name'] ?? $fallback['mother_name'] ?? null, 255),
            'phone' => trim((string) (array_key_exists('phone', $data) ? $data['phone'] : ($fallback['phone'] ?? ''))) ?: null,
            'residency' => $this->residency($data['residency_status'] ?? $data['permanentAddress'] ?? $fallback['residency_status'] ?? 'PERMANENT'),
            'current_address' => trim((string) ($data['currentAddress'] ?? $data['current_address'] ?? $fallback['current_address'] ?? '')) ?: null,
            'education' => trim((string) ($data['educationLevel'] ?? $data['education_level'] ?? $fallback['education_level'] ?? $studentDefaults['education'] ?? '')) ?: null,
            'marital' => trim((string) ($data['maritalStatus'] ?? $data['marital_status'] ?? $fallback['marital_status'] ?? '')) ?: null,
            'life' => $this->life($data['status'] ?? $data['life_status'] ?? $fallback['life_status'] ?? 'ALIVE'),
            'presence' => $this->presence($data['presenceStatus'] ?? $data['presence_status'] ?? $fallback['presence_status'] ?? 'AT_HOME'),
            'user' => $userId,
        ];
        $laborFields = ['not_attending_school','pupil','student','employed','unemployed','freelance_labor','out_province_labor','foreign_labor','retired'];
        $ageDefaults = [];
        if ($fallback === null) {
            $age = AgePolicy::ageFromDate((string) $dob);
            if (!$this->anyFieldProvided($data, array_merge($laborFields, ['occupation','education_level']))) {
                foreach (['not_attending_school','pupil','student','employed'] as $column) {
                    if (array_key_exists($column, $studentDefaults)) $ageDefaults[$column] = $studentDefaults[$column];
                }
            }
            $ageDefaults += CitizenPolicyDefaults::defaultsForAge($age);
        }
        foreach ($this->activeExtendedColumns() as $column) {
            $camel = $this->camel($column);
            $updatedSocialAssistanceDefault = $column === 'social_assistance'
                && $fallback !== null
                && !$this->fieldProvided($data, $column)
                && $this->fieldProvided($data, 'date_of_birth')
                && AgePolicy::eligibleForSocialSupport(AgePolicy::ageFromDate((string) $dob));
            $params[$column] = $this->fieldProvided($data, $column)
                ? $this->boolValue($data[$column] ?? $data[$camel] ?? 0)
                : ($updatedSocialAssistanceDefault
                    ? 1
                    : $this->boolValue($fallback[$column] ?? $ageDefaults[$column] ?? 0));
        }
        $this->applyHealthInsuranceParams($params, $data, $fallback, $params['occupation'] ?? null);
        $this->applyTemporaryResidenceParams($params, $data, $fallback);
        return $params;
    }

    private function activeExtendedColumns(): array
    {
        $columns = $this->existingColumns('citizens', array_keys(self::extendedFields()));
        if ($this->healthInsuranceSchemaEnsured && !in_array('has_health_insurance', $columns, true)) $columns[] = 'has_health_insurance';
        return $columns;
    }

    private function statistics(): PopulationStatistics
    {
        return $this->statistics ??= new PopulationStatistics();
    }

    private function healthInsuranceEligibility(): HealthInsuranceEligibilityService
    {
        return $this->healthInsuranceEligibility ??= new HealthInsuranceEligibilityService();
    }

    private function activeHealthInsuranceColumns(): array
    {
        return $this->healthInsuranceSchemaEnsured ? self::HEALTH_INSURANCE_DETAIL_COLUMNS : $this->existingColumns('citizens', self::HEALTH_INSURANCE_DETAIL_COLUMNS);
    }

    private function activeTemporaryResidenceColumns(): array
    {
        return $this->existingColumns('citizens', self::TEMPORARY_RESIDENCE_COLUMNS);
    }

    public function ensureHealthInsuranceSchema(): void
    {
        if ($this->healthInsuranceSchemaEnsured) return;
        $missing = [];
        foreach ($this->healthInsuranceSchemaColumns() as $column => $_definition) {
            if (!$this->columnExists('citizens', $column)) {
                $missing[] = $column;
            }
        }
        if ($missing) {
            throw new \RuntimeException('CITIZEN_HEALTH_INSURANCE_SCHEMA_MISSING: ' . implode(',', $missing));
        }
        $this->healthInsuranceSchemaEnsured = true;
    }

    public function ensureHealthInsuranceSchemaForMaintenance(): void
    {
        if ($this->healthInsuranceSchemaEnsured) return;
        foreach ($this->healthInsuranceSchemaColumns() as $column => $definition) {
            if (!$this->columnExists('citizens', $column)) {
                $this->execute('ALTER TABLE citizens ADD COLUMN ' . $column . ' ' . $definition);
            }
        }
        if ($this->columnExists('citizens', 'has_health_insurance')) {
            $this->execute('ALTER TABLE citizens MODIFY COLUMN has_health_insurance TINYINT(1) NOT NULL DEFAULT 0');
            $this->backfillDefaultHealthInsuranceEligibility();
        }
        $this->backfillDefaultStudentLaborEligibility();
        $this->backfillDefaultSocialAssistanceEligibility();
        $this->createHealthInsuranceIndexIfMissing();
        $this->healthInsuranceSchemaEnsured = true;
    }

    private function healthInsuranceSchemaColumns(): array
    {
        return [
            'father_name' => 'VARCHAR(255) NULL',
            'mother_name' => 'VARCHAR(255) NULL',
            'not_attending_school' => 'TINYINT(1) NOT NULL DEFAULT 0',
            'has_health_insurance' => 'TINYINT(1) NOT NULL DEFAULT 0',
            'health_insurance_number' => 'VARCHAR(20) NULL',
            'health_insurance_group' => 'VARCHAR(100) NULL',
            'health_insurance_start_date' => 'DATE NULL',
            'health_insurance_end_date' => 'DATE NULL',
            'health_insurance_facility' => 'VARCHAR(255) NULL',
        ];
    }

    private function backfillDefaultHealthInsuranceEligibility(): void
    {
        if (!$this->columnExists('citizens', 'date_of_birth')) return;
        $this->execute(
            'UPDATE citizens SET has_health_insurance=1 WHERE status <> "DELETED" AND date_of_birth IS NOT NULL AND COALESCE(has_health_insurance,0)=0 AND ' . InsurancePolicy::defaultEligibilitySql('citizens')
        );
    }

    private function backfillDefaultStudentLaborEligibility(): void
    {
        $required = ['date_of_birth', 'occupation', 'not_attending_school', 'pupil', 'student', 'employed', 'unemployed'];
        foreach ($required as $column) {
            if (!$this->columnExists('citizens', $column)) return;
        }
        $studentCondition = StudentStatusService::studentSql('citizens');
        $this->execute(
            'UPDATE citizens
             SET not_attending_school=0,
                 pupil=1,
                 student=0,
                 employed=0,
                 unemployed=0,
                 occupation=:student_label
             WHERE status <> "DELETED"
               AND date_of_birth IS NOT NULL
               AND ' . $studentCondition . '
               AND (
                    COALESCE(pupil,0)=0
                    OR COALESCE(not_attending_school,0)<>0
                    OR COALESCE(student,0)<>0
                    OR COALESCE(employed,0)<>0
                    OR COALESCE(unemployed,0)<>0
                    OR occupation <> :student_label
               )',
            ['student_label' => StudentStatusService::STUDENT_LABEL]
        );
    }

    private function backfillDefaultSocialAssistanceEligibility(): void
    {
        if (!$this->columnExists('citizens', 'date_of_birth') || !$this->columnExists('citizens', 'social_assistance')) return;
        $this->execute(
            'UPDATE citizens SET social_assistance=1 WHERE status <> "DELETED" AND date_of_birth IS NOT NULL AND COALESCE(social_assistance,0)=0 AND ' . AgePolicy::ageSql('citizens') . ' >= ' . CitizenPolicyDefaults::SOCIAL_ALLOWANCE_DEFAULT_AGE
        );
    }

    private function createHealthInsuranceIndexIfMissing(): void
    {
        $row = $this->fetchOne('SELECT COUNT(*) AS total FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table AND INDEX_NAME = :index', ['table' => 'citizens', 'index' => 'idx_citizens_health_insurance']);
        if ((int) ($row['total'] ?? 0) === 0) {
            $this->execute('CREATE INDEX idx_citizens_health_insurance ON citizens (has_health_insurance, health_insurance_end_date)');
        }
    }

    private function applyHealthInsuranceParams(array &$params, array $data, ?array $fallback, ?string $occupation): void
    {
        $active = $this->activeHealthInsuranceColumns();
        if (!$active) return;
        $value = fn(string $column) => $this->providedValue($data, $column, $fallback);
        $group = $this->healthInsuranceGroup($value('health_insurance_group'));
        $birthDate = array_key_exists('dob', $params) ? $params['dob'] : ($fallback['date_of_birth'] ?? null);
        $today = new \DateTimeImmutable('today', new \DateTimeZone('Asia/Ho_Chi_Minh'));
        $age = AgePolicy::ageFromDate($birthDate, $today);
        $assignChildCard = $birthDate && $birthDate <= $today->format('Y-m-d')
            && $age !== null && $age < 6 && ($group === null || InsurancePolicy::isYoungChildGroup($group));
        $occupationDefault = InsurancePolicy::defaultForLaborOccupation($occupation);
        if ($assignChildCard) {
            $has = 1;
        } elseif ($this->fieldProvided($data, 'has_health_insurance')) {
            $has = $this->boolValue($data['has_health_insurance'] ?? $data['hasHealthInsurance'] ?? $data['health_insurance'] ?? $data['healthInsurance'] ?? 0);
        } elseif ($fallback === null) {
            $has = $this->boolValue($occupationDefault ?? 0);
        } elseif ($occupationDefault === 1 && $this->occupationChanged($data, $fallback, $occupation)) {
            $has = 1;
        } else {
            $has = $this->boolValue($fallback['has_health_insurance'] ?? $fallback['health_insurance'] ?? 0);
        }
        $params['has_health_insurance'] = $has;
        $identity = array_key_exists('identity', $params) ? $params['identity'] : ($fallback['identity_number'] ?? null);
        $params['health_insurance_number'] = $has ? (InsurancePolicy::personalIdentifier($identity)
            ?? $this->nullableString($value('health_insurance_number'), 20)) : null;
        $params['health_insurance_group'] = $assignChildCard ? InsurancePolicy::YOUNG_CHILD_GROUP : ($has ? $group : null);
        $useRecordedDates = $has && (!$assignChildCard || $group !== null);
        $start = $useRecordedDates ? $this->nullableDateWithMessage($value('health_insurance_start_date'), 'Ngày bắt đầu BHYT không hợp lệ') : null;
        $end = $useRecordedDates ? $this->nullableDateWithMessage($value('health_insurance_end_date'), 'Ngày hết hạn BHYT không hợp lệ') : null;
        if ($birthDate && InsurancePolicy::isYoungChildGroup($params['health_insurance_group'])) {
            $start ??= $birthDate;
            $end ??= InsurancePolicy::youngChildCardEndDate($birthDate);
        }
        if ($start !== null && $end !== null && $end < $start) {
            throw new \RuntimeException('Ngày hết hạn BHYT không được trước ngày bắt đầu.');
        }
        $params['health_insurance_start_date'] = $start;
        $params['health_insurance_end_date'] = $end;
        if ($has && InsurancePolicy::isDisabilityGroup($params['health_insurance_group']) && $params['health_insurance_end_date'] === null) {
            $businessToday = new \DateTimeImmutable('today', new \DateTimeZone('Asia/Ho_Chi_Minh'));
            $year = max((int) $businessToday->format('Y'), (int) substr($params['health_insurance_start_date'] ?? '', 0, 4));
            $params['health_insurance_end_date'] = $year . '-12-31';
        }
        $params['health_insurance_facility'] = $has ? $this->nullableString($value('health_insurance_facility'), 255) : null;
    }

    private function applyTemporaryResidenceParams(array &$params, array $data, ?array $fallback): void
    {
        foreach ($this->activeTemporaryResidenceColumns() as $column) {
            $params[$column] = $this->nullableDateWithMessage(
                $this->providedValue($data, $column, $fallback),
                'Ngày tạm trú không hợp lệ'
            );
        }
        if (($params['residency'] ?? 'PERMANENT') !== 'TEMPORARY') return;
        $start = $params['temporary_residence_start_date'] ?? null;
        $end = $params['temporary_residence_end_date'] ?? null;
        if ($start !== null && $end !== null && $end < $start) {
            throw new \RuntimeException('Ngày kết thúc tạm trú không được trước ngày bắt đầu tạm trú.');
        }
    }

    private function addTemporaryResidenceWhere(array &$where, array &$params, array $filters): void
    {
        $status = $this->normalizeTemporaryResidenceStatus($filters['temporaryResidenceStatus'] ?? $filters['temporary_residence_status'] ?? '');
        if ($status !== '') {
            $where[] = "c.residency_status = 'TEMPORARY'";
            if ($status === 'ACTIVE') {
                $where[] = $this->temporaryResidenceActiveConditionSql('c');
            } else {
                $where[] = $this->temporaryResidenceStatusSql('c') . ' = :temporary_residence_status';
                $params['temporary_residence_status'] = $status;
            }
        }
        if ($this->columnExists('citizens', 'temporary_residence_end_date')) {
            $from = $this->nullableDateWithMessage($filters['temporaryResidenceEndFrom'] ?? $filters['temporary_residence_end_from'] ?? null, 'Ngày kết thúc tạm trú không hợp lệ');
            $to = $this->nullableDateWithMessage($filters['temporaryResidenceEndTo'] ?? $filters['temporary_residence_end_to'] ?? null, 'Ngày kết thúc tạm trú không hợp lệ');
            if ($from !== null) { $where[] = 'c.temporary_residence_end_date >= :temporary_residence_end_from'; $params['temporary_residence_end_from'] = $from; }
            if ($to !== null) { $where[] = 'c.temporary_residence_end_date <= :temporary_residence_end_to'; $params['temporary_residence_end_to'] = $to; }
        }
    }

    private function temporaryResidenceStatusSql(string $alias): string
    {
        if (!$this->columnExists('citizens', 'temporary_residence_end_date')) return '"UNSPECIFIED"';
        return 'CASE WHEN ' . $alias . '.residency_status <> "TEMPORARY" THEN NULL WHEN ' . $alias . '.temporary_residence_end_date IS NULL THEN "UNSPECIFIED" WHEN ' . $alias . '.temporary_residence_end_date < CURDATE() THEN "EXPIRED" WHEN ' . $alias . '.temporary_residence_end_date <= DATE_ADD(CURDATE(), INTERVAL 30 DAY) THEN "EXPIRING" ELSE "ACTIVE" END';
    }

    private function temporaryResidenceActiveConditionSql(string $alias): string
    {
        $conditions = [];
        if ($this->columnExists('citizens', 'temporary_residence_start_date')) {
            $conditions[] = '(' . $alias . '.temporary_residence_start_date IS NULL OR ' . $alias . '.temporary_residence_start_date <= CURDATE())';
        }
        if ($this->columnExists('citizens', 'temporary_residence_end_date')) {
            $conditions[] = '(' . $alias . '.temporary_residence_end_date IS NULL OR ' . $alias . '.temporary_residence_end_date >= CURDATE())';
        }
        return $conditions ? '(' . implode(' AND ', $conditions) . ')' : '1=1';
    }

    private function normalizeTemporaryResidenceStatus(mixed $value): string
    {
        $status = strtoupper(trim((string) $value));
        return in_array($status, ['ACTIVE','EXPIRING','EXPIRED','UNSPECIFIED'], true) ? $status : '';
    }

    private function nullableString(mixed $value, int $max): ?string
    {
        $text = trim((string) ($value ?? ''));
        if ($text === '') return null;
        return mb_substr($text, 0, $max);
    }

    private function nullableDateWithMessage(mixed $value, string $message): ?string
    {
        $text = trim((string) ($value ?? ''));
        if ($text === '') return null;
        if (preg_match('/\A(\d{1,2})\/(\d{1,2})\/(\d{4})\z/', $text, $parts)) {
            [, $day, $month, $year] = $parts;
        } elseif (preg_match('/\A(\d{4})-(\d{2})-(\d{2})\z/', $text, $parts)) {
            [, $year, $month, $day] = $parts;
        } else {
            throw new \RuntimeException($message);
        }
        if (!checkdate((int) $month, (int) $day, (int) $year)) {
            throw new \RuntimeException($message);
        }
        return sprintf('%04d-%02d-%02d', $year, $month, $day);
    }

    private function providedValue(array $data, string $column, ?array $fallback): mixed
    {
        if (array_key_exists($column, $data)) return $data[$column];
        $camel = $this->camel($column);
        return array_key_exists($camel, $data) ? $data[$camel] : ($fallback[$column] ?? null);
    }

    private function healthInsuranceGroup(mixed $value): ?string
    {
        $text = $this->nullableString($value, 100);
        if ($text === null) return null;
        return in_array($text, self::HEALTH_INSURANCE_GROUPS, true) ? $text : mb_substr($text, 0, 100);
    }

    private function boolValue(mixed $value): int { $text = mb_strtolower(trim((string) $value)); return in_array($text, ['1','true','yes','co','có','x'], true) ? 1 : 0; }
    private function tableExists(string $table): bool
    {
        $row = $this->fetchOne('SELECT COUNT(*) AS total FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table', ['table' => $table]);
        return (int) ($row['total'] ?? 0) > 0;
    }
    private function syncHealthInsuranceEligibility(int $citizenId, int $userId): void { $this->healthInsuranceEligibility()->synchronizeCitizen($citizenId, $userId); }
    private function camel(string $column): string { return preg_replace_callback('/_([a-z])/', fn($m) => strtoupper($m[1]), $column); }
    private function fieldProvided(array $data, string $column): bool
    {
        $camel = $this->camel($column);
        if (array_key_exists($column, $data) || array_key_exists($camel, $data)) return true;
        if ($column === 'has_health_insurance') return array_key_exists('health_insurance', $data) || array_key_exists('healthInsurance', $data);
        if ($column === 'not_attending_school') return array_key_exists('not_school', $data) || array_key_exists('notSchool', $data);
        return false;
    }

    private function anyFieldProvided(array $data, array $columns): bool
    {
        foreach ($columns as $column) {
            if ($this->fieldProvided($data, $column)) return true;
        }
        return false;
    }

    private function occupationChanged(array $data, array $fallback, ?string $occupation): bool
    {
        if (!$this->fieldProvided($data, 'occupation')) return false;
        return InsurancePolicy::normalize($occupation) !== InsurancePolicy::normalize($fallback['occupation'] ?? null);
    }

    private function searchFlag(string $search): ?string
    {
        $text = $this->normalize($search);
        $map = [
            'dang vien' => 'party_member', 'doan vien' => 'youth_union_member', 'hoi phu nu' => 'women_union_member', 'nong dan' => 'farmers_union_member', 'cuu chien binh' => 'veterans_union_member', 'nguoi cao tuoi' => 'elderly_union_member',
            'nguoi co cong' => '__meritorious_policy__', 'than nhan liet si' => 'martyr_relative', 'thuong binh' => 'wounded_soldier', 'benh binh' => 'sick_soldier', 'chat doc hoa hoc' => 'chemical_warfare_victim', 'tu day' => 'imprisoned_resistance_activist', 'thanh nien xung phong' => 'youth_volunteer', 'anh hung' => 'resistance_hero', 'cach mang' => 'revolutionary_activist', 'khuyet tat' => 'disabled_person', 'tro cap xa hoi' => 'social_assistance', 'bao tro xa hoi' => 'social_assistance', 'bhyt' => 'has_health_insurance', 'bao hiem y te' => 'has_health_insurance',
            'co viec lam' => 'employed', 'that nghiep' => 'unemployed', 'lao dong tu do' => 'freelance_labor', 'ngoai tinh' => 'out_province_labor', 'nuoc ngoai' => 'foreign_labor', 'chua di hoc' => 'not_attending_school', 'hoc sinh' => 'pupil', 'sinh vien' => 'student', 'nghi huu' => 'retired',
        ];
        foreach ($map as $needle => $column) if (str_contains($text, $needle)) return $column;
        return null;
    }

    private function meritoriousPolicyCondition(string $alias, bool $positive = true): string
    {
        $parts = [];
        foreach (array_keys(self::POLICY_FIELDS) as $column) {
            if ($this->columnExists('citizens', $column)) $parts[] = $alias . '.' . $column . ' = 1';
        }
        if (!$parts) return $positive ? '0=1' : '1=1';
        $condition = '(' . implode(' OR ', $parts) . ')';
        return $positive ? $condition : 'NOT ' . $condition;
    }
    private function normalize(string $value): string
    {
        $value = mb_strtolower($value, 'UTF-8');
        $from = ['à','á','ạ','ả','ã','â','ầ','ấ','ậ','ẩ','ẫ','ă','ằ','ắ','ặ','ẳ','ẵ','è','é','ẹ','ẻ','ẽ','ê','ề','ế','ệ','ể','ễ','ì','í','ị','ỉ','ĩ','ò','ó','ọ','ỏ','õ','ô','ồ','ố','ộ','ổ','ỗ','ơ','ờ','ớ','ợ','ở','ỡ','ù','ú','ụ','ủ','ũ','ư','ừ','ứ','ự','ử','ữ','ỳ','ý','ỵ','ỷ','ỹ','đ'];
        $to   = ['a','a','a','a','a','a','a','a','a','a','a','a','a','a','a','a','a','e','e','e','e','e','e','e','e','e','e','e','i','i','i','i','i','o','o','o','o','o','o','o','o','o','o','o','o','o','o','o','o','o','u','u','u','u','u','u','u','u','u','u','u','y','y','y','y','y','d'];
        return trim(preg_replace('/\s+/', ' ', str_replace($from, $to, $value)));
    }

    private function addCategoryWhere(array &$where, array &$params, string $category): void
    {
        match ($category) {
            'poor' => $where[] = 'h.poor_household = 1',
            'near_poor' => $where[] = 'h.near_poor_household = 1',
            'meritorious' => $where[] = $this->meritoriousHouseholdExists('h'),
            'normal' => $where[] = 'h.poor_household = 0 AND h.near_poor_household = 0 AND NOT ' . $this->meritoriousHouseholdExists('h') . ' AND NOT ' . $this->disabledHouseholdExists('h'),
            'other' => $where[] = $this->disabledHouseholdExists('h'),
            'escaped_poverty', 'policy' => $this->addTextCategoryWhere($where, $params, $category),
            default => null,
        };
    }

    private function ensureRelationshipReviewHeadGuard(array $citizen, string $relationship): void
    {
        $wasHead = ((int) ($citizen['head_citizen_id'] ?? 0) === (int) ($citizen['id'] ?? 0)) || HouseholdRelationPolicy::normalizeRelationship($citizen['relationship'] ?? '') === HouseholdRelationPolicy::HEAD;
        if ($wasHead && $relationship !== HouseholdRelationPolicy::HEAD) {
            throw new \RuntimeException('HEAD_CHANGE_REQUIRES_SEPARATE_WORKFLOW');
        }
        if ($relationship !== HouseholdRelationPolicy::HEAD) return;
        $params = $this->withTenant(['household_id' => (int) $citizen['household_id'], 'id' => (int) $citizen['id'], 'head_relationship' => HouseholdRelationPolicy::HEAD]);
        $otherHead = $this->fetchOne('SELECT id FROM citizens WHERE household_id = :household_id AND id <> :id AND relationship = :head_relationship AND ' . $this->statistics()->currentCitizenCondition('citizens') . ' AND ' . $this->tenantWhere('citizens') . ' LIMIT 1', $params);
        if ($otherHead) throw new \RuntimeException('HEAD_CHANGE_REQUIRES_SEPARATE_WORKFLOW');
    }

    private function relationshipReviewPriority(array $row): string
    {
        $memberCount = (int) ($row['current_member_count'] ?? 0);
        $elderlyCount = (int) ($row['elderly_member_count'] ?? 0);
        if ($memberCount === 2 && $elderlyCount === 2) return 'ELDERLY_TWO_MEMBER_HOUSEHOLD';
        if ($memberCount === 2) return 'TWO_MEMBER_HOUSEHOLD';
        return 'MULTI_MEMBER_HOUSEHOLD';
    }

    /** @param list<string> $values */
    private function quotedRelationshipList(array $values): string
    {
        return implode(',', array_map(fn (string $value): string => $this->db->quote($value), $values));
    }
    private function addTextCategoryWhere(array &$where, array &$params, string $category): void
    {
        $label = ['escaped_poverty' => 'Hộ mới thoát nghèo', 'policy' => 'Hộ chính sách'][$category] ?? $category;
        $where[] = '(h.note LIKE :household_category_label OR h.note LIKE :household_category_key)';
        $params['household_category_label'] = '%' . $label . '%';
        $params['household_category_key'] = '%' . str_replace('_', ' ', $category) . '%';
    }

    private function meritoriousHouseholdExists(string $alias): string
    {
        $citizenPolicy = $this->meritoriousPolicyCondition('mhc');
        if ($citizenPolicy === '0=1') return '0=1';
        return 'EXISTS (SELECT 1 FROM citizens mhc WHERE mhc.household_id=' . $alias . '.id AND ' . $this->statistics()->citizenCondition('mhc') . ' AND ' . $citizenPolicy . ')';
    }

    private function disabledHouseholdExists(string $alias): string
    {
        if (!$this->columnExists('citizens', 'disabled_person')) return '0=1';
        return 'EXISTS (SELECT 1 FROM citizens dhc WHERE dhc.household_id=' . $alias . '.id AND ' . $this->statistics()->citizenCondition('dhc') . ' AND dhc.disabled_person=1)';
    }

    private function categoryKey(mixed $value): string
    {
        $text = $this->normalize((string) $value);
        if ($text === '') return '';
        return match (true) {
            str_contains($text, 'can ngheo') || str_contains($text, 'near poor') => 'near_poor',
            str_contains($text, 'moi thoat ngheo') || str_contains($text, 'thoat ngheo') || str_contains($text, 'escaped poverty') => 'escaped_poverty',
            str_contains($text, 'chinh sach') || str_contains($text, 'policy') => 'policy',
            str_contains($text, 'co cong') || str_contains($text, 'gia dinh co cong') || str_contains($text, 'meritorious') => 'meritorious',
            str_contains($text, 'binh thuong') || str_contains($text, 'normal') || $text === 'khong' => 'normal',
            str_contains($text, 'khac') || str_contains($text, 'tan tat') || str_contains($text, 'khuyet tat') || str_contains($text, 'other') => 'other',
            str_contains($text, 'ngheo') || str_contains($text, 'poor') => 'poor',
            default => '',
        };
    }

    private function ensureSingleHead(int $householdId, ?int $ignoreId, string $relationship): void
    {
        if ($relationship !== 'Chủ hộ') return;
        $params = $this->withTenant(['household_id' => $householdId]);
        $sql = 'SELECT id, full_name FROM citizens WHERE household_id=:household_id AND relationship="Chủ hộ" AND status <> "DELETED"';
        $sql .= ' AND ' . $this->tenantWhere('citizens');
        if ($ignoreId) { $sql .= ' AND id <> :id'; $params['id'] = $ignoreId; }
        $head = $this->fetchOne($sql, $params);
        if ($head) throw new \RuntimeException('Hộ này đã có Chủ hộ: ' . $head['full_name']);
    }

    private function lockCitizenForUpdate(int $id): void
    {
        $this->fetchOne('SELECT id FROM citizens WHERE id=:id AND ' . $this->tenantWhere('citizens') . ' FOR UPDATE', $this->withTenant(['id' => $id]));
    }

    private function lockHouseholdsForUpdate(array $householdIds): void
    {
        $householdIds = array_values(array_unique(array_filter(array_map('intval', $householdIds), fn (int $value): bool => $value > 0)));
        sort($householdIds, SORT_NUMERIC);
        foreach ($householdIds as $householdId) $this->fetchOne('SELECT id FROM households WHERE id=:id AND ' . $this->tenantWhere('households') . ' FOR UPDATE', $this->withTenant(['id' => $householdId]));
    }

    private function endDeceasedHeadRoles(int $householdId, int $newHeadId, int $userId): void
    {
        $this->execute('UPDATE citizens SET relationship=:replacement, updated_by=:user WHERE household_id=:household_id AND id<>:new_head_id AND relationship=:head AND status<>"DELETED" AND life_status="DECEASED" AND ' . $this->tenantWhere('citizens'), $this->withTenant(['replacement' => HouseholdRelationPolicy::OTHER_RELATIVE, 'user' => $userId, 'household_id' => $householdId, 'new_head_id' => $newHeadId, 'head' => HouseholdRelationPolicy::HEAD]));
    }

    private function ensureUniqueIdentity(?string $identity, ?int $ignoreId = null): void
    {
        if (!$identity) return;
        $params = $this->withTenant(['identity' => $identity]);
        $sql = 'SELECT id FROM citizens WHERE identity_number=:identity AND status <> "DELETED" AND ' . $this->tenantWhere('citizens');
        if ($ignoreId) { $sql .= ' AND id <> :id'; $params['id'] = $ignoreId; }
        if ($this->fetchOne($sql, $params)) throw new \RuntimeException('CCCD đã tồn tại');
    }

    private function syncHouseholdHead(int $householdId, int $userId): void
    {
        $previous = $this->fetchOne('SELECT head_citizen_name FROM households WHERE id=:id AND '
            .$this->tenantWhere('households').' FOR UPDATE', $this->withTenant(['id'=>$householdId]));
        $head = $this->fetchOne('SELECT id, full_name FROM citizens WHERE household_id=:household_id AND relationship="Chủ hộ" AND ' . $this->statistics()->currentCitizenCondition('citizens') . ' AND ' . $this->tenantWhere('citizens') . ' ORDER BY id LIMIT 1', $this->withTenant(['household_id' => $householdId]));
        $this->execute('UPDATE households SET head_citizen_id=:head_id, head_citizen_name=:head_name WHERE id=:household_id AND ' . $this->tenantWhere('households'), $this->withTenant(['household_id' => $householdId, 'head_id' => $head['id'] ?? null, 'head_name' => $head['full_name'] ?? null]));
        $oldName = trim((string)($previous['head_citizen_name'] ?? ''));
        $newName = trim((string)($head['full_name'] ?? ''));
        if ($previous && $oldName !== $newName) {
            (new \App\Models\AuditLog())->write($userId, null, 'household', 'head_name', 'Thay đổi tên chủ hộ',
                (string)$householdId, ['before'=>['head_citizen_name'=>$oldName], 'after'=>['head_citizen_name'=>$newName]]);
        }
    }

    private function relationship(mixed $value, mixed $gender = null): string { return HouseholdRelationPolicy::normalizeRelationship($value, $gender); }
    private function residency(mixed $value): string { $text = mb_strtolower(trim((string) $value)); return in_array($text, ['temporary','temporary_residence','tạm trú','tam tru'], true) ? 'TEMPORARY' : 'PERMANENT'; }
    private function presence(mixed $value): string
    {
        $text = mb_strtolower(trim((string) $value));
        if (in_array($text, ['moved_out','moved out','transferred_out','transferred out','chuyển đi','da chuyen di','đã chuyển đi'], true)) return 'MOVED_OUT';
        return in_array($text, ['away','đi vắng','di vang','tam vang','tạm vắng'], true) ? 'AWAY' : 'AT_HOME';
    }
    private function life(mixed $value): string { $text = mb_strtolower(trim((string) $value)); return in_array($text, ['deceased','dead','đã chết','da chet'], true) ? 'DECEASED' : 'ALIVE'; }
}
