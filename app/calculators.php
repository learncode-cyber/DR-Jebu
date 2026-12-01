<?php
declare(strict_types=1);

/*
 * Health calculators for the public site (phase P5, step 2).
 * They give general arithmetic results only. No diagnosis, no dosing, nothing is stored.
 */

/**
 * Expected delivery date (Naegele's rule): first day of last period + 7 days, - 3 months, + 1 year.
 * Returns ['ok' => bool, 'error' => string, 'edd' => 'Y-m-d', 'weeks' => int, 'days' => int, 'trimester' => int].
 */
function calc_edd(string $lmp, DateTimeImmutable $today): array {
    $fail = static fn(string $m): array => ['ok' => false, 'error' => $m];
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $lmp) !== 1) { return $fail('তারিখটি সঠিক ফরম্যাটে দিন।'); }
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $lmp);
    if ($d === false || $d->format('Y-m-d') !== $lmp) { return $fail('তারিখটি সঠিক নয়।'); }
    if ($d > $today) { return $fail('শেষ মাসিকের প্রথম দিন আজকের পরের তারিখ হতে পারে না।'); }
    $days = (int) $d->diff($today)->days;
    if ($days > 300) { return $fail('এই তারিখ দিয়ে হিসাব করা যাবে না। অনুগ্রহ করে ডাক্তারের সাথে যোগাযোগ করুন।'); }
    $edd = $d->modify('+7 days')->modify('-3 months')->modify('+1 year');
    $weeks = intdiv($days, 7);
    $trimester = $weeks < 14 ? 1 : ($weeks < 28 ? 2 : 3);
    return [
        'ok' => true, 'error' => '',
        'edd' => $edd->format('Y-m-d'), 'weeks' => $weeks, 'days' => $days % 7, 'trimester' => $trimester,
    ];
}

/**
 * Body mass index. Weight in kg (20–300), height in cm (100–250).
 * Returns ['ok', 'error', 'bmi' => float, 'who' => label, 'asia' => label].
 */
function calc_bmi(float $kg, float $cm): array {
    if ($kg < 20 || $kg > 300) { return ['ok' => false, 'error' => 'ওজন ২০ থেকে ৩০০ কেজির মধ্যে দিন।']; }
    if ($cm < 100 || $cm > 250) { return ['ok' => false, 'error' => 'উচ্চতা ১০০ থেকে ২৫০ সেন্টিমিটারের মধ্যে দিন।']; }
    $m = $cm / 100;
    $bmi = round($kg / ($m * $m), 1);
    if ($bmi < 18.5) { $who = 'কম ওজন'; }
    elseif ($bmi < 25) { $who = 'স্বাভাবিক'; }
    elseif ($bmi < 30) { $who = 'অতিরিক্ত ওজন'; }
    else { $who = 'স্থূলতা'; }
    if ($bmi < 18.5) { $asia = 'কম ওজন'; }
    elseif ($bmi < 23) { $asia = 'স্বাভাবিক'; }
    elseif ($bmi < 25) { $asia = 'ঝুঁকিতে (অতিরিক্ত ওজন)'; }
    else { $asia = 'স্থূলতা'; }
    return ['ok' => true, 'error' => '', 'bmi' => $bmi, 'who' => $who, 'asia' => $asia];
}

/** English text for each Bangla label or message the calculators return. Unknown text is shown as it is. */
function calc_en(string $bn): string {
    static $map = [
        'তারিখটি সঠিক ফরম্যাটে দিন।' => 'Please enter the date in the correct format.',
        'তারিখটি সঠিক নয়।' => 'This date is not valid.',
        'শেষ মাসিকের প্রথম দিন আজকের পরের তারিখ হতে পারে না।' => 'The first day of the last period cannot be after today.',
        'এই তারিখ দিয়ে হিসাব করা যাবে না। অনুগ্রহ করে ডাক্তারের সাথে যোগাযোগ করুন।' => 'This date cannot be used for the calculation. Please contact your doctor.',
        'ওজন ২০ থেকে ৩০০ কেজির মধ্যে দিন।' => 'Enter a weight between 20 and 300 kg.',
        'উচ্চতা ১০০ থেকে ২৫০ সেন্টিমিটারের মধ্যে দিন।' => 'Enter a height between 100 and 250 cm.',
        'কম ওজন' => 'Underweight',
        'স্বাভাবিক' => 'Normal',
        'অতিরিক্ত ওজন' => 'Overweight',
        'স্থূলতা' => 'Obese',
        'ঝুঁকিতে (অতিরিক্ত ওজন)' => 'At risk (overweight)',
        'প্রথম ত্রৈমাসিক' => 'First trimester',
        'দ্বিতীয় ত্রৈমাসিক' => 'Second trimester',
        'তৃতীয় ত্রৈমাসিক' => 'Third trimester',
    ];
    return $map[$bn] ?? $bn;
}

/** Shows the Bangla text on Bangla pages and the English text on English pages. */
function calc_t(string $bn): string { return tr($bn, calc_en($bn)); }

/** Digits: Bangla digits on Bangla pages, normal digits on English pages. */
function calc_num(int|string $n): string { return site_lang() === 'en' ? (string) $n : bn_num($n); }
