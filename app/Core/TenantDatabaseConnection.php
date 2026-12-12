<?php

namespace App\Core;

use PDO;
use RuntimeException;

final class TenantDatabaseConnection
{
    public static function open(string $domain, string $registeredDatabase): PDO
    {
        $config = self::settings($domain, $registeredDatabase);
        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=%s', $config['host'], $config['port'], $config['database'], $config['charset']);
        return new PDO($dsn, $config['username'], $config['password'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => true,
            PDO::MYSQL_ATTR_FOUND_ROWS => true,
            PDO::MYSQL_ATTR_INIT_COMMAND => 'SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci',
        ]);
    }

    public static function protectRegistryBinding(array $actor, array $current, array $changes): array
    {
        if (($actor['platformRole'] ?? '') === 'SYSTEM_ADMIN') {
            return $changes;
        }
        $fields = [
            'code' => 'code',
            'domain' => 'domain',
            'subdomain' => 'subdomain',
            'database_name' => 'databaseName',
            'database_host' => 'databaseHost',
            'database_charset' => 'databaseCharset',
        ];
        foreach ($fields as $input => $stored) {
            if (array_key_exists($input, $changes) && (string) $changes[$input] !== (string) ($current[$stored] ?? '')) {
                throw new Authorization\ControlCenterAuthorizationException('Chỉ quản trị hệ thống được đổi cấu hình kết nối của đơn vị.', 403);
            }
        }
        return array_diff_key($changes, $fields);
    }

    public static function localVillageId(PDO $pdo, array $tenant): int
    {
        $keys = [];
        foreach (['code', 'domain'] as $field) {
            $value = trim((string) ($tenant[$field] ?? ''));
            if ($value !== '') {
                $keys[$field] = $value;
            }
        }
        if ($keys !== []) {
            $conditions = array_map(static fn(string $field): string => "$field = :$field", array_keys($keys));
            $statement = $pdo->prepare('SELECT id FROM villages WHERE ' . implode(' OR ', $conditions) . ' LIMIT 2');
            $statement->execute($keys);
            $matches = $statement->fetchAll(PDO::FETCH_COLUMN);
            if (count($matches) === 1 && (int) $matches[0] > 0) {
                return (int) $matches[0];
            }
        }
        throw new RuntimeException('No unique village matches the registered tenant.');
    }

    private static function settings(string $domain, string $registeredDatabase): array
    {
        $domain = strtolower(trim($domain));
        if ($domain !== '' && !filter_var($domain, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)) {
            throw new RuntimeException('Tên miền của đơn vị không hợp lệ.');
        }
        $tenant = $domain !== '' ? self::readTenantSettings($domain) : null;
        if ($tenant === null) {
            $host = (string) env(['TENANT_REGISTRY_DB_HOST', 'DB_HOST'], 'localhost');
            $port = (int) env(['TENANT_REGISTRY_DB_PORT', 'DB_PORT'], 3306);
            $database = trim($registeredDatabase);
            $username = (string) env(['TENANT_REGISTRY_DB_USERNAME', 'DB_USERNAME', 'DB_USER'], '');
            $password = (string) env(['TENANT_REGISTRY_DB_PASSWORD', 'DB_PASSWORD', 'DB_PASS'], '');
            $charset = (string) env(['TENANT_REGISTRY_DB_CHARSET', 'DB_CHARSET'], 'utf8mb4');
        } else {
            $host = $tenant['DB_HOST'] ?? 'localhost';
            $port = (int) ($tenant['DB_PORT'] ?? 3306);
            $database = $tenant['DB_DATABASE'] ?? $tenant['DB_NAME'] ?? '';
            $username = $tenant['DB_USERNAME'] ?? $tenant['DB_USER'] ?? '';
            $password = $tenant['DB_PASSWORD'] ?? $tenant['DB_PASS'] ?? '';
            $charset = $tenant['DB_CHARSET'] ?? 'utf8mb4';
        }
        if ((!filter_var($host, FILTER_VALIDATE_IP) && !filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME))
            || !preg_match('/\A[a-zA-Z0-9_]+\z/', $database) || !preg_match('/\A[a-zA-Z0-9_]+\z/', $charset)
            || $port < 1 || $port > 65535 || $username === '') {
            throw new RuntimeException('Cấu hình kết nối cơ sở dữ liệu không hợp lệ.');
        }
        return compact('host', 'port', 'database', 'username', 'password', 'charset');
    }

    private static function readTenantSettings(string $domain): ?array
    {
        foreach ([BASE_PATH, dirname(BASE_PATH)] as $directory) {
            $path = $directory . '/.env.' . $domain;
            if (!is_file($path)) {
                continue;
            }
            $lines = @file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
            if ($lines === false) {
                throw new RuntimeException('Không đọc được cấu hình cơ sở dữ liệu của đơn vị.');
            }
            $settings = [];
            foreach ($lines as $line) {
                $line = trim($line);
                if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
                    continue;
                }
                [$key, $value] = array_map('trim', explode('=', $line, 2));
                $key = preg_replace('/^\xEF\xBB\xBF/', '', $key) ?? $key;
                $settings[$key] = trim($value, " \t\n\r\0\x0B\"'");
            }
            return $settings;
        }
        return null;
    }
}
