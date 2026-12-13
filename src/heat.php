<?php
declare(strict_types=1);

/**
 * Heat (0-100): how "hot" a record is right now. Used by the Tilty and Tilty 3D views
 * (up = hotter). A record may carry an optional integer 'heat'. Records without it keep working:
 * a sensible heat is worked out from the stage, the urgent flag and the follow-up date,
 * and nothing is written to the data file until someone actually sets a heat.
 * Pure functions only (needs src/followup.php), so tests/heat_unit_test.php can load it on its own.
 */

const HEAT_MIN = 0;
const HEAT_MAX = 100;

/**
 * Validate a heat value from a request.
 * Returns an int 0..100, '' to go back to automatic heat (null or empty string), or false when invalid.
 * Accepts JSON integers and plain digit strings ("42", from forms). Refuses floats, booleans, arrays,
 * negative numbers, anything above 100 and text like "hot".
 */
function heat_parse(mixed $v): int|string|false
{
    if ($v === null || $v === '') {
        return '';
    }
    if (is_int($v)) {
        $n = $v;
    } elseif (is_string($v) && preg_match('/^\d{1,3}$/D', $v)) {
        $n = (int)$v;
    } else {
        return false;
    }
    return ($n >= HEAT_MIN && $n <= HEAT_MAX) ? $n : false;
}

/** The heat a stage "should" have on the 45 degree climb: 18 for the first stage up to 85 for the last. */
function heat_baseline(int $stageIndex, int $stageCount): int
{
    if ($stageCount <= 1) {
        return 50;
    }
    $i = max(0, min($stageCount - 1, $stageIndex));
    return (int)round(18 + 67 * $i / ($stageCount - 1));
}

/**
 * Automatic heat for a record with no saved heat: stage baseline, +15 when urgent,
 * +12 when the follow-up is overdue or +8 when it is due today. Clamped to 0..100.
 * $followupState is '' | 'upcoming' | 'today' | 'overdue'.
 */
function heat_auto(int $stageIndex, int $stageCount, bool $urgent, string $followupState): int
{
    $h = heat_baseline($stageIndex, $stageCount);
    if ($urgent) {
        $h += 15;
    }
    if ($followupState === 'overdue') {
        $h += 12;
    } elseif ($followupState === 'today') {
        $h += 8;
    }
    return max(HEAT_MIN, min(HEAT_MAX, $h));
}

/** True when the record carries its own valid saved heat. A bad hand-edited value is ignored. */
function heat_is_set(array $lead): bool
{
    return array_key_exists('heat', $lead) && is_int(heat_parse($lead['heat']));
}

/**
 * Effective heat of a record: its saved heat, or the automatic heat.
 * $stageIds is the ordered list of stage ids of the active pipeline; $today is YYYY-MM-DD.
 */
function heat_of(array $lead, array $stageIds, string $today): int
{
    if (heat_is_set($lead)) {
        return (int)heat_parse($lead['heat']);
    }
    $i = array_search((string)($lead['status'] ?? ''), $stageIds, true);
    $i = $i === false ? 0 : (int)$i;
    $fu = followup_info($lead['followup_at'] ?? null, $today);
    return heat_auto($i, count($stageIds), !empty($lead['urgent']), $fu['state'] ?? '');
}
