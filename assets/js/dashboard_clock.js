/* SALES AI – Live date and clock on the Dashboard, timezone Asia/Ho_Chi_Minh. */
(()=>{'use strict';
 const target=document.getElementById('salesDashboardLiveClock');if(!target)return;
 const english=document.documentElement.lang==='en';
 const formatter=new Intl.DateTimeFormat(english?'en-GB':'vi-VN',{
  timeZone:'Asia/Ho_Chi_Minh',weekday:'long',day:'2-digit',month:'2-digit',year:'numeric',
  hour:'2-digit',minute:'2-digit',second:'2-digit',hourCycle:'h23'
 });
 const render=()=>{const now=new Date();target.textContent=formatter.format(now);target.dateTime=now.toISOString();};
 render();const timer=setInterval(render,1000);
 document.addEventListener('visibilitychange',()=>{if(!document.hidden)render()});
 window.addEventListener('pagehide',()=>clearInterval(timer),{once:true});
})();
