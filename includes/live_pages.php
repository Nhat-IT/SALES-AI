<?php
/** SALES AI: màn hình nghiệp vụ MySQL theo cửa hàng, không có bản ghi giao diện viết sẵn. */
declare(strict_types=1);
require_once __DIR__ . '/permissions.php';
require_once __DIR__ . '/product_images.php';
$module = $liveModule ?? '';
$modules = ['categories','products','customers','suppliers','purchases','inventory'];
if (!in_array($module,$modules,true)) { http_response_code(404); exit; }
require_roles($module === 'customers' ? ['store_admin','manager','employee'] : ['store_admin','manager']);
$store = sales_store_id();
if (!$store) { http_response_code(403); exit('Thiếu cửa hàng'); }
$pdo = sales_db();
function live_e(mixed $v): string { return htmlspecialchars((string)($v??''),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8'); }
function live_n(mixed $v): string { return sales_locale()==='en'?number_format((float)$v,0,'.',','):number_format((float)$v,0,',','.'); }
function live_title(mixed $v): string { return preg_replace('/^\[DEMO\]\s*/iu','',(string)($v??''))??(string)$v; }
function live_post_text(string $key,int $max,bool $required=false): string {
 $value=trim((string)($_POST[$key]??''));
 if (($required&&$value==='')||mb_strlen($value)>$max)throw new DomainException('Dữ liệu '. $key .' không hợp lệ (tối đa '.$max.' ký tự).');
 return $value;
}
function live_post_int(string $key,int $min=0,int $max=1000000000): int {
 $v=filter_var($_POST[$key]??null,FILTER_VALIDATE_INT);
 if($v===false||$v<$min||$v>$max)throw new DomainException('Giá trị '.$key.' phải là số nguyên hợp lệ.');
 return (int)$v;
}
function live_post_money(string $key): float {
 $n=sales_parse_money($_POST[$key]??'');
 if($n===null)throw new DomainException('Số tiền '.$key.' không hợp lệ.');
 return $n;
}
function live_verify_owned(PDO $pdo,string $table,string $pk,int $id,int $store): bool {
 $q=$pdo->prepare("SELECT 1 FROM `$table` WHERE `$pk`=? AND store_id=? LIMIT 1");$q->execute([$id,$store]);return $q->fetchColumn()!==false;
}
function live_notice(string $msg,bool $error=false): void {$_SESSION['live_flash']=['message'=>$msg,'error'=>$error];}
function live_redirect(string $path): never {header('Location: '.$path,true,303);exit;}
$back=$module.'.php';
if (($_SERVER['REQUEST_METHOD']??'GET')==='GET' && ($_GET['export']??'')==='csv') {
    $exports=[
      'products'=>['product_id','product_name','category_id','supplier_id','barcode','cost_price','selling_price','stock_quantity','min_stock','unit','status'],
      'categories'=>['category_id','category_name','description','status'],
      'customers'=>['customer_id','customer_name','phone','email','address'],
      'suppliers'=>['supplier_id','supplier_name','phone','email','address','tax_code','status'],
      'purchases'=>['purchase_id','purchase_code','supplier_id','user_id','purchase_date','total_amount','purchase_status'],
      'inventory'=>['transaction_id','product_id','user_id','transaction_type','quantity','reference_type','reference_id','transaction_date','note']
    ];
    $tab=['purchases'=>'purchase_orders','inventory'=>'inventory_transactions'][$module]??$module;
    $cols=$exports[$module];$select=implode(',',array_map(static fn($col)=>'`'.$col.'`',$cols));
    $query=$pdo->prepare("SELECT $select FROM `$tab` WHERE store_id=? ORDER BY `{$cols[0]}` DESC LIMIT 10000");$query->execute([$store]);
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="sales_ai_'.$module.'_'.date('Ymd_His').'.csv"');
    header('Cache-Control: no-store');
    $out=fopen('php://output','wb');fwrite($out,"\xEF\xBB\xBF");fputcsv($out,$cols,',','"','');
    while ($row=$query->fetch()) {
      $values=[];foreach($cols as $c) {
        $v=(string)($row[$c]??'');
        if(preg_match('/^\s*[=+@\-]/u',$v))$v="'".$v; // chặn CSV formula injection
        $values[]=$v;
      }fputcsv($out,$values,',','"','');
    }
    fclose($out);exit;
}
if(($_SERVER['REQUEST_METHOD']??'GET')==='POST') {
 try {
  if(!sales_check_csrf((string)($_POST['csrf']??'')))throw new DomainException('Mã bảo vệ biểu mẫu không hợp lệ.');
  if(($_SESSION['store_status']??'')!=='active')throw new DomainException('Cửa hàng tạm khóa, chỉ được xem dữ liệu.');
  $action=(string)($_POST['action']??'');
  $id=(int)($_POST['id']??0);
  if($action==='save' && in_array($module,['categories','products','customers','suppliers'],true)) {
   $map=['categories'=>['category_id','category_name'], 'products'=>['product_id','product_name'], 'customers'=>['customer_id','customer_name'], 'suppliers'=>['supplier_id','supplier_name']];
   [$pk,$nameCol]=$map[$module];
   if($id>0&&!live_verify_owned($pdo,$module,$pk,$id,$store))throw new DomainException('Không tìm thấy bản ghi thuộc cửa hàng.');
   $name=live_post_text($nameCol,$module==='products'||$module==='suppliers'?150:100,true);
   $params=[];$columns=[];$values=[];
   if($module==='categories'){$columns=['category_name','description','status'];$values=[$name,live_post_text('description',5000),live_post_int('status',0,1)];}
   if($module==='suppliers'){if(($email=live_post_text('email',100))!==''&&!filter_var($email,FILTER_VALIDATE_EMAIL))throw new DomainException('Email không đúng định dạng.');$columns=['supplier_name','phone','email','address','tax_code','status'];$values=[$name,live_post_text('phone',15),live_post_text('email',100),live_post_text('address',255),live_post_text('tax_code',30),live_post_int('status',0,1)];}
   if($module==='customers'){if(($email=live_post_text('email',100))!==''&&!filter_var($email,FILTER_VALIDATE_EMAIL))throw new DomainException('Email không đúng định dạng.');$columns=['customer_name','phone','email','address'];$values=[$name,live_post_text('phone',15),live_post_text('email',100),live_post_text('address',255)];}
   if($module==='products'){
    $cat=live_post_int('category_id',1);$supplier=(int)($_POST['supplier_id']??0);
    $q=$pdo->prepare('SELECT 1 FROM categories WHERE store_id=? AND category_id=? AND status=1');$q->execute([$store,$cat]);if(!$q->fetchColumn())throw new DomainException('Danh mục không thuộc cửa hàng hoặc đã ẩn.');
    if($supplier>0){$q=$pdo->prepare('SELECT 1 FROM suppliers WHERE store_id=? AND supplier_id=? AND status=1');$q->execute([$store,$supplier]);if(!$q->fetchColumn())throw new DomainException('Nhà cung cấp không hợp lệ.');}
    $barcode=live_post_text('barcode',100);$barcode=$barcode===''?null:$barcode;
    if($barcode){$q=$pdo->prepare('SELECT product_id FROM products WHERE barcode=? AND product_id<>? LIMIT 1');$q->execute([$barcode,$id]);if($q->fetchColumn())throw new DomainException('Mã vạch đã tồn tại.');}
    $columns=['product_name','category_id','supplier_id','barcode','description','cost_price','selling_price','min_stock','unit','status'];
    $values=[$name,$cat,$supplier?:null,$barcode,live_post_text('description',5000),live_post_money('cost_price'),live_post_money('selling_price'),live_post_int('min_stock',0),live_post_text('unit',30),live_post_int('status',0,1)];
   }
   $pdo->beginTransaction();
   try {
    if($id){$set=implode(',',array_map(static fn($c)=>"`$c`=?",$columns));$q=$pdo->prepare("UPDATE `$module` SET $set WHERE `$pk`=? AND store_id=?");$q->execute([...$values,$id,$store]);}
    else {$fields=implode(',',array_map(static fn($c)=>"`$c`",$columns));$marks=implode(',',array_fill(0,count($columns)+1,'?'));
      if($module==='products'){$columns[]='stock_quantity';$values[]=0;$fields.=',`stock_quantity`';$marks=implode(',',array_fill(0,count($columns)+1,'?'));}
      $q=$pdo->prepare("INSERT INTO `$module` (`store_id`,$fields) VALUES ($marks)");$q->execute([$store,...$values]);$id=(int)$pdo->lastInsertId();}
    sales_audit('catalog.'.$module.'.'.($action==='save'?'save':'update'),$store,$module,$id,['name'=>$name],true);
    $pdo->commit();live_notice('Đã lưu vào MySQL thành công.');
   }catch(Throwable $e){$pdo->rollBack();throw $e;}
  } elseif($module==='purchases' && $action==='create') {
   $supplier=live_post_int('supplier_id',1);$product=live_post_int('product_id',1);$quantity=live_post_int('quantity',1,100000);$price=live_post_money('unit_price');$note=live_post_text('note',5000);
   $pdo->beginTransaction();
   try{
    $q=$pdo->prepare('SELECT 1 FROM suppliers WHERE supplier_id=? AND store_id=? AND status=1');$q->execute([$supplier,$store]);if(!$q->fetchColumn())throw new DomainException('Nhà cung cấp không thuộc cửa hàng.');
    $q=$pdo->prepare('SELECT 1 FROM products WHERE product_id=? AND store_id=?');$q->execute([$product,$store]);if(!$q->fetchColumn())throw new DomainException('Sản phẩm không thuộc cửa hàng.');
    $code='PN'.$store.'-'.date('ymd').'-'.strtoupper(bin2hex(random_bytes(5)));
    $total=round($quantity*$price,2);
    $q=$pdo->prepare("INSERT INTO purchase_orders(store_id,purchase_code,supplier_id,user_id,total_amount,purchase_status,note) VALUES (?,?,?,?,?,'pending',?)");$q->execute([$store,$code,$supplier,(int)$_SESSION['user_id'],$total,$note]);$purchase=(int)$pdo->lastInsertId();
    $q=$pdo->prepare('INSERT INTO purchase_order_details(store_id,purchase_id,product_id,quantity,unit_price,subtotal) VALUES(?,?,?,?,?,?)');$q->execute([$store,$purchase,$product,$quantity,$price,$total]);
    sales_audit('purchase.create',$store,'purchase_orders',$purchase,['code'=>$code],true);$pdo->commit();live_notice('Đã tạo phiếu nhập chờ xác nhận: '.$code);
   }catch(Throwable $e){$pdo->rollBack();throw $e;}
  } elseif($module==='purchases' && $action==='complete') {
   if($id<1)throw new DomainException('Phiếu nhập không hợp lệ.');
   $pdo->beginTransaction();try{
     $q=$pdo->prepare('SELECT purchase_code,purchase_status FROM purchase_orders WHERE purchase_id=? AND store_id=? FOR UPDATE');$q->execute([$id,$store]);$order=$q->fetch();if(!$order)throw new DomainException('Phiếu không tồn tại.');if(in_array((string)$order['purchase_status'],['received','completed'],true))throw new DomainException('Phiếu đã được hoàn tất trước đó; tồn kho không được cộng thêm.');if($order['purchase_status']!=='pending')throw new DomainException('Phiếu không ở trạng thái chờ hoặc đã hoàn tất trước đó.');
     $q=$pdo->prepare('SELECT product_id,quantity FROM purchase_order_details WHERE purchase_id=? AND store_id=? FOR UPDATE');$q->execute([$id,$store]);$details=$q->fetchAll();if(!$details)throw new DomainException('Phiếu không có dòng sản phẩm.');
     $update=$pdo->prepare('UPDATE products SET stock_quantity=stock_quantity+? WHERE product_id=? AND store_id=?');
     $ins=$pdo->prepare("INSERT INTO inventory_transactions(store_id,product_id,user_id,transaction_type,quantity,reference_type,reference_id,note) VALUES(?,?,?,'import',?,'purchase',?,?)");
     foreach($details as $d){$qty=(int)$d['quantity'];$update->execute([$qty,$d['product_id'],$store]);if($update->rowCount()!==1)throw new DomainException('Sản phẩm phiếu nhập không còn hợp lệ.');$ins->execute([$store,$d['product_id'],(int)$_SESSION['user_id'],$qty,$id,'Nhập hàng '.$order['purchase_code']]);}
     $q=$pdo->prepare("UPDATE purchase_orders SET purchase_status='received' WHERE purchase_id=? AND store_id=? AND purchase_status='pending'");$q->execute([$id,$store]);if($q->rowCount()!==1)throw new DomainException('Trạng thái phiếu đã thay đổi.');
     sales_audit('purchase.complete',$store,'purchase_orders',$id,['code'=>$order['purchase_code']],true);$pdo->commit();live_notice('Đã hoàn tất phiếu và cộng tồn kho MySQL.');
   }catch(Throwable $e){$pdo->rollBack();throw $e;}
  } elseif($module==='inventory'&&$action==='adjust') {
   $product=live_post_int('product_id',1);$delta=filter_var($_POST['delta']??null,FILTER_VALIDATE_INT);if($delta===false||$delta===0||abs($delta)>1000000)throw new DomainException('Số lượng thay đổi phải khác 0, tối đa 1 triệu.');
   $note=live_post_text('note',5000,true);
   $pdo->beginTransaction();try{
    $q=$pdo->prepare('SELECT stock_quantity,product_name FROM products WHERE product_id=? AND store_id=? FOR UPDATE');$q->execute([$product,$store]);$r=$q->fetch();if(!$r)throw new DomainException('Không tìm thấy sản phẩm của cửa hàng.');
    $after=(int)$r['stock_quantity']+$delta;if($after<0||$after>2000000000)throw new DomainException('Tồn kho sau điều chỉnh không hợp lệ.');
    $q=$pdo->prepare('UPDATE products SET stock_quantity=? WHERE product_id=? AND store_id=?');$q->execute([$after,$product,$store]);
    $q=$pdo->prepare("INSERT INTO inventory_transactions(store_id,product_id,user_id,transaction_type,quantity,reference_type,note) VALUES(?,?,?,'adjustment',?,'manual',?)");$q->execute([$store,$product,(int)$_SESSION['user_id'],$delta,$note]);
    sales_audit('inventory.adjust',$store,'products',$product,['before'=>(int)$r['stock_quantity'],'after'=>$after,'reason'=>$note],true);$pdo->commit();live_notice('Đã cập nhật tồn kho và ghi lịch sử MySQL.');
   }catch(Throwable $e){$pdo->rollBack();throw $e;}
  } else throw new DomainException('Thao tác chưa được hỗ trợ.');
 }catch(DomainException $e){live_notice($e->getMessage(),true);}catch(PDOException $e){error_log('Live '.$module.' database: '.$e->getMessage());live_notice('Dữ liệu không thể lưu. Kiểm tra ràng buộc hoặc giá trị trùng.',true);}catch(Throwable $e){error_log('Live '.$module.': '.$e->getMessage());live_notice('Thao tác chưa hoàn tất. Hãy kiểm tra lại.',true);}
 live_redirect($back);
}
$flash=$_SESSION['live_flash']??null;unset($_SESSION['live_flash']);
$q=trim((string)($_GET['q']??''));if(mb_strlen($q)>100)$q=mb_substr($q,0,100);
$page=max(1,min(100000,(int)($_GET['page']??1)));$limit=25;$offset=($page-1)*$limit;
$term='%'.$q.'%';$rows=[];$total=0;$stats=[];$edit=null;$options=[];$suppliers=[];$categories=[];
$titles=['categories'=>ui_raw('Danh mục sản phẩm','Product categories'),'products'=>ui_raw('Quản lý sản phẩm','Products'),'customers'=>ui_raw('Khách hàng','Customers'),'suppliers'=>ui_raw('Nhà cung cấp','Suppliers'),'purchases'=>ui_raw('Nhập hàng','Purchases'),'inventory'=>ui_raw('Quản lý kho','Inventory')];
$labels=['categories'=>ui_raw('Danh mục','Categories'),'products'=>ui_raw('Sản phẩm','Products'),'customers'=>ui_raw('Khách hàng','Customers'),'suppliers'=>ui_raw('Nhà cung cấp','Suppliers')];
$fields=[
 'categories'=>[['category_name','Tên danh mục','text'],['description','Mô tả','textarea'],['status','Trạng thái','status']],
 'customers'=>[['customer_name','Tên khách hàng','text'],['phone','Số điện thoại','tel'],['email','Email','email'],['address','Địa chỉ','text']],
 'suppliers'=>[['supplier_name','Tên nhà cung cấp','text'],['phone','Số điện thoại','tel'],['email','Email','email'],['address','Địa chỉ','text'],['tax_code','Mã số thuế','text'],['status','Trạng thái','status']],
 'products'=>[['product_name','Tên sản phẩm','text'],['category_id','Danh mục','category'],['supplier_id','Nhà cung cấp','supplier'],['barcode','Barcode','text'],['description','Mô tả','textarea'],['cost_price','Giá nhập','number'],['selling_price','Giá bán','number'],['min_stock','Tồn tối thiểu','integer'],['unit','Đơn vị','text'],['status','Trạng thái','status']]
];
try {
 if(in_array($module,['products','purchases','inventory'],true)){$c=$pdo->prepare('SELECT product_id,product_name,stock_quantity,unit,cost_price FROM products WHERE store_id=? ORDER BY product_name');$c->execute([$store]);$options=$c->fetchAll();}
 if(in_array($module,['products','categories'],true)){$c=$pdo->prepare('SELECT category_id,category_name FROM categories WHERE store_id=? AND status=1 ORDER BY category_name');$c->execute([$store]);$categories=$c->fetchAll();}
 if(in_array($module,['products','purchases','suppliers'],true)){$c=$pdo->prepare('SELECT supplier_id,supplier_name FROM suppliers WHERE store_id=? AND status=1 ORDER BY supplier_name');$c->execute([$store]);$suppliers=$c->fetchAll();}
 if(in_array($module,['categories','customers','products','suppliers'],true)) {
  $pk=['categories'=>'category_id','customers'=>'customer_id','products'=>'product_id','suppliers'=>'supplier_id'][$module];
  $name=['categories'=>'category_name','customers'=>'customer_name','products'=>'product_name','suppliers'=>'supplier_name'][$module];
  $filter=" WHERE t.store_id=? AND (t.`$name` LIKE ?".($module==='products'?' OR t.barcode LIKE ?':'').')';
  $arg=[$store,$term];if($module==='products')$arg[]=$term;
  $join=$module==='products'?' LEFT JOIN categories c ON c.category_id=t.category_id AND c.store_id=t.store_id LEFT JOIN suppliers s ON s.supplier_id=t.supplier_id AND s.store_id=t.store_id ':' ';
  $extra=$module==='products'?',c.category_name,s.supplier_name':'';
  $stmt=$pdo->prepare("SELECT COUNT(*) FROM `$module` t $filter");$stmt->execute($arg);$total=(int)$stmt->fetchColumn();
  $stmt=$pdo->prepare("SELECT t.*$extra FROM `$module` t $join $filter ORDER BY t.`$pk` DESC LIMIT $limit OFFSET $offset");$stmt->execute($arg);$rows=$stmt->fetchAll();
  if(isset($_GET['edit'])&&(int)$_GET['edit']>0){$ed=$pdo->prepare("SELECT * FROM `$module` WHERE `$pk`=? AND store_id=?");$ed->execute([(int)$_GET['edit'],$store]);$edit=$ed->fetch()?:null;}
 }elseif($module==='purchases'){
  $stmt=$pdo->prepare("SELECT COUNT(*) FROM purchase_orders WHERE store_id=? AND purchase_code LIKE ?");$stmt->execute([$store,$term]);$total=(int)$stmt->fetchColumn();
  $stmt=$pdo->prepare("SELECT p.purchase_id,p.purchase_code,p.purchase_date,p.purchase_status,p.total_amount,s.supplier_name,u.full_name,COALESCE(SUM(d.quantity),0) AS total_qty FROM purchase_orders p JOIN suppliers s ON s.store_id=p.store_id AND s.supplier_id=p.supplier_id JOIN users u ON u.user_id=p.user_id LEFT JOIN purchase_order_details d ON d.purchase_id=p.purchase_id AND d.store_id=p.store_id WHERE p.store_id=? AND p.purchase_code LIKE ? GROUP BY p.purchase_id,p.purchase_code,p.purchase_date,p.purchase_status,p.total_amount,s.supplier_name,u.full_name ORDER BY p.purchase_date DESC,p.purchase_id DESC LIMIT $limit OFFSET $offset");$stmt->execute([$store,$term]);$rows=$stmt->fetchAll();
 }elseif($module==='inventory'){
  $stmt=$pdo->prepare("SELECT COUNT(*) FROM products WHERE store_id=? AND product_name LIKE ?");$stmt->execute([$store,$term]);$total=(int)$stmt->fetchColumn();
  $stmt=$pdo->prepare("SELECT product_id,product_name,stock_quantity,min_stock,unit,image_path FROM products WHERE store_id=? AND product_name LIKE ? ORDER BY (stock_quantity<=min_stock) DESC,product_name ASC LIMIT $limit OFFSET $offset");$stmt->execute([$store,$term]);$rows=$stmt->fetchAll();
  $stmt=$pdo->prepare("SELECT t.transaction_id,t.transaction_date,t.transaction_type,t.quantity,t.note,p.product_name,u.full_name FROM inventory_transactions t JOIN products p ON p.product_id=t.product_id AND p.store_id=t.store_id JOIN users u ON u.user_id=t.user_id WHERE t.store_id=? ORDER BY t.transaction_date DESC,t.transaction_id DESC LIMIT 30");$stmt->execute([$store]);$stats=$stmt->fetchAll();
 }
}catch(Throwable $e){error_log('Live read '.$module.': '.$e->getMessage());$flash=['message'=>'Không thể truy vấn dữ liệu MySQL. Kiểm tra kết nối và cấu trúc database.','error'=>true];}
$pages=max(1,(int)ceil($total/$limit));
?>
<!doctype html><html lang="<?=live_e(sales_locale())?>"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1.0"><title><?=live_e($titles[$module])?> | SALES AI</title><link rel="stylesheet" href="assets/css/style.css"><link rel="stylesheet" href="assets/css/session_extras.css"><link rel="stylesheet" href="assets/css/live_mysql.css"></head><body>
<div class="app-container"><?php include dirname(__DIR__).'/includes/sidebar.php';?><main class="main-content"><?php include dirname(__DIR__).'/includes/header.php';?><div class="page-content live-main">
<div class="content-heading"><div><h2><?=live_e($titles[$module])?></h2><p><?=ui('Dữ liệu MySQL của cửa hàng hiện tại','MySQL data for the current store')?> · <?=live_n($total)?> <?=ui('bản ghi','records')?></p></div></div>
<?php if($flash):?><div class="live-alert <?=!empty($flash['error'])?'live-error':'live-success'?>" role="status"><?=live_e($flash['message'])?></div><?php endif;?>
<?php if(in_array($module,['categories','customers','products','suppliers'],true)):?>
<details class="panel live-editor" <?=isset($_GET['edit'])?'open':''?>><summary><strong><?= $edit?'Sửa':'Thêm'?> <?=live_e($labels[$module])?></strong> <span>Nhấn để mở/đóng biểu mẫu</span></summary>
<form method="post" class="live-grid"><input type="hidden" name="csrf" value="<?=sales_csrf_token()?>"><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?=live_e($edit[$pk]??0)?>">
<?php foreach($fields[$module] as [$key,$label,$type]): $value=$edit[$key]??'';?>
<div class="live-field <?= $type==='textarea'?'live-wide':''?>"><label for="live_<?=$key?>"><?=live_e($label)?></label>
<?php if($type==='textarea'):?><textarea id="live_<?=$key?>" name="<?=$key?>" rows="3"><?=live_e($value)?></textarea>
<?php elseif($type==='status'):?><select id="live_<?=$key?>" name="<?=$key?>"><option value="1" <?=((string)($edit[$key]??1)==='1')?'selected':''?>>Đang hoạt động</option><option value="0" <?=((string)($edit[$key]??1)==='0')?'selected':''?>>Tạm ẩn</option></select>
<?php elseif($type==='category'||$type==='supplier'):?><select id="live_<?=$key?>" name="<?=$key?>" <?=$type==='category'?'required':''?>><?php if($type==='supplier'):?><option value="0">Không có</option><?php else:?><option value="">Chọn danh mục</option><?php endif;?><?php foreach($type==='category'?$categories:$suppliers as $opt):$oid=$opt[$type==='category'?'category_id':'supplier_id'];?><option value="<?=$oid?>" <?=(int)$value===(int)$oid?'selected':''?>><?=live_e(live_title($opt[$type==='category'?'category_name':'supplier_name']))?></option><?php endforeach;?></select>
<?php else:?><input id="live_<?=$key?>" name="<?=$key?>" type="<?=$type==='integer'?'number':($type==='number'?'text':$type)?>" value="<?=$type==='number'?sales_format_money($value):live_e($value)?>" <?=in_array($key,['category_name','customer_name','supplier_name','product_name'],true)?'required':''?> <?=$type==='integer'?'min="0" step="1"':''?> <?=$type==='number'?'data-money="1" inputmode="decimal"':''?>><?php endif;?></div>
<?php endforeach;?><div class="live-actions live-wide"><button class="primary-button" type="submit">Lưu vào MySQL</button><?php if($edit):?><a href="<?=$back?>" class="secondary-button">Hủy sửa</a><?php endif;?></div></form></details>
<?php elseif($module==='purchases'):?>
<details class="panel live-editor"><summary><strong>Tạo phiếu nhập mới</strong><span>Phiếu chờ duyệt, chưa cộng tồn kho</span></summary><form method="post" class="live-grid"><input type="hidden" name="csrf" value="<?=sales_csrf_token()?>"><input type="hidden" name="action" value="create"><div class="live-field"><label>Nhà cung cấp</label><select name="supplier_id" required><option value="">Chọn nhà cung cấp</option><?php foreach($suppliers as $s):?><option value="<?=$s['supplier_id']?>"><?=live_e(live_title($s['supplier_name']))?></option><?php endforeach;?></select></div><div class="live-field"><label>Sản phẩm</label><select name="product_id" required><option value="">Chọn sản phẩm</option><?php foreach($options as $s):?><option value="<?=$s['product_id']?>"><?=live_e(live_title($s['product_name']))?></option><?php endforeach;?></select></div><div class="live-field"><label>Số lượng</label><input type="number" name="quantity" required min="1" max="100000"></div><div class="live-field"><label>Đơn giá nhập</label><input type="text" name="unit_price" required data-money="1" inputmode="decimal"></div><div class="live-field live-wide"><label>Ghi chú</label><textarea name="note" rows="2"></textarea></div><div class="live-actions live-wide"><button class="primary-button" type="submit">Tạo phiếu chờ xử lý</button></div></form></details>
<?php elseif($module==='inventory'):?>
<details class="panel live-editor"><summary><strong>Điều chỉnh tồn kho</strong><span>Ghi lại biến động và người thực hiện</span></summary><form method="post" class="live-grid"><input type="hidden" name="csrf" value="<?=sales_csrf_token()?>"><input type="hidden" name="action" value="adjust"><div class="live-field"><label>Sản phẩm</label><select name="product_id" required><option value="">Chọn sản phẩm</option><?php foreach($options as $s):?><option value="<?=$s['product_id']?>"><?=live_e(live_title($s['product_name']))?> (tồn <?=live_n($s['stock_quantity'])?>)</option><?php endforeach;?></select></div><div class="live-field"><label>Điều chỉnh (+ tăng, - giảm)</label><input name="delta" type="number" step="1" min="-1000000" max="1000000" required placeholder="Ví dụ: -2 hoặc 10"></div><div class="live-field live-wide"><label>Lý do điều chỉnh</label><textarea name="note" rows="2" required maxlength="5000"></textarea></div><div class="live-actions live-wide"><button class="primary-button" type="submit">Xác nhận điều chỉnh</button></div></form></details>
<?php endif;?>
<section class="panel live-list"><div class="panel-header"><div><h3>Danh sách <?=live_e($titles[$module])?></h3><p>Hiển thị từ dữ liệu đang lưu trong MySQL</p></div><a class="secondary-button" href="?<?=http_build_query(['export'=>'csv'])?>">Xuất CSV MySQL</a></div>
<form class="live-search" method="get"><input type="search" name="q" maxlength="100" placeholder="Tìm theo tên hoặc mã…" value="<?=live_e($q)?>"><button type="submit" class="secondary-button">Tìm kiếm</button><?php if($q!==''):?><a class="secondary-button" href="<?=$back?>">Xóa lọc</a><?php endif;?></form>
<div class="table-responsive"><table class="data-table"><thead><tr>
<?php if($module==='products'):?><th>Mã</th><th>Tên sản phẩm</th><th>Danh mục</th><th>Giá bán</th><th>Tồn</th><th>Tối thiểu</th><th>Trạng thái</th><th>Thao tác</th>
<?php elseif($module==='categories'):?><th>Mã</th><th>Tên danh mục</th><th>Mô tả</th><th>Trạng thái</th><th>Thao tác</th>
<?php elseif($module==='customers'):?><th>Mã</th><th>Tên khách hàng</th><th>Điện thoại</th><th>Email</th><th>Địa chỉ</th><th>Thao tác</th>
<?php elseif($module==='suppliers'):?><th>Mã</th><th>Nhà cung cấp</th><th>Điện thoại</th><th>Email</th><th>Trạng thái</th><th>Thao tác</th>
<?php elseif($module==='purchases'):?><th>Mã phiếu</th><th>Ngày tạo</th><th>Nhà cung cấp</th><th>Người nhập</th><th>Số lượng</th><th>Thành tiền</th><th>Trạng thái</th><th>Thao tác</th>
<?php else:?><th>Mã</th><th>Sản phẩm</th><th>Tồn kho</th><th>Tồn tối thiểu</th><th>Trạng thái</th><?php endif;?></tr></thead><tbody>
<?php foreach($rows as $r):?><tr>
<?php if($module==='products'):?><td><?=live_e($r['product_id'])?></td><td><span class="v611-product-name"><?=v611_product_image_html($r['image_path']??'',(int)$store,'v611-product-thumb',(string)$r['product_name'])?><strong><?=live_e(live_title($r['product_name']))?></strong></span></td><td><?=live_e(live_title($r['category_name']))?></td><td><?=sales_format_money($r['selling_price'], true)?></td><td><?=live_n($r['stock_quantity'])?></td><td><?=live_n($r['min_stock'])?></td><td><?=(int)$r['status']===1?'Đang bán':'Tạm ẩn'?></td><td><a href="?edit=<?=$r['product_id']?>">Sửa</a></td>
<?php elseif($module==='categories'):?><td><?=live_e($r['category_id'])?></td><td><?=live_e(live_title($r['category_name']))?></td><td><?=live_e($r['description'])?></td><td><?=(int)$r['status']===1?'Đang hoạt động':'Tạm ẩn'?></td><td><a href="?edit=<?=$r['category_id']?>">Sửa</a></td>
<?php elseif($module==='customers'):?><td><?=live_e($r['customer_id'])?></td><td><?=live_e($r['customer_name'])?></td><td><?=live_e($r['phone'])?></td><td><?=live_e($r['email'])?></td><td><?=live_e($r['address'])?></td><td><a href="?edit=<?=$r['customer_id']?>">Sửa</a></td>
<?php elseif($module==='suppliers'):?><td><?=live_e($r['supplier_id'])?></td><td><?=live_e(live_title($r['supplier_name']))?></td><td><?=live_e($r['phone'])?></td><td><?=live_e($r['email'])?></td><td><?=(int)$r['status']===1?'Đang hoạt động':'Tạm ẩn'?></td><td><a href="?edit=<?=$r['supplier_id']?>">Sửa</a></td>
<?php elseif($module==='purchases'):?><td><?=live_e($r['purchase_code'])?></td><td><?=live_e($r['purchase_date'])?></td><td><?=live_e(live_title($r['supplier_name']))?></td><td><?=live_e($r['full_name'])?></td><td><?=live_n($r['total_qty'])?></td><td><?=sales_format_money($r['total_amount'], true)?></td><td><?=live_e($r['purchase_status'])?></td><td><?php if($r['purchase_status']==='pending'):?><form method="post" onsubmit="return confirm('Xác nhận đã nhận hàng và cộng tồn kho?')"><input type="hidden" name="csrf" value="<?=sales_csrf_token()?>"><input type="hidden" name="action" value="complete"><input type="hidden" name="id" value="<?=$r['purchase_id']?>"><button class="secondary-button" type="submit">Hoàn tất nhập</button></form><?php else:?>Đã xử lý<?php endif;?></td>
<?php else:?><td><?=live_e($r['product_id'])?></td><td><span class="v611-product-name"><?=v611_product_image_html($r['image_path']??'',(int)$store,'v611-product-thumb',(string)$r['product_name'])?><span><?=live_e(live_title($r['product_name']))?></span></span></td><td><?=live_n($r['stock_quantity'])?> <?=live_e($r['unit'])?></td><td><?=live_n($r['min_stock'])?></td><td><?=(int)$r['stock_quantity']===0?'Hết hàng':((int)$r['stock_quantity']<=(int)$r['min_stock']?'Tồn thấp':'Bình thường')?></td><?php endif;?></tr><?php endforeach;?>
<?php if(!$rows):?><tr><td colspan="9"><div class="live-empty">Chưa có dữ liệu phù hợp trong MySQL. Bạn có thể thêm bản ghi mới nếu được cấp quyền.</div></td></tr><?php endif;?></tbody></table></div>
<div class="live-pagination"><span>Trang <?=live_n($page)?> / <?=live_n($pages)?> · Tổng <?=live_n($total)?> bản ghi</span><div><?php if($page>1):?><a href="?<?=http_build_query(['q'=>$q,'page'=>$page-1])?>">‹ Trước</a><?php endif;?><?php if($page<$pages):?><a href="?<?=http_build_query(['q'=>$q,'page'=>$page+1])?>">Tiếp ›</a><?php endif;?></div></div></section>
<?php if($module==='inventory'):?><section class="panel live-list"><div class="panel-header"><h3>Biến động kho gần nhất</h3></div><div class="table-responsive"><table class="data-table"><thead><tr><th>Thời gian</th><th>Sản phẩm</th><th>Loại</th><th>Số lượng</th><th>Người thực hiện</th><th>Ghi chú</th></tr></thead><tbody><?php foreach($stats as $r):?><tr><td><?=live_e($r['transaction_date'])?></td><td><?=live_e(live_title($r['product_name']))?></td><td><?=live_e($r['transaction_type'])?></td><td><?=live_n($r['quantity'])?></td><td><?=live_e($r['full_name'])?></td><td><?=live_e($r['note'])?></td></tr><?php endforeach;?><?php if(!$stats):?><tr><td colspan="6">Chưa có biến động kho.</td></tr><?php endif;?></tbody></table></div></section><?php endif;?>
</div><?php include dirname(__DIR__).'/includes/footer.php';?></main></div><script src="assets/js/main.js"></script></body></html>
