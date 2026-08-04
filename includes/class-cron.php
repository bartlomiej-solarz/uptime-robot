<?php
if (!defined('ABSPATH')) {
    exit;
}

class SUM_Cron {
    public const HOOK = 'sum_run_monitor_checks';
    public const QUEUED_HOOK = 'sum_run_monitor_checks_queued';
    public const SCHEDULE = 'sum_every_five_minutes';
    private const BATCH_SIZE = 5;

    private SUM_Monitor_Checker $checker;
    private SUM_Domain_Checker $domain_checker;
    private SUM_SSL_Checker $ssl_checker;
    private SUM_Alerts $alerts;
    private SUM_Reports $reports;
    private SUM_Database $database;
    private SUM_Lock_Manager $locks;

    public function __construct(
        SUM_Monitor_Checker $checker,
        SUM_Domain_Checker $domain_checker,
        SUM_SSL_Checker $ssl_checker,
        SUM_Alerts $alerts,
        SUM_Reports $reports,
        SUM_Database $database,
        SUM_Lock_Manager $locks
    ) {
        $this->checker = $checker;
        $this->domain_checker = $domain_checker;
        $this->ssl_checker = $ssl_checker;
        $this->alerts = $alerts;
        $this->reports = $reports;
        $this->database = $database;
        $this->locks = $locks;
    }

    public function register(): void {
        add_filter('cron_schedules', [$this, 'schedules']);
        add_action(self::HOOK, [$this, 'run']);
        add_action(self::QUEUED_HOOK, [$this, 'run']);
        add_action('init', [$this, 'ensure_scheduled']);
    }

    public function schedules(array $schedules): array {
        $schedules[self::SCHEDULE] = [
            'interval' => 5 * MINUTE_IN_SECONDS,
            'display' => __('Every five minutes - SiteGuard Uptime Monitor', 'siteguard-uptime-monitor'),
        ];
        return $schedules;
    }

    public function ensure_scheduled(): void {
        $event = wp_get_scheduled_event(self::HOOK);
        if ($event && isset($event->schedule) && self::SCHEDULE !== $event->schedule) {
            wp_clear_scheduled_hook(self::HOOK);
            $event = false;
        }

        if (!$event && !wp_next_scheduled(self::HOOK)) {
            wp_schedule_event(time() + MINUTE_IN_SECONDS, self::SCHEDULE, self::HOOK);
        }
    }

    public static function schedule_soon(int $delay_seconds = 10): void {
        $delay_seconds = max(1, min(300, $delay_seconds));
        if (!wp_next_scheduled(self::QUEUED_HOOK)) {
            wp_schedule_single_event(time() + $delay_seconds, self::QUEUED_HOOK);
        }
    }

    public function run(): array {
        $lock = $this->locks->acquire('cron_runner', 1800);
        if (null === $lock) {
            return [
                'success' => true,
                'skipped' => true,
                'message' => 'Another SiteGuard cron process is already running.',
            ];
        }

        $started_at = microtime(true);
        try {
            $uptime = $this->checker->run_due_checks(self::BATCH_SIZE);
            $domains = $this->domain_checker->run_due_checks(3);
            $ssl = $this->ssl_checker->run_due_checks(3);
            $cleanup = $this->run_cleanup_if_due();
            $monthly_reports = $this->reports->maybe_send_scheduled_monthly_report();

            if (count($uptime) >= self::BATCH_SIZE || count($domains) >= 3 || count($ssl) >= 3) {
                self::schedule_soon(20);
            }

            return [
                'success' => true,
                'skipped' => false,
                'checked_monitors' => count($uptime),
                'checked_domains' => count($domains),
                'checked_ssl' => count($ssl),
                'duration_ms' => round((microtime(true) - $started_at) * 1000, 2),
                'cleanup' => $cleanup,
                'monthly_reports' => $monthly_reports,
                'results' => [
                    'uptime' => $uptime,
                    'domains' => $domains,
                    'ssl' => $ssl,
                ],
            ];
        } finally {
            $this->locks->release('cron_runner', $lock);
        }
    }
    private function run_cleanup_if_due(): array {
        $last_cleanup = (int) $this->database->get_setting('last_cleanup_timestamp', '0');
        if ($last_cleanup > 0 && (time() - $last_cleanup) < DAY_IN_SECONDS) {
            return ['skipped' => true];
        }

        $result = [
            'skipped' => false,
            'checks' => $this->database->cleanup_old_checks(),
            'alerts' => $this->alerts->cleanup_old_alerts(),
        ];
        $this->database->set_setting('last_cleanup_timestamp', (string) time());
        return $result;
    }

}
