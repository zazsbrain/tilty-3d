# Twilio setup (optional)

Tilty 3D works without any phone service. Twilio adds three things:
- incoming texts on the timeline
- incoming calls that ring your cell first
- voicemail when nobody answers

## 1. Settings in `config.php`
```php
'public_base_url'   => 'https://crm.example.com',   // exactly what Twilio will call, no trailing slash
'twilio_auth_token' => 'your Twilio Auth Token',    // Console → Account → API keys & tokens
'twilio_number'     => '+12135550100',              // your Twilio number (E.164)
'forward_to_number' => '+12135550101',              // optional: the cell that rings first
'voice_greeting'    => 'Hello, you have reached ... Please leave a message.',
```
You can also keep the token out of the file by setting `TWILIO_AUTH_TOKEN` in the PHP-FPM pool environment instead.

## 2. Point the number at the CRM
In Twilio Console → Phone Numbers → Manage → Active numbers → your number:

| Section | Setting | Value |
|---|---|---|
| Voice | A call comes in → Webhook, HTTP POST | `https://crm.example.com/webhooks/twilio_voice.php` |
| Messaging | A message comes in → Webhook, HTTP POST | `https://crm.example.com/webhooks/twilio_sms.php` |

The voicemail step (`twilio_voicemail.php`) is called automatically by the voice webhook.

## 3. How it is protected
Every webhook request is checked against `X-Twilio-Signature`, using your Auth Token and the exact `public_base_url`. Requests that fail get HTTP 403.
- If the CRM sits behind a proxy that changes the host or scheme, set `public_base_url` to the public address Twilio uses.
- If the token or base URL is empty, the webhooks answer 404 (switched off).

## 4. Good to know
- **Recordings.** Voicemail recordings are linked from Twilio (`…/Recordings/RE….mp3`), not copied to your server. If you turn on "HTTP Basic Authentication for media" in Twilio, the in-app player won't be able to play them.
- **Texting registration.** Sending texts *from* a US 10-digit Twilio number requires A2P 10DLC registration, or Twilio blocks them with error 30034. Receiving texts and the in-app `sms:` buttons (which use your own phone) don't need it.
- **Testing.** Send a text to your Twilio number from a phone that is not on any card. It should appear in **Inbox** within one board refresh.
