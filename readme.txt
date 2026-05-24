=== SiteGuard Uptime Monitor ===
Contributors: siteguard
Tags: uptime, monitoring, ssl, domain, alerts, reports
Requires at least: 6.0
Tested up to: 6.6
Requires PHP: 8.0
Stable tag: 1.4.46
License: GPLv2 or later

A WordPress uptime monitoring plugin with wp-admin dashboard, incidents, keyword checks, groups, monthly reports, SSL checks, domain expiration checks and e-mail alerts.

== Description ==

SiteGuard Uptime Monitor lets administrators monitor websites, APIs and services directly from WordPress wp-admin.

Current features:

* HTTP/HTTPS, Ping/host and TCP Port monitors.
* Configurable accepted HTTP status codes per monitor.
* Configurable HTTP method, redirect handling and retries per monitor.
* Optional required keyword check for HTTP/HTTPS monitors.
* UP, DOWN, CONTENT_ERROR, SLOW, PAUSED and CHECKING states.
* Uptime history, response-time history and colored uptime bars.
* Incidents and alert log.
* Groups/projects for organizing monitors.
* Multiple monthly report schedules with editable recipients, groups and monitors.
* Manual "Send now" report sending.
* Report send log.
* Check method in e-mail reports, including required keyword when configured.
* Annual month-by-month availability visible only in monitor details.
* Domain expiration checks through RDAP/WHOIS fallback.
* SSL certificate expiration checks.
* E-mail notifications through wp_mail().
* WP-Cron and optional real server cron endpoint.
* SSRF protections against localhost, private IPs, link-local IPs and reserved networks.
* Dark React admin panel with responsive layout.

== Installation ==

1. Upload the plugin ZIP in WordPress: Plugins > Add New > Upload Plugin.
2. Activate the plugin.
3. Open Uptime Monitor in the WordPress admin menu.
4. Add your first monitor.
5. Configure notifications and cron in Settings.

== Real server cron ==

WP-Cron depends on site traffic. For production monitoring, configure a real cron job on the server.

For production monitoring, configure a real cron job on the server using the external cron URL and token stored in plugin settings. The secret token is intentionally not exposed in the JavaScript admin panel. Generate or rotate the token from Uptime Monitor > Settings, then use it in server-side cron configuration.

== Admin panel ==

Admin screens included:

* Monitoring
* Monitors
* Incidents
* Domains
* SSL
* Alerts
* Reports
* Groups
* Settings

== Domain expiration checks ==

Domain expiration data depends on RDAP/WHOIS availability and registry behavior. Some TLDs may not expose expiration dates consistently. When the date cannot be obtained, the plugin stores UNKNOWN and shows the error message in the panel.

== Changelog ==

= 1.4.46 =
* Hardened manual Check now, Domain and SSL REST actions so checker exceptions return JSON errors instead of the WordPress critical-error HTML page.
* Improved keyword tracking: content checks force GET, use browser-like headers, decode HTML entities/unicode escapes and match normalized visible text.
* Replaced PHP 8-only string helper calls in checker/security paths with compatible string operations.

= 1.4.45 =
* Fixed REST permission callbacks after route registration was extracted, preventing API fatal errors in the admin panel.
* Removed unused admin CSS selectors for legacy/unused UI fragments.
* Deduplicated repeated CSS selectors and compacted the admin stylesheet for production delivery.
* Added CSS cleanup and REST callback regression tests.

= 1.4.43 =
* Extracted database table creation into SUM_Database_Schema.
* Extracted settings, alert log and audit log persistence into dedicated repository classes.
* Split common admin UI components into assets/js/admin-components.js.
* Extracted REST route registration into SUM_REST_Route_Registrar.
* Reduced SUM_Database and admin.js monolith size while keeping public plugin APIs stable.
* Fixed the remaining Polish confirmation button label.

= 1.4.42 =
* Fixed the final known mixed-language accessibility label and a REST access-denied typo.
* Extracted REST route argument schemas into SUM_REST_Schema.
* Expanded settings REST schemas for production configuration fields.
* Extracted monitor and check row normalization into SUM_Monitor_Normalizer.
* Split admin display formatter utilities into a separate JavaScript file.
* Added tests for REST schemas, monitor normalization and English-only regressions.

= 1.4.39 =
* Extracted report e-mail rendering into a dedicated renderer class.
* Extracted shared sender/header handling for alerts and reports.
* Extracted REST permission and assigned-monitor scoping rules.
* Split the admin REST API helper into a separate JavaScript file.
* Added tests for mail sender fallback and report check-method labels.

= 1.4.38 =
* Hardened REST permissions for settings, reports and uptime data.
* Finished remaining English cleanup in UI labels, validation errors and audit logs.
* Added short-lived dashboard caching with invalidation on monitor/check changes.
* Added an export test for CSV formula-injection protection.
* Replaced the last Polish duplicate-monitor suffix and domain pending text.

= 1.4.37 =
* Converted the admin UI, REST messages, emails, reports and documentation to English.
* Cleaned mixed-language labels for public GitHub distribution.
* Verified PHP lint and admin JavaScript syntax.

= 1.4.36 =
* Added scoped incident and alert listings for assigned-monitor users.
* Added REST argument schemas for more endpoints.
* Added admin UI pagination for monitors.
* Reduced admin CSS !important usage to one WordPress layout override.
* Fixed the external cron endpoint example in documentation.

= 1.4.35 =
* Added configurable accepted HTTP status codes per monitor and defaults in Settings.
* Added HTTP method, redirect and retry options for HTTP monitors.
* Added REST argument schemas for core endpoints.
* Reduced N+1 queries when loading monitor lists by batching uptime statistics.
* Protected CSV exports against spreadsheet formula injection.
* Improved cron deactivation cleanup.


= 1.4.34 =
* Added configurable e-mail sender name and sender address in Settings.
* Removed hardcoded personal sender data from alert and report e-mails.
* Added GitHub-oriented project documentation files.

= 1.4.33 =
* Removed development-only sample data UI, REST endpoint, database method and sample SQL file from the production package.
* Improved Reports layout with compact KPI cards and a more balanced edit/list grid.
* Continued UI cleanup in Settings labels and actions.

= 1.4.31 =
* Hardened external cron endpoint: token no longer appears in admin JS, responses are less verbose and calls are rate-limited.
* Switched current group counting to one source of truth: monitors.group_id.
* Added failure confirmation threshold for DOWN/CONTENT_ERROR checks.
* Added report preview before sending.
* Added e-mail delivery test diagnostics.
* Added audit log table with paginated REST listing.
* Continued UI cleanup and removed the remaining exposed cron URL.

= 1.4.29 =
* Added pagination for generated report history.
* Added pagination for report e-mail send logs.
* Report counters now use total records, not only the currently displayed page.

= 1.4.28 =
* Removed Reply-To headers from plugin e-mails so the WordPress administrator e-mail is not exposed in message details.
* Mail headers no longer use the WordPress administrator e-mail as From or Reply-To.
* Mail sender name and sender address can now be configured from the plugin settings.

= 1.4.27 =
* Technical cleanup release.
* Removed unused legacy module code, REST endpoints, cron checks and settings.
* Removed unused public-page leftovers and public CSS.
* Removed unused shortcode/runtime and related settings.
* Removed empty legacy admin view files.
* Cleaned settings UI from removed options.
* Kept wp-admin monitoring, keyword checks, incidents, groups, reports, send log, domain expiration and SSL checks.
* Kept annual month-by-month availability only in monitor details.
* Kept colored uptime bars and collapsed yearly statistics.
* Split REST permissions between read-only access and write actions.

= 1.4.23 =
* Restored colored uptime bars in dashboard and monitor views.
* Bars without detailed history are colored using current monitor status.

= 1.4.22 =
* Restored uptime history bars in dashboard and monitor details.
* Kept collapsed recent monitors and yearly statistics.

= 1.4.21 =
* Added collapsed annual availability in monitor details.
* Added show more / show less behavior for recent monitors.

= 1.4.20 =
* Removed unused public-page UI leftovers.
* Removed top wp-admin return action.
* Moved annual month-by-month availability out of customer reports and into monitor details only.

= 1.4.19 =
* Removed extra report threshold field and visible result labels.
* Improved report scope handling when no group or monitor is selected.

= 1.4.18 =
* Added annual month-by-month availability statistics.

= 1.4.17 =
* Improved group monitor counting and report send logs.
* Improved REST permissions.

= 1.4.16 =
* Added check method column to e-mail reports.

= 1.4.15 =
* Added monitor counts for groups and selected report groups.

= 1.4.14 =
* Translated report table labels and normalized separators.

= 1.4.13 =
* Improved manual report sending.

= 1.4.12 =
* Added reset uptime action.

= 1.4.11 =
* Added multiple monthly report schedules.

= 1.4.10 =
* Improved monitor list loading and removed unused sidebar badge.

= 1.4.9 =
* Improved async check scheduling after monitor save.

= 1.4.8 =
* Improved sender name in e-mails and group/report relation handling.

= 1.4.7 =
* Improved keyword/content error visual status and report scheduling basics.

= 1.4.6 =
* Improved compact monitor detail cards.

= 1.4.5 =
* Added required keyword monitoring for HTTP responses.

