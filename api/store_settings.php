<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/includes/permissions.php';
require_once dirname(__DIR__).'/includes/notifications.php';
require_once dirname(__DIR__).'/includes/banks.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
function store_json(int $code, array $payload): never {
    http_response_code($code);
    echo json_encode($payload,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);exit;
}
if (empty($_SESSION['user_id'])) store_json(401,['ok'=>false,'error'=>'Vui lòng đăng nhập.']);
if (!sales_authorized()) store_json(401,['ok'=>false,'error'=>'Phiên không còn hợp lệ.']);
if (!empty($_SESSION['must_change_password']) || empty($_SESSION['pin_is_set']) || sales_session_locked()) store_json(423,['ok'=>false,'error'=>'Cần mở khóa hoặc hoàn tất bảo mật phiên.']);
if (sales_role()!=='store_admin') store_json(403,['ok'=>false,'error'=>'Chỉ chủ cửa hàng được sửa cấu hình.']);
if (($_SESSION['store_status']??'')!=='active') store_json(403,['ok'=>false,'error'=>'Cửa hàng đang tạm khóa hoặc đã đóng.']);
if (($_SERVER['REQUEST_METHOD']??'')!=='POST') store_json(405,['ok'=>false,'error'=>'Phương thức không hỗ trợ.']);
if(!sales_check_csrf((string)($_POST['csrf_token']??'')))store_json(419,['ok'=>false,'error'=>'Phiên biểu mẫu hết hạn. Tải lại trang.']);
$storeId=sales_store_id();if(!$storeId)store_json(403,['ok'=>false,'error'=>'Tài khoản không thuộc cửa hàng.']);
$action=(string)($_POST['action']??'');$pdo=sales_db();
try {
    if($action==='store') {
        $name=trim((string)($_POST['name']??''));$phone=trim((string)($_POST['phone']??''));
        $email=trim((string)($_POST['email']??''));$address=trim((string)($_POST['address']??''));
        if(mb_strlen($name)>150||mb_strlen($name)<2||mb_strlen($phone)>20||mb_strlen($email)>150||mb_strlen($address)>255 || ($email!==''&&!filter_var($email,FILTER_VALIDATE_EMAIL)))store_json(422,['ok'=>false,'error'=>'Thông tin cửa hàng không hợp lệ.']);
        if($phone!==''&&!preg_match('/^[0-9+(). \-]{8,20}$/D',$phone))store_json(422,['ok'=>false,'error'=>'Số điện thoại không hợp lệ.']);
        $pdo->beginTransaction();
        // Khóa bản ghi cửa hàng để không thể nộp hai yêu cầu đổi tên đồng thời.
        $q=$pdo->prepare("SELECT store_name FROM stores WHERE store_id=? AND status='active' FOR UPDATE");
        $q->execute([$storeId]);$oldName=$q->fetchColumn();
        if($oldName===false)throw new DomainException('Cửa hàng không hoạt động.');
        $q=$pdo->prepare("UPDATE stores SET contact_phone=?,contact_email=?,address=? WHERE store_id=? AND status='active'");
        $q->execute([$phone?:null,$email?:null,$address?:null,$storeId]);
        $requested=false;
        if($name!==$oldName){
            $pending=$pdo->prepare("SELECT request_id FROM store_name_requests WHERE store_id=? AND status='pending' LIMIT 1 FOR UPDATE");
            $pending->execute([$storeId]);
            if($pending->fetchColumn())throw new DomainException('Đã có yêu cầu đổi tên đang chờ Root Admin duyệt.');
            $create=$pdo->prepare("INSERT INTO store_name_requests(store_id,requested_by,old_name,proposed_name) VALUES(?,?,?,?)");
            $create->execute([$storeId,(int)$_SESSION['user_id'],$oldName,$name]);
            $requestId=(int)$pdo->lastInsertId();
            sales_audit('store.name.requested',$storeId,'store_name_requests',$requestId,['before'=>$oldName,'proposed'=>$name],true);
            sales_notify_roots($pdo,$storeId,'store.name.requested','Cửa hàng "'.$oldName.'" đề nghị đổi tên thành "'.$name.'". Yêu cầu chờ phê duyệt.','Store "'.$oldName.'" requested a name change to "'.$name.'". Approval pending.');
            $requested=true;
        }
        sales_audit('store.settings.updated',$storeId,'stores',$storeId,['fields'=>['contact_phone','contact_email','address']],true);
        $pdo->commit();
        store_json(200,['ok'=>true,'message'=>$requested?'Đã lưu liên hệ. Yêu cầu đổi tên đã gửi Root Admin duyệt; tên hiện tại chưa thay đổi.':'Đã lưu thông tin cửa hàng.','name'=>$oldName,'name_pending'=>$requested]);
    }
    if($action==='business') store_json(403,['ok'=>false,'error'=>'Lĩnh vực kinh doanh được Root Admin xác định khi tạo cửa hàng; chủ cửa hàng không được thay đổi.']);
    if($action==='bank') {
        $bin=trim((string)($_POST['bank_bin']??''));$account=trim((string)($_POST['account_number']??''));
        $holder=trim((string)($_POST['account_holder']??''));$note=trim((string)($_POST['transfer_note']??''));
        if(!array_key_exists($bin,sales_banks())||!preg_match('/^[0-9]{6,19}$/D',$account)||mb_strlen($holder)<3||mb_strlen($holder)>100||mb_strlen($note)>100)store_json(422,['ok'=>false,'error'=>'Vui lòng chọn ngân hàng hỗ trợ, nhập số tài khoản 6–19 số và tên chủ tài khoản 3–100 ký tự.']);
        $q=$pdo->prepare('INSERT INTO store_payment_settings(store_id,bank_bin,account_number,account_holder,transfer_note) VALUES(?,?,?,?,?) ON DUPLICATE KEY UPDATE bank_bin=VALUES(bank_bin),account_number=VALUES(account_number),account_holder=VALUES(account_holder),transfer_note=VALUES(transfer_note)');
        $q->execute([$storeId,$bin,$account,$holder,$note?:null]);
        sales_audit('store.bank.updated',$storeId,'store_payment_settings',$storeId,['bank_bin'=>$bin,'account_last4'=>substr($account,-4)],true);
        store_json(200,['ok'=>true,'message'=>'Đã lưu thông tin chuyển khoản. Vui lòng thử QR bằng ứng dụng ngân hàng trước khi dùng thật.']);
    }
    store_json(422,['ok'=>false,'error'=>'Thao tác không hỗ trợ.']);
} catch(DomainException $e) {if($pdo->inTransaction())$pdo->rollBack();store_json(422,['ok'=>false,'error'=>$e->getMessage()]);}
catch(Throwable $e) {if($pdo->inTransaction())$pdo->rollBack();error_log('store_settings api: '.$e->getMessage());store_json(500,['ok'=>false,'error'=>'Không thể lưu dữ liệu. Kiểm tra migration và nhật ký PHP.']);}
