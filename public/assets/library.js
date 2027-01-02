/* Tilty 3D: the Library view (Board | Tilty | Tilty 3D | Library).
   Each pipeline stage is a shelf, each lead is a book standing on its stage's shelf.
   Book thickness = activity on the timeline, book height = heat, pulled out with a ribbon = overdue, due today or urgent.
   Tap a spine and the book opens into a two-page dossier with the same actions as the rest of the CRM.
   Reads the same records (#crmData), the same stage pills and Due pill, and saves through the same CSRF-protected save.php.
   Loaded after views.js. */
(function () {
  'use strict';
  var dataEl = document.getElementById('crmData');
  var wrap = document.getElementById('bsWrap');
  var caseEl = document.getElementById('bsCase');
  var openEl = document.getElementById('bsOpen');
  var shade = document.getElementById('bsShade');
  if (!dataEl || !wrap || !caseEl || !openEl || !window.CBFollowup) return;

  var FU = window.CBFollowup;
  var root = document.documentElement;
  var token = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
  var HIDE_KEY = 'cbcrmHiddenColumns', DUE_KEY = 'cbcrmDueOnly';
  var D = null, STAGES = [], SIDX = {}, leads = [], TODAY = '';
  var NOTE_LABEL = 'Next Step', WORD = 'lead';
  var openId = null, touchKind = '', touchLogged = false, editing = false, lastAction = 0;
  var reduceMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  function readData(d) {
    D = d;
    STAGES = Array.isArray(D.stages) ? D.stages : [];
    SIDX = {};
    STAGES.forEach(function (s, i) { SIDX[s.id] = i; });
    TODAY = window.CRM_TODAY || D.today || FU.localToday();
    NOTE_LABEL = D.noteLabel || 'Next Step';
    WORD = String(D.recordWord || 'lead').toLowerCase();
    leads = (Array.isArray(D.leads) ? D.leads : []).map(function (l) {
      l.si = SIDX[l.stage] != null ? SIDX[l.stage] : 0;
      l.heat = +l.heat || 0; l.note = l.note || ''; l.followup = l.followup || '';
      l.timeline = Array.isArray(l.timeline) ? l.timeline : [];
      l.activity = +l.activity || l.timeline.length;
      return l;
    });
  }
  try { readData(JSON.parse(dataEl.textContent || '{}')); } catch (e) { return; }
  if (!STAGES.length) return;

  function $(id) { return document.getElementById(id); }
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function byId(id) { for (var i = 0; i < leads.length; i++) if (leads[i].id === id) return leads[i]; return null; }
  function lsGet(k, d) { try { var v = localStorage.getItem(k); return v === null ? d : JSON.parse(v); } catch (e) { return d; } }
  function isLibrary() { return root.dataset.view === 'library'; }
  function fuState(l) { return FU.state(l.followup || '', TODAY); }
  function isDue(l) { var s = fuState(l); return s === 'overdue' || s === 'today'; }
  function heatColor(h) { return 'hsl(' + Math.round(212 - h * 1.95) + ',85%,46%)'; }
  function dueOnly() { try { return localStorage.getItem(DUE_KEY) === '1'; } catch (e) { return false; } }
  function hiddenMap() {
    var list = lsGet(HIDE_KEY, []), m = {}, n = 0;
    if (!Array.isArray(list)) list = [];
    STAGES.forEach(function (s) { if (list.indexOf(s.id) >= 0) { m[s.id] = true; n++; } });
    return n >= STAGES.length ? {} : m;
  }

  /* ---------- saving (same save.php, same CSRF token) ---------- */
  function toast(msg) {
    var t = $('toast'); if (!t) return;
    t.textContent = msg; t.style.display = 'block';
    clearTimeout(toast.t); toast.t = setTimeout(function () { t.style.display = 'none'; t.textContent = 'Saved \u2713'; }, 1600);
  }
  function post(body) {
    lastAction = Date.now();
    return fetch('save.php', {
      method: 'POST', credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-Token': token },
      body: JSON.stringify(body)
    }).then(function (r) { return r.json().catch(function () { return { ok: false, error: 'Save failed (' + r.status + ')' }; }); })
      .catch(function () { return { ok: false, error: 'No connection. Nothing was saved.' }; });
  }
  /** Re-read the records from the server (same page, same JSON) so timelines and other views' edits show up. */
  function reloadData() {
    return fetch('index.php?view=library', { credentials: 'same-origin', cache: 'no-store' })
      .then(function (r) { return r.text(); })
      .then(function (html) {
        var doc = new DOMParser().parseFromString(html, 'text/html');
        var el = doc.getElementById('crmData');
        if (!el) return;
        readData(JSON.parse(el.textContent || '{}'));
        syncAllBoardCards();
      }).catch(function () {});
  }

  /* ---------- keep the Board markup and the other views in step ---------- */
  function syncBoardCard(l) {
    var card = document.getElementById('lead-' + l.id);
    if (!card) return;
    var st = STAGES[l.si];
    if (card.dataset.stage !== st.id) {
      var col = document.querySelector('.column[data-stage="' + st.id + '"]');
      var h2 = col && col.querySelector('h2');
      if (h2) h2.insertAdjacentElement('afterend', card);
      card.dataset.stage = st.id;
      card.style.setProperty('--stage', st.color);
      card.style.setProperty('--on', st.on || '#fff');
      var sel = card.querySelector('.stagePill'); if (sel) sel.value = st.id;
      var oc = card.querySelector('.outcome'); if (oc && !l.outcome) oc.remove();
    }
    card.classList.toggle('urgent', !!l.urgent);
    var dot = card.querySelector('.urgentDot'); if (dot) dot.textContent = l.urgent ? '\ud83d\udd34' : '\u26aa';
    if ((card.dataset.note || '') !== l.note) {
      card.dataset.note = l.note;
      var t = card.querySelector('.noteText'); if (t) t.textContent = l.note || 'Tap to add the next step.';
    }
    if ((card.dataset.followup || '') !== (l.followup || '')) {
      card.dataset.followup = l.followup || '';
      var b = card.querySelector('.fuBadge'), d = FU.describe(l.followup || '', TODAY);
      if (b) {
        b.className = 'fuBadge fu-' + (d.state || 'none');
        b.textContent = d.text; b.title = d.title;
        b.setAttribute('aria-label', 'Follow-up: ' + (d.state ? d.text + ' (' + d.title + ')' : 'none set') + '. Tap to change.');
      }
    }
    document.querySelectorAll('.column').forEach(function (c) {
      var has = !!c.querySelector('.card'), e = c.querySelector('.colEmptyAll');
      if (has && e) e.remove();
      else if (!has && !e) {
        var p = document.createElement('p'); p.className = 'colEmpty colEmptyAll'; p.textContent = 'Nothing here';
        c.insertBefore(p, c.querySelector('.colEmptyDue'));
      }
    });
  }
  function syncAllBoardCards() { leads.forEach(syncBoardCard); document.dispatchEvent(new CustomEvent('cb:refresh')); }
  /** Tell the Tilty views what changed (they listen for cb:changed). */
  function announce(l, detail) {
    detail = Object.assign({ id: l.id, bs: true, status: l.stage, urgent: !!l.urgent, heat: l.heat, heat_set: !!l.heatSet }, detail || {});
    document.dispatchEvent(new CustomEvent('cb:refresh'));
    document.dispatchEvent(new CustomEvent('cb:changed', { detail: detail }));
  }

  /* ---------- shelves ---------- */
  function sortShelf(list) {
    var rank = function (l) { var s = fuState(l); return s === 'overdue' ? 0 : s === 'today' ? 1 : l.urgent ? 2 : 3; };
    return list.slice().sort(function (a, b) {
      var r = rank(a) - rank(b); if (r) return r;
      if (b.heat !== a.heat) return b.heat - a.heat;
      return String(a.name).localeCompare(String(b.name));
    });
  }
  /** Spine text: the full name when it fits, otherwise drop a leading "The" and a trailing "Family"/"Household". */
  function spineTitle(l, short) {
    var n = String(l.name || 'Unnamed').trim();
    if (!short) return n;
    var m = n.replace(/^The\s+/i, '').replace(/\s+(Family|Household)$/i, '').trim();
    return m || n;
  }
  /* ---------- book sizes: one model shared by the spine and the open book ---------- */
  function hashOf(str) {
    var h = 0x811c9dc5; str = String(str);
    for (var i = 0; i < str.length; i++) { h ^= str.charCodeAt(i); h = Math.imul(h, 16777619); }
    return h >>> 0;
  }
  function sizeMode(narrow) {
    if (narrow) return 'phone';
    if (window.innerWidth >= 1000 && window.innerHeight <= 900) return 'ipad';
    if (window.innerHeight <= 900) return 'short';
    return 'tall';
  }
  var SIZE = {
    ipad:  { hMin: 100, hMax: 142, wMin: 36, wMax: 66 },
    tall:  { hMin: 130, hMax: 210, wMin: 38, wMax: 68 },
    short: { hMin: 80,  hMax: 112, wMin: 36, wMax: 60 },
    phone: { hMin: 104, hMax: 164, wMin: 36, wMax: 60 }
  };
  /** Activity depth: timeline entries plus a little for a written next step. */
  function depthOf(l) {
    var n = (l.note || '').trim().length;
    return (l.activity || 0) + (n ? 0.6 : 0) + Math.min(n, 120) / 120 * 0.8;
  }
  /** Spine size in px. Height follows heat plus a small fixed per-lead variation; thickness follows activity. */
  function bookSize(l, narrow) {
    var mode = sizeMode(narrow), r = SIZE[mode], hv = hashOf(l.id), wv = hashOf(l.id + '#w');
    var heat = Math.max(0, Math.min(100, l.heat)) / 100;
    var hJ = ((hv % 1000) / 999 - 0.5) * (mode === 'short' ? 8 : 16);
    var h = r.hMin + (r.hMax - r.hMin) * (0.12 + 0.76 * heat) + hJ;
    h = Math.round(Math.max(r.hMin - 4, Math.min(r.hMax + 4, h)));
    var d = Math.min(depthOf(l), 3.2) / 3.2;
    var wJ = ((wv % 1000) / 999 - 0.5) * 5;
    var w = r.wMin + (r.wMax - r.wMin) * d + wJ;
    w = Math.round(Math.max(r.wMin, Math.min(r.wMax, w)));
    return { h: h, w: w, mode: mode, variant: hv % 3 };
  }
  function ribbonOf(l) {
    var s = fuState(l), pulled = isDue(l) || l.urgent;
    if (!pulled) return '';
    return s === 'today' && !l.urgent ? 'r-amber' : s === 'today' ? 'r-amber' : 'r-red';
  }
  function bookHtml(l, narrow) {
    var st = STAGES[l.si], s = fuState(l);
    var pulled = isDue(l) || l.urgent;
    var flag = s === 'overdue' ? 'Overdue' : s === 'today' ? 'Due today' : l.urgent ? 'Urgent' : '';
    var flagCls = s === 'overdue' ? 'f-over' : s === 'today' ? 'f-today' : 'f-urgent';
    var ribbon = ribbonOf(l);
    var short = !narrow && window.innerHeight <= 900 && window.innerWidth < 1000;
    var z = bookSize(l, narrow);
    var label = (l.name || 'Unnamed') + ', ' + st.label + ', heat ' + l.heat + (flag ? ', ' + flag.toLowerCase() : '');
    return '<button type="button" class="bsBook v' + z.variant + (pulled ? ' pulled' : '') + (l.id === openId ? ' selected' : '') + '" data-id="' + esc(l.id) + '"' +
      ' style="--c:' + esc(st.color) + ';--h:' + z.h + 'px;--w:' + z.w + 'px" aria-label="' + esc(label) + '" title="' + esc(label) + '">' +
      (flag ? '<span class="bsFlag ' + flagCls + '">' + flag + '</span>' : '') +
      (pulled ? '<span class="bsRibbon ' + ribbon + '" aria-hidden="true"></span>' : '') +
      '<span class="bsBand" aria-hidden="true"></span><span class="bsRule" aria-hidden="true"></span>' +
      '<span class="bsSpineTitle">' + esc(spineTitle(l, narrow || short)) + '</span>' +
      '<span class="bsBand2" aria-hidden="true"></span>' +
      '<span class="bsHeat" aria-hidden="true"><i style="background:' + heatColor(l.heat) + '"></i>' + (z.w >= 42 ? '<b>' + l.heat + '</b>' : '') + '</span>' +
      '</button>';
  }
  function render() {
    if (!isLibrary()) return;
    var narrow = window.innerWidth < 700;
    var hidden = hiddenMap(), due = dueOnly();
    var html = '', shownBooks = 0, shownShelves = 0;
    STAGES.forEach(function (st, si) {
      if (hidden[st.id]) return;
      var list = leads.filter(function (l) { return l.si === si && (!due || isDue(l)); });
      list = sortShelf(list);
      shownShelves++; shownBooks += list.length;
      var pulled = list.filter(function (l) { return isDue(l) || l.urgent; }).length;
      html += '<section class="bsShelf" data-stage="' + esc(st.id) + '" style="--c:' + esc(st.color) + ';--on:' + esc(st.on || '#fff') + '" aria-label="' + esc(st.label) + ' shelf">' +
        '<div class="bsBack">' +
          '<div class="bsPlate"><span class="bsPlateDot" aria-hidden="true"></span><span class="bsPlateName">' + esc((st.emoji ? st.emoji + ' ' : '') + st.label) + '</span>' +
            '<span class="bsPlateN">' + list.length + '</span>' + (pulled ? '<span class="bsPlateDue" title="Overdue, due today or urgent">' + pulled + ' need attention</span>' : '') + '</div>' +
          '<div class="bsRow">' +
            (list.length ? list.map(function (l) { return bookHtml(l, narrow); }).join('') : '<p class="bsEmpty">' + (due ? 'No follow-ups due on this shelf' : 'Empty shelf') + '</p>') +
          '</div>' +
        '</div>' +
        '<div class="bsLedge" aria-hidden="true"><span class="bsGrain"></span><span class="bsLedgeLabel">' + esc(st.label) + '</span></div>' +
      '</section>';
    });
    if (!shownShelves) html = '<p class="bsEmpty">No shelves to show.</p>';
    caseEl.innerHTML = html;
    caseEl.style.setProperty('--shelves', String(Math.max(1, shownShelves)));
    caseEl.dataset.shelves = String(shownShelves);
    var c = $('bsCount'); if (c) c.textContent = shownBooks + ' ' + (shownBooks === 1 ? WORD : WORD + 's') + (due ? ' due' : '');
    fitTitles();
  }
  /** Shrink a spine title until it fits the spine, never below a readable size; longer names end in an ellipsis. */
  function fitTitles() {
    caseEl.querySelectorAll('.bsBook').forEach(function (b) {
      var t = b.querySelector('.bsSpineTitle');
      var fs = Math.min(b.offsetWidth < 46 ? 12.5 : 13.5, Math.max(9.5, b.offsetWidth - 24));
      t.style.fontSize = fs + 'px';
      var guard = 0;
      while (t.scrollHeight > t.clientHeight + 1 && fs > 10 && guard++ < 12) { fs -= 0.5; t.style.fontSize = fs + 'px'; }
    });
  }

  caseEl.addEventListener('click', function (e) {
    var b = e.target.closest('.bsBook');
    if (b) openBook(b.dataset.id, b);
  });

  /* ---------- the open book ---------- */
  function timelineHtml(l) {
    if (!l.timeline.length) return '<p class="bsNone">No activity yet.</p>';
    var icon = { Text: '\ud83d\udcac', Voicemail: '\ud83d\udcde', Stage: '\u27a1\ufe0f', Touch: '\u2713', Attachment: '\ud83d\udcce', Note: '\ud83d\udcdd' };
    return '<ol class="bsTimeline">' + l.timeline.map(function (e) {
      return '<li class="bsEv t-' + esc(String(e.type).toLowerCase()) + '"><span class="bsEvTop"><b>' + (icon[e.type] || '\ud83d\udcdd') + ' ' + esc(e.type) + '</b><span>' + esc(e.when) + '</span></span>' +
        '<span class="bsEvBody">' + esc(e.body).replace(/\n/g, '<br>') + '</span></li>';
    }).join('') + '</ol>';
  }
  function bookPages(l) {
    var st = STAGES[l.si], d = FU.describe(l.followup || '', TODAY), p = FU.presets(TODAY);
    var opts = STAGES.map(function (s, i) { return '<option value="' + esc(s.id) + '"' + (i === l.si ? ' selected' : '') + '>' + esc((s.emoji ? s.emoji + ' ' : '') + s.label) + '</option>'; }).join('');
    var fuCls = d.state || 'none';
    var narrow = window.innerWidth < 700, z = bookSize(l, narrow), r = SIZE[z.mode];
    var hT = Math.max(0, Math.min(1, (z.h - r.hMin) / (r.hMax - r.hMin)));
    var wT = Math.max(0, Math.min(1, (z.w - r.wMin) / (r.wMax - r.wMin)));
    var edge = Math.round(5 + 15 * wT);            // stacked page edges: thicker for thicker spines
    var board = Math.round(9 + 5 * wT);            // hardcover board showing around the pages
    var ribbon = ribbonOf(l);
    return '<div class="bsVolume v' + z.variant + (narrow ? ' phone' : '') + '" style="--c:' + esc(st.color) + ';--edge:' + edge + 'px;--board:' + board + 'px;--hT:' + hT.toFixed(3) + ';--spine-w:' + Math.max(46, Math.min(64, z.w + 4)) + 'px" data-spine-h="' + z.h + '" data-spine-w="' + z.w + '">' +
      (ribbon ? '<span class="bsMark ' + ribbon + '" aria-hidden="true"></span>' : '') +
      '<div class="bsSpread" style="--c:' + esc(st.color) + '">' +
      '<div class="bsLeaf bsLeft"><div class="bsInner">' +
        '<div class="bsKickRow"><span class="bsKicker2"><i></i>' + esc(WORD) + ' \u00b7 ' + esc(st.label) + ' shelf</span>' +
          '<button type="button" class="bsPutBack" data-bs="close" title="Put back on shelf">Put back on shelf \u2715</button></div>' +
        '<h2 id="bsOpenTitle">' + esc(l.name || 'Unnamed') + '</h2>' +
        (l.company ? '<div class="bsCo">' + esc(l.company) + '</div>' : '') +
        '<div class="bsChips">' +
          '<span class="bsChip"><i></i>' + esc(st.label) + '</span>' +
          '<span class="bsChip bsHeatChip"><i style="background:' + heatColor(l.heat) + '"></i>Heat ' + l.heat + '</span>' +
          (d.state ? '<span class="bsChip bsFu-' + fuCls + '">' + esc(d.text) + '</span>' : '') +
          (l.urgent ? '<span class="bsChip bsUrgentChip">Urgent</span>' : '') +
          (l.outcome ? '<span class="bsChip">' + esc(l.outcome) + '</span>' : '') +
        '</div>' +
        '<div class="bsContact">' +
          (l.tel ? '<a class="bsBtn bsCall" href="tel:' + esc(l.tel) + '">\u260e Call</a>' : '') +
          (l.tel ? '<a class="bsBtn" href="sms:' + esc(l.tel) + '">\ud83d\udcac Text</a>' : '') +
          (l.email ? '<a class="bsBtn" href="mailto:' + esc(l.email) + '">\u2709 ' + esc(l.email) + '</a>' : '') +
          '<button type="button" class="bsBtn bsUrgentBtn" data-bs="urgent" aria-pressed="' + (!!l.urgent) + '"><i class="bsDot' + (l.urgent ? ' on' : '') + '"></i>' + (l.urgent ? 'Urgent' : 'Mark urgent') + '</button>' +
        '</div>' +
        '<div class="bsBlock"><label class="bsLbl" for="bsStage">Move to shelf</label>' +
          '<select id="bsStage" class="bsSelect" data-bs="stage">' + opts + '</select></div>' +
        '<div class="bsBlock"><div class="bsLbl">Follow-up ' + (d.state ? '<span class="bsFuTag bsFu-' + fuCls + '">' + esc(d.state === 'today' ? 'Due today' : d.title) + '</span>' : '') + '</div>' +
          '<div class="bsFuNow">' + (d.state ? esc(d.text) : 'No follow-up date yet.') + '</div>' +
          '<div class="bsPresets">' +
            '<button type="button" class="bsPreset" data-fu="' + p.tomorrow + '">Tomorrow<small>' + esc(FU.nice(p.tomorrow)) + '</small></button>' +
            '<button type="button" class="bsPreset" data-fu="' + p.plus3 + '">+3 days<small>' + esc(FU.nice(p.plus3)) + '</small></button>' +
            '<button type="button" class="bsPreset" data-fu="' + p.nextmon + '">Next Mon<small>' + esc(FU.nice(p.nextmon)) + '</small></button>' +
            '<button type="button" class="bsPreset bsClear" data-fu="">Clear<small>No follow-up</small></button>' +
          '</div>' +
          '<label class="bsPick">Or pick a date <input type="date" id="bsFuDate" value="' + esc(FU.valid(l.followup) ? l.followup : '') + '"></label>' +
        '</div>' +
        '<div class="bsBlock bsNoteBlock"><label class="bsLbl" for="bsNote">\ud83d\udcdd ' + esc(NOTE_LABEL) + '</label>' +
          '<textarea id="bsNote" rows="3" maxlength="2000" placeholder="What happens next?">' + esc(l.note) + '</textarea>' +
          '<div class="bsNoteRow"><button type="button" class="bsBtn bsSave" data-bs="note">Save ' + esc(NOTE_LABEL.toLowerCase()) + '</button><span class="bsSaved" id="bsNoteSaved" aria-live="polite"></span></div>' +
        '</div>' +
      '</div></div>' +
      '<button type="button" class="bsSpineMid v' + z.variant + '" data-bs="close" aria-label="Close book — Put back on shelf" title="Tap the spine to close">' +'<span class="bsMidBand" aria-hidden="true"></span><span class="bsMidRule" aria-hidden="true"></span>' +'<span class="bsMidTitle">' + esc(l.name || 'Unnamed') + '</span>' +'<span class="bsMidBand2" aria-hidden="true"></span><span class="bsMidCue" aria-hidden="true">✕</span>' +'</button>' +
      '<div class="bsLeaf bsRight"><div class="bsInner">' +
        '<div class="bsBlock bsTouchBlock"><div class="bsLbl">\u2713 Log a touch</div>' +
          (touchLogged ? '<p class="bsTouchDone" id="bsTouchDone">\u2713 Touch logged. Urgent cleared and heat lifted a little.</p>' +
            '<div class="bsLbl bsSmall">Next follow-up?</div><div class="bsPresets">' +
            '<button type="button" class="bsPreset" data-tfu="' + p.tomorrow + '">Tomorrow<small>' + esc(FU.nice(p.tomorrow)) + '</small></button>' +
            '<button type="button" class="bsPreset" data-tfu="' + p.plus3 + '">+3 days<small>' + esc(FU.nice(p.plus3)) + '</small></button>' +
            '<button type="button" class="bsPreset" data-tfu="' + p.nextmon + '">Next Mon<small>' + esc(FU.nice(p.nextmon)) + '</small></button>' +
            '<button type="button" class="bsPreset" data-tfu="keep">Keep<small>As it is</small></button></div>'
          : '<div class="bsKinds" role="group" aria-label="What happened">' +
            [['called', '\u260e', 'Called'], ['emailed', '\u2709', 'Emailed'], ['met', '\ud83e\udd1d', 'Met'], ['texted', '\ud83d\udcac', 'Texted']].map(function (k) {
              return '<button type="button" class="bsKind" data-kind="' + k[0] + '" aria-pressed="' + (touchKind === k[0]) + '"><i>' + k[1] + '</i>' + k[2] + '</button>';
            }).join('') + '</div>' +
            '<div class="bsTouchRow"><input type="text" id="bsTouchNote" maxlength="200" placeholder="Short note (optional)" aria-label="Short note (optional)">' +
            '<button type="button" class="bsBtn bsSave" data-bs="touch"' + (touchKind ? '' : ' disabled') + '>Log touch</button></div>') +
        '</div>' +
        '<div class="bsBlock bsHist"><div class="bsRhead"><h3>Activity</h3><span>' + l.timeline.length + (l.timeline.length === 1 ? ' entry' : ' entries') + ' \u00b7 newest first</span></div>' +
          timelineHtml(l) + '</div>' +
        '<div class="bsFoot"><a href="lead.php?id=' + encodeURIComponent(l.id) + '">Open the full ' + esc(WORD) + ' page \u2192</a>' +
          '<span class="bsNav">' + navHtml(l) + '</span></div>' +
      '</div></div>' +
    '</div></div>';
  }
  function shelfOrder() {
    var hidden = hiddenMap(), due = dueOnly(), out = [];
    STAGES.forEach(function (st, si) {
      if (hidden[st.id]) return;
      sortShelf(leads.filter(function (l) { return l.si === si && (!due || isDue(l)); })).forEach(function (l) { out.push(l.id); });
    });
    return out;
  }
  function navHtml(l) {
    var order = shelfOrder(), i = order.indexOf(l.id);
    if (i < 0) return '';
    return '<button type="button" class="bsNavBtn" data-nav="-1" aria-label="Previous book"' + (i <= 0 ? ' disabled' : '') + '>\u2039</button>' +
      '<span>' + (i + 1) + ' of ' + order.length + '</span>' +
      '<button type="button" class="bsNavBtn" data-nav="1" aria-label="Next book"' + (i >= order.length - 1 ? ' disabled' : '') + '>\u203a</button>';
  }

  function renderOpen(keepScroll) {
    var l = openId && byId(openId);
    if (!l) return;
    var note = $('bsNote'), noteVal = note && editing ? note.value : null;
    var tn = $('bsTouchNote'), tnVal = tn ? tn.value : '';
    var scrolls = keepScroll ? Array.prototype.map.call(openEl.querySelectorAll('.bsInner'), function (x) { return x.scrollTop; }) : [];
    openEl.innerHTML = bookPages(l);
    if (noteVal !== null && $('bsNote')) $('bsNote').value = noteVal;
    if (tnVal && $('bsTouchNote')) $('bsTouchNote').value = tnVal;
    if (keepScroll) openEl.querySelectorAll('.bsInner').forEach(function (x, i) { x.scrollTop = scrolls[i] || 0; });
  }
  function openBook(id, fromEl) {
    var l = byId(id); if (!l) return;
    openId = id; touchKind = ''; touchLogged = false; editing = false; lastAction = Date.now();
    if (fromEl && !reduceMotion) { fromEl.classList.add('lifting'); }
    openEl.hidden = false; shade.hidden = false;
    renderOpen(false);
    document.body.classList.add('bsBookOpen');
    var spread = openEl.querySelector('.bsSpread');
    if (spread && !reduceMotion) {
      spread.classList.add('pre');
      requestAnimationFrame(function () { requestAnimationFrame(function () { spread.classList.remove('pre'); spread.classList.add('opening'); }); });
    }
    render();
    setTimeout(function () { var b = openEl.querySelector('.bsPutBack'); if (b) b.focus({ preventScroll: true }); }, 60);
  }
  function closeBook() {
    if (!openId) return;
    var id = openId;
    var spread = openEl.querySelector('.bsSpread');
    var finish = function () {
      openId = null; editing = false;
      openEl.hidden = true; shade.hidden = true; openEl.innerHTML = '';
      document.body.classList.remove('bsBookOpen');
      render();
      var b = caseEl.querySelector('.bsBook[data-id="' + id + '"]'); if (b) b.focus({ preventScroll: true });
    };
    if (spread && !reduceMotion) { spread.classList.add('shut'); setTimeout(finish, 240); } else finish();
  }
  shade.addEventListener('click', closeBook);
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape' && openId && !(window.cbToday && window.cbToday.isOpen())) closeBook();
  });

  function afterSave(l, d, detail, msg) {
    if (!d.ok) { toast(d.error || 'Not saved'); return reloadData().then(function () { render(); renderOpen(true); }); }
    toast(msg || 'Saved \u2713');
    return reloadData().then(function () {
      var nl = byId(l.id) || l;
      syncBoardCard(nl);
      announce(nl, detail);
      render(); renderOpen(true);
      if (msg && msg !== 'Saved \u2713') toast(msg);
    });
  }

  openEl.addEventListener('input', function (e) { if (e.target.id === 'bsNote') editing = true; lastAction = Date.now(); });
  openEl.addEventListener('change', function (e) {
    var l = openId && byId(openId); if (!l) return;
    if (e.target.dataset.bs === 'stage') {
      var st = e.target.value; if (st === l.stage) return;
      post({ action: 'status', id: l.id, status: st }).then(function (d) {
        if (d.ok) { l.stage = st; l.si = SIDX[st]; l.outcome = ''; }
        afterSave(l, d, { id: l.id }, 'Moved to the ' + (STAGES[SIDX[st]] || {}).label + ' shelf \u2713');
      });
    } else if (e.target.id === 'bsFuDate') {
      var v = e.target.value; if (!v) return;
      saveFollowup(l, v);
    }
  });
  function saveFollowup(l, date) {
    post({ action: 'followup', id: l.id, followup_at: date }).then(function (d) {
      if (d.ok) l.followup = d.followup_at || '';
      touchLogged = false;
      afterSave(l, d, { id: l.id, followup_at: d.ok ? (d.followup_at || '') : l.followup });
    });
  }
  openEl.addEventListener('click', function (e) {
    var l = openId && byId(openId);
    var t = e.target.closest('button'); if (!t || !l) return;
    if (t.dataset.bs === 'close') { closeBook(); return; }
    if (t.dataset.nav) {
      var order = shelfOrder(), i = order.indexOf(l.id) + (+t.dataset.nav);
      if (i >= 0 && i < order.length) { openId = order[i]; touchKind = ''; touchLogged = false; editing = false; renderOpen(false); render(); }
      return;
    }
    if (t.dataset.bs === 'urgent') {
      post({ action: 'urgent', id: l.id }).then(function (d) { if (d.ok) l.urgent = !l.urgent; afterSave(l, d, { id: l.id }); });
      return;
    }
    if (t.dataset.fu != null) { saveFollowup(l, t.dataset.fu); return; }
    if (t.dataset.bs === 'note') {
      var note = ($('bsNote').value || '').trim();
      post({ action: 'note', id: l.id, note: note }).then(function (d) {
        if (d.ok) { l.note = note; editing = false; }
        afterSave(l, d, { id: l.id, note: note }).then(function () { var s = $('bsNoteSaved'); if (s && d.ok) s.textContent = 'Saved \u2713'; });
      });
      return;
    }
    if (t.dataset.kind) {
      touchKind = t.dataset.kind;
      openEl.querySelectorAll('.bsKind').forEach(function (b) { b.setAttribute('aria-pressed', String(b === t)); });
      var lb = openEl.querySelector('[data-bs="touch"]'); if (lb) lb.disabled = false;
      return;
    }
    if (t.dataset.bs === 'touch') {
      if (!touchKind) return;
      var tn = ($('bsTouchNote') && $('bsTouchNote').value.trim()) || '';
      post({ action: 'touch', id: l.id, kind: touchKind, touch_note: tn }).then(function (d) {
        if (d.ok) { touchLogged = true; l.urgent = false; }
        afterSave(l, d, { id: l.id, touch: true, heat: d.heat, heat_set: d.heat_set, urgent: false }, 'Touch logged \u2713');
      });
      return;
    }
    if (t.dataset.tfu != null) {
      if (t.dataset.tfu === 'keep') { touchLogged = false; renderOpen(true); return; }
      saveFollowup(l, t.dataset.tfu);
    }
  });

  /* ---------- staying in sync with the rest of the page ---------- */
  document.addEventListener('cb:changed', function (e) {
    if (!isLibrary()) { stale = true; return; }
    if (e.detail && e.detail.bs) return;
    reloadData().then(function () { render(); if (openId && !editing) renderOpen(true); });
  });
  var stale = false;
  document.addEventListener('click', function (e) {
    if (e.target.closest && e.target.closest('#stagePills .pill')) setTimeout(render, 0);
    if (e.target.closest && e.target.closest('#viewSeg .viewBtn')) setTimeout(function () {
      if (isLibrary()) { if (stale) { stale = false; reloadData().then(render); } else render(); }
      else if (openId) closeBook();
    }, 0);
  });
  window.addEventListener('resize', function () { clearTimeout(render.t); render.t = setTimeout(render, 120); });
  if (document.fonts && document.fonts.ready) document.fonts.ready.then(fitTitles);

  // Pause the gentle auto-refresh while a book is open or someone just used the library.
  var prevBusy = window.cbViewsBusy;
  window.cbViewsBusy = function () {
    return (prevBusy && prevBusy()) || (isLibrary() && (!!openId || Date.now() - lastAction < 20000));
  };
  window.cbLibrary = { render: render, open: openBook, close: closeBook, leads: function () { return leads; } };

  if (isLibrary()) render();
})();
