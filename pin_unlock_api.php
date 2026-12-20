<?php
declare(strict_types=1);
require_once __DIR__.'/includes/permissions.php';
header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store');
function pin_json(int $code,array $data): never {http_response_code($code);echo json_encode($data,JSON_UNESCAPED_UNICODE);exit;}
if(($_SERVER['REQUEST_METHOD']??'')!=='POST')pin_json(405,['ok'=>false]);
if(!sales_authorized())pin_json(401,['ok'=>false,'message'=>'Phiên đã kết thúc. Hãy đăng nhập lại.']);
if(!sales_check_csrf((string)($_POST['csrf']??'')))pin_json(419,['ok'=>false,'message'=>'CSRF không hợp lệ.']);
if(empty($_SESSION['pin_is_set'])||!empty($_SESSION['must_change_password']))pin_json(403,['ok'=>false,'message'=>'Cần hoàn tất bảo mật tài khoản.']);
if(!sales_session_locked())pin_json(200,['ok'=>true]);
$pin=(string)($_POST['pin']??'');$q=sales_db()->prepare('SELECT lock_pin_hash FROM users WHERE user_id=? AND status=1');$q->execute([(int)$_SESSION['user_id']]);$hash=(string)$q->fetchColumn();
if(!preg_match('/^[0-9]{4}$/D',$pin)||!password_verify($pin,$hash)){
 $_SESSION['pin_fails']=(int)($_SESSION['pin_fails']??0)+1;
 sales_audit('security.pin_failed',sales_store_id(),'users',(int)$_SESSION['user_id']);
 if($_SESSION['pin_fails']>=5){$_SESSION=[];if(ini_get('session.use_cookies')){$cookie=session_get_cookie_params();setcookie(session_name(),'',['expires'=>time()-42000,'path'=>$cookie['path'],'domain'=>$cookie['domain'],'secure'=>$cookie['secure'],'httponly'=>$cookie['httponly'],'samesite'=>$cookie['samesite']??'Lax']);}session_destroy();pin_json(401,['ok'=>false,'message'=>'Đã nhập sai 5 lần. Phiên đã kết thúc.']);}
 pin_json(422,['ok'=>false,'message'=>'PIN không chính xác. Còn '.max(0,5-$_SESSION['pin_fails']).' lần thử.']);
}
session_regenerate_id(true);$_SESSION['session_locked']=false;$_SESSION['last_verified_activity']=time();$_SESSION['pin_fails']=0;
unset($_SESSION['locked_return_to']);sales_audit('security.pin_unlock',sales_store_id(),'users',(int)$_SESSION['user_id']);
pin_json(200,['ok'=>true]);
