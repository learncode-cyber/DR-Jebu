<?php
declare(strict_types=1);
require __DIR__ . '/_admin.php';
require_once __DIR__ . '/../app/card_studio.php';
$u = require_perm('content');

if (is_post()) {
    csrf_require();
    $act = (string) ($_POST['act'] ?? '');
    $id = (int) ($_POST['id'] ?? 0);
    if ($act === 'save') {
        $err = '';
        $new = cs_lib_save((string) ($_POST['title'] ?? ''), $_POST, $err);
        if ($new !== null) {
            flash('ok', 'কার্ডটি সংরক্ষিত হয়েছে। এখান থেকে যেকোনো সময় খুলে আবার নামাতে পারবেন।');
        } else {
            flash('err', $err);
        }
        // Back to the designer with the same design, so the user can keep working on it.
        redirect(a_url('tools-card') . '?' . cs_query(cs_request($_POST)['spec']));
    }
    if ($act === 'delete' && $id > 0) {
        cs_lib_delete($id);
        flash('ok', 'কার্ডটি মুছে ফেলা হয়েছে।');
    }
    redirect(a_url('tools-card-library'));
}

$items = cs_lib_list(100);
admin_head('সংরক্ষিত কার্ড');
?>
<style>
.cl-table{width:100%;border-collapse:collapse;font-size:.92rem}
.cl-table th,.cl-table td{padding:8px;border-bottom:1px solid var(--line,#e5e7eb);text-align:left;vertical-align:top}
.cl-acts{display:flex;gap:6px;flex-wrap:wrap}
.cl-muted{color:#666;font-size:.8rem}
</style>
<div class="panel">
  <h2>সংরক্ষিত কার্ড ও পোস্টার</h2>
  <p style="margin-top:0">ডিজাইনার পাতায় কাজ শেষে "এই ডিজাইন সংরক্ষণ করুন" দিয়ে সেভ করুন। পরে খুলে পরিবর্তন করে PNG, PDF বা SVG নামাতে পারবেন।</p>
  <p><a class="btn" href="<?= h(a_url('tools-card')) ?>">নতুন কার্ড বানান</a></p>
  <?php if (!$items): ?>
    <p class="cl-muted">এখনো কোনো কার্ড সংরক্ষিত নেই।</p>
  <?php else: ?>
  <div style="overflow-x:auto">
  <table class="cl-table">
    <thead><tr><th>নাম</th><th>শিরোনাম ও ধরন</th><th>শেষ বদল</th><th>কাজ</th></tr></thead>
    <tbody>
    <?php foreach ($items as $r):
        $spec = cs_spec_from_stored((string) $r['spec']);
        $sizes = cs_sizes();
        $sizeLabel = $sizes[$spec['size']]['label'] ?? $spec['size'];
    ?>
      <tr>
        <td><strong><?= h((string) $r['title']) ?></strong></td>
        <td><?= h($spec['headline']) ?><div class="cl-muted"><?= h($sizeLabel) ?></div></td>
        <td><?= $r['updated_at'] ? h(bn_date((string) $r['updated_at'])) : '—' ?></td>
        <td>
          <div class="cl-acts">
            <a class="btn" href="<?= h(a_url('tools-card') . '?' . cs_query($spec)) ?>">খুলুন ও সম্পাদনা</a>
            <a class="btn" href="<?= h(a_url('tools-card-image') . '?' . cs_query($spec) . '&fmt=' . (cs_available() ? 'png' : 'svg') . '&dl=1') ?>">নামান</a>
            <form method="post" style="display:inline" onsubmit="return confirm('এই কার্ডটি মুছবেন?');">
              <?= csrf_field() ?>
              <input type="hidden" name="act" value="delete">
              <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
              <button class="btn" type="submit">মুছুন</button>
            </form>
          </div>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
  <?php endif; ?>
</div>
<?php admin_foot();
