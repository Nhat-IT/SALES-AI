<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(403);exit('CLI only');}
require_once dirname(__DIR__).'/includes/database.php';
try{
 $pdo=sales_db();$dbname=(string)$pdo->query('SELECT DATABASE()')->fetchColumn();
 echo "SALES AI | DB: {$dbname}\n";
 $required=[
  'stores'=>['business_type'],
  'store_name_requests'=>['review_note','status'],
  'sales_orders'=>['store_id','checkout_token','payment_status','order_status'],
  'sales_order_details'=>['store_id','product_name_snapshot'],
  'sales_receipt_meta'=>['order_id','store_id','cash_received','bank_bin'],
  'inventory_transactions'=>['reference_type','reference_id']
 ];$okay=true;
 foreach($required as $table=>$columns){
  $q=$pdo->prepare('SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?');$q->execute([$table]);$present=$q->fetchAll(PDO::FETCH_COLUMN);
  $missing=array_diff($columns,$present);
  echo ($missing?'[THIẾU] ':'[OK] ').$table.($missing?': '.implode(', ',$missing):'')."\n";
  $okay=$okay&&!$missing;
 }
 foreach(['stores','users','products','sales_orders','sales_order_details','sales_receipt_meta'] as $table){
  $count=(int)$pdo->query('SELECT COUNT(*) FROM `'.$table.'`')->fetchColumn();
  echo "Số bản ghi {$table}: {$count}\n";
 }
 if(!$okay){fwrite(STDERR,"Cần chạy migration hóa đơn trên bản sao DB.\n");exit(1);}
 echo "Schema hóa đơn đã sẵn sàng. Kiểm thử nghiệp vụ thực tế trên XAMPP trước khi nghiệm thu.\n";
}catch(Throwable $e){fwrite(STDERR,"Không thể kiểm tra: ".$e->getMessage()."\n");exit(1);}
