<?php
declare(strict_types=1);
require __DIR__ . '/_admin.php';
require_once __DIR__ . '/../app/qr_studio.php';
require_once __DIR__ . '/../app/richtext.php';
$u = require_perm('content');

// POST actions: save to library, upload or clear the logo / picture. The design is carried back in the URL.
if (is_post()) {
    csrf_require();
    $act = (string) ($_POST['act'] ?? '');
    $carry = qrs_params_only($_POST);
    if ($act === 'save') {
        $err = '';
        $id = qrs_lib_save((string) ($_POST['title'] ?? ''), $carry, $err);
        if ($id !== null) {
            flash('ok', 'ডিজাইন লাইব্রেরিতে সংরক্ষিত হয়েছে।');
            redirect(a_url('tools-qr-library'));
        }
        flash('err', $err);
    } elseif ($act === 'clear_logo') {
        $carry['logo'] = '';
        flash('ok', 'লোগো সরানো হয়েছে।');
    } elseif ($act === 'clear_art') {
        $carry['art'] = '';
        flash('ok', 'ছবি সরানো হয়েছে।');
    } elseif ($act === 'logo' || $act === 'art') {
        $field = $act === 'logo' ? 'logo_file' : 'art_file';
        $maxSide = $act === 'logo' ? 600 : 1200;
        if (isset($_FILES[$field]) && (int) ($_FILES[$field]['error'] ?? 4) === UPLOAD_ERR_OK) {
            $err = '';
            $tok = qrs_logo_save((string) $_FILES[$field]['tmp_name'], $err, $maxSide);
            if ($tok !== null) {
                $carry[$act] = $tok;
                flash('ok', $act === 'logo' ? 'লোগো যুক্ত হয়েছে।' : 'ছবি যুক্ত হয়েছে। ছবির রং থেকে QR তৈরি হচ্ছে।');
            } else {
                flash('err', $err);
            }
        } else {
            flash('err', 'ফাইল বেছে নিন।');
        }
    }
    redirect(a_url('tools-qr') . '?' . qrs_query($carry));
}

// Sliders send percentages (logo_pct_p, art_mix_p); the design works in fractions (0.18, 0.85).
$src = $_GET;
if (isset($src['logo_pct_p'])) { $src['logo_pct'] = (string) ((int) $src['logo_pct_p'] / 100); }
if (isset($src['art_mix_p'])) { $src['art_mix'] = (string) ((int) $src['art_mix_p'] / 100); }
$design = qrs_design_from_request($src);
$d = $design['design'];
$qs = qrs_query([
    'type' => $design['type'], 'url' => (string) ($src['url'] ?? ''), 'path' => (string) ($src['path'] ?? ''),
    'phone' => (string) ($src['phone'] ?? ''), 'msg' => (string) ($src['msg'] ?? ''), 'text' => (string) ($src['text'] ?? ''),
    'fg' => $d['fg'], 'bg' => $d['bg'], 'eye' => $d['eye'], 'fg2' => $d['fg2'], 'grad' => $d['grad'],
    'mod' => $d['mod'], 'eye_style' => $d['eye_style'], 'ecc' => $d['ecc'],
    'logo' => $d['logo'], 'logo_pct' => $d['logo_pct'], 'art' => $d['art'], 'art_mix' => $d['art_mix'], 'px' => $d['px'],
]);
$imgBase = a_url('tools-qr-image');
$suggest = rich_link_suggestions();
$mixPct = (int) round($d['art_mix'] * 100);

admin_head('QR স্টুডিও');
?>
<style>
.qr-grid{display:grid;grid-template-columns:minmax(0,1fr) minmax(260px,360px);gap:18px;align-items:start}
@media (max-width:900px){.qr-grid{grid-template-columns:1fr}}
.qr-prev{background:#fff;border:1px solid var(--line,#e5e7eb);border-radius:10px;padding:14px;text-align:center}
.qr-prev img{max-width:100%;height:auto;display:block;margin:0 auto}
.qr-row{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px}
@media (max-width:600px){.qr-row{grid-template-columns:1fr}}
.qr-dl{display:flex;flex-wrap:wrap;gap:8px;margin-top:12px}
.qr-note{font-size:.85rem;color:#666}
.qr-box{margin-top:18px;padding-top:14px;border-top:1px solid var(--line,#e5e7eb)}
</style>
<div class="panel">
  <h2>QR স্টুডিও</h2>
  <p class="qr-note" style="margin-top:0">লিংক বা লেখা দিয়ে QR বানান। প্রিন্টের আগে নিজের ফোনে স্ক্যান করে দেখে নিন। অন্য ব্র্যান্ডের লোগো বা ছবি ব্যবহার করলে সেই মালিকের অনুমতি থাকতে হবে। <a href="<?= h(a_url('tools-qr-library')) ?>">সংরক্ষিত ডিজাইন দেখুন</a></p>

  <?php if ($design['errors']): ?>
  <div class="flash err" style="margin:10px 0"><?php foreach ($design['errors'] as $er): ?><div><?= h($er) ?></div><?php endforeach; ?></div>
  <?php endif; ?>

  <div class="qr-grid">
    <div>
      <form method="get" action="<?= h(a_url('tools-qr')) ?>" class="form">
        <input type="hidden" name="logo" value="<?= h($d['logo']) ?>">
        <input type="hidden" name="art" value="<?= h($d['art']) ?>">
        <label>কিসের জন্য QR
          <select name="type">
            <?php foreach (['url' => 'যেকোনো লিংক (https)', 'internal' => 'ওয়েবসাইটের পেজ', 'whatsapp' => 'WhatsApp চ্যাট', 'phone' => 'ফোন কল', 'text' => 'সাধারণ লেখা'] as $k => $l): ?>
            <option value="<?= h($k) ?>" <?= $design['type'] === $k ? 'selected' : '' ?>><?= h($l) ?></option>
            <?php endforeach; ?>
          </select></label>

        <label>লিংক (যেকোনো https লিংক বা www.domain.com)
          <input type="text" name="url" value="<?= h((string) ($src['url'] ?? '')) ?>" placeholder="https://www.example.com/page"></label>

        <label>ওয়েবসাইটের পেজ বেছে নিন
          <select name="path">
            <option value="">— বেছে নিন —</option>
            <?php foreach ($suggest as $s):
                $p = parse_url((string) $s['u'], PHP_URL_PATH) ?: (string) $s['u'];
                $sel = (string) ($src['path'] ?? '') === $p ? 'selected' : '';
            ?>
            <option value="<?= h($p) ?>" <?= $sel ?>><?= h($s['t']) ?> (<?= h($p) ?>)</option>
            <?php endforeach; ?>
          </select></label>

        <div class="qr-row">
          <label>ফোন নম্বর (WhatsApp / কল)
            <input type="text" name="phone" value="<?= h((string) ($src['phone'] ?? setting('phone_display'))) ?>" placeholder="01410-158133"></label>
          <label>WhatsApp বার্তা (ঐচ্ছিক)
            <input type="text" name="msg" value="<?= h((string) ($src['msg'] ?? '')) ?>" maxlength="300"></label>
        </div>
        <label>সাধারণ লেখা (শুধু "সাধারণ লেখা" ধরনের জন্য)
          <input type="text" name="text" value="<?= h((string) ($src['text'] ?? '')) ?>" maxlength="500"></label>

        <div class="qr-row">
          <label>মডিউলের রং<input type="color" name="fg" value="<?= h($d['fg']) ?>"></label>
          <label>পটভূমির রং<input type="color" name="bg" value="<?= h($d['bg']) ?>"></label>
          <label>কোণার (eye) রং<input type="color" name="eye" value="<?= h($d['eye']) ?>"></label>
          <label>দ্বিতীয় রং (গ্র্যাডিয়েন্ট, ঐচ্ছিক)<input type="color" name="fg2" value="<?= h($d['fg2'] !== '' ? $d['fg2'] : '#a0306a') ?>"></label>
        </div>
        <div class="qr-row">
          <label>গ্র্যাডিয়েন্ট
            <select name="grad">
              <?php foreach (['none' => 'নেই', 'diag' => 'কোণাকুণি', 'vert' => 'উপর-নিচ'] as $k => $l): ?>
              <option value="<?= h($k) ?>" <?= $d['grad'] === $k ? 'selected' : '' ?>><?= h($l) ?></option>
              <?php endforeach; ?>
            </select></label>
          <label>মডিউলের আকৃতি
            <select name="mod">
              <?php foreach (['square' => 'বর্গাকার', 'rounded' => 'গোলাকার কোণ', 'dot' => 'বিন্দু'] as $k => $l): ?>
              <option value="<?= h($k) ?>" <?= $d['mod'] === $k ? 'selected' : '' ?>><?= h($l) ?></option>
              <?php endforeach; ?>
            </select></label>
          <label>কোণার আকৃতি
            <select name="eye_style">
              <?php foreach (['square' => 'বর্গাকার', 'rounded' => 'গোলাকার', 'circle' => 'বৃত্ত'] as $k => $l): ?>
              <option value="<?= h($k) ?>" <?= $d['eye_style'] === $k ? 'selected' : '' ?>><?= h($l) ?></option>
              <?php endforeach; ?>
            </select></label>
          <label>ত্রুটি সংশোধন (ECC)
            <select name="ecc">
              <?php foreach (['auto' => 'স্বয়ংক্রিয়', 'L' => 'L (সর্বনিম্ন)', 'M' => 'M', 'Q' => 'Q', 'H' => 'H (সর্বোচ্চ)'] as $k => $l): ?>
              <option value="<?= h($k) ?>" <?= $d['ecc'] === $k ? 'selected' : '' ?>><?= h($l) ?></option>
              <?php endforeach; ?>
            </select></label>
        </div>
        <div class="qr-row">
          <label>লোগোর আকার (<span id="pctOut"><?= h((string) round($d['logo_pct'] * 100)) ?></span>%)
            <input type="range" name="logo_pct_p" min="12" max="22" step="1" value="<?= h((string) round($d['logo_pct'] * 100)) ?>" oninput="document.getElementById('pctOut').textContent=this.value">
          </label>
          <label>ছবির রং কতটা আসবে (<span id="mixOut"><?= h((string) $mixPct) ?></span>%)
            <input type="range" name="art_mix_p" min="0" max="100" step="5" value="<?= h((string) $mixPct) ?>" oninput="document.getElementById('mixOut').textContent=this.value">
          </label>
        </div>
        <label>প্রিভিউ/ডাউনলোড সাইজ (পিক্সেল)
          <input type="number" name="px" min="<?= QRS_PX_MIN ?>" max="<?= QRS_PX_MAX ?>" value="<?= h((string) $d['px']) ?>"></label>
        <button class="btn" type="submit">প্রিভিউ আপডেট করুন</button>
      </form>

      <div class="qr-box">
        <form method="post" action="<?= h(a_url('tools-qr')) ?>" enctype="multipart/form-data" class="form">
          <?= csrf_field() ?>
          <input type="hidden" name="act" value="logo">
          <input type="hidden" name="art" value="<?= h($d['art']) ?>">
          <?php foreach (qrs_params_only($src) as $k => $v): if ($k === 'logo' || $k === 'art') { continue; } ?>
          <input type="hidden" name="<?= h($k) ?>" value="<?= h($v) ?>">
          <?php endforeach; ?>
          <input type="hidden" name="logo" value="<?= h($d['logo']) ?>">
          <label>নিজের লোগো (PNG/JPG/WEBP, ২ MB পর্যন্ত, কমপক্ষে ৬৪×৬৪)
            <input type="file" name="logo_file" accept="image/png,image/jpeg,image/webp"></label>
          <div style="display:flex;gap:8px;flex-wrap:wrap">
            <button class="btn" type="submit">লোগো আপলোড</button>
            <?php if ($d['logo'] !== ''): ?><button class="btn ghost" type="submit" name="act" value="clear_logo">লোগো সরান</button><?php endif; ?>
          </div>
        </form>
      </div>

      <div class="qr-box">
        <form method="post" action="<?= h(a_url('tools-qr')) ?>" enctype="multipart/form-data" class="form">
          <?= csrf_field() ?>
          <input type="hidden" name="act" value="art">
          <input type="hidden" name="logo" value="<?= h($d['logo']) ?>">
          <?php foreach (qrs_params_only($src) as $k => $v): if ($k === 'logo' || $k === 'art') { continue; } ?>
          <input type="hidden" name="<?= h($k) ?>" value="<?= h($v) ?>">
          <?php endforeach; ?>
          <input type="hidden" name="art" value="<?= h($d['art']) ?>">
          <label>ছবিওয়ালা QR-এর ছবি (JPG/PNG/WEBP, ২ MB পর্যন্ত, বর্গাকার হলে ভালো)
            <input type="file" name="art_file" accept="image/png,image/jpeg,image/webp"></label>
          <div style="display:flex;gap:8px;flex-wrap:wrap">
            <button class="btn" type="submit">ছবি আপলোড</button>
            <?php if ($d['art'] !== ''): ?><button class="btn ghost" type="submit" name="act" value="clear_art">ছবি সরান</button><?php endif; ?>
          </div>
        </form>
      </div>

      <?php if ($design['ok']): ?>
      <div class="qr-box">
        <form method="post" action="<?= h(a_url('tools-qr')) ?>" class="form">
          <?= csrf_field() ?>
          <input type="hidden" name="act" value="save">
          <?php foreach (qrs_params_only($src) as $k => $v): ?>
          <input type="hidden" name="<?= h($k) ?>" value="<?= h($v) ?>">
          <?php endforeach; ?>
          <input type="hidden" name="logo" value="<?= h($d['logo']) ?>">
          <input type="hidden" name="art" value="<?= h($d['art']) ?>">
          <label>এই ডিজাইনের নাম (লাইব্রেরিতে সংরক্ষণ)
            <input type="text" name="title" maxlength="120" placeholder="যেমন: অ্যাপয়েন্টমেন্ট কার্ড QR"></label>
          <button class="btn" type="submit">লাইব্রেরিতে সংরক্ষণ</button>
        </form>
      </div>
      <?php endif; ?>
    </div>

    <div>
      <div class="qr-prev">
        <?php if ($design['ok']): ?>
        <img src="<?= h($imgBase . '?' . $qs . '&fmt=png') ?>" alt="QR কোড প্রিভিউ" width="320" height="320">
        <?php else: ?>
        <p class="qr-note">উপরের ভুলগুলো ঠিক করলে প্রিভিউ আসবে।</p>
        <?php endif; ?>
      </div>
      <?php if ($design['ok']): ?>
      <div class="qr-dl">
        <?php foreach (['png' => 'PNG', 'jpg' => 'JPG', 'svg' => 'SVG', 'pdf' => 'PDF'] as $f => $label): ?>
        <a class="btn" href="<?= h($imgBase . '?' . $qs . '&fmt=' . $f . '&dl=1') ?>"><?= h($label) ?> ডাউনলোড</a>
        <?php endforeach; ?>
      </div>
      <p class="qr-note">প্রিন্টের জন্য PNG বা PDF ভালো। ওয়েবে ব্যবহারের জন্য SVG বা PNG।</p>
      <?php endif; ?>
    </div>
  </div>
</div>
<?php admin_foot();
