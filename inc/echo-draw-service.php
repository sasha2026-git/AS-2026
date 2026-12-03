<?php
/**
 * Echo tarot draw service.
 *
 * The deck and interpretations live in inc/echo-tarot-data.php. This file owns
 * server-side randomness, deterministic seed replay, and the per-session deck.
 */

function allscented_echo_content() {
    static $data = null;
    if ($data === null) {
        $data = require __DIR__ . '/echo-tarot-data.php';
    }
    return $data;
}

function allscented_echo_cards_by_id() {
    static $cards = null;
    if ($cards === null) {
        $data = allscented_echo_content();
        $cards = array();
        foreach ($data['cards'] as $card) {
            $cards[$card['id']] = $card;
        }
    }
    return $cards;
}

/**
 * 32-bit xorshift PRNG. The seed is created with random_int(); the replay is
 * deterministic so a logged seed + round + excluded set reproduces a draw.
 */
class Allscented_Echo_Rng {
    private $state;

    public function __construct($seed) {
        $state = ((int) $seed) & 0xFFFFFFFF;
        if ($state === 0) {
            $state = 0x9E3779B9;
        }
        $this->state = $state;
    }

    public function next() {
        $x = $this->state;
        $x ^= ($x << 13) & 0xFFFFFFFF;
        $x ^= ($x >> 17);
        $x ^= ($x << 5) & 0xFFFFFFFF;
        $this->state = $x & 0xFFFFFFFF;
        return $this->state;
    }

    public function int($max_exclusive) {
        $max = (int) $max_exclusive;
        if ($max <= 1) {
            return 0;
        }
        $range = 4294967296;
        $limit = intdiv($range, $max) * $max;
        do {
            $value = $this->next();
        } while ($value >= $limit);
        return $value % $max;
    }

    public function chance($probability) {
        return ($this->next() / 4294967296.0) < (float) $probability;
    }
}

function allscented_echo_make_seed() {
    if (function_exists('random_int')) {
        return random_int(1, 4294967295);
    }
    return hexdec(substr(hash('sha256', uniqid('', true) . microtime(true) . random_bytes(16)), 0, 8));
}

function allscented_echo_time_factor($hour = null) {
    if ($hour === null) {
        $hour = function_exists('wp_date') ? (int) wp_date('G') : (int) date('G');
    }
    $hour = (int) $hour;
    if ($hour >= 6 && $hour < 12) {
        return 'morning';
    }
    if ($hour >= 12 && $hour < 18) {
        return 'afternoon';
    }
    return 'night';
}

function allscented_echo_round_seed($seed, $round) {
    return hexdec(substr(hash('sha256', (string) $seed . ':' . (int) $round), 0, 8));
}

function allscented_echo_position($round) {
    $data = allscented_echo_content();
    $index = max(0, (int) $round - 1);
    return isset($data['positions'][$index]) ? $data['positions'][$index] : $data['positions'][0];
}

function allscented_echo_weight($card, $round, $time_factor) {
    $base = !empty($card['is_major']) ? 60 : 28;
    $weight = $base * 1000;

    $boosted_elements = array();
    if ($time_factor === 'morning') {
        $boosted_elements = array('Fire', 'Air');
    } elseif ($time_factor === 'afternoon') {
        $boosted_elements = array('Water', 'Earth');
    }

    $hit = ($time_factor === 'night' && !empty($card['is_major']))
        || in_array($card['element'], $boosted_elements, true);

    if ($hit) {
        $weight = (int) round($weight * 1.08);
    }
    return $weight;
}

function allscented_echo_orientation($seed, $round) {
    $position_key = allscented_echo_position($round)['key'];
    $upright_probability = in_array($position_key, array('present', 'next'), true) ? 0.7 : 0.6;
    $rng = new Allscented_Echo_Rng(hexdec(substr(hash('sha256', (string) $seed . ':' . (int) $round . ':orientation'), 0, 8)));
    return $rng->chance($upright_probability) ? 'upright' : 'reversed';
}

/**
 * Canonical upright/reversed label, shared by the public card payload and the
 * reading composer so the two paths can never drift apart.
 */
function allscented_echo_orientation_label($orientation) {
    return $orientation === 'reversed' ? 'Reversed' : 'Upright';
}

function allscented_echo_pick_card($seed, $round, $time_factor, $excluded_ids = array()) {
    $cards = allscented_echo_content()['cards'];
    $excluded = array_fill_keys(array_map('strval', (array) $excluded_ids), true);
    $pool = array();
    $total = 0;
    foreach ($cards as $card) {
        if (isset($excluded[$card['id']])) {
            continue;
        }
        $weight = allscented_echo_weight($card, $round, $time_factor);
        $pool[] = array('card' => $card, 'weight' => $weight);
        $total += $weight;
    }
    if (!$pool || $total <= 0) {
        return null;
    }

    $rng = new Allscented_Echo_Rng(allscented_echo_round_seed($seed, $round));
    $target = $rng->int($total);
    foreach ($pool as $entry) {
        if ($target < $entry['weight']) {
            return $entry['card'];
        }
        $target -= $entry['weight'];
    }
    return $pool[0]['card'];
}

function allscented_echo_draw_one($seed, $round, $time_factor, $excluded_ids = array()) {
    $card = allscented_echo_pick_card($seed, $round, $time_factor, $excluded_ids);
    if (!$card) {
        return null;
    }
    return array(
        'card' => $card,
        'orientation' => allscented_echo_orientation($seed, $round),
        'round' => (int) $round,
        'position' => allscented_echo_position($round),
    );
}

/**
 * Replay helper used by the CLI harness and audit tooling.
 */
function allscented_echo_draw_sequence($seed, $time_factor, $rounds) {
    $drawn = array();
    $excluded = array();
    for ($round = 1; $round <= (int) $rounds; $round++) {
        $draw = allscented_echo_draw_one($seed, $round, $time_factor, $excluded);
        if (!$draw) {
            break;
        }
        $excluded[] = $draw['card']['id'];
        $drawn[] = $draw;
    }
    return $drawn;
}

function allscented_echo_session_token() {
    return bin2hex(random_bytes(24));
}

function allscented_echo_session_key($token) {
    return 'allscented_echo_' . substr(hash('sha256', (string) $token), 0, 32);
}

function allscented_echo_state_get($token) {
    if (!function_exists('get_transient')) {
        return false;
    }
    $state = get_transient(allscented_echo_session_key($token));
    return is_array($state) ? $state : false;
}

function allscented_echo_state_set($token, $state) {
    if (!function_exists('set_transient')) {
        return false;
    }
    $ttl = defined('HOUR_IN_SECONDS') ? 2 * HOUR_IN_SECONDS : 7200;
    return set_transient(allscented_echo_session_key($token), $state, $ttl);
}

function allscented_echo_state_delete($token) {
    if (function_exists('delete_transient')) {
        delete_transient(allscented_echo_session_key($token));
    }
}

function allscented_echo_card_suit_label($suit) {
    $map = array(
        'wands' => 'Wands',
        'cups' => 'Cups',
        'swords' => 'Swords',
        'pentacles' => 'Pentacles',
    );
    $key = strtolower(trim((string) $suit));
    return isset($map[$key]) ? $map[$key] : '';
}

function allscented_echo_card_rank_label($rank) {
    $key = strtolower(trim((string) $rank));
    if ($key === '') {
        return '';
    }
    $map = array(
        'ace' => 'Ace',
        'page' => 'Page',
        'knight' => 'Knight',
        'queen' => 'Queen',
        'king' => 'King',
    );
    return isset($map[$key]) ? $map[$key] : $key;
}

function allscented_echo_card_image($card) {
    if (empty($card['is_major'])) {
        return '';
    }
    $n = isset($card['n']) ? (int) $card['n'] : -1;
    if ($n < 0 || $n > 21) {
        return '';
    }
    $path = '/assets/tarot/m' . sprintf('%02d', $n) . '.webp';
    $base = function_exists('get_stylesheet_directory_uri')
        ? rtrim((string) get_stylesheet_directory_uri(), '/')
        : '';
    return $base . $path;
}

function allscented_echo_card_public_media($card) {
    $is_major = !empty($card['is_major']);
    return array(
        'is_major' => $is_major,
        'suit' => $is_major ? null : allscented_echo_card_suit_label($card['suit'] ?? ''),
        'rank' => $is_major ? null : allscented_echo_card_rank_label($card['rank'] ?? ''),
        'image' => allscented_echo_card_image($card),
    );
}

function allscented_echo_card_public($card, $orientation, $round) {
    $position = allscented_echo_position($round);
    $media = allscented_echo_card_public_media($card);
    return array(
        'id' => $card['id'],
        'n' => isset($card['n']) ? (int) $card['n'] : 0,
        'name' => $card['name'] ?? '',
        'element' => $card['element'],
        'element_key' => $card['element'] ?? '',
        'is_major' => $media['is_major'],
        'suit' => $media['suit'],
        'rank' => $media['rank'],
        'image' => $media['image'],
        'keywords' => $card['keywords'] ?? array(),
        'archetype' => $card['archetype'] ?? '',
        'orientation' => $orientation,
        'orientation_label' => allscented_echo_orientation_label($orientation),
        'position_key' => $position['key'],
        'position_label' => $position['label'],
        'intensity' => $card['intensity'] ?? null,
        'intensity_mode' => $card['intensity_mode'] ?? null,
        'round' => (int) $round,
    );
}

function allscented_echo_public_config() {
    $data = allscented_echo_content();
    return array(
        'topics' => $data['topics'],
        'positions' => $data['positions'],
        'max_rounds' => (int) $data['max_rounds'],
        'min_rounds' => (int) $data['min_rounds'],
        'sovereignty_line' => $data['closing']['sovereignty_line'],
        'free_input' => array(
            'enabled' => !empty($data['free_input']['enabled']),
            'note' => isset($data['free_input']['note']) ? $data['free_input']['note'] : '',
        ),
        'intro' => array(
            'greeting' => 'I\'m Echo. Pick a topic, or write your question in your own words. Then you\'ll draw one of three face-down cards.',
            'question' => 'What would you like to ask about today?',
            'free_placeholder' => 'Or write your question in one sentence',
            'free_submit' => 'Start the draw',
            'draw_hint' => 'Choose one of the three card backs.',
            'deepen' => 'Go deeper — draw another',
            'close' => 'That\'s enough — close the reading',
            'relation_label' => 'How these cards talk to each other',
            'closing_label' => 'Closing · Scent direction',
            'progress' => 'Card {drawn} of up to {max}',
            'flip_ms' => 600,
            'type_ms' => 18,
        ),
        'safety' => array(
            'copy' => allscented_ai_crisis_copy(),
            'region' => allscented_ai_site_region(),
        ),
    );
}

function allscented_echo_log_draw($session, $seed, $time_factor, $draw, $drawn_count) {
    allscented_ai_log_event('echo_draw', array(
        'session_hash' => substr(hash('sha256', (string) $session), 0, 16),
        'seed' => (int) $seed,
        'time_factor' => (string) $time_factor,
        'round' => (int) $draw['round'],
        'position' => $draw['position']['key'],
        'card_id' => $draw['card']['id'],
        'orientation' => $draw['orientation'],
        'drawn_count' => (int) $drawn_count,
    ));
}
