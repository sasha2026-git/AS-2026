<?php
/**
 * Build inc/luna-content-data.php from the approved Luná content upgrade.
 *
 * Usage:
 *   php tools/build-luna-content.php [--md=/path/luna-content-upgrade-v1.md] [--out=/path/inc/luna-content-data.php]
 */

declare(strict_types=1);

$root = dirname(__DIR__);
$opts = getopt('', array('md::', 'out::'));
$mdPath = $opts['md'] ?? '/root/.openclaw/workspace-business/codex/allscents-digital-humans/knowledge-base/luna-content/luna-content-upgrade-v1.md';
$outPath = $opts['out'] ?? ($root . '/inc/luna-content-data.php');

if (!is_file($mdPath)) {
    fwrite(STDERR, "Missing content source: {$mdPath}\n");
    exit(1);
}
$md = (string) file_get_contents($mdPath);
$lines = preg_split('/\R/u', $md) ?: array();

$rounds = array();
$products = array();
$currentRound = 0;
$currentProduct = '';
$closingSuffix = '';
$crisisCopy = '';
$summaryRule = '';
$whyRule = '';

$productMeta = array(
    'leopard-glass-candle' => array('family' => '木质暖调', 'notes' => '木质与火焰'),
    'dessert-candle' => array('family' => '甜感暖调', 'notes' => '香草/烘焙调'),
    'leopard-diffuser-vessel' => array('family' => '木质底调', 'notes' => '低浓度木质'),
    'steel-diffuser-bottle' => array('family' => '清冽调', 'notes' => '干净低信息量香'),
    'cinnamon-brandy-refill' => array('family' => '暖辛调', 'notes' => '肉桂/白兰地'),
    'honey-currant-refill' => array('family' => '果蜜调', 'notes' => '蜂蜜/黑加仑'),
    'nutmeg-freesia-refill' => array('family' => '水系花香', 'notes' => '海盐/橙花/茉莉'),
);

foreach ($lines as $line) {
    $line = trim($line);

    if (preg_match('/^###\s+轮\s*(\d)\s*·/u', $line, $m)) {
        $currentRound = (int) $m[1];
        $rounds[$currentRound] = array();
        $currentProduct = '';
        continue;
    }

    if (preg_match('/^###\s+(.+?)（([^）]*)\$([0-9.,]+)）$/u', $line, $m)) {
        $name = trim($m[1]);
        $slug = strtolower(trim(preg_replace('/[^a-z0-9]+/i', '-', $name), '-'));
        $meta = $productMeta[$slug] ?? array('family' => '', 'notes' => '');
        $products[$slug] = array(
            'name' => $name,
            'name_cn' => trim($m[2]),
            'price' => trim($m[3]),
            'mechanism' => '',
            'match' => '',
            'ritual' => '',
            'family' => $meta['family'],
            'notes' => $meta['notes'],
        );
        $currentProduct = $slug;
        $currentRound = 0;
        continue;
    }

    if ($line !== '' && strpos($line, '|') === 0 && $currentRound > 0) {
        if (!preg_match('/^\|\s*(.*?)\s*\|\s*(.*?)\s*\|\s*(.*?)\s*\|$/u', $line, $m)) {
            continue;
        }
        $label = trim($m[1]);
        $catch = trim($m[2]);
        $knowledge = trim($m[3]);
        if ($label === '' || $label === '选项' || preg_match('/^-+$/', $label)) {
            continue;
        }
        $key = strtolower(trim(preg_replace('/\s*[（(].*$/u', '', $label)));
        $rounds[$currentRound][$key] = array(
            'label' => $label,
            'catch' => $catch,
            'knowledge' => $knowledge,
        );
        continue;
    }

    if ($currentProduct !== '' && strpos($line, '- 机制：') === 0) {
        $products[$currentProduct]['mechanism'] = trim(substr($line, strlen('- 机制：')));
        continue;
    }
    if ($currentProduct !== '' && strpos($line, '- 匹配：') === 0) {
        $products[$currentProduct]['match'] = trim(substr($line, strlen('- 匹配：')));
        continue;
    }
    if ($currentProduct !== '' && strpos($line, '- 仪式：') === 0) {
        $products[$currentProduct]['ritual'] = trim(substr($line, strlen('- 仪式：')));
        continue;
    }

    if (preg_match('/closing 末尾固定加："(.+)"/u', $line, $m)) {
        $closingSuffix = trim($m[1]);
        continue;
    }
    if (strpos($line, '- 显示卡片：') === 0) {
        if (preg_match('/`"(.*)"`/u', $line, $m)) {
            $crisisCopy = trim($m[1]);
        }
        continue;
    }
    if (strpos($line, '- summary_template') === 0) {
        $summaryRule = trim($line);
        continue;
    }
    if (strpos($line, '- why_lines') === 0) {
        $whyRule = trim($line);
        continue;
    }
}

ksort($rounds);
$expectedOptions = array(1 => 6, 2 => 6, 3 => 7, 4 => 6, 5 => 6);
foreach ($expectedOptions as $round => $expected) {
    $count = count($rounds[$round] ?? array());
    if ($count !== $expected) {
        fwrite(STDERR, "Round {$round}: expected {$expected} options, found {$count}\n");
        exit(1);
    }
}
if (count($products) !== 7) {
    fwrite(STDERR, 'Expected 7 products, found ' . count($products) . "\n");
    exit(1);
}
foreach ($products as $slug => $product) {
    foreach (array('mechanism', 'match', 'ritual') as $field) {
        if ($product[$field] === '') {
            fwrite(STDERR, "Product {$slug} missing {$field}\n");
            exit(1);
        }
    }
}
if ($closingSuffix === '' || $crisisCopy === '') {
    fwrite(STDERR, "Could not extract closing suffix or crisis copy\n");
    exit(1);
}

$data = array(
    'meta' => array(
        'version' => '1',
        'date' => '2026-12-03',
        'source' => basename($mdPath),
        'compiled_at' => gmdate('c'),
    ),
    'rounds' => $rounds,
    'products' => $products,
    'closing_suffix' => $closingSuffix,
    'crisis_copy' => $crisisCopy,
    'summary_rule' => $summaryRule,
    'why_rule' => $whyRule,
);

$php = "<?php\n"
    . "/**\n"
    . " * Luná content upgrade v1 — generated by tools/build-luna-content.php.\n"
    . " * Source: " . basename($mdPath) . ".\n"
    . " * Do not hand-edit; regenerate from the approved content source.\n"
    . " */\n\n"
    . "return " . var_export($data, true) . ";\n";

if (file_put_contents($outPath, $php) === false) {
    fwrite(STDERR, "Could not write {$outPath}\n");
    exit(1);
}

fwrite(STDOUT, "Wrote {$outPath}\n");
fwrite(STDOUT, 'rounds=' . count($rounds) . ' options=' . array_sum(array_map('count', $rounds)) . ' products=' . count($products) . "\n");
