<?php
if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

global $wpdb;
$tables = [
    $wpdb->prefix . 'uptime_alerts_log',
    $wpdb->prefix . 'uptime_incident_updates',
    $wpdb->prefix . 'uptime_incidents',
    $wpdb->prefix . 'uptime_checks',
    $wpdb->prefix . 'uptime_group_monitors',
    $wpdb->prefix . 'uptime_reports',
    $wpdb->prefix . 'uptime_report_send_logs',
    $wpdb->prefix . 'uptime_audit_log',
    $wpdb->prefix . 'uptime_groups',
    $wpdb->prefix . 'uptime_monitors',
    $wpdb->prefix . 'uptime_settings',
];

foreach ($tables as $table) {
    $wpdb->query("DROP TABLE IF EXISTS {$table}"); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
}

delete_option('sum_db_version');

foreach (['sum_run_monitor_checks', 'sum_run_monitor_checks_queued'] as $hook) {
    $timestamp = wp_next_scheduled($hook);
    while ($timestamp) {
        wp_unschedule_event($timestamp, $hook);
        $timestamp = wp_next_scheduled($hook);
    }
}
