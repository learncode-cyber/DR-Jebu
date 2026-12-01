<?php
declare(strict_types=1);
require __DIR__ . '/_admin.php';
require_once __DIR__ . '/../app/card_studio.php';
require_perm('content');

$req = cs_request($_GET);
if (!$req['ok']) {
    http_response_code(422);
    header('Content-Type: text/plain; charset=UTF-8');
    echo implode("\n", $req['errors']);
    exit;
}
$spec = $req['spec'];
$fmt = (string) ($_GET['fmt'] ?? 'png');
if (!in_array($fmt, ['png', 'pdf', 'svg'], true)) { $fmt = 'png'; }
$size = cs_sizes()[$spec['size']];
$svg = cs_svg($spec)['svg'];

if ($fmt === 'svg') {
    $bytes = $svg; $mime = 'image/svg+xml';
} else {
    $bytes = cs_render($svg, $fmt, (int) $size['zoom']);
    if ($bytes === null) {
        http_response_code(503);
        header('Content-Type: text/plain; charset=UTF-8');
        echo 'এই সার্ভারে PNG/PDF তৈরির সুবিধা নেই। SVG নামিয়ে নিন।';
        exit;
    }
    $mime = $fmt === 'pdf' ? 'application/pdf' : 'image/png';
}

header('Content-Type: ' . $mime);
header('Cache-Control: private, no-store');
header('X-Robots-Tag: noindex');
if (($_GET['dl'] ?? '') === '1') {
    header('Content-Disposition: attachment; filename="card-' . $spec['size'] . '.' . $fmt . '"');
}
echo $bytes;
