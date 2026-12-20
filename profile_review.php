<?php
declare(strict_types=1);
require_once __DIR__.'/includes/permissions.php';require_roles(['store_admin']);
require_once __DIR__.'/includes/profile_requests.php';
$pdo=sales_db();$store=(int)sales_store_id();$owner=(int)$_SESSION['user_id'];
$error='';$flash=$_SESSION['review_flash']??'';unset($_SESSION['review_flash']);
if ($_SERVER['REQUEST_METHOD']==='POST') {
 if (!sales_check_csrf((string)($_POST['csrf']??''))) { http_response_code(419);exit('CSRF không hợp lệ.'); }
 try {
  $id=filter_var($_POST['request_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
  if (!$id) throw new DomainException('Mã đề xuất không hợp lệ.');
  profile_decide($pdo,$store,$owner,$id,(string)($_POST['decision']??''));
  $_SESSION['review_flash']='Đã xử lý đề xuất.';header('Location: profile_review.php',true,303);exit;
 } catch(DomainException $e) { http_response_code(409);$error=$e->getMessage(); }
 catch(Throwable $e) { http_response_code(503);error_log('Profile review: '.$e->getMessage());$error='Không thể duyệt hồ sơ. Kiểm tra migration và thử lại.'; }
}
$storeNameRequests=[];
try{$q=sales_db()->prepare('SELECT r.old_name,r.proposed_name,r.status,r.review_note,r.created_at,r.reviewed_at FROM store_name_requests r WHERE r.store_id=? ORDER BY r.request_id DESC LIMIT 50');$q->execute([$store]);$storeNameRequests=$q->fetchAll();}catch(Throwable $e){error_log('Store name profile queue: '.$e->getMessage());}
$rows=[];
try {
 $q=$pdo->prepare("SELECT r.*,u.username,u.full_name AS current_name,u.email AS current_email,u.phone AS current_phone FROM profile_requests r JOIN users u ON u.store_id=r.store_id AND u.user_id=r.user_id WHERE r.store_id=? ORDER BY (r.status='pending') DESC,r.request_id DESC LIMIT 100");
 $q->execute([$store]);$rows=$q->fetchAll();
} catch(PDOException $e) { http_response_code(503);error_log('Profile queue: '.$e->getMessage());$error='Không thể đọc hàng đợi. Kiểm tra migration_profile_requests.sql.'; }
function re($v): string {return sales_escape((string)$v);}
?>
<!doctype html><html lang="<?=sales_locale()?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?=ui('Duyệt hồ sơ','Profile approvals')?> | SALES AI</title><link rel="stylesheet" href="assets/css/style.css"><link rel="stylesheet" href="assets/css/session_extras.css?v=20261122v4"><link rel="stylesheet" href="assets/css/profile_review.css"></head><body class="profile-review-page"><div class="app-container"><?php include __DIR__.'/includes/sidebar.php';?><main class="main-content"><?php include __DIR__.'/includes/header.php';?><div class="page-content"><section class="sales-profile-panel review-panel"><h2><?=ui('Đề xuất hồ sơ của cửa hàng','Store profile requests')?></h2><p class="sales-profile-muted"><?=ui('Tối đa 100 đề xuất, ưu tiên đề xuất đang chờ. Từ chối không thay đổi hồ sơ chính.','Up to 100 requests, pending first. Rejecting a request leaves the official profile unchanged.')?></p>
<?php if($error):?><p class="sales-profile-error" role="alert"><?=re($error)?></p><?php endif;?><?php if($flash):?><p class="sales-profile-ok" role="status"><?=re($flash)?></p><?php endif;?>
<div class="sales-table-scroll review-table-wrap"><table class="sales-review-table review-table"><thead><tr><th><?=ui('Tài khoản','Account')?></th><th><?=ui('Các trường có thay đổi','Changed fields only')?></th><th><?=ui('Trạng thái','Status')?></th><th><?=ui('Thao tác','Actions')?></th></tr></thead><tbody>
<?php foreach($rows as $r):?><tr><td data-label="<?=ui('Tài khoản','Account')?>"><strong><?=re($r['username'])?></strong><br><?=re($r['submitted_at'])?></td><td data-label="<?=ui('Các trường có thay đổi','Changed fields only')?>"><?php
 $changedFields=[];
 $fields=['full_name'=>['Họ tên','Full name','current_name'],'email'=>['Email','Email','current_email'],'phone'=>['Số điện thoại','Phone','current_phone']];
 $snapshotExists=($r['before_full_name']!==null);
 foreach($fields as $field=>$meta){
  $before=$snapshotExists?($r['before_'.$field]??''):(($r['status']==='pending')?($r[$meta[2]]??''):null);
  $after=$r[$field]??'';
  if($before===null || (string)$before===(string)$after)continue;
  $changedFields[]=[$field,$meta,$before,$after];
 }
 ?><?php foreach($changedFields as [$field,$meta,$before,$after]):?>
 <div class="sales-review-change"><strong><?=ui($meta[0],$meta[1])?></strong><span class="sales-review-comparison"><span><?=re($before===''?'—':$before)?></span><span aria-hidden="true">→</span><span><?=re($after===''?'—':$after)?></span></span></div>
 <?php endforeach;?><?php if(!$changedFields):?><span class="sales-profile-muted"><?=!$snapshotExists && $r['status']!=='pending'?ui('Đề xuất cũ không lưu thông tin trước thay đổi.','Historical request: previous values unavailable.'):ui('Không có trường thay đổi','No changed fields')?></span><?php endif;?></td><td data-label="<?=ui('Trạng thái','Status')?>"><span class="review-status review-status-<?=in_array($r['status'],['approved','rejected'],true)?re($r['status']):'pending'?>"><?=match($r['status']){'approved'=>ui('Đã duyệt','Approved'),'rejected'=>ui('Từ chối','Rejected'),default=>ui('Chờ duyệt','Pending') }?></span></td><td data-label="<?=ui('Thao tác','Actions')?>">
<?php if($r['status']==='pending' && ($_SESSION['store_status']??null)==='active'): ?><form method="post" class="sales-inline-actions"><input type="hidden" name="csrf" value="<?=re(sales_csrf_token())?>"><input type="hidden" name="request_id" value="<?=re($r['request_id'])?>"><button class="sales-action" name="decision" value="approved"><?=ui('Duyệt','Approve')?></button><button class="sales-action danger" name="decision" value="rejected"><?=ui('Từ chối','Reject')?></button></form><?php endif;?><details class="sales-review-details"><summary><?=ui('Chi tiết','Details')?></summary>
<table class="sales-review-before-after"><thead><tr><th><?=ui('Thông tin','Field')?></th><th><?=ui('Trước thay đổi','Before')?></th><th><?=ui('Sau thay đổi (đề xuất)','Proposed')?></th></tr></thead><tbody>
<?php foreach($changedFields as [$field,$meta,$beforeVal,$proposedVal]):?>
<tr><th><?=ui($meta[0],$meta[1])?></th><td><?=re($beforeVal===''?'—':$beforeVal)?></td><td><?=re($proposedVal===''?'—':$proposedVal)?></td></tr>
<?php endforeach;?><?php if(!$changedFields):?><tr><td colspan="3" class="sales-profile-muted"><?=ui('Không có dữ liệu so sánh đáng tin cậy cho đề xuất cũ.','No reliable before/after comparison for this historical request.')?></td></tr><?php endif;?></tbody></table></details></td></tr><?php endforeach;?>
<?php if(!$rows):?><tr><td colspan="4"><?=ui('Không có đề xuất để hiển thị.','No requests to display.')?></td></tr><?php endif;?></tbody></table></div></section>
<section class="sales-profile-card review-panel review-history">
<h2>Hồ sơ cửa hàng gửi Root Admin</h2><p class="sales-profile-muted">Lưu lịch sử đề xuất đổi tên cửa hàng. Chỉ Root Admin có quyền quyết định; lý do từ chối được lưu để chủ cửa hàng theo dõi.</p>
<div class="sales-table-scroll review-table-wrap"><table class="sales-review-table review-table"><thead><tr><th>Thời gian gửi</th><th>Tên trước → Tên đề xuất</th><th>Kết quả</th><th>Lý do / Ghi chú</th></tr></thead><tbody>
<?php foreach($storeNameRequests as $r):?><tr><td data-label="Thời gian gửi"><?=re($r['created_at'])?></td><td data-label="Tên trước → Tên đề xuất"><strong><?=re($r['old_name'])?></strong> → <strong><?=re($r['proposed_name'])?></strong></td><td data-label="Kết quả"><span class="review-status review-status-<?=in_array($r['status'],['approved','rejected'],true)?re($r['status']):'pending'?>"><?=match($r['status']){'approved'=>'Đã duyệt','rejected'=>'Từ chối',default=>'Đang chờ Root Admin'}?></span></td><td data-label="Lý do / Ghi chú"><?=re($r['review_note']?:'—')?><?php if($r['reviewed_at']):?><small style="display:block"><?=re($r['reviewed_at'])?></small><?php endif;?></td></tr><?php endforeach; if(!$storeNameRequests):?><tr><td colspan="4">Chưa có hồ sơ thay đổi tên cửa hàng.</td></tr><?php endif;?></tbody></table></div>
</section></div><?php include __DIR__.'/includes/footer.php';?></main></div><script src="assets/js/main.js"></script></body></html>
