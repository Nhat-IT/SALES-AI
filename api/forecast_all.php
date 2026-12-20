<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/includes/permissions.php';
require_once dirname(__DIR__).'/includes/ai_forecast.php';
require_once dirname(__DIR__).'/includes/ai_python.php';
require_once dirname(__DIR__).'/includes/ai_advice.php';
header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store');
function all_reply(int $code,array $data):never{http_response_code($code);echo json_encode($data,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);exit;}
if(!sales_authorized())all_reply(401,['ok'=>false,'message'=>'Cần đăng nhập.']);
if(!in_array(sales_role(),['store_admin','manager'],true))all_reply(403,['ok'=>false,'message'=>'Không có quyền dự báo.']);
if(!empty($_SESSION['must_change_password'])||empty($_SESSION['pin_is_set'])||sales_session_locked())all_reply(423,['ok'=>false,'message'=>'Cần xác thực hoặc mở khóa phiên.']);
$store=sales_store_id();if(!$store)all_reply(403,['ok'=>false,'message'=>'Không xác định cửa hàng.']);
$httpMethod=$_SERVER['REQUEST_METHOD']??'';
if($httpMethod==='GET'){
 $days=filter_var($_GET['days']??7,FILTER_VALIDATE_INT);
 if(!in_array($days,[7,14,30],true))all_reply(422,['ok'=>false,'message'=>'Tham số dự báo không hợp lệ.']);
 try{
  $pdo=sales_db();$tz=new DateTimeZone('Asia/Ho_Chi_Minh');$today=(new DateTimeImmutable('today',$tz))->format('Y-m-d');
  $q=$pdo->prepare('SELECT product_id,product_name,barcode,stock_quantity,min_stock,unit FROM products WHERE store_id=? AND status=1 ORDER BY product_name');$q->execute([$store]);$products=$q->fetchAll();
  $f=$pdo->prepare("SELECT product_id,model_name,evaluation_metric,period_start,predicted_quantity FROM forecasts WHERE store_id=? AND forecast_date=? AND model_name IN ('RandomForestRegressor','MovingAverage7','WeeklySeasonal7') ORDER BY product_id,evaluation_metric ASC,period_start ASC");
  $f->execute([$store,$today]);
  $byProduct=[];
  foreach($f as $row){
   $pid=(int)$row['product_id'];
   $byProduct[$pid][$row['model_name']][]=$row;
  }
  $ok=[];$missing=[];
  foreach($products as $p){
   $id=(int)$p['product_id'];
   if(empty($byProduct[$id])){
    $missing[]=['product_id'=>$id,'name'=>$p['product_name'],'barcode'=>(string)($p['barcode']??''),'stock'=>(int)$p['stock_quantity'],'min_stock'=>(int)$p['min_stock'],'status'=>'insufficient','model'=>null,'mae'=>null,'total'=>null,'reorder'=>0,'conclusion'=>'Chưa có dự báo đã lưu trong ngày. Chưa đủ cơ sở đánh giá nhu cầu.','suggestion'=>'Chưa thể đưa ra số lượng nhập đáng tin cậy từ dữ liệu đã lưu.'];
    continue;
   }
   $picked=null;$pickedMae=null;
   foreach($byProduct[$id] as $rows){
    $mae=(float)$rows[0]['evaluation_metric'];
    if($picked===null||$mae<$pickedMae){$picked=$rows;$pickedMae=$mae;}
   }
   usort($picked,static fn($a,$b)=>strcmp((string)$a['period_start'],(string)$b['period_start']));
   $origin=new DateTimeImmutable($today,$tz);
   $window=[];$future=[];
   for($i=0;$i<$days;$i++){
    $day=$origin->modify('+'.$i.' days')->format('Y-m-d');
    $qty=null;
    foreach($picked as $r){if($r['period_start']===$day){$qty=(float)$r['predicted_quantity'];break;}}
    if($qty===null)break;
    $window[]=$qty;$future[]=['date'=>$day,'quantity'=>$qty];
   }
   if(count($window)<$days){
    $missing[]=['product_id'=>$id,'name'=>$p['product_name'],'barcode'=>(string)($p['barcode']??''),'stock'=>(int)$p['stock_quantity'],'min_stock'=>(int)$p['min_stock'],'status'=>'insufficient','model'=>null,'mae'=>null,'total'=>null,'reorder'=>0,'conclusion'=>'Dự báo đã lưu chưa đủ số ngày.','suggestion'=>'Chạy lại dự báo khi cần số liệu đầy đủ.'];
    continue;
   }
   $sum=array_sum($window);
   $reorder=max(0,(int)ceil($sum+(int)$p['min_stock']-(int)$p['stock_quantity']));
   $series=ai_daily_series($pdo,$store,$id,180);
   $advice=sales_ai_business_advice($p,$future,$series['history'],(float)$pickedMae);
   $stock=(int)$p['stock_quantity'];$safety=(int)$p['min_stock'];
   if($reorder>0)$status='reorder';
   elseif($sum==0.0||($stock>$sum*2+$safety))$status='watch';
   else $status='sufficient';
   $suggestion=$reorder>0?('Nên nhập '.number_format($reorder,0,',','.')):($status==='watch'?'Cần theo dõi thêm; chưa đề xuất số lượng nhập.':'Chưa cần nhập.');
   $ok[]=['product_id'=>$id,'name'=>$p['product_name'],'barcode'=>(string)($p['barcode']??''),'model'=>(string)$picked[0]['model_name'],'mae'=>$pickedMae,'total'=>round($sum,2),'stock'=>$stock,'min_stock'=>$safety,'reorder'=>$reorder,'status'=>$status,'conclusion'=>$advice['title'].'. '.$advice['summary'],'suggestion'=>$suggestion];
  }
  $rows=array_merge($ok,$missing);
  $counts=['reorder'=>0,'sufficient'=>0,'watch'=>0,'insufficient'=>0];
  foreach($rows as $row){$st=$row['status']??'';if(isset($counts[$st]))$counts[$st]++;}
  all_reply(200,['ok'=>true,'view_mode'=>'saved','forecast_date'=>$today,'days'=>$days,'engine'=>'saved','total_products'=>count($products),'success_count'=>count($ok),'skipped_count'=>count($missing),'failed_count'=>0,'reorder_count'=>$counts['reorder'],'sufficient_count'=>$counts['sufficient'],'watch_count'=>$counts['watch'],'success'=>$ok,'skipped'=>$missing,'failed'=>[],'rows'=>$rows]);
 }catch(Throwable $e){error_log('Forecast saved list: '.$e->getMessage());all_reply(500,['ok'=>false,'message'=>'Không thể tải dự báo đã lưu.']);}
}
if(($_SESSION['store_status']??'')!=='active')all_reply(403,['ok'=>false,'message'=>'Cửa hàng tạm khóa không thể lưu dự báo.']);
if(!sales_check_csrf((string)($_SERVER['HTTP_X_CSRF_TOKEN']??'')))all_reply(419,['ok'=>false,'message'=>'Phiên làm việc hết hạn.']);
if($httpMethod!=='POST')all_reply(405,['ok'=>false,'message'=>'Phương thức không hợp lệ.']);
try{
 $body=json_decode(file_get_contents('php://input'),true,16,JSON_THROW_ON_ERROR);$days=(int)($body['days']??7);$method=(string)($body['method']??'auto');
 if(!in_array($days,[7,14,30],true)||!in_array($method,['auto','moving','weekly'],true))all_reply(422,['ok'=>false,'message'=>'Tham số dự báo không hợp lệ.']);
 $pdo=sales_db();$q=$pdo->prepare('SELECT product_id,product_name,barcode,stock_quantity,min_stock,unit FROM products WHERE store_id=? AND status=1 ORDER BY product_id');$q->execute([$store]);$products=$q->fetchAll();
 $tz=new DateTimeZone('Asia/Ho_Chi_Minh');$today=(new DateTimeImmutable('today',$tz))->format('Y-m-d');$ok=[];$skipped=[];$failed=[];

 $seriesById=[];
 $exportItems=[];
 $firstDate=null;
 foreach($products as $p){
  $id=(int)$p['product_id'];
  $series=ai_daily_series($pdo,$store,$id,180);
  $seriesById[$id]=$series;
  if($firstDate===null)$firstDate=$series['dates'][0]??null;
  if(count($series['history'])<35||array_sum($series['history'])<=0){
   $stock=(int)$p['stock_quantity'];$min=(int)$p['min_stock'];
   $stockNote=$stock<=$min?' Cảnh báo tồn kho theo mức tối thiểu (không phải kết luận AI).':'';
   $skipped[]=['product_id'=>$id,'name'=>$p['product_name'],'barcode'=>(string)($p['barcode']??''),'stock'=>$stock,'min_stock'=>$min,'status'=>'insufficient','model'=>null,'mae'=>null,'total'=>null,'reorder'=>0,'conclusion'=>'Chưa đủ dữ liệu dự báo. Chưa đủ cơ sở đánh giá nhu cầu.'.$stockNote,'suggestion'=>'Chưa thể đưa ra số lượng nhập đáng tin cậy, cần bổ sung dữ liệu bán hàng.','reason'=>'Chưa đủ dữ liệu bán hàng để đánh giá dự báo'];
   continue;
  }
  $exportItems[]=['product_id'=>$id,'name'=>$p['product_name'],'series'=>$series['history']];
 }

 $pythonByProduct=[];
 $engine='php_baseline';
 if($method==='auto' && $exportItems){
  if(session_status()===PHP_SESSION_ACTIVE) session_write_close();
  try{
   $payload=['schema'=>'sales-ai-ai-v1','store_id'=>$store,'first_date'=>$firstDate,'forecast_date'=>$today,'items'=>$exportItems];
   $timeout=(int)(getenv('SALES_AI_TIMEOUT_SECONDS') ?: 180);
   $result=ai_invoke_python($payload,$timeout);
   if((int)($result['store_id']??0)!==$store || ($result['forecast_date']??'')!==$today){
    throw new RuntimeException('Kết quả Python không khớp cửa hàng/ngày.');
   }
   foreach(($result['items']??[]) as $item){
    $parsed=ai_validate_python_item($item);
    $pythonByProduct[$parsed['product_id']]=$parsed;
   }
   $engine='python';
  }catch(Throwable $e){
   error_log('Forecast all python: '.$e->getMessage());
   $engine='php_baseline';
  }
 }

 $skipIds=[];
 foreach($skipped as $s)$skipIds[(int)$s['product_id']]=true;

 foreach($products as $p){
  $id=(int)$p['product_id'];
  if(isset($skipIds[$id]))continue;
  try{
   $series=$seriesById[$id];
   if($method==='auto' && isset($pythonByProduct[$id])){
    $parsed=$pythonByProduct[$id];
    $model=$parsed['model'];$mae=(float)$parsed['mae'];$full=$parsed['daily'];
    $src='python';
   } else {
    $best=ai_baseline_best($series['history'],30,$method);
    $model=$best['model'];$mae=(float)$best['mae'];$full=$best['daily'];
    $src='php_baseline';
   }
   if(count($full)!==30)throw new RuntimeException('Dự báo không đủ 30 ngày.');
   $pdo->beginTransaction();
   ai_save_forecast_rows($pdo,$store,$id,$today,$model,$mae,$full,$tz);
   sales_audit('ai_forecast_run',$store,'product',$id,['model'=>$model,'mae'=>$mae,'horizon'=>30,'source'=>$src],true);
   $pdo->commit();
   $window=array_slice($full,0,$days);
   $sum=array_sum($window);
   $reorder=max(0,(int)ceil($sum+(int)$p['min_stock']-(int)$p['stock_quantity']));
   $future=[];$origin=new DateTimeImmutable($today,$tz);
   foreach($window as $i=>$qty)$future[]=['date'=>$origin->modify('+'.$i.' days')->format('Y-m-d'),'quantity'=>(float)$qty];
   $advice=sales_ai_business_advice($p,$future,$series['history'],$mae);
   $stock=(int)$p['stock_quantity'];$safety=(int)$p['min_stock'];
   if($reorder>0)$status='reorder';
   elseif($sum==0.0 || ($stock>$sum*2+$safety))$status='watch';
   else $status='sufficient';
   $suggestion=$reorder>0?('Nên nhập '.number_format($reorder,0,',','.')):($status==='watch'?'Cần theo dõi thêm; chưa đề xuất số lượng nhập.':'Chưa cần nhập.');
   $ok[]=['product_id'=>$id,'name'=>$p['product_name'],'barcode'=>(string)($p['barcode']??''),'model'=>$model,'mae'=>$mae,'total'=>round($sum,2),'stock'=>$stock,'min_stock'=>$safety,'reorder'=>$reorder,'status'=>$status,'conclusion'=>$advice['title'].'. '.$advice['summary'],'suggestion'=>$suggestion,'insights'=>$advice];
  }catch(Throwable $e){
   if($pdo->inTransaction())$pdo->rollBack();
   error_log('Forecast all product '.$id.': '.$e->getMessage());
   $failed[]=['product_id'=>$id,'name'=>$p['product_name'],'barcode'=>(string)($p['barcode']??''),'stock'=>(int)$p['stock_quantity'],'min_stock'=>(int)$p['min_stock'],'status'=>'failed','model'=>null,'mae'=>null,'total'=>null,'reorder'=>0,'conclusion'=>'Không tính được dự báo. Chưa đủ cơ sở đánh giá nhu cầu.','suggestion'=>'Chưa thể đưa ra số lượng nhập đáng tin cậy.','reason'=>$e instanceof RuntimeException?$e->getMessage():'Không thể tính dự báo'];
  }
 }
 $rows=array_merge($ok,$skipped,$failed);
 $counts=['reorder'=>0,'sufficient'=>0,'watch'=>0,'insufficient'=>0,'failed'=>0];
 foreach($rows as $row){$st=$row['status']??'';if(isset($counts[$st]))$counts[$st]++;}
 all_reply(200,['ok'=>true,'forecast_date'=>$today,'days'=>$days,'engine'=>$engine,'total_products'=>count($products),'success_count'=>count($ok),'skipped_count'=>count($skipped),'failed_count'=>count($failed),'reorder_count'=>$counts['reorder'],'sufficient_count'=>$counts['sufficient'],'watch_count'=>$counts['watch'],'success'=>$ok,'skipped'=>$skipped,'failed'=>$failed,'rows'=>$rows]);
}catch(Throwable $e){error_log('Forecast all error: '.$e->getMessage());all_reply(500,['ok'=>false,'message'=>'Không thể chạy dự báo hàng loạt. Kiểm tra nhật ký máy chủ.']);}
