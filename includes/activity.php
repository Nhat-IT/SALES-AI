<?php
function activity_query(PDO $pdo,array $input,int $limit): array {
 $f=[]; foreach(['store_id','from','to','kind'] as $key){$f[$key]=$input[$key]??'';if(!is_string($f[$key]))throw new InvalidArgumentException('Bộ lọc không hợp lệ.');}
 if($f['store_id']!==''&&!preg_match('/^\d{1,10}$/D',$f['store_id']))throw new InvalidArgumentException('Cửa hàng không hợp lệ.');
 foreach(['from','to'] as $k){$d=$f[$k];if($d!==''&&(!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$d)||!checkdate((int)substr($d,5,2),(int)substr($d,8,2),(int)substr($d,0,4))||$d<'1000-01-01'))throw new InvalidArgumentException('Ngày không hợp lệ.');}
 if($f['from']&&$f['to']&&$f['from']>$f['to'])throw new InvalidArgumentException('Từ ngày phải trước hoặc bằng đến ngày.');
 if(!in_array($f['kind'],['','login','audit'],true))throw new InvalidArgumentException('Loại sự kiện không hợp lệ.');
 $sql="SELECT e.occurred_at,e.store_id,s.store_name,e.kind,e.account,e.action,e.reference,e.target_type,e.target_id,e.details_json FROM (
 SELECT occurred_at,store_id,'login' AS kind,username_attempt AS account,event_type AS action,'' AS reference,event_id AS seq,NULL AS target_type,NULL AS target_id,NULL AS details_json FROM login_events
 UNION ALL SELECT a.occurred_at,a.store_id,'audit',u.username,a.action,CONCAT_WS(' #',a.target_type,a.target_id),a.audit_id,a.target_type,a.target_id,a.details_json FROM audit_events a LEFT JOIN users u ON u.user_id=a.actor_user_id
 ) e LEFT JOIN stores s ON s.store_id=e.store_id WHERE 1=1";
 $params=[];foreach(['store_id'=>'e.store_id = ?','from'=>'e.occurred_at >= ?','to'=>'e.occurred_at <= ?','kind'=>'e.kind = ?'] as $key=>$clause){if($f[$key]===''||($key==='store_id'&&(int)$f[$key]===0))continue;$sql.=' AND '.$clause;$params[]=$f[$key].(['from'=>' 00:00:00','to'=>' 23:59:59.999999'][$key]??'');}
 $q=$pdo->prepare($sql.' ORDER BY e.occurred_at DESC,e.kind,e.seq DESC LIMIT '.$limit);$q->execute($params);return [$f,$q];
}

function activity_action_label(string $action): string {
 $map=[
  'login_success'=>'Đăng nhập thành công',
  'login_failed'=>'Đăng nhập thất bại',
  'logout'=>'Đăng xuất',
  'ai_forecast_run'=>'Chạy dự báo AI',
  'ai_forecast_saved'=>'Lưu dự báo AI',
  'sale.completed'=>'Bán hàng',
  'sale.transfer_confirmed'=>'Xác nhận chuyển khoản',
  'sale.transfer_cancelled'=>'Hủy xác nhận chuyển khoản',
  'purchase.created'=>'Tạo phiếu nhập hàng',
  'purchase.create'=>'Tạo phiếu nhập hàng',
  'purchase.complete'=>'Hoàn tất nhập hàng',
  'purchase.received'=>'Nhập hàng',
  'purchase.deleted'=>'Xóa phiếu nhập hàng',
  'inventory.movement'=>'Cập nhật biến động kho',
  'inventory.adjust'=>'Điều chỉnh tồn kho',
  'customer.quick_created'=>'Thêm khách hàng',
  'customer.quick_create'=>'Thêm khách hàng',
  'category.create'=>'Thêm danh mục',
  'category.restore'=>'Kích hoạt danh mục',
  'category.archive'=>'Ẩn danh mục',
  'store.name.requested'=>'Yêu cầu đổi tên cửa hàng',
  'store.settings.updated'=>'Cập nhật cài đặt cửa hàng',
  'store.bank.updated'=>'Cập nhật tài khoản ngân hàng',
  'store.create'=>'Tạo cửa hàng',
  'store.name.approved'=>'Duyệt đổi tên cửa hàng',
  'store.name.rejected'=>'Từ chối đổi tên cửa hàng',
  'store.active'=>'Mở cửa hàng',
  'store.suspended'=>'Tạm khóa cửa hàng',
  'store.closed'=>'Đóng cửa hàng',
  'user.create'=>'Thêm tài khoản',
  'user.update'=>'Cập nhật tài khoản',
  'user.toggle'=>'Đổi trạng thái tài khoản',
  'user.password'=>'Đặt lại mật khẩu tài khoản',
  'user.archive'=>'Ẩn tài khoản',
  'user.restore'=>'Khôi phục tài khoản',
  'owner.toggle'=>'Đổi trạng thái chủ cửa hàng',
  'audit.export'=>'Xuất nhật ký hoạt động',
  'password.first_change'=>'Đổi mật khẩu lần đầu',
  'password.change'=>'Đổi mật khẩu',
  'profile.update'=>'Cập nhật hồ sơ',
  'profile.submit'=>'Gửi yêu cầu hồ sơ',
  'profile.approve'=>'Duyệt yêu cầu hồ sơ',
  'profile.approved'=>'Duyệt yêu cầu hồ sơ',
  'profile.reject'=>'Từ chối yêu cầu hồ sơ',
  'profile.rejected'=>'Từ chối yêu cầu hồ sơ',
  'avatar.update'=>'Cập nhật ảnh đại diện',
  'security.pin_setup'=>'Thiết lập PIN khóa phiên',
  'security.pin_change'=>'Đổi PIN khóa phiên',
  'security.pin_unlock'=>'Mở khóa phiên',
  'security.pin_failed'=>'Nhập PIN không đúng',
  'backup.create'=>'Tạo bản sao lưu',
  'backup.download'=>'Tải bản sao lưu',
  'restore.preview'=>'Xem trước khôi phục',
  'restore.completed'=>'Hoàn tất khôi phục',
  'phase2.error'=>'Lỗi sao lưu / khôi phục',
  'catalog.products.save'=>'Thêm sản phẩm',
  'catalog.products.update'=>'Cập nhật sản phẩm',
  'catalog.categories.save'=>'Thêm danh mục',
  'catalog.categories.update'=>'Cập nhật danh mục',
  'catalog.customers.save'=>'Thêm khách hàng',
  'catalog.customers.update'=>'Cập nhật khách hàng',
  'catalog.suppliers.save'=>'Thêm nhà cung cấp',
  'catalog.suppliers.update'=>'Cập nhật nhà cung cấp',
 ];
 if(isset($map[$action])) return $map[$action];
 $pretty=trim(str_replace(['.','_','-'],' ',$action));
 return $pretty!==''?ucfirst($pretty):$action;
}

function activity_target_type_label(string $type): string {
 $map=[
  'product'=>'Sản phẩm',
  'products'=>'Sản phẩm',
  'ai_forecasts'=>'Dự báo AI',
  'forecasts'=>'Dự báo AI',
  'categories'=>'Danh mục sản phẩm',
  'customers'=>'Khách hàng',
  'suppliers'=>'Nhà cung cấp',
  'sales_orders'=>'Đơn hàng bán',
  'purchase_orders'=>'Đơn nhập hàng',
  'purchases'=>'Đơn nhập hàng',
  'users'=>'Tài khoản người dùng',
  'stores'=>'Cửa hàng',
  'store_name_requests'=>'Yêu cầu đổi tên cửa hàng',
  'store_payment_settings'=>'Thanh toán cửa hàng',
  'backup_jobs'=>'Bản sao lưu',
  'restore_jobs'=>'Khôi phục dữ liệu',
  'backup_restore'=>'Sao lưu / khôi phục',
  'profile_requests'=>'Yêu cầu hồ sơ',
  'activity'=>'Nhật ký hoạt động',
 ];
 if(isset($map[$type])) return $map[$type];
 if($type==='') return '';
 $pretty=trim(str_replace(['.','_','-'],' ',$type));
 return $pretty!==''?ucfirst($pretty):$type;
}

function activity_name_from_details(?string $json): string {
 if($json===null||$json==='') return '';
 try {$d=json_decode($json,true,512,JSON_THROW_ON_ERROR);} catch(Throwable $e){return '';}
 if(!is_array($d)) return '';
 foreach(['name','product_name','customer_name','supplier_name','store_name','purchase_code','order_code','proposed_name','old_name','full_name','target_username'] as $key){
  if(!empty($d[$key])&&is_scalar($d[$key])) return (string)$d[$key];
 }
 return '';
}

function activity_fetch_names(PDO $pdo,string $sql,array $ids): array {
 $ids=array_values(array_unique(array_filter($ids,static fn($id)=>$id>0)));
 if(!$ids) return [];
 $marks=implode(',',array_fill(0,count($ids),'?'));
 $q=$pdo->prepare(sprintf($sql,$marks));
 $q->execute($ids);
 $out=[];
 foreach($q as $row){$out[(int)$row['id']]=(string)$row['name'];}
 return $out;
}

function activity_resolve_target_names(PDO $pdo,array $rows): array {
 $groups=[];
 foreach($rows as $row){
  $type=(string)($row[7]??'');
  $id=(int)($row[8]??0);
  if($type===''||$id<1) continue;
  $groups[$type][$id]=$id;
 }
 $names=[];
 $specs=[
  'product'=>['SELECT product_id AS id, product_name AS name FROM products WHERE product_id IN (%s)'],
  'products'=>['SELECT product_id AS id, product_name AS name FROM products WHERE product_id IN (%s)'],
  'categories'=>['SELECT category_id AS id, category_name AS name FROM categories WHERE category_id IN (%s)'],
  'customers'=>['SELECT customer_id AS id, customer_name AS name FROM customers WHERE customer_id IN (%s)'],
  'suppliers'=>['SELECT supplier_id AS id, supplier_name AS name FROM suppliers WHERE supplier_id IN (%s)'],
  'sales_orders'=>['SELECT order_id AS id, order_code AS name FROM sales_orders WHERE order_id IN (%s)'],
  'purchase_orders'=>['SELECT purchase_id AS id, purchase_code AS name FROM purchase_orders WHERE purchase_id IN (%s)'],
  'purchases'=>['SELECT purchase_id AS id, purchase_code AS name FROM purchase_orders WHERE purchase_id IN (%s)'],
  'users'=>['SELECT user_id AS id, COALESCE(NULLIF(full_name,\'\'), username) AS name FROM users WHERE user_id IN (%s)'],
  'stores'=>['SELECT store_id AS id, store_name AS name FROM stores WHERE store_id IN (%s)'],
  'store_payment_settings'=>['SELECT store_id AS id, store_name AS name FROM stores WHERE store_id IN (%s)'],
  'store_name_requests'=>['SELECT request_id AS id, COALESCE(NULLIF(proposed_name,\'\'), old_name) AS name FROM store_name_requests WHERE request_id IN (%s)'],
  'profile_requests'=>['SELECT request_id AS id, full_name AS name FROM profile_requests WHERE request_id IN (%s)'],
  'backup_jobs'=>['SELECT backup_id AS id, CONCAT(\'Bản sao lưu #\', backup_id) AS name FROM backup_jobs WHERE backup_id IN (%s)'],
  'restore_jobs'=>['SELECT restore_id AS id, CONCAT(\'Khôi phục #\', restore_id) AS name FROM restore_jobs WHERE restore_id IN (%s)'],
 ];
 foreach($specs as $type=>$sql){
  if(empty($groups[$type])) continue;
  try {$names[$type]=activity_fetch_names($pdo,$sql[0],$groups[$type]);}
  catch(Throwable $e){error_log('Activity target names '.$type.': '.$e->getMessage());$names[$type]=[];}
 }
 return $names;
}

function activity_target_label(array $row,array $names): string {
 $kind=(string)($row[3]??'');
 $type=(string)($row[7]??'');
 $id=(int)($row[8]??0);
 if($kind==='login'||$type==='') return 'Phiên đăng nhập';
 $kindLabel=activity_target_type_label($type);
 $specific=$names[$type][$id]??'';
 if($specific==='') $specific=activity_name_from_details(isset($row[9])?(string)$row[9]:null);
 if($specific!=='') return $kindLabel.': '.$specific;
 return $kindLabel!==''?$kindLabel:'Đối tượng';
}
