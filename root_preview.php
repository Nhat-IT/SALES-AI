<?php
declare(strict_types=1);
require_once __DIR__.'/includes/permissions.php';require_super_admin();
if (!in_array($_SERVER['REQUEST_METHOD']??'GET',['GET','HEAD'],true)) {header('Allow: GET, HEAD');http_response_code(405);exit;}
// Dedicated, static preview. Do not include business pages, call their APIs or impersonate a tenant.
$views=[
 'dashboard'=>['Tổng quan','Overview',[]],
 'products'=>['Sản phẩm','Products',[['Mã sản phẩm','SKU'],['Tên sản phẩm','Product'],['Danh mục','Category'],['Giá bán','Price'],['Tồn kho','Stock']]],
 'categories'=>['Danh mục','Categories',[['Tên danh mục','Category'],['Mô tả','Description'],['Trạng thái','Status']]],
 'customers'=>['Khách hàng','Customers',[['Tên khách hàng','Customer'],['Điện thoại','Phone'],['Email','Email']]],
 'suppliers'=>['Nhà cung cấp','Suppliers',[['Tên nhà cung cấp','Supplier'],['Liên hệ','Contact'],['Trạng thái','Status']]],
 'sales'=>['Bán hàng','Sales',[['Mã đơn','Order no.'],['Khách hàng','Customer'],['Tổng tiền','Total'],['Trạng thái','Status']]],
 'purchases'=>['Nhập hàng','Purchases',[['Mã phiếu','Purchase no.'],['Nhà cung cấp','Supplier'],['Tổng tiền','Total']]],
 'inventory'=>['Kho hàng','Inventory',[['Sản phẩm','Product'],['Tồn kho','Stock'],['Đề xuất nhập','Reorder suggestion']]],
 'forecasts'=>['Dự báo AI','AI forecasting',[['Sản phẩm','Product'],['Kỳ dự báo','Period'],['Số lượng dự báo','Forecast quantity']]],
 'reports'=>['Báo cáo','Reports',[['Thời gian','Period'],['Số đơn','Orders'],['Doanh thu','Revenue']]],
 'users'=>['Người dùng','Users',[['Họ tên','Name'],['Tên đăng nhập','Username'],['Vai trò','Role'],['Trạng thái','Status']]],
];
$key=$_GET['view']??'dashboard';if (!is_string($key)||!isset($views[$key])) {http_response_code(404);require __DIR__.'/404.php';exit;}
[$vi,$en,$cols]=$views[$key];
?>
<!doctype html><html lang="<?=sales_locale()?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?=ui('Xem thử cửa hàng','Store interface preview')?> | SALES AI</title><link rel="stylesheet" href="assets/css/style.css"><link rel="stylesheet" href="assets/css/session_extras.css?v=20261122v4"></head><body><div class="app-container">
<aside class="sidebar" id="sidebar"><div class="sidebar-brand"><div class="brand-logo">AI</div><div class="brand-text"><h2>SALES AI</h2><p><?=ui('Xem thử cửa hàng','Store interface preview')?></p></div></div><nav class="sidebar-menu" aria-label="<?=ui('Các trang xem thử','Preview pages')?>">
<?php foreach($views as $slug=>[$v,$n]):?><a class="menu-item <?=$slug===$key?'active':''?>" <?=$slug===$key?'aria-current="page"':''?> href="root_preview.php?view=<?=$slug?>"><span class="menu-icon" aria-hidden="true">▦</span><span class="menu-text"><?=ui($v,$n)?></span></a><?php endforeach;?><a class="menu-item" href="super_admin.php"><span class="menu-icon" aria-hidden="true">↩</span><span class="menu-text"><?=ui('Về quản trị gốc','Back to root administration')?></span></a></nav></aside><div class="sales-sidebar-backdrop" id="salesSidebarBackdrop" hidden></div>
<main class="main-content"><?php include __DIR__.'/includes/header.php';?><div class="page-content">
<section class="root-hero"><div><span class="root-eyebrow"><?=ui('CHỈ XEM · KHÔNG CÓ DỮ LIỆU','READ ONLY · NO DATA')?></span><h2><?=ui($vi,$en)?></h2><p><?=ui('Bố cục xem thử độc lập. Không có dữ liệu hoặc quyền thao tác của bất kỳ cửa hàng nào.','Standalone interface preview. No store data or business actions are available.')?></p></div></section>
<?php if($key==='dashboard'):?><section class="stats-grid"><?php foreach([['Doanh thu hôm nay','Revenue today'],['Đơn hàng hôm nay','Orders today'],['Sản phẩm đã bán','Items sold'],['Sản phẩm tồn kho','Items in stock']] as [$v,$n]):?><article class="stat-card"><div class="stat-card-top"><span class="stat-title"><?=ui($v,$n)?></span></div><strong class="stat-value">—</strong></article><?php endforeach;?></section><?php endif;?>
<section class="sales-profile-panel"><h2><?=ui($key==='dashboard'?'Đơn hàng gần đây':$vi,$key==='dashboard'?'Recent orders':$en)?></h2><div class="sales-table-scroll"><table class="sales-review-table"><thead><tr><?php foreach(($cols?:$views['sales'][2]) as [$v,$n]):?><th scope="col"><?=ui($v,$n)?></th><?php endforeach;?></tr></thead><tbody><tr><td colspan="<?=count($cols?:$views['sales'][2])?>" class="preview-empty"><?=ui('Không có dữ liệu trong bản xem thử.','No data in this preview.')?></td></tr></tbody></table></div></section></div><?php include __DIR__.'/includes/footer.php';?></main></div><script src="assets/js/main.js"></script></body></html>
