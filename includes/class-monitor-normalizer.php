<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Normalizes monitor/check rows before they are returned to REST/admin UI.
 */
class SUM_Monitor_Normalizer {
    public static function normalize_status(string $status): string {
        $status = strtoupper(sanitize_text_field($status));
        return in_array($status, ['UP', 'DOWN', 'SLOW', 'PAUSED', 'CHECKING', 'CONTENT_ERROR'], true) ? $status : 'CHECKING';
    }

    public static function normalize_expiry_status(string $status): string {
        $status = strtoupper(str_replace('-', '_', sanitize_text_field($status)));
        return in_array($status, ['OK', 'WARNING', 'HIGH_WARNING', 'CRITICAL', 'EXPIRED', 'UNKNOWN', 'HOSTNAME_MISMATCH', 'SELF_SIGNED', 'INVALID_CHAIN'], true) ? $status : 'UNKNOWN';
    }

    public static function format_monitor_base(array $row): array {
        $row['id'] = (int) ($row['id'] ?? 0);
        $row['interval_minutes'] = (int) ($row['interval_minutes'] ?? 0);
        $row['timeout_seconds'] = (int) ($row['timeout_seconds'] ?? 0);
        $row['accepted_status_codes'] = SUM_HTTP_Options::sanitize_status_codes($row['accepted_status_codes'] ?? SUM_HTTP_Options::DEFAULT_STATUS_CODES);
        $row['http_method'] = SUM_HTTP_Options::sanitize_method($row['http_method'] ?? 'GET');
        $row['follow_redirects'] = isset($row['follow_redirects']) ? (bool) $row['follow_redirects'] : true;
        $row['retry_count'] = SUM_HTTP_Options::sanitize_retry_count($row['retry_count'] ?? 1);
        $row['retry_delay_ms'] = SUM_HTTP_Options::sanitize_retry_delay_ms($row['retry_delay_ms'] ?? 250);
        $row['response_time_threshold_ms'] = isset($row['response_time_threshold_ms']) ? (int) $row['response_time_threshold_ms'] : null;
        $row['last_status_code'] = isset($row['last_status_code']) ? (int) $row['last_status_code'] : null;
        $row['last_response_time'] = isset($row['last_response_time']) ? (float) $row['last_response_time'] : null;
        $row['notifications_enabled'] = !empty($row['notifications_enabled']);
        $row['required_keyword'] = isset($row['required_keyword']) ? (string) $row['required_keyword'] : '';
        $row['forbidden_keyword'] = isset($row['forbidden_keyword']) ? (string) $row['forbidden_keyword'] : '';
        $row['content_check_enabled'] = !empty($row['content_check_enabled']) || '' !== trim($row['required_keyword']) || '' !== trim($row['forbidden_keyword']);
        $row['content_case_sensitive'] = !empty($row['content_case_sensitive']);
        $row['content_last_status'] = $row['content_last_status'] ?? 'UNKNOWN';
        $row['content_error_message'] = $row['content_error_message'] ?? '';
        $row['domain_days_left'] = isset($row['domain_days_left']) ? (int) $row['domain_days_left'] : null;
        $row['domain_status'] = isset($row['domain_status']) ? self::normalize_expiry_status((string) $row['domain_status']) : 'UNKNOWN';
        $row['ssl_days_left'] = isset($row['ssl_days_left']) ? (int) $row['ssl_days_left'] : null;
        $row['ssl_status'] = isset($row['ssl_status']) ? self::normalize_expiry_status((string) $row['ssl_status']) : 'UNKNOWN';
        return $row;
    }

    public static function format_check(array $row): array {
        $row['id'] = (int) ($row['id'] ?? 0);
        $row['monitor_id'] = (int) ($row['monitor_id'] ?? 0);
        $row['status_code'] = isset($row['status_code']) ? (int) $row['status_code'] : null;
        $row['response_time'] = isset($row['response_time']) ? (float) $row['response_time'] : null;
        return $row;
    }
}
