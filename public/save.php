<?php
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';
require_login();
$in = request_input();
require_csrf($in);

$action = (string)($in['action'] ?? '');
if (is_demo()) {
    $in = demo_guard($action, $in);
}
$id = (string)($in['id'] ?? '');
$stages = pipeline()['stages'];

/** Refuse a bad request (HTTP 400) with a short reason, as JSON for the board and plain text for forms. */
function bad_request(string $message): never
{
    http_response_code(400);
    if (is_json_request()) {
        header('Content-Type: application/json');
        exit(json_encode(['ok' => false, 'error' => $message]));
    }
    header('Content-Type: text/plain; charset=utf-8');
    exit($message);
}

// Follow-up date: validated before anything is saved. '' or null clears it; otherwise a real YYYY-MM-DD date.
$followup = null; // null = this request does not touch the follow-up date
if ($action === 'followup' || array_key_exists('followup_at', $in)) {
    $followup = array_key_exists('followup_at', $in) ? followup_parse($in['followup_at']) : null;
    if ($followup === null) {
        bad_request('Follow-up must be a real date written YYYY-MM-DD, or empty to clear it.');
    }
}
$apply_followup = function (array &$l) use ($followup): void {
    if ($followup === '') {
        unset($l['followup_at']);
    } elseif ($followup !== null) {
        $l['followup_at'] = $followup;
    }
};
// Heat (0-100, used by the Tilty views): validated before anything is saved. '' or null = back to automatic heat.
$heat = null; // null = this request does not touch the heat
if ($action === 'heat' || array_key_exists('heat', $in)) {
    $heat = array_key_exists('heat', $in) ? heat_parse($in['heat']) : false;
    if ($heat === false) {
        bad_request('Heat must be a whole number from 0 to 100, or empty for automatic heat.');
    }
}
$apply_heat = function (array &$l) use ($heat): void {
    if ($heat === '') {
        unset($l['heat']);
    } elseif (is_int($heat)) {
        $l['heat'] = $heat;
    }
};
$ok = false;
$redirect = 'index.php';

switch ($action) {
    case 'create':
        $id = lead_create($in);
        $ok = true;
        $redirect = 'lead.php?id=' . urlencode($id);
        break;

    case 'status':
        $new = (string)($in['status'] ?? '');
        if (isset($stages[$new])) {
            $ok = lead_update($id, function (array &$l) use ($new, $stages) {
                if (($l['status'] ?? '') !== $new) {
                    timeline_add($l, 'Stage', 'Moved to ' . $stages[$new]['label']);
                }
                $l['status'] = $new;
                if (!$stages[$new]['outcomes']) {
                    unset($l['outcome']);
                }
            });
        }
        break;

    case 'urgent':
        $ok = lead_update($id, function (array &$l) {
            $l['urgent'] = empty($l['urgent']);
        });
        break;

    case 'note': // the short "next step" note shown on the card
        $note = clean_text($in['note'] ?? '', 2000);
        $ok = lead_update($id, function (array &$l) use ($note) {
            $l['note'] = $note;
            $l['note_updated_at'] = date('c');
        });
        break;

    case 'followup': // the follow-up date on the card ('' clears it)
        $ok = lead_update($id, $apply_followup);
        break;

    case 'heat': // heat, and optionally the stage in the same save (a drag on the Tilty slope moves both at once)
        $new = array_key_exists('status', $in) ? (string)$in['status'] : null;
        if ($new !== null && !isset($stages[$new])) {
            bad_request('Unknown stage.');
        }
        $ok = lead_update($id, function (array &$l) use ($new, $stages, $apply_heat) {
            if ($new !== null && stage_of($l) !== $new) {
                timeline_add($l, 'Stage', 'Moved to ' . $stages[$new]['label']);
                $l['status'] = $new;
                if (!$stages[$new]['outcomes']) {
                    unset($l['outcome']);
                }
            }
            $apply_heat($l);
        });
        break;

    case 'touch': // log that someone was reached: timeline entry, urgent cleared, heat lifted a little, optional new follow-up date
        $kind = touch_kind($in['kind'] ?? null);
        if ($kind === null) {
            bad_request('Touch must be one of: Called, Emailed, Met, Texted.');
        }
        $touchNote = clean_text($in['touch_note'] ?? '', TOUCH_NOTE_MAX);
        $touchFollow = null; // null = keep the current follow-up date
        if (array_key_exists('followup_at', $in)) {
            $touchFollow = followup_parse($in['followup_at']);
            if ($touchFollow === null) {
                bad_request('Follow-up must be a real date written YYYY-MM-DD, or empty to clear it.');
            }
        }
        $stageIds = array_keys($stages);
        $today = date('Y-m-d');
        $ok = lead_update($id, function (array &$l) use ($kind, $touchNote, $touchFollow, $stageIds, $today) {
            timeline_add($l, 'Touch', touch_body($kind, $touchNote), ['kind' => $kind]);
            $l['heat'] = touch_heat_after(heat_of($l, $stageIds, $today));
            $l['urgent'] = false;
            $l['last_touch_at'] = date('c');
            $l['last_touch'] = $kind;
            if ($touchFollow === '') {
                unset($l['followup_at']);
            } elseif (is_string($touchFollow)) {
                $l['followup_at'] = $touchFollow;
            }
        });
        $redirect = 'lead.php?id=' . urlencode($id);
        break;

    case 'add_note': // a timeline entry
        $body = clean_text($in['body'] ?? '');
        if ($body !== '') {
            $ok = lead_update($id, fn(array &$l) => timeline_add($l, 'Note', $body));
        }
        $redirect = 'lead.php?id=' . urlencode($id);
        break;

    case 'add_contact':
        $c = [
            'name'  => clean_text($in['contact_name'] ?? '', 200),
            'role'  => clean_text($in['contact_role'] ?? '', 100),
            'phone' => clean_text($in['contact_phone'] ?? '', 40),
        ];
        if ($c['name'] !== '' || $c['phone'] !== '') {
            $ok = lead_update($id, function (array &$l) use ($c) {
                $l['contacts'][] = $c;
            });
        }
        $redirect = 'lead.php?id=' . urlencode($id);
        break;

    case 'update':
        $status = (string)($in['status'] ?? '');
        $ok = lead_update($id, function (array &$l) use ($in, $status, $stages, $apply_followup, $apply_heat) {
            foreach (['name' => 200, 'company' => 200, 'phone' => 40, 'email' => 200, 'summary' => 5000] as $f => $max) {
                if (array_key_exists($f, $in)) {
                    $l[$f] = clean_text($in[$f], $max);
                }
            }
            $apply_followup($l);
            $apply_heat($l);
            if (array_key_exists('note', $in) && clean_text($in['note'], 2000) !== ($l['note'] ?? '')) {
                $l['note'] = clean_text($in['note'], 2000);
                $l['note_updated_at'] = date('c');
            }
            if (isset($stages[$status]) && ($l['status'] ?? '') !== $status) {
                timeline_add($l, 'Stage', 'Moved to ' . $stages[$status]['label']);
                $l['status'] = $status;
            }
            $outs = $stages[stage_of($l)]['outcomes'];
            $o = (string)($in['outcome'] ?? '');
            if ($outs && in_array($o, $outs, true)) {
                $l['outcome'] = $o;
            } elseif (!$outs || $o === '') {
                unset($l['outcome']);
            }
        });
        $redirect = 'lead.php?id=' . urlencode($id);
        break;

    case 'attach':
        $ok = inbox_attach((string)($in['item_id'] ?? ''), (string)($in['lead_id'] ?? ''));
        $redirect = 'inbox.php';
        break;

    case 'create_from_item':
        $item = null;
        foreach (inbox_items() as $i) {
            if ($i['id'] === ($in['item_id'] ?? '')) {
                $item = $i;
            }
        }
        if ($item) {
            $newId = lead_create(['name' => clean_text($in['name'] ?? '') ?: 'New ' . cfg()['record_word'], 'phone' => $item['from'] ?? '']);
            $ok = inbox_attach($item['id'], $newId);
            $redirect = 'lead.php?id=' . urlencode($newId);
        }
        break;
}

if (is_json_request()) {
    header('Content-Type: application/json');
    http_response_code($ok ? 200 : 400);
    $extra = $followup !== null ? ['followup_at' => $followup] : [];
    if ($ok && $heat !== null && ($l = lead_find($id))) { // the heat now in effect (saved or automatic) and the stage
        $extra += ['heat' => heat_of($l, array_keys($stages), date('Y-m-d')), 'heat_set' => heat_is_set($l), 'status' => stage_of($l)];
    }
    if ($ok && $action === 'touch' && ($l = lead_find($id))) { // what changed, so the page can update without a reload
        $fu = followup_parse($l['followup_at'] ?? null);
        $extra += ['heat' => heat_of($l, array_keys($stages), date('Y-m-d')), 'heat_set' => heat_is_set($l), 'urgent' => false,
                   'followup_at' => ($fu === null ? '' : $fu), 'kind' => (string)($l['last_touch'] ?? '')];
    }
    echo json_encode(['ok' => $ok, 'id' => $id] + $extra);
    exit;
}
header('Location: ' . $redirect, true, 303);
