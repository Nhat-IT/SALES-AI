<?php
/** Kiem tra chi doc CSDL truoc/sau migration, CLI only. */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
require_once dirname(__DIR__).'/includes/database.php';
try {
    $db=sales_db();
    $schema=(string)$db->query('SELECT DATABASE()')->fetchColumn();
    $stmt=$db->prepare("SELECT table_name FROM information_schema.tables WHERE table_schema=? AND table_type='BASE TABLE'");
    $stmt->execute([$schema]);$tables=$stmt->fetchAll(PDO::FETCH_COLUMN);
    $need=['audit_events','backup_jobs','categories','customers','forecasts','inventory_transactions','login_events','products','profile_requests','purchase_orders','purchase_order_details','restore_jobs','sales_orders','sales_order_details','sales_receipt_meta','stores','store_closure_accounts','store_name_requests','store_payment_settings','suppliers','users','user_notifications'];
    $missing=array_values(array_diff($need,$tables));
    echo "Database: ".$schema."\n"."So bang: ".count($tables)."\n";
    if ($missing) echo 'Thieu bang: '.implode(', ',$missing)."\n";
    foreach([['sales_orders','checkout_token'],['sales_order_details','product_name_snapshot']] as [$table,$column]) {
      $q=$db->prepare('SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=? AND table_name=? AND column_name=?');$q->execute([$schema,$table,$column]);
      if(!(int)$q->fetchColumn()){$missing[]=$table.'.'.$column;echo "Thieu cot: $table.$column\n";}
    }
    if(!$missing){echo "DAT: 22 bang va hai cot hoa don; PDO hoat dong.\n";exit(0);}
    echo "CHUA DAT: Hay kiem tra file migration 01_BO_SUNG_HOA_DON_V6.sql.\n";exit(2);
}catch(Throwable $e){fwrite(STDERR,"Khong ket noi duoc MySQL (kiem tra XAMPP va bien moi truong SALES_DB_*).\n");error_log('Schema check: '.$e->getMessage());exit(1);}
