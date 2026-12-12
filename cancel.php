<?php
// cancel.php — পেমেন্ট বাতিল করলে এখানে ফেরে
session_start();
$_GET['trx_id'] = $_SESSION['pay_trx'] ?? '';
$_GET['r'] = 'cancel';
require __DIR__ . '/pay.php';
