<?php

namespace App\Core;

use App\Services\TenantRegistryStatusService;
use App\Services\TenantRuntimeStatusProvider;

final class TenantGuard
{
    private const LOCKED_MESSAGE = 'Đơn vị hiện đang bị khóa.';

    public static function enforce(Request $request, ?TenantRuntimeStatusProvider $statusService = null): void
    {
        if (!PortalContext::isTenant()) {
            return;
        }

        if (self::isTenantLogoRequest($request)) {
            return;
        }

        $statusService ??= new TenantRegistryStatusService();
        $maintenance = $statusService->platformMaintenance();
        if (($maintenance['enabled'] ?? false) === true) {
            self::deny($request, [
                'reason' => 'platform_maintenance',
                'message' => self::maintenanceMessage(),
                'maintenance' => $maintenance,
            ]);
        }

        $status = $statusService->statusForHost(PortalContext::host());
        if (($status['active'] ?? false) === true) {
            return;
        }

        self::deny($request, $status);
    }

    private static function deny(Request $request, array $status): void
    {
        $maintenance = $reason = strtoupper((string) ($status['reason'] ?? 'TENANT_LOCKED'));
        $maintenance = $maintenance === 'PLATFORM_MAINTENANCE';
        $message = $maintenance ? self::maintenanceMessage() : self::lockedMessage();
        $errorCode = $maintenance ? 'PLATFORM_MAINTENANCE' : (in_array($reason, ['REGISTRY_UNAVAILABLE', 'TENANT_NOT_REGISTERED', 'INVALID_HOST'], true)
            ? $reason
            : 'TENANT_LOCKED');
        $httpStatus = $maintenance ? 503 : 423;

        if (self::expectsJson($request)) {
            Response::json([
                'ok' => false,
                'success' => false,
                'error' => $errorCode,
                'message' => $message,
                'errors' => [],
                'status' => $httpStatus,
                'tenant' => $status['tenant'] ?? null,
                'maintenance' => $maintenance ? ($status['maintenance'] ?? []) : null,
            ], $httpStatus);
        }

        http_response_code($httpStatus);
        if ($maintenance) {
            header('Retry-After: 300');
        }
        header('Content-Type: text/html; charset=UTF-8');
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Pragma: no-cache');
        header('Expires: 0');
        echo $maintenance ? self::maintenancePage((array) ($status['maintenance'] ?? [])) : self::lockedPage();
        exit;
    }

    private static function expectsJson(Request $request): bool
    {
        if (str_starts_with($request->path(), '/api/')) {
            return true;
        }

        $accept = strtolower((string) ($_SERVER['HTTP_ACCEPT'] ?? ''));
        $requestedWith = strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? ''));
        return str_contains($accept, 'application/json') || $requestedWith === 'xmlhttprequest';
    }

    private static function lockedMessage(): string
    {
        return html_entity_decode('&#272;&#417;n v&#7883; hi&#7879;n &#273;ang b&#7883; kh&#243;a.', ENT_QUOTES, 'UTF-8');
    }

    private static function isTenantLogoRequest(Request $request): bool
    {
        if (!in_array(strtoupper($request->method()), ['GET', 'HEAD'], true)) {
            return false;
        }

        return (bool) preg_match(
            '#^/api/media/logo/(?:original|thumb)/\d{4}/\d{2}/[a-f0-9]{32}\.(?:png|jpg|jpeg|webp)$#i',
            $request->path()
        );
    }

    private static function maintenanceMessage(): string
    {
        return html_entity_decode('H&#7879; th&#7889;ng &#273;ang b&#7843;o tr&#236;. Vui l&#242;ng th&#7917; l&#7841;i sau.', ENT_QUOTES, 'UTF-8');
    }

    private static function maintenancePage(array $maintenance): string
    {
        $title = trim((string) ($maintenance['title'] ?? ''));
        if ($title === '') $title = html_entity_decode('H&#7879; th&#7889;ng &#273;ang b&#7843;o tr&#236;', ENT_QUOTES, 'UTF-8');
        $settings = TenantConfig::publicSettings();
        $escape = static fn(string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
        $title = $escape($title);
        $logo = trim((string) ($settings['logoUrl'] ?? ''));
        $logoHtml = $logo !== '' ? '<img src="' . $escape($logo) . '" alt="Logo đơn vị">' : '<span class="fallback">&#9881;</span>';
        $rows = '';
        foreach ([['Bắt đầu', $maintenance['startAt'] ?? ''], ['Kết thúc dự kiến', $maintenance['expectedEndAt'] ?? '']] as [$label,$value]) if (trim((string)$value) !== '') $rows .= '<div class="meta"><span>'.$label.'</span><strong>'.$escape(self::formatMaintenanceDateTime((string)$value)).'</strong></div>';
        $detail = trim((string) ($maintenance['message'] ?? ''));
        $detailHtml = $detail !== '' ? '<div class="message">'.$escape($detail).'</div>' : '';
        return '<!doctype html><html lang="vi"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>'.$title.'</title><style>*{box-sizing:border-box}body{margin:0;min-height:100vh;display:grid;place-items:center;padding:24px;background:linear-gradient(145deg,#f7fffd,#e9f8f5 52%,#eef7fb);color:#18323a;font-family:Inter,Arial,sans-serif}.panel{width:min(620px,100%);background:rgba(255,255,255,.96);border:1px solid rgba(15,118,110,.14);border-radius:26px;padding:clamp(26px,6vw,48px);box-shadow:0 24px 70px rgba(15,72,76,.14);text-align:center}.brand{display:grid;place-items:center;margin:0 auto 16px}.brand img,.fallback{width:62px;height:62px;object-fit:contain;border-radius:16px;padding:7px;background:#fff;border:1px solid #d9ebe7}.fallback{display:grid;place-items:center;color:#0f766e;font-size:30px}.tool{width:78px;height:78px;display:grid;place-items:center;margin:0 auto 20px;border-radius:24px;background:linear-gradient(135deg,#d9f7ef,#e9f2ff);color:#0f766e;font-size:38px}h1{margin:0 0 12px;font-size:clamp(28px,6vw,40px);letter-spacing:-.03em}p{margin:0;color:#5a7077;line-height:1.65}.details{display:grid;gap:10px;margin:26px 0;text-align:left}.meta,.message{padding:14px 16px;border-radius:14px;background:#f4faf9}.meta{display:flex;justify-content:space-between;gap:18px}.meta span{color:#668087}.message{white-space:pre-wrap;line-height:1.6}.thanks{margin-top:18px}.retry{margin-top:26px;border:0;border-radius:13px;padding:13px 24px;background:#0f766e;color:#fff;font-weight:750;font-size:15px;cursor:pointer;box-shadow:0 10px 24px rgba(15,118,110,.22)}@media(max-width:520px){body{padding:14px}.panel{border-radius:20px;padding:26px 20px}.brand img,.fallback{width:52px;height:52px}.meta{display:grid;gap:4px}}</style></head><body><main class="panel"><div class="brand">'.$logoHtml.'</div><div class="tool" aria-hidden="true">&#128736;</div><h1>'.$title.'</h1><p>Chúng tôi đang thực hiện một số nâng cấp để phục vụ quý vị tốt hơn.</p><div class="details">'.$rows.$detailHtml.'</div><p class="thanks">Cảm ơn quý vị đã thông cảm. Hệ thống sẽ sớm hoạt động trở lại.</p><button class="retry" type="button" onclick="location.reload()">Thử lại</button></main></body></html>';
    }

    private static function formatMaintenanceDateTime(string $value): string
    {
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})[T ](\d{2}):(\d{2})/', trim($value), $match)) {
            return $match[4] . ':' . $match[5] . ' ngày ' . $match[3] . '/' . $match[2] . '/' . $match[1];
        }
        return trim($value);
    }

    private static function lockedPage(): string
    {
        $title = html_entity_decode('H&#7879; th&#7889;ng t&#7841;m kh&#243;a', ENT_QUOTES, 'UTF-8');
        $message = html_entity_decode('&#272;&#417;n v&#7883; n&#224;y hi&#7879;n &#273;ang b&#7883; t&#7841;m kh&#243;a b&#7903;i qu&#7843;n tr&#7883; h&#7879; th&#7889;ng. Vui l&#242;ng li&#234;n h&#7879; qu&#7843;n tr&#7883; vi&#234;n &#273;&#7875; &#273;&#432;&#7907;c h&#7895; tr&#7907;.', ENT_QUOTES, 'UTF-8');
        return '<!doctype html><html lang="vi"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>' . $title . '</title><style>body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;background:#f3f6f9;color:#111827;font-family:Arial,sans-serif}.panel{width:min(560px,calc(100% - 32px));background:#fff;border:1px solid #d7dee8;border-radius:8px;padding:32px;box-shadow:0 24px 80px rgba(15,23,42,.12)}.mark{width:48px;height:48px;border-radius:8px;background:#991b1b;color:#fff;display:flex;align-items:center;justify-content:center;font-weight:700;margin-bottom:18px}h1{font-size:24px;line-height:1.25;margin:0 0 12px;text-transform:uppercase}p{font-size:16px;line-height:1.6;margin:0;color:#4b5563}</style></head><body><main class="panel"><div class="mark">!</div><h1>' . $title . '</h1><p>' . $message . '</p></main></body></html>';
    }
}
