<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/includes/permissions.php';
require_once dirname(__DIR__).'/includes/product_images.php';
require_once dirname(__DIR__).'/includes/ai_forecast.php';
require_once dirname(__DIR__).'/includes/ai_advice.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
function ai_response(int $code,array $payload): never {http_response_code($code);echo json_encode($payload,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);exit;}
if(!sales_authorized()) ai_response(401,['ok'=>false,'message'=>'Cần đăng nhập.']);
if(!in_array(sales_role(),['store_admin','manager'],true))ai_response(403,['ok'=>false,'message'=>'Không có quyền dự báo.']);
if(!empty($_SESSION['must_change_password'])||empty($_SESSION['pin_is_set'])||sales_session_locked())ai_response(423,['ok'=>false,'message'=>'Cần hoàn thành xác thực hoặc mở khóa phiên.']);
$store=sales_store_id();if(!$store)ai_response(403,['ok'=>false,'message'=>'Thiếu cửa hàng.']);
$method=$_SERVER['REQUEST_METHOD']??'GET';
if(!in_array($method,['GET','POST'],true))ai_response(405,['ok'=>false,'message'=>'Phương thức không hợp lệ.']);
try {
    $payload=$method==='POST'?json_decode(file_get_contents('php://input'),true,32,JSON_THROW_ON_ERROR):$_GET;
    if(!is_array($payload))throw new InvalidArgumentException('Dữ liệu không hợp lệ.');
    if($method==='POST') {
        if(!sales_check_csrf((string)($payload['csrf']??'')))ai_response(419,['ok'=>false,'message'=>'Phiên làm việc đã hết hạn. Vui lòng tải lại trang.']);
        if(($_SESSION['store_status']??'')!=='active')ai_response(403,['ok'=>false,'message'=>'Cửa hàng tạm khóa không thể lưu dự báo.']);
    }
    $product=filter_var($payload['product_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
    $days=filter_var($payload['days']??7,FILTER_VALIDATE_INT);
    $chosen=(string)($payload['method']??'auto');
    if(!$product||!in_array($days,[7,14,30],true)||!in_array($chosen,['auto','moving','weekly'],true))ai_response(422,['ok'=>false,'message'=>'Sản phẩm hoặc lựa chọn dự báo không hợp lệ.']);
    $pdo=sales_db();$q=$pdo->prepare('SELECT product_id,product_name,barcode,stock_quantity,min_stock,unit,image_path FROM products WHERE store_id=? AND product_id=? AND status=1');$q->execute([$store,$product]);$info=$q->fetch();
    if(!$info)ai_response(404,['ok'=>false,'message'=>'Không tìm thấy sản phẩm của cửa hàng.']);$info['image']=v611_product_image_src($info['image_path']??'',$store);
    $series=ai_daily_series($pdo,$store,$product);
    $viewSaved=$method==='GET' && (string)($payload['view']??'')==='saved';
    $dataStatus=array_sum($series['history'])<=0?'insufficient':(count($series['history'])<35?'short':'ok');
    if($viewSaved) {
        $q=$pdo->prepare("SELECT period_start,predicted_quantity,evaluation_metric,model_name FROM forecasts
           WHERE store_id=? AND product_id=? AND forecast_date=?
             AND model_name IN ('RandomForestRegressor','MovingAverage7','WeeklySeasonal7')
           ORDER BY evaluation_metric ASC, period_start ASC");
        $q->execute([$store,$product,$series['forecast_date']]);
        $allSaved=$q->fetchAll();
        if(!$allSaved)ai_response(404,['ok'=>false,'message'=>'Chưa có dự báo đã lưu trong ngày cho sản phẩm này.']);
        $byModel=[];
        foreach($allSaved as $row)$byModel[$row['model_name']][]=$row;
        $wantModel=(string)($payload['model']??'');
        $picked=null;$pickedMae=null;
        foreach($byModel as $name=>$rows){
            usort($rows,static fn($a,$b)=>strcmp((string)$a['period_start'],(string)$b['period_start']));
            if($wantModel!=='' && $name!==$wantModel)continue;
            $mae=(float)$rows[0]['evaluation_metric'];
            if($picked===null || $mae<$pickedMae){$picked=$rows;$pickedMae=$mae;}
        }
        if($wantModel!=='' && $picked===null)ai_response(404,['ok'=>false,'message'=>'Không có dự báo đã lưu với mô hình đã chọn.']);
        $start=new DateTimeImmutable($series['forecast_date']);
        $slice=array_slice($picked,0,$days);
        if(count($slice)<$days)ai_response(404,['ok'=>false,'message'=>'Dự báo đã lưu chưa đủ số ngày để xem lại.']);
        foreach($slice as $i=>$row){
            if($row['period_start']!==$start->modify('+'.$i.' days')->format('Y-m-d')){
                ai_response(404,['ok'=>false,'message'=>'Dự báo đã lưu không khớp khoảng ngày hiện tại.']);
            }
        }
        $best=['model'=>(string)$picked[0]['model_name'],'mae'=>$pickedMae,'daily'=>array_map(static fn($r)=>(float)$r['predicted_quantity'],$slice),'compared_mae'=>[]];
    } else {
    $best=ai_baseline_best($series['history'],$days,$chosen);
    if($chosen==='auto' && $method==='GET') {
        $q=$pdo->prepare("SELECT period_start,predicted_quantity,evaluation_metric,model_name FROM forecasts
           WHERE store_id=? AND product_id=? AND forecast_date=?
             AND model_name IN ('RandomForestRegressor','MovingAverage7','WeeklySeasonal7')
             AND period_start>=? ORDER BY period_start LIMIT 30");
        $q->execute([$store,$product,$series['forecast_date'],$series['forecast_date']]);$savedRows=$q->fetchAll();
        if(count($savedRows)>=$days) {
            $start=new DateTimeImmutable($series['forecast_date']);$matches=true;
            foreach(array_slice($savedRows,0,$days) as $i=>$row)if($row['period_start']!==$start->modify('+'.$i.' days')->format('Y-m-d')){$matches=false;break;}
            if($matches){
                $best['model']=(string)$savedRows[0]['model_name'];
                $best['mae']=(float)$savedRows[0]['evaluation_metric'];
                $best['daily']=array_map(static fn($r)=>(float)$r['predicted_quantity'],array_slice($savedRows,0,$days));
            }
        }
    }
    }
    $start=new DateTimeImmutable($series['forecast_date']);$future=[];
    foreach($best['daily'] as $i=>$qty)$future[]=['date'=>$start->modify('+'.$i.' days')->format('Y-m-d'),'quantity'=>round((float)$qty,2)];
    $result=['ok'=>true,'product'=>$info,'history'=>array_map(static fn($date,$qty)=>['date'=>$date,'quantity'=>$qty],array_slice($series['dates'],-28),array_slice($series['history'],-28)),
      'future'=>$future,'model'=>$best['model'],'mae'=>$best['mae'],'compared_mae'=>$best['compared_mae'],
      'total'=>round(array_sum($best['daily']),2),'reorder'=>max(0,(int)ceil(array_sum($best['daily'])+(int)$info['min_stock']-(int)$info['stock_quantity'])),
      'insights'=>sales_ai_business_advice($info,$future,$series['history'],(float)$best['mae']),'source'=>'paid_completed_orders',
      'training_start'=>$series['dates'][0]??null,'training_end'=>end($series['dates'])?:null,'train_days'=>count($series['history']),'data_status'=>$dataStatus,'view_mode'=>$viewSaved?'saved':'computed'];
    if($method==='POST') {
        // POS / forecast UI saves reproducible baselines; the independent ML importer saves RandomForest separately.
        if($best['model']==='RandomForestRegressor')ai_response(422,['ok'=>false,'message'=>'Dự báo Python chỉ được lưu bằng trình nhập CLI.']);
        $pdo->beginTransaction();
        try {
            $delete=$pdo->prepare('DELETE FROM forecasts WHERE store_id=? AND product_id=? AND forecast_date=? AND model_name=?');
            $delete->execute([$store,$product,$series['forecast_date'],$best['model']]);
            $insert=$pdo->prepare('INSERT INTO forecasts(store_id,product_id,forecast_date,period_start,period_end,predicted_quantity,actual_quantity,model_name,evaluation_metric) VALUES(?,?,?,?,?,?,NULL,?,?)');
            foreach($future as $row)$insert->execute([$store,$product,$series['forecast_date'],$row['date'],$row['date'],$row['quantity'],$best['model'],$best['mae']]);
            sales_audit('ai_forecast_saved',$store,'product',$product,['model'=>$best['model'],'horizon'=>$days,'mae'=>$best['mae']],true);
            $pdo->commit();$result['saved']=true;
        } catch(Throwable $e){$pdo->rollBack();throw $e;}
    }
    ai_response(200,$result);
} catch(InvalidArgumentException|JsonException $e){ai_response(422,['ok'=>false,'message'=>$e->getMessage()]);}
catch(Throwable $e){error_log('Forecast failed: '.$e->getMessage());ai_response(500,['ok'=>false,'message'=>'Không thể tính dự báo lúc này. Vui lòng thử lại sau.']);}
