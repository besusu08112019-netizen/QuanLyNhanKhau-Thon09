<?php
declare(strict_types=1);

use App\Core\Autoloader;
use App\Models\NotificationCenter;
use App\Services\WebPushService;

define('BASE_PATH', dirname(__DIR__));
require BASE_PATH . '/app/Core/Autoloader.php';
Autoloader::register();

$center = (new ReflectionClass(NotificationCenter::class))->newInstanceWithoutConstructor();
$service = (new ReflectionClass(WebPushService::class))->newInstanceWithoutConstructor();
$payload = $center->pushPayload(['key' => 'upcoming_70', 'count' => 4, 'detail_filters' => ['policyAlert' => 'upcoming_70']]);
$elderly = $center->pushPayload(['key' => 'upcoming_60', 'count' => 3, 'detail_filters' => ['policyAlert' => 'upcoming_60']]);
if ($elderly['title'] !== '3 người sắp đủ 60 tuổi' || $elderly['data']['url'] !== '/?notifications=1&alert=upcoming_60') {
    throw new RuntimeException('The older-person alert must link to its own list and include the count');
}
$recipient = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
$ec = openssl_pkey_get_details($recipient)['ec'];
$point = "\x04" . str_pad($ec['x'], 32, "\0", STR_PAD_LEFT) . str_pad($ec['y'], 32, "\0", STR_PAD_LEFT);
$auth = random_bytes(16);
$encode = static fn(string $value): string => rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
$encrypt = new ReflectionMethod(WebPushService::class, 'encryptPayload');
$record = $encrypt->invoke($service, json_encode($payload, JSON_THROW_ON_ERROR), [
    'p256dh' => $encode($point), 'auth' => $encode($auth),
]);
if (!$record || ord($record[20]) !== 65) throw new RuntimeException('Invalid push record header');

$sender = substr($record, 21, 65);
$prefix = hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200');
$peer = openssl_pkey_get_public("-----BEGIN PUBLIC KEY-----\n" . base64_encode($prefix . $sender) . "\n-----END PUBLIC KEY-----");
$shared = openssl_pkey_derive($peer, $recipient, 32);
$hmac = static fn(string $value, string $key): string => hash_hmac('sha256', $value, $key, true);
$ikm = $hmac("WebPush: info\0" . $point . $sender . "\x01", $hmac($shared, $auth));
$prk = $hmac($ikm, substr($record, 0, 16));
$key = substr($hmac("Content-Encoding: aes128gcm\0\x01", $prk), 0, 16);
$nonce = substr($hmac("Content-Encoding: nonce\0\x01", $prk), 0, 12);
$clear = openssl_decrypt(substr($record, 86, -16), 'aes-128-gcm', $key, OPENSSL_RAW_DATA, $nonce, substr($record, -16));
if (!$clear || substr($clear, -1) !== "\x02") throw new RuntimeException('Could not decrypt push record');
$decoded = json_decode(substr($clear, 0, -1), true, 512, JSON_THROW_ON_ERROR);
if ($decoded['title'] !== '4 người sắp đủ 70 tuổi' || $decoded['tag'] !== 'alert-upcoming_70') {
    throw new RuntimeException('The alert must include its exact count and category');
}
echo "Specific Web Push alert survives encryption and decryption.\n";
