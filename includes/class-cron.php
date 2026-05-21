<?php
if (!defined('ABSPATH')) {
    exit;
}

class SUM_Cron {
    public const HOOK = 'sum_run_monitor_checks';
    public const QUEUED_HOOK = 'sum_run_monitor_checks_queued';
    private SUM_Monitor_Checker $checker;
    private SUM_Domain_Checker $domain_checker;
    private SUM_SSL_Checker $ssl_checker;
    private SUM_Alerts $alerts;
    private SUM_Reports $reports;

    public function __construct(SUM_Monitor_Checker $checker, SUM_Domain_Checker $domain_checker, SUM_SSL_Checker $ssl_checker, SUM_Alerts $alerts, SUM_Reports $reports) {
        $this->checker = $checker;
        $this->domain_checker = $domain_checker;
        $this->ssl_checker = $ssl_checker;
        $this->alerts = $alerts;
        $this->reports = $reports;
    }

    public function register(): void {
        add_filter('cron_schedules', [$this, 'schedules']);
        add_action(self::HOOK, [$this, 'run']);
        add_action(self::QUEUED_HOOK, [$this, 'run']);
        add_action('init', [$this, 'ensure_scheduled']);
    }

    public function schedules(array $schedules): array {
        if (!isset($schedules['sum_every_minute'])) {
            $schedules['sum_every_minute'] = [
                'interval' => 60,
                'display' => __('Every minute - SiteGuard Uptime Monitor', 'siteguard-uptime-monitor'),
            ];
        }
        return $schedules;
    }

    public function ensure_scheduled(): void {
        if (!wp_next_scheduled(self::HOOK)) {
            wp_schedule_event(time() + 60, 'sum_every_minute', self::HOOK);
        }
    }

    public function run(): array {
        return [
            'uptime' => $this->checker->run_due_checks(),
            'domains' => $this->domain_checker->run_due_checks(),
            'ssl' => $this->ssl_checker->run_due_checks(),
            'alerts' => $this->alerts->cleanup_old_alerts(),
            'monthly_reports' => $this->reports->maybe_send_scheduled_monthly_report(),
        ];
    }
}
