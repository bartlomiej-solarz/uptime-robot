<?php
if (!defined('ABSPATH')) {
    exit;
}

class SUM_Migrations {
    private SUM_Database $database;

    public function __construct(SUM_Database $database) {
        $this->database = $database;
    }

    public function maybe_migrate(): void {
        $installed = get_option('sum_db_version', '0');
        if (version_compare((string) $installed, SUM_DB_VERSION, '>=')) {
            return;
        }
        $this->database->create_tables();
        $this->ensure_monitor_columns();
        $this->ensure_new_feature_columns();
        $this->ensure_http_monitor_columns();
        $this->ensure_group_columns();
        $this->ensure_alert_columns();
        $this->migrate_report_send_log_json();
        $this->migrate_group_relations_to_group_id();
        $this->ensure_indexes();
        $this->database->ensure_default_options();
        if (class_exists('SUM_Roles')) { SUM_Roles::register_roles(); }
        update_option('sum_db_version', SUM_DB_VERSION, false);
    }

    private function column_exists(string $table, string $column): bool {
        global $wpdb;
        $found = $wpdb->get_var($wpdb->prepare('SHOW COLUMNS FROM `' . esc_sql($table) . '` LIKE %s', $column));
        return !empty($found);
    }

    private function add_column(string $table, string $column, string $definition): void {
        global $wpdb;
        if (!$this->column_exists($table, $column)) {
            $wpdb->query('ALTER TABLE `' . esc_sql($table) . '` ADD COLUMN ' . $definition); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
        }
    }

    private function ensure_monitor_columns(): void {
        $table = $this->database->table('monitors');
        $this->add_column($table, 'response_time_threshold_ms', 'response_time_threshold_ms INT UNSIGNED NULL AFTER timeout_seconds');
        $this->add_column($table, 'tags', 'tags VARCHAR(255) NULL AFTER description');
        $this->add_column($table, 'domain_name', 'domain_name VARCHAR(190) NULL AFTER tags');
        $this->add_column($table, 'domain_expires_at', 'domain_expires_at DATETIME NULL AFTER domain_name');
        $this->add_column($table, 'domain_days_left', 'domain_days_left INT NULL AFTER domain_expires_at');
        $this->add_column($table, 'accepted_status_codes', "accepted_status_codes VARCHAR(190) NOT NULL DEFAULT '200-399' AFTER timeout_seconds");
        $this->add_column($table, 'http_method', "http_method VARCHAR(10) NOT NULL DEFAULT 'GET' AFTER accepted_status_codes");
        $this->add_column($table, 'follow_redirects', 'follow_redirects TINYINT(1) NOT NULL DEFAULT 1 AFTER http_method');
        $this->add_column($table, 'retry_count', 'retry_count TINYINT UNSIGNED NOT NULL DEFAULT 1 AFTER follow_redirects');
        $this->add_column($table, 'retry_delay_ms', 'retry_delay_ms INT UNSIGNED NOT NULL DEFAULT 250 AFTER retry_count');
        $this->add_column($table, 'domain_status', "domain_status VARCHAR(20) NOT NULL DEFAULT 'UNKNOWN' AFTER domain_days_left");
        $this->add_column($table, 'domain_last_checked_at', 'domain_last_checked_at DATETIME NULL AFTER domain_status');
        $this->add_column($table, 'domain_error_message', 'domain_error_message TEXT NULL AFTER domain_last_checked_at');
        $this->add_column($table, 'ssl_expires_at', 'ssl_expires_at DATETIME NULL AFTER domain_error_message');
        $this->add_column($table, 'ssl_days_left', 'ssl_days_left INT NULL AFTER ssl_expires_at');
        $this->add_column($table, 'ssl_status', "ssl_status VARCHAR(20) NOT NULL DEFAULT 'UNKNOWN' AFTER ssl_days_left");
        $this->add_column($table, 'ssl_issuer', 'ssl_issuer TEXT NULL AFTER ssl_status');
        $this->add_column($table, 'ssl_subject', 'ssl_subject TEXT NULL AFTER ssl_issuer');
        $this->add_column($table, 'ssl_last_checked_at', 'ssl_last_checked_at DATETIME NULL AFTER ssl_subject');
        $this->add_column($table, 'ssl_error_message', 'ssl_error_message TEXT NULL AFTER ssl_last_checked_at');
    }


    private function ensure_group_columns(): void {
        $groups = $this->database->table('groups');
        $this->add_column($groups, 'slug', "slug VARCHAR(190) NOT NULL DEFAULT '' AFTER name");
        $this->add_column($groups, 'description', 'description TEXT NULL AFTER slug');

    }

    private function ensure_alert_columns(): void {
        $alerts = $this->database->table('alerts_log');
        $this->add_column($alerts, 'threshold_value', 'threshold_value INT NULL AFTER alert_level');
    }

    private function ensure_new_feature_columns(): void {
        $monitors = $this->database->table('monitors');
        $this->add_column($monitors, 'content_check_enabled', 'content_check_enabled TINYINT(1) NOT NULL DEFAULT 0 AFTER tags');
        $this->add_column($monitors, 'required_keyword', 'required_keyword TEXT NULL AFTER content_check_enabled');
        $this->add_column($monitors, 'forbidden_keyword', 'forbidden_keyword TEXT NULL AFTER required_keyword');
        $this->add_column($monitors, 'content_case_sensitive', 'content_case_sensitive TINYINT(1) NOT NULL DEFAULT 0 AFTER forbidden_keyword');
        $this->add_column($monitors, 'content_error_mode', "content_error_mode VARCHAR(20) NOT NULL DEFAULT 'CONTENT_ERROR' AFTER content_case_sensitive");
        $this->add_column($monitors, 'content_last_status', 'content_last_status VARCHAR(30) NULL AFTER content_error_mode');
        $this->add_column($monitors, 'content_last_checked_at', 'content_last_checked_at DATETIME NULL AFTER content_last_status');
        $this->add_column($monitors, 'content_error_message', 'content_error_message TEXT NULL AFTER content_last_checked_at');
        $this->add_column($monitors, 'client_name', 'client_name VARCHAR(190) NULL AFTER content_error_message');
        $this->add_column($monitors, 'group_id', 'group_id BIGINT UNSIGNED NULL AFTER client_name');
        $this->add_column($monitors, 'assigned_user_ids', 'assigned_user_ids TEXT NULL AFTER group_id');

    }

    private function ensure_http_monitor_columns(): void {
        $monitors = $this->database->table('monitors');
        $this->add_column($monitors, 'accepted_status_codes', "accepted_status_codes VARCHAR(190) NOT NULL DEFAULT '200-399' AFTER timeout_seconds");
        $this->add_column($monitors, 'http_method', "http_method VARCHAR(10) NOT NULL DEFAULT 'GET' AFTER accepted_status_codes");
        $this->add_column($monitors, 'follow_redirects', 'follow_redirects TINYINT(1) NOT NULL DEFAULT 1 AFTER http_method');
        $this->add_column($monitors, 'retry_count', 'retry_count TINYINT UNSIGNED NOT NULL DEFAULT 1 AFTER follow_redirects');
        $this->add_column($monitors, 'retry_delay_ms', 'retry_delay_ms INT UNSIGNED NOT NULL DEFAULT 250 AFTER retry_count');
    }

    private function index_exists(string $table, string $index): bool {
        global $wpdb;
        $found = $wpdb->get_var($wpdb->prepare('SHOW INDEX FROM `' . esc_sql($table) . '` WHERE Key_name = %s', $index));
        return !empty($found);
    }

    private function add_index(string $table, string $index, string $definition): void {
        global $wpdb;
        if (!$this->index_exists($table, $index)) {
            $wpdb->query('ALTER TABLE `' . esc_sql($table) . '` ADD INDEX `' . esc_sql($index) . '` ' . $definition); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
        }
    }

    private function ensure_indexes(): void {
        $this->add_index($this->database->table('monitors'), 'group_id', '(group_id)');
        $this->add_index($this->database->table('checks'), 'monitor_status_checked', '(monitor_id, status, checked_at)');
        $this->add_index($this->database->table('report_send_logs'), 'schedule_id', '(schedule_id)');
        $this->add_index($this->database->table('reports'), 'created_at', '(created_at)');
        $audit = $this->database->table('audit_log');
        if ($audit) {
            $this->add_index($audit, 'event_at', '(event_at)');
        }
    }

    private function migrate_group_relations_to_group_id(): void {
        global $wpdb;
        if ($this->database->get_setting('group_relation_migrated_to_group_id', '0') === '1') {
            return;
        }
        $rel = $this->database->table('group_monitors');
        $monitors = $this->database->table('monitors');
        if (!$rel || !$monitors) {
            return;
        }
        $rows = $wpdb->get_results("SELECT monitor_id, MIN(group_id) AS group_id FROM {$rel} GROUP BY monitor_id", ARRAY_A) ?: [];
        foreach ($rows as $row) {
            $monitor_id = absint($row['monitor_id'] ?? 0);
            $group_id = absint($row['group_id'] ?? 0);
            if ($monitor_id <= 0 || $group_id <= 0) { continue; }
            $current = absint($wpdb->get_var($wpdb->prepare("SELECT group_id FROM {$monitors} WHERE id = %d", $monitor_id)));
            if ($current <= 0) {
                $wpdb->update($monitors, ['group_id' => $group_id], ['id' => $monitor_id], ['%d'], ['%d']);
            }
        }
        $this->database->set_setting('group_relation_migrated_to_group_id', '1');
    }

    private function migrate_report_send_log_json(): void {
        global $wpdb;
        $target = $this->database->table('report_send_logs');
        if (!$target || $this->database->get_setting('report_send_logs_migrated', '0') === '1') {
            return;
        }
        $raw = $this->database->get_setting('report_send_log_json', '[]');
        $logs = json_decode((string) $raw, true);
        if (!is_array($logs)) {
            $this->database->set_setting('report_send_logs_migrated', '1');
            return;
        }
        foreach (array_reverse($logs) as $entry) {
            if (!is_array($entry)) { continue; }
            $wpdb->insert($target, [
                'sent_at' => sanitize_text_field((string) ($entry['sent_at'] ?? current_time('mysql'))),
                'sent' => !empty($entry['sent']) ? 1 : 0,
                'message' => sanitize_text_field((string) ($entry['message'] ?? '')),
                'recipients' => wp_json_encode(array_values(array_filter(array_map('sanitize_email', (array) ($entry['recipients'] ?? []))))),
                'report_id' => absint($entry['report_id'] ?? 0),
                'schedule_id' => sanitize_key((string) ($entry['schedule_id'] ?? '')),
                'schedule_title' => sanitize_text_field((string) ($entry['schedule_title'] ?? '')),
                'period' => sanitize_text_field((string) ($entry['period'] ?? '')),
                'date_from' => sanitize_text_field((string) ($entry['date_from'] ?? '')),
                'date_to' => sanitize_text_field((string) ($entry['date_to'] ?? '')),
                'monitor_count' => absint($entry['monitor_count'] ?? 0),
                'avg_uptime' => is_numeric($entry['avg_uptime'] ?? null) ? (float) $entry['avg_uptime'] : null,
            ], ['%s','%d','%s','%s','%d','%s','%s','%s','%s','%s','%d','%f']);
        }
        $this->database->set_setting('report_send_logs_migrated', '1');
    }

}