<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/includes/ai_advice.php';
function make_future(int $n, float $qty): array {
    $out=[]; for($i=0;$i<$n;$i++)$out[]=['date'=>(new DateTimeImmutable('2026-12-04'))->modify('+'.$i.' days')->format('Y-m-d'), 'quantity'=>$qty];
    return $out;
}
$cases=[
    ['name'=>'urgent zero-stock','product'=>['stock_quantity'=>0,'min_stock'=>5,'unit'=>'cái'],'future'=>make_future(7,2),'expected_level'=>'urgent','expected_order'=>19],
    ['name'=>'warning before stockout','product'=>['stock_quantity'=>10,'min_stock'=>3,'unit'=>'cái'],'future'=>make_future(7,2),'expected_level'=>'warning','expected_order'=>7],
    ['name'=>'good enough stock','product'=>['stock_quantity'=>40,'min_stock'=>5,'unit'=>'cái'],'future'=>make_future(7,2),'expected_level'=>'good','expected_order'=>0],
    ['name'=>'safety stock with no forecast','product'=>['stock_quantity'=>2,'min_stock'=>5,'unit'=>'cái'],'future'=>make_future(7,0),'expected_level'=>'warning','expected_order'=>3],
    ['name'=>'zero demand and no safety','product'=>['stock_quantity'=>0,'min_stock'=>0,'unit'=>'cái'],'future'=>make_future(7,0),'expected_level'=>'good','expected_order'=>0],
];
foreach($cases as $c){
    $answer=sales_ai_business_advice($c['product'],$c['future'],array_fill(0,28,1),0.5);
    if($answer['level']!==$c['expected_level']||$answer['metrics']['suggested_order']!==$c['expected_order']){
        fwrite(STDERR,'FAIL '.$c['name'].': '.json_encode($answer,JSON_UNESCAPED_UNICODE).PHP_EOL);exit(1);
    }
    echo 'PASS '.$c['name'].' => '.$answer['title'].', nhập '.$answer['metrics']['suggested_order'].PHP_EOL;
}
