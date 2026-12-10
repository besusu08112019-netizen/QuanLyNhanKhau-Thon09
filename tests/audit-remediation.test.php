<?php
declare(strict_types=1);

define('BASE_PATH', sys_get_temp_dir() . '/resident-audit-' . bin2hex(random_bytes(6)));
mkdir(BASE_PATH . '/config', 0700, true);
file_put_contents(BASE_PATH . '/config/app.php', "<?php return ['app_key' => 'test-fixture-only'];");
spl_autoload_register(static function (string $class): void {
    if (str_starts_with($class, 'App\\')) {
        require dirname(__DIR__) . '/app/' . str_replace('\\', '/', substr($class, 4)) . '.php';
    }
});

function check(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}

function fixture(string $class): object
{
    return (new ReflectionClass($class))->newInstanceWithoutConstructor();
}

function signBackup(string $body): string
{
    return "-- Quan Ly Hanh Chinh backup\n-- Created at: fixture\n-- Signature: "
        . hash_hmac('sha256', rtrim($body), 'test-fixture-only') . "\n" . $body;
}

function backupContents(string $value, int $village = 1): string
{
    return signBackup("SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n"
        . "DROP TABLE IF EXISTS `backups`;\nCREATE TABLE `backups` (id integer);\n"
        . "DROP TABLE IF EXISTS `note`;\nCREATE TABLE `note` (id integer);\n"
        . "INSERT INTO `note` (`id`,`village_id`,`text`) VALUES ('1','$village',$value);\nSET FOREIGN_KEY_CHECKS=1;");
}

class BackupFixtureDatabase extends PDO
{
    public int $checks = 1;
    public array $commands = [];

    public function exec(string $statement): int|false
    {
        $this->commands[] = $statement;
        if (preg_match('/^SET SESSION foreign_key_checks=([01])$/', $statement, $matches)) {
            $this->checks = (int) $matches[1];
            return 0;
        }
        return parent::exec($statement);
    }

    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
    {
        return parent::query($query === 'SELECT @@SESSION.foreign_key_checks' ? 'SELECT ' . $this->checks : $query);
    }
}

try {
    $controller = fixture(\App\Controllers\ReportController::class);
    $permissions = new ReflectionMethod($controller, 'sourceModulesForReportType');
    check($permissions->invoke($controller, 'party_member') === ['party_members'], 'Party report aliases must share permissions');
    check($permissions->invoke($controller, 'hoi-nong-dan') === ['associations'], 'Association report aliases must share permissions');
    check($permissions->invoke($controller, 'party-members-unknown') === ['household', 'citizen'], 'Summary fallback must share summary permissions');
    check($permissions->invoke($controller, 'households') === ['household'], 'Household reports must still work with household permission');

    $auth = fixture(\App\Controllers\AuthController::class);
    $reserve = new ReflectionMethod($auth, 'updateLoginBucket');
    for ($i = 0; $i < 8; $i++) check($reserve->invoke($auth, 'fixture', false), 'Allowed attempt rejected');
    check(!$reserve->invoke($auth, 'fixture', false), 'Excess attempt accepted');
    check($reserve->invoke($auth, 'fixture', true) && $reserve->invoke($auth, 'fixture', false), 'Success did not reset the counter');

    $db = new BackupFixtureDatabase('sqlite::memory:', options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    $db->sqliteCreateFunction('DATABASE', static fn() => 'fixture');
    $db->exec("ATTACH DATABASE ':memory:' AS INFORMATION_SCHEMA;
        CREATE TABLE INFORMATION_SCHEMA.TABLES (TABLE_SCHEMA TEXT, TABLE_NAME TEXT, ENGINE TEXT, TABLE_TYPE TEXT);
        CREATE TABLE INFORMATION_SCHEMA.COLUMNS (TABLE_SCHEMA TEXT, TABLE_NAME TEXT, COLUMN_NAME TEXT);
        INSERT INTO INFORMATION_SCHEMA.TABLES VALUES ('fixture','backups','InnoDB','BASE TABLE'), ('fixture','note','InnoDB','BASE TABLE'), ('fixture','shared_settings','InnoDB','BASE TABLE');
        INSERT INTO INFORMATION_SCHEMA.COLUMNS VALUES ('fixture','backups','village_id'), ('fixture','note','village_id');
        CREATE TABLE backups (village_id INTEGER, file_name TEXT, file_path TEXT, file_size INTEGER, checksum TEXT, status TEXT, created_by INTEGER, restored_at TEXT, restored_by INTEGER);
        CREATE TABLE note (id INTEGER PRIMARY KEY, village_id INTEGER, text TEXT NOT NULL);
        CREATE TABLE shared_settings (id INTEGER PRIMARY KEY, text TEXT NOT NULL);
        INSERT INTO shared_settings VALUES (1,'shared');
        INSERT INTO note VALUES (1,1,'before');");
    (new ReflectionProperty(\App\Core\TenantContext::class, 'current'))->setValue(null, ['id'=>1]);
    $backup = fixture(\App\Models\Backup::class);
    (new ReflectionProperty(\App\Core\BaseModel::class, 'db'))->setValue($backup, $db);
    $message = "example; with a newline\nand 'quoted text'";
    $result = $backup->restoreSql(backupContents($db->quote($message)), 7);
    check($result['statements'] === 1 && $db->query('SELECT text FROM note')->fetchColumn() === $message, 'Legacy backup not restored');
    check((int) $db->query('SELECT COUNT(*) FROM backups')->fetchColumn() === 1 && $db->checks === 1, 'Restore audit or session settings incorrect');
    foreach ([backupContents('NULL'), backupContents("'other tenant'", 2)] as $invalid) {
        $rejected = false;
        try {
            $backup->restoreSql($invalid, 7);
        } catch (RuntimeException | PDOException) {
            $rejected = true;
        }
        check($rejected && $db->query('SELECT text FROM note')->fetchColumn() === $message && $db->checks === 1, 'Failed restore changed existing data');
    }
    check(!array_filter($db->commands, static fn($sql) => preg_match('/^DROP TABLE /', $sql)), 'Restore executed table DDL');
    $db->exec("INSERT INTO note VALUES (2,2,'other tenant'), (3,NULL,'global row')");
    $legacySharedBackup = signBackup("DROP TABLE IF EXISTS `backups`;\nCREATE TABLE `backups` (id integer);\n"
        . "DROP TABLE IF EXISTS `note`;\nCREATE TABLE `note` (id integer);\n"
        . "INSERT INTO `note` (`id`,`village_id`,`text`) VALUES ('1','1','updated');\n"
        . "DROP TABLE IF EXISTS `shared_settings`;\nCREATE TABLE `shared_settings` (id integer);\n"
        . "INSERT INTO `shared_settings` (`id`,`text`) VALUES ('1','different');\n");
    $backup->restoreSql($legacySharedBackup, 7);
    check($db->query('SELECT text FROM note ORDER BY id')->fetchAll(PDO::FETCH_COLUMN) === ['updated','other tenant','global row'], 'Shared restore changed data outside the tenant');
    check($db->query('SELECT text FROM shared_settings')->fetchColumn() === 'shared', 'Shared restore changed global settings');
    echo "Report permissions, login limits and backup rollback passed.\n";
} finally {
    $bucket = BASE_PATH . '/storage/localhost/cache/login-rate-limit.json';
    if (is_file($bucket)) unlink($bucket);
    foreach (['/storage/localhost/cache','/storage/localhost','/storage'] as $path) {
        if (is_dir(BASE_PATH . $path)) rmdir(BASE_PATH . $path);
    }
    unlink(BASE_PATH . '/config/app.php');
    rmdir(BASE_PATH . '/config');
    rmdir(BASE_PATH);
}
