<?php
/**
 * Luná content/service wrapper.
 *
 * Content lives in inc/luna-content-data.php (generated from the approved
 * luna-content-upgrade-v1.md). This file only exposes it to PHP/JSON consumers.
 */

function allscented_luna_content() {
    static $data = null;
    if ($data === null) {
        $data = require __DIR__ . '/luna-content-data.php';
    }
    return $data;
}

function allscented_luna_public_config() {
    $data = allscented_luna_content();
    return array(
        'rounds' => isset($data['rounds']) ? $data['rounds'] : array(),
        'products' => isset($data['products']) ? $data['products'] : array(),
        'closing_suffix' => isset($data['closing_suffix']) ? $data['closing_suffix'] : '',
        'crisis_copy' => isset($data['crisis_copy']) ? $data['crisis_copy'] : '',
        'crisis_keywords' => function_exists('allscented_ai_crisis_keywords') ? allscented_ai_crisis_keywords() : array(),
    );
}
