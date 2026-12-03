<?php
/**
 * Build inc/echo-tarot-data.php from the approved Echo content sources.
 *
 * Usage:
 *   php tools/build-echo-content.php \
 *     [--json=/path/echo-tarot-data-v1.1.json] \
 *     [--minor=/path/minor-arcana-v1.1.md] \
 *     [--out=/path/inc/echo-tarot-data.php]
 *
 * The generated file is self-contained so the theme does not depend on the
 * knowledge-base directory at runtime.
 */

declare(strict_types=1);

$root = dirname(__DIR__);
$defaultBase = '/root/.openclaw/workspace-business/codex/allscents-digital-humans/knowledge-base/echo-tarot-content';

$opts = getopt('', array('json::', 'minor::', 'out::'));
$jsonPath = $opts['json'] ?? ($defaultBase . '/echo-tarot-data-v1.1.json');
$minorPath = $opts['minor'] ?? ($defaultBase . '/minor-arcana-v1.1.md');
$outPath = $opts['out'] ?? ($root . '/inc/echo-tarot-data.php');

foreach (array($jsonPath, $minorPath) as $path) {
    if (!is_file($path)) {
        fwrite(STDERR, "Missing content source: {$path}\n");
        exit(1);
    }
}

$source = json_decode((string) file_get_contents($jsonPath), true, 512, JSON_THROW_ON_ERROR);
$minorMd = (string) file_get_contents($minorPath);

$suitMap = array(
    '权杖' => 'wands',
    '圣杯' => 'cups',
    '宝剑' => 'swords',
    '星币' => 'pentacles',
);
$suitEn = array(
    'wands' => 'Wands',
    'cups' => 'Cups',
    'swords' => 'Swords',
    'pentacles' => 'Pentacles',
);
$rankMap = array(
    '侍从' => 'page',
    '骑士' => 'knight',
    '皇后' => 'queen',
    '国王' => 'king',
);
$numberEn = array(
    'A' => 'Ace',
    '2' => 'Two',
    '3' => 'Three',
    '4' => 'Four',
    '5' => 'Five',
    '6' => 'Six',
    '7' => 'Seven',
    '8' => 'Eight',
    '9' => 'Nine',
    '10' => 'Ten',
);
$courtEn = array(
    'page' => 'Page',
    'knight' => 'Knight',
    'queen' => 'Queen',
    'king' => 'King',
);
$intensityMode = array(
    '轻' => '扩香/低强度',
    '中' => '蜡烛/日常仪式',
    '厚' => '浓香/长时仪式',
);

$majors = array();
foreach ($source['cards_major'] as $card) {
    $card['id'] = 'major-' . $card['n'];
    $card['is_major'] = true;
    $card['suit'] = null;
    $card['rank'] = null;
    $majors[] = $card;
}

$minors = array();
$lines = preg_split('/\R/u', $minorMd) ?: array();
foreach ($lines as $line) {
    $line = trim($line);
    if ($line === '' || strpos($line, '- **') !== 0 || strpos($line, '｜逆：') === false) {
        continue;
    }
    if (!preg_match('/^-\s+\*\*(权杖|圣杯|宝剑|星币)(A|10|[2-9]|侍从|骑士|皇后|国王)(?:\s*正)?\*\*(?:（([^）]+)）)?：(.+?)｜逆：(.+)$/u', $line, $m)) {
        fwrite(STDERR, "Could not parse minor line: {$line}\n");
        exit(1);
    }

    $suitCn = $m[1];
    $rankToken = $m[2];
    $note = isset($m[3]) ? trim($m[3]) : '';
    $upright = trim($m[4]);
    $reversed = trim($m[5]);
    $suitKey = $suitMap[$suitCn];
    $suit = $source['minor_rules']['suits'][$suitKey];
    $isCourt = isset($rankMap[$rankToken]);

    if ($isCourt) {
        $rank = $rankMap[$rankToken];
        $court = $source['minor_rules']['court'][$rank];
        $nameCn = $suitCn . $rankToken;
        $nameEn = $courtEn[$rank] . ' of ' . $suitEn[$suitKey];
        $keywords = array($court['role'], $court['temp'], $suit['domain']);
        $intensity = $court['temp'];
        $mode = $rankToken . $court['temp'];
        $rankLabel = $rank;
    } else {
        $rank = $rankToken;
        $number = $source['minor_rules']['numbers'][$rankToken];
        if (!isset($number)) {
            fwrite(STDERR, "Unknown number rule: {$rankToken}\n");
            exit(1);
        }
        $nameCn = $suitCn . ($rankToken === 'A' ? 'A' : $rankToken);
        $nameEn = $numberEn[$rankToken] . ' of ' . $suitEn[$suitKey];
        $keywordParts = preg_split('/\s*[·、，]\s*/u', (string) $number['upright']) ?: array();
        $keywordParts = array_values(array_filter(array_map('trim', $keywordParts), 'strlen'));
        $keywords = array_merge(array($suit['domain']), $keywordParts);
        $intensity = $number['intensity'];
        $mode = $intensityMode[$intensity] ?? '日常仪式';
        $rankLabel = $rank;
    }

    $minors[] = array(
        'id' => 'minor-' . $suitKey . '-' . strtolower($rank),
        'is_major' => false,
        'suit' => $suitKey,
        'suit_cn' => $suit['name_cn'],
        'element' => $suit['element'],
        'domain' => $suit['domain'],
        'rank' => $rankLabel,
        'name_cn' => $nameCn,
        'name_en' => $nameEn,
        'keywords' => $keywords,
        'upright' => $upright,
        'reversed' => $reversed,
        'anchor' => '',
        'tone' => array(
            'family' => $suit['scent_family'],
            'primary' => $suit['skus'][0] ?? null,
            'backup' => $suit['skus'][1] ?? null,
        ),
        'intensity' => $intensity,
        'intensity_mode' => $mode,
        'court_note' => $note,
    );
}

$cards = array_merge($majors, $minors);

if (count($majors) !== 22 || count($minors) !== 56 || count($cards) !== 78) {
    fwrite(STDERR, 'Card count mismatch: majors=' . count($majors) . ' minors=' . count($minors) . "\n");
    exit(1);
}

$ids = array();
foreach ($cards as $card) {
    if (!empty($ids[$card['id']])) {
        fwrite(STDERR, "Duplicate card id: {$card['id']}\n");
        exit(1);
    }
    $ids[$card['id']] = true;
    if (trim((string) $card['name_cn']) === '' || trim((string) $card['reversed']) === '') {
        fwrite(STDERR, "Empty required field on card: {$card['id']}\n");
        exit(1);
    }
    if (is_array($card['upright'])) {
        foreach (array('general', 'work', 'love', 'self') as $topicKey) {
            if (empty($card['upright'][$topicKey]) || trim((string) $card['upright'][$topicKey]) === '') {
                fwrite(STDERR, "Empty upright/{$topicKey} on card: {$card['id']}\n");
                exit(1);
            }
        }
    } elseif (trim((string) $card['upright']) === '') {
        fwrite(STDERR, "Empty upright on card: {$card['id']}\n");
        exit(1);
    }
}

$data = array(
    'meta' => array_merge($source['meta'], array(
        'compiled_at' => gmdate('c'),
        'compiled_from' => array(
            'json' => basename($jsonPath),
            'minor_md' => basename($minorPath),
        ),
        'card_count' => count($cards),
        'major_count' => count($majors),
        'minor_count' => count($minors),
    )),
    'topics' => $source['topics'],
    'free_input' => $source['free_input'],
    'positions' => $source['positions'],
    'max_rounds' => (int) $source['max_rounds'],
    'min_rounds' => (int) $source['min_rounds'],
    'cards' => $cards,
    'closing' => $source['closing'],
    'safety' => $source['safety'],
    'minor_rules' => $source['minor_rules'],
);

$php = "<?php\n"
    . "/**\n"
    . " * Echo tarot content v" . $source['meta']['version'] . " — generated by tools/build-echo-content.php.\n"
    . " * Source: " . basename($jsonPath) . " + " . basename($minorPath) . ".\n"
    . " * Do not hand-edit; regenerate from the approved content sources.\n"
    . " */\n\n"
    . "return " . var_export($data, true) . ";\n";

if (file_put_contents($outPath, $php) === false) {
    fwrite(STDERR, "Could not write {$outPath}\n");
    exit(1);
}

fwrite(STDOUT, "Wrote {$outPath}\n");
fwrite(STDOUT, "cards=" . count($cards) . " majors=" . count($majors) . " minors=" . count($minors) . "\n");
