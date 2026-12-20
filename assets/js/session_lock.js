/* SALES AI: user-activity idle lock, server-enforced with a same-page PIN dialog. */
(()=>{'use strict';
 const meta=document.querySelector('meta[name="sales-csrf"]');if(!meta)return;
 const csrf=meta.content;let lastAction=Date.now(),lastPing=0,dirty=false,busy=false,locking=false;
 const idleMs=300000,heartbeatMs=30000;const english=document.documentElement.lang==='en';
 const label=(vi,en)=>english?en:vi;
 ['pointerdown','keydown','wheel','scroll','touchstart','pointermove'].forEach(name=>document.addEventListener(name,()=>{if(!locking){lastAction=Date.now();dirty=true;}},{passive:true}));
 async function send(action,extra={}){const form=new FormData();form.append('csrf',csrf);form.append('action',action);for(const [k,v] of Object.entries(extra))form.append(k,v);return fetch('session_guard.php',{method:'POST',body:form,cache:'no-store',credentials:'same-origin'});}
 function dialog(){
  let d=document.getElementById('salesIdleDialog');if(d)return d;
  d=document.createElement('dialog');d.id='salesIdleDialog';d.className='sales-idle-dialog';d.setAttribute('aria-label',label('Phiên đã khóa','Session locked'));
  const title=document.createElement('h2');title.textContent=label('🔒 Phiên làm việc đã khóa','🔒 Session locked');
  const account=document.createElement('p');account.className='sales-locked-account';
  const userName=document.querySelector('meta[name="sales-account-name"]')?.content||document.querySelector('.topbar-user-info strong')?.textContent?.trim()||'';
  account.textContent=label('Tài khoản đang khóa: ','Locked account: ')+userName;
  const text=document.createElement('p');text.textContent=label('Nhập PIN 4 số để tiếp tục ngay tại màn hình hiện tại, hoặc đăng xuất để nhân viên khác sử dụng máy.','Enter your 4-digit PIN to resume here, or sign out so another employee can use this device.');
  const form=document.createElement('form');form.noValidate=true;form.className='sales-auth-form';
  const field=document.createElement('label');field.textContent=label('PIN khóa màn hình','Screen-lock PIN');
  const pin=document.createElement('input');pin.type='password';pin.name='pin';pin.inputMode='numeric';pin.maxLength=4;pin.pattern='[0-9]{4}';pin.autocomplete='off';pin.required=true;field.append(pin);
  const feedback=document.createElement('p');feedback.setAttribute('role','alert');feedback.className='sales-profile-error';feedback.hidden=true;
  const unlock=document.createElement('button');unlock.type='submit';unlock.textContent=label('Mở khóa và tiếp tục','Unlock and resume');unlock.className='sales-action';
  form.append(field,feedback,unlock);
  const signout=document.createElement('form');signout.method='post';signout.action='logout.php';signout.setAttribute('data-sales-logout-confirm','1');const token=document.createElement('input');token.type='hidden';token.name='csrf';token.value=csrf;const btn=document.createElement('button');btn.type='submit';btn.className='sales-action danger';btn.textContent=label('Đăng xuất và đóng phiên','Sign out and close session');signout.append(token,btn);
  d.append(title,account,text,form,signout);d.addEventListener('cancel',e=>e.preventDefault());
  form.addEventListener('submit',async e=>{e.preventDefault();if(!/^[0-9]{4}$/.test(pin.value)){feedback.hidden=false;feedback.textContent=label('Nhập đúng 4 chữ số.','Enter exactly four digits.');return;}
   unlock.disabled=true;try{const payload=new FormData();payload.append('csrf',csrf);payload.append('pin',pin.value);const res=await fetch('pin_unlock_api.php',{method:'POST',body:payload,credentials:'same-origin',cache:'no-store'});const j=await res.json();
    if(res.status===401){location.assign('login.php');return;}
    if(!res.ok||!j.ok){feedback.hidden=false;feedback.textContent=j.message||label('PIN không đúng.','Incorrect PIN.');pin.value='';pin.focus();return;}
    d.close();pin.value='';feedback.hidden=true;lastAction=Date.now();lastPing=Date.now();locking=false;dirty=false;
   }catch(err){feedback.hidden=false;feedback.textContent=label('Không kết nối được máy chủ. Hãy thử lại.','Cannot reach server. Please retry.');}
   finally{unlock.disabled=false;}
  });
  document.body.append(d);return d;
 }
 async function lock(){if(locking)return;locking=true;const route=location.pathname.split('/').pop();
  try{const response=await send('lock',{return_to:route});if(response.status===401){location.assign('login.php');return;}if(!response.ok)throw new Error('lock failed');
   const d=dialog();if(!d.open)d.showModal();d.querySelector('input[name="pin"]')?.focus();
  }catch(err){location.assign('lock_screen.php');}
 }
 async function tick(){if(busy||locking)return;
  if(Date.now()-lastAction>=idleMs){await lock();return;}
  if(document.visibilityState!=='visible'||!dirty||Date.now()-lastPing<heartbeatMs)return;
  busy=true;dirty=false;lastPing=Date.now();
  try{const res=await send('heartbeat');if(res.status===423){await lock();return;}if(res.status===401){location.assign('login.php');return;}if(!res.ok)dirty=true;}
  catch(e){dirty=true;}finally{busy=false;}
 }
 setInterval(tick,1000);document.addEventListener('visibilitychange',()=>{if(document.visibilityState==='visible')void tick();});
 document.querySelectorAll('[data-sales-lock-now]').forEach(button=>button.addEventListener('click',()=>lock()));
})();
