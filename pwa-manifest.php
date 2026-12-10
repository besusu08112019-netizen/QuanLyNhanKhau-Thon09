<?php

declare(strict_types=1);

define('BASE_PATH', __DIR__);
define('APP_ROOT', __DIR__);

require_once BASE_PATH . '/app/Core/Autoloader.php';
require_once BASE_PATH . '/config/env.php';

use App\Core\Autoloader;
use App\Core\PortalContext;
use App\Core\TenantConfig;
use App\Core\TenantContext;

Autoloader::register();
env_load(BASE_PATH);
PortalContext::boot();
if (PortalContext::isTenant()) {
    TenantContext::boot();
}

$settings = TenantConfig::publicSettings();
$host = strtolower((string) ($_SERVER['HTTP_HOST'] ?? TenantContext::host() ?: 'tenant'));
$namespace = trim((string) preg_replace('/[^a-z0-9]+/', '-', $host), '-') ?: 'tenant';
$manifestId = trim((string) ($settings['manifestId'] ?? ''));
if ($manifestId === '' || $manifestId === '/pwa/app') {
    $manifestId = '/pwa/' . $namespace;
}

$name = trim((string) ($settings['systemName'] ?? ''));
if ($name === '') {
    $name = TenantConfig::unitName($settings);
}
$unitName = TenantConfig::unitName($settings);
$shortName = trim((string) ($settings['hamletName'] ?? ''));
if ($shortName === '') {
    $shortName = $unitName;
}
$shortName = mb_substr($shortName !== '' ? $shortName : 'Hành chính', 0, 24, 'UTF-8');
$themeColor = trim((string) ($settings['themeColor'] ?? '#0b6b3a')) ?: '#0b6b3a';
$backgroundColor = trim((string) ($settings['backgroundColor'] ?? '#eef3f8')) ?: '#eef3f8';

$iconsVersion = '20260811-pwa-1';
$icon = static fn(string $path): string => $path . '?v=' . $iconsVersion;

$manifest = [
    'id' => $manifestId,
    'name' => $name,
    'short_name' => $shortName,
    'description' => 'Hệ thống quản lý hành chính, nhân khẩu, hộ gia đình, GIS và báo cáo.',
    'start_url' => '/?source=pwa',
    'scope' => '/',
    'display' => 'standalone',
    'display_override' => ['standalone', 'minimal-ui', 'browser'],
    'orientation' => 'any',
    'background_color' => $backgroundColor,
    'theme_color' => $themeColor,
    'categories' => ['government', 'productivity', 'utilities'],
    'lang' => 'vi',
    'dir' => 'ltr',
    'prefer_related_applications' => false,
    'icons' => [
        ['src' => $icon('/assets/icons/icon-192.png'), 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
        ['src' => $icon('/assets/icons/icon-512.png'), 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
        ['src' => $icon('/assets/icons/maskable-192.png'), 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'maskable'],
        ['src' => $icon('/assets/icons/maskable-512.png'), 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
    ],
    'shortcuts' => [
        ['name' => 'Dashboard', 'short_name' => 'Dashboard', 'url' => '/dashboard', 'icons' => [['src' => $icon('/assets/icons/icon-192.png'), 'sizes' => '192x192', 'type' => 'image/png']]],
        ['name' => 'Hộ gia đình', 'short_name' => 'Hộ dân', 'url' => '/households', 'icons' => [['src' => $icon('/assets/icons/icon-192.png'), 'sizes' => '192x192', 'type' => 'image/png']]],
        ['name' => 'GIS', 'short_name' => 'GIS', 'url' => '/gis', 'icons' => [['src' => $icon('/assets/icons/icon-192.png'), 'sizes' => '192x192', 'type' => 'image/png']]],
    ],
];

header('Content-Type: application/manifest+json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');
echo json_encode($manifest, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
