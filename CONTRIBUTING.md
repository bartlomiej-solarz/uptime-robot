# Contributing

Thank you for considering a contribution to SiteGuard Uptime Monitor.

## Development principles

- Keep the plugin simple and maintainable.
- Avoid unnecessary abstractions.
- Follow WordPress coding conventions where practical.
- Escape output and validate/sanitize input.
- Do not commit private domains, private e-mail addresses, access tokens or production logs.
- Do not expose the external cron token in JavaScript or public documentation.

## Suggested checks before a pull request

```bash
find . -name "*.php" -print0 | xargs -0 -n1 php -l
node --check assets/js/admin.js
```

When changing monitoring logic, test at least:

- an online HTTP monitor,
- a failing HTTP monitor,
- a monitor with required keyword check,
- SSL expiration checks,
- domain expiration checks,
- e-mail test sending,
- scheduled report sending,
- external cron execution.

## Pull request checklist

- The change has a clear purpose.
- No private data is committed.
- PHP files pass syntax checks.
- JavaScript passes syntax checks.
- User-facing strings are clear and consistent.
- Security-sensitive changes are documented.
