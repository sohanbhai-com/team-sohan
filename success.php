<?php
// success.php — গেটওয়ে থেকে ফেরার পেজ (টপআপের success.php-র মতো)
// অর্ডার চেনার ক্রম: সেশন -> কুকি -> গেটওয়ের পাঠানো transaction id ও অর্ডারের gw_ref মিলিয়ে।
// (টেলিগ্রামের ইন-অ্যাপ ব্রাউজারে সেশন হারিয়ে গেলেও যাতে অর্ডার পাওয়া যায়)
session_start();
define('SESSION_RETURN', true);
require_once __DIR__ . '/store.php';

$trx = $_SESSION['pay_trx'] ?? ($_COOKIE['pay_trx'] ?? '');
if ($trx === '' || !db_find('orders', 'trx_id', $trx)) {
    $trx = '';
    foreach (['transactionId', 'transaction_id', 'trx_id_gw', 'payment_id', 'invoice_id', 'id'] as $k) {
        if (!empty($_GET[$k])) {
            $o = db_find('orders', 'gw_ref', (string)$_GET[$k]);
            if ($o) { $trx = $o['trx_id']; break; }
        }
    }
}
$_GET['trx_id'] = $trx;
$_GET['r'] = 'success';
require __DIR__ . '/pay.php';
