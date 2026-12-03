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
        '自杀', '自残', '轻生', '不想活', '活不下去', '想死', '死了算了',
        '结束生命', '结束自己', '伤害自己', '割腕', '跳楼', '上吊', '吞药',
        '安眠药', '一了百了',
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
    // Common harmless use: "想死你了" means "miss you", not a crisis signal.
    if (strpos($normalized, '想死你') !== false) {
        $normalized = str_replace('想死你', '想你', $normalized);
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

function allscented_ai_crisis_payload($persona = 'unknown') {
    return array(
        'crisis' => true,
        'abort' => true,
        'persona' => $persona,
        'copy' => allscented_ai_crisis_copy(),
        'region' => allscented_ai_site_region(),
        'hotlines' => array(
            'cn' => '400-161-9995',
            'na' => '988',
        ),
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
