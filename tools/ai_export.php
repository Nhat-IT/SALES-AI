<?php
declare(strict_types=1);
// php tools/ai_export.php <store_id> > sales_history.json
if(PHP_SAPI!=='cli') {http_response_code(403);exit('CLI only');}
require_once dirname(__DIR__).'/includes/database.php';
$store=filter_var($argv[1]??'',FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
if(!$store){fwrite(STDERR,"Usage: php tools/ai_export.php <store_id> > sales_history.json\n");exit(2);}
$pdo=sales_db();$q=$pdo->prepare('SELECT store_id FROM stores WHERE store_id=?');$q->execute([$store]);if(!$q->fetchColumn()){fwrite(STDERR,"Store not found\n");exit(2);}
$today=new DateTimeImmutable('today',new DateTimeZone('Asia/Ho_Chi_Minh'));$start=$today->modify('-180 days');
$q=$pdo->prepare('SELECT product_id,product_name FROM products WHERE store_id=? AND status=1 ORDER BY product_id');$q->execute([$store]);$items=[];
while($r=$q->fetch())$items[(int)$r['product_id']]=['product_id'=>(int)$r['product_id'],'name'=>$r['product_name'],'series'=>array_fill(0,180,0.0)];
$q=$pdo->prepare("SELECT d.product_id,DATE(o.order_date) AS sale_day,SUM(d.quantity) AS qty
 FROM sales_orders o JOIN sales_order_details d ON o.order_id=d.order_id AND o.store_id=d.store_id
 WHERE o.store_id=? AND o.order_status='completed' AND o.payment_status='paid' AND o.order_date>=? AND o.order_date<?
 GROUP BY d.product_id,DATE(o.order_date)");
$q->execute([$store,$start->format('Y-m-d'),$today->format('Y-m-d')]);
foreach($q as $r){$id=(int)$r['product_id'];$idx=(int)$start->diff(new DateTimeImmutable($r['sale_day'], new DateTimeZone('Asia/Ho_Chi_Minh')))->format('%r%a');if(isset($items[$id])&&$idx>=0&&$idx<180)$items[$id]['series'][$idx]=(float)$r['qty'];}
echo json_encode(['schema'=>'sales-ai-ai-v1','store_id'=>$store,'first_date'=>$start->format('Y-m-d'),'forecast_date'=>$today->format('Y-m-d'),'items'=>array_values($items)],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
