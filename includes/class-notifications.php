<?php
if (!defined('ABSPATH')) {
    exit;
}

class SUM_Notifications {
    private SUM_Database $database;
    private SUM_Alerts $alerts;

    public function __construct(SUM_Database $database, SUM_Alerts $alerts) {
        $this->database = $database;
        $this->alerts = $alerts;
    }

    public function maybe_send_down(array $monitor, array $result): void {
        $subject = sprintf('[SiteGuard] DOWN: %s', $monitor['name']);
        $body = $this->build_body('Monitor failure detected.', $monitor, $result);
        $this->alerts->send($monitor, 'uptime_down', 'down', $subject, $body, 1);
    }

    public function maybe_send_content_error(array $monitor, array $result): void {
        $subject = sprintf('[SiteGuard] CONTENT ERROR: %s', $monitor['name']);
        $body = $this->build_body('Monitor content error detected.', $monitor, $result);
        $this->alerts->send($monitor, 'content_error', 'content_error', $subject, $body, 1);
    }

    public function maybe_send_recovered(array $monitor, array $result): void {
        $subject = sprintf('[SiteGuard] UP: %s is back online', $monitor['name']);
        $body = $this->build_body('Monitor is back online.', $monitor, $result);
        $this->alerts->send($monitor, 'uptime_recovered', 'up', $subject, $body, 1);
    }

    private function build_body(string $intro, array $monitor, array $result): string {
        $lines = [
            $intro,
            '',
            'Name: ' . ($monitor['name'] ?? ''),
            'URL: ' . ($monitor['url'] ?? ''),
            'Status: ' . ($result['status'] ?? ''),
            'HTTP code: ' . ($result['status_code'] ?? 'none'),
            'Response time: ' . (isset($result['response_time']) ? $result['response_time'] . ' ms' : 'none'),
            'Date: ' . current_time('mysql'),
        ];
        if (!empty($result['error_message'])) {
            $lines[] = 'Error: ' . $result['error_message'];
        }
        $lines[] = '';
        $lines[] = 'Message generated automatically by SiteGuard Uptime Monitor.';
        return implode("\n", $lines);
    }
}
