<?php
declare(strict_types=1);

/** Invoke tools/train_ai_forecasts.py with a validated JSON payload. */
function ai_invoke_python(array $payload, int $timeoutSeconds = 60): array
{
    $root = dirname(__DIR__);
    $private = trim((string)(getenv('SALES_AI_PRIVATE_DIR') ?: ''));
    if ($private === '') {
        $private = rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'sales_ai_ai_private';
    }
    if (!is_dir($private) && !@mkdir($private, 0700, true) && !is_dir($private)) {
        throw new RuntimeException('Không tạo được thư mục tạm cho AI.');
    }
    $privateReal = realpath($private);
    $docroots = [$root, (string)($_SERVER['DOCUMENT_ROOT'] ?? '')];
    foreach ($docroots as $docroot) {
        $actual = $docroot === '' ? false : realpath($docroot);
        if ($actual && $privateReal && str_starts_with(
            strtolower(str_replace('\\', '/', $privateReal)) . '/',
            strtolower(rtrim(str_replace('\\', '/', $actual), '/')) . '/'
        )) {
            throw new RuntimeException('Thư mục tạm AI phải nằm ngoài thư mục public của website.');
        }
    }
    if (!function_exists('proc_open')) {
        throw new RuntimeException('Máy chủ PHP chưa bật proc_open để khởi chạy Python.');
    }
    $python = trim((string)(getenv('SALES_PYTHON_BIN') ?: (PHP_OS_FAMILY === 'Windows' ? 'py' : 'python3')));
    if ($python === '') {
        throw new RuntimeException('Chưa cấu hình trình thông dịch Python.');
    }
    $script = $root . DIRECTORY_SEPARATOR . 'tools' . DIRECTORY_SEPARATOR . 'train_ai_forecasts.py';
    if (!is_file($script)) {
        throw new RuntimeException('Không tìm thấy tệp huấn luyện Python.');
    }
    $timeout = max(10, min(300, $timeoutSeconds));
    $files = [];
    try {
        foreach (['in', 'out', 'stdout', 'stderr'] as $kind) {
            $path = @tempnam($private, 'ai_'.$kind.'_');
            if ($path === false) {
                throw new RuntimeException('Không tạo được file tạm AI.');
            }
            $files[$kind] = $path;
        }
        $json = json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        if (file_put_contents($files['in'], $json, LOCK_EX) === false) {
            throw new RuntimeException('Không lưu được dữ liệu đầu vào cho AI.');
        }
        $cmd = [$python, $script, $files['in'], $files['out'], '--limit', '0'];
        $spec = [0=>['pipe','r'], 1=>['file',$files['stdout'],'w'], 2=>['file',$files['stderr'],'w']];
        $pipes = [];
        $proc = @proc_open($cmd, $spec, $pipes, $root, null, ['bypass_shell'=>true]);
        if (!is_resource($proc)) {
            throw new RuntimeException('Không khởi động được Python.');
        }
        if (isset($pipes[0]) && is_resource($pipes[0])) {
            fclose($pipes[0]);
        }
        $start = microtime(true);
        $exit = -1;
        $didTimeout = false;
        do {
            $status = proc_get_status($proc);
            if (!$status['running']) {
                $exit = (int)$status['exitcode'];
                break;
            }
            if ((microtime(true) - $start) >= $timeout) {
                $didTimeout = true;
                proc_terminate($proc);
                break;
            }
            usleep(150000);
        } while (true);
        $closed = proc_close($proc);
        if ($exit < 0) {
            $exit = $closed;
        }
        if ($didTimeout) {
            throw new RuntimeException('Python vượt thời gian cho phép.');
        }
        if ($exit !== 0) {
            $err = (string)@file_get_contents($files['stderr']);
            error_log('SALES AI Python exited '.$exit.': '.substr($err, 0, 1800));
            throw new RuntimeException('Không chạy được mô hình Python.');
        }
        $resultRaw = (string)@file_get_contents($files['out']);
        if ($resultRaw === '' || strlen($resultRaw) > 8_000_000) {
            throw new RuntimeException('File kết quả AI rỗng hoặc không hợp lệ.');
        }
        $result = json_decode($resultRaw, true, 128, JSON_THROW_ON_ERROR);
        if (!is_array($result) || ($result['schema'] ?? '') !== 'sales-ai-ai-results-v1') {
            throw new RuntimeException('Kết quả AI không đúng schema.');
        }
        return $result;
    } finally {
        foreach ($files as $file) {
            if (is_file($file)) {
                @unlink($file);
            }
        }
    }
}

function ai_validate_python_item(array $item): array
{
    $allowed = ['RandomForestRegressor', 'MovingAverage7', 'WeeklySeasonal7'];
    $model = (string)($item['model_name'] ?? '');
    $values = $item['daily'] ?? null;
    $mae = $item['evaluation_metric'] ?? null;
    $productId = (int)($item['product_id'] ?? 0);
    if ($productId < 1
        || !in_array($model, $allowed, true)
        || !is_array($values) || count($values) !== 30
        || !is_numeric($mae) || !is_finite((float)$mae)
        || (float)$mae < 0 || (float)$mae > 1_000_000) {
        throw new RuntimeException('Kết quả dự báo không hợp lệ.');
    }
    foreach ($values as $v) {
        if (!is_numeric($v) || !is_finite((float)$v) || (float)$v < 0 || (float)$v > 1e8) {
            throw new RuntimeException('Số lượng dự báo không hợp lệ.');
        }
    }
    $wape = $item['wape'] ?? null;
    $wapeVal = is_numeric($wape) && is_finite((float)$wape) ? round((float)$wape, 4) : null;
    return [
        'product_id' => $productId,
        'model' => $model,
        'mae' => round((float)$mae, 4),
        'wape' => $wapeVal,
        'daily' => array_map(static fn($v) => round((float)$v, 2), array_values($values)),
        'compared_mae' => is_array($item['validation_mae'] ?? null) ? $item['validation_mae'] : [],
        'rf_eligible' => !empty($item['rf_eligible']),
        'positive_days' => (int)($item['positive_days'] ?? 0),
        'train_days' => (int)($item['train_days'] ?? 166),
    ];
}

function ai_save_forecast_rows(PDO $pdo, int $storeId, int $productId, string $today, string $model, float $mae, array $values, DateTimeZone $tz): void
{
    $delete = $pdo->prepare("DELETE FROM forecasts
       WHERE store_id=? AND product_id=? AND forecast_date=?
         AND model_name IN ('RandomForestRegressor','MovingAverage7','WeeklySeasonal7')");
    $delete->execute([$storeId, $productId, $today]);
    $insert = $pdo->prepare('INSERT INTO forecasts
      (store_id,product_id,forecast_date,period_start,period_end,predicted_quantity,actual_quantity,model_name,evaluation_metric)
      VALUES(?,?,?,?,?,?,NULL,?,?)');
    $base = new DateTimeImmutable($today, $tz);
    foreach ($values as $i => $quantity) {
        $day = $base->modify('+'.$i.' days')->format('Y-m-d');
        $insert->execute([$storeId, $productId, $today, $day, $day, round((float)$quantity, 2), $model, round($mae, 4)]);
    }
}
