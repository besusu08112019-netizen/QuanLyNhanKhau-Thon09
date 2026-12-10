<?php

namespace App\Services;

use App\Repositories\PlatformSettingsRepository;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

final class PlatformBrandingService
{
    public const CONTROL_CENTER_LOGIN_BACKGROUND_FALLBACK = '/assets/images/control-center-login-hero.webp';

    public const ASSETS = [
        'control_center_logo' => [
            'key' => 'branding.control_center_logo',
            'folder' => 'control-center-logo',
            'prefix' => 'platform-logo',
            'maxBytes' => 2097152,
            'extensions' => ['png', 'jpg', 'jpeg', 'webp'],
            'mimes' => ['image/png', 'image/jpeg', 'image/webp'],
        ],
        'favicon' => [
            'key' => 'branding.favicon',
            'folder' => 'favicon',
            'prefix' => 'platform-favicon',
            'maxBytes' => 1048576,
            'extensions' => ['png', 'ico'],
            'mimes' => ['image/png', 'image/x-icon', 'image/vnd.microsoft.icon'],
        ],
        'default_tenant_logo' => [
            'key' => 'branding.default_tenant_logo',
            'folder' => 'default-tenant-logo',
            'prefix' => 'tenant-logo',
            'maxBytes' => 2097152,
            'extensions' => ['png', 'jpg', 'jpeg', 'webp'],
            'mimes' => ['image/png', 'image/jpeg', 'image/webp'],
        ],
        'default_login_background' => [
            'key' => 'branding.default_login_background',
            'folder' => 'default-login-background',
            'prefix' => 'login-background',
            'maxBytes' => 5242880,
            'extensions' => ['png', 'jpg', 'jpeg', 'webp'],
            'mimes' => ['image/png', 'image/jpeg', 'image/webp'],
        ],
        'control_center_login_background' => [
            'key' => 'branding.control_center_login_background',
            'folder' => 'control-center-login-background',
            'prefix' => 'control-center-login-background',
            'maxBytes' => 2097152,
            'extensions' => ['png', 'jpg', 'jpeg', 'webp'],
            'mimes' => ['image/png', 'image/jpeg', 'image/webp'],
        ],
    ];

    private const LEGACY_KEYS = [
        'control_center_logo' => 'identity.logo_url',
        'favicon' => 'identity.favicon_url',
        'default_tenant_logo' => 'identity.tenant_logo_url',
        'default_login_background' => 'identity.login_background_url',
    ];

    public function __construct(private ?PlatformSettingsRepository $repository = null)
    {
        $this->repository ??= new PlatformSettingsRepository();
    }

    public function publicBranding(): array
    {
        try {
            return $this->configuredBranding();
        } catch (Throwable $e) {
            $this->logReadinessFailure($e);
            return $this->fallbackBranding();
        }
    }

    private function configuredBranding(): array
    {
        $branding = [];
        foreach (self::ASSETS as $type => $definition) {
            $stored = (string) $this->repository->value($definition['key'], '');
            if ($stored === '' && isset(self::LEGACY_KEYS[$type])) {
                $stored = (string) $this->repository->value(self::LEGACY_KEYS[$type], '');
            }
            $branding[$type] = [
                'type' => $type,
                'configured' => $stored !== '',
                'url' => $stored !== '' ? $this->publicUrl($type, $stored) : ($type === 'control_center_login_background' ? self::CONTROL_CENTER_LOGIN_BACKGROUND_FALLBACK : ''),
                'stored' => $stored,
            ];
        }
        return $branding;
    }

    private function fallbackBranding(): array
    {
        $branding = [];
        foreach (self::ASSETS as $type => $definition) {
            $branding[$type] = [
                'type' => $type,
                'configured' => false,
                'url' => $type === 'control_center_login_background' ? self::CONTROL_CENTER_LOGIN_BACKGROUND_FALLBACK : '',
                'stored' => '',
            ];
        }
        return $branding;
    }

    private function logReadinessFailure(Throwable $e): void
    {
        error_log('[PLATFORM_BRANDING_FALLBACK] ' . json_encode([
            'code' => str_contains($e->getMessage(), 'PLATFORM_SETTINGS_SCHEMA_NOT_READY') ? 'PLATFORM_SETTINGS_SCHEMA_NOT_READY' : 'PLATFORM_SETTINGS_READ_FAILED',
            'type' => get_class($e),
            'message' => str_contains($e->getMessage(), 'PLATFORM_SETTINGS_SCHEMA_NOT_READY') ? $e->getMessage() : 'Platform settings read failed',
        ], JSON_UNESCAPED_SLASHES));
    }

    public function assetUrl(string $type): string
    {
        $asset = $this->publicBranding()[$type] ?? null;
        return is_array($asset) ? (string) ($asset['url'] ?? '') : '';
    }

    public function controlCenterLoginBackgroundUrl(): string
    {
        $asset = $this->publicBranding()['control_center_login_background'] ?? null;
        $stored = is_array($asset) ? (string) ($asset['stored'] ?? '') : '';
        if ($stored === '') {
            return self::CONTROL_CENTER_LOGIN_BACKGROUND_FALLBACK;
        }

        try {
            $this->resolveAssetPath('control_center_login_background', basename($stored));
            return $this->publicUrl('control_center_login_background', $stored);
        } catch (Throwable $e) {
            error_log('[CONTROL_CENTER_LOGIN_BACKGROUND_FALLBACK] configured asset unavailable');
            return self::CONTROL_CENTER_LOGIN_BACKGROUND_FALLBACK;
        }
    }

    public function storeUploadedAsset(string $type, array $file): array
    {
        $definition = $this->definition($type);
        $inspection = $this->inspectImage($file, $definition, $type);
        $dir = $this->assetRoot() . '/' . $definition['folder'];
        $this->ensureSafeDirectory($dir);
        $name = $definition['prefix'] . '-' . date('YmdHis') . '-' . bin2hex(random_bytes(6)) . '.' . $inspection['extension'];
        $target = $dir . '/' . $name;
        if (!move_uploaded_file((string) $file['tmp_name'], $target)) {
            throw new RuntimeException('Không lưu được file upload');
        }
        @chmod($target, 0644);
        return [
            'type' => $type,
            'stored' => $name,
            'url' => $this->publicUrl($type, $name),
            'mime' => $inspection['mime'],
            'extension' => $inspection['extension'],
            'size' => (int) $file['size'],
            'width' => $inspection['width'],
            'height' => $inspection['height'],
            'warnings' => $type === 'control_center_login_background' && $inspection['width'] < 1600
                ? ['Khuyến nghị dùng ảnh rộng tối thiểu 1600px để hiển thị tốt trên desktop.']
                : [],
        ];
    }

    public function resolveAssetPath(string $type, string $file): array
    {
        $definition = $this->definition($type);
        $name = basename($file);
        if ($name !== $file || !preg_match('/^[a-z0-9-]+\.(png|jpg|jpeg|webp|ico)$/i', $name)) {
            throw new InvalidArgumentException('Asset không hợp lệ');
        }
        $path = $this->assetRoot() . '/' . $definition['folder'] . '/' . $name;
        $base = realpath($this->assetRoot());
        $real = realpath($path);
        if (!$base || !$real || strpos($real, $base) !== 0 || !is_file($real) || !is_readable($real)) {
            throw new InvalidArgumentException('Không tìm thấy asset');
        }
        $mime = $this->mimeType($real);
        if (!in_array($mime, $definition['mimes'], true)) {
            throw new InvalidArgumentException('MIME asset không hợp lệ');
        }
        return ['path' => $real, 'mime' => $mime, 'mtime' => filemtime($real) ?: time()];
    }

    public function publicUrl(string $type, string $stored): string
    {
        if ($stored === '') return '';
        if (str_starts_with($stored, '/api/platform/assets/')) return $stored;
        if (str_starts_with($stored, '/')) return $stored;
        $path = $this->assetRoot() . '/' . $this->definition($type)['folder'] . '/' . basename($stored);
        $version = is_file($path) ? (string) filemtime($path) : (string) time();
        return '/api/platform/assets/' . rawurlencode($type) . '/' . rawurlencode(basename($stored)) . '?v=' . rawurlencode($version);
    }

    public function settingKey(string $type): string
    {
        return $this->definition($type)['key'];
    }

    public function definition(string $type): array
    {
        $type = strtolower(trim($type));
        if (!isset(self::ASSETS[$type])) {
            throw new InvalidArgumentException('Loại asset không hợp lệ');
        }
        return self::ASSETS[$type];
    }

    private function inspectImage(array $file, array $definition, string $type): array
    {
        $isLoginBackground = $type === 'control_center_login_background';
        $uploadError = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($uploadError !== UPLOAD_ERR_OK) {
            if ($uploadError === UPLOAD_ERR_NO_FILE) {
                throw new InvalidArgumentException($isLoginBackground ? 'Vui lòng chọn ảnh nền.' : 'Vui lòng chọn file ảnh hợp lệ');
            }
            if (in_array($uploadError, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
                throw new InvalidArgumentException($isLoginBackground ? 'Ảnh không được vượt quá 2 MB.' : 'Dung lượng ảnh không hợp lệ');
            }
            throw new InvalidArgumentException($isLoginBackground ? 'Không thể tải ảnh nền lên. Vui lòng thử lại.' : 'Không thể tải ảnh lên. Vui lòng thử lại.');
        }
        if (!is_uploaded_file((string) ($file['tmp_name'] ?? ''))) {
            throw new InvalidArgumentException($isLoginBackground ? 'Không thể tải ảnh nền lên. Vui lòng thử lại.' : 'Không thể tải ảnh lên. Vui lòng thử lại.');
        }
        $size = (int) ($file['size'] ?? 0);
        if ($size <= 0) {
            throw new InvalidArgumentException($isLoginBackground ? 'File ảnh không có dữ liệu.' : 'Dung lượng ảnh không hợp lệ');
        }
        if ($size > (int) $definition['maxBytes']) {
            throw new InvalidArgumentException($isLoginBackground ? 'Ảnh không được vượt quá 2 MB.' : 'Dung lượng ảnh không hợp lệ');
        }
        $original = basename((string) ($file['name'] ?? ''));
        $extension = strtolower(pathinfo($original, PATHINFO_EXTENSION));
        if ($extension === 'jpeg') $extension = 'jpg';
        if (!in_array($extension, $definition['extensions'], true)) {
            throw new InvalidArgumentException('Định dạng ảnh không được phép');
        }
        $blocked = ['php', 'phtml', 'phar', 'cgi', 'exe', 'js', 'html', 'htm', 'svg', 'sh', 'bat', 'cmd'];
        if (in_array($extension, $blocked, true)) {
            throw new InvalidArgumentException('Không cho phép upload file thực thi');
        }
        $path = (string) $file['tmp_name'];
        $mime = $this->mimeType($path);
        if (!in_array($mime, $definition['mimes'], true)) {
            throw new InvalidArgumentException('MIME ảnh không hợp lệ');
        }
        if ($extension === 'ico') {
            if (!in_array($mime, ['image/x-icon', 'image/vnd.microsoft.icon'], true)) {
                throw new InvalidArgumentException('Favicon ICO không hợp lệ');
            }
            return ['mime' => $mime, 'extension' => 'ico', 'width' => 0, 'height' => 0];
        }
        $info = @getimagesize($path);
        if (!$info || (int) ($info[0] ?? 0) < 1 || (int) ($info[1] ?? 0) < 1) {
            throw new InvalidArgumentException('File không phải ảnh hợp lệ');
        }
        return ['mime' => $mime, 'extension' => $extension, 'width' => (int) $info[0], 'height' => (int) $info[1]];
    }

    private function mimeType(string $path): string
    {
        if (class_exists(\finfo::class)) {
            $finfo = new \finfo(FILEINFO_MIME_TYPE);
            $mime = $finfo->file($path);
            if (is_string($mime) && $mime !== '') return $mime;
        }
        return mime_content_type($path) ?: 'application/octet-stream';
    }

    private function ensureSafeDirectory(string $dir): void
    {
        if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
            throw new RuntimeException('Không tạo được thư mục asset');
        }
        $root = $this->assetRoot();
        foreach ([$root, $dir] as $path) {
            $htaccess = $path . '/.htaccess';
            if (!is_file($htaccess)) {
                file_put_contents($htaccess, "Options -Indexes\nRemoveHandler .php .phtml .phar .cgi .pl .asp .aspx .jsp\nphp_flag engine off\n<FilesMatch \"\\.(php|phtml|phar|cgi|pl|asp|aspx|jsp|js|html|htm|svg)$\">\nRequire all denied\n</FilesMatch>\n");
            }
        }
    }

    private function assetRoot(): string
    {
        return rtrim((defined('BASE_PATH') ? BASE_PATH : dirname(__DIR__, 2)) . '/storage/platform-assets', '/\\');
    }
}
