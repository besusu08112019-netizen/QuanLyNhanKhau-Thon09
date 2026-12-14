<?php

namespace App\Models;

use App\Core\BaseModel;
use App\Policies\AgePolicy;
use App\Policies\InsurancePolicy;
use App\Services\HealthInsuranceEligibilityService;
use App\Core\SimplePdf;
use App\Core\TenantConfig;

final class PolicyAlert extends BaseModel
{
    private const ALERT_75_BTXH = 'age_75_social_assistance_legacy_missing_record';
    private const ALERT_70_POVERTY_BTXH = 'social_assistance_70_poverty';
    private const UPCOMING_70_POVERTY_BTXH = 'upcoming_social_assistance_70_poverty';
    private const BTXH_RECEIVING = 'RECEIVING_SOCIAL_ASSISTANCE';
    private const BTXH_ELIGIBLE_NOT_RECEIVING = 'ELIGIBLE_NOT_RECEIVING';
    private const BTXH_NOT_ELIGIBLE = 'NOT_ELIGIBLE';
    private const BTXH_UNVERIFIED = 'UNVERIFIED';
    private const BTXH_COMPLETED_RESULTS = [
        self::BTXH_RECEIVING,
        self::BTXH_ELIGIBLE_NOT_RECEIVING,
        self::BTXH_NOT_ELIGIBLE,
    ];
    private const ALERT_70_BHYT = 'age_70';
    public const BHYT_RECEIVING = 'RECEIVING_HEALTH_INSURANCE';
    public const BHYT_NOT_RECEIVING = 'NOT_RECEIVING_HEALTH_INSURANCE';
    private const BHYT_COMPLETED_RESULTS = [
        self::BHYT_RECEIVING,
        self::BHYT_NOT_RECEIVING,
    ];

    private ?array $config = null;
    private ?PopulationStatistics $statistics = null;

    public static function filterCondition(string $key, string $alias = 'c'): ?string
    {
        $config = self::configData();
        $alert = $config['alerts'][$key] ?? null;
        if (!$alert) return null;
        $targetDate = AgePolicy::targetDateSql($alias, (int) $alert['age']);
        $reached = AgePolicy::reachedAgeConditionSql($alias, (int) $alert['age']);
        $excludeCondition = self::excludeCondition($alert, $alias);
        if (in_array($key, [self::ALERT_70_POVERTY_BTXH, self::UPCOMING_70_POVERTY_BTXH], true)) {
            $date = InsurancePolicy::businessDateSql();
            $age = $key === self::ALERT_70_POVERTY_BTXH
                ? "$targetDate <= $date AND " . AgePolicy::targetDateSql($alias, AgePolicy::SOCIAL_ALLOWANCE_DEFAULT_AGE) . " > $date"
                : "DATEDIFF($targetDate,$date) BETWEEN 1 AND " . (int) $config['lookahead_days'];
            return "$age AND (SELECT hpr.poverty_type FROM household_poverty_records hpr
                INNER JOIN poverty_periods pp ON pp.id=hpr.period_id AND pp.village_id=hpr.village_id
                WHERE hpr.household_id=$alias.household_id AND hpr.village_id=$alias.village_id
                AND hpr.status IN ('ACTIVE','PREPARING') AND hpr.deleted_at IS NULL
                AND pp.status IN ('ACTIVE','PREPARING') AND pp.start_date<=$date AND pp.end_date>=$date
                AND hpr.effective_from<=$date AND (hpr.effective_to IS NULL OR hpr.effective_to>=$date)
                ORDER BY pp.start_date DESC,hpr.effective_from DESC,hpr.id DESC LIMIT 1) IN ('POOR','NEAR_POOR')";
        }
        if ($key === 'age_70_health_insurance_effective') {
            return "$reached AND " . InsurancePolicy::effectiveConditionSql($alias, true, true);
        }
        if ($key === 'age_70_health_insurance_missing') {
            return "$reached AND NOT (" . InsurancePolicy::effectiveConditionSql($alias, true, true) . ')';
        }
        if ($key === self::ALERT_75_BTXH) {
            return $reached;
        }
        if ($key === 'age_75_social_assistance_no_legacy_no_record') {
            return "$reached AND COALESCE($alias.social_assistance,0)=0 AND NOT (" . self::socialAssistanceRecordExistsSql($alias, false) . ')';
        }
        if ($key === 'age_75_social_assistance_inactive_record') {
            return "$reached AND NOT (" . self::socialAssistanceRecordExistsSql($alias, true) . ') AND ' . self::socialAssistanceRecordExistsSql($alias, false);
        }
        if (($alert['type'] ?? '') === 'upcoming') {
            $condition = "DATEDIFF($targetDate,CURDATE()) BETWEEN 1 AND " . (int) ($config['lookahead_days'] ?? AgePolicy::UPCOMING_POLICY_LOOKAHEAD_DAYS);
            if (!empty($alert['exclude_if_flag'])) $condition .= ' AND ' . self::flagExclusionCondition((string) $alert['exclude_if_flag'], $alias);
            return $excludeCondition !== '' ? $condition . ' AND ' . $excludeCondition : $condition;
        }
        $condition = $reached;
        if (!empty($alert['exclude_if_flag'])) $condition .= " AND COALESCE($alias." . preg_replace('/[^a-z_]/', '', $alert['exclude_if_flag']) . ',0)=0';
        if ($excludeCondition !== '') $condition .= ' AND ' . $excludeCondition;
        return $condition;
    }


    private static function flagExclusionCondition(string $flag, string $alias): string
    {
        $field = preg_replace('/[^a-z_]/', '', $flag);
        if ($field === '') return '1=1';
        $condition = "COALESCE($alias.$field,0)=0";
        if ($field === 'social_assistance') {
            $condition .= ' AND NOT (' . self::socialAssistanceRecordExistsSql($alias, true) . ')';
        }
        return $condition;
    }

    private static function excludeCondition(array $alert, string $alias): string
    {
        $field = preg_replace('/[^a-z_]/', '', (string) ($alert['exclude_if_field'] ?? ''));
        if ($field === '') return '';

        $conditions = [];
        foreach ((array) ($alert['exclude_if_values'] ?? []) as $value) {
            $conditions[] = "$alias.$field <> " . self::quoteSqlLiteral((string) $value);
        }
        foreach ((array) ($alert['exclude_if_prefixes'] ?? []) as $prefix) {
            $conditions[] = "$alias.$field NOT LIKE " . self::quoteSqlLiteral((string) $prefix . '%');
        }

        if (!$conditions) return '';
        return '(' . "$alias.$field IS NULL OR $alias.$field = '' OR (" . implode(' AND ', $conditions) . '))';
    }

    private static function quoteSqlLiteral(string $value): string
    {
        return "'" . str_replace("'", "''", $value) . "'";
    }

    public function summary(): array
    {
        $this->assertSchemaReady();
        $items = [];
        foreach ($this->alerts() as $key => $alert) {
            if (($alert['summary'] ?? true) === false) continue;
            $count = $this->countFor($key, true);
            $items[] = [
                'key' => $key,
                'label' => (string) $alert['label'],
                'age' => (int) $alert['age'],
                'type' => (string) $alert['type'],
                'purpose' => (string) ($alert['purpose'] ?? ''),
                'count' => $count,
                'message' => sprintf((string) $alert['message'], $count),
                'subtitle' => (string) ($alert['subtitle'] ?? ''),
            ];
        }
        return [
            'lookaheadDays' => $this->lookaheadDays(),
            'items' => $items,
            'total' => array_sum(array_column($items, 'count')),
        ];
    }

    public function paginate(array $filters): array
    {
        $this->assertSchemaReady();
        [$page, $pageSize, $offset] = $this->page((int) ($filters['page'] ?? 1), (int) ($filters['pageSize'] ?? 20));
        [$where, $params] = $this->where($filters);
        $total = (int) (($this->fetchOne("SELECT COUNT(*) AS total FROM citizens c INNER JOIN households h ON h.id=c.household_id LEFT JOIN policy_alert_reviews r ON r.citizen_id=c.id AND r.alert_key=:review_key AND " . $this->tenantWhere('r', 'policy_alert_reviews') . " $where", $params) ?: [])['total'] ?? 0);
        $rows = $this->fetchAll($this->selectSql() . " FROM citizens c INNER JOIN households h ON h.id=c.household_id LEFT JOIN policy_alert_reviews r ON r.citizen_id=c.id AND r.alert_key=:review_key AND " . $this->tenantWhere('r', 'policy_alert_reviews') . " $where ORDER BY c.date_of_birth ASC, c.full_name ASC LIMIT $pageSize OFFSET $offset", $params);
        return $this->paginated(array_map(fn($row) => $this->normalize($row), $rows), $page, $pageSize, $total, ['summary' => $this->summary()]);
    }

    public function mark(int $citizenId, string $alertKey, string $status, int $userId, string $note = '', string $resultStatus = '', array $resultPayload = []): array
    {
        $this->assertSchemaReady();
        if (!isset($this->alerts()[$alertKey])) throw new \RuntimeException('Loai canh bao khong hop le');
        if (!in_array($status, ['reviewed', 'processed'], true)) throw new \RuntimeException('Trang thai xu ly khong hop le');

        $startedTransaction = !$this->db->inTransaction();
        if ($startedTransaction) $this->db->beginTransaction();
        try {
            $this->assertCitizenEligibleForAlert($citizenId, $alertKey);
            $existing = $this->fetchOne('SELECT * FROM policy_alert_reviews WHERE citizen_id=:citizen_id AND alert_key=:alert_key AND ' . $this->tenantWhere('policy_alert_reviews') . ' FOR UPDATE', $this->withTenant(['citizen_id' => $citizenId, 'alert_key' => $alertKey]));
            $payload = [];
            $resultStatus = trim($resultStatus);
            if (in_array($alertKey, [self::ALERT_75_BTXH, self::ALERT_70_POVERTY_BTXH], true)) {
                $resultStatus = $this->normalizeBtxhResult($resultStatus !== '' ? $resultStatus : $status);
                if ($resultStatus === '') throw new \RuntimeException('Ket qua ra soat BTXH khong hop le');
                $status = $this->isBtxhCompletedResult($resultStatus) ? 'processed' : 'reviewed';
            } elseif ($alertKey === self::ALERT_70_BHYT) {
                [$resultStatus, $payload] = $this->normalizeBhytReview($resultStatus, $resultPayload, $existing);
            }

            $params = $this->withTenant([
                'citizen_id' => $citizenId,
                'alert_key' => $alertKey,
                'user_id' => $userId,
                'note' => trim($note),
                'result_status' => $resultStatus,
                'result_payload_json' => $payload ? $this->encodeResultPayload($payload) : null,
            ]);
            if ($existing) {
                $sets = $status === 'reviewed'
                    ? 'reviewed_at=COALESCE(reviewed_at,NOW()), reviewed_by=COALESCE(reviewed_by,:user_id), processed_at=NULL, processed_by=NULL, note=:note, result_status=:result_status, result_payload_json=:result_payload_json'
                    : 'reviewed_at=COALESCE(reviewed_at,NOW()), reviewed_by=COALESCE(reviewed_by,:user_id), processed_at=NOW(), processed_by=:user_id, note=:note, result_status=:result_status, result_payload_json=:result_payload_json';
                $params['id'] = (int) $existing['id'];
                $this->execute("UPDATE policy_alert_reviews SET $sets WHERE id=:id AND " . $this->tenantWhere('policy_alert_reviews'), $params);
            } else {
                $columns = ['citizen_id', 'alert_key', 'reviewed_at', 'reviewed_by', 'processed_at', 'processed_by', 'note', 'result_status', 'result_payload_json'];
                $this->addTenantInsert('policy_alert_reviews', $columns, $params);
                $values = $status === 'reviewed'
                    ? [':citizen_id', ':alert_key', 'NOW()', ':user_id', 'NULL', 'NULL', ':note', ':result_status', ':result_payload_json']
                    : [':citizen_id', ':alert_key', 'NOW()', ':user_id', 'NOW()', ':user_id', ':note', ':result_status', ':result_payload_json'];
                if (in_array('village_id', $columns, true)) {
                    $values[] = ':village_id';
                }
                $this->insert('INSERT INTO policy_alert_reviews (' . implode(',', $columns) . ') VALUES (' . implode(',', $values) . ')', $params);
            }
            if ($alertKey === self::ALERT_70_BHYT && $resultStatus === self::BHYT_RECEIVING) {
                (new HealthInsuranceEligibilityService())->confirmPolicyHealthInsurance(
                    $citizenId,
                    $userId,
                    $payload['health_insurance_group'] ?? null,
                    null,
                    ['ip' => $_SERVER['REMOTE_ADDR'] ?? null, 'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? null]
                );
            }
            if ($startedTransaction) $this->db->commit();
        } catch (\Throwable $e) {
            if ($startedTransaction && $this->db->inTransaction()) $this->db->rollBack();
            throw $e;
        }
        return $this->findReview($citizenId, $alertKey) ?? ['citizen_id' => $citizenId, 'alert_key' => $alertKey];
    }

    public function report(array $filters): array
    {
        $this->assertSchemaReady();
        $type = (string) ($filters['type'] ?? $filters['alert'] ?? 'age_70');
        $filters['type'] = $type;
        $alert = $this->alerts()[$type] ?? null;
        [$where, $params] = $this->where($filters);
        $items = array_map(fn($row) => $this->normalize($row), $this->fetchAll($this->selectSql() . " FROM citizens c INNER JOIN households h ON h.id=c.household_id LEFT JOIN policy_alert_reviews r ON r.citizen_id=c.id AND r.alert_key=:review_key AND " . $this->tenantWhere('r', 'policy_alert_reviews') . " $where ORDER BY c.date_of_birth ASC, c.full_name ASC", $params));
        return [
            'title' => $alert ? 'Danh sach ' . $this->lowerLabel((string) $alert['label']) : 'Danh sach canh bao chinh sach',
            'headers' => $this->exportHeaders($type),
            'rows' => array_map(fn($row, $index) => $this->exportRow($type, $row, $index + 1), $items, array_keys($items)),
            'totalRows' => count($items),
            'filters' => $filters,
            'summary' => ["T\u{1ED5}ng s\u{1ED1}" => count($items)],
        ];
    }

    private function exportHeaders(string $type): array
    {
        $headers = [
            'STT',
            "M\u{00E3} nh\u{00E2}n kh\u{1EA9}u",
            "H\u{1ECD} t\u{00EA}n",
            'CCCD',
            "Ng\u{00E0}y sinh",
            "Tu\u{1ED5}i",
            "Gi\u{1EDB}i t\u{00ED}nh",
            "M\u{00E3} h\u{1ED9}",
            "Ch\u{1EE7} h\u{1ED9} hi\u{1EC7}n t\u{1EA1}i",
            "Khu v\u{1EF1}c",
            "C\u{01B0} tr\u{00FA}",
            "Hi\u{1EC7}n di\u{1EC7}n",
        ];
        return array_merge($headers, $this->alertSpecificExportHeaders($type));
    }

    private function alertSpecificExportHeaders(string $type): array
    {
        if ($this->isBhytReviewAlert($type)) {
            return [
                "BHYT hi\u{1EC7}n c\u{00F3}",
                "K\u{1EBF}t qu\u{1EA3} r\u{00E0} so\u{00E1}t BHYT",
                "Tr\u{1EA1}ng th\u{00E1}i r\u{00E0} so\u{00E1}t",
                "Ghi ch\u{00FA}",
            ];
        }
        if ($this->isBhytPolicyAlert($type)) {
            return ["BHYT hi\u{1EC7}n c\u{00F3}"];
        }
        if ($this->isBtxhReviewAlert($type)) {
            return [
                "Th\u{00F4}ng tin BTXH hi\u{1EC7}n c\u{00F3}",
                "K\u{1EBF}t qu\u{1EA3} r\u{00E0} so\u{00E1}t BTXH",
                "Tr\u{1EA1}ng th\u{00E1}i r\u{00E0} so\u{00E1}t",
                "Ghi ch\u{00FA}",
            ];
        }
        if ($this->isBtxhPolicyAlert($type)) {
            return ["Th\u{00F4}ng tin BTXH hi\u{1EC7}n c\u{00F3}"];
        }
        return [
            "Tr\u{1EA1}ng th\u{00E1}i r\u{00E0} so\u{00E1}t",
            "Ghi ch\u{00FA}",
        ];
    }

    private function exportRow(string $type, array $row, int $index): array
    {
        $common = [
            $index,
            $this->displayCitizenCode((string) ($row['citizen_code'] ?? '')),
            (string) ($row['full_name'] ?? ''),
            (string) ($row['identity_number'] ?? ''),
            $this->displayDate($row['date_of_birth'] ?? null),
            (string) ($row['age'] ?? ''),
            $this->genderExportLabel($row['gender'] ?? null),
            (string) ($row['household_code'] ?? ''),
            (string) ($row['head_citizen_name'] ?? ''),
            (string) ($row['area_code'] ?? ''),
            $this->residencyExportLabel($row['residency_status'] ?? null),
            $this->presenceExportLabel($row['presence_status'] ?? null),
        ];
        return array_merge($common, $this->alertSpecificExportColumns($type, $row));
    }

    private function alertSpecificExportColumns(string $type, array $row): array
    {
        if ($this->isBhytReviewAlert($type)) {
            return [
                $this->currentBhytExportLabel($row),
                $this->bhytResultLabel($row),
                $this->reviewWorkflowLabel($row),
                (string) ($row['review_note'] ?? ''),
            ];
        }
        if ($this->isBhytPolicyAlert($type)) {
            return [$this->currentBhytExportLabel($row)];
        }
        if ($this->isBtxhReviewAlert($type)) {
            return [
                $this->currentBtxhExportLabel($row),
                $this->btxhResultLabel((string) ($row['review_result_status'] ?? '')),
                $this->reviewWorkflowLabel($row),
                (string) ($row['review_note'] ?? ''),
            ];
        }
        if ($this->isBtxhPolicyAlert($type)) {
            return [$this->currentBtxhExportLabel($row)];
        }
        return [
            $this->reviewWorkflowLabel($row),
            (string) ($row['review_note'] ?? ''),
        ];
    }

    private function displayCitizenCode(string $code): string
    {
        $code = trim($code);
        if ($code === '') return '';
        if (preg_match('/(?:^|[-_])((?:NK)[A-Z0-9_-]*)$/iu', $code, $match)) {
            return (string) $match[1];
        }
        return $code;
    }

    private function displayDate(mixed $value): string
    {
        $text = trim((string) ($value ?? ''));
        if ($text === '') return '';
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $text, $match)) {
            return $match[3] . '/' . $match[2] . '/' . $match[1];
        }
        return $text;
    }

    private function genderExportLabel(mixed $value): string
    {
        $text = trim((string) ($value ?? ''));
        $normalized = function_exists('mb_strtoupper') ? mb_strtoupper($text, 'UTF-8') : strtoupper($text);
        return match ($normalized) {
            'MALE', 'M', 'NAM' => 'Nam',
            'FEMALE', 'F', 'NU', "N\u{1EEE}" => "N\u{1EEF}",
            'OTHER', 'KHAC', "KH\u{00C1}C" => "Kh\u{00E1}c",
            default => $text !== '' ? $text : '',
        };
    }

    private function residencyExportLabel(mixed $value): string
    {
        $text = trim((string) ($value ?? ''));
        return match (strtoupper($text)) {
            'PERMANENT' => "Th\u{01B0}\u{1EDD}ng tr\u{00FA}",
            'TEMPORARY' => "T\u{1EA1}m tr\u{00FA}",
            'TRANSFERRED_OUT' => "\u{0110}\u{00E3} chuy\u{1EC3}n \u{0111}i",
            default => $text,
        };
    }

    private function presenceExportLabel(mixed $value): string
    {
        $text = trim((string) ($value ?? ''));
        return match (strtoupper($text)) {
            'AT_HOME' => "\u{0110}ang c\u{01B0} tr\u{00FA}",
            'AWAY', 'TEMPORARY_ABSENCE' => "T\u{1EA1}m v\u{1EAF}ng",
            'MOVED_OUT' => "\u{0110}\u{00E3} chuy\u{1EC3}n \u{0111}i",
            'LONG_TERM_ABSENCE' => "V\u{1EAF}ng d\u{00E0}i h\u{1EA1}n",
            default => $text,
        };
    }

    private function reviewWorkflowLabel(array $row): string
    {
        if (!empty($row['processed_at'])) return "\u{0110}\u{00E3} x\u{1EED} l\u{00FD}";
        if (!empty($row['reviewed_at'])) return "\u{0110}\u{00E3} r\u{00E0} so\u{00E1}t";
        return "Ch\u{01B0}a r\u{00E0} so\u{00E1}t";
    }

    private function currentBhytExportLabel(array $row): string
    {
        if (empty($row['has_health_insurance'])) return "Ch\u{01B0}a c\u{00F3} BHYT";
        $group = trim((string) ($row['health_insurance_group'] ?? ''));
        return $group !== '' ? "C\u{00F3} BHYT - " . $group : "C\u{00F3} BHYT";
    }

    private function currentBtxhExportLabel(array $row): string
    {
        if (!empty($row['has_social_assistance_record'])) return "C\u{00F3} BTXH";
        if (!empty($row['has_any_social_assistance_record'])) {
            $status = trim((string) ($row['social_assistance_record_status'] ?? ''));
            return $status !== '' ? "BTXH kh\u{00F4}ng hi\u{1EC7}n h\u{00E0}nh - " . $status : "BTXH kh\u{00F4}ng hi\u{1EC7}n h\u{00E0}nh";
        }
        if (!empty($row['legacy_social_assistance']) || !empty($row['social_assistance'])) return "C\u{00F3} BTXH legacy";
        return "Ch\u{01B0}a c\u{00F3} BTXH";
    }

    private function isBhytReviewAlert(string $type): bool
    {
        return $type === self::ALERT_70_BHYT;
    }

    private function isBhytPolicyAlert(string $type): bool
    {
        return $type === self::ALERT_70_BHYT
            || str_contains($type, 'age_70')
            || str_contains($type, 'upcoming_70')
            || str_contains($type, 'health_insurance');
    }

    private function isBtxhReviewAlert(string $type): bool
    {
        return in_array($type, [self::ALERT_75_BTXH, self::ALERT_70_POVERTY_BTXH, 'age_75'], true);
    }

    private function isBtxhPolicyAlert(string $type): bool
    {
        return $this->isBtxhReviewAlert($type)
            || str_contains($type, 'age_75')
            || str_contains($type, 'upcoming_75')
            || str_contains($type, 'social_assistance');
    }

    public function excel(array $filters): string
    {
        $report = $this->report($filters);
        $html = '<html><head><meta charset="utf-8"></head><body><h1>' . htmlspecialchars($report['title'], ENT_QUOTES, 'UTF-8') . '</h1><table border="1"><thead><tr>';
        foreach ($report['headers'] as $header) $html .= '<th>' . htmlspecialchars((string) $header, ENT_QUOTES, 'UTF-8') . '</th>';
        $html .= '</tr></thead><tbody>';
        foreach ($report['rows'] as $row) {
            $html .= '<tr>';
            foreach ($row as $cell) $html .= '<td>' . htmlspecialchars((string) $cell, ENT_QUOTES, 'UTF-8') . '</td>';
            $html .= '</tr>';
        }
        return "\xEF\xBB\xBF" . $html . '</tbody></table></body></html>';
    }

    public function pdf(array $filters): string
    {
        $report = $this->report($filters);
        $pdf = new SimplePdf();
        $pdf->addPrintHeader(TenantConfig::unitName(), $report['title']);
        $pdf->addMeta('Thời gian xuất: ' . date('d/m/Y H:i:s'));
        $pdf->addTable($report['headers'], $report['rows']);
        $pdf->addSignatureBlock('Trưởng thôn');
        return $pdf->output();
    }

    private function assertSchemaReady(): void
    {
        $required = ['id','village_id','citizen_id','alert_key','reviewed_at','reviewed_by','processed_at','processed_by','result_status','result_payload_json','note','created_at','updated_at'];
        if (!$this->tableExists('policy_alert_reviews')) {
            throw new \RuntimeException('Policy Alert schema is not provisioned: missing table policy_alert_reviews');
        }
        foreach ($required as $column) {
            if (!$this->columnExists('policy_alert_reviews', $column)) {
                throw new \RuntimeException('Policy Alert schema is not provisioned: missing column policy_alert_reviews.' . $column);
            }
        }
    }

    private function tableExists(string $table): bool
    {
        $row = $this->fetchOne('SELECT COUNT(*) AS total FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table', ['table' => $table]);
        return (int) ($row['total'] ?? 0) > 0;
    }

    private function countFor(string $key, bool $pendingOnly): int
    {
        [$where, $params] = $this->where(['type' => $key, 'status' => $pendingOnly ? 'pending' : '']);
        $row = $this->fetchOne("SELECT COUNT(*) AS total FROM citizens c INNER JOIN households h ON h.id=c.household_id LEFT JOIN policy_alert_reviews r ON r.citizen_id=c.id AND r.alert_key=:review_key AND " . $this->tenantWhere('r', 'policy_alert_reviews') . " $where", $params) ?: [];
        return (int) ($row['total'] ?? 0);
    }

    private function where(array $filters): array
    {
        $type = preg_replace('/[^a-z0-9_]/', '', (string) ($filters['type'] ?? $filters['alert'] ?? 'age_70'));
        if (!isset($this->alerts()[$type])) $type = 'age_70';
        $params = $this->withTenant(['review_key' => $type]);
        $where = [
            $this->statistics()->citizenCondition('c'),
            $this->statistics()->householdCondition('h'),
            $this->tenantWhere('c', 'citizens'),
            $this->tenantWhere('h', 'households'),
            self::filterCondition($type, 'c') ?? '1=1',
        ];
        $status = (string) ($filters['status'] ?? '');
        if (in_array($type, [self::ALERT_75_BTXH, self::ALERT_70_POVERTY_BTXH], true)) {
            $where[] = 'COALESCE(c.status,"ACTIVE") <> "INACTIVE"';
            $this->addBtxhStatusWhere($where, $status);
        }
        elseif ($type === self::ALERT_70_BHYT) $this->addBhytStatusWhere($where, $status);
        elseif ($status === 'reviewed') $where[] = 'r.reviewed_at IS NOT NULL AND r.processed_at IS NULL';
        elseif ($status === 'processed') $where[] = 'r.processed_at IS NOT NULL';
        elseif ($status === 'pending') $where[] = 'r.reviewed_at IS NULL AND r.processed_at IS NULL';
        $search = trim((string) ($filters['search'] ?? $filters['q'] ?? ''));
        if ($search !== '') {
            $where[] = '(c.full_name LIKE :q OR c.identity_number LIKE :q OR c.citizen_code LIKE :q OR h.household_code LIKE :q OR h.head_citizen_name LIKE :q)';
            $params['q'] = '%' . $search . '%';
        }
        return ['WHERE ' . implode(' AND ', $where), $params];
    }

    private function selectSql(): string
    {
        $currentSocialAssistance = self::socialAssistanceRecordExistsSql('c', true);
        $anySocialAssistance = self::socialAssistanceRecordExistsSql('c', false);
        $recordStatus = self::socialAssistanceRecordStatusSql('c');
        return 'SELECT c.id, c.citizen_code, c.full_name, c.identity_number, c.date_of_birth, ' . AgePolicy::anniversaryAgeSql('c') . ' AS age, ' . AgePolicy::targetDateSql('c', AgePolicy::BHYT_DEFAULT_AGE) . ' AS age_70_date, ' . AgePolicy::targetDateSql('c', AgePolicy::SOCIAL_ALLOWANCE_DEFAULT_AGE) . ' AS age_75_date, c.gender, c.phone, c.has_health_insurance, c.health_insurance_group, c.health_insurance_start_date, c.health_insurance_end_date, c.social_assistance, c.residency_status, c.presence_status, h.household_code, (SELECT hc.full_name FROM citizens hc WHERE hc.id=h.head_citizen_id AND hc.status <> "DELETED" AND COALESCE(hc.life_status,"ALIVE") <> "DECEASED" AND COALESCE(hc.residency_status,"PERMANENT") <> "TRANSFERRED_OUT" AND COALESCE(hc.presence_status,"AT_HOME") <> "MOVED_OUT" AND hc.village_id = c.village_id LIMIT 1) AS head_citizen_name, h.area_code, COALESCE(NULLIF(c.current_address,""),h.address) AS address, r.alert_key AS review_alert_key, r.reviewed_at, r.processed_at, r.result_status AS review_result_status, r.result_payload_json AS review_result_payload_json, r.note AS review_note, (' . $currentSocialAssistance . ') AS has_social_assistance_record, (' . $anySocialAssistance . ') AS has_any_social_assistance_record, (' . $recordStatus . ') AS social_assistance_record_status';
    }

    private function normalize(array $row): array
    {
        $row['id'] = (int) $row['id'];
        $row['age'] = (int) $row['age'];
        $row['has_health_insurance'] = !empty($row['has_health_insurance']);
        $row['social_assistance'] = !empty($row['social_assistance']);
        $row['legacy_social_assistance'] = $row['social_assistance'];
        $row['has_social_assistance_record'] = !empty($row['has_social_assistance_record']);
        $row['has_any_social_assistance_record'] = !empty($row['has_any_social_assistance_record']);
        $row['social_assistance_record_status'] = $row['social_assistance_record_status'] ?? null;
        $row['review_result_status'] = (string) ($row['review_result_status'] ?? '');
        $row['review_result_payload'] = $this->decodeResultPayload($row['review_result_payload_json'] ?? null);
        $row['review_has_structured_result'] = in_array($row['review_result_status'], self::BHYT_COMPLETED_RESULTS, true) || $this->isBtxhCompletedResult($row['review_result_status']);
        $row['health_insurance_group'] = $row['health_insurance_group'] ?? null;
        $expiry = InsurancePolicy::expiryWarningForCitizen($row);
        $row['health_insurance_expiry_status'] = $expiry['expiry_status'];
        $row['health_insurance_expiry_label'] = $expiry['expiry_label'];
        $row['health_insurance_review_group'] = $row['review_result_payload']['health_insurance_group'] ?? null;
        $row['review_completed'] = $this->isBtxhCompletedResult($row['review_result_status']) || in_array($row['review_result_status'], self::BHYT_COMPLETED_RESULTS, true);
        $row['receiving_social_assistance'] = $row['review_result_status'] === self::BTXH_RECEIVING || $row['has_social_assistance_record'];
        return $row;
    }


    private function addBtxhStatusWhere(array &$where, string $status): void
    {
        $completed = $this->btxhCompletedSql('r');
        if ($status === 'pending' || $status === '') $where[] = 'NOT (' . $completed . ')';
        elseif ($status === 'unreviewed') $where[] = 'r.reviewed_at IS NULL AND r.processed_at IS NULL AND (r.result_status IS NULL OR r.result_status="")';
        elseif ($status === 'reviewed' || $status === 'processed') $where[] = $completed;
        elseif ($status === 'receiving') $where[] = '((r.result_status="' . self::BTXH_RECEIVING . '") OR (' . self::socialAssistanceRecordExistsSql('c', true) . '))';
        elseif ($status === 'not_receiving') $where[] = 'r.result_status IN ("' . self::BTXH_ELIGIBLE_NOT_RECEIVING . '","' . self::BTXH_NOT_ELIGIBLE . '")';
        elseif ($status === 'unverified') $where[] = 'r.result_status="' . self::BTXH_UNVERIFIED . '"';
        elseif ($status === 'all') return;
    }

    private function addBhytStatusWhere(array &$where, string $status): void
    {
        $completed = $this->bhytCompletedSql('r');
        if ($status === 'pending' || $status === '') $where[] = 'NOT (' . $completed . ')';
        elseif ($status === 'unreviewed') $where[] = 'r.reviewed_at IS NULL AND r.processed_at IS NULL AND (r.result_status IS NULL OR r.result_status="")';
        elseif ($status === 'reviewed') $where[] = 'r.reviewed_at IS NOT NULL AND r.processed_at IS NULL';
        elseif ($status === 'reviewed_receiving' || $status === 'receiving') $where[] = 'r.result_status="' . self::BHYT_RECEIVING . '" AND r.processed_at IS NULL';
        elseif ($status === 'reviewed_missing' || $status === 'not_receiving') $where[] = 'r.result_status="' . self::BHYT_NOT_RECEIVING . '" AND r.processed_at IS NULL';
        elseif ($status === 'processed') $where[] = 'r.processed_at IS NOT NULL';
        elseif ($status === 'legacy') $where[] = '(r.reviewed_at IS NOT NULL OR r.processed_at IS NOT NULL) AND NOT (' . $completed . ')';
        elseif ($status === 'all') return;
    }

    private function bhytCompletedSql(string $alias): string
    {
        return 'COALESCE(' . $alias . '.result_status,"") IN ("' . implode('","', self::BHYT_COMPLETED_RESULTS) . '")';
    }

    private function btxhCompletedSql(string $alias): string
    {
        return 'COALESCE(' . $alias . '.result_status,"") IN ("' . implode('","', self::BTXH_COMPLETED_RESULTS) . '")';
    }

    private function normalizeBtxhResult(string $value): string
    {
        $value = strtoupper(trim($value));
        return in_array($value, [self::BTXH_RECEIVING, self::BTXH_ELIGIBLE_NOT_RECEIVING, self::BTXH_NOT_ELIGIBLE, self::BTXH_UNVERIFIED], true) ? $value : '';
    }

    private function isBtxhCompletedResult(string $value): bool
    {
        return in_array($value, self::BTXH_COMPLETED_RESULTS, true);
    }

    private function normalizeBhytResult(string $value): string
    {
        $value = strtoupper(trim($value));
        return in_array($value, self::BHYT_COMPLETED_RESULTS, true) ? $value : '';
    }

    private function normalizeBhytGroup(mixed $value): ?string
    {
        $text = trim((string) ($value ?? ''));
        if ($text === '') return null;
        $canonical = Citizen::healthInsuranceGroups();
        $aliases = [
            'Nguoi cao tuoi (70+)' => 'Nguoi cao tuoi',
            'Người cao tuổi (70+)' => 'Người cao tuổi',
            'Doi tuong khac' => 'Khac',
            'Đối tượng khác' => 'Khác',
            'Chinh sach' => 'Nguoi cao tuoi',
            'Chính sách' => 'Người cao tuổi',
            'Hoc sinh' => 'Hoc sinh - Sinh vien',
            'Học sinh' => 'Học sinh - Sinh viên',
        ];
        $candidate = $aliases[$text] ?? $text;
        return in_array($candidate, $canonical, true) ? $candidate : mb_substr($text, 0, 100);
    }

    private function normalizeBhytReview(string $resultStatus, array $resultPayload, ?array $existing): array
    {
        $resultStatus = $this->normalizeBhytResult($resultStatus !== '' ? $resultStatus : (string) ($existing['result_status'] ?? ''));
        if ($resultStatus === '') throw new \RuntimeException('Ket qua ra soat BHYT khong hop le');
        $existingPayload = $this->decodeResultPayload($existing['result_payload_json'] ?? null);
        $group = $resultPayload['health_insurance_group'] ?? $resultPayload['healthInsuranceGroup'] ?? $existingPayload['health_insurance_group'] ?? null;
        if ($resultStatus === self::BHYT_RECEIVING) {
            $group = $this->normalizeBhytGroup($group);
            if ($group === null) throw new \RuntimeException('Vui long chon dien BHYT dang huong');
            return [$resultStatus, ['version' => 1, 'health_insurance_group' => $group]];
        }
        return [$resultStatus, ['version' => 1]];
    }

    private function encodeResultPayload(array $payload): string
    {
        return json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    private function decodeResultPayload(mixed $value): array
    {
        $text = trim((string) ($value ?? ''));
        if ($text === '') return [];
        try {
            $decoded = json_decode($text, true, 512, JSON_THROW_ON_ERROR);
            return is_array($decoded) ? $decoded : [];
        } catch (\Throwable) {
            return [];
        }
    }

    private function assertCitizenEligibleForAlert(int $citizenId, string $alertKey): void
    {
        $condition = self::filterCondition($alertKey, 'c') ?? '1=1';
        $row = $this->fetchOne(
            'SELECT c.id FROM citizens c INNER JOIN households h ON h.id=c.household_id WHERE c.id=:citizen_id AND ' . $this->statistics()->citizenCondition('c') . ' AND ' . $this->statistics()->householdCondition('h') . ' AND ' . $this->tenantWhere('c', 'citizens') . ' AND ' . $this->tenantWhere('h', 'households') . ' AND ' . $condition . ' LIMIT 1',
            $this->withTenant(['citizen_id' => $citizenId])
        );
        if (!$row) throw new \RuntimeException('Nhan khau khong thuoc dien canh bao nay');
    }

    private function btxhResultLabel(string $value): string
    {
        return match ($value) {
            self::BTXH_RECEIVING => "\u{0110}ang h\u{01B0}\u{1EDF}ng BTXH",
            self::BTXH_ELIGIBLE_NOT_RECEIVING => "Thu\u{1ED9}c di\u{1EC7}n nh\u{01B0}ng ch\u{01B0}a h\u{01B0}\u{1EDF}ng",
            self::BTXH_NOT_ELIGIBLE => "Kh\u{00F4}ng thu\u{1ED9}c di\u{1EC7}n h\u{01B0}\u{1EDF}ng",
            self::BTXH_UNVERIFIED => "Ch\u{01B0}a x\u{00E1}c minh \u{0111}\u{01B0}\u{1EE3}c",
            default => '',
        };
    }

    private function bhytResultLabel(array $row): string
    {
        $result = (string) ($row['review_result_status'] ?? '');
        if ($result === self::BHYT_RECEIVING) {
            $group = (string) ($row['health_insurance_review_group'] ?? '');
            return "\u{0110}ang h\u{01B0}\u{1EDF}ng BHYT" . ($group !== '' ? ' - ' . $group : '');
        }
        if ($result === self::BHYT_NOT_RECEIVING) {
            return "Ch\u{01B0}a h\u{01B0}\u{1EDF}ng BHYT";
        }
        if (!empty($row['reviewed_at']) || !empty($row['processed_at'])) {
            return "Ch\u{01B0}a c\u{00F3} k\u{1EBF}t qu\u{1EA3} BHYT c\u{00F3} c\u{1EA5}u tr\u{00FA}c";
        }
        return !empty($row['has_health_insurance']) ? "C\u{00F3} BHYT" : "Ch\u{01B0}a ghi nh\u{1EAD}n";
    }

    private static function socialAssistanceRecordExistsSql(string $alias, bool $currentOnly): string
    {
        $status = $currentOnly ? 'cpr.status IN ("ACTIVE","PAUSED")' : 'cpr.status IS NOT NULL';
        return 'EXISTS (SELECT 1 FROM citizen_policy_records cpr INNER JOIN policy_subject_types pst ON pst.id = cpr.policy_type_id WHERE cpr.citizen_id = ' . $alias . '.id AND ' . $status . ' AND cpr.deleted_at IS NULL AND pst.deleted_at IS NULL AND COALESCE(pst.is_active,1)=1 AND pst.code="SOCIAL_ASSISTANCE" AND cpr.village_id = ' . $alias . '.village_id AND pst.village_id = ' . $alias . '.village_id)';
    }

    private static function socialAssistanceRecordStatusSql(string $alias): string
    {
        return 'SELECT cpr.status FROM citizen_policy_records cpr INNER JOIN policy_subject_types pst ON pst.id = cpr.policy_type_id WHERE cpr.citizen_id = ' . $alias . '.id AND cpr.deleted_at IS NULL AND pst.deleted_at IS NULL AND COALESCE(pst.is_active,1)=1 AND pst.code="SOCIAL_ASSISTANCE" AND cpr.village_id = ' . $alias . '.village_id AND pst.village_id = ' . $alias . '.village_id ORDER BY FIELD(cpr.status,"ACTIVE","PAUSED","ENDED","DELETED"), cpr.id DESC LIMIT 1';
    }
    private function findReview(int $citizenId, string $alertKey): ?array
    {
        return $this->fetchOne('SELECT * FROM policy_alert_reviews WHERE citizen_id=:citizen_id AND alert_key=:alert_key AND ' . $this->tenantWhere('policy_alert_reviews'), $this->withTenant(['citizen_id' => $citizenId, 'alert_key' => $alertKey]));
    }

    private function alerts(): array
    {
        return $this->config()['alerts'] ?? [];
    }

    private function lookaheadDays(): int
    {
        return (int) ($this->config()['lookahead_days'] ?? AgePolicy::UPCOMING_POLICY_LOOKAHEAD_DAYS);
    }

    private function lowerLabel(string $label): string
    {
        return function_exists('mb_strtolower') ? mb_strtolower($label, 'UTF-8') : $label;
    }

    private function config(): array
    {
        return $this->config ??= self::configData();
    }

    private static function configData(): array
    {
        $path = BASE_PATH . '/config/policy_alerts.php';
        return is_file($path) ? require $path : ['lookahead_days' => AgePolicy::UPCOMING_POLICY_LOOKAHEAD_DAYS, 'alerts' => []];
    }

    private function statistics(): PopulationStatistics
    {
        return $this->statistics ??= new PopulationStatistics();
    }
}
