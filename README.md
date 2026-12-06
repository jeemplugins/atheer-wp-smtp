# Atheer SMTP

A WordPress plugin that sends every `wp_mail()` email through SMTP, Gmail or Microsoft 365 (OAuth sign-in), or an email provider API (Brevo, SendGrid, Mailgun, Amazon SES, Postmark). It has a setup wizard, test emails, an email log with resend, a backup mailer with retries, failure alerts, a domain check (SPF, DKIM, DMARC), encrypted credentials, `wp-config.php` constants and Multisite support.

Setup steps for each provider are in the Installation section of [readme.txt](readme.txt).

The WordPress.org readme is in [readme.txt](readme.txt).

## Development

```bash
composer install
composer lint     # WordPress coding standards (PHPCS)
composer test     # PHPUnit unit tests
bin/build-zip.sh  # build/atheer-smtp.zip, ready to upload
```

## How it works

- `includes/class-mailer.php` hooks `pre_wp_mail` to swap WordPress's PHPMailer for `PHPMailer_Bridge`, and `phpmailer_init` to configure it.
- For SMTP, PHPMailer sends as usual. For API mailers, `PHPMailer_Bridge::postSend()` turns the finished message into a `Message` and hands it to the provider, so everything `wp_mail()` does (filters, headers, attachments) still applies.
- Providers live in `includes/providers/`. Each API provider only builds a request and reads the reply, so it is tested without sending anything. Mailgun and Amazon SES send the raw MIME message.
- Settings come from, in order: `ATHEER_SMTP_*` constants, network settings (Multisite, network-activated), site settings, defaults. Secrets are encrypted with libsodium.
