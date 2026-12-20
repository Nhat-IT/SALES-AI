<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
require_once dirname(__DIR__).'/includes/database.php';
require_once dirname(__DIR__).'/includes/barcode.php';
$pdo=sales_db();
$pdo->exec('CREATE TEMPORARY TABLE products (product_id INT PRIMARY KEY, store_id INT NOT NULL, barcode VARCHAR(100) NULL UNIQUE) ENGINE=InnoDB');
$pdo->beginTransaction();
try {
 $pdo->exec("INSERT INTO products VALUES (10,1,NULL),(11,1,'SP10'),(12,2,NULL),(13,1,'old-code')");
 $checks=[
  'collision retries' => sales_assign_product_barcode($pdo,1,10)==='SP10-1',
  'existing barcode preserved' => sales_assign_product_barcode($pdo,1,13)==='old-code',
  'generated barcode stable' => sales_assign_product_barcode($pdo,1,10)==='SP10-1',
 ];
 try { sales_assign_product_barcode($pdo,1,12); $checks['store isolation']=false; }
 catch (RuntimeException $e) { $checks['store isolation']=true; }
 foreach($checks as $name=>$pass) { if(!$pass) throw new RuntimeException('FAIL '.$name); echo 'PASS '.$name.PHP_EOL; }
} finally { $pdo->rollBack(); }
