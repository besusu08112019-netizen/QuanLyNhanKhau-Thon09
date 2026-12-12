<?php

namespace App\Controllers;

use App\Core\BaseController;
use App\Core\Database;
use App\Models\PartyMember;

final class PartyMemberController extends BaseController
{
    private PartyMember $members;

    public function __construct($request)
    {
        parent::__construct($request);
        $this->members = new PartyMember();
    }

    public function index(): void
    {
        $this->requirePermission('party_members', 'read');
        $this->ok($this->members->paginate($this->filters()));
    }

    public function catalogs(): void
    {
        $this->requirePermission('party_members', 'read');
        $this->ok($this->members->catalogs());
    }

    public function citizenSearch(): void
    {
        $this->requirePermission('party_members', 'read');
        $this->requirePermission('citizen', 'read');
        $this->ok(['items' => $this->members->searchCitizens((string) $this->query('q', $this->query('search', '')))]);
    }

    public function show(string $id): void
    {
        $this->requirePermission('party_members', 'read');
        $row = $this->members->find((int) $id);
        if (!$row) $this->fail('Không tìm thấy hồ sơ Đảng viên', 404);
        $this->ok($row);
    }

    public function store(): void
    {
        $user = $this->requirePermission('party_members', 'create');
        $input = (array) $this->input();
        try {
            $row = $this->members->upsert($input, (int) $user['id']);
        } catch (\InvalidArgumentException $e) {
            $this->fail($e->getMessage(), 422);
        }
        $this->audit($user, 'party_members', 'create', 'Thêm hồ sơ Đảng viên', $row['id'] ?? null, ['before' => null, 'after' => $row]);
        $this->auditStatusChange($user, $row['id'] ?? null, null, $row);
        $this->ok($row);
    }

    public function update(string $id): void
    {
        $user = $this->requirePermission('party_members', 'update');
        $before = $this->members->find((int) $id);
        if (!$before) $this->fail('Không tìm thấy hồ sơ Đảng viên', 404);
        try {
            $row = $this->members->upsert((array) $this->input(), (int) $user['id'], (int) $id);
        } catch (\InvalidArgumentException $e) {
            $this->fail($e->getMessage(), 422);
        }
        $this->audit($user, 'party_members', 'update', 'Cập nhật hồ sơ Đảng viên', $id, ['before' => $before, 'after' => $row]);
        $this->auditStatusChange($user, $id, $before, $row);
        $this->ok($row);
    }

    public function badgeHistory(string $id): void
    {
        $this->requirePermission('party_members', 'read');
        $history = $this->members->badgeHistory((int) $id);
        if (!$history) $this->fail('Không tìm thấy hồ sơ Đảng viên.', 404);
        $this->ok($history);
    }

    public function saveBadgeReceipt(string $id): void
    {
        $user = $this->requirePermission('party_members', 'update');
        $years = $this->input('medal_years');
        $received = $this->input('received');
        $date = $this->input('award_date');
        if (!is_int($years) || !is_bool($received) || ($received && (
            !is_string($date) || !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $date, $parts)
            || !checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]) || $date > date('Y-m-d')
        ))) {
            $this->fail('Vui lòng chọn ngày đã nhận Huy hiệu hợp lệ.', 422);
        }
        $db = Database::pdo();
        $db->beginTransaction();
        try {
            $result = $this->members->saveBadgeReceipt((int) $id, $years, $received ? $date : null, (int) $user['id']);
            $this->audit($user, 'party_members', 'badge_receipt', 'Cập nhật tình trạng nhận Huy hiệu', $id, [
                'medal_years' => $years,
                'before' => $result['before'],
                'award_date' => $result['award_date'],
            ]);
            $db->commit();
        } catch (\Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            if ($e instanceof \InvalidArgumentException) $this->fail($e->getMessage(), 422);
            throw $e;
        }
        $this->ok(['id' => (int) $id, 'medal_years' => $years, 'award_date' => $result['award_date']]);
    }

    public function destroy(string $id): void
    {
        $user = $this->requirePermission('party_members', 'delete');
        $before = $this->members->find((int) $id);
        if (!$before) $this->fail('Không tìm thấy hồ sơ Đảng viên', 404);
        $this->members->softDelete((int) $id, (int) $user['id']);
        $after = $this->members->find((int) $id);
        $this->auditStatusChange($user, $id, $before, $after ?: ['party_status' => 'LEFT_PARTY']);
        $this->ok(['id' => (int) $id]);
    }

    public function restore(string $id): void
    {
        $user = $this->requirePermission('party_members', 'restore');
        $before = $this->members->find((int) $id, true);
        $row = $this->members->restore((int) $id, (int) $user['id']);
        $this->audit($user, 'party_members', 'restore', 'Khôi phục hồ sơ Đảng viên', $id, ['before' => $before, 'after' => $row]);
        $this->auditStatusChange($user, $id, $before, $row);
        $this->ok($row);
    }

    public function dashboard(): void
    {
        $this->requirePermission('party_members', 'read');
        $filters = $this->filters();
        $this->ok(['metrics' => $this->members->dashboard($filters), 'charts' => $this->members->charts($filters), 'generatedAt' => date('c')]);
    }

    private function filters(): array
    {
        return [
            'page' => $this->query('page', 1),
            'pageSize' => $this->query('pageSize', 20),
            'search' => $this->query('search', $this->query('q', '')),
            'branch_name' => $this->query('branch_name', $this->query('branch', '')),
            'member_type' => $this->query('member_type', $this->query('memberType', '')),
            'party_status' => $this->query('party_status', $this->query('partyStatus', '')),
            'activity_status' => $this->query('activity_status', $this->query('activityStatus', $this->query('status', ''))),
            'party_position' => $this->query('party_position', $this->query('position', '')),
            'gender' => $this->query('gender', ''),
            'age_from' => $this->query('age_from', $this->query('ageFrom', '')),
            'age_to' => $this->query('age_to', $this->query('ageTo', '')),
            'badge_due' => $this->query('badge_due', ''),
            'sort' => $this->query('sort', 'full_name'),
            'direction' => $this->query('direction', 'ASC'),
        ];
    }

    private function auditStatusChange(array $user, mixed $entityId, ?array $before, ?array $after): void
    {
        $oldStatus = $before['party_status'] ?? $before['activity_status'] ?? null;
        $newStatus = $after['party_status'] ?? $after['activity_status'] ?? null;
        if ($oldStatus === $newStatus) return;
        $this->audit($user, 'party_members', 'status_change', 'Thay đổi trạng thái Đảng viên', $entityId, [
            'old_status' => $oldStatus,
            'new_status' => $newStatus,
            'changed_by' => $user['id'] ?? null,
            'changed_at' => date('c'),
            'reason' => $after['status_reason'] ?? null,
            'decision_number' => $after['decision_number'] ?? null,
            'decision_date' => $after['decision_date'] ?? null,
            'transfer_to' => $after['transfer_to'] ?? null,
        ]);
    }
}
