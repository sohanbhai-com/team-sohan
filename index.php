<?php
// index.php
error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 0);
@mkdir(__DIR__ . '/data', 0755, true);
// কোনো PHP এরর/ফ্যাটাল হলে data/bot_error.log-এ জমা হবে (আগে সব লুকানো ছিল)
set_error_handler(function ($no, $str, $file, $line) {
    if (!(error_reporting() & $no)) return false;
    if (in_array($no, [E_NOTICE, E_WARNING, E_DEPRECATED, E_USER_NOTICE, E_USER_DEPRECATED], true)) return true;
    @file_put_contents(__DIR__ . '/data/bot_error.log', '[' . date('Y-m-d H:i:s') . "] $str @ " . basename($file) . ":$line\n", FILE_APPEND | LOCK_EX);
    return true;
});
register_shutdown_function(function () {
    $e = error_get_last();
    if ($e && in_array($e['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
        @file_put_contents(__DIR__ . '/data/bot_error.log', '[' . date('Y-m-d H:i:s') . '] FATAL: ' . $e['message'] . ' @ ' . basename($e['file']) . ':' . $e['line'] . "\n", FILE_APPEND | LOCK_EX);
    }
});
require_once __DIR__ . '/store.php';
require_once __DIR__ . '/gateway.php';
if (!file_exists(__DIR__ . '/install.lock')) die("System not installed.");

function get_setting($key) {
    return setting_get($key);
}

function tg($method, $data) {
    $ch = curl_init("https://api.telegram.org/bot" . trim(get_setting('bot_token')) . "/$method");
    curl_setopt($ch, CURLOPT_POST, 1);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);
    $raw = curl_exec($ch);
    $err = curl_error($ch);
    curl_close($ch);
    $res = json_decode((string)$raw, true);
    if (!is_array($res) || empty($res['ok'])) {
        // answerCallbackQuery/deleteMessage-এর স্বাভাবিক ব্যর্থতা বাদ দিয়ে বাকিগুলো লগ
        $why = $err !== '' ? "curl: $err" : (is_array($res) ? ($res['description'] ?? 'unknown') : 'no/invalid response');
        if (!in_array($method, ['answerCallbackQuery', 'deleteMessage', 'editMessageText', 'editMessageReplyMarkup', 'sendChatAction'], true)) {
            @file_put_contents(__DIR__ . '/data/bot_error.log', '[' . date('Y-m-d H:i:s') . "] tg/$method failed: $why\n", FILE_APPEND | LOCK_EX);
        }
    }
    return $res;
}

// ==========================================
// 1. পুরনো রিটার্ন লিংক (আগে তৈরি ইনভয়েসের জন্য) -> নতুন pay.php
// ==========================================
if (isset($_GET['success']) && isset($_GET['trx_id'])) {
    $q = http_build_query(['trx_id' => $_GET['trx_id'], 'r' => 'success', 'transactionId' => $_GET['transactionId'] ?? '']);
    header('Location: pay.php?' . $q); exit;
}
if (isset($_GET['cancel'])) {
    header('Location: https://t.me/' . (get_setting('bot_username') ?: '')); exit;
}

// ==========================================
// 2. WEBHOOK: BACKGROUND AUTO DELIVERY
// বডির 'status' বিশ্বাস করা হয় না — গেটওয়ের verify API দিয়ে নিশ্চিত হয়ে তবেই ডেলিভারি।
// ==========================================
if (isset($_GET['ng_webhook'])) {
    $input = json_decode(file_get_contents("php://input"), true) ?: [];
    $trx_id = $_GET['trx_id'] ?? ($input['metadata']['trx_id'] ?? null);
    $gw_txn = $input['transaction_id'] ?? $input['transactionId'] ?? $input['id'] ?? '';
    if ($trx_id) {
        $order = db_find('orders', 'trx_id', $trx_id);
        if ($order && $gw_txn === '' && !empty($order['gw_ref'])) $gw_txn = $order['gw_ref'];
        if ($order && $gw_txn !== '') gw_confirm($trx_id, (string)$gw_txn);
    }
    die('OK');
}

// ==========================================
// 3. TELEGRAM BOT CORE UPDATES
// ==========================================
$update = json_decode(file_get_contents("php://input"), true);
if (!$update) exit;

$chat_id = $update['message']['chat']['id'] ?? $update['callback_query']['message']['chat']['id'];
$text = $update['message']['text'] ?? '';
$callback = $update['callback_query']['data'] ?? '';
$from = $update['message']['from'] ?? $update['callback_query']['from'];
$message_id = $update['callback_query']['message']['message_id'] ?? null;

$bot_username = get_setting('bot_username') ?: 'OurStore';
$first_name = htmlspecialchars($from['first_name'] ?? 'User');

$user = db_find('users', 'telegram_id', $chat_id);

if (!$user) {
    $ref_db_id = null;
    $referrer_chat_id = null;
    if(strpos($text, '/start ref_') === 0) {
        $referrer_chat_id = str_replace('/start ref_', '', $text);
        $ref_user = db_find('users', 'telegram_id', $referrer_chat_id);
        if($ref_user) $ref_db_id = $ref_user['id'];
    }
    
    list($user_db_id, $is_new_user) = db_insert_unique('users', 'telegram_id', $chat_id, [
        'telegram_id' => (string)$chat_id,
        'username' => $from['username'] ?? '',
        'first_name' => $from['first_name'] ?? '',
        'coins' => 0,
        'referrer_id' => $ref_db_id,
        'created_at' => date('Y-m-d H:i:s')
    ]);
    $user = ['id' => $user_db_id, 'coins' => 0];
    if (!$is_new_user) { $user = db_find('users', 'telegram_id', $chat_id); $ref_db_id = null; }

    if ($ref_db_id && $referrer_chat_id) {
        $reward = (int)get_setting('ref_reward');
        db_update('users', function($u) use ($ref_db_id) { return $u['id'] == $ref_db_id; }, function($u) use ($reward) { return ['coins' => (int)$u['coins'] + $reward]; });
        db_insert('referrals', ['user_id' => $ref_db_id, 'referred_id' => $user_db_id, 'reward' => $reward, 'created_at' => date('Y-m-d H:i:s')]);
        $ref_msg = "🎉 <b>অভিনন্দন!</b>\nআপনার রেফারেল লিংক ব্যবহার করে <b>$first_name</b> জয়েন করেছেন। আপনি <b>$reward কয়েন</b> বোনাস অর্জন করেছেন!";
        tg('sendMessage', ['chat_id' => $referrer_chat_id, 'text' => $ref_msg, 'parse_mode' => 'HTML']);
    }
}

// MAIN MENU KEYBOARD
$reply_keyboard = ['keyboard' => [
    [['text' => '🛍 প্রোডাক্ট ব্রাউজ করুন'], ['text' => '💰 আমার ওয়ালেট']],
    [['text' => '📦 আমার অর্ডারসমূহ'], ['text' => '🎁 রেফারেল ও বোনাস']],
    [['text' => '🎧 সাপোর্ট চ্যাট']]
], 'resize_keyboard' => true, 'persistent' => true];

$menu_commands = ['🛍 প্রোডাক্ট ব্রাউজ করুন', '💰 আমার ওয়ালেট', '📦 আমার অর্ডারসমূহ', '🎁 রেফারেল ও বোনাস', '🎧 সাপোর্ট চ্যাট'];

// ---------- ইউজারের চলমান ধাপ (সেন্ড মানি: নাম্বার -> TrxID) ----------
function set_state($user_id, $state) {
    db_update('users', function ($u) use ($user_id) { return (string)$u['id'] === (string)$user_id; },
              ['state' => $state ? json_encode($state, JSON_UNESCAPED_UNICODE) : '']);
}
function bn2en($s) { return strtr((string)$s, ['০'=>'0','১'=>'1','২'=>'2','৩'=>'3','৪'=>'4','৫'=>'5','৬'=>'6','৭'=>'7','৮'=>'8','৯'=>'9']); }

$st = (!empty($user['state'])) ? json_decode($user['state'], true) : null;
if ($st && $text !== '') {
    if ($text === '/cancel' || $text === '/start' || $text === '/menu' || in_array($text, $menu_commands)) {
        set_state($user['id'], null);
        if ($text === '/cancel') {
            tg('sendMessage', ['chat_id' => $chat_id, 'text' => "❎ অর্ডার প্রক্রিয়া বাতিল করা হয়েছে।", 'reply_markup' => $reply_keyboard]);
            exit;
        }
        $st = null; // মেনুর কমান্ড স্বাভাবিকভাবে চলবে
    } else {
        $p = db_find('products', 'id', $st['pid'] ?? 0);
        if (!$p) { set_state($user['id'], null); tg('sendMessage', ['chat_id' => $chat_id, 'text' => "❌ প্রোডাক্টটি আর পাওয়া যাচ্ছে না।"]); exit; }

        if (($st['step'] ?? '') === 'wallet') {
            $num = preg_replace('/[\s\-]/', '', bn2en($text));
            $num = preg_replace('/^(\+?88)/', '', $num);
            if (!preg_match('/^01[3-9]\d{8}$/', $num)) {
                tg('sendMessage', ['chat_id' => $chat_id, 'parse_mode' => 'HTML', 'text' => "⚠️ নাম্বারটি সঠিক নয়। যে নাম্বার থেকে টাকা পাঠিয়েছেন সেই ১১ ডিজিটের নাম্বার দিন (যেমন <code>017XXXXXXXX</code>)।\n\nবাতিল করতে /cancel লিখুন।"]);
                exit;
            }
            $st['step'] = 'trx'; $st['sender'] = $num;
            set_state($user['id'], $st);
            tg('sendMessage', ['chat_id' => $chat_id, 'parse_mode' => 'HTML', 'text' => "✅ নাম্বার: <code>$num</code>\n\nএবার পেমেন্টের <b>Transaction ID (TrxID)</b> লিখে পাঠান (যেমন <code>8XHS3K2LQ9</code>)।\n\nবাতিল করতে /cancel লিখুন।"]);
            exit;
        }

        if (($st['step'] ?? '') === 'trx') {
            $trx = trim(bn2en($text));
            if (!preg_match('/^[A-Za-z0-9]{6,20}$/', $trx)) {
                tg('sendMessage', ['chat_id' => $chat_id, 'parse_mode' => 'HTML', 'text' => "⚠️ TrxID সঠিক নয়। শুধু ইংরেজি অক্ষর ও সংখ্যা (৬-২০ অক্ষর) দিন।\n\nবাতিল করতে /cancel লিখুন।"]);
                exit;
            }
            if (gw_trx_used($trx)) {
                tg('sendMessage', ['chat_id' => $chat_id, 'parse_mode' => 'HTML', 'text' => "❌ এই TrxID দিয়ে আগেই অর্ডার করা হয়েছে। সঠিক TrxID দিন।"]);
                exit;
            }
            $trx_id = gw_new_manual_order($chat_id, $p, $from['first_name'] ?? 'Customer', $st['method'] ?? 'Manual', $st['sender'] ?? '', $trx);
            set_state($user['id'], null);
            tg('sendMessage', ['chat_id' => $chat_id, 'parse_mode' => 'HTML', 'reply_markup' => $reply_keyboard,
                'text' => "🧾 <b>আপনার অর্ডার জমা হয়েছে!</b>\n\n🛍 <b>প্রোডাক্ট:</b> " . htmlspecialchars($p['name']) . "\n💰 <b>অ্যামাউন্ট:</b> ৳{$p['price']}\n📲 <b>মেথড:</b> " . htmlspecialchars($st['method'] ?? '') . "\n🔢 <b>TrxID:</b> <code>" . htmlspecialchars($trx) . "</code>\n\n⏳ <i>আমরা পেমেন্ট যাচাই করছি। কনফার্ম হলেই ফাইল এই চ্যাটে চলে আসবে।</i>"]);
            gw_notify_admin_manual(db_find('orders', 'trx_id', $trx_id));
            exit;
        }
    }
}

if ($text == '/start' || $text == '/menu') {
    $welcome = "আসসালামু আলাইকুম, <b>$first_name</b>।\n<b>@$bot_username</b>-এ আপনাকে স্বাগতম।\n\nআমাদের স্টোর থেকে আপনার প্রয়োজনীয় ডিজিটাল প্রোডাক্টগুলো খুব সহজেই ক্রয় করতে পারবেন। পেমেন্ট সম্পন্ন হওয়ার সাথে সাথেই অটোমেটিক ডেলিভারি সিস্টেমের মাধ্যমে আপনার প্রোডাক্টটি পেয়ে যাবেন।\n\nঅনুগ্রহ করে নিচের মেনু থেকে আপনার প্রয়োজনীয় অপশনটি নির্বাচন করুন অথবা সরাসরি কোনো প্রশ্ন থাকলে মেসেজ করুন:";
    tg('sendMessage', ['chat_id' => $chat_id, 'text' => $welcome, 'parse_mode' => 'HTML', 'reply_markup' => $reply_keyboard]);
    exit;
}

if ($text == '🛍 প্রোডাক্ট ব্রাউজ করুন') {
    $kb = [];
    foreach(db_where('categories', function($c) { return $c['status'] == 1; }) as $c) $kb[] = [['text' => '📁 ' . $c['name'], 'callback_data' => 'cat_'.$c['id']]];
    tg('sendMessage', ['chat_id' => $chat_id, 'text' => "<b>আমাদের ক্যাটাগরিসমূহ:</b>\nঅনুগ্রহ করে আপনার কাঙ্ক্ষিত ক্যাটাগরি নির্বাচন করুন:", 'parse_mode' => 'HTML', 'reply_markup' => ['inline_keyboard' => $kb]]);
    exit;
}

if ($text == '💰 আমার ওয়ালেট') {
    $msg = "💰 <b>আপনার ওয়ালেট প্রোফাইল</b>\n\nআপনার বর্তমান ব্যালেন্স: <b>{$user['coins']} Coins</b>\n\n<i>যেকোনো সহায়তার জন্য আমাদের সাপোর্ট সেন্টারে যোগাযোগ করতে পারেন।</i>";
    tg('sendMessage', ['chat_id' => $chat_id, 'text' => $msg, 'parse_mode' => 'HTML', 'reply_markup' => $reply_keyboard]);
    exit;
}

function ord_status($o) {
    $st = $o['status'] ?? 'pending';
    $map = ['completed' => ['✅', 'সম্পন্ন হয়েছে'], 'rejected' => ['❌', 'বাতিল (পেমেন্ট যাচাই হয়নি)'],
            'processing' => ['🔄', 'প্রসেসিং চলছে'], 'cancelled' => ['🚫', 'বাতিল করা হয়েছে'], 'refunded' => ['💸', 'রিফান্ড করা হয়েছে']];
    if (isset($map[$st])) return $map[$st];
    if (($o['method'] ?? '') == 'manual') return ['⏳', 'পেমেন্ট যাচাই চলছে'];
    return ['⏳', 'পেন্ডিং অবস্থায় আছে'];
}
function ord_via($o) {
    $m = $o['method'] ?? '';
    if ($m == 'manual') return 'সেন্ড মানি' . (!empty($o['pay_via']) ? ' (' . $o['pay_via'] . ')' : '');
    if ($m == 'coins') return 'কয়েন';
    if ($m == 'nagorikpay') return 'অটো পেমেন্ট';
    return strtoupper((string)$m);
}
function ord_date($d) { $t = strtotime((string)$d); return $t ? date('d M Y, h:i A', $t) : '—'; }

if ($text == '📦 আমার অর্ডারসমূহ') {
    $orders = array_reverse(db_where('orders', function($o) use ($chat_id) { return (string)$o['user_id'] === (string)$chat_id; }));
    if (!$orders) {
        tg('sendMessage', ['chat_id' => $chat_id, 'text' => "📦 <b>আপনার কোনো পূর্ববর্তী অর্ডার পাওয়া যায়নি।</b>", 'parse_mode' => 'HTML', 'reply_markup' => $reply_keyboard]);
        exit;
    }
    $total = count($orders);
    $chunks = array_chunk($orders, 40);
    foreach ($chunks as $ci => $chunk) {
        $kb = [];
        foreach ($chunk as $o) {
            $o_prod = db_find('products', 'id', $o['product_id']);
            $nm = $o_prod ? $o_prod['name'] : 'Unknown Product';
            list($ic, $lb) = ord_status($o);
            $t = strtotime((string)($o['created_at'] ?? ''));
            $kb[] = [['text' => $ic . ' ' . mb_substr($nm, 0, 28) . ($t ? ' • ' . date('d M', $t) : ''), 'callback_data' => 'ord_' . $o['id']]];
        }
        $head = $ci == 0 ? "📦 <b>আপনার সকল অর্ডার (মোট {$total}টি)</b>\n\nবিস্তারিত দেখতে যেকোনো অর্ডারে ট্যাপ করুন 👇" : "📦 <b>অর্ডার তালিকা (পৃষ্ঠা " . ($ci + 1) . ")</b>";
        tg('sendMessage', ['chat_id' => $chat_id, 'text' => $head, 'parse_mode' => 'HTML', 'reply_markup' => ['inline_keyboard' => $kb]]);
    }
    exit;
}

if ($text == '🎁 রেফারেল ও বোনাস') {
    $ref_link = "https://t.me/" . $bot_username . "?start=ref_" . $chat_id;
    $msg = "🎁 <b>রেফারেল ও রিওয়ার্ড প্রোগ্রাম</b>\n\nআপনার বন্ধুদের আমন্ত্রণ জানান এবং প্রতিটি সফল রেফারেলের জন্য অর্জন করুন <b>" . get_setting('ref_reward') . " কয়েন!</b>\n\n<b>আপনার ইউনিক রেফারেল লিংক:</b>\n<code>$ref_link</code>";
    tg('sendMessage', ['chat_id' => $chat_id, 'text' => $msg, 'parse_mode' => 'HTML', 'reply_markup' => $reply_keyboard]);
    exit;
}

if ($text == '🎧 সাপোর্ট চ্যাট') {
    $msg = "🎧 <b>সাপোর্ট সেন্টার</b>\n\nযেকোনো বিষয়ে সহায়তা পেতে সরাসরি এখানে আপনার মেসেজটি টাইপ করুন। আমি ইয়াসমিন, আপনার সেবায় নিয়োজিত আছি।";
    tg('sendMessage', ['chat_id' => $chat_id, 'text' => $msg, 'parse_mode' => 'HTML', 'reply_markup' => $reply_keyboard]);
    exit;
}

// ==========================================
// 4. INLINE BUTTON HANDLERS
// ==========================================
if ($callback) {
    // verify_/buyc_ নিজেই alert সহ উত্তর দেয় (Telegram একটি callback-এ একবারই answer নেয়)
    if (strpos($callback, 'verify_') !== 0 && strpos($callback, 'buyc_') !== 0) {
        tg('answerCallbackQuery', ['callback_query_id' => $update['callback_query']['id']]);
    }
    
    if (strpos($callback, 'cat_') === 0) {
        $cid = explode('_', $callback)[1];
        $kb = [];
        foreach(db_where('products', function($p) use ($cid) { return (string)$p['category_id'] === (string)$cid && $p['status'] == 1; }) as $p) $kb[] = [['text' => '📦 ' . $p['name'] . " - ৳" . $p['price'], 'callback_data' => 'prod_'.$p['id']]];
        tg('editMessageText', ['chat_id' => $chat_id, 'message_id' => $message_id, 'text' => "<b>অ্যাভেইলেবল প্রোডাক্টসমূহ:</b>\nবিস্তারিত দেখতে নির্দিষ্ট প্রোডাক্ট নির্বাচন করুন:", 'parse_mode' => 'HTML', 'reply_markup' => ['inline_keyboard' => $kb]]);
    }
    
    elseif (strpos($callback, 'prod_') === 0) {
        $pid = explode('_', $callback)[1];
        $p = db_find('products', 'id', $pid);
        if (!$p) exit;
        
        $msg = "🌟 <b>{$p['name']}</b>\n\n📝 <b>বিস্তারিত বিবরণ:</b>\n<i>" . htmlspecialchars($p['description']) . "</i>\n\n💰 <b>মূল্য:</b> ৳{$p['price']}\n🪙 <b>কয়েন মূল্য:</b> {$p['coin_price']} Coins";
        $kb = ['inline_keyboard' => [
            [['text' => '⚡ অটো পেমেন্ট (বিকাশ/নগদ)', 'callback_data' => 'buyn_'.$p['id']]],
            [['text' => '📲 সেন্ড মানি (ম্যানুয়াল)', 'callback_data' => 'buym_'.$p['id']]],
            [['text' => '🪙 কয়েন দিয়ে ক্রয় করুন', 'callback_data' => 'buyc_'.$p['id']]],
            [['text' => '🔙 ক্যাটাগরিতে ফিরে যান', 'callback_data' => 'cat_'.$p['category_id']]]
        ]];
        
        tg('deleteMessage', ['chat_id' => $chat_id, 'message_id' => $message_id]);
        if ($p['image_path']) {
            tg('sendPhoto', ['chat_id' => $chat_id, 'photo' => rtrim(get_setting('bot_url'), '/') . '/' . $p['image_path'], 'caption' => $msg, 'parse_mode' => 'HTML', 'reply_markup' => $kb]);
        } else {
            tg('sendMessage', ['chat_id' => $chat_id, 'text' => $msg, 'parse_mode' => 'HTML', 'reply_markup' => $kb]);
        }
    }
    
    // =======================================
    // 💳 অনলাইন পেমেন্ট — বটের নিজস্ব ওয়েবসাইটের চেকআউট পেজে নিয়ে যায়
    // =======================================
    elseif (strpos($callback, 'buyn_') === 0) {
        $pid = explode('_', $callback)[1];
        $p = db_find('products', 'id', $pid);
        if (!$p) exit;

        list($trx_id, $pay_link) = gw_new_order($chat_id, $p, $from['first_name'] ?? 'Customer');

        $msg = "🧾 <b>আপনার অর্ডার তৈরি হয়েছে!</b>\n\n<b>প্রোডাক্ট:</b> " . htmlspecialchars($p['name']) . "\n<b>অ্যামাউন্ট:</b> ৳{$p['price']}\n\n👇 <i>নিচের বাটনে ক্লিক করে আমাদের ওয়েবসাইটে পেমেন্ট সম্পন্ন করুন। পেমেন্ট কনফার্ম হওয়ার সাথে সাথে প্রোডাক্ট ফাইলটি এই চ্যাটে স্বয়ংক্রিয়ভাবে চলে আসবে।</i>";
        $kb = ['inline_keyboard' => [
            [['text' => '💳 পেমেন্ট করুন (Pay Now)', 'url' => $pay_link]],
            [['text' => '✅ পেমেন্ট ভেরিফাই করুন', 'callback_data' => 'verify_' . $trx_id]]
        ]];
        tg('sendMessage', ['chat_id' => $chat_id, 'text' => $msg, 'parse_mode' => 'HTML', 'reply_markup' => $kb]);
    }

    // =======================================
    // 📲 সেন্ড মানি: মেথড লিস্ট -> নাম্বার দেখানো -> নাম্বার + TrxID নেওয়া
    // =======================================
    elseif (strpos($callback, 'buym_') === 0) {
        $pid = explode('_', $callback)[1];
        $p = db_find('products', 'id', $pid);
        if (!$p) exit;
        $methods = gw_manual_methods();
        if (!$methods) {
            tg('sendMessage', ['chat_id' => $chat_id, 'text' => "⚠️ সেন্ড মানি পেমেন্ট এখন চালু নেই। অনুগ্রহ করে অটো পেমেন্ট ব্যবহার করুন।"]);
            exit;
        }
        $kb = [];
        foreach ($methods as $m) $kb[] = [['text' => '📲 ' . $m['name'], 'callback_data' => 'pm_' . $p['id'] . '_' . $m['id']]];
        tg('sendMessage', ['chat_id' => $chat_id, 'parse_mode' => 'HTML', 'text' => "📲 <b>" . htmlspecialchars($p['name']) . "</b> — ৳{$p['price']}\n\nকোন মেথডে টাকা পাঠাবেন?", 'reply_markup' => ['inline_keyboard' => $kb]]);
    }

    elseif (strpos($callback, 'pm_') === 0) {
        $parts = explode('_', $callback);
        $p = db_find('products', 'id', $parts[1] ?? 0);
        $m = db_find('paymethods', 'id', $parts[2] ?? 0);
        if (!$p || !$m) exit;
        set_state($user['id'], ['step' => 'wallet', 'pid' => (int)$p['id'], 'method' => $m['name']]);
        $note = !empty($m['note']) ? "\n\nℹ️ <i>" . htmlspecialchars($m['note']) . "</i>" : '';
        $msg = "📲 <b>" . htmlspecialchars($m['name']) . " সেন্ড মানি</b>\n\n🛍 <b>প্রোডাক্ট:</b> " . htmlspecialchars($p['name']) . "\n💰 <b>পাঠাতে হবে:</b> ৳{$p['price']}\n\n📱 <b>এই নাম্বারে সেন্ড মানি করুন:</b>\n<code>" . htmlspecialchars($m['number']) . "</code> <i>(ট্যাপ করলে কপি হবে)</i>$note\n\n✅ টাকা পাঠানো হলে, <b>যে নাম্বার থেকে পাঠিয়েছেন সেই নাম্বারটি</b> এখানে লিখে পাঠান।\n\nবাতিল করতে /cancel লিখুন।";
        tg('sendMessage', ['chat_id' => $chat_id, 'text' => $msg, 'parse_mode' => 'HTML']);
    }

    // অ্যাডমিন টেলিগ্রাম থেকেই অ্যাপ্রুভ/রিজেক্ট (admin_chat_id সেটিংয়ের চ্যাট থেকেই শুধু)
    elseif (strpos($callback, 'aok_') === 0 || strpos($callback, 'ano_') === 0) {
        if (!gw_is_admin($chat_id)) exit;
        $t = substr($callback, 4);
        $approve = strpos($callback, 'aok_') === 0;
        $done = $approve ? gw_manual_approve($t) : gw_manual_reject($t);
        $label = $done ? ($approve ? '✅ অ্যাপ্রুভ করা হয়েছে — ফাইল পাঠানো হয়েছে' : '❌ রিজেক্ট করা হয়েছে') : '⚠️ অর্ডারটি আগেই প্রসেস করা হয়েছে';
        tg('editMessageReplyMarkup', ['chat_id' => $chat_id, 'message_id' => $message_id, 'reply_markup' => ['inline_keyboard' => [[['text' => $label, 'callback_data' => 'noop']]]]]);
    }

    // =======================================
    // 📦 অর্ডারের বিস্তারিত ও ফাইল ডাউনলোড
    // =======================================
    elseif (strpos($callback, 'ord_') === 0 || strpos($callback, 'ordf_') === 0) {
        $is_file = strpos($callback, 'ordf_') === 0;
        $oid = substr($callback, $is_file ? 5 : 4);
        $o = db_find('orders', 'id', $oid);
        if (!$o || (string)$o['user_id'] !== (string)$chat_id) exit;
        $pr = db_find('products', 'id', $o['product_id']);
        if ($is_file) {
            if (($o['status'] ?? '') === 'completed' && $pr && !empty($pr['file_path'])) {
                tg('sendDocument', ['chat_id' => $chat_id, 'document' => rtrim(get_setting('bot_url'), '/') . '/' . $pr['file_path'], 'caption' => '📥 ' . $pr['name']]);
            } else {
                tg('sendMessage', ['chat_id' => $chat_id, 'text' => '⚠️ এই অর্ডারের ফাইল এখন পাওয়া যাচ্ছে না।']);
            }
            exit;
        }
        list($ic, $lb) = ord_status($o);
        $msg = "🧾 <b>অর্ডারের বিস্তারিত</b>\n\n🛍 <b>প্রোডাক্ট:</b> " . htmlspecialchars($pr['name'] ?? 'Unknown Product') .
               "\n🆔 <b>অর্ডার নং:</b> #{$o['id']}\n📌 <b>স্ট্যাটাস:</b> $ic $lb" .
               "\n💰 <b>মূল্য:</b> " . (($o['method'] ?? '') == 'coins' ? $o['amount'] . ' Coins' : '৳' . $o['amount']) .
               "\n💳 <b>পেমেন্ট মেথড:</b> " . htmlspecialchars(ord_via($o)) .
               "\n📅 <b>কেনার তারিখ:</b> " . ord_date($o['created_at'] ?? '');
        if (!empty($o['paid_at'])) $msg .= "\n✅ <b>পেমেন্ট সম্পন্ন:</b> " . ord_date($o['paid_at']);
        if (($o['method'] ?? '') == 'manual') {
            if (!empty($o['sender_number'])) $msg .= "\n📱 <b>আপনার নাম্বার:</b> " . htmlspecialchars($o['sender_number']);
            if (!empty($o['sender_trx'])) $msg .= "\n🔢 <b>TrxID:</b> <code>" . htmlspecialchars($o['sender_trx']) . "</code>";
        }
        $msg .= "\n🔖 <b>ট্রানজেকশন আইডি:</b> <code>" . htmlspecialchars($o['trx_id']) . "</code>";
        if (!empty($o['note'])) $msg .= "\n📝 <b>নোট:</b> " . htmlspecialchars($o['note']);
        $kb = [];
        if (($o['status'] ?? '') === 'completed' && $pr && !empty($pr['file_path'])) $kb[] = [['text' => '📥 ফাইল ডাউনলোড করুন', 'callback_data' => 'ordf_' . $o['id']]];
        if (($o['status'] ?? 'pending') === 'pending' && ($o['method'] ?? '') != 'manual' && ($o['method'] ?? '') != 'coins') $kb[] = [['text' => '🔄 পেমেন্ট যাচাই করুন', 'callback_data' => 'verify_' . $o['trx_id']]];
        $req = ['chat_id' => $chat_id, 'text' => $msg, 'parse_mode' => 'HTML'];
        if ($kb) $req['reply_markup'] = ['inline_keyboard' => $kb];
        tg('sendMessage', $req);
    }

    // =======================================
    // 🔍 MANUAL VERIFY BUTTON SYSTEM
    // =======================================
    elseif (strpos($callback, 'verify_') === 0) {
        $trx_id = substr($callback, strlen('verify_'));
        $order = db_find('orders', 'trx_id', $trx_id);

        // অন্যের অর্ডার যাচাই/ডেলিভারি করা যাবে না
        if (!$order || (string)$order['user_id'] !== (string)$chat_id) exit;

        // এখনো pending হলে গেটওয়েতে একবার চেক করে দেখা
        if ($order['status'] !== 'completed' && !empty($order['gw_ref'])) {
            gw_confirm($trx_id, $order['gw_ref']);   // সফল হলে নিজেই ফাইল পাঠিয়ে দেয়
            $order = db_find('orders', 'trx_id', $trx_id);
            if ($order['status'] === 'completed') {
                tg('deleteMessage', ['chat_id' => $chat_id, 'message_id' => $message_id]);
                exit;
            }
        }

        if ($order['status'] == 'completed') {
            $product = db_find('products', 'id', $order['product_id']);
            $file_url = rtrim(get_setting('bot_url'), '/') . '/' . $product['file_path'];
            $msg = "✅ <b>সম্মানিত গ্রাহক, আপনার পেমেন্টটি সফলভাবে রিসিভ হয়েছে!</b>\n\n🛍 <b>প্রোডাক্ট:</b> {$product['name']}";
            tg('deleteMessage', ['chat_id' => $chat_id, 'message_id' => $message_id]);
            tg('sendMessage', ['chat_id' => $chat_id, 'text' => $msg, 'parse_mode' => 'HTML']);
            tg('sendDocument', ['chat_id' => $chat_id, 'document' => $file_url]);
        } else {
            tg('answerCallbackQuery', [
                'callback_query_id' => $update['callback_query']['id'],
                'text' => "❌ আপনার পেমেন্ট এখনো কনফার্ম হয়নি। 'Pay Now' বাটন থেকে পেমেন্ট সম্পূর্ণ করুন — কনফার্ম হলে ফাইল নিজে থেকেই চলে আসবে।",
                'show_alert' => true
            ]);
        }
    }

    elseif (strpos($callback, 'buyc_') === 0) {
        $pid = explode('_', $callback)[1];
        $p = db_find('products', 'id', $pid);
        if (!$p) exit;
        
        // ব্যালেন্স চেক ও কয়েন কাটা একই লকে — দুইবার ট্যাপ করলেও ব্যালেন্স মাইনাসে যাবে না
        $paid = false;
        $cost = (int)$p['coin_price'];
        db_mutate('users', function (&$d) use ($user, $cost, &$paid) {
            foreach ($d['rows'] as &$r) {
                if ($r['id'] == $user['id'] && (int)$r['coins'] >= $cost) { $r['coins'] = (int)$r['coins'] - $cost; $paid = true; break; }
            }
        });
        if ($paid) {
            db_insert('orders', ['trx_id' => uniqid('C_'), 'user_id' => (string)$chat_id, 'product_id' => (int)$pid, 'amount' => $p['coin_price'], 'method' => 'coins', 'status' => 'completed', 'created_at' => date('Y-m-d H:i:s')]);
                
            $msg = "✅ <b>কয়েন পেমেন্ট সফলভাবে সম্পন্ন হয়েছে!</b>\n\n🛍 <b>প্রোডাক্ট:</b> {$p['name']}";
            tg('sendMessage', ['chat_id' => $chat_id, 'text' => $msg, 'parse_mode' => 'HTML']);
            tg('sendDocument', ['chat_id' => $chat_id, 'document' => rtrim(get_setting('bot_url'), '/') . '/' . $p['file_path']]);
        } else {
            tg('answerCallbackQuery', ['callback_query_id' => $update['callback_query']['id'], 'text' => "❌ দুঃখিত, আপনার ওয়ালেটে পর্যাপ্ত কয়েন নেই।", 'show_alert' => true]);
        }
    }
    exit;
}

// ==========================================
// 5. AI CHAT INTEGRATION (Google AI Studio / Gemini)
// ==========================================
if ($text && strpos($text, '/') !== 0 && !in_array($text, $menu_commands) && get_setting('ai_enabled') == '1') {
    // Typing Action for Wobble effect
    tg('sendChatAction', ['chat_id' => $chat_id, 'action' => 'typing']);
    
    $db_products = "";
    foreach(array_slice(db_where('products', function($p) { return $p['status'] == 1; }), 0, 30) as $p) {
        $db_products .= "ID: {$p['id']} | Product: {$p['name']} | Price: ৳{$p['price']}\n";
    }
    
    $api_key = trim(get_setting('gemini_key'));
    $model = trim(get_setting('ai_model'));
    if ($model === '' || strpos($model, '/') !== false) $model = 'gemini-2.5-flash';
    $model = preg_replace('#^models/#', '', $model);
    
    $enhanced_prompt = "You are Yesmin (ইয়াসমিন), a real human girl working as a professional customer support representative for @$bot_username. 
STRICT RULES:
1. YOU ARE NOT AN AI. You are a real human girl. Never mention AI, virtual assistant, bot, or language model.
2. Chat exactly like a polite Bengali customer support girl typing on Telegram. Use natural Bengali or Banglish. Be professional, helpful, and sweet, but NOT flirty. Address the user respectfully using 'bhaiya' or 'apni'.
3. DO NOT use ANY markdown formatting (*, **, #). Do NOT use bullet points or numbered lists.
4. Keep messages short, helpful, and natural. Occasional natural typos or lack of punctuation are encouraged to look 100% human.
5. If someone asks how to host, buy hosting, or setup hosting, reply EXACTLY with this sentence and nothing else: 'bhaiya hosting nite chaile chaihost.com theke nite paren, eta best. kivabe niben ei video ta dekhte paren: https://youtu.be/ZYL-3smG4_Q?t=69&si=3HOYpYc1GRutmvJc'
6. Sell our products to the user. Our products list:
$db_products

7. CRITICAL ACTION: If the user agrees to buy a specific product, or explicitly asks to buy a product from the list, you MUST include this exact tag anywhere in your reply: [BUY_ID_X] (replace X with the exact ID number from the product list). Example: 'ji bhaiya, ami link dicchi, ekhnei order korte parben [BUY_ID_5]'";
    
    $extra = trim(get_setting('ai_prompt'));
    if ($extra !== '') $enhanced_prompt .= "\n\nEXTRA INSTRUCTIONS:\n" . $extra;

    $req = [
        'systemInstruction' => ['parts' => [['text' => $enhanced_prompt]]],
        'contents' => [['role' => 'user', 'parts' => [['text' => $text]]]],
        'generationConfig' => ['temperature' => 0.8, 'maxOutputTokens' => 1024]
    ];
    
    $ch = curl_init("https://generativelanguage.googleapis.com/v1beta/models/" . rawurlencode($model) . ":generateContent");
    curl_setopt($ch, CURLOPT_POST, 1);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($req, JSON_UNESCAPED_UNICODE));
    curl_setopt($ch, CURLOPT_HTTPHEADER, ["x-goog-api-key: $api_key", "Content-Type: application/json"]);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);
    $raw = curl_exec($ch);
    $cerr = curl_error($ch);
    curl_close($ch);
    $res = json_decode((string)$raw, true);
    
    $reply = '';
    foreach (($res['candidates'][0]['content']['parts'] ?? []) as $part) $reply .= $part['text'] ?? '';
    $reply = trim($reply);
    if ($reply === '') {
        @file_put_contents(__DIR__ . '/data/bot_error.log', '[' . date('Y-m-d H:i:s') . '] gemini failed: ' . ($cerr ?: ($res['error']['message'] ?? 'empty reply')) . "\n", FILE_APPEND | LOCK_EX);
        $reply = "bhaiya ektu pore sms den, net ektu prb korche amr ekhne";
    }
    $reply = str_replace(['**', '*'], '', $reply);
    
    // Command parser for auto product buy option
    if (preg_match('/\[BUY_ID_(\d+)\]/', $reply, $matches)) {
        $pid = $matches[1];
        $reply = trim(str_replace($matches[0], '', $reply));
        
        if (!empty($reply)) {
            tg('sendMessage', ['chat_id' => $chat_id, 'text' => $reply]);
        }
        
        $p = db_find('products', 'id', $pid);
        
        if ($p) {
            $msg = "🌟 <b>{$p['name']}</b>\n\n📝 <b>বিস্তারিত বিবরণ:</b>\n<i>" . htmlspecialchars($p['description']) . "</i>\n\n💰 <b>মূল্য:</b> ৳{$p['price']}\n🪙 <b>কয়েন মূল্য:</b> {$p['coin_price']} Coins";
            $kb = ['inline_keyboard' => [
                [['text' => '⚡ অটো পেমেন্ট (বিকাশ/নগদ)', 'callback_data' => 'buyn_'.$p['id']]],
            [['text' => '📲 সেন্ড মানি (ম্যানুয়াল)', 'callback_data' => 'buym_'.$p['id']]],
                [['text' => '🪙 কয়েন দিয়ে ক্রয় করুন', 'callback_data' => 'buyc_'.$p['id']]]
            ]];
            if ($p['image_path']) {
                tg('sendPhoto', ['chat_id' => $chat_id, 'photo' => rtrim(get_setting('bot_url'), '/') . '/' . $p['image_path'], 'caption' => $msg, 'parse_mode' => 'HTML', 'reply_markup' => $kb]);
            } else {
                tg('sendMessage', ['chat_id' => $chat_id, 'text' => $msg, 'parse_mode' => 'HTML', 'reply_markup' => $kb]);
            }
        }
    } else {
        tg('sendMessage', ['chat_id' => $chat_id, 'text' => $reply]);
    }
}
?>
