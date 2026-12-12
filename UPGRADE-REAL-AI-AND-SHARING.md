# Hangout Hub: real rooms and AI upgrade

This branch adds database-backed campus posts and reactions, real room membership and room chat UI, and a server-side AI assistant. The assistant is an AI tool, not a fake human account. It is instructed to recommend only public rooms that actually exist in the database.

## Apply locally

```bash
git fetch origin
git checkout upgrade/real-ai-live-rooms
git pull origin upgrade/real-ai-live-rooms
composer install
```

Keep your existing `.env` and `var/hangout.sqlite` files. The schema additions are created automatically on the next request.

## Enable real AI

Add the following to `.env` and use your own provider API key:

```env
AI_API_KEY="your-provider-api-key"
AI_MODEL="gpt-4o-mini"
AI_API_URL="https://api.openai.com/v1/chat/completions"
```

The key stays on the PHP server and is never sent to browser JavaScript. AI replies will not work until a valid key is configured. PHP cURL must be enabled.

## Share your local app temporarily

Run the PHP server in terminal 1:

```bash
php -S 0.0.0.0:8000 -t public public/router.php
```

Install Cloudflare Tunnel's `cloudflared` once, then in terminal 2:

```bash
cloudflared tunnel --url http://localhost:8000
```

Cloudflare prints a temporary `https://....trycloudflare.com` URL. Send that URL to your friend. Both terminals must stay open. Stop either process with Ctrl+C to take the link offline. This is for short tests, not a production deployment; do not share private room invite codes publicly.

## Current limitations

Room messages refresh frequently using HTTP polling, not WebSockets. Posts and reactions are stored in SQLite. The existing sample profile cards and some decorative dashboard sections are not yet backed by real user profile/social-graph data; they must not be treated as real people or live counts.
