<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/includes/permissions.php';
require_once dirname(__DIR__).'/includes/account_delete.php';
require_once dirname(__DIR__).'/includes/notifications.php';
header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store');
function reply(int $status,array $body): never { http_response_code($status); echo json_encode($body,JSON_UNESCAPED_UNICODE); exit; }
if(!sales_authorized())reply(401,['ok'=>false,'message'=>'Cần đăng nhập.']);
if(sales_session_locked())reply(423,['ok'=>false,'message'=>'Phiên đã khóa: nhập PIN để tiếp tục.']);
if(empty($_SESSION['pin_is_set']))reply(403,['ok'=>false,'message'=>'Cần tạo PIN khóa phiên.']);
if(($_SESSION['store_status']??null)==='suspended' && $_SERVER['REQUEST_METHOD']!=='GET')reply(403,['ok'=>false,'message'=>'Cửa hàng tạm khóa: chỉ được xem.']);
if(!empty($_SESSION['must_change_password']))reply(403,['ok'=>false,'message'=>'Phải đổi mật khẩu tạm trước.']);
if(!can_manage_users())reply(403,['ok'=>false,'message'=>'Không có quyền.']);
$pdo=sales_db(); $store=sales_store_id(); $actor=(int)$_SESSION['user_id']; $owner=sales_role()==='store_admin';
if(!$store)reply(403,['ok'=>false,'message'=>'Không có cửa hàng.']);
if($_SERVER['REQUEST_METHOD']==='GET') {
 $sql='SELECT user_id,full_name,username,email,phone,role,status,avatar_path,created_at,updated_at FROM users WHERE store_id=?';
 if(!$owner)$sql.=" AND role='employee'";
 $q=$pdo->prepare($sql.' ORDER BY user_id DESC LIMIT 500');$q->execute([$store]);$rows=$q->fetchAll();
 foreach($rows as &$r)$r['status']=match((int)$r['status']){1=>'active',2=>'deleted',default=>'inactive'};
 reply(200,['ok'=>true,'users'=>$rows]);
}
if($_SERVER['REQUEST_METHOD']!=='POST')reply(405,['ok'=>false,'message'=>'Phương thức không hỗ trợ.']);
$data=json_decode(file_get_contents('php://input'),true);
if(!is_array($data))reply(400,['ok'=>false,'message'=>'JSON không hợp lệ.']);
if(!sales_check_csrf((string)($data['csrf_token']??'')))reply(419,['ok'=>false,'message'=>'CSRF không hợp lệ.']);
$action=(string)($data['action']??'');$id=(int)($data['user_id']??0);
try {
 if(in_array($action,['create','update'],true)) {
  $name=trim((string)($data['full_name']??''));$username=trim((string)($data['username']??''));
  $email=trim((string)($data['email']??''));$phone=trim((string)($data['phone']??''));
  $role=(string)($data['role']??'employee');$status=(string)($data['status']??'active');$pass='';
  if(mb_strlen($name)<2||mb_strlen($name)>100||($email!==''&&!filter_var($email,FILTER_VALIDATE_EMAIL))||strlen($email)>100||strlen($phone)>15||!in_array($status,['active','inactive'],true))reply(422,['ok'=>false,'message'=>'Thông tin không hợp lệ.']);
  if(!in_array($role,['manager','employee'],true)||(!$owner && $role!=='employee'))reply(403,['ok'=>false,'message'=>'Không được cấp vai trò này.']);
  if($action==='create') {
   if(!preg_match('/^[a-zA-Z0-9_.-]{3,40}$/D',$username))reply(422,['ok'=>false,'message'=>'Tên đăng nhập không hợp lệ.']);
   $pass=sales_temporary_password();
   $q=$pdo->prepare('INSERT INTO users(store_id,full_name,username,password,email,phone,role,status,must_change_password) VALUES(?,?,?,?,?,?,?,?,1)');
   $q->execute([$store,$name,$username,password_hash($pass,PASSWORD_DEFAULT),$email?:null,$phone?:null,$role,$status==='active'?1:0]);
   $newUserId=(int)$pdo->lastInsertId();sales_audit('user.create',$store,'users',$newUserId);
   sales_notify($pdo,$newUserId,$store,'user.create','Tài khoản của bạn đã được tạo. Hãy đăng nhập và đổi mật khẩu tạm.','Your account was created. Please sign in and change the temporary password.');
   sales_notify_owners($pdo,$store,'user.create','Đã tạo tài khoản mới: '.$username,'New account created: '.$username,$newUserId);
   reply(200,['ok'=>true,'message'=>'Đã tạo tài khoản. Hãy bàn giao mật khẩu tạm an toàn.','temporary_password'=>$pass,'temporary_username'=>$username]);
  } else {
   $pdo->beginTransaction();
   $q=$pdo->prepare('SELECT user_id,username,role,status FROM users WHERE user_id=? AND store_id=? FOR UPDATE');$q->execute([$id,$store]);$old=$q->fetch();
   if(!$old){$pdo->rollBack();reply(404,['ok'=>false,'message'=>'Không tìm thấy tài khoản trong cửa hàng.']);}
   if($old['role']==='store_admin'||(!$owner && ($old['role']!=='employee'||$role!=='employee'))){$pdo->rollBack();reply(403,['ok'=>false,'message'=>'Không được sửa tài khoản này.']);}
   if((int)$old['status']===2){$pdo->rollBack();reply(409,['ok'=>false,'message'=>'Tài khoản đã xóa chỉ cho phép khôi phục.']);}
   if($id===$actor && $status!=='active'){$pdo->rollBack();reply(422,['ok'=>false,'message'=>'Không thể tự khóa.']);}
   $q=$pdo->prepare('UPDATE users SET full_name=?,email=?,phone=?,role=? WHERE user_id=? AND store_id=?');
   $q->execute([$name,$email?:null,$phone?:null,$role,$id,$store]);$pdo->commit();sales_audit('user.update',$store,'users',$id);sales_notify($pdo,$id,$store,'user.update','Thông tin tài khoản của bạn đã được quản trị viên cập nhật.','Your account details were updated by an administrator.');sales_notify_owners($pdo,$store,'user.update','Đã cập nhật hồ sơ tài khoản: '.$old['username'],'Account updated: '.$old['username'],$id);
  }
  reply(200,['ok'=>true,'message'=>'Đã lưu tài khoản.']);
 }
 if(in_array($action,['toggle','password','delete','restore'],true)) {
  $pdo->beginTransaction();$q=$pdo->prepare('SELECT user_id,username,role,status FROM users WHERE user_id=? AND store_id=? FOR UPDATE');$q->execute([$id,$store]);$old=$q->fetch();
  if(!$old){$pdo->rollBack();reply(404,['ok'=>false,'message'=>'Không tìm thấy tài khoản.']);}
  if($old['role']==='store_admin'||(!$owner && $old['role']!=='employee')){$pdo->rollBack();reply(403,['ok'=>false,'message'=>'Không có quyền.']);}
  if((int)$old['status']===2 && $action!=='restore'){$pdo->rollBack();reply(409,['ok'=>false,'message'=>'Tài khoản đã xóa chỉ có thể khôi phục.']);}
  if($action==='restore') {
   if(!$owner || $id===$actor){$pdo->rollBack();reply(403,['ok'=>false,'message'=>'Không có quyền khôi phục.']);}
   sales_restore_archived_account($pdo,$store,$id,$old);$pdo->commit();sales_notify($pdo,$id,$store,'user.restore','Tài khoản được khôi phục về trạng thái đã khóa. Liên hệ quản trị viên để mở khóa.','Your account was restored in a locked state. Contact an administrator to unlock it.');sales_notify_owners($pdo,$store,'user.restore','Đã khôi phục tài khoản: '.$old['username'],'Account restored: '.$old['username'],$id);reply(200,['ok'=>true,'message'=>'Đã khôi phục tài khoản về trạng thái khóa.']);
  }
  if($action==='delete') {
   if(!$owner || $id===$actor){$pdo->rollBack();reply(403,['ok'=>false,'message'=>'Không có quyền.']);}
   sales_delete_locked_account($pdo,$store,$id,$old);$pdo->commit();sales_notify_owners($pdo,$store,'user.archive','Đã lưu trữ tài khoản: '.$old['username'],'Account archived: '.$old['username'],$id);reply(200,['ok'=>true,'message'=>'Đã xóa mềm tài khoản. Chỉ còn nút Khôi phục, lịch sử vẫn được giữ.']);
  } elseif($action==='toggle') {
   if($id===$actor){$pdo->rollBack();reply(422,['ok'=>false,'message'=>'Không thể tự khóa.']);}
   $q=$pdo->prepare('UPDATE users SET status=? WHERE user_id=? AND store_id=?');$q->execute([(int)$old['status']===1?0:1,$id,$store]);
  } else {
   $pass=sales_temporary_password();
   $q=$pdo->prepare('UPDATE users SET password=?,must_change_password=1,lock_pin_hash=NULL WHERE user_id=? AND store_id=?');$q->execute([password_hash($pass,PASSWORD_DEFAULT),$id,$store]);
  }
  $pdo->commit();sales_audit('user.'.$action,$store,'users',$id);
  $storeName=(string)($_SESSION['store_name']??'cửa hàng hiện tại');
  $when=(new DateTimeImmutable('now',new DateTimeZone('Asia/Ho_Chi_Minh')))->format('d/m/Y H:i:s');
  if($action==='password') {
   $vi='Quản trị viên đã đặt lại mật khẩu cho tài khoản "'.$old['username'].'" thuộc "'.$storeName.'" lúc '.$when.'. Hãy đổi mật khẩu tạm khi đăng nhập.';
   $en='Password reset for account "'.$old['username'].'" at "'.$storeName.'" on '.$when.' (GMT+7). Change temporary password on sign-in.';
  }else{
   $before=(int)$old['status']===1?'Đang hoạt động':'Đã khóa';
   $after=(int)$old['status']===1?'Đã khóa':'Đang hoạt động';
   $vi='Trạng thái tài khoản "'.$old['username'].'" thuộc "'.$storeName.'" thay đổi từ "'.$before.'" sang "'.$after.'" lúc '.$when.'.';
   $en='Account "'.$old['username'].'" at "'.$storeName.'" changed status from "'.$before.'" to "'.$after.'" on '.$when.' (GMT+7).';
  }
  sales_notify($pdo,$id,$store,'user.'.$action,$vi,$en);
  sales_notify_owners($pdo,$store,'user.'.$action,$vi,$en,$id);
  reply(200,['ok'=>true,'message'=>'Đã cập nhật tài khoản.']+($action==='password'?['temporary_password'=>$pass,'temporary_username'=>$old['username']]:[]));
 }
 reply(400,['ok'=>false,'message'=>'Thao tác không hợp lệ.']);
} catch(DomainException $e) {if($pdo->inTransaction())$pdo->rollBack();reply(409,['ok'=>false,'message'=>$e->getMessage()]);
} catch(Throwable $e) {if($pdo->inTransaction())$pdo->rollBack();error_log('Tenant users API: '.$e->getMessage());reply(409,['ok'=>false,'message'=>'Không thể lưu dữ liệu hoặc tên đăng nhập đã tồn tại.']);}
