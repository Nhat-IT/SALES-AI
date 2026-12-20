<?php
// includes/header.php
require_once __DIR__ . '/permissions.php';

$pageTitles = [
    'dashboard.php' => ui('Tổng quan','Overview'),
    'products.php' => ui('Quản lý sản phẩm','Products'),
    'barcodes.php' => ui('Quản lý mã vạch','Barcode management'),
    'purchase_recommendations.php' => ui('Đề xuất nhập hàng','Replenishment recommendations'),
    'categories.php' => ui('Quản lý danh mục','Categories'),
    'customers.php' => ui('Quản lý khách hàng','Customers'),
    'suppliers.php' => ui('Quản lý nhà cung cấp','Suppliers'),
    'sales.php' => ui('Bán hàng','Sales'),
    'sales_history.php' => ui('Hóa đơn đã bán','Invoice history'),
    'purchases.php' => ui('Nhập hàng','Purchases'),
    'inventory.php' => ui('Quản lý kho','Inventory'),
    'forecasts.php' => ui('Dự báo nhu cầu AI','AI demand forecasting'),
    'reports.php' => ui('Báo cáo thống kê','Reports'),
    'help_center.php' => ui('Trung tâm trợ giúp & A&Q','Help Center & FAQ'),
    'users.php' => ui('Quản lý người dùng','User management'),
    'settings.php' => ui('Cài đặt cửa hàng','Settings'),
    'profile.php' => ui('Hồ sơ cá nhân','My profile'),
    'profile_review.php' => ui('Duyệt hồ sơ','Profile approvals'),
    'super_admin.php' => ui('Tổng quan hệ thống','System dashboard'),
    'root_stores.php' => ui('Quản lý cửa hàng','Store management'),
    'root_activity.php' => ui('Lịch sử hoạt động','Activity history'),
    'root_backups.php' => ui('Sao lưu & khôi phục','Backup & restore'),
    'root_preview.php' => ui('Xem thử cửa hàng','Store interface preview'),
    'appearance.php' => ui('Giao diện cá nhân','Appearance'),
];

$currentPage = basename($_SERVER['PHP_SELF']);

$pageTitle = $pageTitles[$currentPage] ?? 'SALES AI';
?>

<meta name="sales-account-name" content="<?=sales_escape((string)($_SESSION['full_name']??$_SESSION['username']??''))?>"><meta name="sales-base" content="<?=sales_escape(sales_app_base())?>"><meta name="sales-csrf" content="<?=sales_csrf_token()?>"><script>window.SALES_LOCALE=<?=json_encode(sales_locale(), JSON_THROW_ON_ERROR)?>;</script><script src="assets/js/money.js?v=20261215"></script><script src="assets/js/session_lock.js" defer></script><script src="assets/js/notifications.js" defer></script><script src="assets/js/account_menu.js?v=20261218c" defer></script><script src="assets/js/locale_legacy.js?v=20261215" defer></script>
<header class="topbar" data-sales-user="<?= (int)($_SESSION['user_id'] ?? 0) ?>">

    <div class="topbar-left">

        <!-- Nút thu gọn sidebar -->
        <button
            type="button"
            class="sidebar-toggle"
            id="sidebarToggle"
            aria-label="<?=ui('Thu gọn menu','Toggle navigation')?>"
        >
            ☰
        </button>

        <div class="page-heading">
            <h1><?= $pageTitle ?></h1>
            <p><?=ui('Hệ thống quản lý bán hàng thông minh','Sales management system')?></p>

        </div>

    </div>

    <?php if(sales_role()!=='super_admin' && !empty($_SESSION['store_name'])): ?>
    <div class="sales-topbar-store" aria-label="<?=ui('Cửa hàng hiện tại','Current store')?>"><div class="sales-store-pill"><span aria-hidden="true">🏬</span><span class="sales-store-identity"><small><?=ui('CỬA HÀNG','STORE')?></small><strong><?=sales_escape((string)$_SESSION['store_name'])?></strong></span><?php if(($_SESSION['store_status']??'')==='suspended'):?><span class="sales-store-paused"><?=ui('Tạm khóa – chỉ xem','Suspended – read only')?></span><?php endif;?></div></div>
    <?php endif; ?>

    <div class="topbar-right">

        <!-- Tìm kiếm giao diện -->
        <?php if(sales_role()!=='super_admin'): ?><form class="topbar-search" id="globalSearchForm" role="search">
            <span>⌕</span>
            <input
                type="text"
                id="globalSearchInput"
                placeholder="<?=ui('Tìm trang chức năng…','Find a page…')?>"
                aria-label="<?=ui('Tìm kiếm','Search')?>"
            >
        </form><?php endif; ?>

        <!-- Thông báo -->
        <button
            type="button"
            class="topbar-icon-button"
            id="salesNotificationButton" data-empty="<?=ui('Chưa có thông báo mới.','No new notifications.')?>"
            aria-label="<?=ui('Thông báo','Notifications')?>"
            title="<?=ui('Thông báo','Notifications')?>"
        >
            <svg aria-hidden="true" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9m-8 12a2 2 0 0 0 4 0"/></svg>

            <span id="salesNotificationCount" class="sales-unread-dot" hidden></span>
        </button>
        <div id="salesNotificationPanel" class="sales-notification-panel" hidden role="region" aria-label="<?=ui('Thông báo tài khoản','Account notifications')?>"><div class="sales-notification-head"><strong><?=ui('Thông báo','Notifications')?></strong><button type="button" id="salesNotificationReadAll"><?=ui('Đã đọc tất cả','Mark all read')?></button></div><div id="salesNotificationItems"></div></div>

        <!-- Tài khoản -->
        <button type="button" class="topbar-user" id="salesAccountButton" aria-expanded="false" aria-controls="salesAccountMenu" style="border:0;background:transparent;cursor:pointer;text-align:left">

            <div class="topbar-avatar">
                <?php $avatarInitial=htmlspecialchars(strtoupper(mb_substr((string)($_SESSION['full_name'] ?? $_SESSION['username'] ?? '?'),0,1)),ENT_QUOTES,'UTF-8'); if(sales_avatar_src()):?><img class="sales-person-photo" src="<?=sales_escape(sales_avatar_src())?>" alt="Avatar" loading="lazy" onerror="this.hidden=true;this.nextElementSibling.hidden=false"><span hidden><?=$avatarInitial?></span><?php else:?><?=$avatarInitial?><?php endif;?>
            </div>

            <div class="topbar-user-info">
                <strong><?= htmlspecialchars((string)($_SESSION['full_name'] ?? $_SESSION['username'] ?? 'Chưa đăng nhập'), ENT_QUOTES, 'UTF-8') ?></strong>
                <span><?=ui_role(sales_role())?></span>
            </div>

            <span class="dropdown-arrow">⌄</span>

        </button>
        <div id="salesAccountMenu" class="sales-account-menu" hidden>
            <a href="<?=sales_escape(sales_url('profile.php'))?>"> <?=ui('Hồ sơ của tôi','My profile')?> </a>
            <a href="<?=sales_escape(sales_url('settings.php'))?>"> <?=ui('Cài đặt','Settings')?> </a>
            <button type="button" data-sales-lock-now class="sales-signout"><?=ui('Khóa màn hình','Lock screen')?></button>
            <form method="post" action="<?=sales_escape(sales_url('logout.php'))?>" data-sales-logout-confirm="1"><input type="hidden" name="csrf" value="<?=sales_csrf_token()?>"><button class="sales-signout" type="submit"><?=ui('Đăng xuất','Sign out')?></button></form>
        </div>
    </div>
</header>