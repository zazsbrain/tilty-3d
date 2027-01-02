<?php
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';
require_login();

$stages = pipeline()['stages'];
$word = cfg()['record_word'];

if (!empty($_GET['new'])) {
    page_start('New ' . $word);
    ?>
</header>
<main class="wrap narrow">
  <form class="panel" method="post" action="save.php">
    <h1>New <?= h($word) ?></h1>
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="create">
    <label>Name<input name="name" required></label>
    <label>Phone<input name="phone" type="tel"></label>
    <label>Email<input name="email" type="email"></label>
    <button type="submit">Create</button>
  </form>
</main>
<?php
    page_end();
    exit;
}

$lead = lead_find((string)($_GET['id'] ?? ''));
if (!$lead) {
    http_response_code(404);
    page_start('Not found');
    echo '</header><main class="wrap"><p class="panel">That record was not found. <a href="index.php">Back to the board</a></p></main>';
    page_end();
    exit;
}
$id = (string)$lead['id'];
$s = stage_of($lead);
$timeline = $lead['timeline'] ?? [];
usort($timeline, fn($a, $b) => (strtotime((string)$b['time']) ?: 0) <=> (strtotime((string)$a['time']) ?: 0));

page_start((string)$lead['name'], '', ['attachments.css']);
?>
</header>
<main class="wrap">
  <p><a href="index.php#lead-<?= h($id) ?>">← Board</a></p>

  <form class="panel" method="post" action="save.php" style="--stage:<?= h($stages[$s]['color']) ?>">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="update">
    <input type="hidden" name="id" value="<?= h($id) ?>">
    <div class="leadHead">
      <h1><?= h($lead['name']) ?></h1>
      <?php if (!empty($lead['urgent'])): ?><span class="pill red">URGENT</span><?php endif; ?>
    </div>
    <div class="grid">
      <label>Name<input name="name" value="<?= h($lead['name'] ?? '') ?>" required></label>
      <label>Company / family<input name="company" value="<?= h($lead['company'] ?? '') ?>"></label>
      <label>Phone<input name="phone" type="tel" value="<?= h($lead['phone'] ?? '') ?>"></label>
      <label>Email<input name="email" type="email" value="<?= h($lead['email'] ?? '') ?>"></label>
      <?php $fuNow = followup_parse($lead['followup_at'] ?? null) ?? ''; $fuInfo = followup_info($fuNow, date('Y-m-d')); ?>
      <label>Follow-up date<?= $fuInfo ? ' · ' . h($fuInfo['title']) : '' ?>
        <input name="followup_at" type="date" value="<?= h($fuNow) ?>">
      </label>
      <?php $heatNow = heat_is_set($lead) ? (string)(int)$lead['heat'] : ''; ?>
      <label>Heat (0-100, blank = automatic: <?= heat_of($lead, array_keys($stages), date('Y-m-d')) ?>)
        <input name="heat" type="number" min="0" max="100" step="1" inputmode="numeric" value="<?= h($heatNow) ?>">
      </label>
      <label>Stage
        <select name="status">
          <?php foreach ($stages as $st): ?><option value="<?= h($st['id']) ?>" <?= $st['id'] === $s ? 'selected' : '' ?>><?= h(trim($st['emoji'] . ' ' . $st['label'])) ?></option><?php endforeach; ?>
        </select>
      </label>
      <?php $outs = $stages[$s]['outcomes']; if ($outs): ?>
      <label>Outcome
        <select name="outcome"><option value="">—</option>
          <?php foreach ($outs as $o): ?><option <?= ($lead['outcome'] ?? '') === $o ? 'selected' : '' ?>><?= h($o) ?></option><?php endforeach; ?>
        </select>
      </label>
      <?php endif; ?>
    </div>
    <label><?= h(cfg()['note_label']) ?><textarea name="note" rows="3"><?= h($lead['note'] ?? '') ?></textarea></label>
    <label>Summary<textarea name="summary" rows="3"><?= h($lead['summary'] ?? '') ?></textarea></label>
    <div class="actions">
      <button type="submit">Save</button>
      <?php if (!empty($lead['phone'])): ?><a class="btn" href="tel:<?= h(tel((string)$lead['phone'])) ?>">☎ Call</a><a class="btn" href="sms:<?= h(tel((string)$lead['phone'])) ?>">💬 Text</a><?php endif; ?>
    </div>
  </form>

  <section class="panel" id="touchPanel">
    <h2>✓ Log a touch</h2>
    <form method="post" action="save.php" class="touchLeadForm">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="touch"><input type="hidden" name="id" value="<?= h($id) ?>">
      <div class="touchKinds" role="group" aria-label="What happened">
        <button type="submit" class="touchKind" name="kind" value="called"><i>☎</i>Called</button>
        <button type="submit" class="touchKind" name="kind" value="emailed"><i>✉</i>Emailed</button>
        <button type="submit" class="touchKind" name="kind" value="met"><i>🤝</i>Met</button>
        <button type="submit" class="touchKind" name="kind" value="texted"><i>💬</i>Texted</button>
      </div>
      <label for="touchLeadNote">Short note (optional)<input type="text" id="touchLeadNote" name="touch_note" maxlength="200" placeholder="What was said?"></label>
      <p class="muted">Logs it on the timeline, clears the urgent flag and lifts the heat a little. Change the next follow-up date above.</p>
    </form>
  </section>

  <section class="panel">
    <h2>Contacts</h2>
    <?php foreach ($lead['contacts'] ?? [] as $c): ?>
      <div class="contact"><b><?= h($c['role'] ?: 'Contact') ?></b> <?= h($c['name'] ?? '') ?> <?php if (!empty($c['phone'])): ?><a href="tel:<?= h(tel((string)$c['phone'])) ?>"><?= h($c['phone']) ?></a><?php endif; ?></div>
    <?php endforeach; ?>
    <form method="post" action="save.php" class="row">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="add_contact"><input type="hidden" name="id" value="<?= h($id) ?>">
      <input name="contact_name" placeholder="Name"><input name="contact_role" placeholder="Role (daughter, CFO…)"><input name="contact_phone" type="tel" placeholder="Phone">
      <button type="submit">Add</button>
    </form>
  </section>

  <?php require __DIR__ . '/../src/attachments_view.php'; ?>

  <section class="panel">
    <h2>Timeline</h2>
    <form method="post" action="save.php">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="add_note"><input type="hidden" name="id" value="<?= h($id) ?>">
      <textarea name="body" rows="2" placeholder="Add a note to the timeline" required></textarea>
      <div class="actions"><button type="submit">Add note</button></div>
    </form>
    <?php if (!$timeline): ?><p class="muted">No activity yet.</p><?php endif; ?>
    <?php foreach ($timeline as $e): $icon = ['Text' => '💬', 'Voicemail' => '📞', 'Stage' => '➡️', 'Touch' => '✓', 'attachment' => '📎'][$e['type']] ?? '📝'; ?>
      <div class="event type-<?= h(strtolower((string)$e['type'])) ?>">
        <div class="eventTop"><span><?= $icon ?> <?= h(($e['type'] ?? '') === 'attachment' ? 'Attachment' : ($e['type'] ?? '')) ?><?= !empty($e['from']) ? ' · ' . h($e['from']) : '' ?></span><span><?= h(human_time($e['time'])) ?></span></div>
        <div class="eventBody"><?= nl2br(h($e['body'] ?? '')) ?></div>
        <?php if (!empty($e['audio']) && preg_match('#^https://#', (string)$e['audio'])): ?><audio controls preload="none" src="<?= h($e['audio']) ?>"></audio><?php endif; ?>
      </div>
    <?php endforeach; ?>
  </section>
</main>
<?php page_end(['attachments.js']);
