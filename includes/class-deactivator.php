<?php
if (!defined('ABSPATH')) {
    exit;
}

class SUM_Deactivator {
    public static function deactivate(): void {
        wp_clear_scheduled_hook(SUM_Cron::HOOK);
        wp_clear_scheduled_hook(SUM_Cron::QUEUED_HOOK);
    }
}
