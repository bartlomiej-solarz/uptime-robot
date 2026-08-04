<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Performs one HTTP/HTTPS monitor check without writing to the database.
 */
class SUM_HTTP_Checker {
    public const MAX_CONTENT_BYTES = 5242880; // 5 MiB.
    public const MAX_UPTIME_BODY_BYTES = 65536; // 64 KiB for plain GET checks.

    private SUM_Security $security;

    public function __construct(SUM_Security $security) {
        $this->security = $security;
    }

    public function check(array $monitor): array {
        $url = (string) ($monitor['url'] ?? '');
        $block_reason = $this->security->blocked_url_reason($url);
        if ($block_reason) {
            return $this->down_result(null, null, $block_reason);
        }

        $accepted_codes = SUM_HTTP_Options::sanitize_status_codes($monitor['accepted_status_codes'] ?? SUM_HTTP_Options::DEFAULT_STATUS_CODES);
        $retry_count = SUM_HTTP_Options::sanitize_retry_count($monitor['retry_count'] ?? 1);
        $retry_delay_ms = SUM_HTTP_Options::sanitize_retry_delay_ms($monitor['retry_delay_ms'] ?? 250);
        $last_error = 'No HTTP response.';
        $last_elapsed = null;
        $last_code = null;

        for ($attempt = 0; $attempt <= $retry_count; $attempt++) {
            $request = $this->request($monitor, $attempt > 0 || self::has_content_check($monitor));
            $response = $request['response'];
            $last_elapsed = $request['elapsed'];

            if (is_wp_error($response)) {
                $last_error = $response->get_error_message();
            } else {
                $last_code = (int) wp_remote_retrieve_response_code($response);
                if (SUM_HTTP_Options::is_status_accepted($last_code, $accepted_codes)) {
                    return $this->successful_result($monitor, $response, $last_elapsed);
                }
                $last_error = sprintf('Invalid HTTP response code: %d (accepted: %s)', $last_code, $accepted_codes);
            }

            if ($attempt < $retry_count && $retry_delay_ms > 0) {
                usleep($retry_delay_ms * 1000);
            }
        }

        return $this->down_result($last_code, $last_elapsed, $last_error);
    }

    public static function request_args(array $monitor, bool $browser_like): array {
        $content_check = self::has_content_check($monitor);
        $method = $content_check ? 'GET' : SUM_HTTP_Options::sanitize_method($monitor['http_method'] ?? 'GET');
        $limit = $content_check ? self::MAX_CONTENT_BYTES : self::MAX_UPTIME_BODY_BYTES;
        $timeout = max(1, min(60, (int) ($monitor['timeout_seconds'] ?? 10)));

        $user_agent = $browser_like
            ? 'Mozilla/5.0 (compatible; SiteGuard Uptime Monitor/' . SUM_VERSION . '; +' . home_url('/') . ')'
            : 'SiteGuard Uptime Monitor/' . SUM_VERSION . '; ' . home_url('/');

        return [
            'method' => $method,
            'timeout' => $timeout,
            'redirection' => !empty($monitor['follow_redirects']) ? 5 : 0,
            'reject_unsafe_urls' => true,
            'httpversion' => '1.1',
            'user-agent' => $user_agent,
            'headers' => [
                'Accept' => 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
                'Accept-Language' => 'pl-PL,pl;q=0.9,en;q=0.8,*;q=0.7',
                'Cache-Control' => 'no-cache',
            ],
            'decompress' => true,
            'limit_response_size' => $limit,
        ];
    }

    public static function has_content_check(array $monitor): bool {
        return !empty($monitor['content_check_enabled'])
            || '' !== trim((string) ($monitor['required_keyword'] ?? ''))
            || '' !== trim((string) ($monitor['forbidden_keyword'] ?? ''));
    }

    private function request(array $monitor, bool $browser_like): array {
        $start = microtime(true);
        $response = wp_remote_request((string) $monitor['url'], self::request_args($monitor, $browser_like));

        return [
            'response' => $response,
            'elapsed' => round((microtime(true) - $start) * 1000, 2),
        ];
    }

    private function successful_result(array $monitor, $response, float $elapsed): array {
        $code = (int) wp_remote_retrieve_response_code($response);
        $content = ['status' => 'OK', 'message' => ''];

        if (self::has_content_check($monitor)) {
            $body = (string) wp_remote_retrieve_body($response);
            $content_type = (string) wp_remote_retrieve_header($response, 'content-type');
            $content = SUM_Content_Checker::evaluate(
                $monitor,
                $body,
                $content_type,
                strlen($body) >= self::MAX_CONTENT_BYTES
            );
        }

        $status = 'CONTENT_ERROR' === strtoupper((string) ($content['status'] ?? '')) ? 'CONTENT_ERROR' : 'UP';
        return [
            'status' => $status,
            'status_code' => $code,
            'response_time' => $elapsed,
            'error_message' => 'CONTENT_ERROR' === $status ? (string) ($content['message'] ?? 'Content check failed.') : '',
            'content_check' => $content,
        ];
    }

    private function down_result(?int $code, ?float $elapsed, string $message): array {
        return [
            'status' => 'DOWN',
            'status_code' => $code,
            'response_time' => $elapsed,
            'error_message' => $message,
        ];
    }
}
