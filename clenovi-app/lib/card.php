<?php
declare(strict_types=1);
// Членска картичка (ја користат страницата на членот и администрацијата)
function render_card(array $u, array $st, string $photo): void {
    $year = $st['year'];
    $valid = $st['code'] === 'active';
    $nameMain = full_name($u);
    $qr = verify_url(member_token($u));
    ?>
    <div class="mflip" id="mflip"><div class="mflip-in">
    <div class="mcard <?= $valid ? 'valid' : 'invalid' ?>" id="mcard" data-qr="<?= h($qr) ?>" data-scan="<?= h(t('scan_verify')) ?>" data-vtitle="<?= h(t('verify_title')) ?>"
         data-name="<?= h($nameMain) ?>" data-no="<?= h($u['member_no'] ?: '') ?>"
         data-cat="<?= h(cat_label($u['category'])) ?>" data-inst="<?= h($u['institution'] ?? '') ?>"
         data-valid="<?= h($valid ? t('valid_for', $year) : t('not_valid', $year)) ?>" data-isvalid="<?= $valid ? '1' : '0' ?>"
         data-since="<?= h($u['joined_year'] ? t('member_since') . ' ' . $u['joined_year'] : '') ?>"
         data-title="<?= h(t('card')) ?>" data-org="<?= h(t('site')) ?>" data-nolabel="<?= h(t('card_no')) ?>"
         data-photo="<?= h($photo) ?>" data-file="MAD-<?= h(preg_replace('/\W+/u', '-', translit($nameMain))) ?>-<?= $year ?>.png">
      <div class="mc-top">
        <img class="mc-logo" src="assets/logo.png" alt="">
        <div class="mc-org"><span><?= h(t('site')) ?></span><b><?= h(t('card')) ?></b></div>
      </div>
      <div class="mc-body">
        <div class="mc-photo"><?php if ($photo): ?><img src="<?= h($photo) ?>" alt=""><?php else: ?><span><?= h(implode('', array_map(fn($w) => mb_substr($w, 0, 1), array_slice(preg_split('/\s+/u', $nameMain), 0, 2)))) ?></span><?php endif; ?></div>
        <div class="mc-who">
          <div class="mc-name"><?= h($nameMain) ?></div>
          <div class="mc-cat"><?= h(cat_label($u['category'])) ?></div>
          <?php if ($u['institution']): ?><div class="mc-inst"><?= h($u['institution']) ?></div><?php endif; ?>
        </div>
      </div>
      <div class="mc-foot">
        <div><span class="mc-k"><?= h(t('card_no')) ?></span><span class="mc-v"><?= h($u['member_no'] ?: '—') ?></span></div>
        <div class="mc-valid"><?= h($valid ? t('valid_for', $year) : t('not_valid', $year)) ?></div>
      </div>
    </div>
    <div class="mcard mback <?= $valid ? 'valid' : 'invalid' ?>" aria-hidden="true">
      <div class="mb-qr"><div class="mc-qr" data-qr="<?= h($qr) ?>"></div></div>
      <div class="mb-text">
        <div class="mb-org"><img src="assets/logo.png" alt=""><span><?= h(t('site')) ?></span></div>
        <div class="mb-title"><?= h(t('verify_title')) ?></div>
        <div class="mb-name"><?= h($nameMain) ?></div>
        <div class="mb-no"><?= h(t('card_no')) ?> <b><?= h($u['member_no'] ?: '—') ?></b></div>
        <div class="mb-scan"><?= h(t('scan_verify')) ?></div>
      </div>
    </div>
    </div></div>
    <?php
}
