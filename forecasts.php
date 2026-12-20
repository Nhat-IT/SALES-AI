<?php
require_once __DIR__.'/includes/permissions.php';
require_once __DIR__.'/includes/product_images.php';
require_roles(['store_admin','manager']);
$store=sales_store_id();$pdo=sales_db();
$q=$pdo->prepare('SELECT product_id,product_name,barcode,stock_quantity,min_stock,unit,image_path FROM products WHERE store_id=? AND status=1 ORDER BY product_name LIMIT 2000');
$q->execute([$store]);$products=$q->fetchAll();
$catalog=[];
foreach($products as $p){
 $catalog[]=['id'=>(int)$p['product_id'],'name'=>(string)$p['product_name'],'barcode'=>(string)($p['barcode']??''),'stock'=>(int)$p['stock_quantity'],'min'=>(int)$p['min_stock'],'unit'=>(string)($p['unit']??'')];
}
$q=$pdo->prepare("SELECT f.product_id,p.product_name,p.image_path,p.stock_quantity,p.min_stock,f.model_name,MIN(f.period_start) as first_day,MAX(f.period_end) as last_day,SUM(f.predicted_quantity) as total,MIN(f.evaluation_metric) as mae
FROM forecasts f JOIN products p ON p.product_id=f.product_id AND p.store_id=f.store_id
WHERE f.store_id=? AND f.forecast_date=? AND f.model_name IN ('RandomForestRegressor','MovingAverage7','WeeklySeasonal7')
GROUP BY f.product_id,p.product_name,p.image_path,p.stock_quantity,p.min_stock,f.model_name ORDER BY p.product_name LIMIT 150");
$today=(new DateTimeImmutable('today',new DateTimeZone('Asia/Ho_Chi_Minh')))->format('Y-m-d');
$q->execute([$store,$today]);$saved=$q->fetchAll();
?>
<!doctype html><html lang="<?=sales_locale()?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?=ui('Dự báo nhu cầu','Demand forecasting')?> | SALES AI</title><link rel="stylesheet" href="assets/css/style.css"><link rel="stylesheet" href="assets/css/session_extras.css"><link rel="stylesheet" href="assets/css/phase2_charts.css?v=4">
<style>
.ai-panel{border:1px solid #e3eaf4;border-radius:20px;background:linear-gradient(145deg,#fff 0%,#fbfdff 100%);padding:24px;margin-bottom:20px;min-width:0;box-shadow:0 10px 30px rgba(15,23,42,.045)}
.ai-grid{display:grid;grid-template-columns:2fr 1fr auto;gap:12px;align-items:end}
.ai-grid label{display:block;font-weight:600;margin-bottom:7px;color:#334155}.ai-grid select{width:100%;min-width:0;padding:11px;border:1px solid #cbd5e1;border-radius:9px;background:#fff;color:#0f172a}
.ai-btn{padding:12px 19px;border:1px solid #2563eb;border-radius:9px;background:#2563eb;color:#fff;font-weight:600;cursor:pointer}.ai-btn.secondary{background:#fff;color:#1d4ed8}.ai-btn:disabled{opacity:.55;cursor:not-allowed}
.ai-stats{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:14px;margin:16px 0}.ai-stat{border:1px solid #e0e9f5;background:linear-gradient(145deg,#f8fbff,#eef5ff);padding:18px;border-radius:16px;box-shadow:0 5px 18px rgba(37,99,235,.055)}.ai-stat span{display:block;color:#64748b;font-size:12px}.ai-stat strong{display:block;font-size:22px;margin-top:7px;color:#1d4ed8}
.ai-chart{width:100%;min-height:260px;max-height:360px;overflow:hidden;border-radius:14px;background:linear-gradient(180deg,#f8fbff,#fff);padding:8px}.ai-chart svg{width:100%;height:300px}.ai-legend{color:#526177;font-size:12px}.ai-tablewrap{overflow-x:auto}.ai-table{width:100%;border-collapse:collapse}.ai-table th,.ai-table td{padding:13px 14px;text-align:left;border-bottom:1px solid #e2e8f0}.ai-table th{background:#f1f5f9;color:#334155}.ai-empty{padding:22px;color:#64748b;text-align:center}.ai-note{background:#eff6ff;color:#1e40af;border-left:3px solid #3b82f6;border-radius:9px;padding:12px;line-height:1.65}
.ai-advice{border:1px solid #cfe0fb;background:linear-gradient(120deg,#eff6ff,#f8fbff 65%,#fff);border-radius:20px;padding:26px;margin-bottom:20px;box-shadow:0 12px 28px rgba(37,99,235,.07)}.ai-advice[data-level="urgent"]{background:#fff1f2;border-color:#fecdd3}.ai-advice[data-level="warning"]{background:#fffbeb;border-color:#fde68a}.ai-advice[data-level="good"]{background:#effdf4;border-color:#bbf7d0}.ai-advice h3{font-size:21px;margin:5px 0 10px;color:#0f172a}.ai-advice p{line-height:1.6;margin:8px 0}.ai-advice ul{padding-left:21px;margin:13px 0}.ai-advice li{margin:8px 0;line-height:1.55}.ai-advice-label{color:#334155;font-size:12px;font-weight:700;text-transform:uppercase;letter-spacing:.05em}.ai-advanced{margin-top:12px;color:#64748b;font-size:13px}.ai-advanced summary{cursor:pointer;max-width:max-content}.ai-advanced label{display:block;font-weight:600;margin:8px 0 5px}.ai-advanced select{border:1px solid #cbd5e1;padding:9px;border-radius:8px;max-width:320px;background:#fff}.ai-result-meta{margin:12px 0;color:#64748b}.ai-actions{font-weight:500}.ai-table td:last-child{font-weight:600}.ai-panel .ai-technical{margin-top:14px}.ai-empty-small{color:#64748b;font-size:13px}body[data-sales-theme="dark"] .ai-advice{background:#1e3147;color:#f1f5f9;border-color:#3d5e7c}body[data-sales-theme="dark"] .ai-advice h3,body[data-sales-theme="dark"] .ai-advice-label{color:#f1f5f9}body[data-sales-theme="dark"] .ai-advanced select{background:#263951;color:#f1f5f9}body[data-sales-theme="dark"] .ai-panel,body[data-sales-theme="dark"] .ai-grid select{background:#1d293b;color:#e7eef8;border-color:#526781}
body[data-sales-theme="dark"] .ai-grid label,body[data-sales-theme="dark"] .ai-table th{color:#e7eef8}
body[data-sales-theme="dark"] .ai-stat,body[data-sales-theme="dark"] .ai-table th{background:#24364d;border-color:#526781}
body[data-sales-theme="dark"] .ai-stat strong{color:#93c5fd}body[data-sales-theme="dark"] .ai-table td{border-color:#526781}
.content-heading h2{font-size:clamp(24px,3vw,32px);letter-spacing:-.035em}.ai-panel h3{font-size:18px;letter-spacing:-.02em}.ai-table tbody tr:hover{background:#f8fbff}body[data-sales-theme="dark"] .ai-chart{background:#17263a}body[data-sales-theme="dark"] .ai-panel{background:linear-gradient(145deg,#1d293b,#202f44);border-color:#40556f}body[data-sales-theme="dark"] .ai-stat{background:linear-gradient(145deg,#24364d,#1e3047)}
@media(max-width:1050px){.ai-grid{grid-template-columns:1fr 1fr}.ai-stats{grid-template-columns:1fr 1fr}}@media(max-width:580px){.ai-grid,.ai-stats{grid-template-columns:1fr}.ai-panel{padding:15px}}
/* Forecast page layout */
.page-content{max-width:1440px;margin-left:auto;margin-right:auto}
.content-heading{margin-bottom:24px}
.content-heading p{margin-top:6px;color:#64748b}
.ai-panel,.ai-advice{margin-bottom:24px}
.ai-panel h3{margin:0 0 18px;line-height:1.35}
.ai-grid{grid-template-columns:minmax(0,2fr) minmax(160px,1fr) auto;gap:16px}
.ai-bulk-controls{margin-top:18px;display:flex;gap:12px;align-items:center;flex-wrap:wrap}
.ai-bulk-controls .ai-empty-small{flex:1 1 280px;line-height:1.5}
.ai-advanced{margin-top:18px}
.ai-advanced select{width:100%}
.ai-stats{grid-template-columns:repeat(2,minmax(0,1fr));gap:16px;margin:0 0 24px}
.ai-stat{min-width:0;padding:20px 22px}
.ai-stat span{font-size:13px;line-height:1.45}
.ai-stat strong{font-size:clamp(22px,2.4vw,28px);overflow-wrap:anywhere}
.ai-chart{overflow-x:auto;overflow-y:hidden;padding:8px}
.ai-chart svg{display:block;min-width:600px}
.ai-legend{margin:12px 0 0;line-height:1.5}
.ai-tablewrap{max-width:100%;overscroll-behavior-x:contain}
.ai-table{min-width:560px}
.ai-table th,.ai-table td{vertical-align:top;line-height:1.5}
.ai-btn:focus-visible,.ai-grid select:focus-visible,.ai-advanced select:focus-visible,.ai-advanced summary:focus-visible{outline:3px solid #93c5fd;outline-offset:2px}
body[data-sales-theme="dark"] .content-heading p,body[data-sales-theme="dark"] .ai-stat span,body[data-sales-theme="dark"] .ai-legend,body[data-sales-theme="dark"] .ai-result-meta,body[data-sales-theme="dark"] .ai-empty-small,body[data-sales-theme="dark"] .ai-advanced{color:#cbd5e1}
body[data-sales-theme="dark"] .ai-table tbody tr:hover{background:#263951}
@media(max-width:1050px){.ai-grid{grid-template-columns:minmax(0,2fr) minmax(0,1fr)}.ai-grid .ai-btn{justify-self:start}}
@media(max-width:580px){.content-heading{margin-bottom:18px}.ai-panel,.ai-advice{padding:18px;margin-bottom:18px}.ai-grid{grid-template-columns:minmax(0,1fr)}.ai-grid .ai-btn,.ai-bulk-controls .ai-btn{width:100%}.ai-stats{grid-template-columns:minmax(0,1fr);gap:12px;margin-bottom:18px}.ai-stat{padding:16px 18px}.ai-chart svg{min-width:600px}.ai-table th,.ai-table td{padding:11px 12px}}
/* Xếp từng khu vực theo chiều dọc; giữ nguyên trạng thái ẩn kết quả. */
.ai-layout{display:grid;grid-template-columns:minmax(0,1fr);gap:24px;align-items:start}
.ai-layout > *, .ai-layout > #aiResult > *{min-width:0;margin-bottom:0}
.ai-layout > #aiResult:not([hidden]){display:contents}
.ai-layout > #aiResult[hidden]{display:none}
.ai-layout .ai-panel{display:block}
.ai-layout .ai-setup,.ai-layout .ai-chart-panel,.ai-layout .ai-daily-panel,.ai-layout .ai-saved-panel,.ai-layout .ai-advice,.ai-layout .ai-stats,.ai-layout .ai-evaluation{order:unset}
.ai-layout .ai-grid{grid-template-columns:minmax(0,2fr) minmax(0,1fr)}
.ai-layout .ai-bulk-controls .ai-btn{min-height:46px;min-width:220px}
.ai-layout .ai-tablewrap{max-height:420px;overflow:auto}
.ai-layout .ai-chart{min-height:316px}
@media(max-width:700px){.ai-layout{gap:18px}}
@media(max-width:580px){.ai-layout .ai-grid{grid-template-columns:minmax(0,1fr)}.ai-layout .ai-bulk-controls .ai-btn{min-width:0}}
.ai-product-combo{position:relative}
.ai-product-combo input[type=search]{width:100%;min-width:0;padding:11px;border:1px solid #cbd5e1;border-radius:9px;background:#fff;color:#0f172a}
.ai-suggest{position:absolute;z-index:20;left:0;right:0;top:100%;margin:4px 0 0;max-height:240px;overflow:auto;border:1px solid #cbd5e1;border-radius:9px;background:#fff;box-shadow:0 10px 24px rgba(15,23,42,.12);padding:4px;list-style:none}
.ai-suggest[hidden]{display:none}
.ai-suggest button{display:block;width:100%;text-align:left;border:0;background:transparent;padding:9px 10px;border-radius:7px;cursor:pointer;color:#0f172a}
.ai-suggest button:hover,.ai-suggest button:focus{background:#eff6ff}
.ai-suggest .meta{display:block;font-size:12px;color:#64748b;margin-top:2px}
.ai-suggest .ai-suggest-status{padding:10px;color:#64748b;font-size:13px}
.ai-product-combo .ai-invalid{border-color:#dc2626}
body[data-sales-theme="dark"] .ai-product-combo input,body[data-sales-theme="dark"] .ai-suggest{background:#1d293b;color:#e7eef8;border-color:#526781}
body[data-sales-theme="dark"] .ai-suggest button{color:#e7eef8}
body[data-sales-theme="dark"] .ai-suggest button:hover,body[data-sales-theme="dark"] .ai-suggest button:focus{background:#263951}
.ai-chart circle[data-chart-tip]{cursor:pointer}
.ai-zone{border:1px solid #e3eaf4;border-radius:20px;padding:22px;margin-bottom:24px;background:#fff}
.ai-zone h3{margin:0 0 8px}.ai-zone .ai-zone-lead{margin:0 0 16px;color:#64748b}
.ai-filters{display:flex;gap:10px;flex-wrap:wrap;margin:14px 0;align-items:center}
.ai-filters input[type=search],.ai-filters select{padding:9px 11px;border:1px solid #cbd5e1;border-radius:8px}
.ai-overview{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px;margin:16px 0}
@media(max-width:800px){.ai-overview{grid-template-columns:1fr 1fr}}
body[data-sales-theme="dark"] .ai-zone{background:#1d293b;border-color:#40556f}
.ai-layout{display:flex;flex-direction:column;gap:24px;align-items:stretch}
.ai-layout .ai-setup,.ai-layout .ai-zone,.ai-layout .ai-saved-panel,.ai-layout .ai-advice,.ai-layout .ai-stats,.ai-layout .ai-chart-panel,.ai-layout .ai-daily-panel,.ai-layout .ai-evaluation{order:unset}
.ai-zone-head{display:flex;align-items:center;justify-content:space-between;gap:12px;margin-bottom:8px}
.ai-zone-head h3{margin:0}
.ai-collapse{flex:0 0 auto;width:40px;height:40px;border:1px solid #cbd5e1;border-radius:10px;background:#fff;cursor:pointer;display:inline-flex;align-items:center;justify-content:center;color:#334155}
.ai-collapse svg{width:18px;height:18px;transition:transform .22s ease}
.ai-zone.is-collapsed .ai-collapse svg{transform:rotate(-90deg)}
.ai-zone-clip{display:grid;grid-template-rows:1fr;transition:grid-template-rows .28s ease}
.ai-zone.is-collapsed .ai-zone-clip{grid-template-rows:0fr}
.ai-zone-body{overflow:hidden;min-height:0}
.ai-tablewrap{max-height:420px;overflow:auto}
.ai-table thead th{position:sticky;top:0;z-index:3;background:#f1f5f9;box-shadow:inset 0 -1px 0 #e2e8f0}
body[data-sales-theme="dark"] .ai-table thead th{background:#24364d;box-shadow:inset 0 -1px 0 #526781}
body[data-sales-theme="dark"] .ai-collapse{background:#1d293b;border-color:#526781;color:#e7eef8}
.ai-filters{display:flex;gap:10px;flex-wrap:wrap;align-items:stretch}
.ai-filters select{flex:0 0 220px;max-width:100%}
.ai-filters input[type=search]{flex:1 1 280px;min-width:min(100%,280px);width:100%;box-sizing:border-box}
@media(max-width:580px){.ai-filters select,.ai-filters input[type=search]{flex:1 1 100%;width:100%}}
.ai-suggest button{white-space:normal;overflow-wrap:anywhere}
.ai-saved-row{cursor:pointer}
.ai-saved-row:hover{background:#eff6ff}
.ai-saved-row:focus{outline:2px solid #93c5fd;outline-offset:-2px}

</style></head><body><div class="app-container"><?php include __DIR__.'/includes/sidebar.php';?><main class="main-content"><?php include __DIR__.'/includes/header.php';?>
<div class="page-content">
<div class="content-heading"><div><h2>Dự báo nhu cầu sản phẩm</h2><p>Xem nhu cầu sắp tới và đề xuất bổ sung hàng hóa.</p></div></div>
<div class="ai-layout">
	<section class="ai-panel ai-setup ai-zone" id="aiZoneA">
	  <div class="ai-zone-head">
	    <h3>Khu vực A – Dự báo một sản phẩm</h3>
	    <button type="button" class="ai-collapse" data-zone="aiZoneA" aria-expanded="true" aria-controls="aiZoneABody" title="Thu gọn khu vực"><svg viewBox="0 0 20 20" fill="none" aria-hidden="true"><path d="M5 12.5L10 7.5L15 12.5" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg></button>
	  </div>
	  <div class="ai-zone-clip"><div class="ai-zone-body" id="aiZoneABody">
	  <p class="ai-zone-lead">Danh sách sản phẩm của cửa hàng đã được tải sẵn. Chọn một mặt hàng để phân tích.</p>
	  <div class="ai-grid">
	    <div class="ai-product-combo"><label for="aiProductSearch">Sản phẩm</label>
	      <input type="hidden" id="aiProduct" value="">
	      <input type="search" id="aiProductSearch" autocomplete="off" placeholder="Tìm theo tên, mã sản phẩm hoặc mã vạch" <?=!$products?'disabled':''?>>
	      <ul id="aiProductSuggest" class="ai-suggest" hidden></ul>
	      <select id="aiProductSelect" <?=!$products?'disabled':''?> style="width:100%;margin-top:8px;padding:11px;border:1px solid #cbd5e1;border-radius:9px">
	        <option value="">— Chọn sản phẩm —</option>
	        <?php foreach($products as $p): ?>
	        <option value="<?=(int)$p['product_id']?>"><?=sales_escape($p['product_name'])?> · #<?=(int)$p['product_id']?><?=($p['barcode']??'')!==''?' · '.sales_escape((string)$p['barcode']):''?> · tồn <?=(int)$p['stock_quantity']?></option>
	        <?php endforeach; ?>
	      </select>
	    </div>
	    <div><label for="aiDays">Khoảng thời gian</label><select id="aiDays"><option value="7">7 ngày</option><option value="14">14 ngày</option><option value="30">30 ngày</option></select></div>
	  </div>
	  <div class="ai-bulk-controls">
	    <button id="aiRun" type="button" class="ai-btn" <?=!$products?'disabled':''?>>Phân tích và dự báo</button>
	    <button id="aiViewSaved" type="button" class="ai-btn secondary" <?=!$products?'disabled':''?>>Xem dự báo đã lưu</button>
	  </div>
	  <details class="ai-advanced"><summary>Tùy chọn phương pháp</summary><label for="aiMethod">Phương pháp dự báo</label><select id="aiMethod"><option value="auto">Tự động lựa chọn</option><option value="moving">Trung bình 7 ngày</option><option value="weekly">Theo chu kỳ tuần</option></select></details>
	  <?php if(!$products):?><p class="ai-empty-small">Cửa hàng chưa có sản phẩm để dự báo.</p><?php endif;?>
	  <p class="ai-result-meta" id="aiProgress" role="status" aria-live="polite"></p>
	<div id="aiResult" hidden>
	  <section class="ai-advice" id="aiAdvice" aria-live="polite">
	    <div class="ai-advice-label">Kết luận và đề xuất</div>
	    <p id="aiProductMeta" class="ai-result-meta"></p>
	    <h3 id="aiAdviceTitle"></h3>
	    <p id="aiAdviceSummary"></p>
	    <ul id="aiAdviceActions" class="ai-actions"></ul>
	    <p id="aiAdviceTrend" hidden></p>
	  </section>
	  <div class="ai-stats">
	    <div class="ai-stat"><span>Tồn kho hiện tại</span><strong id="aiStock">–</strong></div>
	    <div class="ai-stat"><span>Nhu cầu dự kiến</span><strong id="aiTotal">–</strong></div>
	    <div class="ai-stat"><span>Số lượng nên nhập</span><strong id="aiReorder">–</strong></div>
	    <div class="ai-stat"><span>Mức tồn tối thiểu</span><strong id="aiSafety">–</strong></div>
	  </div>
	  <section class="ai-panel ai-chart-panel">
	    <h3>Xu hướng bán hàng và nhu cầu dự kiến</h3>
	    <div class="ai-chart" id="aiChart" role="img" aria-label="Biểu đồ lịch sử bán hàng và dự báo nhu cầu"></div>
	    <div class="ai-legend">
	    <span>🔵 Đường xanh: Số lượng đã bán thực tế</span>
	    <span>🟠 Đường cam: Nhu cầu dự kiến</span>
	    <span>Đơn vị: sản phẩm/ngày</span>
	    </div>
	  </section>
	  <section class="ai-panel ai-daily-panel"><h3>Dự báo theo ngày</h3>
	    <div class="ai-tablewrap"><table class="ai-table"><thead><tr><th>Ngày</th><th>Số lượng dự kiến</th></tr></thead><tbody id="aiRows"></tbody></table></div>
	    <p id="aiStatus" class="ai-result-meta" role="status"></p>
	  </section>
	  <section class="ai-panel ai-evaluation"><details class="ai-advanced ai-technical" open><summary>Thông tin đánh giá dự báo</summary><p id="aiModel"></p><p>Sai lệch trung bình (MAE) trên 14 ngày kiểm tra: <strong id="aiMae">–</strong> sản phẩm/ngày.</p><p id="aiTrainWindow"></p><p id="aiDataStatus"></p></details></section>
	</div>
	  </div></div>
	</section>
	<section class="ai-panel ai-zone" id="aiZoneB">
	  <div class="ai-zone-head">
	    <h3>Khu vực B – Dự báo tất cả mặt hàng</h3>
	    <button type="button" class="ai-collapse" data-zone="aiZoneB" aria-expanded="true" aria-controls="aiZoneBBody" title="Thu gọn khu vực"><svg viewBox="0 0 20 20" fill="none" aria-hidden="true"><path d="M5 12.5L10 7.5L15 12.5" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg></button>
	  </div>
	  <div class="ai-zone-clip"><div class="ai-zone-body" id="aiZoneBBody">
	  <div class="ai-bulk-controls">
	    <button id="aiRunAll" type="button" class="ai-btn secondary" <?=!$products?'disabled':''?>>Dự báo tất cả mặt hàng</button>
	    <button id="aiViewAllSaved" type="button" class="ai-btn secondary" <?=!$products?'disabled':''?>>Xem dự báo đã lưu trong ngày</button>
	    <span class="ai-empty-small" id="aiAllProgress" role="status" aria-live="polite"></span>
	  </div>
	  <div id="aiAllOverview" class="ai-overview" hidden></div>
	  <div id="aiAllFilters" class="ai-filters" hidden>
	    <select id="aiAllFilter">
	      <option value="all">Tất cả sản phẩm</option>
	      <option value="reorder">Cần nhập hàng</option>
	      <option value="sufficient">Tồn kho đáp ứng nhu cầu</option>
	      <option value="watch">Cần theo dõi</option>
	      <option value="insufficient">Chưa đủ dữ liệu</option>
	    </select>
	    <input type="search" id="aiAllSearch" placeholder="Tìm sản phẩm trong kết quả theo tên, mã hoặc mã vạch">
	  </div>
	  <div id="aiAllResult" class="ai-result-meta" aria-live="polite"></div>
	  </div></div>
	</section>
	<section class="ai-panel ai-saved-panel">
	  <h3>Các dự báo đã lưu trong ngày</h3>
	  <div id="aiSavedList">
	  <div class="ai-tablewrap"><table class="ai-table"><thead><tr><th>Sản phẩm</th><th>Mô hình</th><th>Thời gian</th><th>Nhu cầu dự kiến</th><th>Khuyến nghị</th></tr></thead><tbody id="aiSavedRows">
	  <?php foreach($saved as $r): $suggested=max(0,(int)ceil((float)$r['total']+(int)$r['min_stock']-(int)$r['stock_quantity'])); ?>
	    <tr class="ai-saved-row" tabindex="0" data-product-id="<?=(int)$r['product_id']?>" data-model="<?=sales_escape($r['model_name'])?>">
	      <td><span class="v611-product-name"><?=v611_product_image_html($r['image_path']??'',(int)$store,'v611-product-thumb',(string)$r['product_name'])?><span><?=sales_escape($r['product_name'])?></span></span></td>
	      <td><?=sales_escape($r['model_name'])?></td>
	      <td><?=sales_escape($r['first_day'].' → '.$r['last_day'])?></td>
	      <td><?=number_format((float)$r['total'],1,',','.')?></td>
	      <td><?=$suggested>0?'Nên nhập '.number_format($suggested,0,',','.'):'Chưa cần nhập'?></td>
	    </tr>
	  <?php endforeach;?>
	  <?php if(!$saved):?><tr><td colspan="5" class="ai-empty">Chưa có dự báo trong ngày.</td></tr><?php endif;?></tbody></table></div>
	  </div>
	  <div id="aiSavedDetail" hidden>
	    <p class="ai-result-meta" id="aiSavedDetailStatus" role="status"></p>
	    <button type="button" class="ai-btn secondary" id="aiSavedClose">Đóng, quay lại danh sách</button>
	    <section class="ai-advice" id="aiSavedAdvice" style="margin-top:16px">
	      <div class="ai-advice-label">Kết luận và đề xuất</div>
	      <p id="aiSavedProductMeta" class="ai-result-meta"></p>
	      <h3 id="aiSavedAdviceTitle"></h3>
	      <p id="aiSavedAdviceSummary"></p>
	      <ul id="aiSavedAdviceActions" class="ai-actions"></ul>
	    </section>
	    <p class="ai-result-meta" id="aiSavedMeta"></p>
	    <div class="ai-tablewrap"><table class="ai-table"><thead><tr><th>Ngày</th><th>Số lượng dự kiến</th></tr></thead><tbody id="aiSavedDetailRows"></tbody></table></div>
	  </div>
	</section>
	</div>
</div><?php include __DIR__.'/includes/footer.php';?></main></div>
<script src="assets/js/main.js"></script>
<script src="assets/js/chart_tooltips.js"></script>
<script>
(()=>{'use strict';
const $=id=>document.getElementById(id);
const fmt=n=>new Intl.NumberFormat('vi-VN',{maximumFractionDigits:2}).format(Number(n)||0);
const CATALOG=<?=json_encode($catalog, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)?>;
function bindZoneCollapse(){
  const apply=(id,collapsed)=>{
    const zone=$(id);if(!zone)return;
    zone.classList.toggle('is-collapsed',collapsed);
    const btn=zone.querySelector('.ai-collapse');
    if(btn){
      btn.setAttribute('aria-expanded',collapsed?'false':'true');
      btn.title=collapsed?'Mở rộng khu vực':'Thu gọn khu vực';
    }
    try{localStorage.setItem('sales_ai_'+id+'_collapsed',collapsed?'1':'0');}catch(e){}
  };
  ['aiZoneA','aiZoneB'].forEach(id=>{
    let collapsed=false;
    try{collapsed=localStorage.getItem('sales_ai_'+id+'_collapsed')==='1';}catch(e){}
    apply(id,collapsed);
  });
  document.querySelectorAll('.ai-collapse').forEach(btn=>{
    btn.addEventListener('click',()=>{
      const id=btn.getAttribute('data-zone');
      const zone=$(id);if(!zone)return;
      apply(id,!zone.classList.contains('is-collapsed'));
    });
  });
}
bindZoneCollapse();

function renderChart(data) {
    const history = data.history || [];
    const future = data.future || [];
    const chart = $('aiChart');

    if (!history.length && !future.length) {
        chart.textContent = 'Chưa có dữ liệu để hiển thị biểu đồ.';
        return;
    }

    // Gop du lieu lich su va du bao theo truc thoi gian
    const points = [...history, ...future];
    const values = points.map(p => Math.max(0, Number(p.quantity) || 0));

    const maxValue = Math.max(1, ...values);
    const step = Math.max(1, Math.ceil(maxValue / 5));
    const yMax = step * 5;

    const w = 1000;
    const h = 250;
    const left = 25;
    const right = 35;
    const top = 35;
    const bottom = 65;

    const plotW = w - left - right;
    const plotH = h - top - bottom;

    const x = i => left + (points.length <= 1
        ? plotW / 2
        : i * plotW / (points.length - 1));

    const y = value => top + plotH -
        (Math.max(0, Number(value) || 0) / yMax) * plotH;

    const ns = 'http://www.w3.org/2000/svg';
    const svg = document.createElementNS(ns, 'svg');

    svg.setAttribute('viewBox', `0 0 ${w} ${h}`);
    svg.setAttribute('role', 'img');
    svg.setAttribute(
        'aria-label',
        'Biểu đồ số lượng bán thực tế và nhu cầu dự báo theo ngày'
    );

    function add(tag, attrs, text) {
        const el = document.createElementNS(ns, tag);

        Object.entries(attrs || {}).forEach(([key, value]) => {
            el.setAttribute(key, value);
        });

        if (text !== undefined) el.textContent = text;
        svg.appendChild(el);
        return el;
    }

    // Tieu de truc
    add('text', {
        x: left,
        y: 17,
        fill: 'currentColor',
        'font-size': 12,
        'font-weight': 600
    }, 'Số lượng sản phẩm');

    // Luoi va nhan truc Y
    for (let i = 0; i <= 5; i++) {
        const value = i * step;
        const yy = y(value);

        add('line', {
            x1: left,
            x2: w - right,
            y1: yy,
            y2: yy,
            stroke: '#94a3b8',
            'stroke-opacity': 0.35,
            'stroke-dasharray': '4 5'
        });

        add('text', {
            x: left - 12,
            y: yy + 4,
            fill: 'currentColor',
            'font-size': 12,
            'text-anchor': 'end'
        }, String(value));
    }

    // Duong truc X va Y
    add('line', {
        x1: left,
        x2: left,
        y1: top,
        y2: top + plotH,
        stroke: '#64748b'
    });

    add('line', {
        x1: left,
        x2: w - right,
        y1: top + plotH,
        y2: top + plotH,
        stroke: '#64748b'
    });

    // Danh dau moc bat dau du bao
    const forecastStart = history.length;

    if (history.length && future.length) {
        const boundaryX = x(history.length - 1);

        add('line', {
            x1: boundaryX,
            x2: boundaryX,
            y1: top,
            y2: top + plotH,
            stroke: '#64748b',
            'stroke-width': 1.5,
            'stroke-dasharray': '6 5'
        });

        add('text', {
            x: Math.min(boundaryX + 8, w - 145),
            y: top + 14,
            fill: '#64748b',
            'font-size': 11,
            'font-weight': 600
        }, 'Bắt đầu dự báo');
    }

    // Ve duong du lieu
    function drawLine(series, offset, color, width) {
        if (!series.length) return;

        const coordinates = series.map((item, i) => {
            return `${x(i + offset)},${y(item.quantity)}`;
        }).join(' ');

        add('polyline', {
            points: coordinates,
            fill: 'none',
            stroke: color,
            'stroke-width': width,
            'stroke-linecap': 'round',
            'stroke-linejoin': 'round'
        });
    }

    // Lich su ban hang
    drawLine(history, 0, '#2563eb', 3);

    // Noi duong lich su voi du bao
    const futureLine = history.length
        ? [history[history.length - 1], ...future]
        : future;

    drawLine(
        futureLine,
        history.length ? history.length - 1 : 0,
        '#f59e0b',
        3
    );

    // Diem du lieu va thong tin ngay, so luong
    function drawPoints(series, offset, color, label) {
        series.forEach((item, i) => {
            const cx = x(i + offset);
            const cy = y(item.quantity);
            const quantity = Number(item.quantity) || 0;

            const tip = `${label}\nNgày: ${item.date}\nSố lượng: ${quantity} sản phẩm`;
            add('circle', {
                cx,
                cy,
                r: 6,
                fill: color,
                stroke: '#ffffff',
                'stroke-width': 1.5,
                tabindex: 0,
                role: 'img',
                'data-chart-tip': tip,
                'aria-label': tip
            });
        });
    }

    drawPoints(history, 0, '#2563eb', 'Đã bán thực tế');

    const futureOffset = history.length ? history.length : 0;
    drawPoints(future, futureOffset, '#f59e0b', 'Nhu cầu dự kiến');

    // Nhan ngay tren truc X: toi da 8 moc de tranh chen chu
    const tickCount = Math.min(8, points.length);
    const tickIndexes = new Set();

    for (let i = 0; i < tickCount; i++) {
        const index = tickCount === 1
            ? 0
            : Math.round(i * (points.length - 1) / (tickCount - 1));

        tickIndexes.add(index);
    }

    // Luon hien thi ngay cuoi lich su neu co du bao
    if (history.length && future.length) {
        tickIndexes.add(history.length - 1);
    }

    [...tickIndexes].sort((a, b) => a - b).forEach(index => {
        const item = points[index];
        if (!item) return;

        const dateParts = String(item.date).split('-');
        const label = dateParts.length === 3
            ? `${dateParts[2]}/${dateParts[1]}`
            : item.date;

        const xx = x(index);

        add('line', {
            x1: xx,
            x2: xx,
            y1: top + plotH,
            y2: top + plotH + 5,
            stroke: '#64748b'
        });

        add('text', {
            x: xx,
            y: top + plotH + 22,
            fill: 'currentColor',
            'font-size': 11,
            'text-anchor': 'middle'
        }, label);
    });

    // Chu thich truc thoi gian
    add('text', {
        x: left + plotW / 2,
        y: h - 13,
        fill: 'currentColor',
        'font-size': 12,
        'text-anchor': 'middle'
    }, 'Thời gian (ngày/tháng)');

    chart.replaceChildren(svg);
}

function displayAdvice(data){
  const advice=data.insights||{};
  $('aiAdvice').dataset.level=advice.level||'good';
  $('aiAdviceTitle').textContent=advice.title||'Đã có kết quả dự báo';
  $('aiAdviceSummary').textContent=advice.summary||'';
  const items=(advice.actions||[]).map(a=>{const li=document.createElement('li');li.textContent=a;return li;});
  $('aiAdviceActions').replaceChildren(...items);
  $('aiAdviceTrend').hidden=!advice.trend;$('aiAdviceTrend').textContent=advice.trend||'';
}
function bindProductSearch(){
  const input=$('aiProductSearch');
  const hidden=$('aiProduct');
  const list=$('aiProductSuggest');
  const select=$('aiProductSelect');
  if(!input||!hidden||!list)return;
  const status=text=>{list.hidden=false;list.replaceChildren(Object.assign(document.createElement('li'),{className:'ai-suggest-status',textContent:text}));};
  const close=()=>{list.hidden=true;list.replaceChildren();};
  const pick=(p)=>{
    hidden.value=String(p.id);
    input.value=p.name;
    input.dataset.picked=p.name;
    input.classList.remove('ai-invalid');
    if(select)select.value=String(p.id);
    close();
  };
  const filterRows=()=>{
    const q=input.value.trim().toLowerCase();
    const rows=!q?CATALOG.slice(0,80):CATALOG.filter(p=>String(p.id).includes(q)||(p.name||'').toLowerCase().includes(q)||(p.barcode||'').toLowerCase().includes(q)).slice(0,80);
    if(!rows.length){status('Không tìm thấy sản phẩm phù hợp.');return;}
    list.hidden=false;
    list.replaceChildren(...rows.map(p=>{
      const li=document.createElement('li');
      const btn=document.createElement('button');
      btn.type='button';
      const name=document.createElement('span');name.textContent=p.name;
      const meta=document.createElement('span');meta.className='meta';
      meta.textContent='Mã #'+p.id+(p.barcode?' · '+p.barcode:'')+' · tồn '+p.stock;
      btn.append(name,meta);
      btn.addEventListener('mousedown',e=>{e.preventDefault();pick(p);});
      li.append(btn);return li;
    }));
  };
  input.addEventListener('input',()=>{
    hidden.value='';
    input.classList.remove('ai-invalid');
    delete input.dataset.picked;
    if(select)select.value='';
    filterRows();
  });
  input.addEventListener('focus',()=>{filterRows();});
  input.addEventListener('blur',()=>setTimeout(close,180));
  select?.addEventListener('change',()=>{
    const id=Number(select.value||0);
    const p=CATALOG.find(x=>x.id===id);
    if(p)pick(p);else{hidden.value='';input.value='';}
  });
}
bindProductSearch();

async function calculate(){
  const btn=$('aiRun');
  const productId=$('aiProduct').value;
  if(!productId){
    $('aiProductSearch').classList.add('ai-invalid');
    $('aiProgress').textContent='Hãy chọn một sản phẩm hợp lệ từ danh sách đề xuất. Không dự báo tên chưa có trong hệ thống.';
    return;
  }
  btn.disabled=true;$('aiResult').hidden=true;
  $('aiRows')?.replaceChildren();
  if($('aiChart'))$('aiChart').textContent='';
  const params={product_id:productId,days:$('aiDays').value,method:$('aiMethod').value};
  $('aiProgress').textContent='Đang phân tích dữ liệu bán hàng và tính nhu cầu sắp tới…';
  try {
    let response;
    if(params.method==='auto'){
      const run=await fetch('api/ai_run.php',{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json'},body:JSON.stringify({product_id:params.product_id,csrf:<?=json_encode(sales_csrf_token())?>})});
      const job=await run.json();
      if(!run.ok||!job.ok)throw new Error(job.message||'Chưa thể hoàn tất dự báo.');
      response=await fetch('api/forecast.php?'+new URLSearchParams(params),{credentials:'same-origin'});
    } else {
      response=await fetch('api/forecast.php',{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json'},body:JSON.stringify({...params,csrf:<?=json_encode(sales_csrf_token())?>})});
    }
    const data=await response.json();
    if(!response.ok||!data.ok)throw new Error(data.message||'Dự báo chưa thành công.');
    showSingleResult(data,'run');
  }catch(e){$('aiResult').hidden=true;$('aiProgress').textContent='Không thể hoàn tất dự báo: '+(e.message||'Có lỗi xảy ra.');}
  finally {btn.disabled=false;}
}
function showSingleResult(data,mode){
    $('aiResult').hidden=false;
    displayAdvice(data);
    if($('aiProductMeta'))$('aiProductMeta').textContent=(data.product.product_name||'')+' · #'+data.product.product_id+(data.product.barcode?' · '+data.product.barcode:'')+' · tồn '+fmt(data.product.stock_quantity);
    $('aiStock').textContent=fmt(data.product.stock_quantity);
    $('aiTotal').textContent=fmt(data.total);
    $('aiReorder').textContent=fmt(data.reorder);
    $('aiSafety').textContent=fmt(data.product.min_stock);
    $('aiMae').textContent=fmt(data.mae);
    const names={RandomForestRegressor:'RandomForestRegressor',MovingAverage7:'MovingAverage7',WeeklySeasonal7:'WeeklySeasonal7'};
    $('aiModel').textContent='Mô hình được chọn: '+(names[data.model]||data.model||'không xác định')+'.';
    if($('aiTrainWindow'))$('aiTrainWindow').textContent=(data.training_start&&data.training_end)?('Khoảng huấn luyện: '+data.training_start+' → '+data.training_end+' ('+(data.train_days||'')+' ngày, không gồm hôm nay).'):'';
    if($('aiDataStatus')){
      const st=data.data_status||'ok';
      $('aiDataStatus').textContent=st==='insufficient'?'Trạng thái dữ liệu: không đủ (chưa có doanh số completed/paid trong 180 ngày).':(st==='short'?'Trạng thái dữ liệu: chuỗi ngắn hơn 35 ngày, chưa đánh giá MAE 14 ngày.':'Trạng thái dữ liệu: đủ để đánh giá holdout 14 ngày.');
    }
    renderChart(data);
    $('aiRows').replaceChildren(...(data.future||[]).map(r=>{const tr=document.createElement('tr');const a=document.createElement('td'),b=document.createElement('td');a.textContent=r.date;b.textContent=fmt(r.quantity);tr.append(a,b);return tr;}));
    $('aiProgress').textContent=(mode==='saved'?'Đang xem dự báo đã lưu trong ngày cho ':'Đã cập nhật kết quả cho ')+(data.product.product_name||'')+'.';
    $('aiStatus').textContent=mode==='saved'?'Đây là kết quả đã lưu, không chạy lại mô hình.':'Đề xuất được tính theo nhu cầu dự kiến và mức dự trữ tối thiểu của cửa hàng.';
    if(mode==='run')upsertSavedRow(data);
}
$('aiRun').addEventListener('click',calculate);
$('aiViewSaved')?.addEventListener('click',async()=>{
  const productId=$('aiProduct').value;
  if(!productId){
    $('aiProductSearch').classList.add('ai-invalid');
    $('aiProgress').textContent='Hãy chọn sản phẩm để xem dự báo đã lưu.';
    return;
  }
  $('aiProgress').textContent='Đang tải dự báo đã lưu trong ngày…';
  try{
    const params={product_id:productId,days:$('aiDays').value,method:'auto',view:'saved'};
    const response=await fetch('api/forecast.php?'+new URLSearchParams(params),{credentials:'same-origin'});
    const data=await response.json();
    if(!response.ok||!data.ok)throw new Error(data.message||'Không có dự báo đã lưu.');
    showSingleResult(data,'saved');
  }catch(e){$('aiResult').hidden=true;$('aiProgress').textContent=e.message||'Không tải được dự báo đã lưu.';}
});

let bulkRows=[];
function statusLabel(st){
  return {reorder:'Cần nhập hàng',sufficient:'Tồn kho đáp ứng nhu cầu',watch:'Cần theo dõi',insufficient:'Chưa đủ dữ liệu dự báo',failed:'Chưa đủ dữ liệu dự báo'}[st]||st;
}
function renderBulk(){
  const filter=$('aiAllFilter')?.value||'all';
  const q=($('aiAllSearch')?.value||'').trim().toLowerCase();
  const rows=bulkRows.filter(x=>{
    const st=x.status||'';
    if(filter==='insufficient' && st!=='insufficient' && st!=='failed')return false;
    if(filter!=='all' && filter!=='insufficient' && st!==filter)return false;
    if(!q)return true;
    return String(x.name||'').toLowerCase().includes(q)||String(x.product_id||'').includes(q)||String(x.barcode||'').toLowerCase().includes(q);
  });
  const wrap=document.createElement('div');wrap.className='ai-tablewrap';
  const table=document.createElement('table');table.className='ai-table';
  table.innerHTML='<thead><tr><th>STT</th><th>Sản phẩm</th><th>Tồn kho</th><th>Nhu cầu dự báo</th><th>Mô hình</th><th>MAE</th><th>Kết luận</th><th>Đề xuất</th></tr></thead>';
  const tb=document.createElement('tbody');
  rows.forEach((x,i)=>{
    const tr=document.createElement('tr');
    const cells=[
      String(i+1),
      (x.name||'')+' · #'+(x.product_id||'')+(x.barcode?' · '+x.barcode:''),
      x.stock==null?'–':fmt(x.stock),
      x.total==null?'–':fmt(x.total),
      x.model||'–',
      x.mae==null?'–':fmt(x.mae),
      x.conclusion||statusLabel(x.status),
      x.suggestion||''
    ];
    cells.forEach(v=>{const td=document.createElement('td');td.textContent=v;tr.append(td);});
    tb.append(tr);
  });
  if(!rows.length){const tr=document.createElement('tr');const td=document.createElement('td');td.colSpan=8;td.className='ai-empty';td.textContent='Không có sản phẩm khớp bộ lọc.';tr.append(td);tb.append(tr);}
  table.append(tb);wrap.append(table);
  $('aiAllResult').replaceChildren(wrap);
}
$('aiAllFilter')?.addEventListener('change',renderBulk);
$('aiAllSearch')?.addEventListener('input',renderBulk);
function paintBulk(data,mode){
 bulkRows=Array.isArray(data.rows)?data.rows:[];
 const ov=$('aiAllOverview');
 const cards=[
  ['Tổng số sản phẩm',data.total_products],
  ['Dự báo thành công',data.success_count],
  ['Thiếu dữ liệu',data.skipped_count],
  ['Cần nhập hàng',data.reorder_count],
  ['Đủ tồn kho',data.sufficient_count],
  ['Cần theo dõi',data.watch_count]
 ];
 ov.hidden=false;
 ov.replaceChildren(...cards.map(([k,v])=>{const d=document.createElement('div');d.className='ai-stat';const s=document.createElement('span');s.textContent=k;const strong=document.createElement('strong');strong.textContent=fmt(v||0);d.append(s,strong);return d;}));
 $('aiAllFilters').hidden=false;
 renderBulk();
 const prog=$('aiAllProgress')||$('aiProgress');
 prog.textContent=mode==='saved'
  ?('Đang xem dự báo đã lưu ngày '+(data.forecast_date||'')+': '+data.success_count+'/'+data.total_products+' sản phẩm có kết quả.')
  :('Hoàn tất lần chạy hiện tại: '+data.success_count+'/'+data.total_products+' thành công. Engine: '+(data.engine||'php_baseline')+'.');
}
$('aiRunAll')?.addEventListener('click',async()=>{
 const btn=$('aiRunAll');btn.disabled=true;
 const prog=$('aiAllProgress')||$('aiProgress');
 prog.textContent='Đang chạy dự báo cho toàn bộ sản phẩm…';
 $('aiAllResult').textContent='';
 $('aiAllOverview').hidden=true;$('aiAllFilters').hidden=true;
 bulkRows=[];
 try{const res=await fetch('api/forecast_all.php',{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json','X-CSRF-Token':<?=json_encode(sales_csrf_token())?>},body:JSON.stringify({days:Number($('aiDays').value),method:$('aiMethod').value})});const data=await res.json();if(!res.ok||!data.ok)throw new Error(data.message||'Không thể dự báo hàng loạt.');
 paintBulk(data,'run');
 }catch(e){prog.textContent='Không thể dự báo tất cả: '+(e.message||'Có lỗi xảy ra.');}finally{btn.disabled=false;}
});
function upsertSavedRow(data){
  const savedList=$('aiSavedRows');
  if(!savedList||!data.future||!data.future.length)return;
  const id=String(data.product.product_id);
  const model=data.model||'';
  [...savedList.querySelectorAll('tr')].forEach(row=>{if(row.querySelector('.ai-empty')||(row.dataset.productId===id&&row.dataset.model===model))row.remove();});
  const row=document.createElement('tr');
  row.className='ai-saved-row';row.tabIndex=0;row.dataset.productId=id;row.dataset.model=model;
  const nameCell=document.createElement('td');const wrap=document.createElement('span');wrap.className='v611-product-name';
  const img=document.createElement('img');img.className='v611-product-thumb';img.src=data.product.image||'assets/img/product-placeholder.svg';img.alt='';img.width=46;img.height=46;img.onerror=function(){this.onerror=null;this.src='assets/img/product-placeholder.svg';};
  const nm=document.createElement('span');nm.textContent=data.product.product_name;wrap.append(img,nm);nameCell.append(wrap);row.append(nameCell);
  [model,data.future[0].date+' → '+data.future[data.future.length-1].date,fmt(data.total),data.reorder>0?'Nên nhập '+fmt(data.reorder):'Chưa cần nhập'].forEach(value=>{const cell=document.createElement('td');cell.textContent=value;row.append(cell);});
  savedList.prepend(row);
}
function closeSavedDetail(){
  const detail=$('aiSavedDetail'),list=$('aiSavedList');
  if(detail)detail.hidden=true;
  if(list)list.hidden=false;
}
async function openSavedDetail(productId,model){
  const list=$('aiSavedList'),detail=$('aiSavedDetail'),st=$('aiSavedDetailStatus');
  if(!productId)return;
  if(st)st.textContent='Đang tải dự báo đã lưu…';
  if(detail)detail.hidden=false;
  if(list)list.hidden=true;
  try{
    const params={product_id:productId,days:'30',method:'auto',view:'saved'};
    if(model)params.model=model;
    const response=await fetch('api/forecast.php?'+new URLSearchParams(params),{credentials:'same-origin'});
    const data=await response.json();
    if(!response.ok||!data.ok)throw new Error(data.message||'Không có dự báo đã lưu.');
    const advice=data.insights||{};
    if($('aiSavedProductMeta'))$('aiSavedProductMeta').textContent=(data.product.product_name||'')+' · #'+data.product.product_id+' · ngày lưu '+(data.future&&data.future[0]?data.future[0].date:'');
    if($('aiSavedAdviceTitle'))$('aiSavedAdviceTitle').textContent=advice.title||'';
    if($('aiSavedAdviceSummary'))$('aiSavedAdviceSummary').textContent=advice.summary||'';
    if($('aiSavedAdviceActions'))$('aiSavedAdviceActions').replaceChildren(...(advice.actions||[]).map(a=>{const li=document.createElement('li');li.textContent=a;return li;}));
    if($('aiSavedMeta'))$('aiSavedMeta').textContent='Mô hình: '+(data.model||'–')+' · MAE: '+fmt(data.mae)+(data.training_start?' · Huấn luyện: '+data.training_start+' → '+data.training_end:'');
    if($('aiSavedDetailRows'))$('aiSavedDetailRows').replaceChildren(...(data.future||[]).map(r=>{const tr=document.createElement('tr');const a=document.createElement('td'),b=document.createElement('td');a.textContent=r.date;b.textContent=fmt(r.quantity);tr.append(a,b);return tr;}));
    if(st)st.textContent='Đang xem dữ liệu đã lưu, không chạy lại mô hình.';
  }catch(e){
    if(st)st.textContent=e.message||'Không tải được dự báo đã lưu.';
  }
}
$('aiSavedRows')?.addEventListener('click',e=>{
  const tr=e.target.closest('tr.ai-saved-row');if(!tr||tr.querySelector('.ai-empty'))return;
  openSavedDetail(tr.dataset.productId,tr.dataset.model||'');
});
$('aiSavedRows')?.addEventListener('keydown',e=>{
  if(e.key!=='Enter'&&e.key!==' ')return;
  const tr=e.target.closest('tr.ai-saved-row');if(!tr)return;
  e.preventDefault();openSavedDetail(tr.dataset.productId,tr.dataset.model||'');
});
$('aiSavedClose')?.addEventListener('click',closeSavedDetail);
$('aiViewAllSaved')?.addEventListener('click',async()=>{
 const btn=$('aiViewAllSaved');if(btn)btn.disabled=true;
 const prog=$('aiAllProgress')||$('aiProgress');
 prog.textContent='Đang tải dự báo đã lưu trong ngày…';
 try{
  const res=await fetch('api/forecast_all.php?'+new URLSearchParams({days:String($('aiDays').value||7)}),{credentials:'same-origin'});
  const data=await res.json();
  if(!res.ok||!data.ok)throw new Error(data.message||'Không tải được dự báo đã lưu.');
  paintBulk(data,'saved');
 }catch(e){prog.textContent=e.message||'Không tải được dự báo đã lưu.';}
 finally{if(btn)btn.disabled=false;}
});
})();
</script></body></html>
