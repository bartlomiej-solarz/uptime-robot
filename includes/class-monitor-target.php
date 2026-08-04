<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Normalizes monitor targets and performs syntax-only validation.
 * Network/DNS safety checks remain in SUM_Security at check time.
 */
class SUM_Monitor_Target {
    public static function normalize(string $target, string $type): string {
        $target = trim(sanitize_text_field($target));
        $type = sanitize_key($type);

        if ('http' === $type) {
            if ('' === $target) {
                return '';
            }
            if (0 === strpos($target, '//')) {
                $target = 'https:' . $target;
            } elseif (!preg_match('#^[a-z][a-z0-9+.-]*://#i', $target)) {
                $target = 'https://' . ltrim($target, '/');
            }
            return esc_url_raw($target, ['http', 'https']);
        }

        if ('ping' === $type) {
            if (preg_match('#^https?://#i', $target)) {
                return esc_url_raw($target, ['http', 'https']);
            }
            return strtolower($target);
        }

        if ('tcp' === $type) {
            return preg_replace('#^tcp://#i', '', $target) ?: $target;
        }

        return $target;
    }

    public static function is_valid_http_url(string $target): bool {
        $url = self::normalize($target, 'http');
        if ('' === $url || preg_match('/[\x00-\x1F\x7F]/', $url)) {
            return false;
        }

        $parts = wp_parse_url($url);
        if (!is_array($parts)) {
            return false;
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = trim((string) ($parts['host'] ?? ''), '[]');
        if (!in_array($scheme, ['http', 'https'], true) || '' === $host) {
            return false;
        }
        if (isset($parts['user']) || isset($parts['pass'])) {
            return false;
        }
        if (isset($parts['port']) && ((int) $parts['port'] < 1 || (int) $parts['port'] > 65535)) {
            return false;
        }

        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return true;
        }

        $host = rtrim($host, '.');
        if ('' === $host || strlen($host) > 253) {
            return false;
        }

        if (function_exists('idn_to_ascii')) {
            $flags = defined('IDNA_DEFAULT') ? IDNA_DEFAULT : 0;
            $variant = defined('INTL_IDNA_VARIANT_UTS46') ? INTL_IDNA_VARIANT_UTS46 : 0;
            $ascii = idn_to_ascii($host, $flags, $variant);
            if (false !== $ascii) {
                $host = $ascii;
            }
        }

        foreach (explode('.', $host) as $label) {
            if ('' === $label || strlen($label) > 63) {
                return false;
            }
            if (!preg_match('/^[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/i', $label)
                && !preg_match('/^[\p{L}\p{N}](?:[\p{L}\p{N}-]{0,61}[\p{L}\p{N}])?$/u', $label)) {
                return false;
            }
        }

        return true;
    }
}
