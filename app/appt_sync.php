<?php
declare(strict_types=1);

/*
 * Offline appointment sync (v142).
 * The phone keeps a booking request while there is no internet, then sends it here.
 * The same checks as the normal form apply (lead_create). A client id makes a resent request
 * create one lead only, even when the first attempt reached the server but the reply was lost.
 */

const APPT_SYNC_KEEP_MS = 3 * 24 * 60 * 60 * 1000;   // requests older than 3 days are not accepted
const APPT_SYNC_FUTURE_MS = 5 * 60 * 1000;          // small clock difference allowed

function appt_sync_tables(): void {
    q_exec("CREATE TABLE IF NOT EXISTS appt_sync (
        client_id CHAR(36) NOT NULL PRIMARY KEY,
        lead_id INT UNSIGNED NOT NULL,
        created_at DATETIME NOT NULL,
        KEY idx_lead (lead_id)
    ) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}

/**
 * Handles one offline booking. $nowMs is the server time in milliseconds (passed in so tests can fix it).
 * Returns ['code' => HTTP status, 'body' => array].
 */
function appt_sync_handle(string $raw, int $nowMs): array {
    appt_sync_tables();
    $in = json_decode($raw, true);
    if (!is_array($in)) {
        return ['code' => 400, 'body' => ['ok' => false, 'error' => 'bad_request']];
    }
    $cid = strtolower(trim((string) ($in['client_id'] ?? '')));
    if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $cid) !== 1) {
        return ['code' => 400, 'body' => ['ok' => false, 'error' => 'bad_request']];
    }
    $created = is_numeric($in['created_at'] ?? null) ? (int) $in['created_at'] : 0;
    if ($created <= 0 || $created > $nowMs + APPT_SYNC_FUTURE_MS || $nowMs - $created > APPT_SYNC_KEEP_MS) {
        return ['code' => 410, 'body' => ['ok' => false, 'error' => 'expired']];
    }
    // Honeypot: a bot filled the hidden field. Pretend success, store nothing.
    if (trim((string) ($in['website'] ?? '')) !== '') {
        return ['code' => 200, 'body' => ['ok' => true, 'id' => 0]];
    }
    $prev = q_one('SELECT lead_id FROM appt_sync WHERE client_id = ?', [$cid]);
    if ($prev) {
        return ['code' => 200, 'body' => ['ok' => true, 'id' => (int) $prev['lead_id'], 'duplicate' => true]];
    }

    $payload = [];
    foreach (['name', 'phone', 'email', 'age', 'preferred_date', 'preferred_day', 'service_interest',
              'source_page', 'utm_source', 'utm_medium', 'utm_campaign'] as $f) {
        $payload[$f] = is_scalar($in[$f] ?? null) ? mb_substr(trim((string) $in[$f]), 0, 300) : '';
    }
    try {
        $res = lead_create($payload, 'appointment');
    } catch (Throwable $e) {
        error_log('[jebu] appt_sync: ' . $e->getMessage());
        return ['code' => 503, 'body' => ['ok' => false, 'error' => 'temporary']];
    }
    if (empty($res['ok']) && ($res['code'] ?? '') === 'flood') {
        // Too many requests from this network right now: keep it on the device and try again later
        return ['code' => 429, 'body' => ['ok' => false, 'error' => 'busy']];
    }
    if (empty($res['ok'])) {
        return ['code' => 422, 'body' => ['ok' => false, 'error' => 'invalid', 'message' => (string) ($res['error'] ?? '')]];
    }
    $id = (int) $res['id'];
    q_exec('INSERT IGNORE INTO appt_sync (client_id, lead_id, created_at) VALUES (?,?,?)', [$cid, $id, gmdate('Y-m-d H:i:s')]);
    if (empty($res['duplicate'])) {
        $when = (new DateTimeImmutable('@' . intdiv($created, 1000)))->setTimezone(new DateTimeZone('Asia/Dhaka'))->format('d/m/Y H:i');
        lead_event($id, 'offline_sync', 'অফলাইনে জমা অনুরোধ (ফোনে জমার সময়: ' . $when . ')');
        notifications_dispatch_after_response();
    }
    return ['code' => 200, 'body' => ['ok' => true, 'id' => $id, 'duplicate' => !empty($res['duplicate'])]];
}
