<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Small cross-request lock based on WordPress options.
 *
 * add_option() is atomic at the database level because option_name is unique,
 * so the lock works across PHP workers and does not require a persistent object cache.
 */
class SUM_Lock_Manager {
    private const OPTION_PREFIX = 'sum_lock_';

    public function acquire(string $resource, int $ttl_seconds): ?string {
        $ttl_seconds = max(10, min(3600, $ttl_seconds));
        $option = $this->option_name($resource);
        $token = wp_generate_uuid4();
        $payload = [
            'token' => $token,
            'expires_at' => time() + $ttl_seconds,
        ];

        if (add_option($option, $payload, '', 'no')) {
            return $token;
        }

        $current = get_option($option, null);
        if (!$this->is_expired($current)) {
            return null;
        }

        // A stale lock can be removed safely. A competing worker may win the
        // following add_option(), in which case this worker simply skips.
        delete_option($option);
        return add_option($option, $payload, '', 'no') ? $token : null;
    }

    public function release(string $resource, string $token): void {
        $option = $this->option_name($resource);
        $current = get_option($option, null);
        if (!is_array($current) || !isset($current['token'])) {
            return;
        }

        if (hash_equals((string) $current['token'], $token)) {
            delete_option($option);
        }
    }

    private function is_expired($payload): bool {
        return !is_array($payload)
            || empty($payload['token'])
            || (int) ($payload['expires_at'] ?? 0) <= time();
    }

    private function option_name(string $resource): string {
        return self::OPTION_PREFIX . substr(hash('sha256', sanitize_key($resource)), 0, 40);
    }
}
