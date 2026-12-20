<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/includes/permissions.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');
function quick_customer_json(int $status, array $data): never { http_response_code($status); echo json_encode($data, JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE); exit; }
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') quick_customer_json(405,['ok'=>false,'message'=>'Chỉ hỗ trợ POST.']);
if (!sales_authorized()) quick_customer_json(401,['ok'=>false,'message'=>'Vui lòng đăng nhập lại.']);
if (!in_array(sales_role(),['store_admin','manager','employee'],true)) quick_customer_json(403,['ok'=>false,'message'=>'Bạn không có quyền thêm khách hàng.']);
if (!empty($_SESSION['must_change_password']) || empty($_SESSION['pin_is_set']) || sales_session_locked()) quick_customer_json(423,['ok'=>false,'message'=>'Mở khóa phiên trước khi thao tác.']);
if (($_SESSION['store_status'] ?? '') !== 'active') quick_customer_json(403,['ok'=>false,'message'=>'Cửa hàng đang tạm khóa hoặc đóng.']);
$storeId=sales_store_id(); if (!$storeId) quick_customer_json(403,['ok'=>false,'message'=>'Tài khoản chưa được gán cửa hàng.']);
$raw=file_get_contents('php://input'); if ($raw===false || strlen($raw)>12000) quick_customer_json(413,['ok'=>false,'message'=>'Dữ liệu gửi lên quá lớn.']);
$data=json_decode($raw,true); if (!is_array($data)) quick_customer_json(400,['ok'=>false,'message'=>'Dữ liệu không hợp lệ.']);
if (!sales_check_csrf((string)($data['csrf']??''))) quick_customer_json(419,['ok'=>false,'message'=>'Phiên biểu mẫu hết hạn. Hãy tải lại trang.']);
$name=trim((string)($data['customer_name']??'')); $phone=trim((string)($data['phone']??'')); $email=trim((string)($data['email']??'')); $address=trim((string)($data['address']??''));
if ($name==='' || mb_strlen($name)>100) quick_customer_json(422,['ok'=>false,'message'=>'Tên khách hàng là bắt buộc và tối đa 100 ký tự.']);
if ($phone!=='' && (mb_strlen($phone)>15 || !preg_match('/^[0-9+(). -]{7,15}$/D',$phone))) quick_customer_json(422,['ok'=>false,'message'=>'Số điện thoại không hợp lệ (tối đa 15 ký tự).']);
if ($email!=='' && (!filter_var($email,FILTER_VALIDATE_EMAIL) || mb_strlen($email)>100)) quick_customer_json(422,['ok'=>false,'message'=>'Địa chỉ email không hợp lệ.']);
if (mb_strlen($address)>255) quick_customer_json(422,['ok'=>false,'message'=>'Địa chỉ tối đa 255 ký tự.']);
$pdo=sales_db();
try {
  if ($phone!=='') {
    $find=$pdo->prepare('SELECT customer_id,customer_name,phone FROM customers WHERE store_id=? AND phone=? ORDER BY customer_id LIMIT 1');
    $find->execute([$storeId,$phone]);
    if ($existing=$find->fetch()) quick_customer_json(200,['ok'=>true,'duplicate'=>true,'customer'=>['id'=>(int)$existing['customer_id'],'name'=>(string)$existing['customer_name'],'phone'=>(string)$existing['phone']],'message'=>'Số điện thoại đã có trong danh sách khách hàng. Đã chọn khách hàng hiện có.']);
  }
  $insert=$pdo->prepare('INSERT INTO customers(store_id,customer_name,phone,email,address,created_at) VALUES(?,?,?,?,?,NOW())');
  $insert->execute([$storeId,$name,$phone!==''?$phone:null,$email!==''?$email:null,$address!==''?$address:null]);
  $id=(int)$pdo->lastInsertId();
  sales_audit('customer.quick_create',$storeId,'customers',$id,['source'=>'sales_pos','has_phone'=>$phone!=='']);
  quick_customer_json(201,['ok'=>true,'duplicate'=>false,'customer'=>['id'=>$id,'name'=>$name,'phone'=>$phone],'message'=>'Đã thêm khách hàng và chọn vào đơn hàng hiện tại.']);
} catch (PDOException $e) {
  error_log('Quick customer create: '.$e->getMessage());
  quick_customer_json(500,['ok'=>false,'message'=>'Không thể lưu khách hàng. Vui lòng thử lại.']);
} catch (Throwable $e) {
  error_log('Quick customer create: '.$e->getMessage());
  quick_customer_json(500,['ok'=>false,'message'=>'Đã xảy ra lỗi khi thêm khách hàng.']);
}
