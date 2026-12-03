<?php
/**
 * Echo reading composition.
 *
 * Every public reading is assembled from:
 *   position (round context) × card × topic (+ orientation).
 *
 * No card meaning is duplicated here: the body text comes from
 * inc/echo-tarot-data.php, generated from the approved knowledge base.
 * This file owns the English presentation layer, the follow-up answer
 * builder, and the external product picks used at closing.
 */

require_once __DIR__ . '/echo-draw-service.php';
require_once __DIR__ . '/ai-safety.php';

function allscented_echo_normalize_key($value) {
    $value = (string) $value;
    if (function_exists('mb_strtolower')) {
        $value = mb_strtolower($value, 'UTF-8');
    } else {
        $value = strtolower($value);
    }
    $value = preg_replace('/\s*\(.*$/u', '', $value);
    return trim((string) $value);
}

function allscented_echo_topic_labels_en() {
    return array(
        'work' => 'Work & decisions',
        'love' => 'Love & connection',
        'self' => 'Inner noise',
        'home' => 'Home & space',
        'curious' => 'Curiosity',
        'custom' => 'Your own question',
    );
}

function allscented_echo_topic($topic) {
    $data = allscented_echo_content();
    $key = allscented_echo_normalize_key($topic);
    foreach ($data['topics'] as $item) {
        if ($item['id'] === $key || allscented_echo_normalize_key($item['label']) === $key) {
            $labels = allscented_echo_topic_labels_en();
            $label = isset($labels[$item['id']]) ? $labels[$item['id']] : $item['label'];
            return array('id' => $item['id'], 'label' => $label);
        }
    }
    return array('id' => 'custom', 'label' => 'Your own question');
}

function allscented_echo_topic_keys() {
    $keys = array();
    foreach (allscented_echo_content()['topics'] as $topic) {
        $keys[] = $topic['id'];
    }
    $keys[] = 'custom';
    return $keys;
}

function allscented_echo_position_labels_en() {
    return array(
        'present' => array('label' => 'Where you are now', 'prompt' => 'First, look at where you are standing.'),
        'obstacle' => array('label' => 'What sits in the middle', 'prompt' => 'What is blocking the middle? Draw another card.'),
        'resource' => array('label' => 'The force you can borrow', 'prompt' => 'There is a force you can borrow here — let us see which card shows it.'),
        'next' => array('label' => 'The next step', 'prompt' => 'One last card: how do you take the next step?'),
    );
}

function allscented_echo_position_en($round) {
    $position = allscented_echo_position($round);
    $labels = allscented_echo_position_labels_en();
    $key = isset($position['key']) ? $position['key'] : 'present';
    return array(
        'round' => isset($position['round']) ? (int) $position['round'] : (int) $round,
        'key' => $key,
        'label' => isset($labels[$key]) ? $labels[$key]['label'] : (isset($position['label']) ? $position['label'] : ''),
        'prompt' => isset($labels[$key]) ? $labels[$key]['prompt'] : (isset($position['prompt']) ? $position['prompt'] : ''),
    );
}

function allscented_echo_position_label($key) {
    $labels = allscented_echo_position_labels_en();
    return isset($labels[$key]) ? $labels[$key]['label'] : (string) $key;
}

function allscented_echo_orientation_label($orientation) {
    return $orientation === 'reversed' ? 'Reversed' : 'Upright';
}

function allscented_echo_element_names() {
    return array(
        "\u{706b}" => 'Fire',
        "\u{6c34}" => 'Water',
        "\u{571f}" => 'Earth',
        "\u{98ce}" => 'Air',
        'fire' => 'Fire',
        'water' => 'Water',
        'earth' => 'Earth',
        'air' => 'Air',
    );
}

function allscented_echo_element_name($element) {
    $names = allscented_echo_element_names();
    $key = is_string($element) ? $element : '';
    if (isset($names[$key])) {
        return $names[$key];
    }
    $lower = strtolower($key);
    return isset($names[$lower]) ? $names[$lower] : ucfirst($lower);
}

function allscented_echo_card_name($card) {
    if (!is_array($card)) {
        return 'this card';
    }
    if (!empty($card['name'])) {
        return (string) $card['name'];
    }
    if (!empty($card['name_en'])) {
        return (string) $card['name_en'];
    }
    return 'this card';
}

function allscented_echo_card_keywords($card, $limit = 3) {
    if (empty($card['keywords']) || !is_array($card['keywords'])) {
        return array();
    }
    return array_slice(array_values(array_filter($card['keywords'], 'strlen')), 0, (int) $limit);
}

function allscented_echo_position_clause($position_key, $orientation) {
    if ($orientation !== 'reversed') {
        return '';
    }
    $clauses = array(
        'present' => 'Reversed, this reads as "not yet flowing": ',
        'obstacle' => 'Reversed, the resistance is buried one layer deeper: ',
        'resource' => 'Reversed, this force is blocked rather than absent: ',
        'next' => 'Reversed, this step asks you not to force it — slow down and internalise first: ',
    );
    return isset($clauses[$position_key]) ? $clauses[$position_key] : 'Reversed, the energy has not settled yet: ';
}

function allscented_echo_major_body($card, $topic_key, $orientation) {
    if ($orientation === 'reversed') {
        return (string) ($card['reversed'] ?? '');
    }
    $upright = isset($card['upright']) && is_array($card['upright']) ? $card['upright'] : array();
    if ($topic_key === 'work') {
        return (string) ($upright['work'] ?? $upright['general'] ?? '');
    }
    if ($topic_key === 'love') {
        return (string) ($upright['love'] ?? $upright['general'] ?? '');
    }
    if ($topic_key === 'self') {
        return (string) ($upright['self'] ?? $upright['general'] ?? '');
    }
    if ($topic_key === 'home') {
        return trim((string) ($upright['general'] ?? '') . ' ' . (string) ($upright['self'] ?? ''));
    }
    return (string) ($upright['general'] ?? '');
}

function allscented_echo_minor_body($card, $orientation) {
    return $orientation === 'reversed'
        ? (string) ($card['reversed'] ?? '')
        : (string) ($card['upright'] ?? '');
}

function allscented_echo_topic_clause($topic_key) {
    $clauses = array(
        'work' => 'a decision, a boundary, or a piece of work that has been waiting for a clear answer',
        'love' => 'a connection where you want honesty without losing softness',
        'self' => 'the inner noise that gets louder when you try to sit still',
        'home' => 'the atmosphere of your room and the people who share it',
        'curious' => 'the part of you that is simply listening for a signal',
        'custom' => 'the question you wrote in your own words',
    );
    return isset($clauses[$topic_key]) ? $clauses[$topic_key] : $clauses['custom'];
}

function allscented_echo_build_interpretation($draw, $topic) {
    $card = isset($draw['card']) ? $draw['card'] : array();
    $round = isset($draw['round']) ? (int) $draw['round'] : 1;
    $orientation = isset($draw['orientation']) ? (string) $draw['orientation'] : 'upright';
    $position = allscented_echo_position_en($round);
    $topic_data = allscented_echo_topic($topic);
    $topic_key = $topic_data['id'];
    $topic_label = $topic_data['label'];
    $name = allscented_echo_card_name($card);

    $card_body = !empty($card['is_major'])
        ? allscented_echo_major_body($card, $topic_key, $orientation)
        : allscented_echo_minor_body($card, $orientation);

    $lead = $position['prompt'] . ' The frame for this reading is ' . $topic_label . '.';
    $orientation_clause = allscented_echo_position_clause($position['key'], $orientation);

    $notes = array();
    if (!empty($card['is_major']) && !empty($card['anchor'])) {
        $notes[] = 'If you want to turn this card into an action: ' . $card['anchor'];
    }
    if (empty($card['is_major'])) {
        if (!empty($card['intensity'])) {
            $notes[] = 'Its intensity is ' . $card['intensity'] . ', best suited to ' . ($card['intensity_mode'] ?? 'a quiet daily ritual') . '.';
        }
        if (!empty($card['court_note'])) {
            $notes[] = $card['court_note'];
        } elseif (!empty($card['domain'])) {
            $notes[] = 'It sits on the ' . $card['domain'] . ' line.';
        }
    }

    $body = $orientation_clause . $card_body;
    $paragraphs = array(
        $lead,
        $name . ' in the "' . $position['label'] . '" position, drawn ' . allscented_echo_orientation_label($orientation) . '. ' . $body,
    );
    foreach ($notes as $note) {
        $paragraphs[] = $note;
    }

    return array(
        'card' => allscented_echo_card_public_en($card, $orientation, $round),
        'topic_key' => $topic_key,
        'topic_label' => $topic_label,
        'position_key' => $position['key'],
        'position_label' => $position['label'],
        'position_prompt' => $position['prompt'],
        'orientation' => $orientation,
        'orientation_label' => allscented_echo_orientation_label($orientation),
        'lead' => $lead,
        'body' => $body,
        'notes' => $notes,
        'paragraphs' => $paragraphs,
        'text' => implode("\n\n", $paragraphs),
        'suggestions' => allscented_echo_round_suggestions($draw, $topic),
    );
}

function allscented_echo_rank_number($card) {
    if (empty($card['is_major']) && isset($card['rank'])) {
        $rank = (string) $card['rank'];
        if ($rank === 'A') {
            return 1;
        }
        if (ctype_digit($rank)) {
            return (int) $rank;
        }
        $court = array('page' => 11, 'knight' => 12, 'queen' => 13, 'king' => 14);
        return isset($court[$rank]) ? $court[$rank] : 0;
    }
    return isset($card['n']) ? (int) $card['n'] : 0;
}

function allscented_echo_major_act($n) {
    $n = (int) $n;
    if ($n <= 7) {
        return 1;
    }
    if ($n <= 14) {
        return 2;
    }
    return 3;
}

function allscented_echo_element_relation($a, $b) {
    $pair = array($a, $b);
    sort($pair);
    $key = implode('|', $pair);
    $map = array(
        "\u{706b}|\u{98ce}" => 'Fire and Air feed each other: one sparks, one spreads, so ideas become motion.',
        "\u{571f}|\u{6c34}" => 'Earth and Water hold each other: one catches, one softens, so feeling has somewhere to land.',
        "\u{706b}|\u{6c34}" => 'Fire and Water evaporate each other: heat and emotion drain the same spot, so do not push on one point.',
        "\u{571f}|\u{98ce}" => 'Earth and Air stiffen: one wants to move, one wants to stay, and you stall at "wait a little longer".',
        "\u{706b}|\u{571f}" => 'Fire and Earth need a container: Fire gives direction, Earth gives weight, and what is missing is a clear first step.',
        "\u{6c34}|\u{98ce}" => 'Water and Air turn feeling into overthinking: sensation and explanation tangle, so separate fact from interpretation.',
    );
    if ($a === $b) {
        return 'Same element, doubled: ' . allscented_echo_element_name($a) . ' is amplified and the theme narrows.';
    }
    return isset($map[$key]) ? $map[$key] : 'The two cards are in conversation: one gives direction, one gives conditions.';
}

function allscented_echo_pair_relation($first, $second) {
    $a = $first['card'];
    $b = $second['card'];
    $a_major = !empty($a['is_major']);
    $b_major = !empty($b['is_major']);

    if ($a_major && $b_major) {
        $na = (int) ($a['n'] ?? 0);
        $nb = (int) ($b['n'] ?? 0);
        if ($na + $nb === 21) {
            return 'Mirror tension: the two cards reflect each other, and you are looking at both ends of the same lesson.';
        }
        if (allscented_echo_major_act($na) !== allscented_echo_major_act($nb)) {
            return $nb > $na
                ? 'Cross-act progression: the story moves from one act into the next, and the jump is real.'
                : 'Cross-act catch-up: you are being sent back to finish a step you skipped.';
        }
        if ($nb > $na) {
            return 'Progression: the second card pushes the first one forward.';
        }
        if ($nb < $na) {
            return 'Catch-up: the second card brings you back to the first card\'s homework — do not turn the page yet.';
        }
        return 'Same-stage reinforcement: both cards add weight to the same lesson.';
    }

    if (!$a_major && !$b_major && ($a['suit'] ?? '') === ($b['suit'] ?? '')) {
        $ra = allscented_echo_rank_number($a);
        $rb = allscented_echo_rank_number($b);
        if ($ra === 5 || $rb === 5) {
            return 'Same suit around the 5: this is a crisis or turning point, and the old balance is breaking.';
        }
        if ($ra > 10 && $rb > 10) {
            return 'Same-suit court dialogue: one is a role, the other is the posture that role is holding.';
        }
        if ($ra > 10 || $rb > 10) {
            return 'Same-suit role and event: one card is a human posture, the other is what is happening.';
        }
        if ($rb > $ra) {
            return 'Same-suit number journey: it moves from small to large, which is progress.';
        }
        if ($rb < $ra) {
            return 'Same-suit number journey: it moves from large back to small, which is a reset.';
        }
        return 'Same suit, same number: the same force is resonating in place.';
    }

    if (!$a_major && !$b_major && ($a['rank'] ?? '') === ($b['rank'] ?? '')) {
        return 'Same number, different suits: the same stage is being spoken in a different element.';
    }

    if ((!$a_major && allscented_echo_rank_number($a) > 10) || (!$b_major && allscented_echo_rank_number($b) > 10)) {
        return 'Role and event in dialogue: one card is a human posture, the other is what is happening.';
    }

    return allscented_echo_element_relation((string) ($a['element'] ?? ''), (string) ($b['element'] ?? ''));
}

function allscented_echo_element_counts($drawn) {
    $counts = array("\u{706b}" => 0, "\u{6c34}" => 0, "\u{571f}" => 0, "\u{98ce}" => 0);
    foreach ($drawn as $item) {
        $element = isset($item['card']['element']) ? (string) $item['card']['element'] : '';
        if (isset($counts[$element])) {
            $counts[$element]++;
        }
    }
    return $counts;
}

function allscented_echo_elements_text($counts) {
    $parts = array();
    foreach ($counts as $element => $count) {
        if ($count > 0) {
            $parts[] = allscented_echo_element_name($element) . ' ' . $count;
        }
    }
    return implode(' · ', $parts);
}

function allscented_echo_build_relation($drawn) {
    $drawn = array_values((array) $drawn);
    if (count($drawn) < 2) {
        return null;
    }

    $paragraphs = array();
    for ($i = 1; $i < count($drawn); $i++) {
        $first = $drawn[$i - 1];
        $second = $drawn[$i];
        $relation = allscented_echo_pair_relation($first, $second);
        $first_pos = allscented_echo_position_label($first['position']['key'] ?? 'present');
        $second_pos = allscented_echo_position_label($second['position']['key'] ?? 'present');
        $first_name = allscented_echo_card_name($first['card'] ?? array());
        $second_name = allscented_echo_card_name($second['card'] ?? array());
        $paragraphs[] = 'From ' . $first_name . ' in "' . $first_pos . '" to ' . $second_name . ' in "' . $second_pos . '": ' . $relation;
    }

    $counts = allscented_echo_element_counts($drawn);
    $element_sentence = 'Element spread: ' . allscented_echo_elements_text($counts) . '.';
    $dominant = array_keys($counts, max($counts), true);
    if (count($drawn) >= 2 && max($counts) > 0) {
        $dominant_names = array();
        foreach ($dominant as $element) {
            $dominant_names[] = allscented_echo_element_name($element);
        }
        $element_sentence .= ' The main line is ' . implode(' and ', $dominant_names) . '; read from that line first and do not let one card carry the whole story.';
    }
    $paragraphs[] = $element_sentence;

    return array(
        'text' => implode("\n\n", $paragraphs),
        'paragraphs' => $paragraphs,
        'pairs' => count($drawn) - 1,
        'elements' => $counts,
    );
}

function allscented_echo_energy_word($drawn) {
    $counts = allscented_echo_element_counts($drawn);
    $base = array("\u{706b}" => 'Ignition', "\u{6c34}" => 'Flow', "\u{571f}" => 'Grounding', "\u{98ce}" => 'Clarity');
    $alone = array("\u{706b}" => 'Ignition', "\u{6c34}" => 'Release', "\u{571f}" => 'Grounding', "\u{98ce}" => 'Clear air');
    $cross = array(
        "\u{571f}|\u{6c34}" => 'Warm grounding',
        "\u{571f}|\u{706b}" => 'Warm grounding',
        "\u{571f}|\u{98ce}" => 'Restless ground',
        "\u{6c34}|\u{706b}" => 'Soft heat',
        "\u{6c34}|\u{98ce}" => 'Clear feeling',
        "\u{706b}|\u{98ce}" => 'Bright spark',
    );

    $present = array();
    foreach ($counts as $element => $count) {
        if ($count > 0) {
            $present[$element] = $count;
        }
    }
    if (!$present) {
        return array('word' => 'Stillness', 'elements' => $counts, 'note' => 'No element dominates this spread.');
    }
    arsort($present);
    $elements = array_keys($present);
    $dominant = $elements[0];
    $max = $present[$dominant];

    if (count($present) === 1) {
        $word = $max >= 3 ? 'Triple ' . allscented_echo_element_name($dominant) : $alone[$dominant];
    } elseif (count($present) === 4 && $max === 1) {
        $word = 'Four-element flow';
    } elseif (count($present) === 3 && $max === 1) {
        $word = 'Three-element flow';
    } else {
        $secondary = $elements[1];
        $pair = array($dominant, $secondary);
        sort($pair);
        $word = isset($cross[implode('|', $pair)]) ? $cross[implode('|', $pair)] : ($base[$dominant] . ' with ' . strtolower($base[$secondary]));
    }

    return array(
        'word' => $word,
        'elements' => $counts,
        'note' => 'Element spread: ' . allscented_echo_elements_text($counts) . '.',
    );
}

function allscented_echo_scent_meta() {
    return array(
        'leopard-glass-candle' => array('family' => 'Warm woody', 'notes' => 'cedar, amber, smoked leather'),
        'leopard-diffuser-vessel' => array('family' => 'Dry wood', 'notes' => 'cedar, vetiver, a trace of leather'),
        'steel-diffuser-bottle' => array('family' => 'Cool mineral', 'notes' => 'bergamot, wet stone, white musk'),
        'dessert-candle' => array('family' => 'Sweet amber', 'notes' => 'vanilla, tonka, burnt sugar'),
        'cinnamon-brandy-refill' => array('family' => 'Warm spice', 'notes' => 'cinnamon bark, brandy, clove'),
        'honey-currant-refill' => array('family' => 'Fruit amber', 'notes' => 'blackcurrant, honey, soft musk'),
        'nutmeg-freesia-refill' => array('family' => 'Watery floral', 'notes' => 'nutmeg, freesia, clean musk'),
        'extra-large-reed-diffuser' => array('family' => 'Woody space', 'notes' => 'cedar, sandalwood, dry amber'),
        'puppy-series-candle' => array('family' => 'Playful gourmand', 'notes' => 'caramel, milk, soft cotton'),
        'puppy-whale-song-candle' => array('family' => 'Fresh wood', 'notes' => 'sea salt, driftwood, white musk'),
        'vesper-muse' => array('family' => 'Floral musk', 'notes' => 'iris, jasmine, skin musk'),
    );
}

function allscented_echo_fallback_products() {
    static $products = null;
    if ($products !== null) {
        return $products;
    }
    $base = function_exists('get_stylesheet_directory_uri')
        ? get_stylesheet_directory_uri() . '/assets/images/products/'
        : 'assets/images/products/';
    $link = function_exists('home_url') ? home_url('/the-atelier/') : '/the-atelier/';

    $defs = array(
        'leopard-glass-candle' => array('name' => 'Leopard Glass Candle', 'price' => '$55.00', 'img' => 'leopard-candle.webp'),
        'leopard-diffuser-vessel' => array('name' => 'Leopard Diffuser Vessel', 'price' => '$45.00', 'img' => 'leopard-diffuser-vessel.webp'),
        'steel-diffuser-bottle' => array('name' => 'Steel Diffuser Bottle', 'price' => '$35.00', 'img' => 'steel-diffuser-bottle.webp'),
        'dessert-candle' => array('name' => 'Dessert Candle', 'price' => '$37.00', 'img' => 'dessert-candle.webp'),
        'cinnamon-brandy-refill' => array('name' => 'Cinnamon & Brandy Refill', 'price' => '$59.00', 'img' => 'refill-cinnamon-brandy.webp'),
        'honey-currant-refill' => array('name' => 'Honey & Currant Refill', 'price' => '$59.00', 'img' => 'refill-honey-currant.webp'),
        'nutmeg-freesia-refill' => array('name' => 'Nutmeg & Freesia Refill', 'price' => '$59.00', 'img' => 'refill-nutmeg-freesia.webp'),
        'extra-large-reed-diffuser' => array('name' => 'Extra Large Reed Diffuser', 'price' => '$399.00', 'img' => 'extra-large-diffuser.webp'),
        'puppy-series-candle' => array('name' => 'Puppy Salon Candle — Cat Series', 'price' => '$49.00', 'img' => 'puppy-cat-candle.png'),
        'puppy-whale-song-candle' => array('name' => 'Puppy Salon Candle — Whale Song', 'price' => '$49.00', 'img' => 'puppy-whale-candle.png'),
        'vesper-muse' => array('name' => 'Vesper Muse', 'price' => '$185.00', 'img' => 'tattoo-perfume-bottle.webp'),
    );
    $meta = allscented_echo_scent_meta();

    $products = array();
    foreach ($defs as $slug => $def) {
        $scent = isset($meta[$slug]) ? $meta[$slug] : array('family' => '', 'notes' => '');
        $products[] = array(
            'slug' => $slug,
            'name' => $def['name'],
            'price' => $def['price'],
            'img' => $base . $def['img'],
            'link' => $link,
            'family' => $scent['family'],
            'notes' => $scent['notes'],
            'source' => 'fallback',
        );
    }
    return $products;
}

function allscented_echo_wc_products() {
    static $products = null;
    if ($products !== null) {
        return $products;
    }
    $products = array();
    if (!class_exists('WooCommerce') || !function_exists('get_posts')) {
        return $products;
    }
    $meta = allscented_echo_scent_meta();
    $posts = get_posts(array(
        'post_type' => 'product',
        'post_status' => 'publish',
        'numberposts' => -1,
        'orderby' => 'menu_order date',
        'order' => 'ASC',
    ));
    foreach ($posts as $post) {
        $price_raw = get_post_meta($post->ID, '_regular_price', true);
        $price = '';
        if ($price_raw !== '' && $price_raw !== false && $price_raw !== null) {
            $price = function_exists('wc_price') ? wp_strip_all_tags(wc_price((float) $price_raw)) : '$' . number_format((float) $price_raw, 2);
        }
        $img_id = get_post_thumbnail_id($post->ID);
        $img = $img_id ? wp_get_attachment_image_url($img_id, 'medium') : '';
        $terms = wp_get_post_terms($post->ID, 'product_cat', array('fields' => 'slugs'));
        $slug = $post->post_name;
        $scent = isset($meta[$slug]) ? $meta[$slug] : array('family' => '', 'notes' => '');
        $products[] = array(
            'slug' => $slug,
            'name' => $post->post_title,
            'sku' => (string) get_post_meta($post->ID, '_sku', true),
            'price' => $price,
            'img' => $img,
            'link' => get_permalink($post->ID),
            'family' => $scent['family'],
            'notes' => $scent['notes'],
            'categories' => is_array($terms) ? $terms : array(),
            'source' => 'woocommerce',
        );
    }
    return $products;
}

function allscented_echo_product_catalog() {
    return array_merge(allscented_echo_wc_products(), allscented_echo_fallback_products());
}

function allscented_echo_normalize_slug($slug) {
    $s = strtolower(trim((string) $slug));
    $s = preg_replace('/[^a-z0-9]+/', '-', $s);
    $s = trim((string) $s, '-');
    $aliases = array(
        'refill-nutmeg-freesia' => 'nutmeg-freesia-refill',
        'refill-cinnamon-brandy' => 'cinnamon-brandy-refill',
        'refill-honey-currant' => 'honey-currant-refill',
        'extra-large-diffuser' => 'extra-large-reed-diffuser',
        'leopard-candle' => 'leopard-glass-candle',
        'puppy-whale-candle' => 'puppy-whale-song-candle',
        'puppy-cat-candle' => 'puppy-series-candle',
        'puppy-dog-candle' => 'puppy-series-candle',
    );
    return isset($aliases[$s]) ? $aliases[$s] : $s;
}

function allscented_echo_resolve_product($slug) {
    $canonical = allscented_echo_normalize_slug($slug);
    $catalog = allscented_echo_product_catalog();
    $needle = str_replace('-', ' ', $canonical);

    foreach ($catalog as $product) {
        $candidate = allscented_echo_normalize_slug($product['slug'] ?? '');
        if ($candidate === $canonical) {
            return $product;
        }
    }
    foreach ($catalog as $product) {
        $sku = allscented_echo_normalize_slug($product['sku'] ?? '');
        $name = allscented_echo_normalize_slug($product['name'] ?? '');
        if (($sku !== '' && $sku === $canonical) || $name === $canonical || $name === $needle) {
            return $product;
        }
    }
    foreach (allscented_echo_fallback_products() as $product) {
        if (($product['slug'] ?? '') === $canonical) {
            return $product;
        }
    }

    $meta = allscented_echo_scent_meta();
    $scent = isset($meta[$canonical]) ? $meta[$canonical] : array('family' => '', 'notes' => '');
    return array(
        'slug' => $canonical,
        'name' => ucwords(str_replace('-', ' ', $canonical)),
        'price' => '',
        'img' => '',
        'link' => function_exists('home_url') ? home_url('/the-atelier/') : '/the-atelier/',
        'family' => $scent['family'],
        'notes' => $scent['notes'],
        'source' => 'coming-soon',
    );
}

function allscented_echo_tone_ranking($drawn) {
    $scores = array();
    $first_seen = array();
    foreach ($drawn as $index => $item) {
        $tone = isset($item['card']['tone']) && is_array($item['card']['tone']) ? $item['card']['tone'] : array();
        $primary = allscented_echo_normalize_slug($tone['primary'] ?? '');
        $backup = allscented_echo_normalize_slug($tone['backup'] ?? '');
        if ($primary !== '') {
            $scores[$primary] = ($scores[$primary] ?? 0) + 3;
            if (!isset($first_seen[$primary])) $first_seen[$primary] = $index;
        }
        if ($backup !== '') {
            $scores[$backup] = ($scores[$backup] ?? 0) + 1;
            if (!isset($first_seen[$backup])) $first_seen[$backup] = $index;
        }
    }

    $counts = allscented_echo_element_counts($drawn);
    arsort($counts);
    $dominant = key($counts);
    $element_fallback = array(
        "\u{706b}" => array('cinnamon-brandy-refill', 'leopard-glass-candle'),
        "\u{6c34}" => array('nutmeg-freesia-refill', 'puppy-whale-song-candle'),
        "\u{571f}" => array('leopard-diffuser-vessel', 'extra-large-reed-diffuser'),
        "\u{98ce}" => array('steel-diffuser-bottle', 'dessert-candle'),
    );
    if (isset($element_fallback[$dominant])) {
        foreach ($element_fallback[$dominant] as $slug) {
            if (!isset($scores[$slug])) {
                $scores[$slug] = 0;
                $first_seen[$slug] = 99;
            }
        }
    }
    foreach (array('leopard-glass-candle', 'nutmeg-freesia-refill', 'steel-diffuser-bottle', 'leopard-diffuser-vessel', 'dessert-candle') as $slug) {
        if (!isset($scores[$slug])) {
            $scores[$slug] = 0;
            $first_seen[$slug] = 99;
        }
    }

    uksort($scores, function ($a, $b) use ($scores, $first_seen) {
        if ($scores[$a] === $scores[$b]) {
            return ($first_seen[$a] ?? 99) - ($first_seen[$b] ?? 99);
        }
        return $scores[$b] - $scores[$a];
    });

    return array_keys($scores);
}

function allscented_echo_family_key($family) {
    $f = strtolower((string) $family);
    if (strpos($f, 'floral') !== false || strpos($f, 'flower') !== false) return 'floral';
    if (strpos($f, 'spice') !== false || strpos($f, 'warm') !== false || strpos($f, 'amber') !== false) return 'warm';
    if (strpos($f, 'citrus') !== false || strpos($f, 'fresh') !== false || strpos($f, 'mineral') !== false || strpos($f, 'ozone') !== false) return 'fresh';
    if (strpos($f, 'wood') !== false || strpos($f, 'cedar') !== false || strpos($f, 'vetiver') !== false) return 'woody';
    return 'neutral';
}

function allscented_echo_ritual_for($product) {
    $key = allscented_echo_family_key($product['family'] ?? '');
    $rituals = array(
        'floral' => 'Use it while you make one low-stakes decision, then notice whether your shoulders drop.',
        'warm' => 'Use it for 15 minutes after sunset while you rehearse the sentence you have been avoiding.',
        'fresh' => 'Run it for 20 minutes before you open your inbox, then switch it off and write one priority.',
        'woody' => 'Light it for 20 minutes while you write down the next step you keep postponing, then blow it out.',
        'neutral' => 'Use it for 20 minutes during one small, repeatable ritual this week, then notice if your breathing slows.',
    );
    return $rituals[$key];
}

function allscented_echo_caveat_for($product) {
    $key = allscented_echo_family_key($product['family'] ?? '');
    $caveats = array(
        'floral' => 'Skip it if strong florals give you headaches or if the room needs to stay fragrance-free.',
        'warm' => 'Skip it in a small unventilated room or if you are sensitive to spice.',
        'fresh' => 'Skip it if citrus notes irritate your skin, or if you need a pet-safe product.',
        'woody' => 'Skip it if smoky or resinous notes feel heavy, or if the room needs to stay scent-free.',
        'neutral' => 'Skip it if you have fragrance sensitivity or if the space needs to stay scent-free.',
    );
    return $caveats[$key];
}

function allscented_echo_why_parts($product, $drawn, $rank, $energy) {
    $drawn = array_values((array) $drawn);
    $first = isset($drawn[0]['card']) ? $drawn[0]['card'] : array();
    $firstName = allscented_echo_card_name($first);
    $keywords = allscented_echo_card_keywords($first, 3);
    $keyword_text = implode(', ', $keywords);
    $counts = allscented_echo_element_counts($drawn);
    $elements = allscented_echo_elements_text($counts);
    $family = $product['family'] ?? 'the scent direction';
    $notes = $product['notes'] ?? '';
    $role = $rank === 0 ? 'primary pick' : 'backup pick';
    $position = isset($drawn[0]['position']['key']) ? allscented_echo_position_label($drawn[0]['position']['key']) : 'this spread';

    $why_notes = 'Your spread reads ' . $elements . ' with ' . $energy['word'] . '. ' . $firstName . ' in "' . $position . '"'
        . ($keyword_text !== '' ? ' carries ' . $keyword_text : '')
        . ', so the ' . $role . ' leans ' . $family . ($notes !== '' ? ' (' . $notes . ')' : '') . '.';
    $why_ritual = allscented_echo_ritual_for($product);
    $why_caveat = allscented_echo_caveat_for($product);
    return array(
        'why_notes' => $why_notes,
        'why_ritual' => $why_ritual,
        'why_caveat' => $why_caveat,
        'why_read' => 'Why this pairing: ' . $why_notes . ' Ritual: ' . $why_ritual . ' Caveat: ' . $why_caveat,
    );
}

function allscented_echo_why_read($product, $drawn, $rank, $energy) {
    $parts = allscented_echo_why_parts($product, $drawn, $rank, $energy);
    return $parts['why_read'];
}

function allscented_echo_external_catalog() {
    static $catalog = null;
    if ($catalog !== null) {
        return $catalog;
    }
    $catalog = array();
    if (class_exists('AllScented_AI_Upstream') && method_exists('AllScented_AI_Upstream', 'external_catalog')) {
        $loaded = AllScented_AI_Upstream::external_catalog();
        if (is_array($loaded)) {
            $catalog = $loaded;
            return $catalog;
        }
    }
    $path = __DIR__ . '/as-ai/data/external-catalog.json';
    if (is_readable($path)) {
        $raw = file_get_contents($path);
        $decoded = json_decode((string) $raw, true);
        if (is_array($decoded)) {
            $catalog = $decoded;
        }
    }
    return $catalog;
}

function allscented_echo_external_signals($drawn, $topic) {
    $signals = array();
    foreach ($drawn as $item) {
        $card = isset($item['card']) ? $item['card'] : array();
        $tone = isset($card['tone']) && is_array($card['tone']) ? $card['tone'] : array();
        foreach (array('family', 'primary', 'backup') as $key) {
            if (!empty($tone[$key])) {
                $signals[] = strtolower(str_replace('-', ' ', (string) $tone[$key]));
            }
        }
        foreach (allscented_echo_card_keywords($card, 6) as $keyword) {
            $signals[] = strtolower((string) $keyword);
        }
        $element = allscented_echo_element_name($card['element'] ?? '');
        $element_map = array(
            'Fire' => array('warm', 'spice', 'amber', 'woody', 'leather'),
            'Water' => array('floral', 'fresh', 'musk', 'rose', 'freesia'),
            'Earth' => array('woody', 'sandalwood', 'cedar', 'earthy', 'patchouli'),
            'Air' => array('citrus', 'fresh', 'ozone', 'bergamot', 'grapefruit'),
        );
        if (isset($element_map[$element])) {
            foreach ($element_map[$element] as $signal) {
                $signals[] = $signal;
            }
        }
    }
    $topic_data = allscented_echo_topic($topic);
    $signals[] = strtolower($topic_data['label']);
    return array_values(array_unique(array_filter($signals, 'strlen')));
}

function allscented_echo_external_picks($drawn, $topic, $limit = 3) {
    $catalog = allscented_echo_external_catalog();
    if (!$catalog) {
        return array();
    }
    $signals = allscented_echo_external_signals($drawn, $topic);
    $scored = array();
    foreach ($catalog as $index => $item) {
        $score = 0;
        $pool = array();
        foreach (array('notes' => 7, 'tags' => 4, 'category' => 4) as $field => $weight) {
            if (empty($item[$field]) || !is_array($item[$field])) {
                continue;
            }
            foreach ($item[$field] as $value) {
                $value = strtolower((string) $value);
                if ($value === '') {
                    continue;
                }
                $pool[] = array('value' => $value, 'weight' => $weight);
            }
        }
        foreach ($pool as $entry) {
            foreach ($signals as $signal) {
                if ($signal !== '' && (strpos($entry['value'], $signal) !== false || strpos($signal, $entry['value']) !== false)) {
                    $score += $entry['weight'];
                    break;
                }
            }
        }
        $scored[] = array('item' => $item, 'score' => $score, 'order' => $index);
    }
    usort($scored, function ($a, $b) {
        if ($a['score'] === $b['score']) {
            return $a['order'] - $b['order'];
        }
        return $b['score'] - $a['score'];
    });

    $energy = allscented_echo_energy_word($drawn);
    $first = isset($drawn[0]['card']) ? $drawn[0]['card'] : array();
    $firstName = allscented_echo_card_name($first);
    $position = isset($drawn[0]['position']['key']) ? allscented_echo_position_label($drawn[0]['position']['key']) : 'this spread';

    $picks = array();
    foreach (array_slice($scored, 0, max(0, (int) $limit)) as $row) {
        $item = $row['item'];
        if (empty($item['name'])) {
            continue;
        }
        $notes = isset($item['notes']) && is_array($item['notes']) ? $item['notes'] : array();
        $notes_text = implode(', ', array_filter(array_map('strval', $notes), 'strlen'));
        $affiliate = !empty($item['affiliate_url']) ? (string) $item['affiliate_url'] : '';
        $url = $affiliate !== '' ? $affiliate : (string) ($item['url'] ?? ($item['link'] ?? ''));
        $family = 'external';
        if (!empty($item['category']) && is_array($item['category'])) {
            $family = implode(' / ', array_map('strval', $item['category']));
        }
        $why_notes = 'External pick: ' . ($notes_text !== '' ? 'the ' . $notes_text . ' in ' . $item['name'] : $item['name'])
            . ' echo the ' . $energy['word'] . ' direction from ' . $firstName . ' in "' . $position . '".';
        $why_ritual = 'Try it for one 20-minute block before a decision, then note whether the room or your body feels different.';
        $why_caveat = 'Skip it if you are sensitive to ' . ($notes_text !== '' ? $notes_text : 'fragrance') . ', or if the space needs to stay scent-free.';
        $picks[] = array(
            'id' => (string) ($item['id'] ?? ''),
            'brand' => (string) ($item['brand'] ?? ''),
            'name' => (string) $item['name'],
            'notes' => $notes_text,
            'family' => $family,
            'retailer' => (string) ($item['retailer'] ?? 'External retailer'),
            'url' => $url,
            'link' => $url,
            'external' => true,
            'sponsored' => $affiliate !== '',
            'source' => 'external',
            'brand_color' => (string) ($item['brand_color'] ?? '#1c1c1c'),
            'why_notes' => $why_notes,
            'why_ritual' => $why_ritual,
            'why_caveat' => $why_caveat,
            'why_read' => 'Why this pairing: ' . $why_notes . ' Ritual: ' . $why_ritual . ' Caveat: ' . $why_caveat,
        );
    }
    return $picks;
}

function allscented_echo_build_closing($drawn, $topic) {
    $drawn = array_values((array) $drawn);
    $energy = allscented_echo_energy_word($drawn);
    $ranking = allscented_echo_tone_ranking($drawn);
    $main_slug = $ranking[0] ?? 'steel-diffuser-bottle';
    $backup_slug = '';
    foreach ($ranking as $slug) {
        if ($slug !== $main_slug) {
            $backup_slug = $slug;
            break;
        }
    }
    if ($backup_slug === '') {
        $backup_slug = 'nutmeg-freesia-refill';
    }

    $main = allscented_echo_resolve_product($main_slug);
    $backup = allscented_echo_resolve_product($backup_slug);
    $main_parts = allscented_echo_why_parts($main, $drawn, 0, $energy);
    $backup_parts = allscented_echo_why_parts($backup, $drawn, 1, $energy);
    $main = array_merge($main, array(
        'why_notes' => $main_parts['why_notes'],
        'why_ritual' => $main_parts['why_ritual'],
        'why_caveat' => $main_parts['why_caveat'],
        'why_read' => $main_parts['why_read'],
        'reason' => $main_parts['why_read'],
        'caveat' => $main_parts['why_caveat'],
    ));
    $backup = array_merge($backup, array(
        'why_notes' => $backup_parts['why_notes'],
        'why_ritual' => $backup_parts['why_ritual'],
        'why_caveat' => $backup_parts['why_caveat'],
        'why_read' => $backup_parts['why_read'],
        'reason' => $backup_parts['why_read'],
        'caveat' => $backup_parts['why_caveat'],
    ));

    $positions = array();
    foreach ($drawn as $item) {
        $positions[] = allscented_echo_position_label($item['position']['key'] ?? 'present');
    }
    $topic_data = allscented_echo_topic($topic);
    $summary = 'This reading on ' . $topic_data['label'] . ' carries ' . $energy['word'] . '. ' . $energy['note'];
    if (count($drawn) > 1) {
        $summary .= ' The spread moves from "' . $positions[0] . '" to "' . end($positions) . '".';
    }

    return array(
        'energy_word' => $energy['word'],
        'energy_note' => $energy['note'],
        'elements' => $energy['elements'],
        'summary' => $summary,
        'cards' => array($main, $backup),
        'external_cards' => allscented_echo_external_picks($drawn, $topic, 3),
        'sovereignty_line' => allscented_echo_content()['closing']['sovereignty_line'],
        'sovereignty_text' => 'A reading shows the energy of this moment. Your choices can change the direction at any time. You do not need to buy anything.',
        'caveat' => 'You do not need any of these scents. The reading is already complete without them.',
        'drawn_count' => count($drawn),
    );
}

function allscented_echo_public_draw($draw) {
    $card = isset($draw['card']) ? $draw['card'] : array();
    $orientation = isset($draw['orientation']) ? (string) $draw['orientation'] : 'upright';
    $round = isset($draw['round']) ? (int) $draw['round'] : 1;
    return allscented_echo_card_public_en($card, $orientation, $round);
}

function allscented_echo_card_public_en($card, $orientation, $round) {
    $position = allscented_echo_position_en($round);
    return array(
        'id' => isset($card['id']) ? $card['id'] : '',
        'n' => isset($card['n']) ? (int) $card['n'] : 0,
        'name' => allscented_echo_card_name($card),
        'element' => allscented_echo_element_name($card['element'] ?? ''),
        'element_key' => isset($card['element']) ? $card['element'] : '',
        'is_major' => !empty($card['is_major']),
        'suit' => $card['suit'] ?? null,
        'keywords' => allscented_echo_card_keywords($card, 8),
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

function allscented_echo_public_config_en() {
    $base = allscented_echo_public_config();
    $topics = array();
    foreach ($base['topics'] as $topic) {
        $translated = allscented_echo_topic($topic['id']);
        $topics[] = array('id' => $topic['id'], 'label' => $translated['label']);
    }
    $positions = array();
    for ($round = 1; $round <= 4; $round++) {
        $positions[] = allscented_echo_position_en($round);
    }
    $base['topics'] = $topics;
    $base['positions'] = $positions;
    $base['sovereignty_line'] = 'A reading shows the energy of this moment. Your choices can change the direction at any time. You do not need to buy anything.';
    $base['free_input'] = array(
        'enabled' => true,
        'note' => 'You can type freely, or pick one of our suggestions.',
    );
    $base['intro'] = array(
        'greeting' => 'I am Echo. Pick a topic, or write your question. Then draw one card from the three backs.',
        'question' => 'Which area do you want to ask about?',
        'free_placeholder' => 'Or write your question in one sentence',
        'free_submit' => 'Start the draw',
        'draw_hint' => 'Choose one of the three card backs.',
        'deepen' => 'Go deeper · draw another card',
        'close' => 'Close the reading here',
        'relation_label' => 'Relationship between the cards',
        'closing_label' => 'Closing · scent direction',
        'progress' => 'Card {drawn} of {max}',
        'followup_label' => 'Follow-up',
        'followup_hint' => 'You can type freely, or pick one of our suggestions.',
        'followup_limit' => 'You have asked two follow-ups for this card. Draw the next card when you are ready, or close the reading.',
        'shuffle' => 'Let me shuffle for you.',
        'flip_ms' => 600,
        'type_ms' => 18,
    );
    $crisis = allscented_ai_crisis_payload('echo');
    $base['safety'] = array(
        'copy' => $crisis['copy_en'],
        'copy_en' => $crisis['copy_en'],
        'region' => $crisis['region'],
        'hotlines' => $crisis['hotlines'],
        'hotline_text_en' => $crisis['hotline_text_en'],
    );
    $base['followup'] = array('max_per_round' => 2, 'max_per_session' => 8);
    return $base;
}

function allscented_echo_round_suggestions($draw, $topic) {
    $card = isset($draw['card']) ? $draw['card'] : array();
    $name = allscented_echo_card_name($card);
    $orientation = isset($draw['orientation']) ? (string) $draw['orientation'] : 'upright';
    $position_key = isset($draw['position']['key']) ? $draw['position']['key'] : 'present';
    $topic_data = allscented_echo_topic($topic);
    $suggestions = array();

    if ($orientation === 'reversed') {
        $suggestions[] = 'How do I work with ' . $name . ' reversed without forcing it?';
    } else {
        $suggestions[] = 'What is ' . $name . ' asking me to notice right now?';
    }
    if ($position_key === 'obstacle') {
        $suggestions[] = 'What would loosen this block in the next seven days?';
    } elseif ($position_key === 'resource') {
        $suggestions[] = 'How do I actually use this force this week?';
    } elseif ($position_key === 'next') {
        $suggestions[] = 'What is the smallest first step here?';
    } else {
        $suggestions[] = 'What would one concrete step look like?';
    }
    $topic_questions = array(
        'work' => 'How does this land in my work decision?',
        'love' => 'What does this say about the relationship?',
        'self' => 'Where is this showing up in my body or mood?',
        'home' => 'How do I bring this into my space?',
        'curious' => 'What part of this reading should I trust most?',
        'custom' => 'What part of my own question is this card answering?',
    );
    $suggestions[] = isset($topic_questions[$topic_data['id']]) ? $topic_questions[$topic_data['id']] : $topic_questions['custom'];
    return array_values(array_slice(array_unique($suggestions), 0, 3));
}

function allscented_echo_followup_suggestions($draw, $topic, $followups_used = 0) {
    $base = allscented_echo_round_suggestions($draw, $topic);
    if ((int) $followups_used <= 0) {
        return $base;
    }
    $card = isset($draw['card']) ? $draw['card'] : array();
    $name = allscented_echo_card_name($card);
    $position_key = isset($draw['position']['key']) ? $draw['position']['key'] : 'present';
    $position_label = strtolower(allscented_echo_position_label($position_key));
    $topic_data = allscented_echo_topic($topic);
    $second_questions = array(
        'work' => 'What would change at work if I acted on this?',
        'love' => 'What would honesty look like here?',
        'self' => 'What would self-trust look like this week?',
        'home' => 'What would change in the room?',
        'curious' => 'What should I stop overthinking?',
        'custom' => 'What part of my question is still unanswered?',
    );
    return array_values(array_slice(array(
        'How would I know ' . $name . ' is working in the ' . $position_label . ' position?',
        isset($second_questions[$topic_data['id']]) ? $second_questions[$topic_data['id']] : $second_questions['custom'],
        'What should I avoid doing next?',
    ), 0, 3));
}

function allscented_echo_followup_phrase($text) {
    $text = trim(preg_replace('/\s+/u', ' ', (string) $text));
    if ($text === '') {
        return '';
    }
    if (function_exists('mb_substr')) {
        return mb_substr($text, 0, 80, 'UTF-8');
    }
    return substr($text, 0, 80);
}

function allscented_echo_build_followup($draw, $topic, $user_text, $followups_used = 0) {
    $card = isset($draw['card']) ? $draw['card'] : array();
    $name = allscented_echo_card_name($card);
    $orientation = isset($draw['orientation']) ? (string) $draw['orientation'] : 'upright';
    $position_key = isset($draw['position']['key']) ? $draw['position']['key'] : 'present';
    $position_label = allscented_echo_position_label($position_key);
    $topic_data = allscented_echo_topic($topic);
    $phrase = allscented_echo_followup_phrase($user_text);
    $lower = strtolower($phrase);
    $keywords = allscented_echo_card_keywords($card, 3);
    $keyword_text = implode(', ', $keywords);
    $element = allscented_echo_element_name($card['element'] ?? '');
    $topic_clause = allscented_echo_topic_clause($topic_data['id']);

    $topic_label = $topic_data['label'];
    $lead_keyword = isset($keywords[0]) ? $keywords[0] : 'the card\'s theme';

    $segments = array();
    $segments[] = 'You asked: "' . ($phrase !== '' ? $phrase : 'what should I notice?') . '". '
        . $name . ' in the "' . $position_label . '" position, drawn ' . allscented_echo_orientation_label($orientation)
        . ', is the card answering that.';

    if (!empty($card['is_major'])) {
        $detail = 'Its keywords are ' . ($keyword_text !== '' ? $keyword_text : 'not listed') . ', and its element is ' . $element . '.';
        if (!empty($card['archetype'])) {
            $detail .= ' The archetype is "' . $card['archetype'] . '".';
        }
    } else {
        $detail = 'It carries ' . ($keyword_text !== '' ? $keyword_text : 'a quiet signal') . ' in the ' . $element . ' line';
        if (!empty($card['intensity'])) {
            $detail .= ', with ' . $card['intensity'] . ' intensity';
        }
        $detail .= '.';
    }
    $segments[] = $detail;

    if (strpos($lower, 'why') !== false || strpos($lower, 'what does') !== false) {
        $segments[] = 'In the ' . $topic_label . ' frame, ' . $name . ' is less a verdict than a description of "' . $lead_keyword . '". The condition to watch is ' . $topic_clause . '.';
    } elseif (strpos($lower, 'how') !== false || strpos($lower, 'step') !== false || strpos($lower, 'first') !== false) {
        $segments[] = 'Take "' . $lead_keyword . '" as the instruction, not the mood. For ' . $topic_clause . ', choose one action you can observe within seven days.';
    } elseif (strpos($lower, 'afraid') !== false || strpos($lower, 'fear') !== false || strpos($lower, 'risk') !== false) {
        $segments[] = 'The fear belongs to the reading, not to your competence. ' . $name . ' is naming the part of "' . $lead_keyword . '" you have been bracing against; meet it with one boundary instead.';
    } else {
        $segments[] = 'Hold "' . $lead_keyword . '" as the lens for ' . $topic_clause . '. Notice where it is already true, and where you are forcing the opposite.';
    }

    if ($orientation === 'reversed') {
        $segments[] = 'Reversed, do not force the step. Reduce the action until it feels almost too small, then do that version.';
    } elseif (empty($card['is_major']) && !empty($card['anchor'])) {
        $segments[] = 'One next move from this card: ' . $card['anchor'];
    } elseif (!empty($card['anchor'])) {
        $segments[] = 'Next: act on one small piece of "' . $lead_keyword . '" within 24 hours, and note what shifts.';
    } else {
        $segments[] = 'Next: choose the smallest version of "' . $lead_keyword . '" you can act on within 24 hours, and let it be small enough to actually do.';
    }

    $max = 2;
    $left = max(0, $max - (int) $followups_used);
    $limit_reached = (int) $followups_used >= $max;
    return array(
        'card' => allscented_echo_card_public_en($card, $orientation, isset($draw['round']) ? (int) $draw['round'] : 1),
        'position_label' => $position_label,
        'orientation_label' => allscented_echo_orientation_label($orientation),
        'segments' => $segments,
        'text' => implode("\n\n", $segments),
        'suggestions' => $limit_reached ? array() : allscented_echo_followup_suggestions($draw, $topic, $followups_used),
        'followups_used' => (int) $followups_used,
        'followups_left' => $left,
        'limit_reached' => $limit_reached,
        'guidance' => $limit_reached
            ? 'You have asked two follow-ups for this card. Draw the next card when you are ready, or close the reading.'
            : '',
    );
}
