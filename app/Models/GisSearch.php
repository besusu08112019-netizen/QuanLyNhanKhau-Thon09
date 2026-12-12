<?php

namespace App\Models;

use App\Core\BaseModel;

class GisSearch extends BaseModel
{
    private ?PopulationStatistics $statistics = null;

    public function households(string $query, int $limit, bool $canReadCitizens): array
    {
        $this->assertSearchIndexesReady();

        $query = trim($query);
        if (mb_strlen($query) < 2) {
            return [];
        }

        $limit = min(max($limit, 1), 10);
        $like = '%' . $query . '%';
        $prefix = $query . '%';
        $meritoriousHouseholdExpr = $this->meritoriousHouseholdExists('h');
        $disabledHouseholdExpr = $this->disabledHouseholdExists('h');

        $sql = "SELECT
                    h.id,
                    h.household_code,
                    h.head_citizen_name,
                    h.address,
                    h.phone,
                    h.area_code,
                    h.latitude,
                    h.longitude,
                    h.location_accuracy,
                    h.location_source,
                    h.location_updated_at,
                    h.status,
                    h.poor_household,
                    h.near_poor_household,
                    $meritoriousHouseholdExpr AS meritorious_policy,
                    $disabledHouseholdExpr AS disabled_policy,
                    COALESCE(v.total_members, 0) AS total_members,
                    COALESCE(v.at_home_count, 0) AS at_home_count,
                    COALESCE(v.away_count, 0) AS away_count,
                    CASE
                        WHEN h.household_code LIKE :rank_code THEN 0
                        WHEN h.head_citizen_name LIKE :rank_head THEN 1
                        WHEN h.address LIKE :rank_address THEN 2
                        ELSE 3
                    END AS match_rank
                FROM households h
                LEFT JOIN v_household_member_counts v ON v.household_id = h.id
                WHERE (h.status IS NULL OR h.status NOT IN ('DELETED', 'ARCHIVED'))
                  AND " . $this->tenantLiteral('households', 'h') . "
                  AND (
                    h.household_code LIKE :household_code
                    OR h.head_citizen_name LIKE :head_name
                    OR h.address LIKE :address
                    OR (:read_citizens = 1 AND EXISTS (
                        SELECT 1
                        FROM citizens c
                        WHERE c.household_id = h.id
                          AND " . $this->tenantLiteral('citizens', 'c') . "
                          AND (c.status IS NULL OR c.status <> 'DELETED')
                          AND (c.full_name LIKE :citizen_name OR c.identity_number LIKE :identity_number)
                    ))
                  )
                ORDER BY match_rank ASC, h.household_code ASC, h.head_citizen_name ASC
                LIMIT " . (int) $limit;

        $rows = $this->fetchAll($sql, [
            'rank_code' => $prefix,
            'rank_head' => $prefix,
            'rank_address' => $prefix,
            'household_code' => $like,
            'head_name' => $like,
            'address' => $like,
            'read_citizens' => (int) $canReadCitizens,
            'citizen_name' => $like,
            'identity_number' => $like,
        ]);

        return array_map(fn(array $row): array => $this->normalize($row), $rows);
    }

    private function normalize(array $row): array
    {
        $hasLocation = $row['latitude'] !== null && $row['latitude'] !== ''
            && $row['longitude'] !== null && $row['longitude'] !== '';

        return [
            'id' => (int) $row['id'],
            'household_code' => (string) ($row['household_code'] ?? ''),
            'head_name' => (string) ($row['head_citizen_name'] ?? ''),
            'address' => (string) ($row['address'] ?? ''),
            'phone' => (string) ($row['phone'] ?? ''),
            'area_code' => $row['area_code'] ?: null,
            'latitude' => $hasLocation ? (float) $row['latitude'] : null,
            'longitude' => $hasLocation ? (float) $row['longitude'] : null,
            'has_location' => $hasLocation,
            'location_accuracy' => $row['location_accuracy'] !== null ? (int) $row['location_accuracy'] : null,
            'location_source' => $row['location_source'] ?: null,
            'location_updated_at' => $row['location_updated_at'] ?? null,
            'total_members' => (int) ($row['total_members'] ?? 0),
            'at_home_count' => (int) ($row['at_home_count'] ?? 0),
            'away_count' => (int) ($row['away_count'] ?? 0),
            'residency_status' => $this->residencyStatus($row),
            'status' => (string) ($row['status'] ?? ''),
            'household_type' => $this->householdType($row),
        ];
    }

    private function residencyStatus(array $row): string
    {
        $atHome = (int) ($row['at_home_count'] ?? 0);
        $away = (int) ($row['away_count'] ?? 0);
        if ($atHome > 0 && $away > 0) {
            return 'Có người đi vắng';
        }
        if ($away > 0) {
            return 'Tạm vắng';
        }
        return 'Thường trú';
    }

    private function householdType(array $row): string
    {
        if ((int) ($row['poor_household'] ?? 0) === 1) {
            return 'Hộ nghèo';
        }
        if ((int) ($row['near_poor_household'] ?? 0) === 1) {
            return 'Hộ cận nghèo';
        }
        if ((int) ($row['meritorious_policy'] ?? 0) === 1) {
            return 'Hộ có công';
        }
        if ((int) ($row['disabled_policy'] ?? 0) === 1) {
            return 'Hộ có người khuyết tật';
        }
        return 'Không ưu tiên';
    }

    public function ensureIndexes(): void
    {
        $this->assertSearchIndexesReady();
    }

    public function assertSearchIndexesReady(): void
    {
        $this->assertIndexReady('households', 'idx_households_head_name', ['head_citizen_name']);
        $this->assertIndexReady('citizens', 'idx_citizens_full_name', ['full_name']);
    }

    private function assertIndexReady(string $table, string $index, array $columns): void
    {
        $rows = $this->fetchAll(
            'SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table AND INDEX_NAME = :index ORDER BY SEQ_IN_INDEX',
            ['table' => $table, 'index' => $index]
        );
        $actual = array_map(fn(array $row): string => (string) $row['COLUMN_NAME'], $rows);
        if ($actual !== $columns) {
            throw new \RuntimeException('GIS search schema is not ready: missing index ' . $table . '.' . $index);
        }
    }

    private function tenantLiteral(string $table, string $alias = ''): string
    {
        if (!$this->tenantColumnExists($table)) return '1=1';
        return ($alias !== '' ? $alias . '.' : '') . 'village_id = ' . $this->tenantId();
    }

    private function statistics(): PopulationStatistics
    {
        return $this->statistics ??= new PopulationStatistics();
    }

    private function meritoriousHouseholdExists(string $alias): string
    {
        $columns = ['martyr_relative','wounded_soldier','sick_soldier','chemical_warfare_victim','imprisoned_resistance_activist','youth_volunteer','resistance_hero','revolutionary_activist'];
        $parts = [];
        foreach ($columns as $column) {
            if ($this->columnExists('citizens', $column)) $parts[] = 'gmc.' . $column . '=1';
        }
        if (!$parts) return '0=1';
        return 'EXISTS (SELECT 1 FROM citizens gmc WHERE gmc.household_id=' . $alias . '.id AND ' . $this->statistics()->citizenCondition('gmc') . ' AND (' . implode(' OR ', $parts) . '))';
    }

    private function disabledHouseholdExists(string $alias): string
    {
        if (!$this->columnExists('citizens', 'disabled_person')) return '0=1';
        return 'EXISTS (SELECT 1 FROM citizens gdc WHERE gdc.household_id=' . $alias . '.id AND ' . $this->statistics()->citizenCondition('gdc') . ' AND gdc.disabled_person=1)';
    }
}
