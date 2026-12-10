<?php
declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));
require BASE_PATH . '/app/Core/Autoloader.php';
\App\Core\Autoloader::register();

$class = new ReflectionClass(\App\Models\PartyMember::class);
$member = $class->newInstanceWithoutConstructor();
$resolve = $class->getMethod('resolveBadgeMilestones');
$row = [
    'party_years' => 40,
    'party_status' => 'ACTIVE',
    'joined_party_date' => '1986-11-21',
    'badge_reference_date' => '2026-12-11',
];
$actual = $resolve->invoke($member, $row, [30 => '2016-12-01'], [35 => true]);
$expected = [
    ['medal_years' => 30, 'award_date' => '2016-12-01', 'automatic' => false],
    ['medal_years' => 35, 'award_date' => null, 'automatic' => false],
    ['medal_years' => 40, 'award_date' => '2026-11-21', 'automatic' => true],
];
if ($actual !== $expected) throw new RuntimeException('Manual receipts and overrides must take precedence over anniversary defaults.');

$row['joined_party_date'] = '1996-02-29';
$row['party_years'] = 30;
$actual = $resolve->invoke($member, $row, [], []);
if ($actual[0]['award_date'] !== '2026-02-28') throw new RuntimeException('Leap-day anniversaries should use the last day of February.');
$row['badge_reference_date'] = '2026-02-28';
$actual = $resolve->invoke($member, $row, [], []);
if ($actual[0]['award_date'] !== null) throw new RuntimeException('Automatic dates apply only after the anniversary.');
echo "Party badge anniversary checks passed.\n";

$validate = $class->getMethod('validateBadgeDate');
$row['joined_party_date'] = '1986-11-21';
$row['party_years'] = 39;
$row['badge_reference_date'] = '2026-10-01';
$actual = $resolve->invoke($member, $row, [], []);
$early = $actual[array_key_last($actual)];
if ($early['medal_years'] !== 40 || $early['early_from'] !== '2025-11-21' || $early['award_date'] !== null) {
    throw new RuntimeException('The 40-year early window must be available without recording a receipt.');
}
$validate->invoke($member, $row, 40, '2025-11-21', false);
try {
    $validate->invoke($member, $row, 40, '2025-11-20', false);
    throw new RuntimeException('An award outside the 12-month window was accepted.');
} catch (InvalidArgumentException) {
}
$row['joined_party_date'] = '1956-12-01';
$row['party_years'] = 68;
$validate->invoke($member, $row, 70, '2024-12-01', false);
try {
    $validate->invoke($member, $row, 70, '2024-11-30', false);
    throw new RuntimeException('An award outside the 24-month window was accepted.');
} catch (InvalidArgumentException) {
}
echo "Early party badge checks passed.\n";
