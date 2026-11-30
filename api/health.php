<?php
require_once __DIR__ . '/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
  json_response(405, ['ok' => false, 'error' => 'Method not allowed']);
}

$conn = db();
$version = $conn->query('SELECT VERSION() AS version')->fetch_assoc();

json_response(200, [
  'ok' => true,
  'message' => 'API and database are ready',
  'database' => [
    'name' => DB_NAME,
    'version' => $version ? $version['version'] : null
  ],
  'admin' => [
    'email' => defined('ADMIN_EMAIL') ? ADMIN_EMAIL : 'owner@sheena.local'
  ]
]);
