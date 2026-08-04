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
$wpdb->query($wpdb->prepare(
    "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
    $wpdb->esc_like('sum_lock_') . '%'
)); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

foreach (['sum_run_monitor_checks', 'sum_run_monitor_checks_queued'] as $hook) {
    wp_clear_scheduled_hook($hook);
}
