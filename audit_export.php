<?php
declare(strict_types=1);
require_once __DIR__.'/includes/permissions.php';require_super_admin();
if (($_SERVER['REQUEST_METHOD']??'GET')!=='POST') {header('Allow: POST');http_response_code(405);exit;}
if(!sales_check_csrf((string)($_POST['csrf_token']??''))){http_response_code(419);exit('CSRF không hợp lệ.');}
require_once __DIR__.'/includes/activity.php';
try {[$filters,$q]=activity_query(sales_db(),$_POST,10000);} catch(InvalidArgumentException $e){http_response_code(422);exit($e->getMessage());}
sales_audit('audit.export',(int)$filters['store_id'] ?: null,'activity',null);
header('Content-Type: text/csv; charset=utf-8');header('Content-Disposition: attachment; filename="sales_ai_audit_'.date('Ymd_His').'.csv"');header('Cache-Control: no-store');
$out=fopen('php://output','w');fwrite($out,"\xEF\xBB\xBF");fputcsv($out,['Thời gian','ID cửa hàng','Cửa hàng','Loại','Tài khoản','Hành động','Đối tượng'],',','"','');
while($row=$q->fetch(PDO::FETCH_NUM)){$outRow=array_slice($row,0,7);foreach($outRow as &$v){$v=(string)($v??'');if(preg_match('/^[=+@\-\t\r]/u',$v))$v="'".$v;}unset($v);fputcsv($out,$outRow,',','"','');}fclose($out);
