<?php
require_once __DIR__ . '/bootstrap.php';
require_admin();

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
  json_response(405, ['ok' => false, 'error' => 'Method not allowed']);
}

$conn = db();

$customerCountExpr = '0';
if (table_column_exists($conn, DB_NAME, 'bookings', 'email')) {
  $customerCountExpr = 'COUNT(DISTINCT email)';
} else if (table_column_exists($conn, DB_NAME, 'bookings', 'customer_id')) {
  $customerCountExpr = 'COUNT(DISTINCT customer_id)';
}

$result = $conn->query(
  'SELECT
    COUNT(*) AS total_bookings,
    SUM(status = "Pending") AS pending_bookings,
    SUM(status = "Confirmed") AS confirmed_bookings,
    SUM(status = "Done") AS done_bookings,
    SUM(status = "Cancelled") AS cancelled_bookings,
    ' . $customerCountExpr . ' AS total_customers
   FROM bookings'
);

$row = $result ? $result->fetch_assoc() : null;

json_response(200, [
  'ok' => true,
  'stats' => [
    'totalBookings' => (int)($row['total_bookings'] ?? 0),
    'pendingBookings' => (int)($row['pending_bookings'] ?? 0),
    'confirmedBookings' => (int)($row['confirmed_bookings'] ?? 0),
    'doneBookings' => (int)($row['done_bookings'] ?? 0),
    'cancelledBookings' => (int)($row['cancelled_bookings'] ?? 0),
    'totalCustomers' => (int)($row['total_customers'] ?? 0)
  ]
]);
