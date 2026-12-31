<?php
declare(strict_types=1);
// Unit tests for the "Today" list ordering (src/today.php). Run: php tests/today_unit_test.php
require __DIR__ . '/../src/followup.php';
require __DIR__ . '/../src/heat.php';
require __DIR__ . '/../src/touch.php';
require __DIR__ . '/../src/today.php';
date_default_timezone_set('UTC');
$fail = 0;
function check(bool $c, string $m): void { global $fail; if (!$c) { $fail++; echo "FAIL $m\n"; } }

$today = '2026-12-18';
$stages = ['new', 'contacted', 'consult', 'placed', 'done'];
$ago = fn(int $days): string => date('c', strtotime($today . ' 12:00:00') - $days * 86400);
$lead = function (string $id, array $x = []) use ($ago): array {
    return array_merge(['id' => $id, 'name' => $id, 'status' => 'contacted', 'urgent' => false, 'phone' => '(213) 555-0100',
        'heat' => 40, 'created_at' => $ago(1), 'updated_at' => $ago(1)], $x);
};
$touch = fn(int $days): array => [['type' => 'Touch', 'kind' => 'called', 'time' => $ago($days)]];
$ids = fn(array $rows): array => array_column($rows, 'id');
$chip = function (array $rows, string $id): string { foreach ($rows as $r) { if ($r['id'] === $id) return $r['chip']; } return '(missing)'; };

$leads = [
    $lead('over_new', ['followup_at' => '2026-12-17']),
    $lead('over_old', ['followup_at' => '2026-12-10', 'urgent' => true]),          // overdue wins over urgent
    $lead('due', ['followup_at' => '2026-12-18', 'urgent' => true]),               // due today wins over urgent
    $lead('urgent_old', ['urgent' => true, 'updated_at' => $ago(3)]),
    $lead('urgent_new', ['urgent' => true, 'updated_at' => $ago(0)]),
    $lead('cool_quiet', ['heat' => 80, 'timeline' => $touch(6), 'followup_at' => '2026-12-19']),
    $lead('cool_hotter', ['heat' => 90, 'timeline' => $touch(9)]),
    $lead('cool_drift', ['heat' => 75, 'timeline' => $touch(1)]),                  // hot, no follow-up set: drifting
    $lead('warm_quiet', ['heat' => 60, 'timeline' => $touch(20)]),                 // not hot
    $lead('hot_fine', ['heat' => 85, 'timeline' => $touch(1), 'followup_at' => '2026-12-20']), // hot, touched recently, follow-up soon
    $lead('cool_touched_today', ['heat' => 88, 'timeline' => $touch(0)]),          // touched today: not cooling
    $lead('future', ['followup_at' => '2026-12-25']),
    $lead('done_overdue', ['status' => 'done', 'followup_at' => '2026-12-01', 'urgent' => true]),
    $lead('bad_date', ['followup_at' => '2026-02-30']),
];
$rows = today_list($leads, $stages, $today);
check($ids($rows) === ['over_old', 'over_new', 'due', 'urgent_new', 'urgent_old', 'cool_hotter', 'cool_quiet', 'cool_drift'],
    'order: overdue oldest first, due today, urgent newest first, cooling hottest first; got ' . implode(',', $ids($rows)));
check(count($ids($rows)) === count(array_unique($ids($rows))), 'each lead appears once');
check($chip($rows, 'over_old') === 'Overdue · Dec 10', 'overdue chip');
check($chip($rows, 'due') === 'Due today', 'due chip');
check($chip($rows, 'urgent_new') === 'Urgent', 'urgent chip');
check($chip($rows, 'cool_quiet') === 'Cooling · heat 80, no touch in 6 days', 'cooling chip with days since touch: ' . $chip($rows, 'cool_quiet'));
check($chip($rows, 'cool_drift') === 'Cooling · heat 75, no touch in 1 day', 'cooling chip, drifting: ' . $chip($rows, 'cool_drift'));
check(!in_array('done_overdue', $ids($rows), true), 'last stage (Done) is left out');
check(!in_array('cool_touched_today', $ids($rows), true), 'hot lead touched today is not cooling');

// never touched: falls back to last activity
$r = today_list([$lead('quiet_activity', ['heat' => 84, 'updated_at' => $ago(6), 'created_at' => $ago(9)])], $stages, $today);
check(count($r) === 1 && $r[0]['chip'] === 'Cooling · heat 84, no activity in 6 days, no follow-up set', 'activity fallback chip: ' . ($r[0]['chip'] ?? 'none'));

// automatic heat counts too (no saved heat): a late-stage record with an overdue follow-up gets +12, but is listed as overdue
$r = today_list([array_diff_key($lead('auto', ['status' => 'placed', 'followup_at' => '2026-12-15']), ['heat' => 1])], $stages, $today);
check(count($r) === 1 && $r[0]['reason'] === 'overdue' && $r[0]['heat'] === 80, 'record without saved heat uses automatic heat');

// phone for tel: links keeps digits and + only
$r = today_list([$lead('tel', ['urgent' => true, 'phone' => '<b>+1 (213)</b> 555-0101"'])], $stages, $today);
check($r[0]['tel'] === '+12135550101', 'tel digits only: ' . $r[0]['tel']);
$r = today_list([$lead('nop', ['urgent' => true, 'phone' => ''])], $stages, $today);
check($r[0]['tel'] === '', 'no phone gives empty tel');

// hostile text is passed through as plain data (the page escapes it when drawing)
$x = '<script>alert(1)<\/script>';
$r = today_list([$lead('xss', ['urgent' => true, 'name' => $x])], $stages, $today);
check($r[0]['name'] === $x, 'name kept as data');

// bad records are skipped, empty input gives empty list
check(today_list([], $stages, $today) === [], 'empty list');
check(today_list(['junk', ['name' => 'no id']], $stages, $today) === [], 'bad records skipped');

// unknown stage counts as the first stage, not finished
$r = today_list([$lead('unk', ['status' => 'nope', 'urgent' => true])], $stages, $today);
check(count($r) === 1, 'unknown stage is not treated as finished');

echo $fail ? "$fail failed\n" : "today unit tests passed\n";
exit($fail ? 1 : 0);
