<?php
declare(strict_types=1);

function h(mixed $s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Relative luminance of a #rrggbb color (WCAG). */
function color_luminance(string $hex): float
{
    $hex = ltrim(trim($hex), '#');
    if (strlen($hex) === 3) {
        $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
    }
    if (!preg_match('/^[0-9a-fA-F]{6}$/', $hex)) {
        return 0.2;
    }
    $f = function (int $v): float {
        $c = $v / 255;
        return $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
    };
    return 0.2126 * $f((int)hexdec(substr($hex, 0, 2))) + 0.7152 * $f((int)hexdec(substr($hex, 2, 2))) + 0.0722 * $f((int)hexdec(substr($hex, 4, 2)));
}

/** Text color (white or near-black) with the better contrast on the given background color. */
function on_color(string $bg): string
{
    $l = color_luminance($bg);
    $white = 1.05 / ($l + 0.05);
    $dark = ($l + 0.05) / (color_luminance('#111827') + 0.05);
    return $white >= $dark ? '#ffffff' : '#111827';
}

function tel(string $p): string
{
    return preg_replace('/[^0-9+]/', '', $p) ?? '';
}

function human_time(?string $iso): string
{
    if (!$iso || !($ts = strtotime($iso))) {
        return '';
    }
    $now = time();
    if (date('Y-m-d', $ts) === date('Y-m-d', $now)) {
        return 'Today ' . date('g:i A', $ts);
    }
    if (date('Y-m-d', $ts) === date('Y-m-d', strtotime('-1 day', $now))) {
        return 'Yesterday ' . date('g:i A', $ts);
    }
    $days = (int)floor(($now - $ts) / 86400);
    if ($days >= 2 && $days <= 6) {
        return $days . ' days ago';
    }
    return date(date('Y', $ts) === date('Y', $now) ? 'M j' : 'M j, Y', $ts);
}

/** $css: extra stylesheets in public/assets (for example ['views.css']). */
function page_start(string $title, string $active = '', array $css = []): void
{
    $c = cfg();
    $vars = sprintf('--header:%s;--accent:%s;--bg:%s;', h($c['color_header']), h($c['color_accent']), h($c['color_bg']));
    ?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="csrf-token" content="<?= is_logged_in() ? h(csrf_token()) : '' ?>">
<meta name="robots" content="noindex,nofollow">
<link rel="icon" href="data:,">
<title><?= h($title) ?> · <?= h($c['name']) ?></title>
<link rel="stylesheet" href="assets/app.css">
<?php foreach ($css as $f): ?><link rel="stylesheet" href="assets/<?= h(basename((string)$f)) ?>">
<?php endforeach; ?>
<style>:root{<?= $vars ?>}</style>
</head>
<body>
<?= demo_banner() ?>
<header class="header">
  <div class="headerTop">
    <a class="brand" href="index.php"><?php if ($c['logo_url']): ?><img src="<?= h($c['logo_url']) ?>" alt=""><?php endif; ?><?= h($c['name']) ?></a>
    <?php if (is_logged_in()): ?>
    <nav class="topNav">
      <a class="<?= $active === 'board' ? 'on' : '' ?>" href="index.php">Board</a>
      <a class="<?= $active === 'inbox' ? 'on' : '' ?>" href="inbox.php">Inbox<?php $n = count(inbox_items()); if ($n): ?> <span class="badge"><?= $n ?></span><?php endif; ?></a>
      <a href="lead.php?new=1" title="New">＋</a>
      <?php if (is_admin()): ?><a class="<?= $active === 'status' ? 'on' : '' ?>" href="admin.php" title="Status">Status</a><?php endif; ?>
      <form method="post" action="logout.php" class="inline"><?= csrf_field() ?><button class="linkBtn" type="submit">Log out</button></form>
    </nav>
    <?php endif; ?>
  </div>
<?php
}

/** $js: extra scripts in public/assets, loaded after app.js (for example ['views.js']). */
function page_end(array $js = []): void
{
    ?>
<div class="toast" id="toast">Saved ✓</div>
<script src="assets/followup.js"></script>
<script src="assets/app.js"></script>
<?php foreach ($js as $f): ?><script src="assets/<?= h(basename((string)$f)) ?>"></script>
<?php endforeach; ?>
</body>
</html>
<?php
}
