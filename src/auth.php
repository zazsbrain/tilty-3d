<?php
declare(strict_types=1);

function start_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    $secure = cfg()['secure_cookie'];
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    session_name('tilty3d'); // was 'cbcrm' before 0.7.0: existing sessions end once, people sign in again
    session_set_cookie_params([
        'lifetime' => 60 * 60 * 24 * 30,
        'path'     => '/',
        'secure'   => $secure === 'auto' ? $https : $secure === 'on',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.gc_maxlifetime', (string)(60 * 60 * 24 * 30));
    session_start();
}

function is_logged_in(): bool
{
    if (empty($_SESSION['crm_user'])) {
        return false;
    }
    if (!empty($_SESSION['crm_demo'])) {
        // Demo sign-ins only work while demo mode is on, and expire.
        if (!cfg()['demo_mode'] || time() > (int)($_SESSION['demo_until'] ?? 0)) {
            $_SESSION = [];
            return false;
        }
    }
    return true;
}

/** True for a visitor who used "Try the demo". */
function is_demo(): bool
{
    return is_logged_in() && !empty($_SESSION['crm_demo']);
}

/** True for the real admin login (never a demo visitor). */
function is_admin(): bool
{
    return is_logged_in() && empty($_SESSION['crm_demo']);
}

/** Pages and actions that only the admin may use. Demo visitors get 403. */
function require_admin(): void
{
    require_login();
    if (!is_admin()) {
        http_response_code(403);
        if (is_json_request()) {
            header('Content-Type: application/json');
            exit(json_encode(['ok' => false, 'error' => 'not available in the demo']));
        }
        exit('Not available in the demo. This area is for the administrator only.');
    }
}

function require_login(): void
{
    start_session();
    if (!is_logged_in()) {
        if (is_json_request()) {
            http_response_code(401);
            header('Content-Type: application/json');
            exit(json_encode(['ok' => false, 'error' => 'login required']));
        }
        header('Location: login.php');
        exit;
    }
}

function attempt_login(string $user, string $pass): bool
{
    $c = cfg();
    if ($c['admin_password_hash'] === '') {
        return false;
    }
    $ok = hash_equals($c['admin_user'], $user) && password_verify($pass, $c['admin_password_hash']);
    if ($ok) {
        session_regenerate_id(true);
        $_SESSION['crm_user'] = $user;
        unset($_SESSION['crm_demo'], $_SESSION['demo_until']);
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
        return true;
    }
    // Slow down guessing.
    $_SESSION['login_fail'] = ($_SESSION['login_fail'] ?? 0) + 1;
    usleep(min(5, (int)$_SESSION['login_fail']) * 400000);
    return false;
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . h(csrf_token()) . '">';
}

/** Every state-changing request must carry the token (form field or X-CSRF-Token header). */
function require_csrf(array $input): void
{
    $sent = (string)($input['csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''));
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || empty($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], $sent)) {
        http_response_code(403);
        if (is_json_request()) {
            header('Content-Type: application/json');
            exit(json_encode(['ok' => false, 'error' => 'bad csrf token']));
        }
        exit('Security token missing or expired. Go back, refresh the page, and try again.');
    }
}

function is_json_request(): bool
{
    return stripos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== false
        || stripos($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json') !== false;
}
