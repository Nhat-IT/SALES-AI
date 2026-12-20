(()=>{'use strict';
 const bell=document.getElementById('salesNotificationButton');
 const panel=document.getElementById('salesNotificationPanel');
 const list=document.getElementById('salesNotificationItems');
 const count=document.getElementById('salesNotificationCount');
 const readAll=document.getElementById('salesNotificationReadAll');
 if(!bell||!panel||!list||!count)return;
 const en=document.documentElement.lang==='en';
 const tr=(vi,enText)=>en?enText:vi;
 const csrf=document.querySelector('meta[name="sales-csrf"]')?.content||'';
 let opened=false,items=[];
 function element(tag,cls,text){const node=document.createElement(tag);if(cls)node.className=cls;if(text!==undefined)node.textContent=String(text);return node;}
 async function post(action,notification_id){
  const response=await fetch('api/notifications.php',{method:'POST',headers:{'Content-Type':'application/json'},credentials:'same-origin',cache:'no-store',body:JSON.stringify({action,notification_id,csrf})});
  if(!response.ok)throw new Error('Request failed');
 }
 // Dialog content is always assigned via textContent to prevent stored markup injection.
 const detail=document.createElement('dialog');detail.id='salesNotificationDetail';detail.className='sales-notification-detail';
 const detailHead=element('div','sales-notification-detail-head');
 const detailTitle=element('h2','',tr('Chi tiết thông báo','Notification details'));
 const close=element('button','sales-notification-close','×');close.type='button';close.setAttribute('aria-label',tr('Đóng chi tiết','Close details'));close.addEventListener('click',()=>detail.close());
 detailHead.append(detailTitle,close);
 const detailTag=element('p','sales-notification-meta');const detailBody=element('p','sales-notification-detail-body');const detailTime=element('time','sales-notification-meta');
 const detailChanges=element('div','sales-notification-changes');

 detail.append(detailHead,detailTag,detailChanges,detailBody,detailTime);document.body.appendChild(detail);
 detail.addEventListener('cancel',event=>event.preventDefault());
 const labels={
  'store.active':tr('Mở lại cửa hàng','Store reopened'),'store.closed':tr('Đóng cửa hàng','Store closed'),'store.suspended':tr('Tạm khóa cửa hàng','Store suspended'),
  'owner.toggle':tr('Trạng thái tài khoản chủ cửa hàng','Owner status'),'owner.create':tr('Tạo chủ cửa hàng','Owner created'),'owner.password_reset':tr('Đặt lại mật khẩu','Password reset'),
  'profile.approved':tr('Hồ sơ đã duyệt','Profile approved'),'profile.rejected':tr('Hồ sơ bị từ chối','Profile rejected'),
  'user.toggle':tr('Trạng thái tài khoản','Account status'),'user.create':tr('Tạo tài khoản','Account created'),
  'report.shared':tr('Báo cáo được gửi','Report shared')
 };
 async function openDetail(item){
  detailTag.textContent=[labels[item.event_key]||item.event_key,item.store_name?tr('Cửa hàng: ','Store: ')+item.store_name:''].filter(Boolean).join(' · ');
  detailBody.textContent=en?(item.display_en||item.message_en||item.message_vi):(item.display_vi||item.message_vi);
  detailChanges.replaceChildren();
  if(item.change_before&&item.change_after){
   const head=element('strong','',tr('Nội dung thay đổi: ','Change details: ')+(item.change_subject||''));
   const wrap=element('div','sales-notification-change-grid');
   const before=element('div','');before.append(element('small','',tr('Trước thay đổi','Before')),element('strong','',(en?item.change_before_en:item.change_before)||item.change_before));
   const after=element('div','');after.append(element('small','',tr('Sau thay đổi','After')),element('strong','',(en?item.change_after_en:item.change_after)||item.change_after));
   wrap.append(before,element('span','sales-notification-change-arrow','→'),after);
   detailChanges.append(head,wrap);
  }
  if(item.legacy_incomplete){detailChanges.append(element('p','sales-notification-legacy',tr('Bản ghi lịch sử cũ không có đủ dữ liệu trạng thái trước/sau. Không thể tự suy đoán trạng thái đã thay đổi.','This historical record does not contain previous/new values. They cannot be safely inferred.')));}
  detailTime.textContent=tr('Thời điểm ghi nhận (cố định): ','Recorded at (fixed): ')+(item.created_at||'')+tr(' (giờ máy chủ)',' (server time)');
  if(!detail.open)detail.showModal();
  if(!item.read_at){try{await post('read_one',item.notification_id);item.read_at='read';await load();}catch(_){}}
 }
 async function load(){
  try{
   const response=await fetch('api/notifications.php',{credentials:'same-origin',cache:'no-store'});
   if(!response.ok)return;
   const data=await response.json();if(!data.ok)return;
   items=data.notifications||[];count.hidden=!(data.unread>0);count.textContent=data.unread>99?'99+':String(data.unread);
   list.replaceChildren();
   for(const n of items){
    const button=element('button','sales-notification-item'+(n.read_at?'':' unread'));
    button.type='button';button.setAttribute('aria-label',tr('Xem chi tiết: ','View details: ')+(en?(n.display_en||n.message_en||n.message_vi):(n.display_vi||n.message_vi)));
    const title=element('span','sales-notification-summary',en?(n.display_en||n.message_en||n.message_vi):(n.display_vi||n.message_vi));
    const time=element('time','',n.created_at||'');button.append(title,time);
    button.addEventListener('click',()=>void openDetail(n));list.append(button);
   }
   if(!items.length)list.append(element('p','sales-notification-empty',tr('Chưa có thông báo.','No notifications yet.')));
  }catch(_){if(opened){list.replaceChildren(element('p','sales-notification-empty',tr('Không tải được thông báo.','Unable to load notifications.')));}}
 }
 bell.addEventListener('click',()=>{opened=!opened;panel.hidden=!opened;bell.setAttribute('aria-expanded',String(opened));if(opened)void load();});
 document.addEventListener('click',e=>{if(opened&&!panel.contains(e.target)&&!bell.contains(e.target)){opened=false;panel.hidden=true;bell.setAttribute('aria-expanded','false');}});
 readAll?.addEventListener('click',async()=>{readAll.disabled=true;try{await post('read_all');await load();}catch(_){ }finally{readAll.disabled=false;}});
 void load();setInterval(()=>{if(document.visibilityState==='visible')void load();},60000);
})();
