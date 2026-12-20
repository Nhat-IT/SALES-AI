<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/includes/permissions.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
function cat_answer(int $code,array $body): never {http_response_code($code);echo json_encode($body,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);exit;}
if (!sales_authorized())cat_answer(401,['ok'=>false,'message'=>'Vui lòng đăng nhập.']);
if (!empty($_SESSION['must_change_password'])||empty($_SESSION['pin_is_set'])||sales_session_locked())cat_answer(423,['ok'=>false,'message'=>'Mở khóa phiên trước khi tiếp tục.']);
if (sales_role()!=='store_admin')cat_answer(403,['ok'=>false,'message'=>'Chỉ chủ cửa hàng quản lý danh mục cơ bản.']);
$storeId=sales_store_id();if(!$storeId)cat_answer(403,['ok'=>false]);$pdo=sales_db();
if ($_SERVER['REQUEST_METHOD']==='GET') {
 $q=$pdo->prepare('SELECT c.category_id,c.category_name,c.status,COUNT(p.product_id) product_count FROM categories c LEFT JOIN products p ON p.store_id=c.store_id AND p.category_id=c.category_id WHERE c.store_id=? GROUP BY c.category_id,c.category_name,c.status ORDER BY c.status DESC,c.category_name ASC');$q->execute([$storeId]);cat_answer(200,['ok'=>true,'categories'=>$q->fetchAll()]);
}
if ($_SERVER['REQUEST_METHOD']!=='POST')cat_answer(405,['ok'=>false]);
$data=json_decode(file_get_contents('php://input'),true);
if(!is_array($data)||!sales_check_csrf((string)($data['csrf']??'')))cat_answer(419,['ok'=>false,'message'=>'CSRF không hợp lệ.']);
if(($_SESSION['store_status']??'')!=='active')cat_answer(403,['ok'=>false,'message'=>'Cửa hàng đang tạm khóa: chỉ được xem.']);
$action=(string)($data['action']??'');
try {
 if($action==='add') {
  $name=trim((string)($data['name']??''));if(mb_strlen($name)<2||mb_strlen($name)>100)cat_answer(422,['ok'=>false,'message'=>'Tên danh mục phải từ 2–100 ký tự.']);
  $check=$pdo->prepare('SELECT category_id FROM categories WHERE store_id=? AND category_name=? LIMIT 1');$check->execute([$storeId,$name]);if($check->fetchColumn())cat_answer(409,['ok'=>false,'message'=>'Danh mục đã tồn tại. Hãy kích hoạt lại nếu đang ẩn.']);
  $pdo->beginTransaction();$q=$pdo->prepare('INSERT INTO categories(store_id,category_name,description,status) VALUES(?,?,NULL,1)');$q->execute([$storeId,$name]);$id=(int)$pdo->lastInsertId();sales_audit('category.create',$storeId,'categories',$id,['name'=>$name],true);$pdo->commit();cat_answer(200,['ok'=>true,'message'=>'Đã thêm danh mục.']);
 }
 if($action==='toggle') {
  $id=(int)($data['category_id']??0);if($id<1)cat_answer(422,['ok'=>false,'message'=>'Danh mục không hợp lệ.']);
  $pdo->beginTransaction();$q=$pdo->prepare('SELECT status,category_name FROM categories WHERE store_id=? AND category_id=? FOR UPDATE');$q->execute([$storeId,$id]);$c=$q->fetch();if(!$c)throw new DomainException('Danh mục không thuộc cửa hàng.');
  $next=(int)$c['status']===1?0:1;$pdo->prepare('UPDATE categories SET status=? WHERE store_id=? AND category_id=?')->execute([$next,$storeId,$id]);
  sales_audit($next?'category.restore':'category.archive',$storeId,'categories',$id,['name'=>$c['category_name']],true);$pdo->commit();cat_answer(200,['ok'=>true,'message'=>$next?'Đã kích hoạt danh mục.':'Đã ẩn danh mục, không xóa các sản phẩm liên quan.']);
 }
 cat_answer(422,['ok'=>false,'message'=>'Thao tác không hợp lệ.']);
} catch(DomainException $e) {if($pdo->inTransaction())$pdo->rollBack();cat_answer(409,['ok'=>false,'message'=>$e->getMessage()]);}
catch(Throwable $e) {if($pdo->inTransaction())$pdo->rollBack();error_log('Store categories: '.$e->getMessage());cat_answer(500,['ok'=>false,'message'=>'Không thể cập nhật danh mục.']);}
