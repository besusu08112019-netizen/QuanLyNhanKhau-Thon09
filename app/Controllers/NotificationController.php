<?php

namespace App\Controllers;

use App\Core\BaseController;
use App\Models\NotificationCenter;
use App\Models\PushSubscription;
use App\Services\WebPushService;

final class NotificationController extends BaseController
{
    private NotificationCenter $notifications;

    public function __construct($request)
    {
        parent::__construct($request);
        $this->notifications = new NotificationCenter();
    }

    public function index(): void
    {
        $user = $this->requirePermission('notification', 'read');
        $this->okOrFallback(fn() => $this->notifications->list($user, $this->query()), ['items' => [], 'unread' => 0, 'total' => 0, 'generatedAt' => date('c')], 'notifications.index');
    }

    public function pushKey(): void
    {
        $this->requirePermission('notification', 'read');
        $push = new WebPushService();
        if (!$push->prepare()) $this->fail('Không khởi tạo được thông báo đẩy.', 503);
        $this->ok(['publicKey' => $push->publicKey()]);
    }

    public function subscribePush(): void
    {
        $user = $this->requirePermission('notification', 'read');
        $subscription = $this->input();
        if (!is_string($subscription['endpoint'] ?? null) || !PushSubscription::supportedEndpoint($subscription['endpoint'])) {
            $this->fail('Thiết bị chưa cung cấp kênh thông báo hợp lệ.', 422);
        }
        $keys = $subscription['keys'] ?? [];
        $publicKey = $keys['p256dh'] ?? null;
        $auth = $keys['auth'] ?? null;
        if (!is_string($publicKey) || !preg_match('/^[A-Za-z0-9_-]{87}$/D', $publicKey)
            || !is_string($auth) || !preg_match('/^[A-Za-z0-9_-]{22}$/D', $auth)) {
            $this->fail('Thiết bị chưa cung cấp đủ khóa mã hóa thông báo.', 422);
        }

        (new PushSubscription())->saveForUser((int)$user['id'], [
            'endpoint' => $subscription['endpoint'], 'keys' => ['p256dh' => $publicKey, 'auth' => $auth],
        ]);
        $this->ok(['active' => true]);
    }

    public function unsubscribePush(): void
    {
        $user = $this->requirePermission('notification', 'read');
        $endpoint = $this->input('endpoint');
        if (!is_string($endpoint) || !PushSubscription::supportedEndpoint($endpoint)) $this->fail('Kênh thông báo không hợp lệ.', 422);
        (new PushSubscription())->removeForUser((int)$user['id'], $endpoint);
        $this->ok(['active' => false]);
    }

    public function testPush(): void
    {
        $user = $this->requirePermission('notification', 'read');
        $endpoint = $this->input('endpoint');
        if (!is_string($endpoint) || !PushSubscription::supportedEndpoint($endpoint)) $this->fail('Kênh thông báo không hợp lệ.', 422);
        $items = $this->notifications->visibleItems($this->notifications->generated(), $user);
        if (!$items) $this->fail('Hiện tại thôn chưa có cảnh báo để gửi thử.', 422);

        $priority = ['urgent' => 0, 'high' => 1, 'medium' => 2];
        usort($items, static fn(array $a, array $b): int =>
            ($priority[$a['priority']] ?? 3) <=> ($priority[$b['priority']] ?? 3));
        $payload = $this->notifications->pushPayload($items[0]);
        $sent = (new WebPushService())->sendTest((int)$user['id'], $endpoint, $payload);
        if ($sent === null) $this->fail('Hãy bật thông báo trên thiết bị hoặc đợi 30 giây trước khi gửi lại.', 429);
        if (!$sent) $this->fail('Dịch vụ thông báo chưa nhận được yêu cầu. Hãy tắt rồi bật lại thông báo trên thiết bị.', 502);
        $this->ok(['sent' => true, 'title' => $payload['title']]);
    }

    public function read(string $key): void
    {
        $user = $this->requirePermission('notification', 'update');
        $this->notifications->markRead((int)$user['id'], $key);
        $this->audit($user, 'notification', 'read', 'Doc thong bao', null, ['key' => $key]);
        $this->ok(['key' => $key]);
    }

    public function dismiss(string $key): void
    {
        $user = $this->requirePermission('notification', 'update');
        $this->notifications->dismiss((int)$user['id'], $key);
        $this->audit($user, 'notification', 'dismiss', 'An thong bao', null, ['key' => $key]);
        $this->ok(['key' => $key]);
    }

    public function readAll(): void
    {
        $user = $this->requirePermission('notification', 'update');
        $this->notifications->markAllRead($user);
        $this->audit($user, 'notification', 'read_all', 'Doc tat ca thong bao');
        $this->ok(['read_all' => true]);
    }
}
