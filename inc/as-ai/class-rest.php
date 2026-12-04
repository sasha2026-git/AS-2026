<?php
/**
 * Same-origin REST endpoints for the three advisors.
 *
 * The browser only ever receives public copy and neutral status codes. Provider
 * names, model names, upstream bodies and request identifiers stay server-side.
 */

if (!defined('ABSPATH')) {
    exit;
}

final class AllScented_AI_Rest {

    const SESSION_TTL = 1800;
    const PRODUCTS_CACHE_VERSION = 1;

    public static function register(): void {
        register_rest_route(AllScented_AI_Config::REST_NAMESPACE, '/session', array(
            'methods'             => 'POST',
            'callback'            => array(__CLASS__, 'session'),
            'permission_callback' => array(__CLASS__, 'permission'),
        ));
        register_rest_route(AllScented_AI_Config::REST_NAMESPACE, '/chat', array(
            'methods'             => 'POST',
            'callback'            => array(__CLASS__, 'chat'),
            'permission_callback' => array(__CLASS__, 'permission'),
        ));
    }

    /**
     * @return true|WP_Error
     */
    public static function permission(WP_REST_Request $request) {
        self::no_powered_by();

        if (!AllScented_AI_Config::enabled()) {
            return new WP_Error('advisor_unavailable', 'Advisor unavailable.', array('status' => 503));
        }

        if (!self::same_origin()) {
            return new WP_Error('forbidden_origin', 'Request rejected.', array('status' => 403));
        }

        $nonce = (string) $request->get_header('x_wp_nonce');
        if ($nonce === '' || !wp_verify_nonce($nonce, 'wp_rest')) {
            return new WP_Error('forbidden_nonce', 'Request rejected.', array('status' => 403));
        }

        return true;
    }

    public static function session(WP_REST_Request $request) {
        global $wpdb;

        self::no_powered_by();

        $ip_hash = self::ip_hash();
        if (!self::rate_ok('session_ip_' . $ip_hash, 20, HOUR_IN_SECONDS)) {
            return self::json(array(
                'fallback' => true,
                'code'     => 'rate_limited',
            ), 429, array('Retry-After' => '600'));
        }

        $persona = sanitize_key((string) $request->get_param('persona'));
        if (!AllScented_AI_Config::persona_exists($persona)) {
            return self::json(array(
                'fallback' => true,
                'code'     => 'invalid_input',
            ), 400);
        }

        $consent = sanitize_text_field((string) $request->get_param('consent_version'));
        if ($consent === '') {
            $consent = '2026-12-01';
        }

        $uuid  = self::uuid();
        $now   = gmdate('Y-m-d H:i:s');
        $exp   = time() + self::SESSION_TTL;
        $del   = gmdate('Y-m-d H:i:s', time() + AllScented_AI_Config::retain_days() * DAY_IN_SECONDS);
        $table = AllScented_AI_Ledger::table('sessions');

        $inserted = $wpdb->insert($table, array(
            'session_uuid'    => $uuid,
            'persona'         => $persona,
            'status'          => 'active',
            'turn_count'      => 0,
            'cost_micros'     => 0,
            'summary'         => '',
            'summary_status'  => 'pending',
            'consent_version' => substr($consent, 0, 16),
            'ip_hash'         => $ip_hash,
            'ua_hash'         => hash('sha256', substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255)),
            'created_at'      => $now,
            'updated_at'      => $now,
            'expires_at'      => gmdate('Y-m-d H:i:s', $exp),
            'delete_at'       => $del,
        ));

        if (!$inserted) {
            return self::json(array(
                'fallback' => true,
                'code'     => 'advisor_unavailable',
            ), 503);
        }

        AllScented_AI_Ledger::ensure('month', AllScented_AI_Config::month_key(), AllScented_AI_Config::month_budget_micros());
        AllScented_AI_Ledger::ensure('session', $uuid, AllScented_AI_Config::session_budget_micros());

        $tarot = null;
        $card_id = '';
        if ($persona === 'echo') {
            $card = AllScented_AI_Tarot::draw();
            if ($card && !empty($card['id'])) {
                $card_id = (string) $card['id'];
                $tarot   = AllScented_AI_Tarot::public_payload($card);
            }
        }

        $token = AllScented_AI_Token::sign(
            $uuid,
            $exp,
            (string) ALLSCENTED_AI_TOKEN_SECRET,
            $ip_hash,
            $card_id
        );

        $response = array(
            'session_uuid' => $uuid,
            'token'        => $token,
            'expires_at'   => $exp,
            'persona'      => $persona,
            'max_turns'    => AllScented_AI_Config::max_rounds(),
            'greeting'     => AllScented_AI_Config::greeting($persona),
            'options'      => AllScented_AI_Config::opening_options($persona),
        );
        if ($tarot !== null) {
            $response['tarot'] = $tarot;
        }

        return self::json($response, 200);
    }

    public static function chat(WP_REST_Request $request) {
        global $wpdb;

        self::no_powered_by();

        $ip_hash = self::ip_hash();
        if (!self::rate_ok('chat_ip_' . $ip_hash, 20, 10 * MINUTE_IN_SECONDS)
            || !self::rate_ok('chat_day_' . $ip_hash, 200, DAY_IN_SECONDS)
            || !self::rate_ok('chat_global', 600, HOUR_IN_SECONDS)) {
            return self::json(array(
                'fallback' => true,
                'code'     => 'rate_limited',
            ), 429, array('Retry-After' => '600'));
        }

        $verified = AllScented_AI_Token::verify_payload(
            (string) $request->get_param('token'),
            (string) ALLSCENTED_AI_TOKEN_SECRET,
            $ip_hash
        );
        if ($verified === null) {
            return self::json(array(
                'fallback' => true,
                'code'     => 'session_expired',
            ), 403);
        }
        $uuid = (string) $verified['uuid'];
        $token_card_id = (string) $verified['card_id'];

        $request_id = (string) $request->get_param('request_id');
        if (!self::is_uuid($request_id)) {
            return self::json(array(
                'fallback' => true,
                'code'     => 'invalid_input',
            ), 400);
        }

        $sessions = AllScented_AI_Ledger::table('sessions');
        $sess     = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$sessions} WHERE session_uuid = %s",
            $uuid
        ));

        if (!$sess || $sess->status !== 'active' || strtotime($sess->delete_at . ' UTC') < time()) {
            return self::json(array(
                'fallback' => true,
                'code'     => 'session_expired',
            ), 200);
        }
        if (strtotime($sess->expires_at . ' UTC') < time()) {
            $wpdb->update($sessions, array('status' => 'expired'), array('session_uuid' => $uuid));
            return self::json(array(
                'fallback' => true,
                'code'     => 'session_expired',
            ), 200);
        }

        $tarot_card    = null;
        $token_refresh = '';
        if ((string) $sess->persona === 'echo') {
            if ($token_card_id !== '') {
                $tarot_card = AllScented_AI_Tarot::find($token_card_id);
            }
            // A token issued before v1.13 has no card id. Draw once and hand
            // the browser a re-signed token so the rest of the session stays fixed.
            if ($tarot_card === null) {
                $tarot_card = AllScented_AI_Tarot::draw();
                if ($tarot_card && !empty($tarot_card['id'])) {
                    $expires_ts = strtotime($sess->expires_at . ' UTC');
                    if ($expires_ts > time()) {
                        $token_refresh = AllScented_AI_Token::sign(
                            $uuid,
                            $expires_ts,
                            (string) ALLSCENTED_AI_TOKEN_SECRET,
                            $ip_hash,
                            (string) $tarot_card['id']
                        );
                    }
                }
            }
        }

        if (!self::rate_ok('chat_session_' . $uuid, 12, 15 * MINUTE_IN_SECONDS)) {
            return self::json(array(
                'fallback' => true,
                'code'     => 'rate_limited',
            ), 429, array('Retry-After' => '600'));
        }

        $existing = AllScented_AI_Ledger::get_reservation($request_id);
        if ($existing) {
            if ($existing->status === 'settled' && !empty($existing->response_json)) {
                $cached = json_decode((string) $existing->response_json, true);
                if (is_array($cached)) {
                    return self::json($cached, 200);
                }
            }
            return self::json(array(
                'fallback' => true,
                'code'     => 'in_progress',
            ), 409);
        }

        if ((int) $sess->turn_count >= AllScented_AI_Config::max_rounds()) {
            $whitelist = AllScented_AI_Upstream::product_whitelist();
            $cards     = AllScented_AI_Upstream::recommendations_for_done(
                (string) $sess->persona,
                self::history($uuid),
                '',
                $whitelist
            );
            return self::json(array(
                'fallback'         => false,
                'code'             => 'turn_limit',
                'reply'            => AllScented_AI_Config::neutral_closing(),
                'options'          => array(),
                'product_ids'      => array_map(function ($product) {
                    return (int) $product['id'];
                }, $cards['products']),
                'products'         => $cards['products'],
                'external_products' => $cards['external_products'],
                'done'             => true,
                'safety_flag'      => 'none',
                'rounds_left'      => 0,
            ), 200);
        }

        $raw = (string) $request->get_param('message');
        $raw = trim($raw);
        if ($raw === '' || strlen($raw) > 1000) {
            return self::json(array(
                'fallback' => true,
                'code'     => 'invalid_input',
                'reply'    => 'Could you put that in a few words for me?',
            ), 400);
        }

        $message = AllScented_AI_Redact::text($raw);
        if (trim($message) === '') {
            return self::json(array(
                'fallback' => true,
                'code'     => 'invalid_input',
                'reply'    => 'Could you put that in a few words for me?',
            ), 400);
        }
        $early_recommendation = AllScented_AI_Upstream::is_recommendation_request($message);
        $turn_number          = (int) $sess->turn_count + 1;
        list($reco_delivered, $reco_followups) = self::recommendation_state($uuid);
        $post_reco            = $reco_delivered && $reco_followups < 2;
        $recommendation_turn  = !$reco_delivered && $turn_number >= AllScented_AI_Upstream::recommendation_turn_limit();
        $must_recommend       = !$reco_delivered && ($early_recommendation || $recommendation_turn);

        if ($reco_delivered && $reco_followups >= 2) {
            return self::json(array(
                'fallback'          => false,
                'code'              => 'ok',
                'reply'             => AllScented_AI_Config::neutral_closing(),
                'options'           => array(),
                'product_ids'       => array(),
                'products'          => array(),
                'external_products' => array(),
                'done'              => true,
                'safety_flag'       => 'none',
                'rounds_left'       => max(0, AllScented_AI_Config::max_rounds() - (int) $sess->turn_count),
                'followups_left'    => 0,
            ), 200);
        }

        $history = self::history($uuid);

        $reserved = AllScented_AI_Ledger::reserve(
            $uuid,
            $request_id,
            'advisor',
            AllScented_AI_Config::reserve_micros()
        );
        if (is_wp_error($reserved)) {
            $whitelist = AllScented_AI_Upstream::product_whitelist();
            $cards     = AllScented_AI_Upstream::recommendations_for_done(
                (string) $sess->persona,
                $history,
                $message,
                $whitelist
            );
            return self::json(array(
                'fallback'          => true,
                'code'              => 'budget_exhausted',
                'reply'             => AllScented_AI_Config::neutral_closing(),
                'options'           => array(),
                'product_ids'       => array_map(function ($product) {
                    return (int) $product['id'];
                }, $cards['products']),
                'products'          => $cards['products'],
                'external_products' => $cards['external_products'],
                'done'              => true,
                'safety_flag'       => 'none',
                'rounds_left'       => max(0, AllScented_AI_Config::max_rounds() - (int) $sess->turn_count),
            ), 200);
        }

        $messages = AllScented_AI_Upstream::build_messages(
            (string) $sess->persona,
            $history,
            $message,
            $turn_number,
            AllScented_AI_Config::max_rounds(),
            $tarot_card,
            $post_reco
        );
        $result   = AllScented_AI_Upstream::chat($messages, $uuid, $request_id, (string) $sess->persona);

        if (is_wp_error($result)) {
            AllScented_AI_Ledger::release($request_id);
            if ($must_recommend) {
                $whitelist = AllScented_AI_Upstream::product_whitelist();
                $cards     = AllScented_AI_Upstream::recommendations_for_done(
                    (string) $sess->persona,
                    $history,
                    $message,
                    $whitelist
                );
                return self::json(array(
                    'fallback'          => false,
                    'code'              => 'ok',
                    'reply'             => AllScented_AI_Config::neutral_unavailable(),
                    'options'           => array(),
                    'product_ids'       => array_map(function ($product) {
                        return (int) $product['id'];
                    }, $cards['products']),
                    'products'          => $cards['products'],
                    'external_products' => $cards['external_products'],
                    'done'              => true,
                    'safety_flag'       => 'none',
                    'rounds_left'       => max(0, AllScented_AI_Config::max_rounds() - (int) $sess->turn_count),
                ), 200);
            }
            return self::json(array(
                'fallback'    => true,
                'code'        => 'advisor_unavailable',
                'reply'       => AllScented_AI_Config::neutral_unavailable(),
                'options'     => array(),
                'products'    => array(),
                'done'        => false,
                'safety_flag' => 'none',
                'rounds_left' => max(0, AllScented_AI_Config::max_rounds() - (int) $sess->turn_count),
            ), 200);
        }

        $whitelist = AllScented_AI_Upstream::product_whitelist();
        $parsed    = AllScented_AI_Upstream::parse_output((string) $result['content'], $whitelist);
        $usage     = array('prompt_tokens' => 0, 'completion_tokens' => 0);
        $first_usage = is_array($result['usage']) ? $result['usage'] : array();
        $usage['prompt_tokens']     = (int) ($first_usage['prompt_tokens'] ?? 0);
        $usage['completion_tokens'] = (int) ($first_usage['completion_tokens'] ?? 0);
        $last_model  = (string) $result['model'];
        $actual      = AllScented_AI_Upstream::cost_micros($first_usage, $last_model);

        // The model may not choose a card. If an Echo reply comes back with a
        // different (or missing) card_id, discard it and ask for one rewrite
        // against the server-drawn card. Both calls share one reservation and
        // settle once.
        $expected_card_id = (is_array($tarot_card) && !empty($tarot_card['id']))
            ? (string) $tarot_card['id']
            : '';
        if (!is_wp_error($parsed)
            && $expected_card_id !== ''
            && (string) ($parsed['card_id'] ?? '') !== $expected_card_id) {
            $messages[] = array(
                'role'    => 'system',
                'content' => 'CORRECTION: The previous JSON did not use the server-drawn card. '
                    . 'DRAWN_CARD is ' . (string) ($tarot_card['name'] ?? '') . ' (' . $expected_card_id . '). '
                    . 'Rewrite the entire JSON object now: interpret only this card, name it in the first sentence, '
                    . 'and set "card_id":"' . $expected_card_id . '". Do not choose, rename, or mention a different card.',
            );
            $retry = AllScented_AI_Upstream::chat($messages, $uuid, $request_id, (string) $sess->persona);
            if (!is_wp_error($retry)) {
                $retry_usage = is_array($retry['usage']) ? $retry['usage'] : array();
                $usage['prompt_tokens']     += (int) ($retry_usage['prompt_tokens'] ?? 0);
                $usage['completion_tokens'] += (int) ($retry_usage['completion_tokens'] ?? 0);
                $actual += AllScented_AI_Upstream::cost_micros($retry_usage, (string) $retry['model']);
                $last_model = (string) $retry['model'];
                $parsed = AllScented_AI_Upstream::parse_output((string) $retry['content'], $whitelist);
            } else {
                $parsed = $retry;
            }
        }

        if (is_wp_error($parsed)
            || ($expected_card_id !== '' && (string) ($parsed['card_id'] ?? '') !== $expected_card_id)) {
            AllScented_AI_Ledger::release($request_id);
            if ($must_recommend) {
                $cards = AllScented_AI_Upstream::recommendations_for_done(
                    (string) $sess->persona,
                    $history,
                    $message,
                    $whitelist
                );
                return self::json(array(
                    'fallback'          => false,
                    'code'              => 'ok',
                    'reply'             => AllScented_AI_Config::neutral_unavailable(),
                    'options'           => array(),
                    'product_ids'       => array_map(function ($product) {
                        return (int) $product['id'];
                    }, $cards['products']),
                    'products'          => $cards['products'],
                    'external_products' => $cards['external_products'],
                    'done'              => true,
                    'safety_flag'       => 'none',
                    'rounds_left'       => max(0, AllScented_AI_Config::max_rounds() - (int) $sess->turn_count),
                ), 200);
            }
            return self::json(array(
                'fallback'    => true,
                'code'        => 'advisor_unavailable',
                'reply'       => AllScented_AI_Config::neutral_unavailable(),
                'options'     => array(),
                'products'    => array(),
                'done'        => false,
                'safety_flag' => 'none',
                'rounds_left' => max(0, AllScented_AI_Config::max_rounds() - (int) $sess->turn_count),
            ), 200);
        }

        if ((int) ($usage['prompt_tokens'] ?? 0) < 1 || (int) ($usage['completion_tokens'] ?? 0) < 1) {
            $usage  = AllScented_AI_Upstream::estimate_usage($messages, (string) $parsed['reply']);
            $actual = AllScented_AI_Upstream::cost_micros($usage, $last_model);
        }
        $rounds_left = max(0, AllScented_AI_Config::max_rounds() - ((int) $sess->turn_count + 1));

        $is_done = $post_reco
            ? ($rounds_left === 0)
            : (!empty($parsed['done']) || $must_recommend || $rounds_left === 0);
        $external_products = array();
        if ($is_done && !$post_reco) {
            $cards = AllScented_AI_Upstream::recommendations_for_done(
                (string) $sess->persona,
                $history,
                $message,
                $whitelist,
                (array) ($parsed['recommendations'] ?? array()),
                (array) ($parsed['product_ids'] ?? array())
            );
            $products          = $cards['products'];
            $external_products = $cards['external_products'];
        } elseif ($post_reco) {
            $products = array();
        } else {
            $quote   = AllScented_AI_Upstream::quote_from_conversation($history, $message);
            $user_text = AllScented_AI_Upstream::conversation_text($history, $message);
            $products = AllScented_AI_Upstream::hydrate_products(
                (array) $parsed['product_ids'],
                $whitelist,
                (array) ($parsed['recommendations'] ?? array()),
                $quote,
                $user_text
            );
        }

        $safe = array(
            'fallback'          => false,
            'code'              => 'ok',
            'reply'             => (string) $parsed['reply'],
            'options'           => ($is_done || $post_reco) ? array() : array_slice((array) $parsed['options'], 0, 4),
            'product_ids'       => array_values(array_map(function ($product) {
                return (int) $product['id'];
            }, $products)),
            'products'          => $products,
            'external_products' => $external_products,
            'done'              => $is_done,
            'safety_flag'       => (string) $parsed['safety_flag'],
            'rounds_left'       => $rounds_left,
        );
        if ($must_recommend) {
            $safe['followups_left'] = 2;
        } elseif ($post_reco) {
            $safe['followups_left'] = max(0, 2 - ($reco_followups + 1));
        }
        if ($token_refresh !== '') {
            $safe['token'] = $token_refresh;
        }
        if ((string) $sess->persona === 'echo' && is_array($tarot_card) && !empty($tarot_card['id'])) {
            $safe['tarot'] = AllScented_AI_Tarot::public_payload($tarot_card);
        }

        AllScented_AI_Ledger::settle(
            $request_id,
            $actual,
            (int) ($usage['prompt_tokens'] ?? 0),
            (int) ($usage['completion_tokens'] ?? 0),
            wp_json_encode($safe)
        );

        $messages_table = AllScented_AI_Ledger::table('messages');
        $now = gmdate('Y-m-d H:i:s');
        $wpdb->insert($messages_table, array(
            'session_uuid'      => $uuid,
            'role'              => 'user',
            'content_redacted'  => $message,
            'content_hash'      => hash('sha256', $message),
            'tokens_in'         => 0,
            'tokens_out'        => 0,
            'model'             => '',
            'cost_micros'       => 0,
            'flags'             => '',
            'created_at'        => $now,
        ));
        $wpdb->insert($messages_table, array(
            'session_uuid'      => $uuid,
            'role'              => 'assistant',
            'content_redacted'  => AllScented_AI_Redact::text((string) $parsed['reply']),
            'content_hash'      => hash('sha256', (string) $parsed['reply']),
            'tokens_in'         => (int) ($usage['prompt_tokens'] ?? 0),
            'tokens_out'        => (int) ($usage['completion_tokens'] ?? 0),
            'model'             => 'advisor',
            'cost_micros'       => $actual,
            'flags'             => substr(($is_done && !$post_reco ? 'reco:' : '') . (string) $parsed['safety_flag'], 0, 32),
            'created_at'        => $now,
        ));

        $turns   = (int) $sess->turn_count + 1;
        $summary = self::summary_line(
            self::persona_name((string) $sess->persona),
            $turns,
            self::first_user_message($uuid),
            (string) $parsed['reply']
        );

        $wpdb->update($sessions, array(
            'turn_count'     => $turns,
            'cost_micros'    => (int) $sess->cost_micros + $actual,
            'summary'        => $summary,
            'summary_status' => 'ready',
            'updated_at'     => $now,
            'expires_at'     => gmdate('Y-m-d H:i:s', time() + self::SESSION_TTL),
        ), array('session_uuid' => $uuid));

        return self::json($safe, 200);
    }

    /**
     * Deterministic, redacted one-line summary for the admin list.
     */
    public static function summary_line(string $persona_name, int $turns, string $first_user, string $last_reply): string {
        // Defensive: the summary is stored and rendered in wp-admin, so redact
        // both inputs even when callers already pass redacted message text.
        $first = trim(preg_replace('/\s+/u', ' ', AllScented_AI_Redact::text($first_user)));
        $last  = trim(preg_replace('/\s+/u', ' ', AllScented_AI_Redact::text($last_reply)));
        if ($first === '' && $last === '') {
            return sprintf('%s · %d rounds', $persona_name, max(0, $turns));
        }
        $opening = AllScented_AI_Text::substr($first !== '' ? $first : $last, 0, 110);
        return sprintf('%s · %d rounds · "%s"', $persona_name, max(0, $turns), $opening);
    }

    /**
     * Whether a recommendation turn already happened, and how many user
     * follow-up turns came after it. Used to keep the post-reco window open.
     *
     * @return array{0: bool, 1: int}
     */
    private static function recommendation_state(string $uuid): array {
        global $wpdb;
        $table = AllScented_AI_Ledger::table('messages');
        $reco_id = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM {$table} WHERE session_uuid = %s AND role = 'assistant' AND flags LIKE %s ORDER BY id ASC LIMIT 1",
            $uuid,
            'reco:%'
        ));
        if ($reco_id <= 0) {
            return array(false, 0);
        }
        $followups = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$table} WHERE session_uuid = %s AND role = 'user' AND id > %d",
            $uuid,
            $reco_id
        ));
        return array(true, $followups);
    }

    private static function history(string $uuid): array {
        global $wpdb;
        $table = AllScented_AI_Ledger::table('messages');
        $rows  = $wpdb->get_results($wpdb->prepare(
            "SELECT role, content_redacted FROM {$table} WHERE session_uuid = %s ORDER BY id DESC LIMIT 8",
            $uuid
        ), ARRAY_A);
        if (!is_array($rows)) {
            return array();
        }
        $rows = array_reverse($rows);
        $out  = array();
        foreach ($rows as $row) {
            $out[] = array(
                'role'    => (string) $row['role'],
                'content' => (string) $row['content_redacted'],
            );
        }
        return $out;
    }

    private static function first_user_message(string $uuid): string {
        global $wpdb;
        $table = AllScented_AI_Ledger::table('messages');
        $value = $wpdb->get_var($wpdb->prepare(
            "SELECT content_redacted FROM {$table} WHERE session_uuid = %s AND role = 'user' ORDER BY id ASC LIMIT 1",
            $uuid
        ));
        return is_string($value) ? $value : '';
    }

    private static function persona_name(string $persona): string {
        $all = AllScented_AI_Config::personas();
        return isset($all[$persona]['name']) ? (string) $all[$persona]['name'] : 'Advisor';
    }

    private static function same_origin(): bool {
        $source = (string) ($_SERVER['HTTP_ORIGIN'] ?? '');
        if ($source === '') {
            $source = (string) ($_SERVER['HTTP_REFERER'] ?? '');
        }
        if ($source === '') {
            return false;
        }
        $host = wp_parse_url($source, PHP_URL_HOST);
        $home = wp_parse_url(home_url('/'), PHP_URL_HOST);
        if (!is_string($host) || !is_string($home) || $host === '' || $home === '') {
            return false;
        }
        return strcasecmp($host, $home) === 0;
    }

    private static function ip_hash(): string {
        $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown');
        return AllScented_AI_Token::ip_hash($ip, (string) ALLSCENTED_AI_TOKEN_SECRET);
    }

    public static function products_cache_key(): string {
        return 'allscented_ai_products_v' . self::PRODUCTS_CACHE_VERSION;
    }

    public static function invalidate_product_cache($post_id = 0): void {
        delete_transient(self::products_cache_key());
    }

    public static function invalidate_product_cache_on_term($term_id, $tt_id, $taxonomy): void {
        if ($taxonomy === 'product_cat') {
            self::invalidate_product_cache();
        }
    }

    public static function register_product_cache_invalidation(): void {
        add_action('save_post_product', array(__CLASS__, 'invalidate_product_cache'), 10, 1);
        add_action('woocommerce_update_product', array(__CLASS__, 'invalidate_product_cache'), 10, 1);
        add_action('edited_term', array(__CLASS__, 'invalidate_product_cache_on_term'), 10, 3);
    }

    private static function rate_ok(string $key, int $limit, int $window): bool {
        $bucket = 'allscented_ai_rl_' . hash('sha256', $key);
        $now    = time();
        $state  = get_transient($bucket);
        if (!is_array($state) || (int) ($state['reset'] ?? 0) <= $now) {
            set_transient($bucket, array('count' => 1, 'reset' => $now + $window), $window);
            return true;
        }
        if ((int) ($state['count'] ?? 0) >= $limit) {
            return false;
        }
        $state['count'] = (int) $state['count'] + 1;
        set_transient($bucket, $state, max(1, (int) $state['reset'] - $now));
        return true;
    }

    private static function is_uuid(string $value): bool {
        return (bool) preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i', $value);
    }

    private static function uuid(): string {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }

    private static function no_powered_by(): void {
        if (!headers_sent()) {
            header_remove('X-Powered-By');
        }
    }

    /**
     * @param array<string, mixed> $payload
     * @param array<string, string> $headers
     */
    private static function json(array $payload, int $status, array $headers = array()): WP_REST_Response {
        self::no_powered_by();
        $response = new WP_REST_Response($payload, $status);
        $response->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
        $response->header('Pragma', 'no-cache');
        $response->header('X-Content-Type-Options', 'nosniff');
        foreach ($headers as $name => $value) {
            $response->header($name, $value);
        }
        return $response;
    }
}

AllScented_AI_Rest::register_product_cache_invalidation();
