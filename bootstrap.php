<?php
declare(strict_types=1);
require_once __DIR__ . '/security.php';
ini_set('display_errors','0');
ini_set('session.use_strict_mode','1');
ini_set('session.use_only_cookies','1');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'self'; style-src 'self' 'unsafe-inline'; script-src 'self' 'unsafe-inline'; img-src 'self'; frame-ancestors 'none'; form-action 'self'; base-uri 'none'");
$secureCookie = getenv('APP_HTTPS') === '1';
session_name('bankdemo');
session_set_cookie_params(['lifetime'=>0,'path'=>'/','secure'=>$secureCookie,'httponly'=>true,'samesite'=>'Strict']);
session_start();
function csrf_token(): string {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}
function csrf_field(): void {
    echo '<input type="hidden" name="csrf" value="' . html(csrf_token()) . '">';
}
function require_post_csrf(): void {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); exit('POST required.'); }
    if (!csrf_matches($_SESSION['csrf'] ?? null,$_POST['csrf'] ?? null)) { http_response_code(403); exit('Request verification failed.'); }
}
function require_operator(): void {
    if (empty($_SESSION['operator']) || (time() - ($_SESSION['active_at'] ?? 0)) > 1800) {
        $_SESSION = [];
        header('Location: login.php',true,303); exit;
    }
    $_SESSION['active_at'] = time();
}
function database(): mysqli {
    foreach (['DB_HOST','DB_USER','DB_PASSWORD','DB_NAME'] as $name) {
        if (getenv($name) === false || getenv($name) === '') { http_response_code(503); exit('Database configuration required.'); }
    }
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    $db = new mysqli(getenv('DB_HOST'),getenv('DB_USER'),getenv('DB_PASSWORD'),getenv('DB_NAME'),(int)(getenv('DB_PORT') ?: 3306));
    $db->set_charset('utf8mb4');
    return $db;
}
set_exception_handler(function(Throwable $e): void {
    error_log('Bank demo request failed.');
    http_response_code(500); echo 'Request failed. Please try again.';
});
function flash(string $message): void { $_SESSION['flash']=$message; }
function show_flash(): void {
    if (isset($_SESSION['flash'])) { echo '<p role="status">'.html($_SESSION['flash']).'</p>';unset($_SESSION['flash']); }
}
