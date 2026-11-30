<?php
require_once __DIR__ . '/bootstrap.php';

$method = $_SERVER['REQUEST_METHOD'];
$conn = db();

function normalize_booking_date_value($value) {
  $raw = trim((string)$value);
  if ($raw === '') {
    return '';
  }

  if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw)) {
    return $raw;
  }

  $ts = strtotime($raw);
  if ($ts !== false) {
    return date('Y-m-d', $ts);
  }

  $compact = preg_replace('/^[A-Za-z]+,\s*/', '', $raw);
  if (is_string($compact) && $compact !== '') {
    $ts = strtotime($compact);
    if ($ts !== false) {
      return date('Y-m-d', $ts);
    }
  }

  return '';
}

if ($method === 'POST') {
  $body = read_json_body();

  $type = trim((string)($body['type'] ?? 'Session'));
  $package = trim((string)($body['package'] ?? 'Standard'));
  $promo = trim((string)($body['promo'] ?? 'None'));
  $dateLabel = trim((string)($body['date'] ?? 'Not selected'));
  $timeLabel = trim((string)($body['time'] ?? 'Not selected'));
  $name = trim((string)($body['name'] ?? ''));
  $email = trim((string)($body['email'] ?? ''));
  $phone = trim((string)($body['phone'] ?? ''));
  $notes = trim((string)($body['notes'] ?? ''));

  if (!empty($_SESSION['owner_id'])) {
    $ownerId = (int)$_SESSION['owner_id'];
    if ($ownerId > 0) {
      $ownerStmt = $conn->prepare('SELECT email FROM owners WHERE id = ? LIMIT 1');
      $ownerStmt->bind_param('i', $ownerId);
      $ownerStmt->execute();
      $ownerResult = $ownerStmt->get_result();
      $owner = $ownerResult->fetch_assoc();
      $ownerStmt->close();

      if ($owner && !empty($owner['email'])) {
        $email = trim((string)$owner['email']);
      }
    }
  }

  if ($name === '' || $email === '' || $phone === '') {
    json_response(422, ['ok' => false, 'error' => 'Name, email, and phone are required']);
  }

  if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    json_response(422, ['ok' => false, 'error' => 'Invalid email format']);
  }

  $hasCustomerId = table_column_exists($conn, DB_NAME, 'bookings', 'customer_id');
  $hasName = table_column_exists($conn, DB_NAME, 'bookings', 'name');
  $hasEmail = table_column_exists($conn, DB_NAME, 'bookings', 'email');
  $hasPhone = table_column_exists($conn, DB_NAME, 'bookings', 'phone');

  $customerId = 0;
  if ($hasCustomerId) {
    $customerId = resolve_customer_id_for_booking($conn, $name, $email, $phone);
    if ($customerId <= 0) {
      json_response(500, ['ok' => false, 'error' => 'Unable to resolve customer for this booking. Check customers table and required fields.']);
    }
  }

  $columns = ['`type`', '`package`', '`promo`', '`date_label`', '`time_label`', '`notes`', '`status`'];
  $values = [$type, $package, $promo, $dateLabel, $timeLabel, $notes, 'Pending'];
  $types = 'sssssss';

  if ($hasName) {
    $columns[] = '`name`';
    $values[] = $name;
    $types .= 's';
  }
  if ($hasEmail) {
    $columns[] = '`email`';
    $values[] = $email;
    $types .= 's';
  }
  if ($hasPhone) {
    $columns[] = '`phone`';
    $values[] = $phone;
    $types .= 's';
  }
  if ($hasCustomerId) {
    $columns[] = '`customer_id`';
    $values[] = $customerId;
    $types .= 'i';
  }

  $sql = 'INSERT INTO bookings (' . implode(', ', $columns) . ') VALUES (' . implode(', ', array_fill(0, count($columns), '?')) . ')';
  $stmt = $conn->prepare($sql);
  db_bind_params($stmt, $types, $values);
  $stmt->execute();
  $newId = (int)$stmt->insert_id;
  $stmt->close();

  json_response(201, ['ok' => true, 'id' => $newId]);
}

if ($method === 'GET') {
  require_admin();

  $statusFilter = isset($_GET['status']) ? trim((string)$_GET['status']) : '';
  $dateFilter = normalize_booking_date_value(isset($_GET['date']) ? (string)$_GET['date'] : '');

  $hasCustomerId = table_column_exists($conn, DB_NAME, 'bookings', 'customer_id');
  $hasName = table_column_exists($conn, DB_NAME, 'bookings', 'name');
  $hasEmail = table_column_exists($conn, DB_NAME, 'bookings', 'email');
  $hasPhone = table_column_exists($conn, DB_NAME, 'bookings', 'phone');
  $canJoinCustomers = $hasCustomerId && table_exists($conn, DB_NAME, 'customers');

  $customerNameCol = $canJoinCustomers ? first_existing_column($conn, DB_NAME, 'customers', ['name', 'full_name', 'customer_name']) : null;
  $customerEmailCol = $canJoinCustomers ? first_existing_column($conn, DB_NAME, 'customers', ['email', 'customer_email']) : null;
  $customerPhoneCol = $canJoinCustomers ? first_existing_column($conn, DB_NAME, 'customers', ['phone', 'mobile', 'contact_number']) : null;

  $nameExpr = $hasName
    ? 'b.`name`'
    : (($canJoinCustomers && $customerNameCol !== null) ? ('c.`' . $customerNameCol . '`') : "''");
  $emailExpr = $hasEmail
    ? 'b.`email`'
    : (($canJoinCustomers && $customerEmailCol !== null) ? ('c.`' . $customerEmailCol . '`') : "''");
  $phoneExpr = $hasPhone
    ? 'b.`phone`'
    : (($canJoinCustomers && $customerPhoneCol !== null) ? ('c.`' . $customerPhoneCol . '`') : "''");

  $query = 'SELECT b.id, b.type, b.package, b.promo, b.date_label, b.time_label, b.notes, b.status, b.created_at, '
    . $nameExpr . ' AS booking_name, '
    . $emailExpr . ' AS booking_email, '
    . $phoneExpr . ' AS booking_phone, '
    . 'bp.id AS payment_id, bp.amount AS payment_amount, bp.currency AS payment_currency, '
    . 'bp.payment_status AS payment_status, bp.payment_type AS payment_type, bp.reference_no AS payment_reference_no, '
    . 'bp.created_at AS payment_created_at, bp.paid_at AS payment_paid_at, '
    . 'pm.code AS payment_method_code, pm.label AS payment_method_label, pm.is_online AS payment_method_is_online '
    . 'FROM bookings b';

  if ($canJoinCustomers) {
    $query .= ' LEFT JOIN customers c ON c.id = b.customer_id';
  }

  $query .= ' LEFT JOIN (
    SELECT p1.*
    FROM booking_payments p1
    INNER JOIN (
      SELECT booking_id, MAX(id) AS latest_payment_id
      FROM booking_payments
      GROUP BY booking_id
    ) latest ON latest.latest_payment_id = p1.id
  ) bp ON bp.booking_id = b.id';
  $query .= ' LEFT JOIN payment_methods pm ON pm.id = bp.payment_method_id';

  $query .= ' WHERE 1=1';

  if ($statusFilter !== '') {
    $statusFilter = $conn->real_escape_string($statusFilter);
    $query .= " AND status = '$statusFilter'";
  }

  $query .= ' ORDER BY created_at DESC';

  $result = $conn->query($query);
  $bookings = [];

  while ($row = $result->fetch_assoc()) {
    $rowDate = normalize_booking_date_value((string)$row['date_label']);
    if ($dateFilter !== '' && $rowDate !== $dateFilter) {
      continue;
    }

    $bookings[] = [
      'id' => (int)$row['id'],
      'type' => $row['type'],
      'package' => $row['package'],
      'promo' => $row['promo'],
      'date' => $row['date_label'],
      'time' => $row['time_label'],
      'name' => $row['booking_name'],
      'email' => $row['booking_email'],
      'phone' => $row['booking_phone'],
      'notes' => $row['notes'],
      'status' => $row['status'],
      'createdAt' => $row['created_at'],
      'payment' => isset($row['payment_id']) && $row['payment_id'] !== null ? [
        'id' => (int)$row['payment_id'],
        'amount' => (float)$row['payment_amount'],
        'currency' => (string)($row['payment_currency'] ?? 'PHP'),
        'status' => (string)($row['payment_status'] ?? 'Pending'),
        'type' => (string)($row['payment_type'] ?? 'Full'),
        'referenceNo' => (string)($row['payment_reference_no'] ?? ''),
        'createdAt' => (string)($row['payment_created_at'] ?? ''),
        'paidAt' => (string)($row['payment_paid_at'] ?? ''),
        'method' => [
          'code' => (string)($row['payment_method_code'] ?? ''),
          'label' => (string)($row['payment_method_label'] ?? ''),
          'isOnline' => (bool)($row['payment_method_is_online'] ?? false)
        ]
      ] : null
    ];
  }

  json_response(200, ['ok' => true, 'bookings' => $bookings]);
}

if ($method === 'DELETE') {
  require_admin();
  $conn->query('DELETE FROM bookings');

  $countResult = $conn->query('SELECT COUNT(*) AS total FROM bookings');
  $countRow = $countResult ? $countResult->fetch_assoc() : null;
  $total = (int)($countRow['total'] ?? 0);
  if ($total === 0) {
    $conn->query('ALTER TABLE bookings AUTO_INCREMENT = 1');
  }

  json_response(200, ['ok' => true]);
}

json_response(405, ['ok' => false, 'error' => 'Method not allowed']);
