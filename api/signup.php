<?php
require_once __DIR__ . '/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
	json_response(405, ['ok' => false, 'error' => 'Method not allowed']);
}

$body = read_json_body();
$email = strtolower(trim((string)($body['email'] ?? '')));
$password = (string)($body['password'] ?? '');

if ($email === '' || $password === '') {
	json_response(422, ['ok' => false, 'error' => 'Email and password are required']);
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
	json_response(422, ['ok' => false, 'error' => 'Please provide a valid email address']);
}

if (strlen($password) < 6) {
	json_response(422, ['ok' => false, 'error' => 'Password must be at least 6 characters']);
}

$conn = db();

$checkStmt = $conn->prepare('SELECT id, email_verified_at FROM owners WHERE email = ? LIMIT 1');
$checkStmt->bind_param('s', $email);
$checkStmt->execute();
$existing = $checkStmt->get_result()->fetch_assoc();
$checkStmt->close();

if ($existing && !empty($existing['email_verified_at'])) {
	json_response(409, ['ok' => false, 'error' => 'An account with this email already exists']);
}

$pendingStmt = $conn->prepare('SELECT id FROM pending_signups WHERE email = ? LIMIT 1');
$pendingStmt->bind_param('s', $email);
$pendingStmt->execute();
$pending = $pendingStmt->get_result()->fetch_assoc();
$pendingStmt->close();

$displayName = preg_replace('/@.*/', '', $email);
if (!is_string($displayName) || trim($displayName) === '') {
	$displayName = 'Client';
}

$verificationToken = make_verification_token();
$verificationTokenHash = hash('sha256', $verificationToken);
$hash = password_hash($password, PASSWORD_BCRYPT);
// Also generate a short numeric verification code for offline/dev confirmation.
$verificationCode = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
$verificationCodeHash = hash('sha256', $verificationCode);

if ($pending) {
    $updateStmt = $conn->prepare('UPDATE pending_signups SET password_hash = ?, display_name = ?, verification_token_hash = ?, verification_code_hash = ?, verification_sent_at = CURRENT_TIMESTAMP WHERE email = ?');
    $updateStmt->bind_param('sssss', $hash, $displayName, $verificationTokenHash, $verificationCodeHash, $email);
    $updateStmt->execute();
    $updateStmt->close();
} else {
    $insertStmt = $conn->prepare('INSERT INTO pending_signups (email, password_hash, display_name, verification_token_hash, verification_code_hash, verification_sent_at) VALUES (?, ?, ?, ?, ?, CURRENT_TIMESTAMP)');
    $insertStmt->bind_param('sssss', $email, $hash, $displayName, $verificationTokenHash, $verificationCodeHash);
    $insertStmt->execute();
    $insertStmt->close();
}

$verificationUrl = build_email_verification_url($email, $verificationToken);
$subject = 'Verify your Sheena Photography account';
$message = "Welcome to Sheena Photography,\n\n" .
	"Please verify your email address to activate your account. You can either click the link below (if your environment supports it) or enter the 6-digit code into the verification form:\n\n" .
	$verificationUrl . "\n\n" .
	"Or use this verification code: " . $verificationCode . "\n\n" .
	"If you did not create this account, you can ignore this message.";

$emailSent = send_text_email($email, $subject, $message);

if (!$emailSent) {
	// For local/dev testing: email send failed but account is still pending
	// In production, you'd want to handle this with retry logic
	error_log('Warning: verification email failed to send for ' . $email . ' but pending signup was created. User must verify via code or resend.');
}

json_response(201, [
	'ok' => true,
	'verification_required' => true,
	'message' => 'Check your email to confirm your account. It will be created after verification.',
	'verification_code' => $verificationCode,
	'email_sent' => $emailSent
]);