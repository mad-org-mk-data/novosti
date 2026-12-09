<?php
declare(strict_types=1);

function page_start(string $title, array $opt = []): void {
    $u = current_user();
    $L = lang();
    $q = $_GET; $q['lang'] = $L === 'en' ? 'mk' : 'en';
    $langUrl = '?' . http_build_query($q);
    ?><!doctype html>
<html lang="<?= $L ?>">
<head>
<meta charset="utf-8">
<base href="<?= h(rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/clenovi/x')), '/') . '/') ?>">
<meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
<meta name="robots" content="noindex,nofollow">
<meta name="theme-color" content="#12302b">
<title><?= h($title === t('login') ? t('area') : $title) ?> – МАД</title>
<link rel="icon" type="image/png" href="assets/logo.png">
<link rel="apple-touch-icon" href="assets/icon-180.png">
<link rel="manifest" href="manifest.webmanifest">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-title" content="МАД картичка">
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Alegreya+Sans:wght@400;500;700&family=Forum&family=IBM+Plex+Mono:wght@400;500&display=swap&subset=cyrillic,latin">
<link rel="stylesheet" href="assets/style.css?v=<?= MAD_VERSION ?>">
</head>
<body class="<?= h($opt['body'] ?? '') ?>">
<header class="site-head"><div class="wrap">
  <a class="brand" href="../"><img src="assets/logo.png" alt="" width="26" height="43"><span><?= $L === 'en' ? 'Macedonian<br>Archaeological Association' : 'Македонско<br>археолошко друштво' ?></span></a>
  <nav class="head-nav">
    <?php if ($u): ?>
      <a href="./"><?= h(t('card')) ?></a>
      <?php if ((int)$u['is_admin'] === 1): ?><a href="admin.php"><?= h(t('admin')) ?></a><?php endif; ?>
      <form method="post" action="./?p=logout" class="inline"><?= csrf_field() ?><button type="submit" class="linkish"><?= h(t('logout')) ?></button></form>
    <?php endif; ?>
    <a class="lang-sw" href="<?= h($langUrl) ?>"><?= $L === 'en' ? 'МК' : 'EN' ?></a>
  </nav>
</div></header>
<main id="main"><div class="wrap <?= h($opt['wrap'] ?? '') ?>">
<?php foreach (take_flash() as [$k, $m]): ?>
  <div class="flash <?= h($k) ?>" role="status"><?= h($m) ?></div>
<?php endforeach;
}

function page_end(array $scripts = []): void {
    ?></div></main>
<footer class="site-foot"><div class="wrap">
  <span>© <?= date('Y') ?> <?= h(t('site')) ?></span>
  <a href="../"><?= h(t('back_site')) ?></a>
</div></footer>
<?php foreach ($scripts as $s): ?><script src="<?= h($s) ?>?v=<?= MAD_VERSION ?>"></script><?php endforeach; ?>
</body>
</html><?php
}
