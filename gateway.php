<?php
// gateway.php — পেমেন্ট গেটওয়ে (Auto Pay) ও অর্ডার ডেলিভারির শেয়ার্ড ফাংশন
// index.php (বট/ওয়েবহুক) এবং pay.php (হোস্টেড চেকআউট পেজ) দুটোই এটি ব্যবহার করে।

require_once __DIR__ . '/store.php';

function gw_tg($method, $data) {
    $ch = curl_init("https://api.telegram.org/bot" . setting_get('bot_token') . "/$method");
    curl_setopt($ch, CURLOPT_POST, 1);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 20);
    $raw = curl_exec($ch);
    $err = curl_error($ch);
    curl_close($ch);
    $r = json_decode((string)$raw, true);
    if (!is_array($r) || empty($r['ok'])) {
        gw_log("telegram $method failed: " . ($err !== '' ? $err : (is_array($r) ? ($r['description'] ?? 'unknown') : 'invalid response')));
    }
    return $r;
}

// ডিফল্ট গেটওয়ে = টপআপ সাইটের গেটওয়ে (Shohoj World Pay)
define('GW_DEFAULT_URL', 'https://pay.shohojworldpay.com');

// সেটিং খালি থাকলে বর্তমান রিকোয়েস্ট থেকে সাইটের URL বের করে (ফোল্ডারসহ)
function gw_bot_url() {
    $u = rtrim(trim(setting_get('bot_url')), '/');
    if ($u !== '') return $u;
    if (!empty($_SERVER['HTTP_HOST'])) {
        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['SERVER_PORT'] ?? '') == 443)
                 || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
        $dir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/'));
        return ($https ? 'https://' : 'http://') . $_SERVER['HTTP_HOST'] . rtrim($dir === '/' ? '' : $dir, '/');
    }
    return '';
}

function gw_brand_name() {
    $b = trim(setting_get('brand_name'));
    if ($b === '') $b = trim(setting_get('bot_username'));
    if ($b === '' || $b === 'YOUR_BOT_USERNAME') $b = 'Our Store';
    return $b;
}

// গেটওয়ে API বেস। টপআপ সাইটের মতোই: Site URL + /api/payment/create
//   https://pay.example.com                    -> https://pay.example.com/api
//   https://pay.example.com/api/payment/create -> https://pay.example.com/api
// ইনস্টলারের পুরনো ভুল ডিফল্ট (nagorikpay.com/v1) বা ফাঁকা থাকলে টপআপের ডিফল্ট গেটওয়ে ধরা হয়।
function gw_base() {
    $u = trim(setting_get('nagorik_url'));
    if ($u !== '' && !preg_match('#^https?://#i', $u)) $u = 'https://' . $u;
    if ($u === '' || stripos($u, 'nagorikpay.com') !== false) $u = GW_DEFAULT_URL;
    $u = rtrim($u, '/');
    $u = preg_replace('#/payment/(create|verify)$#i', '', $u);
    $u = preg_replace('#/api$#i', '', rtrim($u, '/'));
    return rtrim($u, '/') . '/api';
}

// ফাঁকা বা প্লেসহোল্ডার কী হলে '' ফেরত দেয়
function gw_key() {
    $k = trim(setting_get('nagorik_key'));
    if ($k === '' || stripos($k, 'YOUR_') === 0) return '';
    return $k;
}

function gw_headers() {
    $k = gw_key();
    return [
        'Content-Type: application/json',
        'Accept: application/json',
        'API-KEY: ' . $k,
        'SECRET-KEY: ' . $k,
        'BRAND-KEY: ' . $k
    ];
}

function gw_log($msg) {
    @file_put_contents(DATA_DIR . '/gateway.log', '[' . date('Y-m-d H:i:s') . '] ' . $msg . "\n", FILE_APPEND | LOCK_EX);
    $f = DATA_DIR . '/gateway.log';
    if (@filesize($f) > 200000) { // ফাইল বেশি বড় হলে শেষ অংশ রাখা
        $c = @file_get_contents($f);
        if ($c !== false) @file_put_contents($f, substr($c, -100000), LOCK_EX);
    }
}

// রিটার্ন: JSON অ্যারে। ব্যর্থ হলে '_error' (মানুষের পড়ার মতো কারণ), '_http', '_raw' থাকে।
function gw_post($url, array $body) {
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
    curl_setopt($ch, CURLOPT_HTTPHEADER, gw_headers());
    curl_setopt($ch, CURLOPT_USERAGENT, 'Mozilla/5.0 (compatible; StoreBot/1.0)');
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 0);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
    curl_setopt($ch, CURLOPT_TIMEOUT, 25);
    $raw = curl_exec($ch);
    $err = curl_error($ch);
    $http = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    $res = is_string($raw) ? json_decode($raw, true) : null;
    if (!is_array($res)) {
        $snippet = is_string($raw) ? trim(preg_replace('/\s+/', ' ', strip_tags($raw))) : '';
        $why = $err !== '' ? "সংযোগ ব্যর্থ ($err)" : "গেটওয়ে JSON উত্তর দেয়নি (HTTP $http)";
        gw_log("POST $url -> $why | " . substr($snippet, 0, 200));
        return ['_invalid' => true, '_error' => $why, '_http' => $http, '_raw' => substr($snippet, 0, 300)];
    }
    $res['_http'] = $http;
    return $res;
}

// গেটওয়েতে পেমেন্ট ইনভয়েস তৈরি — টপআপের payment.php-র হুবহু রিকোয়েস্ট
function gw_create(array $order) {
    if (gw_key() === '') {
        gw_log('create: Brand Key সেট করা নেই');
        return ['ok' => false, 'error' => 'Brand Key সেট করা নেই — অ্যাডমিন > Settings-এ টপআপ সাইটের API Key বসান'];
    }
    $bot_url = gw_bot_url();
    if ($bot_url === '') return ['ok' => false, 'error' => 'System Installation URL সেট করা নেই'];

    $res = gw_post(gw_base() . '/payment/create', [
        'amount'         => (float)$order['amount'],
        'redirect_url'   => $bot_url . '/success.php',
        'success_url'    => $bot_url . '/success.php',
        'cancel_url'     => $bot_url . '/cancel.php',
        'customer_email' => 'customer@example.com'
    ]);

    $ok = isset($res['status']) && ($res['status'] === true || $res['status'] === 'true' || $res['status'] === 1 || $res['status'] === '1');
    if ($ok && !empty($res['payment_url'])) {
        $ref = $res['transaction_id'] ?? $res['invoice_id'] ?? $res['payment_id'] ?? '';
        return ['ok' => true, 'url' => $res['payment_url'], 'gw_ref' => (string)$ref];
    }
    $msg = (string)($res['message'] ?? $res['_error'] ?? 'API Connection/Response Error');
    if (!empty($res['_http']) && $res['_http'] >= 400) $msg .= ' (HTTP ' . $res['_http'] . ')';
    gw_log('create failed: ' . $msg . ' | url=' . gw_base() . '/payment/create | redirect=' . $bot_url . '/success.php');
    return ['ok' => false, 'error' => $msg];
}

// গেটওয়ে থেকে পেমেন্ট যাচাই। 'known' = false মানে গেটওয়ে verify API-র কোনো চেনা উত্তর দেয়নি
function gw_verify($gw_txn) {
    if ($gw_txn === '' || $gw_txn === null) return ['ok' => false, 'known' => false, 'amount' => null];
    $res = gw_post(gw_base() . '/payment/verify', ['transaction_id' => $gw_txn]);
    $paid = ['COMPLETED', 'SUCCESS', 'PAID'];
    $st1 = isset($res['status']) && is_string($res['status']) ? strtoupper($res['status']) : '';
    $st2 = isset($res['payment_status']) && is_string($res['payment_status']) ? strtoupper($res['payment_status']) : '';
    $known = ($st1 !== '' || $st2 !== '');
    $ok = in_array($st1, $paid, true) || in_array($st2, $paid, true);
    $amount = isset($res['amount']) && is_numeric($res['amount']) ? (float)$res['amount'] : null;
    return ['ok' => $ok, 'known' => $known, 'amount' => $amount];
}

// pending -> completed একটি লকের ভেতরে। শুধু প্রথমবার যে কল করবে সে অর্ডার ফেরত পাবে,
// তাই success পেজ, webhook ও verify বাটন একসাথে চললেও ফাইল একবারই যায়।
// একই গেটওয়ে ট্রানজেকশন দিয়ে দ্বিতীয় অর্ডার কমপ্লিট করা যায় না।
function gw_complete_order($trx_id, $gw_txn, $paid_amount = null) {
    $result = null;
    db_mutate('orders', function (&$d) use ($trx_id, $gw_txn, $paid_amount, &$result) {
        $idx = null;
        foreach ($d['rows'] as $i => $r) {
            if (isset($r['trx_id']) && $r['trx_id'] === $trx_id) { $idx = $i; }
            if ($gw_txn !== '' && ($r['gw_txn'] ?? '') === $gw_txn && $r['trx_id'] !== $trx_id) { return; } // রিপ্লে
        }
        if ($idx === null) return;
        $o = $d['rows'][$idx];
        if ($o['status'] !== 'pending') return;
        if ($paid_amount !== null && $paid_amount + 0.01 < (float)$o['amount']) return; // কম টাকা দিলে নয়
        $d['rows'][$idx]['status'] = 'completed';
        $d['rows'][$idx]['gw_txn'] = $gw_txn;
        $d['rows'][$idx]['paid_at'] = date('Y-m-d H:i:s');
        $result = $d['rows'][$idx];
    });
    return $result;
}

function gw_deliver($order) {
    $product = db_find('products', 'id', $order['product_id']);
    if (!$product) return;
    $file_url = gw_bot_url() . '/' . $product['file_path'];
    $msg = "✅ <b>সম্মানিত গ্রাহক, আপনার পেমেন্টটি সফলভাবে গ্রহণ করা হয়েছে!</b>\n\n🛍 <b>প্রোডাক্টের নাম:</b> " . htmlspecialchars($product['name']) . "\n\n<i>আপনার ফাইলটি নিচে প্রদান করা হলো। আমাদের সেবা গ্রহণ করার জন্য আপনাকে অসংখ্য ধন্যবাদ।</i>";
    gw_tg('sendMessage', ['chat_id' => $order['user_id'], 'text' => $msg, 'parse_mode' => 'HTML']);
    if (!empty($product['file_path'])) gw_tg('sendDocument', ['chat_id' => $order['user_id'], 'document' => $file_url]);
}

// যাচাই + কমপ্লিট + ডেলিভারি। রিটার্ন: 'completed' | 'already' | 'failed'
// $allow_trust = true হলে (শুধু success.php-র সেশন-ফেরত) এবং গেটওয়ের verify API কোনো চেনা উত্তর না দিলে,
// টপআপ সাইটের মতো রিডাইরেক্টকেই পেমেন্ট ধরা হয় (অ্যাডমিনে বন্ধ করা যায়)।
function gw_confirm($trx_id, $gw_txn, $allow_trust = false) {
    $order = db_find('orders', 'trx_id', $trx_id);
    if (!$order) return 'failed';
    if ($order['status'] === 'completed') return 'already';
    $v = gw_verify($gw_txn);
    $amount = $v['amount'];
    if (!$v['ok']) {
        $trust = $allow_trust && !$v['known'] && $gw_txn !== '' && !empty($order['invoiced'])
                 && setting_get('gw_trust_redirect') !== '0';
        if (!$trust) return 'failed';
        $amount = null;
    }
    $done = gw_complete_order($trx_id, (string)$gw_txn, $amount);
    if ($done) { gw_deliver($done); return 'completed'; }
    $again = db_find('orders', 'trx_id', $trx_id);
    return ($again && $again['status'] === 'completed') ? 'already' : 'failed';
}

// নতুন pending অর্ডার + চেকআউট টোকেন তৈরি; রিটার্ন [order, pay_link]
function gw_new_order($chat_id, $product, $customer_name) {
    $trx_id = uniqid('TRX_');
    $token = bin2hex(random_bytes(16));
    db_insert('orders', [
        'trx_id' => $trx_id, 'pay_token' => $token, 'customer_name' => $customer_name,
        'user_id' => (string)$chat_id, 'product_id' => (int)$product['id'],
        'amount' => $product['price'], 'method' => 'nagorikpay', 'status' => 'pending',
        'created_at' => date('Y-m-d H:i:s')
    ]);
    return [$trx_id, gw_bot_url() . '/pay.php?t=' . $token];
}


// ==========================================
// 📲 সেন্ড মানি (ম্যানুয়াল) অর্ডার — টপআপ সাইটের "Manual" পেমেন্টের মতো
// ইউজার নাম্বারে টাকা পাঠায় → নিজের নাম্বার ও TrxID দেয় → অর্ডার pending → অ্যাডমিন অ্যাপ্রুভ করলে ফাইল যায়।
// ==========================================
function gw_manual_methods() {
    return db_where('paymethods', function ($m) { return ($m['status'] ?? 1) == 1; });
}

// একই TrxID দিয়ে দ্বিতীয়বার অর্ডার করা আটকানো
function gw_trx_used($sender_trx) {
    $t = strtolower(trim($sender_trx));
    foreach (db_all('orders') as $o) {
        if (!empty($o['sender_trx']) && strtolower($o['sender_trx']) === $t && ($o['status'] ?? '') !== 'rejected') return true;
    }
    return false;
}

function gw_new_manual_order($chat_id, $product, $customer_name, $method_name, $sender_number, $sender_trx) {
    $trx_id = uniqid('MAN_');
    db_insert('orders', [
        'trx_id' => $trx_id, 'customer_name' => $customer_name,
        'user_id' => (string)$chat_id, 'product_id' => (int)$product['id'],
        'amount' => $product['price'], 'method' => 'manual', 'pay_via' => $method_name,
        'sender_number' => $sender_number, 'sender_trx' => $sender_trx,
        'status' => 'pending', 'created_at' => date('Y-m-d H:i:s')
    ]);
    return $trx_id;
}

// অ্যাডমিন অ্যাপ্রুভ: pending -> completed (একবারই) + ডেলিভারি। রিটার্ন true/false
function gw_manual_approve($trx_id) {
    $result = null;
    db_mutate('orders', function (&$d) use ($trx_id, &$result) {
        foreach ($d['rows'] as $i => $r) {
            if (($r['trx_id'] ?? '') === $trx_id && ($r['method'] ?? '') === 'manual' && $r['status'] === 'pending') {
                $d['rows'][$i]['status'] = 'completed';
                $d['rows'][$i]['paid_at'] = date('Y-m-d H:i:s');
                $result = $d['rows'][$i];
                return;
            }
        }
    });
    if ($result) { gw_deliver($result); return true; }
    return false;
}

function gw_manual_reject($trx_id) {
    $result = null;
    db_mutate('orders', function (&$d) use ($trx_id, &$result) {
        foreach ($d['rows'] as $i => $r) {
            if (($r['trx_id'] ?? '') === $trx_id && ($r['method'] ?? '') === 'manual' && $r['status'] === 'pending') {
                $d['rows'][$i]['status'] = 'rejected';
                $result = $d['rows'][$i];
                return;
            }
        }
    });
    if ($result) {
        $p = db_find('products', 'id', $result['product_id']);
        gw_tg('sendMessage', ['chat_id' => $result['user_id'], 'parse_mode' => 'HTML',
            'text' => "❌ <b>দুঃখিত, আপনার পেমেন্টটি যাচাই করা যায়নি।</b>\n\n🛍 <b>প্রোডাক্ট:</b> " . htmlspecialchars($p['name'] ?? '') .
                      "\n🔢 <b>TrxID:</b> <code>" . htmlspecialchars($result['sender_trx'] ?? '') . "</code>\n\nTrxID বা নাম্বার ভুল হয়ে থাকলে সঠিক তথ্য দিয়ে আবার অর্ডার করুন অথবা সাপোর্টে যোগাযোগ করুন।"]);
        return true;
    }
    return false;
}

// অ্যাডমিন চ্যাট আইডি সেট থাকলে নতুন ম্যানুয়াল অর্ডারের নোটিফিকেশন (অ্যাপ্রুভ/রিজেক্ট বাটনসহ)
// সব অ্যাডমিনের চ্যাট আইডি: Settings-এর admin_chat_id + Users পেজ থেকে অ্যাডমিন করা ইউজার
function gw_admin_ids() {
    $ids = [];
    $a = trim(setting_get('admin_chat_id'));
    if ($a !== '') $ids[] = $a;
    foreach (db_where('users', function ($u) { return !empty($u['is_admin']); }) as $u) $ids[] = (string)$u['telegram_id'];
    return array_values(array_unique($ids));
}
function gw_is_admin($chat_id) { return in_array((string)$chat_id, gw_admin_ids(), true); }

// অ্যাডমিনদের নতুন ম্যানুয়াল অর্ডারের নোটিফিকেশন (অ্যাপ্রুভ/রিজেক্ট বাটনসহ)
function gw_notify_admin_manual($order) {
    $ids = gw_admin_ids();
    if (!$ids) return;
    $p = db_find('products', 'id', $order['product_id']);
    $u = db_find('users', 'telegram_id', $order['user_id']);
    $who = htmlspecialchars(($u['first_name'] ?? '') . (!empty($u['username']) ? ' @' . $u['username'] : ''));
    $txt = "🔔 <b>নতুন সেন্ড মানি অর্ডার</b>\n\n👤 $who (<code>{$order['user_id']}</code>)\n🛍 " . htmlspecialchars($p['name'] ?? '') .
           "\n💰 ৳{$order['amount']} — " . htmlspecialchars($order['pay_via'] ?? '') .
           "\n📱 প্রেরকের নাম্বার: <code>" . htmlspecialchars($order['sender_number']) . "</code>\n🔢 TrxID: <code>" . htmlspecialchars($order['sender_trx']) . "</code>";
    foreach ($ids as $aid) {
        gw_tg('sendMessage', ['chat_id' => $aid, 'text' => $txt, 'parse_mode' => 'HTML', 'reply_markup' => ['inline_keyboard' => [[
            ['text' => '✅ অ্যাপ্রুভ', 'callback_data' => 'aok_' . $order['trx_id']],
            ['text' => '❌ রিজেক্ট', 'callback_data' => 'ano_' . $order['trx_id']]
        ]]]]);
    }
}

// অ্যাডমিন প্যানেলের "Test Gateway" — আসল ইনভয়েস তৈরির চেষ্টা করে কারণ দেখায় (টাকা কাটে না)
function gw_diagnose() {
    $out = [];
    $out[] = ['Gateway API', gw_base() . '/payment/create', true];
    $out[] = ['Brand Key', gw_key() === '' ? 'সেট করা নেই / প্লেসহোল্ডার' : 'সেট আছে (' . strlen(gw_key()) . ' অক্ষর)', gw_key() !== ''];
    $bu = gw_bot_url();
    $out[] = ['Site URL (redirect)', $bu !== '' ? $bu . '/success.php' : 'সেট করা নেই', $bu !== ''];
    $out[] = ['cURL', function_exists('curl_init') ? 'চালু' : 'বন্ধ — হোস্টিং-এ চালু করুন', function_exists('curl_init')];
    if (gw_key() !== '' && $bu !== '' && function_exists('curl_init')) {
        $r = gw_create(['amount' => 10]);
        $out[] = ['Invoice তৈরি (৳10 টেস্ট)', $r['ok'] ? 'সফল — গেটওয়ে ঠিকমতো কাজ করছে' : $r['error'], $r['ok']];
    }
    return $out;
}


// টোকেন/URL থেকে webhook সেট + বটের username আনা। রিটার্ন [ok(bool), বার্তা]
function gw_setup_webhook() {
    $token = trim(setting_get('bot_token'));
    $url = gw_bot_url();
    if ($token === '') return [false, 'Bot Token ফাঁকা'];
    if ($url === '') return [false, 'System Installation URL ফাঁকা'];
    $me = gw_tg('getMe', []);
    if (empty($me['ok'])) return [false, 'Bot Token ভুল — টেলিগ্রাম টোকেন নিচ্ছে না'];
    $un = $me['result']['username'] ?? '';
    $cur = trim(setting_get('bot_username'));
    if ($un !== '' && ($cur === '' || $cur === 'YOUR_BOT_USERNAME')) setting_set('bot_username', $un);
    $r = gw_tg('setWebhook', ['url' => $url . '/index.php', 'drop_pending_updates' => false, 'allowed_updates' => ['message', 'callback_query']]);
    if (empty($r['ok'])) return [false, 'Webhook সেট হয়নি: ' . ($r['description'] ?? 'unknown')];
    return [true, "Webhook সেট হয়েছে → $url/index.php (@$un)"];
}
