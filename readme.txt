=== SiteGuard Uptime Monitor ===
Contributors: siteguard
Tags: uptime, monitoring, ssl, domain, alerts, reports
Requires at least: 6.0
Requires PHP: 8.0
Stable tag: 1.6.0
License: GPLv2 or later

Uptime monitoring in WordPress with incidents, keyword checks, SSL/domain checks, groups, reports and e-mail alerts.

== Features ==

* HTTP/HTTPS, host and TCP port monitors.
* Minimum interval of five minutes.
* Accepted HTTP codes, redirects, retries and response-time thresholds.
* Required and forbidden keyword checks.
* Incident history, alerts, CSV export and audit log.
* Groups/projects and user assignments.
* SSL certificate and domain-expiration checks.
* Multiple monthly report schedules and delivery logs.
* WP-Cron plus an optional authenticated server-cron endpoint.
* SSRF protection and bounded HTTP response bodies.

== Installation ==

1. Upload the ZIP in Plugins > Add New > Upload Plugin.
2. Activate or replace the existing SiteGuard Uptime Monitor version.
3. Open Uptime Monitor in wp-admin.
4. Add a monitor and configure notifications.

== Server cron ==

For reliable production checks, call the endpoint every five minutes:

`curl -fsS -X POST -H "Authorization: Bearer YOUR_SECRET_TOKEN" "https://example.com/wp-json/uptime-monitor/v1/run" >/dev/null`

Generate or rotate the token in Uptime Monitor > Settings.

== Upgrade note ==

Version 1.6.0 is the lean schema baseline. It supports fresh installations and direct updates from 1.5.x. When updating from an older release, install 1.5.1 first so historical group and report data is normalized before installing 1.6.0.

== Changelog ==

= 1.6.0 =
* Removed the historical migration class and replaced it with a small schema synchronizer.
* Removed the obsolete group relation table and old report-setting storage.
* Removed unused compatibility routes, callbacks, wrappers and admin redirects.
* Removed automatic report-scope guessing based on report titles.
* Simplified settings writes, group assignments and cron deactivation.
* Kept the production locking, HTTP limits, SSRF protection and five-minute minimum interval.

= 1.5.1 =
* Removed duplicate filtering, unused wrappers and per-monitor group lookups.

= 1.5.0 =
* Added atomic locks, transaction-safe persistence, bounded HTTP bodies and accessible admin dialogs.
