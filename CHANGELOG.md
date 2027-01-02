# Changelog

## Unreleased — Photo and file attachments

### Photos & Files
- Each lead page has a **Photos & Files** section. The administrator can attach JPG, PNG and WebP photos and PDF and TXT files, with an optional short caption, from a computer, or from a phone or iPad camera or photo library. Photos show as thumbnails; tap one to open a full-size preview with zoom and **Download**. PDFs and text files show as document cards and open in the same preview. Deleting asks for a second tap to confirm.
- Board cards show a small 📎 count when a lead has attachments. In the **Library** view, the open book shows clickable attachment pills that open the same preview.
- Adding or removing an attachment is logged on the lead's timeline.

### Safety
- Files are stored outside `public/`, in `data_dir/attachments/<record>/`, under random names (`att_<16 hex>.<ext>`, mode 640). Record ids and attachment ids must match `^[a-zA-Z0-9_-]+$`, so paths cannot be tricked. Display names are cleaned and cut to 120 characters.
- A file is accepted only when its extension is on the allowlist and its real content matches (magic bytes via `finfo`, plus `getimagesize` for images). SVG, HTML, PHP, programs and archives are refused. Limits: `max_attachment_bytes` (default 5 MB) and `max_attachments_per_lead` (default 10).
- `attachment.php` serves files only to signed-in users, with `nosniff`, a strict Content-Security-Policy and private caching. Uploads and deletes need a POST with the CSRF token. Other pages still refuse uploads.
- On a public demo site, attachments are read-only: upload and delete answer HTTP 403. The sample data now includes synthetic floor plans, mockups and PDF summaries drawn by PHP, and the nightly reset restores them.
- Older records without attachments keep working with no migration. New `src/attachments.php`, `public/attachment.php`, `public/assets/attachments.js`, `public/assets/attachments.css`, `tests/attachments_unit_test.php`, and smoke-test checks.

## 0.9.1 — 2027-01-01
A first-run setup page for new installations and a refreshed printable quick-start cheat sheet.

### First-run setup
- A fresh copy of Tilty 3D with no `config.php` (or no admin password yet) now opens a **setup page** (`setup.php`) instead of an error. It asks for the business name, what you call your contacts (Leads, Clients, Families or your own word), the pipeline stages (start from a preset, then rename, add, remove or reorder, at least 2; the last stage is the goal), an admin password with confirmation (at least 10 characters, stored only as a secure hash) and whether to start with sample data or an empty board. **Finish** writes `config.php` and signs you in on the board.
- The setup page locks itself once the copy is set up. It writes `config.php` safely (mode 640), never overwrites a configured `config.php`, and refuses if one appears while setup is running. Saving needs a CSRF token and a POST. `CRM_CONFIG` and the other environment settings keep working.
- On a public demo site (`demo_mode`), `setup.php` shows a clearly labeled preview of the setup steps. Finish saves nothing there.
- README install steps now say to open your site and follow the setup page; the manual `config.php` path stays as an alternative. New `tests/setup_unit_test.php` and smoke-test checks.

### Quick-start cheat sheet
- Refreshed the one-page printable quick-start cheat sheet (`docs/tilty-3d-quick-start.pdf`) for 0.9.1. It now covers all four views, including Library, the **☀ Today** list and first-run setup.

## 0.9.0 — 2027-01-01
A Library view that shows leads as books on shelves, a Today list of who to contact, and easier ways to get started and share feedback.

### Library view
- New fourth view, **▤ Library** (Board | Tilty | Tilty 3D | Library), also at `?view=library`. Each pipeline stage is a wooden shelf and each lead is a book standing on its stage's shelf, in the Clean Light look.
- On a spine: book height shows heat (with a small heat pip), book thickness shows how much activity is on the timeline, and overdue, due-today or urgent books are pulled out with a ribbon and a small flag. Books on a shelf are sorted overdue, due today, urgent, then by heat.
- Tap a spine to open the book, and tap the spine in the open book to close it. The open book shows name, stage, heat, Call, Text, email, the urgent toggle, Move to shelf, follow-up presets (Tomorrow, +3 days, Next Mon, Clear) and date picker, the next-step note, Log a touch, the activity timeline (newest first) and a link to the full lead page. Previous / next book buttons flip through the shelves.
- Same records, same stage pills and Due pill, and the same CSRF-protected `save.php`. Edits made in the book show up on the Board, Tilty and Tilty 3D straight away. On wide screens the shelves sit in two bays (three for pipelines with 6 or more stages) so the whole bookcase fits an iPad landscape screen; on phones the shelves stack and scroll sideways.

### Today list
- New **☀ Today** button in the top bar, in all four views (Board, Tilty, Tilty 3D and Library), with a badge showing how many leads to contact today. One tap opens a panel with a short, ordered list.
- Order: overdue follow-ups first (oldest first), then follow-ups due today, then urgent leads, then hot leads going cold (heat 70 or more, with no touch or activity for 5 days or more, or a follow-up that is drifting). Each lead appears once, with a short reason such as **Overdue · Dec 16**, **Due today**, **Urgent** or **Cooling · heat 84, no touch in 6 days**. Leads in the last stage (Done or Closed) are left out.
- Each row has **Call** (hidden when there is no phone number) and **✓ Log a touch**, which uses the existing touch sheet. After a touch the list updates without reloading the page. Tap a name to open the lead. An empty list says **Nothing due today**. `?today=1` opens the list straight away.
- Works on iPad landscape and on phones. Demo visitors can use it. New `src/today.php`, read-only `public/today.php`, `public/assets/today.js`, `tests/today_unit_test.php`, and smoke-test checks.

### Getting started and feedback
- Added guided feedback forms for bug reports, feature requests and showing your setup.
- Added a contributor welcome guide in `CONTRIBUTING.md`.
- Added a printable one-page quick-start cheat sheet (`docs/tilty-3d-quick-start.pdf`).
- Added a looping 3D orbit demo GIF at the top of the README.

## 0.8.0 — 2026-12-18
Log a touch, a gold SOLD bullseye at the center of the orbit, a login-free self-moving embed for other sites, demo links that land straight in the demo, and a fuller demo set.

### The middle of the Tilty 3D orbit is the SOLD goal
- The center of the Tilty 3D orbit, and of the homepage embed (`embed.php`), is now a bright gold bullseye labeled **SOLD**, the goal the rings spiral toward. Before, it showed the last stage's name and color, which was a dull gray DONE on the 'care-placement' pipeline. It reads clearly on Clean Light, Warm Paper, Dark Slate and Midnight.
- New `orbit_core_label` setting in `config.php` (default `SOLD`, up to 12 characters; empty falls back to SOLD). Existing `config.php` files need no change.
- Stage names and colors are unchanged everywhere else: Board columns, stage pills, the Done filter and the stage rings.
- Cards that would cover the gold SOLD bullseye are nudged aside (the shortest move left, right, up or down), and nudged cards that land on each other are eased apart, so SOLD stays readable with the cards showing in the Tilty 3D view and the embed. Only card positions on screen change: the records, each card's place on its ring, card size, pulse speed and the default angle are unchanged, and each card's stem now ends at the nudged card.

### Fuller demo data
- The 'care-placement' demo set in tools/seed_demo.php now has 17 made-up families instead of 6, spread across all five stages (New 4, Contacted 4, Consult 3, Placed 3, Done 3). It keeps the original 6 and adds 11 more in the same style, with hot Fast Track leads, cooled Drift Zone leads, 4 urgent flags, overdue, due-today and upcoming follow-ups, and 7 sample touches in all. The nightly reset loads the fuller set.
- The smoke test sets its demo record cap to the seeded count + 2, and expects 6 upcoming follow-up badges for 'care-placement'.

### Log a touch
- New **✓ Touch** button on every Board card, a **✓ Log a touch** button in the shared Tilty / Tilty 3D inspector, and a **Log a touch** panel on the lead page. Pick **Called**, **Emailed**, **Met** or **Texted**, add an optional short note (up to 200 characters), and it is logged.
- A touch adds a **✓ Touch** entry to the lead's timeline, clears the urgent flag, and lifts the heat by 8 (never above 100). The lifted heat is saved as the record's heat, so it stays put.
- After a touch on the board or in the inspector, the sheet offers the next follow-up: **Tomorrow**, **+3 days**, **Next Mon**, or **Keep** the current date.
- New CSRF-protected `touch` action in `save.php`. The kind must be one of the four (anything else gets HTTP 400). An optional `followup_at` sets the follow-up date in the same save. Touches live only in the timeline, so older data files work unchanged.
- Demo visitors can log touches, with the same rate limits, and touches count toward the demo's timeline limit.
- `tools/seed_demo.php` gives a few demo records sample touches, so the nightly reset shows them.
- New `src/touch.php`, `tests/touch_unit_test.php`, and smoke-test checks for the touch action.

### A small self-moving embed for other sites
- New `embed.php`: a read-only, login-free, cookie-free picture of the Tilty 3D orbit that slowly turns by itself, made to sit in an `<iframe>` on another page. Same demo records, same Clean Light look and Edge-On Heat angle (14° pitch, -6° roll, -24° yaw), same pulsing follow-up halos, and a "selected" card that walks through the leads needing attention. No header, toolbar, banner or tweak panel.
- It answers only while `demo_mode` is on (otherwise HTTP 403), accepts only GET and HEAD, and sends names, stage, heat and follow-up dates only: no notes, phones or emails.
- Which sites may show it is the new `embed_frame_ancestors` setting in `config.php` (space-separated origins such as `https://example.com https://*.example.com`; empty means this site only). It is sent as a `frame-ancestors` rule together with a strict content-security policy. Every other page still sends `X-Frame-Options: DENY`.
- Light on phones and tablets: pauses when the tab is hidden or the frame is scrolled out of view, holds still for visitors who ask for reduced motion, caps the pixel ratio and canvas size, draws 30 frames a second on touch devices, no libraries, no fonts, no images. Options: `?theme=light|paper|slate|midnight`, `?speed=0..15`, `?link=0`.
- Smoke test covers the embed (no cookie, no redirect, no X-Frame-Options, frame-ancestors list, no private fields, POST refused, closed with demo mode off). The stale check for the saved view in the smoke test now matches the 0.7.0+ behaviour.

### The demo link lands in the demo
- With demo mode on, a logged-out visitor who opens the board (`/` or `index.php`) is signed in as a demo visitor automatically, the same way **Try the demo** does, and is redirected to `index.php?view=tilty3d`. Before, the visitor was sent to the login page first.
- `?view=board`, `?view=tilty` and `?view=tilty3d` open that view, for signed-in visitors too. The view from the link is remembered in that browser. An unknown value is ignored.
- Only when `demo_mode` is true, and only for GET requests. With demo mode off, logged-out visitors still go to the login page. `/login.php` still shows the admin login, and demo visitors still get 403 on admin pages. The automatic sign-in shares the demo sign-in rate limit; when it is reached the visitor sees the login page.

## 0.7.0 — renamed to Tilty 3D
- The product, formerly CardBoard CRM, is now **Tilty 3D**. The header and browser tab read "Tilty 3D" (or "Tilty 3D Demo" on the public demo), and the default `name` in `config.example.php` and `src/config.php` is "Tilty 3D". Your own `config.php` keeps whatever name you set.
- The three views are unchanged: **Board | Tilty | Tilty 3D**. Only the product name changed.
- New home for the demo at <https://tilty3d.askzaz.com> and for the code at <https://github.com/zazsbrain/tilty-3d>. The old addresses forward to them.
- Docs, deploy example and cron example use the new names: `/srv/tilty-3d`, `tilty-3d.conf`, `/etc/cron.d/tilty-3d-demo`, `/var/log/tilty-3d-demo-reset.log`. If you already run an older install, nothing has to move; only the names in the README changed.
- Saved view settings keep working. The `localStorage` and `sessionStorage` keys for the view, Tweak drawer, selected card and 3D yaw now start with `tilty3d.`, and an old saved value is copied over the first time a browser opens the new version.
- **One-time sign-out:** the PHP session cookie is now named `tilty3d` (it was `cbcrm`), so everyone signs in again once after upgrading. The demo's "Try the demo" button signs back in with no password.
- New `VERSION` file (`0.7.0`).

## 0.6.0 — Board | Tilty | Tilty 3D view switcher and heat
- New **Board | Tilty | Tilty 3D** switcher in the header, remembered per browser (`localStorage` key `cardboard.view`). Board stays the default.
- **Tilty** (2D diagonal slope): stage ribbons angled at 45°, a dashed climb line, FAST TRACK ↗ and DRIFT ZONE ↘ areas, per-stage counts, Momentum Slope or Diagonal Staircase. Drag a card with mouse, pen or touch to change stage and heat in one save.
- **Tilty 3D** (tilted orbit): a custom perspective engine on a 2D `<canvas>` with depth-sorted HTML cards (no WebGL, no libraries). Stage rings spiral in toward the last stage's glowing core. Height is heat, with stems above and dashed stems below, and amber or red halos pulse for due and overdue follow-ups. Drag to spin and tilt, zoom, camera presets (Edge-On Heat, 3D Tilt, Top-Down Orbit, Reset), and auto-orbit. The default is Clean Light with Edge-On Heat (14° pitch, -6° roll, -24° yaw).
- The selected customer is unmistakable: in Tilty 3D the card grows 1.2x on top of its perspective size, jumps to the very front, gets a thick stage-colored border with a white ring and glow, a bold name and a "Selected" pill; on the canvas it gets a thicker, brighter stem and a bold double target ring on its orbit; the other cards fade a little. In Tilty the selected card gets a thick border, a 1.06x scale, a glow and sits in front.
- Both views read the active `config.php` pipeline (any number of stages, their labels and colors). They share the stage pills, the Due pill and the live records with the Board, and they update the Board without a reload.
- Shared **inspector**: a Stage dropdown, Advance / Step back (Pull Inward / Push Outward), Heat up / Cool down (Lift Heat / Sink), Auto heat, Flag urgent, Follow-up (reuses the follow-up sheet), an editable **Next Step notes** box that saves through `save.php`, and a link to the full record.
- **Tweak** drawer: background theme, date display, diagonal tilt, 3D pitch and roll, auto-orbit and speed, and Floating Cards or Compact Orbs. Saved per browser.
- Optional integer `heat` (0-100) on each record, with no migration. Records without it get an automatic heat from the stage (18 to 85), plus 15 when urgent and plus 12 or 8 when the follow-up is overdue or due today. New `heat` action in `save.php` (optionally with `status`, so stage and heat change in one save), plus `heat` in `update` and a Heat field on the lead page. Strict validation: `-5`, `105`, `50.5` and `"hot"` get HTTP 400. `null` or `""` means automatic again. Same CSRF check and demo limits as every save, and `heat` is on the demo allow-list.
- `tools/seed_demo.php` gives every demo record a heat, including a hot first-stage Fast Track lead and a cooled late-stage Drift Zone lead, in both presets.
- New files: `src/heat.php`, `public/assets/views.js`, `public/assets/views.css`, `tests/heat_unit_test.php`, `docs/screenshots/view-tilty-ipad.png`, `docs/screenshots/view-tilty3d-ipad.png`. The smoke test also covers the heat API (valid values, 400s, CSRF 403, stage + heat together, demo mode) and the switcher markup. Pages no longer request a favicon, so the browser console stays clean.

## 0.5.0 — follow-up dates and the Due focus filter
- Optional `followup_at` (`YYYY-MM-DD`) on each record. Old records and data files work unchanged; there is no migration.
- New `followup` action in `save.php` (and a date field on the lead page). Strict validation with `DateTime::createFromFormat`: `2026-02-30` and other impossible dates get HTTP 400; `""` or `null` clears. Same CSRF check and demo-mode limits as every other save.
- Card badges: red **Overdue · Dec 9**, amber **Due today**, grey **Follow-up · Dec 14**, or a quiet **+ Follow-up** button. Tapping one opens a bottom sheet with **Tomorrow**, **+3 days**, **Next Mon**, **Clear** and a native date field. The badge and the Due count update without a reload.
- **Due** pill in the top bar (count, red glow while something is overdue, `aria-pressed`): shows only overdue and due-today cards in every column, with filtered column counts. Remembered per browser; works with the column pills and drag and drop.
- Dates use the server's `timezone`, sent to the page as `window.CRM_TODAY`.
- `tools/seed_demo.php` (and so the nightly `reset_demo.php`) dates the demo follow-ups from today: overdue (-2 and -1 days), due today, upcoming (+2 and +5 days).
- New files: `src/followup.php`, `public/assets/followup.js`, `tests/followup_unit_test.php`, `tests/followup_presets_test.js`. The smoke test now also covers the follow-up API, board markup and the demo.

## 0.4.0 — column toggles and drag and drop
- Top pill bar is back (stage name, colored dot, count, plus All). Each pill shows or hides its column; visible columns expand to fill the width; the choice is remembered per browser (localStorage); at least one column always stays.
- Drag and drop cards between columns with Pointer Events (mouse, pen, touch with a short press-and-hold). Drop target is highlighted. Same CSRF-protected stage change as the dropdown, which still works.

## 0.3.0 — colored columns
- The board is now always one colored column per stage (the tab view is gone). iPad landscape shows every column side by side with compact cards; iPhone scrolls sideways with snap and sticky colored headers. Header text color is chosen automatically for contrast. Per-stage colors in config; `layout` option removed. Board scroll position is kept after a change.

## 0.2.0 — public demo mode
- `demo_mode` (off by default): "Try the demo" sign-in without a password, a banner, and limits for demo visitors (record count, text length, rate limits). Admin login unchanged. Twilio is forced off.
- `tools/reset_demo.php` restores the seeded demo data (for a nightly cron); it refuses to run unless demo mode is on.
- Read-only admin Status page (`admin.php`) that demo visitors cannot open.
- Uploads are rejected. Smoke test no longer uses pipefail (it caused random failures) and now covers demo off and demo on, including escaping of hostile input.
- Scrub check allows the public demo host.

## 0.1.0 — first public version
- Board with config-driven stages: tabs layout (`care-placement`) or columns layout (`rainbow-sales`, with Won/Lost).
- Urgent flag, next-step note on each card, lead page with contacts and timeline.
- Inbox for texts and voicemails from unknown numbers (attach, or create a new record).
- Optional Twilio webhooks with signature checks.
- Login, CSRF tokens, data outside the web root.
- Tools: password hash, demo seed, backup with SHA-256, scrub check. End-to-end smoke test.
