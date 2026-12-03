<?php
/**
 * Build inc/echo-tarot-data.php from the repo-local English Echo content JSON.
 *
 * Usage:
 *   php tools/build-echo-content.php [--json=content/echo-tarot-data-en.json] [--out=inc/echo-tarot-data.php]
 *
 * The generated file is self-contained so the theme does not depend on the
 * external knowledge-base directory at runtime.
 */

declare(strict_types=1);

$root = dirname(__DIR__);
$opts = getopt('', array('json::', 'out::'));
$jsonPath = $opts['json'] ?? ($root . '/content/echo-tarot-data-en.json');
$outPath = $opts['out'] ?? ($root . '/inc/echo-tarot-data.php');

if (!is_file($jsonPath)) {
    fwrite(STDERR, "Missing content source: {$jsonPath}\n");
    exit(1);
}

try {
    $source = json_decode((string) file_get_contents($jsonPath), true, 512, JSON_THROW_ON_ERROR);
} catch (Throwable $e) {
    fwrite(STDERR, "Invalid JSON in {$jsonPath}: " . $e->getMessage() . "\n");
    exit(1);
}

$fail = static function (string $message): void {
    fwrite(STDERR, $message . "\n");
    exit(1);
};

$hasCjk = static function (string $value): bool {
    return (bool) preg_match('/[\p{Han}\p{Hiragana}\p{Katakana}\p{Hangul}\x{3000}-\x{303F}\x{FF00}-\x{FFEF}]/u', $value);
};

$requireString = static function ($value, string $label) use ($fail): string {
    if (!is_string($value) || trim($value) === '') {
        $fail("Empty required string: {$label}");
    }
    return trim($value);
};

$normalizeTone = static function ($tone, string $label) use ($fail): array {
    if (!is_array($tone)) {
        $fail("Missing tone object: {$label}");
    }
    $family = isset($tone['family']) ? trim((string) $tone['family']) : '';
    if ($family === '') {
        $fail("Missing tone.family: {$label}");
    }
    $primary = isset($tone['primary']) ? trim((string) $tone['primary']) : '';
    if ($primary === '') {
        $fail("Missing tone.primary: {$label}");
    }
    $backup = isset($tone['backup']) && $tone['backup'] !== '' ? trim((string) $tone['backup']) : null;
    return array('family' => $family, 'primary' => $primary, 'backup' => $backup);
};

$majorsRaw = $source['cards_major'] ?? array();
$minorsRaw = $source['cards_minor'] ?? array();

if (count($majorsRaw) !== 22) {
    $fail('Expected 22 major cards, found ' . count($majorsRaw));
}
if (count($minorsRaw) !== 56) {
    $fail('Expected 56 minor cards, found ' . count($minorsRaw));
}

$majors = array();
foreach ($majorsRaw as $index => $card) {
    if (!is_array($card) || !array_key_exists('n', $card)) {
        $fail("Major card {$index} has no n field");
    }
    $name = $requireString($card['name'] ?? '', 'cards_major[' . $index . '].name');
    if ($hasCjk($name)) {
        $fail("CJK in card name: {$name}");
    }
    $upright = $card['upright'] ?? null;
    if (!is_array($upright)) {
        $fail("Major card {$name} upright must be an object with general/work/love/self");
    }
    foreach (array('general', 'work', 'love', 'self') as $topicKey) {
        $requireString($upright[$topicKey] ?? '', $name . '.upright.' . $topicKey);
    }
    $keywords = $card['keywords'] ?? array();
    if (!is_array($keywords) || count($keywords) === 0) {
        $fail("Major card {$name} has no keywords");
    }
    $majors[] = array(
        'id' => 'major-' . (int) $card['n'],
        'is_major' => true,
        'suit' => null,
        'rank' => null,
        'n' => (int) $card['n'],
        'name' => $name,
        'element' => $requireString($card['element'] ?? '', $name . '.element'),
        'archetype' => $requireString($card['archetype'] ?? '', $name . '.archetype'),
        'keywords' => array_values(array_map('strval', $keywords)),
        'upright' => array(
            'general' => trim((string) $upright['general']),
            'work' => trim((string) $upright['work']),
            'love' => trim((string) $upright['love']),
            'self' => trim((string) $upright['self']),
        ),
        'reversed' => $requireString($card['reversed'] ?? '', $name . '.reversed'),
        'anchor' => $requireString($card['anchor'] ?? '', $name . '.anchor'),
        'tone' => $normalizeTone($card['tone'] ?? null, $name),
    );
}

$allowedSuits = array('wands', 'cups', 'swords', 'pentacles');
$minors = array();
foreach ($minorsRaw as $index => $card) {
    if (!is_array($card) || !array_key_exists('n', $card)) {
        $fail("Minor card {$index} has no n field");
    }
    $name = $requireString($card['name'] ?? '', 'cards_minor[' . $index . '].name');
    if ($hasCjk($name)) {
        $fail("CJK in card name: {$name}");
    }
    $suit = $requireString($card['suit'] ?? '', $name . '.suit');
    if (!in_array($suit, $allowedSuits, true)) {
        $fail("Unknown suit on {$name}: {$suit}");
    }
    $rank = $requireString($card['rank'] ?? '', $name . '.rank');
    $keywords = $card['keywords'] ?? array();
    if (!is_array($keywords) || count($keywords) === 0) {
        $fail("Minor card {$name} has no keywords");
    }
    $upright = $card['upright'] ?? '';
    if (is_array($upright)) {
        foreach (array('general', 'work', 'love', 'self') as $topicKey) {
            $requireString($upright[$topicKey] ?? '', $name . '.upright.' . $topicKey);
        }
        $upright = trim((string) $upright['general']);
    } else {
        $upright = $requireString($upright, $name . '.upright');
    }
    $minors[] = array(
        'id' => 'minor-' . $suit . '-' . strtolower($rank),
        'is_major' => false,
        'suit' => $suit,
        'rank' => $rank,
        'n' => (int) $card['n'],
        'name' => $name,
        'element' => $requireString($card['element'] ?? '', $name . '.element'),
        'archetype' => $requireString($card['archetype'] ?? '', $name . '.archetype'),
        'keywords' => array_values(array_map('strval', $keywords)),
        'upright' => $upright,
        'reversed' => $requireString($card['reversed'] ?? '', $name . '.reversed'),
        'anchor' => $requireString($card['anchor'] ?? '', $name . '.anchor'),
        'tone' => $normalizeTone($card['tone'] ?? null, $name),
        'domain' => $requireString($card['domain'] ?? '', $name . '.domain'),
        'intensity' => $requireString($card['intensity'] ?? '', $name . '.intensity'),
        'intensity_mode' => $requireString($card['intensity_mode'] ?? '', $name . '.intensity_mode'),
        'court_note' => isset($card['court_note']) ? trim((string) $card['court_note']) : '',
    );
}

$cards = array_merge($majors, $minors);
if (count($cards) !== 78) {
    $fail('Card count mismatch: ' . count($cards));
}

$ids = array();
$names = array();
foreach ($cards as $card) {
    if (isset($ids[$card['id']])) {
        $fail('Duplicate card id: ' . $card['id']);
    }
    if (isset($names[$card['name']])) {
        $fail('Duplicate card name: ' . $card['name']);
    }
    $ids[$card['id']] = true;
    $names[$card['name']] = true;
}

$topics = $source['topics'] ?? array();
if (!is_array($topics) || count($topics) < 4) {
    $fail('Expected at least 4 topics');
}
foreach ($topics as $topic) {
    $requireString($topic['id'] ?? '', 'topic.id');
    $requireString($topic['label'] ?? '', 'topic.label');
}

$positions = $source['positions'] ?? array();
if (!is_array($positions) || count($positions) !== 4) {
    $fail('Expected exactly 4 positions, found ' . (is_array($positions) ? count($positions) : 0));
}
foreach ($positions as $position) {
    $requireString($position['key'] ?? '', 'position.key');
    $requireString($position['label'] ?? '', 'position.label');
    $requireString($position['prompt'] ?? '', 'position.prompt');
}

$closing = $source['closing'] ?? array();
$requireString($closing['sovereignty_line'] ?? '', 'closing.sovereignty_line');
$safety = $source['safety'] ?? array();
$requireString($safety['crisis_card'] ?? '', 'safety.crisis_card');

$minorRules = $source['minor_rules'] ?? array();
foreach (array('suits', 'numbers', 'court', 'reversed_rule') as $ruleKey) {
    if (empty($minorRules[$ruleKey])) {
        $fail('minor_rules missing ' . $ruleKey);
    }
}
foreach (array('page', 'knight', 'queen', 'king') as $courtRank) {
    foreach (array('name', 'role', 'temp', 'reversed') as $courtField) {
        if (!isset($minorRules['court'][$courtRank][$courtField]) || trim((string) $minorRules['court'][$courtRank][$courtField]) === '') {
            $fail('minor_rules.court.' . $courtRank . '.' . $courtField . ' is empty');
        }
    }
}
foreach (array('A', '2', '3', '4', '5', '6', '7', '8', '9', '10') as $numberKey) {
    foreach (array('upright', 'reversed', 'intensity') as $numberField) {
        if (!isset($minorRules['numbers'][$numberKey][$numberField]) || trim((string) $minorRules['numbers'][$numberKey][$numberField]) === '') {
            $fail('minor_rules.numbers.' . $numberKey . '.' . $numberField . ' is empty');
        }
    }
}

$scanCjk = static function ($value, string $path) use (&$scanCjk, $hasCjk, $fail): void {
    if (is_array($value)) {
        foreach ($value as $key => $item) {
            $scanCjk($item, $path . '.' . $key);
        }
        return;
    }
    if (is_string($value) && $hasCjk($value)) {
        $fail('CJK in renderable content at ' . $path . ': ' . $value);
    }
};
$scanCjk($source, 'source');

$version = (string) ($source['meta']['version'] ?? 'unknown');
$command = 'php tools/build-echo-content.php --json=' . ltrim(str_replace($root . '/', '', $jsonPath), '/');

$data = array(
    'meta' => array_merge($source['meta'] ?? array(), array(
        'compiled_at' => gmdate('c'),
        'compiled_from' => array(
            'json' => ltrim(str_replace($root . '/', '', $jsonPath), '/'),
        ),
        'command' => $command,
        'card_count' => count($cards),
        'major_count' => count($majors),
        'minor_count' => count($minors),
    )),
    'topics' => $topics,
    'free_input' => $source['free_input'] ?? array('enabled' => true),
    'positions' => $positions,
    'max_rounds' => (int) ($source['max_rounds'] ?? 4),
    'min_rounds' => (int) ($source['min_rounds'] ?? 1),
    'ui' => $source['ui'] ?? array(),
    'cards' => $cards,
    'closing' => $closing,
    'safety' => $safety,
    'minor_rules' => $minorRules,
);

$header = "<?php\n"
    . "/**\n"
    . " * Echo tarot content v{$version} — generated by tools/build-echo-content.php.\n"
    . " * Source: " . ltrim(str_replace($root . '/', '', $jsonPath), '/') . "\n"
    . " * Version: {$version}\n"
    . " * Command: {$command}\n"
    . " * User-facing strings are English. Do not hand-edit; regenerate from the JSON source.\n"
    . " * `name` is the only renderable card name. Any comparison-only Chinese-name field is internal and NEVER RENDERED.\n"
    . " */\n\n";

$body = preg_replace('/[ \t]+$/m', '', var_export($data, true));
if (file_put_contents($outPath, $header . 'return ' . $body . ";\n") === false) {
    fwrite(STDERR, "Could not write {$outPath}\n");
    exit(1);
}

fwrite(STDOUT, "Wrote {$outPath}\n");
fwrite(STDOUT, 'cards=' . count($cards) . ' majors=' . count($majors) . ' minors=' . count($minors) . "\n");
