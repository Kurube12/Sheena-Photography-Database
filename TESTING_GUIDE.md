# Testing the Signup & Verification Flow Locally

This guide walks you through testing the complete signup → email verification → login flow without a public domain.

## Prerequisites

- XAMPP (PHP & MySQL) running
- Access to your local server

## Option A: Using Built-in PHP Server (Recommended for Testing)

### Step 1: Start the PHP server

Open PowerShell and run:

```powershell
cd c:\Users\joseph\OneDrive\Desktop\PhotographyDatabase
php -S localhost:8000
```

Wait for output like:
```
[Wed May 08 11:00:00 2026] PHP 8.x.x Development Server started at http://localhost:8000
```

### Step 2: Open the login page

Visit: `http://localhost:8000/log-in.html`

### Step 3: Create a test account

1. Click "Sign up"
2. Enter email: `testuser@example.com` (or any email)
3. Enter password: `TestPassword123`
4. Click "Sign Up"

### Step 4: Get the verification code

The system will attempt to send an email. Check these in order:

**If using Mailtrap:**
- Log in to Mailtrap → Inbox → find the email from "Sheena Photography"
- Copy the 6-digit code from the email body

**If using local mail():**
- Check your system mail (if configured)
- Or check the server logs for errors: `php -S localhost:8000` output

**Fallback: Check the database directly**
```powershell
mysql -u root -p photography_db
SELECT verification_code_hash FROM pending_signups WHERE email = 'testuser@example.com';
```
(This shows the hash, not the code—use the code from your email)

### Step 5: Verify the email

1. The verification form should appear automatically after signup
2. Email field is pre-filled
3. Enter the 6-digit code
4. Click "Verify Email"
5. You should see: "Email verified! You can now log in"

### Step 6: Log in

1. Click "Back to login" or wait 2 seconds
2. Enter email and password
3. Click "Log In"
4. You should see your profile dashboard

## Option B: Using XAMPP (If You Prefer)

If you're running XAMPP with htdocs:

1. Place this project in `C:\xampp\htdocs\PhotographyDatabase`
2. Start Apache & MySQL from XAMPP Control Panel
3. Visit: `http://localhost/PhotographyDatabase/log-in.html`
4. Follow Steps 3-6 from above

## Email Testing Setup

### Using Mailtrap (Recommended for testing)

Set the environment variable before starting your server:

```powershell
$env:PHOTOGRAPHY_MAILTRAP_API_TOKEN = 'your_sending_api_token_here'
php -S localhost:8000
```

Then sign up and check Mailtrap Inbox for the email with the code.

### Using local mail()

If Mailtrap is not configured, PHP will try `mail()`:
- On XAMPP Windows, this often fails unless configured with Sendmail
- Check `php.ini` in `C:\xampp\php\php.ini` for sendmail settings
- Or use a test SMTP service

## Troubleshooting

**"Email sent but I don't see a code"**
- Check Mailtrap Inbox (Settings → Testing → Inbox)
- Check spam folder
- Look for a "Sheena Photography" sender email

**"Verification code incorrect"**
- Copy the full 6-digit code (no spaces)
- Ensure you're entering it exactly as shown in the email

**"No pending signup found"**
- Your signup may have failed to create a pending record
- Check browser console (F12) for errors
- Check server output in PowerShell

**"No email received"**
- If not using Mailtrap, Mailtrap API token is probably not set
- Try using code verification directly with the database code
- Or set `PHOTOGRAPHY_MAILTRAP_API_TOKEN` env var and restart server

## Direct Database Verification (If Email Fails)

If you want to bypass email and verify directly in the database:

```powershell
php -c test_signup_verify_flow.php
```

This will:
1. Create a test account
2. Show you the verification code
3. Verify it automatically
4. Confirm the account is ready to log in
5. Clean up the test account

## Next Steps

After successful local testing:
1. Deploy to a real server with a verified domain
2. Configure real email settings (Mailtrap or your email provider)
3. Test the full flow end-to-end with real email delivery
