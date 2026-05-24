<?php
if (!defined('ABSPATH')) {
    exit;
}

class SUM_Security {
    public function blocked_url_reason(string $url): ?string {
        $scheme = wp_parse_url($url, PHP_URL_SCHEME);
        if (!in_array($scheme, ['http', 'https'], true)) {
            return 'Only HTTP/HTTPS URLs are allowed.';
        }
        $host = wp_parse_url($url, PHP_URL_HOST);
        if (!$host) {
            return 'Could not read the host from the URL.';
        }
        return $this->blocked_host_reason((string) $host);
    }

    public function blocked_host_reason(string $host): ?string {
        $host = strtolower(trim($host));
        $host = trim($host, '[]');

        if ($host === '' || in_array($host, ['localhost', 'localhost.localdomain'], true)) {
            return 'Localhost addresses are blocked.';
        }
        if ($this->ends_with($host, '.local') || $this->ends_with($host, '.internal') || $this->ends_with($host, '.localhost')) {
            return 'Internal host blocked.';
        }
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return $this->ip_is_public($host) ? null : 'Private or reserved IP addresses are blocked.';
        }

        $records = @dns_get_record($host, DNS_A + DNS_AAAA);
        if (empty($records)) {
            return 'Could not resolve the DNS host.';
        }
        foreach ($records as $record) {
            $ip = $record['ip'] ?? $record['ipv6'] ?? null;
            if ($ip && !$this->ip_is_public($ip)) {
                return 'Blocked a host resolving to a private or reserved IP address.';
            }
        }
        return null;
    }

    public function ip_is_public(string $ip): bool {
        return (bool) filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
    }

    private function ends_with(string $value, string $suffix): bool {
        if ('' === $suffix) {
            return true;
        }
        return substr($value, -strlen($suffix)) === $suffix;
    }

    public function extract_host(string $url): ?string {
        $url = trim($url);
        if (!preg_match('#^[a-z][a-z0-9+.-]*://#i', $url) && 0 !== strpos($url, 'tcp://')) {
            $url = 'https://' . $url;
        }
        if (0 === strpos($url, 'tcp://')) {
            $url = 'https://' . substr($url, 6);
        }
        $host = wp_parse_url($url, PHP_URL_HOST);
        return $host ? strtolower(trim((string) $host, '[]')) : null;
    }

    public function registrable_domain_guess(string $host): string {
        $host = strtolower(trim($host));
        if (0 === strpos($host, 'www.')) {
            $host = substr($host, 4);
        }
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return $host;
        }
        $labels = array_values(array_filter(explode('.', $host)));
        $count = count($labels);
        if ($count <= 2) {
            return $host;
        }
        $two_part_suffixes = ['co.uk','org.uk','ac.uk','com.pl','net.pl','org.pl','edu.pl','gov.pl','co.jp','com.au','net.au'];
        $last_two = implode('.', array_slice($labels, -2));
        if (in_array($last_two, $two_part_suffixes, true) && $count >= 3) {
            return implode('.', array_slice($labels, -3));
        }
        return implode('.', array_slice($labels, -2));
    }
}
