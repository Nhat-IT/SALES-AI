<?php
require_once __DIR__ . '/includes/permissions.php';
require_once __DIR__ . '/includes/product_images.php';
require_login();
// Dữ liệu thực: mọi sản phẩm và khách hàng đều thuộc cửa hàng trong phiên.
$storeId=sales_store_id();if(!$storeId||!in_array(sales_role(),['store_admin','manager','employee'],true)){http_response_code(403);exit('Không có quyền bán hàng.');}
$pdo=sales_db();
$salesBankStmt=$pdo->prepare('SELECT bank_bin,account_number,account_holder,transfer_note FROM store_payment_settings WHERE store_id=? LIMIT 1');
$salesBankStmt->execute([$storeId]);$salesPaymentBank=$salesBankStmt->fetch()?:null;
$itemsQ=$pdo->prepare("SELECT p.product_id AS id,p.product_name AS name,p.barcode AS barcode,c.category_name AS category,p.selling_price AS price,p.stock_quantity AS stock,p.unit,p.item_type,p.recipe_enabled,p.recipe_data,p.image_path FROM products p JOIN categories c ON c.category_id=p.category_id AND c.store_id=p.store_id WHERE p.store_id=? AND p.status=1 AND c.status=1 AND (p.item_type IN ('goods','prepared') OR (p.item_type IN ('ingredient','topping','packaging') AND p.selling_price>0)) ORDER BY p.product_name LIMIT 2000");
$itemsQ->execute([$storeId]);$products=[];foreach($itemsQ as $r){$r['id']=(int)$r['id'];$r['price']=(int)round((float)$r['price']);$r['stock']=(int)$r['stock'];$r['unit']=trim((string)($r['unit']??''));$r['recipe_enabled']=(int)($r['recipe_enabled']??0);$r['recipe_data']=$r['recipe_data']!==null?(json_decode((string)$r['recipe_data'],true)?:null):null;$r['image']=v611_product_image_src($r['image_path']??'',$storeId);unset($r['image_path']);$products[]=$r;}
$cashierName=(string)($_SESSION['full_name']??$_SESSION['username']??'Thu ngân');
?>
<!DOCTYPE html>
<html lang="<?=sales_locale()?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?=ui('Bán hàng','Sales')?> | SALES AI</title>
<link rel="stylesheet" href="assets/css/style.css">

<style>
.sales-layout {
    display:grid;
    grid-template-columns:minmax(0,1.6fr) minmax(330px,1fr);
    gap:20px;
    align-items:start;
}
.sale-card {
    background:#fff;
    border:1px solid #e2e8f0;
    border-radius:15px;
    padding:20px;
    margin-bottom:20px;
}
.sale-heading {
    display:flex;
    justify-content:space-between;
    align-items:center;
    gap:12px;
    margin-bottom:17px;
}
.sale-heading h3 {margin:0;font-size:16px;color:#172b4d}
.sale-heading small {color:#64748b}
.sale-search {
    width:100%;
    border:1px solid #dbe3ef;
    border-radius:9px;
    padding:12px;
    font:inherit;
    margin-bottom:13px;
}
.sale-categories {
    display:flex;
    flex-wrap:wrap;
    gap:8px;
    margin-bottom:18px;
}
.sale-category {
    border:1px solid #dbe3ef;
    border-radius:8px;
    background:white;
    color:#475569;
    padding:9px 12px;
    cursor:pointer;
    font-size:12px;
}
.sale-category.active {
    background:#2563eb;
    color:white;
    border-color:#2563eb;
}
.sale-title-row {
    display:flex;
    align-items:center;
    justify-content:space-between;
    gap:12px;
    flex-wrap:wrap;
}
.sale-title-row h2 {margin:0}
.sale-history-btn {text-decoration:none;white-space:nowrap}
.sale-products {
    display:grid;
    grid-template-columns:repeat(3,minmax(0,1fr));
    gap:13px;
    max-height:calc(4 * 158px + 3 * 13px);
    overflow-y:auto;
    overflow-x:hidden;
    padding-right:4px;
}
.sale-product {
    border:1px solid #e2e8f0;
    background:#fff;
    border-radius:12px;
    padding:16px 10px;
    text-align:center;
    cursor:pointer;
    min-width:0;
}
.sale-product:hover {
    border-color:#2563eb;
    background:#f8fbff;
}
.sale-product:disabled {
    opacity:.5;
    cursor:not-allowed;
}
.sale-product-icon {
    font-size:31px;
    background:#eff6ff;
    border-radius:12px;
    padding:13px;
    width:62px;
    margin:0 auto 12px;
}
.sale-product strong {
    display:block;
    font-size:12px;
    min-height:32px;
    overflow-wrap:anywhere;
}
.sale-product-price {
    color:#2563eb;
    font-weight:700;
    margin:9px 0;
    font-size:14px;
}
.sale-product-stock {
    font-size:11px;
    color:#64748b;
}
.sale-field {margin-bottom:15px}
.sale-field label {
    display:block;
    margin-bottom:7px;
    font-size:12px;
    font-weight:600;
}
.sale-field select,
.sale-field input {
    width:100%;
    padding:11px;
    border:1px solid #dbe3ef;
    border-radius:8px;
    background:#fff;
    font:inherit;
    font-size:13px;
}
.sale-cart-row {
    display:grid;
    grid-template-columns:minmax(0,1fr) auto;
    gap:12px;
    border-bottom:1px solid #edf2f7;
    padding:14px 0;
}
.sale-cart-row strong {
    display:block;
    font-size:12px;
    margin-bottom:6px;
}
.sale-cart-row small {color:#64748b}
.sale-variant-editor{margin-top:8px;padding:10px;border:1px solid #dbe3ef;border-radius:8px;background:transparent}
.sale-variant-editor .sale-field{margin-bottom:10px}
.sale-variant-editor .sale-choice-list{display:grid;gap:6px}
.sale-variant-editor .sale-choice-row{display:grid;grid-template-columns:minmax(0,1fr) 44px;align-items:center;min-height:44px;margin:0;padding:6px 4px;border:1px solid transparent;border-radius:8px;cursor:pointer;transition:border-color .15s ease}
.sale-variant-editor .sale-choice-row:hover{border-color:#dbe3ef}
.sale-variant-editor .sale-choice-row:has(input:checked){border-color:#cbd5e1}
.sale-variant-editor .sale-choice-text{display:flex;align-items:baseline;gap:8px;min-width:0;line-height:1.4}
.sale-variant-editor .sale-choice-name{min-width:0;overflow-wrap:anywhere}
.sale-variant-editor .sale-choice-price{flex:0 0 auto;color:#64748b;font-size:12px;white-space:nowrap}
.sale-variant-editor .sale-choice-row input[type=checkbox]{width:24px;height:24px;min-width:24px;margin:0 auto;accent-color:#2563eb;cursor:pointer}
.sale-cart-item-actions{display:flex;align-items:center;justify-content:flex-end;gap:12px;margin-top:9px}
.sale-cart-item-actions .sale-remove{min-width:34px;min-height:32px;padding:6px 8px}
.sale-variant-editor .sale-modal-actions{margin-top:10px}
@media(max-width:520px){
    .sale-variant-editor .sale-choice-row{grid-template-columns:minmax(0,1fr) 44px;min-height:48px;padding:7px 2px}
    .sale-variant-editor .sale-choice-text{gap:6px}
}
.sale-qty {
    display:flex;
    align-items:center;
    gap:8px;
    margin-top:9px;
}
.sale-qty button {
    width:27px;
    height:27px;
    border:1px solid #dbe3ef;
    border-radius:6px;
    background:#fff;
    cursor:pointer;
}
.sale-remove {
    border:0;
    background:transparent;
    color:#dc2626;
    cursor:pointer;
    font-size:12px;
}
.sale-cart-empty {
    text-align:center;
    padding:30px 10px;
    color:#94a3b8;
    font-size:13px;
}
.sale-total-row {
    display:flex;
    justify-content:space-between;
    gap:12px;
    padding:11px 0;
    font-size:13px;
}
.sale-total-row.final {
    border-top:1px solid #e2e8f0;
    margin-top:8px;
    padding-top:18px;
    font-weight:700;
    font-size:18px;
    color:#2563eb;
}
.sale-btn {
    padding:12px 15px;
    border-radius:9px;
    border:1px solid #dbe3ef;
    background:#fff;
    cursor:pointer;
    font:inherit;
    font-size:13px;
    font-weight:600;
}
.sale-btn.primary {
    background:#2563eb;
    border-color:#2563eb;
    color:#fff;
}
.sale-btn:disabled {opacity:.5;cursor:not-allowed}
.sale-actions {display:flex;gap:10px;margin-top:18px}
.sale-actions .sale-btn {flex:1}
/* AI suggestions are compact to preserve the existing POS layout. */
.ai-sale-suggestions{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px}
.ai-sale-suggestion{min-width:0;text-align:left;border:1px solid #cbd5e1;border-radius:10px;padding:12px;background:#f8fbff;color:#0f172a;cursor:pointer}
.ai-sale-suggestion:hover{border-color:#2563eb;background:#eff6ff}
.ai-sale-suggestion strong{display:block;font-size:13px;overflow-wrap:anywhere}
.ai-sale-suggestion .ai-sale-reason{display:block;font-size:11px;color:#475569;margin-top:5px;line-height:1.5}
.ai-sale-suggestion .ai-sale-price{display:block;color:#1d4ed8;font-weight:bold;margin-top:6px}
.ai-sale-caption{margin:12px 0 0;font-size:11px;line-height:1.5;color:#64748b}
body[data-sales-theme="dark"] .ai-sale-suggestion{background:#20324a;color:#f1f5f9;border-color:#526781}
body[data-sales-theme="dark"] .ai-sale-reason,body[data-sales-theme="dark"] .ai-sale-caption{color:#cbd5e1}
body[data-sales-theme="dark"] .ai-sale-price{color:#93c5fd}
@media(max-width:560px){.ai-sale-suggestions{grid-template-columns:1fr}}
.sale-notice {
    background:#fffbeb;
    color:#92400e;
    border:1px solid #fde68a;
    border-radius:9px;
    padding:13px;
    font-size:12px;
    line-height:1.6;
}
.sale-modal-overlay {
    display:none;
    position:fixed;
    inset:0;
    z-index:4000;
    background:rgba(15,23,42,.65);
    padding:20px;
    align-items:center;
    justify-content:center;
}
.sale-modal-overlay.show {display:flex}
.sale-modal {
    width:100%;
    max-width:540px;
    max-height:90vh;
    overflow:auto;
    background:white;
    border-radius:16px;
    padding:25px;
}
.barcode-scan-stage{position:relative;width:100%;background:#0f172a;border-radius:12px;overflow:hidden;margin-bottom:8px}
.barcode-scan-stage video{display:block;width:100%;max-height:55vh;background:#0f172a}
.barcode-scan-frame{position:absolute;left:8%;right:8%;top:32%;bottom:32%;border:2px solid #22c55e;border-radius:8px;box-shadow:0 0 0 9999px rgba(15,23,42,.35);pointer-events:none}
.sale-modal h3 {margin:0 0 18px}
.sale-customer-tools{display:grid;grid-template-columns:minmax(0,1fr) auto;gap:8px;margin-top:9px}
.sale-customer-tools input{min-width:0;width:100%;padding:10px;border:1px solid #dbe3ef;border-radius:8px;font:inherit;font-size:13px}
.sale-customer-tools .sale-btn{white-space:nowrap}
.sale-modal .sale-field input{width:100%;padding:11px;border:1px solid #dbe3ef;border-radius:8px;font:inherit;font-size:13px}
@media(max-width:520px){.sale-customer-tools{grid-template-columns:1fr}.sale-customer-tools .sale-btn{width:100%}}
.sale-receipt-line {
    display:flex;
    justify-content:space-between;
    gap:12px;
    padding:10px 0;
    border-bottom:1px solid #edf2f7;
    font-size:12px;
}
.sale-receipt-line span:last-child {text-align:right}
.sale-receipt-total {
    font-size:18px;
    font-weight:700;
    color:#2563eb;
}
.sale-modal-actions {
    display:flex;
    gap:10px;
    justify-content:flex-end;
    margin-top:20px;
}
@media(max-width:1100px) {
    .sales-layout {grid-template-columns:1fr}
}
@media(max-width:650px) {
    .sale-products {grid-template-columns:repeat(2,minmax(0,1fr))}
    .sale-card {padding:15px}
}
@media print {
    body * {visibility:hidden!important}
    #receiptModal,#receiptModal * {visibility:visible!important}
    #receiptModal {
        display:block!important;
        position:absolute!important;
        inset:0!important;
        background:white!important;
        padding:0!important;
    }
    #receiptModal .sale-modal {
        max-width:none;
        max-height:none;
        box-shadow:none;
    }
    .sale-modal-actions {display:none!important}
}

/* Dark mode: legacy page-specific surfaces and text. */
body[data-sales-theme=dark] .sale-card{background:#1d293b;border:1px solid #526781;}
body[data-sales-theme=dark] .sale-heading h3{color:#f1f5f9;}
body[data-sales-theme=dark] .sale-heading small{color:#dbe5f2;}
body[data-sales-theme=dark] .sale-search{border:1px solid #526781;}
body[data-sales-theme=dark] .sale-category{border:1px solid #526781;color:#f1f5f9;}
body[data-sales-theme=dark] .sale-product{border:1px solid #526781;background:#1d293b;}
body[data-sales-theme=dark] .sale-product:hover{background:#1d293b;}
body[data-sales-theme=dark] .sale-product-icon{background:#1d293b;}
body[data-sales-theme=dark] .sale-product-price{color:#9ac8ff;}
body[data-sales-theme=dark] .sale-product-stock{color:#dbe5f2;}
body[data-sales-theme=dark] .sale-field select,body[data-sales-theme=dark] .sale-field input{border:1px solid #526781;background:#1d293b;}
body[data-sales-theme=dark] .sale-cart-row{border-bottom:1px solid #526781;}
body[data-sales-theme=dark] .sale-cart-row small{color:#dbe5f2;}
body[data-sales-theme=dark] .sale-qty button{border:1px solid #526781;background:#1d293b;}
body[data-sales-theme=dark] .sale-remove{color:#ffadb8;}
body[data-sales-theme=dark] .sale-cart-empty{color:#dbe5f2;}
body[data-sales-theme=dark] .sale-total-row.final{border-top:1px solid #526781;color:#9ac8ff;}
body[data-sales-theme=dark] .sale-btn{border:1px solid #526781;background:#1d293b;}
body[data-sales-theme=dark] .sale-notice{background:#203552;color:#ffd29a;border:1px solid #526781;}
body[data-sales-theme=dark] .sale-receipt-line{border-bottom:1px solid #526781;}
body[data-sales-theme=dark] .sale-receipt-total{color:#9ac8ff;}
 .sale-vietqr-panel{display:grid;justify-items:center;gap:10px;margin:14px 0;padding:18px;border-radius:14px;background:#eff6ff;border:1px solid #bdd1ed;text-align:center}
 .sale-vietqr-panel[hidden]{display:none}.sale-vietqr-panel img{max-width:100%;height:auto;background:#fff;padding:8px;border-radius:12px}
 .sale-vietqr-panel p{font-size:12px;line-height:1.6;color:#475569;margin:0}
 body[data-sales-theme=dark] .sale-vietqr-panel{background:#223a55;color:#fff;border-color:#6282a4}
 body[data-sales-theme=dark] .sale-vietqr-panel p{color:#e6effa}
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
                    <div class="sale-title-row">
                    <h2>Bán hàng</h2>
                    <a href="sales_history.php" class="sale-btn sale-history-btn">📜 Xem hóa đơn đã bán / In lại</a>
                    </div>
                    <p>Tạo hóa đơn, thanh toán và theo dõi đơn hàng.</p>
                </div>
            </div>

            <div class="sales-layout">
                <!-- Bên trái: sản phẩm -->
                <div>
                    <section class="sale-card">
                        <div class="sale-heading">
                            <h3>Danh sách sản phẩm</h3>
                            <small id="productCount"></small>
                        </div>

                        <div class="sale-scan-tools" style="display:flex;gap:8px;align-items:center;margin-bottom:12px">
                          <input id="saleSearch" class="sale-search" style="margin:0;flex:1" type="search" placeholder="Tìm tên hoặc quét mã vạch bằng máy quét..." autocomplete="off">
                          <button type="button" class="sale-btn" id="clearSaleSearch" aria-label="Xóa tìm kiếm">×</button>
                          <button type="button" class="sale-btn" id="openBarcodeCamera">📷 Quét mã</button>
                        </div>
                        <p id="barcodeScanStatus" class="sale-result-meta" role="status" aria-live="polite" style="margin:0 0 10px"></p>

                        <div class="sale-categories"
                             id="saleCategories"></div>

                        <div class="sale-products"
                             id="saleProducts"></div>
                    </section>
                    <section class="sale-card" id="aiRecommendSection" aria-label="Gợi ý sản phẩm AI">
                      <div class="sale-heading"><div><h3>✦ Gợi ý sản phẩm thông minh</h3>
                        <small>Dựa trên lịch sử mua của khách và xu hướng bán của cửa hàng</small></div></div>
                      <div id="aiRecommendList" class="ai-sale-suggestions" aria-live="polite">Đang phân tích lịch sử mua hàng...</div>
                      
                    </section>

                    
                </div>

                <!-- Bên phải: đơn hàng -->
                <div>
                    <section class="sale-card">
                        <div class="sale-heading">
                            <h3>Thông tin đơn hàng</h3>
                            
                        </div>

                        <div class="sale-field">
                            <label for="saleCustomerSearch">Khách hàng</label>
                            <select id="saleCustomer" hidden>
                                <option value="">Khách vãng lai</option>
                            </select>
                            <div class="sale-customer-tools">
                                <input id="saleCustomerSearch" type="search" placeholder="Tìm khách theo tên hoặc số điện thoại..." aria-label="Tìm khách hàng" autocomplete="off">
                                <button class="sale-btn" type="button" id="clearSaleCustomer">Khách vãng lai</button>
                                <button class="sale-btn" type="button" id="quickAddCustomerBtn">＋ Thêm nhanh khách hàng</button>
                            </div>
                        </div>

                        <div class="sale-field">
                            <label>Nhân viên bán hàng</label>
                            <input value="<?=sales_escape($cashierName)?>" disabled>
                        </div>
                    </section>

                    <section class="sale-card">
                        <div class="sale-heading">
                            <h3>Giỏ hàng</h3>
                            <small id="cartCount">0 sản phẩm</small>
                        </div>

                        <div id="saleCart"></div>
                    </section>

                    <section class="sale-card">
                        <div class="sale-heading">
                            <h3>Thanh toán</h3>
                        </div>

                        <div class="sale-total-row">
                            <span>Tạm tính</span>
                            <strong id="subtotal">0 đ</strong>
                        </div>

                        <div class="sale-field">
                            <label for="saleDiscount">
                                Giảm giá (%)
                            </label>
                            <input
                                id="saleDiscount"
                                type="number"
                                min="0"
                                max="100"
                                step="1"
                                inputmode="numeric"
                                value="0"
                            >
                            <small id="saleDiscountHint" class="sale-result-meta">0 đ</small>
                        </div>

                        <div class="sale-total-row final">
                            <span>Tổng thanh toán</span>
                            <span id="grandTotal">0 đ</span>
                        </div>

                        <div class="sale-field">
                            <label for="paymentMethod">
                                Phương thức thanh toán
                            </label>
                            <select id="paymentMethod">
                                <option value="cash">Tiền mặt</option>
                                <option value="transfer">
                                    Chuyển khoản
                                </option>
                            </select>
                        </div>

                        <div id="saleVietQrPanel" class="sale-vietqr-panel" hidden>
                          <strong>🏦 Quét mã QR để chuyển khoản</strong>
                          <p>Thông tin chuyển khoản từ Cài đặt cửa hàng. Chỉ xác nhận thanh toán sau khi kiểm tra tiền đã vào ngân hàng.</p>
                          <img id="saleVietQrImg" alt="VietQR chuyển khoản" width="220" height="220" referrerpolicy="no-referrer">
                          <p id="saleVietQrCaption"></p><label class="sale-transfer-verify" style="display:flex;gap:10px;align-items:flex-start;margin:12px 0"><input type="checkbox" id="saleTransferVerified" style="width:20px;height:20px;flex:0 0 20px"><span>Tôi đã đối chiếu giao dịch và xác nhận tiền đã vào tài khoản ngân hàng của cửa hàng.</span></label>
                        </div>

                        <div class="sale-field" id="cashPaymentField">
                            <label for="cashReceived">
                                Tiền khách đưa
                            </label>
                            <input
                                id="cashReceived"
                                type="text"
                                data-money="1"
                                inputmode="decimal"
                                value="0"
                            >
                        </div>

                        <div class="sale-total-row">
                            <span>Tiền thừa</span>
                            <strong id="changeAmount">0 đ</strong>
                        </div>

                        <div class="sale-actions">
                            <button class="sale-btn"
                                    type="button"
                                    id="clearCartBtn">
                                Xóa giỏ hàng
                            </button>
                            <button class="sale-btn primary"
                                    type="button"
                                    id="checkoutBtn">
                                Thanh toán
                            </button>
                        </div>
                    </section>
                </div>
            </div>
        </div>

        <div class="sale-modal-overlay" id="quickCustomerModal" role="dialog" aria-modal="true" aria-labelledby="quickCustomerTitle">
          <div class="sale-modal">
            <h3 id="quickCustomerTitle">Thêm nhanh khách hàng</h3>
            <p style="font-size:12px;color:#64748b;margin-top:-8px">Lưu khách hàng vào danh sách của cửa hàng và tự chọn cho đơn hàng hiện tại. Giỏ hàng sẽ được giữ nguyên.</p>
            <form id="quickCustomerForm" novalidate>
              <div class="sale-field"><label for="quickCustomerName">Tên khách hàng <span style="color:#dc2626">*</span></label><input id="quickCustomerName" name="customer_name" maxlength="100" required autocomplete="name"></div>
              <div class="sale-field"><label for="quickCustomerPhone">Số điện thoại</label><input id="quickCustomerPhone" name="phone" maxlength="15" inputmode="tel" autocomplete="tel" placeholder="Có thể để trống"></div>
              <div class="sale-field"><label for="quickCustomerEmail">Email</label><input id="quickCustomerEmail" name="email" type="email" maxlength="100" autocomplete="email" placeholder="Không bắt buộc"></div>
              <div class="sale-field"><label for="quickCustomerAddress">Địa chỉ</label><input id="quickCustomerAddress" name="address" maxlength="255" autocomplete="street-address" placeholder="Không bắt buộc"></div>
              <div id="quickCustomerMessage" class="sale-notice" hidden role="status"></div>
              <div class="sale-modal-actions"><button type="button" class="sale-btn" id="quickCustomerCancel">Hủy</button><button type="submit" class="sale-btn primary" id="quickCustomerSave">Lưu và chọn khách hàng</button></div>
            </form>
          </div>
        </div>

        <div class="sale-modal-overlay" id="barcodeCameraModal" role="dialog" aria-modal="true" aria-labelledby="barcodeCameraTitle">
          <div class="sale-modal"><div class="sale-modal-header"><h3 id="barcodeCameraTitle">Quét mã vạch sản phẩm</h3><button type="button" class="sale-btn" id="closeBarcodeCamera">Đóng</button></div>
            <div class="barcode-scan-stage">
              <video id="barcodeCameraVideo" playsinline muted></video>
              <div class="barcode-scan-frame" aria-hidden="true"></div>
            </div>
            <select id="saleCameraSelect" aria-label="Chọn camera" hidden></select>
            <label for="saleCameraResolution" style="display:block;margin-top:8px;font-size:12px;color:#64748b">Độ phân giải (thử tăng nếu mã nhỏ hoặc nghiêng)</label>
            <select id="saleCameraResolution" aria-label="Độ phân giải camera">
              <option value="1280">1280×720</option>
              <option value="1920">1920×1080</option>
              <option value="640">640×480</option>
            </select>
            <button type="button" class="sale-btn" id="saleCameraTorch" hidden aria-pressed="false">Đèn flash</button>
            <p id="barcodeCameraMessage" role="status" aria-live="polite">Đưa mã vạch Code 128 vào khung xanh (tem giấy hoặc ảnh trên điện thoại). Tăng độ sáng màn hình điện thoại, giữ mã nằm ngang. Cần HTTPS hoặc localhost.</p>
            <div class="sale-modal-actions"><button type="button" class="sale-btn" id="stopBarcodeCamera">Dừng camera</button></div>
          </div>
        </div>

        <?php include 'includes/footer.php'; ?>
    </main>
</div>

<script src="assets/js/main.js"></script>
<script src="assets/vendor/zxing/zxing-library-0.21.3.min.js"></script>
<script src="assets/js/barcode_scanner.js?v=20261217c"></script>
<script>
// Sản phẩm, khách hàng và tồn kho từ MySQL. Giá tiền sẽ được backend xác minh lại.
const saleProducts = <?= json_encode(
    $products,
    JSON_UNESCAPED_UNICODE |
    JSON_HEX_TAG |
    JSON_HEX_AMP |
    JSON_HEX_APOS |
    JSON_HEX_QUOT
) ?>;

const displayedSaleProducts = saleProducts.slice();
let barcodeSearchResult = null;

// Giỏ hàng lưu trong bộ nhớ trình duyệt.
let saleCart = [];
function normalizeVariantValue(value){
    if (Array.isArray(value)) return value.map(normalizeVariantValue).sort((a,b)=>JSON.stringify(a).localeCompare(JSON.stringify(b)));
    if (value && typeof value === 'object') return Object.keys(value).sort().reduce((result,key)=>{result[key]=normalizeVariantValue(value[key]);return result;},{});
    return value;
}
function variantKey(variant){return JSON.stringify(normalizeVariantValue(variant||null));}
function defaultVariant(product){
    const recipe=product.recipe_data||{},options={};
    Object.entries(recipe.options||{}).forEach(([code,data])=>{if(data.choices?.length)options[code]=String(data.choices[0].code);});
    return {size:recipe.base_size||Object.keys(recipe.sizes||{})[0]||'',options,toppings:[],substitutions:[],extras:[],removals:[],note:'',price_breakdown:{base:Number(product.price),size_delta:0,toppings:0,subs:0,unit_price:Number(product.price)}};
}
function recipeChoices(product){
    const recipe=product.recipe_data;if(!recipe)return null;
    const fields=[],deltaLabel=value=>Number(value)===0?' (Free)':' ('+(Number(value)>=0?'+':'')+money(Number(value))+')';
    if(Object.keys(recipe.sizes||{}).length)fields.push({label:'Kích thước',key:'size',kind:'select',options:Object.entries(recipe.sizes).map(([code,data])=>({value:code,label:code+deltaLabel(data.price_delta)}))});
    Object.entries(recipe.options||{}).forEach(([code,data])=>{const options=(data.choices||[]).map(c=>({value:String(c.code),label:String(c.label||c.code)+deltaLabel(c.price_delta)}));if(options.length)fields.push({label:code,key:'option:'+code,kind:'select',options});});
    [['toppings','Topping'],['extras_catalog','Nguyên liệu thêm']].forEach(([key,label])=>{const options=(recipe[key]||[]).map(line=>({value:String(line.product_id),label:String(line.label||line.name||('SP '+line.product_id))+deltaLabel(line.price)}));if(options.length)fields.push({label,key,kind:'multi',options});});
    if(Array.isArray(recipe.substitutions)&&recipe.substitutions.length)fields.push({label:'Thay thế nguyên liệu',key:'substitutions',kind:'substitution',options:recipe.substitutions.map(s=>({...s,fromId:Number(s.from?.product_id||s.from),toId:Number(s.to?.product_id||s.to),label:(s.label||('SP '+(s.from?.product_id||s.from)+' → SP '+(s.to?.product_id||s.to)))}))});
    return {fields};
}
function calculateVariantPrice(product,variant){const recipe=product.recipe_data||{},sizeDelta=Number(recipe.sizes?.[variant.size]?.price_delta||0);let optionDelta=0;Object.entries(variant.options||{}).forEach(([code,value])=>{const option=recipe.options?.[code],choice=option?.choices?.find(c=>String(c.code)===String(value));if(option?.affects_price&&choice)optionDelta+=Number(choice.price_delta||0);});const toppingDelta=(variant.toppings||[]).reduce((sum,id)=>sum+Number((recipe.toppings||[]).find(line=>Number(line.product_id)===Number(id))?.price||0),0);const extraDelta=(variant.extras||[]).reduce((sum,id)=>sum+Number((recipe.extras_catalog||[]).find(line=>Number(line.product_id)===Number(id))?.price||0),0);const unitPrice=Number(product.price)+sizeDelta+optionDelta+toppingDelta+extraDelta;variant.price_breakdown={base:Number(product.price),size_delta:sizeDelta,toppings:toppingDelta+extraDelta,subs:optionDelta,unit_price:unitPrice};return variant;}
function chooseVariant(product,previous=null){return new Promise(resolve=>{const config=recipeChoices(product);if(!config){SalesUI.notify('Công thức sản phẩm chưa hợp lệ hoặc chưa được tải.');resolve(null);return;}const variant=JSON.parse(JSON.stringify(previous||defaultVariant(product)));const overlay=document.createElement('div');overlay.className='sale-modal-overlay show';const modal=document.createElement('div');modal.className='sale-modal';modal.appendChild(el('h3',(previous?'Chỉnh sửa món: ':'Tùy chỉnh món: ')+product.name));config.fields.forEach(field=>{const wrap=el('div','','sale-field');wrap.appendChild(el('label',field.label));if(field.kind==='multi'){field.options.forEach(option=>{const label=document.createElement('label');label.style.display='block';const check=document.createElement('input');check.type='checkbox';check.value=option.value;const target=field.key==='toppings'?variant.toppings:variant.extras;check.checked=target.some(id=>String(id)===String(option.value));check.addEventListener('change',()=>{const value=Number(check.value),index=target.indexOf(value);if(check.checked&&index<0)target.push(value);if(!check.checked&&index>=0)target.splice(index,1);});label.append(check,document.createTextNode(' '+option.label));wrap.appendChild(label);});}else if(field.kind==='substitution'){const select=document.createElement('select');select.innerHTML='<option value="">Không thay thế</option>'+field.options.map((s,i)=>'<option value="'+i+'">'+String(s.label||('Thay thế '+(i+1)))+'</option>').join('');const current=variant.substitutions?.[0];if(current)select.value=String(field.options.findIndex(s=>Number(s.fromId)===Number(current.from)&&Number(s.toId)===Number(current.to)));select.addEventListener('change',()=>{variant.substitutions=[];if(select.value!==''){const s=field.options[Number(select.value)];variant.substitutions=[{from:s.fromId,to:s.toId}];}});wrap.appendChild(select);}else{const select=document.createElement('select');field.options.forEach(option=>{const o=document.createElement('option');o.value=option.value;o.textContent=option.label;select.appendChild(o);});const current=field.key==='size'?variant.size:variant.options[field.key.substring(7)];if(current!==undefined)select.value=current;select.addEventListener('change',()=>{if(field.key==='size')variant.size=select.value;else variant.options[field.key.substring(7)]=select.value;});wrap.appendChild(select);}modal.appendChild(wrap);});const noteWrap=el('div','','sale-field');noteWrap.appendChild(el('label','Ghi chú riêng cho món'));const note=document.createElement('textarea');note.rows=3;note.maxLength=500;note.style.cssText='width:100%;padding:11px;border:1px solid #dbe3ef;border-radius:8px;font:inherit';note.value=variant.note||'';noteWrap.appendChild(note);modal.appendChild(noteWrap);const actions=el('div','','sale-modal-actions');const cancel=el('button','Hủy','sale-btn');cancel.type='button';cancel.onclick=()=>{overlay.remove();resolve(null);};const ok=el('button','Xác nhận','sale-btn primary');ok.type='button';ok.onclick=()=>{variant.note=note.value.trim();calculateVariantPrice(product,variant);overlay.remove();resolve(variant);};actions.append(cancel,ok);modal.appendChild(actions);overlay.appendChild(modal);document.body.appendChild(overlay);});}
let activeCategory = "all";
let checkoutToken=Array.from(crypto.getRandomValues(new Uint8Array(16)),b=>b.toString(16).padStart(2,'0')).join('');
let checkoutPending=false;

const byId = id => document.getElementById(id);
const money = value => (window.SalesMoney ? SalesMoney.formatWithUnit(value) : (new Intl.NumberFormat("vi-VN").format(value) + " đ"));
function parseCashReceived() {
    const raw = byId("cashReceived").value;
    if (window.SalesMoney) return SalesMoney.parse(raw);
    const n = Number(String(raw).replace(/\./g, "").replace(",", "."));
    return Number.isFinite(n) ? n : NaN;
}

function el(tag, text = "", className = "") {
    const node = document.createElement(tag);
    node.textContent = String(text);
    if (className) node.className = className;
    return node;
}

function openQuickCustomerModal(){
  byId('quickCustomerMessage').hidden=true;
  byId('quickCustomerForm').reset();
  byId('quickCustomerModal').classList.add('show');
  byId('quickCustomerName').focus();
}
function closeQuickCustomerModal(){byId('quickCustomerModal').classList.remove('show');}
function setSaleCustomer(customer){
  const select=byId('saleCustomer');
  Array.from(select.options).forEach((option,index)=>{if(index>0)option.remove();});
  if(customer&&customer.id){
    const option=document.createElement('option');
    option.value=String(customer.id);
    option.textContent=customer.name+(customer.phone?' · '+customer.phone:'');
    select.appendChild(option);
    select.value=String(customer.id);
    byId('saleCustomerSearch').value=customer.name+(customer.phone?' · '+customer.phone:'');
    byId('saleCustomerHint').textContent='Đã chọn: '+customer.name+(customer.phone?' · '+customer.phone:'')+'. Giỏ hàng được giữ nguyên.';
  }else{
    select.value='';
    byId('saleCustomerSearch').value='';
    byId('saleCustomerHint').textContent='Chọn khách hàng cho hóa đơn.';
  }
  byId('saleCustomerResults').hidden=true;
  scheduleAiRecommendations();
}
function addCustomerOption(customer){setSaleCustomer(customer);}
let customerSearchTimer=null,customerSearchVersion=0;
function hideCustomerResults(){byId('saleCustomerResults').hidden=true;byId('saleCustomerResults').replaceChildren();}
async function searchSaleCustomers(){
  const term=(byId('saleCustomerSearch').value||'').trim();
  const version=++customerSearchVersion;
  const box=byId('saleCustomerResults');
  if(term.length<1){hideCustomerResults();return;}
  try{
    const response=await fetch('api/customer_search.php?q='+encodeURIComponent(term),{credentials:'same-origin',cache:'no-store'});
    const result=await response.json();
    if(version!==customerSearchVersion)return;
    if(!response.ok||!result.ok)throw new Error(result.message||'Không tìm được khách hàng.');
    box.replaceChildren();
    if(!result.customers.length){
      const empty=document.createElement('li');empty.style.padding='10px 12px';empty.textContent='Không có khách khớp trong cửa hàng này.';box.appendChild(empty);box.hidden=false;return;
    }
    result.customers.forEach(customer=>{
      const item=document.createElement('li');
      const button=document.createElement('button');button.type='button';button.className='sale-btn';button.style.width='100%';button.style.textAlign='left';
      button.textContent=customer.name+(customer.phone?' · '+customer.phone:'');
      button.addEventListener('click',()=>setSaleCustomer(customer));
      item.appendChild(button);box.appendChild(item);
    });
    box.hidden=false;
  }catch(err){
    if(version!==customerSearchVersion)return;
    box.replaceChildren();
    const empty=document.createElement('li');empty.style.padding='10px 12px';empty.textContent=err.message||'Không tìm được khách hàng.';box.appendChild(empty);box.hidden=false;
  }
}
async function saveQuickCustomer(event){
  event.preventDefault();
  const button=byId('quickCustomerSave');if(button.disabled)return;
  const name=byId('quickCustomerName').value.trim();
  if(!name){byId('quickCustomerName').focus();SalesUI.notify('Vui lòng nhập tên khách hàng.');return;}
  button.disabled=true;
  const message=byId('quickCustomerMessage');message.hidden=true;
  try{
    const response=await fetch('api/customer_quick_create.php',{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json'},body:JSON.stringify({csrf:<?=json_encode(sales_csrf_token())?>,customer_name:name,phone:byId('quickCustomerPhone').value.trim(),email:byId('quickCustomerEmail').value.trim(),address:byId('quickCustomerAddress').value.trim()})});
    const result=await response.json();
    if(!response.ok||!result.ok)throw new Error(result.message||'Không thể lưu khách hàng.');
    addCustomerOption(result.customer);
    closeQuickCustomerModal();
    SalesUI.notify(result.message||'Đã chọn khách hàng.');
  }catch(error){message.textContent=error.message||'Không thể lưu khách hàng.';message.hidden=false;}
  finally{button.disabled=false;}
}

function getProduct(id) {
    return saleProducts.find(p => p.id === id);
}

function cartQuantity(id) {
    return saleCart.filter(i => i.id === id).reduce((sum, item) => sum + item.quantity, 0);
}

// Hiển thị danh mục.
function renderCategories() {
    const holder = byId("saleCategories");
    holder.replaceChildren();

    const categories = [
        "Tất cả",
        ...new Set(displayedSaleProducts.map(p => p.category))
    ];

    categories.forEach((name, index) => {
        const key = index === 0 ? "all" : name;
        const button = el("button", name, "sale-category");
        button.type = "button";

        if (activeCategory === key) {
            button.classList.add("active");
        }

        button.addEventListener("click", () => {
            activeCategory = key;
            renderCategories();
            renderProducts();
        });

        holder.appendChild(button);
    });
}

// Hiển thị sản phẩm và tồn kho khả dụng.
function renderProducts() {
    const holder = byId("saleProducts");
    holder.replaceChildren();

    const search = byId("saleSearch").value
        .trim().toLocaleLowerCase("vi");

    const source = barcodeSearchResult && search === barcodeSearchResult.code.toLocaleLowerCase("vi")
        ? [barcodeSearchResult.product] : displayedSaleProducts;
    const filtered = source.filter(p => {
        const matchName = source !== displayedSaleProducts || (p.name + " " + (p.barcode || ""))
            .toLocaleLowerCase("vi").includes(search);

        const matchCategory = activeCategory === "all" ||
            p.category === activeCategory;

        return matchName && (source !== displayedSaleProducts || matchCategory);
    });

    byId("productCount").textContent =
        filtered.length + " sản phẩm";

    if (!filtered.length) {
        holder.appendChild(el(
            "p", "Không tìm thấy sản phẩm phù hợp."
        ));
        return;
    }

    filtered.forEach(product => {
        const button = el("button", "", "sale-product");
        button.type = "button";

        const available = product.recipe_enabled
            ? null
            : product.stock - cartQuantity(product.id);

        button.disabled = available !== null && available <= 0;

        const photo=document.createElement("img");photo.className="sale-product-photo";photo.src=product.image||"assets/img/product-placeholder.svg";photo.alt="";photo.width=72;photo.height=72;photo.loading="lazy";photo.onerror=function(){this.onerror=null;this.src="assets/img/product-placeholder.svg";};button.appendChild(photo);
        button.appendChild(el("strong", product.name));
        button.appendChild(
            el("div", money(product.price), "sale-product-price")
        );
        button.appendChild(el(
            "div",
            "Còn " + available + " sản phẩm",
            "sale-product-stock"
        ));

        button.addEventListener("click", () => {
            addToCart(product.id);
        });

        holder.appendChild(button);
    });
}

function newLineId(){return crypto.randomUUID ? crypto.randomUUID() : String(Date.now()) + Math.random();}
function cloneVariant(variant){return JSON.parse(JSON.stringify(variant));}

function addToCart(id) {
    const product = getProduct(id);
    if (!product) return;
    if (!product.recipe_enabled && cartQuantity(id) >= product.stock) {
        SalesUI.notify("Số lượng vượt quá tồn kho hiện tại.");
        return;
    }
    const variant = product.recipe_enabled ? calculateVariantPrice(product, defaultVariant(product)) : null;
    const key = variantKey(variant);
    const existing = saleCart.find(i => i.id === id && i.variantKey === key);
    if (existing) existing.quantity++;
    else saleCart.push({id, quantity:1, variant, variantKey:key, lineId:newLineId(), editing:Boolean(product.recipe_enabled), draft:variant ? cloneVariant(variant) : null, savedVariant:variant ? null : undefined});
    renderSale();
}

function editCartItem(lineId){
    const item=saleCart.find(i=>i.lineId===lineId),product=item&&getProduct(item.id);
    if(!item||!product||!product.recipe_enabled)return;
    item.editing=true;
    item.draft=cloneVariant(item.variant);
    item.savedVariant=cloneVariant(item.variant);
    renderSale();
}

function saveCartVariant(lineId){
    const item=saleCart.find(i=>i.lineId===lineId),product=item&&getProduct(item.id);
    if(!item||!product||!item.draft)return;
    const variant=calculateVariantPrice(product,item.draft),nextKey=variantKey(variant);
    const duplicate=saleCart.find(i=>i!==item&&i.id===item.id&&i.variantKey===nextKey);
    if(duplicate){duplicate.quantity+=item.quantity;saleCart=saleCart.filter(i=>i!==item);}
    else{item.variant=variant;item.variantKey=nextKey;item.editing=false;item.draft=null;item.savedVariant=cloneVariant(variant);}
    renderSale();
}

function cancelCartVariant(lineId){
    const item=saleCart.find(i=>i.lineId===lineId);
    if(!item)return;
    if(item.savedVariant){item.variant=cloneVariant(item.savedVariant);item.variantKey=variantKey(item.variant);item.editing=false;item.draft=null;}
    else saleCart=saleCart.filter(i=>i.lineId!==lineId);
    renderSale();
}

function renderVariantEditor(item,product){
    const holder=el('div','','sale-variant-editor');
    const variant=item.draft||item.variant, config=recipeChoices(product);
    if(!config){holder.appendChild(el('small','Không có cấu hình hợp lệ.'));return holder;}
    config.fields.forEach(field=>{
        const wrap=el('div','','sale-field');wrap.appendChild(el('label',field.label));
        if(field.kind==='multi'){
            const target=field.key==='toppings'?variant.toppings:variant.extras;
            const list=document.createElement('div');list.className='sale-choice-list';
            field.options.forEach(option=>{const label=document.createElement('label');label.className='sale-choice-row';const text=document.createElement('span');text.className='sale-choice-text';const name=document.createElement('span');name.className='sale-choice-name';name.textContent=option.label;const price=document.createElement('span');price.className='sale-choice-price';price.textContent=option.price?money(option.price):'';text.append(name,price);const check=document.createElement('input');check.type='checkbox';check.checked=target.some(value=>String(value)===String(option.value));check.addEventListener('change',()=>{const value=Number(option.value),index=target.indexOf(value);if(check.checked&&index<0)target.push(value);if(!check.checked&&index>=0)target.splice(index,1);});label.append(text,check);list.appendChild(label);});
            wrap.appendChild(list);
        }else if(field.kind==='substitution'){
            const select=document.createElement('select');select.appendChild(new Option('Không thay thế',''));field.options.forEach((option,index)=>select.appendChild(new Option(option.label,index)));const current=variant.substitutions?.[0];if(current)select.value=String(field.options.findIndex(option=>Number(option.fromId)===Number(current.from)&&Number(option.toId)===Number(current.to)));select.addEventListener('change',()=>{variant.substitutions=[];if(select.value!==''){const option=field.options[Number(select.value)];variant.substitutions=[{from:option.fromId,to:option.toId}];}});wrap.appendChild(select);
        }else{
            const select=document.createElement('select');field.options.forEach(option=>select.appendChild(new Option(option.label,option.value)));const current=field.key==='size'?variant.size:variant.options[field.key.substring(7)];if(current!==undefined)select.value=current;select.addEventListener('change',()=>{if(field.key==='size')variant.size=select.value;else variant.options[field.key.substring(7)]=select.value;});wrap.appendChild(select);
        }
        holder.appendChild(wrap);
    });
    const actions=el('div','','sale-modal-actions');const cancel=el('button','Hủy','sale-btn');cancel.type='button';cancel.onclick=()=>cancelCartVariant(item.lineId);const save=el('button','Lưu','sale-btn primary');save.type='button';save.onclick=()=>saveCartVariant(item.lineId);actions.append(cancel,save);holder.appendChild(actions);return holder;
}

function changeQuantity(lineId, delta) {
    const item = saleCart.find(i => i.lineId === lineId);
    const product = item ? getProduct(item.id) : null;

    if (!item || !product) return;

    const next = item.quantity + delta;

    if (next <= 0) {
        saleCart = saleCart.filter(i => i.lineId !== lineId);
    } else if (product.recipe_enabled || next <= product.stock) {
        item.quantity = next;
    } else {
        SalesUI.notify("Không đủ tồn kho hiện tại.");
        return;
    }

    renderSale();
}

function removeCartItem(lineId) {
    saleCart = saleCart.filter(i => i.lineId !== lineId);
    renderSale();
}

function variantDetails(product, variant){
    if(!variant)return [];
    const recipe=product.recipe_data||{},details=[];
    if(variant.size)details.push('Size '+variant.size);
    Object.entries(variant.options||{}).forEach(([code,value])=>{const choice=recipe.options?.[code]?.choices?.find(c=>String(c.code)===String(value));if(choice)details.push(code+': '+(choice.label||value));});
    [['toppings','Topping'],['extras','Thêm']].forEach(([key,label])=>{const catalog=key==='toppings'?(recipe.toppings||[]):(recipe.extras_catalog||[]);const names=(variant[key]||[]).map(id=>catalog.find(line=>Number(line.product_id)===Number(id))).filter(Boolean).map(line=>String(line.label||line.name||('SP '+line.product_id)));if(names.length)details.push(label+': '+names.join(', '));});
    if((variant.substitutions||[]).length)details.push('Có nguyên liệu thay thế');
    if((variant.removals||[]).length)details.push('Bỏ nguyên liệu');
    if(variant.note)details.push('Ghi chú: '+variant.note);
    return details;
}

window.salesPaymentBank = <?=json_encode($salesPaymentBank,JSON_UNESCAPED_UNICODE|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT)?>;
// Tính tổng tiền.
function getTotals() {
    const subtotal = saleCart.reduce((sum, item) => {
        const product = getProduct(item.id);
        const unitPrice = item.variant?.price_breakdown?.unit_price ?? product.price;
        return sum + Number(unitPrice) * item.quantity;
    }, 0);

    const rawPercent = Number(byId("saleDiscount").value);
    const percent = Number.isFinite(rawPercent)
        ? Math.min(100, Math.max(0, Math.floor(rawPercent)))
        : 0;
    const discount = Math.min(subtotal, Math.floor(subtotal * percent / 100));
    const total = Math.max(0, subtotal - discount);

    return {subtotal, discount, percent, total};
}

// Hiển thị giỏ hàng.
function renderCart() {
    const holder = byId("saleCart");
    holder.replaceChildren();

    const count = saleCart.reduce(
        (sum, item) => sum + item.quantity, 0
    );

    byId("cartCount").textContent = count + " sản phẩm";

    if (!saleCart.length) {
        holder.appendChild(el(
            "div",
            "Chưa có sản phẩm trong giỏ hàng.",
            "sale-cart-empty"
        ));
        return;
    }

    saleCart.forEach(item => {
        const product = getProduct(item.id);
        const row = el("div", "", "sale-cart-row");

        const info = el("div");
        const cartPhoto=document.createElement("img");cartPhoto.className="sale-cart-thumb";cartPhoto.src=product.image||"assets/img/product-placeholder.svg";cartPhoto.alt="";cartPhoto.width=40;cartPhoto.height=40;cartPhoto.loading="lazy";cartPhoto.onerror=function(){this.onerror=null;this.src="assets/img/product-placeholder.svg";};
        const nameWrap=el("div","","v611-product-name");nameWrap.appendChild(cartPhoto);nameWrap.appendChild(el("strong", product.name));info.appendChild(nameWrap);
        const unitLabel = (product.unit && String(product.unit).trim()) ? String(product.unit).trim() : "Chưa cập nhật";
        const unitPrice = Number(item.variant?.price_breakdown?.unit_price ?? product.price);
        info.appendChild(el("small", money(unitPrice) + " / " + unitLabel));
        if(item.editing){
            info.appendChild(renderVariantEditor(item,product));
        }else{
            variantDetails(product,item.variant).forEach(detail=>info.appendChild(el("small",detail)));
        }

        const qty = el("div", "", "sale-qty");

        const minus = el("button", "−");
        minus.type = "button";
        minus.addEventListener("click", () =>
            changeQuantity(item.lineId, -1)
        );

        const quantity = el("span", item.quantity);

        const plus = el("button", "+");
        plus.type = "button";
        plus.addEventListener("click", () =>
            changeQuantity(item.lineId, 1)
        );

        qty.append(minus, quantity, plus);
        info.appendChild(qty);

        const right = el("div");
        right.style.textAlign = "right";
        right.appendChild(el(
            "strong",
            money(unitPrice * item.quantity)
        ));

        const itemActions = el("div", "", "sale-cart-item-actions");
        if(item.variant && !item.editing){
            const edit=el("button","✎","sale-remove");edit.type="button";edit.title="Chỉnh sửa món";edit.setAttribute("aria-label","Chỉnh sửa món");edit.addEventListener("click",()=>editCartItem(item.lineId));itemActions.appendChild(edit);
        }
        const remove = el("button", "Xóa", "sale-remove");
        remove.type = "button";
        remove.addEventListener("click", () =>
            removeCartItem(item.lineId)
        );
        itemActions.appendChild(remove);
        right.appendChild(itemActions);

        row.append(info, right);
        holder.appendChild(row);
    });
}

function renderPayment() {
    const totals = getTotals();

    byId("subtotal").textContent = money(totals.subtotal);
    byId("grandTotal").textContent = money(totals.total);
    const hint = byId("saleDiscountHint");
    if (hint) hint.textContent = totals.percent + "% · " + money(totals.discount);

    const isCash = byId("paymentMethod").value === "cash";
    byId("cashPaymentField").style.display =
        isCash ? "" : "none";

    const received = parseCashReceived();
    const change = isCash && Number.isFinite(received)
        ? Math.max(0, received - totals.total)
        : 0;

    byId("changeAmount").textContent = money(change);
    // QR hiển thị số tiền dự tính; thanh toán thật phải được thu ngân đối chiếu.
    const bank=window.salesPaymentBank;
    const qrPanel=byId('saleVietQrPanel');
    const showQr=!isCash&&bank&&/^\d{6}$/.test(bank.bank_bin)&&/^\d{6,19}$/.test(bank.account_number);
    qrPanel.hidden=isCash;
    if(!isCash && !showQr){
      byId('saleVietQrImg').hidden=true;
      byId('saleVietQrCaption').textContent='Chủ cửa hàng chưa thiết lập thông tin ngân hàng. Vào Cài đặt cửa hàng để bổ sung.';
    }
    if(showQr){
      byId('saleVietQrImg').hidden=false;
      const query=new URLSearchParams();
      if(totals.total>0)query.set('amount',String(Math.floor(totals.total)));
      if(bank.transfer_note)query.set('addInfo',bank.transfer_note.substring(0,25));
      query.set('accountName',bank.account_holder);
      byId('saleVietQrImg').src='https://img.vietqr.io/image/'+bank.bank_bin+'-'+bank.account_number+'-compact2.png?'+query.toString();
      byId('saleVietQrCaption').textContent=bank.account_holder+' · '+bank.account_number;
    }
    byId("checkoutBtn").disabled = saleCart.length === 0;
}

function renderSale() {
    renderProducts();
    renderCart();
    renderPayment();
    scheduleAiRecommendations();
}

async function checkout() {
    if (checkoutPending) return;
    if (saleCart.some(item => item.editing)) { SalesUI.notify('Hãy lưu hoặc hủy phần tùy chỉnh trước khi thanh toán.'); return; }
    if (!saleCart.length) { SalesUI.notify('Giỏ hàng đang trống.'); return; }
    const totals=getTotals();
    if(totals.percent<0||totals.percent>100){SalesUI.notify('Giảm giá phải từ 0% đến 100%.');return;}
    const method=byId('paymentMethod').value;
    const cashReceived=Math.floor(parseCashReceived());
    if(method==='cash'&&(!Number.isSafeInteger(cashReceived)||cashReceived<totals.total)){SalesUI.notify('Tiền khách đưa chưa đủ.');return;}
    if(method==='transfer'&&!byId('saleTransferVerified').checked){SalesUI.notify('Hãy kiểm tra tiền vào tài khoản ngân hàng và xác nhận trước khi tạo hóa đơn.');return;}
    checkoutPending=true;const button=byId('checkoutBtn');button.disabled=true;
    try {
        const payload={csrf:<?=json_encode(sales_csrf_token())?>,checkout_token:checkoutToken,items:saleCart.map(i=>({id:i.id,quantity:i.quantity,variant_data:i.variant||null})),discount_percent:totals.percent,customer_id:byId('saleCustomer').value?Number(byId('saleCustomer').value):null,payment_method:method,cash_received:method==='cash'?cashReceived:null,transfer_verified:method==='transfer'?byId('saleTransferVerified').checked:false};
        const response=await fetch('api/sales_checkout.php',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify(payload)});
        const result=await response.json();
        if(!response.ok||!result.ok)throw new Error(result.message||'Không thể tạo hóa đơn.');
        saleCart=[];checkoutToken=Array.from(crypto.getRandomValues(new Uint8Array(16)),b=>b.toString(16).padStart(2,'0')).join('');byId('saleDiscount').value='0';byId('cashReceived').value='0';byId('saleTransferVerified').checked=false;renderSale();
        window.location.assign(result.receipt_url);
    }catch(err){SalesUI.notify(err.message||'Không thể ghi hóa đơn.');checkoutPending=false;button.disabled=false;}
}

// Dữ liệu đề xuất luôn đến từ backend theo store_id; không bao giờ tin vào customer_id do trình duyệt gửi.
let aiRecommendTimer=null;
let aiRecommendVersion=0;
function scheduleAiRecommendations(){
  clearTimeout(aiRecommendTimer);
  const version=++aiRecommendVersion;
  aiRecommendTimer=setTimeout(async()=>{
    const box=byId('aiRecommendList');
    if(!box)return;
    const params=new URLSearchParams({customer_id:byId('saleCustomer').value,cart:saleCart.map(p=>p.id).join(',')});
    try{
      const response=await fetch('api/ai_recommend.php?'+params,{credentials:'same-origin',cache:'no-store'});
      const result=await response.json();
      if(version!==aiRecommendVersion)return;
      if(!response.ok||!result.ok)throw new Error(result.message||'Chưa có dữ liệu gợi ý.');
      box.replaceChildren();
      if(!result.items.length){box.textContent='Chưa có sản phẩm phù hợp.';return;}
      result.items.forEach(p=>{
        const button=document.createElement('button');button.type='button';button.className='ai-sale-suggestion';
        const recImg=document.createElement('img');recImg.src=p.image||'assets/img/product-placeholder.svg';recImg.alt='';recImg.width=40;recImg.height=40;recImg.loading='lazy';recImg.onerror=function(){this.onerror=null;this.src='assets/img/product-placeholder.svg';};
        const name=document.createElement('strong');name.textContent=p.name;
        const reason=document.createElement('span');reason.className='ai-sale-reason';reason.textContent=p.reason;
        const price=document.createElement('span');price.className='ai-sale-price';price.textContent=money(p.price);
        const recText=document.createElement('div');recText.append(name,reason,price);button.append(recImg,recText);
        button.addEventListener('click',()=>{addToCart(p.id);});box.append(button);
      });
    }catch(err){if(version===aiRecommendVersion)box.textContent='Gợi ý chưa khả dụng: '+(err.message||'Lỗi kết nối');}
  },220);
}
// Sự kiện.
byId('saleCustomer').addEventListener('change',scheduleAiRecommendations);
byId('saleCustomerSearch').addEventListener('input',()=>{clearTimeout(customerSearchTimer);customerSearchTimer=setTimeout(searchSaleCustomers,250);});
byId('clearSaleCustomer').addEventListener('click',()=>setSaleCustomer(null));
document.addEventListener('click',e=>{const box=byId('saleCustomerResults');if(box&&!box.contains(e.target)&&e.target!==byId('saleCustomerSearch'))hideCustomerResults();});
byId('quickAddCustomerBtn').addEventListener('click',openQuickCustomerModal);
byId('quickCustomerCancel').addEventListener('click',closeQuickCustomerModal);
byId('quickCustomerForm').addEventListener('submit',saveQuickCustomer);
byId("saleSearch").addEventListener("input", () => { barcodeSearchResult = null; renderProducts(); });
byId("clearSaleSearch").addEventListener("click", () => { byId("saleSearch").value = ""; barcodeSearchResult = null; byId("barcodeScanStatus").textContent = ""; renderProducts(); byId("saleSearch").focus(); });
// Tra cứu cả máy quét USB và camera trực tiếp trong cửa hàng hiện tại.
let saleLookupPending = false, saleCameraGeneration = 0, lastSaleScan = {code:'', at:0};
async function lookupSaleBarcode(raw, camera, generation) {
  const code = String(raw || '').trim();
  if (!code || saleLookupPending) return;
  const now = Date.now();
  if (code === lastSaleScan.code && now - lastSaleScan.at < 1400) return;
  saleLookupPending = true;
  const status = camera ? byId('barcodeCameraMessage') : byId('barcodeScanStatus');
  status.textContent = 'Đang tra cứu mã ' + code + '…';
  try {
    const response = await fetch('api/barcode_lookup.php?' + new URLSearchParams({mode:'sales', barcode:code}), {credentials:'same-origin', cache:'no-store'});
    const data = await response.json();
    if (camera && generation !== saleCameraGeneration) return;
    if (!response.ok || !data.ok) throw new Error(data.message || 'Không thể tra cứu mã vạch.');
    const product = data.product;
    lastSaleScan = {code, at: Date.now()};
    byId('saleSearch').value = code;
    if (!product) { barcodeSearchResult = null; renderProducts(); status.textContent = 'Không tìm thấy sản phẩm có mã: ' + code; byId('barcodeScanStatus').textContent = 'Không tìm thấy sản phẩm có mã: ' + code; return; }
    const existing = getProduct(product.id);
    if (existing) Object.assign(existing, product); else saleProducts.push(product);
    byId('saleSearch').value = code;
    barcodeSearchResult = {code, product: existing || product};
    renderProducts();
    if (product.stock <= cartQuantity(product.id)) { status.textContent = 'Đã nhận mã ' + code + ' nhưng sản phẩm không đủ tồn kho.'; byId('barcodeScanStatus').textContent = status.textContent; return; }
    addToCart(product.id);
    const okText = 'Đã quét: ' + product.name + ' · Đã thêm vào giỏ. Có thể quét tiếp.';
    byId('barcodeScanStatus').textContent = okText;
    if (camera) status.textContent = okText;
  } catch (error) {
    if (!camera || generation === saleCameraGeneration) status.textContent = error.message || 'Lỗi kết nối khi tra cứu mã vạch.';
  } finally { saleLookupPending = false; }
}
byId('saleSearch').addEventListener('keydown', e => {
  if (e.key === 'Enter') { e.preventDefault(); lookupSaleBarcode(e.currentTarget.value, false, 0); }
});
if (window.BarcodeScanner && BarcodeScanner.listenWedge) {
  BarcodeScanner.listenWedge({
    allowTarget: el => !el || el.id === 'saleSearch' || el === document.body || el === document.documentElement || el.tagName === 'BODY' || el.closest('#barcodeCameraModal'),
    onCode: code => lookupSaleBarcode(code, false, 0)
  });
}
const barcodeModal=byId('barcodeCameraModal'), barcodeVideo=byId('barcodeCameraVideo');
const barcodeScanner=BarcodeScanner.create({
  video:barcodeVideo, cameraSelect:byId('saleCameraSelect'), resolutionSelect:byId('saleCameraResolution'),
  formats:['code_128','ean_13','ean_8','upc_a','upc_e','qr_code'],
  torchButton:byId('saleCameraTorch'),
  onStatus:text=>{byId('barcodeCameraMessage').textContent=text;},
  onResult:code=>{ lookupSaleBarcode(code, true, saleCameraGeneration); return false; }
});
function stopBarcodeCamera(){saleCameraGeneration++;barcodeScanner.stop();barcodeModal.classList.remove('show');}
function startBarcodeCamera(){saleCameraGeneration++;barcodeModal.classList.add('show');byId('barcodeCameraMessage').textContent='Đang mở camera… Cho phép quyền camera nếu trình duyệt hỏi.';barcodeScanner.start();}
byId('openBarcodeCamera').addEventListener('click',startBarcodeCamera);
byId('closeBarcodeCamera').addEventListener('click',stopBarcodeCamera);
byId('stopBarcodeCamera').addEventListener('click',stopBarcodeCamera);
window.addEventListener('pagehide',stopBarcodeCamera);
byId("saleDiscount").addEventListener("input", () => {
    const n=Number(byId("saleDiscount").value);
    if(!Number.isFinite(n)) {byId("saleDiscount").value="0";}
    else if(n>100) byId("saleDiscount").value="100";
    else if(n<0) byId("saleDiscount").value="0";
    renderPayment();
});
byId("cashReceived").addEventListener("input", () => { requestAnimationFrame(renderPayment); });
byId("cashReceived").addEventListener("blur", renderPayment);
byId("cashReceived").addEventListener("change", renderPayment);
byId("paymentMethod").addEventListener("change", () => { byId('saleTransferVerified').checked=false;renderPayment(); });
let saleLeavingAllowed=false;
function allowSaleLeave(){saleLeavingAllowed=true;}
window.addEventListener('beforeunload',event=>{
    if(saleLeavingAllowed||checkoutPending||saleCart.length===0)return;
    event.preventDefault();event.returnValue='Bạn đang có đơn hàng chưa thanh toán. Nếu rời khỏi trang, thông tin đơn hàng hiện tại có thể bị mất.';
});
document.addEventListener('click',event=>{
    const link=event.target.closest('a[href]');
    if(!link||saleLeavingAllowed||checkoutPending||saleCart.length===0)return;
    const href=link.getAttribute('href')||'';
    if(!href||href.startsWith('#')||link.target==='_blank'||href.startsWith('javascript:'))return;
    event.preventDefault();
    SalesUI.confirm('Bạn đang có đơn hàng chưa thanh toán!\n\nNếu rời khỏi trang, thông tin đơn hàng hiện tại có thể bị mất. Bạn có chắc chắn muốn rời khỏi trang không?',{title:'Đơn hàng chưa thanh toán',confirmText:'Rời khỏi'}).then(ok=>{if(ok){allowSaleLeave();window.location.assign(link.href);}});
});

byId("clearCartBtn").addEventListener("click", async () => {
    if (!saleCart.length) return;

    if (await SalesUI.confirm("Xóa toàn bộ sản phẩm khỏi giỏ hàng?")) {
        saleCart = [];
        renderSale();
    }
});

byId("checkoutBtn").addEventListener("click", checkout);

renderCategories();
renderSale();
</script>
</body>
</html>
