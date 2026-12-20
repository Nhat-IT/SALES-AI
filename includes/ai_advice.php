<?php
declare(strict_types=1);
/**
 * Interpret sales demand forecasts as inventory actions.
 * No purchasing takes place here; calculations use the current stock level and
 * safety stock, without assuming any inbound purchase order or supplier lead time.
 */
function sales_ai_business_advice(array $product, array $future, array $history, float $mae): array {
    $stock = max(0, (int)($product['stock_quantity'] ?? 0));
    $safety = max(0, (int)($product['min_stock'] ?? 0));
    $unit = trim((string)($product['unit'] ?? ''));
    $unit = $unit !== '' ? ' '.$unit : ' đơn vị';
    $horizon = count($future);
    $total = 0.0;
    $cumulative = 0.0;
    $lowDay = $stock <= $safety ? 'hiện tại' : null;
    $outDay = $stock === 0 ? 'hiện tại' : null;
    foreach ($future as $row) {
        $qty = max(0.0, (float)($row['quantity'] ?? 0));
        $total += $qty;
        $cumulative += $qty;
        $day = (string)($row['date'] ?? '');
        if ($lowDay === null && $stock - $cumulative <= $safety) $lowDay = $day;
        if ($outDay === null && $stock - $cumulative <= 0) $outDay = $day;
    }
    $required = max(0, (int)ceil($total + $safety - $stock));
    $projectedRemaining = $stock - $total;
    $dailyAvg = $horizon > 0 ? $total / $horizon : 0.0;
    $format = static fn(float $v): string => number_format($v, $v == floor($v) ? 0 : 1, ',', '.');
    $fmtDay = static function (?string $day): string {
        if ($day === null || $day === 'hiện tại') return 'ngay hiện tại';
        try { return (new DateTimeImmutable($day))->format('d/m/Y'); }
        catch (Exception $e) { return 'trong kỳ dự báo'; }
    };
    $actions = [];
    if ($required > 0) {
        $actions[] = 'Dự kiến nhập thêm '.$format((float)$required).$unit.' để đáp ứng nhu cầu '.$horizon.' ngày và duy trì tồn kho tối thiểu.';
        if ($stock <= 0 && $total > 0) {
            $level = 'urgent';
            $title = 'Cần bổ sung hàng ngay';
            $summary = 'Sản phẩm hiện đã hết hàng, trong khi nhu cầu '.$horizon.' ngày tới dự kiến là '.$format($total).$unit.'.';
        } elseif ($lowDay !== null) {
            $level = 'warning';
            $title = 'Nên lên kế hoạch nhập bổ sung';
            $summary = $lowDay === 'hiện tại'
                ? 'Tồn kho hiện tại đã chạm hoặc thấp hơn mức dự trữ tối thiểu.'
                : 'Tồn kho dự kiến chạm mức dự trữ tối thiểu vào '.$fmtDay($lowDay).'.';
        } else {
            $level = 'warning';
            $title = 'Cần bổ sung hàng dự trữ';
            $summary = 'Nhu cầu dự kiến có thể làm lượng hàng dự trữ xuống thấp trong kỳ dự báo.';
        }
        if ($outDay !== null && $total > 0) {
            $actions[] = 'Ưu tiên kiểm tra khả năng cung ứng: tồn kho có thể hết '.($outDay === 'hiện tại' ? 'ngay hiện tại' : 'vào '.$fmtDay($outDay)).' nếu tốc độ bán đúng như dự báo.';
        }
        $actions[] = 'Kiểm tra phiếu nhập đang chờ và thời gian giao hàng trước khi đặt thêm để tránh nhập trùng.';
    } else {
        $level = 'good';
        $title = 'Chưa cần nhập thêm';
        $summary = 'Tồn kho hiện tại đủ đáp ứng nhu cầu dự kiến trong '.$horizon.' ngày tới và vẫn duy trì mức dự trữ tối thiểu.';
        $actions[] = 'Tiếp tục theo dõi lượng bán và kiểm tra lại dự báo khi có giao dịch mới.';
        if ($total > 0 && $stock > $total * 2 + $safety) {
            $actions[] = 'Lượng tồn đang cao so với nhu cầu dự kiến; nên hạn chế nhập thêm sản phẩm này.';
        }
    }
    if ($total == 0.0) {
        $actions[] = 'Chưa ghi nhận nhu cầu dự kiến trong kỳ; cần xem lại hoạt động bán và kế hoạch kinh doanh trước khi nhập số lượng lớn.';
    } elseif ($dailyAvg > 0 && $mae > max(2.0, 0.75 * $dailyAvg)) {
        $actions[] = 'Nhu cầu bán có biến động đáng kể; nên đối chiếu tình hình thực tế và cân nhắc nhập thành nhiều đợt.';
    }
    $recent7 = array_sum(array_slice($history, -7));
    $prior7 = array_sum(array_slice($history, -14, 7));
    $trend = null;
    if (count($history) >= 14 && $prior7 >= 5 && abs($recent7 - $prior7) / $prior7 >= 0.25) {
        $trend = $recent7 > $prior7 ? 'Lượng bán 7 ngày gần đây tăng so với tuần trước.' : 'Lượng bán 7 ngày gần đây giảm so với tuần trước.';
    }
    return [
        'level'=>$level,
        'title'=>$title,
        'summary'=>$summary,
        'actions'=>array_slice($actions, 0, 4),
        'trend'=>$trend,
        'metrics'=>[
            'expected_remaining'=>round($projectedRemaining, 2),
            'suggested_order'=>$required,
            'low_stock_date'=>$lowDay === 'hiện tại' ? null : $lowDay,
            'stockout_date'=>$outDay === 'hiện tại' ? null : $outDay,
            'current_low_stock'=>$stock <= $safety,
        ],
    ];
}
