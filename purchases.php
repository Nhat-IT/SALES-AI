<?php
require_once __DIR__ . '/includes/permissions.php';
require_once __DIR__ . '/includes/product_images.php';
require_roles(['store_admin', 'manager']);

// Dữ liệu phiếu nhập, nhà cung cấp và sản phẩm lấy trực tiếp từ MySQL theo cửa hàng.
$pdo=sales_db();$storeId=sales_store_id();$csrf=sales_csrf_token();
if(!$storeId){http_response_code(403);exit('Không xác định được cửa hàng.');}
$sq=$pdo->prepare('SELECT supplier_id AS id,supplier_name AS name FROM suppliers WHERE store_id=? AND status=1 ORDER BY supplier_name');$sq->execute([$storeId]);$suppliers=$sq->fetchAll();
$pq=$pdo->prepare('SELECT product_id AS id,product_name AS name,barcode,unit,stock_quantity AS stock,cost_price AS cost,image_path FROM products WHERE store_id=? AND status=1 ORDER BY product_name');$pq->execute([$storeId]);$products=[];foreach($pq as $r){$r['image']=v611_product_image_src($r['image_path']??'',$storeId);unset($r['image_path']);$products[]=$r;}
$oq=$pdo->prepare('SELECT po.purchase_id AS id,po.purchase_code,po.supplier_id,DATE(po.purchase_date) AS date,po.purchase_status,po.note,po.total_amount FROM purchase_orders po WHERE po.store_id=? ORDER BY po.purchase_date DESC,po.purchase_id DESC');$oq->execute([$storeId]);$orders=$oq->fetchAll();
$dq=$pdo->prepare('SELECT product_id,quantity,purchase_unit,conversion_factor,base_quantity,unit_price AS cost FROM purchase_order_details WHERE store_id=? AND purchase_id=?');$purchases=[];foreach($orders as $o){$dq->execute([$storeId,(int)$o['id']]);$items=$dq->fetchAll();$done=in_array((string)$o['purchase_status'],['received','completed'],true);$purchases[]=['id'=>(int)$o['id'],'code'=>$o['purchase_code'],'supplier_id'=>(int)$o['supplier_id'],'date'=>$o['date'],'status'=>$done?'completed':'pending','note'=>$o['note']??'','items'=>array_map(fn($it)=>['product_id'=>(int)$it['product_id'],'quantity'=>(int)$it['quantity'],'purchase_unit'=>(string)($it['purchase_unit']??''),'conversion_factor'=>$it['conversion_factor']===null?null:(float)$it['conversion_factor'],'base_quantity'=>$it['base_quantity']===null?null:(int)$it['base_quantity'],'cost'=>(float)$it['cost']],$items)];}
?>
<!DOCTYPE html>
<html lang="<?=sales_locale()?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?=ui('Quản lý nhập hàng','Purchases')?> | SALES AI</title>
<link rel="stylesheet" href="assets/css/style.css">
<style>
.purchase-stats {
    display:grid;
    grid-template-columns:repeat(4,minmax(0,1fr));
    gap:18px;
    margin-bottom:22px;
}
.purchase-stat,.purchase-panel {
    background:#fff;
    border:1px solid #e2e8f0;
    border-radius:14px;
    padding:20px;
}
.purchase-stat {
    display:flex;
    gap:13px;
    align-items:center;
}
.purchase-stat-icon {
    width:46px;
    height:46px;
    display:flex;
    align-items:center;
    justify-content:center;
    border-radius:11px;
    background:#eff6ff;
    font-size:22px;
    flex-shrink:0;
}
.purchase-stat small {
    display:block;
    color:#64748b;
    font-size:12px;
    margin-bottom:7px;
}
.purchase-stat strong {
    font-size:22px;
    color:#172b4d;
}
.purchase-panel {margin-bottom:20px}
.purchase-panel-head {
    display:flex;
    align-items:center;
    justify-content:space-between;
    gap:12px;
    margin-bottom:20px;
}
.purchase-panel-head h3 {font-size:16px;margin:0 0 5px}
.purchase-panel-head p {font-size:12px;color:#64748b;margin:0}
.purchase-btn {
    border:1px solid #dbe3ef;
    background:#fff;
    color:#334155;
    padding:10px 13px;
    border-radius:8px;
    font-size:12px;
    cursor:pointer;
}
.purchase-btn.primary {
    background:#2563eb;
    color:#fff;
    border-color:#2563eb;
}
.purchase-btn.danger {color:#dc2626}
.purchase-btn:disabled {opacity:.5;cursor:not-allowed}
.purchase-toolbar {
    display:flex;
    flex-wrap:wrap;
    gap:12px;
    margin-bottom:17px;
}
.purchase-toolbar input,
.purchase-toolbar select,
.purchase-field input,
.purchase-field select,
.purchase-field textarea {
    padding:11px 12px;
    border:1px solid #dbe3ef;
    border-radius:8px;
    background:#fff;
    font:inherit;
    font-size:13px;
    color:#334155;
    min-width:0;
}
.purchase-toolbar input {flex:1;min-width:180px}
.purchase-table-wrap {overflow-x:auto}
.purchase-table {
    width:100%;
    min-width:790px;
    border-collapse:collapse;
}
.purchase-table th {
    text-align:left;
    padding:14px 12px;
    background:#f8fafc;
    color:#64748b;
    font-size:12px;
}
.purchase-table td {
    padding:14px 12px;
    border-bottom:1px solid #edf2f7;
    font-size:12px;
}
.purchase-table tbody tr:hover {background:#f8fbff}
.purchase-badge {
    display:inline-block;
    border-radius:7px;
    padding:6px 9px;
    font-size:11px;
    font-weight:600;
}
.purchase-badge.pending {background:#fef3c7;color:#92400e}
.purchase-badge.completed {background:#dcfce7;color:#15803d}
.purchase-actions {display:flex;gap:7px;flex-wrap:wrap}
.purchase-note {
    margin-top:17px;
    padding:13px;
    border:1px solid #fde68a;
    border-radius:9px;
    background:#fffbeb;
    color:#92400e;
    font-size:12px;
    line-height:1.6;
}
.purchase-overlay {
    display:none;
    position:fixed;
    inset:0;
    z-index:3000;
    background:rgba(15,23,42,.6);
    align-items:center;
    justify-content:center;
    padding:20px;
}
.purchase-overlay.show {display:flex}
.purchase-modal {
    background:#fff;
    border-radius:16px;
    width:100%;
    max-width:860px;
    max-height:90vh;
    overflow-y:auto;
    padding:25px;
}
.purchase-modal-head {
    display:flex;
    align-items:center;
    justify-content:space-between;
    gap:12px;
    margin-bottom:20px;
}
.purchase-modal-head h3 {margin:0;font-size:19px}
.purchase-close {
    border:0;
    background:#f1f5f9;
    border-radius:8px;
    width:34px;
    height:34px;
    font-size:22px;
    cursor:pointer;
}
.purchase-form-grid {
    display:grid;
    grid-template-columns:repeat(2,minmax(0,1fr));
    gap:15px;
}
.purchase-field {
    display:flex;
    flex-direction:column;
    gap:7px;
}
.purchase-field label {font-size:12px;font-weight:600}
.purchase-field.full {grid-column:1/-1}
.purchase-items-heading {
    display:flex;
    justify-content:space-between;
    align-items:center;
    gap:10px;
    margin:22px 0 12px;
}
.purchase-items-heading h4 {margin:0;font-size:14px}
.purchase-item-row {
    display:grid;
    grid-template-columns:minmax(140px,2fr) repeat(4,minmax(85px,1fr)) auto;
    gap:10px;
    align-items:end;
    margin-bottom:11px;
}
.purchase-item-row .purchase-field input,
.purchase-item-row .purchase-field select {width:100%}
.purchase-total {
    display:flex;
    justify-content:space-between;
    border-top:1px solid #e2e8f0;
    padding-top:17px;
    margin-top:18px;
    font-size:17px;
    font-weight:700;
    color:#2563eb;
}
.purchase-modal-actions {
    display:flex;
    justify-content:flex-end;
    flex-wrap:wrap;
    gap:10px;
    margin-top:22px;
}
.purchase-detail-line {
    display:flex;
    justify-content:space-between;
    gap:15px;
    border-bottom:1px solid #edf2f7;
    padding:12px 0;
    font-size:13px;
}
.purchase-detail-line span:first-child {color:#64748b}
.purchase-detail-line span:last-child {text-align:right}
.purchase-empty {
    text-align:center;
    padding:25px;
    color:#64748b;
    font-size:13px;
}
@media(max-width:1100px) {
    .purchase-stats {grid-template-columns:repeat(2,1fr)}
}
@media(max-width:650px) {
    .purchase-stats,.purchase-form-grid {grid-template-columns:1fr}
    .purchase-field.full {grid-column:auto}
    .purchase-item-row {grid-template-columns:1fr 1fr}
    .purchase-item-row .purchase-field:first-child {grid-column:1/-1}
    .purchase-panel,.purchase-modal {padding:16px}
    .purchase-panel-head {align-items:flex-start;flex-direction:column}
}

/* Dark mode: legacy page-specific surfaces and text. */
body[data-sales-theme=dark] .purchase-stat,body[data-sales-theme=dark] .purchase-panel{background:#1d293b;border:1px solid #526781;}
body[data-sales-theme=dark] .purchase-stat-icon{background:#1d293b;}
body[data-sales-theme=dark] .purchase-stat small{color:#dbe5f2;}
body[data-sales-theme=dark] .purchase-stat strong{color:#f1f5f9;}
body[data-sales-theme=dark] .purchase-panel-head p{color:#dbe5f2;}
body[data-sales-theme=dark] .purchase-btn{border:1px solid #526781;background:#1d293b;color:#f1f5f9;}
body[data-sales-theme=dark] .purchase-btn.danger{color:#ffadb8;}
body[data-sales-theme=dark] .purchase-toolbar input,body[data-sales-theme=dark] .purchase-toolbar select,body[data-sales-theme=dark] .purchase-field input,body[data-sales-theme=dark] .purchase-field select,body[data-sales-theme=dark] .purchase-field textarea{border:1px solid #526781;background:#1d293b;color:#f1f5f9;}
body[data-sales-theme=dark] .purchase-table th{background:#1d293b;color:#dbe5f2;}
body[data-sales-theme=dark] .purchase-table td{border-bottom:1px solid #526781;}
body[data-sales-theme=dark] .purchase-table tbody tr:hover{background:#1d293b;}
body[data-sales-theme=dark] .purchase-badge.pending{background:#453520;color:#ffd29a;}
body[data-sales-theme=dark] .purchase-badge.completed{background:#153a32;color:#9ac8ff;}
body[data-sales-theme=dark] .purchase-note{border:1px solid #526781;background:#203552;color:#ffd29a;}
body[data-sales-theme=dark] .purchase-modal{background:#1d293b;}
body[data-sales-theme=dark] .purchase-close{background:#1d293b;}
body[data-sales-theme=dark] .purchase-total{border-top:1px solid #526781;color:#9ac8ff;}
body[data-sales-theme=dark] .purchase-detail-line{border-bottom:1px solid #526781;}
body[data-sales-theme=dark] .purchase-detail-line span:first-child{color:#dbe5f2;}
body[data-sales-theme=dark] .purchase-empty{color:#dbe5f2;}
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
                    <h2>Quản lý nhập hàng</h2>
                    <p>Quản lý phiếu nhập, nhà cung cấp và số lượng hàng nhập.</p>
                </div>
            </div>

            <div class="purchase-stats">
                <div class="purchase-stat">
                    <div class="purchase-stat-icon">📋</div>
                    <div><small>Tổng phiếu nhập</small><strong id="purchaseCount">0</strong></div>
                </div>
                <div class="purchase-stat">
                    <div class="purchase-stat-icon">✅</div>
                    <div><small>Đã hoàn tất</small><strong id="completedCount">0</strong></div>
                </div>
                <div class="purchase-stat">
                    <div class="purchase-stat-icon">⏳</div>
                    <div><small>Chờ xử lý</small><strong id="pendingCount">0</strong></div>
                </div>
                <div class="purchase-stat">
                    <div class="purchase-stat-icon">💰</div>
                    <div><small>Giá trị nhập hoàn tất</small><strong id="purchaseValue">0 đ</strong></div>
                </div>
            </div>

            <section class="purchase-panel">
                <div class="purchase-panel-head">
                    <div>
                        <h3>Danh sách phiếu nhập</h3>
                        <p>Theo dõi và quản lý các phiếu nhập hàng.</p>
                    </div>
                    <button class="purchase-btn primary" type="button" id="newPurchaseBtn">
                        + Tạo phiếu nhập
                    </button>
                </div>

                <div class="purchase-toolbar">
                    <input id="purchaseSearch" type="search"
                           placeholder="Tìm mã phiếu, nhà cung cấp...">
                    <select id="purchaseFilter">
                        <option value="all">Tất cả trạng thái</option>
                        <option value="pending">Chờ xử lý</option>
                        <option value="completed">Hoàn tất</option>
                    </select>
                </div>

                <div class="purchase-table-wrap">
                    <table class="purchase-table">
                        <thead>
                            <tr>
                                <th>Mã phiếu</th>
                                <th>Ngày nhập</th>
                                <th>Nhà cung cấp</th>
                                <th>Số lượng</th>
                                <th>Tổng tiền</th>
                                <th>Trạng thái</th>
                                <th>Thao tác</th>
                            </tr>
                        </thead>
                        <tbody id="purchaseTableBody"></tbody>
                    </table>
                </div>

            </section>
        </div>

        <?php include 'includes/footer.php'; ?>
    </main>
</div>

<!-- Popup tạo phiếu -->
<div class="purchase-overlay" id="purchaseFormOverlay">
    <div class="purchase-modal" role="dialog" aria-modal="true"
         aria-labelledby="purchaseFormTitle">
        <div class="purchase-modal-head">
            <h3 id="purchaseFormTitle">Tạo phiếu nhập hàng</h3>
            <button class="purchase-close" type="button"
                    data-close="purchaseFormOverlay" aria-label="Đóng">×</button>
        </div>

        <form id="purchaseForm">
            <input type="hidden" id="purchaseCsrf" value="<?=sales_escape($csrf)?>">
            <div class="purchase-form-grid">
                <div class="purchase-field">
                    <label for="purchaseSupplier">Nhà cung cấp *</label>
                    <select id="purchaseSupplier" required>
                        <option value="">-- Chọn nhà cung cấp --</option>
                        <?php foreach ($suppliers as $supplier): ?>
                            <option value="<?= (int)$supplier['id'] ?>">
                                <?= htmlspecialchars($supplier['name'], ENT_QUOTES, 'UTF-8') ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="purchase-field">
                    <label for="purchaseDate">Ngày nhập dự kiến *</label>
                    <input id="purchaseDate" type="date" required>
                </div>
                <div class="purchase-field full">
                    <label for="purchaseNote">Ghi chú</label>
                    <textarea id="purchaseNote" rows="2" maxlength="500"></textarea>
                </div>
            </div>

            <div class="purchase-items-heading">
                <h4>Danh sách sản phẩm nhập</h4>
                <button class="purchase-btn" type="button" id="addPurchaseItem">
                    + Thêm dòng
                </button>
            </div>

            <div class="purchase-field full" style="margin-bottom:12px"><label for="purchaseBarcodeInput">Quét mã vạch để thêm sản phẩm</label><div style="display:flex;gap:8px;flex-wrap:wrap"><input id="purchaseBarcodeInput" type="text" placeholder="Quét bằng máy USB/Bluetooth rồi nhấn Enter" autocomplete="off" style="flex:1"><button class="purchase-btn" type="button" id="purchaseBarcodeCamera">📷 Quét bằng camera</button></div><small id="purchaseBarcodeStatus" role="status">Quét mã để tự động chọn sản phẩm và thêm vào phiếu.</small></div><div id="purchaseItems"></div>

            <div class="purchase-total">
                <span>Tổng tiền phiếu nhập</span>
                <span id="formPurchaseTotal">0 đ</span>
            </div>

            <div class="purchase-modal-actions">
                <button class="purchase-btn" type="button"
                        data-close="purchaseFormOverlay">Hủy</button>
                <button class="purchase-btn primary" type="submit">
                    Lưu phiếu chờ xử lý
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Popup chi tiết -->
<div class="purchase-overlay" id="purchaseDetailOverlay">
    <div class="purchase-modal" role="dialog" aria-modal="true"
         aria-labelledby="purchaseDetailTitle">
        <div class="purchase-modal-head">
            <h3 id="purchaseDetailTitle">Chi tiết phiếu nhập</h3>
            <button class="purchase-close" type="button"
                    data-close="purchaseDetailOverlay" aria-label="Đóng">×</button>
        </div>
        <div id="purchaseDetailContent"></div>
        <div class="purchase-modal-actions">
            <button class="purchase-btn" type="button"
                    data-close="purchaseDetailOverlay">Đóng</button>
            <button class="purchase-btn primary" type="button"
                    id="completePurchaseBtn">Hoàn tất nhập hàng</button>
        </div>
    </div>
</div>

<script src="assets/js/main.js"></script>
<script src="assets/vendor/zxing/zxing-library-0.21.3.min.js"></script>
<script src="assets/js/barcode_scanner.js?v=20261217c"></script>
<script>
// Dữ liệu nghiệp vụ được lấy từ MySQL.
const csrfToken = <?=json_encode($csrf)?>;
const suppliers = <?=json_encode($suppliers,JSON_UNESCAPED_UNICODE|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT)?>.map(x=>({...x,id:Number(x.id)}));
const products = <?=json_encode($products,JSON_UNESCAPED_UNICODE|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT)?>.map(x=>({...x,id:Number(x.id),stock:Number(x.stock),cost:Number(x.cost),unit:String(x.unit||'')}));
let purchases = <?=json_encode($purchases,JSON_UNESCAPED_UNICODE|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT)?>.map(x=>({...x,id:Number(x.id),supplier_id:Number(x.supplier_id),items:x.items.map(i=>({...i,product_id:Number(i.product_id),quantity:Number(i.quantity),cost:Number(i.cost)}))}));

let selectedPurchaseId = null;
let nextPurchaseId = Math.max(0, ...purchases.map(p => p.id)) + 1;

const get = id => document.getElementById(id);
const money = n => (window.SalesMoney ? SalesMoney.formatWithUnit(n) : (new Intl.NumberFormat("vi-VN").format(n) + " đ"));

function node(tag, text = "", className = "") {
    const item = document.createElement(tag);
    item.textContent = String(text ?? "");
    if (className) item.className = className;
    return item;
}

function supplierName(id) {
    return suppliers.find(s => s.id === id)?.name || "Không xác định";
}

function productName(id) {
    return products.find(p => p.id === id)?.name || "Không xác định";
}

function purchaseCode(id) {
    return purchases.find(p=>p.id===id)?.code || ("PN" + String(id).padStart(4, "0"));
}

function dateText(value) {
    if (!value) return "";
    const a = value.split("-");
    return a.length === 3 ? `${a[2]}/${a[1]}/${a[0]}` : value;
}

function purchaseTotal(purchase) {
    return purchase.items.reduce(
        (sum, item) => sum + item.quantity * item.cost, 0
    );
}

function purchaseQuantity(purchase) {
    return purchase.items.reduce(
        (sum, item) => sum + item.quantity, 0
    );
}

function purchaseBaseQuantity(item) {
    if (Number.isInteger(item.base_quantity) && item.base_quantity > 0) return item.base_quantity;
    const factor = item.conversion_factor === null ? 1 : Number(item.conversion_factor);
    return Number.isFinite(factor) && factor > 0 ? Math.round(item.quantity * factor) : item.quantity;
}

function purchaseTotalBaseQuantity(purchase) {
    return purchase.items.reduce((sum, item) => sum + purchaseBaseQuantity(item), 0);
}

function statusName(status) {
    return status === "completed" ? "Hoàn tất" : "Chờ xử lý";
}

// ======================================================
// THỐNG KÊ
// ======================================================
function renderStats() {
    const completed = purchases.filter(p => p.status === "completed");
    const pending = purchases.filter(p => p.status === "pending");

    get("purchaseCount").textContent = purchases.length;
    get("completedCount").textContent = completed.length;
    get("pendingCount").textContent = pending.length;
    get("purchaseValue").textContent = money(
        completed.reduce((sum, p) => sum + purchaseTotal(p), 0)
    );
}

// ======================================================
// BẢNG PHIẾU NHẬP
// ======================================================
function renderTable() {
    const body = get("purchaseTableBody");
    body.replaceChildren();

    const search = get("purchaseSearch").value
        .trim().toLocaleLowerCase("vi");
    const filter = get("purchaseFilter").value;

    const filtered = purchases.filter(p => {
        const text = (purchaseCode(p.id) + " " + supplierName(p.supplier_id))
            .toLocaleLowerCase("vi");
        return text.includes(search) &&
            (filter === "all" || p.status === filter);
    });

    if (!filtered.length) {
        const row = node("tr");
        const cell = node("td", "Không tìm thấy phiếu nhập.", "purchase-empty");
        cell.colSpan = 7;
        row.appendChild(cell);
        body.appendChild(row);
        return;
    }

    [...filtered].reverse().forEach(p => {
        const row = node("tr");

        row.appendChild(node("td", purchaseCode(p.id)));
        row.appendChild(node("td", dateText(p.date)));
        row.appendChild(node("td", supplierName(p.supplier_id)));
        row.appendChild(node("td", purchaseQuantity(p)));
        row.appendChild(node("td", money(purchaseTotal(p))));

        const statusCell = node("td");
        statusCell.appendChild(
            node("span", statusName(p.status), "purchase-badge " + p.status)
        );
        row.appendChild(statusCell);

        const actions = node("td");
        const group = node("div", "", "purchase-actions");

        const view = node("button", "Xem", "purchase-btn");
        view.type = "button";
        view.addEventListener("click", () => openDetail(p.id));
        group.appendChild(view);

        if (p.status === "pending") {
            const remove = node("button", "Xóa", "purchase-btn danger");
            remove.type = "button";
            remove.addEventListener("click", () => deletePurchase(p.id));
            group.appendChild(remove);
        }

        actions.appendChild(group);
        row.appendChild(actions);
        body.appendChild(row);
    });
}

function renderAll() {
    renderStats();
    renderTable();
}

// ======================================================
// POPUP VÀ FORM
// ======================================================
function openModal(id) {
    get(id).classList.add("show");
}

function closeModal(id) {
    if (id === "purchaseFormOverlay") { purchaseFormGeneration++; stopPurchaseBarcodeCamera(); }
    get(id).classList.remove("show");
}

document.querySelectorAll("[data-close]").forEach(button => {
    button.addEventListener("click", () => {
        closeModal(button.dataset.close);
    });
});


// Thêm một dòng sản phẩm vào phiếu nhập.
function addItemRow() {
    const row = node("div", "", "purchase-item-row");

    const productField = node("div", "", "purchase-field");
    productField.appendChild(node("label", "Sản phẩm"));

    const select = document.createElement("select");
    select.className = "item-product";

    const placeholder = document.createElement("option");
    placeholder.value = "";
    placeholder.textContent = "-- Chọn sản phẩm --";
    select.appendChild(placeholder);

    products.forEach(product => {
        const option = document.createElement("option");
        option.value = String(product.id);
        option.textContent = product.name + (product.barcode ? " · " + product.barcode : "");
        option.dataset.barcode = product.barcode || "";
        select.appendChild(option);
    });

    const thumb = document.createElement("img");
    thumb.className = "purchase-item-thumb";
    thumb.src = "assets/img/product-placeholder.svg";
    thumb.alt = "";
    thumb.width = 40; thumb.height = 40;
    thumb.onerror = function () { this.onerror = null; this.src = "assets/img/product-placeholder.svg"; };
    productField.appendChild(select);
    productField.appendChild(thumb);

    const unitField = node("div", "", "purchase-field");
    unitField.appendChild(node("label", "Đơn vị mua"));
    const purchaseUnit = document.createElement("input");
    purchaseUnit.type = "text";
    purchaseUnit.maxLength = 30;
    purchaseUnit.placeholder = "kg, thùng...";
    purchaseUnit.className = "item-purchase-unit";
    unitField.appendChild(purchaseUnit);

    const factorField = node("div", "", "purchase-field");
    factorField.appendChild(node("label", "Hệ số → đơn vị tồn kho"));
    const conversionFactor = document.createElement("input");
    conversionFactor.type = "number";
    conversionFactor.min = "0.000001";
    conversionFactor.step = "0.000001";
    conversionFactor.value = "1";
    conversionFactor.className = "item-conversion-factor";
    factorField.appendChild(conversionFactor);

    const quantityField = node("div", "", "purchase-field");
    quantityField.appendChild(node("label", "Số lượng mua"));
    const quantity = document.createElement("input");
    quantity.type = "number";
    quantity.min = "1";
    quantity.step = "1";
    quantity.value = "1";
    quantity.className = "item-quantity";
    quantityField.appendChild(quantity);

    const costField = node("div", "", "purchase-field");
    costField.appendChild(node("label", "Đơn giá nhập"));
    const cost = document.createElement("input");
    cost.type = "text";
    cost.setAttribute("inputmode", "decimal");
    cost.dataset.money = "1";
    cost.value = "0";
    cost.className = "item-cost";
    costField.appendChild(cost);
    if (window.SalesMoney) SalesMoney.bind(cost);

    const remove = node("button", "Xóa", "purchase-btn danger");
    remove.type = "button";

    select.addEventListener("change", () => {
        const product = products.find(p => p.id === Number(select.value));
        cost.value = product ? (window.SalesMoney ? SalesMoney.format(product.cost) : product.cost) : 0;
        if (product) {
            purchaseUnit.value = product.unit || "";
            conversionFactor.value = "1";
        } else {
            purchaseUnit.value = "";
            conversionFactor.value = "1";
        }
        thumb.src = product && product.image ? product.image : "assets/img/product-placeholder.svg";
        updateFormTotal();
    });

    quantity.addEventListener("input", updateFormTotal);
    cost.addEventListener("input", updateFormTotal);

    remove.addEventListener("click", () => {
        row.remove();
        updateFormTotal();
    });

    row.append(productField, unitField, factorField, quantityField, costField, remove);
    get("purchaseItems").appendChild(row);
    updateFormTotal();
}

function readFormItems() {
    return [...get("purchaseItems").querySelectorAll(".purchase-item-row")]
        .map(row => ({
            product_id: Number(row.querySelector(".item-product").value),
            quantity: Number(row.querySelector(".item-quantity").value),
            purchase_unit: row.querySelector(".item-purchase-unit").value.trim(),
            conversion_factor: Number(row.querySelector(".item-conversion-factor").value),
            cost: window.SalesMoney ? SalesMoney.parse(row.querySelector(".item-cost").value) : Number(row.querySelector(".item-cost").value)
        }));
}

function updateFormTotal() {
    const total = readFormItems().reduce((sum, item) => {
        if (
            Number.isInteger(item.quantity) && item.quantity > 0 &&
            Number.isFinite(item.cost) && item.cost > 0
        ) {
            return sum + item.quantity * item.cost;
        }
        return sum;
    }, 0);

    get("formPurchaseTotal").textContent = money(total);
}

get("newPurchaseBtn").addEventListener("click", () => {
    get("purchaseForm").reset();
    get("purchaseItems").replaceChildren();

    // Ngày hiện tại lấy từ trình duyệt, không phụ thuộc múi giờ UTC.
    const today = new Date();
    const localDate = [
        today.getFullYear(),
        String(today.getMonth() + 1).padStart(2, "0"),
        String(today.getDate()).padStart(2, "0")
    ].join("-");

    get("purchaseDate").value = localDate;

    addItemRow();
    openModal("purchaseFormOverlay");
});

get("addPurchaseItem").addEventListener("click", addItemRow);

// Lưu phiếu nhập vào MySQL; chưa cộng tồn kho cho đến khi xác nhận nhận hàng.
get("purchaseForm").addEventListener("submit", async event => {
    event.preventDefault();
    const supplierId=Number(get("purchaseSupplier").value),date=get("purchaseDate").value,items=readFormItems();
    if(!suppliers.some(s=>s.id===supplierId)||!date||!items.length){SalesUI.notify("Vui lòng chọn nhà cung cấp, ngày nhập và ít nhất một sản phẩm.");return;}
    if(items.some(i=>!products.some(p=>p.id===i.product_id)||!Number.isSafeInteger(i.quantity)||i.quantity<1||!i.purchase_unit||i.purchase_unit.length>30||!Number.isFinite(i.conversion_factor)||i.conversion_factor<=0||!Number.isFinite(i.cost)||i.cost<=0)){SalesUI.notify("Kiểm tra lại sản phẩm, số lượng, đơn vị, hệ số và đơn giá nhập.");return;}
    if(new Set(items.map(i=>i.product_id)).size!==items.length){SalesUI.notify("Sản phẩm bị trùng. Hãy gộp vào một dòng.");return;}
    try{const response=await fetch("api/purchase_action.php",{method:"POST",credentials:"same-origin",headers:{"Content-Type":"application/json"},body:JSON.stringify({csrf:csrfToken,action:"create",supplier_id:supplierId,date,note:get("purchaseNote").value.trim(),items})});const result=await response.json();if(!response.ok||!result.ok)throw Error(result.message||"Không thể lưu phiếu nhập.");SalesUI.notify(result.message);location.reload();}catch(e){SalesUI.notify(e.message||"Lỗi kết nối.");}
});

// ======================================================
// XEM CHI TIẾT
// ======================================================
function detailLine(holder, label, value) {
    const line = node("div", "", "purchase-detail-line");
    line.appendChild(node("span", label));
    line.appendChild(node("span", value));
    holder.appendChild(line);
}

function openDetail(id) {
    const purchase = purchases.find(p => p.id === id);
    if (!purchase) return;

    selectedPurchaseId = id;
    const holder = get("purchaseDetailContent");
    holder.replaceChildren();

    detailLine(holder, "Mã phiếu", purchaseCode(purchase.id));
    detailLine(holder, "Nhà cung cấp", supplierName(purchase.supplier_id));
    detailLine(holder, "Ngày nhập", dateText(purchase.date));
    detailLine(holder, "Trạng thái", statusName(purchase.status));
    detailLine(holder, "Ghi chú", purchase.note || "Không có");

    const heading = node("h4", "Chi tiết sản phẩm");
    heading.style.marginTop = "20px";
    holder.appendChild(heading);

    purchase.items.forEach(item => {
        detailLine(
            holder,
            productName(item.product_id) + " × " + item.quantity + " " + (item.purchase_unit || "đơn vị") + " → " + purchaseBaseQuantity(item) + " đơn vị cơ sở",
            money(item.quantity * item.cost)
        );
    });

    detailLine(holder, "Tổng số lượng mua", purchaseQuantity(purchase));
    detailLine(holder, "Tổng số lượng cơ sở", purchaseTotalBaseQuantity(purchase));
    detailLine(holder, "Tổng tiền", money(purchaseTotal(purchase)));

    get("completePurchaseBtn").style.display =
        purchase.status === "pending" ? "" : "none";

    openModal("purchaseDetailOverlay");
}

// Hoàn tất phiếu: backend cộng tồn kho và ghi inventory_transactions trong cùng transaction.
get("completePurchaseBtn").addEventListener("click", async () => {
 const purchase=purchases.find(p=>p.id===selectedPurchaseId);if(!purchase||purchase.status!=="pending"){SalesUI.notify("Phiếu không tồn tại hoặc đã hoàn tất.");return;}
 if(!(await SalesUI.confirm("Xác nhận đã nhận đủ hàng? Tồn kho sẽ được cập nhật và phiếu không thể hoàn tất lần nữa.")))return;
 try{const r=await fetch("api/purchase_action.php",{method:"POST",credentials:"same-origin",headers:{"Content-Type":"application/json"},body:JSON.stringify({csrf:csrfToken,action:"complete",purchase_id:purchase.id})});const d=await r.json();if(!r.ok||!d.ok)throw Error(d.message||"Không thể hoàn tất phiếu.");SalesUI.notify(d.message);location.reload();}catch(e){SalesUI.notify(e.message||"Lỗi kết nối.");}
});

// ======================================================
// XÓA PHIẾU CHỜ
// ======================================================
async function deletePurchase(id) {
 const purchase=purchases.find(p=>p.id===id);if(!purchase||purchase.status!=="pending")return;
 if(!(await SalesUI.confirm("Xóa phiếu nhập đang chờ này?")))return;
 try{const r=await fetch("api/purchase_action.php",{method:"POST",credentials:"same-origin",headers:{"Content-Type":"application/json"},body:JSON.stringify({csrf:csrfToken,action:"delete",purchase_id:id})});const d=await r.json();if(!r.ok||!d.ok)throw Error(d.message||"Không thể xóa phiếu.");SalesUI.notify(d.message);location.reload();}catch(e){SalesUI.notify(e.message||"Lỗi kết nối.");}
}

get("purchaseSearch").addEventListener("input", renderTable);
get("purchaseFilter").addEventListener("change", renderTable);


// Tra cứu mã vạch trong cửa hàng hiện tại.
let purchaseLookupPending = false, purchaseFormGeneration = 0, purchaseCameraGeneration = 0, lastPurchaseScan = {code:'', at:0};
async function addProductByBarcode(raw, camera, formGeneration, cameraGeneration) {
  const code = String(raw || '').trim();
  if (!code || purchaseLookupPending) return;
  const now = Date.now();
  if (code === lastPurchaseScan.code && now - lastPurchaseScan.at < 1400) return;
  purchaseLookupPending = true;
  const status = camera ? get('purchaseBarcodeCameraStatus') : get('purchaseBarcodeStatus');
  status.textContent = 'Đang tra cứu mã ' + code + '…';
  try {
    const response = await fetch('api/barcode_lookup.php?' + new URLSearchParams({mode:'purchase', barcode:code}), {credentials:'same-origin', cache:'no-store'});
    const data = await response.json();
    if (formGeneration !== purchaseFormGeneration || (camera && cameraGeneration !== purchaseCameraGeneration)) return;
    if (!response.ok || !data.ok) throw new Error(data.message || 'Không thể tra cứu mã vạch.');
    const product = data.product;
    lastPurchaseScan = {code, at: Date.now()};
    if (!product) { status.textContent = 'Không tìm thấy sản phẩm có mã vạch: ' + code; return; }
    let known = products.find(p => p.id === product.id);
    if (known) Object.assign(known, product);
    else {
      products.push(product);
      get('purchaseItems').querySelectorAll('.item-product').forEach(select => {
        const option = document.createElement('option'); option.value = String(product.id);
        option.textContent = product.name + (product.barcode ? ' · ' + product.barcode : '');
        option.dataset.barcode = product.barcode || ''; select.appendChild(option);
      });
    }
    const rows = [...get('purchaseItems').querySelectorAll('.purchase-item-row')];
    let row = rows.find(r => Number(r.querySelector('.item-product').value) === product.id);
    if (row) {
      const qty = row.querySelector('.item-quantity'); qty.value = String((Number(qty.value) || 0) + 1); qty.dispatchEvent(new Event('input'));
    } else {
      row = rows.find(r => !r.querySelector('.item-product').value);
      if (!row) { addItemRow(); row = get('purchaseItems').lastElementChild; }
      row.querySelector('.item-quantity').value = '1';
      row.querySelector('.item-product').value = String(product.id);
      row.querySelector('.item-product').dispatchEvent(new Event('change'));
    }
    get('purchaseBarcodeStatus').textContent = 'Đã quét: ' + product.name + ' · Đã thêm 1 sản phẩm vào phiếu.';
    get('purchaseBarcodeInput').value = ''; updateFormTotal();
    get('purchaseBarcodeCameraStatus').textContent = get('purchaseBarcodeStatus').textContent;
  } catch (error) {
    if (formGeneration === purchaseFormGeneration && (!camera || cameraGeneration === purchaseCameraGeneration)) status.textContent = error.message || 'Lỗi kết nối khi tra cứu mã vạch.';
  } finally { purchaseLookupPending = false; }
}
get('purchaseBarcodeInput').addEventListener('keydown', e => {
  if (e.key === 'Enter') { e.preventDefault(); addProductByBarcode(e.currentTarget.value, false, purchaseFormGeneration, 0); }
});
const purchaseBarcodeModal = document.createElement('div');
purchaseBarcodeModal.className = 'purchase-overlay'; purchaseBarcodeModal.id = 'purchaseBarcodeModal';
purchaseBarcodeModal.innerHTML = '<div class="purchase-modal"><div class="purchase-modal-head"><h3>Quét mã vạch</h3><button type="button" class="purchase-close" id="purchaseBarcodeClose">×</button></div><div class="barcode-scan-stage" style="position:relative;background:#111;border-radius:10px;overflow:hidden"><video playsinline muted style="width:100%;display:block;background:#111"></video><div aria-hidden="true" style="position:absolute;left:8%;right:8%;top:32%;bottom:32%;border:2px solid #22c55e;border-radius:8px;pointer-events:none"></div></div><select id="purchaseCameraSelect" aria-label="Chọn camera" hidden></select><button type="button" class="purchase-btn" id="purchaseCameraTorch" hidden aria-pressed="false">Đèn flash</button><p id="purchaseBarcodeCameraStatus" role="status" aria-live="polite">Đưa mã vạch Code 128 vào khung giữa. Có thể quét từ màn hình điện thoại.</p></div>';
document.body.appendChild(purchaseBarcodeModal);
const purchaseBarcodeScanner = BarcodeScanner.create({
  video:purchaseBarcodeModal.querySelector('video'), cameraSelect:get('purchaseCameraSelect'),
  formats:['code_128','ean_13','ean_8','upc_a','upc_e','qr_code'],
  torchButton:get('purchaseCameraTorch'),
  onStatus:text=>{get('purchaseBarcodeCameraStatus').textContent=text;},
  onResult:code=>{addProductByBarcode(code, true, purchaseFormGeneration, purchaseCameraGeneration); return false;}
});
function stopPurchaseBarcodeCamera(){purchaseCameraGeneration++;purchaseBarcodeScanner.stop();purchaseBarcodeModal.classList.remove('show');}
get('purchaseBarcodeCamera').addEventListener('click',()=>{purchaseCameraGeneration++;purchaseBarcodeModal.classList.add('show');purchaseBarcodeScanner.start();});
get('purchaseBarcodeClose').addEventListener('click',stopPurchaseBarcodeCamera);
window.addEventListener('pagehide',()=>{purchaseFormGeneration++;stopPurchaseBarcodeCamera();});

renderAll();
</script>
</body>
</html>
