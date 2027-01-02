<?php
declare(strict_types=1);

/**
 * Photo and file attachments on a lead (Tilty 3D).
 *
 * Files live OUTSIDE public/, in <data_dir>/attachments/<lead id>/, under random names (att_<16 hex>.<ext>).
 * The details of each file (display name, type, size, caption) sit on the lead itself in an "attachments" list,
 * so older records without that key keep working with no migration.
 *
 * A file is accepted only when its extension is on the allowlist AND its real content (magic bytes, checked with
 * finfo and, for images, getimagesize) matches that extension. SVG, HTML, PHP, scripts, archives and programs are refused.
 */

const ATTACHMENT_TYPES = [
    'jpg'  => ['mime' => 'image/jpeg',      'kind' => 'image'],
    'jpeg' => ['mime' => 'image/jpeg',      'kind' => 'image'],
    'png'  => ['mime' => 'image/png',       'kind' => 'image'],
    'webp' => ['mime' => 'image/webp',      'kind' => 'image'],
    'pdf'  => ['mime' => 'application/pdf', 'kind' => 'doc'],
    'txt'  => ['mime' => 'text/plain',      'kind' => 'doc'],
];

function attachment_max_bytes(): int
{
    return max(1, (int)(cfg()['max_attachment_bytes'] ?? 5 * 1024 * 1024));
}

function attachment_max_per_lead(): int
{
    return max(1, (int)(cfg()['max_attachments_per_lead'] ?? 10));
}

function attachment_max_label(): string
{
    $b = attachment_max_bytes();
    return $b >= 1024 * 1024 ? rtrim(rtrim(number_format($b / 1048576, 1), '0'), '.') . ' MB' : max(1, (int)round($b / 1024)) . ' KB';
}

/** Lead ids and attachment ids may only use letters, digits, "_" and "-": no dots, slashes or "..", so no path tricks. */
function attachment_id_ok(mixed $id): bool
{
    return is_string($id) && $id !== '' && strlen($id) <= 80 && preg_match('/^[a-zA-Z0-9_-]+$/', $id) === 1;
}

function attachment_stored_ok(mixed $stored): bool
{
    return is_string($stored) && preg_match('/^att_[0-9a-f]{16}\.(jpg|jpeg|png|webp|pdf|txt)$/', $stored) === 1;
}

function attachments_root(): string
{
    return cfg()['data_dir'] . '/attachments';
}

/** Folder for one lead's files, or null when the lead id is not safe. */
function attachment_dir(string $leadId): ?string
{
    return attachment_id_ok($leadId) ? attachments_root() . '/' . $leadId : null;
}

/** Full path of a stored file, or null when any part fails the allowlist or the file is missing. */
function attachment_path(string $leadId, array $att): ?string
{
    $dir = attachment_dir($leadId);
    if ($dir === null || !attachment_stored_ok($att['stored'] ?? null)) {
        return null;
    }
    $path = $dir . '/' . $att['stored'];
    if (!is_file($path)) {
        return null;
    }
    $real = realpath($path);
    $root = realpath(attachments_root());
    if ($real === false || $root === false || !str_starts_with($real, $root . '/')) {
        return null; // never follow a link out of the attachments folder
    }
    return $real;
}

/** Attachments of a lead that are well formed (bad or hand-edited entries are skipped). */
function lead_attachments(array $lead): array
{
    $out = [];
    foreach ((array)($lead['attachments'] ?? []) as $a) {
        if (is_array($a) && attachment_id_ok($a['id'] ?? null) && attachment_stored_ok($a['stored'] ?? null)) {
            $a['kind'] = (($a['kind'] ?? '') === 'image') ? 'image' : 'doc';
            $out[] = $a;
        }
    }
    return $out;
}

function attachment_count(array $lead): int
{
    return count(lead_attachments($lead));
}

function attachment_find(array $lead, string $attId): ?array
{
    foreach (lead_attachments($lead) as $a) {
        if ((string)$a['id'] === $attId) {
            return $a;
        }
    }
    return null;
}

/** A safe display name: no folders, no control characters, no quotes or angle brackets, at most 120 characters. */
function attachment_clean_name(string $name, string $ext): string
{
    $name = str_replace('\\', '/', $name);
    $name = basename($name);
    $name = (string)preg_replace('/[\x00-\x1F\x7F]/u', '', $name);
    $name = str_replace(['/', '\\', '"', "'", '<', '>', ':', ';', '*', '?', '|'], '', $name);
    $name = trim((string)preg_replace('/\s+/u', ' ', $name), " .");
    if ($name === '' || !mb_check_encoding($name, 'UTF-8')) {
        $name = 'file';
    }
    $cur = strtolower((string)pathinfo($name, PATHINFO_EXTENSION));
    if ($cur !== $ext) {
        $name = (string)preg_replace('/\.[^.]*$/', '', $name);
        $name = ($name === '' ? 'file' : $name) . '.' . $ext;
    }
    if (mb_strlen($name) > 120) {
        $base = mb_substr((string)pathinfo($name, PATHINFO_FILENAME), 0, 120 - strlen($ext) - 1);
        $name = $base . '.' . $ext;
    }
    return $name;
}

function attachment_clean_note(mixed $note): string
{
    $note = trim((string)preg_replace('/\s+/u', ' ', (string)preg_replace('/[\x00-\x1F\x7F]/u', ' ', (string)$note)));
    return mb_substr($note, 0, 120);
}

/**
 * Check a file on disk against the allowlists. Returns ['ok'=>true,'ext','mime','kind'] or ['ok'=>false,'error'].
 */
function attachment_validate(string $path, string $originalName, ?int $maxBytes = null): array
{
    $maxBytes ??= attachment_max_bytes();
    $bad = fn(string $m): array => ['ok' => false, 'error' => $m];
    if (!is_file($path) || !is_readable($path)) {
        return $bad('The file could not be read.');
    }
    $size = (int)filesize($path);
    if ($size <= 0) {
        return $bad('That file is empty.');
    }
    if ($size > $maxBytes) {
        return $bad('That file is too large. The limit is ' . attachment_max_label() . ' per file.');
    }
    $ext = strtolower((string)pathinfo(basename(str_replace('\\', '/', $originalName)), PATHINFO_EXTENSION));
    if (!isset(ATTACHMENT_TYPES[$ext])) {
        return $bad('Only JPG, PNG and WebP photos, and PDF and TXT files, can be attached.');
    }
    $type = ATTACHMENT_TYPES[$ext];
    $head = (string)file_get_contents($path, false, null, 0, 4096);
    // Refuse anything that looks like a program or a web page, whatever its extension says.
    if (preg_match('/<\?(php|=)|<script|<svg|<!doctype\s+html|<html|^#!|^MZ|^\x7fELF|^PK\x03\x04/i', $head)) {
        return $bad('That file is not a real ' . strtoupper($ext) . ' file.');
    }
    $detected = '';
    if (class_exists('finfo')) {
        $f = new finfo(FILEINFO_MIME_TYPE);
        $detected = (string)$f->file($path);
    }
    if ($type['kind'] === 'image') {
        $info = @getimagesize($path);
        $imgType = [IMAGETYPE_JPEG => 'image/jpeg', IMAGETYPE_PNG => 'image/png'];
        if (defined('IMAGETYPE_WEBP')) {
            $imgType[IMAGETYPE_WEBP] = 'image/webp';
        }
        $real = is_array($info) ? ($imgType[$info[2]] ?? '') : '';
        if ($real !== $type['mime'] || ($detected !== '' && $detected !== $type['mime'])) {
            return $bad('That file is not a real ' . strtoupper($ext) . ' image.');
        }
        if (($info[0] ?? 0) < 1 || ($info[1] ?? 0) < 1 || $info[0] * $info[1] > 60000000) {
            return $bad('That image is too large to show (over 60 megapixels).');
        }
    } elseif ($ext === 'pdf') {
        if (!str_starts_with($head, '%PDF-') || ($detected !== '' && $detected !== 'application/pdf')) {
            return $bad('That file is not a real PDF.');
        }
    } else { // txt
        $all = (string)file_get_contents($path);
        if (str_contains($all, "\0") || !mb_check_encoding($all, 'UTF-8') || preg_match('/<\?(php|=)|<script|<html|<!doctype/i', $all)) {
            return $bad('That file is not plain text.');
        }
        if ($detected !== '' && !in_array($detected, ['text/plain', 'application/csv', 'text/csv', 'inode/x-empty'], true) && !str_starts_with($detected, 'text/')) {
            return $bad('That file is not plain text.');
        }
        if (preg_match('/<(html|body|iframe|svg)\b/i', $all)) {
            return $bad('That file is not plain text.');
        }
    }
    return ['ok' => true, 'ext' => $ext === 'jpeg' ? 'jpg' : $ext, 'mime' => $type['mime'], 'kind' => $type['kind']];
}

function attachments_ensure_dir(string $dir): bool
{
    if (!is_dir($dir) && !@mkdir($dir, 0770, true) && !is_dir($dir)) {
        return false;
    }
    @chmod($dir, 0770);
    return is_writable($dir);
}

/**
 * Attach a file already on disk (an upload's temp file, or a generated sample) to a lead.
 * $move: true moves an uploaded temp file with move_uploaded_file; false copies.
 * Returns ['ok'=>true,'attachment'=>...] or ['ok'=>false,'error'=>..., 'code'=>http status].
 */
function attachment_store(string $leadId, string $tmpPath, string $originalName, string $note = '', bool $move = false, bool $uploaded = true): array
{
    if (demo_enabled()) {
        return ['ok' => false, 'error' => ATTACHMENT_DEMO_MESSAGE, 'code' => 403];
    }
    if (!attachment_id_ok($leadId)) {
        return ['ok' => false, 'error' => 'Bad record id.', 'code' => 400];
    }
    $lead = lead_find($leadId);
    if (!$lead) {
        return ['ok' => false, 'error' => 'That record was not found.', 'code' => 404];
    }
    if ($uploaded && !is_uploaded_file($tmpPath)) {
        return ['ok' => false, 'error' => 'The upload did not arrive. Please try again.', 'code' => 400];
    }
    $v = attachment_validate($tmpPath, $originalName);
    if (!$v['ok']) {
        return ['ok' => false, 'error' => $v['error'], 'code' => 400];
    }
    if (attachment_count($lead) >= attachment_max_per_lead()) {
        return ['ok' => false, 'error' => 'This record already has ' . attachment_max_per_lead() . ' attachments. Delete one first.', 'code' => 409];
    }
    $dir = attachment_dir($leadId);
    if ($dir === null || !attachments_ensure_dir(attachments_root()) || !attachments_ensure_dir($dir)) {
        return ['ok' => false, 'error' => 'The attachments folder is not writable.', 'code' => 500];
    }
    $stored = 'att_' . bin2hex(random_bytes(8)) . '.' . $v['ext'];
    $dest = $dir . '/' . $stored;
    $done = $move ? move_uploaded_file($tmpPath, $dest) : copy($tmpPath, $dest);
    if (!$done) {
        return ['ok' => false, 'error' => 'The file could not be saved.', 'code' => 500];
    }
    @chmod($dest, 0640);
    $att = [
        'id'          => 'att_' . bin2hex(random_bytes(8)),
        'name'        => attachment_clean_name($originalName, $v['ext']),
        'mime'        => $v['mime'],
        'ext'         => $v['ext'],
        'size'        => (int)filesize($dest),
        'kind'        => $v['kind'],
        'uploaded_at' => date('c'),
        'note'        => attachment_clean_note($note),
        'stored'      => $stored,
    ];
    $full = false;
    $saved = lead_update($leadId, function (array &$l) use ($att, &$full) {
        $list = lead_attachments($l);
        if (count($list) >= attachment_max_per_lead()) {
            $full = true;
            return;
        }
        $list[] = $att;
        $l['attachments'] = $list;
        timeline_add($l, 'attachment', 'Added ' . ($att['kind'] === 'image' ? 'photo' : 'file') . ': ' . $att['name'] . ($att['note'] !== '' ? ' (' . $att['note'] . ')' : ''));
    });
    if (!$saved || $full) {
        @unlink($dest);
        return $full
            ? ['ok' => false, 'error' => 'This record already has ' . attachment_max_per_lead() . ' attachments. Delete one first.', 'code' => 409]
            : ['ok' => false, 'error' => 'That record was not found.', 'code' => 404];
    }
    return ['ok' => true, 'attachment' => $att];
}

/** Remove one attachment (details and the file on disk) and log it on the timeline. */
function attachment_delete(string $leadId, string $attId): array
{
    if (demo_enabled()) {
        return ['ok' => false, 'error' => ATTACHMENT_DEMO_MESSAGE, 'code' => 403];
    }
    if (!attachment_id_ok($leadId) || !attachment_id_ok($attId)) {
        return ['ok' => false, 'error' => 'Bad id.', 'code' => 400];
    }
    $lead = lead_find($leadId);
    if (!$lead) {
        return ['ok' => false, 'error' => 'That record was not found.', 'code' => 404];
    }
    $att = attachment_find($lead, $attId);
    if (!$att) {
        return ['ok' => false, 'error' => 'That attachment was not found.', 'code' => 404];
    }
    lead_update($leadId, function (array &$l) use ($attId, $att) {
        $l['attachments'] = array_values(array_filter(lead_attachments($l), fn($a) => (string)$a['id'] !== $attId));
        timeline_add($l, 'attachment', 'Removed ' . ($att['kind'] === 'image' ? 'photo' : 'file') . ': ' . (string)($att['name'] ?? ''));
    });
    $path = attachment_path($leadId, $att);
    if ($path !== null) {
        @unlink($path);
    }
    $dir = attachment_dir($leadId);
    if ($dir !== null && is_dir($dir) && count(glob($dir . '/*') ?: []) === 0) {
        @rmdir($dir);
    }
    return ['ok' => true];
}

const ATTACHMENT_DEMO_MESSAGE = 'Demo mode is read-only — attachments cannot be uploaded or deleted on the demo.';

function attachment_size_label(int $bytes): string
{
    if ($bytes >= 1048576) {
        return number_format($bytes / 1048576, 1) . ' MB';
    }
    return max(1, (int)round($bytes / 1024)) . ' KB';
}

/** Safe ASCII fallback plus RFC 5987 name for Content-Disposition. */
function attachment_disposition(string $mode, string $name): string
{
    $ascii = (string)preg_replace('/[^A-Za-z0-9._ -]/', '_', $name);
    $ascii = trim($ascii) === '' ? 'file' : $ascii;
    return $mode . '; filename="' . $ascii . '"; filename*=UTF-8\'\'' . rawurlencode($name);
}

/** Small JSON-safe list for the Library open book. */
function attachments_public_list(array $lead): array
{
    $out = [];
    foreach (lead_attachments($lead) as $a) {
        $out[] = [
            'id' => (string)$a['id'], 'name' => (string)($a['name'] ?? ''), 'kind' => $a['kind'],
            'ext' => strtoupper((string)($a['ext'] ?? '')), 'size' => attachment_size_label((int)($a['size'] ?? 0)),
            'note' => (string)($a['note'] ?? ''),
        ];
    }
    return $out;
}

// ---------------------------------------------------------------------------
// Sample attachments for the demo data: small, fully synthetic pictures and PDFs drawn with PHP itself.
// ---------------------------------------------------------------------------

function attachment_font(bool $bold = false): ?string
{
    $names = $bold
        ? ['/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf', '/usr/share/fonts/truetype/liberation/LiberationSans-Bold.ttf', '/usr/share/fonts/truetype/liberation2/LiberationSans-Bold.ttf']
        : ['/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf', '/usr/share/fonts/truetype/liberation/LiberationSans-Regular.ttf', '/usr/share/fonts/truetype/liberation2/LiberationSans-Regular.ttf'];
    foreach ($names as $n) {
        if (is_file($n)) {
            return $n;
        }
    }
    return null;
}

function att_rgb($im, string $hex): int
{
    $hex = ltrim($hex, '#');
    return imagecolorallocate($im, (int)hexdec(substr($hex, 0, 2)), (int)hexdec(substr($hex, 2, 2)), (int)hexdec(substr($hex, 4, 2)));
}

/** Text with a TrueType font when one is installed, otherwise the built-in bitmap font scaled up. */
function att_text($im, float $size, int $x, int $y, string $text, int $color, bool $bold = false, string $align = 'left'): void
{
    $font = attachment_font($bold);
    if ($font !== null) {
        $box = imagettfbbox($size, 0, $font, $text);
        $w = abs($box[2] - $box[0]);
        if ($align === 'center') { $x -= (int)round($w / 2); } elseif ($align === 'right') { $x -= $w; }
        imagettftext($im, $size, 0, $x, $y, $color, $font, $text);
        return;
    }
    $scale = max(1, (int)round($size / 8));
    $fw = imagefontwidth(5) * strlen($text);
    $fh = imagefontheight(5);
    $tmp = imagecreatetruecolor($fw, $fh);
    $bg = imagecolorallocate($tmp, 255, 0, 255);
    imagefill($tmp, 0, 0, $bg);
    imagecolortransparent($tmp, $bg);
    imagestring($tmp, 5, 0, 0, $text, $color);
    $w = $fw * $scale;
    if ($align === 'center') { $x -= (int)round($w / 2); } elseif ($align === 'right') { $x -= $w; }
    imagecopyresized($im, $tmp, $x, $y - $fh * $scale, 0, 0, $w, $fh * $scale, $fw, $fh);
    imagedestroy($tmp);
}

function att_round_rect($im, int $x1, int $y1, int $x2, int $y2, int $r, int $color): void
{
    imagefilledrectangle($im, $x1 + $r, $y1, $x2 - $r, $y2, $color);
    imagefilledrectangle($im, $x1, $y1 + $r, $x2, $y2 - $r, $color);
    foreach ([[$x1 + $r, $y1 + $r], [$x2 - $r, $y1 + $r], [$x1 + $r, $y2 - $r], [$x2 - $r, $y2 - $r]] as [$cx, $cy]) {
        imagefilledellipse($im, $cx, $cy, $r * 2, $r * 2, $color);
    }
}

/** A warm, clean floor-plan drawing of a sample care suite. Returns PNG bytes. */
function attachment_sample_floorplan(string $title, string $subtitle): string
{
    $W = 1200; $H = 860;
    $im = imagecreatetruecolor($W, $H);
    imageantialias($im, true);
    $paper = att_rgb($im, '#fbf8f2'); $ink = att_rgb($im, '#2b3446'); $wall = att_rgb($im, '#3b465c');
    $muted = att_rgb($im, '#6b7280'); $accent = att_rgb($im, '#d99a2b'); $grid = att_rgb($im, '#efe9dc');
    imagefill($im, 0, 0, $paper);
    for ($x = 0; $x < $W; $x += 40) { imageline($im, $x, 0, $x, $H, $grid); }
    for ($y = 0; $y < $H; $y += 40) { imageline($im, 0, $y, $W, $y, $grid); }

    // Header band
    imagefilledrectangle($im, 0, 0, $W, 118, att_rgb($im, '#1f2a44'));
    imagefilledrectangle($im, 0, 118, $W, 126, $accent);
    att_text($im, 34, 60, 66, $title, att_rgb($im, '#ffffff'), true);
    att_text($im, 19, 60, 100, $subtitle, att_rgb($im, '#f2d59a'));
    att_text($im, 17, $W - 60, 70, 'SAMPLE', att_rgb($im, '#f2b84b'), true, 'right');

    // Rooms: [x1, y1, x2, y2, fill, label, size]
    $rooms = [
        [90, 190, 640, 560, '#f6e7c8', 'Living room', "16' x 13'"],
        [640, 190, 1110, 420, '#dcebd9', 'Bedroom', "14' x 9'"],
        [640, 420, 880, 560, '#d9e6f2', 'Bath', "7' x 5'"],
        [880, 420, 1110, 560, '#efe1ee', 'Closet', "6' x 5'"],
        [90, 560, 470, 760, '#f3dccb', 'Kitchenette', "11' x 7'"],
        [470, 560, 1110, 760, '#e6efe8', 'Garden patio', "19' x 7'"],
    ];
    foreach ($rooms as [$x1, $y1, $x2, $y2, $fill, $label, $size]) {
        imagefilledrectangle($im, $x1, $y1, $x2, $y2, att_rgb($im, $fill));
    }
    // Patio tiles
    $tile = att_rgb($im, '#d3e2d6');
    for ($x = 470; $x < 1110; $x += 64) { imageline($im, $x, 560, $x, 760, $tile); }
    for ($y = 560; $y < 760; $y += 50) { imageline($im, 470, $y, 1110, $y, $tile); }
    // Garden shrubs on the patio
    foreach ([[560, 690], [700, 700], [980, 690], [1040, 640]] as [$cx, $cy]) {
        imagefilledellipse($im, $cx, $cy, 54, 54, att_rgb($im, '#8fbf8a'));
        imagefilledellipse($im, $cx - 8, $cy - 8, 22, 22, att_rgb($im, '#b4d8a8'));
    }
    // Furniture: sofa, coffee table, bed, rug
    att_round_rect($im, 130, 250, 330, 320, 16, att_rgb($im, '#c98f5a'));
    att_round_rect($im, 140, 262, 320, 312, 10, att_rgb($im, '#e0ad7c'));
    att_round_rect($im, 160, 360, 300, 440, 12, att_rgb($im, '#fdfaf4'));
    imagefilledellipse($im, 420, 380, 170, 170, att_rgb($im, '#f1d7a6'));
    imagefilledellipse($im, 420, 380, 110, 110, att_rgb($im, '#f8e8c8'));
    att_round_rect($im, 700, 225, 900, 395, 10, att_rgb($im, '#ffffff'));
    att_round_rect($im, 715, 235, 885, 275, 8, att_rgb($im, '#c9d9ee'));
    imagefilledrectangle($im, 700, 300, 900, 395, att_rgb($im, '#9fb8dc'));
    att_round_rect($im, 930, 230, 990, 290, 8, att_rgb($im, '#ffffff'));
    // Kitchenette counter
    imagefilledrectangle($im, 110, 580, 450, 625, att_rgb($im, '#ffffff'));
    imagefilledellipse($im, 200, 602, 34, 34, att_rgb($im, '#b9c6d6'));
    imagefilledrectangle($im, 300, 588, 350, 618, att_rgb($im, '#3b465c'));
    // Bath fixtures
    imagefilledellipse($im, 700, 500, 46, 60, att_rgb($im, '#ffffff'));
    att_round_rect($im, 770, 450, 850, 490, 8, att_rgb($im, '#ffffff'));

    // Walls
    imagesetthickness($im, 12);
    foreach ($rooms as [$x1, $y1, $x2, $y2]) {
        imagerectangle($im, $x1, $y1, $x2, $y2, $wall);
    }
    imagesetthickness($im, 1);

    // Door openings (gaps in walls) with swing arcs
    $gap = att_rgb($im, '#f6e7c8');
    imagefilledrectangle($im, 634, 300, 646, 370, $gap);
    imagearc($im, 640, 370, 140, 140, 180, 270, $muted);
    imagefilledrectangle($im, 250, 554, 330, 566, att_rgb($im, '#f3dccb'));
    imagearc($im, 250, 560, 160, 160, 270, 360, $muted);
    imagefilledrectangle($im, 720, 414, 790, 426, att_rgb($im, '#d9e6f2'));
    // Windows on the outer walls
    imagesetthickness($im, 6);
    $win = att_rgb($im, '#6aa7d8');
    imageline($im, 200, 190, 420, 190, $win);
    imageline($im, 760, 190, 1000, 190, $win);
    imageline($im, 1110, 250, 1110, 370, $win);
    imageline($im, 600, 760, 980, 760, $win);
    imagesetthickness($im, 1);

    // Labels
    foreach ($rooms as [$x1, $y1, $x2, $y2, $fill, $label, $size]) {
        $cx = (int)(($x1 + $x2) / 2);
        $ly = $label === 'Living room' ? 500 : ($label === 'Garden patio' ? 620 : (int)(($y1 + $y2) / 2) + 10);
        if ($label === 'Bedroom') { $cx = 1000; $ly = 330; }
        att_text($im, 22, $cx, $ly, $label, $ink, true, 'center');
        att_text($im, 16, $cx, $ly + 26, $size, $muted, false, 'center');
    }

    // Footer: scale bar and note
    imagesetthickness($im, 3);
    imageline($im, 90, 812, 250, 812, $ink);
    imageline($im, 90, 804, 90, 820, $ink);
    imageline($im, 250, 804, 250, 820, $ink);
    imagesetthickness($im, 1);
    att_text($im, 15, 262, 818, "10 ft", $ink);
    att_text($im, 15, $W - 90, 818, 'Sample floor plan drawn by Tilty 3D demo data. Not a real building.', $muted, false, 'right');

    ob_start();
    imagepng($im, null, 8);
    imagedestroy($im);
    return (string)ob_get_clean();
}

/** A clean mockup card for a sample sales lead: a sign / web page preview. Returns PNG bytes. */
function attachment_sample_mockup(string $business, string $headline, string $sub, string $cta): string
{
    $W = 1200; $H = 860;
    $im = imagecreatetruecolor($W, $H);
    imageantialias($im, true);
    imagefill($im, 0, 0, att_rgb($im, '#eef1f5'));
    // Board behind the mockup
    att_round_rect($im, 50, 50, $W - 50, $H - 50, 28, att_rgb($im, '#ffffff'));
    att_text($im, 18, 90, 100, 'MOCKUP PREVIEW  ·  SAMPLE', att_rgb($im, '#8a93a6'), true);
    att_text($im, 18, $W - 90, 100, $business, att_rgb($im, '#8a93a6'), false, 'right');

    // The sign itself
    att_round_rect($im, 110, 140, $W - 110, 640, 22, att_rgb($im, '#1f2a44'));
    imagefilledrectangle($im, 110, 600, $W - 110, 640, att_rgb($im, '#f2b84b'));
    // Sun / logo mark
    imagefilledellipse($im, 230, 300, 120, 120, att_rgb($im, '#f2b84b'));
    imagefilledellipse($im, 230, 300, 70, 70, att_rgb($im, '#ffd98a'));
    for ($i = 0; $i < 12; $i++) {
        $a = $i * M_PI / 6;
        imagesetthickness($im, 6);
        imageline($im, (int)(230 + cos($a) * 74), (int)(300 + sin($a) * 74), (int)(230 + cos($a) * 96), (int)(300 + sin($a) * 96), att_rgb($im, '#f2b84b'));
    }
    imagesetthickness($im, 1);
    $hs = 58;
    $font = attachment_font(true);
    if ($font !== null) {
        while ($hs > 28 && abs(imagettfbbox($hs, 0, $font, $headline)[2] - imagettfbbox($hs, 0, $font, $headline)[0]) > 460) { $hs -= 2; }
    }
    att_text($im, $hs, 340, 320, $headline, att_rgb($im, '#ffffff'), true);
    att_text($im, 28, 342, 380, $sub, att_rgb($im, '#f2d59a'));
    att_round_rect($im, 340, 430, 640, 500, 35, att_rgb($im, '#e4572e'));
    att_text($im, 24, 490, 475, $cta, att_rgb($im, '#ffffff'), true, 'center');
    // Simple storefront shapes on the right
    att_round_rect($im, 820, 230, 1060, 560, 14, att_rgb($im, '#2d3a59'));
    imagefilledrectangle($im, 850, 330, 1030, 560, att_rgb($im, '#8fc1e3'));
    imagefilledrectangle($im, 850, 270, 1030, 310, att_rgb($im, '#f2b84b'));
    imageline($im, 940, 330, 940, 560, att_rgb($im, '#2d3a59'));

    // Color swatches and notes under the sign
    $sw = ['#1f2a44', '#f2b84b', '#e4572e', '#8fc1e3', '#fbf8f2'];
    foreach ($sw as $i => $c) {
        imagefilledellipse($im, 140 + $i * 70, 720, 48, 48, att_rgb($im, $c));
        imageellipse($im, 140 + $i * 70, 720, 48, 48, att_rgb($im, '#c9ced8'));
    }
    att_text($im, 18, 120, 785, 'Colors', att_rgb($im, '#6b7280'));
    att_text($im, 20, $W - 90, 715, 'Size: 48 in x 24 in', att_rgb($im, '#2b3446'), true, 'right');
    att_text($im, 18, $W - 90, 748, 'Material: aluminum composite', att_rgb($im, '#6b7280'), false, 'right');
    att_text($im, 18, $W - 90, 780, 'Sample mockup drawn by Tilty 3D demo data.', att_rgb($im, '#6b7280'), false, 'right');
    ob_start();
    imagepng($im, null, 8);
    imagedestroy($im);
    return (string)ob_get_clean();
}

/** A small, valid one-page PDF with a colored header, a title and lines of text. */
function attachment_sample_pdf(string $title, string $subtitle, array $lines, string $accent = '0.949 0.722 0.294'): string
{
    $esc = fn(string $s): string => str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], (string)preg_replace('/[^\x20-\x7E]/', '-', $s));
    $c = "q\n0.122 0.165 0.267 rg 0 712 612 80 re f\n{$accent} rg 0 704 612 8 re f\nQ\n";
    $c .= "BT /F2 24 Tf 1 1 1 rg 48 744 Td (" . $esc($title) . ") Tj ET\n";
    $c .= "BT /F1 12 Tf 0.95 0.84 0.60 rg 48 724 Td (" . $esc($subtitle) . ") Tj ET\n";
    $y = 660;
    foreach ($lines as $line) {
        if (is_array($line)) { // ['heading'] or ['label', 'value']
            if (count($line) === 1) {
                $y -= 10;
                $c .= "BT /F2 14 Tf 0.122 0.165 0.267 rg 48 {$y} Td (" . $esc($line[0]) . ") Tj ET\n";
                $c .= "{$accent} rg 48 " . ($y - 7) . " 90 2 re f\n";
                $y -= 26;
            } else {
                $c .= "BT /F2 11 Tf 0.42 0.45 0.50 rg 48 {$y} Td (" . $esc($line[0]) . ") Tj ET\n";
                $c .= "BT /F1 12 Tf 0.17 0.20 0.27 rg 200 {$y} Td (" . $esc($line[1]) . ") Tj ET\n";
                $y -= 22;
            }
        } else {
            $c .= "BT /F1 12 Tf 0.17 0.20 0.27 rg 48 {$y} Td (" . $esc((string)$line) . ") Tj ET\n";
            $y -= 20;
        }
    }
    $c .= "0.85 0.83 0.78 RG 1 w 48 70 m 564 70 l S\n";
    $c .= "BT /F1 9 Tf 0.42 0.45 0.50 rg 48 52 Td (Sample document from Tilty 3D demo data. Made-up details only.) Tj ET\n";

    $objs = [
        "<< /Type /Catalog /Pages 2 0 R >>",
        "<< /Type /Pages /Kids [3 0 R] /Count 1 >>",
        "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Resources << /Font << /F1 5 0 R /F2 6 0 R >> >> /Contents 4 0 R >>",
        "<< /Length " . strlen($c) . " >>\nstream\n" . $c . "endstream",
        "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>",
        "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold >>",
    ];
    $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
    $offsets = [];
    foreach ($objs as $i => $o) {
        $offsets[] = strlen($pdf);
        $pdf .= ($i + 1) . " 0 obj\n" . $o . "\nendobj\n";
    }
    $xref = strlen($pdf);
    $pdf .= "xref\n0 " . (count($objs) + 1) . "\n0000000000 65535 f \n";
    foreach ($offsets as $off) {
        $pdf .= sprintf("%010d 00000 n \n", $off);
    }
    $pdf .= "trailer\n<< /Size " . (count($objs) + 1) . " /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF\n";
    return $pdf;
}

/**
 * Which sample files go on which demo records, per demo set.
 * Each item: [kind of drawing, display name, caption, drawing arguments].
 */
function attachment_demo_plan(string $set): array
{
    if ($set === 'rainbow-sales') {
        return [
            'demo_001' => [
                ['mockup', 'sunrise-bakery-mockup.png', 'Storefront sign mockup, round 1', ['Sunrise Bakery', 'Sunrise Bakery', 'Fresh bread every morning', 'Order online']],
                ['pdf', 'sunrise-bakery-quote.pdf', 'Quote for the storefront sign', ['Quote #1042', 'Sunrise Bakery  ·  storefront sign', [
                    ['Project'], ['Client', 'Sunrise Bakery'], ['Item', 'Aluminum composite sign, 48 x 24 in'], ['Finish', 'Matte laminate, full color'],
                    ['Quantity', '1'], ['Price', '$640 including installation'], ['Timing'], 'Proof within 3 business days of approval.', 'Installation about one week after the proof is signed.']]],
            ],
            'demo_002' => [
                ['mockup', 'luna-yoga-mockup.png', 'Window decal mockup', ['Luna Yoga', 'Luna Yoga Studio', 'Evening classes start soon', 'See schedule']],
                ['pdf', 'luna-yoga-quote.pdf', 'Quote for window decals', ['Quote #1043', 'Luna Yoga  ·  window decals', [
                    ['Project'], ['Client', 'Luna Yoga'], ['Item', 'Front window decals, 2 panels'], ['Finish', 'Cut vinyl, white and gold'],
                    ['Quantity', '2'], ['Price', '$310 installed'], ['Timing'], 'Mockup revision requested for the class times.', 'Install date to be confirmed.']]],
            ],
        ];
    }
    return [
        'demo_001' => [
            ['floorplan', 'rivera-suite-floor-plan.png', 'Garden-view suite floor plan', ['Garden View Suite', 'Sample floor plan  ·  The Rivera Family']],
            ['pdf', 'rivera-care-plan-summary.pdf', 'Care plan summary', ['Care Plan Summary', 'The Rivera Family  ·  memory care', [
                ['Family'], ['Contact', 'Ana Rivera (daughter)'], ['Looking for', 'Memory care near the coast'], ['Best time to call', 'After 3 PM'],
                ['Preferences'], 'A quiet room with a garden view and a small patio.', 'Close to the family, with visiting hours in the afternoon.',
                ['Next steps'], 'Send two community options and book a tour.']]],
        ],
        'demo_002' => [
            ['pdf', 'chen-assisted-living-options.pdf', 'Assisted living options sent', ['Assisted Living Options', 'Chen Household  ·  referred by a hospital social worker', [
                ['Needs'], ['Timing', 'Within two weeks'], ['Care level', 'Assisted living'], ['Options sent'], 'Harbor House  ·  private studio, available now',
                'Maple Court  ·  one-bedroom, available next week', ['Next steps'], 'Call to choose a tour day.']]],
        ],
        'demo_003' => [
            ['floorplan', 'okafor-courtyard-room.png', 'Courtyard room layout', ['Courtyard Room', 'Sample floor plan  ·  The Okafor Family']],
        ],
    ];
}

/**
 * Write the sample attachments into <data_dir>/attachments and onto the demo records.
 * Called by tools/seed_demo.php, so the nightly reset restores them too. Old sample files are cleared first.
 */
function attachments_seed_demo(string $set, array &$leads): int
{
    $root = attachments_root();
    if (is_dir($root)) {
        attachments_remove_tree($root);
    }
    if (!function_exists('imagepng')) {
        return 0; // without GD the demo simply has no sample pictures
    }
    $plan = attachment_demo_plan($set);
    $count = 0;
    foreach ($leads as &$lead) {
        $id = (string)($lead['id'] ?? '');
        unset($lead['attachments']);
        if (!isset($plan[$id]) || !attachment_id_ok($id)) {
            continue;
        }
        $dir = attachment_dir($id);
        if ($dir === null || !attachments_ensure_dir($root) || !attachments_ensure_dir($dir)) {
            continue;
        }
        $list = [];
        foreach ($plan[$id] as $k => [$kind, $name, $note, $args]) {
            if ($kind === 'floorplan') {
                $bytes = attachment_sample_floorplan($args[0], $args[1]);
            } elseif ($kind === 'mockup') {
                $bytes = attachment_sample_mockup($args[0], $args[1], $args[2], $args[3]);
            } else {
                $bytes = attachment_sample_pdf($args[0], $args[1], $args[2]);
            }
            $ext = $kind === 'pdf' ? 'pdf' : 'png';
            $stored = 'att_' . bin2hex(random_bytes(8)) . '.' . $ext;
            file_put_contents($dir . '/' . $stored, $bytes);
            @chmod($dir . '/' . $stored, 0640);
            $when = date('c', time() - (90 - $k * 25) * 60);
            $att = [
                'id' => 'att_' . bin2hex(random_bytes(8)), 'name' => $name, 'mime' => $ext === 'pdf' ? 'application/pdf' : 'image/png',
                'ext' => $ext, 'size' => strlen($bytes), 'kind' => $ext === 'pdf' ? 'doc' : 'image',
                'uploaded_at' => $when, 'note' => $note, 'stored' => $stored,
            ];
            $list[] = $att;
            $lead['timeline'][] = ['id' => bin2hex(random_bytes(6)), 'type' => 'attachment', 'body' => 'Added ' . ($ext === 'pdf' ? 'file' : 'photo') . ': ' . $name, 'time' => $when];
            $count++;
        }
        $lead['attachments'] = $list;
    }
    unset($lead);
    return $count;
}

function attachments_remove_tree(string $dir): void
{
    $root = realpath(cfg()['data_dir']);
    $real = realpath($dir);
    if ($root === false || $real === false || !str_starts_with($real . '/', $root . '/attachments/')) {
        return; // only ever remove the attachments folder inside the data folder
    }
    foreach (scandir($real) ?: [] as $f) {
        if ($f === '.' || $f === '..') {
            continue;
        }
        $p = $real . '/' . $f;
        if (is_dir($p) && !is_link($p)) {
            foreach (glob($p . '/*') ?: [] as $g) {
                is_dir($g) ? null : @unlink($g);
            }
            @rmdir($p);
        } else {
            @unlink($p);
        }
    }
    @rmdir($real);
}
