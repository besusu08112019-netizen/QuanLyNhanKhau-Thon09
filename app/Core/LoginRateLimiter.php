<?php

namespace App\Core;

final class LoginRateLimiter
{
    private const LOGIN_WINDOW_SECONDS = 900;
    private const LOGIN_MAX_FAILURES = 8;

    public static function record(string $namespace, string $key, bool $authenticated): bool
    {
        $handle = @fopen(RuntimePaths::cacheRoot() . '/' . $namespace . '.json', 'c+');
        if ($handle === false) {
            throw new \RuntimeException('Login rate limit storage is unavailable');
        }
        try {
            if (!flock($handle, LOCK_EX)) throw new \RuntimeException('Cannot lock login rate limit storage');
            $raw = stream_get_contents($handle);
            if ($raw === false) throw new \RuntimeException('Cannot read login rate limit storage');
            $data = $raw === '' ? [] : json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
            if (!is_array($data)) throw new \RuntimeException('Invalid login rate limit storage');
            $now = time();
            $bucket = array_filter($data, static fn($row) => is_array($row) && (int) ($row['first'] ?? 0) > $now - self::LOGIN_WINDOW_SECONDS);
            if ($authenticated) {
                unset($bucket[$key]);
            } else {
                $row = $bucket[$key] ?? ['count' => 0, 'first' => $now];
                if ((int) ($row['count'] ?? 0) >= self::LOGIN_MAX_FAILURES) return false;
                $row['count'] = (int) ($row['count'] ?? 0) + 1;
                $bucket[$key] = $row;
            }
            $encoded = json_encode($bucket, JSON_THROW_ON_ERROR);
            if (!rewind($handle) || !ftruncate($handle, 0) || fwrite($handle, $encoded) !== strlen($encoded) || !fflush($handle)) {
                throw new \RuntimeException('Cannot save login rate limit storage');
            }
            return true;
        } finally {
            fclose($handle);
        }
    }
}
