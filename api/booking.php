<?php
require_once __DIR__ . '/bootstrap.php';
require_admin();

$method = $_SERVER['REQUEST_METHOD'];
$conn = db();

if ($method === 'PUT') {
  $body = read_json_body();
  $id = (int)($body['id'] ?? 0);
  if ($id <= 0) {
    json_response(422, ['ok' => false, 'error' => 'Booking id is required']);
  }

  $name = trim((string)($body['name'] ?? ''));
  $email = trim((string)($body['email'] ?? ''));
  $phone = trim((string)($body['phone'] ?? ''));
  $type = trim((string)($body['type'] ?? 'Session'));
  $package = trim((string)($body['package'] ?? 'Standard'));
  $promo = trim((string)($body['promo'] ?? 'None'));
  $dateLabel = trim((string)($body['date'] ?? 'Not selected'));
  $timeLabel = trim((string)($body['time'] ?? 'Not selected'));
  $notes = trim((string)($body['notes'] ?? ''));
  $status = trim((string)($body['status'] ?? 'Pending'));

  $allowedStatus = ['Pending', 'Confirmed', 'Cancelled', 'Done'];
  if (!in_array($status, $allowedStatus, true)) {
    $status = 'Pending';
  }

  if ($name === '' || $email === '') {
    json_response(422, ['ok' => false, 'error' => 'Name and email are required']);
  }

  if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    json_response(422, ['ok' => false, 'error' => 'Invalid email format']);
  }

  $setClauses = [];
  $values = [];
  $types = '';

  $bookingFieldMap = [
    'type' => $type,
    'package' => $package,
    'promo' => $promo,
    'date_label' => $dateLabel,
    'time_label' => $timeLabel,
    'notes' => $notes,
    'status' => $status,
    'name' => $name,
    'email' => $email,
    'phone' => $phone
  ];

  foreach ($bookingFieldMap as $column => $value) {
    if (!table_column_exists($conn, DB_NAME, 'bookings', $column)) {
      continue;
    }
    $setClauses[] = '`' . $column . '` = ?';
    $values[] = $value;
    $types .= 's';
  }

  if (table_column_exists($conn, DB_NAME, 'bookings', 'customer_id')) {
    $customerId = resolve_customer_id_for_booking($conn, $name, $email, $phone);
    if ($customerId <= 0) {
      json_response(500, ['ok' => false, 'error' => 'Unable to resolve customer for this booking update.']);
    }
    $setClauses[] = '`customer_id` = ?';
    $values[] = $customerId;
    $types .= 'i';
  }

  if (empty($setClauses)) {
    json_response(500, ['ok' => false, 'error' => 'No updatable booking columns found in schema']);
  }

  $values[] = $id;
  $types .= 'i';

  $sql = 'UPDATE bookings SET ' . implode(', ', $setClauses) . ' WHERE id = ?';
  $stmt = $conn->prepare($sql);
  db_bind_params($stmt, $types, $values);
  $stmt->execute();
  $stmt->close();

  json_response(200, ['ok' => true]);
}

if ($method === 'DELETE') {
  $body = read_json_body();
  $id = (int)($body['id'] ?? 0);
  if ($id <= 0) {
    json_response(422, ['ok' => false, 'error' => 'Booking id is required']);
  }

  $stmt = $conn->prepare('DELETE FROM bookings WHERE id = ?');
  $stmt->bind_param('i', $id);
  $stmt->execute();
  $stmt->close();

  json_response(200, ['ok' => true]);
}

json_response(405, ['ok' => false, 'error' => 'Method not allowed']);
