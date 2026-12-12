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

class InstallerRollbackFixtureDatabase extends PDO
{
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return parent::prepare(str_replace(' FOR UPDATE', '', $query), $options);
    }
}

try {
    $richText = \App\Core\TenantConfig::sanitizeRichText('<p class="format">Giới thiệu <strong>Thôn 09</strong></p><ul><li data-note="fixture">Lịch sử</li></ul>');
    $expected = class_exists(DOMDocument::class)
        ? '<p>Giới thiệu <strong>Thôn 09</strong></p><ul><li>Lịch sử</li></ul>'
        : 'Giới thiệu Thôn 09Lịch sử';
    check($richText === $expected, 'Appearance output did not retain only approved formatting');
    $permissions = fixture(\App\Services\ControlCenterPermissionService::class);
    $delegation = new ReflectionMethod($permissions, 'assertDelegatedChange');
    $actor = ['platformRole' => 'VILLAGE_ADMIN'];
    $rejected = false;
    try {
        $delegation->invoke($permissions, $actor, 'VILLAGE_ADMIN', 'tenant.delete', true);
    } catch (\App\Core\Authorization\ControlCenterAuthorizationException $e) {
        $rejected = $e->status() === 403;
    }
    check($rejected, 'A delegated editor could change their own role');
    $delegation->invoke($permissions, $actor, 'STAFF', 'tenant.delete', false);
    $accountBoundary = new ReflectionMethod(\App\Services\ControlCenterUserService::class, 'assertAccountManagement');
    $accounts = fixture(\App\Services\ControlCenterUserService::class);
    $editor = ['platformRole' => 'VILLAGE_ADMIN', 'village_id' => 9];
    $accountBoundary->invoke($accounts, $editor, 9, 'STAFF');
    foreach ([[10, 'STAFF'], [9, 'VILLAGE_ADMIN'], [9, 'SYSTEM_ADMIN']] as [$unit, $role]) {
        $forbidden = false;
        try {
            $accountBoundary->invoke($accounts, $editor, $unit, $role);
        } catch (\App\Core\Authorization\ControlCenterAuthorizationException $e) {
            $forbidden = $e->status() === 403;
        }
        check($forbidden, 'Delegated account management exceeded unit or role scope');
    }
    $safeMetadata = \App\Core\TenantDatabaseConnection::protectRegistryBinding($editor, ['databaseHost' => 'localhost'], ['database_host' => 'localhost', 'name' => 'Updated name']);
    check($safeMetadata === ['name' => 'Updated name'], 'Delegated edits retained connection fields for writeback');
    $rebindRejected = false;
    try {
        \App\Core\TenantDatabaseConnection::protectRegistryBinding($editor, ['databaseHost' => 'localhost'], ['database_host' => 'fixture.invalid']);
    } catch (\App\Core\Authorization\ControlCenterAuthorizationException $e) {
        $rebindRejected = $e->status() === 403;
    }
    check($rebindRejected, 'A delegated editor could change the database host');

    $attachmentDb = new PDO('sqlite::memory:');
    $attachmentDb->exec("CREATE TABLE work_tasks (id INTEGER, village_id INTEGER, soft_status TEXT);
        INSERT INTO work_tasks VALUES (1,9,'ACTIVE'),(2,10,'ACTIVE'),(3,9,'DELETED');
        CREATE TABLE work_task_attachments (id INTEGER, task_id INTEGER);
        INSERT INTO work_task_attachments VALUES (1,1),(2,2),(3,3);");
    $parentGuard = new ReflectionMethod(\App\Core\BaseModel::class, 'activeAttachmentParent');
    $predicate = $parentGuard->invoke(fixture(\App\Models\WorkTask::class), 'work_tasks', 'work_task_attachments', 'task_id', 'soft_status');
    $localFiles = $attachmentDb->prepare('SELECT id FROM work_task_attachments WHERE ' . $predicate);
    $localFiles->execute(['village_id' => 9]);
    check($localFiles->fetchAll(PDO::FETCH_COLUMN) === [1], 'Attachment guard included an unrelated or deleted parent');
    $directory = fixture(\App\Repositories\ControlCenterUserRepository::class);
    $localVillage = new ReflectionMethod($directory, 'tenantLocalVillageId');
    $attachmentDb->exec("CREATE TABLE villages (id INTEGER, code TEXT, domain TEXT);
        INSERT INTO villages VALUES (2,'thon09','v9.example'),(3,'thon10','v10.example');");
    check($localVillage->invoke($directory, $attachmentDb, ['id' => 9, 'code' => 'thon09', 'domain' => 'v9.example']) === 2, 'Registry ID was confused with the tenant-local village ID');
    $ambiguous = false;
    try {
        $localVillage->invoke($directory, $attachmentDb, ['id' => 9, 'code' => 'thon09', 'domain' => 'v10.example']);
    } catch (RuntimeException) {
        $ambiguous = true;
    }
    check($ambiguous, 'Conflicting tenant identities were accepted');

    $roles = new ReflectionMethod(\App\Models\User::class, 'assertRoleAssignmentAllowed');
    $tenantUsers = fixture(\App\Models\User::class);
    $guardedAdmin = false;
    try {
        $roles->invoke($tenantUsers, 'ADMIN', 'ADMIN', ['id' => 3, 'role' => 'OFFICER']);
    } catch (RuntimeException) {
        $guardedAdmin = true;
    }
    check($guardedAdmin, 'A delegated tenant officer could manage an administrator');
    $roles->invoke($tenantUsers, 'ADMIN', 'ADMIN', ['id' => 1, 'role' => 'SUPER_ADMIN']);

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

    $installer = fixture(\App\Services\TenantInstallerService::class);
    $storedInput = new ReflectionMethod($installer, 'storedInput');
    $input = ['code' => 'fixture', 'database_password' => 'DatabaseFixture!2026', 'admin_password' => 'AdminFixture!2026'];
    $resumable = $storedInput->invoke($installer, $input);
    check(!isset($resumable['admin_password']) && !isset($resumable['database_password']), 'Installer persisted plaintext credentials');
    check(password_verify($input['admin_password'], $resumable['admin_password_hash']), 'Installer did not retain a valid admin hash');
    $resume = new ReflectionMethod($installer, 'input');
    $restored = $resume->invoke($installer, ['input_json' => json_encode($resumable, JSON_THROW_ON_ERROR)]);
    check($restored['database_password'] === $input['database_password'], 'Installer could not resume with its encrypted database password');
    check($storedInput->invoke($installer, $input, false) === ['code' => 'fixture'], 'Dry run retained a credential');
    check(\App\Core\StoredSecret::decrypt(\App\Core\StoredSecret::encrypt('', 'fixture'), 'fixture') === '', 'Empty database credentials could not round-trip');
    $wrongScopeRejected = false;
    try {
        \App\Core\StoredSecret::decrypt($resumable['database_password_encrypted'], 'tenant-install-db:other');
    } catch (RuntimeException) {
        $wrongScopeRejected = true;
    }
    check($wrongScopeRejected, 'Encrypted installer secret was readable in a different scope');

    $registry = new InstallerRollbackFixtureDatabase('sqlite::memory:', options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    $registry->sqliteCreateFunction('NOW', static fn() => '2026-01-01 00:00:00');
    $locked = false;
    $registry->sqliteCreateFunction('GET_LOCK', static function () use (&$locked) { return $locked ? 0 : 1; });
    $registry->sqliteCreateFunction('RELEASE_LOCK', static fn() => 1);
    $registry->exec("CREATE TABLE villages (id INTEGER PRIMARY KEY, code TEXT, status TEXT);
        INSERT INTO villages VALUES (1,'unfinished','FAILED'),(2,'ready','READY'),(3,'unrelated','ACTIVE');
        CREATE TABLE tenant_install_jobs (id INTEGER PRIMARY KEY, village_id INTEGER, code TEXT, status TEXT, input_json TEXT, current_step TEXT, progress_percent INTEGER, finished_at TEXT, error_message TEXT);
        INSERT INTO tenant_install_jobs VALUES (1,1,'unfinished','FAILED','{}','import_schema',65,NULL,NULL),
            (2,2,'ready','READY','{}','READY',100,NULL,NULL),(3,3,'other','FAILED','{}','pending',10,NULL,NULL);
        CREATE TABLE tenant_install_job_steps (id INTEGER PRIMARY KEY, job_id INTEGER, step_key TEXT, status TEXT, attempts INTEGER);
        INSERT INTO tenant_install_job_steps VALUES (1,1,'import_schema','FAILED',1);
        CREATE TABLE tenant_install_audit_logs (id INTEGER PRIMARY KEY, job_id INTEGER, actor_user_id INTEGER, actor_email TEXT, step_key TEXT, event TEXT, level TEXT, message TEXT, details_json TEXT, created_at TEXT);
        CREATE TABLE audit_logs (village_id INTEGER, actor_user_id INTEGER, actor_email TEXT, module TEXT, action TEXT, entity_id TEXT, level TEXT, message TEXT, metadata TEXT);
        CREATE TABLE resident_data (name TEXT); INSERT INTO resident_data VALUES ('kept');");
    $installer = new \App\Services\TenantInstallerService(new \App\Services\ControlCenterAuditService());
    (new ReflectionProperty($installer, 'db'))->setValue($installer, $registry);
    $globalDb = new ReflectionProperty(\App\Core\Database::class, 'pdo');
    $globalDb->setValue(null, $registry);
    $locked = true;
    foreach ([1, 2, 3] as $id) {
        $rejected = false;
        try {
            $installer->rollback($id, ['id' => 1]);
        } catch (RuntimeException) {
            $rejected = true;
        }
        check($rejected, 'Rollback accepted a locked, active, or unrelated tenant');
        $locked = false;
    }
    $cancelled = $installer->rollback(1, ['id' => 1]);
    check($cancelled['status'] === 'ROLLED_BACK', 'Failed installation was not cancelled');
    check($registry->query('SELECT status FROM villages ORDER BY id')->fetchAll(PDO::FETCH_COLUMN) === ['DISABLED', 'READY', 'ACTIVE'], 'Rollback disabled an incorrect tenant');
    check($registry->query('SELECT name FROM resident_data')->fetchColumn() === 'kept', 'Rollback erased data');
    $globalDb->setValue(null, null);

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
    $db->sqliteCreateFunction('NOW', static fn() => '2026-01-01 00:00:00');
    $db->exec("INSERT INTO INFORMATION_SCHEMA.COLUMNS VALUES ('fixture','user_sessions','village_id');
        CREATE TABLE users (id INTEGER, village_id INTEGER, password_hash TEXT);
        CREATE TABLE user_sessions (id INTEGER, user_id INTEGER, village_id INTEGER, revoked_at TEXT);
        INSERT INTO users VALUES (7,1,'old'), (7,2,'neighbor');
        INSERT INTO user_sessions VALUES (1,7,1,NULL), (2,7,2,NULL), (3,8,1,NULL);");
    $users = fixture(\App\Models\User::class);
    (new ReflectionProperty(\App\Core\BaseModel::class, 'db'))->setValue($users, $db);
    $change = new ReflectionMethod($users, 'writePasswordAndRevokeSessions');
    $passwordUpdate = 'UPDATE users SET password_hash=:hash WHERE id=:id AND village_id=:village_id';
    $change->invoke($users, $passwordUpdate, ['id' => 7, 'hash' => 'new']);
    check($db->query('SELECT password_hash FROM users ORDER BY village_id')->fetchAll(PDO::FETCH_COLUMN) === ['new', 'neighbor'], 'Password update touched another tenant');
    check($db->query('SELECT id FROM user_sessions WHERE revoked_at IS NOT NULL')->fetchAll(PDO::FETCH_COLUMN) === [1], 'Password reset did not revoke exactly the target tenant session');
    $db->exec("UPDATE user_sessions SET revoked_at=NULL WHERE id=1;
        CREATE TRIGGER fixture_revoke_error BEFORE UPDATE ON user_sessions BEGIN SELECT RAISE(ABORT, 'fixture revoke error'); END;");
    $revocationFailed = false;
    try {
        $change->invoke($users, $passwordUpdate, ['id' => 7, 'hash' => 'next']);
    } catch (PDOException) {
        $revocationFailed = true;
    }
    check($revocationFailed && $db->query('SELECT password_hash FROM users WHERE village_id=1')->fetchColumn() === 'new', 'Password was changed even though session revocation failed');
    $db->exec("DROP TRIGGER fixture_revoke_error;
        CREATE TABLE audit_logs (id INTEGER PRIMARY KEY, village_id INTEGER, message TEXT);
        INSERT INTO audit_logs VALUES (1,1,'new activity');
        INSERT INTO INFORMATION_SCHEMA.COLUMNS VALUES ('fixture','users','village_id');
        INSERT INTO INFORMATION_SCHEMA.COLUMNS VALUES ('fixture','audit_logs','village_id');
        INSERT INTO INFORMATION_SCHEMA.TABLES VALUES ('fixture','users','InnoDB','BASE TABLE'),('fixture','user_sessions','InnoDB','BASE TABLE'),('fixture','audit_logs','InnoDB','BASE TABLE');");

    $backup = fixture(\App\Models\Backup::class);
    (new ReflectionProperty(\App\Core\BaseModel::class, 'db'))->setValue($backup, $db);
    $oldAuthSnapshot = backupContents("'restore-auth-fixture'");
    $body = substr($oldAuthSnapshot, strpos($oldAuthSnapshot, 'SET NAMES'));
    $body .= "\nDROP TABLE IF EXISTS `users`;\nCREATE TABLE `users` (id integer);\n"
        . "INSERT INTO `users` (`id`,`village_id`,`password_hash`) VALUES ('7','1','superseded');\n"
        . "DROP TABLE IF EXISTS `user_sessions`;\nCREATE TABLE `user_sessions` (id integer);\n"
        . "INSERT INTO `user_sessions` (`id`,`user_id`,`village_id`,`revoked_at`) VALUES ('9','7','1',NULL);\n"
        . "DROP TABLE IF EXISTS `audit_logs`;\nCREATE TABLE `audit_logs` (id integer);\n"
        . "INSERT INTO `audit_logs` (`id`,`village_id`,`message`) VALUES ('1','1','old activity');\n";
    $backup->restoreSql(signBackup($body), 7);
    check($db->query('SELECT password_hash FROM users WHERE village_id=1')->fetchColumn() === 'new', 'Backup restored a superseded password');
    check((int) $db->query('SELECT COUNT(*) FROM user_sessions WHERE id=9')->fetchColumn() === 0, 'Backup restored a superseded session');
    check($db->query('SELECT message FROM audit_logs WHERE id=1')->fetchColumn() === 'new activity', 'Backup overwrote newer audit activity');
    $db->exec('DELETE FROM backups');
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
