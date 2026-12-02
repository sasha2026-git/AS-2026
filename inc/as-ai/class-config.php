<?php
/**
 * AllScented AI advisors — configuration and public copy.
 *
 * Secrets are read only from wp-config.php constants. Nothing in this file
 * writes a key to the database, ACF, or the browser.
 */

if (!defined('ABSPATH')) {
    exit;
}

final class AllScented_AI_Config {

    const SCHEMA_VERSION = '1.11.0';
    const SCHEMA_OPTION  = 'allscented_ai_schema_version';
    const REST_NAMESPACE = 'as/v1';

    /** @return string[] */
    public static function persona_ids(): array {
        return array('luna', 'echo', 'sage');
    }

    public static function persona_exists(string $persona): bool {
        return in_array($persona, self::persona_ids(), true);
    }

    public static function enabled(): bool {
        if (!defined('ALLSCENTED_AI_ENABLED') || !ALLSCENTED_AI_ENABLED) {
            return false;
        }
        if (!defined('ALLSCENTED_AI_KEY') || !is_string(ALLSCENTED_AI_KEY)) {
            return false;
        }
        if (self::is_placeholder_key(ALLSCENTED_AI_KEY)) {
            return false;
        }
        if (!defined('ALLSCENTED_AI_TOKEN_SECRET') || strlen((string) ALLSCENTED_AI_TOKEN_SECRET) < 32) {
            return false;
        }
        return true;
    }

    /**
     * Fail closed on the values people paste from an install note. This keeps a
     * site on the rule engine instead of sending a doomed request upstream.
     */
    public static function is_placeholder_key(string $key): bool {
        $key = trim($key);
        if (strlen($key) < 8 || strlen($key) > 512) {
            return true;
        }
        if (preg_match('/[\s<>]/', $key)) {
            return true;
        }

        $lower = strtolower($key);
        foreach (array('put-key', 'your-key', 'your_key', 'placeholder', 'changeme', 'change-me', 'replace-me', 'insert-key', 'example-key') as $marker) {
            if (strpos($lower, $marker) !== false) {
                return true;
            }
        }

        // Reject obvious fills such as xxxxxxxxxxxx or ************.
        if (preg_match('/^(.)\1{7,}$/', $key)) {
            return true;
        }

        return false;
    }

    public static function value(string $name, $default = null) {
        return defined($name) ? constant($name) : $default;
    }

    public static function usd_to_micros($usd): int {
        return (int) round(((float) $usd) * 1000000);
    }

    public static function month_budget_micros(): int {
        return self::usd_to_micros(self::value('ALLSCENTED_AI_MONTH_BUDGET_USD', 10));
    }

    public static function session_budget_micros(): int {
        return self::usd_to_micros(self::value('ALLSCENTED_AI_SESSION_BUDGET_USD', 1));
    }

    /** Conservative per-request reservation; actual cost is settled from usage. */
    public static function reserve_micros(): int {
        return 4000;
    }

    public static function max_rounds(): int {
        $rounds = (int) self::value('ALLSCENTED_AI_MAX_ROUNDS', 12);
        return max(1, min(40, $rounds));
    }

    public static function retain_days(): int {
        $days = (int) self::value('ALLSCENTED_AI_RETAIN_DAYS', 7);
        return max(1, min(30, $days));
    }

    public static function month_key(): string {
        return function_exists('wp_date') ? wp_date('Y-m') : gmdate('Y-m');
    }

    /**
     * Public opening copy. Kept here so the page, the REST response and the
     * prompt files stay in sync. No provider or infrastructure details.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function personas(): array {
        return array(
            'luna' => array(
                'id'       => 'luna',
                'name'     => 'Luná',
                'role'     => 'SCENT HEALER',
                'greeting' => "I'm Luná. Scent tends to arrive before words do, so we can take this slowly.\n\nIs there a smell in this room right now — anything at all, even faint?",
                'options'  => array(
                    array('label' => 'Nothing at all', 'value' => 'none'),
                    array('label' => 'Something faint', 'value' => 'faint'),
                    array('label' => "Something I can't name", 'value' => 'unnamed'),
                ),
            ),
            'echo' => array(
                'id'       => 'echo',
                'name'     => 'Echo',
                'role'     => 'TAROT SCENT READER',
                'greeting' => "I'm Echo. A card is only a mirror — so what's the question you actually want to ask right now?",
                'options'  => array(
                    array('label' => "A choice I'm facing", 'value' => 'choice'),
                    array('label' => "Something I can't name", 'value' => 'unnamed'),
                    array('label' => 'Just a feeling', 'value' => 'feeling'),
                ),
            ),
            'sage' => array(
                'id'       => 'sage',
                'name'     => 'Sage',
                'role'     => 'COMMERCIAL SCENT CONSULTANT',
                'greeting' => "I'm Sage. Let's start with the room — what kind of space is it, and who walks into it first?",
                'options'  => array(
                    array('label' => 'A shop or boutique', 'value' => 'retail'),
                    array('label' => 'A hotel or lobby', 'value' => 'hospitality'),
                    array('label' => 'A home or studio', 'value' => 'residential'),
                ),
            ),
        );
    }

    /**
     * The site is English-only. The optional $language argument is retained so
     * existing callers that still pass it do not break; it is ignored.
     */
    public static function greeting(string $persona, ?string $language = null): string {
        $all = self::personas();
        if (!isset($all[$persona])) {
            return '';
        }
        return (string) $all[$persona]['greeting'];
    }

    /**
     * See greeting(): $language is accepted for backward compatibility only.
     */
    public static function opening_options(string $persona, ?string $language = null): array {
        $all = self::personas();
        if (!isset($all[$persona])) {
            return array();
        }
        return (array) $all[$persona]['options'];
    }

    public static function neutral_unavailable(): string {
        return 'I lost the thread for a moment. Could you send that once more?';
    }

    public static function neutral_closing(): string {
        return "We've reached a natural stopping point. You can start over whenever you're ready.";
    }
}

/**
 * Stateless HMAC token helpers. The payload is bound to the session UUID,
 * expiry and a hash of the requesting IP.
 */
final class AllScented_AI_Token {

    public static function ip_hash(string $ip, string $secret): string {
        return hash('sha256', $ip . '|' . $secret);
    }

    public static function sign(string $uuid, int $exp, string $secret, string $ip_hash, string $card_id = ''): string {
        $payload = $uuid . '|' . $exp . '|' . $ip_hash;
        $card_id = strtolower(trim($card_id));
        if ($card_id !== '' && preg_match('/^m(0[0-9]|1[0-9]|2[0-1])$/', $card_id)) {
            $payload .= '|' . $card_id;
        }
        $sig = hash_hmac('sha256', $payload, $secret);
        return self::base64url($payload) . '.' . $sig;
    }

    public static function verify(string $token, string $secret, string $ip_hash, ?int $now = null): ?string {
        $payload = self::verify_payload($token, $secret, $ip_hash, $now);
        return $payload === null ? null : (string) $payload['uuid'];
    }

    /**
     * @return array{uuid:string,card_id:string}|null
     */
    public static function verify_payload(string $token, string $secret, string $ip_hash, ?int $now = null): ?array {
        $parts = explode('.', $token, 2);
        if (count($parts) !== 2 || $parts[0] === '' || $parts[1] === '') {
            return null;
        }

        $payload = self::base64url_decode($parts[0]);
        if ($payload === false) {
            return null;
        }

        $expected = hash_hmac('sha256', $payload, $secret);
        if (!hash_equals($expected, $parts[1])) {
            return null;
        }

        $fields = explode('|', $payload, 4);
        if (count($fields) < 3) {
            return null;
        }

        $uuid     = (string) $fields[0];
        $exp      = (int) $fields[1];
        $bound_ip = (string) $fields[2];
        $card_id  = isset($fields[3]) ? strtolower((string) $fields[3]) : '';
        $now      = $now === null ? time() : $now;
        if ($uuid === '' || $exp < $now || !hash_equals($bound_ip, $ip_hash)) {
            return null;
        }
        if ($card_id !== '' && !preg_match('/^m(0[0-9]|1[0-9]|2[0-1])$/', $card_id)) {
            return null;
        }

        return array(
            'uuid'    => $uuid,
            'card_id' => $card_id,
        );
    }

    private static function base64url(string $value): string {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    private static function base64url_decode(string $value) {
        $padded = strtr($value, '-_', '+/');
        $mod    = strlen($padded) % 4;
        if ($mod) {
            $padded .= str_repeat('=', 4 - $mod);
        }
        return base64_decode($padded, true);
    }
}
