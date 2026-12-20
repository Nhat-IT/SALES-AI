<?php
declare(strict_types=1);
require_once __DIR__.'/notifications.php';
function profile_fields(array $input): array {
 $out=[];
 foreach (['full_name','email','phone'] as $key) {
  if (!is_string($input[$key]??null)) throw new DomainException('Dữ liệu hồ sơ không hợp lệ.');
  $out[$key]=trim($input[$key]);
 }
 if (mb_strlen($out['full_name'])<2 || mb_strlen($out['full_name'])>100 || preg_match('/[\x00-\x1F\x7F]/',$out['full_name']) ||
     strlen($out['email'])>100 || ($out['email']!=='' && !filter_var($out['email'],FILTER_VALIDATE_EMAIL)) ||
     ($out['phone']!=='' && !preg_match('/^\+?[0-9][0-9 .()-]{5,14}$/D',$out['phone'])) || strlen($out['phone'])>15) {
  throw new DomainException('Kiểm tra họ tên, email và số điện thoại.');
 }
 return [$out['full_name'],$out['email']?:null,$out['phone']?:null];
}
function profile_fingerprint(array $row): string {
 return hash('sha256', serialize([$row['full_name'],$row['email'],$row['phone']]));
}
function profile_locked_user(PDO $pdo,int $store,int $user): array {
 $q=$pdo->prepare('SELECT full_name,email,phone,role,status FROM users WHERE store_id=? AND user_id=? FOR UPDATE');
 $q->execute([$store,$user]);$row=$q->fetch();
 if (!$row || (int)$row['status']!==1) throw new DomainException('Không tìm thấy tài khoản đang hoạt động trong cửa hàng.');
 return $row;
}
function profile_write(PDO $pdo,int $store,int $user,array $fields): void {
 $pdo->prepare('UPDATE users SET full_name=?,email=?,phone=? WHERE store_id=? AND user_id=?')->execute([...$fields,$store,$user]);
}
function profile_lock_open_store(PDO $pdo,int $store): void {
 $q=$pdo->prepare('SELECT status FROM stores WHERE store_id=? FOR UPDATE');$q->execute([$store]);
 if ($q->fetchColumn()!=='active') throw new DomainException('Cửa hàng không hoạt động: không thể thay đổi hồ sơ.');
}
function profile_submit(PDO $pdo,int $store,int $user,array $fields): string {
 $pdo->beginTransaction();
 try {
  profile_lock_open_store($pdo,$store);
  $row=profile_locked_user($pdo,$store,$user);
  if (profile_fingerprint($row)===profile_fingerprint(array_combine(['full_name','email','phone'],$fields))) throw new DomainException('Thông tin chưa thay đổi.');
  if ($row['role']==='store_admin') {
   profile_write($pdo,$store,$user,$fields);
   sales_audit('profile.update',$store,'users',$user,null,true);
   sales_notify($pdo,$user,$store,'profile.updated','Thông tin hồ sơ của bạn đã được cập nhật.','Your profile information was updated.');
   $pdo->commit();$_SESSION['full_name']=$fields[0];return 'Đã cập nhật hồ sơ.';
  }
  if (!in_array($row['role'],['employee','manager'],true)) throw new DomainException('Vai trò không hỗ trợ nộp hồ sơ.');
  $q=$pdo->prepare("SELECT 1 FROM profile_requests WHERE store_id=? AND user_id=? AND status='pending' LIMIT 1 FOR UPDATE");$q->execute([$store,$user]);
  if ($q->fetchColumn()) throw new DomainException('Bạn đã có hồ sơ chờ duyệt.');
  $pdo->prepare('INSERT INTO profile_requests(store_id,user_id,full_name,email,phone,base_fingerprint,before_full_name,before_email,before_phone) VALUES(?,?,?,?,?,?,?,?,?)')->execute([$store,$user,...$fields,profile_fingerprint($row),$row['full_name'],$row['email'],$row['phone']]);
  sales_audit('profile.submit',$store,'profile_requests',(int)$pdo->lastInsertId(),null,true);
  sales_notify_owners($pdo,$store,'profile.submitted','Có đề xuất cập nhật hồ sơ mới cần duyệt.','A new profile change request is awaiting your review.');
  $pdo->commit();return 'Đã nộp hồ sơ. Thông tin chính thức chưa thay đổi.';
 } catch(Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
}
function profile_decide(PDO $pdo,int $store,int $owner,int $request,string $decision): void {
 if (!in_array($decision,['approved','rejected'],true)) throw new DomainException('Quyết định không hợp lệ.');
 $pdo->beginTransaction();
 try {
  profile_lock_open_store($pdo,$store);
  $q=$pdo->prepare('SELECT user_id FROM profile_requests WHERE store_id=? AND request_id=?');$q->execute([$store,$request]);$user=(int)$q->fetchColumn();
  if (!$user || $user===$owner) throw new DomainException('Không tìm thấy đề xuất trong cửa hàng.');
  // Lock both accounts in stable order; check the reviewer again inside the transaction.
  $ids=[$owner,$user];sort($ids);$accounts=[];
  foreach($ids as $id) {
   $q=$pdo->prepare('SELECT full_name,email,phone,role,status FROM users WHERE store_id=? AND user_id=? FOR UPDATE');$q->execute([$store,$id]);$accounts[$id]=$q->fetch();
  }
  if (($accounts[$owner]['role']??null)!=='store_admin' || (int)$accounts[$owner]['status']!==1) throw new DomainException('Không có quyền duyệt hồ sơ.');
  $q=$pdo->prepare("SELECT * FROM profile_requests WHERE store_id=? AND request_id=? AND status='pending' FOR UPDATE");$q->execute([$store,$request]);$proposal=$q->fetch();
  if (!$proposal) throw new DomainException('Đề xuất đã được xử lý hoặc không tồn tại.');
  if ($decision==='approved') {
   $row=$accounts[$user];
   if (!$row || (int)$row['status']!==1 || !in_array($row['role'],['manager','employee'],true)) throw new DomainException('Tài khoản không còn đủ điều kiện. Bạn có thể từ chối đề xuất.');
   if (!hash_equals($proposal['base_fingerprint'],profile_fingerprint($row))) throw new DomainException('Hồ sơ chính đã thay đổi. Từ chối đề xuất cũ và yêu cầu nộp lại.');
   profile_write($pdo,$store,$user,[$proposal['full_name'],$proposal['email'],$proposal['phone']]);
  }
  $pdo->prepare('UPDATE profile_requests SET status=?,decided_by=?,decided_at=CURRENT_TIMESTAMP WHERE store_id=? AND request_id=?')->execute([$decision,$owner,$store,$request]);
  $changed=[];foreach(['full_name'=>'Họ tên','email'=>'Email','phone'=>'Số điện thoại'] as $field=>$label){if((string)($accounts[$user][$field]??'')!==(string)($proposal[$field]??''))$changed[]=$label;}
  sales_audit('profile.'.$decision,$store,'profile_requests',$request,['changed_fields'=>$changed],true);
  sales_notify($pdo,$user,$store,'profile.'.$decision,$decision==='approved'?'Yêu cầu thay đổi thông tin '.implode(', ',$changed).' đã được duyệt.':'Yêu cầu cập nhật hồ sơ của bạn đã bị từ chối.',$decision==='approved'?'Your changes to '.implode(', ',$changed).' were approved.':'Your profile change request was rejected.');
  $pdo->commit();
 } catch(Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack();throw $e; }
}
