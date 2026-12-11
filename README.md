# Hangout Hub (PHP + SQLite)

A simple private-first hangout app for friends: accounts, email OTP verification, public/private rooms, room membership and chat.

## Requirements

- PHP 8.1 or newer
- PHP extensions: `pdo_sqlite`, `openssl`, `mbstring`
- Composer
- Gmail account with 2-Step Verification and a Google App Password (for email OTP)

Check PHP extensions:

```bash
php -m | grep -Ei "pdo_sqlite|openssl|mbstring"
```

## 1. Install

```bash
cp .env.example .env
composer install
```

Open `.env` and set your Gmail details:

```env
SMTP_USER="your.address@gmail.com"
SMTP_PASS="your-16-char-google-app-password"
MAIL_FROM="Hangout Hub <your.address@gmail.com>"
```

Use a Google App Password, not your regular Gmail password. Keep `.env` private.

## 2. Run locally

From the project root:

```bash
php -S 127.0.0.1:8000 -t public public/router.php
```

Open `http://127.0.0.1:8000`.

The SQLite database is created automatically at `var/hangout.sqlite`.

## 3. Features

- Create an account and sign in with email and password
- Sign in and sign out
- Fixed 30-minute sign-in session with a visible countdown; reloading the page does not extend it
- Browse, filter, and create public or private rooms
- Join public rooms
- Join private rooms using an invite code
- Post and vote on community activity ideas
- Send and read room messages with other room members; chat refreshes every 2.5 seconds
- Customize each room chat with colors, patterns, dimming, and a local background image
- Responsive layout for mobile and desktop

## 4. Important notes

- Do not upload `.env`, database files, or `vendor/` to GitHub.
- For production, use HTTPS, set `APP_DEBUG="false"`, use a strong server configuration, add rate limits to OTP/login endpoints, and back up the SQLite database.
- WhatsApp OTP is shown as optional configuration only. This starter project currently sends OTP by email; Twilio WhatsApp sending is not implemented.
- The app uses PHP sessions and CSRF tokens. Deploy with the web server document root set to the `public/` folder.
- If email sending fails, check `SMTP_USER`, `SMTP_PASS`, port `465`, and `SMTP_SECURE="ssl"`. Check your PHP/server error log for the detailed PHPMailer error.

## 5. GitHub

```bash
git init
git add .
git commit -m "Create Hangout Hub PHP app"
git branch -M main
git remote add origin https://github.com/elmeee-1/hangout-hub.git
git push -u origin main
```

If the remote already contains commits, pull/merge before pushing. Never force-push unless you intentionally want to replace remote history.
