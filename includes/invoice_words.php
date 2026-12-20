<?php
declare(strict_types=1);
/** Chuyển số nguyên VND không âm thành tiếng Việt; hỗ trợ tới hàng nghìn tỷ. */
function sales_vnd_words(int $amount): string {
 if ($amount<0) return 'Không hợp lệ';
 if ($amount===0) return 'Không đồng';
 $digits=['không','một','hai','ba','bốn','năm','sáu','bảy','tám','chín'];
 $triplet=static function(int $n,bool $full=false) use($digits): string {
  if($n===0)return '';
  $h=intdiv($n,100);$t=intdiv($n%100,10);$u=$n%10;$parts=[];
  if($h>0||$full){$parts[]=$digits[$h].' trăm';}
  if($t>=2){$parts[]=$digits[$t].' mươi';if($u===1)$parts[]='mốt';elseif($u===5)$parts[]='lăm';elseif($u>0)$parts[]=$digits[$u];}
  elseif($t===1){$parts[]='mười';if($u===5)$parts[]='lăm';elseif($u>0)$parts[]=$digits[$u];}
  elseif($u>0){if($h>0||$full)$parts[]='lẻ';$parts[]=$digits[$u];}
  return implode(' ',$parts);
 };
 $units=['','nghìn','triệu','tỷ','nghìn tỷ'];$groups=[];$n=$amount;
 while($n>0){$groups[]=$n%1000;$n=intdiv($n,1000);}
 $parts=[];$higher=false;
 for($i=count($groups)-1;$i>=0;$i--){if($groups[$i]===0)continue;$read=$triplet($groups[$i],$higher && $groups[$i]<100);$parts[]=$read.($units[$i]!==''?' '.$units[$i]:'');$higher=true;}
 $result=trim(implode(' ',$parts)).' đồng';
 return ucfirst($result);
}
