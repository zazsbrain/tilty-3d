<?php
declare(strict_types=1);
/** Photos & Files section of the lead page (included by public/lead.php). Expects $lead and $id. */
$atts = lead_attachments($lead);
$attDemo = demo_enabled();
$attFlash = $_SESSION['att_flash'] ?? null;
unset($_SESSION['att_flash']);
$attUrl = fn(array $a, bool $dl = false): string => 'attachment.php?lead=' . rawurlencode($id) . '&id=' . rawurlencode((string)$a['id']) . ($dl ? '&download=1' : '');
?>
  <section class="panel attPanel" id="attachments" data-lead="<?= h($id) ?>" data-demo="<?= $attDemo ? '1' : '0' ?>">
    <div class="attHead">
      <h2>Photos &amp; Files</h2>
      <span class="attCountPill"><?= count($atts) ?> of <?= attachment_max_per_lead() ?></span>
    </div>
    <?php if (is_array($attFlash)): ?><p class="attFlash <?= !empty($attFlash['ok']) ? 'ok' : 'bad' ?>" role="status"><?= h($attFlash['text'] ?? '') ?></p><?php endif; ?>
    <?php if ($attDemo): ?>
      <p class="attDemoNote" role="note"><span aria-hidden="true">🔒</span> <span><b>Demo preview</b> — sample files are read-only; self-hosted copies can upload and delete photos and PDFs.</span></p>
    <?php else: ?>
      <form class="attUpload" method="post" action="attachment.php" enctype="multipart/form-data" id="attUploadForm">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="upload">
        <input type="hidden" name="lead" value="<?= h($id) ?>">
        <input type="hidden" name="MAX_FILE_SIZE" value="<?= attachment_max_bytes() ?>">
        <label class="attPick" for="attFile"><span aria-hidden="true">＋</span> Add photo or file</label>
        <input class="attFileInput" type="file" id="attFile" name="file" accept=".jpg,.jpeg,.png,.webp,.pdf,.txt,image/jpeg,image/png,image/webp,application/pdf,text/plain" required>
        <input class="attCaption" type="text" name="note" maxlength="120" placeholder="Short caption (optional)" aria-label="Short caption (optional)">
        <button type="submit" class="attSend">Upload</button>
        <p class="attHint">JPG, PNG or WebP photos, PDF or TXT files, up to <?= h(attachment_max_label()) ?> each. On a phone or iPad you can take a photo or pick one from your library.</p>
        <div class="attProgress" id="attProgress" hidden><div class="attBar"><i></i></div><span>Uploading…</span></div>
        <p class="attMsg" id="attMsg" role="status" aria-live="polite"></p>
      </form>
    <?php endif; ?>

    <?php if (!$atts): ?>
      <p class="attEmpty muted">No photos or files yet.</p>
    <?php else: ?>
    <ul class="attGrid">
      <?php foreach ($atts as $a): $isImg = $a['kind'] === 'image'; $ext = strtoupper((string)($a['ext'] ?? '')); ?>
      <li class="attItem <?= $isImg ? 'isImage' : 'isDoc' ?>">
        <a class="attOpen" href="<?= h($attUrl($a)) ?>" data-att-open data-kind="<?= $isImg ? 'image' : 'doc' ?>" data-ext="<?= h(strtolower((string)($a['ext'] ?? ''))) ?>"
           data-name="<?= h($a['name'] ?? '') ?>" data-note="<?= h($a['note'] ?? '') ?>" data-download="<?= h($attUrl($a, true)) ?>"
           aria-label="Preview <?= h($a['name'] ?? '') ?>">
          <?php if ($isImg): ?>
            <span class="attThumb"><img src="<?= h($attUrl($a)) ?>" alt="<?= h(($a['note'] ?? '') !== '' ? $a['note'] : ($a['name'] ?? '')) ?>" loading="lazy"></span>
          <?php else: ?>
            <span class="attDocIcon att-<?= h(strtolower((string)($a['ext'] ?? 'doc'))) ?>" aria-hidden="true"><b><?= h($ext ?: 'FILE') ?></b></span>
          <?php endif; ?>
          <span class="attMeta">
            <span class="attName"><?= h($a['name'] ?? '') ?></span>
            <?php if (($a['note'] ?? '') !== ''): ?><span class="attNote"><?= h($a['note']) ?></span><?php endif; ?>
            <span class="attSub"><?= h($ext) ?> · <?= h(attachment_size_label((int)($a['size'] ?? 0))) ?> · <?= h(human_time($a['uploaded_at'] ?? null)) ?></span>
          </span>
        </a>
        <div class="attTools">
          <a class="attDl" href="<?= h($attUrl($a, true)) ?>" download>Download</a>
          <?php if (!$attDemo): ?>
          <form method="post" action="attachment.php" class="attDelForm" data-name="<?= h($a['name'] ?? '') ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="delete">
            <input type="hidden" name="lead" value="<?= h($id) ?>">
            <input type="hidden" name="id" value="<?= h($a['id']) ?>">
            <button type="submit" class="attDel" aria-label="Delete <?= h($a['name'] ?? '') ?>">Delete</button>
          </form>
          <?php endif; ?>
        </div>
      </li>
      <?php endforeach; ?>
    </ul>
    <?php endif; ?>
  </section>

  <div class="attLightbox" id="attLightbox" hidden role="dialog" aria-modal="true" aria-labelledby="attLbTitle">
    <div class="attLbBar">
      <div class="attLbText"><b id="attLbTitle"></b><span id="attLbNote"></span></div>
      <div class="attLbBtns">
        <a class="attLbBtn" id="attLbOpen" href="#" target="_blank" rel="noopener">Open</a>
        <a class="attLbBtn attLbDl" id="attLbDl" href="#" download>Download</a>
        <button type="button" class="attLbBtn attLbClose" id="attLbClose" aria-label="Close preview">✕</button>
      </div>
    </div>
    <div class="attLbBody" id="attLbBody"></div>
  </div>
