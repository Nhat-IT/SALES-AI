<?php
declare(strict_types=1);
/**
 * On-demand AI for one product in the authenticated store.
 * The browser NEVER supplies a store_id: tenant scope comes from the verified session.
 */
require_once dirname(__DIR__).'/includes/permissions.php';
require_once dirname(__DIR__).'/includes/ai_forecast.php';
require_once dirname(__DIR__).'/includes/ai_python.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

final class AiRunPublicException extends RuntimeException {}

function ai_run_reply(int $status, array $body): never {
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    ai_run_reply(405, ['ok'=>false, 'message'=>'Chỉ hỗ trợ POST.']);
}
if (!sales_authorized()) ai_run_reply(401, ['ok'=>false, 'message'=>'Vui lòng đăng nhập lại.']);
if (!in_array(sales_role(), ['store_admin','manager'], true)) {
    ai_run_reply(403, ['ok'=>false,'message'=>'Bạn không có quyền chạy dự báo AI.']);
}
if (!empty($_SESSION['must_change_password']) || empty($_SESSION['pin_is_set']) || sales_session_locked()) {
    ai_run_reply(423, ['ok'=>false,'message'=>'Vui lòng hoàn tất xác thực hoặc mở khóa phiên.']);
}
if (($_SESSION['store_status'] ?? '') !== 'active') {
    ai_run_reply(403, ['ok'=>false,'message'=>'Cửa hàng tạm khóa không thể chạy AI.']);
}
$storeId = sales_store_id();
if (!$storeId) ai_run_reply(403, ['ok'=>false,'message'=>'Không xác định được cửa hàng đăng nhập.']);

try {
    $request = json_decode((string)file_get_contents('php://input'), true, 16, JSON_THROW_ON_ERROR);
    if (!is_array($request)) throw new InvalidArgumentException('Yêu cầu không hợp lệ.');
    if (!sales_check_csrf((string)($request['csrf'] ?? ''))) {
        ai_run_reply(419, ['ok'=>false, 'message'=>'Phiên xác thực đã hết hạn. Hãy tải lại trang.']);
    }
    $productId = filter_var($request['product_id'] ?? null, FILTER_VALIDATE_INT,
        ['options'=>['min_range'=>1]]);
    if (!$productId) throw new InvalidArgumentException('Vui lòng chọn sản phẩm hợp lệ.');
    $pdo = sales_db();
    $q = $pdo->prepare('SELECT product_id FROM products WHERE store_id=? AND product_id=? AND status=1');
    $q->execute([$storeId, $productId]);
    if (!$q->fetchColumn()) ai_run_reply(404, ['ok'=>false,'message'=>'Không tìm thấy sản phẩm thuộc cửa hàng hiện tại.']);

    $tz = new DateTimeZone('Asia/Ho_Chi_Minh');
    $today = (new DateTimeImmutable('today', $tz))->format('Y-m-d');
    $last = (new DateTimeImmutable($today, $tz))->modify('+29 days')->format('Y-m-d');
    $cached = $pdo->prepare("SELECT model_name, MIN(evaluation_metric) AS mae,
               COUNT(*) AS n, MIN(period_start) AS first_day, MAX(period_start) AS last_day
       FROM forecasts
       WHERE store_id=? AND product_id=? AND forecast_date=?
         AND model_name IN ('RandomForestRegressor','MovingAverage7','WeeklySeasonal7')
       GROUP BY model_name HAVING n=30 AND first_day=? AND last_day=?
       ORDER BY mae ASC LIMIT 1");
    $cachedArgs = [$storeId, $productId, $today, $today, $last];
    $auditCache = $pdo->prepare("SELECT audit_id FROM audit_events WHERE store_id=? AND target_type='product'
        AND target_id=? AND action IN ('ai_forecast_run','ai_forecast_saved') AND occurred_at>=? AND occurred_at<?
        ORDER BY audit_id DESC LIMIT 1");
    $auditCache->execute([$storeId,$productId,$today,(new DateTimeImmutable($today, $tz))->modify('+1 day')->format('Y-m-d')]);
    $cached->execute($cachedArgs);
    if ($auditCache->fetchColumn() && ($ready = $cached->fetch())) {
        ai_run_reply(200, ['ok'=>true,'cached'=>true,'saved'=>true,
            'model'=>$ready['model_name'], 'message'=>'Đã sử dụng dự báo lưu hôm nay.']);
    }

    if (session_status() === PHP_SESSION_ACTIVE) session_write_close();

    $private = trim((string)(getenv('SALES_AI_PRIVATE_DIR') ?: ''));
    if ($private === '') {
        $private = rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'sales_ai_ai_private';
    }
    if (!is_dir($private) && !@mkdir($private, 0700, true) && !is_dir($private)) {
        throw new AiRunPublicException('Không tạo được thư mục tạm cho AI.');
    }
    $lockPath = $private . DIRECTORY_SEPARATOR . 'run_'.$storeId.'_'.$productId.'.lock';
    $lock = @fopen($lockPath, 'c');
    if ($lock === false) throw new AiRunPublicException('Không mở được khóa tác vụ AI.');
    $successResponse = null;
    try {
        if (!flock($lock, LOCK_EX | LOCK_NB)) {
            throw new LogicException('Sản phẩm đang được dự báo ở một yêu cầu khác. Vui lòng thử lại.');
        }
        $series = ai_daily_series($pdo, $storeId, $productId, 180);
        if ($series['forecast_date'] !== $today) {
            throw new AiRunPublicException('Ngày hệ thống thay đổi khi dự báo. Vui lòng chạy lại.');
        }
        if (array_sum($series['history']) <= 0) {
            throw new InvalidArgumentException('Sản phẩm chưa có đơn hàng đã hoàn tất và thanh toán trong 180 ngày. Chưa đủ dữ liệu để dự báo.');
        }

        if (!ai_enough_history($series['history'])) {
            throw new InvalidArgumentException('Chưa đủ 35 ngày dữ liệu bán hàng để đánh giá dự báo.');
        }

        $model = null;
        $mae = null;
        $values = null;
        $source = 'python';
        $pythonError = null;
        try {
            $input = [
                'schema'=>'sales-ai-ai-v1',
                'store_id'=>$storeId,
                'first_date'=>$series['dates'][0],
                'forecast_date'=>$today,
                'items'=>[[
                    'product_id'=>$productId,
                    'name'=>'Sản phẩm '.$productId,
                    'series'=>$series['history'],
                ]],
            ];
            $rawTimeout = (int)(getenv('SALES_AI_TIMEOUT_SECONDS') ?: 60);
            $result = ai_invoke_python($input, $rawTimeout);
            if ((int)($result['store_id'] ?? 0) !== $storeId || ($result['forecast_date'] ?? '') !== $today) {
                throw new RuntimeException('Kết quả AI không khớp cửa hàng hoặc ngày.');
            }
            if (!is_array($result['items'] ?? null) || count($result['items']) !== 1) {
                throw new RuntimeException('Python không trả về dự báo cho sản phẩm.');
            }
            $parsed = ai_validate_python_item($result['items'][0]);
            if ($parsed['product_id'] !== $productId) {
                throw new RuntimeException('product_id không khớp.');
            }
            $model = $parsed['model'];
            $mae = $parsed['mae'];
            $values = $parsed['daily'];
        } catch (Throwable $e) {
            $pythonError = $e->getMessage();
            error_log('SALES AI python fallback: '.$pythonError);
            if (count($series['history']) < 35) {
                throw new InvalidArgumentException('Lịch sử chưa đủ dài để đánh giá MAE 14 ngày.');
            }
            $best = ai_baseline_best($series['history'], 30, 'auto');
            $model = $best['model'];
            $mae = (float)$best['mae'];
            $values = $best['daily'];
            $source = 'php_baseline';
        }

        $pdo->beginTransaction();
        try {
            $check = $pdo->prepare("SELECT p.product_id FROM products p
               JOIN stores s ON s.store_id=p.store_id
               WHERE p.store_id=? AND p.product_id=? AND p.status=1 AND s.status='active' FOR UPDATE");
            $check->execute([$storeId, $productId]);
            if (!$check->fetchColumn()) throw new AiRunPublicException('Cửa hàng hoặc sản phẩm không còn hoạt động.');
            ai_save_forecast_rows($pdo, $storeId, $productId, $today, $model, (float)$mae, $values, $tz);
            sales_audit('ai_forecast_run',$storeId,'product',$productId,
                ['model'=>$model,'mae'=>(float)$mae,'horizon'=>30,'source'=>$source],true);
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
        $successResponse = [
            'ok'=>true,'cached'=>false,'saved'=>true,'model'=>$model,'mae'=>(float)$mae,
            'source'=>$source,
            'message'=>$source==='python'
                ? 'Đã chạy mô hình và lưu 30 ngày dự báo cho cửa hàng hiện tại.'
                : 'Python không sẵn sàng; đã lưu dự báo baseline ('.$model.') theo MAE 14 ngày.',
        ];
    } finally {
        @flock($lock, LOCK_UN);
        fclose($lock);
    }
    ai_run_reply(200, $successResponse);
} catch (InvalidArgumentException|JsonException $e) {
    ai_run_reply(422, ['ok'=>false,'message'=>$e->getMessage()]);
} catch (LogicException $e) {
    ai_run_reply(409, ['ok'=>false,'message'=>$e->getMessage()]);
} catch (Throwable $e) {
    error_log('SALES AI one-click forecast: '.$e->getMessage());
    $msg = $e instanceof AiRunPublicException
        ? $e->getMessage()
        : 'Dự báo hiện chưa thực hiện được. Vui lòng thử lại sau hoặc liên hệ quản trị hệ thống.';
    ai_run_reply(500, ['ok'=>false,'message'=>$msg]);
}
