<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/permissions.php';
if (!empty($_SESSION['user_id']) && !sales_authorized()) $_SESSION=[];

if (!empty($_SESSION['user_id']) && sales_session_locked()) {header('Location: lock_screen.php');exit;}
if (!empty($_SESSION['user_id']) && empty($_SESSION['pin_is_set']) && empty($_SESSION['must_change_password'])) {header('Location: pin_setup.php');exit;}
if (!empty($_SESSION['user_id']) && !empty($_SESSION['must_change_password'])) { header('Location: change_password.php'); exit; }
if (!empty($_SESSION['user_id']) && in_array((string) ($_SESSION['role'] ?? ''), ['super_admin','store_admin', 'manager', 'employee'], true)) {
    header('Location: '.(($_SESSION['role']??'')==='super_admin'?'super_admin.php':'dashboard.php'));
    exit;
}

if (empty($_SESSION['login_csrf'])) {
    $_SESSION['login_csrf'] = bin2hex(random_bytes(32));
}

if(($_SERVER['REQUEST_METHOD']??'GET')==='GET' && in_array($_GET['lang']??null,['vi','en'],true)){
 sales_set_locale((string)$_GET['lang'], false);
 header('Location: login.php',true,303);exit;
}
$error = '';
$username = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim((string) ($_POST['username'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');
    $csrf = (string) ($_POST['csrf_token'] ?? '');

    if (!hash_equals((string) $_SESSION['login_csrf'], $csrf)) {
        $error = ui_raw('Phiên đăng nhập không hợp lệ. Vui lòng tải lại trang.','Invalid sign-in session. Please reload.');
    } elseif ($username === '' || $password === '') {
        $error = ui_raw('Vui lòng nhập đầy đủ tên đăng nhập và mật khẩu.','Enter both username and password.');
    } elseif (mb_strlen($username) > 50) {
        $error = ui_raw('Tên đăng nhập không hợp lệ.','Invalid username.');
    } else {
        try {
            require_once __DIR__ . '/includes/database.php';
            $pdo = sales_db();
            sales_locale_ensure_column();
            $loginSql='SELECT u.user_id,u.full_name,u.username,u.password,u.lock_pin_hash,u.must_change_password,u.role,u.status,u.store_id,u.ui_locale,s.status AS store_status FROM users u LEFT JOIN stores s ON s.store_id=u.store_id WHERE u.username = :username LIMIT 1';
            try {
            $stmt = $pdo->prepare($loginSql);
            $stmt->execute(['username' => $username]);
            } catch (Throwable $e) {
            $stmt = $pdo->prepare('SELECT u.user_id,u.full_name,u.username,u.password,u.lock_pin_hash,u.must_change_password,u.role,u.status,u.store_id,s.status AS store_status FROM users u LEFT JOIN stores s ON s.store_id=u.store_id WHERE u.username = :username LIMIT 1');
            $stmt->execute(['username' => $username]);
            }
            $user = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$user || !password_verify($password, (string) $user['password'])) {
                $error = ui_raw('Tên đăng nhập hoặc mật khẩu không chính xác.','Incorrect username or password.');
                try { sales_login_event($pdo,'login_failed',$user?:null,$username); } catch(Throwable $logError) { error_log('Login event: '.$logError->getMessage()); }
            } elseif ((int) $user['status'] !== 1) {
                $error = ui_raw('Tài khoản đã bị vô hiệu hóa. Vui lòng liên hệ quản trị viên.','Account disabled. Contact your administrator.');
            } elseif (!in_array((string) $user['role'], ['super_admin','store_admin','manager','employee'], true)) {
                $error = ui_raw('Tài khoản chưa được cấp vai trò hợp lệ.','Account has no valid role assigned.');
            } elseif (($user['role']==='super_admin' && $user['store_id']!==null) || ($user['role']!=='super_admin' && (!$user['store_id'] || !in_array($user['store_status'],['active','suspended'],true)))) {
                $error = ui_raw('Cửa hàng đã đóng hoặc tài khoản không thuộc cửa hàng hợp lệ.','Store is closed or the account is not assigned to a valid store.');
            } else {
                session_regenerate_id(true);
                $_SESSION['user_id'] = (int) $user['user_id'];
                $_SESSION['username'] = (string) $user['username'];
                $_SESSION['full_name'] = (string) $user['full_name'];
                $_SESSION['role'] = (string) $user['role'];
                $_SESSION['store_id'] = $user['store_id']===null?null:(int)$user['store_id'];
                $_SESSION['login_at'] = time();
                $_SESSION['last_verified_activity']=time();
                $_SESSION['session_locked']=false;
                $_SESSION['pin_is_set']=!empty($user['lock_pin_hash']);
                $_SESSION['must_change_password']=(int)$user['must_change_password'];
                $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
                unset($_SESSION['login_csrf']);
                sales_locale_hydrate_user(isset($user['ui_locale'])?(string)$user['ui_locale']:null);
                try { sales_login_event($pdo,'login_success',$user,$username); } catch(Throwable $logError) { error_log('Login event: '.$logError->getMessage()); }
                $postLogin = (int)$user['must_change_password']===1 ? 'change_password.php' : (empty($user['lock_pin_hash']) ? 'pin_setup.php' : ($user['role']==='super_admin' ? 'super_admin.php' : 'dashboard.php'));
                if ($user['role'] === 'store_admin' && !empty($user['store_id']) && $postLogin === 'dashboard.php') {
                    $categoryCheck = $pdo->prepare('SELECT COUNT(*) FROM categories WHERE store_id=? AND status=1');
                    $categoryCheck->execute([(int)$user['store_id']]);
                    if ((int)$categoryCheck->fetchColumn() === 0) $postLogin = 'setup.php';
                }
                header('Location: '.$postLogin);
                exit;
            }
        } catch (PDOException | RuntimeException $e) {
            error_log('SALES AI login DB error: ' . $e->getMessage());
            $error = ui_raw('Không thể kết nối hệ thống đăng nhập. Vui lòng kiểm tra MySQL và cấu hình database.','Unable to reach sign-in services. Check MySQL and database configuration.');
        }
    }
}

function sales_login_event(PDO $pdo,string $type,?array $user,string $username): void {
 $q=$pdo->prepare('INSERT INTO login_events(store_id,user_id,username_attempt,event_type,ip_address,user_agent) VALUES(?,?,?,?,?,?)');
 $q->execute([$user['store_id']??null,$user['user_id']??null,mb_substr($username,0,50),$type,substr((string)($_SERVER['REMOTE_ADDR']??''),0,45),mb_substr((string)($_SERVER['HTTP_USER_AGENT']??''),0,255)]);
}
function login_e(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="<?=sales_locale()?>">
<head>
    <meta charset="UTF-8">
    <link rel="manifest" href="manifest.json"><meta name="theme-color" content="#14325c"><meta name="apple-mobile-web-app-capable" content="yes"><link rel="apple-touch-icon" href="assets/img/icon-192.png"><meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?=ui('Đăng nhập','Sign in')?> | SALES AI</title>
    <style>
        :root { color-scheme: light; font-family: Inter, -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif; }
        * { box-sizing: border-box; }
        body { margin: 0; min-height: 100vh; background: #f1f5fb; color: #172b4d; }
        .login-layout { display: grid; grid-template-columns: minmax(0, 1fr) minmax(430px, .9fr); min-height: 100vh; }
        .hero { position: relative; display: flex; flex-direction: column; justify-content: space-between; overflow: hidden; padding: 52px clamp(30px, 6vw, 100px); color: white; background: linear-gradient(140deg, #102b67 0%, #1d4ed8 55%, #2563eb 100%); }
        .hero::before, .hero::after { content: ''; position: absolute; border: 1px solid rgba(255,255,255,.13); border-radius: 50%; pointer-events: none; }
        .hero::before { width: 600px; height: 600px; right: -330px; top: -200px; }
        .hero::after { width: 420px; height: 420px; left: -250px; bottom: -220px; }
        .brand { display: flex; align-items: center; gap: 13px; position: relative; z-index: 1; }
        .brand-mark { display: grid; place-items: center; width: 48px; height: 48px; border-radius: 15px; background: rgba(255,255,255,.18); font-size: 25px; }
        .brand strong { display: block; font-size: 22px; letter-spacing: .6px; }
        .brand small { display: block; font-size: 12px; color: #c9dcff; margin-top: 3px; }
        .hero-main { position: relative; z-index: 1; max-width: 590px; padding: 65px 0; }
        .eyebrow { display: inline-block; padding: 9px 13px; border-radius: 50px; background: rgba(255,255,255,.12); font-size: 12px; font-weight: 700; letter-spacing: .4px; }
        .hero h1 { font-size: clamp(34px, 3.7vw, 56px); line-height: 1.16; letter-spacing: -1.5px; margin: 24px 0 19px; }
        .hero-main p { font-size: 16px; line-height: 1.85; color: #d9e7ff; margin: 0; }
        .feature-list { display: grid; gap: 17px; margin-top: 35px; }
        .feature { display: flex; align-items: center; gap: 12px; font-size: 14px; color: #e7f0ff; }
        .feature-icon { display: grid; place-items: center; width: 32px; height: 32px; border-radius: 9px; background: rgba(255,255,255,.13); font-weight: 700; }
        .hero-footer { position: relative; z-index: 1; color: #c2d6ff; font-size: 12px; }
        .form-area { display: flex; align-items: center; justify-content: center; padding: 45px 26px; }
        .login-card { width: 100%; max-width: 450px; }
        .mobile-brand { display: none; color: #1d4ed8; font-size: 22px; font-weight: 800; margin-bottom: 32px; }
        .login-card h2 { margin: 0 0 10px; font-size: 31px; letter-spacing: -.7px; }
        .subtitle { color: #64748b; font-size: 14px; line-height: 1.75; margin: 0 0 34px; }
        .field { margin-bottom: 21px; }
        .field label { display: block; font-size: 13px; font-weight: 700; margin-bottom: 9px; }
        .input-wrap { position: relative; }
        .field input { width: 100%; height: 51px; border: 1px solid #d7e0ed; border-radius: 11px; padding: 0 16px; background: white; color: #172b4d; font: inherit; font-size: 14px; outline: none; transition: .2s; }
        .field input:focus { border-color: #2563eb; box-shadow: 0 0 0 4px rgba(37,99,235,.1); }
        .field input::placeholder { color: #94a3b8; }
        .password-field input { padding-right: 82px; }
        .toggle-password { position: absolute; right: 8px; top: 8px; height: 35px; padding: 0 10px; border: 0; background: #f1f5f9; color: #475569; border-radius: 7px; cursor: pointer; font-size: 12px; font-weight: 700; }
        .submit-btn { width: 100%; height: 52px; border: 0; border-radius: 11px; background: #2563eb; color: white; font: inherit; font-size: 14px; font-weight: 700; cursor: pointer; box-shadow: 0 10px 20px rgba(37,99,235,.15); margin-top: 7px; }
        .submit-btn:hover { background: #1d4ed8; }
        .error { border: 1px solid #fecaca; background: #fef2f2; color: #b91c1c; border-radius: 10px; padding: 13px 14px; font-size: 13px; line-height: 1.5; margin-bottom: 24px; }
        .note { margin-top: 27px; padding: 15px; background: #eaf1fc; color: #52657e; border-radius: 10px; font-size: 12px; line-height: 1.7; }
        .copyright { text-align: center; color: #94a3b8; font-size: 12px; margin-top: 35px; }
        @media (max-width: 900px) { .login-layout { grid-template-columns: 1fr; } .hero { display: none; } .form-area { min-height: 100vh; } .mobile-brand { display: block; } }
        @media (max-width: 480px) { .form-area { padding: 35px 22px; } .login-card h2 { font-size: 27px; } }
            .hero { --h: clamp(28px, 2.9vw, 58px); justify-content: center; gap: clamp(28px, 5vh, 60px); padding: 48px clamp(24px, 4vw, 80px) 72px; }
        .hero-head, .hero-main { position: relative; z-index: 1; width: 100%; max-width: 820px; margin: 0 auto; padding: 0; }
        .hero-head { display: flex; align-items: center; gap: clamp(14px, 1.6vw, 28px); }
        .hero-logo { flex-shrink: 0; height: calc(var(--h) * 2.4); padding: 8px 10px; background: #fff; border-radius: 16px; }
        .hero-logo img { display: block; height: 100%; width: auto; }
        .hero .hero-head h1 { font-size: var(--h); margin: 0; white-space: nowrap; }
        .hero-main p { font-size: clamp(17px, 1.35vw, 22px); }
        .hero .feature-list { gap: clamp(18px, 2.6vh, 28px); }
        .hero .feature { font-size: clamp(16px, 1.2vw, 20px); }
        .hero .feature-icon { width: 40px; height: 40px; }
        .hero-footer { position: absolute; left: 0; right: 0; bottom: 26px; text-align: center; font-size: 14px; }
        @media (min-width: 901px) { .form-area { position: relative; padding-bottom: 72px; } .form-area .copyright { position: absolute; margin: 0; left: 16px; right: 176px; bottom: 20px; } .hero-footer { bottom: 20px; } }
    </style>
</head>
<body>
<div class="login-layout">
    <aside class="hero">
        <div class="hero-head"><div class="hero-logo"><img src="assets/img/logo.png" alt="SALES AI"></div><h1><?=ui('Quản lý hiệu quả.','Efficient management.')?><br><?=ui('Dự báo thông minh.','Intelligent forecasting.')?></h1></div>
        <div class="hero-main">
            <p><?=ui('Tập trung hoạt động bán hàng, quản lý sản phẩm, tồn kho và phân tích nhu cầu trên một hệ thống thống nhất.','Centralize sales, product management, inventory and demand analysis in one system.')?></p>
            <div class="feature-list">
                <div class="feature"><span class="feature-icon">✓</span> <?=ui('Quản lý bán hàng và đơn hàng','Manage sales and orders')?></div>
                <div class="feature"><span class="feature-icon">✓</span> <?=ui('Theo dõi tồn kho và nhập hàng','Track inventory and purchases')?></div>
                <div class="feature"><span class="feature-icon">✓</span> <?=ui('Báo cáo doanh thu và dự báo nhu cầu','Revenue reporting and demand forecasting')?></div>
            </div>
        </div>
        <div class="hero-footer">© 2026 SALES AI · Đồ án tốt nghiệp - Phạm Huỳnh Nhật Ý</div>
    </aside>
    <main class="form-area">
        <div class="login-card">
            <div class="mobile-brand" style="text-align:center"><img src="assets/img/logo.png" alt="SALES AI" style="width:170px;max-width:100%;height:auto"></div>
            <h2><?=ui('Chào mừng trở lại!','Welcome back!')?></h2>
            <p class="subtitle"><?=ui('Đăng nhập bằng tài khoản được cấp để truy cập hệ thống quản lý bán hàng.','Sign in with your assigned account to access the sales management system.')?></p>
            <?php if ($error !== ''): ?>
                <div class="error" role="alert"><?= login_e($error) ?></div>
            <?php endif; ?>
            <form method="post" action="login.php" autocomplete="on">
                <input type="hidden" name="csrf_token" value="<?= login_e((string) $_SESSION['login_csrf']) ?>">
                <div class="field">
                    <label for="username"><?=ui('Tên đăng nhập','Username')?></label>
                    <div class="input-wrap"><input id="username" name="username" type="text" maxlength="50" autocomplete="username" placeholder="<?=ui('Nhập tên đăng nhập','Enter username')?>" value="<?= login_e($username) ?>" required autofocus></div>
                </div>
                <div class="field">
                    <label for="password"><?=ui('Mật khẩu','Password')?></label>
                    <div class="input-wrap password-field">
                        <input id="password" name="password" type="password" autocomplete="current-password" placeholder="<?=ui('Nhập mật khẩu','Enter password')?>" required>
                        <button class="toggle-password" type="button" id="togglePassword" aria-label="<?=ui('Hiện mật khẩu','Show password')?>"><?=ui('Hiện','Show')?></button>
                    </div>
                </div>
                <button class="submit-btn" type="submit"><?=ui('Đăng nhập →','Sign in →')?></button>
            </form>
            <div class="note"><?=ui('Bạn chưa có tài khoản hoặc quên mật khẩu? Vui lòng liên hệ quản trị viên để được hỗ trợ.','No account or forgot your password? Contact your administrator for assistance.')?></div>
            <div class="copyright">© 2026 SALES AI · Đồ án tốt nghiệp - Phạm Huỳnh Nhật Ý</div>
        </div>
    </main>
</div>
<script>
    const toggle = document.getElementById('togglePassword');
    const passwordInput = document.getElementById('password');
    toggle.addEventListener('click', function () {
        const visible = passwordInput.type === 'password';
        passwordInput.type = visible ? 'text' : 'password';
        toggle.textContent = visible ? <?=json_encode(ui_raw('Ẩn','Hide'))?> : <?=json_encode(ui_raw('Hiện','Show'))?>;
        toggle.setAttribute('aria-label', visible ? <?=json_encode(ui_raw('Ẩn mật khẩu','Hide password'))?> : <?=json_encode(ui_raw('Hiện mật khẩu','Show password'))?>);
    });
</script>
<script>
document.addEventListener('DOMContentLoaded',function(){
 const form=document.querySelector('form');if(!form)return;
 form.addEventListener('submit',function(e){
  if(!form.checkValidity())return;
  const btn=form.querySelector('button[type="submit"]');if(!btn)return;
  btn.disabled=true;btn.textContent=<?=json_encode(ui_raw('Đang đăng nhập…','Signing in…'))?>;btn.setAttribute('aria-busy','true');
 });
});
</script>
<nav class="sales-auth-lang" aria-label="<?=ui('Ngôn ngữ','Language')?>" style="position:fixed;bottom:12px;right:20px;font-size:13px;background:#ffffffed;padding:8px 12px;border-radius:10px"><a href="login.php?lang=vi">Tiếng Việt</a> · <a href="login.php?lang=en">English</a></nav><script>window.SALES_LOCALE=<?=json_encode(sales_locale())?>;</script><script src="assets/js/locale_legacy.js?v=20261215"></script></body>
</html>
