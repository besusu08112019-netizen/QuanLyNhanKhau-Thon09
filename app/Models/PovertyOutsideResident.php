<?php

namespace App\Models;

use App\Core\BaseModel;
use InvalidArgumentException;

final class PovertyOutsideResident extends BaseModel
{
    private const TABLE = 'poverty_outside_residents';
    private const FIELDS = ['head_name' => 150, 'permanent_address' => 255, 'local_address' => 255,
        'decision_number' => 120, 'note' => 2000];

    public function listing(int $page): array
    {
        [$page, $size, $offset] = $this->page($page, 20);
        $where = $this->scope();
        $params = $this->withTenant();
        $counts = $this->fetchOne('SELECT COUNT(*) AS total, SUM(poverty_type="POOR") AS poor,
            SUM(poverty_type="NEAR_POOR") AS near_poor FROM ' . self::TABLE . ' WHERE ' . $where, $params) ?? [];
        $items = $this->fetchAll('SELECT id, head_name, permanent_address, local_address, poverty_type, decision_number, note
            FROM ' . self::TABLE . " WHERE $where ORDER BY id DESC LIMIT $size OFFSET $offset", $params);
        return $this->paginated($items, $page, $size, (int) ($counts['total'] ?? 0), [
            'counts' => ['poor' => (int) ($counts['poor'] ?? 0), 'near_poor' => (int) ($counts['near_poor'] ?? 0)],
        ]);
    }

    public function find(int $id): ?array
    {
        return $this->fetchOne('SELECT * FROM ' . self::TABLE . ' WHERE id=:id AND ' . $this->scope(),
            $this->withTenant(['id' => $id]));
    }

    public function save(array $input, int $userId, ?int $id): array
    {
        $params = ['user' => $userId];
        foreach (self::FIELDS as $field => $length) {
            $value = is_string($input[$field] ?? null) ? trim($input[$field]) : '';
            if (mb_strlen($value, 'UTF-8') > $length) throw new InvalidArgumentException('Thông tin vượt quá độ dài cho phép.');
            $params[$field] = $value === '' ? null : $value;
        }
        $type = $input['poverty_type'] ?? '';
        if (!$params['head_name'] || !$params['permanent_address'] || !$params['local_address']
            || !in_array($type, ['POOR', 'NEAR_POOR'], true)) {
            throw new InvalidArgumentException('Nhập tên chủ hộ, hai địa chỉ và chọn diện hộ.');
        }
        $params['poverty_type'] = $type;
        $fields = ['head_name', 'permanent_address', 'local_address', 'poverty_type', 'decision_number', 'note'];
        if ($id === null) {
            $id = $this->insert('INSERT INTO ' . self::TABLE . ' (village_id, created_by, updated_by,' . implode(',', $fields)
                . ') VALUES (:village_id,:user,:user,:' . implode(',:', $fields) . ')', $this->withTenant($params));
        } else {
            $sets = array_map(static fn(string $field): string => "$field=:$field", $fields);
            $this->execute('UPDATE ' . self::TABLE . ' SET updated_by=:user,' . implode(',', $sets)
                . ' WHERE id=:id AND ' . $this->scope(), $this->withTenant($params + ['id' => $id]));
        }
        return $this->find($id) ?? throw new InvalidArgumentException('Không tìm thấy hộ đang theo dõi.');
    }

    public function remove(int $id, int $userId): bool
    {
        return $this->execute('UPDATE ' . self::TABLE . ' SET deleted_at=NOW(), updated_by=:user
            WHERE id=:id AND ' . $this->scope(), $this->withTenant(['id' => $id, 'user' => $userId])) > 0;
    }

    private function scope(): string
    {
        return 'village_id=:village_id AND deleted_at IS NULL';
    }
}
