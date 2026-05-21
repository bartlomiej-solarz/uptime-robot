<?php
if (!defined('ABSPATH')) {
    exit;
}

class SUM_Settings_Repository {
    private SUM_Database $database;

    public function __construct(SUM_Database $database) {
        $this->database = $database;
    }

    public function ensure_defaults(): void {
        foreach ($this->defaults() as $key => $value) {
            $this->set_default((string) $key, (string) $value);
        }
    }

    public function get(string $key, ?string $default = null): ?string {
        global $wpdb;
        $table = $this->database->table('settings');
        $value = $wpdb->get_var($wpdb->prepare("SELECT setting_value FROM {$table} WHERE setting_key = %s", $key));
        return null === $value ? $default : (string) $value;
    }

    public function set(string $key, string $value): bool {
        global $wpdb;
        $table = $this->database->table('settings');
        $existing = $wpdb->get_var($wpdb->prepare("SELECT id FROM {$table} WHERE setting_key = %s", $key));
        if ($existing) {
            return false !== $wpdb->update($table, ['setting_value' => $value], ['setting_key' => $key], ['%s'], ['%s']);
        }
        return false !== $wpdb->insert($table, ['setting_key' => $key, 'setting_value' => $value, 'autoload' => 1], ['%s', '%s', '%d']);
    }

    public function all(): array {
        return [
            'default_email' => $this->get('default_email', get_option('admin_email')),
            'mail_from_name' => $this->get('mail_from_name', (string) get_bloginfo('name')),
            'mail_from_email' => $this->get('mail_from_email', ''),
            'notifications_global' => $this->get('notifications_global', '1'),
            'domain_alerts_enabled' => $this->get('domain_alerts_enabled', '1'),
            'ssl_alerts_enabled' => $this->get('ssl_alerts_enabled', '1'),
            'domain_alert_thresholds' => $this->get('domain_alert_thresholds', '60,30,14,7,1'),
            'ssl_alert_thresholds' => $this->get('ssl_alert_thresholds', '30,14,7,1'),
            'additional_recipients' => $this->get('additional_recipients', ''),
            'use_default_recipients' => $this->get('use_default_recipients', '1'),
            'repeat_expired_alerts_days' => $this->get('repeat_expired_alerts_days', '3'),
            'domain_check_frequency_hours' => $this->get('domain_check_frequency_hours', '24'),
            'ssl_check_frequency_hours' => $this->get('ssl_check_frequency_hours', '24'),
            'default_response_threshold_ms' => $this->get('default_response_threshold_ms', '3000'),
            'default_accepted_status_codes' => SUM_HTTP_Options::sanitize_status_codes($this->get('default_accepted_status_codes', SUM_HTTP_Options::DEFAULT_STATUS_CODES)),
            'default_http_method' => SUM_HTTP_Options::sanitize_method($this->get('default_http_method', 'GET')),
            'failure_threshold' => $this->get('failure_threshold', '2'),
            'retention_days' => $this->get('retention_days', '90'),
            'alerts_retention_days' => $this->get('alerts_retention_days', '180'),
        ];
    }

    /** @return array<string,string> */
    private function defaults(): array {
        return [
            'default_email' => (string) get_option('admin_email'),
            'mail_from_name' => (string) get_bloginfo('name'),
            'mail_from_email' => '',
            'notifications_global' => '1',
            'domain_alerts_enabled' => '1',
            'ssl_alerts_enabled' => '1',
            'domain_alert_thresholds' => '60,30,14,7,1',
            'ssl_alert_thresholds' => '30,14,7,1',
            'additional_recipients' => '',
            'use_default_recipients' => '1',
            'repeat_expired_alerts_days' => '3',
            'domain_check_frequency_hours' => '24',
            'ssl_check_frequency_hours' => '24',
            'default_response_threshold_ms' => '3000',
            'default_accepted_status_codes' => SUM_HTTP_Options::DEFAULT_STATUS_CODES,
            'default_http_method' => 'GET',
            'retention_days' => '90',
            'alerts_retention_days' => '180',
            'cron_token' => wp_generate_password(32, false, false),
            'report_schedule_enabled' => '0',
            'report_schedule_emails' => (string) get_option('admin_email'),
            'report_schedule_day' => '1',
            'report_schedule_time' => '09:00',
            'report_schedule_monitor_ids' => '',
            'report_schedule_last_period' => '',
            'report_schedule_last_sent_at' => '',
            'report_send_log_json' => '[]',
            'failure_threshold' => '2',
        ];
    }

    private function set_default(string $key, string $value): void {
        if (null === $this->get($key, null)) {
            $this->set($key, $value);
        }
    }
}
