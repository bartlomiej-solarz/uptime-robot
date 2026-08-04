<?php
if (!defined('ABSPATH')) {
    exit;
}

class SUM_Domain_Checker {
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
        foreach ($this->database->get_due_domain_monitors($limit) as $monitor) {
            $results[] = $this->check_monitor((int) $monitor['id'], false);
        }
        return $results;
    }

    public function check_monitor(int $monitor_id, bool $force = true): array {
        $monitor = $this->database->get_monitor($monitor_id);
        if (!$monitor) {
            return ['success' => false, 'error' => 'Monitor does not exist.'];
        }
        $frequency = max(6, min(168, absint($this->database->get_setting('domain_check_frequency_hours', '24'))));
        if (!$force && !empty($monitor['domain_last_checked_at']) && strtotime((string) $monitor['domain_last_checked_at']) > current_time('timestamp') - ($frequency * HOUR_IN_SECONDS)) {
            return ['success' => true, 'skipped' => true, 'monitor_id' => $monitor_id];
        }

        $resource = 'domain_' . $monitor_id;
        $token = $this->locks->acquire($resource, 180);
        if (null === $token) {
            return ['success' => true, 'skipped' => true, 'monitor_id' => $monitor_id, 'message' => 'Domain check already in progress.'];
        }

        try {
            $result = $this->check_domain_for_monitor($monitor);
            if (!$this->database->update_domain_info($monitor_id, $result)) {
                return ['success' => false, 'monitor_id' => $monitor_id, 'error' => 'Could not save the domain-check result.'];
            }
            $updated = $this->database->get_monitor($monitor_id) ?: $monitor;
            $this->alerts->maybe_send_expiry_alert($updated, 'domain', $result);
            return ['success' => true, 'monitor_id' => $monitor_id, 'result' => $result];
        } finally {
            $this->locks->release($resource, $token);
        }
    }

    private function check_domain_for_monitor(array $monitor): array {
        $host = $this->security->extract_host((string) ($monitor['url'] ?? ''));
        if (!$host) {
            return $this->unknown('', 'Could not read the domain from the URL.');
        }
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return $this->unknown($host, 'IP addresses do not have a domain expiration date.');
        }
        $block = $this->security->blocked_host_reason($host);
        if ($block) {
            return $this->unknown($host, $block);
        }

        $domain = $this->security->registrable_domain_guess($host);
        $expires = $this->rdap_expiry($domain);
        if (!$expires && $domain !== $host) {
            $expires = $this->rdap_expiry($host);
        }
        if (!$expires) {
            $expires = $this->whois_expiry($domain);
        }
        if (!$expires) {
            return $this->unknown($domain, 'Could not retrieve the domain expiration date via RDAP/WHOIS.');
        }

        $timestamp = strtotime($expires);
        if (!$timestamp) {
            return $this->unknown($domain, 'RDAP/WHOIS returned an unreadable expiration date.');
        }
        $expires_at = gmdate('Y-m-d H:i:s', $timestamp);
        $days_left = (int) floor(($timestamp - current_time('timestamp')) / DAY_IN_SECONDS);
        return [
            'domain_name' => $domain,
            'expires_at' => $expires_at,
            'days_left' => $days_left,
            'status' => $this->database->expiry_status_from_days_for_kind('domain', $days_left),
            'error_message' => '',
        ];
    }

    private function rdap_expiry(string $domain): ?string {
        $url = 'https://rdap.org/domain/' . rawurlencode($domain);
        $response = wp_remote_get($url, [
            'timeout' => 12,
            'redirection' => 3,
            'reject_unsafe_urls' => true,
            'user-agent' => 'SiteGuard Uptime Monitor/' . SUM_VERSION,
            'limit_response_size' => 524288,
        ]);
        if (is_wp_error($response)) {
            return null;
        }
        $code = (int) wp_remote_retrieve_response_code($response);
        if ($code < 200 || $code > 299) {
            return null;
        }
        $body = json_decode((string) wp_remote_retrieve_body($response), true);
        if (!is_array($body)) {
            return null;
        }
        foreach (($body['events'] ?? []) as $event) {
            $action = strtolower((string) ($event['eventAction'] ?? ''));
            if (false !== strpos($action, 'expir') && !empty($event['eventDate'])) {
                return (string) $event['eventDate'];
            }
        }
        return null;
    }

    private function whois_expiry(string $domain): ?string {
        $server = $this->whois_server($domain);
        if (!$server) {
            return null;
        }
        $errno = 0;
        $errstr = '';
        $fp = @fsockopen($server, 43, $errno, $errstr, 10);
        if (!$fp) {
            return null;
        }
        stream_set_timeout($fp, 10);
        fwrite($fp, $domain . "\r\n");
        $response = '';
        while (!feof($fp) && strlen($response) < 120000) {
            $response .= fgets($fp, 4096);
        }
        fclose($fp);
        return $this->parse_whois_expiry($response);
    }

    private function whois_server(string $domain): ?string {
        $parts = explode('.', strtolower($domain));
        $tld = end($parts);
        $servers = [
            'com' => 'whois.verisign-grs.com',
            'net' => 'whois.verisign-grs.com',
            'org' => 'whois.pir.org',
            'info' => 'whois.afilias.net',
            'biz' => 'whois.biz',
            'pl' => 'whois.dns.pl',
            'eu' => 'whois.eu',
            'io' => 'whois.nic.io',
            'co' => 'whois.nic.co',
            'dev' => 'whois.nic.google',
            'app' => 'whois.nic.google',
        ];
        return $servers[$tld] ?? null;
    }

    private function parse_whois_expiry(string $text): ?string {
        $patterns = [
            '/Registry Expiry Date:\s*(.+)/i',
            '/Registrar Registration Expiration Date:\s*(.+)/i',
            '/Expiration Date:\s*(.+)/i',
            '/Expiry Date:\s*(.+)/i',
            '/renewal date:\s*(.+)/i',
            '/paid-till:\s*(.+)/i',
            '/expire:\s*(.+)/i',
        ];
        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $text, $matches)) {
                $date = trim($matches[1]);
                $date = preg_replace('/\s+\(.+\)$/', '', $date);
                return $date ?: null;
            }
        }
        return null;
    }

    private function unknown(string $domain, string $message): array {
        return [
            'domain_name' => $domain,
            'expires_at' => null,
            'days_left' => null,
            'status' => 'UNKNOWN',
            'error_message' => $message,
        ];
    }
}
