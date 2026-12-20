<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/includes/permissions.php';
header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store');
function nreply(int $code,array $payload): never {http_response_code($code);echo json_encode($payload,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);exit;}
if(!sales_authorized())nreply(401,['ok'=>false,'message'=>'Cần đăng nhập.']);
if(!empty($_SESSION['must_change_password'])||empty($_SESSION['pin_is_set']))nreply(403,['ok'=>false,'message'=>'Cần hoàn tất bảo mật tài khoản.']);
if(sales_session_locked())nreply(423,['ok'=>false,'message'=>'Phiên đang bị khóa.']);
require_once dirname(__DIR__).'/includes/notification_formatter.php';
$pdo=sales_db();$id=(int)$_SESSION['user_id'];
if($_SERVER['REQUEST_METHOD']==='GET') {
 $q=$pdo->prepare('SELECT n.notification_id,n.store_id,n.event_key,n.message_vi,n.message_en,n.created_at,n.read_at,s.store_name,u.username AS recipient_username FROM user_notifications n LEFT JOIN stores s ON s.store_id=n.store_id LEFT JOIN users u ON u.user_id=n.recipient_user_id WHERE n.recipient_user_id=? ORDER BY n.notification_id DESC LIMIT 50');$q->execute([$id]);
 $rows=$q->fetchAll();
 // Historical old generic notifications: recover a snapshot ONLY when exactly one close-time audit entry matches.
 $lookup=$pdo->prepare("SELECT details_json FROM audit_events WHERE store_id=? AND action=? AND target_type=? AND target_id=? AND occurred_at BETWEEN DATE_SUB(?, INTERVAL 1 SECOND) AND DATE_ADD(?, INTERVAL 1 SECOND) AND details_json IS NOT NULL ORDER BY audit_id DESC LIMIT 2");
 foreach($rows as &$notification){
  $audit=null;$vi=(string)$notification['message_vi'];
  if((str_contains($vi,'Trạng thái cửa hàng #')||str_contains($vi,'Trạng thái tài khoản chủ cửa hàng của bạn')) && !empty($notification['store_id'])){
   $storeEvent=str_contains($vi,'Trạng thái cửa hàng #');
   $key=(string)$notification['event_key'];
   if(preg_match('/^(store\.(?:closed|suspended|active)|owner\.toggle)$/',$key)){
    $targetType=$storeEvent?'stores':'users';$targetId=$storeEvent?(int)$notification['store_id']:(int)$id;
    $lookup->execute([(int)$notification['store_id'],$key,$targetType,$targetId,$notification['created_at'],$notification['created_at']]);
    $found=$lookup->fetchAll(PDO::FETCH_COLUMN);
    if(count($found)===1){$decoded=json_decode((string)$found[0],true);if(is_array($decoded))$audit=$decoded;}
   }
  }
  $notification=sales_notification_format($notification,$audit);
  // The client only needs the descriptive store name, not its internal numeric ID.
  unset($notification['store_id']);
 }
 unset($notification);
 $c=$pdo->prepare('SELECT COUNT(*) FROM user_notifications WHERE recipient_user_id=? AND read_at IS NULL');$c->execute([$id]);
 nreply(200,['ok'=>true,'notifications'=>$rows,'unread'=>(int)$c->fetchColumn()]);
}
if($_SERVER['REQUEST_METHOD']!=='POST')nreply(405,['ok'=>false]);
$data=json_decode(file_get_contents('php://input'),true);if(!is_array($data)||!sales_check_csrf((string)($data['csrf']??'')))nreply(419,['ok'=>false,'message'=>'CSRF không hợp lệ.']);
$which=(string)($data['action']??'');
if($which==='read_one') {
 $notificationId=filter_var($data['notification_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
 if(!$notificationId)nreply(422,['ok'=>false,'message'=>'Thông báo không hợp lệ.']);
 $pdo->prepare('UPDATE user_notifications SET read_at=COALESCE(read_at,NOW()) WHERE notification_id=? AND recipient_user_id=?')->execute([$notificationId,$id]);
 nreply(200,['ok'=>true]);
}
if($which==='read_all'){$pdo->prepare('UPDATE user_notifications SET read_at=NOW() WHERE recipient_user_id=? AND read_at IS NULL')->execute([$id]);nreply(200,['ok'=>true]);}
nreply(400,['ok'=>false]);
