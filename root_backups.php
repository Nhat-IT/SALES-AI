<?php
declare(strict_types=1);
require_once __DIR__.'/includes/permissions.php';
require_super_admin();
require_once __DIR__.'/includes/phase2_backup.php';
require_once __DIR__.'/includes/store_transitions.php';
header('Cache-Control: no-store, private');
$pdo=sales_db(); $actor=(int)$_SESSION['user_id'];
function gd2_h(mixed $value):string{return sales_escape((string)$value);}
function gd2_flash(string $kind,string $message):never {$_SESSION['gd2_flash']=['kind'=>$kind,'message'=>$message];header('Location: root_backups.php',true,303);exit;}
function gd2_bytes(int $size):string{return number_format($size/1024/1024,2,',','.').' MB';}
if(isset($_GET['download'])) {
    try {
        $id=filter_var($_GET['download'],FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        if(!$id)throw new DomainException('Mã bản sao lưu không hợp lệ.');
        [$job,$payload,$path]=sales_backup_read($pdo,(int)$id);
        sales_audit('backup.download',(int)$job['store_id'],'backup_jobs',(int)$id,['size'=>filesize($path)]);
        header('Content-Type: application/octet-stream');
        header('Content-Disposition: attachment; filename="'.basename($path).'"');
        header('X-Content-Type-Options: nosniff');
        header('Content-Length: '.filesize($path));
        readfile($path);exit;
    }catch(Throwable $e){http_response_code(400);exit('Không thể tải bản sao lưu: '.gd2_h($e->getMessage()));}
}
$error='';$success='';
if($_SERVER['REQUEST_METHOD']==='POST') {
    if(!sales_check_csrf((string)($_POST['csrf_token']??'')))$error='CSRF không hợp lệ. Tải lại trang và thử lại.';
    else {
        try {
            $action=(string)($_POST['action']??'');
            if($action==='create') {
                $storeId=(int)($_POST['store_id']??0);
                $backupId=sales_backup_create($pdo,$storeId,$actor);
                gd2_flash('success','Đã tạo bản sao lưu được mã hóa #'.$backupId.' cho cửa hàng đã chọn.');
            } elseif($action==='preview') {
                $backupId=(int)($_POST['backup_id']??0);$scope=(string)($_POST['scope']??'');$recordId=(int)($_POST['record_id']??0);
                [$previewId,$plan,$job]=sales_restore_preview($pdo,$backupId,$actor,$scope,$recordId);
                header('Location: root_backups.php?preview='.$previewId,true,303);exit;
            } elseif($action==='restore') {
                $restoreId=(int)($_POST['restore_id']??0);$confirmation=(string)($_POST['confirmation']??'');
                $result=sales_restore_execute($pdo,$restoreId,$actor,$confirmation);
                gd2_flash('success','Đã khôi phục '.$result['restored'].' bản ghi bị thiếu cho "'.$result['store_name'].'". Bản sao an toàn trước khôi phục: #'.$result['safety_backup_id'].'.');
            } else throw new DomainException('Thao tác không hợp lệ.');
        } catch (Throwable $e) {
            error_log('SALES AI phase2: '.$e->getMessage());
            // Failed attempts are traceable without storing secrets or full SQL exception details.
            sales_audit('phase2.error',null,'backup_restore',null,['action'=>(string)($_POST['action']??''),'error_type'=>get_class($e)]);
            $error=$e instanceof DomainException || $e instanceof InvalidArgumentException ? $e->getMessage() : 'Thao tác không thành công. Kiểm tra log PHP và cấu hình sao lưu.';
        }
    }
}
$flash=$_SESSION['gd2_flash']??null;unset($_SESSION['gd2_flash']);
if(is_array($flash))$success=(string)($flash['message']??'');
$stores=$pdo->query('SELECT store_id,store_name,status FROM stores ORDER BY store_name,store_id')->fetchAll();
$jobs=$pdo->query("SELECT b.backup_id,b.store_id,s.store_name,b.scope_name,b.status,b.sha256,b.artifact_path,b.created_at,u.username FROM backup_jobs b JOIN stores s ON s.store_id=b.store_id LEFT JOIN users u ON u.user_id=b.requested_by ORDER BY b.backup_id DESC LIMIT 60")->fetchAll();
$restores=$pdo->query("SELECT r.restore_id,r.store_id,s.store_name,r.backup_id,r.scope_name,r.status,r.created_at,u.username FROM restore_jobs r JOIN stores s ON s.store_id=r.store_id LEFT JOIN users u ON u.user_id=r.requested_by ORDER BY r.restore_id DESC LIMIT 30")->fetchAll();
$selectedPreview=null;$previewPlan=null;$previewJob=null;
if(isset($_GET['preview'])) {
    $id=filter_var($_GET['preview'],FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
    if($id) {
        $q=$pdo->prepare("SELECT r.*,s.store_name FROM restore_jobs r JOIN stores s ON s.store_id=r.store_id WHERE r.restore_id=? AND r.requested_by=? AND r.status='previewed'");
        $q->execute([(int)$id,$actor]);$selectedPreview=$q->fetch();
        if($selectedPreview) {
            try {
                $details=json_decode((string)$selectedPreview['preview_json'],true,512,JSON_THROW_ON_ERROR);
                [$previewJob,$snapshot]=sales_backup_read($pdo,(int)$selectedPreview['backup_id']);
                $selected=sales_restore_scope_rows($snapshot,(string)$details['scope'],(int)$details['record_id']);
                $previewPlan=sales_restore_plan($pdo,(int)$selectedPreview['store_id'],$selected);
                if(!hash_equals((string)$details['fingerprint'],(string)$previewPlan['fingerprint']))$error='Dữ liệu đã đổi sau khi xem trước: cần tạo lại bản xem trước.';
                if(time()-(int)$details['created']>900)$error='Phiên xem trước đã quá 15 phút: cần tạo lại.';
            }catch(Throwable $e){$error='Không thể đọc bản xem trước: '.$e->getMessage();$previewPlan=null;}
        }
    }
}
?><!doctype html><html lang="<?=sales_locale()?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?=ui('Sao lưu & khôi phục','Backup & restore')?> | SALES AI</title>
<link rel="stylesheet" href="assets/css/style.css"><link rel="stylesheet" href="assets/css/root_admin.css?v=20261122a"><link rel="stylesheet" href="assets/css/session_extras.css?v=20261122v4"><link rel="stylesheet" href="assets/css/phase2_backups.css?v=1"></head><body><div class="app-container"><?php include __DIR__.'/includes/sidebar.php';?><main class="main-content"><?php include __DIR__.'/includes/header.php';?>
<div class="root-content gd2-backups"><section class="root-hero"><div><span class="root-eyebrow">SALES AI · PHASE 2</span><h2><?=ui('Sao lưu & khôi phục','Backup & restore')?></h2><p><?=ui('Bản sao có mã hóa, kiểm tra SHA-256 và xem trước khôi phục theo từng cửa hàng.','Encrypted tenant backups with SHA-256 integrity checks and restore previews.')?></p></div></section>
<?php if($error!==''):?><div class="gd2-feedback gd2-error" role="alert"><?=gd2_h($error)?></div><?php endif;?>
<?php if($success!==''):?><div class="gd2-feedback gd2-success" role="status"><?=gd2_h($success)?></div><?php endif;?>
<section class="panel gd2-help"><h2><?=ui('Phạm vi phục hồi an toàn','Safe restore scope')?></h2><p><?=ui('Sao lưu gồm dữ liệu của cửa hàng trong các bảng nghiệp vụ và nhật ký. Hiện tại, chức năng khôi phục chỉ THÊM các bản ghi bị thiếu: danh mục, nhà cung cấp, sản phẩm, khách hàng. Không ghi đè dữ liệu đang có; không tự sửa đơn hàng, tồn kho, mật khẩu hay lịch sử.','Backups cover tenant business data and logs. Restore currently INSERTS missing catalog and customer records only. Existing records and financial history are never overwritten.')?></p><p><?=ui('Luôn thử trên bản sao database. Khôi phục yêu cầu xem trước, nhập đúng tên cửa hàng và tạo bản sao an toàn trước khi ghi.','Test on a database copy. A restore requires a preview, matching store name, and a fresh safety backup.')?></p><p class="gd2-feedback gd2-info"><?=ui('Lưu ý: vừa sao lưu xong mà chưa mất bản ghi nào thì số lượng cần khôi phục = 0; nút khôi phục phải bị vô hiệu. Bài thử tự động an toàn có trong công cụ CLI dành cho database *_test.','Note: immediately after a backup, when nothing has been deleted, missing records = 0 and restore remains disabled. Use the safe CLI fixture on a *_test database.')?></p></section>
<div class="root-panel-grid"><section class="panel"><h2><?=ui('1. Tạo bản sao lưu' ,'1. Create backup')?></h2><form method="post" class="gd2-form"><input type="hidden" name="csrf_token" value="<?=gd2_h(sales_csrf_token())?>"><input type="hidden" name="action" value="create"><label><?=ui('Cửa hàng','Store')?> <select name="store_id" required><option value=""><?=ui('Chọn cửa hàng','Select store')?></option><?php foreach($stores as $s):?><option value="<?=(int)$s['store_id']?>"><?=gd2_h($s['store_name'])?> (<?=gd2_h(sales_store_status_label((string)$s['status']))?>)</option><?php endforeach;?></select></label><button type="submit" class="gd2-primary" data-sales-confirm="<?=ui('Tạo bản sao dữ liệu cửa hàng này?','Back up this store?')?>"><?=ui('Tạo bản sao mã hóa','Create encrypted snapshot')?></button></form></section>
<section class="panel"><h2><?=ui('2. Xem trước khôi phục','2. Preview restore')?></h2><form method="post" class="gd2-form"><input type="hidden" name="csrf_token" value="<?=gd2_h(sales_csrf_token())?>"><input type="hidden" name="action" value="preview"><label><?=ui('Bản sao lưu','Backup')?> <select name="backup_id" required><option value=""><?=ui('Chọn bản sao','Select backup')?></option><?php foreach($jobs as $job)if($job['status']==='completed'):?><option value="<?=(int)$job['backup_id']?>">#<?=(int)$job['backup_id']?> · <?=gd2_h($job['store_name'])?> · <?=gd2_h($job['created_at'])?></option><?php endif;?></select></label><label><?=ui('Phạm vi khôi phục','Restore scope')?> <select name="scope" id="gd2Scope"><option value="catalog_customers"><?=ui('Danh mục, NCC, sản phẩm, khách hàng','Catalog and customers')?></option><option value="catalog"><?=ui('Danh mục, NCC, sản phẩm','Catalog only')?></option><option value="customers"><?=ui('Khách hàng','Customers only')?></option><option value="product"><?=ui('Một sản phẩm (theo ID)','Single product by ID')?></option><option value="customer"><?=ui('Một khách hàng (theo ID)','Single customer by ID')?></option><option value="category"><?=ui('Một danh mục (theo ID)','Single category by ID')?></option><option value="supplier"><?=ui('Một nhà cung cấp (theo ID)','Single supplier by ID')?></option></select></label><label><?=ui('ID bản ghi (khi chọn khôi phục đơn lẻ)','Record ID (single record only)')?> <input type="number" name="record_id" min="1" placeholder="123"></label><button class="gd2-primary" type="submit"><?=ui('Xem trước, không thay đổi dữ liệu','Preview without modifying data')?></button></form></section></div>
<?php if($selectedPreview && $previewPlan):?><section class="panel gd2-preview" id="gd2Preview"><h2><?=ui('3. Xác nhận khôi phục','3. Confirm restore')?> – #<?=(int)$selectedPreview['restore_id']?></h2><p><strong><?=ui('Cửa hàng','Store')?>:</strong> <?=gd2_h($selectedPreview['store_name'])?></p><div class="gd2-stat-grid"><div><strong><?=number_format($previewPlan['missing'])?></strong><span><?=ui('Bản ghi thiếu sẽ thêm','Missing records to insert')?></span></div><div><strong><?=number_format($previewPlan['existing'])?></strong><span><?=ui('Đã có – giữ nguyên','Existing – untouched')?></span></div><div><strong><?=number_format($previewPlan['foreign_conflicts'])?></strong><span><?=ui('Xung đột liên cửa hàng','Cross-store key conflicts')?></span></div></div><div class="scroll"><table><thead><tr><th><?=ui('Bảng','Table')?></th><th><?=ui('Trong bản sao','Snapshot')?></th><th><?=ui('Cần khôi phục','Missing')?></th><th><?=ui('Đã có','Existing')?></th><th><?=ui('Xung đột','Conflicts')?></th></tr></thead><tbody><?php foreach($previewPlan['by_table'] as $table=>$st):?><tr><td><?=gd2_h($table)?></td><td><?=(int)$st['snapshot']?></td><td><?=(int)$st['missing']?></td><td><?=(int)$st['existing']?></td><td><?=(int)$st['foreign_conflicts']?></td></tr><?php endforeach;?></tbody></table></div>
<?php if($error==='' && $previewPlan['missing']>0 && $previewPlan['foreign_conflicts']===0):?><form method="post" class="gd2-form gd2-confirm"><input type="hidden" name="csrf_token" value="<?=gd2_h(sales_csrf_token())?>"><input type="hidden" name="action" value="restore"><input type="hidden" name="restore_id" value="<?=(int)$selectedPreview['restore_id']?>"><label><?=ui('Gõ chính xác tên cửa hàng để xác nhận','Enter exact store name to confirm')?> <input name="confirmation" required autocomplete="off" placeholder="<?=gd2_h($selectedPreview['store_name'])?>"></label><p><?=ui('Thao tác chỉ thêm bản ghi bị thiếu, tạo bản sao an toàn mới trước khi ghi và ghi audit log.','This operation only restores missing records, first creates a safety backup, and records an audit event.')?></p><button class="gd2-danger" type="submit" data-sales-confirm="<?=ui('Bạn đã kiểm tra bản xem trước và xác nhận khôi phục?','Confirm safe restore after preview?')?>"><?=ui('Xác nhận khôi phục','Confirm restore')?></button></form><?php else:?><p class="gd2-feedback gd2-warning"><?php if ($previewPlan['missing']===0): ?><?=ui('Bản sao chưa có bản ghi nào bị mất: không cần khôi phục. Để kiểm thử, hãy dùng database *_test và công cụ tools/test_restore_gd2_cli.php; không xóa dữ liệu thật.','No records from this snapshot are missing. Use the CLI test fixture on a *_test database to verify restore; do not delete live records.')?><?php elseif ($previewPlan['foreign_conflicts']>0): ?><?=ui('Có xung đột khóa chính hoặc mã vạch. Khôi phục bị chặn để bảo vệ dữ liệu; cần xử lý xung đột trên database thử nghiệm trước.','Primary-key or barcode conflicts detected. Restore is blocked to protect data.')?><?php else: ?><?=ui('Bản xem trước hết hiệu lực hoặc dữ liệu đã thay đổi. Vui lòng xem trước lại và kiểm tra thông báo lỗi ở trên.','The preview expired or data changed. Preview again and review the error above.')?><?php endif; ?></p><?php endif;?></section><?php endif;?>
<section class="panel"><h2><?=ui('Các bản sao lưu gần đây','Recent backups')?></h2><div class="scroll"><table><thead><tr><th>ID</th><th><?=ui('Cửa hàng','Store')?></th><th><?=ui('Tạo lúc','Created')?></th><th><?=ui('Trạng thái','Status')?></th><th>SHA-256</th><th><?=ui('Thao tác','Action')?></th></tr></thead><tbody><?php foreach($jobs as $job):?><tr><td>#<?=(int)$job['backup_id']?></td><td><?=gd2_h($job['store_name'])?></td><td><?=gd2_h($job['created_at'])?></td><td><?=gd2_h($job['status'])?></td><td><code title="<?=gd2_h($job['sha256']??'')?>"><?=gd2_h(substr((string)$job['sha256'],0,15))?>…</code></td><td><?php if($job['status']==='completed'):?><a class="gd2-link" href="?download=<?=(int)$job['backup_id']?>"><?=ui('Tải file','Download')?></a><?php endif;?></td></tr><?php endforeach;if(!$jobs):?><tr><td colspan="6"><?=ui('Chưa có bản sao lưu.','No backups yet.')?></td></tr><?php endif;?></tbody></table></div></section>
<section class="panel"><h2><?=ui('Lịch sử khôi phục','Restore history')?></h2><div class="scroll"><table><thead><tr><th>ID</th><th><?=ui('Cửa hàng','Store')?></th><th><?=ui('Bản sao','Backup')?></th><th><?=ui('Phạm vi','Scope')?></th><th><?=ui('Trạng thái','Status')?></th><th><?=ui('Thời gian','Created')?></th></tr></thead><tbody><?php foreach($restores as $r):?><tr><td>#<?=(int)$r['restore_id']?></td><td><?=gd2_h($r['store_name'])?></td><td>#<?=(int)$r['backup_id']?></td><td><?=gd2_h($r['scope_name'])?></td><td><?=gd2_h($r['status'])?></td><td><?=gd2_h($r['created_at'])?></td></tr><?php endforeach;if(!$restores):?><tr><td colspan="6"><?=ui('Chưa có lịch sử khôi phục.','No restore history.')?></td></tr><?php endif;?></tbody></table></div></section>
</div><?php include __DIR__.'/includes/footer.php';?></main></div><script src="assets/js/main.js"></script><script>document.querySelectorAll('[data-sales-confirm]').forEach(function(b){b.addEventListener('click',function(e){if(!confirm(b.dataset.salesConfirm))e.preventDefault()})});</script></body></html>
