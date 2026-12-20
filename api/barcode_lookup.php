<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/includes/permissions.php';
require_once dirname(__DIR__).'/includes/product_images.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');
function barcode_json(int $status,array $data): never { http_response_code($status); echo json_encode($data,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE); exit; }
if(($_SERVER['REQUEST_METHOD']??'')!=='GET') barcode_json(405,['ok'=>false,'message'=>'Chỉ hỗ trợ GET.']);
if(!sales_authorized()) barcode_json(401,['ok'=>false,'message'=>'Vui lòng đăng nhập.']);
if(!empty($_SESSION['must_change_password'])||empty($_SESSION['pin_is_set'])||sales_session_locked()) barcode_json(423,['ok'=>false,'message'=>'Mở khóa phiên trước khi thao tác.']);
$store=sales_store_id();
$mode=$_GET['mode']??''; $code=$_GET['barcode']??'';
if(!is_string($mode)||!in_array($mode,['sales','purchase'],true)||!is_string($code)||trim($code)===''||strlen($code)>255) barcode_json(400,['ok'=>false,'message'=>'Mã vạch hoặc loại tra cứu không hợp lệ.']);
$roles=$mode==='sales'?['store_admin','manager','employee']:['store_admin','manager'];
if(!$store||!in_array(sales_role(),$roles,true)) barcode_json(403,['ok'=>false,'message'=>'Không có quyền tra cứu sản phẩm.']);
try {
 $code=trim($code);
 if(!preg_match('/^[\x21-\x7e]{3,80}$/',$code)) barcode_json(400,['ok'=>false,'message'=>'Mã vạch không hợp lệ.']);
 $sql=$mode==='sales'
  ? 'SELECT p.product_id AS id,p.product_name AS name,p.barcode,c.category_name AS category,p.selling_price AS price,p.stock_quantity AS stock,p.unit,p.item_type,p.recipe_enabled,p.recipe_data,p.image_path FROM products p JOIN categories c ON c.category_id=p.category_id AND c.store_id=p.store_id WHERE p.store_id=? AND p.status=1 AND c.status=1 AND (p.item_type IN (\'goods\',\'prepared\') OR (p.item_type IN (\'ingredient\',\'topping\',\'packaging\') AND p.selling_price>0)) AND (p.barcode=? OR REPLACE(p.barcode,\' \',\'\')=? OR CAST(p.product_id AS CHAR)=?) LIMIT 1'
  : 'SELECT p.product_id AS id,p.product_name AS name,p.barcode,p.stock_quantity AS stock,p.cost_price AS cost,p.image_path FROM products p WHERE p.store_id=? AND p.status=1 AND (p.barcode=? OR REPLACE(p.barcode,\' \',\'\')=? OR CAST(p.product_id AS CHAR)=?) LIMIT 1';
 $stmt=sales_db()->prepare($sql);$stmt->execute([$store,$code,str_replace(' ','',$code),$code]);$product=$stmt->fetch();
 if(!$product && preg_match('/^SP(\d+)(?:-\d+)?$/i',$code,$m)){
  $sql2=$mode==='sales'
   ? 'SELECT p.product_id AS id,p.product_name AS name,p.barcode,c.category_name AS category,p.selling_price AS price,p.stock_quantity AS stock,p.unit,p.item_type,p.recipe_enabled,p.recipe_data,p.image_path FROM products p JOIN categories c ON c.category_id=p.category_id AND c.store_id=p.store_id WHERE p.store_id=? AND p.status=1 AND c.status=1 AND (p.item_type IN (\'goods\',\'prepared\') OR (p.item_type IN (\'ingredient\',\'topping\',\'packaging\') AND p.selling_price>0)) AND p.product_id=? LIMIT 1'
   : 'SELECT p.product_id AS id,p.product_name AS name,p.barcode,p.stock_quantity AS stock,p.cost_price AS cost,p.image_path FROM products p WHERE p.store_id=? AND p.status=1 AND p.product_id=? LIMIT 1';
  $stmt=sales_db()->prepare($sql2);$stmt->execute([$store,(int)$m[1]]);$product=$stmt->fetch();
 }
 if(!$product) barcode_json(200,['ok'=>true,'product'=>null]);
 $product['id']=(int)$product['id'];$product['stock']=(int)$product['stock'];if(array_key_exists('unit',$product))$product['unit']=trim((string)($product['unit']??''));if(array_key_exists('recipe_enabled',$product))$product['recipe_enabled']=(int)$product['recipe_enabled'];if(array_key_exists('recipe_data',$product))$product['recipe_data']=$product['recipe_data']!==null?(json_decode((string)$product['recipe_data'],true)?:null):null;$product['image']=v611_product_image_src($product['image_path']??'',$store);unset($product['image_path']);
 if($mode==='sales'){$product['price']=(float)$product['price'];}
 else $product['cost']=(float)$product['cost'];
 barcode_json(200,['ok'=>true,'product'=>$product]);
} catch(Throwable $e){error_log('Barcode lookup: '.$e->getMessage());barcode_json(500,['ok'=>false,'message'=>'Không thể tra cứu mã vạch.']);}
