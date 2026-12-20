<?php
declare(strict_types=1);
/** Soft-delete is reversible and preserves references, invoices, login and audit history. */
function sales_delete_locked_account(PDO $pdo,int $store,int $user,array $target): void {
 if((int)$target['status']!==0)throw new DomainException('Phải khóa tài khoản trước khi chuyển vào lưu trữ.');
 $q=$pdo->prepare('UPDATE users SET status=2 WHERE store_id=? AND user_id=? AND status=0');$q->execute([$store,$user]);
 if($q->rowCount()!==1)throw new DomainException('Tài khoản không tồn tại hoặc trạng thái đã thay đổi.');
 sales_audit('user.archive',$store,'users',$user,['target_username'=>$target['username']],true);
}
function sales_restore_archived_account(PDO $pdo,int $store,int $user,array $target): void {
 if((int)$target['status']!==2)throw new DomainException('Tài khoản chưa ở trạng thái đã xóa.');
 $q=$pdo->prepare('UPDATE users SET status=0 WHERE store_id=? AND user_id=? AND status=2');$q->execute([$store,$user]);
 if($q->rowCount()!==1)throw new DomainException('Tài khoản không thể khôi phục.');
 sales_audit('user.restore',$store,'users',$user,['target_username'=>$target['username']],true);
}
