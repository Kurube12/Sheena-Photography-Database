<?php
if (!empty($_SERVER['HTTP_ORIGIN'])) {
  $origin = $_SERVER['HTTP_ORIGIN'];
  $parts = parse_url($origin);
  $host = strtolower($parts['host'] ?? '');

  if ($host === 'localhost' || $host === '127.0.0.1') {
    header('Access-Control-Allow-Origin: ' . $origin);
    header('Vary: Origin');
    header('Access-Control-Allow-Credentials: true');
    header('Access-Control-Allow-Headers: Content-Type, X-Requested-With');
    header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');

    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
      http_response_code(204);
      exit;
    }
  }
}

if (session_status() !== PHP_SESSION_ACTIVE) {
  session_start();
}

header('Content-Type: application/json; charset=utf-8');
ini_set('display_errors', '0');
error_reporting(E_ALL);

set_error_handler(function ($severity, $message, $file, $line) {
  throw new ErrorException($message, 0, $severity, $file, $line);
});

set_exception_handler(function ($exception) {
  http_response_code(500);
  echo json_encode([
    'ok' => false,
    'error' => 'Server error: ' . $exception->getMessage()
  ]);
  exit;
});

require_once __DIR__ . '/../config.php';

function json_response($statusCode, $payload) {
  http_response_code($statusCode);
  echo json_encode($payload);
  exit;
}

function read_json_body() {
  $raw = file_get_contents('php://input');
  if ($raw === false || $raw === '') {
    return [];
  }

  $data = json_decode($raw, true);
  if (!is_array($data)) {
    json_response(400, ['ok' => false, 'error' => 'Invalid JSON body']);
  }
  return $data;
}

function app_base_url() {
  $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
  $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
  $scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
  $rootPath = rtrim(dirname(dirname($scriptName)), '/');
  if ($rootPath === '/' || $rootPath === '.') {
    $rootPath = '';
  }

  return $scheme . '://' . $host . $rootPath;
}

function build_email_verification_url($email, $token) {
  return app_base_url() . '/api/verify-email.php?email=' . rawurlencode($email) . '&token=' . rawurlencode($token);
}

function send_text_email($to, $subject, $message) {
  $fromEmail = defined('MAIL_FROM_EMAIL') ? MAIL_FROM_EMAIL : 'no-reply@sheena.local';
  $fromName = defined('MAIL_FROM_NAME') ? MAIL_FROM_NAME : 'Sheena Photography';
  // Try Mailtrap Sending API first (if configured), then SMTP (if configured), then PHP mail().
  $lastError = '';

  if (defined('MAILTRAP_API_TOKEN') && MAILTRAP_API_TOKEN) {
    $apiUrl = defined('MAILTRAP_API_URL') && MAILTRAP_API_URL ? MAILTRAP_API_URL : 'https://send.api.mailtrap.io/api/send';
    $payload = [
      'from' => [ 'email' => $fromEmail, 'name' => $fromName ],
      'to' => [ [ 'email' => $to ] ],
      'subject' => $subject,
      'text' => $message
    ];

    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $apiUrl);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
      'Content-Type: application/json',
      'Authorization: Bearer ' . MAILTRAP_API_TOKEN
    ]);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
    curl_setopt($ch, CURLOPT_TIMEOUT, 10);

    $resp = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlErr = curl_error($ch);
    curl_close($ch);

    if ($resp !== false && $httpCode >= 200 && $httpCode < 300) {
      return true;
    }

    $lastError = 'Mailtrap API failed: HTTP ' . $httpCode . ' curlErr=' . $curlErr . ' resp=' . substr((string)$resp, 0, 1000);
    error_log($lastError);
  }

  // If SMTP is configured, try sending via SMTP (supports plain LOGIN on standard ports).
  if (defined('MAIL_SMTP_HOST') && MAIL_SMTP_HOST && defined('MAIL_SMTP_USER') && MAIL_SMTP_USER) {
    try {
      $smtpHost = MAIL_SMTP_HOST;
      $smtpPort = defined('MAIL_SMTP_PORT') && MAIL_SMTP_PORT ? MAIL_SMTP_PORT : 25;
      $smtpUser = MAIL_SMTP_USER;
      $smtpPass = MAIL_SMTP_PASS;

      $ok = send_via_smtp($smtpHost, (int)$smtpPort, $smtpUser, $smtpPass, $fromEmail, $fromName, $to, $subject, $message);
      if ($ok) {
        return true;
      }
    } catch (Throwable $e) {
      $lastError = 'SMTP send failed: ' . $e->getMessage();
      error_log($lastError);
    }
  }

  // Final fallback to PHP mail().
  $headers = [
    'MIME-Version: 1.0',
    'Content-Type: text/plain; charset=UTF-8',
    'From: ' . $fromName . ' <' . $fromEmail . '>',
    'Reply-To: ' . $fromEmail
  ];

  try {
    $ok = mail($to, $subject, $message, implode("\r\n", $headers));
    if (!$ok) {
      error_log('mail() returned false. lastError=' . $lastError);
    }
    return $ok;
  } catch (Throwable $exception) {
    error_log('mail() failed: ' . $exception->getMessage() . ' lastError=' . $lastError);
    return false;
  }
}

function send_via_smtp($host, $port, $user, $pass, $fromEmail, $fromName, $to, $subject, $body) {
  $timeout = 10;
  $remote = $host . ':' . $port;
  $fp = @fsockopen($host, $port, $errno, $errstr, $timeout);
  if (!$fp) {
    throw new RuntimeException('Unable to connect to SMTP server ' . $remote . ' err=' . $errno . ' ' . $errstr);
  }

  stream_set_timeout($fp, $timeout);
  $expect = function($code) use ($fp) {
    $line = '';
    while (($str = fgets($fp, 515)) !== false) {
      $line .= $str;
      if (isset($str[3]) && $str[3] === ' ') break;
    }
    if ($line === '') {
      throw new RuntimeException('SMTP: no response from server');
    }
    $prefix = substr(trim($line), 0, 3);
    return $prefix;
  };

  $code = $expect();
  if ((int)$code >= 400) {
    fclose($fp);
    throw new RuntimeException('SMTP greet failed: ' . $code);
  }

  $hostName = gethostname() ?: 'localhost';
  fwrite($fp, "EHLO $hostName\r\n");
  $ehlo = $expect();

  // AUTH LOGIN
  fwrite($fp, "AUTH LOGIN\r\n");
  $authPrompt = $expect();
  if ((int)$authPrompt >= 400) {
    fclose($fp);
    throw new RuntimeException('SMTP AUTH not accepted: ' . $authPrompt);
  }

  fwrite($fp, base64_encode($user) . "\r\n");
  $userResp = $expect();
  fwrite($fp, base64_encode($pass) . "\r\n");
  $passResp = $expect();
  if ((int)$passResp >= 400) {
    fclose($fp);
    throw new RuntimeException('SMTP auth failed: ' . $passResp);
  }

  fwrite($fp, 'MAIL FROM: <' . $fromEmail . '>\r\n');
  $mailFromResp = $expect();
  if ((int)$mailFromResp >= 400) {
    fclose($fp);
    throw new RuntimeException('MAIL FROM rejected: ' . $mailFromResp);
  }

  fwrite($fp, 'RCPT TO: <' . $to . '>\r\n');
  $rcptResp = $expect();
  if ((int)$rcptResp >= 400) {
    fclose($fp);
    throw new RuntimeException('RCPT TO rejected: ' . $rcptResp);
  }

  fwrite($fp, "DATA\r\n");
  $dataResp = $expect();
  if ((int)$dataResp >= 400) {
    fclose($fp);
    throw new RuntimeException('DATA rejected: ' . $dataResp);
  }

  $headers = [];
  $headers[] = 'From: ' . $fromName . ' <' . $fromEmail . '>';
  $headers[] = 'To: ' . $to;
  $headers[] = 'Subject: ' . $subject;
  $headers[] = 'MIME-Version: 1.0';
  $headers[] = 'Content-Type: text/plain; charset=UTF-8';

  $msg = implode("\r\n", $headers) . "\r\n\r\n" . $body . "\r\n.\r\n";
  fwrite($fp, $msg);
  $endResp = $expect();
  if ((int)$endResp >= 400) {
    fclose($fp);
    throw new RuntimeException('Message body rejected: ' . $endResp);
  }

  fwrite($fp, "QUIT\r\n");
  fclose($fp);
  return true;
}

function db() {
  static $mysqli = null;
  static $connectedPort = null;
  if ($mysqli !== null) {
    return $mysqli;
  }

  mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

  try {
    $portsToTry = defined('DB_PORT_FALLBACKS') && is_array(DB_PORT_FALLBACKS) ? DB_PORT_FALLBACKS : [DB_PORT];
    $bootstrapConn = null;

    foreach ($portsToTry as $port) {
      try {
        $bootstrapConn = new mysqli(DB_HOST, DB_USER, DB_PASS, '', (int) $port);
        $connectedPort = (int) $port;
        break;
      } catch (Throwable $connectionError) {
        $bootstrapConn = null;
      }
    }

    if (!$bootstrapConn) {
      throw new RuntimeException('Unable to connect to MySQL on any configured port.');
    }

    if (defined('DB_AUTO_INIT') && DB_AUTO_INIT) {
      $bootstrapConn->set_charset('utf8mb4');
      initialize_database($bootstrapConn);
    }

    if (!$bootstrapConn->select_db(DB_NAME)) {
      throw new RuntimeException('Unable to select database ' . DB_NAME . '.');
    }

    $mysqli = $bootstrapConn;
  } catch (Throwable $e) {
    $portsLabel = defined('DB_PORT_FALLBACKS') && is_array(DB_PORT_FALLBACKS) ? implode(', ', DB_PORT_FALLBACKS) : (string) DB_PORT;
    $message = 'Database connection failed at ' . DB_HOST . ' using ports [' . $portsLabel . ']. ' . $e->getMessage();
    if (strpos($e->getMessage(), 'Connection refused') !== false || strpos($e->getMessage(), 'No connection could be made') !== false) {
      $message .= ' If you are using XAMPP, make sure MySQL is running and that no other service is already using port 3306.';
    }
    json_response(500, ['ok' => false, 'error' => $message]);
  }

  $mysqli->set_charset('utf8mb4');

  if ($connectedPort !== null) {
    $GLOBALS['photography_db_connected_port'] = $connectedPort;
  }

  // Enforce lifecycle rule: pending bookings that already passed are auto-cancelled.
  auto_cancel_expired_pending_bookings($mysqli);

  return $mysqli;
}

function initialize_database($conn) {
  $dbNameEscaped = '`' . str_replace('`', '``', DB_NAME) . '`';
  $conn->query('CREATE DATABASE IF NOT EXISTS ' . $dbNameEscaped . ' CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
  $conn->query('USE ' . $dbNameEscaped);

  $conn->query(
    'CREATE TABLE IF NOT EXISTS owners (
      id INT AUTO_INCREMENT PRIMARY KEY,
      email VARCHAR(190) NOT NULL UNIQUE,
      password_hash VARCHAR(255) NOT NULL,
      display_name VARCHAR(120) NOT NULL,
      is_admin BOOLEAN DEFAULT FALSE,
      email_verified_at DATETIME NULL,
      email_verification_token_hash VARCHAR(64) NULL,
      email_verification_sent_at DATETIME NULL,
      created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB'
  );

  $conn->query(
    'CREATE TABLE IF NOT EXISTS pending_signups (
      id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
      email VARCHAR(190) NOT NULL UNIQUE,
      password_hash VARCHAR(255) NOT NULL,
      display_name VARCHAR(120) NOT NULL,
      verification_token_hash VARCHAR(64) NOT NULL,
      verification_sent_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
      updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB'
  );

  ensure_column_exists($conn, DB_NAME, 'owners', 'display_name', 'ALTER TABLE owners ADD COLUMN display_name VARCHAR(120) NOT NULL DEFAULT "Owner"');
  ensure_column_exists($conn, DB_NAME, 'owners', 'is_admin', 'ALTER TABLE owners ADD COLUMN is_admin BOOLEAN DEFAULT FALSE');
  ensure_column_exists($conn, DB_NAME, 'owners', 'email_verified_at', 'ALTER TABLE owners ADD COLUMN email_verified_at DATETIME NULL');
  ensure_column_exists($conn, DB_NAME, 'owners', 'email_verification_token_hash', 'ALTER TABLE owners ADD COLUMN email_verification_token_hash VARCHAR(64) NULL');
  ensure_column_exists($conn, DB_NAME, 'owners', 'email_verification_sent_at', 'ALTER TABLE owners ADD COLUMN email_verification_sent_at DATETIME NULL');
  ensure_column_exists($conn, DB_NAME, 'owners', 'created_at', 'ALTER TABLE owners ADD COLUMN created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP');
  ensure_column_exists($conn, DB_NAME, 'owners', 'email', 'ALTER TABLE owners ADD COLUMN email VARCHAR(190) NOT NULL DEFAULT ""');
  ensure_column_exists($conn, DB_NAME, 'owners', 'password_hash', 'ALTER TABLE owners ADD COLUMN password_hash VARCHAR(255) NOT NULL DEFAULT ""');
  ensure_column_exists($conn, DB_NAME, 'pending_signups', 'email', 'ALTER TABLE pending_signups ADD COLUMN email VARCHAR(190) NOT NULL DEFAULT ""');
  ensure_column_exists($conn, DB_NAME, 'pending_signups', 'password_hash', 'ALTER TABLE pending_signups ADD COLUMN password_hash VARCHAR(255) NOT NULL DEFAULT ""');
  ensure_column_exists($conn, DB_NAME, 'pending_signups', 'display_name', 'ALTER TABLE pending_signups ADD COLUMN display_name VARCHAR(120) NOT NULL DEFAULT "Client"');
  ensure_column_exists($conn, DB_NAME, 'pending_signups', 'verification_token_hash', 'ALTER TABLE pending_signups ADD COLUMN verification_token_hash VARCHAR(64) NOT NULL DEFAULT ""');
  ensure_column_exists($conn, DB_NAME, 'pending_signups', 'verification_sent_at', 'ALTER TABLE pending_signups ADD COLUMN verification_sent_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP');
  ensure_column_exists($conn, DB_NAME, 'pending_signups', 'verification_code_hash', 'ALTER TABLE pending_signups ADD COLUMN verification_code_hash VARCHAR(64) NULL');
  ensure_column_exists($conn, DB_NAME, 'pending_signups', 'created_at', 'ALTER TABLE pending_signups ADD COLUMN created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP');
  ensure_column_exists($conn, DB_NAME, 'pending_signups', 'updated_at', 'ALTER TABLE pending_signups ADD COLUMN updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP');
  $conn->query(
    'CREATE TABLE IF NOT EXISTS bookings (
      id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
      `type` VARCHAR(80) NOT NULL,
      `package` VARCHAR(80) NOT NULL,
      `promo` VARCHAR(120) NOT NULL DEFAULT "None",
      date_label VARCHAR(120) NOT NULL,
      time_label VARCHAR(80) NOT NULL,
      `name` VARCHAR(160) NOT NULL,
      email VARCHAR(190) NOT NULL,
      phone VARCHAR(80) NOT NULL,
      notes TEXT NOT NULL,
      status ENUM("Pending", "Confirmed", "Cancelled") NOT NULL DEFAULT "Pending",
      created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
      updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB'
  );

  $conn->query(
    'CREATE TABLE IF NOT EXISTS customers (
      id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
      name VARCHAR(160) NOT NULL DEFAULT "",
      email VARCHAR(190) NOT NULL UNIQUE,
      phone VARCHAR(80) NOT NULL DEFAULT "",
      created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
      updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB'
  );

  $conn->query(
    'CREATE TABLE IF NOT EXISTS payment_methods (
      id SMALLINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
      code VARCHAR(30) NOT NULL UNIQUE,
      label VARCHAR(60) NOT NULL,
      is_online BOOLEAN NOT NULL DEFAULT FALSE,
      is_active BOOLEAN NOT NULL DEFAULT TRUE,
      created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB'
  );

  $conn->query(
    'CREATE TABLE IF NOT EXISTS booking_payments (
      id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
      booking_id BIGINT UNSIGNED NOT NULL,
      payment_method_id SMALLINT UNSIGNED NOT NULL,
      amount DECIMAL(10,2) NOT NULL,
      currency CHAR(3) NOT NULL DEFAULT "PHP",
      payment_status ENUM("Pending", "AwaitingProof", "Paid", "Failed", "Refunded") NOT NULL DEFAULT "Pending",
      payment_type ENUM("Full", "Deposit", "Balance") NOT NULL DEFAULT "Full",
      reference_no VARCHAR(120) NULL,
      proof_url VARCHAR(255) NULL,
      paid_at DATETIME NULL,
      created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
      updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      CONSTRAINT fk_booking_payments_booking FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE CASCADE,
      CONSTRAINT fk_booking_payments_method FOREIGN KEY (payment_method_id) REFERENCES payment_methods(id)
    ) ENGINE=InnoDB'
  );

  ensure_column_exists($conn, DB_NAME, 'customers', 'name', 'ALTER TABLE customers ADD COLUMN name VARCHAR(160) NOT NULL DEFAULT ""');
  ensure_column_exists($conn, DB_NAME, 'customers', 'email', 'ALTER TABLE customers ADD COLUMN email VARCHAR(190) NOT NULL DEFAULT ""');
  ensure_column_exists($conn, DB_NAME, 'customers', 'phone', 'ALTER TABLE customers ADD COLUMN phone VARCHAR(80) NOT NULL DEFAULT ""');
  ensure_column_exists($conn, DB_NAME, 'customers', 'created_at', 'ALTER TABLE customers ADD COLUMN created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP');
  ensure_column_exists($conn, DB_NAME, 'customers', 'updated_at', 'ALTER TABLE customers ADD COLUMN updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP');
  ensure_column_exists($conn, DB_NAME, 'bookings', 'customer_id', 'ALTER TABLE bookings ADD COLUMN customer_id BIGINT UNSIGNED NULL');

  ensure_column_exists($conn, DB_NAME, 'bookings', 'package', 'ALTER TABLE bookings ADD COLUMN `package` VARCHAR(80) NOT NULL DEFAULT "Standard"');
  ensure_column_exists($conn, DB_NAME, 'bookings', 'promo', 'ALTER TABLE bookings ADD COLUMN `promo` VARCHAR(120) NOT NULL DEFAULT "None"');
  ensure_column_exists($conn, DB_NAME, 'bookings', 'date_label', 'ALTER TABLE bookings ADD COLUMN date_label VARCHAR(120) NOT NULL DEFAULT "Not selected"');
  ensure_column_exists($conn, DB_NAME, 'bookings', 'time_label', 'ALTER TABLE bookings ADD COLUMN time_label VARCHAR(80) NOT NULL DEFAULT "Not selected"');
  ensure_column_exists($conn, DB_NAME, 'bookings', 'status', 'ALTER TABLE bookings ADD COLUMN status ENUM("Pending", "Confirmed", "Cancelled") NOT NULL DEFAULT "Pending"');
  ensure_column_exists($conn, DB_NAME, 'bookings', 'updated_at', 'ALTER TABLE bookings ADD COLUMN updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP');
  ensure_booking_status_supports_done($conn, DB_NAME);
  ensure_payment_method_id_capacity($conn, DB_NAME);

  $conn->query(
    'INSERT INTO payment_methods (code, label, is_online, is_active)
     VALUES
     ("CASH", "Cash", FALSE, TRUE),
     ("GCASH", "GCash", TRUE, TRUE),
     ("CARD", "Credit/Debit Card", TRUE, TRUE)
     ON DUPLICATE KEY UPDATE
       label = VALUES(label),
       is_online = VALUES(is_online),
       is_active = VALUES(is_active)'
  );

  if (table_column_exists($conn, DB_NAME, 'bookings', 'email') && table_column_exists($conn, DB_NAME, 'bookings', 'customer_id')) {
    $nameExpr = table_column_exists($conn, DB_NAME, 'bookings', 'name') ? 'COALESCE(`name`, "")' : '""';
    $phoneExpr = table_column_exists($conn, DB_NAME, 'bookings', 'phone') ? 'COALESCE(phone, "")' : '""';

    $conn->query(
      'INSERT IGNORE INTO customers (email, name, phone)
       SELECT DISTINCT email, ' . $nameExpr . ', ' . $phoneExpr . '
       FROM bookings
       WHERE email IS NOT NULL AND email <> ""'
    );

    $conn->query(
      'UPDATE bookings b
       INNER JOIN customers c ON c.email = b.email
       SET b.customer_id = c.id
       WHERE (b.customer_id IS NULL OR b.customer_id = 0) AND b.email IS NOT NULL AND b.email <> ""'
    );
  }

  $adminEmail = defined('ADMIN_EMAIL') ? ADMIN_EMAIL : 'owner@sheena.local';
  $adminPassword = defined('ADMIN_PASSWORD') ? ADMIN_PASSWORD : 'owner123';
  $adminName = defined('ADMIN_NAME') ? ADMIN_NAME : 'Owner';

  $stmt = $conn->prepare('SELECT id FROM owners WHERE email = ? LIMIT 1');
  $stmt->bind_param('s', $adminEmail);
  $stmt->execute();
  $result = $stmt->get_result();
  $owner = $result->fetch_assoc();
  $stmt->close();

  if (!$owner) {
    $hash = password_hash($adminPassword, PASSWORD_BCRYPT);
    $insert = $conn->prepare('INSERT INTO owners (email, password_hash, display_name, is_admin, email_verified_at, email_verification_token_hash, email_verification_sent_at) VALUES (?, ?, ?, TRUE, CURRENT_TIMESTAMP, NULL, NULL)');
    $insert->bind_param('sss', $adminEmail, $hash, $adminName);
    $insert->execute();
    $insert->close();
    return;
  }

  $hash = password_hash($adminPassword, PASSWORD_BCRYPT);
  $update = $conn->prepare('UPDATE owners SET password_hash = ?, display_name = ?, is_admin = TRUE, email_verified_at = CURRENT_TIMESTAMP, email_verification_token_hash = NULL, email_verification_sent_at = NULL WHERE email = ?');
  $update->bind_param('sss', $hash, $adminName, $adminEmail);
  $update->execute();
  $update->close();
}

function ensure_column_exists($conn, $dbName, $tableName, $columnName, $alterSql) {
  $db = $conn->real_escape_string($dbName);
  $table = $conn->real_escape_string($tableName);
  $column = $conn->real_escape_string($columnName);

  $query = "SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = '$db' AND TABLE_NAME = '$table' AND COLUMN_NAME = '$column' LIMIT 1";
  $exists = $conn->query($query);
  if ($exists && $exists->num_rows > 0) {
    return;
  }

  $conn->query($alterSql);
}

function ensure_booking_status_supports_done($conn, $dbName) {
  $db = $conn->real_escape_string($dbName);
  $query = "SELECT COLUMN_TYPE FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = '$db' AND TABLE_NAME = 'bookings' AND COLUMN_NAME = 'status' LIMIT 1";
  $result = $conn->query($query);

  if (!$result || $result->num_rows === 0) {
    return;
  }

  $row = $result->fetch_assoc();
  $columnType = (string)($row['COLUMN_TYPE'] ?? '');
  if (strpos($columnType, "'Done'") !== false) {
    return;
  }

  $conn->query('ALTER TABLE bookings MODIFY COLUMN status ENUM("Pending", "Confirmed", "Cancelled", "Done") NOT NULL DEFAULT "Pending"');
}

function ensure_payment_method_id_capacity($conn, $dbName) {
  if (!table_exists($conn, $dbName, 'payment_methods') || !table_exists($conn, $dbName, 'booking_payments')) {
    return;
  }

  $db = $conn->real_escape_string($dbName);
  $columnQuery = "SELECT COLUMN_TYPE FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = '$db' AND TABLE_NAME = 'payment_methods' AND COLUMN_NAME = 'id' LIMIT 1";
  $result = $conn->query($columnQuery);
  $needsUpgrade = false;
  if ($result && $result->num_rows > 0) {
    $row = $result->fetch_assoc();
    $columnType = strtolower((string)($row['COLUMN_TYPE'] ?? ''));
    $needsUpgrade = strpos($columnType, 'tinyint') !== false;
  }

  if (!$needsUpgrade) {
    return;
  }

  $fkResult = $conn->query(
    "SELECT CONSTRAINT_NAME
     FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE
     WHERE TABLE_SCHEMA = '$db'
       AND TABLE_NAME = 'booking_payments'
       AND COLUMN_NAME = 'payment_method_id'
       AND REFERENCED_TABLE_NAME = 'payment_methods'
     LIMIT 1"
  );

  if ($fkResult && $fkResult->num_rows > 0) {
    $fkRow = $fkResult->fetch_assoc();
    $fkName = (string)($fkRow['CONSTRAINT_NAME'] ?? '');
    if ($fkName !== '') {
      $safeFkName = str_replace('`', '``', $fkName);
      $conn->query('ALTER TABLE booking_payments DROP FOREIGN KEY `' . $safeFkName . '`');
    }
  }

  $conn->query('ALTER TABLE payment_methods MODIFY COLUMN id SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT');
  $conn->query('ALTER TABLE booking_payments MODIFY COLUMN payment_method_id SMALLINT UNSIGNED NOT NULL');
  $conn->query('ALTER TABLE booking_payments ADD CONSTRAINT fk_booking_payments_method FOREIGN KEY (payment_method_id) REFERENCES payment_methods(id)');
}

function table_exists($conn, $dbName, $tableName) {
  static $cache = [];
  $key = $dbName . '|' . $tableName;
  if (array_key_exists($key, $cache)) {
    return $cache[$key];
  }

  $db = $conn->real_escape_string($dbName);
  $table = $conn->real_escape_string($tableName);
  $query = "SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = '$db' AND TABLE_NAME = '$table' LIMIT 1";
  $result = $conn->query($query);
  $exists = $result && $result->num_rows > 0;
  $cache[$key] = $exists;
  return $exists;
}

function table_column_exists($conn, $dbName, $tableName, $columnName) {
  static $cache = [];
  $key = $dbName . '|' . $tableName . '|' . $columnName;
  if (array_key_exists($key, $cache)) {
    return $cache[$key];
  }

  $db = $conn->real_escape_string($dbName);
  $table = $conn->real_escape_string($tableName);
  $column = $conn->real_escape_string($columnName);
  $query = "SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = '$db' AND TABLE_NAME = '$table' AND COLUMN_NAME = '$column' LIMIT 1";
  $result = $conn->query($query);
  $exists = $result && $result->num_rows > 0;
  $cache[$key] = $exists;
  return $exists;
}

function first_existing_column($conn, $dbName, $tableName, $candidates) {
  foreach ($candidates as $candidate) {
    if (table_column_exists($conn, $dbName, $tableName, $candidate)) {
      return $candidate;
    }
  }
  return null;
}

function db_bind_params($stmt, $types, $values) {
  if ($types === '' || empty($values)) {
    return;
  }

  $bind = [$types];
  foreach ($values as $idx => $value) {
    $bind[] = &$values[$idx];
  }
  call_user_func_array([$stmt, 'bind_param'], $bind);
}

function parse_booking_datetime_label_to_timestamp($dateLabel, $timeLabel) {
  $combined = trim((string)$dateLabel . ' ' . (string)$timeLabel);
  if ($combined === '') {
    return null;
  }

  $ts = strtotime($combined);
  if ($ts !== false) {
    return $ts;
  }

  $compactDate = preg_replace('/^[A-Za-z]+,\s*/', '', (string)$dateLabel);
  $compactCombined = trim((string)$compactDate . ' ' . (string)$timeLabel);
  if ($compactCombined === '') {
    return null;
  }

  $ts = strtotime($compactCombined);
  if ($ts !== false) {
    return $ts;
  }

  return null;
}

function auto_cancel_expired_pending_bookings($conn) {
  if (!table_exists($conn, DB_NAME, 'bookings')) {
    return;
  }
  if (!table_column_exists($conn, DB_NAME, 'bookings', 'status')
    || !table_column_exists($conn, DB_NAME, 'bookings', 'date_label')
    || !table_column_exists($conn, DB_NAME, 'bookings', 'time_label')) {
    return;
  }

  $result = $conn->query('SELECT id, date_label, time_label FROM bookings WHERE status = "Pending"');
  if (!$result) {
    return;
  }

  $nowTs = time();
  $expiredIds = [];

  while ($row = $result->fetch_assoc()) {
    $bookingTs = parse_booking_datetime_label_to_timestamp($row['date_label'] ?? '', $row['time_label'] ?? '');
    if ($bookingTs !== null && $bookingTs <= $nowTs) {
      $expiredIds[] = (int)($row['id'] ?? 0);
    }
  }

  if (empty($expiredIds)) {
    return;
  }

  $stmt = $conn->prepare('UPDATE bookings SET status = "Cancelled" WHERE id = ? AND status = "Pending"');
  foreach ($expiredIds as $bookingId) {
    if ($bookingId <= 0) {
      continue;
    }
    $stmt->bind_param('i', $bookingId);
    $stmt->execute();
  }
  $stmt->close();
}

function resolve_customer_id_for_booking($conn, $name, $email, $phone) {
  if (!table_exists($conn, DB_NAME, 'customers')) {
    return 0;
  }

  $idCol = first_existing_column($conn, DB_NAME, 'customers', ['id', 'customer_id']);
  if ($idCol === null) {
    return 0;
  }

  $emailCol = first_existing_column($conn, DB_NAME, 'customers', ['email', 'customer_email']);
  $phoneCol = first_existing_column($conn, DB_NAME, 'customers', ['phone', 'mobile', 'contact_number']);
  $nameCol = first_existing_column($conn, DB_NAME, 'customers', ['name', 'full_name', 'customer_name']);

  if ($emailCol !== null && trim((string)$email) !== '') {
    $stmt = $conn->prepare('SELECT `' . $idCol . '` AS id FROM customers WHERE `' . $emailCol . '` = ? LIMIT 1');
    $lookupEmail = trim((string)$email);
    $stmt->bind_param('s', $lookupEmail);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if ($row) {
      return (int)$row['id'];
    }
  }

  if ($phoneCol !== null && trim((string)$phone) !== '') {
    $stmt = $conn->prepare('SELECT `' . $idCol . '` AS id FROM customers WHERE `' . $phoneCol . '` = ? LIMIT 1');
    $lookupPhone = trim((string)$phone);
    $stmt->bind_param('s', $lookupPhone);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if ($row) {
      return (int)$row['id'];
    }
  }

  $columns = [];
  $values = [];
  $types = '';

  if ($nameCol !== null && trim((string)$name) !== '') {
    $columns[] = '`' . $nameCol . '`';
    $values[] = trim((string)$name);
    $types .= 's';
  }
  if ($emailCol !== null && trim((string)$email) !== '') {
    $columns[] = '`' . $emailCol . '`';
    $values[] = trim((string)$email);
    $types .= 's';
  }
  if ($phoneCol !== null && trim((string)$phone) !== '') {
    $columns[] = '`' . $phoneCol . '`';
    $values[] = trim((string)$phone);
    $types .= 's';
  }

  if (empty($columns)) {
    return 0;
  }

  try {
    $sql = 'INSERT INTO customers (' . implode(', ', $columns) . ') VALUES (' . implode(', ', array_fill(0, count($columns), '?')) . ')';
    $stmt = $conn->prepare($sql);
    db_bind_params($stmt, $types, $values);
    $stmt->execute();
    $newId = (int)$stmt->insert_id;
    $stmt->close();
    if ($newId > 0) {
      return $newId;
    }
  } catch (Throwable $e) {
    // Retry lookup below for race conditions with unique constraints.
  }

  if ($emailCol !== null && trim((string)$email) !== '') {
    $stmt = $conn->prepare('SELECT `' . $idCol . '` AS id FROM customers WHERE `' . $emailCol . '` = ? LIMIT 1');
    $lookupEmail = trim((string)$email);
    $stmt->bind_param('s', $lookupEmail);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if ($row) {
      return (int)$row['id'];
    }
  }

  if ($phoneCol !== null && trim((string)$phone) !== '') {
    $stmt = $conn->prepare('SELECT `' . $idCol . '` AS id FROM customers WHERE `' . $phoneCol . '` = ? LIMIT 1');
    $lookupPhone = trim((string)$phone);
    $stmt->bind_param('s', $lookupPhone);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if ($row) {
      return (int)$row['id'];
    }
  }

  return 0;
}

function require_owner() {
  if (empty($_SESSION['owner_id'])) {
    json_response(401, ['ok' => false, 'error' => 'Owner login required']);
  }
}

function require_admin() {
  require_owner();

  $ownerId = (int)$_SESSION['owner_id'];
  $conn = db();
  $stmt = $conn->prepare('SELECT is_admin FROM owners WHERE id = ? LIMIT 1');
  $stmt->bind_param('i', $ownerId);
  $stmt->execute();
  $result = $stmt->get_result();
  $owner = $result->fetch_assoc();
  $stmt->close();

  if (!$owner || (int)$owner['is_admin'] !== 1) {
    json_response(403, ['ok' => false, 'error' => 'Admin access required']);
  }
}

function make_verification_token() {
  return bin2hex(random_bytes(24));
}