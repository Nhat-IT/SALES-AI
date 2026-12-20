<?php
require_once __DIR__ . '/includes/permissions.php';
require_roles(['store_admin', 'manager']);

// Đọc và ghi dữ liệu danh mục trực tiếp từ MySQL theo cửa hàng đăng nhập.
$pdo=sales_db(); $storeId=sales_store_id();
if(!$storeId){http_response_code(403);exit('Không xác định được cửa hàng.');}
$flash='';
if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
  if(!sales_check_csrf((string)($_POST['csrf']??''))){http_response_code(419);exit('Phiên làm việc hết hạn.');}
  $action=(string)($_POST['action']??'save'); $id=(int)($_POST['category_id']??0);
  if($action==='delete'){
    $q=$pdo->prepare('SELECT COUNT(*) FROM products WHERE store_id=? AND category_id=?');$q->execute([$storeId,$id]);
    if($q->fetchColumn()>0){$flash='Không thể xóa danh mục đang có sản phẩm. Hãy chuyển sản phẩm sang danh mục khác trước.';}
    else{$q=$pdo->prepare('DELETE FROM categories WHERE store_id=? AND category_id=?');$q->execute([$storeId,$id]);$flash='Đã xóa danh mục.';}
  }else{
    $name=trim((string)($_POST['category_name']??''));$desc=trim((string)($_POST['description']??''));$status=(int)($_POST['status']??1);
    if($name===''){$flash='Vui lòng nhập tên danh mục.';}
    elseif(!in_array($status,[0,1],true)){$flash='Trạng thái không hợp lệ.';}
    elseif($id>0){$q=$pdo->prepare('UPDATE categories SET category_name=?,description=?,status=? WHERE store_id=? AND category_id=?');$q->execute([$name,$desc,$status,$storeId,$id]);$flash='Đã cập nhật danh mục.';}
    else{$q=$pdo->prepare('INSERT INTO categories(category_name,description,status,store_id) VALUES(?,?,?,?)');$q->execute([$name,$desc,$status,$storeId]);$flash='Đã thêm danh mục.';}
  }
  $_SESSION['category_flash']=$flash;header('Location: categories.php',true,303);exit;
}
$flash=(string)($_SESSION['category_flash']??'');unset($_SESSION['category_flash']);
$q=$pdo->prepare('SELECT category_id,category_name,description,status,created_at FROM categories WHERE store_id=? ORDER BY category_id DESC');$q->execute([$storeId]);$categories=$q->fetchAll();
$totalCategories=count($categories);$activeCategories=0;$inactiveCategories=0;
foreach($categories as $category){if((int)$category['status']===1)$activeCategories++;else $inactiveCategories++;}
$csrf=sales_csrf_token();
function formatCategoryDate($date)
{
    return date('d/m/Y H:i', strtotime($date));
}
?>

<!DOCTYPE html>
<html lang="<?=sales_locale()?>">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title><?=ui('Quản lý danh mục','Categories')?> | SALES AI</title>

    <link rel="stylesheet" href="assets/css/style.css">
<link rel="stylesheet" href="assets/css/session_extras.css?v=20261122v4"></head>

<body>

<div class="app-container">

    <?php include 'includes/sidebar.php'; ?>

    <main class="main-content">

        <?php include 'includes/header.php'; ?>

        <div class="page-content">
            <?php if($flash!==''): ?><div class="ai-note" role="status"><?=sales_escape($flash)?></div><?php endif; ?>

            <!-- Tiêu đề trang -->
            <div class="content-heading">

                <div>
                    <h2>Quản lý danh mục sản phẩm</h2>
                    <p>Phân loại và quản lý các nhóm sản phẩm trong hệ thống.</p>
                </div>

                <button
                    type="button"
                    class="primary-button"
                    onclick="openCategoryModal()"
                >
                    + Thêm danh mục
                </button>

            </div>

            <!-- Thống kê danh mục -->
            <section class="stats-grid category-stats">

                <div class="stat-card">
                    <div class="stat-card-top">
                        <span class="stat-title">Tổng danh mục</span>
                        <div class="stat-icon blue">▦</div>
                    </div>

                    <h3><?= $totalCategories ?></h3>
                    <p class="stat-description">Tất cả danh mục</p>
                </div>

                <div class="stat-card">
                    <div class="stat-card-top">
                        <span class="stat-title">Đang hoạt động</span>
                        <div class="stat-icon green">✓</div>
                    </div>

                    <h3><?= $activeCategories ?></h3>
                    <p class="stat-description positive">Được sử dụng</p>
                </div>

                <div class="stat-card">
                    <div class="stat-card-top">
                        <span class="stat-title">Ngừng hoạt động</span>
                        <div class="stat-icon orange">!</div>
                    </div>

                    <h3><?= $inactiveCategories ?></h3>
                    <p class="stat-description negative">Không còn sử dụng</p>
                </div>

            </section>

            <!-- Danh sách danh mục -->
            <section class="panel category-table-panel">

                <div class="panel-header category-panel-header">

                    <div>
                        <h3>Danh sách danh mục</h3>
                        <p>Thông tin các nhóm sản phẩm đang quản lý</p>
                    </div>

                </div>

                <!-- Tìm kiếm và lọc -->
                <div class="table-toolbar">

                    <div class="table-search">
                        <span>⌕</span>

                        <input
                            type="text"
                            id="categorySearch"
                            placeholder="Tìm theo mã hoặc tên danh mục..."
                        >
                    </div>

                    <select id="categoryStatusFilter">
                        <option value="">Tất cả trạng thái</option>
                        <option value="1">Đang hoạt động</option>
                        <option value="0">Ngừng hoạt động</option>
                    </select>

                </div>

                <!-- Bảng dữ liệu -->
                <div class="table-responsive">

                    <table class="data-table" id="categoriesTable">

                        <thead>
                            <tr>
                                <th>Mã danh mục</th>
                                <th>Tên danh mục</th>
                                <th>Mô tả</th>
                                <th>Trạng thái</th>
                                <th>Ngày tạo</th>
                                <th>Thao tác</th>
                            </tr>
                        </thead>

                        <tbody>

                            <?php foreach ($categories as $category): ?>

                                <?php
                                $isActive = ($category['status'] == 1);
                                $statusClass = $isActive
                                    ? 'status-normal'
                                    : 'status-danger';

                                $statusText = $isActive
                                    ? 'Đang hoạt động'
                                    : 'Ngừng hoạt động';
                                ?>

                                <tr
                                    data-status="<?= $category['status'] ?>"
                                    data-id="<?= $category['category_id'] ?>"
                                    data-name="<?= htmlspecialchars($category['category_name'], ENT_QUOTES, 'UTF-8') ?>"
                                    data-description="<?= htmlspecialchars($category['description'], ENT_QUOTES, 'UTF-8') ?>"
                                >

                                    <td>
                                        <span class="product-code">
                                            DM<?= str_pad($category['category_id'], 3, '0', STR_PAD_LEFT) ?>
                                        </span>
                                    </td>

                                    <td>
                                        <strong>
                                            <?= htmlspecialchars($category['category_name'], ENT_QUOTES, 'UTF-8') ?>
                                        </strong>
                                    </td>

                                    <td class="category-description">
                                        <?= htmlspecialchars($category['description'], ENT_QUOTES, 'UTF-8') ?>
                                    </td>

                                    <td>
                                        <span class="status-badge <?= $statusClass ?>">
                                            <?= $statusText ?>
                                        </span>
                                    </td>

                                    <td>
                                        <?= formatCategoryDate($category['created_at']) ?>
                                    </td>

                                    <td>
                                        <div class="table-actions">

                                            <button
                                                type="button"
                                                class="action-button action-view"
                                                title="Xem chi tiết"
                                                onclick="viewCategory(this)"
                                            >
                                                ⌕
                                            </button>

                                            <button
                                                type="button"
                                                class="action-button action-edit"
                                                title="Chỉnh sửa"
                                                onclick="editCategory(this)"
                                            >
                                                ✎
                                            </button>

                                            <button
                                                type="button"
                                                class="action-button action-delete"
                                                title="Xóa"
                                                onclick="deleteCategoryDb(this)"
                                            >
                                                ×
                                            </button>

                                        </div>
                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        </tbody>

                    </table>

                    <div id="noCategoriesMessage" class="no-results">
                        Không tìm thấy danh mục phù hợp.
                    </div>

                </div>

                <!-- Phân trang minh họa -->
                <div class="table-pagination">

                    <span id="categoryResultCount">
                        Hiển thị <?= $totalCategories ?> danh mục
                    </span>

                    <div class="pagination-buttons">
                        <button type="button" disabled>‹</button>
                        <button type="button" class="current-page">1</button>
                        <button type="button" disabled>›</button>
                    </div>

                </div>

            </section>

        </div>

        <?php include 'includes/footer.php'; ?>

    </main>

</div>

<!-- Popup thêm / chỉnh sửa danh mục -->
<div class="modal-overlay" id="categoryModal">

    <div class="modal">

        <div class="modal-header">

            <div>
                <h3 id="categoryModalTitle">Thêm danh mục</h3>
                <p>Nhập thông tin danh mục sản phẩm</p>
            </div>

            <button
                type="button"
                class="modal-close"
                onclick="closeCategoryModal()"
            >
                ×
            </button>

        </div>

        <form id="categoryForm" method="post">
            <input type="hidden" name="csrf" value="<?= sales_escape($csrf) ?>">
            <input type="hidden" name="action" value="save">
            <input type="hidden" name="category_id" id="categoryId" value="">

            <!-- Lưu mã danh mục khi chỉnh sửa -->


            <div class="form-grid">

                <div class="form-group category-full-width">
                    <label for="categoryName">Tên danh mục</label>

                    <input
                        type="text"
                        id="categoryName" name="category_name"
                        maxlength="100"
                        placeholder="Nhập tên danh mục"
                        required
                    >
                </div>

                <div class="form-group category-full-width">
                    <label for="categoryDescription">Mô tả danh mục</label>

                    <textarea
                        id="categoryDescription" name="description"
                        rows="4"
                        placeholder="Nhập mô tả danh mục..."
                    ></textarea>
                </div>

                <div class="form-group category-full-width">
                    <label for="categoryStatus">Trạng thái</label>

                    <select id="categoryStatus" name="status" required>
                        <option value="1">Đang hoạt động</option>
                        <option value="0">Ngừng hoạt động</option>
                    </select>
                </div>

            </div>

            <div class="modal-footer">

                <button
                    type="button"
                    class="secondary-button"
                    onclick="closeCategoryModal()"
                >
                    Hủy
                </button>

                <button type="submit" class="primary-button">
                    Lưu danh mục
                </button>

            </div>

        </form>

    </div>

</div>

<!-- Popup xem chi tiết -->
<div class="modal-overlay" id="categoryViewModal">

    <div class="modal category-detail-modal">

        <div class="modal-header">

            <div>
                <h3>Chi tiết danh mục</h3>
                <p>Thông tin danh mục sản phẩm</p>
            </div>

            <button
                type="button"
                class="modal-close"
                onclick="closeCategoryViewModal()"
            >
                ×
            </button>

        </div>

        <div class="category-detail-content">

            <div>
                <span>Mã danh mục</span>
                <strong id="viewCategoryId">—</strong>
            </div>

            <div>
                <span>Tên danh mục</span>
                <strong id="viewCategoryName">—</strong>
            </div>

            <div>
                <span>Mô tả</span>
                <strong id="viewCategoryDescription">—</strong>
            </div>

            <div>
                <span>Trạng thái</span>
                <strong id="viewCategoryStatus">—</strong>
            </div>

        </div>

        <div class="modal-footer">

            <button
                type="button"
                class="primary-button"
                onclick="closeCategoryViewModal()"
            >
                Đóng
            </button>

        </div>

    </div>

</div>

<script src="assets/js/main.js"></script>

</body>
</html>
