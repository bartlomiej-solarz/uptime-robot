<?php
if (!defined('ABSPATH')) {
    exit;
}

class SUM_Content_Checker {
    public static function evaluate(array $monitor, string $body, string $content_type = '', bool $truncated = false): array {
        $required = trim((string) ($monitor['required_keyword'] ?? ''));
        $forbidden = trim((string) ($monitor['forbidden_keyword'] ?? ''));
        $active = !empty($monitor['content_check_enabled']) || '' !== $required || '' !== $forbidden;

        $body = self::convert_body_to_utf8($body, $content_type);
        $title = self::extract_title($body);
        $snippet = self::snippet($body);

        if (!$active) {
            return self::result('OK', '', $title, $snippet);
        }

        $matches = self::match_keywords(
            $body,
            $required,
            $forbidden,
            !empty($monitor['content_case_sensitive'])
        );

        if ('' !== $required && !$matches['required']) {
            return self::result(
                'CONTENT_ERROR',
                self::missing_keyword_message($required, $body, $content_type, $truncated),
                $title,
                $snippet
            );
        }

        if ('' !== $forbidden && $matches['forbidden']) {
            return self::result(
                'CONTENT_ERROR',
                'Forbidden keyword found in the downloaded response: ' . $forbidden,
                $title,
                $snippet
            );
        }

        return self::result('OK', '', $title, $snippet);
    }

    private static function match_keywords(string $html, string $required, string $forbidden, bool $case_sensitive): array {
        $required_needles = self::needle_variants($required, $case_sensitive);
        $forbidden_needles = self::needle_variants($forbidden, $case_sensitive);
        $required_found = '' === $required;
        $forbidden_found = false;

        foreach (self::haystack_variants($html, $case_sensitive) as $haystack) {
            if (!$required_found && self::contains_any($haystack, $required_needles)) {
                $required_found = true;
            }
            if (!$forbidden_found && self::contains_any($haystack, $forbidden_needles)) {
                $forbidden_found = true;
            }
            if ($required_found && ('' === $forbidden || $forbidden_found)) {
                break;
            }
        }

        return [
            'required' => $required_found,
            'forbidden' => $forbidden_found,
        ];
    }

    /**
     * Generates one normalized string at a time instead of retaining many full
     * copies of a multi-megabyte response in memory.
     */
    private static function haystack_variants(string $html, bool $case_sensitive): Generator {
        $decoded = self::decode_entities_and_unicode_escapes($html);
        yield from self::normalized_variants($decoded, $case_sensitive);

        $visible = self::visible_text($decoded);
        yield from self::normalized_variants($visible, $case_sensitive);
        unset($visible);

        $joined = self::text_joined_across_tags($decoded);
        yield from self::normalized_variants($joined, $case_sensitive);
    }

    private static function normalized_variants(string $source, bool $case_sensitive): Generator {
        yield self::normalize_text($source, $case_sensitive, false, false);
        yield self::normalize_text($source, $case_sensitive, false, true);
        if (!$case_sensitive) {
            yield self::normalize_text($source, false, true, false);
            yield self::normalize_text($source, false, true, true);
        }
    }

    private static function needle_variants(string $needle, bool $case_sensitive): array {
        if ('' === $needle) {
            return [];
        }

        $decoded = self::decode_entities_and_unicode_escapes($needle);
        $variants = [
            self::normalize_text($decoded, $case_sensitive, false, false),
            self::normalize_text($decoded, $case_sensitive, false, true),
        ];
        if (!$case_sensitive) {
            $variants[] = self::normalize_text($decoded, false, true, false);
            $variants[] = self::normalize_text($decoded, false, true, true);
        }

        return array_values(array_filter(array_unique($variants), static fn($value): bool => '' !== $value));
    }

    private static function contains_any(string $haystack, array $needles): bool {
        foreach ($needles as $needle) {
            if (self::contains($haystack, (string) $needle)) {
                return true;
            }
        }
        return false;
    }

    private static function normalize_text(string $value, bool $case_sensitive, bool $remove_accents, bool $collapse_separators): string {
        $value = str_replace(
            ["\xC2\xA0", "\xE2\x80\x8B", "\xE2\x80\x8C", "\xE2\x80\x8D", "\xEF\xBB\xBF"],
            [' ', '', '', '', ''],
            $value
        );

        $normalized = $collapse_separators
            ? preg_replace('~[\p{Z}\p{C}\s\-_.,:;|/]+~u', '', $value)
            : preg_replace('/[\p{Z}\p{C}\s]+/u', ' ', $value);

        if (is_string($normalized)) {
            $value = $normalized;
        } elseif ($collapse_separators) {
            $value = str_replace(["\r", "\n", "\t", ' '], '', $value);
        } else {
            $value = preg_replace('/\s+/', ' ', $value) ?: $value;
        }

        $value = trim($value);
        if ($remove_accents && function_exists('remove_accents')) {
            $value = remove_accents($value);
        }
        return $case_sensitive ? $value : self::lower($value);
    }

    private static function convert_body_to_utf8(string $body, string $content_type): string {
        if ('' === $body) {
            return $body;
        }

        $declared_charset = self::extract_charset($content_type) ?: self::extract_meta_charset($body);
        if ('' !== $declared_charset && !self::is_utf8_charset($declared_charset)) {
            $converted = self::convert_encoding($body, $declared_charset);
            if ('' !== $converted) {
                return $converted;
            }
        }

        $valid_utf8 = function_exists('mb_check_encoding')
            ? mb_check_encoding($body, 'UTF-8')
            : 1 === preg_match('//u', $body);
        if ($valid_utf8) {
            return $body;
        }

        if (function_exists('mb_detect_encoding') && function_exists('mb_convert_encoding')) {
            $detected = mb_detect_encoding($body, ['UTF-8', 'Windows-1250', 'ISO-8859-2', 'Windows-1252', 'ISO-8859-1'], true);
            if (is_string($detected) && '' !== $detected && !self::is_utf8_charset($detected)) {
                $converted = self::convert_encoding($body, $detected);
                if ('' !== $converted) {
                    return $converted;
                }
            }
        }

        return $body;
    }

    private static function convert_encoding(string $body, string $source_charset): string {
        if (function_exists('mb_convert_encoding')) {
            try {
                $converted = mb_convert_encoding($body, 'UTF-8', $source_charset);
                return is_string($converted) ? $converted : '';
            } catch (ValueError $error) {
                return '';
            }
        }

        if (function_exists('iconv')) {
            $converted = @iconv($source_charset, 'UTF-8//IGNORE', $body);
            return is_string($converted) ? $converted : '';
        }

        return '';
    }

    private static function extract_charset(string $content_type): string {
        return preg_match('/charset\s*=\s*["\']?([^;"\'\s]+)/i', $content_type, $matches)
            ? trim((string) $matches[1])
            : '';
    }

    private static function extract_meta_charset(string $html): string {
        $head = substr($html, 0, 8192);
        if (preg_match('/<meta[^>]+charset\s*=\s*["\']?([^"\'\s>]+)/i', $head, $matches)) {
            return trim((string) $matches[1]);
        }
        if (preg_match('/<meta[^>]+content\s*=\s*["\'][^"\']*charset\s*=\s*([^;"\'\s>]+)/i', $head, $matches)) {
            return trim((string) $matches[1]);
        }
        return '';
    }

    private static function is_utf8_charset(string $charset): bool {
        return in_array(strtolower(str_replace(['_', ' '], ['-', ''], trim($charset))), ['utf-8', 'utf8'], true);
    }

    private static function decode_entities_and_unicode_escapes(string $value): string {
        $decoded = html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        if (function_exists('wp_specialchars_decode')) {
            $decoded = wp_specialchars_decode($decoded, ENT_QUOTES);
        }

        $replaced = preg_replace_callback('/\\\\u\{?([0-9a-fA-F]{4,6})\}?/', static function (array $matches): string {
            $code = hexdec($matches[1]);
            if ($code <= 0x7F) {
                return chr($code);
            }
            if (function_exists('mb_convert_encoding')) {
                return mb_convert_encoding('&#' . $code . ';', 'UTF-8', 'HTML-ENTITIES');
            }
            return html_entity_decode('&#' . $code . ';', ENT_NOQUOTES, 'UTF-8');
        }, $decoded);

        return is_string($replaced) ? $replaced : $decoded;
    }

    private static function visible_text(string $html): string {
        $html = preg_replace('/<(script|style|noscript|template)\b[^>]*>.*?<\/\1>/is', ' ', $html);
        $html = preg_replace('/<!--.*?-->/s', ' ', (string) $html);
        return function_exists('wp_strip_all_tags')
            ? wp_strip_all_tags((string) $html)
            : strip_tags((string) $html);
    }

    private static function text_joined_across_tags(string $html): string {
        $html = preg_replace('/<(script|style|noscript|template)\b[^>]*>.*?<\/\1>/is', '', $html);
        $html = preg_replace('/<!--.*?-->/s', '', (string) $html);
        $html = preg_replace('/<[^>]+>/', '', (string) $html);
        return is_string($html) ? $html : '';
    }

    private static function lower(string $value): string {
        if (function_exists('mb_strtolower')) {
            return mb_strtolower($value, 'UTF-8');
        }

        // PHP can run without mbstring. Cover Polish and common Latin uppercase
        // characters before strtolower() handles the ASCII portion.
        $value = strtr($value, [
            'Ą' => 'ą', 'Ć' => 'ć', 'Ę' => 'ę', 'Ł' => 'ł', 'Ń' => 'ń', 'Ó' => 'ó', 'Ś' => 'ś', 'Ź' => 'ź', 'Ż' => 'ż',
            'À' => 'à', 'Á' => 'á', 'Â' => 'â', 'Ã' => 'ã', 'Ä' => 'ä', 'Å' => 'å', 'Æ' => 'æ', 'Ç' => 'ç',
            'È' => 'è', 'É' => 'é', 'Ê' => 'ê', 'Ë' => 'ë', 'Ì' => 'ì', 'Í' => 'í', 'Î' => 'î', 'Ï' => 'ï',
            'Ð' => 'ð', 'Ñ' => 'ñ', 'Ò' => 'ò', 'Ô' => 'ô', 'Õ' => 'õ', 'Ö' => 'ö', 'Ø' => 'ø',
            'Ù' => 'ù', 'Ú' => 'ú', 'Û' => 'û', 'Ü' => 'ü', 'Ý' => 'ý', 'Þ' => 'þ',
        ]);
        return strtolower($value);
    }

    private static function contains(string $haystack, string $needle): bool {
        if ('' === $needle) {
            return false;
        }
        return false !== (function_exists('mb_strpos')
            ? mb_strpos($haystack, $needle, 0, 'UTF-8')
            : strpos($haystack, $needle));
    }

    private static function extract_title(string $html): string {
        if (!preg_match('/<title[^>]*>(.*?)<\/title>/is', $html, $matches)) {
            return '';
        }
        $title = html_entity_decode(strip_tags((string) $matches[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        return function_exists('sanitize_text_field') ? sanitize_text_field($title) : trim($title);
    }

    private static function snippet(string $html): string {
        $text = self::visible_text(self::decode_entities_and_unicode_escapes($html));
        $normalized = preg_replace('/\s+/u', ' ', $text);
        $text = trim(is_string($normalized) ? $normalized : $text);
        $snippet = function_exists('mb_substr') ? mb_substr($text, 0, 500, 'UTF-8') : substr($text, 0, 500);
        return function_exists('sanitize_textarea_field') ? sanitize_textarea_field($snippet) : trim(strip_tags($snippet));
    }

    private static function missing_keyword_message(string $keyword, string $body, string $content_type, bool $truncated): string {
        $details = strlen($body) . ' bytes downloaded';
        $content_type = trim($content_type);
        if ('' !== $content_type) {
            $details .= ', content type: ' . $content_type;
        }
        if ($truncated) {
            $details .= ', response truncated at the safe 5 MiB limit';
        }
        return 'Required keyword missing in the downloaded response: ' . $keyword . ' (' . $details . ').';
    }

    private static function result(string $status, string $message, string $title, string $snippet): array {
        return compact('status', 'message', 'title', 'snippet');
    }
}
