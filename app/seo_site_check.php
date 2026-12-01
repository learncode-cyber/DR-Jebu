<?php
declare(strict_types=1);

const SC_BATCH = 12; // pages per batch (keeps each request inside the time limit)

/*
 * Live site checker (phase P6): reads the public pages the way a search engine does.
 * Admin only. Read-only: nothing is changed and nothing is stored.
 */

/** URLs from a sitemap XML, same host only. */
function sc_sitemap_urls(string $xml, string $host): array {
    $out = [];
    if (preg_match_all('#<loc>\s*(.*?)\s*</loc>#s', $xml, $m) === false) { return []; }
    foreach ($m[1] as $loc) {
        $u = html_entity_decode(trim($loc), ENT_QUOTES | ENT_XML1, 'UTF-8');
        $p = parse_url($u);
        if (is_array($p) && strcasecmp((string) ($p['host'] ?? ''), $host) === 0) {
            $out[] = $u;
        }
    }
    return array_values(array_unique($out));
}

/** Reads the parts that matter for search from one HTML page. */
function sc_parse_page(string $html, string $pageUrl, string $host): array {
    $r = [
        'title' => '', 'desc' => '', 'h1' => 0, 'canonical' => '', 'noindex' => false,
        'img' => 0, 'img_no_alt' => 0, 'links' => [],
    ];
    if (trim($html) === '') { return $r; }
    $prev = libxml_use_internal_errors(true);
    $dom = new DOMDocument();
    $dom->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NOERROR | LIBXML_NOWARNING);
    libxml_clear_errors();
    libxml_use_internal_errors($prev);
    $xp = new DOMXPath($dom);
    $t = $xp->query('//title');
    if ($t !== false && $t->length > 0) { $r['title'] = trim((string) $t->item(0)->textContent); }
    foreach ($xp->query('//meta[@name]') ?: [] as $meta) {
        $name = strtolower((string) $meta->getAttribute('name'));
        if ($name === 'description') { $r['desc'] = trim((string) $meta->getAttribute('content')); }
        if ($name === 'robots' && preg_match('/noindex/i', (string) $meta->getAttribute('content')) === 1) { $r['noindex'] = true; }
    }
    $h1 = $xp->query('//h1');
    $r['h1'] = $h1 ? $h1->length : 0;
    foreach ($xp->query('//link[@rel]') ?: [] as $l) {
        if (strtolower((string) $l->getAttribute('rel')) === 'canonical') { $r['canonical'] = trim((string) $l->getAttribute('href')); break; }
    }
    foreach ($xp->query('//img') ?: [] as $img) {
        $r['img']++;
        if (trim((string) $img->getAttribute('alt')) === '' && !$img->hasAttribute('alt')) { $r['img_no_alt']++; }
    }
    $base = parse_url($pageUrl);
    foreach ($xp->query('//a[@href]') ?: [] as $a) {
        $abs = sc_absolute((string) $a->getAttribute('href'), $base, $host);
        if ($abs !== null) { $r['links'][$abs] = true; }
    }
    $r['links'] = array_keys($r['links']);
    return $r;
}

/** Turns a link into an absolute URL on this host, or null for other sites, mail, phone and anchors. */
function sc_absolute(string $href, array|false $base, string $host): ?string {
    $href = trim($href);
    $hash = strpos($href, '#');
    if ($hash !== false) { $href = substr($href, 0, $hash); }   // fragments do not change the page
    if ($href === '' || preg_match('#^(mailto:|tel:|javascript:|data:)#i', $href) === 1) { return null; }
    if (preg_match('#^https?://#i', $href) === 1) {
        $p = parse_url($href);
        if (!is_array($p) || strcasecmp((string) ($p['host'] ?? ''), $host) !== 0) { return null; }
        $path = (string) ($p['path'] ?? '/');
        $q = isset($p['query']) ? '?' . $p['query'] : '';
    } elseif (str_starts_with($href, '//')) {
        return null;
    } else {
        // Relative links resolve against the folder of the current page, as a browser does
        $basePath = is_array($base) ? (string) ($base['path'] ?? '/') : '/';
        $dir = substr($basePath, 0, (int) strrpos($basePath, '/') + 1);
        if ($dir === '') { $dir = '/'; }
        $full = str_starts_with($href, '/') ? $href : $dir . $href;
        $q = '';
        if (str_contains($full, '?')) { [$full, $query] = explode('?', $full, 2); $q = '?' . $query; }
        $path = $full;
    }
    $path = preg_replace('#/+#', '/', $path) ?? $path;
    if ($path === '') { $path = '/'; }
    return 'https://' . $host . $path . $q;
}

/** Issues for one checked page. Returns [['level' => 'crit'|'warn'|'tip', 'text' => ...], ...]. */
function sc_issues(array $parsed, int $status, float $seconds, string $url, bool $inSitemap): array {
    $i = [];
    $add = static function (string $level, string $text) use (&$i): void { $i[] = ['level' => $level, 'text' => $text]; };
    if ($status !== 200) { $add('crit', "পেজের স্ট্যাটাস $status (200 হওয়া উচিত)।"); return $i; }
    if ($inSitemap && $parsed['noindex']) { $add('crit', 'সাইটম্যাপে আছে কিন্তু noindex বসানো।'); }
    $tl = mb_strlen($parsed['title']);
    if ($tl === 0) { $add('crit', 'শিরোনাম (title) নেই।'); }
    elseif ($tl > 65) { $add('warn', "শিরোনাম $tl অক্ষর, সার্চে কেটে যেতে পারে (৬৫ পর্যন্ত)।"); }
    elseif ($tl < 20) { $add('tip', "শিরোনাম খুব ছোট ($tl অক্ষর)।"); }
    $dl = mb_strlen($parsed['desc']);
    if ($dl === 0) { $add('warn', 'মেটা বিবরণ (description) নেই।'); }
    elseif ($dl > 160) { $add('warn', "মেটা বিবরণ $dl অক্ষর, ১৬০ এর বেশি কেটে যাবে।"); }
    elseif ($dl < 70) { $add('tip', "মেটা বিবরণ ছোট ($dl অক্ষর), ৭০–১৬০ ভালো।"); }
    if ($parsed['h1'] !== 1) { $add('warn', "H1 শিরোনাম {$parsed['h1']}টি (একটি থাকা উচিত)।"); }
    if ($parsed['canonical'] === '') { $add('warn', 'canonical লিংক নেই।'); }
    elseif (rtrim($parsed['canonical'], '/') !== rtrim($url, '/') && !str_contains($parsed['canonical'], '?__l=')) {
        $add('tip', 'canonical লিংক এই পেজের URL-এর সাথে মেলে না: ' . $parsed['canonical']);
    }
    if ($parsed['img_no_alt'] > 0) { $add('warn', "{$parsed['img_no_alt']}টি ছবিতে alt লেখা নেই (মোট {$parsed['img']}টি)।"); }
    if ($seconds > 2.5) { $add('warn', 'পেজ লোড হতে ' . number_format($seconds, 1) . ' সেকেন্ড লেগেছে (২.৫ সেকেন্ডের কম ভালো)।'); }
    return $i;
}

/** One HTTP request with a timeout. Returns ['status' => int, 'body' => string, 'seconds' => float, 'error' => string]. */
function sc_fetch(string $url, bool $headOnly = false, int $timeout = 12): array {
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_TIMEOUT => $timeout,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_NOBODY => $headOnly,
        CURLOPT_USERAGENT => 'JebuSiteCheck/1.0 (admin tool)',
        CURLOPT_HTTPHEADER => ['Accept: text/html,application/xml;q=0.9,*/*;q=0.8'],
    ]);
    $t0 = microtime(true);
    $body = curl_exec($ch);
    $seconds = microtime(true) - $t0;
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    return ['status' => $status, 'body' => is_string($body) ? $body : '', 'seconds' => $seconds, 'error' => $err];
}


/**
 * One batch of the live site check: reads the sitemap, checks pages $offset..$offset+$size-1
 * and the internal links found on them. Read only. Returns ['total', 'results', 'error'].
 * Used by the admin page and by the weekly cron run.
 */
function sc_check_batch(string $siteUrl, string $host, int $offset, int $size): array {
    $out = ['total' => 0, 'results' => [], 'error' => ''];
    $sm = sc_fetch($siteUrl . '/sitemap.xml');
    $urls = $sm['status'] === 200 ? sc_sitemap_urls($sm['body'], $host) : [];
    if ($urls === []) {
        $out['error'] = 'সাইটম্যাপ পড়া যায়নি (স্ট্যাটাস ' . $sm['status'] . ')। সাইটম্যাপ খোলা আছে কিনা দেখুন।';
        return $out;
    }
    $out['total'] = count($urls);
    $batch = array_slice($urls, $offset, $size);
    $linkSeen = [];
    $pages = [];
    foreach ($batch as $url) {
        $f = sc_fetch($url);
        $parsed = sc_parse_page($f['body'], $url, $host);
        $pages[$url] = ['status' => $f['status'], 'seconds' => $f['seconds'], 'parsed' => $parsed, 'error' => $f['error']];
        foreach ($parsed['links'] as $l) { $linkSeen[$l] = true; }
    }
    // Internal links found on this batch: checked once each, limited so the page stays within the time limit
    $linkStatus = [];
    $n = 0;
    foreach (array_keys($linkSeen) as $l) {
        if ($n++ >= 80) { break; }
        $linkStatus[$l] = sc_fetch($l, true, 8)['status'];
    }
    foreach ($pages as $url => $p) {
        $issues = sc_issues($p['parsed'], $p['status'], $p['seconds'], $url, in_array($url, $urls, true));
        foreach ($p['parsed']['links'] as $l) {
            $st = $linkStatus[$l] ?? 0;
            if ($st >= 400) { $issues[] = ['level' => 'crit', 'text' => 'খারাপ ভেতরের লিংক (' . $st . '): ' . parse_url($l, PHP_URL_PATH)]; }
        }
        $worst = 'ok';
        foreach ($issues as $iss) {
            if ($iss['level'] === 'crit') { $worst = 'crit'; break; }
            if ($iss['level'] === 'warn') { $worst = 'warn'; }
            elseif ($iss['level'] === 'tip' && $worst === 'ok') { $worst = 'tip'; }
        }
        $out['results'][] = ['url' => $url, 'status' => $p['status'], 'seconds' => $p['seconds'], 'issues' => $issues, 'worst' => $worst];
    }
    return $out;
}

/*
 * Scheduled full check (run by cron, see app/cron/site_check.php). Results are kept in site_check_runs:
 * totals and the list of problem pages only. No page HTML is stored.
 */
function sc_runs_tables(): void {
    q_exec("CREATE TABLE IF NOT EXISTS site_check_runs (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        ran_at DATETIME NOT NULL,
        pages INT UNSIGNED NOT NULL DEFAULT 0,
        crit INT UNSIGNED NOT NULL DEFAULT 0,
        warn INT UNSIGNED NOT NULL DEFAULT 0,
        tip INT UNSIGNED NOT NULL DEFAULT 0,
        ok INT UNSIGNED NOT NULL DEFAULT 0,
        problems MEDIUMTEXT NOT NULL,
        KEY idx_ran (ran_at)
    ) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}

/** Checks every page in the sitemap, batch by batch. Returns the summary that is saved. */
function sc_full_run(string $siteUrl, string $host, int $batch = SC_BATCH): array {
    $counts = ['crit' => 0, 'warn' => 0, 'tip' => 0, 'ok' => 0];
    $problems = [];
    $pages = 0;
    $total = null;
    $offset = 0;
    do {
        $chk = sc_check_batch($siteUrl, $host, $offset, $batch);
        if ($chk['error'] !== '') { return ['ok' => false, 'error' => $chk['error'], 'pages' => $pages]; }
        $total = $chk['total'];
        foreach ($chk['results'] as $r) {
            $pages++;
            $counts[$r['worst']]++;
            if ($r['worst'] === 'crit' || $r['worst'] === 'warn') {
                $texts = [];
                foreach ($r['issues'] as $iss) {
                    if ($iss['level'] !== 'tip') { $texts[] = ['level' => $iss['level'], 'text' => $iss['text']]; }
                }
                $problems[] = ['url' => $r['url'], 'worst' => $r['worst'], 'issues' => array_slice($texts, 0, 12)];
            }
        }
        $offset += $batch;
    } while ($offset < $total && count($problems) < 500);
    return [
        'ok' => true, 'error' => '', 'pages' => $pages,
        'crit' => $counts['crit'], 'warn' => $counts['warn'], 'tip' => $counts['tip'], 'okc' => $counts['ok'],
        'problems' => $problems,
    ];
}

/** Saves a finished run and keeps only the latest 60 runs. */
function sc_run_save(array $sum): int {
    sc_runs_tables();
    q_exec('INSERT INTO site_check_runs (ran_at, pages, crit, warn, tip, ok, problems) VALUES (?,?,?,?,?,?,?)', [
        gmdate('Y-m-d H:i:s'), (int) $sum['pages'], (int) $sum['crit'], (int) $sum['warn'], (int) $sum['tip'], (int) $sum['okc'],
        json_encode($sum['problems'], JSON_UNESCAPED_UNICODE),
    ]);
    $id = (int) q_val('SELECT LAST_INSERT_ID()');
    q_exec('DELETE FROM site_check_runs WHERE id NOT IN (SELECT id FROM (SELECT id FROM site_check_runs ORDER BY id DESC LIMIT 60) AS keep)');
    return $id;
}

function sc_runs_list(int $limit = 20): array {
    sc_runs_tables();
    return q_all('SELECT id, ran_at, pages, crit, warn, tip, ok FROM site_check_runs ORDER BY id DESC LIMIT ' . max(1, min(60, $limit)));
}

function sc_run_get(int $id): ?array {
    sc_runs_tables();
    $row = q_one('SELECT * FROM site_check_runs WHERE id = ?', [$id]);
    if (!$row) { return null; }
    $row['problems'] = json_decode((string) $row['problems'], true) ?: [];
    return $row;
}
