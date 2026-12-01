<?php
declare(strict_types=1);

/*
 * Card and poster designer (phase P4, first version).
 * The card is composed as SVG here. PNG and PDF are rendered by rsvg-convert, which shapes Bangla
 * text correctly and embeds the font in the PDF. If the server has no rsvg-convert, the page says so
 * and offers the SVG download instead.
 */

require_once __DIR__ . '/qr_studio.php';

const CS_MAX_LINE = 140;

/** Sizes are in points (1 pt = 1/72 in). The zoom gives the PNG size: pt x zoom pixels. */
function cs_sizes(): array {
    return [
        'poster' => ['label' => 'পোস্টার (A4)', 'w' => 595, 'h' => 842, 'zoom' => 3],
        'square' => ['label' => 'বর্গাকার পোস্ট (১০৮০×১০৮০)', 'w' => 540, 'h' => 540, 'zoom' => 2],
        'story'  => ['label' => 'স্টোরি (১০৮০×১৯২০)', 'w' => 540, 'h' => 960, 'zoom' => 2],
        'card'   => ['label' => 'ভিজিটিং কার্ড (৩.৫×২ ইঞ্চি)', 'w' => 252, 'h' => 144, 'zoom' => 4],
    ];
}

function cs_templates(): array {
    return ['classic' => 'মাঝে সাজানো', 'band' => 'উপরে রঙের ব্যান্ড'];
}

/** Turns page input into a checked card spec. Returns ['ok' => bool, 'errors' => [], 'spec' => []]. */
function cs_request(array $src): array {
    $errors = [];
    $sizes = cs_sizes();
    $size = (string) ($src['size'] ?? 'poster');
    if (!isset($sizes[$size])) { $size = 'poster'; }
    $tpl = (string) ($src['tpl'] ?? 'classic');
    if (!isset(cs_templates()[$tpl])) { $tpl = 'classic'; }

    $colour = static function (string $key, string $default) use ($src, &$errors): string {
        $raw = trim((string) ($src[$key] ?? ''));
        if ($raw === '') { return $default; }
        $hex = qrs_hex($raw);
        if ($hex === null) { $errors[] = 'রঙের মান ভুল: ' . $key; return $default; }
        return $hex;
    };
    $bg = $colour('bg', '#fdf6ee');
    $ink = $colour('ink', '#333333');
    $accent = $colour('accent', '#5a1a3a');

    $clean = static function (string $t, int $max): string {
        $t = trim(preg_replace('/[ \t]+/u', ' ', $t) ?? '');
        return mb_substr($t, 0, $max);
    };
    $headline = $clean((string) ($src['headline'] ?? ''), 90);
    if ($headline === '') { $errors[] = 'শিরোনাম লিখুন।'; }
    $sub = $clean((string) ($src['sub'] ?? ''), 120);
    $contact = $clean((string) ($src['contact'] ?? ''), 160);

    $lines = [];
    foreach (preg_split('/\R/u', (string) ($src['body'] ?? '')) ?: [] as $l) {
        $l = $clean($l, CS_MAX_LINE);
        if ($l !== '') { $lines[] = $l; }
    }
    $lines = array_slice($lines, 0, 4);

    $qrUrl = '';
    $qrRaw = trim((string) ($src['qr_url'] ?? ''));
    if ($qrRaw !== '') {
        $qrUrl = (string) qrs_normalize_url($qrRaw);
        if ($qrUrl === '') { $errors[] = 'QR-এর লিংক ঠিক নেই (https বা www.domain.com)।'; }
    }

    return [
        'ok' => $errors === [],
        'errors' => $errors,
        'spec' => [
            'size' => $size, 'tpl' => $tpl, 'bg' => $bg, 'ink' => $ink, 'accent' => $accent,
            'headline' => $headline, 'sub' => $sub, 'lines' => $lines, 'contact' => $contact, 'qr_url' => $qrUrl,
        ],
    ];
}

/** Query string for the image endpoint and the studio page, from a spec. */
function cs_query(array $spec, string $fmt = ''): string {
    $q = $spec;
    unset($q['lines']);
    $q['body'] = implode("\n", $spec['lines'] ?? []);
    if ($fmt !== '') { $q['fmt'] = $fmt; }
    return http_build_query(array_filter($q, static fn($v) => $v !== '' && $v !== null));
}

/** Word wrap by an estimated character width. Bangla and Latin both use spaces between words. */
function cs_wrap(string $text, float $maxW, float $fs): array {
    $maxChars = max(4, (int) floor($maxW / ($fs * 0.5)));
    $out = [];
    foreach (preg_split('/\s+/u', trim($text), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $word) {
        while (mb_strlen($word) > $maxChars) {
            $out[] = mb_substr($word, 0, $maxChars);
            $word = mb_substr($word, $maxChars);
        }
        if ($out === [] || mb_strlen(end($out)) + 1 + mb_strlen($word) > $maxChars) {
            $out[] = $word;
        } else {
            $out[count($out) - 1] .= ' ' . $word;
        }
    }
    return $out;
}

function cs_esc(string $s): string { return htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8'); }

/** Builds the SVG for a spec. Text shrinks until it fits. Returns ['svg', 'fits' (bool), 'shrunk' (bool)]. */
function cs_svg(array $spec): array {
    $sizes = cs_sizes();
    $d = $sizes[$spec['size']];
    $W = (float) $d['w']; $H = (float) $d['h'];
    $pad = $W * 0.08;
    $qrSize = 0.0; $qrData = '';
    if (($spec['qr_url'] ?? '') !== '') {
        $qr = qrs_design_from_request(['type' => 'url', 'url' => $spec['qr_url'], 'px' => '600', 'fmt' => 'png']);
        if ($qr['ok']) {
            [$bytes] = qrs_render_file($qr['design'], $qr['data']);
            $qrData = 'data:image/png;base64,' . base64_encode($bytes);
            $qrSize = min($W * 0.26, $H * 0.22);
        }
    }
    $band = $spec['tpl'] === 'band';
    $centre = !$band;
    $fits = false;
    $body = '';
    $scale = 1.0;
    $usedScale = 1.0;
    for ($try = 0; $try < 14 && !$fits; $try++, $scale *= 0.92) {
        $head = $W * 0.085 * $scale;
        $sub = $head * 0.5; $txt = $head * 0.34; $small = $head * 0.3;
        $textW = $W - 2 * $pad;
        $limit = $H - $pad - ($qrSize > 0 ? $qrSize + $pad * 0.5 : 0);
        $y = $band ? $pad + $head * 0.4 : $H * 0.14;
        $shapes = '';
        $anchorX = $centre ? $W / 2 : $pad;
        $anchor = $centre ? 'middle' : 'start';
        $headCol = $band ? $spec['bg'] : $spec['accent'];
        $fitsNow = true;

        $emit = static function (string $text, float $fs, string $col, bool $bold) use (&$y, &$shapes, $textW, $anchorX, $anchor, $limit, &$fitsNow, $pad, $head): void {
            foreach (cs_wrap($text, $textW, $fs) as $line) {
                $y += $fs * 0.3;
                if ($y > $limit) { $fitsNow = false; }
                $weight = $bold ? ' font-weight="700"' : '';
                $shapes .= sprintf('<text x="%.2f" y="%.2f" text-anchor="%s" font-size="%.2f" fill="%s"%s>%s</text>',
                    $anchorX, $y, $anchor, $fs, cs_esc($col), $weight, cs_esc($line));
                $y += $fs * 0.42 + $fs * 0.3;
            }
        };
        $emit($spec['headline'], $head, $headCol, true);
        if ($spec['sub'] !== '') { $emit($spec['sub'], $sub, $band ? $spec['bg'] : $spec['accent'], false); }
        if ($band) { $y = max($y + $txt * 0.4, $H * 0.36 + $pad); } // body starts below the coloured band
        else { $y += $txt * 0.4; }
        foreach ($spec['lines'] as $line) { $emit($line, $txt, $spec['ink'], false); }
        if ($spec['contact'] !== '') { $y += $small * 0.6; $emit($spec['contact'], $small, $spec['ink'], false); }

        if ($fitsNow) {
            $fits = true;
            $usedScale = $scale;
            $body = $shapes;
        }
    }
    if (!$fits) { $body = $shapes; } // still too long: returned as-is, the page warns the owner

    $bgRect = sprintf('<rect width="%.2f" height="%.2f" fill="%s"/>', $W, $H, cs_esc($spec['bg']));
    $decor = '';
    if ($band) {
        $decor .= sprintf('<rect x="0" y="0" width="%.2f" height="%.2f" fill="%s"/>', $W, $H * 0.36, cs_esc($spec['accent']));
    } else {
        $decor .= sprintf('<rect x="0" y="0" width="%.2f" height="%.2f" fill="%s"/>', $W, max(2.0, $H * 0.015), cs_esc($spec['accent']));
    }
    $qrPart = '';
    if ($qrSize > 0) {
        $qx = $W - $pad - $qrSize; $qy = $H - $pad - $qrSize;
        $qrPart = sprintf('<rect x="%.2f" y="%.2f" width="%.2f" height="%.2f" fill="#ffffff"/>', $qx - 4, $qy - 4, $qrSize + 8, $qrSize + 8)
            . sprintf('<image x="%.2f" y="%.2f" width="%.2f" height="%.2f" preserveAspectRatio="xMidYMid meet" href="%s"/>', $qx, $qy, $qrSize, $qrSize, $qrData);
    }

    $svg = sprintf('<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" width="%.0f" height="%.0f" viewBox="0 0 %.0f %.0f" font-family="Tiro Bangla, FreeSans, sans-serif">',
        $W, $H, $W, $H)
        . $bgRect . $decor . $body . $qrPart . '</svg>';
    return ['svg' => $svg, 'fits' => $fits, 'shrunk' => $usedScale < 1.0];
}

/* ---------- Rendering with rsvg-convert ---------- */

function cs_dir(): string {
    $dir = __DIR__ . '/storage/cards';
    if (!is_dir($dir)) { @mkdir($dir, 0775, true); }
    $guard = $dir . '/.htaccess';
    if (!is_file($guard)) { @file_put_contents($guard, "Require all denied\nDeny from all\n"); }
    return $dir;
}

/** Path of the rsvg-convert binary, or null when this server does not have it. */
function cs_rsvg_bin(): ?string {
    foreach (['/usr/bin/rsvg-convert', '/usr/local/bin/rsvg-convert', '/opt/homebrew/bin/rsvg-convert'] as $p) {
        if (is_file($p) && is_executable($p)) { return $p; }
    }
    if (function_exists('shell_exec') && !in_array('shell_exec', array_map('trim', explode(',', (string) ini_get('disable_functions'))), true)) {
        $found = trim((string) @shell_exec('command -v rsvg-convert 2>/dev/null'));
        if ($found !== '' && is_executable($found)) { return $found; }
    }
    return null;
}

function cs_available(): bool {
    return cs_rsvg_bin() !== null && function_exists('proc_open');
}

/** fontconfig file that points at the project's Bangla font folder. */
function cs_fontconf(): string {
    $dir = cs_dir();
    $fonts = realpath(__DIR__ . '/../assets/fonts') ?: (__DIR__ . '/../assets/fonts');
    $cache = $dir . '/fccache';
    if (!is_dir($cache)) { @mkdir($cache, 0775, true); }
    $conf = $dir . '/fonts.conf';
    $xml = '<?xml version="1.0"?><!DOCTYPE fontconfig SYSTEM "fonts.dtd"><fontconfig>'
        . '<dir>' . htmlspecialchars((string) $fonts, ENT_XML1) . '</dir>'
        . '<dir>/usr/share/fonts</dir>'
        . '<cachedir>' . htmlspecialchars($cache, ENT_XML1) . '</cachedir></fontconfig>';
    if (!is_file($conf) || file_get_contents($conf) !== $xml) { @file_put_contents($conf, $xml); }
    return $conf;
}

/**
 * Renders an SVG to 'png' or 'pdf' bytes. Returns null when rendering fails.
 * Uses proc_open with an argument list (no shell), temp files that are always removed.
 */
function cs_render(string $svg, string $fmt, int $zoom = 2): ?string {
    $bin = cs_rsvg_bin();
    if ($bin === null || !function_exists('proc_open')) { return null; }
    $base = cs_dir() . '/' . bin2hex(random_bytes(8));
    $in = $base . '.svg'; $out = $base . '.' . $fmt;
    if (file_put_contents($in, $svg) === false) { return null; }
    $args = [$bin];
    if ($fmt === 'png') { $args = array_merge($args, ['-f', 'png', '-z', (string) max(1, min(4, $zoom))]); }
    else { $args = array_merge($args, ['-f', 'pdf']); }
    $args = array_merge($args, ['-o', $out, $in]);
    $env = ['FONTCONFIG_FILE' => cs_fontconf(), 'PATH' => (string) getenv('PATH'), 'HOME' => cs_dir()];
    $proc = @proc_open($args, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, $env);
    $ok = false;
    if (is_resource($proc)) {
        foreach ($pipes as $p) { @stream_get_contents($p); fclose($p); }
        $ok = proc_close($proc) === 0;
    }
    $bytes = ($ok && is_file($out)) ? (string) file_get_contents($out) : null;
    @unlink($in); @unlink($out);
    return ($bytes === null || $bytes === '') ? null : $bytes;
}

/*
 * Saved card library. Only the checked design fields are stored (as JSON), so a saved card
 * can be opened again and checked again with the same rules as the designer page.
 */
function cs_lib_tables(): void {
    q_exec("CREATE TABLE IF NOT EXISTS card_items (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        title VARCHAR(120) NOT NULL,
        spec TEXT NOT NULL,
        created_at DATETIME NOT NULL,
        updated_at DATETIME NOT NULL,
        KEY idx_updated (updated_at)
    ) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}

/** Saves a card design. Returns the new id, or null with $err set. Uses the same checks as the designer. */
function cs_lib_save(string $title, array $src, string &$err): ?int {
    cs_lib_tables();
    $t = trim($title);
    if ($t === '' || mb_strlen($t) > 120) { $err = 'নাম ১–১২০ অক্ষরের মধ্যে হতে হবে।'; return null; }
    $req = cs_request($src);
    if (!$req['ok']) { $err = implode(' ', $req['errors']) ?: 'ডিজাইন সঠিক নয়।'; return null; }
    $now = date('Y-m-d H:i:s');
    q_exec('INSERT INTO card_items (title, spec, created_at, updated_at) VALUES (?, ?, ?, ?)',
        [$t, json_encode($req['spec'], JSON_UNESCAPED_UNICODE), $now, $now]);
    return (int) q_val('SELECT LAST_INSERT_ID()');
}

function cs_lib_list(int $limit = 100): array {
    cs_lib_tables();
    return q_all('SELECT id, title, spec, updated_at FROM card_items ORDER BY updated_at DESC, id DESC LIMIT ' . max(1, min(200, $limit)));
}

/** Turns a stored spec (lines as an array) back into a checked spec, using the designer's rules. */
function cs_spec_from_stored(string $json): array {
    $data = json_decode($json, true);
    $data = is_array($data) ? $data : [];
    $data['body'] = implode("\n", is_array($data['lines'] ?? null) ? $data['lines'] : []);
    return cs_request($data)['spec'];
}

/** Returns the saved card as a checked spec, or null when the id does not exist. */
function cs_lib_get(int $id): ?array {
    cs_lib_tables();
    $row = q_one('SELECT id, title, spec FROM card_items WHERE id = ?', [$id]);
    if (!$row) { return null; }
    return ['id' => (int) $row['id'], 'title' => (string) $row['title'], 'spec' => cs_spec_from_stored((string) $row['spec'])];
}

function cs_lib_delete(int $id): void {
    cs_lib_tables();
    q_exec('DELETE FROM card_items WHERE id = ?', [$id]);
}
