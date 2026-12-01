<?php
/**
 * Best-effort PII redaction. This runs before the message is sent upstream and
 * again before it is stored. It is a risk reducer, not a guarantee.
 */

if (!defined('ABSPATH')) {
    exit;
}

final class AllScented_AI_Redact {

    const MAX_BYTES = 1000;

    public static function text(string $text): string {
        if (function_exists('wp_strip_all_tags')) {
            $text = wp_strip_all_tags($text);
        } else {
            $text = strip_tags($text);
        }

        $text = (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $text);

        if (strlen($text) > self::MAX_BYTES) {
            $text = AllScented_AI_Text::strcut($text, 0, self::MAX_BYTES);
        }

        $patterns = array(
            '/[A-Za-z0-9._%+\-]+@[A-Za-z0-9.\-]+\.[A-Za-z]{2,}/u' => '[EMAIL]',
            '/(?<!\d)(?:\+?86[-\s]?)?1[3-9]\d{9}(?!\d)/u'         => '[PHONE]',
            '/(?<!\d)\+\d[\d\s\-().]{7,}\d(?!\d)/u'                => '[PHONE]',
            '/(?<!\d)[1-9]\d{5}(?:19|20)\d{2}(?:0[1-9]|1[0-2])(?:0[1-9]|[12]\d|3[01])\d{3}[\dXx](?!\d)/u' => '[ID]',
            '/(?<!\d)(?:\d[ -]?){13,19}(?!\d)/u'                   => '[CARD]',
            '/(?:订单号?|order\s*(?:no\.?|number|#))\s*[:：#]?\s*[A-Z0-9\-]{6,}/iu' => '[ORDER]',
            '/(?:我叫|我的名字是|my name is|i am called|call me)\s*(?:\p{Han}{2,4}|[A-Z][a-z]{1,20})/iu' => '[NAME]',
            '/\bsk-[A-Za-z0-9_\-]{8,}\b/i'                         => '[KEY]',
            '/\bBearer\s+[A-Za-z0-9._\-]{16,}/i'                   => '[TOKEN]',
            '/(?<![A-Za-z0-9])[A-Fa-f0-9]{32,}(?![A-Za-z0-9])/'     => '[HEX]',
        );

        foreach ($patterns as $re => $repl) {
            $out = preg_replace($re, $repl, $text);
            if ($out !== null) {
                $text = $out;
            }
        }

        $lines = preg_split('/\R/u', $text);
        if (!is_array($lines)) {
            $lines = array($text);
        }
        foreach ($lines as &$line) {
            if (preg_match('/(?:省|市|区|县|路|街|号|栋|室|楼|\b(?:apt|street|road|avenue)\b)/iu', $line)) {
                $line = '[ADDRESS]';
            }
        }
        unset($line);

        return implode("\n", $lines);
    }

    public static function has_pii(string $raw): bool {
        return self::text($raw) !== $raw;
    }
}
