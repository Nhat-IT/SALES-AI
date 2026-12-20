<?php
declare(strict_types=1);
require_once __DIR__.'/includes/permissions.php';
if(!sales_authorized()){header('Location: login.php',true,303);exit;}
if(!empty($_SESSION['must_change_password'])){header('Location: change_password.php',true,303);exit;}
if(!empty($_SESSION['pin_is_set'])){header('Location: '.(sales_session_locked()?'lock_screen.php':(sales_role()==='super_admin'?'super_admin.php':'dashboard.php')),true,303);exit;}
header('Cache-Control: no-store');$error='';
if($_SERVER['REQUEST_METHOD']==='POST'){
 if(!sales_check_csrf((string)($_POST['csrf']??'')))$error='Phiên biểu mẫu không hợp lệ.';
 else {
  $pin=(string)($_POST['pin']??'');$confirm=(string)($_POST['confirm_pin']??'');$password=(string)($_POST['password']??'');
  if(!preg_match('/^[0-9]{4}$/D',$pin)||$pin!==$confirm)$error='PIN phải đúng 4 chữ số và hai lần nhập phải giống nhau.';
  elseif(preg_match('/^(0000|1111|1234|4321|2222|3333|4444|5555|6666|7777|8888|9999)$/D',$pin))$error='PIN quá dễ đoán. Hãy chọn 4 số khác.';
  else {
   $pdo=sales_db();$q=$pdo->prepare('SELECT password FROM users WHERE user_id=?');$q->execute([(int)$_SESSION['user_id']]);
   if(!password_verify($password,(string)$q->fetchColumn())){
    $_SESSION['pin_setup_fails']=(int)($_SESSION['pin_setup_fails']??0)+1;$error='Mật khẩu tài khoản không đúng.';
    if($_SESSION['pin_setup_fails']>=5){$_SESSION=[];session_regenerate_id(true);header('Location: login.php',true,303);exit;}
   }
   else {$pdo->prepare('UPDATE users SET lock_pin_hash=? WHERE user_id=?')->execute([password_hash($pin,PASSWORD_DEFAULT),(int)$_SESSION['user_id']]);$_SESSION['pin_is_set']=true;unset($_SESSION['pin_setup_fails']);$_SESSION['session_locked']=false;$_SESSION['last_verified_activity']=time();sales_audit('security.pin_setup',sales_store_id(),'users',(int)$_SESSION['user_id']);header('Location: '.(sales_role()==='super_admin'?'super_admin.php':'dashboard.php'),true,303);exit;}
  }
 }
}
?><!doctype html><html lang="<?=sales_locale()?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?=ui('Tạo PIN bảo vệ phiên','Set screen-lock PIN')?> | SALES AI</title><link rel="stylesheet" href="assets/css/style.css"><link rel="stylesheet" href="assets/css/session_extras.css?v=20261122v4"></head><body class="sales-auth-screen"><main class="sales-auth-card"><div class="sales-auth-logo">SALES AI</div><h1><?=ui('Thiết lập PIN khóa màn hình','Set up screen-lock PIN')?></h1><p><?=ui('PIN gồm 4 chữ số, dùng mở lại phiên khi bạn tạm rời quầy. PIN không thay thế mật khẩu đăng nhập. Sau 5 phút không thao tác, hệ thống sẽ khóa.','Use a four-digit PIN to unlock your session when you step away. It does not replace your account password. The session locks after five minutes of inactivity.')?></p><?php if($error):?><p role="alert" class="sales-profile-error"><?=sales_escape($error)?></p><?php endif;?><form method="post" class="sales-auth-form"><input type="hidden" name="csrf" value="<?=sales_csrf_token()?>"><label><?=ui('PIN mới (4 số)','New PIN (4 digits)')?><input type="password" name="pin" inputmode="numeric" autocomplete="new-password" maxlength="4" pattern="[0-9]{4}" required></label><label><?=ui('Nhập lại PIN','Confirm PIN')?><input type="password" name="confirm_pin" inputmode="numeric" autocomplete="new-password" maxlength="4" required></label><label><?=ui('Mật khẩu tài khoản hiện tại','Current account password')?><input type="password" name="password" autocomplete="current-password" required></label><button class="sales-action"><?=ui('Lưu PIN và tiếp tục','Save PIN and continue')?></button></form><form method="post" action="logout.php" data-sales-logout-confirm="1"><input type="hidden" name="csrf" value="<?=sales_csrf_token()?>"><button class="sales-action danger" type="submit"><?=ui('Đăng xuất','Sign out')?></button></form></main><script src="assets/js/password_visibility.js"></script><script src="assets/js/main.js"></script><script src="assets/js/locale_legacy.js?v=20261215"></script></body></html>
