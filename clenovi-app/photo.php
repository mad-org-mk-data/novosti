<?php
declare(strict_types=1);
// Фотографијата на членот – само за самиот член и за администраторите.
require __DIR__ . '/lib/app.php';
boot();
$u = current_user();
$id = (int)($_GET['id'] ?? 0);
if (!$u || ($id !== (int)$u['id'] && (int)$u['is_admin'] !== 1)) { http_response_code(403); exit; }
$m = member($id);
$f = $m && $m['photo'] && preg_match('/^[\w.-]+$/', $m['photo']) ? data_dir() . '/photos/' . $m['photo'] : '';
if (!$f || !is_file($f)) { http_response_code(404); exit; }
header_remove('Cache-Control');
header('Content-Type: image/jpeg');
header('Cache-Control: private, max-age=86400');
header('Content-Length: ' . filesize($f));
readfile($f);
