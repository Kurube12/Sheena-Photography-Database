<?php
// Update these values for your local MySQL setup.
// You can also override them with environment variables:
// PHOTOGRAPHY_DB_HOST, PHOTOGRAPHY_DB_PORT, PHOTOGRAPHY_DB_NAME,
// PHOTOGRAPHY_DB_USER, PHOTOGRAPHY_DB_PASS.

if (!function_exists('photography_env')) {
	function photography_env($name, $default) {
		$value = getenv($name);
		return ($value === false || $value === '') ? $default : $value;
	}
}

define('DB_HOST', photography_env('PHOTOGRAPHY_DB_HOST', '127.0.0.1'));
define('DB_PORT', (int) photography_env('PHOTOGRAPHY_DB_PORT', 3306));
define('DB_NAME', photography_env('PHOTOGRAPHY_DB_NAME', 'photography_db'));
define('DB_USER', photography_env('PHOTOGRAPHY_DB_USER', 'root'));
define('DB_PASS', photography_env('PHOTOGRAPHY_DB_PASS', ''));

// Ports to try if the configured port is unavailable. This helps when XAMPP
// MySQL has been moved off 3306 to avoid a Windows service conflict.
define('DB_PORT_FALLBACKS', [DB_PORT, 3307]);

// When true, the API creates the database/tables automatically if missing.
define('DB_AUTO_INIT', true);

// Default admin account seeded during auto-init.
define('ADMIN_EMAIL', 'owner@sheena.local');
define('ADMIN_PASSWORD', 'owner123');
define('ADMIN_NAME', 'Owner');

// Email sender used for signup verification messages.
define('MAIL_FROM_EMAIL', photography_env('PHOTOGRAPHY_MAIL_FROM_EMAIL', 'no-reply@sheena.local'));
define('MAIL_FROM_NAME', photography_env('PHOTOGRAPHY_MAIL_FROM_NAME', 'Sheena Photography'));

// Mailtrap Sending API (optional). Set PHOTOGRAPHY_MAILTRAP_API_TOKEN or override the URL.
define('MAILTRAP_API_TOKEN', photography_env('PHOTOGRAPHY_MAILTRAP_API_TOKEN', ''));
define('MAILTRAP_API_URL', photography_env('PHOTOGRAPHY_MAILTRAP_API_URL', 'https://send.api.mailtrap.io/api/send'));

// Optional SMTP settings (useful if you prefer SMTP or Mailtrap Sending API is unavailable)
define('MAIL_SMTP_HOST', photography_env('PHOTOGRAPHY_MAIL_SMTP_HOST', ''));
define('MAIL_SMTP_PORT', (int) photography_env('PHOTOGRAPHY_MAIL_SMTP_PORT', 0));
define('MAIL_SMTP_USER', photography_env('PHOTOGRAPHY_MAIL_SMTP_USER', ''));
define('MAIL_SMTP_PASS', photography_env('PHOTOGRAPHY_MAIL_SMTP_PASS', ''));
// If your SMTP requires TLS and you want to attempt STARTTLS, set to true; otherwise leave false.
define('MAIL_SMTP_STARTTLS', photography_env('PHOTOGRAPHY_MAIL_SMTP_STARTTLS', '0') === '1');