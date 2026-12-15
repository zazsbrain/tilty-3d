<?php
declare(strict_types=1);
// Tilty 3D embed: a read-only, self-moving picture of the Tilty 3D orbit for an <iframe> on another site
// (for example a card on a home page). It needs no login and sets no cookie, so it must never show real data:
// it answers only while demo_mode is on, and it sends only the fake record names, stage, heat and follow-up date
// (no notes, phones, emails or timelines). Query options: theme=light|paper|slate|midnight, speed=0..15, link=0.
// Which sites may frame it is set by 'embed_frame_ancestors' in config.php (empty = only this site).
define('CRM_EMBED', true); // tells bootstrap.php not to send X-Frame-Options: DENY for this page
require __DIR__ . '/../src/bootstrap.php';

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($method !== 'GET' && $method !== 'HEAD') {
    http_response_code(405);
    header('Allow: GET, HEAD');
    exit('Method not allowed.');
}
if (!demo_enabled()) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    header('X-Frame-Options: DENY');
    exit('The embed is only available when demo mode is on.');
}

// Allowed framing sites: 'self' plus each configured http(s) origin (a leading *. is allowed). Anything else is dropped.
$ancestors = ["'self'"];
foreach (preg_split('/\s+/', trim((string)cfg()['embed_frame_ancestors'])) ?: [] as $o) {
    if (preg_match('~^https?://(\*\.)?[a-z0-9]([a-z0-9.-]*[a-z0-9])?(:[0-9]{1,5})?$~i', $o)) {
        $ancestors[] = $o;
    }
}
header("Content-Security-Policy: default-src 'none'; script-src 'self'; style-src 'self'; img-src data:; connect-src 'none'; "
    . "base-uri 'none'; form-action 'none'; frame-ancestors " . implode(' ', $ancestors));
header('Cache-Control: public, max-age=60'); // the fake data changes only on the nightly reset
header('Referrer-Policy: no-referrer');

$stages = pipeline()['stages'];
$stageIds = array_keys($stages);
$today = date('Y-m-d'); // in the CRM's configured time zone
$data = ['today' => $today, 'orbitCore' => cfg()['orbit_core_label'], 'stages' => [], 'leads' => []];
foreach ($stages as $st) {
    $data['stages'][] = ['id' => $st['id'], 'label' => $st['label'], 'color' => $st['color'], 'on' => on_color($st['color'])];
}
foreach (leads_all() as $l) {
    $fu = followup_info($l['followup_at'] ?? null, $today);
    $data['leads'][] = [
        'id' => (string)$l['id'], 'name' => (string)($l['name'] ?? ''), 'stage' => stage_of($l),
        'urgent' => !empty($l['urgent']), 'followup' => $fu['date'] ?? '', 'heat' => heat_of($l, $stageIds, $today),
    ];
}
$base = cfg()['public_base_url'];
$open = ($base !== '' ? $base . '/' : '') . 'index.php?view=tilty3d';
?><!doctype html>
<html lang="en" data-theme="light">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex,nofollow">
<link rel="icon" href="data:,">
<title>Tilty 3D, live demo preview</title>
<link rel="stylesheet" href="assets/embed.css">
</head>
<body>
<main class="stage" id="stage" role="img" aria-label="Tilty 3D: a slowly turning 3D orbit of sales leads. Stages ring a glowing final stage, and hotter leads float higher.">
  <canvas id="cv" aria-hidden="true"></canvas>
  <div class="cards" id="cards" aria-hidden="true"></div>
  <a class="go" id="go" href="<?= h($open) ?>" target="_blank" rel="noopener">Open the live demo ↗</a>
</main>
<script type="application/json" id="crmData"><?= json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?></script>
<script src="assets/embed.js" defer></script>
</body>
</html>
