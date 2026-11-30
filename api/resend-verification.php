<?php
require_once __DIR__ . '/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
  json_response(405, ['ok' => false, 'error' => 'Method not allowed']);
}

$body = read_json_body();
$email = strtolower(trim((string)($body['email'] ?? '')));

if ($email === '') {
  json_response(422, ['ok' => false, 'error' => 'Email is required']);
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
  json_response(422, ['ok' => false, 'error' => 'Please provide a valid email address']);
}

$conn = db();

$ownerStmt = $conn->prepare('SELECT id, email_verified_at FROM owners WHERE email = ? LIMIT 1');
$ownerStmt->bind_param('s', $email);
$ownerStmt->execute();
$ownerResult = $ownerStmt->get_result();
$owner = $ownerResult->fetch_assoc();
$ownerStmt->close();

if ($owner && !empty($owner['email_verified_at'])) {
  json_response(409, ['ok' => false, 'error' => 'This account is already verified']);
}

$pendingStmt = $conn->prepare('SELECT id, password_hash, display_name FROM pending_signups WHERE email = ? LIMIT 1');
$pendingStmt->bind_param('s', $email);
$pendingStmt->execute();
$pendingResult = $pendingStmt->get_result();
$pending = $pendingResult->fetch_assoc();
$pendingStmt->close();

if (!$pending) {
  json_response(404, ['ok' => false, 'error' => 'No pending signup found for this email']);
}

$verificationToken = make_verification_token();
$verificationTokenHash = hash('sha256', $verificationToken);
$verificationCode = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
$verificationCodeHash = hash('sha256', $verificationCode);

$updateStmt = $conn->prepare('UPDATE pending_signups SET verification_token_hash = ?, verification_code_hash = ?, verification_sent_at = CURRENT_TIMESTAMP WHERE email = ?');
$updateStmt->bind_param('sss', $verificationTokenHash, $verificationCodeHash, $email);
$updateStmt->execute();
$updateStmt->close();

$verificationUrl = build_email_verification_url($email, $verificationToken);
$subject = 'Verify your Sheena Photography account';
$message = "Welcome to Sheena Photography,\n\n" .
  "Please verify your email address to activate your account. You can either click the link below or enter the 6-digit code into the verification form:\n\n" .
  $verificationUrl . "\n\n" .
  "Or use this verification code: " . $verificationCode . "\n\n" .
  "If you did not create this account, you can ignore this message.";

$emailSent = send_text_email($email, $subject, $message);

if (!$emailSent) {
  error_log('Warning: verification resend email failed to send for ' . $email . '.');
}

json_response(200, [
  'ok' => true,
  'message' => 'Verification code resent.',
  'verification_code' => $verificationCode,
  'email_sent' => $emailSent
]);