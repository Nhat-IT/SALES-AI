<?php
declare(strict_types=1);
require_once __DIR__.'/includes/permissions.php';
if(!sales_authorized()){header('Location: login.php',true,303);exit;}
if(empty($_SESSION['must_change_password'])&&empty($_SESSION['pin_is_set'])){header('Location: pin_setup.php',true,303);exit;}
if(!empty($_SESSION['must_change_password'])){header('Location: change_password.php',true,303);exit;}
header('Cache-Control: no-store, no-cache, must-revalidate');header('Pragma: no-cache');
if(!sales_session_locked()) {header('Location: '.sales_resume_route(),true,303);exit;}
function sales_resume_route(): string {
 $route=(string)($_SESSION['locked_return_to']??'');unset($_SESSION['locked_return_to']);
 $allowed=sales_role()==='super_admin'?['super_admin.php','root_stores.php','root_activity.php','root_backups.php','root_preview.php','profile.php','settings.php']:['dashboard.php','products.php','categories.php','customers.php','suppliers.php','sales.php','purchases.php','inventory.php','forecasts.php','reports.php','users.php','profile.php','settings.php','store_settings.php','profile_review.php','admin.php','help_center.php','barcodes.php','sales_history.php'];
 return in_array($route,$allowed,true)?$route:(sales_role()==='super_admin'?'super_admin.php':'dashboard.php');
}
$error='';
if(($_SERVER['REQUEST_METHOD']??'')==='POST'){
 if(!sales_check_csrf((string)($_POST['csrf']??'')))$error='Phiên biểu mẫu không hợp lệ.';
 else {
  $pin=(string)($_POST['pin']??'');$q=sales_db()->prepare('SELECT lock_pin_hash FROM users WHERE user_id=? AND status=1');$q->execute([(int)$_SESSION['user_id']]);$hash=(string)$q->fetchColumn();
  if(!preg_match('/^[0-9]{4}$/D',$pin)||!password_verify($pin,$hash)){
   $_SESSION['pin_fails']=(int)($_SESSION['pin_fails']??0)+1;$error='PIN không chính xác. Còn '.max(0,5-(int)$_SESSION['pin_fails']).' lần thử.';
   sales_audit('security.pin_failed',sales_store_id(),'users',(int)$_SESSION['user_id']);
   if($_SESSION['pin_fails']>=5){$_SESSION=[];if(ini_get('session.use_cookies')){$cookie=session_get_cookie_params();setcookie(session_name(),'',['expires'=>time()-42000,'path'=>$cookie['path'],'domain'=>$cookie['domain'],'secure'=>$cookie['secure'],'httponly'=>$cookie['httponly'],'samesite'=>$cookie['samesite']??'Lax']);}session_destroy();header('Location: login.php?locked=1',true,303);exit;}
  }else {
   session_regenerate_id(true);$_SESSION['session_locked']=false;$_SESSION['pin_fails']=0;$_SESSION['last_verified_activity']=time();
   sales_audit('security.pin_unlock',sales_store_id(),'users',(int)$_SESSION['user_id']);
   header('Location: '.sales_resume_route(),true,303);exit;
  }
 }
}
?><!doctype html><html lang="<?=sales_locale()?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?=ui('Phiên đã khóa','Session locked')?> | SALES AI</title><link rel="stylesheet" href="assets/css/style.css"><link rel="stylesheet" href="assets/css/session_extras.css?v=20261122v4"></head><body class="sales-auth-screen"><main class="sales-auth-card"><div class="sales-auth-logo">SALES AI · <span>🔒</span></div><h1><?=ui('Phiên làm việc đã tạm khóa','Session locked due to inactivity')?></h1><p><strong><?=sales_escape((string)($_SESSION['full_name']??''))?></strong> <?=ui('· Nhập PIN 4 số để tiếp tục, hoặc đăng xuất để nhân viên khác sử dụng máy.','· Enter your four-digit PIN to continue, or sign out to let another employee use this device.')?></p><?php if($error):?><p role="alert" class="sales-profile-error"><?=sales_escape($error)?></p><?php endif;?><form method="post" class="sales-auth-form"><input type="hidden" name="csrf" value="<?=sales_csrf_token()?>"><label><?=ui('PIN 4 số','4-digit PIN')?><input name="pin" type="password" autofocus required inputmode="numeric" maxlength="4" pattern="[0-9]{4}" autocomplete="off"></label><button class="sales-action"><?=ui('Mở khóa phiên','Unlock session')?></button></form><form method="post" action="logout.php" data-sales-logout-confirm="1"><input type="hidden" name="csrf" value="<?=sales_csrf_token()?>"><button class="sales-action danger" style="width:100%" type="submit"><?=ui('Đăng xuất và đóng phiên','Sign out and close session')?></button></form><p class="sales-auth-hint"><?=ui('Nhập sai 5 lần sẽ kết thúc phiên. Khi đó cần đăng nhập lại bằng mật khẩu tài khoản.','Five incorrect PIN attempts will end the session. Sign in again with your password.')?></p></main><script src="assets/js/password_visibility.js"></script><script src="assets/js/main.js"></script><script src="assets/js/locale_legacy.js?v=20261215"></script></body></html>
