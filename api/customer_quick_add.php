<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/includes/permissions.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');
function customer_json(int $status,array $data): never {http_response_code($status);echo json_encode($data,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);exit;}
if(($_SERVER['REQUEST_METHOD']??'GET')!=='POST')customer_json(405,['ok'=>false,'message'=>'Chỉ hỗ trợ POST.']);
if(!sales_authorized())customer_json(401,['ok'=>false,'message'=>'Vui lòng đăng nhập.']);
if(!in_array(sales_role(),['store_admin','manager','employee'],true))customer_json(403,['ok'=>false,'message'=>'Không có quyền thêm khách hàng.']);
if(!empty($_SESSION['must_change_password'])||empty($_SESSION['pin_is_set'])||sales_session_locked())customer_json(423,['ok'=>false,'message'=>'Mở khóa phiên trước khi thao tác.']);
if(($_SESSION['store_status']??'')!=='active')customer_json(403,['ok'=>false,'message'=>'Cửa hàng tạm khóa hoặc đóng.']);
$store=sales_store_id();if(!$store)customer_json(403,['ok'=>false,'message'=>'Tài khoản không thuộc cửa hàng.']);
$raw=file_get_contents('php://input');if($raw===false||strlen($raw)>10000)customer_json(413,['ok'=>false,'message'=>'Dữ liệu vượt giới hạn.']);
$data=json_decode($raw,true);if(!is_array($data))customer_json(400,['ok'=>false,'message'=>'Dữ liệu không hợp lệ.']);
if(!sales_check_csrf((string)($data['csrf']??'')))customer_json(419,['ok'=>false,'message'=>'Phiên biểu mẫu hết hạn. Vui lòng tải lại trang.']);
$name=trim((string)($data['name']??''));$phone=trim((string)($data['phone']??''));$email=trim((string)($data['email']??''));$address=trim((string)($data['address']??''));
if($name===''||mb_strlen($name)>100)customer_json(422,['ok'=>false,'message'=>'Tên khách hàng là bắt buộc và tối đa 100 ký tự.']);
if($phone!==''&&(mb_strlen($phone)>15||!preg_match('/^[0-9+().\s-]{7,15}$/D',$phone)))customer_json(422,['ok'=>false,'message'=>'Số điện thoại không hợp lệ.']);
if($email!==''&&(mb_strlen($email)>100||!filter_var($email,FILTER_VALIDATE_EMAIL)))customer_json(422,['ok'=>false,'message'=>'Email không hợp lệ.']);
if(mb_strlen($address)>255)customer_json(422,['ok'=>false,'message'=>'Địa chỉ tối đa 255 ký tự.']);
$pdo=sales_db();
try{
 if($phone!==''){$q=$pdo->prepare('SELECT customer_id,customer_name FROM customers WHERE store_id=? AND phone=? LIMIT 1');$q->execute([$store,$phone]);if($existing=$q->fetch())customer_json(200,['ok'=>false,'duplicate'=>true,'customer'=>['id'=>(int)$existing['customer_id'],'name'=>$existing['customer_name']]]);}
 $q=$pdo->prepare('INSERT INTO customers(store_id,customer_name,phone,email,address) VALUES(?,?,?,?,?)');$q->execute([$store,$name,$phone!==''?$phone:null,$email!==''?$email:null,$address!==''?$address:null]);
 $id=(int)$pdo->lastInsertId();sales_audit('customer.quick_created',$store,'customers',$id,['customer_name'=>$name],false);
 customer_json(201,['ok'=>true,'customer'=>['id'=>$id,'name'=>$name]]);
}catch(PDOException $e){error_log('Quick customer insert: '.$e->getMessage());customer_json(500,['ok'=>false,'message'=>'Không thể lưu khách hàng. Vui lòng thử lại.']);}
