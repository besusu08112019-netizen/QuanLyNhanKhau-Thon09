<?php

namespace App\Services;

use RuntimeException;
use Throwable;

final class CpanelMysqlProvisioningService
{
    public const REQUIRED_PRIVILEGES = ['SELECT', 'INSERT', 'UPDATE', 'DELETE', 'CREATE', 'ALTER', 'INDEX', 'REFERENCES'];

    public function __construct(private mixed $client = null)
    {
    }

    public function enabled(array $context): bool
    {
        return $this->truthy($context['cpanel_auto_provision'] ?? false);
    }

    public function ensureDatabase(array $context): array
    {
        if (!$this->enabled($context)) {
            return ['message' => 'cPanel auto provisioning disabled', 'mode' => 'MANUAL', 'skipped' => true];
        }
        $this->validateTrustedContext($context);
        $database = (string) $context['database_name'];
        if (!$this->databaseExists($context, $database)) {
            $this->api('Mysql', 'create_database', ['name' => $database], $context);
        }
        if (!$this->databaseExists($context, $database)) {
            $this->fail('CPANEL_DATABASE_CREATE_FAILED', 'cPanel database verify failed', ['database' => $database]);
        }
        return ['message' => 'cPanel database available', 'database' => $database, 'createdOrVerified' => true];
    }

    public function ensureUser(array $context): array
    {
        if (!$this->enabled($context)) {
            return ['message' => 'cPanel auto provisioning disabled', 'mode' => 'MANUAL', 'skipped' => true];
        }
        $this->validateTrustedContext($context);
        $username = (string) $context['database_username'];
        if (!$this->userExists($context, $username)) {
            if (trim((string) ($context['database_password'] ?? '')) === '') {
                $this->fail('CPANEL_USER_PASSWORD_MISSING', 'Database password is required to create cPanel user', ['username' => $username]);
            }
            $this->api('Mysql', 'create_user', ['name' => $username, 'password' => (string) $context['database_password']], $context);
        }
        if (!$this->userExists($context, $username)) {
            $this->fail('CPANEL_USER_CREATE_FAILED', 'cPanel user verify failed', ['username' => $username]);
        }
        return ['message' => 'cPanel database user available', 'username' => $username, 'createdOrVerified' => true];
    }

    public function ensureAssociationAndPrivileges(array $context): array
    {
        if (!$this->enabled($context)) {
            return ['message' => 'cPanel auto provisioning disabled', 'mode' => 'MANUAL', 'skipped' => true];
        }
        $this->validateTrustedContext($context);
        $database = (string) $context['database_name'];
        $username = (string) $context['database_username'];
        $current = $this->getPrivileges($context, $database, $username);
        $missing = array_values(array_diff(self::REQUIRED_PRIVILEGES, $current));
        if ($missing !== []) {
            $this->api('Mysql', 'set_privileges_on_database', [
                'user' => $username,
                'database' => $database,
                'privileges' => implode(',', self::REQUIRED_PRIVILEGES),
            ], $context);
        }
        $after = $this->getPrivileges($context, $database, $username);
        $stillMissing = array_values(array_diff(self::REQUIRED_PRIVILEGES, $after));
        if ($stillMissing !== []) {
            $this->fail('CPANEL_PRIVILEGE_VERIFY_FAILED', 'cPanel privilege verify failed', [
                'database' => $database,
                'username' => $username,
                'missingPrivileges' => $stillMissing,
            ]);
        }
        return [
            'message' => 'cPanel database association and privileges verified',
            'database' => $database,
            'username' => $username,
            'privileges' => $after,
        ];
    }

    public function verify(array $context): array
    {
        if (!$this->enabled($context)) {
            return ['message' => 'cPanel auto provisioning disabled', 'mode' => 'MANUAL', 'skipped' => true];
        }
        $this->validateTrustedContext($context);
        $database = (string) $context['database_name'];
        $username = (string) $context['database_username'];
        if (!$this->databaseExists($context, $database)) {
            $this->fail('CPANEL_DATABASE_MISSING', 'cPanel database is missing', ['database' => $database]);
        }
        if (!$this->userExists($context, $username)) {
            $this->fail('CPANEL_USER_MISSING', 'cPanel user is missing', ['username' => $username]);
        }
        return $this->ensureAssociationAndPrivileges($context) + ['cpanelState' => 'PASS'];
    }

    public function databaseExists(array $context, ?string $database = null): bool
    {
        $database ??= (string) ($context['database_name'] ?? '');
        $rows = $this->api('Mysql', 'list_databases', [], $context);
        foreach ($this->rows($rows) as $row) {
            if (in_array($database, [(string) ($row['database'] ?? ''), (string) ($row['db'] ?? ''), (string) ($row['name'] ?? '')], true)) {
                return true;
            }
        }
        return false;
    }

    public function userExists(array $context, ?string $username = null): bool
    {
        $username ??= (string) ($context['database_username'] ?? '');
        $rows = $this->api('Mysql', 'list_users', [], $context);
        foreach ($this->rows($rows) as $row) {
            if (in_array($username, [(string) ($row['user'] ?? ''), (string) ($row['name'] ?? ''), (string) ($row['user_name'] ?? '')], true)) {
                return true;
            }
        }
        return false;
    }

    public function getPrivileges(array $context, ?string $database = null, ?string $username = null): array
    {
        $database ??= (string) ($context['database_name'] ?? '');
        $username ??= (string) ($context['database_username'] ?? '');
        $rows = $this->api('Mysql', 'get_privileges_on_database', ['user' => $username, 'database' => $database], $context);
        $privileges = [];
        foreach ($this->rows($rows) as $row) {
            foreach (['privilege', 'privileges', 'name'] as $key) {
                if (!isset($row[$key])) {
                    continue;
                }
                $values = is_array($row[$key]) ? $row[$key] : preg_split('/\s*,\s*|\s+/', strtoupper((string) $row[$key]));
                foreach ($values ?: [] as $privilege) {
                    $privilege = strtoupper((string) $privilege);
                    if ($privilege !== '' && $privilege !== 'ALL' && $privilege !== 'PRIVILEGES') {
                        $privileges[] = $privilege;
                    }
                }
            }
        }
        return array_values(array_unique($privileges));
    }

    public function validateTrustedContext(array $context): void
    {
        $code = strtolower(trim((string) ($context['code'] ?? '')));
        $database = (string) ($context['database_name'] ?? '');
        $username = (string) ($context['database_username'] ?? '');
        foreach (['database' => $database, 'username' => $username] as $label => $identifier) {
            if (!preg_match('/^[a-zA-Z0-9_]{1,64}$/', $identifier)) {
                $this->fail('CPANEL_INVALID_IDENTIFIER', 'Invalid cPanel MySQL identifier', [$label => $identifier]);
            }
        }
        if ($code === '' || !preg_match('/^[a-z0-9_-]{2,50}$/', $code)) {
            $this->fail('CPANEL_INVALID_TENANT_CODE', 'Invalid tenant code for cPanel provisioning', ['code' => $code]);
        }

        $prefix = $this->accountPrefix($context);
        if ($prefix === '') {
            $this->fail('CPANEL_PREFIX_MISSING', 'cPanel account prefix is required for auto provisioning');
        }
        $expectedPrefix = $prefix . '_';
        if (!str_starts_with($database, $expectedPrefix) || !str_starts_with($username, $expectedPrefix)) {
            $this->fail('CPANEL_CROSS_TENANT_IDENTIFIER', 'Database/user must belong to the cPanel account prefix', [
                'database' => $database,
                'username' => $username,
                'prefix' => $prefix,
            ]);
        }

        $suffix = str_replace('-', '_', $code);
        if ($suffix !== '' && !str_contains(strtolower(substr($database, strlen($expectedPrefix))), $suffix)) {
            $this->fail('CPANEL_CROSS_TENANT_IDENTIFIER', 'Database name does not match tenant code', ['database' => $database, 'code' => $code]);
        }
        if ($suffix !== '' && !str_contains(strtolower(substr($username, strlen($expectedPrefix))), $suffix)) {
            $this->fail('CPANEL_CROSS_TENANT_IDENTIFIER', 'Database username does not match tenant code', ['username' => $username, 'code' => $code]);
        }
    }

    public function redactForDiagnostics(mixed $value): mixed
    {
        if (is_array($value)) {
            $out = [];
            foreach ($value as $key => $item) {
                $out[$key] = preg_match('/password|secret|token|authorization|cookie/i', (string) $key) ? '[REDACTED]' : $this->redactForDiagnostics($item);
            }
            return $out;
        }
        if (is_string($value)) {
            return preg_replace('/(password|secret|token|authorization|cookie)(\s*[=:]\s*)[^,\s]+/i', '$1$2[REDACTED]', $value) ?? $value;
        }
        return $value;
    }

    private function api(string $module, string $function, array $params, array $context): array
    {
        try {
            $result = $this->client ? ($this->client)($module, $function, $params, $context) : $this->httpApi($module, $function, $params);
        } catch (CpanelMysqlProvisioningException $e) {
            throw $e;
        } catch (Throwable $e) {
            $this->fail('CPANEL_API_FAILED', 'cPanel API request failed', [
                'module' => $module,
                'function' => $function,
                'message' => $this->redactForDiagnostics($e->getMessage()),
            ]);
        }
        return is_array($result) ? $result : [];
    }

    private function httpApi(string $module, string $function, array $params): array
    {
        $host = trim((string) getenv('CPANEL_HOST'));
        $port = (int) (getenv('CPANEL_PORT') ?: 2083);
        $user = (string) (getenv('CPANEL_API_USER') ?: getenv('CPANEL_USERNAME') ?: getenv('CPANEL_USER') ?: '');
        $token = (string) getenv('CPANEL_API_TOKEN');
        if (!filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) || $port < 1 || $port > 65535 || $user === '') {
            $this->fail('CPANEL_CONFIG_MISSING', 'cPanel API host or username is missing', ['host' => $host, 'username' => $user]);
        }
        if ($token === '') {
            $this->fail('CPANEL_AUTH_NOT_CONFIGURED', 'cPanel API token is not configured for server-to-server provisioning', ['host' => $host, 'username' => $user, 'authMethod' => 'API_TOKEN']);
        }

        $query = http_build_query($params);
        $url = 'https://' . $host . ':' . $port . '/execute/' . rawurlencode($module) . '/' . rawurlencode($function) . ($query !== '' ? '?' . $query : '');
        $response = extension_loaded('curl')
            ? $this->curlRequest($url, $user, $token)
            : $this->streamRequest($url, $user, $token);
        if ($response['error'] !== null) {
            $this->fail($response['code'], $response['message'], ['host' => $host, 'module' => $module, 'function' => $function, 'transport' => $response['transport']]);
        }
        if ($response['httpStatus'] < 200 || $response['httpStatus'] >= 300) {
            $code = in_array($response['httpStatus'], [401, 403], true) ? 'CPANEL_AUTH_FAILED' : 'CPANEL_HTTP_FAILED';
            $this->fail($code, 'cPanel API HTTP request failed', ['host' => $host, 'module' => $module, 'function' => $function, 'httpStatus' => $response['httpStatus']]);
        }
        $body = (string) $response['body'];
        $json = json_decode((string) $body, true);
        if (!is_array($json)) {
            $this->fail('CPANEL_API_INVALID_RESPONSE', 'cPanel API returned invalid JSON', ['module' => $module, 'function' => $function, 'httpStatus' => $response['httpStatus']]);
        }
        if ((int) ($json['status'] ?? 1) !== 1) {
            $this->fail('CPANEL_API_FAILED', (string) ($json['errors'][0] ?? $json['message'] ?? 'cPanel API failed'), ['module' => $module, 'function' => $function]);
        }
        return is_array($json['data'] ?? null) ? $json['data'] : $json;
    }

    private function curlRequest(string $url, string $user, string $token): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => [
                'Accept: application/json',
                'Authorization: cpanel ' . $user . ':' . $token,
            ],
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_FOLLOWLOCATION => false,
        ]);
        $body = curl_exec($ch);
        $errno = curl_errno($ch);
        $error = curl_error($ch);
        $httpStatus = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        if ($errno !== 0) {
            return ['transport' => 'curl', 'body' => '', 'httpStatus' => $httpStatus, 'error' => true, 'code' => $this->transportErrorCode($error), 'message' => $this->redactForDiagnostics($error)];
        }
        return ['transport' => 'curl', 'body' => is_string($body) ? $body : '', 'httpStatus' => $httpStatus, 'error' => null, 'code' => null, 'message' => null];
    }

    private function streamRequest(string $url, string $user, string $token): array
    {
        $contextOptions = [
            'http' => [
                'method' => 'GET',
                'timeout' => 30,
                'follow_location' => 0,
                'max_redirects' => 0,
                'ignore_errors' => true,
                'header' => "Authorization: cpanel " . $user . ':' . $token . "\r\nAccept: application/json\r\n",
            ],
            'ssl' => [
                'verify_peer' => true,
                'verify_peer_name' => true,
                'SNI_enabled' => true,
            ],
        ];
        $body = @file_get_contents($url, false, stream_context_create($contextOptions));
        $headers = $http_response_header ?? [];
        $status = 0;
        if (preg_match('/\s(\d{3})\s/', (string) ($headers[0] ?? ''), $matches)) {
            $status = (int) $matches[1];
        }
        if ($body === false) {
            $error = error_get_last()['message'] ?? 'cPanel API transport failed';
            return ['transport' => 'stream', 'body' => '', 'httpStatus' => $status, 'error' => true, 'code' => $this->transportErrorCode($error), 'message' => $this->redactForDiagnostics($error)];
        }
        return ['transport' => 'stream', 'body' => (string) $body, 'httpStatus' => $status, 'error' => null, 'code' => null, 'message' => null];
    }

    private function transportErrorCode(string $message): string
    {
        $lower = strtolower($message);
        if (str_contains($lower, 'timed out') || str_contains($lower, 'timeout')) {
            return 'CPANEL_TIMEOUT';
        }
        if (str_contains($lower, 'certificate') || str_contains($lower, 'ssl') || str_contains($lower, 'tls')) {
            return 'CPANEL_TLS_FAILED';
        }
        if (str_contains($lower, 'getaddrinfo') || str_contains($lower, 'name or service') || str_contains($lower, 'dns')) {
            return 'CPANEL_DNS_FAILED';
        }
        return 'CPANEL_API_UNAVAILABLE';
    }

    private function rows(array $response): array
    {
        if (isset($response['data']) && is_array($response['data'])) {
            return $response['data'];
        }
        if (array_is_list($response)) {
            return $response;
        }
        return [$response];
    }

    private function accountPrefix(array $context): string
    {
        $prefix = strtolower(trim((string) ($context['cpanel_account_prefix'] ?? getenv('CPANEL_ACCOUNT_PREFIX') ?: getenv('CPANEL_USER') ?: '')));
        return preg_match('/^[a-z0-9]{1,16}$/', $prefix) ? $prefix : '';
    }

    private function truthy(mixed $value): bool
    {
        return in_array(strtolower((string) $value), ['1', 'true', 'yes', 'on'], true);
    }

    private function fail(string $code, string $message, array $details = []): never
    {
        throw new CpanelMysqlProvisioningException($code, $message, (array) $this->redactForDiagnostics($details));
    }
}

final class CpanelMysqlProvisioningException extends RuntimeException
{
    public function __construct(private string $provisioningCode, string $message, private array $details = [])
    {
        parent::__construct($message);
    }

    public function provisioningCode(): string
    {
        return $this->provisioningCode;
    }

    public function details(): array
    {
        return $this->details;
    }
}
