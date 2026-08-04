<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Centralized sender/header handling for all plugin emails.
 */
class SUM_Mail_Settings {
    public static function headers(SUM_Database $database, string $content_type): array {
        $headers = ['Content-Type: ' . $content_type . '; charset=UTF-8'];
        $from_email = self::from_email($database);
        if ($from_email) {
            $headers[] = 'From: ' . self::from_name($database) . ' <' . $from_email . '>';
        }
        $headers[] = 'X-SiteGuard-Mail: 1';
        return $headers;
    }

    public static function from_name(SUM_Database $database): string {
        $name = sanitize_text_field((string) $database->get_setting('mail_from_name', ''));
        $name = trim((string) preg_replace('/[\r\n]+/', ' ', $name));
        if ('' === $name) {
            $name = sanitize_text_field((string) get_bloginfo('name'));
        }
        return '' !== $name ? $name : 'SiteGuard';
    }

    public static function from_email(SUM_Database $database): string {
        $configured = sanitize_email((string) $database->get_setting('mail_from_email', ''));
        if ($configured && is_email($configured)) {
            return $configured;
        }

        $host = wp_parse_url(home_url('/'), PHP_URL_HOST);
        $host = $host ? strtolower((string) preg_replace('/[^a-z0-9.-]/i', '', (string) $host)) : '';
        $host = (string) preg_replace('/^www\./', '', $host);

        // Do not expose admin_email in mail headers. A domain-aligned technical
        // sender is more predictable with SPF/DKIM/DMARC than a random admin mailbox.
        if ($host && strpos($host, '.') !== false && !in_array($host, ['localhost', 'example.com', 'test'], true)) {
            return 'siteguard@' . $host;
        }

        $fallback = 'siteguard@' . ($host ?: 'localhost.localdomain');
        return is_email($fallback) ? $fallback : '';
    }
}
