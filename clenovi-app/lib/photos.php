<?php
declare(strict_types=1);
// Фотографии на членовите: прикачување, квадратен исечок, формулар и прозорец за сечење.

function render_photo_form(int $memberId, bool $hasPhoto, bool $admin): void {
    ?>
    <?php if ($hasPhoto): ?>
      <p><button type="button" class="btn line js-recrop" data-src="photo.php?id=<?= $memberId ?>&amp;orig=1" data-member="<?= $admin ? $memberId : '' ?>"><?= h(t('photo_recrop')) ?></button></p>
    <?php endif; ?>
    <form method="post" action="./?p=photo" enctype="multipart/form-data" class="form row js-photo-form">
      <?= csrf_field() ?>
      <?php if ($admin): ?><input type="hidden" name="member_id" value="<?= $memberId ?>"><input type="hidden" name="back" value="1"><?php endif; ?>
      <input type="file" name="photo" accept="image/jpeg,image/png" required>
      <button class="btn line" type="submit"><?= h($hasPhoto ? t('photo_change') : t('photo_add')) ?></button>
    </form>
    <p class="small muted"><?= h(t('photo_help')) ?></p>
    <?php
}

function crop_dialog(): void {
    ?>
    <dialog class="cropper" id="cropper" aria-labelledby="crop-title"
            data-saving="<?= h(t('saving')) ?>" data-csrf="<?= h(csrf_token()) ?>">
      <h2 id="crop-title"><?= h(t('crop_title')) ?></h2>
      <p class="small muted"><?= h(t('crop_help')) ?></p>
      <div class="crop-stage"><img alt="" draggable="false"><div class="crop-frame"></div></div>
      <label class="crop-zoom"><?= h(t('zoom')) ?><input type="range" min="1" max="4" step="0.01" value="1"></label>
      <div class="crop-actions">
        <button type="button" class="btn line js-crop-cancel"><?= h(t('cancel')) ?></button>
        <button type="button" class="btn gold js-crop-save"><?= h(t('save')) ?></button>
      </div>
    </dialog>
    <?php
}

// Ја зачувува оригиналната слика (до 1600 px) и квадратен исечок 800×800.
function save_photo(int $memberId, ?array $f, array $crop): bool {
    if (!$f || ($f['error'] ?? 1) !== UPLOAD_ERR_OK || $f['size'] > 8 * 1024 * 1024) return false;
    $info = @getimagesize($f['tmp_name']);
    if (!$info || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG], true) || !function_exists('imagecreatefromjpeg')) return false;
    $src = $info[2] === IMAGETYPE_JPEG ? @imagecreatefromjpeg($f['tmp_name']) : @imagecreatefrompng($f['tmp_name']);
    if (!$src) return false;
    if ($info[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
        $ex = @exif_read_data($f['tmp_name']);
        $o = (int)($ex['Orientation'] ?? 1);
        if ($o === 3) $src = imagerotate($src, 180, 0);
        elseif ($o === 6) $src = imagerotate($src, -90, 0);
        elseif ($o === 8) $src = imagerotate($src, 90, 0);
    }
    $w = imagesx($src); $hh = imagesy($src);
    $sc = min(1, 1600 / max($w, $hh));
    $ow = (int)round($w * $sc); $oh = (int)round($hh * $sc);
    $orig = imagecreatetruecolor($ow, $oh);
    imagefill($orig, 0, 0, imagecolorallocate($orig, 255, 255, 255));
    imagecopyresampled($orig, $src, 0, 0, 0, 0, $ow, $oh, $w, $hh);
    $tag = bin2hex(random_bytes(6));
    $origName = 'm' . $memberId . '-' . $tag . '-o.jpg';
    imagejpeg($orig, data_dir() . '/photos/' . $origName, 88);
    @chmod(data_dir() . '/photos/' . $origName, 0600);
    return write_crop($memberId, $orig, $crop, $tag, $origName);
}

function recrop_photo(int $memberId, array $crop): bool {
    $m = member($memberId);
    $on = ($m['photo_orig'] ?? '') ?: ($m['photo'] ?? '');
    if (!$on || !preg_match('/^[\w.-]+$/', $on) || !is_file(data_dir() . '/photos/' . $on)) return false;
    $orig = @imagecreatefromjpeg(data_dir() . '/photos/' . $on);
    if (!$orig) return false;
    return write_crop($memberId, $orig, $crop, bin2hex(random_bytes(6)), $on);
}

function write_crop(int $memberId, $orig, array $crop, string $tag, string $origName): bool {
    $w = imagesx($orig); $hh = imagesy($orig);
    [$cx, $cy, $cs] = $crop;
    if ($cs <= 0 || $cs > 1.0001 || $cx < -0.0001 || $cy < -0.0001) {
        // без исечок: квадрат од средината (малку погоре кај портрети)
        $side = min($w, $hh); $x0 = (int)(($w - $side) / 2); $y0 = (int)(($hh - $side) / 3);
    } else {
        $side = (int)round($cs * $w);
        $side = max(1, min($side, $w, $hh));
        $x0 = (int)round($cx * $w); $y0 = (int)round($cy * $hh);
        $x0 = max(0, min($x0, $w - $side)); $y0 = max(0, min($y0, $hh - $side));
    }
    $out = imagecreatetruecolor(800, 800);
    imagecopyresampled($out, $orig, 0, 0, $x0, $y0, 800, 800, $side, $side);
    $name = 'm' . $memberId . '-' . $tag . '.jpg';
    imagejpeg($out, data_dir() . '/photos/' . $name, 88);
    @chmod(data_dir() . '/photos/' . $name, 0600);
    $m = member($memberId);
    db()->prepare("UPDATE members SET photo = ?, photo_orig = ?, updated_at = datetime('now') WHERE id = ?")->execute([$name, $origName, $memberId]);
    foreach (['photo', 'photo_orig'] as $k) {
        $old = $m[$k] ?? null;
        if ($old && $old !== $name && $old !== $origName && preg_match('/^[\w.-]+$/', $old)) @unlink(data_dir() . '/photos/' . $old);
    }
    return true;
}

