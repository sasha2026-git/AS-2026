<?php
/**
 * Echo reading composition.
 *
 * Every public reading is assembled from:
 *   position (round context) × card × topic (+ orientation).
 *
 * No card meaning is duplicated here: the text comes from
 * inc/echo-tarot-data.php, generated from the approved knowledge base.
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

function allscented_echo_topic($topic) {
    $data = allscented_echo_content();
    $key = allscented_echo_normalize_key($topic);
    foreach ($data['topics'] as $item) {
        if ($item['id'] === $key || allscented_echo_normalize_key($item['label']) === $key) {
            return $item;
        }
    }
    return array('id' => 'custom', 'label' => '你自己的问题');
}

function allscented_echo_topic_keys() {
    $keys = array();
    foreach (allscented_echo_content()['topics'] as $topic) {
        $keys[] = $topic['id'];
    }
    $keys[] = 'custom';
    return $keys;
}

function allscented_echo_position_clause($position_key, $orientation) {
    if ($orientation !== 'reversed') {
        return '';
    }
    $clauses = array(
        'present' => '逆位在这里读作「还没顺过来」：',
        'obstacle' => '逆位把这层阻力藏得更深：',
        'resource' => '逆位说明这份力是被卡住了，不是不存在：',
        'next' => '逆位提醒这一步先别硬推，要慢一点、先内化：',
    );
    return isset($clauses[$position_key]) ? $clauses[$position_key] : '逆位读作能量还没顺过来：';
}

function allscented_echo_major_body($card, $topic_key, $orientation) {
    if ($orientation === 'reversed') {
        return (string) $card['reversed'];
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

function allscented_echo_build_interpretation($draw, $topic) {
    $card = isset($draw['card']) ? $draw['card'] : array();
    $round = isset($draw['round']) ? (int) $draw['round'] : 1;
    $orientation = isset($draw['orientation']) ? (string) $draw['orientation'] : 'upright';
    $position = isset($draw['position']) ? $draw['position'] : allscented_echo_position($round);
    $topic_data = allscented_echo_topic($topic);
    $topic_key = $topic_data['id'];
    $topic_label = $topic_data['label'];

    $card_body = !empty($card['is_major'])
        ? allscented_echo_major_body($card, $topic_key, $orientation)
        : allscented_echo_minor_body($card, $orientation);

    $lead = $position['prompt'] . ' 主题是「' . $topic_label . '」。';
    if ($topic_key === 'custom') {
        $lead = '先把你写下的问题放在一边，回到此刻。' . $position['prompt'];
    }

    $orientation_clause = allscented_echo_position_clause($position['key'], $orientation);

    $notes = array();
    if (!empty($card['is_major']) && !empty($card['anchor'])) {
        $notes[] = '如果要把这张牌落成一个动作：' . $card['anchor'];
    }
    if (empty($card['is_major'])) {
        if (!empty($card['intensity'])) {
            $notes[] = '这张牌的能量强度是「' . $card['intensity'] . '」，适合' . ($card['intensity_mode'] ?? '日常仪式') . '。';
        }
        if (!empty($card['court_note'])) {
            $notes[] = $card['court_note'];
        } elseif (!empty($card['domain'])) {
            $notes[] = '它落在「' . $card['domain'] . '」这条线上。';
        }
    }

    $article = '这张牌';
    $card_line = $card['name_cn'] . ' · ' . ($orientation === 'upright' ? '正位' : '逆位');
    $body = $orientation_clause . $card_body;
    $paragraphs = array($lead, $article . '是 ' . $card_line . '。' . $body);
    foreach ($notes as $note) {
        $paragraphs[] = $note;
    }

    return array(
        'card' => allscented_echo_card_public($card, $orientation, $round),
        'topic_key' => $topic_key,
        'topic_label' => $topic_label,
        'position_key' => $position['key'],
        'position_label' => $position['label'],
        'position_prompt' => $position['prompt'],
        'orientation' => $orientation,
        'orientation_label' => $orientation === 'upright' ? '正位' : '逆位',
        'lead' => $lead,
        'body' => $body,
        'notes' => $notes,
        'paragraphs' => $paragraphs,
        'text' => implode("\n\n", $paragraphs),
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
        '火|风' => '火风互助：一个点火，一个送风，想法更容易变成动作。',
        '土|水' => '水土互助：一个接住，一个润开，情绪有地方落地。',
        '火|水' => '火水蒸发：热情和情绪互相消耗，先别在同一个点上硬碰。',
        '土|风' => '风土僵化：一边想动，一边要稳，容易卡在“再等等”。',
        '火|土' => '火土需要落地：火有方向，土有重量，缺的是把第一步说清楚。',
        '水|风' => '水风容易情绪化思考：感受和解释缠在一起，先分清哪一个是事实。',
    );
    if ($a === $b) {
        return '同元素叠音：' . $a . '的能量被放大，主题会更集中。';
    }
    return isset($map[$key]) ? $map[$key] : '两张牌在对话：一个给方向，一个给条件。';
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
            return '镜像张力：两张牌互为倒影，你正在同一个课题的两端来回看。';
        }
        if (allscented_echo_major_act($na) !== allscented_echo_major_act($nb)) {
            return $nb > $na ? '跨幕递进：故事从上一幕推进到下一幕，跨度不小。' : '跨幕补课：你现在要回去补上一幕没走完的那一步。';
        }
        if ($nb > $na) {
            return '递进：后一张把前一张往前推了一步。';
        }
        if ($nb < $na) {
            return '补课：后一张把你带回前一张的功课，先别急着翻页。';
        }
        return '同阶段强化：两张牌在同一个课题上互相加重。';
    }

    if (!$a_major && !$b_major && ($a['suit'] ?? '') === ($b['suit'] ?? '')) {
        $ra = allscented_echo_rank_number($a);
        $rb = allscented_echo_rank_number($b);
        if ($ra === 5 || $rb === 5) {
            return '同花色围绕 5：这是危机/转折点，旧的平衡正在被打破。';
        }
        if ($ra > 10 && $rb > 10) {
            return '同花色宫廷对话：一个是角色，一个是角色所处的姿态。';
        }
        if ($ra > 10 || $rb > 10) {
            return '同花色角色对事件：一张是人的姿态，一张是正在发生的事。';
        }
        if ($rb > $ra) {
            return '同花色数字旅程：从小走到大，是推进。';
        }
        if ($rb < $ra) {
            return '同花色数字旅程：从大回到小，是重启。';
        }
        return '同花色同数字：同一股能量在原地共振。';
    }

    if (!$a_major && !$b_major && ($a['rank'] ?? '') === ($b['rank'] ?? '')) {
        return '同数字不同花色：阶段共振，同一个课题换了一种元素来表达。';
    }

    if ((!$a_major && allscented_echo_rank_number($a) > 10) || (!$b_major && allscented_echo_rank_number($b) > 10)) {
        return '角色与事件的对话：一张是人的姿态，一张是正在发生的事。';
    }

    return allscented_echo_element_relation((string) ($a['element'] ?? ''), (string) ($b['element'] ?? ''));
}

function allscented_echo_element_counts($drawn) {
    $counts = array('火' => 0, '水' => 0, '土' => 0, '风' => 0);
    foreach ($drawn as $item) {
        $element = isset($item['card']['element']) ? (string) $item['card']['element'] : '';
        if (isset($counts[$element])) {
            $counts[$element]++;
        }
    }
    return $counts;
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
        $first_pos = isset($first['position']['label']) ? $first['position']['label'] : ('第' . ($i) . '张');
        $second_pos = isset($second['position']['label']) ? $second['position']['label'] : ('第' . ($i + 1) . '张');
        $first_name = isset($first['card']['name_cn']) ? $first['card']['name_cn'] : '第一张牌';
        $second_name = isset($second['card']['name_cn']) ? $second['card']['name_cn'] : '第二张牌';
        $paragraphs[] = '从「' . $first_pos . '」的 ' . $first_name . '，到「' . $second_pos . '」的 ' . $second_name . '：' . $relation;
    }

    $counts = allscented_echo_element_counts($drawn);
    $parts = array();
    foreach ($counts as $element => $count) {
        if ($count > 0) {
            $parts[] = $element . $count;
        }
    }
    $element_sentence = '元素分布：' . implode(' · ', $parts) . '。';
    $dominant = array_keys($counts, max($counts), true);
    if (count($drawn) >= 2) {
        $element_sentence .= '主线落在' . implode('、', $dominant) . '，先按这条线读，不要被单张牌带走。';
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
    $base = array('火' => '点火', '水' => '流动', '土' => '落地', '风' => '清醒');
    $alone = array('火' => '点火起势', '水' => '流动松开', '土' => '落地生根', '风' => '清醒通气');
    $cross = array(
        '土|水' => '带温', '土|火' => '带暖', '土|风' => '带松',
        '水|土' => '带稳', '水|火' => '带暖', '水|风' => '带清',
        '火|土' => '带稳', '火|水' => '带柔', '火|风' => '带亮',
        '风|火' => '带燃', '风|水' => '带润', '风|土' => '带根',
    );

    $present = array();
    foreach ($counts as $element => $count) {
        if ($count > 0) {
            $present[$element] = $count;
        }
    }
    if (!$present) {
        return array('word' => '静观其变', 'elements' => $counts, 'note' => '这次没有明显的元素偏向。');
    }
    arsort($present);
    $elements = array_keys($present);
    $dominant = $elements[0];
    $max = $present[$dominant];

    if (count($present) === 1) {
        $word = $max >= 3 ? '三重' . $base[$dominant] : $alone[$dominant];
    } elseif (count($present) === 4 && $max === 1) {
        $word = '四象流动';
    } elseif (count($present) === 3 && $max === 1) {
        $word = '三色流动';
    } else {
        $secondary = $elements[1];
        $word = $base[$dominant] . ($cross[$dominant . '|' . $secondary] ?? '带势');
    }

    $parts = array();
    foreach ($counts as $element => $count) {
        if ($count > 0) {
            $parts[] = $element . $count;
        }
    }
    return array(
        'word' => $word,
        'elements' => $counts,
        'note' => '元素分布：' . implode(' · ', $parts) . '。',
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
    $luna = function_exists('allscented_luna_content') ? allscented_luna_content() : array('products' => array());
    $luna_products = isset($luna['products']) && is_array($luna['products']) ? $luna['products'] : array();

    $defs = array(
        'leopard-glass-candle' => array('name' => 'Leopard Glass Candle', 'price' => '$55.00', 'img' => 'leopard-candle.webp', 'family' => '木质暖调'),
        'leopard-diffuser-vessel' => array('name' => 'Leopard Diffuser Vessel', 'price' => '$45.00', 'img' => 'leopard-diffuser-vessel.webp', 'family' => '木质底调'),
        'steel-diffuser-bottle' => array('name' => 'Steel Diffuser Bottle', 'price' => '$35.00', 'img' => 'steel-diffuser-bottle.webp', 'family' => '清冽调'),
        'dessert-candle' => array('name' => 'Dessert Candle', 'price' => '$37.00', 'img' => 'dessert-candle.webp', 'family' => '甜感暖调'),
        'cinnamon-brandy-refill' => array('name' => 'Cinnamon & Brandy Refill', 'price' => '$59.00', 'img' => 'refill-cinnamon-brandy.webp', 'family' => '暖辛调'),
        'honey-currant-refill' => array('name' => 'Honey & Currant Refill', 'price' => '$59.00', 'img' => 'refill-honey-currant.webp', 'family' => '果蜜调'),
        'nutmeg-freesia-refill' => array('name' => 'Nutmeg & Freesia Refill', 'price' => '$59.00', 'img' => 'refill-nutmeg-freesia.webp', 'family' => '水系花香'),
        'extra-large-reed-diffuser' => array('name' => 'Extra Large Reed Diffuser', 'price' => '$399.00', 'img' => 'extra-large-diffuser.webp', 'family' => '木质空间调'),
        'puppy-series-candle' => array('name' => 'Puppy Salon Candle — Cat Series', 'price' => '$49.00', 'img' => 'puppy-cat-candle.png', 'family' => '趣味甜香调'),
        'puppy-whale-song-candle' => array('name' => 'Puppy Salon Candle — Whale Song', 'price' => '$49.00', 'img' => 'puppy-whale-candle.png', 'family' => '清新木质调'),
        'vesper-muse' => array('name' => 'Vesper Muse', 'price' => '$185.00', 'img' => 'tattoo-perfume-bottle.webp', 'family' => '花香调'),
    );

    $products = array();
    foreach ($defs as $slug => $def) {
        $meta = isset($luna_products[$slug]) ? $luna_products[$slug] : array();
        $products[] = array(
            'slug' => $slug,
            'name' => $def['name'],
            'price' => $def['price'],
            'img' => $base . $def['img'],
            'link' => $link,
            'family' => $def['family'],
            'notes' => $meta['notes'] ?? '',
            'mechanism' => $meta['mechanism'] ?? '',
            'match' => $meta['match'] ?? '',
            'ritual' => $meta['ritual'] ?? '',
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
        $products[] = array(
            'slug' => $post->post_name,
            'name' => $post->post_title,
            'sku' => (string) get_post_meta($post->ID, '_sku', true),
            'price' => $price,
            'img' => $img,
            'link' => get_permalink($post->ID),
            'family' => '',
            'notes' => '',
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

    return array(
        'slug' => $canonical,
        'name' => ucwords(str_replace('-', ' ', $canonical)),
        'price' => '',
        'img' => '',
        'link' => function_exists('home_url') ? home_url('/the-atelier/') : '/the-atelier/',
        'family' => '',
        'notes' => '',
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
        '火' => array('cinnamon-brandy-refill', 'leopard-glass-candle'),
        '水' => array('nutmeg-freesia-refill', 'puppy-whale-song-candle'),
        '土' => array('leopard-diffuser-vessel', 'extra-large-reed-diffuser'),
        '风' => array('steel-diffuser-bottle', 'dessert-candle'),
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

function allscented_echo_why_read($product, $drawn, $rank, $energy) {
    $elements = allscented_echo_element_counts($drawn);
    $parts = array();
    foreach ($elements as $element => $count) {
        if ($count > 0) {
            $parts[] = $element . $count;
        }
    }
    $first = $drawn[0]['card'] ?? array();
    $firstName = $first['name_cn'] ?? '第一张牌';
    $firstName = preg_replace('/\s*·.*$/u', '', $firstName);
    $keywords = isset($first['keywords']) && is_array($first['keywords']) ? implode('、', array_slice($first['keywords'], 0, 3)) : '';
    $family = $product['family'] ?? '';
    $notes = $product['notes'] ?? '';
    $role = $rank === 0 ? '主推' : '备选';
    $text = '为什么配这次占卜：这次牌面' . implode(' · ', $parts) . '，主线是「' . $energy['word'] . '」。';
    if ($firstName !== '') {
        $text .= '第一张 ' . $firstName . ($keywords !== '' ? ' 的「' . $keywords . '」' : '') . '需要一个能把能量接住的气味。';
    }
    if ($family !== '') {
        $text .= $role . '的 ' . $family . ($notes !== '' ? '（' . $notes . '）' : '') . '正好对应这条线。';
    }
    $text .= '不需要这支香也没关系。';
    return $text;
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
    $main['why_read'] = allscented_echo_why_read($main, $drawn, 0, $energy);
    $main['reason'] = $main['why_read'];
    $main['caveat'] = '不需要这支香也没关系。';
    $backup['why_read'] = allscented_echo_why_read($backup, $drawn, 1, $energy);
    $backup['reason'] = $backup['why_read'];
    $backup['caveat'] = '不需要这支香也没关系。';

    $positions = array();
    foreach ($drawn as $item) {
        $positions[] = isset($item['position']['label']) ? $item['position']['label'] : '';
    }
    $topic_data = allscented_echo_topic($topic);
    $summary = '这次关于「' . $topic_data['label'] . '」的牌面是「' . $energy['word'] . '」。' . $energy['note'];
    if (count($drawn) > 1) {
        $summary .= '牌阵从「' . $positions[0] . '」一路走到「' . end($positions) . '」。';
    }

    return array(
        'energy_word' => $energy['word'],
        'energy_note' => $energy['note'],
        'elements' => $energy['elements'],
        'summary' => $summary,
        'cards' => array($main, $backup),
        'sovereignty_line' => allscented_echo_content()['closing']['sovereignty_line'],
        'caveat' => '不需要这支香也没关系。',
        'drawn_count' => count($drawn),
    );
}

function allscented_echo_public_draw($draw) {
    $card = isset($draw['card']) ? $draw['card'] : array();
    $orientation = isset($draw['orientation']) ? (string) $draw['orientation'] : 'upright';
    $round = isset($draw['round']) ? (int) $draw['round'] : 1;
    return allscented_echo_card_public($card, $orientation, $round);
}
