<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/permissions.php';
require_roles(['store_admin']);

$storeId = sales_store_id();
$pdo = sales_db();
$storeQuery = $pdo->prepare("SELECT store_name,business_type,contact_phone,contact_email,address FROM stores WHERE store_id=? AND status IN ('active','suspended') LIMIT 1");
$storeQuery->execute([$storeId]);
$store = $storeQuery->fetch();
if (!$store) { http_response_code(404); exit('Không tìm thấy cửa hàng.'); }

$businessTypes = [
    'coffee' => ['name'=>'Cà phê / Đồ uống (F&B)', 'icon'=>'☕', 'categories'=>['Cà phê','Trà','Trà sữa','Sinh tố','Nước ép','Bánh ngọt','Topping','Bao bì']],
    'restaurant' => ['name'=>'Nhà hàng', 'icon'=>'🍽️', 'categories'=>['Món khai vị','Món chính','Món ăn kèm','Đồ uống','Tráng miệng','Combo']],
    'eatery' => ['name'=>'Quán ăn', 'icon'=>'🍜', 'categories'=>['Cơm','Bún và phở','Mì','Món thêm','Đồ uống','Combo']],
    'grocery' => ['name'=>'Tạp hóa', 'icon'=>'🛒', 'categories'=>['Thực phẩm','Đồ uống','Bánh kẹo','Đồ gia dụng','Hóa mỹ phẩm']],
    'materials' => ['name'=>'Vật liệu xây dựng', 'icon'=>'🧱', 'categories'=>['Xi măng','Sắt thép','Gạch','Cát và đá','Sơn','Thiết bị xây dựng']],
    'other' => ['name'=>'Lĩnh vực khác', 'icon'=>'🏪', 'categories'=>[]],
];
$currentType = isset($businessTypes[(string)$store['business_type']]) ? (string)$store['business_type'] : 'other';
$errors = [];
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!sales_check_csrf((string)($_POST['csrf_token'] ?? ''))) $errors[] = 'Phiên biểu mẫu không hợp lệ. Vui lòng tải lại trang.';
    if (($_SESSION['store_status'] ?? '') !== 'active') $errors[] = 'Cửa hàng đang tạm khóa, không thể thiết lập.';
    $selected = $_POST['categories'] ?? [];
    if (!is_array($selected)) $selected = [];
    $selected = array_values(array_unique(array_filter(array_map(static fn($v) => trim((string)$v), $selected), static fn($v) => $v !== '')));
    if (!$selected) $errors[] = 'Hãy chọn ít nhất một danh mục.';
    foreach ($selected as $name) if (mb_strlen($name) > 100) $errors[] = 'Tên danh mục không được quá 100 ký tự.';
    if (!$errors) {
        try {
            $pdo->beginTransaction();
            $find = $pdo->prepare('SELECT category_id,status FROM categories WHERE store_id=? AND category_name=? LIMIT 1 FOR UPDATE');
            $insert = $pdo->prepare('INSERT INTO categories(store_id,category_name,description,status) VALUES(?,?,NULL,1)');
            $restore = $pdo->prepare('UPDATE categories SET status=1 WHERE store_id=? AND category_id=?');
            foreach ($selected as $name) {
                $find->execute([$storeId, $name]);
                $existing = $find->fetch();
                if ($existing && !(int)$existing['status']) $restore->execute([$storeId, (int)$existing['category_id']]);
                elseif (!$existing) $insert->execute([$storeId, $name]);
            }
            sales_audit('store.onboarding.completed', $storeId, 'stores', $storeId, ['category_count'=>count($selected)], true);
            $pdo->commit();
            header('Location: dashboard.php', true, 303);
            exit;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log('Store onboarding: ' . $e->getMessage());
            $errors[] = 'Không thể lưu danh mục. Vui lòng thử lại.';
        }
    }
}
$csrf = sales_csrf_token();
$defaultCategories = $businessTypes[$currentType]['categories'];
?><!doctype html>
<html lang="vi"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Thiết lập cửa hàng | SALES AI</title>
<style>
*{box-sizing:border-box}body{margin:0;background:#f3f6fb;color:#172b4d;font-family:Arial,"Segoe UI",sans-serif}.topbar{background:#15325d;color:#fff;padding:20px clamp(20px,5vw,70px);display:flex;justify-content:space-between;align-items:center;gap:16px}.brand{display:flex;align-items:center;gap:13px}.brand-icon{background:#2563eb;border-radius:12px;padding:12px;font-size:24px}.brand h1{font-size:20px;margin:0 0 4px}.brand p,.topbar-label{margin:0;color:#cbd5e1;font-size:12px}.wrap{max-width:900px;margin:34px auto;padding:0 18px}.intro{text-align:center;margin-bottom:25px}.intro h2{font-size:28px;margin:0 0 9px}.intro p{color:#64748b;line-height:1.6}.card{background:#fff;border:1px solid #e2e8f0;border-radius:16px;box-shadow:0 8px 30px #0f172a0d;overflow:hidden}.card-body{padding:28px}.store{display:flex;align-items:center;gap:15px;background:#eff6ff;border-radius:12px;padding:17px;margin-bottom:24px}.store-icon{font-size:29px;background:#dbeafe;border-radius:11px;padding:10px}.store strong{display:block;font-size:19px}.muted{color:#64748b;font-size:13px;line-height:1.6}.business{display:flex;align-items:center;gap:14px;border:1px solid #bfdbfe;background:#f8fbff;border-radius:12px;padding:15px;margin:18px 0 25px}.business-icon{font-size:28px}.business strong{display:block;margin-top:4px}.section-title{font-size:18px;margin:0 0 7px}.categories{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:11px;margin-top:16px}.category{display:flex;align-items:center;gap:10px;padding:14px;border:1px solid #e2e8f0;border-radius:10px;background:#f8fafc;cursor:pointer}.category:has(input:checked){border-color:#2563eb;background:#eff6ff}.category input{width:17px;height:17px;accent-color:#2563eb}.custom{display:flex;gap:10px;margin-top:18px}.custom input{flex:1;min-width:0;padding:12px;border:1px solid #dbe3ef;border-radius:9px}.custom button,.primary{border:0;border-radius:9px;padding:12px 18px;background:#2563eb;color:#fff;font-weight:700;cursor:pointer}.footer{display:flex;justify-content:flex-end;padding:18px 28px;border-top:1px solid #e2e8f0}.error{background:#fef2f2;border:1px solid #fecaca;color:#b91c1c;border-radius:9px;padding:12px;margin-bottom:17px;font-size:13px}.note{margin-top:19px;font-size:12px;color:#64748b;line-height:1.6}@media(max-width:600px){.topbar-label{display:none}.wrap{margin-top:20px}.card-body{padding:19px}.categories{grid-template-columns:1fr}.custom{flex-direction:column}.footer{padding:15px 19px}.footer button{width:100%}}
</style></head><body>
<header class="topbar"><div class="brand"><div class="brand-icon">☕</div><div><h1>SALES AI</h1><p>Thiết lập cửa hàng lần đầu</p></div></div><div class="topbar-label">ONBOARDING</div></header>
<main class="wrap"><div class="intro"><h2>Hoàn thiện thiết lập cửa hàng</h2><p>Chọn các danh mục phù hợp để bắt đầu quản lý sản phẩm và bán hàng.</p></div><section class="card"><div class="card-body">
<div class="store"><div class="store-icon">🏪</div><div><span class="muted">Tên cửa hàng</span><strong><?=sales_escape((string)$store['store_name'])?></strong></div></div>
<div class="business"><div class="business-icon"><?=sales_escape($businessTypes[$currentType]['icon'])?></div><div><span class="muted">Lĩnh vực kinh doanh đã chọn</span><strong><?=sales_escape($businessTypes[$currentType]['name'])?></strong></div></div>
<?php foreach ($errors as $error): ?><div class="error" role="alert"><?=sales_escape($error)?></div><?php endforeach; ?>
<form method="post" id="onboardingForm"><input type="hidden" name="csrf_token" value="<?=sales_escape($csrf)?>"><h3 class="section-title">Danh mục đề xuất</h3><p class="muted">Các danh mục được đề xuất theo lĩnh vực. Bạn có thể bỏ chọn hoặc thêm danh mục riêng.</p><div class="categories" id="categoryList"><?php foreach ($defaultCategories as $name): ?><label class="category"><input type="checkbox" name="categories[]" value="<?=sales_escape($name)?>" checked><span><?=sales_escape($name)?></span></label><?php endforeach; ?></div><div class="custom"><input id="customCategory" maxlength="100" placeholder="Nhập danh mục khác..."><button type="button" id="addCategory">+ Thêm</button></div><p class="note">Danh mục hiện có của cửa hàng sẽ không bị xóa hoặc ghi đè. Hệ thống chỉ thêm lựa chọn mới và khôi phục danh mục cùng tên đang ẩn.</p></div><div class="footer"><button class="primary" type="submit">Lưu danh mục và bắt đầu →</button></div></form></section></main>
<script>const input=document.getElementById('customCategory'),list=document.getElementById('categoryList');document.getElementById('addCategory').addEventListener('click',()=>{const name=input.value.trim();if(!name)return;const exists=[...list.querySelectorAll('input')].some(x=>x.value.toLocaleLowerCase('vi')===name.toLocaleLowerCase('vi'));if(exists){input.focus();return}const label=document.createElement('label');label.className='category';label.innerHTML='<input type="checkbox" name="categories[]" checked><span></span>';label.querySelector('input').value=name;label.querySelector('span').textContent=name;list.append(label);input.value='';input.focus()});document.getElementById('onboardingForm').addEventListener('submit',e=>{if(!list.querySelector('input:checked')){e.preventDefault();alert('Hãy chọn ít nhất một danh mục.')}});</script></body></html>
