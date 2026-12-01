<?php
declare(strict_types=1);
/*
 * Weekly live site check. Run from the hosting cron (command line only):
 *   /usr/local/bin/php /home/USER/public_html/app/cron/site_check.php
 * Reads the sitemap pages, saves one summary row. Read only: no page is changed.
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }

require __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../seo_site_check.php';
require_once __DIR__ . '/../alerts.php';
require_once __DIR__ . '/../leads.php';

set_time_limit(0);
$lockFile = __DIR__ . '/../storage/site_check.lock';
@mkdir(dirname($lockFile), 0775, true);
$lock = fopen($lockFile, 'c');
if ($lock === false || !flock($lock, LOCK_EX | LOCK_NB)) {
    fwrite(STDERR, "সাইট চেক আগে থেকেই চলছে। এই বার বাদ।\n");
    exit(0);
}

$host = (string) parse_url(SITE_URL, PHP_URL_HOST);
$sum = sc_full_run(rtrim(SITE_URL, '/'), $host);
if (!$sum['ok']) {
    // Telegram and the admin system monitor (dedupe 60 min)
    system_alert('error', 'site-check', 'সাপ্তাহিক সাইট চেক চালানো যায়নি: ' . $sum['error']);
    fwrite(STDERR, 'সাইট চেক ব্যর্থ: ' . $sum['error'] . "\n");
    flock($lock, LOCK_UN);
    exit(1);
}
$id = sc_run_save($sum);
echo 'সাইট চেক সম্পন্ন। রান #' . $id . ', পেজ: ' . $sum['pages'] . ', জরুরি: ' . $sum['crit'] . ', সতর্কতা: ' . $sum['warn'] . "\n";

// Alerts only when something critical is found: Telegram + admin system monitor, and email.
if ((int) $sum['crit'] > 0) {
    $adminUrl = abs_url('/' . trim(ADMIN_PATH, '/') . '/tools-site-check?run_id=' . $id);
    $summary = 'সাপ্তাহিক সাইট চেক: ' . $sum['crit'] . 'টি পেজে জরুরি সমস্যা, ' . $sum['warn'] . 'টিতে সতর্কতা (মোট ' . $sum['pages'] . 'টি পেজ)।';
    system_alert('critical', 'site-check', $summary);
    if (MAIL_FROM !== '' && notify_target_email() !== '') {
        $lines = [$summary, '', 'জরুরি পেজের তালিকা:'];
        $n = 0;
        foreach ($sum['problems'] as $p) {
            if ($p['worst'] !== 'crit') { continue; }
            if (++$n > 30) { break; }
            $lines[] = '- ' . $p['url'];
        }
        $lines[] = '';
        $lines[] = 'বিস্তারিত ও CSV: ' . $adminUrl;
        $mail = notification_send([
            'channel' => 'email', 'recipient' => notify_target_email(),
            'subject' => 'সাইট চেক: জরুরি সমস্যা পাওয়া গেছে', 'payload' => implode("\n", $lines),
        ]);
        if (!$mail[0]) { error_log('[jebu] site check email failed: ' . $mail[1]); }
    }
}
flock($lock, LOCK_UN);
exit(0);
