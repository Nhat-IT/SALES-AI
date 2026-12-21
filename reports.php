<?php
declare(strict_types=1);
require_once __DIR__.'/includes/permissions.php';
require_once __DIR__.'/includes/product_images.php';
require_roles(['store_admin','manager']);
$storeId=sales_store_id();if(!$storeId){http_response_code(403);exit('Không tìm thấy cửa hàng.');}
$pdo=sales_db();$tz=new DateTimeZone('Asia/Ho_Chi_Minh');$now=new DateTimeImmutable('today',$tz);
$start=(string)($_GET['start']??$now->modify('-29 days')->format('Y-m-d'));
$end=(string)($_GET['end']??$now->format('Y-m-d'));
$valid=static function(string $date):bool{$d=DateTimeImmutable::createFromFormat('!Y-m-d',$date);return $d!==false&&$d->format('Y-m-d')===$date;};
$startDate=DateTimeImmutable::createFromFormat('!Y-m-d',$start,$tz);$endDate=DateTimeImmutable::createFromFormat('!Y-m-d',$end,$tz);
if(!$valid($start)||!$valid($end)||!$startDate||!$endDate||$start>$end||((int)$startDate->diff($endDate)->days+1)>366){http_response_code(422);exit('Khoảng ngày không hợp lệ (tối đa 366 ngày).');}
$startAt=$start.' 00:00:00';$endAt=(new DateTimeImmutable($end,$tz))->modify('+1 day')->format('Y-m-d').' 00:00:00';
$condition="o.store_id=? AND o.order_status='completed' AND o.payment_status='paid' AND o.order_date>=? AND o.order_date<?";
$params=[$storeId,$startAt,$endAt];
// Truy xuất CSV thực tế; không sử dụng số liệu giao diện giả lập.
if(isset($_GET['export'])&&$_GET['export']==='csv'){
 header('Content-Type: text/csv; charset=UTF-8');header('Content-Disposition: attachment; filename="sales_ai_revenue_'.$start.'_'.$end.'.csv"');header('X-Content-Type-Options: nosniff');header('Cache-Control: no-store');
 $out=fopen('php://output','wb');fwrite($out,"\xEF\xBB\xBF");
 fputcsv($out,['Mã đơn','Ngày','Nhân viên','Khách hàng','Doanh thu (VND)','Thanh toán']);
 $countQ=$pdo->prepare('SELECT COUNT(*) FROM sales_orders o WHERE '.$condition);$countQ->execute($params);$csvCount=(int)$countQ->fetchColumn();
 if($csvCount>10000)fputcsv($out,['Cảnh báo','CSV chỉ xuất tối đa 10.000 đơn mới nhất','Tổng đơn trong kỳ',$csvCount]);
 $q=$pdo->prepare('SELECT o.order_id,o.order_code,o.order_date,u.full_name,COALESCE(c.customer_name,\'Khách lẻ\') customer_name,o.final_amount,o.payment_method FROM sales_orders o JOIN users u ON u.user_id=o.user_id AND u.store_id=o.store_id LEFT JOIN customers c ON c.customer_id=o.customer_id AND c.store_id=o.store_id WHERE '.$condition.' ORDER BY o.order_date DESC,o.order_id DESC LIMIT 10000');
 $q->execute($params);
 foreach($q as $row){unset($row['order_id']);$values=array_values($row);foreach($values as &$v){$v=(string)$v;if(preg_match('/^[=+@\-]/u',$v))$v="'".$v;}unset($v);fputcsv($out,$values);}
 fclose($out);exit;
}
$q=$pdo->prepare('SELECT COUNT(*) order_count,COALESCE(SUM(o.final_amount),0) revenue,COALESCE(AVG(o.final_amount),0) avg_order FROM sales_orders o WHERE '.$condition);$q->execute($params);$summary=$q->fetch();
$q=$pdo->prepare('SELECT DATE(o.order_date) day,SUM(o.final_amount) amount FROM sales_orders o WHERE '.$condition.' GROUP BY DATE(o.order_date) ORDER BY day');$q->execute($params);$days=[];foreach($q as $row)$days[$row['day']]=(float)$row['amount'];
// Trong khoảng dài, tổng hợp tối đa 12 nhóm theo thứ tự thời gian để tránh biểu đồ bị nén.
$intervalDays=(int)$startDate->diff($endDate)->days+1;
$size=max(1,(int)ceil($intervalDays/12));$groups=[];$dates=new DateTimeImmutable($start,$tz);
for($i=0;$i<$intervalDays;$i++){ $d=$dates->modify('+'.$i.' days');$index=intdiv($i,$size);$label=$d->format('d/m');if(!isset($groups[$index]))$groups[$index]=['first'=>$label,'last'=>$label,'amount'=>0];$groups[$index]['last']=$label;$groups[$index]['amount']+=$days[$d->format('Y-m-d')]??0; }
$max=max(1,...array_column($groups,'amount'));
$q=$pdo->prepare('SELECT o.order_id,o.order_code,o.order_date,u.full_name,COALESCE(c.customer_name,\'Khách lẻ\') customer_name,o.final_amount,o.payment_method FROM sales_orders o JOIN users u ON u.user_id=o.user_id AND u.store_id=o.store_id LEFT JOIN customers c ON c.customer_id=o.customer_id AND c.store_id=o.store_id WHERE '.$condition.' ORDER BY o.order_date DESC,o.order_id DESC LIMIT 100');
$q->execute($params);$orders=$q->fetchAll();
$q=$pdo->prepare('SELECT p.product_name,p.image_path,SUM(d.quantity) qty,SUM(CASE WHEN o.total_amount>0 THEN d.subtotal*(o.final_amount/o.total_amount) ELSE 0 END) revenue FROM sales_order_details d JOIN sales_orders o ON o.order_id=d.order_id AND o.store_id=d.store_id JOIN products p ON p.product_id=d.product_id AND p.store_id=d.store_id WHERE '.$condition.' GROUP BY p.product_id,p.product_name,p.image_path ORDER BY qty DESC LIMIT 8');$q->execute($params);$top=$q->fetchAll();
$recommendations=[];
$reportCount=(int)$summary['order_count'];
$revenue=(float)$summary['revenue'];
if($reportCount===0) {
    $recommendations[]='Chưa có đơn hàng đã thanh toán trong khoảng ngày này. Kiểm tra khoảng thời gian hoặc tình hình bán hàng trước khi lập kế hoạch nhập hàng.';
} else {
    $recommendations[]='Trong kỳ có '.number_format($reportCount,0,',','.').' đơn hàng, doanh thu '.sales_format_money($revenue, true).'. Tiếp tục theo dõi doanh thu theo từng kỳ để điều chỉnh kế hoạch bán.';
    if ($intervalDays>=7) {
        $firstDays=intdiv($intervalDays,2);$secondDays=$intervalDays-$firstDays;
        $firstSum=0.0;$secondSum=0.0;
        for($i=0;$i<$intervalDays;$i++) {
            $key=(new DateTimeImmutable($start,$tz))->modify('+'.$i.' days')->format('Y-m-d');
            if($i<$firstDays)$firstSum+=(float)($days[$key]??0);
            else $secondSum+=(float)($days[$key]??0);
        }
        $before=$firstSum/max(1,$firstDays);$after=$secondSum/max(1,$secondDays);
        if($before>0) {
            $delta=($after-$before)/$before*100;
            if($delta>=10) $recommendations[]='Doanh thu bình quân ngày ở nửa sau kỳ tăng '.number_format($delta,0,',','.').'% so với nửa đầu; kiểm tra lượng tồn của các sản phẩm đang bán tốt để chủ động bổ sung.';
            elseif($delta<=-10)$recommendations[]='Doanh thu bình quân ngày ở nửa sau kỳ giảm '.number_format(abs($delta),0,',','.').'% so với nửa đầu; nên rà soát sản phẩm bán chậm và hoạt động bán hàng.';
            else $recommendations[]='Doanh thu bình quân ngày giữa hai nửa kỳ tương đối ổn định; tiếp tục theo dõi xu hướng bán và tồn kho.';
        } elseif($after>0) {
            $recommendations[]='Nửa sau kỳ đã bắt đầu phát sinh doanh thu; theo dõi thêm các ngày tiếp theo trước khi tăng nhập hàng.';
        }
    }
    if($top) {
        $leader=$top[0];
        $recommendations[]='Sản phẩm bán nhiều nhất trong kỳ là '.(string)$leader['product_name'].' ('.number_format((int)$leader['qty'],0,',','.').' đơn vị). Ưu tiên xem tồn kho và dự báo sản phẩm này.';
    }
}
$lowStockStmt=$pdo->prepare('SELECT product_name,stock_quantity,min_stock FROM products WHERE store_id=? AND status=1 AND stock_quantity<=min_stock ORDER BY (min_stock-stock_quantity) DESC,product_name LIMIT 3');
$lowStockStmt->execute([$storeId]);$lowStockItems=$lowStockStmt->fetchAll();
if($lowStockItems) {
    $names=implode(', ',array_map(static fn($v)=>(string)$v['product_name'],$lowStockItems));
    $recommendations[]='Cần kiểm tra tồn kho hiện tại của: '.$names.'. Đây là các mặt hàng đã chạm hoặc dưới mức tồn tối thiểu.';
}
$money=static fn($value)=>sales_format_money($value, true);
function report_h(mixed $v):string{return sales_escape((string)$v);}
$query=http_build_query(['start'=>$start,'end'=>$end]);
?><!doctype html><html lang="<?=sales_locale()?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?=ui('Báo cáo doanh thu','Revenue reports')?> | SALES AI</title><link rel="stylesheet" href="assets/css/style.css"><link rel="stylesheet" href="assets/css/session_extras.css?v=20261122v4"><link rel="stylesheet" href="assets/css/phase2_charts.css?v=4"><style>.rpt-insights{background:#f0f7ff;border:1px solid #bfdbfe;border-radius:15px;padding:19px;margin:18px 0}.rpt-insights h3{margin:0 0 11px;color:#17365e}.rpt-insights ul{padding-left:21px;margin:0}.rpt-insights li{line-height:1.65;margin:8px 0}.rpt-panel{background:var(--card-bg,#fff);border:1px solid #ced9e9;border-radius:15px;padding:20px;margin:18px 0}.rpt-filters{display:flex;flex-wrap:wrap;align-items:end;gap:12px}.rpt-filters label{display:grid;gap:6px;font-weight:600}.rpt-filters input{padding:9px;border:1px solid #abc1de;border-radius:9px}.rpt-filters button,.rpt-export{background:#2563eb;color:#fff;padding:10px 15px;border-radius:9px;border:0;text-decoration:none}.rpt-metrics{display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:12px}.rpt-metrics article{padding:20px;border:1px solid #d7e3f1;border-radius:12px;display:grid;gap:10px;background:#eaf2ff}.rpt-metrics strong{font-size:23px;color:#164783}.rpt-scroll{overflow-x:auto}.rpt-scroll table{width:100%;min-width:600px;border-collapse:collapse}.rpt-scroll th,.rpt-scroll td{padding:10px;text-align:left;border-bottom:1px solid #dce5f2}.rpt-scroll th{white-space:nowrap}body[data-sales-theme=dark] .rpt-insights{background:#f0f7ff;border:1px solid #bfdbfe;border-radius:15px;padding:19px;margin:18px 0}.rpt-insights h3{margin:0 0 11px;color:#17365e}.rpt-insights ul{padding-left:21px;margin:0}.rpt-insights li{line-height:1.65;margin:8px 0}.rpt-panel{background:#1d293b;color:#f4f7ff}body[data-sales-theme=dark] .rpt-metrics article{background:#233951}body[data-sales-theme=dark] .rpt-metrics strong{color:#dceafe}body[data-sales-theme=dark] .rpt-filters input{background:#263951;color:white}</style></head>
<body><div class="app-container"><?php include __DIR__.'/includes/sidebar.php';?><main class="main-content"><?php include __DIR__.'/includes/header.php';?><div class="page-content"><div class="content-heading"><div><h2><?=ui('Báo cáo doanh thu','Revenue reports')?></h2><p><?=ui('Tổng hợp kết quả bán hàng và đề xuất điều hành cửa hàng.','Sales performance and recommended actions.')?></p><a href="sales_history.php" style="display:inline-block;margin-top:8px;color:#2563eb;font-weight:700"><?=ui('Xem / in lại hóa đơn đã bán →','View / reprint sold invoices →')?></a></div></div>
<section class="rpt-panel"><form method="get" class="rpt-filters"><label><?=ui('Từ ngày','From')?> <input type="date" name="start" value="<?=report_h($start)?>" required></label><label><?=ui('Đến ngày','To')?> <input type="date" name="end" value="<?=report_h($end)?>" required></label><button><?=ui('Lọc báo cáo','Apply filter')?></button><a class="rpt-export" href="?<?=report_h($query)?>&amp;export=csv"><?=ui('Xuất CSV','Export CSV')?></a></form></section>
<div class="rpt-metrics"><article><small><?=ui('Tổng doanh thu','Total revenue')?></small><strong><?=$money($summary['revenue'])?></strong></article><article><small><?=ui('Đơn đã thanh toán','Paid orders')?></small><strong><?=number_format((int)$summary['order_count'],0,',','.')?></strong></article><article><small><?=ui('Giá trị đơn trung bình','Average order')?></small><strong><?=$money(round((float)$summary['avg_order']))?></strong></article><article><small><?=ui('Sản phẩm bán chạy','Best-selling products')?></small><strong><?=count($top)?> <?=ui('mặt hàng','products')?></strong></article></div>
<section class="rpt-insights" aria-label="<?=ui('Nhận xét và đề xuất','Insights and recommendations')?>">
  <h3><?=ui('Nhận xét và đề xuất','Insights and recommendations')?></h3>
  <ul><?php foreach($recommendations as $text):?><li><?=report_h($text)?></li><?php endforeach;?></ul>
  <p><a href="forecasts.php">Xem dự báo nhu cầu và kế hoạch bổ sung hàng</a></p>
</section>
<section class="rpt-panel"><h3><?=ui('Doanh thu theo thời gian','Revenue over time')?></h3><div class="sales-owner-chart" role="img" aria-label="Revenue chart"><?php foreach($groups as $v):$height=max(4,(int)round($v['amount']/$max*170));$label=$v['first']===$v['last']?$v['first']:$v['first'].'–'.$v['last'];$tip=$label.': '.$money($v['amount']);?><div class="sales-owner-column" data-chart-tip="<?=report_h($tip)?>" aria-label="<?=report_h($tip)?>"><strong><?=report_h($v['amount']>=1000000?number_format($v['amount']/1000000,1,',','.').'tr':number_format($v['amount']/1000,0,',','.').'k')?></strong><div class="bar" style="--sales-bar-h:<?=$height?>px"></div><small><?=report_h($label)?></small></div><?php endforeach;?></div></section>
<section class="rpt-panel"><h3><?=ui('Sản phẩm bán chạy','Top products')?></h3><div class="rpt-scroll"><table><thead><tr><th><?=ui('Sản phẩm','Product')?></th><th><?=ui('Đã bán','Units')?></th><th><?=ui('Doanh thu','Revenue')?></th></tr></thead><tbody><?php foreach($top as $t):?><tr><td><span class="v611-product-name"><?=v611_product_image_html($t['image_path']??'',(int)$storeId,'v611-product-thumb',(string)$t['product_name'])?><span><?=report_h($t['product_name'])?></span></span></td><td><?=number_format((int)$t['qty'])?></td><td><?=$money($t['revenue'])?></td></tr><?php endforeach;if(!$top):?><tr><td colspan="3"><?=ui('Không có dữ liệu cho khoảng thời gian này.','No records in selected period.')?></td></tr><?php endif;?></tbody></table></div></section>
<section class="rpt-panel"><h3><?=ui('Giao dịch gần nhất (tối đa 100)','Recent transactions (up to 100)')?></h3><div class="rpt-scroll"><table><thead><tr><th><?=ui('Mã đơn','Order code')?></th><th><?=ui('Ngày','Date')?></th><th><?=ui('Nhân viên','Staff')?></th><th><?=ui('Khách hàng','Customer')?></th><th><?=ui('Doanh thu','Revenue')?></th></tr></thead><tbody><?php foreach($orders as $o):?><tr><td><a href="receipt.php?id=<?= (int)($o['order_id']??0) ?>" target="_blank" rel="noopener"><?=report_h($o['order_code'])?></a></td><td><?=report_h($o['order_date'])?></td><td><?=report_h($o['full_name'])?></td><td><?=report_h($o['customer_name'])?></td><td><?=$money($o['final_amount'])?></td></tr><?php endforeach;if(!$orders):?><tr><td colspan="5"><?=ui('Chưa có giao dịch phù hợp.','No matching transactions.')?></td></tr><?php endif;?></tbody></table></div></section>
</div><?php include __DIR__.'/includes/footer.php';?></main></div><script src="assets/js/main.js"></script><script src="assets/js/chart_tooltips.js"></script></body></html>
