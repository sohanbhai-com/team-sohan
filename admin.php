<?php
// admin.php
session_start();
error_reporting(0);
require_once __DIR__ . '/store.php';
require_once __DIR__ . '/gateway.php';
if (!file_exists(__DIR__ . '/install.lock')) die("System not installed.");

// AUTHENTICATION
if (isset($_POST['login'])) {
    $admin = db_find('admins', 'username', $_POST['username']);
    if ($admin && password_verify($_POST['password'], $admin['password'])) {
        session_regenerate_id(true);
        $_SESSION['admin'] = $admin['id'];
        header("Location: admin.php"); exit;
    } else { $error = "Invalid credentials"; }
}
if (isset($_GET['logout'])) { session_destroy(); header("Location: admin.php"); exit; }

// LOGIN SCREEN
if (!isset($_SESSION['admin'])) {
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Login</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <style> body { background-color: #f8f9fa; } </style>
</head>
<body class="d-flex align-items-center justify-content-center vh-100 p-3">
    <div class="card p-4 border" style="max-width: 400px; width: 100%; border-radius: 12px; background: #fff;">
        <div class="text-center mb-3">
            <img src="https://ui-avatars.com/api/?name=Admin&background=0d6efd&color=fff&rounded=true" width="70" height="70" alt="Admin Avatar">
        </div>
        <h4 class="text-center mb-4 fw-bold text-dark">Admin Portal</h4>
        <?php if(isset($error)) echo "<div class='alert alert-danger border-0'><i class='bi bi-exclamation-triangle-fill me-2'></i>$error</div>"; ?>
        <form method="POST">
            <div class="mb-3">
                <label class="form-label text-muted small fw-bold">Username</label>
                <div class="input-group">
                    <span class="input-group-text bg-light border-end-0"><i class="bi bi-person"></i></span>
                    <input type="text" name="username" class="form-control form-control-lg bg-light border-start-0" required>
                </div>
            </div>
            <div class="mb-4">
                <label class="form-label text-muted small fw-bold">Password</label>
                <div class="input-group">
                    <span class="input-group-text bg-light border-end-0"><i class="bi bi-lock"></i></span>
                    <input type="password" name="password" class="form-control form-control-lg bg-light border-start-0" required>
                </div>
            </div>
            <button type="submit" name="login" class="btn btn-primary btn-lg w-100 fw-bold border-0"><i class="bi bi-box-arrow-in-right me-2"></i>Secure Login</button>
        </form>
    </div>
</body></html>
<?php exit; } 

// AJAX HANDLERS
if (isset($_POST['action'])) {
    try {
        if ($_POST['action'] == 'add_category') {
            db_insert('categories', ['name' => $_POST['name'], 'status' => 1]);
            echo "OK"; exit;
        }
        if ($_POST['action'] == 'edit_category') {
            db_update('categories', function($c) { return (string)$c['id'] === (string)$_POST['id']; }, ['name' => $_POST['name']]);
            echo "OK"; exit;
        }
        if ($_POST['action'] == 'del_category') {
            db_delete('categories', function($c) { return (string)$c['id'] === (string)$_POST['id']; });
            echo "OK"; exit;
        }
        
        if ($_POST['action'] == 'add_product') {
            if (!is_dir('uploads')) mkdir('uploads', 0777, true);
            $img = ''; $file = '';
            
            if(isset($_FILES['image']) && $_FILES['image']['error'] == 0) { 
                $img = 'uploads/' . time() . '_img_' . preg_replace("/[^a-zA-Z0-9.]/", "", basename($_FILES['image']['name'])); 
                move_uploaded_file($_FILES['image']['tmp_name'], $img); 
            }
            if(isset($_FILES['file']) && $_FILES['file']['error'] == 0) { 
                $file = 'uploads/' . time() . '_file_' . preg_replace("/[^a-zA-Z0-9.]/", "", basename($_FILES['file']['name'])); 
                move_uploaded_file($_FILES['file']['tmp_name'], $file); 
            }
            
            db_insert('products', [
                'category_id' => (int)$_POST['category_id'], 'name' => $_POST['name'], 'description' => $_POST['description'],
                'price' => round((float)$_POST['price'], 2), 'coin_price' => (int)$_POST['coin_price'],
                'image_path' => $img, 'file_path' => $file, 'status' => 1, 'stock' => -1
            ]);
            echo "OK"; exit;
        }

        if ($_POST['action'] == 'edit_product_full') {
            if (!is_dir('uploads')) mkdir('uploads', 0777, true);
            
            $id = $_POST['id'];
            $p = db_find('products', 'id', $id);
            if (!$p) { echo "Error: Product not found"; exit; }
            
            $img = $p['image_path']; 
            $file = $p['file_path'];
            
            if(isset($_FILES['image']) && $_FILES['image']['error'] == 0) { 
                if($img && file_exists($img)) unlink($img);
                $img = 'uploads/' . time() . '_img_' . preg_replace("/[^a-zA-Z0-9.]/", "", basename($_FILES['image']['name'])); 
                move_uploaded_file($_FILES['image']['tmp_name'], $img); 
            }
            if(isset($_FILES['file']) && $_FILES['file']['error'] == 0) { 
                if($file && file_exists($file)) unlink($file);
                $file = 'uploads/' . time() . '_file_' . preg_replace("/[^a-zA-Z0-9.]/", "", basename($_FILES['file']['name'])); 
                move_uploaded_file($_FILES['file']['tmp_name'], $file); 
            }
            
            db_update('products', function($r) use ($id) { return (string)$r['id'] === (string)$id; }, [
                'category_id' => (int)$_POST['category_id'], 'name' => $_POST['name'], 'description' => $_POST['description'],
                'price' => round((float)$_POST['price'], 2), 'coin_price' => (int)$_POST['coin_price'],
                'image_path' => $img, 'file_path' => $file
            ]);
            echo "OK"; exit;
        }

        if ($_POST['action'] == 'del_product') {
            $p = db_find('products', 'id', $_POST['id']);
            if($p) {
                if($p['image_path'] && file_exists($p['image_path'])) unlink($p['image_path']);
                if($p['file_path'] && file_exists($p['file_path'])) unlink($p['file_path']);
                db_delete('products', function($r) { return (string)$r['id'] === (string)$_POST['id']; });
            }
            echo "OK"; exit;
        }
        
        if ($_POST['action'] == 'add_paymethod') {
            $name = trim($_POST['name'] ?? ''); $num = trim($_POST['number'] ?? '');
            if ($name === '' || $num === '') { echo "নাম ও নাম্বার দিন"; exit; }
            db_insert('paymethods', ['name' => $name, 'number' => $num, 'note' => trim($_POST['note'] ?? ''), 'status' => 1]);
            echo "OK"; exit;
        }
        if ($_POST['action'] == 'del_paymethod') {
            db_delete('paymethods', function($m) { return (string)$m['id'] === (string)$_POST['id']; });
            echo "OK"; exit;
        }
        if ($_POST['action'] == 'approve_order') {
            echo gw_manual_approve($_POST['trx_id']) ? "OK" : "অর্ডারটি আগেই প্রসেস হয়েছে বা পাওয়া যায়নি"; exit;
        }
        if ($_POST['action'] == 'reject_order') {
            echo gw_manual_reject($_POST['trx_id']) ? "OK" : "অর্ডারটি আগেই প্রসেস হয়েছে বা পাওয়া যায়নি"; exit;
        }
        if ($_POST['action'] == 'edit_order') {
            $tid = $_POST['trx_id'] ?? '';
            $old = db_find('orders', 'trx_id', $tid);
            if (!$old) { echo "অর্ডার পাওয়া যায়নি"; exit; }
            $ch = [
                'user_id' => trim($_POST['user_id'] ?? $old['user_id']),
                'product_id' => (int)($_POST['product_id'] ?? $old['product_id']),
                'amount' => trim($_POST['amount'] ?? $old['amount']),
                'method' => trim($_POST['method'] ?? $old['method']),
                'pay_via' => trim($_POST['pay_via'] ?? ''),
                'sender_number' => trim($_POST['sender_number'] ?? ''),
                'sender_trx' => trim($_POST['sender_trx'] ?? ''),
                'status' => trim($_POST['status'] ?? $old['status']),
                'created_at' => trim($_POST['created_at'] ?? $old['created_at']),
                'note' => trim($_POST['note'] ?? ''),
            ];
            if ($ch['status'] === 'completed' && empty($old['paid_at'])) $ch['paid_at'] = date('Y-m-d H:i:s');
            db_update('orders', function($r) use ($tid) { return ($r['trx_id'] ?? '') === $tid; }, $ch);
            if (!empty($_POST['send_file']) && $ch['status'] === 'completed') gw_deliver(db_find('orders', 'trx_id', $tid));
            echo "OK"; exit;
        }
        if ($_POST['action'] == 'set_order_status') {
            $tid = $_POST['trx_id'] ?? ''; $st = $_POST['status'] ?? '';
            if (!in_array($st, ['pending','processing','completed','rejected','cancelled','refunded'], true)) { echo "Invalid status"; exit; }
            $o = db_find('orders', 'trx_id', $tid);
            if (!$o) { echo "অর্ডার পাওয়া যায়নি"; exit; }
            $ch = ['status' => $st];
            if ($st === 'completed' && empty($o['paid_at'])) $ch['paid_at'] = date('Y-m-d H:i:s');
            db_update('orders', function($r) use ($tid) { return ($r['trx_id'] ?? '') === $tid; }, $ch);
            echo "OK"; exit;
        }
        if ($_POST['action'] == 'del_order') {
            $tid = $_POST['trx_id'] ?? '';
            db_delete('orders', function($r) use ($tid) { return ($r['trx_id'] ?? '') === $tid; });
            echo "OK"; exit;
        }
        if ($_POST['action'] == 'user_balance') {
            $uid = $_POST['id'] ?? ''; $amt = (int)($_POST['amount'] ?? 0); $mode = $_POST['mode'] ?? 'set';
            if (!db_find('users', 'id', $uid)) { echo "ইউজার পাওয়া যায়নি"; exit; }
            db_update('users', function($r) use ($uid) { return (string)$r['id'] === (string)$uid; }, function($r) use ($amt, $mode) {
                $c = (int)($r['coins'] ?? 0);
                if ($mode === 'add') $c += $amt; elseif ($mode === 'sub') $c -= $amt; else $c = $amt;
                return ['coins' => max(0, $c)];
            });
            echo "OK"; exit;
        }
        if ($_POST['action'] == 'user_toggle_admin') {
            $uid = $_POST['id'] ?? ''; $u = db_find('users', 'id', $uid);
            if (!$u) { echo "ইউজার পাওয়া যায়নি"; exit; }
            $new = empty($u['is_admin']) ? 1 : 0;
            db_update('users', function($r) use ($uid) { return (string)$r['id'] === (string)$uid; }, ['is_admin' => $new]);
            gw_tg('sendMessage', ['chat_id' => $u['telegram_id'], 'text' => $new ? "👑 আপনাকে অ্যাডমিন করা হয়েছে। এখন থেকে নতুন সেন্ড মানি অর্ডারের নোটিফিকেশন ও অ্যাপ্রুভ/রিজেক্ট বাটন পাবেন।" : "ℹ️ আপনার অ্যাডমিন অ্যাক্সেস সরিয়ে নেওয়া হয়েছে।"]);
            echo "OK"; exit;
        }
        if ($_POST['action'] == 'test_gateway') {
            $rows = gw_diagnose();
            $html = '';
            foreach ($rows as $r) {
                $html .= '<div class="d-flex justify-content-between border-bottom py-2"><span class="fw-bold">' . htmlspecialchars($r[0]) . '</span><span class="' . ($r[2] ? 'text-success' : 'text-danger') . ' text-end ms-3" style="word-break:break-all">' . ($r[2] ? '✅ ' : '❌ ') . htmlspecialchars($r[1]) . '</span></div>';
            }
            echo $html; exit;
        }
        if ($_POST['action'] == 'clear_gwlog') { @unlink(DATA_DIR . '/gateway.log'); echo "OK"; exit; }

        if ($_POST['action'] == 'save_settings') {
            $old_tok = trim(setting_get('bot_token')); $old_url = trim(setting_get('bot_url'));
            foreach($_POST['settings'] as $k => $v) {
                if ($k === 'bot_token' || $k === 'bot_url') $v = rtrim(trim($v), '/');
                setting_set($k, $v);
            }
            // টোকেন/URL বদলালে webhook নিজে থেকে নতুন করে সেট হবে
            if (trim(setting_get('bot_token')) !== $old_tok || trim(setting_get('bot_url')) !== $old_url) {
                list($wok, $wmsg) = gw_setup_webhook();
                echo $wok ? "OK" : "সেটিংস সেভ হয়েছে, কিন্তু: $wmsg"; exit;
            }
            echo "OK"; exit;
        }
    } catch (Exception $e) {
        echo "Error: " . $e->getMessage(); exit;
    }
}

function get_set($k) { return setting_get($k); }
$page = $_GET['p'] ?? 'dash';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Professional Admin Panel</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <style>
        body { background-color: #f8f9fa; font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif; overflow-x: hidden; }
        .card { border-radius: 10px; border: 1px solid #dee2e6; background: #fff; }
        .table-responsive { border-radius: 10px; background: #fff; border: 1px solid #dee2e6; overflow-x: auto; }
        .table { margin-bottom: 0; border: none; }
        .table th { background-color: #f8f9fa; color: #495057; border-bottom: 1px solid #dee2e6; font-weight: 600; text-transform: uppercase; font-size: 0.8rem; padding: 1rem; }
        .table td { padding: 1rem; vertical-align: middle; border-bottom: 1px solid #dee2e6; }
        .btn { border-radius: 6px; }
        .form-control, .form-select { border-radius: 6px; }
        .stat-icon { width: 48px; height: 48px; display: flex; align-items: center; justify-content: center; border-radius: 10px; font-size: 1.5rem; }
        
        /* Sidebar layout */
        .wrapper { display: flex; width: 100%; align-items: stretch; min-height: 100vh; }
        .sidebar { min-width: 260px; max-width: 260px; background: #212529; color: #fff; transition: all 0.3s; z-index: 1050; }
        .main-content { width: 100%; min-width: 0; padding: 20px; transition: all 0.3s; }
        .sidebar .nav-link { color: rgba(255,255,255,0.8); padding: 12px 20px; border-radius: 8px; margin: 4px 15px; font-weight: 500; }
        .sidebar .nav-link:hover, .sidebar .nav-link.active { background: #0d6efd; color: #fff; }
        
        @media (max-width: 768px) {
            .sidebar { position: fixed; height: 100vh; left: -260px; }
            .sidebar.active { left: 0; }
            .sidebar-overlay { display: none; position: fixed; width: 100vw; height: 100vh; background: rgba(0,0,0,0.5); z-index: 1040; top: 0; left: 0; }
            .sidebar-overlay.active { display: block; }
            .main-content { padding: 15px; }
            .btn-mobile-full { width: 100%; margin-top: 10px; }
        }
        .top-navbar { background: #fff; border-bottom: 1px solid #dee2e6; padding: 10px 20px; display: flex; justify-content: space-between; align-items: center; border-radius: 10px; margin-bottom: 20px; }
        
        /* Spin Animation */
        @keyframes spin { 100% { transform: rotate(360deg); } }
        .spin { animation: spin 1s linear infinite; display: inline-block; }
    </style>
</head>
<body>

<div class="sidebar-overlay" id="sidebarOverlay" onclick="toggleSidebar()"></div>

<div class="wrapper">
    <nav class="sidebar d-flex flex-column py-3" id="sidebar">
        <div class="px-4 pb-3 mb-3 border-bottom border-secondary d-flex align-items-center">
            <i class="bi bi-robot fs-3 text-primary me-2"></i>
            <span class="fs-5 fw-bold text-white tracking-wide">Bot Admin</span>
        </div>
        <ul class="nav flex-column mb-auto">
            <li class="nav-item"><a href="?p=dash" class="nav-link <?= $page=='dash'?'active':'' ?>"><i class="bi bi-grid me-2"></i> Dashboard</a></li>
            <li class="nav-item"><a href="?p=cats" class="nav-link <?= $page=='cats'?'active':'' ?>"><i class="bi bi-tags me-2"></i> Categories</a></li>
            <li class="nav-item"><a href="?p=prods" class="nav-link <?= $page=='prods'?'active':'' ?>"><i class="bi bi-box-seam me-2"></i> Products</a></li>
            <li class="nav-item"><a href="?p=users" class="nav-link <?= $page=='users'?'active':'' ?>"><i class="bi bi-receipt me-2"></i> Orders</a></li>
            <li class="nav-item"><a href="?p=members" class="nav-link <?= $page=='members'?'active':'' ?>"><i class="bi bi-people me-2"></i> Users</a></li>
            <li class="nav-item"><a href="?p=pm" class="nav-link <?= $page=='pm'?'active':'' ?>"><i class="bi bi-phone me-2"></i> Payment Methods</a></li>
            <li class="nav-item"><a href="?p=settings" class="nav-link <?= $page=='settings'?'active':'' ?>"><i class="bi bi-gear me-2"></i> Settings</a></li>
        </ul>
        <div class="mt-auto px-3 border-top border-secondary pt-3">
            <a href="?logout=1" class="btn btn-outline-light w-100 fw-bold border-0 text-start"><i class="bi bi-box-arrow-right me-2"></i> Logout</a>
        </div>
    </nav>

    <div class="main-content">
        <div class="top-navbar">
            <button class="btn btn-light d-md-none border-0" onclick="toggleSidebar()"><i class="bi bi-list fs-4"></i></button>
            <div class="d-none d-md-block fw-bold text-muted">
                <?php 
                $titles = ['dash'=>'Dashboard Overview', 'cats'=>'Category Management', 'prods'=>'Product Management', 'users'=>'Orders Management', 'members'=>'Users Management', 'pm'=>'Send Money Methods', 'settings'=>'System Configuration'];
                echo $titles[$page] ?? 'Dashboard'; 
                ?>
            </div>
            <div class="d-flex align-items-center bg-light rounded-pill px-2 py-1 border">
                <img src="https://ui-avatars.com/api/?name=Admin&background=0d6efd&color=fff&rounded=true" width="30" height="30" alt="Admin Avatar" class="me-2 rounded-circle">
                <span class="text-dark fw-bold small pe-2 d-none d-md-inline">System Admin</span>
            </div>
        </div>

        <?php if($page == 'dash'): 
            $t_users = count(db_all('users'));
            $t_orders = count(db_all('orders'));
            $t_rev = array_sum(array_map(function($o) { return (float)$o['amount']; }, db_where('orders', function($o) { return $o['status'] === 'completed' && in_array($o['method'], ['nagorikpay', 'manual'], true); })));
        ?>
        <div class="row g-4">
            <div class="col-12 col-md-4">
                <div class="card p-4 h-100 bg-primary text-white border-0">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <p class="small fw-bold text-uppercase mb-1 opacity-75">Total Users</p>
                            <h2 class="fw-bold mb-0"><?= $t_users ?></h2>
                        </div>
                        <div class="stat-icon bg-white bg-opacity-25 text-white"><i class="bi bi-people"></i></div>
                    </div>
                </div>
            </div>
            <div class="col-12 col-md-4">
                <div class="card p-4 h-100 bg-success text-white border-0">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <p class="small fw-bold text-uppercase mb-1 opacity-75">Total Orders</p>
                            <h2 class="fw-bold mb-0"><?= $t_orders ?></h2>
                        </div>
                        <div class="stat-icon bg-white bg-opacity-25 text-white"><i class="bi bi-cart-check"></i></div>
                    </div>
                </div>
            </div>
            <div class="col-12 col-md-4">
                <div class="card p-4 h-100 bg-info text-white border-0">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <p class="small fw-bold text-uppercase mb-1 opacity-75">Revenue</p>
                            <h2 class="fw-bold mb-0">৳<?= $t_rev?:'0' ?></h2>
                        </div>
                        <div class="stat-icon bg-white bg-opacity-25 text-white"><i class="bi bi-wallet2"></i></div>
                    </div>
                </div>
            </div>
        </div>
        
        <?php elseif($page == 'cats'): ?>
        <div class="card p-3 mb-4 border">
            <form id="catForm" class="d-flex flex-column flex-md-row gap-2" onsubmit="submitForm(event, 'add_category', 'catForm')">
                <div class="input-group">
                    <span class="input-group-text bg-light border-end-0"><i class="bi bi-tag"></i></span>
                    <input type="text" name="name" class="form-control bg-light border-start-0" placeholder="Enter new category name..." required>
                </div>
                <button class="btn btn-primary px-4 fw-bold text-nowrap btn-mobile-full border-0"><i class="bi bi-plus-lg me-1"></i> Create</button>
            </form>
        </div>
        <div class="table-responsive border">
            <table class="table align-middle">
                <thead><tr><th>ID</th><th>Category Name</th><th>Status</th><th class="text-end">Actions</th></tr></thead>
                <tbody>
                <?php $cats = db_all('categories'); foreach($cats as $c): ?>
                <tr>
                    <td class="text-muted">#<?= $c['id'] ?></td>
                    <td class="fw-bold text-dark"><?= htmlspecialchars($c['name']) ?></td>
                    <td><span class="badge bg-success bg-opacity-10 text-success border border-success">Active</span></td>
                    <td class="text-end text-nowrap">
                        <button class="btn btn-sm btn-outline-primary fw-bold border-0" onclick="editCat(<?= $c['id'] ?>, '<?= htmlspecialchars($c['name'], ENT_QUOTES) ?>')"><i class="bi bi-pencil-square"></i></button>
                        <button class="btn btn-sm btn-outline-danger fw-bold border-0" onclick="delCat(<?= $c['id'] ?>)"><i class="bi bi-trash"></i></button>
                    </td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php elseif($page == 'prods'): ?>
        <div class="card p-4 mb-4 border">
            <h6 class="text-primary fw-bold text-uppercase mb-3"><i class="bi bi-cloud-upload me-2"></i> Deploy New Product</h6>
            <form id="prodForm" onsubmit="submitUpload(event, 'add_product', 'prodForm')">
                <div class="row g-3 mb-3">
                    <div class="col-12 col-md-6">
                        <label class="form-label text-muted small fw-bold">Product Name</label>
                        <input type="text" name="name" class="form-control bg-light border" required>
                    </div>
                    <div class="col-12 col-md-6">
                        <label class="form-label text-muted small fw-bold">Category</label>
                        <select name="category_id" class="form-select bg-light border" required><option value="">Choose category...</option>
                            <?php $cats = db_all('categories'); foreach($cats as $c): echo "<option value='{$c['id']}'>{$c['name']}</option>"; endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="row g-3 mb-3">
                    <div class="col-12 col-md-6">
                        <label class="form-label text-muted small fw-bold">Price (BDT)</label>
                        <div class="input-group">
                            <span class="input-group-text bg-light border-end-0">৳</span>
                            <input type="number" step="0.01" name="price" class="form-control bg-light border-start-0" required>
                        </div>
                    </div>
                    <div class="col-12 col-md-6">
                        <label class="form-label text-muted small fw-bold">Price (Coins)</label>
                        <div class="input-group">
                            <span class="input-group-text bg-light border-end-0"><i class="bi bi-coin text-warning"></i></span>
                            <input type="number" name="coin_price" class="form-control bg-light border-start-0" required>
                        </div>
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label text-muted small fw-bold">Description</label>
                    <textarea name="description" class="form-control bg-light border" rows="3" required></textarea>
                </div>
                
                <div class="row g-3 mb-4">
                    <div class="col-12 col-md-6">
                        <label class="form-label text-muted small fw-bold"><i class="bi bi-image me-1"></i> Display Image (Optional)</label>
                        <input type="file" name="image" class="form-control bg-light border" accept="image/*">
                    </div>
                    <div class="col-12 col-md-6">
                        <label class="form-label text-muted small fw-bold"><i class="bi bi-file-earmark-zip me-1"></i> Deliverable File (Required)</label>
                        <input type="file" name="file" class="form-control bg-light border" required>
                    </div>
                </div>
                
                <div class="progress mb-3 d-none bg-light border" id="progressContainer_prodForm" style="height: 30px; border-radius: 8px;">
                    <div id="progressBar_prodForm" class="progress-bar progress-bar-striped progress-bar-animated bg-primary fw-bold" role="progressbar" style="width: 0%;">0%</div>
                </div>

                <button type="submit" class="btn btn-primary btn-lg w-100 fw-bold border-0"><i class="bi bi-upload me-2"></i>Publish Product</button>
            </form>
        </div>

        <div class="table-responsive border">
            <table class="table align-middle text-nowrap">
                <thead><tr><th>Product Name</th><th>Price (BDT)</th><th>Coins</th><th>Resource</th><th class="text-end">Actions</th></tr></thead>
                <tbody>
                <?php $prods = array_reverse(db_all('products')); foreach($prods as $p): ?>
                <tr>
                    <td class="fw-bold text-dark"><?= htmlspecialchars($p['name']) ?></td>
                    <td><span class="text-success fw-bold">৳<?= $p['price'] ?></span></td>
                    <td class="text-muted"><i class="bi bi-coin text-warning me-1"></i><?= $p['coin_price'] ?></td>
                    <td><?= $p['file_path'] ? '<a href="'.$p['file_path'].'" class="btn btn-sm btn-light border fw-bold text-primary" target="_blank"><i class="bi bi-download"></i></a>' : '<span class="text-muted">None</span>' ?></td>
                    <td class="text-end">
                        <button class="btn btn-sm btn-outline-primary fw-bold border-0" onclick='openEditProdModal(<?= htmlspecialchars(json_encode($p), ENT_QUOTES, 'UTF-8') ?>)'><i class="bi bi-pencil-square"></i></button>
                        <button class="btn btn-sm btn-outline-danger fw-bold border-0" onclick="delProd(<?= $p['id'] ?>)"><i class="bi bi-trash"></i></button>
                    </td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <div class="modal fade" id="editProductModal" tabindex="-1">
            <div class="modal-dialog modal-lg">
                <div class="modal-content border-0">
                    <div class="modal-header bg-light border-bottom-0">
                        <h5 class="modal-title fw-bold text-dark"><i class="bi bi-pencil-square me-2 text-primary"></i>Edit Product</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <form id="editProdForm" onsubmit="submitUpload(event, 'edit_product_full', 'editProdForm')">
                        <div class="modal-body">
                            <input type="hidden" name="id" id="ep_id">
                            <div class="row g-3 mb-3">
                                <div class="col-12 col-md-6">
                                    <label class="form-label text-muted small fw-bold">Product Name</label>
                                    <input type="text" name="name" id="ep_name" class="form-control bg-light border" required>
                                </div>
                                <div class="col-12 col-md-6">
                                    <label class="form-label text-muted small fw-bold">Category</label>
                                    <select name="category_id" id="ep_cat" class="form-select bg-light border" required>
                                        <?php $cats = db_all('categories'); foreach($cats as $c): echo "<option value='{$c['id']}'>{$c['name']}</option>"; endforeach; ?>
                                    </select>
                                </div>
                            </div>
                            <div class="row g-3 mb-3">
                                <div class="col-12 col-md-6">
                                    <label class="form-label text-muted small fw-bold">Price (BDT)</label>
                                    <input type="number" step="0.01" name="price" id="ep_price" class="form-control bg-light border" required>
                                </div>
                                <div class="col-12 col-md-6">
                                    <label class="form-label text-muted small fw-bold">Price (Coins)</label>
                                    <input type="number" name="coin_price" id="ep_coin" class="form-control bg-light border" required>
                                </div>
                            </div>
                            <div class="mb-3">
                                <label class="form-label text-muted small fw-bold">Description</label>
                                <textarea name="description" id="ep_desc" class="form-control bg-light border" rows="3" required></textarea>
                            </div>
                            <div class="row g-3 mb-3">
                                <div class="col-12 col-md-6">
                                    <label class="form-label text-muted small fw-bold"><i class="bi bi-image me-1"></i> Replace Image (Leave empty to keep current)</label>
                                    <input type="file" name="image" class="form-control bg-light border" accept="image/*">
                                </div>
                                <div class="col-12 col-md-6">
                                    <label class="form-label text-muted small fw-bold"><i class="bi bi-file-earmark-zip me-1"></i> Replace File (Leave empty to keep current)</label>
                                    <input type="file" name="file" class="form-control bg-light border">
                                </div>
                            </div>
                            <div class="progress mb-2 d-none bg-light border" id="progressContainer_editProdForm" style="height: 30px; border-radius: 8px;">
                                <div id="progressBar_editProdForm" class="progress-bar progress-bar-striped progress-bar-animated bg-primary fw-bold" role="progressbar" style="width: 0%;">0%</div>
                            </div>
                        </div>
                        <div class="modal-footer bg-light border-top-0">
                            <button type="button" class="btn btn-secondary border-0 fw-bold" data-bs-dismiss="modal">Cancel</button>
                            <button type="submit" class="btn btn-primary border-0 fw-bold"><i class="bi bi-save me-2"></i>Save Changes</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <?php elseif($page == 'users'): ?>
        <?php
            $q = trim($_GET['q'] ?? ''); $f_uid = trim($_GET['uid'] ?? ''); $f_st = trim($_GET['st'] ?? '');
            $users_by_tg = []; foreach (db_all('users') as $u) $users_by_tg[(string)$u['telegram_id']] = $u;
            $prod_names = []; foreach (db_all('products') as $pp) $prod_names[$pp['id']] = $pp['name'];
            $ords = array_reverse(db_all('orders'));
            $ords = array_values(array_filter($ords, function($o) use ($q, $f_uid, $f_st, $users_by_tg, $prod_names) {
                if ($f_uid !== '' && (string)$o['user_id'] !== $f_uid) return false;
                if ($f_st !== '' && ($o['status'] ?? '') !== $f_st) return false;
                if ($q !== '') {
                    $u = $users_by_tg[(string)$o['user_id']] ?? [];
                    $hay = strtolower(implode(' ', [$o['trx_id'] ?? '', $o['id'] ?? '', $o['user_id'] ?? '', $o['sender_trx'] ?? '', $o['sender_number'] ?? '', $u['first_name'] ?? '', $u['username'] ?? '', $prod_names[$o['product_id']] ?? '']));
                    if (strpos($hay, strtolower($q)) === false) return false;
                }
                return true;
            }));
            $status_opts = ['pending'=>'Pending','processing'=>'Processing','completed'=>'Completed','rejected'=>'Rejected','cancelled'=>'Cancelled','refunded'=>'Refunded'];
        ?>
        <form class="row g-2 mb-3" method="get">
            <input type="hidden" name="p" value="users">
            <?php if($f_uid !== ''): ?><input type="hidden" name="uid" value="<?= htmlspecialchars($f_uid) ?>"><?php endif; ?>
            <div class="col-12 col-md-6"><input type="text" name="q" class="form-control" placeholder="সার্চ: ইউজার / প্রোডাক্ট / TrxID / অর্ডার নং" value="<?= htmlspecialchars($q) ?>"></div>
            <div class="col-8 col-md-3"><select name="st" class="form-select"><option value="">সব স্ট্যাটাস</option><?php foreach($status_opts as $k=>$v): ?><option value="<?= $k ?>" <?= $f_st===$k?'selected':'' ?>><?= $v ?></option><?php endforeach; ?></select></div>
            <div class="col-4 col-md-3"><button class="btn btn-primary w-100"><i class="bi bi-search"></i> Filter</button></div>
        </form>
        <?php if($f_uid !== ''): $fu = $users_by_tg[$f_uid] ?? null; ?>
        <div class="alert alert-info d-flex justify-content-between align-items-center py-2">
            <span><i class="bi bi-person me-1"></i> <b><?= htmlspecialchars(($fu['first_name'] ?? 'User') . ' (' . $f_uid . ')') ?></b> এর অর্ডার</span>
            <a href="?p=users" class="btn btn-sm btn-outline-dark">সব অর্ডার</a>
        </div>
        <?php endif; ?>
        <div class="small text-muted mb-2">মোট: <?= count($ords) ?> টি অর্ডার</div>
        <div class="table-responsive border">
            <table class="table align-middle text-nowrap">
                <thead><tr><th>#</th><th>Transaction ID</th><th>User</th><th>Product</th><th>Amount</th><th>Method</th><th>Sender / TrxID</th><th>Date</th><th>Status</th><th>Action</th></tr></thead>
                <tbody>
                <?php foreach($ords as $o):
                    $u = $users_by_tg[(string)$o['user_id']] ?? null;
                    $display_name = ($u['first_name'] ?? '') ?: 'User';
                    $avatar = "https://ui-avatars.com/api/?name=" . urlencode($display_name) . "&background=random&color=fff&rounded=true";
                    $is_manual = ($o['method'] ?? '') === 'manual';
                    $st = $o['status'] ?? 'pending';
                ?>
                <tr>
                    <td class="small text-muted"><?= htmlspecialchars($o['id'] ?? '') ?></td>
                    <td class="text-muted font-monospace small"><?= htmlspecialchars($o['trx_id']) ?></td>
                    <td>
                        <div class="d-flex align-items-center">
                            <img src="<?= $avatar ?>" width="32" height="32" class="me-2 rounded-circle border">
                            <div>
                                <div class="fw-bold text-dark"><?= htmlspecialchars($display_name) ?></div>
                                <div class="small text-muted"><?= htmlspecialchars($o['user_id']) ?></div>
                            </div>
                        </div>
                    </td>
                    <td class="small"><?= htmlspecialchars($prod_names[$o['product_id']] ?? '—') ?></td>
                    <td class="fw-bold text-dark"><?= ($o['method'] ?? '') === 'coins' ? htmlspecialchars($o['amount']) . ' 🪙' : '৳' . htmlspecialchars($o['amount']) ?></td>
                    <td><span class="badge bg-light text-dark border"><?= $is_manual ? 'SEND MONEY' . (!empty($o['pay_via']) ? ' · ' . htmlspecialchars(strtoupper($o['pay_via'])) : '') : htmlspecialchars(strtoupper($o['method'])) ?></span></td>
                    <td class="small font-monospace"><?= $is_manual ? htmlspecialchars($o['sender_number'] ?? '') . '<br>' . htmlspecialchars($o['sender_trx'] ?? '') : '—' ?></td>
                    <td class="small text-muted"><?= htmlspecialchars($o['created_at'] ?? '') ?></td>
                    <td>
                        <select class="form-select form-select-sm fw-bold" style="min-width:130px" onchange="setOrderStatus('<?= htmlspecialchars($o['trx_id'], ENT_QUOTES) ?>', this.value)">
                            <?php foreach($status_opts as $k=>$v): ?><option value="<?= $k ?>" <?= $st===$k?'selected':'' ?>><?= $v ?></option><?php endforeach; ?>
                        </select>
                    </td>
                    <td>
                        <?php if($is_manual && $st == 'pending'): ?>
                            <button class="btn btn-sm btn-success fw-bold" title="Approve + ফাইল পাঠান" onclick="orderAct('approve_order', '<?= htmlspecialchars($o['trx_id'], ENT_QUOTES) ?>')"><i class="bi bi-check-lg"></i></button>
                            <button class="btn btn-sm btn-outline-danger fw-bold" title="Reject" onclick="orderAct('reject_order', '<?= htmlspecialchars($o['trx_id'], ENT_QUOTES) ?>')"><i class="bi bi-x-lg"></i></button>
                        <?php endif; ?>
                        <button class="btn btn-sm btn-outline-primary" title="Edit" data-o="<?= htmlspecialchars(json_encode($o, JSON_UNESCAPED_UNICODE), ENT_QUOTES) ?>" onclick="editOrder(this)"><i class="bi bi-pencil-square"></i></button>
                        <button class="btn btn-sm btn-outline-danger" title="Delete" onclick="delOrder('<?= htmlspecialchars($o['trx_id'], ENT_QUOTES) ?>')"><i class="bi bi-trash"></i></button>
                    </td>
                </tr>
                <?php endforeach; ?>
                <?php if(!$ords): ?><tr><td colspan="10" class="text-center text-muted py-4">কোনো অর্ডার পাওয়া যায়নি</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>

        <div class="modal fade" id="orderModal" tabindex="-1"><div class="modal-dialog modal-dialog-scrollable"><div class="modal-content">
            <form id="orderEditForm" onsubmit="submitForm(event, 'edit_order', 'orderEditForm')">
            <div class="modal-header"><h6 class="modal-title fw-bold">Edit Order</h6><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <input type="hidden" name="trx_id" id="eo_trx">
                <div class="mb-2"><label class="small fw-bold text-muted">Transaction ID</label><input class="form-control" id="eo_trx_show" disabled></div>
                <div class="row g-2">
                    <div class="col-6"><label class="small fw-bold text-muted">User Telegram ID</label><input name="user_id" id="eo_user" class="form-control"></div>
                    <div class="col-6"><label class="small fw-bold text-muted">Amount</label><input name="amount" id="eo_amount" class="form-control"></div>
                    <div class="col-12"><label class="small fw-bold text-muted">Product</label>
                        <select name="product_id" id="eo_product" class="form-select"><?php foreach($prod_names as $pid=>$pn): ?><option value="<?= (int)$pid ?>"><?= htmlspecialchars($pn) ?></option><?php endforeach; ?></select></div>
                    <div class="col-6"><label class="small fw-bold text-muted">Method</label>
                        <select name="method" id="eo_method" class="form-select"><option value="nagorikpay">nagorikpay (অটো)</option><option value="manual">manual (সেন্ড মানি)</option><option value="coins">coins</option></select></div>
                    <div class="col-6"><label class="small fw-bold text-muted">Status</label>
                        <select name="status" id="eo_status" class="form-select"><?php foreach($status_opts as $k=>$v): ?><option value="<?= $k ?>"><?= $v ?></option><?php endforeach; ?></select></div>
                    <div class="col-12"><label class="small fw-bold text-muted">Pay Via (bKash/Nagad)</label><input name="pay_via" id="eo_payvia" class="form-control"></div>
                    <div class="col-6"><label class="small fw-bold text-muted">Sender Number</label><input name="sender_number" id="eo_snum" class="form-control"></div>
                    <div class="col-6"><label class="small fw-bold text-muted">Sender TrxID</label><input name="sender_trx" id="eo_strx" class="form-control"></div>
                    <div class="col-12"><label class="small fw-bold text-muted">Date (Y-m-d H:i:s)</label><input name="created_at" id="eo_date" class="form-control"></div>
                    <div class="col-12"><label class="small fw-bold text-muted">Note (ইউজার দেখবে)</label><input name="note" id="eo_note" class="form-control"></div>
                    <div class="col-12 form-check ms-2"><input type="checkbox" class="form-check-input" name="send_file" value="1" id="eo_send"><label class="form-check-label small" for="eo_send">Completed হলে ইউজারকে ফাইল পাঠান</label></div>
                </div>
            </div>
            <div class="modal-footer"><button type="submit" class="btn btn-primary fw-bold">Save Order</button></div>
            </form>
        </div></div></div>

        <?php elseif($page == 'members'): ?>
        <?php
            $q = trim($_GET['q'] ?? '');
            $all_users = array_reverse(db_all('users'));
            $ord_count = [];
            foreach (db_all('orders') as $o) { $k = (string)$o['user_id']; $ord_count[$k] = ($ord_count[$k] ?? 0) + 1; }
            if ($q !== '') {
                $all_users = array_values(array_filter($all_users, function($u) use ($q) {
                    return strpos(strtolower(($u['first_name'] ?? '') . ' ' . ($u['username'] ?? '') . ' ' . ($u['telegram_id'] ?? '') . ' #' . ($u['id'] ?? '')), strtolower($q)) !== false;
                }));
            }
            $shown = array_slice($all_users, 0, 300);
        ?>
        <form class="row g-2 mb-3" method="get">
            <input type="hidden" name="p" value="members">
            <div class="col-9 col-md-6"><input type="text" name="q" class="form-control" placeholder="সার্চ: নাম / @username / Telegram ID" value="<?= htmlspecialchars($q) ?>"></div>
            <div class="col-3 col-md-2"><button class="btn btn-primary w-100"><i class="bi bi-search"></i></button></div>
        </form>
        <div class="small text-muted mb-2">মোট: <?= count($all_users) ?> জন ইউজার<?= count($all_users) > 300 ? ' (প্রথম ৩০০ জন দেখানো হচ্ছে)' : '' ?></div>
        <div class="table-responsive border">
            <table class="table align-middle text-nowrap">
                <thead><tr><th>User</th><th>Telegram ID</th><th>Balance</th><th>Orders</th><th>Joined</th><th>Role</th><th>Action</th></tr></thead>
                <tbody>
                <?php foreach($shown as $u):
                    $dn = ($u['first_name'] ?? '') ?: 'User';
                    $av = "https://ui-avatars.com/api/?name=" . urlencode($dn) . "&background=random&color=fff&rounded=true";
                    $oc = $ord_count[(string)$u['telegram_id']] ?? 0;
                    $isad = !empty($u['is_admin']);
                ?>
                <tr>
                    <td><div class="d-flex align-items-center"><img src="<?= $av ?>" width="32" height="32" class="me-2 rounded-circle border">
                        <div><div class="fw-bold"><?= htmlspecialchars($dn) ?></div><div class="small text-muted"><?= !empty($u['username']) ? '@' . htmlspecialchars($u['username']) : '—' ?></div></div></div></td>
                    <td class="font-monospace small"><?= htmlspecialchars($u['telegram_id']) ?></td>
                    <td class="fw-bold text-warning-emphasis">🪙 <?= (int)($u['coins'] ?? 0) ?></td>
                    <td><a href="?p=users&uid=<?= urlencode($u['telegram_id']) ?>" class="badge bg-primary text-decoration-none"><?= $oc ?> টি</a></td>
                    <td class="small text-muted"><?= htmlspecialchars($u['created_at'] ?? '') ?></td>
                    <td><?= $isad ? '<span class="badge bg-danger">ADMIN</span>' : '<span class="badge bg-light text-dark border">USER</span>' ?></td>
                    <td>
                        <button class="btn btn-sm btn-outline-success" title="Edit Balance" onclick="editBal(<?= (int)$u['id'] ?>, '<?= htmlspecialchars(addslashes($dn), ENT_QUOTES) ?>', <?= (int)($u['coins'] ?? 0) ?>)"><i class="bi bi-wallet2"></i> Balance</button>
                        <a class="btn btn-sm btn-outline-primary" href="?p=users&uid=<?= urlencode($u['telegram_id']) ?>"><i class="bi bi-receipt"></i> Orders</a>
                        <button class="btn btn-sm <?= $isad ? 'btn-danger' : 'btn-outline-dark' ?>" onclick="toggleAdmin(<?= (int)$u['id'] ?>, <?= $isad ? 'true' : 'false' ?>)"><i class="bi bi-shield-lock"></i> <?= $isad ? 'Remove Admin' : 'Make Admin' ?></button>
                    </td>
                </tr>
                <?php endforeach; ?>
                <?php if(!$shown): ?><tr><td colspan="7" class="text-center text-muted py-4">কোনো ইউজার পাওয়া যায়নি</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
        <div class="modal fade" id="balModal" tabindex="-1"><div class="modal-dialog"><div class="modal-content">
            <form id="balForm" onsubmit="submitForm(event, 'user_balance', 'balForm')">
            <div class="modal-header"><h6 class="modal-title fw-bold" id="balTitle">Edit Balance</h6><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <input type="hidden" name="id" id="bal_id">
                <div class="mb-2 small text-muted">বর্তমান ব্যালেন্স: <b id="bal_cur"></b> Coins</div>
                <label class="small fw-bold text-muted">কী করবেন?</label>
                <select name="mode" class="form-select mb-2"><option value="set">ব্যালেন্স সেট করুন (নতুন মান)</option><option value="add">যোগ করুন (+)</option><option value="sub">বিয়োগ করুন (−)</option></select>
                <label class="small fw-bold text-muted">Coins</label>
                <input type="number" min="0" name="amount" class="form-control" required>
            </div>
            <div class="modal-footer"><button type="submit" class="btn btn-success fw-bold">Update</button></div>
            </form>
        </div></div></div>

        <?php elseif($page == 'pm'): ?>
        <div class="row g-4">
            <div class="col-12 col-lg-4">
                <div class="card p-4 border">
                    <h6 class="text-primary fw-bold text-uppercase mb-3"><i class="bi bi-plus-circle me-2"></i> নতুন মেথড যোগ করুন</h6>
                    <form id="pmForm" onsubmit="submitForm(event, 'add_paymethod', 'pmForm')">
                        <div class="mb-3"><label class="form-label small fw-bold text-muted">নাম (যেমন: bKash Personal)</label><input type="text" name="name" class="form-control bg-light border" required></div>
                        <div class="mb-3"><label class="form-label small fw-bold text-muted">নাম্বার</label><input type="text" name="number" class="form-control bg-light border" placeholder="017XXXXXXXX" required></div>
                        <div class="mb-3"><label class="form-label small fw-bold text-muted">নোট (ঐচ্ছিক — যেমন: Send Money করবেন, Cash Out নয়)</label><input type="text" name="note" class="form-control bg-light border"></div>
                        <button class="btn btn-primary w-100 fw-bold border-0">যোগ করুন</button>
                    </form>
                </div>
            </div>
            <div class="col-12 col-lg-8">
                <div class="table-responsive border">
                    <table class="table align-middle">
                        <thead><tr><th>নাম</th><th>নাম্বার</th><th>নোট</th><th></th></tr></thead>
                        <tbody>
                        <?php foreach(db_all('paymethods') as $m): ?>
                        <tr>
                            <td class="fw-bold"><?= htmlspecialchars($m['name']) ?></td>
                            <td class="font-monospace"><?= htmlspecialchars($m['number']) ?></td>
                            <td class="small text-muted"><?= htmlspecialchars($m['note'] ?? '') ?></td>
                            <td class="text-end"><button class="btn btn-sm btn-outline-danger" onclick="delPm(<?= (int)$m['id'] ?>)"><i class="bi bi-trash"></i></button></td>
                        </tr>
                        <?php endforeach; ?>
                        <?php if(!db_all('paymethods')): ?><tr><td colspan="4" class="text-center text-muted py-4">কোনো মেথড নেই — বাম পাশ থেকে bKash/Nagad নাম্বার যোগ করুন। মেথড না থাকলে বটে "সেন্ড মানি" কাজ করবে না।</td></tr><?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <?php elseif($page == 'settings'): ?>
        <form id="setForm" onsubmit="submitForm(event, 'save_settings', 'setForm')">
            <div class="row g-4">
                <div class="col-12 col-xl-6">
                    <div class="card p-4 h-100 border">
                        <h6 class="text-primary fw-bold text-uppercase mb-4"><i class="bi bi-telegram me-2"></i> Telegram Bot Integration</h6>
                        <div class="mb-3">
                            <label class="form-label text-muted small fw-bold">Telegram Bot Token</label>
                            <input type="text" name="settings[bot_token]" class="form-control bg-light border" value="<?= htmlspecialchars(get_set('bot_token')) ?>">
                        </div>
                        <div class="mb-3">
                            <label class="form-label text-muted small fw-bold">Bot Username (Without @)</label>
                            <div class="input-group">
                                <span class="input-group-text bg-light border-end-0">@</span>
                                <input type="text" name="settings[bot_username]" class="form-control bg-light border-start-0" value="<?= htmlspecialchars(get_set('bot_username')) ?>">
                            </div>
                        </div>
                        <div>
                            <label class="form-label text-muted small fw-bold">System Installation URL (Webhook Base)</label>
                            <input type="text" name="settings[bot_url]" class="form-control bg-light border" value="<?= htmlspecialchars(get_set('bot_url')) ?>">
                        </div>
                    </div>
                </div>
                
                <div class="col-12 col-xl-6">
                    <div class="card p-4 h-100 border">
                        <h6 class="text-success fw-bold text-uppercase mb-4"><i class="bi bi-credit-card me-2"></i> Auto Payment Gateway</h6>
                        <div class="mb-3">
                            <label class="form-label text-muted small fw-bold">Brand Name (চেকআউট পেজে দেখাবে)</label>
                            <input type="text" name="settings[brand_name]" class="form-control bg-light border" placeholder="যেমন: Team Sohan" value="<?= htmlspecialchars(get_set('brand_name')) ?>">
                        </div>
                        <div class="mb-3">
                            <label class="form-label text-muted small fw-bold">Gateway Link (Site URL — যেমন https://pay.example.com, /api/payment/create দিবেন না)</label>
                            <input type="text" name="settings[nagorik_url]" class="form-control bg-light border" value="<?= htmlspecialchars(get_set('nagorik_url')) ?>">
                        </div>
                        <div>
                            <label class="form-label text-muted small fw-bold">Brand Key (API Key)</label>
                            <input type="password" name="settings[nagorik_key]" class="form-control bg-light border" value="<?= htmlspecialchars(get_set('nagorik_key')) ?>">
                        </div>
                        <div class="mt-3">
                            <label class="form-label text-muted small fw-bold">Gateway-তে verify API না থাকলে (টপআপের মতো) রিডাইরেক্টকেই পেমেন্ট ধরবে?</label>
                            <select name="settings[gw_trust_redirect]" class="form-select bg-light border">
                                <option value="1" <?= get_set('gw_trust_redirect')!=='0'?'selected':'' ?>>হ্যাঁ (টপআপের মতো)</option>
                                <option value="0" <?= get_set('gw_trust_redirect')==='0'?'selected':'' ?>>না (শুধু verify হলেই)</option>
                            </select>
                        </div>
                        <div class="mt-3">
                            <label class="form-label text-muted small fw-bold">Admin Telegram Chat ID (সেন্ড মানি অর্ডারের নোটিফিকেশন + টেলিগ্রাম থেকে অ্যাপ্রুভ — ঐচ্ছিক)</label>
                            <input type="text" name="settings[admin_chat_id]" class="form-control bg-light border" placeholder="যেমন: 123456789" value="<?= htmlspecialchars(get_set('admin_chat_id')) ?>">
                        </div>
                        <div class="mt-3">
                            <button type="button" class="btn btn-outline-success fw-bold" onclick="testGw(this)"><i class="bi bi-activity me-1"></i> Test Gateway (সেভ করার পর চাপুন)</button>
                            <div id="gwResult" class="small mt-3"></div>
                            <?php $gwlog = is_file(DATA_DIR . '/gateway.log') ? trim((string)file_get_contents(DATA_DIR . '/gateway.log')) : ''; if ($gwlog !== ''): ?>
                            <div class="mt-3 small fw-bold text-muted">সর্বশেষ গেটওয়ে এরর লগ <a href="#" class="ms-2 text-danger" onclick="clearGwLog();return false;">মুছুন</a></div>
                            <pre class="bg-light border rounded p-2 small mt-1" style="max-height:160px;overflow:auto;white-space:pre-wrap"><?= htmlspecialchars(implode("\n", array_slice(explode("\n", $gwlog), -8))) ?></pre>
                            <?php endif; ?>
                        </div>
                        <div class="form-text mt-3">ইউজার বটের ইনলাইন বাটনে ক্লিক করলে <code><?= htmlspecialchars(get_set('bot_url')) ?>/pay.php</code> এ চেকআউট পেজ খুলবে।</div>
                    </div>
                </div>

                <div class="col-12">
                    <div class="card p-4 border">
                        <h6 class="text-info fw-bold text-uppercase mb-4"><i class="bi bi-cpu me-2"></i> Artificial Intelligence Engine</h6>
                        <div class="row g-3">
                            <div class="col-12 col-md-4">
                                <label class="form-label text-muted small fw-bold">AI Chat Engine</label>
                                <select name="settings[ai_enabled]" class="form-select bg-light border">
                                    <option value="1" <?= get_set('ai_enabled')=='1'?'selected':'' ?>>Online (Active)</option>
                                    <option value="0" <?= get_set('ai_enabled')=='0'?'selected':'' ?>>Offline (Disabled)</option>
                                </select>
                            </div>
                            <div class="col-12 col-md-8">
                                <label class="form-label text-muted small fw-bold">Google AI Studio (Gemini) API Key</label>
                                <input type="password" name="settings[gemini_key]" class="form-control bg-light border" placeholder="AIza..." value="<?= htmlspecialchars(get_set('gemini_key')) ?>">
                            </div>
                            <div class="col-12">
                                <label class="form-label text-muted small fw-bold">Gemini Model</label>
                                <?php $cm = get_set('ai_model'); if ($cm === '' || strpos($cm, '/') !== false) $cm = 'gemini-2.5-flash'; ?>
                                <input type="text" name="settings[ai_model]" class="form-control bg-light border" placeholder="gemini-2.5-flash" value="<?= htmlspecialchars($cm) ?>">
                                <div class="form-text">API Key পাবেন aistudio.google.com/apikey থেকে। মডেলের নাম AI Studio-তে যেমন আছে তেমন দিন (যেমন gemini-2.5-flash)।</div>
                            </div>
                        </div>
                        <div class="mt-3">
                            <label class="form-label text-muted small fw-bold">AI System Prompt Override</label>
                            <textarea name="settings[ai_prompt]" class="form-control bg-light border" rows="5"><?= htmlspecialchars(get_set('ai_prompt')) ?></textarea>
                        </div>
                    </div>
                </div>
            </div>
            
            <div class="mt-4 text-end">
                <button type="submit" class="btn btn-primary btn-lg px-5 fw-bold btn-mobile-full border-0"><i class="bi bi-save me-2"></i> Save Configuration</button>
            </div>
        </form>
        <?php endif; ?>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
function setOrderStatus(trx, st) {
    let fd = new FormData(); fd.append('action', 'set_order_status'); fd.append('trx_id', trx); fd.append('status', st);
    fetch('admin.php', {method:'POST', body:fd}).then(r=>r.text()).then(r=>{ if(r.trim()==='OK') location.reload(); else alert(r); });
}
function delOrder(trx) {
    if (!confirm('অর্ডারটি স্থায়ীভাবে মুছে ফেলবেন?')) return;
    let fd = new FormData(); fd.append('action', 'del_order'); fd.append('trx_id', trx);
    fetch('admin.php', {method:'POST', body:fd}).then(r=>r.text()).then(r=>{ if(r.trim()==='OK') location.reload(); else alert(r); });
}
function editOrder(btn) {
    let o = JSON.parse(btn.getAttribute('data-o'));
    const v = (id, val) => { document.getElementById(id).value = (val === undefined || val === null) ? '' : val; };
    v('eo_trx', o.trx_id); v('eo_trx_show', o.trx_id); v('eo_user', o.user_id); v('eo_amount', o.amount);
    v('eo_product', o.product_id); v('eo_method', o.method); v('eo_status', o.status || 'pending');
    v('eo_payvia', o.pay_via); v('eo_snum', o.sender_number); v('eo_strx', o.sender_trx); v('eo_date', o.created_at); v('eo_note', o.note);
    document.getElementById('eo_send').checked = false;
    new bootstrap.Modal(document.getElementById('orderModal')).show();
}
function editBal(id, name, cur) {
    document.getElementById('bal_id').value = id;
    document.getElementById('balTitle').innerText = 'Balance: ' + name;
    document.getElementById('bal_cur').innerText = cur;
    new bootstrap.Modal(document.getElementById('balModal')).show();
}
function toggleAdmin(id, isAdmin) {
    if (!confirm(isAdmin ? 'অ্যাডমিন অ্যাক্সেস সরাবেন?' : 'এই ইউজারকে অ্যাডমিন বানাবেন?')) return;
    let fd = new FormData(); fd.append('action', 'user_toggle_admin'); fd.append('id', id);
    fetch('admin.php', {method:'POST', body:fd}).then(r=>r.text()).then(r=>{ if(r.trim()==='OK') location.reload(); else alert(r); });
}
function orderAct(action, trx) {
    if (!confirm(action === 'approve_order' ? 'অর্ডার অ্যাপ্রুভ করলে ইউজারকে ফাইল চলে যাবে। নিশ্চিত?' : 'অর্ডারটি রিজেক্ট করবেন?')) return;
    let fd = new FormData(); fd.append('action', action); fd.append('trx_id', trx);
    fetch('admin.php', {method:'POST', body:fd}).then(r=>r.text()).then(r=>{ if(r.trim()==='OK') location.reload(); else alert(r); });
}
function delPm(id) {
    if (!confirm('মেথডটি মুছে ফেলবেন?')) return;
    let fd = new FormData(); fd.append('action', 'del_paymethod'); fd.append('id', id);
    fetch('admin.php', {method:'POST', body:fd}).then(r=>r.text()).then(r=>{ if(r.trim()==='OK') location.reload(); else alert(r); });
}
function testGw(btn) {
    let box = document.getElementById('gwResult'); box.innerHTML = 'পরীক্ষা চলছে...'; btn.disabled = true;
    let fd = new FormData(); fd.append('action', 'test_gateway');
    fetch('admin.php', {method:'POST', body:fd}).then(r=>r.text()).then(r=>{ box.innerHTML = r; btn.disabled = false; }).catch(()=>{ box.innerHTML = 'নেটওয়ার্ক সমস্যা'; btn.disabled = false; });
}
function clearGwLog() {
    let fd = new FormData(); fd.append('action', 'clear_gwlog');
    fetch('admin.php', {method:'POST', body:fd}).then(()=>location.reload());
}
function toggleSidebar() {
    document.getElementById('sidebar').classList.toggle('active');
    document.getElementById('sidebarOverlay').classList.toggle('active');
}

function submitForm(e, action, formId) {
    e.preventDefault();
    let fd = new FormData(document.getElementById(formId));
    fd.append('action', action);
    fetch('admin.php', { method: 'POST', body: fd }).then(r => r.text()).then(r => {
        if(r.trim() === 'OK') { location.reload(); } else { alert('System Error: ' + r); }
    });
}

function submitUpload(e, action, formId) {
    e.preventDefault();
    let form = document.getElementById(formId);
    let fd = new FormData(form);
    fd.append('action', action);
    
    let btn = form.querySelector('button[type="submit"]');
    let originalText = btn.innerHTML;
    let pContainer = document.getElementById('progressContainer_' + formId);
    let pBar = document.getElementById('progressBar_' + formId);
    
    btn.disabled = true;
    btn.innerHTML = '<i class="bi bi-arrow-repeat spin me-2"></i>Transmitting...';
    pContainer.classList.remove('d-none');
    pBar.style.width = '0%'; pBar.innerHTML = '0%';
    pBar.classList.remove('bg-danger'); pBar.classList.add('bg-primary');

    let xhr = new XMLHttpRequest();
    xhr.open('POST', 'admin.php', true);
    xhr.upload.onprogress = function(event) {
        if (event.lengthComputable) {
            let percentComplete = Math.round((event.loaded / event.total) * 100);
            pBar.style.width = percentComplete + '%'; pBar.innerHTML = percentComplete + '%';
            if (percentComplete === 100) pBar.innerHTML = 'Finalizing...';
        }
    };
    xhr.onload = function() {
        if (xhr.status === 200 && xhr.responseText.trim() === 'OK') {
            pBar.classList.remove('bg-primary'); pBar.classList.add('bg-success'); pBar.innerHTML = 'Success!';
            setTimeout(() => { location.reload(); }, 300);
        } else {
            pBar.classList.remove('bg-primary'); pBar.classList.add('bg-danger'); pBar.innerHTML = 'Error';
            alert('Upload Failed: ' + xhr.responseText);
            btn.disabled = false; btn.innerHTML = originalText;
        }
    };
    xhr.onerror = function() { alert('Network interruption.'); btn.disabled = false; btn.innerHTML = originalText; };
    xhr.send(fd);
}

// Edit & Delete Actions
function editCat(id, currentName) {
    let name = prompt("Enter new category name:", currentName);
    if(name && name !== currentName) {
        let fd = new FormData(); fd.append('id', id); fd.append('name', name); fd.append('action', 'edit_category');
        fetch('admin.php', {method:'POST', body:fd}).then(r=>r.text()).then(r=>{ if(r.trim()==='OK') location.reload(); else alert(r); });
    }
}
function delCat(id) {
    if(confirm("Are you sure you want to delete this category?")) {
        let fd = new FormData(); fd.append('id', id); fd.append('action', 'del_category');
        fetch('admin.php', {method:'POST', body:fd}).then(r=>r.text()).then(r=>{ if(r.trim()==='OK') location.reload(); else alert(r); });
    }
}

function openEditProdModal(p) {
    document.getElementById('ep_id').value = p.id;
    document.getElementById('ep_name').value = p.name;
    document.getElementById('ep_cat').value = p.category_id;
    document.getElementById('ep_price').value = p.price;
    document.getElementById('ep_coin').value = p.coin_price;
    document.getElementById('ep_desc').value = p.description;
    new bootstrap.Modal(document.getElementById('editProductModal')).show();
}

function delProd(id) {
    if(confirm("Permanently delete this product and its files?")) {
        let fd = new FormData(); fd.append('id', id); fd.append('action', 'del_product');
        fetch('admin.php', {method:'POST', body:fd}).then(r=>r.text()).then(r=>{ if(r.trim()==='OK') location.reload(); else alert(r); });
    }
}
</script>
</body>
</html>
