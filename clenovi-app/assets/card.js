// Членска картичка: прилагодување на името и зачувување како PNG (1712×1080).
(function () {
  var el = document.getElementById('mcard');
  if (!el) return;
  var d = el.dataset;

  // името во најмногу 2 реда, без кршење зборови
  function fitName() {
    var n = el.querySelector('.mc-name'); if (!n) return;
    var size = 5.4;
    n.style.fontSize = size + 'cqw';
    var lh = function () { return parseFloat(getComputedStyle(n).lineHeight) || n.clientHeight; };
    while (size > 3.2 && (n.scrollWidth > n.clientWidth + 1 || n.clientHeight > lh() * 2.2)) {
      size -= 0.2; n.style.fontSize = size + 'cqw';
    }
  }
  fitName();
  if (document.fonts) document.fonts.ready.then(fitName);
  window.addEventListener('resize', fitName);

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
  function rr(x, X, Y, w, h, r) {
    x.beginPath(); x.moveTo(X + r, Y); x.arcTo(X + w, Y, X + w, Y + h, r); x.arcTo(X + w, Y + h, X, Y + h, r);
    x.arcTo(X, Y + h, X, Y, r); x.arcTo(X, Y, X + w, Y, r); x.closePath();
  }
  function arch(x, X, Y, w, h, rx, ry, rb) {
    x.beginPath();
    x.moveTo(X, Y + ry);
    x.ellipse(X + rx, Y + ry, rx, ry, 0, Math.PI, Math.PI * 1.5);
    x.lineTo(X + w - rx, Y);
    x.ellipse(X + w - rx, Y + ry, rx, ry, 0, Math.PI * 1.5, Math.PI * 2);
    x.lineTo(X + w, Y + h - rb); x.arcTo(X + w, Y + h, X + w - rb, Y + h, rb);
    x.lineTo(X + rb, Y + h); x.arcTo(X, Y + h, X, Y + h - rb, rb);
    x.closePath();
  }
  function lines(x, text, maxW, maxLines, noBreak) {
    var words = text.split(/\s+/), out = [], cur = '';
    words.forEach(function (w) {
      var t = cur ? cur + ' ' + w : w;
      if (x.measureText(t).width > maxW && cur) { out.push(cur); cur = w; } else cur = t;
    });
    if (cur) out.push(cur);
    if (out.length > maxLines) {
      if (noBreak) return null;
      out = out.slice(0, maxLines); out[maxLines - 1] += '…';
    }
    if (noBreak && out.some(function (l) { return x.measureText(l).width > maxW; })) return null;
    return out;
  }
  function spaced(x, text, X, Y, sp) {
    for (var i = 0; i < text.length; i++) { x.fillText(text[i], X, Y); X += x.measureText(text[i]).width + sp; }
    return X;
  }
  var MEANDER = "data:image/svg+xml," + encodeURIComponent("<svg xmlns='http://www.w3.org/2000/svg' width='120' height='60' viewBox='0 0 24 12'><path d='M0 11.5H24M0 .5H24M2 11.5V3.5H10V8.5H6V6M14 .5V8.5H22V3.5H18V6' fill='none' stroke='#e2a64e' stroke-width='1.1'/></svg>");

  btn.addEventListener('click', function () {
    btn.disabled = true;
    Promise.all([document.fonts ? document.fonts.ready : Promise.resolve(), load('assets/logo.png'), load('assets/mask.png'), load(d.photo), load(MEANDER)]).then(function (r) {
      var logo = r[1], mask = r[2], photo = r[3], mea = r[4];
      var W = 1712, H = 1080, U = W / 100, c = document.createElement('canvas');
      c.width = W; c.height = H;
      var x = c.getContext('2d');
      var valid = d.isvalid === '1';
      rr(x, 0, 0, W, H, 56); x.save(); x.clip();
      var g = x.createRadialGradient(W, 0, 0, W, 0, W * 1.2);
      g.addColorStop(0, '#295a52'); g.addColorStop(0.42, '#163a34'); g.addColorStop(1, '#0b221e');
      x.fillStyle = g; x.fillRect(0, 0, W, H);
      var g2 = x.createRadialGradient(0, H, 0, 0, H, W * 0.6);
      g2.addColorStop(0, 'rgba(226,166,78,.10)'); g2.addColorStop(1, 'rgba(226,166,78,0)');
      x.fillStyle = g2; x.fillRect(0, 0, W, H);
      if (mask) { var mh = H * 0.96, mw = mh * mask.width / mask.height; x.globalAlpha = 0.07; x.drawImage(mask, W + 3 * U - mw, 2 * U, mw, mh); x.globalAlpha = 1; }
      var g3 = x.createLinearGradient(0, 0, W * 0.5, H * 0.6);
      g3.addColorStop(0, 'rgba(255,255,255,.07)'); g3.addColorStop(1, 'rgba(255,255,255,0)');
      x.fillStyle = g3; x.fillRect(0, 0, W, H);
      // меандар долу
      var bh = Math.round(3.2 * U);
      x.fillStyle = '#0a1d19'; x.fillRect(0, H - bh, W, bh);
      if (mea) { var tw = bh * 2; for (var mx = 0; mx < W; mx += tw) x.drawImage(mea, mx, H - bh, tw, bh); }
      x.fillStyle = 'rgba(226,166,78,.35)'; x.fillRect(0, H - bh - 1, W, 2);
      x.restore();

      // заглавие
      var L = 5.5 * U, top = 4.6 * U;
      var lw = 5.4 * U, lh = logo ? lw * logo.height / logo.width : 9 * U;
      if (logo) x.drawImage(logo, L, top, lw, lh);
      var ox = L + lw + 2.6 * U;
      x.fillStyle = '#f3efe6'; x.font = (3.6 * U) + 'px Forum, serif'; x.textBaseline = 'alphabetic';
      spaced(x, (d.org || '').toUpperCase(), ox, top + lh * 0.48, 0.06 * 3.6 * U);
      x.fillStyle = '#a9bdb6'; x.font = (2.3 * U) + 'px "Alegreya Sans", sans-serif';
      x.fillText(d.org2 || '', ox, top + lh * 0.48 + 3.2 * U);

      // фотографија (лак)
      var bTop = 16 * U, bBot = H - 7.4 * U, bH = bBot - bTop, pw = bH * 0.8, px = L, py = bTop;
      var rx = pw * 0.4, ry = bH * 0.28, rb = 0.012 * W;
      x.save(); arch(x, px, py, pw, bH, rx, ry, rb); x.clip();
      x.fillStyle = '#0a1d19'; x.fillRect(px, py, pw, bH);
      if (photo) { var s = Math.max(pw / photo.width, bH / photo.height), iw = photo.width * s, ih = photo.height * s; x.drawImage(photo, px + (pw - iw) / 2, py + (bH - ih) / 2, iw, ih); }
      else { x.fillStyle = '#e2a64e'; x.font = (8 * U) + 'px Forum, serif'; x.textAlign = 'center'; x.fillText(d.initials || '', px + pw / 2, py + bH / 2 + 2.6 * U); x.textAlign = 'left'; }
      x.restore();
      x.strokeStyle = 'rgba(226,166,78,.9)'; x.lineWidth = 2; arch(x, px, py, pw, bH, rx, ry, rb); x.stroke();
      var o = 0.9 * U + 1;
      x.strokeStyle = 'rgba(226,166,78,.45)'; arch(x, px - o, py - o, pw + 2 * o, bH + 2 * o, rx + o, ry + o, rb + o); x.stroke();

      // печат
      var sz = 19 * U, sx = W - 4.5 * U - sz, sy = bBot - 0.4 * U - sz, cx = sx + sz / 2, cy = sy + sz / 2, k = sz / 120;
      var gold = valid ? '#e2a64e' : '#c98c76', txt = valid ? '#e2a64e' : '#e7a990';
      x.save(); x.translate(cx, cy); x.rotate(-8 * Math.PI / 180);
      x.beginPath(); x.arc(0, 0, 57 * k, 0, 7);
      if (valid) { x.fillStyle = 'rgba(226,166,78,.10)'; x.fill(); } else x.setLineDash([4 * k, 3 * k]);
      x.strokeStyle = gold; x.lineWidth = 2 * k; x.stroke(); x.setLineDash([]);
      x.globalAlpha = .7; x.beginPath(); x.arc(0, 0, 37 * k, 0, 7); x.lineWidth = 1 * k; x.stroke(); x.globalAlpha = 1;
      x.fillStyle = txt; x.font = '500 ' + (9.6 * k) + 'px "IBM Plex Mono", monospace'; x.textAlign = 'center'; x.textBaseline = 'middle';
      var st = d.seal || '', n = st.length;
      for (var i = 0; i < n; i++) {
        var a = -Math.PI / 2 - Math.PI / 2 + (i + 0.5) / n * Math.PI * 2;
        x.save(); x.rotate(a + Math.PI / 2); x.translate(0, -47 * k); x.fillText(st[i], 0, 0); x.restore();
      }
      x.textBaseline = 'alphabetic';
      x.fillStyle = valid ? '#f6d9a6' : '#f0c3b2'; x.font = (25 * k) + 'px Forum, serif'; x.fillText(d.year || '', 0, -2 * k);
      x.fillStyle = txt; x.font = '700 ' + (13 * k) + 'px "Alegreya Sans", sans-serif'; x.fillText(valid ? '✓' : '—', 0, 16 * k);
      x.restore(); x.textAlign = 'left';

      // текст
      var tx = px + pw + 4 * U, tW = sx - 4 * U - tx;
      var nsz = 5.4 * U, nl;
      do { x.font = nsz + 'px Forum, serif'; nl = lines(x, d.name || '', tW, 2, true); if (!nl) nsz -= 0.2 * U; } while (!nl && nsz > 3.2 * U);
      if (!nl) { x.font = nsz + 'px Forum, serif'; nl = lines(x, d.name || '', tW, 2, false); }
      var nlh = nsz * 1.04;
      x.font = (2.4 * U) + 'px "Alegreya Sans", sans-serif';
      var il = d.inst ? lines(x, d.inst, tW, 2, false) : [];
      var hKind = 3.3 * U, hName = nl.length * nlh, hRule = 2.9 * U, hCat = 3.5 * U, hInst = il.length ? il.length * 3 * U + 0.6 * U : 0, hMeta = 2.2 * U + 2.24 * U + 4 * U;
      var y = bTop + (bH - (hKind + hName + hRule + hCat + hInst + hMeta)) / 2;
      x.fillStyle = '#e2a64e'; x.font = (1.9 * U) + 'px "IBM Plex Mono", monospace';
      spaced(x, (d.title || '').toUpperCase(), tx, y + 1.9 * U, 0.2 * 1.9 * U); y += hKind;
      x.fillStyle = '#ffffff'; x.font = nsz + 'px Forum, serif';
      nl.forEach(function (l, i) { x.fillText(l, tx, y + nsz * 0.86 + i * nlh); }); y += hName;
      x.fillStyle = '#e2a64e'; x.fillRect(tx, y + 1.6 * U, 8 * U, 2); y += hRule;
      x.font = '500 ' + (2.8 * U) + 'px "Alegreya Sans", sans-serif'; x.fillText(d.cat || '', tx, y + 2.6 * U); y += hCat;
      if (il.length) { y += 0.6 * U; x.fillStyle = '#a9bdb6'; x.font = (2.4 * U) + 'px "Alegreya Sans", sans-serif'; il.forEach(function (l, i) { x.fillText(l, tx, y + 2.3 * U + i * 3 * U); }); y += il.length * 3 * U; }
      y += 2.2 * U;
      var metas = [[d.nolabel, d.no]]; if (d.since) metas.push([d.sincelabel, d.since]);
      var mxp = tx;
      metas.forEach(function (m) {
        x.fillStyle = '#8fa79f'; x.font = (1.6 * U) + 'px "IBM Plex Mono", monospace';
        var end = spaced(x, (m[0] || '').toUpperCase(), mxp, y + 1.6 * U, 0.12 * 1.6 * U);
        x.fillStyle = '#ffffff'; x.font = (3.1 * U) + 'px "IBM Plex Mono", monospace';
        x.fillText(m[1] || '', mxp, y + 2.24 * U + 3.1 * U);
        mxp = Math.max(end, mxp + x.measureText(m[1] || '').width) + 4.4 * U;
      });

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
