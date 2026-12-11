# Hangout Hub

Organize hangouts with friends and faculty: football matches, gaming nights, Montazah picnics, coffee breaks and more. Browse detailed suggestions on `/ideas`, pick a plan and create a room with that activity preselected. Create an account, verify it with a one-time code, invite people and chat.

## Features

- Email or optional WhatsApp OTP verification
- Ready-made activity rooms with privacy and capacity defaults
- Private rooms hidden from public listings and from non-members
- Invite links, owner-approved join requests and member-only chat
- PHP sessions, password hashing, request rate limits and CSRF protection

## Stack

| Layer | Choice |
| --- | --- |
| App and API | PHP 8.1+ |
| Database | SQLite through PDO |
| Chat updates | Browser polling, no separate server |
| Auth | PHP sessions and `password_hash` |
| Email OTP | SMTP or Brevo transactional email API |
| WhatsApp OTP | Optional Twilio REST API |

## Quick start

Requirements: PHP 8.1+, `pdo_sqlite`, and OpenSSL. Copy `.env.example` to `.env`, configure email if you want to test registration, then run:

```sh
php -S 127.0.0.1:8000 -t public public/router.php
```

Open <http://127.0.0.1:8000>. The SQLite database is created automatically at `var/hangout.sqlite`. No Node.js, npm, Composer, or build step is required.

See [docs/SETUP.md](docs/SETUP.md) for deployment and mail configuration and [docs/PRIVACY.md](docs/PRIVACY.md) for access rules.

## License

MIT
