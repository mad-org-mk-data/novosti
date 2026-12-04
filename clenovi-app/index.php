<?php
declare(strict_types=1);
require __DIR__ . '/lib/app.php';
require __DIR__ . '/lib/layout.php';
boot();

$p = $_GET['p'] ?? '';

switch ($p) {
    case 'login':    page_login(); break;
    case 'logout':   check_csrf(); $_SESSION = []; session_regenerate_id(true); redirect('./?p=login'); break;
    case 'forgot':   page_forgot(); break;
    case 'set':      page_set(); break;
    case 'photo':    action_photo(); break;
    case 'password': action_password(); break;
    default:         page_home();
}

// ------------------------------------------------------------------
function page_login(): void {
    if (current_user()) redirect('./');
    $err = '';
    $email = '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        check_csrf();
        $email = post('email');
        $pw = (string)($_POST['password'] ?? '');
        $kE = 'login:' . mb_strtolower($email);
        $kI = 'loginip:' . client_ip();
        if (too_many($kE, cfg('max_failed_logins')) || too_many($kI, cfg('max_failed_logins') * 4)) {
            $err = t('login_locked');
        } else {
            $m = $email !== '' ? member_by_email($email) : null;
            $hash = $m['password_hash'] ?? null;
            // ист тек на проверка и кога членот не постои (против погодување на адреси)
            $ok = password_verify($pw, $hash ?: '$2y$10$qPtDUpY9qhw5Hz7TtEEgs.aGXzCHx3IZsPQWnTfRR6fdLZqGhDh0m');
            if ($m && $hash && $ok) {
                clear_attempts($kE);
                if (password_needs_rehash($hash, PASSWORD_DEFAULT)) {
                    db()->prepare('UPDATE members SET password_hash = ? WHERE id = ?')->execute([password_hash($pw, PASSWORD_DEFAULT), $m['id']]);
                    $m = member((int)$m['id']);
                }
                login_user($m);
                audit((int)$m['id'], (int)$m['id'], 'login');
                redirect(($_GET['next'] ?? '') === 'admin' && (int)$m['is_admin'] === 1 ? 'admin.php' : './');
            }
            note_attempt($kE); note_attempt($kI);
            $err = t('login_bad');
        }
    }
    page_start(t('login'), ['wrap' => 'narrow']);
    ?>
    <div class="auth">
      <div class="eyebrow"><?= h(t('area')) ?></div>
      <h1><?= h(t('login')) ?></h1>
      <p class="muted"><?= h(t('login_intro')) ?></p>
      <?php if ($err): ?><div class="flash err" role="alert"><?= h($err) ?></div><?php endif; ?>
      <form method="post" class="form">
        <?= csrf_field() ?>
        <label><?= h(t('email')) ?><input type="email" name="email" value="<?= h($email) ?>" autocomplete="username" required autofocus></label>
        <label><?= h(t('password')) ?><input type="password" name="password" autocomplete="current-password" required></label>
        <button class="btn gold" type="submit"><?= h(t('login')) ?></button>
      </form>
      <p><a href="./?p=forgot"><?= h(t('forgot')) ?></a></p>
      <p class="small muted"><?= t('no_account') ?></p>
    </div>
    <?php
    page_end();
}

// ------------------------------------------------------------------
function page_forgot(): void {
    $sent = false;
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        check_csrf();
        $email = post('email');
        $kI = 'forgotip:' . client_ip();
        $kE = 'forgot:' . mb_strtolower($email);
        if (!too_many($kI, 10, 3600) && !too_many($kE, 3, 3600)) {
            note_attempt($kI); note_attempt($kE);
            $m = $email !== '' ? member_by_email($email) : null;
            if ($m && $m['membership_status'] !== 'removed') {
                $raw = make_token((int)$m['id'], 'reset');
                $link = token_link($raw);
                $body = "Почитувани " . $m['first_name'] . " " . $m['last_name'] . ",\n\n"
                    . "За членскиот простор на МАД е побарана нова лозинка. Отворете ја оваа врска (важи " . cfg('reset_minutes') . " минути):\n"
                    . $link . "\n\n"
                    . "Ако не сте го побарале ова, едноставно занемарете ја пораката – лозинката останува иста.\n\n"
                    . "Македонско археолошко друштво\n\n--\n"
                    . "A new password was requested for your MAD members’ area account. Open the link above (valid for " . cfg('reset_minutes') . " minutes). If you did not request it, ignore this message.\n";
                send_mail($m['email'], 'МАД – нова лозинка', $body);
                audit(null, (int)$m['id'], 'reset_request');
            }
        }
        $sent = true;
    }
    page_start(t('forgot_title'), ['wrap' => 'narrow']);
    ?>
    <div class="auth">
      <div class="eyebrow"><?= h(t('area')) ?></div>
      <h1><?= h(t('forgot_title')) ?></h1>
      <?php if ($sent): ?>
        <div class="flash ok" role="status"><?= h(t('forgot_sent')) ?></div>
        <p><a href="./?p=login">← <?= h(t('login')) ?></a></p>
      <?php else: ?>
        <p class="muted"><?= h(t('forgot_intro')) ?></p>
        <form method="post" class="form">
          <?= csrf_field() ?>
          <label><?= h(t('email')) ?><input type="email" name="email" autocomplete="email" required autofocus></label>
          <button class="btn gold" type="submit"><?= h(t('forgot_send')) ?></button>
        </form>
        <p><a href="./?p=login">← <?= h(t('login')) ?></a></p>
      <?php endif; ?>
    </div>
    <?php
    page_end();
}

// ------------------------------------------------------------------
function page_set(): void {
    $raw = (string)($_GET['t'] ?? '');
    $tok = find_token($raw);
    $err = '';
    if ($tok && $_SERVER['REQUEST_METHOD'] === 'POST') {
        check_csrf();
        $a = (string)($_POST['password'] ?? '');
        $b = (string)($_POST['password2'] ?? '');
        if (mb_strlen($a) < cfg('min_password_length')) $err = t('set_short');
        elseif ($a !== $b) $err = t('set_mismatch');
        else {
            db()->prepare("UPDATE members SET password_hash = ?, updated_at = datetime('now') WHERE id = ?")
                ->execute([password_hash($a, PASSWORD_DEFAULT), $tok['member_id']]);
            db()->prepare('UPDATE tokens SET used_at = ? WHERE id = ?')->execute([time(), $tok['id']]);
            audit((int)$tok['member_id'], (int)$tok['member_id'], 'password_set', $tok['purpose']);
            login_user(member((int)$tok['member_id']));
            flash(t('set_done'));
            redirect('./');
        }
    }
    page_start(t('set_title'), ['wrap' => 'narrow']);
    ?>
    <div class="auth">
      <div class="eyebrow"><?= h(t('area')) ?></div>
      <h1><?= h(t('set_title')) ?></h1>
      <?php if (!$tok): ?>
        <div class="flash err" role="alert"><?= h(t('set_bad_link')) ?></div>
        <p><a href="./?p=forgot"><?= h(t('forgot')) ?></a></p>
      <?php else: $m = member((int)$tok['member_id']); ?>
        <p><strong><?= h(full_name($m)) ?></strong> · <?= h($m['email']) ?></p>
        <p class="muted"><?= h(t('set_intro', cfg('min_password_length'))) ?></p>
        <?php if ($err): ?><div class="flash err" role="alert"><?= h($err) ?></div><?php endif; ?>
        <form method="post" class="form">
          <?= csrf_field() ?>
          <input type="email" name="username" value="<?= h($m['email']) ?>" autocomplete="username" hidden>
          <label><?= h(t('new_pw')) ?><input type="password" name="password" minlength="<?= (int)cfg('min_password_length') ?>" autocomplete="new-password" required autofocus></label>
          <label><?= h(t('password2')) ?><input type="password" name="password2" minlength="<?= (int)cfg('min_password_length') ?>" autocomplete="new-password" required></label>
          <button class="btn gold" type="submit"><?= h(t('set_save')) ?></button>
        </form>
      <?php endif; ?>
    </div>
    <?php
    page_end();
}

// ------------------------------------------------------------------
function action_photo(): void {
    $u = require_login();
    check_csrf();
    $target = (int)$u['id'];
    if (!empty($_POST['member_id']) && (int)$u['is_admin'] === 1) $target = (int)$_POST['member_id'];
    $ok = save_photo($target, $_FILES['photo'] ?? null);
    if ($ok) { audit((int)$u['id'], $target, 'photo'); flash(t('photo_saved')); }
    else flash(t('photo_bad'), 'err');
    redirect($target === (int)$u['id'] && empty($_POST['back']) ? './#photo' : 'admin.php?p=member&id=' . $target);
}

function save_photo(int $memberId, ?array $f): bool {
    if (!$f || ($f['error'] ?? 1) !== UPLOAD_ERR_OK || $f['size'] > 8 * 1024 * 1024) return false;
    $info = @getimagesize($f['tmp_name']);
    if (!$info || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG], true)) return false;
    $name = 'm' . $memberId . '-' . bin2hex(random_bytes(6)) . '.jpg';
    $dest = data_dir() . '/photos/' . $name;
    if (function_exists('imagecreatefromjpeg')) {
        $src = $info[2] === IMAGETYPE_JPEG ? @imagecreatefromjpeg($f['tmp_name']) : @imagecreatefrompng($f['tmp_name']);
        if (!$src) return false;
        // ротирање според EXIF (фотографии од телефон)
        if ($info[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
            $ex = @exif_read_data($f['tmp_name']);
            $o = (int)($ex['Orientation'] ?? 1);
            if ($o === 3) $src = imagerotate($src, 180, 0);
            elseif ($o === 6) $src = imagerotate($src, -90, 0);
            elseif ($o === 8) $src = imagerotate($src, 90, 0);
        }
        // исечок 4:5 од средината, 600×750
        $w = imagesx($src); $hh = imagesy($src);
        $tw = 600; $th = 750;
        $r = max($tw / $w, $th / $hh);
        $cw = (int)round($tw / $r); $ch = (int)round($th / $r);
        $cx = (int)max(0, ($w - $cw) / 2); $cy = (int)max(0, ($hh - $ch) / 3);
        $dst = imagecreatetruecolor($tw, $th);
        imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
        imagecopyresampled($dst, $src, 0, 0, $cx, $cy, $tw, $th, $cw, $ch);
        imagejpeg($dst, $dest, 86);
    } else {
        if ($info[2] !== IMAGETYPE_JPEG) return false;
        move_uploaded_file($f['tmp_name'], $dest);
    }
    @chmod($dest, 0600);
    $old = member($memberId)['photo'] ?? null;
    db()->prepare("UPDATE members SET photo = ?, updated_at = datetime('now') WHERE id = ?")->execute([$name, $memberId]);
    if ($old && preg_match('/^[\w.-]+$/', $old)) @unlink(data_dir() . '/photos/' . $old);
    return true;
}

// ------------------------------------------------------------------
function action_password(): void {
    $u = require_login();
    check_csrf();
    $cur = (string)($_POST['current'] ?? '');
    $a = (string)($_POST['password'] ?? '');
    $b = (string)($_POST['password2'] ?? '');
    if (!password_verify($cur, (string)$u['password_hash'])) flash(t('pw_wrong'), 'err');
    elseif (mb_strlen($a) < cfg('min_password_length')) flash(t('set_short'), 'err');
    elseif ($a !== $b) flash(t('set_mismatch'), 'err');
    else {
        db()->prepare("UPDATE members SET password_hash = ?, updated_at = datetime('now') WHERE id = ?")->execute([password_hash($a, PASSWORD_DEFAULT), $u['id']]);
        audit((int)$u['id'], (int)$u['id'], 'password_change');
        login_user(member((int)$u['id']));
        flash(t('pw_changed'));
    }
    redirect('./#account');
}

// ------------------------------------------------------------------
function page_home(): void {
    $u = require_login();
    $year = now_year();
    $st = member_state($u, $year);
    $pays = payments((int)$u['id']);
    $name = full_name($u);
    $photo = $u['photo'] ? 'photo.php?id=' . (int)$u['id'] . '&v=' . urlencode(substr($u['photo'], -10)) : '';
    $stCode = $st['code'];
    page_start(t('card'), ['body' => 'home']);
    ?>
    <div class="eyebrow"><?= h(t('area')) ?></div>
    <h1 class="hello"><?= h(t('hello', $name)) ?></h1>

    <section class="dash">
      <div class="card-col">
        <?php render_card($u, $st, $photo); ?>
        <div class="card-actions">
          <button type="button" class="btn line" id="save-card"><?= h(t('save_card')) ?></button>
          <details class="hs"><summary><?= h(t('home_screen')) ?></summary><p class="small muted"><?= h(t('home_screen_help')) ?></p></details>
        </div>
      </div>

      <div class="info-col">
        <div class="panel status-<?= h($stCode) ?>">
          <div class="panel-k"><?= h(t('status')) ?> · <?= $year ?></div>
          <?php if ($stCode === 'active'): ?>
            <p class="status-big"><span class="dot"></span><?= h(t('st_active')) ?></p>
            <?php if (!empty($st['exempt'])): ?>
              <p><?= h(t('st_exempt')) ?></p>
            <?php elseif (!empty($st['payment']['paid_on'])): ?>
              <p><?= h(t('paid_on', $year, fmt_date($st['payment']['paid_on']))) ?></p>
            <?php else: ?>
              <p><?= h(t('paid_year', $year)) ?></p>
            <?php endif; ?>
          <?php elseif ($stCode === 'unpaid'): ?>
            <p class="status-big"><span class="dot"></span><?= h(t('st_unpaid', $year)) ?></p>
            <p><?= h(t('unpaid_text', $year)) ?></p>
            <?php render_howto($year, $u); ?>
          <?php else: ?>
            <p class="status-big"><span class="dot"></span><?= h(t('st_inactive')) ?></p>
          <?php endif; ?>
        </div>

        <div class="panel">
          <div class="panel-k"><?= h(t('payments')) ?></div>
          <?php if (!$pays): ?>
            <p class="muted"><?= h(t('no_payments')) ?></p>
          <?php else: ?>
            <table class="tbl">
              <thead><tr><th><?= h(t('year')) ?></th><th><?= h(t('date')) ?></th><th class="num"><?= h(t('amount')) ?></th><th><?= h(t('method')) ?></th></tr></thead>
              <tbody>
              <?php foreach ($pays as $pp): ?>
                <tr><td class="mono"><?= (int)$pp['year'] ?></td><td><?= fmt_date($pp['paid_on']) ?></td><td class="num"><?= h(fmt_money($pp['amount'])) ?></td><td><?= h(method_label($pp['method'])) ?></td></tr>
              <?php endforeach; ?>
              </tbody>
            </table>
          <?php endif; ?>
          <?php if ($stCode !== 'unpaid'): ?>
            <details class="howto-d"><summary><?= h(t('how_to_pay')) ?></summary><?php render_howto($year + ($stCode === 'active' ? 1 : 0), $u); ?></details>
          <?php endif; ?>
        </div>

        <div class="panel">
          <div class="panel-k"><?= h(t('details')) ?></div>
          <dl class="kv">
            <dt><?= h(t('card_no')) ?></dt><dd class="mono"><?= h($u['member_no'] ?: '—') ?></dd>
            <dt><?= h(t('category')) ?></dt><dd><?= h(cat_label($u['category'])) ?></dd>
            <?php if ($u['institution']): ?><dt><?= h(t('institution')) ?></dt><dd><?= h($u['institution']) ?></dd><?php endif; ?>
            <?php if ($u['joined_year']): ?><dt><?= h(t('member_since')) ?></dt><dd class="mono"><?= (int)$u['joined_year'] ?></dd><?php endif; ?>
            <dt><?= h(t('email')) ?></dt><dd><?= h($u['email']) ?></dd>
          </dl>
          <p class="small muted"><?= t('contact_fix') ?></p>
        </div>

        <div class="panel" id="photo">
          <div class="panel-k"><?= h(t('photo')) ?></div>
          <form method="post" action="./?p=photo" enctype="multipart/form-data" class="form row">
            <?= csrf_field() ?>
            <input type="file" name="photo" accept="image/jpeg,image/png" required>
            <button class="btn line" type="submit"><?= h($u['photo'] ? t('photo_change') : t('photo_add')) ?></button>
          </form>
          <p class="small muted"><?= h(t('photo_help')) ?></p>
        </div>

        <div class="panel" id="account">
          <div class="panel-k"><?= h(t('change_pw')) ?></div>
          <form method="post" action="./?p=password" class="form">
            <?= csrf_field() ?>
            <input type="email" name="username" value="<?= h($u['email']) ?>" autocomplete="username" hidden>
            <label><?= h(t('current_pw')) ?><input type="password" name="current" autocomplete="current-password" required></label>
            <label><?= h(t('new_pw')) ?><input type="password" name="password" minlength="<?= (int)cfg('min_password_length') ?>" autocomplete="new-password" required></label>
            <label><?= h(t('password2')) ?><input type="password" name="password2" minlength="<?= (int)cfg('min_password_length') ?>" autocomplete="new-password" required></label>
            <button class="btn line" type="submit"><?= h(t('save')) ?></button>
          </form>
        </div>
      </div>
    </section>
    <?php
    page_end(['assets/card.js']);
}

function render_card(array $u, array $st, string $photo): void {
    $year = $st['year'];
    $valid = $st['code'] === 'active';
    $nameMain = full_name($u);
    $en = lang() === 'en';
    $sealText = $valid ? ($en ? 'MEMBERSHIP PAID · MEMBERSHIP PAID · ' : 'ЧЛЕНАРИНА ПЛАТЕНА · ЧЛЕНАРИНА ПЛАТЕНА · ') : ($en ? 'FEE NOT PAID · FEE NOT PAID · ' : 'НЕПЛАТЕНА ЧЛЕНАРИНА · НЕПЛАТЕНА ЧЛЕНАРИНА · ');
    $initials = implode('', array_map(fn($w) => mb_substr($w, 0, 1), array_slice(preg_split('/\s+/u', $nameMain), 0, 2)));
    ?>
    <div class="mcard <?= $valid ? 'valid' : 'invalid' ?>" id="mcard"
         data-name="<?= h($nameMain) ?>" data-no="<?= h($u['member_no'] ?: '—') ?>" data-initials="<?= h($initials) ?>"
         data-cat="<?= h(cat_label($u['category'])) ?>" data-inst="<?= h($u['institution'] ?? '') ?>"
         data-year="<?= (int)$year ?>" data-isvalid="<?= $valid ? '1' : '0' ?>" data-seal="<?= h($sealText) ?>"
         data-since="<?= h($u['joined_year'] ?: '') ?>" data-sincelabel="<?= h(t('member_since')) ?>"
         data-title="<?= h(t('card')) ?>" data-org="<?= h(t('site')) ?>" data-org2="<?= h($en ? 'Македонско археолошко друштво' : 'Macedonian Archaeological Association') ?>" data-nolabel="<?= h(t('card_no')) ?>"
         data-photo="<?= h($photo) ?>" data-file="MAD-<?= h(preg_replace('/\W+/u', '-', translit($nameMain))) ?>-<?= $year ?>.png">
      <div class="mc-meander" aria-hidden="true"></div>
      <img class="mc-mask" src="assets/mask.png" alt="" aria-hidden="true">
      <div class="mc-head">
        <img class="mc-logo" src="assets/logo.png" alt="">
        <div class="mc-org"><b><?= h(t('site')) ?></b><span><?= h($en ? 'Македонско археолошко друштво' : 'Macedonian Archaeological Association') ?></span></div>
      </div>
      <div class="mc-body">
        <div class="mc-photo"><?php if ($photo): ?><img src="<?= h($photo) ?>" alt=""><?php else: ?><span><?= h($initials) ?></span><?php endif; ?></div>
        <div class="mc-who">
          <div class="mc-kind"><?= h(t('card')) ?></div>
          <div class="mc-name"><?= h($nameMain) ?></div>
          <div class="mc-rule" aria-hidden="true"></div>
          <div class="mc-cat"><?= h(cat_label($u['category'])) ?></div>
          <?php if ($u['institution']): ?><div class="mc-inst"><?= h($u['institution']) ?></div><?php endif; ?>
          <div class="mc-meta">
            <div><span class="mc-k"><?= h(t('card_no')) ?></span><span class="mc-v"><?= h($u['member_no'] ?: '—') ?></span></div>
            <?php if ($u['joined_year']): ?><div><span class="mc-k"><?= h(t('member_since')) ?></span><span class="mc-v"><?= (int)$u['joined_year'] ?></span></div><?php endif; ?>
          </div>
        </div>
        <svg class="mc-seal" viewBox="0 0 120 120" role="img" aria-label="<?= h($valid ? t('valid_for', $year) : t('not_valid', $year)) ?>">
          <defs><path id="sealpath" d="M60,60 m-47,0 a47,47 0 1,1 94,0 a47,47 0 1,1 -94,0"/></defs>
          <circle cx="60" cy="60" r="57" class="s-ring"/>
          <circle cx="60" cy="60" r="37" class="s-ring2"/>
          <text class="s-arc"><textPath href="#sealpath" textLength="292" lengthAdjust="spacingAndGlyphs"><?= h($sealText) ?></textPath></text>
          <text x="60" y="58" class="s-year" text-anchor="middle"><?= (int)$year ?></text>
          <text x="60" y="76" class="s-sub" text-anchor="middle"><?= $valid ? '✓' : '—' ?></text>
        </svg>
      </div>
    </div>
    <?php
}

function render_howto(int $year, array $u): void {
    $en = lang() === 'en';
    $amount = in_array($u['category'], ['student', 'penzioner'], true) ? null : cfg('fee_default');
    ?>
    <dl class="slip">
      <dt><?= $en ? 'Recipient' : 'Примач' ?></dt><dd>Македонско археолошко друштво, Кеј Димитар Влахов бр. 19, Скопје</dd>
      <dt><?= $en ? 'Account' : 'Трансакциска сметка' ?></dt><dd class="mono">200000003502468</dd>
      <dt><?= $en ? 'Bank' : 'Банка' ?></dt><dd>Стопанска банка АД Скопје</dd>
      <dt><?= $en ? 'Amount' : 'Износ' ?></dt><dd><?= $amount ? h(fmt_money($amount)) : ($en ? 'reduced fee – see the Association' : 'намалена членарина – според Друштвото') ?></dd>
      <dt><?= $en ? 'Purpose' : 'Цел на дознака' ?></dt><dd>Членарина за <?= $year ?> година, МАД – <?= h($u['first_name'] . ' ' . $u['last_name']) ?></dd>
      <dt><?= $en ? 'Code · method' : 'Шифра · начин' ?></dt><dd class="mono">OTHR · 2</dd>
    </dl>
    <?php
}
