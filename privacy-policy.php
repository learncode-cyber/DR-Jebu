<?php
declare(strict_types=1);
require __DIR__ . '/app/bootstrap.php';
page_start(['title' => tr('গোপনীয়তা নীতি', 'Privacy Policy'), 'description' => tr('এই ওয়েবসাইট ও Facebook Page কোন তথ্য সংগ্রহ করে এবং কীভাবে ব্যবহার করে।', 'What information this website and our Facebook Page collect and how it is used.'), 'path' => '/privacy-policy', 'breadcrumb' => [[ui('গোপনীয়তা নীতি'), null]]]);
page_hero('Privacy', tr('গোপনীয়তা নীতি', 'Privacy Policy'), tr('আপনার তথ্য কীভাবে সংগ্রহ ও ব্যবহার করা হয়।', 'How your information is collected and used.'), [[ui('গোপনীয়তা নীতি'), null]]);
?>
<section class="section"><div class="wrap prose">
  <h2><?= h(tr('কোন তথ্য সংগ্রহ করা হয়', 'What information we collect')) ?></h2>
  <p><?= h(tr('অ্যাপয়েন্টমেন্ট বা যোগাযোগ ফর্ম পূরণ করলে আপনার দেওয়া নাম, মোবাইল নম্বর, বয়স, পছন্দের তারিখ, (ঐচ্ছিক) ইমেইল ও বার্তা আমাদের ডাটাবেসে সংরক্ষিত হয়। নিরাপত্তা ও স্প্যাম প্রতিরোধের জন্য আইপি ঠিকানা ও ব্রাউজারের তথ্যও রাখা হয়।', 'When you fill in the appointment or contact form, the name, mobile number, age, preferred date, email (optional) and message you give are saved in our database. For security and spam prevention, we also keep your IP address and browser information.')) ?></p>

  <h2><?= h(tr('Facebook Page ও Messenger', 'Facebook Page and Messenger')) ?></h2>
  <p><?= h(tr('আমাদের Facebook Page-এ কেউ কমেন্ট করলে বা Messenger-এ বার্তা পাঠালে তার কমেন্টের লেখা, Facebook নাম ও আইডি, বার্তার লেখা ও সময় আমাদের সিস্টেমে সংরক্ষিত হয়। এগুলো শুধু কমেন্ট ও বার্তার উত্তর দেওয়া, প্রশ্নের ধরন বোঝা এবং অ্যাপয়েন্টমেন্টে সহায়তার জন্য ব্যবহৃত হয়। Facebook থেকে আমরা শুধু সেই তথ্য নিই যা Page-এর কার্যক্রমের জন্য প্রয়োজন।', 'When someone comments on our Facebook Page or sends a message on Messenger, we store the comment text, their Facebook name and ID, the message text and the time. These are used only to reply to comments and messages, to understand the kind of questions asked, and to help with appointments. We take from Facebook only the information needed to run the Page.')) ?></p>
  <p><?= h(tr('কমেন্ট বা বার্তায় কেউ চিকিৎসা সংক্রান্ত বা জরুরি বিষয় লিখলে তা ডাক্তারের কাছে পাঠানো হয়; স্বয়ংক্রিয় উত্তর দেওয়া হয় না।', 'If a comment or message raises a medical or urgent matter, it is passed to the doctor for review; no automatic medical reply is sent.')) ?></p>

  <h2><?= h(tr('কেন ব্যবহার করা হয়', 'Why we use it')) ?></h2>
  <p><?= h(tr('তথ্য শুধুমাত্র আপনার সঙ্গে যোগাযোগ করে সিরিয়াল নিশ্চিত করা এবং সেবার মান উন্নত করার জন্য ব্যবহার করা হয়। আপনার তথ্য বিক্রি করা হয় না।', 'Your information is used only to contact you, confirm your appointment and improve our service. We do not sell your information.')) ?></p>

  <h2><?= h(tr('স্বাস্থ্য সংক্রান্ত তথ্য', 'Health information')) ?></h2>
  <p><?= h(tr('অনুগ্রহ করে ফর্মে বা কমেন্ট-মেসেজে বিস্তারিত রোগের ইতিহাস, রিপোর্ট বা সংবেদনশীল স্বাস্থ্য তথ্য লিখবেন না। এসব বিষয় সরাসরি চেম্বারে আলোচনা করা হবে।', 'Please do not write detailed medical history, reports or sensitive health information in the form, a comment or a message. We will discuss these matters directly at the chamber.')) ?></p>

  <h2><?= h(tr('অ্যানালিটিক্স ও কুকি', 'Analytics and cookies')) ?></h2>
  <p><?= h(tr('সাইটে Google Analytics চালু থাকলে পেজ ভিউ ও ফর্ম জমা দেওয়ার মতো ঘটনা পরিমাপ করা হয়, যা আপনার ব্রাউজারে কুকি রাখতে পারে। বর্তমানে Meta Pixel ও Conversions API বন্ধ আছে। ভবিষ্যতে চালু করার আগে এই নীতি হালনাগাদ করা হবে। ব্রাউজার সেটিংস থেকে আপনি কুকি বন্ধ করতে পারেন। ভিডিও চালানোর সময় YouTube-এর সেবা ব্যবহৃত হয়।', 'When Google Analytics is active, page views and events such as form submissions are measured, which may place cookies in your browser. Meta Pixel and the Conversions API are currently turned off. This policy will be updated before they are ever turned on. You can turn cookies off in your browser settings. Videos use the YouTube service when played.')) ?></p>

  <h2><?= h(tr('তথ্য মুছে ফেলা', 'Deleting your information')) ?></h2>
  <p><?= h(tr('আপনার তথ্য মুছে ফেলতে চাইলে ', 'To delete your information, follow the steps on our ')) ?><a href="/data-deletion"><?= h(tr('ডেটা মুছার নির্দেশনা', 'data deletion instructions')) ?></a><?= h(tr(' পাতায় দেওয়া ধাপগুলো অনুসরণ করুন। সংশোধনের জন্য ', ' page. To correct your information, please use the ')) ?><a href="/contact"><?= h(tr('যোগাযোগ পেজ', 'contact page')) ?></a><?= h(tr(' বা ফোনে জানান।', ' or call us.')) ?></p>

  <h2><?= h(tr('আপনার অধিকার', 'Your rights')) ?></h2>
  <p><?= h(tr('আপনি আপনার তথ্য দেখতে, সংশোধন করতে বা মুছে ফেলার অনুরোধ করতে পারেন। অনুরোধ করলে আমরা যাচাইয়ের পর সাড়া দেব।', 'You may ask to see, correct or delete your information. When you ask, we will respond after verifying your request.')) ?></p>

  <h2><?= h(tr('যোগাযোগ', 'Contact')) ?></h2>
  <p><?= h(tr('গোপনীয়তা সংক্রান্ত প্রশ্নে ফোন করুন: ', 'For privacy questions, call: ')) ?><a href="<?= h(tel_link()) ?>"><?= h(setting('phone_display')) ?></a></p>

  <p class="note"><?= h(tr('সর্বশেষ হালনাগাদ: ', 'Last updated: ')) ?><?= h(site_lang() === 'en' ? date('j F Y') : bn_date(date('Y-m-d'))) ?></p>
</div></section>
<?php page_end();
