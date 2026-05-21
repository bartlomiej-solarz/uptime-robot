<?php
if (!defined('ABSPATH')) {
    exit;
}

class SUM_Activator {
    public static function activate(): void {
        $database = new SUM_Database();
        $database->create_tables();
        $database->ensure_default_options();
        if (class_exists('SUM_Roles')) { SUM_Roles::register_roles(); }
        update_option('sum_db_version', SUM_DB_VERSION, false);

        add_filter('cron_schedules', function (array $schedules): array {
            $schedules['sum_every_minute'] = [
                'interval' => 60,
                'display' => __('Every minute - SiteGuard Uptime Monitor', 'siteguard-uptime-monitor'),
            ];
            return $schedules;
        });

        if (!wp_next_scheduled(SUM_Cron::HOOK)) {
            wp_schedule_event(time() + 60, 'sum_every_minute', SUM_Cron::HOOK);
        }
    }
}
