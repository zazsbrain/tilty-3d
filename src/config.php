<?php
declare(strict_types=1);

/** Loads config.php (or the file named by CRM_CONFIG) and applies environment overrides. */
function cfg(bool $reload = false): array
{
    static $cfg = null;
    if ($reload) {
        $cfg = null;
    }
    if ($cfg !== null) {
        return $cfg;
    }
    $file = env('CRM_CONFIG') ?: APP_ROOT . '/config.php';
    if (!is_file($file)) {
        http_response_code(500);
        exit("Missing config.php. Run: cp config.example.php config.php\n");
    }
    $c = require $file;
    if (!is_array($c)) {
        http_response_code(500);
        exit("config.php must return an array.\n");
    }
    $defaults = [
        'name' => 'Tilty 3D', 'record_word' => 'Lead', 'note_label' => 'Next Step', 'logo_url' => '',
        'color_header' => '#1f2a44', 'color_accent' => '#f2b84b', 'color_bg' => '#f5f3ee',
        'timezone' => 'UTC', 'auto_refresh_seconds' => 30,
        'admin_user' => 'admin', 'admin_password_hash' => '', 'secure_cookie' => 'auto',
        'data_dir' => APP_ROOT . '/data',
        'public_base_url' => '', 'twilio_auth_token' => '', 'twilio_number' => '', 'forward_to_number' => '',
        'voice_greeting' => 'Please leave a message after the beep.', 'voice_name' => 'Polly.Joanna',
        'pipeline' => 'care-placement', 'presets' => [],
        'demo_mode' => false, 'demo_max_leads' => 40, 'demo_max_text' => 500, 'demo_max_timeline' => 40,
        'demo_max_contacts' => 8, 'embed_frame_ancestors' => '', 'demo_writes_per_10min' => 60, 'demo_logins_per_hour' => 30, 'demo_session_hours' => 12,
        'orbit_core_label' => 'SOLD',
        'max_attachment_bytes' => 5 * 1024 * 1024, 'max_attachments_per_lead' => 10,
    ];
    $c = array_merge($defaults, $c);
    $envMap = [
        'CRM_NAME' => 'name', 'CRM_TIMEZONE' => 'timezone', 'CRM_ADMIN_USER' => 'admin_user',
        'CRM_ADMIN_PASSWORD_HASH' => 'admin_password_hash', 'CRM_DATA_DIR' => 'data_dir',
        'PUBLIC_BASE_URL' => 'public_base_url', 'TWILIO_AUTH_TOKEN' => 'twilio_auth_token',
        'TWILIO_NUMBER' => 'twilio_number', 'FORWARD_TO_NUMBER' => 'forward_to_number', 'CRM_PIPELINE' => 'pipeline',
    ];
    foreach ($envMap as $var => $key) {
        if (env($var) !== '') {
            $c[$key] = env($var);
        }
    }
    if (env('CRM_DEMO_MODE') !== '') {
        $c['demo_mode'] = in_array(strtolower(env('CRM_DEMO_MODE')), ['1', 'true', 'on', 'yes'], true);
    }
    $c['demo_mode'] = $c['demo_mode'] === true; // only a real boolean true turns it on
    foreach (['demo_max_leads', 'demo_max_text', 'demo_max_timeline', 'demo_max_contacts', 'demo_writes_per_10min', 'demo_logins_per_hour', 'demo_session_hours'] as $k) {
        $c[$k] = max(1, (int)$c[$k]);
    }
    $dir = (string)$c['data_dir'];
    $c['data_dir'] = rtrim($dir[0] === '/' ? $dir : APP_ROOT . '/' . $dir, '/');
    $c['public_base_url'] = rtrim((string)$c['public_base_url'], '/');
    $c['auto_refresh_seconds'] = (int)$c['auto_refresh_seconds'];
    $c['max_attachment_bytes'] = max(1024, (int)$c['max_attachment_bytes']);
    $c['max_attachments_per_lead'] = max(1, (int)$c['max_attachments_per_lead']);
    $core = is_scalar($c['orbit_core_label']) ? trim((string)$c['orbit_core_label']) : '';
    $core = (string)preg_replace('/\s+/u', ' ', $core);
    $c['orbit_core_label'] = $core === '' ? 'SOLD' : (function_exists('mb_substr') ? mb_substr($core, 0, 12) : substr($core, 0, 12));
    return $cfg = $c;
}

/** Active pipeline preset: stages (keyed by id), default stage. The board always shows one colored column per stage. */
function pipeline(bool $reload = false): array
{
    static $p = null;
    if ($reload) {
        $p = null;
    }
    if ($p !== null) {
        return $p;
    }
    $name = (string)cfg()['pipeline'];
    $preset = cfg()['presets'][$name] ?? null;
    if (!is_array($preset) || empty($preset['stages'])) {
        http_response_code(500);
        exit("Pipeline preset '$name' not found in config.php presets.\n");
    }
    $stages = [];
    foreach ($preset['stages'] as $s) {
        $id = preg_replace('/[^a-z0-9_]/', '', strtolower((string)($s['id'] ?? ''))) ?? '';
        if ($id === '') {
            continue;
        }
        $stages[$id] = [
            'id'       => $id,
            'label'    => (string)($s['label'] ?? $id),
            'emoji'    => (string)($s['emoji'] ?? ''),
            'color'    => (string)($s['color'] ?? '#888888'),
            'outcomes' => array_values(array_map('strval', $s['outcomes'] ?? [])),
        ];
    }
    return $p = [
        'name'    => $name,
        'stages'  => $stages,
        'default' => array_key_first($stages),
    ];
}

function stage_of(array $lead): string
{
    $s = (string)($lead['status'] ?? '');
    return isset(pipeline()['stages'][$s]) ? $s : pipeline()['default'];
}
