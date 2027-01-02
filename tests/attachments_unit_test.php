<?php
declare(strict_types=1);
// Unit tests for photo and file attachments (src/attachments.php).
// Usage: php tests/attachments_unit_test.php
// Uses a temporary data folder with synthetic data. Never touches config.php or data/.
$root = dirname(__DIR__);
$tmp = sys_get_temp_dir() . '/tilty_att_unit_' . bin2hex(random_bytes(4));
mkdir($tmp . '/data', 0770, true);
$writeCfg = function (bool $demo) use ($root, $tmp): void {
    $c = "<?php\n\$c = require " . var_export($root . '/config.example.php', true) . ";\n"
        . "\$c['data_dir'] = " . var_export($tmp . '/data', true) . ";\n"
        . "\$c['demo_mode'] = " . ($demo ? 'true' : 'false') . ";\n"
        . "\$c['max_attachments_per_lead'] = 3;\n"
        . "return \$c;\n";
    file_put_contents($tmp . '/config.php', $c);
};
$writeCfg(false);
putenv('CRM_CONFIG=' . $tmp . '/config.php');
require $root . '/src/bootstrap.php';

$pass = 0; $fail = 0;
function check(bool $ok, string $what): void { global $pass, $fail; if ($ok) { $pass++; echo "PASS  $what\n"; } else { $fail++; echo "FAIL  $what\n"; } }
function tmpfile_with(string $bytes, string $ext): string { global $tmp; $p = $tmp . '/f_' . bin2hex(random_bytes(4)) . '.' . $ext; file_put_contents($p, $bytes); return $p; }
function png_bytes(int $w = 40, int $h = 30): string { $im = imagecreatetruecolor($w, $h); imagefill($im, 0, 0, imagecolorallocate($im, 240, 200, 120)); ob_start(); imagepng($im); return (string)ob_get_clean(); }
function jpg_bytes(): string { $im = imagecreatetruecolor(40, 30); ob_start(); imagejpeg($im); return (string)ob_get_clean(); }
function webp_bytes(): string { $im = imagecreatetruecolor(40, 30); ob_start(); imagewebp($im); return (string)ob_get_clean(); }

$png = tmpfile_with(png_bytes(), 'png');
$jpg = tmpfile_with(jpg_bytes(), 'jpg');
$webp = function_exists('imagewebp') ? tmpfile_with(webp_bytes(), 'webp') : null;
$pdf = tmpfile_with(attachment_sample_pdf('Sample', 'Unit test', ['Hello']), 'pdf');
$txt = tmpfile_with("A plain text note.\nSecond line.\n", 'txt');

// ---- validation: real files accepted ----
check(attachment_validate($png, 'photo.png')['ok'] === true, 'real PNG accepted');
check(attachment_validate($jpg, 'photo.jpg')['ok'] === true, 'real JPEG accepted');
check(attachment_validate($jpg, 'photo.JPEG')['ok'] === true, 'real JPEG with .JPEG accepted');
if ($webp) { check(attachment_validate($webp, 'photo.webp')['ok'] === true, 'real WebP accepted'); }
check(attachment_validate($pdf, 'plan.pdf')['ok'] === true, 'real PDF accepted');
check(attachment_validate($txt, 'notes.txt')['ok'] === true, 'plain TXT accepted');
check((attachment_validate($jpg, 'photo.jpeg')['ext'] ?? '') === 'jpg', 'jpeg is stored with the jpg extension');

// ---- validation: disguised and disallowed files refused ----
$phpInJpg = tmpfile_with("<?php echo 'hello'; ?>", 'jpg');
check(attachment_validate($phpInJpg, 'photo.jpg')['ok'] === false, 'PHP code renamed to .jpg refused');
$htmlInJpg = tmpfile_with("<html><script>alert(1)</script></html>", 'jpg');
check(attachment_validate($htmlInJpg, 'photo.jpg')['ok'] === false, 'HTML renamed to .jpg refused');
$pngAsJpg = tmpfile_with(png_bytes(), 'jpg');
check(attachment_validate($pngAsJpg, 'photo.jpg')['ok'] === false, 'PNG content with a .jpg name refused (extension must match content)');
$svg = tmpfile_with('<svg xmlns="http://www.w3.org/2000/svg"><rect width="1" height="1"/></svg>', 'svg');
check(attachment_validate($svg, 'pic.svg')['ok'] === false, '.svg refused');
$svgPng = tmpfile_with('<svg xmlns="http://www.w3.org/2000/svg"></svg>', 'png');
check(attachment_validate($svgPng, 'pic.png')['ok'] === false, 'SVG content renamed to .png refused');
check(attachment_validate($phpInJpg, 'shell.php')['ok'] === false, '.php refused');
check(attachment_validate($png, 'photo.png.php')['ok'] === false, 'double extension ending in .php refused');
check(attachment_validate($png, 'page.html')['ok'] === false, '.html refused');
$zip = tmpfile_with("PK\x03\x04" . str_repeat("\0", 40), 'zip');
check(attachment_validate($zip, 'archive.zip')['ok'] === false, '.zip refused');
$exe = tmpfile_with("MZ" . str_repeat("\0", 60), 'txt');
check(attachment_validate($exe, 'program.txt')['ok'] === false, 'program renamed to .txt refused');
$htmlTxt = tmpfile_with("<!doctype html><p>hi</p>", 'txt');
check(attachment_validate($htmlTxt, 'page.txt')['ok'] === false, 'HTML renamed to .txt refused');
$bin = tmpfile_with("abc\0def", 'txt');
check(attachment_validate($bin, 'odd.txt')['ok'] === false, 'binary .txt refused');
$fakePdf = tmpfile_with("not a pdf at all", 'pdf');
check(attachment_validate($fakePdf, 'doc.pdf')['ok'] === false, 'fake PDF refused');
check(attachment_validate(tmpfile_with('', 'png'), 'empty.png')['ok'] === false, 'empty file refused');
$big = tmpfile_with(png_bytes(20, 20) . str_repeat('x', 3000), 'png');
check(attachment_validate($big, 'big.png', 2000)['ok'] === false, 'oversized file refused');
check(attachment_max_bytes() === 5 * 1024 * 1024, 'default size limit is 5 MB');

// ---- ids and names ----
check(attachment_id_ok('demo_001') && attachment_id_ok('lead_20270102_070000_abc123') && attachment_id_ok('att_0123456789abcdef'), 'normal ids accepted');
foreach (['../etc', '..', 'a/b', 'a.b', '', 'a b', "a\nb", str_repeat('a', 81), '/abs'] as $badId) {
    check(!attachment_id_ok($badId), 'unsafe id refused: ' . json_encode($badId));
}
check(!attachment_id_ok(['x']), 'array id refused');
check(attachment_dir('../x') === null, 'no folder for an unsafe lead id');
check(!attachment_stored_ok('../att_0123456789abcdef.png') && !attachment_stored_ok('att_0123456789abcdef.php') && attachment_stored_ok('att_0123456789abcdef.png'), 'stored file names must match att_<16 hex>.<allowed ext>');
check(attachment_clean_name('../../etc/hosts.png', 'png') === 'hosts.png', 'folder parts removed from display name');
check(attachment_clean_name('C:\\Users\\me\\Floor "Plan".png', 'png') === 'Floor Plan.png', 'backslashes and quotes removed from display name');
check(attachment_clean_name("bad\x01name.pdf", 'pdf') === 'badname.pdf', 'control characters removed from display name');
check(attachment_clean_name('report.php', 'pdf') === 'report.pdf', 'display name ends with the real extension');
check(mb_strlen(attachment_clean_name(str_repeat('a', 300) . '.png', 'png')) === 120, 'display name cut to 120 characters');
check(str_ends_with(attachment_clean_name(str_repeat('a', 300) . '.png', 'png'), '.png'), 'cut display name keeps its extension');
check(attachment_clean_note("  two   words\n ") === 'two words', 'caption whitespace collapsed');

// ---- store, list, timeline, limit, delete ----
$leadId = lead_create(['name' => 'Sample Family']);
$old = lead_find($leadId);
check(!isset($old['attachments']) && lead_attachments($old) === [], 'a record without an attachments key has none (no migration needed)');
$r = attachment_store($leadId, $png, 'Floor plan.png', 'Living room', false, false);
check($r['ok'] === true, 'PNG stored on the record');
$a1 = $r['attachment'] ?? [];
check(attachment_stored_ok($a1['stored'] ?? null) && !str_contains((string)($a1['stored'] ?? ''), 'Floor'), 'stored under a random opaque name');
$p1 = attachment_path($leadId, $a1);
check($p1 !== null && is_file($p1), 'stored file exists outside public/');
check($p1 !== null && str_starts_with($p1, realpath($tmp . '/data/attachments') . '/'), 'stored file is inside data/attachments');
check($p1 !== null && (fileperms($p1) & 0777) === 0640, 'stored file mode is 640');
check((fileperms(attachment_dir($leadId)) & 0777) === 0770, 'lead attachment folder mode is 770');
check(($a1['kind'] ?? '') === 'image' && ($a1['mime'] ?? '') === 'image/png' && ($a1['note'] ?? '') === 'Living room', 'metadata has kind, mime and caption');
$l = lead_find($leadId);
check(attachment_count($l) === 1, 'record lists 1 attachment');
$tl = array_values(array_filter($l['timeline'], fn($e) => ($e['type'] ?? '') === 'attachment'));
check(count($tl) === 1 && str_contains($tl[0]['body'], 'Floor plan.png'), 'adding logs an attachment entry on the timeline');

$r = attachment_store($leadId, $pdf, 'Care plan.pdf', '', false, false);
check($r['ok'] === true && ($r['attachment']['kind'] ?? '') === 'doc', 'PDF stored as a document');
$r = attachment_store($leadId, $phpInJpg, 'photo.jpg', '', false, false);
check($r['ok'] === false && $r['code'] === 400, 'fake JPG refused when storing');
$r = attachment_store('../' . $leadId, $png, 'x.png', '', false, false);
check($r['ok'] === false && $r['code'] === 400, 'path-traversal lead id refused when storing');
$r = attachment_store('lead_missing', $png, 'x.png', '', false, false);
check($r['ok'] === false && $r['code'] === 404, 'unknown lead refused');
$r = attachment_store($leadId, $png, 'x.png', '', true, true);
check($r['ok'] === false, 'a file that is not a real HTTP upload is refused when move is requested');

$r = attachment_store($leadId, $txt, 'notes.txt', '', false, false);
check($r['ok'] === true && attachment_count(lead_find($leadId)) === 3, 'third attachment stored (limit is 3 in this test)');
$r = attachment_store($leadId, $png, 'extra.png', '', false, false);
check($r['ok'] === false && $r['code'] === 409 && attachment_count(lead_find($leadId)) === 3, 'per-lead limit enforced');
check(count(glob(attachment_dir($leadId) . '/*')) === 3, 'refused extra file left nothing on disk');

$del = attachment_delete($leadId, '../../x');
check($del['ok'] === false && $del['code'] === 400, 'path-traversal attachment id refused when deleting');
$del = attachment_delete($leadId, (string)$a1['id']);
check($del['ok'] === true && !is_file((string)$p1), 'delete removes the file from disk');
$l = lead_find($leadId);
check(attachment_count($l) === 2 && attachment_find($l, (string)$a1['id']) === null, 'delete removes it from the record');
$tl = array_values(array_filter($l['timeline'], fn($e) => ($e['type'] ?? '') === 'attachment'));
check(count($tl) === 4 && str_contains(end($tl)['body'], 'Removed'), 'deleting logs an attachment entry on the timeline');
check(attachment_delete($leadId, (string)$a1['id'])['code'] === 404, 'deleting twice gives not found');

// tampered metadata cannot point outside the folder
check(attachment_path($leadId, ['stored' => '../../../config.example.php']) === null, 'tampered stored name cannot escape the folder');
check(attachment_path('../data', ['stored' => 'att_0123456789abcdef.png']) === null, 'tampered lead id cannot escape the folder');

// ---- demo samples and demo-mode refusal ----
$writeCfg(true);
cfg(true);
check(demo_enabled(), 'demo mode on for the next checks');
exec('CRM_CONFIG=' . escapeshellarg($tmp . '/config.php') . ' php ' . escapeshellarg($root . '/tools/seed_demo.php') . ' care-placement --force 2>&1', $o, $rc);
check($rc === 0, 'seed_demo.php runs in demo mode');
$riv = lead_find('demo_001');
check(attachment_count($riv) === 2, 'care-placement sample: Rivera has 2 sample attachments');
foreach (lead_attachments($riv) as $sa) {
    $sp = attachment_path('demo_001', $sa);
    check($sp !== null && attachment_validate($sp, (string)$sa['name'])['ok'] === true, 'sample ' . $sa['name'] . ' passes the same strict checks');
}
check(attachment_count(lead_find('demo_002')) === 1 && attachment_count(lead_find('demo_003')) === 1, 'care-placement sample: Chen and Okafor have 1 each');
$before = glob(attachments_root() . '/*/*');
$r = attachment_store('demo_001', $png, 'x.png', '', false, false);
check($r['ok'] === false && $r['code'] === 403, 'demo mode refuses storing');
$first = lead_attachments(lead_find('demo_001'))[0];
$r = attachment_delete('demo_001', (string)$first['id']);
check($r['ok'] === false && $r['code'] === 403, 'demo mode refuses deleting');
check(glob(attachments_root() . '/*/*') === $before && attachment_count(lead_find('demo_001')) === 2, 'demo refusal changed no files or records');
// reset restores samples after one is removed by hand
unlink((string)attachment_path('demo_001', $first));
exec('CRM_CONFIG=' . escapeshellarg($tmp . '/config.php') . ' php ' . escapeshellarg($root . '/tools/reset_demo.php') . ' 2>&1', $o2, $rc2);
$riv = lead_find('demo_001');
$allThere = $rc2 === 0 && attachment_count($riv) === 2;
foreach (lead_attachments($riv) as $sa) { $allThere = $allThere && attachment_path('demo_001', $sa) !== null; }
check($allThere, 'reset_demo.php restores the sample attachments');

exec('rm -rf ' . escapeshellarg($tmp));
echo "\nPASSED=$pass FAILED=$fail\n";
exit($fail ? 1 : 0);
