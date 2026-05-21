# Security Policy

## Reporting a vulnerability

Please report security issues privately through the repository security advisory feature, if available.

Do not publish exploit details publicly before a fix is available.

## Security expectations

This project should avoid committing:

- private e-mail addresses,
- private domains,
- access tokens,
- external cron tokens,
- SMTP credentials,
- production logs,
- customer data.

## WordPress security notes

Security-sensitive code should use:

- capability checks for admin actions,
- REST `permission_callback` for API endpoints,
- nonce checks where appropriate,
- input validation and sanitization,
- output escaping,
- prepared SQL queries,
- SSRF protection for monitored URLs.
