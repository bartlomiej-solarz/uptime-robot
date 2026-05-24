# Changelog

All notable changes to this project should be documented in this file.

## [1.4.46] - 2026-05-24

- Hardened manual Check now, Domain and SSL REST actions so checker exceptions return JSON errors instead of the WordPress critical-error HTML page.
- Improved keyword tracking by forcing GET for content checks, using browser-like request headers, decoding HTML entities/unicode escapes and matching normalized visible text.
- Replaced PHP 8-only string helper calls in checker/security paths with compatible string operations.

## [1.4.45] - 2026-05-21

### Fixed
- Fixed REST permission callback methods after extracting route registration into `SUM_REST_Route_Registrar`.
- Prevented dashboard/API fatal errors caused by permission callbacks referenced on the controller but not implemented there.

### Changed
- Removed unused admin CSS selectors for legacy/unused UI fragments.
- Deduplicated repeated CSS selector lists and compacted the admin stylesheet for production delivery.
- Kept the WordPress admin layout override as the only remaining `!important` declaration.

### Tests
- Added a CSS cleanup regression test to prevent removed legacy selectors from returning.
- Added a REST callback regression check so route callbacks and permission callbacks must exist on `SUM_REST_API`.

## [1.4.43] - 2026-05-21

### Changed
- Extracted database schema/table creation into `SUM_Database_Schema`.
- Extracted settings persistence into `SUM_Settings_Repository`.
- Extracted alert log persistence into `SUM_Alert_Log_Repository`.
- Extracted audit log persistence into `SUM_Audit_Log_Repository`.
- Split shared admin UI components into `assets/js/admin-components.js`.
- Extracted REST route registration into `SUM_REST_Route_Registrar`.
- Reduced the main database class and admin JavaScript bundle size without changing public plugin APIs.

### Fixed
- Replaced the remaining Polish confirmation button label with English text.

### Tests
- Added architecture regression checks to prevent the largest files from growing back into monoliths.

## [1.4.42] - 2026-05-21

### Fixed
- Fixed the last known mixed-language accessibility label in the admin uptime bar.
- Fixed the `Access denied.` REST error typo.
- Kept the dashboard REST API cache-key hotfix from 1.4.40.

### Changed
- Extracted REST route argument schemas and validation callbacks into `SUM_REST_Schema`.
- Expanded settings REST schemas to cover production settings such as retention, thresholds, sender fields and token rotation.
- Extracted monitor/check row normalization into `SUM_Monitor_Normalizer`.
- Extracted admin display formatters into `assets/js/admin-formatters.js`.
- Added the new formatter script as an explicit dependency of the admin app.

### Tests
- Added tests for REST schemas, monitor normalization, bulk reset support and English-only regressions.

## [1.4.39] - 2026-05-21

### Changed
- Extracted report e-mail HTML rendering into `SUM_Report_Email_Renderer` to reduce responsibility inside the report service.
- Extracted shared sender/header handling into `SUM_Mail_Settings` so alerts and reports use one consistent mail configuration path.
- Extracted REST permission and assigned-monitor scoping rules into `SUM_Access_Policy`.
- Split REST API timeout/nonces into `assets/js/admin-api.js` and kept `admin.js` focused on the admin interface.

### Fixed
- Replaced mixed-language report labels with English wording in generated report emails.

### Tests
- Added tests for shared mail sender fallback behavior and report check-method labels.

## [1.4.38] - 2026-05-21

### Security
- Hardened REST permissions so `/settings` is readable only by users allowed to manage settings.
- Split uptime/dashboard access from report-view access to reduce unnecessary data exposure.

### Changed
- Finished remaining English cleanup in audit log messages, validation errors and UI labels.
- Switched HTTP monitoring `Accept-Language` to a neutral English-first value.
- Added short-lived dashboard caching with invalidation on monitor/check changes.
- Exposed CSV cell sanitization as a tested utility.

### Fixed
- Replaced the last Polish duplicate-monitor suffix and pending-domain label.
- Added an export test that covers CSV formula-injection protection.

## [1.4.37] - 2026-05-20

### Changed
- Converted the admin interface, REST messages, emails, reports, audit messages and documentation to English.
- Updated domain, SSL, uptime, report and settings labels for public GitHub distribution.
- Cleaned mixed-language labels introduced during previous hardening passes.

### Verified
- PHP lint passes for all plugin PHP files.
- Admin JavaScript syntax check passes.

## [1.4.36] - 2026-05-20

### Changed
- Added paginated monitor loading in the admin UI for better performance on larger installations.
- Added scoped incident and alert listings for assigned-monitor users.
- Added REST argument schemas to more endpoints, including activity logs, groups, reports, exports and incident updates.
- Reduced admin CSS `!important` usage to a single WordPress layout override.
- Fixed the external cron endpoint example in the documentation.

### Security
- Hardened export and activity endpoints so assigned-monitor users cannot access global incident or alert data.
- Added defense-in-depth checks for domain, SSL and incident-update endpoints.

## [1.4.35] - 2026-05-20

### Added
- Added per-monitor accepted HTTP status codes with range/list support.
- Added per-monitor HTTP method, redirect and retry settings.
- Added default accepted HTTP status codes and default HTTP method in Settings.
- Added REST argument schemas for core monitor/settings endpoints.
- Added paginated monitor retrieval and batch uptime statistics to reduce N+1 queries on monitor lists.
- Added CSV injection protection for exported checks and incidents.
- Improved deactivation cleanup for scheduled and queued cron hooks.
- Added a small PHPUnit test suite for HTTP status code utilities.

## [1.4.34] - 2026-05-20

### Added
- Added configurable email sender name in Settings.
- Added optional configurable email sender address in Settings.
- Added GitHub-oriented documentation files: `README.md`, `CONTRIBUTING.md`, `SECURITY.md`, `LICENSE` and `.gitignore`.

### Changed
- Removed hardcoded personal sender data from alert and report emails.
- Updated test email diagnostics to show the configured sender name and address.

## [1.4.33] - 2026-05-20

### Changed
- Removed development-only sample data UI, REST endpoint, database method and sample SQL file from the production package.
- Improved Reports layout with compact KPI cards and a more balanced edit/list grid.
- Continued general UI cleanup in Settings labels and actions.
