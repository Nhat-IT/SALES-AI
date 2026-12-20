<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/includes/permissions.php';
require_once dirname(__DIR__).'/includes/product_images.php';
header('Content-Type: application/json; charset=utf-8');header('Cache-Control: private, no-store');
function recommendation_out(int $code,array $data): never {http_response_code($code);echo json_encode($data,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);exit;}
if(!sales_authorized())recommendation_out(401,['ok'=>false,'message'=>'Cần đăng nhập.']);
if(!in_array(sales_role(),['store_admin','manager','employee'],true))recommendation_out(403,['ok'=>false,'message'=>'Không có quyền bán hàng.']);
if(!empty($_SESSION['must_change_password'])||empty($_SESSION['pin_is_set'])||sales_session_locked())recommendation_out(423,['ok'=>false,'message'=>'Phiên đã khóa.']);
$store=sales_store_id();if(!$store)recommendation_out(403,['ok'=>false]);
$customer=filter_input(INPUT_GET,'customer_id',FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])?:null;
$cart=[];foreach(explode(',',(string)($_GET['cart']??'')) as $v){if($v!=='' && ctype_digit($v) && (int)$v>0)$cart[]=(int)$v;}
$cart=array_slice(array_unique($cart),0,20);
try{
 $pdo=sales_db();
 if($customer){$q=$pdo->prepare('SELECT customer_id FROM customers WHERE store_id=? AND customer_id=?');$q->execute([$store,$customer]);if(!$q->fetchColumn())recommendation_out(422,['ok'=>false,'message'=>'Khách hàng không thuộc cửa hàng.']);}
 $q=$pdo->prepare("SELECT p.product_id,p.product_name,p.selling_price,p.stock_quantity,p.image_path
 FROM products p JOIN categories c ON p.category_id=c.category_id AND p.store_id=c.store_id
 WHERE p.store_id=? AND p.status=1 AND c.status=1 AND p.item_type IN ('goods','prepared') AND p.stock_quantity>0 ORDER BY p.product_name LIMIT 2000");$q->execute([$store]);
 $products=[];foreach($q as $row)$products[(int)$row['product_id']]=$row;
 $trend=[];$q=$pdo->prepare("SELECT d.product_id,
 SUM(CASE WHEN o.order_date>=DATE_SUB(NOW(),INTERVAL 7 DAY) THEN d.quantity ELSE 0 END) AS recent_7,
 SUM(d.quantity) AS total_28
 FROM sales_orders o JOIN sales_order_details d ON o.store_id=d.store_id AND o.order_id=d.order_id
 WHERE o.store_id=? AND o.order_date>=DATE_SUB(NOW(),INTERVAL 28 DAY)
 AND o.order_status='completed' AND o.payment_status='paid'
 GROUP BY d.product_id");$q->execute([$store]);foreach($q as $r)$trend[(int)$r['product_id']]=$r;
 // Optional trained forecast signal: the ML/MAE pipeline writes daily demand to forecasts.
 $predictions=[];
 $today=(new DateTimeImmutable('today',new DateTimeZone('Asia/Ho_Chi_Minh')))->format('Y-m-d');
 $end=(new DateTimeImmutable($today))->modify('+6 days')->format('Y-m-d');
 $q=$pdo->prepare("SELECT product_id,model_name,period_start,predicted_quantity,evaluation_metric
 FROM forecasts WHERE store_id=? AND forecast_date=? AND period_start>=? AND period_end<=?
 AND model_name IN ('RandomForestRegressor','MovingAverage7','WeeklySeasonal7')
 ORDER BY product_id,model_name,period_start");
 $q->execute([$store,$today,$today,$end]);
 $byModel=[];foreach($q as $r){$byModel[(int)$r['product_id']][$r['model_name']][]=$r;}
 foreach($byModel as $id=>$models){
   $chosen=null;
   foreach($models as $name=>$rows){
     if(count($rows)<7)continue;
     $valid=true;for($i=0;$i<7;$i++){if(($rows[$i]['period_start']??'')!==(new DateTimeImmutable($today))->modify('+'.$i.' days')->format('Y-m-d')){$valid=false;break;}}
     if(!$valid)continue;
     $mae=$rows[0]['evaluation_metric']!==null?(float)$rows[0]['evaluation_metric']:null;
     $qty=0.0;for($i=0;$i<7;$i++)$qty+=(float)$rows[$i]['predicted_quantity'];
     $cand=['qty'=>$qty,'model'=>$name,'mae'=>$mae];
     if($chosen===null)$chosen=$cand;
     elseif($mae!==null && ($chosen['mae']===null || $mae<$chosen['mae']))$chosen=$cand;
     elseif($mae===null && $chosen['mae']===null && $name!=='RandomForestRegressor' && $chosen['model']==='RandomForestRegressor')$chosen=$cand;
   }
   if($chosen)$predictions[$id]=$chosen;
 }
 $personal=[];if($customer){$q=$pdo->prepare("SELECT d.product_id,SUM(d.quantity) qty FROM sales_orders o
 JOIN sales_order_details d ON o.store_id=d.store_id AND o.order_id=d.order_id
 WHERE o.store_id=? AND o.customer_id=? AND o.order_status='completed' AND o.payment_status='paid'
 AND o.order_date>=DATE_SUB(NOW(),INTERVAL 180 DAY)
 GROUP BY d.product_id");$q->execute([$store,$customer]);foreach($q as $r)$personal[(int)$r['product_id']]=(int)$r['qty'];}
 $pairs=[];if($cart){$placeholders=implode(',',array_fill(0,count($cart),'?'));
 $q=$pdo->prepare("SELECT other.product_id,COUNT(DISTINCT o.order_id) AS together FROM sales_order_details chosen
 JOIN sales_order_details other ON other.order_id=chosen.order_id AND other.store_id=chosen.store_id
 JOIN sales_orders o ON o.order_id=chosen.order_id AND o.store_id=chosen.store_id
 WHERE o.store_id=? AND chosen.product_id IN ($placeholders) AND other.product_id<>chosen.product_id
 AND o.order_status='completed' AND o.payment_status='paid' AND o.order_date>=DATE_SUB(NOW(), INTERVAL 180 DAY)
 GROUP BY other.product_id ORDER BY together DESC LIMIT 100");$q->execute(array_merge([$store],$cart));foreach($q as $r)$pairs[(int)$r['product_id']]=(int)$r['together'];}
 $results=[];
 foreach($products as $id=>$p){if(in_array($id,$cart,true))continue;
  $t=$trend[$id]??['recent_7'=>0,'total_28'=>0];$q7=(int)$t['recent_7'];$prev=max(0,(int)$t['total_28']-$q7);
  $ratio=($q7+1)/($prev/3+1);
  $count=$personal[$id]??0;$pair=$pairs[$id]??0;
  $forecastDemand=$predictions[$id]['qty']??null;
  $score=min(90,$q7)*0.42+min(40,$count)*6+min(40,$pair)*4.5+min(4,max(0,$ratio-1))*4
    + ($forecastDemand===null?0:min(120,$forecastDemand)*0.18);
  if($count>0)$reason='Khách hàng từng mua sản phẩm này';
  elseif($pair>0)$reason='Thường được mua cùng sản phẩm trong giỏ';
  elseif($forecastDemand!==null && $forecastDemand>$q7*1.25 && $forecastDemand>=5)$reason='Dự báo nhu cầu tăng trong 7 ngày';
  elseif($q7>0 && $ratio>1.25)$reason='Đang tăng sức mua tại cửa hàng';
  elseif($q7>0)$reason='Bán chạy trong 7 ngày gần đây';
  else $reason='Sản phẩm đang có sẵn';
  $results[]=['id'=>$id,'name'=>$p['product_name'],'price'=>(float)$p['selling_price'],
   'stock'=>(int)$p['stock_quantity'],'score'=>$score,'reason'=>$reason,'image'=>v611_product_image_src($p['image_path']??'',$store)];
 }
 usort($results,static fn($a,$b)=>($b['score']<=>$a['score'])?:strcmp($a['name'],$b['name']));
 recommendation_out(200,['ok'=>true,'items'=>array_slice($results,0,6),'scope'=>'internal_store',
  'explanation'=>'Gợi ý kết hợp lịch sử mua của khách, sản phẩm mua cùng và xu hướng 7/28 ngày của cửa hàng; không có dữ liệu thị trường ngoài hệ thống.']);
}catch(Throwable $e){error_log('AI recommend: '.$e->getMessage());recommendation_out(500,['ok'=>false,'message'=>'Chưa thể tính gợi ý sản phẩm.']);}
