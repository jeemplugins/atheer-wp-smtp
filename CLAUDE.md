# Atheer SMTP

WordPress plugin, to be published on WordPress.org. Text domain `atheer-smtp`, prefix `atheer_smtp` / `Atheer_SMTP`.

- Run `composer lint` (PHPCS, WordPress standard) and `composer test` (PHPUnit) before every commit. Both must pass with zero errors.
- Support PHP 7.4+ and WordPress 6.2+: no union types, `match`, named arguments, enums or readonly properties.
- Escape all output, sanitize all input, check nonces and capabilities. Never `phpcs:ignore` a security sniff without a reason comment.
- Must work on Multisite (network-activated and per-site).
- Secrets are always stored encrypted through `Crypto` and are never shown again or logged.
- WordPress.org rules: no external calls until the user sets up a mailer, every external service is listed in readme.txt, no tracking.
