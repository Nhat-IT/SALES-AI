<?php
declare(strict_types=1);
/** CLI pure-function smoke checks; no database connection required. */
if(PHP_SAPI!=='cli'){http_response_code(403);exit;}
require_once dirname(__DIR__).'/includes/v61.php';
require_once dirname(__DIR__).'/includes/ai_forecast.php';
require_once dirname(__DIR__).'/includes/permissions.php';
$tests=0;
function check_v61(bool $pass,string $name): void {global $tests;$tests++;if(!$pass)throw new RuntimeException('FAIL: '.$name);echo 'PASS '.$name.PHP_EOL;}
function throws_v61(callable $f): bool {try{$f();return false;}catch(DomainException $e){return true;}}
check_v61(v61_amount('25000')===25000,'Money amount');
check_v61(v61_amount('25.000')===25000,'Vietnamese grouped money');
check_v61(v61_amount('0')===0,'Zero amount');
check_v61(throws_v61(fn()=>v61_amount('-1')),'Reject negative money');
check_v61(throws_v61(fn()=>v61_amount('12.5')),'Reject fractional VND');
check_v61(throws_v61(fn()=>v61_nonneg('-4')),'Reject negative inventory');
check_v61(v61_nonneg('200')===200,'Inventory integer');
check_v61(v61_status('0')===0 && v61_status('1')===1,'Valid status');
check_v61(throws_v61(fn()=>v61_status('2')),'Reject invalid status');
check_v61(v61_text('Sản phẩm',150,true)==='Sản phẩm','Vietnamese product name');
check_v61(throws_v61(fn()=>v61_text('',100,true)),'Require product name');
$now=time();$_SESSION=['user_id'=>12,'login_at'=>$now-20,'last_verified_activity'=>$now-20];
check_v61(!sales_auth_expired(),'Fresh login stays authenticated');
$_SESSION['last_verified_activity']=$now-370;$_SESSION['session_locked']=false;
check_v61(sales_session_locked()&&!sales_auth_expired(),'5-minute inactivity uses PIN, not logout');
$_SESSION['last_verified_activity']=$now-1201;
check_v61(sales_auth_expired(),'Long inactivity requires login');
$_SESSION['last_verified_activity']=$now-10;$_SESSION['login_at']=$now-43201;
check_v61(sales_auth_expired(),'12-hour absolute session expiry');
$best=ai_baseline_best(array_fill(0,180,3.0),7,'auto');
check_v61(count($best['daily'])===7 && abs(array_sum($best['daily'])-21)<0.01,'Baseline forecast for real series');
check_v61(in_array($best['model'],['MovingAverage7','WeeklySeasonal7'],true),'Model selection');
echo 'PASSED '.$tests.' pure-function checks'.PHP_EOL;
