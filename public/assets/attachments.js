/* Photos & Files: upload with progress, delete confirmation, and the one-tap preview window.
   Used on the lead page and on the board (Library open book pills). */
(function () {
  'use strict';
  var lb = null, lastFocus = null;

  function csrf() {
    var m = document.querySelector('meta[name="csrf-token"]');
    return m ? m.getAttribute('content') || '' : '';
  }

  function ensureLightbox() {
    lb = document.getElementById('attLightbox');
    if (lb) return lb;
    lb = document.createElement('div');
    lb.className = 'attLightbox';
    lb.id = 'attLightbox';
    lb.hidden = true;
    lb.setAttribute('role', 'dialog');
    lb.setAttribute('aria-modal', 'true');
    lb.setAttribute('aria-labelledby', 'attLbTitle');
    lb.innerHTML = '<div class="attLbBar"><div class="attLbText"><b id="attLbTitle"></b><span id="attLbNote"></span></div>' +
      '<div class="attLbBtns"><a class="attLbBtn" id="attLbOpen" href="#" target="_blank" rel="noopener">Open</a>' +
      '<a class="attLbBtn attLbDl" id="attLbDl" href="#" download>Download</a>' +
      '<button type="button" class="attLbBtn attLbClose" id="attLbClose" aria-label="Close preview">\u2715</button></div></div>' +
      '<div class="attLbBody" id="attLbBody"></div>';
    document.body.appendChild(lb);
    return lb;
  }

  function openPreview(d) {
    ensureLightbox();
    lastFocus = document.activeElement;
    document.getElementById('attLbTitle').textContent = d.name || '';
    document.getElementById('attLbNote').textContent = d.note || '';
    document.getElementById('attLbOpen').href = d.href;
    document.getElementById('attLbDl').href = d.download;
    var body = document.getElementById('attLbBody');
    body.innerHTML = '';
    if (d.kind === 'image') {
      var img = document.createElement('img');
      img.src = d.href;
      img.alt = d.note || d.name || '';
      img.addEventListener('click', function () { img.classList.toggle('zoomed'); });
      body.appendChild(img);
    } else if (d.ext === 'txt') {
      var pre = document.createElement('pre');
      pre.textContent = 'Loading\u2026';
      fetch(d.href, { credentials: 'same-origin' }).then(function (r) { return r.ok ? r.text() : Promise.reject(); })
        .then(function (t) { pre.textContent = t; }).catch(function () { pre.textContent = 'Could not load this file. Use Open or Download.'; });
      body.appendChild(pre);
    } else {
      var f = document.createElement('iframe');
      f.src = d.href;
      f.title = d.name || 'Preview';
      body.appendChild(f);
    }
    lb.hidden = false;
    document.body.classList.add('attLbOpen');
    document.getElementById('attLbClose').focus();
  }

  function closePreview() {
    if (!lb || lb.hidden) return;
    lb.hidden = true;
    document.getElementById('attLbBody').innerHTML = '';
    document.body.classList.remove('attLbOpen');
    if (lastFocus && lastFocus.focus) lastFocus.focus();
  }

  document.addEventListener('click', function (e) {
    var a = e.target.closest ? e.target.closest('[data-att-open]') : null;
    if (a) {
      if (e.metaKey || e.ctrlKey || e.shiftKey) return; // let people open in a new tab if they want
      e.preventDefault();
      openPreview({ href: a.getAttribute('href'), download: a.getAttribute('data-download') || a.getAttribute('href'),
        kind: a.getAttribute('data-kind'), ext: a.getAttribute('data-ext'), name: a.getAttribute('data-name'), note: a.getAttribute('data-note') });
      return;
    }
    if (e.target.id === 'attLbClose' || (lb && e.target === lb)) closePreview();
  });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape') closePreview(); });

  // Library open book: add clickable attachment pills when a book is drawn.
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function leadsData() {
    var el = document.getElementById('crmData');
    if (!el) return [];
    try { var d = JSON.parse(el.textContent || '{}'); return d.leads || []; } catch (x) { return []; }
  }
  function decorateBook() {
    var title = document.getElementById('bsOpenTitle');
    if (!title || document.querySelector('.bsAttBlock')) return;
    var name = title.textContent;
    var foot = document.querySelector('.bsFoot a[href^="lead.php?id="]');
    if (!foot) return;
    var id = decodeURIComponent((foot.getAttribute('href').split('id=')[1] || '').split('#')[0]);
    var lead = leadsData().filter(function (l) { return String(l.id) === id; })[0];
    if (!lead || !lead.attachments || !lead.attachments.length) return;
    var html = '<div class="bsBlock bsAttBlock"><div class="bsLbl">\ud83d\udcce Photos &amp; Files \u00b7 ' + lead.attachments.length + '</div><div class="bsAtts">' +
      lead.attachments.map(function (a) {
        var href = 'attachment.php?lead=' + encodeURIComponent(id) + '&id=' + encodeURIComponent(a.id);
        var thumb = a.kind === 'image' ? '<img src="' + href + '" alt="" loading="lazy">' : '<span class="bsAttDoc' + (a.ext === 'TXT' ? ' txt' : '') + '">' + esc(a.ext) + '</span>';
        return '<a class="bsAtt" href="' + href + '" data-att-open data-kind="' + esc(a.kind) + '" data-ext="' + esc(String(a.ext).toLowerCase()) + '" data-name="' + esc(a.name) +
          '" data-note="' + esc(a.note) + '" data-download="' + href + '&download=1" title="' + esc(a.note || a.name) + '">' + thumb + '<span class="bsAttName">' + esc(a.name) + '</span></a>';
      }).join('') + '</div></div>';
    var anchor = title.parentNode.querySelector('.bsFoot') || foot.parentNode;
    anchor.insertAdjacentHTML('beforebegin', html);
  }
  if (window.MutationObserver) {
    new MutationObserver(decorateBook).observe(document.documentElement, { childList: true, subtree: true });
  }

  // Lead page: upload with progress and delete confirmation.
  var form = document.getElementById('attUploadForm');
  if (form && window.XMLHttpRequest && window.FormData) {
    var input = document.getElementById('attFile');
    var msg = document.getElementById('attMsg');
    var prog = document.getElementById('attProgress');
    var bar = prog.querySelector('i');
    input.addEventListener('change', function () {
      msg.textContent = input.files && input.files[0] ? 'Ready: ' + input.files[0].name : '';
      msg.className = 'attMsg';
    });
    form.addEventListener('submit', function (e) {
      if (!input.files || !input.files[0]) return;
      e.preventDefault();
      var fd = new FormData(form);
      var xhr = new XMLHttpRequest();
      xhr.open('POST', form.action);
      xhr.setRequestHeader('Accept', 'application/json');
      xhr.setRequestHeader('X-Requested-With', 'fetch');
      xhr.setRequestHeader('X-CSRF-Token', csrf());
      prog.hidden = false; bar.style.width = '0%';
      xhr.upload.onprogress = function (ev) { if (ev.lengthComputable) bar.style.width = Math.round(ev.loaded / ev.total * 100) + '%'; };
      xhr.onload = function () {
        prog.hidden = true;
        var r = {};
        try { r = JSON.parse(xhr.responseText); } catch (x) {}
        if (xhr.status === 200 && r.ok) { location.hash = 'attachments'; location.reload(); return; }
        msg.textContent = r.error || 'The upload did not work. Please try again.';
        msg.className = 'attMsg bad';
      };
      xhr.onerror = function () { prog.hidden = true; msg.textContent = 'The upload did not work. Please check your connection.'; msg.className = 'attMsg bad'; };
      xhr.send(fd);
    });
  }
  document.querySelectorAll('.attDelForm').forEach(function (f) {
    var b = f.querySelector('.attDel');
    var armed = false, timer = null;
    f.addEventListener('submit', function (e) {
      if (!armed) {
        e.preventDefault();
        armed = true;
        b.classList.add('confirm');
        b.textContent = 'Tap again to delete';
        timer = setTimeout(function () { armed = false; b.classList.remove('confirm'); b.textContent = 'Delete'; }, 4000);
        return;
      }
      clearTimeout(timer);
    });
  });
})();
