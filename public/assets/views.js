/* Tilty 3D: the Board | Tilty | Tilty 3D view switcher.
   Tilty is a 2D diagonal slope (stage left to right, heat bottom to top). Tilty 3D is a tilted orbit
   (stages ring inward toward the final stage, heat is height), drawn on a plain <canvas> with HTML cards.
   No libraries, no WebGL. Every view reads the same records, the same stages from config.php,
   the same stage pills and Due filter, and saves through the same CSRF-protected save.php.
   Loaded after followup.js and app.js. */
(function () {
  'use strict';
  var dataEl = document.getElementById('crmData');
  var wrapEl = document.getElementById('tvWrap');
  if (!dataEl || !wrapEl || !window.CBFollowup) return;
  var D;
  try { D = JSON.parse(dataEl.textContent || '{}'); } catch (e) { return; }
  var STAGES = Array.isArray(D.stages) ? D.stages : [];
  if (!STAGES.length) return;

  var N = STAGES.length, LAST = N - 1, DEG = Math.PI / 180;
  var SIDX = {};
  STAGES.forEach(function (s, i) { SIDX[s.id] = i; });
  var FU = window.CBFollowup;
  var TODAY = window.CRM_TODAY || D.today || FU.localToday();
  var NOTE_LABEL = D.noteLabel || 'Next Step';
  var token = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
  var root = document.documentElement;
  var NS = 'tilty3d.';
  var VIEW_KEY = NS + 'view', TW_KEY = NS + 'tweaks.v1', SEL_KEY = NS + 'selected', YAW_KEY = NS + 't3yaw';
  // Before 0.7.0 these four keys carried the product's old prefix. Move any saved value over once so nobody loses their view.
  // The old prefix is split on purpose, so the retired name never appears in a served file.
  (function migrateKeys() {
    var old = 'card' + 'board.';
    [[localStorage, 'view'], [localStorage, 'tweaks.v1'], [sessionStorage, 'selected'], [sessionStorage, 't3yaw']].forEach(function (p) {
      try {
        var v = p[0].getItem(old + p[1]);
        if (v !== null) { if (p[0].getItem('tilty3d.' + p[1]) === null) p[0].setItem('tilty3d.' + p[1], v); p[0].removeItem(old + p[1]); }
      } catch (e) {}
    });
  })();
  var HIDE_KEY = 'cbcrmHiddenColumns', DUE_KEY = 'cbcrmDueOnly'; // shared with the Board (app.js)
  var MON = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
  var DOW = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
  var narrow = Math.min(window.innerWidth, window.innerHeight) < 560;

  var leads = (Array.isArray(D.leads) ? D.leads : []).map(function (l) {
    l.si = SIDX[l.stage] != null ? SIDX[l.stage] : 0;
    l.heat = +l.heat || 0; l.heatSet = !!l.heatSet; l.note = l.note || ''; l.followup = l.followup || '';
    return l;
  });

  /* ---------- small helpers ---------- */
  function $(id) { return document.getElementById(id); }
  function clamp(v, a, b) { return Math.max(a, Math.min(b, v)); }
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function lsGet(k, d) { try { var v = localStorage.getItem(k); return v === null ? d : JSON.parse(v); } catch (e) { return d; } }
  function lsSet(k, v) { try { localStorage.setItem(k, JSON.stringify(v)); } catch (e) {} }
  function rgba(hex, a) {
    var h = String(hex || '#888888').replace('#', '');
    if (h.length === 3) h = h[0] + h[0] + h[1] + h[1] + h[2] + h[2];
    var n = parseInt(h, 16); if (isNaN(n)) n = 0x888888;
    return 'rgba(' + (n >> 16) + ',' + ((n >> 8) & 255) + ',' + (n & 255) + ',' + a + ')';
  }
  function byId(id) { for (var i = 0; i < leads.length; i++) if (leads[i].id === id) return leads[i]; return null; }
  function heatColor(h) { return 'hsl(' + Math.round(212 - h * 1.95) + ',85%,52%)'; }

  /* ---------- heat (same rules as src/heat.php) ---------- */
  function baseline(i) { return N <= 1 ? 50 : Math.round(18 + 67 * clamp(i, 0, LAST) / (N - 1)); }
  function fuState(l) { return FU.state(l.followup || '', TODAY); }
  function isDue(l) { var s = fuState(l); return s === 'overdue' || s === 'today'; }
  function autoHeat(l) {
    var s = fuState(l);
    return clamp(baseline(l.si) + (l.urgent ? 15 : 0) + (s === 'overdue' ? 12 : s === 'today' ? 8 : 0), 0, 100);
  }
  function refreshAuto(l) { if (!l.heatSet) l.heat = autoHeat(l); }
  var STEP = N > 1 ? Math.round(67 / (N - 1)) : 12;
  function zoneOf(l) {
    if (l.si === LAST) return { label: STAGES[LAST].label + ' \u2713', cls: 'z-done' };
    var d = l.heat - baseline(l.si);
    if (d >= 18) return { label: 'Fast Track \u2197', cls: 'z-fast' };
    if (d <= -18) return { label: 'Drift Zone \u2198', cls: 'z-drift' };
    return { label: 'On the Climb', cls: 'z-climb' };
  }

  /* ---------- tweaks (per browser) ---------- */
  var DEFAULTS = { theme: 'light', dateFmt: 'relative', tilt: 100, mode: 'slope', pitch: 14, roll: -6, auto: true, speed: 5, zs: 120, cardStyle: narrow ? 'orbs' : 'float' };
  var tw = Object.assign({}, DEFAULTS, lsGet(TW_KEY, {}));
  function saveTw() { lsSet(TW_KEY, tw); }
  var THEMES = {
    light: { label: 'Clean Light', dark: 0, grid: 'rgba(30,50,80,.14)', plane: 'rgba(60,80,140,.06)', pill: 'rgba(255,255,255,.88)' },
    paper: { label: 'Warm Paper', dark: 0, grid: 'rgba(90,70,30,.17)', plane: 'rgba(120,90,30,.06)', pill: 'rgba(251,245,230,.9)' },
    slate: { label: 'Dark Slate', dark: 1, grid: 'rgba(190,210,235,.16)', plane: 'rgba(190,210,235,.06)', pill: 'rgba(28,37,48,.8)' },
    midnight: { label: 'Midnight', dark: 1, grid: 'rgba(150,170,255,.14)', plane: 'rgba(110,130,255,.07)', pill: 'rgba(7,10,20,.78)' }
  };
  if (!THEMES[tw.theme]) tw.theme = 'light';
  var DATEFMT = { relative: 'Relative', short: 'Short date', day: 'Day + date', compact: 'Compact', hidden: 'Hidden' };

  function dueText(l, fmt) {
    if (fmt === 'hidden' || !FU.valid(l.followup || '')) return { text: '', cls: '' };
    var n = FU.days(l.followup, TODAY), p = l.followup.split('-'), d = new Date(Date.UTC(+p[0], +p[1] - 1, +p[2]));
    var cls = n < 0 ? 'over' : n === 0 ? 'today' : '';
    var t;
    if (fmt === 'short') t = MON[d.getUTCMonth()] + ' ' + d.getUTCDate();
    else if (fmt === 'day') t = DOW[d.getUTCDay()] + ' ' + MON[d.getUTCMonth()] + ' ' + d.getUTCDate();
    else if (fmt === 'compact') t = (d.getUTCMonth() + 1) + '/' + d.getUTCDate();
    else t = n < 0 ? 'Overdue \u00b7 ' + (-n) + 'd' : n === 0 ? 'Due today' : 'In ' + n + 'd';
    return { text: t, cls: cls };
  }

  /* ---------- shared filters: the Board's stage pills and Due pill ---------- */
  function hiddenMap() {
    var list = lsGet(HIDE_KEY, []), m = {}, n = 0;
    if (!Array.isArray(list)) list = [];
    STAGES.forEach(function (s) { if (list.indexOf(s.id) >= 0) { m[s.id] = true; n++; } });
    return n >= N ? {} : m; // never hide every stage
  }
  function dueOnly() { try { return localStorage.getItem(DUE_KEY) === '1'; } catch (e) { return false; } }
  function showStage(id) { // a card moved into a hidden stage: show that stage again everywhere
    var list = lsGet(HIDE_KEY, []);
    if (Array.isArray(list) && list.indexOf(id) >= 0) { list.splice(list.indexOf(id), 1); lsSet(HIDE_KEY, list); }
  }

  /* ---------- saving ---------- */
  function toast(msg) {
    var t = $('toast'); if (!t) return;
    t.textContent = msg; t.style.display = 'block';
    clearTimeout(toast.t); toast.t = setTimeout(function () { t.style.display = 'none'; t.textContent = 'Saved \u2713'; }, 1600);
  }
  function post(body) {
    return fetch('save.php', {
      method: 'POST', credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-Token': token },
      body: JSON.stringify(body)
    }).then(function (r) { return r.json().catch(function () { return { ok: false, error: 'Save failed (' + r.status + ')' }; }); })
      .catch(function () { return { ok: false, error: 'No connection. Nothing was saved.' }; });
  }
  function snap(l) { return { si: l.si, stage: l.stage, heat: l.heat, heatSet: l.heatSet, urgent: l.urgent, note: l.note }; }
  function restore(l, s) { Object.keys(s).forEach(function (k) { l[k] = s[k]; }); }

  /** Keep the (hidden) Board markup in step, so switching back to Board shows the change at once. */
  function syncBoard(l) {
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
      var oc = card.querySelector('.outcome'); if (oc) oc.remove();
    }
    card.classList.toggle('urgent', !!l.urgent);
    var dot = card.querySelector('.urgentDot'); if (dot) dot.textContent = l.urgent ? '\ud83d\udd34' : '\u26aa';
    if ((card.dataset.note || '') !== l.note) {
      card.dataset.note = l.note;
      var t = card.querySelector('.noteText'); if (t) t.textContent = l.note || 'Tap to add the next step.';
    }
    var tm = card.querySelector('.cardTime'); if (tm) tm.textContent = 'Just now';
    document.querySelectorAll('.column').forEach(function (c) {
      var has = !!c.querySelector('.card'), e = c.querySelector('.colEmptyAll');
      if (has && e) e.remove();
      else if (!has && !e) {
        var p = document.createElement('p'); p.className = 'colEmpty colEmptyAll'; p.textContent = 'Nothing here';
        c.insertBefore(p, c.querySelector('.colEmptyDue'));
      }
    });
    document.dispatchEvent(new CustomEvent('cb:refresh'));
  }

  function applyResult(l, d) {
    if (d.status && SIDX[d.status] != null) { l.stage = d.status; l.si = SIDX[d.status]; }
    if (typeof d.heat === 'number') { l.heat = d.heat; l.heatSet = !!d.heat_set; }
  }
  function done(l, d, prev) {
    if (!d.ok) { restore(l, prev); toast(d.error || 'Not saved'); } else toast('Saved \u2713');
    render(); syncBoard(l);
    return d;
  }
  /** Stage and heat in one save. heat: 0..100, or '' for automatic heat. */
  function saveStageHeat(l, si, heat) {
    si = clamp(si, 0, LAST);
    var prev = snap(l), body = { action: 'heat', id: l.id, heat: heat };
    if (si !== l.si) body.status = STAGES[si].id;
    if (hiddenMap()[STAGES[si].id]) showStage(STAGES[si].id);
    l.si = si; l.stage = STAGES[si].id;
    if (heat === '') { l.heatSet = false; l.heat = autoHeat(l); } else { l.heatSet = true; l.heat = clamp(Math.round(heat), 0, 100); }
    render(); syncBoard(l);
    return post(body).then(function (d) { if (d.ok) applyResult(l, d); return done(l, d, prev); });
  }
  function toggleUrgent(l) {
    var prev = snap(l);
    l.urgent = !l.urgent; refreshAuto(l); render(); syncBoard(l);
    return post({ action: 'urgent', id: l.id }).then(function (d) { return done(l, d, prev); });
  }
  function saveNote(l, note) {
    var prev = snap(l);
    l.note = note; syncBoard(l);
    return post({ action: 'note', id: l.id, note: note }).then(function (d) { return done(l, d, prev); });
  }
  function openFollowup(l) { // reuse the Board's follow-up sheet (app.js) through the card's own badge
    var card = document.getElementById('lead-' + l.id), b = card && card.querySelector('.fuBadge');
    if (b) b.click();
  }
  document.addEventListener('cb:changed', function (e) {
    var d = e.detail || {}, l = byId(d.id); if (!l) return;
    if ('followup_at' in d) l.followup = d.followup_at || '';
    if ('note' in d) l.note = d.note;
    if (d.touch) { if (typeof d.heat === 'number') { l.heat = d.heat; l.heatSet = !!d.heat_set; } l.urgent = false; }
    if (d.bs) { // an edit made in the Library view: stage, urgent flag and heat
      if (d.status && SIDX[d.status] != null) { l.stage = d.status; l.si = SIDX[d.status]; }
      if ('urgent' in d) l.urgent = !!d.urgent;
      if (typeof d.heat === 'number') { l.heat = d.heat; l.heatSet = !!d.heat_set; }
    }
    refreshAuto(l); render();
  });

  /* ---------- view switching ---------- */
  var selected = null;
  try { selected = sessionStorage.getItem(SEL_KEY); } catch (e) {}
  if (!byId(selected)) selected = null;
  var lastTouch = 0, t3drag = false, tdrag = null;
  window.cbViewsBusy = function () {
    return currentView() !== 'board' && (!!tdrag || t3drag || Date.now() - lastTouch < 20000);
  };
  wrapEl.addEventListener('pointerdown', function () { lastTouch = Date.now(); }, true);
  wrapEl.addEventListener('keydown', function () { lastTouch = Date.now(); }, true);

  function currentView() { var v = root.dataset.view; return v === 'tilty' || v === 'tilty3d' || v === 'library' ? v : 'board'; }
  function setView(v) {
    if (v !== 'tilty' && v !== 'tilty3d' && v !== 'library') v = 'board';
    root.dataset.view = v;
    try { localStorage.setItem(VIEW_KEY, v); } catch (e) {}
    try { var u = new URL(location.href); if (u.searchParams.get('view') !== v) { u.searchParams.set('view', v); history.replaceState(null, '', u.pathname + u.search + u.hash); } } catch (e) {}
    syncSeg();
    if (v === 'board' || v === 'library') {
      $('tweak').hidden = true;
      var cols = $('columns');
      if (cols) cols.style.setProperty('--top', Math.max(0, Math.round(cols.getBoundingClientRect().top + window.scrollY)) + 'px');
    } else {
      render();
    }
    if (v === 'tilty3d') t3Start(); else t3Stop();
  }
  function syncSeg() {
    var v = currentView();
    document.querySelectorAll('#viewSeg .viewBtn').forEach(function (b) { b.setAttribute('aria-selected', String(b.dataset.view === v)); });
    var tb = $('tweakBtn'); if (tb) { tb.hidden = v === 'board' || v === 'library'; tb.setAttribute('aria-expanded', String(!$('tweak').hidden)); }
  }
  var seg = $('viewSeg');
  if (seg) seg.addEventListener('click', function (e) { var b = e.target.closest('.viewBtn'); if (b) setView(b.dataset.view); });
  // Stage pills and Due pill: app.js handles the click first (on the nav), then we redraw.
  document.addEventListener('click', function (e) { if (e.target.closest && e.target.closest('#stagePills .pill')) { if (currentView() !== 'board') render(); } });

  function select(id) {
    selected = id;
    try { if (id) sessionStorage.setItem(SEL_KEY, id); else sessionStorage.removeItem(SEL_KEY); } catch (e) {}
    render();
  }

  function render() {
    var v = currentView();
    if (v === 'board' || v === 'library') return;
    wrapEl.dataset.theme = tw.theme;
    renderBar();
    renderInspector();
    if (v === 'tilty') tLayout(); else t3Refresh();
  }

  /* ---------- toolbar above each view ---------- */
  function renderBar() {
    var v = currentView(), h = '';
    if (v === 'tilty') {
      h += '<div class="tvSeg" role="group" aria-label="Layout">' +
        '<button type="button" data-mode="slope" aria-pressed="' + (tw.mode !== 'stairs') + '">Momentum Slope</button>' +
        '<button type="button" data-mode="stairs" aria-pressed="' + (tw.mode === 'stairs') + '">Diagonal Staircase</button></div>' +
        '<span class="tvHint">Drag a card: right = later stage, up = hotter. Tap to edit.</span>';
    } else {
      var p = presetName();
      h += '<div class="tvSeg" role="group" aria-label="Camera">' +
        ['edge:Edge-On Heat', 'tilt:3D Tilt', 'top:Top-Down Orbit', 'reset:Reset'].map(function (x) {
          var k = x.split(':')[0];
          return '<button type="button" data-preset="' + k + '" aria-pressed="' + (k === p) + '">' + x.split(':')[1] + '</button>';
        }).join('') + '</div>' +
        '<div class="tvSeg" role="group" aria-label="Auto-orbit"><button type="button" data-auto="1" aria-pressed="' + !!tw.auto + '">\u21bb Auto-orbit</button></div>' +
        '<span class="tvHint">Drag to spin and tilt, pinch or +/\u2212 to zoom. Tap a card to edit.</span>';
    }
    $('tvBar').innerHTML = h;
  }
  $('tvBar').addEventListener('click', function (e) {
    var b = e.target.closest('button'); if (!b) return;
    if (b.dataset.mode) { tw.mode = b.dataset.mode; saveTw(); render(); }
    else if (b.dataset.preset) { preset(b.dataset.preset); renderBar(); }
    else if (b.dataset.auto) { tw.auto = !tw.auto; saveTw(); renderBar(); syncTweak(); }
  });

  /* ---------- inspector (shared by both views) ---------- */
  function renderInspector() {
    var box = $('insp'), l = selected && byId(selected), v = currentView();
    if (!l) {
      box.innerHTML = '<div class="inspEmpty"><b>Inspector</b> \u2014 tap any card to change its stage, heat, follow-up and notes here.' +
        (v === 'tilty' ? ' Or drag it along the slope: right moves it to a later stage, up makes it hotter.' : ' Cards nearer the center are further along; hot cards float above the rings.') + '</div>';
      return;
    }
    var st = STAGES[l.si], z = zoneOf(l), d = FU.describe(l.followup || '', TODAY), three = v === 'tilty3d';
    var opts = STAGES.map(function (s, i) { return '<option value="' + i + '"' + (i === l.si ? ' selected' : '') + '>' + esc((s.emoji ? s.emoji + ' ' : '') + s.label) + '</option>'; }).join('');
    box.innerHTML =
      '<div class="inspWho">' +
        '<h3><a href="lead.php?id=' + encodeURIComponent(l.id) + '">' + esc(l.name || 'Unnamed') + '</a></h3>' +
        (l.company ? '<div class="inspSub">' + esc(l.company) + '</div>' : '') +
        '<div class="chips"><span class="chip" style="--c:' + esc(st.color) + '"><i></i>' + esc(st.label) + '</span><span class="chip ' + z.cls + '">' + esc(z.label) + '</span>' +
        (l.urgent ? '<span class="chip z-urgent">\ud83d\udea8 Urgent</span>' : '') + '</div>' +
        '<div class="meter"><i style="width:' + l.heat + '%;background:' + heatColor(l.heat) + '"></i></div>' +
        '<div class="facts">Heat <b>' + l.heat + '</b>/100 ' + (l.heatSet ? '(set by hand)' : '(automatic)') + '<br>Follow-up <b class="fu-' + (d.state || 'none') + '">' + esc(d.state ? d.text : 'none') + '</b></div>' +
        '<a class="openLead" href="lead.php?id=' + encodeURIComponent(l.id) + '">Open full ' + esc((D.recordWord || 'record').toLowerCase()) + ' page \u2192</a>' +
      '</div>' +
      '<div class="inspAct">' +
        '<label class="stageSel">Stage<select id="inspStage" aria-label="Stage">' + opts + '</select></label>' +
        '<div class="btns"><span class="lbl">Move</span>' +
          '<button type="button" data-act="adv"' + (l.si >= LAST ? ' disabled' : '') + '>' + (three ? 'Pull Inward \u2192' : 'Advance \u2197') + '</button>' +
          '<button type="button" data-act="back"' + (l.si <= 0 ? ' disabled' : '') + '>' + (three ? 'Push Outward \u2190' : 'Step back \u2199') + '</button></div>' +
        '<div class="btns"><span class="lbl">Heat</span>' +
          '<button type="button" data-act="up"' + (l.heat >= 100 ? ' disabled' : '') + '>' + (three ? 'Lift Heat \u2191' : 'Heat up \u2191') + '</button>' +
          '<button type="button" data-act="down"' + (l.heat <= 0 ? ' disabled' : '') + '>' + (three ? 'Sink \u2193' : 'Cool down \u2193') + '</button>' +
          (l.heatSet ? '<button type="button" data-act="auto" title="Let the CRM work out the heat again">Auto heat</button>' : '') + '</div>' +
        '<div class="btns"><span class="lbl">Flags</span>' +
          '<button type="button" data-act="urgent" class="' + (l.urgent ? 'on' : '') + '">' + (l.urgent ? 'Unflag urgent' : 'Flag urgent') + '</button>' +
          '<button type="button" data-act="fu">\ud83d\udcc5 Follow-up\u2026</button>' +
          '<button type="button" data-act="touch" class="touchInsp">\u2713 Log a touch</button></div>' +
      '</div>' +
      '<div class="inspNote"><label for="inspNote">\ud83d\udcdd ' + esc(NOTE_LABEL) + ' notes</label>' +
        '<textarea id="inspNote" rows="4" maxlength="2000" placeholder="What happens next?">' + esc(l.note) + '</textarea>' +
        '<div class="noteRow"><button type="button" data-act="note" id="inspNoteSave">Save note</button><span id="inspNoteState"></span></div></div>';
  }
  $('insp').addEventListener('click', function (e) {
    var b = e.target.closest('button[data-act]'); if (!b) return;
    var l = selected && byId(selected); if (!l) return;
    var a = b.dataset.act, three = currentView() === 'tilty3d', dh = three ? 15 : 12;
    if (a === 'adv') saveStageHeat(l, l.si + 1, l.heatSet ? clamp(l.heat + STEP, 0, 100) : '');
    else if (a === 'back') saveStageHeat(l, l.si - 1, l.heatSet ? clamp(l.heat - STEP, 0, 100) : '');
    else if (a === 'up') saveStageHeat(l, l.si, clamp(l.heat + dh, 0, 100));
    else if (a === 'down') saveStageHeat(l, l.si, clamp(l.heat - dh, 0, 100));
    else if (a === 'auto') saveStageHeat(l, l.si, '');
    else if (a === 'urgent') toggleUrgent(l);
    else if (a === 'fu') openFollowup(l);
    else if (a === 'touch') { if (window.cbOpenTouch) window.cbOpenTouch(l.id); }
    else if (a === 'note') {
      var ta = $('inspNote'); if (!ta) return;
      saveNote(l, ta.value.trim());
    }
  });
  $('insp').addEventListener('change', function (e) {
    if (e.target.id !== 'inspStage') return;
    var l = selected && byId(selected); if (!l) return;
    saveStageHeat(l, +e.target.value, l.heatSet ? l.heat : '');
  });
  $('insp').addEventListener('input', function (e) {
    if (e.target.id === 'inspNote') { var s = $('inspNoteState'); if (s) s.textContent = 'Not saved yet'; }
  });

  /* ================= Tilty: 2D diagonal slope ================= */
  var tStage = $('tiltyStage'), tBoard = $('tBoard');
  var HEAD = 54, GAP = 6, G = null, tEls = {}, svgEl = null, headsEl = null, ghostEl = null, hudEl = null, emptyEl = null;

  function tGeom() {
    var hid = hiddenMap(), lanes = [];
    STAGES.forEach(function (s, i) { if (!hid[s.id]) lanes.push({ s: s, idx: i }); });
    var n = Math.max(1, lanes.length), stairs = tw.mode === 'stairs';
    var avail = tStage.clientWidth || 1000, ch = 58;
    var H = clamp(window.innerHeight - 450, 280, 520);
    H = Math.max(H, ch * 4 + 40);
    if (stairs) H = Math.round(H * 1.1);
    var shift = stairs ? 0 : H * clamp(+tw.tilt || 100, 40, 160) / 100;
    if (!stairs) shift = Math.max(Math.min(shift, avail - n * 114), Math.min(shift, 120)); // many stages: a shallower slope so every lane fits the screen
    var cw = clamp(Math.floor((avail - shift) / n) - 14, 100, 150);
    var Lw = Math.max((avail - shift) / n, cw + 14);
    G = { cw: cw, ch: ch, lanes: lanes, n: n, stairs: stairs, H: H, shift: shift, Lw: Lw, W: Lw * n + shift, laneOf: {} };
    lanes.forEach(function (l, j) { G.laneOf[l.idx] = j; });
  }
  function heatToCy(h) { return HEAD + G.ch / 2 + GAP + (1 - h / 100) * (G.H - G.ch - 2 * GAP); }
  function cyToHeat(cy) { return clamp(100 * (1 - (cy - HEAD - G.ch / 2 - GAP) / (G.H - G.ch - 2 * GAP)), 0, 100); }
  function laneWin(j) { if (!G.stairs) return [0, 100]; var lo = G.n > 1 ? j * (30 / (G.n - 1)) : 0; return [lo, lo + 70]; }
  function laneCx(j, cy) { var f = 1 - (cy - HEAD) / G.H; return j * G.Lw + f * G.shift + G.Lw / 2; }
  function laneBounds(j) { var w = laneWin(j); return [heatToCy(w[1]), heatToCy(w[0])]; }
  function shownHeat(l, j) { var w = laneWin(j); return clamp(l.heat, w[0], w[1]); }

  function tLayers() {
    if (svgEl) return;
    svgEl = document.createElementNS('http://www.w3.org/2000/svg', 'svg'); svgEl.setAttribute('class', 'tSvg'); tBoard.appendChild(svgEl);
    headsEl = document.createElement('div'); tBoard.appendChild(headsEl);
    ghostEl = document.createElement('div'); ghostEl.className = 'tGhost'; ghostEl.hidden = true; tBoard.appendChild(ghostEl);
    hudEl = document.createElement('div'); hudEl.className = 'tHud'; hudEl.hidden = true; tBoard.appendChild(hudEl);
  }
  function tCardEl(l) {
    var el = tEls[l.id];
    if (el) return el;
    el = document.createElement('div');
    el.className = 'tCard'; el.tabIndex = 0; el.setAttribute('role', 'button'); el.dataset.id = l.id;
    el.addEventListener('pointerdown', tDown);
    el.addEventListener('keydown', tKey);
    tBoard.appendChild(el); tEls[l.id] = el;
    return el;
  }
  function tCardHTML(l) {
    var f = dueText(l, tw.dateFmt);
    return '<div class="tName">' + esc(l.name || 'Unnamed') + '</div>' +
      '<div class="tRow"><span class="tHeat" title="Heat">\u25b2 ' + l.heat + '</span>' + (f.text ? '<span class="tDue ' + f.cls + '">' + esc(f.text) + '</span>' : '') + '</div>' +
      (l.company ? '<div class="tCo">' + esc(l.company) + '</div>' : '') +
      (l.urgent ? '<span class="tUrg" title="Urgent">!</span>' : '') +
      '<i class="tBar" style="height:' + l.heat + '%;background:' + heatColor(l.heat) + '"></i>';
  }
  function resolveLane(items, j) {
    var b = laneBounds(j), minCy = b[0], maxCy = b[1], step = G.ch + GAP;
    items.sort(function (a, z) { return a.cy - z.cy; });
    if (items.length > 1 && (items.length - 1) * step > maxCy - minCy) step = Math.max(14, (maxCy - minCy) / (items.length - 1));
    for (var k = 0; k < items.length; k++) { var lo = k ? items[k - 1].cy + step : minCy; items[k].cy = Math.max(items[k].cy, lo); }
    if (items.length && items[items.length - 1].cy > maxCy) {
      items[items.length - 1].cy = maxCy;
      for (var m = items.length - 2; m >= 0; m--) items[m].cy = Math.min(items[m].cy, items[m + 1].cy - step);
    }
  }
  function tLayout() {
    tGeom(); tLayers();
    var totalH = HEAD + G.H, due = dueOnly();
    tBoard.style.width = G.W + 'px'; tBoard.style.height = totalH + 'px';
    tBoard.style.setProperty('--rib', String(0.15));
    svgEl.setAttribute('width', G.W); svgEl.setAttribute('height', totalH); svgEl.setAttribute('viewBox', '0 0 ' + G.W + ' ' + totalH);
    tSvg(); tHeads();
    var byLane = {};
    leads.forEach(function (l) {
      var el = tCardEl(l), j = G.laneOf[l.si];
      el.style.setProperty('--c', STAGES[l.si].color);
      if (j == null) { el.classList.add('off'); return; }
      el.classList.remove('off');
      el.style.width = G.cw + 'px'; el.style.height = G.ch + 'px';
      el.innerHTML = tCardHTML(l);
      el.classList.toggle('sel', l.id === selected);
      el.classList.toggle('urgent', !!l.urgent);
      el.classList.toggle('dim', due && !isDue(l));
      el.title = (l.name || '') + (l.company ? ' \u00b7 ' + l.company : '');
      el.setAttribute('aria-label', (l.name || 'Unnamed') + ', ' + STAGES[l.si].label + ', heat ' + l.heat + (isDue(l) ? ', follow-up due' : ''));
      if (tdrag && tdrag.started && tdrag.id === l.id) return;
      (byLane[j] = byLane[j] || []).push({ l: l, cy: heatToCy(shownHeat(l, j)) });
    });
    Object.keys(byLane).forEach(function (j) {
      resolveLane(byLane[j], +j);
      byLane[j].forEach(function (it) {
        var x = laneCx(+j, it.cy) - G.cw / 2, y = it.cy - G.ch / 2;
        tEls[it.l.id].style.transform = 'translate(' + x.toFixed(1) + 'px,' + y.toFixed(1) + 'px)';
      });
    });
    Object.keys(tEls).forEach(function (id) { if (!byId(id)) { tEls[id].remove(); delete tEls[id]; } });
  }
  function tHeads() {
    var h = '', due = dueOnly();
    G.lanes.forEach(function (ln, j) {
      var cnt = 0, nd = 0;
      leads.forEach(function (l) { if (l.si === ln.idx) { cnt++; if (isDue(l)) nd++; } });
      var x, y = 6;
      if (G.stairs) { var w = laneWin(j); y = Math.max(2, heatToCy(w[1]) - G.ch / 2 - GAP - 46); x = j * G.Lw + 4; } else x = j * G.Lw + G.shift + 4;
      h += '<div class="tHead" data-stage="' + esc(ln.s.id) + '" style="--c:' + esc(ln.s.color) + ';--on:' + esc(ln.s.on || '#fff') + ';left:' + x.toFixed(1) + 'px;top:' + y.toFixed(1) + 'px;width:' + (G.Lw - 8).toFixed(1) + 'px">' +
        '<b>' + esc((ln.s.emoji ? ln.s.emoji + ' ' : '') + ln.s.label) + '</b><span>' + (due ? nd + ' due of ' + cnt : cnt + (cnt === 1 ? ' card' : ' cards')) + '</span></div>';
    });
    if (!G.lanes.length) h = '';
    headsEl.innerHTML = h;
  }
  function tSvg() {
    var top = HEAD, bot = HEAD + G.H, W = G.W, s = '';
    s += '<defs><marker id="tArr" viewBox="0 0 10 10" refX="7" refY="5" markerWidth="5" markerHeight="5" orient="auto-start-reverse"><path d="M0,0 L10,5 L0,10 z" class="tSpineHead"/></marker></defs>';
    if (!G.stairs) {
      s += '<polygon class="tTriFast" points="0,' + top + ' ' + G.shift + ',' + top + ' 0,' + bot + '"/>';
      s += '<polygon class="tTriDrift" points="' + W + ',' + bot + ' ' + (W - G.shift) + ',' + bot + ' ' + W + ',' + top + '"/>';
    }
    G.lanes.forEach(function (ln, j) {
      var pts;
      if (G.stairs) {
        var w = laneWin(j), y1 = heatToCy(w[1]) - G.ch / 2 - GAP, y2 = heatToCy(w[0]) + G.ch / 2 + GAP, x1 = j * G.Lw + 2, x2 = (j + 1) * G.Lw - 2;
        pts = x1 + ',' + y1 + ' ' + x2 + ',' + y1 + ' ' + x2 + ',' + y2 + ' ' + x1 + ',' + y2;
      } else {
        var a = j * G.Lw, b = (j + 1) * G.Lw;
        pts = a + ',' + bot + ' ' + b + ',' + bot + ' ' + (b + G.shift) + ',' + top + ' ' + (a + G.shift) + ',' + top;
      }
      s += '<polygon class="tRib" data-lane="' + j + '" points="' + pts + '" fill="' + esc(ln.s.color) + '" stroke="' + esc(ln.s.color) + '"/>';
    });
    s += '<g class="tGrid">';
    [25, 50, 75].forEach(function (hv) {
      var y = heatToCy(hv);
      s += '<line x1="0" x2="' + W + '" y1="' + y + '" y2="' + y + '"/><text text-anchor="end" x="' + (W - 8) + '" y="' + (y - 4) + '">' + (hv === 25 ? 'COOL ' : hv === 50 ? 'WARM ' : 'HOT ') + hv + '</text>';
    });
    s += '</g>';
    if (G.lanes.length) {
      var d = '';
      G.lanes.forEach(function (ln, j) {
        var e = baseline(ln.idx), w = laneWin(j), cy = heatToCy(clamp(e, w[0], w[1]));
        d += (j ? 'L' : 'M') + laneCx(j, cy).toFixed(1) + ',' + cy.toFixed(1);
      });
      if (G.lanes.length > 1) s += '<path class="tSpine" d="' + d + '" marker-end="url(#tArr)"/>';
      s += '<text class="tZone tZoneFast" x="10" y="' + (top + 20) + '">FAST TRACK \u2197</text>';
      s += '<text class="tZone tZoneDrift" text-anchor="end" x="' + (W - 10) + '" y="' + (bot - 12) + '">DRIFT ZONE \u2198</text>';
    }
    svgEl.innerHTML = s;
  }
  function tTarget(cx, cy) {
    var f = 1 - (cy - HEAD) / G.H;
    var j = clamp(Math.floor((cx - f * G.shift) / G.Lw), 0, G.n - 1), w = laneWin(j);
    return { j: j, si: G.lanes[j].idx, heat: clamp(Math.round(cyToHeat(cy)), w[0], w[1]) };
  }
  function tDown(e) {
    if (e.button > 0) return;
    var el = e.currentTarget, l = byId(el.dataset.id); if (!l || !G || !G.lanes.length) return;
    var br = el.getBoundingClientRect();
    tdrag = { id: l.id, el: el, pid: e.pointerId, sx: e.clientX, sy: e.clientY, offX: e.clientX - (br.left + br.width / 2), offY: e.clientY - (br.top + br.height / 2), started: false, target: null };
    try { el.setPointerCapture(e.pointerId); } catch (err) {}
    el.addEventListener('pointermove', tMove); el.addEventListener('pointerup', tUp); el.addEventListener('pointercancel', tCancel);
  }
  function tMove(e) {
    if (!tdrag || e.pointerId !== tdrag.pid) return;
    if (!tdrag.started) {
      if (Math.abs(e.clientX - tdrag.sx) + Math.abs(e.clientY - tdrag.sy) < 6) return;
      tdrag.started = true; tdrag.el.classList.add('dragging');
    }
    e.preventDefault();
    var r = tBoard.getBoundingClientRect(), wr = tStage.getBoundingClientRect();
    if (e.clientX > wr.right - 40) tStage.scrollLeft += 14; else if (e.clientX < wr.left + 40) tStage.scrollLeft -= 14;
    var cx = clamp(e.clientX - r.left - tdrag.offX, G.cw / 2, G.W - G.cw / 2);
    var cy = clamp(e.clientY - r.top - tdrag.offY, HEAD + G.ch / 2, HEAD + G.H - G.ch / 2);
    var t = tTarget(cx, cy); tdrag.target = t;
    var ty = heatToCy(t.heat), tx = laneCx(t.j, ty);
    tdrag.el.style.transform = 'translate(' + (cx - G.cw / 2).toFixed(1) + 'px,' + (cy - G.ch / 2).toFixed(1) + 'px)';
    ghostEl.hidden = false; ghostEl.style.setProperty('--c', STAGES[t.si].color);
    ghostEl.style.width = G.cw + 'px'; ghostEl.style.height = G.ch + 'px';
    ghostEl.style.transform = 'translate(' + (tx - G.cw / 2).toFixed(1) + 'px,' + (ty - G.ch / 2).toFixed(1) + 'px)';
    var l = byId(tdrag.id), z = zoneOf({ si: t.si, heat: t.heat });
    hudEl.hidden = false;
    hudEl.textContent = STAGES[t.si].label + ' \u00b7 heat ' + t.heat + ' \u00b7 ' + z.label;
    hudEl.style.transform = 'translate(' + clamp(cx - 70, 4, Math.max(4, G.W - 240)).toFixed(1) + 'px,' + Math.max(2, cy - G.ch / 2 - 32).toFixed(1) + 'px)';
    svgEl.querySelectorAll('.tRib').forEach(function (p, i) { p.classList.toggle('hot', i === t.j); });
    if (l) l._drag = true;
  }
  function tEnd() {
    if (!tdrag) return;
    var el = tdrag.el;
    el.removeEventListener('pointermove', tMove); el.removeEventListener('pointerup', tUp); el.removeEventListener('pointercancel', tCancel);
    try { el.releasePointerCapture(tdrag.pid); } catch (err) {}
    el.classList.remove('dragging'); ghostEl.hidden = true; hudEl.hidden = true;
    svgEl.querySelectorAll('.tRib').forEach(function (p) { p.classList.remove('hot'); });
  }
  function tUp(e) {
    if (!tdrag || e.pointerId !== tdrag.pid) return;
    var d = tdrag, l = byId(d.id);
    tEnd(); tdrag = null;
    if (!l) return;
    if (!d.started) { select(l.id); return; }
    selected = l.id;
    try { sessionStorage.setItem(SEL_KEY, l.id); } catch (err) {}
    if (d.target && (d.target.si !== l.si || d.target.heat !== l.heat)) saveStageHeat(l, d.target.si, d.target.heat);
    else render();
  }
  function tCancel() { tEnd(); tdrag = null; render(); }
  function tKey(e) {
    var l = byId(e.currentTarget.dataset.id); if (!l) return;
    if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); select(l.id); }
  }
  document.addEventListener('touchmove', function (e) { if (tdrag && tdrag.started && e.cancelable) e.preventDefault(); }, { passive: false });

  /* ================= Tilty 3D: tilted orbit ================= */
  var t3Stage = $('t3Stage'), cv = $('t3cv'), ctx = cv.getContext('2d'), t3Cards = $('t3cards');
  var R_OUT = 340, R_IN = 106, CORE_R = 42, D_PERSP = 1800;
  // The middle of the orbit is the goal: a bright gold bullseye labeled with orbit_core_label (SOLD by default),
  // not the last stage's name or color. Stage names and colors elsewhere (Board columns, pills, rings) are unchanged.
  var CORE_LABEL = (typeof D.orbitCore === 'string' && D.orbitCore.trim() ? D.orbitCore.trim() : 'SOLD').toUpperCase();
  function disc(r) { ctx.beginPath(); circle(r, 0, 64); ctx.fill(); }
  function goalCore(pc, nCore, th, F, fz, br) {
    var gr = Math.max(4, CORE_R * K * 3.8 * br), g = ctx.createRadialGradient(pc.x, pc.y, 0, pc.x, pc.y, gr);
    g.addColorStop(0, 'rgba(255,196,46,' + (th.dark ? 0.7 : 0.62) + ')'); g.addColorStop(0.38, 'rgba(245,158,11,' + (th.dark ? 0.36 : 0.28) + ')'); g.addColorStop(1, 'rgba(245,158,11,0)');
    ctx.fillStyle = g; ctx.beginPath(); ctx.arc(pc.x, pc.y, gr, 0, 6.3); ctx.fill();
    ctx.fillStyle = '#b45309'; disc(CORE_R * 1.34);          // deep amber rim, so the target stands out on light backgrounds
    ctx.fillStyle = '#f59e0b'; disc(CORE_R * 1.22);
    ctx.fillStyle = '#fff3c4'; disc(CORE_R * 1.02);          // pale ring
    ctx.fillStyle = '#f59e0b'; disc(CORE_R * 0.86);
    var cg = ctx.createRadialGradient(pc.x, pc.y - 3, 1, pc.x, pc.y, Math.max(4, CORE_R * K * 0.72));
    cg.addColorStop(0, '#fffbe8'); cg.addColorStop(0.7, '#ffe28a'); cg.addColorStop(1, '#ffd257'); ctx.fillStyle = cg; disc(CORE_R * 0.7); // bright bullseye
    ctx.lineWidth = 1.5; ctx.strokeStyle = th.dark ? 'rgba(255,236,170,.9)' : 'rgba(146,64,14,.75)'; ctx.beginPath(); circle(CORE_R * 1.34, 0, 64); ctx.stroke();
    // label and count sit on the bright center, shrunk if a longer custom label needs it
    var maxW = Math.max(10, CORE_R * K * 1.2), fs = Math.max(8, 9.5 * fz);
    ctx.textAlign = 'center'; ctx.fillStyle = '#5a2d05';
    do { ctx.font = '800 ' + fs.toFixed(1) + 'px ' + F; if (ctx.measureText(CORE_LABEL).width <= maxW || fs <= 6) break; fs -= 0.5; } while (true);
    ctx.fillText(CORE_LABEL, pc.x, pc.y - 1);
    ctx.font = '800 ' + Math.max(8, 10.5 * fz).toFixed(1) + 'px ' + F; ctx.fillText(String(nCore), pc.x, pc.y + 11 * fz);
  }
  function ringR(i) { return N > 1 ? R_OUT - i * (R_OUT - R_IN) / (N - 1) : 220; }
  // Keep the gold SOLD bullseye readable: a card whose box would cover the core is nudged aside (left, right, up or down,
  // whichever is the shortest move), then nudged cards that land on each other are eased apart. Positions only; the data,
  // the angle of each card on its ring and the stems' anchor dots are unchanged. Each card remembers its last direction so it
  // does not flip sides from frame to frame while the orbit turns.
  function coreBox() {
    var R = CORE_R * 1.34 + 6, x0 = 1e9, y0 = 1e9, x1 = -1e9, y1 = -1e9;
    for (var i = 0; i < 48; i++) { var a = i / 48 * Math.PI * 2; P(Math.cos(a) * R, Math.sin(a) * R, 0); if (PR.x < x0) x0 = PR.x; if (PR.x > x1) x1 = PR.x; if (PR.y < y0) y0 = PR.y; if (PR.y > y1) y1 = PR.y; }
    return { x0: x0, y0: y0, x1: x1, y1: y1 };
  }
  function hits(b, k) { return b.x0 < k.x1 && b.x1 > k.x0 && b.y0 < k.y1 && b.y1 > k.y0; }
  function clearCore(vis, core, selId) {
    var i, j, list = [];
    vis.forEach(function (a) {
      var sel = a.l.id === selId, sc = a.p.s * a.cs * (sel ? 1.2 : 1);
      var hw = (a.hw || a.el.offsetWidth / 2) * sc + 3, hh = (a.el.offsetHeight / 2) * sc + 3;
      a.ox = 0; a.oy = 0; a.bw = hw; a.bh = hh; a.moved = false;
      list.push(a);
    });
    function box(a) { var x = a.p.x + a.ox, y = a.p.y + a.oy; return { x0: x - a.bw, y0: y - a.bh, x1: x + a.bw, y1: y + a.bh }; }
    list.forEach(function (a) {
      var b = box(a); if (!hits(b, core)) { a.avoid = ''; return; }
      var cand = { L: [core.x0 - b.x1, 0], R: [core.x1 - b.x0, 0], U: [0, core.y0 - b.y1], D: [0, core.y1 - b.y0] };
      var best = null, bc = 1e9;
      ['L', 'R', 'U', 'D'].forEach(function (d) { var c = Math.abs(cand[d][0] || cand[d][1]); if (c < bc) { bc = c; best = d; } });
      if (a.avoid && cand[a.avoid]) { var pc = Math.abs(cand[a.avoid][0] || cand[a.avoid][1]); if (pc <= bc * 1.6 + 6) best = a.avoid; }
      a.avoid = best; a.ox = cand[best][0]; a.oy = cand[best][1]; a.moved = true;
    });
    // eased apart: only pairs where at least one card was nudged off the core, so untouched layouts stay as they were
    for (var pass = 0; pass < 6; pass++) {
      var any = false;
      for (i = 0; i < list.length; i++) for (j = i + 1; j < list.length; j++) {
        var a = list[i], b2 = list[j]; if (!a.moved && !b2.moved) continue;
        var ra = box(a), rb = box(b2); if (!hits(ra, rb)) continue;
        var ox = Math.min(ra.x1, rb.x1) - Math.max(ra.x0, rb.x0) + 4, oy = Math.min(ra.y1, rb.y1) - Math.max(ra.y0, rb.y0) + 4;
        var ax = a.p.x + a.ox, bx = b2.p.x + b2.ox, ay = a.p.y + a.oy, by = b2.p.y + b2.oy;
        if (ox < oy) { var sx = ax <= bx ? -1 : 1; if (a.moved && b2.moved) { a.ox += sx * ox / 2; b2.ox -= sx * ox / 2; } else if (a.moved) a.ox += sx * ox; else b2.ox -= sx * ox; }
        else { var sy = ay <= by ? -1 : 1; if (a.moved && b2.moved) { a.oy += sy * oy / 2; b2.oy -= sy * oy / 2; } else if (a.moved) a.oy += sy * oy; else b2.oy -= sy * oy; }
        a.moved = b2.moved = true; any = true;
      }
      // a nudged card must not be pushed back onto the core
      list.forEach(function (a) {
        if (!a.moved) return; var b = box(a); if (!hits(b, core)) return;
        var cand = [[core.x0 - b.x1, 0], [core.x1 - b.x0, 0], [0, core.y0 - b.y1], [0, core.y1 - b.y0]], best = cand[0];
        cand.forEach(function (c) { if (Math.abs(c[0] || c[1]) < Math.abs(best[0] || best[1])) best = c; });
        a.ox += best[0]; a.oy += best[1]; any = true;
      });
      if (!any) break;
    }
  }
  var BAND = N > 1 ? Math.min(17, (R_OUT - R_IN) / (N - 1) * 0.3) : 17;
  var PRESETS = { edge: { pitch: 14, roll: -6, yaw: -24 }, tilt: { pitch: 58, roll: -16, yaw: -24 }, top: { pitch: 90, roll: 0, yaw: -24 }, reset: { pitch: 14, roll: -6, yaw: -24, zoom: 1 } };
  var yaw0 = -24;
  try { var sy = sessionStorage.getItem(YAW_KEY); if (sy !== null && isFinite(+sy)) yaw0 = +sy; } catch (e) {}
  var cam = { yaw: yaw0 * DEG, pitch: tw.pitch * DEG, roll: tw.roll * DEG, zoom: 1 };
  var camT = { yaw: cam.yaw, pitch: cam.pitch, roll: cam.roll, zoom: 1 };
  var anim = {}, W3 = 0, H3 = 0, DPR = 1, K = 0.5, CX = 0, CY = 0, raf = 0, last = 0, TT = 0, velYaw = 0, pauseUntil = 0, hover = false;
  var reduceMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  function presetName() {
    var p = Math.round(tw.pitch), r = Math.round(tw.roll);
    if (p === 14 && r === -6) return 'edge';
    if (p === 58 && r === -16) return 'tilt';
    if (p === 90 && r === 0) return 'top';
    return '';
  }
  function angD(a, b) { return Math.atan2(Math.sin(b - a), Math.cos(b - a)); }
  function preset(name) {
    var p = PRESETS[name]; if (!p) return;
    tw.pitch = p.pitch; tw.roll = p.roll; saveTw();
    camT.pitch = p.pitch * DEG; camT.roll = p.roll * DEG;
    camT.yaw = cam.yaw + angD(cam.yaw, p.yaw * DEG); if (p.zoom) camT.zoom = p.zoom; velYaw = 0;
    syncTweak();
  }
  function targetAngles() { // spread each stage's cards evenly round its ring
    var per = {};
    leads.forEach(function (l) { (per[l.si] = per[l.si] || []).push(l); });
    Object.keys(per).forEach(function (si) {
      per[si].sort(function (a, b) { return a.id < b.id ? -1 : 1; });
      per[si].forEach(function (l, k) { l.ang = (+si * 41 + k * 360 / per[si].length + 18) * DEG; });
    });
  }
  function t3Refresh() {
    targetAngles();
    t3Stage.classList.toggle('orbs', tw.cardStyle === 'orbs');
    var seen = {};
    leads.forEach(function (l) {
      var a = anim[l.id];
      if (!a) {
        var el = document.createElement('div');
        el.className = 't3card'; el.tabIndex = 0; el.setAttribute('role', 'button'); el.dataset.id = l.id;
        el.innerHTML = '<div class="nm"><i class="dot"></i><span></span></div><div class="sub"><span class="hv"></span><span class="due"></span></div><div class="hb"><b></b></div><span class="selTag">Selected</span>';
        el.addEventListener('keydown', function (e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); select(l.id); } });
        el.addEventListener('pointerenter', function (e) { if (e.pointerType === 'mouse') hover = true; });
        el.addEventListener('pointerleave', function () { hover = false; });
        t3Cards.appendChild(el);
        a = anim[l.id] = { el: el, vr: ringR(l.si), vh: l.heat, vo: 1, va: l.ang };
      }
      seen[l.id] = 1;
      var st = STAGES[l.si], f = dueText(l, tw.dateFmt), el2 = a.el;
      el2.style.setProperty('--c', st.color); el2.style.setProperty('--hc', heatColor(l.heat));
      el2.querySelector('.nm span').textContent = l.name || 'Unnamed';
      el2.querySelector('.hv').textContent = '\u25b2 ' + l.heat;
      var du = el2.querySelector('.due'); du.textContent = f.text; du.className = 'due ' + f.cls;
      var b = el2.querySelector('.hb b'); b.style.width = l.heat + '%'; b.style.background = heatColor(l.heat);
      el2.classList.toggle('sel', l.id === selected);
      el2.classList.toggle('urgent', !!l.urgent);
      el2.title = (l.name || '') + (l.company ? ' \u00b7 ' + l.company : '') + ' \u00b7 ' + st.label + ' \u00b7 heat ' + l.heat;
      el2.setAttribute('aria-label', (l.name || 'Unnamed') + ', ' + st.label + ', heat ' + l.heat + (f.text ? ', ' + f.text : ''));
    });
    Object.keys(anim).forEach(function (id) { if (!seen[id]) { anim[id].el.remove(); delete anim[id]; } });
    t3Resize();
  }
  function t3Resize() {
    var r = t3Stage.getBoundingClientRect();
    W3 = Math.max(200, Math.round(r.width)); H3 = Math.max(200, Math.round(r.height)); DPR = Math.min(2.5, window.devicePixelRatio || 1);
    cv.width = Math.round(W3 * DPR); cv.height = Math.round(H3 * DPR);
  }
  var c1, s1, c2, s2, c3, s3, PR = { x: 0, y: 0, s: 1, w: 0 };
  function setCam() { c1 = Math.cos(cam.yaw); s1 = Math.sin(cam.yaw); c2 = Math.cos(cam.pitch); s2 = Math.sin(cam.pitch); c3 = Math.cos(cam.roll); s3 = Math.sin(cam.roll); }
  function P(x, y, z, o) {
    o = o || PR;
    var x1 = x * c1 - y * s1, y1 = x * s1 + y * c1;
    var u = x1, v = y1 * s2 + z * c2, w = y1 * c2 - z * s2;
    var u2 = u * c3 - v * s3, v2 = u * s3 + v * c3, s = D_PERSP / (D_PERSP + w);
    o.x = CX + u2 * s * K; o.y = CY - v2 * s * K; o.s = s; o.w = w; return o;
  }
  function circle(r, z, n) { for (var i = 0; i <= n; i++) { var a = i / n * Math.PI * 2; P(Math.cos(a) * r, Math.sin(a) * r, z); if (i === 0) ctx.moveTo(PR.x, PR.y); else ctx.lineTo(PR.x, PR.y); } }
  function ringPath(cx, cy, r, z) { ctx.beginPath(); for (var i = 0; i <= 28; i++) { var a = i / 28 * Math.PI * 2; P(cx + Math.cos(a) * r, cy + Math.sin(a) * r, z); if (i) ctx.lineTo(PR.x, PR.y); else ctx.moveTo(PR.x, PR.y); } }
  function topPoint(r, z, bottom) {
    var best = null, bv = bottom ? -1e9 : 1e9;
    for (var i = 0; i < 72; i++) { var a = i / 72 * Math.PI * 2; P(Math.cos(a) * r, Math.sin(a) * r, z); if (bottom ? PR.y > bv : PR.y < bv) { bv = PR.y; best = { x: PR.x, y: PR.y }; } }
    return best;
  }
  function rrect(x, y, w, h, r) { ctx.beginPath(); if (ctx.roundRect) ctx.roundRect(x, y, w, h, r); else ctx.rect(x, y, w, h); }
  function font() { return getComputedStyle(wrapEl).fontFamily || 'sans-serif'; }

  function t3Start() { if (!raf) { last = performance.now(); t3Refresh(); raf = requestAnimationFrame(frame); } }
  function t3Stop() { if (raf) { cancelAnimationFrame(raf); raf = 0; } }
  function frame(now) {
    raf = requestAnimationFrame(frame);
    if (document.hidden || currentView() !== 'tilty3d') { last = now; return; }
    var dt = Math.min(0.05, Math.max(0.001, (now - last) / 1000)); last = now; TT += dt;
    if (tw.auto && !reduceMotion && !t3drag && now > pauseUntil && !hover && !ptrs.size) { var ad = (+tw.speed || 0) * DEG * dt; cam.yaw += ad; camT.yaw += ad; }
    if (!t3drag && Math.abs(velYaw) > 0.002) { var a2 = velYaw * dt; cam.yaw += a2; camT.yaw += a2; velYaw *= Math.exp(-dt * 3.2); } else if (!t3drag) velYaw = 0;
    var kk = 1 - Math.exp(-dt * 9);
    cam.yaw += (camT.yaw - cam.yaw) * kk; cam.pitch += (camT.pitch - cam.pitch) * kk; cam.roll += (camT.roll - cam.roll) * kk; cam.zoom += (camT.zoom - cam.zoom) * kk;
    setCam();
    var zs = clamp(+tw.zs || 120, 0, 240);
    var vh = R_OUT * 0.97 * Math.sin(cam.pitch) + zs * 0.42 * Math.cos(cam.pitch) + 30 + zs * 0.12;
    K = Math.min((H3 - 64) / (2 * vh), W3 / (2 * 410)) * cam.zoom; CX = W3 / 2; CY = H3 / 2 + 8;
    var th = THEMES[tw.theme] || THEMES.light, hid = hiddenMap(), due = dueOnly(), F = font();
    var hasSel = !!(selected && anim[selected] && !hid[STAGES[byId(selected).si].id]);
    var ke = 1 - Math.exp(-dt * 6.5), cs0 = (W3 < 700 ? 0.74 : 0.9) * (0.72 + 0.28 * cam.zoom), vis = [];
    leads.forEach(function (l) {
      var a = anim[l.id]; if (!a) return;
      var off = !!hid[STAGES[l.si].id], dl = isDue(l);
      a.vr += (ringR(l.si) - a.vr) * ke; a.vh += (l.heat - a.vh) * ke; a.va += angD(a.va, l.ang) * ke;
      a.vo += ((off ? 0 : (due && !dl ? 0.2 : 1)) - a.vo) * (1 - Math.exp(-dt * 9));
      var dim = due && !dl && !off;
      if (dim !== a.dim) { a.dim = dim; a.el.classList.toggle('dim', dim); }
      if (a.vo < 0.03 && off) { if (!a.off) { a.off = true; a.el.classList.add('off'); } return; }
      if (a.off) { a.off = false; a.el.classList.remove('off'); }
      a.wx = Math.cos(a.va) * a.vr; a.wy = Math.sin(a.va) * a.vr; a.wz = (a.vh - 50) / 50 * zs;
      a.p = P(a.wx, a.wy, a.wz, {}); a.an = P(a.wx, a.wy, 0, {}); a.l = l; a.due = dl;
      vis.push(a);
    });
    ctx.setTransform(DPR, 0, 0, DPR, 0, 0); ctx.clearRect(0, 0, W3, H3);
    var R0 = R_OUT;
    P(0, 0, 0); var pc = { x: PR.x, y: PR.y };
    ctx.beginPath(); circle(R0 + 34, 0, 96);
    var pg = ctx.createRadialGradient(pc.x, pc.y, 4, pc.x, pc.y, Math.max(8, (R0 + 34) * K * 1.1));
    pg.addColorStop(0, 'rgba(245,158,11,' + (th.dark ? 0.18 : 0.12) + ')'); pg.addColorStop(1, th.plane); ctx.fillStyle = pg; ctx.fill();
    ctx.strokeStyle = th.grid; ctx.lineWidth = 1; ctx.stroke();
    ctx.beginPath();
    for (var i = 0; i < 16; i++) { var an = i / 16 * Math.PI * 2; P(Math.cos(an) * CORE_R, Math.sin(an) * CORE_R, 0); ctx.moveTo(PR.x, PR.y); P(Math.cos(an) * (R0 + 34), Math.sin(an) * (R0 + 34), 0); ctx.lineTo(PR.x, PR.y); }
    ctx.strokeStyle = th.grid; ctx.stroke();
    if (zs > 20) {
      ctx.setLineDash([3, 7]); ctx.lineWidth = 1;
      ctx.beginPath(); circle(R0 + 10, zs, 96); ctx.strokeStyle = 'rgba(245,158,11,' + (th.dark ? 0.3 : 0.45) + ')'; ctx.stroke();
      ctx.beginPath(); circle(R0 + 10, -zs, 96); ctx.strokeStyle = 'rgba(91,155,255,' + (th.dark ? 0.3 : 0.45) + ')'; ctx.stroke(); ctx.setLineDash([]);
      ctx.font = '700 10px ' + F; ctx.textAlign = 'center';
      var hi = topPoint(R0 + 10, zs, false), lo = topPoint(R0 + 10, -zs, true);
      ctx.fillStyle = th.dark ? '#f5b53c' : '#b45309'; ctx.fillText('HOT \u00b7 HIGH ORBIT \u2191', hi.x, hi.y - 7);
      ctx.fillStyle = th.dark ? '#7db0ff' : '#1d4ed8'; ctx.fillText('COLD \u00b7 DRIFT ZONE \u2193', lo.x, lo.y + 15);
    }
    STAGES.forEach(function (st, si) {
      var al = hid[st.id] ? 0.22 : 1, r = ringR(si);
      ctx.beginPath(); circle(r + BAND, 0, 120); circle(r - BAND, 0, 120); ctx.fillStyle = rgba(st.color, (th.dark ? 0.1 : 0.13) * al); ctx.fill('evenodd');
      ctx.beginPath(); circle(r, 0, 120); ctx.lineWidth = 7; ctx.strokeStyle = rgba(st.color, 0.12 * al); ctx.stroke();
      ctx.lineWidth = 2; ctx.strokeStyle = rgba(st.color, 0.88 * al); ctx.stroke();
    });
    // the goal: a bright gold SOLD bullseye at the center, where the rings spiral in
    var nCore = 0; leads.forEach(function (l) { if (l.si === LAST) nCore++; });
    var br = 0.85 + 0.15 * Math.sin(TT * 1.8);
    goalCore(pc, nCore, th, F, Math.min(1.4, K * 2), br);
    ctx.font = '800 10.5px ' + F;
    var placed = []; // stage labels at the top of each ring, nudged upward (with a leader line) so they never overlap
    STAGES.slice().reverse().forEach(function (st, ri) {
      var si = LAST - ri;
      if (si === LAST) return;
      var tp = topPoint(ringR(si), 0, false), txt = st.label.toUpperCase(), w = ctx.measureText(txt).width + 12, y = tp.y;
      for (var guard = 0; guard < 40; guard++) {
        var hit = placed.some(function (q) { return Math.abs(q.x - tp.x) < (q.w + w) / 2 + 4 && Math.abs(q.y - y) < 19; });
        if (!hit) break; y -= 6;
      }
      placed.push({ x: tp.x, y: y, w: w });
      ctx.globalAlpha = hid[st.id] ? 0.3 : 1;
      if (tp.y - y > 2) { ctx.beginPath(); ctx.moveTo(tp.x, tp.y); ctx.lineTo(tp.x, y + 8); ctx.strokeStyle = rgba(st.color, 0.7); ctx.lineWidth = 1; ctx.stroke(); }
      ctx.fillStyle = th.pill; rrect(tp.x - w / 2, y - 9, w, 17, 8); ctx.fill();
      ctx.strokeStyle = rgba(st.color, 0.85); ctx.lineWidth = 1; ctx.stroke(); ctx.fillStyle = th.dark ? '#fff' : st.color; ctx.fillText(txt, tp.x, y + 3.5); ctx.globalAlpha = 1;
    });
    var pulse = 0.5 + 0.5 * Math.sin(TT * 3.2);
    vis.forEach(function (a) { a.cs = cs0; });
    clearCore(vis, coreBox(), selected);
    var drawOrder = vis.filter(function (a) { return a.l.id !== selected; }).concat(vis.filter(function (a) { return a.l.id === selected; })); // selected drawn on top
    drawOrder.forEach(function (a) {
      var st = STAGES[a.l.si], sel = a.l.id === selected, cold = a.wz < -1;
      ctx.globalAlpha = a.vo * (a.dim ? 0.5 : 1);
      ringPath(a.wx, a.wy, 13, 0); ctx.fillStyle = 'rgba(0,0,0,' + (th.dark ? 0.4 : 0.2) + ')'; ctx.fill();
      if (Math.abs(a.wz) > 1) {
        ctx.beginPath(); ctx.moveTo(a.an.x, a.an.y); ctx.lineTo(a.p.x + a.ox, a.p.y + a.oy);
        ctx.lineWidth = sel ? 14 : 4; ctx.strokeStyle = rgba(st.color, sel ? 0.3 : 0.14); ctx.lineCap = 'round'; ctx.stroke();
        if (cold && !sel) ctx.setLineDash([4, 5]);
        ctx.lineWidth = sel ? 6 : 1.6; ctx.strokeStyle = sel ? st.color : (cold ? 'rgba(91,140,230,.85)' : rgba(st.color, 0.95)); ctx.stroke(); ctx.setLineDash([]);
        if (sel) { ctx.beginPath(); ctx.moveTo(a.an.x, a.an.y); ctx.lineTo(a.p.x + a.ox, a.p.y + a.oy); ctx.lineWidth = 1.8; ctx.strokeStyle = th.dark ? '#ffffff' : 'rgba(255,255,255,.9)'; ctx.stroke(); }
      }
      ctx.beginPath(); ctx.arc(a.an.x, a.an.y, sel ? 7 : 3.4, 0, 6.3); ctx.fillStyle = st.color; ctx.fill();
      ctx.lineWidth = sel ? 2.5 : 1.5; ctx.strokeStyle = th.dark ? 'rgba(255,255,255,.85)' : (sel ? '#ffffff' : 'rgba(0,0,0,.45)'); ctx.stroke();
      if (sel) { // bold double target ring round the anchor on its orbital ring
        ringPath(a.wx, a.wy, 15, 0); ctx.lineWidth = 3.5; ctx.strokeStyle = st.color; ctx.stroke();
        ringPath(a.wx, a.wy, 25, 0); ctx.lineWidth = 3; ctx.strokeStyle = th.dark ? '#ffffff' : '#111827'; ctx.stroke();
      }
      if (a.due) {
        var ov = fuState(a.l) === 'overdue', col = ov ? '#ef4444' : '#f59e0b', big = due ? 1.5 : 1;
        for (var k = 0; k < 2; k++) {
          var ph = (pulse + k * 0.5) % 1;
          ringPath(a.wx, a.wy, (15 + 16 * ph) * big, 0);
          ctx.lineWidth = due ? 3 : 2; ctx.strokeStyle = rgba(col, (due ? 0.95 : 0.8) * (1 - ph * 0.8)); ctx.stroke();
        }
      }
      ctx.globalAlpha = 1;
    });
    vis.forEach(function (a) {
      var p = a.p, sel = a.l.id === selected, dn = clamp((p.w + 360) / 720, 0, 1);
      var op = a.vo * (1 - 0.42 * dn * (sel ? 0.3 : 1)), sc = p.s * cs0 * (sel ? 1.2 : 1);
      if (hasSel && !sel && !a.dim) op *= 0.72; // the chosen customer pops off the orbit
      if (sel) op = Math.max(op, a.vo);
      a.el.style.transform = 'translate3d(' + (p.x + a.ox).toFixed(1) + 'px,' + (p.y + a.oy).toFixed(1) + 'px,0) translate(-50%,-50%) scale(' + sc.toFixed(3) + ')';
      a.el.style.opacity = op.toFixed(3);
      a.el.dataset.boost = sel ? '1.2' : '1'; // selected cards are drawn 1.2x on top of their perspective scale
      a.el.style.zIndex = sel ? '9999' : String(Math.round(3000 - p.w * 2));
      a.el.style.pointerEvents = a.vo < 0.15 ? 'none' : 'auto';
    });
  }
  // pointer: drag = spin and tilt, pinch = zoom, tap a card = select
  var ptrs = new Map(), dragInfo = null, pinch0 = 0, zoom0 = 1;
  t3Stage.addEventListener('pointerdown', function (e) {
    if (e.target.closest('.t3zoom')) return;
    ptrs.set(e.pointerId, { x: e.clientX, y: e.clientY });
    try { t3Stage.setPointerCapture(e.pointerId); } catch (err) {}
    if (ptrs.size === 1) { var c = e.target.closest('.t3card'); dragInfo = { id: e.pointerId, x0: e.clientX, y0: e.clientY, lx: e.clientX, ly: e.clientY, moved: false, card: c, lt: performance.now() }; velYaw = 0; }
    else if (ptrs.size === 2) { var v = Array.from(ptrs.values()); pinch0 = Math.hypot(v[0].x - v[1].x, v[0].y - v[1].y); zoom0 = camT.zoom; if (dragInfo) dragInfo.moved = true; }
    pauseUntil = performance.now() + 2500;
  });
  t3Stage.addEventListener('pointermove', function (e) {
    if (!ptrs.has(e.pointerId)) return;
    ptrs.set(e.pointerId, { x: e.clientX, y: e.clientY });
    if (ptrs.size >= 2) { var v = Array.from(ptrs.values()), d = Math.hypot(v[0].x - v[1].x, v[0].y - v[1].y); if (pinch0 > 0) camT.zoom = clamp(zoom0 * d / pinch0, 0.55, 3.2); return; }
    if (!dragInfo || dragInfo.id !== e.pointerId) return;
    var dx = e.clientX - dragInfo.lx, dy = e.clientY - dragInfo.ly;
    if (!dragInfo.moved && Math.hypot(e.clientX - dragInfo.x0, e.clientY - dragInfo.y0) > 6) { dragInfo.moved = true; t3drag = true; t3Stage.classList.add('dragging'); }
    if (dragInfo.moved) {
      var ya = dx * 0.4 * DEG; cam.yaw += ya; camT.yaw += ya;
      tw.pitch = clamp(tw.pitch + dy * 0.25, 8, 90); camT.pitch = cam.pitch = tw.pitch * DEG;
      var now = performance.now(), dtt = Math.max(1, now - dragInfo.lt); velYaw = 0.6 * velYaw + 0.4 * (ya / (dtt / 1000)); dragInfo.lt = now;
    }
    dragInfo.lx = e.clientX; dragInfo.ly = e.clientY; pauseUntil = performance.now() + 2500;
  });
  function t3EndPtr(e) {
    if (!ptrs.has(e.pointerId)) return;
    ptrs.delete(e.pointerId);
    if (dragInfo && dragInfo.id === e.pointerId) {
      if (!dragInfo.moved && dragInfo.card && e.type === 'pointerup') select(dragInfo.card.dataset.id);
      if (dragInfo.moved) { tw.pitch = Math.round(tw.pitch); saveTw(); syncTweak(); renderBar(); if (performance.now() - dragInfo.lt > 90) velYaw = 0; }
      dragInfo = null; t3drag = false; t3Stage.classList.remove('dragging');
    }
    if (ptrs.size < 2) pinch0 = 0;
    pauseUntil = performance.now() + 2500;
  }
  t3Stage.addEventListener('pointerup', t3EndPtr); t3Stage.addEventListener('pointercancel', t3EndPtr);
  t3Stage.addEventListener('wheel', function (e) { e.preventDefault(); camT.zoom = clamp(camT.zoom * Math.exp(-e.deltaY * 0.0012), 0.55, 3.2); }, { passive: false });
  $('t3zoomIn').addEventListener('click', function () { camT.zoom = clamp(camT.zoom * 1.25, 0.55, 3.2); });
  $('t3zoomOut').addEventListener('click', function () { camT.zoom = clamp(camT.zoom / 1.25, 0.55, 3.2); });
  window.addEventListener('pagehide', function () { try { sessionStorage.setItem(YAW_KEY, String(Math.round(cam.yaw / DEG) % 360)); } catch (e) {} });

  /* ---------- Tweak drawer ---------- */
  function optGroup(k, map) {
    return '<div class="opts">' + Object.keys(map).map(function (v) {
      var lab = typeof map[v] === 'string' ? map[v] : map[v].label;
      return '<button type="button" class="opt" data-k="' + k + '" data-v="' + v + '" aria-pressed="' + (String(tw[k]) === v) + '">' + esc(lab) + '</button>';
    }).join('') + '</div>';
  }
  function slider(k, label, min, max, step, unit) {
    return '<div class="slr"><label for="tw_' + k + '">' + label + ' <output id="out_' + k + '">' + tw[k] + unit + '</output></label><input type="range" id="tw_' + k + '" data-k="' + k + '" data-unit="' + unit + '" min="' + min + '" max="' + max + '" step="' + step + '" value="' + tw[k] + '"></div>';
  }
  function buildTweak() {
    $('tweakBody').innerHTML =
      '<div class="twGrid">' +
      '<section><h4>Background</h4>' + optGroup('theme', THEMES) + '<h4>Date display</h4>' + optGroup('dateFmt', DATEFMT) + '</section>' +
      '<section><h4>Tilty</h4>' + optGroup('mode', { slope: 'Momentum Slope', stairs: 'Diagonal Staircase' }) + slider('tilt', 'Diagonal tilt', 40, 160, 2, '%') + '</section>' +
      '<section><h4>Tilty 3D</h4>' + slider('pitch', '3D pitch', 8, 90, 1, '\u00b0') + slider('roll', '3D roll', -35, 35, 1, '\u00b0') +
        optGroup('auto', { 'true': 'Auto-orbit on', 'false': 'Auto-orbit off' }) + slider('speed', 'Orbit speed', 0, 30, 1, '\u00b0/s') +
        optGroup('cardStyle', { float: 'Floating Cards', orbs: 'Compact Orbs' }) + '</section>' +
      '</div><div class="twFoot"><button type="button" class="opt" id="twReset">Reset to defaults</button><span>Saved in this browser only.</span></div>';
  }
  function syncTweak() {
    var body = $('tweakBody'); if (!body || $('tweak').hidden) return;
    body.querySelectorAll('.opt[data-k]').forEach(function (b) { b.setAttribute('aria-pressed', String(String(tw[b.dataset.k]) === b.dataset.v)); });
    body.querySelectorAll('input[type=range]').forEach(function (r) { r.value = tw[r.dataset.k]; var o = $('out_' + r.dataset.k); if (o) o.textContent = tw[r.dataset.k] + r.dataset.unit; });
  }
  $('tweakBtn').addEventListener('click', function () {
    var t = $('tweak'); t.hidden = !t.hidden;
    if (!t.hidden) { buildTweak(); syncTweak(); }
    syncSeg(); render();
  });
  $('tweakBody').addEventListener('click', function (e) {
    if (e.target.id === 'twReset') {
      tw = Object.assign({}, DEFAULTS); saveTw(); preset('reset'); buildTweak(); syncTweak(); render(); return;
    }
    var b = e.target.closest('.opt[data-k]'); if (!b) return;
    var k = b.dataset.k, v = b.dataset.v;
    tw[k] = k === 'auto' ? v === 'true' : v; saveTw(); syncTweak(); render();
  });
  $('tweakBody').addEventListener('input', function (e) {
    var r = e.target.closest('input[type=range]'); if (!r) return;
    var k = r.dataset.k; tw[k] = +r.value; saveTw();
    var o = $('out_' + k); if (o) o.textContent = r.value + r.dataset.unit;
    if (k === 'pitch' || k === 'roll') { camT.pitch = tw.pitch * DEG; camT.roll = tw.roll * DEG; renderBar(); }
    if (k === 'tilt') render();
  });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !$('tweak').hidden) { $('tweak').hidden = true; syncSeg(); render(); } });

  var rT = 0;
  window.addEventListener('resize', function () { clearTimeout(rT); rT = setTimeout(function () { if (currentView() !== 'board') render(); }, 120); });

  // For tests and power users: a read-only peek at the view state.
  window.cbViews = {
    view: currentView, setView: setView, select: select,
    leads: function () { return leads.map(function (l) { return { id: l.id, name: l.name, stage: l.stage, heat: l.heat, heatSet: l.heatSet, urgent: l.urgent, followup: l.followup, note: l.note }; }); },
    stages: function () { return STAGES.map(function (s) { return s.id; }); },
    camera: function () { return { pitch: Math.round(camT.pitch / DEG), roll: Math.round(camT.roll / DEG), yaw: Math.round(camT.yaw / DEG), zoom: camT.zoom }; },
    tweaks: function () { return Object.assign({}, tw); }
  };

  syncSeg();
  if (currentView() !== 'board') setView(currentView());
})();
