<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Reads and verifies the external cron secret without exposing it in URLs.
 */
class SUM_Cron_Authenticator {
    public static function is_authorized(WP_REST_Request $request, string $expected): bool {
        $provided = self::token_from_request($request);
        return '' !== $expected && '' !== $provided && hash_equals($expected, $provided);
    }

    private static function token_from_request(WP_REST_Request $request): string {
        $authorization = trim((string) $request->get_header('authorization'));
        if (preg_match('/^Bearer\s+(.+)$/i', $authorization, $matches)) {
            return sanitize_text_field((string) $matches[1]);
        }

        // POST-body fallback for hosts that strip Authorization headers.
        return sanitize_text_field((string) $request->get_param('token'));
    }
}
