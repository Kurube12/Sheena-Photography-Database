<?php
require_once __DIR__ . '/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
  json_response(405, ['ok' => false, 'error' => 'Method not allowed']);
}

if (empty($_SESSION['owner_id'])) {
  json_response(200, ['ok' => true, 'authenticated' => false]);
}

// Fetch full owner record to get created_at date and is_admin status
$conn = db();
$stmt = $conn->prepare('SELECT id, email, display_name, is_admin, created_at FROM owners WHERE id = ?');
$stmt->bind_param('i', $_SESSION['owner_id']);
$stmt->execute();
$result = $stmt->get_result();
$owner = $result->fetch_assoc();

if (!$owner) {
  json_response(200, ['ok' => true, 'authenticated' => false]);
}

json_response(200, [
  'ok' => true,
  'authenticated' => true,
  'owner' => [
    'id' => (int)$owner['id'],
    'email' => $owner['email'],
    'name' => $owner['display_name'],
    'is_admin' => (bool)$owner['is_admin'],
    'created_at' => $owner['created_at']
  ]
]);
