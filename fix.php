<?php
// fix.php
error_reporting(E_ALL);
ini_set('display_errors', 1);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>System Diagnostics & Auto-Fix</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <style>
        body { background-color: #f4f6f9; font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; padding-top: 40px; }
        .card { border-radius: 12px; border: 1px solid #dee2e6; box-shadow: 0 4px 6px rgba(0,0,0,0.05); }
        .log-item { padding: 12px 20px; border-bottom: 1px solid #eef0f2; display: flex; align-items: center; justify-content: space-between; }
        .log-item:last-child { border-bottom: none; }
        .icon-status { width: 32px; height: 32px; display: flex; align-items: center; justify-content: center; border-radius: 50%; font-size: 1.2rem; }
    </style>
</head>
<body>

<div class="container" style="max-width: 800px;">
    <div class="text-center mb-4">
        <i class="bi bi-tools text-primary" style="font-size: 3rem;"></i>
        <h3 class="fw-bold text-dark mt-2">System Diagnostics & Auto-Fix</h3>
        <p class="text-muted">Analyzing environment and resolving silent webhook failures...</p>
    </div>

    <div class="card bg-white mb-4">
        <div class="card-body p-0">
<?php
function logResult($title, $status, $msg, $isSuccess = true) {
    $bg = $isSuccess ? 'bg-success text-white' : 'bg-danger text-white';
    $icon = $isSuccess ? 'bi-check-lg' : 'bi-x-lg';
    $badge = $isSuccess ? 'success' : 'danger';
    echo "<div class='log-item'>
            <div>
                <div class='fw-bold text-dark'>{$title}</div>
                <div class='small text-muted mt-1'>{$msg}</div>
            </div>
            <div class='d-flex align-items-center'>
                <span class='badge bg-{$badge} me-3'>{$status}</span>
                <div class='icon-status {$bg}'><i class='bi {$icon}'></i></div>
            </div>
          </div>";
}

// 1. CHECK INSTALLATION
require_once __DIR__ . '/store.php';
require_once __DIR__ . '/gateway.php';
if (!file_exists(__DIR__ . '/install.lock')) {
    logResult("Installation", "MISSING", "install.lock পাওয়া যায়নি। প্রথমে install.php চালান।", false);
    die("</div></div></div></body></html>");
}
logResult("Installation", "OK", "System is installed.");

// 2. CHECK DATA STORAGE (no database)
db_init();
$probe = DATA_DIR . '/.write_test';
if (!is_dir(DATA_DIR) || @file_put_contents($probe, 'ok') === false) {
    logResult("Data Folder", "NOT WRITABLE", "data/ ফোল্ডারে লেখা যাচ্ছে না। পারমিশন 755/775 করুন।", false);
    die("</div></div></div></body></html>");
}
@unlink($probe);
logResult("Data Folder", "OK", "data/ ফোল্ডার লেখার উপযোগী। ডাটাবেস লাগছে না।");

// 3. AUTO-FIX SETTINGS (Spaces & Slashes)
$token = trim(setting_get('bot_token'));
$url = gw_bot_url(); // ফাঁকা থাকলে বর্তমান ডোমেইন/ফোল্ডার থেকে নেয়
setting_set('bot_token', $token);
setting_set('bot_url', $url);
logResult("Data Sanitization", "FIXED", "Removed accidental spaces from Token and trailing slashes from URL.");

// 4. CHECK cURL
if (!function_exists('curl_init')) {
    logResult("cURL Extension", "MISSING", "cURL is disabled. Contact your hosting provider.", false);
    die("</div></div></div></body></html>");
}
logResult("cURL Extension", "OK", "cURL is enabled and functioning.");

// 5. TEST BOT TOKEN (getMe)
$ch = curl_init("https://api.telegram.org/bot{$token}/getMe");
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
$getMe = json_decode(curl_exec($ch), true);
curl_close($ch);

if (!$getMe || !$getMe['ok']) {
    logResult("Bot Token Check", "INVALID", "Telegram rejected your bot token. Update it in the admin panel.", false);
    die("</div></div></div></body></html>");
}


logResult("Bot Authentication", "OK", "Token is valid. Logged in as: @{$getMe['result']['username']}");
$cu = trim(setting_get('bot_username'));
if ($cu === '' || $cu === 'YOUR_BOT_USERNAME') { setting_set('bot_username', $getMe['result']['username']); logResult("Bot Username", "FIXED", "bot_username সেট হয়েছে: @{$getMe['result']['username']}"); }
foreach (['bot_error.log' => 'Bot Error Log', 'gateway.log' => 'Gateway Log'] as $lf => $lt) {
    $lp = DATA_DIR . '/' . $lf;
    if (is_file($lp) && filesize($lp) > 0) { logResult($lt, "HAS ENTRIES", "<pre class='small mb-0' style='white-space:pre-wrap'>" . htmlspecialchars(substr(file_get_contents($lp), -1500)) . "</pre>", false); }
}

// 6. FORCE WEBHOOK RESET & CLEAR PENDING
// This fixes the issue where the bot is completely silent because it's stuck or pointing to the wrong file
$target_webhook = $url . '/index.php';
$ch = curl_init("https://api.telegram.org/bot{$token}/setWebhook");
curl_setopt($ch, CURLOPT_POST, 1);
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode([
    'url' => $target_webhook,
    'drop_pending_updates' => true, // Clears stuck messages queue
    'allowed_updates' => ['message', 'callback_query']
]));
curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
$setWebhook = json_decode(curl_exec($ch), true);
curl_close($ch);

if ($setWebhook && $setWebhook['ok']) {
    logResult("Webhook Registration", "FORCED OK", "Webhook actively forced to: <code>{$target_webhook}</code>. Cleared stuck queue.");
} else {
    logResult("Webhook Registration", "FAILED", "Failed to set webhook. " . ($setWebhook['description'] ?? 'Unknown Error'), false);
}

// 7. CHECK WEBHOOK HEALTH
$ch = curl_init("https://api.telegram.org/bot{$token}/getWebhookInfo");
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
$res = json_decode(curl_exec($ch), true);
curl_close($ch);

if ($res && $res['ok']) {
    if (isset($res['result']['last_error_message'])) {
        $err = $res['result']['last_error_message'];
        logResult("Telegram Communication", "BLOCKED", "Telegram hit an error trying to reach you: <b>{$err}</b>", false);
        
        echo "<div class='p-3 bg-danger bg-opacity-10 text-danger border-top'>";
        echo "<i class='bi bi-exclamation-triangle-fill me-2'></i><b>How to fix the blocking issue:</b><br>";
        if (strpos($err, '403') !== false || strpos($err, 'Forbidden') !== false) {
            echo "<ul class='mb-0 mt-2'><li>Your Hosting or Cloudflare is blocking Telegram.</li><li>If using Cloudflare: Go to Security -> Settings -> Turn OFF 'Bot Fight Mode'.</li><li>If using cPanel/Host: Ask support to whitelist Telegram Webhook IP addresses.</li></ul>";
        } elseif (strpos($err, 'SSL') !== false || strpos($err, 'TLS') !== false) {
            echo "<ul class='mb-0 mt-2'><li>Your SSL certificate is missing, self-signed, or invalid.</li><li>Install a valid Let's Encrypt SSL certificate via your hosting panel.</li></ul>";
        } elseif (strpos($err, '404') !== false) {
            echo "<ul class='mb-0 mt-2'><li>Telegram cannot find <b>index.php</b> at the specified URL.</li><li>Check your Bot URL in settings to make sure it points to the exact folder where index.php lives.</li></ul>";
        } else {
             echo "<ul class='mb-0 mt-2'><li>Check your PHP error logs for 500 Internal Server errors inside index.php.</li></ul>";
        }
        echo "</div>";

    } else {
        logResult("Telegram Communication", "PERFECT", "Telegram can communicate with your server perfectly with 0 errors.");
        
        echo "<div class='p-4 bg-success bg-opacity-10 border-top text-center'>";
        echo "<h5 class='text-success fw-bold'><i class='bi bi-check-circle-fill me-2'></i>Your bot is fully operational!</h5>";
        echo "<p class='text-dark mb-0'>Go to Telegram and send <b>/start</b> to your bot. If it still doesn't reply, verify that <code>index.php</code> has the correct file permissions (644) and is not empty.</p>";
        echo "</div>";
    }
} else {
    logResult("Webhook Health", "UNKNOWN", "Could not fetch webhook status from Telegram.", false);
}
?>
        </div>
    </div>
    <div class="text-center pb-5">
        <a href="admin.php" class="btn btn-outline-secondary fw-bold px-4"><i class="bi bi-arrow-left me-2"></i>Return to Admin Panel</a>
    </div>
</div>

</body>
</html>
