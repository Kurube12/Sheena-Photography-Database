<?php
require_once __DIR__ . '/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
  json_response(405, ['ok' => false, 'error' => 'Method not allowed']);
}

$body = read_json_body();
$email = trim((string)($body['email'] ?? ''));
$password = (string)($body['password'] ?? '');

if ($email === '' || $password === '') {
  json_response(422, ['ok' => false, 'error' => 'Email and password are required']);
}

$conn = db();
$stmt = $conn->prepare('SELECT id, email, password_hash, display_name, is_admin, email_verified_at FROM owners WHERE email = ? LIMIT 1');
$stmt->bind_param('s', $email);
$stmt->execute();
$result = $stmt->get_result();
$owner = $result->fetch_assoc();
$stmt->close();

if (!$owner || !password_verify($password, $owner['password_hash'])) {
  json_response(401, ['ok' => false, 'error' => 'Invalid credentials']);
}

if (empty($owner['email_verified_at'])) {
  json_response(403, ['ok' => false, 'error' => 'Please verify your email address before logging in']);
}

session_regenerate_id(true);
$_SESSION['owner_id'] = (int)$owner['id'];
$_SESSION['owner_email'] = $owner['email'];
$_SESSION['owner_name'] = $owner['display_name'];
$_SESSION['owner_is_admin'] = (int)$owner['is_admin'] === 1;

json_response(200, [
  'ok' => true,
  'owner' => [
    'id' => (int)$owner['id'],
    'email' => $owner['email'],
    'name' => $owner['display_name'],
    'is_admin' => (int)$owner['is_admin'] === 1
  ]
]);