<?php
declare(strict_types=1);

require_once __DIR__ . '/qr_studio.php';

/*
 * Dynamic QR codes (phase P3).
 * The printed QR points to a short link on this site (/q/TOKEN). The site counts each scan and then
 * redirects to the current target. The owner can change the target later without reprinting the QR.
 * Privacy: no IP address, no user agent, no cookie. Only a total count and the time of the last scan.
 */

const QRD_TOKEN_LEN = 12;
const QRD_B62 = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz';

function qrd_tables(): void {
    q_exec("CREATE TABLE IF NOT EXISTS qr_dynamic (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        token CHAR(12) NOT NULL,
        title VARCHAR(120) NOT NULL,
        target VARCHAR(2000) NOT NULL,
        active TINYINT(1) NOT NULL DEFAULT 1,
        scans INT UNSIGNED NOT NULL DEFAULT 0,
        last_scan DATETIME NULL,
        created_at DATETIME NOT NULL,
        updated_at DATETIME NOT NULL,
        UNIQUE KEY uq_token (token)
    ) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    // Daily totals only (no time, IP or device), so the owner can see the trend of scans.
    q_exec("CREATE TABLE IF NOT EXISTS qr_dynamic_daily (
        qr_id INT UNSIGNED NOT NULL,
        day DATE NOT NULL,
        scans INT UNSIGNED NOT NULL DEFAULT 0,
        PRIMARY KEY (qr_id, day)
    ) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}

/** Random 12-character token, letters and digits only (about 71 bits). */
function qrd_token(): string {
    $out = '';
    while (strlen($out) < QRD_TOKEN_LEN) {
        foreach (str_split(random_bytes(QRD_TOKEN_LEN)) as $b) {
            if (ord($b) < 248) { $out .= QRD_B62[ord($b) % 62]; } // 248 = 62 * 4, avoids modulo bias
            if (strlen($out) >= QRD_TOKEN_LEN) { break; }
        }
    }
    return $out;
}

function qrd_short_url(string $token): string { return qrs_site() . '/q/' . $token; }

function qrd_clean_title(string $t): string {
    return mb_substr(trim(preg_replace('/\s+/u', ' ', $t) ?? ''), 0, 120);
}

function qrd_create(string $title, string $rawUrl, string &$err): ?int {
    qrd_tables();
    $title = qrd_clean_title($title);
    if ($title === '') { $err = 'নাম লিখুন।'; return null; }
    $url = qrs_normalize_url($rawUrl);
    if ($url === null) { $err = 'সঠিক https লিংক দিন (যেমন https://... বা www.domain.com)।'; return null; }
    $now = gmdate('Y-m-d H:i:s');
    for ($try = 0; $try < 5; $try++) {
        $token = qrd_token();
        try {
            return q_insert("INSERT INTO qr_dynamic (token, title, target, active, scans, created_at, updated_at) VALUES (?,?,?,1,0,?,?)",
                [$token, $title, $url, $now, $now]);
        } catch (PDOException $e) {
            if ($e->getCode() !== '23000') { throw $e; } // only retry on a duplicate token
        }
    }
    $err = 'কোড তৈরি করা যায়নি, আবার চেষ্টা করুন।';
    return null;
}

function qrd_list(int $limit = 200): array {
    qrd_tables();
    return q_all("SELECT * FROM qr_dynamic ORDER BY id DESC LIMIT " . max(1, min(500, $limit)));
}

function qrd_get(int $id): ?array {
    qrd_tables();
    return q_one("SELECT * FROM qr_dynamic WHERE id = ?", [$id]);
}

/** Changes the title and/or target. The token (and so the printed QR) never changes. */
function qrd_update(int $id, string $title, string $rawUrl, string &$err): bool {
    if (qrd_get($id) === null) { $err = 'কোডটি পাওয়া যায়নি।'; return false; }
    $title = qrd_clean_title($title);
    if ($title === '') { $err = 'নাম লিখুন।'; return false; }
    $url = qrs_normalize_url($rawUrl);
    if ($url === null) { $err = 'সঠিক https লিংক দিন।'; return false; }
    q_exec("UPDATE qr_dynamic SET title = ?, target = ?, updated_at = ? WHERE id = ?",
        [$title, $url, gmdate('Y-m-d H:i:s'), $id]);
    return true;
}

/** Scan totals per day for the last $days days (today included), oldest first. Missing days are 0. */
function qrd_daily(int $id, int $days = 14): array {
    qrd_tables();
    $days = max(1, min(120, $days));
    $from = gmdate('Y-m-d', time() - ($days - 1) * 86400);
    $rows = q_all("SELECT day, scans FROM qr_dynamic_daily WHERE qr_id = ? AND day >= ?", [$id, $from]);
    $map = [];
    foreach ($rows as $r) { $map[(string) $r['day']] = (int) $r['scans']; }
    $out = [];
    for ($i = $days - 1; $i >= 0; $i--) {
        $d = gmdate('Y-m-d', time() - $i * 86400);
        $out[$d] = $map[$d] ?? 0;
    }
    return $out;
}

function qrd_set_active(int $id, bool $on): void {
    q_exec("UPDATE qr_dynamic SET active = ?, updated_at = ? WHERE id = ?", [$on ? 1 : 0, gmdate('Y-m-d H:i:s'), $id]);
}

function qrd_delete(int $id): void {
    q_exec("DELETE FROM qr_dynamic_daily WHERE qr_id = ?", [$id]);
    q_exec("DELETE FROM qr_dynamic WHERE id = ?", [$id]);
}

/**
 * Looks up an active token. When $count is true, adds one to the scan total and sets the last-scan time.
 * Returns the target URL, or null when the token is unknown, malformed or switched off.
 */
function qrd_hit(string $token, bool $count = true): ?string {
    qrd_tables();
    if (preg_match('/^[A-Za-z0-9]{' . QRD_TOKEN_LEN . '}$/', $token) !== 1) { return null; }
    if ($count) {
        q_exec("UPDATE qr_dynamic SET scans = scans + 1, last_scan = ? WHERE token = ? AND active = 1",
            [gmdate('Y-m-d H:i:s'), $token]);
        // Adds to today's total; an inactive or unknown token adds nothing (the SELECT returns no row).
        q_exec("INSERT INTO qr_dynamic_daily (qr_id, day, scans) SELECT id, ?, 1 FROM qr_dynamic WHERE token = ? AND active = 1
                ON DUPLICATE KEY UPDATE qr_dynamic_daily.scans = qr_dynamic_daily.scans + 1", [gmdate('Y-m-d'), $token]);
    }
    $row = q_one("SELECT target FROM qr_dynamic WHERE token = ? AND active = 1", [$token]);
    return $row === null ? null : (string) $row['target'];
}
