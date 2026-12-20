<?php
declare(strict_types=1);
/** CLI compatibility tests against sales_ai_db_moc2_final only. */
putenv('SALES_DB_NAME=sales_ai_db_moc2_final');
$_SERVER['SALES_DB_NAME'] = 'sales_ai_db_moc2_final';
require_once dirname(__DIR__, 3) . '/includes/database.php';
require_once dirname(__DIR__, 3) . '/includes/ai_forecast.php';

$pdo = sales_db();
$db = $pdo->query('SELECT DATABASE()')->fetchColumn();
if ($db !== 'sales_ai_db_moc2_final') {
    fwrite(STDERR, "Wrong DB: $db\n");
    exit(1);
}
$out = [];
$out['db'] = $db;
$out['version'] = $pdo->query('SELECT VERSION()')->fetchColumn();

$p = $pdo->query('SELECT product_id,item_type,recipe_enabled,recipe_data IS NULL AS recipe_null,stock_quantity FROM products WHERE product_id=1')->fetch();
$out['product_1'] = $p;

$store = 3;
$cat = (int)$pdo->query("SELECT category_id FROM categories WHERE store_id=3 LIMIT 1")->fetchColumn();
$pdo->beginTransaction();
$ins = $pdo->prepare('INSERT INTO products(category_id,supplier_id,product_name,barcode,cost_price,selling_price,stock_quantity,min_stock,unit,status,store_id,image_path) VALUES(?,?,?,NULL,?,?,?,?,?,?,?,NULL)');
$ins->execute([$cat, null, 'MOC2_FINAL_TEST_SP', 1000, 2000, 50, 5, 'cai', 1, $store]);
$newId = (int)$pdo->lastInsertId();
$row = $pdo->prepare('SELECT item_type,recipe_enabled,recipe_data,stock_quantity FROM products WHERE product_id=? AND store_id=?');
$row->execute([$newId, $store]);
$out['insert_defaults'] = $row->fetch();
$pdo->rollBack();
$out['insert_rolled_back'] = (int)$pdo->query("SELECT COUNT(*) FROM products WHERE product_name='MOC2_FINAL_TEST_SP'")->fetchColumn();

$pid = 1;
$qty = 2;
$before = (int)$pdo->query("SELECT stock_quantity FROM products WHERE product_id=$pid AND store_id=$store")->fetchColumn();
$pdo->beginTransaction();
$get = $pdo->prepare('SELECT product_id,product_name,selling_price,stock_quantity FROM products WHERE store_id=? AND product_id=? AND status=1 FOR UPDATE');
$get->execute([$store, $pid]);
$prod = $get->fetch();
$detail = $pdo->prepare('INSERT INTO sales_order_details(store_id,order_id,product_id,quantity,unit_price,discount,subtotal,product_name_snapshot) VALUES(?,?,?,?,?,0,?,?)');
$stock = $pdo->prepare('UPDATE products SET stock_quantity=stock_quantity-? WHERE product_id=? AND store_id=? AND stock_quantity>=?');
$inv = $pdo->prepare("INSERT INTO inventory_transactions(store_id,product_id,user_id,transaction_type,quantity,reference_type,reference_id,transaction_date,note) VALUES(?,?,?,'export',?,'sale',?,NOW(),?)");
$ord = $pdo->prepare("INSERT INTO sales_orders(store_id,order_code,customer_id,user_id,order_date,total_amount,discount,final_amount,payment_method,payment_status,order_status,note,checkout_token) VALUES(?,?,NULL,9,NOW(),?,?,?,'cash','paid','completed',NULL,?)");
$token = bin2hex(random_bytes(16));
$code = 'SA3-TEST-' . strtoupper(bin2hex(random_bytes(3)));
$price = (int)round((float)$prod['selling_price']);
$line = $price * $qty;
$ord->execute([$store, $code, $line, 0, $line, $token]);
$oid = (int)$pdo->lastInsertId();
$detail->execute([$store, $oid, $pid, $qty, $price, $line, $prod['product_name']]);
$stock->execute([$qty, $pid, $store, $qty]);
$out['sale_stock_rowcount'] = $stock->rowCount();
$inv->execute([$store, $pid, 9, $qty, $oid, 'Bán hàng test clone']);
$afterSale = (int)$pdo->query("SELECT stock_quantity FROM products WHERE product_id=$pid")->fetchColumn();
$vd = $pdo->query("SELECT variant_data, recipe_snapshot FROM sales_order_details WHERE order_id=$oid")->fetch();
$out['sale'] = ['before' => $before, 'after' => $afterSale, 'delta' => $before - $afterSale, 'variant_null' => $vd['variant_data'] === null, 'recipe_snap_null' => $vd['recipe_snapshot'] === null];
$pdo->rollBack();
$afterRb = (int)$pdo->query("SELECT stock_quantity FROM products WHERE product_id=$pid")->fetchColumn();
$out['sale_txn_rollback_stock'] = $afterRb;

$pdo->beginTransaction();
$sup = (int)$pdo->query("SELECT supplier_id FROM suppliers WHERE store_id=3 AND status=1 LIMIT 1")->fetchColumn();
$q = $pdo->prepare("INSERT INTO purchase_orders(purchase_code,supplier_id,user_id,purchase_date,total_amount,purchase_status,note,store_id) VALUES(?,?,9,NOW(),1000,'pending','clone test',?)");
$q->execute(['PN3TEST' . bin2hex(random_bytes(2)), $sup, $store]);
$poid = (int)$pdo->lastInsertId();
$d = $pdo->prepare('INSERT INTO purchase_order_details(purchase_id,product_id,quantity,unit_price,subtotal,store_id) VALUES(?,?,?,?,?,?)');
$d->execute([$poid, $pid, 3, 1000, 3000, $store]);
$line = $pdo->query("SELECT purchase_unit, conversion_factor, base_quantity FROM purchase_order_details WHERE purchase_id=$poid")->fetch();
$out['purchase_new_cols_null'] = $line['purchase_unit'] === null && $line['conversion_factor'] === null && $line['base_quantity'] === null;
$lock = $pdo->prepare('SELECT product_id FROM products WHERE store_id=? AND product_id=? AND status=1 FOR UPDATE');
$lock->execute([$store, $pid]);
$st = $pdo->prepare('UPDATE products SET stock_quantity=stock_quantity+? WHERE store_id=? AND product_id=?');
$st->execute([3, $store, $pid]);
$log = $pdo->prepare("INSERT INTO inventory_transactions(store_id,product_id,user_id,transaction_type,quantity,reference_type,reference_id,transaction_date,note) VALUES(?,?,9,'import',?,'purchase',?,NOW(),'test')");
$log->execute([$store, $pid, 3, $poid]);
$afterPo = (int)$pdo->query("SELECT stock_quantity FROM products WHERE product_id=$pid")->fetchColumn();
$out['purchase_stock'] = ['before' => $before, 'after' => $afterPo];
$pdo->rollBack();

$cross = $pdo->prepare('SELECT COUNT(*) FROM products WHERE store_id=? AND product_id=?');
$cross->execute([4, 1]);
$out['store_isolation_product_1_in_store_4'] = (int)$cross->fetchColumn();

$series = ai_daily_series($pdo, $store, $pid);
$best = ai_baseline_best($series['history'], 7, 'auto');
$out['ai'] = ['history_days' => count($series['history']), 'sum_qty' => array_sum($series['history']), 'model' => $best['model'], 'mae' => $best['mae'], 'horizon' => count($best['daily'])];

$demo = (int)$pdo->query("SELECT COUNT(*) FROM forecasts WHERE model_name='DEMO Moving Average'")->fetchColumn();
$out['forecast_demo_count'] = $demo;
$out['forecast_total'] = (int)$pdo->query('SELECT COUNT(*) FROM forecasts')->fetchColumn();

$low = $pdo->query('SELECT COUNT(*) FROM products WHERE store_id=3 AND stock_quantity<=min_stock AND status=1')->fetchColumn();
$out['low_stock_store3'] = (int)$low;

file_put_contents(__DIR__ . '/clone_app_compat.json', json_encode($out, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
echo json_encode($out, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), PHP_EOL;
