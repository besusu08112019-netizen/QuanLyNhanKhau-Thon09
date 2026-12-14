<?php

declare(strict_types=1);

use App\Core\Autoloader;
use App\Core\RuntimePaths;
use App\Core\TenantContext;
use App\Models\NotificationCenter;
use App\Models\PushSubscription;
use App\Models\User;
use App\Services\WebPushService;
use App\Services\HealthInsuranceEligibilityService;

if (PHP_SAPI !== 'cli') exit(1);

$host = strtolower($argv[1] ?? '');
if (!filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)) exit(2);
$inspect = ($argv[2] ?? '') === '--inspect';
$now = new DateTimeImmutable('now', new DateTimeZone('Asia/Ho_Chi_Minh'));
$hour = (int)$now->format('G');
if (!$inspect && ($hour < 8 || $hour >= 18)) exit;

define('BASE_PATH', dirname(__DIR__));
define('APP_ROOT', BASE_PATH);
$_SERVER['HTTP_HOST'] = $host;
$_SERVER['SERVER_NAME'] = $host;
require BASE_PATH . '/app/Core/Autoloader.php';
require BASE_PATH . '/config/env.php';
Autoloader::register();
env_load(BASE_PATH);

try {
    if (TenantContext::id() <= 0 || TenantContext::host() !== $host) {
        throw new RuntimeException('Tenant is unavailable');
    }
    $center = new NotificationCenter();
    if ($inspect) {
        $counts = array_column($center->generated(), 'count', 'key');
        echo json_encode(['host' => $host, 'alerts' => $counts], JSON_THROW_ON_ERROR), PHP_EOL;
        exit;
    }

    $directory = RuntimePaths::storageRoot();
    $lock = fopen($directory . '/push-alert-digest.lock', 'c');
    if (!$lock) throw new RuntimeException('Could not open the delivery lock');
    if (!flock($lock, LOCK_EX | LOCK_NB)) exit;
    try {
        $file = $directory . '/push-alert-digest.json';
        $today = $now->format('Y-m-d');
        $studentYear = $now->format('Y');
        $studentStamp = $directory . '/student-bhyt-sync-year';
        if (!is_file($studentStamp) || trim((string) file_get_contents($studentStamp)) !== $studentYear) {
            try {
                (new HealthInsuranceEligibilityService())->synchronizeStudentCards($now);
                if (file_put_contents($studentStamp, $studentYear, LOCK_EX) !== strlen($studentYear)) {
                    throw new RuntimeException('Could not save student BHYT synchronization year');
                }
            } catch (Throwable $error) {
                fwrite(STDERR, 'Student BHYT synchronization failed for ' . $host . ': ' . $error->getMessage() . PHP_EOL);
            }
        }
        $renewalStamp = $directory . '/bhyt-coverage-sync-date';
        if (!is_file($renewalStamp) || trim((string) file_get_contents($renewalStamp)) !== $today) {
            try {
                $insurance = new HealthInsuranceEligibilityService();
                $updated = $insurance->renewDisabilityCards($now);
                $insurance->synchronizeIssuedHouseholdCards($now);
                $insurance->syncInsuranceNumbersFromCitizenIdentifiers();
                if (file_put_contents($renewalStamp, $today, LOCK_EX) !== strlen($today)) {
                    throw new RuntimeException('Could not save disability BHYT renewal date');
                }
                if ($updated > 0) echo 'Disability BHYT periods renewed: ' . $updated . PHP_EOL;
            } catch (Throwable $error) {
                fwrite(STDERR, 'Disability BHYT renewal failed for ' . $host . ': ' . $error->getMessage() . PHP_EOL);
            }
        }
        $state = is_file($file) ? json_decode((string)file_get_contents($file), true, 512, JSON_THROW_ON_ERROR) : [];
        $delivered = ($state['date'] ?? '') === $today ? ($state['delivered'] ?? []) : [];
        $subscriptions = new PushSubscription();
        $pending = $subscriptions->activeForDigest();
        if (!$pending) exit;

        $items = $center->generated();
        if (!$items) exit;
        $push = new WebPushService($subscriptions);
        if (!$push->prepare()) throw new RuntimeException('Push keys are unavailable');
        $users = new User();
        $eligible = [];
        foreach ($pending as $subscription) {
            $userId = (int)$subscription['user_id'];
            if (!array_key_exists($userId, $eligible)) {
                $user = $users->findById($userId);
                $eligible[$userId] = $user && ($user['status'] ?? '') === 'ACTIVE'
                    && $users->can($user, 'notification', 'read') ? $center->visibleItems($items, $user) : [];
            }
            $subscriptionId = (int)$subscription['id'];
            if (!is_array($delivered[$subscriptionId] ?? null)) $delivered[$subscriptionId] = [];
            foreach ($eligible[$userId] as $item) {
                $key = $item['key'];
                if (!empty($delivered[$subscriptionId][$key])) continue;
                if (!$push->sendToSubscription($subscription, $center->pushPayload($item), 28800)) break;

                $delivered[$subscriptionId][$key] = true;
                $temporary = $file . '.tmp';
                $encoded = json_encode(['date' => $today, 'delivered' => $delivered], JSON_THROW_ON_ERROR);
                if (file_put_contents($temporary, $encoded, LOCK_EX) !== strlen($encoded) || !rename($temporary, $file)) {
                    throw new RuntimeException('Could not save notification delivery state');
                }
            }
        }
    } finally {
        fclose($lock);
    }
} catch (Throwable $error) {
    fwrite(STDERR, 'Push alert check failed for ' . $host . ': ' . $error->getMessage() . PHP_EOL);
    exit(1);
}
