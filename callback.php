<?php
/*
 * callback.php — Render এ চলে। Auto TopUp প্রোভাইডারের callback নেয়, স্ট্যাটাস ঠিক করে
 * মূল সাইটে (InfinityFree) পাঠিয়ে দেয়, সেখানে অর্ডারের স্ট্যাটাস আপডেট হয়।
 *
 * Render > Environment এ এই ৩টি দিন:
 *   MAIN_SITE_URL  মূল সাইটের URL, যেমন https://yoursite.infinityfreeapp.com   (শেষে / দেবেন না)
 *   WEBHOOK_KEY    মূল সাইটের অ্যাডমিন > Settings এ দেখানো webhook key (বা config.php এর webhook_key)
 *   CALLBACK_KEY   যেকোনো গোপন শব্দ/সংখ্যা (বাইরের কেউ যেন callback বানিয়ে ফেলতে না পারে)
 *
 * অ্যাডমিন প্যানেলের Callback URL ঘরে বসান:
 *   https://আপনার-render-সাইট.onrender.com/callback.php?key=<CALLBACK_KEY>
 *
 * প্রোভাইডার orderid + status পাঠালে স্ট্যাটাস হয়: success / pending / processing / cancel
 */
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function out($code, $data) { http_response_code($code); echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); exit; }
function pick($src, $keys) {
    foreach ($keys as $k) if (isset($src[$k]) && is_scalar($src[$k]) && trim((string)$src[$k]) !== '') return trim((string)$src[$k]);
    return '';
}
function map_status($raw) {
    $s = preg_replace('/[\s\-]+/', '_', strtolower(trim((string)$raw)));
    $map = array(
        'success'    => array('success', 'successful', 'succeeded', 'complete', 'completed', 'done', 'delivered', 'paid', 'ok'),
        'cancel'     => array('cancel', 'cancelled', 'canceled', 'failed', 'fail', 'failure', 'rejected', 'reject', 'refunded', 'refund', 'error', 'expired'),
        'processing' => array('processing', 'process', 'in_process', 'in_progress', 'inprogress', 'running', 'started', 'working'),
        'pending'    => array('pending', 'waiting', 'queued', 'queue', 'hold', 'on_hold', 'created', 'new'),
    );
    foreach ($map as $to => $words) if (in_array($s, $words, true)) return $to;
    return null;
}

$mainUrl = rtrim((string)getenv('MAIN_SITE_URL'), '/');
$wkey    = (string)getenv('WEBHOOK_KEY');
$ckey    = (string)getenv('CALLBACK_KEY');
if ($mainUrl === '' || $wkey === '' || !preg_match('#^https?://#i', $mainUrl))
    out(500, array('error' => 'MAIN_SITE_URL / WEBHOOK_KEY not set on Render.', 'code' => 'config'));

$method = isset($_SERVER['REQUEST_METHOD']) ? $_SERVER['REQUEST_METHOD'] : 'GET';
if ($method !== 'GET' && $method !== 'POST') out(405, array('error' => 'Method not allowed.', 'code' => 'method'));

$in = $_GET;
if ($method === 'POST') {
    $in = array_merge($in, $_POST);
    $raw = file_get_contents('php://input');
    if ($raw !== '' && $raw !== false) {
        $j = json_decode($raw, true);
        if (is_array($j)) $in = array_merge($in, $j);
        else if (!count($_POST)) { parse_str($raw, $f); if (is_array($f)) $in = array_merge($in, $f); }
    }
}

/* কী যাচাই */
if ($ckey !== '') {
    $k = !empty($_SERVER['HTTP_X_CALLBACK_KEY']) ? $_SERVER['HTTP_X_CALLBACK_KEY'] : pick($in, array('key', 'token'));
    if (!hash_equals(hash('sha256', $ckey), hash('sha256', (string)$k))) out(401, array('error' => 'Invalid key.', 'code' => 'auth'));
}

$oid = pick($in, array('orderid', 'order_id', 'orderId', 'order', 'id'));
$raw_status = pick($in, array('status', 'order_status', 'orderStatus', 'state'));
if ($oid === '' && $raw_status === '' && $method === 'GET') out(200, array('ok' => true, 'service' => 'callback'));   // health check / টেস্ট
if ($oid === '' || strlen($oid) > 40) out(400, array('error' => 'orderid is required.', 'code' => 'invalid'));
$status = map_status($raw_status);
if ($status === null) { error_log('callback: unknown status "' . $raw_status . '" order ' . $oid); out(400, array('error' => 'Unknown status.', 'code' => 'invalid')); }

/* মূল সাইটে পাঠানো — ?i=1 InfinityFree এর বট-প্রটেকশন (JS চ্যালেঞ্জ) এড়াতে লাগে */
$url  = $mainUrl . '/api/webhook/autotopup?i=1';
$body = json_encode(array('orderid' => $oid, 'status' => $status));
$ch = curl_init($url);
curl_setopt_array($ch, array(
    CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body, CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT => 25, CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 3,
    CURLOPT_USERAGENT => 'Mozilla/5.0 (compatible; TopUpCallback/1.0)',
    CURLOPT_HTTPHEADER => array('Content-Type: application/json', 'Accept: application/json', 'x-webhook-key: ' . $wkey),
));
$res = curl_exec($ch);
$http = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
$err = curl_error($ch);
curl_close($ch);

$j = ($res === false) ? null : json_decode($res, true);
if ($res === false || !is_array($j)) {
    error_log('callback: main site unreachable/blocked (' . $http . ') ' . $err . ' ' . substr((string)$res, 0, 200));
    out(502, array('error' => 'Main site did not answer with JSON (blocked or down).', 'code' => 'upstream', 'http' => $http));
}
if ($http >= 200 && $http < 300 && !empty($j['ok'])) out(200, array('ok' => true, 'orderid' => $oid, 'status' => $status));
out($http >= 400 ? $http : 502, array('error' => isset($j['error']) ? $j['error'] : 'Main site rejected the callback.', 'code' => isset($j['code']) ? $j['code'] : 'upstream'));
