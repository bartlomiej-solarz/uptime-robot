# SiteGuard Uptime Monitor

SiteGuard Uptime Monitor is a WordPress plugin for monitoring websites, APIs, SSL certificates and domain expiration directly from the WordPress admin area.

It includes an admin dashboard, monitor history, incident tracking, e-mail alerts, grouped monitors and scheduled client reports.

> Screenshot placeholder: add screenshots to `assets/screenshots/` and reference them here before publishing the repository.

## Features

- HTTP/HTTPS, ping/host and TCP port monitors.
- Per-monitor accepted HTTP status codes, including ranges such as `200-399` and custom lists such as `200,204,301,302,403`.
- Per-monitor HTTP method selection (`GET` or `HEAD`), redirect handling and retry controls.
- Statuses for `UP`, `DOWN`, `SLOW`, `PAUSED`, `CHECKING` and `CONTENT_ERROR`.
- Optional required keyword checks for HTTP/HTTPS monitors.
- Response time tracking and uptime history.
- Incident tracking and alert logs with assigned-monitor scoping for restricted users.
- Separate REST permissions for uptime data, report viewing and settings management.
- Monitor groups for clients, projects or services.
- Domain expiration checks using RDAP/WHOIS fallback.
- SSL certificate expiration checks.
- E-mail alerts through WordPress `wp_mail()`.
- Configurable default recipients and additional recipients.
- Configurable sender name and sender e-mail address.
- Monthly report schedules with editable recipients, groups and monitors.
- Manual report sending and report preview.
- WP-Cron support and optional real server cron endpoint.
- SSRF protection against localhost, private IPs, link-local IPs and reserved networks.
- CSV export hardening against spreadsheet formula injection.
- Centralized REST schema validation, route registration and scoped permissions for production use.
- Split database schema, settings, alert logs, audit logs, mail settings and report rendering into focused helper classes.
- Responsive WordPress admin interface.
- Production-optimized admin stylesheet with unused legacy selectors removed.

## Requirements

- WordPress 6.0 or newer.
- PHP 8.0 or newer.
- A working WordPress mail setup for e-mail alerts and reports.
- Server cron is recommended for production-grade monitoring.

## Installation

1. Download the plugin ZIP.
2. In WordPress, go to **Plugins > Add New > Upload Plugin**.
3. Upload the ZIP file and activate the plugin.
4. Open **Uptime Monitor** in the WordPress admin menu.
5. Add your first monitor and configure notifications in **Settings**.

## Configuration

Open **Uptime Monitor > Settings** to configure:

- default notification e-mail,
- additional recipients,
- e-mail sender name,
- e-mail sender address,
- default accepted HTTP status code policy,
- default HTTP method for new monitors,
- global notification switch,
- SSL and domain expiration thresholds,
- check frequency,
- data retention,
- external cron token regeneration.

If the sender e-mail field is left empty, the plugin generates a technical sender address from the site domain where possible.

## Monitoring

HTTP monitors support custom success policies. For example, a normal website can use `200-399`, while an API endpoint that intentionally returns `401`, `403` or `415` can be configured to treat those codes as healthy. This helps avoid false downtime alerts for protected endpoints or endpoints that require a specific content type.

Supported monitor types include:

- `http` / `https` checks,
- host/ping checks,
- TCP port checks,
- content keyword checks for HTTP/HTTPS responses.

Each monitor can have its own notification e-mail address. If no monitor-specific address is configured, the plugin can fall back to the default recipients configured in Settings.

## Alerts

Alerts are sent through `wp_mail()` and logged inside the plugin. For reliable delivery, configure SMTP, SPF, DKIM and DMARC correctly for the sender domain.

The plugin avoids exposing the WordPress administrator e-mail as a forced sender address. Sender name and sender e-mail are configurable from the admin settings.

## Reports

The plugin supports scheduled monthly reports for selected groups and monitors. Reports can be sent manually, previewed before sending and reviewed through the report send log.

Report recipients are configured per schedule.

## External cron

WP-Cron depends on site traffic. For more reliable monitoring, configure a real server cron job that calls the plugin external cron endpoint with the secret token stored in settings.

The secret token is intentionally not exposed in the JavaScript admin panel. Rotate it from **Settings** when needed.

Example placeholder command:

```bash
curl -fsS "https://example.com/wp-json/uptime-monitor/v1/run?token=YOUR_SECRET_TOKEN" >/dev/null
```

Replace `https://example.com` and `YOUR_SECRET_TOKEN` with your actual site URL and generated token.

## Privacy

SiteGuard Uptime Monitor stores monitor configuration, check history, incidents, alert logs and report logs in the WordPress database.

Before publishing a fork or repository, verify that no private domains, e-mail addresses, logs or personal data are committed.

## Security

The plugin includes SSRF protections for monitored URLs and restricts requests to supported protocols. It also uses WordPress capabilities for admin actions and REST API permissions. Restricted users can be scoped to assigned monitors so dashboard, incidents, alerts and exports do not expose global monitoring data.

Security issues should be reported according to [`SECURITY.md`](SECURITY.md).

## Project structure

```text
siteguard-uptime-monitor/
├── admin/                  # WordPress admin menu integration
├── assets/
│   ├── css/                # Admin CSS
│   └── js/                 # Admin JavaScript, REST API helper and formatter utilities
├── includes/               # Plugin classes and services
├── siteguard-uptime-monitor.php
├── uninstall.php
├── readme.txt              # WordPress.org-style readme
├── README.md               # GitHub documentation
├── CHANGELOG.md
├── CONTRIBUTING.md
├── SECURITY.md
└── LICENSE
```

## Development

The package includes lightweight PHPUnit-compatible tests for HTTP status-code rules and CSV export cell sanitization.


Recommended local checks:

```bash
find . -name "*.php" -print0 | xargs -0 -n1 php -l
node --check assets/js/admin.js
```

If you add Composer-based tooling, keep it practical and aligned with WordPress Coding Standards.

## Roadmap

- Split large backend classes into smaller repositories and services.
- Continue expanding REST API schemas and response documentation.
- Add richer cache invalidation around dashboard and report preview data.
- Add custom request headers with secure redaction for sensitive values.
- Split the admin JavaScript into smaller modules.
- Continue reducing CSS duplication and consolidate remaining color variants into design tokens.
- Add automated tests for URL validation, status-code parsing, SSRF protection and report scheduling.

## Contributing

See [`CONTRIBUTING.md`](CONTRIBUTING.md).

## License

GPL-2.0-or-later. See [`LICENSE`](LICENSE).


## Architecture notes

The plugin keeps the public WordPress integration simple while gradually separating high-risk responsibilities:

- `SUM_Report_Email_Renderer` owns report e-mail HTML generation.
- `SUM_Mail_Settings` owns shared sender/header handling for alerts and reports.
- `SUM_Access_Policy` owns REST permission and assigned-monitor scoping rules.
- `assets/js/admin-api.js` owns REST nonce registration and request timeouts.

This keeps backward compatibility with existing installations while reducing the largest service/UI files over time.

## Development checks

Run the lightweight checks before opening a pull request:

```bash
composer lint
composer test
```

The repository includes small utility tests for HTTP status policies, CSV export hardening, mail sender fallback, REST schemas and English interface regressions.


## Current release

Version 1.4.46 hardens manual Check now actions against critical-error HTML responses and improves keyword tracking by checking the real GET body with normalized HTML/text matching.
