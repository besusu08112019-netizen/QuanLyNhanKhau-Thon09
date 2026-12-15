<?php

use App\Core\Database;
use App\Core\TenantContext;
use App\Services\HealthInsuranceEligibilityService as Eligibility;

policy_test('The citizen form accepts Vietnamese and ISO insurance dates', function (): void {
    $model = new ReflectionClass(\App\Models\Citizen::class);
    $parse = $model->getMethod('nullableDateWithMessage');
    $citizen = $model->newInstanceWithoutConstructor();
    foreach (['01/01/2026' => '2026-01-01', '31/12/2026' => '2026-12-31',
        '29/2/2028' => '2028-02-29', '2026-12-31' => '2026-12-31', '' => null] as $input => $expected) {
        policy_assert_same($expected, $parse->invoke($citizen, $input, 'Ngày không hợp lệ'), $input);
    }
    foreach (['31/02/2026', '2026-02-29'] as $invalid) {
        $rejected = false;
        try {
            $parse->invoke($citizen, $invalid, 'Ngày không hợp lệ');
        } catch (\RuntimeException) {
            $rejected = true;
        }
        policy_assert_same(true, $rejected, $invalid);
    }
});

policy_test('Student BHYT uses the school year at January 1 for the full insurance year', function (): void {
    $birthday = '2008-02-15';
    foreach (['2026-01-01', '2026-08-01', '2026-12-31'] as $day) {
        policy_assert_same(Eligibility::TYPE_STUDENT, Eligibility::classify($birthday, true, new DateTimeImmutable($day))['type'], $day);
    }
    policy_assert_same(null, Eligibility::classify($birthday, false, new DateTimeImmutable('2027-01-01'))['type'], 'Graduates have no next student period');
    policy_assert_same(Eligibility::TYPE_MEDIUM_HOUSEHOLD, Eligibility::classify($birthday, true, new DateTimeImmutable('2027-01-01'))['type'], 'Existing other eligibility still applies');
    policy_assert_same(Eligibility::TYPE_STUDENT, Eligibility::classify('2009-02-15', false, new DateTimeImmutable('2027-01-01'))['type'], 'Continuing students are eligible for another calendar year');
    policy_assert_same(null, Eligibility::classify('2024-01-01', false, new DateTimeImmutable('2026-12-14'))['type'], 'Children below six do not get student insurance.');
    policy_assert_same('2026-09-10', Eligibility::classify('2020-09-10', false, new DateTimeImmutable('2026-09-10'))['effective_from'], 'A pupil entering during the year starts no earlier than age six and the school year.');
});

policy_test('Student BHYT keeps the graduation-year expiry and renews continuing students on synchronization', function (): void {
    $db = new class('sqlite::memory:', options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]) extends PDO {
        public function prepare(string $query, array $options = []): PDOStatement|false
        {
            return parent::prepare(str_replace(
                ['DATE_SUB(DATE(UTC_TIMESTAMP() + INTERVAL 7 HOUR), INTERVAL 70 YEAR)', ' FOR UPDATE', 'DATE(UTC_TIMESTAMP() + INTERVAL 7 HOUR)', 'DATE_SUB(CURDATE(), INTERVAL 6 YEAR)'],
                ["DATE(CURDATE(), '-70 years')", '', 'CURDATE()', "DATE(CURDATE(), '-6 years')"], $query), $options);
        }
    };
    $clock = '2026-08-01';
    $db->sqliteCreateFunction('DATABASE', static fn() => 'fixture');
    $db->sqliteCreateFunction('CURDATE', static function () use (&$clock) { return $clock; });
    $seniorSql = \App\Policies\InsurancePolicy::seniorCategorySql('c');
    $seniorStmt = $db->prepare("SELECT CASE WHEN $seniorSql THEN 1 ELSE 0 END FROM (SELECT :dob AS date_of_birth) c");
    foreach (['1956-08-02'=>0, '1956-08-01'=>1, '1956-07-31'=>1, '0000-00-00'=>0] as $dob=>$expected) {
        $seniorStmt->execute(['dob'=>$dob]);
        policy_assert_same($expected, (int)$seniorStmt->fetchColumn(), 'Senior group starts on the 70th birthday.');
        $seniorStmt->closeCursor();
    }
    $db->sqliteCreateFunction('YEAR', static fn($date) => (int) substr($date, 0, 4));
    $db->sqliteCreateFunction('MONTH', static fn($date) => (int) substr($date, 5, 2));
    $db->sqliteCreateFunction('regexp', static fn($pattern, $value) => preg_match('~' . $pattern . '~D', (string) $value) === 1);
    $db->exec("
        ATTACH DATABASE ':memory:' AS INFORMATION_SCHEMA;
        CREATE TABLE INFORMATION_SCHEMA.COLUMNS (TABLE_SCHEMA TEXT, TABLE_NAME TEXT, COLUMN_NAME TEXT);
        CREATE TABLE INFORMATION_SCHEMA.TABLES (TABLE_SCHEMA TEXT, TABLE_NAME TEXT);
        INSERT INTO INFORMATION_SCHEMA.TABLES VALUES ('fixture','citizen_health_insurance_records');
        CREATE TABLE households (id INTEGER PRIMARY KEY, village_id INTEGER, status TEXT);
        CREATE TABLE policy_subject_types (id INT, village_id INT, code TEXT, is_active INT, deleted_at TEXT);
        CREATE TABLE citizen_policy_records (id INT, village_id INT, citizen_id INT, policy_type_id INT, status TEXT, deleted_at TEXT, benefit_start_date TEXT, benefit_end_date TEXT);
        CREATE TABLE household_poverty_records (id INTEGER PRIMARY KEY, village_id INTEGER, household_id INTEGER, poverty_type TEXT, status TEXT, deleted_at TEXT, effective_from TEXT, effective_to TEXT);
        CREATE TABLE citizens (id INTEGER PRIMARY KEY, village_id INTEGER, household_id INTEGER, date_of_birth TEXT, status TEXT, has_health_insurance INTEGER, health_insurance_group TEXT, health_insurance_start_date TEXT, health_insurance_end_date TEXT, health_insurance_number TEXT, health_insurance_facility TEXT, updated_by INTEGER);
        CREATE TABLE citizen_health_insurance_records (id INTEGER PRIMARY KEY, village_id INTEGER, citizen_id INTEGER, household_id INTEGER, insurance_type TEXT, insurance_source TEXT, insurance_year INTEGER, effective_from TEXT, effective_to TEXT, status TEXT, deleted_at TEXT, legacy_snapshot_json TEXT, note TEXT, created_by INTEGER, updated_by INTEGER);
        CREATE TABLE citizen_health_insurance_change_logs (id INTEGER PRIMARY KEY, village_id INTEGER, record_id INTEGER, citizen_id INTEGER, household_id INTEGER, action TEXT, before_json TEXT, after_json TEXT, actor_user_id INTEGER, ip_address TEXT, user_agent TEXT);
        INSERT INTO households VALUES (1,1,'ACTIVE');
        INSERT INTO citizens VALUES
            (1,1,1,'2008-02-15','ACTIVE',0,NULL,NULL,NULL,NULL,NULL,NULL),
            (2,1,1,'2009-02-15','ACTIVE',1,'hoc sinh','2026-01-01',NULL,NULL,NULL,NULL),
            (3,1,1,'2009-02-15','ACTIVE',1,'hoc sinh','2026-01-01','2026-11-30','recorded-card',NULL,NULL);
        INSERT INTO citizen_health_insurance_records (village_id,citizen_id,household_id,insurance_type,insurance_source,insurance_year,effective_from,status)
            VALUES (1,2,1,'STUDENT','AGE_RULE',2026,'2026-01-01','ACTIVE');
    ");
    $db->exec("ALTER TABLE citizens ADD occupation TEXT;
        ALTER TABLE citizens ADD identity_number TEXT;
        UPDATE citizens SET identity_number='012345678901' WHERE id IN (2,3);");
    $metadata = $db->prepare("INSERT INTO INFORMATION_SCHEMA.COLUMNS VALUES ('fixture', ?, ?)");
    foreach (['policy_subject_types', 'citizen_policy_records', 'households', 'household_poverty_records', 'citizens', 'citizen_health_insurance_records', 'citizen_health_insurance_change_logs'] as $table) {
        foreach ($db->query("PRAGMA table_info($table)") as $column) $metadata->execute([$table, $column['name']]);
    }
    $database = new ReflectionProperty(Database::class, 'pdo');
    $tenant = new ReflectionProperty(TenantContext::class, 'current');
    $previousDatabase = $database->getValue();
    $previousTenant = $tenant->getValue();
    $database->setValue(null, $db);
    $tenant->setValue(null, ['id' => 1]);

    try {
        $service = new Eligibility();
        $sync = static function () use ($service, &$clock): void {
            foreach ([1, 2, 3] as $id) $service->synchronizeCitizen($id, 7, new DateTimeImmutable($clock));
        };
        $expiryDates = static fn() => $db->query('SELECT health_insurance_end_date FROM citizens ORDER BY id')->fetchAll(PDO::FETCH_COLUMN);
        $sync();
        policy_assert_same(['2026-12-31', '2026-12-31', '2026-11-30'], $expiryDates(), 'Keep the school insurance date and any explicit date already entered.');
        policy_assert_same(\App\Policies\InsurancePolicy::STUDENT_GROUP, $db->query('SELECT health_insurance_group FROM citizens WHERE id=3')->fetchColumn(), 'The recorded group matches the citizen form even when the date was set explicitly.');
        $clock = '2027-01-01';
        $service->synchronizeStudentCards(new DateTimeImmutable($clock));
        $service->synchronizeStudentCards(new DateTimeImmutable($clock));
        policy_assert_same(['2026-12-31', '2027-12-31', '2026-11-30'], $expiryDates(), 'Only continuing students get the next default December 31.');
        policy_assert_same('2027-01-01', $db->query('SELECT health_insurance_start_date FROM citizens WHERE id=2')->fetchColumn(), 'An annual renewal starts on January 1.');
        policy_assert_same(7, (int) $db->query('SELECT updated_by FROM citizens WHERE id=2')->fetchColumn(), 'An automated renewal preserves the last human editor.');
        policy_assert_same(null, $db->query('SELECT created_by FROM citizen_health_insurance_records WHERE citizen_id=2 AND insurance_year=2027')->fetchColumn(), 'An automated renewal uses no foreign-key actor.');
        $renewed = $db->query('SELECT citizen_id FROM citizen_health_insurance_records WHERE insurance_year=2027 ORDER BY citizen_id')->fetchAll(PDO::FETCH_COLUMN);
        policy_assert_same([2, 3], $renewed, 'Retry creates no duplicates, and the graduate receives no new student record.');
        $period = $service->recordHouseholdCard(1, 1, 2026, 'MEDIUM', true, 7);
        policy_assert_same('2027-01-01', $period['health_insurance_start_date'], 'Purchase begins next January.');
        policy_assert_same('2027-12-31', $period['health_insurance_end_date'], 'Purchase ends next December.');
        policy_assert_same(Eligibility::MEDIUM_PURCHASE_FACILITY, $period['health_insurance_facility'], 'The purchase has the registration facility.');
        $service->recordHouseholdCard(1, 1, 2026, 'MEDIUM', true, 7);
        $count = $db->query("SELECT COUNT(*) FROM citizen_health_insurance_records WHERE citizen_id=1 AND insurance_source='HOUSEHOLD_MEDIUM_PURCHASE'")->fetchColumn();
        policy_assert_same(1, (int) $count, 'Retries do not duplicate the purchased period.');
        policy_assert_same('2026-12-31', $expiryDates()[0], 'A future purchase leaves the previous card date intact.');
        $futurePurchaseYear = (int)(new DateTimeImmutable('today'))->format('Y') + 1;
        $futurePeriod = $service->recordHouseholdCard(2, 1, $futurePurchaseYear, 'MEDIUM', true, 7);
        policy_assert_same([$futurePeriod], $service->householdCardPeriods(2), 'A purchased future period appears in the profile.');
        $service->recordHouseholdCard(2, 1, $futurePurchaseYear, 'MEDIUM', false, 7);
        policy_assert_same([], $service->householdCardPeriods(2), 'Correcting the purchase cancels only the linked future period.');
        policy_assert_same('2027-12-31', $expiryDates()[1], 'Cancelling a future purchase leaves the previous card intact.');
        $poor = $service->recordHouseholdCard(2, 1, $futurePurchaseYear, 'POOR', true, 7);
        policy_assert_same('Hộ nghèo', $poor['health_insurance_group'], 'The issued card carries the poor household group.');
        $nearPoor = $service->recordHouseholdCard(2, 1, $futurePurchaseYear, 'NEAR_POOR', true, 7);
        policy_assert_same('Hộ cận nghèo', $nearPoor['health_insurance_group'], 'The issued card carries the near-poor household group.');
        policy_assert_same([$nearPoor], $service->householdCardPeriods(2), 'Correcting the pending category replaces only its linked period.');
        $db->exec("INSERT INTO policy_subject_types VALUES (1,1,'DISABLED_PERSON',1,NULL);
            INSERT INTO citizen_policy_records VALUES (1,1,1,1,'ACTIVE',NULL,'2026-01-01',NULL),
            (2,1,2,1,'PAUSED',NULL,'2026-01-01',NULL);
            UPDATE citizens SET has_health_insurance=1,health_insurance_group='nguoi khuyet tat',health_insurance_end_date='2026-12-31' WHERE id IN (1,2,3);");
        $renewalDate = new DateTimeImmutable('2027-01-01');
        policy_assert_same(1, $service->renewDisabilityCards($renewalDate), 'Only a confirmed card with an active disability policy renews.');
        policy_assert_same(0, $service->renewDisabilityCards($renewalDate), 'Retry does not duplicate the annual period.');
        policy_assert_same(['2027-12-31', '2026-12-31', '2026-12-31'], $expiryDates(), 'Paused or unlinked policies keep their existing dates.');
        policy_assert_same(1, (int)$db->query("SELECT COUNT(*) FROM citizen_health_insurance_records WHERE insurance_source='DISABILITY_ANNUAL' AND effective_from='2027-01-01' AND effective_to='2027-12-31'")->fetchColumn(), 'The new cycle is recorded for review.');
        $db->exec("UPDATE citizen_policy_records SET status='ACTIVE' WHERE citizen_id=2;
            UPDATE citizens SET has_health_insurance=0,health_insurance_group=NULL,health_insurance_start_date=NULL,
                health_insurance_end_date=NULL,health_insurance_number='existing-number',health_insurance_facility='existing-facility' WHERE id=2;");
        $date = new DateTimeImmutable('2027-05-20');
        $db->beginTransaction();
        policy_assert_same(1, $service->renewDisabilityCards($date, 2), 'A policy save initializes BHYT for the selected person.');
        $db->rollBack();
        policy_assert_same(0, (int) $db->query('SELECT has_health_insurance FROM citizens WHERE id=2')->fetchColumn(), 'The insurance update rolls back with the policy save.');
        $service->renewDisabilityCards($date, 2);
        $service->renewDisabilityCards($date, 2);
        $sync();
        $saved = $db->query('SELECT * FROM citizens WHERE id=2')->fetch();
        policy_assert_same(\App\Policies\InsurancePolicy::DISABILITY_GROUP, $saved['health_insurance_group'], 'The disability group stays in the citizen record.');
        policy_assert_same('2027-05-20', $saved['health_insurance_start_date'], 'Initial period starts on synchronization day.');
        policy_assert_same('2027-12-31', $saved['health_insurance_end_date'], 'Initial period ends on December 31.');
        policy_assert_same('012345678901', $saved['health_insurance_number'], 'The personal identifier replaces the older card number.');
        policy_assert_same('existing-facility', $saved['health_insurance_facility'], 'The known facility stays on file.');
        policy_assert_same(1, (int) $db->query("SELECT COUNT(*) FROM citizen_health_insurance_records WHERE citizen_id=2 AND insurance_source='DISABILITY_ANNUAL'")->fetchColumn(), 'Saving again does not duplicate the period.');
        $db->exec("INSERT INTO citizen_policy_records VALUES (3,1,3,1,'ACTIVE',NULL,'2026-08-06',NULL);
            UPDATE citizens SET has_health_insurance=1, health_insurance_group=NULL,
                health_insurance_start_date='2027-02-06', health_insurance_end_date=NULL, health_insurance_number=NULL WHERE id=3;");
        policy_assert_same(1, $service->renewDisabilityCards($date), 'The scheduled job backfills an older policy without another save.');
        $backfilled = $db->query('SELECT * FROM citizens WHERE id=3')->fetch();
        policy_assert_same(\App\Policies\InsurancePolicy::DISABILITY_GROUP, $backfilled['health_insurance_group'], 'A blank legacy group is populated.');
        policy_assert_same('2027-02-06', $backfilled['health_insurance_start_date'], 'An existing start date within the same year is preserved.');
        policy_assert_same('2027-12-31', $backfilled['health_insurance_end_date'], 'The backfilled card expires at year-end.');
        policy_assert_same('012345678901', $backfilled['health_insurance_number'], 'A blank number uses the personal identifier and preserves leading zeros.');
        policy_assert_same(0, $service->renewDisabilityCards($date), 'Scheduled retries do not duplicate a backfill.');
        $db->exec("UPDATE citizens SET identity_number='123456789012',health_insurance_number='foreign-card',village_id=2 WHERE id=3;
            UPDATE citizens SET identity_number='123456789',health_insurance_number='legacy-without-cccd' WHERE id=1;
            UPDATE citizens SET health_insurance_number='old-card' WHERE id=2;");
        $service->syncInsuranceNumbersFromCitizenIdentifiers();
        $numbers = $db->query('SELECT health_insurance_number FROM citizens ORDER BY id')->fetchAll(PDO::FETCH_COLUMN);
        policy_assert_same(['legacy-without-cccd', '012345678901', 'foreign-card'], $numbers, 'Bulk sync replaces older numbers only for enrolled residents with a 12-digit ID in the current tenant.');
        foreach (['MEDIUM' => Eligibility::TYPE_MEDIUM_HOUSEHOLD, 'POOR' => Eligibility::TYPE_POOR_HOUSEHOLD,
            'NEAR_POOR' => Eligibility::TYPE_NEAR_POOR_HOUSEHOLD] as $householdType => $insuranceType) {
            $currentPeriod = $db->prepare("INSERT INTO citizen_health_insurance_records
                (village_id,citizen_id,household_id,insurance_type,insurance_source,insurance_year,effective_from,status)
                VALUES (1,1,9,:type,:source,2027,'2027-01-01','ACTIVE')");
            $currentPeriod->execute(['type' => $insuranceType, 'source' => $householdType === 'MEDIUM' ? Eligibility::SOURCE_HOUSEHOLD_MEDIUM : Eligibility::SOURCE_MEDIUM_PURCHASE]);
            $id = (int) $db->lastInsertId();
            $service->recordHouseholdCard(1, 9, 2027, $householdType, true, 7);
            policy_assert_same(1, $service->endHouseholdCardCoverage(9, $householdType, 2027, 7), 'Only the following year is cancelled.');
            $row = $db->query("SELECT status,effective_to FROM citizen_health_insurance_records WHERE id=$id")->fetch();
            policy_assert_same(['status' => 'ACTIVE', 'effective_to' => '2027-12-31'], $row, 'The current period remains valid through December 31.');
            policy_assert_same(0, $service->endHouseholdCardCoverage(9, $householdType, 2027, 7), 'Closing again is idempotent.');
        }
        $db->exec("INSERT INTO citizens (id,village_id,household_id,date_of_birth,status,has_health_insurance,occupation,health_insurance_group)
            VALUES (4,1,1,'2009-09-14','ACTIVE',0,'hoc sinh',NULL),
                   (5,1,1,'2009-09-14','ACTIVE',1,'hoc sinh','Ho gia dinh'),
                   (6,1,1,'2008-09-14','ACTIVE',0,'hoc sinh',NULL)");
        $service->synchronizeStudentCards(new DateTimeImmutable($clock));
        $groups = $db->query('SELECT health_insurance_group FROM citizens WHERE id>=4 ORDER BY id')->fetchAll(PDO::FETCH_COLUMN);
        policy_assert_same([\App\Policies\InsurancePolicy::STUDENT_GROUP, 'Ho gia dinh', null], $groups, 'Backfill adds missing eligible school groups, preserves other groups and skips graduates.');
        policy_assert_same('2027-12-31', $db->query('SELECT health_insurance_end_date FROM citizens WHERE id=4')->fetchColumn(), 'A backfilled school card ends on December 31.');
        $db->exec("INSERT INTO citizens (id,village_id,household_id,date_of_birth,status,has_health_insurance,
            health_insurance_group,health_insurance_start_date,health_insurance_end_date)
            VALUES (7,1,1,'1980-01-01','ACTIVE',1,'Hộ gia đình','2026-01-01','2026-12-31'),
                   (8,1,1,'2024-01-01','ACTIVE',1,'Học sinh - Sinh viên','2027-01-01','2027-12-31')");
        $service->recordHouseholdCard(7, 1, 2026, 'NEAR_POOR', true, 7);
        $issued = $service->synchronizeIssuedHouseholdCards(new DateTimeImmutable($clock));
        policy_assert_true($issued >= 1, 'An effective issued period enters the scheduled rollout.');
        $mainCard = $db->query('SELECT health_insurance_group,health_insurance_start_date,health_insurance_end_date,health_insurance_facility FROM citizens WHERE id=7')->fetch();
        policy_assert_same(['health_insurance_group' => 'Hộ cận nghèo', 'health_insurance_start_date' => '2027-01-01',
            'health_insurance_end_date' => '2027-12-31', 'health_insurance_facility' => Eligibility::MEDIUM_PURCHASE_FACILITY],
            $mainCard, 'The effective issued card replaces the expired primary card.');
        $db->exec("INSERT INTO citizen_health_insurance_records (village_id,citizen_id,household_id,insurance_type,
            insurance_source,insurance_year,effective_from,effective_to,status,legacy_snapshot_json)
            VALUES (1,8,1,'STUDENT','AGE_RULE',2027,'2027-01-01','2027-12-31','ACTIVE','{}')");
        policy_assert_same(1, $service->repairUnderageStudentCards(new DateTimeImmutable($clock)), 'An erroneous automated card is ended.');
        policy_assert_same(0, $service->repairUnderageStudentCards(new DateTimeImmutable($clock)), 'Repair is idempotent.');
        policy_assert_same(null, $db->query('SELECT health_insurance_group FROM citizens WHERE id=8')->fetchColumn(), 'A missing original policy does not invent coverage.');
        $model = new ReflectionClass(\App\Models\Citizen::class);
        $parseInsurance = $model->getMethod('applyHealthInsuranceParams');
        $legacy = ['has_health_insurance' => 1, 'health_insurance_group' => 'Khác',
            'health_insurance_end_date' => '2026-12-31', 'health_insurance_facility' => 'Old facility'];
        $parsed = [];
        $parseInsurance->invokeArgs($model->newInstance(), [&$parsed,
            ['healthInsuranceEndDate' => null, 'healthInsuranceFacility' => null], $legacy, null]);
        policy_assert_same(null, $parsed['health_insurance_end_date'], 'An explicitly cleared expiration stays empty.');
        policy_assert_same(null, $parsed['health_insurance_facility'], 'An explicitly cleared facility stays empty.');
        foreach (['2021-09-30' => '2027-09-30', '2021-10-01' => '2027-10-31'] as $birth => $end) {
            $child = ['dob' => $birth];
            $parseInsurance->invokeArgs($model->newInstance(), [&$child,
                ['hasHealthInsurance' => 1, 'healthInsuranceGroup' => 'Trẻ em dưới 6 tuổi'], null, null]);
            policy_assert_same($birth, $child['health_insurance_start_date'], 'The child card starts at birth.');
            policy_assert_same($end, $child['health_insurance_end_date'], 'The child card uses the statutory expiration.');
        }
        $reversed = false;
        try {
            $parseInsurance->invokeArgs($model->newInstance(), [&$parsed,
                ['healthInsuranceStartDate' => '31/12/2026', 'healthInsuranceEndDate' => '01/01/2026'], $legacy, null]);
        } catch (\RuntimeException $ex) {
            $reversed = str_contains($ex->getMessage(), 'không được trước');
        }
        policy_assert_true($reversed, 'The form rejects a reversed insurance period.');
        $db->exec("INSERT INTO citizens (id,village_id,household_id,date_of_birth,status,has_health_insurance,
            health_insurance_group,health_insurance_start_date,health_insurance_end_date)
            VALUES (20,1,1,'1950-01-01','ACTIVE',1,'Hộ gia đình','2027-01-01','2027-12-31'),
                   (21,1,1,'1990-01-01','ACTIVE',1,'Người khuyết tật','2025-01-01','2025-12-31')");
        $db->exec("INSERT INTO citizen_policy_records VALUES (21,1,21,1,'ACTIVE',NULL,'2023-01-01',NULL)");
        $date = new DateTimeImmutable('2027-01-03');
        $clock = '2027-01-03';
        $service->confirmPolicyHealthInsurance(20, 7, 'Hộ gia đình', $date);
        $service->confirmPolicyHealthInsurance(20, 7, 'Hộ gia đình', $date);
        policy_assert_same('2027-12-31', $db->query('SELECT health_insurance_end_date FROM citizens WHERE id=20')->fetchColumn(), 'Review keeps the original expiration.');
        policy_assert_same(['effective_from' => '2027-01-01', 'effective_to' => '2027-12-31'],
            $db->query('SELECT effective_from,effective_to FROM citizen_health_insurance_records WHERE citizen_id=20')->fetch(), 'The review period retains both original dates.');
        $service->renewDisabilityCards($date);
        policy_assert_same('2027-12-31', $db->query('SELECT health_insurance_end_date FROM citizens WHERE id=21')->fetchColumn(), 'An eligible disability card catches up after a missed year.');
        $db->exec("INSERT INTO citizens (id,village_id,household_id,date_of_birth,status,has_health_insurance,occupation,
            health_insurance_group,health_insurance_start_date,health_insurance_end_date)
            VALUES (30,1,1,'2013-01-01','ACTIVE',0,'hoc sinh',NULL,NULL,NULL),
                   (31,1,1,'2013-01-01','ACTIVE',1,'hoc sinh','Học sinh - Sinh viên','2027-01-01','2027-12-31'),
                   (32,1,1,'1980-01-01','ACTIVE',1,'Worker','Hộ gia đình','2026-01-01','2026-12-31'),
                   (33,1,1,'1980-01-01','ACTIVE',0,'Worker',NULL,NULL,NULL),
                   (34,1,1,'1980-01-01','ACTIVE',0,'Worker',NULL,NULL,NULL)");
        $service->recordHouseholdCard(34, 1, 2027, 'NEAR_POOR', true, 7);
        $stats = new \App\Models\PopulationStatistics();
        $statuses = static function () use ($db, $stats): array {
            $statement = $db->prepare('SELECT ' . $stats->healthInsuranceCoverageStatusSql('c')
                . ' FROM citizens c WHERE c.id>=30 ORDER BY c.id');
            $statement->execute();
            return $statement->fetchAll(PDO::FETCH_COLUMN);
        };
        policy_assert_same(['pending', 'pending', 'expired', 'not_recorded', 'pending'], $statuses(), 'School suggestions and future periods are excluded from effective coverage.');
        $service->confirmSchoolCards([30, 31], '2027-01-01', '2027-12-31', 7);
        $service->confirmSchoolCards([30, 31], '2027-01-01', '2027-12-31', 7);
        policy_assert_same(['effective', 'effective', 'expired', 'not_recorded', 'pending'], $statuses(), 'A batch confirms both students and preserves the other classes.');
        policy_assert_same(2, (int) $db->query("SELECT COUNT(*) FROM citizen_health_insurance_records WHERE insurance_source='SCHOOL_CONFIRMED'")->fetchColumn(), 'Retried school confirmation does not duplicate periods.');
        $service->recordHouseholdCard(31, 1, 2027, 'NEAR_POOR', true, 7);
        $statement = $db->prepare('SELECT (' . $stats->healthInsuranceFutureSql('c') . ') FROM citizens c WHERE c.id=31');
        $statement->execute();
        policy_assert_same(1, (int) $statement->fetchColumn(), 'A person may have a separate future period while retaining effective coverage.');
        $db->exec("INSERT INTO citizens (id,village_id,household_id,date_of_birth,status,has_health_insurance,
            health_insurance_group,health_insurance_start_date,health_insurance_end_date)
            VALUES (35,1,1,'2020-02-29','ACTIVE',1,'Trẻ em dưới 6 tuổi','2020-02-29','2026-09-30'),
                   (36,1,1,'2021-11-20','ACTIVE',1,'Trẻ em dưới 6 tuổi','2021-11-20','2027-11-30')");
        policy_assert_same(['pending', 'effective'], array_slice($statuses(), -2),
            'An expired young child card transitions to school review while a valid one remains effective.');
        $issues = [];
        $beforeCount = $db->query('SELECT COUNT(*) FROM citizen_health_insurance_records')->fetchColumn();
        $updated = $service->confirmSchoolCards([35, 36, 32, 999], '2027-01-01', '2027-12-31', 7, $issues);
        policy_assert_same(0, $updated, 'Mixed selection must wait for explicit review.');
        policy_assert_same([36,32,999], array_keys($issues), 'Identify age, non-student and unavailable records.');
        policy_assert_same(true, str_contains($issues[36], 'ngày bắt đầu'), 'Report the exact age cutoff.');
        policy_assert_same($beforeCount, $db->query('SELECT COUNT(*) FROM citizen_health_insurance_records')->fetchColumn(), 'Review cannot write coverage.');
        $service->confirmSchoolCards([35], '2026-01-01', '2026-12-31', 7);
        policy_assert_same(['2026-10-01','2027-12-31'], $db->query("SELECT effective_from,effective_to FROM citizen_health_insurance_records WHERE citizen_id=35 AND insurance_source='SCHOOL_CONFIRMED'")->fetch(PDO::FETCH_NUM), 'Store the complete first school period.');
        $clock = '2026-09-20';
        $nextSchool = static function (int $id) use ($db, $stats): array {
            $stmt = $db->prepare('SELECT ' . $stats->nextConfirmedSchoolDateSql('c') . ',' . $stats->nextConfirmedSchoolDateSql('c', true) . ' FROM citizens c WHERE c.id=' . $id);
            $stmt->execute();
            return $stmt->fetch(PDO::FETCH_NUM);
        };
        policy_assert_same(['2026-10-01','2027-12-31'], $nextSchool(35), 'Show saved future school dates.');
        policy_assert_same([null,null], $nextSchool(34), 'Other insurance must not look like school confirmation.');
        $clock = '2027-01-03';
        policy_assert_same([null,null], $nextSchool(35), 'Active school period is no longer future.');
        $issues = [];
        policy_assert_same(0, $service->confirmSchoolCards([35], '2027-01-01', '2027-12-31', 7, $issues), 'Prevent duplicate second year coverage.');
        policy_assert_true(isset($issues[35]), 'Report overlapping school coverage.');
        policy_assert_same(['effective', 'effective'], array_slice($statuses(), -2),
            'The school card is effective after confirmation and the young child keeps their coverage.');
        $newChild = ['dob' => (new DateTimeImmutable('today'))->modify('-2 years')->format('Y-m-d')];
        $parseInsurance->invokeArgs($model->newInstance(), [&$newChild, ['hasHealthInsurance' => 0], null, null]);
        policy_assert_same(1, $newChild['has_health_insurance'], 'The form automatically records the eligible child card.');
        policy_assert_same('Trẻ em dưới 6 tuổi', $newChild['health_insurance_group'], 'The form assigns the child group.');
        $service->synchronizeYoungChildCards(new DateTimeImmutable('2027-01-03'));
        policy_assert_same('Trẻ em dưới 6 tuổi', $db->query('SELECT health_insurance_group FROM citizens WHERE id=8')->fetchColumn(),
            'Existing children without a recorded group receive the child card.');
        policy_assert_same(0, $service->synchronizeYoungChildCards(new DateTimeImmutable('2027-01-03')),
            'Rerunning the update does not rewrite complete child cards.');
    } finally {
        $database->setValue(null, $previousDatabase);
        $tenant->setValue(null, $previousTenant);
    }
});
