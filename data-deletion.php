<?php
declare(strict_types=1);
require __DIR__ . '/app/bootstrap.php';
page_start([
    'title' => tr('ডেটা মুছার নির্দেশনা', 'Data Deletion Instructions'),
    'description' => tr('Facebook Page ও Messenger-এর তথ্য কীভাবে মুছে ফেলার অনুরোধ করবেন।', 'How to request deletion of data from our Facebook Page and Messenger.'),
    'path' => '/data-deletion',
    'breadcrumb' => [[ui('ডেটা মুছার নির্দেশনা'), null]],
]);
page_hero('Data deletion', tr('ডেটা মুছার নির্দেশনা', 'Data Deletion Instructions'), tr('আপনার তথ্য মুছে ফেলার অনুরোধ কীভাবে করবেন।', 'How to ask us to delete your information.'), [[ui('ডেটা মুছার নির্দেশনা'), null]]);
?>
<section class="section"><div class="wrap prose">
  <h2><?= h(tr('কোন তথ্য আমাদের কাছে থাকতে পারে', 'What information we may hold')) ?></h2>
  <ul>
    <li><?= h(tr('Facebook Page-এর কমেন্ট: কমেন্টের লেখা, আপনার Facebook নাম ও আইডি, কমেন্টের সময়।', 'Facebook Page comments: the comment text, your Facebook name and ID, and the time of the comment.')) ?></li>
    <li><?= h(tr('Messenger বার্তা: আপনার Facebook আইডি, নাম, বার্তার লেখা ও সময়।', 'Messenger messages: your Facebook ID, name, the message text and the time.')) ?></li>
    <li><?= h(tr('ওয়েবসাইটের অ্যাপয়েন্টমেন্ট বা যোগাযোগ ফর্ম: নাম, মোবাইল নম্বর, বয়স, পছন্দের তারিখ, ইমেইল ও বার্তা।', 'Appointment or contact form on the website: name, mobile number, age, preferred date, email and message.')) ?></li>
  </ul>
  <p><?= h(tr('আমরা আপনার Facebook পাসওয়ার্ড কখনো চাই না এবং সংরক্ষণ করি না।', 'We never ask for or store your Facebook password.')) ?></p>

  <h2><?= h(tr('কীভাবে অনুরোধ করবেন', 'How to make a request')) ?></h2>
  <ul>
    <li><?= h(tr('ফোনে: ', 'By phone: ')) ?><a href="<?= h(tel_link()) ?>"><?= h(setting('phone_display')) ?></a></li>
    <li><?= h(tr('যোগাযোগ পেজের মাধ্যমে: ', 'Through the contact page: ')) ?><a href="/contact"><?= h(tr('যোগাযোগ পেজ', 'contact page')) ?></a></li>
  </ul>
  <p><?= h(tr('অনুরোধে দয়া করে জানান: আপনার নাম, মোবাইল নম্বর, এবং কোন কমেন্ট বা মেসেজের বিষয়ে বলছেন। Facebook প্রোফাইলের লিংক দিলে যাচাই দ্রুত হয়। এই তথ্য শুধু আপনার অনুরোধ যাচাইয়ের কাজে ব্যবহার করা হবে।', 'In your request, please tell us your name, mobile number and which comment or message you mean. A link to your Facebook profile helps us verify the request quickly. This information is used only to verify your request.')) ?></p>

  <h2><?= h(tr('কী মুছা হবে এবং কতদিনে', 'What we delete and when')) ?></h2>
  <p><?= h(tr('অনুরোধ যাচাইয়ের পর আপনার সংশ্লিষ্ট কমেন্ট, Messenger বার্তা ও যোগাযোগের তথ্য আমাদের সিস্টেম থেকে মুছে ফেলা হবে। সাধারণত ৩০ দিনের মধ্যে কাজ শেষ করে আপনাকে জানানো হবে।', 'After we verify your request, the related comments, Messenger messages and contact details will be deleted from our systems. We usually finish within 30 days and let you know when it is done.')) ?></p>
  <p><?= h(tr('চিকিৎসা রেকর্ড সংক্রান্ত আইনি বাধ্যবাধকতা থাকলে সেই অংশ আইন অনুযায়ী সংরক্ষিত থাকতে পারে। সে ক্ষেত্রে কারণসহ আপনাকে জানানো হবে।', 'If a legal obligation to keep medical records applies, that part may be kept as the law requires. In that case we will tell you why.')) ?></p>

  <h2><?= h(tr('Facebook থেকে নিজে অ্যাক্সেস সরানো', 'Removing app access from Facebook')) ?></h2>
  <p><?= h(tr('আপনার Facebook অ্যাকাউন্টের সেটিংসে গিয়ে এই অ্যাপের অ্যাক্সেস নিজেও প্রত্যাহার করতে পারেন। Facebook-এর মেনুর নাম সময়ের সঙ্গে বদলাতে পারে, তাই তাদের সাহায্য কেন্দ্র অনুসরণ করুন।', 'You can also withdraw this app\'s access yourself in your Facebook account settings. Facebook menu names change over time, so please follow Facebook\'s Help Center.')) ?></p>

  <h2><?= h(tr('আরও জানতে', 'More information')) ?></h2>
  <p><a href="/privacy-policy"><?= h(tr('গোপনীয়তা নীতি', 'Privacy Policy')) ?></a> <?= h(tr('পড়ুন, যেখানে আমরা কোন তথ্য কেন ব্যবহার করি তা বিস্তারিত লেখা আছে।', 'explains in detail what we collect and why.')) ?></p>
</div></section>
<?php page_end();
