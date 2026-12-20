<?php
require_once __DIR__ . '/includes/permissions.php';
require_login();


require_user_management();
/** SALES AI | Quản lý tài khoản kết nối MySQL. */
require_once __DIR__.'/includes/security.php';
$usersCsrf=sales_csrf_token();
?>
<!DOCTYPE html>
<html lang="<?=sales_locale()?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?=ui('Quản lý tài khoản','User management')?> | SALES AI</title>
<link rel="stylesheet" href="assets/css/style.css">
<style>
.users-page { min-width:0; }
.users-page *, .users-page *::before, .users-page *::after { box-sizing:border-box; }
.users-stats { display:grid; grid-template-columns:repeat(4,minmax(0,1fr)); gap:17px; margin:0 0 21px; }
.users-stat, .users-panel { background:#fff; border:1px solid #e2e8f0; border-radius:14px; box-shadow:0 3px 12px rgba(15,23,42,.025); }
.users-stat { padding:19px; display:flex; align-items:center; gap:14px; min-width:0; }
.users-stat-icon { width:46px; height:46px; border-radius:12px; display:flex; align-items:center; justify-content:center; background:#eff6ff; font-size:23px; flex-shrink:0; }
.users-stat small { display:block; margin-bottom:7px; color:#64748b; font-size:12px; }
.users-stat strong { display:block; color:#152c4a; font-size:24px; }
.users-panel { padding:22px; margin-bottom:20px; min-width:0; }
.users-panel-head { display:flex; justify-content:space-between; align-items:center; gap:15px; margin-bottom:19px; }
.users-panel-head h3 { margin:0 0 6px; font-size:16px; color:#172b4d; }
.users-panel-head p { margin:0; color:#64748b; font-size:12px; line-height:1.6; }
.users-btn { border:1px solid #dbe3ef; border-radius:9px; background:#fff; color:#334155; cursor:pointer; padding:10px 13px; font-size:12px; font-weight:600; font-family:inherit; }
.users-btn:hover { border-color:#93c5fd; }
.users-btn.primary { background:#2563eb; color:#fff; border-color:#2563eb; }
.users-btn.primary:hover { background:#1d4ed8; }
.users-btn.danger { color:#b91c1c; }
.users-btn:disabled { opacity:.5; cursor:not-allowed; }
.users-toolbar { display:flex; gap:12px; flex-wrap:wrap; margin-bottom:17px; }
.users-toolbar input, .users-toolbar select, .users-field input, .users-field select { border:1px solid #dbe3ef; background:#fff; border-radius:9px; padding:11px 12px; font-size:13px; font-family:inherit; color:#334155; min-width:0; }
.users-toolbar input { flex:1; min-width:220px; }
.users-table-wrap { width:100%; overflow-x:auto; }
.users-table { width:100%; min-width:850px; border-collapse:collapse; }
.users-table th { background:#f8fafc; text-align:left; padding:13px 12px; font-size:12px; color:#64748b; font-weight:600; white-space:nowrap; }
.users-table td { padding:14px 12px; border-bottom:1px solid #edf2f7; font-size:12px; color:#334155; vertical-align:middle; }
.users-table tbody tr:hover { background:#f8fbff; }
.users-person { display:flex; align-items:center; gap:10px; }
.users-avatar { width:37px; height:37px; border-radius:11px; background:#dbeafe; color:#1d4ed8; display:flex; justify-content:center; align-items:center; font-weight:700; flex-shrink:0; }
.users-person strong, .users-person small { display:block; }
.users-person strong { margin-bottom:4px; color:#172b4d; }
.users-person small { color:#64748b; }
.users-pill { display:inline-block; border-radius:7px; padding:6px 9px; font-size:11px; font-weight:600; white-space:nowrap; }
.users-pill.admin { color:#7c3aed; background:#f3e8ff; }
.users-pill.manager { color:#1d4ed8; background:#dbeafe; }
.users-pill.employee { color:#475569; background:#f1f5f9; }
.users-pill.active { color:#15803d; background:#dcfce7; }
.users-pill.inactive { color:#b45309; background:#fef3c7; }
.users-actions { display:flex; gap:6px; flex-wrap:wrap; }
.users-linkbtn { border:1px solid #dbe3ef; border-radius:7px; background:#fff; color:#2563eb; padding:7px 10px; font-size:11px; cursor:pointer; }
.users-linkbtn.warn { color:#b45309; }
.users-linkbtn:disabled { opacity:.45; cursor:not-allowed; }
.users-empty { text-align:center; padding:26px!important; color:#64748b; }
.users-footer { display:flex; justify-content:space-between; gap:10px; align-items:center; margin-top:16px; color:#64748b; font-size:12px; flex-wrap:wrap; }
.users-note { margin-top:16px; border:1px solid #fde68a; background:#fffbeb; color:#92400e; padding:13px 15px; border-radius:10px; line-height:1.65; font-size:12px; }
.users-permissions-wrap { overflow-x:auto; }
.users-permissions { border-collapse:collapse; min-width:690px; width:100%; }
.users-permissions th, .users-permissions td { text-align:center; padding:13px 12px; font-size:12px; border-bottom:1px solid #edf2f7; }
.users-permissions th { background:#f8fafc; color:#475569; }
.users-permissions th:first-child, .users-permissions td:first-child { text-align:left; }
.users-check { color:#16a34a; font-weight:800; font-size:17px; }
.users-no { color:#94a3b8; }
.users-split { display:grid; grid-template-columns:minmax(0,1.2fr) minmax(280px,.8fr); gap:20px; }
.users-role-card { display:flex; gap:11px; padding:12px 0; border-bottom:1px solid #edf2f7; }
.users-role-card:last-child { border-bottom:0; }
.users-role-card p { margin:5px 0 0; color:#64748b; font-size:12px; line-height:1.6; }
.users-role-card strong { font-size:13px; color:#172b4d; }
.users-role-icon { width:38px; height:38px; border-radius:10px; background:#eff6ff; display:flex; align-items:center; justify-content:center; flex-shrink:0; font-size:20px; }
.users-overlay { position:fixed; inset:0; background:rgba(15,23,42,.62); display:none; justify-content:center; align-items:center; padding:18px; z-index:4000; }
.users-overlay.show { display:flex; }
.users-modal { width:100%; max-width:640px; max-height:90vh; overflow:auto; background:#fff; padding:25px; border-radius:16px; }
.users-modal-head { display:flex; justify-content:space-between; align-items:center; gap:10px; margin-bottom:20px; }
.users-modal-head h3 { font-size:19px; margin:0; }
.users-close { border:0; width:36px; height:36px; border-radius:8px; background:#f1f5f9; font-size:22px; cursor:pointer; }
.users-form-grid { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:15px; }
.users-field { display:flex; flex-direction:column; gap:8px; }
.users-field.full { grid-column:1/-1; }
.users-field label { font-size:12px; font-weight:600; }
.users-field input, .users-field select { width:100%; }
.users-field input:disabled { background:#f8fafc; }
.users-field small { color:#64748b; line-height:1.6; font-size:11px; }
.users-form-actions { display:flex; justify-content:flex-end; gap:10px; margin-top:22px; }
.users-demo-password { border-radius:10px; background:#f8fafc; padding:14px; font-size:12px; color:#475569; line-height:1.7; }
@media(max-width:1150px){.users-stats {grid-template-columns:repeat(2,1fr)} .users-split {grid-template-columns:1fr}}
@media(max-width:650px){.users-stats,.users-form-grid {grid-template-columns:1fr} .users-field.full {grid-column:auto} .users-panel,.users-modal {padding:16px} .users-panel-head {align-items:start; flex-direction:column} }

/* Dark mode: legacy page-specific surfaces and text. */
body[data-sales-theme=dark] .users-stat,body[data-sales-theme=dark] .users-panel{background:#1d293b;border:1px solid #526781;}
body[data-sales-theme=dark] .users-stat-icon{background:#1d293b;}
body[data-sales-theme=dark] .users-stat small{color:#dbe5f2;}
body[data-sales-theme=dark] .users-stat strong{color:#f1f5f9;}
body[data-sales-theme=dark] .users-panel-head h3{color:#f1f5f9;}
body[data-sales-theme=dark] .users-panel-head p{color:#dbe5f2;}
body[data-sales-theme=dark] .users-btn{border:1px solid #526781;background:#1d293b;color:#f1f5f9;}
body[data-sales-theme=dark] .users-btn:hover{border-color:#526781;}
body[data-sales-theme=dark] .users-btn.danger{color:#ffadb8;}
body[data-sales-theme=dark] .users-toolbar input,body[data-sales-theme=dark] .users-toolbar select,body[data-sales-theme=dark] .users-field input,body[data-sales-theme=dark] .users-field select{border:1px solid #526781;background:#1d293b;color:#f1f5f9;}
body[data-sales-theme=dark] .users-table th{background:#1d293b;color:#dbe5f2;}
body[data-sales-theme=dark] .users-table td{border-bottom:1px solid #526781;color:#f1f5f9;}
body[data-sales-theme=dark] .users-table tbody tr:hover{background:#1d293b;}
body[data-sales-theme=dark] .users-avatar{background:#203552;color:#9ac8ff;}
body[data-sales-theme=dark] .users-person strong{color:#f1f5f9;}
body[data-sales-theme=dark] .users-person small{color:#dbe5f2;}
body[data-sales-theme=dark] .users-pill.admin{color:#9ac8ff;background:#203552;}
body[data-sales-theme=dark] .users-pill.manager{color:#9ac8ff;background:#203552;}
body[data-sales-theme=dark] .users-pill.employee{color:#f1f5f9;background:#1d293b;}
body[data-sales-theme=dark] .users-pill.active{color:#9ac8ff;background:#153a32;}
body[data-sales-theme=dark] .users-pill.inactive{color:#ffd29a;background:#453520;}
body[data-sales-theme=dark] .users-linkbtn{border:1px solid #526781;background:#1d293b;color:#9ac8ff;}
body[data-sales-theme=dark] .users-linkbtn.warn{color:#ffd29a;}
body[data-sales-theme=dark] .users-empty{color:#dbe5f2;}
body[data-sales-theme=dark] .users-footer{color:#dbe5f2;}
body[data-sales-theme=dark] .users-note{border:1px solid #526781;background:#203552;color:#ffd29a;}
body[data-sales-theme=dark] .users-permissions th,body[data-sales-theme=dark] .users-permissions td{border-bottom:1px solid #526781;}
body[data-sales-theme=dark] .users-permissions th{background:#1d293b;color:#f1f5f9;}
body[data-sales-theme=dark] .users-check{color:#9ac8ff;}
body[data-sales-theme=dark] .users-no{color:#dbe5f2;}
body[data-sales-theme=dark] .users-role-card{border-bottom:1px solid #526781;}
body[data-sales-theme=dark] .users-role-card p{color:#dbe5f2;}
body[data-sales-theme=dark] .users-role-card strong{color:#f1f5f9;}
body[data-sales-theme=dark] .users-role-icon{background:#1d293b;}
body[data-sales-theme=dark] .users-modal{background:#1d293b;}
body[data-sales-theme=dark] .users-close{background:#1d293b;}
body[data-sales-theme=dark] .users-field input:disabled{background:#1d293b;}
body[data-sales-theme=dark] .users-field small{color:#dbe5f2;}
body[data-sales-theme=dark] .users-demo-password{background:#1d293b;color:#f1f5f9;}
</style>
<link rel="stylesheet" href="assets/css/session_extras.css?v=20261122v4"></head>
<body>
<div class="app-container">
    <?php include 'includes/sidebar.php'; ?>
    <main class="main-content">
        <?php include 'includes/header.php'; ?>
        <div class="page-content users-page">
            <div class="content-heading"><div><h2>Quản lý tài khoản nhân viên</h2><p>Quản lý nhân sự, vai trò và trạng thái tài khoản trong hệ thống SALES AI.</p></div></div>

            <div class="users-stats">
                <div class="users-stat"><div class="users-stat-icon">👥</div><div><small>Tổng tài khoản</small><strong id="usTotal">0</strong></div></div>
                <div class="users-stat"><div class="users-stat-icon">✅</div><div><small>Đang hoạt động</small><strong id="usActive">0</strong></div></div>
                <div class="users-stat"><div class="users-stat-icon">🛡️</div><div><small>Quản trị & quản lý</small><strong id="usLeads">0</strong></div></div>
                <div class="users-stat"><div class="users-stat-icon">⛔</div><div><small>Đã khóa</small><strong id="usInactive">0</strong></div></div>
            </div>

            <section class="users-panel">
                <div class="users-panel-head">
                    <div><h3>Danh sách tài khoản</h3><p>Tìm kiếm, tạo mới, chỉnh sửa, khóa/mở và đặt lại mật khẩu nhân viên.</p></div>
                    <button type="button" class="users-btn primary" id="usAddBtn">+ Thêm nhân viên</button>
                </div>
                <div class="users-toolbar">
                    <input id="usSearch" type="search" placeholder="Tìm tên, tài khoản, email, số điện thoại..." aria-label="Tìm kiếm tài khoản">
                    <select id="usRoleFilter" aria-label="Lọc vai trò"><option value="all">Tất cả vai trò</option><?php if (can_assign_roles()): ?><option value="manager">Manager</option><?php endif; ?><option value="employee">Employee</option></select>
                    <select id="usStatusFilter" aria-label="Lọc trạng thái"><option value="all">Tất cả trạng thái</option><option value="active">Đang hoạt động</option><option value="inactive">Đã khóa</option><option value="deleted">Đã xóa</option></select>
                </div>
                <div class="users-table-wrap">
                    <table class="users-table">
                        <thead><tr><th>Mã NV</th><th>Nhân viên</th><th>Tài khoản</th><th>Liên hệ</th><th>Vai trò</th><th>Trạng thái</th><th>Ngày tạo</th><th>Thao tác</th></tr></thead>
                        <tbody id="usTableBody"></tbody>
                    </table>
                </div>
                <div class="users-footer"><span id="usResultCount">0 tài khoản</span></div>
                
            </section>

            <div class="users-split">
                <section class="users-panel">
                    <div class="users-panel-head"><div><h3>Ma trận quyền truy cập</h3><p>Quyền sử dụng theo vai trò người dùng.</p></div></div>
                    <div class="users-permissions-wrap"><table class="users-permissions"><thead><tr><th>Chức năng</th><th>Chủ cửa hàng</th><th>Manager</th><th>Employee</th></tr></thead><tbody id="usPermissionBody"></tbody></table></div>
                </section>
                <section class="users-panel">
                    <div class="users-panel-head"><div><h3>Vai trò và trách nhiệm</h3><p>Mỗi vai trò có phạm vi thao tác riêng.</p></div></div>
                    <div class="users-role-card"><div class="users-role-icon">🛡️</div><div><strong>Store Admin – Chủ cửa hàng</strong><p>Cấu hình cửa hàng, xét duyệt hồ sơ nhân viên và quản lý tài khoản Manager/Employee. Không phải Root Admin.</p></div></div>
                    <div class="users-role-card"><div class="users-role-icon">📋</div><div><strong>Manager – Quản lý cửa hàng</strong><p>Quản lý sản phẩm, nhập hàng, tồn kho, báo cáo và dự báo; không cấp quyền Admin.</p></div></div>
                    <div class="users-role-card"><div class="users-role-icon">🛒</div><div><strong>Employee – Nhân viên</strong><p>Thực hiện bán hàng, xem sản phẩm và tra cứu khách hàng trong phạm vi được giao.</p></div></div>
                    
                </section>
            </div>
        </div>
        <?php include 'includes/footer.php'; ?>
    </main>
</div>

<!-- Popup thêm / sửa tài khoản -->
<div class="users-overlay" id="usModal">
    <div class="users-modal" role="dialog" aria-modal="true" aria-labelledby="usModalTitle">
        <div class="users-modal-head"><h3 id="usModalTitle">Thêm nhân viên</h3><button class="users-close" type="button" data-close="usModal" aria-label="Đóng">×</button></div>
        <form id="usForm">
            <div class="users-form-grid">
                <div class="users-field full"><label for="usFullName">Họ và tên *</label><input id="usFullName" required maxlength="120" autocomplete="off"></div>
                <div class="users-field"><label for="usUsername">Tên đăng nhập *</label><input id="usUsername" required minlength="3" maxlength="40" pattern="[a-zA-Z0-9_.-]{3,40}" autocomplete="off"><small>3–40 ký tự, gồm chữ không dấu, số, dấu chấm, gạch dưới hoặc gạch ngang.</small></div>
                <div class="users-field"><label for="usPhone">Số điện thoại</label><input id="usPhone" type="tel" maxlength="20" autocomplete="off"></div>
                <div class="users-field"><label for="usEmail">Email</label><input id="usEmail" type="email" maxlength="150" autocomplete="off"></div>
                <div class="users-field"><label for="usRole">Vai trò *</label><select id="usRole" required><option value="employee">Employee – Nhân viên</option><?php if (can_assign_roles()): ?><option value="manager">Manager – Quản lý</option><?php endif; ?></select></div>
                <div class="users-field"><label for="usStatus">Trạng thái *</label><select id="usStatus" required><option value="active">Đang hoạt động</option><option value="inactive">Đã khóa</option></select></div>
                
            </div>
            <div class="users-form-actions"><button class="users-btn" type="button" data-close="usModal">Hủy</button><button type="submit" class="users-btn primary">Lưu tài khoản</button></div>
        </form>
    </div>
</div>

<!-- Popup xem thông tin -->
<div class="users-overlay" id="usDetailModal">
    <div class="users-modal" role="dialog" aria-modal="true" aria-labelledby="usDetailTitle">
        <div class="users-modal-head"><h3 id="usDetailTitle">Chi tiết tài khoản</h3><button class="users-close" type="button" data-close="usDetailModal" aria-label="Đóng">×</button></div>
        <div id="usDetailBody"></div>
        <div class="users-form-actions"><button type="button" class="users-btn" data-close="usDetailModal">Đóng</button></div>
    </div>
</div>

<script src="assets/js/main.js"></script>
<script>
const usCsrf = <?= json_encode($usersCsrf) ?>;
const usActorRole = <?= json_encode(sales_role()) ?>;
const usReadOnly = <?= json_encode(($_SESSION['store_status']??null)==='suspended') ?>;
const usActorId = <?= (int)($_SESSION['user_id']??0) ?>;
let usUsers=[],usEditingId=null;
const usById=id=>document.getElementById(id);
const usLabels={store_admin:'Chủ cửa hàng',manager:'Manager',employee:'Employee'};
const usStatusLabels={active:'Đang hoạt động',inactive:'Đã khóa',deleted:'Đã xóa · Chỉ được khôi phục'};
function usEl(tag,value='',cls=''){const el=document.createElement(tag);el.textContent=String(value??'');if(cls)el.className=cls;return el;}
function usNotify(message,type='info'){if(window.SalesUI&&SalesUI.notify)SalesUI.notify(message,type);else alert(message);}
async function usApi(action,payload={}){
 const options=action==='list'?{}:{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({action,csrf_token:usCsrf,...payload})};
 const response=await fetch('api/users.php',{credentials:'same-origin',cache:'no-store',...options});
 const data=await response.json();if(!response.ok||!data.ok)throw new Error(data.message||'Lỗi máy chủ');return data;
}
async function usRefresh(){try{const result=await usApi('list');usUsers=result.users;usRender();}catch(e){usNotify(e.message,'error');}}
function usRender(){
 usById('usTotal').textContent=usUsers.length;usById('usActive').textContent=usUsers.filter(u=>u.status==='active').length;
 usById('usInactive').textContent=usUsers.filter(u=>u.status==='inactive').length;
 usById('usLeads').textContent=usUsers.filter(u=>u.role!=='employee').length;
 const term=usById('usSearch').value.trim().toLocaleLowerCase('vi');const role=usById('usRoleFilter').value;const status=usById('usStatusFilter').value;
 const users=usUsers.filter(u=>[u.full_name,u.username,u.email,u.phone,String(u.user_id)].join(' ').toLocaleLowerCase('vi').includes(term)&&(role==='all'||u.role===role)&&(status==='all'||u.status===status));
 usById('usResultCount').textContent=`Hiển thị ${users.length}/${usUsers.length} tài khoản`;
 const tbody=usById('usTableBody');tbody.replaceChildren();
 if(!users.length){const tr=usEl('tr');const td=usEl('td','Không có tài khoản phù hợp.','users-empty');td.colSpan=8;tr.append(td);tbody.append(tr);return;}
 for(const u of users){
  const tr=usEl('tr');if(u.status==='deleted')tr.classList.add('sales-account-archived');tr.append(usEl('td','NV'+String(u.user_id).padStart(3,'0')));
  const td=usEl('td');const person=usEl('div','','users-person');const av=usEl('div',(u.full_name.trim().split(/\s+/).pop()||'?')[0].toUpperCase(),'users-avatar');
  const expected=new RegExp('^uploads/avatars/user_'+Number(u.user_id)+'_[a-f0-9]{24}\\.(?:jpg|png|webp)$');
  if(typeof u.avatar_path==='string'&&expected.test(u.avatar_path)){const photo=document.createElement('img');photo.alt='Avatar';photo.src=u.avatar_path;photo.loading='lazy';photo.onerror=()=>photo.remove();av.append(photo);}person.append(av);
  const info=usEl('div');info.append(usEl('strong',u.full_name),usEl('small',u.email||'Chưa có email'));person.append(info);td.append(person);tr.append(td);
  tr.append(usEl('td',u.username),usEl('td',u.phone||'Chưa có'));
  const roleCell=usEl('td');roleCell.append(usEl('span',usLabels[u.role],'users-pill '+u.role));tr.append(roleCell);
  const statusCell=usEl('td');statusCell.append(usEl('span',usStatusLabels[u.status],'users-pill '+u.status));tr.append(statusCell);
  tr.append(usEl('td',u.created_at?.slice(0,10)||''));
  const actions=usEl('td');const group=usEl('div','','users-actions');
  function add(label,fn,cls='users-linkbtn'){const b=usEl('button',label,cls);b.type='button';b.addEventListener('click',fn);group.append(b);}
  if(u.status==='deleted'){if(!usReadOnly&&usActorRole==='store_admin')add('Khôi phục',()=>usRestore(u),'users-linkbtn restore');}
  else {add('Xem',()=>usOpenDetail(u));if(!usReadOnly && u.role!=='store_admin'){add('Sửa',()=>usOpenForm(u));add(u.status==='active'?'Khóa':'Mở khóa',()=>usToggle(u),'users-linkbtn warn');add('Đặt lại MK',()=>usPassword(u));
  if(usActorRole==='store_admin' && u.status==='inactive')add('Xóa',()=>usDelete(u),'users-linkbtn danger');}}
  actions.append(group);tr.append(actions);tbody.append(tr);
 }
}
function usOpenModal(id){usById(id).classList.add('show');}
function usCloseModal(id){usById(id).classList.remove('show');}
document.querySelectorAll('[data-close]').forEach(b=>b.addEventListener('click',()=>usCloseModal(b.dataset.close)));
function usOpenForm(u=null){usEditingId=u?.user_id||null;usById('usForm').reset();usById('usModalTitle').textContent=u?'Chỉnh sửa tài khoản':'Thêm tài khoản nhân viên';
 usById('usUsername').disabled=!!u;usById('usStatus').disabled=!!u;usById('usStatus').closest('.users-field').hidden=!!u;
 if(u){for(const [key,id] of Object.entries({full_name:'usFullName',username:'usUsername',phone:'usPhone',email:'usEmail',role:'usRole',status:'usStatus'}))usById(id).value=u[key]||'';}
 if(usActorRole==='manager')usById('usRole').value='employee';usOpenModal('usModal');usById('usFullName').focus();}
function usOpenDetail(u){const body=usById('usDetailBody');body.replaceChildren();for(const [label,value] of Object.entries({'Họ tên':u.full_name,'Tên đăng nhập':u.username,'Email':u.email||'Chưa có','Số điện thoại':u.phone||'Chưa có','Vai trò':usLabels[u.role],'Trạng thái':usStatusLabels[u.status],'Ngày tạo':u.created_at})){const row=usEl('div','','users-role-card');row.style.justifyContent='space-between';row.append(usEl('span',label),usEl('strong',value));body.append(row);}usOpenModal('usDetailModal');}
async function usConfirm(message){return window.SalesUI?.confirm?await SalesUI.confirm(message):confirm(message);}
async function usMutate(action,payload){try{const data=await usApi(action,payload);usNotify(data.message,'success');if(data.temporary_password){const d=document.createElement('dialog'), i=document.createElement('input'), c=document.createElement('button'), x=document.createElement('button'); i.readOnly=true;i.value=data.temporary_password;i.setAttribute('aria-label','Mật khẩu tạm');c.textContent='Sao chép';x.textContent='Đóng';d.append(`Mật khẩu tạm dành cho ${data.temporary_username} (chỉ hiển thị một lần):`,document.createElement('br'),i,c,x,usEl('p','Hãy bàn giao riêng. Tài khoản phải đổi mật khẩu khi đăng nhập.'));document.body.append(d);c.onclick=async()=>{i.select();try{await navigator.clipboard.writeText(i.value);c.textContent='Đã sao chép';}catch{c.textContent='Nhấn Ctrl+C để sao chép';}};x.onclick=()=>d.close();d.addEventListener('cancel',ev=>ev.preventDefault());d.onclose=()=>d.remove();d.showModal();i.select();}await usRefresh();return true;}catch(e){usNotify(e.message,'error');return false;}}
async function usToggle(u){if(await usConfirm(`${u.status==='active'?'Khóa':'Mở khóa'} tài khoản ${u.username}?`))await usMutate('toggle',{user_id:u.user_id});}
async function usDelete(u){if(await usConfirm(`Chuyển ${u.username} vào trạng thái Đã xóa? Dữ liệu lịch sử sẽ được giữ để truy vết. Chỉ có thể khôi phục.`))await usMutate('delete',{user_id:u.user_id});}
async function usRestore(u){if(await usConfirm(`Khôi phục ${u.username} về trạng thái đã khóa?`))await usMutate('restore',{user_id:u.user_id});}
async function usPassword(u){if(await usConfirm(`Tạo mật khẩu tạm ngẫu nhiên cho ${u.username}? Người dùng phải đổi mật khẩu khi đăng nhập.`))await usMutate('password',{user_id:u.user_id});}
usById('usAddBtn').hidden=usReadOnly;
usById('usAddBtn').addEventListener('click',()=>usOpenForm());
usById('usForm').addEventListener('submit',async e=>{e.preventDefault();const payload={user_id:usEditingId,full_name:usById('usFullName').value.trim(),username:usById('usUsername').value.trim(),phone:usById('usPhone').value.trim(),email:usById('usEmail').value.trim(),role:usById('usRole').value,status:usById('usStatus').value};if(await usMutate(usEditingId?'update':'create',payload))usCloseModal('usModal');});
const usPermissionRows=[['Xem Dashboard',true,true,true],['Bán hàng & tạo hóa đơn',true,true,true],['Tra cứu khách hàng',true,true,true],['Quản lý sản phẩm, danh mục',true,true,false],['Quản lý nhà cung cấp, nhập hàng',true,true,false],['Điều chỉnh kho',true,true,false],['Xem báo cáo doanh thu',true,true,false],['Xem dự báo AI',true,true,false],['Cấu hình cửa hàng',true,false,false],['Tạo/sửa tài khoản nhân viên',true,true,false],['Cấp vai trò Manager',true,false,false],['Duyệt hồ sơ nhân viên',true,false,false]];
const body=usById('usPermissionBody');for(const [name,...flags] of usPermissionRows){const tr=usEl('tr');tr.append(usEl('td',name));for(const allowed of flags)tr.append(usEl('td',allowed?'✓':'—',allowed?'users-check':'users-no'));body.append(tr);}
['usSearch','usRoleFilter','usStatusFilter'].forEach(id=>usById(id).addEventListener(id==='usSearch'?'input':'change',usRender));usRefresh();
</script>
<script src="assets/js/password_visibility.js"></script></body>
</html>
