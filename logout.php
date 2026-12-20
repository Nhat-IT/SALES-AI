<?php
declare(strict_types=1);

require_once __DIR__.'/includes/security.php';
require_once __DIR__.'/includes/locale.php';
sales_session();
header('Cache-Control: no-store');
if (empty($_SESSION['user_id'])) {header('Location: login.php',true,303);exit;}
if (($_SERVER['REQUEST_METHOD']??'GET')!=='POST') {
 if (($_SERVER['REQUEST_METHOD']??'GET')!=='GET') {header('Allow: GET, POST');http_response_code(405);exit;}
 $home=($_SESSION['role']??null)==='super_admin'?'super_admin.php':'dashboard.php';
 ?><!doctype html><html lang="<?=sales_locale()?>"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?=ui('Đăng xuất','Sign out')?> | SALES AI</title><link rel="stylesheet" href="assets/css/style.css"><link rel="stylesheet" href="assets/css/session_extras.css?v=20261122v4"><body><main class="page-content"><section class="sales-profile-panel"><h1><?=ui('Xác nhận đăng xuất','Confirm sign-out')?></h1><form method="post" class="sales-inline-actions" data-sales-logout-confirm="skip"><input type="hidden" name="csrf" value="<?=sales_csrf_token()?>"><button class="sales-action" type="submit"><?=ui('Đăng xuất','Sign out')?></button><a href="<?=$home?>"><?=ui('Quay lại','Go back')?></a></form></section></main></body></html><?php exit;
}
if (!sales_check_csrf((string)($_POST['csrf']??''))) {http_response_code(419);exit('CSRF không hợp lệ.');}
if (!empty($_SESSION['user_id'])) {
 try { require_once __DIR__.'/includes/database.php'; $pdo=sales_db(); $q=$pdo->prepare("INSERT INTO login_events(store_id,user_id,username_attempt,event_type,ip_address,user_agent) VALUES(?,?,?,'logout',?,?)"); $q->execute([$_SESSION['store_id']??null,(int)$_SESSION['user_id'],(string)($_SESSION['username']??''),substr((string)($_SERVER['REMOTE_ADDR']??''),0,45),mb_substr((string)($_SERVER['HTTP_USER_AGENT']??''),0,255)]); } catch(Throwable $e) { error_log('Logout event: '.$e->getMessage()); }
}
$_SESSION = [];
if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', [
        'expires' => time() - 42000,
        'path' => $params['path'],
        'domain' => $params['domain'],
        'secure' => $params['secure'],
        'httponly' => $params['httponly'],
        'samesite' => $params['samesite'] ?? 'Lax',
    ]);
}
session_destroy();
header('Location: login.php',true,303);
exit;
