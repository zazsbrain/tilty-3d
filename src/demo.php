<?php
declare(strict_types=1);

/**
 * Public demo mode helpers (everything here is inert unless 'demo_mode' => true).
 * Visitors who click "Try the demo" get a session flagged crm_demo. They can use the board
 * (move cards, add notes) but cannot reach admin-only pages, and they are rate limited and capped.
 */

const RATELIMIT = 'ratelimit';

function demo_enabled(): bool
{
    return cfg()['demo_mode'] === true;
}

/** Visitor address, hashed so no raw IP is stored. Uses the connection address, never a spoofable header. */
function visitor_key(): string
{
    return substr(hash('sha256', (string)($_SERVER['REMOTE_ADDR'] ?? 'unknown') . '|' . cfg()['data_dir']), 0, 24);
}

/**
 * Count one event for $bucket and say whether it is still within $max per $window seconds.
 * Storage: data/ratelimit.json, hashed addresses and timestamps only.
 */
function rate_limit_ok(string $bucket, int $max, int $window): bool
{
    $key = $bucket . ':' . visitor_key();
    $now = time();
    $allowed = true;
    store_update(RATELIMIT, [], function (array &$db) use ($key, $max, $window, $now, &$allowed) {
        foreach ($db as $k => $times) { // forget anything older than a day
            $db[$k] = array_values(array_filter((array)$times, fn($t) => $t > $now - 86400));
            if (!$db[$k]) { unset($db[$k]); }
        }
        $recent = array_values(array_filter($db[$key] ?? [], fn($t) => $t > $now - $window));
        if (count($recent) >= $max) {
            $allowed = false;
            $db[$key] = $recent;
            return;
        }
        $recent[] = $now;
        $db[$key] = $recent;
    });
    return $allowed;
}

/** Sign the visitor in as the demo user. Returns an error message, or '' on success. */
function demo_login(): string
{
    if (!demo_enabled()) {
        return 'The demo is not turned on.';
    }
    if (!rate_limit_ok('demo_login', cfg()['demo_logins_per_hour'], 3600)) {
        return 'Too many demo sign-ins from your address. Please try again in a little while.';
    }
    session_regenerate_id(true);
    $_SESSION = [
        'crm_user'   => 'demo',
        'crm_demo'   => true,
        'demo_until' => time() + cfg()['demo_session_hours'] * 3600,
        'csrf'       => bin2hex(random_bytes(32)),
    ];
    return '';
}

function demo_deny(string $message, int $code = 403): never
{
    http_response_code($code);
    if (is_json_request()) {
        header('Content-Type: application/json');
        exit(json_encode(['ok' => false, 'error' => $message]));
    }
    exit(h($message) . ' <a href="index.php">Back to the board</a>');
}

/** The banner shown on every page while demo mode is on. */
function demo_banner(): string
{
    if (!demo_enabled()) {
        return '';
    }
    return '<div class="demoBanner" role="note">🧪 <b>Demo.</b> Everything here is fake data and it resets nightly. Please do not enter real names, numbers or private information.</div>';
}

/**
 * Called by save.php for demo visitors, after login and CSRF checks.
 * Rate limits (per session and per address), allows only normal board actions, caps text and counts. Returns the cleaned input.
 */
function demo_guard(string $action, array $in): array
{
    $allowed = ['create', 'status', 'urgent', 'note', 'followup', 'heat', 'touch', 'add_note', 'add_contact', 'update', 'attach', 'create_from_item'];
    if (!in_array($action, $allowed, true)) {
        demo_deny('That action is not available in the demo.');
    }
    // Two limits: per demo session (the limit itself) and per visitor address (3x, so a shared network still works).
    $limit = cfg()['demo_writes_per_10min'];
    $now = time();
    $recent = array_values(array_filter((array)($_SESSION['demo_writes'] ?? []), fn($t) => $t > $now - 600));
    if (count($recent) >= $limit || !rate_limit_ok('demo_write', $limit * 3, 600)) {
        demo_deny('You are saving too fast for the demo. Please wait a few minutes.', 429);
    }
    $recent[] = $now;
    $_SESSION['demo_writes'] = $recent;
    // Cap text lengths. Everything is also escaped on output.
    $max = cfg()['demo_max_text'];
    $caps = ['name' => 80, 'company' => 80, 'phone' => 30, 'email' => 80, 'contact_name' => 80, 'contact_role' => 40,
             'contact_phone' => 30, 'followup_at' => 40, 'heat' => 8, 'note' => $max, 'body' => $max, 'summary' => $max, 'status' => 40, 'outcome' => 40,
             'kind' => 20, 'touch_note' => 200, 'id' => 80, 'item_id' => 80, 'lead_id' => 80];
    foreach ($in as $k => $v) {
        if (is_array($v)) {
            unset($in[$k]);
        } elseif ($k !== 'csrf' && is_string($v)) {
            $in[$k] = mb_substr($v, 0, $caps[$k] ?? 80);
        }
    }
    if (in_array($action, ['create', 'create_from_item'], true) && count(leads_all()) >= cfg()['demo_max_leads']) {
        demo_deny('The demo is full (' . cfg()['demo_max_leads'] . ' records). It resets every night.', 409);
    }
    $lead = lead_find((string)($in['id'] ?? ''));
    if ($lead && in_array($action, ['add_note', 'touch'], true) && count($lead['timeline'] ?? []) >= cfg()['demo_max_timeline']) {
        demo_deny('This record has reached the demo limit for notes.', 409);
    }
    if ($lead && $action === 'add_contact' && count($lead['contacts'] ?? []) >= cfg()['demo_max_contacts']) {
        demo_deny('This record has reached the demo limit for contacts.', 409);
    }
    return $in;
}
