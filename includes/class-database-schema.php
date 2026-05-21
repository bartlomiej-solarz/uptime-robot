<?php
if (!defined('ABSPATH')) {
    exit;
}

class SUM_Database_Schema {
    public static function create(SUM_Database $database): void {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        $charset_collate = $wpdb->get_charset_collate();
        $monitors = $database->table('monitors');
        $checks = $database->table('checks');
        $incidents = $database->table('incidents');
        $settings = $database->table('settings');
        $alerts_log = $database->table('alerts_log');
        $reports = $database->table('reports');
        $report_send_logs = $database->table('report_send_logs');
        $groups = $database->table('groups');
        $group_monitors = $database->table('group_monitors');
        $incident_updates = $database->table('incident_updates');
        $audit_log = $database->table('audit_log');

        dbDelta("CREATE TABLE {$monitors} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            name VARCHAR(190) NOT NULL,
            url TEXT NOT NULL,
            type VARCHAR(20) NOT NULL DEFAULT 'http',
            interval_minutes INT UNSIGNED NOT NULL DEFAULT 5,
            timeout_seconds INT UNSIGNED NOT NULL DEFAULT 10,
            accepted_status_codes VARCHAR(190) NOT NULL DEFAULT '200-399',
            http_method VARCHAR(10) NOT NULL DEFAULT 'GET',
            follow_redirects TINYINT(1) NOT NULL DEFAULT 1,
            retry_count TINYINT UNSIGNED NOT NULL DEFAULT 1,
            retry_delay_ms INT UNSIGNED NOT NULL DEFAULT 250,
            response_time_threshold_ms INT UNSIGNED NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'CHECKING',
            last_status_code INT NULL,
            last_response_time FLOAT NULL,
            last_checked_at DATETIME NULL,
            notifications_enabled TINYINT(1) NOT NULL DEFAULT 1,
            notification_email VARCHAR(190) NULL,
            description TEXT NULL,
            tags VARCHAR(255) NULL,
            content_check_enabled TINYINT(1) NOT NULL DEFAULT 0,
            required_keyword TEXT NULL,
            forbidden_keyword TEXT NULL,
            content_case_sensitive TINYINT(1) NOT NULL DEFAULT 0,
            content_error_mode VARCHAR(20) NOT NULL DEFAULT 'CONTENT_ERROR',
            content_last_status VARCHAR(30) NULL,
            content_last_checked_at DATETIME NULL,
            content_error_message TEXT NULL,
            client_name VARCHAR(190) NULL,
            group_id BIGINT UNSIGNED NULL,
            assigned_user_ids TEXT NULL,
            domain_name VARCHAR(190) NULL,
            domain_expires_at DATETIME NULL,
            domain_days_left INT NULL,
            domain_status VARCHAR(20) NOT NULL DEFAULT 'UNKNOWN',
            domain_last_checked_at DATETIME NULL,
            domain_error_message TEXT NULL,
            ssl_expires_at DATETIME NULL,
            ssl_days_left INT NULL,
            ssl_status VARCHAR(20) NOT NULL DEFAULT 'UNKNOWN',
            ssl_issuer TEXT NULL,
            ssl_subject TEXT NULL,
            ssl_last_checked_at DATETIME NULL,
            ssl_error_message TEXT NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY status (status),
            KEY last_checked_at (last_checked_at),
            KEY group_id (group_id),
            KEY domain_expires_at (domain_expires_at),
            KEY ssl_expires_at (ssl_expires_at)
        ) {$charset_collate};");

        dbDelta("CREATE TABLE {$checks} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            monitor_id BIGINT UNSIGNED NOT NULL,
            status VARCHAR(20) NOT NULL,
            status_code INT NULL,
            response_time FLOAT NULL,
            error_message TEXT NULL,
            checked_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY monitor_id (monitor_id),
            KEY checked_at (checked_at),
            KEY monitor_checked (monitor_id, checked_at)
        ) {$charset_collate};");

        dbDelta("CREATE TABLE {$incidents} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            monitor_id BIGINT UNSIGNED NOT NULL,
            started_at DATETIME NOT NULL,
            resolved_at DATETIME NULL,
            duration_seconds BIGINT UNSIGNED NULL,
            reason TEXT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'open',
            PRIMARY KEY (id),
            KEY monitor_id (monitor_id),
            KEY status (status),
            KEY started_at (started_at)
        ) {$charset_collate};");

        dbDelta("CREATE TABLE {$settings} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            setting_key VARCHAR(190) NOT NULL,
            setting_value LONGTEXT NULL,
            autoload TINYINT(1) NOT NULL DEFAULT 1,
            PRIMARY KEY (id),
            UNIQUE KEY setting_key (setting_key)
        ) {$charset_collate};");

        dbDelta("CREATE TABLE {$alerts_log} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            monitor_id BIGINT UNSIGNED NOT NULL,
            alert_type VARCHAR(60) NOT NULL,
            alert_level VARCHAR(30) NOT NULL,
            threshold_value INT NULL,
            message TEXT NULL,
            sent_to VARCHAR(190) NULL,
            sent_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY monitor_id (monitor_id),
            KEY alert_lookup (monitor_id, alert_type, alert_level, sent_at),
            KEY alert_threshold_lookup (monitor_id, alert_type, threshold_value, sent_at),
            KEY sent_at (sent_at)
        ) {$charset_collate};");

        dbDelta("CREATE TABLE {$reports} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            title VARCHAR(190) NOT NULL,
            token VARCHAR(80) NOT NULL,
            monitor_ids TEXT NULL,
            date_from DATE NULL,
            date_to DATE NULL,
            public_enabled TINYINT(1) NOT NULL DEFAULT 0,
            expires_at DATETIME NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY token (token)
        ) {$charset_collate};");


        dbDelta("CREATE TABLE {$report_send_logs} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            sent_at DATETIME NOT NULL,
            sent TINYINT(1) NOT NULL DEFAULT 0,
            message TEXT NULL,
            recipients TEXT NULL,
            report_id BIGINT UNSIGNED NULL,
            schedule_id VARCHAR(80) NULL,
            schedule_title VARCHAR(190) NULL,
            period VARCHAR(30) NULL,
            date_from DATE NULL,
            date_to DATE NULL,
            monitor_count INT UNSIGNED NOT NULL DEFAULT 0,
            avg_uptime FLOAT NULL,
            PRIMARY KEY (id),
            KEY sent_at (sent_at),
            KEY schedule_id (schedule_id),
            KEY report_id (report_id),
            KEY sent (sent)
        ) {$charset_collate};");

        dbDelta("CREATE TABLE {$groups} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            name VARCHAR(190) NOT NULL,
            slug VARCHAR(190) NOT NULL,
            description TEXT NULL,
            color VARCHAR(20) NULL,
            client_name VARCHAR(190) NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY slug (slug)
        ) {$charset_collate};");

        dbDelta("CREATE TABLE {$group_monitors} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            group_id BIGINT UNSIGNED NOT NULL,
            monitor_id BIGINT UNSIGNED NOT NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY group_monitor (group_id, monitor_id),
            KEY group_id (group_id),
            KEY monitor_id (monitor_id)
        ) {$charset_collate};");

        dbDelta("CREATE TABLE {$incident_updates} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            incident_id BIGINT UNSIGNED NOT NULL,
            message TEXT NOT NULL,
            status VARCHAR(30) NOT NULL,
            created_by BIGINT UNSIGNED NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY incident_id (incident_id)
        ) {$charset_collate};");

        dbDelta("CREATE TABLE {$audit_log} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            event_at DATETIME NOT NULL,
            user_id BIGINT UNSIGNED NULL,
            user_name VARCHAR(190) NULL,
            action VARCHAR(80) NOT NULL,
            object_type VARCHAR(80) NULL,
            object_id VARCHAR(80) NULL,
            description TEXT NULL,
            old_value LONGTEXT NULL,
            new_value LONGTEXT NULL,
            PRIMARY KEY (id),
            KEY event_at (event_at),
            KEY action (action),
            KEY object_type (object_type),
            KEY object_id (object_id)
        ) {$charset_collate};");
    }
}
