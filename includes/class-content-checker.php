<?php
if (!defined('ABSPATH')) { exit; }

class SUM_Content_Checker {
    public static function evaluate(array $monitor, string $body): array {
        $required = trim((string) ($monitor['required_keyword'] ?? ''));
        $forbidden = trim((string) ($monitor['forbidden_keyword'] ?? ''));
        $active = !empty($monitor['content_check_enabled']) || '' !== $required || '' !== $forbidden;
        $title = self::extract_title($body);
        $snippet = self::snippet($body);

        if (!$active) {
            return ['status' => 'OK', 'message' => '', 'title' => $title, 'snippet' => $snippet];
        }

        $case_sensitive = !empty($monitor['content_case_sensitive']);
        $haystacks = self::searchable_haystacks($body, $case_sensitive);

        if ($required !== '' && !self::contains_in_any_haystack($haystacks, $required, $case_sensitive)) {
            return [
                'status' => 'CONTENT_ERROR',
                'message' => 'Required keyword missing on the page: ' . $required,
                'title' => $title,
                'snippet' => $snippet,
            ];
        }

        if ($forbidden !== '' && self::contains_in_any_haystack($haystacks, $forbidden, $case_sensitive)) {
            return [
                'status' => 'CONTENT_ERROR',
                'message' => 'Forbidden keyword found on the page: ' . $forbidden,
                'title' => $title,
                'snippet' => $snippet,
            ];
        }

        return ['status' => 'OK', 'message' => '', 'title' => $title, 'snippet' => $snippet];
    }

    /**
     * Build several safe search variants so keyword monitoring works with
     * minified HTML, HTML entities, non-breaking spaces, Polish diacritics and
     * text split by tags/newlines.
     *
     * @return string[]
     */
    private static function searchable_haystacks(string $html, bool $case_sensitive): array {
        $decoded = self::decode_entities_and_unicode_escapes($html);
        $visible = self::visible_text($decoded);

        $variants = [
            self::normalize_text($visible, $case_sensitive, false),
        ];

        if (!$case_sensitive) {
            $variants[] = self::normalize_text($visible, false, true);
        }

        $variants = array_filter(array_unique($variants), static function ($value) {
            return '' !== $value;
        });

        return array_values($variants);
    }

    private static function contains_in_any_haystack(array $haystacks, string $needle, bool $case_sensitive): bool {
        $needles = [
            self::normalize_text($needle, $case_sensitive, false),
        ];

        if (!$case_sensitive) {
            $needles[] = self::normalize_text($needle, false, true);
        }

        $needles = array_filter(array_unique($needles), static function ($value) {
            return '' !== $value;
        });

        foreach ($haystacks as $haystack) {
            foreach ($needles as $needle_variant) {
                if (self::contains($haystack, $needle_variant)) {
                    return true;
                }
            }
        }

        return false;
    }

    private static function normalize_text(string $value, bool $case_sensitive, bool $remove_accents): string {
        $value = self::decode_entities_and_unicode_escapes($value);
        $value = str_replace(["Â ", "â", "â", "â"], ' ', $value);
        $value = preg_replace('/[[:space:]]+/u', ' ', $value);
        if (null === $value) {
            $value = '';
        }
        $value = trim((string) $value);

        if ($remove_accents && function_exists('remove_accents')) {
            $value = remove_accents($value);
        }

        if (!$case_sensitive) {
            $value = self::lower($value);
        }

        return $value;
    }

    private static function decode_entities_and_unicode_escapes(string $value): string {
        $decoded = html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        if (function_exists('wp_specialchars_decode')) {
            $decoded = wp_specialchars_decode($decoded, ENT_QUOTES);
        }

        $decoded = preg_replace_callback('/\\\\u([0-9a-fA-F]{4})/', static function ($matches) {
            $code = hexdec($matches[1]);
            if ($code <= 0x7F) {
                return chr($code);
            }
            if (function_exists('mb_convert_encoding')) {
                return mb_convert_encoding('&#' . $code . ';', 'UTF-8', 'HTML-ENTITIES');
            }
            return html_entity_decode('&#' . $code . ';', ENT_NOQUOTES, 'UTF-8');
        }, $decoded);

        return is_string($decoded) ? $decoded : $value;
    }

    private static function visible_text(string $html): string {
        $html = preg_replace('/<script\b[^>]*>.*?<\/script>/is', ' ', $html);
        $html = preg_replace('/<style\b[^>]*>.*?<\/style>/is', ' ', (string) $html);
        $html = preg_replace('/<[^>]+>/', ' ', (string) $html);
        if (function_exists('wp_strip_all_tags')) {
            return wp_strip_all_tags((string) $html);
        }
        return strip_tags((string) $html);
    }

    private static function lower(string $value): string {
        return function_exists('mb_strtolower') ? mb_strtolower($value, 'UTF-8') : strtolower($value);
    }

    private static function contains(string $haystack, string $needle): bool {
        if ('' === $needle) {
            return true;
        }
        return false !== (function_exists('mb_strpos') ? mb_strpos($haystack, $needle, 0, 'UTF-8') : strpos($haystack, $needle));
    }

    private static function extract_title(string $html): string {
        if (preg_match('/<title[^>]*>(.*?)<\/title>/is', $html, $m)) {
            return sanitize_text_field(html_entity_decode(wp_strip_all_tags($m[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        }
        return '';
    }

    private static function snippet(string $html): string {
        $text = self::visible_text(self::decode_entities_and_unicode_escapes($html));
        $text = preg_replace('/\s+/u', ' ', $text);
        $text = trim((string) $text);
        $snippet = function_exists('mb_substr') ? mb_substr($text, 0, 500, 'UTF-8') : substr($text, 0, 500);
        return sanitize_textarea_field($snippet);
    }
}
