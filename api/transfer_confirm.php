<?php
declare(strict_types=1);
/** V6.1: settle/cancel a pending transfer invoice, atomically and idempotently. */
require_once dirname(__DIR__).'/includes/permissions.php';
header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store');
function transfer_reply(int $status,array $payload): never {http_response_code($status);echo json_encode($payload,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);exit;}
if(($_SERVER['REQUEST_METHOD']??'')!=='POST')transfer_reply(405,['ok'=>false,'message'=>'Chỉ chấp nhận POST.']);
if(!sales_authorized())transfer_reply(401,['ok'=>false,'message'=>'Phiên đã hết hạn. Vui lòng đăng nhập lại.']);
if(!in_array(sales_role(),['store_admin','manager','employee'],true))transfer_reply(403,['ok'=>false,'message'=>'Không có quyền xác nhận thanh toán.']);
if(sales_session_locked()||!empty($_SESSION['must_change_password'])||empty($_SESSION['pin_is_set']))transfer_reply(423,['ok'=>false,'message'=>'Vui lòng mở khóa phiên.']);
if(($_SESSION['store_status']??'')!=='active')transfer_reply(403,['ok'=>false,'message'=>'Cửa hàng không hoạt động.']);
$raw=file_get_contents('php://input');if(!is_string($raw)||strlen($raw)>4000)transfer_reply(413,['ok'=>false,'message'=>'Dữ liệu vượt giới hạn.']);
$payload=json_decode($raw,true);if(!is_array($payload))transfer_reply(400,['ok'=>false,'message'=>'Dữ liệu không hợp lệ.']);
if(!sales_check_csrf((string)($payload['csrf']??'')))transfer_reply(419,['ok'=>false,'message'=>'Phiên biểu mẫu hết hạn.']);
$orderId=filter_var($payload['order_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
$action=(string)($payload['action']??'');
if(!$orderId||!in_array($action,['confirm','cancel'],true))transfer_reply(422,['ok'=>false,'message'=>'Yêu cầu không hợp lệ.']);
if($action==='confirm'&&($payload['transfer_verified']??false)!==true)transfer_reply(422,['ok'=>false,'message'=>'Bạn phải xác nhận đã đối chiếu tiền vào tài khoản trước khi hoàn tất.']);
$store=sales_store_id();$cashier=(int)$_SESSION['user_id'];if(!$store)transfer_reply(403,['ok'=>false,'message'=>'Thiếu cửa hàng.']);
$pdo=sales_db();
try{
 $pdo->beginTransaction();
 $s=$pdo->prepare('SELECT status FROM stores WHERE store_id=? FOR UPDATE');$s->execute([$store]);if($s->fetchColumn()!=='active')throw new DomainException('Cửa hàng không hoạt động.');
 $s=$pdo->prepare('SELECT order_id,order_code,payment_method,payment_status,order_status FROM sales_orders WHERE store_id=? AND order_id=? FOR UPDATE');$s->execute([$store,$orderId]);$order=$s->fetch();
 if(!$order||$order['payment_method']!=='transfer')throw new DomainException('Không tìm thấy hóa đơn chuyển khoản của cửa hàng.');
 if($order['payment_status']==='paid'&&$order['order_status']==='completed'){
  if($action!=='confirm')throw new DomainException('Hóa đơn đã thanh toán, không thể hủy như đơn chờ.');
  $pdo->commit();transfer_reply(200,['ok'=>true,'already_confirmed'=>true,'receipt_url'=>'receipt.php?id='.$orderId]);
 }
 if($order['order_status']!=='pending'||$order['payment_status']!=='unpaid')throw new DomainException('Hóa đơn đã xử lý hoặc không còn chờ thanh toán.');
 if($action==='confirm'){
  $s=$pdo->prepare('SELECT product_id,quantity FROM sales_order_details WHERE store_id=? AND order_id=? ORDER BY product_id');$s->execute([$store,$orderId]);$lines=$s->fetchAll();if(!$lines)throw new DomainException('Hóa đơn không có dòng sản phẩm.');
  $stock=$pdo->prepare('SELECT stock_quantity,status FROM products WHERE store_id=? AND product_id=? FOR UPDATE');
  $deduct=$pdo->prepare('UPDATE products SET stock_quantity=stock_quantity-? WHERE store_id=? AND product_id=? AND stock_quantity>=?');
  $log=$pdo->prepare("INSERT INTO inventory_transactions(store_id,product_id,user_id,transaction_type,quantity,reference_type,reference_id,transaction_date,note) VALUES(?,?,?,'export',?,'sale',?,NOW(),?)");
  foreach($lines as $line){$pid=(int)$line['product_id'];$qty=(int)$line['quantity'];$stock->execute([$store,$pid]);$product=$stock->fetch();
   if(!$product||(int)$product['status']!==1||(int)$product['stock_quantity']<$qty)throw new DomainException('Tồn kho không đủ hoặc sản phẩm đã ngừng bán. Chưa ghi nhận thanh toán; cần xử lý đơn thủ công.');
   $deduct->execute([$qty,$store,$pid,$qty]);if($deduct->rowCount()!==1)throw new DomainException('Tồn kho đã thay đổi.');
   $log->execute([$store,$pid,$cashier,$qty,$orderId,'Chuyển khoản đã đối chiếu: '.$order['order_code']]);
  }
  $s=$pdo->prepare("UPDATE sales_orders SET payment_status='paid',order_status='completed' WHERE store_id=? AND order_id=?");$s->execute([$store,$orderId]);
  sales_audit('sale.transfer_confirmed',$store,'sales_orders',$orderId,['order_code'=>$order['order_code']],true);
 }else{
  $s=$pdo->prepare("UPDATE sales_orders SET order_status='cancelled' WHERE store_id=? AND order_id=?");$s->execute([$store,$orderId]);
  sales_audit('sale.transfer_cancelled',$store,'sales_orders',$orderId,['order_code'=>$order['order_code']],true);
 }
 $pdo->commit();transfer_reply(200,['ok'=>true,'receipt_url'=>'receipt.php?id='.$orderId,'status'=>$action==='confirm'?'paid':'cancelled']);
}catch(DomainException $e){if($pdo->inTransaction())$pdo->rollBack();transfer_reply(409,['ok'=>false,'message'=>$e->getMessage()]);}
catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();error_log('Transfer settlement: '.$e->getMessage());transfer_reply(500,['ok'=>false,'message'=>'Không thể cập nhật hóa đơn. Vui lòng kiểm tra lại lịch sử trước khi thử lại.']);}
