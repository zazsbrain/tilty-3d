<?php
declare(strict_types=1);
define('CRM_ALLOW_UPLOADS', true); // only this page may receive an uploaded file
require __DIR__ . '/../src/bootstrap.php';

// Photos and files attached to a lead. Login is always required; nothing here is public.
//   GET  attachment.php?lead=<id>&id=<att id>[&download=1]   show or download one file
//   POST attachment.php  action=upload (multipart: lead, file, note)  or  action=delete (lead, id)
// POST needs the CSRF token and is refused on a public demo site.

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
start_session();

function attachment_wants_json(): bool
{
    return is_json_request() || strtolower((string)($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'fetch';
}

function attachment_reply(bool $ok, string $message, string $leadId, int $code, array $extra = []): never
{
    if (attachment_wants_json()) {
        http_response_code($code);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        exit(json_encode(array_merge(['ok' => $ok, $ok ? 'message' : 'error' => $message], $extra), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE));
    }
    if ($leadId !== '' && attachment_id_ok($leadId) && lead_find($leadId)) {
        $_SESSION['att_flash'] = ['ok' => $ok, 'text' => $message];
        header('Location: lead.php?id=' . rawurlencode($leadId) . '#attachments');
        exit;
    }
    http_response_code($code);
    exit(h($message));
}

if (!is_logged_in()) {
    if ($method === 'POST' && attachment_wants_json()) {
        http_response_code(401);
        header('Content-Type: application/json');
        exit(json_encode(['ok' => false, 'error' => 'login required']));
    }
    header('Location: login.php');
    exit;
}

if ($method === 'GET' || $method === 'HEAD') {
    $leadId = $_GET['lead'] ?? '';
    $attId = $_GET['id'] ?? '';
    $notFound = function (): never {
        http_response_code(404);
        header('Content-Type: text/plain; charset=utf-8');
        header('Cache-Control: no-store');
        exit('Attachment not found.');
    };
    if (!attachment_id_ok($leadId) || !attachment_id_ok($attId)) {
        $notFound();
    }
    $lead = lead_find($leadId);
    $att = $lead ? attachment_find($lead, $attId) : null;
    $path = $att ? attachment_path($leadId, $att) : null;
    if ($path === null) {
        $notFound();
    }
    $ext = strtolower((string)pathinfo($path, PATHINFO_EXTENSION));
    $mime = ATTACHMENT_TYPES[$ext]['mime'] ?? 'application/octet-stream';
    $download = ($_GET['download'] ?? '') === '1';
    header_remove('Content-Type');
    header('Content-Type: ' . $mime . ($mime === 'text/plain' ? '; charset=utf-8' : ''));
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, max-age=300');
    header('Content-Security-Policy: default-src \'none\'; img-src \'self\'; style-src \'unsafe-inline\'; sandbox');
    header('X-Frame-Options: SAMEORIGIN'); // the lead page's own preview window may show a PDF or TXT
    header('Cross-Origin-Resource-Policy: same-origin');
    header('Content-Disposition: ' . attachment_disposition($download ? 'attachment' : 'inline', (string)($att['name'] ?? ('file.' . $ext))));
    header('Content-Length: ' . (string)filesize($path));
    if ($method === 'HEAD') {
        exit;
    }
    readfile($path);
    exit;
}

if ($method !== 'POST') {
    header('Allow: GET, HEAD, POST');
    attachment_reply(false, 'Method not allowed.', '', 405);
}

// A body bigger than post_max_size arrives with empty $_POST and $_FILES.
if (empty($_POST) && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
    attachment_reply(false, 'That file is too large for the server to accept.', '', 413);
}

$in = $_POST;
require_csrf($in);
$leadId = is_string($in['lead'] ?? null) ? $in['lead'] : '';
$action = is_string($in['action'] ?? null) ? $in['action'] : '';

if (demo_enabled() || is_demo()) {
    attachment_reply(false, ATTACHMENT_DEMO_MESSAGE, $leadId, 403);
}

if ($action === 'upload') {
    $f = $_FILES['file'] ?? null;
    if (!is_array($f) || is_array($f['error'] ?? null)) {
        attachment_reply(false, 'Please choose a photo or file to attach.', $leadId, 400);
    }
    $err = (int)($f['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE) {
        attachment_reply(false, 'That file is too large. The limit is ' . attachment_max_label() . ' per file.', $leadId, 400);
    }
    if ($err !== UPLOAD_ERR_OK) {
        attachment_reply(false, 'Please choose a photo or file to attach.', $leadId, 400);
    }
    $res = attachment_store($leadId, (string)$f['tmp_name'], (string)($f['name'] ?? ''), (string)($in['note'] ?? ''), true, true);
    if (!$res['ok']) {
        attachment_reply(false, $res['error'], $leadId, (int)$res['code']);
    }
    $a = $res['attachment'];
    attachment_reply(true, 'Attached ' . $a['name'] . '.', $leadId, 200, ['attachment' => ['id' => $a['id'], 'name' => $a['name']]]);
}

if ($action === 'delete') {
    $attId = is_string($in['id'] ?? null) ? $in['id'] : '';
    $res = attachment_delete($leadId, $attId);
    if (!$res['ok']) {
        attachment_reply(false, $res['error'], $leadId, (int)$res['code']);
    }
    attachment_reply(true, 'Attachment deleted.', $leadId, 200);
}

attachment_reply(false, 'Unknown action.', $leadId, 400);
