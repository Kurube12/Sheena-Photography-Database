Photography Database - Owner Setup Guide (Windows)

1) Requirements
- XAMPP installed (Apache + MySQL + PHP), or
- PHP 8.1+ and MySQL/MariaDB installed separately

2) Recommended local URL
Use ONE of these depending on how you run the project:

A) If running with PHP built-in server:
- http://127.0.0.1:5501/log-in.html
- API check: http://127.0.0.1:8000/api/health.php

B) If running through XAMPP Apache (project inside htdocs):
- http://localhost/PhotographyDatabase/index.html
- API check: http://localhost/PhotographyDatabase/api/health.php

Important:
- Do NOT use Live Server URL for login/API (PHP won’t execute there).
- Keep your PHP/Apache server running while using the site.

3) Start commands

A) PHP built-in server (from project root):
- If php is in PATH:
  php -S 127.0.0.1:8000
- If using XAMPP PHP path:
  "C:\xampp\php\php.exe" -S 127.0.0.1:8000

B) XAMPP:
- Start Apache
- Start MySQL
- Open the localhost/PhotographyDatabase URL above

4) Database config (config.php)
Set:
- DB_HOST = 127.0.0.1
- DB_PORT = 3306
- DB_NAME = photography_db
- DB_USER = root
- DB_PASS = (empty for default XAMPP)

You can also override these with environment variables instead of editing config.php:
- PHOTOGRAPHY_DB_HOST
- PHOTOGRAPHY_DB_PORT
- PHOTOGRAPHY_DB_NAME
- PHOTOGRAPHY_DB_USER
- PHOTOGRAPHY_DB_PASS

5) Auto setup
On first API call (health/login/signup), the app can auto-create:
- database: photography_db
- tables: owners, bookings
- default owner account

6) Owner login
- Email: owner@sheena.local
- Password: owner123

7) If “localhost can’t be reached”
- Server is not running.
- Start PHP or Apache first, then refresh URL.
- Test API health link to confirm backend is alive.

8) If MySQL fails to start in XAMPP
Common cause:
- Port 3306 is already being used by another MySQL/MariaDB service

Quick checks:
- Run XAMPP as Administrator
- Stop any other MySQL or MariaDB Windows service
- If another database already uses 3306, change XAMPP MySQL to 3307 and set PHOTOGRAPHY_DB_PORT to 3307
- Ensure C:\xampp\mysql\data is writable
- Check log: C:\xampp\mysql\data\mysql_error.log

9) Admin access behavior
- Login at log-in.html
- admin.html requires owner session
- If not logged in, admin page redirects to login automatically

10) Manual SQL (optional)
- File: database/schema.sql
- Use only if you do not want auto-setup