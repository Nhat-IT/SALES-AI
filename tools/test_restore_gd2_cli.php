<?php
declare(strict_types=1);
/** Chỉ dùng CLI, CHỈ database có hậu tố _test/_sandbox; tạo mẫu rồi thử khôi phục customer thiếu. */
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once dirname(__DIR__).'/includes/permissions.php';
require_once dirname(__DIR__).'/includes/phase2_backup.php';
$pdo=sales_db();$dbName=(string)$pdo->query('SELECT DATABASE()')->fetchColumn();
if(!preg_match('/(?:_test|_sandbox)$/D',$dbName)){fwrite(STDERR,"TỪ CHỐI: chỉ chạy trên database *_test hoặc *_sandbox. Hiện tại: {$dbName}\n");exit(2);}
$storeId=filter_var($argv[1]??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
if(!$storeId){fwrite(STDERR,"Cách chạy: php tools/test_restore_gd2_cli.php <store_id>\n");exit(2);}
$actor=(int)$pdo->query("SELECT user_id FROM users WHERE role='super_admin' AND status=1 ORDER BY user_id LIMIT 1")->fetchColumn();
if($actor<1)throw new RuntimeException('Database thử nghiệm chưa có Super Admin.');
$_SESSION['user_id']=$actor;
$pdo->beginTransaction();
try {
 $q=$pdo->prepare('INSERT INTO customers(store_id,customer_name,phone) VALUES(?,?,?)');
 $q->execute([$storeId,'RESTORE TEST '.bin2hex(random_bytes(4)),null]);$customerId=(int)$pdo->lastInsertId();
 $pdo->commit();
}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
try {
 $backup=sales_backup_create($pdo,(int)$storeId,$actor);
 $q=$pdo->prepare('DELETE FROM customers WHERE store_id=? AND customer_id=?');
 $q->execute([$storeId,$customerId]);if($q->rowCount()!==1)throw new RuntimeException('Không thể tạo tình huống thử thiếu khách hàng.');
 [$previewId,$plan,$job]=sales_restore_preview($pdo,$backup,$actor,'customer',$customerId);
 if($plan['missing']!==1||$plan['foreign_conflicts']!==0)throw new RuntimeException('Xem trước sai: '.json_encode($plan));
 $result=sales_restore_execute($pdo,$previewId,$actor,(string)$job['store_name']);
 $q=$pdo->prepare('SELECT COUNT(*) FROM customers WHERE store_id=? AND customer_id=?');$q->execute([$storeId,$customerId]);
 if((int)$q->fetchColumn()!==1||$result['restored']!==1)throw new RuntimeException('Kiểm tra khôi phục thất bại.');
 echo "PASS: restored customer {$customerId} for store {$storeId}; backup={$backup}; safety={$result['safety_backup_id']}; restore={$previewId}\n";
}catch(Throwable $e){fwrite(STDERR,"FAIL: ".$e->getMessage().". Chỉ sửa dữ liệu trên database thử nghiệm.\n");exit(1);}
