<?php

use App\Core\Database;
use App\Core\TenantContext;
use App\Models\PopulationStatistics;

policy_test('Household totals exclude inactive households, sole deceased members, and households that moved out', function (): void {
    $db = new PDO('sqlite::memory:', options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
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
        $db->exec("CREATE TABLE household_poverty_records (id INTEGER, household_id INTEGER, period_id INTEGER, status TEXT, poverty_type TEXT);
            CREATE TABLE poverty_periods (id INTEGER, status TEXT);
            INSERT INTO poverty_periods VALUES (1,'ACTIVE');
            INSERT INTO household_poverty_records VALUES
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
    } finally {
        $connection->setValue(null, $previousConnection);
        $context->setValue(null, $previousContext);
    }
});
