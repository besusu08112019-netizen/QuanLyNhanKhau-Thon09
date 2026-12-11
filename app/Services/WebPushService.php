<?php

namespace App\Services;

use App\Models\PushSubscription;
use App\Core\RuntimePaths;

final class WebPushService
{
    private array $config;
    private PushSubscription $subscriptions;

    public function __construct(?PushSubscription $subscriptions = null)
    {
        $this->config = is_file(BASE_PATH . '/config/push.php') ? require BASE_PATH . '/config/push.php' : [];
        $this->subscriptions = $subscriptions ?? new PushSubscription();
    }

    public function prepare(): bool
    {
        if (!function_exists('openssl_pkey_new')) return false;
        if ($this->loadKeyPair($this->config)) return true;
        $file = RuntimePaths::storageRoot() . '/web-push-keys.json';
        $handle = @fopen($file, 'c+b');
        if (!$handle) return false;
        @chmod($file, 0600);
        try {
            if (!flock($handle, LOCK_EX)) return false;
            $stored = stream_get_contents($handle);
            if ($stored === false) return false;
            if ($stored !== '') {
                $config = json_decode($stored, true);
                return is_array($config) && $this->loadKeyPair($config);
            }
            $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
            if (!$key || !openssl_pkey_export($key, $private)) return false;
            if (!$this->loadKeyPair(['private_key_pem' => $private])) return false;
            $encoded = json_encode($this->config, JSON_THROW_ON_ERROR);
            if (fwrite($handle, $encoded) !== strlen($encoded) || !fflush($handle)) {
                ftruncate($handle, 0);
                return false;
            }
            return true;
        } finally {
            fclose($handle);
        }
    }

    private function loadKeyPair(array $config): bool
    {
        $private = trim((string)($config['private_key_pem'] ?? ''));
        $key = $private === '' ? false : @openssl_pkey_get_private($private);
        $ec = $key ? (openssl_pkey_get_details($key)['ec'] ?? []) : [];
        if (($ec['curve_oid'] ?? '') !== '1.2.840.10045.3.1.7' || !isset($ec['x'], $ec['y'])
            || strlen($ec['x']) > 32 || strlen($ec['y']) > 32) return false;

        $config['public_key'] = $this->base64Url("\x04" . str_pad($ec['x'], 32, "\0", STR_PAD_LEFT) . str_pad($ec['y'], 32, "\0", STR_PAD_LEFT));
        $this->config = $config;
        return true;
    }

    public function sendTest(int $userId, string $endpoint): ?bool
    {
        if (!PushSubscription::supportedEndpoint($endpoint) || !$this->prepare()
            || !$this->subscriptions->reserveTest($userId, $endpoint)) return null;
        foreach ($this->subscriptions->activeForUser($userId) as $subscription) {
            if ($subscription['endpoint'] !== $endpoint) continue;
            return $this->sendToSubscription($subscription, [
                'title' => 'Thông báo đẩy thử nghiệm',
                'body' => 'Điện thoại đã nhận được thông báo từ hệ thống.',
                'tag' => 'push-test',
            ]);
        }
        return null;
    }

    public function publicKey(): string
    {
        return trim((string)($this->config['public_key'] ?? ''));
    }

    public function enabled(): bool
    {
        return $this->publicKey() !== '' && trim((string)($this->config['private_key_pem'] ?? '')) !== '';
    }

    public function sendToUser(int $userId, array $payload): array
    {
        if (!$this->prepare()) {
            return ['sent' => 0, 'failed' => 0, 'disabled' => true];
        }
        $sent = 0;
        $failed = 0;
        foreach ($this->subscriptions->activeForUser($userId) as $subscription) {
            if ($this->sendToSubscription($subscription, $payload)) $sent++;
            else $failed++;
        }
        return ['sent' => $sent, 'failed' => $failed, 'disabled' => false];
    }

    public function sendToSubscription(array $subscription, array $payload, int $ttl = 60): bool
    {
        $status = $this->send($subscription, $payload, $ttl);
        $id = (int)$subscription['id'];
        if ($status >= 200 && $status < 300) {
            $this->subscriptions->touchPushed($id);
            return true;
        }
        if (in_array($status, [404, 410], true)) $this->subscriptions->deactivate($id);
        return false;
    }

    private function send(array $subscription, array $payload, int $ttl): int
    {
        $endpoint = (string)$subscription['endpoint'];
        if (!PushSubscription::supportedEndpoint($endpoint)) return 0;
        $payload['data'] ??= ['url' => '/?notifications=1'];
        $body = $this->encryptPayload(json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), $subscription);
        if ($body === null) return 0;
        $headers = [
            'TTL: ' . $ttl,
            'Content-Encoding: aes128gcm',
            'Content-Type: application/octet-stream',
            'Content-Length: ' . strlen($body),
            'Authorization: vapid t=' . $this->jwt($endpoint) . ', k=' . $this->publicKey(),
            'Crypto-Key: p256ecdsa=' . $this->publicKey(),
        ];
        $context = stream_context_create([
            'http' => [
                'method' => 'POST',
                'header' => implode("\r\n", $headers),
                'content' => $body,
                'ignore_errors' => true,
                'follow_location' => 0,
                'timeout' => 8,
            ],
        ]);
        @file_get_contents($endpoint, false, $context);
        foreach (($http_response_header ?? []) as $header) {
            if (preg_match('#^HTTP/\S+\s+(\d+)#', $header, $match)) {
                return (int)$match[1];
            }
        }
        return 0;
    }

    private function encryptPayload(string $payload, array $subscription): ?string
    {
        $recipient = base64_decode(strtr((string)($subscription['p256dh'] ?? ''), '-_', '+/'), true);
        $auth = base64_decode(strtr((string)($subscription['auth'] ?? ''), '-_', '+/'), true);
        if ($recipient === false || strlen($recipient) !== 65 || $recipient[0] !== "\x04"
            || $auth === false || strlen($auth) !== 16 || strlen($payload) > 3993) return null;

        // P-256 SubjectPublicKeyInfo prefix followed by the uncompressed recipient point.
        $spki = hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200') . $recipient;
        $peer = @openssl_pkey_get_public("-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($spki), 64, "\n") . "-----END PUBLIC KEY-----");
        $ephemeral = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        if (!$peer || !$ephemeral) return null;
        $ec = openssl_pkey_get_details($ephemeral)['ec'] ?? [];
        if (!isset($ec['x'], $ec['y'])) return null;
        $sender = "\x04" . str_pad($ec['x'], 32, "\0", STR_PAD_LEFT) . str_pad($ec['y'], 32, "\0", STR_PAD_LEFT);
        $secret = openssl_pkey_derive($peer, $ephemeral, 32);
        if ($secret === false || strlen($secret) !== 32) return null;

        // RFC 8291 single-record Web Push encryption.
        $salt = random_bytes(16);
        $ikm = hash_hkdf('sha256', $secret, 32, "WebPush: info\0" . $recipient . $sender, $auth);
        $key = hash_hkdf('sha256', $ikm, 16, "Content-Encoding: aes128gcm\0", $salt);
        $nonce = hash_hkdf('sha256', $ikm, 12, "Content-Encoding: nonce\0", $salt);
        $encrypted = openssl_encrypt($payload . "\x02", 'aes-128-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag);
        if ($encrypted === false) return null;
        return $salt . pack('NC', 4096, strlen($sender)) . $sender . $encrypted . $tag;
    }

    private function jwt(string $endpoint): string
    {
        $audience = parse_url($endpoint, PHP_URL_SCHEME) . '://' . parse_url($endpoint, PHP_URL_HOST);
        $port = parse_url($endpoint, PHP_URL_PORT);
        if ($port) $audience .= ':' . $port;
        $header = $this->base64Url(json_encode(['typ' => 'JWT', 'alg' => 'ES256'], JSON_UNESCAPED_SLASHES));
        $claims = $this->base64Url(json_encode([
            'aud' => $audience,
            'exp' => time() + 3600,
            'sub' => (string)($this->config['subject'] ?? 'mailto:admin@hongphongnb.com'),
        ], JSON_UNESCAPED_SLASHES));
        $input = $header . '.' . $claims;
        $privateKey = openssl_pkey_get_private((string)$this->config['private_key_pem']);
        if (!$privateKey || !openssl_sign($input, $der, $privateKey, OPENSSL_ALGO_SHA256)) {
            throw new \RuntimeException('Không ký được Web Push VAPID');
        }
        return $input . '.' . $this->base64Url($this->derToJose($der, 64));
    }

    private function base64Url(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    private function derToJose(string $der, int $partLength): string
    {
        $offset = 0;
        if (ord($der[$offset++]) !== 0x30) throw new \RuntimeException('Chữ ký VAPID không hợp lệ');
        $this->readLength($der, $offset);
        if (ord($der[$offset++]) !== 0x02) throw new \RuntimeException('Chữ ký VAPID không hợp lệ');
        $rLength = $this->readLength($der, $offset);
        $r = substr($der, $offset, $rLength);
        $offset += $rLength;
        if (ord($der[$offset++]) !== 0x02) throw new \RuntimeException('Chữ ký VAPID không hợp lệ');
        $sLength = $this->readLength($der, $offset);
        $s = substr($der, $offset, $sLength);
        return str_pad(ltrim($r, "\x00"), intdiv($partLength, 2), "\x00", STR_PAD_LEFT)
            . str_pad(ltrim($s, "\x00"), intdiv($partLength, 2), "\x00", STR_PAD_LEFT);
    }

    private function readLength(string $der, int &$offset): int
    {
        $length = ord($der[$offset++]);
        if ($length < 0x80) return $length;
        $bytes = $length & 0x7f;
        $length = 0;
        for ($i = 0; $i < $bytes; $i++) {
            $length = ($length << 8) | ord($der[$offset++]);
        }
        return $length;
    }
}
