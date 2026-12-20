<?php
require_once __DIR__ . '/includes/permissions.php';
require_login();
$storeId=sales_store_id();
if(!$storeId||!in_array(sales_role(),['store_admin','manager','employee'],true)){http_response_code(403);exit('Không có quyền quản lý khách hàng.');}
$pdo=sales_db();
$canDeleteCustomers=can_delete_customers();
if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
 if(!sales_check_csrf((string)($_POST['csrf']??''))){http_response_code(419);exit('Phiên làm việc hết hạn.');}
 $id=(int)($_POST['customer_id']??0);
 $action=trim((string)($_POST['action']??''));
 if($action==='delete'){
  $flash='';
  if(!$canDeleteCustomers)$flash='Chỉ chủ cửa hàng (admin) mới được xóa khách hàng.';
  elseif($id<=0)$flash='Không xác định được khách hàng cần xóa.';
  else{
   try{
    $own=$pdo->prepare('SELECT customer_id,customer_name FROM customers WHERE store_id=? AND customer_id=? LIMIT 1');
    $own->execute([$storeId,$id]);
    $row=$own->fetch();
    if(!$row)$flash='Không tìm thấy khách hàng trong cửa hàng hiện tại.';
    else{
     $pdo->beginTransaction();
     $unlink=$pdo->prepare('UPDATE sales_orders SET customer_id=NULL WHERE store_id=? AND customer_id=?');
     $unlink->execute([$storeId,$id]);
     $unlinked=$unlink->rowCount();
     $del=$pdo->prepare('DELETE FROM customers WHERE store_id=? AND customer_id=?');
     $del->execute([$storeId,$id]);
     if($del->rowCount()<1){$pdo->rollBack();$flash='Không thể xóa khách hàng.';}
     else{
      $pdo->commit();
      sales_audit('customer.delete',$storeId,'customers',$id,['name'=>$row['customer_name'],'orders_unlinked'=>$unlinked]);
      $flash=$unlinked>0
       ? 'Đã xóa khách hàng. '.$unlinked.' đơn hàng được giữ nguyên lịch sử (không còn gắn khách).'
       : 'Đã xóa khách hàng.';
     }
    }
   }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();error_log('Customer delete: '.$e->getMessage());$flash='Không thể xóa khách hàng.';}
  }
  $_SESSION['customer_flash']=$flash;header('Location: customers.php',true,303);exit;
 }
 $name=trim((string)($_POST['customer_name']??''));
 $phone=trim((string)($_POST['phone']??''));
 $email=trim((string)($_POST['email']??''));
 $address=trim((string)($_POST['address']??''));
 $flash='';
 if($name===''||mb_strlen($name)>100)$flash='Tên khách hàng là bắt buộc và tối đa 100 ký tự.';
 elseif($phone!==''&&(mb_strlen($phone)>15||!preg_match('/^[0-9+(). -]{7,15}$/D',$phone)))$flash='Số điện thoại không hợp lệ.';
 elseif($email!==''&&(!filter_var($email,FILTER_VALIDATE_EMAIL)||mb_strlen($email)>100))$flash='Địa chỉ email không hợp lệ.';
 elseif(mb_strlen($address)>255)$flash='Địa chỉ tối đa 255 ký tự.';
 else{
  try{
   $phoneVal=$phone!==''?$phone:null;
   if($phoneVal){
    $dup=$pdo->prepare('SELECT customer_id FROM customers WHERE store_id=? AND phone=? AND customer_id<>? LIMIT 1');
    $dup->execute([$storeId,$phoneVal,$id]);
    if($dup->fetchColumn())$flash='Số điện thoại đã thuộc khách hàng khác trong cửa hàng.';
   }
   if($flash===''){
    if($id>0){
     $q=$pdo->prepare('UPDATE customers SET customer_name=?,phone=?,email=?,address=? WHERE store_id=? AND customer_id=?');
     $q->execute([$name,$phoneVal,$email!==''?$email:null,$address!==''?$address:null,$storeId,$id]);
     $flash=$q->rowCount()?'Đã cập nhật khách hàng.':'Không tìm thấy khách hàng hoặc không có thay đổi.';
    }else{
     $q=$pdo->prepare('INSERT INTO customers(store_id,customer_name,phone,email,address,created_at) VALUES(?,?,?,?,?,NOW())');
     $q->execute([$storeId,$name,$phoneVal,$email!==''?$email:null,$address!==''?$address:null]);
     $flash='Đã thêm khách hàng.';
    }
   }
  }catch(Throwable $e){error_log('Customer save: '.$e->getMessage());$flash='Không thể lưu khách hàng.';}
 }
 $_SESSION['customer_flash']=$flash;header('Location: customers.php',true,303);exit;
}
$flash=(string)($_SESSION['customer_flash']??'');unset($_SESSION['customer_flash']);
$csrf=sales_csrf_token();
$list=$pdo->prepare("SELECT c.customer_id AS id,c.customer_name AS name,c.phone,c.email,c.address,DATE(c.created_at) AS created,
 COUNT(o.order_id) AS orders, COALESCE(SUM(o.final_amount),0) AS spent, DATE(MAX(o.order_date)) AS last
 FROM customers c
 LEFT JOIN sales_orders o ON o.store_id=c.store_id AND o.customer_id=c.customer_id AND o.order_status='completed' AND o.payment_status='paid'
 WHERE c.store_id=?
 GROUP BY c.customer_id,c.customer_name,c.phone,c.email,c.address,c.created_at
 ORDER BY c.customer_name");
$list->execute([$storeId]);
$histStmt=$pdo->prepare("SELECT p.product_name FROM sales_orders o
 JOIN sales_order_details d ON d.store_id=o.store_id AND d.order_id=o.order_id
 JOIN products p ON p.product_id=d.product_id AND p.store_id=o.store_id
 WHERE o.store_id=? AND o.customer_id=? AND o.order_status='completed' AND o.payment_status='paid'
 GROUP BY p.product_id,p.product_name ORDER BY MAX(o.order_date) DESC, SUM(d.quantity) DESC LIMIT 8");
$customers=[];
foreach($list as $row){
 $histStmt->execute([$storeId,(int)$row['id']]);
 $history=[];
 foreach($histStmt as $h)$history[]=(string)$h['product_name'];
 $customers[]=[
  'id'=>(int)$row['id'],
  'name'=>(string)$row['name'],
  'phone'=>(string)($row['phone']??''),
  'email'=>(string)($row['email']??''),
  'address'=>(string)($row['address']??''),
  'orders'=>(int)$row['orders'],
  'spent'=>(float)$row['spent'],
  'last'=>(string)($row['last']??''),
  'created'=>(string)($row['created']??''),
  'history'=>$history,
 ];
}
?>

<!DOCTYPE html>
<html lang="<?=sales_locale()?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?=ui('Quản lý khách hàng','Customers')?> | SALES AI</title>

    <link rel="stylesheet" href="assets/css/style.css">

    <style>
        /* ===== THỐNG KÊ ===== */
        .customer-stats {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 18px;
            margin-bottom: 22px;
        }

        .customer-stat {
            background: white;
            border: 1px solid #e2e8f0;
            border-radius: 14px;
            padding: 20px;
            display: flex;
            align-items: center;
            gap: 14px;
        }

        .customer-stat-icon {
            width: 48px;
            height: 48px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            background: #eff6ff;
            font-size: 23px;
            flex-shrink: 0;
        }

        .customer-stat small {
            display: block;
            color: #64748b;
            font-size: 12px;
            margin-bottom: 8px;
        }

        .customer-stat strong {
            font-size: 24px;
            color: #172b4d;
        }

        /* ===== KHUNG NỘI DUNG ===== */
        .customer-panel {
            background: #fff;
            border: 1px solid #e2e8f0;
            border-radius: 15px;
            padding: 22px;
            margin-bottom: 22px;
            min-width: 0;
        }

        .customer-panel-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 15px;
            margin-bottom: 20px;
        }

        .customer-panel-head h3 {
            font-size: 16px;
            margin: 0 0 6px;
        }

        .customer-panel-head p {
            color: #64748b;
            font-size: 12px;
            margin: 0;
        }

        .customer-btn {
            border: 1px solid #dbe3ef;
            border-radius: 8px;
            padding: 10px 14px;
            background: white;
            color: #334155;
            font-size: 12px;
            cursor: pointer;
        }

        .customer-btn.primary {
            background: #2563eb;
            color: white;
            border-color: #2563eb;
        }

        .customer-btn:hover {
            opacity: .85;
        }

        .customer-toolbar {
            display: flex;
            gap: 12px;
            margin-bottom: 18px;
            flex-wrap: wrap;
        }

        .customer-toolbar input,
        .customer-toolbar select {
            border: 1px solid #dbe3ef;
            border-radius: 9px;
            padding: 11px 13px;
            font-size: 13px;
            background: white;
            color: #334155;
        }

        .customer-toolbar input {
            flex: 1;
            min-width: 190px;
        }

        .customer-table-wrap {
            width: 100%;
            overflow-x: auto;
        }

        .customer-table {
            width: 100%;
            border-collapse: collapse;
            min-width: 920px;
        }

        .customer-table th {
            text-align: left;
            background: #f8fafc;
            color: #64748b;
            font-size: 13px;
            font-weight: 600;
            padding: 16px 14px;
        }

        .customer-table td {
            padding: 18px 14px;
            border-bottom: 1px solid #edf2f7;
            font-size: 14px;
            line-height: 1.5;
            color: #334155;
        }

        .customer-table tbody tr:hover {
            background: #f8fbff;
        }

        .customer-person {
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .customer-avatar {
            width: 42px;
            height: 42px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            background: #dbeafe;
            color: #1d4ed8;
            font-weight: 700;
            flex-shrink: 0;
        }

        .customer-person strong {
            display: block;
            margin-bottom: 4px;
        }

        .customer-person small {
            color: #94a3b8;
        }

        .customer-badge {
            display: inline-block;
            padding: 7px 10px;
            border-radius: 7px;
            font-size: 12px;
            font-weight: 600;
            white-space: nowrap;
        }

        .customer-badge.loyal {
            color: #15803d;
            background: #dcfce7;
        }

        .customer-badge.new {
            color: #1d4ed8;
            background: #dbeafe;
        }

        .customer-badge.normal {
            color: #475569;
            background: #f1f5f9;
        }

        .customer-badge.inactive {
            color: #b45309;
            background: #fef3c7;
        }

        .customer-actions {
            display: flex;
            gap: 7px;
        }

        .customer-action-btn {
            padding: 9px 13px;
            border: 1px solid #dbe3ef;
            background: #fff;
            border-radius: 8px;
            cursor: pointer;
            font-size: 13px;
            color: #2563eb;
        }
        .customer-action-btn.danger { color: #b91c1c; }

        /* ===== GỢI Ý SẢN PHẨM ===== */
        .customer-ai-grid {
            display: grid;
            grid-template-columns: minmax(0, 1.1fr) minmax(0, 1fr);
            gap: 20px;
        }

        .customer-ai-box {
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            padding: 18px;
            background: #f8fafc;
        }

        .customer-ai-box h4 {
            margin: 0 0 10px;
            font-size: 14px;
        }

        .customer-ai-box p {
            color: #64748b;
            font-size: 12px;
            line-height: 1.7;
        }

        .customer-ai-item {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            padding: 13px 0;
            border-bottom: 1px solid #e2e8f0;
            font-size: 12px;
        }

        .customer-ai-item:last-child {
            border-bottom: 0;
        }

        .customer-ai-item strong {
            color: #2563eb;
        }

        .customer-ai-notice {
            padding: 12px;
            background: #fffbeb;
            border: 1px solid #fde68a;
            color: #92400e;
            border-radius: 9px;
            font-size: 12px;
            line-height: 1.6;
            margin-top: 15px;
        }

        /* ===== POPUP ===== */
        .customer-modal-overlay {
            display: none;
            position: fixed;
            inset: 0;
            z-index: 3000;
            background: rgba(15, 23, 42, .6);
            align-items: center;
            justify-content: center;
            padding: 20px;
        }

        .customer-modal-overlay.show {
            display: flex;
        }

        .customer-modal {
            width: 100%;
            max-width: 620px;
            max-height: 90vh;
            overflow-y: auto;
            background: white;
            border-radius: 16px;
            padding: 25px;
        }

        .customer-modal-head {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 22px;
        }

        .customer-modal-head h3 {
            margin: 0;
            font-size: 19px;
        }

        .customer-close {
            border: 0;
            background: #f1f5f9;
            width: 35px;
            height: 35px;
            border-radius: 8px;
            cursor: pointer;
            font-size: 21px;
        }

        .customer-form-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 16px;
        }

        .customer-field {
            display: flex;
            flex-direction: column;
            gap: 8px;
        }

        .customer-field.full {
            grid-column: 1 / -1;
        }

        .customer-field label {
            font-size: 12px;
            font-weight: 600;
        }

        .customer-field input,
        .customer-field textarea {
            width: 100%;
            padding: 12px;
            border: 1px solid #dbe3ef;
            border-radius: 8px;
            font: inherit;
            font-size: 13px;
        }

        .customer-modal-footer {
            display: flex;
            justify-content: flex-end;
            gap: 10px;
            margin-top: 23px;
        }

        .customer-detail-line {
            padding: 12px 0;
            border-bottom: 1px solid #edf2f7;
            font-size: 13px;
        }

        .customer-detail-line span {
            display: block;
            color: #64748b;
            font-size: 11px;
            margin-bottom: 5px;
        }

        .customer-history-list {
            margin: 12px 0;
            padding-left: 20px;
            font-size: 13px;
            line-height: 2;
        }

        .customer-empty {
            padding: 25px;
            text-align: center;
            color: #64748b;
            font-size: 13px;
        }

        @media (max-width: 1150px) {
            .customer-stats {
                grid-template-columns: repeat(2, 1fr);
            }

            .customer-ai-grid {
                grid-template-columns: 1fr;
            }
        }

        @media (max-width: 650px) {
            .customer-stats,
            .customer-form-grid {
                grid-template-columns: 1fr;
            }

            .customer-field.full {
                grid-column: auto;
            }

            .customer-panel {
                padding: 16px;
            }

            .customer-panel-head {
                align-items: flex-start;
                flex-direction: column;
            }
        }
    
/* Dark mode: legacy page-specific surfaces and text. */
body[data-sales-theme=dark] .customer-stat{border:1px solid #526781;}
body[data-sales-theme=dark] .customer-stat-icon{background:#1d293b;}
body[data-sales-theme=dark] .customer-stat small{color:#dbe5f2;}
body[data-sales-theme=dark] .customer-stat strong{color:#f1f5f9;}
body[data-sales-theme=dark] .customer-panel{background:#1d293b;border:1px solid #526781;}
body[data-sales-theme=dark] .customer-panel-head p{color:#dbe5f2;}
body[data-sales-theme=dark] .customer-btn{border:1px solid #526781;color:#f1f5f9;}
body[data-sales-theme=dark] .customer-toolbar input,body[data-sales-theme=dark] .customer-toolbar select{border:1px solid #526781;color:#f1f5f9;}
body[data-sales-theme=dark] .customer-table th{background:#1d293b;color:#dbe5f2;}
body[data-sales-theme=dark] .customer-table td{border-bottom:1px solid #526781;color:#f1f5f9;}
body[data-sales-theme=dark] .customer-table tbody tr:hover{background:#1d293b;}
body[data-sales-theme=dark] .customer-avatar{background:#203552;color:#9ac8ff;}
body[data-sales-theme=dark] .customer-person small{color:#dbe5f2;}
body[data-sales-theme=dark] .customer-badge.loyal{color:#9ac8ff;background:#153a32;}
body[data-sales-theme=dark] .customer-badge.new{color:#9ac8ff;background:#203552;}
body[data-sales-theme=dark] .customer-badge.normal{color:#f1f5f9;background:#1d293b;}
body[data-sales-theme=dark] .customer-badge.inactive{color:#ffd29a;background:#453520;}
body[data-sales-theme=dark] .customer-action-btn{border:1px solid #526781;background:#1d293b;color:#9ac8ff;}
body[data-sales-theme=dark] .customer-ai-box{border:1px solid #526781;background:#1d293b;}
body[data-sales-theme=dark] .customer-ai-box p{color:#dbe5f2;}
body[data-sales-theme=dark] .customer-ai-item{border-bottom:1px solid #526781;}
body[data-sales-theme=dark] .customer-ai-item strong{color:#9ac8ff;}
body[data-sales-theme=dark] .customer-ai-notice{background:#203552;border:1px solid #526781;color:#ffd29a;}
body[data-sales-theme=dark] .customer-close{background:#1d293b;}
body[data-sales-theme=dark] .customer-field input,body[data-sales-theme=dark] .customer-field textarea{border:1px solid #526781;}
body[data-sales-theme=dark] .customer-detail-line{border-bottom:1px solid #526781;}
body[data-sales-theme=dark] .customer-detail-line span{color:#dbe5f2;}
body[data-sales-theme=dark] .customer-empty{color:#dbe5f2;}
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
                    <h2>Quản lý khách hàng</h2>
                    <p>
                        Quản lý thông tin, lịch sử mua hàng
                        và gợi ý sản phẩm phù hợp.
                    </p>
                </div>
            </div>
            <?php if ($flash !== ''): ?>
            <p class="customer-ai-notice"><?=sales_escape($flash)?></p>
            <?php endif; ?>

            <!-- Thống kê khách hàng -->
            <div class="customer-stats">
                <div class="customer-stat">
                    <div class="customer-stat-icon">👥</div>
                    <div>
                        <small>Tổng khách hàng</small>
                        <strong id="totalCustomers">0</strong>
                    </div>
                </div>

                <div class="customer-stat">
                    <div class="customer-stat-icon">⭐</div>
                    <div>
                        <small>Khách thường xuyên</small>
                        <strong id="loyalCustomers">0</strong>
                    </div>
                </div>

                <div class="customer-stat">
                    <div class="customer-stat-icon">🆕</div>
                    <div>
                        <small>Khách mới</small>
                        <strong id="newCustomers">0</strong>
                    </div>
                </div>

                <div class="customer-stat">
                    <div class="customer-stat-icon">⏳</div>
                    <div>
                        <small>Chưa quay lại</small>
                        <strong id="inactiveCustomers">0</strong>
                    </div>
                </div>
            </div>

            <!-- Bảng khách hàng -->
            <section class="customer-panel">

                <div class="customer-panel-head">
                    <div>
                        <h3>Danh sách khách hàng</h3>
                        <p>
                            Tìm kiếm, theo dõi và quản lý
                            thông tin khách hàng.
                        </p>
                    </div>

                    <button
                        type="button"
                        class="customer-btn primary"
                        id="addCustomerBtn"
                    >
                        + Thêm khách hàng
                    </button>
                </div>

                <div class="customer-toolbar">
                    <input
                        type="search"
                        id="customerSearch"
                        placeholder="Tìm theo tên, số điện thoại, email..."
                    >

                    <select id="customerFilter">
                        <option value="all">Tất cả khách hàng</option>
                        <option value="loyal">Khách thường xuyên</option>
                        <option value="new">Khách mới</option>
                        <option value="inactive">Chưa quay lại</option>
                        <option value="normal">Khách thông thường</option>
                    </select>
                </div>

                <div class="customer-table-wrap">
                    <table class="customer-table">
                        <thead>
                            <tr>
                                <th>Mã KH</th>
                                <th>Khách hàng</th>
                                <th>Số điện thoại</th>
                                <th>Số đơn</th>
                                <th>Tổng chi tiêu</th>
                                <th>Mua gần nhất</th>
                                <th>Phân nhóm</th>
                                <th>Thao tác</th>
                            </tr>
                        </thead>
                        <tbody id="customerTableBody"></tbody>
                    </table>
                </div>

                <p class="customer-ai-notice">
                    Số đơn và tổng chi tiêu chỉ tính đơn đã hoàn tất và đã thanh toán của cửa hàng hiện tại.
                </p>
            </section>

            <!-- Gợi ý sản phẩm -->
            <section class="customer-panel">

                <div class="customer-panel-head">
                    <div>
                        <h3>✨ Gợi ý sản phẩm thông minh</h3>
                        <p>
                            Gợi ý từ lịch sử mua của khách và xu hướng 7/28 ngày trong cửa hàng.
                        </p>
                    </div>

                    <span class="customer-badge loyal">
                        Theo cửa hàng
                    </span>
                </div>

                <div class="customer-ai-grid">

                    <div class="customer-ai-box">
                        <h4>Gợi ý theo khách hàng</h4>

                        <p>
                            Chọn khách hàng để xem sản phẩm từng mua và gợi ý từ đơn hàng thật.
                        </p>

                        <div class="customer-field">
                            <label for="aiCustomerSelect">
                                Khách hàng
                            </label>

                            <select
                                id="aiCustomerSelect"
                                style="padding:12px;border:1px solid #dbe3ef;border-radius:8px;"
                            ></select>
                        </div>

                        <div id="personalRecommendations"></div>
                    </div>

                    <div class="customer-ai-box">
                        <h4>Xu hướng sản phẩm</h4>

                        <p>
                            Sản phẩm đang có sức mua tại cửa hàng (không dùng dữ liệu thị trường ngoài hệ thống).
                        </p>
                        <div id="storeTrendRecommendations"></div>
                    </div>

                </div>

                <div class="customer-ai-notice">
                    Gợi ý lấy từ api/ai_recommend.php theo store_id: lịch sử khách, sản phẩm mua cùng và xu hướng 7/28 ngày.
                </div>

            </section>

        </div>

        <?php include 'includes/footer.php'; ?>

    </main>
</div>

<!-- Popup thêm hoặc chỉnh sửa -->
<div class="customer-modal-overlay" id="customerModal">
    <div class="customer-modal"
         role="dialog"
         aria-modal="true"
         aria-labelledby="customerModalTitle">

        <div class="customer-modal-head">
            <h3 id="customerModalTitle">Thêm khách hàng</h3>
            <button type="button"
                    class="customer-close"
                    id="closeCustomerModal"
                    aria-label="Đóng">×</button>
        </div>

        <form id="customerForm" method="post" action="customers.php">
            <input type="hidden" name="csrf" value="<?=sales_escape($csrf)?>">
            <input type="hidden" name="customer_id" id="customerId" value="">
            <div class="customer-form-grid">

                <div class="customer-field full">
                    <label for="customerName">
                        Họ và tên *
                    </label>
                    <input id="customerName"
                           name="customer_name"
                           maxlength="100"
                           required>
                </div>

                <div class="customer-field">
                    <label for="customerPhone">
                        Số điện thoại
                    </label>
                    <input id="customerPhone"
                           name="phone"
                           type="tel"
                           maxlength="15">
                </div>

                <div class="customer-field">
                    <label for="customerEmail">
                        Email
                    </label>
                    <input id="customerEmail"
                           name="email"
                           type="email"
                           maxlength="100">
                </div>

                <div class="customer-field full">
                    <label for="customerAddress">
                        Địa chỉ
                    </label>
                    <textarea id="customerAddress"
                              name="address"
                              rows="3"
                              maxlength="255"></textarea>
                </div>
            </div>

            <div class="customer-modal-footer">
                <button type="button"
                        class="customer-btn"
                        id="cancelCustomerBtn">
                    Hủy
                </button>

                <button type="submit"
                        class="customer-btn primary">
                    Lưu thông tin
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Popup chi tiết -->
<div class="customer-modal-overlay" id="customerDetailModal">
    <div class="customer-modal"
         role="dialog"
         aria-modal="true"
         aria-labelledby="customerDetailTitle">

        <div class="customer-modal-head">
            <h3 id="customerDetailTitle">
                Chi tiết khách hàng
            </h3>
            <button type="button"
                    class="customer-close"
                    id="closeCustomerDetail"
                    aria-label="Đóng">×</button>
        </div>

        <div id="customerDetailContent"></div>

        <div class="customer-modal-footer">
            <button type="button"
                    class="customer-btn"
                    id="detailCloseBtn">
                Đóng
            </button>
        </div>
    </div>
</div>

<script src="assets/js/main.js"></script>

<script>
const canDeleteCustomers = <?= $canDeleteCustomers ? 'true' : 'false' ?>;
const customerCsrf = <?= json_encode($csrf, JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) ?>;
let customers = <?= json_encode(
    $customers,
    JSON_UNESCAPED_UNICODE |
    JSON_HEX_TAG |
    JSON_HEX_AMP |
    JSON_HEX_APOS |
    JSON_HEX_QUOT
) ?>;

// Mã khách hàng đang chỉnh sửa.
let editingCustomerId = null;

// =====================================================
// CÁC HÀM TIỆN ÍCH
// =====================================================

// Định dạng số tiền Việt Nam.
function formatMoney(amount) {
    return window.SalesMoney ? SalesMoney.formatWithUnit(amount) : (new Intl.NumberFormat("vi-VN").format(amount) + " đ");
}

// Định dạng ngày.
function formatDate(date) {
    if (!date) return "Chưa có";

    const parts = date.split("-");
    return parts.length === 3
        ? parts[2] + "/" + parts[1] + "/" + parts[0]
        : date;
}

// Tính số ngày giữa hai ngày.
function daysBetween(date) {
    if (!date) return Infinity;

    const target = new Date(date + "T12:00:00");
    return Math.floor(
        (Date.now() - target.getTime()) / (1000 * 60 * 60 * 24)
    );
}

function getCustomerGroup(customer) {

    if (daysBetween(customer.created) <= 30) {
        return "new";
    }

    if (customer.orders >= 10) {
        return "loyal";
    }

    if (daysBetween(customer.last) > 30) {
        return "inactive";
    }

    return "normal";
}

function getGroupLabel(group) {
    const labels = {
        loyal: "Thường xuyên",
        new: "Khách mới",
        inactive: "Chưa quay lại",
        normal: "Thông thường"
    };

    return labels[group] || "Thông thường";
}

// Tạo phần tử có nội dung dạng văn bản.
// Không đưa dữ liệu người dùng trực tiếp vào innerHTML.
function makeElement(tag, text, className) {
    const element = document.createElement(tag);

    element.textContent = String(text ?? "");

    if (className) {
        element.className = className;
    }

    return element;
}

// =====================================================
// THỐNG KÊ KHÁCH HÀNG
// =====================================================

function renderCustomerStats() {

    document.getElementById("totalCustomers").textContent =
        customers.length;

    ["loyal", "new", "inactive"].forEach(function (group) {

        const count = customers.filter(function (customer) {
            return getCustomerGroup(customer) === group;
        }).length;

        const targetIds = {
            loyal: "loyalCustomers",
            new: "newCustomers",
            inactive: "inactiveCustomers"
        };

        document.getElementById(
            targetIds[group]
        ).textContent = count;
    });
}

// =====================================================
// HIỂN THỊ BẢNG KHÁCH HÀNG
// =====================================================

function renderCustomerTable() {

    const search = document.getElementById(
        "customerSearch"
    ).value.trim().toLocaleLowerCase("vi");

    const filter = document.getElementById(
        "customerFilter"
    ).value;

    const tbody = document.getElementById(
        "customerTableBody"
    );

    tbody.replaceChildren();

    const filtered = customers.filter(function (customer) {

        const searchable = [
            customer.name,
            customer.phone,
            customer.email
        ].join(" ").toLocaleLowerCase("vi");

        const matchesSearch = searchable.includes(search);

        const matchesGroup =
            filter === "all" ||
            getCustomerGroup(customer) === filter;

        return matchesSearch && matchesGroup;
    });

    if (filtered.length === 0) {
        const row = document.createElement("tr");
        const cell = makeElement(
            "td",
            "Không tìm thấy khách hàng phù hợp.",
            "customer-empty"
        );

        cell.colSpan = 8;
        row.appendChild(cell);
        tbody.appendChild(row);
        return;
    }

    filtered.forEach(function (customer) {

        const row = document.createElement("tr");

        row.appendChild(
            makeElement(
                "td",
                "KH" + String(customer.id).padStart(3, "0")
            )
        );

        const personCell = document.createElement("td");
        const person = makeElement("div", "", "customer-person");
        const avatar = makeElement(
            "div",
            customer.name.trim().charAt(0).toUpperCase(),
            "customer-avatar"
        );

        const info = document.createElement("div");
        info.appendChild(makeElement("strong", customer.name));
        info.appendChild(
            makeElement("small", customer.email || "Chưa có email")
        );

        person.appendChild(avatar);
        person.appendChild(info);
        personCell.appendChild(person);
        row.appendChild(personCell);

        row.appendChild(
            makeElement("td", customer.phone || "Chưa có")
        );

        row.appendChild(
            makeElement("td", customer.orders)
        );

        row.appendChild(
            makeElement("td", formatMoney(customer.spent))
        );

        row.appendChild(
            makeElement("td", formatDate(customer.last))
        );

        const group = getCustomerGroup(customer);
        const groupCell = document.createElement("td");

        groupCell.appendChild(
            makeElement(
                "span",
                getGroupLabel(group),
                "customer-badge " + group
            )
        );

        row.appendChild(groupCell);

        const actionCell = document.createElement("td");
        const actions = makeElement("div", "", "customer-actions");

        const viewBtn = makeElement(
            "button", "Xem", "customer-action-btn"
        );
        viewBtn.type = "button";
        viewBtn.addEventListener("click", function () {
            openCustomerDetail(customer.id);
        });

        const editBtn = makeElement(
            "button", "Sửa", "customer-action-btn"
        );
        editBtn.type = "button";
        editBtn.addEventListener("click", function () {
            openCustomerForm(customer.id);
        });

        actions.appendChild(viewBtn);
        actions.appendChild(editBtn);
        if (canDeleteCustomers) {
            const deleteBtn = makeElement("button", "Xóa", "customer-action-btn danger");
            deleteBtn.type = "button";
            deleteBtn.addEventListener("click", function () {
                deleteCustomer(customer.id, customer.name, customer.orders);
            });
            actions.appendChild(deleteBtn);
        }
        actionCell.appendChild(actions);
        row.appendChild(actionCell);

        tbody.appendChild(row);
    });
}

// =====================================================
// POPUP THÊM VÀ CHỈNH SỬA
// =====================================================

const customerModal = document.getElementById("customerModal");
const customerForm = document.getElementById("customerForm");

function openCustomerForm(id = null) {

    editingCustomerId = id;
    customerForm.reset();

    const customer = customers.find(function (item) {
        return item.id === id;
    });

    document.getElementById("customerModalTitle").textContent =
        customer ? "Chỉnh sửa khách hàng" : "Thêm khách hàng";
    document.getElementById("customerId").value = customer ? String(customer.id) : "";

    if (customer) {
        document.getElementById("customerName").value =
            customer.name;

        document.getElementById("customerPhone").value =
            customer.phone;

        document.getElementById("customerEmail").value =
            customer.email;

        document.getElementById("customerAddress").value =
            customer.address;
    }

    customerModal.classList.add("show");
    document.getElementById("customerName").focus();
}

function closeCustomerForm() {
    customerModal.classList.remove("show");
}

async function deleteCustomer(id, name, orders) {
    const extra = orders > 0
        ? " Khách này đã có " + orders + " đơn hoàn tất. Đơn hàng sẽ được giữ nguyên, chỉ gỡ liên kết khách hàng."
        : "";
    const ok = window.SalesUI && SalesUI.confirm
        ? await SalesUI.confirm("Xóa khách hàng \"" + name + "\"?" + extra)
        : window.confirm("Xóa khách hàng \"" + name + "\"?" + extra);
    if (!ok) return;
    const form = document.createElement("form");
    form.method = "post";
    form.action = "customers.php";
    [["csrf", customerCsrf], ["action", "delete"], ["customer_id", String(id)]].forEach(function (pair) {
        const input = document.createElement("input");
        input.type = "hidden";
        input.name = pair[0];
        input.value = pair[1];
        form.appendChild(input);
    });
    document.body.appendChild(form);
    form.submit();
}

document.getElementById("addCustomerBtn")
    .addEventListener("click", function () {
        openCustomerForm();
    });

document.getElementById("closeCustomerModal")
    .addEventListener("click", closeCustomerForm);

document.getElementById("cancelCustomerBtn")
    .addEventListener("click", closeCustomerForm);

customerForm.addEventListener("submit", function (event) {
    const name = document.getElementById("customerName").value.trim();
    const emailInput = document.getElementById("customerEmail");
    if (!name) {
        event.preventDefault();
        SalesUI.notify("Vui lòng nhập tên khách hàng.");
        return;
    }
    if (emailInput.value.trim() && !emailInput.checkValidity()) {
        event.preventDefault();
        SalesUI.notify("Email không đúng định dạng.");
    }
});

// =====================================================
// POPUP CHI TIẾT KHÁCH HÀNG
// =====================================================

const detailModal = document.getElementById(
    "customerDetailModal"
);

function addDetailLine(container, label, value) {

    const line = makeElement(
        "div", "", "customer-detail-line"
    );

    line.appendChild(makeElement("span", label));
    line.appendChild(makeElement("strong", value));

    container.appendChild(line);
}

function openCustomerDetail(id) {

    const customer = customers.find(function (item) {
        return item.id === id;
    });

    if (!customer) return;

    const container = document.getElementById(
        "customerDetailContent"
    );

    container.replaceChildren();

    addDetailLine(container, "Họ tên", customer.name);
    addDetailLine(container, "Điện thoại", customer.phone || "Chưa có");
    addDetailLine(container, "Email", customer.email || "Chưa có");
    addDetailLine(container, "Địa chỉ", customer.address || "Chưa có");
    addDetailLine(container, "Số đơn hàng", customer.orders);
    addDetailLine(
        container,
        "Tổng chi tiêu",
        formatMoney(customer.spent)
    );

    addDetailLine(
        container,
        "Lần mua gần nhất",
        formatDate(customer.last)
    );

    const heading = makeElement(
        "h4",
        "Sản phẩm từng mua"
    );

    heading.style.marginTop = "22px";
    container.appendChild(heading);

    if (customer.history.length === 0) {
        container.appendChild(
            makeElement("p", "Chưa có đơn hoàn tất đã thanh toán.")
        );
    } else {
        const list = makeElement(
            "ul", "", "customer-history-list"
        );

        customer.history.forEach(function (name) {
            list.appendChild(makeElement("li", name));
        });

        container.appendChild(list);
    }

    detailModal.classList.add("show");
}

function closeCustomerDetail() {
    detailModal.classList.remove("show");
}

document.getElementById("closeCustomerDetail")
    .addEventListener("click", closeCustomerDetail);

document.getElementById("detailCloseBtn")
    .addEventListener("click", closeCustomerDetail);


function renderCustomerSelect() {

    const select = document.getElementById(
        "aiCustomerSelect"
    );

    const previousValue = select.value;

    select.replaceChildren();

    customers.forEach(function (customer) {

        const option = document.createElement("option");
        option.value = String(customer.id);
        option.textContent = customer.name;

        select.appendChild(option);
    });

    if (customers.some(function (customer) {
        return String(customer.id) === previousValue;
    })) {
        select.value = previousValue;
    }
}

function fillRecommendBox(container, items) {
    container.replaceChildren();
    if (!items || !items.length) {
        container.appendChild(makeElement("p", "Chưa có gợi ý phù hợp."));
        return;
    }
    items.forEach(function (item) {
        const row = makeElement("div", "", "customer-ai-item");
        row.appendChild(makeElement("span", item.name));
        row.appendChild(makeElement("strong", item.reason || ""));
        container.appendChild(row);
    });
}

let recommendVersion = 0;
function renderRecommendations() {
    const id = Number(document.getElementById("aiCustomerSelect").value);
    const customer = customers.find(function (item) { return item.id === id; });
    const container = document.getElementById("personalRecommendations");
    container.replaceChildren();
    if (!customer) {
        container.appendChild(makeElement("p", "Chưa có khách hàng."));
        return;
    }
    const history = customer.history || [];
    container.appendChild(makeElement("p", "Đã mua: " + (history.join(", ") || "Chưa có đơn hoàn tất")));
    const version = ++recommendVersion;
    fetch("api/ai_recommend.php?customer_id=" + encodeURIComponent(String(customer.id)), { credentials: "same-origin", cache: "no-store" })
        .then(function (response) { return response.json().then(function (data) { return { response: response, data: data }; }); })
        .then(function (result) {
            if (version !== recommendVersion) return;
            if (!result.response.ok || !result.data.ok) throw new Error(result.data.message || "Chưa có gợi ý.");
            fillRecommendBox(container, result.data.items);
            if (history.length) {
                container.insertBefore(makeElement("p", "Đã mua: " + history.join(", ")), container.firstChild);
            }
        })
        .catch(function (err) {
            if (version !== recommendVersion) return;
            container.appendChild(makeElement("p", err.message || "Chưa thể tải gợi ý."));
        });
}

function renderStoreTrends() {
    const box = document.getElementById("storeTrendRecommendations");
    if (!box) return;
    box.textContent = "Đang tải xu hướng cửa hàng...";
    fetch("api/ai_recommend.php", { credentials: "same-origin", cache: "no-store" })
        .then(function (response) { return response.json().then(function (data) { return { response: response, data: data }; }); })
        .then(function (result) {
            if (!result.response.ok || !result.data.ok) throw new Error(result.data.message || "Chưa có xu hướng.");
            fillRecommendBox(box, result.data.items);
        })
        .catch(function (err) {
            box.replaceChildren();
            box.appendChild(makeElement("p", err.message || "Chưa thể tải xu hướng."));
        });
}

document.getElementById("aiCustomerSelect")
    .addEventListener("change", renderRecommendations);

// =====================================================
// KHỞI TẠO
// =====================================================

function renderAll() {
    renderCustomerStats();
    renderCustomerTable();
    renderCustomerSelect();
    renderRecommendations();
}

document.getElementById("customerSearch")
    .addEventListener("input", renderCustomerTable);

document.getElementById("customerFilter")
    .addEventListener("change", renderCustomerTable);

renderAll();
renderStoreTrends();
</script>
</body>
</html>
