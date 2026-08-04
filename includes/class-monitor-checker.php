<?php
if (!defined('ABSPATH')) {
    exit;
}

class SUM_Monitor_Checker {
    private SUM_Database $database;
    private SUM_Incidents $incidents;
    private SUM_Notifications $notifications;
    private SUM_Alerts $alerts;
    private SUM_Security $security;
    private SUM_HTTP_Checker $http_checker;
    private SUM_Lock_Manager $locks;

    public function __construct(
        SUM_Database $database,
        SUM_Incidents $incidents,
        SUM_Notifications $notifications,
        SUM_Alerts $alerts,
        SUM_Security $security,
        SUM_HTTP_Checker $http_checker,
        SUM_Lock_Manager $locks
    ) {
        $this->database = $database;
        $this->incidents = $incidents;
        $this->notifications = $notifications;
        $this->alerts = $alerts;
        $this->security = $security;
        $this->http_checker = $http_checker;
        $this->locks = $locks;
    }

    public function run_due_checks(int $limit = 10): array {
        $results = [];
        foreach ($this->database->get_due_monitors($limit) as $monitor) {
            $monitor_id = (int) ($monitor['id'] ?? 0);
            try {
                $results[] = $this->check_monitor($monitor_id);
            } catch (Throwable $error) {
                $this->log_failure($monitor_id, $error);
                $results[] = [
                    'success' => false,
                    'monitor_id' => $monitor_id,
                    'error' => $error->getMessage(),
                ];
            }
        }
        return $results;
    }

    public function check_monitor(int $monitor_id): array {
        $monitor = $this->database->get_monitor($monitor_id);
        if (!$monitor) {
            return ['success' => false, 'error' => 'Monitor does not exist.'];
        }
        if ('PAUSED' === strtoupper((string) ($monitor['status'] ?? ''))) {
            return ['success' => false, 'error' => 'Monitor is paused.'];
        }

        $resource = 'monitor_' . $monitor_id;
        $token = $this->locks->acquire($resource, $this->lock_ttl($monitor));
        if (null === $token) {
            return [
                'success' => false,
                'skipped' => true,
                'monitor_id' => $monitor_id,
                'error' => 'A check for this monitor is already in progress.',
            ];
        }

        try {
            return $this->perform_check($monitor);
        } finally {
            $this->locks->release($resource, $token);
        }
    }

    private function perform_check(array $monitor): array {
        $monitor_id = (int) $monitor['id'];
        $type = sanitize_key((string) ($monitor['type'] ?? 'http'));

        if ('tcp' === $type) {
            $result = $this->check_tcp($monitor);
        } elseif ('ping' === $type) {
            $result = $this->check_ping_like($monitor);
        } else {
            $result = $this->http_checker->check($monitor);
        }

        $content = isset($result['content_check']) && is_array($result['content_check'])
            ? $result['content_check']
            : null;
        unset($result['content_check']);
        $result = $this->apply_response_threshold($monitor, $result);

        $this->database->begin_transaction();
        try {
            if (is_array($content) && !$this->database->update_content_info($monitor_id, [
                'status' => (string) ($content['status'] ?? 'UNKNOWN'),
                'message' => (string) ($content['message'] ?? ''),
            ])) {
                throw new RuntimeException($this->database_error('save the content-check result'));
            }

            if ($this->database->insert_check($monitor_id, $result) <= 0) {
                throw new RuntimeException($this->database_error('save the check result'));
            }

            $effective_result = $this->apply_failure_confirmation($monitor, $result);
            $transition = $this->incidents->handle_transition($monitor, $effective_result);

            if (!$this->database->update_monitor_status($monitor_id, $effective_result)) {
                throw new RuntimeException($this->database_error('update the monitor status'));
            }

            $this->database->commit_transaction();
        } catch (Throwable $error) {
            $this->database->rollback_transaction();
            throw $error;
        }

        $this->send_transition_notifications($monitor, $effective_result, $transition);

        return [
            'success' => true,
            'monitor_id' => $monitor_id,
            'result' => $result,
            'effective_result' => $effective_result,
            'transition' => $transition,
        ];
    }

    private function send_transition_notifications(array $monitor, array $result, array $transition): void {
        if (!empty($transition['opened'])) {
            if ('CONTENT_ERROR' === strtoupper((string) ($result['status'] ?? ''))) {
                $this->notifications->maybe_send_content_error($monitor, $result);
            } else {
                $this->notifications->maybe_send_down($monitor, $result);
            }
        }
        if (!empty($transition['resolved'])) {
            $this->notifications->maybe_send_recovered($monitor, $result);
        }
        $this->alerts->maybe_send_slow_alert($monitor, $result);
    }

    private function apply_failure_confirmation(array $monitor, array $result): array {
        $status = strtoupper((string) ($result['status'] ?? ''));
        if (!in_array($status, ['DOWN', 'CONTENT_ERROR'], true)) {
            return $result;
        }

        $threshold = max(1, min(3, (int) $this->database->get_setting('failure_threshold', '2')));
        if ($threshold <= 1) {
            $result['failure_confirmation'] = [
                'confirmed' => true,
                'count' => 1,
                'threshold' => 1,
                'message' => 'Failure confirmed.',
            ];
            return $result;
        }

        $count = $this->database->count_consecutive_failures((int) ($monitor['id'] ?? 0));
        if ($count >= $threshold) {
            $result['failure_confirmation'] = [
                'confirmed' => true,
                'count' => $count,
                'threshold' => $threshold,
                'message' => 'Failure confirmed.',
            ];
            return $result;
        }

        $previous_status = strtoupper((string) ($monitor['status'] ?? 'CHECKING'));
        if (!in_array($previous_status, ['UP', 'SLOW', 'CHECKING'], true)) {
            $previous_status = 'CHECKING';
        }

        $pending = $result;
        $pending['pending_status'] = $status;
        $pending['status'] = 'SLOW' === $previous_status ? 'SLOW' : 'CHECKING';
        $pending['error_message'] = sprintf(
            '%1$d/%2$d failed checks - waiting for confirmation. %3$s',
            $count,
            $threshold,
            (string) ($result['error_message'] ?? '')
        );
        $pending['failure_confirmation'] = [
            'confirmed' => false,
            'count' => $count,
            'threshold' => $threshold,
            'message' => sprintf('%1$d/%2$d failed checks - waiting for confirmation', $count, $threshold),
        ];
        return $pending;
    }

    private function check_tcp(array $monitor): array {
        $parts = $this->parse_tcp_target((string) ($monitor['url'] ?? ''));
        if (!$parts) {
            return $this->down_result(null, null, 'Invalid TCP format. Use tcp://example.com:443 or example.com:443.');
        }

        [$host, $port] = $parts;
        $block_reason = $this->security->blocked_host_reason($host);
        if ($block_reason) {
            return $this->down_result(null, null, $block_reason);
        }

        return $this->socket_result($host, $port, max(1, min(60, (int) ($monitor['timeout_seconds'] ?? 10))), 'Could not connect to the port.');
    }

    private function check_ping_like(array $monitor): array {
        $host = $this->security->extract_host((string) ($monitor['url'] ?? ''));
        if (!$host) {
            return $this->down_result(null, null, 'Invalid host.');
        }
        $block_reason = $this->security->blocked_host_reason($host);
        if ($block_reason) {
            return $this->down_result(null, null, $block_reason);
        }

        $scheme = wp_parse_url((string) ($monitor['url'] ?? ''), PHP_URL_SCHEME);
        $port = 'http' === $scheme ? 80 : 443;
        return $this->socket_result($host, $port, max(1, min(30, (int) ($monitor['timeout_seconds'] ?? 10))), 'Basic host check failed.');
    }

    private function socket_result(string $host, int $port, int $timeout, string $fallback): array {
        $errno = 0;
        $errstr = '';
        $start = microtime(true);
        $connection = @fsockopen($host, $port, $errno, $errstr, $timeout);
        $elapsed = round((microtime(true) - $start) * 1000, 2);

        if (is_resource($connection)) {
            fclose($connection);
            return [
                'status' => 'UP',
                'status_code' => null,
                'response_time' => $elapsed,
                'error_message' => '',
            ];
        }

        return $this->down_result(null, $elapsed, trim($errstr) ?: $fallback);
    }

    private function apply_response_threshold(array $monitor, array $result): array {
        $threshold = (int) ($monitor['response_time_threshold_ms'] ?? 0);
        if ('UP' !== strtoupper((string) ($result['status'] ?? '')) || $threshold <= 0) {
            return $result;
        }
        if (isset($result['response_time']) && (float) $result['response_time'] > $threshold) {
            $result['status'] = 'SLOW';
            $result['error_message'] = sprintf('Response time exceeded the threshold %d ms.', $threshold);
        }
        return $result;
    }

    private function down_result(?int $code, ?float $elapsed, string $message): array {
        return [
            'status' => 'DOWN',
            'status_code' => $code,
            'response_time' => $elapsed,
            'error_message' => $message,
        ];
    }

    private function parse_tcp_target(string $target): ?array {
        $target = preg_replace('#^tcp://#i', '', trim($target));
        if (!is_string($target) || !preg_match('/^([^:\/]+):(\d{1,5})$/', $target, $matches)) {
            return null;
        }
        $port = (int) $matches[2];
        return $port >= 1 && $port <= 65535 ? [(string) $matches[1], $port] : null;
    }

    private function lock_ttl(array $monitor): int {
        $timeout = max(1, min(60, (int) ($monitor['timeout_seconds'] ?? 10)));
        $attempts = SUM_HTTP_Options::sanitize_retry_count($monitor['retry_count'] ?? 1) + 1;
        $delay = SUM_HTTP_Options::sanitize_retry_delay_ms($monitor['retry_delay_ms'] ?? 250) * max(0, $attempts - 1);
        return max(60, min(600, ($timeout * $attempts) + (int) ceil($delay / 1000) + 30));
    }

    private function database_error(string $operation): string {
        $details = trim($this->database->get_last_error());
        return 'Could not ' . $operation . ('' !== $details ? ': ' . $details : '.');
    }

    private function log_failure(int $monitor_id, Throwable $error): void {
        if (function_exists('error_log')) {
            error_log(sprintf('SiteGuard monitor %d check failed: %s', $monitor_id, $error->getMessage()));
        }
    }
}
