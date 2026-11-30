<?php
require_once __DIR__ . '/bootstrap.php';

$method = $_SERVER['REQUEST_METHOD'];
$conn = db();

function normalize_payment_method_code($value) {
  return strtoupper(trim((string)$value));
}

function compute_booking_amount($type, $package) {
  $normalizedType = strtolower(trim((string)$type));
  $normalizedPackage = strtolower(trim((string)$package));

  $pricing = [
    'birthday' => [
      'basic' => 3500.00,
      'standard' => 8000.00,
      'premium' => 12000.00
    ],
    'wedding' => [
      'basic' => 7000.00,
      'standard' => 12000.00,
      'premium' => 16000.00
    ]
  ];

  if (isset($pricing[$normalizedType]) && isset($pricing[$normalizedType][$normalizedPackage])) {
    return (float)$pricing[$normalizedType][$normalizedPackage];
  }

  if (isset($pricing['birthday'][$normalizedPackage])) {
    return (float)$pricing['birthday'][$normalizedPackage];
  }

  return 5000.00;
}

function get_booking_summary($conn, $bookingId) {
  $stmt = $conn->prepare('SELECT id, type, `package`, promo, date_label, time_label, status FROM bookings WHERE id = ? LIMIT 1');
  $stmt->bind_param('i', $bookingId);
  $stmt->execute();
  $booking = $stmt->get_result()->fetch_assoc();
  $stmt->close();

  if (!$booking) {
    return null;
  }

  return [
    'id' => (int)$booking['id'],
    'type' => (string)$booking['type'],
    'package' => (string)$booking['package'],
    'promo' => (string)$booking['promo'],
    'date' => (string)$booking['date_label'],
    'time' => (string)$booking['time_label'],
    'status' => (string)$booking['status']
  ];
}

function normalize_payment_status_value($value) {
  $raw = trim((string)$value);
  $allowed = ['Pending', 'AwaitingProof', 'Paid', 'Failed', 'Refunded'];
  if (in_array($raw, $allowed, true)) {
    return $raw;
  }
  return 'Pending';
}

if ($method === 'GET') {
  $methodsResult = $conn->query('SELECT id, code, label, is_online FROM payment_methods WHERE is_active = TRUE ORDER BY id ASC');
  $methods = [];

  while ($row = $methodsResult->fetch_assoc()) {
    $methods[] = [
      'id' => (int)$row['id'],
      'code' => (string)$row['code'],
      'label' => (string)$row['label'],
      'isOnline' => (bool)$row['is_online']
    ];
  }

  $bookingId = isset($_GET['booking_id']) ? (int)$_GET['booking_id'] : 0;
  $adminMode = isset($_GET['admin']) && (string)$_GET['admin'] === '1';

  if ($adminMode) {
    require_admin();

    $query = 'SELECT
      bp.id,
      bp.booking_id,
      bp.amount,
      bp.currency,
      bp.payment_status,
      bp.payment_type,
      bp.reference_no,
      bp.proof_url,
      bp.paid_at,
      bp.created_at,
      pm.code AS method_code,
      pm.label AS method_label,
      pm.is_online,
      b.name AS booking_name,
      b.email AS booking_email,
      b.phone AS booking_phone,
      b.type AS booking_type,
      b.package AS booking_package,
      b.date_label AS booking_date,
      b.time_label AS booking_time,
      b.status AS booking_status
    FROM booking_payments bp
    INNER JOIN payment_methods pm ON pm.id = bp.payment_method_id
    INNER JOIN bookings b ON b.id = bp.booking_id
    ORDER BY bp.created_at DESC, bp.id DESC';

    $result = $conn->query($query);
    $payments = [];
    while ($row = $result->fetch_assoc()) {
      $payments[] = [
        'id' => (int)$row['id'],
        'bookingId' => (int)$row['booking_id'],
        'amount' => (float)$row['amount'],
        'currency' => (string)$row['currency'],
        'status' => (string)$row['payment_status'],
        'type' => (string)$row['payment_type'],
        'referenceNo' => (string)($row['reference_no'] ?? ''),
        'proofUrl' => (string)($row['proof_url'] ?? ''),
        'paidAt' => (string)($row['paid_at'] ?? ''),
        'createdAt' => (string)$row['created_at'],
        'method' => [
          'code' => (string)$row['method_code'],
          'label' => (string)$row['method_label'],
          'isOnline' => (bool)$row['is_online']
        ],
        'booking' => [
          'id' => (int)$row['booking_id'],
          'name' => (string)$row['booking_name'],
          'email' => (string)$row['booking_email'],
          'phone' => (string)$row['booking_phone'],
          'type' => (string)$row['booking_type'],
          'package' => (string)$row['booking_package'],
          'date' => (string)$row['booking_date'],
          'time' => (string)$row['booking_time'],
          'status' => (string)$row['booking_status']
        ]
      ];
    }

    json_response(200, ['ok' => true, 'payments' => $payments]);
  }

  if ($bookingId <= 0) {
    json_response(200, ['ok' => true, 'methods' => $methods]);
  }

  $summary = get_booking_summary($conn, $bookingId);
  if (!$summary) {
    json_response(404, ['ok' => false, 'error' => 'Booking not found']);
  }

  $latestPayment = null;
  $paymentStmt = $conn->prepare(
    'SELECT bp.id, bp.amount, bp.currency, bp.payment_status, bp.payment_type, bp.reference_no, bp.proof_url, bp.created_at,
            pm.code AS method_code, pm.label AS method_label, pm.is_online
     FROM booking_payments bp
     INNER JOIN payment_methods pm ON pm.id = bp.payment_method_id
     WHERE bp.booking_id = ?
     ORDER BY bp.created_at DESC, bp.id DESC
     LIMIT 1'
  );
  $paymentStmt->bind_param('i', $bookingId);
  $paymentStmt->execute();
  $paymentRow = $paymentStmt->get_result()->fetch_assoc();
  $paymentStmt->close();

  if ($paymentRow) {
    $latestPayment = [
      'id' => (int)$paymentRow['id'],
      'amount' => (float)$paymentRow['amount'],
      'currency' => (string)$paymentRow['currency'],
      'status' => (string)$paymentRow['payment_status'],
      'type' => (string)$paymentRow['payment_type'],
      'referenceNo' => (string)($paymentRow['reference_no'] ?? ''),
      'proofUrl' => (string)($paymentRow['proof_url'] ?? ''),
      'createdAt' => (string)$paymentRow['created_at'],
      'method' => [
        'code' => (string)$paymentRow['method_code'],
        'label' => (string)$paymentRow['method_label'],
        'isOnline' => (bool)$paymentRow['is_online']
      ]
    ];
  }

  json_response(200, [
    'ok' => true,
    'methods' => $methods,
    'booking' => $summary,
    'latestPayment' => $latestPayment,
    'suggestedAmount' => compute_booking_amount($summary['type'], $summary['package'])
  ]);
}

if ($method === 'POST') {
  $body = read_json_body();

  $bookingId = (int)($body['bookingId'] ?? 0);
  $paymentMethodCode = normalize_payment_method_code($body['paymentMethodCode'] ?? '');
  $paymentType = trim((string)($body['paymentType'] ?? 'Full'));
  $referenceNo = trim((string)($body['referenceNo'] ?? ''));
  $proofUrl = trim((string)($body['proofUrl'] ?? ''));

  if ($bookingId <= 0) {
    json_response(422, ['ok' => false, 'error' => 'Booking id is required']);
  }
  if ($paymentMethodCode === '') {
    json_response(422, ['ok' => false, 'error' => 'Payment method is required']);
  }

  $allowedTypes = ['Full', 'Deposit', 'Balance'];
  if (!in_array($paymentType, $allowedTypes, true)) {
    $paymentType = 'Full';
  }

  $booking = get_booking_summary($conn, $bookingId);
  if (!$booking) {
    json_response(404, ['ok' => false, 'error' => 'Booking not found']);
  }

  $methodStmt = $conn->prepare('SELECT id, code, label, is_online FROM payment_methods WHERE code = ? AND is_active = TRUE LIMIT 1');
  $methodStmt->bind_param('s', $paymentMethodCode);
  $methodStmt->execute();
  $methodRow = $methodStmt->get_result()->fetch_assoc();
  $methodStmt->close();

  if (!$methodRow) {
    json_response(422, ['ok' => false, 'error' => 'Selected payment method is not available']);
  }

  $methodId = (int)$methodRow['id'];
  $isOnline = (int)$methodRow['is_online'] === 1;

  if (!$isOnline) {
    $paymentType = 'Full';
  }

  $paymentStatus = 'Pending';
  if ($isOnline) {
    $paymentStatus = $referenceNo !== '' ? 'AwaitingProof' : 'Pending';
  }

  $amount = compute_booking_amount($booking['type'], $booking['package']);

  $insert = $conn->prepare(
    'INSERT INTO booking_payments (
      booking_id,
      payment_method_id,
      amount,
      currency,
      payment_status,
      payment_type,
      reference_no,
      proof_url,
      paid_at
    ) VALUES (?, ?, ?, "PHP", ?, ?, ?, ?, NULL)'
  );
  $insert->bind_param('iidssss', $bookingId, $methodId, $amount, $paymentStatus, $paymentType, $referenceNo, $proofUrl);
  $insert->execute();
  $paymentId = (int)$insert->insert_id;
  $insert->close();

  json_response(201, [
    'ok' => true,
    'payment' => [
      'id' => $paymentId,
      'bookingId' => $bookingId,
      'amount' => $amount,
      'currency' => 'PHP',
      'status' => $paymentStatus,
      'type' => $paymentType,
      'referenceNo' => $referenceNo,
      'proofUrl' => $proofUrl,
      'method' => [
        'id' => $methodId,
        'code' => (string)$methodRow['code'],
        'label' => (string)$methodRow['label'],
        'isOnline' => $isOnline
      ]
    ]
  ]);
}

if ($method === 'PUT') {
  require_admin();
  $body = read_json_body();

  $paymentId = (int)($body['paymentId'] ?? 0);
  $paymentStatus = normalize_payment_status_value($body['status'] ?? 'Pending');
  $referenceNo = trim((string)($body['referenceNo'] ?? ''));

  if ($paymentId <= 0) {
    json_response(422, ['ok' => false, 'error' => 'Payment id is required']);
  }

  $selectStmt = $conn->prepare('SELECT id, reference_no FROM booking_payments WHERE id = ? LIMIT 1');
  $selectStmt->bind_param('i', $paymentId);
  $selectStmt->execute();
  $existing = $selectStmt->get_result()->fetch_assoc();
  $selectStmt->close();

  if (!$existing) {
    json_response(404, ['ok' => false, 'error' => 'Payment not found']);
  }

  $finalReference = $referenceNo !== '' ? $referenceNo : (string)($existing['reference_no'] ?? '');

  if ($paymentStatus === 'Paid') {
    $updateStmt = $conn->prepare(
      'UPDATE booking_payments
       SET payment_status = ?, reference_no = ?, paid_at = COALESCE(paid_at, NOW())
       WHERE id = ?'
    );
    $updateStmt->bind_param('ssi', $paymentStatus, $finalReference, $paymentId);
    $updateStmt->execute();
    $updateStmt->close();
  } else {
    $updateStmt = $conn->prepare(
      'UPDATE booking_payments
       SET payment_status = ?, reference_no = ?
       WHERE id = ?'
    );
    $updateStmt->bind_param('ssi', $paymentStatus, $finalReference, $paymentId);
    $updateStmt->execute();
    $updateStmt->close();
  }

  $rowStmt = $conn->prepare(
    'SELECT bp.id, bp.booking_id, bp.amount, bp.currency, bp.payment_status, bp.payment_type, bp.reference_no, bp.proof_url, bp.paid_at, bp.created_at,
            pm.code AS method_code, pm.label AS method_label, pm.is_online
     FROM booking_payments bp
     INNER JOIN payment_methods pm ON pm.id = bp.payment_method_id
     WHERE bp.id = ?
     LIMIT 1'
  );
  $rowStmt->bind_param('i', $paymentId);
  $rowStmt->execute();
  $row = $rowStmt->get_result()->fetch_assoc();
  $rowStmt->close();

  json_response(200, [
    'ok' => true,
    'payment' => [
      'id' => (int)$row['id'],
      'bookingId' => (int)$row['booking_id'],
      'amount' => (float)$row['amount'],
      'currency' => (string)$row['currency'],
      'status' => (string)$row['payment_status'],
      'type' => (string)$row['payment_type'],
      'referenceNo' => (string)($row['reference_no'] ?? ''),
      'proofUrl' => (string)($row['proof_url'] ?? ''),
      'paidAt' => (string)($row['paid_at'] ?? ''),
      'createdAt' => (string)$row['created_at'],
      'method' => [
        'code' => (string)$row['method_code'],
        'label' => (string)$row['method_label'],
        'isOnline' => (bool)$row['is_online']
      ]
    ]
  ]);
}

json_response(405, ['ok' => false, 'error' => 'Method not allowed']);
