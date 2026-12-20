/* Real-data form helpers. Browser confirmations never replace server-side checks. */
document.addEventListener('DOMContentLoaded',()=>{
 document.querySelectorAll('form[data-confirm]').forEach(form=>form.addEventListener('submit',async e=>{
   if(form.dataset.confirmed==='yes')return;
   e.preventDefault();const message=form.dataset.confirm||'Xác nhận thao tác?';
   const ok=window.SalesUI?.confirm?await SalesUI.confirm(message):window.confirm(message);
   if(ok){form.dataset.confirmed='yes';form.requestSubmit();}
 }));
});

// Successful server-side updates appear for 3 seconds then disappear.
document.addEventListener('DOMContentLoaded',()=>{
 document.querySelectorAll('.v61-flash').forEach(el=>setTimeout(()=>{
   el.classList.add('v611-hiding');setTimeout(()=>el.remove(),260);
 },3000));
});
