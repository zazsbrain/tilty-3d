/* Tilty 3D embed: a small, read-only, self-moving copy of the Tilty 3D orbit for an <iframe> on another page.
   No login, no cookies, no libraries, no interaction needed. Drawn on one <canvas> plus a few HTML cards.
   Loaded only by public/embed.php. Options (query string): theme=light|paper|slate|midnight, speed=0..15 (degrees/second),
   link=0 hides the "Open the live demo" pill.
   It pauses when the tab is hidden or the frame is scrolled out of view, stops moving for visitors who ask for reduced motion,
   caps the pixel ratio, and draws at 30 frames a second on touch devices. */
(function () {
  'use strict';
  var dataEl = document.getElementById('crmData'), stage = document.getElementById('stage'), cv = document.getElementById('cv'), cardsEl = document.getElementById('cards');
  if (!dataEl || !stage || !cv || !cv.getContext) return;
  var D; try { D = JSON.parse(dataEl.textContent || '{}'); } catch (e) { return; }
  var STAGES = Array.isArray(D.stages) ? D.stages : [];
  if (!STAGES.length) return;
  var ctx = cv.getContext('2d');
  var N = STAGES.length, LAST = N - 1, DEG = Math.PI / 180;
  var SIDX = {}; STAGES.forEach(function (s, i) { SIDX[s.id] = i; });
  var qs = new URLSearchParams(location.search);
  function clamp(v, a, b) { return Math.max(a, Math.min(b, v)); }
  function rgba(hex, a) {
    var h = String(hex || '#888888').replace('#', '');
    if (h.length === 3) h = h[0] + h[0] + h[1] + h[1] + h[2] + h[2];
    var n = parseInt(h, 16); if (isNaN(n)) n = 0x888888;
    return 'rgba(' + (n >> 16) + ',' + ((n >> 8) & 255) + ',' + (n & 255) + ',' + a + ')';
  }
  function heatColor(h) { return 'hsl(' + Math.round(212 - h * 1.95) + ',85%,52%)'; }
  function angD(a, b) { return Math.atan2(Math.sin(b - a), Math.cos(b - a)); }

  /* ---------- look: Clean Light, Edge-On Heat (same defaults as the app) ---------- */
  var THEMES = {
    light: { dark: 0, grid: 'rgba(30,50,80,.14)', plane: 'rgba(60,80,140,.06)', pill: 'rgba(255,255,255,.88)' },
    paper: { dark: 0, grid: 'rgba(90,70,30,.17)', plane: 'rgba(120,90,30,.06)', pill: 'rgba(251,245,230,.9)' },
    slate: { dark: 1, grid: 'rgba(190,210,235,.16)', plane: 'rgba(190,210,235,.06)', pill: 'rgba(28,37,48,.8)' },
    midnight: { dark: 1, grid: 'rgba(150,170,255,.14)', plane: 'rgba(110,130,255,.07)', pill: 'rgba(7,10,20,.78)' }
  };
  var themeName = THEMES[qs.get('theme')] ? qs.get('theme') : 'light', th = THEMES[themeName];
  document.documentElement.setAttribute('data-theme', themeName);
  var speed = qs.get('speed') !== null && isFinite(+qs.get('speed')) ? clamp(+qs.get('speed'), 0, 15) : 5;
  var PITCH = 14 * DEG, ROLL = -6 * DEG, YAW0 = -24 * DEG, ZS = 120;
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

  /* ---------- device budget ---------- */
  var narrow = Math.min(window.innerWidth, window.innerHeight) < 560;
  var coarse = !!(window.matchMedia && window.matchMedia('(pointer: coarse)').matches);
  var light = narrow || coarse;                       // phones and tablets: lighter drawing
  var DPR_CAP = light ? 1.5 : 2, MAX_PX = light ? 1.4e6 : 3e6, FRAME_MS = light ? 32 : 0, SEG = light ? 0.6 : 1; // pixel ratio, total canvas pixels, ms between drawn frames, ring detail
  var rmq = window.matchMedia ? window.matchMedia('(prefers-reduced-motion: reduce)') : null;
  var reduceMotion = !!(rmq && rmq.matches);

  /* ---------- data: only what the picture needs ---------- */
  var TODAY = D.today || '';
  function dayNum(s) { var p = String(s || '').split('-'); return p.length === 3 ? Date.UTC(+p[0], +p[1] - 1, +p[2]) / 864e5 : NaN; }
  var leads = (Array.isArray(D.leads) ? D.leads : []).map(function (l) {
    var n = dayNum(l.followup) - dayNum(TODAY);
    l.si = SIDX[l.stage] != null ? SIDX[l.stage] : 0;
    l.heat = clamp(+l.heat || 0, 0, 100);
    l.days = isFinite(n) ? n : null;
    l.isDue = l.days !== null && l.days <= 0;
    return l;
  });
  function dueText(l) { return l.days === null ? '' : l.days < 0 ? 'Overdue \u00b7 ' + (-l.days) + 'd' : l.days === 0 ? 'Due today' : 'In ' + l.days + 'd'; }
  var per = {};
  leads.forEach(function (l) { (per[l.si] = per[l.si] || []).push(l); });
  Object.keys(per).forEach(function (si) {
    per[si].sort(function (a, b) { return a.id < b.id ? -1 : 1; });
    per[si].forEach(function (l, k) { l.ang = (+si * 41 + k * 360 / per[si].length + 18) * DEG; });
  });
  // the card that is "selected" (bigger, bolder) walks through the leads that need attention
  var featured = leads.filter(function (l) { return l.isDue || l.urgent; });
  if (!featured.length) featured = leads.slice().sort(function (a, b) { return b.heat - a.heat; }).slice(0, 4);
  var selected = featured.length ? featured[0].id : '', selIdx = 0, selAt = 0;

  /* ---------- cards ---------- */
  var anim = {};
  stage.classList.toggle('orbs', narrow);
  leads.forEach(function (l) {
    var el = document.createElement('div'), st = STAGES[l.si];
    el.className = 't3card' + (l.urgent ? ' urgent' : '');
    el.innerHTML = '<div class="nm"><i class="dot"></i><span></span></div><div class="sub"><span class="hv"></span><span class="due"></span></div><div class="hb"><b></b></div><span class="selTag">Selected</span>';
    el.style.setProperty('--c', st.color); el.style.setProperty('--hc', heatColor(l.heat));
    el.querySelector('.nm span').textContent = l.name || 'Unnamed';
    el.querySelector('.hv').textContent = '\u25b2 ' + l.heat;
    var du = el.querySelector('.due'); du.textContent = dueText(l); du.className = 'due ' + (l.days !== null && l.days < 0 ? 'over' : l.days === 0 ? 'today' : '');
    var b = el.querySelector('.hb b'); b.style.width = l.heat + '%'; b.style.background = heatColor(l.heat);
    cardsEl.appendChild(el);
    anim[l.id] = { el: el, l: l, wx: Math.cos(l.ang) * ringR(l.si), wy: Math.sin(l.ang) * ringR(l.si), wz: (l.heat - 50) / 50 * ZS };
  });
  function setSelected(id) {
    selected = id;
    leads.forEach(function (l) { anim[l.id].el.classList.toggle('sel', l.id === id); });
  }
  setSelected(selected);

  /* ---------- camera and projection (the same maths as the app) ---------- */
  var W3 = 0, H3 = 0, DPR = 1, K = 0.5, CX = 0, CY = 0, TT = 0, yaw = YAW0;
  var c1, s1, c2, s2, c3, s3, PR = { x: 0, y: 0, s: 1, w: 0 };
  function setCam() { c1 = Math.cos(yaw); s1 = Math.sin(yaw); c2 = Math.cos(PITCH); s2 = Math.sin(PITCH); c3 = Math.cos(ROLL); s3 = Math.sin(ROLL); }
  function P(x, y, z, o) {
    o = o || PR;
    var x1 = x * c1 - y * s1, y1 = x * s1 + y * c1;
    var u = x1, v = y1 * s2 + z * c2, w = y1 * c2 - z * s2;
    var u2 = u * c3 - v * s3, v2 = u * s3 + v * c3, s = D_PERSP / (D_PERSP + w);
    o.x = CX + u2 * s * K; o.y = CY - v2 * s * K; o.s = s; o.w = w; return o;
  }
  function circle(r, z, n) { n = Math.max(12, Math.round(n * SEG)); for (var i = 0; i <= n; i++) { var a = i / n * Math.PI * 2; P(Math.cos(a) * r, Math.sin(a) * r, z); if (i === 0) ctx.moveTo(PR.x, PR.y); else ctx.lineTo(PR.x, PR.y); } }
  function ringPath(cx, cy, r, z) { ctx.beginPath(); for (var i = 0; i <= 20; i++) { var a = i / 20 * Math.PI * 2; P(cx + Math.cos(a) * r, cy + Math.sin(a) * r, z); if (i) ctx.lineTo(PR.x, PR.y); else ctx.moveTo(PR.x, PR.y); } }
  function topPoint(r, z, bottom) {
    var best = null, bv = bottom ? -1e9 : 1e9;
    for (var i = 0; i < 48; i++) { var a = i / 48 * Math.PI * 2; P(Math.cos(a) * r, Math.sin(a) * r, z); if (bottom ? PR.y > bv : PR.y < bv) { bv = PR.y; best = { x: PR.x, y: PR.y }; } }
    return best;
  }
  function rrect(x, y, w, h, r) { ctx.beginPath(); if (ctx.roundRect) ctx.roundRect(x, y, w, h, r); else ctx.rect(x, y, w, h); }
  var FONT = getComputedStyle(document.body).fontFamily || 'sans-serif';

  function resize() {
    var r = stage.getBoundingClientRect();
    W3 = Math.max(120, Math.round(r.width)); H3 = Math.max(120, Math.round(r.height)); DPR = Math.min(DPR_CAP, window.devicePixelRatio || 1, Math.sqrt(MAX_PX / (W3 * H3)));
    cv.width = Math.round(W3 * DPR); cv.height = Math.round(H3 * DPR);
    leads.forEach(function (l) { var a = anim[l.id]; a.hw = a.el.offsetWidth / 2; a.hh = a.el.offsetHeight / 2; });
    draw(0);
  }

  function draw(dt) {
    TT += dt;
    if (speed && !reduceMotion) yaw += speed * DEG * dt;
    setCam();
    var vh = R_OUT * 0.97 * Math.sin(PITCH) + ZS * 0.42 * Math.cos(PITCH) + 30 + ZS * 0.12;
    K = Math.min((H3 - 56) / (2 * vh), W3 / (2 * (W3 < 560 ? 520 : 410))); CX = W3 / 2; CY = H3 / 2 + 2;
    var F = FONT, R0 = R_OUT, i, vis = [];
    leads.forEach(function (l) {
      var a = anim[l.id]; a.p = P(a.wx, a.wy, a.wz, {}); a.an = P(a.wx, a.wy, 0, {}); vis.push(a);
    });
    ctx.setTransform(DPR, 0, 0, DPR, 0, 0); ctx.clearRect(0, 0, W3, H3);
    P(0, 0, 0); var pc = { x: PR.x, y: PR.y };
    ctx.beginPath(); circle(R0 + 34, 0, 96);
    var pg = ctx.createRadialGradient(pc.x, pc.y, 4, pc.x, pc.y, Math.max(8, (R0 + 34) * K * 1.1));
    pg.addColorStop(0, 'rgba(245,158,11,' + (th.dark ? 0.18 : 0.12) + ')'); pg.addColorStop(1, th.plane); ctx.fillStyle = pg; ctx.fill();
    ctx.strokeStyle = th.grid; ctx.lineWidth = 1; ctx.stroke();
    ctx.beginPath();
    for (i = 0; i < 16; i++) { var an = i / 16 * Math.PI * 2; P(Math.cos(an) * CORE_R, Math.sin(an) * CORE_R, 0); ctx.moveTo(PR.x, PR.y); P(Math.cos(an) * (R0 + 34), Math.sin(an) * (R0 + 34), 0); ctx.lineTo(PR.x, PR.y); }
    ctx.strokeStyle = th.grid; ctx.stroke();
    ctx.setLineDash([3, 7]); ctx.lineWidth = 1;
    ctx.beginPath(); circle(R0 + 10, ZS, 96); ctx.strokeStyle = 'rgba(245,158,11,' + (th.dark ? 0.3 : 0.45) + ')'; ctx.stroke();
    ctx.beginPath(); circle(R0 + 10, -ZS, 96); ctx.strokeStyle = 'rgba(91,155,255,' + (th.dark ? 0.3 : 0.45) + ')'; ctx.stroke(); ctx.setLineDash([]);
    ctx.font = '700 10px ' + F; ctx.textAlign = 'center';
    var hi = topPoint(R0 + 10, ZS, false), lo = topPoint(R0 + 10, -ZS, true);
    ctx.fillStyle = th.dark ? '#f5b53c' : '#b45309'; ctx.fillText('HOT \u00b7 HIGH ORBIT \u2191', hi.x, hi.y - 7);
    ctx.fillStyle = th.dark ? '#7db0ff' : '#1d4ed8'; ctx.fillText('COLD \u00b7 DRIFT ZONE \u2193', lo.x, lo.y + 15);
    STAGES.forEach(function (st, si) {
      var r = ringR(si);
      ctx.beginPath(); circle(r + BAND, 0, 120); circle(r - BAND, 0, 120); ctx.fillStyle = rgba(st.color, th.dark ? 0.1 : 0.13); ctx.fill('evenodd');
      ctx.beginPath(); circle(r, 0, 120); ctx.lineWidth = 7; ctx.strokeStyle = rgba(st.color, 0.12); ctx.stroke();
      ctx.lineWidth = 2; ctx.strokeStyle = rgba(st.color, 0.88); ctx.stroke();
    });
    // the goal: a bright gold SOLD bullseye at the center, where the rings spiral in
    var nCore = 0; leads.forEach(function (l) { if (l.si === LAST) nCore++; });
    var br = 0.85 + 0.15 * Math.sin(TT * 1.8);
    goalCore(pc, nCore, th, F, Math.min(1.4, K * 2), br);
    ctx.font = '800 10.5px ' + F;
    var placed = [];
    STAGES.slice().reverse().forEach(function (st, ri) {
      var si = LAST - ri;
      if (si === LAST) return;
      var tp = topPoint(ringR(si), 0, false), txt = String(st.label).toUpperCase(), w = ctx.measureText(txt).width + 12, y = tp.y;
      for (var guard = 0; guard < 40; guard++) {
        var hit = placed.some(function (q) { return Math.abs(q.x - tp.x) < (q.w + w) / 2 + 4 && Math.abs(q.y - y) < 19; });
        if (!hit) break; y -= 6;
      }
      placed.push({ x: tp.x, y: y, w: w });
      if (tp.y - y > 2) { ctx.beginPath(); ctx.moveTo(tp.x, tp.y); ctx.lineTo(tp.x, y + 8); ctx.strokeStyle = rgba(st.color, 0.7); ctx.lineWidth = 1; ctx.stroke(); }
      ctx.fillStyle = th.pill; rrect(tp.x - w / 2, y - 9, w, 17, 8); ctx.fill();
      ctx.strokeStyle = rgba(st.color, 0.85); ctx.lineWidth = 1; ctx.stroke(); ctx.fillStyle = th.dark ? '#fff' : st.color; ctx.fillText(txt, tp.x, y + 3.5);
    });
    var pulse = 0.5 + 0.5 * Math.sin(TT * 3.2);
    var cs0 = W3 < 700 ? 0.74 : 0.9;
    vis.forEach(function (a) { a.cs = cs0; });
    clearCore(vis, coreBox(), selected);
    var order = vis.filter(function (a) { return a.l.id !== selected; }).concat(vis.filter(function (a) { return a.l.id === selected; }));
    order.forEach(function (a) {
      var st = STAGES[a.l.si], sel = a.l.id === selected, cold = a.wz < -1;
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
      if (sel) {
        ringPath(a.wx, a.wy, 15, 0); ctx.lineWidth = 3.5; ctx.strokeStyle = st.color; ctx.stroke();
        ringPath(a.wx, a.wy, 25, 0); ctx.lineWidth = 3; ctx.strokeStyle = th.dark ? '#ffffff' : '#111827'; ctx.stroke();
      }
      if (a.l.isDue) {
        var col = a.l.days < 0 ? '#ef4444' : '#f59e0b';
        for (var k = 0; k < 2; k++) {
          var ph = (pulse + k * 0.5) % 1;
          ringPath(a.wx, a.wy, 15 + 16 * ph, 0);
          ctx.lineWidth = 2; ctx.strokeStyle = rgba(col, 0.8 * (1 - ph * 0.8)); ctx.stroke();
        }
      }
    });
    vis.forEach(function (a) {
      var p = a.p, sel = a.l.id === selected, dn = clamp((p.w + 360) / 720, 0, 1);
      var op = 1 - 0.42 * dn * (sel ? 0.3 : 1), sc = p.s * cs0 * (sel ? 1.2 : 1);
      if (selected && !sel) op *= 0.72;
      if (sel) op = 1;
      var hw = a.hw * sc + 10, hh = a.hh * sc + 10, px = clamp(p.x + a.ox, Math.min(hw, W3 / 2), Math.max(W3 - hw, W3 / 2)), py = clamp(p.y + a.oy, Math.min(hh, H3 / 2), Math.max(H3 - hh, H3 / 2)); // keep the whole card inside the frame
      a.el.style.transform = 'translate3d(' + px.toFixed(1) + 'px,' + py.toFixed(1) + 'px,0) translate(-50%,-50%) scale(' + sc.toFixed(3) + ')';
      a.el.style.opacity = op.toFixed(3);
      a.el.style.zIndex = sel ? '9999' : String(Math.round(3000 - p.w * 2));
    });
  }

  /* ---------- the loop: runs only while the frame is on screen, the tab is visible and motion is welcome ---------- */
  var raf = 0, last = 0, inView = true;
  function frame(now) {
    raf = requestAnimationFrame(frame);
    if (now - last < FRAME_MS) return;
    var dt = Math.min(0.05, Math.max(0.001, (now - last) / 1000)); last = now;
    if (selAt <= 0) selAt = now;
    if (featured.length > 1 && now - selAt > 4200) { selAt = now; selIdx = (selIdx + 1) % featured.length; setSelected(featured[selIdx].id); }
    draw(dt);
  }
  function sync() {
    var go = inView && !document.hidden && !reduceMotion;
    if (go && !raf) { last = performance.now(); selAt = 0; raf = requestAnimationFrame(frame); }
    else if (!go && raf) { cancelAnimationFrame(raf); raf = 0; }
  }
  document.addEventListener('visibilitychange', sync);
  if ('IntersectionObserver' in window) new IntersectionObserver(function (es) { inView = es[es.length - 1].isIntersecting; sync(); }, { threshold: 0 }).observe(stage);
  if (rmq) { var rmChange = function () { reduceMotion = rmq.matches; sync(); if (reduceMotion) draw(0); }; if (rmq.addEventListener) rmq.addEventListener('change', rmChange); else if (rmq.addListener) rmq.addListener(rmChange); }
  if ('ResizeObserver' in window) new ResizeObserver(resize).observe(stage); else window.addEventListener('resize', resize);
  var go = document.getElementById('go'); if (go && qs.get('link') === '0') go.hidden = true;
  resize(); sync();
  document.documentElement.setAttribute('data-ready', '1');
})();
