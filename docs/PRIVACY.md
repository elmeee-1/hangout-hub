# Privacy model

Room privacy is enforced by the PHP API as well as by the interface.

## Room visibility

| Room type | Public listing | Direct URL | Join path |
| --- | --- | --- | --- |
| Public | Visible to signed-in users | Available to signed-in users | Join directly |
| Private | Never listed | Returns 404 to non-members | Invite link/code or owner-approved request |

- Members with active status are the only users who can read or send chat messages.
- Owners and active admins can review and decide pending join requests.
- Invite links contain a room-scoped code; treat them like a key.

## Accounts and data

- OTP codes are stored as password hashes, expire after 10 minutes and allow at most five attempts.
- Passwords use PHP's `password_hash`; login and OTP endpoints are rate-limited.
- Sessions use HTTP-only, SameSite=Lax cookies. HTTPS deployments set the secure cookie flag.
- The app stores user details, rooms, memberships, invitations and messages in the configured SQLite database.
- Email is used only for verification codes and requested room invitations. WhatsApp OTP is optional and requires Twilio configuration.
