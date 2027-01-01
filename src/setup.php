<?php
declare(strict_types=1);

/**
 * First-run setup helpers.
 *
 * A copy is "not configured" when there is no config.php (or no file at CRM_CONFIG), or when
 * config.php exists but no admin password is set (and the copy is not a public demo).
 * While a copy is not configured, the app sends visitors to public/setup.php.
 * A copy in demo mode is always treated as configured: setup.php only shows a preview there.
 */

const SETUP_MIN_PASSWORD = 10;
const SETUP_MAX_PASSWORD = 200;
const SETUP_MAX_STAGES = 12;
const SETUP_PALETTE = ['#3fa66b', '#3272bd', '#7b5cc9', '#e08a2e', '#c2415d', '#2b7a7a', '#4f46e5', '#b58900', '#0e7490', '#6d28d9', '#15803d', '#9ca3af'];

/** The settings file this copy uses: CRM_CONFIG when set, otherwise config.php in the app folder. */
function setup_config_path(): string
{
    $p = env('CRM_CONFIG');
    return $p !== '' ? $p : APP_ROOT . '/config.php';
}

/** Read a settings file without running the app. Returns the array, or null when missing or unreadable. */
function setup_read_config(string $file): ?array
{
    if (!is_file($file)) {
        return null;
    }
    try {
        $c = require $file;
    } catch (Throwable $e) {
        return null;
    }
    return is_array($c) ? $c : null;
}

function setup_truthy(mixed $v): bool
{
    return $v === true || (is_string($v) && in_array(strtolower($v), ['1', 'true', 'on', 'yes'], true));
}

/** True while this copy still needs the setup page. */
function setup_needed(): bool
{
    $file = setup_config_path();
    if (!is_file($file)) {
        return true;
    }
    $c = setup_read_config($file);
    if ($c === null) {
        return false; // broken file: let the normal error explain it, never offer to overwrite it
    }
    $demo = env('CRM_DEMO_MODE') !== '' ? setup_truthy(env('CRM_DEMO_MODE')) : setup_truthy($c['demo_mode'] ?? false);
    if ($demo) {
        return false;
    }
    $hash = env('CRM_ADMIN_PASSWORD_HASH') !== '' ? env('CRM_ADMIN_PASSWORD_HASH') : (string)($c['admin_password_hash'] ?? '');
    return trim($hash) === '';
}

/** Pipeline presets offered on the setup page (from config.example.php, or from the existing settings file). */
function setup_presets(): array
{
    $src = setup_read_config(setup_config_path()) ?? setup_read_config(APP_ROOT . '/config.example.php') ?? [];
    $out = [];
    foreach (['care-placement' => 'Care placement', 'rainbow-sales' => 'Sales pipeline'] as $key => $title) {
        $stages = $src['presets'][$key]['stages'] ?? null;
        if (is_array($stages) && $stages) {
            $out[$key] = ['title' => $title, 'stages' => array_values($stages)];
        }
    }
    if (!$out) {
        $out['care-placement'] = ['title' => 'Care placement', 'stages' => [
            ['id' => 'new', 'label' => 'New', 'color' => '#3fa66b'],
            ['id' => 'contacted', 'label' => 'Contacted', 'color' => '#3272bd'],
            ['id' => 'done', 'label' => 'Done', 'color' => '#9ca3af'],
        ]];
    }
    return $out;
}

function setup_len(string $s): int
{
    return function_exists('mb_strlen') ? mb_strlen($s, 'UTF-8') : strlen($s);
}

function setup_clean(mixed $v, int $max): string
{
    if (!is_scalar($v)) {
        return '';
    }
    $s = (string)preg_replace('/[\x00-\x1F\x7F]+/u', ' ', (string)$v);
    $s = trim((string)preg_replace('/\s+/u', ' ', $s));
    return function_exists('mb_substr') ? mb_substr($s, 0, $max + 1, 'UTF-8') : substr($s, 0, $max + 1);
}

/** Turn a stage name into a safe id: lowercase letters, digits and underscores. */
function setup_stage_id(string $label): string
{
    $s = strtolower($label);
    $s = (string)preg_replace('/[^a-z0-9]+/', '_', $s);
    return trim($s, '_');
}

/**
 * Check the submitted setup form. Returns ['errors' => [...], 'values' => cleaned values].
 * The password is never copied into 'values' except as its hash.
 */
function setup_validate(array $in): array
{
    $errors = [];
    $presets = setup_presets();

    $name = setup_clean($in['business_name'] ?? '', 60);
    if ($name === '') {
        $errors['business_name'] = 'Please enter your business name.';
    } elseif (setup_len($name) > 60) {
        $errors['business_name'] = 'The business name can be at most 60 characters.';
    }

    $choice = (string)(is_scalar($in['record_word_choice'] ?? '') ? ($in['record_word_choice'] ?? 'Lead') : '');
    $word = $choice === 'custom' ? setup_clean($in['record_word_custom'] ?? '', 20) : setup_clean($choice, 20);
    if ($word === '') {
        $errors['record_word'] = 'Please say what you call your contacts, for example Lead, Client or Family.';
    } elseif (setup_len($word) > 20) {
        $errors['record_word'] = 'That word can be at most 20 characters.';
    } elseif (!preg_match('/^[\p{L}][\p{L} \-]*$/u', $word)) {
        $errors['record_word'] = 'Use letters only for that word.';
    }

    $preset = (string)(is_scalar($in['preset'] ?? '') ? ($in['preset'] ?? '') : '');
    if (!isset($presets[$preset])) {
        $preset = (string)array_key_first($presets);
    }

    $labels = is_array($in['stage_label'] ?? null) ? array_values($in['stage_label']) : [];
    $ids = is_array($in['stage_id'] ?? null) ? array_values($in['stage_id']) : [];
    $stages = [];
    $used = [];
    $known = [];
    foreach ($presets as $pk => $p) { // the chosen preset wins when two presets share a stage id
        foreach ($p['stages'] as $s) {
            $sid = (string)($s['id'] ?? '');
            if ($pk === $preset || !isset($known[$sid])) {
                $known[$sid] = $s;
            }
        }
    }
    if (count($labels) < 2) {
        $errors['stages'] = 'Please keep at least 2 stages.';
    } elseif (count($labels) > SETUP_MAX_STAGES) {
        $errors['stages'] = 'Please use at most ' . SETUP_MAX_STAGES . ' stages.';
    }
    foreach (array_slice($labels, 0, SETUP_MAX_STAGES + 1) as $i => $raw) {
        $label = setup_clean($raw, 30);
        if ($label === '') {
            $errors['stages'] = 'Every stage needs a name.';
            continue;
        }
        if (setup_len($label) > 30) {
            $errors['stages'] = 'Stage names can be at most 30 characters.';
        }
        $id = preg_replace('/[^a-z0-9_]/', '', strtolower((string)(is_scalar($ids[$i] ?? '') ? ($ids[$i] ?? '') : ''))) ?? '';
        if ($id === '' || isset($used[$id])) {
            $base = setup_stage_id($label) ?: 'stage';
            $id = $base;
            $n = 2;
            while (isset($used[$id])) {
                $id = $base . '_' . $n++;
            }
        }
        $used[$id] = true;
        $stage = ['id' => $id, 'label' => $label];
        if (isset($known[$id]['emoji']) && $known[$id]['emoji'] !== '') {
            $stage['emoji'] = (string)$known[$id]['emoji'];
        }
        $color = (string)($known[$id]['color'] ?? '');
        $stage['color'] = preg_match('/^#[0-9a-fA-F]{6}$/', $color) ? $color : SETUP_PALETTE[count($stages) % count(SETUP_PALETTE)];
        if (isset($known[$id]['outcomes']) && is_array($known[$id]['outcomes'])) {
            $stage['outcomes'] = array_values(array_map('strval', $known[$id]['outcomes']));
        }
        $stages[] = $stage;
    }
    // Give the goal stage (last) a calm color only when it is a brand-new stage without one.
    if (count($stages) >= 2) {
        $seen = [];
        foreach ($stages as $s) {
            $k = strtolower($s['label']);
            if (isset($seen[$k])) {
                $errors['stages'] = 'Each stage needs a different name.';
            }
            $seen[$k] = true;
        }
    }

    $pw = is_string($in['password'] ?? null) ? $in['password'] : '';
    $pw2 = is_string($in['password_confirm'] ?? null) ? $in['password_confirm'] : '';
    if (strlen($pw) < SETUP_MIN_PASSWORD) {
        $errors['password'] = 'The password must be at least ' . SETUP_MIN_PASSWORD . ' characters.';
    } elseif (strlen($pw) > SETUP_MAX_PASSWORD) {
        $errors['password'] = 'The password can be at most ' . SETUP_MAX_PASSWORD . ' characters.';
    } elseif ($pw !== $pw2) {
        $errors['password_confirm'] = 'The two passwords do not match.';
    }

    $start = (string)(is_scalar($in['start'] ?? '') ? ($in['start'] ?? '') : '');
    if (!in_array($start, ['sample', 'empty'], true)) {
        $errors['start'] = 'Please choose sample data or an empty board.';
    }

    return ['errors' => $errors, 'values' => [
        'name' => $name, 'record_word' => $word, 'preset' => $preset, 'stages' => $stages, 'start' => $start,
        'password_hash' => $errors ? '' : password_hash($pw, PASSWORD_DEFAULT),
    ]];
}

/** Build the text of the new settings file from config.example.php plus the setup answers. */
function setup_build_config(array $v): string
{
    $base = setup_read_config(APP_ROOT . '/config.example.php') ?? [];
    $existing = setup_read_config(setup_config_path());
    if ($existing !== null) {
        $base = array_merge($base, $existing); // keep anything already chosen in an unfinished config.php
    }
    $base['name'] = $v['name'];
    $base['record_word'] = $v['record_word'];
    $base['admin_password_hash'] = $v['password_hash'];
    $base['pipeline'] = $v['preset'];
    $presets = is_array($base['presets'] ?? null) ? $base['presets'] : [];
    $presets[$v['preset']] = ['stages' => $v['stages']];
    $base['presets'] = $presets;
    $base['demo_mode'] = false;
    $text = "<?php\n// Tilty 3D settings, written by the setup page on " . date('Y-m-d') . ".\n// You can edit this file by hand later; see README.md.\nreturn " . var_export($base, true) . ";\n";
    $dataDir = (string)($base['data_dir'] ?? '');
    if ($dataDir === APP_ROOT . '/data' && dirname(setup_config_path()) === APP_ROOT) { // keep the settings file movable: use __DIR__ like config.example.php
        $text = str_replace(var_export($dataDir, true), "__DIR__ . '/data'", $text);
    }
    return $text;
}

/**
 * Write the settings file safely.
 * - No file yet: write a temp file, then link() it into place, which fails if the file appeared meanwhile.
 * - File exists but has no admin password: replace it under a lock, after checking again that it is still unconfigured.
 * - Anything else: refuse. An existing, configured config.php is never overwritten.
 * Returns '' on success or an error message.
 */
function setup_write_config(string $text): string
{
    if (!setup_needed()) {
        return 'This copy of Tilty 3D is already set up.';
    }
    $file = setup_config_path();
    $dir = dirname($file);
    if (!is_dir($dir) || !is_writable($dir)) {
        return 'The app folder is not writable by the web server, so the settings could not be saved. See the manual setup in README.md.';
    }
    $lock = @fopen($dir . '/.setup.lock', 'c');
    if ($lock) {
        flock($lock, LOCK_EX);
    }
    try {
        $tmp = $dir . '/.config.' . bin2hex(random_bytes(6)) . '.tmp';
        if (@file_put_contents($tmp, $text, LOCK_EX) !== strlen($text)) {
            @unlink($tmp);
            return 'The settings could not be saved. See the manual setup in README.md.';
        }
        @chmod($tmp, 0640);
        clearstatcache(true, $file);
        if (!file_exists($file)) {
            $ok = @link($tmp, $file); // atomic: fails if config.php appeared mid-request
            @unlink($tmp);
            if (!$ok) {
                return 'A settings file appeared while setup was running, so nothing was changed. Reload the page.';
            }
        } else {
            if (!setup_needed()) {
                @unlink($tmp);
                return 'This copy of Tilty 3D is already set up, or its settings file cannot be updated. Nothing was changed.';
            }
            $ok = @rename($tmp, $file);
            if (!$ok) {
                @unlink($tmp);
                return 'The settings could not be saved. Nothing was changed.';
            }
        }
        @chmod($file, 0640);
        return '';
    } finally {
        if ($lock) {
            @unlink($dir . '/.setup.lock');
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }
}

/** After setup: load the sample records for the chosen preset, or make sure the data folder exists for an empty board. */
function setup_prepare_data(string $start, string $preset): string
{
    $dir = (string)cfg()['data_dir'];
    if (!is_dir($dir) && !@mkdir($dir, 0770, true) && !is_dir($dir)) {
        return 'The data folder could not be created.';
    }
    if ($start !== 'sample') {
        return '';
    }
    if (is_file(data_path('leads')) || is_file(data_path('inbox'))) {
        return ''; // never replace data that is already there
    }
    // Use the PHP that runs the site when it is the command-line binary (PHP_BINARY is php-fpm under FPM).
    $php = '';
    foreach ([PHP_BINARY, PHP_BINDIR . '/php', PHP_BINDIR . '/php' . PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION] as $cand) {
        if ($cand !== '' && preg_match('/^php(\d+(\.\d+)?)?$/', basename($cand)) && is_executable($cand)) {
            $php = $cand;
            break;
        }
    }
    $php = $php !== '' ? $php : 'php';
    $cmd = escapeshellarg($php) . ' ' . escapeshellarg(APP_ROOT . '/tools/seed_demo.php') . ' ' . escapeshellarg($preset);
    $env = [];
    foreach ($_SERVER as $k => $val) {
        if (is_string($val) && preg_match('/^[A-Z_][A-Z0-9_]*$/', (string)$k)) {
            $env[$k] = $val;
        }
    }
    $env['CRM_CONFIG'] = setup_config_path();
    $pipes = [];
    $proc = @proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, APP_ROOT, $env);
    if (!is_resource($proc)) {
        return 'The sample data could not be loaded. Your board starts empty.';
    }
    stream_get_contents($pipes[1]);
    stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    return proc_close($proc) === 0 ? '' : 'The sample data could not be loaded. Your board starts empty.';
}
