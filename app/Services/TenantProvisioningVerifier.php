<?php

namespace App\Services;

use PDO;
use RuntimeException;
use Throwable;

final class TenantProvisioningVerifier
{
    private const CORE_TABLES = ['villages', 'users', 'permissions', 'settings'];
    private const HOUSEHOLD_BUSINESS_COLUMNS = [
        'owner_type',
        'household_id',
        'external_owner_name',
        'external_owner_contact',
        'external_owner_address',
        'owner_phone',
        'area_code',
    ];
    private const HOUSEHOLD_BUSINESS_INDEXES = [
        'idx_household_business_owner_type',
        'idx_household_business_household',
        'idx_household_business_area',
    ];

    public function verifyDatabaseIdentity(array $input, ?callable $connector = null): array
    {
        [$pdo, $expected, $actual] = $this->connectAndSelectDatabase($input, $connector);
        unset($pdo);

        return [
            'message' => 'Tenant database identity verified',
            'databaseIdentity' => 'PASS',
            'expectedDatabase' => $expected,
            'actualDatabase' => $actual,
        ];
    }

    public function verifySchema(array $input, ?callable $connector = null): array
    {
        [$pdo, $expected] = $this->connectAndSelectDatabase($input, $connector);

        foreach (self::CORE_TABLES as $table) {
            if (!$this->tableExists($pdo, $expected, $table)) {
                $this->fail('SCHEMA_VERIFY_FAILED', 'Missing required table: ' . $table, ['database' => $expected, 'table' => $table]);
            }
        }
        if (!$this->tableExists($pdo, $expected, 'household_business')) {
            $this->fail('SCHEMA_VERIFY_FAILED', 'Missing required table: household_business', ['database' => $expected, 'table' => 'household_business']);
        }
        foreach (self::HOUSEHOLD_BUSINESS_COLUMNS as $column) {
            $info = $this->columnInfo($pdo, $expected, 'household_business', $column);
            if ($info === null) {
                $this->fail('SCHEMA_VERIFY_FAILED', 'Missing household_business column: ' . $column, ['database' => $expected, 'table' => 'household_business', 'column' => $column]);
            }
            if ($column === 'household_id' && strtoupper((string) ($info['IS_NULLABLE'] ?? '')) !== 'YES') {
                $this->fail('SCHEMA_VERIFY_FAILED', 'household_business.household_id must be nullable', ['database' => $expected, 'table' => 'household_business', 'column' => $column, 'isNullable' => $info['IS_NULLABLE'] ?? null]);
            }
        }
        foreach (self::HOUSEHOLD_BUSINESS_INDEXES as $index) {
            if (!$this->indexExists($pdo, $expected, 'household_business', $index)) {
                $this->fail('SCHEMA_VERIFY_FAILED', 'Missing household_business index: ' . $index, ['database' => $expected, 'table' => 'household_business', 'index' => $index]);
            }
        }

        return ['message' => 'Tenant schema verified', 'schema' => 'PASS', 'database' => $expected];
    }

    public function verifySeed(array $input, ?callable $connector = null): array
    {
        [$pdo, $expected] = $this->connectAndSelectDatabase($input, $connector);
        $settings = (int) $pdo->query('SELECT COUNT(*) FROM settings')->fetchColumn();
        $permissions = (int) $pdo->query('SELECT COUNT(*) FROM permissions WHERE role="ADMIN" AND module="household_business" AND action IN ("read","create","update","delete") AND allowed=1')->fetchColumn();
        if ($settings < 1 || $permissions < 4) {
            $this->fail('SEED_VERIFY_FAILED', 'Required seed baseline is incomplete', ['database' => $expected, 'settingsRows' => $settings, 'householdBusinessAdminPermissions' => $permissions]);
        }
        return ['message' => 'Tenant seed baseline verified', 'seed' => 'PASS', 'database' => $expected];
    }

    public function verifyTenantIdentity(array $input, ?callable $connector = null): array
    {
        [$pdo, $expected] = $this->connectAndSelectDatabase($input, $connector);
        $code = (string) ($input['code'] ?? '');
        $domain = (string) ($input['domain'] ?? '');
        $stmt = $pdo->prepare('SELECT code, domain, subdomain FROM villages WHERE code=:code LIMIT 1');
        $stmt->execute(['code' => $code]);
        $row = $stmt->fetch() ?: null;
        if (!$row || (string) ($row['code'] ?? '') !== $code) {
            $this->fail('TENANT_IDENTITY_FAILED', 'Tenant identity row is missing or mismatched', ['database' => $expected, 'expectedCode' => $code, 'actualCode' => $row['code'] ?? null]);
        }
        $actualDomain = (string) ($row['domain'] ?? '');
        $actualSubdomain = (string) ($row['subdomain'] ?? '');
        if ($domain !== '' && $actualDomain !== $domain && $actualSubdomain !== $domain) {
            $this->fail('TENANT_IDENTITY_FAILED', 'Tenant domain identity is mismatched', ['database' => $expected, 'expectedDomain' => $domain, 'actualDomain' => $actualDomain, 'actualSubdomain' => $actualSubdomain]);
        }
        return ['message' => 'Tenant identity verified', 'tenantIdentity' => 'PASS', 'database' => $expected, 'code' => $code];
    }

    public function verifyPermissionBaseline(array $input, ?callable $connector = null): array
    {
        [$pdo, $expected] = $this->connectAndSelectDatabase($input, $connector);
        $count = (int) $pdo->query('SELECT COUNT(*) FROM permissions WHERE role IN ("ADMIN","OFFICER","VIEWER")')->fetchColumn();
        if ($count < 1) {
            $this->fail('PERMISSION_BASELINE_FAILED', 'Permission baseline is missing', ['database' => $expected, 'permissionRows' => $count]);
        }
        return ['message' => 'Permission baseline verified', 'permissionBaseline' => 'PASS', 'database' => $expected];
    }

    public function verifyApplicationBootstrap(array $input, ?callable $connector = null): array
    {
        [$pdo, $expected] = $this->connectAndSelectDatabase($input, $connector);
        $users = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
        if ($users < 1) {
            $this->fail('APPLICATION_BOOTSTRAP_FAILED', 'Application bootstrap user baseline is missing', ['database' => $expected, 'userRows' => $users]);
        }
        return ['message' => 'Application bootstrap verified', 'applicationBootstrap' => 'PASS', 'database' => $expected];
    }

    public function verifyEnvRegistryConsistency(array $input, ?array $registry = null, ?string $basePath = null): array
    {
        $expected = $this->expectedDatabase($input);
        if ($registry === null) {
            $this->fail('ENV_REGISTRY_MISMATCH', 'Tenant registry row is missing', ['expectedDatabase' => $expected]);
        }
        $env = $this->readTenantEnv((string) ($input['domain'] ?? ''), $basePath);
        $envDatabase = (string) ($env['DB_DATABASE'] ?? '');
        $envUsername = (string) ($env['DB_USERNAME'] ?? '');
        $registryDatabase = (string) ($registry['database_name'] ?? '');
        $tenantEnvSources = (array) ($env['__tenant_sources'] ?? []);

        if ($envDatabase === '' || $envDatabase !== $expected) {
            $this->fail('ENV_REGISTRY_MISMATCH', 'Tenant env DB does not match expected database', ['expectedDatabase' => $expected, 'envDatabase' => $envDatabase]);
        }
        if ($tenantEnvSources === []) {
            $this->fail('ENV_REGISTRY_MISMATCH', 'Tenant-specific env file is missing; default DB fallback is not allowed', ['expectedDatabase' => $expected]);
        }
        if ($registryDatabase === '' || $registryDatabase !== $expected) {
            $this->fail('ENV_REGISTRY_MISMATCH', 'Registry DB does not match expected database', ['expectedDatabase' => $expected, 'registryDatabase' => $registryDatabase]);
        }
        if ($envUsername === '') {
            $this->fail('ENV_REGISTRY_MISMATCH', 'Tenant env DB username is missing', ['expectedDatabase' => $expected]);
        }

        return [
            'message' => 'Tenant env and registry are consistent',
            'envRegistryConsistency' => 'PASS',
            'expectedDatabase' => $expected,
            'envDatabase' => $envDatabase,
            'registryDatabase' => $registryDatabase,
            'envUsername' => $envUsername,
            'tenantEnvSources' => array_map('basename', $tenantEnvSources),
        ];
    }

    public function redactForDiagnostics(mixed $value): mixed
    {
        if (is_array($value)) {
            $redacted = [];
            foreach ($value as $key => $item) {
                $redacted[$key] = preg_match('/password|secret|token/i', (string) $key) ? '[REDACTED]' : $this->redactForDiagnostics($item);
            }
            return $redacted;
        }
        if (is_string($value)) {
            return preg_replace('/(password|secret|token)(\s*[=:]\s*)[^,\s]+/i', '$1$2[REDACTED]', $value) ?? $value;
        }
        return $value;
    }

    private function connectAndSelectDatabase(array $input, ?callable $connector = null): array
    {
        $expected = $this->expectedDatabase($input);
        $this->assertCredentials($input);

        try {
            $pdo = $connector ? $connector($input) : $this->makePdo($input);
            $actual = (string) $pdo->query('SELECT DATABASE()')->fetchColumn();
        } catch (Throwable $e) {
            $this->fail('DB_ACCESS_FAILED', 'Tenant database connection failed', [
                'expectedDatabase' => $expected,
                'databaseHost' => $input['database_host'] ?? null,
                'databaseUsername' => $input['database_username'] ?? null,
                'exception' => get_class($e),
                'message' => $this->redactForDiagnostics($e->getMessage()),
            ]);
        }

        if ($actual !== $expected) {
            $this->fail('DB_IDENTITY_MISMATCH', 'Tenant database identity mismatch', [
                'expectedDatabase' => $expected,
                'actualDatabase' => $actual,
                'databaseHost' => $input['database_host'] ?? null,
                'databaseUsername' => $input['database_username'] ?? null,
            ]);
        }

        return [$pdo, $expected, $actual];
    }

    private function expectedDatabase(array $input): string
    {
        $expected = trim((string) ($input['database_name'] ?? ''));
        if ($expected === '') {
            $this->fail('DB_CONFIG_MISSING', 'Expected tenant database is missing');
        }
        return $expected;
    }

    private function assertCredentials(array $input): void
    {
        $missing = [];
        foreach (['database_host', 'database_username', 'database_password'] as $key) {
            if (!array_key_exists($key, $input) || trim((string) $input[$key]) === '') {
                $missing[] = $key;
            }
        }
        if ($missing) {
            $this->fail('DB_CREDENTIAL_MISSING', 'Tenant database credential is incomplete', [
                'missing' => $missing,
                'databaseName' => $input['database_name'] ?? null,
                'databaseUsername' => $input['database_username'] ?? null,
            ]);
        }
    }

    private function makePdo(array $input): PDO
    {
        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=%s', $input['database_host'], (int) ($input['database_port'] ?? 3306), $input['database_name'], $input['database_charset'] ?? 'utf8mb4');
        return new PDO($dsn, (string) $input['database_username'], (string) $input['database_password'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => true,
            PDO::MYSQL_ATTR_INIT_COMMAND => 'SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci',
        ]);
    }

    private function tableExists(object $pdo, string $database, string $table): bool
    {
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA=:db AND TABLE_NAME=:table');
        $stmt->execute(['db' => $database, 'table' => $table]);
        return (int) $stmt->fetchColumn() > 0;
    }

    private function columnInfo(object $pdo, string $database, string $table, string $column): ?array
    {
        $stmt = $pdo->prepare('SELECT COLUMN_NAME, IS_NULLABLE, COLUMN_TYPE FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=:db AND TABLE_NAME=:table AND COLUMN_NAME=:column LIMIT 1');
        $stmt->execute(['db' => $database, 'table' => $table, 'column' => $column]);
        $row = $stmt->fetch();
        return is_array($row) ? $row : null;
    }

    private function indexExists(object $pdo, string $database, string $table, string $index): bool
    {
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA=:db AND TABLE_NAME=:table AND INDEX_NAME=:idx');
        $stmt->execute(['db' => $database, 'table' => $table, 'idx' => $index]);
        return (int) $stmt->fetchColumn() > 0;
    }

    private function readTenantEnv(string $domain, ?string $basePath): array
    {
        $basePath ??= defined('BASE_PATH') ? BASE_PATH : dirname(__DIR__, 2);
        $host = preg_replace('/[^a-z0-9.-]/', '', strtolower(trim($domain))) ?: '';
        if ($host === '') {
            $this->fail('ENV_REGISTRY_MISMATCH', 'Tenant domain is missing');
        }

        $basePath = rtrim(str_replace('\\', '/', $basePath), '/');
        $paths = [
            dirname($basePath) . '/.env',
            $basePath . '/.env',
            dirname($basePath) . '/.env.' . $host,
            $basePath . '/.env.' . $host,
        ];
        $env = [];
        $sources = [];
        $tenantSources = [];
        foreach (array_values(array_unique($paths)) as $path) {
            if (!is_file($path) || !is_readable($path)) {
                continue;
            }
            $sources[] = $path;
            if (str_ends_with($path, '.env.' . $host)) {
                $tenantSources[] = $path;
            }
            foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
                $line = trim($line);
                if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
                    continue;
                }
                [$key, $value] = array_map('trim', explode('=', $line, 2));
                $env[$key] = trim($value, " \t\n\r\0\x0B\"'");
            }
        }
        $env['__sources'] = $sources;
        $env['__tenant_sources'] = $tenantSources;
        return $env;
    }

    private function fail(string $code, string $message, array $details = []): never
    {
        throw new TenantProvisioningVerificationException($code, $message, (array) $this->redactForDiagnostics($details));
    }
}

final class TenantProvisioningVerificationException extends RuntimeException
{
    public function __construct(private string $verificationCode, string $message, private array $details = [])
    {
        parent::__construct($message);
    }

    public function verificationCode(): string
    {
        return $this->verificationCode;
    }

    public function details(): array
    {
        return $this->details;
    }
}
