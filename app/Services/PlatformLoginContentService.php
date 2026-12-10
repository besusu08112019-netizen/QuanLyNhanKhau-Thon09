<?php

namespace App\Services;

use App\Repositories\PlatformSettingsRepository;
use Throwable;

final class PlatformLoginContentService
{
    public const DEFAULTS = [
        'brand_name' => 'HONG PHONG',
        'brand_tagline' => 'COMMUNITY PLATFORM',
        'eyebrow' => 'KẾT NỐI – QUẢN LÝ – VÌ CỘNG ĐỒNG',
        'headline' => "Xây dựng cộng đồng\nvăn minh, hiện đại, phát triển",
        'capability_1' => "Quản lý\ndân cư",
        'capability_2' => "Hành chính\nminh bạch",
        'capability_3' => "Số liệu\nchính xác",
        'capability_4' => "An toàn\nbảo mật",
        'slogan' => 'Vì người dân – Vì quê hương Hồng Phong',
        'quote' => "Công nghệ phục vụ con người\nvà vì một cộng đồng tốt đẹp hơn",
        'admin_title' => 'TRUNG TÂM QUẢN TRỊ',
        'platform_name' => 'Hong Phong Community Platform',
        'admin_description' => 'Quản lý và vận hành hệ thống cộng đồng',
        'footer_primary' => 'Hệ thống quản trị • Hong Phong Community Platform',
        'footer_secondary' => 'An toàn | Ổn định | Hiệu quả',
    ];

    public function __construct(private ?PlatformSettingsRepository $repository = null)
    {
        $this->repository ??= new PlatformSettingsRepository();
    }

    public function content(): array
    {
        $content = self::DEFAULTS;
        try {
            foreach ($content as $name => $fallback) {
                $value = trim((string) $this->repository->value('login_content.' . $name, $fallback));
                if ($value !== '') $content[$name] = $value;
            }
        } catch (Throwable $error) {
            error_log('[PLATFORM_LOGIN_CONTENT_FALLBACK] ' . json_encode([
                'type' => get_class($error),
                'message' => str_contains($error->getMessage(), 'PLATFORM_SETTINGS_SCHEMA_NOT_READY')
                    ? $error->getMessage()
                    : 'Platform login content read failed',
            ], JSON_UNESCAPED_SLASHES));
        }
        return $content;
    }
}
