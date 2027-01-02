<?php
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';

// Demo mode: a logged-out visitor who opens the board is signed in as a demo visitor automatically,
// the same way the "Try the demo" button does, and lands on the board with the Tilty 3D view selected.
// ?view=board, ?view=tilty, ?view=tilty3d or ?view=library picks the view. Only GET requests, only when demo_mode is true.
// If the demo sign-in is rate limited, the visitor goes to the login page as before.
$wantView = (string)($_GET['view'] ?? '');
if (!in_array($wantView, ['board', 'tilty', 'tilty3d', 'library'], true)) {
    $wantView = '';
}
start_session();
if (!is_logged_in() && demo_enabled() && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' && !is_json_request()) {
    if (demo_login() === '') {
        header('Location: index.php?view=' . ($wantView !== '' ? $wantView : 'tilty3d') . (($_GET['today'] ?? '') === '1' ? '&today=1' : '')); // keep a ?today=1 deep link
        exit;
    }
    header('Location: login.php');
    exit;
}
require_login();

$p = pipeline();
$stages = $p['stages'];
$leads = leads_all();
$today = date('Y-m-d'); // in the CRM's configured time zone
$dueCount = followup_due_count($leads, $today);
$anyOverdue = false;
foreach ($leads as $l) { $i = followup_info($l['followup_at'] ?? null, $today); if ($i && $i['state'] === 'overdue') { $anyOverdue = true; break; } }

$counts = array_fill_keys(array_keys($stages), 0);
foreach ($leads as $l) {
    $counts[stage_of($l)]++;
}

usort($leads, function ($a, $b) {
    $u = (int)!empty($b['urgent']) <=> (int)!empty($a['urgent']);
    if ($u !== 0) {
        return $u;
    }
    $t = fn($l) => strtotime((string)($l['note_updated_at'] ?? $l['last_activity'] ?? $l['updated_at'] ?? $l['created_at'] ?? '')) ?: 0;
    return $t($b) <=> $t($a);
});

function card(array $lead, array $stages, string $today): void
{
    $id = (string)$lead['id'];
    $s = stage_of($lead);
    $phone = (string)($lead['phone'] ?? '');
    $note = trim((string)($lead['note'] ?? ''));
    $when = human_time($lead['note_updated_at'] ?? $lead['last_activity'] ?? $lead['updated_at'] ?? null);
    $color = $stages[$s]['color'];
    $fu = followup_info($lead['followup_at'] ?? null, $today);
    ?>
  <article class="card<?= !empty($lead['urgent']) ? ' urgent' : '' ?>" id="lead-<?= h($id) ?>" style="--stage:<?= h($color) ?>;--on:<?= h(on_color($color)) ?>"
           data-stage="<?= h($s) ?>" data-id="<?= h($id) ?>" data-name="<?= h($lead['name'] ?? '') ?>" data-note="<?= h($note) ?>" data-followup="<?= h($fu['date'] ?? '') ?>">
    <button class="urgentDot" data-action="urgent" title="Mark urgent" aria-label="Toggle urgent"><?= !empty($lead['urgent']) ? '🔴' : '⚪' ?></button>
    <div class="cardTop">
      <select class="stagePill" data-action="status" aria-label="Stage">
        <?php foreach ($stages as $st): ?>
          <option value="<?= h($st['id']) ?>" <?= $st['id'] === $s ? 'selected' : '' ?>><?= h(trim($st['emoji'] . ' ' . strtoupper($st['label']))) ?></option>
        <?php endforeach; ?>
      </select>
      <?php if (!empty($lead['outcome'])): ?><span class="outcome"><?= h($lead['outcome']) ?></span><?php endif; ?>
      <span class="cardTime"><?= h($when) ?></span>
      <?php $attN = attachment_count($lead); if ($attN): ?><span class="attBadge" title="<?= $attN ?> photo<?= $attN === 1 ? '' : 's' ?> or file<?= $attN === 1 ? '' : 's' ?> attached" aria-label="<?= $attN ?> attachment<?= $attN === 1 ? '' : 's' ?>">📎 <?= $attN ?></span><?php endif; ?>
    </div>
    <div class="name"><a href="lead.php?id=<?= urlencode($id) ?>"><?= h($lead['name'] ?? 'Unnamed') ?></a></div>
    <?php if (!empty($lead['company'])): ?><div class="sub"><?= h($lead['company']) ?></div><?php endif; ?>
    <div class="fuRow"><button type="button" class="touchBtn" data-action="touch" title="Log a touch: called, emailed, met or texted" aria-label="Log a touch for <?= h($lead['name'] ?? '') ?>">✓ Touch</button><button type="button" class="fuBadge fu-<?= h($fu['state'] ?? 'none') ?>" data-action="followup" title="<?= h($fu['title'] ?? 'Set a follow-up date') ?>" aria-label="Follow-up: <?= h($fu ? $fu['text'] . ' (' . $fu['title'] . ')' : 'none set') ?>. Tap to change."><?= h($fu['text'] ?? '＋ Follow-up') ?></button></div>
    <div class="noteBox" data-action="note" role="button" tabindex="0">
      <div class="noteHead"><span>📝 <?= h(cfg()['note_label']) ?></span><span class="pencil">✏️</span></div>
      <div class="noteText"><?= $note !== '' ? nl2br(h($note)) : '<span class="muted">Tap to add the next step.</span>' ?></div>
    </div>
    <?php if ($phone || !empty($lead['email'])): ?>
    <div class="actions">
      <?php if ($phone): ?><a class="btn" href="tel:<?= h(tel($phone)) ?>" title="Call" aria-label="Call"><i>☎</i><b> Call</b></a><a class="btn" href="sms:<?= h(tel($phone)) ?>" title="Text" aria-label="Text"><i>💬</i><b> Text</b></a><?php endif; ?>
      <?php if (!empty($lead['email'])): ?><a class="btn" href="mailto:<?= h($lead['email']) ?>" title="Email" aria-label="Email"><i>✉</i><b> Email</b></a><?php endif; ?>
    </div>
    <?php endif; ?>
  </article>
<?php
}

// Everything the Tilty and Tilty 3D views need, from the same records and the same pipeline config.
$stageIds = array_keys($stages);
$viewData = ['today' => $today, 'noteLabel' => cfg()['note_label'], 'recordWord' => cfg()['record_word'], 'orbitCore' => cfg()['orbit_core_label'], 'stages' => [], 'leads' => []];
foreach ($stages as $st) {
    $viewData['stages'][] = ['id' => $st['id'], 'label' => $st['label'], 'emoji' => $st['emoji'], 'color' => $st['color'], 'on' => on_color($st['color'])];
}
foreach ($leads as $l) {
    $fu = followup_info($l['followup_at'] ?? null, $today);
    $viewData['leads'][] = [
        'id' => (string)$l['id'], 'name' => (string)($l['name'] ?? ''), 'company' => (string)($l['company'] ?? ''),
        'stage' => stage_of($l), 'urgent' => !empty($l['urgent']), 'followup' => $fu['date'] ?? '',
        'heat' => heat_of($l, $stageIds, $today), 'heatSet' => heat_is_set($l), 'note' => (string)($l['note'] ?? ''),
        'outcome' => (string)($l['outcome'] ?? ''),
        // Library view: contact links, activity depth (book thickness) and the timeline inside the open book.
        'phone' => (string)($l['phone'] ?? ''), 'tel' => tel((string)($l['phone'] ?? '')), 'email' => (string)($l['email'] ?? ''),
        'activity' => count($l['timeline'] ?? []), 'timeline' => library_timeline($l),
        'attachments' => attachments_public_list($l),
    ];
}


/** Library view: a lead's timeline, newest first, as short plain entries for the open book. */
function library_timeline(array $lead): array
{
    $t = $lead['timeline'] ?? [];
    usort($t, fn($a, $b) => (strtotime((string)($b['time'] ?? '')) ?: 0) <=> (strtotime((string)($a['time'] ?? '')) ?: 0));
    $out = [];
    foreach (array_slice($t, 0, 40) as $e) {
        $out[] = [
            'type' => ($e['type'] ?? '') === 'attachment' ? 'Attachment' : (string)($e['type'] ?? 'Note'),
            'kind' => (string)($e['kind'] ?? ''),
            'body' => (string)($e['body'] ?? ''),
            'when' => human_time($e['time'] ?? null),
        ];
    }
    return $out;
}

page_start('Board', 'board', ['views.css', 'library.css', 'attachments.css']);
?>
  <script>try { var q = new URLSearchParams(location.search).get('view'); var v = (q === 'board' || q === 'tilty' || q === 'tilty3d' || q === 'library') ? q : 'tilty3d'; if (q === v) { localStorage.setItem('tilty3d.view', q); } document.documentElement.dataset.view = (v === 'tilty' || v === 'tilty3d' || v === 'library') ? v : 'board'; } catch (e) { document.documentElement.dataset.view = 'board'; }</script>
  <div class="boardBar">
  <div class="viewSeg" id="viewSeg" role="tablist" aria-label="Choose a view">
    <button type="button" role="tab" class="viewBtn" data-view="board" aria-selected="true" title="Classic colored columns">▦ Board</button>
    <button type="button" role="tab" class="viewBtn" data-view="tilty" aria-selected="false" title="Diagonal slope: stage left to right, heat bottom to top">↗ Tilty</button>
    <button type="button" role="tab" class="viewBtn" data-view="tilty3d" aria-selected="false" title="Tilted 3D orbit: stages ring the final stage, heat is height">◎ Tilty 3D</button>
    <button type="button" role="tab" class="viewBtn" data-view="library" aria-selected="false" title="Library: each stage is a shelf, each lead is a book">▤ Library</button>
  </div>
  <nav class="stagePills" id="stagePills" aria-label="Show or hide columns">
    <button type="button" class="pill pillDue<?= $anyOverdue ? ' hasOverdue' : '' ?>" data-toggle="due" aria-pressed="false" title="Show only follow-ups that are overdue or due today">Due <span class="n"><?= $dueCount ?></span></button>
    <?php foreach ($stages as $st): ?>
    <button type="button" class="pill" data-toggle="<?= h($st['id']) ?>" aria-pressed="true" style="--stage:<?= h($st['color']) ?>"><span class="dot" aria-hidden="true"></span><?= h($st['label']) ?> <span class="n"><?= $counts[$st['id']] ?></span></button>
    <?php endforeach; ?>
    <button type="button" class="pill pillAll" data-toggle="all" aria-pressed="true">All <span class="n"><?= count($leads) ?></span></button>
  </nav>
  <button type="button" class="todayBtn" id="todayBtn" aria-expanded="false" aria-controls="todayPanel" title="Who to contact today">☀ Today <span class="n" id="todayN">0</span></button>
  <button type="button" class="tweakBtn" id="tweakBtn" aria-expanded="false" aria-controls="tweak" title="Look and feel of the Tilty views">⚙ Tweak</button>
  </div>
</header>

<main class="columns" id="columns" style="--n:<?= count($stages) ?>">
<div class="colGrid">
  <?php foreach ($stages as $st): ?>
  <section class="column" data-stage="<?= h($st['id']) ?>" style="--stage:<?= h($st['color']) ?>;--on:<?= h(on_color($st['color'])) ?>">
    <h2><span class="colTitle"><?= h(trim($st['emoji'] . ' ' . $st['label'])) ?></span> <span class="count"><?= $counts[$st['id']] ?></span></h2>
    <?php $any = false; foreach ($leads as $l) { if (stage_of($l) === $st['id']) { card($l, $stages, $today); $any = true; } } ?>
    <?php if (!$any): ?><p class="colEmpty colEmptyAll">Nothing here</p><?php endif; ?>
    <p class="colEmpty colEmptyDue" hidden>No follow-ups due</p>
  </section>
  <?php endforeach; ?>
</div>
</main>

<section class="tvWrap" id="tvWrap" aria-label="Tilty views">
  <div class="tvBar" id="tvBar"></div>
  <aside class="tweak" id="tweak" hidden aria-label="Tweak the Tilty views"><div id="tweakBody"></div></aside>
  <div class="tvStage tvTilty" id="tiltyStage"><div class="tBoard" id="tBoard"></div></div>
  <div class="tvStage tv3d" id="t3Stage">
    <canvas id="t3cv" aria-hidden="true"></canvas>
    <div class="t3cards" id="t3cards"></div>
    <div class="t3zoom"><button type="button" id="t3zoomIn" aria-label="Zoom in">+</button><button type="button" id="t3zoomOut" aria-label="Zoom out">−</button></div>
    <div class="t3legend" aria-hidden="true"><span><i class="up"></i>Hot floats above</span><span><i class="dn"></i>Cold sinks below</span><span><i class="due"></i>Due / overdue halo</span></div>
  </div>
  <section class="insp" id="insp" aria-live="polite"></section>
</section>
<section class="bsWrap" id="bsWrap" aria-label="Library view">
  <div class="bsHead">
    <div class="bsTitle"><span class="bsKicker">Tilty 3D</span><h2>Library</h2><span class="bsSample" id="bsCount"></span></div>
    <p class="bsHint">Each shelf is a stage, each book is a <?= h(strtolower(cfg()['record_word'])) ?>. Pulled-out books are overdue, due today or urgent. Tap a spine to open it.</p>
    <a class="bsAdd" href="lead.php?new=1">＋ New <?= h(strtolower(cfg()['record_word'])) ?></a>
  </div>
  <div class="bsCase" id="bsCase"></div>
  <div class="bsLegend" aria-label="Library legend">
    <span class="li"><span class="lg-thick"><i style="width:5px"></i><i style="width:9px"></i><i style="width:14px"></i></span>Thickness = activity</span>
    <span class="li"><span class="lg-high"><i style="height:9px"></i><i style="height:13px"></i><i style="height:17px"></i></span>Height = heat</span>
    <span class="li"><span class="lg-pull"></span>Pulled out = overdue, due today or urgent</span>
  </div>
</section>
<div class="bsShade" id="bsShade" hidden></div>
<div class="bsOpen" id="bsOpen" role="dialog" aria-modal="true" aria-labelledby="bsOpenTitle" hidden></div>

<script type="application/json" id="crmData"><?= json_encode($viewData, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?></script>

<div class="todayShade" id="todayShade" hidden></div>
<aside class="todayPanel" id="todayPanel" role="dialog" aria-modal="true" aria-labelledby="todayTitle" hidden>
  <div class="todayHead">
    <div><h2 id="todayTitle">Today <span class="todayCount" id="todayCount">0</span></h2><p class="todaySub" id="todaySub"></p></div>
    <button type="button" class="todayClose" id="todayClose" aria-label="Close the Today list">✕</button>
  </div>
  <ol class="todayList" id="todayList" aria-live="polite"></ol>
  <p class="todayEmpty" id="todayEmpty" hidden>Nothing due today</p>
  <p class="todayFoot">Overdue first, then due today, then urgent, then hot leads going cold. Tap a name to open the <?= h(cfg()['record_word']) ?>.</p>
</aside>
<div class="shade" id="shade"></div>
<div class="sheet" id="noteSheet" role="dialog" aria-modal="true">
  <div class="sheetTitle">📝 <?= h(cfg()['note_label']) ?> · <span id="sheetName"></span></div>
  <textarea id="noteInput" rows="6" placeholder="What happens next?"></textarea>
  <div class="sheetActions"><button class="ghost" id="noteCancel">Cancel</button><button id="noteSave">Save</button></div>
</div>
<div class="sheet" id="fuSheet" role="dialog" aria-modal="true" aria-labelledby="fuTitle">
  <div class="sheetTitle" id="fuTitle">📅 Follow-up · <span id="fuName"></span></div>
  <div class="fuCurrent" id="fuCurrent"></div>
  <div class="fuPresets">
    <button type="button" class="fuPreset" data-preset="tomorrow">Tomorrow<small></small></button>
    <button type="button" class="fuPreset" data-preset="plus3">+3 days<small></small></button>
    <button type="button" class="fuPreset" data-preset="nextmon">Next Mon<small></small></button>
    <button type="button" class="fuPreset fuClear" data-preset="clear">Clear<small>No follow-up</small></button>
  </div>
  <label for="fuDate">Or pick any date<input type="date" id="fuDate"></label>
  <div class="sheetActions"><button type="button" class="ghost" id="fuCancel">Cancel</button><button type="button" id="fuSave">Save date</button></div>
</div>
<div class="sheet" id="touchSheet" role="dialog" aria-modal="true" aria-labelledby="touchTitle">
  <div class="touchStep" id="touchStep1">
    <div class="sheetTitle" id="touchTitle">✓ Log a touch · <span id="touchName"></span></div>
    <div class="touchKinds" role="group" aria-label="What happened">
      <button type="button" class="touchKind" data-kind="called" aria-pressed="false"><i>☎</i>Called</button>
      <button type="button" class="touchKind" data-kind="emailed" aria-pressed="false"><i>✉</i>Emailed</button>
      <button type="button" class="touchKind" data-kind="met" aria-pressed="false"><i>🤝</i>Met</button>
      <button type="button" class="touchKind" data-kind="texted" aria-pressed="false"><i>💬</i>Texted</button>
    </div>
    <label for="touchNote">Short note (optional)<input type="text" id="touchNote" maxlength="200" placeholder="What was said?"></label>
    <div class="sheetActions"><button type="button" class="ghost" id="touchCancel">Cancel</button><button type="button" id="touchSave" disabled>Log touch</button></div>
  </div>
  <div class="touchStep" id="touchStep2" hidden>
    <div class="sheetTitle">✓ <span id="touchDone"></span> · next follow-up?</div>
    <div class="fuCurrent" id="touchFuCurrent"></div>
    <div class="fuPresets">
      <button type="button" class="fuPreset" data-touchfu="tomorrow">Tomorrow<small></small></button>
      <button type="button" class="fuPreset" data-touchfu="plus3">+3 days<small></small></button>
      <button type="button" class="fuPreset" data-touchfu="nextmon">Next Mon<small></small></button>
      <button type="button" class="fuPreset fuClear" data-touchfu="keep">Keep<small>As it is</small></button>
    </div>
  </div>
</div>
<script>window.CRM_TODAY = <?= json_encode($today) ?>;</script>
<script>window.CRM_REFRESH = <?= max(0, cfg()['auto_refresh_seconds']) ?>;</script>
<?php page_end(['views.js', 'library.js', 'today.js', 'attachments.js']);
