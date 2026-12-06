<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\BaseController;
use App\Core\PortalContext;
use App\Services\AiAssistantService;

final class AiAssistantController extends BaseController
{
    public function draft(): void
    {
        if (!PortalContext::isTenant() || getenv('AI_ASSISTANT_ENABLED') !== '1') {
            $this->fail('Trợ lý AI chưa được bật.', 403);
            return;
        }
        $user = $this->user();
        $this->verifyCsrfToken();
        // Initial pilot is restricted to super administrators.
        if (($user['role'] ?? '') !== 'SUPER_ADMIN') {
            $this->fail('Không có quyền sử dụng trợ lý AI.', 403);
            return;
        }
        $prompt = $this->input('prompt');
        if (!is_string($prompt) || trim($prompt) === '' || mb_strlen($prompt) > 4000) {
            $this->fail('Yêu cầu phải từ 1 đến 4000 ký tự.', 422);
            return;
        }
        // Basic identifier guard; not a complete PII detector.
        if (preg_match('/(?:\d[ .-]*){9,}/u', $prompt)) {
            $this->fail('Không nhập CCCD, số điện thoại hoặc mã định danh.', 422);
            return;
        }
        if (session_status() !== PHP_SESSION_ACTIVE) {
            $this->fail('Phiên làm việc không hợp lệ.', 403);
            return;
        }
        $now = time();
        $key = 'ai_draft_last_' . (int) $user['id'];
        if ($now - (int) ($_SESSION[$key] ?? 0) < 30) {
            $this->fail('Vui lòng đợi 30 giây giữa các yêu cầu.', 429);
            return;
        }
        $_SESSION[$key] = $now;
        try {
            $this->audit($user, 'ai_assistant', 'draft', 'Yêu cầu soạn thảo AI');
            $result = (new AiAssistantService())->draft($prompt);
            $this->ok(['draft' => $result]);
        } catch (\Throwable $e) {
            $this->fail('Không thể xử lý yêu cầu AI.', 503);
        }
    }
}
