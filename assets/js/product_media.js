/* Product barcode: manual/USB scanners work through input; camera uses native BarcodeDetector when available. */
(()=>{'use strict';
const input=document.getElementById('v611Barcode'),open=document.getElementById('v611OpenCamera'),stopButton=document.getElementById('v611StopCamera');
const host=document.getElementById('v611Scanner'),video=document.getElementById('v611ScannerVideo'),status=document.getElementById('v611ScannerStatus');
const file=document.getElementById('v611ProductImage'),preview=document.getElementById('v611ImagePreview'),help=document.getElementById('v611ImageHelp'),placeholder=document.getElementById('v611ImagePlaceholder');
let stream=null,timer=null,detecting=false,previewUrl=null;
const toast=(msg,type='info')=>window.SalesUI?.toast?.(msg,type,3000);
function stop(){if(timer!==null){clearInterval(timer);timer=null}if(stream){stream.getTracks().forEach(track=>track.stop());stream=null}if(video){video.pause();video.srcObject=null}if(host)host.hidden=true;detecting=false;}
open?.addEventListener('click',async()=>{
 if(!('BarcodeDetector' in window)){toast('Trình duyệt chưa hỗ trợ quét mã bằng camera. Hãy nhập mã hoặc dùng máy quét USB.','warning');return;}
 if(!navigator.mediaDevices?.getUserMedia){toast('Camera cần HTTPS hoặc localhost và quyền truy cập camera.','warning');return;}
 stop();host.hidden=false;status.textContent='Đang yêu cầu quyền truy cập camera...';
 try{
  const supported=await BarcodeDetector.getSupportedFormats();const wanted=['ean_13','ean_8','code_128','code_39','upc_a','upc_e','itf'];const formats=wanted.filter(f=>supported.includes(f));
  if(!formats.length)throw new Error('Thiết bị không hỗ trợ định dạng mã vạch phổ biến.');
  const detector=new BarcodeDetector({formats});stream=await navigator.mediaDevices.getUserMedia({video:{facingMode:{ideal:'environment'}},audio:false});video.srcObject=stream;await video.play();status.textContent='Đưa mã vạch vào giữa khung hình để quét.';
  timer=setInterval(async()=>{if(detecting||!stream||video.readyState<2)return;detecting=true;try{const codes=await detector.detect(video);if(codes.length&&codes[0].rawValue){input.value=String(codes[0].rawValue).slice(0,100);input.dispatchEvent(new Event('change',{bubbles:true}));stop();toast('Đã nhận mã vạch.','success');input.focus();}}catch(_){status.textContent='Chưa đọc được mã. Hãy giữ camera ổn định.';}finally{detecting=false;}},300);
 }catch(e){stop();toast('Không mở được camera: '+(e.message||'Thiếu quyền truy cập.'),'warning');}
});
stopButton?.addEventListener('click',stop);window.addEventListener('pagehide',stop);
file?.addEventListener('change',()=>{
 if(previewUrl){URL.revokeObjectURL(previewUrl);previewUrl=null;}
 const selected=file.files?.[0];if(!selected)return;
 if(!['image/jpeg','image/png','image/webp'].includes(selected.type)||selected.size>5*1024*1024){file.value='';toast('Chọn ảnh JPG, PNG hoặc WebP không quá 5 MB.','warning');return;}
 previewUrl=URL.createObjectURL(selected);if(preview){preview.src=previewUrl;preview.hidden=false;}if(placeholder)placeholder.hidden=true;if(help)help.textContent=selected.name;
});
})();
