(function () {
  'use strict';
  // Board: size the column area to the screen and keep the scroll position across reloads.
  var cols = document.getElementById('columns');
  if (cols) {
    cols.style.setProperty('--top', Math.max(0, Math.round(cols.getBoundingClientRect().top + window.scrollY)) + 'px');
    try {
      var saved = JSON.parse(sessionStorage.getItem('cbcrmScroll') || 'null');
      if (saved) { cols.scrollLeft = saved.x; cols.scrollTop = saved.y; sessionStorage.removeItem('cbcrmScroll'); }
    } catch (e) {}
    window.addEventListener('pagehide', function () {
      try { sessionStorage.setItem('cbcrmScroll', JSON.stringify({ x: cols.scrollLeft, y: cols.scrollTop })); } catch (e) {}
    });
  }
  var token = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';

  function post(body) {
    return fetch('save.php', {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-Token': token },
      body: JSON.stringify(body)
    }).then(function (r) { return r.json().catch(function () { return { ok: false }; }); })
      .then(function (d) { if (!d.ok && d.error) alert(d.error); return d; });
  }
  function toast() {
    var t = document.getElementById('toast');
    if (!t) return;
    t.style.display = 'block';
    setTimeout(function () { t.style.display = 'none'; }, 1300);
  }

  var sheet = document.getElementById('noteSheet');
  var shade = document.getElementById('shade');
  var current = null;

  function openNote(card) {
    current = card;
    document.getElementById('sheetName').textContent = card.dataset.name || '';
    document.getElementById('noteInput').value = card.dataset.note || '';
    shade.style.display = 'block';
    sheet.classList.add('open');
    setTimeout(function () { document.getElementById('noteInput').focus(); }, 150);
  }
  function closeNote() {
    if (!sheet) return;
    sheet.classList.remove('open');
    setTimeout(function () { shade.style.display = 'none'; }, 200);
    current = null;
  }

  document.addEventListener('click', function (e) {
    var el = e.target.closest('[data-action]');
    if (!el) return;
    var card = el.closest('.card');
    if (!card) return;
    var action = el.dataset.action;
    if (action === 'urgent') {
      e.preventDefault();
      post({ action: 'urgent', id: card.dataset.id }).then(function () { location.reload(); });
    } else if (action === 'note') {
      e.preventDefault();
      openNote(card);
    } else if (action === 'followup') {
      e.preventDefault();
      openFu(card);
    } else if (action === 'touch') {
      e.preventDefault();
      openTouch(card);
    }
  });

  document.addEventListener('change', function (e) {
    if (e.target.dataset.action !== 'status') return;
    var card = e.target.closest('.card');
    post({ action: 'status', id: card.dataset.id, status: e.target.value }).then(function () { location.reload(); });
  });

  if (sheet) {
    document.getElementById('noteCancel').addEventListener('click', closeNote);
    shade.addEventListener('click', function () { closeNote(); closeFu(); });
    document.getElementById('noteSave').addEventListener('click', function () {
      if (!current) return;
      var card = current;
      var note = document.getElementById('noteInput').value.trim();
      post({ action: 'note', id: card.dataset.id, note: note }).then(function (d) {
        if (!d.ok) { return; }
        card.dataset.note = note;
        document.dispatchEvent(new CustomEvent('cb:changed', { detail: { id: card.dataset.id, note: note } }));
        var text = card.querySelector('.noteText');
        text.textContent = note || 'Tap to add the next step.';
        card.querySelector('.cardTime').textContent = 'Just now';
        closeNote();
        toast();
      });
    });
  }


  // ---- Follow-ups: badge on each card, bottom sheet with one-tap presets, "Due" focus filter ----
  var FU = window.CBFollowup;
  var TODAY = window.CRM_TODAY || FU.localToday(); // the server's date in the CRM's time zone
  var DUE_KEY = 'cbcrmDueOnly';
  var fuSheet = document.getElementById('fuSheet');
  var fuCard = null;

  function dueOnly() { try { return localStorage.getItem(DUE_KEY) === '1'; } catch (e) { return false; } }
  function setDueOnly(on) { try { localStorage.setItem(DUE_KEY, on ? '1' : '0'); } catch (e) {} }

  /** Re-count the Due pill and apply or lift the Due filter on every card, column count and pill count. */
  function applyDue() {
    var on = dueOnly(), due = 0, overdue = 0, shown = 0;
    var perStage = {};
    document.querySelectorAll('.column .card').forEach(function (c) {
      var st = FU.state(c.dataset.followup || '', TODAY);
      var isDue = st === 'overdue' || st === 'today';
      if (isDue) due++;
      if (st === 'overdue') overdue++;
      var show = !on || isDue;
      c.classList.toggle('fuHidden', !show);
      if (show) { shown++; var s = c.dataset.stage; perStage[s] = (perStage[s] || 0) + 1; }
    });
    document.querySelectorAll('.column').forEach(function (col) {
      var n = perStage[col.dataset.stage] || 0;
      var count = col.querySelector('.count');
      if (count) count.textContent = String(n);
      var empty = col.querySelector('.colEmptyAll');
      if (empty) empty.hidden = on; // a truly empty column says "Nothing here"; under the filter it says "No follow-ups due"
      var none = col.querySelector('.colEmptyDue');
      if (none) none.hidden = !(on && n === 0);
    });
    document.querySelectorAll('.pill[data-toggle]').forEach(function (b) {
      var id = b.dataset.toggle, n = b.querySelector('.n');
      if (id === 'due') {
        b.setAttribute('aria-pressed', on ? 'true' : 'false');
        b.classList.toggle('hasOverdue', overdue > 0);
        if (n) n.textContent = String(due);
      } else if (n) {
        n.textContent = String(id === 'all' ? shown : (perStage[id] || 0));
      }
    });
  }

  function badgeFor(card, date) {
    var d = FU.describe(date, TODAY);
    var b = card.querySelector('.fuBadge');
    if (!b) return;
    b.className = 'fuBadge fu-' + (d.state || 'none');
    b.textContent = d.text;
    b.title = d.title;
    b.setAttribute('aria-label', 'Follow-up: ' + (d.state ? d.text + ' (' + d.title + ')' : 'none set') + '. Tap to change.');
  }

  function openFu(card) {
    fuCard = card;
    var cur = card.dataset.followup || '';
    document.getElementById('fuName').textContent = card.dataset.name || '';
    var d = FU.describe(cur, TODAY);
    document.getElementById('fuCurrent').textContent = d.state ? 'Now: ' + d.text + (d.state === 'today' ? '' : ' · ' + d.title) : 'No follow-up date yet.';
    document.getElementById('fuDate').value = FU.valid(cur) ? cur : '';
    var p = FU.presets(TODAY);
    fuSheet.querySelectorAll('.fuPreset').forEach(function (b) {
      var v = p[b.dataset.preset];
      if (v) b.querySelector('small').textContent = FU.nice(v);
    });
    shade.style.display = 'block';
    fuSheet.classList.add('open');
  }
  function closeFu() {
    if (!fuSheet) return;
    fuSheet.classList.remove('open');
    if (!sheet || !sheet.classList.contains('open')) setTimeout(function () { if (!fuSheet.classList.contains('open') && !(sheet && sheet.classList.contains('open'))) shade.style.display = 'none'; }, 200);
    fuCard = null;
  }
  function saveFu(date) {
    if (!fuCard) return;
    var card = fuCard;
    post({ action: 'followup', id: card.dataset.id, followup_at: date }).then(function (d) {
      if (!d.ok) return;
      card.dataset.followup = d.followup_at || '';
      badgeFor(card, card.dataset.followup);
      applyDue();
      document.dispatchEvent(new CustomEvent('cb:changed', { detail: { id: card.dataset.id, followup_at: card.dataset.followup } })); // keeps Tilty / Tilty 3D in sync
      closeFu();
      toast();
    });
  }
  if (fuSheet) {
    fuSheet.querySelectorAll('.fuPreset').forEach(function (b) {
      b.addEventListener('click', function () { saveFu(FU.presets(TODAY)[b.dataset.preset]); });
    });
    document.getElementById('fuSave').addEventListener('click', function () {
      var v = document.getElementById('fuDate').value;
      if (v === '') { closeFu(); return; } // nothing picked: use Clear to remove a date
      saveFu(v);
    });
    document.getElementById('fuCancel').addEventListener('click', closeFu);
  }
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') { closeFu(); closeNote(); }
  });

  // ---- Column visibility: top pill bar toggles (remembered per browser) ----
  var pills = document.getElementById('stagePills');
  var VIS_KEY = 'cbcrmHiddenColumns';
  function readHidden() {
    try { var v = JSON.parse(localStorage.getItem(VIS_KEY) || '[]'); return Array.isArray(v) ? v : []; } catch (e) { return []; }
  }
  function writeHidden(list) {
    try { localStorage.setItem(VIS_KEY, JSON.stringify(list)); } catch (e) {}
  }
  function applyHidden() {
    if (!pills || !cols) return;
    var all = Array.prototype.map.call(document.querySelectorAll('.column'), function (c) { return c.dataset.stage; });
    var hidden = readHidden().filter(function (id) { return all.indexOf(id) >= 0; });
    var visible = all.length - hidden.length;
    if (visible === 0) hidden = []; // never hide every column
    all.forEach(function (id) {
      var off = hidden.indexOf(id) >= 0;
      document.querySelectorAll('.column[data-stage="' + id + '"]').forEach(function (c) { c.classList.toggle('colHidden', off); c.setAttribute('aria-hidden', off ? 'true' : 'false'); });
      document.querySelectorAll('.pill[data-toggle="' + id + '"]').forEach(function (b) { b.setAttribute('aria-pressed', off ? 'false' : 'true'); });
    });
    var allBtn = pills.querySelector('.pillAll');
    if (allBtn) allBtn.setAttribute('aria-pressed', hidden.length === 0 ? 'true' : 'false');
    var grid = cols.querySelector('.colGrid');
    cols.style.setProperty('--n', String(all.length - hidden.length));
  }
  if (pills) {
    pills.addEventListener('click', function (e) {
      var b = e.target.closest('.pill');
      if (!b) return;
      var id = b.dataset.toggle;
      if (id === 'due') { setDueOnly(!dueOnly()); applyDue(); return; } // a card filter, separate from column show/hide
      var all = Array.prototype.map.call(document.querySelectorAll('.column'), function (c) { return c.dataset.stage; });
      if (id === 'all') { writeHidden([]); applyHidden(); return; }
      var hidden = readHidden();
      var i = hidden.indexOf(id);
      if (i >= 0) hidden.splice(i, 1);
      else if (all.length - hidden.length > 1) hidden.push(id); // keep at least one column
      writeHidden(hidden);
      applyHidden();
    });
    applyHidden();
  }
  if (pills) applyDue();
  // The Tilty views (views.js) move cards in the board markup, then ask for counts and columns to be redone.
  document.addEventListener('cb:refresh', function () { if (pills) { applyHidden(); applyDue(); } });

  // ---- Drag and drop cards between columns (mouse, pen and touch via Pointer Events) ----
  var drag = null;
  function isInteractive(el) { return !!el.closest('button,select,input,textarea,label,.actions a'); } // the note box is draggable too: a tap opens it, a drag moves the card
  function clearDrop() {
    document.querySelectorAll('.column.dropTarget').forEach(function (c) { c.classList.remove('dropTarget'); });
  }
  function columnAt(x, y) {
    var els = document.elementsFromPoint(x, y);
    for (var i = 0; i < els.length; i++) {
      var c = els[i].closest && els[i].closest('.column');
      if (c && !c.classList.contains('colHidden')) return c;
    }
    // Off to the side of a column but inside the board: use the nearest visible column horizontally.
    return null;
  }
  function startDrag(d) {
    d.active = true;
    d.ghost = d.card.cloneNode(true);
    d.ghost.classList.add('dragGhost');
    d.ghost.removeAttribute('id');
    d.ghost.style.width = d.rect.width + 'px';
    document.body.appendChild(d.ghost);
    d.card.classList.add('dragSource');
    document.body.classList.add('dragging');
    moveGhost(d.x, d.y);
    try { d.card.setPointerCapture(d.pointerId); } catch (e) {}
  }
  function moveGhost(x, y) {
    if (!drag || !drag.ghost) return;
    drag.ghost.style.transform = 'translate(' + (x - drag.dx) + 'px,' + (y - drag.dy - 14) + 'px)';
  }
  function autoScroll(x) {
    if (!cols) return;
    var r = cols.getBoundingClientRect();
    if (x < r.left + 40) cols.scrollLeft -= 12;
    else if (x > r.right - 40) cols.scrollLeft += 12;
  }
  function endDrag(commit, x, y) {
    if (!drag) return;
    var d = drag; drag = null;
    clearTimeout(d.holdTimer);
    if (!d.active) return;
    var target = commit ? columnAt(x, y) : null;
    if (d.ghost) d.ghost.remove();
    d.card.classList.remove('dragSource');
    document.body.classList.remove('dragging');
    clearDrop();
    if (target && target.dataset.stage && target.dataset.stage !== d.card.dataset.stage) {
      post({ action: 'status', id: d.card.dataset.id, status: target.dataset.stage }).then(function (r) { if (r.ok) location.reload(); });
    }
    // Swallow the click that follows a drag so the card does not open anything.
    var swallow = function (ev) { ev.stopPropagation(); ev.preventDefault(); document.removeEventListener('click', swallow, true); };
    document.addEventListener('click', swallow, true);
    setTimeout(function () { document.removeEventListener('click', swallow, true); }, 350);
  }
  if (cols) {
    cols.addEventListener('pointerdown', function (e) {
      var card = e.target.closest('.card');
      if (!card || isInteractive(e.target)) return;
      if (e.pointerType === 'mouse' && e.button !== 0) return;
      var rect = card.getBoundingClientRect();
      if (e.cancelable && e.pointerType === 'mouse') e.preventDefault(); // no text selection or native link drag while we drag the card
      drag = { card: card, pointerId: e.pointerId, type: e.pointerType, x0: e.clientX, y0: e.clientY, x: e.clientX, y: e.clientY,
               dx: e.clientX - rect.left, dy: e.clientY - rect.top, rect: rect, active: false, ghost: null };
      if (e.pointerType === 'touch') {
        drag.holdTimer = setTimeout(function () { if (drag && !drag.active) startDrag(drag); }, 300);
      }
    });
    document.addEventListener('pointermove', function (e) {
      if (!drag || e.pointerId !== drag.pointerId) return;
      drag.x = e.clientX; drag.y = e.clientY;
      var moved = Math.hypot(e.clientX - drag.x0, e.clientY - drag.y0);
      if (!drag.active) {
        if (drag.type === 'touch') {
          if (moved > 10) { clearTimeout(drag.holdTimer); drag = null; } // the finger is scrolling, not dragging
          return;
        }
        if (moved > 6) startDrag(drag); else return;
      }
      if (e.cancelable) e.preventDefault();
      moveGhost(e.clientX, e.clientY);
      autoScroll(e.clientX);
      clearDrop();
      var c = columnAt(e.clientX, e.clientY);
      if (c && c.dataset.stage !== drag.card.dataset.stage) c.classList.add('dropTarget');
    }, { passive: false });
    document.addEventListener('pointerup', function (e) { if (drag && e.pointerId === drag.pointerId) endDrag(true, e.clientX, e.clientY); });
    document.addEventListener('pointercancel', function (e) { if (drag && e.pointerId === drag.pointerId) endDrag(false, e.clientX, e.clientY); });
    document.addEventListener('touchmove', function (e) { if (drag && drag.active && e.cancelable) e.preventDefault(); }, { passive: false });
    document.addEventListener('contextmenu', function (e) { if (drag && drag.active) e.preventDefault(); });
    cols.addEventListener('dragstart', function (e) { if (e.target.closest('.card')) e.preventDefault(); });
  }

  // Gentle auto-refresh on the board so new texts show up; paused while editing.
  var secs = window.CRM_REFRESH || 0;
  if (secs > 0) {
    setInterval(function () {
      if (sheet && sheet.classList.contains('open')) return;
      if (fuSheet && fuSheet.classList.contains('open')) return;
      if (touchSheet && touchSheet.classList.contains('open')) return;
      if (drag && drag.active) return;
      if (window.cbViewsBusy && window.cbViewsBusy()) return; // someone is working in the Tilty / Tilty 3D view
      if (window.cbToday && window.cbToday.isOpen()) return; // the Today list is open
      if (document.activeElement && /INPUT|TEXTAREA|SELECT/.test(document.activeElement.tagName)) return;
      location.reload();
    }, secs * 1000);
  }

  // ---- Log a touch: pick Called / Emailed / Met / Texted, optional short note, then offer the next follow-up ----
  var touchSheet = document.getElementById('touchSheet');
  var touchCard = null, touchKind = '', touchId = '';
  function touchStep(n) {
    document.getElementById('touchStep1').hidden = n !== 1;
    document.getElementById('touchStep2').hidden = n !== 2;
  }
  function openTouch(card) {
    if (!touchSheet || !card) return;
    touchCard = card; touchId = card.dataset.id; touchKind = '';
    document.getElementById('touchName').textContent = card.dataset.name || '';
    document.getElementById('touchNote').value = '';
    touchSheet.querySelectorAll('.touchKind').forEach(function (b) { b.setAttribute('aria-pressed', 'false'); });
    document.getElementById('touchSave').disabled = true;
    touchStep(1);
    shade.style.display = 'block';
    touchSheet.classList.add('open');
  }
  function closeTouch() {
    if (!touchSheet) return;
    touchSheet.classList.remove('open');
    setTimeout(function () {
      var anyOpen = [sheet, fuSheet, touchSheet].some(function (x) { return x && x.classList.contains('open'); });
      if (!anyOpen) shade.style.display = 'none';
    }, 200);
    touchCard = null;
  }
  window.cbOpenTouch = function (id) { openTouch(document.getElementById('lead-' + id)); };
  if (touchSheet) {
    touchSheet.addEventListener('click', function (e) {
      var k = e.target.closest('.touchKind');
      if (k) {
        touchKind = k.dataset.kind;
        touchSheet.querySelectorAll('.touchKind').forEach(function (b) { b.setAttribute('aria-pressed', b === k ? 'true' : 'false'); });
        document.getElementById('touchSave').disabled = false;
        return;
      }
      var f = e.target.closest('[data-touchfu]');
      if (f) {
        var choice = f.dataset.touchfu, id = touchId;
        if (choice === 'keep') { closeTouch(); return; }
        var date = FU.presets(TODAY)[choice];
        post({ action: 'followup', id: id, followup_at: date }).then(function (d) {
          if (!d.ok) return;
          var card = document.getElementById('lead-' + id);
          if (card) { card.dataset.followup = d.followup_at || ''; if (typeof badgeFor === 'function') badgeFor(card, card.dataset.followup); }
          if (typeof applyDue === 'function') applyDue();
          document.dispatchEvent(new CustomEvent('cb:changed', { detail: { id: id, followup_at: d.followup_at || '' } }));
          closeTouch();
        });
      }
    });
    document.getElementById('touchCancel').addEventListener('click', closeTouch);
    document.getElementById('touchSave').addEventListener('click', function () {
      if (!touchCard || !touchKind) return;
      var id = touchId, card = touchCard;
      var note = document.getElementById('touchNote').value.trim();
      post({ action: 'touch', id: id, kind: touchKind, touch_note: note }).then(function (d) {
        if (!d.ok) return;
        card.classList.remove('urgent');
        var dot = card.querySelector('.urgentDot'); if (dot) dot.textContent = '\u26aa';
        var tm = card.querySelector('.cardTime'); if (tm) tm.textContent = 'Just now';
        document.dispatchEvent(new CustomEvent('cb:changed', { detail: { id: id, touch: true, heat: d.heat, heat_set: d.heat_set, urgent: false } }));
        var label = { called: 'Called', emailed: 'Emailed', met: 'Met', texted: 'Texted' }[touchKind] || 'Touch logged';
        document.getElementById('touchDone').textContent = label + ' logged';
        var cur = card.dataset.followup || '';
        var desc = FU.describe(cur, TODAY);
        document.getElementById('touchFuCurrent').textContent = desc.state ? 'Now: ' + desc.text : 'No follow-up date yet.';
        var pr = FU.presets(TODAY);
        touchSheet.querySelectorAll('[data-touchfu]').forEach(function (b) {
          var v = pr[b.dataset.touchfu];
          if (v) b.querySelector('small').textContent = FU.nice(v);
        });
        touchStep(2);
      });
    });
    shade.addEventListener('click', closeTouch);
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && touchSheet.classList.contains('open')) closeTouch(); });
  }
})();
