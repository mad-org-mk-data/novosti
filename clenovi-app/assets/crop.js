// Сечење на фотографијата во квадрат пред зачувување (и повторно сечење подоцна).
(function () {
  var dlg = document.getElementById('cropper');
  if (!dlg || typeof dlg.showModal !== 'function') return; // без поддршка: серверот сече од средината
  var stage = dlg.querySelector('.crop-stage'), img = stage.querySelector('img');
  var zoom = dlg.querySelector('.crop-zoom input');
  var btnSave = dlg.querySelector('.js-crop-save'), btnCancel = dlg.querySelector('.js-crop-cancel');
  var st = { w: 0, h: 0, base: 1, z: 1, tx: 0, ty: 0, S: 0 }, job = null;

  function size() { st.S = stage.clientWidth; st.base = st.S / Math.min(st.w, st.h); }
  function scale() { return st.base * st.z; }
  function clamp() {
    var sc = scale();
    st.tx = Math.min(0, Math.max(st.S - st.w * sc, st.tx));
    st.ty = Math.min(0, Math.max(st.S - st.h * sc, st.ty));
  }
  function draw() { clamp(); img.style.transform = 'translate(' + st.tx + 'px,' + st.ty + 'px) scale(' + scale() + ')'; }
  function setZoom(z, cx, cy) {
    var old = scale();
    st.z = Math.min(4, Math.max(1, z));
    var nw = scale();
    if (cx === undefined) { cx = st.S / 2; cy = st.S / 2; }
    st.tx = cx - (cx - st.tx) * nw / old;
    st.ty = cy - (cy - st.ty) * nw / old;
    zoom.value = st.z; draw();
  }

  function open(src, onSave) {
    job = onSave;
    img.onload = function () {
      st.w = img.naturalWidth; st.h = img.naturalHeight;
      img.style.width = st.w + 'px'; img.style.height = st.h + 'px';
      dlg.showModal();
      size(); st.z = 1; zoom.value = 1;
      var sc = scale();
      st.tx = (st.S - st.w * sc) / 2;
      st.ty = st.h > st.w ? (st.S - st.h * sc) / 3 : (st.S - st.h * sc) / 2;
      draw();
    };
    img.src = src;
  }
  function result() {
    var sc = scale();
    return { cx: (-st.tx / sc) / st.w, cy: (-st.ty / sc) / st.h, cs: (st.S / sc) / st.w };
  }

  // влечење и зумирање со прсти
  var pts = {}, last = null, pinch = null;
  stage.addEventListener('pointerdown', function (e) {
    stage.setPointerCapture(e.pointerId); pts[e.pointerId] = { x: e.clientX, y: e.clientY };
    stage.classList.add('dragging');
    var ids = Object.keys(pts);
    if (ids.length === 2) { var a = pts[ids[0]], b = pts[ids[1]]; pinch = { d: Math.hypot(a.x - b.x, a.y - b.y), z: st.z }; }
    last = { x: e.clientX, y: e.clientY };
  });
  stage.addEventListener('pointermove', function (e) {
    if (!pts[e.pointerId]) return;
    pts[e.pointerId] = { x: e.clientX, y: e.clientY };
    var ids = Object.keys(pts);
    if (ids.length === 2 && pinch) {
      var a = pts[ids[0]], b = pts[ids[1]], r = stage.getBoundingClientRect();
      setZoom(pinch.z * Math.hypot(a.x - b.x, a.y - b.y) / pinch.d, (a.x + b.x) / 2 - r.left, (a.y + b.y) / 2 - r.top);
    } else if (ids.length === 1 && last) {
      st.tx += e.clientX - last.x; st.ty += e.clientY - last.y; last = { x: e.clientX, y: e.clientY }; draw();
    }
  });
  function up(e) { delete pts[e.pointerId]; if (Object.keys(pts).length < 2) pinch = null; if (!Object.keys(pts).length) { stage.classList.remove('dragging'); last = null; } else { var k = Object.keys(pts)[0]; last = pts[k]; } }
  stage.addEventListener('pointerup', up); stage.addEventListener('pointercancel', up);
  stage.addEventListener('wheel', function (e) {
    e.preventDefault(); var r = stage.getBoundingClientRect();
    setZoom(st.z * (e.deltaY < 0 ? 1.08 : 1 / 1.08), e.clientX - r.left, e.clientY - r.top);
  }, { passive: false });
  zoom.addEventListener('input', function () { setZoom(parseFloat(zoom.value)); });
  window.addEventListener('resize', function () { if (dlg.open) { var c = result(); size(); var sc = scale(); st.tx = -c.cx * st.w * sc; st.ty = -c.cy * st.h * sc; draw(); } });

  btnCancel.addEventListener('click', function () { dlg.close(); if (job && job.cancel) job.cancel(); job = null; });
  dlg.addEventListener('cancel', function () { if (job && job.cancel) job.cancel(); job = null; });
  btnSave.addEventListener('click', function () {
    if (!job) return;
    btnSave.disabled = true; btnSave.textContent = dlg.dataset.saving;
    var fd = job.data(), c = result();
    fd.append('cx', c.cx.toFixed(5)); fd.append('cy', c.cy.toFixed(5)); fd.append('cs', c.cs.toFixed(5)); fd.append('ajax', '1');
    fetch('./?p=photo', { method: 'POST', body: fd, credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (j) {
        var u = new URL(j.back, window.location.href);
        if (u.pathname + u.search === window.location.pathname + window.location.search) { window.location.hash = u.hash; window.location.reload(); }
        else window.location.href = u.href;
      })
      .catch(function () { window.location.reload(); });
  });

  // нова фотографија: по изборот на датотеката се отвора сечењето
  document.querySelectorAll('.js-photo-form').forEach(function (form) {
    var input = form.querySelector('input[type=file]');
    function start() {
      var f = input.files && input.files[0]; if (!f) return;
      if (!/^image\/(jpeg|png)$/.test(f.type) || f.size > 8 * 1024 * 1024) { form.submit(); return; }
      var url = URL.createObjectURL(f);
      open(url, { data: function () { return new FormData(form); }, cancel: function () { input.value = ''; URL.revokeObjectURL(url); } });
    }
    input.addEventListener('change', start);
    form.addEventListener('submit', function (e) { if (input.files && input.files[0]) { e.preventDefault(); start(); } });
  });

  // повторно сечење на постоечката фотографија
  document.querySelectorAll('.js-recrop').forEach(function (b) {
    b.addEventListener('click', function () {
      open(b.dataset.src + '&t=' + Date.now(), { data: function () {
        var fd = new FormData(); fd.append('csrf', dlg.dataset.csrf); fd.append('recrop', '1');
        if (b.dataset.member) { fd.append('member_id', b.dataset.member); fd.append('back', '1'); }
        return fd;
      } });
    });
  });
})();
