<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Normalizes and validates monitor create/update REST payloads.
 */
class SUM_Monitor_Write_Request {
    public static function data(WP_REST_Request $request): array {
        $params = $request->get_params();
        if (!is_array($params)) {
            return [];
        }
        $data = array_intersect_key($params, array_fill_keys(array_keys(SUM_REST_Schema::monitor_write_args()), true));
        $type = sanitize_key((string) ($data['type'] ?? 'http'));
        if (array_key_exists('url', $data)) {
            $data['url'] = SUM_Monitor_Target::normalize((string) $data['url'], $type);
        }
        return $data;
    }

    public static function validate(array $data): ?WP_REST_Response {
        $name = sanitize_text_field($data['name'] ?? '');
        $type = sanitize_key($data['type'] ?? 'http');
        $url = trim((string) ($data['url'] ?? ''));
        $interval = absint($data['interval_minutes'] ?? 0);
        $timeout = absint($data['timeout_seconds'] ?? 0);

        if ('' === $name) { return self::error('invalid_name', 'Monitor name cannot be empty.'); }
        if (!in_array($type, ['http', 'ping', 'tcp'], true)) { return self::error('invalid_type', 'Invalid monitor type.'); }
        if ('tcp' === $type) {
            $tcp = preg_replace('#^tcp://#', '', $url);
            if (!preg_match('/^[^:\/]+:(\d{1,5})$/', $tcp, $matches) || (int) $matches[1] < 1 || (int) $matches[1] > 65535) {
                return self::error('invalid_tcp', 'For TCP use the example.com:443 format and a port from 1 to 65535.');
            }
        } elseif ('ping' === $type) {
            $host = (new SUM_Security())->extract_host($url);
            if (!$host || !preg_match('/^[a-z0-9.-]+$/i', $host)) {
                return self::error('invalid_host', 'For a host check provide a domain, host name or HTTP/HTTPS URL.');
            }
        } elseif (!SUM_Monitor_Target::is_valid_http_url($url)) {
            return self::error('invalid_url', 'Provide a valid HTTP/HTTPS URL.');
        }

        if (!in_array($interval, [5, 10, 30, 60], true)) { return self::error('invalid_interval', 'The minimum check interval is 5 minutes.'); }
        if ($timeout < 1 || $timeout > 60) { return self::error('invalid_timeout', 'Timeout must be a number from 1 to 60.'); }
        if ('http' === $type && !SUM_HTTP_Options::validate_status_codes($data['accepted_status_codes'] ?? SUM_HTTP_Options::DEFAULT_STATUS_CODES)) {
            return self::error('invalid_status_codes', 'Provide valid accepted HTTP codes, e.g. 200-399 or 200,204,301,302.');
        }
        if ('http' === $type && !in_array(SUM_HTTP_Options::sanitize_method($data['http_method'] ?? 'GET'), ['GET', 'HEAD'], true)) {
            return self::error('invalid_http_method', 'HTTP method must be GET or HEAD.');
        }
        if (self::length($name) > 190) { return self::error('invalid_name', 'Monitor name cannot exceed 190 characters.'); }
        if (self::length($url) > 2048) { return self::error('invalid_url', 'Monitor URL cannot exceed 2048 characters.'); }
        if (self::length((string) ($data['required_keyword'] ?? '')) > 500 || self::length((string) ($data['forbidden_keyword'] ?? '')) > 500) {
            return self::error('invalid_keyword', 'A content keyword cannot exceed 500 characters.');
        }
        if (!empty($data['notification_email']) && !is_email($data['notification_email'])) {
            return self::error('invalid_email', 'Provide a valid notification email.');
        }
        return null;
    }

    private static function length(string $value): int {
        return function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value);
    }

    private static function error(string $code, string $message): WP_REST_Response {
        return new WP_REST_Response(['success' => false, 'code' => $code, 'message' => $message], 400);
    }
}
