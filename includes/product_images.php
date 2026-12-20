<?php
declare(strict_types=1);
/** Images are public product illustrations, never executable uploads. */
function v611_product_placeholder(): string {
 return 'assets/img/product-placeholder.svg';
}
function v611_product_image_url(mixed $value,int $storeId): string {
 $path=(string)($value??'');
 return preg_match('~^uploads/products/'.preg_quote((string)$storeId,'~').'/[a-f0-9]{32}\.(?:jpg|png|webp)$~D',$path)?$path:'';
}
function v611_product_image_file(mixed $value,int $storeId): string {
 $path=v611_product_image_url($value,$storeId);
 if($path==='')return '';
 return is_file(dirname(__DIR__).'/'.$path)?$path:'';
}
function v611_product_image_src(mixed $value,int $storeId): string {
 $path=v611_product_image_file($value,$storeId);
 if($path==='')return v611_product_placeholder();
 $mtime=@filemtime(dirname(__DIR__).'/'.$path);
 return $path.'?v='.($mtime?:'0');
}
function v611_product_image_html(mixed $value,int $storeId,string $class='v611-product-thumb',string $alt=''): string {
 $src=v611_product_image_src($value,$storeId);
 $esc=htmlspecialchars($src,ENT_QUOTES,'UTF-8');
 $altEsc=htmlspecialchars($alt,ENT_QUOTES,'UTF-8');
 $classEsc=htmlspecialchars($class,ENT_QUOTES,'UTF-8');
 $ph=htmlspecialchars(v611_product_placeholder(),ENT_QUOTES,'UTF-8');
 return '<img class="'.$classEsc.'" src="'.$esc.'" alt="'.$altEsc.'" width="46" height="46" loading="lazy" onerror="this.onerror=null;this.src=\''.$ph.'\'">';
}
function v611_save_product_image(?array $file,int $storeId): ?string {
 if($file===null||($file['error']??UPLOAD_ERR_NO_FILE)===UPLOAD_ERR_NO_FILE)return null;
 if(!isset($file['error'])||is_array($file['error'])||(int)$file['error']!==UPLOAD_ERR_OK)throw new DomainException('Không thể tải ảnh lên. Kiểm tra giới hạn dung lượng của PHP.');
 $size=(int)($file['size']??0);$tmp=(string)($file['tmp_name']??'');
 if($size<1||$size>5*1024*1024||!is_uploaded_file($tmp))throw new DomainException('Ảnh phải có dung lượng từ 1 byte đến 5 MB.');
 $mime=(new finfo(FILEINFO_MIME_TYPE))->file($tmp);
 $types=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'];
 $dimensions=@getimagesize($tmp);
 if(!isset($types[$mime])||!$dimensions||($dimensions['mime']??'')!==$mime||$dimensions[0]>8000||$dimensions[1]>8000)throw new DomainException('Chỉ hỗ trợ ảnh JPG, PNG, WebP hợp lệ, kích thước tối đa 8000 px.');
 $dir=dirname(__DIR__).'/uploads/products/'.$storeId;
 if(!is_dir($dir)&&!mkdir($dir,0755,true)&&!is_dir($dir))throw new RuntimeException('Không tạo được thư mục ảnh sản phẩm.');
 $filename=bin2hex(random_bytes(16)).'.'.$types[$mime];
 if(!move_uploaded_file($tmp,$dir.'/'.$filename))throw new RuntimeException('Không thể lưu ảnh sản phẩm trên máy chủ.');
 return 'uploads/products/'.$storeId.'/'.$filename;
}
function v611_delete_product_image(string $path,int $storeId): void {
 if(v611_product_image_url($path,$storeId)==='')return;
 $file=dirname(__DIR__).'/'.$path;
 if(is_file($file)&&!@unlink($file))error_log('Unable to delete old product image: '.$path);
}
