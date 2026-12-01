<?php
declare(strict_types=1);
require __DIR__ . '/_admin.php';
require_once __DIR__ . '/../app/qr_studio.php';
$u = require_perm('content');

if (is_post()) {
    csrf_require();
    $act = (string) ($_POST['act'] ?? '');
    $id = (int) ($_POST['id'] ?? 0);
    if ($act === 'delete' && $id > 0) {
        qrs_lib_delete($id);
        flash('ok', 'ডিজাইনটি মুছে ফেলা হয়েছে।');
    }
    redirect(a_url('tools-qr-library'));
}

$items = qrs_lib_list(100);
admin_head('সংরক্ষিত QR ডিজাইন');
?>
<style>
.qr-lib{display:grid;grid-template-columns:repeat(auto-fill,minmax(210px,1fr));gap:14px}
.qr-card{background:#fff;border:1px solid var(--line,#e5e7eb);border-radius:10px;padding:12px;text-align:center}
.qr-card img{width:180px;height:180px;object-fit:contain;display:block;margin:0 auto 8px}
.qr-card .muted{font-size:.8rem;color:#666}
.qr-card .acts{display:flex;gap:6px;justify-content:center;flex-wrap:wrap;margin-top:8px}
</style>
<div class="panel">
  <h2>সংরক্ষিত QR ডিজাইন</h2>
  <p style="margin-top:0"><a class="btn" href="<?= h(a_url('tools-qr')) ?>">নতুন QR বানান</a></p>
  <?php if (!$items): ?>
  <p class="muted">এখনো কোনো ডিজাইন সংরক্ষিত হয়নি। QR স্টুডিওতে ডিজাইন করে "লাইব্রেরিতে সংরক্ষণ" চাপুন।</p>
  <?php else: ?>
  <div class="qr-lib">
    <?php foreach ($items as $it):
        $item = qrs_lib_get((int) $it['id']);
        $params = $item ? $item['params'] : [];
        $qs = qrs_query($params + ['px' => '360']);
    ?>
    <div class="qr-card">
      <img src="<?= h(a_url('tools-qr-image') . '?' . $qs . '&fmt=png') ?>" alt="<?= h((string) $it['title']) ?>" loading="lazy">
      <div><strong><?= h((string) $it['title']) ?></strong></div>
      <div class="muted">আপডেট: <?= h((string) $it['updated_at']) ?></div>
      <div class="acts">
        <a class="btn ghost" href="<?= h(a_url('tools-qr') . '?' . $qs) ?>">খুলুন</a>
        <a class="btn" href="<?= h(a_url('tools-qr-image') . '?' . $qs . '&fmt=pdf&dl=1') ?>">PDF</a>
        <a class="btn" href="<?= h(a_url('tools-qr-image') . '?' . $qs . '&fmt=png&dl=1') ?>">PNG</a>
        <form method="post" action="<?= h(a_url('tools-qr-library')) ?>" onsubmit="return confirm('এই ডিজাইনটি মুছবেন?')">
          <?= csrf_field() ?><input type="hidden" name="act" value="delete"><input type="hidden" name="id" value="<?= (int) $it['id'] ?>">
          <button class="btn ghost" type="submit">মুছুন</button>
        </form>
      </div>
    </div>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
</div>
<?php admin_foot();
