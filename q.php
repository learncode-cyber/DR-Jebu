<?php
declare(strict_types=1);
require __DIR__ . '/app/bootstrap.php';
require_once __DIR__ . '/app/qr_dynamic.php';

// Every scan must reach the server, so nothing may cache this redirect.
header('Cache-Control: no-store, no-cache, must-revalidate');
header('X-Robots-Tag: noindex, nofollow');

$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
if ($method !== 'GET' && $method !== 'HEAD') {
    http_response_code(405);
    header('Allow: GET, HEAD');
    exit;
}

$token = (string) ($_GET['t'] ?? '');
// Only real scans are counted; HEAD requests (link checkers) are not.
$target = qrd_hit($token, $method === 'GET');
if ($target === null) {
    http_response_code(404);
    header('Content-Type: text/html; charset=UTF-8');
    echo '<!doctype html><html lang="bn"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>লিংক পাওয়া যায়নি</title><body style="font-family:sans-serif;padding:24px"><h1>এই QR লিংকটি আর সক্রিয় নেই।</h1><p><a href="/">ওয়েবসাইটে যান</a></p></body></html>';
    exit;
}
redirect($target, 302);
