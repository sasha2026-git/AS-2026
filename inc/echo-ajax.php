<?php
/**
 * Echo ritual + shared crisis AJAX endpoints.
 *
 * Server-side draw only: the browser never receives the deck or a card before
 * the draw is committed. User free text is used for crisis detection and then
 * discarded; it is never stored in the session transient or written to logs.
 */

function allscented_echo_ajax_nonce() {
    if (!check_ajax_referer('allscented_ai_nonce', 'nonce', false)) {
        wp_send_json_error(array(
            'code' => 'bad_nonce',
            'message' => 'This session has expired. Please refresh the page.',
        ), 403);
    }
}

function allscented_echo_ajax_text($key, $default = '') {
    if (!isset($_POST[$key])) {
        return $default;
    }
    return sanitize_text_field(wp_unslash($_POST[$key]));
}

function allscented_echo_ajax_session() {
    $token = allscented_echo_ajax_text('token');
    if ($token === '') {
        wp_send_json_error(array('code' => 'missing_token', 'message' => 'Missing session token.'), 400);
    }
    $state = allscented_echo_state_get($token);
    if (!is_array($state)) {
        wp_send_json_error(array('code' => 'session_expired', 'message' => 'This reading has expired. Please start again.'), 410);
    }
    return array($token, $state);
}

function allscented_echo_ajax_crisis_or_continue($persona, $texts, $token = '') {
    $haystack = implode(' ', array_filter(array_map('strval', (array) $texts), 'strlen'));
    if (!allscented_ai_detect_crisis($haystack)) {
        return false;
    }
    allscented_ai_log_crisis($persona, $token);
    wp_send_json_success(allscented_ai_crisis_payload($persona));
    return true;
}

function allscented_echo_ajax_start() {
    allscented_echo_ajax_nonce();

    $topic_input = allscented_echo_ajax_text('topic');
    $free_text = allscented_echo_ajax_text('text');
    $topic = allscented_echo_topic($topic_input);

    if ($free_text === '' && $topic['id'] === 'custom' && $topic_input === '') {
        wp_send_json_error(array(
            'code' => 'missing_topic',
            'message' => 'Choose a topic or write your question first.',
        ), 400);
    }

    $check_text = $topic_input . ' ' . $free_text;
    if (allscented_echo_ajax_crisis_or_continue('echo', array($check_text), 'echo-start-' . microtime(true))) {
        return;
    }

    if ($free_text !== '') {
        $topic = array('id' => 'custom', 'label' => 'Your own question');
    }

    $seed = allscented_echo_make_seed();
    $time_factor = allscented_echo_time_factor();
    $token = allscented_echo_session_token();
    $data = allscented_echo_content();

    $state = array(
        'persona' => 'echo',
        'seed' => (int) $seed,
        'time_factor' => (string) $time_factor,
        'topic' => $topic['id'],
        'topic_label' => $topic['label'],
        'drawn' => array(),
        'excluded' => array(),
        'closed' => false,
        'created_at' => time(),
    );
    allscented_echo_state_set($token, $state);

    allscented_ai_log_event('echo_start', array(
        'session_hash' => substr(hash('sha256', $token), 0, 16),
        'seed' => (int) $seed,
        'time_factor' => (string) $time_factor,
        'topic' => $topic['id'],
    ));

    $position = allscented_echo_position_en(1);
    wp_send_json_success(array(
        'token' => $token,
        'topic' => $topic,
        'round' => 1,
        'max_rounds' => (int) $data['max_rounds'],
        'min_rounds' => (int) $data['min_rounds'],
        'position' => $position,
        'can_deepen' => (int) $data['max_rounds'] > 1,
    ));
}
add_action('wp_ajax_allscented_echo_start', 'allscented_echo_ajax_start');
add_action('wp_ajax_nopriv_allscented_echo_start', 'allscented_echo_ajax_start');

function allscented_echo_ajax_draw() {
    allscented_echo_ajax_nonce();
    list($token, $state) = allscented_echo_ajax_session();

    if (!empty($state['closed'])) {
        wp_send_json_error(array('code' => 'closed', 'message' => 'This reading is already closed.'), 409);
    }

    $round = isset($_POST['round']) ? absint(wp_unslash($_POST['round'])) : 0;
    $drawn_count = isset($state['drawn']) && is_array($state['drawn']) ? count($state['drawn']) : 0;
    $max_rounds = (int) allscented_echo_content()['max_rounds'];

    if ($round !== $drawn_count + 1) {
        wp_send_json_error(array(
            'code' => 'bad_round',
            'message' => 'The draw sequence is out of order. Please refresh and start again.',
        ), 409);
    }
    if ($round < 1 || $round > $max_rounds) {
        wp_send_json_error(array('code' => 'max_rounds', 'message' => 'This reading has reached its final round.'), 409);
    }

    $draw = allscented_echo_draw_one(
        (int) $state['seed'],
        $round,
        (string) $state['time_factor'],
        isset($state['excluded']) ? $state['excluded'] : array()
    );
    if (!$draw) {
        wp_send_json_error(array('code' => 'draw_failed', 'message' => 'The deck is empty. Please start again.'), 500);
    }

    $state['drawn'][] = $draw;
    $state['excluded'][] = $draw['card']['id'];
    allscented_echo_state_set($token, $state);

    allscented_echo_log_draw($token, (int) $state['seed'], (string) $state['time_factor'], $draw, count($state['drawn']));

    $reading = allscented_echo_build_interpretation($draw, $state['topic']);
    $relation = count($state['drawn']) >= 2 ? allscented_echo_build_relation($state['drawn']) : null;
    $can_deepen = count($state['drawn']) < $max_rounds;
    $next_round = $can_deepen ? count($state['drawn']) + 1 : null;

    wp_send_json_success(array(
        'draw' => allscented_echo_public_draw($draw),
        'reading' => $reading,
        'relation' => $relation,
        'drawn_count' => count($state['drawn']),
        'max_rounds' => $max_rounds,
        'can_deepen' => $can_deepen,
        'next_position' => $next_round ? allscented_echo_position_en($next_round) : null,
    ));
}
add_action('wp_ajax_allscented_echo_draw', 'allscented_echo_ajax_draw');
add_action('wp_ajax_nopriv_allscented_echo_draw', 'allscented_echo_ajax_draw');

function allscented_echo_ajax_close() {
    allscented_echo_ajax_nonce();

    $token = allscented_echo_ajax_text('token');
    $state = $token !== '' ? allscented_echo_state_get($token) : null;
    if ($token !== '' && !is_array($state)) {
        wp_send_json_error(array('code' => 'session_expired', 'message' => 'This reading has expired. Please start again.'), 410);
    }

    // Topic-only closing: "Show me scents now" before any card is drawn.
    // The same builder runs, so the picks stay non-empty with zero draws.
    $topic_only = !is_array($state);
    if ($topic_only) {
        $topic = allscented_echo_topic(allscented_echo_ajax_text('topic'));
        $state = array(
            'persona' => 'echo',
            'seed' => 0,
            'time_factor' => allscented_echo_time_factor(),
            'topic' => $topic['id'],
            'topic_label' => $topic['label'],
            'drawn' => array(),
            'excluded' => array(),
            'closed' => false,
        );
    }

    $drawn = isset($state['drawn']) && is_array($state['drawn']) ? $state['drawn'] : array();
    $closing = allscented_echo_build_closing($drawn, $state['topic']);

    if (!$topic_only) {
        $state['closed'] = true;
        $state['closed_at'] = time();
        allscented_echo_state_set($token, $state);
    }

    allscented_ai_log_event('echo_close', array(
        'session_hash' => $topic_only ? 'topic-only' : substr(hash('sha256', $token), 0, 16),
        'seed' => (int) $state['seed'],
        'drawn_count' => count($drawn),
    ));

    wp_send_json_success($closing);
}
add_action('wp_ajax_allscented_echo_close', 'allscented_echo_ajax_close');
add_action('wp_ajax_nopriv_allscented_echo_close', 'allscented_echo_ajax_close');

/**
 * Per-card follow-up. The server holds the current card; the browser only
 * sends session token, free text, and the round it is looking at. Raw text is
 * discarded after the answer is built (never stored in the session or logs).
 */
function allscented_echo_ajax_followup() {
    allscented_echo_ajax_nonce();
    list($token, $state) = allscented_echo_ajax_session();

    if (!empty($state['closed'])) {
        wp_send_json_error(array('code' => 'closed', 'message' => 'This reading is already closed.'), 409);
    }

    $text = allscented_echo_ajax_text('text');
    if (trim($text) === '') {
        wp_send_json_error(array('code' => 'empty_text', 'message' => 'Write a question first.'), 400);
    }

    // Crisis detection runs before any counters so a crisis always aborts.
    if (allscented_echo_ajax_crisis_or_continue('echo', array($text), $token)) {
        return;
    }

    $round = isset($_POST['round']) ? absint(wp_unslash($_POST['round'])) : 0;
    $drawn = isset($state['drawn']) && is_array($state['drawn']) ? $state['drawn'] : array();
    $drawn_count = count($drawn);
    if ($round < 1 || $round !== $drawn_count) {
        wp_send_json_error(array(
            'code' => 'bad_round',
            'message' => 'This card is no longer the current one. Please refresh and start again.',
        ), 409);
    }

    $draw = $drawn[$drawn_count - 1];
    $max_per_round = 2;
    $max_per_session = 8;
    $followups = isset($state['followups']) && is_array($state['followups']) ? $state['followups'] : array();
    $used = isset($followups[$round]) ? (int) $followups[$round] : 0;
    $total = isset($state['followup_total']) ? (int) $state['followup_total'] : 0;

    if ($used >= $max_per_round || $total >= $max_per_session) {
        wp_send_json_success(array(
            'round' => $round,
            'segments' => array(),
            'text' => '',
            'suggestions' => array(),
            'followups_used' => $used,
            'followups_left' => 0,
            'limit_reached' => true,
            'guidance' => 'You have asked two follow-ups for this card. Draw the next card when you are ready, or close the reading.',
        ));
    }

    $used++;
    $total++;
    $followups[$round] = $used;
    $state['followups'] = $followups;
    $state['followup_total'] = $total;
    allscented_echo_state_set($token, $state);

    $answer = allscented_echo_build_followup($draw, $state['topic'], $text, $used);

    allscented_ai_log_event('echo_followup', array(
        'session_hash' => substr(hash('sha256', $token), 0, 16),
        'round' => (int) $round,
        'count' => (int) $used,
        'total' => (int) $total,
    ));

    wp_send_json_success(array_merge($answer, array(
        'round' => $round,
        'max_per_round' => $max_per_round,
        'max_per_session' => $max_per_session,
    )));
}
add_action('wp_ajax_allscented_echo_followup', 'allscented_echo_ajax_followup');
add_action('wp_ajax_nopriv_allscented_echo_followup', 'allscented_echo_ajax_followup');

/**
 * Shared crisis probe. Luná currently uses fixed option pills, so this is a
 * no-op unless a future free-text field is added; Echo's start endpoint calls
 * the same detector directly.
 */
function allscented_ai_ajax_crisis() {
    allscented_echo_ajax_nonce();
    $persona = allscented_echo_ajax_text('persona', 'unknown');
    $text = allscented_echo_ajax_text('text');
    allscented_echo_ajax_crisis_or_continue($persona, array($text), 'crisis-probe-' . microtime(true));
    wp_send_json_success(array('crisis' => false));
}
add_action('wp_ajax_allscented_ai_crisis', 'allscented_ai_ajax_crisis');
add_action('wp_ajax_nopriv_allscented_ai_crisis', 'allscented_ai_ajax_crisis');
