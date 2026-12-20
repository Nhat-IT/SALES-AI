<?php
require_once __DIR__ . '/includes/permissions.php';
require_once __DIR__ . '/includes/barcode.php';
require_once __DIR__ . '/includes/product_images.php';
require_roles(['store_admin', 'manager']);
$pdo = sales_db();
$storeId = sales_store_id();
if (!$storeId) { http_response_code(403); exit('Không xác định được cửa hàng.'); }
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!sales_check_csrf((string)($_POST['csrf'] ?? ''))) { http_response_code(419); exit('Phiên làm việc hết hạn.'); }
    $id = filter_var($_POST['product_id'] ?? null, FILTER_VALIDATE_INT);
    $message = 'Không thể tạo mã vạch cho sản phẩm.';
    if (($_POST['action'] ?? '') === 'generate' && $id && $id > 0) {
        try {
            $pdo->beginTransaction();
            $q = $pdo->prepare('SELECT barcode FROM products WHERE store_id=? AND product_id=? FOR UPDATE');
            $q->execute([$storeId, $id]);
            $product = $q->fetch(PDO::FETCH_ASSOC);
            if (!$product) throw new RuntimeException('Không tìm thấy sản phẩm trong cửa hàng.');
            if ($product['barcode'] !== null && trim((string)$product['barcode']) !== '') throw new RuntimeException('Sản phẩm đã có mã vạch; không thể ghi đè.');
            sales_assign_product_barcode($pdo, (int)$storeId, (int)$id);
            $pdo->commit();
            $message = 'Đã tạo mã vạch cho sản phẩm.';
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $message = $e instanceof RuntimeException && !($e instanceof PDOException) ? $e->getMessage() : 'Không thể tạo mã vạch. Vui lòng thử lại.';
        }
    }
    $_SESSION['barcode_flash'] = $message;
    header('Location: barcodes.php', true, 303); exit;
}
$flash = (string)($_SESSION['barcode_flash'] ?? ''); unset($_SESSION['barcode_flash']);
$csrf = sales_csrf_token();
$barcodePageSizes = [10, 20, 50, 100];
$barcodePageSizeDefault = 20;
$q = $pdo->prepare('SELECT p.product_id,p.product_name,p.barcode,p.status,p.selling_price,p.image_path,c.category_name FROM products p LEFT JOIN categories c ON c.category_id=p.category_id AND c.store_id=p.store_id WHERE p.store_id=? ORDER BY p.product_id DESC LIMIT 5000');
$q->execute([$storeId]); $products = $q->fetchAll(PDO::FETCH_ASSOC);
$categories = []; foreach ($products as $p) { if ($p['category_name'] !== null) $categories[$p['category_name']] = $p['category_name']; } sort($categories);
?>
<!DOCTYPE html>
<html lang="<?=sales_locale()?>"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><title><?=ui('Quản lý mã vạch','Barcode management')?> | SALES AI</title>
<link rel="stylesheet" href="assets/css/style.css"><link rel="stylesheet" href="assets/css/session_extras.css?v=20261122v4"><link rel="stylesheet" href="assets/css/barcode_management.css?v=20261217b"></head>
<body><div class="app-container"><?php include __DIR__ . '/includes/sidebar.php'; ?><main class="main-content"><?php include __DIR__ . '/includes/header.php'; ?>
<div class="page-content">
<?php if ($flash !== ''): ?><div class="ai-note" role="status"><?=sales_escape($flash)?></div><?php endif; ?>
<div class="content-heading"><div><h2>Quản lý mã vạch</h2><p>Tạo, xem và in mã vạch sản phẩm của cửa hàng.</p></div></div>
<section class="panel product-table-panel"><div class="panel-header"><div><h3>Danh sách mã vạch</h3><p>Chọn sản phẩm để in nhãn trên giấy A4.</p></div><button type="button" class="primary-button" id="printSelected">In đã chọn (<span id="selectedCount">0</span>)</button></div>
<div class="table-toolbar"><div class="table-search"><span>⌕</span><input id="barcodeSearch" type="search" placeholder="Tìm mã vạch, mã hoặc tên sản phẩm" aria-label="Tìm sản phẩm"></div>
<select id="categoryFilter" aria-label="Danh mục"><option value="">Tất cả danh mục</option><?php foreach ($categories as $category): ?><option value="<?=sales_escape($category)?>"><?=sales_escape($category)?></option><?php endforeach; ?></select>
<select id="statusFilter" aria-label="Trạng thái sản phẩm"><option value="">Tất cả trạng thái</option><option value="1">Đang kinh doanh</option><option value="0">Ngừng kinh doanh</option></select>
<select id="barcodeFilter" aria-label="Trạng thái mã vạch"><option value="">Tất cả mã vạch</option><option value="present">Đã có mã</option><option value="missing">Chưa có mã</option></select>
<div class="barcode-select-actions"><button type="button" class="secondary-button" id="selectPageAll">Chọn tất cả</button><button type="button" class="secondary-button" id="clearPageAll">Bỏ chọn tất cả</button><span id="selectedHint" class="barcode-selected-hint">Đã chọn 0 sản phẩm</span></div></div>
<div id="barcodeNotice" class="ai-note" role="alert" hidden></div><div class="table-responsive"><table class="data-table"><thead><tr><th><label class="barcode-master-label"><input type="checkbox" id="selectAllPage" aria-label="Chọn tất cả trên trang này"></label></th><th>Mã SP</th><th>Sản phẩm</th><th>Danh mục</th><th>Trạng thái</th><th>Giá bán</th><th>Mã vạch</th><th>Hình mã vạch</th><th>Thao tác</th></tr></thead><tbody>
<?php foreach ($products as $p): $barcode = (string)($p['barcode'] ?? ''); if (trim($barcode) === '') $barcode = '';  ?>
<tr class="barcode-row" data-id="<?=(int)$p['product_id']?>" data-name="<?=sales_escape($p['product_name'])?>" data-category="<?=sales_escape($p['category_name'] ?? '')?>" data-status="<?=(int)$p['status']?>" data-barcode="<?=sales_escape($barcode)?>">
<td><input type="checkbox" class="barcode-select" aria-label="Chọn <?=sales_escape($p['product_name'])?>" <?=$barcode === '' ? 'disabled' : ''?>></td><td><?=(int)$p['product_id']?></td><td><span class="v611-product-name"><?=v611_product_image_html($p['image_path']??'',(int)$storeId,'v611-product-thumb',(string)$p['product_name'])?><span><?=sales_escape($p['product_name'])?></span></span></td><td><?=sales_escape($p['category_name'] ?? '—')?></td><td><?=(int)$p['status'] === 1 ? 'Đang kinh doanh' : 'Ngừng kinh doanh'?></td><td><?=sales_format_money($p['selling_price'], true)?></td><td><?=$barcode !== '' ? sales_escape($barcode) : 'Chưa có mã'?></td><td><?php if ($barcode !== ''): ?><canvas class="barcode-thumbnail" aria-label="Hình mã vạch"></canvas><span class="barcode-invalid" hidden>Mã Code128 không hợp lệ</span><?php else: ?>—<?php endif; ?></td><td>
<?php if ($barcode === ''): ?><form method="post"><input type="hidden" name="csrf" value="<?=sales_escape($csrf)?>"><input type="hidden" name="action" value="generate"><input type="hidden" name="product_id" value="<?=(int)$p['product_id']?>"><button class="secondary-button" type="submit">Tạo mã</button></form><?php else: ?><button class="secondary-button barcode-preview" type="button">Xem / PNG</button> <button class="secondary-button barcode-print" type="button">In</button><?php endif; ?></td></tr>
<?php endforeach; ?></tbody></table></div><div class="table-pagination"><label class="barcode-page-size-label">Hiển thị <select id="pageSize" aria-label="Số dòng mỗi trang"><?php foreach ($barcodePageSizes as $size): ?><option value="<?=(int)$size?>"<?=$size === $barcodePageSizeDefault ? ' selected' : ''?>><?=(int)$size?></option><?php endforeach; ?></select> dòng mỗi trang</label><span id="pageInfo"></span><div class="pagination-buttons" id="pageButtons"></div></div></section></div><?php include __DIR__ . '/includes/footer.php'; ?></main></div>
<dialog id="previewDialog"><h3 id="previewName"></h3><p id="previewDetails"></p><canvas id="previewCanvas"></canvas><p id="previewError" role="alert"></p><a class="secondary-button" id="downloadPng" download="barcode.png">Tải PNG</a> <button type="button" class="secondary-button" id="closePreview">Đóng</button></dialog><div id="printArea"></div>
<script src="assets/vendor/jsbarcode/JsBarcode.all.min.js"></script><script src="assets/js/barcode_management.js?v=20261217c"></script></body></html>
