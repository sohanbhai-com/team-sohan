ডাটাবেস-ছাড়া ইনস্টলেশন
1. সব ফাইল হোস্টিংয়ের একটি ফোল্ডারে আপলোড করুন (PHP 7.4+ ও cURL লাগবে)।
2. ফোল্ডারটি রাইটেবল রাখুন (755 বা 775), যাতে data/ ও uploads/ তৈরি হতে পারে।
3. ব্রাউজারে install.php খুলুন → অ্যাডমিন ইউজার/পাসওয়ার্ড, বট টোকেন ও সাইটের URL দিন।
4. ইনস্টল শেষে install.php মুছে ফেলুন। সমস্যা হলে fix.php চালান।
ডেটা থাকবে data/ ফোল্ডারে (JSON)। এই ফোল্ডারটি নিয়মিত ব্যাকআপ নিন।

আপডেট: হোস্টেড চেকআউট (pay.php)
1. নতুন ফাইল gateway.php ও pay.php আপলোড করুন; index.php, admin.php আগের ফাইলের ওপর বসান (data/ ফোল্ডার ছোঁবেন না)।
2. Admin → Settings → Auto Payment Gateway এ Brand Name, Gateway Link (Site URL) ও Brand Key দিন
   (টপআপ সাইটের Settings-এর একই মান)।
3. ইউজার "বিকাশ/নগদ দিয়ে ক্রয়" চাপলে ইনলাইন "পেমেন্ট করুন" বাটন আসে → আপনার সাইটের pay.php খোলে →
   পেমেন্ট শেষে অটো যাচাই হয়ে ফাইল টেলিগ্রামে চলে যায়।
নতুন ফাইল: success.php, cancel.php (টপআপের মতো — গেটওয়ে এখানে ফেরত পাঠায়)।
Gateway Link-এ শুধু ডোমেইন দিন (যেমন https://pay.example.com); বট নিজে /api/payment/create যোগ করে।


==============================
আপডেট ৩: সেন্ড মানি + গেটওয়ে ফিক্স
==============================
কী বদলেছে (এই ফাইলগুলো ওভাররাইট করুন; data/ ও uploads/ ছোঁবেন না):
  gateway.php, index.php, admin.php, pay.php, success.php, install.php

১) "পেমেন্ট গেটওয়েতে সমস্যা" ফিক্স
   - ইনস্টলারের ভুল ডিফল্ট (api.nagorikpay.com/v1 + YOUR_NAGORIK_KEY) বাদ। এখন ফাঁকা/ভুল থাকলে টপআপের গেটওয়ে
     (https://pay.shohojworldpay.com) ধরা হয়।
   - Admin → Settings → Auto Payment Gateway:
       Gateway Link = টপআপ সাইটের Site URL (ফাঁকা রাখলেও চলবে) | Brand Key = টপআপের API Key (সেই একই কী)
       System Installation URL = বটের ফোল্ডারের পূর্ণ লিংক (https://yourdomain.com/botfolder)
   - Settings পেজে "Test Gateway" বাটন: কোন ধাপে সমস্যা (কী, URL, cURL, গেটওয়ের উত্তর) সরাসরি দেখায়।
   - গেটওয়ের আসল এররের কারণ data/gateway.log-এ জমা হয় ও Settings-এ দেখা যায়।
   - গেটওয়েতে আপনার ডোমেইন অ্যাপ্রুভড থাকতে হবে (বটের সাইটের ডোমেইনও)।

২) সেন্ড মানি (ম্যানুয়াল) অর্ডার — টপআপের মতো
   - Admin → Payment Methods এ bKash/Nagad নাম্বার যোগ করুন।
   - ইউজার: প্রোডাক্ট → "📲 সেন্ড মানি" → মেথড বাছাই → নাম্বারে টাকা পাঠায় → নিজের নাম্বার ও TrxID লেখে → অর্ডার pending।
   - অ্যাডমিন: Orders পেজে Approve/Reject চাপলে (অথবা Settings-এ Admin Chat ID দিলে টেলিগ্রামেই বাটন আসে)
     Approve করলে ফাইল অটো ইউজারের চ্যাটে যায়। একই TrxID দুইবার ব্যবহার করা যায় না।
   - অটো পেমেন্টের বাটন আগের মতোই আছে ("⚡ অটো পেমেন্ট")।
