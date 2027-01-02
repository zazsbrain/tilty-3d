<?php
declare(strict_types=1);
/**
 * Fill CRM_DATA_DIR with synthetic demo records (made-up names, 555-01xx numbers, example.com emails).
 * Usage: php tools/seed_demo.php [care-placement|rainbow-sales] [--force]
 * The set should match the 'pipeline' chosen in config.php.
 * Follow-up dates are worked out from today's date (in the configured time zone) every time this runs,
 * so the demo always has a few overdue, due-today and upcoming follow-ups, even after the nightly reset.
 * 'heat' gives each record a heat (0-100) for the Tilty views: at least one hot early-stage record
 * (Fast Track, above the climb) and one cooled-off late-stage record (Drift Zone, below it).
 */
require_once __DIR__ . '/../src/bootstrap.php';

$set = (string)cfg()['pipeline'];
$force = false;
foreach (array_slice($argv, 1) as $a) {
    if ($a === '--force') { $force = true; } else { $set = $a; }
}

// [name, company, phone, email, stage, urgent, note, minutes ago, contacts, timeline, outcome]
// 'followups' maps a record's position in 'leads' (0 = first) to a relative date for strtotime().
$sets = [
    'care-placement' => [
        'followups' => [0 => '-2 days', 1 => 'today', 2 => '-1 day', 3 => '+2 days', 4 => '+5 days',
                        7 => '+1 day', 8 => '+4 days', 11 => '+3 days', 13 => '+7 days'],
        'heat' => [0 => 88, 1 => 30, 2 => 33, 3 => 60, 4 => 31, 5 => 22,
                   6 => 92, 7 => 47, 8 => 84, 9 => 22, 10 => 52, 11 => 93, 12 => 21, 13 => 58, 14 => 38, 15 => 66, 16 => 45],
        'touches' => [2 => [['called', 'Left a voicemail for Daniel', 1500]], 3 => [['met', 'Walked through the floor plan', 4300]], 4 => [['called', 'Settling in well', 9000]],
                      6 => [['emailed', 'Sent the list of coastal communities', 200]], 8 => [['texted', 'Confirmed Thursday afternoon call', 700]],
                      11 => [['met', 'Toured the garden courtyard together', 1300]], 13 => [['called', 'Checked in after the first week', 2600]]],
        'leads' => [
            ['The Rivera Family', '', '(213) 555-0101', 'ana.rivera@example.com', 'new', true,
             'Daughter Ana called about memory care for her father. Wants options near the coast. Call back after 3 PM.', 25,
             [['Ana Rivera', 'Daughter', '(213) 555-0102']],
             [['Text', '+12135550102', 'Hi, this is Ana. Is today still good for a quick call?', 30]]],
            ['Chen Household', '', '(213) 555-0111', '', 'new', false, 'Referred by a hospital social worker. Needs assisted living within two weeks.', 180, [], []],
            ['The Okafor Family', '', '(213) 555-0121', '', 'contacted', false, 'Left voicemail Monday. Try son Daniel on Thursday.', 1500,
             [['Daniel Okafor', 'Son', '(213) 555-0122']], [['Voicemail', '+12135550121', 'Voicemail (42s)', 2900]]],
            ['The Patel Family', '', '(213) 555-0131', '', 'consult', false, 'Tour scheduled Friday 10 AM at two communities. Bring the medication list.', 4300, [], []],
            ['Lindqvist Family', '', '(213) 555-0141', '', 'placed', false, 'Moved in last week. Follow-up call in 30 days.', 10000, [], []],
            ['The Morgan Family', '', '(213) 555-0151', '', 'done', false, 'Decided to keep care at home for now.', 30000, [], []],
            ['The Nguyen Family', '', '(213) 555-0162', 'linh.nguyen@example.com', 'new', true,
             'Son Linh needs memory care for his mother within the week. Asked about a room with a garden view.', 40,
             [['Linh Nguyen', 'Son', '(213) 555-0163']], []],
            ['Alvarez Household', '', '(213) 555-0164', '', 'new', false, 'Comparing assisted living and in-home help for Grandma Rosa. Prefers email.', 320, [], []],
            ['The Brooks Family', '', '(213) 555-0165', 'marcus.brooks@example.com', 'contacted', true,
             'Spoke with Marcus yesterday. Needs a place that takes his father\'s insurance. Call back today.', 900,
             [['Marcus Brooks', 'Son', '(213) 555-0166']], []],
            ['The Nakamura Family', '', '(213) 555-0167', '', 'contacted', false, 'Sent the brochure last week. No reply yet; daughter Keiko is traveling.', 2600,
             [['Keiko Nakamura', 'Daughter', '(213) 555-0168']], []],
            ['Singh Household', '', '(213) 555-0169', '', 'contacted', false, 'Called about respite care for two weeks in January. Sending options.', 1900, [], []],
            ['The Kowalski Family', '', '(213) 555-0170', 'ewa.kowalski@example.com', 'consult', true,
             'Assessment booked Thursday 2 PM. Mom had a fall last weekend, so timing matters.', 600,
             [['Ewa Kowalski', 'Daughter', '(213) 555-0171']], []],
            ['The Adeyemi Family', '', '(213) 555-0172', '', 'consult', false, 'Toured one community in October, then went quiet. Try again with a new option.', 12000, [], []],
            ['The Fischer Family', '', '(213) 555-0173', '', 'placed', false, 'Moved into assisted living Monday. Check in after the first month.', 8000, [], []],
            ['Romero Household', '', '(213) 555-0174', '', 'placed', false, 'Placed three weeks ago. Family asked about adding physical therapy.', 20000, [], []],
            ['The Walsh Family', '', '(213) 555-0175', '', 'done', false, 'Settled in and happy. Closed with a thank-you note from the family.', 40000, [], []],
            ['The Haddad Family', '', '(213) 555-0176', '', 'done', false, 'Chose a community closer to their daughter out of state.', 50000, [], []],
        ],
        'inbox' => [
            ['sms', '+12135550199', 'Hello, a friend gave me this number. My mom needs help finding a place. Can someone call me?', 12],
            ['voicemail', '+12135550188', 'Voicemail (37s)', 95],
        ],
    ],
    'rainbow-sales' => [
        'followups' => [0 => 'today', 1 => '-2 days', 3 => '+2 days', 4 => '-1 day', 5 => '+5 days'],
        'heat' => [0 => 91, 1 => 24, 2 => 62, 3 => 58, 4 => 77, 5 => 29, 6 => 96],
        'touches' => [1 => [['emailed', 'Sent the intro and a price sheet', 2000]], 4 => [['called', 'Walked Owen through the demo', 3900]], 6 => [['met', 'Signed at the kickoff meeting', 8900]]],
        'leads' => [
            ['Sam Ortiz', 'Brightside Bakery', '(213) 555-0161', 'sam@example.com', 'new', true, 'Wants AI to answer catering questions on the website.', 15, [], []],
            ['Priya Nair', 'Nair Dental', '', 'priya@example.org', 'waiting', false, 'Sent intro email. Waiting for reply.', 2000, [], []],
            ['Leo Grant', 'Grant Landscaping', '', 'leo@example.net', 'mockup_needed', false, 'Quote builder from photos. Start mockup this week.', 3000, [], []],
            ['Mia Rossi', 'Rossi Law', '', 'mia@example.com', 'mockup_progress', false, 'Intake chatbot draft 60% done.', 600, [], []],
            ['Owen Park', 'Park Fitness', '', 'owen@example.com', 'mockup_delivered', false, 'Demo sent. Follow up Tuesday for feedback.', 4000, [], []],
            ['Zoe Adams', 'Adams Realty', '', 'zoe@example.com', 'proposal', false, 'Proposal sent. Decision expected end of month.', 7000, [], []],
            ['Ravi Shah', 'Shah Auto', '', 'ravi@example.com', 'closed', false, 'Signed. Kickoff on the 1st.', 9000, [], [], 'Won'],
        ],
        'inbox' => [],
    ],
];

if (!isset($sets[$set])) { fwrite(STDERR, "Unknown demo set '$set'. Choose: " . implode(', ', array_keys($sets)) . "\n"); exit(1); }
if (!$force && (is_file(data_path(LEADS)) || is_file(data_path(INBOX)))) {
    fwrite(STDERR, "Data already exists in " . cfg()['data_dir'] . ". Add --force to REPLACE it with demo data.\n");
    exit(1);
}
$ago = fn(int $m): string => date('c', time() - $m * 60);
$leads = [];
foreach ($sets[$set]['leads'] as $n => $r) {
    [$name, $company, $phone, $email, $stage, $urgent, $note, $mins, $contacts, $timeline] = $r;
    $lead = [
        'id' => sprintf('demo_%03d', $n + 1), 'name' => $name, 'company' => $company, 'phone' => $phone, 'email' => $email,
        'status' => $stage, 'urgent' => $urgent, 'note' => $note, 'note_updated_at' => $ago($mins),
        'contacts' => array_map(fn($c) => ['name' => $c[0], 'role' => $c[1], 'phone' => $c[2]], $contacts),
        'timeline' => array_map(fn($e) => ['id' => bin2hex(random_bytes(6)), 'type' => $e[0], 'from' => $e[1], 'body' => $e[2], 'time' => $ago($e[3])], $timeline),
        'created_at' => $ago($mins + 60), 'updated_at' => $ago($mins),
    ];
    if (isset($r[10])) { $lead['outcome'] = $r[10]; }
    if (isset($sets[$set]['heat'][$n])) { $lead['heat'] = $sets[$set]['heat'][$n]; }
    if (isset($sets[$set]['followups'][$n])) { $lead['followup_at'] = date('Y-m-d', strtotime($sets[$set]['followups'][$n])); }
    if (isset($sets[$set]['touches'][$n])) { // sample touches, so the timeline shows "Log a touch" entries
        foreach ($sets[$set]['touches'][$n] as [$kind, $note, $minsAgo]) {
            $lead['timeline'][] = ['id' => bin2hex(random_bytes(6)), 'type' => 'Touch', 'kind' => $kind, 'body' => touch_body($kind, $note), 'time' => $ago($minsAgo)];
            $lead['last_touch'] = $kind;
            $lead['last_touch_at'] = $ago($minsAgo);
        }
    }
    $leads[] = $lead;
}
$items = [];
foreach ($sets[$set]['inbox'] as $i => [$type, $from, $body, $mins]) {
    $items[] = ['id' => 'demo_item_' . ($i + 1), 'type' => $type, 'from' => $from, 'body' => $body, 'time' => $ago($mins), 'attached_to' => null];
}
$attCount = attachments_seed_demo($set, $leads); // sample photos and files, restored on every reset
store_update(LEADS, [], function (array &$d) use ($leads) { $d = ['leads' => $leads]; });
store_update(INBOX, [], function (array &$d) use ($items) { $d = ['items' => $items]; });
echo "Loaded demo set '$set': " . count($leads) . " records, " . count($items) . " inbox items and " . $attCount . " sample attachments into " . cfg()['data_dir'] . "\n";
