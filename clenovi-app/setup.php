<?php
declare(strict_types=1);
// Еднократно поставување: лозинка за апликација (Gmail) и првите администратори.
// Работи само додека нема ниту еден администратор и додека 'setup_enabled' е true.
require __DIR__ . '/lib/app.php';
require __DIR__ . '/lib/layout.php';
boot();

$hasAdmin = (int)db()->query('SELECT COUNT(*) FROM members WHERE is_admin = 1')->fetchColumn() > 0;
$open = cfg('setup_enabled') && !$hasAdmin;
$out = [];
if ($open && $_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $pass = preg_replace('/\s+/', '', (string)($_POST['smtp_pass'] ?? ''));
    $admins = [];
    foreach ([1, 2] as $i) {
        $fn = post("fn$i"); $ln = post("ln$i"); $em = post("em$i");
        if ($fn === '' && $ln === '' && $em === '') continue;
        if ($fn === '' || $ln === '' || !filter_var($em, FILTER_VALIDATE_EMAIL)) { $out[] = ['err', "Администратор $i: потребни се име, презиме и исправна е-пошта."]; continue; }
        $admins[] = [$fn, $ln, $em];
    }
    if (!$admins) $out[] = ['err', 'Внесете барем еден администратор.'];
    if ($pass !== '' && !preg_match('/^[a-zA-Z]{16}$/', $pass)) $out[] = ['err', 'Лозинката за апликација треба да има 16 букви.'];
    if (!array_filter($out, fn($o) => $o[0] === 'err')) {
        if ($pass !== '') {
            $f = data_dir() . '/secrets.php';
            file_put_contents($f, "<?php\nreturn ['smtp_pass' => " . var_export($pass, true) . "];\n", LOCK_EX);
            @chmod($f, 0600);
            $GLOBALS['CFG']['smtp_pass'] = $pass;
        }
        foreach ($admins as [$fn, $ln, $em]) {
            $m = member_by_email($em);
            if ($m) db()->prepare('UPDATE members SET is_admin = 1 WHERE id = ?')->execute([$m['id']]);
            else {
                db()->prepare('INSERT INTO members (member_no, first_name, last_name, email, category, is_admin) VALUES (?,?,?,?,?,1)')
                    ->execute([next_member_no(), $fn, $ln, $em, 'redoven']);
                $m = member((int)db()->lastInsertId());
            }
            audit(null, (int)$m['id'], 'setup', 'admin');
            $r = send_invite(member((int)$m['id']), null);
            $out[] = [$r['ok'] ? 'ok' : 'err', "$fn $ln: " . ($r['ok'] ? "поканата е испратена на $em" : 'е-поштата НЕ можеше да се испрати (проверете ја лозинката за апликација)')];
            if (!$r['ok']) $out[] = ['err', 'Врска за поставување лозинка за ' . $fn . ': ' . $r['link']];
        }
        $open = false;
    }
}
page_start('Поставување', ['wrap' => 'narrow']);
?>
<div class="auth">
  <div class="eyebrow">Најава за членови</div>
  <h1>Поставување</h1>
  <?php foreach ($out as [$k, $msg]): ?><div class="flash <?= h($k) ?>"><?= h($msg) ?></div><?php endforeach; ?>
  <?php if ($open): ?>
    <form method="post" class="form" autocomplete="off"><?= csrf_field() ?>
      <div class="panel-k">Администратор 1 (претседател)</div>
      <div class="two"><label>Име<input name="fn1" value="<?= h(post('fn1')) ?>" required></label><label>Презиме<input name="ln1" value="<?= h(post('ln1')) ?>" required></label></div>
      <label>Е-пошта<input type="email" name="em1" value="<?= h(post('em1')) ?>" required></label>
      <div class="panel-k">Администратор 2 (благајник) – може и подоцна</div>
      <div class="two"><label>Име<input name="fn2" value="<?= h(post('fn2')) ?>"></label><label>Презиме<input name="ln2" value="<?= h(post('ln2')) ?>"></label></div>
      <label>Е-пошта<input type="email" name="em2" value="<?= h(post('em2')) ?>"></label>
      <div class="panel-k">Gmail – mad.org.mk@gmail.com</div>
      <label>Лозинка за апликација (16 букви)<input type="password" name="smtp_pass" autocomplete="new-password" spellcheck="false"></label>
      <p class="small muted">Се чува на серверот надвор од public_html и не се прикажува никаде.</p>
      <button class="btn gold" type="submit">Постави и испрати покани</button>
    </form>
  <?php elseif (!$out): ?>
    <p>Поставувањето е веќе направено. <a href="./?p=login">Најава</a></p>
  <?php else: ?>
    <p>Отворете ја поканата во е-поштата за да ја поставите лозинката, па <a href="./?p=login">најавете се</a>.</p>
  <?php endif; ?>
</div>
<?php page_end();
