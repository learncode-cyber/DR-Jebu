<?php
declare(strict_types=1);
require __DIR__ . '/_admin.php';
require_once __DIR__ . '/../app/qr_studio.php';
require_once __DIR__ . '/../app/doctor_tools.php';
require_perm('content');

if (is_post()) {
    csrf_require();
    if ((string) ($_POST['act'] ?? '') === 'review_save') {
        $err = '';
        if (dt_save_review_url((string) ($_POST['url'] ?? ''), $err)) {
            flash('ok', 'Google রিভিউ লিংক সংরক্ষণ হয়েছে।');
        } else {
            flash('err', $err);
        }
    }
    redirect(a_url('tools-doctor'));
}

$presets = dt_presets();
admin_head('ডাক্তারের টুলস');
?>
<style>
.dt-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(260px,1fr));gap:16px}
.dt-card{background:#fff;border:1px solid var(--line,#e5e7eb);border-radius:10px;padding:14px;text-align:center}
.dt-card img{width:200px;height:200px;object-fit:contain;display:block;margin:6px auto 10px;background:#fff}
.dt-card .muted{font-size:.85rem;color:#666;text-align:left}
.dt-acts{display:flex;gap:6px;justify-content:center;flex-wrap:wrap;margin-top:8px}
.dt-form{display:grid;gap:8px;margin-top:10px;text-align:left}
</style>
<div class="panel">
  <h2>ডাক্তারের QR টুলস</h2>
  <p style="margin-top:0">প্রতিটি QR নিজে থেকে তৈরি হয়। ছাপানোর জন্য PDF বা উচ্চ মানের PNG নামান। স্ক্যানের আগে আসল ফোনে একবার পরীক্ষা করে নিন।</p>
  <div class="dt-grid">
  <?php foreach ($presets as $key => $p):
      $ready = true;
      if ($key === 'review') { $ready = dt_review_url() !== ''; }
      if ($key === 'facebook') { $ready = (string) ($p['params']['url'] ?? '') !== ''; }
      $qs = dt_query($key, ['px' => '360', 'fmt' => 'png']);
      $pdfQs = dt_query($key, ['px' => '1200', 'fmt' => 'pdf', 'dl' => '1']);
      $pngQs = dt_query($key, ['px' => '1200', 'fmt' => 'png', 'dl' => '1']);
  ?>
    <div class="dt-card">
      <strong><?= h($p['label']) ?></strong>
      <?php if ($ready): ?>
        <img src="<?= h(a_url('tools-qr-image') . '?' . $qs) ?>" alt="<?= h($p['label']) ?> QR">
        <div class="muted"><?= h($p['desc']) ?></div>
        <div class="dt-acts">
          <a class="btn" href="<?= h(a_url('tools-qr-image') . '?' . $pdfQs) ?>">PDF</a>
          <a class="btn" href="<?= h(a_url('tools-qr-image') . '?' . $pngQs) ?>">PNG</a>
          <a class="btn" href="<?= h(a_url('tools-qr') . '?' . $qs) ?>">স্টুডিওতে খুলুন</a>
        </div>
      <?php elseif ($key === 'review'): ?>
        <div class="muted"><?= h($p['desc']) ?></div>
        <form method="post" class="dt-form">
          <?= csrf_field() ?>
          <input type="hidden" name="act" value="review_save">
          <label>Google রিভিউ লিংক (https)<input name="url" maxlength="2000" required placeholder="https://g.page/r/..."></label>
          <button class="btn" type="submit">লিংক সংরক্ষণ</button>
        </form>
      <?php else: ?>
        <div class="muted">এই QR-এর জন্য সেটিং খালি। সেটিংসে লিংক বসান।</div>
      <?php endif; ?>
    </div>
  <?php endforeach; ?>
  </div>
</div>
<?php if (dt_review_url() !== ''): ?>
<div class="panel">
  <h3>Google রিভিউ লিংক বদলান</h3>
  <form method="post" class="dt-form" style="max-width:520px">
    <?= csrf_field() ?>
    <input type="hidden" name="act" value="review_save">
    <label>নতুন লিংক (https)<input name="url" maxlength="2000" required value="<?= h(dt_review_url()) ?>"></label>
    <div><button class="btn" type="submit">সংরক্ষণ</button></div>
  </form>
</div>
<?php endif; ?>
<?php admin_foot();
