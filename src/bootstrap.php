<?php
declare(strict_types=1);

define('APP_ROOT', dirname(__DIR__));

require __DIR__ . '/env.php';
require __DIR__ . '/config.php';
require __DIR__ . '/storage.php';
require __DIR__ . '/auth.php';
require __DIR__ . '/demo.php';
require __DIR__ . '/twilio.php';
require __DIR__ . '/followup.php';
require __DIR__ . '/heat.php';
require __DIR__ . '/touch.php';
require __DIR__ . '/today.php';
require __DIR__ . '/leads.php';
require __DIR__ . '/view.php';
require __DIR__ . '/setup.php';
require __DIR__ . '/attachments.php';

// First run: a copy with no config.php, or with no admin password yet, sends visitors to the setup page.
if (PHP_SAPI !== 'cli' && !defined('CRM_SETUP') && setup_needed()) {
    header('Location: setup.php');
    exit;
}
$setupNoConfig = defined('CRM_SETUP') && !is_file(setup_config_path());

if (!$setupNoConfig) {
    date_default_timezone_set(cfg()['timezone']);
}
mb_internal_encoding('UTF-8');
if (!$setupNoConfig) {
    assert_data_outside_webroot();
}

if (PHP_SAPI !== 'cli' && !empty($_FILES) && !defined('CRM_ALLOW_UPLOADS')) { // only public/attachment.php accepts uploads
    http_response_code(400);
    exit('File uploads are not supported.');
}

header('X-Content-Type-Options: nosniff');
if (!defined('CRM_EMBED')) { // only public/embed.php may be framed, and it sets its own frame-ancestors rule
    header('X-Frame-Options: DENY');
}
header('Referrer-Policy: same-origin');

/** Request body as an array: JSON or form-encoded. */
function request_input(): array
{
    if (stripos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== false) {
        $j = json_decode((string)file_get_contents('php://input'), true);
        return is_array($j) ? $j : [];
    }
    return $_POST;
}
