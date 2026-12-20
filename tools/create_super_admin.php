<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(403);exit('CLI only');}
require dirname(__DIR__).'/includes/database.php';
if($argc!==3){fwrite(STDERR,"Usage: php tools/create_super_admin.php USERNAME FULL_NAME\nPassword is entered privately via stdin.\n");exit(2);}
$username=$argv[1];$name=$argv[2];
if(!preg_match('/^[A-Za-z0-9_.-]{3,40}$/D',$username)||mb_strlen($name)<2||mb_strlen($name)>100){fwrite(STDERR,"Invalid username or name.\n");exit(2);}
if(function_exists('shell_exec') && DIRECTORY_SEPARATOR==='/') @shell_exec('stty -echo');
fwrite(STDOUT,"Password (12+ chars, upper/lower/digit): ");$pass=rtrim((string)fgets(STDIN),"\r\n");
if(function_exists('shell_exec') && DIRECTORY_SEPARATOR==='/') @shell_exec('stty echo');fwrite(STDOUT,"\n");
if(strlen($pass)<12||strlen($pass)>128||!preg_match('/[A-Z]/',$pass)||!preg_match('/[a-z]/',$pass)||!preg_match('/[0-9]/',$pass)){fwrite(STDERR,"Weak password.\n");exit(2);}
$pdo=sales_db();$lock=(int)$pdo->query("SELECT GET_LOCK('sales_ai_super_bootstrap',10)")->fetchColumn();if($lock!==1)exit(3);
try {
 $pdo->beginTransaction();
 $count=(int)$pdo->query("SELECT COUNT(*) FROM users WHERE role='super_admin'")->fetchColumn();
 if($count!==0)throw new RuntimeException('Super Admin already exists.');
 $q=$pdo->prepare("INSERT INTO users(store_id,full_name,username,password,role,status) VALUES(NULL,?,?,?,'super_admin',1)");
 $q->execute([$name,$username,password_hash($pass,PASSWORD_DEFAULT)]);$pdo->commit();fwrite(STDOUT,"Super Admin created.\n");
} catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();fwrite(STDERR,"Setup failed: ".$e->getMessage()."\n");exit(1);}finally{$pdo->query("SELECT RELEASE_LOCK('sales_ai_super_bootstrap')");}
