<?php

namespace App\Models;

use App\Core\BaseModel;

final class TemporaryResidenceHousehold extends BaseModel
{
    public function searchHouseholds(string $search = ''): array
    {
        $where = ['h.status <> "DELETED"', $this->tenantWhere('h', 'households')];
        $params = $this->withTenant();
        if (trim($search) !== '') {
            $where[] = '(h.household_code LIKE :q_code OR h.head_citizen_name LIKE :q_head OR h.address LIKE :q_address)';
            $q = '%' . trim($search) . '%';
            $params += ['q_code' => $q, 'q_head' => $q, 'q_address' => $q];
        }
        return $this->fetchAll('SELECT h.id, h.household_code, h.head_citizen_id, h.head_citizen_name, h.address FROM households h WHERE ' . implode(' AND ', $where) . ' ORDER BY h.household_code LIMIT 100', $params);
    }

    public function household(int $householdId): ?array
    {
        $household = $this->fetchOne('SELECT h.id, h.household_code, h.head_citizen_id, h.head_citizen_name, h.address FROM households h WHERE h.id=:id AND h.status <> "DELETED" AND ' . $this->tenantWhere('h', 'households'), $this->withTenant(['id' => $householdId]));
        if (!$household) return null;
        $household['members'] = $this->members($householdId, false);
        return $household;
    }

    public function grouped(array $filters = []): array
    {
        [$page, $pageSize, $offset] = $this->page((int) ($filters['page'] ?? 1), (int) ($filters['pageSize'] ?? 20));
        $where = ['c.residency_status="TEMPORARY"', 'c.status <> "DELETED"', $this->tenantWhere('c', 'citizens'), $this->tenantWhere('h', 'households')];
        $params = $this->withTenant();
        if (trim((string) ($filters['q'] ?? '')) !== '') {
            $q = '%' . trim((string) $filters['q']) . '%';
            $where[] = '(h.household_code LIKE :q_code OR h.head_citizen_name LIKE :q_head OR c.full_name LIKE :q_member)';
            $params += ['q_code' => $q, 'q_head' => $q, 'q_member' => $q];
        }
        $sqlWhere = 'WHERE ' . implode(' AND ', $where);
        $total = (int) (($this->fetchOne('SELECT COUNT(DISTINCT c.household_id) total FROM citizens c INNER JOIN households h ON h.id=c.household_id ' . $sqlWhere, $params)['total'] ?? 0));
        $households = $this->fetchAll('SELECT c.household_id, h.household_code, h.head_citizen_name, COUNT(*) temporary_member_count FROM citizens c INNER JOIN households h ON h.id=c.household_id ' . $sqlWhere . ' GROUP BY c.household_id,h.household_code,h.head_citizen_name ORDER BY h.household_code LIMIT ' . $pageSize . ' OFFSET ' . $offset, $params);
        if (!$households) return $this->paginated([], $page, $pageSize, $total);
        $ids = array_map('intval', array_column($households, 'household_id'));
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $memberParams = array_merge($ids, [$this->tenantId()]);
        $members = $this->fetchAll('SELECT c.id,c.household_id,c.full_name,c.date_of_birth,c.relationship,c.residency_status,c.temporary_residence_start_date,c.temporary_residence_end_date,' . $this->statusSql('c') . ' temporary_residence_status FROM citizens c WHERE c.household_id IN (' . $placeholders . ') AND c.residency_status="TEMPORARY" AND c.status <> "DELETED" AND c.village_id=? ORDER BY c.household_id,CASE WHEN c.relationship="Chủ hộ" THEN 0 ELSE 1 END,c.full_name', $memberParams);
        $byHousehold = [];
        foreach ($members as $member) $byHousehold[(int) $member['household_id']][] = $member;
        foreach ($households as &$household) {
            $rows = $byHousehold[(int) $household['household_id']] ?? [];
            $ranges = array_values(array_unique(array_map(fn($row) => ($row['temporary_residence_start_date'] ?? '') . '|' . ($row['temporary_residence_end_date'] ?? ''), $rows)));
            $household['members'] = $rows;
            $household['temporary_member_count'] = count($rows);
            $household['has_mixed_dates'] = count($ranges) > 1;
            $household['common_start_date'] = count($ranges) === 1 ? ($rows[0]['temporary_residence_start_date'] ?? null) : null;
            $household['common_end_date'] = count($ranges) === 1 ? ($rows[0]['temporary_residence_end_date'] ?? null) : null;
            $household['status'] = $this->groupStatus($rows);
        }
        unset($household);
        return $this->paginated($households, $page, $pageSize, $total);
    }

    public function register(int $householdId, array $citizenIds, ?string $startDate, ?string $endDate, array $expected, array $overwriteIds, int $userId): array
    {
        $this->validateDates($startDate, $endDate);
        return $this->batch($householdId, $citizenIds, function (array $rows) use ($startDate, $endDate, $expected, $overwriteIds, $userId): array {
            $expectedById = $this->expectedById($expected);
            $overwrite = array_flip($overwriteIds);
            $conflicts = [];
            foreach ($rows as $row) {
                $id = (int) $row['id'];
                if ($row['residency_status'] === 'TEMPORARY') {
                    if (!isset($overwrite[$id]) || !isset($expectedById[$id])) {
                        $conflicts[] = ['citizen_id' => $id, 'reason' => 'OVERWRITE_CONFIRMATION_REQUIRED', 'current' => $this->snapshot($row)];
                        continue;
                    }
                    $want = $expectedById[$id];
                    if (!$this->same($row['residency_status'], $want['expected_residency_status'] ?? null) || !$this->same($row['temporary_residence_start_date'], $want['expected_start_date'] ?? null) || !$this->same($row['temporary_residence_end_date'], $want['expected_end_date'] ?? null)) {
                        $conflicts[] = ['citizen_id' => $id, 'reason' => 'CONCURRENT_CHANGE', 'current' => $this->snapshot($row), 'expected' => $want];
                    }
                }
            }
            if ($conflicts) throw new TemporaryResidenceConflictException($conflicts);
            $changes = [];
            foreach ($rows as $row) {
                $affected = $this->execute('UPDATE citizens SET residency_status="TEMPORARY",temporary_residence_start_date=:start_date,temporary_residence_end_date=:end_date,updated_by=:user,updated_at=NOW() WHERE id=:id AND household_id=:household_id AND ' . $this->tenantWhere('citizens'), $this->withTenant(['start_date' => $startDate, 'end_date' => $endDate, 'user' => $userId, 'id' => (int) $row['id'], 'household_id' => (int) $row['household_id']]));
                if ($affected > 1) throw new \RuntimeException('BATCH_AFFECTED_ROW_MISMATCH');
                $this->assertStored((int) $row['id'], 'TEMPORARY', $startDate, $endDate);
                $changes[] = ['citizen_id' => (int) $row['id'], 'before' => $this->snapshot($row), 'after' => ['residency_status' => 'TEMPORARY', 'temporary_residence_start_date' => $startDate, 'temporary_residence_end_date' => $endDate]];
            }
            return $changes;
        });
    }

    public function extend(int $householdId, array $citizenIds, string $endDate, array $expected, array $assignNullEndIds, int $userId): array
    {
        $this->validateDate($endDate, 'Ngày hết hạn mới không hợp lệ');
        return $this->batch($householdId, $citizenIds, function (array $rows) use ($endDate, $expected, $assignNullEndIds, $userId): array {
            $expectedById = $this->expectedById($expected);
            $assignNull = array_flip($assignNullEndIds);
            $conflicts = [];
            foreach ($rows as $row) {
                $id = (int) $row['id'];
                if ($row['residency_status'] !== 'TEMPORARY') throw new \RuntimeException('CITIZEN_NOT_TEMPORARY:' . $id);
                if (!isset($expectedById[$id]) || !$this->same($row['temporary_residence_end_date'], $expectedById[$id]['expected_end_date'] ?? null)) {
                    $conflicts[] = ['citizen_id' => $id, 'reason' => 'CONCURRENT_CHANGE', 'current' => $this->snapshot($row), 'expected' => $expectedById[$id] ?? null];
                    continue;
                }
                if ($row['temporary_residence_end_date'] === null && !isset($assignNull[$id])) {
                    $conflicts[] = ['citizen_id' => $id, 'reason' => 'NULL_END_CONFIRMATION_REQUIRED', 'current' => $this->snapshot($row)];
                }
                if ($row['temporary_residence_start_date'] !== null && $endDate < $row['temporary_residence_start_date']) throw new \RuntimeException('NEW_END_BEFORE_START:' . $id);
                if ($row['temporary_residence_end_date'] !== null && $endDate < $row['temporary_residence_end_date']) throw new \RuntimeException('EXTENSION_CANNOT_SHORTEN:' . $id);
            }
            if ($conflicts) throw new TemporaryResidenceConflictException($conflicts);
            $changes = [];
            foreach ($rows as $row) {
                $affected = $this->execute('UPDATE citizens SET temporary_residence_end_date=:end_date,updated_by=:user,updated_at=NOW() WHERE id=:id AND household_id=:household_id AND residency_status="TEMPORARY" AND ' . $this->tenantWhere('citizens'), $this->withTenant(['end_date' => $endDate, 'user' => $userId, 'id' => (int) $row['id'], 'household_id' => (int) $row['household_id']]));
                if ($affected > 1) throw new \RuntimeException('BATCH_AFFECTED_ROW_MISMATCH');
                $this->assertStored((int) $row['id'], 'TEMPORARY', $row['temporary_residence_start_date'], $endDate);
                $after = $this->snapshot($row); $after['temporary_residence_end_date'] = $endDate;
                $changes[] = ['citizen_id' => (int) $row['id'], 'before' => $this->snapshot($row), 'after' => $after];
            }
            return $changes;
        });
    }

    private function batch(int $householdId, array $citizenIds, callable $operation): array
    {
        $ids = array_map('intval', $citizenIds);
        if (!$ids || in_array(0, $ids, true)) throw new \RuntimeException('CITIZEN_IDS_REQUIRED');
        if (count($ids) !== count(array_unique($ids))) throw new \RuntimeException('DUPLICATE_CITIZEN_IDS');
        if (!$this->household($householdId)) throw new \RuntimeException('HOUSEHOLD_NOT_FOUND');
        $this->db->beginTransaction();
        try {
            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            $params = array_merge($ids, [$householdId, $this->tenantId()]);
            $rows = $this->fetchAll('SELECT id,household_id,residency_status,temporary_residence_start_date,temporary_residence_end_date FROM citizens WHERE id IN (' . $placeholders . ') AND household_id=? AND village_id=? AND status <> "DELETED" AND COALESCE(life_status,"ALIVE") <> "DECEASED" AND COALESCE(presence_status,"AT_HOME") <> "MOVED_OUT" FOR UPDATE', $params);
            if (count($rows) !== count($ids)) throw new \RuntimeException('CITIZEN_HOUSEHOLD_OR_TENANT_MISMATCH');
            $changes = $operation($rows);
            $this->db->commit();
            return $changes;
        } catch (\Throwable $error) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $error;
        }
    }

    private function members(int $householdId, bool $temporaryOnly): array
    {
        $where = ['c.household_id=:household_id', 'c.status <> "DELETED"', 'COALESCE(c.life_status,"ALIVE") <> "DECEASED"', 'COALESCE(c.presence_status,"AT_HOME") <> "MOVED_OUT"', $this->tenantWhere('c', 'citizens')];
        if ($temporaryOnly) $where[] = 'c.residency_status="TEMPORARY"';
        return $this->fetchAll('SELECT c.id,c.citizen_code,c.household_id,c.full_name,c.date_of_birth,c.relationship,c.residency_status,c.presence_status,c.temporary_residence_start_date,c.temporary_residence_end_date,' . $this->statusSql('c') . ' temporary_residence_status FROM citizens c WHERE ' . implode(' AND ', $where) . ' ORDER BY CASE WHEN c.relationship="Chủ hộ" THEN 0 ELSE 1 END,c.full_name', $this->withTenant(['household_id' => $householdId]));
    }

    private function expectedById(array $rows): array { $out = []; foreach ($rows as $row) { $id = (int) ($row['citizen_id'] ?? 0); if ($id > 0) $out[$id] = $row; } return $out; }
    private function assertStored(int $id, string $residencyStatus, ?string $startDate, ?string $endDate): void
    {
        $stored = $this->fetchOne('SELECT residency_status,temporary_residence_start_date,temporary_residence_end_date FROM citizens WHERE id=:id AND ' . $this->tenantWhere('citizens'), $this->withTenant(['id' => $id]));
        if (!$stored || !$this->same($stored['residency_status'] ?? null, $residencyStatus) || !$this->same($stored['temporary_residence_start_date'] ?? null, $startDate) || !$this->same($stored['temporary_residence_end_date'] ?? null, $endDate)) {
            throw new \RuntimeException('BATCH_STORED_VALUE_MISMATCH:' . $id);
        }
    }
    private function snapshot(array $row): array { return ['residency_status' => $row['residency_status'] ?? null, 'temporary_residence_start_date' => $row['temporary_residence_start_date'] ?? null, 'temporary_residence_end_date' => $row['temporary_residence_end_date'] ?? null]; }
    private function same(mixed $a, mixed $b): bool { return ($a === null ? null : (string) $a) === ($b === null || $b === '' ? null : (string) $b); }
    private function validateDates(?string $start, ?string $end): void { if ($start !== null) $this->validateDate($start, 'Ngày bắt đầu không hợp lệ'); if ($end !== null) $this->validateDate($end, 'Ngày hết hạn không hợp lệ'); if ($start !== null && $end !== null && $end < $start) throw new \RuntimeException('END_BEFORE_START'); }
    private function validateDate(string $date, string $message): void { $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $date); if (!$parsed || $parsed->format('Y-m-d') !== $date) throw new \RuntimeException($message); }
    private function statusSql(string $alias): string { return 'CASE WHEN ' . $alias . '.temporary_residence_end_date IS NULL THEN "ACTIVE" WHEN ' . $alias . '.temporary_residence_end_date < CURDATE() THEN "EXPIRED" ELSE "ACTIVE" END'; }
    private function groupStatus(array $rows): string { foreach ($rows as $row) if (($row['temporary_residence_status'] ?? '') === 'ACTIVE') return 'ACTIVE'; return 'EXPIRED'; }
}
