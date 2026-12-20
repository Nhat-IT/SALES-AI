<?php
declare(strict_types=1);
require_once __DIR__.'/includes/permissions.php';
require_super_admin();
$pdo=sales_db();header('Cache-Control: no-store');
$stats=$pdo->query("SELECT COUNT(*) total,COALESCE(SUM(status='active'),0) active,COALESCE(SUM(status='suspended'),0) suspended,COALESCE(SUM(status IN ('closed','')),0) closed FROM stores")->fetch();
$users=(int)$pdo->query("SELECT COUNT(*) FROM users WHERE role='store_admin'")->fetchColumn();
$period=(string)($_GET['period']??'7d');if(!in_array($period,['7d','month','quarter','year'],true))$period='7d';
$tz=new DateTimeZone('Asia/Ho_Chi_Minh');$now=new DateTimeImmutable('now',$tz);
$start=match($period){
  'month'=>new DateTimeImmutable($now->format('Y-m-01 00:00:00'),$tz),
  'quarter'=>new DateTimeImmutable($now->format('Y-').sprintf('%02d',intdiv((int)$now->format('n')-1,3)*3+1).'-01 00:00:00',$tz),
  'year'=>new DateTimeImmutable($now->format('Y-01-01 00:00:00'),$tz),
  default=>$now->setTime(0,0)->modify('-6 days')
};
$end=$now->setTime(0,0)->modify('+1 day');
$monthly=in_array($period,['quarter','year'],true);
$step=new DateInterval($monthly?'P1M':'P1D');
$runningStmt=$pdo->prepare('SELECT COUNT(*) FROM stores WHERE created_at < ?');
$runningStmt->execute([$start->format('Y-m-d H:i:s')]);$running=(int)$runningStmt->fetchColumn();
$countStmt=$pdo->prepare('SELECT COUNT(*) FROM stores WHERE created_at >= ? AND created_at < ?');
$points=[];$cursor=$start;
while($cursor<$end && count($points)<40){
  $next=$cursor->add($step);
  if($next>$end)$next=$end;
  $countStmt->execute([$cursor->format('Y-m-d H:i:s'),$next->format('Y-m-d H:i:s')]);
  $new=(int)$countStmt->fetchColumn();$running+=$new;
  $points[]=['label'=>$monthly?$cursor->format('m/Y'):$cursor->format('d/m'),'full'=>$cursor->format('d/m/Y'),'total'=>$running,'new'=>$new];
  $cursor=$next;
}
$max=max(1,...array_column($points,'new'));
$maxAxis=max(4,(int)ceil($max/4)*4);
$lineW=900;$lineH=255;$graphTop=42;$graphBottom=194;$graphLeft=46;$graphRight=865;
$lineData=[];
foreach($points as $i=>$point){
 $x=$graphLeft+(count($points)>1?($graphRight-$graphLeft)*$i/(count($points)-1):0);
 $y=$graphBottom-($graphBottom-$graphTop)*$point['new']/$maxAxis;
 $lineData[]=['x'=>(int)round($x),'y'=>(int)round($y),'point'=>$point];
}
$linePath=implode(' ',array_map(fn($d)=>$d['x'].','.$d['y'],$lineData));

function root_h(mixed $v):string{return sales_escape((string)$v);}
?><!doctype html>
<html lang="<?=sales_locale()?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?=ui('Tổng quan hệ thống','System dashboard')?> | SALES AI</title>
<link rel="stylesheet" href="assets/css/style.css"><link rel="stylesheet" href="assets/css/root_admin.css?v=20261122a"><link rel="stylesheet" href="assets/css/session_extras.css?v=20261122gd2font"><link rel="stylesheet" href="assets/css/phase2_charts.css?v=4"></head>
<body><div class="app-container"><?php include __DIR__.'/includes/sidebar.php';?><main class="main-content"><?php include __DIR__.'/includes/header.php';?>
<div class="root-content"><section class="root-hero"><div><span class="root-eyebrow">SALES AI · ROOT ADMIN</span><h2><?=ui('Tổng quan toàn hệ thống','System overview')?></h2><p><?=ui('Theo dõi tăng trưởng số cửa hàng và hoạt động quản trị tập trung.','Track store growth and central management.')?></p></div><div class="root-hero-actions"><time id="salesDashboardLiveClock"></time><a class="sales-action" href="root_preview.php"><?=ui('Xem thử giao diện cửa hàng','Preview store interface')?> →</a></div></section>
<div class="root-metrics"><?php foreach([['Tổng cửa hàng','Total stores',$stats['total']],['Đang hoạt động','Active stores',$stats['active']],['Tạm khóa','Suspended stores',$stats['suspended']],['Đã đóng cửa','Closed stores',$stats['closed']],['Tài khoản chủ cửa hàng','Store owner accounts',$users]] as [$vi,$en,$n]):?><section class="panel"><span><?=ui($vi,$en)?></span><strong><?=root_h($n)?></strong></section><?php endforeach;?></div>
<div class="root-panel-grid"><section class="root-panel-chart sales-growth-chart"><div class="sales-chart-heading"><h2><?=ui('Cửa hàng mở mới','New stores created')?></h2><form method="get" class="sales-chart-period" aria-label="<?=ui('Chọn khoảng thời gian','Select period')?>"><label for="growthPeriod"><?=ui('Xem theo','Period')?></label><select name="period" id="growthPeriod" onchange="this.form.submit()"><option value="7d" <?=$period==='7d'?'selected':''?>><?=ui('7 ngày','7 days')?></option><option value="month" <?=$period==='month'?'selected':''?>><?=ui('Tháng','Month')?></option><option value="quarter" <?=$period==='quarter'?'selected':''?>><?=ui('Quý','Quarter')?></option><option value="year" <?=$period==='year'?'selected':''?>><?=ui('Năm','Year')?></option></select><noscript><button type="submit"><?=ui('Xem','View')?></button></noscript></form></div>
<div class="sales-chart-scroll"><svg class="sales-growth-line" viewBox="0 0 900 255" role="img" aria-label="<?=ui('Biểu đồ đường số cửa hàng tạo mới theo kỳ','Line chart of new stores per period')?>" xmlns="http://www.w3.org/2000/svg">
<?php for($tick=0;$tick<=4;$tick++):$gridY=$graphBottom-($graphBottom-$graphTop)*$tick/4;?><line x1="<?=$graphLeft?>" y1="<?=$gridY?>" x2="<?=$graphRight?>" y2="<?=$gridY?>" class="sales-growth-grid"/><text x="<?=($graphLeft-9)?>" y="<?=($gridY+4)?>" text-anchor="end" class="sales-growth-axis"><?=(int)($maxAxis*$tick/4)?></text><?php endfor;?>
<polyline points="<?=root_h($linePath)?>" fill="none" class="sales-growth-path"/>
<?php foreach($lineData as $i=>$d):$p=$d['point'];$tip=$p['full'].' — '.ui('Cửa hàng tạo mới','New stores').': '.$p['new'];?><g tabindex="0" role="img" aria-label="<?=root_h($tip)?>"><circle cx="<?=$d['x']?>" cy="<?=$d['y']?>" r="6" class="sales-growth-dot" data-chart-tip="<?=root_h($tip)?>"></circle><text class="sales-growth-count" x="<?=$d['x']?>" y="<?=($d['y']-13)?>" text-anchor="middle"><?=root_h($p['new'])?></text></g><?php if(count($points)<=12 || $i%max(1,(int)ceil(count($points)/9))===0 || $i===count($points)-1):?><text x="<?=$d['x']?>" y="228" text-anchor="middle" class="sales-growth-axis"><?=root_h($p['label'])?></text><?php endif;?><?php endforeach;?></svg></div><div class="sales-chart-legend"><span class="sales-chart-legend-line"></span><?=ui('Số cửa hàng được tạo trong kỳ được chọn','Number of stores created in the selected period')?></div></section>
<section class="root-panel-chart"><h2><?=ui('Phân bố trạng thái cửa hàng','Store status distribution')?></h2><div class="root-chart-bars" role="img" aria-label="Store status chart"><?php $total=max(1,(int)$stats['total']);foreach([['Đang mở','Open',$stats['active']],['Tạm khóa','Suspended',$stats['suspended']],['Đã đóng','Closed',$stats['closed']]] as [$vi,$en,$count]):?><div class="root-chart-bar" data-chart-tip="<?=root_h(ui($vi,$en).': '.$count)?>"><strong><?=root_h($count)?></strong><div class="bar" style="--bar-h:<?=max(4,(int)round((int)$count/$total*170))?>px"></div><small><?=ui($vi,$en)?></small></div><?php endforeach;?></div></section></div>
<div class="root-panel-grid" style="margin-top:18px"><a class="root-route-card" href="root_stores.php"><strong>＋ <?=ui('Quản lý cửa hàng','Store management')?></strong><span><?=ui('Tạo cửa hàng, tạo chủ cửa hàng, khóa và mở lại.','Create stores, add owners, suspend and reopen.')?></span></a><a class="root-route-card" href="root_activity.php"><strong>☷ <?=ui('Lịch sử hoạt động','Activity history')?></strong><span><?=ui('Lọc đăng nhập, thao tác quan trọng và xuất CSV.','Filter sign-ins, important actions, and export CSV.')?></span></a><a class="root-route-card" href="root_backups.php"><strong>▣ <?=ui('Sao lưu & khôi phục','Backup & restore')?></strong><span><?=ui('Sao lưu mã hóa và khôi phục an toàn dữ liệu thiếu.','Encrypted backups and safe recovery of missing records.')?></span></a><a class="root-route-card" href="root_preview.php"><strong>▦ <?=ui('Xem thử giao diện','Interface preview')?></strong><span><?=ui('Chế độ xem thử không có dữ liệu hoặc quyền chỉnh sửa.','Read-only preview without store data.')?></span></a></div></div>
<?php include __DIR__.'/includes/footer.php';?></main></div><script src="assets/js/main.js"></script><script src="assets/js/chart_tooltips.js"></script><script src="assets/js/dashboard_clock.js" defer></script></body></html>
