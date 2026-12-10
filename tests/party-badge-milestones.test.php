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
