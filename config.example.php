<?php
/**
 * Tilty 3D configuration.
 *
 * Copy this file to config.php (git-ignored) and edit it:
 *     cp config.example.php config.php
 *
 * Secrets can live here or in environment variables. An environment variable
 * with the same name in UPPER_CASE (shown in brackets) always wins.
 */
return [
    // ---- Branding -------------------------------------------------------
    'name'         => 'Tilty 3D',          // [CRM_NAME] shown in the header and browser tab
    'record_word'  => 'Lead',                   // what one card is called: Lead, Family, Client...
    'note_label'   => 'Next Step',              // title of the short note on each card
    'logo_url'     => '',                       // optional, e.g. 'assets/logo.png' (put the file in public/assets)
    'color_header' => '#1f2a44',
    'color_accent' => '#f2b84b',
    'color_bg'     => '#f5f3ee',
    'timezone'     => 'America/New_York',       // [CRM_TIMEZONE] any PHP timezone name
    'auto_refresh_seconds' => 30,               // board reloads so new texts appear; 0 = off

    // ---- Login (always on) ----------------------------------------------
    'admin_user'          => 'admin',           // [CRM_ADMIN_USER]
    'admin_password_hash' => '',                // [CRM_ADMIN_PASSWORD_HASH] make one with: php tools/hash_password.php
    'secure_cookie'       => 'auto',            // 'auto' (secure when HTTPS), 'on', or 'off'

    // ---- Storage --------------------------------------------------------
    // Must be OUTSIDE public/. The app refuses to run otherwise.
    'data_dir' => __DIR__ . '/data',            // [CRM_DATA_DIR]

    // ---- Photos and files on a lead ---------------------------------------
    // JPG, PNG and WebP photos, PDF and TXT files only. Files are kept in data_dir/attachments, outside public/.
    'max_attachment_bytes'    => 5 * 1024 * 1024, // largest file allowed, in bytes (5 MB). PHP's upload_max_filesize and post_max_size must be at least this big.
    'max_attachments_per_lead' => 10,            // most attachments one record can hold

    // ---- Public demo mode (default OFF) -----------------------------------
    // Only for a throwaway demo site with FAKE data. Turns on a "Try the demo" button on
    // the login page that signs visitors in without a password, shows a banner, and limits
    // what demo visitors can do. The admin login keeps working. Twilio is forced off.
    // Reset the fake data every night with tools/reset_demo.php (see README, "Public demo mode").
    'demo_mode'               => false,         // [CRM_DEMO_MODE] true / false
    'demo_max_leads'          => 40,            // demo visitors cannot create records beyond this many in total
    'demo_max_text'           => 500,           // longest note, summary or message a demo visitor can save (characters)
    'demo_max_timeline'       => 40,            // timeline entries per record
    'demo_max_contacts'       => 8,             // extra contacts per record
    'demo_writes_per_10min'   => 60,            // saves allowed per demo session every 10 minutes (3x that per visitor address)
    'demo_logins_per_hour'    => 30,            // "Try the demo" sign-ins allowed per address per hour
    'demo_session_hours'      => 12,            // a demo sign-in expires after this long
    'embed_frame_ancestors'   => '',            // sites allowed to show embed.php in an <iframe>: space-separated origins, e.g. 'https://example.com https://*.example.com'. Empty = this site only. embed.php answers only while demo_mode is true.

    // ---- Phone (Twilio) — optional --------------------------------------
    // Leave twilio_auth_token empty and the webhooks stay switched off (they answer 404).
    'public_base_url'   => '',                  // [PUBLIC_BASE_URL] e.g. 'https://crm.example.com' (exact URL Twilio calls)
    'twilio_auth_token' => '',                  // [TWILIO_AUTH_TOKEN] used only to check X-Twilio-Signature
    'twilio_number'     => '',                  // [TWILIO_NUMBER] your Twilio number, E.164, e.g. '+12135550100'
    'forward_to_number' => '',                  // [FORWARD_TO_NUMBER] cell that rings first; empty = straight to voicemail
    'voice_greeting'    => 'Hello. Please leave your name, your phone number, and a short message, and we will call you back as soon as possible.',
    'voice_name'        => 'Polly.Joanna',

    // ---- Pipeline -------------------------------------------------------
    // Pick a preset below, or add your own. The board is always one COLORED COLUMN per stage:
    // swipe sideways on a phone (headers stay in view), every column side by side on an iPad in landscape.
    // Each stage needs an 'id', a 'label' and its own 'color' (#rrggbb). Header text turns white or
    // dark automatically for contrast. 'emoji' is optional. A stage with 'outcomes' asks for one of
    // them (for example Won / Lost).
    'pipeline' => 'care-placement',             // [CRM_PIPELINE]

    // Word in the middle of the Tilty 3D orbit (and the homepage embed): a bright gold bullseye, the goal every ring spirals toward.
    // Up to 12 characters. Empty = SOLD. Stage names (Board columns, pills) are not changed.
    'orbit_core_label' => 'SOLD',

    'presets' => [
        'care-placement' => [
            'stages' => [
                ['id' => 'new',       'label' => 'New',       'emoji' => '🟢', 'color' => '#3fa66b'],
                ['id' => 'contacted', 'label' => 'Contacted', 'emoji' => '🔵', 'color' => '#3272bd'],
                ['id' => 'consult',   'label' => 'Consult',   'emoji' => '🟣', 'color' => '#7b5cc9'],
                ['id' => 'placed',    'label' => 'Placed',    'emoji' => '✅', 'color' => '#2b7a7a'],
                ['id' => 'done',      'label' => 'Done',      'emoji' => '⚪', 'color' => '#9ca3af'],
            ],
        ],
        'rainbow-sales' => [
            'stages' => [
                ['id' => 'new',              'label' => 'New Lead',           'color' => '#ef4444'],
                ['id' => 'waiting',          'label' => 'Waiting',            'color' => '#f97316'],
                ['id' => 'mockup_needed',    'label' => 'Mockup Needed',      'color' => '#eab308'],
                ['id' => 'mockup_progress',  'label' => 'Mockup in Progress', 'color' => '#22c55e'],
                ['id' => 'mockup_delivered', 'label' => 'Mockup Delivered',   'color' => '#3b82f6'],
                ['id' => 'proposal',         'label' => 'Proposal',           'color' => '#4f46e5'],
                ['id' => 'closed',           'label' => 'Closed',             'color' => '#334155', 'outcomes' => ['Won', 'Lost']],
            ],
        ],
    ],
];
