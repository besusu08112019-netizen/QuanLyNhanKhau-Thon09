<?php

namespace App\Controllers;

use App\Core\BaseController;
use App\Core\Database;
use App\Models\Household;
use App\Models\ProfileSummary;
use App\Services\PopulationMovementService;

final class HouseholdController extends BaseController
{
    private Household $households;
    private ProfileSummary $summary;
    private PopulationMovementService $movementService;

    public function __construct($request)
    {
        parent::__construct($request);
        $this->households = new Household();
        $this->summary = new ProfileSummary();
        $this->movementService = new PopulationMovementService();
    }

    public function index(): void
    {
        $this->requirePermission('household', 'read');
        $category = trim((string) $this->query('householdCategory', $this->query('household_category', $this->query('household_type', $this->query('householdType', $this->query('category', ''))))));
        if ($category === '') $category = trim((string) $this->query('category', ''));
        $this->ok($this->households->paginate([
            'page' => $this->query('page', 1),
            'pageSize' => $this->query('pageSize', 20),
            'search' => $this->query('search', $this->query('q', '')),
            'status' => $this->query('status', ''),
            'residenceStatus' => $this->query('residenceStatus', $this->query('residence_status', $this->query('householdResidenceStatus', ''))),
            'includeHistorical' => $this->query('includeHistorical', $this->query('include_historical', '')),
            'includeCategoryCounts' => $this->query('includeCategoryCounts', ''),
            'household_type' => $category,
            'householdCategory' => $category,
            'category' => $category,
        ]));
    }

    public function search(): void
    {
        $this->requirePermission('household', 'read');
        $limit = (int) $this->query('limit', 10);
        $this->ok([
            'items' => $this->households->searchForSelector(
                (string) $this->query('q', $this->query('search', '')),
                $limit,
                (string) $this->query('module', '')
            ),
        ]);
    }

    public function show(string $id): void
    {
        $this->requirePermission('household', 'read');
        $row = $this->households->find((int) $id);
        if ($row) $row['related_summary'] = $this->summary->household((int) $id);
        $row ? $this->ok($row) : $this->fail('Không tìm thấy hộ dân', 404);
    }

    public function store(): void
    {
        $user = $this->requirePermission('household', 'create');
        $input = $this->input();
        $this->requireInputFields((array) $input, ['householdCode' => 'Mã hộ', 'headCitizenName' => 'Tên chủ hộ', 'address' => 'Địa chỉ']);
        $row = $this->households->create($input, (int) $user['id']);
        $this->movementService->afterHouseholdCreated($row, $input, (int) $user['id']);
        $row = $this->households->find((int) $row['id']) ?: $row;
        $this->audit($user, 'household', 'create', 'Tạo hộ dân', $row['id'], ['before' => null, 'after' => $row]);
        $this->ok($row);
    }

    public function update(string $id): void
    {
        $user = $this->requirePermission('household', 'update');
        $before = $this->households->find((int) $id);
        if (!$before) $this->fail('Không tìm thấy hộ dân', 404);
        $input = $this->input();
        if (array_keys($input) === ['phone']) {
            $phone = $input['phone'];
            if ($phone !== null && !is_string($phone)) $this->fail('Số điện thoại không hợp lệ.', 422);
            $phone = preg_replace('/[\s().-]+/', '', trim((string) $phone));
            if (str_starts_with($phone, '+84')) $phone = '0' . substr($phone, 3);
            if ($phone !== '' && (!preg_match('/^0[0-9]{9,10}$/D', $phone) || trim($phone, '0') === '')) {
                $this->fail('Nhập số điện thoại từ 10 đến 11 chữ số, bắt đầu bằng 0 hoặc +84.', 422);
            }
            $phone = $phone === '' ? null : $phone;
            $this->households->updateContactPhone((int) $id, $phone, (int) $user['id']);
            $this->audit($user, 'household', 'update', 'Cập nhật số điện thoại chủ hộ', $id, [
                'before' => ['phone' => $before['phone'] ?? null], 'after' => ['phone' => $phone],
            ]);
            $this->ok(['id' => (int) $id, 'phone' => $phone]);
            return;
        }
        $row = $this->households->update((int) $id, $input, (int) $user['id']);
        $this->movementService->afterHouseholdUpdated($before, $row, $input, (int) $user['id']);
        $row = $this->households->find((int) $id) ?: $row;
        $this->audit($user, 'household', 'update', 'Cập nhật hộ dân và ghi biến động dân cư', $id, ['before' => $before, 'after' => $row]);
        $this->ok($row);
    }

    public function destroy(string $id): void
    {
        $user = $this->requirePermission('household', 'delete');
        $before = $this->households->find((int) $id);
        if (!$before) $this->fail('Không tìm thấy hộ dân', 404);

        $db = Database::pdo();
        $db->beginTransaction();
        try {
            $this->households->softDelete((int) $id, (int) $user['id']);
            $after = $this->households->find((int) $id) ?: $before;
            $movementAfter = $after;
            $movementAfter['status'] = 'ENDED';
            $this->movementService->afterHouseholdUpdated($before, $movementAfter, $this->input() + ['reason' => 'Kết thúc hộ'], (int) $user['id']);
            $db->commit();
        } catch (\Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }
        $this->audit($user, 'household', 'delete', 'Kết thúc hộ dân', $id, ['before' => $before, 'after' => $after ?? null]);
        $this->ok(['id' => (int) $id]);
    }

    public function bulkDelete(): void
    {
        $user = $this->requirePermission('household', 'delete');
        $ids = array_values(array_unique(array_filter(array_map('intval', (array) $this->input('ids', [])), fn($id) => $id > 0)));
        if (!$ids) $this->fail('Chưa chọn hộ gia đình cần kết thúc', 400);

        $db = Database::pdo();
        $deleted = 0;
        $db->beginTransaction();
        try {
            foreach ($ids as $id) {
                $before = $this->households->find($id);
                if (!$before) throw new \RuntimeException('Không tìm thấy hộ dân ID ' . $id);
                $this->households->softDelete($id, (int) $user['id']);
                $after = $this->households->find($id) ?: $before;
                $movementAfter = $after;
                $movementAfter['status'] = 'ENDED';
                $this->movementService->afterHouseholdUpdated($before, $movementAfter, ['reason' => 'Kết thúc hộ hàng loạt'], (int) $user['id']);
                $deleted++;
            }
            $db->commit();
        } catch (\Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }

        $this->audit($user, 'household', 'delete', 'Kết thúc hàng loạt hộ gia đình', null, ['ids' => $ids, 'deleted' => $deleted, 'before' => 'bulk_households']);
        $this->ok(['success' => $deleted, 'errors' => []]);
    }
}
