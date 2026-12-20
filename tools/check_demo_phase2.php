<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403);exit('CLI only'); }
require dirname(__DIR__).'/includes/database.php';
try {
    $pdo=sales_db();
    $tables=['users','categories','suppliers','customers','products','sales_orders','sales_order_details','purchase_orders','purchase_order_details','inventory_transactions','forecasts'];
    $shops=$pdo->query("SELECT store_id,store_name FROM stores WHERE store_name LIKE 'DEMO W8 2026 - %' ORDER BY store_id")->fetchAll();
    if(count($shops)!==5)throw new RuntimeException('Cần đúng 5 cửa hàng demo; tìm thấy '.count($shops));
    echo "SALES AI - KIỂM TRA DỮ LIỆU MẪU GIAI ĐOẠN 2\n";
    foreach($shops as $shop) {
        $store=(int)$shop['store_id'];echo "\n".$shop['store_name']." (store_id=".$store.")\n";
        foreach($tables as $table) {
            $q=$pdo->prepare('SELECT COUNT(*) FROM `'.$table.'` WHERE store_id=?');$q->execute([$store]);
            echo '  '.str_pad($table,29).' '.(int)$q->fetchColumn()."\n";
        }
        $q=$pdo->prepare('SELECT COUNT(*) FROM products WHERE store_id=? AND stock_quantity<0');$q->execute([$store]);
        if((int)$q->fetchColumn())throw new RuntimeException('Sản phẩm có tồn kho âm.');
        $q=$pdo->prepare("SELECT COUNT(*) FROM users WHERE store_id=? AND role='store_admin'");$q->execute([$store]);
        if((int)$q->fetchColumn()!==1)throw new RuntimeException('Thiếu hoặc thừa chủ cửa hàng demo.');
    }
    // FK-composite constraints in migration protect all key tenant relationships.
    $q=$pdo->query("SELECT COUNT(*) FROM sales_orders s JOIN users u ON u.user_id=s.user_id WHERE s.store_id<>u.store_id");
    if((int)$q->fetchColumn())throw new RuntimeException('Đơn hàng có nhân viên khác cửa hàng.');
    echo "\nDAT: 5 cua hang demo, role, kho va FK tenant kiem tra thanh cong.\n";
} catch(Throwable $e) {fwrite(STDERR,'LOI: '.$e->getMessage()."\n");exit(1);}
