<?php
/**
 * Server-side Major Arcana draw for Echo.
 *
 * Card meanings live in data/tarot-major.json. The model never chooses a card:
 * the session endpoint draws one, the signed token carries its id, and chat
 * turns resolve that same id again.
 */

if (!defined('ABSPATH')) {
    exit;
}

final class AllScented_AI_Tarot {

    const COUNT = 22;

    /** @var array<int, array<string, mixed>>|null */
    private static $cards = null;

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function all(): array {
        if (self::$cards !== null) {
            return self::$cards;
        }

        $path = __DIR__ . '/data/tarot-major.json';
        if (!is_readable($path)) {
            self::$cards = array();
            return self::$cards;
        }

        $raw = file_get_contents($path);
        if (!is_string($raw) || $raw === '') {
            self::$cards = array();
            return self::$cards;
        }

        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            self::$cards = array();
            return self::$cards;
        }

        $cards = array();
        foreach ($decoded as $row) {
            if (!is_array($row)) {
                continue;
            }
            $id = isset($row['id']) ? strtolower(trim((string) $row['id'])) : '';
            $name = isset($row['name']) ? trim((string) $row['name']) : '';
            $upright = isset($row['upright']) ? trim((string) $row['upright']) : '';
            $keywords = isset($row['keywords']) && is_array($row['keywords']) ? $row['keywords'] : array();
            if (!preg_match('/^m(0[0-9]|1[0-9]|2[0-1])$/', $id) || $name === '' || $upright === '' || !$keywords) {
                continue;
            }

            $clean_keywords = array();
            foreach ($keywords as $keyword) {
                $keyword = trim((string) $keyword);
                if ($keyword !== '') {
                    $clean_keywords[] = $keyword;
                }
            }
            if (!$clean_keywords) {
                continue;
            }

            $cards[] = array(
                'id'           => $id,
                'name'         => $name,
                'keywords'     => $clean_keywords,
                'upright'      => $upright,
                'scent_family' => isset($row['scent_family']) ? trim((string) $row['scent_family']) : '',
                'scent_hint'   => isset($row['scent_hint']) ? trim((string) $row['scent_hint']) : '',
            );
        }

        self::$cards = $cards;
        return self::$cards;
    }

    /**
     * Draw one card uniformly from the 22 Major Arcana.
     *
     * @return array<string, mixed>
     */
    public static function draw(): array {
        $cards = self::all();
        if (!$cards) {
            return array();
        }
        $index = random_int(0, count($cards) - 1);
        return $cards[$index];
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function find(string $id): ?array {
        $id = strtolower(trim($id));
        if ($id === '') {
            return null;
        }
        foreach (self::all() as $card) {
            if ((string) $card['id'] === $id) {
                return $card;
            }
        }
        return null;
    }

    /**
     * Browser-safe card payload. The image is always a local theme asset.
     *
     * @param array<string, mixed> $card
     * @return array<string, mixed>
     */
    public static function public_payload(array $card): array {
        $id = isset($card['id']) ? (string) $card['id'] : '';
        $image = '';
        if ($id !== '' && function_exists('get_stylesheet_directory_uri')) {
            $image = get_stylesheet_directory_uri() . '/assets/tarot/' . $id . '.webp';
            if (function_exists('esc_url_raw')) {
                $image = esc_url_raw($image);
            }
        }

        return array(
            'id'           => $id,
            'name'         => isset($card['name']) ? (string) $card['name'] : '',
            'image'        => $image,
            'keywords'     => isset($card['keywords']) ? array_values(array_map('strval', (array) $card['keywords'])) : array(),
            'upright'      => isset($card['upright']) ? (string) $card['upright'] : '',
            'scent_family' => isset($card['scent_family']) ? (string) $card['scent_family'] : '',
            'scent_hint'   => isset($card['scent_hint']) ? (string) $card['scent_hint'] : '',
        );
    }

    /**
     * System-context line for the model. Card text comes only from the JSON.
     *
     * @param array<string, mixed> $card
     */
    public static function context_block(array $card): string {
        $keywords = isset($card['keywords']) ? implode(', ', array_map('strval', (array) $card['keywords'])) : '';
        return sprintf(
            "DRAWN_CARD: %s (%s) — keywords: %s\nUPRIGHT: %s\nSCENT_FAMILY: %s\nSCENT_HINT: %s\nCARD_ID: %s",
            (string) ($card['name'] ?? ''),
            (string) ($card['id'] ?? ''),
            $keywords,
            (string) ($card['upright'] ?? ''),
            (string) ($card['scent_family'] ?? ''),
            (string) ($card['scent_hint'] ?? ''),
            (string) ($card['id'] ?? '')
        );
    }
}
