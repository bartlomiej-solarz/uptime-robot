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
    public function __construct(SUM_Database $database, SUM_Incidents $incidents, SUM_Notifications $notifications, SUM_Alerts $alerts) {
        $this->database = $database;
        $this->incidents = $incidents;
        $this->notifications = $notifications;
        $this->alerts = $alerts;
        $this->security = new SUM_Security();
    }

    public function run_due_checks(): array {
        $results = [];
        $monitors = $this->database->get_due_monitors();
        foreach ($monitors as $monitor) {
            $results[] = $this->check_monitor((int) $monitor['id']);
        }
        $this->database->cleanup_old_checks();
        return $results;
    }

    public function check_monitor(int $monitor_id): array {
        $monitor = $this->database->get_monitor($monitor_id);
        if (!$monitor) {
            return ['success' => false, 'error' => 'Monitor does not exist.'];
        }
        if ('PAUSED' === strtoupper((string) $monitor['status'])) {
            return ['success' => false, 'error' => 'Monitor is paused.'];
        }

        $type = sanitize_key((string) $monitor['type']);
        if ('tcp' === $type) {
            $result = $this->check_tcp($monitor);
        } elseif ('ping' === $type) {
            $result = $this->check_ping_like($monitor);
        } else {
            $result = $this->check_http($monitor);
        }

        $result = $this->apply_response_threshold($monitor, $result);
        $this->database->insert_check($monitor_id, $result);

        $effective_result = $this->apply_failure_confirmation($monitor, $result);
        $transition = $this->incidents->handle_transition($monitor, $effective_result);
        $this->database->update_monitor_status($monitor_id, $effective_result);

        if (!empty($transition['opened'])) {
            if ('CONTENT_ERROR' === strtoupper((string) ($effective_result['status'] ?? ''))) {
                $this->notifications->maybe_send_content_error($monitor, $effective_result);
            } else {
                $this->notifications->maybe_send_down($monitor, $effective_result);
            }
        }
        if (!empty($transition['resolved'])) {
            $this->notifications->maybe_send_recovered($monitor, $effective_result);
        }
        $this->alerts->maybe_send_slow_alert($monitor, $effective_result);

        return [
            'success' => true,
            'monitor_id' => $monitor_id,
            'result' => $result,
            'effective_result' => $effective_result,
            'transition' => $transition,
        ];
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
        if (!in_array($previous_status, ['UP', 'SLOW', 'CHECKING', 'PAUSED'], true)) {
            $previous_status = 'CHECKING';
        }
        $pending = $result;
        $pending['pending_status'] = $status;
        $pending['status'] = 'PAUSED' === $previous_status ? 'PAUSED' : ('SLOW' === $previous_status ? 'SLOW' : 'CHECKING');
        $pending['error_message'] = sprintf('%1$d/%2$d failed checks - waiting for confirmation. %3$s', $count, $threshold, (string) ($result['error_message'] ?? ''));
        $pending['failure_confirmation'] = [
            'confirmed' => false,
            'count' => $count,
            'threshold' => $threshold,
            'message' => sprintf('%1$d/%2$d failed checks - waiting for confirmation', $count, $threshold),
        ];
        return $pending;
    }

    private function check_http(array $monitor): array {
        $url = (string) $monitor['url'];
        $block_reason = $this->security->blocked_url_reason($url);
        if ($block_reason) {
            return $this->down_result(null, null, $block_reason);
        }

        $timeout = max(1, min(60, (int) $monitor['timeout_seconds']));
        $accepted_codes = SUM_HTTP_Options::sanitize_status_codes($monitor['accepted_status_codes'] ?? SUM_HTTP_Options::DEFAULT_STATUS_CODES);
        $retry_count = SUM_HTTP_Options::sanitize_retry_count($monitor['retry_count'] ?? 1);
        $retry_delay_ms = SUM_HTTP_Options::sanitize_retry_delay_ms($monitor['retry_delay_ms'] ?? 250);
        $last_error = null;
        $last_elapsed = null;

        for ($attempt_number = 0; $attempt_number <= $retry_count; $attempt_number++) {
            $browser_like = $attempt_number > 0 || $this->has_content_check($monitor);
            $attempt = $this->request_http($monitor, $timeout, $browser_like);
            $last_elapsed = $attempt['elapsed'];

            if (!is_wp_error($attempt['response'])) {
                $code = (int) wp_remote_retrieve_response_code($attempt['response']);
                if (SUM_HTTP_Options::is_status_accepted($code, $accepted_codes)) {
                    return $this->up_or_content_result($monitor, $attempt['response'], $attempt['elapsed']);
                }

                $last_error = 'Invalid HTTP response code: ' . $code . ' (accepted: ' . $accepted_codes . ')';
                if (!$this->should_retry_as_browser($code) && $attempt_number >= $retry_count) {
                    return $this->down_result($code, $attempt['elapsed'], $last_error);
                }
            } else {
                $last_error = $attempt['response']->get_error_message();
            }

            if ($attempt_number < $retry_count && $retry_delay_ms > 0) {
                usleep($retry_delay_ms * 1000);
            }
        }

        return $this->down_result(null, $last_elapsed, $last_error ?: 'No HTTP response.');
    }

    private function request_http(array $monitor, int $timeout, bool $browser_like): array {
        $headers = [
            'Accept' => 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
            'Accept-Language' => 'en-US,en;q=0.9,*;q=0.8',
            'Cache-Control' => 'no-cache',
        ];

        $user_agent = $browser_like
            ? 'Mozilla/5.0 (compatible; SiteGuard Uptime Monitor/' . SUM_VERSION . '; +' . home_url('/') . ')'
            : 'SiteGuard Uptime Monitor/' . SUM_VERSION . '; ' . home_url('/');

        $start = microtime(true);
        $response = wp_remote_request((string) $monitor['url'], [
            // Keyword checks need the response body. HEAD responses do not include
            // page content, so content monitors always use GET even if the
            // monitor's plain uptime method is configured as HEAD.
            'method' => $this->has_content_check($monitor) ? 'GET' : SUM_HTTP_Options::sanitize_method($monitor['http_method'] ?? 'GET'),
            'timeout' => $timeout,
            'redirection' => !empty($monitor['follow_redirects']) ? 5 : 0,
            'reject_unsafe_urls' => true,
            'httpversion' => '1.1',
            'user-agent' => $user_agent,
            'headers' => $headers,
            'decompress' => true,
        ]);
        $elapsed = round((microtime(true) - $start) * 1000, 2);

        return [
            'response' => $response,
            'elapsed' => $elapsed,
        ];
    }

    private function should_retry_as_browser(int $code): bool {
        return in_array($code, [403, 405, 406, 415, 429], true);
    }

    private function has_content_check(array $monitor): bool {
        return !empty($monitor['content_check_enabled'])
            || '' !== trim((string) ($monitor['required_keyword'] ?? ''))
            || '' !== trim((string) ($monitor['forbidden_keyword'] ?? ''));
    }

    private function is_failed_attempt($response): bool {
        return is_wp_error($response);
    }

    private function up_or_content_result(array $monitor, $response, float $elapsed): array {
        $code = (int) wp_remote_retrieve_response_code($response);
        $body = (string) wp_remote_retrieve_body($response);
        $content = class_exists('SUM_Content_Checker') ? SUM_Content_Checker::evaluate($monitor, $body) : ['status' => 'OK', 'message' => ''];
        $status = 'CONTENT_ERROR' === ($content['status'] ?? '') ? 'CONTENT_ERROR' : 'UP';
        $message = 'CONTENT_ERROR' === $status ? (string) ($content['message'] ?? 'Content check failed') : '';
        $this->database->update_content_info((int) $monitor['id'], ['status' => $content['status'] ?? 'OK', 'message' => $message]);

        return [
            'status' => $status,
            'status_code' => $code,
            'response_time' => $elapsed,
            'error_message' => $message,
        ];
    }

    private function check_tcp(array $monitor): array {
        $parts = $this->parse_tcp_target((string) $monitor['url']);
        if (!$parts) {
            return $this->down_result(null, null, 'Invalid TCP format. Use tcp://example.com:443 or example.com:443.');
        }
        [$host, $port] = $parts;
        $block_reason = $this->security->blocked_host_reason($host);
        if ($block_reason) {
            return $this->down_result(null, null, $block_reason);
        }
        $timeout = max(1, min(60, (int) $monitor['timeout_seconds']));
        $errno = 0;
        $errstr = '';
        $start = microtime(true);
        $connection = @fsockopen($host, $port, $errno, $errstr, $timeout);
        $elapsed = round((microtime(true) - $start) * 1000, 2);
        if ($connection) {
            fclose($connection);
            return [
                'status' => 'UP',
                'status_code' => null,
                'response_time' => $elapsed,
                'error_message' => '',
            ];
        }
        return $this->down_result(null, $elapsed, trim($errstr) ?: 'Could not connect to the port.');
    }

    private function check_ping_like(array $monitor): array {
        $host = $this->security->extract_host((string) $monitor['url']);
        if (!$host) {
            return $this->down_result(null, null, 'Invalid host.');
        }
        $block_reason = $this->security->blocked_host_reason($host);
        if ($block_reason) {
            return $this->down_result(null, null, $block_reason);
        }

        $port = 443;
        $scheme = wp_parse_url((string) $monitor['url'], PHP_URL_SCHEME);
        if ('http' === $scheme) {
            $port = 80;
        }
        $timeout = max(1, min(30, (int) $monitor['timeout_seconds']));
        $errno = 0;
        $errstr = '';
        $start = microtime(true);
        $connection = @fsockopen($host, $port, $errno, $errstr, $timeout);
        $elapsed = round((microtime(true) - $start) * 1000, 2);
        if ($connection) {
            fclose($connection);
            return [
                'status' => 'UP',
                'status_code' => null,
                'response_time' => $elapsed,
                'error_message' => '',
            ];
        }
        return $this->down_result(null, $elapsed, 'Basic host check failed: ' . ($errstr ?: 'no response'));
    }

    private function apply_response_threshold(array $monitor, array $result): array {
        if ('UP' !== strtoupper((string) ($result['status'] ?? '')) || empty($monitor['response_time_threshold_ms'])) {
            return $result;
        }
        if (isset($result['response_time']) && (float) $result['response_time'] > (int) $monitor['response_time_threshold_ms']) {
            $result['status'] = 'SLOW';
            $result['error_message'] = 'Response time exceeded the threshold ' . (int) $monitor['response_time_threshold_ms'] . ' ms.';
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
        $target = trim($target);
        if (0 === strpos($target, 'tcp://')) {
            $target = substr($target, 6);
        }
        if (preg_match('/^([^:\/]+):(\d{1,5})$/', $target, $matches)) {
            $port = (int) $matches[2];
            if ($port > 0 && $port <= 65535) {
                return [$matches[1], $port];
            }
        }
        return null;
    }
}
