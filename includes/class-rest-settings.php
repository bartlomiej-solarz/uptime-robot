<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Validates and persists settings as one transaction.
 */
class SUM_REST_Settings {
    private SUM_Database $database;

    public function __construct(SUM_Database $database) {
        $this->database = $database;
    }

    public function save(WP_REST_Request $request): WP_REST_Response {
        $params = $request->get_json_params() ?: [];
        $validated = $this->validated_settings($params);
        if (is_wp_error($validated)) {
            return $this->error($validated->get_error_code(), $validated->get_error_message(), 400);
        }

        $old_failure_threshold = (string) $this->database->get_setting('failure_threshold', '2');
        $new_failure_threshold = (string) $validated['failure_threshold'];
        $token_regenerated = !empty($params['regenerate_token']);
        if ($token_regenerated) {
            $validated['cron_token'] = wp_generate_password(32, false, false);
        }

        $this->database->begin_transaction();
        foreach ($validated as $key => $value) {
            if (!$this->database->set_setting($key, (string) $value)) {
                $this->database->rollback_transaction();
                return $this->write_error();
            }
        }
        $this->database->commit_transaction();

        if ($old_failure_threshold !== $new_failure_threshold) {
            $this->database->add_audit_log('settings_retry_changed', 'settings', 'failure_threshold', 'Failure confirmation threshold changed.', ['failure_threshold' => $old_failure_threshold], ['failure_threshold' => $new_failure_threshold]);
        }
        if ($token_regenerated) {
            $this->database->add_audit_log('cron_token_regenerated', 'settings', 'cron_token', 'Generated a new external cron token.');
        }

        return rest_ensure_response($this->database->get_settings());
    }

    /** @return array<string,string>|WP_Error */
    private function validated_settings(array $params) {
        $email = sanitize_email($params['default_email'] ?? get_option('admin_email'));
        if (!is_email($email)) {
            return new WP_Error('invalid_email', 'Provide a valid default email address.');
        }

        $additional = $this->sanitize_email_list((string) ($params['additional_recipients'] ?? ''));
        if (is_wp_error($additional)) {
            return $additional;
        }

        $from_name = trim((string) preg_replace('/[\r\n]+/', ' ', sanitize_text_field((string) ($params['mail_from_name'] ?? get_bloginfo('name')))));
        $from_name = '' !== $from_name ? $from_name : (string) get_bloginfo('name');
        $from_email = sanitize_email((string) ($params['mail_from_email'] ?? ''));
        if ('' !== $from_email && !is_email($from_email)) {
            return new WP_Error('invalid_from_email', 'Provide a valid sender email address or leave the field empty.');
        }

        $status_codes = SUM_HTTP_Options::sanitize_status_codes($params['default_accepted_status_codes'] ?? SUM_HTTP_Options::DEFAULT_STATUS_CODES);
        if (!SUM_HTTP_Options::validate_status_codes($params['default_accepted_status_codes'] ?? $status_codes)) {
            return new WP_Error('invalid_status_codes', 'Provide valid accepted HTTP codes, e.g. 200-399 or 200,204,301,302.');
        }

        return [
            'default_email' => $email,
            'mail_from_name' => $from_name,
            'mail_from_email' => $from_email,
            'additional_recipients' => $additional,
            'use_default_recipients' => !empty($params['use_default_recipients']) ? '1' : '0',
            'notifications_global' => !empty($params['notifications_global']) ? '1' : '0',
            'domain_alerts_enabled' => !empty($params['domain_alerts_enabled']) ? '1' : '0',
            'ssl_alerts_enabled' => !empty($params['ssl_alerts_enabled']) ? '1' : '0',
            'domain_alert_thresholds' => $this->sanitize_thresholds($params['domain_alert_thresholds'] ?? '60,30,14,7,1'),
            'ssl_alert_thresholds' => $this->sanitize_thresholds($params['ssl_alert_thresholds'] ?? '30,14,7,1'),
            'repeat_expired_alerts_days' => (string) max(1, min(30, absint($params['repeat_expired_alerts_days'] ?? 3))),
            'domain_check_frequency_hours' => (string) max(6, min(168, absint($params['domain_check_frequency_hours'] ?? 24))),
            'ssl_check_frequency_hours' => (string) max(6, min(168, absint($params['ssl_check_frequency_hours'] ?? 24))),
            'default_response_threshold_ms' => (string) absint($params['default_response_threshold_ms'] ?? 3000),
            'default_accepted_status_codes' => $status_codes,
            'default_http_method' => SUM_HTTP_Options::sanitize_method($params['default_http_method'] ?? 'GET'),
            'failure_threshold' => (string) max(1, min(3, absint($params['failure_threshold'] ?? 2))),
            'retention_days' => (string) max(7, absint($params['retention_days'] ?? 90)),
            'alerts_retention_days' => (string) max(30, absint($params['alerts_retention_days'] ?? 180)),
        ];
    }

    private function sanitize_thresholds($value): string {
        $parts = is_array($value) ? $value : (preg_split('/[,;\s]+/', (string) $value) ?: []);
        $items = [];
        foreach ($parts as $part) {
            $days = absint($part);
            if ($days >= 1 && $days <= 365) {
                $items[] = $days;
            }
        }
        $items = array_values(array_unique($items));
        rsort($items);
        return implode(',', $items ?: [60, 30, 14, 7, 1]);
    }

    /** @return string|WP_Error */
    private function sanitize_email_list(string $raw) {
        $emails = [];
        foreach (preg_split('/[,;\s]+/', $raw) ?: [] as $candidate) {
            if ('' === trim($candidate)) {
                continue;
            }
            $email = sanitize_email($candidate);
            if (!is_email($email)) {
                return new WP_Error('invalid_recipients', 'One of the additional email addresses is invalid.');
            }
            $emails[] = $email;
        }
        return implode(',', array_values(array_unique($emails)));
    }

    private function write_error(): WP_REST_Response {
        $details = trim($this->database->get_last_error());
        $message = 'Could not save settings.';
        if ('' !== $details && current_user_can('manage_options')) {
            $message .= ' Database error: ' . sanitize_text_field($details);
        }
        return $this->error('database_write_failed', $message, 500);
    }

    private function error(string $code, string $message, int $status): WP_REST_Response {
        return new WP_REST_Response(['code' => $code, 'message' => $message], $status);
    }
}
