<?php

define('BASE_PATH', dirname(__DIR__));
require BASE_PATH . '/app/Core/Autoloader.php';
\App\Core\Autoloader::register();

use App\Services\TenantDashboardMetrics;

final class MetricsFixture extends PDO
{
    public function __construct(int $id, string $code, bool $partyTable)
    {
        parent::__construct('sqlite::memory:');
        $this->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->sqliteCreateFunction('CURDATE', static fn() => '2026-12-12');
        $this->sqliteCreateFunction('TIMESTAMPDIFF', static fn($unit, $start, $end) =>
            $start === null ? null : (new DateTimeImmutable($start))->diff(new DateTimeImmutable($end))->y);
        $this->sqliteCreateFunction('DATABASE', static fn() => 'tenant');
        $this->exec("ATTACH DATABASE ':memory:' AS INFORMATION_SCHEMA");
        $this->exec('CREATE TABLE INFORMATION_SCHEMA.TABLES (TABLE_SCHEMA TEXT, TABLE_NAME TEXT)');
        $this->exec('CREATE TABLE villages (id INT, code TEXT, domain TEXT)');
        $this->exec('CREATE TABLE households (village_id INT, status TEXT)');
        $this->exec('CREATE TABLE users (village_id INT, status TEXT, role TEXT)');
        $this->exec('CREATE TABLE citizens (village_id INT, status TEXT, life_status TEXT, date_of_birth TEXT,
            has_health_insurance INT, employed INT, freelance_labor INT, out_province_labor INT,
            foreign_labor INT, party_member INT)');
        $this->exec("INSERT INTO villages VALUES ($id, '$code', '$code.example.test'), (999, 'other', 'other.example.test')");
        $this->exec("INSERT INTO households VALUES ($id, 'ACTIVE'), ($id, 'DELETED'), (999, 'ACTIVE')");
        $this->exec("INSERT INTO users VALUES ($id, 'ACTIVE', 'STAFF'), ($id, 'ACTIVE', 'SUPER_ADMIN'), (999, 'ACTIVE', 'STAFF')");
        $this->exec("INSERT INTO citizens VALUES
            ($id, 'ACTIVE', 'ALIVE', '1950-05-01', 1, 1, 0, 0, 0, 1),
            ($id, 'ACTIVE', 'DEAD', '1940-01-01', 1, 1, 0, 0, 0, 1),
            (999, 'ACTIVE', 'ALIVE', '1950-05-01', 1, 1, 0, 0, 0, 1)");
        if ($partyTable) {
            $this->exec("INSERT INTO INFORMATION_SCHEMA.TABLES VALUES ('tenant', 'party_members')");
            $this->exec('CREATE TABLE party_members (village_id INT, status TEXT)');
            $this->exec("INSERT INTO party_members VALUES ($id, 'ACTIVE'), (999, 'ACTIVE')");
            $this->exec("INSERT INTO citizens VALUES
                ($id, 'ACTIVE', 'ALIVE', '2020-01-01', 0, 0, 0, 0, 0, 0),
                ($id, 'ACTIVE', 'ALIVE', '2000-01-01', 0, 0, 1, 1, 0, 0)");
        }
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return parent::prepare(str_replace('TIMESTAMPDIFF(YEAR,', "TIMESTAMPDIFF('YEAR',", $query), $options);
    }
}

$first = new MetricsFixture(11, 'first', true);
$second = new MetricsFixture(27, 'second', false);
$metrics = new TenantDashboardMetrics(static fn($domain) => match ($domain) {
    'first.example.test' => $first,
    'second.example.test' => $second,
    default => throw new RuntimeException('Fixture connection unavailable'),
});
$tenants = array_map(static fn($code) => [
    'code' => $code, 'name' => ucfirst($code), 'domain' => "$code.example.test",
    'subdomain' => '', 'database_name' => $code,
], ['first', 'second', 'third']);
$result = $metrics->aggregate($tenants);
$expected = [
    'totalHouseholds' => 2, 'totalCitizens' => 4, 'totalChildren' => 1, 'totalElderly' => 2,
    'totalWorkers' => 3, 'totalPartyMembers' => 2, 'totalUsers' => 2, 'insuredCitizens' => 2,
    'healthInsuranceRate' => 50.0,
    'tenantCoverage' => ['included' => 2, 'total' => 3, 'unavailable' => [['code' => 'third', 'name' => 'Third']]],
];
if ($result !== $expected) {
    throw new RuntimeException('Tenant aggregation differs: ' . json_encode($result));
}
$failed = $metrics->aggregate([$tenants[2]]);
if ($failed['totalHouseholds'] !== null || $failed['healthInsuranceRate'] !== null || $failed['tenantCoverage']['included'] !== 0) {
    throw new RuntimeException('Unavailable totals must be distinguishable from zero.');
}
echo "Control Center tenant metrics passed.\n";
