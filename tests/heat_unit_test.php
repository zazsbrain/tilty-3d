<?php
declare(strict_types=1);
/**
 * Unit tests for heat (0-100), used by the Tilty and Tilty 3D views (no server needed).
 * Usage: php tests/heat_unit_test.php      Prints one line per check, then PASS or FAIL (exit code 0 or 1).
 * Covers: validation (what save.php accepts and what it refuses with HTTP 400), automatic heat for
 * records without a saved heat (backward compatible, nothing to migrate), and any number of stages.
 */
require __DIR__ . '/../src/followup.php';
require __DIR__ . '/../src/heat.php';

$pass = 0; $fail = 0;
function check(bool $ok, string $what): void
{
    global $pass, $fail;
    echo ($ok ? 'PASS  ' : 'FAIL  ') . $what . "\n";
    $ok ? $pass++ : $fail++;
}

// ---- validation: save.php answers HTTP 400 whenever heat_parse() returns false ----
foreach ([0, 1, 50, 99, 100] as $v) {
    check(heat_parse($v) === $v, "valid heat accepted: $v");
}
foreach (['0' => 0, '50' => 50, '100' => 100, '007' => 7] as $v => $want) {
    check(heat_parse((string)$v) === $want, 'digit string from a form accepted: "' . $v . '"');
}
check(heat_parse(null) === '', 'null resets to automatic heat');
check(heat_parse('') === '', 'empty string resets to automatic heat');
foreach ([-1, -5, 101, 105, 1000, PHP_INT_MAX] as $v) {
    check(heat_parse($v) === false, "out of range refused (400): $v");
}
foreach (['abc', 'hot', '-1', '101', '50.5', ' 50', '50 ', "50\n", '5e1', '0x10', '+5', '1000', 'null'] as $v) {
    check(heat_parse($v) === false, 'bad text refused (400): ' . json_encode($v));
}
foreach ([50.0, 50.5, true, false, [50], new stdClass()] as $v) {
    check(heat_parse($v) === false, 'non-integer refused (400): ' . json_encode($v));
}

// ---- automatic heat: stage baseline 18..85, +15 urgent, +12 overdue, +8 due today ----
check(heat_baseline(0, 5) === 18 && heat_baseline(4, 5) === 85, '5 stages: baseline runs 18 -> 85');
check(heat_baseline(0, 7) === 18 && heat_baseline(6, 7) === 85 && heat_baseline(3, 7) === 52, '7 stages: baseline runs 18 -> 52 (middle) -> 85');
check(heat_baseline(0, 1) === 50, 'a single-stage pipeline sits in the middle (50)');
check(heat_baseline(9, 5) === 85 && heat_baseline(-3, 5) === 18, 'stage index outside the pipeline is clamped');
$ok = true; $prev = -1;
foreach ([2, 3, 4, 5, 6, 7, 8, 9, 12] as $n) { for ($i = 0; $i < $n; $i++) { $b = heat_baseline($i, $n); if ($b < 18 || $b > 85 || ($i && $b <= $prev)) { $ok = false; } $prev = $b; } $prev = -1; }
check($ok, 'baseline climbs steadily for any number of stages (2 to 12)');
check(heat_auto(0, 5, false, '') === 18, 'new, calm record: 18');
check(heat_auto(0, 5, true, '') === 33, 'urgent adds 15');
check(heat_auto(0, 5, false, 'overdue') === 30, 'overdue adds 12');
check(heat_auto(0, 5, false, 'today') === 26, 'due today adds 8');
check(heat_auto(0, 5, false, 'upcoming') === 18, 'an upcoming follow-up adds nothing');
check(heat_auto(4, 5, true, 'overdue') === 100, 'never above 100');

// ---- records: saved heat wins; records without heat load cleanly (backward compatible) ----
$ids = ['new', 'contacted', 'consult', 'placed', 'done'];
$today = '2026-12-13';
$old = ['id' => 'x', 'name' => 'Old record', 'status' => 'consult'];
check(!heat_is_set($old) && heat_of($old, $ids, $today) === 52, 'record without heat (older data file): automatic heat from its stage (52), no migration');
check(!array_key_exists('heat', $old), 'reading heat never writes a heat key into the record');
check(heat_of(['status' => 'consult', 'urgent' => true, 'followup_at' => '2026-12-11'], $ids, $today) === 79, 'urgent + overdue consult: 52 + 15 + 12 = 79');
check(heat_of(['status' => 'new', 'followup_at' => '2026-12-13'], $ids, $today) === 26, 'due today new record: 18 + 8 = 26');
check(heat_of(['status' => 'unknown_stage'], $ids, $today) === 18, 'unknown stage falls back to the first stage');
check(heat_of(['status' => 'placed', 'heat' => 12], $ids, $today) === 12 && heat_is_set(['heat' => 12]), 'saved heat wins over the automatic one');
check(heat_of(['status' => 'placed', 'heat' => 0], $ids, $today) === 0, 'saved heat 0 is kept (not treated as empty)');
check(heat_of(['status' => 'placed', 'heat' => 'garbage'], $ids, $today) === 68 && !heat_is_set(['heat' => 'garbage']), 'a bad hand-edited heat is ignored (automatic heat instead)');
check(heat_of(['status' => 'placed', 'heat' => 140], $ids, $today) === 68, 'an out-of-range hand-edited heat is ignored');
check(heat_of(['status' => 'placed', 'followup_at' => 'garbage'], $ids, $today) === 68, 'a bad follow-up date does not break heat');

echo "\nPASSED=$pass FAILED=$fail\n";
echo $fail === 0 ? "PASS\n" : "FAIL\n";
exit($fail === 0 ? 0 : 1);
