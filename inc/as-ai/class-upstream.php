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

    public static function build_messages(string $persona, array $history, string $message, int $turn = 0, int $max_rounds = 0, ?array $tarot = null, bool $post_reco = false): array {
        $system = self::read_text(ALLSCENTED_AI_DIR . '/prompts/' . $persona . '.md');
        if ($system === '') {
            $system = 'You are an AllScented fragrance advisor. Ask one concrete question at a time and stay in role.';
        }

        // Knowledge files may carry YAML frontmatter for internal provenance.
        // Strip it before injection so source metadata never reaches the model.
        $knowledge = self::strip_frontmatter(self::read_text(ALLSCENTED_AI_DIR . '/knowledge/' . $persona . '.md'));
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
        $system   .= "\n\n" . self::external_block(self::external_catalog());

        // The UI renders this fixed line before the first user message. Tell the
        // model it is already on screen so it continues instead of repeating it.
        $greeting = AllScented_AI_Config::greeting($persona, $persona === 'echo' ? 'en' : null);
        if ($greeting !== '') {
            $system .= "\n\nOPENING_LINE_ALREADY_SHOWN (do not repeat or paraphrase this as a greeting):\n" . $greeting;
        }
        $output_fields = 'reply, options, product_ids, product_slugs, reason, recommendations, done, safety_flag';
        if ($persona === 'echo' && is_array($tarot) && !empty($tarot['id'])) {
            $output_fields = 'reply, card_id, options, product_ids, product_slugs, reason, recommendations, done, safety_flag';
        }
        $system   .= "\n\nOUTPUT_REMINDER: Return exactly one JSON object with " . $output_fields . ". No prose outside JSON. If you recommend products, put their exact PRODUCT_WHITELIST IDs in product_ids, their exact names in reply, and never put JSON inside the reply string.";
        $system   .= "\n\nRECOMMENDATION_CARDS: Whenever you name a product, also return one entry per product in recommendations: "
            . "[{\"id\":\"<whitelist id or ext-xxx>\",\"reason\":\"one concrete sentence\",\"quote\":\"verbatim phrase from the user, max 80 characters\"}]. "
            . "Use the exact product id, or the exact ext-xxx id from EXTERNAL_CATALOG. Never put ext-xxx ids in product_ids. "
            . "Each reason must name a scent note, format, or use-case detail that fits the user's own words. "
            . "Never use generic filler such as high quality, premium, luxury, best-in-class, or world-class. Never output URLs or prices.";
        $reco_limit = self::recommendation_turn_limit();
        $hit_reco_turn = $turn > 0 && $turn >= $reco_limit;
        $hit_hard_limit = $turn > 0 && $max_rounds > 0 && $turn >= $max_rounds;
        if (!$post_reco && ($hit_reco_turn || $hit_hard_limit)) {
            $system .= "\n\nFINAL_TURN: This is the recommendation turn. Set done=true. Choose 2-3 exact PRODUCT_WHITELIST ids in product_ids and 3-5 EXTERNAL_CATALOG ids in recommendations. Name the picks in reply.";
        } elseif ($post_reco && $hit_hard_limit) {
            $system .= "\n\nFOLLOWUP_CLOSING: The recommendations were already shown. Answer the user's follow-up briefly, then set done=true with an empty product_ids array. Do not introduce new products.";
        }
        if (self::is_recommendation_request($message)) {
            $system .= "\n\nEARLY_RECOMMENDATION_REQUEST: The user asked to stop and see recommendations now. "
                . "Do not ask another question. Set done=true, give a short closing reply, choose 2-3 exact PRODUCT_WHITELIST ids in product_ids, "
                . "and include 3-5 EXTERNAL_CATALOG ids in recommendations. The server renders both sets as cards.";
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

    private static function strip_frontmatter(string $text): string {
        if (preg_match('/\A---\r?\n.*?\r?\n---\r?\n/s', $text, $match)) {
            return trim(substr($text, strlen($match[0])));
        }
        return $text;
    }

    public static function product_whitelist(): array {
        $cached = get_transient('allscented_ai_whitelist_v2');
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
            $categories = array_values(array_filter(array_map('strval', is_array($categories) ? $categories : array())));
            $product    = function_exists('wc_get_product') ? wc_get_product($id) : null;
            $out[$id] = array(
                'id'       => $id,
                'slug'     => (string) $post->post_name,
                'name'     => function_exists('get_the_title') ? get_the_title($id) : (string) $post->post_title,
                'category' => $categories,
                'notes'    => self::product_notes($id, $product, $categories),
            );
        }

        set_transient('allscented_ai_whitelist_v2', $out, 600);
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
                '- id=%d | slug=%s | name=%s | category=%s | notes=%s',
                (int) $product['id'],
                (string) $product['slug'],
                (string) $product['name'],
                implode(',', (array) $product['category']),
                implode(',', (array) ($product['notes'] ?? array()))
            );
        }
        return implode("\n", $lines);
    }

    public static function hydrate_products(array $ids, array $whitelist, array $recommendations = array(), string $quote_fallback = '', string $user_text = ''): array {
        $out = array();
        foreach ($ids as $id) {
            $id = (int) $id;
            if (!isset($whitelist[$id])) {
                continue;
            }
            $product = $whitelist[$id];
            $name    = (string) $product['name'];
            $rec     = self::recommendation_for($recommendations, (string) $id, (string) ($product['slug'] ?? ''), $name);
            $reason  = self::clean_reason((string) ($rec['reason'] ?? ''));
            if ($reason === '') {
                $reason = self::internal_fallback_reason($product, $quote_fallback);
            }
            $quote = self::quote_for_card((string) ($rec['quote'] ?? ''), $user_text, $quote_fallback);
            $wc    = function_exists('wc_get_product') ? wc_get_product($id) : null;
            $image = '';
            if ($wc && method_exists($wc, 'get_image_id') && function_exists('wp_get_attachment_image_url')) {
                $image_id = (int) $wc->get_image_id();
                if ($image_id > 0) {
                    $image = (string) wp_get_attachment_image_url($image_id, 'woocommerce_thumbnail');
                }
            }
            $price = '';
            if ($wc && method_exists($wc, 'get_price_html')) {
                $price = trim((string) wp_strip_all_tags((string) $wc->get_price_html()));
                if ($price !== '' && function_exists('html_entity_decode')) {
                    $price = html_entity_decode($price, ENT_QUOTES, 'UTF-8');
                }
                $price = trim((string) preg_replace('/\s+/u', ' ', $price));
            }
            $out[] = array(
                'id'        => $id,
                'type'      => 'internal',
                'source'    => 'internal',
                'brand'     => 'AllScented',
                'name'      => $name,
                'link'      => function_exists('get_permalink') ? (string) get_permalink($id) : '',
                'image'     => $image,
                'image_alt' => $name,
                'price'     => $price,
                'reason'    => $reason,
                'quote'     => $quote,
                'notes'     => array_values((array) ($product['notes'] ?? array())),
                'category'  => array_values((array) ($product['category'] ?? array())),
            );
        }
        return $out;
    }

    /** @return array<int, string> */
    private static function product_notes(int $id, $product, array $categories): array {
        $notes = array();
        foreach ($categories as $category) {
            self::push_note($notes, $category);
        }

        if ($product && method_exists($product, 'get_attributes')) {
            foreach ((array) $product->get_attributes() as $attribute) {
                if (!is_object($attribute)) {
                    continue;
                }
                if (method_exists($attribute, 'get_terms')) {
                    $terms = $attribute->get_terms();
                    if (is_array($terms)) {
                        foreach ($terms as $term) {
                            if (is_object($term) && isset($term->name)) {
                                self::push_note($notes, (string) $term->name);
                            } elseif (is_string($term)) {
                                self::push_note($notes, $term);
                            }
                        }
                    }
                }
                if (method_exists($attribute, 'get_options')) {
                    foreach ((array) $attribute->get_options() as $option) {
                        if (is_string($option) && $option !== '' && !ctype_digit($option)) {
                            self::push_note($notes, $option);
                        }
                    }
                }
            }
        }

        if (function_exists('wp_get_post_terms')) {
            $tags = wp_get_post_terms($id, 'product_tag', array('fields' => 'names'));
            if (is_array($tags)) {
                foreach ($tags as $tag) {
                    self::push_note($notes, (string) $tag);
                }
            }
        }

        return array_slice(array_values(array_filter($notes, function ($note) {
            $low = strtolower((string) $note);
            return $low !== '' && $low !== 'uncategorized' && $low !== 'uncategorised';
        })), 0, 10);
    }

    /** @param array<int, string> $notes */
    private static function push_note(array &$notes, string $note): void {
        $note = trim((string) preg_replace('/\s+/u', ' ', $note));
        if ($note === '') {
            return;
        }
        $needle = strtolower($note);
        foreach ($notes as $existing) {
            if (strtolower((string) $existing) === $needle) {
                return;
            }
        }
        $notes[] = $note;
    }

    /** @return array<int, array<string, mixed>> */
    public static function external_catalog(): array {
        static $catalog = null;
        if (is_array($catalog)) {
            return $catalog;
        }

        $path = ALLSCENTED_AI_DIR . '/data/external-catalog.json';
        if (!is_readable($path)) {
            $catalog = array();
            return $catalog;
        }
        $data = json_decode((string) file_get_contents($path), true);
        if (!is_array($data)) {
            $catalog = array();
            return $catalog;
        }

        $rows = isset($data['items']) && is_array($data['items']) ? $data['items'] : $data;
        $out = array();
        foreach ($rows as $row) {
            if (!is_array($row) || empty($row['id']) || empty($row['brand']) || empty($row['name']) || empty($row['url'])) {
                continue;
            }
            $confidence = strtolower(trim((string) ($row['confidence'] ?? 'verified')));
            if ($confidence === 'unverified') {
                continue;
            }

            $price = isset($row['price_usd']) && is_numeric($row['price_usd']) ? (float) $row['price_usd'] : 0.0;
            $tier = strtolower(trim((string) ($row['tier'] ?? '')));
            if (!in_array($tier, array('low', 'mid', 'high'), true)) {
                $tier = self::external_tier_from_price($price);
            }

            $brand = trim((string) $row['brand']);
            $notes = array_values(array_filter(array_map('strval', (array) ($row['notes'] ?? array())), 'strlen'));
            $mood = array_values(array_filter(array_map('strval', (array) ($row['mood'] ?? array())), 'strlen'));
            $occasion = array_values(array_filter(array_map('strval', (array) ($row['occasion'] ?? array())), 'strlen'));
            $format = strtolower(trim((string) ($row['format'] ?? '')));
            $family = strtolower(trim((string) ($row['scent_family'] ?? '')));
            $tags = array_values(array_filter(array_map('strval', (array) ($row['tags'] ?? array())), 'strlen'));
            if (!$tags) {
                foreach (array_merge($mood, $occasion, array($family, $format)) as $tag) {
                    $tag = strtolower(trim((string) $tag));
                    if ($tag !== '' && !in_array($tag, $tags, true)) {
                        $tags[] = $tag;
                    }
                }
            }

            $color = isset($row['brand_color']) && preg_match('/^#[0-9a-f]{6}$/i', (string) $row['brand_color'])
                ? (string) $row['brand_color']
                : self::external_brand_color($brand);

            $out[] = array(
                'id'            => (string) $row['id'],
                'brand'         => $brand,
                'name'          => (string) $row['name'],
                'retailer'      => (string) ($row['retailer'] ?? 'Amazon'),
                'category'      => array_values(array_map('strval', (array) ($row['category'] ?? array()))),
                'notes'         => $notes,
                'url'           => (string) $row['url'],
                'affiliate_url' => (string) ($row['affiliate_url'] ?? ''),
                'tags'          => $tags,
                'brand_color'   => $color,
                'price_usd'     => $price,
                'price_label'   => (string) ($row['price_label'] ?? ''),
                'tier'          => $tier,
                'format'        => $format,
                'scent_family'  => $family,
                'mood'          => $mood,
                'occasion'      => $occasion,
                'why_hint'      => trim((string) ($row['why_hint'] ?? '')),
                'charity'       => self::external_normalize_charity($row['charity'] ?? null),
                'confidence'    => 'verified',
            );
        }
        $catalog = $out;
        return $catalog;
    }

    private static function external_tier_from_price(float $price): string {
        if ($price <= 0) {
            return 'mid';
        }
        if ($price <= 60) {
            return 'low';
        }
        if ($price <= 150) {
            return 'mid';
        }
        return 'high';
    }

    /** @return array<string, string>|null */
    private static function external_normalize_charity($value): ?array {
        if (!is_array($value)) {
            return null;
        }
        $program     = trim((string) ($value['program'] ?? ''));
        $beneficiary = trim((string) ($value['beneficiary'] ?? ''));
        $claim       = trim((string) ($value['claim'] ?? ''));
        $url         = self::safe_http_url((string) ($value['url'] ?? ''));
        if ($program === '' || $beneficiary === '' || $claim === '' || $url === '') {
            return null;
        }
        return array(
            'program'     => $program,
            'beneficiary' => $beneficiary,
            'url'         => $url,
            'claim'       => $claim,
        );
    }

    private static function external_brand_color(string $brand): string {
        $palette = array('#4f6b52', '#7a2230', '#b7ab97', '#2f7d5b', '#5f6f52', '#7b3f2e', '#1c1c1c', '#d8cbb8');
        if ($brand === '') {
            return '#1c1c1c';
        }
        $index = (int) (crc32(strtolower($brand)) % count($palette));
        return $palette[$index];
    }

    private static function external_block(array $catalog): string {
        $lines = array(
            'EXTERNAL_CATALOG (partner products; the server scores, selects, and renders their cards):',
            'RULES: Never output product URLs in your reply. Quote price_label exactly as written; never convert, total, discount, or invent a price or availability claim.',
            'FIELDS: id | brand | name | tier | price_label | scent_family | notes | mood | occasion | why_hint | charity?',
        );
        if (!$catalog) {
            $lines[] = '- (partner catalog unavailable)';
            return implode("\n", $lines);
        }
        foreach ($catalog as $item) {
            $charity = 'none';
            if (!empty($item['charity'])) {
                $charity = $item['charity']['program'] . ' [' . $item['charity']['beneficiary'] . '] - ' . $item['charity']['claim'];
            }
            $lines[] = '- ' . implode(' | ', array(
                (string) $item['id'],
                (string) $item['brand'],
                (string) $item['name'],
                (string) $item['tier'],
                (string) $item['price_label'],
                (string) $item['scent_family'],
                implode(', ', (array) $item['notes']),
                implode(', ', (array) $item['mood']),
                implode(', ', (array) $item['occasion']),
                (string) $item['why_hint'],
                $charity,
            ));
        }
        return implode("\n", $lines);
    }

    /** Recommendation turn. Ten intake turns by default, overridable via ALLSCENTED_AI_RECO_TURN. */
    public static function recommendation_turn_limit(): int {
        $limit = defined('ALLSCENTED_AI_RECO_TURN') ? (int) ALLSCENTED_AI_RECO_TURN : 10;
        return max(1, $limit);
    }

    public static function is_recommendation_request(string $message): bool {
        $text = strtolower(trim((string) preg_replace('/\s+/u', ' ', $message)));
        if ($text === '') {
            return false;
        }
        return (bool) preg_match(
            '/(?:that.?s enough|i.?m done|enough questions|no more questions|stop asking|wrap (?:it )?up|'
            . 'just (?:give me )?(?:the )?recommend|show me (?:the )?recommend|show me (?:the )?scents|'
            . 'show me scents now|just show me (?:the )?scents|what (?:do|would) you recommend|'
            . 'what do you suggest|give me (?:your )?recommend|ready for (?:a |the )?recommend|skip (?:the )?questions|'
            . '直接(?:给|推荐)|推荐什么|有什么推荐|给我推荐|不用问了|别问了|够了|就到这里)/u',
            $text
        );
    }

    public static function conversation_text(array $history, string $message): string {
        $parts = array();
        foreach (array_slice($history, -8) as $row) {
            if ((string) ($row['role'] ?? '') !== 'user') {
                continue;
            }
            $content = trim((string) ($row['content'] ?? ''));
            if ($content !== '') {
                $parts[] = $content;
            }
        }
        if ($message !== '') {
            $parts[] = $message;
        }
        return strtolower((string) preg_replace('/\s+/u', ' ', implode(' ', $parts)));
    }

    public static function quote_from_conversation(array $history, string $message): string {
        $texts = array();
        foreach ($history as $row) {
            if ((string) ($row['role'] ?? '') === 'user') {
                $texts[] = (string) ($row['content'] ?? '');
            }
        }
        if ($message !== '') {
            $texts[] = $message;
        }
        if (!$texts) {
            return '';
        }

        $fallback = '';
        for ($i = count($texts) - 1; $i >= 0; $i--) {
            $snippet = self::quote_snippet($texts[$i]);
            if ($snippet === '') {
                continue;
            }
            if ($fallback === '') {
                $fallback = $snippet;
            }
            if (!self::is_recommendation_request($texts[$i])) {
                return $snippet;
            }
        }
        return $fallback;
    }

    private static function quote_snippet(string $text): string {
        $text = trim((string) preg_replace('/\s+/u', ' ', strip_tags($text)));
        if ($text === '') {
            return '';
        }
        $snippet = AllScented_AI_Text::substr($text, 0, 80);
        if ($snippet !== $text) {
            $space = strrpos($snippet, ' ');
            if ($space !== false && $space > 36) {
                $snippet = AllScented_AI_Text::substr($snippet, 0, $space);
            }
        }
        return trim($snippet, " \t\n\r\0\x0B\"'“”‘’");
    }

    private static function quote_for_card(string $candidate, string $user_text, string $fallback): string {
        $candidate = self::clean_quote($candidate);
        if ($candidate !== '' && ($user_text === '' || stripos($user_text, $candidate) !== false)) {
            return $candidate;
        }
        $fallback = self::clean_quote($fallback);
        return $fallback;
    }

    private static function clean_quote(string $quote): string {
        $quote = trim((string) preg_replace('/\s+/u', ' ', strip_tags($quote)));
        $quote = trim($quote, " \t\n\r\0\x0B\"'“”‘’");
        return AllScented_AI_Text::substr($quote, 0, 80);
    }

    private static function clean_reason(string $reason): string {
        $reason = trim((string) preg_replace('/\s+/u', ' ', strip_tags($reason)));
        if ($reason === '') {
            return '';
        }
        if (preg_match('/\b(?:high[- ]quality|premium|luxury|top[- ]notch|best[- ]in[- ]class|world[- ]class|best quality|exceptional quality)\b/i', $reason)) {
            return '';
        }
        if (strlen($reason) < 18) {
            return '';
        }
        return AllScented_AI_Text::substr($reason, 0, 220);
    }

    private static function internal_fallback_reason(array $product, string $quote): string {
        $notes    = array_values((array) ($product['notes'] ?? array()));
        $categories = array_values((array) ($product['category'] ?? array()));
        $category = isset($categories[0]) ? (string) $categories[0] : '';
        $noteText = implode(', ', array_slice($notes, 0, 3));
        if ($noteText !== '') {
            return sprintf(
                'Its %s notes make it the closest match for the %s setting you described.',
                $noteText,
                $category !== '' ? strtolower($category) : 'daily'
            );
        }
        return sprintf('This %s pick is the closest available match for the details you described.', $category !== '' ? strtolower($category) : 'scent');
    }

    private static function external_fallback_reason(array $item, string $quote): string {
        $notes  = implode(', ', array_slice((array) $item['notes'], 0, 3));
        $format = self::external_format($item);
        if ($notes !== '') {
            return sprintf('The %s notes make this %s a direct match for the details you described.', $notes, $format);
        }
        return sprintf('This %s matches the format and mood you described.', $format);
    }

    private static function external_format(array $item): string {
        $name = strtolower((string) $item['name']);
        $tags = array_map('strtolower', (array) $item['tags']);
        if (strpos($name, 'candle') !== false) {
            return 'candle';
        }
        if (in_array('refill', $tags, true)) {
            return 'refill';
        }
        if (in_array('flameless', $tags, true) || strpos($name, 'diffuser') !== false) {
            return 'flameless diffuser';
        }
        if (in_array('personal', array_map('strtolower', (array) $item['category']), true)) {
            return 'wearable fragrance';
        }
        return 'room scent';
    }

    /** @return array<int, array<string, string>> */
    private static function recommendation_list(array $recommendations): array {
        $out = array();
        foreach ($recommendations as $rec) {
            if (is_array($rec)) {
                $out[] = $rec;
            }
        }
        return $out;
    }

    /** @return array<string, string> */
    private static function recommendation_for(array $recommendations, string $id, string $slug, string $name): array {
        $id   = strtolower($id);
        $slug = strtolower($slug);
        $name = strtolower($name);
        foreach (self::recommendation_list($recommendations) as $rec) {
            $key = strtolower((string) ($rec['id'] ?? ''));
            if ($key !== '' && ($key === $id || $key === $slug || $key === $name)) {
                return $rec;
            }
        }
        return array();
    }

    public static function has_external_recommendation(array $recommendations): bool {
        foreach (self::recommendation_list($recommendations) as $rec) {
            if (stripos((string) ($rec['id'] ?? ''), 'ext-') === 0) {
                return true;
            }
        }
        return false;
    }

    /** @return array<int, int> */
    public static function match_internal(string $persona, array $history, string $message, array $whitelist, array $exclude = array(), int $max = 3): array {
        $text    = self::conversation_text($history, $message);
        $groups  = self::keyword_groups();
        $weights = self::persona_category_weights($persona);
        $scored  = array();
        $order   = 0;
        foreach ($whitelist as $id => $product) {
            $id = (int) $id;
            if (in_array($id, $exclude, true)) {
                continue;
            }
            $categories = array_map('strtolower', (array) ($product['category'] ?? array()));
            $notes      = array_map('strtolower', (array) ($product['notes'] ?? array()));
            $hay        = strtolower(implode(' ', array_merge($categories, $notes, array((string) ($product['name'] ?? ''), (string) ($product['slug'] ?? '')))));
            $score      = 0;
            foreach ($weights as $category => $weight) {
                foreach ($categories as $value) {
                    if ($value !== '' && strpos($value, $category) !== false) {
                        $score += $weight;
                    }
                }
            }
            foreach ($notes as $note) {
                if ($note !== '' && strpos($text, $note) !== false) {
                    $score += 7;
                }
            }
            foreach ($groups as $group => $words) {
                if (self::text_has_any($text, $words) && self::text_has_any($hay, $words)) {
                    $score += 5;
                }
            }
            $scored[] = array('id' => $id, 'score' => $score, 'order' => $order++);
        }
        usort($scored, function ($a, $b) {
            if ($a['score'] === $b['score']) {
                return $a['order'] <=> $b['order'];
            }
            return $b['score'] <=> $a['score'];
        });
        $ids = array();
        foreach ($scored as $row) {
            $ids[] = (int) $row['id'];
            if (count($ids) >= $max) {
                break;
            }
        }
        return $ids;
    }

    /** @return array<int, array<string, mixed>> */
    public static function match_external(string $persona, array $history, string $message, array $recommendations = array(), string $quote = '', int $min = 3, int $max = 5, array $seed = array()): array {
        $catalog = self::external_catalog();
        if (!$catalog) {
            return array();
        }
        if ($quote === '') {
            $quote = self::quote_from_conversation($history, $message);
        }
        $user_text = self::conversation_text($history, $message);
        $context   = self::external_context($history, $message, $seed);
        $scored    = array();
        $order     = 0;
        foreach ($catalog as $item) {
            $elementBonus = self::external_element_bonus($item, (array) $context['elements']);
            $scored[] = array(
                'item'          => $item,
                'score'         => self::external_score_item($item, $context, $persona, $recommendations),
                'element_bonus' => $elementBonus,
                'order'         => $order++,
            );
        }
        $picked = self::external_select($scored, $context, $persona, $min, $max);
        if (!$picked) {
            return array();
        }

        $out = array();
        foreach ($picked as $row) {
            $item   = $row['item'];
            $rec    = self::recommendation_for($recommendations, (string) $item['id'], '', '');
            $parts  = self::external_why_parts($item, $context, $rec);
            $quoteText = self::quote_for_card((string) ($rec['quote'] ?? ''), $user_text, $quote);
            $affiliate = self::safe_http_url((string) $item['affiliate_url']);
            $regular   = self::safe_http_url((string) $item['url']);
            $out[] = array(
                'id'            => (string) $item['id'],
                'type'          => 'external',
                'source'        => 'external',
                'brand'         => (string) $item['brand'],
                'name'          => (string) $item['name'],
                'retailer'      => (string) $item['retailer'],
                'link'          => $affiliate !== '' ? $affiliate : $regular,
                'url'           => $regular,
                'affiliate_url' => $affiliate,
                'brand_color'   => (string) $item['brand_color'],
                'category'      => array_values((array) $item['category']),
                'notes'         => array_values((array) $item['notes']),
                'tags'          => array_values((array) $item['tags']),
                'price_usd'     => (float) $item['price_usd'],
                'price_label'   => (string) $item['price_label'],
                'tier'          => (string) $item['tier'],
                'format'        => (string) $item['format'],
                'scent_family'  => (string) $item['scent_family'],
                'mood'          => array_values((array) $item['mood']),
                'occasion'      => array_values((array) $item['occasion']),
                'why_hint'      => (string) $item['why_hint'],
                'charity'       => $item['charity'],
                'confidence'    => (string) $item['confidence'],
                'reason'        => $parts['why_read'],
                'quote'         => $quoteText,
                'why_notes'     => $parts['why_notes'],
                'why_ritual'    => $parts['why_ritual'],
                'why_caveat'    => $parts['why_caveat'],
                'why_read'      => $parts['why_read'],
            );
        }
        return $out;
    }

    /** @return array<string, string> */
    private static function external_family_map(): array {
        return array(
            'resin'      => 'resinous',
            'amber'      => 'resinous',
            'incense'    => 'resinous',
            'woody'      => 'soft woody',
            'wood'       => 'soft woody',
            'sandalwood' => 'soft woody',
            'cedar'      => 'soft woody',
            'smoky'      => 'smoky',
            'smoke'      => 'smoky',
            'fire'       => 'smoky',
            'leather'    => 'smoky',
            'citrus'     => 'citrus',
            'bright'     => 'citrus',
            'grapefruit' => 'citrus',
            'orange'     => 'citrus',
            'lemon'      => 'citrus',
            'bergamot'   => 'citrus',
            'herbal'     => 'herbal',
            'green'      => 'herbal',
            'mint'       => 'herbal',
            'lavender'   => 'herbal',
            'eucalyptus' => 'herbal',
            'floral'     => 'green floral',
            'rose'       => 'green floral',
            'freesia'    => 'green floral',
            'jasmine'    => 'green floral',
            'powdery'    => 'powdery',
            'musk'       => 'powdery',
            'violet'     => 'powdery',
            'iris'       => 'powdery',
            'aquatic'    => 'aquatic',
            'sea'        => 'aquatic',
            'ocean'      => 'aquatic',
            'rain'       => 'aquatic',
            'gourmand'   => 'gourmand',
            'vanilla'    => 'gourmand',
            'sweet'      => 'gourmand',
            'cocoa'      => 'gourmand',
        );
    }

    /** @return array<string, mixed> */
    private static function external_context(array $history, string $message, array $seed = array()): array {
        $text  = strtolower(self::conversation_text($history, $message));
        $extra = array();
        foreach (array('signals', 'keywords', 'card_names') as $key) {
            foreach ((array) ($seed[$key] ?? array()) as $value) {
                $value = strtolower(trim((string) $value));
                if ($value !== '') {
                    $extra[] = $value;
                }
            }
        }
        if (!empty($seed['topic'])) {
            $extra[] = strtolower((string) $seed['topic']);
        }
        $haystack = trim((string) preg_replace('/\s+/u', ' ', $text . ' ' . implode(' ', $extra)));
        $has = static function (array $words) use ($haystack): bool {
            foreach ($words as $word) {
                if ($word !== '' && strpos($haystack, strtolower((string) $word)) !== false) {
                    return true;
                }
            }
            return false;
        };

        $sleep = $has(array('sleep', 'night', 'nighttime', 'bedtime', 'unwind', 'wind down', 'wind-down', "can't switch off", 'cant switch off', 'switch off', 'insomnia', 'restless', 'before bed'));
        $focus = $has(array('focus', 'work', 'desk', 'morning', 'deadline', 'concentrate', 'study', 'deep work'));
        $space = $has(array('lobby', 'store', 'shop', 'open space', 'open-plan', 'traffic', 'hotel', 'boutique', 'office', 'reception', 'entrance', 'showroom', 'restaurant', 'waiting room', 'large room'));
        $noCandle = $has(array('no candle', 'candle-free', 'flameless', 'no flame', 'without flame', 'no fire'));

        $families = array();
        foreach (self::external_family_map() as $word => $family) {
            if ($has(array($word))) {
                $families[] = $family;
            }
        }
        if ($sleep) {
            $families = array_merge($families, array('resinous', 'soft woody', 'powdery'));
        }
        if ($focus) {
            $families = array_merge($families, array('citrus', 'herbal'));
        }
        $families = array_values(array_unique(array_filter($families, 'strlen')));

        $elements = array();
        foreach ((array) ($seed['elements'] ?? array()) as $element) {
            $element = strtolower(trim((string) $element));
            if ($element !== '') {
                $elements[] = $element;
            }
        }

        return array(
            'text'       => $haystack,
            'sleep'      => $sleep,
            'focus'      => $focus,
            'space'      => $space,
            'no_candle'  => $noCandle,
            'families'   => $families,
            'elements'   => array_values(array_unique($elements)),
            'card_names' => array_values(array_filter(array_map('strval', (array) ($seed['card_names'] ?? array())), 'strlen')),
        );
    }

    /** @param array<string, mixed> $context */
    private static function external_score_item(array $item, array $context, string $persona, array $recommendations): float {
        $family   = strtolower((string) ($item['scent_family'] ?? ''));
        $mood     = array_map('strtolower', (array) ($item['mood'] ?? array()));
        $occasion = array_map('strtolower', (array) ($item['occasion'] ?? array()));
        $notes    = array_map('strtolower', (array) ($item['notes'] ?? array()));
        $format   = strtolower((string) ($item['format'] ?? ''));
        $text     = (string) ($context['text'] ?? '');
        $score    = 0.0;

        if (in_array($family, (array) ($context['families'] ?? array()), true)) {
            $score += 3;
        }
        foreach ($mood as $value) {
            if ($value !== '' && strpos($text, $value) !== false) {
                $score += 2;
                break;
            }
        }
        foreach ($occasion as $value) {
            if ($value !== '' && strpos($text, $value) !== false) {
                $score += 2;
                break;
            }
        }
        if ($format !== '' && strpos($text, $format) !== false) {
            $score += 1;
        }
        if (!empty($context['space']) && self::external_is_large_format($item)) {
            $score += 4;
        }

        $named = false;
        foreach (self::recommendation_list($recommendations) as $rec) {
            if (strtolower((string) ($rec['id'] ?? '')) === strtolower((string) $item['id'])) {
                $named = true;
                break;
            }
        }
        $brandNeedle = strtolower((string) ($item['brand'] ?? ''));
        $nameNeedle  = strtolower((string) ($item['name'] ?? ''));
        if ($brandNeedle !== '' && strpos($text, $brandNeedle) !== false) {
            $named = true;
        }
        if ($nameNeedle !== '' && strpos($text, $nameNeedle) !== false) {
            $named = true;
        }
        if ($named) {
            $score += 2;
        }

        if (!empty($context['sleep'])) {
            if ($family === 'citrus' || in_array('bright', $mood, true) || in_array('awake', $mood, true) || in_array('energized', $mood, true)) {
                $score -= 6;
            }
        }
        if (!empty($context['no_candle']) && $format === 'candle') {
            $score -= 8;
        }

        $tier  = strtolower((string) ($item['tier'] ?? ''));
        $price = (float) ($item['price_usd'] ?? 0);
        if ($persona === 'luna') {
            if (!empty($item['charity'])) {
                $score += 3;
            }
            if (in_array($family, array('resinous', 'soft woody', 'green floral'), true)) {
                $score += 2;
            }
            if ($price > 0 && $price <= 120) {
                $score += 1.5;
            }
            if (in_array($tier, array('low', 'mid'), true)) {
                $score += 0.5;
            }
        } elseif ($persona === 'sage') {
            if (in_array($tier, array('mid', 'high'), true)) {
                $score += 1.5;
            }
            if (self::external_is_large_format($item)) {
                $score += 3;
            }
            if (in_array($family, array('soft woody', 'smoky'), true)) {
                $score += 2.5;
            }
            if ($family === 'resinous' && in_array('amber', $notes, true)) {
                $score += 2;
            }
            if (in_array('amber', $notes, true)) {
                $score += 1.5;
            }
        } elseif ($persona === 'echo') {
            $score += self::external_element_bonus($item, (array) ($context['elements'] ?? array()));
        }

        return round($score, 3);
    }

    /** @param array<int, string> $elements */
    private static function external_element_bonus(array $item, array $elements): float {
        if (!$elements) {
            return 0.0;
        }
        $family = strtolower((string) ($item['scent_family'] ?? ''));
        $notes  = array_map('strtolower', (array) ($item['notes'] ?? array()));
        $bonus  = 0.0;
        foreach ($elements as $element) {
            switch ($element) {
                case 'fire':
                    if (in_array($family, array('smoky', 'gourmand', 'resinous'), true)) {
                        $bonus += 4;
                    }
                    if (array_intersect($notes, array('amber', 'amber resin', 'smoke', 'smoky wood', 'leather', 'tobacco leaf'))) {
                        $bonus += 1;
                    }
                    break;
                case 'water':
                    if (in_array($family, array('aquatic', 'green floral'), true)) {
                        $bonus += 4;
                    }
                    if (array_intersect($notes, array('rose', 'freesia', 'jasmine', 'white florals', 'seaweed', 'aquatic accord'))) {
                        $bonus += 1;
                    }
                    break;
                case 'air':
                    if (in_array($family, array('citrus', 'powdery'), true)) {
                        $bonus += 4;
                    }
                    if (array_intersect($notes, array('bergamot', 'grapefruit', 'sweet orange peel', 'pink pomelo grapefruit', 'musk', 'iris', 'violet leaf'))) {
                        $bonus += 1;
                    }
                    break;
                case 'earth':
                    if (in_array($family, array('soft woody', 'resinous'), true)) {
                        $bonus += 4;
                    }
                    if (array_intersect($notes, array('sandalwood', 'cedar', 'patchouli', 'vetiver', 'amber resin', 'balsam'))) {
                        $bonus += 1;
                    }
                    break;
            }
        }
        return $bonus;
    }

    public static function external_is_large_format(array $item): bool {
        $hay = strtolower(implode(' ', array_merge(
            array((string) ($item['name'] ?? ''), (string) ($item['format'] ?? '')),
            (array) ($item['tags'] ?? array())
        )));
        if (strpos($hay, '3-wick') !== false || strpos($hay, 'large jar') !== false || strpos($hay, 'large bottle') !== false) {
            return true;
        }
        if (preg_match('/([0-9]+(?:\.[0-9]+)?)\s*oz\b/', $hay, $matches)) {
            return (float) $matches[1] >= 18;
        }
        return false;
    }

    /**
     * @param array<int, array<string, mixed>> $scored
     * @param array<string, mixed> $context
     * @return array<int, array<string, mixed>>
     */
    private static function external_select(array $scored, array $context, string $persona, int $min, int $max): array {
        if (!$scored) {
            return array();
        }
        $min = max(0, $min);
        $max = max($min, $max);
        usort($scored, function ($a, $b) {
            if ($a['score'] === $b['score']) {
                return $a['order'] <=> $b['order'];
            }
            return $b['score'] <=> $a['score'];
        });

        $selected    = array();
        $selectedIds = array();
        $tierCounts  = array('low' => 0, 'mid' => 0, 'high' => 0);
        $add = function (array $row) use (&$selected, &$selectedIds, &$tierCounts): bool {
            $id = (string) $row['item']['id'];
            if (isset($selectedIds[$id])) {
                return false;
            }
            $tier = strtolower((string) $row['item']['tier']);
            if (($tierCounts[$tier] ?? 0) >= 2) {
                return false;
            }
            $selected[] = $row;
            $selectedIds[$id] = true;
            $tierCounts[$tier] = ($tierCounts[$tier] ?? 0) + 1;
            return true;
        };
        $bestWhere = function (callable $predicate) use ($scored, &$selectedIds) {
            foreach ($scored as $row) {
                if (isset($selectedIds[(string) $row['item']['id']])) {
                    continue;
                }
                if ($predicate($row)) {
                    return $row;
                }
            }
            return null;
        };
        $removeAt = function (int $index) use (&$selected, &$selectedIds, &$tierCounts): void {
            $row = $selected[$index];
            $tier = strtolower((string) $row['item']['tier']);
            unset($selectedIds[(string) $row['item']['id']]);
            array_splice($selected, $index, 1);
            $tierCounts[$tier] = max(0, ($tierCounts[$tier] ?? 1) - 1);
        };
        $findRemovable = function (callable $predicate) use (&$selected, &$tierCounts, $max): ?int {
            $presentTiers = 0;
            foreach ($tierCounts as $count) {
                if ($count > 0) {
                    $presentTiers++;
                }
            }
            for ($i = count($selected) - 1; $i >= 0; $i--) {
                if (!$predicate($selected[$i])) {
                    continue;
                }
                $tier = strtolower((string) $selected[$i]['item']['tier']);
                if ($presentTiers >= 3 && ($tierCounts[$tier] ?? 0) <= 1) {
                    continue;
                }
                return $i;
            }
            return null;
        };

        $must = array();
        if ($persona === 'luna') {
            $must[] = $bestWhere(function ($row) {
                return !empty($row['item']['charity']);
            });
        }
        if (!empty($context['space']) || $persona === 'sage') {
            $must[] = $bestWhere(function ($row) {
                return self::external_is_large_format($row['item']);
            });
        }
        if ($persona === 'echo' && !empty($context['elements'])) {
            $must[] = $bestWhere(function ($row) {
                return (float) ($row['element_bonus'] ?? 0) > 0;
            });
        }
        foreach ($must as $row) {
            if (is_array($row)) {
                $add($row);
            }
        }

        foreach (array('low', 'mid', 'high') as $tier) {
            if (($tierCounts[$tier] ?? 0) > 0) {
                continue;
            }
            $row = $bestWhere(function ($candidate) use ($tier) {
                return strtolower((string) $candidate['item']['tier']) === $tier;
            });
            if (is_array($row)) {
                $add($row);
            }
        }

        if ($persona === 'luna') {
            $cheap = function ($rows) {
                return count(array_filter($rows, function ($row) {
                    return (float) ($row['item']['price_usd'] ?? 0) > 0 && (float) $row['item']['price_usd'] <= 120;
                }));
            };
            $guard = 0;
            while ($cheap($selected) < 2 && $guard++ < 4) {
                $row = $bestWhere(function ($candidate) {
                    return (float) ($candidate['item']['price_usd'] ?? 0) > 0 && (float) $candidate['item']['price_usd'] <= 120;
                });
                if (!is_array($row)) {
                    break;
                }
                if (count($selected) >= $max) {
                    $index = $findRemovable(function ($candidate) {
                        return (float) ($candidate['item']['price_usd'] ?? 0) > 120;
                    });
                    if ($index === null) {
                        break;
                    }
                    $removeAt($index);
                }
                if (!$add($row)) {
                    break;
                }
            }
        } elseif ($persona === 'sage') {
            $upperCount = function ($rows) {
                return count(array_filter($rows, function ($row) {
                    return in_array(strtolower((string) $row['item']['tier']), array('mid', 'high'), true);
                }));
            };
            $guard = 0;
            while ($upperCount($selected) < 2 && $guard++ < 4) {
                $row = $bestWhere(function ($candidate) {
                    return in_array(strtolower((string) $candidate['item']['tier']), array('mid', 'high'), true);
                });
                if (!is_array($row)) {
                    break;
                }
                if (count($selected) >= $max) {
                    $index = $findRemovable(function ($candidate) {
                        return strtolower((string) $candidate['item']['tier']) === 'low';
                    });
                    if ($index === null) {
                        break;
                    }
                    $removeAt($index);
                }
                if (!$add($row)) {
                    break;
                }
            }
        }

        $desired = min($max, max($min, 4));
        while (count($selected) < $desired) {
            $row = $bestWhere(function ($candidate) use (&$tierCounts) {
                $tier = strtolower((string) $candidate['item']['tier']);
                return ($tierCounts[$tier] ?? 0) < 2;
            });
            if (!is_array($row) || !$add($row)) {
                break;
            }
        }
        $guard = 0;
        while (count($selected) < $min && $guard++ < 4) {
            $row = $bestWhere(function ($candidate) {
                return true;
            });
            if (!is_array($row) || !$add($row)) {
                break;
            }
        }
        while (count($selected) > $max) {
            $index = $findRemovable(function ($candidate) {
                return true;
            });
            if ($index === null) {
                break;
            }
            $removeAt($index);
        }

        usort($selected, function ($a, $b) {
            if ($a['score'] === $b['score']) {
                return $a['order'] <=> $b['order'];
            }
            return $b['score'] <=> $a['score'];
        });
        return $selected;
    }

    /** @param array<string, mixed> $context */
    private static function external_why_parts(array $item, array $context, array $rec): array {
        $notes  = array_values((array) ($item['notes'] ?? array()));
        $note   = $notes ? (string) $notes[0] : 'fragrance';
        $family = (string) ($item['scent_family'] ?? 'scent');
        $hint   = trim((string) ($item['why_hint'] ?? ''));
        $hint   = rtrim($hint, ". \t");
        $cardNames = (array) ($context['card_names'] ?? array());
        $card   = $cardNames ? (string) $cardNames[0] : '';
        $elements = (array) ($context['elements'] ?? array());
        $element = $elements ? ucfirst((string) $elements[0]) : '';

        if (!empty($context['sleep'])) {
            $setting = 'the wind-down you described at night';
        } elseif (!empty($context['focus'])) {
            $setting = 'the focused desk stretch you described';
        } elseif (!empty($context['space'])) {
            $setting = 'the larger, busier room you described';
        } else {
            $matchedOccasion = '';
            foreach ((array) ($item['occasion'] ?? array()) as $occasion) {
                if ($occasion !== '' && strpos((string) $context['text'], strtolower((string) $occasion)) !== false) {
                    $matchedOccasion = (string) $occasion;
                    break;
                }
            }
            $matchedMood = '';
            foreach ((array) ($item['mood'] ?? array()) as $mood) {
                if ($mood !== '' && strpos((string) $context['text'], strtolower((string) $mood)) !== false) {
                    $matchedMood = (string) $mood;
                    break;
                }
            }
            if ($matchedOccasion !== '') {
                $setting = 'the "' . $matchedOccasion . '" moment you described';
            } elseif ($matchedMood !== '') {
                $setting = 'the ' . $matchedMood . ' direction you described';
            } else {
                $setting = 'the brief you described';
            }
        }

        $lead = $hint !== '' ? ucfirst($hint) . '.' : '';
        $whyNotes = $lead . ' For ' . $setting . ', the ' . $note . ' note is the part that fits';
        if ($card !== '') {
            $whyNotes .= ', and your ' . $card . ' card' . ($element !== '' ? ' points its ' . $element . ' element' : '') . ' toward ' . $family;
        }
        $whyNotes .= '.';

        $format = strtolower((string) ($item['format'] ?? ''));
        if ($format === 'candle') {
            if (!empty($context['sleep'])) {
                $ritual = 'Light it 20 minutes before bed in the bedroom, then blow it out.';
            } elseif (!empty($context['focus'])) {
                $ritual = 'Light it at the desk for one 25-minute work block, then pause.';
            } elseif (!empty($context['space'])) {
                $ritual = 'Light it in the lobby for the first hour of arrivals.';
            } else {
                $ritual = 'Light it for 30 minutes in the room you named, then let it cool.';
            }
        } elseif ($format === 'room spray') {
            $ritual = 'Spray twice in the hallway five minutes before guests arrive.';
        } elseif (strpos($format, 'essential oil') !== false) {
            $ritual = 'Add three drops to the diffuser for a 30-minute morning block.';
        } elseif (in_array($format, array('cologne', 'eau de toilette', 'eau de parfum'), true)) {
            $ritual = 'Apply one spray at the wrist before you leave, then check it at midday.';
        } elseif ($format === 'hand cream') {
            $ritual = 'Massage a small amount into your hands after the evening dishes.';
        } elseif (strpos($format, 'diffuser') !== false) {
            $ritual = 'Place it in the entryway and rotate the reeds once a week.';
        } else {
            $ritual = 'Use it for 30 minutes in the room you named, then air the space.';
        }

        if ($family === 'citrus') {
            $caveat = 'Avoid it if you want a quiet, low-scent room or dislike bright citrus.';
        } elseif ($family === 'smoky') {
            $caveat = 'Not for a nursery, a pet area, or anyone sensitive to smoke.';
        } elseif (in_array($format, array('cologne', 'eau de toilette', 'eau de parfum'), true)) {
            $caveat = 'Skip it in scent-free offices or around people who dislike perfume.';
        } elseif (strpos($format, 'essential oil') !== false) {
            $caveat = 'Keep it away from cats and dilute it before any skin use.';
        } elseif ($format === 'candle') {
            $caveat = 'Not ideal in a small room with pets or around anyone scent-sensitive.';
        } else {
            $caveat = 'Skip it if the room must stay scent-free or someone nearby is sensitive.';
        }

        return array(
            'why_notes'  => $whyNotes,
            'why_ritual' => $ritual,
            'why_caveat' => $caveat,
            'why_read'   => 'Why this pairing: ' . $whyNotes . ' Ritual: ' . $ritual . ' Caveat: ' . $caveat,
        );
    }

    /** @return array{quote:string,products:array,external_products:array} */
    public static function recommendations_for_done(string $persona, array $history, string $message, array $whitelist, array $recommendations = array(), array $preferred_ids = array()): array {
        $quote = self::quote_from_conversation($history, $message);
        $ids   = array();
        foreach ($preferred_ids as $id) {
            $id = (int) $id;
            if ($id > 0 && isset($whitelist[$id]) && !in_array($id, $ids, true)) {
                $ids[] = $id;
            }
            if (count($ids) >= 3) {
                break;
            }
        }
        if (count($ids) < 2) {
            $fill = self::match_internal($persona, $history, $message, $whitelist, $ids, 3 - count($ids));
            foreach ($fill as $id) {
                if (!in_array($id, $ids, true)) {
                    $ids[] = $id;
                }
            }
        }
        $ids = array_slice($ids, 0, 3);

        $user_text = self::conversation_text($history, $message);
        return array(
            'quote'             => $quote,
            'products'          => self::hydrate_products($ids, $whitelist, $recommendations, $quote, $user_text),
            'external_products' => self::match_external($persona, $history, $message, $recommendations, $quote),
        );
    }

    /** @return array<string, array<int, string>> */
    private static function keyword_groups(): array {
        return array(
            'home'       => array('home', 'room', 'house', 'bedroom', 'living room', 'apartment', 'kitchen', 'space', 'candle', 'diffuser', '房间', '家', '客厅', '卧室', '室内'),
            'personal'   => array('personal', 'perfume', 'fragrance', 'cologne', 'wear', 'on me', 'on my skin', 'skin', 'body', '香水', '身上', '个人'),
            'commercial' => array('commercial', 'hotel', 'lobby', 'boutique', 'shop', 'store', 'retail', 'hospitality', 'office', 'restaurant', 'spa', '酒店', '大堂', '店铺', '商业', '商场', '办公'),
            'evening'    => array('evening', 'night', 'nighttime', 'bedtime', 'sleep', 'dinner', 'date', 'sunset', 'dark', '晚', '夜', '睡前', '约会'),
            'romantic'   => array('romantic', 'anniversary', 'date night', '浪漫', '纪念日'),
            'fresh'      => array('fresh', 'clean', 'light', 'clear', 'bright', 'citrus', 'green', '清透', '清新', '明亮', '清淡'),
            'woody'      => array('woody', 'wood', 'sandalwood', 'cedar', 'vetiver', 'leather', 'warm', '木质', '木香', '皮革'),
            'flameless'  => array('flameless', 'no flame', 'without flame', 'reed diffuser', 'diffuser', '免火', '无火', '扩香'),
            'refill'     => array('refill', 'refillable', 'reuse', 'top up', '续用', '补充'),
            'lobby'      => array('lobby', 'entrance', 'reception', 'hotel', '大堂', '入口', '前台'),
            'unisex'     => array('unisex', 'gender neutral', '中性'),
        );
    }

    /** @return array<string, int> */
    private static function persona_category_weights(string $persona): array {
        if ($persona === 'sage') {
            return array('commercial' => 6, 'home' => 2, 'personal' => 0);
        }
        if ($persona === 'echo') {
            return array('personal' => 3, 'home' => 3, 'commercial' => 0);
        }
        return array('personal' => 4, 'home' => 3, 'commercial' => 0);
    }

    private static function text_has_any(string $text, array $words): bool {
        foreach ($words as $word) {
            if ($word !== '' && strpos($text, strtolower($word)) !== false) {
                return true;
            }
        }
        return false;
    }

    private static function safe_http_url(string $value): string {
        $value = trim($value);
        if ($value === '') {
            return '';
        }
        $parts = function_exists('wp_parse_url') ? wp_parse_url($value) : parse_url($value);
        if (!is_array($parts)) {
            return '';
        }
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host   = (string) ($parts['host'] ?? '');
        if (!in_array($scheme, array('http', 'https'), true) || $host === '') {
            return '';
        }
        return $value;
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
                'recommendations' => array(),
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
            foreach (array('card_id', 'options', 'product_ids', 'product_slugs', 'recommendations', 'reason', 'done', 'safety_flag') as $key) {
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
        $recommendations = self::normalize_recommendations($data['recommendations'] ?? array());

        $flag = (string) ($data['safety_flag'] ?? 'none');
        if (!in_array($flag, array('none', 'medical', 'crisis', 'minor', 'pii'), true)) {
            $flag = 'none';
        }

        return array(
            'reply'       => $reply,
            'card_id'     => self::clean_card_id($data['card_id'] ?? ''),
            'options'     => $options,
            'product_ids' => array_values(array_unique($ids)),
            'recommendations' => $recommendations,
            'reason'      => AllScented_AI_Text::substr(self::clean_reply((string) ($data['reason'] ?? '')), 0, 400),
            'done'        => !empty($data['done']),
            'safety_flag' => $flag,
            'plain'       => false,
        );
    }

    /**
     * Only the fields the card renderer needs survive parsing: product id plus
     * the model's concrete reason and verbatim user quote.
     *
     * @return array<int, array{id:string,reason:string,quote:string}>
     */
    private static function normalize_recommendations($value): array {
        if (!is_array($value)) {
            return array();
        }
        $out = array();
        foreach ($value as $rec) {
            if (is_string($rec) || is_int($rec)) {
                $id = self::normalize_recommendation_id($rec);
                if ($id !== '') {
                    $out[] = array('id' => $id, 'reason' => '', 'quote' => '');
                }
            } elseif (is_array($rec)) {
                $id = self::normalize_recommendation_id($rec['id'] ?? $rec['product_id'] ?? '');
                if ($id === '') {
                    continue;
                }
                $out[] = array(
                    'id'     => $id,
                    'reason' => self::clean_reason((string) ($rec['reason'] ?? '')),
                    'quote'  => self::clean_quote((string) ($rec['quote'] ?? ($rec['said'] ?? ''))),
                );
            } else {
                continue;
            }
            if (count($out) >= 8) {
                break;
            }
        }
        return $out;
    }

    private static function normalize_recommendation_id($value): string {
        if (!is_string($value) && !is_int($value)) {
            return '';
        }
        $id = strtolower(trim((string) $value));
        if ($id === '') {
            return '';
        }
        if (ctype_digit($id)) {
            return $id;
        }
        return preg_match('/^ext-\d{3}$/', $id) ? $id : '';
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

        $recommendations = array();
        $rec_pos = strpos($payload, '"recommendations"');
        if ($rec_pos !== false) {
            $rec_text = self::extract_json_container(substr($payload, $rec_pos), '[', ']');
            if ($rec_text !== '') {
                $rec_data = self::decode_json_candidate($rec_text);
                if (is_array($rec_data)) {
                    $recommendations = self::normalize_recommendations($rec_data);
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
            'recommendations' => $recommendations,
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
