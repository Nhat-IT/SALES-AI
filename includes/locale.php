<?php
declare(strict_types=1);
require_once __DIR__.'/money.php';

function sales_locales(): array
{
    return ['vi' => 'Tiếng Việt', 'en' => 'English'];
}

function sales_locale_normalize(?string $lang): string
{
    return ($lang === 'en') ? 'en' : 'vi';
}

function sales_locale_cookie_path(): string
{
    $path = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
    return ($path === '' ? '' : $path).'/';
}

function sales_locale_cookie_opts(int $expires): array
{
    return [
        'expires' => $expires,
        'path' => sales_locale_cookie_path(),
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'httponly' => true,
        'samesite' => 'Lax',
    ];
}

function sales_locale_ensure_column(): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    try {
        $pdo = sales_db();
        $col = $pdo->query("SHOW COLUMNS FROM users LIKE 'ui_locale'")->fetch();
        if (!$col) {
            $pdo->exec("ALTER TABLE users ADD COLUMN ui_locale VARCHAR(8) NOT NULL DEFAULT 'vi'");
        }
    } catch (Throwable $e) {
        error_log('ui_locale column: '.$e->getMessage());
    }
}

function sales_locale(): string
{
    $active = session_status() === PHP_SESSION_ACTIVE;
    if ($active && !empty($_SESSION['ui_locale'])) {
        return sales_locale_normalize((string)$_SESSION['ui_locale']);
    }
    $uid = $active ? (int)($_SESSION['user_id'] ?? 0) : 0;
    $cookie = (string)($_COOKIE['sales_locale_'.$uid] ?? $_COOKIE['sales_locale_0'] ?? 'vi');
    return sales_locale_normalize($cookie);
}

function sales_set_locale(string $lang, bool $persistAccount = true): void
{
    $lang = sales_locale_normalize($lang);
    $_SESSION['ui_locale'] = $lang;
    $uid = (int)($_SESSION['user_id'] ?? 0);
    $opts = sales_locale_cookie_opts(time() + 31536000);
    setcookie('sales_locale_'.$uid, $lang, $opts);
    if ($uid === 0) {
        return;
    }
    if (!$persistAccount) {
        return;
    }
    try {
        sales_locale_ensure_column();
        $q = sales_db()->prepare('UPDATE users SET ui_locale=? WHERE user_id=?');
        $q->execute([$lang, $uid]);
    } catch (Throwable $e) {
        error_log('save ui_locale: '.$e->getMessage());
    }
}

function sales_locale_hydrate_user(?string $dbLocale): void
{
    $uid = (int)($_SESSION['user_id'] ?? 0);
    $fromDb = $dbLocale !== null && $dbLocale !== '' ? sales_locale_normalize($dbLocale) : null;
    $fromCookie = isset($_COOKIE['sales_locale_'.$uid]) ? sales_locale_normalize((string)$_COOKIE['sales_locale_'.$uid]) : null;
    $fromGuest = isset($_COOKIE['sales_locale_0']) ? sales_locale_normalize((string)$_COOKIE['sales_locale_0']) : null;
    $lang = $fromDb ?? $fromCookie ?? $fromGuest ?? 'vi';
    $_SESSION['ui_locale'] = $lang;
    setcookie('sales_locale_'.$uid, $lang, sales_locale_cookie_opts(time() + 31536000));
}

function ui(string $vi, string $en): string
{
    return htmlspecialchars(sales_locale() === 'en' ? $en : $vi, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function ui_raw(string $vi, string $en): string
{
    return sales_locale() === 'en' ? $en : $vi;
}

function ui_role(string $role): string
{
    return match ($role) {
        'super_admin' => ui('Quản trị gốc', 'Root admin'),
        'store_admin' => ui('Chủ cửa hàng', 'Store owner'),
        'manager' => ui('Quản lý', 'Manager'),
        'employee' => ui('Nhân viên', 'Employee'),
        default => ui('Khách', 'Guest'),
    };
}

function sales_format_datetime(?string $value, bool $withTime = true): string
{
    if ($value === null || trim($value) === '' || $value === '0000-00-00 00:00:00') {
        return '—';
    }
    $ts = strtotime($value);
    if ($ts === false) {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
    if (sales_locale() === 'en') {
        return date($withTime ? 'M j, Y H:i' : 'M j, Y', $ts);
    }
    return date($withTime ? 'd/m/Y H:i' : 'd/m/Y', $ts);
}

function sales_root_menu(): array
{
    return [
        ['Tổng quan hệ thống', 'System dashboard', 'super_admin.php', '⌂'],
        ['Quản lý cửa hàng', 'Store management', 'root_stores.php', '＋'],
        ['Lịch sử hoạt động', 'Activity history', 'root_activity.php', '☷'],
        ['Sao lưu & khôi phục', 'Backup & restore', 'root_backups.php', '▣'],
        ['Xem thử cửa hàng', 'Store preview', 'root_preview.php', '▦'],
    ];
}
