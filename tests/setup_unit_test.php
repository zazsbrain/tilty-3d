<?php
declare(strict_types=1);
// Unit tests for the first-run setup: validation, locking, and refusing to overwrite a settings file.
// Usage: php tests/setup_unit_test.php
$root = dirname(__DIR__);
$tmp = sys_get_temp_dir() . '/tilty_setup_unit_' . bin2hex(random_bytes(4));
mkdir($tmp . '/data', 0770, true);
define('APP_ROOT', $root);
require $root . '/src/env.php';
require $root . '/src/setup.php';

$pass = 0; $fail = 0;
function check(bool $ok, string $what): void { global $pass, $fail; if ($ok) { $pass++; echo "PASS  $what\n"; } else { $fail++; echo "FAIL  $what\n"; } }
function form(array $o = []): array {
    return array_merge([
        'business_name' => 'Harbor Care', 'record_word_choice' => 'Client', 'preset' => 'care-placement',
        'stage_id' => ['new', 'contacted', 'done'], 'stage_label' => ['New', 'Talking', 'Placed'],
        'password' => 'correct horse battery', 'password_confirm' => 'correct horse battery', 'start' => 'empty',
    ], $o);
}

// ---- validation ----
$r = setup_validate(form());
check($r['errors'] === [], 'valid form has no errors');
check($r['values']['record_word'] === 'Client' && $r['values']['name'] === 'Harbor Care', 'business name and contact word kept');
check(password_verify('correct horse battery', $r['values']['password_hash']), 'password is stored as a password_hash that verifies');
check(!str_contains($r['values']['password_hash'], 'correct horse'), 'hash does not contain the password');
check(array_column($r['values']['stages'], 'label') === ['New', 'Talking', 'Placed'], 'stage order is kept');
check(($r['values']['stages'][0]['color'] ?? '') === '#3fa66b', 'known stage keeps its preset color');
$r = setup_validate(form(['record_word_choice' => 'custom', 'record_word_custom' => 'Patient']));
check(($r['values']['record_word'] ?? '') === 'Patient' && !$r['errors'], 'custom contact word accepted');
check((bool)setup_validate(form(['business_name' => '   ']))['errors'], 'empty business name rejected');
check((bool)setup_validate(form(['business_name' => str_repeat('a', 61)]))['errors'], 'business name over 60 characters rejected');
check((bool)setup_validate(form(['record_word_choice' => 'custom', 'record_word_custom' => '<b>x</b>']))['errors'], 'contact word with markup rejected');
check((bool)setup_validate(form(['stage_label' => ['Only'], 'stage_id' => ['only']]))['errors'], 'fewer than 2 stages rejected');
check((bool)setup_validate(form(['stage_label' => ['A', ''], 'stage_id' => ['', '']]))['errors'], 'blank stage name rejected');
check((bool)setup_validate(form(['stage_label' => ['Same', 'same'], 'stage_id' => ['', '']]))['errors'], 'duplicate stage names rejected');
check((bool)setup_validate(form(['stage_label' => array_fill(0, 13, 'S'), 'stage_id' => []]))['errors'], 'more than 12 stages rejected');
$r = setup_validate(form(['stage_label' => ['New Lead', 'New Lead 2', 'Won'], 'stage_id' => ['', '', '']]));
$ids = array_column($r['values']['stages'], 'id');
check(count($ids) === count(array_unique($ids)) && !in_array('', $ids, true) && !$r['errors'], 'new stages get unique safe ids');
check((bool)setup_validate(form(['password' => 'short', 'password_confirm' => 'short']))['errors'], 'password under 10 characters rejected');
check((bool)setup_validate(form(['password_confirm' => bin2hex(random_bytes(8))]))['errors'], 'password confirmation mismatch rejected');
check((bool)setup_validate(form(['password' => str_repeat('x', 201), 'password_confirm' => str_repeat('x', 201)]))['errors'], 'password over 200 characters rejected');
check((bool)setup_validate(form(['start' => 'everything']))['errors'], 'unknown start choice rejected');
$r = setup_validate(form(['business_name' => ['x'], 'password' => ['y']]));
check((bool)$r['errors'], 'array inputs are rejected, not fatal');

// ---- locking ----
$cfgFile = $tmp . '/config.php';
putenv('CRM_CONFIG=' . $cfgFile);
check(setup_config_path() === $cfgFile, 'CRM_CONFIG chooses the settings file');
check(setup_needed(), 'no settings file: setup needed');
$v = setup_validate(form())['values'];
check(setup_write_config(setup_build_config($v)) === '', 'first write succeeds');
check(is_file($cfgFile), 'settings file created');
check((fileperms($cfgFile) & 0777) === 0640, 'settings file mode is 0640');
$c = require $cfgFile;
check(is_array($c) && $c['name'] === 'Harbor Care' && $c['record_word'] === 'Client' && $c['pipeline'] === 'care-placement', 'written settings load and hold the answers');
check(array_column($c['presets']['care-placement']['stages'], 'label') === ['New', 'Talking', 'Placed'], 'written stages kept in order');
check(!setup_needed(), 'after setup: setup no longer needed (locked)');
$before = hash_file('sha256', $cfgFile);
check(setup_write_config("<?php return [];\n") !== '', 'second write is refused once configured');
check(hash_file('sha256', $cfgFile) === $before, 'refused write left the settings file unchanged');

// file appears mid-request: setup_needed() was true earlier, but the file exists and is configured now
check(setup_write_config(setup_build_config($v)) !== '' && hash_file('sha256', $cfgFile) === $before, 'refuses when a configured file appeared');

// existing config.php without a password: setup may finish it
copy($root . '/config.example.php', $cfgFile);
check(setup_needed(), 'settings file without a password: setup needed');
check(setup_write_config(setup_build_config($v)) === '', 'unfinished settings file can be completed');
$c = require $cfgFile;
check(($c['admin_password_hash'] ?? '') !== '', 'completed settings file has the password hash');

// demo copy is never "needed"
$d = require $root . '/config.example.php';
$d['demo_mode'] = true;
file_put_contents($cfgFile, "<?php\nreturn " . var_export($d, true) . ";\n");
check(!setup_needed(), 'demo copy without a password is not sent to setup');
$before = hash_file('sha256', $cfgFile);
check(setup_write_config(setup_build_config($v)) !== '' && hash_file('sha256', $cfgFile) === $before, 'demo settings file is never overwritten');

// broken settings file is not offered for overwrite
file_put_contents($cfgFile, "<?php\nreturn 'broken';\n");
check(!setup_needed(), 'broken settings file is not treated as unconfigured');

// password set only by environment variable
copy($root . '/config.example.php', $cfgFile);
putenv('CRM_ADMIN_PASSWORD_HASH=$2y$10$abcdefghijklmnopqrstuu');
check(!setup_needed(), 'password from CRM_ADMIN_PASSWORD_HASH counts as configured');
putenv('CRM_ADMIN_PASSWORD_HASH');

check(glob($tmp . '/.config.*.tmp') === [] && !file_exists($tmp . '/.setup.lock'), 'no temp or lock files left behind');
foreach (glob($tmp . '/*') ?: [] as $f) { @unlink($f); }
@rmdir($tmp . '/data'); @rmdir($tmp);
echo "\nPASSED=$pass FAILED=$fail\n" . ($fail ? "FAIL" : "PASS") . "\n";
exit($fail ? 1 : 0);
