<?php
declare(strict_types=1);

/*
 * QR Studio core (admin tool). Pure functions except the logo store and the renderers' GD calls.
 * Encoding: chillerlan/php-qrcode (vendored in app/lib/qr). Drawing: our own GD and SVG renderer,
 * so the same geometry produces PNG, JPG, SVG and PDF. Every design is checked for contrast first.
 */

require_once __DIR__ . '/lib/qr/autoload.php';

use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use chillerlan\QRCode\Common\EccLevel;
use chillerlan\QRCode\Output\QRMarkup;

const QRS_QUIET = 4;               // quiet zone in modules (QR specification minimum)
const QRS_MAX_DATA = 2000;         // longest payload we encode
const QRS_PX_MIN = 300;
const QRS_PX_MAX = 2400;
const QRS_LOGO_MAX_BYTES = 2097152; // 2 MB upload limit for a logo
const QRS_MOD_STYLES = ['square', 'rounded', 'dot'];
const QRS_EYE_STYLES = ['square', 'rounded', 'circle'];
const QRS_GRADIENTS = ['none', 'diag', 'vert'];
const QRS_ECC = ['auto', 'L', 'M', 'Q', 'H'];
const QRS_FORMATS = ['png', 'jpg', 'svg', 'pdf'];
const QRS_LINK_TYPES = ['url', 'internal', 'whatsapp', 'phone', 'text'];

/** Clinic's own site for internal links. */
function qrs_site(): string { return 'https://drjebunnesa.online'; }

/**
 * Turns anything the owner types into a safe https link.
 * Accepts https://..., www.domain.com and bare domain.com (both become https://). Plain http is refused.
 */
function qrs_normalize_url(string $raw): ?string {
    $u = trim($raw);
    if ($u === '' || mb_strlen($u) > QRS_MAX_DATA || preg_match('/[\x00-\x20\x7f]/', $u) === 1) { return null; }
    if (preg_match('#^[a-z][a-z0-9+.\-]*://#i', $u) === 1) {
        if (stripos($u, 'https://') !== 0) { return null; }
    } elseif (preg_match('/^(www\.)?[a-z0-9-]+(\.[a-z0-9-]+)+(\/\S*)?$/i', $u) === 1) {
        $u = 'https://' . $u;
    } else {
        return null;
    }
    $parts = parse_url($u);
    if (!is_array($parts) || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])) { return null; }
    if (filter_var($u, FILTER_VALIDATE_URL) === false) { return null; }
    return $u;
}

/** Digits only. A Bangladeshi mobile written as 01XXXXXXXXX becomes 8801XXXXXXXXX (international form). */
function qrs_intl_digits(string $raw): string {
    $d = preg_replace('/\D/', '', $raw) ?? '';
    if (strlen($d) === 11 && str_starts_with($d, '01')) { return '880' . substr($d, 1); }
    return $d;
}

/** Builds the text that the QR will hold, from the link type and its fields. */
function qrs_build_payload(string $type, array $in): array {
    $fail = static fn(string $msg): array => ['ok' => false, 'data' => '', 'error' => $msg];
    switch ($type) {
        case 'url':
            $u = qrs_normalize_url((string) ($in['url'] ?? ''));
            return $u === null ? $fail('লিংক সঠিক নয়। https:// দিয়ে শুরু করুন, অথবা www.domain.com লিখুন। http:// গ্রহণযোগ্য নয়।') : ['ok' => true, 'data' => $u, 'error' => ''];
        case 'internal':
            $path = trim((string) ($in['path'] ?? ''));
            if ($path === '' || $path[0] !== '/' || preg_match('#^/[A-Za-z0-9/_\-.]*$#', $path) !== 1 || str_contains($path, '..') || str_contains($path, '//')) {
                return $fail('ভেতরের পেজের পথ "/" দিয়ে শুরু হতে হবে এবং শুধু ইংরেজি অক্ষর, সংখ্যা, / - _ থাকবে।');
            }
            return ['ok' => true, 'data' => qrs_site() . rtrim($path, '/'), 'error' => ''];
        case 'whatsapp':
            $digits = qrs_intl_digits((string) ($in['phone'] ?? ''));
            if (strlen($digits) < 10 || strlen($digits) > 15) { return $fail('WhatsApp নম্বর ১০–১৫ অঙ্কের হতে হবে (দেশের কোডসহ)।'); }
            $msg = trim((string) ($in['msg'] ?? ''));
            if (mb_strlen($msg) > 300) { return $fail('WhatsApp বার্তা ৩০০ অক্ষরের বেশি হবে না।'); }
            $link = 'https://wa.me/' . $digits . ($msg !== '' ? '?text=' . rawurlencode($msg) : '');
            return ['ok' => true, 'data' => $link, 'error' => ''];
        case 'phone':
            $digits = qrs_intl_digits((string) ($in['phone'] ?? ''));
            if (strlen($digits) < 10 || strlen($digits) > 15) { return $fail('ফোন নম্বর ১০–১৫ অঙ্কের হতে হবে (দেশের কোডসহ)।'); }
            return ['ok' => true, 'data' => 'tel:+' . $digits, 'error' => ''];
        case 'text':
            $t = trim((string) ($in['text'] ?? ''));
            if ($t === '' || mb_strlen($t) > 500) { return $fail('লেখা খালি রাখা যাবে না এবং ৫০০ অক্ষরের বেশি হবে না।'); }
            return ['ok' => true, 'data' => $t, 'error' => ''];
    }
    return $fail('লিংকের ধরন সঠিক নয়।');
}

/** Hex colour check: returns "#rrggbb" or null. */
function qrs_hex(string $c): ?string {
    $c = trim($c);
    if (preg_match('/^#?([0-9a-f]{6})$/i', $c, $m) !== 1) { return null; }
    return '#' . strtolower($m[1]);
}

/** WCAG relative luminance contrast ratio between two "#rrggbb" colours. */
function qrs_contrast(string $a, string $b): float {
    $lum = static function (string $hex): float {
        $rgb = array_map(static fn(int $i): float => hexdec(substr($hex, $i, 2)) / 255, [1, 3, 5]);
        $lin = array_map(static fn(float $v): float => $v <= 0.03928 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4, $rgb);
        return 0.2126 * $lin[0] + 0.7152 * $lin[1] + 0.0722 * $lin[2];
    };
    $l1 = $lum($a);
    $l2 = $lum($b);
    return (max($l1, $l2) + 0.05) / (min($l1, $l2) + 0.05);
}

/**
 * Reads the whole studio form (GET parameters) and returns a clean design, or the errors to show.
 * Used by both the page and the image endpoint, so a preview and a download always match.
 */
function qrs_design_from_request(array $src): array {
    $errors = [];
    $type = (string) ($src['type'] ?? 'url');
    if (!in_array($type, QRS_LINK_TYPES, true)) { $type = 'url'; $errors[] = 'লিংকের ধরন সঠিক নয়।'; }
    $payload = qrs_build_payload($type, $src);
    if (!$payload['ok']) { $errors[] = $payload['error']; }

    $fg = qrs_hex((string) ($src['fg'] ?? '#1f1f2e')) ?? '#1f1f2e';
    $bg = qrs_hex((string) ($src['bg'] ?? '#ffffff')) ?? '#ffffff';
    $eye = trim((string) ($src['eye'] ?? '')) === '' ? $fg : (qrs_hex((string) $src['eye']) ?? $fg);
    $fg2 = trim((string) ($src['fg2'] ?? '')) === '' ? '' : (qrs_hex((string) $src['fg2']) ?? '');
    if ($fg2 === '' && trim((string) ($src['fg2'] ?? '')) !== '') { $errors[] = 'দ্বিতীয় রঙ সঠিক নয়।'; }
    if (qrs_contrast($fg, $bg) < 4.0) { $errors[] = 'মডিউলের রঙ ও পটভূমির কনট্রাস্ট কম। স্ক্যান না-ও হতে পারে; গাঢ় রং বা সাদা পটভূমি নিন।'; }
    if (qrs_contrast($eye, $bg) < 4.0) { $errors[] = 'কোণার (eye) রঙের কনট্রাস্ট কম।'; }

    $gradIn = (string) ($src['grad'] ?? 'none');
    $grad = in_array($gradIn, QRS_GRADIENTS, true) ? $gradIn : 'none';
    if ($fg2 === '') { $grad = 'none'; }
    $modIn = (string) ($src['mod'] ?? 'square');
    $mod = in_array($modIn, QRS_MOD_STYLES, true) ? $modIn : 'square';
    $eyeIn = (string) ($src['eye_style'] ?? 'square');
    $eyeStyle = in_array($eyeIn, QRS_EYE_STYLES, true) ? $eyeIn : 'square';
    $eccIn = (string) ($src['ecc'] ?? 'auto');
    $ecc = in_array($eccIn, QRS_ECC, true) ? $eccIn : 'auto';

    $logo = preg_match('/^[a-f0-9]{32}$/', (string) ($src['logo'] ?? '')) === 1 ? (string) $src['logo'] : '';
    if ($logo !== '' && !is_file(qrs_logo_path($logo))) { $logo = ''; $errors[] = 'লোগো পাওয়া যায়নি। আবার আপলোড করুন।'; }
    $pct = (float) ($src['logo_pct'] ?? 0.18);
    $pct = max(0.12, min(0.22, $pct));

    // Picture QR: module colours are taken from this photo. Dark modules stay dark, light modules stay light.
    $art = preg_match('/^[a-f0-9]{32}$/', (string) ($src['art'] ?? '')) === 1 ? (string) $src['art'] : '';
    if ($art !== '' && !is_file(qrs_logo_path($art))) { $art = ''; $errors[] = 'ছবি পাওয়া যায়নি। আবার আপলোড করুন।'; }
    $artMix = max(0.0, min(1.0, (float) ($src['art_mix'] ?? 0.85)));
    if ($art !== '') { $grad = 'none'; }

    $px = (int) ($src['px'] ?? 1200);
    $px = max(QRS_PX_MIN, min(QRS_PX_MAX, $px));
    $fmtIn = (string) ($src['fmt'] ?? 'png');
    $fmt = in_array($fmtIn, QRS_FORMATS, true) ? $fmtIn : 'png';

    return [
        'ok' => $errors === [] && $payload['ok'],
        'errors' => $errors,
        'type' => $type,
        'data' => $payload['data'],
        'design' => [
            'fg' => $fg, 'bg' => $bg, 'eye' => $eye, 'fg2' => $fg2, 'grad' => $grad,
            'mod' => $mod, 'eye_style' => $eyeStyle, 'ecc' => $ecc,
            'logo' => $logo, 'logo_pct' => $pct, 'px' => $px, 'fmt' => $fmt,
            'art' => $art, 'art_mix' => $artMix,
        ],
    ];
}

/** Encodes the payload and returns the boolean module grid (without quiet zone) and its size. */
function qrs_matrix(string $data, string $ecc, bool $hasLogo, float $logoPct = 0.18): array {
    $level = match ($ecc) { 'L' => EccLevel::L, 'M' => EccLevel::M, 'Q' => EccLevel::Q, default => EccLevel::H };
    if ($ecc === 'auto') { $level = $hasLogo ? EccLevel::H : EccLevel::M; }
    if ($hasLogo) { $level = EccLevel::H; }   // a logo covers modules, so the highest recovery level is required

    $opts = new QROptions([
        'eccLevel' => $level,
        'addQuietzone' => false,
        'outputInterface' => QRMarkup::class,
    ]);
    $plain = new QRCode($opts);
    $plain->addByteSegment($data);
    $n = $plain->getQRMatrix()->getSize();

    $k = 0;
    if ($hasLogo) {
        $k = 2 * (int) floor($n * $logoPct / 2) + 1;   // odd width keeps the logo centred on a module
        $opts->addLogoSpace = true;
        $opts->logoSpaceWidth = $k;
        $opts->logoSpaceHeight = $k;
        $q = new QRCode($opts);
        $q->addByteSegment($data);
        $m = $q->getQRMatrix();
    } else {
        $m = $plain->getQRMatrix();
    }
    return ['size' => $m->getSize(), 'dark' => $m->getBooleanMatrix(), 'logo_modules' => $k];
}

/**
 * Converts the matrix into drawing primitives in module units (0..n, quiet zone not yet added).
 * Both renderers use this, so PNG, JPG, SVG and PDF look the same.
 */
function qrs_scene(array $matrix, array $d): array {
    $n = $matrix['size'];
    $dark = $matrix['dark'];
    $k = $matrix['logo_modules'];
    $lo = $k > 0 ? (int) (($n - $k) / 2) : -1;
    $hi = $k > 0 ? $lo + $k - 1 : -1;
    $eyes = [[0, 0], [$n - 7, 0], [0, $n - 7]];

    $inEye = static function (int $x, int $y) use ($eyes): bool {
        foreach ($eyes as [$ex, $ey]) { if ($x >= $ex && $x < $ex + 7 && $y >= $ey && $y < $ey + 7) { return true; } }
        return false;
    };
    $inLogo = static fn(int $x, int $y): bool => $lo >= 0 && $x >= $lo && $x <= $hi && $y >= $lo && $y <= $hi;

    $fg = $d['fg'];
    $fg2 = $d['fg2'];
    $colour = static function (int $x, int $y) use ($d, $n, $fg, $fg2): string {
        if ($d['grad'] === 'none' || $fg2 === '') { return $fg; }
        $t = $d['grad'] === 'diag' ? ($x + $y) / max(1, 2 * ($n - 1)) : $y / max(1, $n - 1);
        return qrs_mix($fg, $fg2, $t);
    };

    $out = [];
    foreach ($eyes as [$ex, $ey]) {
        $out[] = ['k' => 'eye', 'x' => $ex, 'y' => $ey, 'style' => $d['eye_style'], 'c' => $d['eye']];
    }
    $samples = $d['art_samples'] ?? null;
    for ($y = 0; $y < $n; $y++) {
        for ($x = 0; $x < $n; $x++) {
            if ($inEye($x, $y) || $inLogo($x, $y)) { continue; }
            if ($samples !== null) {
                $isDark = (bool) $dark[$y][$x];
                $c = qrs_art_colour($samples[$y][$x] ?? '#ffffff', $isDark, $fg, (float) $d['art_mix']);
                if (!$isDark) {
                    $out[] = ['k' => 'sq', 'x' => $x, 'y' => $y, 'c' => $c];   // pale tile, keeps the picture visible
                    continue;
                }
            } else {
                if (!$dark[$y][$x]) { continue; }
                $c = $colour($x, $y);
            }
            if ($d['mod'] === 'dot') {
                $out[] = ['k' => 'dot', 'cx' => $x + 0.5, 'cy' => $y + 0.5, 'r' => 0.45, 'c' => $c];
            } elseif ($d['mod'] === 'rounded') {
                $out[] = ['k' => 'rr', 'x' => $x + 0.04, 'y' => $y + 0.04, 's' => 0.92, 'r' => 0.3, 'c' => $c];
            } else {
                $out[] = ['k' => 'sq', 'x' => $x, 'y' => $y, 'c' => $c];
            }
        }
    }
    if ($k > 0) {
        $out[] = ['k' => 'logo', 'x' => $lo, 'y' => $lo, 's' => $k];
    }
    return $out;
}

/** Linear mix of two "#rrggbb" colours. */
function qrs_mix(string $a, string $b, float $t): string {
    $t = max(0.0, min(1.0, $t));
    $out = '#';
    for ($i = 1; $i <= 5; $i += 2) {
        $va = hexdec(substr($a, $i, 2));
        $vb = hexdec(substr($b, $i, 2));
        $out .= str_pad(dechex((int) round($va + ($vb - $va) * $t)), 2, '0', STR_PAD_LEFT);
    }
    return $out;
}

/** Full scene for one design: matrix + quiet zone size. Returns [scene, total_modules]. */
function qrs_build(array $design, string $data): array {
    $hasLogo = $design['logo'] !== '';
    $matrix = qrs_matrix($data, $design['ecc'], $hasLogo, $design['logo_pct']);
    if (($design['art'] ?? '') !== '') {
        $design['art_samples'] = qrs_art_samples($design['art'], $matrix['size']);
    }
    return [qrs_scene($matrix, $design), $matrix['size'] + 2 * QRS_QUIET, $matrix];
}

/** Relative luminance (WCAG) of "#rrggbb". */
function qrs_lum(string $hex): float {
    $lin = [];
    foreach ([1, 3, 5] as $i) {
        $v = hexdec(substr($hex, $i, 2)) / 255;
        $lin[] = $v <= 0.03928 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4;
    }
    return 0.2126 * $lin[0] + 0.7152 * $lin[1] + 0.0722 * $lin[2];
}

/**
 * Average colour of the picture under every module (n x n grid of "#rrggbb").
 * The picture is centre-cropped to a square first. Transparent pixels count as white.
 */
function qrs_art_samples(string $token, int $n): array {
    $src = @imagecreatefrompng(qrs_logo_path($token));
    if (!$src) { return []; }
    $w = imagesx($src);
    $h = imagesy($src);
    $side = min($w, $h);
    $dst = imagecreatetruecolor($n, $n);
    imagecopyresampled($dst, $src, 0, 0, (int) (($w - $side) / 2), (int) (($h - $side) / 2), $n, $n, $side, $side);
    $grid = [];
    for ($y = 0; $y < $n; $y++) {
        for ($x = 0; $x < $n; $x++) {
            $c = imagecolorat($dst, $x, $y);
            $alpha = ($c >> 24) & 127;
            $grid[$y][$x] = $alpha > 100
                ? '#ffffff'
                : sprintf('#%02x%02x%02x', ($c >> 16) & 255, ($c >> 8) & 255, $c & 255);
        }
    }
    imagedestroy($src);
    imagedestroy($dst);
    return $grid;
}

/**
 * Colour of one picture module. Dark modules are pushed to luminance <= 0.12 and light modules to >= 0.86,
 * so the QR still reads as black-and-white to a phone camera, while keeping the picture's hue.
 */
function qrs_art_colour(string $sample, bool $dark, string $fg, float $mix): string {
    $base = $dark ? $fg : '#ffffff';
    $c = qrs_mix($base, $sample, $mix);
    $target = $dark ? '#000000' : '#ffffff';
    $ok = static fn(string $x): bool => $dark ? qrs_lum($x) <= 0.12 : qrs_lum($x) >= 0.86;
    if ($ok($c)) { return $c; }
    $lo = 0.0;
    $hi = 1.0;
    for ($i = 0; $i < 16; $i++) {          // binary search: smallest push towards the target that passes
        $mid = ($lo + $hi) / 2;
        if ($ok(qrs_mix($c, $target, $mid))) { $hi = $mid; } else { $lo = $mid; }
    }
    return qrs_mix($c, $target, $hi);
}

/* ---------- Logo storage (private, never served to the public) ---------- */

function qrs_logo_dir(): string {
    $dir = __DIR__ . '/storage/qr';
    if (!is_dir($dir)) { @mkdir($dir, 0775, true); }
    $guard = $dir . '/.htaccess';
    if (!is_file($guard)) { @file_put_contents($guard, "Require all denied\nDeny from all\n"); }
    return $dir;
}

function qrs_logo_path(string $token): string {
    return qrs_logo_dir() . '/' . $token . '.png';
}

/** Re-encodes an uploaded logo as PNG (max 600 px). Returns a token, or sets $err. */
function qrs_logo_save(string $tmp, string &$err, int $maxSide = 600): ?string {
    if (!is_uploaded_file($tmp) && !is_file($tmp)) { $err = 'ফাইল পাওয়া যায়নি।'; return null; }
    if (filesize($tmp) > QRS_LOGO_MAX_BYTES) { $err = 'লোগো ২ MB-এর বেশি হবে না।'; return null; }
    $info = @getimagesize($tmp);
    if (!$info || !in_array($info[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG, IMAGETYPE_WEBP], true)) {
        $err = 'লোগো PNG, JPG বা WEBP হতে হবে।';
        return null;
    }
    $src = match ($info[2]) {
        IMAGETYPE_PNG => @imagecreatefrompng($tmp),
        IMAGETYPE_JPEG => @imagecreatefromjpeg($tmp),
        default => @imagecreatefromwebp($tmp),
    };
    if (!$src) { $err = 'লোগো পড়া যায়নি।'; return null; }
    $w = imagesx($src);
    $h = imagesy($src);
    if ($w < 64 || $h < 64) { imagedestroy($src); $err = 'লোগো কমপক্ষে ৬৪×৬৪ পিক্সেল হতে হবে।'; return null; }
    $scale = min(1.0, $maxSide / max($w, $h));
    $nw = (int) round($w * $scale);
    $nh = (int) round($h * $scale);
    $dst = imagecreatetruecolor($nw, $nh);
    imagealphablending($dst, false);
    imagesavealpha($dst, true);
    imagefilledrectangle($dst, 0, 0, $nw, $nh, imagecolorallocatealpha($dst, 0, 0, 0, 127));
    imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
    $token = bin2hex(random_bytes(16));
    $ok = imagepng($dst, qrs_logo_path($token), 9);
    imagedestroy($src);
    imagedestroy($dst);
    if (!$ok) { $err = 'লোগো সংরক্ষণ করা যায়নি।'; return null; }
    return $token;
}

/* ---------- Renderers ---------- */

/** Raster PNG/JPG at $px wide. Supersampling keeps round shapes smooth on mid-size images. */
function qrs_render_raster(array $scene, int $total, array $d, int $px): \GdImage {
    $ss = $px <= 1000 ? 2 : 1;
    $W = $px * $ss;
    $f = $W / $total;
    $im = imagecreatetruecolor($W, $W);
    $bg = qrs_gd_col($im, $d['bg']);
    imagefilledrectangle($im, 0, 0, $W, $W, $bg);
    $q = QRS_QUIET;

    foreach ($scene as $p) {
        switch ($p['k']) {
            case 'sq':
                $x1 = (int) round(($p['x'] + $q) * $f);
                $y1 = (int) round(($p['y'] + $q) * $f);
                $x2 = (int) round(($p['x'] + $q + 1) * $f) - 1;
                $y2 = (int) round(($p['y'] + $q + 1) * $f) - 1;
                imagefilledrectangle($im, $x1, $y1, $x2, $y2, qrs_gd_col($im, $p['c']));
                break;
            case 'rr':
                qrs_gd_rrect($im, ($p['x'] + $q) * $f, ($p['y'] + $q) * $f, ($p['x'] + $q + $p['s']) * $f, ($p['y'] + $q + $p['s']) * $f, $p['r'] * $f, qrs_gd_col($im, $p['c']));
                break;
            case 'dot':
                $r = $p['r'] * $f;
                imagefilledellipse($im, (int) round(($p['cx'] + $q) * $f), (int) round(($p['cy'] + $q) * $f), (int) round(2 * $r), (int) round(2 * $r), qrs_gd_col($im, $p['c']));
                break;
            case 'eye':
                qrs_gd_eye($im, $p, $q, $f, $bg, qrs_gd_col($im, $p['c']));
                break;
            case 'logo':
                qrs_gd_logo($im, $p, $q, $f, $d);
                break;
        }
    }
    if ($ss > 1) {
        $out = imagecreatetruecolor($px, $px);
        imagecopyresampled($out, $im, 0, 0, 0, 0, $px, $px, $W, $W);
        imagedestroy($im);
        return $out;
    }
    return $im;
}

function qrs_gd_col(\GdImage $im, string $hex): int {
    return imagecolorallocate($im, hexdec(substr($hex, 1, 2)), hexdec(substr($hex, 3, 2)), hexdec(substr($hex, 5, 2)));
}

function qrs_gd_rrect(\GdImage $im, float $x1, float $y1, float $x2, float $y2, float $r, int $col): void {
    $r = min($r, ($x2 - $x1) / 2, ($y2 - $y1) / 2);
    imagefilledrectangle($im, (int) round($x1 + $r), (int) round($y1), (int) round($x2 - $r) - 1, (int) round($y2) - 1, $col);
    imagefilledrectangle($im, (int) round($x1), (int) round($y1 + $r), (int) round($x2) - 1, (int) round($y2 - $r) - 1, $col);
    $d = (int) round(2 * $r);
    if ($d < 1) { return; }
    foreach ([[$x1 + $r, $y1 + $r], [$x2 - $r, $y1 + $r], [$x1 + $r, $y2 - $r], [$x2 - $r, $y2 - $r]] as [$cx, $cy]) {
        imagefilledellipse($im, (int) round($cx), (int) round($cy), $d, $d, $col);
    }
}

/** Finder pattern (the three big corner squares): 7x7 outer ring, 5x5 light gap, 3x3 centre. */
function qrs_gd_eye(\GdImage $im, array $p, int $q, float $f, int $bg, int $col): void {
    $x = $p['x'] + $q;
    $y = $p['y'] + $q;
    $style = $p['style'];
    if ($style === 'circle') {
        $c = [($x + 3.5) * $f, ($y + 3.5) * $f];
        imagefilledellipse($im, (int) round($c[0]), (int) round($c[1]), (int) round(7 * $f), (int) round(7 * $f), $col);
        imagefilledellipse($im, (int) round($c[0]), (int) round($c[1]), (int) round(5 * $f), (int) round(5 * $f), $bg);
        imagefilledellipse($im, (int) round($c[0]), (int) round($c[1]), (int) round(3 * $f), (int) round(3 * $f), $col);
        return;
    }
    $rad = $style === 'rounded' ? 1.6 : 0.0;
    qrs_gd_rrect($im, $x * $f, $y * $f, ($x + 7) * $f, ($y + 7) * $f, $rad * $f, $col);
    qrs_gd_rrect($im, ($x + 1) * $f, ($y + 1) * $f, ($x + 6) * $f, ($y + 6) * $f, ($style === 'rounded' ? 1.0 : 0.0) * $f, $bg);
    qrs_gd_rrect($im, ($x + 2) * $f, ($y + 2) * $f, ($x + 5) * $f, ($y + 5) * $f, ($style === 'rounded' ? 0.6 : 0.0) * $f, $col);
}

/** Logo on a white plate in the centre; the plate keeps the logo edges clear of the modules. */
function qrs_gd_logo(\GdImage $im, array $p, int $q, float $f, array $d): void {
    $path = qrs_logo_path($d['logo']);
    if ($d['logo'] === '' || !is_file($path)) { return; }
    $src = @imagecreatefrompng($path);
    if (!$src) { return; }
    $x0 = ($p['x'] + $q - 0.4) * $f;
    $y0 = ($p['y'] + $q - 0.4) * $f;
    $size = ($p['s'] + 0.8) * $f;
    qrs_gd_rrect($im, $x0, $y0, $x0 + $size, $y0 + $size, 0.9 * $f, qrs_gd_col($im, '#ffffff'));
    $inner = ($p['s'] - 0.4) * $f;
    $ix = $x0 + ($size - $inner) / 2;
    $iy = $y0 + ($size - $inner) / 2;
    $sw = imagesx($src);
    $sh = imagesy($src);
    $fit = min($inner / $sw, $inner / $sh);
    $dw = (int) round($sw * $fit);
    $dh = (int) round($sh * $fit);
    imagealphablending($im, true);
    imagecopyresampled($im, $src, (int) round($ix + ($inner - $dw) / 2), (int) round($iy + ($inner - $dh) / 2), 0, 0, $dw, $dh, $sw, $sh);
    imagedestroy($src);
}

/** Standalone SVG document with the same geometry. Colours are already per module, so no gradient defs are needed. */
function qrs_render_svg(array $scene, int $total, array $d, int $px): string {
    $q = QRS_QUIET;
    $e = static fn(float $v): string => rtrim(rtrim(number_format($v, 3, '.', ''), '0'), '.');
    $parts = [];
    foreach ($scene as $p) {
        switch ($p['k']) {
            case 'sq':
                $parts[] = '<rect x="' . $e($p['x'] + $q) . '" y="' . $e($p['y'] + $q) . '" width="1" height="1" fill="' . $p['c'] . '"/>';
                break;
            case 'rr':
                $parts[] = '<rect x="' . $e($p['x'] + $q) . '" y="' . $e($p['y'] + $q) . '" width="' . $e($p['s']) . '" height="' . $e($p['s']) . '" rx="' . $e($p['r']) . '" fill="' . $p['c'] . '"/>';
                break;
            case 'dot':
                $parts[] = '<circle cx="' . $e($p['cx'] + $q) . '" cy="' . $e($p['cy'] + $q) . '" r="' . $e($p['r']) . '" fill="' . $p['c'] . '"/>';
                break;
            case 'eye':
                $ex = $p['x'] + $q;
                $ey = $p['y'] + $q;
                if ($p['style'] === 'circle') {
                    $cx = $e($ex + 3.5);
                    $cy = $e($ey + 3.5);
                    $parts[] = '<circle cx="' . $cx . '" cy="' . $cy . '" r="3.5" fill="' . $p['c'] . '"/>';
                    $parts[] = '<circle cx="' . $cx . '" cy="' . $cy . '" r="2.5" fill="' . $d['bg'] . '"/>';
                    $parts[] = '<circle cx="' . $cx . '" cy="' . $cy . '" r="1.5" fill="' . $p['c'] . '"/>';
                } else {
                    $r = $p['style'] === 'rounded' ? 1.6 : 0;
                    $r2 = $p['style'] === 'rounded' ? 1.0 : 0;
                    $r3 = $p['style'] === 'rounded' ? 0.6 : 0;
                    $parts[] = '<rect x="' . $e($ex) . '" y="' . $e($ey) . '" width="7" height="7" rx="' . $e($r) . '" fill="' . $p['c'] . '"/>';
                    $parts[] = '<rect x="' . $e($ex + 1) . '" y="' . $e($ey + 1) . '" width="5" height="5" rx="' . $e($r2) . '" fill="' . $d['bg'] . '"/>';
                    $parts[] = '<rect x="' . $e($ex + 2) . '" y="' . $e($ey + 2) . '" width="3" height="3" rx="' . $e($r3) . '" fill="' . $p['c'] . '"/>';
                }
                break;
            case 'logo':
                $lx = $p['x'] + $q;
                $ly = $p['y'] + $q;
                $s = $p['s'];
                $parts[] = '<rect x="' . $e($lx - 0.4) . '" y="' . $e($ly - 0.4) . '" width="' . $e($s + 0.8) . '" height="' . $e($s + 0.8) . '" rx="0.9" fill="#ffffff"/>';
                if ($d['logo'] !== '' && is_file(qrs_logo_path($d['logo']))) {
                    $data = base64_encode((string) file_get_contents(qrs_logo_path($d['logo'])));
                    $parts[] = '<image x="' . $e($lx + 0.1) . '" y="' . $e($ly + 0.1) . '" width="' . $e($s - 0.2) . '" height="' . $e($s - 0.2) . '" preserveAspectRatio="xMidYMid meet" href="data:image/png;base64,' . $data . '"/>';
                }
                break;
        }
    }
    return '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
        . '<svg xmlns="http://www.w3.org/2000/svg" width="' . $px . '" height="' . $px . '" viewBox="0 0 ' . $total . ' ' . $total . '">'
        . '<rect width="' . $total . '" height="' . $total . '" fill="' . $d['bg'] . '"/>'
        . implode('', $parts) . '</svg>';
}

/**
 * Single-page PDF with the QR image embedded as JPEG (DCTDecode). Page is a square of $pt points.
 * Text is not added here: a Bangla label needs an embedded font, which is part of the card designer phase.
 */
function qrs_render_pdf(string $jpegBytes, int $imgPx, float $pt = 288.0): string {
    $content = sprintf("q %.2f 0 0 %.2f 0 0 cm /Im0 Do Q", $pt, $pt);
    $objs = [
        "<< /Type /Catalog /Pages 2 0 R >>",
        "<< /Type /Pages /Kids [3 0 R] /Count 1 >>",
        "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 $pt $pt] /Resources << /XObject << /Im0 4 0 R >> >> /Contents 5 0 R >>",
        "<< /Type /XObject /Subtype /Image /Width $imgPx /Height $imgPx /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length " . strlen($jpegBytes) . " >>\nstream\n" . $jpegBytes . "\nendstream",
        "<< /Length " . strlen($content) . " >>\nstream\n" . $content . "\nendstream",
    ];
    $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
    $offsets = [];
    foreach ($objs as $i => $body) {
        $offsets[] = strlen($pdf);
        $pdf .= ($i + 1) . " 0 obj\n" . $body . "\nendobj\n";
    }
    $xref = strlen($pdf);
    $pdf .= "xref\n0 " . (count($objs) + 1) . "\n0000000000 65535 f \n";
    foreach ($offsets as $off) { $pdf .= sprintf("%010d 00000 n \n", $off); }
    $pdf .= "trailer\n<< /Size " . (count($objs) + 1) . " /Root 1 0 R >>\nstartxref\n$xref\n%%EOF\n";
    return $pdf;
}

/**
 * Produces the final file bytes and MIME type for the chosen format.
 * Returns [bytes, mime, extension].
 */
function qrs_render_file(array $design, string $data): array {
    [$scene, $total] = qrs_build($design, $data);
    $px = $design['px'];
    switch ($design['fmt']) {
        case 'svg':
            return [qrs_render_svg($scene, $total, $design, $px), 'image/svg+xml', 'svg'];
        case 'jpg':
            $im = qrs_render_raster($scene, $total, $design, $px);
            ob_start();
            imagejpeg($im, null, 92);
            $bytes = (string) ob_get_clean();
            imagedestroy($im);
            return [$bytes, 'image/jpeg', 'jpg'];
        case 'pdf':
            $im = qrs_render_raster($scene, $total, $design, min($px, 1600));
            ob_start();
            imagejpeg($im, null, 95);
            $jpeg = (string) ob_get_clean();
            $side = imagesx($im);
            imagedestroy($im);
            return [qrs_render_pdf($jpeg, $side), 'application/pdf', 'pdf'];
        default:
            $im = qrs_render_raster($scene, $total, $design, $px);
            ob_start();
            imagepng($im, null, 9);
            $bytes = (string) ob_get_clean();
            imagedestroy($im);
            return [$bytes, 'image/png', 'png'];
    }
}

/* ---------- Saved designs (library) ---------- */

/** Only these keys are stored, so a saved design cannot carry anything else. */
const QRS_PARAM_KEYS = ['type', 'url', 'path', 'phone', 'msg', 'text', 'fg', 'bg', 'eye', 'fg2', 'grad', 'mod', 'eye_style', 'ecc', 'logo', 'logo_pct', 'art', 'art_mix', 'px'];

function qrs_lib_tables(): void {
    q_exec("CREATE TABLE IF NOT EXISTS qr_items (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        title VARCHAR(120) NOT NULL,
        params TEXT NOT NULL,
        created_at DATETIME NOT NULL,
        updated_at DATETIME NOT NULL,
        KEY idx_updated (updated_at)
    ) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}

/** Keeps only the design keys, as plain strings. */
function qrs_params_only(array $src): array {
    $out = [];
    foreach (QRS_PARAM_KEYS as $k) {
        if (isset($src[$k]) && is_scalar($src[$k])) { $out[$k] = (string) $src[$k]; }
    }
    return $out;
}

/** Saves a design. Returns the new id, or null with $err set. The design must pass the same checks as the page. */
function qrs_lib_save(string $title, array $src, string &$err): ?int {
    qrs_lib_tables();
    $t = trim($title);
    if ($t === '' || mb_strlen($t) > 120) { $err = 'নাম ১–১২০ অক্ষরের মধ্যে হতে হবে।'; return null; }
    $design = qrs_design_from_request($src);
    if (!$design['ok']) { $err = implode(' ', $design['errors']) ?: 'ডিজাইন সঠিক নয়।'; return null; }
    $now = date('Y-m-d H:i:s');
    q_exec('INSERT INTO qr_items (title, params, created_at, updated_at) VALUES (?, ?, ?, ?)',
        [$t, json_encode(qrs_params_only($src), JSON_UNESCAPED_UNICODE), $now, $now]);
    return (int) q_val('SELECT LAST_INSERT_ID()');
}

function qrs_lib_list(int $limit = 100): array {
    qrs_lib_tables();
    return q_all('SELECT id, title, params, updated_at FROM qr_items ORDER BY updated_at DESC, id DESC LIMIT ' . max(1, min(200, $limit)));
}

/** Returns the stored design parameters (strings), or null when the id does not exist. */
function qrs_lib_get(int $id): ?array {
    qrs_lib_tables();
    $row = q_one('SELECT id, title, params FROM qr_items WHERE id = ?', [$id]);
    if (!$row) { return null; }
    $params = json_decode((string) $row['params'], true);
    return ['id' => (int) $row['id'], 'title' => (string) $row['title'], 'params' => is_array($params) ? qrs_params_only($params) : []];
}

function qrs_lib_delete(int $id): void {
    qrs_lib_tables();
    q_exec('DELETE FROM qr_items WHERE id = ?', [$id]);
}

/** Query string for the image endpoint and the studio page, from stored parameters. */
function qrs_query(array $params): string {
    return http_build_query(array_filter($params, static fn($v) => $v !== '' && $v !== null));
}
