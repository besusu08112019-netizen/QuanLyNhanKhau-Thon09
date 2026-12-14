<?php

namespace App\Services;

use App\Core\BaseModel;
use App\Core\TenantContext;
use RuntimeException;

final class PopulationCodeSequence extends BaseModel
{
    public function nextHouseholdCode(): string
    {
        $number = $this->villageNumber();
        $prefix = $number === null ? 'H-' : 'H' . $number . '-';
        return $this->next('households', 'household_code', $prefix, 4);
    }

    public function nextCitizenCode(): string
    {
        $number = $this->villageNumber();
        $prefix = $number === null || $number === '09' ? 'NK' : $number . '-NK';
        return $this->next('citizens', 'citizen_code', $prefix, 5, $number === '09' ? ['TENANT-NK'] : []);
    }

    private function villageNumber(): ?string
    {
        $code = (string) (TenantContext::current()['code'] ?? '');
        if (!preg_match('/^(?:thon)?([0-9]+)$/iD', $code, $match)
            && !preg_match('/^thon([0-9]+)\./i', TenantContext::host(), $match)) return null;
        return str_pad(ltrim($match[1], '0'), 2, '0', STR_PAD_LEFT);
    }

    private function next(string $table, string $column, string $defaultPrefix, int $defaultWidth, array $previousPrefixes = []): string
    {
        if (!$this->db->inTransaction()) throw new RuntimeException('Cần giao dịch để cấp mã tự động.');
        if ($this->tenantColumnExists($table)) {
            $this->fetchOne('SELECT id FROM villages WHERE id=:village_id FOR UPDATE', $this->withTenant());
        }
        $rows = $this->fetchAll("SELECT $column AS code FROM $table WHERE " . $this->tenantWhere($table) . ' ORDER BY id FOR UPDATE', $this->withTenant());
        $series = [];
        foreach ($rows as $row) {
            if (!preg_match('/^(.*?)([0-9]+)$/Du', trim((string) $row['code']), $match)) continue;
            [, $prefix, $digits] = $match;
            $key = strtoupper($prefix);
            if (in_array($key, $previousPrefixes, true)) $key = $prefix = $defaultPrefix;
            $number = ltrim($digits, '0') ?: '0';
            if (!isset($series[$key])) {
                $series[$key] = ['prefix' => $prefix, 'max' => '0', 'width' => strlen($digits), 'count' => 0];
            }
            $entry = &$series[$key];
            $entry['count']++;
            if (strlen($number) > strlen($entry['max'])
                || (strlen($number) === strlen($entry['max']) && strcmp($number, $entry['max']) > 0)) {
                $entry['prefix'] = $prefix;
                $entry['max'] = $number;
                $entry['width'] = strlen($digits);
            }
            unset($entry);
        }
        uasort($series, static fn(array $left, array $right): int => $right['count'] <=> $left['count']);
        $chosen = $series[$defaultPrefix] ?? reset($series);
        if (!$chosen) return $defaultPrefix . str_pad('1', $defaultWidth, '0', STR_PAD_LEFT);

        $digits = $chosen['max'];
        $nines = strspn(strrev($digits), '9');
        $head = substr($digits, 0, strlen($digits) - $nines);
        $next = $head === '' ? '1' : substr($head, 0, -1) . ((int) substr($head, -1) + 1);
        return $chosen['prefix'] . str_pad($next . str_repeat('0', $nines), $chosen['width'], '0', STR_PAD_LEFT);
    }
}
