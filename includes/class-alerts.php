<?php
if (!defined('ABSPATH')) {
    exit;
}

class SUM_Alerts {
    private SUM_Database $database;

    public function __construct(SUM_Database $database) {
        $this->database = $database;
    }

    public function recipients(array $monitor): array {
        $recipients = [];
        if (!empty($monitor['notification_email']) && is_email($monitor['notification_email'])) {
            $recipients[] = sanitize_email($monitor['notification_email']);
        }
        $use_default = $this->database->get_setting('use_default_recipients', '1') === '1';
        if ($use_default || empty($recipients)) {
            $default = (string) $this->database->get_setting('default_email', get_option('admin_email'));
            if (is_email($default)) {
                $recipients[] = sanitize_email($default);
            }
        }
        $additional = (string) $this->database->get_setting('additional_recipients', '');
        foreach (preg_split('/[,;\s]+/', $additional) ?: [] as $email) {
            $email = trim($email);
            if ($email && is_email($email)) {
                $recipients[] = sanitize_email($email);
            }
        }
        return array_values(array_unique($recipients));
    }

    public function recipient(array $monitor): string {
        $recipients = $this->recipients($monitor);
        return $recipients ? implode(',', $recipients) : (string) get_option('admin_email');
    }

    public function should_send_monitor_alert(array $monitor): bool {
        if ($this->database->get_setting('notifications_global', '1') !== '1') {
            return false;
        }
        return !empty($monitor['notifications_enabled']);
    }

    public function send(array $monitor, string $type, string $level, string $subject, string $message, int $dedupe_hours = 24, ?int $threshold = null): bool {
        if (!$this->should_send_monitor_alert($monitor)) {
            return false;
        }
        $monitor_id = (int) ($monitor['id'] ?? 0);
        $type = sanitize_key($type);
        $level = sanitize_key($level);
        if ($monitor_id <= 0) {
            return false;
        }
        if ($this->database->alert_recently_sent($monitor_id, $type, $level, $dedupe_hours)) {
            return false;
        }
        $to = $this->recipient($monitor);
        $sent = wp_mail($to, $subject, $message, SUM_Mail_Settings::headers($this->database, 'text/plain'));
        if ($sent) {
            $this->database->insert_alert($monitor_id, $type, $level, $message, $to, $threshold);
        }
        return (bool) $sent;
    }


    public function cleanup_old_alerts(): int {
        return $this->database->cleanup_old_alerts();
    }

    public function thresholds(string $kind): array {
        $key = 'ssl' === $kind ? 'ssl_alert_thresholds' : 'domain_alert_thresholds';
        $raw = (string) $this->database->get_setting($key, 'domain' === $kind ? '60,30,14,7,1' : '30,14,7,1');
        $items = array_filter(array_map('absint', preg_split('/[,;\s]+/', $raw) ?: []));
        $items = array_values(array_unique(array_filter($items, static fn($v) => $v >= 1 && $v <= 365)));
        rsort($items);
        return $items ?: ('domain' === $kind ? [60, 30, 14, 7, 1] : [30, 14, 7, 1]);
    }

    public function maybe_send_expiry_alert(array $monitor, string $kind, array $result): void {
        $kind = sanitize_key($kind);
        if ('domain' === $kind && $this->database->get_setting('domain_alerts_enabled', '1') !== '1') {
            return;
        }
        if ('ssl' === $kind && $this->database->get_setting('ssl_alerts_enabled', '1') !== '1') {
            return;
        }
        $status = strtoupper((string) ($result['status'] ?? 'UNKNOWN'));
        $days = isset($result['days_left']) ? (int) $result['days_left'] : null;
        if (null === $days || (!in_array($status, ['WARNING', 'HIGH_WARNING', 'CRITICAL', 'EXPIRED'], true) && $days >= 0)) {
            return;
        }

        $label = 'domain' === $kind ? 'Domain' : 'SSL';
        $date = $result['expires_at'] ?? 'no date';
        if ($days < 0 || 'EXPIRED' === $status) {
            $repeat_days = max(1, min(30, absint($this->database->get_setting('repeat_expired_alerts_days', '3'))));
            $level = 'expired';
            $subject = sprintf('[SiteGuard] %s expired: %s', $label, $monitor['name'] ?? 'Monitor');
            $intro = $label . ' has expired and requires urgent action.';
            $threshold_info = 'expired';
            $alert_type = $kind . '_expired';
            $dedupe_hours = $repeat_days * 24;
        } else {
            $matched = null;
            foreach ($this->thresholds($kind) as $threshold) {
                if ($days <= $threshold) {
                    $matched = $threshold;
                }
            }
            if (null === $matched) {
                return;
            }
            $level = 'threshold_' . $matched;
            $subject = sprintf('[SiteGuard] %s expires in %d days: %s', $label, $days, $monitor['name'] ?? 'Monitor');
            $intro = $label . ' is approaching its expiration date.';
            $threshold_info = $matched . ' days';
            $alert_type = $kind . '_expiring';
            // Effectively send once per threshold; future repeats are still possible after a year if the monitor remains unchanged.
            $dedupe_hours = 24 * 366;
        }

        $message = implode("\n", [
            $intro,
            '',
            'Monitor: ' . ($monitor['name'] ?? ''),
            'URL: ' . ($monitor['url'] ?? ''),
            'Status: ' . $status,
            'Expiration date: ' . $date,
            'Days until expiration: ' . (null === $days ? 'unknown' : (string) $days),
            'Alert threshold: ' . $threshold_info,
            'Alert date: ' . current_time('mysql'),
            '',
            'Message generated automatically by SiteGuard Uptime Monitor.',
        ]);
        $this->send($monitor, $alert_type, $level, $subject, $message, $dedupe_hours, isset($matched) ? (int) $matched : null);
    }


    public function maybe_send_slow_alert(array $monitor, array $result): void {
        if ('SLOW' !== strtoupper((string) ($result['status'] ?? ''))) {
            return;
        }
        $threshold = (int) ($monitor['response_time_threshold_ms'] ?? 0);
        $response = isset($result['response_time']) ? (float) $result['response_time'] : 0.0;
        $subject = sprintf('[SiteGuard] SLOW: %s', $monitor['name'] ?? 'Monitor');
        $message = implode("\n", [
            'Response time exceeded the configured threshold.',
            '',
            'Monitor: ' . ($monitor['name'] ?? ''),
            'URL: ' . ($monitor['url'] ?? ''),
            'Response time: ' . $response . ' ms',
            'Threshold: ' . $threshold . ' ms',
            'Date: ' . current_time('mysql'),
            '',
            'Message generated automatically by SiteGuard Uptime Monitor.',
        ]);
        $this->send($monitor, 'response_slow', 'threshold_' . $threshold, $subject, $message, 6);
    }
}
