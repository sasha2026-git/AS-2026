<?php
/**
 * Build inc/luna-content-data.php from the repo-local English Luná content JSON.
 *
 * Usage:
 *   php tools/build-luna-content.php [--json=content/luna-content-en.json] [--out=inc/luna-content-data.php]
 *
 * The generated file is self-contained so the theme does not depend on the
 * external knowledge-base directory at runtime.
 */

declare(strict_types=1);

$root = dirname(__DIR__);
$opts = getopt('', array('json::', 'out::'));
$jsonPath = $opts['json'] ?? ($root . '/content/luna-content-en.json');
$outPath = $opts['out'] ?? ($root . '/inc/luna-content-data.php');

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

$scanCjk = static function ($value, string $path) use (&$scanCjk, $hasCjk, $fail): void {
    if (is_string($value)) {
        if ($hasCjk($value)) {
            $fail("CJK found in {$path}: " . mb_substr($value, 0, 60, 'UTF-8'));
        }
        return;
    }
    if (!is_array($value)) {
        return;
    }
    foreach ($value as $key => $item) {
        $scanCjk($item, $path . '[' . $key . ']');
    }
};
$scanCjk($source, 'luna-content');

$requireString = static function ($value, string $label) use ($fail): string {
    if (!is_string($value) || trim($value) === '') {
        $fail("Empty required string: {$label}");
    }
    return trim($value);
};

$roundsRaw = $source['rounds'] ?? array();
$expectedOptions = array(1 => 6, 2 => 6, 3 => 7, 4 => 6, 5 => 6);
if (!is_array($roundsRaw) || count($roundsRaw) !== 5) {
    $fail('Expected 5 Luná rounds, found ' . (is_array($roundsRaw) ? count($roundsRaw) : 0));
}

$rounds = array();
foreach ($expectedOptions as $roundNumber => $expected) {
    $optionsRaw = $roundsRaw[$roundNumber] ?? $roundsRaw[(string) $roundNumber] ?? null;
    if (!is_array($optionsRaw)) {
        $fail("Missing round {$roundNumber}");
    }
    if (count($optionsRaw) !== $expected) {
        $fail("Round {$roundNumber}: expected {$expected} options, found " . count($optionsRaw));
    }
    $rounds[$roundNumber] = array();
    foreach ($optionsRaw as $key => $option) {
        if (!is_array($option)) {
            $fail("Round {$roundNumber} option {$key} must be an object");
        }
        $key = strtolower(trim((string) $key));
        if ($key === '') {
            $fail("Round {$roundNumber} has an empty option key");
        }
        $rounds[$roundNumber][$key] = array(
            'label' => $requireString($option['label'] ?? '', "rounds[{$roundNumber}][{$key}].label"),
            'catch' => $requireString($option['catch'] ?? '', "rounds[{$roundNumber}][{$key}].catch"),
            'knowledge' => $requireString($option['knowledge'] ?? '', "rounds[{$roundNumber}][{$key}].knowledge"),
        );
    }
}

$productsRaw = $source['products'] ?? array();
if (!is_array($productsRaw) || count($productsRaw) !== 7) {
    $fail('Expected 7 products, found ' . (is_array($productsRaw) ? count($productsRaw) : 0));
}
$products = array();
foreach ($productsRaw as $slug => $product) {
    if (!is_array($product)) {
        $fail("Product {$slug} must be an object");
    }
    $slug = strtolower(trim((string) $slug));
    if ($slug === '') {
        $fail('Product with empty slug');
    }
    $products[$slug] = array(
        'name' => $requireString($product['name'] ?? '', "products[{$slug}].name"),
        'price' => $requireString($product['price'] ?? '', "products[{$slug}].price"),
        'mechanism' => $requireString($product['mechanism'] ?? '', "products[{$slug}].mechanism"),
        'match' => $requireString($product['match'] ?? '', "products[{$slug}].match"),
        'ritual' => $requireString($product['ritual'] ?? '', "products[{$slug}].ritual"),
        'family' => $requireString($product['family'] ?? '', "products[{$slug}].family"),
        'notes' => $requireString($product['notes'] ?? '', "products[{$slug}].notes"),
    );
}

$closingSuffix = $requireString($source['closing_suffix'] ?? '', 'closing_suffix');
$crisisCopy = $requireString($source['crisis_copy'] ?? '', 'crisis_copy');
$summaryRule = $requireString($source['summary_rule'] ?? '', 'summary_rule');
$whyRule = $requireString($source['why_rule'] ?? '', 'why_rule');
if (strpos($crisisCopy, '400-161-9995') === false || strpos($crisisCopy, '988') === false) {
    $fail('crisis_copy must include both regional helplines (400-161-9995 and 988)');
}

$version = (string) ($source['meta']['version'] ?? 'unknown');
$command = 'php tools/build-luna-content.php --json=' . ltrim(str_replace($root . '/', '', $jsonPath), '/');

$data = array(
    'meta' => array_merge($source['meta'] ?? array(), array(
        'compiled_at' => gmdate('c'),
        'compiled_from' => array(
            'json' => ltrim(str_replace($root . '/', '', $jsonPath), '/'),
        ),
        'command' => $command,
        'round_count' => count($rounds),
        'option_count' => array_sum(array_map('count', $rounds)),
        'product_count' => count($products),
    )),
    'rounds' => $rounds,
    'products' => $products,
    'closing_suffix' => $closingSuffix,
    'crisis_copy' => $crisisCopy,
    'summary_rule' => $summaryRule,
    'why_rule' => $whyRule,
);

$header = "<?php\n"
    . "/**\n"
    . " * Luná content v{$version} — generated by tools/build-luna-content.php.\n"
    . " * Source: " . ltrim(str_replace($root . '/', '', $jsonPath), '/') . "\n"
    . " * Version: {$version}\n"
    . " * Command: {$command}\n"
    . " * User-facing strings are English. Do not hand-edit; regenerate from the JSON source.\n"
    . " */\n\n";

$body = preg_replace('/[ \t]+$/m', '', var_export($data, true));
if (file_put_contents($outPath, $header . 'return ' . $body . ";\n") === false) {
    fwrite(STDERR, "Could not write {$outPath}\n");
    exit(1);
}

fwrite(STDOUT, "Wrote {$outPath}\n");
fwrite(STDOUT, 'rounds=' . count($rounds) . ' options=' . array_sum(array_map('count', $rounds)) . ' products=' . count($products) . "\n");
