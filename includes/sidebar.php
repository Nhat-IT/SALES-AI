<?php
// includes/sidebar.php

require_once __DIR__ . '/permissions.php';
$currentPage = basename($_SERVER['PHP_SELF']);

$menuItems = [
    [
        'name' => ui('Tổng quan','Overview'),
        'icon' => '⌂',
        'url' => 'dashboard.php'
    ],
    [
        'name' => ui('Sản phẩm','Products'),
        'icon' => '▦',
        'url' => 'products.php'
    ],
    [
        'name' => ui('Mã vạch','Barcodes'),
        'icon' => '▥',
        'url' => 'barcodes.php'
    ],
    [
        'name' => ui('Danh mục','Categories'),
        'icon' => '▤',
        'url' => 'categories.php'
    ],
    [
        'name' => ui('Khách hàng','Customers'),
        'icon' => '♙',
        'url' => 'customers.php'
    ],
    [
        'name' => ui('Nhà cung cấp','Suppliers'),
        'icon' => '♧',
        'url' => 'suppliers.php'
    ],
    [
        'name' => ui('Bán hàng','Sales'),
        'icon' => '🛒',
        'url' => 'sales.php'
    ],
    [
        'name' => ui('Hóa đơn đã bán','Invoice history'),
        'icon' => '▤',
        'url' => 'sales_history.php'
    ],
    [
        'name' => ui('Nhập hàng','Purchases'),
        'icon' => '⇩',
        'url' => 'purchases.php'
    ],
    [
        'name' => ui('Kho hàng','Inventory'),
        'icon' => '▣',
        'url' => 'inventory.php'
    ],
    [
        'name' => ui('Dự báo AI','AI forecasting'),
        'icon' => '✦',
        'url' => 'forecasts.php'
    ],
    [
        'name' => ui('Báo cáo','Reports'),
        'icon' => '▥',
        'url' => 'reports.php'
    ],
    [
        'name' => ui('Người dùng','Users'),
        'icon' => '♙',
        'url' => 'users.php'
    ],
];
if (sales_role()==='super_admin') { $menuItems=array_map(static fn($m)=>['name'=>ui($m[0],$m[1]),'url'=>$m[2],'icon'=>$m[3]],sales_root_menu()); }
if(sales_role()==='store_admin') $menuItems[]=['name'=>ui('Duyệt hồ sơ','Profile approvals'),'url'=>'profile_review.php','icon'=>'✓'];
$menuGroups = [
    ['title'=>ui('TỔNG QUAN','OVERVIEW'),'urls'=>['dashboard.php']],
    ['title'=>ui('BÁN HÀNG','SALES'),'urls'=>['sales.php','sales_history.php','customers.php']],
    ['title'=>ui('QUẢN LÝ HÀNG HÓA','PRODUCT MANAGEMENT'),'urls'=>['products.php','categories.php','barcodes.php','purchases.php','inventory.php','suppliers.php']],
    ['title'=>ui('BÁO CÁO VÀ DỰ BÁO','REPORTS AND FORECASTS'),'urls'=>['forecasts.php','reports.php']],
    ['title'=>ui('QUẢN LÝ HỆ THỐNG','SYSTEM MANAGEMENT'),'urls'=>['users.php','profile_review.php']],
];
if (sales_role()!=='super_admin') {
    $order = array_merge(...array_column($menuGroups, 'urls'));
    usort($menuItems, static fn($a,$b)=>array_search($a['url'],$order,true)<=>array_search($b['url'],$order,true));
}

?>

<aside class="sidebar" id="sidebar" aria-label="<?=ui('Điều hướng chính','Main navigation')?>">

    <!-- Logo -->
    <div class="sidebar-brand">
        <div class="brand-logo" style="background:none">
            <img src="assets/img/icon-192.png" alt="SALES AI" style="width:42px;height:42px;border-radius:10px">
        </div>

        <div class="brand-text">
            <h2>SALES AI</h2>
            <p><?=ui('Quản lý bán hàng thông minh','Sales management')?></p>
        </div>
    </div>

    <!-- Menu -->
    <nav class="sidebar-menu">

        <?php if (sales_role()==='super_admin'): ?><div class="menu-label"><?=ui('MENU CHÍNH','MAIN MENU')?></div><?php endif; ?>
        <?php $lastMenuGroup = null; ?>

        <?php foreach ($menuItems as $item): ?>
            <?php if ($item['url'] === 'users.php' && !can_manage_users()) continue; ?>
            <?php if (sales_role()==='employee' && in_array($item['url'],['products.php','barcodes.php','categories.php','suppliers.php','purchases.php','inventory.php','forecasts.php','reports.php'],true)) continue; ?>

            <?php
            if (sales_role()!=='super_admin') {
                foreach ($menuGroups as $index=>$group) {
                    if (in_array($item['url'], $group['urls'], true) && $lastMenuGroup !== $index) {
                        echo '<div class="menu-label">'.sales_escape($group['title']).'</div>';
                        $lastMenuGroup = $index;
                        break;
                    }
                }
            }
            $isActive = ($currentPage === $item['url']);
            ?>

            <a
                href="<?= htmlspecialchars(sales_url($item['url'])) ?>"
                class="menu-item <?= $isActive ? 'active' : '' ?>"
                title="<?= $item['name'] ?>"
            >

                <span class="menu-icon">
                    <?= $item['icon'] ?>
                </span>

                <span class="menu-text">
                    <?= $item['name'] ?>
                </span>

            </a>

        <?php endforeach; ?>

        <div class="menu-label menu-label-bottom">
            <?=ui('HỆ THỐNG','SYSTEM')?>
        </div>

        <?php if (sales_role()!=='super_admin'): ?>
        <a href="<?=sales_escape(sales_url('help_center.php'))?>" class="menu-item <?= $currentPage === 'help_center.php' ? 'active' : '' ?>" title="<?=ui('Trung tâm trợ giúp & A&Q','Help Center & FAQ')?>">
            <span class="menu-icon">?</span>
            <span class="menu-text"><?=ui('Trung tâm trợ giúp & A&Q','Help Center & FAQ')?></span>
        </a>
        <?php endif; ?>

        <a
            href="<?=sales_escape(sales_url('settings.php'))?>"
            class="menu-item <?= $currentPage === 'settings.php' ? 'active' : '' ?>"
            title="<?=ui('Cài đặt','Settings')?>"
        >
            <span class="menu-icon">⚙</span>
            <span class="menu-text"><?=ui('Cài đặt','Settings')?></span>
        </a>

    </nav>

    <!-- Thông tin cuối sidebar -->
    <div class="sidebar-bottom">

        <div class="sidebar-user-avatar">
            <?php $avatarInitial=htmlspecialchars(strtoupper(mb_substr((string)($_SESSION['full_name'] ?? $_SESSION['username'] ?? '?'),0,1)),ENT_QUOTES,'UTF-8'); if(sales_avatar_src()):?><img class="sales-person-photo" src="<?=sales_escape(sales_avatar_src())?>" alt="Avatar" loading="lazy" onerror="this.hidden=true;this.nextElementSibling.hidden=false"><span hidden><?=$avatarInitial?></span><?php else:?><?=$avatarInitial?><?php endif;?>
        </div>

        <div class="sidebar-user-info">
            <strong><?= htmlspecialchars((string)($_SESSION['full_name'] ?? $_SESSION['username'] ?? ui_raw('Chưa đăng nhập','Not signed in')), ENT_QUOTES, 'UTF-8') ?></strong>
            <span><?=ui_role(sales_role())?></span>
        </div>

    </div>

</aside>
<div class="sales-sidebar-backdrop" id="salesSidebarBackdrop" hidden></div>
