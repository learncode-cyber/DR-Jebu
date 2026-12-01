<?php
declare(strict_types=1);
// Serves the QR studio output for the admin preview and downloads. Admin only, nothing is stored.
require __DIR__ . '/_admin.php';
require_once __DIR__ . '/../app/qr_studio.php';
require_perm('content');

$design = qrs_design_from_request($_GET);
if (!$design['ok']) {
    http_response_code(422);
    header('Content-Type: text/plain; charset=utf-8');
    echo implode("\n", $design['errors'] ?: ['ইনপুট সঠিক নয়।']);
    exit;
}
[$bytes, $mime, $ext] = qrs_render_file($design['design'], $design['data']);
header('Content-Type: ' . $mime);
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
if (!empty($_GET['dl'])) {
    $name = 'qr-' . $design['type'] . '-' . $design['design']['px'] . 'px.' . $ext;
    header('Content-Disposition: attachment; filename="' . $name . '"');
}
echo $bytes;
