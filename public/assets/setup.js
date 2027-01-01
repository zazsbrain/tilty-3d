/* First-run setup page: preset loading, stage rename/add/remove/reorder. Plain form submit works without JS. */
(function () {
  var list = document.getElementById('stageList');
  if (!list) return;
  var palette = ['#3fa66b', '#3272bd', '#7b5cc9', '#e08a2e', '#c2415d', '#2b7a7a', '#4f46e5', '#b58900', '#0e7490', '#6d28d9', '#15803d', '#9ca3af'];
  var presets = window.SETUP_PRESETS || {};
  function paint() {
    var rows = list.querySelectorAll('.stageRow');
    rows.forEach(function (r, i) { r.querySelector('.swatch').style.setProperty('--sw', palette[i % palette.length]); });
  }
  function row(id, label) {
    var li = document.createElement('li');
    li.className = 'stageRow';
    li.innerHTML = '<span class="swatch" aria-hidden="true"></span><input type="hidden" name="stage_id[]"><input name="stage_label[]" maxlength="30" aria-label="Stage name"><span class="goalTag">Goal · SOLD</span>' +
      '<button type="button" class="mini" data-move="-1" aria-label="Move up">↑</button><button type="button" class="mini" data-move="1" aria-label="Move down">↓</button><button type="button" class="mini danger" data-remove aria-label="Remove stage">✕</button>';
    li.querySelector('input[type=hidden]').value = id || '';
    li.querySelector('input[name="stage_label[]"]').value = label || '';
    return li;
  }
  list.addEventListener('click', function (e) {
    var b = e.target.closest('button');
    if (!b) return;
    var li = b.closest('.stageRow');
    if (b.hasAttribute('data-remove')) {
      if (list.querySelectorAll('.stageRow').length <= 2) { alert('Keep at least 2 stages.'); return; }
      li.remove();
    } else if (b.hasAttribute('data-move')) {
      var dir = Number(b.getAttribute('data-move'));
      if (dir < 0 && li.previousElementSibling) list.insertBefore(li, li.previousElementSibling);
      if (dir > 0 && li.nextElementSibling) list.insertBefore(li.nextElementSibling, li);
    }
    paint();
  });
  document.getElementById('addStage').addEventListener('click', function () {
    if (list.querySelectorAll('.stageRow').length >= 12) { alert('At most 12 stages.'); return; }
    var li = row('', '');
    list.appendChild(li);
    paint();
    li.querySelector('input[name="stage_label[]"]').focus();
  });
  document.querySelectorAll('input[name=preset]').forEach(function (r) {
    r.addEventListener('change', function () {
      var st = presets[r.value];
      if (!st) return;
      list.innerHTML = '';
      st.forEach(function (s) { list.appendChild(row(s.id, s.label)); });
      paint();
    });
  });
  paint();
})();
