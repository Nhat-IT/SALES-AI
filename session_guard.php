<?php
declare(strict_types=1);
require_once __DIR__.'/includes/permissions.php';
header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store');
function guard_reply(int $code,array $data): never {http_response_code($code);echo json_encode($data,JSON_UNESCAPED_UNICODE);exit;}
if(($_SERVER['REQUEST_METHOD']??'')!=='POST')guard_reply(405,['ok'=>false]);
if(!sales_authorized())guard_reply(401,['ok'=>false]);
if(!sales_check_csrf((string)($_POST['csrf']??'')))guard_reply(419,['ok'=>false]);
$action=(string)($_POST['action']??'');
if($action==='lock') {
 $route=(string)($_POST['return_to']??'');
 if(in_array($route,['dashboard.php','products.php','categories.php','customers.php','suppliers.php','sales.php','purchases.php','inventory.php','forecasts.php','reports.php','users.php','profile.php','settings.php','store_settings.php','super_admin.php','root_stores.php','root_activity.php','root_backups.php','root_preview.php','profile_review.php','admin.php'],true))$_SESSION['locked_return_to']=$route;
 $_SESSION['session_locked']=true;guard_reply(200,['ok'=>true,'locked'=>true]);
}
if($action==='heartbeat'){
 if(sales_session_locked())guard_reply(423,['ok'=>false,'locked'=>true]);
 if(empty($_SESSION['pin_is_set'])||!empty($_SESSION['must_change_password']))guard_reply(403,['ok'=>false]);
 // Heartbeats are sent ONLY after foreground user actions, never on page load / idle timers.
 $_SESSION['last_verified_activity']=time();guard_reply(200,['ok'=>true]);
}
guard_reply(400,['ok'=>false]);
