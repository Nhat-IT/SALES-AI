<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/includes/permissions.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');
function product_search_json(int $status, array $data): never {
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') product_search_json(405, ['ok'=>false,'message'=>'Chỉ hỗ trợ GET.']);
if (!sales_authorized()) product_search_json(401, ['ok'=>false,'message'=>'Vui lòng đăng nhập.']);
if (!in_array(sales_role(), ['store_admin','manager'], true)) product_search_json(403, ['ok'=>false,'message'=>'Không có quyền tìm sản phẩm.']);
if (!empty($_SESSION['must_change_password']) || empty($_SESSION['pin_is_set']) || sales_session_locked()) product_search_json(423, ['ok'=>false,'message'=>'Mở khóa phiên trước khi thao tác.']);
$storeId = sales_store_id();
if (!$storeId) product_search_json(403, ['ok'=>false,'message'=>'Tài khoản chưa được gán cửa hàng.']);
$q = trim((string)($_GET['q'] ?? ''));
if (mb_strlen($q) > 100) product_search_json(400, ['ok'=>false,'message'=>'Từ khóa quá dài.']);
if ($q === '') product_search_json(200, ['ok'=>true,'products'=>[]]);
$like = '%'.str_replace(['%', '_'], '', $q).'%';
try {
    $stmt = sales_db()->prepare(
        "SELECT product_id, product_name, barcode
         FROM products
         WHERE store_id=? AND status=1
           AND item_type IN ('goods','prepared')
           AND (product_name LIKE ?
             OR IFNULL(barcode,'') LIKE ?
             OR CAST(product_id AS CHAR) LIKE ?)
         ORDER BY product_name
         LIMIT 20"
    );
    $stmt->execute([$storeId, $like, $like, $like]);
    $rows = [];
    foreach ($stmt as $row) {
        $rows[] = [
            'id' => (int)$row['product_id'],
            'name' => (string)$row['product_name'],
            'barcode' => (string)($row['barcode'] ?? ''),
        ];
    }
    product_search_json(200, ['ok'=>true,'products'=>$rows]);
} catch (Throwable $e) {
    error_log('Product search: '.$e->getMessage());
    product_search_json(500, ['ok'=>false,'message'=>'Không thể tìm sản phẩm.']);
}
