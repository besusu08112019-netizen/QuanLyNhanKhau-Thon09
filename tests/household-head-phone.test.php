<?php
declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));
require BASE_PATH . '/app/Core/Autoloader.php';
\App\Core\Autoloader::register();

if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    echo "Household head phone test skipped: PDO SQLite unavailable.\n";
    exit;
}

$db = new PDO('sqlite::memory:', options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$db->sqliteCreateFunction('DATABASE', static fn() => 'fixture');
$db->exec("
    ATTACH DATABASE ':memory:' AS INFORMATION_SCHEMA;
    CREATE TABLE INFORMATION_SCHEMA.COLUMNS (TABLE_SCHEMA TEXT, TABLE_NAME TEXT, COLUMN_NAME TEXT);
    CREATE TABLE households (id INTEGER PRIMARY KEY, village_id INTEGER, head_citizen_id INTEGER, phone TEXT, updated_by INTEGER, status TEXT);
    CREATE TABLE citizens (id INTEGER PRIMARY KEY, village_id INTEGER, household_id INTEGER, relationship TEXT, phone TEXT, status TEXT, life_status TEXT, residency_status TEXT, presence_status TEXT);
    INSERT INTO households VALUES
        (1,1,10,'old',NULL,'ACTIVE'), (2,2,20,'other village',NULL,'ACTIVE'),
        (3,1,30,'historical',NULL,'ACTIVE'), (4,1,40,'manual',NULL,'ACTIVE');
    INSERT INTO citizens VALUES
        (10,1,1,'Chủ hộ','0901234567','ACTIVE','ALIVE','PERMANENT','AT_HOME'),
        (11,1,1,'Vợ','0911234567','ACTIVE','ALIVE','PERMANENT','AT_HOME'),
        (20,2,2,'Chủ hộ','0921234567','ACTIVE','ALIVE','PERMANENT','AT_HOME'),
        (30,1,3,'Chủ hộ','0931234567','ACTIVE','DECEASED','PERMANENT','AT_HOME'),
        (40,1,4,'Chủ hộ',NULL,'ACTIVE','ALIVE','PERMANENT','AT_HOME');
");
$metadata = $db->prepare("INSERT INTO INFORMATION_SCHEMA.COLUMNS VALUES ('fixture', ?, ?)");
foreach (['households', 'citizens'] as $table) {
    foreach ($db->query("PRAGMA table_info($table)") as $column) {
        $metadata->execute([$table, $column['name']]);
    }
}
(new ReflectionProperty(\App\Core\Database::class, 'pdo'))->setValue(null, $db);
(new ReflectionProperty(\App\Core\TenantContext::class, 'current'))->setValue(null, ['id' => 1]);
$model = new \App\Models\Citizen();
foreach ($db->query('SELECT * FROM citizens ORDER BY id')->fetchAll() as $citizen) {
    $model->syncHeadPhoneToHousehold($citizen, 7);
}

$rows = $db->query('SELECT phone, updated_by FROM households ORDER BY id')->fetchAll(PDO::FETCH_NUM);
if ($rows !== [['0901234567', 7], ['other village', null], ['historical', null], ['manual', null]]) {
    throw new RuntimeException('Only the current head with a nonempty phone in the active tenant may update a household.');
}
echo "Household head phone synchronization passed.\n";
