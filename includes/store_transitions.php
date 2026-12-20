<?php
declare(strict_types=1);
require_once __DIR__.'/notifications.php';
function sales_store_status_label(string $state,string $language='vi'): string {
 $map=['active'=>['Đang hoạt động','Active'], 'suspended'=>['Tạm khóa','Suspended'], 'closed'=>['Đã đóng cửa','Closed']];
 return ($map[$state]??['Không xác định','Unknown'])[$language==='en'?1:0];
}
/** Atomic store state change and account lifecycle, always scoped to the selected store. */
function sales_change_store_state(PDO $pdo,int $storeId,string $action): string {
 $transitions=['suspend_store'=>'suspended','close_store'=>'closed','open_store'=>'active'];
 if(!isset($transitions[$action])||$storeId<=0)throw new DomainException('Thao tác hoặc cửa hàng không hợp lệ.');
 $next=$transitions[$action];
 $pdo->beginTransaction();
 try {
  $q=$pdo->prepare('SELECT store_name,status FROM stores WHERE store_id=? FOR UPDATE');$q->execute([$storeId]);$store=$q->fetch(PDO::FETCH_ASSOC);
  if(!$store)throw new DomainException('Cửa hàng không tồn tại.');
  $before=(string)$store['status'];
  if($before===$next)throw new DomainException('Cửa hàng đã ở trạng thái này.');
  $allowed=match($action){'suspend_store'=>['active'],'close_store'=>['active','suspended'],'open_store'=>['suspended','closed','']};
  if(!in_array($before,$allowed,true))throw new DomainException('Không thể chuyển đổi từ trạng thái hiện tại.');
  if($next==='closed'){
   // status=2 is archival, not DELETE. Previously archived users MUST remain archived on reopen.
   $q=$pdo->prepare('INSERT INTO store_closure_accounts(store_id,user_id,previous_status) SELECT store_id,user_id,status FROM users WHERE store_id=? AND status IN (0,1)');
   $q->execute([$storeId]);
   $pdo->prepare('UPDATE users SET status=2 WHERE store_id=? AND status IN (0,1)')->execute([$storeId]);
  }elseif(in_array($before,['closed',''],true)){
   $pdo->prepare('UPDATE users u JOIN store_closure_accounts c ON c.store_id=u.store_id AND c.user_id=u.user_id SET u.status=c.previous_status WHERE u.store_id=? AND u.status=2')->execute([$storeId]);
   $pdo->prepare('DELETE FROM store_closure_accounts WHERE store_id=?')->execute([$storeId]);
  }
  $pdo->prepare('UPDATE stores SET status=? WHERE store_id=?')->execute([$next,$storeId]);
  $time=(new DateTimeImmutable('now',new DateTimeZone('Asia/Ho_Chi_Minh')))->format('d/m/Y H:i:s');
  $vi='Cửa hàng "'.$store['store_name'].'" (#'.$storeId.') đã đổi trạng thái từ "'.sales_store_status_label($before).'" sang "'.sales_store_status_label($next).'" lúc '.$time.'.';
  $en='Store "'.$store['store_name'].'" (#'.$storeId.') changed from '.sales_store_status_label($before,'en').' to '.sales_store_status_label($next,'en').' at '.$time.' (GMT+7).';
  sales_audit('store.'.$next,$storeId,'stores',$storeId,['before'=>$before,'after'=>$next,'store_name'=>$store['store_name']],true);
  sales_notify_roots($pdo,$storeId,'store.'.$next,$vi,$en);
  // A closed store cannot be used until reopened. Notifications persist for restored users.
  if($next==='closed'){
   $q=$pdo->prepare("SELECT user_id FROM users WHERE store_id=? AND role='store_admin'");$q->execute([$storeId]);
   foreach($q->fetchAll(PDO::FETCH_COLUMN) as $ownerId)sales_notify($pdo,(int)$ownerId,$storeId,'store.'.$next,$vi,$en);
  }else{sales_notify_owners($pdo,$storeId,'store.'.$next,$vi,$en);}
  $pdo->commit();return $vi;
 }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
}
