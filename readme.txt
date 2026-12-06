=== Atheer SMTP ===
Contributors: jeemplugins
Tags: smtp, email, mail, wp_mail, deliverability
Requires at least: 6.2
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 0.2.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Send WordPress email reliably through any SMTP server, or through Brevo, SendGrid, Mailgun, Amazon SES or Postmark.

== Description ==

WordPress sends email with PHP's mail() function by default, which many hosts block and many inboxes treat as spam. Atheer SMTP sends every email from your site, from WordPress itself, WooCommerce, contact forms and any other plugin that uses wp_mail(), through a proper email service instead.

= Features =

* A three-step setup wizard: choose a mailer, enter its details, send a test email.
* Any SMTP server, with TLS or SSL.
* Email APIs: Brevo, SendGrid, Mailgun, Amazon SES and Postmark. APIs are faster than SMTP and give clearer error messages.
* Sign in with Google (Gmail and Google Workspace) or Microsoft 365, with no password to store. You use your own app registration, so emails go straight from your site to Google or Microsoft.
* Test emails that show the exact error, and the SMTP conversation with passwords hidden.
* An email log with search, filters, a safe preview, one-click resend and automatic cleanup. Password reset and activation keys are hidden before anything is saved.
* A backup mailer that takes over straight away when the main one fails, and automatic retries for failed emails.
* Failure alerts by email, Slack, Microsoft Teams or any webhook, and an optional weekly summary email.
* A domain check for SPF, DKIM, DMARC and MX records, with the exact record to add when something is missing.
* Passwords and API keys are encrypted in the database, and can be kept in wp-config.php instead.
* Multisite: one set of network settings for every site, with the option to let site admins choose their own.

= Keeping secrets in wp-config.php =

Every setting can be set with a constant named ATHEER_SMTP_ followed by the setting name in capitals. Constants always win over the settings screen. For example:

`define( 'ATHEER_SMTP_MAILER', 'smtp' );
define( 'ATHEER_SMTP_SMTP_HOST', 'smtp.example.com' );
define( 'ATHEER_SMTP_SMTP_PORT', 587 );
define( 'ATHEER_SMTP_SMTP_ENCRYPTION', 'tls' );
define( 'ATHEER_SMTP_SMTP_USERNAME', 'me@example.com' );
define( 'ATHEER_SMTP_SMTP_PASSWORD', 'app-password' );`

Mailer names: smtp, brevo, sendgrid, mailgun, ses, postmark, gmail, microsoft. For Gmail and Microsoft 365 you still connect the account on the settings screen once.

To choose your own encryption key for saved secrets, define ATHEER_SMTP_ENCRYPTION_KEY. Otherwise the key comes from your site's security salts, so saved secrets must be entered again if those salts change.

= External services =

When you choose an email API, this plugin sends each email (recipients, subject, content and attachments) and your API credentials to that service, only when your site sends an email. Nothing is sent until you choose and set up a mailer.

* Brevo: https://www.brevo.com/ (terms: https://www.brevo.com/legal/termsofuse/, privacy: https://www.brevo.com/legal/privacypolicy/)
* SendGrid: https://sendgrid.com/ (terms: https://www.twilio.com/en-us/legal/tos, privacy: https://www.twilio.com/en-us/legal/privacy)
* Mailgun: https://www.mailgun.com/ (terms: https://www.mailgun.com/legal/terms/, privacy: https://www.mailgun.com/legal/privacy-policy/)
* Amazon SES: https://aws.amazon.com/ses/ (terms: https://aws.amazon.com/service-terms/, privacy: https://aws.amazon.com/privacy/)
* Postmark: https://postmarkapp.com/ (terms: https://postmarkapp.com/terms-of-service, privacy: https://postmarkapp.com/privacy-policy)

When you choose Gmail or Microsoft 365, this plugin sends you to Google or Microsoft to sign in when you press Connect, then exchanges the result for access tokens. After that it sends each email (recipients, subject, content and attachments) to that service's API, only when your site sends an email. Tokens are stored encrypted in your database.

* Google (Gmail API and Google sign-in): https://developers.google.com/gmail/api (terms: https://developers.google.com/terms, privacy: https://policies.google.com/privacy)
* Microsoft 365 (Microsoft Graph and Microsoft identity platform): https://learn.microsoft.com/graph/ (terms: https://www.microsoft.com/servicesagreement, privacy: https://privacy.microsoft.com/privacystatement)

With "Other SMTP", emails go to the SMTP server you enter.

When you add a Slack, Microsoft Teams or other webhook URL for alerts, a short message about each failed email (site name, subject, recipients and error) is sent to that URL. Nothing is sent until you add one.

* Slack: https://slack.com/ (terms: https://slack.com/terms-of-service, privacy: https://slack.com/trust/privacy/privacy-policy)
* Microsoft Teams: https://www.microsoft.com/microsoft-teams (terms: https://www.microsoft.com/servicesagreement, privacy: https://privacy.microsoft.com/privacystatement)

= Privacy =

The email log is stored in your own database, one table per site, and is deleted after 30 days by default. You can stop saving email content, or switch the log off, under Settings. Log entries are included in WordPress's personal data export and erase tools.

== Installation ==

1. Install and activate the plugin.
2. Go to Settings, Atheer SMTP, and open the Setup wizard tab.
3. Choose your mailer, enter its details and send yourself a test email.

On Multisite, network-activate the plugin and use Network Admin, Settings, Atheer SMTP.

== Frequently Asked Questions ==

= Where can I get help? =

Use the support forum on WordPress.org, see https://jeemplugins.com/atheer-smtp, or email jassim.mohammad@jeemplugins.com.

= Can I use Gmail or Microsoft 365? =

Yes. Choose Gmail or Microsoft 365 in the setup wizard. You create an app in the Google Cloud Console or Microsoft Entra admin center, paste its client ID and secret, add the redirect URI the plugin shows, then press Connect and sign in. Other SMTP with an app password also works.

= The test email failed. What now? =

The error message says what the mail server answered. For SMTP, open "SMTP conversation" under the error for the full exchange. Common causes are a wrong password, the wrong port for the encryption type, or a host that blocks outgoing SMTP ports.

== Changelog ==

= Unreleased =
* Domain check: SPF, DKIM, DMARC and MX, with provider-specific advice.
* Gmail and Microsoft 365 mailers with OAuth sign-in (authorization code with PKCE).

= 0.2.0 =
* Email log: search, filter by status, preview, resend, delete, automatic cleanup, and personal data export and erase.
* Backup mailer, used when the main mailer fails.
* Automatic retries for failed emails.
* Failure alerts by email, Slack, Microsoft Teams and webhook, and a weekly summary email.

= 0.1.0 =
* First version: setup wizard, SMTP, Brevo, SendGrid, Mailgun, Amazon SES and Postmark, test emails, encrypted credentials, wp-config.php constants and Multisite support.
