<?php
declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));
require BASE_PATH . '/app/Core/Autoloader.php';
\App\Core\Autoloader::register();

if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    echo "Outside resident test skipped: PDO SQLite unavailable.\n";
    exit;
}

$db = new PDO('sqlite::memory:', options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$db->sqliteCreateFunction('NOW', static fn(): string => '2026-12-11 03:00:00');
$db->exec('CREATE TABLE poverty_outside_residents (
    id INTEGER PRIMARY KEY, village_id INTEGER, head_name TEXT, permanent_address TEXT, local_address TEXT,
    poverty_type TEXT, decision_number TEXT, note TEXT, created_by INTEGER, updated_by INTEGER, deleted_at TEXT
)');
$db->exec('CREATE TABLE household_poverty_records (id INTEGER PRIMARY KEY)');
$tenant = new ReflectionProperty(\App\Core\TenantContext::class, 'current');
(new ReflectionProperty(\App\Core\Database::class, 'pdo'))->setValue(null, $db);
$tenant->setValue(null, ['id' => 1]);
$model = new \App\Models\PovertyOutsideResident();
$input = ['head_name' => 'Hộ mẫu', 'permanent_address' => 'Thôn khác', 'local_address' => 'Khu 01', 'poverty_type' => 'POOR'];
$row = $model->save($input, 7, null);
if ($model->listing(1)['counts'] !== ['poor' => 1, 'near_poor' => 0]) throw new RuntimeException('Separate count did not update.');
$id = (int) $row['id'];
$tenant->setValue(null, ['id' => 2]);
if ($model->find($id) || $model->remove($id, 7) || $model->listing(1)['total'] !== 0) throw new RuntimeException('Tenant scope not enforced.');
$tenant->setValue(null, ['id' => 1]);
$model->save(array_replace($input, ['poverty_type' => 'NEAR_POOR']), 7, $id);
if ($model->listing(1)['counts'] !== ['poor' => 0, 'near_poor' => 1]) throw new RuntimeException('Separate count did not reflect the updated type.');
if (!$model->remove($id, 7) || $model->listing(1)['total'] !== 0) throw new RuntimeException('Closed record still appears.');
if ((int) $db->query('SELECT COUNT(*) FROM household_poverty_records')->fetchColumn() !== 0) throw new RuntimeException('Official records were changed.');
echo "Separate poverty register and tenant isolation passed.\n";
