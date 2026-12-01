<?php
declare(strict_types=1);

/*
 * Doctor's tools (phase P5, step 1): ready-made QR codes for the clinic.
 * Only links and contact details. No health data is entered or stored.
 */

require_once __DIR__ . '/qr_studio.php';

const DT_REVIEW_KEY = 'google_review_url';

/** The QR presets. Each one is a set of QR studio parameters. */
function dt_presets(): array {
    return [
        'appointment' => [
            'label' => 'অ্যাপয়েন্টমেন্ট পেজ',
            'desc' => 'রোগী স্ক্যান করে সরাসরি অ্যাপয়েন্টমেন্ট ফর্মে যাবেন। চেম্বারের দেয়ালে, প্রেসক্রিপশনে বা কার্ডে বসান।',
            'params' => ['type' => 'internal', 'path' => '/appointment'],
        ],
        'whatsapp' => [
            'label' => 'WhatsApp বার্তা',
            'desc' => 'স্ক্যান করলে WhatsApp খুলবে এবং একটি প্রস্তুত বার্তা লেখা থাকবে। রোগী শুধু পাঠাবেন।',
            'params' => ['type' => 'whatsapp', 'phone' => (string) setting('whatsapp_intl'),
                'msg' => 'আসসালামু আলাইকুম, ডা. জেবুন্নেসা জেবু-এর সাথে অ্যাপয়েন্টমেন্ট নিতে চাই।'],
        ],
        'facebook' => [
            'label' => 'Facebook পেজ',
            'desc' => 'স্ক্যান করলে ডাক্তারের Facebook পেজ খুলবে।',
            'params' => ['type' => 'url', 'url' => (string) setting('facebook_url')],
        ],
        'review' => [
            'label' => 'Google রিভিউ',
            'desc' => 'স্ক্যান করলে Google-এ রিভিউ লেখার পাতা খুলবে। লিংকটি একবার দিয়ে সংরক্ষণ করুন।',
            'params' => ['type' => 'url', 'url' => dt_review_url()],
        ],
    ];
}

function dt_review_url(): string {
    return trim((string) setting(DT_REVIEW_KEY, ''));
}

/** Saves the Google review link. Only https links are accepted. Returns true when saved. */
function dt_save_review_url(string $raw, string &$err): bool {
    $url = qrs_normalize_url($raw);
    if ($url === null) {
        $err = 'সঠিক https লিংক দিন। Google রিভিউ পাতার লিংক কপি করে বসান।';
        return false;
    }
    save_setting(DT_REVIEW_KEY, $url);
    return true;
}

/** Query string for one preset, ready for the QR image endpoint or the studio page. */
function dt_query(string $key, array $extra = []): string {
    $presets = dt_presets();
    if (!isset($presets[$key])) { return ''; }
    return http_build_query(array_merge($presets[$key]['params'], $extra));
}
