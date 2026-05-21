<?php
if (!defined('ABSPATH')) { exit; }

class SUM_Content_Checker {
    public static function evaluate(array $monitor, string $body): array {
        $required = trim((string) ($monitor['required_keyword'] ?? ''));
        $forbidden = trim((string) ($monitor['forbidden_keyword'] ?? ''));
        $active = !empty($monitor['content_check_enabled']) || '' !== $required || '' !== $forbidden;

        if (!$active) {
            return ['status' => 'OK', 'message' => '', 'title' => self::extract_title($body), 'snippet' => self::snippet($body)];
        }

        $case_sensitive = !empty($monitor['content_case_sensitive']);
        $haystack = $case_sensitive ? $body : self::lower($body);

        if ($required !== '') {
            $needle = $case_sensitive ? $required : self::lower($required);
            if (false === self::contains($haystack, $needle)) {
                return [
                    'status' => 'CONTENT_ERROR',
                    'message' => 'Required keyword missing on the page: ' . $required,
                    'title' => self::extract_title($body),
                    'snippet' => self::snippet($body),
                ];
            }
        }

        if ($forbidden !== '') {
            $needle = $case_sensitive ? $forbidden : self::lower($forbidden);
            if (false !== self::contains($haystack, $needle)) {
                return [
                    'status' => 'CONTENT_ERROR',
                    'message' => 'Znaleziono zabroniony keyword na strono: ' . $forbidden,
                    'title' => self::extract_title($body),
                    'snippet' => self::snippet($body),
                ];
            }
        }

        return ['status' => 'OK', 'message' => '', 'title' => self::extract_title($body), 'snippet' => self::snippet($body)];
    }

    private static function lower(string $value): string {
        return function_exists('mb_strtolower') ? mb_strtolower($value, 'UTF-8') : strtolower($value);
    }

    private static function contains(string $haystack, string $needle) {
        if ('' === $needle) {
            return 0;
        }
        return function_exists('mb_strpos') ? mb_strpos($haystack, $needle, 0, 'UTF-8') : strpos($haystack, $needle);
    }

    private static function extract_title(string $html): string {
        if (preg_match('/<title[^>]*>(.*?)<\/title>/is', $html, $m)) {
            return sanitize_text_field(html_entity_decode(wp_strip_all_tags($m[1])));
        }
        return '';
    }

    private static function snippet(string $html): string {
        $text = preg_replace('/\s+/', ' ', wp_strip_all_tags($html));
        $text = trim((string) $text);
        $snippet = function_exists('mb_substr') ? mb_substr($text, 0, 500, 'UTF-8') : substr($text, 0, 500);
        return sanitize_textarea_field($snippet);
    }
}
