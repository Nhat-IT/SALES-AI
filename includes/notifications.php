<?php
declare(strict_types=1);
/** Notification text must never contain a PIN, password, or secret. */
function sales_notify(PDO $pdo,int $recipient,?int $store,string $event,string $vi,string $en=''): void {
 $q=$pdo->prepare('INSERT INTO user_notifications(recipient_user_id,store_id,event_key,message_vi,message_en) VALUES(?,?,?,?,?)');
 $q->execute([$recipient,$store,substr($event,0,80),mb_substr($vi,0,500),mb_substr($en,0,500)]);
}
function sales_notify_owners(PDO $pdo,int $store,string $event,string $vi,string $en='',?int $except=null): void {
 $q=$pdo->prepare("SELECT user_id FROM users WHERE store_id=? AND role='store_admin' AND status=1");$q->execute([$store]);
 foreach($q->fetchAll(PDO::FETCH_COLUMN) as $user){if((int)$user!==$except)sales_notify($pdo,(int)$user,$store,$event,$vi,$en);}
}
function sales_notify_roots(PDO $pdo,?int $store,string $event,string $vi,string $en=''): void {
 foreach($pdo->query("SELECT user_id FROM users WHERE role='super_admin' AND status=1")->fetchAll(PDO::FETCH_COLUMN) as $id) sales_notify($pdo,(int)$id,$store,$event,$vi,$en);
}
