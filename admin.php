<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/permissions.php';
require_roles(['store_admin']);

/** SALES AI – Admin dashboard: sử dụng kết nối PDO tập trung. */
require_roles(['store_admin']);
function e($value): string { return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
require_once __DIR__ . '/includes/database.php';
$pdo = null;
$connected = false;
$error = '';
try {
    $pdo = sales_db();
    $connected = true;
} catch (Throwable $ex) {
    error_log('SALES AI admin DB error: ' . $ex->getMessage());
    $error = 'Không thể kết nối cơ sở dữ liệu. Vui lòng kiểm tra MySQL và cấu hình PDO.';
}
$metrics = ['users'=>null,'active'=>null,'products'=>null,'orders'=>null,'revenue'=>null,'low_stock'=>null];
$recentUsers = [];
if ($connected) {
    try {
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $metrics['users'] = (int)$pdo->query('SELECT COUNT(*) FROM users WHERE store_id='.(int)sales_store_id())->fetchColumn();
        $metrics['active'] = (int)$pdo->query('SELECT COUNT(*) FROM users WHERE status = 1 AND store_id='.(int)sales_store_id())->fetchColumn();
        $metrics['products'] = (int)$pdo->query('SELECT COUNT(*) FROM products WHERE store_id='.(int)sales_store_id())->fetchColumn();
        $metrics['orders'] = (int)$pdo->query('SELECT COUNT(*) FROM sales_orders WHERE store_id='.(int)sales_store_id())->fetchColumn();
        $metrics['revenue'] = (float)$pdo->query("SELECT COALESCE(SUM(final_amount),0) FROM sales_orders WHERE payment_status IN ('paid','completed','success') AND order_status NOT IN ('cancelled','canceled') AND store_id=".(int)sales_store_id())->fetchColumn();
        $metrics['revenue'] = (float)$pdo->query("SELECT COALESCE(SUM(final_amount),0) FROM sales_orders WHERE payment_status IN ('paid','completed','success') AND order_status NOT IN ('cancelled','canceled') AND store_id=".(int)sales_store_id())->fetchColumn();
        $recentUsers = $pdo->query('SELECT user_id, full_name, username, role, status, created_at FROM users WHERE store_id='.(int)sales_store_id().' ORDER BY created_at DESC LIMIT 6')->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $ex) {
        $error = 'Không thể tải một số thống kê. Vui lòng kiểm tra cấu trúc bảng và kết nối CSDL.';
    }
}
$nav = [
 ['Tổng quan','admin.php','layout-dashboard'],
 ['Tài khoản & phân quyền','users.php','users'],
 ['Danh mục','categories.php','layers'],
 ['Sản phẩm','products.php','package'],
 ['Khách hàng','customers.php','contact'],
 ['Nhà cung cấp','suppliers.php','truck'],
 ['Bán hàng','sales.php','shopping-cart'],
 ['Nhập hàng','purchases.php','clipboard-list'],
 ['Kho hàng','inventory.php','warehouse'],
 ['Báo cáo','reports.php','chart'],
 ['Dự báo AI','forecasts.php','brain'],
 ['Cài đặt','settings.php','settings'],
 ['Duyệt hồ sơ','profile_review.php','users'],
];
$displayName = (string)($_SESSION['full_name'] ?? $_SESSION['username'] ?? 'Quản trị viên');
function fmt($n): string { return $n === null ? '—' : number_format((float)$n, 0, ',', '.'); }
?><!doctype html>
<html lang="<?=sales_locale()?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?=ui('Quản trị hệ thống','System administration')?> | SALES AI</title>
<style>
:root{--navy:#102d59;--navy2:#0c2244;--blue:#2563eb;--light:#f4f7fc;--ink:#152844;--muted:#73819a;--line:#e5ebf3;--white:#fff;--green:#0e9e77;--amber:#d58a12}*{box-sizing:border-box}body{margin:0;background:var(--light);color:var(--ink);font-family:Inter,system-ui,-apple-system,'Segoe UI',sans-serif;font-size:14px}a{text-decoration:none;color:inherit}button{font:inherit}.layout{display:flex;min-height:100vh}.sidebar{width:256px;flex-shrink:0;background:linear-gradient(180deg,var(--navy),var(--navy2));color:#c4d6f3;padding:24px 13px;position:sticky;top:0;height:100vh;overflow:auto}.brand{display:flex;align-items:center;gap:12px;color:white;font-size:21px;font-weight:800;letter-spacing:.3px;padding:3px 13px 25px}.brand-mark{background:#3278f6;border-radius:13px;padding:9px;font-size:19px}.nav-title{font-size:10px;letter-spacing:1.8px;text-transform:uppercase;color:#7fa1d0;padding:15px 14px 8px}.nav-link{display:flex;align-items:center;gap:12px;padding:11px 14px;border-radius:9px;margin:3px 0;font-weight:500;transition:.2s}.nav-link:hover,.nav-link.active{background:#2863bc;color:#fff}.nav-icon{width:20px;text-align:center;font-size:16px}.side-foot{margin:25px 10px 0;padding:14px;border:1px solid #3a5581;border-radius:12px;font-size:12px;line-height:1.6}.main{flex:1;min-width:0}.topbar{height:75px;background:white;border-bottom:1px solid var(--line);display:flex;align-items:center;justify-content:space-between;padding:0 34px;gap:12px}.crumb{color:var(--muted);font-size:13px}.crumb strong{color:var(--ink)}.profile{display:flex;align-items:center;gap:12px}.avatar{width:38px;height:38px;display:grid;place-items:center;border-radius:50%;background:#dceaff;color:#1b56b3;font-weight:800}.profile small{display:block;color:var(--muted);margin-top:3px}.content{padding:30px 34px;max-width:1600px;margin:auto}.heading{display:flex;justify-content:space-between;align-items:center;gap:16px;margin-bottom:23px}.heading h1{font-size:27px;margin:0 0 8px;font-weight:800}.heading p{color:var(--muted);margin:0}.pill{background:#eaf1ff;color:#245fba;border:1px solid #d3e3ff;padding:9px 12px;border-radius:30px;font-size:12px;font-weight:700}.stats{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:18px}.stat,.panel,.quick{background:white;border:1px solid var(--line);border-radius:14px;box-shadow:0 3px 14px #12284c08}.stat{padding:20px;min-height:138px}.stat-top{display:flex;justify-content:space-between;align-items:center;color:var(--muted);font-size:12px;font-weight:600}.stat-icon{font-size:20px;border-radius:10px;padding:9px;background:#eef4ff}.stat-value{font-size:29px;font-weight:800;margin:18px 0 6px}.stat-note{font-size:12px;color:var(--muted)}.section{margin-top:27px}.section-title{font-size:17px;font-weight:800;margin:0 0 15px}.quick-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:15px}.quick{display:flex;align-items:center;gap:14px;padding:18px;transition:.2s}.quick:hover{border-color:#9abfff;transform:translateY(-2px)}.quick .ico{width:44px;height:44px;display:grid;place-items:center;background:#edf4ff;border-radius:12px;font-size:23px}.quick b{display:block;font-size:13px}.quick small{display:block;color:var(--muted);margin-top:5px;line-height:1.4}.cols{display:grid;grid-template-columns:1.5fr 1fr;gap:20px}.panel{padding:23px}.panel-head{display:flex;justify-content:space-between;align-items:center;margin-bottom:17px;gap:10px}.panel-head h2{font-size:17px;margin:0}.text-link{color:var(--blue);font-weight:700;font-size:12px}.table-wrap{overflow-x:auto}table{border-collapse:collapse;width:100%;white-space:nowrap;text-align:left}th{font-size:11px;color:var(--muted);background:#f7f9fd}th,td{padding:13px 10px;border-bottom:1px solid var(--line)}td{font-size:12px}.tag{padding:5px 9px;border-radius:6px;font-size:11px;font-weight:700;background:#e8f7ef;color:#13805b}.tag.off{background:#fff0ed;color:#c65044}.notice{border-radius:10px;padding:13px 14px;background:#fff8e9;color:#8b601a;border:1px solid #f6e3b7;margin-bottom:18px;line-height:1.6}.note{color:var(--muted);font-size:12px;line-height:1.6}.rule{display:flex;align-items:flex-start;gap:11px;padding:13px 0;border-bottom:1px solid var(--line)}.rule:last-child{border-bottom:0}.rule i{font-style:normal;background:#eef4ff;padding:8px;border-radius:9px}.rule b{display:block;font-size:13px;margin-bottom:4px}.rule small{color:var(--muted);line-height:1.5;display:block}.empty{padding:25px 8px;color:var(--muted);text-align:center}.logout{border:1px solid #d7e2f3;padding:9px 12px;border-radius:8px;color:#335580;font-weight:600;font-size:12px}.logout:hover{background:#f1f5fb}.menu-toggle{display:none;background:none;border:0;font-size:23px;cursor:pointer}@media(max-width:1200px){.stats,.quick-grid{grid-template-columns:repeat(2,minmax(0,1fr))}.cols{grid-template-columns:1fr}}@media(max-width:760px){.sidebar{position:fixed;z-index:20;left:-270px;transition:left .2s}.sidebar.open{left:0}.menu-toggle{display:block}.topbar{padding:0 17px}.content{padding:22px 16px}.stats,.quick-grid{grid-template-columns:1fr 1fr;gap:11px}.heading{align-items:flex-start;flex-direction:column}.heading h1{font-size:23px}.stat{padding:14px;min-height:115px}.stat-value{font-size:23px}.quick{padding:13px;gap:9px}.quick .ico{width:36px;height:36px;font-size:19px}.profile .name{display:none}}@media(max-width:430px){.stats,.quick-grid{grid-template-columns:1fr}.pill{font-size:11px}}

body[data-sales-theme=dark]{--light:#101827;--ink:#edf2f7;--muted:#bdc8d7;--line:#34435b;--white:#1d293b;color-scheme:dark}
/* Dark mode: legacy page-specific surfaces and text. */
body[data-sales-theme=dark] .nav-title{color:#9ac8ff;}
body[data-sales-theme=dark] .avatar{background:#203552;color:#9ac8ff;}
body[data-sales-theme=dark] .pill{background:#203552;color:#9ac8ff;border:1px solid #526781;}
body[data-sales-theme=dark] .stat-icon{background:#1d293b;}
body[data-sales-theme=dark] .quick:hover{border-color:#526781;}
body[data-sales-theme=dark] .quick .ico{background:#203552;}
body[data-sales-theme=dark] th{background:#1d293b;}
body[data-sales-theme=dark] .tag{background:#1d293b;color:#9ac8ff;}
body[data-sales-theme=dark] .tag.off{background:#203552;color:#ffadb8;}
body[data-sales-theme=dark] .notice{background:#203552;color:#ffd29a;border:1px solid #526781;}
body[data-sales-theme=dark] .rule i{background:#1d293b;}
body[data-sales-theme=dark] .logout{border:1px solid #526781;color:#9ac8ff;}
body[data-sales-theme=dark] .logout:hover{background:#1d293b;}
@media(max-width:760px){.cols{grid-template-columns:minmax(0,1fr)}.cols>*,.panel{min-width:0;max-width:100%}.panel{overflow-x:auto}}
</style></head><body data-sales-user="<?= (int)$_SESSION['user_id']?>"><div class="layout">
<aside class="sidebar" id="sidebar"><div class="brand"><span class="brand-mark">🛒</span><span>SALES AI</span></div><div class="nav-title">QUẢN TRỊ HỆ THỐNG</div><nav>
<?php foreach ($nav as [$label,$href,$icon]): ?><a class="nav-link <?= $href==='admin.php'?'active':'' ?>" href="<?= e($href) ?>"><span class="nav-icon"><?= e(['layout-dashboard'=>'▦','users'=>'♙','layers'=>'▤','package'=>'▣','contact'=>'♧','truck'=>'🚚','shopping-cart'=>'🛒','clipboard-list'=>'▧','warehouse'=>'▥','chart'=>'▥','brain'=>'✧','settings'=>'⚙'][$icon]??'•') ?></span><?= e($label) ?></a><?php endforeach; ?>
</nav><div class="side-foot">🔒 <strong>Chế độ quản trị</strong><br>Chỉ tài khoản Admin được truy cập trang này.</div></aside>
<div class="main"><header class="topbar"><div style="display:flex;align-items:center;gap:13px"><button class="menu-toggle" aria-label="Mở menu" onclick="document.getElementById('sidebar').classList.toggle('open')">☰</button><span class="crumb">Hệ thống / <strong>Tổng quan quản trị</strong></span></div><div class="profile"><div class="avatar"><?= e(mb_strtoupper(mb_substr($displayName,0,1,'UTF-8'),'UTF-8')) ?></div><div class="name"><strong><?= e($displayName) ?></strong><small>Quản trị viên · Admin</small></div><form method="post" action="logout.php" data-sales-logout-confirm="1" style="margin:0"><input type="hidden" name="csrf" value="<?=e(sales_csrf_token())?>"><button class="logout" type="submit">Đăng xuất</button></form></div></header>
<main class="content"><div class="heading"><div><h1>Trung tâm quản trị</h1><p>Quản lý tài khoản, vận hành cửa hàng và giám sát hệ thống SALES AI.</p></div><span class="pill">● Quyền truy cập: Admin</span></div>
<?php if (!$connected): ?><div class="notice">⚠️ Chưa phát hiện kết nối PDO tới MySQL. Trang đang hiển thị bố cục quản trị, không tạo số liệu giả. Hãy kiểm tra <code>includes/database.php</code> và MySQL.</div><?php elseif ($error): ?><div class="notice">⚠️ <?= e($error) ?></div><?php endif; ?>
<div class="stats"><div class="stat"><div class="stat-top">TÀI KHOẢN <span class="stat-icon">👥</span></div><div class="stat-value"><?= fmt($metrics['users']) ?></div><div class="stat-note">Tổng số người dùng</div></div><div class="stat"><div class="stat-top">ĐANG HOẠT ĐỘNG <span class="stat-icon">✓</span></div><div class="stat-value"><?= fmt($metrics['active']) ?></div><div class="stat-note">Tài khoản đang mở</div></div><div class="stat"><div class="stat-top">SẢN PHẨM <span class="stat-icon">📦</span></div><div class="stat-value"><?= fmt($metrics['products']) ?></div><div class="stat-note">Sản phẩm trong hệ thống</div></div><div class="stat"><div class="stat-top">CẢNH BÁO KHO <span class="stat-icon">⚠️</span></div><div class="stat-value"><?= fmt($metrics['low_stock']) ?></div><div class="stat-note">Sản phẩm chạm mức tồn tối thiểu</div></div></div>
<section class="section"><h2 class="section-title">Truy cập nhanh</h2><div class="quick-grid"><a class="quick" href="users.php"><span class="ico">👥</span><span><b>Quản lý tài khoản</b><small>Tạo, khóa, phân quyền</small></span></a><a class="quick" href="settings.php"><span class="ico">⚙️</span><span><b>Cài đặt cửa hàng</b><small>Thông tin và lĩnh vực kinh doanh</small></span></a><a class="quick" href="reports.php"><span class="ico">📊</span><span><b>Báo cáo doanh thu</b><small>Theo thời gian, nhân viên</small></span></a><a class="quick" href="forecasts.php"><span class="ico">✦</span><span><b>Dự báo nhu cầu</b><small>Phân tích và đề xuất nhập</small></span></a></div></section>
<section class="section cols"><div class="panel"><div class="panel-head"><h2>Tài khoản mới nhất</h2><a class="text-link" href="users.php">Xem tất cả →</a></div><div class="table-wrap"><table><thead><tr><th>HỌ TÊN</th><th>TÊN ĐĂNG NHẬP</th><th>VAI TRÒ</th><th>TRẠNG THÁI</th></tr></thead><tbody><?php foreach ($recentUsers as $u): ?><tr><td><?= e($u['full_name']) ?></td><td><?= e($u['username']) ?></td><td><?= e(ucfirst($u['role'])) ?></td><td><span class="tag <?= (int)$u['status']===1?'':'off' ?>"><?= (int)$u['status']===1?'Hoạt động':'Đã khóa' ?></span></td></tr><?php endforeach; ?><?php if (!$recentUsers): ?><tr><td colspan="4" class="empty">Chưa có dữ liệu tài khoản để hiển thị.</td></tr><?php endif; ?></tbody></table></div><p class="note">Thêm, sửa, khóa hoặc xóa tài khoản thực hiện tại trang Quản lý tài khoản; mọi thao tác phải được kiểm tra quyền ở backend.</p></div>
<div class="panel"><div class="panel-head"><h2>Nguyên tắc phân quyền</h2><a class="text-link" href="users.php">Quản lý quyền →</a></div><div class="rule"><i>👑</i><span><b>Admin</b><small>Quản lý tài khoản, phân quyền và cấu hình hệ thống.</small></span></div><div class="rule"><i>🧑‍💼</i><span><b>Manager</b><small>Quản lý nghiệp vụ, kho, báo cáo và dự báo AI theo quyền được cấp.</small></span></div><div class="rule"><i>🧑‍💻</i><span><b>Employee</b><small>Tra cứu sản phẩm, bán hàng và thanh toán.</small></span></div><div class="rule"><i>🔐</i><span><b>Bảo vệ lịch sử giao dịch</b><small>Ưu tiên khóa tài khoản. Chỉ Admin có thể xóa vĩnh viễn khi đủ điều kiện.</small></span></div></div></section>
<section class="section"><div class="panel"><div class="panel-head"><h2>Trạng thái triển khai</h2></div><p class="note">Dashboard lấy dữ liệu đọc trực tiếp từ MySQL nếu có cấu hình PDO phù hợp. Các trang liên kết sử dụng đường dẫn dự kiến của dự án hiện tại; chức năng quản lý tài khoản, cài đặt, bán hàng và dự báo cần được triển khai/kiểm tra riêng ở backend. Không sử dụng trang này để thay thế bước kiểm thử phân quyền và bảo mật.</p></div></section>
<footer class="footer" style="padding:16px 34px;color:#73819a"><span>© 2026 SALES AI - Phạm Huỳnh Nhật Ý</span></footer></main></div></div><script>document.addEventListener('click',function(e){const s=document.getElementById('sidebar');if(window.innerWidth<=760&&s.classList.contains('open')&&!s.contains(e.target)&&!e.target.closest('.menu-toggle'))s.classList.remove('open')})</script><script src="assets/js/main.js"></script>
</body></html>
