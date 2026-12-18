<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    header('Allow: GET');
    http_response_code(405);
    echo json_encode(['message' => 'Method not allowed.']);
    exit;
}
session_name('URISESSID');
session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'domain' => '', 'secure' => true, 'httponly' => true, 'samesite' => 'Strict']);
ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
session_start();
if (empty($_SESSION['uri_csrf']) || !is_string($_SESSION['uri_csrf'])) {
    $_SESSION['uri_csrf'] = bin2hex(random_bytes(32));
}
echo json_encode(['csrf_token' => $_SESSION['uri_csrf']]);
