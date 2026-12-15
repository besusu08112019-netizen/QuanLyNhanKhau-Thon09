<?php

namespace App\Policies;

use App\Services\StudentStatusService;

final class InsurancePolicy
{
    public const EXPIRY_NORMAL = 'NORMAL';
    public const EXPIRY_EXPIRING_30 = 'EXPIRING_30';
    public const EXPIRY_EXPIRING_15 = 'EXPIRING_15';
    public const EXPIRY_EXPIRES_TODAY = 'EXPIRES_TODAY';
    public const EXPIRY_EXPIRED = 'EXPIRED';
    public const EXPIRY_UNKNOWN = 'UNKNOWN';
    public const EXPIRY_INDEFINITE = 'INDEFINITE';
    public const DISABILITY_GROUP = 'Người khuyết tật';
    public const YOUNG_CHILD_GROUP = 'Trẻ em dưới 6 tuổi';

    public static function isYoungChildGroup(?string $group): bool
    {
        return self::normalize($group) === 'tre em duoi 6 tuoi';
    }

    // A calendar-year batch can contain pupils starting their first school term.
    public static function schoolCardPeriod(string $birth, string $from, string $to, ?string $childEnd = null): ?array
    {
        $year = (int) substr($from, 0, 4);
        $entry = (int) substr($birth, 0, 4) + AgePolicy::STUDENT_MIN_AGE;
        $annual = $from === "$year-01-01" && $to === "$year-12-31";
        $nextEnd = ($year + 1) . '-12-31';
        $extended = $from >= "$year-10-01" && $to === $nextEnd;
        if ($entry === $year && ($annual || $extended)) {
            $last = max(self::youngChildCardEndDate($birth), $childEnd ?? '');
            $start = (new \DateTimeImmutable($last))->modify('+1 day')->format('Y-m-d');
            if ($start > $nextEnd) return null;
            return [max($start, $from), $nextEnd];
        }
        if (substr($to, 0, 4) !== substr($from, 0, 4)
            || $birth > (new \DateTimeImmutable($from))->modify('-6 years')->format('Y-m-d')
            || ($childEnd && $from <= $childEnd)) return null;
        return [$from, $to];
    }

    public static function youngChildCardEndDate(string $birthDate): string
    {
        $birth = new \DateTimeImmutable($birthDate);
        $year = (int) $birth->format('Y') + 6;
        if ($birth->format('m-d') <= '09-30') return $year . '-09-30';

        return (new \DateTimeImmutable($year . '-' . $birth->format('m') . '-01'))
            ->modify('last day of this month')->format('Y-m-d');
    }

    public static function youngChildGroupSql(string $alias): string
    {
        return "LOWER(TRIM(COALESCE($alias.health_insurance_group,''))) IN ('trẻ em dưới 6 tuổi','tre em duoi 6 tuoi')";
    }

    public const STUDENT_OCCUPATION = StudentStatusService::STUDENT_LABEL;
    public const ELDERLY_OCCUPATION = 'Người cao tuổi (' . AgePolicy::ELDERLY_OCCUPATION_DEFAULT_AGE . '+)';
    public const DEFAULT_AGE = AgePolicy::BHYT_DEFAULT_AGE;
    public const EXPIRING_DAYS = AgePolicy::HEALTH_INSURANCE_EXPIRING_DAYS;

    public static function defaultForLaborOccupation(?string $occupation): ?int
    {
        $key = self::normalize($occupation);
        if ($key === '') return null;

        return in_array($key, self::eligibleOccupationKeys(), true) ? 1 : null;
    }

    public static function eligibleOccupations(): array
    {
        return [self::STUDENT_OCCUPATION];
    }

    public static function defaultOccupationForDateOfBirth(?string $dateOfBirth, ?\DateTimeInterface $date = null): ?string
    {
        $student = StudentStatusService::defaultFieldsForDateOfBirth($dateOfBirth, $date);
        if (!empty($student['occupation'])) return $student['occupation'];

        return null;
    }

    public static function hasDefaultHealthInsuranceForAge(?int $age): bool
    {
        return $age !== null && $age < 18;
    }

    public static function hasDefaultHealthInsuranceForDateOfBirth(?string $dateOfBirth, ?\DateTimeInterface $date = null): bool
    {
        return (AgePolicy::ageFromDate($dateOfBirth, $date) ?? -1) >= AgePolicy::STUDENT_MIN_AGE
            && AgePolicy::isStudent($dateOfBirth, $date);
    }

    public static function defaultEligibilitySql(string $alias = 'c'): string
    {
        return '(' . StudentStatusService::studentSql($alias)
            . ' AND ' . $alias . '.date_of_birth <= DATE_SUB(CURDATE(), INTERVAL ' . AgePolicy::STUDENT_MIN_AGE . ' YEAR))';
    }

    public static function eligibleOccupationKeys(): array
    {
        return [
            'hoc sinh',
        ];
    }

    public static function indefiniteGroupKeys(): array
    {
        return [
            'nguoi cao tuoi',
            'chinh sach',
            'doi tuong chinh sach',
            'nguoi co cong',
        ];
    }

    public static function isIndefinitePolicyGroup(?string $group): bool
    {
        $key = self::normalize($group);
        if ($key === '') return false;
        foreach (self::indefiniteGroupKeys() as $policyKey) {
            if ($key === $policyKey || str_contains($key, $policyKey)) return true;
        }
        return false;
    }

    public static function isDisabilityGroup(?string $group): bool
    {
        return self::normalize($group) === 'nguoi khuyet tat';
    }

    public const STUDENT_GROUP = 'Học sinh - Sinh viên';

    public static function isStudentGroup(?string $group): bool
    {
        return in_array(self::normalize($group), ['hoc sinh', 'hoc sinh sinh vien', 'sinh vien'], true);
    }

    public static function personalIdentifier(?string $value): ?string
    {
        $value = trim((string) $value);
        return preg_match('/\A[0-9]{12}\z/', $value) === 1 ? $value : null;
    }

    public static function disabilityGroupSql(string $alias): string
    {
        return 'LOWER(TRIM(COALESCE(' . $alias . '.health_insurance_group,""))) IN ("người khuyết tật","nguoi khuyet tat")';
    }

    public static function hasIndefiniteHealthInsurance(array $row, ?\DateTimeInterface $today = null): bool
    {
        $hasInsurance = (int) ($row['has_health_insurance'] ?? $row['hasHealthInsurance'] ?? 0) === 1;
        if (!$hasInsurance) return false;
        $group = $row['health_insurance_group'] ?? $row['healthInsuranceGroup'] ?? null;
        if (self::isDisabilityGroup($group)) {
            return trim((string) ($row['health_insurance_end_date'] ?? $row['healthInsuranceEndDate'] ?? '')) === '';
        }

        $zone = new \DateTimeZone('Asia/Ho_Chi_Minh');
        $businessToday = $today
            ? \DateTimeImmutable::createFromInterface($today)->setTimezone($zone)
            : new \DateTimeImmutable('today', $zone);
        $age = AgePolicy::ageFromDate((string) ($row['date_of_birth'] ?? $row['dateOfBirth'] ?? ''), $businessToday);

        return $age !== null
            && $age >= self::DEFAULT_AGE
            && self::hasConfirmedPolicyHealthInsurance($row);
    }

    public static function hasConfirmedPolicyHealthInsurance(array $row): bool
    {
        if (array_key_exists('health_insurance_policy_confirmed', $row)) {
            return (int) $row['health_insurance_policy_confirmed'] === 1;
        }
        if (array_key_exists('healthInsurancePolicyConfirmed', $row)) {
            return (int) $row['healthInsurancePolicyConfirmed'] === 1;
        }
        return false;
    }

    public static function confirmedPolicyConditionSql(string $alias = 'c', bool $hasColumn = true): string
    {
        if (!$hasColumn) return '0=1';

        return self::enrolledConditionSql($alias, true)
            . ' AND ('
            . 'EXISTS (SELECT 1 FROM policy_alert_reviews par WHERE par.citizen_id=' . $alias . '.id AND par.alert_key="age_70" AND par.result_status="RECEIVING_HEALTH_INSURANCE" AND par.village_id=' . $alias . '.village_id)'
            . ' OR EXISTS (SELECT 1 FROM citizen_health_insurance_records chir WHERE chir.citizen_id=' . $alias . '.id AND chir.status="ACTIVE" AND chir.deleted_at IS NULL AND chir.insurance_type="POLICY" AND chir.insurance_source IN ("POLICY_RECORD","MANUAL") AND chir.village_id=' . $alias . '.village_id)'
            . ')';
    }

    public static function indefiniteConditionSql(string $alias = 'c', bool $hasColumn = true, bool $groupColumn = true): string
    {
        if (!$hasColumn) return '0=1';

        $elderly = self::enrolledConditionSql($alias, true)
            . ' AND ' . $alias . '.date_of_birth IS NOT NULL'
            . ' AND ' . AgePolicy::ageSql($alias) . ' >= ' . self::DEFAULT_AGE
            . ' AND ' . self::confirmedPolicyConditionSql($alias, true);
        if (!$groupColumn) return $elderly;
        return '((' . self::enrolledConditionSql($alias) . ' AND ' . self::disabilityGroupSql($alias)
            . ' AND ' . $alias . '.health_insurance_end_date IS NULL) OR (NOT (' . self::disabilityGroupSql($alias) . ') AND ' . $elderly . '))';
    }

    public static function enrolledConditionSql(string $alias = 'c', bool $hasColumn = true): string
    {
        return $hasColumn ? 'COALESCE(' . $alias . '.has_health_insurance,0)=1' : '0=1';
    }

    public static function missingConditionSql(string $alias = 'c', bool $hasColumn = true): string
    {
        return $hasColumn ? 'COALESCE(' . $alias . '.has_health_insurance,0)=0' : '1=1';
    }

    public static function effectiveConditionSql(string $alias = 'c', bool $hasColumn = true, bool $endDateColumn = true): string
    {
        $enrolled = self::enrolledConditionSql($alias, $hasColumn);
        return $endDateColumn
            ? '(' . $enrolled . ' AND (' . $alias . '.health_insurance_end_date IS NULL OR ' . $alias . '.health_insurance_end_date >= CURDATE()))'
            : $enrolled;
    }

    public static function expiredConditionSql(string $alias = 'c', bool $hasColumn = true, bool $endDateColumn = true): string
    {
        if (!$hasColumn || !$endDateColumn) return '0=1';
        return self::enrolledConditionSql($alias, true) . ' AND ' . $alias . '.health_insurance_end_date IS NOT NULL AND ' . $alias . '.health_insurance_end_date < CURDATE()';
    }

    public static function expiringConditionSql(string $alias = 'c', bool $hasColumn = true, bool $endDateColumn = true): string
    {
        if (!$hasColumn || !$endDateColumn) return '0=1';
        return self::enrolledConditionSql($alias, true) . ' AND ' . $alias . '.health_insurance_end_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL ' . self::EXPIRING_DAYS . ' DAY)';
    }

    // Reporting category only. Do not change the issuing source or coverage dates.
    public const SENIOR_GROUP = 'Người cao tuổi';

    public static function seniorCategorySql(string $alias): string
    {
        return "($alias.date_of_birth >= '1000-01-01' AND $alias.date_of_birth <= DATE_SUB("
            . self::businessDateSql() . ', INTERVAL ' . self::DEFAULT_AGE . ' YEAR))';
    }

    public static function businessDateSql(): string
    {
        return "DATE(UTC_TIMESTAMP() + INTERVAL 7 HOUR)";
    }

    public static function expiryDaysSql(string $alias = 'c'): string
    {
        return 'DATEDIFF(' . $alias . '.health_insurance_end_date,' . self::businessDateSql() . ')';
    }

    public static function expiryStatusCaseSql(string $alias = 'c'): string
    {
        $days = self::expiryDaysSql($alias);
        $indefinite = self::indefiniteConditionSql($alias);
        return 'CASE'
            . ' WHEN ' . $indefinite . ' THEN "' . self::EXPIRY_INDEFINITE . '"'
            . ' WHEN ' . $alias . '.health_insurance_end_date IS NULL THEN "' . self::EXPIRY_UNKNOWN . '"'
            . ' WHEN ' . $days . ' < 0 THEN "' . self::EXPIRY_EXPIRED . '"'
            . ' WHEN ' . $days . ' = 0 THEN "' . self::EXPIRY_EXPIRES_TODAY . '"'
            . ' WHEN ' . $days . ' BETWEEN 1 AND 15 THEN "' . self::EXPIRY_EXPIRING_15 . '"'
            . ' WHEN ' . $days . ' BETWEEN 16 AND 30 THEN "' . self::EXPIRY_EXPIRING_30 . '"'
            . ' ELSE "' . self::EXPIRY_NORMAL . '" END';
    }

    public static function expiryFilterConditionSql(string $filter, string $alias = 'c', bool $hasColumn = true, bool $endDateColumn = true): ?string
    {
        if (!$hasColumn || !$endDateColumn) return '0=1';
        $base = self::enrolledConditionSql($alias, true);
        $days = self::expiryDaysSql($alias);
        $notIndefinite = 'NOT (' . self::indefiniteConditionSql($alias, true, true) . ')';
        return match ($filter) {
            'expiring_30' => $base . ' AND ' . $notIndefinite . ' AND ' . $alias . '.health_insurance_end_date IS NOT NULL AND ' . $days . ' BETWEEN 1 AND 30',
            'expiring_15' => $base . ' AND ' . $notIndefinite . ' AND ' . $alias . '.health_insurance_end_date IS NOT NULL AND ' . $days . ' BETWEEN 1 AND 15',
            'expires_today' => $base . ' AND ' . $notIndefinite . ' AND ' . $alias . '.health_insurance_end_date IS NOT NULL AND ' . $days . ' = 0',
            'expired' => $base . ' AND ' . $notIndefinite . ' AND ' . $alias . '.health_insurance_end_date IS NOT NULL AND ' . $days . ' < 0',
            'unknown', 'missing_expiry' => $base . ' AND ' . $notIndefinite . ' AND ' . $alias . '.health_insurance_end_date IS NULL',
            'indefinite' => self::indefiniteConditionSql($alias, true, true),
            default => null,
        };
    }

    public static function expiryWarningForCitizen(array $row, ?\DateTimeInterface $today = null): array
    {
        if (self::hasIndefiniteHealthInsurance($row, $today)) {
            return self::expiryPayload(self::EXPIRY_INDEFINITE, null);
        }

        return self::expiryWarning($row['health_insurance_end_date'] ?? $row['healthInsuranceEndDate'] ?? null, $today);
    }

    public static function expiryWarning(?string $endDate, ?\DateTimeInterface $today = null): array
    {
        if ($endDate === null || trim($endDate) === '') {
            return self::expiryPayload(self::EXPIRY_UNKNOWN, null);
        }
        $raw = substr(trim($endDate), 0, 10);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw)) {
            return self::expiryPayload(self::EXPIRY_UNKNOWN, null);
        }
        $zone = new \DateTimeZone('Asia/Ho_Chi_Minh');
        $businessToday = $today
            ? \DateTimeImmutable::createFromInterface($today)->setTimezone($zone)
            : new \DateTimeImmutable('now', $zone);
        $businessToday = $businessToday->setTime(0, 0, 0);
        $end = \DateTimeImmutable::createFromFormat('!Y-m-d', $raw, $zone);
        if (!$end) return self::expiryPayload(self::EXPIRY_UNKNOWN, null);
        $days = (int) $businessToday->diff($end)->format('%r%a');
        $status = match (true) {
            $days < 0 => self::EXPIRY_EXPIRED,
            $days === 0 => self::EXPIRY_EXPIRES_TODAY,
            $days <= 15 => self::EXPIRY_EXPIRING_15,
            $days <= 30 => self::EXPIRY_EXPIRING_30,
            default => self::EXPIRY_NORMAL,
        };
        return self::expiryPayload($status, $days);
    }

    private static function expiryPayload(string $status, ?int $days): array
    {
        return [
            'expiry_status' => $status,
            'days_remaining' => $days,
            'expiry_label' => self::expiryLabel($status, $days),
            'expiry_level' => self::expiryLevel($status),
        ];
    }

    private static function expiryLabel(string $status, ?int $days): string
    {
        return match ($status) {
            self::EXPIRY_EXPIRING_30 => 'Sắp hết hạn',
            self::EXPIRY_EXPIRING_15 => 'Sắp hết hạn - cần xử lý',
            self::EXPIRY_EXPIRES_TODAY => 'Hết hạn hôm nay',
            self::EXPIRY_EXPIRED => 'Đã hết hạn' . ($days !== null ? ' ' . abs($days) . ' ngày' : ''),
            self::EXPIRY_UNKNOWN => 'Chưa có thông tin hạn thẻ',
            self::EXPIRY_INDEFINITE => html_entity_decode('Kh&#244;ng th&#7901;i h&#7841;n', ENT_QUOTES | ENT_HTML5, 'UTF-8'),
            default => $days !== null ? 'Còn ' . $days . ' ngày' : '',
        };
    }

    private static function expiryLevel(string $status): string
    {
        return match ($status) {
            self::EXPIRY_EXPIRING_30 => 'WARNING',
            self::EXPIRY_EXPIRING_15, self::EXPIRY_EXPIRES_TODAY => 'URGENT',
            self::EXPIRY_EXPIRED => 'CRITICAL',
            default => 'NORMAL',
        };
    }

    public static function normalize(?string $value): string
    {
        $text = mb_strtolower(trim((string) $value), 'UTF-8');
        if ($text === '') return '';
        $text = self::removeVietnameseMarks($text);
        $converted = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $text);
        if ($converted !== false) $text = $converted;
        return trim(preg_replace('/[^a-z0-9+]+/', ' ', $text) ?? $text);
    }

    private static function removeVietnameseMarks(string $value): string
    {
        $groups = [
            'a' => '&#224;&#225;&#7843;&#227;&#7841;&#259;&#7857;&#7855;&#7859;&#7861;&#7863;&#226;&#7847;&#7845;&#7849;&#7851;&#7853;',
            'd' => '&#273;',
            'e' => '&#232;&#233;&#7867;&#7869;&#7865;&#234;&#7873;&#7871;&#7875;&#7877;&#7879;',
            'i' => '&#236;&#237;&#7881;&#297;&#7883;',
            'o' => '&#242;&#243;&#7887;&#245;&#7885;&#244;&#7891;&#7889;&#7893;&#7895;&#7897;&#417;&#7901;&#7899;&#7903;&#7905;&#7907;',
            'u' => '&#249;&#250;&#7911;&#361;&#7909;&#432;&#7915;&#7913;&#7917;&#7919;&#7921;',
            'y' => '&#7923;&#253;&#7927;&#7929;&#7925;',
        ];

        foreach ($groups as $ascii => $entities) {
            $chars = preg_split('//u', html_entity_decode($entities, ENT_QUOTES | ENT_HTML5, 'UTF-8'), -1, PREG_SPLIT_NO_EMPTY) ?: [];
            if ($chars) $value = str_replace($chars, $ascii, $value);
        }

        return $value;
    }
}
