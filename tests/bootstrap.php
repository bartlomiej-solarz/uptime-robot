<?php
if (!defined('ABSPATH')) {
    define('ABSPATH', __DIR__ . '/../');
}
if (!function_exists('__')) {
    function __($text, $domain = null) { return $text; }
}
if (!function_exists('esc_html__')) {
    function esc_html__($text, $domain = null) { return $text; }
}
if (!function_exists('esc_html')) {
    function esc_html($text) { return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8'); }
}
if (!function_exists('esc_attr')) {
    function esc_attr($text) { return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8'); }
}
if (!function_exists('sanitize_key')) {
    function sanitize_key($key) { return strtolower(preg_replace('/[^a-zA-Z0-9_\-]/', '', (string) $key)); }
}
if (!function_exists('sanitize_text_field')) {
    function sanitize_text_field($value) { return trim(strip_tags((string) $value)); }
}
if (!function_exists('sanitize_textarea_field')) {
    function sanitize_textarea_field($value) { return trim(strip_tags((string) $value)); }
}
if (!function_exists('sanitize_title')) {
    function sanitize_title($value) { return strtolower(trim(preg_replace('/[^a-zA-Z0-9_-]+/', '-', (string) $value), '-')); }
}
if (!function_exists('sanitize_hex_color')) {
    function sanitize_hex_color($value) { return preg_match('/^#[0-9a-fA-F]{3,6}$/', (string) $value) ? (string) $value : ''; }
}
if (!function_exists('sanitize_email')) {
    function sanitize_email($email) { return filter_var(trim((string) $email), FILTER_SANITIZE_EMAIL); }
}
if (!function_exists('is_email')) {
    function is_email($email) { return (bool) filter_var((string) $email, FILTER_VALIDATE_EMAIL); }
}
if (!function_exists('absint')) {
    function absint($maybeint) { return abs((int) $maybeint); }
}
if (!function_exists('wp_parse_url')) {
    function wp_parse_url($url, $component = -1) { return parse_url($url, $component); }
}
if (!function_exists('home_url')) {
    function home_url($path = '/') { return 'https://example.org' . $path; }
}
if (!function_exists('get_bloginfo')) {
    function get_bloginfo($show = '') { return 'Example Site'; }
}
if (!function_exists('wp_specialchars_decode')) {
    function wp_specialchars_decode($text, $quote_style = ENT_NOQUOTES) { return html_entity_decode((string) $text, $quote_style, 'UTF-8'); }
}
if (!function_exists('number_format_i18n')) {
    function number_format_i18n($number, $decimals = 0) { return number_format((float) $number, (int) $decimals, '.', ','); }
}
if (!class_exists('SUM_Database')) {
    class SUM_Database {
        private array $settings;
        public function __construct(array $settings = []) { $this->settings = $settings; }
        public function get_setting(string $key, ?string $default = null): ?string { return $this->settings[$key] ?? $default; }
    }
}
require_once __DIR__ . '/../includes/class-http-options.php';
require_once __DIR__ . '/../includes/class-monitor-normalizer.php';
require_once __DIR__ . '/../includes/class-rest-schema.php';
require_once __DIR__ . '/../includes/class-export.php';
require_once __DIR__ . '/../includes/class-mail-settings.php';
require_once __DIR__ . '/../includes/class-report-email-renderer.php';
