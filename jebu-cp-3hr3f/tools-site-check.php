<?php
declare(strict_types=1);
require __DIR__ . '/_admin.php';
require_once __DIR__ . '/../app/seo_site_check.php';
require_perm('content');
set_time_limit(180);

// CSV of one saved weekly run (problem pages only), for the client report or a fix list.
if (isset($_GET['csv'], $_GET['run_id'])) {
    $saved = sc_run_get((int) $_GET['run_id']);
    if ($saved === null) { http_response_code(404); exit('পাওয়া যায়নি'); }
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="site-check-' . gmdate('Y-m-d', strtotime((string) $saved['ran_at'])) . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['পেজ (URL)', 'ফল', 'সমস্যার ধরন', 'বিবরণ']);
    $labels = ['crit' => 'জরুরি', 'warn' => 'সতর্কতা', 'tip' => 'পরামর্শ'];
    foreach ($saved['problems'] as $p) {
        foreach ($p['issues'] as $iss) {
            $cell = static fn($v) => preg_match('/^[=+\-@]/', (string) $v) ? "'" . $v : (string) $v; // CSV-injection guard
            fputcsv($out, array_map($cell, [(string) $p['url'], $labels[(string) $p['worst']] ?? '', $labels[(string) $iss['level']] ?? '', (string) $iss['text']]));
        }
    }
    fclose($out);
    exit;
}

$host = (string) parse_url(SITE_URL, PHP_URL_HOST);
$offset = max(0, (int) ($_GET['offset'] ?? 0));
$run = isset($_GET['run']);
$results = [];
$summary = null;
$error = '';
$total = 0;

if ($run && $host !== '') {
    $chk = sc_check_batch(rtrim(SITE_URL, '/'), $host, $offset, SC_BATCH);
    $error = $chk['error'];
    $total = $chk['total'];
    $results = $chk['results'];
}

$next = $offset + SC_BATCH;
admin_head('সাইট চেক (লাইভ পেজ)');
?>
<style>
.sc-tag{display:inline-block;padding:2px 8px;border-radius:999px;font-size:.78rem;color:#fff}
.sc-crit{background:#b91c1c}.sc-warn{background:#b45309}.sc-tip{background:#2563eb}.sc-ok{background:#15803d}
.sc-table{width:100%;border-collapse:collapse;font-size:.9rem}
.sc-table th,.sc-table td{padding:8px;border-bottom:1px solid var(--line,#e5e7eb);text-align:left;vertical-align:top}
.sc-table .url{word-break:break-all;font-size:.82rem}
.sc-table li{margin:2px 0}
</style>
<div class="panel">
  <h2>সাইট চেক (লাইভ পেজ)</h2>
  <p style="margin-top:0">সাইটম্যাপের পেজগুলো সার্চ ইঞ্জিনের মতো করে পড়া হয়। শিরোনাম, মেটা বিবরণ, H1, canonical, ছবির alt, ভাঙা ভেতরের লিংক ও লোড সময় দেখা হয়। শুধু পড়া হয়, কিছু বদলানো হয় না এবং কোনো তথ্য সংরক্ষণ হয় না।</p>
  <?php if ($error): ?><div class="flash err"><?= h($error) ?></div><?php endif; ?>
  <form method="get" style="margin:12px 0">
    <input type="hidden" name="run" value="1">
    <input type="hidden" name="offset" value="<?= (int) $offset ?>">
    <button class="btn" type="submit">এই ব্যাচ পরীক্ষা করুন (<?= h(bn_num($offset + 1)) ?> থেকে)</button>
  </form>

  <?php if ($run && !$error && $results): ?>
    <p>এই ব্যাচে <strong><?= h(bn_num(count($results))) ?></strong>টি পেজ। মোট সাইটম্যাপ পেজ: <strong><?= h(bn_num($total)) ?></strong>।
    <?php if ($next < $total): ?>
      <a class="btn" href="<?= h(a_url('tools-site-check', ['run' => 1, 'offset' => $next])) ?>">পরের ব্যাচ →</a>
    <?php else: ?>
      সবগুলো পেজ দেখা হয়েছে।
    <?php endif; ?></p>
    <table class="sc-table">
      <thead><tr><th>পেজ</th><th>ফল</th><th>সমস্যা ও পরামর্শ</th></tr></thead>
      <tbody>
      <?php foreach ($results as $r): $cls = ['crit' => 'sc-crit', 'warn' => 'sc-warn', 'tip' => 'sc-tip', 'ok' => 'sc-ok'][$r['worst']];
            $lbl = ['crit' => 'জরুরি', 'warn' => 'সতর্কতা', 'tip' => 'পরামর্শ', 'ok' => 'ভালো'][$r['worst']]; ?>
        <tr>
          <td class="url"><a href="<?= h($r['url']) ?>" target="_blank" rel="noopener"><?= h(parse_url($r['url'], PHP_URL_PATH) ?: '/') ?></a><br><span class="muted"><?= h(bn_num(number_format($r['seconds'], 1, '.', ''))) ?> সেকেন্ড</span></td>
          <td><span class="sc-tag <?= $cls ?>"><?= h($lbl) ?></span></td>
          <td>
            <?php if (!$r['issues']): ?><span class="muted">কোনো সমস্যা পাওয়া যায়নি</span><?php endif; ?>
            <ul style="margin:0;padding-left:18px">
            <?php foreach ($r['issues'] as $iss): ?>
              <li><span class="sc-tag sc-<?= h($iss['level']) ?>"><?= h(['crit' => 'জরুরি', 'warn' => 'সতর্কতা', 'tip' => 'পরামর্শ'][$iss['level']]) ?></span> <?= h($iss['text']) ?></li>
            <?php endforeach; ?>
            </ul>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  <?php endif; ?>
</div>

<div class="panel">
  <h2>সাপ্তাহিক স্বয়ংক্রিয় চেকের ইতিহাস</h2>
  <p style="margin-top:0">হোস্টিং-এর cron থেকে সপ্তাহে একবার পুরো সাইটম্যাপ পড়া হয়। এখানে শুধু সারসংক্ষেপ ও সমস্যাযুক্ত পেজের তালিকা থাকে।</p>
  <details style="margin-bottom:12px"><summary>cron কীভাবে সেট করবেন</summary>
    <p class="muted">হোস্টিং প্যানেলে Cron Jobs খুলুন। সপ্তাহে একবার (যেমন রবিবার রাত ২টা) নিচের কমান্ড যোগ করুন:</p>
    <p><code>/usr/local/bin/php /home/USER/public_html/app/cron/site_check.php &gt;/dev/null 2&gt;&amp;1</code></p>
    <p class="muted">USER-এর জায়গায় আপনার হোস্টিং ইউজারনেম বসান। পথ ভুল হলে প্যানেলের "PHP path" দেখে নিন।</p>
  </details>
  <?php $runs = sc_runs_list(20); $openId = (int) ($_GET['run_id'] ?? 0); $open = $openId > 0 ? sc_run_get($openId) : null; ?>
  <?php if ($runs && (int) $runs[0]['crit'] > 0): ?>
    <div class="flash err">সর্বশেষ সাপ্তাহিক চেকে <?= h(bn_num((int) $runs[0]['crit'])) ?>টি পেজে জরুরি সমস্যা আছে। <a href="<?= h(a_url('tools-site-check', ['run_id' => (int) $runs[0]['id']])) ?>">দেখুন</a></div>
  <?php endif; ?>
  <?php if (!$runs): ?>
    <p class="muted">এখনো কোনো স্বয়ংক্রিয় চেক চালানো হয়নি।</p>
  <?php else: ?>
  <div style="overflow-x:auto">
  <table class="sc-table">
    <thead><tr><th>সময় (ঢাকা)</th><th>পেজ</th><th>জরুরি</th><th>সতর্কতা</th><th>পরামর্শ</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($runs as $r): ?>
      <tr>
        <td><?= h(bn_date((string) $r['ran_at'])) ?></td>
        <td><?= h(bn_num((int) $r['pages'])) ?></td>
        <td><?= h(bn_num((int) $r['crit'])) ?></td>
        <td><?= h(bn_num((int) $r['warn'])) ?></td>
        <td><?= h(bn_num((int) $r['tip'])) ?></td>
        <td><a href="<?= h(a_url('tools-site-check', ['run_id' => (int) $r['id']])) ?>">বিস্তারিত</a> · <a href="<?= h(a_url('tools-site-check', ['run_id' => (int) $r['id'], 'csv' => 1])) ?>">CSV</a></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
  <?php endif; ?>
  <?php if ($open): ?>
    <h3 style="margin-top:18px">সমস্যাযুক্ত পেজ (<?= h(bn_date((string) $open['ran_at'])) ?>)</h3>
    <?php if (!$open['problems']): ?>
      <p class="muted">এই চেকে জরুরি বা সতর্কতার সমস্যা পাওয়া যায়নি।</p>
    <?php else: ?>
    <table class="sc-table">
      <thead><tr><th>পেজ</th><th>ফল</th><th>সমস্যা</th></tr></thead>
      <tbody>
      <?php foreach ($open['problems'] as $p): ?>
        <tr>
          <td class="url"><?= h(parse_url((string) $p['url'], PHP_URL_PATH) ?: '/') ?></td>
          <td><span class="sc-tag sc-<?= h((string) $p['worst']) ?>"><?= h(['crit' => 'জরুরি', 'warn' => 'সতর্কতা'][(string) $p['worst']] ?? '') ?></span></td>
          <td><ul style="margin:0;padding-left:18px">
            <?php foreach ($p['issues'] as $iss): ?>
              <li><span class="sc-tag sc-<?= h((string) $iss['level']) ?>"><?= h(['crit' => 'জরুরি', 'warn' => 'সতর্কতা'][(string) $iss['level']] ?? '') ?></span> <?= h((string) $iss['text']) ?></li>
            <?php endforeach; ?>
          </ul></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    <?php endif; ?>
  <?php endif; ?>
</div>

<?php admin_foot();
