<?php

namespace App\Services;

use App\Core\BaseModel;
use App\Policies\AgePolicy;
use App\Policies\InsurancePolicy;
use DateTimeImmutable;
use DateTimeInterface;
use RuntimeException;
use Throwable;

final class HealthInsuranceEligibilityService extends BaseModel
{
    public const TYPE_STUDENT = 'STUDENT';
    public const TYPE_MEDIUM_HOUSEHOLD = 'MEDIUM_HOUSEHOLD';
    public const TYPE_POOR_HOUSEHOLD = 'POOR_HOUSEHOLD';
    public const TYPE_NEAR_POOR_HOUSEHOLD = 'NEAR_POOR_HOUSEHOLD';
    public const TYPE_POLICY = 'POLICY';
    public const TYPE_OTHER = 'OTHER';

    public const SOURCE_AGE_RULE = 'AGE_RULE';
    public const SOURCE_HOUSEHOLD_MEDIUM = 'HOUSEHOLD_MEDIUM';
    public const SOURCE_MEDIUM_PURCHASE = 'HOUSEHOLD_MEDIUM_PURCHASE';
    public const MEDIUM_PURCHASE_FACILITY = 'Trạm Y tế xã Hồng Phong';
    public const SOURCE_POLICY_RECORD = 'POLICY_RECORD';
    public const SOURCE_MANUAL = 'MANUAL';
    public const SOURCE_SCHOOL_CONFIRMED = 'SCHOOL_CONFIRMED';

    private const ACTIVE = 'ACTIVE';
    private const ENDED = 'ENDED';
    private ?bool $schemaAvailable = null;

    public function synchronizeYoungChildCards(DateTimeInterface $today): int
    {
        $statistics = new \App\Models\PopulationStatistics();
        $childGroup = InsurancePolicy::youngChildGroupSql('c');
        $params = $this->withTenant([
            'today' => $today->format('Y-m-d'),
            'six_years_ago' => DateTimeImmutable::createFromInterface($today)->modify('-6 years')->format('Y-m-d'),
        ]);
        $this->db->beginTransaction();
        try {
            $rows = $this->fetchAll(
                "SELECT c.id,c.date_of_birth,c.identity_number,c.has_health_insurance,c.health_insurance_group,
                    c.health_insurance_number,c.health_insurance_start_date,c.health_insurance_end_date
                 FROM citizens c INNER JOIN households h ON h.id=c.household_id
                 WHERE c.date_of_birth>:six_years_ago AND c.date_of_birth<=:today
                   AND (TRIM(COALESCE(c.health_insurance_group,''))='' OR $childGroup)
                   AND " . $this->tenantWhere('c', 'citizens') . ' AND ' . $statistics->currentCitizenCondition('c') . ' AND ' . $statistics->openHouseholdCondition('h')
                      . ' ORDER BY c.id FOR UPDATE',
                $params
            );
            $count = 0;
            foreach ($rows as $row) {
                $birth = $row['date_of_birth'];
                $alreadyChild = InsurancePolicy::isYoungChildGroup($row['health_insurance_group']);
                $start = ($alreadyChild ? $row['health_insurance_start_date'] : null) ?: $birth;
                $end = ($alreadyChild ? $row['health_insurance_end_date'] : null) ?: InsurancePolicy::youngChildCardEndDate($birth);
                $number = InsurancePolicy::personalIdentifier($row['identity_number']) ?? $row['health_insurance_number'];
                if ($end < $start || ((int) $row['has_health_insurance'] === 1 && $row['health_insurance_group'] === InsurancePolicy::YOUNG_CHILD_GROUP
                    && $start === $row['health_insurance_start_date'] && $end === $row['health_insurance_end_date']
                    && $number === $row['health_insurance_number'])) continue;

                $count += $this->execute(
                    'UPDATE citizens SET has_health_insurance=1,health_insurance_group=:child_group,
                        health_insurance_number=:number,health_insurance_start_date=:start_date,health_insurance_end_date=:end_date
                     WHERE id=:id AND ' . $this->tenantWhere('citizens'),
                    $this->withTenant(['id' => $row['id'], 'child_group' => InsurancePolicy::YOUNG_CHILD_GROUP,
                        'number' => $number, 'start_date' => $start, 'end_date' => $end])
                );
            }
            $this->db->commit();
            return $count;
        } catch (Throwable $error) {
            $this->db->rollBack();
            throw $error;
        }
    }

    public function confirmSchoolCards(array $ids, string $from, string $to, int $userId, ?array &$issues = null): int
    {
        if (!$this->schemaAvailable()) throw new RuntimeException('Hồ sơ BHYT chưa sẵn sàng.');
        $year = (int) substr($from, 0, 4);
        $statistics = new \App\Models\PopulationStatistics();
        $placeholders = [];
        $params = [];
        foreach ($ids as $index => $id) {
            $placeholders[] = ':id' . $index;
            $params['id' . $index] = $id;
        }
        $this->db->beginTransaction();
        try {
            $periods = [];
            $candidates = $this->fetchAll('SELECT c.id,c.household_id,c.health_insurance_group,c.has_health_insurance,
                c.health_insurance_end_date,c.date_of_birth, (' . $statistics->schoolInsuranceProfileSql('c') . ') AS student_profile
                FROM citizens c INNER JOIN households h ON h.id=c.household_id
                WHERE c.id IN (' . implode(',', $placeholders) . ') AND '
                . $statistics->currentCitizenCondition('c') . ' AND ' . $statistics->openHouseholdCondition('h')
                . ' ORDER BY c.id FOR UPDATE', $params);
            $byId = array_column($candidates, null, 'id');
            $problems = [];
            foreach ($ids as $id) {
                $row = $byId[$id] ?? null;
                if (!$row) {
                    $problems[$id] = 'Hồ sơ hoặc hộ không còn trong danh sách đang quản lý.';
                } elseif (empty($row['date_of_birth']) || $row['date_of_birth'] === '0000-00-00') {
                    $problems[$id] = 'Thiếu ngày sinh hợp lệ.';
                } elseif (!($periods[$id] = InsurancePolicy::schoolCardPeriod($row['date_of_birth'], $from, $to,
                    InsurancePolicy::isYoungChildGroup($row['health_insurance_group']) ? $row['health_insurance_end_date'] : null))) {
                    $problems[$id] = 'Kỳ thẻ không phù hợp với năm vào lớp 1 hoặc thời hạn thẻ trẻ em.';
                } elseif (!$row['student_profile']) {
                    $problems[$id] = InsurancePolicy::isYoungChildGroup($row['health_insurance_group'])
                        ? 'Thẻ trẻ em còn hiệu lực hoặc chưa đến tuổi vào lớp 1. Kiểm tra ngày bắt đầu sau ' . $row['health_insurance_end_date'] . '.'
                        : 'Không thuộc nhóm BHYT qua nhà trường theo hồ sơ hiện tại.';
                }
            }
            foreach ($periods as $id => $period) {
                if (!$period || isset($problems[$id])) continue;
                $overlap = $this->fetchOne('SELECT id FROM citizen_health_insurance_records
                    WHERE citizen_id=:cid AND insurance_source="SCHOOL_CONFIRMED" AND status="ACTIVE"
                    AND deleted_at IS NULL AND insurance_year<>:yr AND effective_from<=:until_date
                    AND (effective_to IS NULL OR effective_to>=:since_date) AND ' . $this->tenantWhere('citizen_health_insurance_records') . ' LIMIT 1',
                    $this->withTenant(['cid'=>$id, 'yr'=>$year, 'until_date'=>$period[1], 'since_date'=>$period[0]]));
                if ($overlap) $problems[$id] = 'Đã có kỳ BHYT nhà trường khác năm trùng thời gian.';
            }
            if ($problems) {
                if ($issues === null) throw new \InvalidArgumentException('Có hồ sơ chưa đủ điều kiện xác nhận BHYT qua nhà trường.');
                $issues = $problems;
                $this->db->rollBack();
                return 0;
            }
            $rows = $candidates;
            $today = $this->mediumPurchaseToday();
            foreach ($rows as $row) {
                $id = (int) $row['id'];
                [$from, $to] = $periods[$id];
                $this->ensureActiveRecord($id, (int) $row['household_id'], $year, self::TYPE_STUDENT, self::SOURCE_SCHOOL_CONFIRMED, $from, $to, $userId, []);
                $oldGroup = trim((string) $row['health_insurance_group']);
                if ($from <= $today && $to >= $today && ((int) $row['has_health_insurance'] !== 1
                    || $oldGroup === '' || InsurancePolicy::isStudentGroup($oldGroup)
                    || (!empty($row['health_insurance_end_date']) && $row['health_insurance_end_date'] < $today))) {
                    $this->execute('UPDATE citizens SET has_health_insurance=1,health_insurance_group=:school_group,
                        health_insurance_start_date=:from_date,health_insurance_end_date=:to_date,
                        health_insurance_number=CASE WHEN LENGTH(TRIM(identity_number))=12 AND TRIM(identity_number) REGEXP \'^[0-9]{12}$\'
                            THEN TRIM(identity_number) ELSE health_insurance_number END, updated_by=:user
                        WHERE id=:citizen AND ' . $this->tenantWhere('citizens'),
                        $this->withTenant(['citizen' => $id, 'school_group' => InsurancePolicy::STUDENT_GROUP,
                            'from_date' => $from, 'to_date' => $to, 'user' => $userId]));
                }
            }
            $this->db->commit();
            return count($rows);
        } catch (Throwable $error) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $error;
        }
    }

    public static function classify(?string $dateOfBirth, bool $householdMedium, ?DateTimeInterface $referenceDate = null): ?array
    {
        $referenceDate ??= new DateTimeImmutable('today');
        $age = AgePolicy::ageFromDate($dateOfBirth, $referenceDate);
        if ($age === null) return null;

        $yearStart = DateTimeImmutable::createFromInterface($referenceDate)->setDate((int) $referenceDate->format('Y'), 1, 1);
        // The school year at the start of the insurance year determines the full calendar-year period.
        if (InsurancePolicy::hasDefaultHealthInsuranceForDateOfBirth($dateOfBirth, $yearStart)) {
            return ['type' => self::TYPE_STUDENT, 'source' => self::SOURCE_AGE_RULE, 'age' => $age];
        }
        if (InsurancePolicy::hasDefaultHealthInsuranceForDateOfBirth($dateOfBirth, $referenceDate)) {
            $academicStart = $yearStart->setDate((int) $yearStart->format('Y'), AgePolicy::ACADEMIC_YEAR_START_MONTH, 1);
            $minimumAgeDate = (new DateTimeImmutable($dateOfBirth))->modify('+' . AgePolicy::STUDENT_MIN_AGE . ' years');
            return ['type' => self::TYPE_STUDENT, 'source' => self::SOURCE_AGE_RULE, 'age' => $age,
                'effective_from' => max($academicStart, $minimumAgeDate)->format('Y-m-d')];
        }

        if ($householdMedium) {
            return ['type' => self::TYPE_MEDIUM_HOUSEHOLD, 'source' => self::SOURCE_HOUSEHOLD_MEDIUM, 'age' => $age];
        }

        return ['type' => null, 'source' => null, 'age' => $age];
    }

    public static function legacyGroupForType(?string $type): ?string
    {
        return match ($type) {
            self::TYPE_STUDENT => InsurancePolicy::STUDENT_GROUP,
            self::TYPE_MEDIUM_HOUSEHOLD => 'Hộ trung bình',
            self::TYPE_POOR_HOUSEHOLD => 'Hộ nghèo',
            self::TYPE_NEAR_POOR_HOUSEHOLD => 'Hộ cận nghèo',
            self::TYPE_POLICY => 'Chính sách',
            self::TYPE_OTHER => 'Đối tượng khác',
            default => null,
        };
    }

    public function synchronizeCitizen(int $citizenId, ?int $userId, ?DateTimeInterface $referenceDate = null, array $requestMeta = []): void
    {
        if (!$this->schemaAvailable()) {
            $this->logMissingSchema('synchronizeCitizen', $citizenId);
            return;
        }
        $citizen = $this->fetchOne(
            'SELECT c.id, c.household_id, c.date_of_birth, h.status AS household_status
             FROM citizens c INNER JOIN households h ON h.id=c.household_id
             WHERE c.id=:id AND COALESCE(c.status,"ACTIVE") <> "DELETED"
               AND h.status NOT IN ("DELETED","ENDED","MERGED","TRANSFERRED_OUT","MOVED_OUT","INACTIVE")
               AND ' . $this->tenantWhere('c', 'citizens') . ' AND ' . $this->tenantWhere('h', 'households'),
            $this->withTenant(['id' => $citizenId])
        );
        if (!$citizen) return;

        $referenceDate ??= new DateTimeImmutable('today');
        $year = (int) $referenceDate->format('Y');
        $householdId = (int) $citizen['household_id'];
        $isMedium = $this->householdHasMediumForYear($householdId, $year);
        $target = self::classify((string) $citizen['date_of_birth'], $isMedium, $referenceDate);

        $startedTransaction = !$this->db->inTransaction();
        if ($startedTransaction) $this->db->beginTransaction();
        try {
            $changed = $this->endSupersededSystemRecords($citizenId, $householdId, $year, $target['type'] ?? null, $userId, $requestMeta) > 0;
            $legacy = $this->legacyHealthInsuranceFields($citizenId);
            if (($target['type'] ?? null) !== null && !$this->hasPriorityRecord($citizenId, $year) && !$this->hasLegacyPriorityInsurance($legacy)) {
                $effectiveTo = $this->yearEnd($year);
                $changed = $this->ensureActiveRecord($citizenId, $householdId, $year, $target['type'], $target['source'], $target['effective_from'] ?? $this->yearStart($year), $effectiveTo, $userId, $requestMeta) || $changed;
            }
            if ($changed || $this->effectiveRecordForCitizen($citizenId)) $this->recalculateLegacyFields($citizenId, $userId);
            if ($startedTransaction) $this->db->commit();
        } catch (Throwable $e) {
            if ($startedTransaction && $this->db->inTransaction()) $this->db->rollBack();
            throw $e;
        }
    }

    public function synchronizeHousehold(int $householdId, int $userId, ?DateTimeInterface $referenceDate = null, array $requestMeta = []): void
    {
        if (!$this->schemaAvailable()) {
            $this->logMissingSchema('synchronizeHousehold', $householdId);
            return;
        }
        $referenceDate ??= new DateTimeImmutable('today');
        $citizens = $this->fetchAll(
            'SELECT c.id FROM citizens c INNER JOIN households h ON h.id=c.household_id
             WHERE c.household_id=:household_id
               AND COALESCE(c.status,"ACTIVE") <> "DELETED"
               AND h.status NOT IN ("DELETED","ENDED","MERGED","TRANSFERRED_OUT","MOVED_OUT","INACTIVE")
               AND ' . $this->tenantWhere('c', 'citizens') . ' AND ' . $this->tenantWhere('h', 'households'),
            $this->withTenant(['household_id' => $householdId])
        );
        foreach ($citizens as $citizen) {
            $this->synchronizeCitizen((int) $citizen['id'], $userId, $referenceDate, $requestMeta);
        }
    }

    public function synchronizeStudentCards(DateTimeInterface $today): void
    {
        if (!$this->schemaAvailable()) throw new RuntimeException('Student BHYT schema is incomplete');
        $year = (int) $today->format('Y');
        $current = (new \App\Models\PopulationStatistics())->currentCitizenCondition('c');
        $schoolProfile = [];
        if ($this->columnExists('citizens', 'occupation')) {
            $schoolProfile[] = 'LOWER(TRIM(c.occupation)) IN ("học sinh","hoc sinh","sinh viên","sinh vien")';
        }
        foreach (['pupil', 'student'] as $field) {
            if ($this->columnExists('citizens', $field)) $schoolProfile[] = 'c.' . $field . '=1';
        }
        $unclassifiedStudent = $schoolProfile ? 'OR (TRIM(COALESCE(c.health_insurance_group,\'\'))=\'\'
                AND c.date_of_birth>=:school_birth_cutoff AND (' . implode(' OR ', $schoolProfile) . '))' : '';
        $schoolBirthYear = AgePolicy::academicYear(new DateTimeImmutable($this->yearStart($year))) - AgePolicy::STUDENT_MAX_ACADEMIC_AGE;
        $citizens = $this->fetchAll(
            'SELECT c.id FROM citizens c WHERE ' . $current . ' AND ' . $this->tenantWhere('c', 'citizens') . '
             AND c.date_of_birth >= :birth_cutoff
             AND (LOWER(TRIM(c.health_insurance_group)) IN ("học sinh","hoc sinh","học sinh - sinh viên","hoc sinh - sinh vien","sinh viên","sinh vien")
                OR EXISTS (SELECT 1 FROM citizen_health_insurance_records r
                    WHERE r.citizen_id=c.id AND r.village_id=c.village_id AND r.insurance_type="STUDENT" AND r.insurance_source="AGE_RULE"
                    AND r.insurance_year>=:previous_year AND r.status="ACTIVE" AND r.deleted_at IS NULL)
                ' . $unclassifiedStudent . ')',
            $this->withTenant(['birth_cutoff' => $this->yearStart($year - AgePolicy::STUDENT_MAX_ACADEMIC_AGE - 2),
                'previous_year' => $year - 1, 'school_birth_cutoff' => $this->yearStart($schoolBirthYear)])
        );
        foreach ($citizens as $citizen) {
            $this->synchronizeCitizen((int) $citizen['id'], null, $today);
        }
    }

    public function repairUnderageStudentCards(DateTimeInterface $today): int
    {
        if (!$this->schemaAvailable()) throw new RuntimeException('Student BHYT schema is incomplete');
        $threshold = DateTimeImmutable::createFromInterface($today)->modify('-' . AgePolicy::STUDENT_MIN_AGE . ' years');
        $this->db->beginTransaction();
        try {
            $records = $this->fetchAll(
                'SELECT r.* FROM citizen_health_insurance_records r INNER JOIN citizens c
                    ON c.id=r.citizen_id AND c.village_id=r.village_id
                 WHERE ' . $this->tenantWhere('r', 'citizen_health_insurance_records') . '
                   AND c.date_of_birth>:birth_cutoff AND c.date_of_birth<=:today AND c.status<>"DELETED"
                   AND r.insurance_type="STUDENT" AND r.insurance_source="AGE_RULE" AND r.status="ACTIVE"
                   AND r.deleted_at IS NULL AND r.insurance_year>=:year ORDER BY r.insurance_year,r.id FOR UPDATE',
                $this->withTenant(['birth_cutoff' => $this->dateString($threshold), 'today' => $this->dateString($today),
                    'year' => (int) $today->format('Y')])
            );
            foreach ($records as $record) {
                $citizenId = (int) $record['citizen_id'];
                $legacy = $this->legacyHealthInsuranceFields($citizenId);
                $this->endRecord($record, $record['effective_to'] ?: $this->yearEnd((int) $record['insurance_year']), null, []);
                if (!InsurancePolicy::isStudentGroup($legacy['health_insurance_group'])
                    || $legacy['health_insurance_end_date'] !== $record['effective_to']) continue;
                $snapshot = json_decode((string) $record['legacy_snapshot_json'], true) ?: [];
                $restore = (int) ($snapshot['has_health_insurance'] ?? 0) === 1
                    && !InsurancePolicy::isStudentGroup($snapshot['health_insurance_group'] ?? null);
                $this->execute(
                    'UPDATE citizens SET has_health_insurance=:coverage,health_insurance_group=:group_name,
                        health_insurance_start_date=:start_date,health_insurance_end_date=:end_date
                     WHERE id=:id AND ' . $this->tenantWhere('citizens'),
                    $this->withTenant(['id' => $citizenId, 'coverage' => $restore ? 1 : 0,
                        'group_name' => $restore ? ($snapshot['health_insurance_group'] ?? null) : null,
                        'start_date' => $restore ? ($snapshot['health_insurance_start_date'] ?? null) : null,
                        'end_date' => $restore ? ($snapshot['health_insurance_end_date'] ?? null) : null])
                );
            }
            $this->db->commit();
            return count($records);
        } catch (Throwable $error) {
            $this->db->rollBack();
            throw $error;
        }
    }

    public function synchronizeIssuedHouseholdCards(DateTimeInterface $today): int
    {
        if (!$this->schemaAvailable()) throw new RuntimeException('Household BHYT schema is incomplete');
        $day = $this->dateString($today);
        $rows = $this->fetchAll(
            'SELECT DISTINCT r.citizen_id FROM citizen_health_insurance_records r INNER JOIN citizens c
                ON c.id=r.citizen_id AND c.village_id=r.village_id
             WHERE ' . $this->tenantWhere('r', 'citizen_health_insurance_records') . '
               AND c.status<>"DELETED" AND r.insurance_source=:source AND r.status="ACTIVE" AND r.deleted_at IS NULL
               AND r.effective_from<=:started AND r.effective_to>=:unexpired
               AND (COALESCE(c.has_health_insurance,0)<>1 OR c.health_insurance_end_date IS NULL OR c.health_insurance_end_date<>r.effective_to
                 OR c.health_insurance_start_date IS NULL OR c.health_insurance_start_date<>r.effective_from
                 OR COALESCE(c.health_insurance_facility,\'\')<>:facility OR COALESCE(c.health_insurance_group,\'\')<>
                    CASE r.insurance_type WHEN "POOR_HOUSEHOLD" THEN :poor WHEN "NEAR_POOR_HOUSEHOLD" THEN :near_poor ELSE :medium END)',
            $this->withTenant(['source' => self::SOURCE_MEDIUM_PURCHASE, 'started' => $day, 'unexpired' => $day,
                'facility' => self::MEDIUM_PURCHASE_FACILITY, 'poor' => self::legacyGroupForType(self::TYPE_POOR_HOUSEHOLD),
                'near_poor' => self::legacyGroupForType(self::TYPE_NEAR_POOR_HOUSEHOLD), 'medium' => self::legacyGroupForType(self::TYPE_MEDIUM_HOUSEHOLD)])
        );
        foreach ($rows as $row) {
            $this->recalculateLegacyFields((int) $row['citizen_id'], null);
        }
        return count($rows);
    }

    public function endHouseholdCardCoverage(int $householdId, string $householdType, int $year, int $userId, array $requestMeta = []): int
    {
        if (!$this->schemaAvailable()) {
            $this->logMissingSchema('endHouseholdCardCoverage', $householdId);
            return 0;
        }
        $type = self::householdInsuranceType($householdType);
        $rows = $this->fetchAll(
            'SELECT * FROM citizen_health_insurance_records
             WHERE household_id=:household_id AND insurance_year>=:insurance_year AND insurance_type=:type
               AND insurance_source IN (:confirmed_source,:medium_source)
               AND status=:status AND deleted_at IS NULL
               AND ' . $this->tenantWhere('citizen_health_insurance_records'),
            $this->withTenant([
                'household_id' => $householdId,
                'insurance_year' => $year,
                'type' => $type,
                'confirmed_source' => self::SOURCE_MEDIUM_PURCHASE,
                'medium_source' => self::SOURCE_HOUSEHOLD_MEDIUM,
                'status' => self::ACTIVE,
            ])
        );

        $ended = 0;
        $startedTransaction = !$this->db->inTransaction();
        if ($startedTransaction) $this->db->beginTransaction();
        try {
            foreach ($rows as $row) {
                if ((int) $row['insurance_year'] > $year) {
                    $this->endRecord($row, $row['effective_to'] ?: $this->yearEnd((int) $row['insurance_year']), $userId, $requestMeta);
                    $ended++;
                } elseif ($row['effective_to'] === null || $row['effective_to'] > $this->yearEnd($year)) {
                    $this->setCoverageEnd($row, $this->yearEnd($year), $userId, $requestMeta);
                }
            }
            if ($startedTransaction) $this->db->commit();
        } catch (Throwable $e) {
            if ($startedTransaction && $this->db->inTransaction()) $this->db->rollBack();
            throw $e;
        }
        return $ended;
    }

    public function reconcileYear(int $year, int $userId, array $requestMeta = []): array
    {
        if (!$this->schemaAvailable()) {
            $this->logMissingSchema('reconcileYear', $year);
            return ['households' => 0, 'year' => $year, 'skipped' => 'canonical_schema_missing'];
        }
        $households = $this->fetchAll(
            'SELECT DISTINCT h.id FROM households h
             WHERE h.status NOT IN ("DELETED","ENDED","MERGED","TRANSFERRED_OUT","MOVED_OUT","INACTIVE")
               AND ' . $this->tenantWhere('h', 'households'),
            $this->withTenant()
        );
        foreach ($households as $household) {
            $this->synchronizeHousehold((int) $household['id'], $userId, new DateTimeImmutable($year . '-01-01'), $requestMeta);
        }
        return ['households' => count($households), 'year' => $year];
    }

    public function confirmPolicyHealthInsurance(int $citizenId, int $userId, ?string $groupName = null, ?DateTimeInterface $referenceDate = null, array $requestMeta = []): void
    {
        if (!$this->schemaAvailable()) {
            $this->logMissingSchema('confirmPolicyHealthInsurance', $citizenId);
            return;
        }

        $referenceDate ??= new DateTimeImmutable('today');
        $year = (int) $referenceDate->format('Y');
        $citizen = $this->fetchOne(
            'SELECT c.id, c.household_id FROM citizens c INNER JOIN households h ON h.id=c.household_id
             WHERE c.id=:id AND COALESCE(c.status,"ACTIVE") <> "DELETED"
               AND h.status NOT IN ("DELETED","ENDED","MERGED","TRANSFERRED_OUT","MOVED_OUT","INACTIVE")
               AND ' . $this->tenantWhere('c', 'citizens') . ' AND ' . $this->tenantWhere('h', 'households'),
            $this->withTenant(['id' => $citizenId])
        );
        if (!$citizen) return;

        $startedTransaction = !$this->db->inTransaction();
        if ($startedTransaction) $this->db->beginTransaction();
        try {
            $householdId = (int) $citizen['household_id'];
            $legacy = $this->legacyHealthInsuranceFields($citizenId);
            $day = $this->dateString($referenceDate);
            $end = $legacy['health_insurance_end_date'];
            $start = $legacy['health_insurance_start_date'] ?? $day;
            if ($end !== null) $start = min($start, $end);
            $this->endSupersededSystemRecords($citizenId, $householdId, $year, null, $userId, $requestMeta);
            $this->ensureActiveRecord($citizenId, $householdId, $year, self::TYPE_POLICY, self::SOURCE_POLICY_RECORD, $start, $end, $userId, $requestMeta);
            $groupName = trim((string) ($groupName ?? ''));
            $this->execute(
                'UPDATE citizens SET has_health_insurance=1,health_insurance_group=:group_name,
                    health_insurance_start_date=COALESCE(health_insurance_start_date,:start_date),updated_by=:user
                 WHERE id=:id AND ' . $this->tenantWhere('citizens'),
                $this->withTenant(['id' => $citizenId, 'group_name' => $groupName !== '' ? mb_substr($groupName, 0, 100)
                    : ($legacy['health_insurance_group'] ?? self::legacyGroupForType(self::TYPE_POLICY)),
                    'start_date' => $start, 'user' => $userId])
            );
            if ($startedTransaction) $this->db->commit();
        } catch (Throwable $e) {
            if ($startedTransaction && $this->db->inTransaction()) $this->db->rollBack();
            throw $e;
        }
    }

    public function renewDisabilityCards(DateTimeInterface $today, ?int $citizenId = null): int
    {
        foreach (['citizen_policy_records' => 'benefit_end_date', 'policy_subject_types' => 'code',
            'citizens' => 'health_insurance_end_date', 'citizen_health_insurance_records' => 'insurance_source'] as $table => $column) {
            if (!$this->columnExists($table, $column)) {
                throw new RuntimeException('Disability BHYT renewal schema is incomplete: ' . $table);
            }
        }
        $year = (int) $today->format('Y');
        $day = $today->format('Y-m-d');
        $priorEnd = $this->yearEnd($year - 1);
        $from = $this->yearStart($year);
        $to = $this->yearEnd($year);
        $current = (new \App\Models\PopulationStatistics())->currentCitizenCondition('c');
        $group = InsurancePolicy::disabilityGroupSql('c');
        $scope = $citizenId !== null ? 'c.id=:citizen_id' : '((' . $group . '
            AND c.has_health_insurance=1 AND (c.health_insurance_end_date IS NULL
                OR (c.health_insurance_end_date<=:prior_end AND SUBSTR(c.health_insurance_end_date,6)="12-31"))
            AND (c.health_insurance_start_date IS NULL OR c.health_insurance_start_date<=:card_today))
            OR ((COALESCE(c.has_health_insurance,0)<>1 OR NOT (' . $group . '))
                AND NOT EXISTS (SELECT 1 FROM citizen_health_insurance_records previous
                    WHERE previous.citizen_id=c.id AND previous.village_id=c.village_id
                    AND previous.insurance_source="DISABILITY_ANNUAL" AND previous.deleted_at IS NULL)))';
        $eligible = 'SELECT c.id, c.household_id, c.health_insurance_start_date,
            c.health_insurance_group, c.has_health_insurance, c.identity_number
            FROM citizens c WHERE ' . $this->tenantWhere('c', 'citizens') . ' AND ' . $current . ' AND ' . $scope . '
            AND EXISTS (SELECT 1 FROM citizen_policy_records p INNER JOIN policy_subject_types t
                ON t.id=p.policy_type_id AND t.village_id=p.village_id
                WHERE p.citizen_id=c.id AND p.village_id=c.village_id AND t.code="DISABLED_PERSON" AND t.is_active=1 AND t.deleted_at IS NULL
                AND p.status="ACTIVE" AND p.deleted_at IS NULL AND p.benefit_start_date<=:policy_today
                AND (p.benefit_end_date IS NULL OR p.benefit_end_date>=:policy_end_check)) FOR UPDATE';

        $ownsTransaction = !$this->db->inTransaction();
        if ($ownsTransaction) $this->db->beginTransaction();
        try {
            $rows = $this->fetchAll($eligible, $this->withTenant(['citizen_id' => $citizenId, 'prior_end' => $priorEnd, 'card_today' => $day, 'policy_today' => $day, 'policy_end_check' => $day]));
            foreach ($rows as $row) {
                $preserveStart = (int) $row['has_health_insurance'] === 1
                    && (InsurancePolicy::isDisabilityGroup($row['health_insurance_group']) || trim((string) $row['health_insurance_group']) === '')
                    && !empty($row['health_insurance_start_date']);
                $start = $preserveStart
                    ? max($from, min($day, (string) $row['health_insurance_start_date']))
                    : $day;
                $period = $this->withTenant(['citizen' => (int) $row['id'], 'household' => $row['household_id'], 'year' => $year,
                    'start_date' => $start, 'end_date' => $to, 'note' => 'Kỳ theo dõi BHYT tự động theo hồ sơ người khuyết tật']);
                $this->execute('INSERT INTO citizen_health_insurance_records
                    (village_id,citizen_id,household_id,insurance_type,insurance_source,insurance_year,effective_from,effective_to,status,note)
                    SELECT :village_id,:citizen,:household,"DISABLED_PERSON","DISABILITY_ANNUAL",:year,:start_date,:end_date,"ACTIVE",:note
                    WHERE NOT EXISTS (SELECT 1 FROM citizen_health_insurance_records
                        WHERE village_id=:period_village AND citizen_id=:period_citizen AND insurance_year=:period_year
                        AND insurance_source="DISABILITY_ANNUAL" AND status="ACTIVE" AND deleted_at IS NULL)',
                    $period + ['period_village' => $period['village_id'], 'period_citizen' => (int) $row['id'], 'period_year' => $year]);
                $this->execute('UPDATE citizens SET has_health_insurance=1, health_insurance_group=:insurance_group,
                    health_insurance_number=COALESCE(:personal_identifier,health_insurance_number),
                    health_insurance_start_date=:start_date,
                    health_insurance_end_date=:end_date WHERE id=:id AND ' . $this->tenantWhere('citizens'),
                    $this->withTenant(['id' => (int) $row['id'], 'insurance_group' => InsurancePolicy::DISABILITY_GROUP,
                        'personal_identifier' => InsurancePolicy::personalIdentifier($row['identity_number']), 'start_date' => $start, 'end_date' => $to]));
            }
            if ($ownsTransaction) $this->db->commit();
            return count($rows);
        } catch (Throwable $error) {
            if ($ownsTransaction) $this->db->rollBack();
            throw $error;
        }
    }

    public function syncInsuranceNumbersFromCitizenIdentifiers(): void
    {
        $this->execute(
            'UPDATE citizens SET health_insurance_number=TRIM(identity_number)
             WHERE has_health_insurance=1 AND status<>"DELETED"
               AND LENGTH(TRIM(identity_number))=12 AND TRIM(identity_number) REGEXP \'^[0-9]{12}$\'
               AND COALESCE(health_insurance_number,\'\')<>TRIM(identity_number)
               AND ' . $this->tenantWhere('citizens'),
            $this->withTenant()
        );
    }

    public function recordHouseholdCard(int $citizenId, int $householdId, int $purchaseYear, string $householdType, bool $confirmed, int $userId): ?array
    {
        if (!$this->schemaAvailable()) {
            throw new \InvalidArgumentException('Hồ sơ BHYT chưa sẵn sàng để lưu kỳ thẻ.');
        }
        $year = $purchaseYear + 1;
        $from = $this->yearStart($year);
        $to = $this->yearEnd($year);
        $type = self::householdInsuranceType($householdType);
        $existing = $this->fetchOne(
            'SELECT * FROM citizen_health_insurance_records
             WHERE citizen_id=:citizen AND household_id=:household AND insurance_year=:year AND insurance_source=:source
               AND status=:status AND deleted_at IS NULL AND effective_from > :today
               AND ' . $this->tenantWhere('citizen_health_insurance_records') . ' LIMIT 1',
            $this->withTenant(['citizen' => $citizenId, 'household' => $householdId, 'year' => $year, 'source' => self::SOURCE_MEDIUM_PURCHASE, 'status' => self::ACTIVE, 'today' => $this->mediumPurchaseToday()])
        );
        if ($existing && (!$confirmed || $existing['insurance_type'] !== $type)) $this->endRecord($existing, $to, $userId, []);
        if (!$confirmed) return null;
        $this->ensureActiveRecord($citizenId, $householdId, $year, $type, self::SOURCE_MEDIUM_PURCHASE, $from, $to, $userId, []);
        return $this->householdCardDetails($type, $from, $to);
    }

    public function householdCardPeriods(int $citizenId): array
    {
        if (!$this->columnExists('citizen_health_insurance_records', 'insurance_source')) return [];
        $records = $this->fetchAll('SELECT insurance_type,effective_from,effective_to FROM citizen_health_insurance_records
            WHERE citizen_id=:citizen AND insurance_source=:source AND status=:status AND deleted_at IS NULL
            AND effective_to >= :today AND '
            . $this->tenantWhere('citizen_health_insurance_records') . ' ORDER BY effective_from',
            $this->withTenant(['citizen' => $citizenId, 'source' => self::SOURCE_MEDIUM_PURCHASE, 'status' => self::ACTIVE, 'today' => $this->mediumPurchaseToday()]));
        return array_map(fn(array $row) => $this->householdCardDetails($row['insurance_type'], $row['effective_from'], $row['effective_to']), $records);
    }

    private function mediumPurchaseToday(): string
    {
        return (new DateTimeImmutable('today', new \DateTimeZone('Asia/Ho_Chi_Minh')))->format('Y-m-d');
    }

    private static function householdInsuranceType(string $householdType): string
    {
        return match ($householdType) {
            'POOR' => self::TYPE_POOR_HOUSEHOLD,
            'NEAR_POOR' => self::TYPE_NEAR_POOR_HOUSEHOLD,
            'MEDIUM' => self::TYPE_MEDIUM_HOUSEHOLD,
            default => throw new \InvalidArgumentException('Diện hộ BHYT không hợp lệ.'),
        };
    }

    private function householdCardDetails(string $type, string $from, string $to): array
    {
        return ['health_insurance_group' => self::legacyGroupForType($type),
            'health_insurance_facility' => self::MEDIUM_PURCHASE_FACILITY, 'health_insurance_start_date' => $from, 'health_insurance_end_date' => $to];
    }

    private function householdHasMediumForYear(int $householdId, int $year): bool
    {
        $row = $this->fetchOne(
            'SELECT id FROM household_poverty_records
             WHERE household_id=:household_id AND poverty_type="MEDIUM" AND status="ACTIVE" AND deleted_at IS NULL
               AND effective_from <= :year_end AND (effective_to IS NULL OR effective_to >= :year_start)
               AND ' . $this->tenantWhere('household_poverty_records') . ' LIMIT 1',
            $this->withTenant(['household_id' => $householdId, 'year_start' => $this->yearStart($year), 'year_end' => $this->yearEnd($year)])
        );
        return (bool) $row;
    }

    private function schemaAvailable(): bool
    {
        if ($this->schemaAvailable !== null) return $this->schemaAvailable;
        $required = [
            'citizen_health_insurance_records' => ['village_id','citizen_id','household_id','insurance_type','insurance_source','insurance_year','effective_from','effective_to','status','legacy_snapshot_json','deleted_at'],
            'citizen_health_insurance_change_logs' => ['village_id','record_id','citizen_id','household_id','action','before_json','after_json','actor_user_id','ip_address','user_agent'],
        ];
        foreach ($required as $table => $columns) {
            foreach ($columns as $column) {
                if (!$this->columnExists($table, $column)) {
                    return $this->schemaAvailable = false;
                }
            }
        }
        return $this->schemaAvailable = true;
    }

    private function logMissingSchema(string $operation, int $id): void
    {
        error_log('[BHYT_CANONICAL_SCHEMA_MISSING] operation=' . $operation . ' id=' . $id);
    }

    private function hasPriorityRecord(int $citizenId, int $year): bool
    {
        $row = $this->fetchOne(
            'SELECT id FROM citizen_health_insurance_records
             WHERE citizen_id=:citizen_id AND insurance_year=:insurance_year AND status=:status AND deleted_at IS NULL
               AND insurance_type IN (:policy,:other)
               AND insurance_source IN (:policy_source,:manual)
               AND ' . $this->tenantWhere('citizen_health_insurance_records') . ' LIMIT 1',
            $this->withTenant([
                'citizen_id' => $citizenId,
                'insurance_year' => $year,
                'status' => self::ACTIVE,
                'policy' => self::TYPE_POLICY,
                'other' => self::TYPE_OTHER,
                'policy_source' => self::SOURCE_POLICY_RECORD,
                'manual' => self::SOURCE_MANUAL,
            ])
        );
        return (bool) $row;
    }

    private function endSupersededSystemRecords(int $citizenId, int $householdId, int $year, ?string $targetType, ?int $userId, array $requestMeta): int
    {
        $rows = $this->fetchAll(
            'SELECT * FROM citizen_health_insurance_records
             WHERE citizen_id=:citizen_id AND status=:status AND deleted_at IS NULL
               AND ((insurance_year=:insurance_year AND insurance_source IN (:age_source,:medium_source))
                 OR (insurance_year<:student_year AND insurance_type=:student_type AND insurance_source=:student_source))
               AND ' . $this->tenantWhere('citizen_health_insurance_records'),
            $this->withTenant([
                'citizen_id' => $citizenId,
                'insurance_year' => $year,
                'status' => self::ACTIVE,
                'age_source' => self::SOURCE_AGE_RULE,
                'medium_source' => self::SOURCE_HOUSEHOLD_MEDIUM,
                'student_year' => $year,
                'student_type' => self::TYPE_STUDENT,
                'student_source' => self::SOURCE_AGE_RULE,
            ])
        );
        $ended = 0;
        foreach ($rows as $row) {
            $recordYear = (int) $row['insurance_year'];
            if ($recordYear === $year && $row['insurance_source'] === self::SOURCE_HOUSEHOLD_MEDIUM
                && (int) $row['household_id'] === $householdId) {
                if ($row['effective_to'] === null) $this->setCoverageEnd($row, $this->yearEnd($year), $userId, $requestMeta);
                continue;
            }
            $keep = $recordYear === $year && $row['insurance_type'] === $targetType
                && (int) $row['household_id'] === $householdId
                && ($targetType !== self::TYPE_MEDIUM_HOUSEHOLD || $row['insurance_source'] === self::SOURCE_HOUSEHOLD_MEDIUM)
                && ($targetType === self::TYPE_MEDIUM_HOUSEHOLD || $row['insurance_source'] === self::SOURCE_AGE_RULE);
            if (!$keep) {
                $this->endRecord($row, $row['effective_to'] ?: $this->yearEnd($recordYear), $userId, $requestMeta);
                $ended++;
            }
        }
        return $ended;
    }

    private function ensureActiveRecord(int $citizenId, int $householdId, int $year, string $type, string $source, string $from, ?string $to, ?int $userId, array $requestMeta): bool
    {
        $householdCondition = $source === self::SOURCE_SCHOOL_CONFIRMED ? '' : ' AND household_id=:household_id';
        $existing = $this->fetchOne(
            'SELECT * FROM citizen_health_insurance_records
             WHERE citizen_id=:citizen_id AND insurance_year=:insurance_year' . $householdCondition . '
               AND insurance_type=:insurance_type AND insurance_source=:insurance_source
               AND status=:status AND deleted_at IS NULL AND ' . $this->tenantWhere('citizen_health_insurance_records') . ' LIMIT 1',
            $this->withTenant([
                'citizen_id' => $citizenId,
                'household_id' => $householdId,
                'insurance_year' => $year,
                'insurance_type' => $type,
                'insurance_source' => $source,
                'status' => self::ACTIVE,
            ])
        );
        if ($existing) {
            if ($source === self::SOURCE_SCHOOL_CONFIRMED && $to !== null
                && ($existing['effective_from'] !== $from || $existing['effective_to'] !== $to)) {
                $this->setCoverageEnd($existing, $to, $userId, $requestMeta, $from);
                return true;
            }
            if ($source === self::SOURCE_POLICY_RECORD && $to !== null && $existing['effective_to'] !== $to) {
                $this->setCoverageEnd($existing, $to, $userId, $requestMeta, $from);
                return true;
            }
            if ($type !== self::TYPE_STUDENT || $source !== self::SOURCE_AGE_RULE || $existing['effective_to'] !== null) return false;
            $this->setCoverageEnd($existing, $to, $userId, $requestMeta);
            return true;
        }

        $columns = ['citizen_id','household_id','insurance_type','insurance_source','insurance_year','effective_from','effective_to','status','legacy_snapshot_json','note','created_by','updated_by'];
        $params = [
            'citizen_id' => $citizenId,
            'household_id' => $householdId,
            'insurance_type' => $type,
            'insurance_source' => $source,
            'insurance_year' => $year,
            'effective_from' => $from,
            'effective_to' => $to,
            'status' => self::ACTIVE,
            'legacy_snapshot_json' => json_encode($this->legacyHealthInsuranceFields($citizenId), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'note' => match ($source) {
                self::SOURCE_HOUSEHOLD_MEDIUM => 'Auto from active medium household year',
                self::SOURCE_MEDIUM_PURCHASE => self::MEDIUM_PURCHASE_FACILITY,
                self::SOURCE_POLICY_RECORD => 'Confirmed by age-70 BHYT review',
                self::SOURCE_SCHOOL_CONFIRMED => 'Đã xác nhận BHYT do nhà trường cấp',
                default => 'Auto from age rule',
            },
            'created_by' => $userId,
            'updated_by' => $userId,
        ];
        $this->addTenantInsert('citizen_health_insurance_records', $columns, $params);
        $id = $this->insert('INSERT INTO citizen_health_insurance_records (' . implode(',', $columns) . ') VALUES (:' . implode(',:', $columns) . ')', $params);
        $after = $this->fetchOne('SELECT * FROM citizen_health_insurance_records WHERE id=:id AND ' . $this->tenantWhere('citizen_health_insurance_records'), $this->withTenant(['id' => $id]));
        $this->writeChangeLog('create', $after, null, $after, $userId, $requestMeta);
        return true;
    }

    private function setCoverageEnd(array $row, string $end, ?int $userId, array $requestMeta, ?string $start = null): void
    {
        $this->execute(
            'UPDATE citizen_health_insurance_records SET effective_from=COALESCE(:start,effective_from),
                effective_to=:end, updated_by=COALESCE(:user,updated_by)
             WHERE id=:id AND ' . $this->tenantWhere('citizen_health_insurance_records'),
            $this->withTenant(['id' => (int) $row['id'], 'start' => $start, 'end' => $end, 'user' => $userId])
        );
        $after = array_replace($row, ['effective_from' => $start ?? $row['effective_from'],
            'effective_to' => $end, 'updated_by' => $userId ?? $row['updated_by']]);
        $this->writeChangeLog('update', $after, $row, $after, $userId, $requestMeta);
    }

    private function endRecord(array $row, string $effectiveTo, ?int $userId, array $requestMeta): void
    {
        $before = $row;
        $this->execute(
            'UPDATE citizen_health_insurance_records
             SET status=:ended, effective_to=:effective_to, updated_by=COALESCE(:user,updated_by)
             WHERE id=:id AND status=:active AND ' . $this->tenantWhere('citizen_health_insurance_records'),
            $this->withTenant(['id' => (int) $row['id'], 'ended' => self::ENDED, 'active' => self::ACTIVE, 'effective_to' => $effectiveTo, 'user' => $userId])
        );
        $after = $this->fetchOne('SELECT * FROM citizen_health_insurance_records WHERE id=:id AND ' . $this->tenantWhere('citizen_health_insurance_records'), $this->withTenant(['id' => (int) $row['id']]));
        $this->writeChangeLog('end', $after, $before, $after, $userId, $requestMeta);
    }

    private function recalculateLegacyFields(int $citizenId, ?int $userId): void
    {
        $record = $this->effectiveRecordForCitizen($citizenId);
        $legacy = $this->legacyHealthInsuranceFields($citizenId);
        if ($this->legacyCurrentlyInsured($legacy) && InsurancePolicy::isDisabilityGroup($legacy['health_insurance_group'])) return;
        if (InsurancePolicy::isYoungChildGroup($legacy['health_insurance_group'] ?? null)
            && (!$record || $record['insurance_source'] === self::SOURCE_AGE_RULE)) return;
        $legacyEndDate = $legacy['health_insurance_end_date'] ?? null;
        $legacyGroup = mb_strtolower(trim((string) ($legacy['health_insurance_group'] ?? '')));
        $legacyStudent = InsurancePolicy::isStudentGroup($legacy['health_insurance_group'] ?? null);
        // Keep the last card visible as expired in the existing BHYT reports.
        if (!$record && $legacyStudent && $legacyEndDate !== null) return;
        if (!$record && $this->mustPreserveUnknownLegacy($citizenId, $legacy)) return;

        $hasInsurance = $record ? 1 : 0;
        $shouldWriteCompatibilityDetails = $record && !$this->legacyCurrentlyInsured($legacy);
        $shouldPreserveLegacyDetails = $record && $this->legacyCurrentlyInsured($legacy);
        $studentRecord = ($record['insurance_type'] ?? null) === self::TYPE_STUDENT && ($record['insurance_source'] ?? null) === self::SOURCE_AGE_RULE;
        $fillStudentEndDate = $studentRecord && ($legacyStudent || $legacyGroup === '')
            && ($legacyEndDate === null || ($legacyEndDate < $record['effective_from'] && str_ends_with($legacyEndDate, '-12-31')));
        $fillMediumEndDate = ($record['insurance_source'] ?? null) === self::SOURCE_HOUSEHOLD_MEDIUM
            && in_array($legacyGroup, ['hộ trung bình', 'ho trung binh', ''], true)
            && $legacyEndDate === null;
        $currentGroup = self::legacyGroupForType($record['insurance_type'] ?? null);
        $applyIssuedCard = ($record['insurance_source'] ?? null) === self::SOURCE_MEDIUM_PURCHASE
            && (!$this->legacyCurrentlyInsured($legacy) || $legacyGroup === '' || $legacy['health_insurance_group'] === $currentGroup
                || ($legacyEndDate !== null && $legacyEndDate < $record['effective_from']));
        $shouldWriteCompatibilityDetails = $shouldWriteCompatibilityDetails || $fillStudentEndDate || $fillMediumEndDate || $applyIssuedCard;
        $normalizeStudentGroup = $studentRecord && ($legacyStudent || $legacyGroup === '');
        $fillStudentStart = $normalizeStudentGroup && empty($legacy['health_insurance_start_date']);
        $this->execute(
            'UPDATE citizens
             SET has_health_insurance=:has_health_insurance,
                 health_insurance_group=CASE WHEN :has_health_insurance_for_group THEN COALESCE(:group_name, health_insurance_group) WHEN :preserve_group THEN health_insurance_group ELSE NULL END,
                 health_insurance_start_date=CASE WHEN :has_health_insurance_for_start THEN COALESCE(:start_date, health_insurance_start_date) WHEN :preserve_start THEN health_insurance_start_date ELSE NULL END,
                 health_insurance_end_date=:end_date,
                 health_insurance_facility=COALESCE(:facility,health_insurance_facility),
                 updated_by=COALESCE(:user,updated_by)
             WHERE id=:id AND ' . $this->tenantWhere('citizens'),
            $this->withTenant([
                'id' => $citizenId,
                'has_health_insurance' => $hasInsurance,
                'has_health_insurance_for_group' => $shouldWriteCompatibilityDetails || $normalizeStudentGroup ? 1 : 0,
                'has_health_insurance_for_start' => $shouldWriteCompatibilityDetails || $fillStudentStart ? 1 : 0,
                'preserve_group' => $shouldPreserveLegacyDetails ? 1 : 0,
                'preserve_start' => $shouldPreserveLegacyDetails ? 1 : 0,
                'group_name' => $currentGroup,
                'start_date' => $record['effective_from'] ?? null,
                'end_date' => $shouldWriteCompatibilityDetails ? ($record['effective_to'] ?? null) : ($record ? $legacy['health_insurance_end_date'] : null),
                'facility' => $applyIssuedCard ? self::MEDIUM_PURCHASE_FACILITY : null,
                'user' => $userId,
            ])
        );
    }

    private function legacyHealthInsuranceFields(int $citizenId): array
    {
        $row = $this->fetchOne(
            'SELECT has_health_insurance, health_insurance_number, health_insurance_group,
                    health_insurance_start_date, health_insurance_end_date, health_insurance_facility
             FROM citizens WHERE id=:id AND ' . $this->tenantWhere('citizens'),
            $this->withTenant(['id' => $citizenId])
        ) ?: [];
        return [
            'has_health_insurance' => (int) ($row['has_health_insurance'] ?? 0),
            'health_insurance_number' => $row['health_insurance_number'] ?? null,
            'health_insurance_group' => $row['health_insurance_group'] ?? null,
            'health_insurance_start_date' => $row['health_insurance_start_date'] ?? null,
            'health_insurance_end_date' => $row['health_insurance_end_date'] ?? null,
            'health_insurance_facility' => $row['health_insurance_facility'] ?? null,
        ];
    }

    private function legacyCurrentlyInsured(array $legacy): bool
    {
        return (int) ($legacy['has_health_insurance'] ?? 0) === 1;
    }

    private function hasLegacyPriorityInsurance(array $legacy): bool
    {
        if (!$this->legacyCurrentlyInsured($legacy)) return false;
        if (InsurancePolicy::isStudentGroup($legacy['health_insurance_group'] ?? null)) return false;
        $group = mb_strtolower(trim((string) ($legacy['health_insurance_group'] ?? '')));
        if ($group === '') return false;
        foreach (['hộ trung bình', 'ho trung binh', 'hộ gia đình', 'ho gia dinh', 'học sinh', 'hoc sinh'] as $nonPriority) {
            if ($group === $nonPriority) return false;
        }
        return true;
    }

    private function mustPreserveUnknownLegacy(int $citizenId, array $legacy): bool
    {
        if (!$this->legacyCurrentlyInsured($legacy)) return false;
        $rows = $this->fetchAll(
            'SELECT legacy_snapshot_json FROM citizen_health_insurance_records
             WHERE citizen_id=:citizen_id AND deleted_at IS NULL AND insurance_source<>"DISABILITY_ANNUAL"
               AND ' . $this->tenantWhere('citizen_health_insurance_records') . '
             ORDER BY id ASC',
            $this->withTenant(['citizen_id' => $citizenId])
        );
        if (!$rows) return true;
        foreach ($rows as $row) {
            $snapshot = json_decode((string) ($row['legacy_snapshot_json'] ?? ''), true);
            if (!is_array($snapshot)) return true;
            if ((int) ($snapshot['has_health_insurance'] ?? 0) === 1) return true;
        }
        return false;
    }

    private function effectiveRecordForCitizen(int $citizenId): ?array
    {
        return $this->fetchOne(
            'SELECT * FROM citizen_health_insurance_records
             WHERE citizen_id=:citizen_id AND status=:status AND deleted_at IS NULL AND insurance_source<>"DISABILITY_ANNUAL"
               AND effective_from <= CURDATE() AND (effective_to IS NULL OR effective_to >= CURDATE())
               AND (insurance_source <> "HOUSEHOLD_MEDIUM" OR insurance_year = YEAR(CURDATE()))
               AND (insurance_type <> "STUDENT" OR insurance_source <> "AGE_RULE" OR insurance_year = YEAR(CURDATE()))
               AND ' . $this->tenantWhere('citizen_health_insurance_records') . '
             ORDER BY CASE
                WHEN insurance_type IN ("POLICY","OTHER") AND insurance_source IN ("POLICY_RECORD","MANUAL") THEN 1
                WHEN insurance_type="POLICY" THEN 2
                WHEN insurance_type="STUDENT" THEN 3
                WHEN insurance_source="HOUSEHOLD_MEDIUM_PURCHASE" THEN 4
                WHEN insurance_type="MEDIUM_HOUSEHOLD" THEN 5
                ELSE 6 END, id DESC LIMIT 1',
            $this->withTenant(['citizen_id' => $citizenId, 'status' => self::ACTIVE])
        );
    }

    private function writeChangeLog(string $action, ?array $record, ?array $before, ?array $after, ?int $userId, array $requestMeta): void
    {
        $columns = ['record_id','citizen_id','household_id','action','before_json','after_json','actor_user_id','ip_address','user_agent'];
        $params = [
            'record_id' => $record['id'] ?? $before['id'] ?? $after['id'] ?? null,
            'citizen_id' => $record['citizen_id'] ?? $before['citizen_id'] ?? $after['citizen_id'] ?? null,
            'household_id' => $record['household_id'] ?? $before['household_id'] ?? $after['household_id'] ?? null,
            'action' => $action,
            'before_json' => $before ? json_encode($before, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null,
            'after_json' => $after ? json_encode($after, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null,
            'actor_user_id' => $userId,
            'ip_address' => $this->nullable($requestMeta['ip'] ?? null),
            'user_agent' => $this->nullable(mb_substr((string) ($requestMeta['user_agent'] ?? ''), 0, 255)),
        ];
        $this->addTenantInsert('citizen_health_insurance_change_logs', $columns, $params);
        $this->insert('INSERT INTO citizen_health_insurance_change_logs (' . implode(',', $columns) . ') VALUES (:' . implode(',:', $columns) . ')', $params);
    }

    private function yearStart(int $year): string
    {
        if ($year < 1900 || $year > 2200) throw new RuntimeException('Invalid insurance year');
        return $year . '-01-01';
    }

    private function yearEnd(int $year): string
    {
        if ($year < 1900 || $year > 2200) throw new RuntimeException('Invalid insurance year');
        return $year . '-12-31';
    }

    private function nullable(mixed $value): ?string
    {
        $text = trim((string) ($value ?? ''));
        return $text === '' ? null : $text;
    }

    private function dateString(DateTimeInterface $date): string
    {
        return DateTimeImmutable::createFromInterface($date)->format('Y-m-d');
    }
}
