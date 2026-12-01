<?php
declare(strict_types=1);
require __DIR__ . '/app/bootstrap.php';
require_once __DIR__ . '/app/calculators.php';

$hasInput = isset($_GET['kg'], $_GET['cm']);
$res = null;
if ($hasInput) {
    $res = calc_bmi((float) str_replace(',', '.', (string) $_GET['kg']), (float) str_replace(',', '.', (string) $_GET['cm']));
}

page_start([
    'title' => tr('BMI ক্যালকুলেটর', 'BMI calculator'),
    'description' => tr('ওজন ও উচ্চতা দিয়ে BMI হিসাব করুন। WHO ও এশীয় মানদণ্ড অনুযায়ী ফল দেখুন। এটি সাধারণ তথ্যের জন্য।', 'Calculate your BMI from weight and height. See the result by WHO and Asian standards. For general information only.'),
    'path' => '/bmi-calculator',
    'breadcrumb' => [[tr('BMI ক্যালকুলেটর', 'BMI calculator')]],
]);
?>
<section class="section"><div class="wrap">
  <h1 class="display"><?= h(tr('BMI ক্যালকুলেটর', 'BMI calculator')) ?></h1>
  <p class="lead"><?= h(tr('ওজন (কেজি) ও উচ্চতা (সেন্টিমিটার) লিখুন।', 'Enter your weight (kg) and height (cm).')) ?></p>

  <form method="get" class="calc-form">
    <label><?= h(tr('ওজন (কেজি)', 'Weight (kg)')) ?><input type="number" name="kg" step="0.1" min="20" max="300" required value="<?= h((string) ($_GET['kg'] ?? '')) ?>"></label>
    <label><?= h(tr('উচ্চতা (সেমি)', 'Height (cm)')) ?><input type="number" name="cm" step="0.1" min="100" max="250" required value="<?= h((string) ($_GET['cm'] ?? '')) ?>"></label>
    <button class="btn btn-primary" type="submit"><?= h(tr('হিসাব করুন', 'Calculate')) ?></button>
  </form>

  <?php if ($res !== null && !$res['ok']): ?>
    <p class="calc-error" role="alert"><?= h(calc_t($res['error'])) ?></p>
  <?php elseif ($res !== null): ?>
    <div class="calc-result" role="status">
      <p><?= h(tr('আপনার BMI:', 'Your BMI:')) ?> <strong><?= h(calc_num(number_format($res['bmi'], 1, '.', ''))) ?></strong></p>
      <p><?= h(tr('WHO মানদণ্ড:', 'WHO standard:')) ?> <strong><?= h(calc_t($res['who'])) ?></strong></p>
      <p><?= h(tr('এশীয় মানদণ্ড:', 'Asian standard:')) ?> <strong><?= h(calc_t($res['asia'])) ?></strong></p>
    </div>
  <?php endif; ?>

  <div class="calc-note">
    <p><?= h(tr('BMI শুধু ওজন ও উচ্চতার অনুপাত দেখায়। পেশী, বয়স, হাড় বা গর্ভাবস্থার কারণে ফল ভিন্ন হতে পারে। বাংলাদেশসহ দক্ষিণ এশীয়দের জন্য এশীয় মানদণ্ডে কম BMI-তেও স্বাস্থ্যঝুঁকি থাকতে পারে। এই হিসাব রোগ নির্ণয় বা চিকিৎসার বিকল্প নয়।', 'BMI only shows the ratio of weight to height. Muscle, age, bone or pregnancy can change the meaning. For South Asian people, including Bangladeshis, the Asian standard can show health risk even at a lower BMI. This is not a diagnosis or a substitute for treatment.')) ?></p>
    <p><?= h(tr('হিসাবের তথ্য কোথাও সংরক্ষণ করা হয় না।', 'The calculation is not stored anywhere.')) ?></p>
  </div>
</div></section>
<?php page_end();
