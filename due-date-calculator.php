<?php
declare(strict_types=1);
require __DIR__ . '/app/bootstrap.php';
require_once __DIR__ . '/app/calculators.php';

$lmp = trim((string) ($_GET['lmp'] ?? ''));
$res = $lmp !== '' ? calc_edd($lmp, new DateTimeImmutable('today', new DateTimeZone('Asia/Dhaka'))) : null;
$tri = ['', calc_t('প্রথম ত্রৈমাসিক'), calc_t('দ্বিতীয় ত্রৈমাসিক'), calc_t('তৃতীয় ত্রৈমাসিক')];

page_start([
    'title' => tr('প্রসবের আনুমানিক তারিখ ক্যালকুলেটর', 'Due date calculator'),
    'description' => tr('শেষ মাসিকের প্রথম দিন দিয়ে প্রসবের আনুমানিক তারিখ ও গর্ভকালের সপ্তাহ হিসাব করুন। এটি শুধু আনুমানিক হিসাব।', 'Work out the estimated due date and weeks of pregnancy from the first day of your last period. This is an estimate only.'),
    'path' => '/due-date-calculator',
    'breadcrumb' => [[tr('প্রসবের তারিখ ক্যালকুলেটর', 'Due date calculator')]],
]);
$today = (new DateTimeImmutable('today', new DateTimeZone('Asia/Dhaka')))->format('Y-m-d');
?>
<section class="section"><div class="wrap">
  <h1 class="display"><?= h(tr('প্রসবের আনুমানিক তারিখ', 'Estimated due date')) ?></h1>
  <p class="lead"><?= h(tr('শেষ মাসিকের প্রথম দিন দিন। হিসাবটি নেওয়া হয় নিয়মিত ২৮ দিনের চক্রের ওপর ভিত্তি করে।', 'Enter the first day of your last period. The calculation assumes a regular 28-day cycle.')) ?></p>

  <form method="get" class="calc-form">
    <label><?= h(tr('শেষ মাসিকের প্রথম দিন', 'First day of your last period')) ?>
      <input type="date" name="lmp" required value="<?= h($lmp) ?>" max="<?= h($today) ?>">
    </label>
    <button class="btn btn-primary" type="submit"><?= h(tr('হিসাব করুন', 'Calculate')) ?></button>
  </form>

  <?php if ($res !== null && !$res['ok']): ?>
    <p class="calc-error" role="alert"><?= h(calc_t($res['error'])) ?></p>
  <?php elseif ($res !== null): ?>
    <?php
      $dueText = site_lang() === 'en'
        ? (new DateTimeImmutable($res['edd']))->format('j F Y')
        : bn_date($res['edd'] . ' 00:00:00');
    ?>
    <div class="calc-result" role="status">
      <p><?= h(tr('আনুমানিক প্রসবের তারিখ:', 'Estimated due date:')) ?> <strong><?= h($dueText) ?></strong></p>
      <p><?= h(tr('আজকের গর্ভকাল:', 'Gestational age today:')) ?> <strong><?= h(calc_num($res['weeks'])) ?> <?= h(tr('সপ্তাহ', 'weeks')) ?> <?= h(calc_num($res['days'])) ?> <?= h(tr('দিন', 'days')) ?></strong> (<?= h($tri[$res['trimester']]) ?>)</p>
    </div>
  <?php endif; ?>

  <div class="calc-note">
    <p><strong><?= h(tr('গুরুত্বপূর্ণ:', 'Important:')) ?></strong> <?= h(tr('এটি শুধু একটি আনুমানিক হিসাব। শেষ মাসিকের তারিখ মনে না থাকলে, অনিয়মিত চক্র হলে বা আল্ট্রাসাউন্ড হয়ে থাকলে ডাক্তারের দেওয়া তারিখই বেশি নির্ভরযোগ্য। এই হিসাব রোগ নির্ণয় বা চিকিৎসার বিকল্প নয়। গর্ভাবস্থায় যেকোনো সমস্যা হলে দ্রুত ডাক্তারের সাথে যোগাযোগ করুন।', 'This is an estimate only. If you do not remember your last period date, have irregular cycles, or have had an ultrasound, your doctor\'s date is more reliable. This is not a diagnosis or a substitute for treatment. If you have any problem in pregnancy, contact your doctor promptly.')) ?></p>
    <p><?= h(tr('হিসাবের তথ্য কোথাও সংরক্ষণ করা হয় না।', 'The calculation is not stored anywhere.')) ?></p>
  </div>
</div></section>
<?php page_end();
