# Tilty 3D

**[▶ Try the live demo](https://tilty3d.askzaz.com)**. It opens straight into the demo with the **Tilty 3D** view showing. No password is needed. It holds made-up data that resets every night.

**[Printable quick-start cheat sheet (1-page PDF)](docs/tilty-3d-quick-start.pdf)**

[![Tilty 3D: a slowly turning 3D orbit of demo leads around a gold SOLD bullseye](docs/screenshots/tilty-3d-orbit-demo.gif)](https://tilty3d.askzaz.com)

*Tilty 3D: stages ring a glowing gold **SOLD** bullseye, the goal, and hotter leads float higher. [Open the moving preview](https://tilty3d.askzaz.com/embed.php).*

*(formerly CardBoard CRM; version 0.7.0 is the rename release.)*

A phone-first board CRM for small teams. Each person or family is a card. Tap a stage to move it, tap the red dot to flag it, and tap the note to write the next step. Texts and voicemails can drop straight onto the right card (Twilio, optional).

- **No database to install.** PHP 8.1+ and plain JSON files, written with file locks.
- **Made for iPhone and iPad.** Big touch targets, a sticky header, and a bottom-sheet note editor.
- **Show or hide columns.** The pill bar at the top (stage name, colored dot, count, plus **All**) turns each column on or off. Tap several pills; the columns that stay expand to fill the width. Your choice is remembered in that browser. The pills are buttons, so they work with touch, mouse and keyboard.
- **Move cards two ways.** Pick a stage in the dropdown on a card, or drag the card to another column (mouse, pen or touch: on a phone or iPad press and hold the card for a moment, then drag). The target column lights up. You cannot drop a card into a hidden column, but the dropdown still offers every stage.
- **Follow-up dates.** Give any card a follow-up date in two taps: **Tomorrow**, **+3 days**, **Next Mon**, **Clear**, or any date from the date picker. Cards show a red **Overdue · Dec 9** badge, an amber **Due today** badge, or a quiet **Follow-up · Dec 14** badge. The **Due** pill at the top (with a count) shows only the cards that are overdue or due today, in every column, until you tap it again. See [Follow-up dates](#follow-up-dates).
- **Log a touch.** Tap **✓ Touch** on a card (or **✓ Log a touch** in the Tilty inspector, or on the lead page) and pick **Called**, **Emailed**, **Met** or **Texted**, with an optional short note. It goes on the lead's timeline, clears the urgent flag and lifts the heat by 8, then offers the next follow-up date.
- **Today list.** Tap **☀ Today** in the top bar (the badge shows how many) to open a short, ordered list of who to contact today: overdue follow-ups first (oldest first), then follow-ups due today, then urgent leads, then hot leads going cold. Each row has **Call** and **✓ Log a touch**. See [Today list](#today-list).
- **Three ways to look: Board, Tilty, Tilty 3D.** Switch from the classic columns to **Tilty**, a diagonal slope where hot early leads stand out in Fast Track and cooling late deals sink into the Drift Zone, or **Tilty 3D**, a tilted orbit where stages ring a glowing core and heat is height. Drag, tap, change the stage and edit notes right there. Same records, same pills, no extra installs. See [Three views](#three-views-board-tilty-tilty-3d).
- **Library.** See the same records on wooden shelves: each stage is a shelf and each lead is a book. Open it with **▤ Library** or `?view=library`. See [Library view](#library-view).
- **Color-coded columns.** Every stage is its own column with its own color, so you see the whole pipeline at a glance. On an iPad in landscape all columns sit side by side. On an iPhone you swipe sideways, one column at a time, and each column's colored header stays at the top as you scroll.
- **Config-driven.** Name, colors, timezone, phone numbers and pipeline stages (labels and a color for each) are all set in one `config.php`. It ships with two presets:
  - `care-placement`: New → Contacted → Consult → Placed → Done, five columns (green, blue, purple, teal, grey).
  - `rainbow-sales`: seven rainbow columns (New Lead → Waiting → Mockup Needed → Mockup in Progress → Mockup Delivered → Proposal → Closed, with Won/Lost).
- **Secure by default.** Login is always on and CSRF tokens are checked on every change. Twilio webhooks verify `X-Twilio-Signature`. Data lives outside the web root.

**The board, for comparison: iPad, landscape. Every stage is its own color, all side by side. The pills at the top show or hide columns, and cards can be dragged between columns**

<img src="docs/screenshots/board-care-placement-ipad.png" alt="Care placement board on iPad: pill bar and five colored columns" width="640">

<img src="docs/screenshots/board-care-placement-hidden-ipad.png" alt="The same board with two columns hidden by their pills" width="640">

<img src="docs/screenshots/board-rainbow-sales-ipad.png" alt="Rainbow sales board on iPad: seven colored columns" width="640">

**iPhone: swipe sideways, colored headers stay in view**

<img src="docs/screenshots/board-care-placement-iphone.png" alt="Care placement board on iPhone" width="260"> <img src="docs/screenshots/board-rainbow-sales-iphone.png" alt="Rainbow sales board on iPhone" width="260">

## What you need
- A small Linux server or VPS with **nginx** (or Apache) and **PHP 8.1 or newer** with `php-fpm` and `php-mbstring`
- A domain or subdomain with HTTPS (for example from Let's Encrypt)
- Optional: a Twilio phone number for calls, texts and voicemail

## Install (one paste per step)
These steps are written to be pasted one at a time into a terminal, including an iPad SSH app. Every command is complete. Nothing needs editing before you paste, except the ones marked ✏️.

**0. Point your domain at the server** ✏️. At your DNS provider, add an `A` record for the name you want (for example `crm.example.com`) with the server's IP address. Then check it from anywhere; the answer must show your server's IP before step 7 will work:
```bash
curl -s "https://dns.google/resolve?name=crm.example.com&type=A"
```

**1. Install PHP, git and certbot** (Ubuntu/Debian). `--no-upgrade` adds only what is missing and leaves everything already installed alone. Installing a PHP extension restarts `php-fpm`, so other PHP sites on the server blink for a second.
```bash
sudo apt-get update && sudo apt-get install -y --no-upgrade php-fpm php-cli php-mbstring git nginx certbot python3-certbot-nginx && php -v | head -1 && ls /run/php/
```

**2. Download the app** to `/srv/tilty-3d`. Do not create `config.php` yourself: the setup page writes it for you.
```bash
sudo git clone https://github.com/zazsbrain/tilty-3d.git /srv/tilty-3d
```

**3. Let the web server write the settings, for now.** The setup page needs to create `config.php`, so the app folder is writable by the web server until setup is finished:
```bash
cd /srv/tilty-3d && sudo chown -R root:www-data . && sudo chmod -R u=rwX,g=rX,o= . && sudo chgrp www-data . && sudo chmod 2770 .
```

**4. Open your site and follow the setup page.** After the web server is running (step 7), open your site (for example `https://crm.example.com`). A fresh copy opens the **Tilty 3D setup page**, which asks for your business name, what you call your contacts (Leads, Clients, Families or your own word), your pipeline stages (start from a preset, then rename, add, remove or reorder; the last stage is the goal), an admin password (at least 10 characters, stored only as a secure hash) and whether to start with sample data or an empty board. Press **Finish** and you are signed in on your board. After that the setup page locks itself and sends visitors to the app.

**5. Lock down the files.** Do this right after finishing setup. The web server can then write only to `data/`, and `config.php` stays private. Safe to run again after every update:
```bash
cd /srv/tilty-3d && sudo chown -R root:www-data . && sudo chmod -R u=rwX,g=rX,o= . && sudo chmod -R g+rwX data && sudo chmod 2770 data && sudo chmod 640 config.php
```

**Manual alternative (no setup page).** Copy the example settings, make a password and edit the file yourself:
```bash
cd /srv/tilty-3d && sudo cp config.example.php config.php && php tools/hash_password.php
```
The second command asks for a password and prints one line that starts with `'admin_password_hash' =>`. Put that line into `config.php` with `sudo nano /srv/tilty-3d/config.php`, and set `name`, `record_word`, `timezone`, colors and `pipeline` (`care-placement` or `rainbow-sales`). Save with Ctrl-O, Enter, then Ctrl-X. Then run step 5. (Scripts can pipe the password in instead: `printf '%s\n' "$PASSWORD" | php tools/hash_password.php`.)

**6. Optional: try it with demo data** (made-up people and numbers). Skip this for a real install, or clear it later with step 9.
```bash
cd /srv/tilty-3d && sudo -u www-data php tools/seed_demo.php
```

**7a. Get the HTTPS certificate** ✏️ (change `crm.example.com`). This backs up `/etc/nginx`, adds a small temporary HTTP-only site so certbot can prove you own the name, then gets the certificate. It does not touch your other sites.
```bash
D=crm.example.com; sudo tar -czf /var/backups/nginx-backup-$(date +%Y%m%d_%H%M%S).tar.gz -C /etc nginx && printf 'server {\n    listen 80;\n    listen [::]:80;\n    server_name %s;\n    root /srv/tilty-3d/public;\n    location / { return 404; }\n}\n' "$D" | sudo tee /etc/nginx/sites-available/tilty-3d.conf >/dev/null && sudo ln -sf /etc/nginx/sites-available/tilty-3d.conf /etc/nginx/sites-enabled/ && sudo nginx -t && sudo systemctl reload nginx && sudo certbot certonly --nginx -d "$D"
```

**7b. Switch the site to the real config** ✏️ (same name). It fills in your domain and PHP version from `deploy/nginx.example.conf`, tests it, and puts the temporary file back if the test fails:
```bash
D=crm.example.com; V=$(php -r 'echo PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION;'); F=/etc/nginx/sites-available/tilty-3d.conf; sudo cp $F /var/backups/tilty-3d.conf.bak && sed -e "s/crm\.example\.com/$D/g" -e "s/php8\.3-fpm/php$V-fpm/" /srv/tilty-3d/deploy/nginx.example.conf | sudo tee $F >/dev/null && { sudo nginx -t && sudo systemctl reload nginx && echo "OK: https://$D"; } || { sudo cp /var/backups/tilty-3d.conf.bak $F; echo "nginx test failed, temporary config restored"; }
```
Certbot renews the certificate on its own. Apache users: serve `public/` as the document root and keep everything else outside it.

**8. Open your site** (for example `https://crm.example.com`; `curl -sI https://crm.example.com/setup.php | head -1` should say 200) and follow the setup page (step 4). If you used the manual alternative, log in as `admin`, or as whatever you set for `admin_user`. Then run step 5 to lock down the files.

**9. Start fresh after the demo.** This backs up first, then empties the data folder:
```bash
cd /srv/tilty-3d && sudo bash tools/backup.sh && sudo find data -type f ! -name .gitkeep -delete
```

On an iPhone or iPad, open the site in Safari and use **Share → Add to Home Screen** to get an app icon.

## Try it locally in one line
```bash
php -S 127.0.0.1:8000 -t public
```
Then open http://127.0.0.1:8000 and follow the setup page. Choose **Sample data** to explore with made-up contacts. To use the manual path instead, run `cp config.example.php config.php && php tools/seed_demo.php` first and set a password in `config.php`.

## Follow-up dates
Each record can carry one optional `followup_at` date (`YYYY-MM-DD`). Records without one work exactly as before, so there is nothing to migrate when you update.

- **Set it:** tap the badge on a card (it reads **+ Follow-up** when no date is set). The bottom sheet has one-tap **Tomorrow**, **+3 days**, **Next Mon** (the next upcoming Monday; on a Monday it means a week from today) and **Clear**, plus a native date field for any other day. The badge and the **Due** count update at once, with no page reload. The lead page has the same date field.
- **Read it:** red **Overdue · Dec 9** (the date is in the past), amber **Due today**, grey **Follow-up · Dec 14** (still to come). Tap or hover for "2 days overdue".
- **Focus it:** the **Due** pill at the top shows how many cards are overdue or due today and glows red when something is overdue. Turn it on and every column keeps its color but shows only those cards, with the column counts and "No follow-ups due" messages to match. It is a normal button (`aria-pressed`), works with touch, mouse and keyboard, combines with the column show/hide pills, and is remembered in that browser.
- **Which "today"?** The server's date in the `timezone` from `config.php`, so every device agrees on what is due.
- **Safe by design:** dates are checked on the server. Only a real calendar date is accepted (`2026-02-30` is refused with HTTP 400); an empty value or `null` clears it. Saves need the CSRF token like every other change, and demo visitors share the same save limits.

For an API call, send JSON to `save.php` with the `X-CSRF-Token` header: `{"action":"followup","id":"<record id>","followup_at":"2026-12-14"}`. Use `""` or `null` to clear. The demo seed (`tools/seed_demo.php`, also used by the nightly reset) dates its follow-ups from today: a few overdue, one due today and a few upcoming.

<img src="docs/screenshots/followups-board-ipad.png" alt="Care placement board on iPad with red Overdue, amber Due today and grey upcoming follow-up badges" width="640">

<img src="docs/screenshots/followups-due-filter-ipad.png" alt="The same board with the Due pill on: only overdue and due-today cards remain, columns keep their colors" width="640"> <img src="docs/screenshots/followups-sheet-iphone.png" alt="Follow-up bottom sheet on iPhone with Tomorrow, +3 days, Next Mon, Clear and a date field" width="260">

## Today list
The **☀ Today** button sits in the top bar of every view (Board, Tilty, Tilty 3D and Library) and shows a count. One tap opens a panel with who to contact today, in this order:

1. **Overdue follow-ups**, oldest follow-up date first. Chip: **Overdue · Dec 16**.
2. **Follow-ups due today**. Chip: **Due today**.
3. **Urgent** leads, the most recently active first. Chip: **Urgent**.
4. **Hot leads going cold**: heat 70 or more, and either no touch (or, if never touched, no activity) for 5 days or more, or the follow-up is drifting (no follow-up date, or the next one is more than 5 days away). Hottest first. Chip, for example: **Cooling · heat 84, no touch in 6 days**. A lead touched today is never listed as cooling.

Each lead appears once, under its highest-priority reason. Leads in the last stage of the pipeline (Done or Closed) are left out. After a touch, an urgent lead drops off the list, because a touch clears the urgent flag. An overdue or due-today lead stays until its follow-up date is moved or cleared; the touch sheet offers the next date.

Each row has a **Call** button (a phone link; hidden when the lead has no phone number) and a **✓ Log a touch** button, which opens the same Called / Emailed / Met / Texted sheet as the rest of the app. After a touch the list refreshes by itself, without reloading the page. Tap a name to open the lead. When nobody needs contacting, the panel says **Nothing due today**. Esc or the ✕ button closes it. Add `?today=1` to the board address to open the list straight away. "Today" means today's date in the CRM's own time zone, the same as follow-up dates. Demo visitors can use it like the rest of the demo. The list is read from `today.php` (login required, read-only).

## Three views: Board, Tilty, Tilty 3D
(The product is called Tilty 3D, and one of its three views shares the name: the product name is in the header, the view names are in the switcher.)

The switcher at the top left of the board (**Board | Tilty | Tilty 3D**) shows the same records three ways. Your choice is remembered in that browser (`localStorage`, key `tilty3d.view`), and **Board** stays the default, so nothing changes for anyone until they switch. All three views share the stage pills, the **Due** pill and the same live records, and every change saves through `save.php` with the CSRF token, like any other edit. Switch back to Board and the change is already there. Both Tilty views read the stages, labels and colors from your `config.php` pipeline, so they work with 5 stages, 7 stages or your own preset.

- **Board:** the classic colored columns.
- **Tilty:** a diagonal slope. Left to right is the stage, bottom to top is **heat** (0-100). Healthy records climb the dashed 45° line. Hot early records sit up in **FAST TRACK ↗** (call them now). Late-stage records that have gone cold sink into **DRIFT ZONE ↘** (rescue them before they slip away). Drag a card anywhere on the slope to change its stage and heat in one save, or switch between **Momentum Slope** and **Diagonal Staircase**.
- **Tilty 3D:** a tilted orbit. Each stage is a colored ring that spirals in toward a glowing gold bullseye in the middle, the goal, labeled **SOLD** by default (change the word with `orbit_core_label` in `config.php`; the stage names stay the same). Height is heat: hot cards float above the rings on stems, cold cards sink below on dashed stems, and due or overdue follow-ups pulse amber or red. Drag to spin and tilt, pinch or use +/− to zoom, or pick a camera: **Edge-On Heat** (the default, on a white **Clean Light** background), **3D Tilt**, **Top-Down Orbit** or **Reset**. It is drawn on a plain `<canvas>` with HTML cards: no WebGL and no libraries.
- **Selecting:** the card you tap is easy to spot. In Tilty 3D it grows, jumps to the front with a thick colored border, glow and a "Selected" pill, gets a bold stem and a double target ring on its orbit, and the other cards fade slightly. In Tilty it gets a thick border and a glow.
- **Inspector:** tap a card in either Tilty view to open it below the view. It has a **Stage** dropdown, **Advance ↗ / Step back ↙** (in 3D: **Pull Inward → / Push Outward ←**), **Heat up / Cool down** (**Lift Heat / Sink**), **Auto heat**, **Flag urgent**, **Follow-up…** (the same follow-up sheet as the board), a **Next Step notes** box with **Save note**, and a link to the full record page.
- **Tweak:** the ⚙ Tweak button (Tilty views only) changes the background theme, how dates show, the diagonal tilt, the 3D pitch and roll, auto-orbit, and Floating Cards or Compact Orbs. These settings are saved in that browser only.

**Heat** is an optional whole number from 0 to 100 on each record. Records without one need no migration: the CRM works out a heat from the stage (18 for the first stage up to 85 for the last), plus 15 when the record is urgent, plus 12 when its follow-up is overdue or 8 when it is due today. Nothing is written to your data until someone sets a heat. For an API call, send JSON to `save.php` with the `X-CSRF-Token` header: `{"action":"heat","id":"<record id>","heat":72}`, optionally with `"status":"<stage id>"` to move the stage in the same save. Use `null` or `""` to go back to automatic heat. Anything that is not a whole number from 0 to 100 (`-5`, `105`, `50.5`, `"hot"`) is refused with HTTP 400. The lead page has a Heat field too, and demo visitors share the same save limits.

<img src="docs/screenshots/view-tilty-ipad.png" alt="Tilty view on iPad: colored stage ribbons on a 45 degree slope, Fast Track and Drift Zone, and the inspector with a Stage dropdown and notes" width="640">

<img src="docs/screenshots/view-tilty3d-ipad.png" alt="Tilty 3D view on iPad: tilted colored stage rings around a glowing core, hot cards floating above on stems, Clean Light background" width="640">

### Library view
**Library** is the fourth view in Tilty 3D (**Board | Tilty | Tilty 3D | Library**). Each stage is a wooden shelf and each lead is an upright book. Taller books are hotter leads, thicker books have more activity, and overdue, due-today or urgent books pull forward with a ribbon. Tap a spine to open that lead, where you can move it to another shelf, set a follow-up and edit the next step; tap the spine in the open book to close it. The stage pills and **Due** pill work here too. Tilty 3D remains the default view.

<img src="docs/screenshots/view-library-ipad.png" alt="Tilty 3D Library view on iPad: sample leads shown as upright books on five stage shelves" width="640">

## Calls, texts and voicemail (optional)
See [docs/twilio.md](docs/twilio.md). In short: set `public_base_url`, `twilio_auth_token`, `twilio_number` and (optionally) `forward_to_number` in `config.php`. Then point your Twilio number's webhooks at:

| Twilio setting | URL |
|---|---|
| A call comes in | `https://crm.example.com/webhooks/twilio_voice.php` |
| A message comes in | `https://crm.example.com/webhooks/twilio_sms.php` |

Here is what happens:
- A text or voicemail from a number already on a card goes onto that card's timeline and flags it urgent.
- Anything from an unknown number waits in the **Inbox**. From there you can attach it to a card or turn it into a new one.
- While the token is empty, the webhooks are switched off.

Outgoing Call/Text buttons use your phone's own dialer and Messages app (`tel:` and `sms:` links), so no texting registration is needed for those.

## Your own pipeline
Add a preset to the `presets` list in `config.php` and set `pipeline` to its name:
```php
'my-pipeline' => [
    'stages' => [
        ['id' => 'new',    'label' => 'New',    'emoji' => '🟢', 'color' => '#3fa66b'],
        ['id' => 'booked', 'label' => 'Booked', 'emoji' => '📅', 'color' => '#3272bd'],
        ['id' => 'closed', 'label' => 'Closed', 'color' => '#334155', 'outcomes' => ['Won', 'Lost']],
    ],
],
```
Each stage becomes a column in the color you give it (any `#rrggbb`; the header text switches between white and dark by itself so it stays readable). Use a different color for every stage. The first stage is where new records start. If you rename or remove a stage, cards still sitting in it show up in the first stage until you move them.

## Backups
```bash
cd /srv/tilty-3d && sudo bash tools/backup.sh
```
This writes `backups/crm_data_<timestamp>.tar.gz`, plus a `.sha256` for the archive and one for each data file. To check a backup later:
```bash
cd /srv/tilty-3d/backups && sha256sum -c crm_data_*.tar.gz.sha256
```

## Public demo mode (optional)
Want a "try it" site like the [live demo](https://tilty3d.askzaz.com)? Demo mode adds a **Try the demo** button to the login page. It signs a visitor in with no password, shows a banner saying the data is fake and resets nightly, and lets them use the board normally (move cards, add notes, create records). It is **off by default** (`'demo_mode' => false` in `config.example.php`).

**Use it only on a separate, throwaway install.** The nightly reset replaces *all* data, so `tools/reset_demo.php` refuses to run unless `demo_mode` is on.

What demo visitors can and cannot do:
- They can: move cards, flag urgent, edit next-step notes, add timeline notes and contacts, create records, attach inbox items.
- They cannot: open the admin Status page, or run any other action (those answer 403). There are no settings or password screens in the app, and those live in `config.php`, which is never served.
- Twilio is forced off while demo mode is on, even if a token is configured.
- Limits (all in `config.php`): 40 records in total, 500 characters per note, 40 timeline entries and 8 contacts per record, 60 saves per 10 minutes for each demo session (and three times that for each visitor address), 30 demo sign-ins per hour for each visitor address, and a demo sign-in lasts 12 hours. The visitor address is stored only as a hash.
- All text is escaped when shown. The only uploads the app accepts are photo and file attachments on a lead, and those are checked strictly (see [Photos & Files](#photos--files)).
- The admin login keeps working as before, next to the demo button.

**Turn it on** ✏️ (edit `config.php`, set `'demo_mode' => true`, and keep `'pipeline'` on the preset you want shown). Then load the demo data:
```bash
sudo nano /srv/tilty-3d/config.php
```
```bash
cd /srv/tilty-3d && sudo -u www-data php tools/reset_demo.php
```

**Reset every night at 3:00 AM (server time).** This adds one small file in `/etc/cron.d/` that runs the reset as the web user, and a log file. It touches no other cron job:
```bash
sudo touch /var/log/tilty-3d-demo-reset.log && sudo chown www-data:www-data /var/log/tilty-3d-demo-reset.log && printf '0 3 * * * www-data %s /srv/tilty-3d/tools/reset_demo.php >> /var/log/tilty-3d-demo-reset.log 2>&1\n' "$(command -v php)" | sudo tee /etc/cron.d/tilty-3d-demo >/dev/null && sudo chmod 644 /etc/cron.d/tilty-3d-demo && cat /etc/cron.d/tilty-3d-demo
```
Server time is usually UTC. To use your own time zone, add a line `CRON_TZ=America/Los_Angeles` (any zone name) at the top of `/etc/cron.d/tilty-3d-demo`. Check the last reset with `tail -3 /var/log/tilty-3d-demo-reset.log`. To turn the demo off, set `'demo_mode' => false` and delete `/etc/cron.d/tilty-3d-demo`.

## Embed the demo on another page (optional)
With demo mode on, `embed.php` is a small picture of Tilty 3D that turns by itself, with no login, cookie or buttons, for an `<iframe>` on your own site or home page. It shows the same fake records as the demo and never any notes, phones or emails. With demo mode off it answers 403, so real data is never public.

1. ✏️ In `config.php`, list the sites allowed to show it (space-separated origins; a leading `*.` allows every sub-domain): `'embed_frame_ancestors' => 'https://example.com https://*.example.com',`
2. Put this on your page (replace the address with yours):

```html
<iframe src="https://tilty3d.askzaz.com/embed.php" title="Tilty 3D demo" loading="lazy" style="width:100%;height:420px;border:0;border-radius:14px"></iframe>
```

Options after the address: `?theme=light|paper|slate|midnight`, `?speed=0..15` (degrees per second, 0 = still), `?link=0` (hide the "Open the live demo" button). It pauses when scrolled out of view or when the tab is hidden, stays still for visitors who prefer reduced motion, and draws at 30 frames a second on phones and tablets. No other page can be framed (`X-Frame-Options: DENY` stays).

## Photos & Files
Each lead page has a **Photos & Files** section. The administrator can attach JPG, PNG and WebP photos, and PDF and TXT files, with an optional short caption. On a phone or iPad the picker can take a photo or choose one from the photo library.

- Photos show as thumbnails. Tap one to open a full-size preview with a **Download** button; tap the picture to zoom. PDFs and text files show as document cards and open in the same preview.
- Board cards show a small 📎 count when a lead has attachments, and the open book in the **Library** view shows clickable attachment pills.
- Adding or removing an attachment is written on the lead's timeline.

**Safety.** Only a signed-in user can see a file, and every upload or delete needs the CSRF token. Files are kept in `data_dir/attachments/<record>/`, outside `public/`, under random names, so they are never served directly. A file is accepted only when its extension is allowed **and** its real content matches (checked with `finfo` and, for images, `getimagesize`). SVG, HTML, PHP, programs and archives are refused, whatever they are named. The limits are `max_attachment_bytes` (default 5 MB per file) and `max_attachments_per_lead` (default 10) in `config.php`. PHP's `upload_max_filesize` and `post_max_size`, and nginx `client_max_body_size`, must be at least as large as the per-file limit. Served files carry `X-Content-Type-Options: nosniff` and a strict Content-Security-Policy.

**Demo.** On a public demo site the sample data includes a few made-up floor plans, mockups and PDF summaries. Demo visitors can view them, but uploading and deleting are refused (HTTP 403), and the nightly reset restores the samples.

## Project layout
```
public/          the only folder the web server serves (pages, assets, webhooks/, embed.php = the login-free, self-moving embed for an <iframe>, demo mode only)
src/             shared PHP: config, storage, login + CSRF, demo mode, follow-up dates, heat, touches, Today list, photo and file attachments, Twilio checks, views
tools/           hash_password.php, seed_demo.php, reset_demo.php, backup.sh, scrub_check.sh
tests/           smoke_test.sh (end-to-end test against PHP's built-in server), followup_unit_test.php, heat_unit_test.php, touch_unit_test.php, today_unit_test.php, setup_unit_test.php, attachments_unit_test.php, followup_presets_test.js
deploy/          nginx example
docs/            Twilio guide, screenshots
data/            your records (git-ignored; only .gitkeep is committed)
config.example.php   copy to config.php (git-ignored)
```

## Tests
```bash
bash tests/smoke_test.sh care-placement && bash tests/smoke_test.sh rainbow-sales
```
Each run lints every PHP file and starts a throwaway server with synthetic data. It then tests login, the board, the lead page, notes, stage changes, CSRF rejection and signed or unsigned Twilio webhooks. It also runs the app twice more: with demo mode off (nothing demo-related is reachable) and with demo mode on (demo sign-in, banner, limits, admin-only pages closed, escaping of hostile text, Twilio off, nightly reset). It also runs the follow-up unit tests (date validation, overdue / today / upcoming, records without a date, the demo seed's relative dates) and, when Node is installed, `tests/followup_presets_test.js` (Tomorrow, +3 days, Next Mon, badge wording). It prints the path of a timestamped TXT report and PASS or FAIL.

You can run the follow-up tests on their own: `php tests/followup_unit_test.php` and `node tests/followup_presets_test.js`.

The heat tests (0-100 validation, automatic heat, records without a heat, any number of stages) run the same way: `php tests/heat_unit_test.php`. The smoke test also checks the heat API (valid values, HTTP 400 for bad ones, CSRF 403, stage and heat in one save, demo mode) and the Board | Tilty | Tilty 3D switcher markup.

## Before you publish a fork
```bash
bash tools/scrub_check.sh
```
This flags Twilio IDs, keys, password hashes, real-looking phone numbers (anything except fictional 555-01xx), emails outside example.com, IP addresses, non-example domains and home paths. To check your own private words (names, domains, server paths) too, list them one per line in a file **outside** the repo and run:
```bash
SCRUB_TERMS_FILE=~/my_private_terms.txt bash tools/scrub_check.sh
```

## Security notes
See [SECURITY.md](SECURITY.md). Always run it over HTTPS. Keep `config.php` and `data/` out of git (the included `.gitignore` already does this). Back up `data/` regularly.

## License
MIT. See [LICENSE](LICENSE). Twilio is a third-party service with its own terms and is not part of this project.
