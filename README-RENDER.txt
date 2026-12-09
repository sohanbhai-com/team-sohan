Render এ callback চালানোর নিয়ম
===============================
GitHub এ নতুন রিপো বানিয়ে এই ৩টি ফাইল আপলোড করুন (কোনো ফোল্ডার লাগবে না):
  Dockerfile, callback.php, README-RENDER.txt

Render: New > Web Service > রিপো সিলেক্ট > Language = Docker
Environment Variables:
  MAIN_SITE_URL = https://yoursite.infinityfreeapp.com   (শেষে / নয়)
  WEBHOOK_KEY   = অ্যাডমিন > Settings (Payment অংশ) এ দেখানো key, বা config.php এর webhook_key
  CALLBACK_KEY  = নিজের বানানো গোপন শব্দ/সংখ্যা

ডিপ্লয় শেষে মূল সাইটের অ্যাডমিন > Settings > Auto TopUp > Callback URL এ দিন:
  https://আপনার-সার্ভিস.onrender.com/callback.php?key=আপনার_CALLBACK_KEY

টেস্ট: ব্রাউজারে ওই URL খুললে {"ok":true,"service":"callback"} আসবে।

সাবধানতা
  * Render Free প্ল্যান ১৫ মিনিট অব্যবহৃত থাকলে ঘুমিয়ে যায়; প্রথম callback আসতে ~১ মিনিট দেরি হতে পারে।
    মূল সাইট ৭ সেকেন্ড পর অর্ডার নিজে success করে দেয়, তাই অটো টপআপ আগের মতোই চলবে।
    (callback পরে এসে cancel দিলে স্ট্যাটাস cancel হবে)
  * InfinityFree মাঝে মাঝে বাইরের সার্ভার থেকে আসা রিকোয়েস্ট ব্লক করে। ব্লক হলে callback 502 দেবে।
