<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/includes/permissions.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');
function customer_search_json(int $status, array $data): never {
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') customer_search_json(405, ['ok'=>false,'message'=>'Chỉ hỗ trợ GET.']);
if (!sales_authorized()) customer_search_json(401, ['ok'=>false,'message'=>'Vui lòng đăng nhập.']);
if (!in_array(sales_role(), ['store_admin','manager','employee'], true)) customer_search_json(403, ['ok'=>false,'message'=>'Không có quyền tìm khách hàng.']);
if (!empty($_SESSION['must_change_password']) || empty($_SESSION['pin_is_set']) || sales_session_locked()) customer_search_json(423, ['ok'=>false,'message'=>'Mở khóa phiên trước khi thao tác.']);
$storeId = sales_store_id();
if (!$storeId) customer_search_json(403, ['ok'=>false,'message'=>'Tài khoản chưa được gán cửa hàng.']);
$q = trim((string)($_GET['q'] ?? ''));
if (mb_strlen($q) > 100) customer_search_json(400, ['ok'=>false,'message'=>'Từ khóa quá dài.']);
if ($q === '') customer_search_json(200, ['ok'=>true,'customers'=>[]]);
$like = '%'.str_replace(['%', '_'], '', $q).'%';
try {
    $stmt = sales_db()->prepare('SELECT customer_id AS id, customer_name AS name, phone FROM customers WHERE store_id=? AND (customer_name LIKE ? OR IFNULL(phone,\'\') LIKE ?) ORDER BY customer_name LIMIT 20');
    $stmt->execute([$storeId, $like, $like]);
    $rows = [];
    foreach ($stmt as $row) {
        $rows[] = ['id'=>(int)$row['id'], 'name'=>(string)$row['name'], 'phone'=>(string)($row['phone'] ?? '')];
    }
    customer_search_json(200, ['ok'=>true,'customers'=>$rows]);
} catch (Throwable $e) {
    error_log('Customer search: '.$e->getMessage());
    customer_search_json(500, ['ok'=>false,'message'=>'Không thể tìm khách hàng.']);
}
