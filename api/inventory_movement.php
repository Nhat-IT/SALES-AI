<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/includes/permissions.php';
header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store');
function inv_reply(int $status,array $data): never {http_response_code($status);echo json_encode($data,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);exit;}
if(($_SERVER['REQUEST_METHOD']??'')!=='POST')inv_reply(405,['ok'=>false,'message'=>'Chỉ hỗ trợ POST.']);
if(!sales_authorized())inv_reply(401,['ok'=>false,'message'=>'Vui lòng đăng nhập.']);
if(!in_array(sales_role(),['store_admin','manager'],true))inv_reply(403,['ok'=>false,'message'=>'Bạn không có quyền điều chỉnh kho.']);
if(!empty($_SESSION['must_change_password'])||empty($_SESSION['pin_is_set'])||sales_session_locked())inv_reply(423,['ok'=>false,'message'=>'Vui lòng xác thực lại phiên làm việc.']);
if(($_SESSION['store_status']??'')!=='active')inv_reply(403,['ok'=>false,'message'=>'Cửa hàng đang tạm khóa.']);
$body=json_decode(file_get_contents('php://input'),true);if(!is_array($body))inv_reply(400,['ok'=>false,'message'=>'Dữ liệu gửi lên không hợp lệ.']);
if(!sales_check_csrf((string)($body['csrf']??'')))inv_reply(419,['ok'=>false,'message'=>'Phiên làm việc hết hạn. Hãy tải lại trang.']);
$product=filter_var($body['product_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);$qty=filter_var($body['quantity']??null,FILTER_VALIDATE_INT);$type=(string)($body['type']??'');$note=trim((string)($body['note']??''));
if(!$product||!in_array($type,['import','export','adjustment'],true)||$qty===false||$qty===0||abs($qty)>1000000||($type!=='adjustment'&&$qty<1)||mb_strlen($note)>500)inv_reply(422,['ok'=>false,'message'=>'Sản phẩm, loại giao dịch hoặc số lượng không hợp lệ.']);
$delta=$type==='export'?-$qty:$qty;$pdo=sales_db();$store=sales_store_id();$user=(int)$_SESSION['user_id'];
try{$pdo->beginTransaction();$q=$pdo->prepare('SELECT product_id,product_name,stock_quantity FROM products WHERE product_id=? AND store_id=? AND status=1 FOR UPDATE');$q->execute([$product,$store]);$p=$q->fetch();if(!$p)throw new DomainException('Không tìm thấy sản phẩm đang hoạt động trong cửa hàng.');$new=(int)$p['stock_quantity']+$delta;if($new<0)throw new DomainException('Tồn kho không đủ để xuất hoặc điều chỉnh giảm.');
$u=$pdo->prepare('UPDATE products SET stock_quantity=? WHERE product_id=? AND store_id=?');$u->execute([$new,$product,$store]);
$i=$pdo->prepare('INSERT INTO inventory_transactions(store_id,product_id,user_id,transaction_type,quantity,reference_type,reference_id,transaction_date,note) VALUES(?,?,?,?,?,NULL,NULL,NOW(),?)');$i->execute([$store,$product,$user,$type,$delta,$note!==''?$note:null]);
sales_audit('inventory.movement',$store,'products',(int)$product,['type'=>$type,'delta'=>$delta,'stock_before'=>(int)$p['stock_quantity'],'stock_after'=>$new],true);$pdo->commit();inv_reply(200,['ok'=>true,'message'=>'Đã lưu biến động kho vào cơ sở dữ liệu.','product_id'=>(int)$product,'stock'=>$new,'delta'=>$delta]);
}catch(DomainException $e){if($pdo->inTransaction())$pdo->rollBack();inv_reply(409,['ok'=>false,'message'=>$e->getMessage()]);}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();error_log('Inventory movement: '.$e->getMessage());inv_reply(500,['ok'=>false,'message'=>'Không thể lưu biến động kho. Dữ liệu chưa được thay đổi.']);}
