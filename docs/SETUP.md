# Setup guide

## Requirements

- PHP 8.1 or newer
- PHP extensions: `pdo_sqlite` and `openssl`
- A writable project directory (the app creates `var/hangout.sqlite`)
- Email provider credentials: SMTP or a Brevo API key, plus a verified sender

Check extensions with:

```sh
php -m
```

## Configure

Copy `.env.example` to `.env`. Set the public app URL and email settings:

| Variable | Meaning |
| --- | --- |
| `APP_URL` | Public app URL used in invitation links |
| `DATABASE_PATH` | SQLite file path; defaults to `var/hangout.sqlite` |
| `MAIL_PROVIDER` | `smtp` (default) or `brevo` |
| `BREVO_API_KEY` | Brevo API key; required only when `MAIL_PROVIDER=brevo` |
| `SMTP_HOST/PORT/SECURE` | SMTP provider; Gmail uses `smtp.gmail.com`, `465`, `true` |
| `SMTP_EHLO_DOMAIN` | Optional valid hostname or IP sent to the SMTP server |
| `SMTP_USER` / `SMTP_PASS` | SMTP account and app password |
| `MAIL_FROM` | Optional sender, e.g. `Hangout Hub <you@gmail.com>` |
| `WHATSAPP_ENABLED` | Set to `true` to enable optional WhatsApp verification |
| `TWILIO_ACCOUNT_SID/AUTH_TOKEN` | Credentials from Twilio |
| `TWILIO_WHATSAPP_FROM` | Approved WhatsApp sender |
| `DEFAULT_OTP_CHANNEL` | `EMAIL` by default |

Never commit `.env`. For Gmail, use a Google App Password; do not use your regular account password.

### Enable WhatsApp verification with Twilio

WhatsApp can be tested locally, but it requires a Twilio account and WhatsApp sender configuration:

1. Configure a Twilio WhatsApp Sandbox or an approved WhatsApp sender, then add its account SID and auth token to your private environment settings.
2. Set `WHATSAPP_ENABLED="true"` and `TWILIO_WHATSAPP_FROM` to the sender shown in Twilio.
3. Keep `DEFAULT_OTP_CHANNEL="EMAIL"` to keep email selected by default, or set it to `WHATSAPP` to preselect WhatsApp.
4. With the Twilio Sandbox, each test recipient must first join the sandbox. Production messaging requires an approved sender and may require approved templates.

The registration form disables WhatsApp until the feature is enabled and all Twilio settings are present. No deployment is needed for local testing.

### Use Brevo instead of Gmail SMTP

You can send verification emails through Brevo without deploying the app:

1. Create a Brevo account, verify the sender email address, and create an API key.
2. Set `MAIL_PROVIDER="brevo"`, `BREVO_API_KEY` to your key, and `MAIL_FROM` to the verified sender.
3. Keep the key private and restart the local PHP server before testing registration.

The app sends transactional email through [Brevo's API](https://developers.brevo.com/reference/send-transac-email). Brevo must accept the sender address; an API key alone does not verify a sender.

## Run locally

From the project directory:

```sh
php -S 127.0.0.1:8000 -t public public/router.php
```

Registration is available at `/register`; after entering the received code, create rooms at `/rooms`. Chat updates are fetched every few seconds, so no WebSocket service is needed.

## Deploy

Point the web server document root to `public/`, enable URL rewriting for the provided `.htaccess` rules (Apache), and ensure the PHP process can write to the configured SQLite database directory. Use HTTPS in production so session cookies are marked secure. Keep the database and `.env` outside public web access, and configure regular database backups.

The included PHP development server is for local use only. For production, use a maintained PHP web server such as Apache or Nginx with PHP-FPM.
