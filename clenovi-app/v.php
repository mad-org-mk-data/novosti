<?php
declare(strict_types=1);
// Јавна проверка на членската картичка (QR-код). Покажува само име, број, фотографија и статус.
require __DIR__ . '/lib/app.php';
require __DIR__ . '/lib/layout.php';
boot();

$k = (string)($_GET['k'] ?? '');
$m = null;
if (preg_match('/^[A-Za-z0-9]{12}$/', $k) && !too_many('verify:' . client_ip(), 120, 600)) {
    note_attempt('verify:' . client_ip());
    $st = db()->prepare('SELECT * FROM members WHERE verify_token = ?');
    $st->execute([$k]);
    $m = $st->fetch() ?: null;
    if ($m && $m['membership_status'] === 'removed') $m = null;
}

if (isset($_GET['img'])) {
    $f = $m && $m['photo'] && preg_match('/^[\w.-]+$/', $m['photo']) ? data_dir() . '/photos/' . $m['photo'] : '';
    if (!$f || !is_file($f)) { http_response_code(404); exit; }
    header_remove('Cache-Control');
    header('Content-Type: image/jpeg');
    header('Cache-Control: private, max-age=600');
    readfile($f);
    exit;
}

if (!$m) http_response_code(404);
page_start(t('verify_title'), ['wrap' => 'narrow', 'body' => 'verify']);
if (!$m): ?>
  <div class="vcard v-unknown">
    <div class="eyebrow"><?= h(t('verify_title')) ?></div>
    <h1><?= h(t('v_unknown')) ?></h1>
    <p><?= h(t('v_unknown_text')) ?></p>
  </div>
<?php else:
  $year = now_year();
  $st = member_state($m, $year);
  $code = $st['code'];
  $label = $code === 'active' ? t('v_active', $year) : ($code === 'unpaid' ? t('v_unpaid', $year) : t('v_inactive'));
  $name = full_name($m);
  ?>
  <div class="vcard v-<?= h($code) ?>">
    <div class="eyebrow"><?= h(t('verify_title')) ?> · <?= h(t('site')) ?></div>
    <div class="v-person">
      <div class="v-photo"><?php if ($m['photo']): ?><img src="v.php?k=<?= h($k) ?>&amp;img=1" alt=""><?php else: ?><span><?= h(implode('', array_map(fn($w) => mb_substr($w, 0, 1), array_slice(preg_split('/\s+/u', $name), 0, 2)))) ?></span><?php endif; ?></div>
      <div>
        <h1><?= h($name) ?></h1>
        <p class="v-meta"><?= h(t('card_no')) ?> <b class="mono"><?= h($m['member_no'] ?: '—') ?></b><br><?= h(cat_label($m['category'])) ?></p>
      </div>
    </div>
    <div class="v-status"><span class="dot"></span><?= h($label) ?></div>
    <p class="small muted"><?= h(t('v_checked')) ?>: <?= date('d.m.Y H:i') ?></p>
  </div>
<?php endif;
page_end();
