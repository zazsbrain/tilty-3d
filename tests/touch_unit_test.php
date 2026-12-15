<?php
declare(strict_types=1);
require __DIR__ . '/../src/touch.php';
$fail = 0;
function check(bool $c, string $m): void { global $fail; if (!$c) { $fail++; echo "FAIL $m\n"; } }
foreach (['called', 'Emailed', ' met ', 'TEXTED'] as $k) { check(touch_kind($k) !== null, "accepts $k"); }
foreach (['', 'fax', 'called!', 5, null, ['called']] as $k) { check(touch_kind($k) === null, 'refuses ' . json_encode($k)); }
check(touch_heat_after(50) === 58, 'lifts heat by 8');
check(touch_heat_after(96) === 100, 'caps heat at 100');
check(touch_body('called', '') === 'Called', 'body without note');
check(touch_body('met', 'Signed') === 'Met · Signed', 'body with note');
exit($fail ? 1 : 0);
