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

    public static function build_messages(string $persona, array $history, string $message, int $turn = 0, int $max_rounds = 0, ?array $tarot = null): array {
        $system = self::read_text(ALLSCENTED_AI_DIR . '/prompts/' . $persona . '.md');
        if ($system === '') {
            $system = 'You are an AllScented fragrance advisor. Ask one concrete question at a time and stay in role.';
        }

        $knowledge = self::read_text(ALLSCENTED_AI_DIR . '/knowledge/' . $persona . '.md');
        if ($knowledge !== '') {
            $system .= "\n\nKNOWLEDGE_CARD:\n" . $knowledge;
        }

        if ($persona === 'echo' && is_array($tarot) && !empty($tarot['id'])) {
            $system .= "\n\nDRAWN_CARD_CONTEXT (server-selected; fixed for this whole session):\n"
                . AllScented_AI_Tarot::context_block($tarot);
            $system .= "\nUse only this card. Never draw, rename, replace, or add another card, and never invent card meanings. "
                . "Ground the reading in its keywords and upright text, and connect it to the user's own words from the conversation. "
                . "The card face is already visible in the interface.";
            if ($turn === 1) {
                $system .= "\nFIRST_REPLY: Name " . (string) $tarot['name'] . " in the first sentence and make it the frame of the reading. "
                    . "Do not wait for later turns to introduce the card.";
            }
        }

        $whitelist = self::product_whitelist();
        $system   .= "\n\n" . self::product_block($whitelist);

        // The UI renders this fixed line before the first user message. Tell the
        // model it is already on screen so it continues instead of repeating it.
        $greeting = AllScented_AI_Config::greeting($persona, $persona === 'echo' ? 'en' : null);
        if ($greeting !== '') {
            $system .= "\n\nOPENING_LINE_ALREADY_SHOWN (do not repeat or paraphrase this as a greeting):\n" . $greeting;
        }
        $output_fields = 'reply, options, product_ids, product_slugs, reason, done, safety_flag';
        if ($persona === 'echo' && is_array($tarot) && !empty($tarot['id'])) {
            $output_fields = 'reply, card_id, options, product_ids, product_slugs, reason, done, safety_flag';
        }
        $system   .= "\n\nOUTPUT_REMINDER: Return exactly one JSON object with " . $output_fields . ". No prose outside JSON. If you recommend products, put their exact PRODUCT_WHITELIST IDs in product_ids, their exact names in reply, and never put JSON inside the reply string.";
        if ($turn > 0 && $max_rounds > 0 && $turn >= $max_rounds) {
            $system .= "\n\nFINAL_TURN: This is the user's last turn. If you recommend any product, product_ids must contain 1-3 exact IDs from PRODUCT_WHITELIST and reply must name those products. If no whitelist product fits, say so plainly and leave product_ids empty.";
        }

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
        $clean = trim((string) preg_replace('/^\xEF\xBB\xBF/', '', $content));
        $data  = self::decode_json_candidate($clean);

        // A response cut at max_tokens often still contains a complete reply
        // string. Recover the visible fields instead of falling back to the raw
        // JSON text (the v1.11.0 bubble bug).
        if (!is_array($data)) {
            $data = self::recover_json_fields($clean);
        }

        // Plain prose is still allowed, but never when it is actually a JSON
        // envelope the parser failed to decode.
        if (!is_array($data)) {
            $plain = trim((string) preg_replace('/^\s*```(?:json)?\s*|\s*```\s*$/i', '', $clean));
            if ($plain === '' || self::looks_like_json_envelope($plain)) {
                return new WP_Error('invalid_output', 'Empty advisor reply.');
            }
            return array(
                'reply'       => self::clean_reply($plain),
                'card_id'     => '',
                'options'     => array(),
                'product_ids' => array(),
                'reason'      => '',
                'done'        => false,
                'safety_flag' => 'none',
                'plain'       => true,
            );
        }

        $reply_value = $data['reply'] ?? $data['message'] ?? '';
        if (!is_string($reply_value)) {
            $reply_value = '';
        }
        if (self::looks_like_json_envelope($reply_value)) {
            $inner = self::decode_json_candidate($reply_value);
            if (!is_array($inner)) {
                $inner = self::recover_json_fields($reply_value);
            }
            if (!is_array($inner) || !isset($inner['reply']) || !is_string($inner['reply'])) {
                return new WP_Error('invalid_output', 'Malformed nested advisor reply.');
            }
            foreach (array('card_id', 'options', 'product_ids', 'product_slugs', 'reason', 'done', 'safety_flag') as $key) {
                if ((!isset($data[$key]) || $data[$key] === array() || $data[$key] === '') && isset($inner[$key])) {
                    $data[$key] = $inner[$key];
                }
            }
            $reply_value = $inner['reply'];
        }
        $reply = self::clean_reply($reply_value);
        if ($reply === '' || self::looks_like_json_envelope($reply)) {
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

        $scan = $reply . ' ' . (string) ($data['reason'] ?? '');
        $ids  = self::resolve_product_ids($data, $scan, $whitelist);

        $flag = (string) ($data['safety_flag'] ?? 'none');
        if (!in_array($flag, array('none', 'medical', 'crisis', 'minor', 'pii'), true)) {
            $flag = 'none';
        }

        return array(
            'reply'       => $reply,
            'card_id'     => self::clean_card_id($data['card_id'] ?? ''),
            'options'     => $options,
            'product_ids' => array_values(array_unique($ids)),
            'reason'      => AllScented_AI_Text::substr(self::clean_reply((string) ($data['reason'] ?? '')), 0, 400),
            'done'        => !empty($data['done']),
            'safety_flag' => $flag,
            'plain'       => false,
        );
    }

    /** @return array<string, mixed>|null */
    private static function decode_json_candidate(string $text): ?array {
        $trimmed = trim($text);
        if ($trimmed === '') {
            return null;
        }

        $candidates = array($trimmed);
        $unfenced   = (string) preg_replace('/^\s*```(?:json)?\s*/i', '', $trimmed);
        $unfenced   = trim((string) preg_replace('/\s*```\s*$/i', '', $unfenced));
        if ($unfenced !== '' && $unfenced !== $trimmed) {
            $candidates[] = $unfenced;
        }
        $object = self::extract_json_container($trimmed, '{', '}');
        if ($object !== '') {
            $candidates[] = $object;
        }

        foreach (array_unique($candidates) as $candidate) {
            $data = json_decode($candidate, true);
            if (is_array($data)) {
                return $data;
            }
            $repaired = self::escape_json_control_chars($candidate);
            if ($repaired !== $candidate) {
                $data = json_decode($repaired, true);
                if (is_array($data)) {
                    return $data;
                }
            }
        }
        return null;
    }

    private static function extract_json_container(string $text, string $open, string $close): string {
        $start = strpos($text, $open);
        if ($start === false) {
            return '';
        }

        $depth    = 0;
        $in_string = false;
        $escaped  = false;
        $length   = strlen($text);
        for ($i = $start; $i < $length; $i++) {
            $ch = $text[$i];
            if ($in_string) {
                if ($escaped) {
                    $escaped = false;
                } elseif ($ch === '\\') {
                    $escaped = true;
                } elseif ($ch === '"') {
                    $in_string = false;
                }
                continue;
            }
            if ($ch === '"') {
                $in_string = true;
            } elseif ($ch === $open) {
                $depth++;
            } elseif ($ch === $close) {
                $depth--;
                if ($depth === 0) {
                    return substr($text, $start, $i - $start + 1);
                }
            }
        }
        return substr($text, $start);
    }

    /**
     * Models occasionally emit literal newlines inside JSON strings. Escape
     * control bytes only while inside a string, leaving the rest intact.
     */
    private static function escape_json_control_chars(string $json): string {
        $out       = '';
        $in_string = false;
        $escaped   = false;
        $length    = strlen($json);
        for ($i = 0; $i < $length; $i++) {
            $ch = $json[$i];
            if (!$in_string) {
                $out .= $ch;
                if ($ch === '"') {
                    $in_string = true;
                }
                continue;
            }
            if ($escaped) {
                if ($ch === "\n") {
                    $out .= 'n';
                } elseif ($ch === "\r") {
                    $out .= 'r';
                } elseif ($ch === "\t") {
                    $out .= 't';
                } else {
                    $out .= $ch;
                }
                $escaped = false;
                continue;
            }
            if ($ch === '\\') {
                $out .= $ch;
                $escaped = true;
            } elseif ($ch === '"') {
                $out .= $ch;
                $in_string = false;
            } elseif ($ch === "\n") {
                $out .= '\\n';
            } elseif ($ch === "\r") {
                $out .= '\\r';
            } elseif ($ch === "\t") {
                $out .= '\\t';
            } elseif (ord($ch) < 0x20) {
                $out .= sprintf('\\u%04x', ord($ch));
            } else {
                $out .= $ch;
            }
        }
        return $out;
    }

    /** @return array<string, mixed>|null */
    private static function recover_json_fields(string $text): ?array {
        $start = strpos($text, '{');
        if ($start === false) {
            return null;
        }
        $payload = substr($text, $start);

        $reply = '';
        if (preg_match('/"reply"\s*:\s*"((?:[^"\\\\]|\\\\.)*)(?:"|\z)/su', $payload, $match)) {
            $reply = self::decode_json_string($match[1]);
        }
        if ($reply === '') {
            return null;
        }

        $options = array();
        $opt_pos = strpos($payload, '"options"');
        if ($opt_pos !== false) {
            $array_text = self::extract_json_container(substr($payload, $opt_pos), '[', ']');
            $decoded    = $array_text !== '' ? self::decode_json_candidate($array_text) : null;
            if (is_array($decoded)) {
                foreach ($decoded as $option) {
                    if (!is_array($option)) {
                        continue;
                    }
                    $label = self::clean_label((string) ($option['label'] ?? ''));
                    if ($label === '') {
                        continue;
                    }
                    $value = sanitize_key((string) ($option['value'] ?? ''));
                    $options[] = array('label' => $label, 'value' => $value !== '' ? $value : sanitize_key($label));
                    if (count($options) >= 4) {
                        break;
                    }
                }
            }
        }
        if (!$options && preg_match_all('/"label"\s*:\s*"((?:[^"\\\\]|\\\\.)*)"\s*,\s*"value"\s*:\s*"((?:[^"\\\\]|\\\\.)*)"/su', $payload, $pairs, PREG_SET_ORDER)) {
            foreach ($pairs as $pair) {
                $label = self::clean_label(self::decode_json_string($pair[1]));
                if ($label === '') {
                    continue;
                }
                $value = sanitize_key(self::decode_json_string($pair[2]));
                $options[] = array('label' => $label, 'value' => $value !== '' ? $value : sanitize_key($label));
                if (count($options) >= 4) {
                    break;
                }
            }
        }

        $ids = array();
        if (preg_match('/"product_ids"\s*:\s*\[([^\]]*)/s', $payload, $id_match)) {
            preg_match_all('/\d+/', $id_match[1], $id_values);
            foreach ($id_values[0] as $id) {
                $ids[] = (int) $id;
            }
        }
        $slugs = array();
        if (preg_match('/"product_slugs"\s*:\s*\[([^\]]*)/s', $payload, $slug_match)) {
            preg_match_all('/"((?:[^"\\\\]|\\\\.)*)"/su', $slug_match[1], $slug_values);
            foreach ($slug_values[1] as $slug) {
                $slug = self::decode_json_string($slug);
                if ($slug !== '') {
                    $slugs[] = $slug;
                }
            }
        }

        $done = false;
        if (preg_match('/"done"\s*:\s*(true|false)/i', $payload, $done_match)) {
            $done = strtolower($done_match[1]) === 'true';
        }
        $flag = 'none';
        if (preg_match('/"safety_flag"\s*:\s*"([^"]+)"/i', $payload, $flag_match)) {
            $flag = $flag_match[1];
        }
        $card_id = '';
        if (preg_match('/"card_id"\s*:\s*"([^"]+)"/i', $payload, $card_match)) {
            $card_id = self::clean_card_id($card_match[1]);
        }

        return array(
            'reply'         => $reply,
            'card_id'       => $card_id,
            'options'       => $options,
            'product_ids'   => $ids,
            'product_slugs' => $slugs,
            'done'          => $done,
            'safety_flag'   => $flag,
            'recovered'     => true,
        );
    }

    private static function decode_json_string(string $raw): string {
        $decoded = json_decode('"' . $raw . '"', true);
        if (is_string($decoded)) {
            return $decoded;
        }
        return str_replace(
            array('\\r\\n', '\\n', '\\r', '\\t', '\\"', '\\\\'),
            array("\n", "\n", "\n", "\t", '"', '\\'),
            $raw
        );
    }

    private static function looks_like_json_envelope(string $text): bool {
        $trimmed = ltrim($text);
        if ($trimmed === '') {
            return false;
        }
        $first = substr($trimmed, 0, 1);
        if ($first === '{' || $first === '[') {
            return true;
        }
        if (substr($trimmed, 0, 3) === '```') {
            return true;
        }
        return (bool) preg_match('/"reply"\s*:/', $text);
    }

    private static function resolve_product_ids(array $data, string $scan, array $whitelist): array {
        $ids      = array();
        $slug_map = array();
        $name_map = array();
        foreach ($whitelist as $id => $product) {
            $slug_map[(string) $product['slug']] = (int) $id;
            $name_map[strtolower((string) $product['name'])] = (int) $id;
        }

        $values = array();
        foreach (array('product_ids', 'productIds', 'product_slugs', 'productSlugs', 'products', 'recommended_products', 'recommendations') as $key) {
            if (isset($data[$key]) && is_array($data[$key])) {
                $values = array_merge($values, $data[$key]);
            }
        }
        foreach ($values as $value) {
            self::append_product_value($ids, $value, $whitelist, $slug_map, $name_map);
            if (count($ids) >= 3) {
                return array_values(array_unique($ids));
            }
        }

        // Some replies name the product but omit the machine-readable field.
        foreach ($whitelist as $id => $product) {
            if (count($ids) >= 3) {
                break;
            }
            $name = (string) $product['name'];
            if (strlen($name) >= 3 && stripos($scan, $name) !== false) {
                self::append_product_id($ids, (int) $id, $whitelist);
            }
        }
        return array_values(array_unique($ids));
    }

    private static function append_product_value(array &$ids, $value, array $whitelist, array $slug_map, array $name_map): void {
        if (is_array($value)) {
            foreach (array('id', 'product_id', 'slug', 'name') as $key) {
                if (isset($value[$key])) {
                    self::append_product_value($ids, $value[$key], $whitelist, $slug_map, $name_map);
                }
            }
            return;
        }
        if (is_int($value) || (is_string($value) && ctype_digit(trim($value)))) {
            self::append_product_id($ids, (int) $value, $whitelist);
            return;
        }
        if (!is_string($value)) {
            return;
        }
        $value = trim($value);
        if ($value === '') {
            return;
        }
        if (isset($slug_map[$value])) {
            self::append_product_id($ids, (int) $slug_map[$value], $whitelist);
            return;
        }
        $slug = sanitize_title($value);
        if ($slug !== '' && isset($slug_map[$slug])) {
            self::append_product_id($ids, (int) $slug_map[$slug], $whitelist);
            return;
        }
        $name = strtolower($value);
        if (isset($name_map[$name])) {
            self::append_product_id($ids, (int) $name_map[$name], $whitelist);
        }
    }

    private static function append_product_id(array &$ids, int $id, array $whitelist): void {
        if ($id > 0 && isset($whitelist[$id]) && !in_array($id, $ids, true)) {
            $ids[] = $id;
        }
    }

    private static function clean_reply(string $text): string {
        if (function_exists('wp_strip_all_tags')) {
            $text = wp_strip_all_tags($text);
        } else {
            $text = strip_tags($text);
        }
        $text = trim($text);
        if (strpos($text, "\n") === false && strpos($text, '\\n') !== false) {
            $text = str_replace(array('\\r\\n', '\\n', '\\r'), array("\n", "\n", "\n"), $text);
        }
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

    private static function clean_card_id($value): string {
        if (!is_string($value)) {
            return '';
        }
        $value = strtolower(trim($value));
        return preg_match('/^m(0[0-9]|1[0-9]|2[0-1])$/', $value) ? $value : '';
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
