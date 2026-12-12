<?php
// pay.php — বটের নিজস্ব ওয়েবসাইটে হোস্টেড চেকআউট পেজ
//   pay.php?t=TOKEN                       -> চেকআউট পেজ (ইনলাইন বাটন এখানে নিয়ে আসে)
//   POST pay.php?t=TOKEN (go=1)           -> গেটওয়েতে ইনভয়েস তৈরি করে পেমেন্ট পেজে পাঠায়
//   pay.php?trx_id=..&r=success|cancel    -> পেমেন্টের পর ফেরার পেজ (যাচাই + অটো ডেলিভারি)
error_reporting(0);
if (session_status() === PHP_SESSION_NONE) session_start();
require_once __DIR__ . '/gateway.php';
if (!file_exists(__DIR__ . '/install.lock')) die('System not installed.');

function e($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

function page($title, $icon, $color, $heading, $body_html) {
    $brand = e(gw_brand_name());
    $bot = trim(setting_get('bot_username'));
    $tg = $bot !== '' ? 'https://t.me/' . e($bot) : '#';
    echo "<!DOCTYPE html><html lang='bn'><head><meta charset='UTF-8'><meta name='viewport' content='width=device-width, initial-scale=1.0'><title>" . e($title) . " | $brand</title>
<style>
*{box-sizing:border-box}
body{margin:0;min-height:100vh;background:#0f172a;color:#fff;font-family:'Segoe UI',system-ui,sans-serif;display:flex;align-items:center;justify-content:center;padding:16px}
.card{background:rgba(255,255,255,.04);backdrop-filter:blur(16px);border:1px solid rgba(255,255,255,.08);border-radius:20px;padding:32px 26px;text-align:center;max-width:420px;width:100%;box-shadow:0 10px 40px {$color}33}
.brand{font-size:13px;letter-spacing:1.5px;text-transform:uppercase;color:#94a3b8;margin-bottom:18px}
.icon{font-size:56px;margin-bottom:10px}
h1{color:$color;font-size:22px;margin:0 0 10px;font-weight:600}
p{color:#94a3b8;font-size:14.5px;line-height:1.65;margin:0 0 20px}
.row{display:flex;justify-content:space-between;padding:10px 0;border-bottom:1px solid rgba(255,255,255,.06);font-size:14px;text-align:left}
.row span:first-child{color:#94a3b8}
.amount{font-size:34px;font-weight:700;color:#fff;margin:6px 0 16px}
img.p{width:100%;max-height:170px;object-fit:cover;border-radius:12px;margin-bottom:16px}
.btn{display:block;width:100%;padding:14px 20px;border:0;border-radius:50px;background:linear-gradient(135deg,#00e676,#00b0ff);color:#000;font-weight:700;font-size:16px;text-decoration:none;cursor:pointer;margin-top:14px}
.btn.alt{background:rgba(255,255,255,.08);color:#fff}
.note{font-size:12px;color:#64748b;margin-top:16px}
</style></head><body><div class='card'><div class='brand'>$brand</div><div class='icon'>$icon</div><h1>" . e($heading) . "</h1>
$body_html
<a class='btn alt' href='$tg'>টেলিগ্রাম বটে ফিরে যান</a></div></body></html>";
}

function done_page($ok_state, $order) {
    if ($ok_state === 'completed' || $ok_state === 'already') {
        page('Payment Successful', '✅', '#00e676', 'পেমেন্ট সফল হয়েছে!',
            "<p>আপনার প্রোডাক্ট ফাইলটি টেলিগ্রাম বটে পাঠানো হয়েছে। টেলিগ্রাম খুলে চ্যাট দেখুন।</p>");
    } else {
        $retry = !empty($order['pay_token']) ? "<a class='btn' href='pay.php?t=" . e($order['pay_token']) . "'>আবার পেমেন্ট পেজে যান</a>" : '';
        page('Payment Pending', '⏳', '#ffb300', 'পেমেন্ট এখনো কনফার্ম হয়নি',
            "<p>পেমেন্ট সম্পন্ন করে থাকলে কয়েক সেকেন্ড পর পেজটি রিফ্রেশ করুন। কনফার্ম হলেই ফাইল অটো পাঠানো হবে।</p>
             <a class='btn' href='javascript:location.reload()'>🔄 আবার চেক করুন</a>$retry");
    }
}

// ---------- পেমেন্টের পর ফেরা ----------
if (isset($_GET['trx_id']) && isset($_GET['r'])) {
    $trx = (string)$_GET['trx_id'];
    $order = db_find('orders', 'trx_id', $trx);
    if (!$order) { page('Not Found', '❓', '#ff5500', 'অর্ডার পাওয়া যায়নি', '<p>লিংকটি ঠিক নয়।</p>'); exit; }

    if ($_GET['r'] === 'cancel') {
        page('Payment Cancelled', '⚠️', '#ff5500', 'পেমেন্ট বাতিল করা হয়েছে',
            "<p>আপনি পেমেন্ট প্রক্রিয়াটি বাতিল করেছেন। কোনো টাকা কাটা হয়নি।</p>" .
            (!empty($order['pay_token']) ? "<a class='btn' href='pay.php?t=" . e($order['pay_token']) . "'>আবার চেষ্টা করুন</a>" : ''));
        exit;
    }

    $state = 'failed';
    if ($order['status'] === 'completed') {
        $state = 'already';
    } else {
        $cands = [];
        foreach (['transactionId', 'transaction_id', 'trx_id_gw', 'payment_id', 'invoice_id', 'id'] as $k) {
            if (!empty($_GET[$k])) $cands[] = (string)$_GET[$k];
        }
        if (!empty($order['gw_ref'])) $cands[] = (string)$order['gw_ref'];
        foreach (array_unique($cands) as $c) {
            $state = gw_confirm($trx, $c, defined('SESSION_RETURN'));
            if ($state !== 'failed') break;
        }
    }
    done_page($state, $order);
    exit;
}

// ---------- চেকআউট পেজ ----------
$token = (string)($_GET['t'] ?? '');
$order = $token !== '' ? db_find('orders', 'pay_token', $token) : null;
if (!$order) { page('Invalid Link', '❓', '#ff5500', 'লিংকটি সঠিক নয়', '<p>অনুগ্রহ করে টেলিগ্রাম বট থেকে নতুন করে ক্রয় করুন।</p>'); exit; }

if ($order['status'] === 'completed') { done_page('already', $order); exit; }

$product = db_find('products', 'id', $order['product_id']);
if (!$product) { page('Not Found', '❓', '#ff5500', 'প্রোডাক্ট পাওয়া যায়নি', '<p>প্রোডাক্টটি আর পাওয়া যাচ্ছে না।</p>'); exit; }

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['go'])) {
    $r = gw_create($order);
    if ($r['ok']) {
        $upd = ['invoiced' => 1];
        if ($r['gw_ref'] !== '') $upd['gw_ref'] = $r['gw_ref'];
        db_update('orders', function ($o) use ($order) { return $o['trx_id'] === $order['trx_id']; }, $upd);
        $_SESSION['pay_trx'] = $order['trx_id'];
        @setcookie('pay_trx', $order['trx_id'], time() + 86400, '/', '', false, true);
        header('Location: ' . $r['url']);
        exit;
    }
    page('Gateway Error', '❌', '#ff0055', 'পেমেন্ট গেটওয়েতে সমস্যা',
        '<p>সাময়িক সমস্যা হয়েছে, একটু পরে আবার চেষ্টা করুন।<br><small>' . e($r['error']) . '</small></p>' .
        "<a class='btn' href='pay.php?t=" . e($token) . "'>আবার চেষ্টা করুন</a>");
    exit;
}

$cur = '৳';
$img = !empty($product['image_path']) ? "<img class='p' src='" . e(gw_bot_url() . '/' . $product['image_path']) . "' alt=''>" : '';
page('Checkout', '🛒', '#00e676', 'চেকআউট',
    $img .
    "<div class='amount'>$cur" . e($order['amount']) . "</div>
     <div class='row'><span>প্রোডাক্ট</span><span>" . e($product['name']) . "</span></div>
     <div class='row'><span>অর্ডার আইডি</span><span>" . e($order['trx_id']) . "</span></div>
     <form method='POST'><input type='hidden' name='go' value='1'>
       <button class='btn' type='submit'>🔒 পেমেন্ট করুন</button></form>
     <div class='note'>পেমেন্ট কনফার্ম হলে ফাইল অটোমেটিক টেলিগ্রামে চলে যাবে।</div>");
