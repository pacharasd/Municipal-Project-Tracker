<?php

/**
 * Municipal Project Tracker - Front Controller
 * ระบบติดตามและบริหารโครงการเทศบาล
 * Developed for XAMPP / Apache / MySQL Environment
 */

declare(strict_types=1);

// Error Reporting & Timezone (Safe default: never expose errors before .env is loaded)
error_reporting(E_ALL & ~E_DEPRECATED & ~E_STRICT);
ini_set('display_errors', '0');
ini_set('log_errors', '1');

// Do not advertise the PHP version (expose_php may be On in php.ini)
header_remove('X-Powered-By');
date_default_timezone_set('Asia/Bangkok');

// Performance Optimization: Enable Native Output Compression (Gzip) for dynamic pages & API
if (!ini_get('zlib.output_compression') && extension_loaded('zlib')) {
    ini_set('zlib.output_compression', '1');
    ini_set('zlib.output_compression_level', '6');
}

// Send Anti-Caching Headers (Ensures instant updates during development)
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Pragma: no-cache");
header("Expires: Thu, 01 Jan 1970 00:00:00 GMT");

// Autoload Classes in App\ namespace
spl_autoload_register(function ($class) {
    $prefix = 'App\\';
    $baseDir = dirname(__DIR__) . '/app/';

    $len = strlen($prefix);
    if (strncmp($prefix, $class, $len) !== 0) {
        return;
    }

    $relativeClass = substr($class, $len);
    $file = $baseDir . str_replace('\\', '/', $relativeClass) . '.php';

    if (file_exists($file)) {
        require_once $file;
    }
});

// Load .env variables if present (check root directory and public directory)
$envFile = dirname(__DIR__) . '/.env';
if (!file_exists($envFile) && file_exists(__DIR__ . '/.env')) {
    $envFile = __DIR__ . '/.env';
}

if (file_exists($envFile)) {
    $lines = file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        $line = trim($line);
        if (empty($line) || str_starts_with($line, '#')) {
            continue;
        }
        if (strpos($line, '=') !== false) {
            [$name, $value] = explode('=', $line, 2);
            $name = trim($name);
            $value = trim($value);
            // Strip matching surrounding quotes if present
            if ((str_starts_with($value, '"') && str_ends_with($value, '"')) ||
                (str_starts_with($value, "'") && str_ends_with($value, "'"))) {
                $value = substr($value, 1, -1);
            }
            putenv("{$name}={$value}");
            $_ENV[$name] = $value;
            $_SERVER[$name] = $value;
        }
    }
}

// Configure Error Reporting based on APP_DEBUG (OWASP A05 Information Disclosure Defense)
$appDebug = filter_var($_ENV['APP_DEBUG'] ?? getenv('APP_DEBUG') ?? false, FILTER_VALIDATE_BOOLEAN);
if ($appDebug) {
    error_reporting(E_ALL);
    ini_set('display_errors', '1');
} else {
    error_reporting(E_ALL & ~E_DEPRECATED & ~E_STRICT);
    ini_set('display_errors', '0');
    ini_set('log_errors', '1');

    set_exception_handler(static function (\Throwable $e): void {
        error_log('[Uncaught Exception] ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
        if (!headers_sent()) {
            http_response_code(500);
            \App\Core\SecurityHeaders::apply();
            header('Content-Type: text/html; charset=utf-8');
        }
        echo '<!DOCTYPE html><html lang="th"><head><meta charset="UTF-8"><title>ข้อผิดพลาดของระบบ</title></head><body><h1>ไม่สามารถดำเนินการได้ชั่วคราว</h1><p>กรุณาลองใหม่อีกครั้ง</p></body></html>';
        exit;
    });
}

// Apply Enterprise Security Headers (CSP, HSTS, X-Frame-Options, etc.)
\App\Core\SecurityHeaders::apply();

// Defense-in-depth Request Sanitization (Prevent PHP 8 TypeError / DB invalid-UTF8 500 errors on fuzzed inputs)
foreach (['GET' => &$_GET, 'POST' => &$_POST] as &$bag) {
    foreach ($bag as $key => $val) {
        if (!is_scalar($val) && $val !== null) {
            http_response_code(400);
            header('Content-Type: text/html; charset=utf-8');
            echo '<!DOCTYPE html><html lang="th"><head><meta charset="UTF-8"><title>400 Bad Request</title></head><body><h1>รูปแบบคำขอไม่ถูกต้อง (400 Bad Request)</h1></body></html>';
            exit;
        }
        if (is_string($val)) {
            $clean = @iconv('UTF-8', 'UTF-8//IGNORE', $val);
            $bag[$key] = ($clean !== false) ? $clean : '';
        }
    }
}
unset($bag);

// Start Session
\App\Core\Session::start();

// Authentication Guard: Protected routes require an active authenticated session
$reqUri = $_SERVER['REQUEST_URI'] ?? '';
$isAuthRoute = strpos($reqUri, '/login') !== false || strpos($reqUri, '/logout') !== false;

if (!$isAuthRoute && !\App\Core\Auth::check()) {
    // If request is AJAX, return 401 Unauthorized JSON
    if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') {
        http_response_code(401);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'status'   => 'error',
            'message'  => 'Unauthenticated',
            'redirect' => \App\Core\Router::url('/login')
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // Normal browser navigation: strictly redirect to login
    header('Location: ' . \App\Core\Router::url('/login'));
    exit;
}

// Load Web Routes
require_once dirname(__DIR__) . '/routes/web.php';

// Dispatch Current Request
$uri = $_SERVER['REQUEST_URI'] ?? '/';
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

\App\Core\Router::dispatch($uri, $method);
