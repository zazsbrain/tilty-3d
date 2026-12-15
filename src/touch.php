<?php
declare(strict_types=1);

/**
 * "Log a touch": one tap records that someone was reached (Called, Emailed, Met or Texted).
 * A touch writes a timeline entry, clears the urgent flag and lifts the heat a little.
 * Touches live only in the lead's timeline (type "Touch"), so older data files work unchanged.
 * Pure helpers only, so tests/touch_unit_test.php can load this file on its own.
 */

const TOUCH_KINDS = ['called' => 'Called', 'emailed' => 'Emailed', 'met' => 'Met', 'texted' => 'Texted'];
const TOUCH_HEAT_LIFT = 8;
const TOUCH_NOTE_MAX = 200;

/** The touch kind from a request ('called', 'emailed', 'met', 'texted'), or null when invalid. */
function touch_kind(mixed $v): ?string
{
    if (!is_string($v)) {
        return null;
    }
    $k = strtolower(trim($v));
    return isset(TOUCH_KINDS[$k]) ? $k : null;
}

/** The heat after a touch: the heat in effect now, plus TOUCH_HEAT_LIFT, never above 100. */
function touch_heat_after(int $heatNow): int
{
    return max(0, min(100, $heatNow + TOUCH_HEAT_LIFT));
}

/** Timeline text for a touch: "Called" or "Called · Left a voicemail". */
function touch_body(string $kind, string $note): string
{
    $label = TOUCH_KINDS[$kind] ?? ucfirst($kind);
    return $note !== '' ? $label . ' · ' . $note : $label;
}
