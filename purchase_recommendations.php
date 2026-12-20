<?php
declare(strict_types=1);
require_once __DIR__.'/includes/permissions.php';
require_once __DIR__.'/includes/product_images.php';
require_once __DIR__.'/includes/ai_forecast.php';
require_roles(['store_admin','manager']);
$store=sales_store_id();
$pdo=sales_db();
$q=$pdo->prepare('SELECT product_id,product_name,barcode,stock_quantity,min_stock,cost_price,unit,created_at,image_path FROM products WHERE store_id=? AND status=1 ORDER BY product_name');
$q->execute([$store]);
$products=$q->fetchAll();
$q=$pdo->prepare("SELECT d.product_id,SUM(CASE WHEN po.purchase_status='pending' THEN d.quantity ELSE 0 END) pending,MAX(CASE WHEN po.purchase_status='received' THEN po.purchase_date END) last_received FROM purchase_order_details d JOIN purchase_orders po ON po.store_id=d.store_id AND po.purchase_id=d.purchase_id WHERE po.store_id=? GROUP BY d.product_id");
$q->execute([$store]);$purchases=[];foreach($q as $row)$purchases[(int)$row['product_id']]=$row;
$q=$pdo->prepare('SELECT supplier_id,supplier_name FROM suppliers WHERE store_id=? AND status=1 ORDER BY supplier_name');$q->execute([$store]);$suppliers=$q->fetchAll();
$today=new DateTimeImmutable('today',new DateTimeZone('Asia/Ho_Chi_Minh'));
$rows=[];
$mlq=$pdo->prepare("SELECT period_start,predicted_quantity,evaluation_metric FROM forecasts WHERE store_id=? AND product_id=? AND forecast_date=? AND model_name='RandomForestRegressor' AND period_start>=? ORDER BY period_start LIMIT 30");
foreach($products as $p){
    $series=ai_daily_series($pdo,$store,(int)$p['product_id']);
    // Days before the product existed are not evidence of zero demand.
    $history=[];foreach($series['dates'] as $i=>$date)if($date>=substr((string)$p['created_at'],0,10))$history[]=$series['history'][$i];
    $pending=(int)($purchases[(int)$p['product_id']]['pending']??0);
    $stock=(int)$p['stock_quantity'];$min=(int)$p['min_stock'];
    $enough=count($history)>=35 && array_sum($history)>0;
    $r=['product'=>$p,'pending'=>$pending,'last_received'=>$purchases[(int)$p['product_id']]['last_received']??null,'forecast'=>null,'qty'=>null,'priority'=>'Chưa đủ dữ liệu','when'=>'Chưa xác định','reason'=>'Chưa đủ dữ liệu bán hàng để ước tính nhu cầu. Cần có ít nhất 35 ngày lịch sử kể từ ngày tạo sản phẩm và phát sinh bán hàng hoàn tất, đã thanh toán.'];
    if($enough){
        $best=ai_baseline_best($history,7,'auto');
        // Match the forecast endpoint's same-day, lower-MAE ML selection.
        $mlq->execute([$store,(int)$p['product_id'],$series['forecast_date'],$series['forecast_date']]);$ml=$mlq->fetchAll();
        if(count($ml)>=7 && $ml[0]['evaluation_metric']!==null && (float)$ml[0]['evaluation_metric']<$best['mae']){
            $valid=true;foreach(array_slice($ml,0,7) as $i=>$v)if($v['period_start']!==$today->modify('+'.$i.' days')->format('Y-m-d'))$valid=false;
            if($valid){$best['model']='RandomForestRegressor';$best['mae']=(float)$ml[0]['evaluation_metric'];$best['daily']=array_column(array_slice($ml,0,7),'predicted_quantity');}
        }
        $demand=array_sum($best['daily']);$qty=max(0,(int)ceil($demand+$min-$stock-$pending));
        $avg=$demand/7;$coverage=$avg>0?$stock/$avg:null;
        $priority=$stock<=0?'Khẩn cấp':($coverage!==null && $coverage<=3?'Cao':($qty>0?'Trung bình':'Thấp'));
        $week=array_sum(array_slice($history,-7));$previous=array_sum(array_slice($history,-14,7));$month=array_sum(array_slice($history,-30));
        $trend=$week>$previous?'tăng':($week<$previous?'giảm':'không đổi');
        $r['forecast']=round($demand,2);$r['qty']=$qty;$r['priority']=$priority;
        $r['when']=$qty>0?($coverage!==null && $coverage<=3?'Xem xét nhập ngay':'Lập kế hoạch trong 7 ngày'):'Chưa cần nhập theo tính toán';
        $r['reason']='Trong 7 ngày gần đây đã bán '.round($week,2).' '.(string)$p['unit'].', '.($trend==='không đổi'?'tương đương':$trend.' hơn').' 7 ngày trước ('.round($previous,2).' '.(string)$p['unit'].'). Dự kiến 7 ngày tới cần khoảng '.round($demand,2).' '.(string)$p['unit'].'. Sau khi tính tồn tối thiểu '.$min.' '.(string)$p['unit'].', tồn hiện tại '.$stock.' và '.$pending.' '.(string)$p['unit'].' đang chờ nhận, hệ thống đề xuất nhập '.(int)$qty.' '.(string)$p['unit'].'.';
    }
    $rows[]=$r;
}
usort($rows, static function (array $a, array $b): int {
    $aRec = ($a['qty'] !== null && (int)$a['qty'] > 0) ? 0 : 1;
    $bRec = ($b['qty'] !== null && (int)$b['qty'] > 0) ? 0 : 1;
    if ($aRec !== $bRec) {
        return $aRec <=> $bRec;
    }
    $rank = ['Khẩn cấp' => 0, 'Cao' => 1, 'Trung bình' => 2, 'Thấp' => 3];
    $ap = $rank[$a['priority']] ?? 4;
    $bp = $rank[$b['priority']] ?? 4;
    if ($ap !== $bp) {
        return $ap <=> $bp;
    }
    $qtyCmp = (int)($b['qty'] ?? 0) <=> (int)($a['qty'] ?? 0);
    if ($qtyCmp !== 0) {
        return $qtyCmp;
    }
    return strcasecmp((string)$a['product']['product_name'], (string)$b['product']['product_name']);
});
function rec_h($v): string{return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
function rec_money($v): string{
    if($v===null||$v===''||!is_numeric($v)) return '';
    return sales_format_money($v);
}
?>
<!doctype html><html lang="<?=sales_locale()?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?=ui('Đề xuất nhập hàng','Replenishment recommendations')?> | SALES AI</title><link rel="stylesheet" href="assets/css/style.css"><link rel="stylesheet" href="assets/css/session_extras.css?v=avatar-fix-1"><style>
.purchase-rec-page {max-width: 100%; margin: 0 auto; min-width: 0;}
.purchase-rec-page .purchase-rec-heading {margin-bottom: 24px;}
.purchase-rec-page .purchase-rec-heading h2 {margin-bottom: 8px;}
.purchase-rec-page .purchase-rec-heading p {color: #64748b; line-height: 1.6;}
.purchase-rec-page .purchase-rec-panel {background: #fff; border: 1px solid #e2e8f0; border-radius: 16px; padding: 20px; margin: 20px 0; box-shadow: 0 4px 18px rgba(15,23,42,.04); min-width: 0; overflow: hidden;}
.purchase-rec-page .purchase-rec-panel h3 {margin: 0 0 8px;}
.purchase-rec-page .purchase-rec-intro {color: #64748b; line-height: 1.6; margin: 0 0 16px;}
.purchase-rec-page .purchase-rec-scroll {overflow-x: auto; max-width: 100%;}
.purchase-rec-page .purchase-rec-table {width: 100%; border-collapse: collapse; table-layout: fixed;}
.purchase-rec-page .purchase-rec-table th, .purchase-rec-page .purchase-rec-table td {vertical-align: top; padding: 10px 8px; border-bottom: 1px solid #e2e8f0; overflow-wrap: anywhere;}
.purchase-rec-page .purchase-rec-table th {background: #f1f5f9; color: #475569; font-size: .82rem; font-weight: 700; line-height: 1.3; white-space: normal; text-align: left;}
.purchase-rec-page .purchase-rec-table tbody tr:hover {background: #f8fafc;}
.purchase-rec-page .purchase-rec-table small {display: block; line-height: 1.45; color: #64748b;}
.purchase-rec-page .purchase-rec-check, .purchase-rec-page .purchase-rec-table th.purchase-rec-check {text-align: center; width: 52px;}
.purchase-rec-page .purchase-rec-product-cell {text-align: left;}
.purchase-rec-page .purchase-rec-reason {text-align: left; font-size: .82rem;}
.purchase-rec-page .purchase-rec-number, .purchase-rec-page .purchase-rec-money, .purchase-rec-page .purchase-rec-table th.purchase-rec-number, .purchase-rec-page .purchase-rec-table th.purchase-rec-money {text-align: right; font-variant-numeric: tabular-nums;}
.purchase-rec-page .purchase-rec-product {font-weight: 600;}
.purchase-rec-page .purchase-rec-badge {display: inline-block; margin-top: 6px; padding: 3px 8px; border-radius: 999px; font-size: .72rem; font-weight: 600; white-space: nowrap;}
.purchase-rec-page .purchase-rec-short {background: #fee2e2; color: #991b1b;}
.purchase-rec-page .purchase-rec-low {background: #fef3c7; color: #92400e;}
.purchase-rec-page .purchase-rec-enough {background: #dcfce7; color: #166534;}
.purchase-rec-page .purchase-rec-priority {display: inline-block; padding: 3px 8px; border-radius: 999px; font-size: .72rem; font-weight: 700; white-space: nowrap;}
.purchase-rec-page .purchase-rec-priority-urgent, .purchase-rec-page .purchase-rec-priority-high {background: #fee2e2; color: #991b1b;}
.purchase-rec-page .purchase-rec-priority-medium {background: #fef3c7; color: #92400e;}
.purchase-rec-page .purchase-rec-priority-low {background: #dcfce7; color: #166534;}
.purchase-rec-page .purchase-rec-priority-none {background: #e2e8f0; color: #475569;}
.purchase-rec-page .purchase-rec-when {display: block; margin-top: 6px; color: #64748b; font-size: .78rem;}
.purchase-rec-page .purchase-rec-controls {display: flex; gap: 16px; align-items: end; flex-wrap: wrap;}
.purchase-rec-page .purchase-rec-controls label {display: grid; gap: 7px; font-weight: 600;}
.purchase-rec-page .purchase-rec-controls input, .purchase-rec-page .purchase-rec-controls select, .purchase-rec-page .purchase-rec-table input {padding: 7px 8px; border: 1px solid #cbd5e1; border-radius: 7px; box-sizing: border-box;}
.purchase-rec-page .purchase-rec-table .purchase-rec-quantity, .purchase-rec-page .purchase-rec-table .purchase-rec-cost {width: 100%; max-width: 100%; text-align: right;}
.purchase-rec-page .purchase-rec-btn {padding: 10px 18px; border: 0; border-radius: 7px; background: #2563eb; color: #fff; cursor: pointer;}
body[data-sales-theme="dark"] .purchase-rec-page .purchase-rec-panel {background: #1d293b; border-color: #526781;}
body[data-sales-theme="dark"] .purchase-rec-page .purchase-rec-table th {background: #24364d; color: #e2e8f0;}
body[data-sales-theme="dark"] .purchase-rec-page .purchase-rec-table tbody tr:hover {background: #26374d;}
body[data-sales-theme="dark"] .purchase-rec-page .purchase-rec-heading p, body[data-sales-theme="dark"] .purchase-rec-page .purchase-rec-intro, body[data-sales-theme="dark"] .purchase-rec-page .purchase-rec-table small, body[data-sales-theme="dark"] .purchase-rec-page .purchase-rec-when {color: #cbd5e1;}
body[data-sales-theme="dark"] .purchase-rec-page .purchase-rec-priority-none {background: #334155; color: #e2e8f0;}
@media (max-width: 900px) {.purchase-rec-page .purchase-rec-scroll {overflow-x: auto;} .purchase-rec-page .purchase-rec-table {min-width: 760px; table-layout: auto;}}
@media (max-width: 600px) {.purchase-rec-page .purchase-rec-panel {padding: 16px;} .purchase-rec-page .purchase-rec-controls label, .purchase-rec-page .purchase-rec-btn {width: 100%;}}
</style></head><body><div class="app-container"><?php include __DIR__.'/includes/sidebar.php';?><main class="main-content"><?php include __DIR__.'/includes/header.php';?><div class="page-content purchase-rec-page"><div class="content-heading purchase-rec-heading"><h2>Đề xuất nhập hàng</h2><p>Dự báo tham khảo từ đơn bán hoàn tất đã thanh toán; không tự động tạo phiếu hay cập nhật tồn kho.</p></div>
<div class="rec-panel purchase-rec-panel"><h3>Danh sách đề xuất</h3><p class="purchase-rec-intro">Dự báo 7 ngày là ước tính, không phải cam kết. Phiếu chờ có thể chưa được giao; thời gian cung ứng chưa có dữ liệu nên thời điểm chỉ mang tính tham khảo. Lịch sử bán tính đến hết hôm qua.</p><div class="rec-scroll purchase-rec-scroll"><table class="rec-table purchase-rec-table"><colgroup><col style="width:5%"><col style="width:16%"><col style="width:10%"><col style="width:10%"><col style="width:9%"><col style="width:11%"><col style="width:11%"><col style="width:9%"><col style="width:19%"></colgroup><thead><tr><th class="purchase-rec-check">Chọn nhập</th><th>Sản phẩm</th><th class="purchase-rec-number">Tồn kho hiện tại</th><th class="purchase-rec-number">Nhu cầu dự kiến (7 ngày)</th><th class="purchase-rec-number">SL đề xuất nhập</th><th class="purchase-rec-money">Giá nhập / đơn vị</th><th class="purchase-rec-money">Thành tiền dự kiến</th><th>Ưu tiên</th><th>Lý do đề xuất</th></tr></thead><tbody>
<?php foreach($rows as $r): $p=$r['product']; $prioClass=$r['priority']==='Khẩn cấp'?'purchase-rec-priority-urgent':($r['priority']==='Cao'?'purchase-rec-priority-high':($r['priority']==='Trung bình'?'purchase-rec-priority-medium':($r['priority']==='Thấp'?'purchase-rec-priority-low':'purchase-rec-priority-none'))); ?><tr data-id="<?=(int)$p['product_id']?>"><td class="purchase-rec-check"><input type="checkbox" aria-label="Chọn nhập <?=rec_h($p['product_name'])?>"></td><td class="purchase-rec-product-cell"><span class="v611-product-name"><?=v611_product_image_html($p['image_path']??'',(int)$store,'v611-product-thumb',(string)$p['product_name'])?><span class="purchase-rec-product"><?=rec_h($p['product_name'])?></span></span><small>Mã #<?=(int)$p['product_id']?><?=!empty($p['barcode'])?' · '.rec_h($p['barcode']):''?></small></td><td class="purchase-rec-number"><?=(int)$p['stock_quantity']?> <?=rec_h($p['unit'])?><small>Tối thiểu: <?=(int)$p['min_stock']?> <?=rec_h($p['unit'])?></small><?php if ((int)$p['stock_quantity'] <= 0): ?><span class="purchase-rec-badge purchase-rec-short">Hết hàng</span><?php elseif ((int)$p['stock_quantity'] <= (int)$p['min_stock']): ?><span class="purchase-rec-badge purchase-rec-low">Sắp hết hàng</span><?php else: ?><span class="purchase-rec-badge purchase-rec-enough">Đủ hàng</span><?php endif; ?></td><td class="purchase-rec-number"><?=$r['forecast']===null?'Chưa đủ dữ liệu':rec_h($r['forecast']).' '.rec_h($p['unit'])?></td><td class="purchase-rec-number"><input class="purchase-rec-quantity" type="number" min="1" max="999999" step="1" value="<?=$r['qty']!==null && $r['qty']>0?(int)$r['qty']:''?>" aria-label="SL đề xuất nhập <?=rec_h($p['product_name'])?>"></td><td class="purchase-rec-money"><input class="purchase-rec-cost" type="text" inputmode="decimal" data-value="<?=rec_h($p['cost_price'])?>" value="<?=rec_h(rec_money($p['cost_price']))?>" aria-label="Giá nhập <?=rec_h($p['product_name'])?>"></td><td class="purchase-rec-money purchase-rec-line-total">0 đ</td><td><span class="purchase-rec-priority <?=$prioClass?>"><?=rec_h($r['priority'])?></span><small class="purchase-rec-when"><?=rec_h($r['when'])?></small></td><td><small class="purchase-rec-reason"><?=rec_h($r['reason'])?><?php if($r['last_received']): ?> Lần nhập hoàn tất gần nhất: <?=rec_h($r['last_received'])?>.<?php endif; ?></small></td></tr><?php endforeach; ?>
</tbody></table></div><?php if(!$rows):?><p>Chưa có sản phẩm đang kinh doanh.</p><?php endif;?></div>
<div class="rec-panel purchase-rec-panel"><h3>Tạo phiếu nhập chờ xử lý</h3><p class="purchase-rec-intro">Chọn sản phẩm, điều chỉnh số lượng và đơn giá; phiếu chỉ cập nhật tồn kho khi được xác nhận tại trang Nhập hàng.</p><div class="rec-controls purchase-rec-controls"><label>Nhà cung cấp<select id="supplier"><option value="">Chọn nhà cung cấp</option><?php foreach($suppliers as $s):?><option value="<?=(int)$s['supplier_id']?>"><?=rec_h($s['supplier_name'])?></option><?php endforeach;?></select></label><label>Ngày nhập<input type="date" id="date" value="<?=$today->format('Y-m-d')?>"></label><button class="rec-btn purchase-rec-btn" id="create" type="button">Tạo phiếu chờ</button></div><p id="message" role="status"></p></div></div><?php include __DIR__.'/includes/footer.php';?></main></div>
<script src="assets/js/main.js"></script>
<script>
const csrf=<?=json_encode(sales_csrf_token(),JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT)?>;
function parseVn(v){return window.SalesMoney?SalesMoney.parse(v):Number(String(v??'').replace(/\./g,'').replace(',','.'));}
function recCost(row){const input=row.querySelector('.purchase-rec-cost');const n=parseVn(input.value);if(Number.isFinite(n)&&n>0){input.dataset.value=String(n);return n;}const stored=Number(input.dataset.value);return Number.isFinite(stored)&&stored>0?stored:NaN;}
function recLine(row){const qty=Number(row.querySelector('.purchase-rec-quantity').value);const cost=recCost(row);const total=Number.isInteger(qty)&&qty>0&&Number.isFinite(cost)&&cost>0?qty*cost:0;row.querySelector('.purchase-rec-line-total').textContent=window.SalesMoney?SalesMoney.formatWithUnit(total):new Intl.NumberFormat('vi-VN').format(total)+' đ';}
document.querySelectorAll('.rec-table tbody tr').forEach(row=>{const cost=row.querySelector('.purchase-rec-cost');if(window.SalesMoney){cost.dataset.money='1';SalesMoney.bind(cost);}recLine(row);row.querySelector('.purchase-rec-quantity').addEventListener('input',()=>recLine(row));cost.addEventListener('input',()=>recLine(row));cost.addEventListener('blur',()=>{const n=parseVn(cost.value);if(Number.isFinite(n)&&n>0){cost.dataset.value=String(n);}recLine(row);});});
document.getElementById('create').addEventListener('click',async function(){const message=document.getElementById('message');const selected=[...document.querySelectorAll('.rec-table tbody tr')].filter(r=>r.querySelector('input[type=checkbox]').checked);if(!selected.length){message.textContent='Chọn ít nhất một sản phẩm ở cột Chọn nhập.';return;}const items=selected.map(r=>({product_id:Number(r.dataset.id),quantity:Number(r.querySelector('.purchase-rec-quantity').value),cost:recCost(r)}));const supplier=Number(document.getElementById('supplier').value),date=document.getElementById('date').value;if(!supplier||!date){message.textContent='Chọn nhà cung cấp và ngày nhập.';return;}if(items.length>100||items.some(x=>!Number.isInteger(x.quantity)||x.quantity<1||x.quantity>999999||!Number.isFinite(x.cost)||x.cost<=0||x.cost>100000000000)){message.textContent='Số lượng phải là số nguyên từ 1 đến 999999 và đơn giá phải lớn hơn 0.';return;}this.disabled=true;try{const res=await fetch('api/purchase_action.php',{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json'},body:JSON.stringify({csrf,action:'create',supplier_id:supplier,date,items,note:'Tạo từ đề xuất nhập hàng'})});const data=await res.json();if(!res.ok||!data.ok)throw Error(data.message||'Không thể tạo phiếu.');message.textContent=data.message+' Đang cập nhật đề xuất.';location.reload();}catch(e){message.textContent=e.message||'Lỗi kết nối.';}finally{this.disabled=false;}});
</script></body></html>
