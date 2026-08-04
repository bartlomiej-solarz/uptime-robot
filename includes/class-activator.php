<?php
if (!defined('ABSPATH')) {
    exit;
}

class SUM_Activator {
    public static function activate(): void {
        $database = new SUM_Database();
        $database->create_tables();
        $database->ensure_default_options();
        SUM_Roles::register_roles();
        update_option('sum_db_version', SUM_DB_VERSION, false);

        add_filter('cron_schedules', static function (array $schedules): array {
            $schedules[SUM_Cron::SCHEDULE] = [
                'interval' => 5 * MINUTE_IN_SECONDS,
                'display' => __('Every five minutes - SiteGuard Uptime Monitor', 'siteguard-uptime-monitor'),
            ];
            return $schedules;
        });

        wp_clear_scheduled_hook(SUM_Cron::HOOK);
        if (!wp_next_scheduled(SUM_Cron::HOOK)) {
            wp_schedule_event(time() + MINUTE_IN_SECONDS, SUM_Cron::SCHEDULE, SUM_Cron::HOOK);
        }
    }
}
