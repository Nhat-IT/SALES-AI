<?php
declare(strict_types=1);

/** SALES AI: kết nối PDO tập trung. Không in thông tin đăng nhập hoặc lỗi SQL ra HTML. */
function sales_db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    // Biến môi trường ưu tiên; mặc định tương thích XAMPP localhost.
    $host = getenv('SALES_DB_HOST') ?: '127.0.0.1';
    $port = getenv('SALES_DB_PORT') ?: '3306';
    $name = getenv('SALES_DB_NAME') ?: 'sales_ai_db';
    $user = getenv('SALES_DB_USER') ?: 'root';
    $pass = getenv('SALES_DB_PASSWORD');
    if ($pass === false) {
        $pass = ''; // XAMPP mặc định; cấu hình mật khẩu nếu MySQL có bảo vệ.
    }
    $charset = 'utf8mb4';
    $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=%s', $host, $port, $name, $charset);
    try {
        $pdo = new PDO($dsn, $user, $pass, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_PERSISTENT => false,
        ]);
    } catch (PDOException $exception) {
        error_log('SALES AI PDO connection failed: ' . $exception->getMessage());
        throw new RuntimeException('Không thể kết nối cơ sở dữ liệu SALES AI.', 0, $exception);
    }
    return $pdo;
}
