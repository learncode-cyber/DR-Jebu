<?php
declare(strict_types=1);
require __DIR__ . '/_admin.php';
require_once __DIR__ . '/../app/card_studio.php';
require_perm('content');

$filled = isset($_GET['headline']) || isset($_GET['body']);
$req = $filled ? cs_request($_GET) : null;
$spec = $req['spec'] ?? cs_request(['headline' => 'আপনার শিরোনাম', 'sub' => '', 'body' => '', 'contact' => ''])['spec'];
$layout = $req ? cs_svg($spec) : ['fits' => true, 'shrunk' => false];
$fits = $layout['fits'];
$avail = cs_available();
$sizes = cs_sizes();
$formQuery = cs_query($spec);

admin_head('কার্ড ও পোস্টার ডিজাইনার');
?>
<style>
.cd-grid{display:grid;grid-template-columns:minmax(260px,1fr) minmax(260px,1.2fr);gap:18px;align-items:start}
@media (max-width:820px){.cd-grid{grid-template-columns:1fr}}
.cd-grid label{display:block;font-size:.85rem;margin-bottom:8px}
.cd-grid input[type=text],.cd-grid textarea,.cd-grid select{width:100%}
.cd-prev{background:#f3f4f6;border:1px solid var(--line,#e5e7eb);border-radius:10px;padding:12px;text-align:center}
.cd-prev img{max-width:100%;height:auto;max-height:70vh;background:#fff}
.cd-acts{display:flex;gap:8px;flex-wrap:wrap;margin-top:10px;justify-content:center}
.cd-note{font-size:.85rem;color:#666}
</style>
<div class="panel">
  <h2>কার্ড ও পোস্টার ডিজাইনার</h2>
  <?php if ($req && !$req['ok']): ?>
    <div class="flash err"><?= h(implode(' ', $req['errors'])) ?></div>
  <?php endif; ?>
  <?php if ($req && !$fits): ?>
    <div class="flash err">লেখা এখনও বড়। কিছু লেখা কার্ডের বাইরে যেতে পারে, তাই লেখা কমান।</div>
  <?php elseif ($req && !empty($layout['shrunk'])): ?>
    <div class="flash err">লেখা কার্ডে ধরাতে কিছুটা ছোট করা হয়েছে।</div>
  <?php endif; ?>
  <?php if (!$avail): ?>
    <p class="cd-note">এই সার্ভারে PNG ও PDF তৈরির সুবিধা নেই। SVG নামিয়ে ডিজাইন ব্যবহার করতে পারবেন।</p>
  <?php endif; ?>

  <div class="cd-grid">
    <form method="get" class="cd-form">
      <label>ধরন
        <select name="size">
          <?php foreach ($sizes as $k => $s): ?>
            <option value="<?= h($k) ?>" <?= $spec['size'] === $k ? 'selected' : '' ?>><?= h($s['label']) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label>সাজ
        <select name="tpl">
          <?php foreach (cs_templates() as $k => $label): ?>
            <option value="<?= h($k) ?>" <?= $spec['tpl'] === $k ? 'selected' : '' ?>><?= h($label) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label>শিরোনাম (বড়)<input type="text" name="headline" maxlength="90" required value="<?= h($spec['headline']) ?>"></label>
      <label>উপশিরোনাম<input type="text" name="sub" maxlength="120" value="<?= h($spec['sub']) ?>"></label>
      <label>মূল লেখা (প্রতি লাইনে একটি, সর্বোচ্চ ৪টি)<textarea name="body" rows="4"><?= h(implode("\n", $spec['lines'])) ?></textarea></label>
      <label>যোগাযোগ (ফোন/ওয়েবসাইট)<input type="text" name="contact" maxlength="160" value="<?= h($spec['contact']) ?>"></label>
      <label>QR কোডের লিংক (ঐচ্ছিক, https বা www.domain.com)<input type="text" name="qr_url" maxlength="2000" value="<?= h($spec['qr_url']) ?>"></label>
      <div style="display:grid;grid-template-columns:repeat(3,1fr);gap:8px">
        <label>পটভূমি<input type="text" name="bg" value="<?= h($spec['bg']) ?>" placeholder="#fdf6ee"></label>
        <label>লেখা<input type="text" name="ink" value="<?= h($spec['ink']) ?>" placeholder="#333333"></label>
        <label>মূল রঙ<input type="text" name="accent" value="<?= h($spec['accent']) ?>" placeholder="#5a1a3a"></label>
      </div>
      <p><button class="btn" type="submit">প্রিভিউ দেখুন</button></p>
    </form>

    <div class="cd-prev">
      <img src="<?= h(a_url('tools-card-image') . '?' . $formQuery . '&fmt=' . ($avail ? 'png' : 'svg')) ?>" alt="কার্ডের প্রিভিউ">
      <div class="cd-acts">
        <?php if ($avail): ?>
          <a class="btn" href="<?= h(a_url('tools-card-image') . '?' . $formQuery . '&fmt=png&dl=1') ?>">PNG নামান</a>
          <a class="btn" href="<?= h(a_url('tools-card-image') . '?' . $formQuery . '&fmt=pdf&dl=1') ?>">PDF নামান</a>
        <?php endif; ?>
        <a class="btn" href="<?= h(a_url('tools-card-image') . '?' . $formQuery . '&fmt=svg&dl=1') ?>">SVG নামান</a>
      </div>
      <form method="post" action="<?= h(a_url('tools-card-library')) ?>" class="cd-save">
        <?= csrf_field() ?>
        <input type="hidden" name="act" value="save">
        <input type="hidden" name="size" value="<?= h($spec['size']) ?>">
        <input type="hidden" name="tpl" value="<?= h($spec['tpl']) ?>">
        <input type="hidden" name="bg" value="<?= h($spec['bg']) ?>">
        <input type="hidden" name="ink" value="<?= h($spec['ink']) ?>">
        <input type="hidden" name="accent" value="<?= h($spec['accent']) ?>">
        <input type="hidden" name="headline" value="<?= h($spec['headline']) ?>">
        <input type="hidden" name="sub" value="<?= h($spec['sub']) ?>">
        <textarea name="body" hidden><?= h(implode("\n", $spec['lines'])) ?></textarea>
        <input type="hidden" name="contact" value="<?= h($spec['contact']) ?>">
        <input type="hidden" name="qr_url" value="<?= h($spec['qr_url']) ?>">
        <label>সংরক্ষণের নাম<input type="text" name="title" maxlength="120" required placeholder="যেমন: জুলাই ক্যাম্প পোস্টার"></label>
        <p><button class="btn" type="submit">এই ডিজাইন সংরক্ষণ করুন</button> <a href="<?= h(a_url('tools-card-library')) ?>">সংরক্ষিত কার্ড দেখুন</a></p>
      </form>
      <p class="cd-note">সংরক্ষণ না করলে এই ডিজাইন পরে আর পাওয়া যাবে না। ফাইল নামিয়েও রাখতে পারেন।</p>
    </div>
  </div>
</div>
<?php admin_foot();
