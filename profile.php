<?php
require_once __DIR__.'/includes/permissions.php';
require_login();
require_once __DIR__.'/includes/profile_requests.php';
require_once __DIR__.'/includes/notifications.php';
$pdo=sales_db(); $id=(int)$_SESSION['user_id'];
$stmt=$pdo->prepare('SELECT user_id,full_name,username,email,phone,role,avatar_path FROM users WHERE user_id=? LIMIT 1');
$stmt->execute([$id]); $profile=$stmt->fetch();
if (!$profile) { header('Location: login.php'); exit; }
$flash=(string)($_SESSION['profile_flash']??'');unset($_SESSION['profile_flash']); $error='';
$store=sales_store_id();$pending=null;$latest=null;$queueReady=true;
if ($store && in_array(sales_role(),['manager','employee'],true)) {
 try {
  $q=$pdo->prepare('SELECT status,submitted_at,full_name,email,phone,before_full_name,before_email,before_phone FROM profile_requests WHERE store_id=? AND user_id=? ORDER BY request_id DESC LIMIT 1');$q->execute([$store,$id]);$latest=$q->fetch();
  if (($latest['status']??'')==='pending') $pending=$latest;
 } catch(PDOException $e) { $queueReady=false;error_log('Profile queue: '.$e->getMessage()); }
}
if ($_SERVER['REQUEST_METHOD']==='POST') {
  if (!sales_check_csrf((string)($_POST['csrf']??''))) { $error='Phiên biểu mẫu không hợp lệ. Hãy tải lại trang.'; }
  else {
    $action=(string)($_POST['action']??'');
    if ($action==='profile_details') {
      try {
        if (!$store) throw new DomainException('Không có cửa hàng hợp lệ.');
        $_SESSION['profile_flash']=profile_submit($pdo,$store,$id,profile_fields($_POST));
        header('Location: profile.php',true,303);exit;
      } catch(DomainException $e) { $error=$e->getMessage(); }
      catch(Throwable $e) { error_log('Profile submit: '.$e->getMessage());$error='Không thể lưu hồ sơ. Kiểm tra migration hoặc thử lại.'; }
    } elseif ($action==='password') {
      $old=(string)($_POST['old_password']??''); $new=(string)($_POST['new_password']??'');
      $verify=(string)($_POST['confirm_password']??'');
      $s=$pdo->prepare('SELECT password FROM users WHERE user_id=?');$s->execute([$id]);$hash=(string)$s->fetchColumn();
      if (!password_verify($old,$hash)) $error='Mật khẩu hiện tại không đúng.';
      elseif (strlen($new)<12 || strlen($new)>128) $error='Mật khẩu mới phải có 12–128 ký tự.';
      elseif ($new!==$verify) $error='Xác nhận mật khẩu chưa khớp.';
      else { $s=$pdo->prepare('UPDATE users SET password=?,must_change_password=0 WHERE user_id=?');$s->execute([password_hash($new,PASSWORD_DEFAULT),$id]);$_SESSION['must_change_password']=0;session_regenerate_id(true);sales_audit('password.change',sales_store_id(),'users',$id);sales_notify($pdo,$id,sales_store_id(),'password.change','Mật khẩu tài khoản đã được thay đổi.','Your account password has changed.');$flash='Đã đổi mật khẩu thành công.'; }
    } elseif ($action==='pin_change') {
      $password=(string)($_POST['account_password']??'');$pin=(string)($_POST['new_pin']??'');$confirm=(string)($_POST['confirm_pin']??'');
      $q=$pdo->prepare('SELECT password FROM users WHERE user_id=?');$q->execute([$id]);$hash=(string)$q->fetchColumn();
      if(!password_verify($password,$hash))$error='Mật khẩu tài khoản không đúng.';
      elseif(!preg_match('/^[0-9]{4}$/D',$pin)||$pin!==$confirm)$error='PIN phải đúng 4 số và khớp với xác nhận.';
      elseif(preg_match('/^(0000|1111|1234|4321|2222|3333|4444|5555|6666|7777|8888|9999)$/D',$pin))$error='PIN quá dễ đoán.';
      else {$pdo->prepare('UPDATE users SET lock_pin_hash=? WHERE user_id=?')->execute([password_hash($pin,PASSWORD_DEFAULT),$id]);
       $_SESSION['pin_is_set']=true;sales_audit('security.pin_change',sales_store_id(),'users',$id);sales_notify($pdo,$id,sales_store_id(),'security.pin_change','PIN khóa phiên của bạn đã được thay đổi.','Your screen-lock PIN was changed.');$flash='Đã cập nhật PIN khóa phiên.';}
    } elseif ($action==='avatar') {
      if (!isset($_FILES['avatar']) || $_FILES['avatar']['error']!==UPLOAD_ERR_OK) $error='Vui lòng chọn ảnh hợp lệ.';
      elseif ($_FILES['avatar']['size']>2*1024*1024) $error='Ảnh phải nhỏ hơn 2 MB.';
      else {
        $tmp=$_FILES['avatar']['tmp_name'];$mime=(new finfo(FILEINFO_MIME_TYPE))->file($tmp);
        $allowed=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'];
        if (!isset($allowed[$mime]) || @getimagesize($tmp)===false) $error='Chỉ chấp nhận JPG, PNG hoặc WebP.';
        else {
          $dir=__DIR__.'/uploads/avatars';if (!is_dir($dir)) mkdir($dir,0755,true);
          $filename='user_'.$id.'_'.bin2hex(random_bytes(12)).'.'.$allowed[$mime];
          if (!move_uploaded_file($tmp,$dir.'/'.$filename)) $error='Không thể lưu ảnh đại diện.';
          else {
            $relative='uploads/avatars/'.$filename;
            try { $s=$pdo->prepare('UPDATE users SET avatar_path=? WHERE user_id=?');$s->execute([$relative,$id]);
              $previous=(string)($profile['avatar_path']??'');
              if (preg_match('~^uploads/avatars/user_'. $id .'_[a-f0-9]{24}\.(jpg|png|webp)$~',$previous)) @unlink(__DIR__.'/'.$previous);
              $profile['avatar_path']=$relative;$_SESSION['avatar_path']=$relative;sales_audit('avatar.update',sales_store_id(),'users',$id);sales_notify($pdo,$id,sales_store_id(),'avatar.update','Ảnh đại diện đã được cập nhật.','Your avatar was updated.');$flash='Đã cập nhật ảnh đại diện.';
            } catch(Throwable $e) { @unlink($dir.'/'.$filename);error_log($e->getMessage());$error='Không thể cập nhật dữ liệu ảnh. Hãy chạy migration_profile.sql.'; }
          }
        }
      }
    }
  }
}
function e($v){return htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
?>
<!DOCTYPE html><html lang="<?=sales_locale()?>"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title><?=ui('Hồ sơ cá nhân','My profile')?> | SALES AI</title><link rel="stylesheet" href="assets/css/style.css"><link rel="stylesheet" href="assets/css/session_extras.css?v=20261122v4"></head>
<body class="sales-profile-page"><div class="app-container"><?php include __DIR__.'/includes/sidebar.php'; ?><main class="main-content"><?php include __DIR__.'/includes/header.php'; ?><div class="page-content"><div class="sales-profile-grid"><section class="sales-profile-panel sales-profile-main-card"><h2><?=ui('Thông tin tài khoản','Account information')?></h2><p class="sales-profile-muted"><?=ui('Thông tin chính thức đang được sử dụng trong hệ thống.','Official information currently used in the system.')?></p>
<?php if ($flash): ?><div role="status" class="sales-profile-ok"><?=e($flash)?></div><?php endif; ?><?php if ($error): ?><div role="alert" class="sales-profile-error"><?=e($error)?></div><?php endif; ?>
<div class="sales-profile-avatar"><?php if (!empty($profile['avatar_path'])): ?><img src="<?=e($profile['avatar_path'])?>" alt="<?=ui('Ảnh đại diện của bạn','Your avatar')?>"><?php else: ?><?=e(mb_substr($profile['full_name']?:$profile['username'],0,1))?><?php endif; ?></div>
<dl class="sales-profile-data"><dt><?=ui('Họ và tên','Full name')?></dt><dd><?=e($profile['full_name'])?></dd><dt><?=ui('Tên đăng nhập','Username')?></dt><dd><?=e($profile['username'])?></dd><dt>Email</dt><dd><?=e($profile['email']?:'Chưa cập nhật')?></dd><dt><?=ui('Số điện thoại','Phone')?></dt><dd><?=e($profile['phone']?:'Chưa cập nhật')?></dd><dt><?=ui('Vai trò','Role')?></dt><dd><?=ui_role($profile['role'])?></dd></dl>
<?php if($store): ?><details class="sales-profile-details" open><summary><?=ui('Cập nhật thông tin','Update personal details')?></summary>
<?php if(!$queueReady): ?><p role="alert" class="sales-profile-error"><?=ui('Chưa có hàng đợi duyệt. Hãy chạy migration_profile_requests.sql.','Approval queue is unavailable. Run migration_profile_requests.sql.')?></p>
<?php elseif($pending): ?>
<?php $pendingNames=[];foreach(['full_name'=>['Họ và tên','Full name'],'email'=>['Email','Email'],'phone'=>['Số điện thoại','Phone']] as $key=>$label){if((string)($pending['before_'.$key]??$profile[$key]??'')!==(string)($pending[$key]??''))$pendingNames[]=ui($label[0],$label[1]);} ?>
<div class="sales-profile-ok sales-pending-summary" role="status"><strong><?=ui('Đang chờ chủ cửa hàng duyệt','Awaiting store owner approval')?></strong><p><?=ui('Thông tin đề xuất thay đổi:','Requested changes:')?> <span><?=implode(', ',$pendingNames)?:ui('Hồ sơ cá nhân','Personal details')?></span></p></div>
<?php elseif(($_SESSION['store_status']??null)==='active'): ?>
<?php if($latest): ?><p><?=($latest['status']==='approved')?ui('Đề xuất gần nhất đã được duyệt.','Your last request was approved.'):ui('Đề xuất gần nhất đã bị từ chối.','Your last request was rejected.')?></p><?php endif; ?>
<form method="post" class="sales-profile-form"><input type="hidden" name="csrf" value="<?=e(sales_csrf_token())?>"><input type="hidden" name="action" value="profile_details">
<label for="full_name"><?=ui('Họ và tên','Full name')?></label><input id="full_name" name="full_name" required minlength="2" maxlength="100" value="<?=e($profile['full_name'])?>">
<label for="email"><?=ui('Email','Email')?></label><input id="email" name="email" type="email" maxlength="100" value="<?=e($profile['email'])?>">
<label for="phone"><?=ui('Số điện thoại','Phone')?></label><input id="phone" name="phone" type="tel" maxlength="15" value="<?=e($profile['phone'])?>">
<p class="sales-profile-muted"><?=sales_role()==='store_admin'?ui('Thay đổi được lưu ngay.','Changes are saved immediately.'):ui('Hồ sơ chính chỉ thay đổi sau khi chủ cửa hàng duyệt.','Your official profile only changes after store owner approval.')?></p>
<button><?=sales_role()==='store_admin'?ui('Lưu thông tin','Save details'):ui('Nộp hồ sơ','Submit for approval')?></button></form>
<?php else: ?><p><?=ui('Cửa hàng tạm khóa: chỉ được xem.','Store suspended: read only.')?></p><?php endif; ?></details><?php endif; ?>
<form method="post" enctype="multipart/form-data" class="sales-profile-form" id="avatarForm"><input type="hidden" name="csrf" value="<?=e(sales_csrf_token())?>"><input type="hidden" name="action" value="avatar"><label for="avatar"><?=ui('Thay ảnh đại diện (JPG, PNG, WebP, tối đa 2 MB)','Change avatar (JPG, PNG, WebP, max 2 MB)')?></label><input type="file" id="avatar" name="avatar" accept="image/jpeg,image/png,image/webp"><button type="submit" id="avatarSaveBtn" disabled><?=ui('Cập nhật ảnh','Update avatar')?></button></form>
<div id="avatarCropOverlay" class="avatar-crop-overlay" hidden>
  <div class="avatar-crop-modal" role="dialog" aria-modal="true" aria-labelledby="avatarCropTitle">
    <h3 id="avatarCropTitle"><?=ui('Căn chỉnh ảnh đại diện','Adjust avatar')?></h3>
    <div class="avatar-crop-stage" id="avatarCropStage">
      <img id="avatarCropImg" alt="">
      <div class="avatar-crop-circle" aria-hidden="true"></div>
    </div>
    <label><?=ui('Phóng to / thu nhỏ','Zoom')?> <input type="range" id="avatarZoom" min="100" max="300" value="100"></label>
    <div class="avatar-crop-actions">
      <button type="button" id="avatarCropCancel"><?=ui('Hủy','Cancel')?></button>
      <button type="button" id="avatarCropConfirm"><?=ui('Xác nhận','Confirm')?></button>
    </div>
  </div>
</div>
<style>
.avatar-crop-overlay{position:fixed;inset:0;background:rgba(15,23,42,.55);display:flex;align-items:center;justify-content:center;z-index:80;padding:16px}
.avatar-crop-overlay[hidden]{display:none}
.avatar-crop-modal{background:#fff;border-radius:14px;padding:18px;max-width:420px;width:100%}
.avatar-crop-stage{position:relative;width:280px;height:280px;margin:12px auto;overflow:hidden;background:#0f172a;border-radius:12px;touch-action:none}
.avatar-crop-stage img{position:absolute;left:50%;top:50%;transform:translate(-50%,-50%);user-select:none;max-width:none}
.avatar-crop-circle{position:absolute;inset:20px;border-radius:50%;box-shadow:0 0 0 999px rgba(0,0,0,.35);border:2px solid #fff;pointer-events:none}
.avatar-crop-actions{display:flex;justify-content:flex-end;gap:8px;margin-top:12px}
</style>
</section>
<section class="sales-profile-panel sales-profile-password-card"><h2><?=ui('Đổi mật khẩu','Change password')?></h2><p class="sales-profile-muted"><?=ui('Bạn phải đăng nhập và nhập đúng mật khẩu hiện tại.','You must sign in and enter your current password.')?></p><form method="post" class="sales-profile-form"><input type="hidden" name="csrf" value="<?=e(sales_csrf_token())?>"><input type="hidden" name="action" value="password"><label for="old_password"><?=ui('Mật khẩu hiện tại','Current password')?></label><input id="old_password" name="old_password" type="password" autocomplete="current-password" required><label for="new_password"><?=ui('Mật khẩu mới (ít nhất 12 ký tự)','New password (at least 12 characters)')?></label><input id="new_password" name="new_password" type="password" minlength="12" maxlength="128" autocomplete="new-password" required><label for="confirm_password"><?=ui('Nhập lại mật khẩu mới','Confirm new password')?></label><input id="confirm_password" name="confirm_password" type="password" minlength="12" autocomplete="new-password" required><button type="submit"><?=ui('Đổi mật khẩu','Change password')?></button></form></section><section class="sales-profile-panel sales-pin-panel"><h2><?=ui('PIN khóa màn hình','Screen-lock PIN')?></h2><p class="sales-profile-muted"><?=ui('Sau 5 phút không thao tác, phiên sẽ bị khóa và cần PIN 4 số. Đổi PIN cần xác minh mật khẩu tài khoản.','After 5 minutes idle, enter your 4-digit PIN to unlock. Changing PIN requires your account password.')?></p><form method="post" class="sales-profile-form"><input type="hidden" name="csrf" value="<?=e(sales_csrf_token())?>"><input type="hidden" name="action" value="pin_change"><label><?=ui('Mật khẩu hiện tại','Current password')?></label><input name="account_password" type="password" required autocomplete="current-password"><label><?=ui('PIN mới (4 số)','New PIN (4 digits)')?></label><input name="new_pin" type="password" required maxlength="4" pattern="[0-9]{4}" inputmode="numeric"><label><?=ui('Nhập lại PIN','Confirm PIN')?></label><input name="confirm_pin" type="password" required maxlength="4" pattern="[0-9]{4}" inputmode="numeric"><button><?=ui('Đổi PIN','Change PIN')?></button></form></section></div></div><?php include __DIR__.'/includes/footer.php'; ?></main></div><script src="assets/js/main.js"></script><script src="assets/js/password_visibility.js?v=20261122v4"></script>
<script>
(function(){
  const input=document.getElementById('avatar');
  const form=document.getElementById('avatarForm');
  const saveBtn=document.getElementById('avatarSaveBtn');
  const overlay=document.getElementById('avatarCropOverlay');
  const img=document.getElementById('avatarCropImg');
  const zoom=document.getElementById('avatarZoom');
  const stage=document.getElementById('avatarCropStage');
  let objectUrl=null, scale=1, minScale=1, pos={x:0,y:0}, drag=null, confirmed=false;
  function layout(){
    const s=280, circle=240;
    const nw=img.naturalWidth, nh=img.naturalHeight;
    if(!nw||!nh) return;
    minScale=Math.max(circle/nw, circle/nh);
    scale=Math.max(minScale, minScale*(Number(zoom.value)/100));
    const w=nw*scale, h=nh*scale;
    const maxX=(w-circle)/2, maxY=(h-circle)/2;
    pos.x=Math.max(-maxX, Math.min(maxX, pos.x));
    pos.y=Math.max(-maxY, Math.min(maxY, pos.y));
    img.style.width=w+'px';
    img.style.height=h+'px';
    img.style.transform='translate(calc(-50% + '+pos.x+'px), calc(-50% + '+pos.y+'px))';
  }
  function closeCrop(resetFile){
    overlay.hidden=true;
    if(objectUrl){URL.revokeObjectURL(objectUrl);objectUrl=null;}
    if(resetFile){input.value='';saveBtn.disabled=true;confirmed=false;}
  }
  input.addEventListener('change', function(){
    confirmed=false;saveBtn.disabled=true;
    const file=input.files&&input.files[0];
    if(!file) return;
    if(file.size>2*1024*1024){SalesUI.notify('Ảnh phải nhỏ hơn 2 MB.');input.value='';return;}
    if(!['image/jpeg','image/png','image/webp'].includes(file.type)){SalesUI.notify('Chỉ chấp nhận JPG, PNG hoặc WebP.');input.value='';return;}
    objectUrl=URL.createObjectURL(file);
    img.onload=function(){pos={x:0,y:0};zoom.value='100';layout();overlay.hidden=false;};
    img.src=objectUrl;
  });
  zoom.addEventListener('input', layout);
  stage.addEventListener('pointerdown', function(e){drag={x:e.clientX,y:e.clientY,px:pos.x,py:pos.y};stage.setPointerCapture(e.pointerId);});
  stage.addEventListener('pointermove', function(e){if(!drag)return;pos.x=drag.px+(e.clientX-drag.x);pos.y=drag.py+(e.clientY-drag.y);layout();});
  stage.addEventListener('pointerup', function(){drag=null;});
  document.getElementById('avatarCropCancel').addEventListener('click', function(){closeCrop(true);});
  document.getElementById('avatarCropConfirm').addEventListener('click', function(){
    const size=256, circle=240, stageSize=280;
    const canvas=document.createElement('canvas');
    canvas.width=size;canvas.height=size;
    const ctx=canvas.getContext('2d');
    const nw=img.naturalWidth, nh=img.naturalHeight;
    const w=nw*scale, h=nh*scale;
    const left=(stageSize-w)/2+pos.x;
    const top=(stageSize-h)/2+pos.y;
    const inset=(stageSize-circle)/2;
    const sx=(inset-left)/scale, sy=(inset-top)/scale, sw=circle/scale, sh=circle/scale;
    ctx.beginPath();ctx.arc(size/2,size/2,size/2,0,Math.PI*2);ctx.closePath();ctx.clip();
    ctx.drawImage(img,sx,sy,sw,sh,0,0,size,size);
    canvas.toBlob(function(blob){
      if(!blob){SalesUI.notify('Không thể cắt ảnh.');return;}
      const cropped=new File([blob],'avatar.jpg',{type:'image/jpeg'});
      const dt=new DataTransfer();dt.items.add(cropped);input.files=dt.files;
      confirmed=true;saveBtn.disabled=false;overlay.hidden=true;
      if(objectUrl){URL.revokeObjectURL(objectUrl);objectUrl=null;}
    },'image/jpeg',0.9);
  });
  form.addEventListener('submit', function(e){
    if(!confirmed || !input.files.length){e.preventDefault();SalesUI.notify('Hãy chọn và xác nhận vùng ảnh trước khi lưu.');}
  });
})();
</script></body></html>
