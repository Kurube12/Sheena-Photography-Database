<?php
require_once __DIR__ . '/bootstrap.php';

require_owner();

$method = $_SERVER['REQUEST_METHOD'];
$conn = db();
$ownerId = (int)$_SESSION['owner_id'];

$ownerStmt = $conn->prepare('SELECT email FROM owners WHERE id = ? LIMIT 1');
$ownerStmt->bind_param('i', $ownerId);
$ownerStmt->execute();
$ownerResult = $ownerStmt->get_result();
$owner = $ownerResult->fetch_assoc();
$ownerStmt->close();

if (!$owner) {
  json_response(401, ['ok' => false, 'error' => 'Owner login required']);
}

$ownerEmail = (string)$owner['email'];
$bookingsHasEmail = table_column_exists($conn, DB_NAME, 'bookings', 'email');
$bookingsHasName = table_column_exists($conn, DB_NAME, 'bookings', 'name');
$bookingsHasPhone = table_column_exists($conn, DB_NAME, 'bookings', 'phone');
$bookingsHasCustomerId = table_column_exists($conn, DB_NAME, 'bookings', 'customer_id');
$canJoinCustomers = $bookingsHasCustomerId && table_exists($conn, DB_NAME, 'customers');
$customerEmailCol = $canJoinCustomers ? first_existing_column($conn, DB_NAME, 'customers', ['email', 'customer_email']) : null;
$customerNameCol = $canJoinCustomers ? first_existing_column($conn, DB_NAME, 'customers', ['name', 'full_name', 'customer_name']) : null;
$customerPhoneCol = $canJoinCustomers ? first_existing_column($conn, DB_NAME, 'customers', ['phone', 'mobile', 'contact_number']) : null;

function parse_booking_session_at($dateLabel, $timeLabel) {
  $combined = trim($dateLabel . ' ' . $timeLabel);
  if ($combined === '') {
    return null;
  }

  $formats = [
    'l, F j, Y g:i A',
    'l, F j, Y h:i A',
    'F j, Y g:i A',
    'F j, Y h:i A',
    'Y-m-d H:i:s',
    'Y-m-d H:i'
  ];

  foreach ($formats as $format) {
    $dt = DateTime::createFromFormat($format, $combined);
    if ($dt instanceof DateTime) {
      return $dt;
    }
  }

  $ts = strtotime($combined);
  if ($ts === false) {
    return null;
  }

  return (new DateTime())->setTimestamp($ts);
}

function map_booking_row($row) {
  $sessionAt = parse_booking_session_at((string)$row['date_label'], (string)$row['time_label']);
  $cancelDeadline = null;
  $sessionIso = null;
  $canCancel = false;
  $canReschedule = false;

  if ($sessionAt instanceof DateTime) {
    $sessionIso = $sessionAt->format(DateTime::ATOM);
    $now = new DateTime();
    $cancelDeadline = $sessionAt->format(DateTime::ATOM);
    $canCancel = ((string)$row['status'] === 'Pending') && ($now < $sessionAt);
    $canReschedule = $canCancel;
  }

  return [
    'id' => (int)$row['id'],
    'type' => $row['type'],
    'package' => $row['package'],
    'promo' => $row['promo'],
    'date' => $row['date_label'],
    'time' => $row['time_label'],
    'name' => $row['name'],
    'email' => $row['email'],
    'phone' => $row['phone'],
    'notes' => $row['notes'],
    'status' => $row['status'],
    'createdAt' => $row['created_at'],
    'payment' => isset($row['payment_id']) && $row['payment_id'] !== null ? [
      'id' => (int)$row['payment_id'],
      'amount' => (float)($row['payment_amount'] ?? 0),
      'currency' => (string)($row['payment_currency'] ?? 'PHP'),
      'status' => (string)($row['payment_status'] ?? 'Pending'),
      'type' => (string)($row['payment_type'] ?? 'Full'),
      'referenceNo' => (string)($row['payment_reference_no'] ?? ''),
      'paidAt' => (string)($row['payment_paid_at'] ?? ''),
      'createdAt' => (string)($row['payment_created_at'] ?? ''),
      'receiptNo' => 'RCPT-' . str_pad((string)((int)$row['payment_id']), 6, '0', STR_PAD_LEFT),
      'method' => [
        'code' => (string)($row['payment_method_code'] ?? ''),
        'label' => (string)($row['payment_method_label'] ?? '')
      ]
    ] : null,
    'sessionAt' => $sessionIso,
    'cancelDeadline' => $cancelDeadline,
    'canCancel' => $canCancel,
    'canReschedule' => $canReschedule
  ];
}

if ($method === 'GET') {
  if ($bookingsHasEmail) {
    $query = 'SELECT b.id, b.`type`, b.`package`, b.`promo`, b.`date_label`, b.`time_label`, '
      . 'b.`name` AS booking_name, b.`email` AS booking_email, b.`phone` AS booking_phone, '
      . 'b.`notes`, b.`status`, b.`created_at`, '
      . 'bp.id AS payment_id, bp.amount AS payment_amount, bp.currency AS payment_currency, '
      . 'bp.payment_status AS payment_status, bp.payment_type AS payment_type, bp.reference_no AS payment_reference_no, '
      . 'bp.paid_at AS payment_paid_at, bp.created_at AS payment_created_at, '
      . 'pm.code AS payment_method_code, pm.label AS payment_method_label '
      . 'FROM bookings b WHERE b.email = ? ORDER BY b.created_at DESC';
  } else if ($canJoinCustomers && $customerEmailCol !== null) {
    $nameExpr = $bookingsHasName ? 'b.`name`' : (($customerNameCol !== null) ? ('c.`' . $customerNameCol . '`') : "''");
    $phoneExpr = $bookingsHasPhone ? 'b.`phone`' : (($customerPhoneCol !== null) ? ('c.`' . $customerPhoneCol . '`') : "''");
    $query = 'SELECT b.id, b.`type`, b.`package`, b.`promo`, b.`date_label`, b.`time_label`, '
      . $nameExpr . ' AS booking_name, '
      . 'c.`' . $customerEmailCol . '` AS booking_email, '
      . $phoneExpr . ' AS booking_phone, '
      . 'b.`notes`, b.`status`, b.`created_at`, '
      . 'bp.id AS payment_id, bp.amount AS payment_amount, bp.currency AS payment_currency, '
      . 'bp.payment_status AS payment_status, bp.payment_type AS payment_type, bp.reference_no AS payment_reference_no, '
      . 'bp.paid_at AS payment_paid_at, bp.created_at AS payment_created_at, '
      . 'pm.code AS payment_method_code, pm.label AS payment_method_label '
      . 'FROM bookings b '
      . 'INNER JOIN customers c ON c.id = b.customer_id '
      . 'WHERE c.`' . $customerEmailCol . '` = ? '
      . 'ORDER BY b.created_at DESC';
  } else {
    json_response(500, ['ok' => false, 'error' => 'Bookings schema is missing a customer link (email/customer_id).']);
  }

  $query = str_replace('FROM bookings b WHERE',
    'FROM bookings b '
      . 'LEFT JOIN (SELECT p1.* FROM booking_payments p1 INNER JOIN (SELECT booking_id, MAX(id) AS latest_payment_id FROM booking_payments GROUP BY booking_id) latest ON latest.latest_payment_id = p1.id) bp ON bp.booking_id = b.id '
      . 'LEFT JOIN payment_methods pm ON pm.id = bp.payment_method_id '
      . 'WHERE',
    $query);

  $query = str_replace('FROM bookings b INNER JOIN customers c ON c.id = b.customer_id WHERE',
    'FROM bookings b '
      . 'INNER JOIN customers c ON c.id = b.customer_id '
      . 'LEFT JOIN (SELECT p1.* FROM booking_payments p1 INNER JOIN (SELECT booking_id, MAX(id) AS latest_payment_id FROM booking_payments GROUP BY booking_id) latest ON latest.latest_payment_id = p1.id) bp ON bp.booking_id = b.id '
      . 'LEFT JOIN payment_methods pm ON pm.id = bp.payment_method_id '
      . 'WHERE',
    $query);

  $stmt = $conn->prepare($query);
  $stmt->bind_param('s', $ownerEmail);
  $stmt->execute();
  $result = $stmt->get_result();

  $pending = [];
  $cancelled = [];
  $history = [];

  while ($row = $result->fetch_assoc()) {
    $mapped = map_booking_row([
      'id' => $row['id'],
      'type' => $row['type'],
      'package' => $row['package'],
      'promo' => $row['promo'],
      'date_label' => $row['date_label'],
      'time_label' => $row['time_label'],
      'name' => $row['booking_name'],
      'email' => $row['booking_email'],
      'phone' => $row['booking_phone'],
      'notes' => $row['notes'],
      'status' => $row['status'],
      'created_at' => $row['created_at'],
      'payment_id' => $row['payment_id'] ?? null,
      'payment_amount' => $row['payment_amount'] ?? null,
      'payment_currency' => $row['payment_currency'] ?? null,
      'payment_status' => $row['payment_status'] ?? null,
      'payment_type' => $row['payment_type'] ?? null,
      'payment_reference_no' => $row['payment_reference_no'] ?? null,
      'payment_paid_at' => $row['payment_paid_at'] ?? null,
      'payment_created_at' => $row['payment_created_at'] ?? null,
      'payment_method_code' => $row['payment_method_code'] ?? null,
      'payment_method_label' => $row['payment_method_label'] ?? null
    ]);
    if ($mapped['status'] === 'Pending') {
      $pending[] = $mapped;
    } else if ($mapped['status'] === 'Cancelled') {
      $cancelled[] = $mapped;
      $history[] = $mapped;
    } else {
      $history[] = $mapped;
    }
  }
  $stmt->close();

  usort($pending, function ($a, $b) {
    $aTs = strtotime((string)($a['createdAt'] ?? '')) ?: 0;
    $bTs = strtotime((string)($b['createdAt'] ?? '')) ?: 0;
    return $bTs <=> $aTs;
  });

  usort($history, function ($a, $b) {
    $aTs = strtotime((string)($a['createdAt'] ?? '')) ?: 0;
    $bTs = strtotime((string)($b['createdAt'] ?? '')) ?: 0;
    return $bTs <=> $aTs;
  });

  usort($cancelled, function ($a, $b) {
    $aTs = strtotime((string)($a['createdAt'] ?? '')) ?: 0;
    $bTs = strtotime((string)($b['createdAt'] ?? '')) ?: 0;
    return $bTs <=> $aTs;
  });

  json_response(200, [
    'ok' => true,
    'pendingBookings' => $pending,
    'cancelledBookings' => $cancelled,
    'historyBookings' => $history,
    'bookings' => array_merge($pending, $history)
  ]);
}

if ($method === 'PUT') {
  $body = read_json_body();
  $id = (int)($body['id'] ?? 0);
  $action = trim((string)($body['action'] ?? 'cancel'));
  if ($id <= 0) {
    json_response(422, ['ok' => false, 'error' => 'Booking id is required']);
  }

  if ($bookingsHasEmail) {
    $ownerQuery = 'SELECT b.id, b.date_label, b.time_label, b.status, b.email AS owner_email FROM bookings b WHERE b.id = ? LIMIT 1';
  } else if ($canJoinCustomers && $customerEmailCol !== null) {
    $ownerQuery = 'SELECT b.id, b.date_label, b.time_label, b.status, c.`' . $customerEmailCol . '` AS owner_email '
      . 'FROM bookings b INNER JOIN customers c ON c.id = b.customer_id '
      . 'WHERE b.id = ? LIMIT 1';
  } else {
    json_response(500, ['ok' => false, 'error' => 'Bookings schema is missing a customer link (email/customer_id).']);
  }

  $stmt = $conn->prepare($ownerQuery);
  $stmt->bind_param('i', $id);
  $stmt->execute();
  $result = $stmt->get_result();
  $booking = $result->fetch_assoc();
  $stmt->close();

  if (!$booking || (string)$booking['owner_email'] !== $ownerEmail) {
    json_response(404, ['ok' => false, 'error' => 'Booking not found']);
  }

  if ((string)$booking['status'] !== 'Pending') {
    json_response(409, ['ok' => false, 'error' => 'Only pending bookings can be changed']);
  }

  $sessionAt = parse_booking_session_at((string)$booking['date_label'], (string)$booking['time_label']);
  if (!($sessionAt instanceof DateTime)) {
    json_response(409, ['ok' => false, 'error' => 'Session date/time cannot be parsed for cancellation policy']);
  }

  $now = new DateTime();
  if ($sessionAt <= $now) {
    json_response(409, ['ok' => false, 'error' => 'This booking can no longer be changed because the scheduled time has started or passed.']);
  }

  if ($action === 'reschedule') {
    $newDateLabel = trim((string)($body['date'] ?? ''));
    $newTimeLabel = trim((string)($body['time'] ?? ''));

    if ($newDateLabel === '' || $newTimeLabel === '') {
      json_response(422, ['ok' => false, 'error' => 'New date and time are required to reschedule']);
    }

    $newSessionAt = parse_booking_session_at($newDateLabel, $newTimeLabel);
    if (!($newSessionAt instanceof DateTime)) {
      json_response(422, ['ok' => false, 'error' => 'Invalid date/time format for reschedule']);
    }

    if ($newSessionAt <= $now) {
      json_response(422, ['ok' => false, 'error' => 'Rescheduled session must be in the future']);
    }

    $updateStmt = $conn->prepare('UPDATE bookings SET date_label = ?, time_label = ?, status = "Pending" WHERE id = ?');
    $updateStmt->bind_param('ssi', $newDateLabel, $newTimeLabel, $id);
    $updateStmt->execute();
    $updateStmt->close();

    json_response(200, ['ok' => true]);
  }

  if ($action !== 'cancel') {
    json_response(422, ['ok' => false, 'error' => 'Unsupported action']);
  }

  $updateStmt = $conn->prepare('UPDATE bookings SET status = "Cancelled" WHERE id = ?');
  $updateStmt->bind_param('i', $id);
  $updateStmt->execute();
  $updateStmt->close();

  json_response(200, ['ok' => true]);
}

json_response(405, ['ok' => false, 'error' => 'Method not allowed']);
