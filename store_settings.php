<?php
require_once __DIR__ . '/includes/permissions.php';
require_roles(['store_admin']);
require_once __DIR__.'/includes/banks.php';

// Khởi tạo phiên trước khi xuất HTML.
$embedded=isset($_GET['embedded']) && $_GET['embedded']==='1';

// Đọc cấu hình thật của cửa hàng đang đăng nhập, không dùng dữ liệu demo.
$storeId=sales_store_id();
$pdo=sales_db();
$storeQuery=$pdo->prepare('SELECT store_name,contact_phone,contact_email,address,business_type FROM stores WHERE store_id=? LIMIT 1');
$storeQuery->execute([$storeId]);
$storeRow=$storeQuery->fetch();
if(!$storeRow){http_response_code(404);exit('Không tìm thấy cửa hàng.');}
$store=[
 'name'=>$storeRow['store_name'],
 'phone'=>(string)($storeRow['contact_phone']??''),
 'email'=>(string)($storeRow['contact_email']??''),
 'address'=>(string)($storeRow['address']??''),
 'business_type'=>(string)($storeRow['business_type']??'other'),
];
$bankQuery=$pdo->prepare('SELECT bank_bin,account_number,account_holder,transfer_note FROM store_payment_settings WHERE store_id=? LIMIT 1');
$bankQuery->execute([$storeId]);$bank=$bankQuery->fetch()?:['bank_bin'=>'','account_number'=>'','account_holder'=>'','transfer_note'=>''];
$requestQuery=$pdo->prepare("SELECT proposed_name,created_at FROM store_name_requests WHERE store_id=? AND status='pending' ORDER BY request_id DESC LIMIT 1");
$requestQuery->execute([$storeId]);$pendingStoreName=$requestQuery->fetch()?:null;
$banks=sales_banks();
$csrf=sales_csrf_token();
// Danh sách lĩnh vực kinh doanh và danh mục mẫu.
// Sau này sẽ dùng chung cấu hình với setup.php.
$businessTypes = [
    'coffee' => [
        'name' => 'Quán cà phê',
        'icon' => '☕',
        'categories' => [
            'Cà phê', 'Trà', 'Trà sữa',
            'Sinh tố', 'Nước ép', 'Bánh ngọt'
        ]
    ],
    'restaurant' => [
        'name' => 'Nhà hàng',
        'icon' => '🍽️',
        'categories' => [
            'Món khai vị', 'Món chính', 'Món ăn kèm',
            'Đồ uống', 'Tráng miệng', 'Combo'
        ]
    ],
    'eatery' => [
        'name' => 'Quán ăn',
        'icon' => '🍜',
        'categories' => [
            'Cơm', 'Bún và phở', 'Mì',
            'Món thêm', 'Đồ uống', 'Combo'
        ]
    ],
    'grocery' => [
        'name' => 'Tạp hóa',
        'icon' => '🛒',
        'categories' => [
            'Thực phẩm', 'Đồ uống', 'Bánh kẹo',
            'Đồ gia dụng', 'Hóa mỹ phẩm'
        ]
    ],
    'materials' => [
        'name' => 'Vật liệu xây dựng',
        'icon' => '🧱',
        'categories' => [
            'Xi măng', 'Sắt thép', 'Gạch',
            'Cát và đá', 'Sơn', 'Thiết bị xây dựng'
        ]
    ],
    'other' => [
        'name' => 'Lĩnh vực khác',
        'icon' => '🏪',
        'categories' => []
    ]
];

// Lĩnh vực mẫu đang được sử dụng.
$currentType = isset($businessTypes[$store['business_type']]) ? $store['business_type'] : 'other';
?>

<!DOCTYPE html>
<html lang="<?=sales_locale()?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title><?=ui('Cài đặt cửa hàng','Store settings')?> | SALES AI</title>

    <!-- CSS chung của hệ thống -->
    <link rel="stylesheet" href="assets/css/style.css">

    <!-- CSS riêng cho trang cài đặt -->
    <style>
        /* ==========================================
           GIAO DIỆN CÀI ĐẶT CỬA HÀNG
           ========================================== */

        .settings-layout {
            display: grid;
            grid-template-columns: minmax(0, 1.6fr) minmax(300px, 1fr);
            gap: 22px;
            align-items: start;
        }

        .settings-column {
            display: flex;
            flex-direction: column;
            gap: 22px;
            min-width: 0;
        }

        .settings-card {
            background: #fff;
            border: 1px solid #e2e8f0;
            border-radius: 15px;
            padding: 24px;
            box-shadow: 0 3px 14px rgba(15, 23, 42, .035);
        }

        .settings-card-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 15px;
            margin-bottom: 24px;
        }

        .settings-card-header h3 {
            font-size: 16px;
            margin-bottom: 6px;
        }

        .settings-card-header p {
            color: #64748b;
            font-size: 12px;
            line-height: 1.6;
        }

        /* Biểu tượng cửa hàng */
        .store-profile {
            display: flex;
            align-items: center;
            gap: 16px;
            margin-bottom: 24px;
            padding: 18px;
            background: #f0f6ff;
            border-radius: 12px;
        }

        .store-profile-icon {
            width: 56px;
            height: 56px;
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
            background: #dbeafe;
            border-radius: 14px;
            font-size: 28px;
        }

        .store-profile h3 {
            font-size: 18px;
            margin-bottom: 6px;
        }

        .store-profile p {
            color: #64748b;
            font-size: 12px;
        }

        /* Các ô nhập thông tin */
        .settings-form-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 18px;
        }

        .settings-field {
            display: flex;
            flex-direction: column;
            gap: 8px;
        }

        .settings-field.full {
            grid-column: 1 / -1;
        }

        .settings-field label {
            font-size: 12px;
            font-weight: 600;
        }

        .settings-field input,
        .settings-field textarea {
            width: 100%;
            padding: 12px 13px;
            border: 1px solid #dbe3ef;
            border-radius: 9px;
            outline: none;
            background: #fff;
            color: #1e293b;
            font-family: inherit;
            font-size: 13px;
        }

        .settings-field input:focus,
        .settings-field textarea:focus {
            border-color: #2563eb;
            box-shadow: 0 0 0 3px #dbeafe;
        }

        .settings-field input:disabled,
        .settings-field textarea:disabled {
            background: #f8fafc;
            color: #64748b;
        }

        .settings-actions {
            display: flex;
            justify-content: flex-end;
            gap: 10px;
            margin-top: 24px;
        }

        /* Lĩnh vực đang chọn */
        .business-current {
            display: flex;
            align-items: center;
            gap: 14px;
            padding: 16px;
            border: 1px solid #dbeafe;
            background: #eff6ff;
            border-radius: 12px;
        }

        .business-current-icon {
            width: 48px;
            height: 48px;
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
            border-radius: 11px;
            background: white;
            font-size: 26px;
        }

        .business-current-info {
            flex: 1;
        }

        .business-current-info small {
            display: block;
            margin-bottom: 5px;
            color: #64748b;
        }

        .business-current-info strong {
            font-size: 15px;
        }

        .business-note {
            margin-top: 15px;
            color: #64748b;
            font-size: 12px;
            line-height: 1.7;
        }

        /* Danh mục */
        .settings-category-list {
            display: flex;
            flex-wrap: wrap;
            gap: 9px;
        }

        .settings-category-tag {
            padding: 9px 12px;
            background: #eff6ff;
            color: #1d4ed8;
            border-radius: 8px;
            font-size: 12px;
        }

        .settings-empty {
            color: #64748b;
            font-size: 12px;
            line-height: 1.6;
        }

        /* Thông tin hệ thống */
        .system-info-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            padding: 14px 0;
            border-bottom: 1px solid #edf2f7;
            font-size: 12px;
        }

        .system-info-row:last-child {
            border-bottom: none;
        }

        .system-info-row span {
            color: #64748b;
        }

        .system-info-row strong {
            text-align: right;
        }

        /* Cảnh báo */
        .settings-warning {
            padding: 16px;
            border: 1px solid #fde68a;
            border-radius: 11px;
            background: #fffbeb;
            color: #92400e;
            font-size: 12px;
            line-height: 1.7;
        }

        .settings-warning strong {
            display: block;
            margin-bottom: 5px;
        }

        /* Popup thay đổi lĩnh vực */
        .business-modal-overlay {
            position: fixed;
            inset: 0;
            z-index: 2500;
            display: none;
            align-items: center;
            justify-content: center;
            padding: 20px;
            background: rgba(15, 23, 42, .6);
        }

        .business-modal-overlay.show {
            display: flex;
        }

        .business-modal {
            width: 100%;
            max-width: 760px;
            max-height: 90vh;
            overflow-y: auto;
            padding: 26px;
            background: #fff;
            border-radius: 16px;
            box-shadow: 0 20px 60px rgba(0, 0, 0, .18);
        }

        .business-modal-header {
            display: flex;
            justify-content: space-between;
            gap: 15px;
            margin-bottom: 22px;
        }

        .business-modal-header h3 {
            font-size: 20px;
            margin-bottom: 6px;
        }

        .business-modal-header p {
            font-size: 12px;
            color: #64748b;
        }

        .business-close {
            width: 35px;
            height: 35px;
            border: 0;
            border-radius: 8px;
            background: #f1f5f9;
            font-size: 23px;
        }

        .business-options {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 12px;
        }

        .business-option {
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 10px;
            padding: 20px 12px;
            border: 2px solid #e2e8f0;
            border-radius: 12px;
            background: #fff;
            font-size: 12px;
            font-weight: 600;
        }

        .business-option:hover {
            border-color: #93c5fd;
        }

        .business-option.selected {
            border-color: #2563eb;
            background: #eff6ff;
        }

        .business-option-icon {
            font-size: 28px;
        }

        .business-preview {
            margin-top: 22px;
            padding: 18px;
            background: #f8fafc;
            border-radius: 12px;
        }

        .business-preview h4 {
            font-size: 14px;
            margin-bottom: 14px;
        }

        .business-modal-footer {
            display: flex;
            justify-content: flex-end;
            gap: 10px;
            margin-top: 22px;
        }

        @media (max-width: 1100px) {
            .settings-layout {
                grid-template-columns: 1fr;
            }
        }

        @media (max-width: 650px) {
            .settings-form-grid,
            .business-options {
                grid-template-columns: 1fr;
            }

            .settings-field.full {
                grid-column: auto;
            }

            .settings-card {
                padding: 18px;
            }

            .settings-card-header {
                align-items: flex-start;
                flex-direction: column;
            }

            .business-modal {
                padding: 18px;
            }

            .settings-actions,
            .business-modal-footer {
                flex-wrap: wrap;
            }
        }
    
/* Dark mode: legacy page-specific surfaces and text. */
body[data-sales-theme=dark] .settings-card{background:#1d293b;border:1px solid #526781;}
body[data-sales-theme=dark] .settings-card-header p{color:#dbe5f2;}
body[data-sales-theme=dark] .store-profile{background:#1d293b;}
body[data-sales-theme=dark] .store-profile-icon{background:#203552;}
body[data-sales-theme=dark] .store-profile p{color:#dbe5f2;}
body[data-sales-theme=dark] .settings-field input,body[data-sales-theme=dark] .settings-field textarea{border:1px solid #526781;background:#1d293b;color:#f1f5f9;}
body[data-sales-theme=dark] .settings-field input:disabled,body[data-sales-theme=dark] .settings-field textarea:disabled{background:#1d293b;color:#dbe5f2;}
body[data-sales-theme=dark] .business-current{border:1px solid #526781;background:#1d293b;}
body[data-sales-theme=dark] .business-current-info small{color:#dbe5f2;}
body[data-sales-theme=dark] .business-note{color:#dbe5f2;}
body[data-sales-theme=dark] .settings-category-tag{background:#1d293b;color:#9ac8ff;}
body[data-sales-theme=dark] .settings-empty{color:#dbe5f2;}
body[data-sales-theme=dark] .system-info-row{border-bottom:1px solid #526781;}
body[data-sales-theme=dark] .system-info-row span{color:#dbe5f2;}
body[data-sales-theme=dark] .settings-warning{border:1px solid #526781;background:#203552;color:#ffd29a;}
body[data-sales-theme=dark] .business-modal{background:#1d293b;}
body[data-sales-theme=dark] .business-modal-header p{color:#dbe5f2;}
body[data-sales-theme=dark] .business-close{background:#1d293b;}
body[data-sales-theme=dark] .business-option{border:2px solid #526781;background:#1d293b;}
body[data-sales-theme=dark] .business-option:hover{border-color:#526781;}
body[data-sales-theme=dark] .business-option.selected{background:#1d293b;}
body[data-sales-theme=dark] .business-preview{background:#1d293b;}
    .sales-real-bank-card{border-color:#93b9e8!important}
    .sales-bank-form{display:grid;gap:14px}.sales-bank-form button{justify-self:start}
    .sales-bank-qr-box{margin-top:22px;padding:18px;background:#eff6ff;border:1px solid #bed6f2;border-radius:14px;display:grid;gap:12px}
    .sales-bank-qr-box h4{margin:0}.sales-bank-qr-box input{max-width:260px}
    .sales-bank-qr-preview{display:grid;justify-items:start;gap:9px}
    .sales-bank-qr-preview[hidden]{display:none}.sales-bank-qr-preview img{max-width:100%;height:auto;background:white;padding:8px;border-radius:12px}
    .sales-bank-warning{font-size:13px;line-height:1.6;color:#475569}.sales-bank-status{font-weight:700;min-height:22px}
    .sales-bank-suggest{list-style:none;margin:6px 0 0;padding:0;border:1px solid #dbe3ef;border-radius:8px;max-height:220px;overflow:auto;background:#fff}
    .sales-bank-suggest li{padding:8px 12px;cursor:pointer;font-size:13px}
    .sales-bank-suggest li:hover,.sales-bank-suggest li.active{background:#eff6ff}
    body[data-sales-theme=dark] .sales-bank-qr-box{background:#1f344d;color:#f1f5ff;border-color:#6483a1}
    body[data-sales-theme=dark] .sales-bank-warning{color:#e2e8f0}
    </style>
<link rel="stylesheet" href="assets/css/session_extras.css?v=20261122gd2font"></head>

<body data-sales-user="<?=(int)($_SESSION['user_id']??0)?>" class="<?= $embedded?'sales-embedded-settings':'' ?>">
<?php if(!$embedded): ?>
<div class="app-container">
    <?php include 'includes/sidebar.php'; ?>
    <main class="main-content">
        <?php include 'includes/header.php'; ?>
<?php endif; ?>
        <div class="page-content">

            <!-- Tiêu đề -->
            <div class="content-heading">
                <div>
                    <h2>Cài đặt cửa hàng</h2>
                    <p>
                        Quản lý thông tin và cấu hình kinh doanh
                        của cửa hàng.
                    </p>
                </div>
            </div>

            <div class="settings-layout">

                <!-- CỘT BÊN TRÁI -->
                <div class="settings-column">

                    <!-- Thông tin cửa hàng -->
                    <section class="settings-card">

                        <div class="settings-card-header">
                            <div>
                                <h3>Thông tin cửa hàng</h3>
                                <p>
                                    Thông tin hiển thị trong hệ thống
                                    quản lý bán hàng.
                                </p>
                            </div>

                            <button
                                type="button"
                                class="secondary-button"
                                id="editStoreBtn"
                            >
                                ✎ Chỉnh sửa
                            </button>
                        </div>

                        <div class="store-profile">

                            <div class="store-profile-icon">
                                🏪
                            </div>

                            <div>
                                <h3 id="storeProfileName">
                                    <?= htmlspecialchars($store['name']) ?>
                                </h3>

                                <p>Thông tin cửa hàng</p>
                            </div>

                        </div>

                        <form id="storeSettingsForm">

                            <div class="settings-form-grid">

                                <div class="settings-field full">
                                    <label for="storeName">
                                        Tên cửa hàng
                                    </label>

                                    <input
                                        id="storeName"
                                        type="text"
                                        maxlength="150"
                                        value="<?= htmlspecialchars($store['name'], ENT_QUOTES, 'UTF-8') ?>"
                                        required
                                        disabled
                                    >
                                </div>

                                <div class="settings-field full">
                                    <p class="sales-profile-muted" id="storeNamePending" role="status">
                                        <?php if($pendingStoreName):?><?=htmlspecialchars('Đang chờ Root Admin duyệt đổi tên thành "'.$pendingStoreName['proposed_name'].'" (gửi '.date('d/m/Y H:i',strtotime($pendingStoreName['created_at'])).').',ENT_QUOTES,'UTF-8')?><?php else:?>Đổi tên cửa hàng cần Root Admin phê duyệt. Thông tin liên hệ được lưu ngay.<?php endif;?>
                                    </p>
                                </div>
                                <div class="settings-field">
                                    <label for="storePhone">
                                        Số điện thoại
                                    </label>

                                    <input
                                        id="storePhone"
                                        type="tel"
                                        maxlength="20"
                                        value="<?= htmlspecialchars($store['phone'], ENT_QUOTES, 'UTF-8') ?>"
                                        disabled
                                    >
                                </div>

                                <div class="settings-field">
                                    <label for="storeEmail">
                                        Email
                                    </label>

                                    <input
                                        id="storeEmail"
                                        type="email"
                                        maxlength="150"
                                        value="<?= htmlspecialchars($store['email'], ENT_QUOTES, 'UTF-8') ?>"
                                        disabled
                                    >
                                </div>

                                <div class="settings-field full">
                                    <label for="storeAddress">
                                        Địa chỉ
                                    </label>

                                    <textarea
                                        id="storeAddress"
                                        rows="3"
                                        disabled
                                    ><?= htmlspecialchars($store['address'], ENT_QUOTES, 'UTF-8') ?></textarea>
                                </div>

                            </div>

                            <div
                                class="settings-actions"
                                id="storeActions"
                                style="display:none;"
                            >
                                <button
                                    type="button"
                                    class="secondary-button"
                                    id="cancelStoreBtn"
                                >
                                    Hủy
                                </button>

                                <button
                                    type="submit"
                                    class="primary-button"
                                >
                                    Lưu thay đổi
                                </button>
                            </div>

                        </form>

                    </section>

                    <!-- Thông tin tài khoản nhận chuyển khoản thực tế -->
                    <section class="settings-card sales-real-bank-card">
                      <div class="settings-card-header"><div><h3>🏦 Thông tin chuyển khoản & mã VietQR</h3><p>Cập nhật tài khoản thụ hưởng cho cửa hàng hiện tại. Mã QR sử dụng dữ liệu đã lưu.</p></div></div>
                      <form id="salesBankForm" class="sales-bank-form">
                        <div class="settings-form-grid">
                          <div class="settings-field full"><label for="salesBankSearch">Ngân hàng thụ hưởng</label>
                            <input id="salesBankSearch" type="search" autocomplete="off" placeholder="Tìm theo tên hoặc mã ngân hàng..." value="<?=htmlspecialchars(($bank['bank_bin']!=='' && isset($banks[$bank['bank_bin']])) ? $banks[$bank['bank_bin']] : (string)$bank['bank_bin'],ENT_QUOTES,'UTF-8')?>">
                            <input type="hidden" id="salesBankBin" name="bank_bin" value="<?=htmlspecialchars((string)$bank['bank_bin'],ENT_QUOTES,'UTF-8')?>" required>
                            <ul id="salesBankSuggest" class="sales-bank-suggest" hidden></ul>
                            <p id="salesBankHint" class="sales-profile-muted">Chọn ngân hàng từ danh sách VietQR. Có thể gõ tên hoặc mã BIN.</p>
                          </div>
                          <div class="settings-field"><label for="salesBankNumber">Số tài khoản (6–19 số)</label><input id="salesBankNumber" name="account_number" pattern="[0-9]{6,19}" required maxlength="19" inputmode="numeric" value="<?=htmlspecialchars($bank['account_number'],ENT_QUOTES,'UTF-8')?>"></div>
                          <div class="settings-field full"><label for="salesBankHolder">Tên chủ tài khoản</label><input id="salesBankHolder" name="account_holder" maxlength="100" required value="<?=htmlspecialchars($bank['account_holder'],ENT_QUOTES,'UTF-8')?>" placeholder="NGUYEN VAN A"></div>
                          <div class="settings-field full"><label for="salesTransferNote">Nội dung chuyển khoản mặc định</label><input id="salesTransferNote" name="transfer_note" maxlength="100" value="<?=htmlspecialchars($bank['transfer_note'],ENT_QUOTES,'UTF-8')?>" placeholder="THANH TOAN"></div>
                        </div>
                        <button class="primary-button" type="submit">Lưu thông tin chuyển khoản</button>
                      </form>
                      <div class="sales-bank-qr-box">
                        <h4>Quét QR để thanh toán chuyển khoản</h4>
                        <label for="salesQrAmount">Số tiền (VND, có thể bỏ trống)</label>
                        <input id="salesQrAmount" inputmode="numeric" type="number" min="0" max="999999999999" step="1" placeholder="Không cố định số tiền">
                        <button type="button" class="secondary-button" id="salesMakeQr">Tạo / cập nhật mã QR</button>
                        <div id="salesQrDisplay" class="sales-bank-qr-preview" hidden><img id="salesBankQrImage" alt="Mã QR thanh toán VietQR" width="240" height="240" referrerpolicy="no-referrer"><p id="salesBankQrInfo"></p><a id="salesQrDownload" target="_blank" rel="noopener noreferrer">Mở ảnh QR trong tab riêng</a></div>
                        <p class="sales-bank-warning">Ảnh QR tải từ VietQR qua Internet; thông tin ngân hàng được gửi tới dịch vụ tạo QR. Mã QR KHÔNG tự xác nhận đã nhận tiền. Phải đối chiếu giao dịch tại ngân hàng trước khi xác nhận thanh toán.</p>
                      </div>
                      <p role="status" id="salesBankStatus" class="sales-bank-status" aria-live="polite"></p>
                    </section>

                    <!-- Lĩnh vực kinh doanh -->
                    <section class="settings-card">

                        <div class="settings-card-header">

                            <div>
                                <h3>Lĩnh vực kinh doanh</h3>
                                <p>
                                    Cấu hình ngành nghề phù hợp với
                                    mô hình cửa hàng.
                                </p>
                            </div>

                            <button
                                type="button"
                                class="secondary-button"
                                id="changeBusinessBtn" disabled hidden aria-hidden="true"
                            >
                                Thay đổi
                            </button>

                        </div>

                        <div class="business-current">

                            <div
                                class="business-current-icon"
                                id="currentBusinessIcon"
                            >
                                <?= $businessTypes[$currentType]['icon'] ?>
                            </div>

                            <div class="business-current-info">
                                <small>Lĩnh vực đang sử dụng</small>

                                <strong id="currentBusinessName">
                                    <?= htmlspecialchars($businessTypes[$currentType]['name']) ?>
                                </strong>
                            </div>

                        </div>

                        <p class="business-note">
                            Lĩnh vực kinh doanh giúp hệ thống
                            đề xuất các danh mục sản phẩm phù hợp.
                            Lĩnh vực do Root Admin chọn khi tạo cửa hàng và không thay đổi tại đây. Chủ cửa hàng có thể thêm hoặc ẩn danh mục chi tiết.
                        </p>

                    </section>

                    <!-- Danh mục -->
                    <section class="settings-card">

                        <div class="settings-card-header">

                            <div>
                                <h3>Danh mục gợi ý</h3>
                                <p>
                                    Các danh mục mẫu theo lĩnh vực
                                    đang được xem.
                                </p>
                            </div>

                            <a
                                href="#realStoreCategories"
                                class="secondary-button"
                            >
                                Thiết lập danh mục
                            </a>

                        </div>

                        <div
                            class="settings-category-list"
                            id="currentCategoryList"
                        ></div>

                        <p class="business-note">
                            Danh mục ở đây chỉ là gợi ý.
                            Danh mục thực tế nằm ở phần Thiết lập danh mục bên dưới.
                        </p>

                    </section>

                <section class="settings-card" id="realStoreCategories"><div class="settings-card-header"><div><h3>Danh mục sản phẩm</h3><p>Thêm và quản lý danh mục sản phẩm cho cửa hàng.</p></div></div><form id="realCategoryForm"><label for="newStoreCategory">Tên danh mục mới</label><div style="display:flex;flex-wrap:wrap;gap:10px"><input id="newStoreCategory" required minlength="2" maxlength="100" style="flex:1;min-width:170px"><button class="primary-button">Thêm danh mục</button></div></form><div id="realCategoryList" class="sales-real-category-list" aria-live="polite">Đang tải danh mục…</div></section>

                </div>


                <!-- CỘT BÊN PHẢI -->
                <div class="settings-column">

                    <section class="settings-card">
                        <div class="settings-card-header"><div>
                            <h3>Công cụ hỗ trợ kinh doanh</h3>
                            <p>Truy cập nhanh các chức năng phân tích và bán hàng.</p>
                        </div></div>
                        <div class="system-info-row"><span>Dự báo nhu cầu và đề xuất nhập hàng</span><strong><a href="forecasts.php">Xem dự báo</a></strong></div>
                        <div class="system-info-row"><span>Gợi ý sản phẩm khi bán</span><strong><a href="sales.php">Mở bán hàng</a></strong></div>
                        <div class="system-info-row"><span>Thống kê kinh doanh</span><strong><a href="reports.php">Xem báo cáo</a></strong></div>
                    </section>

                    <!-- Cảnh báo -->
                    <div class="settings-warning">
                        <strong>⚠ Lưu ý khi thay đổi lĩnh vực</strong>

                        Việc chọn lĩnh vực mới chỉ dùng để
                        gợi ý danh mục phù hợp. Không được
                        tự động xóa sản phẩm, danh mục, đơn hàng,
                        dữ liệu khách hàng hoặc lịch sử tồn kho.
                    </div>

                </div>

            </div>

        </div>

<?php if(!$embedded): ?>
        <?php include 'includes/footer.php'; ?>
    </main>
</div>
<?php endif; ?>

<!-- POPUP THAY ĐỔI LĨNH VỰC -->
<div class="business-modal-overlay" id="businessModal">

    <div
        class="business-modal"
        role="dialog"
        aria-modal="true"
        aria-labelledby="businessModalTitle"
    >

        <div class="business-modal-header">

            <div>
                <h3 id="businessModalTitle">
                    Thay đổi lĩnh vực kinh doanh
                </h3>

                <p>
                    Chọn lĩnh vực để xem các danh mục gợi ý.
                </p>
            </div>

            <button
                type="button"
                class="business-close"
                id="closeBusinessBtn"
                aria-label="Đóng"
            >
                ×
            </button>

        </div>

        <div class="business-options">

            <?php foreach ($businessTypes as $key => $type): ?>

                <button
                    type="button"
                    class="business-option"
                    data-type="<?= htmlspecialchars($key) ?>"
                >
                    <span class="business-option-icon">
                        <?= htmlspecialchars($type['icon']) ?>
                    </span>

                    <span>
                        <?= htmlspecialchars($type['name']) ?>
                    </span>
                </button>

            <?php endforeach; ?>

        </div>

        <!-- Xem trước danh mục -->
        <div class="business-preview">

            <h4>Danh mục gợi ý theo lĩnh vực</h4>

            <div
                class="settings-category-list"
                id="previewCategoryList"
            ></div>

        </div>

        <div class="settings-warning" style="margin-top:16px;">
            <strong>⚠ Xác nhận trước khi thay đổi</strong>

            Đây chỉ là thao tác xem trước.
            Cấu hình và dữ liệu cũ không bị thay đổi.
        </div>

        <div class="business-modal-footer">

            <button
                type="button"
                class="secondary-button"
                id="cancelBusinessBtn"
            >
                Hủy
            </button>

            <button
                type="button"
                class="primary-button"
                id="confirmBusinessBtn"
            >
                Áp dụng bản xem trước
            </button>

        </div>

    </div>

</div>

<!-- JavaScript chung -->
<script src="assets/js/main.js"></script>

<!-- JavaScript riêng của trang cài đặt -->
<script>
// =====================================================
// DỮ LIỆU TỪ PHP
// =====================================================

// Danh sách lĩnh vực và danh mục mẫu.
const businessTypes = <?= json_encode(
    $businessTypes,
    JSON_UNESCAPED_UNICODE |
    JSON_HEX_TAG |
    JSON_HEX_AMP |
    JSON_HEX_APOS |
    JSON_HEX_QUOT
) ?>;

// Lĩnh vực ban đầu từ dữ liệu mẫu PHP.
let currentBusiness = <?= json_encode($currentType) ?>;

// Lĩnh vực được chọn trong popup.
let selectedBusiness = currentBusiness;

// =====================================================
// HÀM HIỂN THỊ DANH MỤC
// =====================================================

function renderCategoryTags(containerId, businessKey) {

    const container = document.getElementById(containerId);

    if (!container) return;

    container.innerHTML = "";

    const type = businessTypes[businessKey];

    if (!type) return;

    if (type.categories.length === 0) {

        const message = document.createElement("p");
        message.className = "settings-empty";

        message.textContent =
            "Chưa có danh mục mẫu. " +
            "Bạn có thể tự tạo danh mục phù hợp.";

        container.appendChild(message);
        return;
    }

    type.categories.forEach(function (name) {

        const tag = document.createElement("span");

        tag.className = "settings-category-tag";
        tag.textContent = name;

        container.appendChild(tag);
    });
}

// =====================================================
// CHỈNH SỬA THÔNG TIN CỬA HÀNG
// =====================================================

const storeForm = document.getElementById("storeSettingsForm");

const storeFields = storeForm.querySelectorAll(
    "input, textarea"
);

const editStoreBtn = document.getElementById("editStoreBtn");
const cancelStoreBtn = document.getElementById("cancelStoreBtn");
const storeActions = document.getElementById("storeActions");

// Giữ bản gốc để phục hồi khi nhấn Hủy.
let originalStoreValues = {};

function saveOriginalStoreValues() {

    originalStoreValues = {};

    storeFields.forEach(function (field) {
        originalStoreValues[field.id] = field.value;
    });
}

editStoreBtn.addEventListener("click", function () {

    saveOriginalStoreValues();

    storeFields.forEach(function (field) {
        field.disabled = false;
    });

    storeActions.style.display = "flex";
    editStoreBtn.style.display = "none";

    document.getElementById("storeName").focus();
});

cancelStoreBtn.addEventListener("click", function () {

    storeFields.forEach(function (field) {

        field.value = originalStoreValues[field.id];
        field.disabled = true;
    });

    storeActions.style.display = "none";
    editStoreBtn.style.display = "";
});

const salesStoreToken = <?= json_encode($csrf,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) ?>;
async function salesStorePost(params) {
 const fd=new FormData();fd.set('csrf_token',salesStoreToken);
 Object.entries(params).forEach(([k,v])=>fd.set(k,String(v)));
 const response=await fetch('api/store_settings.php',{method:'POST',credentials:'same-origin',body:fd,headers:{'Accept':'application/json'}});
 const result=await response.json();
 if(!response.ok || !result.ok)throw new Error(result.error || 'Không thể cập nhật thông tin.');
 return result;
}
storeForm.addEventListener("submit", async function (event) {
 event.preventDefault();
 const name=document.getElementById('storeName');
 const email=document.getElementById('storeEmail');
 if(!name.value.trim()){SalesUI.notify('Vui lòng nhập tên cửa hàng.');name.focus();return;}
 if(email.value && !email.checkValidity()){SalesUI.notify('Email không đúng định dạng.');email.focus();return;}
 const submit=storeForm.querySelector('button[type=submit]');submit.disabled=true;
 try {
  const result=await salesStorePost({action:'store',name:name.value.trim(),phone:document.getElementById('storePhone').value,email:email.value,address:document.getElementById('storeAddress').value});
  document.getElementById('storeProfileName').textContent=result.name;
  document.getElementById('storeName').value=result.name;
  if(result.name_pending)document.getElementById('storeNamePending').textContent='Đã gửi yêu cầu đổi tên tới Root Admin. Tên cửa hàng chưa thay đổi cho đến khi được duyệt.';
  storeFields.forEach(field=>field.disabled=true);
  storeActions.style.display='none';editStoreBtn.style.display='';
  SalesUI.notify(result.message);
 }catch(e){SalesUI.notify(e.message);}finally{submit.disabled=false;}
});
// Chỉ tạo QR từ tài khoản đã lưu, không dùng dữ liệu chưa xác nhận.
let savedBank=<?=json_encode($bank,JSON_UNESCAPED_UNICODE|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT)?>;
const salesBankCatalog=<?=json_encode($banks,JSON_UNESCAPED_UNICODE|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT)?>;
const bankForm=document.getElementById('salesBankForm');
const bankStatus=document.getElementById('salesBankStatus');
const bankSearch=document.getElementById('salesBankSearch');
const bankBin=document.getElementById('salesBankBin');
const bankSuggest=document.getElementById('salesBankSuggest');
const bankHint=document.getElementById('salesBankHint');
function salesBankEntries(){return Object.keys(salesBankCatalog).map(function(bin){return {bin:bin,label:salesBankCatalog[bin]};});}
function salesBankMatch(term){
  const q=String(term||'').trim().toLocaleLowerCase('vi');
  const all=salesBankEntries();
  if(!q) return all;
  return all.filter(function(item){
    return item.bin.includes(q) || item.label.toLocaleLowerCase('vi').includes(q);
  });
}
function salesPickBank(bin,label){
  bankBin.value=bin;
  bankSearch.value=label;
  bankSuggest.hidden=true;
  bankHint.textContent='Đã chọn: '+label+' ('+bin+').';
}
function salesRenderBankSuggest(){
  const matches=salesBankMatch(bankSearch.value);
  bankSuggest.replaceChildren();
  if(!matches.length){
    bankSuggest.hidden=false;
    const li=document.createElement('li');
    li.textContent='Không tìm thấy ngân hàng phù hợp trong danh sách VietQR.';
    bankSuggest.appendChild(li);
    bankBin.value='';
    bankHint.textContent='Không tự chọn ngân hàng khác. Hãy chỉnh từ khóa hoặc chọn từ danh sách hỗ trợ.';
    return;
  }
  const exact=matches.find(function(item){return item.bin===bankSearch.value.trim() || item.label.toLocaleLowerCase('vi')===bankSearch.value.trim().toLocaleLowerCase('vi');});
  if(exact && matches.length===1){salesPickBank(exact.bin,exact.label);return;}
  matches.slice(0,20).forEach(function(item){
    const li=document.createElement('li');
    li.textContent=item.label+' · '+item.bin;
    li.addEventListener('mousedown',function(ev){ev.preventDefault();salesPickBank(item.bin,item.label);});
    bankSuggest.appendChild(li);
  });
  bankSuggest.hidden=false;
}
bankSearch.addEventListener('input',salesRenderBankSuggest);
bankSearch.addEventListener('focus',salesRenderBankSuggest);
bankSearch.addEventListener('blur',function(){setTimeout(function(){bankSuggest.hidden=true;},150);});
function salesBankQr(){
 const box=document.getElementById('salesQrDisplay');
 const bin=String(savedBank.bank_bin||''),number=String(savedBank.account_number||''),holder=String(savedBank.account_holder||'');
 if(!/^\d{6}$/.test(bin)||!/^\d{6,19}$/.test(number)||!holder){box.hidden=true;bankStatus.textContent='Hãy lưu tài khoản ngân hàng hợp lệ trước khi tạo QR.';return;}
 const amount=document.getElementById('salesQrAmount').value;
 if(amount!=='' && (!/^\d{1,12}$/.test(amount)||Number(amount)<0)){bankStatus.textContent='Số tiền không hợp lệ.';return;}
 const params=new URLSearchParams();if(amount && Number(amount)>0)params.set('amount',amount);
 if(savedBank.transfer_note)params.set('addInfo',savedBank.transfer_note.substring(0,25));
 params.set('accountName',holder);
 const image='https://img.vietqr.io/image/'+bin+'-'+number+'-compact2.png?'+params.toString();
 document.getElementById('salesBankQrImage').src=image;
 document.getElementById('salesQrDownload').href=image;
 document.getElementById('salesBankQrInfo').textContent=holder+' · '+(salesBankCatalog[bin]||'Ngân hàng')+' · '+number+(amount?' · '+Number(amount).toLocaleString('vi-VN')+' đ':'');
 box.hidden=false;bankStatus.textContent='Kiểm tra tên người nhận trong ứng dụng ngân hàng trước khi chuyển tiền.';
}
bankForm.addEventListener('submit', async e=>{
 e.preventDefault();
 if(!bankForm.reportValidity())return;
 if(!salesBankCatalog[document.getElementById('salesBankBin').value.trim()]){bankStatus.textContent='Hãy chọn ngân hàng từ danh sách VietQR hỗ trợ.';return;}
 const submit=bankForm.querySelector('[type=submit]');submit.disabled=true;
 const params={action:'bank',bank_bin:document.getElementById('salesBankBin').value.trim(),account_number:document.getElementById('salesBankNumber').value.trim(),account_holder:document.getElementById('salesBankHolder').value.trim(),transfer_note:document.getElementById('salesTransferNote').value.trim()};
 try{const r=await salesStorePost(params);savedBank={...params};bankStatus.textContent=r.message;salesBankQr();}
 catch(err){bankStatus.textContent=err.message;}finally{submit.disabled=false;}
});
document.getElementById('salesMakeQr').addEventListener('click',salesBankQr);
if(savedBank.account_number)salesBankQr();

// =====================================================
// POPUP LĨNH VỰC KINH DOANH
// =====================================================

const businessModal =
    document.getElementById("businessModal");

const businessOptions =
    document.querySelectorAll(".business-option");

function updateBusinessSelection() {

    businessOptions.forEach(function (option) {

        option.classList.toggle(
            "selected",
            option.dataset.type === selectedBusiness
        );
    });

    renderCategoryTags(
        "previewCategoryList",
        selectedBusiness
    );
}

function openBusinessModal() {

    selectedBusiness = currentBusiness;

    updateBusinessSelection();

    businessModal.classList.add("show");
}

function closeBusinessModal() {

    businessModal.classList.remove("show");
}

// Mở popup.
document.getElementById("changeBusinessBtn")
    .addEventListener("click", openBusinessModal);

// Đóng popup.
document.getElementById("closeBusinessBtn")
    .addEventListener("click", closeBusinessModal);

document.getElementById("cancelBusinessBtn")
    .addEventListener("click", closeBusinessModal);

// Chọn lĩnh vực trong popup.
businessOptions.forEach(function (option) {

    option.addEventListener("click", function () {

        selectedBusiness = option.dataset.type;

        updateBusinessSelection();
    });
});

// Áp dụng lựa chọn vào bản xem trước.
document.getElementById("confirmBusinessBtn")
    .addEventListener("click", async function () {
        try{await salesStorePost({action:'business',business_type:selectedBusiness});}
        catch(err){SalesUI.notify(err.message);return;}
        currentBusiness = selectedBusiness;

        const type = businessTypes[currentBusiness];

        document.getElementById(
            "currentBusinessName"
        ).textContent = type.name;

        document.getElementById(
            "currentBusinessIcon"
        ).textContent = type.icon;

        renderCategoryTags(
            "currentCategoryList",
            currentBusiness
        );

        closeBusinessModal();

        SalesUI.notify("Đã cập nhật lĩnh vực kinh doanh. Bạn có thể tự chọn và thêm danh mục phù hợp.");
    });


// =====================================================
// KHỞI TẠO GIAO DIỆN
// =====================================================

renderCategoryTags(
    "currentCategoryList",
    currentBusiness
);
</script>

<script>
(()=>{const list=document.getElementById('realCategoryList'),form=document.getElementById('realCategoryForm');if(!list||!form)return;
 const csrf=<?=json_encode(sales_csrf_token())?>;
 async function call(payload){const response=await fetch('api/store_categories.php',payload?{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({...payload,csrf})}:{});const data=await response.json();if(!response.ok||!data.ok)throw new Error(data.message||'Lỗi tải danh mục');return data;}
 async function reload(){try{const data=await call();list.replaceChildren();if(!data.categories.length)list.textContent='Chưa có danh mục. Hãy thêm danh mục đầu tiên.';data.categories.forEach(c=>{const row=document.createElement('div');row.className='sales-real-category-row';const name=document.createElement('span');name.textContent=c.category_name+' · '+c.product_count+' sản phẩm';const b=document.createElement('button');b.type='button';b.className='secondary-button';b.textContent=Number(c.status)?'Ẩn':'Kích hoạt';b.onclick=async()=>{b.disabled=true;try{await call({action:'toggle',category_id:c.category_id});await reload();}catch(err){alert(err.message);}finally{b.disabled=false;}};row.append(name,b);list.append(row);});}catch(err){list.textContent=err.message;}}
 form.addEventListener('submit',async e=>{e.preventDefault();const input=document.getElementById('newStoreCategory');try{await call({action:'add',name:input.value.trim()});input.value='';await reload();}catch(err){alert(err.message);}});reload();
})();
</script>
</body>
</html>
