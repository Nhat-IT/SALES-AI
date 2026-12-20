<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
$root=dirname(__DIR__);$tests=0;
function check611(bool $pass,string $label):void{global $tests;$tests++;if(!$pass)throw new RuntimeException('FAIL '.$label);echo "PASS $label\n";}
$read=static fn($p)=>file_get_contents($root.'/'.$p);
require_once $root.'/includes/product_images.php';
check611(v611_product_image_url('uploads/products/12/'.str_repeat('a',32).'.png',12)!=='','Image path tenant 12');
check611(v611_product_image_url('uploads/products/13/'.str_repeat('a',32).'.png',12)==='','Reject cross-store image');
check611(v611_product_image_url('../../etc/passwd',12)==='','Reject traversal');
check611(str_contains($read('products.php'),'enctype="multipart/form-data"'),'Image form');
check611(str_contains($read('products.php'),'v611_save_product_image'),'Image saved server side');
check611(str_contains($read('sales.php'),'max-height:calc(4 * 158px + 3 * 13px)'),'4 visible product rows');
check611(str_contains($read('forecasts.php'),'.ai-layout .ai-panel{display:block'),'Forecast layout collision fixed');
check611(str_contains($read('purchases.php'),'$pendingOrders=v61_query'),'Pending orders separate full list');
check611(str_contains($read('purchases.php'),'v611_purchase_product'),'Purchase product lookup');
check611(str_contains($read('store_settings.php'),'window.salesAddSuggestedCategory'),'Suggested category click');
check611(str_contains($read('assets/js/main.js'),'duration=3000'),'Toast 3 seconds');
check611(str_contains($read('database/V6_1_1_THEM_ANH_SAN_PHAM.sql'),'information_schema.COLUMNS'),'Non-destructive schema migration');
echo "PASSED $tests UI/static checks\n";
