# Security

**Built in:**
- Login is required for every page and action.
- Passwords are stored only as a `password_hash()` hash. Sessions use HttpOnly, SameSite=Lax cookies, which are Secure on HTTPS.
- Every change needs a per-session CSRF token.
- Twilio webhooks verify `X-Twilio-Signature`, and they are off unless configured.
- The app refuses to start if `data_dir` is inside `public/`.
- Data writes are locked and atomic.
- Demo mode (off by default) is for throwaway installs with fake data only: demo visitors get a limited session, cannot open admin pages, are rate limited and capped, and Twilio is forced off. The only uploads accepted are photo and file attachments on a lead (JPG, PNG, WebP, PDF, TXT, checked by extension and content), and on a demo site those are read-only. Never turn demo mode on for an install that holds real data.

**Your job:**
- Serve it over HTTPS.
- Keep `config.php` private (mode 640).
- Back up `data/`.
- Keep PHP updated.

**Reporting a problem:** please open a private security advisory on the GitHub repository instead of a public issue.
