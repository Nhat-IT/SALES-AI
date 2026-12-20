<?php
declare(strict_types=1);
/** Format notifications for display without rewriting or fabricating stored historical records. */
function sales_notification_status_label(string $status,string $lang='vi'): string {
 $map=['active'=>['Đang hoạt động','Active'],'suspended'=>['Tạm khóa','Suspended'],'closed'=>['Đã đóng cửa','Closed'],
  '0'=>['Đã khóa','Locked'],'1'=>['Đang hoạt động','Active'],'2'=>['Đã lưu trữ','Archived']];
 return ($map[$status]??[$status,$status])[$lang==='en'?1:0];
}
function sales_notification_format(array $n,?array $auditDetails=null): array {
 $vi=(string)($n['message_vi']??'');$en=(string)($n['message_en']??'');
 $storeName=trim((string)($n['store_name']??''));$username=trim((string)($n['recipient_username']??''));
 $stamp=(string)($n['created_at']??'');
 $n['change_subject']='';$n['change_before']='';$n['change_after']='';$n['change_before_en']='';$n['change_after_en']='';
 $n['legacy_incomplete']=false;
 // New-style detailed messages: extract only text explicitly present; never infer values from current status.
 if(preg_match('/đổi trạng thái từ\s*"([^"]+)"\s*sang\s*"([^"]+)"/u',$vi,$m)){
  $n['change_subject']=$storeName!==''?$storeName:'Cửa hàng';$n['change_before']=$m[1];$n['change_after']=$m[2];
 }elseif(preg_match('/(?:thay đổi từ|thay đổi:|từ trạng thái|thay đổi trạng thái từ)\s*["“]?([^"”→]+?)["”]?\s*(?:→|sang)\s*["“]?([^"”.]+?)["”]?\s*(?:lúc|vào|ngày|\.|$)/u',$vi,$m)){
  $n['change_subject']=preg_match('/(?:Trạng thái tài khoản|Tài khoản)\s+"([^"]+)"/u',$vi,$account)?$account[1]:($username!==''?$username:($storeName!==''?$storeName:'Tài khoản'));
  $n['change_before']=trim($m[1],' "“”');$n['change_after']=trim($m[2],' "“”');
 }
 // Legacy rows were inserted without before/after. Use an unambiguous audit snapshot if one exists.
 $legacyStore=(bool)preg_match('/(?:Trạng thái cửa hàng\s*#\d+\s*đã thay đổi|Store\s*#\d+\s*status\s*changed)/ui',$vi.' '.$en);
 $legacyAccount=(bool)preg_match('/Trạng thái tài khoản chủ cửa hàng của bạn đã thay đổi/u',$vi);
 if($legacyStore||$legacyAccount){
  $subject=$legacyStore?('Cửa hàng '.($storeName!==''?'"'.$storeName.'"':'(không còn tên cửa hàng)')):('Tài khoản '.($username!==''?'"'.$username.'"':'chủ cửa hàng'));
  $subjectEn=$legacyStore?('Store '.($storeName!==''?'"'.$storeName.'"':'(name unavailable)')):('Owner account '.($username!==''?'"'.$username.'"':''));
  $before=is_array($auditDetails)?(string)($auditDetails['before']??''):'';
  $after=is_array($auditDetails)?(string)($auditDetails['after']??''):'';
  if($before!==''&&$after!==''&&$before!==$after){
   $n['change_subject']=$legacyStore?($storeName?:'Cửa hàng'):($username?:'Tài khoản');
   $n['change_before']=sales_notification_status_label($before);
   $n['change_after']=sales_notification_status_label($after);
   $vi=$subject.' thay đổi từ "'.$n['change_before'].'" sang "'.$n['change_after'].'". Thời gian ghi nhận: '.$stamp.'.';
   $en=$subjectEn.' changed from "'.sales_notification_status_label($before,'en').'" to "'.sales_notification_status_label($after,'en').'". Recorded at '.$stamp.'.';
  } else {
   $n['legacy_incomplete']=true;
   $vi=$subject.' có thay đổi trạng thái được ghi nhận lúc '.$stamp.'. Thông báo cũ không lưu trạng thái trước/sau; hãy đối chiếu Lịch sử hoạt động.';
   $en=$subjectEn.' had a status change recorded at '.$stamp.'. This older notice did not retain the previous/new status; check Activity history.';
  }
 }
 $labelsEn=['Đang hoạt động'=>'Active','Đang mở'=>'Open','Tạm khóa'=>'Suspended','Đã khóa'=>'Locked','Đã đóng'=>'Closed','Đã đóng cửa'=>'Closed','Đã lưu trữ'=>'Archived','Hoạt động'=>'Active','Đã xóa'=>'Archived'];
 $n['change_before_en']=$labelsEn[$n['change_before']]??$n['change_before'];
 $n['change_after_en']=$labelsEn[$n['change_after']]??$n['change_after'];
 // Older notices may mention a numeric store ID. Never render that ID in user-facing notifications.
 $safeStoreVi=$storeName!==''?('Cửa hàng "'.$storeName.'"'):'Cửa hàng (không còn tên trong hệ thống)';
 $safeStoreEn=$storeName!==''?('Store "'.$storeName.'"'):'Store (name unavailable)';
 $vi=preg_replace('/Cửa hàng\s*#\s*\d+/iu',$safeStoreVi,$vi);
 $en=preg_replace('/Store\s*#\s*\d+/iu',$safeStoreEn,$en);
 $n['display_vi']=$vi;$n['display_en']=$en!==''?$en:$vi;
 return $n;
}
