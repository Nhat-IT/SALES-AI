<?php
require_once __DIR__ . '/includes/permissions.php';
require_once __DIR__ . '/includes/product_images.php';
require_roles(['store_admin', 'manager']);

$storeId = sales_store_id();
$pdo = sales_db();
$productQuery = $pdo->prepare("SELECT p.product_id AS id, p.product_name AS name, COALESCE(c.category_name,'Chưa phân loại') AS category, COALESCE(p.unit,'') AS unit, p.stock_quantity AS stock, p.min_stock, p.cost_price AS cost, p.selling_price AS selling_price, p.barcode, p.image_path FROM products p LEFT JOIN categories c ON c.category_id=p.category_id AND c.store_id=p.store_id WHERE p.store_id=? AND p.status=1 ORDER BY p.product_name");
$productQuery->execute([$storeId]);
$products = array_map(function(array $r) use ($storeId): array { return ['id'=>(int)$r['id'],'name'=>(string)$r['name'],'category'=>(string)$r['category'],'unit'=>(string)$r['unit'],'stock'=>(int)$r['stock'],'min_stock'=>(int)$r['min_stock'],'cost'=>(float)$r['cost'],'selling_price'=>(float)$r['selling_price'],'barcode'=>(string)($r['barcode']??''),'image'=>v611_product_image_src($r['image_path']??'',(int)$storeId)]; }, $productQuery->fetchAll(PDO::FETCH_ASSOC));
$transactionQuery = $pdo->prepare("SELECT t.transaction_id AS id,t.product_id,t.transaction_type AS type,t.quantity,t.transaction_date AS date,COALESCE(u.full_name,'Tài khoản') AS user,t.note FROM inventory_transactions t LEFT JOIN users u ON u.user_id=t.user_id AND u.store_id=t.store_id WHERE t.store_id=? ORDER BY t.transaction_date DESC,t.transaction_id DESC LIMIT 300");
$transactionQuery->execute([$storeId]);
$transactions = array_map(static function(array $r): array { return ['id'=>(int)$r['id'],'product_id'=>(int)$r['product_id'],'type'=>(string)$r['type'],'quantity'=>(int)$r['quantity'],'date'=>(string)$r['date'],'user'=>(string)$r['user'],'note'=>(string)($r['note']??'')]; }, $transactionQuery->fetchAll(PDO::FETCH_ASSOC));
?>

<!DOCTYPE html>
<html lang="<?=sales_locale()?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?=ui('Quản lý kho','Inventory')?> | SALES AI</title>
<link rel="stylesheet" href="assets/css/style.css">
<link rel="stylesheet" href="assets/css/barcode_search_scanner.css">

<style>
/* =========================================
   TRANG QUẢN LÝ KHO
========================================= */

.inventory-stats {
    display:grid;
    grid-template-columns:repeat(4,minmax(0,1fr));
    gap:18px;
    margin-bottom:22px;
}

.inventory-stat {
    display:flex;
    align-items:center;
    gap:14px;
    background:#fff;
    padding:20px;
    border:1px solid #e2e8f0;
    border-radius:14px;
}

.inventory-stat-icon {
    width:48px;
    height:48px;
    flex-shrink:0;
    display:flex;
    align-items:center;
    justify-content:center;
    background:#eff6ff;
    border-radius:12px;
    font-size:24px;
}

.inventory-stat small {
    display:block;
    color:#64748b;
    font-size:12px;
    margin-bottom:7px;
}

.inventory-stat strong {
    font-size:23px;
    color:#172b4d;
}

.inventory-panel {
    background:white;
    border:1px solid #e2e8f0;
    border-radius:15px;
    padding:22px;
    margin-bottom:22px;
    min-width:0;
}

.inventory-head {
    display:flex;
    align-items:center;
    justify-content:space-between;
    gap:15px;
    margin-bottom:20px;
}

.inventory-head h3 {
    font-size:16px;
    margin:0 0 6px;
}

.inventory-head p {
    color:#64748b;
    font-size:12px;
    margin:0;
    line-height:1.6;
}

.inventory-toolbar {
    display:flex;
    gap:12px;
    flex-wrap:wrap;
    margin-bottom:18px;
}

.inventory-toolbar input,
.inventory-toolbar select,
.inventory-field select,
.inventory-field input,
.inventory-field textarea {
    background:#fff;
    border:1px solid #dbe3ef;
    border-radius:9px;
    padding:11px 13px;
    font:inherit;
    color:#334155;
    font-size:13px;
    min-width:0;
}

.inventory-toolbar input {
    flex:1;
    min-width:190px;
}

.inventory-btn {
    border:1px solid #dbe3ef;
    border-radius:8px;
    padding:10px 13px;
    background:white;
    color:#334155;
    font-size:12px;
    font-weight:600;
    cursor:pointer;
}

.inventory-btn.primary {
    background:#2563eb;
    border-color:#2563eb;
    color:white;
}

.inventory-btn:hover {
    opacity:.86;
}

.inventory-btn:disabled {
    cursor:not-allowed;
    opacity:.5;
}

.inventory-table-wrap {
    width:100%;
    overflow-x:auto;
}

.inventory-table {
    width:100%;
    min-width:860px;
    border-collapse:collapse;
}

.inventory-table th {
    background:#f8fafc;
    text-align:left;
    color:#64748b;
    font-size:12px;
    padding:15px 12px;
    font-weight:600;
}

.inventory-table td {
    border-bottom:1px solid #edf2f7;
    padding:15px 12px;
    font-size:12px;
    color:#334155;
}

.inventory-table tbody tr:hover {
    background:#f8fbff;
}

.inventory-product-name {
    font-weight:600;
    color:#172b4d;
}

.inventory-badge {
    display:inline-block;
    padding:6px 10px;
    font-size:11px;
    font-weight:600;
    border-radius:7px;
    white-space:nowrap;
}

.inventory-badge.good {
    color:#15803d;
    background:#dcfce7;
}

.inventory-badge.low {
    color:#b45309;
    background:#fef3c7;
}

.inventory-badge.out {
    color:#dc2626;
    background:#fee2e2;
}

.inventory-badge.import {
    color:#15803d;
    background:#dcfce7;
}

.inventory-badge.export {
    color:#dc2626;
    background:#fee2e2;
}

.inventory-badge.adjustment {
    color:#1d4ed8;
    background:#dbeafe;
}

.inventory-actions {
    display:flex;
    gap:7px;
}

.inventory-empty {
    padding:25px;
    text-align:center;
    color:#64748b;
    font-size:13px;
}

/* ===== CẢNH BÁO VÀ ĐỀ XUẤT ===== */

.inventory-bottom-grid {
    display:grid;
    grid-template-columns:minmax(0,1.2fr) minmax(0,1fr);
    gap:20px;
}

.inventory-alert-list {
    display:flex;
    flex-direction:column;
    gap:11px;
}

.inventory-alert-item {
    display:flex;
    align-items:center;
    justify-content:space-between;
    gap:12px;
    background:#f8fafc;
    border:1px solid #e2e8f0;
    border-radius:10px;
    padding:14px;
}

.inventory-alert-item strong {
    display:block;
    font-size:12px;
    margin-bottom:6px;
}

.inventory-alert-item small {
    color:#64748b;
    font-size:11px;
}

.inventory-ai-box {
    background:#eff6ff;
    border:1px solid #bfdbfe;
    border-radius:11px;
    padding:17px;
    margin-bottom:15px;
}

.inventory-ai-box h4 {
    margin:0 0 9px;
    color:#1d4ed8;
    font-size:14px;
}

.inventory-ai-box p {
    color:#475569;
    font-size:12px;
    line-height:1.7;
    margin:0;
}

.inventory-suggestion {
    display:flex;
    justify-content:space-between;
    align-items:center;
    gap:12px;
    padding:12px 0;
    border-bottom:1px solid #e2e8f0;
    font-size:12px;
}

.inventory-suggestion strong {
    color:#2563eb;
}

.inventory-note {
    background:#fffbeb;
    border:1px solid #fde68a;
    border-radius:9px;
    color:#92400e;
    padding:13px;
    font-size:12px;
    line-height:1.7;
    margin-top:15px;
}

/* ===== POPUP ===== */

.inventory-overlay {
    display:none;
    position:fixed;
    inset:0;
    z-index:3500;
    background:rgba(15,23,42,.6);
    justify-content:center;
    align-items:center;
    padding:20px;
}

.inventory-overlay.show {
    display:flex;
}

.inventory-modal {
    background:white;
    border-radius:16px;
    padding:25px;
    width:100%;
    max-width:560px;
    max-height:90vh;
    overflow-y:auto;
}

.inventory-modal-head {
    display:flex;
    justify-content:space-between;
    align-items:center;
    gap:12px;
    margin-bottom:22px;
}

.inventory-modal-head h3 {
    margin:0;
    font-size:19px;
}

.inventory-close {
    width:35px;
    height:35px;
    border:0;
    border-radius:8px;
    background:#f1f5f9;
    cursor:pointer;
    font-size:22px;
}

.inventory-form {
    display:flex;
    flex-direction:column;
    gap:17px;
}

.inventory-field {
    display:flex;
    flex-direction:column;
    gap:8px;
}

.inventory-field label {
    font-size:12px;
    font-weight:600;
}

.inventory-field input,
.inventory-field select,
.inventory-field textarea {
    width:100%;
}

.inventory-modal-actions {
    display:flex;
    justify-content:flex-end;
    gap:10px;
    margin-top:22px;
}

@media(max-width:1100px) {
    .inventory-stats {
        grid-template-columns:repeat(2,minmax(0,1fr));
    }

    .inventory-bottom-grid {
        grid-template-columns:1fr;
    }
}

@media(max-width:650px) {
    .inventory-stats {
        grid-template-columns:1fr;
    }

    .inventory-panel,
    .inventory-modal {
        padding:16px;
    }

    .inventory-head {
        align-items:flex-start;
        flex-direction:column;
    }
}

/* Dark mode: legacy page-specific surfaces and text. */
body[data-sales-theme=dark] .inventory-stat{background:#1d293b;border:1px solid #526781;}
body[data-sales-theme=dark] .inventory-stat-icon{background:#1d293b;}
body[data-sales-theme=dark] .inventory-stat small{color:#dbe5f2;}
body[data-sales-theme=dark] .inventory-stat strong{color:#f1f5f9;}
body[data-sales-theme=dark] .inventory-panel{border:1px solid #526781;}
body[data-sales-theme=dark] .inventory-head p{color:#dbe5f2;}
body[data-sales-theme=dark] .inventory-toolbar input,body[data-sales-theme=dark] .inventory-toolbar select,body[data-sales-theme=dark] .inventory-field select,body[data-sales-theme=dark] .inventory-field input,body[data-sales-theme=dark] .inventory-field textarea{background:#1d293b;border:1px solid #526781;color:#f1f5f9;}
body[data-sales-theme=dark] .inventory-btn{border:1px solid #526781;color:#f1f5f9;}
body[data-sales-theme=dark] .inventory-table th{background:#1d293b;color:#dbe5f2;}
body[data-sales-theme=dark] .inventory-table td{border-bottom:1px solid #526781;color:#f1f5f9;}
body[data-sales-theme=dark] .inventory-table tbody tr:hover{background:#1d293b;}
body[data-sales-theme=dark] .inventory-product-name{color:#f1f5f9;}
body[data-sales-theme=dark] .inventory-badge.good{color:#9ac8ff;background:#153a32;}
body[data-sales-theme=dark] .inventory-badge.low{color:#ffd29a;background:#453520;}
body[data-sales-theme=dark] .inventory-badge.out{color:#ffadb8;background:#432637;}
body[data-sales-theme=dark] .inventory-badge.import{color:#9ac8ff;background:#153a32;}
body[data-sales-theme=dark] .inventory-badge.export{color:#ffadb8;background:#432637;}
body[data-sales-theme=dark] .inventory-badge.adjustment{color:#9ac8ff;background:#203552;}
body[data-sales-theme=dark] .inventory-empty{color:#dbe5f2;}
body[data-sales-theme=dark] .inventory-alert-item{background:#1d293b;border:1px solid #526781;}
body[data-sales-theme=dark] .inventory-alert-item small{color:#dbe5f2;}
body[data-sales-theme=dark] .inventory-ai-box{background:#1d293b;border:1px solid #526781;}
body[data-sales-theme=dark] .inventory-ai-box h4{color:#9ac8ff;}
body[data-sales-theme=dark] .inventory-ai-box p{color:#f1f5f9;}
body[data-sales-theme=dark] .inventory-suggestion{border-bottom:1px solid #526781;}
body[data-sales-theme=dark] .inventory-suggestion strong{color:#9ac8ff;}
body[data-sales-theme=dark] .inventory-note{background:#203552;border:1px solid #526781;color:#ffd29a;}
body[data-sales-theme=dark] .inventory-close{background:#1d293b;}
</style>
<link rel="stylesheet" href="assets/css/session_extras.css?v=20261122v4"></head>

<body>
<div class="app-container">

    <?php include 'includes/sidebar.php'; ?>

    <main class="main-content">

        <?php include 'includes/header.php'; ?>

        <div class="page-content">

            <div class="content-heading">
                <div>
                    <h2>Quản lý kho</h2>
                    <p>
                        Theo dõi tồn kho, kiểm soát biến động
                        và đề xuất bổ sung hàng hóa.
                    </p>
                </div>
            </div>

            <!-- THỐNG KÊ -->
            <div class="inventory-stats">

                <div class="inventory-stat">
                    <div class="inventory-stat-icon">📦</div>
                    <div>
                        <small>Tổng sản phẩm</small>
                        <strong id="inventoryTotal">0</strong>
                    </div>
                </div>

                <div class="inventory-stat">
                    <div class="inventory-stat-icon">⚠️</div>
                    <div>
                        <small>Sắp hết hàng</small>
                        <strong id="inventoryLow">0</strong>
                    </div>
                </div>

                <div class="inventory-stat">
                    <div class="inventory-stat-icon">🚫</div>
                    <div>
                        <small>Hết hàng</small>
                        <strong id="inventoryOut">0</strong>
                    </div>
                </div>

                <div class="inventory-stat">
                    <div class="inventory-stat-icon">💰</div>
                    <div>
                        <small>Giá trị tồn kho</small>
                        <strong id="inventoryValue">0 đ</strong>
                    </div>
                </div>

            </div>

            <!-- BẢNG TỒN KHO -->
            <section class="inventory-panel">

                <div class="inventory-head">
                    <div>
                        <h3>Danh sách tồn kho</h3>
                        <p>
                            Kiểm tra số lượng và tình trạng
                            hàng hóa tại cửa hàng.
                        </p>
                    </div>

                    <button
                        type="button"
                        class="inventory-btn primary"
                        id="openMovementBtn"
                    >
                        + Ghi nhận biến động
                    </button>
                </div>

                <div class="inventory-toolbar">
                    <input
                        id="inventorySearch"
                        type="search"
                        placeholder="Tìm mã hoặc tên sản phẩm..."
                    >
                    <button type="button" class="inventory-btn" id="inventorySearchCamera">📷 Quét mã</button>

                    <select id="inventoryStatusFilter">
                        <option value="all">Tất cả trạng thái</option>
                        <option value="good">Đủ hàng</option>
                        <option value="low">Sắp hết hàng</option>
                        <option value="out">Hết hàng</option>
                    </select>
                </div>

                <div class="inventory-table-wrap">
                    <table class="inventory-table">
                        <thead>
                            <tr>
                                <th>Mã SP</th>
                                <th>Sản phẩm</th>
                                <th>Danh mục</th>
                                <th>Đơn vị</th>
                                <th>Tồn kho</th>
                                <th>Tồn tối thiểu</th>
                                <th>Giá trị tồn</th>
                                <th>Trạng thái</th>
                                <th>Thao tác</th>
                            </tr>
                        </thead>

                        <tbody id="inventoryTableBody"></tbody>
                    </table>
                </div>


            </section>

            <!-- CẢNH BÁO VÀ ĐỀ XUẤT -->
            <div class="inventory-bottom-grid">

                <section class="inventory-panel">
                    <div class="inventory-head">
                        <div>
                            <h3>Cảnh báo tồn kho</h3>
                            <p>
                                Sản phẩm đã hết hoặc có lượng tồn thấp.
                            </p>
                        </div>
                    </div>

                    <div
                        class="inventory-alert-list"
                        id="inventoryAlertList"
                    ></div>
                </section>

                <section class="inventory-panel">

                    <div class="inventory-head">
                        <div>
                            <h3>Đề xuất nhập hàng</h3>
                            <p>
                                Hỗ trợ người quản lý lên kế hoạch
                                bổ sung sản phẩm.
                            </p>
                        </div>
                    </div>

                    <div class="inventory-ai-box">
                        <h4>Đề xuất từ dự báo nhu cầu</h4>
                        <p>Phân tích doanh số, tồn kho và các phiếu nhập đang chờ để hỗ trợ lập kế hoạch.</p>
                        <a class="inventory-btn" href="purchase_recommendations.php">Xem đề xuất nhập hàng</a>
                    </div>

                </section>
            </div>

            <!-- LỊCH SỬ BIẾN ĐỘNG -->
            <section class="inventory-panel">

                <div class="inventory-head">
                    <div>
                        <h3>Lịch sử biến động kho</h3>
                        <p>
                            Theo dõi các giao dịch nhập, xuất
                            và điều chỉnh số lượng sản phẩm.
                        </p>
                    </div>
                </div>

                <div class="inventory-toolbar">
                    <input
                        id="movementSearch"
                        type="search"
                        placeholder="Tìm sản phẩm hoặc ghi chú..."
                    >

                    <select id="movementFilter">
                        <option value="all">Tất cả giao dịch</option>
                        <option value="import">Nhập kho</option>
                        <option value="export">Xuất kho</option>
                        <option value="adjustment">Điều chỉnh</option>
                    </select>
                </div>

                <div class="inventory-table-wrap">
                    <table class="inventory-table">
                        <thead>
                            <tr>
                                <th>Mã GD</th>
                                <th>Thời gian</th>
                                <th>Sản phẩm</th>
                                <th>Loại giao dịch</th>
                                <th>Biến động</th>
                                <th>Người thực hiện</th>
                                <th>Ghi chú</th>
                            </tr>
                        </thead>

                        <tbody id="movementTableBody"></tbody>
                    </table>
                </div>

            </section>

        </div>

        <?php include 'includes/footer.php'; ?>

    </main>
</div>

<!-- POPUP GHI NHẬN BIẾN ĐỘNG -->
<div class="inventory-overlay" id="inventoryModal">

    <div
        class="inventory-modal"
        role="dialog"
        aria-modal="true"
        aria-labelledby="inventoryModalTitle"
    >

        <div class="inventory-modal-head">
            <h3 id="inventoryModalTitle">
                Ghi nhận biến động kho
            </h3>

            <button
                type="button"
                class="inventory-close"
                id="closeInventoryModal"
                aria-label="Đóng"
            >×</button>
        </div>

        <form id="inventoryForm" class="inventory-form">

            <div class="inventory-field">
                <label for="movementProduct">
                    Sản phẩm *
                </label>
                <select id="movementProduct" required></select>
            </div>

            <div class="inventory-field">
                <label for="movementType">
                    Loại giao dịch *
                </label>

                <select id="movementType">
                    <option value="import">Nhập bổ sung</option>
                    <option value="export">Xuất kho</option>
                    <option value="adjustment">Điều chỉnh tồn kho</option>
                </select>
            </div>

            <div class="inventory-field">
                <label for="movementQuantity" id="quantityLabel">
                    Số lượng *
                </label>

                <input
                    id="movementQuantity"
                    type="number"
                    min="1"
                    step="1"
                    value="1"
                    required
                >
            </div>

            <div class="inventory-field">
                <label for="movementNote">
                    Ghi chú
                </label>

                <textarea
                    id="movementNote"
                    maxlength="500"
                    rows="3"
                    placeholder="Nhập lý do biến động kho..."
                ></textarea>
            </div>

            <div class="inventory-note" id="movementHelp">
                Nhập số lượng muốn bổ sung vào kho.
            </div>

            <div class="inventory-modal-actions">
                <button
                    type="button"
                    class="inventory-btn"
                    id="cancelInventoryBtn"
                >
                    Hủy
                </button>

                <button
                    type="submit"
                    class="inventory-btn primary"
                >
                    Lưu biến động kho
                </button>
            </div>
        </form>

    </div>
</div>

<script src="assets/js/main.js"></script>
<script src="assets/vendor/quagga2.min.js"></script>
<script src="assets/js/quagga2_experimental_scanner.js?v=20261221a"></script>
<script src="assets/js/barcode_scanner.js?v=20261221q"></script>

<script>
BarcodeScanner.attachBarcodeSearchScanner({inputId:'inventorySearch',openButtonId:'inventorySearchCamera'});

// =====================================================
// DỮ LIỆU TỪ PHP
// =====================================================

let inventoryProducts = <?= json_encode(
    $products,
    JSON_UNESCAPED_UNICODE |
    JSON_HEX_TAG |
    JSON_HEX_AMP |
    JSON_HEX_APOS |
    JSON_HEX_QUOT
) ?>;

let inventoryTransactions = <?= json_encode(
    $transactions,
    JSON_UNESCAPED_UNICODE |
    JSON_HEX_TAG |
    JSON_HEX_AMP |
    JSON_HEX_APOS |
    JSON_HEX_QUOT
) ?>;

let nextTransactionId = Math.max(
    0,
    ...inventoryTransactions.map(t => t.id)
) + 1;

// =====================================================
// HÀM HỖ TRỢ
// =====================================================

function invGet(id) {
    return document.getElementById(id);
}

function invMoney(value) {
    return window.SalesMoney ? SalesMoney.formatWithUnit(value) : (new Intl.NumberFormat("vi-VN").format(value) + " đ");
}

function invNode(tag, value = "", className = "") {
    const element = document.createElement(tag);

    element.textContent = String(value ?? "");

    if (className) {
        element.className = className;
    }

    return element;
}

function invProduct(id) {
    return inventoryProducts.find(product => product.id === id);
}

function invProductCode(id) {
    return "SP" + String(id).padStart(3, "0");
}

function invProductStatus(product) {
    if (product.stock === 0) return "out";
    if (product.stock <= product.min_stock) return "low";
    return "good";
}

function invStatusName(status) {
    const labels = {
        good: "Đủ hàng",
        low: "Sắp hết hàng",
        out: "Hết hàng"
    };

    return labels[status] || "Không xác định";
}

function invTransactionName(type) {
    const labels = {
        import: "Nhập kho",
        export: "Xuất kho",
        adjustment: "Điều chỉnh"
    };

    return labels[type] || type;
}

function invDateTime() {
    const date = new Date();

    const pad = value => String(value).padStart(2, "0");

    return [
        date.getFullYear(),
        pad(date.getMonth() + 1),
        pad(date.getDate())
    ].join("-") + " " + [
        pad(date.getHours()),
        pad(date.getMinutes())
    ].join(":");
}

function invDateFormat(value) {
    const [date, time] = value.split(" ");
    const parts = date.split("-");

    return parts.length === 3
        ? `${parts[2]}/${parts[1]}/${parts[0]} ${time || ""}`
        : value;
}

// =====================================================
// THỐNG KÊ
// =====================================================

function renderInventoryStats() {

    const low = inventoryProducts.filter(product =>
        invProductStatus(product) === "low"
    ).length;

    const out = inventoryProducts.filter(product =>
        invProductStatus(product) === "out"
    ).length;

    const totalValue = inventoryProducts.reduce(
        (sum, product) =>
            sum + product.stock * product.cost,
        0
    );

    invGet("inventoryTotal").textContent =
        inventoryProducts.length;

    invGet("inventoryLow").textContent = low;
    invGet("inventoryOut").textContent = out;

    invGet("inventoryValue").textContent =
        invMoney(totalValue);
}

// =====================================================
// DANH SÁCH TỒN KHO
// =====================================================

function renderInventoryTable() {

    const tbody = invGet("inventoryTableBody");
    tbody.replaceChildren();

    const search = invGet("inventorySearch").value
        .trim().toLocaleLowerCase("vi");

    const filter = invGet("inventoryStatusFilter").value;

    const filtered = inventoryProducts.filter(product => {

        const text = (
            invProductCode(product.id) + " " + product.name + " " + (product.barcode || "")
        ).toLocaleLowerCase("vi");

        return text.includes(search) &&
            (filter === "all" ||
             invProductStatus(product) === filter);
    });

    if (!filtered.length) {
        const row = invNode("tr");

        const cell = invNode(
            "td",
            "Không tìm thấy sản phẩm phù hợp.",
            "inventory-empty"
        );

        cell.colSpan = 9;
        row.appendChild(cell);
        tbody.appendChild(row);
        return;
    }

    filtered.forEach(product => {

        const row = invNode("tr");

        row.appendChild(
            invNode("td", invProductCode(product.id))
        );

        const nameCell = invNode("td", "", "inventory-product-name");
        const nameWrap = invNode("div", "", "v611-product-name");
        const thumb = document.createElement("img");
        thumb.className = "v611-product-thumb";
        thumb.src = product.image || "assets/img/product-placeholder.svg";
        thumb.alt = "";
        thumb.width = 46; thumb.height = 46; thumb.loading = "lazy";
        thumb.onerror = function () { this.onerror = null; this.src = "assets/img/product-placeholder.svg"; };
        nameWrap.appendChild(thumb);
        nameWrap.appendChild(document.createTextNode(product.name));
        nameCell.appendChild(nameWrap);
        row.appendChild(nameCell);

        row.appendChild(
            invNode("td", product.category)
        );

        row.appendChild(
            invNode("td", product.unit)
        );

        row.appendChild(
            invNode("td", product.stock)
        );

        row.appendChild(
            invNode("td", product.min_stock)
        );

        row.appendChild(
            invNode(
                "td",
                invMoney(product.stock * product.cost)
            )
        );

        const status = invProductStatus(product);
        const statusCell = invNode("td");

        statusCell.appendChild(
            invNode(
                "span",
                invStatusName(status),
                "inventory-badge " + status
            )
        );

        row.appendChild(statusCell);

        const actionCell = invNode("td");

        const button = invNode(
            "button",
            "Điều chỉnh",
            "inventory-btn"
        );

        button.type = "button";

        button.addEventListener("click", function () {
            openInventoryModal(product.id);
        });

        actionCell.appendChild(button);
        row.appendChild(actionCell);

        tbody.appendChild(row);
    });
}

// =====================================================
// CẢNH BÁO TỒN KHO
// =====================================================

function renderInventoryAlerts() {

    const container = invGet("inventoryAlertList");
    container.replaceChildren();

    const alertProducts = inventoryProducts.filter(
        product => invProductStatus(product) !== "good"
    );

    if (!alertProducts.length) {
        container.appendChild(
            invNode(
                "p",
                "Tất cả sản phẩm đều trên mức tồn tối thiểu."
            )
        );
        return;
    }

    alertProducts.sort((a, b) => a.stock - b.stock);

    alertProducts.forEach(product => {

        const item = invNode(
            "div",
            "",
            "inventory-alert-item"
        );

        const info = invNode("div");

        const alertWrap = invNode("div", "", "v611-product-name");
        const alertImg = document.createElement("img");
        alertImg.className = "v611-product-thumb";
        alertImg.src = product.image || "assets/img/product-placeholder.svg";
        alertImg.alt = "";
        alertImg.width = 46; alertImg.height = 46; alertImg.loading = "lazy";
        alertImg.onerror = function () { this.onerror = null; this.src = "assets/img/product-placeholder.svg"; };
        alertWrap.appendChild(alertImg);
        alertWrap.appendChild(invNode("strong", product.name));
        info.appendChild(alertWrap);

        info.appendChild(
            invNode(
                "small",
                "Tồn: " + product.stock +
                " | Tối thiểu: " + product.min_stock
            )
        );

        const status = invProductStatus(product);

        item.appendChild(info);

        item.appendChild(
            invNode(
                "span",
                invStatusName(status),
                "inventory-badge " + status
            )
        );

        container.appendChild(item);
    });
}

// =====================================================
// LỊCH SỬ BIẾN ĐỘNG
// =====================================================

function renderInventoryTransactions() {

    const tbody = invGet("movementTableBody");
    tbody.replaceChildren();

    const search = invGet("movementSearch").value
        .trim().toLocaleLowerCase("vi");

    const filter = invGet("movementFilter").value;

    const filtered = inventoryTransactions.filter(t => {

        const product = invProduct(t.product_id);

        const searchable = (
            (product?.name || "") + " " + t.note
        ).toLocaleLowerCase("vi");

        return searchable.includes(search) &&
            (filter === "all" || t.type === filter);
    });

    if (!filtered.length) {

        const row = invNode("tr");

        const cell = invNode(
            "td",
            "Không có giao dịch phù hợp.",
            "inventory-empty"
        );

        cell.colSpan = 7;
        row.appendChild(cell);
        tbody.appendChild(row);
        return;
    }

    [...filtered].reverse().forEach(t => {

        const row = invNode("tr");

        row.appendChild(
            invNode(
                "td",
                "GD" + String(t.id).padStart(4, "0")
            )
        );

        row.appendChild(
            invNode("td", invDateFormat(t.date))
        );

        const product = invProduct(t.product_id);

        row.appendChild(
            invNode(
                "td",
                product ? product.name : "Không xác định"
            )
        );

        const typeCell = invNode("td");

        typeCell.appendChild(
            invNode(
                "span",
                invTransactionName(t.type),
                "inventory-badge " + t.type
            )
        );

        row.appendChild(typeCell);

        const signedQuantity =
            t.type === 'export'
            ? (t.quantity > 0 ? '-' + t.quantity : String(t.quantity))
            : (t.quantity > 0 ? '+' + t.quantity : String(t.quantity));

        row.appendChild(
            invNode("td", signedQuantity)
        );

        row.appendChild(
            invNode("td", t.user)
        );

        row.appendChild(
            invNode("td", t.note || "Không có")
        );

        tbody.appendChild(row);
    });
}

// =====================================================
// POPUP GHI NHẬN BIẾN ĐỘNG KHO
// =====================================================

const inventoryModal = invGet("inventoryModal");
const inventoryForm = invGet("inventoryForm");

function initInventoryProductSelect() {

    const select = invGet("movementProduct");
    select.replaceChildren();

    inventoryProducts.forEach(product => {

        const option = document.createElement("option");

        option.value = String(product.id);
        option.textContent =
            product.name + " (tồn " +
            product.stock + " " + product.unit + ")";

        select.appendChild(option);
    });
}

function updateMovementHelp() {

    const type = invGet("movementType").value;
    const input = invGet("movementQuantity");

    const help = invGet("movementHelp");

    if (type === "adjustment") {

        invGet("quantityLabel").textContent =
            "Số lượng điều chỉnh (+/-) *";

        input.min = "";
        input.max = "";
        input.step = "1";

        if (Number(input.value) === 0) {
            input.value = "1";
        }

        help.textContent =
            "Nhập số dương để tăng kho, " +
            "số âm để giảm kho. Ví dụ: -3.";

    } else {

        invGet("quantityLabel").textContent =
            "Số lượng *";

        input.min = "1";
        input.step = "1";

        if (Number(input.value) <= 0) {
            input.value = "1";
        }

        help.textContent = type === "import"
            ? "Nhập số lượng thực tế cần bổ sung. Khi xác nhận, tồn kho và lịch sử giao dịch sẽ được lưu vào cơ sở dữ liệu."
            : "Xuất kho làm giảm số lượng tồn. Giao dịch được lưu vào cơ sở dữ liệu và không thể xuất vượt tồn kho hiện tại.";
    }
}

function openInventoryModal(
    productId = null,
    type = "import",
    quantity = 1
) {

    inventoryForm.reset();

    initInventoryProductSelect();

    if (productId !== null) {
        invGet("movementProduct").value =
            String(productId);
    }

    invGet("movementType").value = type;
    invGet("movementQuantity").value = quantity;

    updateMovementHelp();

    inventoryModal.classList.add("show");
}

function closeInventoryModal() {
    inventoryModal.classList.remove("show");
}

invGet("openMovementBtn").addEventListener(
    "click",
    function () {
        openInventoryModal();
    }
);

invGet("closeInventoryModal").addEventListener(
    "click",
    closeInventoryModal
);

invGet("cancelInventoryBtn").addEventListener(
    "click",
    closeInventoryModal
);

invGet("movementType").addEventListener(
    "change",
    updateMovementHelp
);


// =====================================================
// LƯU BIẾN ĐỘNG KHO VÀO MYSQL
// =====================================================

inventoryForm.addEventListener("submit", async function (event) {

    event.preventDefault();

    const productId =
        Number(invGet("movementProduct").value);

    const product = invProduct(productId);

    const type = invGet("movementType").value;

    const rawQuantity =
        Number(invGet("movementQuantity").value);

    const note =
        invGet("movementNote").value.trim();

    if (!product) {
        SalesUI.notify("Vui lòng chọn sản phẩm hợp lệ.");
        return;
    }

    if (!["import", "export", "adjustment"].includes(type)) {
        SalesUI.notify("Loại giao dịch không hợp lệ.");
        return;
    }

    if (
        !Number.isSafeInteger(rawQuantity) ||
        rawQuantity === 0
    ) {
        SalesUI.notify("Số lượng phải là số nguyên khác 0.");
        return;
    }

    if (
        type !== "adjustment" &&
        rawQuantity < 0
    ) {
        SalesUI.notify("Số lượng nhập hoặc xuất phải lớn hơn 0.");
        return;
    }

    let delta = rawQuantity;

    if (type === "export") {
        delta = -rawQuantity;
    }

    const newStock = product.stock + delta;

    if (
        !Number.isSafeInteger(newStock) ||
        newStock < 0
    ) {
        SalesUI.notify(
            "Không thể thực hiện vì tồn kho " +
            "sẽ nhỏ hơn 0 hoặc vượt giới hạn số."
        );
        return;
    }

    if (!(await SalesUI.confirm(
        "Xác nhận " + invTransactionName(type) +
        " cho sản phẩm " + product.name + "?\n\n" +
        "Tồn hiện tại: " + product.stock + "\n" +
        "Biến động: " + (delta > 0 ? "+" : "") + delta + "\n" +
        "Tồn sau điều chỉnh: " + newStock + "\n\n" +
        "Thao tác sẽ cập nhật tồn kho và ghi lịch sử giao dịch vào cơ sở dữ liệu của cửa hàng.", {title:"Xác nhận biến động kho",confirmText:"Lưu giao dịch"}
    ))) {
        return;
    }

    const submitButton = inventoryForm.querySelector('button[type="submit"]');
    submitButton.disabled = true;
    try {
        const response = await fetch('api/inventory_movement.php', {
            method: 'POST', credentials: 'same-origin',
            headers: {'Content-Type':'application/json'},
            body: JSON.stringify({product_id:productId,type,quantity:rawQuantity,note,csrf:document.querySelector('meta[name="sales-csrf"]')?.content || ''})
        });
        const result = await response.json();
        if (!response.ok || !result.ok) throw new Error(result.message || 'Không thể lưu giao dịch.');
        SalesUI.notify('Đã lưu vào MySQL. Tồn kho mới: ' + result.stock + '.');
        closeInventoryModal();
        window.location.reload();
    } catch (error) {
        SalesUI.notify(error.message || 'Không thể lưu biến động kho.');
    } finally {
        submitButton.disabled = false;
    }
});

// =====================================================
// SỰ KIỆN TÌM KIẾM VÀ LỌC
// =====================================================

invGet("inventorySearch").addEventListener(
    "input",
    renderInventoryTable
);

invGet("inventoryStatusFilter").addEventListener(
    "change",
    renderInventoryTable
);

invGet("movementSearch").addEventListener(
    "input",
    renderInventoryTransactions
);

invGet("movementFilter").addEventListener(
    "change",
    renderInventoryTransactions
);

// =====================================================
// KHỞI TẠO
// =====================================================

function renderInventoryAll() {
    renderInventoryStats();
    renderInventoryTable();
    renderInventoryAlerts();
    renderInventoryTransactions();
}

renderInventoryAll();
</script>

</body>
</html>
