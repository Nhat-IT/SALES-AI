<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(403);exit;}
require_once dirname(__DIR__).'/includes/ai_forecast.php';
$data=[];for($i=0;$i<98;$i++)$data[]=($i%7===5||$i%7===6)?20:10;
$best=ai_baseline_best($data,7,'auto');
if($best['model']!=='WeeklySeasonal7'||$best['mae']>0.00001||$best['daily'][0]!==10.0){fwrite(STDERR,'AI seasonal regression failed: '.json_encode($best)."\n");exit(1);}
$moving=ai_baseline_best($data,7,'moving');
if($moving['model']!=='MovingAverage7'){fwrite(STDERR,"Moving average option failed\n");exit(1);}
echo "OK: 7-day moving average, weekly seasonality, MAE-14 and model choice.\n";
