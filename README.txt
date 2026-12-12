Render + GitHub গাইড (ফোল্ডার ছাড়া সব ফাইল সরাসরি রিপোতে)

GitHub এ আপলোড করুন (সব ফাইল একই লেভেলে):
Dockerfile, start.sh, index.php, admin.php, store.php, gateway.php, pay.php,
success.php, cancel.php, install.php, fix.php

Render সেটিংস:
1. New > Web Service > GitHub রিপো সিলেক্ট > Language = Docker
2. Environment > Add Variable:  Name = SAVE   Value = SOHAN
3. Disks > Add Disk:  Mount Path = /var/data   (Persistent Disk লাগবে, Starter বা তার ওপরের প্ল্যানে পাওয়া যায়)
4. Deploy শেষে https://আপনার-সার্ভিস.onrender.com/install.php খুলুন।
   Site URL এ https://আপনার-সার্ভিস.onrender.com দিন (শেষে / বা index.php নয়)।
5. ইনস্টল শেষে GitHub থেকে install.php মুছে দিন।

গুরুত্বপূর্ণ: ডেটা /var/data/SOHAN এ জমে (data, uploads, install.lock)। কোড আপডেট করলে এগুলো মোছে না।
Disk ছাড়া চালালে প্রতি ডিপ্লয়ে ডেটা মুছে যাবে।
