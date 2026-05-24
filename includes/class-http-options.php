<?php
if (!defined('ABSPATH')) {
    exit;
}

class SUM_HTTP_Options {
    public const DEFAULT_STATUS_CODES = '200-399';

    public static function sanitize_status_codes($value): string {
        $raw = trim((string) $value);
        if ('' === $raw) {
            return self::DEFAULT_STATUS_CODES;
        }

        $items = preg_split('/[,;\s]+/', $raw) ?: [];
        $clean = [];
        foreach ($items as $item) {
            $item = trim((string) $item);
            if ('' === $item) {
                continue;
            }
            if (preg_match('/^(\d{3})-(\d{3})$/', $item, $matches)) {
                $from = (int) $matches[1];
                $to = (int) $matches[2];
                if ($from > $to) {
                    [$from, $to] = [$to, $from];
                }
                if (self::valid_status_code($from) && self::valid_status_code($to)) {
                    $clean[] = $from . '-' . $to;
                }
                continue;
            }
            if (preg_match('/^\d{3}$/', $item)) {
                $code = (int) $item;
                if (self::valid_status_code($code)) {
                    $clean[] = (string) $code;
                }
            }
        }

        $clean = array_values(array_unique($clean));
        return $clean ? implode(',', $clean) : self::DEFAULT_STATUS_CODES;
    }

    public static function validate_status_codes($value): bool {
        $raw = trim((string) $value);
        if ('' === $raw) {
            return true;
        }
        $items = preg_split('/[,;\s]+/', $raw) ?: [];
        foreach ($items as $item) {
            $item = trim((string) $item);
            if ('' === $item) {
                continue;
            }
            if (preg_match('/^(\d{3})-(\d{3})$/', $item, $matches)) {
                $from = (int) $matches[1];
                $to = (int) $matches[2];
                if (!self::valid_status_code($from) || !self::valid_status_code($to)) {
                    return false;
                }
                continue;
            }
            if (!preg_match('/^\d{3}$/', $item) || !self::valid_status_code((int) $item)) {
                return false;
            }
        }
        return true;
    }

    public static function is_status_accepted(int $code, $rules): bool {
        if (!self::valid_status_code($code)) {
            return false;
        }
        $rules = self::sanitize_status_codes($rules);
        foreach (explode(',', $rules) as $rule) {
            if (false !== strpos($rule, '-')) {
                [$from, $to] = array_map('intval', explode('-', $rule, 2));
                if ($code >= $from && $code <= $to) {
                    return true;
                }
                continue;
            }
            if ($code === (int) $rule) {
                return true;
            }
        }
        return false;
    }

    public static function sanitize_method($value): string {
        $method = strtoupper(sanitize_key((string) $value));
        return in_array($method, ['GET', 'HEAD'], true) ? $method : 'GET';
    }

    public static function sanitize_retry_count($value): int {
        return max(0, min(3, absint($value)));
    }

    public static function sanitize_retry_delay_ms($value): int {
        return max(0, min(5000, absint($value)));
    }

    private static function valid_status_code(int $code): bool {
        return $code >= 100 && $code <= 599;
    }
}
