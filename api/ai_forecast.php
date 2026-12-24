<?php
declare(strict_types=1);
/** SALES AI: 7-day moving average + weekly seasonal baselines; 14-day holdout MAE. */
function ai_daily_series(PDO $pdo, int $store, int $product, int $days=180): array {
    $tz=new DateTimeZone('Asia/Ho_Chi_Minh');
    $today=(new DateTimeImmutable('today',$tz));
    $start=$today->modify('-'.max(45,min(365,$days)).' days');
    $q=$pdo->prepare("SELECT DATE(o.order_date) AS day, SUM(d.quantity) AS qty
      FROM sales_order_details d JOIN sales_orders o ON o.order_id=d.order_id AND o.store_id=d.store_id
      WHERE o.store_id=? AND d.product_id=? AND o.order_status='completed'
        AND o.payment_status='paid' AND o.order_date>=? AND o.order_date<?
      GROUP BY DATE(o.order_date)");
    $q->execute([$store,$product,$start->format('Y-m-d'),$today->format('Y-m-d')]);
    $counts=[];foreach($q as $row)$counts[$row['day']]=(float)$row['qty'];
    $history=[];$dates=[];
    for($day=$start;$day<$today;$day=$day->modify('+1 day')) {
        $d=$day->format('Y-m-d');$history[]=$counts[$d]??0.0;$dates[]=$d;
    }
    return ['dates'=>$dates,'history'=>$history,'forecast_date'=>$today->format('Y-m-d')];
}
/** Cần ít nhất 35 ngày tính từ ngày có đơn bán đầu tiên (ngày 0 trước đó không tính). */
function ai_enough_history(array $history,int $min=35): bool {
    foreach(array_values($history) as $i=>$qty) if((float)$qty>0) return count($history)-$i>=$min;
    return false;
}
function ai_baseline_predict(array $history,int $horizon,string $method): array {
    $sequence=array_values(array_map('floatval',$history));$result=[];
    if(count($sequence)<7)throw new RuntimeException('Cần tối thiểu 7 ngày lịch sử.');
    for($i=0;$i<$horizon;$i++) {
        $n=count($sequence);$p=$method==='WeeklySeasonal7'?$sequence[$n-7]:array_sum(array_slice($sequence,-7))/7;
        $p=max(0,$p);$result[]=round($p,2);$sequence[]=$p;
    }
    return $result;
}
function ai_baseline_best(array $history,int $horizon=7,string $method='auto'): array {
    if(count($history)<35)throw new RuntimeException('Lịch sử chưa đủ dài để đánh giá MAE 14 ngày.');
    $train=array_slice($history,0,-14);$actual=array_slice($history,-14);
    $errors=[];
    foreach(['MovingAverage7','WeeklySeasonal7'] as $name) {
        $forecast=ai_baseline_predict($train,14,$name);
        $errors[$name]=round(array_sum(array_map(static fn($x,$y)=>abs($x-$y),$forecast,$actual))/14,4);
    }
    $chosen=$method==='moving'?'MovingAverage7':($method==='weekly'?'WeeklySeasonal7':($errors['MovingAverage7']<=$errors['WeeklySeasonal7']?'MovingAverage7':'WeeklySeasonal7'));
    return ['model'=>$chosen,'mae'=>$errors[$chosen],'compared_mae'=>$errors,'daily'=>ai_baseline_predict($history,$horizon,$chosen)];
}
