# PHP + MySQL Setup (Owner-Only Admin)

## 1) Requirements
- PHP 8.1+
- MySQL 8+ (or MariaDB 10.5+)

## 2) Instant database setup (automatic)
No manual import is required.

When the first API request runs, PHP auto-creates:
- database: `photography_db`
- tables: `owners`, `pending_signups`, `customers`, `bookings`, `payment_methods`, `booking_payments`
- default admin account

Default admin credentials:
- Email: owner@sheena.local
- Password: owner123

If you prefer manual setup, you can still run [database/schema.sql](database/schema.sql).

Signup now stores a pending record first and only creates the account after email verification. For that to work, your PHP environment must have outbound mail configured. On Windows/XAMPP, that usually means setting up SMTP in `php.ini` or using a mail service that your PHP installation can reach.

## 3) Configure DB credentials
1. Open [config.php](config.php).
2. Set DB_HOST, DB_PORT, DB_NAME, DB_USER, DB_PASS to your local MySQL values.

You can also override the same settings with environment variables instead of editing the file:
- PHOTOGRAPHY_DB_HOST
- PHOTOGRAPHY_DB_PORT
- PHOTOGRAPHY_DB_NAME
- PHOTOGRAPHY_DB_USER
- PHOTOGRAPHY_DB_PASS

## 4) Run with PHP server (not Live Server)
From workspace root:

```powershell
php -S 127.0.0.1:8000
```

Then open:
- http://127.0.0.1:8000/index.html

## 5) Verify API and DB instantly
Open:
- http://127.0.0.1:8000/api/health.php

Expected response:
- `{ "ok": true, ... }`

## 6) Owner-only admin access
- Use [log-in.html](log-in.html) to authenticate as owner.
- [admin.html](admin.html) checks owner session via API and redirects to login when not authenticated.

## 7) If XAMPP MySQL will not start
The most common cause is a port conflict on 3306.

Quick checks:
- Stop any other MySQL or MariaDB Windows service.
- Restart XAMPP as Administrator.
- If another database already uses 3306, change XAMPP MySQL to 3307 and set PHOTOGRAPHY_DB_PORT to 3307.
- Check the XAMPP MySQL error log for the exact startup failure.

## API files
- [api/login.php](api/login.php)
- [api/logout.php](api/logout.php)
- [api/session.php](api/session.php)
- [api/bookings.php](api/bookings.php)
- [api/booking.php](api/booking.php)
- [api/health.php](api/health.php)
