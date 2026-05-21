<?php
if (!defined('ABSPATH')) {
    exit;
}

class SUM_Deactivator {
    public static function deactivate(): void {
        foreach ([SUM_Cron::HOOK, SUM_Cron::QUEUED_HOOK] as $hook) {
            $timestamp = wp_next_scheduled($hook);
            while ($timestamp) {
                wp_unschedule_event($timestamp, $hook);
                $timestamp = wp_next_scheduled($hook);
            }
            wp_clear_scheduled_hook($hook);
        }
        flush_rewrite_rules();
    }
}
