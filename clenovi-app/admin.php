<?php
declare(strict_types=1);
require __DIR__ . '/lib/app.php';
require __DIR__ . '/lib/layout.php';
require __DIR__ . '/lib/photos.php';
require __DIR__ . '/lib/card.php';
boot();
$ADMIN = require_admin();

// Администрацијата е на македонски (ја користат претседателот и благајникот).
$p = $_GET['p'] ?? 'list';
switch ($p) {
    case 'member':  admin_member($ADMIN); break;
    case 'save':    admin_save($ADMIN); break;
    case 'pay':     admin_pay($ADMIN); break;
    case 'unpay':   admin_unpay($ADMIN); break;
    case 'invite':  admin_invite($ADMIN); break;
    case 'invite_all': admin_invite_all($ADMIN); break;
    case 'delete':  admin_delete($ADMIN); break;
    case 'newqr':   check_csrf(); $mm = member((int)post('id')); if ($mm) { member_token($mm, true); audit((int)$ADMIN['id'], (int)$mm['id'], 'qr_renew'); flash('Создаден е нов QR код. Стариот веќе не важи.'); } redirect('admin.php?p=member&id=' . (int)post('id')); break;
    case 'import':  admin_import($ADMIN); break;
    case 'export':  admin_export(); break;
    case 'log':     admin_log(); break;
    case 'remind':  admin_remind($ADMIN); break;
    case 'testmail': check_csrf(); $ok = send_mail($ADMIN['email'], 'МАД – пробна порака', "Пробна порака од страницата за членови на mad.org.mk.\nАко ја гледате, праќањето пошта работи."); flash($ok ? 'Пробната порака е испратена на ' . $ADMIN['email'] . '.' : 'Пораката не можеше да се испрати. Проверете ја лозинката за апликација во lib/config.php.', $ok ? 'ok' : 'err'); redirect('admin.php'); break;
    default:        admin_list();
}

function admin_nav(string $cur): void {
    $items = ['list' => 'Членови', 'member' => '+ Нов член', 'remind' => 'Потсетник за членарина', 'import' => 'Увоз', 'log' => 'Дневник на промени'];
    echo '<nav class="subnav">';
    foreach ($items as $k => $v) {
        $href = $k === 'member' ? 'admin.php?p=member' : 'admin.php?p=' . $k;
        echo '<a href="' . $href . '"' . ($cur === $k ? ' aria-current="page"' : '') . '>' . h($v) . '</a>';
    }
    echo '<a href="admin.php?p=export">Извоз (CSV)</a></nav>';
}

function st_label(array $st): string {
    return match ($st['code']) {
        'active' => !empty($st['exempt']) ? 'Активен · ослободен' : 'Активен',
        'unpaid' => 'Неплатено',
        default  => 'Мирува',
    };
}

// ------------------------------------------------------------------
function admin_list(): void {
    $year = (int)($_GET['y'] ?? now_year());
    $q = trim((string)($_GET['q'] ?? ''));
    $f = (string)($_GET['f'] ?? '');
    $rows = db()->query("SELECT * FROM members ORDER BY last_name COLLATE NOCASE, first_name COLLATE NOCASE")->fetchAll();
    $list = []; $cnt = ['all' => 0, 'active' => 0, 'unpaid' => 0, 'inactive' => 0, 'noacc' => 0, 'photo' => 0];
    $invited = [];
    foreach (db()->query("SELECT member_id, MAX(created_at) AS t FROM log WHERE action = 'invite' AND details = 'email sent' GROUP BY member_id") as $r) { $invited[(int)$r['member_id']] = $r['t']; }
    $ret = http_build_query(array_filter(['f' => $f, 'q' => $q, 'y' => isset($_GET['y']) ? $year : null], fn($v) => $v !== null && $v !== ''));
    foreach ($rows as $m) {
        $st = member_state($m, $year);
        $acc = $m['password_hash'] ? 'yes' : 'no';
        $cnt['all']++; $cnt[$st['code']]++; if ($acc === 'no') $cnt['noacc']++; if ($m['photo']) $cnt['photo']++;
        if ($q !== '') {
            $hay = mb_strtolower($m['first_name'] . ' ' . $m['last_name'] . ' ' . $m['email'] . ' ' . $m['member_no'] . ' ' . $m['institution'] . ' ' . translit($m['first_name'] . ' ' . $m['last_name']));
            if (!str_contains($hay, mb_strtolower($q))) continue;
        }
        if ($f === 'photo' || $f === 'nophoto') { if (($f === 'photo') !== (bool)$m['photo']) continue; }
        elseif ($f === 'noacc' ? $acc !== 'no' : ($f === 'acc' ? $acc !== 'yes' : ($f !== '' && $st['code'] !== $f))) continue;
        $list[] = [$m, $st, $acc];
    }
    page_start('Администрација', ['body' => 'admin']);
    ?>
    <div class="eyebrow">Администрација</div>
    <h1>Членови</h1>
    <?php admin_nav('list'); ?>
    <form class="filters" method="get">
      <input type="hidden" name="p" value="list">
      <label>Барај<input type="search" name="q" value="<?= h($q) ?>" placeholder="име, е-пошта, број…"></label>
      <label>Година<select name="y"><?php for ($yy = now_year() + 1; $yy >= now_year() - 6; $yy--): ?><option<?= $yy === $year ? ' selected' : '' ?>><?= $yy ?></option><?php endfor; ?></select></label>
      <label>Прикажи<select name="f">
        <option value="">сите (<?= $cnt['all'] ?>)</option>
        <option value="active"<?= $f === 'active' ? ' selected' : '' ?>>активни (<?= $cnt['active'] ?>)</option>
        <option value="unpaid"<?= $f === 'unpaid' ? ' selected' : '' ?>>неплатено за <?= $year ?> (<?= $cnt['unpaid'] ?>)</option>
        <option value="inactive"<?= $f === 'inactive' ? ' selected' : '' ?>>мируваат (<?= $cnt['inactive'] ?>)</option>
        <option value="acc"<?= $f === 'acc' ? ' selected' : '' ?>>со лозинка (<?= $cnt['all'] - $cnt['noacc'] ?>)</option>
        <option value="noacc"<?= $f === 'noacc' ? ' selected' : '' ?>>без лозинка (<?= $cnt['noacc'] ?>)</option>
        <option value="photo"<?= $f === 'photo' ? ' selected' : '' ?>>со фотографија (<?= $cnt['photo'] ?>)</option>
        <option value="nophoto"<?= $f === 'nophoto' ? ' selected' : '' ?>>без фотографија (<?= $cnt['all'] - $cnt['photo'] ?>)</option>
      </select></label>
      <button class="btn line" type="submit">Прикажи</button>
    </form>

    <div class="stats">
      <div><b><?= $cnt['all'] ?></b><span>членови</span></div>
      <div><b><?= $cnt['active'] ?></b><span>активни <?= $year ?></span></div>
      <div><b><?= $cnt['unpaid'] ?></b><span>неплатено <?= $year ?></span></div>
      <div><b><?= $cnt['all'] - $cnt['noacc'] ?></b><span>со поставена лозинка</span></div>
      <div><b><?= $cnt['photo'] ?></b><span>со фотографија</span></div>
    </div>

    <div class="tbl-wrap">
    <table class="tbl admin-tbl">
      <thead><tr><th>Бр.</th><th>Фото</th><th>Член</th><th>Вид</th><th>Статус <?= $year ?></th><th>Уплата <?= $year ?></th><th>Најава</th></tr></thead>
      <tbody>
      <?php foreach ($list as [$m, $st, $acc]): ?>
        <tr id="m<?= (int)$m['id'] ?>">
          <td class="mono"><?= h($m['member_no']) ?></td>
          <td class="ph-cell"><?php if ($m['photo']): ?><img class="ph-thumb" src="photo.php?id=<?= (int)$m['id'] ?>&amp;v=<?= h(substr($m['photo'], -10)) ?>" alt="" loading="lazy" title="Има фотографија"><?php else: ?><span class="ph-none" title="Нема фотографија">—</span><?php endif; ?></td>
          <td><a href="admin.php?p=member&id=<?= (int)$m['id'] ?>"><strong><?= h($m['last_name'] . ' ' . $m['first_name']) ?></strong></a><br><span class="small muted"><?= h($m['email'] ?: 'нема е-пошта') ?></span></td>
          <td><?= h(cat_label($m['category'])) ?><?= (int)$m['is_admin'] ? ' <span class="tag">админ</span>' : '' ?></td>
          <td><span class="pill <?= h($st['code']) ?>"><?= h(st_label($st)) ?></span></td>
          <td><?php if ($st['payment']): ?><?= fmt_date($st['payment']['paid_on']) ?> · <?= h(fmt_money($st['payment']['amount'])) ?>
            <?php elseif ($st['code'] !== 'inactive' && empty($st['exempt'])): ?>
            <details class="qpay"><summary>+ Евидентирај уплата</summary>
              <form method="post" action="admin.php?p=pay" class="qpay-form">
                <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$m['id'] ?>"><input type="hidden" name="year" value="<?= $year ?>"><input type="hidden" name="back" value="list">
                <label>Платено на<input type="date" name="paid_on" value="<?= date('Y-m-d') ?>" required></label>
                <label>Износ<input type="number" name="amount" min="0" step="1" value="<?= in_array($m['category'], ['student', 'penzioner'], true) ? '' : (int)cfg('fee_default') ?>"></label>
                <label>Начин<select name="method"><option value="bank">Банка</option><option value="cash">Во готово</option><option value="other">Друго</option></select></label>
                <button class="btn gold" type="submit">Зачувај – <?= $year ?></button>
              </form>
            </details>
            <?php else: ?>—<?php endif; ?></td>
          <td class="small"><?php if ($acc === 'yes'): ?><?= $m['last_login'] ? fmt_date($m['last_login']) : 'лозинка поставена' ?>
            <?php else: $inv = $invited[(int)$m['id']] ?? null; ?><span class="muted">нема лозинка</span>
            <br><?= $inv ? '<span class="inv-sent">покана: ' . h(date('d.m.Y H:i', strtotime($inv . ' UTC'))) . '</span>' : '<span class="muted">без покана</span>' ?>
            <?php if ($m['email'] && $m['membership_status'] !== 'removed'): ?>
            <form method="post" action="admin.php?p=invite" class="inv-one">
              <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$m['id'] ?>"><input type="hidden" name="back" value="list"><input type="hidden" name="ret" value="<?= h($ret) ?>">
              <button class="btn line sm" type="submit"><?= $inv ? 'Испрати повторно' : 'Испрати покана' ?></button>
            </form>
            <?php endif; ?>
          <?php endif; ?></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$list): ?><tr><td colspan="7" class="muted">Нема членови за овој избор.</td></tr><?php endif; ?>
      </tbody>
    </table>
    </div>

    <form method="post" action="admin.php?p=testmail" class="panel invite-all">
      <?= csrf_field() ?>
      <div class="panel-k">Е-пошта</div>
      <p class="small">Пораките се праќаат од <strong><?= h(cfg('mail_from')) ?></strong>. Пред поканите, проверете дали праќањето работи.</p>
      <button class="btn line" type="submit">Испрати пробна порака до мене</button>
    </form>
    <?php if ($cnt['noacc'] > 0): ?>
    <form method="post" action="admin.php?p=invite_all" class="panel invite-all">
      <?= csrf_field() ?>
      <div class="panel-k">Покани</div>
      <p>Испрати покана за поставување лозинка до членовите што имаат е-пошта, а уште немаат лозинка и не добиле покана во последните 7 дена. Се праќаат најмногу 20 покани одеднаш; ако останат уште, копчето притиснете го повторно.</p>
      <button class="btn gold" type="submit">Испрати покани</button>
    </form>
    <?php endif; ?>
    <?php
    page_end();
}

// ------------------------------------------------------------------
function admin_member(array $A): void {
    $id = (int)($_GET['id'] ?? 0);
    $m = $id ? member($id) : null;
    if ($id && !$m) { http_response_code(404); exit('Нема таков член.'); }
    $new = !$m;
    $m = $m ?? ['id' => 0, 'member_no' => next_member_no(), 'first_name' => '', 'last_name' => '', 'first_name_en' => '', 'last_name_en' => '', 'email' => '', 'phone' => '', 'category' => 'redoven', 'institution' => '', 'title' => '', 'joined_year' => now_year(), 'fee_exempt' => 0, 'membership_status' => 'member', 'gender' => '', 'is_admin' => 0, 'notes' => '', 'photo' => null, 'password_hash' => null, 'last_login' => null];
    $pays = $new ? [] : payments((int)$m['id']);
    $link = $_SESSION['last_link'][$m['id']] ?? null;
    page_start($new ? 'Нов член' : $m['first_name'] . ' ' . $m['last_name'], ['body' => 'admin']);
    ?>
    <div class="eyebrow">Администрација</div>
    <h1><?= $new ? 'Нов член' : h($m['first_name'] . ' ' . $m['last_name']) ?></h1>
    <?php admin_nav($new ? 'member' : ''); ?>

    <div class="admin-grid">
      <form method="post" action="admin.php?p=save" class="panel form">
        <?= csrf_field() ?>
        <input type="hidden" name="id" value="<?= (int)$m['id'] ?>">
        <div class="panel-k">Податоци за членот</div>
        <div class="two">
          <label>Име<input name="first_name" value="<?= h($m['first_name']) ?>" required></label>
          <label>Презиме<input name="last_name" value="<?= h($m['last_name']) ?>" required></label>
        </div>
        <div class="two">
          <label>Име (латиница)<input name="first_name_en" value="<?= h($m['first_name_en']) ?>" placeholder="<?= h(translit($m['first_name'])) ?>"></label>
          <label>Презиме (латиница)<input name="last_name_en" value="<?= h($m['last_name_en']) ?>" placeholder="<?= h(translit($m['last_name'])) ?>"></label>
        </div>
        <p class="small muted hint">Латиница: празно = автоматски од кирилица (за картичката на англиски).</p>
        <div class="two">
          <label>Е-пошта<input type="email" name="email" value="<?= h($m['email']) ?>"></label>
          <label>Телефон<input name="phone" value="<?= h($m['phone']) ?>"></label>
        </div>
        <div class="two">
          <label>Број на член<input name="member_no" value="<?= h($m['member_no']) ?>"></label>
          <label>Член од (година)<input type="number" name="joined_year" min="1970" max="2100" value="<?= h($m['joined_year']) ?>"></label>
        </div>
        <div class="two">
          <label>Вид членство<select name="category"><?php foreach (categories() as $c): ?><option value="<?= $c ?>"<?= $m['category'] === $c ? ' selected' : '' ?>><?= h(cat_label($c)) ?></option><?php endforeach; ?></select></label>
          <label>Членство<select name="membership_status">
            <option value="member"<?= $m['membership_status'] === 'member' ? ' selected' : '' ?>>член</option>
            <option value="paused"<?= $m['membership_status'] === 'paused' ? ' selected' : '' ?>>мирува</option>
            <option value="removed"<?= $m['membership_status'] === 'removed' ? ' selected' : '' ?>>престанато (без пристап)</option>
          </select></label>
        </div>
        <label>Институција<input name="institution" value="<?= h($m['institution']) ?>"></label>
        <label class="check"><input type="checkbox" name="fee_exempt" value="1"<?= (int)$m['fee_exempt'] ? ' checked' : '' ?>> Ослободен од членарина (на пр. почесен член)</label>
        <label class="check"><input type="checkbox" name="is_admin" value="1"<?= (int)$m['is_admin'] ? ' checked' : '' ?>> Администратор (може да ги уредува членовите и уплатите)</label>
        <label>Забелешка (ја гледаат само администраторите)<textarea name="notes" rows="2"><?= h($m['notes']) ?></textarea></label>
        <button class="btn gold" type="submit"><?= $new ? 'Создај член' : 'Зачувај' ?></button>
      </form>

      <?php if (!$new): ?>
      <div>
        <div class="panel adm-card-panel">
          <div class="panel-k">Членска картичка – како ја гледа членот</div>
          <?php $cst = member_state($m, now_year()); render_card($m, $cst, $m['photo'] ? 'photo.php?id=' . (int)$m['id'] . '&v=' . urlencode(substr($m['photo'], -10)) : ''); ?>
          <div class="card-actions">
            <button type="button" class="btn line sm" id="flip-card" data-qr="<?= h(t('show_qr')) ?>" data-card="<?= h(t('show_card')) ?>"><?= h(t('show_qr')) ?></button>
            <button type="button" class="btn line sm" id="save-card"><?= h(t('save_card')) ?></button>
          </div>
        </div>
        <div class="panel pay-panel">
          <div class="panel-k">Уплати на членарина</div>
          <table class="tbl">
            <thead><tr><th>Година</th><th>Датум</th><th class="num">Износ</th><th>Начин</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($pays as $pp): ?>
              <tr>
                <td class="mono"><?= (int)$pp['year'] ?></td><td><?= fmt_date($pp['paid_on']) ?></td><td class="num"><?= h(fmt_money($pp['amount'])) ?></td>
                <td><?= h(method_label($pp['method'])) ?><?= $pp['note'] ? '<br><span class="small muted">' . h($pp['note']) . '</span>' : '' ?></td>
                <td><form method="post" action="admin.php?p=unpay" class="inline confirm" data-confirm="Да се избрише уплатата за <?= (int)$pp['year'] ?>?"><?= csrf_field() ?><input type="hidden" name="pid" value="<?= (int)$pp['id'] ?>"><button class="linkish danger" type="submit">избриши</button></form></td>
              </tr>
            <?php endforeach; ?>
            <?php if (!$pays): ?><tr><td colspan="5" class="muted">Нема евидентирани уплати.</td></tr><?php endif; ?>
            </tbody>
          </table>
          <form method="post" action="admin.php?p=pay" class="form pay-form">
            <?= csrf_field() ?>
            <input type="hidden" name="id" value="<?= (int)$m['id'] ?>">
            <div class="four">
              <label>За година<input type="number" name="year" value="<?= now_year() ?>" min="1970" max="2100" required></label>
              <label>Платено на<input type="date" name="paid_on" value="<?= date('Y-m-d') ?>"></label>
              <label>Износ (МКД)<input type="number" name="amount" step="1" min="0" value="<?= in_array($m['category'], ['student', 'penzioner'], true) ? '' : (int)cfg('fee_default') ?>"></label>
              <label>Начин<select name="method"><option value="bank">Банка</option><option value="cash">Во готово</option><option value="other">Друго</option></select></label>
            </div>
            <label>Забелешка<input name="note" placeholder="на пр. бр. на извод, уплатено со…"></label>
            <button class="btn gold" type="submit">Евидентирај уплата</button>
          </form>
        </div>

        <div class="panel">
          <div class="panel-k">Пристап до страницата за членови</div>
          <p><?= $m['password_hash'] ? 'Членот има поставено лозинка' . ($m['last_login'] ? ', последна најава ' . fmt_date($m['last_login']) : '') . '.' : 'Членот уште нема поставено лозинка.' ?></p>
          <form method="post" action="admin.php?p=invite" class="inline">
            <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$m['id'] ?>">
            <button class="btn line" type="submit"><?= $m['password_hash'] ? 'Промени лозинка' : 'Испрати покана' ?></button>
          </form>
          <?php if ($link): ?>
            <p class="small">Врската (можете да ја испратите и сами, на пр. по Viber; важи <?= (int)(cfg('invite_hours') / 24) ?> дена):</p>
            <input class="copy-in mono" readonly value="<?= h($link) ?>">
          <?php endif; ?>
        </div>

        <div class="panel">
          <div class="panel-k">QR код за проверка</div>
          <?php $vu = verify_url(member_token($m)); ?>
          <p class="small">Страница за проверка (ја отвора QR-кодот на картичката): <a href="<?= h($vu) ?>" target="_blank" rel="noopener"><?= h(preg_replace('#^https?://#', '', $vu)) ?></a></p>
          <form method="post" action="admin.php?p=newqr" class="inline confirm" data-confirm="Да се создаде нов QR код? Стариот (на зачуваните картички) повеќе нема да важи.">
            <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$m['id'] ?>">
            <button class="btn line" type="submit">Нов QR код (ако картичката е изгубена)</button>
          </form>
        </div>

        <div class="panel">
          <div class="panel-k">Фотографија</div>
          <?php if ($m['photo']): ?><img class="adm-photo" src="photo.php?id=<?= (int)$m['id'] ?>&v=<?= h(substr($m['photo'], -10)) ?>" alt=""><?php endif; ?>
          <?php render_photo_form((int)$m['id'], (bool)$m['photo'], true); ?>
        </div>
        <?php crop_dialog(); ?>

        <?php if ((int)$m['id'] !== (int)$A['id']): ?>
        <form method="post" action="admin.php?p=delete" class="panel confirm" data-confirm="Трајно да се избрише членот <?= h($m['first_name'] . ' ' . $m['last_name']) ?> со сите уплати? Ова не може да се врати.">
          <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$m['id'] ?>">
          <div class="panel-k">Бришење</div>
          <p class="small muted">Наместо бришење, обично е подобро членството да се стави на „мирува“ или „престанато“ – така историјата на уплати останува.</p>
          <button class="linkish danger" type="submit">Трајно избриши го членот</button>
        </form>
        <?php endif; ?>
      </div>
      <?php endif; ?>
    </div>
    <?php
    page_end(['assets/admin.js', 'assets/crop.js', 'assets/qrcode.js', 'assets/card.js']);
}

function admin_save(array $A): void {
    check_csrf();
    $id = (int)post('id');
    $email = post('email');
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) { flash('Е-поштата не е во исправен облик.', 'err'); redirect('admin.php?p=member' . ($id ? '&id=' . $id : '')); }
    $cat = in_array(post('category'), categories(), true) ? post('category') : 'redoven';
    $ms = in_array(post('membership_status'), ['member', 'paused', 'removed'], true) ? post('membership_status') : 'member';
    $isAdmin = post('is_admin') === '1' ? 1 : 0;
    if ($id === (int)$A['id'] && !$isAdmin) { flash('Не можете сами себе да си го одземете правото на администратор.', 'err'); $isAdmin = 1; }
    $vals = [
        post('member_no') ?: null, post('first_name'), post('last_name'), post('first_name_en') ?: null, post('last_name_en') ?: null,
        $email ?: null, post('phone') ?: null, $cat, post('institution') ?: null, post('joined_year') !== '' ? (int)post('joined_year') : null,
        post('fee_exempt') === '1' ? 1 : 0, $ms, $isAdmin, post('notes') ?: null,
        ($id ? (member($id)['gender'] ?? null) : null),
    ];
    try {
        if ($id) {
            $before = member($id);
            db()->prepare("UPDATE members SET member_no=?, first_name=?, last_name=?, first_name_en=?, last_name_en=?, email=?, phone=?, category=?, institution=?, joined_year=?, fee_exempt=?, membership_status=?, is_admin=?, notes=?, gender=?, updated_at=datetime('now') WHERE id=?")
                ->execute([...$vals, $id]);
            $changed = [];
            foreach (['member_no','first_name','last_name','email','category','institution','joined_year','fee_exempt','membership_status','is_admin','gender'] as $k) {
                $after = member($id)[$k];
                if ((string)$before[$k] !== (string)$after) $changed[] = "$k: " . $before[$k] . ' → ' . $after;
            }
            if ($ms === 'removed') db()->prepare('UPDATE tokens SET used_at = ? WHERE member_id = ? AND used_at IS NULL')->execute([time(), $id]);
            audit((int)$A['id'], $id, 'edit', implode('; ', $changed));
        } else {
            db()->prepare("INSERT INTO members (member_no, first_name, last_name, first_name_en, last_name_en, email, phone, category, institution, joined_year, fee_exempt, membership_status, is_admin, notes, gender) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)")
                ->execute($vals);
            $id = (int)db()->lastInsertId();
            audit((int)$A['id'], $id, 'create', post('first_name') . ' ' . post('last_name'));
        }
    } catch (PDOException $e) {
        flash(str_contains($e->getMessage(), 'UNIQUE') ? 'Веќе постои член со таа е-пошта или тој број на член.' : 'Грешка при зачувување.', 'err');
        redirect('admin.php?p=member' . ($id ? '&id=' . $id : ''));
    }
    flash('Зачувано.');
    redirect('admin.php?p=member&id=' . $id);
}

function admin_pay(array $A): void {
    check_csrf();
    $id = (int)post('id');
    $year = (int)post('year');
    if (!member($id) || $year < 1970 || $year > 2100) { flash('Неисправни податоци.', 'err'); redirect('admin.php?p=member&id=' . $id); }
    if (payment_for_year($id, $year)) { flash('Веќе има евидентирана уплата за ' . $year . '. Ако треба, избришете ја старата.', 'err'); redirect('admin.php?p=member&id=' . $id); }
    $paid = post('paid_on'); $paid = preg_match('/^\d{4}-\d{2}-\d{2}$/', $paid) ? $paid : null;
    $method = in_array(post('method'), ['bank', 'cash', 'other'], true) ? post('method') : 'bank';
    db()->prepare('INSERT INTO payments(member_id, year, amount, paid_on, method, note, recorded_by) VALUES (?,?,?,?,?,?,?)')
        ->execute([$id, $year, post('amount') !== '' ? (float)post('amount') : null, $paid, $method, post('note') ?: null, $A['id']]);
    audit((int)$A['id'], $id, 'payment_add', "$year · " . post('amount') . " · $paid · $method");
    flash('Уплатата за ' . $year . ' е евидентирана – ' . member($id)['first_name'] . ' ' . member($id)['last_name'] . '.');
    redirect(post('back') === 'list' ? 'admin.php?y=' . $year : 'admin.php?p=member&id=' . $id);
}

function admin_unpay(array $A): void {
    check_csrf();
    $st = db()->prepare('SELECT * FROM payments WHERE id = ?'); $st->execute([(int)post('pid')]);
    $pp = $st->fetch();
    if ($pp) {
        db()->prepare('DELETE FROM payments WHERE id = ?')->execute([$pp['id']]);
        audit((int)$A['id'], (int)$pp['member_id'], 'payment_delete', $pp['year'] . ' · ' . $pp['amount'] . ' · ' . $pp['paid_on']);
        flash('Уплатата за ' . $pp['year'] . ' е избришана.');
    }
    redirect('admin.php?p=member&id=' . (int)($pp['member_id'] ?? 0));
}

function admin_invite(array $A): void {
    check_csrf();
    $m = member((int)post('id'));
    if (!$m) redirect('admin.php');
    if ($m['membership_status'] === 'removed') { flash('Членството е престанато – прво сменете го статусот.', 'err'); redirect('admin.php?p=member&id=' . $m['id']); }
    $r = send_invite($m, (int)$A['id']);
    $_SESSION['last_link'][$m['id']] = $r['link'];
    if (post('back') === 'list') {
        $name = $m['first_name'] . ' ' . $m['last_name'];
        flash($r['ok'] ? 'Поканата е испратена до ' . $name . ' (' . $m['email'] . ').' : 'Поканата до ' . $name . ' не можеше да се испрати. Отворете ја страницата на членот за да ја копирате врската.', $r['ok'] ? 'ok' : 'err');
        parse_str((string)post('ret'), $qs);
        $qs = array_intersect_key($qs, ['f' => 1, 'q' => 1, 'y' => 1]);
        redirect('admin.php' . ($qs ? '?' . http_build_query($qs) : '') . '#m' . (int)$m['id']);
    }
    flash($r['ok'] ? 'Пораката е испратена на ' . $m['email'] . '.' : ($m['email'] ? 'Пораката не можеше да се испрати. Копирајте ја врската подолу и испратете ја сами.' : 'Членот нема е-пошта. Копирајте ја врската подолу и испратете ја сами.'), $r['ok'] ? 'ok' : 'err');
    redirect('admin.php?p=member&id=' . $m['id']);
}

function admin_invite_all(array $A): void {
    check_csrf();
    @ignore_user_abort(true);
    @set_time_limit(300);
    // прескокни ги членовите на кои поканата е навистина испратена во последните 7 дена
    $rows = db()->query("SELECT m.* FROM members m WHERE m.email IS NOT NULL AND m.email <> '' AND m.password_hash IS NULL AND m.membership_status <> 'removed'
        AND NOT EXISTS (SELECT 1 FROM log l WHERE l.member_id = m.id AND l.action = 'invite' AND l.details = 'email sent' AND l.created_at > datetime('now', '-7 days'))
        ORDER BY m.last_name COLLATE NOCASE, m.first_name COLLATE NOCASE")->fetchAll();
    $batch = array_slice($rows, 0, 20);
    $sent = []; $failed = [];
    foreach ($batch as $m) {
        $name = $m['first_name'] . ' ' . $m['last_name'];
        if (send_invite($m, (int)$A['id'])['ok']) $sent[] = $name; else $failed[] = $name;
        usleep(300000);
    }
    $left = count($rows) - count($batch);
    flash('Испратени покани: ' . count($sent) . ($sent ? ' – ' . implode(', ', $sent) : '') . '.'
        . ($failed ? ' Неуспешни: ' . implode(', ', $failed) . '.' : '')
        . ($left > 0 ? " Преостануваат уште $left – притиснете „Испрати покани“ повторно." : ' Поканите се испратени до сите.'), $failed ? 'err' : 'ok');
    redirect('admin.php?f=noacc');
}

function admin_delete(array $A): void {
    check_csrf();
    $m = member((int)post('id'));
    if ($m && (int)$m['id'] !== (int)$A['id']) {
        if ($m['photo'] && preg_match('/^[\w.-]+$/', $m['photo'])) @unlink(data_dir() . '/photos/' . $m['photo']);
        db()->prepare('DELETE FROM members WHERE id = ?')->execute([$m['id']]);
        audit((int)$A['id'], null, 'delete', $m['first_name'] . ' ' . $m['last_name'] . ' (' . $m['member_no'] . ')');
        flash('Членот е избришан.');
    }
    redirect('admin.php');
}

// ------------------------------------------------------------------
// Увоз од CSV (Excel → „Зачувај како“ → CSV UTF-8)
function import_columns(): array {
    return [
        'member_no'   => ['бр', 'број', 'бр. на член', 'број на член', 'member_no', 'no', 'id', 'ред. бр'],
        'first_name'  => ['име', 'first_name', 'first name', 'name'],
        'last_name'   => ['презиме', 'last_name', 'last name', 'surname'],
        'full_name'   => ['име и презиме', 'презиме и име', 'full name'],
        'email'       => ['е-пошта', 'email', 'e-mail', 'е-маил', 'емаил', 'мејл', 'e-пошта', 'e-адреса', 'е-адреса'],
        'phone'       => ['телефон', 'тел', 'тел.', 'phone'],
        'category'    => ['вид', 'вид членство', 'категорија', 'category'],
        'institution' => ['институција', 'работно место', 'institution'],
        'joined_year' => ['член од', 'година на зачленување', 'зачленет', 'joined', 'joined_year'],
        'notes'       => ['забелешка', 'notes'],
        'gender'      => ['пол', 'gender', 'sex'],
    ];
}

function guess_category(string $v): string {
    $v = mb_strtolower(trim($v));
    return match (true) {
        str_contains($v, 'почес') || str_contains($v, 'honor') => 'pocesen',
        str_contains($v, 'надвор') || str_contains($v, 'assoc') => 'nadvoresen',
        str_contains($v, 'пенз') || str_contains($v, 'retir') => 'penzioner',
        str_contains($v, 'студ') || str_contains($v, 'stud') => 'student',
        default => 'redoven',
    };
}

// Една ќелија за година: „1000 (29.10.24)“, „(02.05.19)“, „15.03.2025“, „500“, „да“; „/“ или празно = неплатено.
function import_pay_cell(string $v, int $year): ?array {
    $v = trim(preg_replace('/\s+/u', ' ', $v));
    if ($v === '' || in_array(mb_strtolower($v), ['/', 'не', 'no', '0', '-', '—', 'x'], true)) return null;
    $amount = null; $date = null;
    if (preg_match('/^\(?\s*(\d{3,5})(?:[.,]0+)?\s*\)?(?=\s|\(|$)/u', $v, $m)) $amount = (float)$m[1];
    if (preg_match('/(\d{1,2})\.(\d{1,2})\.(\d{4}|\d{2})(?!\d)/', $v, $d)) {
        $yy = strlen($d[3]) === 2 ? 2000 + (int)$d[3] : (int)$d[3];
        if (checkdate((int)$d[2], (int)$d[1], $yy)) $date = sprintf('%04d-%02d-%02d', $yy, $d[2], $d[1]);
    } elseif (preg_match('/(\d{4})-(\d{2})-(\d{2})/', $v, $d) && checkdate((int)$d[2], (int)$d[3], (int)$d[1])) {
        $date = $d[0];
    }
    return ['year' => $year, 'paid_on' => $date, 'amount' => $amount, 'raw' => $v];
}

function import_gender(string $v): string {
    $v = mb_strtolower(trim($v));
    if (in_array($v, ['м', 'm', 'машки', 'маж', 'male'], true)) return 'M';
    if (in_array($v, ['ж', 'f', 'женски', 'жена', 'female'], true)) return 'F';
    return '';
}

function import_parse(string $raw, string &$err): array {
    $raw = preg_replace('/^\xEF\xBB\xBF/', '', $raw);
    if (!mb_check_encoding($raw, 'UTF-8')) $raw = mb_convert_encoding($raw, 'UTF-8', 'Windows-1251');
    $first = strtok($raw, "\n");
    $delim = substr_count($first, ';') > substr_count($first, ',') ? ';' : (substr_count($first, "\t") > substr_count($first, ',') ? "\t" : ',');
    $lines = array_map(fn($l) => str_getcsv($l, $delim, '"', '\\'), preg_split('/\r\n|\n|\r/', trim($raw)));
    $head = array_map(fn($x) => mb_strtolower(trim((string)$x)), array_shift($lines));
    $map = []; $years = [];
    foreach ($head as $i => $hname) {
        foreach (import_columns() as $k => $aliases) if (in_array($hname, $aliases, true)) $map[$k] = $i;
        if (preg_match('/^(?:членарина|платено|уплата|paid)?\s*((?:19|20)\d{2})(?:\.0)?$/u', $hname, $mm)) $years[$i] = (int)$mm[1];
    }
    if (!isset($map['first_name'], $map['last_name']) && !isset($map['full_name'])) { $err = 'Не ги најдов колоните „Име“ и „Презиме“ во првиот ред.'; return []; }
    $rows = [];
    foreach ($lines as $l) {
        if (!array_filter($l, fn($x) => trim((string)$x) !== '')) continue;
        $g = fn($k) => isset($map[$k]) ? trim(preg_replace('/\s+/u', ' ', (string)($l[$map[$k]] ?? ''))) : '';
        $fn = $g('first_name'); $ln = $g('last_name');
        if ($fn === '' && $g('full_name') !== '') { $parts = preg_split('/\s+/u', $g('full_name')); $ln = array_pop($parts); $fn = implode(' ', $parts); }
        if ($fn === '' && $ln === '') continue;
        $pays = [];
        foreach ($years as $i => $y) { $pp = import_pay_cell((string)($l[$i] ?? ''), $y); if ($pp) $pays[] = $pp; }
        $email = $g('email');
        $rows[] = ['member_no' => $g('member_no'), 'first_name' => $fn, 'last_name' => $ln, 'email' => filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : '',
            'phone' => $g('phone'), 'category' => guess_category($g('category')), 'institution' => $g('institution'), 'joined_year' => (int)$g('joined_year') ?: null,
            'notes' => $g('notes'), 'gender' => import_gender($g('gender')), 'pays' => $pays];
    }
    return $rows;
}

function admin_import(array $A): void {
    $preview = null; $err = '';
    $ready = data_dir() . '/uvoz.csv';
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && (isset($_FILES['csv']) || post('ready') === '1')) {
        check_csrf();
        $raw = post('ready') === '1' ? (is_file($ready) ? file_get_contents($ready) : '') : @file_get_contents($_FILES['csv']['tmp_name']);
        if ($raw === false || $raw === '') $err = 'Датотеката е празна.';
        else {
            $rows = import_parse($raw, $err);
            if (!$err) { $_SESSION['import'] = $rows; $_SESSION['import_ready'] = post('ready') === '1'; $preview = $rows; }
        }
    } elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && post('commit') === '1') {
        check_csrf();
        $rows = $_SESSION['import'] ?? [];
        $created = 0; $updated = 0; $paysAdded = 0;
        db()->beginTransaction();
        try {
            foreach ($rows as $r) {
                if ($r['first_name'] === '' || $r['last_name'] === '') continue;
                $m = null;
                if ($r['email'] !== '') $m = member_by_email($r['email']);
                if (!$m) { $st = db()->prepare('SELECT * FROM members WHERE first_name = ? AND last_name = ?'); $st->execute([$r['first_name'], $r['last_name']]); $m = $st->fetch() ?: null; }
                if (!$m && $r['member_no'] !== '') { $st = db()->prepare('SELECT * FROM members WHERE member_no = ?'); $st->execute([$r['member_no']]); $m = $st->fetch() ?: null; }
                if ($m) {
                    if ($r['member_no'] !== '') db()->prepare("UPDATE members SET member_no = NULL WHERE member_no = ? AND id <> ?")->execute([$r['member_no'], $m['id']]);
                    db()->prepare("UPDATE members SET member_no = COALESCE(NULLIF(?, ''), member_no), email = COALESCE(email, NULLIF(?, '')), phone = COALESCE(NULLIF(?, ''), phone), institution = COALESCE(NULLIF(?, ''), institution), joined_year = COALESCE(?, joined_year), notes = COALESCE(notes, NULLIF(?, '')), gender = COALESCE(NULLIF(?, ''), gender), updated_at = datetime('now') WHERE id = ?")
                        ->execute([$r['member_no'], $r['email'], $r['phone'], $r['institution'], $r['joined_year'], $r['notes'], $r['gender'], $m['id']]);
                    $mid = (int)$m['id']; $updated++;
                } else {
                    db()->prepare('INSERT INTO members (member_no, first_name, last_name, email, phone, category, institution, joined_year, fee_exempt, notes, gender) VALUES (?,?,?,?,?,?,?,?,?,?,?)')
                        ->execute([$r['member_no'] ?: next_member_no(), $r['first_name'], $r['last_name'], $r['email'] ?: null, $r['phone'] ?: null, $r['category'], $r['institution'] ?: null, $r['joined_year'], $r['category'] === 'pocesen' ? 1 : 0, $r['notes'] ?: null, $r['gender'] ?: null]);
                    $mid = (int)db()->lastInsertId(); $created++;
                }
                foreach ($r['pays'] as $pp) {
                    if (payment_for_year($mid, $pp['year'])) continue;
                    db()->prepare('INSERT INTO payments(member_id, year, amount, paid_on, method, note, recorded_by) VALUES (?,?,?,?,?,?,?)')
                        ->execute([$mid, $pp['year'], $pp['amount'], $pp['paid_on'], null, 'увоз: ' . $pp['raw'], $A['id']]);
                    $paysAdded++;
                }
            }
            db()->commit();
        } catch (Throwable $e) {
            db()->rollBack();
            flash('Увозот не успеа: ' . $e->getMessage(), 'err');
            redirect('admin.php?p=import');
        }
        audit((int)$A['id'], null, 'import', "нови $created, ажурирани $updated, уплати $paysAdded");
        if (!empty($_SESSION['import_ready']) && is_file($ready)) @rename($ready, data_dir() . '/uvoz-' . date('Ymd-His') . '.csv');
        unset($_SESSION['import'], $_SESSION['import_ready']);
        flash("Увезено: нови членови $created, ажурирани $updated, уплати $paysAdded.");
        redirect('admin.php');
    }
    page_start('Увоз', ['body' => 'admin']);
    ?>
    <div class="eyebrow">Администрација</div>
    <h1>Увоз на членови и уплати</h1>
    <?php admin_nav('import'); ?>
    <?php if ($err): ?><div class="flash err"><?= h($err) ?></div><?php endif; ?>
    <?php if ($preview === null): ?>
      <?php if (is_file($ready)): ?>
      <form method="post" class="panel">
        <?= csrf_field() ?><input type="hidden" name="ready" value="1">
        <div class="panel-k">Подготвена листа</div>
        <p>На серверот има подготвена листа на членови за увоз (<?= max(0, count(file($ready)) - 1) ?> редови). Прво ќе ја видите, па ќе потврдите.</p>
        <button class="btn gold" type="submit">Прегледај ја подготвената листа</button>
      </form>
      <?php endif; ?>
      <div class="panel">
        <div class="panel-k">Од Excel</div>
        <p>Во Excel: <em>Датотека → Зачувај како → CSV UTF-8</em>. Првиот ред треба да ги има насловите на колоните, на пр.:</p>
        <p class="mono small">Бр. · Име · Презиме · Е-пошта · Телефон · Вид · Институција · Член од · 2024 · 2025 · 2026</p>
        <p class="small muted">Во колоните со година: износ и датум на уплата (на пр. „1000 (15.03.25)“), само датум, само износ или „да“. Празно или „/“ значи неплатено. Постоечките членови се препознаваат по е-пошта или име и презиме и не се дуплираат.</p>
        <form method="post" enctype="multipart/form-data" class="form row">
          <?= csrf_field() ?>
          <input type="file" name="csv" accept=".csv,text/csv,text/plain" required>
          <button class="btn line" type="submit">Прегледај</button>
        </form>
      </div>
    <?php else:
      $np = array_sum(array_map(fn($r) => count($r['pays']), $preview)); ?>
      <p><strong><?= count($preview) ?></strong> членови, <strong><?= $np ?></strong> уплати, <?= count(array_filter($preview, fn($r) => $r['email'] !== '')) ?> со е-пошта. Проверете и потврдете.</p>
      <form method="post" class="form row">
        <?= csrf_field() ?><input type="hidden" name="commit" value="1">
        <button class="btn gold" type="submit">Потврди увоз</button>
        <a href="admin.php?p=import">Откажи</a>
      </form>
      <div class="tbl-wrap"><table class="tbl">
        <thead><tr><th>Бр.</th><th>Име и презиме</th><th>Е-пошта</th><th>Вид</th><th>Институција</th><th>Уплати (година · датум)</th></tr></thead>
        <tbody><?php foreach ($preview as $r): ?>
          <tr><td class="mono"><?= h($r['member_no']) ?></td><td><?= h($r['first_name'] . ' ' . $r['last_name']) ?></td><td class="small"><?= h($r['email'] ?: '—') ?></td><td class="small"><?= h(cat_label($r['category'])) ?></td><td class="small"><?= h($r['institution']) ?></td>
          <td class="small"><?= h(implode(', ', array_map(fn($x) => $x['year'] . ($x['paid_on'] ? ' · ' . fmt_date($x['paid_on']) : ''), $r['pays']))) ?></td></tr>
        <?php endforeach; ?></tbody>
      </table></div>
    <?php endif; ?>
    <?php
    page_end();
}

function admin_export(): void {
    $year = now_year();
    $years = range($year - 4, $year);
    header_remove('Cache-Control');
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="MAD-clenovi-' . date('Y-m-d') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, array_merge(['Бр.', 'Име', 'Презиме', 'Е-пошта', 'Телефон', 'Вид', 'Институција', 'Член од', 'Членство', 'Статус ' . $year], array_map('strval', $years)), ';', '"', '\\');
    foreach (db()->query("SELECT * FROM members ORDER BY last_name COLLATE NOCASE, first_name COLLATE NOCASE") as $m) {
        $cells = [$m['member_no'], $m['first_name'], $m['last_name'], $m['email'], $m['phone'], cat_label($m['category']), $m['institution'], $m['joined_year'], $m['membership_status'], st_label(member_state($m, $year))];
        foreach ($years as $y) { $pp = payment_for_year((int)$m['id'], $y); $cells[] = $pp ? ($pp['paid_on'] ? date('d.m.Y', strtotime($pp['paid_on'])) : 'да') : ''; }
        fputcsv($out, $cells, ';', '"', '\\');
    }
    exit;
}

function admin_log(): void {
    $rows = db()->query("SELECT l.*, a.first_name || ' ' || a.last_name AS actor, m.first_name || ' ' || m.last_name AS who FROM log l LEFT JOIN members a ON a.id = l.actor_id LEFT JOIN members m ON m.id = l.member_id WHERE l.action NOT IN ('login') ORDER BY l.id DESC LIMIT 300")->fetchAll();
    $names = ['invite' => 'покана', 'edit' => 'измена', 'create' => 'нов член', 'payment_add' => 'уплата', 'payment_delete' => 'бришење уплата', 'delete' => 'бришење член', 'import' => 'увоз', 'photo' => 'фотографија', 'password_set' => 'поставена лозинка', 'password_change' => 'сменета лозинка', 'reset_request' => 'барање нова лозинка', 'setup' => 'поставување', 'qr_renew' => 'нов QR код', 'remind' => 'потсетник за членарина', 'remind_test' => 'пробен потсетник'];
    page_start('Дневник', ['body' => 'admin']);
    ?>
    <div class="eyebrow">Администрација</div>
    <h1>Дневник на промени</h1>
    <?php admin_nav('log'); ?>
    <div class="tbl-wrap"><table class="tbl">
      <thead><tr><th>Време</th><th>Кој</th><th>Дејство</th><th>Член</th><th>Детали</th></tr></thead>
      <tbody><?php foreach ($rows as $r): ?>
        <tr><td class="mono small"><?= h(date('d.m.Y H:i', strtotime($r['created_at'] . ' UTC'))) ?></td><td><?= h($r['actor'] ?: '—') ?></td><td><?= h($names[$r['action']] ?? $r['action']) ?></td><td><?= h($r['who'] ?: '') ?></td><td class="small"><?= h($r['details']) ?></td></tr>
      <?php endforeach; ?></tbody>
    </table></div>
    <?php
    page_end();
}

// ------------------------------------------------------------------
// Потсетник за неплатена членарина: администраторот ја чита и ја одобрува пораката, па рачно ја праќа.
function remind_default(int $year): array {
    $subject = "МАД – членарина за {година} година";
    $body = "Почитувани,\n\n"
        . "Ве потсетуваме дека во евиденцијата на Македонското археолошко друштво сè уште нема уплата на членарината за {година} година.\n\n"
        . "Членарината изнесува 1.000 денари (за студенти и пензионери е намалена) и може да се уплати на:\n\n"
        . "Примач: Македонско археолошко друштво, Кеј Димитар Влахов бр. 19, Скопје\n"
        . "Трансакциска сметка: 200000003502468, Стопанска банка АД Скопје\n"
        . "Цел на дознака: Членарина за {година} година, МАД – {име}\n"
        . "Шифра · начин: OTHR · 2\n\n"
        . "Ако веќе сте платиле, Ве молиме испратете ни ја уплатницата на mad.org.mk@gmail.com и ќе ја евидентираме.\n\n"
        . "Статусот на Вашата членарина можете да го проверите на https://mad.org.mk/clenovi/\n\n"
        . "Со почит,\nМакедонско археолошко друштво";
    return [$subject, $body];
}
function remind_fill(string $text, array $m, int $year): string {
    return strtr($text, ['{име}' => trim($m['first_name'] . ' ' . $m['last_name']), '{година}' => (string)$year]);
}
function remind_targets(int $year): array {
    $out = [];
    foreach (db()->query("SELECT * FROM members WHERE email IS NOT NULL AND email <> '' AND membership_status = 'member' ORDER BY last_name COLLATE NOCASE, first_name COLLATE NOCASE") as $m) {
        if (member_state($m, $year)['code'] === 'unpaid') $out[] = $m;
    }
    return $out;
}

function admin_remind(array $A): void {
    $year = (int)($_POST['year'] ?? $_GET['y'] ?? now_year());
    [$dSub, $dBody] = remind_default($year);
    $subject = trim((string)($_POST['subject'] ?? $dSub));
    $body = str_replace("\r\n", "\n", trim((string)($_POST['body'] ?? $dBody)));
    $targets = remind_targets($year);
    $last = db()->query("SELECT created_at, details FROM log WHERE action = 'remind' ORDER BY id DESC LIMIT 1")->fetch();
    $act = (string)($_POST['act'] ?? '');
    $err = '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        check_csrf();
        if ($subject === '' || $body === '') $err = 'Насловот и текстот не смеат да бидат празни.';
        elseif ($act === 'test') {
            $ok = send_mail($A['email'], remind_fill($subject, $A, $year), remind_fill($body, $A, $year));
            audit((int)$A['id'], (int)$A['id'], 'remind_test', (string)$year);
            flash($ok ? 'Пробната порака е испратена на ' . $A['email'] . '. Проверете ја, па одобрете ја подолу.' : 'Пробната порака не можеше да се испрати.', $ok ? 'ok' : 'err');
        } elseif ($act === 'send') {
            if (($_POST['approve'] ?? '') !== '1') $err = 'Прво потврдете дека ја прочитавте и ја одобрувате пораката.';
            elseif ((int)($_POST['expect'] ?? -1) !== count($targets)) $err = 'Бројот на примачи се промени во меѓувреме. Проверете го списокот повторно.';
            else {
                @set_time_limit(600);
                $ok = 0; $fail = [];
                foreach ($targets as $m) {
                    if (send_mail($m['email'], remind_fill($subject, $m, $year), remind_fill($body, $m, $year))) $ok++; else $fail[] = $m['first_name'] . ' ' . $m['last_name'];
                    usleep(300000);
                }
                audit((int)$A['id'], null, 'remind', "$year: испратени $ok" . ($fail ? ', неуспешни: ' . implode(', ', $fail) : ''));
                flash("Потсетникот за $year е испратен до $ok членови." . ($fail ? ' Не успеа за: ' . implode(', ', $fail) . '.' : ''), $fail ? 'err' : 'ok');
                redirect('admin.php?p=remind&y=' . $year);
            }
        }
    }
    $sample = $targets[0] ?? $A;
    page_start('Потсетник за членарина', ['body' => 'admin']);
    ?>
    <div class="eyebrow">Администрација</div>
    <h1>Потсетник за членарина</h1>
    <?php admin_nav('remind'); ?>
    <?php if ($err): ?><div class="flash err"><?= h($err) ?></div><?php endif; ?>
    <?php if ($last): ?><p class="small muted">Последен потсетник: <?= h(date('d.m.Y H:i', strtotime($last['created_at'] . ' UTC'))) ?> – <?= h($last['details']) ?></p><?php endif; ?>

    <form method="post" class="admin-grid remind">
      <?= csrf_field() ?>
      <div class="panel form">
        <div class="panel-k">1 · Порака</div>
        <label>За година<select name="year" data-autosubmit="preview"><?php for ($yy = now_year() + 1; $yy >= now_year() - 3; $yy--): ?><option<?= $yy === $year ? ' selected' : '' ?>><?= $yy ?></option><?php endfor; ?></select></label>
        <label>Наслов<input name="subject" value="<?= h($subject) ?>" required></label>
        <label>Текст<textarea name="body" rows="18" required><?= h($body) ?></textarea></label>
        <p class="small muted">{име} се заменува со името и презимето на секој член (во целта на дознаката), {година} со избраната година.</p>
        <div class="form row">
          <button class="btn line" type="submit" name="act" value="preview">Освежи го прегледот</button>
          <button class="btn line" type="submit" name="act" value="test">Испрати пробна порака до мене</button>
        </div>
      </div>
      <div>
        <div class="panel">
          <div class="panel-k">2 · Преглед (како ќе ја добие <?= h($sample['first_name'] . ' ' . $sample['last_name']) ?>)</div>
          <p class="small"><strong>Од:</strong> <?= h(cfg('mail_from_name')) ?> &lt;<?= h(cfg('mail_from')) ?>&gt;<br><strong>Наслов:</strong> <?= h(remind_fill($subject, $sample, $year)) ?></p>
          <pre class="mail-preview"><?= h(remind_fill($body, $sample, $year)) ?></pre>
        </div>
        <div class="panel">
          <div class="panel-k">3 · Примачи: <?= count($targets) ?></div>
          <p class="small">Членови со е-пошта кај кои нема евидентирана уплата за <?= $year ?> (без ослободените од членарина и оние чие членство мирува).</p>
          <?php if ($targets): ?>
          <details><summary>Прикажи ги примачите</summary>
            <p class="small"><?= h(implode(', ', array_map(fn($m) => $m['first_name'] . ' ' . $m['last_name'], $targets))) ?></p>
          </details>
          <input type="hidden" name="expect" value="<?= count($targets) ?>">
          <label class="check"><input type="checkbox" name="approve" value="1"> Ја прочитав пораката и одобрувам да се испрати до <?= count($targets) ?> членови.</label>
          <p><button class="btn gold" type="submit" name="act" value="send">Испрати потсетник до <?= count($targets) ?> членови</button></p>
          <?php else: ?><p class="muted">Нема членови за потсетување за <?= $year ?>.</p><?php endif; ?>
        </div>
      </div>
    </form>
    <?php
    page_end(['assets/admin.js']);
}
