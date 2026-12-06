<?php
declare(strict_types=1);

namespace App\Services;

/**
 * Isolated transport for administrative drafting only.
 * Caller must enforce tenant permissions, CSRF, rate limits and data minimization.
 * Never pass citizen records or secrets into this service.
 */
final class AiAssistantService
{
    public function draft(string $request): string
    {
        $key = getenv('OPENAI_API_KEY');
        $model = getenv('OPENAI_MODEL');
        if (getenv('AI_ASSISTANT_ENABLED') !== '1' || !$key || !$model || !function_exists('curl_init')) {
            throw new \RuntimeException('Trợ lý AI chưa được cấu hình.');
        }
        $request = trim($request);
        if ($request === '' || mb_strlen($request) > 4000) {
            throw new \InvalidArgumentException('Yêu cầu phải từ 1 đến 4000 ký tự.');
        }
        $payload = json_encode([
            'model' => $model,
            'store' => false,
            'max_output_tokens' => 2000,
            'instructions' => 'Bạn là trợ lý hành chính cấp thôn. Trả lời bằng tiếng Việt. Chỉ soạn bản dự thảo; không bịa số liệu, căn cứ pháp luật hay xác nhận đã thực hiện công việc. Không yêu cầu thông tin định danh cá nhân.',
            'input' => $request,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        $ch = curl_init('https://api.openai.com/v1/responses');
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $key, 'Content-Type: application/json'],
            CURLOPT_POSTFIELDS => $payload,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 45,
            CURLOPT_FOLLOWLOCATION => false,
        ]);
        try {
            $body = curl_exec($ch);
            $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        } finally {
            curl_close($ch);
        }
        if (!is_string($body) || $status < 200 || $status >= 300) {
            throw new \RuntimeException('Không thể kết nối trợ lý AI.');
        }
        $data = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        $parts = [];
        foreach ($data['output'] ?? [] as $item) {
            if (($item['type'] ?? '') !== 'message') continue;
            foreach ($item['content'] ?? [] as $part) {
                if (($part['type'] ?? '') === 'output_text' && is_string($part['text'] ?? null)) {
                    $parts[] = $part['text'];
                }
            }
        }
        if (!$parts) throw new \RuntimeException('AI chưa trả về nội dung.');
        return implode("\n", $parts);
    }
}
