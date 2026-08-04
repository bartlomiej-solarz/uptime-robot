<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Central REST argument schemas and lightweight validation callbacks.
 * Keeping route schemas outside the controller makes endpoint contracts easier
 * to review, test and extend without growing the REST controller.
 */
class SUM_REST_Schema {
    public static function id_arg(): array {
        return [
            'id' => [
                'type' => 'integer',
                'required' => true,
                'minimum' => 1,
                'sanitize_callback' => 'absint',
            ],
        ];
    }

    public static function monitor_id_arg(): array {
        return [
            'monitor_id' => [
                'type' => 'integer',
                'required' => true,
                'minimum' => 1,
                'sanitize_callback' => 'absint',
            ],
        ];
    }

    public static function checks_args(): array {
        return array_merge(self::monitor_id_arg(), [
            'limit' => self::bounded_int_arg(200, 1, 1000),
        ]);
    }

    public static function monitor_list_args(): array {
        return [
            'status' => [
                'type' => 'string',
                'required' => false,
                'sanitize_callback' => 'sanitize_text_field',
                'validate_callback' => [self::class, 'validate_monitor_status_filter'],
            ],
            'search' => ['type' => 'string', 'required' => false, 'sanitize_callback' => 'sanitize_text_field'],
            'group_id' => ['type' => 'integer', 'required' => false, 'sanitize_callback' => 'absint'],
            'page' => self::bounded_int_arg(1, 1, 100000),
            'per_page' => self::bounded_int_arg(50, 1, 500),
            'order_by' => [
                'type' => 'string',
                'required' => false,
                'sanitize_callback' => 'sanitize_key',
                'validate_callback' => [self::class, 'validate_monitor_order_by'],
            ],
            'order' => [
                'type' => 'string',
                'required' => false,
                'sanitize_callback' => 'sanitize_key',
                'validate_callback' => [self::class, 'validate_sort_order'],
            ],
            'meta' => ['type' => 'boolean', 'required' => false, 'default' => false],
        ];
    }

    public static function monitor_write_args(): array {
        return [
            'name' => ['type' => 'string', 'required' => true, 'maxLength' => 190, 'sanitize_callback' => 'sanitize_text_field'],
            'url' => ['type' => 'string', 'required' => true, 'maxLength' => 2048, 'sanitize_callback' => 'sanitize_text_field'],
            'type' => ['type' => 'string', 'required' => false, 'default' => 'http', 'enum' => ['http', 'ping', 'tcp'], 'sanitize_callback' => 'sanitize_key'],
            'interval_minutes' => ['type' => 'integer', 'required' => false, 'default' => 5, 'minimum' => 5, 'enum' => [5, 10, 30, 60], 'sanitize_callback' => 'absint'],
            'timeout_seconds' => ['type' => 'integer', 'required' => false, 'default' => 10, 'minimum' => 1, 'maximum' => 60, 'sanitize_callback' => 'absint'],
            'response_time_threshold_ms' => ['type' => 'integer', 'required' => false, 'minimum' => 0, 'maximum' => 120000, 'sanitize_callback' => 'absint'],
            'accepted_status_codes' => [
                'type' => 'string',
                'required' => false,
                'default' => SUM_HTTP_Options::DEFAULT_STATUS_CODES,
                'sanitize_callback' => [SUM_HTTP_Options::class, 'sanitize_status_codes'],
                'validate_callback' => [self::class, 'validate_status_codes'],
            ],
            'http_method' => ['type' => 'string', 'required' => false, 'default' => 'GET', 'enum' => ['GET', 'HEAD'], 'sanitize_callback' => [SUM_HTTP_Options::class, 'sanitize_method']],
            'follow_redirects' => ['type' => 'boolean', 'required' => false, 'default' => true],
            'retry_count' => ['type' => 'integer', 'required' => false, 'default' => 1, 'minimum' => 0, 'maximum' => 3, 'sanitize_callback' => 'absint'],
            'retry_delay_ms' => ['type' => 'integer', 'required' => false, 'default' => 250, 'minimum' => 0, 'maximum' => 5000, 'sanitize_callback' => 'absint'],
            'notifications_enabled' => ['type' => 'boolean', 'required' => false, 'default' => true],
            'notification_email' => ['type' => 'string', 'required' => false, 'sanitize_callback' => 'sanitize_email', 'validate_callback' => [self::class, 'validate_optional_email']],
            'description' => ['type' => 'string', 'required' => false, 'sanitize_callback' => 'sanitize_textarea_field'],
            'tags' => ['type' => 'string', 'required' => false, 'sanitize_callback' => 'sanitize_text_field'],
            'content_check_enabled' => ['type' => 'boolean', 'required' => false, 'default' => false],
            'required_keyword' => ['type' => 'string', 'required' => false, 'maxLength' => 500, 'sanitize_callback' => 'sanitize_textarea_field'],
            'forbidden_keyword' => ['type' => 'string', 'required' => false, 'maxLength' => 500, 'sanitize_callback' => 'sanitize_textarea_field'],
            'content_case_sensitive' => ['type' => 'boolean', 'required' => false, 'default' => false],
            'content_error_mode' => ['type' => 'string', 'required' => false, 'default' => 'content_error', 'sanitize_callback' => 'sanitize_key'],
            'client_name' => ['type' => 'string', 'required' => false, 'sanitize_callback' => 'sanitize_text_field'],
            'group_id' => ['type' => 'integer', 'required' => false, 'default' => 0, 'minimum' => 0, 'sanitize_callback' => 'absint'],
            'assigned_user_ids' => ['type' => 'string', 'required' => false, 'sanitize_callback' => 'sanitize_text_field'],
        ];
    }

    public static function settings_args(): array {
        return [
            'default_email' => ['type' => 'string', 'required' => false, 'sanitize_callback' => 'sanitize_email', 'validate_callback' => [self::class, 'validate_optional_email']],
            'mail_from_name' => ['type' => 'string', 'required' => false, 'sanitize_callback' => 'sanitize_text_field'],
            'mail_from_email' => ['type' => 'string', 'required' => false, 'sanitize_callback' => 'sanitize_email', 'validate_callback' => [self::class, 'validate_optional_email']],
            'additional_recipients' => ['type' => 'string', 'required' => false, 'sanitize_callback' => 'sanitize_text_field'],
            'use_default_recipients' => ['type' => 'boolean', 'required' => false, 'default' => true],
            'notifications_global' => ['type' => 'boolean', 'required' => false, 'default' => true],
            'domain_alerts_enabled' => ['type' => 'boolean', 'required' => false, 'default' => true],
            'ssl_alerts_enabled' => ['type' => 'boolean', 'required' => false, 'default' => true],
            'domain_alert_thresholds' => ['type' => 'string', 'required' => false, 'sanitize_callback' => 'sanitize_text_field'],
            'ssl_alert_thresholds' => ['type' => 'string', 'required' => false, 'sanitize_callback' => 'sanitize_text_field'],
            'repeat_expired_alerts_days' => self::bounded_int_arg(3, 1, 30),
            'domain_check_frequency_hours' => self::bounded_int_arg(24, 6, 168),
            'ssl_check_frequency_hours' => self::bounded_int_arg(24, 6, 168),
            'default_response_threshold_ms' => self::bounded_int_arg(3000, 0, 120000),
            'default_accepted_status_codes' => [
                'type' => 'string',
                'required' => false,
                'default' => SUM_HTTP_Options::DEFAULT_STATUS_CODES,
                'sanitize_callback' => [SUM_HTTP_Options::class, 'sanitize_status_codes'],
                'validate_callback' => [self::class, 'validate_status_codes'],
            ],
            'default_http_method' => ['type' => 'string', 'required' => false, 'default' => 'GET', 'enum' => ['GET', 'HEAD'], 'sanitize_callback' => [SUM_HTTP_Options::class, 'sanitize_method']],
            'failure_threshold' => self::bounded_int_arg(2, 1, 3),
            'retention_days' => self::bounded_int_arg(90, 7, 3650),
            'alerts_retention_days' => self::bounded_int_arg(180, 30, 3650),
            'regenerate_token' => ['type' => 'boolean', 'required' => false, 'default' => false],
        ];
    }

    public static function list_activity_args(): array {
        return [
            'monitor_id' => ['type' => 'integer', 'required' => false, 'minimum' => 1, 'sanitize_callback' => 'absint'],
            'status' => ['type' => 'string', 'required' => false, 'sanitize_callback' => 'sanitize_key'],
            'limit' => self::bounded_int_arg(200, 1, 500),
        ];
    }

    public static function bulk_args(): array {
        return [
            'action' => ['type' => 'string', 'required' => true, 'enum' => ['pause', 'resume', 'delete', 'reset-uptime'], 'sanitize_callback' => 'sanitize_key'],
            'ids' => ['type' => 'array', 'required' => true, 'items' => ['type' => 'integer']],
        ];
    }

    public static function groups_list_args(): array {
        return [
            'lite' => ['type' => 'boolean', 'required' => false, 'default' => false],
        ];
    }

    public static function group_write_args(): array {
        return [
            'name' => ['type' => 'string', 'required' => true, 'sanitize_callback' => 'sanitize_text_field'],
            'slug' => ['type' => 'string', 'required' => false, 'sanitize_callback' => 'sanitize_title'],
            'description' => ['type' => 'string', 'required' => false, 'sanitize_callback' => 'sanitize_textarea_field'],
            'color' => ['type' => 'string', 'required' => false, 'sanitize_callback' => 'sanitize_hex_color'],
            'client_name' => ['type' => 'string', 'required' => false, 'sanitize_callback' => 'sanitize_text_field'],
            'monitors' => ['type' => 'array', 'required' => false, 'items' => ['type' => 'integer']],
        ];
    }

    public static function pagination_args(int $maximum = 100, int $default = 10): array {
        return [
            'page' => self::bounded_int_arg(1, 1, 100000),
            'per_page' => self::bounded_int_arg($default, 1, $maximum),
        ];
    }

    public static function schedule_id_arg(): array {
        return [
            'id' => ['type' => 'string', 'required' => true, 'sanitize_callback' => 'sanitize_key'],
        ];
    }

    public static function report_request_args(): array {
        return [
            'id' => ['type' => 'string', 'required' => false, 'sanitize_callback' => 'sanitize_key'],
            'name' => ['type' => 'string', 'required' => false, 'sanitize_callback' => 'sanitize_text_field'],
            'email' => ['type' => 'string', 'required' => false, 'sanitize_callback' => 'sanitize_email', 'validate_callback' => [self::class, 'validate_optional_email']],
            'frequency' => ['type' => 'string', 'required' => false, 'enum' => ['daily', 'weekly', 'monthly', 'custom', ''], 'sanitize_callback' => 'sanitize_key'],
            'monitor_ids' => ['type' => 'array', 'required' => false, 'items' => ['type' => 'integer']],
            'group_ids' => ['type' => 'array', 'required' => false, 'items' => ['type' => 'integer']],
        ];
    }

    public static function report_schedule_args(): array {
        return array_merge(self::schedule_id_arg(), self::report_request_args());
    }

    public static function incident_update_args(): array {
        return array_merge(self::id_arg(), [
            'message' => ['type' => 'string', 'required' => true, 'sanitize_callback' => 'sanitize_textarea_field'],
            'status' => ['type' => 'string', 'required' => false, 'sanitize_callback' => 'sanitize_key'],
        ]);
    }

    public static function email_arg(): array {
        return [
            'email' => ['type' => 'string', 'required' => true, 'sanitize_callback' => 'sanitize_email', 'validate_callback' => [self::class, 'validate_required_email']],
        ];
    }

    public static function bounded_int_arg(int $default, int $minimum, int $maximum): array {
        return [
            'type' => 'integer',
            'required' => false,
            'default' => $default,
            'minimum' => $minimum,
            'maximum' => $maximum,
            'sanitize_callback' => 'absint',
        ];
    }

    public static function validate_status_codes($value): bool {
        return SUM_HTTP_Options::validate_status_codes($value);
    }

    public static function validate_optional_email($value): bool {
        $value = trim((string) $value);
        return '' === $value || (function_exists('is_email') && (bool) is_email($value));
    }

    public static function validate_required_email($value): bool {
        $value = trim((string) $value);
        return '' !== $value && function_exists('is_email') && (bool) is_email($value);
    }

    public static function validate_monitor_status_filter($value): bool {
        $value = strtoupper((string) $value);
        return '' === $value || in_array($value, ['UP', 'DOWN', 'SLOW', 'PAUSED', 'CHECKING', 'CONTENT_ERROR', 'DOMAIN_EXPIRING', 'DOMAIN_EXPIRED', 'SSL_EXPIRING', 'SSL_EXPIRED'], true);
    }

    public static function validate_monitor_order_by($value): bool {
        $value = (string) $value;
        return '' === $value || in_array($value, ['name', 'status', 'last_checked_at', 'created_at', 'last_response_time', 'domain_expires_at', 'ssl_expires_at'], true);
    }

    public static function validate_sort_order($value): bool {
        $value = strtoupper((string) $value);
        return '' === $value || in_array($value, ['ASC', 'DESC'], true);
    }
}
