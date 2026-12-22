<?php
require_once __DIR__ . '/includes/permissions.php';
require_once __DIR__ . '/includes/barcode.php';
require_once __DIR__ . '/includes/product_images.php';
require_once __DIR__ . '/includes/recipe_validator.php';
require_roles(['store_admin', 'manager']);

$pdo=sales_db();$storeId=sales_store_id();if(!$storeId){http_response_code(403);exit('Không xác định được cửa hàng.');}
$storeTypeQ=$pdo->prepare('SELECT business_type FROM stores WHERE store_id=? LIMIT 1');$storeTypeQ->execute([$storeId]);$businessType=(string)($storeTypeQ->fetchColumn()?:'other');
$allowedTypes=['goods','ingredient','prepared','topping','packaging'];
$directSaleTypes=['ingredient','topping','packaging'];
$flash='';
if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
 if(!sales_check_csrf((string)($_POST['csrf']??''))){http_response_code(419);exit('Phiên làm việc hết hạn.');}
 $action=(string)($_POST['action']??'save');$id=(int)($_POST['product_id']??0);
 if($action==='adjust_stock'){
   $rawStock=trim((string)($_POST['stock_quantity']??''));
   if($id<=0||!preg_match('/^(0|[1-9][0-9]*)$/',$rawStock)||strlen($rawStock)>10||((int)$rawStock)>2147483647){$flash='Số lượng tồn kho không hợp lệ.';}
   else{
    $q=$pdo->prepare('UPDATE products SET stock_quantity=? WHERE store_id=? AND product_id=?');$q->execute([(int)$rawStock,$storeId,$id]);
    $flash=$q->rowCount()?'Đã cập nhật tồn kho sản phẩm.':'Không tìm thấy sản phẩm thuộc cửa hàng này hoặc tồn kho không thay đổi.';
    if($q->rowCount())sales_audit('product.stock_adjusted',$storeId,'products',$id,['stock_after'=>(int)$rawStock],true);
   }
 }elseif($action==='delete'){
   if($id<=0){$flash='Sản phẩm không hợp lệ.';}
   elseif(productRecipeReferences($pdo,$storeId,$id)>0){$flash='Không thể ngừng kinh doanh: sản phẩm đang được tham chiếu trong công thức.';}
   else{$q=$pdo->prepare('UPDATE products SET status=0 WHERE store_id=? AND product_id=? AND status=1');$q->execute([$storeId,$id]);$flash=$q->rowCount()?'Đã ngừng kinh doanh sản phẩm.':'Không tìm thấy sản phẩm đang kinh doanh.';}
 }elseif($action==='generate_barcode'){
   try{$pdo->beginTransaction();sales_assign_product_barcode($pdo,$storeId,$id);$pdo->commit();$flash='Đã tạo mã vạch sản phẩm.';}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();error_log('Product barcode assignment failed: '.$e->getMessage());$flash='Không thể tạo mã vạch sản phẩm.';}
 }elseif($action==='save'){
   $name=trim((string)($_POST['product_name']??''));$category=(int)($_POST['category_id']??0);$supplier=($_POST['supplier_id']??'')!==''?(int)$_POST['supplier_id']:null;
   $barcode=trim((string)($_POST['barcode']??''));
   if($barcode!==''&&!preg_match('/^[\x21-\x7e]{3,80}$/',$barcode))$flash='Mã vạch không hợp lệ.';
   $itemType=(string)($_POST['item_type']??'');$recipeEnabled=(int)($_POST['recipe_enabled']??0);$recipeJson=trim((string)($_POST['recipe_data']??''));
   try{$price=max(0,(float)(sales_parse_money($_POST['selling_price']??0)??0));}catch(DomainException $e){$flash='Giá tiền không hợp lệ.';$price=-1;}
   $cost=0;
   $rawStock=trim((string)($_POST['stock_quantity']??''));$stockValid=preg_match('/^(0|[1-9][0-9]*)$/',$rawStock)===1&&strlen($rawStock)<=10&&(int)$rawStock<=2147483647;
   $stock=$stockValid?(int)$rawStock:0;$min=max(0,(int)($_POST['min_stock']??0));$unit=trim((string)($_POST['unit']??''));$status=(int)($_POST['status']??1);
   $cq=$pdo->prepare('SELECT category_id FROM categories WHERE store_id=? AND category_id=?');$cq->execute([$storeId,$category]);
   $old=null;if($id>0){$oq=$pdo->prepare('SELECT barcode,item_type,recipe_enabled,recipe_data,image_path,selling_price,cost_price,stock_quantity FROM products WHERE store_id=? AND product_id=?');$oq->execute([$storeId,$id]);$old=$oq->fetch()?:null;if($old)$barcode=(string)($old['barcode']??'');}
   $canSell=$itemType==='prepared'||$itemType==='goods'||(int)($_POST['direct_sale']??0)===1;
   if(in_array($itemType,$directSaleTypes,true)&&!$canSell)$price=0;
   // Legacy goods remain editable without exposing goods as a new product choice.
   if($itemType===''&&$old)$itemType=(string)$old['item_type'];
   $recipeData=$old['recipe_data']??null;
   try{
    if(!in_array($itemType,$allowedTypes,true))throw new DomainException('Loại sản phẩm không hợp lệ.');
    if(!in_array($recipeEnabled,[0,1],true)||($recipeEnabled===1&&$itemType!=='prepared'))throw new DomainException('Chỉ sản phẩm prepared mới được bật công thức.');
    if($old&&$old['recipe_data']!==null&&$itemType!=='prepared')throw new DomainException('Không thể đổi sản phẩm đang có công thức sang loại khác.');
    if($itemType==='prepared'&&$recipeJson!==''){
      $lookup=function(int $productId)use($pdo,$storeId):?array{$s=$pdo->prepare('SELECT product_id,store_id,status,item_type,unit FROM products WHERE store_id=? AND product_id=? LIMIT 1');$s->execute([$storeId,$productId]);$p=$s->fetch();return $p?:null;};
      $recipeData=json_encode(SalesRecipeValidator::validateRecipe($recipeJson,$storeId,$id,$lookup),JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
    }elseif($itemType==='prepared'&&$recipeEnabled===1&&$recipeData===null){throw new DomainException('Sản phẩm prepared bật công thức phải có JSON hợp lệ.');}
   }catch(Throwable $e){$flash='Công thức không hợp lệ: '.$e->getMessage();$cost=-1;}
   if($cost<0){/* flash already set */}
   elseif($flash!==''&&$barcode!==''){/* Mã vạch đã được báo lỗi ở trên. */}
   elseif($barcode!==''){
    $bq=$pdo->prepare('SELECT product_id FROM products WHERE store_id=? AND barcode=? AND product_id<>? LIMIT 1');$bq->execute([$storeId,$barcode,$id]);
    if($bq->fetchColumn())$flash='Mã vạch đã tồn tại trong cửa hàng.';
   }
   elseif(!$stockValid){$flash='Số lượng tồn kho phải là số nguyên từ 0 đến 2.147.483.647.';}
   elseif($name===''||!$cq->fetchColumn()){$flash='Tên sản phẩm hoặc danh mục không hợp lệ.';}
   elseif(!in_array($status,[0,1],true)){$flash='Trạng thái không hợp lệ.';}
   else{
    $uploadedImage=null;$imageError='';
    try{$uploadedImage=v611_save_product_image($_FILES['product_image']??null,$storeId);}catch(DomainException $e){$imageError=$e->getMessage();}catch(Throwable $e){error_log('Product image upload failed: '.$e->getMessage());$imageError='Không thể tải ảnh sản phẩm. Kiểm tra định dạng, dung lượng hoặc quyền ghi thư mục.';}
    if($imageError!==''){$flash=$imageError;}
    else{
    if($supplier!==null){$sq=$pdo->prepare('SELECT supplier_id FROM suppliers WHERE store_id=? AND supplier_id=?');$sq->execute([$storeId,$supplier]);if(!$sq->fetchColumn())$supplier=null;}
    if($id>0){
     $oldPath=(string)($old['image_path']??'');$imagePath=$uploadedImage!==null?$uploadedImage:($oldPath!==''?$oldPath:null);
     $cost=$old?(float)$old['cost_price']:0;$saveBarcode=$barcode!==''?$barcode:(string)($old['barcode']??'');
     $q=$pdo->prepare('UPDATE products SET category_id=?,supplier_id=?,product_name=?,barcode=?,cost_price=?,selling_price=?,stock_quantity=?,min_stock=?,unit=?,item_type=?,recipe_enabled=?,recipe_data=?,status=?,image_path=? WHERE store_id=? AND product_id=?');$q->execute([$category,$supplier,$name,$saveBarcode!==''?$saveBarcode:null,$cost,$price,$stock,$min,$unit?:null,$itemType,$recipeEnabled,$recipeData,$status,$imagePath,$storeId,$id]);
     if($q->rowCount()&&$old&&(int)$old['stock_quantity']!==$stock){sales_audit('product.stock_adjusted',$storeId,'products',$id,['stock_before'=>(int)$old['stock_quantity'],'stock_after'=>$stock],true);}
     if($uploadedImage!==null&&$oldPath!==''&&$oldPath!==$uploadedImage){$useQ=$pdo->prepare('SELECT COUNT(*) FROM products WHERE store_id=? AND image_path=?');$useQ->execute([$storeId,$oldPath]);if((int)$useQ->fetchColumn()===0)v611_delete_product_image($oldPath,$storeId);}
     $flash=$q->rowCount()?'Đã cập nhật sản phẩm.':'Không thể cập nhật sản phẩm.';
    }else{
     try{$pdo->beginTransaction();$q=$pdo->prepare('INSERT INTO products(category_id,supplier_id,product_name,barcode,cost_price,selling_price,stock_quantity,min_stock,unit,item_type,recipe_enabled,recipe_data,status,store_id,image_path) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');$q->execute([$category,$supplier,$name,$barcode!==''?$barcode:null,$cost,$price,$stock,$min,$unit?:null,$itemType,$recipeEnabled,$recipeData,$status,$storeId,$uploadedImage]);if($barcode==='')sales_assign_product_barcode($pdo,$storeId,(int)$pdo->lastInsertId());$pdo->commit();$flash='Đã thêm sản phẩm.';}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();if($uploadedImage)v611_delete_product_image($uploadedImage,$storeId);error_log('Product creation failed: '.$e->getMessage());$flash='Không thể thêm sản phẩm.';}
    }
    }
   }
 }
 $_SESSION['product_flash']=$flash;header('Location: products.php',true,303);exit;
}
$flash=(string)($_SESSION['product_flash']??'');unset($_SESSION['product_flash']);$csrf=sales_csrf_token();
$q=$pdo->prepare('SELECT p.product_id,p.product_name,p.barcode,p.category_id,c.category_name,p.supplier_id,p.cost_price,p.selling_price,p.stock_quantity,p.min_stock,p.unit,p.item_type,p.recipe_enabled,p.recipe_data,p.status,p.image_path FROM products p JOIN categories c ON c.category_id=p.category_id AND c.store_id=p.store_id WHERE p.store_id=? ORDER BY p.product_id DESC');$q->execute([$storeId]);$products=$q->fetchAll();
$categoriesQ=$pdo->prepare('SELECT category_id,category_name FROM categories WHERE store_id=? AND status=1 ORDER BY category_name');$categoriesQ->execute([$storeId]);$categoryOptions=$categoriesQ->fetchAll();
$suppliersQ=$pdo->prepare('SELECT supplier_id,supplier_name FROM suppliers WHERE store_id=? AND status=1 ORDER BY supplier_name');$suppliersQ->execute([$storeId]);$supplierOptions=$suppliersQ->fetchAll();
$recipeProductsQ=$pdo->prepare("SELECT product_id,product_name,item_type,unit,selling_price FROM products WHERE store_id=? AND status=1 AND item_type IN ('ingredient','topping','packaging') ORDER BY product_name");$recipeProductsQ->execute([$storeId]);$recipeProducts=$recipeProductsQ->fetchAll();
$totalProducts=count($products);$activeProducts=0;$lowProducts=0;$outProducts=0;foreach($products as $p0){if((int)$p0['status']===1)$activeProducts++;if((int)$p0['stock_quantity']<=0)$outProducts++;elseif((int)$p0['stock_quantity']<=(int)$p0['min_stock'])$lowProducts++;}
function formatPrice($price)
{
    return sales_format_money($price, true);
}
function productRecipeReferences(PDO $pdo, int $storeId, int $productId): int
{
    $q = $pdo->prepare("SELECT recipe_data FROM products WHERE store_id=? AND status=1 AND item_type='prepared' AND recipe_data IS NOT NULL");
    $q->execute([$storeId]);
    $count = 0;
    $contains = function ($value) use (&$contains, $productId): bool {
        if (is_array($value)) {
            foreach ($value as $key => $child) {
                if ($key === 'product_id' && (int)$child === $productId) return true;
                if ($contains($child)) return true;
            }
        }
        return false;
    };
    while ($recipe = $q->fetchColumn()) {
        $decoded = json_decode((string)$recipe, true);
        if (is_array($decoded) && $contains($decoded)) $count++;
    }
    return $count;
}
?>

<!DOCTYPE html>
<html lang="<?=sales_locale()?>">

<head>
    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0"
    >

    <title><?=ui('Quản lý sản phẩm','Products')?> | SALES AI</title>

    <link rel="stylesheet" href="assets/css/style.css">
<link rel="stylesheet" href="assets/css/session_extras.css?v=20261122v4">
<link rel="stylesheet" href="assets/css/v61.css?v=611">
	<link rel="stylesheet" href="assets/css/quagga2_experimental.css?v=20261221">
    <style>
        .recipe-toggle-control { flex-direction:row; align-items:center; gap:8px; }
        .recipe-toggle-control input { width:auto; }
        #directSaleGroup > label { display:flex; align-items:center; gap:8px; }
        #directSaleGroup > label input { width:auto; margin:0; }
        .barcode-product-scan-stage { position:relative; width:100%; aspect-ratio:16 / 9; max-height:55vh; background:#0f172a; border-radius:12px; overflow:hidden; margin-bottom:10px; }
        .barcode-product-scan-stage video, .barcode-product-scan-stage canvas { display:block; position:absolute; inset:0; width:100%; height:100%; max-width:100%; max-height:100%; object-fit:contain; background:#0f172a; }
        .barcode-product-scan-stage canvas { pointer-events:none; }
        .barcode-product-scan-frame { position:absolute; left:8%; right:8%; top:32%; bottom:32%; border:2px solid #22c55e; border-radius:8px; box-shadow:0 0 0 9999px rgba(15,23,42,.35); pointer-events:none; }
    </style>
</head>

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
                    <h2>Quản lý sản phẩm</h2>

                    <p>
                        Quản lý thông tin, giá bán và tồn kho sản phẩm.
                    </p>
                </div>

                <div style="display:flex;gap:8px;flex-wrap:wrap;justify-content:flex-end">
                    <button
                        class="secondary-button quagga2-experimental-button"
                        type="button"
                        id="openQuagga2Experimental"
                        hidden
                    >
                        📷 QUÉT THỬ NGHIỆM QUAGGA2
                    </button>
                    <button
                        class="primary-button"
                        type="button"
                        onclick="openProductModal()"
                    >
                        + Thêm sản phẩm
                    </button>
                </div>

            </div>

            <!-- Thống kê sản phẩm -->
            <section class="stats-grid product-stats">

                <div class="stat-card">
                    <div class="stat-card-top">
                        <span class="stat-title">Tổng sản phẩm</span>
                        <div class="stat-icon blue">▦</div>
                    </div>

                    <h3><?= $totalProducts ?></h3>
                    <p class="stat-description">Tất cả sản phẩm</p>
                </div>

                <div class="stat-card">
                    <div class="stat-card-top">
                        <span class="stat-title">Đang kinh doanh</span>
                        <div class="stat-icon green">✓</div>
                    </div>

                    <h3><?= $activeProducts ?></h3>
                    <p class="stat-description positive">Đang hoạt động</p>
                </div>

                <div class="stat-card">
                    <div class="stat-card-top">
                        <span class="stat-title">Sắp hết hàng</span>
                        <div class="stat-icon orange">!</div>
                    </div>

                    <h3><?= $lowProducts ?></h3>
                    <p class="stat-description negative">Cần kiểm tra tồn kho</p>
                </div>

                <div class="stat-card">
                    <div class="stat-card-top">
                        <span class="stat-title">Hết hàng</span>
                        <div class="stat-icon red">×</div>
                    </div>

                    <h3><?= $outProducts ?></h3>
                    <p class="stat-description negative">Cần nhập thêm</p>
                </div>

            </section>

            <!-- Bảng quản lý -->
            <section class="panel product-table-panel">

                <div class="panel-header product-panel-header">

                    <div>
                        <h3>Danh sách sản phẩm</h3>
                        <p>Thông tin các sản phẩm đang quản lý</p>
                    </div>

                    <button
                        type="button"
                        class="secondary-button"
                        onclick="showProductDemoMessage()"
                    >
                        Xuất Excel
                    </button>

                </div>

                <!-- Tìm kiếm và bộ lọc -->
                <div class="table-toolbar">

                    <div class="table-search">
                        <span>⌕</span>

                        <input
                            type="text"
                            id="productSearch"
                            placeholder="Tìm theo mã hoặc tên sản phẩm..."
                        >
                    </div>

                    <select id="categoryFilter">
                        <option value="">Tất cả danh mục</option>
                        <?php foreach($categoryOptions as $co):?><option value="<?=sales_escape($co['category_name'])?>"><?=sales_escape($co['category_name'])?></option><?php endforeach;?>
                    </select>

                    <select id="statusFilter">
                        <option value="">Tất cả trạng thái</option>
                        <option value="Đang kinh doanh">Đang kinh doanh</option>
                        <option value="Ngừng kinh doanh">Ngừng kinh doanh</option>
                    </select>

                </div>

                <!-- Bảng dữ liệu -->
                <div class="table-responsive">

                    <table class="data-table" id="productsTable">

                        <thead>
                            <tr>
                                <th>Mã sản phẩm</th>
                                <th>Ảnh</th>
                                <th>Tên sản phẩm</th>
                                <th>Danh mục</th>
                                <th>Giá bán</th>
                                <th>Tồn kho</th>
                                <th>Trạng thái</th>
                                <th>Thao tác</th>
                            </tr>
                        </thead>

                        <tbody>

                            <?php foreach ($products as $product): ?>

                                <?php
                                $imageFile = v611_product_image_file($product['image_path'] ?? '', $storeId);
                                $imageUrl = $imageFile !== '' ? v611_product_image_src($product['image_path'], $storeId) : '';
                                $statusClass = ((int)$product['status']===1?'status-normal':'status-danger');

                                if ((int)$product['stock_quantity'] <= (int)$product['min_stock'] && (int)$product['stock_quantity'] > 0) {
                                    $statusClass = 'status-warning';
                                }

                                if ((int)$product['stock_quantity'] <= 0) {
                                    $statusClass = 'status-danger';
                                }
                                ?>

                                <tr
                                    data-id="<?=(int)$product['product_id']?>" data-name="<?=sales_escape($product['product_name'])?>" data-category-id="<?=(int)$product['category_id']?>" data-barcode="<?=sales_escape((string)$product['barcode'])?>" data-price="<?=sales_escape((string)$product['selling_price'])?>" data-cost="<?=sales_escape((string)($product['cost_price']??0))?>" data-stock="<?=(int)$product['stock_quantity']?>" data-min="<?=(int)$product['min_stock']?>" data-unit="<?=sales_escape((string)($product['unit']??''))?>" data-status-value="<?=(int)$product['status']?>" data-supplier-id="<?= (int)($product['supplier_id']??0) ?>" data-item-type="<?=sales_escape((string)($product['item_type']??'goods'))?>" data-recipe-enabled="<?= (int)($product['recipe_enabled'] ?? 0) ?>" data-recipe-data="<?=sales_escape((string)($product['recipe_data']??''))?>" data-image="<?=sales_escape($imageUrl)?>" data-category="<?=sales_escape($product['category_name'])?>"
                                    data-status="<?= ((int)$product['status']===1?'Đang kinh doanh':'Ngừng kinh doanh') ?>"
                                >

                                    <td>
                                        <span class="product-code">
                                            <?= htmlspecialchars($product['product_id']) ?>
                                        </span>
                                    </td>

                                    <td>
                                        <?= v611_product_image_html($product['image_path'] ?? '', $storeId, 'v611-product-thumb', (string)$product['product_name']) ?>
                                    </td>

                                    <td>
                                        <strong>
                                            <?= htmlspecialchars($product['product_name']) ?>
                                        </strong>
                                    </td>

                                    <td>
                                        <?= htmlspecialchars($product['category_name']) ?>
                                    </td>

                                    <td class="price-cell">
                                        <?= formatPrice($product['selling_price']) ?>
                                    </td>

                                    <td>
                                        <strong><?= $product['stock_quantity'] ?></strong>
                                    </td>

                                    <td>
                                        <span class="status-badge <?= $statusClass ?>">
                                            <?= ((int)$product['status']===1?'Đang kinh doanh':'Ngừng kinh doanh') ?>
                                        </span>
                                    </td>

                                    <td>
                                        <div class="table-actions">

                                            <button
                                                class="action-button action-view"
                                                type="button"
                                                title="Xem"
                                                onclick="showProductInfo(this)"
                                            >
                                                ⌕
                                            </button>

                                            <button
                                                class="action-button action-edit"
                                                type="button"
                                                title="Sửa"
                                                onclick="editProductDb(this)"
                                            >
                                                ✎
                                            </button>

                                            <button
                                                class="action-button action-delete"
                                                type="button"
                                                title="Xóa"
                                                onclick="confirmProductDelete(this)"
                                            >
                                                ×
                                            </button>

                                        </div>
                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        </tbody>

                    </table>

                    <div id="noProductsMessage" class="no-results">
                        Không tìm thấy sản phẩm phù hợp.
                    </div>

                </div>

                <div class="table-pagination">
                    <span>Hiển thị <?= $totalProducts ?> sản phẩm</span>
                </div>

            </section>

        </div>

        <?php include 'includes/footer.php'; ?>

    </main>

</div>

<!-- Popup thêm sản phẩm -->
<div class="modal-overlay" id="productModal">

    <div class="modal">

        <div class="modal-header">

            <div>
                <h3>Thêm sản phẩm</h3>
                <p>Nhập thông tin sản phẩm mới</p>
            </div>

            <button
                type="button"
                class="modal-close"
                onclick="closeProductModal()"
            >
                ×
            </button>

        </div>

        <form id="productForm" method="post" enctype="multipart/form-data">
            <input type="hidden" name="csrf" value="<?=sales_escape($csrf)?>"><input type="hidden" name="action" value="save"><input type="hidden" name="product_id" id="productId" value="">

            <div class="form-grid">


                <div class="form-group">
                    <label>Tên sản phẩm</label>
                    <input
                        type="text"
                        name="product_name"
                        placeholder="Nhập tên sản phẩm"
                        required
                    >
                </div>

                <div class="form-group">
                    <label>Danh mục</label>
                    <select name="category_id" id="productCategory" required><option value="">Chọn danh mục</option><?php foreach($categoryOptions as $co):?><option value="<?=(int)$co['category_id']?>"><?=sales_escape($co['category_name'])?></option><?php endforeach;?></select>
                </div>

                <div class="form-group" id="productBarcodeInfo" hidden style="display:none"><label for="productBarcode">Mã vạch</label><input type="text" name="barcode" id="productBarcode" maxlength="80" inputmode="text" readonly><small>Mã vạch được hệ thống tự tạo.</small></div>
                <div class="form-group"><label>Nhà cung cấp</label><select name="supplier_id" id="productSupplier"><option value="">Không chọn</option><?php foreach($supplierOptions as $so):?><option value="<?=(int)$so['supplier_id']?>"><?=sales_escape($so['supplier_name'])?></option><?php endforeach;?></select></div>
                <div class="form-group"><label>Đơn vị</label><input type="text" name="unit" maxlength="30"></div>
                <div class="form-group"><label for="productItemType">Loại sản phẩm</label><select name="item_type" id="productItemType" required><option value="">Chọn loại sản phẩm</option><option value="ingredient">Nguyên liệu</option><option value="prepared">Món pha chế</option><option value="topping">Topping</option><option value="packaging">Bao bì</option></select><small id="productTypeHint"></small></div>
                <div class="form-group" id="recipeToggleGroup" hidden><label for="productRecipeEnabled">Công thức</label><label class="recipe-toggle-control"><input type="checkbox" name="recipe_enabled" id="productRecipeEnabled" value="1"> Bật công thức</label><small>Chỉ món pha chế mới cần bật công thức. Tắt không xóa công thức đã lưu.</small></div>
                <div class="form-group" id="recipeDataGroup" style="grid-column:1/-1;display:none"><div id="recipeBuilder" class="recipe-builder"></div><textarea name="recipe_data" id="productRecipeData" class="recipe-data-storage" tabindex="-1" aria-hidden="true"></textarea></div>
                <div class="form-group"><label>Tồn tối thiểu</label><input type="number" name="min_stock" min="0" value="0"></div>

                <div class="form-group" id="directSaleGroup" hidden><label><input type="checkbox" name="direct_sale" id="productDirectSale" value="1"> Cho phép bán trực tiếp</label><small>Bật để sản phẩm dùng làm nguyên liệu hoặc topping cũng xuất hiện tại POS.</small></div>

                <div class="form-group" id="sellingPriceGroup">
                    <label>Giá bán (VNĐ)</label>
                    <input
                        type="text"
                        name="selling_price"
                        id="productSellingPrice"
                        data-money="1"
                        inputmode="decimal"
                        placeholder="Nhập giá bán"
                    >
                    <small id="sellingPriceHint">Áp dụng cho món pha chế; nguyên liệu không cần giá bán.</small>
                </div>

                <div class="form-group">
                    <label>Số lượng tồn kho</label>
                    <input
                        type="number"
                        name="stock_quantity"
                        id="productStockQuantity"
                        min="0"
                        max="2147483647"
                        step="1"
                        placeholder="Nhập số lượng"
                        required
                    >
                    <button type="button" class="secondary-button" id="saveProductStock" onclick="saveProductStock()" hidden>Lưu tồn kho</button>
                    <small id="productStockHint">Tồn kho khi thêm mới. Khi sửa, chỉ cập nhật khi bấm Lưu tồn kho.</small>
                </div>

                <div class="form-group">
                    <label>Trạng thái</label>
                    <select name="status"><option value="1">Đang kinh doanh</option><option value="0">Ngừng kinh doanh</option></select>
                </div>

                <div class="form-group" style="grid-column:1/-1">
                    <label for="v611ProductImage">Ảnh sản phẩm</label>
                    <div class="v611-image-preview">
                        <img id="v611ImagePreview" src="" alt="Xem trước ảnh sản phẩm" width="100" height="100" hidden>
                        <span id="v611ImagePlaceholder" class="v611-product-thumb v611-product-thumb-empty">Chưa có ảnh</span>
                        <div>
                            <input type="file" name="product_image" id="v611ProductImage" accept="image/jpeg,image/png,image/webp,.jpg,.jpeg,.png,.webp">
                            <small id="v611ImageHelp">JPG, JPEG, PNG hoặc WEBP, tối đa 5 MB. Để trống khi sửa nếu giữ ảnh cũ.</small>
                        </div>
                    </div>
                </div>

            </div>

            <div class="modal-footer">

                <button
                    type="button"
                    class="secondary-button"
                    onclick="closeProductModal()"
                >
                    Hủy
                </button>

                <button
                    type="submit"
                    class="primary-button"
                >
                    Lưu sản phẩm
                </button>

            </div>

        </form>

    </div>

</div>

<script src="assets/js/main.js"></script>
<script src="assets/js/product_media.js?v=611"></script>
<script src="assets/vendor/quagga2.min.js"></script>
<script src="assets/js/quagga2_experimental_scanner.js?v=20261221a"></script>
<script src="assets/vendor/jsbarcode/JsBarcode.all.min.js"></script>
<div class="modal-overlay" id="productInfoModal"><div class="modal-content"><div class="modal-header"><h3>Thông tin sản phẩm</h3><button type="button" class="modal-close" onclick="document.getElementById('productInfoModal').classList.remove('show')">×</button></div><div class="modal-body"><p id="productInfoName"></p><p id="productInfoBarcode"></p><svg id="productInfoBarcodeImage" aria-label="Mã vạch sản phẩm"></svg><form method="post" id="productGenerateBarcode" hidden><input type="hidden" name="csrf" value="<?=sales_escape($csrf)?>"><input type="hidden" name="action" value="generate_barcode"><input type="hidden" name="product_id"><button class="secondary-button" type="submit">Tạo mã vạch</button></form></div></div></div>
<div class="modal-overlay quagga2-experimental-modal" id="quagga2ExperimentalModal" role="dialog" aria-modal="true" aria-labelledby="quagga2ExperimentalTitle"><div class="modal-content"><div class="modal-header"><div><h3 id="quagga2ExperimentalTitle">QUÉT THỬ NGHIỆM QUAGGA2</h3><p>Chức năng thử nghiệm độc lập, không lưu hoặc điền mã vào sản phẩm.</p></div><button type="button" class="modal-close" id="quagga2CloseButton" aria-label="Đóng">×</button></div><div id="quagga2Viewport" class="quagga2-viewport"><div class="quagga2-frame" aria-hidden="true"></div></div><div class="quagga2-controls"><select id="quagga2CameraSelect" aria-label="Chọn camera" hidden></select><button type="button" class="secondary-button" id="quagga2StartButton">Bắt đầu quét</button><button type="button" class="secondary-button" id="quagga2StopButton" disabled>Dừng camera</button></div><p id="quagga2Status" class="quagga2-status" role="status" aria-live="polite">Chưa khởi động camera.</p><div class="quagga2-result"><div><small>Mã vạch nhận diện</small><strong id="quagga2ResultValue">Chưa có kết quả</strong><small>Loại mã: <span id="quagga2ResultFormat">—</span></small></div><button type="button" class="secondary-button" id="quagga2CopyButton" disabled>Sao chép</button></div><p class="quagga2-help">Ưu tiên kiểm tra EAN-13, EAN-8, UPC, Code 128, Code 39, Code 93, Codabar và Interleaved 2 of 5. Kết quả chỉ tồn tại trong modal thử nghiệm.</p></div></div>
<script>
const recipeCatalog=<?=json_encode($recipeProducts,JSON_UNESCAPED_UNICODE|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT)?>;
const businessType=<?=json_encode($businessType)?>;
function escRecipe(value){return String(value??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));}
function recipeProductOptions(types){return recipeCatalog.filter(p=>types.includes(p.item_type)).map(p=>`<option value="${p.product_id}" data-unit="${escRecipe(p.unit||'')}">${escRecipe(p.product_name)} · ${escRecipe(p.unit||'chưa có đơn vị')}</option>`).join('');}
function recipeLineHtml(line,types,withPrice=false){const selected=String(line?.product_id||'');return `<div class="recipe-line"><select class="recipe-line-product" data-selected="${selected}" aria-label="Chọn thành phần"><option value="">Chọn thành phần</option>${recipeProductOptions(types)}</select><input class="recipe-line-qty" type="number" min="0.001" step="any" value="${Number(line?.qty||1)}" placeholder="Định lượng" title="Số lượng nguyên liệu cần dùng cho một món"><input class="recipe-line-unit" maxlength="30" value="${escRecipe(line?.unit||'')}" placeholder="Đơn vị" title="Đơn vị phải giống đơn vị của thành phần"><label title="Bỏ chọn nếu không muốn trừ tồn kho"><input class="recipe-line-consume" type="checkbox" ${line?.consume!==false?'checked':''}> Trừ kho</label>${withPrice?`<input class="recipe-line-price" type="number" step="any" value="${Number(line?.price||0)}" placeholder="Giá thêm" title="Giá cộng thêm khi khách chọn">`:''}<button type="button" class="secondary-button recipe-remove-line">Xóa</button></div>`;}
function recipeSizeHtml(code,size){const lines=(size?.ingredients||[]).map(line=>recipeLineHtml(line,['ingredient','topping','packaging'])).join('');return `<fieldset class="recipe-size"><legend>Kích cỡ <input class="recipe-size-code" value="${escRecipe(code)}" maxlength="40" title="Tên size, ví dụ S, M hoặc L"><button type="button" class="secondary-button recipe-remove-size">Xóa size</button></legend><label>Giá cộng thêm <input class="recipe-size-delta" type="number" step="any" value="${Number(size?.price_delta||0)}"></label><div class="recipe-lines">${lines}</div><button type="button" class="secondary-button recipe-add-line">+ Thêm nguyên liệu</button></fieldset>`;}
function recipeOptionHtml(code,option){const choices=(option?.choices||[]).map(c=>`<div class="recipe-choice"><input class="recipe-choice-code" value="${escRecipe(c.code||'')}" placeholder="Mã lựa chọn"><input class="recipe-choice-label" value="${escRecipe(c.label||'')}" placeholder="Tên lựa chọn"><input class="recipe-choice-delta" type="number" step="any" value="${Number(c.price_delta||0)}" placeholder="Giá thêm"><label title="Lựa chọn này có trừ tồn kho không?"><input class="recipe-choice-consume" type="checkbox" ${c.consume?'checked':''}> Trừ kho</label><button type="button" class="secondary-button recipe-remove-choice">Xóa</button></div>`).join('');return `<fieldset class="recipe-option"><legend>Tùy chọn <input class="recipe-option-code" value="${escRecipe(code)}" maxlength="40" placeholder="Ví dụ: đường"></legend><label class="recipe-option-stock"><input class="recipe-option-stock-input" type="checkbox" ${option?.affects_stock?'checked':''}> Có ảnh hưởng tồn kho</label><div class="recipe-choices">${choices}</div><button type="button" class="secondary-button recipe-add-choice">+ Thêm lựa chọn</button><button type="button" class="secondary-button recipe-remove-option">Xóa tùy chọn</button></fieldset>`;}
function recipeCatalogHtml(key,data,types,withPrice){const lines=(data||[]).map(line=>recipeLineHtml(line,types,withPrice)).join('');return `<section class="recipe-subsection"><h5>${key==='toppings'?'Topping':'Bao bì'} <span class="help-tip" title="${key==='toppings'?'Thành phần khách có thể chọn thêm.':'Vật tư sử dụng khi hoàn thành món.'}">?</span></h5><div class="recipe-catalog-lines" data-key="${key}">${lines}</div><button type="button" class="secondary-button recipe-add-catalog-line" data-key="${key}">+ Thêm dòng</button></section>`;}
function renderRecipeBuilder(data){const holder=document.getElementById('recipeBuilder');if(!holder)return;data=data&&typeof data==='object'?data:{};const sizes=data.sizes&&typeof data.sizes==='object'?data.sizes:{M:{price_delta:0,ingredients:[]}};const options=data.options&&typeof data.options==='object'?data.options:{};holder.innerHTML=`<div class="recipe-intro"><h4>Công thức món</h4><p>Chọn nguyên liệu và nhập lượng dùng cho một món. <span class="help-tip" title="Định lượng là số lượng nguyên liệu cần dùng để pha một món.">?</span></p></div><section class="recipe-section"><h4>Kích cỡ <span class="help-tip" title="Lượng nguyên liệu có thể thay đổi theo size.">?</span></h4><div id="recipeSizes">${Object.entries(sizes).map(([code,size])=>recipeSizeHtml(code,size)).join('')}</div><button type="button" class="secondary-button" id="recipeAddSize">+ Thêm kích cỡ</button></section><section class="recipe-section"><h4>Topping và bao bì</h4>${recipeCatalogHtml('toppings',data.toppings,['ingredient','topping'],true)}${recipeCatalogHtml('packaging',data.packaging,['packaging'],false)}</section><section class="recipe-section"><h4>Tùy chọn <span class="help-tip" title="Ví dụ: đường, đá hoặc lựa chọn khác của khách.">?</span></h4><div id="recipeOptions">${Object.entries(options).map(([code,opt])=>recipeOptionHtml(code,opt)).join('')}</div><button type="button" class="secondary-button" id="recipeAddOption">+ Thêm tùy chọn</button></section>`;holder.querySelectorAll('.recipe-size').forEach(bindRecipeSize);holder.querySelectorAll('.recipe-option').forEach(bindRecipeOption);holder.querySelectorAll('.recipe-line').forEach(bindRecipeLine);holder.querySelectorAll('.recipe-add-catalog-line').forEach(b=>b.onclick=()=>{const n=document.createElement('div');n.innerHTML=recipeLineHtml({},b.dataset.key==='toppings'?['ingredient','topping']:['packaging'],b.dataset.key==='toppings');const line=n.firstElementChild;b.previousElementSibling.append(line);bindRecipeLine(line);});document.getElementById('recipeAddSize').onclick=()=>{const n=document.createElement('div');n.innerHTML=recipeSizeHtml('Size'+(holder.querySelectorAll('.recipe-size').length+1),{price_delta:0,ingredients:[]});const size=n.firstElementChild;document.getElementById('recipeSizes').append(size);bindRecipeSize(size);};document.getElementById('recipeAddOption').onclick=()=>{const n=document.createElement('div');n.innerHTML=recipeOptionHtml('tuy_chon_'+(holder.querySelectorAll('.recipe-option').length+1),{choices:[]});const option=n.firstElementChild;document.getElementById('recipeOptions').append(option);bindRecipeOption(option);};}
function bindRecipeSize(size){size.querySelector('.recipe-add-line').onclick=()=>{const n=document.createElement('div');n.innerHTML=recipeLineHtml({},['ingredient','topping','packaging']);const line=n.firstElementChild;size.querySelector('.recipe-lines').append(line);bindRecipeLine(line);};size.querySelector('.recipe-remove-size').onclick=()=>size.remove();}
function bindRecipeLine(line){const product=line.querySelector('.recipe-line-product'),unit=line.querySelector('.recipe-line-unit');if(product.dataset.selected)product.value=product.dataset.selected;product.onchange=()=>{const opt=product.selectedOptions[0];if(opt?.dataset.unit)unit.value=opt.dataset.unit;};line.querySelector('.recipe-remove-line').onclick=()=>line.remove();}
function bindRecipeOption(option){option.querySelector('.recipe-add-choice').onclick=()=>{const n=document.createElement('div');n.innerHTML=recipeOptionHtml('x',{choices:[{}]});const choice=n.querySelector('.recipe-choice');option.querySelector('.recipe-choices').append(choice);bindRecipeChoice(choice);};option.querySelectorAll('.recipe-choice').forEach(bindRecipeChoice);option.querySelector('.recipe-remove-option').onclick=()=>option.remove();}
function bindRecipeChoice(choice){choice.querySelector('.recipe-remove-choice').onclick=()=>choice.remove();}
function readRecipeLines(host){return [...host.querySelectorAll('.recipe-line')].map(line=>{const id=Number(line.querySelector('.recipe-line-product').value);if(!id)return null;const out={product_id:id,qty:Number(line.querySelector('.recipe-line-qty').value),unit:line.querySelector('.recipe-line-unit').value.trim(),consume:line.querySelector('.recipe-line-consume').checked};const price=line.querySelector('.recipe-line-price');if(price)out.price=Number(price.value||0);return out;}).filter(Boolean);}
function syncRecipeBuilder(){const current=JSON.parse(document.getElementById('productRecipeData').value||'{}'),sizes={};document.querySelectorAll('#recipeSizes .recipe-size').forEach(size=>{const code=size.querySelector('.recipe-size-code').value.trim();if(code)sizes[code]={price_delta:Number(size.querySelector('.recipe-size-delta').value||0),ingredients:readRecipeLines(size.querySelector('.recipe-lines'))};});const options={};document.querySelectorAll('#recipeOptions .recipe-option').forEach(option=>{const code=option.querySelector('.recipe-option-code').value.trim();if(!code)return;options[code]={affects_stock:option.querySelector('.recipe-option-stock-input').checked,affects_price:[...option.querySelectorAll('.recipe-choice-delta')].some(x=>Number(x.value||0)!==0),choices:[...option.querySelectorAll('.recipe-choice')].map(c=>({code:c.querySelector('.recipe-choice-code').value.trim(),label:c.querySelector('.recipe-choice-label').value.trim(),price_delta:Number(c.querySelector('.recipe-choice-delta').value||0),consume:c.querySelector('.recipe-choice-consume').checked}))};});current.version=Number(current.version||1);current.base_size=sizes[current.base_size]?current.base_size:(Object.keys(sizes)[0]||'M');current.sizes=sizes;current.options=options;current.toppings=readRecipeLines(document.querySelector('[data-key="toppings"]'));current.packaging=readRecipeLines(document.querySelector('[data-key="packaging"]'));document.getElementById('productRecipeData').value=JSON.stringify(current);}
function toggleRecipeFields(){const type=document.getElementById('productItemType'),enabled=document.getElementById('productRecipeEnabled'),toggleGroup=document.getElementById('recipeToggleGroup'),group=document.getElementById('recipeDataGroup'),priceGroup=document.getElementById('sellingPriceGroup'),price=document.getElementById('productSellingPrice'),directGroup=document.getElementById('directSaleGroup'),direct=document.getElementById('productDirectSale');if(!type||!enabled||!group)return;const isPrepared=type.value==='prepared',directType=['ingredient','topping','packaging'].includes(type.value);if(toggleGroup)toggleGroup.hidden=!isPrepared;enabled.disabled=!isPrepared;if(!isPrepared)enabled.checked=false;group.style.display=isPrepared?'block':'none';if(directGroup)directGroup.hidden=!directType;if(direct){direct.disabled=!directType;if(!directType)direct.checked=isPrepared||type.value==='goods';}if(priceGroup)priceGroup.hidden=false;if(price){price.required=isPrepared||type.value==='goods'||(directType&&direct.checked);price.disabled=false;}const hints={ingredient:'Nguyên liệu dùng cho tồn kho; có thể bật bán trực tiếp nếu có giá bán.',prepared:'Món pha chế: cấu hình kích cỡ, định lượng, topping và lựa chọn.',topping:'Thành phần khách có thể chọn thêm; có thể bật bán trực tiếp.',packaging:'Vật tư sử dụng khi hoàn thành món; có thể bật bán trực tiếp.',goods:'Sản phẩm cũ; loại Hàng hóa không dùng để tạo mới.'};document.getElementById('productTypeHint').textContent=hints[type.value]||'';if(isPrepared&&!document.getElementById('recipeBuilder').children.length){try{renderRecipeBuilder(JSON.parse(document.getElementById('productRecipeData').value||'{}'));}catch(e){renderRecipeBuilder(null);}}}
document.getElementById('productItemType')?.addEventListener('change',toggleRecipeFields);document.getElementById('productRecipeEnabled')?.addEventListener('change',toggleRecipeFields);document.getElementById('productForm')?.addEventListener('submit',()=>{if(document.getElementById('productItemType').value==='prepared')syncRecipeBuilder();});
function setProductImagePreview(src){const preview=document.getElementById('v611ImagePreview'),ph=document.getElementById('v611ImagePlaceholder'),help=document.getElementById('v611ImageHelp'),file=document.getElementById('v611ProductImage');if(file)file.value='';if(src){preview.src=src;preview.hidden=false;if(ph)ph.hidden=true;if(help)help.textContent='Ảnh hiện tại. Chọn file mới để thay thế.';}else{preview.removeAttribute('src');preview.hidden=true;if(ph)ph.hidden=false;if(help)help.textContent='JPG, JPEG, PNG hoặc WEBP, tối đa 5 MB. Để trống khi sửa nếu giữ ảnh cũ.';}}
async function saveProductStock(){
 const form=document.getElementById('productForm'),stock=document.getElementById('productStockQuantity'),id=form?.product_id?.value||'';
 const value=Number(stock?.value);
 if(!id||!Number.isSafeInteger(value)||value<0||value>2147483647){SalesUI.notify('Số lượng tồn kho phải là số nguyên từ 0 đến 2.147.483.647.');return;}
 if(!(await SalesUI.confirm('Xác nhận cập nhật tồn kho thành '+value+' sản phẩm?',{title:'Xác nhận tồn kho',confirmText:'Lưu tồn kho'})))return;
 form.querySelector('input[name="action"]').value='adjust_stock';form.submit();
}
const _openProductModal=window.openProductModal;window.openProductModal=function(){const f=document.getElementById('productForm');if(f){f.reset();f.product_id.value='';f.querySelector('input[name="action"]').value='save';document.getElementById('productItemType').querySelector('option[data-legacy-goods]')?.remove();toggleRecipeFields();const stock=document.getElementById('productStockQuantity');if(stock){stock.readOnly=false;stock.required=true;}const stockButton=document.getElementById('saveProductStock');if(stockButton)stockButton.hidden=true;const hint=document.getElementById('productStockHint');if(hint)hint.textContent='Tồn kho khi thêm mới.';document.getElementById('productBarcodeInfo').hidden=true;document.getElementById('productBarcodeInfo').style.display='none';document.querySelector('#productModal .modal-header h3').textContent='Thêm sản phẩm';setProductImagePreview('');}if(_openProductModal)_openProductModal();};
</script>
<script src="assets/js/quagga2_experimental.js?v=20261221v"></script>
<script>
function showProductInfo(btn){const r=btn.closest('tr'),code=r.dataset.barcode,svg=document.getElementById('productInfoBarcodeImage'),form=document.getElementById('productGenerateBarcode');document.getElementById('productInfoName').textContent=r.dataset.name;document.getElementById('productInfoBarcode').textContent=code?'Mã vạch: '+code:'Chưa có mã vạch';svg.replaceChildren();form.hidden=!!code.trim();form.product_id.value=r.dataset.id;if(code.trim()&&typeof JsBarcode==='function'){try{JsBarcode(svg,code,{format:'CODE128',width:2,height:70,margin:12,displayValue:true,background:'#ffffff',lineColor:'#000000'});}catch(e){svg.replaceChildren();}}document.getElementById('productInfoModal').classList.add('show');}
function editProductDb(btn){const r=btn.closest('tr'),f=document.getElementById('productForm');if(!r||!f)return;f.product_id.value=r.dataset.id;const typeSelect=document.getElementById('productItemType');typeSelect.querySelector('option[data-legacy-goods]')?.remove();if(r.dataset.itemType==='goods'){const legacy=document.createElement('option');legacy.value='goods';legacy.textContent='Hàng hóa (dữ liệu cũ)';legacy.dataset.legacyGoods='1';legacy.disabled=true;typeSelect.append(legacy);}document.getElementById('productBarcodeInfo').hidden=false;document.getElementById('productBarcodeInfo').style.display='flex';f.product_name.value=r.dataset.name;f.category_id.value=r.dataset.categoryId;document.getElementById('productBarcode').value=r.dataset.barcode;f.selling_price.value=window.SalesMoney?SalesMoney.format(r.dataset.price):r.dataset.price;f.stock_quantity.value=r.dataset.stock;f.stock_quantity.readOnly=false;f.stock_quantity.required=false;const stockButton=document.getElementById('saveProductStock');if(stockButton)stockButton.hidden=false;const stockHint=document.getElementById('productStockHint');if(stockHint)stockHint.textContent='Nhập số tồn mới rồi bấm Lưu tồn kho. Không tạo phiếu nhập hàng.';f.min_stock.value=r.dataset.min;f.unit.value=r.dataset.unit;f.status.value=r.dataset.statusValue;f.supplier_id.value=r.dataset.supplierId||'';f.item_type.value=r.dataset.itemType||'goods';f.recipe_enabled.checked=r.dataset.recipeEnabled==='1';f.recipe_data.value=r.dataset.recipeData||'';if(f.item_type.value==='prepared'){try{renderRecipeBuilder(JSON.parse(f.recipe_data.value||'{}'));}catch(e){renderRecipeBuilder(null);}}const directTypes=['ingredient','topping','packaging'];const directSale=document.getElementById('productDirectSale');if(directSale)directSale.checked=directTypes.includes(r.dataset.itemType)&&Number(r.dataset.price)>0;toggleRecipeFields();setProductImagePreview(r.dataset.image||'');document.querySelector('#productModal .modal-header h3').textContent='Cập nhật sản phẩm';document.getElementById('productModal').classList.add('show');}</script>

</body>
</html>