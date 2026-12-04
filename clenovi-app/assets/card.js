// Членска картичка: прилагодување на името и зачувување како PNG (1712×1080).
(function () {
  var el = document.getElementById('mcard');
  if (!el) return;
  var d = el.dataset;

  // името во најмногу 2 реда, без кршење зборови
  function fitName() {
    var n = el.querySelector('.mc-name'); if (!n) return;
    var size = 6.4;
    n.style.fontSize = size + 'cqw';
    var lh = function () { return parseFloat(getComputedStyle(n).lineHeight) || n.clientHeight; };
    while (size > 3.6 && (n.scrollWidth > n.clientWidth + 1 || n.clientHeight > lh() * 2.2)) { size -= 0.2; n.style.fontSize = size + 'cqw'; }
  }
  fitName();
  if (document.fonts) document.fonts.ready.then(fitName);
  window.addEventListener('resize', fitName);

  // QR-код на задната страна
  function qrMatrix(text) {
    if (typeof qrcode !== 'function' || !text) return null;
    var q = qrcode(0, 'M'); q.addData(text); q.make();
    var n = q.getModuleCount(), m = [];
    for (var r = 0; r < n; r++) { m.push([]); for (var c = 0; c < n; c++) m[r].push(q.isDark(r, c)); }
    return m;
  }
  var QR = qrMatrix(d.qr);
  document.querySelectorAll('.mc-qr').forEach(function (box) {
    if (!QR) return;
    var n = QR.length, p = '';
    for (var r = 0; r < n; r++) for (var c = 0; c < n; c++) if (QR[r][c]) p += 'M' + c + ' ' + r + 'h1v1h-1z';
    box.innerHTML = '<svg viewBox="0 0 ' + n + ' ' + n + '" shape-rendering="crispEdges" role="img" aria-label="QR"><path fill="#12302b" d="' + p + '"/></svg>';
  });

  // превртување на картичката
  var flip = document.getElementById('mflip'), fbtn = document.getElementById('flip-card');
  function setFlip(on) {
    if (!flip) return;
    flip.classList.toggle('flipped', on);
    if (fbtn) fbtn.textContent = on ? fbtn.dataset.card : fbtn.dataset.qr;
    var back = flip.querySelector('.mback'); if (back) back.setAttribute('aria-hidden', on ? 'false' : 'true');
  }
  if (flip) flip.addEventListener('click', function () { setFlip(!flip.classList.contains('flipped')); });
  if (fbtn) fbtn.addEventListener('click', function () { setFlip(!flip.classList.contains('flipped')); });

  var btn = document.getElementById('save-card');
  if (!btn) return;

  function load(src) {
    return new Promise(function (res) {
      if (!src) return res(null);
      var i = new Image();
      i.onload = function () { res(i); };
      i.onerror = function () { res(null); };
      i.src = src;
    });
  }
  function rr(ctx, x, y, w, h, r) {
    ctx.beginPath(); ctx.moveTo(x + r, y); ctx.arcTo(x + w, y, x + w, y + h, r); ctx.arcTo(x + w, y + h, x, y + h, r);
    ctx.arcTo(x, y + h, x, y, r); ctx.arcTo(x, y, x + w, y, r); ctx.closePath();
  }
  function wrap(ctx, text, maxW, maxLines) {
    var words = text.split(/\s+/), lines = [], cur = '';
    words.forEach(function (w) {
      var t = cur ? cur + ' ' + w : w;
      if (ctx.measureText(t).width > maxW && cur) { lines.push(cur); cur = w; } else cur = t;
    });
    if (cur) lines.push(cur);
    if (lines.length > maxLines) { lines = lines.slice(0, maxLines); lines[maxLines - 1] += '…'; }
    return lines;
  }
  function fits(ctx, text, maxW, maxLines) {
    var l = wrap(ctx, text + ' ', maxW, 99).map(function (s) { return s.trim(); });
    return l.length <= maxLines && l.every(function (s) { return ctx.measureText(s).width <= maxW; });
  }

  btn.addEventListener('click', function () {
    btn.disabled = true;
    Promise.all([document.fonts ? document.fonts.ready : Promise.resolve(), load('assets/logo.png'), load(d.photo)]).then(function (r) {
      var logo = r[1], photo = r[2];
      var W = 1712, H = 1080, GAP = 80, c = document.createElement('canvas');
      c.width = W; c.height = QR ? H * 2 + GAP : H;
      var x = c.getContext('2d');
      rr(x, 0, 0, W, H, 64); x.save(); x.clip();
      var g = x.createRadialGradient(W, 0, 0, W, 0, W * 1.25);
      g.addColorStop(0, '#24514a'); g.addColorStop(0.45, '#14352f'); g.addColorStop(1, '#0c241f');
      x.fillStyle = g; x.fillRect(0, 0, W, H);
      // кругови
      x.strokeStyle = 'rgba(226,166,78,.18)'; x.lineWidth = 3;
      x.beginPath(); x.arc(W * 0.95, H * 1.12, W * 0.31, 0, 7); x.stroke();
      x.strokeStyle = 'rgba(226,166,78,.07)'; x.lineWidth = 60;
      x.beginPath(); x.arc(W * 0.95, H * 1.12, W * 0.31 + 40, 0, 7); x.stroke();
      x.restore();
      // рамка
      x.strokeStyle = 'rgba(226,166,78,.45)'; x.lineWidth = 3; rr(x, 41, 41, W - 82, H - 82, 44); x.stroke();
      var P = 96;
      // логото и насловот
      if (logo) x.drawImage(logo, P, 82, 110, 110 * logo.height / logo.width);
      x.fillStyle = '#eef0ec'; x.font = '60px Forum, serif'; x.textBaseline = 'alphabetic';
      x.fillText((d.org || '').toUpperCase(), P + 150, 130);
      x.fillStyle = '#e2a64e'; x.font = '500 42px "IBM Plex Mono", monospace';
      x.fillText((d.title || '').toUpperCase(), P + 152, 190);
      // фотографија
      var px = P, ps = 394, py = 270 + (440 - ps) / 2, pw = ps, ph = ps;
      x.save(); rr(x, px, py, pw, ph, 34); x.clip();
      x.fillStyle = '#0a1d19'; x.fillRect(px, py, pw, ph);
      if (photo) {
        var s = Math.max(pw / photo.width, ph / photo.height), iw = photo.width * s, ih = photo.height * s;
        x.drawImage(photo, px + (pw - iw) / 2, py + (ph - ih) / 2, iw, ih);
      } else {
        x.fillStyle = '#e2a64e'; x.font = '120px Forum, serif'; x.textAlign = 'center';
        x.fillText((d.name || '').split(' ').map(function (s) { return s.charAt(0); }).slice(0, 2).join(''), px + pw / 2, py + ph / 2 + 40);
        x.textAlign = 'left';
      }
      x.restore();
      x.strokeStyle = 'rgba(226,166,78,.6)'; x.lineWidth = 3; rr(x, px, py, pw, ph, 34); x.stroke();
      // име и податоци
      var tx = px + pw + 76, tw = W - tx - P;
      var nsz = 110;
      x.font = nsz + 'px Forum, serif';
      while (nsz > 62 && !fits(x, d.name || '', tw, 2)) { nsz -= 3; x.font = nsz + 'px Forum, serif'; }
      x.fillStyle = '#ffffff';
      var nl = wrap(x, d.name || '', tw, 2), nlh = nsz * 1.03, ty = nl.length > 1 ? 420 : 470;
      nl.forEach(function (l, i) { x.fillText(l, tx, ty + i * nlh); });
      ty += (nl.length - 1) * nlh + 80;
      x.fillStyle = '#e2a64e'; x.font = '500 56px "Alegreya Sans", sans-serif'; x.fillText(d.cat || '', tx, ty);
      if (d.inst) {
        x.fillStyle = '#a9bdb6'; x.font = '48px "Alegreya Sans", sans-serif';
        wrap(x, d.inst, tw, 2).forEach(function (l, i) { x.fillText(l, tx, ty + 66 + i * 58); });
      }
      // долен ред
      x.fillStyle = '#a9bdb6'; x.font = '36px "IBM Plex Mono", monospace'; x.fillText((d.nolabel || '').toUpperCase(), P, H - 150);
      x.fillStyle = '#ffffff'; x.font = '72px "IBM Plex Mono", monospace'; x.fillText(d.no || '—', P, H - 80);
      x.font = '500 48px "IBM Plex Mono", monospace';
      var vt = d.valid || '', vw = x.measureText(vt).width + 88, vx = W - P - vw, vy = H - 160;
      if (d.isvalid === '1') { x.fillStyle = '#e2a64e'; rr(x, vx, vy, vw, 92, 46); x.fill(); x.fillStyle = '#14302b'; }
      else { x.fillStyle = 'rgba(255,255,255,.1)'; rr(x, vx, vy, vw, 92, 46); x.fill(); x.strokeStyle = 'rgba(240,164,135,.5)'; x.stroke(); x.fillStyle = '#f0c3b2'; }
      x.fillText(vt, vx + 44, vy + 62);

      // задна страна: QR-код
      if (QR) {
        x.save(); x.translate(0, H + GAP);
        rr(x, 0, 0, W, H, 64); x.save(); x.clip();
        var g2 = x.createRadialGradient(W, 0, 0, W, 0, W * 1.25);
        g2.addColorStop(0, '#24514a'); g2.addColorStop(0.45, '#14352f'); g2.addColorStop(1, '#0c241f');
        x.fillStyle = g2; x.fillRect(0, 0, W, H); x.restore();
        x.strokeStyle = 'rgba(226,166,78,.45)'; x.lineWidth = 3; rr(x, 41, 41, W - 82, H - 82, 44); x.stroke();
        var U = W / 100, ts = 47 * U, tx0 = 5.6 * U, ty0 = (H - ts) / 2, pad = 2.6 * U, n = QR.length, ms = (ts - 2 * pad) / n;
        x.fillStyle = '#ffffff'; rr(x, tx0, ty0, ts, ts, 2.4 * U); x.fill();
        x.fillStyle = '#12302b';
        for (var r2 = 0; r2 < n; r2++) for (var c2 = 0; c2 < n; c2++) if (QR[r2][c2]) x.fillRect(Math.floor(tx0 + pad + c2 * ms), Math.floor(ty0 + pad + r2 * ms), Math.ceil(ms), Math.ceil(ms));
        var bx = tx0 + ts + 5 * U, bw = W - bx - 6 * U, by = ty0 + 3 * U;
        if (logo) x.drawImage(logo, bx, by, 4.4 * U, 4.4 * U * logo.height / logo.width);
        x.fillStyle = '#eef0ec'; x.font = (2.7 * U) + 'px Forum, serif';
        x.fillText((d.org || '').toUpperCase(), bx + 6.4 * U, by + 4.6 * U);
        by += 12 * U;
        x.fillStyle = '#e2a64e'; x.font = (2.3 * U) + 'px "IBM Plex Mono", monospace'; x.fillText((d.vtitle || '').toUpperCase(), bx, by);
        x.fillStyle = '#ffffff'; x.font = (5 * U) + 'px Forum, serif';
        var bl = wrap(x, d.name || '', bw, 2); bl.forEach(function (l, i) { x.fillText(l, bx, by + 6.6 * U + i * 5.4 * U); });
        by += 6.6 * U + (bl.length - 1) * 5.4 * U + 4.4 * U;
        x.fillStyle = '#a9bdb6'; x.font = (2.6 * U) + 'px "IBM Plex Mono", monospace'; x.fillText((d.nolabel || '') + ' ' + (d.no || '—'), bx, by);
        x.font = (2.6 * U) + 'px "Alegreya Sans", sans-serif'; wrap(x, d.scan || '', bw, 2).forEach(function (l, i) { x.fillText(l, bx, by + 5 * U + i * 3.4 * U); });
        x.restore();
      }

      c.toBlob(function (b) {
        var a = document.createElement('a');
        a.href = URL.createObjectURL(b); a.download = d.file || 'MAD-card.png';
        document.body.appendChild(a); a.click(); a.remove();
        setTimeout(function () { URL.revokeObjectURL(a.href); }, 4000);
        btn.disabled = false;
      }, 'image/png');
    });
  });
})();
