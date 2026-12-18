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
    uri_respond(200, ['success' => true, 'message' => 'Thank you. Your application of interest has been received.']);
}
$applicant = uri_clean_text((string)($_POST['applicant_name'] ?? ''), 100);
$age = (string)($_POST['applicant_age'] ?? '');
$role = (string)($_POST['application_role'] ?? '');
$stage = (string)($_POST['education_stage'] ?? '');
$school = uri_clean_text((string)($_POST['school_name'] ?? ''), 140);
$province = uri_clean_text((string)($_POST['applicant_province'] ?? ''), 50);
$programme = (string)($_POST['programme_interest'] ?? '');
$otherProgramme = uri_clean_text((string)($_POST['programme_other'] ?? ''), 120);
$motivation = uri_clean_text((string)($_POST['applicant_motivation'] ?? ''), 1800);
$goals = uri_clean_text((string)($_POST['applicant_goals'] ?? ''), 1200);
$contactName = uri_clean_text((string)($_POST['contact_name'] ?? ''), 100);
$contactEmail = trim((string)($_POST['contact_email'] ?? ''));
$contactPhone = uri_clean_text((string)($_POST['contact_phone'] ?? ''), 30);
$howHeard = uri_clean_text((string)($_POST['how_heard'] ?? ''), 80);
$consent = (string)($_POST['consent'] ?? '');
$allowedAge = ['under_18', '18_plus'];
$allowedRoles = ['applicant', 'parent_guardian'];
$allowedStages = ['Grade 9', 'Grade 10', 'Grade 11', 'Grade 12', 'Recent school leaver', 'Currently studying at a tertiary institution', 'Other'];
$allowedProgrammes = ['Pre-Law (flagship programme)', 'Another discipline pathway (future offering)', 'I would like guidance choosing a discipline'];
$allowedProvinces = ['', 'Eastern Cape', 'Free State', 'Gauteng', 'KwaZulu-Natal', 'Limpopo', 'Mpumalanga', 'North West', 'Northern Cape', 'Western Cape', 'Outside South Africa'];
if (uri_text_length($applicant) < 2 || !in_array($age, $allowedAge, true) || !in_array($role, $allowedRoles, true) || !in_array($stage, $allowedStages, true) || !in_array($programme, $allowedProgrammes, true) || !in_array($province, $allowedProvinces, true) || uri_text_length($motivation) < 30 || uri_text_length($contactName) < 2 || !uri_valid_email($contactEmail) || uri_text_length($contactPhone) < 7 || $consent !== 'yes') {
    uri_respond(422, ['success' => false, 'message' => 'Please review the required application sections and make sure all details are valid.']);
}
if ($age === 'under_18' && $role !== 'parent_guardian') {
    uri_respond(422, ['success' => false, 'message' => 'For an applicant under 18, a parent or legal guardian must complete and submit this form.']);
}
if ($role === 'parent_guardian' && $age === 'under_18' && $contactName === '') {
    uri_respond(422, ['success' => false, 'message' => 'Please provide the parent or legal guardian contact details.']);
}
uri_rate_limit($projectRoot, $config);
uri_verify_recaptcha($config, 'uri_application');
$body = "NEW PROGRAMME APPLICATION OF INTEREST — UNIVERSITY READINESS INSTITUTE\n\n";
$body .= "APPLICANT DETAILS\nApplicant: {$applicant}\nAge group: " . ($age === 'under_18' ? 'Under 18' : '18 or older') . "\nCompleted by: " . ($role === 'parent_guardian' ? 'Parent or legal guardian' : 'Applicant') . "\n\n";
$body .= "EDUCATION BACKGROUND\nCurrent stage: {$stage}\nSchool/institution: " . ($school ?: 'Not provided') . "\nProvince: " . ($province ?: 'Not provided') . "\n\n";
$body .= "PROGRAMME INTEREST\nSelected interest: {$programme}\nOther discipline (if supplied): " . ($otherProgramme ?: 'Not provided') . "\n\n";
$body .= "MOTIVATION\nWhy this programme: {$motivation}\n\nWhat the applicant hopes to gain: " . ($goals ?: 'Not provided') . "\n\n";
$body .= "CONTACT PERSON\nName: {$contactName}\nEmail: {$contactEmail}\nTelephone: {$contactPhone}\nHow they heard about URI: " . ($howHeard ?: 'Not provided') . "\n\n";
$body .= "ADMINISTRATIVE NOTE\nThis is an application of interest only. It is not a confirmed admission or enrolment.\n";
$subjectProgramme = $programme === 'Pre-Law (flagship programme)' ? 'Pre-Law' : 'Programme Interest';
uri_send_form_email($config, 'application', $contactEmail, $contactName, 'URI Programme Application of Interest | ' . $subjectProgramme, $body);
uri_submission_success('Thank you. The application of interest has been sent to URI. The team will review the information and contact you about suitability and next steps.');
