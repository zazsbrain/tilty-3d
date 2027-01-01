<?php
declare(strict_types=1);
define('CRM_SETUP', true);
require __DIR__ . '/../src/bootstrap.php';

header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');

$missing = !is_file(setup_config_path());
$demo = !$missing && demo_enabled();
$needed = setup_needed();

if (!$demo && !$needed) {
    // Already set up: the setup page is locked.
    header('Location: index.php', true, 302);
    exit;
}

// Session without cfg() when there is no settings file yet.
if (session_status() !== PHP_SESSION_ACTIVE) {
    if ($missing) {
        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
        session_name('tilty3d');
        session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Lax']);
        ini_set('session.use_strict_mode', '1');
        session_start();
    } else {
        start_session();
    }
}
if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}

$presets = setup_presets();
$errors = [];
$notice = '';
$in = [
    'business_name' => '', 'record_word_choice' => 'Lead', 'record_word_custom' => '',
    'preset' => (string)array_key_first($presets), 'start' => 'sample',
];
$stageRows = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $sent = (string)($_POST['csrf'] ?? '');
    if ($sent === '' || !hash_equals((string)$_SESSION['csrf'], $sent)) {
        http_response_code(403);
        exit('Security token missing or expired. Go back, refresh the page, and try again.');
    }
    foreach (['business_name', 'record_word_choice', 'record_word_custom', 'preset', 'start'] as $k) {
        $in[$k] = is_scalar($_POST[$k] ?? null) ? (string)$_POST[$k] : '';
    }
    $labels = is_array($_POST['stage_label'] ?? null) ? array_values($_POST['stage_label']) : [];
    $ids = is_array($_POST['stage_id'] ?? null) ? array_values($_POST['stage_id']) : [];
    $stageRows = [];
    foreach (array_slice($labels, 0, SETUP_MAX_STAGES + 1) as $i => $l) {
        $stageRows[] = ['id' => is_scalar($ids[$i] ?? '') ? (string)($ids[$i] ?? '') : '', 'label' => is_scalar($l) ? (string)$l : ''];
    }
    $result = setup_validate($_POST);
    $errors = $result['errors'];
    if ($demo) {
        // Preview only: never write settings or data on a demo copy.
        $notice = $errors ? '' : 'preview-done';
    } elseif (!$errors) {
        if (!setup_needed()) {
            header('Location: index.php', true, 302);
            exit;
        }
        $err = setup_write_config(setup_build_config($result['values']));
        if ($err !== '') {
            $errors['save'] = $err;
        } else {
            cfg(true);
            pipeline(true);
            date_default_timezone_set((string)cfg()['timezone']);
            $dataNote = setup_prepare_data($result['values']['start'], $result['values']['preset']);
            session_regenerate_id(true);
            $_SESSION['crm_user'] = (string)cfg()['admin_user'];
            unset($_SESSION['crm_demo'], $_SESSION['demo_until']);
            $_SESSION['csrf'] = bin2hex(random_bytes(32));
            if ($dataNote !== '') {
                $_SESSION['setup_note'] = $dataNote;
            }
            header('Location: index.php?view=board', true, 302);
            exit;
        }
    }
} elseif ($_SERVER['REQUEST_METHOD'] !== 'GET' && $_SERVER['REQUEST_METHOD'] !== 'HEAD') {
    http_response_code(405);
    header('Allow: GET, POST');
    exit('Method not allowed.');
}

if ($stageRows === null) {
    $stageRows = [];
    foreach ($presets[$in['preset']]['stages'] ?? [] as $s) {
        $stageRows[] = ['id' => (string)($s['id'] ?? ''), 'label' => (string)($s['label'] ?? '')];
    }
}
$presetJson = [];
foreach ($presets as $k => $p) {
    $presetJson[$k] = array_map(fn($s) => ['id' => (string)($s['id'] ?? ''), 'label' => (string)($s['label'] ?? '')], $p['stages']);
}
$words = ['Lead', 'Client', 'Family', 'Customer', 'Contact'];
if (!in_array($in['record_word_choice'], $words, true) && $in['record_word_choice'] !== 'custom') {
    $in['record_word_choice'] = 'Lead';
}
$e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex,nofollow">
<link rel="icon" href="data:,">
<title>Set up · Tilty 3D</title>
<link rel="stylesheet" href="assets/app.css">
<link rel="stylesheet" href="assets/setup.css">
</head>
<body class="setupBody">
<?php if ($demo): ?>
<div class="setupPreview" role="note"><b>Preview of the Tilty 3D setup page.</b> This demo is already set up, so you can try every step, but <b>Finish saves nothing</b> here.</div>
<?php endif; ?>
<header class="header"><div class="headerTop"><span class="brand">Tilty 3D</span><span class="setupTag">First-run setup</span></div></header>
<main class="wrap setupWrap">
  <form class="panel setupPanel" method="post" action="setup.php" id="setupForm" autocomplete="off" novalidate>
    <h1>Welcome to Tilty 3D</h1>
    <p class="setupLead">A few quick choices and your board is ready. You can change all of this later in <code>config.php</code>.</p>
    <?php if ($notice === 'preview-done'): ?>
      <p class="setupDone" role="status"><b>Preview finished.</b> On a fresh copy, Finish would save these settings and sign you in. This demo is already set up, so nothing was saved or changed.</p>
    <?php endif; ?>
    <?php if ($errors): ?>
      <div class="error setupErrors" role="alert"><b>Please check:</b><ul><?php foreach ($errors as $er): ?><li><?= $e($er) ?></li><?php endforeach; ?></ul></div>
    <?php endif; ?>
    <input type="hidden" name="csrf" value="<?= $e($_SESSION['csrf']) ?>">

    <ol class="setupSteps" aria-label="Setup steps">
      <li class="on">Business</li><li>Contacts</li><li>Stages</li><li>Password</li><li>Start</li>
    </ol>

    <div class="setupGrid">
      <section class="setupCard">
        <h2><span class="num">1</span> Business name</h2>
        <label>Shown in the header and browser tab
          <input name="business_name" maxlength="60" required value="<?= $e($in['business_name']) ?>" placeholder="e.g. Harbor Care Advisors">
        </label>

        <h2><span class="num">2</span> What do you call your contacts?</h2>
        <div class="chips" role="radiogroup" aria-label="Contact word">
          <?php foreach ($words as $w): ?>
            <label class="chip"><input type="radio" name="record_word_choice" value="<?= $e($w) ?>"<?= $in['record_word_choice'] === $w ? ' checked' : '' ?>><span><?= $e($w) ?>s</span></label>
          <?php endforeach; ?>
          <label class="chip"><input type="radio" name="record_word_choice" value="custom"<?= $in['record_word_choice'] === 'custom' ? ' checked' : '' ?>><span>Other…</span></label>
        </div>
        <label class="customWord">Your own word (singular)
          <input name="record_word_custom" maxlength="20" value="<?= $e($in['record_word_custom']) ?>" placeholder="e.g. Patient">
        </label>
      </section>

      <section class="setupCard">
        <h2><span class="num">3</span> Pipeline stages</h2>
        <p class="hint">Start from a preset, then rename, add, remove or reorder. The <b>last stage is the goal</b>: in Tilty 3D it is the ring nearest the gold SOLD center.</p>
        <div class="chips" role="radiogroup" aria-label="Preset">
          <?php foreach ($presets as $k => $p): ?>
            <label class="chip"><input type="radio" name="preset" value="<?= $e($k) ?>"<?= $in['preset'] === $k ? ' checked' : '' ?>><span><?= $e($p['title']) ?></span></label>
          <?php endforeach; ?>
        </div>
        <ol class="stageList" id="stageList">
          <?php foreach ($stageRows as $i => $s): ?>
          <li class="stageRow">
            <span class="swatch" aria-hidden="true"></span>
            <input type="hidden" name="stage_id[]" value="<?= $e($s['id']) ?>">
            <input name="stage_label[]" maxlength="30" value="<?= $e($s['label']) ?>" aria-label="Stage name">
            <span class="goalTag">Goal · SOLD</span>
            <button type="button" class="mini" data-move="-1" aria-label="Move up">↑</button>
            <button type="button" class="mini" data-move="1" aria-label="Move down">↓</button>
            <button type="button" class="mini danger" data-remove aria-label="Remove stage">✕</button>
          </li>
          <?php endforeach; ?>
        </ol>
        <button type="button" class="ghost" id="addStage">＋ Add stage</button>
      </section>

      <section class="setupCard">
        <h2><span class="num">4</span> Admin password</h2>
        <p class="hint">At least <?= SETUP_MIN_PASSWORD ?> characters. It is stored only as a secure hash. You sign in as <b>admin</b>.</p>
        <label>Password<input name="password" type="password" minlength="<?= SETUP_MIN_PASSWORD ?>" maxlength="<?= SETUP_MAX_PASSWORD ?>" autocomplete="new-password" required></label>
        <label>Confirm password<input name="password_confirm" type="password" minlength="<?= SETUP_MIN_PASSWORD ?>" maxlength="<?= SETUP_MAX_PASSWORD ?>" autocomplete="new-password" required></label>

        <h2><span class="num">5</span> Start with</h2>
        <div class="startChoices">
          <label class="choice"><input type="radio" name="start" value="sample"<?= $in['start'] !== 'empty' ? ' checked' : '' ?>><span><b>Sample data</b><small>Made-up contacts so you can explore every view.</small></span></label>
          <label class="choice"><input type="radio" name="start" value="empty"<?= $in['start'] === 'empty' ? ' checked' : '' ?>><span><b>An empty board</b><small>Start clean and add your own contacts.</small></span></label>
        </div>
      </section>
    </div>

    <div class="setupFoot">
      <button type="submit" class="finishBtn"><?= $demo ? 'Finish preview' : 'Finish and open my board' ?></button>
    </div>
  </form>
</main>
<script>window.SETUP_PRESETS = <?= json_encode($presetJson, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>;</script>
<script src="assets/setup.js"></script>
</body>
</html>
