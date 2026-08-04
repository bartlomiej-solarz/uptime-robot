<?php
if (!defined('ABSPATH')) {
    exit;
}

class SUM_Plugin {
    public function run(): void {
        SUM_Roles::register_roles();

        $database = new SUM_Database();
        $this->upgrade_database($database);

        $alerts = new SUM_Alerts($database);
        $notifications = new SUM_Notifications($database, $alerts);
        $incidents = new SUM_Incidents($database);
        $security = new SUM_Security();
        $locks = new SUM_Lock_Manager();
        $http_checker = new SUM_HTTP_Checker($security);
        $domain_checker = new SUM_Domain_Checker($database, $security, $alerts, $locks);
        $ssl_checker = new SUM_SSL_Checker($database, $security, $alerts, $locks);
        $checker = new SUM_Monitor_Checker($database, $incidents, $notifications, $alerts, $security, $http_checker, $locks);
        $reports = new SUM_Reports($database);
        $cron = new SUM_Cron(
            $checker,
            $domain_checker,
            $ssl_checker,
            $alerts,
            $reports,
            $database,
            $locks
        );

        $cron->register();
        (new SUM_REST_API(
            $database,
            $checker,
            $domain_checker,
            $ssl_checker,
            $reports,
            new SUM_Incident_Updates($database),
            new SUM_Export($database),
            $cron
        ))->register();
        (new SUM_Admin_Menu())->register();
    }

    private function upgrade_database(SUM_Database $database): void {
        if ((string) get_option('sum_db_version', '') === SUM_DB_VERSION) {
            return;
        }

        global $wpdb;
        $database->create_tables();
        $wpdb->query("UPDATE {$database->table('monitors')} SET interval_minutes = 5 WHERE interval_minutes < 5");
        $wpdb->query("DROP TABLE IF EXISTS {$wpdb->prefix}uptime_group_monitors");

        $legacy_keys = [
            'external_cron_last_run',
            'group_relation_migrated_to_group_id',
            'report_send_log_json',
            'report_send_logs_migrated',
            'report_schedule_enabled',
            'report_schedule_emails',
            'report_schedule_day',
            'report_schedule_time',
            'report_schedule_monitor_ids',
            'report_schedule_group_ids',
            'report_schedule_last_period',
            'report_schedule_last_sent_at',
        ];
        $placeholders = implode(',', array_fill(0, count($legacy_keys), '%s'));
        $wpdb->query($wpdb->prepare(
            "DELETE FROM {$database->table('settings')} WHERE setting_key IN ({$placeholders})",
            ...$legacy_keys
        ));

        $database->ensure_default_options();
        update_option('sum_db_version', SUM_DB_VERSION, false);
    }
}
