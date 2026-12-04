// Членска картичка: прилагодување на името и зачувување како PNG (1712×1080).
(function () {
  var el = document.getElementById('mcard');
  if (!el) return;
  var d = el.dataset;

  // името во најмногу 2 реда, без кршење зборови
  function fitName() {
    var n = el.querySelector('.mc-name'); if (!n) return;
    var size = 6.2;
    n.style.fontSize = size + 'cqw';
    var lh = function () { return parseFloat(getComputedStyle(n).lineHeight) || n.clientHeight; };
    while (size > 3.4 && (n.scrollWidth > n.clientWidth + 1 || n.clientHeight > lh() * 2.2)) { size -= 0.2; n.style.fontSize = size + 'cqw'; }
  }
  fitName();
  if (document.fonts) document.fonts.ready.then(fitName);
  window.addEventListener('resize', fitName);

  var btn = document.getElementById('save-card');
  if (!btn) return;

  function load(src) {
    return new Promise(function (res) {
      if (!src) return res(null);
      var i = new Image(); i.onload = function () { res(i); }; i.onerror = function () { res(null); }; i.src = src;
    });
  }
  function rr(x, X, Y, w, h, r) {
    x.beginPath(); x.moveTo(X + r, Y); x.arcTo(X + w, Y, X + w, Y + h, r); x.arcTo(X + w, Y + h, X, Y + h, r);
    x.arcTo(X, Y + h, X, Y, r); x.arcTo(X, Y, X + w, Y, r); x.closePath();
  }
  function fitLines(x, text, maxW, maxLines) {
    var words = text.split(/\s+/), out = [], cur = '';
    for (var i = 0; i < words.length; i++) {
      var t = cur ? cur + ' ' + words[i] : words[i];
      if (x.measureText(t).width > maxW && cur) { out.push(cur); cur = words[i]; } else cur = t;
    }
    if (cur) out.push(cur);
    if (out.length > maxLines || out.some(function (l) { return x.measureText(l).width > maxW; })) return null;
    return out;
  }
  function spaced(x, text, X, Y, sp) { for (var i = 0; i < text.length; i++) { x.fillText(text[i], X, Y); X += x.measureText(text[i]).width + sp; } }

  btn.addEventListener('click', function () {
    btn.disabled = true;
    Promise.all([document.fonts ? document.fonts.ready : Promise.resolve(), load('assets/logo-long.png'), load(d.photo)]).then(function (r) {
      var wm = r[1], photo = r[2], valid = d.isvalid === '1';
      var W = 1712, H = 1080, U = W / 100, c = document.createElement('canvas');
      c.width = W; c.height = H;
      var x = c.getContext('2d');
      rr(x, 1, 1, W - 2, H - 2, 56); x.save(); x.clip();
      x.fillStyle = '#fbfaf6'; x.fillRect(0, 0, W, H);
      if (wm) { var ww = 62 * U, wh = ww * wm.height / wm.width; x.globalAlpha = 0.09; x.drawImage(wm, W - 5 * U - ww, (H - wh) / 2, ww, wh); x.globalAlpha = 1; }
      x.fillStyle = valid ? '#e2a64e' : '#c9c4b4'; x.fillRect(0, H - 1.4 * U, W, 1.4 * U);
      x.restore();
      x.strokeStyle = '#e4e1d6'; x.lineWidth = 2; rr(x, 1, 1, W - 2, H - 2, 56); x.stroke();

      // фотографија
      var px = 6 * U, py = 7 * U, ps = 30 * U;
      x.save(); rr(x, px, py, ps, ps, 2 * U); x.clip();
      x.fillStyle = '#ebe8de'; x.fillRect(px, py, ps, ps);
      if (photo) { var s = Math.max(ps / photo.width, ps / photo.height); x.drawImage(photo, px + (ps - photo.width * s) / 2, py + (ps - photo.height * s) / 2, photo.width * s, photo.height * s); }
      else { x.fillStyle = '#8a5d14'; x.font = (9 * U) + 'px Forum, serif'; x.textAlign = 'center'; x.fillText(d.initials || '', px + ps / 2, py + ps / 2 + 3 * U); x.textAlign = 'left'; }
      x.restore();

      // име
      var tx = 42 * U, tw = W - 6 * U - tx, nsz = 6.2 * U, nl = null;
      while (!nl && nsz >= 3.4 * U) { x.font = nsz + 'px Forum, serif'; nl = fitLines(x, d.name || '', tw, 2); if (!nl) nsz -= 0.2 * U; }
      if (!nl) nl = [d.name || ''];
      x.fillStyle = '#12302b';
      nl.forEach(function (l, i) { x.fillText(l, tx, py + nsz * 0.82 + i * nsz * 1.08); });

      // број на член
      var vb = py + ps;
      x.fillStyle = '#12302b'; x.font = (5 * U) + 'px "IBM Plex Mono", monospace'; spaced(x, d.no || '', tx, vb - 0.3 * U, 0.06 * 5 * U);
      x.fillStyle = '#6b7a75'; x.font = (2 * U) + 'px "IBM Plex Mono", monospace'; spaced(x, (d.nolabel || '').toUpperCase(), tx, vb - 5 * U - 1.4 * U, 0.14 * 2 * U);

      // статус
      var cy = H - 6.4 * U - 2 * U, col = valid ? '#2e6c60' : '#9a3b1e', dot = valid ? '#2e6c60' : '#c0563a';
      x.fillStyle = valid ? 'rgba(46,108,96,.14)' : 'rgba(192,86,58,.14)'; x.beginPath(); x.arc(6 * U + 1.2 * U, cy, 2.2 * U, 0, 7); x.fill();
      x.fillStyle = dot; x.beginPath(); x.arc(6 * U + 1.2 * U, cy, 1.2 * U, 0, 7); x.fill();
      x.fillStyle = col; x.font = '700 ' + (3.3 * U) + 'px "Alegreya Sans", sans-serif'; x.textBaseline = 'middle';
      x.fillText(d.status || '', 6 * U + 4.2 * U, cy + 0.2 * U);

      c.toBlob(function (b) {
        var a = document.createElement('a'); a.href = URL.createObjectURL(b); a.download = d.file || 'MAD-card.png';
        document.body.appendChild(a); a.click(); a.remove();
        setTimeout(function () { URL.revokeObjectURL(a.href); }, 4000);
        btn.disabled = false;
      }, 'image/png');
    });
  });
})();
