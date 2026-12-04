// Ја зачувува членската картичка како PNG слика (1712×1080).
(function () {
  var btn = document.getElementById('save-card');
  var el = document.getElementById('mcard');
  if (!btn || !el) return;
  var d = el.dataset;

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

  btn.addEventListener('click', function () {
    btn.disabled = true;
    Promise.all([document.fonts ? document.fonts.ready : Promise.resolve(), load('assets/logo.png'), load(d.photo)]).then(function (r) {
      var logo = r[1], photo = r[2];
      var W = 1712, H = 1080, c = document.createElement('canvas');
      c.width = W; c.height = H;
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
      var px = P, py = 300, pw = 326, ph = 408;
      x.save(); rr(x, px, py, pw, ph, 18); x.clip();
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
      x.strokeStyle = 'rgba(226,166,78,.6)'; x.lineWidth = 3; rr(x, px, py, pw, ph, 18); x.stroke();
      // име и податоци
      var tx = px + pw + 76, tw = W - tx - P;
      x.fillStyle = '#ffffff'; x.font = '110px Forum, serif';
      var nl = wrap(x, d.name || '', tw, 2), ty = nl.length > 1 ? 420 : 470;
      nl.forEach(function (l, i) { x.fillText(l, tx, ty + i * 112); });
      ty += (nl.length - 1) * 112 + 80;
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
