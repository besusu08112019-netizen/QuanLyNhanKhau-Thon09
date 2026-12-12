<?php

namespace App\Services;

use App\Core\TenantDatabaseConnection;
use App\Policies\AgePolicy;
use App\Policies\InsurancePolicy;
use Closure;
use PDO;
use Throwable;

final class TenantDashboardMetrics
{
    public function __construct(private ?Closure $connect = null)
    {
        $this->connect ??= TenantDatabaseConnection::open(...);
    }

    public function aggregate(array $tenants): array
    {
        $totals = array_fill_keys([
            'totalHouseholds', 'totalCitizens', 'totalChildren', 'totalElderly',
            'totalWorkers', 'totalPartyMembers', 'totalUsers', 'insuredCitizens',
        ], 0);
        $included = 0;
        $unavailable = [];

        foreach ($tenants as $tenant) {
            try {
                $metrics = $this->readTenant($tenant);
                foreach ($metrics as $key => $value) {
                    $totals[$key] += (int) $value;
                }
                $included++;
            } catch (Throwable $error) {
                $unavailable[] = ['code' => $tenant['code'], 'name' => $tenant['name']];
                error_log('[CONTROL_CENTER_TENANT_METRICS_UNAVAILABLE] ' . json_encode([
                    'tenant' => $tenant['code'],
                    'type' => $error::class,
                    'code' => $error->getCode(),
                ]));
            }
        }

        $population = $totals['totalCitizens'];
        $rate = $population > 0 ? round(100 * $totals['insuredCitizens'] / $population, 1) : null;
        return ($included === 0 ? array_fill_keys(array_keys($totals), null) : $totals) + [
            'healthInsuranceRate' => $rate,
            'tenantCoverage' => ['included' => $included, 'total' => count($tenants), 'unavailable' => $unavailable],
        ];
    }

    private function readTenant(array $tenant): array
    {
        $domain = (string) ($tenant['domain'] ?: $tenant['subdomain']);
        $pdo = ($this->connect)($domain, (string) $tenant['database_name']);
        $tenant['domain'] = $domain;
        $village = TenantDatabaseConnection::localVillageId($pdo, $tenant);
        $filter = "village_id = :village AND status <> 'DELETED'";
        $children = AgePolicy::childConditionSql('c');
        $elderly = AgePolicy::statisticalElderlyConditionSql('c');
        $insured = InsurancePolicy::enrolledConditionSql('c');
        $population = $pdo->prepare(
            "SELECT COUNT(*) AS totalCitizens,
                    SUM($children) AS totalChildren, SUM($elderly) AS totalElderly,
                    SUM($insured) AS insuredCitizens,
                    SUM(COALESCE(employed, 0) = 1 OR COALESCE(freelance_labor, 0) = 1
                        OR COALESCE(out_province_labor, 0) = 1 OR COALESCE(foreign_labor, 0) = 1) AS totalWorkers
             FROM citizens c WHERE $filter AND life_status = 'ALIVE'"
        );
        $population->execute(['village' => $village]);
        $populationMetrics = $population->fetch(PDO::FETCH_ASSOC);

        $partyTable = $pdo->query("SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'party_members'")->fetchColumn();
        $partyCount = $partyTable
            ? "SELECT COUNT(*) FROM party_members WHERE $filter"
            : "SELECT COUNT(*) FROM citizens WHERE $filter AND life_status = 'ALIVE' AND party_member = 1";
        $userFilter = $tenant['code'] !== '' && $tenant['code'] !== 'default' ? " AND role <> 'SUPER_ADMIN'" : '';

        return $populationMetrics + [
            'totalHouseholds' => $this->count($pdo, "SELECT COUNT(*) FROM households WHERE $filter", $village),
            'totalPartyMembers' => $this->count($pdo, $partyCount, $village),
            'totalUsers' => $this->count($pdo, "SELECT COUNT(*) FROM users WHERE $filter$userFilter", $village),
        ];
    }

    private function count(PDO $pdo, string $sql, int $village): int
    {
        $statement = $pdo->prepare($sql);
        $statement->execute(['village' => $village]);
        return (int) $statement->fetchColumn();
    }
}
