<?php
/**
 * Guru Search - Contact Form Endpoint
 * Processes contact submissions only when recipient_email is configured.
 */

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

gs_send_api_headers();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    header('Allow: POST');
    gs_json_error('METHOD_NOT_ALLOWED', 'Only POST requests are supported.', 405);
}

$config = gs_load_config();
gs_check_rate_limit($config, 'contact');

$recipient = trim((string) ($config['contact']['recipient_email'] ?? ''));
if ($recipient === '' || !filter_var($recipient, FILTER_VALIDATE_EMAIL)) {
    gs_json_error(
        'CONTACT_NOT_CONFIGURED',
        'Direct contact email delivery is not configured on this server yet.',
        503
    );
}

$rawBody = file_get_contents('php://input', false, null, 0, 16385);
if (!is_string($rawBody) || $rawBody === '' || strlen($rawBody) > 16384) {
    gs_json_error('INVALID_REQUEST', 'Request body must be valid JSON under 16 KB.', 400);
}

$input = json_decode($rawBody, true);
if (!is_array($input)) {
    gs_json_error('INVALID_JSON', 'Malformed JSON request body.', 400);
}

// Honeypot check
if (!empty($input['website'])) {
    gs_json_response(['success' => true, 'message' => 'Thank you for your message.'], 200);
}

$name = trim((string) ($input['name'] ?? ''));
$email = trim((string) ($input['email'] ?? ''));
$subject = trim((string) ($input['subject'] ?? ''));
$message = trim((string) ($input['message'] ?? ''));

if ($name === '' || mb_strlen($name, 'UTF-8') > 100) {
    gs_json_error('INVALID_NAME', 'Please enter a valid name (up to 100 characters).', 400);
}
if (!filter_var($email, FILTER_VALIDATE_EMAIL) || preg_match('/[\r\n]/', $email)) {
    gs_json_error('INVALID_EMAIL', 'Please enter a valid email address.', 400);
}
if ($subject === '' || mb_strlen($subject, 'UTF-8') > 150 || preg_match('/[\r\n]/', $subject)) {
    gs_json_error('INVALID_SUBJECT', 'Please enter a valid subject (up to 150 characters).', 400);
}
if ($message === '' || mb_strlen($message, 'UTF-8') < 10 || mb_strlen($message, 'UTF-8') > 3000) {
    gs_json_error('INVALID_MESSAGE', 'Please enter a message between 10 and 3000 characters.', 400);
}

$fromEmail = trim((string) ($config['contact']['from_email'] ?? ''));
if ($fromEmail === '' || !filter_var($fromEmail, FILTER_VALIDATE_EMAIL)) {
    $fromEmail = $recipient;
}

$mailSubject = '[Guru Search Contact] ' . $subject;
$mailBody = "Name: {$name}\nEmail: {$email}\n\nMessage:\n{$message}\n";
$headers = [
    'From: Guru Search <' . $fromEmail . '>',
    'Reply-To: ' . $email,
    'Content-Type: text/plain; charset=UTF-8',
    'X-Mailer: GuruSearch/1.0',
];

$sent = @mail($recipient, $mailSubject, $mailBody, implode("\r\n", $headers));
if (!$sent) {
    gs_log_error('contact', 'PHP mail() returned false.');
    gs_json_error('DELIVERY_FAILED', 'Unable to send your message right now. Please try again later.', 502);
}

gs_json_response([
    'success' => true,
    'message' => 'Your message has been sent. Thank you for reaching out to Guru Search.',
], 200);
