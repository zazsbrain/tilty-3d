<?php
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';

// The "Today" list as JSON, so the panel can refresh after a touch without reloading the page.
// Read-only, login required (demo visitors are signed in like everywhere else), GET only.
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    http_response_code(405);
    header('Allow: GET');
    exit(json_encode(['ok' => false, 'error' => 'GET only.']));
}
start_session();
if (!is_logged_in()) {
    http_response_code(401);
    exit(json_encode(['ok' => false, 'error' => 'Please log in.']));
}
$today = date('Y-m-d'); // in the CRM's configured time zone
$rows = today_list(leads_all(), array_keys(pipeline()['stages']), $today);
$out = [];
foreach ($rows as $r) {
    $out[] = [
        'id' => $r['id'], 'name' => $r['name'], 'company' => $r['company'], 'tel' => $r['tel'],
        'reason' => $r['reason'], 'chip' => $r['chip'], 'title' => $r['title'],
    ];
}
echo json_encode(['ok' => true, 'today' => $today, 'count' => count($out), 'items' => $out], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE);
