<?php
declare(strict_types=1);
require __DIR__ . '/app/bootstrap.php';
require_once __DIR__ . '/app/appt_sync.php';

header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit;
}
// Only JSON from our own pages. A plain cross-site form cannot send this type.
if (!str_starts_with(strtolower((string) ($_SERVER['CONTENT_TYPE'] ?? '')), 'application/json')) {
    http_response_code(415);
    exit;
}
$raw = (string) file_get_contents('php://input', false, null, 0, 8193);
if (strlen($raw) > 8192) {
    http_response_code(413);
    exit;
}
$r = appt_sync_handle($raw, (int) round(microtime(true) * 1000));
http_response_code($r['code']);
header('Content-Type: application/json; charset=utf-8');
echo json_encode($r['body'], JSON_UNESCAPED_UNICODE);
