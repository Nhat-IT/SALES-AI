<?php
declare(strict_types=1);
/** SALES AI V6.1 – common tenant-scoped form and presentation utilities. */
require_once __DIR__.'/permissions.php';
require_once __DIR__.'/product_images.php';
function v61_h(mixed $v): string { return sales_escape((string)($v??'')); }
function v61_money(mixed $v): string { return sales_format_money($v, true); }
function v61_store(): int { $id=sales_store_id(); if(!$id) {http_response_code(403);exit('Không có cửa hàng hợp lệ.');}return $id; }
function v61_query(PDO $pdo,string $sql,array $args=[]): array { $s=$pdo->prepare($sql);$s->execute($args);return $s->fetchAll(); }
function v61_one(PDO $pdo,string $sql,array $args=[]): ?array { $s=$pdo->prepare($sql);$s->execute($args);$r=$s->fetch();return $r?:null; }
function v61_id(mixed $v): int { $id=filter_var($v,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);if(!$id)throw new DomainException('Mã bản ghi không hợp lệ.');return (int)$id; }
function v61_text(mixed $v,int $max=150,bool $required=false): string {if(!is_string($v))throw new DomainException('Thông tin không hợp lệ.');$s=trim($v);if(($required&&$s==='')||(function_exists('mb_strlen')?mb_strlen($s,'UTF-8'):strlen($s))>$max)throw new DomainException('Vui lòng nhập nội dung hợp lệ (tối đa '.$max.' ký tự).');return $s;}
function v61_amount(mixed $v,int $max=1000000000000): int {
 $n=sales_parse_money($v,(float)$max);
 if($n===null)throw new DomainException('Số tiền phải là số nguyên không âm.');
 if(abs($n-round($n))>0.0000001)throw new DomainException('Số tiền phải là số nguyên không âm.');
 return (int)round($n);
}
function v61_nonneg(mixed $v,int $max=100000000): int {if(!is_scalar($v)||!preg_match('/^\d{1,9}$/D',(string)$v))throw new DomainException('Số lượng không hợp lệ.');$n=(int)$v;if($n>$max)throw new DomainException('Số lượng vượt giới hạn.');return $n;}
function v61_status(mixed $v): int {if(!in_array((string)$v,['0','1'],true))throw new DomainException('Trạng thái không hợp lệ.');return (int)$v;}
function v61_post_guard(array $roles=['store_admin','manager']): void {
 if(($_SERVER['REQUEST_METHOD']??'')!=='POST')throw new DomainException('Phương thức không hợp lệ.');
 if(!in_array(sales_role(),$roles,true))throw new DomainException('Bạn không có quyền thay đổi dữ liệu.');
 if(($_SESSION['store_status']??'')!=='active')throw new DomainException('Cửa hàng đang tạm khóa. Không thể thay đổi dữ liệu.');
 if(!sales_check_csrf((string)($_POST['csrf']??'')))throw new DomainException('Phiên biểu mẫu đã hết hạn. Vui lòng tải lại trang.');
}
function v61_redirect(string $page,string $message): never { $_SESSION['v61_flash']=$message;header('Location: '.$page,true,303);exit; }
function v61_flash(): void { if(!empty($_SESSION['v61_flash'])) {echo '<div class="v61-flash" role="status">'.v61_h($_SESSION['v61_flash']).'</div>';unset($_SESSION['v61_flash']);} }
function v61_fail(Throwable $e): string {if($e instanceof DomainException)return $e->getMessage();error_log('SALES AI V6.1 mutation: '.$e->getMessage());return 'Không thể lưu dữ liệu. Vui lòng kiểm tra ràng buộc liên kết hoặc kết nối MySQL.';}
function v61_audit(string $action,int $store,string $type,int $id,array $details=[]): void {sales_audit($action,$store,$type,$id,$details,true);}
function v61_page_start(string $title,string $description): void { ?>
<!doctype html><html lang="<?=sales_locale()?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?=v61_h($title)?> | SALES AI</title><link rel="stylesheet" href="assets/css/style.css"><link rel="stylesheet" href="assets/css/session_extras.css?v=v61"><link rel="stylesheet" href="assets/css/v61.css?v=611"></head><body><div class="app-container"><?php include __DIR__.'/sidebar.php';?><main class="main-content"><?php include __DIR__.'/header.php';?><div class="page-content"><div class="content-heading"><div><h2><?=v61_h($title)?></h2><p><?=v61_h($description)?></p></div></div><?php v61_flash(); }
function v61_page_end(): void { ?></div><?php include __DIR__.'/footer.php';?></main></div><script src="assets/js/main.js"></script><script src="assets/js/v61.js?v=611"></script></body></html><?php }
function v61_form_start(string $action='save'): void { ?><input type="hidden" name="csrf" value="<?=v61_h(sales_csrf_token())?>"><input type="hidden" name="action" value="<?=v61_h($action)?>"><?php }
function v61_error(string $error): void {if($error!=='')echo '<div class="v61-error" role="alert">'.v61_h($error).'</div>';}
function v61_query_input(): string {$value=trim((string)($_GET['q']??''));return function_exists('mb_substr')?mb_substr($value,0,100,'UTF-8'):substr($value,0,100);}
function v61_status_filter(): string {return in_array((string)($_GET['status']??''),['0','1'],true)?(string)$_GET['status']:'';}
function v61_search_form(string $q,string $status='',bool $hasStatus=true): void { ?><form class="v61-search" method="get"><label class="v61-sr" for="v61q">Tìm kiếm</label><input id="v61q" name="q" value="<?=v61_h($q)?>" placeholder="Tìm theo mã, tên hoặc thông tin liên hệ..."><?php if($hasStatus):?><select name="status" aria-label="Trạng thái"><option value="">Tất cả trạng thái</option><option value="1" <?=$status==='1'?'selected':''?>>Đang hoạt động</option><option value="0" <?=$status==='0'?'selected':''?>>Ngừng hoạt động</option></select><?php endif;?><button class="primary-button">Tìm kiếm</button><a class="secondary-button" href="<?=v61_h(basename($_SERVER['SCRIPT_NAME']??''))?>">Xóa lọc</a></form><?php }

/** Excel-compatible UTF-8 CSV; escape spreadsheet formulas from untrusted text. */
function v61_csv(string $filename,array $columns,iterable $rows): never {
 header('Content-Type: text/csv; charset=UTF-8');
 header('Content-Disposition: attachment; filename="'.$filename.'"');
 header('Cache-Control: no-store');header('X-Content-Type-Options: nosniff');
 $out=fopen('php://output','wb');fwrite($out,"\xEF\xBB\xBF");fputcsv($out,$columns);
 foreach($rows as $row){$clean=[];foreach($row as $value){$v=(string)($value??'');if(preg_match('/^[=+@\-\t\r]/u',$v))$v="'".$v;$clean[]=$v;}fputcsv($out,$clean);}
 fclose($out);exit;
}
