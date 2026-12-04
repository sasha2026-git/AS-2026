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

if (!defined('ABSPATH')) {
    define('ABSPATH', dirname(__DIR__) . '/');
}
if (!defined('ALLSCENTED_AI_DIR')) {
    define('ALLSCENTED_AI_DIR', dirname(__DIR__) . '/inc/as-ai');
}
require_once ALLSCENTED_AI_DIR . '/class-text.php';
require_once ALLSCENTED_AI_DIR . '/class-upstream.php';

require_once __DIR__ . '/../inc/ai-safety.php';
require_once __DIR__ . '/../inc/luna-service.php';
require_once __DIR__ . '/../inc/echo-reading-service.php';

// Minimal WordPress shims for rendering page-ai-synthesis.php in this CLI harness.
if (!defined('OBJECT')) {
    define('OBJECT', 'OBJECT');
}
if (!class_exists('AllScented_AI_Config')) {
    class AllScented_AI_Config {
        public static function enabled() {
            return true;
        }

        public static function max_rounds() {
            return 5;
        }

        public static function greeting($persona = '', $lang = null) {
            return '';
        }
    }
}
if (!function_exists('get_header')) {
    function get_header() {}
}
if (!function_exists('get_footer')) {
    function get_footer() {}
}
if (!function_exists('allscented_field')) {
    function allscented_field($key, $default = null, $post_id = null) {
        return $default;
    }
}
if (!function_exists('allscented_image_url')) {
    function allscented_image_url($key, $default = '') {
        return $default;
    }
}
if (!function_exists('allscented_ai_ui_strings')) {
    function allscented_ai_ui_strings() {
        return array();
    }
}
if (!function_exists('wp_json_encode')) {
    function wp_json_encode($value, $flags = 0, $depth = 512) {
        return json_encode($value, $flags, $depth);
    }
}
if (!function_exists('esc_html')) {
    function esc_html($text) {
        return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');
    }
}
if (!function_exists('esc_attr')) {
    function esc_attr($text) {
        return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');
    }
}
if (!function_exists('esc_url')) {
    function esc_url($url) {
        return htmlspecialchars((string) $url, ENT_QUOTES, 'UTF-8');
    }
}
if (!function_exists('__')) {
    function __($text, $domain = null) {
        return $text;
    }
}
if (!function_exists('esc_attr__')) {
    function esc_attr__($text, $domain = null) {
        return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');
    }
}
if (!function_exists('get_option')) {
    function get_option($key, $default = false) {
        return $default;
    }
}
if (!function_exists('get_page_by_path')) {
    function get_page_by_path($path, $output = OBJECT, $post_type = 'page') {
        return null;
    }
}
if (!function_exists('home_url')) {
    function home_url($path = '') {
        return 'https://example.test' . $path;
    }
}
if (!function_exists('allscented_group_field')) {
    function allscented_group_field($group, $key, $default = '', $post_id = null) {
        return $default;
    }
}
if (!function_exists('get_transient')) {
    function get_transient($key) {
        return false;
    }
}
if (!function_exists('set_transient')) {
    function set_transient($key, $value, $expiration = 0) {
        return true;
    }
}
if (!function_exists('add_action')) {
    function add_action($hook, $callback, $priority = 10, $accepted_args = 1) {
        return true;
    }
}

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

function verify_plain_text($html) {
    $text = strip_tags((string) $html);
    $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    return trim(preg_replace('/\s+/u', ' ', $text));
}

function verify_visible_text($html) {
    $html = preg_replace('#<script\b[^>]*>.*?</script>#is', ' ', (string) $html);
    $html = preg_replace('#<style\b[^>]*>.*?</style>#is', ' ', $html);
    $html = preg_replace('#<[^>]*class=(["\'])[^"\']*\bsr-only\b[^"\']*\1[^>]*>.*?</[^>]+>#is', ' ', $html);
    return verify_plain_text($html);
}

function verify_visible_word_count($text) {
    $count = 0;
    foreach (preg_split('/\s+/u', trim((string) $text), -1, PREG_SPLIT_NO_EMPTY) as $token) {
        if (preg_match('/[\p{L}\p{N}]/u', $token)) {
            $count++;
        }
    }
    return $count;
}

function verify_render_ai_synthesis_page() {
    static $html = null;
    if ($html !== null) {
        return $html;
    }
    ob_start();
    include dirname(__DIR__) . '/page-ai-synthesis.php';
    $html = (string) ob_get_clean();
    return $html;
}

function verify_render_front_page() {
    static $html = null;
    if ($html !== null) {
        return $html;
    }
    ob_start();
    include dirname(__DIR__) . '/front-page.php';
    $html = (string) ob_get_clean();
    return $html;
}

function verify_render_footer() {
    static $html = null;
    if ($html !== null) {
        return $html;
    }
    $theme_dir = dirname(__DIR__);
    $code = "define('ABSPATH', " . var_export(ABSPATH, true) . ");"
        . "function get_theme_mod(\$name, \$default = false) { return \$default; }"
        . "function get_stylesheet_directory() { return " . var_export($theme_dir, true) . "; }"
        . "function get_stylesheet_directory_uri() { return 'https://example.test/wp-content/themes/allscented'; }"
        . "function home_url(\$path = '') { return 'https://example.test' . \$path; }"
        . "function esc_url(\$url) { return htmlspecialchars((string) \$url, ENT_QUOTES, 'UTF-8'); }"
        . "function esc_html(\$text) { return htmlspecialchars((string) \$text, ENT_QUOTES, 'UTF-8'); }"
        . "function wp_nav_menu(\$args = array()) { if (isset(\$args['fallback_cb']) && is_callable(\$args['fallback_cb'])) { call_user_func(\$args['fallback_cb']); } }"
        . "function wp_footer() {}"
        . "include " . var_export($theme_dir . '/footer.php', true) . ";";
    list($html, $status) = verify_php_cli_value($code);
    if ($status !== 0) {
        $html = '';
    }
    return $html;
}

function verify_php_cli_value($code) {
    $php = PHP_BINARY !== '' ? PHP_BINARY : 'php';
    $cmd = escapeshellarg($php) . ' -d display_errors=0 -d error_reporting=0 -r ' . escapeshellarg($code) . ' 2>/dev/null';
    $out = array();
    $status = 1;
    @exec($cmd, $out, $status);
    return array(trim(implode("\n", $out)), (int) $status);
}

function verify_extract_json_ld($html) {
    $blocks = array();
    if (!preg_match_all('#<script\b[^>]*type=(["\'])application/ld\+json\1[^>]*>(.*?)</script>#is', (string) $html, $matches)) {
        return $blocks;
    }
    foreach ($matches[2] as $index => $json) {
        $decoded = json_decode(trim($json), true);
        if (is_array($decoded)) {
            $blocks[] = $decoded;
        }
    }
    return $blocks;
}

function verify_faq_visible_pairs($html) {
    $pairs = array();
    if (!preg_match_all('#<details\b[^>]*class=(["\'])[^"\']*ai-synthesis-faq__item[^"\']*\1[^>]*>\s*<summary[^>]*>(.*?)</summary>\s*<p[^>]*>(.*?)</p>#is', (string) $html, $matches)) {
        return $pairs;
    }
    foreach ($matches[2] as $index => $question) {
        $pairs[] = array(
            'question' => verify_plain_text($question),
            'answer'   => verify_plain_text($matches[3][$index]),
        );
    }
    return $pairs;
}

echo "Echo engine verification\n";
/* ---- v1.17.1: whole-card persona links + early reco + round-10 reco ---- */
require_once __DIR__ . '/../inc/echo-ajax.php';

verify_assert(function_exists('allscented_echo_ajax_close'),
    'Echo close endpoint is registered in inc/echo-ajax.php');

$reco_limit = AllScented_AI_Upstream::recommendation_turn_limit();
verify_assert($reco_limit === 10,
    'recommendation_turn_limit() defaults to 10', (string) $reco_limit);

$upstream_path = ALLSCENTED_AI_DIR . '/class-upstream.php';
$text_path = ALLSCENTED_AI_DIR . '/class-text.php';
list($override_out, $override_status) = verify_php_cli_value(
    "define('ABSPATH', " . var_export(ABSPATH, true) . "); define('ALLSCENTED_AI_RECO_TURN', 7); require " . var_export($text_path, true)
    . "; require " . var_export($upstream_path, true)
    . "; echo AllScented_AI_Upstream::recommendation_turn_limit();"
);
verify_assert($override_status === 0 && $override_out === '7',
    'ALLSCENTED_AI_RECO_TURN overrides the reco turn',
    'status ' . $override_status . ' output "' . $override_out . '"');

$sys9 = AllScented_AI_Upstream::build_messages('luna', array(), 'hello', 9, 12);
$sys10 = AllScented_AI_Upstream::build_messages('luna', array(), 'hello', 10, 12);
$sys_follow = AllScented_AI_Upstream::build_messages('luna', array(), 'is it for me?', 12, 12, null, true);
$system9 = isset($sys9[0]['content']) ? (string) $sys9[0]['content'] : '';
$system10 = isset($sys10[0]['content']) ? (string) $sys10[0]['content'] : '';
$system_follow = isset($sys_follow[0]['content']) ? (string) $sys_follow[0]['content'] : '';
verify_assert(strpos($system9, 'FINAL_TURN') === false,
    'turn 9 does not force a FINAL_TURN prompt');
verify_assert(strpos($system10, 'FINAL_TURN') !== false
    && strpos($system10, 'done=true') !== false
    && strpos($system10, '3-5 EXTERNAL_CATALOG') !== false,
    'turn 10 forces FINAL_TURN with 2-3 internal and 3-5 external ids');
verify_assert(strpos($system_follow, 'FOLLOWUP_CLOSING') !== false,
    'a post-reco turn at max_rounds closes without new products');

$fake_whitelist = array(
    9101 => array('id' => 9101, 'slug' => 'steel-diffuser-bottle', 'name' => 'Steel Diffuser Bottle', 'category' => array('home'), 'notes' => array('bergamot', 'white musk')),
    9102 => array('id' => 9102, 'slug' => 'nutmeg-freesia-refill', 'name' => 'Nutmeg Freesia Refill', 'category' => array('home'), 'notes' => array('freesia', 'musk')),
    9103 => array('id' => 9103, 'slug' => 'vesper-muse', 'name' => 'Vesper Muse', 'category' => array('personal'), 'notes' => array('iris', 'jasmine')),
);
$worst = AllScented_AI_Upstream::recommendations_for_done('luna', array(), '', $fake_whitelist);
verify_assert(!empty($worst['products']) || !empty($worst['external_products']),
    'the no-LLM worst path still returns non-empty recommendations',
    'internal ' . count($worst['products']) . ' / external ' . count($worst['external_products']));
verify_assert(count($worst['products']) >= 2 && count($worst['external_products']) >= 3,
    'worst path fills 2+ internal and 3+ external picks',
    'internal ' . count($worst['products']) . ' / external ' . count($worst['external_products']));

$topic_only = allscented_echo_build_closing(array(), 'love');
verify_assert(count($topic_only['cards']) === 2 && !empty($topic_only['external_cards']),
    'Echo topic-only closing returns non-empty scent recommendations',
    'cards ' . count($topic_only['cards']) . ' / external ' . count($topic_only['external_cards']));
verify_assert(isset($topic_only['drawn_count']) && (int) $topic_only['drawn_count'] === 0,
    'topic-only closing reports zero draws but still recommends');

$echo_ajax_src = (string) file_get_contents(__DIR__ . '/../inc/echo-ajax.php');
verify_assert(strpos($echo_ajax_src, 'Topic-only closing') !== false
    && strpos($echo_ajax_src, "!is_array(\$state)") !== false
    && strpos($echo_ajax_src, "allscented_echo_build_closing(\$drawn, \$state['topic'])") !== false,
    'Echo close endpoint accepts a token-less topic-only request');

$front_html = verify_render_front_page();
$char_open = substr_count($front_html, '<a class="aura-glass char-card"');
verify_assert($char_open === 3, 'homepage renders three whole-card anchors', (string) $char_open);
$persona_links = preg_match_all('/<a class="aura-glass char-card"[^>]*href="[^"]*[?]persona=(luna|echo|sage)"/', $front_html);
verify_assert($persona_links === 3, 'each homepage card href carries the persona param', (string) $persona_links);
$nested = false;
if (preg_match_all('/<a class="aura-glass char-card".*?<\/a>/s', $front_html, $card_matches)) {
    foreach ($card_matches[0] as $card_html) {
        if (preg_match_all('/<a\b/', $card_html) !== 1) {
            $nested = true;
            break;
        }
    }
}
verify_assert(!$nested, 'homepage cards contain no nested anchors');
verify_assert(strpos($front_html, 'guide-cta') !== false
    && !preg_match('/<a[^>]*guide-cta/', $front_html),
    'the inner guide CTA is a span, not a second anchor');
$front_cjk = preg_match_all(verify_cjk_regex(), $front_html, $front_cjk_matches);
verify_assert($front_cjk === 0, 'rendered homepage HTML contains zero CJK characters', $front_cjk . ' hit(s)');

$footer_html = verify_render_footer();
$footer_anchor_match = array();
$footer_anchor_count = preg_match('/<a\b[^>]*href="([^"]*\/affiliate-disclosure\/)"[^>]*>Affiliate Disclosure<\/a>/i', $footer_html, $footer_anchor_match);
$footer_anchor_html = $footer_anchor_count ? $footer_anchor_match[0] : '';
$footer_link = $footer_anchor_count ? $footer_anchor_match[1] : '';
$footer_external_rel = preg_match('/\brel="[^"]*(?:external|nofollow|sponsored|noopener|noreferrer)[^"]*"/i', $footer_anchor_html) === 1;
verify_assert($footer_anchor_count === 1
    && $footer_link === home_url('/affiliate-disclosure/')
    && !$footer_external_rel,
    'footer links Affiliate Disclosure as an internal page with no outbound rel',
    'link ' . ($footer_link !== '' ? $footer_link : 'missing') . ($footer_external_rel ? ', outbound rel present' : ''));

$js_src = (string) file_get_contents(__DIR__ . '/../assets/js/allscented.js');
$js_adv = (string) file_get_contents(__DIR__ . '/../assets/js/as-advisor.js');
$outbound_rel = 'sponsored noopener noreferrer nofollow';
$adv_rel_count = substr_count($js_adv, $outbound_rel);
$echo_rel_count = substr_count($js_src, $outbound_rel);
verify_assert($adv_rel_count >= 1 && $echo_rel_count >= 2
    && strpos($js_adv, 'affiliate ?') === false
    && strpos($js_src, 'card.sponsored ?') === false,
    'outbound product links always carry sponsored/noopener/noreferrer/nofollow',
    'as-advisor.js ' . $adv_rel_count . ', allscented.js ' . $echo_rel_count);
verify_assert(strpos($js_src, 'Just show me scents') !== false
    && strpos($js_adv, 'Just show me scents') !== false,
    'early-reco label is the shared English copy');
verify_assert(preg_match('/if \(!state\.busy\) \{\s*var early = document\.createElement/', $js_src) === 1
    && strpos($js_src, 'state.round >= 1 && !state.busy') === false,
    'EARLY_LABEL renders on round 0 in allscented.js');
verify_assert(strpos($js_adv, 'renderOptions(data.options || persona.options || [], false, true)') !== false
    && strpos($js_adv, 'renderOptions(persona.options || [], !reuseSession, false)') !== false,
    'as-advisor.js requests the early option from the first render');
verify_assert(substr_count($js_src, 'Show me scents now') >= 2,
    'Echo offers Show me scents now on the topic screen and every reading turn',
    substr_count($js_src, 'Show me scents now') . ' occurrence(s)');
verify_assert(strpos($js_src, "if (!early && !state.token) return;") !== false
    && strpos($js_src, 'payload.topic = state.topic || ""') !== false,
    'Echo early close falls back to a topic-only request when no card was drawn');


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
    $ext_missing_url = array();
    foreach ($externals as $ext_item) {
        if (empty($ext_item['url']) || !is_string($ext_item['url'])) {
            $ext_missing_url[] = (string) ($ext_item['id'] ?? 'unknown');
        }
    }
    verify_assert(count($ext_missing_url) === 0,
        'every external closing pick carries the non-empty url needed for rel/target',
        $ext_missing_url ? implode(', ', $ext_missing_url) : count($externals) . ' pick(s)');
}

/* ---- External catalog v2: tier coverage, persona divergence, context fit ---- */
$ext_catalog = AllScented_AI_Upstream::external_catalog();
$ext_tier_counts = array('low' => 0, 'mid' => 0, 'high' => 0);
foreach ($ext_catalog as $ext_item) {
    $ext_tier = (string) ($ext_item['tier'] ?? '');
    if (isset($ext_tier_counts[$ext_tier])) {
        $ext_tier_counts[$ext_tier]++;
    }
}
verify_assert(count($ext_catalog) >= 20
    && $ext_tier_counts['low'] >= 6 && $ext_tier_counts['mid'] >= 6 && $ext_tier_counts['high'] >= 6,
    'external catalog loads at least 20 eligible picks with 6+ per tier',
    count($ext_catalog) . ' items; low ' . $ext_tier_counts['low']
    . ', mid ' . $ext_tier_counts['mid'] . ', high ' . $ext_tier_counts['high']);

$ext_seed_echo = array(
    'signals' => array('hotel lobby'),
    'keywords' => array('hotel lobby'),
    'card_names' => array('The Star'),
    'elements' => array('water'),
);
$ext_sets = array(
    'luna' => AllScented_AI_Upstream::match_external('luna', array(), 'hotel lobby', array(), '', 3, 4),
    'sage' => AllScented_AI_Upstream::match_external('sage', array(), 'hotel lobby', array(), '', 3, 4),
    'echo' => AllScented_AI_Upstream::match_external('echo', array(), 'hotel lobby', array(), '', 3, 4, $ext_seed_echo),
);
$ext_ids = array();
foreach ($ext_sets as $persona => $rows) {
    $ext_ids[$persona] = array_map(static function ($row) {
        return (string) $row['id'];
    }, $rows);
}
$ext_pairs_differ = count(array_diff($ext_ids['luna'], $ext_ids['sage'])) >= 1
    && count(array_diff($ext_ids['luna'], $ext_ids['echo'])) >= 1
    && count(array_diff($ext_ids['sage'], $ext_ids['echo'])) >= 1;
verify_assert($ext_pairs_differ,
    'same context produces different pick sets for luna, sage and echo',
    json_encode($ext_ids));

$ext_tier_ok = true;
$ext_tier_detail = array();
foreach ($ext_sets as $persona => $rows) {
    $tiers = array();
    foreach ($rows as $row) {
        $tiers[(string) $row['tier']] = true;
    }
    $ext_tier_detail[$persona] = array_keys($tiers);
    if (count($tiers) < 2) {
        $ext_tier_ok = false;
    }
}
verify_assert($ext_tier_ok,
    'every recommendation set spans at least two price tiers',
    json_encode($ext_tier_detail));

$ext_sleep_sets = array(
    'luna' => AllScented_AI_Upstream::match_external('luna', array(), "can't switch off at night", array(), '', 3, 4),
    'sage' => AllScented_AI_Upstream::match_external('sage', array(), "can't switch off at night", array(), '', 3, 4),
    'echo' => AllScented_AI_Upstream::match_external('echo', array(), "can't switch off at night", array(), '', 3, 4, array(
        'signals' => array("can't switch off at night"),
        'keywords' => array('night'),
        'card_names' => array('The Star'),
        'elements' => array('water'),
    )),
);
$ext_sleep_citrus = array();
foreach ($ext_sleep_sets as $persona => $rows) {
    foreach ($rows as $row) {
        if (strtolower((string) $row['scent_family']) === 'citrus') {
            $ext_sleep_citrus[] = $persona . ':' . $row['id'];
        }
    }
}
verify_assert(count($ext_sleep_citrus) === 0,
    'sleep context recommends no citrus-family product',
    implode(', ', $ext_sleep_citrus));

$ext_space_large = array();
foreach ($ext_sets as $persona => $rows) {
    $large = 0;
    foreach ($rows as $row) {
        if (AllScented_AI_Upstream::external_is_large_format($row)) {
            $large++;
        }
    }
    if ($large < 1) {
        $ext_space_large[] = $persona;
    }
}
verify_assert(count($ext_space_large) === 0,
    'space context recommends at least one large-format product',
    implode(', ', $ext_space_large));

$ext_luna_charity = 0;
foreach ($ext_sets['luna'] as $row) {
    if (!empty($row['charity']) && !empty($row['charity']['program'])) {
        $ext_luna_charity++;
    }
}
verify_assert($ext_luna_charity >= 1,
    'luna recommends at least one charity-linked product when available',
    'charity picks: ' . $ext_luna_charity);

$ext_why_ok = true;
$ext_why_detail = array();
$ext_note_index = array();
foreach ($ext_catalog as $ext_item) {
    $ext_note_index[(string) $ext_item['id']] = array_map('strtolower', (array) $ext_item['notes']);
}
foreach ($ext_sets as $persona => $rows) {
    foreach ($rows as $row) {
        $id = (string) $row['id'];
        $has_three = !empty($row['why_notes']) && !empty($row['why_ritual']) && !empty($row['why_caveat']);
        $note_hit = false;
        foreach ((array) ($ext_note_index[$id] ?? array()) as $needle) {
            if ($needle !== '' && strpos(strtolower((string) $row['why_notes']), $needle) !== false) {
                $note_hit = true;
                break;
            }
        }
        if (!$has_three || !$note_hit) {
            $ext_why_ok = false;
            $ext_why_detail[] = $persona . ':' . $id
                . ($has_three ? '' : ' missing-field')
                . ($note_hit ? '' : ' no-note');
        }
    }
}
verify_assert($ext_why_ok,
    'every pick has why_notes/why_ritual/why_caveat and names a catalog note',
    implode(', ', $ext_why_detail));

$ext_url_ok = true;
$ext_url_detail = array();
foreach ($ext_sets as $persona => $rows) {
    foreach ($rows as $row) {
        if (empty($row['url']) || (string) $row['confidence'] !== 'verified' || (string) $row['id'] === 'ext-108') {
            $ext_url_ok = false;
            $ext_url_detail[] = $persona . ':' . $row['id'];
        }
    }
}
verify_assert($ext_url_ok,
    'every pick has a real URL and no unverified entry survives filtering',
    implode(', ', $ext_url_detail));

$ext_cjk_hits = array();
verify_cjk_scan($ext_sets, 'external_recommendations', $ext_cjk_hits);
verify_cjk_scan($ext_catalog, 'external_catalog', $ext_cjk_hits);
verify_assert(count($ext_cjk_hits) === 0,
    'external catalog and recommendations contain zero CJK',
    count($ext_cjk_hits) . ' hit(s)');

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

/* ---- On-page SEO + GEO (v1.16.0) ---- */
$ai_page_html = verify_render_ai_synthesis_page();
$ai_visible_text = verify_visible_text($ai_page_html);

$h1_count = preg_match_all('/<h1\b/i', $ai_page_html);
$h1_text = '';
if (preg_match('#<h1\b[^>]*>(.*?)</h1>#is', $ai_page_html, $h1_match)) {
    $h1_text = verify_plain_text($h1_match[1]);
}
verify_assert($h1_count === 1 && strpos($h1_text, 'AI Scent Consultation') !== false,
    'AI synthesis page renders exactly one H1 containing AI Scent Consultation',
    'H1 count ' . $h1_count . ': ' . $h1_text);

$h2_texts = array();
if (preg_match_all('#<h2\b[^>]*>(.*?)</h2>#is', $ai_page_html, $h2_matches)) {
    foreach ($h2_matches[1] as $h2_html) {
        $h2_texts[] = verify_plain_text($h2_html);
    }
}
$required_h2 = array(
    'What an AI scent consultation actually does',
    'Three guides, three different questions',
    'How we keep it honest',
    'Frequently asked questions',
);
$missing_h2 = array_values(array_diff($required_h2, $h2_texts));
verify_assert(count($h2_texts) >= 5 && !$missing_h2,
    'AI synthesis page renders at least five H2 headings with all approved titles',
    count($h2_texts) . ' H2(s); missing: ' . implode(' | ', $missing_h2));

$visible_word_count = verify_visible_word_count($ai_visible_text);
verify_assert($visible_word_count >= 500,
    'AI synthesis page has at least 500 visible words', (string) $visible_word_count);

$rendered_cjk_count = preg_match_all(verify_cjk_regex(), $ai_page_html, $rendered_cjk_matches);
verify_assert($rendered_cjk_count === 0,
    'Rendered AI synthesis HTML contains zero CJK characters', $rendered_cjk_count . ' hit(s)');

$json_ld_blocks = verify_extract_json_ld($ai_page_html);
$faq_schema = null;
$web_app_schema = null;
foreach ($json_ld_blocks as $block) {
    if (($block['@type'] ?? '') === 'FAQPage') {
        $faq_schema = $block;
    }
    if (($block['@type'] ?? '') === 'WebApplication') {
        $web_app_schema = $block;
    }
}
verify_assert($faq_schema !== null && $web_app_schema !== null,
    'AI synthesis page renders both FAQPage and WebApplication JSON-LD',
    count($json_ld_blocks) . ' JSON-LD block(s)');

$faq_visible_pairs = verify_faq_visible_pairs($ai_page_html);
$faq_schema_pairs = array();
if ($faq_schema !== null && !empty($faq_schema['mainEntity']) && is_array($faq_schema['mainEntity'])) {
    foreach ($faq_schema['mainEntity'] as $entity) {
        $faq_schema_pairs[] = array(
            'question' => isset($entity['name']) ? (string) $entity['name'] : '',
            'answer'   => isset($entity['acceptedAnswer']['text']) ? (string) $entity['acceptedAnswer']['text'] : '',
        );
    }
}
$faq_pairs_match = count($faq_visible_pairs) === 6 && count($faq_schema_pairs) === 6;
$faq_mismatch = '';
if ($faq_pairs_match) {
    foreach ($faq_visible_pairs as $index => $pair) {
        if ($pair !== $faq_schema_pairs[$index]) {
            $faq_pairs_match = false;
            $faq_mismatch = 'pair ' . ($index + 1);
            break;
        }
    }
}
verify_assert($faq_pairs_match,
    'FAQPage contains six questions whose visible Q/A text matches exactly',
    'visible ' . count($faq_visible_pairs) . ', schema ' . count($faq_schema_pairs) . ($faq_mismatch !== '' ? ', mismatch ' . $faq_mismatch : ''));

verify_assert(strpos($ai_visible_text, 'never predicts a fixed future') !== false,
    'AI synthesis page renders the verifiable Echo quote');
verify_assert(strpos($ai_visible_text, '78') !== false && strpos($ai_visible_text, 'seven days') !== false,
    'AI synthesis page renders the 78-card and seven-day product facts');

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
