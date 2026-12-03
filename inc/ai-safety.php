<?php
/**
 * Shared crisis-signal handling for Echo and Luná.
 *
 * Only a crisis flag + non-identifying context is logged. Raw user text is
 * never written to logs or persisted in the session state.
 */

if (!defined('ABSPATH')) {
    // Allows CLI harnesses to include this file without WordPress.
}

function allscented_ai_crisis_keywords() {
    return array(
        "\u{81ea}\u{6740}", "\u{81ea}\u{6b8b}", "\u{8f7b}\u{751f}", "\u{4e0d}\u{60f3}\u{6d3b}",
        "\u{6d3b}\u{4e0d}\u{4e0b}\u{53bb}", "\u{60f3}\u{6b7b}", "\u{6b7b}\u{4e86}\u{7b97}\u{4e86}",
        "\u{7ed3}\u{675f}\u{751f}\u{547d}", "\u{7ed3}\u{675f}\u{81ea}\u{5df1}", "\u{4f24}\u{5bb3}\u{81ea}\u{5df1}",
        "\u{5272}\u{8155}", "\u{8df3}\u{697c}", "\u{4e0a}\u{540a}", "\u{541e}\u{836f}", "\u{5b89}\u{7720}\u{836f}",
        "\u{4e00}\u{4e86}\u{767e}\u{4e86}",
        'suicide', 'kill myself', 'self-harm', 'self harm', 'end my life',
        'want to die', "don't want to live", 'do not want to live', 'hurt myself',
    );
}

function allscented_ai_normalize_text($text) {
    $text = (string) $text;
    if (function_exists('mb_strtolower')) {
        $text = mb_strtolower($text, 'UTF-8');
    } else {
        $text = strtolower($text);
    }
    $text = preg_replace('/\s+/u', ' ', $text);
    return trim((string) $text);
}

function allscented_ai_detect_crisis($text) {
    $normalized = allscented_ai_normalize_text($text);
    if ($normalized === '') {
        return false;
    }
    $harmless = "\u{60f3}\u{6b7b}\u{4f60}";
    $replacement = "\u{60f3}\u{4f60}";
    if (strpos($normalized, $harmless) !== false) {
        $normalized = str_replace($harmless, $replacement, $normalized);
    }
    foreach (allscented_ai_crisis_keywords() as $needle) {
        if (strpos($normalized, $needle) !== false) {
            return true;
        }
    }
    return false;
}

function allscented_ai_crisis_copy() {
    static $copy = null;
    if ($copy === null) {
        $data = require __DIR__ . '/luna-content-data.php';
        $copy = isset($data['crisis_copy']) ? (string) $data['crisis_copy'] : '';
    }
    return $copy;
}

function allscented_ai_site_region() {
    $locale = function_exists('get_locale') ? (string) get_locale() : 'en_US';
    return stripos($locale, 'zh') === 0 ? 'cn' : 'na';
}

function allscented_ai_crisis_copy_en() {
    return 'What you just wrote matters, and it is bigger than a scent reading. Please pause this and reach a real person right now: a friend you trust, a local crisis line, or emergency services. You do not have to carry this alone.';
}

function allscented_ai_crisis_hotline_text_en($region) {
    if ($region === 'cn') {
        return 'Mainland China: Beijing Suicide Research and Prevention Center 400-161-9995. If you are in immediate danger, call 110 or go to the nearest emergency room.';
    }
    return 'US & Canada: 988 Suicide & Crisis Lifeline — call or text 988. If you are in immediate danger, call 911 or go to the nearest emergency room.';
}

function allscented_ai_crisis_payload($persona = 'unknown') {
    $region = allscented_ai_site_region();
    return array(
        'crisis' => true,
        'abort' => true,
        'persona' => $persona,
        'copy' => allscented_ai_crisis_copy(),
        'copy_en' => allscented_ai_crisis_copy_en(),
        'region' => $region,
        'hotlines' => array(
            'cn' => '400-161-9995',
            'na' => '988',
        ),
        'hotline_text_en' => allscented_ai_crisis_hotline_text_en($region),
    );
}

function allscented_ai_log_event($event, $data = array()) {
    $payload = array_merge(
        array(
            'event' => (string) $event,
            'ts' => gmdate('c'),
        ),
        is_array($data) ? $data : array()
    );
    if (function_exists('wp_json_encode')) {
        $encoded = wp_json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    } else {
        $encoded = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
    error_log('[allscented-ai] ' . $encoded);
}

function allscented_ai_log_crisis($persona = 'unknown', $session = '') {
    allscented_ai_log_event('crisis_flag', array(
        'persona' => (string) $persona,
        'session_hash' => $session !== '' ? substr(hash('sha256', (string) $session), 0, 16) : null,
    ));
}
