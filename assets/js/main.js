// assets/js/main.js

document.addEventListener("DOMContentLoaded", function () {

    // Nút thu gọn menu
    const sidebarToggle = document.getElementById("sidebarToggle");

    if (sidebarToggle) {

        sidebarToggle.addEventListener("click", function () {

            // Thêm hoặc bỏ class thu gọn trên body
            if (window.matchMedia("(max-width: 768px)").matches) return;
            document.body.classList.toggle("sidebar-collapsed");

        });

    }

});

// Hiển thị thông báo khi bấm nút dự báo AI
function showDemoMessage() {

    SalesUI.notify(
        "Chức năng dự báo AI sẽ được triển khai ở giai đoạn tiếp theo."
    );

}

// =====================================================
// QUẢN LÝ SẢN PHẨM
// =====================================================

// Mở popup thêm sản phẩm
function openProductModal() {
    const modal = document.getElementById("productModal");

    if (modal) {
        modal.classList.add("show");
    }
}

// Đóng popup
function closeProductModal() {
    const modal = document.getElementById("productModal");

    if (modal) {
        modal.classList.remove("show");
    }
}


// Tìm kiếm và lọc sản phẩm
document.addEventListener("DOMContentLoaded", function () {

    const searchInput = document.getElementById("productSearch");
    const categoryFilter = document.getElementById("categoryFilter");
    const statusFilter = document.getElementById("statusFilter");

    const table = document.getElementById("productsTable");
    const noResults = document.getElementById("noProductsMessage");

    if (!table) {
        return;
    }

    function filterProducts() {

        const keyword = searchInput.value.toLowerCase().trim();
        const category = categoryFilter.value;
        const status = statusFilter.value;

        const rows = table.querySelectorAll("tbody tr");

        let visibleCount = 0;

        rows.forEach(function (row) {

            const text = (row.textContent + " " + (row.dataset.barcode || "")).toLowerCase();

            const rowCategory = row.dataset.category;
            const rowStatus = row.dataset.status;

            const matchKeyword = !keyword || text.includes(keyword);

            const matchCategory =
                category === "" || rowCategory === category;

            const matchStatus =
                status === "" || rowStatus === status;

            const visible =
                matchKeyword && matchCategory && matchStatus;

            row.dataset.salesFilterHidden = visible ? "0" : "1";

            if (visible) {
                visibleCount++;
            }

        });

        if (noResults) noResults.style.display = visibleCount === 0 ? "block" : "none";
        table.dispatchEvent(new Event("sales:filter", { bubbles: true }));

    }

    searchInput.addEventListener("input", filterProducts);
    categoryFilter.addEventListener("change", filterProducts);
    statusFilter.addEventListener("change", filterProducts);

});

// Các form danh mục/sản phẩm được gửi POST tới PHP và lưu MySQL. Không chặn submit ở trình duyệt.
function showProductDemoMessage(){ SalesUI.notify("Chức năng này chưa nằm trong phạm vi cập nhật."); }
async function confirmProductDelete(button){
 const row=button?.closest('tr'); if(!row)return;
 const id=row.dataset.id; if(!id)return;
 const confirmed=await SalesUI.confirm('Bạn có chắc muốn ngừng/xóa sản phẩm này?'); if(!confirmed)return;
 const form=document.createElement('form');form.method='post';form.action='products.php';
 [['csrf',document.querySelector('#productForm input[name=csrf]')?.value||''],['action','delete'],['product_id',id]].forEach(([k,v])=>{const i=document.createElement('input');i.type='hidden';i.name=k;i.value=v;form.append(i)});document.body.append(form);form.submit();
}

// Thông báo demo
function showProductDemoMessage() {

    SalesUI.notify(
        "Chức năng này sẽ được triển khai ở giai đoạn tiếp theo."
    );

}

/* =====================================================
   CATEGORY MANAGEMENT - QUẢN LÝ DANH MỤC
   ===================================================== */

// Mở popup thêm danh mục
function openCategoryModal() {
    const modal = document.getElementById("categoryModal");
    const form = document.getElementById("categoryForm");

    if (!modal || !form) return;

    form.reset();

    document.getElementById("categoryId").value = "";
    document.getElementById("categoryModalTitle").textContent =
        "Thêm danh mục";

    document.getElementById("categoryStatus").value = "1";

    modal.classList.add("show");
}

// Đóng popup thêm / sửa
function closeCategoryModal() {
    const modal = document.getElementById("categoryModal");

    if (modal) {
        modal.classList.remove("show");
    }
}

// Mở popup chỉnh sửa danh mục
function editCategory(button) {
    const row = button.closest("tr");

    if (!row) return;

    document.getElementById("categoryId").value =
        row.dataset.id;

    document.getElementById("categoryName").value =
        row.dataset.name;

    document.getElementById("categoryDescription").value =
        row.dataset.description;

    document.getElementById("categoryStatus").value =
        row.dataset.status;

    document.getElementById("categoryModalTitle").textContent =
        "Chỉnh sửa danh mục";

    document.getElementById("categoryModal").classList.add("show");
}

// Xem chi tiết danh mục
function viewCategory(button) {
    const row = button.closest("tr");

    if (!row) return;

    const id = row.dataset.id;
    const name = row.dataset.name;
    const description = row.dataset.description;
    const status = row.dataset.status;

    document.getElementById("viewCategoryId").textContent =
        "DM" + String(id).padStart(3, "0");

    document.getElementById("viewCategoryName").textContent =
        name;

    document.getElementById("viewCategoryDescription").textContent =
        description || "Chưa có mô tả";

    document.getElementById("viewCategoryStatus").textContent =
        status === "1" ? "Đang hoạt động" : "Ngừng hoạt động";

    document.getElementById("categoryViewModal").classList.add("show");
}

// Đóng popup chi tiết
function closeCategoryViewModal() {
    const modal = document.getElementById("categoryViewModal");

    if (modal) {
        modal.classList.remove("show");
    }
}

// Tìm kiếm và lọc danh mục
document.addEventListener("DOMContentLoaded", function () {

    const searchInput = document.getElementById("categorySearch");
    const statusFilter = document.getElementById("categoryStatusFilter");
    const table = document.getElementById("categoriesTable");
    const noResults = document.getElementById("noCategoriesMessage");
    const resultCount = document.getElementById("categoryResultCount");

    if (!searchInput || !statusFilter || !table) return;

    function filterCategories() {

        const keyword = searchInput.value.toLowerCase().trim();
        const selectedStatus = statusFilter.value;

        const rows = table.querySelectorAll("tbody tr");

        let visibleCount = 0;

        rows.forEach(function (row) {

            const rowText = row.textContent.toLowerCase();
            const rowStatus = row.dataset.status;

            const matchKeyword = rowText.includes(keyword);

            const matchStatus =
                selectedStatus === "" || rowStatus === selectedStatus;

            const visible = matchKeyword && matchStatus;

            row.style.display = visible ? "" : "none";

            if (visible) {
                visibleCount++;
            }
        });

        noResults.style.display =
            visibleCount === 0 ? "block" : "none";

        resultCount.textContent =
            "Hiển thị " + visibleCount + " danh mục";
    }

    searchInput.addEventListener("input", filterCategories);
    statusFilter.addEventListener("change", filterCategories);
});

// Form danh mục gửi POST trực tiếp tới categories.php để lưu MySQL.
// Xác nhận xóa danh mục; máy chủ sẽ từ chối nếu danh mục còn sản phẩm.
async function deleteCategoryDemo(button) {
 const row=button?.closest('tr');if(!row)return;
 const confirmed=await SalesUI.confirm('Xóa danh mục "'+(row.dataset.name||'')+'"?');if(!confirmed)return;
 const form=document.createElement('form');form.method='post';form.action='categories.php';
 [['csrf',document.querySelector('#categoryForm input[name=csrf]')?.value||''],['action','delete'],['category_id',row.dataset.id||'']].forEach(([k,v])=>{const i=document.createElement('input');i.type='hidden';i.name=k;i.value=v;form.append(i)});document.body.append(form);form.submit();
}




/* SALES AI shared UX toolkit */
(function(){
'use strict';
function toast(message,type='info',duration=4500){
 let region=document.getElementById('salesToastRegion');
 if(!region){region=document.createElement('div');region.id='salesToastRegion';region.className='sales-toast-region';region.setAttribute('aria-live','polite');region.setAttribute('aria-atomic','false');document.body.appendChild(region)}
 const item=document.createElement('div');item.className='sales-toast '+(['success','error','warning'].includes(type)?type:'info');item.setAttribute('role',type==='error'?'alert':'status');
 const label=document.createElement('span');label.textContent=window.SalesI18n?.translate?.(message)??String(message);
 const close=document.createElement('button');close.type='button';close.textContent='×';close.setAttribute('aria-label','Đóng thông báo');close.addEventListener('click',()=>item.remove());
 item.append(label,close);region.appendChild(item);
 while(region.children.length>4)region.firstElementChild.remove();
 if(duration>0){let timer=setTimeout(()=>item.remove(),duration);item.addEventListener('mouseenter',()=>clearTimeout(timer));item.addEventListener('mouseleave',()=>{timer=setTimeout(()=>item.remove(),2000)})}
 return item;
}
let loadingCount=0;
function loading(show=true,message='Đang xử lý...'){
 let el=document.getElementById('salesGlobalLoading');
 if(!show){loadingCount=Math.max(0,loadingCount-1);if(!loadingCount&&el)el.remove();return}
 loadingCount++;
 if(!el){el=document.createElement('div');el.id='salesGlobalLoading';el.className='sales-loading';el.setAttribute('role','status');el.setAttribute('aria-live','polite');el.innerHTML='<div class="sales-loading-box"><div class="sales-spinner" aria-hidden="true"></div><span></span></div>';document.body.appendChild(el)}
 el.querySelector('span').textContent=window.SalesI18n?.translate?.(message)??String(message);
}
async function withLoading(task,message='Đang xử lý...'){
 loading(true,message);
 try{return await task()}catch(error){toast(error?.message||'Đã xảy ra lỗi. Vui lòng thử lại.','error');throw error}
 finally{loading(false)}
}
function confirmDialog(message,options={}){return new Promise(resolve=>{
 const lockDialog=document.getElementById('salesIdleDialog');
 const lockWasOpen=Boolean(lockDialog?.open);
 // Dialog khóa dùng top layer của trình duyệt, nên phải đóng tạm để hộp xác nhận nhận được thao tác.
 if(lockWasOpen)lockDialog.close();
 const overlay=document.createElement('div');overlay.className='sales-confirm-overlay';
 const card=document.createElement('div');card.className='sales-confirm-card';card.setAttribute('role','dialog');card.setAttribute('aria-modal','true');
 const title=document.createElement('h3');title.id='salesConfirmTitle-'+Date.now();title.textContent=window.SalesI18n?.translate?.(options.title||'Xác nhận thao tác')??(options.title||'Xác nhận thao tác');card.setAttribute('aria-labelledby',title.id);
 const msg=document.createElement('p');msg.textContent=window.SalesI18n?.translate?.(message)??String(message);msg.style.whiteSpace='pre-line';const actions=document.createElement('div');actions.className='sales-confirm-actions';
 const cancel=document.createElement('button');cancel.type='button';cancel.textContent=options.cancelText||(window.SalesI18n?.translate?.('Hủy')??'Hủy');
 const ok=document.createElement('button');ok.type='button';ok.className=options.danger?'primary danger':'primary';ok.textContent=options.confirmText||(window.SalesI18n?.translate?.('Xác nhận')??'Xác nhận');
 const previous=document.activeElement;let settled=false;
 function restoreLock(){if(lockWasOpen&&lockDialog?.isConnected&&!lockDialog.open){lockDialog.showModal();lockDialog.querySelector('input[name="pin"]')?.focus();return true}return false}
 function finish(value){if(settled)return;settled=true;overlay.remove();document.removeEventListener('keydown',onKey,true);if(!value&&!restoreLock()&&previous&&previous.isConnected&&previous.focus)previous.focus();resolve(value)}
 function onKey(e){if(e.key==='Tab'){const focusable=[cancel,ok];const current=focusable.indexOf(document.activeElement);if(current!==-1){e.preventDefault();focusable[(current+(e.shiftKey?-1:1)+2)%2].focus()}}}
 cancel.onclick=()=>finish(false);ok.onclick=()=>finish(true);
 actions.append(cancel,ok);card.append(title,msg,actions);overlay.appendChild(card);document.body.appendChild(overlay);document.addEventListener('keydown',onKey,true);cancel.focus();
})}
function notify(message,type){const m=String(message);const inferred=/không|lỗi|vượt|thiếu|chưa|không hợp lệ|vui lòng|phải|trùng|tồn tại/i.test(m)?'warning':/đã |thành công|hoàn tất/i.test(m)?'success':'info';return toast(m,type||inferred,5200)}
function empty(container,message='Chưa có dữ liệu phù hợp.',hint='Thử thay đổi bộ lọc hoặc thêm dữ liệu mới.'){
 const host=typeof container==='string'?document.querySelector(container):container;if(!host)return;
 const target=host.tagName==='TABLE'?host.tBodies[0]:host;
 if(!target)return;
 const row=document.createElement('tr');row.className='sales-empty-row';const cell=document.createElement('td');cell.colSpan=host.tagName==='TABLE'?Math.max(1,host.tHead?.rows[0]?.cells.length||1):Math.max(1,host.closest('table')?.tHead?.rows[0]?.cells.length||1);
 const title=document.createElement('strong');title.textContent=message;const p=document.createElement('p');p.textContent=hint;cell.append(title,p);row.appendChild(cell);target.appendChild(row)
}
function paginate(table,options={}){
 const el=typeof table==='string'?document.querySelector(table):table;
 if(!el||!el.tBodies.length)return()=>{};
 if(el.__salesPagination)return el.__salesPagination.destroy;
 const tbody=el.tBodies[0];let size=Number(options.pageSize)||10,page=1,scheduled=false,disposed=false;
 const storageKey='sales-page:'+location.pathname+':'+(el.id||'table');
 try{const saved=Number(sessionStorage.getItem(storageKey));if(Number.isInteger(saved)&&saved>0)page=saved;}catch(e){}
 const bar=document.createElement('nav');bar.className='sales-pagination';bar.setAttribute('aria-label','Phân trang bảng dữ liệu');el.insertAdjacentElement('afterend',bar);
 const isFiltered=r=>r.dataset.salesFilterHidden==='1'||(r.hidden && r.dataset.salesPageHidden!=='1')||r.style.display==='none'||r.classList.contains('d-none')||r.classList.contains('hidden')||r.getAttribute('aria-hidden')==='true';
 const isRow=n=>n&&n.nodeType===1&&n.matches&&n.matches('tr');
 function rows(){return [...tbody.rows].filter(r=>!r.classList.contains('sales-empty-row'))}
 function draw(reset=false){
  if(disposed)return;if(reset)page=1;
  const all=rows(),eligible=all.filter(r=>!isFiltered(r)),pages=Math.max(1,Math.ceil(eligible.length/size));page=Math.max(1,Math.min(page,pages));
  try{sessionStorage.setItem(storageKey,String(page));}catch(e){}
  all.forEach(r=>{const hide=isFiltered(r)||eligible.indexOf(r)<(page-1)*size||eligible.indexOf(r)>=page*size;r.hidden=hide;r.dataset.salesPageHidden=hide?'1':'0'});
  const placeholder=tbody.querySelector('.sales-empty-row');
  if(!eligible.length){
   const names={products:'sản phẩm',customers:'khách hàng',suppliers:'nhà cung cấp',sales:'đơn hàng',purchases:'phiếu nhập',inventory:'tồn kho',forecasts:'dữ liệu dự báo',users:'tài khoản',purchase_recommendations:'sản phẩm'};
   const kind=names[location.pathname.split('/').pop().replace('.php','')]||'dữ liệu';
   if(!placeholder){empty(el,all.length?'Không tìm thấy '+kind+' phù hợp':'Chưa có '+kind,all.length?'Thử xóa từ khóa hoặc thay đổi bộ lọc.':'Hãy thêm dữ liệu để bắt đầu.')}else{const strong=placeholder.querySelector('strong'),hint=placeholder.querySelector('p');if(strong)strong.textContent=all.length?'Không tìm thấy '+kind+' phù hợp':'Chưa có '+kind;if(hint)hint.textContent=all.length?'Thử xóa từ khóa hoặc thay đổi bộ lọc.':'Hãy thêm dữ liệu để bắt đầu.'}
  }else if(placeholder)placeholder.remove();
  bar.replaceChildren();bar.hidden=eligible.length<=size;
  if(bar.hidden)return;
  const info=document.createElement('span');info.textContent=`${eligible.length} dòng • Trang ${page}/${pages}`;info.setAttribute('aria-live','polite');bar.append(info);
  const button=(label,disabled,fn,current)=>{const b=document.createElement('button');b.type='button';b.textContent=label;b.disabled=disabled;if(current)b.className='current-page';b.addEventListener('click',fn);bar.append(b)};
  button('‹',page<=1,()=>{page--;draw()});
  const nums=[];if(pages<=7){for(let i=1;i<=pages;i++)nums.push(i);}else{nums.push(1);const from=Math.max(2,page-1),to=Math.min(pages-1,page+1);if(from>2)nums.push('…');for(let i=from;i<=to;i++)nums.push(i);if(to<pages-1)nums.push('…');nums.push(pages);}
  nums.forEach(n=>{if(n==='…'){const s=document.createElement('span');s.textContent='…';s.setAttribute('aria-hidden','true');bar.append(s);return;}button(String(n),n===page,()=>{page=n;draw()},n===page);});
  button('›',page>=pages,()=>{page++;draw()});
  const selector=document.createElement('select');selector.setAttribute('aria-label','Số dòng mỗi trang');[10,20,50].forEach(n=>selector.add(new Option(n+' dòng',String(n))));selector.value=String(size);selector.onchange=()=>{size=Number(selector.value);draw(true)};bar.append(selector);
 }
 function refresh(reset=true){if(scheduled||disposed)return;scheduled=true;requestAnimationFrame(()=>{scheduled=false;draw(reset)})}
 const observer=new MutationObserver(changes=>{
  const rowChange=changes.some(m=>m.type==='childList'&&[...m.addedNodes,...m.removedNodes].some(n=>isRow(n)||(n.querySelector&&n.querySelector('tr'))));
  const filterAttr=changes.some(m=>m.attributeName==='style'||m.attributeName==='class'||m.attributeName==='data-sales-filter-hidden'||m.attributeName==='aria-hidden');
  if(rowChange)refresh(true);else if(filterAttr)refresh(false);
 });
 observer.observe(tbody,{subtree:true,childList:true,attributes:true,attributeFilter:['style','class','data-sales-filter-hidden','aria-hidden']});
 const filterEvents=['input','change','sales:filter','sales:table-updated'];
 const onFilter=e=>{
  if(e.target instanceof Element&&tbody.contains(e.target)&&e.type!=='sales:filter'&&e.type!=='sales:table-updated')return;
  refresh(e.type==='sales:filter'||e.type==='sales:table-updated'||e.type==='change'||(e.target instanceof Element&&!tbody.contains(e.target)));
 };
 filterEvents.forEach(name=>document.addEventListener(name,onFilter));
 const api={refresh, destroy(){disposed=true;observer.disconnect();filterEvents.forEach(name=>document.removeEventListener(name,onFilter));bar.remove();rows().forEach(r=>{if(r.dataset.salesPageHidden==='1')r.hidden=false;delete r.dataset.salesPageHidden});delete el.__salesPagination}};
 el.__salesPagination=api;draw();return api.destroy;
}
function bindLogoutConfirm(){
 document.addEventListener('submit',async function(e){
  const form=e.target;
  if(!(form instanceof HTMLFormElement))return;
  const action=(form.getAttribute('action')||form.action||'').split('?')[0];
  if(!/logout\.php$/i.test(action))return;
  if(form.dataset.salesLogoutConfirmed==='1'||form.dataset.salesLogoutConfirm==='skip')return;
  e.preventDefault();
  e.stopImmediatePropagation();
  const ok=await confirmDialog('Bạn có chắc chắn muốn đăng xuất khỏi hệ thống không?',{title:'Xác nhận đăng xuất',cancelText:'Ở lại',confirmText:'Đăng xuất',danger:true});
  if(!ok)return;
  form.dataset.salesLogoutConfirmed='1';
  HTMLFormElement.prototype.submit.call(form);
 },true);
 document.addEventListener('click',async function(e){
  const link=e.target instanceof Element?e.target.closest('a[href]'):null;
  if(!link)return;
  const href=link.getAttribute('href')||'';
  if(!/logout\.php(?:$|[?#])/i.test(href.split('/').pop()||href))return;
  if(link.dataset.salesLogoutConfirm==='skip')return;
  e.preventDefault();
  const ok=await confirmDialog('Bạn có chắc chắn muốn đăng xuất khỏi hệ thống không?',{title:'Xác nhận đăng xuất',cancelText:'Ở lại',confirmText:'Đăng xuất',danger:true});
  if(!ok)return;
  const csrf=document.querySelector('meta[name="sales-csrf"]')?.content||'';
  const form=document.createElement('form');form.method='post';form.action=href.split('?')[0];form.dataset.salesLogoutConfirmed='1';
  const token=document.createElement('input');token.type='hidden';token.name='csrf';token.value=csrf;form.append(token);
  document.body.append(form);HTMLFormElement.prototype.submit.call(form);
 },true);
}
window.SalesUI={toast,notify,loading,withLoading,confirm:confirmDialog,empty,paginate};
bindLogoutConfirm();
document.addEventListener('DOMContentLoaded',()=>{
 const toggle=document.getElementById('sidebarToggle'),backdrop=document.getElementById('salesSidebarBackdrop');
 const mobile=()=>window.matchMedia('(max-width: 768px)').matches;
 function closeNav(){document.body.classList.remove('sales-mobile-nav-open');if(backdrop)backdrop.hidden=true;if(toggle)toggle.setAttribute('aria-expanded','false')}
 if(toggle){toggle.setAttribute('aria-expanded','false');toggle.addEventListener('click',()=>{if(!mobile())return;const open=document.body.classList.toggle('sales-mobile-nav-open');if(backdrop)backdrop.hidden=!open;toggle.setAttribute('aria-expanded',String(open));document.body.classList.remove('sidebar-collapsed')})}
 if(backdrop)backdrop.addEventListener('click',closeNav);
 window.addEventListener('resize',()=>{if(!mobile())closeNav()});
 document.addEventListener('keydown',e=>{if(e.key==='Escape')closeNav()});
 // Notifications are loaded from api/notifications.php, not a static demo toast.
 // Phân trang tự động cho bảng dữ liệu chính; không can thiệp dữ liệu nghiệp vụ.
 document.querySelectorAll('table').forEach(table=>{if(table.tBodies.length && !table.closest('.sales-confirm-overlay') && !table.hasAttribute('data-no-pagination'))paginate(table)});
 const search=document.getElementById('globalSearchForm');if(search)search.addEventListener('submit',e=>{e.preventDefault();const q=document.getElementById('globalSearchInput').value.trim().toLocaleLowerCase('vi');const pages=[['sản phẩm','products.php'],['danh mục','categories.php'],['khách hàng','customers.php'],['nhà cung cấp','suppliers.php'],['bán hàng','sales.php'],['nhập hàng','purchases.php'],['kho','inventory.php'],['dự báo','forecasts.php'],['báo cáo','reports.php'],['người dùng','users.php'],['cài đặt','settings.php'],['tổng quan','dashboard.php'],['trợ giúp','help_center.php'],['a&q','help_center.php'],['help','help_center.php']];const englishAliases={'products.php':['products','product'],'categories.php':['categories','category'],'customers.php':['customers','customer'],'suppliers.php':['suppliers','supplier'],'sales.php':['sales','checkout','invoices'],'purchases.php':['purchases','purchase'],'inventory.php':['inventory','stock'],'forecasts.php':['forecast','ai'],'reports.php':['reports','report'],'users.php':['users','accounts'],'settings.php':['settings','appearance'],'dashboard.php':['dashboard','overview'],'help_center.php':['help','faq','help center']};const match=pages.find(([name,url])=>name.includes(q)||q.includes(name)||englishAliases[url]?.some(alias=>alias.includes(q)||q.includes(alias)));if(q&&match){const base=document.querySelector('meta[name="sales-base"]')?.content||'';location.href=base+match[1];}else toast('Không tìm thấy trang phù hợp. Hãy tìm theo tên chức năng.','warning')});
});

/* Bước 4: xác thực biểu mẫu và bảo vệ dữ liệu chưa lưu.
   Không can thiệp vào thao tác lưu nghiệp vụ hoặc tự nhận dữ liệu đã được ghi MySQL. */
(function setupFormUX(){
 const forms=[...document.querySelectorAll('form')].filter(f=>!f.id?.includes('Search') && !f.closest('.topbar-search') && !f.hasAttribute('data-no-form-ux'));
 const dirty=new WeakMap();
 const fieldSelector='input:not([type=hidden]):not([type=submit]):not([type=button]),select,textarea';
 function fields(form){return [...form.querySelectorAll(fieldSelector)].filter(el=>!el.disabled)}
 function snapshot(form){return fields(form).map(el=>el.type==='checkbox'||el.type==='radio'?el.checked:el.value).join('\u001f')}
 function baseline(form){dirty.set(form,snapshot(form))}
 function isDirty(form){return dirty.has(form)&&dirty.get(form)!==snapshot(form)}
 function feedback(el){
  let box=el.nextElementSibling;
  if(!box||!box.classList.contains('sales-field-error')){
   box=document.createElement('small');box.className='sales-field-error';box.id='sales-field-error-'+Math.random().toString(36).slice(2);
   el.insertAdjacentElement('afterend',box);
  }
  return box;
 }
 function validate(el){
  if(!el.willValidate)return true;
  const val=el.value?.trim?.()||'';
  // Never mutate input values during validation (especially passwords).
  const ok=el.checkValidity();
  const box=feedback(el);
  box.textContent=ok?'':el.validity.valueMissing?'Vui lòng nhập thông tin bắt buộc.':el.validity.typeMismatch?'Thông tin không đúng định dạng.':el.validity.patternMismatch?'Thông tin chưa đúng định dạng yêu cầu.':el.validity.rangeUnderflow?'Giá trị nhỏ hơn mức cho phép.':el.validity.rangeOverflow?'Giá trị vượt mức cho phép.':el.validity.stepMismatch?'Giá trị chưa đúng bước cho phép.':el.validity.tooShort?'Thông tin quá ngắn.':el.validity.tooLong?'Thông tin quá dài.':el.validationMessage||'Vui lòng kiểm tra lại thông tin.';
  el.classList.toggle('sales-input-invalid',!ok);
  el.setAttribute('aria-invalid',String(!ok));
  if(!ok)el.setAttribute('aria-describedby',box.id);else if(el.getAttribute('aria-describedby')===box.id)el.removeAttribute('aria-describedby');
  return ok;
 }
 forms.forEach(form=>{
  // Keep native constraints, but render errors inline instead of native browser popups.
  form.noValidate=true;
  baseline(form);
  form.addEventListener('invalid',e=>{e.preventDefault();validate(e.target)},true);
  form.addEventListener('input',e=>{if(e.target.matches(fieldSelector))validate(e.target)});
  form.addEventListener('change',e=>{if(e.target.matches(fieldSelector))validate(e.target)});
  form.addEventListener('reset',()=>queueMicrotask(()=>{baseline(form);fields(form).forEach(el=>{el.classList.remove('sales-input-invalid');const b=el.nextElementSibling;if(b?.classList.contains('sales-field-error'))b.textContent=''})}));
  form.addEventListener('submit',e=>{
   const invalid=fields(form).filter(el=>!validate(el));
   if(invalid.length){e.preventDefault();e.stopImmediatePropagation();invalid[0].focus();window.SalesUI?.toast?.('Vui lòng kiểm tra các trường được đánh dấu.','warning');return}
   // Submit is not necessarily persistence: suppress unload prompt only for actual navigation.
   if(!e.defaultPrevented&&!form.hasAttribute('data-keep-dirty'))dirty.delete(form);
  },true);
 });
 window.addEventListener('beforeunload',e=>{
  if(forms.some(isDirty)){e.preventDefault();e.returnValue='';}
 });
 // Existing demo scripts often fill modal forms programmatically: update baseline on opening a clean form.
 document.addEventListener('click',e=>{
  const opener=e.target.closest('button,[role=button]');if(!opener)return;
  const text=(opener.textContent||'').trim().toLowerCase();
  if(/^(thêm|tạo|sửa|chỉnh sửa|cập nhật)\b/.test(text)){
   setTimeout(()=>forms.forEach(f=>{if(f.closest('.modal.show,.modal.active,[role=dialog]:not([hidden])'))baseline(f)}),0);
  }
 });
 window.SalesUI.validateForm=form=>{const invalid=fields(form).filter(el=>!validate(el));if(invalid.length)invalid[0].focus();return invalid.length===0};
 window.SalesUI.markFormSaved=form=>baseline(form);
})();

})();

/* Bước 5: điều hướng bàn phím và hỗ trợ popup, không thay đổi nghiệp vụ. */
document.addEventListener('DOMContentLoaded', () => {
 const sidebar=document.getElementById('sidebar');
 const toggle=document.getElementById('sidebarToggle');
 const backdrop=document.getElementById('salesSidebarBackdrop');
 const mobile=()=>window.matchMedia('(max-width: 768px)').matches;
 if(toggle&&sidebar){
  toggle.setAttribute('aria-controls','sidebar');
  toggle.setAttribute('aria-label','Mở hoặc đóng menu điều hướng');
  sidebar.setAttribute('tabindex','-1');
  toggle.addEventListener('click',()=>{if(mobile()&&document.body.classList.contains('sales-mobile-nav-open'))sidebar.querySelector('a[href]')?.focus();});
  const observer=new MutationObserver(()=>{
   const open=mobile()&&document.body.classList.contains('sales-mobile-nav-open');
   sidebar.setAttribute('aria-hidden',String(mobile()&&!open));
   if('inert' in sidebar)sidebar.inert=mobile()&&!open;
   if(backdrop)backdrop.setAttribute('aria-hidden','true');
  });
  observer.observe(document.body,{attributes:true,attributeFilter:['class']});
  window.addEventListener('resize',()=>{sidebar.removeAttribute('aria-hidden');if('inert' in sidebar)sidebar.inert=false;requestAnimationFrame(()=>{const open=mobile()&&document.body.classList.contains('sales-mobile-nav-open');sidebar.setAttribute('aria-hidden',String(mobile()&&!open));if('inert' in sidebar)sidebar.inert=mobile()&&!open;});});
  const open=mobile()&&document.body.classList.contains('sales-mobile-nav-open');sidebar.setAttribute('aria-hidden',String(mobile()&&!open));if('inert' in sidebar)sidebar.inert=mobile()&&!open;
  document.addEventListener('keydown',e=>{
   if(!mobile()||!document.body.classList.contains('sales-mobile-nav-open'))return;
   if(e.key==='Escape'){e.preventDefault();document.body.classList.remove('sales-mobile-nav-open');if(backdrop)backdrop.hidden=true;toggle.setAttribute('aria-expanded','false');toggle.focus();}
   if(e.key==='Tab'){
    const nodes=[...sidebar.querySelectorAll('a[href],button:not([disabled]),[tabindex="0"]')].filter(x=>x.getClientRects().length);
    if(!nodes.length)return;
    const first=nodes[0],last=nodes[nodes.length-1];
    if(e.shiftKey&&document.activeElement===first){e.preventDefault();last.focus()}
    else if(!e.shiftKey&&document.activeElement===last){e.preventDefault();first.focus()}
   }
  },true);
 }
 // Popup hiện có dùng class .modal-overlay và .modal; thêm focus trap và nhãn khi mở.
 const activeModals=new WeakMap();
 const candidates='.modal-overlay.show, .modal-overlay.active, .modal.show, .modal.active';
 function updateModals(){
  document.querySelectorAll(candidates).forEach(el=>{
   const dialog=el.classList.contains('modal-overlay')?(el.querySelector('.modal')||el):el;
   if(activeModals.has(dialog))return;
   const prev=document.activeElement;
   dialog.setAttribute('role','dialog');dialog.setAttribute('aria-modal','true');
   const heading=dialog.querySelector('.modal-header h3,.modal-header h2,h2,h3');
   if(heading){if(!heading.id)heading.id='sales-modal-heading-'+Math.random().toString(36).slice(2);dialog.setAttribute('aria-labelledby',heading.id)}
   if(!dialog.hasAttribute('tabindex'))dialog.tabIndex=-1;
   activeModals.set(dialog,{prev});
   requestAnimationFrame(()=>{if(dialog.matches('.show,.active')||el.matches('.show,.active'))(dialog.querySelector('input:not([type=hidden]),select,textarea,button')||dialog).focus()});
  });
  for(const dialog of document.querySelectorAll('[data-sales-modal-open="1"]')){
   if(dialog.matches(candidates)||dialog.closest(candidates))continue;
   dialog.removeAttribute('data-sales-modal-open');
  }
 }
 const mo=new MutationObserver(updateModals);mo.observe(document.body,{subtree:true,attributes:true,attributeFilter:['class','style','hidden'],childList:true});updateModals();
 document.addEventListener('keydown',e=>{
  if(e.key!=='Tab')return;
  const dialogs=[...document.querySelectorAll(candidates)];const container=dialogs[dialogs.length-1];if(!container)return;
  const dialog=container.classList.contains('modal-overlay')?(container.querySelector('.modal')||container):container;
  const nodes=[...dialog.querySelectorAll('a[href],button:not([disabled]),input:not([disabled]):not([type=hidden]),select:not([disabled]),textarea:not([disabled]),[tabindex]:not([tabindex="-1"])')].filter(x=>x.getClientRects().length);
  if(!nodes.length){e.preventDefault();dialog.focus();return}
  if(e.shiftKey&&(document.activeElement===nodes[0]||!dialog.contains(document.activeElement))){e.preventDefault();nodes[nodes.length-1].focus()}
  else if(!e.shiftKey&&(document.activeElement===nodes[nodes.length-1]||!dialog.contains(document.activeElement))){e.preventDefault();nodes[0].focus()}
 },true);
});

/* Appearance preferences are per user, stored on this device only. */
(function(){
 function apply(){
  const id=document.querySelector('[data-sales-user]')?.getAttribute('data-sales-user')||'guest';
  const key='sales_ai_appearance_'+id;
  let p={};try{p=JSON.parse(localStorage.getItem(key)||'{}')||{}}catch(e){}
  const mode=p.theme||'light';
  const theme=mode==='system'?(matchMedia('(prefers-color-scheme: dark)').matches?'dark':'light'):mode;
  document.body.dataset.salesTheme=theme;
  document.body.dataset.salesAccent=p.accent||'blue';
  const allowedFonts=['small','compact','normal','large','xlarge','xxlarge','huge'];document.body.dataset.salesFont=allowedFonts.includes(p.font)?p.font:'normal';
  const els={theme:document.getElementById('salesTheme'),accent:document.getElementById('salesAccent'),font:document.getElementById('salesFont')};
  Object.keys(els).forEach(k=>{if(els[k]){els[k].value=p[k]||({theme:'light',accent:'blue',font:'normal'}[k]);if(!els[k].dataset.bound){els[k].dataset.bound='1';els[k].addEventListener('change',()=>{p[k]=els[k].value;localStorage.setItem(key,JSON.stringify(p));apply();});}}});
  const reset=document.getElementById('salesResetAppearance');if(reset&&!reset.dataset.bound){reset.dataset.bound='1';reset.addEventListener('click',()=>{localStorage.removeItem(key);apply();});}
 }
 if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',apply);else apply();
})();

/* Keep page at top on fresh navigation / reload unless an explicit anchor is requested. */
if('scrollRestoration' in history)history.scrollRestoration='manual';
window.addEventListener('pageshow',()=>{if(!location.hash)requestAnimationFrame(()=>scrollTo({top:0,behavior:'instant'}));});
