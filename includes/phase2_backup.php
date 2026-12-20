<?php
declare(strict_types=1);
/** SALES AI phase 2: encrypted and tenant-scoped snapshots; conservative insert-only restore. */

function sales_backup_store_tables(): array {
    return [
        'users'=>'user_id', 'categories'=>'category_id', 'customers'=>'customer_id',
        'suppliers'=>'supplier_id', 'products'=>'product_id', 'sales_orders'=>'order_id',
        'sales_order_details'=>'detail_id', 'purchase_orders'=>'purchase_id',
        'purchase_order_details'=>'detail_id', 'inventory_transactions'=>'transaction_id',
        'forecasts'=>'forecast_id', 'profile_requests'=>'request_id',
        'user_notifications'=>'notification_id', 'store_name_requests'=>'request_id',
        'sales_receipt_meta'=>'order_id',
        'store_closure_accounts'=>null, 'store_payment_settings'=>'store_id',
        'login_events'=>'event_id', 'audit_events'=>'audit_id',
    ];
}

function sales_backup_folder(): string {
    $custom = trim((string)(getenv('SALES_BACKUP_DIR') ?: ''));
    // includes/ is three levels below the XAMPP install directory (xampp/htdocs/sales_ai/includes).
    $folder = $custom !== '' ? $custom : dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . 'sales_ai_private_backups';
    if (!is_dir($folder) && !@mkdir($folder, 0700, true) && !is_dir($folder)) {
        throw new RuntimeException('Không thể tạo thư mục sao lưu. Kiểm tra quyền ghi SALES_BACKUP_DIR.');
    }
    $real = realpath($folder);
    if ($real === false || !is_writable($real)) throw new RuntimeException('Thư mục sao lưu không thể ghi.');
    $normalized = strtolower(rtrim(str_replace('\\','/',$real),'/')).'/';
    $app = realpath(dirname(__DIR__));
    $doc = !empty($_SERVER['DOCUMENT_ROOT']) ? realpath((string)$_SERVER['DOCUMENT_ROOT']) : false;
    foreach ([$app, $doc] as $public) {
        if ($public && str_starts_with($normalized, strtolower(rtrim(str_replace('\\','/',$public),'/')).'/')) {
            throw new RuntimeException('Thư mục sao lưu phải nằm ngoài thư mục website (DocumentRoot).');
        }
    }
    // Defend against setting the directory to the webroot itself.
    if ($doc && strcasecmp($real,$doc) === 0) throw new RuntimeException('Thư mục sao lưu nằm trong DocumentRoot.');
    return $real;
}

function sales_backup_key(string $folder, bool $create): string {
    $configured = getenv('SALES_BACKUP_KEY_BASE64');
    if ($configured !== false && $configured !== '') {
        $key = base64_decode($configured, true);
        if ($key === false || strlen($key) !== 32) throw new RuntimeException('SALES_BACKUP_KEY_BASE64 phải mã hóa đúng 32 byte.');
        return $key;
    }
    $file = $folder . DIRECTORY_SEPARATOR . '.sales_ai_backup.key';
    if (is_link($file)) throw new RuntimeException('Tệp khóa mã hóa không hợp lệ.');
    if (!is_file($file)) {
        if (!$create) throw new RuntimeException('Không tìm thấy khóa giải mã bản sao lưu.');
        $fp = @fopen($file, 'x');
        if ($fp === false) {
            if (!is_file($file)) throw new RuntimeException('Không thể tạo khóa mã hóa.');
        } else {
            @chmod($file, 0600);
            $random = random_bytes(32);
            if (fwrite($fp,$random)!==32) { fclose($fp); @unlink($file); throw new RuntimeException('Ghi khóa mã hóa thất bại.'); }
            fclose($fp);
        }
    }
    $key = file_get_contents($file);
    if ($key === false || strlen($key) !== 32) throw new RuntimeException('Khóa mã hóa sai định dạng.');
    return $key;
}

function sales_backup_encrypt(string $content, string $folder): string {
    if (!function_exists('openssl_encrypt') || !function_exists('gzencode')) throw new RuntimeException('PHP cần extension OpenSSL và zlib.');
    $key = sales_backup_key($folder, true);
    $iv = random_bytes(12); $tag = '';
    $compressed = gzencode($content, 6);
    if ($compressed === false) throw new RuntimeException('Không thể nén bản sao lưu.');
    $cipher = openssl_encrypt($compressed, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, 'SALES_AI_BACKUP_V2');
    if ($cipher === false || strlen($tag) !== 16) throw new RuntimeException('Không thể mã hóa bản sao lưu.');
    return 'SALESBK2' . $iv . $tag . $cipher;
}

function sales_backup_decrypt(string $data, string $folder): array {
    if (strlen($data)<37 || substr($data,0,8)!=='SALESBK2') throw new RuntimeException('Định dạng sao lưu không hỗ trợ.');
    $iv=substr($data,8,12); $tag=substr($data,20,16); $cipher=substr($data,36);
    $raw=openssl_decrypt($cipher,'aes-256-gcm',sales_backup_key($folder,false),OPENSSL_RAW_DATA,$iv,$tag,'SALES_AI_BACKUP_V2');
    if ($raw===false) throw new RuntimeException('Không thể giải mã: dữ liệu hoặc khóa sao lưu không hợp lệ.');
    $decoded=gzdecode($raw);
    if ($decoded===false) throw new RuntimeException('Nội dung sao lưu bị hỏng.');
    $payload=json_decode($decoded,true,512,JSON_THROW_ON_ERROR);
    if (!is_array($payload) || ($payload['format']??'')!=='sales-ai-tenant-v2' || !isset($payload['rows']) || !is_array($payload['rows'])) {
        throw new RuntimeException('Payload sao lưu không đúng định dạng.');
    }
    return $payload;
}

function sales_backup_create(PDO $pdo,int $storeId,int $actorId,string $scope='full_store'): int {
    if ($storeId<1 || $actorId<1 || $scope!=='full_store') throw new InvalidArgumentException('Yêu cầu sao lưu không hợp lệ.');
    $folder=sales_backup_folder();
    $q=$pdo->prepare('SELECT store_id,store_name,status FROM stores WHERE store_id=?'); $q->execute([$storeId]);
    if (!$q->fetch()) throw new DomainException('Cửa hàng không tồn tại.');
    $rowLimit=150000;
    $maxBytes=100*1024*1024;
    $data=['format'=>'sales-ai-tenant-v2','version'=>2,'store_id'=>$storeId,'created_at'=>gmdate('c'),'scope'=>$scope,'store'=>[], 'rows'=>[]];
    // REPEATABLE READ makes all InnoDB SELECTs see a common consistent snapshot.
    $pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
    $pdo->beginTransaction();
    try {
        $q=$pdo->prepare('SELECT * FROM stores WHERE store_id=?');$q->execute([$storeId]);$data['store']=$q->fetch();
        if (!$data['store']) throw new DomainException('Cửa hàng không tồn tại.');
        $count=0;
        foreach(sales_backup_store_tables() as $table=>$key) {
            $q=$pdo->prepare('SELECT * FROM `'.$table.'` WHERE store_id=?');$q->execute([$storeId]);
            $records=[];
            while ($row=$q->fetch(PDO::FETCH_ASSOC)) {
                $records[]=$row;
                if (++$count>$rowLimit) throw new RuntimeException('Bản sao quá lớn cho cấu hình hiện tại.');
            }
            $data['rows'][$table]=$records;
        }
        $payload=json_encode($data,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);
        if (strlen($payload)>$maxBytes) throw new RuntimeException('Bản sao quá lớn (trên 100 MB).');
        $pdo->commit();
    } catch(Throwable $e) { if($pdo->inTransaction())$pdo->rollBack();throw $e; }
    $encrypted=sales_backup_encrypt($payload,$folder);
    $filename='sales_ai_store_'.$storeId.'_'.gmdate('Ymd_His').'_'.bin2hex(random_bytes(8)).'.sab';
    $path=$folder.DIRECTORY_SEPARATOR.$filename;
    $tmp=tempnam($folder,'.sales_tmp_');
    if ($tmp===false) throw new RuntimeException('Không thể tạo tệp sao lưu tạm.');
    try {
        @chmod($tmp,0600);
        if (file_put_contents($tmp,$encrypted,LOCK_EX)!==strlen($encrypted) || !rename($tmp,$path)) throw new RuntimeException('Ghi bản sao lưu không thành công.');
        $sha=hash_file('sha256',$path);
        if ($sha===false) throw new RuntimeException('Không tính được checksum.');
        $pdo->beginTransaction();
        $q=$pdo->prepare("INSERT INTO backup_jobs(store_id,requested_by,scope_name,status,artifact_path,sha256) VALUES(?,?,?,'completed',?,?)");
        $q->execute([$storeId,$actorId,$scope,$filename,$sha]);
        $id=(int)$pdo->lastInsertId();
        sales_audit('backup.create',$storeId,'backup_jobs',$id,['sha256'=>$sha,'tables'=>count($data['rows']),'records'=>$count],true);
        $pdo->commit();
        return $id;
    } catch(Throwable $e) { if($pdo->inTransaction())$pdo->rollBack();@unlink($tmp);@unlink($path);throw $e; }
}

function sales_backup_read(PDO $pdo,int $backupId): array {
    $q=$pdo->prepare("SELECT b.*,s.store_name FROM backup_jobs b JOIN stores s ON s.store_id=b.store_id WHERE b.backup_id=? AND b.status='completed' LIMIT 1");
    $q->execute([$backupId]);$job=$q->fetch(PDO::FETCH_ASSOC);
    if (!$job) throw new DomainException('Không tìm thấy bản sao lưu hoàn thành.');
    $folder=sales_backup_folder();$file=(string)($job['artifact_path']??'');
    if (!preg_match('/^sales_ai_store_[0-9]+_[0-9]{8}_[0-9]{6}_[a-f0-9]{16}\.sab$/D',$file)) throw new RuntimeException('Đường dẫn bản sao lưu không an toàn.');
    $path=$folder.DIRECTORY_SEPARATOR.$file;
    if (!is_file($path) || is_link($path)) throw new RuntimeException('Không tìm thấy tệp sao lưu.');
    $check=hash_file('sha256',$path);
    if (!is_string($check)||!hash_equals((string)$job['sha256'],$check)) throw new RuntimeException('Checksum SHA-256 không khớp. Không thể khôi phục.');
    $contents=file_get_contents($path);
    if ($contents===false) throw new RuntimeException('Không thể đọc bản sao lưu.');
    // Recheck the exact bytes used for decryption; protects against file replacement between I/O calls.
    if (!hash_equals((string)$job['sha256'],hash('sha256',$contents))) throw new RuntimeException('Bản sao đã thay đổi trong lúc đọc.');
    $payload=sales_backup_decrypt($contents,$folder);
    if ((int)($payload['store_id']??0)!==(int)$job['store_id'] || ($payload['scope']??'')!==(string)$job['scope_name'])throw new RuntimeException('Bản sao lưu không thuộc cửa hàng đã chọn.');
    foreach($payload['rows'] as $name=>$records) {
        if (!array_key_exists($name,sales_backup_store_tables()) || !is_array($records)) throw new RuntimeException('Bảng lạ trong bản sao lưu.');
        foreach($records as $row) {
            if (!is_array($row)|| (int)($row['store_id']??0)!==(int)$job['store_id'])throw new RuntimeException('Sao lưu chứa dữ liệu sai cửa hàng.');
        }
    }
    return [$job,$payload,$path];
}

function sales_restore_scope_rows(array $payload,string $scope,int $recordId=0): array {
    $raw=$payload['rows'];
    $tables=match($scope) {
        'catalog'=>['categories','suppliers','products'],
        'customers'=>['customers'],
        'catalog_customers'=>['categories','suppliers','products','customers'],
        'category'=>['categories'], 'supplier'=>['suppliers'], 'customer'=>['customers'],
        'product'=>['categories','suppliers','products'],
        default=>throw new DomainException('Phạm vi khôi phục không hỗ trợ.'),
    };
    $result=[];
    $primary=sales_backup_store_tables();
    if (in_array($scope,['category','supplier','customer','product'],true) && $recordId<1) throw new DomainException('Cần nhập mã bản ghi cần khôi phục.');
    $single=['category'=>'categories','supplier'=>'suppliers','customer'=>'customers','product'=>'products'];
    $selected=[];
    if(isset($single[$scope])) {
        $main=$single[$scope];$pk=$primary[$main];
        foreach(($raw[$main]??[]) as $row)if((int)$row[$pk]===$recordId)$selected[]=$row;
        if (!$selected) throw new DomainException('Mã bản ghi không có trong bản sao lưu.');
    }
    foreach($tables as $table) {
        if (!isset($raw[$table])||!is_array($raw[$table])) throw new RuntimeException('Bản sao lưu thiếu bảng '.$table);
        $rows=$raw[$table];
        if(isset($single[$scope])) {
            if ($scope==='product') {
                if ($table==='products')$rows=$selected;
                elseif($table==='categories')$rows=array_values(array_filter($rows,static fn($r)=>(int)$r['category_id']===(int)$selected[0]['category_id']));
                elseif($table==='suppliers')$rows=array_values(array_filter($rows,static fn($r)=>$selected[0]['supplier_id']!==null&&(int)$r['supplier_id']===(int)$selected[0]['supplier_id']));
            } else $rows=$table===$single[$scope]?$selected:[];
        }
        $result[$table]=$rows;
    }
    return $result;
}

/** Preview counts existing rows versus missing rows, without touching historical data. */
function sales_restore_plan(PDO $pdo,int $storeId,array $selected): array {
    $pkMap=sales_backup_store_tables();
    $plan=['missing'=>0,'existing'=>0,'foreign_conflicts'=>0,'by_table'=>[],'missing_keys'=>[],'sample'=>[]];
    foreach($selected as $table=>$rows) {
        $pk=$pkMap[$table]??null;
        if (!$pk) throw new LogicException('Invalid restore table.');
        $byId=[];
        foreach($rows as $r) {
            if ((int)($r['store_id']??0)!==$storeId)throw new RuntimeException('Phát hiện bản ghi khác cửa hàng.');
            $id=(int)($r[$pk]??0);if($id<=0)throw new RuntimeException('Thiếu khóa chính trong bản sao lưu.');
            $byId[$id]=$r;
        }
        $existing=[];
        foreach(array_chunk(array_keys($byId),300) as $chunk) {
            $q=$pdo->prepare('SELECT `'.$pk.'`,store_id FROM `'.$table.'` WHERE `'.$pk.'` IN ('.implode(',',array_fill(0,count($chunk),'?')).')');
            $q->execute($chunk);
            foreach($q->fetchAll() as $found)$existing[(int)$found[$pk]]=(int)$found['store_id'];
        }
        $stats=['snapshot'=>count($byId),'missing'=>0,'existing'=>0,'foreign_conflicts'=>0];
        // A product barcode is globally unique in the original schema; detect collisions before writing.
        $barcodeOwners=[];
        if ($table==='products') {
            $barcodes=[];
            foreach($byId as $id=>$row)if(!isset($existing[$id]) && !empty($row['barcode']))$barcodes[]=(string)$row['barcode'];
            foreach(array_chunk(array_unique($barcodes),200) as $chunk) {
                $q=$pdo->prepare('SELECT barcode,product_id FROM products WHERE barcode IN ('.implode(',',array_fill(0,count($chunk),'?')).')');
                $q->execute($chunk);
                foreach($q->fetchAll() as $record)$barcodeOwners[(string)$record['barcode']]=(int)$record['product_id'];
            }
        }
        foreach($byId as $id=>$row) {
            if(!isset($existing[$id])) {
                if($table==='products' && !empty($row['barcode']) && isset($barcodeOwners[(string)$row['barcode']]) && $barcodeOwners[(string)$row['barcode']]!==$id) {
                    $stats['foreign_conflicts']++;continue;
                }
                $stats['missing']++;$plan['missing_keys'][$table][]=$id;if(count($plan['sample'])<20)$plan['sample'][]=$table.' #'.$id;
            }
            elseif($existing[$id]!==$storeId)$stats['foreign_conflicts']++;
            else $stats['existing']++;
        }
        foreach(['missing','existing','foreign_conflicts'] as $key)$plan[$key]+=$stats[$key];
        $plan['by_table'][$table]=$stats;
    }
    $plan['fingerprint']=hash('sha256',json_encode([$storeId,$plan['missing_keys'],$plan['by_table']],JSON_THROW_ON_ERROR));
    return $plan;
}

function sales_restore_preview(PDO $pdo,int $backupId,int $actorId,string $scope,int $recordId): array {
    [$job,$payload]=sales_backup_read($pdo,$backupId);
    $storeId=(int)$job['store_id'];
    $selected=sales_restore_scope_rows($payload,$scope,$recordId);
    $plan=sales_restore_plan($pdo,$storeId,$selected);
    $preview=['scope'=>$scope,'record_id'=>$recordId,'fingerprint'=>$plan['fingerprint'],'created'=>time(), 'by_table'=>$plan['by_table']];
    $q=$pdo->prepare("INSERT INTO restore_jobs(store_id,backup_id,requested_by,scope_name,status,preview_json) VALUES(?,?,?,?,'previewed',?)");
    $q->execute([$storeId,$backupId,$actorId,$scope,json_encode($preview,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)]);
    $restoreId=(int)$pdo->lastInsertId();
    sales_audit('restore.preview',$storeId,'restore_jobs',$restoreId,['scope'=>$scope,'missing'=>$plan['missing'],'collisions'=>$plan['foreign_conflicts']]);
    return [$restoreId,$plan,$job];
}

function sales_restore_execute(PDO $pdo,int $restoreId,int $actorId,string $storeConfirmation): array {
    $q=$pdo->prepare("SELECT r.*,b.sha256,b.status AS backup_status,s.store_name FROM restore_jobs r JOIN backup_jobs b ON b.backup_id=r.backup_id AND b.store_id=r.store_id JOIN stores s ON s.store_id=r.store_id WHERE r.restore_id=? AND r.requested_by=? AND r.status='previewed' LIMIT 1");
    $q->execute([$restoreId,$actorId]);$restore=$q->fetch();
    if (!$restore) throw new DomainException('Phiên xem trước không hợp lệ hoặc đã được thực hiện.');
    if (!hash_equals((string)$restore['store_name'],trim($storeConfirmation))) throw new DomainException('Nhập chính xác tên cửa hàng để xác nhận khôi phục.');
    $preview=json_decode((string)$restore['preview_json'],true,512,JSON_THROW_ON_ERROR);
    if (time()-(int)($preview['created']??0)>900)throw new DomainException('Xem trước đã quá 15 phút, vui lòng tạo lại.');
    [$job,$payload]=sales_backup_read($pdo,(int)$restore['backup_id']);
    $storeId=(int)$restore['store_id'];
    $scope=(string)$preview['scope'];$recordId=(int)($preview['record_id']??0);
    $selected=sales_restore_scope_rows($payload,$scope,$recordId);
    $plan=sales_restore_plan($pdo,$storeId,$selected);
    if (!hash_equals((string)$preview['fingerprint'],$plan['fingerprint']))throw new DomainException('Dữ liệu đã thay đổi kể từ lúc xem trước. Hãy xem trước lại.');
    if ($plan['foreign_conflicts']>0) throw new DomainException('Xung đột khóa chính giữa các cửa hàng; từ chối khôi phục.');
    if ($plan['missing']===0)throw new DomainException('Không có bản ghi bị thiếu để khôi phục.');
    // An immutable safety snapshot precedes ANY database change.
    $safetyId=sales_backup_create($pdo,$storeId,$actorId);
    $added=0;$pdo->beginTransaction();
    try {
        $lock=$pdo->prepare('SELECT store_id FROM stores WHERE store_id=? FOR UPDATE');$lock->execute([$storeId]);
        if (!$lock->fetch())throw new DomainException('Cửa hàng không tồn tại.');
        // Each table's rows are only inserted when absent; existing data is NEVER overwritten or removed.
        $pkMap=sales_backup_store_tables();
        foreach($selected as $table=>$rows) {
            $pk=$pkMap[$table];
            foreach($rows as $record) {
                $id=(int)$record[$pk];
                $q=$pdo->prepare('SELECT store_id FROM `'.$table.'` WHERE `'.$pk.'`=? FOR UPDATE');$q->execute([$id]);$exists=$q->fetchColumn();
                if($exists!==false) {
                    if((int)$exists!==$storeId)throw new DomainException('Phát hiện khóa bản ghi thuộc cửa hàng khác.');
                    continue;
                }
                $cols=array_keys($record);
                foreach($cols as $col)if(!preg_match('/^[a-z_]+$/D',$col))throw new RuntimeException('Tên trường không hợp lệ.');
                $sql='INSERT INTO `'.$table.'` ('.implode(',',array_map(static fn($c)=>'`'.$c.'`',$cols)).') VALUES ('.implode(',',array_fill(0,count($cols),'?')).')';
                $pdo->prepare($sql)->execute(array_values($record));$added++;
            }
        }
        $q=$pdo->prepare("UPDATE restore_jobs SET status='completed',preview_json=? WHERE restore_id=? AND status='previewed'");
        $info=['scope'=>$scope,'restored'=>$added,'safety_backup_id'=>$safetyId,'original_backup_id'=>(int)$restore['backup_id'],'completed_at'=>gmdate('c')];
        $q->execute([json_encode($info,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),$restoreId]);
        if($q->rowCount()!==1)throw new DomainException('Yêu cầu khôi phục đã thay đổi.');
        sales_audit('restore.completed',$storeId,'restore_jobs',$restoreId,$info,true);
        $pdo->commit();
        return ['restored'=>$added,'safety_backup_id'=>$safetyId,'store_name'=>(string)$restore['store_name']];
    }catch(Throwable $e) {if($pdo->inTransaction())$pdo->rollBack();throw $e;}
}
