<?php
declare(strict_types=1);

// ---------------------------------------------------------------
// МАД – најава за членови: заеднички функции
// ---------------------------------------------------------------

const MAD_VERSION = '1.10';
date_default_timezone_set('Europe/Skopje');

$GLOBALS['CFG'] = require __DIR__ . '/config.php';
// тајни податоци (лозинка за апликација) – надвор од public_html
(function () {
    $f = $GLOBALS['CFG']['data_dir'] . '/secrets.php';
    if (is_file($f)) { $sec = include $f; if (is_array($sec)) foreach ($sec as $k => $v) if (($GLOBALS['CFG'][$k] ?? '') === '') $GLOBALS['CFG'][$k] = $v; }
})();
function cfg(string $k, $d = null) { return $GLOBALS['CFG'][$k] ?? $d; }

require __DIR__ . '/i18n.php';

// ---------- HTTP заглавја и сесија ----------
function boot(): void {
    header('X-Frame-Options: DENY');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
    header('X-Robots-Tag: noindex, nofollow');
    header("Content-Security-Policy: default-src 'self'; img-src 'self' data: blob:; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; font-src https://fonts.gstatic.com; script-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'self'");
    header('Cache-Control: no-store');
    $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    session_name(cfg('session_name'));
    session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => $secure, 'httponly' => true, 'samesite' => 'Lax']);
    session_start();
    if (isset($_GET['lang']) && in_array($_GET['lang'], ['mk', 'en'], true)) {
        $_SESSION['lang'] = $_GET['lang'];
        setcookie('mad-lang', $_GET['lang'], ['expires' => time() + 31536000, 'path' => '/', 'secure' => $secure, 'samesite' => 'Lax']);
    }
    // одјава по 2 часа неактивност
    if (!empty($_SESSION['uid']) && (time() - ($_SESSION['seen'] ?? 0)) > 7200) {
        $_SESSION = [];
        session_regenerate_id(true);
    }
    $_SESSION['seen'] = time();
}

// ---------- База ----------
function data_dir(): string {
    $d = cfg('data_dir');
    if (!is_dir($d)) { @mkdir($d, 0700, true); }
    if (!is_dir($d . '/photos')) { @mkdir($d . '/photos', 0700, true); }
    return $d;
}

function db(): PDO {
    static $pdo = null;
    if ($pdo) return $pdo;
    $file = data_dir() . '/clenovi.sqlite';
    $new = !file_exists($file);
    $pdo = new PDO('sqlite:' . $file, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $pdo->exec('PRAGMA foreign_keys = ON');
    $pdo->exec('PRAGMA journal_mode = WAL');
    if ($new) { @chmod($file, 0600); }
    migrate($pdo);
    return $pdo;
}

function migrate(PDO $pdo): void {
    $pdo->exec("CREATE TABLE IF NOT EXISTS members (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        member_no TEXT UNIQUE,
        first_name TEXT NOT NULL,
        last_name TEXT NOT NULL,
        first_name_en TEXT,
        last_name_en TEXT,
        email TEXT UNIQUE COLLATE NOCASE,
        phone TEXT,
        category TEXT NOT NULL DEFAULT 'redoven',
        institution TEXT,
        title TEXT,
        joined_year INTEGER,
        fee_exempt INTEGER NOT NULL DEFAULT 0,
        membership_status TEXT NOT NULL DEFAULT 'member',
        photo TEXT,
        password_hash TEXT,
        is_admin INTEGER NOT NULL DEFAULT 0,
        notes TEXT,
        last_login TEXT,
        created_at TEXT NOT NULL DEFAULT (datetime('now')),
        updated_at TEXT NOT NULL DEFAULT (datetime('now'))
    )");
    $pdo->exec("CREATE TABLE IF NOT EXISTS payments (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        member_id INTEGER NOT NULL REFERENCES members(id) ON DELETE CASCADE,
        year INTEGER NOT NULL,
        amount REAL,
        paid_on TEXT,
        method TEXT,
        note TEXT,
        recorded_by INTEGER,
        created_at TEXT NOT NULL DEFAULT (datetime('now'))
    )");
    $pdo->exec("CREATE INDEX IF NOT EXISTS ix_pay_member ON payments(member_id, year)");
    $pdo->exec("CREATE TABLE IF NOT EXISTS tokens (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        member_id INTEGER NOT NULL REFERENCES members(id) ON DELETE CASCADE,
        token_hash TEXT NOT NULL UNIQUE,
        purpose TEXT NOT NULL,
        expires_at INTEGER NOT NULL,
        used_at INTEGER
    )");
    $pdo->exec("CREATE TABLE IF NOT EXISTS log (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        actor_id INTEGER,
        member_id INTEGER,
        action TEXT NOT NULL,
        details TEXT,
        created_at TEXT NOT NULL DEFAULT (datetime('now'))
    )");
    $pdo->exec("CREATE TABLE IF NOT EXISTS attempts (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        k TEXT NOT NULL,
        at INTEGER NOT NULL
    )");
    $pdo->exec("CREATE INDEX IF NOT EXISTS ix_att ON attempts(k, at)");
    $cols = array_column($pdo->query('PRAGMA table_info(members)')->fetchAll(), 'name');
    if (!in_array('photo_orig', $cols, true)) $pdo->exec('ALTER TABLE members ADD COLUMN photo_orig TEXT');
    if (!in_array('verify_token', $cols, true)) $pdo->exec('ALTER TABLE members ADD COLUMN verify_token TEXT');
    if (!in_array('gender', $cols, true)) $pdo->exec('ALTER TABLE members ADD COLUMN gender TEXT');
    $pdo->exec('CREATE UNIQUE INDEX IF NOT EXISTS ux_verify ON members(verify_token)');
}

function audit(?int $actor, ?int $member, string $action, string $details = ''): void {
    db()->prepare('INSERT INTO log(actor_id, member_id, action, details) VALUES (?,?,?,?)')
        ->execute([$actor, $member, $action, $details]);
}

// ---------- Помошни ----------
function h($s): string { return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function post(string $k, string $d = ''): string { return trim((string)($_POST[$k] ?? $d)); }
function redirect(string $to): never { header('Location: ' . $to); exit; }
function now_year(): int { return (int)date('Y'); }

function csrf_token(): string {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}
function csrf_field(): string { return '<input type="hidden" name="csrf" value="' . h(csrf_token()) . '">'; }
function check_csrf(): void {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !hash_equals(csrf_token(), (string)($_POST['csrf'] ?? ''))) {
        http_response_code(400);
        exit(t('err_form_expired'));
    }
}

function flash(string $msg, string $kind = 'ok'): void { $_SESSION['flash'][] = [$kind, $msg]; }
function take_flash(): array { $f = $_SESSION['flash'] ?? []; unset($_SESSION['flash']); return $f; }

function client_ip(): string { return substr((string)($_SERVER['REMOTE_ADDR'] ?? '0'), 0, 64); }

// Ограничување на обиди (најава, заборавена лозинка)
function too_many(string $key, int $max, int $window = 900): bool {
    $st = db()->prepare('SELECT COUNT(*) FROM attempts WHERE k = ? AND at > ?');
    $st->execute([$key, time() - $window]);
    return (int)$st->fetchColumn() >= $max;
}
function note_attempt(string $key): void {
    db()->prepare('INSERT INTO attempts(k, at) VALUES (?, ?)')->execute([$key, time()]);
    if (random_int(1, 50) === 1) db()->prepare('DELETE FROM attempts WHERE at < ?')->execute([time() - 86400]);
}
function clear_attempts(string $key): void { db()->prepare('DELETE FROM attempts WHERE k = ?')->execute([$key]); }

// ---------- Членови ----------
function member(int $id): ?array {
    $st = db()->prepare('SELECT * FROM members WHERE id = ?');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}
function member_by_email(string $email): ?array {
    $st = db()->prepare('SELECT * FROM members WHERE email = ? COLLATE NOCASE');
    $st->execute([trim($email)]);
    return $st->fetch() ?: null;
}
function payments(int $memberId): array {
    $st = db()->prepare('SELECT * FROM payments WHERE member_id = ? ORDER BY year DESC, paid_on DESC, id DESC');
    $st->execute([$memberId]);
    return $st->fetchAll();
}
function payment_for_year(int $memberId, int $year): ?array {
    $st = db()->prepare('SELECT * FROM payments WHERE member_id = ? AND year = ? ORDER BY paid_on DESC LIMIT 1');
    $st->execute([$memberId, $year]);
    return $st->fetch() ?: null;
}

// Статус на членот за дадена година
// active      – членарината за годината е платена (или е ослободен од членарина)
// unpaid      – член, но членарината за годината не е евидентирана
// inactive    – членството е мирувано/престанато
function member_state(array $m, ?int $year = null): array {
    $year = $year ?? now_year();
    if (($m['membership_status'] ?? 'member') !== 'member') {
        return ['code' => 'inactive', 'year' => $year, 'payment' => null];
    }
    $p = payment_for_year((int)$m['id'], $year);
    if ($p) return ['code' => 'active', 'year' => $year, 'payment' => $p];
    if ((int)$m['fee_exempt'] === 1) return ['code' => 'active', 'year' => $year, 'payment' => null, 'exempt' => true];
    return ['code' => 'unpaid', 'year' => $year, 'payment' => null];
}

function full_name(array $m): string {
    if (lang() === 'en' && trim(($m['first_name_en'] ?? '') . ($m['last_name_en'] ?? '')) !== '') {
        return trim($m['first_name_en'] . ' ' . $m['last_name_en']);
    }
    if (lang() === 'en') return translit($m['first_name'] . ' ' . $m['last_name']);
    return trim($m['first_name'] . ' ' . $m['last_name']);
}

function categories(): array {
    return ['redoven', 'nadvoresen', 'pocesen', 'penzioner', 'student'];
}

function fmt_date(?string $d): string {
    if (!$d) return '—';
    $ts = strtotime($d);
    return $ts ? date('d.m.Y', $ts) : h($d);
}
function fmt_money($a): string {
    if ($a === null || $a === '') return '—';
    return number_format((float)$a, 0, ',', '.') . ' ' . (lang() === 'en' ? 'MKD' : cfg('fee_currency'));
}

function next_member_no(): string {
    $max = 0;
    foreach (db()->query("SELECT member_no FROM members WHERE member_no IS NOT NULL") as $r) {
        if (preg_match('/(\d+)/', (string)$r['member_no'], $mm)) $max = max($max, (int)$mm[1]);
    }
    return sprintf('%04d', $max + 1);
}

// Транслитерација МК → латиница (за картичката на англиски)
function translit(string $s): string {
    // според романизацијата во македонските пасоши (Gj, Kj, Zh, Ch, Sh, Dzh)
    static $map = ['А'=>'A','Б'=>'B','В'=>'V','Г'=>'G','Д'=>'D','Ѓ'=>'Gj','Е'=>'E','Ж'=>'Zh','З'=>'Z','Ѕ'=>'Dz','И'=>'I','Ј'=>'J','К'=>'K','Л'=>'L','Љ'=>'Lj','М'=>'M','Н'=>'N','Њ'=>'Nj','О'=>'O','П'=>'P','Р'=>'R','С'=>'S','Т'=>'T','Ќ'=>'Kj','У'=>'U','Ф'=>'F','Х'=>'H','Ц'=>'C','Ч'=>'Ch','Џ'=>'Dzh','Ш'=>'Sh',
        'а'=>'a','б'=>'b','в'=>'v','г'=>'g','д'=>'d','ѓ'=>'gj','е'=>'e','ж'=>'zh','з'=>'z','ѕ'=>'dz','и'=>'i','ј'=>'j','к'=>'k','л'=>'l','љ'=>'lj','м'=>'m','н'=>'n','њ'=>'nj','о'=>'o','п'=>'p','р'=>'r','с'=>'s','т'=>'t','ќ'=>'kj','у'=>'u','ф'=>'f','х'=>'h','ц'=>'c','ч'=>'ch','џ'=>'dzh','ш'=>'sh'];
    return strtr($s, $map);
}

// ---------- QR-код за проверка на картичката ----------
function random_token(int $len = 12): string {
    $abc = 'abcdefghijkmnopqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $t = '';
    for ($i = 0; $i < $len; $i++) $t .= $abc[random_int(0, strlen($abc) - 1)];
    return $t;
}
function member_token(array $m, bool $renew = false): string {
    if (!$renew && !empty($m['verify_token'])) return $m['verify_token'];
    for ($i = 0; $i < 5; $i++) {
        $t = random_token();
        try {
            db()->prepare('UPDATE members SET verify_token = ? WHERE id = ?')->execute([$t, $m['id']]);
            return $t;
        } catch (PDOException $e) { /* судир – обиди се пак */ }
    }
    throw new RuntimeException('token');
}
function verify_url(string $token): string {
    return rtrim(cfg('base_url'), '/') . '/v/' . $token;
}

// ---------- Најава ----------
function current_user(): ?array {
    static $u = false;
    if ($u !== false) return $u;
    $u = !empty($_SESSION['uid']) ? member((int)$_SESSION['uid']) : null;
    if ($u && ($_SESSION['pwv'] ?? '') !== substr((string)$u['password_hash'], -16)) { $u = null; $_SESSION = []; }
    return $u;
}
function login_user(array $m): void {
    session_regenerate_id(true);
    $_SESSION['uid'] = (int)$m['id'];
    $_SESSION['pwv'] = substr((string)$m['password_hash'], -16);
    $_SESSION['seen'] = time();
    db()->prepare("UPDATE members SET last_login = datetime('now') WHERE id = ?")->execute([$m['id']]);
}
function require_login(): array {
    $u = current_user();
    if (!$u) redirect('./?p=login');
    return $u;
}
function require_admin(): array {
    $u = current_user();
    if (!$u) redirect('./?p=login&next=admin');
    if ((int)$u['is_admin'] !== 1) { http_response_code(403); exit(t('err_no_access')); }
    return $u;
}

// ---------- Токени (покана / нова лозинка) ----------
function make_token(int $memberId, string $purpose): string {
    $raw = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    $ttl = $purpose === 'invite' ? cfg('invite_hours') * 3600 : cfg('reset_minutes') * 60;
    db()->prepare('UPDATE tokens SET used_at = ? WHERE member_id = ? AND used_at IS NULL')->execute([time(), $memberId]);
    db()->prepare('INSERT INTO tokens(member_id, token_hash, purpose, expires_at) VALUES (?,?,?,?)')
        ->execute([$memberId, hash('sha256', $raw), $purpose, time() + $ttl]);
    return $raw;
}
function find_token(string $raw): ?array {
    if ($raw === '' || strlen($raw) > 100) return null;
    $st = db()->prepare('SELECT * FROM tokens WHERE token_hash = ? AND used_at IS NULL AND expires_at > ?');
    $st->execute([hash('sha256', $raw), time()]);
    return $st->fetch() ?: null;
}
function token_link(string $raw): string { return rtrim(cfg('base_url'), '/') . '/?p=set&t=' . urlencode($raw); }

// ---------- Е-пошта ----------
function send_mail(string $to, string $subject, string $body): bool {
    $fromName = '=?UTF-8?B?' . base64_encode(cfg('mail_from_name')) . '?=';
    $subj = '=?UTF-8?B?' . base64_encode($subject) . '?=';
    $mode = cfg('mail_mode');
    if ($mode === 'log') {
        file_put_contents(data_dir() . '/mail.log', "----\nTo: $to\nSubject: $subject\n\n$body\n", FILE_APPEND);
        return true;
    }
    if ($mode === 'smtp') {
        $ok = smtp_send($to, $subj, $body, $fromName);
        if (!$ok) error_log('MAD mail: SMTP send failed to ' . $to);
        return $ok;
    }
    $headers = [
        'From: ' . $fromName . ' <' . cfg('mail_from') . '>',
        'Reply-To: ' . cfg('mail_reply_to'),
        'MIME-Version: 1.0',
        'Content-Type: text/plain; charset=UTF-8',
        'Content-Transfer-Encoding: 8bit',
    ];
    return @mail($to, $subj, $body, implode("\r\n", $headers), '-f' . cfg('mail_from'));
}

// Мал SMTP-клиент (Gmail: smtp.gmail.com, 465/ssl или 587/tls, AUTH LOGIN со лозинка за апликација).
// Една врска се користи за сите пораки во едно барање (пр. покани до повеќе членови), за Gmail да не ја успорува.
function smtp_conn(bool $reset = false) {
    static $fp = null;
    if ($reset) { if ($fp) { @fwrite($fp, "QUIT\r\n"); @fclose($fp); } $fp = null; return null; }
    if ($fp && !feof($fp)) return $fp;
    $host = cfg('smtp_host'); $port = (int)cfg('smtp_port'); $sec = cfg('smtp_secure');
    $user = (string)cfg('smtp_user'); $pass = str_replace(' ', '', (string)cfg('smtp_pass'));
    if ($user === '' || $pass === '') return null;
    $ctx = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'SNI_enabled' => true]]);
    $c = @stream_socket_client(($sec === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port, $errno, $errstr, 20, STREAM_CLIENT_CONNECT, $ctx);
    if (!$c) { error_log("MAD mail: connect $host:$port failed: $errstr"); return null; }
    stream_set_timeout($c, 20);
    $me = parse_url((string)cfg('base_url'), PHP_URL_HOST) ?: 'localhost';
    $ok = smtp_cmd($c, '', [220]) && smtp_cmd($c, 'EHLO ' . $me, [250]);
    if ($ok && $sec === 'tls') {
        $ok = smtp_cmd($c, 'STARTTLS', [220]) && stream_socket_enable_crypto($c, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT) && smtp_cmd($c, 'EHLO ' . $me, [250]);
    }
    $ok = $ok && smtp_cmd($c, 'AUTH LOGIN', [334]) && smtp_cmd($c, base64_encode($user), [334], 'username') && smtp_cmd($c, base64_encode($pass), [235], 'password (провери ја лозинката за апликација)');
    if (!$ok) { @fwrite($c, "QUIT\r\n"); @fclose($c); return null; }
    $fp = $c;
    static $registered = false;
    if (!$registered) { register_shutdown_function(function () { smtp_conn(true); }); $registered = true; }
    return $fp;
}
function smtp_cmd($fp, string $c, array $okCodes, string $label = ''): bool {
    if ($c !== '') fwrite($fp, $c . "\r\n");
    $r = '';
    while (($line = fgets($fp, 1024)) !== false) { $r .= $line; if (strlen($line) < 4 || $line[3] === ' ') break; }
    $ok = in_array((int)substr($r, 0, 3), $okCodes, true);
    // во дневникот никогаш не се запишуваат корисничкото име и лозинката
    if (!$ok) error_log('MAD mail: SMTP ' . ($label ?: strtok($c ?: 'greeting', ' :')) . ' → ' . substr(trim($r), 0, 200));
    return $ok;
}
function smtp_send(string $to, string $subjEncoded, string $body, string $fromNameEncoded): bool {
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) return false;
    $me = parse_url((string)cfg('base_url'), PHP_URL_HOST) ?: 'localhost';
    $from = cfg('mail_from');
    $msg = implode("\r\n", [
        'Date: ' . date('r'),
        'From: ' . $fromNameEncoded . ' <' . $from . '>',
        'To: <' . $to . '>',
        'Reply-To: ' . cfg('mail_reply_to'),
        'Subject: ' . $subjEncoded,
        'Message-ID: <' . bin2hex(random_bytes(12)) . '@' . $me . '>',
        'MIME-Version: 1.0',
        'Content-Type: text/plain; charset=UTF-8',
        'Content-Transfer-Encoding: base64',
    ]) . "\r\n\r\n" . chunk_split(base64_encode(str_replace("\n", "\r\n", str_replace("\r\n", "\n", $body))), 76, "\r\n");
    for ($try = 0; $try < 2; $try++) {
        $fp = smtp_conn();
        if (!$fp) return false;
        if (smtp_cmd($fp, 'MAIL FROM:<' . $from . '>', [250])) {
            $ok = smtp_cmd($fp, 'RCPT TO:<' . $to . '>', [250, 251]) && smtp_cmd($fp, 'DATA', [354]);
            if ($ok) { fwrite($fp, $msg . ".\r\n"); $ok = smtp_cmd($fp, '', [250]); }
            if (!$ok) { smtp_cmd($fp, 'RSET', [250]); }
            return $ok;
        }
        smtp_conn(true); // врската е прекината или одбиена – нова врска и уште еден обид
    }
    return false;
}

// Поздрав во е-поштата – без име и титула (претседателот: „Почитувани,“ е подобро)
function greeting(array $m): string { return 'Почитувани,'; }
function greeting_en(array $m): string { return 'Dear member,'; }

function send_invite(array $m, ?int $actor): array {
    $raw = make_token((int)$m['id'], 'invite');
    $link = token_link($raw);
    $days = (int)(cfg('invite_hours') / 24);
    $login = rtrim(cfg('base_url'), '/') . '/';
    $ok = false;
    if (!empty($m['email'])) {
        $name = $m['first_name'] . ' ' . $m['last_name'];
        if (!empty($m['password_hash'])) {
            // членот веќе има лозинка: порака за нова лозинка
            $subject = 'МАД – нова лозинка';
            $body = greeting($m) . "\n\n"
                . "Испраќаме Ви врска за поставување нова лозинка за најавата на страницата за членови на Македонското археолошко друштво (важи $days дена):\n"
                . $link . "\n\n"
                . "Ако не Ви е потребна нова лозинка, едноставно занемарете ја пораката – сегашната лозинка останува иста.\n\n"
                . "Со почит,\nМакедонско археолошко друштво\n\n"
                . "--\n" . greeting_en($m) . "\n"
                . "here is a link to set a new password for the MAD members' page (valid for $days days). If you do not need a new password, ignore this message.\n";
        } else {
            $subject = 'МАД – поставете ја Вашата лозинка';
            $body = greeting($m) . "\n\n"
                . "На веб-страницата на Македонското археолошко друштво отворивме посебен дел наменет за членовите. Таму ќе ја најдете Вашата дигитална членска картичка, како и преглед на платените членарини.\n\n"
                . "За да ја поставите Вашата лозинка, отворете ја оваа врска (важи $days дена):\n"
                . $link . "\n\n"
                . "Потоа ќе се најавувате на $login со Вашата е-пошта (" . $m['email'] . ") и со лозинката што ќе ја поставите.\n\n"
                . "Со почит,\nМакедонско археолошко друштво\n\n"
                . "--\n" . greeting_en($m) . "\n"
                . "the Macedonian Archaeological Association has opened a members' page on its website, with your digital membership card and an overview of your paid membership fees. To set your password, open the link above (valid for $days days). Afterwards you log in at $login with your email and that password.\n";
        }
        $ok = send_mail($m['email'], $subject, $body);
    }
    audit($actor, (int)$m['id'], 'invite', $ok ? 'email sent' : 'link created');
    return ['ok' => $ok, 'link' => $link];
}
