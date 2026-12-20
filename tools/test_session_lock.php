<?php
declare(strict_types=1);
require_once __DIR__.'/../includes/permissions.php';

function check_lock(bool $expected, string $case): void {
    if (sales_session_locked() !== $expected) {
        fwrite(STDERR, "FAIL: $case\n");
        exit(1);
    }
}

$_SESSION = [];
check_lock(false, 'anonymous session');
$_SESSION = ['user_id'=>1, 'last_verified_activity'=>time()];
check_lock(false, 'recent activity');
$_SESSION = ['user_id'=>1, 'last_verified_activity'=>time()-300];
check_lock(true, 'idle timeout');
if (empty($_SESSION['session_locked'])) {
    fwrite(STDERR, "FAIL: timeout must persist the lock\n");
    exit(1);
}
$_SESSION['last_verified_activity'] = time();
check_lock(true, 'explicit lock persists despite recent activity');
$_SESSION = ['user_id'=>1, 'login_at'=>time()-301];
check_lock(true, 'login time fallback');
$_SESSION = [];
$now=time();
$_SESSION=['user_id'=>1,'login_at'=>$now-20,'last_verified_activity'=>$now-20];
if(sales_auth_expired()){fwrite(STDERR,"FAIL: fresh login expired\n");exit(1);}
$_SESSION['last_verified_activity']=$now-370;$_SESSION['session_locked']=false;
if(!(sales_session_locked()&&!sales_auth_expired())){fwrite(STDERR,"FAIL: 5-minute idle should PIN-lock\n");exit(1);}
$_SESSION['last_verified_activity']=$now-1201;
if(!sales_auth_expired()){fwrite(STDERR,"FAIL: 20-minute idle should expire\n");exit(1);}
$_SESSION['last_verified_activity']=$now-10;$_SESSION['login_at']=$now-43201;
if(!sales_auth_expired()){fwrite(STDERR,"FAIL: 12-hour session should expire\n");exit(1);}
$_SESSION = [];
echo "Session lock checks passed\n";
