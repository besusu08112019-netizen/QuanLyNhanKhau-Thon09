<?php

use App\Core\Database;
use App\Core\TenantContext;
use App\Services\PopulationCodeSequence;

policy_test('Resident codes continue the largest suffix in each village legacy sequence', function (): void {
    $db = new class('sqlite::memory:', options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]) extends PDO {
        public function prepare(string $query, array $options = []): PDOStatement|false
        {
            return parent::prepare(str_replace(' FOR UPDATE', '', $query), $options);
        }
    };
    $db->sqliteCreateFunction('DATABASE', static fn() => 'code_sequence_fixture');
    $db->exec("
        ATTACH DATABASE ':memory:' AS INFORMATION_SCHEMA;
        CREATE TABLE INFORMATION_SCHEMA.COLUMNS (TABLE_SCHEMA TEXT, TABLE_NAME TEXT, COLUMN_NAME TEXT);
        INSERT INTO INFORMATION_SCHEMA.COLUMNS VALUES ('code_sequence_fixture','households','village_id'), ('code_sequence_fixture','citizens','village_id');
        CREATE TABLE villages (id INTEGER PRIMARY KEY);
        CREATE TABLE households (id INTEGER PRIMARY KEY, village_id INTEGER, household_code TEXT, status TEXT, UNIQUE(village_id,household_code));
        CREATE TABLE citizens (id INTEGER PRIMARY KEY, village_id INTEGER, citizen_code TEXT, UNIQUE(village_id,citizen_code));
        INSERT INTO villages VALUES (9),(1),(3);
        INSERT INTO households VALUES (1,9,'H09-0784','DELETED'),(2,9,'H09-0180','ACTIVE'),
            (3,1,'H01-0099','ACTIVE'),(4,1,'H01-1000','ACTIVE');
        INSERT INTO citizens VALUES (1,9,'TENANT-NK02637'),(2,9,'NK02235'),(3,9,'NK00002'),
            (4,1,'01-NK00009'),(5,1,'01-NK00299');
    ");
    $database = new ReflectionProperty(Database::class, 'pdo');
    $context = new ReflectionProperty(TenantContext::class, 'current');
    $previousDb = $database->getValue();
    $previousContext = $context->getValue();
    try {
        $database->setValue(null, $db);
        $context->setValue(null, ['id' => 9, 'code' => 'thon09']);
        $db->beginTransaction();
        $sequence = new PopulationCodeSequence();
        policy_assert_same('H09-0785', $sequence->nextHouseholdCode(), 'Deleted codes reserve their positions and gaps are not reused.');
        policy_assert_same('NK02638', $sequence->nextCitizenCode(), 'The old prefix continues after the latest temporary-prefix number.');
        $db->exec("INSERT INTO citizens VALUES (6,9,'NK02638')");
        policy_assert_same('NK02639', $sequence->nextCitizenCode(), 'The next creation observes the newly inserted code.');
        $db->rollBack();
        $db->beginTransaction();
        $context->setValue(null, ['id' => 1, 'code' => 'thon01']);
        policy_assert_same('H01-1001', $sequence->nextHouseholdCode(), 'A different village keeps its own household series.');
        policy_assert_same('01-NK00300', $sequence->nextCitizenCode(), 'Carry over trailing nines without changing the prefix or padding.');
        $context->setValue(null, ['id' => 3, 'code' => 'thon03']);
        policy_assert_same('H03-0001', $sequence->nextHouseholdCode(), 'Start an empty village with its old-style household prefix.');
        policy_assert_same('03-NK00001', $sequence->nextCitizenCode(), 'Start an empty village with its old-style resident prefix.');
        $db->rollBack();
    } finally {
        if ($db->inTransaction()) $db->rollBack();
        $database->setValue(null, $previousDb);
        $context->setValue(null, $previousContext);
    }
});
