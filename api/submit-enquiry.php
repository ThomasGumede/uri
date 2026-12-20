<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/private/form-security.php';
$projectRoot = dirname(__DIR__, 2);
uri_require_post();
$config = uri_load_config($projectRoot);
uri_verify_origin($config);
uri_start_secure_session();
uri_verify_csrf();
if (trim((string)($_POST['company_website'] ?? '')) !== '') {
    uri_respond(200, ['success' => true, 'message' => 'Thank you. Your enquiry has been received.']);
}
$name = uri_clean_text((string)($_POST['contact_name'] ?? ''), 90);
$email = trim((string)($_POST['contact_email'] ?? ''));
$phone = uri_clean_text((string)($_POST['contact_phone'] ?? ''), 30);
$topic = uri_clean_text((string)($_POST['enquiry_topic'] ?? ''), 100);
$message = uri_clean_text((string)($_POST['enquiry_message'] ?? ''), 3000);
$allowedTopics = ['Pre-Law programme', 'Pre-Med programme', 'Pre-Commerce programme', 'Pre-Humanities programme', 'General University Readiness programme', 'URI approach and learning method', 'Admissions process', 'Programme delivery', 'Partnership or collaboration', 'Other enquiry'];
if (uri_text_length($name) < 2 || !uri_valid_email($email) || !in_array($topic, $allowedTopics, true) || uri_text_length($message) < 10 || (string)($_POST['consent'] ?? '') !== 'yes') {
    uri_respond(422, ['success' => false, 'message' => 'Please check the required enquiry fields and try again.']);
}
uri_rate_limit($projectRoot, $config);
uri_verify_recaptcha($config, 'uri_enquiry');
$body = "NEW GENERAL ENQUIRY — UNIVERSITY READINESS INSTITUTE\n\n";
$body .= "Name: {$name}\nEmail: {$email}\nTelephone: " . ($phone ?: 'Not provided') . "\nTopic: {$topic}\n\nMessage:\n{$message}\n";
uri_send_form_email($config, 'enquiry', $email, $name, 'URI Website Enquiry | ' . $topic, $body);
uri_submission_success('Thank you. Your enquiry has been sent to the URI team. We will respond using the contact details you provided.');
