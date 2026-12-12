<?php

namespace App\Core;

use RuntimeException;

final class StoredSecret
{
    private const PREFIX = 'enc:v1:';

    public static function isEncrypted(string $value): bool
    {
        return str_starts_with($value, self::PREFIX);
    }

    public static function encrypt(string $value, string $purpose): string
    {
        $nonce = random_bytes(12);
        $encrypted = openssl_encrypt($value, 'aes-256-gcm', self::key($purpose), OPENSSL_RAW_DATA, $nonce, $tag);
        if ($encrypted === false) {
            throw new RuntimeException('Could not encrypt stored secret.');
        }
        return self::PREFIX . base64_encode($nonce . $tag . $encrypted);
    }

    public static function decrypt(string $value, string $purpose): string
    {
        $data = self::isEncrypted($value) ? base64_decode(substr($value, strlen(self::PREFIX)), true) : false;
        if ($data === false || strlen($data) < 28) {
            throw new RuntimeException('Invalid encrypted secret.');
        }
        $plaintext = openssl_decrypt(substr($data, 28), 'aes-256-gcm', self::key($purpose), OPENSSL_RAW_DATA, substr($data, 0, 12), substr($data, 12, 16));
        if ($plaintext === false) {
            throw new RuntimeException('Could not decrypt stored secret.');
        }
        return $plaintext;
    }

    private static function key(string $purpose): string
    {
        $config = require BASE_PATH . '/config/app.php';
        return hash_hkdf('sha256', $config['app_key'], 32, $purpose);
    }
}
