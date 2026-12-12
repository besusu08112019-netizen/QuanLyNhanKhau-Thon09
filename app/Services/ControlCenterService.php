<?php

namespace App\Services;

use App\Core\RuntimePaths;
use App\Repositories\ControlCenterRepository;
use Throwable;

final class ControlCenterService
{
    public function __construct(private ?ControlCenterRepository $repository = null)
    {
        $this->repository ??= new ControlCenterRepository();
    }

    public function dashboard(): array
    {
        return $this->withFallback(
            fn(): array => $this->repository->dashboardMetrics(),
            [
                'totalUnits' => null,
                'totalHouseholds' => null,
                'totalCitizens' => null,
                'totalChildren' => null,
                'totalElderly' => null,
                'totalWorkers' => null,
                'totalPartyMembers' => null,
                'totalUsers' => null,
                'healthInsuranceRate' => null,
            ],
            'dashboard'
        );
    }

    public function units(): array
    {
        return $this->withFallback(fn(): array => $this->repository->units(), [], 'units');
    }

    public function accounts(): array
    {
        return [
            'roles' => $this->withFallback(fn(): array => $this->repository->accountRoleSummary(), $this->emptyRoles(), 'accounts'),
            'permissionDetailEnabled' => false,
        ];
    }

    public function monitoring(): array
    {
        $units = $this->withFallback(fn(): array => $this->repository->units(), [], 'tenant_monitoring');
        $database = $this->withFallback(
            fn(): array => $this->repository->databaseHealth(),
            ['ok' => false, 'error' => ['message' => 'Database diagnostics unavailable']],
            'database_health'
        );

        $storagePath = BASE_PATH . '/storage/' . RuntimePaths::tenantKey();
        $logsPath = $storagePath . '/logs';

        return [
            'version' => defined('APP_ASSET_VERSION') ? APP_ASSET_VERSION : '1',
            'runtime' => [
                'phpVersion' => PHP_VERSION,
                'serverSoftware' => $_SERVER['SERVER_SOFTWARE'] ?? 'CLI',
                'memoryLimit' => ini_get('memory_limit') ?: '',
                'timezone' => date_default_timezone_get(),
            ],
            'database' => [
                'ok' => (bool) ($database['ok'] ?? false),
                'database' => $database['attempts'][0]['database'] ?? ($database['config']['database'] ?? null),
                'message' => ($database['ok'] ?? false) ? 'Connected' : (string) ($database['error']['message'] ?? 'Unavailable'),
            ],
            'storage' => [
                'path' => $storagePath,
                'writable' => is_dir($storagePath) && is_writable($storagePath),
                'logsWritable' => is_dir($logsPath) && is_writable($logsPath),
                'freeBytes' => disk_free_space(BASE_PATH) ?: 0,
                'totalBytes' => disk_total_space(BASE_PATH) ?: 0,
            ],
            'healthCheck' => [
                'status' => ($database['ok'] ?? false) ? 'OK' : 'DEGRADED',
                'checkedAt' => date('c'),
            ],
            'tenants' => array_map(static fn(array $unit): array => [
                'id' => $unit['id'],
                'code' => $unit['code'],
                'name' => $unit['name'],
                'domain' => $unit['domain'],
                'status' => $unit['status'],
                'websiteStatus' => $unit['websiteStatus'] ?? 'UNKNOWN',
                'databaseStatus' => $unit['databaseStatus'] ?? 'UNKNOWN',
                'sslStatus' => $unit['sslStatus'] ?? 'UNKNOWN',
                'version' => $unit['version'] ?? '',
                'lastCheckedAt' => $unit['lastCheckedAt'] ?? null,
                'lastError' => $unit['lastError'] ?? '',
            ], $units),
        ];
    }

    public function audit(array $filters = []): array
    {
        return $this->withFallback(fn(): array => $this->repository->audit($filters), ['items' => []], 'audit');
    }

    public function status(): array
    {
        return [
            'status' => 'ready',
            'phase' => 'phase2',
        ];
    }

    private function emptyRoles(): array
    {
        return array_map(static fn(string $code): array => [
            'code' => $code,
            'name' => str_replace('_', ' ', ucwords(strtolower($code), '_')),
            'users' => 0,
            'status' => 'ACTIVE',
        ], ['SYSTEM_ADMIN', 'COMMUNE_ADMIN', 'VILLAGE_ADMIN', 'STAFF', 'VIEWER']);
    }

    private function withFallback(callable $callback, array $fallback, string $context): array
    {
        try {
            return $callback();
        } catch (Throwable $e) {
            error_log('[CONTROL_CENTER_SERVICE_FALLBACK] ' . json_encode([
                'context' => $context,
                'type' => get_class($e),
                'message' => $e->getMessage(),
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            return $fallback;
        }
    }
}
