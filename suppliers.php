<?php
require_once __DIR__ . '/includes/permissions.php';
require_roles(['store_admin', 'manager']);

$pdo = sales_db();
$storeId = sales_store_id();
if (!$storeId) { http_response_code(403); exit('Không xác định được cửa hàng.'); }

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    header('Content-Type: application/json; charset=utf-8');
    if (!sales_check_csrf((string)($_POST['csrf'] ?? ''))) {
        http_response_code(419); echo json_encode(['ok'=>false,'message'=>'Phiên hết hạn.']); exit;
    }
    $action = (string)($_POST['action'] ?? '');
    try {
        if ($action === 'save') {
            $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
            $name = trim((string)($_POST['name'] ?? ''));
            $phone = trim((string)($_POST['phone'] ?? ''));
            $email = trim((string)($_POST['email'] ?? ''));
            $address = trim((string)($_POST['address'] ?? ''));
            if ($name === '' || mb_strlen($name) > 150) { http_response_code(422); echo json_encode(['ok'=>false,'message'=>'Tên nhà cung cấp không hợp lệ.']); exit; }
            if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) { http_response_code(422); echo json_encode(['ok'=>false,'message'=>'Email không hợp lệ.']); exit; }
            if ($id && $id > 0) {
                $q = $pdo->prepare('UPDATE suppliers SET supplier_name=?,phone=?,email=?,address=? WHERE store_id=? AND supplier_id=?');
                $q->execute([$name, $phone !== '' ? $phone : null, $email !== '' ? $email : null, $address !== '' ? $address : null, $storeId, $id]);
                echo json_encode(['ok'=>true,'id'=>$id,'message'=>'Đã cập nhật nhà cung cấp.']); exit;
            }
            $q = $pdo->prepare('INSERT INTO suppliers(store_id,supplier_name,phone,email,address,status) VALUES(?,?,?,?,?,1)');
            $q->execute([$storeId, $name, $phone !== '' ? $phone : null, $email !== '' ? $email : null, $address !== '' ? $address : null]);
            echo json_encode(['ok'=>true,'id'=>(int)$pdo->lastInsertId(),'message'=>'Đã thêm nhà cung cấp.']); exit;
        }
        if ($action === 'delete') {
            $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
            if (!$id) { http_response_code(422); echo json_encode(['ok'=>false,'message'=>'Nhà cung cấp không hợp lệ.']); exit; }
            $c = $pdo->prepare("SELECT COUNT(*) FROM purchase_orders WHERE store_id=? AND supplier_id=? AND purchase_status IN ('received','completed')");
            $c->execute([$storeId, $id]);
            if ((int)$c->fetchColumn() > 0) { http_response_code(409); echo json_encode(['ok'=>false,'message'=>'Nhà cung cấp đã có đơn nhập. Không thể xóa.']); exit; }
            $q = $pdo->prepare('DELETE FROM suppliers WHERE store_id=? AND supplier_id=?');
            $q->execute([$storeId, $id]);
            echo json_encode(['ok'=>true,'message'=>'Đã xóa nhà cung cấp.']); exit;
        }
        http_response_code(422); echo json_encode(['ok'=>false,'message'=>'Thao tác không hỗ trợ.']); exit;
    } catch (Throwable $e) {
        error_log('suppliers: '.$e->getMessage());
        http_response_code(500); echo json_encode(['ok'=>false,'message'=>'Không thể lưu nhà cung cấp.']); exit;
    }
}

$q = $pdo->prepare(
    "SELECT s.supplier_id AS id, s.supplier_name AS name, s.phone, s.email, s.address,
            COALESCE(st.orders,0) AS orders, COALESCE(st.total,0) AS total, st.last
     FROM suppliers s
     LEFT JOIN (
        SELECT supplier_id, COUNT(*) AS orders, SUM(total_amount) AS total, MAX(DATE(purchase_date)) AS last
        FROM purchase_orders
        WHERE store_id=? AND purchase_status IN ('received','completed')
        GROUP BY supplier_id
     ) st ON st.supplier_id = s.supplier_id
     WHERE s.store_id=?
     ORDER BY s.supplier_name"
);
$q->execute([$storeId, $storeId]);
$suppliers = [];
foreach ($q as $row) {
    $suppliers[] = [
        'id' => (int)$row['id'],
        'name' => (string)$row['name'],
        'phone' => (string)($row['phone'] ?? ''),
        'email' => (string)($row['email'] ?? ''),
        'address' => (string)($row['address'] ?? ''),
        'orders' => (int)$row['orders'],
        'total' => (int)round((float)$row['total']),
        'last' => (string)($row['last'] ?? ''),
    ];
}
$supplierCsrf = sales_csrf_token();
?>

<!DOCTYPE html>
<html lang="<?=sales_locale()?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">
    <title><?=ui('Quản lý nhà cung cấp','Suppliers')?> | SALES AI</title>

    <link rel="stylesheet" href="assets/css/style.css">

    <style>
        /* ===== THỐNG KÊ ===== */
        .supplier-stats {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 18px;
            margin-bottom: 22px;
        }

        .supplier-stat {
            background: #fff;
            border: 1px solid #e2e8f0;
            border-radius: 14px;
            padding: 20px;
            display: flex;
            align-items: center;
            gap: 14px;
        }

        .supplier-stat-icon {
            width: 48px;
            height: 48px;
            flex-shrink: 0;
            border-radius: 12px;
            background: #eff6ff;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 23px;
        }

        .supplier-stat small {
            display: block;
            color: #64748b;
            font-size: 12px;
            margin-bottom: 8px;
        }

        .supplier-stat strong {
            font-size: 23px;
            color: #172b4d;
        }

        /* ===== KHUNG DANH SÁCH ===== */
        .supplier-panel {
            background: #fff;
            border: 1px solid #e2e8f0;
            border-radius: 15px;
            padding: 22px;
            margin-bottom: 22px;
        }

        .supplier-panel-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 15px;
            margin-bottom: 20px;
        }

        .supplier-panel-head h3 {
            margin: 0 0 6px;
            font-size: 16px;
        }

        .supplier-panel-head p {
            margin: 0;
            font-size: 12px;
            color: #64748b;
        }

        .supplier-btn {
            border: 1px solid #dbe3ef;
            border-radius: 8px;
            padding: 10px 14px;
            background: #fff;
            color: #334155;
            font-size: 12px;
            cursor: pointer;
        }

        .supplier-btn.primary {
            background: #2563eb;
            color: white;
            border-color: #2563eb;
        }

        .supplier-btn.danger {
            color: #dc2626;
        }

        .supplier-toolbar {
            display: flex;
            gap: 12px;
            margin-bottom: 18px;
            flex-wrap: wrap;
        }

        .supplier-toolbar input,
        .supplier-toolbar select {
            padding: 11px 13px;
            border: 1px solid #dbe3ef;
            border-radius: 9px;
            background: #fff;
            font-size: 13px;
        }

        .supplier-toolbar input {
            flex: 1;
            min-width: 200px;
        }

        .supplier-table-wrap {
            width: 100%;
            overflow-x: auto;
        }

        .supplier-table {
            width: 100%;
            min-width: 850px;
            border-collapse: collapse;
        }

        .supplier-table th {
            padding: 15px 12px;
            text-align: left;
            background: #f8fafc;
            color: #64748b;
            font-size: 12px;
            font-weight: 600;
        }

        .supplier-table td {
            padding: 15px 12px;
            border-bottom: 1px solid #edf2f7;
            color: #334155;
            font-size: 12px;
        }

        .supplier-table tbody tr:hover {
            background: #f8fbff;
        }

        .supplier-name {
            font-weight: 600;
            color: #172b4d;
        }

        .supplier-badge {
            display: inline-block;
            padding: 6px 10px;
            border-radius: 7px;
            font-size: 11px;
            font-weight: 600;
        }

        .supplier-badge.active {
            background: #dcfce7;
            color: #15803d;
        }

        .supplier-badge.empty {
            background: #f1f5f9;
            color: #64748b;
        }

        .supplier-actions {
            display: flex;
            gap: 6px;
        }

        .supplier-action {
            border: 1px solid #dbe3ef;
            border-radius: 7px;
            background: white;
            color: #2563eb;
            padding: 7px 10px;
            cursor: pointer;
            font-size: 11px;
        }

        .supplier-action.delete {
            color: #dc2626;
        }

        .supplier-note {
            margin-top: 18px;
            padding: 13px;
            background: #fffbeb;
            border: 1px solid #fde68a;
            border-radius: 9px;
            color: #92400e;
            font-size: 12px;
            line-height: 1.6;
        }

        /* ===== POPUP ===== */
        .supplier-overlay {
            display: none;
            position: fixed;
            inset: 0;
            z-index: 3000;
            background: rgba(15, 23, 42, .6);
            align-items: center;
            justify-content: center;
            padding: 20px;
        }

        .supplier-overlay.show {
            display: flex;
        }

        .supplier-modal {
            width: 100%;
            max-width: 650px;
            max-height: 90vh;
            overflow-y: auto;
            background: #fff;
            border-radius: 16px;
            padding: 25px;
        }

        .supplier-modal-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 15px;
            margin-bottom: 22px;
        }

        .supplier-modal-head h3 {
            margin: 0;
            font-size: 19px;
        }

        .supplier-close {
            width: 35px;
            height: 35px;
            border: 0;
            border-radius: 8px;
            background: #f1f5f9;
            font-size: 22px;
            cursor: pointer;
        }

        .supplier-form-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 16px;
        }

        .supplier-field {
            display: flex;
            flex-direction: column;
            gap: 8px;
        }

        .supplier-field.full {
            grid-column: 1 / -1;
        }

        .supplier-field label {
            font-size: 12px;
            font-weight: 600;
        }

        .supplier-field input,
        .supplier-field textarea {
            width: 100%;
            padding: 12px;
            border: 1px solid #dbe3ef;
            border-radius: 8px;
            font: inherit;
            font-size: 13px;
        }

        .supplier-modal-footer {
            display: flex;
            justify-content: flex-end;
            gap: 10px;
            margin-top: 23px;
        }

        .supplier-detail-line {
            padding: 12px 0;
            border-bottom: 1px solid #edf2f7;
            font-size: 13px;
        }

        .supplier-detail-line span {
            display: block;
            color: #64748b;
            font-size: 11px;
            margin-bottom: 6px;
        }

        .supplier-detail-line strong {
            color: #172b4d;
        }

        .supplier-empty {
            text-align: center;
            padding: 25px;
            color: #64748b;
            font-size: 13px;
        }

        @media (max-width: 1100px) {
            .supplier-stats {
                grid-template-columns: repeat(2, 1fr);
            }
        }

        @media (max-width: 650px) {
            .supplier-stats,
            .supplier-form-grid {
                grid-template-columns: 1fr;
            }

            .supplier-field.full {
                grid-column: auto;
            }

            .supplier-panel {
                padding: 16px;
            }

            .supplier-panel-head {
                align-items: flex-start;
                flex-direction: column;
            }
        }
    
/* Dark mode: legacy page-specific surfaces and text. */
body[data-sales-theme=dark] .supplier-stat{background:#1d293b;border:1px solid #526781;}
body[data-sales-theme=dark] .supplier-stat-icon{background:#1d293b;}
body[data-sales-theme=dark] .supplier-stat small{color:#dbe5f2;}
body[data-sales-theme=dark] .supplier-stat strong{color:#f1f5f9;}
body[data-sales-theme=dark] .supplier-panel{background:#1d293b;border:1px solid #526781;}
body[data-sales-theme=dark] .supplier-panel-head p{color:#dbe5f2;}
body[data-sales-theme=dark] .supplier-btn{border:1px solid #526781;background:#1d293b;color:#f1f5f9;}
body[data-sales-theme=dark] .supplier-btn.danger{color:#ffadb8;}
body[data-sales-theme=dark] .supplier-toolbar input,body[data-sales-theme=dark] .supplier-toolbar select{border:1px solid #526781;background:#1d293b;}
body[data-sales-theme=dark] .supplier-table th{background:#1d293b;color:#dbe5f2;}
body[data-sales-theme=dark] .supplier-table td{border-bottom:1px solid #526781;color:#f1f5f9;}
body[data-sales-theme=dark] .supplier-table tbody tr:hover{background:#1d293b;}
body[data-sales-theme=dark] .supplier-name{color:#f1f5f9;}
body[data-sales-theme=dark] .supplier-badge.active{background:#153a32;color:#9ac8ff;}
body[data-sales-theme=dark] .supplier-badge.empty{background:#1d293b;color:#dbe5f2;}
body[data-sales-theme=dark] .supplier-action{border:1px solid #526781;color:#9ac8ff;}
body[data-sales-theme=dark] .supplier-action.delete{color:#ffadb8;}
body[data-sales-theme=dark] .supplier-note{background:#203552;border:1px solid #526781;color:#ffd29a;}
body[data-sales-theme=dark] .supplier-modal{background:#1d293b;}
body[data-sales-theme=dark] .supplier-close{background:#1d293b;}
body[data-sales-theme=dark] .supplier-field input,body[data-sales-theme=dark] .supplier-field textarea{border:1px solid #526781;}
body[data-sales-theme=dark] .supplier-detail-line{border-bottom:1px solid #526781;}
body[data-sales-theme=dark] .supplier-detail-line span{color:#dbe5f2;}
body[data-sales-theme=dark] .supplier-detail-line strong{color:#f1f5f9;}
body[data-sales-theme=dark] .supplier-empty{color:#dbe5f2;}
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
                    <h2>Quản lý nhà cung cấp</h2>
                    <p>
                        Theo dõi thông tin nhà cung cấp
                        và lịch sử nhập hàng.
                    </p>
                </div>
            </div>

            <!-- Các thẻ thống kê -->
            <div class="supplier-stats">

                <div class="supplier-stat">
                    <div class="supplier-stat-icon">🏢</div>
                    <div>
                        <small>Tổng nhà cung cấp</small>
                        <strong id="totalSuppliers">0</strong>
                    </div>
                </div>

                <div class="supplier-stat">
                    <div class="supplier-stat-icon">🤝</div>
                    <div>
                        <small>Đã có giao dịch</small>
                        <strong id="activeSuppliers">0</strong>
                    </div>
                </div>

                <div class="supplier-stat">
                    <div class="supplier-stat-icon">📦</div>
                    <div>
                        <small>Tổng đơn nhập</small>
                        <strong id="totalPurchaseOrders">0</strong>
                    </div>
                </div>

                <div class="supplier-stat">
                    <div class="supplier-stat-icon">💰</div>
                    <div>
                        <small>Giá trị nhập</small>
                        <strong id="totalPurchaseValue">0 đ</strong>
                    </div>
                </div>

            </div>

            <!-- Danh sách nhà cung cấp -->
            <section class="supplier-panel">

                <div class="supplier-panel-head">
                    <div>
                        <h3>Danh sách nhà cung cấp</h3>
                        <p>
                            Thêm, chỉnh sửa, tìm kiếm và xem
                            thông tin nhà cung cấp.
                        </p>
                    </div>

                    <button
                        type="button"
                        class="supplier-btn primary"
                        id="addSupplierBtn"
                    >
                        + Thêm nhà cung cấp
                    </button>
                </div>

                <div class="supplier-toolbar">
                    <input
                        type="search"
                        id="supplierSearch"
                        placeholder="Tìm tên, điện thoại, email..."
                    >

                    <select id="supplierFilter">
                        <option value="all">Tất cả</option>
                        <option value="active">Đã có giao dịch</option>
                        <option value="empty">Chưa có giao dịch</option>
                    </select>
                </div>

                <div class="supplier-table-wrap">
                    <table class="supplier-table">
                        <thead>
                            <tr>
                                <th>Mã NCC</th>
                                <th>Tên nhà cung cấp</th>
                                <th>Điện thoại</th>
                                <th>Email</th>
                                <th>Số đơn nhập</th>
                                <th>Giá trị nhập</th>
                                <th>Trạng thái giao dịch</th>
                                <th>Thao tác</th>
                            </tr>
                        </thead>

                        <tbody id="supplierTableBody"></tbody>
                    </table>
                </div>

                <div class="supplier-note">
                    Số đơn nhập và giá trị nhập được tính từ phiếu nhập đã hoàn tất của cửa hàng hiện tại.
                </div>

            </section>

        </div>

        <?php include 'includes/footer.php'; ?>

    </main>
</div>

<!-- Popup thêm / chỉnh sửa -->
<div class="supplier-overlay" id="supplierModal">
    <div class="supplier-modal"
         role="dialog"
         aria-modal="true"
         aria-labelledby="supplierModalTitle">

        <div class="supplier-modal-head">
            <h3 id="supplierModalTitle">Thêm nhà cung cấp</h3>

            <button type="button"
                    class="supplier-close"
                    id="closeSupplierModal"
                    aria-label="Đóng">×</button>
        </div>

        <form id="supplierForm">
            <div class="supplier-form-grid">

                <div class="supplier-field full">
                    <label for="supplierName">
                        Tên nhà cung cấp *
                    </label>
                    <input id="supplierName"
                           maxlength="150"
                           required>
                </div>

                <div class="supplier-field">
                    <label for="supplierPhone">
                        Số điện thoại
                    </label>
                    <input id="supplierPhone"
                           type="tel"
                           maxlength="20">
                </div>

                <div class="supplier-field">
                    <label for="supplierEmail">
                        Email
                    </label>
                    <input id="supplierEmail"
                           type="email"
                           maxlength="150">
                </div>

                <div class="supplier-field full">
                    <label for="supplierAddress">
                        Địa chỉ
                    </label>
                    <textarea id="supplierAddress"
                              rows="3"></textarea>
                </div>
            </div>

            <div class="supplier-modal-footer">
                <button type="button"
                        class="supplier-btn"
                        id="cancelSupplierBtn">
                    Hủy
                </button>

                <button type="submit"
                        class="supplier-btn primary">
                    Lưu thông tin
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Popup chi tiết -->
<div class="supplier-overlay" id="supplierDetailModal">
    <div class="supplier-modal"
         role="dialog"
         aria-modal="true"
         aria-labelledby="supplierDetailTitle">

        <div class="supplier-modal-head">
            <h3 id="supplierDetailTitle">
                Chi tiết nhà cung cấp
            </h3>

            <button type="button"
                    class="supplier-close"
                    id="closeSupplierDetail"
                    aria-label="Đóng">×</button>
        </div>

        <div id="supplierDetailContent"></div>

        <div class="supplier-modal-footer">
            <button type="button"
                    class="supplier-btn"
                    id="detailCloseBtn">
                Đóng
            </button>
        </div>
    </div>
</div>

<script src="assets/js/main.js"></script>

<script>
// =====================================================
// DỮ LIỆU MẪU
// =====================================================

const supplierCsrf = <?= json_encode($supplierCsrf) ?>;
let suppliers = <?= json_encode(
    $suppliers,
    JSON_UNESCAPED_UNICODE |
    JSON_HEX_TAG |
    JSON_HEX_AMP |
    JSON_HEX_APOS |
    JSON_HEX_QUOT
) ?>;

let editingSupplierId = null;

// =====================================================
// HÀM HỖ TRỢ
// =====================================================

// Định dạng tiền Việt Nam.
function supplierMoney(value) {
    return window.SalesMoney ? SalesMoney.formatWithUnit(value) : (new Intl.NumberFormat("vi-VN").format(value) + " đ");
}

// Định dạng ngày yyyy-mm-dd sang dd/mm/yyyy.
function supplierDate(value) {
    if (!value) return "Chưa có";

    const parts = value.split("-");
    return parts.length === 3
        ? parts[2] + "/" + parts[1] + "/" + parts[0]
        : value;
}

// Tạo phần tử và đặt nội dung văn bản an toàn.
function supplierElement(tag, value, className = "") {
    const element = document.createElement(tag);

    element.textContent = String(value ?? "");

    if (className) {
        element.className = className;
    }

    return element;
}

// =====================================================
// THỐNG KÊ
// =====================================================

function renderSupplierStats() {

    const active = suppliers.filter(function (item) {
        return item.orders > 0;
    }).length;

    const totalOrders = suppliers.reduce(function (sum, item) {
        return sum + item.orders;
    }, 0);

    const totalValue = suppliers.reduce(function (sum, item) {
        return sum + item.total;
    }, 0);

    document.getElementById("totalSuppliers").textContent =
        suppliers.length;

    document.getElementById("activeSuppliers").textContent =
        active;

    document.getElementById("totalPurchaseOrders").textContent =
        totalOrders;

    document.getElementById("totalPurchaseValue").textContent =
        supplierMoney(totalValue);
}

// =====================================================
// DANH SÁCH NHÀ CUNG CẤP
// =====================================================

function renderSupplierTable() {

    const search = document.getElementById(
        "supplierSearch"
    ).value.trim().toLocaleLowerCase("vi");

    const filter = document.getElementById(
        "supplierFilter"
    ).value;

    const tbody = document.getElementById(
        "supplierTableBody"
    );

    tbody.replaceChildren();

    const filtered = suppliers.filter(function (supplier) {

        const text = [
            supplier.name,
            supplier.phone,
            supplier.email
        ].join(" ").toLocaleLowerCase("vi");

        const matchesSearch = text.includes(search);

        const matchesFilter =
            filter === "all" ||
            (filter === "active" && supplier.orders > 0) ||
            (filter === "empty" && supplier.orders === 0);

        return matchesSearch && matchesFilter;
    });

    if (filtered.length === 0) {

        const row = document.createElement("tr");
        const cell = supplierElement(
            "td",
            "Không tìm thấy nhà cung cấp phù hợp.",
            "supplier-empty"
        );

        cell.colSpan = 8;
        row.appendChild(cell);
        tbody.appendChild(row);
        return;
    }

    filtered.forEach(function (supplier) {

        const row = document.createElement("tr");

        row.appendChild(
            supplierElement(
                "td",
                "NCC" + String(supplier.id).padStart(3, "0")
            )
        );

        row.appendChild(
            supplierElement("td", supplier.name, "supplier-name")
        );

        row.appendChild(
            supplierElement("td", supplier.phone || "Chưa có")
        );

        row.appendChild(
            supplierElement("td", supplier.email || "Chưa có")
        );

        row.appendChild(
            supplierElement("td", supplier.orders)
        );

        row.appendChild(
            supplierElement("td", supplierMoney(supplier.total))
        );

        const statusCell = document.createElement("td");

        const hasOrders = supplier.orders > 0;

        statusCell.appendChild(
            supplierElement(
                "span",
                hasOrders ? "Đã có giao dịch" : "Chưa giao dịch",
                "supplier-badge " + (hasOrders ? "active" : "empty")
            )
        );

        row.appendChild(statusCell);

        const actionCell = document.createElement("td");
        const actions = supplierElement(
            "div", "", "supplier-actions"
        );

        const viewBtn = supplierElement(
            "button", "Xem", "supplier-action"
        );

        viewBtn.type = "button";
        viewBtn.addEventListener("click", function () {
            openSupplierDetail(supplier.id);
        });

        const editBtn = supplierElement(
            "button", "Sửa", "supplier-action"
        );

        editBtn.type = "button";
        editBtn.addEventListener("click", function () {
            openSupplierForm(supplier.id);
        });

        const deleteBtn = supplierElement(
            "button", "Xóa", "supplier-action delete"
        );

        deleteBtn.type = "button";
        deleteBtn.addEventListener("click", function () {
            deleteSupplier(supplier.id);
        });

        actions.append(viewBtn, editBtn, deleteBtn);
        actionCell.appendChild(actions);
        row.appendChild(actionCell);

        tbody.appendChild(row);
    });
}

// =====================================================
// THÊM / CHỈNH SỬA
// =====================================================

const supplierModal = document.getElementById("supplierModal");
const supplierForm = document.getElementById("supplierForm");

function openSupplierForm(id = null) {

    editingSupplierId = id;
    supplierForm.reset();

    const supplier = suppliers.find(function (item) {
        return item.id === id;
    });

    document.getElementById("supplierModalTitle").textContent =
        supplier ? "Chỉnh sửa nhà cung cấp" : "Thêm nhà cung cấp";

    if (supplier) {

        document.getElementById("supplierName").value =
            supplier.name;

        document.getElementById("supplierPhone").value =
            supplier.phone;

        document.getElementById("supplierEmail").value =
            supplier.email;

        document.getElementById("supplierAddress").value =
            supplier.address;
    }

    supplierModal.classList.add("show");
    document.getElementById("supplierName").focus();
}

function closeSupplierForm() {
    supplierModal.classList.remove("show");
}

document.getElementById("addSupplierBtn")
    .addEventListener("click", function () {
        openSupplierForm();
    });

document.getElementById("closeSupplierModal")
    .addEventListener("click", closeSupplierForm);

document.getElementById("cancelSupplierBtn")
    .addEventListener("click", closeSupplierForm);

supplierForm.addEventListener("submit", function (event) {

    event.preventDefault();

    const name = document.getElementById(
        "supplierName"
    ).value.trim();

    const phone = document.getElementById(
        "supplierPhone"
    ).value.trim();

    const emailInput = document.getElementById("supplierEmail");
    const email = emailInput.value.trim();

    const address = document.getElementById(
        "supplierAddress"
    ).value.trim();

    if (!name) {
        SalesUI.notify("Vui lòng nhập tên nhà cung cấp.");
        return;
    }

    if (email && !emailInput.checkValidity()) {
        SalesUI.notify("Email không đúng định dạng.");
        return;
    }

    const existing = suppliers.find(function (item) {
        return item.id === editingSupplierId;
    });

    const body = new URLSearchParams();
    body.set("csrf", supplierCsrf);
    body.set("action", "save");
    if (existing) body.set("id", String(existing.id));
    body.set("name", name);
    body.set("phone", phone);
    body.set("email", email);
    body.set("address", address);
    fetch("suppliers.php", {method: "POST", body})
        .then(function (r) { return r.json().then(function (j) { return {ok: r.ok, j}; }); })
        .then(function (res) {
            if (!res.ok || !res.j.ok) throw new Error(res.j.message || "Không thể lưu.");
            if (existing) {
                existing.name = name;
                existing.phone = phone;
                existing.email = email;
                existing.address = address;
            } else {
                suppliers.push({
                    id: Number(res.j.id),
                    name: name,
                    phone: phone,
                    email: email,
                    address: address,
                    orders: 0,
                    total: 0,
                    last: ""
                });
            }
            closeSupplierForm();
            renderSuppliers();
            SalesUI.notify(res.j.message);
        })
        .catch(function (err) {
            SalesUI.notify(err.message || "Không thể lưu nhà cung cấp.");
        });
});

// =====================================================
// XÓA NHÀ CUNG CẤP DEMO
// =====================================================

async function deleteSupplier(id) {

    const supplier = suppliers.find(function (item) {
        return item.id === id;
    });

    if (!supplier) return;

    // Không cho xóa nếu nhà cung cấp đã có đơn nhập.
    // Quy tắc này giúp mô phỏng bảo toàn dữ liệu liên quan.
    if (supplier.orders > 0) {

        SalesUI.notify(
            "Nhà cung cấp đã có đơn nhập.\n" +
            "Không thể xóa vì cần giữ lịch sử giao dịch."
        );

        return;
    }

    if (!(await SalesUI.confirm(
        "Bạn có chắc muốn xóa nhà cung cấp " +
        supplier.name + "?"
    ))) {
        return;
    }

    const body = new URLSearchParams();
    body.set("csrf", supplierCsrf);
    body.set("action", "delete");
    body.set("id", String(id));
    try {
        const r = await fetch("suppliers.php", {method: "POST", body});
        const j = await r.json();
        if (!r.ok || !j.ok) throw new Error(j.message || "Không thể xóa.");
        suppliers = suppliers.filter(function (item) {
            return item.id !== id;
        });
        renderSuppliers();
        SalesUI.notify(j.message);
    } catch (err) {
        SalesUI.notify(err.message || "Không thể xóa nhà cung cấp.");
    }
}

// =====================================================
// XEM CHI TIẾT
// =====================================================

const supplierDetailModal = document.getElementById(
    "supplierDetailModal"
);

function supplierDetailLine(container, label, value) {

    const line = supplierElement(
        "div", "", "supplier-detail-line"
    );

    line.appendChild(supplierElement("span", label));
    line.appendChild(supplierElement("strong", value));

    container.appendChild(line);
}

function openSupplierDetail(id) {

    const supplier = suppliers.find(function (item) {
        return item.id === id;
    });

    if (!supplier) return;

    const container = document.getElementById(
        "supplierDetailContent"
    );

    container.replaceChildren();

    supplierDetailLine(container, "Tên nhà cung cấp", supplier.name);
    supplierDetailLine(container, "Điện thoại", supplier.phone || "Chưa có");
    supplierDetailLine(container, "Email", supplier.email || "Chưa có");
    supplierDetailLine(container, "Địa chỉ", supplier.address || "Chưa có");

    supplierDetailLine(
        container,
        "Số đơn nhập",
        supplier.orders
    );

    supplierDetailLine(
        container,
        "Tổng giá trị nhập",
        supplierMoney(supplier.total)
    );

    supplierDetailLine(
        container,
        "Lần nhập gần nhất",
        supplierDate(supplier.last)
    );

    supplierDetailModal.classList.add("show");
}

function closeSupplierDetail() {
    supplierDetailModal.classList.remove("show");
}

document.getElementById("closeSupplierDetail")
    .addEventListener("click", closeSupplierDetail);

document.getElementById("detailCloseBtn")
    .addEventListener("click", closeSupplierDetail);


// =====================================================
// KHỞI TẠO GIAO DIỆN
// =====================================================

function renderSuppliers() {
    renderSupplierStats();
    renderSupplierTable();
}

document.getElementById("supplierSearch")
    .addEventListener("input", renderSupplierTable);

document.getElementById("supplierFilter")
    .addEventListener("change", renderSupplierTable);

renderSuppliers();
</script>

</body>
</html>
