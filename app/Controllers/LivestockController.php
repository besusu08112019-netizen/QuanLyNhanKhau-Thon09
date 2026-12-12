<?php

namespace App\Controllers;

use App\Core\BaseController;
use App\Models\Livestock;

final class LivestockController extends BaseController
{
    private Livestock $livestock;

    public function __construct($request)
    {
        parent::__construct($request);
        $this->livestock = new Livestock();
    }

    public function index(): void
    {
        $this->requirePermission('livestock', 'read');
        $this->ok($this->livestock->paginate($this->filters() + [
            'page' => $this->query('page', 1),
            'pageSize' => $this->query('pageSize', 20),
            'sort' => $this->query('sort', 'household_code'),
            'direction' => $this->query('direction', 'ASC'),
        ]));
    }

    public function catalogs(): void
    {
        $this->requirePermission('livestock', 'read');
        $this->ok($this->livestock->catalogs());
    }

    public function householdSearch(): void
    {
        $this->requirePermission('livestock', 'read');
        $this->requirePermission('household', 'read');
        $this->ok(['items' => $this->livestock->searchHouseholds((string) $this->query('q', $this->query('search', '')))]);
    }

    public function byHousehold(string $householdId): void
    {
        $this->requirePermission('livestock', 'read');
        $items = $this->livestock->findByHousehold((int) $householdId);
        $this->ok(['items' => $items, 'total' => count($items)]);
    }

    public function show(string $id): void
    {
        $this->requirePermission('livestock', 'read');
        $row = $this->livestock->find((int) $id);
        if (!$row) $this->fail('Không tìm thấy cơ sở chăn nuôi', 404);
        $this->ok($row);
    }

    public function store(): void
    {
        $user = $this->requirePermission('livestock', 'create');
        $input = (array) $this->input();
        $ownerType = strtoupper(trim((string) ($input['owner_type'] ?? $input['ownerType'] ?? 'LOCAL')));
        if ($ownerType !== 'EXTERNAL') $this->requireInputFields($input, ['household_id' => 'Hộ gia đình']);
        $row = $this->livestock->upsert($input, (int) $user['id']);
        $this->audit($user, 'livestock', 'create', 'Thêm cơ sở chăn nuôi', $row['id'], ['before' => null, 'after' => $row]);
        $this->ok($row);
    }

    public function update(string $id): void
    {
        $user = $this->requirePermission('livestock', 'update');
        $before = $this->livestock->find((int) $id);
        if (!$before) $this->fail('Không tìm thấy cơ sở chăn nuôi', 404);
        $row = $this->livestock->upsert((array) $this->input(), (int) $user['id'], (int) $id);
        $this->audit($user, 'livestock', 'update', 'Chỉnh sửa cơ sở chăn nuôi', $id, ['before' => $before, 'after' => $row]);
        $this->ok($row);
    }

    public function destroy(string $id): void
    {
        $user = $this->requirePermission('livestock', 'delete');
        $before = $this->livestock->find((int) $id);
        if (!$before) $this->fail('Không tìm thấy cơ sở chăn nuôi', 404);
        $this->livestock->softDelete((int) $id, (int) $user['id']);
        $this->audit($user, 'livestock', 'delete', 'Xóa cơ sở chăn nuôi', $id, ['before' => $before, 'after' => null]);
        $this->ok(['id' => (int) $id]);
    }

    public function dashboard(): void
    {
        $this->requirePermission('livestock', 'read');
        $filters = $this->filters();
        $this->ok(['metrics' => $this->livestock->dashboard($filters), 'charts' => $this->livestock->charts($filters), 'top' => $this->livestock->topHouseholds($filters)]);
    }

    private function filters(): array
    {
        return [
            'search' => $this->query('search', $this->query('q', '')),
            'household_id' => $this->query('household_id', $this->query('householdId', '')),
            'facility_type' => $this->query('facility_type', $this->query('facilityType', '')),
            'animal_type' => $this->query('animal_type', $this->query('animalType', '')),
            'animal_group' => $this->query('animal_group', $this->query('animalGroup', '')),
            'vaccinated' => $this->query('vaccinated', ''),
            'disease_status' => $this->query('disease_status', $this->query('diseaseStatus', '')),
            'status' => $this->query('status', ''),
            'area_code' => $this->query('area_code', $this->query('areaCode', '')),
            'owner_type' => $this->query('owner_type', $this->query('ownerType', '')),
            'has_pig_sow' => $this->query('has_pig_sow', $this->query('hasPigSow', '')),
            'has_pig_meat' => $this->query('has_pig_meat', $this->query('hasPigMeat', '')),
            'has_piglet' => $this->query('has_piglet', $this->query('hasPiglet', '')),
            'has_pig_boar' => $this->query('has_pig_boar', $this->query('hasPigBoar', '')),
        ];
    }
}
