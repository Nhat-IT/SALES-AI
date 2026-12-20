<?php
declare(strict_types=1);
function sales_session(): void {
    if (session_status() === PHP_SESSION_ACTIVE) return;
    if (headers_sent()) throw new RuntimeException('Headers already sent before session');
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.cookie_httponly', '1');
    ini_set('session.cookie_samesite', 'Lax');
    if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ini_set('session.cookie_secure', '1');
    session_start();
}
function sales_csrf_token(): string {
    sales_session();
    if (empty($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf_token'];
}
function sales_check_csrf(string $token): bool {
    return $token !== '' && hash_equals(sales_csrf_token(), $token);
}
function sales_escape(string $value): string { return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }

/** App-root URL so links work from nested scripts (api/, tools/) and any install folder. */
function sales_app_base(): string {
    $script = str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? '/index.php'));
    $dir = dirname($script);
    $leaf = basename($dir);
    if (in_array($leaf, ['api', 'includes', 'tools', 'database', 'assets'], true)) {
        $dir = dirname($dir);
    }
    $dir = rtrim($dir, '/');
    return ($dir === '' || $dir === '.') ? '/' : $dir.'/';
}

function sales_url(string $path = ''): string {
    $path = ltrim(str_replace('\\', '/', $path), '/');
    if ($path !== '' && !preg_match('#^[a-z0-9_]+\.php(?:\?[A-Za-z0-9_.=&%\-]*)?$#D', $path)) {
        $file = basename(parse_url($path, PHP_URL_PATH) ?: '');
        $path = preg_match('#^[a-z0-9_]+\.php$#D', $file) ? $file : '';
    }
    return sales_app_base().$path;
}

function sales_temporary_password(): string {
    // 20 ký tự, entropy cao, có chữ hoa/thường/số và ký tự đặc biệt.
    return 'Sa!' . bin2hex(random_bytes(10)) . 'Z9';
}
