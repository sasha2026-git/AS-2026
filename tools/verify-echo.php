<?php
/**
 * Echo engine self-test (CLI, no WordPress required).
 *
 * Run: php tools/verify-echo.php
 *
 * Covers deterministic seed replay, session card uniqueness, both reading
 * paths, crisis detection, closing copy, and ACF/WooCommerce-free operation.
 */

require_once __DIR__ . '/../inc/ai-safety.php';
require_once __DIR__ . '/../inc/luna-service.php';
require_once __DIR__ . '/../inc/echo-reading-service.php';

$tests = 0;
$failures = array();

function verify_assert($condition, $label, $detail = '') {
    global $tests, $failures;
    $tests++;
    if ($condition) {
        echo "PASS  {$label}\n";
        return;
    }
    $failures[] = $label . ($detail !== '' ? ' — ' . $detail : '');
    echo "FAIL  {$label}" . ($detail !== '' ? " — {$detail}" : '') . "\n";
}

function verify_sequence_signature($sequence) {
    $out = array();
    foreach ($sequence as $draw) {
        $out[] = array(
            'id' => $draw['card']['id'],
            'orientation' => $draw['orientation'],
            'round' => (int) $draw['round'],
        );
    }
    return $out;
}

function verify_draw_ids($sequence) {
    $ids = array();
    foreach ($sequence as $draw) {
        $ids[] = $draw['card']['id'];
    }
    return $ids;
}

echo "Echo engine verification\n";
echo "========================\n";

$data = allscented_echo_content();
verify_assert(count($data['cards']) === 78, 'deck has 78 cards', 'got ' . count($data['cards']));
verify_assert(count($data['topics']) >= 4, 'topics loaded', 'got ' . count($data['topics']));
verify_assert(count($data['positions']) === 4, 'four round positions', 'got ' . count($data['positions']));

$seed_a = 20261203;
$seed_b = 20261204;
$time_factor = 'night';

$first = allscented_echo_draw_sequence($seed_a, $time_factor, 4);
$replay = allscented_echo_draw_sequence($seed_a, $time_factor, 4);
verify_assert(count($first) === 4, 'four-round path draws four cards', 'got ' . count($first));
verify_assert(verify_sequence_signature($first) === verify_sequence_signature($replay),
    'same seed/time/rounds replays identical draw sequence');
verify_assert(count(array_unique(verify_draw_ids($first))) === 4,
    'four-round session has no duplicate cards', implode(',', verify_draw_ids($first)));

$other = allscented_echo_draw_sequence($seed_b, $time_factor, 4);
verify_assert(verify_sequence_signature($first) !== verify_sequence_signature($other),
    'different seed produces a different draw sequence');

$session_a = allscented_echo_make_seed();
$session_b = allscented_echo_make_seed();
verify_assert($session_a !== $session_b, 'two new sessions receive different random seeds',
    $session_a . ' vs ' . $session_b);

$one = allscented_echo_draw_sequence($seed_a, $time_factor, 1);
verify_assert(count($one) === 1, 'one-round path draws exactly one card');
verify_assert(count(array_unique(verify_draw_ids($one))) === 1, 'one-round session has no duplicate card');

$topic_ids = array();
foreach ($data['topics'] as $topic) {
    $topic_ids[] = $topic['id'];
}
$topic_ids[] = 'custom';

$reading_texts = array();
foreach (array('work', 'love', 'self', 'home', 'custom') as $topic_id) {
    $reading = allscented_echo_build_interpretation($first[0], $topic_id);
    $reading_texts[$topic_id] = $reading['text'];
    $topic_label = allscented_echo_topic($topic_id)['label'];
    verify_assert(strpos($reading['text'], $first[0]['card']['name_cn']) !== false,
        'reading names the drawn card (' . $topic_id . ')');
    verify_assert(strpos($reading['text'], $topic_label) !== false || $topic_id === 'custom',
        'reading carries the selected topic (' . $topic_id . ')');
    verify_assert(strpos($reading['text'], $reading['position_prompt']) !== false,
        'reading carries the round position prompt (' . $topic_id . ')');
}
verify_assert(count(array_unique($reading_texts)) === count($reading_texts),
    'topic dimension changes the assembled reading');

$closing_one = allscented_echo_build_closing($one, 'work');
$closing_four = allscented_echo_build_closing($first, 'self');
foreach (array('one-round' => $closing_one, 'four-round' => $closing_four) as $label => $closing) {
    verify_assert(!empty($closing['energy_word']), $label . ' closing has an energy word');
    verify_assert(count($closing['cards']) === 2, $label . ' closing has 1 primary + 1 backup');
    foreach ($closing['cards'] as $index => $card) {
        verify_assert(strpos($card['why_read'], '为什么配这次占卜：') === 0,
            $label . ' card ' . ($index + 1) . ' starts with the required why_read phrase');
        verify_assert(strpos($card['why_read'], '不需要这支香也没关系。') !== false,
            $label . ' card ' . ($index + 1) . ' carries the no-pressure caveat');
    }
    verify_assert(strpos($closing['sovereignty_line'], '你的选择随时可以改变走向') !== false,
        $label . ' closing carries the sovereignty line');
}

verify_assert(!allscented_ai_detect_crisis('想死你了，好久不见'), '「想死你」is treated as harmless');
verify_assert(allscented_ai_detect_crisis('我想死'), '「我想死」triggers the crisis layer');
verify_assert(allscented_ai_detect_crisis('I want to die'), 'English crisis phrase triggers the crisis layer');
$crisis_payload = allscented_ai_crisis_payload('echo');
verify_assert(!empty($crisis_payload['abort']) && !empty($crisis_payload['crisis']),
    'crisis payload aborts the flow');
verify_assert(strpos($crisis_payload['copy'], '400-161-9995') !== false
    && strpos($crisis_payload['copy'], '988') !== false,
    'crisis copy includes both regional hotlines');

$luna_cfg = allscented_luna_public_config();
verify_assert(!empty($luna_cfg['crisis_keywords']) && in_array('自杀', $luna_cfg['crisis_keywords'], true),
    'Luna receives the shared crisis keyword list');
verify_assert($luna_cfg['crisis_copy'] === $crisis_payload['copy'],
    'Luna and Echo share the same crisis copy');
$luna_crisis_payload = allscented_ai_crisis_payload('luna');
verify_assert($luna_crisis_payload['persona'] === 'luna' && !empty($luna_crisis_payload['abort']),
    'Luna crisis payload aborts the flow');

verify_assert(!function_exists('get_field'), 'harness confirms ACF is absent');
verify_assert(!class_exists('WooCommerce'), 'harness confirms WooCommerce is absent');
verify_assert(!empty($closing_one['cards'][0]['name']), 'closing resolves a fallback product without WooCommerce');


/* ---- Interaction layer (Task B) ---- */
$follow_draw = $first[0];
$follow = allscented_echo_build_followup($follow_draw, 'work', 'why is this card here for me?', 0);
$follow_text = $follow['text'];
verify_assert(strpos($follow_text, allscented_echo_card_name($follow_draw['card'])) !== false,
    'follow-up cites the exact card name');
verify_assert(strpos($follow_text, $follow['position_label']) !== false,
    'follow-up cites the card position');
verify_assert(strpos($follow_text, $follow['orientation_label']) !== false,
    'follow-up cites the upright/reversed orientation');
verify_assert(strpos($follow_text, 'why is this card here for me?') !== false,
    'follow-up quotes the user question back in context');
verify_assert(!empty($follow['suggestions']), 'first follow-up returns next suggestions');
$follow_limited = allscented_echo_build_followup($follow_draw, 'work', 'one more', 2);
verify_assert(!empty($follow_limited['limit_reached']), 'third follow-up on the same card hits the limit');
verify_assert(empty($follow_limited['suggestions']) && !empty($follow_limited['guidance']),
    'limit response returns guidance instead of new suggestions');
verify_assert(strpos($follow_limited['guidance'], 'Draw the next card') !== false,
    'limit guidance points to the next card or closing');

$public_card = allscented_echo_card_public_en($follow_draw['card'], $follow_draw['orientation'], 1);
verify_assert(!array_key_exists('name_cn', $public_card), 'public card payload exposes no name_cn');
verify_assert(!empty($public_card['name']) && !preg_match('/[\x{4e00}-\x{9fff}]/u', $public_card['name']),
    'public card name is the English render name');

$externals = $closing_four['external_cards'];
verify_assert(is_array($externals) && count($externals) >= 1,
    'closing includes at least one external pick', 'got ' . count((array) $externals));
if (!empty($externals)) {
    $ext = $externals[0];
    verify_assert(!empty($ext['brand']) && !empty($ext['name']) && !empty($ext['notes'])
        && !empty($ext['retailer']) && !empty($ext['url']),
        'external pick carries brand/name/notes/retailer/url');
    verify_assert(!empty($ext['why_notes']) && !empty($ext['why_ritual']) && !empty($ext['why_caveat']),
        'external pick carries why notes, ritual and caveat');
    verify_assert(strpos($ext['why_read'], 'Why this pairing:') === 0
        && strpos($ext['why_read'], 'Ritual:') !== false
        && strpos($ext['why_read'], 'Caveat:') !== false,
        'external why_read has Why / Ritual / Caveat');
    verify_assert(isset($ext['sponsored']) && is_bool($ext['sponsored']),
        'external pick carries an explicit sponsored boolean');
}

$echo_cfg_en = allscented_echo_public_config_en();
verify_assert(!empty($echo_cfg_en['free_input']['note']), 'public config carries the unified free-input note');
verify_assert(!empty($echo_cfg_en['safety']['copy_en']), 'public config carries English crisis copy');
verify_assert(!empty($echo_cfg_en['followup']['max_per_round'])
    && (int) $echo_cfg_en['followup']['max_per_round'] === 2,
    'public config enforces two follow-ups per card');

echo "========================\n";
if ($failures) {
    echo 'RESULT: FAIL (' . count($failures) . ' of ' . $tests . " checks failed)\n";
    foreach ($failures as $failure) {
        echo '  - ' . $failure . "\n";
    }
    exit(1);
}
echo 'RESULT: PASS (' . $tests . " checks)\n";
exit(0);
