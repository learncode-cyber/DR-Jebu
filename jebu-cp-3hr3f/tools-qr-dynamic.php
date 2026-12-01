<?php
declare(strict_types=1);
require __DIR__ . '/_admin.php';
require_once __DIR__ . '/../app/qr_studio.php';
require_once __DIR__ . '/../app/qr_dynamic.php';
$u = require_perm('content');

if (is_post()) {
    csrf_require();
    $act = (string) ($_POST['act'] ?? '');
    $id = (int) ($_POST['id'] ?? 0);
    $err = '';
    if ($act === 'create') {
        $new = qrd_create((string) ($_POST['title'] ?? ''), (string) ($_POST['url'] ?? ''), $err);
        if ($new !== null) {
            flash('ok', 'ডায়নামিক QR তৈরি হয়েছে। এখন এর ছবি বা PDF নামিয়ে ছাপাতে পারেন।');
        } else {
            flash('err', $err);
        }
    } elseif ($act === 'update' && $id > 0) {
        if (qrd_update($id, (string) ($_POST['title'] ?? ''), (string) ($_POST['url'] ?? ''), $err)) {
            flash('ok', 'লিংক বদলানো হয়েছে। ছাপা QR একই থাকবে।');
        } else {
            flash('err', $err);
        }
    } elseif ($act === 'toggle' && $id > 0) {
        qrd_set_active($id, (string) ($_POST['on'] ?? '') === '1');
        flash('ok', 'অবস্থা বদলানো হয়েছে।');
    } elseif ($act === 'delete' && $id > 0) {
        qrd_delete($id);
        flash('ok', 'কোডটি মুছে ফেলা হয়েছে। ছাপা QR আর কাজ করবে না।');
    }
    redirect(a_url('tools-qr-dynamic'));
}

$rows = qrd_list(200);
admin_head('ডায়নামিক QR');
?>
<style>
.dq-table{width:100%;border-collapse:collapse;font-size:.92rem}
.dq-table th,.dq-table td{padding:8px;border-bottom:1px solid var(--line,#e5e7eb);text-align:left;vertical-align:top}
.dq-table .muted{color:#666;font-size:.8rem;word-break:break-all}
.dq-acts{display:flex;gap:6px;flex-wrap:wrap}
.dq-spark{display:flex;align-items:flex-end;gap:2px;height:30px;margin-top:4px}
.dq-spark span{flex:1;min-width:4px;background:var(--accent,#5a1a3a);border-radius:2px 2px 0 0;opacity:.8}
.dq-form{display:grid;gap:8px;grid-template-columns:1fr 2fr auto;align-items:end}
.dq-form label{font-size:.85rem;display:block}
.dq-form input{width:100%}
@media (max-width:720px){.dq-form{grid-template-columns:1fr}}
</style>
<div class="panel">
  <h2>ডায়নামিক QR</h2>
  <p style="margin-top:0">এই QR-এ একটি ছোট লিংক থাকে। স্ক্যান গোনা হয় এবং লিংকের গন্তব্য পরে বদলানো যায়। স্ক্যানকারীর IP বা ডিভাইসের তথ্য রাখা হয় না।</p>

  <form method="post" class="dq-form" style="margin-bottom:18px">
    <?= csrf_field() ?>
    <input type="hidden" name="act" value="create">
    <div><label>নাম (শুধু আপনার জন্য)<input name="title" maxlength="120" required placeholder="যেমন: ক্লিনিক ব্রোশিওর"></label></div>
    <div><label>গন্তব্য লিংক (https বা www.domain.com)<input name="url" maxlength="2000" required placeholder="https://drjebunnesa.online/appointment"></label></div>
    <div><button class="btn" type="submit">নতুন কোড বানান</button></div>
  </form>

  <?php if (!$rows): ?>
    <p class="muted">এখনো কোনো ডায়নামিক QR নেই।</p>
  <?php else: ?>
  <div style="overflow-x:auto">
  <table class="dq-table">
    <thead><tr><th>নাম</th><th>ছোট লিংক ও গন্তব্য</th><th>স্ক্যান</th><th>শেষ স্ক্যান</th><th>অবস্থা</th><th>কাজ</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): $short = qrd_short_url((string) $r['token']); ?>
      <tr>
        <td><strong><?= h((string) $r['title']) ?></strong></td>
        <td>
          <div><a href="<?= h($short) ?>" target="_blank" rel="noopener"><?= h($short) ?></a></div>
          <div class="muted">→ <?= h((string) $r['target']) ?></div>
          <details style="margin-top:6px"><summary>নাম বা লিংক বদলান</summary>
            <form method="post" class="dq-form" style="margin-top:6px">
              <?= csrf_field() ?>
              <input type="hidden" name="act" value="update">
              <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
              <div><label>নাম<input name="title" maxlength="120" required value="<?= h((string) $r['title']) ?>"></label></div>
              <div><label>নতুন গন্তব্য<input name="url" maxlength="2000" required value="<?= h((string) $r['target']) ?>"></label></div>
              <div><button class="btn" type="submit">সংরক্ষণ</button></div>
            </form>
          </details>
        </td>
        <td><?php
          $daily = qrd_daily((int) $r['id'], 14);
          $peak = max(1, max($daily));
        ?>
          <div><?= bn_num((int) $r['scans']) ?></div>
          <div class="dq-spark" title="গত ১৪ দিনের স্ক্যান">
          <?php foreach ($daily as $d => $n): ?><span title="<?= h(bn_date($d . ' 00:00:00')) ?>: <?= h(bn_num($n)) ?>" style="height:<?= max(2, (int) round($n / $peak * 28)) ?>px"></span><?php endforeach; ?>
          </div>
        </td>
        <td><?= $r['last_scan'] ? h(bn_date((string) $r['last_scan'])) : '—' ?></td>
        <td><?= (int) $r['active'] === 1 ? 'সক্রিয়' : 'বন্ধ' ?></td>
        <td>
          <div class="dq-acts">
            <a class="btn" href="<?= h(a_url('tools-qr') . '?' . qrs_query(['type' => 'url', 'url' => $short])) ?>">QR নামান</a>
            <form method="post" style="display:inline">
              <?= csrf_field() ?>
              <input type="hidden" name="act" value="toggle">
              <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
              <input type="hidden" name="on" value="<?= (int) $r['active'] === 1 ? '0' : '1' ?>">
              <button class="btn" type="submit"><?= (int) $r['active'] === 1 ? 'বন্ধ করুন' : 'চালু করুন' ?></button>
            </form>
            <form method="post" style="display:inline" onsubmit="return confirm('এই কোডটি মুছবেন? ছাপা QR আর কাজ করবে না।');">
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
