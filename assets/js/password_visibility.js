document.addEventListener('DOMContentLoaded',()=>{
 document.querySelectorAll('input[type="password"]').forEach((input)=>{
  if(input.closest('.password-field')?.querySelector('.toggle-password'))return;
  if(input.dataset.eyeReady)return;input.dataset.eyeReady='1';
  const parent=input.parentElement;const wrap=document.createElement('span');wrap.className='sales-eye-wrap';
  parent.insertBefore(wrap,input);wrap.appendChild(input);
  const button=document.createElement('button');button.type='button';button.className='sales-eye-button';button.textContent='👁';button.setAttribute('title','Hiện mật khẩu');button.setAttribute('aria-label','Hiện mật khẩu');button.setAttribute('aria-pressed','false');
  button.addEventListener('click',()=>{const show=input.type==='password';input.type=show?'text':'password';button.setAttribute('aria-label',show?'Ẩn mật khẩu':'Hiện mật khẩu');button.setAttribute('title',show?'Ẩn mật khẩu':'Hiện mật khẩu');button.setAttribute('aria-pressed',String(show));button.textContent=show?'◉':'👁';});wrap.appendChild(button);
 });
});
