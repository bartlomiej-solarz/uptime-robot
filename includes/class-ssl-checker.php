<?php
if (!defined('ABSPATH')) {
    exit;
}

class SUM_SSL_Checker {
    private SUM_Database $database;
    private SUM_Security $security;
    private SUM_Alerts $alerts;
    private SUM_Lock_Manager $locks;

    public function __construct(SUM_Database $database, SUM_Security $security, SUM_Alerts $alerts, SUM_Lock_Manager $locks) {
        $this->database = $database;
        $this->security = $security;
        $this->alerts = $alerts;
        $this->locks = $locks;
    }

    public function run_due_checks(int $limit = 3): array {
        $results = [];
        foreach ($this->database->get_due_ssl_monitors($limit) as $monitor) {
            $results[] = $this->check_monitor((int) $monitor['id'], false);
        }
        return $results;
    }

    public function check_monitor(int $monitor_id, bool $force = true): array {
        $monitor = $this->database->get_monitor($monitor_id);
        if (!$monitor) {
            return ['success' => false, 'error' => 'Monitor does not exist.'];
        }
        $frequency = max(6, min(168, absint($this->database->get_setting('ssl_check_frequency_hours', '24'))));
        if (!$force && !empty($monitor['ssl_last_checked_at']) && strtotime((string) $monitor['ssl_last_checked_at']) > current_time('timestamp') - ($frequency * HOUR_IN_SECONDS)) {
            return ['success' => true, 'skipped' => true, 'monitor_id' => $monitor_id];
        }

        $resource = 'ssl_' . $monitor_id;
        $token = $this->locks->acquire($resource, 90);
        if (null === $token) {
            return ['success' => true, 'skipped' => true, 'monitor_id' => $monitor_id, 'message' => 'SSL check already in progress.'];
        }

        try {
            $result = $this->check_ssl_for_monitor($monitor);
            if (!$this->database->update_ssl_info($monitor_id, $result)) {
                return ['success' => false, 'monitor_id' => $monitor_id, 'error' => 'Could not save the SSL-check result.'];
            }
            $updated = $this->database->get_monitor($monitor_id) ?: $monitor;
            $this->alerts->maybe_send_expiry_alert($updated, 'ssl', $result);
            return ['success' => true, 'monitor_id' => $monitor_id, 'result' => $result];
        } finally {
            $this->locks->release($resource, $token);
        }
    }

    private function check_ssl_for_monitor(array $monitor): array {
        $url = (string) ($monitor['url'] ?? '');
        $scheme = wp_parse_url($url, PHP_URL_SCHEME);
        if ('https' !== $scheme) {
            return $this->unknown('The monitor does not use an HTTPS URL.');
        }
        $host = $this->security->extract_host($url);
        if (!$host) {
            return $this->unknown('Could not read the host from the URL.');
        }
        $block = $this->security->blocked_host_reason($host);
        if ($block) {
            return $this->unknown($block);
        }
        $port = (int) (wp_parse_url($url, PHP_URL_PORT) ?: 443);
        $context = stream_context_create([
            'ssl' => [
                'capture_peer_cert' => true,
                'verify_peer' => true,
                'verify_peer_name' => true,
                'SNI_enabled' => true,
                'peer_name' => $host,
            ],
        ]);
        $errno = 0;
        $errstr = '';
        $client = @stream_socket_client('ssl://' . $host . ':' . $port, $errno, $errstr, 12, STREAM_CLIENT_CONNECT, $context);
        if (!$client) {
            return $this->unknown(trim($errstr) ?: 'Could not connect to the SSL server.');
        }
        $params = stream_context_get_params($client);
        fclose($client);
        if (empty($params['options']['ssl']['peer_certificate'])) {
            return $this->unknown('The server did not return an SSL certificate.');
        }
        $cert = openssl_x509_parse($params['options']['ssl']['peer_certificate']);
        if (!is_array($cert) || empty($cert['validTo_time_t'])) {
            return $this->unknown('Could not read the certificate expiration date.');
        }
        $expires_ts = (int) $cert['validTo_time_t'];
        $days_left = (int) floor(($expires_ts - current_time('timestamp')) / DAY_IN_SECONDS);
        return [
            'expires_at' => gmdate('Y-m-d H:i:s', $expires_ts),
            'days_left' => $days_left,
            'status' => $this->database->expiry_status_from_days_for_kind('ssl', $days_left),
            'issuer' => $this->name_to_string($cert['issuer'] ?? []),
            'subject' => $this->name_to_string($cert['subject'] ?? []),
            'error_message' => '',
        ];
    }

    private function name_to_string($value): string {
        if (!is_array($value)) {
            return sanitize_text_field((string) $value);
        }
        $parts = [];
        foreach ($value as $key => $item) {
            if (is_array($item)) {
                $item = implode(', ', array_map('strval', $item));
            }
            $parts[] = sanitize_text_field((string) $key) . '=' . sanitize_text_field((string) $item);
        }
        return implode(', ', $parts);
    }

    private function unknown(string $message): array {
        return [
            'expires_at' => null,
            'days_left' => null,
            'status' => 'UNKNOWN',
            'issuer' => '',
            'subject' => '',
            'error_message' => $message,
        ];
    }
}
