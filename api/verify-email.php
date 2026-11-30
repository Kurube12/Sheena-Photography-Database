<?php
require_once __DIR__ . '/bootstrap.php';

// Support both GET token flow (clickable link) and POST code flow (offline/dev numeric code).
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
  $email = strtolower(trim((string)($_GET['email'] ?? '')));
  $token = trim((string)($_GET['token'] ?? ''));

  if ($email === '' || $token === '') {
    header('Location: ../log-in.html?verified=0');
    exit;
  }

  $tokenHash = hash('sha256', $token);
  $conn = db();
  $stmt = $conn->prepare('SELECT id, password_hash, display_name, verification_token_hash FROM pending_signups WHERE email = ? LIMIT 1');
  $stmt->bind_param('s', $email);
  $stmt->execute();
  $result = $stmt->get_result();
  $pending = $result->fetch_assoc();
  $stmt->close();

  if ($pending) {
    if (!hash_equals((string)$pending['verification_token_hash'], $tokenHash)) {
      header('Location: ../log-in.html?verified=0');
      exit;
    }

    $ownerStmt = $conn->prepare('SELECT id, email_verified_at FROM owners WHERE email = ? LIMIT 1');
    $ownerStmt->bind_param('s', $email);
    $ownerStmt->execute();
    $ownerResult = $ownerStmt->get_result();
    $owner = $ownerResult->fetch_assoc();
    $ownerStmt->close();

    if ($owner && !empty($owner['email_verified_at'])) {
      $cleanup = $conn->prepare('DELETE FROM pending_signups WHERE email = ?');
      $cleanup->bind_param('s', $email);
      $cleanup->execute();
      $cleanup->close();
      header('Location: ../log-in.html?verified=1');
      exit;
    }

    if ($owner) {
      $update = $conn->prepare('UPDATE owners SET password_hash = ?, display_name = ?, is_admin = FALSE, email_verified_at = CURRENT_TIMESTAMP, email_verification_token_hash = NULL, email_verification_sent_at = NULL WHERE email = ?');
      $update->bind_param('sss', $pending['password_hash'], $pending['display_name'], $email);
      $update->execute();
      $update->close();
    } else {
      $insert = $conn->prepare('INSERT INTO owners (email, password_hash, display_name, is_admin, email_verified_at, email_verification_token_hash, email_verification_sent_at) VALUES (?, ?, ?, FALSE, CURRENT_TIMESTAMP, NULL, NULL)');
      $insert->bind_param('sss', $email, $pending['password_hash'], $pending['display_name']);
      $insert->execute();
      $insert->close();
    }

    $cleanup = $conn->prepare('DELETE FROM pending_signups WHERE email = ?');
    $cleanup->bind_param('s', $email);
    $cleanup->execute();
    $cleanup->close();

    header('Location: ../log-in.html?verified=1');
    exit;
  }

  $stmt = $conn->prepare('SELECT id, email_verified_at, email_verification_token_hash FROM owners WHERE email = ? LIMIT 1');
  $stmt->bind_param('s', $email);
  $stmt->execute();
  $result = $stmt->get_result();
  $owner = $result->fetch_assoc();
  $stmt->close();

  if (!$owner) {
    header('Location: ../log-in.html?verified=0');
    exit;
  }

  if (!empty($owner['email_verified_at'])) {
    header('Location: ../log-in.html?verified=1');
    exit;
  }

  if (empty($owner['email_verification_token_hash']) || !hash_equals((string)$owner['email_verification_token_hash'], $tokenHash)) {
    header('Location: ../log-in.html?verified=0');
    exit;
  }

  $update = $conn->prepare('UPDATE owners SET email_verified_at = CURRENT_TIMESTAMP, email_verification_token_hash = NULL, email_verification_sent_at = NULL WHERE id = ?');
  $update->bind_param('i', $owner['id']);
  $update->execute();
  $update->close();

  header('Location: ../log-in.html?verified=1');
  exit;

} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
  // Expect JSON: { email: string, code: string }
  $body = read_json_body();
  $email = strtolower(trim((string)($body['email'] ?? '')));
  $code = trim((string)($body['code'] ?? ''));

  if ($email === '' || $code === '') {
    json_response(422, ['ok' => false, 'error' => 'Email and code are required']);
  }

  $codeHash = hash('sha256', $code);
  $conn = db();

  $stmt = $conn->prepare('SELECT id, password_hash, display_name, verification_code_hash FROM pending_signups WHERE email = ? LIMIT 1');
  $stmt->bind_param('s', $email);
  $stmt->execute();
  $result = $stmt->get_result();
  $pending = $result->fetch_assoc();
  $stmt->close();

  if (!$pending) {
    json_response(404, ['ok' => false, 'error' => 'No pending signup found for this email']);
  }

  if (empty($pending['verification_code_hash']) || !hash_equals((string)$pending['verification_code_hash'], $codeHash)) {
    json_response(403, ['ok' => false, 'error' => 'Invalid verification code']);
  }

  // create or update owner
  $ownerStmt = $conn->prepare('SELECT id FROM owners WHERE email = ? LIMIT 1');
  $ownerStmt->bind_param('s', $email);
  $ownerStmt->execute();
  $ownerRes = $ownerStmt->get_result();
  $owner = $ownerRes->fetch_assoc();
  $ownerStmt->close();

  if ($owner) {
    $update = $conn->prepare('UPDATE owners SET password_hash = ?, display_name = ?, is_admin = FALSE, email_verified_at = CURRENT_TIMESTAMP, email_verification_token_hash = NULL, email_verification_sent_at = NULL WHERE email = ?');
    $update->bind_param('sss', $pending['password_hash'], $pending['display_name'], $email);
    $update->execute();
    $update->close();
    $ownerId = $owner['id'];
  } else {
    $insert = $conn->prepare('INSERT INTO owners (email, password_hash, display_name, is_admin, email_verified_at, email_verification_token_hash, email_verification_sent_at) VALUES (?, ?, ?, FALSE, CURRENT_TIMESTAMP, NULL, NULL)');
    $insert->bind_param('sss', $email, $pending['password_hash'], $pending['display_name']);
    $insert->execute();
    $ownerId = $insert->insert_id;
    $insert->close();
  }

  $cleanup = $conn->prepare('DELETE FROM pending_signups WHERE email = ?');
  $cleanup->bind_param('s', $email);
  $cleanup->execute();
  $cleanup->close();

  // Auto-login after verification
  $_SESSION['owner_id'] = $ownerId;

  json_response(200, ['ok' => true, 'message' => 'Email verified and account created', 'redirect' => '../index.html']);

} else {
  json_response(405, ['ok' => false, 'error' => 'Method not allowed']);
}