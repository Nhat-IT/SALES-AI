<?php
declare(strict_types=1);
require_once __DIR__.'/security.php';
require_once __DIR__.'/locale.php';
require_once __DIR__.'/database.php';
sales_session();
function sales_role(): string { return (string)($_SESSION['role']??''); }
function sales_store_id(): ?int { return isset($_SESSION['store_id']) && $_SESSION['store_id'] !== null ? (int)$_SESSION['store_id'] : null; }
/** Absolute 12h lifetime and 20-minute idle without verified activity require a full login. */
function sales_auth_expired(): bool {
 if (empty($_SESSION['user_id'])) return true;
 $now=time();
 $loginAt=(int)($_SESSION['login_at']??0);
 if ($loginAt<=0 || ($now-$loginAt)>=43200) return true;
 $last=(int)($_SESSION['last_verified_activity']??$loginAt);
 return ($now-$last)>=1200;
}
function sales_authorized(): bool {
 if (empty($_SESSION['user_id']) || sales_auth_expired()) return false;
 try {
  sales_locale_ensure_column();
  try {
   $stmt=sales_db()->prepare('SELECT u.user_id,u.full_name,u.role,u.store_id,u.status,u.must_change_password,u.lock_pin_hash,u.avatar_path,u.ui_locale,s.status AS store_status,s.store_name AS store_name FROM users u LEFT JOIN stores s ON s.store_id=u.store_id WHERE u.user_id=? LIMIT 1');
   $stmt->execute([(int)$_SESSION['user_id']]); $u=$stmt->fetch();
  } catch (Throwable $localeCol) {
   $stmt=sales_db()->prepare('SELECT u.user_id,u.full_name,u.role,u.store_id,u.status,u.must_change_password,u.lock_pin_hash,u.avatar_path,s.status AS store_status,s.store_name AS store_name FROM users u LEFT JOIN stores s ON s.store_id=u.store_id WHERE u.user_id=? LIMIT 1');
   $stmt->execute([(int)$_SESSION['user_id']]); $u=$stmt->fetch();
  }
  if (!$u || (int)$u['status']!==1) return false;
  if ($u['role']==='super_admin') { if ($u['store_id']!==null) return false; }
  elseif (!in_array($u['role'],['store_admin','manager','employee'],true) || !$u['store_id'] || !in_array($u['store_status'],['active','suspended'],true)) return false;
  $_SESSION['store_name']=(string)($u['store_name']??'');$_SESSION['avatar_path']=(string)($u['avatar_path']??''); $_SESSION['pin_is_set']=!empty($u['lock_pin_hash']); $_SESSION['full_name']=$u['full_name']; $_SESSION['store_status']=$u['store_status']; $_SESSION['must_change_password']=(int)($u['must_change_password']??0); $_SESSION['role']=$u['role']; $_SESSION['store_id']=$u['store_id']===null?null:(int)$u['store_id'];
  sales_locale_hydrate_user(isset($u['ui_locale'])?(string)$u['ui_locale']:null);
  return true;
 } catch(Throwable $e) { error_log('Tenant auth: '.$e->getMessage()); return false; }
}
function require_login(): void {
 header('Cache-Control: no-store');
 if (!sales_authorized()) {
  $_SESSION=[];
  header('Location: login.php',true,303);exit;
 }
 $page=basename($_SERVER['SCRIPT_NAME']??'');
 if (!empty($_SESSION['must_change_password']) && !in_array($page,['change_password.php','logout.php'],true)) {header('Location: change_password.php',true,303);exit;}
 if (empty($_SESSION['pin_is_set']) && !in_array($page,['pin_setup.php','logout.php'],true)) {header('Location: pin_setup.php',true,303);exit;}
 if (sales_session_locked() && !in_array($page,['lock_screen.php','logout.php'],true)) {
  if(($_SERVER['REQUEST_METHOD']??'GET')==='GET' && preg_match('/^[a-z_]+\.php$/D',$page))$_SESSION['locked_return_to']=$page;
  header('Location: lock_screen.php',true,303);exit;}
 if (sales_role()==='super_admin' && !in_array($page,['super_admin.php','root_stores.php','root_activity.php','root_backups.php','profile.php','appearance.php','settings.php','root_preview.php','logout.php','change_password.php','audit_export.php','help_center.php'],true)) {header('Location: super_admin.php',true,303);exit;}
 if(sales_role()==='employee' && in_array($page,['admin.php','products.php','categories.php','suppliers.php','purchases.php','inventory.php','forecasts.php','reports.php','users.php','profile_review.php','store_settings.php'],true)) {http_response_code(403);require dirname(__DIR__).'/403.php';exit;}
 if (($_SESSION['store_status']??null)==='suspended' && !in_array($_SERVER['REQUEST_METHOD']??'GET',['GET','HEAD'],true) && !in_array($page,['change_password.php','logout.php','settings.php'],true)) {http_response_code(403);exit('Cửa hàng tạm khóa: chỉ được xem.');}
}
function require_roles(array $roles): void { require_login(); if(in_array(sales_role(),$roles,true))return; http_response_code(403); require dirname(__DIR__).'/403.php'; exit; }
function can_manage_users(): bool { return !empty($_SESSION['user_id']) && in_array(sales_role(),['store_admin','manager'],true); }
function can_assign_roles(): bool { return sales_role()==='store_admin'; }
function can_delete_users(): bool { return sales_role()==='store_admin'; }
function can_delete_customers(): bool { return sales_role()==='store_admin'; }
function require_user_management(): void { require_roles(['store_admin','manager']); }
function require_super_admin(): void {
 require_roles(['super_admin']);
}
function sales_audit(string $action, ?int $storeId=null, ?string $targetType=null, ?int $targetId=null, ?array $details=null, bool $strict=false): void {
 try {
  $s=sales_db()->prepare('INSERT INTO audit_events(store_id,actor_user_id,action,target_type,target_id,details_json) VALUES(?,?,?,?,?,?)');
  $s->execute([$storeId,(int)($_SESSION['user_id']??0),$action,$targetType,$targetId,$details===null?null:json_encode($details,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)]);
 } catch(Throwable $e) { if ($strict) throw $e;error_log('Audit failure: '.$e->getMessage()); }
}

/** Server-enforced inactivity using last verified activity heartbeats; never trust only client overlay. */
function sales_session_locked(): bool {
 if(empty($_SESSION['user_id']))return false;
 if(!empty($_SESSION['session_locked']))return true;
 $last=(int)($_SESSION['last_verified_activity']??$_SESSION['login_at']??time());
 if(time()-$last>=300){$_SESSION['session_locked']=true;return true;}
 return false;
}
function sales_avatar_src(): string {
 $path=(string)($_SESSION['avatar_path']??'');
 return preg_match('~^uploads/avatars/user_[0-9]+_[a-f0-9]{24}\.(jpg|png|webp)$~D',$path)?$path:'';
}
