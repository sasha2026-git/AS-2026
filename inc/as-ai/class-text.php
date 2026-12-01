<?php
/**
 * UTF-8 text helpers with a safe fallback when mbstring is unavailable.
 *
 * Some shared hosts disable mbstring. A missing extension must never take the
 * advisor down, so byte-length operations degrade to UTF-8-safe boundaries.
 */

if (!defined('ABSPATH')) {
    exit;
}

final class AllScented_AI_Text {

    public static function substr(string $text, int $start, ?int $length = null): string {
        if (function_exists('mb_substr')) {
            return (string) mb_substr($text, $start, $length, 'UTF-8');
        }
        if (function_exists('iconv_substr')) {
            $out = iconv_substr($text, $start, $length === null ? PHP_INT_MAX : $length, 'UTF-8');
            if ($out !== false) {
                return (string) $out;
            }
        }

        $chars = preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY);
        if (is_array($chars)) {
            return implode('', array_slice($chars, $start, $length));
        }

        return $length === null ? (string) substr($text, $start) : (string) substr($text, $start, $length);
    }

    public static function strcut(string $text, int $start, int $length): string {
        if (function_exists('mb_strcut')) {
            return (string) mb_strcut($text, $start, $length, 'UTF-8');
        }

        if ($start > 0 && isset($text[$start])) {
            while ($start > 0 && (ord($text[$start]) & 0xC0) === 0x80) {
                $start--;
            }
        }

        $slice = (string) substr($text, $start, $length);
        while ($slice !== '' && preg_match('//u', $slice) !== 1) {
            $slice = substr($slice, 0, -1);
        }
        return $slice;
    }
}
