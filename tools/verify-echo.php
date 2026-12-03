<?php
/**
 * Echo / Luná engine self-test (CLI, no WordPress required).
 *
 * Run: php tools/verify-echo.php
 *
 * Covers deterministic seed replay, session card uniqueness, both reading
 * paths, crisis detection, closing copy, ACF/WooCommerce-free operation, and a
 * hard CJK gate over every string in the generated Echo + Luná content.
 */

require_once __DIR__ . '/../inc/ai-safety.php';
require_once __DIR__ . '/../inc/luna-service.php';
require_once __DIR__ . '/../inc/echo-reading-service.php';

// Task B still reads the retired name_cn/name_en keys at runtime; those
// warnings are expected until the renderer switches to `name`. Suppress only
// this known transitional warning so real warnings from the harness still show.
set_error_handler(static function ($errno, $errstr) {
    if ($errno === E_WARNING && preg_match('/Undefined array key "(name_cn|name_en)"/', $errstr)) {
        return true;
    }
    return false;
});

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

function verify_cjk_regex() {
    // Han, kana, Hangul, CJK punctuation (、。「」), and full-width forms.
    return '/[\p{Han}\p{Hiragana}\p{Katakana}\p{Hangul}\x{3000}-\x{303F}\x{FF00}-\x{FFEF}]/u';
}

function verify_cjk_scan($value, $path, &$hits) {
    if (is_string($value)) {
        if (preg_match(verify_cjk_regex(), $value, $match)) {
            $position = function_exists('mb_strpos') ? mb_strpos($value, $match[0], 0, 'UTF-8') : strpos($value, $match[0]);
            $position = $position === false ? 0 : $position;
            $start = max(0, $position - 30);
            $snippet = function_exists('mb_substr')
                ? mb_substr($value, $start, 80, 'UTF-8')
                : substr($value, $start, 80);
            $hits[] = array(
                'path' => $path,
                'match' => $match[0],
                'snippet' => $snippet,
            );
        }
        return;
    }
    if (!is_array($value)) {
        return;
    }
    foreach ($value as $key => $item) {
        verify_cjk_scan($item, $path . '[' . $key . ']', $hits);
    }
}

function verify_denylist_rules() {
    return array(
        'CJK title brackets' => '/《|》/u',
        'The Body Keeps the Score' => '/The Body Keeps the Score|Body Keeps the Score|van der Kolk/i',
        'What the Nose Knows' => '/What the Nose Knows|Avery Gilbert|\bGilbert\b/i',
        'Clinical Aromatherapy' => '/Clinical Aromatherapy|\bBuckle\b/',
        'Mindfulness in Plain English' => '/Mindfulness in Plain English|Gunaratana/i',
        'Feeling Good' => '/Feeling Good|David Burns/',
        'Chemistry of Essential Oils' => '/Chemistry of Essential Oils/i',
        'The Fragrant Mind' => '/The Fragrant Mind|Worwood/i',
        'Complete Book of Essential Oils' => '/Complete Book of Essential Oils|The Complete Book of Essential Oils and Aromatherapy/i',
        'Proust attribution' => '/\bProust\b/',
        'research attribution' => '/studies show|research shows|research says|according to (?:a |the )?(?:study|studies|research)|experimental(?:ly)? support/i',
    );
}

function verify_denylist_scan_text($text, $path, &$hits) {
    foreach (verify_denylist_rules() as $label => $pattern) {
        if (!preg_match_all($pattern, $text, $matches, PREG_OFFSET_CAPTURE)) {
            continue;
        }
        foreach ($matches[0] as $match) {
            $offset = (int) $match[1];
            $start = max(0, $offset - 45);
            $snippet = function_exists('mb_substr')
                ? mb_substr($text, $start, 100, 'UTF-8')
                : substr($text, $start, 100);
            $hits[] = array(
                'path' => $path,
                'rule' => $label,
                'match' => $match[0],
                'snippet' => trim(preg_replace('/\s+/', ' ', $snippet)),
            );
        }
    }
}

function verify_denylist_scan_value($value, $path, &$hits) {
    if (is_string($value)) {
        verify_denylist_scan_text($value, $path, $hits);
        return;
    }
    if (!is_array($value)) {
        return;
    }
    foreach ($value as $key => $item) {
        verify_denylist_scan_value($item, $path . '[' . $key . ']', $hits);
    }
}

function verify_strip_frontmatter($text) {
    if (preg_match('/\A---\r?\n.*?\r?\n---\r?\n/s', $text, $match)) {
        return substr($text, strlen($match[0]));
    }
    return $text;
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

/* ---- Element/time weighting (regression for mismatch between deck and boost keys) ---- */
$weight_cards = array();
foreach ($data['cards'] as $card) {
    $element = isset($card['element']) ? (string) $card['element'] : '';
    if ($element === '' || !empty($card['is_major']) || isset($weight_cards[$element])) {
        continue;
    }
    $weight_cards[$element] = $card;
}
verify_assert(isset($weight_cards['Fire'], $weight_cards['Air'], $weight_cards['Water'], $weight_cards['Earth']),
    'deck exposes minor cards for all four English element keys',
    implode(',', array_keys($weight_cards)));

$fire_morning = allscented_echo_weight($weight_cards['Fire'], 1, 'morning');
$fire_afternoon = allscented_echo_weight($weight_cards['Fire'], 1, 'afternoon');
$air_morning = allscented_echo_weight($weight_cards['Air'], 1, 'morning');
$air_afternoon = allscented_echo_weight($weight_cards['Air'], 1, 'afternoon');
$water_morning = allscented_echo_weight($weight_cards['Water'], 1, 'morning');
$water_afternoon = allscented_echo_weight($weight_cards['Water'], 1, 'afternoon');
$earth_morning = allscented_echo_weight($weight_cards['Earth'], 1, 'morning');
$earth_afternoon = allscented_echo_weight($weight_cards['Earth'], 1, 'afternoon');

verify_assert($fire_morning > $fire_afternoon,
    'morning weights Fire above afternoon', $fire_morning . ' vs ' . $fire_afternoon);
verify_assert($air_morning > $air_afternoon,
    'morning weights Air above afternoon', $air_morning . ' vs ' . $air_afternoon);
verify_assert($water_afternoon > $water_morning,
    'afternoon weights Water above morning', $water_afternoon . ' vs ' . $water_morning);
verify_assert($earth_afternoon > $earth_morning,
    'afternoon weights Earth above morning', $earth_afternoon . ' vs ' . $earth_morning);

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
    verify_assert(!empty($first[0]['card']['name']),
        'drawn card carries an English name (' . $topic_id . ')');
    verify_assert(!empty($reading['body']),
        'reading has an English card body (' . $topic_id . ')');
    verify_assert(strpos($reading['text'], $topic_label) !== false || $topic_id === 'custom',
        'reading carries the selected topic (' . $topic_id . ')');
    verify_assert(strpos($reading['text'], $reading['position_prompt']) !== false,
        'reading carries the round position prompt (' . $topic_id . ')');
}
verify_assert(count(array_unique($reading_texts)) === count($reading_texts),
    'topic dimension changes the assembled reading');

$closing_one = allscented_echo_build_closing($one, 'work');
$closing_four = allscented_echo_build_closing($first, 'self');
$sovereignty = (string) ($data['closing']['sovereignty_line'] ?? '');
foreach (array('one-round' => $closing_one, 'four-round' => $closing_four) as $label => $closing) {
    verify_assert(!empty($closing['energy_word']), $label . ' closing has an energy word');
    verify_assert(count($closing['cards']) === 2, $label . ' closing has 1 primary + 1 backup');
    foreach ($closing['cards'] as $index => $card) {
        verify_assert(!empty($card['why_read']),
            $label . ' card ' . ($index + 1) . ' has a why_read explanation');
        verify_assert(array_key_exists('caveat', $card) && $card['caveat'] !== '',
            $label . ' card ' . ($index + 1) . ' carries the no-pressure caveat');
    }
    verify_assert($sovereignty !== '' && $closing['sovereignty_line'] === $sovereignty,
        $label . ' closing carries the English sovereignty line from the content source');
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
verify_assert(strpos($luna_cfg['crisis_copy'], '400-161-9995') !== false
    && strpos($luna_cfg['crisis_copy'], '988') !== false,
    'Luna crisis copy includes both regional hotlines');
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

/* ---- Card artwork payload (v1.15.2) ---- */
$major_card = null;
$minor_card = null;
foreach ($data['cards'] as $candidate) {
    if ($major_card === null && !empty($candidate['is_major'])) {
        $major_card = $candidate;
    }
    if ($minor_card === null && empty($candidate['is_major'])) {
        $minor_card = $candidate;
    }
    if ($major_card !== null && $minor_card !== null) {
        break;
    }
}
verify_assert($major_card !== null && $minor_card !== null,
    'deck exposes both a major and a minor card for artwork checks');

$image_pattern = '#^/assets/tarot/m(?:0[0-9]|1[0-9]|2[01])\.webp$#';
$major_payload = allscented_echo_card_public_en($major_card, 'upright', 1);
$major_legacy = allscented_echo_card_public($major_card, 'upright', 1);
verify_assert(isset($major_payload['image']) && preg_match($image_pattern, $major_payload['image']) === 1,
    'major public card image points at a local tarot webp',
    isset($major_payload['image']) ? $major_payload['image'] : 'missing');
verify_assert($major_payload['image'] === '/assets/tarot/m' . sprintf('%02d', (int) $major_payload['n']) . '.webp',
    'major image filename matches its arcana number');
verify_assert(isset($major_legacy['image']) && $major_legacy['image'] === $major_payload['image'],
    'legacy + en public card constructors agree on major image');

$minor_payload = allscented_echo_card_public_en($minor_card, 'reversed', 1);
$minor_legacy = allscented_echo_card_public($minor_card, 'reversed', 1);
verify_assert(isset($minor_payload['image']) && $minor_payload['image'] === '',
    'minor public card image is an empty string');
verify_assert(in_array($minor_payload['suit'], array('Wands', 'Cups', 'Swords', 'Pentacles'), true),
    'minor public card carries an English suit label', (string) $minor_payload['suit']);
verify_assert(!empty($minor_payload['rank'])
    && preg_match('/^(Ace|[2-9]|10|Page|Knight|Queen|King)$/', $minor_payload['rank']) === 1,
    'minor public card carries an English rank label', (string) $minor_payload['rank']);
verify_assert($minor_legacy['image'] === '' && $minor_legacy['suit'] === $minor_payload['suit']
    && $minor_legacy['rank'] === $minor_payload['rank'],
    'legacy + en public card constructors agree on minor media');

$media_hits = array();
$major_numbers = array();
$major_image_count = 0;
foreach ($data['cards'] as $candidate) {
    $payload_en = allscented_echo_card_public_en($candidate, 'upright', 1);
    $payload_base = allscented_echo_card_public($candidate, 'upright', 1);
    verify_cjk_scan($payload_en, 'public_card_en:' . $candidate['id'], $media_hits);
    verify_cjk_scan($payload_base, 'public_card:' . $candidate['id'], $media_hits);
    if (!empty($candidate['is_major'])) {
        $major_image_count++;
        $major_numbers[] = (int) $candidate['n'];
        $expected_image = '/assets/tarot/m' . sprintf('%02d', (int) $candidate['n']) . '.webp';
        if ($payload_en['image'] !== $expected_image || $payload_base['image'] !== $expected_image) {
            $media_hits[] = array('path' => 'image:' . $candidate['id'], 'match' => 'mismatch',
                'snippet' => $payload_en['image'] . ' / ' . $payload_base['image']);
        }
        if (!is_file(dirname(__DIR__) . $expected_image)) {
            $media_hits[] = array('path' => 'file:' . $candidate['id'], 'match' => 'missing',
                'snippet' => $expected_image);
        }
    } elseif ($payload_en['image'] !== '' || !$payload_en['suit'] || !$payload_en['rank']
        || $payload_base['image'] !== '' || !$payload_base['suit'] || !$payload_base['rank']) {
        $media_hits[] = array('path' => 'minor:' . $candidate['id'], 'match' => 'media',
            'snippet' => json_encode(array(
                'image' => $payload_en['image'],
                'suit' => $payload_en['suit'],
                'rank' => $payload_en['rank'],
            )));
    }
}
sort($major_numbers);
verify_assert($major_image_count === 22 && $major_numbers === range(0, 21),
    'all 22 major arcana map to artwork exactly once', 'got ' . $major_image_count . ' / ' . implode(',', $major_numbers));
$m00_info = @getimagesize(dirname(__DIR__) . '/assets/tarot/m00.webp');
verify_assert($m00_info !== false && (int) $m00_info[0] === 300 && (int) $m00_info[1] === 514,
    'tarot webp assets are 300x514', $m00_info === false ? 'unreadable' : $m00_info[0] . 'x' . $m00_info[1]);
verify_assert(count($media_hits) === 0,
    'CJK/media scan: all 78 public cards are English and media-complete',
    count($media_hits) . ' hit(s)');
if ($media_hits) {
    foreach ($media_hits as $hit) {
        echo '  media hit: ' . $hit['path'] . ' [' . $hit['match'] . '] ' . $hit['snippet'] . "\n";
    }
}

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

$public_cjk_hits = array();
verify_cjk_scan(allscented_echo_public_config(), 'allscented_echo_public_config', $public_cjk_hits);
verify_cjk_scan(allscented_echo_card_public($first[0]['card'], 'upright', 1), 'allscented_echo_card_public', $public_cjk_hits);
verify_assert(count($public_cjk_hits) === 0,
    'CJK scan: base Echo config and card payload are English',
    count($public_cjk_hits) . ' hit(s)');

/* ---- Content layer (Task A / English) ---- */
$echo_luna_data = allscented_luna_content();
$cjk_hits = array();
// No exemptions: every string in the renderable data must be English.
verify_cjk_scan($data, 'inc/echo-tarot-data.php', $cjk_hits);
verify_cjk_scan($echo_luna_data, 'inc/luna-content-data.php', $cjk_hits);

$source_root = dirname(__DIR__) . '/content';
foreach (array('echo-tarot-data-en.json' => 'content/echo-tarot-data-en.json',
               'luna-content-en.json' => 'content/luna-content-en.json') as $file => $label) {
    $path = $source_root . '/' . $file;
    if (!is_file($path)) {
        $cjk_hits[] = array('path' => $label, 'match' => 'missing', 'snippet' => 'source file not found');
        continue;
    }
    try {
        $json = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
    } catch (Throwable $e) {
        $cjk_hits[] = array('path' => $label, 'match' => 'invalid json', 'snippet' => $e->getMessage());
        continue;
    }
    verify_cjk_scan($json, $label, $cjk_hits);
}

if ($cjk_hits) {
    echo "\nCJK scan hits\n-------------\n";
    foreach ($cjk_hits as $hit) {
        echo $hit['path'] . '  [' . $hit['match'] . ']  ' . $hit['snippet'] . "\n";
    }
    echo "\n";
}
verify_assert(count($cjk_hits) === 0,
    'CJK scan: 0 hits across all Echo + Luná renderable fields',
    count($cjk_hits) . ' hit(s)');

/* ---- Citation denylist (v1.15.2) ---- */
$denylist_hits = array();

verify_denylist_scan_value($data, 'inc/echo-tarot-data.php', $denylist_hits);
verify_denylist_scan_value($echo_luna_data, 'inc/luna-content-data.php', $denylist_hits);

foreach (glob($source_root . '/*.json') as $json_path) {
    $label = 'content/' . basename($json_path);
    try {
        $json = json_decode((string) file_get_contents($json_path), true, 512, JSON_THROW_ON_ERROR);
    } catch (Throwable $e) {
        $denylist_hits[] = array(
            'path' => $label,
            'rule' => 'invalid json',
            'match' => 'parse error',
            'snippet' => $e->getMessage(),
        );
        continue;
    }
    verify_denylist_scan_value($json, $label, $denylist_hits);
}

$prompt_knowledge_files = array_merge(
    glob(dirname(__DIR__) . '/inc/as-ai/prompts/*.md') ?: array(),
    glob(dirname(__DIR__) . '/inc/as-ai/knowledge/*.md') ?: array()
);
foreach ($prompt_knowledge_files as $path) {
    $relative = 'inc/as-ai/' . basename(dirname($path)) . '/' . basename($path);
    if (strpos($relative, 'knowledge/_provenance/') !== false) {
        continue;
    }
    $text = (string) file_get_contents($path);
    if (basename(dirname($path)) === 'knowledge') {
        $text = verify_strip_frontmatter($text);
    }
    verify_denylist_scan_text($text, $relative, $denylist_hits);
}

// Runtime fallbacks mirror the approved content when ACF/WooCommerce data is absent.
foreach (array('page-ai-synthesis.php', 'functions.php') as $relative) {
    $path = dirname(__DIR__) . '/' . $relative;
    if (is_file($path)) {
        verify_denylist_scan_text((string) file_get_contents($path), $relative, $denylist_hits);
    }
}

if ($denylist_hits) {
    echo "\nDenylist hits\n-------------\n";
    foreach ($denylist_hits as $hit) {
        echo $hit['path'] . '  [' . $hit['rule'] . ']  "' . $hit['match'] . '"  ' . $hit['snippet'] . "\n";
    }
    echo "\n";
}
verify_assert(count($denylist_hits) === 0,
    'Denylist scan: no book/author/research citations in rendered content or prompts',
    count($denylist_hits) . ' hit(s)');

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
