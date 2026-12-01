<?php
/**
 * Server-side upstream client. Provider URLs and model names live only here.
 * Nothing in this file is ever printed to a response, a page, or an asset.
 */

if (!defined('ABSPATH')) {
    exit;
}

final class AllScented_AI_Upstream {

    const PRIMARY_URL    = 'https://opencode.ai/zen/go/v1/chat/completions';
    const PRIMARY_MODEL  = 'deepseek-v4.1-flash';
    // Locked routing decision: one provider, fallback switches the model only.
    const FALLBACK_URL   = self::PRIMARY_URL;
    const FALLBACK_MODEL = 'glm-5.3-flash';

    const MAX_TOKENS  = 650;
    const TEMPERATURE = 0.85;
    const TOP_P       = 0.9;
    const TIMEOUT     = 25;
    const CONNECT_TIMEOUT = 5;

    /**
     * @return array|WP_Error
     */
    public static function chat(array $messages, string $session_uuid, string $request_id, string $persona) {
        if (self::circuit_open()) {
            return new WP_Error('upstream_unavailable', 'Advisor temporarily unavailable.');
        }

        // One budget for the whole turn: a hung primary must not stack a second
        // full timeout on top of it.
        $deadline = microtime(true) + self::TIMEOUT;

        $result = self::call(
            self::PRIMARY_URL,
            self::PRIMARY_MODEL,
            $messages,
            $session_uuid,
            $request_id,
            true,
            true,
            'primary',
            $deadline
        );
        if (is_wp_error($result) && $result->get_error_code() === 'upstream_format') {
            $result = self::call(
                self::PRIMARY_URL,
                self::PRIMARY_MODEL,
                $messages,
                $session_uuid,
                $request_id,
                true,
                false,
                'primary',
                $deadline
            );
        }

        if (is_wp_error($result)) {
            $result = self::call(
                self::FALLBACK_URL,
                self::FALLBACK_MODEL,
                $messages,
                $session_uuid,
                $request_id,
                true,
                true,
                'fallback',
                $deadline
            );
            if (is_wp_error($result) && $result->get_error_code() === 'upstream_format') {
                $result = self::call(
                    self::FALLBACK_URL,
                    self::FALLBACK_MODEL,
                    $messages,
                    $session_uuid,
                    $request_id,
                    true,
                    false,
                    'fallback',
                    $deadline
                );
            }
        }

        if (!is_wp_error($result)) {
            self::record_success();
            return $result;
        }

        self::record_failure();
        return new WP_Error('upstream_unavailable', 'Advisor temporarily unavailable.');
    }

    /**
     * @return array|WP_Error
     */
    private static function call(
        string $url,
        string $model,
        array $messages,
        string $session_uuid,
        string $request_id,
        bool $session_header,
        bool $use_json,
        string $log_label,
        float $deadline
    ) {
        $body = array(
            'model'       => $model,
            'messages'    => $messages,
            'temperature' => self::TEMPERATURE,
            'top_p'       => self::TOP_P,
            'max_tokens'  => self::MAX_TOKENS,
        );
        if ($use_json) {
            $body['response_format'] = array('type' => 'json_object');
        }

        $headers = array(
            'Authorization' => 'Bearer ' . (string) ALLSCENTED_AI_KEY,
            'Content-Type'  => 'application/json',
            'Accept'        => 'application/json',
            'User-Agent'    => 'AllScented-Advisor/1.1',
        );
        if ($session_header) {
            $headers['x-opencode-session'] = $session_uuid;
        }

        $remaining = $deadline - microtime(true);
        if ($remaining < 1.0) {
            AllScented_AI_Ledger::log($request_id, $session_uuid, 'upstream', $log_label, 0, 0, 0, 0, 'deadline');
            return new WP_Error('upstream_timeout', 'Advisor temporarily unavailable.');
        }
        $timeout = min(self::TIMEOUT, max(1, (int) ceil($remaining)));
        $connect = min(self::CONNECT_TIMEOUT, $timeout);

        $started = microtime(true);
        $response = wp_remote_post($url, array(
            'timeout'         => $timeout,
            'connect_timeout' => $connect,
            'headers'         => $headers,
            'body'            => wp_json_encode($body),
            'redirection'     => 0,
        ));
        $latency = (int) round((microtime(true) - $started) * 1000);

        if (is_wp_error($response)) {
            AllScented_AI_Ledger::log($request_id, $session_uuid, 'upstream', $log_label, 0, $latency, 0, 0, 'transport');
            return new WP_Error('upstream_transport', 'Advisor temporarily unavailable.');
        }

        $code = (int) wp_remote_retrieve_response_code($response);
        $raw  = (string) wp_remote_retrieve_body($response);

        if ($code < 200 || $code >= 300) {
            AllScented_AI_Ledger::log($request_id, $session_uuid, 'upstream', $log_label, $code, $latency, 0, 0, 'http');
            if ($code === 400 && stripos($raw, 'response_format') !== false) {
                return new WP_Error('upstream_format', 'Advisor temporarily unavailable.');
            }
            return new WP_Error('upstream_http', 'Advisor temporarily unavailable.');
        }

        $data = json_decode($raw, true);
        if (!is_array($data)) {
            AllScented_AI_Ledger::log($request_id, $session_uuid, 'upstream', $log_label, $code, $latency, 0, 0, 'shape');
            return new WP_Error('upstream_shape', 'Advisor temporarily unavailable.');
        }

        $content = self::extract_content($data);
        if ($content === '') {
            AllScented_AI_Ledger::log($request_id, $session_uuid, 'upstream', $log_label, $code, $latency, 0, 0, 'empty');
            return new WP_Error('upstream_empty', 'Advisor temporarily unavailable.');
        }

        $usage = self::normalize_usage($data);
        AllScented_AI_Ledger::log(
            $request_id,
            $session_uuid,
            'upstream',
            $log_label,
            $code,
            $latency,
            (int) $usage['prompt_tokens'],
            (int) $usage['completion_tokens'],
            'ok'
        );

        return array(
            'content' => $content,
            'usage'   => $usage,
            'model'   => $model,
        );
    }

    private static function extract_content(array $data): string {
        $content = $data['choices'][0]['message']['content'] ?? '';
        if (is_string($content)) {
            return trim($content);
        }
        if (is_array($content)) {
            $parts = array();
            foreach ($content as $part) {
                if (is_string($part)) {
                    $parts[] = $part;
                } elseif (is_array($part) && isset($part['text']) && is_string($part['text'])) {
                    $parts[] = $part['text'];
                }
            }
            return trim(implode('', $parts));
        }
        return '';
    }

    /** @return array{prompt_tokens:int,completion_tokens:int,total_tokens:int} */
    private static function normalize_usage(array $data): array {
        $usage = isset($data['usage']) && is_array($data['usage']) ? $data['usage'] : array();
        $in    = (int) ($usage['prompt_tokens'] ?? $usage['input_tokens'] ?? 0);
        $out   = (int) ($usage['completion_tokens'] ?? $usage['output_tokens'] ?? 0);
        if ($in < 0) {
            $in = 0;
        }
        if ($out < 0) {
            $out = 0;
        }
        return array(
            'prompt_tokens'     => $in,
            'completion_tokens' => $out,
            'total_tokens'      => (int) ($usage['total_tokens'] ?? ($in + $out)),
        );
    }

    public static function estimate_usage(array $messages, string $reply): array {
        $chars = 0;
        foreach ($messages as $message) {
            $chars += strlen((string) ($message['content'] ?? ''));
        }
        $in  = max(1, (int) ceil($chars / 3.5));
        $out = max(1, (int) ceil(strlen($reply) / 3.5));
        return array(
            'prompt_tokens'     => $in,
            'completion_tokens' => $out,
            'total_tokens'      => $in + $out,
        );
    }

    public static function cost_micros(array $usage, string $model): int {
        $in  = (int) ($usage['prompt_tokens'] ?? 0);
        $out = (int) ($usage['completion_tokens'] ?? 0);

        if (strpos($model, 'deepseek') !== false) {
            $in_price  = 0.15;
            $out_price = 0.60;
            $hour      = (int) gmdate('G');
            $dow       = (int) gmdate('N');
            $peak      = $dow <= 5 && (($hour >= 1 && $hour < 4) || ($hour >= 6 && $hour < 10));
            $mult      = $peak ? 2 : 1;
        } else {
            $in_price  = 0.15;
            $out_price = 0.50;
            $mult      = 1;
        }

        $usd = (($in / 1000000) * $in_price + ($out / 1000000) * $out_price) * $mult;
        return (int) round($usd * 1000000);
    }

    public static function build_messages(string $persona, array $history, string $message): array {
        $system = self::read_text(ALLSCENTED_AI_DIR . '/prompts/' . $persona . '.md');
        if ($system === '') {
            $system = 'You are an AllScented fragrance advisor. Ask one concrete question at a time and stay in role.';
        }

        $knowledge = self::read_text(ALLSCENTED_AI_DIR . '/knowledge/' . $persona . '.md');
        if ($knowledge !== '') {
            $system .= "\n\nKNOWLEDGE_CARD:\n" . $knowledge;
        }

        $whitelist = self::product_whitelist();
        $system   .= "\n\n" . self::product_block($whitelist);

        // The UI renders this fixed line before the first user message. Tell the
        // model it is already on screen so it continues instead of repeating it.
        $greeting = AllScented_AI_Config::greeting($persona);
        if ($greeting !== '') {
            $system .= "\n\nOPENING_LINE_ALREADY_SHOWN (do not repeat or paraphrase this as a greeting):\n" . $greeting;
        }
        $system   .= "\n\nOUTPUT_REMINDER: Return exactly one JSON object with reply, options, product_ids, product_slugs, reason, done, safety_flag. No prose outside JSON.";

        $messages = array(array('role' => 'system', 'content' => $system));
        foreach ($history as $row) {
            $role = (string) ($row['role'] ?? '');
            if (!in_array($role, array('user', 'assistant'), true)) {
                continue;
            }
            $content = (string) ($row['content'] ?? '');
            if ($content === '') {
                continue;
            }
            $messages[] = array('role' => $role, 'content' => $content);
        }
        $messages[] = array('role' => 'user', 'content' => $message);
        return $messages;
    }

    private static function read_text(string $path): string {
        if (!is_readable($path)) {
            return '';
        }
        $text = (string) file_get_contents($path);
        return trim($text);
    }

    public static function product_whitelist(): array {
        $cached = get_transient('allscented_ai_whitelist');
        if (is_array($cached)) {
            return $cached;
        }

        $out = array();
        if (!class_exists('WP_Query')) {
            return $out;
        }

        $query = new WP_Query(array(
            'post_type'      => 'product',
            'post_status'    => 'publish',
            'posts_per_page' => 200,
            'orderby'        => 'menu_order date',
            'order'          => 'ASC',
            'no_found_rows'  => true,
        ));

        foreach ($query->posts as $post) {
            $id = (int) $post->ID;
            $categories = function_exists('wp_get_post_terms')
                ? wp_get_post_terms($id, 'product_cat', array('fields' => 'names'))
                : array();
            $out[$id] = array(
                'id'       => $id,
                'slug'     => (string) $post->post_name,
                'name'     => function_exists('get_the_title') ? get_the_title($id) : (string) $post->post_title,
                'category' => array_map('strval', is_array($categories) ? $categories : array()),
            );
        }

        set_transient('allscented_ai_whitelist', $out, 600);
        return $out;
    }

    private static function product_block(array $whitelist): string {
        $lines = array('PRODUCT_WHITELIST (server-generated; no prices):');
        if (!$whitelist) {
            $lines[] = '- (catalog unavailable)';
            return implode("\n", $lines);
        }
        foreach ($whitelist as $product) {
            $lines[] = sprintf(
                '- id=%d | slug=%s | name=%s | category=%s',
                (int) $product['id'],
                (string) $product['slug'],
                (string) $product['name'],
                implode(',', (array) $product['category'])
            );
        }
        return implode("\n", $lines);
    }

    public static function hydrate_products(array $ids, array $whitelist): array {
        $out = array();
        foreach ($ids as $id) {
            $id = (int) $id;
            if (!isset($whitelist[$id])) {
                continue;
            }
            $out[] = array(
                'id'   => $id,
                'name' => (string) $whitelist[$id]['name'],
                'link' => function_exists('get_permalink') ? (string) get_permalink($id) : '',
            );
        }
        return $out;
    }

    /**
     * @return array|WP_Error
     */
    public static function parse_output(string $content, array $whitelist) {
        $clean = trim($content);
        $clean = (string) preg_replace('/^```(?:json)?\s*|\s*```$/i', '', $clean);
        $data  = json_decode($clean, true);

        if (!is_array($data)) {
            $start = strpos($clean, '{');
            $end   = strrpos($clean, '}');
            if ($start !== false && $end !== false && $end > $start) {
                $data = json_decode(substr($clean, $start, $end - $start + 1), true);
            }
        }

        // A chatty model can still be useful: treat plain text as the reply.
        if (!is_array($data)) {
            $plain = trim($clean);
            if ($plain === '') {
                return new WP_Error('invalid_output', 'Empty advisor reply.');
            }
            return array(
                'reply'       => self::clean_reply($plain),
                'options'     => array(),
                'product_ids' => array(),
                'reason'      => '',
                'done'        => false,
                'safety_flag' => 'none',
                'plain'       => true,
            );
        }

        $reply = self::clean_reply((string) ($data['reply'] ?? ''));
        if ($reply === '') {
            return new WP_Error('invalid_output', 'Empty advisor reply.');
        }

        $options = array();
        foreach ((array) ($data['options'] ?? array()) as $option) {
            if (!is_array($option)) {
                continue;
            }
            $label = self::clean_label((string) ($option['label'] ?? ''));
            if ($label === '') {
                continue;
            }
            $value = sanitize_key((string) ($option['value'] ?? ''));
            if ($value === '') {
                $value = sanitize_key($label);
            }
            $options[] = array('label' => $label, 'value' => $value);
            if (count($options) >= 4) {
                break;
            }
        }

        $ids = array();
        foreach ((array) ($data['product_ids'] ?? array()) as $id) {
            $id = (int) $id;
            if ($id > 0 && isset($whitelist[$id])) {
                $ids[] = $id;
            }
            if (count($ids) >= 3) {
                break;
            }
        }
        foreach ((array) ($data['product_slugs'] ?? array()) as $slug) {
            $slug = sanitize_title((string) $slug);
            foreach ($whitelist as $id => $product) {
                if ($product['slug'] === $slug && !in_array((int) $id, $ids, true)) {
                    $ids[] = (int) $id;
                    break;
                }
            }
            if (count($ids) >= 3) {
                break;
            }
        }

        $flag = (string) ($data['safety_flag'] ?? 'none');
        if (!in_array($flag, array('none', 'medical', 'crisis', 'minor', 'pii'), true)) {
            $flag = 'none';
        }

        return array(
            'reply'       => $reply,
            'options'     => $options,
            'product_ids' => array_values(array_unique($ids)),
            'reason'      => AllScented_AI_Text::substr(self::clean_reply((string) ($data['reason'] ?? '')), 0, 400),
            'done'        => !empty($data['done']),
            'safety_flag' => $flag,
            'plain'       => false,
        );
    }

    private static function clean_reply(string $text): string {
        if (function_exists('wp_strip_all_tags')) {
            $text = wp_strip_all_tags($text);
        } else {
            $text = strip_tags($text);
        }
        $text = trim($text);
        return AllScented_AI_Text::substr($text, 0, 2000);
    }

    private static function clean_label(string $text): string {
        if (function_exists('sanitize_text_field')) {
            $text = sanitize_text_field($text);
        } else {
            $text = trim(strip_tags($text));
        }
        return AllScented_AI_Text::substr($text, 0, 60);
    }

    private static function circuit_open(): bool {
        return (int) get_transient('allscented_ai_circuit_until') > time();
    }

    private static function record_success(): void {
        delete_transient('allscented_ai_circuit_fail');
        delete_transient('allscented_ai_circuit_until');
    }

    private static function record_failure(): void {
        $fails = (int) get_transient('allscented_ai_circuit_fail') + 1;
        set_transient('allscented_ai_circuit_fail', $fails, 600);
        if ($fails >= 5) {
            set_transient('allscented_ai_circuit_until', time() + 600, 600);
        }
    }
}
