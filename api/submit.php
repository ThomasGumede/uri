<?php
declare(strict_types=1);

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');

function respond(int $status, array $payload): never {
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}
function clean_text(string $value, int $max): string {
    $value = trim(strip_tags($value));
    $value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $value) ?? '';
    return mb_substr($value, 0, $max, 'UTF-8');
}
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    respond(405, ['success' => false, 'message' => 'This request method is not allowed.']);
}
$projectRoot = dirname(__DIR__, 2);
$configFile = $projectRoot . '/private/config.php';
if (!is_file($configFile)) {
    error_log('URI form configuration is missing.');
    respond(503, ['success' => false, 'message' => 'The online form is not available yet. Please email Info@uniready.co.za or call 010 017 4637.']);
}
$config = require $configFile;
if (!is_array($config) || !is_file($projectRoot . '/vendor/autoload.php')) {
    error_log('URI form configuration or Composer dependencies are incomplete.');
    respond(503, ['success' => false, 'message' => 'The online form is temporarily unavailable. Please contact URI directly.']);
}
require $projectRoot . '/vendor/autoload.php';

$siteUrl = (string)($config['site_url'] ?? '');
$siteHost = strtolower((string)parse_url($siteUrl, PHP_URL_HOST));
$origin = (string)($_SERVER['HTTP_ORIGIN'] ?? '');
$originHost = strtolower((string)parse_url($origin, PHP_URL_HOST));
if ($siteHost === '' || $originHost !== $siteHost || strtolower((string)parse_url($origin, PHP_URL_SCHEME)) !== 'https') {
    respond(403, ['success' => false, 'message' => 'The form request could not be verified. Please reload the page and try again.']);
}

$secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
session_name('URISESSID');
session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'domain' => '', 'secure' => $secure, 'httponly' => true, 'samesite' => 'Strict']);
ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
session_start();
$postedCsrf = (string)($_POST['csrf_token'] ?? '');
$sessionCsrf = (string)($_SESSION['uri_csrf'] ?? '');
if ($postedCsrf === '' || $sessionCsrf === '' || !hash_equals($sessionCsrf, $postedCsrf)) {
    respond(419, ['success' => false, 'message' => 'Your secure session has expired. Refresh the page and submit again.']);
}

// Honeypot: respond generically so automated submitters receive no useful signal.
if (trim((string)($_POST['company_website'] ?? '')) !== '') {
    respond(200, ['success' => true, 'message' => 'Thank you. Your message has been received.']);
}

$pepper = (string)($config['security_pepper'] ?? '');
if (strlen($pepper) < 32) {
    error_log('URI security pepper is missing or too short.');
    respond(503, ['success' => false, 'message' => 'The online form is temporarily unavailable. Please contact URI directly.']);
}
$ip = (string)($_SERVER['REMOTE_ADDR'] ?? 'unknown');
$rateDir = $projectRoot . '/private/runtime';
if (!is_dir($rateDir) && !mkdir($rateDir, 0700, true) && !is_dir($rateDir)) {
    error_log('Could not create URI rate-limit directory.');
    respond(503, ['success' => false, 'message' => 'The online form is temporarily unavailable. Please contact URI directly.']);
}
$rateFile = $rateDir . '/' . hash_hmac('sha256', $ip, $pepper) . '.json';
$rateHandle = fopen($rateFile, 'c+');
if ($rateHandle === false) respond(503, ['success' => false, 'message' => 'The online form is temporarily unavailable. Please contact URI directly.']);
flock($rateHandle, LOCK_EX);
$raw = stream_get_contents($rateHandle);
$record = json_decode($raw ?: '{}', true);
$now = time();
$window = 900; // 15 minutes
$recent = is_array($record) && isset($record['timestamps']) && is_array($record['timestamps']) ? array_filter($record['timestamps'], static fn($t) => is_int($t) && $t > ($now - $window)) : [];
if (count($recent) >= 5) {
    flock($rateHandle, LOCK_UN); fclose($rateHandle);
    respond(429, ['success' => false, 'message' => 'Too many submissions have been made from this connection. Please try again later or contact URI directly.']);
}
$recent[] = $now;
ftruncate($rateHandle, 0); rewind($rateHandle); fwrite($rateHandle, json_encode(['timestamps' => array_values($recent)])); fflush($rateHandle);
flock($rateHandle, LOCK_UN); fclose($rateHandle);

$name = clean_text((string)($_POST['full_name'] ?? ''), 90);
$email = trim((string)($_POST['email'] ?? ''));
$phone = clean_text((string)($_POST['phone'] ?? ''), 30);
$programme = clean_text((string)($_POST['programme'] ?? ''), 120);
$stage = clean_text((string)($_POST['learner_stage'] ?? ''), 60);
$message = clean_text((string)($_POST['message'] ?? ''), 3000);
$consent = (string)($_POST['consent'] ?? '');
if (mb_strlen($name, 'UTF-8') < 2 || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190 || $programme === '' || mb_strlen($message, 'UTF-8') < 10 || $consent !== 'yes') {
    respond(422, ['success' => false, 'message' => 'Please check the required fields and try again.']);
}
if (preg_match('/[\r\n]/', $email)) respond(422, ['success' => false, 'message' => 'Please enter a valid email address.']);

// Verify reCAPTCHA v3 on the server. Check success, expected action, score and hostname.
$captchaToken = (string)($_POST['recaptcha_token'] ?? '');
$captchaSecret = (string)($config['recaptcha_secret'] ?? '');
if ($captchaToken === '' || $captchaSecret === '') {
    respond(422, ['success' => false, 'message' => 'Security verification could not be completed. Refresh the page and try again.']);
}
$verify = curl_init('https://www.google.com/recaptcha/api/siteverify');
curl_setopt_array($verify, [
    CURLOPT_POST => true,
    CURLOPT_POSTFIELDS => http_build_query(['secret' => $captchaSecret, 'response' => $captchaToken, 'remoteip' => $ip]),
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_CONNECTTIMEOUT => 5,
    CURLOPT_TIMEOUT => 10,
    CURLOPT_SSL_VERIFYPEER => true,
    CURLOPT_SSL_VERIFYHOST => 2,
]);
$captchaResponse = curl_exec($verify);
$captchaError = curl_error($verify);
$captchaStatus = (int)curl_getinfo($verify, CURLINFO_HTTP_CODE);
curl_close($verify);
if ($captchaResponse === false || $captchaStatus !== 200) {
    error_log('URI reCAPTCHA verification failed: ' . $captchaError);
    respond(503, ['success' => false, 'message' => 'Security verification is temporarily unavailable. Please try again shortly.']);
}
$captcha = json_decode($captchaResponse, true);
$expectedHost = strtolower($siteHost);
$actualHost = strtolower((string)($captcha['hostname'] ?? ''));
$minimumScore = (float)($config['recaptcha_min_score'] ?? 0.5);
if (!is_array($captcha) || ($captcha['success'] ?? false) !== true || ($captcha['action'] ?? '') !== 'uri_form' || $actualHost !== $expectedHost || (float)($captcha['score'] ?? 0) < $minimumScore) {
    error_log('URI reCAPTCHA rejected a form submission (action, hostname or score check failed).');
    respond(403, ['success' => false, 'message' => 'We could not verify this submission. Please refresh the page and try again.']);
}

$mailSettings = $config['smtp'] ?? [];
try {
    $mail = new PHPMailer(true);
    $mail->isSMTP();
    $mail->Host = (string)($mailSettings['host'] ?? '');
    $mail->SMTPAuth = true;
    $mail->Username = (string)($mailSettings['username'] ?? '');
    $mail->Password = (string)($mailSettings['password'] ?? '');
    $mail->Port = (int)($mailSettings['port'] ?? 587);
    $encryption = strtolower((string)($mailSettings['encryption'] ?? 'tls'));
    $mail->SMTPSecure = $encryption === 'ssl' ? PHPMailer::ENCRYPTION_SMTPS : PHPMailer::ENCRYPTION_STARTTLS;
    $mail->SMTPOptions = ['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'allow_self_signed' => false]];
    $mail->Timeout = 15;
    $mail->CharSet = PHPMailer::CHARSET_UTF8;
    $mail->setFrom((string)($mailSettings['from_email'] ?? ''), (string)($mailSettings['from_name'] ?? 'University Readiness Institute'));
    $mail->addAddress((string)($mailSettings['to_primary'] ?? 'Info@uniready.co.za'));
    $secondary = (string)($mailSettings['to_secondary'] ?? 'Lucky.Msimango@uniready.co.za');
    if ($secondary !== '') $mail->addCC($secondary);
    $mail->addReplyTo($email, $name);
    $mail->isHTML(false);
    $mail->Subject = 'URI website ' . (str_contains(strtolower($_SERVER['REQUEST_URI'] ?? ''), 'apply') ? 'application of interest' : 'enquiry');
    $body = "New website submission — University Readiness Institute\n\n";
    $body .= "Name: {$name}\nEmail: {$email}\nTelephone: " . ($phone ?: 'Not provided') . "\nProgramme area: {$programme}\nCurrent stage: " . ($stage ?: 'Not provided') . "\n\nMessage:\n{$message}\n\nSubmitted: " . gmdate('c') . "\n";
    $mail->Body = $body;
    $mail->send();
    // Rotate the CSRF token after a successful submission.
    $_SESSION['uri_csrf'] = bin2hex(random_bytes(32));
    respond(200, ['success' => true, 'message' => 'Thank you. Your submission has been received. The URI team will respond using the contact details you provided.']);
} catch (Throwable $e) {
    error_log('URI email delivery failed: ' . $e->getMessage());
    respond(502, ['success' => false, 'message' => 'Your message could not be delivered at this time. Please email Info@uniready.co.za or call 010 017 4637.']);
}
