/* Tilty 3D: the "Today" list. One tap on the Today button in the top bar opens a panel with who to
   contact today, in order: overdue follow-ups (oldest first), due today, urgent, hot leads going cold.
   The order and the reason chips are worked out on the server (src/today.php) and fetched from
   today.php, so the panel can refresh after a touch without reloading the page.
   Call uses a tel: link. "Log a touch" opens the same touch sheet as the Board (app.js).
   ?today=1 opens the panel straight away. */
(function () {
  'use strict';
  var btn = document.getElementById('todayBtn');
  var panel = document.getElementById('todayPanel');
  var shade = document.getElementById('todayShade');
  if (!btn || !panel || !shade) return;
  var list = document.getElementById('todayList');
  var empty = document.getElementById('todayEmpty');
  var countEl = document.getElementById('todayCount');
  var subEl = document.getElementById('todaySub');
  var badge = document.getElementById('todayN');
  var FU = window.CBFollowup;
  var isOpen = false, lastFocus = null, seq = 0, touched = {};

  function el(tag, cls, text) {
    var e = document.createElement(tag);
    if (cls) e.className = cls;
    if (text != null) e.textContent = String(text); // textContent: user text is never parsed as HTML
    return e;
  }
  function niceDate(s) {
    if (!FU || !FU.valid(s)) return s || '';
    return FU.nice(s);
  }

  function render(d) {
    var items = Array.isArray(d.items) ? d.items : [];
    list.textContent = '';
    items.forEach(function (it) {
      var id = String(it.id || '');
      var li = el('li', 'todayRow today-' + String(it.reason || '').replace(/[^a-z]/g, ''));
      li.dataset.id = id;
      var main = el('div', 'todayMain');
      var a = el('a', 'todayName', it.name || 'Unnamed');
      a.href = 'lead.php?id=' + encodeURIComponent(id);
      main.appendChild(a);
      if (it.company) main.appendChild(el('div', 'todayCo', it.company));
      var chip = el('span', 'todayChip', it.chip || '');
      if (it.title) chip.title = String(it.title);
      main.appendChild(chip);
      if (touched[id]) main.appendChild(el('span', 'todayDone', '\u2713 ' + touched[id] + ' logged'));
      li.appendChild(main);
      var acts = el('div', 'todayActs');
      var tel = String(it.tel || '').replace(/[^0-9+]/g, '');
      if (tel) {
        var call = el('a', 'todayCall', '');
        call.href = 'tel:' + tel;
        call.appendChild(el('i', '', '\u260e'));
        call.appendChild(document.createTextNode(' Call'));
        call.setAttribute('aria-label', 'Call ' + (it.name || ''));
        acts.appendChild(call);
      }
      var tb = el('button', 'todayTouch', '\u2713 Log a touch');
      tb.type = 'button';
      tb.dataset.todayTouch = id;
      tb.setAttribute('aria-label', 'Log a touch for ' + (it.name || ''));
      acts.appendChild(tb);
      li.appendChild(acts);
      list.appendChild(li);
    });
    var n = items.length;
    empty.hidden = n !== 0;
    list.hidden = n === 0;
    countEl.textContent = String(n);
    badge.textContent = String(n);
    btn.classList.toggle('hasItems', n > 0);
    btn.setAttribute('aria-label', 'Today: ' + n + (n === 1 ? ' to contact' : ' to contact'));
    subEl.textContent = (n === 0 ? 'All clear' : n + (n === 1 ? ' to contact' : ' to contact')) + (d.today ? ' \u00b7 ' + niceDate(d.today) : '');
  }

  function load() {
    var my = ++seq;
    return fetch('today.php', { credentials: 'same-origin', headers: { 'Accept': 'application/json' }, cache: 'no-store' })
      .then(function (r) { return r.json(); })
      .then(function (d) { if (my === seq && d && d.ok) render(d); return d; })
      .catch(function () { return null; });
  }

  function setUrl(open) {
    try {
      var u = new URL(location.href);
      if (open) u.searchParams.set('today', '1'); else u.searchParams.delete('today');
      history.replaceState(null, '', u.pathname + u.search + u.hash);
    } catch (e) {}
  }
  function open() {
    if (isOpen) return;
    isOpen = true;
    lastFocus = document.activeElement;
    shade.hidden = false;
    panel.hidden = false;
    btn.setAttribute('aria-expanded', 'true');
    document.body.classList.add('todayOpen');
    setUrl(true);
    load();
    setTimeout(function () { document.getElementById('todayClose').focus(); }, 50);
  }
  function close() {
    if (!isOpen) return;
    isOpen = false;
    panel.hidden = true;
    shade.hidden = true;
    btn.setAttribute('aria-expanded', 'false');
    document.body.classList.remove('todayOpen');
    setUrl(false);
    if (lastFocus && lastFocus.focus) { try { lastFocus.focus(); } catch (e) {} }
  }
  function touchOpen() {
    var s = document.getElementById('touchSheet');
    return !!(s && s.classList.contains('open'));
  }

  btn.addEventListener('click', function () { if (isOpen) close(); else open(); });
  document.getElementById('todayClose').addEventListener('click', close);
  shade.addEventListener('click', close);
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape' && isOpen && !touchOpen()) close();
  });

  list.addEventListener('click', function (e) {
    var b = e.target.closest('[data-today-touch]');
    if (!b) return;
    e.preventDefault();
    if (window.cbOpenTouch) window.cbOpenTouch(b.dataset.todayTouch);
  });

  // After a touch (or a follow-up change) anywhere on the page, refresh the list in place.
  document.addEventListener('cb:changed', function (e) {
    var d = e.detail || {};
    if (d.touch && d.id) {
      touched[d.id] = 'Touch';
    }
    load();
  });
  // Remember which kind was logged, for the small "Called logged" note on a row that stays.
  var sheet = document.getElementById('touchSheet');
  if (sheet) {
    sheet.addEventListener('click', function (e) {
      var k = e.target.closest('.touchKind');
      if (k) sheet.dataset.pick = k.textContent.trim();
    });
  }
  document.addEventListener('cb:changed', function (e) {
    var d = e.detail || {};
    if (d.touch && d.id && sheet && sheet.dataset.pick) touched[d.id] = sheet.dataset.pick;
  });

  window.cbToday = { open: open, close: close, reload: load, isOpen: function () { return isOpen; } };

  load(); // fill the count badge
  try { if (new URLSearchParams(location.search).get('today') === '1') open(); } catch (e) {}
})();
