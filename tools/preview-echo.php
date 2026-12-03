<?php
/**
 * Standalone preview renderer for the Echo ritual and Luná intake.
 *
 * Usage:
 *   php tools/preview-echo.php > /tmp/echo-preview.html
 *   php tools/preview-echo.php --mode=luna > /tmp/luna-preview.html
 *
 * This file is a development/QA harness only. It never contacts WordPress,
 * WooCommerce, ACF, or a network endpoint. Server responses are precomputed
 * with the same PHP services used in production and are replayed by a mocked
 * window.fetch so the real browser engine can be exercised offline.
 */

declare(strict_types=1);

require_once __DIR__ . '/../inc/ai-safety.php';
require_once __DIR__ . '/../inc/luna-service.php';
require_once __DIR__ . '/../inc/echo-reading-service.php';

$mode = 'echo';
$rounds = 4;
foreach ($argv as $arg) {
    if (strpos($arg, '--mode=') === 0) {
        $mode = substr($arg, 7);
    }
    if (strpos($arg, '--rounds=') === 0) {
        $rounds = max(1, min(4, (int) substr($arg, 9)));
    }
}
$mode = in_array($mode, array('echo', 'luna', 'crisis'), true) ? $mode : 'echo';

$seed = 20261203;
$time_factor = 'night';
$topic = 'work';
$sequence = allscented_echo_draw_sequence($seed, $time_factor, 4);
$echo_config = allscented_echo_public_config_en();
$luna_content = allscented_luna_public_config();
$crisis = allscented_ai_crisis_payload('echo');

$echo_start = array(
    'token' => 'preview-token',
    'topic' => allscented_echo_topic($topic),
    'round' => 1,
    'max_rounds' => 4,
    'min_rounds' => 1,
    'position' => allscented_echo_position(1),
    'can_deepen' => true,
);

$echo_draws = array();
foreach ($sequence as $index => $draw) {
    $round = $index + 1;
    $echo_draws[$round] = array(
        'draw' => allscented_echo_public_draw($draw),
        'reading' => allscented_echo_build_interpretation($draw, $topic),
        'relation' => $round >= 2 ? allscented_echo_build_relation(array_slice($sequence, 0, $round)) : null,
        'drawn_count' => $round,
        'max_rounds' => 4,
        'can_deepen' => $round < 4,
        'next_position' => $round < 4 ? allscented_echo_position($round + 1) : null,
    );
}
function preview_data_uri($path) {
    if (!is_readable($path)) {
        return '';
    }
    $info = function_exists('getimagesize') ? @getimagesize($path) : false;
    $mime = is_array($info) && !empty($info['mime']) ? $info['mime'] : 'application/octet-stream';
    return 'data:' . $mime . ';base64,' . base64_encode((string) file_get_contents($path));
}

$echo_close = allscented_echo_build_closing(array_slice($sequence, 0, $rounds), $topic);
foreach ($echo_close['cards'] as $index => $card) {
    if (!empty($card['img']) && strpos($card['img'], 'assets/images/products/') === 0) {
        $echo_close['cards'][$index]['img'] = preview_data_uri(__DIR__ . '/../' . $card['img']);
    }
}

$luna_questions = array(
    'Intake one: where is your energy right now?',
    'When does this state hit you hardest?',
    'What are you craving more of right now?',
    'How do you want this scent to live with you?',
    'Last check — any sensitivities or preferences?',
);
$luna_option_labels = array(
    array('Racing (overstimulated)', 'Dragging (depleted)', 'Numb (shut down)', "Restless (can't settle)", 'Even (balanced)', 'Curious (open)'),
    array('Morning', 'Midday', 'Late afternoon', 'Evening', 'Night', 'All day'),
    array('Calm', 'Focus', 'Energy', 'Comfort', 'Grounding', 'Escape', 'Clarity'),
    array('A candle ritual', 'A constant diffuser', 'Close to skin', 'In my space', 'On the go', 'A mix'),
    array('Sensitive to strong scents', 'Prefer sweet', 'Prefer fresh', 'Prefer woody', 'No limits', 'Surprise me'),
);
$luna_rounds = array();
foreach ($luna_questions as $i => $question) {
    $options = array();
    foreach ($luna_option_labels[$i] as $label) {
        $options[] = array('label' => $label);
    }
    $luna_rounds[] = array(
        'question' => $question,
        'options' => $options,
        'knowledge' => '',
    );
}
$luna_products = array();
$preview_product_images = array(
    'leopard-glass-candle' => 'leopard-candle.webp',
    'dessert-candle' => 'dessert-candle.webp',
    'leopard-diffuser-vessel' => 'leopard-diffuser-vessel.webp',
    'steel-diffuser-bottle' => 'steel-diffuser-bottle.webp',
    'cinnamon-brandy-refill' => 'refill-cinnamon-brandy.webp',
    'honey-currant-refill' => 'refill-honey-currant.webp',
    'nutmeg-freesia-refill' => 'refill-nutmeg-freesia.webp',
);
foreach ($luna_content['products'] as $slug => $product) {
    $image = '';
    if (isset($preview_product_images[$slug])) {
        $image = preview_data_uri(__DIR__ . '/../assets/images/products/' . $preview_product_images[$slug]);
    }
    $luna_products[] = array(
        'name' => $product['name'],
        'slug' => $slug,
        'price' => '$' . $product['price'],
        'cat' => 'home',
        'categories' => array('home'),
        'link' => '#',
        'img' => $image,
    );
}
$luna_engine = array(
    'id' => 'luna',
    'name' => 'Luná The Healer',
    'role' => 'Clinical Aromatherapist · Intake',
    'icon' => 'spa',
    'avatar' => '',
    'greeting' => "Hi, I'm Luná. No formalities here — let's just begin wherever you are. Think of this as a gentle chat over tea: a few easy questions, no right or wrong answers, and together we'll find the scent that truly feels like you.",
    'safety_note' => 'For general wellness use only — please consult a professional if you have specific health concerns.',
    'summary_template' => 'Your synthesis reads {state} energy that peaks {time}. You are craving {craving}, delivered as {format}, with {sensitivity} as your boundary. I am narrowing the shortlist toward a scent ritual that supports your nervous system rather than overpowering it. Why this scent: {why_scent}',
    'why_lines' => array('Mechanism: {mechanism}', 'Match: {match}', 'Ritual: {ritual}'),
    'closing' => 'Your intake is complete. I have translated the five signals into a synthesis and product direction. If you want it to become part of your daily ritual, it is right here on the site. If not, that is fine too — the intake has already done its work.',
    'slots' => array('state', 'time', 'craving', 'format', 'sensitivity'),
    'rounds' => $luna_rounds,
    'mappings' => array(
        array(
            'keywords' => 'racing, restless, overstimulated, calm, grounding, comfort, diffuser, constant, candle ritual, evening, night',
            'products' => 'Leopard Glass Candle, Dessert Candle, Leopard Diffuser Vessel, Steel Diffuser Bottle',
            'categories' => 'home, personal',
            'reason' => 'A contained ritual or continuous diffusion supports the nervous system with a gentle, non-demanding scent.',
        ),
    ),
    'fallback_categories' => array('home', 'personal'),
    'fallback_reason' => 'Best available match for your aromatherapy intake.',
);
$engine_defaults = array(
    'echo' => array(
        'id' => 'echo',
        'name' => 'Echo The Mystic',
        'role' => 'Tarot Scent Reader · Ritual',
        'icon' => 'auto_awesome',
        'avatar' => '',
    ),
    'luna' => $luna_engine,
);

$payloads = array(
    'mode' => $mode,
    'start' => $mode === 'crisis' ? $crisis : $echo_start,
    'draws' => $echo_draws,
    'close' => $echo_close,
);

function preview_json($value) {
    // Deliberately leave non-ASCII escaped: detection-only tokens (for example
    // crisis keywords) must remain functional in JS without leaking CJK into
    // the rendered preview source.
    return json_encode($value, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
}

$css = (string) file_get_contents(__DIR__ . '/../style.css');
$css = str_replace('</style', '<\/style', $css);
$js = (string) file_get_contents(__DIR__ . '/../assets/js/allscented.js');
$js = str_replace('</script', '<\/script', $js);
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Allscented · AI Synthesis Preview</title>
<style>
<?php echo $css; ?>
body{background:#fcf9f8;min-height:100vh}
.preview-bar{max-width:960px;margin:0 auto;padding:22px 24px 8px;display:flex;align-items:center;justify-content:space-between;gap:16px}
.preview-brand{font-family:'Hanken Grotesk',sans-serif;font-size:11px;font-weight:700;letter-spacing:.22em;text-transform:uppercase;color:var(--secondary)}
.preview-note{font-size:11px;color:var(--on-surface-variant)}
.preview-stage{padding:8px 0 40px}
.preview-reset{font:inherit;font-size:11px;border:1px solid var(--outline-variant);border-radius:999px;background:transparent;padding:6px 12px;color:var(--on-surface-variant);cursor:pointer}
@media (max-width:640px){.preview-bar{padding:16px 16px 4px}.preview-note{display:none}}
</style>
</head>
<body>
<div class="preview-bar">
  <span class="preview-brand">Allscented · AI Synthesis</span>
  <span class="preview-note">Offline preview · <?php echo htmlspecialchars($mode, ENT_QUOTES, 'UTF-8'); ?> · mocked server responses</span>
  <button class="preview-reset" type="button" onclick="location.reload()">Reset</button>
</div>
<main class="preview-stage px-margin-desktop container-max">
  <section id="ai-chat-section" class="px-margin-desktop container-max" style="display:none;padding-bottom:40px;scroll-margin-top:24px" aria-label="AI conversation">
    <div id="ai-chat-shell" class="aura-glass ai-chat-shell">
      <div id="ai-chat-header" class="ai-chat-header">
        <div id="ai-chat-avatar" class="ai-chat-avatar" aria-hidden="true"></div>
        <div class="ai-chat-identity">
          <div id="ai-chat-name" class="font-headline-md ai-chat-name"></div>
          <div id="ai-chat-role" class="font-label-caps ai-chat-role"></div>
        </div>
        <div id="ai-chat-progress" class="font-label-caps ai-chat-progress"></div>
      </div>
      <div id="ai-chat-bubbles" class="ai-chat-bubbles" role="log" aria-live="polite" aria-label="AI Synthesis conversation"></div>
      <div id="ai-chat-options" class="ai-chat-options" aria-label="Conversation options"></div>
    </div>
  </section>
  <section id="ai-summary-section" class="px-margin-desktop container-max" style="display:none;padding-bottom:48px" aria-label="Synthesis result">
    <div id="ai-summary-card" class="ai-summary-card"></div>
  </section>
</main>
<script id="ai-engine-defaults" type="application/json"><?php echo preview_json($engine_defaults); ?></script>
<script id="ai-wc-products" type="application/json"><?php echo preview_json($luna_products); ?></script>
<script id="ai-affiliates" type="application/json">[]</script>
<script id="echo-public-config" type="application/json"><?php echo preview_json($echo_config); ?></script>
<script id="ai-luna-content" type="application/json"><?php echo preview_json($luna_content); ?></script>
<script>
window.__ECHO_PREVIEW__ = <?php echo preview_json($payloads); ?>;
window.allscented_public = { ajax_url: 'preview://echo', nonce: 'preview' };
window.fetch = function (url, options) {
    var body = new URLSearchParams((options && options.body) || '');
    var action = body.get('action') || '';
    var p = window.__ECHO_PREVIEW__;
    var data;
    if (action === 'allscented_echo_start') {
        data = p.start;
    } else if (action === 'allscented_echo_draw') {
        data = p.draws[String(parseInt(body.get('round'), 10) || 1)] || p.draws['1'];
    } else if (action === 'allscented_echo_close') {
        data = p.close;
    } else {
        data = { crisis: false };
    }
    return Promise.resolve({
        status: 200,
        text: function () { return Promise.resolve(JSON.stringify({ success: true, data: data })); }
    });
};
</script>
<script><?php echo $js; ?></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    var mode = window.__ECHO_PREVIEW__.mode;
    window.startChat(mode === 'luna' ? 'luna' : 'echo');
});
</script>
</body>
</html>
