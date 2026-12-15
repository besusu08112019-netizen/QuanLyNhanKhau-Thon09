<?php

use App\Core\Database;
use App\Core\TenantContext;
use App\Models\PopulationStatistics;

policy_test('Household totals exclude inactive households, sole deceased members, and households that moved out', function (): void {
    $db = new class('sqlite::memory:', options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]) extends PDO {
        public function prepare(string $query, array $options = []): PDOStatement|false
        {
            return parent::prepare(str_replace(' FOR UPDATE', '', $query), $options);
        }
    };
    $db->sqliteCreateFunction('DATABASE', static fn() => 'household_policy_fixture');
    $db->exec("
        ATTACH DATABASE ':memory:' AS INFORMATION_SCHEMA;
        CREATE TABLE INFORMATION_SCHEMA.COLUMNS (TABLE_SCHEMA TEXT, TABLE_NAME TEXT, COLUMN_NAME TEXT);
        CREATE TABLE households (id INTEGER PRIMARY KEY, village_id INTEGER, status TEXT);
        CREATE TABLE citizens (id INTEGER PRIMARY KEY, village_id INTEGER, household_id INTEGER, life_status TEXT, status TEXT);
        INSERT INTO households VALUES (1,1,'ACTIVE'), (2,1,'ACTIVE'), (3,1,'ACTIVE'),
            (4,1,'ACTIVE'), (5,1,'ENDED'), (6,2,'ACTIVE'), (7,1,'DELETED');
        INSERT INTO citizens VALUES
            (1,1,1,'DECEASED','ACTIVE'), (2,1,2,'ALIVE','ACTIVE'),
            (3,1,3,'DECEASED','ACTIVE'), (4,1,3,'ALIVE','ACTIVE'),
            (5,1,5,'ALIVE','ACTIVE'), (6,2,6,'ALIVE','ACTIVE'),
            (7,1,7,'ALIVE','ACTIVE'), (8,2,1,'ALIVE','ACTIVE'),
            (9,1,1,'ALIVE','DELETED');
        ALTER TABLE citizens ADD residency_status TEXT;
        ALTER TABLE citizens ADD presence_status TEXT;
        INSERT INTO households VALUES (8,1,'ACTIVE'), (9,1,'ACTIVE'), (10,1,'ACTIVE'), (11,1,'ACTIVE'), (12,1,'ACTIVE');
        INSERT INTO citizens VALUES
            (10,1,8,'ALIVE','ACTIVE','TRANSFERRED_OUT','AT_HOME'),
            (11,1,9,'ALIVE','ACTIVE','PERMANENT','MOVED_OUT'),
            (12,1,9,'ALIVE','ACTIVE','TRANSFERRED_OUT','AT_HOME'),
            (13,1,10,'ALIVE','ACTIVE','PERMANENT','MOVED_OUT'),
            (14,1,10,'ALIVE','ACTIVE','PERMANENT','AWAY'),
            (15,1,11,'ALIVE','ACTIVE','PERMANENT','AWAY'),
            (16,1,12,'ALIVE','DELETED','TRANSFERRED_OUT','AT_HOME'),
            (17,2,8,'ALIVE','ACTIVE','PERMANENT','AT_HOME');
    ");
    $metadata = $db->prepare("INSERT INTO INFORMATION_SCHEMA.COLUMNS VALUES ('household_policy_fixture', ?, ?)");
    foreach (['households', 'citizens'] as $table) {
        foreach ($db->query("PRAGMA table_info($table)") as $column) {
            $metadata->execute([$table, $column['name']]);
        }
    }

    $connection = new ReflectionProperty(Database::class, 'pdo');
    $context = new ReflectionProperty(TenantContext::class, 'current');
    $previousConnection = $connection->getValue();
    $previousContext = $context->getValue();
    try {
        $connection->setValue(null, $db);
        $context->setValue(null, ['id' => 1]);
        $statistics = new PopulationStatistics();
        $current = $statistics->householdCondition('h');
        $historical = $statistics->historicalHouseholdCondition('h');
        $query = static fn(string $condition): array => array_map('intval', $db->query(
            "SELECT h.id FROM households h WHERE $condition ORDER BY h.id"
        )->fetchAll(PDO::FETCH_COLUMN));
        policy_assert_same([2, 3, 4, 10, 11, 12], $query($current), 'Remove one-person and multi-person departed households while retaining households with temporary absences or pending review.');
        policy_assert_same([8, 9], $query($historical . ' AND (' . $statistics->allMembersMovedOutCondition('h') . ')'), 'The moved-out filter identifies those households in history.');
        policy_assert_same([1, 2, 3, 4, 5, 8, 9, 10, 11, 12], $query($historical), 'Retain non-deleted household history in its tenant.');
        $db->exec("CREATE TABLE household_poverty_records (id INTEGER, household_id INTEGER, period_id INTEGER, status TEXT, poverty_type TEXT,
                village_id INTEGER DEFAULT 1, effective_from TEXT, effective_to TEXT);
            CREATE TABLE poverty_periods (id INTEGER, status TEXT, village_id INTEGER, start_date TEXT, end_date TEXT);
            INSERT INTO INFORMATION_SCHEMA.COLUMNS VALUES ('household_policy_fixture','poverty_periods','village_id');
            INSERT INTO poverty_periods VALUES (1,'ACTIVE',1,'2026-01-01','2026-12-31');
            INSERT INTO household_poverty_records (id,household_id,period_id,status,poverty_type) VALUES
              (1,8,1,'ACTIVE','POOR'),(2,9,1,'ENDED','NEAR_POOR'),(3,10,1,'ACTIVE','MEDIUM');");
        $poverty = new \App\Models\HouseholdPoverty();
        $whereMethod = new ReflectionMethod($poverty, 'recordWhere');
        [$povertyWhere, $povertyParams] = $whereMethod->invoke($poverty, [], false);
        $queryPoverty = $db->prepare("SELECT hpr.id FROM household_poverty_records hpr JOIN households h ON h.id=hpr.household_id
            JOIN poverty_periods pp ON pp.id=hpr.period_id $povertyWhere ORDER BY hpr.id");
        $queryPoverty->execute($povertyParams);
        $ids = $queryPoverty->fetchAll(PDO::FETCH_COLUMN);
        policy_assert_same([2, 3], array_map('intval', $ids), 'Poverty lists and KPI counts omit active records for fully departed households and retain ended history.');
        $db->exec("UPDATE citizens SET presence_status='AT_HOME' WHERE id=11");
        policy_assert_same([2, 3, 4, 9, 10, 11, 12], $query($current), 'A returning resident restores the household to the current count.');
        $db->exec("INSERT INTO poverty_periods VALUES
                (2,'PREPARING',1,'2027-01-01','2027-12-31'),
                (3,'PREPARING',1,'2028-01-01','2028-12-31'),
                (4,'PREPARING',2,'2027-01-01','2027-12-31');
            INSERT INTO household_poverty_records VALUES
                (4,10,2,'PREPARING','POOR',1,'2027-01-01',NULL),
                (5,11,2,'PREPARING','POOR',1,'2027-02-01',NULL),
                (6,10,4,'PREPARING','POOR',2,'2027-01-01',NULL);");
        $periodStatuses = static fn(): array => $db->query('SELECT status FROM poverty_periods ORDER BY id')->fetchAll(PDO::FETCH_COLUMN);
        $poverty->synchronizePeriods(new DateTimeImmutable('2026-12-31'));
        policy_assert_same(['ACTIVE','PREPARING','PREPARING','PREPARING'], $periodStatuses(), 'Preparation does not close the current period.');
        $recordStatuses = static fn(): array => $db->query('SELECT status FROM household_poverty_records WHERE id>=4 ORDER BY id')->fetchAll(PDO::FETCH_COLUMN);
        policy_assert_same(['PREPARING','PREPARING','PREPARING'], $recordStatuses(), 'Future households remain prepared.');
        $poverty->synchronizePeriods(new DateTimeImmutable('2027-01-01'));
        $poverty->synchronizePeriods(new DateTimeImmutable('2027-01-01'));
        policy_assert_same(['ENDED','ACTIVE','PREPARING','PREPARING'], $periodStatuses(), 'Rollover activates the new period once and respects tenant scope.');
        policy_assert_same(['ACTIVE','PREPARING','PREPARING'], $recordStatuses(), 'Only households whose effective date has arrived in the active tenant are activated.');
        $guard = new ReflectionMethod($poverty, 'assertNewHouseholdPeriod');
        $db->beginTransaction();
        try {
            foreach ([[10, 1], [10, 2], [11, 2]] as [$householdId, $periodId]) {
                $blocked = false;
                try {
                    $guard->invoke($poverty, $householdId, $periodId);
                } catch (DomainException $error) {
                    $blocked = str_contains($error->getMessage(), 'sửa bản ghi hiện có');
                }
                policy_assert_true($blocked, 'An existing record blocks creating another in the same period.');
            }
            $guard->invoke($poverty, 10, 3);
        } finally {
            $db->rollBack();
        }
    } finally {
        $connection->setValue(null, $previousConnection);
        $context->setValue(null, $previousContext);
    }
});
