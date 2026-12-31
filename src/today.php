<?php
declare(strict_types=1);

/**
 * "Today" list: a short, ordered list of who to contact today.
 * Order (each lead appears once, under its highest-priority reason):
 *   1. Overdue follow-ups, oldest follow-up date first.
 *   2. Follow-ups due today.
 *   3. Urgent-flagged leads (most recently active first).
 *   4. Hot leads going cold (hottest first).
 * A lead touched today (a "Log a touch" entry dated today) is never listed as cooling. An urgent lead
 * drops off after a touch because a touch clears the urgent flag; an overdue or due-today lead stays
 * until its follow-up date is moved or cleared (the touch sheet offers the next follow-up date).
 * Leads in the last stage of the pipeline (Done / Closed) are left out.
 * Needs src/followup.php, src/heat.php and src/touch.php. Pure functions only, so
 * tests/today_unit_test.php can load it on its own.
 */

const TODAY_HOT = 70;        // heat at or above this counts as "hot"
const TODAY_COLD_DAYS = 5;   // no touch for this many days (or more) counts as "going cold"

/** Calendar date (YYYY-MM-DD, CRM time zone) of an ISO time, or '' when missing or invalid. */
function today_date_of(mixed $iso): string
{
    if (!is_string($iso) || $iso === '' || !($ts = strtotime($iso))) {
        return '';
    }
    return date('Y-m-d', $ts);
}

/**
 * Last contact with a lead: the newest "Touch" entry in its timeline, else its last_touch_at.
 * Returns ['date' => 'YYYY-MM-DD', 'kind' => 'touch'] , or when never touched the newest of
 * last_activity / note_updated_at / updated_at / created_at as ['kind' => 'activity'], or null.
 */
function today_last_contact(array $lead): ?array
{
    $best = '';
    foreach ((array)($lead['timeline'] ?? []) as $e) {
        if (is_array($e) && ($e['type'] ?? '') === 'Touch') {
            $d = today_date_of($e['time'] ?? null);
            if ($d !== '' && $d > $best) {
                $best = $d;
            }
        }
    }
    $d = today_date_of($lead['last_touch_at'] ?? null);
    if ($d !== '' && $d > $best) {
        $best = $d;
    }
    if ($best !== '') {
        return ['date' => $best, 'kind' => 'touch'];
    }
    foreach (['last_activity', 'note_updated_at', 'updated_at', 'created_at'] as $k) {
        $d = today_date_of($lead[$k] ?? null);
        if ($d !== '' && $d > $best) {
            $best = $d;
        }
    }
    return $best !== '' ? ['date' => $best, 'kind' => 'activity'] : null;
}

function today_days_word(int $n): string
{
    return $n . ($n === 1 ? ' day' : ' days');
}

/**
 * The Today list for $leads.
 * $stageIds: ordered stage ids of the active pipeline (the last one is treated as finished).
 * $today: YYYY-MM-DD in the CRM's time zone.
 * Returns a list of ['id', 'name', 'company', 'phone', 'reason' => 'overdue'|'due'|'urgent'|'cooling',
 *   'chip', 'title', 'heat', 'stage'], in display order.
 */
function today_list(array $leads, array $stageIds, string $today): array
{
    $last = $stageIds ? (string)$stageIds[count($stageIds) - 1] : null;
    $rows = [];
    foreach ($leads as $pos => $l) {
        if (!is_array($l) || !isset($l['id'])) {
            continue;
        }
        $stage = (string)($l['status'] ?? '');
        if (!in_array($stage, $stageIds, true)) {
            $stage = (string)($stageIds[0] ?? '');
        }
        if ($last !== null && count($stageIds) > 1 && $stage === $last) {
            continue; // finished
        }
        $fu = followup_info($l['followup_at'] ?? null, $today);
        $state = $fu['state'] ?? '';
        $contact = today_last_contact($l);
        $heat = heat_of($l, $stageIds, $today);
        $reason = null;
        $chip = '';
        $title = '';
        $sort = [9, 0, 0];
        if ($state === 'overdue') {
            $reason = 'overdue';
            $chip = $fu['text'];
            $title = $fu['title'];
            $sort = [0, followup_days($fu['date'], $today), 0]; // oldest date first
        } elseif ($state === 'today') {
            $reason = 'due';
            $chip = 'Due today';
            $title = 'Follow-up due today';
            $sort = [1, 0, 0];
        } elseif (!empty($l['urgent'])) {
            $reason = 'urgent';
            $chip = 'Urgent';
            $title = 'Flagged urgent';
            $sort = [2, 0, 0];
        } elseif ($heat >= TODAY_HOT && !($contact && $contact['kind'] === 'touch' && $contact['date'] === $today)) { // touched today: not cooling
            $quiet = $contact ? -followup_days($contact['date'], $today) : null; // days since last contact
            $quiet = $quiet === null ? null : max(0, $quiet);
            $noTouch = $quiet === null || $quiet >= TODAY_COLD_DAYS;
            $drifting = $state === '' || ($state === 'upcoming' && $fu['days'] > TODAY_COLD_DAYS);
            if ($noTouch || $drifting) {
                $reason = 'cooling';
                $what = $contact && $contact['kind'] === 'touch' ? 'no touch' : 'no activity';
                if ($quiet === null) {
                    $tail = 'no activity yet';
                } elseif ($quiet === 0) {
                    $tail = 'follow-up drifting';
                } else {
                    $tail = $what . ' in ' . today_days_word($quiet);
                }
                if ($noTouch && $drifting && $state === '' && $quiet !== null && $quiet > 0) {
                    $tail .= ', no follow-up set';
                }
                $chip = 'Cooling · heat ' . $heat . ', ' . $tail;
                $title = 'Hot lead going cold';
                $sort = [3, -$heat, 0];
            }
        }
        if ($reason === null) {
            continue;
        }
        $phone = (string)($l['phone'] ?? '');
        $rows[] = [
            'id' => (string)$l['id'], 'name' => (string)($l['name'] ?? ''), 'company' => (string)($l['company'] ?? ''),
            'phone' => $phone, 'tel' => tel_digits($phone), 'reason' => $reason, 'chip' => $chip, 'title' => $title,
            'heat' => $heat, 'stage' => $stage, 'sort' => $sort, 'pos' => $pos,
            'recent' => $contact['date'] ?? '',
        ];
    }
    usort($rows, function ($a, $b) {
        $c = $a['sort'] <=> $b['sort'];
        if ($c !== 0) {
            return $c;
        }
        if ($a['reason'] === 'urgent' || $a['reason'] === 'due') { // most recently active first
            $c = strcmp($b['recent'], $a['recent']);
            if ($c !== 0) {
                return $c;
            }
        }
        return $a['pos'] <=> $b['pos'];
    });
    foreach ($rows as &$r) {
        unset($r['sort'], $r['pos'], $r['recent']);
    }
    return $rows;
}

/** Digits and a leading + only, for tel: links (same as tel() in src/view.php). */
function tel_digits(string $p): string
{
    return preg_replace('/[^0-9+]/', '', $p) ?? '';
}
