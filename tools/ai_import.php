<?php
declare(strict_types=1);
// php tools/ai_import.php 1 forecasts_result.json
if(PHP_SAPI!=='cli'){http_response_code(403);exit('CLI only');}
require_once dirname(__DIR__).'/includes/database.php';
$store=filter_var($argv[1]??'',FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
$file=$argv[2]??'';
if(!$store||!is_file($file)){fwrite(STDERR,"Usage: php tools/ai_import.php <store_id> <result.json>\n");exit(2);}
$data=json_decode((string)file_get_contents($file),true,512,JSON_THROW_ON_ERROR);
$now=(new DateTimeImmutable('today',new DateTimeZone('Asia/Ho_Chi_Minh')))->format('Y-m-d');
if(($data['schema']??'')!=='sales-ai-ai-results-v1'||(int)($data['store_id']??0)!==$store||($data['forecast_date']??'')!==$now||!is_array($data['items']??null)){
  fwrite(STDERR,"Invalid, mismatched store or stale result. Re-export and train today.\n");exit(3);
}
$pdo=sales_db();$q=$pdo->prepare('SELECT product_id FROM products WHERE store_id=?');$q->execute([$store]);$products=array_fill_keys(array_map('intval',$q->fetchAll(PDO::FETCH_COLUMN)),true);
$del=$pdo->prepare("DELETE FROM forecasts WHERE store_id=? AND product_id=? AND forecast_date=? AND model_name IN ('RandomForestRegressor','MovingAverage7','WeeklySeasonal7')");
$ins=$pdo->prepare('INSERT INTO forecasts (store_id,product_id,forecast_date,period_start,period_end,predicted_quantity,actual_quantity,model_name,evaluation_metric) VALUES(?,?,?,?,?,?,NULL,?,?)');
$allowed=['RandomForestRegressor','MovingAverage7','WeeklySeasonal7'];$total=0;
try{
 $pdo->beginTransaction();
 foreach($data['items'] as $item){
  $id=(int)($item['product_id']??0);$model=$item['model_name']??'';
  $values=$item['daily']??null;$mae=$item['evaluation_metric']??null;
  if(!isset($products[$id])||!in_array($model,$allowed,true)||!is_array($values)||count($values)!==30||!is_numeric($mae)||$mae<0)throw new RuntimeException('Invalid product or predictions.');
  foreach($values as $v)if(!is_numeric($v)||!is_finite((float)$v)||(float)$v<0||(float)$v>1e8)throw new RuntimeException('Invalid quantity.');
  $del->execute([$store,$id,$now]);$start=new DateTimeImmutable($now);
  foreach($values as $j=>$qty){$day=$start->modify('+'.$j.' days')->format('Y-m-d');$ins->execute([$store,$id,$now,$day,$day,round((float)$qty,2),$model,round((float)$mae,4)]);$total++;}
 }
 $audit=$pdo->prepare('INSERT INTO audit_events (store_id,actor_user_id,action,target_type,target_id,details_json) VALUES (?,NULL,?, ?,NULL,?)');
 $audit->execute([$store,'ai.forecast_import','forecasts',json_encode(['product_count'=>count($data['items']),'daily_forecasts'=>$total,'date'=>$now],JSON_THROW_ON_ERROR)]);
 $pdo->commit();
 echo "Imported ",count($data['items'])," products / ",$total," daily forecasts for store ",$store,".\n";
}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();fwrite(STDERR,"Import failed: ".$e->getMessage()."\n");exit(4);}
