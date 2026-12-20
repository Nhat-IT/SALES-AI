<?php
declare(strict_types=1);
require_once __DIR__.'/includes/permissions.php';
if(!sales_authorized()){header('Location: login.php');exit;}
if(empty($_SESSION['must_change_password'])){header('Location: '.(sales_role()==='super_admin'?'super_admin.php':'dashboard.php'));exit;}
$err='';
if($_SERVER['REQUEST_METHOD']==='POST'){
 if(!sales_check_csrf((string)($_POST['csrf']??'')))$err='Phiên biểu mẫu không hợp lệ.';
 else {
  $old=(string)($_POST['current']??'');$new=(string)($_POST['new']??'');$confirm=(string)($_POST['confirm']??'');
  $q=sales_db()->prepare('SELECT password FROM users WHERE user_id=?');$q->execute([(int)$_SESSION['user_id']]);$hash=(string)$q->fetchColumn();
  if(!password_verify($old,$hash))$err='Mật khẩu tạm không đúng.';
  elseif($new!==$confirm)$err='Mật khẩu xác nhận không khớp.';
  elseif(strlen($new)<12||strlen($new)>128||!preg_match('/[A-Z]/',$new)||!preg_match('/[a-z]/',$new)||!preg_match('/[0-9]/',$new))$err='Mật khẩu mới cần 12–128 ký tự, có chữ hoa, chữ thường và số.';
  elseif(password_verify($new,$hash))$err='Mật khẩu mới phải khác mật khẩu tạm.';
  else {
   $q=sales_db()->prepare('UPDATE users SET password=?,must_change_password=0 WHERE user_id=? AND must_change_password=1');
   $q->execute([password_hash($new,PASSWORD_DEFAULT),(int)$_SESSION['user_id']]);
   $_SESSION['must_change_password']=0;session_regenerate_id(true);sales_audit('password.first_change',sales_store_id(),'users',(int)$_SESSION['user_id']);
   require_once __DIR__.'/includes/notifications.php';sales_notify(sales_db(),(int)$_SESSION['user_id'],sales_store_id(),'password.first_change','Đã đổi mật khẩu tạm thành mật khẩu cá nhân.','Temporary password changed to a personal password.');
   header('Location: '.(empty($_SESSION['pin_is_set'])?'pin_setup.php':(sales_role()==='super_admin'?'super_admin.php':'dashboard.php')));exit;
  }
 }
}
function cp_e($v){return htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
?><!doctype html><html lang="<?=sales_locale()?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?=ui('Đổi mật khẩu lần đầu','First-time password change')?> | SALES AI</title><style>body{font:16px system-ui;background:#f1f5fb;color:#172b4d;margin:0;display:grid;place-items:center;min-height:100vh}.card{width:min(440px,92vw);background:white;border-radius:16px;padding:28px;box-shadow:0 8px 25px #1e3a8a20}label{display:block;margin:15px 0 6px;font-weight:600}input{width:100%;box-sizing:border-box;padding:12px;border:1px solid #cbd5e1;border-radius:9px;font:inherit}.password-wrap{position:relative}.password-wrap input{padding-right:55px}.password-wrap button{position:absolute;right:5px;top:5px;background:#e2e8f0;color:#172b4d;width:44px;padding:7px}.submit{margin-top:20px;width:100%}button{border:0;background:#2563eb;color:white;border-radius:9px;padding:12px;cursor:pointer}.err{color:#b91c1c} .sales-eye-wrap{display:block;position:relative;width:100%}.sales-eye-wrap>input{width:100%;padding-right:52px;box-sizing:border-box}.sales-eye-button{position:absolute;right:5px;top:50%;transform:translateY(-50%);background:#e2e8f0;color:#334155;border:0;padding:6px;border-radius:6px;cursor:pointer}</style></head><body><main class="card"><h2><?=ui('Đổi mật khẩu lần đầu','First-time password change')?></h2><p><?=ui('Bạn đang dùng mật khẩu tạm. Hãy đổi mật khẩu trước khi sử dụng hệ thống.','You are using a temporary password. Change it before using the system.')?></p><?php if($err):?><p class="err"><?=cp_e($err)?></p><?php endif;?><form method="post"><input type="hidden" name="csrf" value="<?=cp_e(sales_csrf_token())?>"><label><?=ui('Mật khẩu tạm','Temporary password')?></label><input type="password" name="current" autocomplete="current-password" required><label><?=ui('Mật khẩu mới','New password')?></label><input type="password" name="new" autocomplete="new-password" minlength="12" maxlength="128" required><label><?=ui('Xác nhận mật khẩu','Confirm password')?></label><input type="password" name="confirm" autocomplete="new-password" required><button class="submit"><?=ui('Đổi mật khẩu và tiếp tục','Change password and continue')?></button></form><p><form method="post" action="logout.php" data-sales-logout-confirm="1"><input type="hidden" name="csrf" value="<?=cp_e(sales_csrf_token())?>"><button class="submit" type="submit" style="background:#64748b"><?=ui('Đăng xuất','Sign out')?></button></form></p></main><script src="assets/js/password_visibility.js"></script><script src="assets/js/main.js"></script><script src="assets/js/locale_legacy.js?v=20261215"></script></body></html>
