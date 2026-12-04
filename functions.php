<?php
// 防御 WooCommerce 后台设置页 PHP memory_limit 过低导致的 Fatal error
if (function_exists('ini_set')) { @ini_set('memory_limit', '512M'); }

// AI digital-human content/services. Content lives in inc/*-data.php so Ava can
// iterate copy without touching template code.
require_once __DIR__ . '/inc/ai-safety.php';
require_once __DIR__ . '/inc/luna-service.php';
require_once __DIR__ . '/inc/echo-reading-service.php';
require_once __DIR__ . '/inc/echo-ajax.php';

/**
 * Allscented Child Theme Functions
 * Parent: Hello Elementor
 * Brand: Allscented — AI-Powered Fragrance
 * Design: Digital Romanticism
 */

// ============================================
// GitHub Auto-Updater (Plugin Update Checker)
// Push to GitHub → tag → Release → WP 后台一键更新
// ============================================
require_once __DIR__ . '/lib/plugin-update-checker/plugin-update-checker.php';
use YahnisElsts\PluginUpdateChecker\v5\PucFactory;

$allscented_update_checker = PucFactory::buildUpdateChecker(
    'https://github.com/sasha2026-git/AS-2026/',
    get_stylesheet_directory() . '/style.css',
    'allscented'
);

// PUC v5p7 defaults releaseAssetsEnabled to false, which makes the updater
// download the GitHub zipball. That zipball extracts to a versioned folder and
// breaks in-place theme updates. Prefer the tagged Release asset when present.
// Guarded for older/newer PUC versions so a signature change cannot white-screen.
try {
    if (method_exists($allscented_update_checker, 'getVcsApi')) {
        $allscented_vcs = $allscented_update_checker->getVcsApi();
        if ($allscented_vcs && method_exists($allscented_vcs, 'enableReleaseAssets')) {
            $allscented_vcs->enableReleaseAssets();
        }
    }
} catch (\Throwable $allscented_puc_error) {
    // Fail open: the updater still loads without release-asset support.
}

// ============================================
// AI Advisor stack (server-side only)
// ============================================
if (!defined('ALLSCENTED_AI_VERSION')) {
    define('ALLSCENTED_AI_VERSION', '1.16.0');
}
require_once __DIR__ . '/inc/as-ai/bootstrap.php';

// ============================================
// Enqueue Styles
// ============================================
function allscented_enqueue_styles() {
    // Parent style
    wp_enqueue_style(
        'hello-elementor',
        get_template_directory_uri() . '/style.css'
    );

    // Child theme style (all CSS in one file)
    wp_enqueue_style(
        'allscented-child',
        get_stylesheet_uri(),
        array('hello-elementor'),
        wp_get_theme()->get('Version')
    );

    // Local fonts
    wp_enqueue_style(
        'allscented-fonts',
        get_stylesheet_directory_uri() . '/assets/css/fonts.css',
        array('allscented-child'),
        wp_get_theme()->get('Version')
    );
}
add_action('wp_enqueue_scripts', 'allscented_enqueue_styles');
// ============================================
// Enqueue Scripts
// ============================================
function allscented_enqueue_scripts() {
    wp_enqueue_script(
        'allscented-js',
        get_stylesheet_directory_uri() . '/assets/js/allscented.js',
        array(),
        wp_get_theme()->get('Version'),
        true
    );

    // Public AJAX config for the Echo ritual (available to guests too).
    wp_localize_script('allscented-js', 'allscented_public', array(
        'ajax_url' => admin_url('admin-ajax.php'),
        'nonce'    => wp_create_nonce('allscented_ai_nonce'),
    ));

    // Enqueue media library + localize AJAX data for cover editing
    if (current_user_can('edit_posts')) {
        wp_enqueue_media();
        wp_localize_script('allscented-js', 'allscented_ajax', array(
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce'    => wp_create_nonce('allscented_cover_nonce'),
            'strings'  => array(
                'select_cover' => __('Select Cover Image', 'allscented'),
                'use_image'    => __('Use as Cover', 'allscented'),
            ),
        ));
    }
}
add_action('wp_enqueue_scripts', 'allscented_enqueue_scripts');


// ============================================
// ACF Field Helpers (text + image, with fallback defaults)
// Safe when ACF plugin is missing or field is empty
// ============================================
function allscented_field($name, $default = '', $post_id = false) {
    if (function_exists('get_field')) {
        $val = get_field($name, $post_id);
        if ($val !== null && $val !== '' && $val !== false) {
            return $val;
        }
    }
    return $default;
}

function allscented_image_url($name, $default = '', $post_id = false) {
    if (function_exists('get_field')) {
        $val = get_field($name, $post_id);
        if (!empty($val)) {
            if (is_array($val) && !empty($val['url'])) {
                return $val['url'];
            }
            if (is_numeric($val)) {
                $src = wp_get_attachment_image_url((int) $val, 'full');
                if ($src) {
                    return $src;
                }
            }
            if (is_string($val) && filter_var($val, FILTER_VALIDATE_URL)) {
                return $val;
            }
        }
    }
    return $default;
}

function allscented_group_field($group, $sub, $default = '', $post_id = false) {
    if (function_exists('get_field')) {
        $val = get_field($group, $post_id);
        if (is_array($val) && isset($val[$sub]) && $val[$sub] !== '' && $val[$sub] !== null && $val[$sub] !== false) {
            return $val[$sub];
        }
    }
    return $default;
}



function allscented_acf_media_url($value, $default = '') {
    if (is_array($value)) {
        return isset($value['url']) && $value['url'] !== '' ? $value['url'] : $default;
    }
    if (is_numeric($value)) {
        $url = wp_get_attachment_image_url((int) $value, 'large');
        return $url ? $url : $default;
    }
    if (is_string($value) && filter_var($value, FILTER_VALIDATE_URL)) {
        return $value;
    }
    return $default;
}


// Remove Hello Elementor header/footer so we use custom ones
add_action('after_setup_theme', function() {
    add_theme_support('hello-elementor-header-footer');
});

// ============================================
// Theme Support
// ============================================
add_action('after_setup_theme', function() {
    // WooCommerce support
    add_theme_support('woocommerce');
    add_theme_support('wc-product-gallery-zoom');
    add_theme_support('wc-product-gallery-lightbox');
    add_theme_support('wc-product-gallery-slider');

    // Post thumbnails
    add_theme_support('post-thumbnails');

    // Title tag
    add_theme_support('title-tag');

    // Custom logo
    add_theme_support('custom-logo');

    // Register nav menu
    register_nav_menus(array(
        'primary' => __('Primary Menu', 'allscented'),
        'footer_explore' => __('Footer Explore', 'allscented'),
        'footer_legal'   => __('Footer Legal', 'allscented'),
    ));
});

// ============================================
// WooCommerce: 6 products per page + pagination
// ============================================
add_filter('loop_shop_per_page', function($cols) {
    return 6;
}, 20);

// Remove default WooCommerce wrappers and replace with ours
remove_action('woocommerce_before_main_content', 'woocommerce_output_content_wrapper', 10);
remove_action('woocommerce_after_main_content', 'woocommerce_output_content_wrapper_end', 10);
remove_action('woocommerce_after_single_product_summary', 'woocommerce_output_related_products', 20);

add_action('woocommerce_before_main_content', function() {
    echo '<section class="px-margin-desktop container-max">';
});

add_action('woocommerce_after_main_content', function() {
    echo '</section>';
});

// Customize WooCommerce pagination to match design
add_filter('woocommerce_pagination_args', function($args) {
    $args['prev_text'] = '← Prev';
    $args['next_text'] = 'Next →';
    $args['end_size'] = 1;
    $args['mid_size'] = 1;
    return $args;
});

// ============================================
// Product description cleanup (Shopify -> clean HTML)
// ============================================
/**
 * 清洗 Shopify 导入的产品长描述：去掉 Polaris/div 残留、展示性属性与多余 br，
 * 仅保留 p/img/strong/em/ul/li，并给商品图统一 product-detail-img class。
 * 优先使用 DOMDocument；当前环境没有 DOM 扩展时自动走正则兜底。
 */
function allscented_clean_product_description($content = '') {
    if (!is_string($content)) {
        return '';
    }

    ob_start();
    echo $content;
    $html = ob_get_clean();

    if (trim($html) === '') {
        return '';
    }

    $html = allscented_clean_product_description_prepare($html);

    if (class_exists('DOMDocument')) {
        return allscented_clean_product_description_with_dom($html);
    }

    return allscented_clean_product_description_with_regex($html);
}

function allscented_clean_product_description_prepare($html) {
    $html = preg_replace('~<!--.*?-->~s', '', $html);
    $html = preg_replace('~<script\b[^>]*>.*?</script>~is', '', $html);
    $html = preg_replace('~<style\b[^>]*>.*?</style>~is', '', $html);

    $html = preg_replace('~(?:<br\b[^>]*>\s*){2,}~i', '<br>', $html);
    $html = preg_replace('~<br\b[^>]*>\s*(?=</(?:p|li|div|span|strong|em)>)~i', '', $html);

    return $html;
}

function allscented_clean_product_description_is_empty($html) {
    if (strpos($html, '<img') !== false) {
        return false;
    }

    $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    return trim(preg_replace('/\s/u', '', $text)) === '';
}

function allscented_clean_product_description_attr($value) {
    return htmlspecialchars(html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8'), ENT_QUOTES, 'UTF-8');
}

function allscented_clean_product_description_with_dom($html) {
    $dom = new DOMDocument();
    $previous = libxml_use_internal_errors(true);
    $dom->loadHTML('<meta charset="utf-8">' . $html);
    libxml_clear_errors();
    libxml_use_internal_errors($previous);

    $body = $dom->getElementsByTagName('body')->item(0);
    if (!$body) {
        return '';
    }

    $output = '';
    foreach ($body->childNodes as $child) {
        $output .= allscented_clean_product_description_dom_node($child);
    }

    return trim($output);
}

function allscented_clean_product_description_dom_node($node) {
    $output = '';

    foreach ($node->childNodes as $child) {
        if ($child->nodeType === XML_TEXT_NODE) {
            $text = trim($child->nodeValue);
            if ($text !== '') {
                $output .= $text;
            }
            continue;
        }

        if ($child->nodeType !== XML_ELEMENT_NODE) {
            continue;
        }

        $tag = strtolower($child->nodeName);

        if (in_array($tag, array('script', 'style', 'iframe', 'object', 'embed', 'svg'), true)) {
            continue;
        }

        if ($tag === 'br') {
            continue;
        }

        $inner = allscented_clean_product_description_dom_node($child);

        if ($tag === 'img') {
            $src = trim($child->getAttribute('src'));
            $alt = trim($child->getAttribute('alt'));
            if ($src === '') {
                continue;
            }
            $output .= '<img class="product-detail-img" src="' . allscented_clean_product_description_attr($src) . '" alt="' . allscented_clean_product_description_attr($alt) . '">';
            continue;
        }

        if (in_array($tag, array('p', 'strong', 'em', 'ul', 'li'), true)) {
            if (!allscented_clean_product_description_is_empty($inner)) {
                $output .= '<' . $tag . '>' . $inner . '</' . $tag . '>';
            }
            continue;
        }

        $output .= $inner;
    }

    return $output;
}

function allscented_clean_product_description_with_regex($html) {
    $html = preg_replace_callback('~<(/?)(p|img|strong|em|ul|li)\b([^>]*)>~i', function($match) {
        $closing = $match[1] === '/';
        $tag = strtolower($match[2]);

        if ($closing || $tag !== 'img') {
            return '<' . $match[1] . $tag . '>';
        }

        $src = '';
        if (preg_match('~\bsrc\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>]+))~i', $match[3], $src_match)) {
            if (isset($src_match[1]) && $src_match[1] !== '') {
                $src = $src_match[1];
            } elseif (isset($src_match[2]) && $src_match[2] !== '') {
                $src = $src_match[2];
            } elseif (isset($src_match[3]) && $src_match[3] !== '') {
                $src = $src_match[3];
            }
        }

        $alt = '';
        if (preg_match('~\balt\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>]+))~i', $match[3], $alt_match)) {
            if (isset($alt_match[1]) && $alt_match[1] !== '') {
                $alt = $alt_match[1];
            } elseif (isset($alt_match[2]) && $alt_match[2] !== '') {
                $alt = $alt_match[2];
            } elseif (isset($alt_match[3]) && $alt_match[3] !== '') {
                $alt = $alt_match[3];
            }
        }

        if ($src === '') {
            return '';
        }

        return '<img class="product-detail-img" src="' . allscented_clean_product_description_attr($src) . '" alt="' . allscented_clean_product_description_attr($alt) . '">';
    }, $html);

    $html = preg_replace_callback('~<(p|li)\b[^>]*>([\s\S]*?)</\1>~i', function($match) {
        $tag = strtolower($match[1]);
        $parts = preg_split('~<br\b[^>]*>~i', $match[2]);
        $parts = array_map(function($part) {
            return trim($part);
        }, $parts);
        $parts = array_values(array_filter($parts, function($part) {
            return !allscented_clean_product_description_is_empty($part);
        }));

        if (!$parts) {
            return '';
        }

        return '<' . $tag . '>' . implode('</' . $tag . '><' . $tag . '>', $parts) . '</' . $tag . '>';
    }, $html);

    $html = preg_replace_callback('~</?([a-zA-Z][a-zA-Z0-9]*)\b[^>]*>~', function($match) {
        $tag = strtolower($match[1]);
        if (in_array($tag, array('p', 'img', 'strong', 'em', 'ul', 'li'), true)) {
            return $match[0];
        }
        return '';
    }, $html);

    for ($i = 0; $i < 10; $i++) {
        $before = $html;
        $html = preg_replace_callback('~<(p|strong|em|ul|li)\b[^>]*>([\s\S]*?)</\1>~i', function($match) {
            return allscented_clean_product_description_is_empty($match[2]) ? '' : $match[0];
        }, $html);
        if ($before === $html) {
            break;
        }
    }

    return trim($html);
}

// ============================================
// ACF Field Registration (ACF Free compatible)
// ============================================
/**
 * Allscented — ACF Field Groups (ACF Free compatible: text/textarea/image/group/select/tab only)
 * Registered via PHP so fields appear automatically after theme activation.
 * No repeater fields (requires ACF Pro) — each product is a fixed group.
 */
if (function_exists('acf_add_local_field_group')) {

    acf_add_local_field_group(array(
        'key' => 'group_allscented_home',
        'title' => '🏠 Home content (AllScented Home)',
        'fields' => array(
            array(
                'key' => 'tab_hero',
                'label' => 'Hero',
                'type' => 'tab',
            ),
            array(
                'key' => 'field_h_hero_badge',
                'label' => 'Hero eyebrow',
                'name' => 'allscented_home_hero_badge',
                'type' => 'text',
                'default_value' => 'ALLSCENTED · SENSORY INTELLIGENCE',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'field_h_hero_title',
                'label' => 'Hero heading',
                'name' => 'allscented_home_hero_title',
                'type' => 'text',
                'default_value' => 'Where Memory Becomes Scent',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'field_h_hero_subtitle',
                'label' => 'Hero subheading',
                'name' => 'allscented_home_hero_subtitle',
                'type' => 'textarea',
                'default_value' => 'AI-powered fragrance synthesis from your most intimate narratives',
                'rows' => 2,
                'new_lines' => 'br',
                'wrapper' => array('width' => 100),
            ),
            array(
                'key' => 'field_h_hero_cta',
                'label' => 'Hero button text',
                'name' => 'allscented_home_hero_cta',
                'type' => 'text',
                'default_value' => 'BEGIN YOUR AI SYNTHESIS',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'field_h_hero_image',
                'label' => 'Hero background image',
                'name' => 'allscented_home_hero_image',
                'type' => 'image',
                'return_format' => 'array',
                'preview_size' => 'medium',
                'instructions' => 'Upload an image or paste an image URL (the preview updates automatically).',
                'default_value' => '50',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'tab_ai_advisor_cards',
                'label' => 'AI advisor cards',
                'type' => 'tab',
            ),
            array(
                'key' => 'field_h_g1_group',
                'label' => 'Advisor 1 · Luná (The Healer)',
                'name' => 'allscented_home_g1',
                'type' => 'group',
                'layout' => 'block',
                'sub_fields' => array(
                    array(
                        'key' => 'field_h_g1_icon',
                        'label' => 'Icon (icon name, default spa)',
                        'name' => 'icon',
                        'type' => 'text',
                        'default_value' => 'spa',
                        'wrapper' => array('width' => 50),
                    ),
                    array(
                        'key' => 'field_h_g1_avatar',
                        'label' => 'Avatar image (optional; replaces the icon when uploaded)',
                        'name' => 'avatar',
                        'type' => 'image',
                        'return_format' => 'url',
                        'preview_size' => 'medium',
                        'instructions' => 'Upload a digital-human avatar image; leave empty to show the default icon.',
                        'wrapper' => array('width' => 50),
                    ),
                    array(
                        'key' => 'field_h_g1_label',
                        'label' => 'Eyebrow',
                        'name' => 'label',
                        'type' => 'text',
                        'default_value' => 'AI SCENT THERAPIST · LUNÁ',
                        'wrapper' => array('width' => 100),
                    ),
                    array(
                        'key' => 'field_h_g1_name',
                        'label' => 'Name',
                        'name' => 'name',
                        'type' => 'text',
                        'default_value' => 'The Healer',
                        'wrapper' => array('width' => 50),
                    ),
                    array(
                        'key' => 'field_h_g1_desc',
                        'label' => 'Description',
                        'name' => 'desc',
                        'type' => 'textarea',
                        'default_value' => 'Tell me how you feel today. I listen, I understand — and I find a fragrance that speaks to your heart.',
                        'rows' => 3,
                        'new_lines' => 'br',
                        'wrapper' => array('width' => 50),
                    ),
                    array(
                        'key' => 'field_h_g1_tag1',
                        'label' => 'Label 1',
                        'name' => 'tag1',
                        'type' => 'text',
                        'default_value' => 'EMOTIONAL',
                        'wrapper' => array('width' => 25),
                    ),
                    array(
                        'key' => 'field_h_g1_tag2',
                        'label' => 'Label 2',
                        'name' => 'tag2',
                        'type' => 'text',
                        'default_value' => 'THERAPEUTIC',
                        'wrapper' => array('width' => 25),
                    ),
                    array(
                        'key' => 'field_h_g1_cta',
                        'label' => 'Button text',
                        'name' => 'cta',
                        'type' => 'text',
                        'default_value' => 'Start consultation',
                        'wrapper' => array('width' => 50),
                    ),
                    array(
                        'key' => 'field_h_g1_link',
                        'label' => 'Home guide card link',
                        'name' => 'link',
                        'type' => 'url',
                        'return_format' => 'url',
                        'default_value' => '',
                        'instructions' => 'Leave empty to open AI Synthesis with this advisor preselected; enter a full URL to use it directly.',
                        'wrapper' => array('width' => 100),
                    ),
                ),
            ),
            array(
                'key' => 'field_h_g2_group',
                'label' => 'Advisor 2 · Echo (The Mystic)',
                'name' => 'allscented_home_g2',
                'type' => 'group',
                'layout' => 'block',
                'sub_fields' => array(
                    array(
                        'key' => 'field_h_g2_icon',
                        'label' => 'Icon (icon name, default auto_awesome)',
                        'name' => 'icon',
                        'type' => 'text',
                        'default_value' => 'auto_awesome',
                        'wrapper' => array('width' => 50),
                    ),
                    array(
                        'key' => 'field_h_g2_avatar',
                        'label' => 'Avatar image (optional; replaces the icon when uploaded)',
                        'name' => 'avatar',
                        'type' => 'image',
                        'return_format' => 'url',
                        'preview_size' => 'medium',
                        'instructions' => 'Upload a digital-human avatar image; leave empty to show the default icon.',
                        'wrapper' => array('width' => 50),
                    ),
                    array(
                        'key' => 'field_h_g2_label',
                        'label' => 'Eyebrow',
                        'name' => 'label',
                        'type' => 'text',
                        'default_value' => 'AI SCENT FORTUNE TELLER · ECHO',
                        'wrapper' => array('width' => 100),
                    ),
                    array(
                        'key' => 'field_h_g2_name',
                        'label' => 'Name',
                        'name' => 'name',
                        'type' => 'text',
                        'default_value' => 'The Mystic',
                        'wrapper' => array('width' => 50),
                    ),
                    array(
                        'key' => 'field_h_g2_desc',
                        'label' => 'Description',
                        'name' => 'desc',
                        'type' => 'textarea',
                        'default_value' => 'Curious what the universe has in store for you? Let the stars guide your scent — for fun, for hope, for destiny.',
                        'rows' => 3,
                        'new_lines' => 'br',
                        'wrapper' => array('width' => 50),
                    ),
                    array(
                        'key' => 'field_h_g2_tag1',
                        'label' => 'Label 1',
                        'name' => 'tag1',
                        'type' => 'text',
                        'default_value' => 'DIVINATION',
                        'wrapper' => array('width' => 25),
                    ),
                    array(
                        'key' => 'field_h_g2_tag2',
                        'label' => 'Label 2',
                        'name' => 'tag2',
                        'type' => 'text',
                        'default_value' => 'RITUAL',
                        'wrapper' => array('width' => 25),
                    ),
                    array(
                        'key' => 'field_h_g2_cta',
                        'label' => 'Button text',
                        'name' => 'cta',
                        'type' => 'text',
                        'default_value' => 'Cast your fortune',
                        'wrapper' => array('width' => 50),
                    ),
                    array(
                        'key' => 'field_h_g2_link',
                        'label' => 'Home guide card link',
                        'name' => 'link',
                        'type' => 'url',
                        'return_format' => 'url',
                        'default_value' => '',
                        'instructions' => 'Leave empty to open AI Synthesis with this advisor preselected; enter a full URL to use it directly.',
                        'wrapper' => array('width' => 100),
                    ),
                ),
            ),
            array(
                'key' => 'field_h_g3_group',
                'label' => 'Advisor 3 · Sage (The Strategist)',
                'name' => 'allscented_home_g3',
                'type' => 'group',
                'layout' => 'block',
                'sub_fields' => array(
                    array(
                        'key' => 'field_h_g3_icon',
                        'label' => 'Icon (icon name, default business_center)',
                        'name' => 'icon',
                        'type' => 'text',
                        'default_value' => 'business_center',
                        'wrapper' => array('width' => 50),
                    ),
                    array(
                        'key' => 'field_h_g3_avatar',
                        'label' => 'Avatar image (optional; replaces the icon when uploaded)',
                        'name' => 'avatar',
                        'type' => 'image',
                        'return_format' => 'url',
                        'preview_size' => 'medium',
                        'instructions' => 'Upload a digital-human avatar image; leave empty to show the default icon.',
                        'wrapper' => array('width' => 50),
                    ),
                    array(
                        'key' => 'field_h_g3_label',
                        'label' => 'Eyebrow',
                        'name' => 'label',
                        'type' => 'text',
                        'default_value' => 'SCENT MEMORY CONSULTANT · SAGE',
                        'wrapper' => array('width' => 100),
                    ),
                    array(
                        'key' => 'field_h_g3_name',
                        'label' => 'Name',
                        'name' => 'name',
                        'type' => 'text',
                        'default_value' => 'The Strategist',
                        'wrapper' => array('width' => 50),
                    ),
                    array(
                        'key' => 'field_h_g3_desc',
                        'label' => 'Description',
                        'name' => 'desc',
                        'type' => 'textarea',
                        'default_value' => 'For hotels, boutiques, and brands. I design a scent strategy that becomes part of your identity and drives results.',
                        'rows' => 3,
                        'new_lines' => 'br',
                        'wrapper' => array('width' => 50),
                    ),
                    array(
                        'key' => 'field_h_g3_tag1',
                        'label' => 'Label 1',
                        'name' => 'tag1',
                        'type' => 'text',
                        'default_value' => 'COMMERCIAL',
                        'wrapper' => array('width' => 25),
                    ),
                    array(
                        'key' => 'field_h_g3_tag2',
                        'label' => 'Label 2',
                        'name' => 'tag2',
                        'type' => 'text',
                        'default_value' => 'BRANDING',
                        'wrapper' => array('width' => 25),
                    ),
                    array(
                        'key' => 'field_h_g3_cta',
                        'label' => 'Button text',
                        'name' => 'cta',
                        'type' => 'text',
                        'default_value' => 'Request consultation',
                        'wrapper' => array('width' => 50),
                    ),
                    array(
                        'key' => 'field_h_g3_link',
                        'label' => 'Home guide card link',
                        'name' => 'link',
                        'type' => 'url',
                        'return_format' => 'url',
                        'default_value' => '',
                        'instructions' => 'Leave empty to open AI Synthesis with this advisor preselected; enter a full URL to use it directly.',
                        'wrapper' => array('width' => 100),
                    ),
                ),
            ),
            array(
                'key' => 'tab_the_archive_section',
                'label' => 'THE ARCHIVE section',
                'type' => 'tab',
            ),
            array(
                'key' => 'field_h_arc_eyebrow',
                'label' => 'ARCHIVE eyebrow',
                'name' => 'allscented_home_arc_eyebrow',
                'type' => 'text',
                'default_value' => 'THE ARCHIVE',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'field_h_arc_title',
                'label' => 'ARCHIVE heading',
                'name' => 'allscented_home_arc_title',
                'type' => 'text',
                'default_value' => 'Curated Synthetics',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'field_h_arc_btn',
                'label' => 'ARCHIVE button text',
                'name' => 'allscented_home_arc_btn',
                'type' => 'text',
                'default_value' => 'Explore More',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'field_h_arc1_img',
                'label' => 'Card 1 image',
                'name' => 'allscented_home_arc1_img',
                'type' => 'image',
                'return_format' => 'array',
                'preview_size' => 'medium',
                'instructions' => 'Upload an image or paste an image URL (the preview updates automatically).',
                'default_value' => '50',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'field_h_arc1_tag',
                'label' => 'Card 1 label',
                'name' => 'allscented_home_arc1_tag',
                'type' => 'text',
                'default_value' => 'FOR PERSONAL',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'field_h_arc1_title',
                'label' => 'Card 1 title',
                'name' => 'allscented_home_arc1_title',
                'type' => 'text',
                'default_value' => 'The Intimate Narrative',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'field_h_arc1_desc',
                'label' => 'Card 1 description',
                'name' => 'allscented_home_arc1_desc',
                'type' => 'textarea',
                'default_value' => 'How AI decoded the scent of childhood nostalgia for a private collection.',
                'rows' => 2,
                'new_lines' => 'br',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'field_h_arc1_link',
                'label' => 'Card 1 link (URL)',
                'name' => 'allscented_home_arc1_link',
                'type' => 'url',
                'default_value' => '',
                'placeholder' => 'https:// or /journal/xxx article link',
                'instructions' => 'Article link opened by the card; leave empty to go to the Journal index.',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'field_h_arc2_img',
                'label' => 'Card 2 image',
                'name' => 'allscented_home_arc2_img',
                'type' => 'image',
                'return_format' => 'array',
                'preview_size' => 'medium',
                'instructions' => 'Upload an image or paste an image URL (the preview updates automatically).',
                'default_value' => '50',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'field_h_arc2_tag',
                'label' => 'Card 2 label',
                'name' => 'allscented_home_arc2_tag',
                'type' => 'text',
                'default_value' => 'FOR HOME',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'field_h_arc2_title',
                'label' => 'Card 2 title',
                'name' => 'allscented_home_arc2_title',
                'type' => 'text',
                'default_value' => 'Atmospheric Flux',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'field_h_arc2_desc',
                'label' => 'Card 2 description',
                'name' => 'allscented_home_arc2_desc',
                'type' => 'textarea',
                'default_value' => 'Scents that adapt to light cycles and biometric data.',
                'rows' => 2,
                'new_lines' => 'br',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'field_h_arc2_link',
                'label' => 'Card 2 link (URL)',
                'name' => 'allscented_home_arc2_link',
                'type' => 'url',
                'default_value' => '',
                'placeholder' => 'https:// or /journal/xxx article link',
                'instructions' => 'Article link opened by the card; leave empty to go to the Journal index.',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'field_h_arc3_img',
                'label' => 'Card 3 image',
                'name' => 'allscented_home_arc3_img',
                'type' => 'image',
                'return_format' => 'array',
                'preview_size' => 'medium',
                'instructions' => 'Upload an image or paste an image URL (the preview updates automatically).',
                'default_value' => '50',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'field_h_arc3_tag',
                'label' => 'Card 3 label',
                'name' => 'allscented_home_arc3_tag',
                'type' => 'text',
                'default_value' => 'FOR COMMERCIAL',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'field_h_arc3_title',
                'label' => 'Card 3 title',
                'name' => 'allscented_home_arc3_title',
                'type' => 'text',
                'default_value' => 'Brand Osmosis',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'field_h_arc3_desc',
                'label' => 'Card 3 description',
                'name' => 'allscented_home_arc3_desc',
                'type' => 'textarea',
                'default_value' => 'Architectural scenting for luxury retail.',
                'rows' => 2,
                'new_lines' => 'br',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'field_h_arc3_link',
                'label' => 'Card 3 link (URL)',
                'name' => 'allscented_home_arc3_link',
                'type' => 'url',
                'default_value' => '',
                'placeholder' => 'https:// or /journal/xxx article link',
                'instructions' => 'Article link opened by the card; leave empty to go to the Journal index.',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'tab_the_collection_section',
                'label' => 'THE COLLECTION section',
                'type' => 'tab',
            ),
            array(
                'key' => 'field_h_col_eyebrow',
                'label' => 'COLLECTION eyebrow',
                'name' => 'allscented_home_col_eyebrow',
                'type' => 'text',
                'default_value' => 'THE COLLECTION',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'field_h_col_title',
                'label' => 'COLLECTION heading',
                'name' => 'allscented_home_col_title',
                'type' => 'text',
                'default_value' => 'Signature Molecules',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'field_h_col_main_img',
                'label' => 'Large image',
                'name' => 'allscented_home_col_main_img',
                'type' => 'image',
                'return_format' => 'array',
                'preview_size' => 'medium',
                'instructions' => 'Upload an image or paste an image URL (the preview updates automatically).',
                'default_value' => 'https://images.unsplash.com/photo-1608571423902-eed4a5ad8108?w=800&q=80',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'field_h_col_main_label',
                'label' => 'Large image eyebrow',
                'name' => 'allscented_home_col_main_label',
                'type' => 'text',
                'default_value' => 'THE ATELIER',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'field_h_col_main_title',
                'label' => 'Large image title',
                'name' => 'allscented_home_col_main_title',
                'type' => 'text',
                'default_value' => 'AI-Designed for You',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'field_h_col_main_link',
                'label' => 'Large image link (URL)',
                'name' => 'allscented_home_col_main_link',
                'type' => 'url',
                'default_value' => '',
                'placeholder' => 'https:// or /the-atelier/',
                'instructions' => 'Link opened by the large image; leave empty to go to THE ATELIER page.',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'field_h_colp1_img',
                'label' => 'Right-side product 1 image',
                'name' => 'allscented_home_colp1_img',
                'type' => 'image',
                'return_format' => 'array',
                'preview_size' => 'medium',
                'instructions' => 'Upload an image or paste an image URL (the preview updates automatically).',
                'default_value' => '50',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'field_h_colp1_name',
                'label' => 'Right-side product 1 name',
                'name' => 'allscented_home_colp1_name',
                'type' => 'text',
                'default_value' => 'Aura No. 1',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'field_h_colp1_tag1',
                'label' => 'Product 1 label 1',
                'name' => 'allscented_home_colp1_tag1',
                'type' => 'text',
                'default_value' => 'SERENE',
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_h_colp1_tag2',
                'label' => 'Product 1 label 2',
                'name' => 'allscented_home_colp1_tag2',
                'type' => 'text',
                'default_value' => 'MORNING',
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_h_colp1_price',
                'label' => 'Product 1 price',
                'name' => 'allscented_home_colp1_price',
                'type' => 'text',
                'default_value' => '$185.00',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'field_h_colp1_link',
                'label' => 'Product 1 link (URL)',
                'name' => 'allscented_home_colp1_link',
                'type' => 'url',
                'default_value' => '',
                'placeholder' => 'https:// or /product/xxx product link',
                'instructions' => 'Product link opened by the card; leave empty to go to THE ATELIER page.',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'field_h_colp2_img',
                'label' => 'Right-side product 2 image',
                'name' => 'allscented_home_colp2_img',
                'type' => 'image',
                'return_format' => 'array',
                'preview_size' => 'medium',
                'instructions' => 'Upload an image or paste an image URL (the preview updates automatically).',
                'default_value' => '50',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'field_h_colp2_name',
                'label' => 'Right-side product 2 name',
                'name' => 'allscented_home_colp2_name',
                'type' => 'text',
                'default_value' => 'Aura No. 2',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'field_h_colp2_tag1',
                'label' => 'Product 2 label 1',
                'name' => 'allscented_home_colp2_tag1',
                'type' => 'text',
                'default_value' => 'SEDUCTIVE',
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_h_colp2_tag2',
                'label' => 'Product 2 label 2',
                'name' => 'allscented_home_colp2_tag2',
                'type' => 'text',
                'default_value' => 'TWILIGHT',
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_h_colp2_price',
                'label' => 'Product 2 price',
                'name' => 'allscented_home_colp2_price',
                'type' => 'text',
                'default_value' => '$210.00',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'field_h_colp2_link',
                'label' => 'Product 2 link (URL)',
                'name' => 'allscented_home_colp2_link',
                'type' => 'url',
                'default_value' => '',
                'placeholder' => 'https:// or /product/xxx product link',
                'instructions' => 'Product link opened by the card; leave empty to go to THE ATELIER page.',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'field_h_col_cta',
                'label' => 'COLLECTION button text',
                'name' => 'allscented_home_col_cta',
                'type' => 'text',
                'default_value' => 'SHOP THE ATELIER',
                'wrapper' => array('width' => 50),
            ),
        ),
        'location' => array(
            array(
                array(
                    'param' => 'page_type', 'operator' => '==', 'value' => 'front_page',
                ),
            ),
            array(
                array(
                    'param' => 'page', 'operator' => '==', 'value' => 'home',
                ),
            ),
            array(
                array(
                    'param' => 'page', 'operator' => '==', 'value' => 'front-page',
                ),
            ),
            array(
                array(
                    'param' => 'page_template',
                    'operator' => '==',
                    'value' => 'front-page.php',
                ),
            ),
        ),
        'menu_order' => 0,
        'position' => 'acf_after_title',
        'style' => 'default',
        'label_placement' => 'top',
        'instruction_placement' => 'label',
        'active' => true,
    ));

    acf_add_local_field_group(array(
        'key' => 'group_allscented_archive',
        'title' => '🗂️ Journal page content',
        'fields' => array(
            array(
                'key' => 'tab_archive_title_area',
                'label' => 'Page title area',
                'type' => 'tab',
            ),
            array(
                'key' => 'field_a_eyebrow',
                'label' => 'Eyebrow',
                'name' => 'allscented_archive_eyebrow',
                'type' => 'text',
                'default_value' => 'FRAGRANCE ARCHIVE',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'field_a_title',
                'label' => 'Heading',
                'name' => 'allscented_archive_title',
                'type' => 'text',
                'default_value' => 'Browse by Category',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'field_a_desc',
                'label' => 'Body copy',
                'name' => 'allscented_archive_desc',
                'type' => 'textarea',
                'default_value' => 'Explore our complete library of AI-synthesized fragrances.',
                'rows' => 2,
                'new_lines' => 'br',
                'wrapper' => array('width' => 100),
            ),
            array(
                'key' => 'tab_products_1_4',
                'label' => 'Products 1-4',
                'type' => 'tab',
            ),
            array(
                'key' => 'field_a_p1_img',
                'label' => 'Product 1 image',
                'name' => 'allscented_archive_p1_img',
                'type' => 'image',
                'return_format' => 'array',
                'preview_size' => 'medium',
                'instructions' => 'Upload an image or paste an image URL (the preview updates automatically).',
                'default_value' => '40',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'field_a_p1_name',
                'label' => 'Product 1 name',
                'name' => 'allscented_archive_p1_name',
                'type' => 'text',
                'default_value' => 'Vesper Muse',
                'wrapper' => array('width' => 60),
            ),
            array(
                'key' => 'field_a_p1_desc',
                'label' => 'Product 1 description',
                'name' => 'allscented_archive_p1_desc',
                'type' => 'textarea',
                'default_value' => 'Night-blooming jasmine, metallic aldehydes, grey amber.',
                'rows' => 2,
                'new_lines' => 'br',
                'wrapper' => array('width' => 100),
            ),
            array(
                'key' => 'field_a_p1_tag1',
                'label' => 'Product 1 label 1',
                'name' => 'allscented_archive_p1_tag1',
                'type' => 'text',
                'default_value' => 'INTIMATE',
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_a_p1_tag2',
                'label' => 'Product 1 label 2',
                'name' => 'allscented_archive_p1_tag2',
                'type' => 'text',
                'default_value' => 'EVENING',
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_a_p1_price',
                'label' => 'Product 1 price',
                'name' => 'allscented_archive_p1_price',
                'type' => 'text',
                'default_value' => '$185.00',
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_a_p1_cat',
                'label' => 'Product 1 category',
                'name' => 'allscented_archive_p1_cat',
                'type' => 'select',
                'choices' => array('personal' => 'personal', 'home' => 'home', 'commercial' => 'commercial'),
                'default_value' => 'personal',
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_a_p1_custom',
                'label' => 'Product 1 CUSTOM badge (blank = hidden)',
                'name' => 'allscented_archive_p1_custom',
                'type' => 'text',
                'default_value' => '',
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_a_p2_img',
                'label' => 'Product 2 image',
                'name' => 'allscented_archive_p2_img',
                'type' => 'image',
                'return_format' => 'array',
                'preview_size' => 'medium',
                'instructions' => 'Upload an image or paste an image URL (the preview updates automatically).',
                'default_value' => '40',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'field_a_p2_name',
                'label' => 'Product 2 name',
                'name' => 'allscented_archive_p2_name',
                'type' => 'text',
                'default_value' => 'Aura No. 1',
                'wrapper' => array('width' => 60),
            ),
            array(
                'key' => 'field_a_p2_desc',
                'label' => 'Product 2 description',
                'name' => 'allscented_archive_p2_desc',
                'type' => 'textarea',
                'default_value' => 'Ozone, white musk, sea salt. A morning walk through coastal mist.',
                'rows' => 2,
                'new_lines' => 'br',
                'wrapper' => array('width' => 100),
            ),
            array(
                'key' => 'field_a_p2_tag1',
                'label' => 'Product 2 label 1',
                'name' => 'allscented_archive_p2_tag1',
                'type' => 'text',
                'default_value' => 'SERENE',
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_a_p2_tag2',
                'label' => 'Product 2 label 2',
                'name' => 'allscented_archive_p2_tag2',
                'type' => 'text',
                'default_value' => 'MORNING',
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_a_p2_price',
                'label' => 'Product 2 price',
                'name' => 'allscented_archive_p2_price',
                'type' => 'text',
                'default_value' => '$185.00',
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_a_p2_cat',
                'label' => 'Product 2 category',
                'name' => 'allscented_archive_p2_cat',
                'type' => 'select',
                'choices' => array('personal' => 'personal', 'home' => 'home', 'commercial' => 'commercial'),
                'default_value' => 'personal',
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_a_p2_custom',
                'label' => 'Product 2 CUSTOM badge (blank = hidden)',
                'name' => 'allscented_archive_p2_custom',
                'type' => 'text',
                'default_value' => '',
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_a_p3_img',
                'label' => 'Product 3 image',
                'name' => 'allscented_archive_p3_img',
                'type' => 'image',
                'return_format' => 'array',
                'preview_size' => 'medium',
                'instructions' => 'Upload an image or paste an image URL (the preview updates automatically).',
                'default_value' => '40',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'field_a_p3_name',
                'label' => 'Product 3 name',
                'name' => 'allscented_archive_p3_name',
                'type' => 'text',
                'default_value' => 'Atmospheric Flux',
                'wrapper' => array('width' => 60),
            ),
            array(
                'key' => 'field_a_p3_desc',
                'label' => 'Product 3 description',
                'name' => 'allscented_archive_p3_desc',
                'type' => 'textarea',
                'default_value' => 'Cedarwood, amber, petrichor. Adapts to light cycles and biometric data.',
                'rows' => 2,
                'new_lines' => 'br',
                'wrapper' => array('width' => 100),
            ),
            array(
                'key' => 'field_a_p3_tag1',
                'label' => 'Product 3 label 1',
                'name' => 'allscented_archive_p3_tag1',
                'type' => 'text',
                'default_value' => 'ADAPTIVE',
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_a_p3_tag2',
                'label' => 'Product 3 label 2',
                'name' => 'allscented_archive_p3_tag2',
                'type' => 'text',
                'default_value' => 'SPACE',
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_a_p3_price',
                'label' => 'Product 3 price',
                'name' => 'allscented_archive_p3_price',
                'type' => 'text',
                'default_value' => '$240.00',
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_a_p3_cat',
                'label' => 'Product 3 category',
                'name' => 'allscented_archive_p3_cat',
                'type' => 'select',
                'choices' => array('personal' => 'personal', 'home' => 'home', 'commercial' => 'commercial'),
                'default_value' => 'home',
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_a_p3_custom',
                'label' => 'Product 3 CUSTOM badge (blank = hidden)',
                'name' => 'allscented_archive_p3_custom',
                'type' => 'text',
                'default_value' => '',
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_a_p4_img',
                'label' => 'Product 4 image',
                'name' => 'allscented_archive_p4_img',
                'type' => 'image',
                'return_format' => 'array',
                'preview_size' => 'medium',
                'instructions' => 'Upload an image or paste an image URL (the preview updates automatically).',
                'default_value' => '40',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'field_a_p4_name',
                'label' => 'Product 4 name',
                'name' => 'allscented_archive_p4_name',
                'type' => 'text',
                'default_value' => 'Brand Osmosis',
                'wrapper' => array('width' => 60),
            ),
            array(
                'key' => 'field_a_p4_desc',
                'label' => 'Product 4 description',
                'name' => 'allscented_archive_p4_desc',
                'type' => 'textarea',
                'default_value' => 'Saffron, leather, smoke. Architectural scenting for luxury retail environments.',
                'rows' => 2,
                'new_lines' => 'br',
                'wrapper' => array('width' => 100),
            ),
            array(
                'key' => 'field_a_p4_tag1',
                'label' => 'Product 4 label 1',
                'name' => 'allscented_archive_p4_tag1',
                'type' => 'text',
                'default_value' => 'LUXURY',
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_a_p4_tag2',
                'label' => 'Product 4 label 2',
                'name' => 'allscented_archive_p4_tag2',
                'type' => 'text',
                'default_value' => 'RETAIL',
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_a_p4_price',
                'label' => 'Product 4 price',
                'name' => 'allscented_archive_p4_price',
                'type' => 'text',
                'default_value' => '',
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_a_p4_cat',
                'label' => 'Product 4 category',
                'name' => 'allscented_archive_p4_cat',
                'type' => 'select',
                'choices' => array('personal' => 'personal', 'home' => 'home', 'commercial' => 'commercial'),
                'default_value' => 'commercial',
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_a_p4_custom',
                'label' => 'Product 4 CUSTOM badge (blank = hidden)',
                'name' => 'allscented_archive_p4_custom',
                'type' => 'text',
                'default_value' => 'CUSTOM',
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'tab_archive_bottom_cta',
                'label' => 'Bottom CTA',
                'type' => 'tab',
            ),
            array(
                'key' => 'field_a_cta_eyebrow',
                'label' => 'CTA eyebrow',
                'name' => 'allscented_archive_cta_eyebrow',
                'type' => 'text',
                'default_value' => 'WHOLESALE',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'field_a_cta_title',
                'label' => 'CTA heading',
                'name' => 'allscented_archive_cta_title',
                'type' => 'text',
                'default_value' => 'For Your Space',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'field_a_cta_desc',
                'label' => 'CTA body',
                'name' => 'allscented_archive_cta_desc',
                'type' => 'textarea',
                'default_value' => 'Curate a signature scent for your boutique, hotel, or private residence.',
                'rows' => 2,
                'new_lines' => 'br',
                'wrapper' => array('width' => 100),
            ),
            array(
                'key' => 'field_a_cta_btn',
                'label' => 'CTA button text',
                'name' => 'allscented_archive_cta_btn',
                'type' => 'text',
                'default_value' => 'Begin Your Brief',
                'wrapper' => array('width' => 50),
            ),
        ),
        'location' => array(
            array(
                array(
                    'param' => 'page_template',
                    'operator' => '==',
                    'value' => 'page-archive.php',
                ),
            ),
            array(
                array(
                    'param' => 'page',
                    'operator' => '==',
                    'value' => 'archive',
                ),
            ),
        ),
        'menu_order' => 0,
        'position' => 'acf_after_title',
        'style' => 'default',
        'label_placement' => 'top',
        'instruction_placement' => 'label',
        'active' => true,
    ));

    acf_add_local_field_group(array(
        'key' => 'group_allscented_atelier',
        'title' => '🛍️ The Atelier page content',
        'fields' => array(
            array(
                'key' => 'tab_atelier_title_area',
                'label' => 'Page title area',
                'type' => 'tab',
            ),
            array(
                'key' => 'field_t_eyebrow',
                'label' => 'Eyebrow',
                'name' => 'allscented_atelier_eyebrow',
                'type' => 'text',
                'default_value' => 'THE ATELIER',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'field_t_title',
                'label' => 'Heading',
                'name' => 'allscented_atelier_title',
                'type' => 'text',
                'default_value' => 'Shop the Collection',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'field_t_desc',
                'label' => 'Body copy',
                'name' => 'allscented_atelier_desc',
                'type' => 'textarea',
                'default_value' => '',
                'rows' => 2,
                'new_lines' => 'br',
                'wrapper' => array('width' => 100),
            ),
            array(
                'key' => 'tab_products_1_6',
                'label' => 'Products 1-6',
                'type' => 'tab',
            ),
            array(
                'key' => 'field_t_p1_img',
                'label' => 'Product 1 image',
                'name' => 'allscented_atelier_p1_img',
                'type' => 'image',
                'return_format' => 'array',
                'preview_size' => 'medium',
                'instructions' => 'Upload an image or paste an image URL (the preview updates automatically).',
                'default_value' => '40',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'field_t_p1_name',
                'label' => 'Product 1 name',
                'name' => 'allscented_atelier_p1_name',
                'type' => 'text',
                'default_value' => 'Aura No. 1',
                'wrapper' => array('width' => 60),
            ),
            array(
                'key' => 'field_t_p1_sub',
                'label' => 'Product 1 sub-label',
                'name' => 'allscented_atelier_p1_sub',
                'type' => 'text',
                'default_value' => 'Personal · Ozone',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'field_t_p1_price',
                'label' => 'Product 1 price',
                'name' => 'allscented_atelier_p1_price',
                'type' => 'text',
                'default_value' => '$185.00',
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_t_p1_cat',
                'label' => 'Product 1 category',
                'name' => 'allscented_atelier_p1_cat',
                'type' => 'select',
                'choices' => array('personal' => 'personal', 'home' => 'home', 'commercial' => 'commercial'),
                'default_value' => 'personal',
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_t_p1_show',
                'label' => 'Product 1 show',
                'name' => 'allscented_atelier_p1_show',
                'type' => 'true_false',
                'default_value' => 1,
                'ui' => 1,
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_t_p1_link',
                'label' => 'Product 1 link',
                'name' => 'allscented_atelier_p1_link',
                'type' => 'url',
                'instructions' => 'Leave empty to hide the link; add a WooCommerce product URL to make the card clickable.',
                'wrapper' => array('width' => 50),
            ),

            array(
                'key' => 'field_t_p2_img',
                'label' => 'Product 2 image',
                'name' => 'allscented_atelier_p2_img',
                'type' => 'image',
                'return_format' => 'array',
                'preview_size' => 'medium',
                'instructions' => 'Upload an image or paste an image URL (the preview updates automatically).',
                'default_value' => '40',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'field_t_p2_name',
                'label' => 'Product 2 name',
                'name' => 'allscented_atelier_p2_name',
                'type' => 'text',
                'default_value' => 'Aura No. 2',
                'wrapper' => array('width' => 60),
            ),
            array(
                'key' => 'field_t_p2_sub',
                'label' => 'Product 2 sub-label',
                'name' => 'allscented_atelier_p2_sub',
                'type' => 'text',
                'default_value' => 'Personal · Oud',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'field_t_p2_price',
                'label' => 'Product 2 price',
                'name' => 'allscented_atelier_p2_price',
                'type' => 'text',
                'default_value' => '$210.00',
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_t_p2_cat',
                'label' => 'Product 2 category',
                'name' => 'allscented_atelier_p2_cat',
                'type' => 'select',
                'choices' => array('personal' => 'personal', 'home' => 'home', 'commercial' => 'commercial'),
                'default_value' => 'personal',
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_t_p2_show',
                'label' => 'Product 2 show',
                'name' => 'allscented_atelier_p2_show',
                'type' => 'true_false',
                'default_value' => 1,
                'ui' => 1,
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_t_p2_link',
                'label' => 'Product 2 link',
                'name' => 'allscented_atelier_p2_link',
                'type' => 'url',
                'instructions' => 'Leave empty to hide the link; add a WooCommerce product URL to make the card clickable.',
                'wrapper' => array('width' => 50),
            ),

            array(
                'key' => 'field_t_p3_img',
                'label' => 'Product 3 image',
                'name' => 'allscented_atelier_p3_img',
                'type' => 'image',
                'return_format' => 'array',
                'preview_size' => 'medium',
                'instructions' => 'Upload an image or paste an image URL (the preview updates automatically).',
                'default_value' => '40',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'field_t_p3_name',
                'label' => 'Product 3 name',
                'name' => 'allscented_atelier_p3_name',
                'type' => 'text',
                'default_value' => 'Atmospheric Flux',
                'wrapper' => array('width' => 60),
            ),
            array(
                'key' => 'field_t_p3_sub',
                'label' => 'Product 3 sub-label',
                'name' => 'allscented_atelier_p3_sub',
                'type' => 'text',
                'default_value' => 'Home · Adaptive',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'field_t_p3_price',
                'label' => 'Product 3 price',
                'name' => 'allscented_atelier_p3_price',
                'type' => 'text',
                'default_value' => '$240.00',
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_t_p3_cat',
                'label' => 'Product 3 category',
                'name' => 'allscented_atelier_p3_cat',
                'type' => 'select',
                'choices' => array('personal' => 'personal', 'home' => 'home', 'commercial' => 'commercial'),
                'default_value' => 'home',
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_t_p3_show',
                'label' => 'Product 3 show',
                'name' => 'allscented_atelier_p3_show',
                'type' => 'true_false',
                'default_value' => 1,
                'ui' => 1,
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_t_p3_link',
                'label' => 'Product 3 link',
                'name' => 'allscented_atelier_p3_link',
                'type' => 'url',
                'instructions' => 'Leave empty to hide the link; add a WooCommerce product URL to make the card clickable.',
                'wrapper' => array('width' => 50),
            ),

            array(
                'key' => 'field_t_p4_img',
                'label' => 'Product 4 image',
                'name' => 'allscented_atelier_p4_img',
                'type' => 'image',
                'return_format' => 'array',
                'preview_size' => 'medium',
                'instructions' => 'Upload an image or paste an image URL (the preview updates automatically).',
                'default_value' => '40',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'field_t_p4_name',
                'label' => 'Product 4 name',
                'name' => 'allscented_atelier_p4_name',
                'type' => 'text',
                'default_value' => 'Spatial Bloom',
                'wrapper' => array('width' => 60),
            ),
            array(
                'key' => 'field_t_p4_sub',
                'label' => 'Product 4 sub-label',
                'name' => 'allscented_atelier_p4_sub',
                'type' => 'text',
                'default_value' => 'Commercial · Ambient',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'field_t_p4_price',
                'label' => 'Product 4 price',
                'name' => 'allscented_atelier_p4_price',
                'type' => 'text',
                'default_value' => '$320.00',
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_t_p4_cat',
                'label' => 'Product 4 category',
                'name' => 'allscented_atelier_p4_cat',
                'type' => 'select',
                'choices' => array('personal' => 'personal', 'home' => 'home', 'commercial' => 'commercial'),
                'default_value' => 'commercial',
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_t_p4_show',
                'label' => 'Product 4 show',
                'name' => 'allscented_atelier_p4_show',
                'type' => 'true_false',
                'default_value' => 1,
                'ui' => 1,
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_t_p4_link',
                'label' => 'Product 4 link',
                'name' => 'allscented_atelier_p4_link',
                'type' => 'url',
                'instructions' => 'Leave empty to hide the link; add a WooCommerce product URL to make the card clickable.',
                'wrapper' => array('width' => 50),
            ),

            array(
                'key' => 'field_t_p5_img',
                'label' => 'Product 5 image',
                'name' => 'allscented_atelier_p5_img',
                'type' => 'image',
                'return_format' => 'array',
                'preview_size' => 'medium',
                'instructions' => 'Upload an image or paste an image URL (the preview updates automatically).',
                'default_value' => '40',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'field_t_p5_name',
                'label' => 'Product 5 name',
                'name' => 'allscented_atelier_p5_name',
                'type' => 'text',
                'default_value' => 'Vesper Muse',
                'wrapper' => array('width' => 60),
            ),
            array(
                'key' => 'field_t_p5_sub',
                'label' => 'Product 5 sub-label',
                'name' => 'allscented_atelier_p5_sub',
                'type' => 'text',
                'default_value' => 'Personal · Floral',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'field_t_p5_price',
                'label' => 'Product 5 price',
                'name' => 'allscented_atelier_p5_price',
                'type' => 'text',
                'default_value' => '$185.00',
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_t_p5_cat',
                'label' => 'Product 5 category',
                'name' => 'allscented_atelier_p5_cat',
                'type' => 'select',
                'choices' => array('personal' => 'personal', 'home' => 'home', 'commercial' => 'commercial'),
                'default_value' => 'personal',
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_t_p5_show',
                'label' => 'Product 5 show',
                'name' => 'allscented_atelier_p5_show',
                'type' => 'true_false',
                'default_value' => 1,
                'ui' => 1,
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_t_p5_link',
                'label' => 'Product 5 link',
                'name' => 'allscented_atelier_p5_link',
                'type' => 'url',
                'instructions' => 'Leave empty to hide the link; add a WooCommerce product URL to make the card clickable.',
                'wrapper' => array('width' => 50),
            ),

            array(
                'key' => 'field_t_p6_img',
                'label' => 'Product 6 image',
                'name' => 'allscented_atelier_p6_img',
                'type' => 'image',
                'return_format' => 'array',
                'preview_size' => 'medium',
                'instructions' => 'Upload an image or paste an image URL (the preview updates automatically).',
                'default_value' => '40',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'field_t_p6_name',
                'label' => 'Product 6 name',
                'name' => 'allscented_atelier_p6_name',
                'type' => 'text',
                'default_value' => 'Nordic Noir',
                'wrapper' => array('width' => 60),
            ),
            array(
                'key' => 'field_t_p6_sub',
                'label' => 'Product 6 sub-label',
                'name' => 'allscented_atelier_p6_sub',
                'type' => 'text',
                'default_value' => 'Commercial · Forest',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'field_t_p6_price',
                'label' => 'Product 6 price',
                'name' => 'allscented_atelier_p6_price',
                'type' => 'text',
                'default_value' => '$280.00',
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_t_p6_cat',
                'label' => 'Product 6 category',
                'name' => 'allscented_atelier_p6_cat',
                'type' => 'select',
                'choices' => array('personal' => 'personal', 'home' => 'home', 'commercial' => 'commercial'),
                'default_value' => 'commercial',
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_t_p6_show',
                'label' => 'Product 6 show',
                'name' => 'allscented_atelier_p6_show',
                'type' => 'true_false',
                'default_value' => 1,
                'ui' => 1,
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_t_p6_link',
                'label' => 'Product 6 link',
                'name' => 'allscented_atelier_p6_link',
                'type' => 'url',
                'instructions' => 'Leave empty to hide the link; add a WooCommerce product URL to make the card clickable.',
                'wrapper' => array('width' => 50),
            ),

            array(
                'key' => 'tab_products_7_14',
                'label' => 'Products 7-14',
                'type' => 'tab',
            ),
            array(
                'key' => 'field_t_p7_img',
                'label' => 'Product 7 image',
                'name' => 'allscented_atelier_p7_img',
                'type' => 'image',
                'return_format' => 'url',
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_t_p7_name',
                'label' => 'Product 7 name',
                'name' => 'allscented_atelier_p7_name',
                'type' => 'text',
                'default_value' => 'Leopard Glass Candle',
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_t_p7_sub',
                'label' => 'Product 7 subtitle',
                'name' => 'allscented_atelier_p7_sub',
                'type' => 'text',
                'default_value' => 'Home · Soy Candle',
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_t_p7_price',
                'label' => 'Product 7 price',
                'name' => 'allscented_atelier_p7_price',
                'type' => 'text',
                'default_value' => '$55.00',
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_t_p7_cat',
                'label' => 'Product 7 category',
                'name' => 'allscented_atelier_p7_cat',
                'type' => 'select',
                'choices' => array('personal' => 'personal', 'home' => 'home', 'commercial' => 'commercial'),
                'default_value' => 'home',
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_t_p7_show',
                'label' => 'Product 7 show',
                'name' => 'allscented_atelier_p7_show',
                'type' => 'true_false',
                'default_value' => 1,
                'ui' => 1,
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_t_p7_link',
                'label' => 'Product 7 link',
                'name' => 'allscented_atelier_p7_link',
                'type' => 'url',
                'instructions' => 'Leave empty to hide the link; add a WooCommerce product URL to make the card clickable.',
                'wrapper' => array('width' => 50),
            ),

            array(
                'key' => 'field_t_p8_img',
                'label' => 'Product 8 image',
                'name' => 'allscented_atelier_p8_img',
                'type' => 'image',
                'return_format' => 'url',
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_t_p8_name',
                'label' => 'Product 8 name',
                'name' => 'allscented_atelier_p8_name',
                'type' => 'text',
                'default_value' => 'Leopard Diffuser Vessel',
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_t_p8_sub',
                'label' => 'Product 8 subtitle',
                'name' => 'allscented_atelier_p8_sub',
                'type' => 'text',
                'default_value' => 'Home · Reed Diffuser',
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_t_p8_price',
                'label' => 'Product 8 price',
                'name' => 'allscented_atelier_p8_price',
                'type' => 'text',
                'default_value' => '$45.00',
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_t_p8_cat',
                'label' => 'Product 8 category',
                'name' => 'allscented_atelier_p8_cat',
                'type' => 'select',
                'choices' => array('personal' => 'personal', 'home' => 'home', 'commercial' => 'commercial'),
                'default_value' => 'home',
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_t_p8_show',
                'label' => 'Product 8 show',
                'name' => 'allscented_atelier_p8_show',
                'type' => 'true_false',
                'default_value' => 1,
                'ui' => 1,
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_t_p8_link',
                'label' => 'Product 8 link',
                'name' => 'allscented_atelier_p8_link',
                'type' => 'url',
                'instructions' => 'Leave empty to hide the link; add a WooCommerce product URL to make the card clickable.',
                'wrapper' => array('width' => 50),
            ),

            array(
                'key' => 'field_t_p9_img',
                'label' => 'Product 9 image',
                'name' => 'allscented_atelier_p9_img',
                'type' => 'image',
                'return_format' => 'url',
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_t_p9_name',
                'label' => 'Product 9 name',
                'name' => 'allscented_atelier_p9_name',
                'type' => 'text',
                'default_value' => 'Steel Diffuser Bottle',
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_t_p9_sub',
                'label' => 'Product 9 subtitle',
                'name' => 'allscented_atelier_p9_sub',
                'type' => 'text',
                'default_value' => 'Home · Diffuser Bottle',
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_t_p9_price',
                'label' => 'Product 9 price',
                'name' => 'allscented_atelier_p9_price',
                'type' => 'text',
                'default_value' => '$35.00',
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_t_p9_cat',
                'label' => 'Product 9 category',
                'name' => 'allscented_atelier_p9_cat',
                'type' => 'select',
                'choices' => array('personal' => 'personal', 'home' => 'home', 'commercial' => 'commercial'),
                'default_value' => 'home',
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_t_p9_show',
                'label' => 'Product 9 show',
                'name' => 'allscented_atelier_p9_show',
                'type' => 'true_false',
                'default_value' => 1,
                'ui' => 1,
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_t_p9_link',
                'label' => 'Product 9 link',
                'name' => 'allscented_atelier_p9_link',
                'type' => 'url',
                'instructions' => 'Leave empty to hide the link; add a WooCommerce product URL to make the card clickable.',
                'wrapper' => array('width' => 50),
            ),

            array(
                'key' => 'field_t_p10_img',
                'label' => 'Product 10 image',
                'name' => 'allscented_atelier_p10_img',
                'type' => 'image',
                'return_format' => 'url',
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_t_p10_name',
                'label' => 'Product 10 name',
                'name' => 'allscented_atelier_p10_name',
                'type' => 'text',
                'default_value' => 'Dessert Candle',
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_t_p10_sub',
                'label' => 'Product 10 subtitle',
                'name' => 'allscented_atelier_p10_sub',
                'type' => 'text',
                'default_value' => 'Home · Scented Candle',
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_t_p10_price',
                'label' => 'Product 10 price',
                'name' => 'allscented_atelier_p10_price',
                'type' => 'text',
                'default_value' => '$37.00',
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_t_p10_cat',
                'label' => 'Product 10 category',
                'name' => 'allscented_atelier_p10_cat',
                'type' => 'select',
                'choices' => array('personal' => 'personal', 'home' => 'home', 'commercial' => 'commercial'),
                'default_value' => 'home',
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_t_p10_show',
                'label' => 'Product 10 show',
                'name' => 'allscented_atelier_p10_show',
                'type' => 'true_false',
                'default_value' => 1,
                'ui' => 1,
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_t_p10_link',
                'label' => 'Product 10 link',
                'name' => 'allscented_atelier_p10_link',
                'type' => 'url',
                'instructions' => 'Leave empty to hide the link; add a WooCommerce product URL to make the card clickable.',
                'wrapper' => array('width' => 50),
            ),

            array(
                'key' => 'field_t_p11_img',
                'label' => 'Product 11 image',
                'name' => 'allscented_atelier_p11_img',
                'type' => 'image',
                'return_format' => 'url',
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_t_p11_name',
                'label' => 'Product 11 name',
                'name' => 'allscented_atelier_p11_name',
                'type' => 'text',
                'default_value' => 'Cinnamon & Brandy Refill',
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_t_p11_sub',
                'label' => 'Product 11 subtitle',
                'name' => 'allscented_atelier_p11_sub',
                'type' => 'text',
                'default_value' => 'Commercial · 300ml',
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_t_p11_price',
                'label' => 'Product 11 price',
                'name' => 'allscented_atelier_p11_price',
                'type' => 'text',
                'default_value' => '$59.00',
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_t_p11_cat',
                'label' => 'Product 11 category',
                'name' => 'allscented_atelier_p11_cat',
                'type' => 'select',
                'choices' => array('personal' => 'personal', 'home' => 'home', 'commercial' => 'commercial'),
                'default_value' => 'commercial',
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_t_p11_show',
                'label' => 'Product 11 show',
                'name' => 'allscented_atelier_p11_show',
                'type' => 'true_false',
                'default_value' => 1,
                'ui' => 1,
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_t_p11_link',
                'label' => 'Product 11 link',
                'name' => 'allscented_atelier_p11_link',
                'type' => 'url',
                'instructions' => 'Leave empty to hide the link; add a WooCommerce product URL to make the card clickable.',
                'wrapper' => array('width' => 50),
            ),

            array(
                'key' => 'field_t_p12_img',
                'label' => 'Product 12 image',
                'name' => 'allscented_atelier_p12_img',
                'type' => 'image',
                'return_format' => 'url',
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_t_p12_name',
                'label' => 'Product 12 name',
                'name' => 'allscented_atelier_p12_name',
                'type' => 'text',
                'default_value' => 'Honey & Currant Refill',
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_t_p12_sub',
                'label' => 'Product 12 subtitle',
                'name' => 'allscented_atelier_p12_sub',
                'type' => 'text',
                'default_value' => 'Commercial · 300ml',
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_t_p12_price',
                'label' => 'Product 12 price',
                'name' => 'allscented_atelier_p12_price',
                'type' => 'text',
                'default_value' => '$59.00',
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_t_p12_cat',
                'label' => 'Product 12 category',
                'name' => 'allscented_atelier_p12_cat',
                'type' => 'select',
                'choices' => array('personal' => 'personal', 'home' => 'home', 'commercial' => 'commercial'),
                'default_value' => 'commercial',
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_t_p12_show',
                'label' => 'Product 12 show',
                'name' => 'allscented_atelier_p12_show',
                'type' => 'true_false',
                'default_value' => 1,
                'ui' => 1,
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_t_p12_link',
                'label' => 'Product 12 link',
                'name' => 'allscented_atelier_p12_link',
                'type' => 'url',
                'instructions' => 'Leave empty to hide the link; add a WooCommerce product URL to make the card clickable.',
                'wrapper' => array('width' => 50),
            ),

            array(
                'key' => 'field_t_p13_img',
                'label' => 'Product 13 image',
                'name' => 'allscented_atelier_p13_img',
                'type' => 'image',
                'return_format' => 'url',
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_t_p13_name',
                'label' => 'Product 13 name',
                'name' => 'allscented_atelier_p13_name',
                'type' => 'text',
                'default_value' => 'Nutmeg & Freesia Refill',
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_t_p13_sub',
                'label' => 'Product 13 subtitle',
                'name' => 'allscented_atelier_p13_sub',
                'type' => 'text',
                'default_value' => 'Commercial · 300ml',
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_t_p13_price',
                'label' => 'Product 13 price',
                'name' => 'allscented_atelier_p13_price',
                'type' => 'text',
                'default_value' => '$59.00',
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_t_p13_cat',
                'label' => 'Product 13 category',
                'name' => 'allscented_atelier_p13_cat',
                'type' => 'select',
                'choices' => array('personal' => 'personal', 'home' => 'home', 'commercial' => 'commercial'),
                'default_value' => 'commercial',
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_t_p13_show',
                'label' => 'Product 13 show',
                'name' => 'allscented_atelier_p13_show',
                'type' => 'true_false',
                'default_value' => 1,
                'ui' => 1,
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_t_p13_link',
                'label' => 'Product 13 link',
                'name' => 'allscented_atelier_p13_link',
                'type' => 'url',
                'instructions' => 'Leave empty to hide the link; add a WooCommerce product URL to make the card clickable.',
                'wrapper' => array('width' => 50),
            ),

            array(
                'key' => 'field_t_p14_img',
                'label' => 'Product 14 image',
                'name' => 'allscented_atelier_p14_img',
                'type' => 'image',
                'return_format' => 'url',
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_t_p14_name',
                'label' => 'Product 14 name',
                'name' => 'allscented_atelier_p14_name',
                'type' => 'text',
                'default_value' => 'Extra Large Reed Diffuser',
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_t_p14_sub',
                'label' => 'Product 14 subtitle',
                'name' => 'allscented_atelier_p14_sub',
                'type' => 'text',
                'default_value' => 'Commercial · 2800ml',
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_t_p14_price',
                'label' => 'Product 14 price',
                'name' => 'allscented_atelier_p14_price',
                'type' => 'text',
                'default_value' => '$399.00',
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_t_p14_cat',
                'label' => 'Product 14 category',
                'name' => 'allscented_atelier_p14_cat',
                'type' => 'select',
                'choices' => array('personal' => 'personal', 'home' => 'home', 'commercial' => 'commercial'),
                'default_value' => 'commercial',
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_t_p14_show',
                'label' => 'Product 14 show',
                'name' => 'allscented_atelier_p14_show',
                'type' => 'true_false',
                'default_value' => 1,
                'ui' => 1,
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_t_p14_link',
                'label' => 'Product 14 link',
                'name' => 'allscented_atelier_p14_link',
                'type' => 'url',
                'instructions' => 'Leave empty to hide the link; add a WooCommerce product URL to make the card clickable.',
                'wrapper' => array('width' => 50),
            ),

            array(
                'key' => 'tab_products_15_23',
                'label' => 'Products 15-23',
                'type' => 'tab',
            ),
            array(
                'key' => 'field_t_p15_img',
                'label' => 'Product 15 image',
                'name' => 'allscented_atelier_p15_img',
                'type' => 'image',
                'return_format' => 'url',
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_t_p15_name',
                'label' => 'Product 15 name',
                'name' => 'allscented_atelier_p15_name',
                'type' => 'text',
                'default_value' => '4 Pack Donut Candle Set',
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_t_p15_sub',
                'label' => 'Product 15 subtitle',
                'name' => 'allscented_atelier_p15_sub',
                'type' => 'text',
                'default_value' => 'Home · Scented Candle',
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_t_p15_price',
                'label' => 'Product 15 price',
                'name' => 'allscented_atelier_p15_price',
                'type' => 'text',
                'default_value' => '$37.00',
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_t_p15_cat',
                'label' => 'Product 15 category',
                'name' => 'allscented_atelier_p15_cat',
                'type' => 'select',
                'choices' => array('personal' => 'personal', 'home' => 'home', 'commercial' => 'commercial'),
                'default_value' => 'home',
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_t_p15_show',
                'label' => 'Product 15 show',
                'name' => 'allscented_atelier_p15_show',
                'type' => 'true_false',
                'default_value' => 1,
                'ui' => 1,
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_t_p15_link',
                'label' => 'Product 15 link',
                'name' => 'allscented_atelier_p15_link',
                'type' => 'url',
                'instructions' => 'Leave empty to hide the link; add a WooCommerce product URL to make the card clickable.',
                'wrapper' => array('width' => 50),
            ),

            array(
                'key' => 'field_t_p16_img',
                'label' => 'Product 16 image',
                'name' => 'allscented_atelier_p16_img',
                'type' => 'image',
                'return_format' => 'url',
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_t_p16_name',
                'label' => 'Product 16 name',
                'name' => 'allscented_atelier_p16_name',
                'type' => 'text',
                'default_value' => 'Puppy Salon Scented Tablet Set',
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_t_p16_sub',
                'label' => 'Product 16 subtitle',
                'name' => 'allscented_atelier_p16_sub',
                'type' => 'text',
                'default_value' => 'Personal · Scented Tablet',
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_t_p16_price',
                'label' => 'Product 16 price',
                'name' => 'allscented_atelier_p16_price',
                'type' => 'text',
                'default_value' => '$18.50',
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_t_p16_cat',
                'label' => 'Product 16 category',
                'name' => 'allscented_atelier_p16_cat',
                'type' => 'select',
                'choices' => array('personal' => 'personal', 'home' => 'home', 'commercial' => 'commercial'),
                'default_value' => 'personal',
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_t_p16_show',
                'label' => 'Product 16 show',
                'name' => 'allscented_atelier_p16_show',
                'type' => 'true_false',
                'default_value' => 1,
                'ui' => 1,
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_t_p16_link',
                'label' => 'Product 16 link',
                'name' => 'allscented_atelier_p16_link',
                'type' => 'url',
                'instructions' => 'Leave empty to hide the link; add a WooCommerce product URL to make the card clickable.',
                'wrapper' => array('width' => 50),
            ),

            array(
                'key' => 'field_t_p17_img',
                'label' => 'Product 17 image',
                'name' => 'allscented_atelier_p17_img',
                'type' => 'image',
                'return_format' => 'url',
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_t_p17_name',
                'label' => 'Product 17 name',
                'name' => 'allscented_atelier_p17_name',
                'type' => 'text',
                'default_value' => 'Puppy Salon Reed Diffuser — Elephants',
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_t_p17_sub',
                'label' => 'Product 17 subtitle',
                'name' => 'allscented_atelier_p17_sub',
                'type' => 'text',
                'default_value' => 'Home · Reed Diffuser',
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_t_p17_price',
                'label' => 'Product 17 price',
                'name' => 'allscented_atelier_p17_price',
                'type' => 'text',
                'default_value' => '$48.00',
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_t_p17_cat',
                'label' => 'Product 17 category',
                'name' => 'allscented_atelier_p17_cat',
                'type' => 'select',
                'choices' => array('personal' => 'personal', 'home' => 'home', 'commercial' => 'commercial'),
                'default_value' => 'home',
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_t_p17_show',
                'label' => 'Product 17 show',
                'name' => 'allscented_atelier_p17_show',
                'type' => 'true_false',
                'default_value' => 1,
                'ui' => 1,
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_t_p17_link',
                'label' => 'Product 17 link',
                'name' => 'allscented_atelier_p17_link',
                'type' => 'url',
                'instructions' => 'Leave empty to hide the link; add a WooCommerce product URL to make the card clickable.',
                'wrapper' => array('width' => 50),
            ),

            array(
                'key' => 'field_t_p18_img',
                'label' => 'Product 18 image',
                'name' => 'allscented_atelier_p18_img',
                'type' => 'image',
                'return_format' => 'url',
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_t_p18_name',
                'label' => 'Product 18 name',
                'name' => 'allscented_atelier_p18_name',
                'type' => 'text',
                'default_value' => 'Puppy Salon Reed Diffuser — Cat',
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_t_p18_sub',
                'label' => 'Product 18 subtitle',
                'name' => 'allscented_atelier_p18_sub',
                'type' => 'text',
                'default_value' => 'Home · Reed Diffuser',
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_t_p18_price',
                'label' => 'Product 18 price',
                'name' => 'allscented_atelier_p18_price',
                'type' => 'text',
                'default_value' => '$48.00',
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_t_p18_cat',
                'label' => 'Product 18 category',
                'name' => 'allscented_atelier_p18_cat',
                'type' => 'select',
                'choices' => array('personal' => 'personal', 'home' => 'home', 'commercial' => 'commercial'),
                'default_value' => 'home',
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_t_p18_show',
                'label' => 'Product 18 show',
                'name' => 'allscented_atelier_p18_show',
                'type' => 'true_false',
                'default_value' => 1,
                'ui' => 1,
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_t_p18_link',
                'label' => 'Product 18 link',
                'name' => 'allscented_atelier_p18_link',
                'type' => 'url',
                'instructions' => 'Leave empty to hide the link; add a WooCommerce product URL to make the card clickable.',
                'wrapper' => array('width' => 50),
            ),

            array(
                'key' => 'field_t_p19_img',
                'label' => 'Product 19 image',
                'name' => 'allscented_atelier_p19_img',
                'type' => 'image',
                'return_format' => 'url',
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_t_p19_name',
                'label' => 'Product 19 name',
                'name' => 'allscented_atelier_p19_name',
                'type' => 'text',
                'default_value' => 'Puppy Salon Reed Diffuser — 52 Hertz',
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_t_p19_sub',
                'label' => 'Product 19 subtitle',
                'name' => 'allscented_atelier_p19_sub',
                'type' => 'text',
                'default_value' => 'Home · Reed Diffuser',
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_t_p19_price',
                'label' => 'Product 19 price',
                'name' => 'allscented_atelier_p19_price',
                'type' => 'text',
                'default_value' => '$48.00',
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_t_p19_cat',
                'label' => 'Product 19 category',
                'name' => 'allscented_atelier_p19_cat',
                'type' => 'select',
                'choices' => array('personal' => 'personal', 'home' => 'home', 'commercial' => 'commercial'),
                'default_value' => 'home',
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_t_p19_show',
                'label' => 'Product 19 show',
                'name' => 'allscented_atelier_p19_show',
                'type' => 'true_false',
                'default_value' => 1,
                'ui' => 1,
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_t_p19_link',
                'label' => 'Product 19 link',
                'name' => 'allscented_atelier_p19_link',
                'type' => 'url',
                'instructions' => 'Leave empty to hide the link; add a WooCommerce product URL to make the card clickable.',
                'wrapper' => array('width' => 50),
            ),

            array(
                'key' => 'field_t_p20_img',
                'label' => 'Product 20 image',
                'name' => 'allscented_atelier_p20_img',
                'type' => 'image',
                'return_format' => 'url',
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_t_p20_name',
                'label' => 'Product 20 name',
                'name' => 'allscented_atelier_p20_name',
                'type' => 'text',
                'default_value' => 'Puppy Salon Candle — I\'m Your Eyes',
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_t_p20_sub',
                'label' => 'Product 20 subtitle',
                'name' => 'allscented_atelier_p20_sub',
                'type' => 'text',
                'default_value' => 'Personal · Scented Candle',
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_t_p20_price',
                'label' => 'Product 20 price',
                'name' => 'allscented_atelier_p20_price',
                'type' => 'text',
                'default_value' => '$59.00',
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_t_p20_cat',
                'label' => 'Product 20 category',
                'name' => 'allscented_atelier_p20_cat',
                'type' => 'select',
                'choices' => array('personal' => 'personal', 'home' => 'home', 'commercial' => 'commercial'),
                'default_value' => 'personal',
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_t_p20_show',
                'label' => 'Product 20 show',
                'name' => 'allscented_atelier_p20_show',
                'type' => 'true_false',
                'default_value' => 1,
                'ui' => 1,
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_t_p20_link',
                'label' => 'Product 20 link',
                'name' => 'allscented_atelier_p20_link',
                'type' => 'url',
                'instructions' => 'Leave empty to hide the link; add a WooCommerce product URL to make the card clickable.',
                'wrapper' => array('width' => 50),
            ),

            array(
                'key' => 'field_t_p21_img',
                'label' => 'Product 21 image',
                'name' => 'allscented_atelier_p21_img',
                'type' => 'image',
                'return_format' => 'url',
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_t_p21_name',
                'label' => 'Product 21 name',
                'name' => 'allscented_atelier_p21_name',
                'type' => 'text',
                'default_value' => 'Puppy Salon Candle — Whale Song',
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_t_p21_sub',
                'label' => 'Product 21 subtitle',
                'name' => 'allscented_atelier_p21_sub',
                'type' => 'text',
                'default_value' => 'Personal · Scented Candle',
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_t_p21_price',
                'label' => 'Product 21 price',
                'name' => 'allscented_atelier_p21_price',
                'type' => 'text',
                'default_value' => '$49.00',
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_t_p21_cat',
                'label' => 'Product 21 category',
                'name' => 'allscented_atelier_p21_cat',
                'type' => 'select',
                'choices' => array('personal' => 'personal', 'home' => 'home', 'commercial' => 'commercial'),
                'default_value' => 'personal',
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_t_p21_show',
                'label' => 'Product 21 show',
                'name' => 'allscented_atelier_p21_show',
                'type' => 'true_false',
                'default_value' => 1,
                'ui' => 1,
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_t_p21_link',
                'label' => 'Product 21 link',
                'name' => 'allscented_atelier_p21_link',
                'type' => 'url',
                'instructions' => 'Leave empty to hide the link; add a WooCommerce product URL to make the card clickable.',
                'wrapper' => array('width' => 50),
            ),

            array(
                'key' => 'field_t_p22_img',
                'label' => 'Product 22 image',
                'name' => 'allscented_atelier_p22_img',
                'type' => 'image',
                'return_format' => 'url',
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_t_p22_name',
                'label' => 'Product 22 name',
                'name' => 'allscented_atelier_p22_name',
                'type' => 'text',
                'default_value' => 'Puppy Salon Candle — Cat Series',
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_t_p22_sub',
                'label' => 'Product 22 subtitle',
                'name' => 'allscented_atelier_p22_sub',
                'type' => 'text',
                'default_value' => 'Personal · Scented Candle',
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_t_p22_price',
                'label' => 'Product 22 price',
                'name' => 'allscented_atelier_p22_price',
                'type' => 'text',
                'default_value' => '$49.00',
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_t_p22_cat',
                'label' => 'Product 22 category',
                'name' => 'allscented_atelier_p22_cat',
                'type' => 'select',
                'choices' => array('personal' => 'personal', 'home' => 'home', 'commercial' => 'commercial'),
                'default_value' => 'personal',
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_t_p22_show',
                'label' => 'Product 22 show',
                'name' => 'allscented_atelier_p22_show',
                'type' => 'true_false',
                'default_value' => 1,
                'ui' => 1,
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_t_p22_link',
                'label' => 'Product 22 link',
                'name' => 'allscented_atelier_p22_link',
                'type' => 'url',
                'instructions' => 'Leave empty to hide the link; add a WooCommerce product URL to make the card clickable.',
                'wrapper' => array('width' => 50),
            ),

            array(
                'key' => 'field_t_p23_img',
                'label' => 'Product 23 image',
                'name' => 'allscented_atelier_p23_img',
                'type' => 'image',
                'return_format' => 'url',
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_t_p23_name',
                'label' => 'Product 23 name',
                'name' => 'allscented_atelier_p23_name',
                'type' => 'text',
                'default_value' => 'Puppy Salon Candle — Elephant',
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_t_p23_sub',
                'label' => 'Product 23 subtitle',
                'name' => 'allscented_atelier_p23_sub',
                'type' => 'text',
                'default_value' => 'Personal · Scented Candle',
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_t_p23_price',
                'label' => 'Product 23 price',
                'name' => 'allscented_atelier_p23_price',
                'type' => 'text',
                'default_value' => '$49.00',
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_t_p23_cat',
                'label' => 'Product 23 category',
                'name' => 'allscented_atelier_p23_cat',
                'type' => 'select',
                'choices' => array('personal' => 'personal', 'home' => 'home', 'commercial' => 'commercial'),
                'default_value' => 'personal',
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_t_p23_show',
                'label' => 'Product 23 show',
                'name' => 'allscented_atelier_p23_show',
                'type' => 'true_false',
                'default_value' => 1,
                'ui' => 1,
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_t_p23_link',
                'label' => 'Product 23 link',
                'name' => 'allscented_atelier_p23_link',
                'type' => 'url',
                'instructions' => 'Leave empty to hide the link; add a WooCommerce product URL to make the card clickable.',
                'wrapper' => array('width' => 50),
            ),

            array(
                'key' => 'tab_atelier_bottom_cta',
                'label' => 'Bottom CTA',
                'type' => 'tab',
            ),
            array(
                'key' => 'field_t_cta_eyebrow',
                'label' => 'CTA eyebrow',
                'name' => 'allscented_atelier_cta_eyebrow',
                'type' => 'text',
                'default_value' => 'WHOLESALE',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'field_t_cta_title',
                'label' => 'CTA heading',
                'name' => 'allscented_atelier_cta_title',
                'type' => 'text',
                'default_value' => 'For Your Space',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'field_t_cta_desc',
                'label' => 'CTA body',
                'name' => 'allscented_atelier_cta_desc',
                'type' => 'textarea',
                'default_value' => 'Curate a signature scent for your boutique, hotel, or private residence.',
                'rows' => 2,
                'new_lines' => 'br',
                'wrapper' => array('width' => 100),
            ),
            array(
                'key' => 'field_t_cta_btn',
                'label' => 'CTA button text',
                'name' => 'allscented_atelier_cta_btn',
                'type' => 'text',
                'default_value' => 'Request Consultation',
                'wrapper' => array('width' => 50),
            ),
        ),
        'location' => array(
            array(
                array(
                    'param' => 'page_template',
                    'operator' => '==',
                    'value' => 'page-the-atelier.php',
                ),
            ),
            array(
                array(
                    'param' => 'page',
                    'operator' => '==',
                    'value' => 'the-atelier',
                ),
            ),
        ),
        'menu_order' => 0,
        'position' => 'acf_after_title',
        'style' => 'default',
        'label_placement' => 'top',
        'instruction_placement' => 'label',
        'active' => true,
    ));

    acf_add_local_field_group(array(
        'key' => 'group_allscented_ai',
        'title' => '✨ AI Synthesis page content',
        'fields' => array(
            array(
                'key' => 'tab_ai_title_area',
                'label' => 'Page title area',
                'type' => 'tab',
            ),
            array(
                'key' => 'field_s_eyebrow',
                'label' => 'Eyebrow',
                'name' => 'allscented_ai_eyebrow',
                'type' => 'text',
                'default_value' => 'AI SYNTHESIS',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'field_s_title',
                'label' => 'Heading',
                'name' => 'allscented_ai_title',
                'type' => 'text',
                'default_value' => 'Meet your scent guides.',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'field_s_desc',
                'label' => 'Body copy',
                'name' => 'allscented_ai_desc',
                'type' => 'textarea',
                'default_value' => 'Three ways to find your fragrance — each with a different purpose, a different voice.',
                'rows' => 2,
                'new_lines' => 'br',
                'wrapper' => array('width' => 100),
            ),
            array(
                'key' => 'tab_ai_advisors',
                'label' => 'AI advisors',
                'type' => 'tab',
            ),
            array(
                'key' => 'field_s_g1_name',
                'label' => 'Advisor 1 name',
                'name' => 'allscented_ai_g1_name',
                'type' => 'text',
                'default_value' => 'The Healer',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'field_s_g1_desc',
                'label' => 'Advisor 1 description',
                'name' => 'allscented_ai_g1_desc',
                'type' => 'textarea',
                'default_value' => 'Tell me how you feel today. I listen, I understand — and I find a fragrance that speaks to your heart. Because scent is not just smell, it\'s comfort.',
                'rows' => 3,
                'new_lines' => 'br',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'field_s_g2_name',
                'label' => 'Advisor 2 name',
                'name' => 'allscented_ai_g2_name',
                'type' => 'text',
                'default_value' => 'The Mystic',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'field_s_g2_desc',
                'label' => 'Advisor 2 description',
                'name' => 'allscented_ai_g2_desc',
                'type' => 'textarea',
                'default_value' => 'Curious what the universe has in store for you? Let the stars guide your scent — from incense and agarwood to sacred resins. For fun, for hope, for destiny.',
                'rows' => 3,
                'new_lines' => 'br',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'field_s_g3_name',
                'label' => 'Advisor 3 name',
                'name' => 'allscented_ai_g3_name',
                'type' => 'text',
                'default_value' => 'The Strategist',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'field_s_g3_desc',
                'label' => 'Advisor 3 description',
                'name' => 'allscented_ai_g3_desc',
                'type' => 'textarea',
                'default_value' => 'For hotels, boutiques, and brands. Backed by real case studies and AI data — I design a scent strategy that becomes part of your identity and drives results.',
                'rows' => 3,
                'new_lines' => 'br',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'tab_product_cards_page_1',
                'label' => 'Product cards (page 1)',
                'type' => 'tab',
            ),
            array(
                'key' => 'field_s_p1_1_img',
                'label' => 'Product 1 image',
                'name' => 'allscented_ai_p1_1_img',
                'type' => 'image',
                'return_format' => 'array',
                'preview_size' => 'medium',
                'instructions' => 'Upload an image or paste an image URL (the preview updates automatically).',
                'default_value' => '40',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'field_s_p1_1_name',
                'label' => 'Product 1 name',
                'name' => 'allscented_ai_p1_1_name',
                'type' => 'text',
                'default_value' => 'Aura No. 2',
                'wrapper' => array('width' => 60),
            ),
            array(
                'key' => 'field_s_p1_1_notes',
                'label' => 'Product 1 scent notes',
                'name' => 'allscented_ai_p1_1_notes',
                'type' => 'textarea',
                'default_value' => 'Saffron, Oud, Labdanum — a smoky, deep signature for the bold spirit.',
                'rows' => 2,
                'new_lines' => 'br',
                'wrapper' => array('width' => 100),
            ),
            array(
                'key' => 'field_s_p1_1_price',
                'label' => 'Product 1 price',
                'name' => 'allscented_ai_p1_1_price',
                'type' => 'text',
                'default_value' => '$210.00',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'field_s_p1_1_why',
                'label' => 'Product 1 WHY THIS MATCHES YOU',
                'name' => 'allscented_ai_p1_1_why',
                'type' => 'textarea',
                'default_value' => 'The deep, smoky warmth of this fragrance mirrors your craving for security and transformation. The labdanum base creates a lingering sense of comfort that lasts through autumn evenings — like being wrapped in something both bold and tender.',
                'rows' => 3,
                'new_lines' => 'br',
                'wrapper' => array('width' => 100),
            ),
            array(
                'key' => 'field_s_p1_1_btn',
                'label' => 'Product 1 button text',
                'name' => 'allscented_ai_p1_1_btn',
                'type' => 'text',
                'default_value' => 'View on Amazon',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'field_s_p1_2_img',
                'label' => 'Product 2 image',
                'name' => 'allscented_ai_p1_2_img',
                'type' => 'image',
                'return_format' => 'array',
                'preview_size' => 'medium',
                'instructions' => 'Upload an image or paste an image URL (the preview updates automatically).',
                'default_value' => '40',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'field_s_p1_2_name',
                'label' => 'Product 2 name',
                'name' => 'allscented_ai_p1_2_name',
                'type' => 'text',
                'default_value' => 'Comforting Embrace',
                'wrapper' => array('width' => 60),
            ),
            array(
                'key' => 'field_s_p1_2_notes',
                'label' => 'Product 2 scent notes',
                'name' => 'allscented_ai_p1_2_notes',
                'type' => 'textarea',
                'default_value' => 'Chamomile, Lavender, Soft Musk — a warm blanket for the soul.',
                'rows' => 2,
                'new_lines' => 'br',
                'wrapper' => array('width' => 100),
            ),
            array(
                'key' => 'field_s_p1_2_price',
                'label' => 'Product 2 price',
                'name' => 'allscented_ai_p1_2_price',
                'type' => 'text',
                'default_value' => '$145.00',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'field_s_p1_2_why',
                'label' => 'Product 2 WHY THIS MATCHES YOU',
                'name' => 'allscented_ai_p1_2_why',
                'type' => 'textarea',
                'default_value' => 'The chamomile and lavender echoes your desire for softness and warmth. The soft musk base keeps the scent intimate and close to the skin — exactly what you described wanting. Think of it as a cashmere blanket, not a spotlight.',
                'rows' => 3,
                'new_lines' => 'br',
                'wrapper' => array('width' => 100),
            ),
            array(
                'key' => 'field_s_p1_2_btn',
                'label' => 'Product 2 button text',
                'name' => 'allscented_ai_p1_2_btn',
                'type' => 'text',
                'default_value' => 'View on Amazon',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'field_s_p1_3_img',
                'label' => 'Product 3 image',
                'name' => 'allscented_ai_p1_3_img',
                'type' => 'image',
                'return_format' => 'array',
                'preview_size' => 'medium',
                'instructions' => 'Upload an image or paste an image URL (the preview updates automatically).',
                'default_value' => '40',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'field_s_p1_3_name',
                'label' => 'Product 3 name',
                'name' => 'allscented_ai_p1_3_name',
                'type' => 'text',
                'default_value' => 'Vesper Muse',
                'wrapper' => array('width' => 60),
            ),
            array(
                'key' => 'field_s_p1_3_notes',
                'label' => 'Product 3 scent notes',
                'name' => 'allscented_ai_p1_3_notes',
                'type' => 'textarea',
                'default_value' => 'Night-blooming jasmine, metallic aldehydes, grey amber — an evening ritual.',
                'rows' => 2,
                'new_lines' => 'br',
                'wrapper' => array('width' => 100),
            ),
            array(
                'key' => 'field_s_p1_3_price',
                'label' => 'Product 3 price',
                'name' => 'allscented_ai_p1_3_price',
                'type' => 'text',
                'default_value' => '$85.00',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'field_s_p1_3_why',
                'label' => 'Product 3 WHY THIS MATCHES YOU',
                'name' => 'allscented_ai_p1_3_why',
                'type' => 'textarea',
                'default_value' => 'The night-blooming jasmine speaks to the introspective side of your autumn mood, while the grey amber adds a touch of mystery. An affordable option that still carries emotional depth — perfect for your quiet evening rituals.',
                'rows' => 3,
                'new_lines' => 'br',
                'wrapper' => array('width' => 100),
            ),
            array(
                'key' => 'field_s_p1_3_btn',
                'label' => 'Product 3 button text',
                'name' => 'allscented_ai_p1_3_btn',
                'type' => 'text',
                'default_value' => 'View on Amazon',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'tab_product_cards_page_2',
                'label' => 'Product cards (page 2)',
                'type' => 'tab',
            ),
            array(
                'key' => 'field_s_p2_1_img',
                'label' => 'Product 1 image',
                'name' => 'allscented_ai_p2_1_img',
                'type' => 'image',
                'return_format' => 'array',
                'preview_size' => 'medium',
                'instructions' => 'Upload an image or paste an image URL (the preview updates automatically).',
                'default_value' => '40',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'field_s_p2_1_name',
                'label' => 'Product 1 name',
                'name' => 'allscented_ai_p2_1_name',
                'type' => 'text',
                'default_value' => 'Aura No. 1',
                'wrapper' => array('width' => 60),
            ),
            array(
                'key' => 'field_s_p2_1_notes',
                'label' => 'Product 1 scent notes',
                'name' => 'allscented_ai_p2_1_notes',
                'type' => 'textarea',
                'default_value' => 'Ozone, white musk, sea salt — a morning walk through coastal mist.',
                'rows' => 2,
                'new_lines' => 'br',
                'wrapper' => array('width' => 100),
            ),
            array(
                'key' => 'field_s_p2_1_price',
                'label' => 'Product 1 price',
                'name' => 'allscented_ai_p2_1_price',
                'type' => 'text',
                'default_value' => '$185.00',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'field_s_p2_1_why',
                'label' => 'Product 1 WHY THIS MATCHES YOU',
                'name' => 'allscented_ai_p2_1_why',
                'type' => 'textarea',
                'default_value' => 'The cleansing ozone and white musk align with the cards\' message of renewal — a burning away of the old. This scent clears the energy and opens the heart to new beginnings, like walking through coastal mist at dawn after a spiritual practice.',
                'rows' => 3,
                'new_lines' => 'br',
                'wrapper' => array('width' => 100),
            ),
            array(
                'key' => 'field_s_p2_1_btn',
                'label' => 'Product 1 button text',
                'name' => 'allscented_ai_p2_1_btn',
                'type' => 'text',
                'default_value' => 'View on Amazon',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'field_s_p2_2_img',
                'label' => 'Product 2 image',
                'name' => 'allscented_ai_p2_2_img',
                'type' => 'image',
                'return_format' => 'array',
                'preview_size' => 'medium',
                'instructions' => 'Upload an image or paste an image URL (the preview updates automatically).',
                'default_value' => '40',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'field_s_p2_2_name',
                'label' => 'Product 2 name',
                'name' => 'allscented_ai_p2_2_name',
                'type' => 'text',
                'default_value' => 'Sacred Resin',
                'wrapper' => array('width' => 60),
            ),
            array(
                'key' => 'field_s_p2_2_notes',
                'label' => 'Product 2 scent notes',
                'name' => 'allscented_ai_p2_2_notes',
                'type' => 'textarea',
                'default_value' => 'Incense, agarwood, saffron — a ritual wrapped in a bottle.',
                'rows' => 2,
                'new_lines' => 'br',
                'wrapper' => array('width' => 100),
            ),
            array(
                'key' => 'field_s_p2_2_price',
                'label' => 'Product 2 price',
                'name' => 'allscented_ai_p2_2_price',
                'type' => 'text',
                'default_value' => '$95.00',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'field_s_p2_2_why',
                'label' => 'Product 2 WHY THIS MATCHES YOU',
                'name' => 'allscented_ai_p2_2_why',
                'type' => 'textarea',
                'default_value' => 'The incense and agarwood directly mirror the cards\' divination of fire and smoke. This fragrance embodies the sacred-wild duality — affordable enough to explore without commitment, deep enough to ground your spiritual practice.',
                'rows' => 3,
                'new_lines' => 'br',
                'wrapper' => array('width' => 100),
            ),
            array(
                'key' => 'field_s_p2_2_btn',
                'label' => 'Product 2 button text',
                'name' => 'allscented_ai_p2_2_btn',
                'type' => 'text',
                'default_value' => 'View on Amazon',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'field_s_p2_3_img',
                'label' => 'Product 3 image',
                'name' => 'allscented_ai_p2_3_img',
                'type' => 'image',
                'return_format' => 'array',
                'preview_size' => 'medium',
                'instructions' => 'Upload an image or paste an image URL (the preview updates automatically).',
                'default_value' => '40',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'field_s_p2_3_name',
                'label' => 'Product 3 name',
                'name' => 'allscented_ai_p2_3_name',
                'type' => 'text',
                'default_value' => 'Midnight Prayer',
                'wrapper' => array('width' => 60),
            ),
            array(
                'key' => 'field_s_p2_3_notes',
                'label' => 'Product 3 scent notes',
                'name' => 'allscented_ai_p2_3_notes',
                'type' => 'textarea',
                'default_value' => 'Black amber, labdanum, benzoin — the scent of midnight prayers.',
                'rows' => 2,
                'new_lines' => 'br',
                'wrapper' => array('width' => 100),
            ),
            array(
                'key' => 'field_s_p2_3_price',
                'label' => 'Product 3 price',
                'name' => 'allscented_ai_p2_3_price',
                'type' => 'text',
                'default_value' => '$260.00',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'field_s_p2_3_why',
                'label' => 'Product 3 WHY THIS MATCHES YOU',
                'name' => 'allscented_ai_p2_3_why',
                'type' => 'textarea',
                'default_value' => 'The black amber and benzoin align with your craving for transformation. This is the invest-in-yourself option — a premium ritual scent that matches the depth of the shift you\'re experiencing. The universe whispers yes.',
                'rows' => 3,
                'new_lines' => 'br',
                'wrapper' => array('width' => 100),
            ),
            array(
                'key' => 'field_s_p2_3_btn',
                'label' => 'Product 3 button text',
                'name' => 'allscented_ai_p2_3_btn',
                'type' => 'text',
                'default_value' => 'View on Amazon',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'tab_product_cards_page_3',
                'label' => 'Product cards (page 3)',
                'type' => 'tab',
            ),
            array(
                'key' => 'field_s_p3_1_img',
                'label' => 'Product 1 image',
                'name' => 'allscented_ai_p3_1_img',
                'type' => 'image',
                'return_format' => 'array',
                'preview_size' => 'medium',
                'instructions' => 'Upload an image or paste an image URL (the preview updates automatically).',
                'default_value' => '40',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'field_s_p3_1_name',
                'label' => 'Product 1 name',
                'name' => 'allscented_ai_p3_1_name',
                'type' => 'text',
                'default_value' => 'White Linen',
                'wrapper' => array('width' => 60),
            ),
            array(
                'key' => 'field_s_p3_1_notes',
                'label' => 'Product 1 scent notes',
                'name' => 'allscented_ai_p3_1_notes',
                'type' => 'textarea',
                'default_value' => 'Bergamot, linen, white tea — a clean slate.',
                'rows' => 2,
                'new_lines' => 'br',
                'wrapper' => array('width' => 100),
            ),
            array(
                'key' => 'field_s_p3_1_price',
                'label' => 'Product 1 price',
                'name' => 'allscented_ai_p3_1_price',
                'type' => 'text',
                'default_value' => '$120.00',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'field_s_p3_1_why',
                'label' => 'Product 1 WHY THIS MATCHES YOU',
                'name' => 'allscented_ai_p3_1_why',
                'type' => 'textarea',
                'default_value' => 'The clean, fresh notes balance the heaviness of autumn — a bright counterpoint to your reflective mood. Think of it as a morning breath after a long night.',
                'rows' => 3,
                'new_lines' => 'br',
                'wrapper' => array('width' => 100),
            ),
            array(
                'key' => 'field_s_p3_1_btn',
                'label' => 'Product 1 button text',
                'name' => 'allscented_ai_p3_1_btn',
                'type' => 'text',
                'default_value' => 'View on Amazon',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'field_s_p3_2_img',
                'label' => 'Product 2 image',
                'name' => 'allscented_ai_p3_2_img',
                'type' => 'image',
                'return_format' => 'array',
                'preview_size' => 'medium',
                'instructions' => 'Upload an image or paste an image URL (the preview updates automatically).',
                'default_value' => '40',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'field_s_p3_2_name',
                'label' => 'Product 2 name',
                'name' => 'allscented_ai_p3_2_name',
                'type' => 'text',
                'default_value' => 'Fig Leaf Study',
                'wrapper' => array('width' => 60),
            ),
            array(
                'key' => 'field_s_p3_2_notes',
                'label' => 'Product 2 scent notes',
                'name' => 'allscented_ai_p3_2_notes',
                'type' => 'textarea',
                'default_value' => 'Fig, black tea, leather — contemplative depths.',
                'rows' => 2,
                'new_lines' => 'br',
                'wrapper' => array('width' => 100),
            ),
            array(
                'key' => 'field_s_p3_2_price',
                'label' => 'Product 2 price',
                'name' => 'allscented_ai_p3_2_price',
                'type' => 'text',
                'default_value' => '$155.00',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'field_s_p3_2_why',
                'label' => 'Product 2 WHY THIS MATCHES YOU',
                'name' => 'allscented_ai_p3_2_why',
                'type' => 'textarea',
                'default_value' => 'The fig and black tea evoke quiet afternoons with a book — perfect for the introspective season you\'re in. Leather adds a grounded, sensual touch.',
                'rows' => 3,
                'new_lines' => 'br',
                'wrapper' => array('width' => 100),
            ),
            array(
                'key' => 'field_s_p3_2_btn',
                'label' => 'Product 2 button text',
                'name' => 'allscented_ai_p3_2_btn',
                'type' => 'text',
                'default_value' => 'View on Amazon',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'field_s_p3_3_img',
                'label' => 'Product 3 image',
                'name' => 'allscented_ai_p3_3_img',
                'type' => 'image',
                'return_format' => 'array',
                'preview_size' => 'medium',
                'instructions' => 'Upload an image or paste an image URL (the preview updates automatically).',
                'default_value' => '40',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'field_s_p3_3_name',
                'label' => 'Product 3 name',
                'name' => 'allscented_ai_p3_3_name',
                'type' => 'text',
                'default_value' => 'Pear & Freesia',
                'wrapper' => array('width' => 60),
            ),
            array(
                'key' => 'field_s_p3_3_notes',
                'label' => 'Product 3 scent notes',
                'name' => 'allscented_ai_p3_3_notes',
                'type' => 'textarea',
                'default_value' => 'Pear, freesia, white cedar — fresh and approachable.',
                'rows' => 2,
                'new_lines' => 'br',
                'wrapper' => array('width' => 100),
            ),
            array(
                'key' => 'field_s_p3_3_price',
                'label' => 'Product 3 price',
                'name' => 'allscented_ai_p3_3_price',
                'type' => 'text',
                'default_value' => '$75.00',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'field_s_p3_3_why',
                'label' => 'Product 3 WHY THIS MATCHES YOU',
                'name' => 'allscented_ai_p3_3_why',
                'type' => 'textarea',
                'default_value' => 'A great entry point if you\'re not ready to commit to a heavy scent. Bright, uplifting, and effortless — like a gentle nudge toward joy on grey days.',
                'rows' => 3,
                'new_lines' => 'br',
                'wrapper' => array('width' => 100),
            ),
            array(
                'key' => 'field_s_p3_3_btn',
                'label' => 'Product 3 button text',
                'name' => 'allscented_ai_p3_3_btn',
                'type' => 'text',
                'default_value' => 'View on Amazon',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'tab_ai_bottom_cta',
                'label' => 'Bottom CTA',
                'type' => 'tab',
            ),
            array(
                'key' => 'field_s_cta_title',
                'label' => 'CTA heading',
                'name' => 'allscented_ai_cta_title',
                'type' => 'text',
                'default_value' => 'Not sure where to start?',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'field_s_cta_desc',
                'label' => 'CTA body',
                'name' => 'allscented_ai_cta_desc',
                'type' => 'textarea',
                'default_value' => 'Tell us a little about yourself — your mood, your curiosity, or your business. One of our guides will find the perfect match.',
                'rows' => 2,
                'new_lines' => 'br',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'field_ai_digital_tab',
                'label' => 'Digital humans & conversations (upload avatars, edit copy)',
                'type' => 'tab',
            ),
            array(
                'key' => 'field_ai_g1_avatar',
                'label' => 'Advisor 1 avatar (digital human)',
                'name' => 'allscented_ai_g1_avatar',
                'type' => 'image',
                'instructions' => 'Replaces the default icon when uploaded; use a square image, auto-cropped to a circle.',
                'return_format' => 'url',
                'preview_size' => 'medium',
                'library' => 'all',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'field_ai_g1_role',
                'label' => 'Advisor 1 role label',
                'name' => 'allscented_ai_g1_role',
                'type' => 'text',
                'default_value' => 'AI SCENT THERAPIST · LUNÁ',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'field_ai_g1_shortname',
                'label' => 'Advisor 1 short name',
                'name' => 'allscented_ai_g1_shortname',
                'type' => 'text',
                'default_value' => 'Luná',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'field_ai_g1_cta',
                'label' => 'Advisor 1 button text',
                'name' => 'allscented_ai_g1_cta',
                'type' => 'text',
                'default_value' => 'SHARE YOUR MOOD',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'field_ai_g2_avatar',
                'label' => 'Advisor 2 avatar (digital human)',
                'name' => 'allscented_ai_g2_avatar',
                'type' => 'image',
                'instructions' => 'Replaces the default icon when uploaded; use a square image, auto-cropped to a circle.',
                'return_format' => 'url',
                'preview_size' => 'medium',
                'library' => 'all',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'field_ai_g2_role',
                'label' => 'Advisor 2 role label',
                'name' => 'allscented_ai_g2_role',
                'type' => 'text',
                'default_value' => 'AI SCENT FORTUNE TELLER · ECHO',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'field_ai_g2_shortname',
                'label' => 'Advisor 2 short name',
                'name' => 'allscented_ai_g2_shortname',
                'type' => 'text',
                'default_value' => 'Echo',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'field_ai_g2_cta',
                'label' => 'Advisor 2 button text',
                'name' => 'allscented_ai_g2_cta',
                'type' => 'text',
                'default_value' => 'CAST YOUR FORTUNE',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'field_ai_g3_avatar',
                'label' => 'Advisor 3 avatar (digital human)',
                'name' => 'allscented_ai_g3_avatar',
                'type' => 'image',
                'instructions' => 'Replaces the default icon when uploaded; use a square image, auto-cropped to a circle.',
                'return_format' => 'url',
                'preview_size' => 'medium',
                'library' => 'all',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'field_ai_g3_role',
                'label' => 'Advisor 3 role label',
                'name' => 'allscented_ai_g3_role',
                'type' => 'text',
                'default_value' => 'SCENT MEMORY CONSULTANT · SAGE',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'field_ai_g3_shortname',
                'label' => 'Advisor 3 short name',
                'name' => 'allscented_ai_g3_shortname',
                'type' => 'text',
                'default_value' => 'Sage',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'field_ai_g3_cta',
                'label' => 'Advisor 3 button text',
                'name' => 'allscented_ai_g3_cta',
                'type' => 'text',
                'default_value' => 'REQUEST CONSULTATION',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'field_ai_chat_user',
                'label' => 'Chat — user avatar (Alice)',
                'name' => 'allscented_ai_chat_user_avatar',
                'type' => 'image',
                'instructions' => 'Shared across all three chat previews; use a square image at least 100x100.',
                'return_format' => 'url',
                'preview_size' => 'medium',
                'library' => 'all',
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_ai_chat_g1',
                'label' => 'Chat — Luná avatar',
                'name' => 'allscented_ai_chat_g1_avatar',
                'type' => 'image',
                'instructions' => 'Advisor avatar in the chat preview',
                'return_format' => 'url',
                'preview_size' => 'medium',
                'library' => 'all',
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_ai_chat_g2',
                'label' => 'Chat — Echo avatar',
                'name' => 'allscented_ai_chat_g2_avatar',
                'type' => 'image',
                'instructions' => 'Advisor avatar in the chat preview',
                'return_format' => 'url',
                'preview_size' => 'medium',
                'library' => 'all',
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_ai_chat_g3',
                'label' => 'Chat — Sage avatar',
                'name' => 'allscented_ai_chat_g3_avatar',
                'type' => 'image',
                'instructions' => 'Advisor avatar in the chat preview',
                'return_format' => 'url',
                'preview_size' => 'medium',
                'library' => 'all',
                'wrapper' => array('width' => 25),
            ),
            array(
                'key' => 'field_ai_cases_tab',
                'label' => 'Sample consultation cards',
                'type' => 'tab',
            ),
            array(
                'key' => 'field_ai_case1_avatar',
                'label' => 'Case 1 avatar',
                'name' => 'allscented_ai_case1_avatar',
                'type' => 'image',
                'instructions' => 'Healer sample card avatar',
                'return_format' => 'url',
                'preview_size' => 'medium',
                'library' => 'all',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'field_ai_case1_label',
                'label' => 'Case 1 label',
                'name' => 'allscented_ai_case1_label',
                'type' => 'text',
                'default_value' => 'AI SCENT THERAPIST',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'field_ai_case1_pct',
                'label' => 'Case 1 synthesis',
                'name' => 'allscented_ai_case1_pct',
                'type' => 'text',
                'default_value' => '96% SYNTHESIS',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'field_ai_case1_title',
                'label' => 'Case 1 title',
                'name' => 'allscented_ai_case1_title',
                'type' => 'text',
                'default_value' => '"You need to feel held."',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'field_ai_case1_summary',
                'label' => 'Case 1 summary text',
                'name' => 'allscented_ai_case1_summary',
                'type' => 'textarea',
                'default_value' => 'After our conversation, I know you need something soft, warm, and tender. Chamomile to soothe. Rice steam to comfort. Lavender to release. A fragrance that stays close to the skin — like a cashmere blanket, not a spotlight.',
                'rows' => 3,
                'new_lines' => 'br',
                'wrapper' => array('width' => 100),
            ),
            array(
                'key' => 'field_ai_case2_avatar',
                'label' => 'Case 2 avatar',
                'name' => 'allscented_ai_case2_avatar',
                'type' => 'image',
                'instructions' => 'Mystic sample card avatar',
                'return_format' => 'url',
                'preview_size' => 'medium',
                'library' => 'all',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'field_ai_case2_label',
                'label' => 'Case 2 label',
                'name' => 'allscented_ai_case2_label',
                'type' => 'text',
                'default_value' => 'AI SCENT FORTUNE TELLER · ECHO',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'field_ai_case2_pct',
                'label' => 'Case 2 synthesis',
                'name' => 'allscented_ai_case2_pct',
                'type' => 'text',
                'default_value' => '92% SYNTHESIS',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'field_ai_case2_title',
                'label' => 'Case 2 title',
                'name' => 'allscented_ai_case2_title',
                'type' => 'text',
                'default_value' => '"The universe whispers in amber."',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'field_ai_case2_summary',
                'label' => 'Case 2 summary text',
                'name' => 'allscented_ai_case2_summary',
                'type' => 'textarea',
                'default_value' => 'Your birth chart says you\'re craving transformation under this waning crescent. The cards reveal fire and smoke — but not destruction. A burning away of the old. I see incense. I see oud. I see a fragrance that knows what it means to be both sacred and wild.',
                'rows' => 3,
                'new_lines' => 'br',
                'wrapper' => array('width' => 100),
            ),
            array(
                'key' => 'field_ai_case3_avatar',
                'label' => 'Case 3 avatar',
                'name' => 'allscented_ai_case3_avatar',
                'type' => 'image',
                'instructions' => 'Advisor sample card avatar',
                'return_format' => 'url',
                'preview_size' => 'medium',
                'library' => 'all',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'field_ai_case3_label',
                'label' => 'Case 3 label',
                'name' => 'allscented_ai_case3_label',
                'type' => 'text',
                'default_value' => 'SCENT MEMORY CONSULTANT · SAGE',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'field_ai_case3_pct',
                'label' => 'Case 3 synthesis',
                'name' => 'allscented_ai_case3_pct',
                'type' => 'text',
                'default_value' => '88% SYNTHESIS',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'field_ai_case3_title',
                'label' => 'Case 3 title',
                'name' => 'allscented_ai_case3_title',
                'type' => 'text',
                'default_value' => '"Your brand needs a signature."',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'field_ai_case3_summary',
                'label' => 'Case 3 summary text',
                'name' => 'allscented_ai_case3_summary',
                'type' => 'textarea',
                'default_value' => 'You described a boutique hotel in Dali with 12 rooms, whitewashed walls, and a courtyard full of jasmine. Based on 3 case studies with similar spatial profiles, I recommend an adaptive scent system: calming jasmine-green tea for the rooms, a crisp petrichor-ozone for the lobby, and warm sandalwood for the lounge.',
                'rows' => 3,
                'new_lines' => 'br',
                'wrapper' => array('width' => 100),
            ),
        ),
        'location' => array(
            array(
                array(
                    'param' => 'page_template',
                    'operator' => '==',
                    'value' => 'page-ai-synthesis.php',
                ),
            ),
            array(
                array(
                    'param' => 'page',
                    'operator' => '==',
                    'value' => 'ai-synthesis',
                ),
            ),
        ),
        'menu_order' => 0,
        'position' => 'acf_after_title',
        'style' => 'default',
        'label_placement' => 'top',
        'instruction_placement' => 'label',
        'active' => true,
    ));

}

if (function_exists('acf_add_local_field_group')) {

    acf_add_local_field_group(array(
        'key' => 'group_allscented_product',
        'title' => 'Product Page Details',
        'fields' => array(
            array(
                'key' => 'tab_product_media',
                'label' => 'Media & Chips',
                'type' => 'tab',
            ),
            array(
                'key' => 'field_product_video_url',
                'label' => 'Product Video URL',
                'name' => 'product_video_url',
                'type' => 'url',
                'instructions' => 'Optional MP4/WebM URL. When filled, the main media panel shows a video with the featured image as poster; leave empty to use the WooCommerce featured image.',
                'wrapper' => array('width' => 100),
            ),
            array(
                'key' => 'field_product_video_label',
                'label' => 'Video Preview Label',
                'name' => 'product_video_label',
                'type' => 'text',
                'default_value' => 'Cinematic Preview',
                'instructions' => 'Visible label shown over the main media when a product video is provided.',
                'wrapper' => array('width' => 100),
            ),
            array(
                'key' => 'field_product_chip_for',
                'label' => 'Chip: For',
                'name' => 'product_chip_for',
                'type' => 'text',
                'instructions' => 'Example: Personal. Rendered as "For Personal" when filled.',
                'wrapper' => array('width' => 33),
            ),
            array(
                'key' => 'field_product_chip_mood',
                'label' => 'Chip: Mood',
                'name' => 'product_chip_mood',
                'type' => 'text',
                'instructions' => 'Example: Serene. Rendered as "Mood: Serene".',
                'wrapper' => array('width' => 33),
            ),
            array(
                'key' => 'field_product_chip_scene',
                'label' => 'Chip: Scene',
                'name' => 'product_chip_scene',
                'type' => 'text',
                'instructions' => 'Example: Digital Sunrise. Rendered as "Scene: Digital Sunrise".',
                'wrapper' => array('width' => 34),
            ),
            array(
                'key' => 'tab_product_journey',
                'label' => 'The Olfactory Journey',
                'type' => 'tab',
            ),
            array(
                'key' => 'field_product_journey_title',
                'label' => 'Section Title',
                'name' => 'product_journey_title',
                'type' => 'text',
                'default_value' => 'The Olfactory Journey',
                'wrapper' => array('width' => 100),
            ),
            array(
                'key' => 'field_product_journey_intro',
                'label' => 'Section Intro',
                'name' => 'product_journey_intro',
                'type' => 'textarea',
                'default_value' => 'A technical synthesis of atmospheric elements and engineered botanical compounds, unfolding in three precise acts.',
                'rows' => 3,
                'wrapper' => array('width' => 100),
            ),
            array(
                'key' => 'field_product_journey_stage_1',
                'label' => 'Stage 1 — Label',
                'name' => 'product_journey_stage_1',
                'type' => 'text',
            ),
            array(
                'key' => 'field_product_journey_notes_1',
                'label' => 'Stage 1 — Notes',
                'name' => 'product_journey_notes_1',
                'type' => 'textarea',
                'rows' => 4,
            ),
            array(
                'key' => 'field_product_journey_icon_1',
                'label' => 'Stage 1 — Icon',
                'name' => 'product_journey_icon_1',
                'type' => 'text',
            ),
            array(
                'key' => 'field_product_journey_label_1',
                'label' => 'Stage 1 — Notes Label',
                'name' => 'product_journey_label_1',
                'type' => 'text',
                'instructions' => 'Leave stage + notes empty to hide this card.',
            ),
            array(
                'key' => 'field_product_journey_stage_2',
                'label' => 'Stage 2 — Label',
                'name' => 'product_journey_stage_2',
                'type' => 'text',
            ),
            array(
                'key' => 'field_product_journey_notes_2',
                'label' => 'Stage 2 — Notes',
                'name' => 'product_journey_notes_2',
                'type' => 'textarea',
                'rows' => 4,
            ),
            array(
                'key' => 'field_product_journey_icon_2',
                'label' => 'Stage 2 — Icon',
                'name' => 'product_journey_icon_2',
                'type' => 'text',
            ),
            array(
                'key' => 'field_product_journey_label_2',
                'label' => 'Stage 2 — Notes Label',
                'name' => 'product_journey_label_2',
                'type' => 'text',
                'instructions' => 'Leave stage + notes empty to hide this card.',
            ),
            array(
                'key' => 'field_product_journey_stage_3',
                'label' => 'Stage 3 — Label',
                'name' => 'product_journey_stage_3',
                'type' => 'text',
            ),
            array(
                'key' => 'field_product_journey_notes_3',
                'label' => 'Stage 3 — Notes',
                'name' => 'product_journey_notes_3',
                'type' => 'textarea',
                'rows' => 4,
            ),
            array(
                'key' => 'field_product_journey_icon_3',
                'label' => 'Stage 3 — Icon',
                'name' => 'product_journey_icon_3',
                'type' => 'text',
            ),
            array(
                'key' => 'field_product_journey_label_3',
                'label' => 'Stage 3 — Notes Label',
                'name' => 'product_journey_label_3',
                'type' => 'text',
                'instructions' => 'Leave stage + notes empty to hide this card.',
            ),
            array(
                'key' => 'tab_product_scenarios',
                'label' => 'Atmospheric Resonance',
                'type' => 'tab',
            ),
            array(
                'key' => 'field_product_scenarios_title',
                'label' => 'Section Title',
                'name' => 'product_scenarios_title',
                'type' => 'text',
                'default_value' => 'Atmospheric Resonance',
                'wrapper' => array('width' => 100),
            ),
            array(
                'key' => 'field_product_scenarios_intro',
                'label' => 'Section Intro',
                'name' => 'product_scenarios_intro',
                'type' => 'textarea',
                'default_value' => 'Curated environments where the fragrance achieves maximum sensory impact.',
                'rows' => 3,
                'wrapper' => array('width' => 100),
            ),
            array(
                'key' => 'field_product_scenarios_image_1',
                'label' => 'Scenario 1 — Image',
                'name' => 'product_scenarios_image_1',
                'type' => 'image',
                'return_format' => 'array',
                'preview_size' => 'medium',
            ),
            array(
                'key' => 'field_product_scenarios_title_1',
                'label' => 'Scenario 1 — Title',
                'name' => 'product_scenarios_title_1',
                'type' => 'text',
            ),
            array(
                'key' => 'field_product_scenarios_desc_1',
                'label' => 'Scenario 1 — Description',
                'name' => 'product_scenarios_desc_1',
                'type' => 'textarea',
                'rows' => 4,
            ),
            array(
                'key' => 'field_product_scenarios_image_2',
                'label' => 'Scenario 2 — Image',
                'name' => 'product_scenarios_image_2',
                'type' => 'image',
                'return_format' => 'array',
                'preview_size' => 'medium',
            ),
            array(
                'key' => 'field_product_scenarios_title_2',
                'label' => 'Scenario 2 — Title',
                'name' => 'product_scenarios_title_2',
                'type' => 'text',
            ),
            array(
                'key' => 'field_product_scenarios_desc_2',
                'label' => 'Scenario 2 — Description',
                'name' => 'product_scenarios_desc_2',
                'type' => 'textarea',
                'rows' => 4,
            ),
            array(
                'key' => 'tab_product_dna',
                'label' => 'Product DNA',
                'type' => 'tab',
            ),
            array(
                'key' => 'field_product_dna_title',
                'label' => 'Section Title',
                'name' => 'product_dna_title',
                'type' => 'text',
                'default_value' => 'Product DNA',
                'wrapper' => array('width' => 100),
            ),
            array(
                'key' => 'field_product_dna_intro',
                'label' => 'Section Intro',
                'name' => 'product_dna_intro',
                'type' => 'textarea',
                'default_value' => 'What makes this formulation distinctive.',
                'rows' => 3,
                'wrapper' => array('width' => 100),
            ),
            array(
                'key' => 'field_product_dna_icon_1',
                'label' => 'DNA 1 — Icon',
                'name' => 'product_dna_icon_1',
                'type' => 'text',
            ),
            array(
                'key' => 'field_product_dna_title_1',
                'label' => 'DNA 1 — Title',
                'name' => 'product_dna_title_1',
                'type' => 'text',
            ),
            array(
                'key' => 'field_product_dna_desc_1',
                'label' => 'DNA 1 — Description',
                'name' => 'product_dna_desc_1',
                'type' => 'textarea',
                'rows' => 3,
            ),
            array(
                'key' => 'field_product_dna_icon_2',
                'label' => 'DNA 2 — Icon',
                'name' => 'product_dna_icon_2',
                'type' => 'text',
            ),
            array(
                'key' => 'field_product_dna_title_2',
                'label' => 'DNA 2 — Title',
                'name' => 'product_dna_title_2',
                'type' => 'text',
            ),
            array(
                'key' => 'field_product_dna_desc_2',
                'label' => 'DNA 2 — Description',
                'name' => 'product_dna_desc_2',
                'type' => 'textarea',
                'rows' => 3,
            ),
            array(
                'key' => 'field_product_dna_icon_3',
                'label' => 'DNA 3 — Icon',
                'name' => 'product_dna_icon_3',
                'type' => 'text',
            ),
            array(
                'key' => 'field_product_dna_title_3',
                'label' => 'DNA 3 — Title',
                'name' => 'product_dna_title_3',
                'type' => 'text',
            ),
            array(
                'key' => 'field_product_dna_desc_3',
                'label' => 'DNA 3 — Description',
                'name' => 'product_dna_desc_3',
                'type' => 'textarea',
                'rows' => 3,
            ),
            array(
                'key' => 'tab_product_specs',
                'label' => 'Technical Specs',
                'type' => 'tab',
            ),
            array(
                'key' => 'field_product_specs_title',
                'label' => 'Section Title',
                'name' => 'product_specs_title',
                'type' => 'text',
                'default_value' => 'Technical Specs',
                'wrapper' => array('width' => 100),
            ),
            array(
                'key' => 'field_product_specs_label_1',
                'label' => 'Spec 1 — Label',
                'name' => 'product_specs_label_1',
                'type' => 'text',
            ),
            array(
                'key' => 'field_product_specs_value_1',
                'label' => 'Spec 1 — Value',
                'name' => 'product_specs_value_1',
                'type' => 'text',
            ),
            array(
                'key' => 'field_product_specs_label_2',
                'label' => 'Spec 2 — Label',
                'name' => 'product_specs_label_2',
                'type' => 'text',
            ),
            array(
                'key' => 'field_product_specs_value_2',
                'label' => 'Spec 2 — Value',
                'name' => 'product_specs_value_2',
                'type' => 'text',
            ),
            array(
                'key' => 'field_product_specs_label_3',
                'label' => 'Spec 3 — Label',
                'name' => 'product_specs_label_3',
                'type' => 'text',
            ),
            array(
                'key' => 'field_product_specs_value_3',
                'label' => 'Spec 3 — Value',
                'name' => 'product_specs_value_3',
                'type' => 'text',
            ),
            array(
                'key' => 'field_product_specs_label_4',
                'label' => 'Spec 4 — Label',
                'name' => 'product_specs_label_4',
                'type' => 'text',
            ),
            array(
                'key' => 'field_product_specs_value_4',
                'label' => 'Spec 4 — Value',
                'name' => 'product_specs_value_4',
                'type' => 'text',
            ),
            array(
                'key' => 'field_product_specs_label_5',
                'label' => 'Spec 5 — Label',
                'name' => 'product_specs_label_5',
                'type' => 'text',
            ),
            array(
                'key' => 'field_product_specs_value_5',
                'label' => 'Spec 5 — Value',
                'name' => 'product_specs_value_5',
                'type' => 'text',
            ),
            array(
                'key' => 'tab_product_stitch',
                'label' => 'Stitch template only',
                'type' => 'tab',
            ),
            array(
                'key' => 'field_product_use_stitch',
                'label' => 'Use Stitch template for product page',
                'name' => 'product_use_stitch',
                'type' => 'true_false',
                'instructions' => 'When enabled, this product page renders with the Stitch design instead of the default single-product template.',
                'default_value' => 0,
                'ui' => 1,
                'wrapper' => array('width' => 100),
            ),
            array(
                'key' => 'field_product_size_note',
                'label' => 'Size Note',
                'name' => 'product_size_note',
                'type' => 'text',
                'instructions' => 'Optional text shown beside the price, e.g. / 50ml Extrait de Parfum.',
                'wrapper' => array('width' => 100),
            ),
            array(
                'key' => 'field_product_philosophy_title',
                'label' => 'Brand Philosophy Title',
                'name' => 'product_philosophy_title',
                'type' => 'text',
                'default_value' => 'Brand Philosophy',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'field_product_philosophy_text',
                'label' => 'Brand Philosophy Text',
                'name' => 'product_philosophy_text',
                'type' => 'textarea',
                'rows' => 4,
                'wrapper' => array('width' => 100),
            ),
            array(
                'key' => 'field_product_soul_title',
                'label' => 'The Soul Title',
                'name' => 'product_soul_title',
                'type' => 'text',
                'instructions' => 'Leave empty to use "The Soul of [product name]".',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'field_product_soul_text',
                'label' => 'The Soul Text',
                'name' => 'product_soul_text',
                'type' => 'textarea',
                'rows' => 4,
                'wrapper' => array('width' => 100),
            ),
            array(
                'key' => 'field_product_specs_footer',
                'label' => 'Technical Specs Footer',
                'name' => 'product_specs_footer',
                'type' => 'text',
                'default_value' => '',
                'instructions' => 'Optional caption below Technical Specs, e.g. Matched via AuraNet. Hidden when empty.',
                'wrapper' => array('width' => 100),
            ),
        ),
        'location' => array(
            array(
                array(
                    'param' => 'post_type',
                    'operator' => '==',
                    'value' => 'product',
                ),
            ),
        ),
        'menu_order' => 5,
        'position' => 'acf_after_title',
        'style' => 'default',
        'label_placement' => 'top',
        'instruction_placement' => 'label',
        'active' => true,
    ));

    acf_add_local_field_group(array(
        'key' => 'group_allscented_contact',
        'title' => 'Contact Page',
        'fields' => array(
            array(
                'key' => 'field_contact_label',
                'label' => 'Hero Label',
                'name' => 'allscented_contact_label',
                'type' => 'text',
                'default_value' => 'GET IN TOUCH',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'field_contact_heading',
                'label' => 'Heading',
                'name' => 'allscented_contact_heading',
                'type' => 'text',
                'default_value' => 'Contact',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'field_contact_intro',
                'label' => 'Intro',
                'name' => 'allscented_contact_intro',
                'type' => 'textarea',
                'default_value' => 'Questions about our fragrances, orders, or collaborations — we\'d love to hear from you.',
                'rows' => 3,
                'wrapper' => array('width' => 100),
            ),
            array(
                'key' => 'field_contact_info_label',
                'label' => 'Contact Details Label',
                'name' => 'allscented_contact_info_label',
                'type' => 'text',
                'default_value' => 'CONTACT DETAILS',
                'wrapper' => array('width' => 100),
            ),
            array(
                'key' => 'field_contact_email',
                'label' => 'Email',
                'name' => 'allscented_contact_email',
                'type' => 'email',
                'default_value' => 'info@allscented.com',
                'wrapper' => array('width' => 100),
            ),
            array(
                'key' => 'field_contact_phone',
                'label' => 'Phone',
                'name' => 'allscented_contact_phone',
                'type' => 'text',
                'default_value' => '+852 46090901',
                'wrapper' => array('width' => 100),
            ),
            array(
                'key' => 'field_contact_address',
                'label' => 'Address',
                'name' => 'allscented_contact_address',
                'type' => 'textarea',
                'rows' => 3,
                'wrapper' => array('width' => 100),
            ),
            array(
                'key' => 'field_contact_image',
                'label' => 'Contact Image',
                'name' => 'allscented_contact_image',
                'type' => 'image',
                'return_format' => 'url',
                'preview_size' => 'medium',
                'wrapper' => array('width' => 100),
            ),
            array(
                'key' => 'field_contact_form_label',
                'label' => 'Form Heading',
                'name' => 'allscented_contact_form_label',
                'type' => 'text',
                'default_value' => 'SEND A MESSAGE',
                'wrapper' => array('width' => 100),
            ),
            array(
                'key' => 'field_contact_form_intro',
                'label' => 'Form Intro',
                'name' => 'allscented_contact_form_intro',
                'type' => 'textarea',
                'default_value' => '',
                'rows' => 2,
                'wrapper' => array('width' => 100),
            ),
            array(
                'key' => 'field_contact_name_label',
                'label' => 'Name Field Label',
                'name' => 'allscented_contact_name_label',
                'type' => 'text',
                'default_value' => 'Name',
                'wrapper' => array('width' => 33),
            ),
            array(
                'key' => 'field_contact_email_label',
                'label' => 'Email Field Label',
                'name' => 'allscented_contact_email_label',
                'type' => 'text',
                'default_value' => 'Email',
                'wrapper' => array('width' => 34),
            ),
            array(
                'key' => 'field_contact_message_label',
                'label' => 'Message Field Label',
                'name' => 'allscented_contact_message_label',
                'type' => 'text',
                'default_value' => 'Message',
                'wrapper' => array('width' => 33),
            ),
            array(
                'key' => 'field_contact_submit_label',
                'label' => 'Submit Button Label',
                'name' => 'allscented_contact_submit_label',
                'type' => 'text',
                'default_value' => 'Send Message',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'field_contact_success_message',
                'label' => 'Success Message',
                'name' => 'allscented_contact_success_message',
                'type' => 'text',
                'default_value' => 'Thank you. Your message has been sent.',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'field_contact_error_message',
                'label' => 'Error Message',
                'name' => 'allscented_contact_error_message',
                'type' => 'text',
                'default_value' => 'Sorry, your message could not be sent. Please try again.',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'field_contact_facebook',
                'label' => 'Facebook URL',
                'name' => 'allscented_contact_facebook_url',
                'type' => 'url',
                'wrapper' => array('width' => 50),
            ),
            array(
                'key' => 'field_contact_instagram',
                'label' => 'Instagram URL',
                'name' => 'allscented_contact_instagram_url',
                'type' => 'url',
                'wrapper' => array('width' => 50),
            ),
        ),
        'location' => array(
            array(
                array(
                    'param' => 'page_template',
                    'operator' => '==',
                    'value' => 'page-contact.php',
                ),
            ),
            array(
                array(
                    'param' => 'page',
                    'operator' => '==',
                    'value' => 'contact',
                ),
            ),
        ),
        'menu_order' => 5,
        'position' => 'acf_after_title',
        'style' => 'default',
        'label_placement' => 'top',
        'instruction_placement' => 'label',
        'active' => true,
    ));

}

// ============================================
// Contact form handler
// ============================================
add_action('admin_post_allscented_contact', 'allscented_handle_contact_form');
add_action('admin_post_nopriv_allscented_contact', 'allscented_handle_contact_form');
function allscented_handle_contact_form() {
    if (!isset($_POST['allscented_contact_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['allscented_contact_nonce'])), 'allscented_contact_action')) {
        allscented_contact_redirect('failed');
    }

    $honeypot = isset($_POST['allscented_website']) ? sanitize_text_field(wp_unslash($_POST['allscented_website'])) : '';
    if ($honeypot !== '') {
        allscented_contact_redirect('success');
    }

    $name    = isset($_POST['allscented_name']) ? sanitize_text_field(wp_unslash($_POST['allscented_name'])) : '';
    $email   = isset($_POST['allscented_email']) ? sanitize_email(wp_unslash($_POST['allscented_email'])) : '';
    $message = isset($_POST['allscented_message']) ? sanitize_textarea_field(wp_unslash($_POST['allscented_message'])) : '';

    if ($name === '' || $email === '' || $message === '' || !is_email($email)) {
        allscented_contact_redirect('failed');
    }

    $to = 'info@allscented.com';
    $subject = '[AllScented] New form submission - ' . $name;
    $body = "Name: " . $name . "\nEmail: " . $email . "\n\nMessage:\n" . $message;
    $headers = array(
        'Reply-To: ' . $name . ' <' . $email . '>',
        'Content-Type: text/plain; charset=UTF-8',
    );

    $GLOBALS['allscented_contact_mail_context'] = 'wp_mail failed for info@allscented.com';
    $sent = wp_mail($to, $subject, $body, $headers);
    unset($GLOBALS['allscented_contact_mail_context']);
    allscented_contact_redirect($sent ? 'success' : 'failed');
}

add_action('wp_mail_failed', 'allscented_log_contact_mail_failure');
function allscented_log_contact_mail_failure($wp_error) {
    if (empty($GLOBALS['allscented_contact_mail_context'])) {
        return;
    }

    error_log('[AllScented Contact Form] ' . $GLOBALS['allscented_contact_mail_context'] . ': ' . $wp_error->get_error_message());
}

function allscented_contact_redirect($status) {
    $url = wp_get_referer();
    if (!$url) {
        $url = home_url('/contact/');
    }
    wp_safe_redirect(add_query_arg('contact_status', $status, $url));
    exit;
}


// ============================================
// Page Templates Registration
// ============================================
function allscented_page_templates($templates) {
    $templates['page-the-atelier.php'] = 'The Atelier';
    $templates['page-ai-synthesis.php'] = 'AI Synthesis';
    $templates['page-archive.php'] = 'Journal';
    $templates['page-contact.php'] = 'Contact';
    return $templates;
}
add_filter('theme_page_templates', 'allscented_page_templates');

function allscented_template_include($template) {
    if (is_page_template('page-the-atelier.php')) {
        $new = locate_template(array('page-the-atelier.php'));
        if ($new) return $new;
    }
    if (is_page_template('page-ai-synthesis.php')) {
        $new = locate_template(array('page-ai-synthesis.php'));
        if ($new) return $new;
    }
    if (is_home() && !is_front_page()) {
        $new = locate_template(array('page-archive.php'));
        if ($new) return $new;
    }
    if (is_page_template('page-archive.php')) {
        $new = locate_template(array('page-archive.php'));
        if ($new) return $new;
    }
    if (is_page_template('page-contact.php')) {
        $new = locate_template(array('page-contact.php'));
        if ($new) return $new;
    }
    return $template;
}
add_filter('template_include', 'allscented_template_include');

// ============================================
// WooCommerce 产品详情页模板切换 (?tpl=stitch)
// ============================================
add_filter('woocommerce_locate_template', function($template, $template_name, $template_path) {
    if ($template_name !== 'single-product.php') return $template;
    if (!isset($_GET['tpl']) || $_GET['tpl'] !== 'stitch') return $template;
    $stitch = locate_template('woocommerce/single-product-stitch.php');
    return $stitch ? $stitch : $template;
}, 10, 3);

// ============================================
// 页眉 / 页脚 可视化编辑（外观 → 自定义）
// ============================================
add_action('customize_register', 'allscented_customize_register');
function allscented_customize_register($wp_customize) {
    // —— 页眉设置 ——
    $wp_customize->add_section('allscented_header_settings', array(
        'title'    => 'Header settings',
        'priority' => 30,
    ));
    $wp_customize->add_setting('allscented_header_logo', array(
        'default'           => '',
        'sanitize_callback' => 'esc_url_raw',
    ));
    $wp_customize->add_control(new WP_Customize_Image_Control($wp_customize, 'allscented_header_logo', array(
        'label'       => 'Header logo image',
        'description' => 'Replaces the default logo when uploaded (transparent PNG, about 30px tall). Leave empty to use the default logo / brand text.',
        'section'     => 'allscented_header_settings',
    )));
    $wp_customize->add_setting('allscented_brand_text', array(
        'default'           => 'ALLSCENTED',
        'sanitize_callback' => 'sanitize_text_field',
    ));
    $wp_customize->add_control('allscented_brand_text', array(
        'label'   => 'Brand text (shown when no logo image is set)',
        'section' => 'allscented_header_settings',
        'type'    => 'text',
    ));

    // —— 页脚设置 ——
    $wp_customize->add_section('allscented_footer_settings', array(
        'title'    => 'Footer settings',
        'priority' => 31,
    ));
    $wp_customize->add_setting('allscented_footer_logo', array(
        'default'           => '',
        'sanitize_callback' => 'esc_url_raw',
    ));
    $wp_customize->add_control(new WP_Customize_Image_Control($wp_customize, 'allscented_footer_logo', array(
        'label'       => 'Footer logo image',
        'description' => 'Transparent PNG, about 24px tall. Leave empty to reuse the header logo / brand text.',
        'section'     => 'allscented_footer_settings',
    )));
    $wp_customize->add_setting('allscented_footer_tagline', array(
        'default'           => 'Digital Whisper with Fragrance',
        'sanitize_callback' => 'sanitize_textarea_field',
    ));
    $wp_customize->add_control('allscented_footer_tagline', array(
        'label'   => 'Footer tagline',
        'section' => 'allscented_footer_settings',
        'type'    => 'textarea',
    ));
    $wp_customize->add_setting('allscented_footer_copyright', array(
        'default'           => 'ALLSCENTED — ALL RIGHTS RESERVED',
        'sanitize_callback' => 'sanitize_text_field',
    ));
    $wp_customize->add_control('allscented_footer_copyright', array(
        'label'   => 'Copyright text (© year added automatically)',
        'section' => 'allscented_footer_settings',
        'type'    => 'text',
    ));
}

// ============================================
// Journal Cover AJAX Editor
// ============================================
add_action('wp_ajax_allscented_update_cover', 'allscented_ajax_update_cover');
function allscented_ajax_update_cover() {
    check_ajax_referer('allscented_cover_nonce', 'nonce');

    $post_id       = isset($_POST['post_id'])       ? intval($_POST['post_id'])       : 0;
    $attachment_id = isset($_POST['attachment_id']) ? intval($_POST['attachment_id']) : 0;

    if (!$post_id || !$attachment_id) {
        wp_send_json_error(__('Missing post or image ID.', 'allscented'));
    }

    if (!current_user_can('edit_post', $post_id)) {
        wp_send_json_error(__('Permission denied.', 'allscented'));
    }

    $post = get_post($post_id);
    if (!$post || $post->post_type !== 'post') {
        wp_send_json_error(__('Invalid post.', 'allscented'));
    }

    $attachment = get_post($attachment_id);
    if (!$attachment || $attachment->post_type !== 'attachment') {
        wp_send_json_error(__('Invalid attachment.', 'allscented'));
    }

    $result = set_post_thumbnail($post_id, $attachment_id);
    if (!$result) {
        wp_send_json_error(__('Failed to update cover.', 'allscented'));
    }

    $url = wp_get_attachment_image_url($attachment_id, 'large');
    wp_send_json_success(array(
        'url'     => $url,
        'post_id' => $post_id,
    ));
}


if (function_exists('acf_add_local_field_group')) {

    acf_add_local_field_group(array(
        'key' => 'group_allscented_product_related',
        'title' => 'Product Related Section',
        'fields' => array(
            array(
                'key' => 'field_product_related_title',
                'label' => 'Section Title',
                'name' => 'product_related_title',
                'type' => 'text',
                'default_value' => 'You May Also Like',
                'instructions' => 'Heading shown above WooCommerce related products. The whole section stays hidden when no related products exist.',
                'wrapper' => array('width' => 100),
            ),
            array(
                'key' => 'field_product_related_intro',
                'label' => 'Section Intro',
                'name' => 'product_related_intro',
                'type' => 'textarea',
                'default_value' => '',
                'rows' => 3,
                'wrapper' => array('width' => 100),
            ),
        ),
        'location' => array(
            array(
                array(
                    'param' => 'post_type',
                    'operator' => '==',
                    'value' => 'product',
                ),
            ),
        ),
        'menu_order' => 6,
        'position' => 'acf_after_title',
        'style' => 'default',
        'label_placement' => 'top',
        'instruction_placement' => 'label',
        'active' => true,
    ));
}


if (function_exists('acf_add_local_field_group')) {

    acf_add_local_field_group(array(
        'key' => 'group_allscented_stitch_page',
        'title' => 'Stitch Product Page',
        'fields' => array(
            array(
                'key' => 'field_stitch_product',
                'label' => 'Product',
                'name' => 'stitch_product',
                'type' => 'post_object',
                'post_type' => array('product'),
                'return_format' => 'id',
                'allow_null' => 1,
                'instructions' => 'Select the product this page displays, or append ?product=ID to the URL.',
                'wrapper' => array('width' => 100),
            ),
        ),
        'location' => array(
            array(
                array(
                    'param' => 'post_type',
                    'operator' => '==',
                    'value' => 'page',
                ),
            ),
        ),
        'menu_order' => 7,
        'position' => 'acf_after_title',
        'style' => 'default',
        'label_placement' => 'top',
        'instruction_placement' => 'label',
        'active' => true,
    ));
}



// ============================================
// AI Synthesis v2.0 Conversation Engine ACF
// ============================================
if (function_exists('acf_add_local_field_group')) {

    $ai_conv_luna_defaults = array(
        'name' => 'Luná The Healer',
        'role' => 'Clinical Aromatherapist · Intake',
        'greeting' => "Hi, I'm Luná. No formalities here — let's just begin wherever you are. Think of this as a gentle chat over tea: a few easy questions, no right or wrong answers, and together we'll find the scent that truly feels like you.",
        'safety_note' => 'For general wellness use only — please consult a professional if you have specific health concerns.',
        'summary_template' => 'Your synthesis reads {state} energy that peaks {time}. You are craving {craving}, delivered as {format}, with {sensitivity} as your boundary. I am narrowing the shortlist toward a scent ritual that supports your nervous system rather than overpowering it. Why this scent: {why_scent}',
        'why_lines' => "Mechanism: {mechanism}\nMatch: {match}\nRitual: {ritual}",
        'closing' => 'Your intake is complete. I have translated the five signals into a synthesis and product direction. If you want it as a daily ritual, it is here on-site; if not, that is completely fine — the consultation itself has already done its work.',
        'rounds' => array(
            array(
                'question' => 'Intake one: where is your energy right now?',
                'options' => "Racing (overstimulated)\nDragging (depleted)\nNumb (shut down)\nRestless (can't settle)\nEven (balanced)\nCurious (open)",
                'knowledge' => 'Scent can land before you have found words for it. When your mind is racing, one clear note — something green, something citrus — reaches the body faster than a sentence telling yourself to calm down.',
            ),
            array(
                'question' => 'When does this state hit you hardest?',
                'options' => "Morning\nMidday\nLate afternoon\nEvening\nNight\nAll day",
                'knowledge' => 'The same note reads as wake at 8am and as company at 10pm. The hour changes what a smell means.',
            ),
            array(
                'question' => 'What are you craving more of right now?',
                'options' => "Calm\nFocus\nEnergy\nComfort\nGrounding\nEscape\nClarity",
                'knowledge' => 'Calming and lifting notes take different routes: one lowers the volume, the other adds light. Match the route to the craving, not just the label.',
            ),
            array(
                'question' => 'How do you want this scent to live with you?',
                'options' => "A candle ritual\nA constant diffuser\nClose to skin\nIn my space\nOn the go\nA mix",
                'knowledge' => 'Format changes the experience: a candle is a ceremony, a diffuser is an atmosphere, a roller is a companion.',
            ),
            array(
                'question' => 'Last check — any sensitivities or preferences?',
                'options' => "Sensitive to strong scents\nPrefer sweet\nPrefer fresh\nPrefer woody\nNo limits\nSurprise me",
                'knowledge' => 'Good — I will keep it gentle. Essential oils are potent; we always respect your boundaries.',
            ),
        ),
        'mapping' => array(
            'keywords' => 'racing, restless, overstimulated, calm, grounding, comfort, diffuser, constant, candle ritual, evening, night',
            'product' => 'Leopard Glass Candle, Dessert Candle, Leopard Diffuser Vessel, Steel Diffuser Bottle',
            'categories' => 'home, personal',
            'reason' => 'A contained ritual or continuous diffusion supports the nervous system with a gentle, non-demanding scent.',
        ),
    );

    $ai_conv_round_fields = array();
    foreach ($ai_conv_luna_defaults['rounds'] as $ai_i => $ai_round) {
        $ai_conv_round_fields[] = array(
            'key' => 'field_ai_conv_round_num_' . $ai_i,
            'label' => 'Round Number',
            'name' => 'ai_conv_round_num',
            'type' => 'number',
            'default_value' => $ai_i + 1,
            'min' => 1,
            'max' => 10,
            'wrapper' => array('width' => 20),
        );
        $ai_conv_round_fields[] = array(
            'key' => 'field_ai_conv_round_question_' . $ai_i,
            'label' => 'Question',
            'name' => 'ai_conv_round_question',
            'type' => 'textarea',
            'default_value' => $ai_round['question'],
            'rows' => 2,
            'wrapper' => array('width' => 80),
        );
        $ai_conv_round_fields[] = array(
            'key' => 'field_ai_conv_round_options_' . $ai_i,
            'label' => 'Options (one per line)',
            'name' => 'ai_conv_round_options',
            'type' => 'textarea',
            'default_value' => $ai_round['options'],
            'rows' => 5,
            'instructions' => 'One option pill per line. Minimum 2 options per round.',
            'wrapper' => array('width' => 50),
        );
        $ai_conv_round_fields[] = array(
            'key' => 'field_ai_conv_round_knowledge_' . $ai_i,
            'label' => 'Knowledge Drop',
            'name' => 'ai_conv_round_knowledge',
            'type' => 'textarea',
            'default_value' => $ai_round['knowledge'],
            'rows' => 3,
            'wrapper' => array('width' => 50),
        );
    }

    acf_add_local_field_group(array(
        'key' => 'group_ai_conversation_engine',
        'title' => 'AI Synthesis v2.0 Conversation Engine',
        'fields' => array(
            array(
                'key' => 'field_ai_conv_tab_personas',
                'label' => 'Personas & Rounds',
                'type' => 'tab',
            ),
            array(
                'key' => 'field_ai_conv_personas',
                'label' => 'Digital Humans / Personas',
                'name' => 'ai_conv_personas',
                'type' => 'repeater',
                'button_label' => 'Add Persona',
                'layout' => 'block',
                'instructions' => 'Leave empty to use built-in v2.0 defaults. Add one row per persona, choose the ID, then edit rounds and mapping rows.',
                'sub_fields' => array(
                    array(
                        'key' => 'field_ai_conv_persona_id',
                        'label' => 'Persona ID',
                        'name' => 'ai_conv_persona_id',
                        'type' => 'select',
                        'choices' => array(
                            'luna' => 'Luná',
                            'echo' => 'Echo',
                            'sage' => 'Sage',
                        ),
                        'default_value' => 'luna',
                        'wrapper' => array('width' => 30),
                    ),
                    array(
                        'key' => 'field_ai_conv_persona_name',
                        'label' => 'Display Name',
                        'name' => 'ai_conv_persona_name',
                        'type' => 'text',
                        'default_value' => $ai_conv_luna_defaults['name'],
                        'wrapper' => array('width' => 35),
                    ),
                    array(
                        'key' => 'field_ai_conv_persona_role',
                        'label' => 'Role Label',
                        'name' => 'ai_conv_persona_role',
                        'type' => 'text',
                        'default_value' => $ai_conv_luna_defaults['role'],
                        'wrapper' => array('width' => 35),
                    ),
                    array(
                        'key' => 'field_ai_conv_persona_greeting',
                        'label' => 'Greeting',
                        'name' => 'ai_conv_persona_greeting',
                        'type' => 'textarea',
                        'default_value' => $ai_conv_luna_defaults['greeting'],
                        'rows' => 3,
                        'new_lines' => 'br',
                    ),
                    array(
                        'key' => 'field_ai_conv_persona_safety_note',
                        'label' => 'Safety / Boundary Note',
                        'name' => 'ai_conv_persona_safety_note',
                        'type' => 'textarea',
                        'default_value' => $ai_conv_luna_defaults['safety_note'],
                        'rows' => 2,
                        'new_lines' => 'br',
                    ),
                    array(
                        'key' => 'field_ai_conv_persona_summary_template',
                        'label' => 'Summary Template',
                        'name' => 'ai_conv_persona_summary_template',
                        'type' => 'textarea',
                        'default_value' => $ai_conv_luna_defaults['summary_template'],
                        'rows' => 4,
                        'new_lines' => 'br',
                    ),
                    array(
                        'key' => 'field_ai_conv_persona_why_lines',
                        'label' => 'Why This Match (one per line)',
                        'name' => 'ai_conv_persona_why_lines',
                        'type' => 'textarea',
                        'default_value' => $ai_conv_luna_defaults['why_lines'],
                        'rows' => 4,
                        'new_lines' => 'br',
                    ),
                    array(
                        'key' => 'field_ai_conv_persona_closing',
                        'label' => 'Closing Line',
                        'name' => 'ai_conv_persona_closing',
                        'type' => 'textarea',
                        'default_value' => $ai_conv_luna_defaults['closing'],
                        'rows' => 2,
                        'new_lines' => 'br',
                    ),
                    array(
                        'key' => 'field_ai_conv_rounds',
                        'label' => 'Rounds',
                        'name' => 'ai_conv_rounds',
                        'type' => 'repeater',
                        'button_label' => 'Add Round',
                        'layout' => 'block',
                        'sub_fields' => $ai_conv_round_fields,
                    ),
                    array(
                        'key' => 'field_ai_conv_mappings',
                        'label' => 'Keyword → Product Mapping',
                        'name' => 'ai_conv_mappings',
                        'type' => 'repeater',
                        'button_label' => 'Add Mapping',
                        'layout' => 'block',
                        'instructions' => 'Add mapping rows after the built-in fallback is active. The first row prefills Luná default mapping values.',
                        'sub_fields' => array(
                            array(
                                'key' => 'field_ai_conv_mapping_keywords',
                                'label' => 'Keywords (comma-separated)',
                                'name' => 'ai_conv_mapping_keywords',
                                'type' => 'text',
                                'default_value' => $ai_conv_luna_defaults['mapping']['keywords'],
                                'wrapper' => array('width' => 50),
                            ),
                            array(
                                'key' => 'field_ai_conv_mapping_product',
                                'label' => 'Product Name / Slug (comma-separated)',
                                'name' => 'ai_conv_mapping_product',
                                'type' => 'text',
                                'default_value' => $ai_conv_luna_defaults['mapping']['product'],
                                'wrapper' => array('width' => 50),
                            ),
                            array(
                                'key' => 'field_ai_conv_mapping_categories',
                                'label' => 'Fallback Categories (comma-separated)',
                                'name' => 'ai_conv_mapping_categories',
                                'type' => 'text',
                                'default_value' => $ai_conv_luna_defaults['mapping']['categories'],
                                'wrapper' => array('width' => 50),
                            ),
                            array(
                                'key' => 'field_ai_conv_mapping_reason',
                                'label' => 'Recommendation Reason',
                                'name' => 'ai_conv_mapping_reason',
                                'type' => 'textarea',
                                'default_value' => $ai_conv_luna_defaults['mapping']['reason'],
                                'rows' => 2,
                                'wrapper' => array('width' => 50),
                            ),
                        ),
                    ),
                ),
            ),
            array(
                'key' => 'field_ai_conv_tab_affiliates',
                'label' => 'Affiliate Picks',
                'type' => 'tab',
            ),
            array(
                'key' => 'field_ai_conv_affiliates',
                'label' => 'Affiliate Products',
                'name' => 'ai_conv_affiliates',
                'type' => 'repeater',
                'button_label' => 'Add Affiliate',
                'layout' => 'block',
                'instructions' => 'When empty, the result card shows the affiliate empty-state placeholder. All affiliate links open in a new tab with rel noopener nofollow.',
                'sub_fields' => array(
                    array(
                        'key' => 'field_ai_conv_affiliate_name',
                        'label' => 'Name',
                        'name' => 'ai_conv_affiliate_name',
                        'type' => 'text',
                        'wrapper' => array('width' => 50),
                    ),
                    array(
                        'key' => 'field_ai_conv_affiliate_image',
                        'label' => 'Image',
                        'name' => 'ai_conv_affiliate_image',
                        'type' => 'image',
                        'return_format' => 'array',
                        'preview_size' => 'medium',
                        'wrapper' => array('width' => 50),
                    ),
                    array(
                        'key' => 'field_ai_conv_affiliate_price',
                        'label' => 'Price',
                        'name' => 'ai_conv_affiliate_price',
                        'type' => 'text',
                        'wrapper' => array('width' => 33),
                    ),
                    array(
                        'key' => 'field_ai_conv_affiliate_url',
                        'label' => 'Affiliate URL',
                        'name' => 'ai_conv_affiliate_url',
                        'type' => 'url',
                        'wrapper' => array('width' => 67),
                    ),
                    array(
                        'key' => 'field_ai_conv_affiliate_note',
                        'label' => 'Note',
                        'name' => 'ai_conv_affiliate_note',
                        'type' => 'textarea',
                        'rows' => 2,
                    ),
                ),
            ),
        ),
        'location' => array(
            array(
                array(
                    'param' => 'page_template',
                    'operator' => '==',
                    'value' => 'page-ai-synthesis.php',
                ),
            ),
            array(
                array(
                    'param' => 'page',
                    'operator' => '==',
                    'value' => 'ai-synthesis',
                ),
            ),
        ),
        'menu_order' => 0,
        'position' => 'acf_after_title',
        'style' => 'default',
        'label_placement' => 'top',
        'instruction_placement' => 'label',
        'active' => true,
    ));
}

/**
 * v1.10.9: 新订单邮件收件人写死为 info@allscented.com
 * Sasha 2026-08-09 要求：有订单后自动邮件通知 info@allscented.com，
 * 收件人直接写入代码，不受 WooCommerce 后台设置影响，无需邮箱密码。
 */
add_filter('woocommerce_email_recipient_new_order', 'allscented_new_order_recipient', 10, 2);
function allscented_new_order_recipient($recipient, $order) {
    return 'info@allscented.com';
}

/**
 * v1.10.12 迁移兼容：历史遗留的 IP 地址链接（/allscented/ 路径）
 * 自动替换为当前站点地址。只匹配 IP 形式的 host，不在仓库写死任何地址。
 * 覆盖 ACF 全部字段（含 repeater/link 数组）与文章正文。
 */
function as_legacy_ip_host_pattern(): string {
    return '#^https?://(?:\d{1,3}\.){3}\d{1,3}/allscented(?=/|$)#i';
}

function as_norm_legacy_url($url) {
    if (!is_string($url) || preg_match(as_legacy_ip_host_pattern(), $url) !== 1) {
        return $url;
    }
    $path = preg_replace(as_legacy_ip_host_pattern(), '', $url);
    if (!is_string($path)) {
        return $url;
    }
    return home_url($path);
}

add_filter('acf/load_value', function ($value) {
    if (is_string($value) && preg_match(as_legacy_ip_host_pattern(), $value) === 1) {
        return as_norm_legacy_url($value);
    }
    if (is_array($value)) {
        array_walk_recursive($value, function (&$v) {
            if (is_string($v) && preg_match(as_legacy_ip_host_pattern(), $v) === 1) {
                $v = as_norm_legacy_url($v);
            }
        });
    }
    return $value;
}, 10, 1);

add_filter('the_content', function ($content) {
    return preg_replace('#https?://(?:\d{1,3}\.){3}\d{1,3}/allscented(?=/|$)#i', home_url(), $content);
});

/**
 * v1.10.21: Point legacy /shop/ URLs to The Atelier.
 * Shop feeds and admin requests stay untouched.
 */
add_action('template_redirect', 'allscented_redirect_shop_to_atelier');
function allscented_redirect_shop_to_atelier() {
    if (is_admin() || is_feed() || !function_exists('is_shop') || !is_shop()) {
        return;
    }
    wp_safe_redirect(home_url('/the-atelier/'), 301);
    exit;
}

/**
 * v1.10.21: Normalize legacy IP GUIDs in feeds without touching stored data.
 */
add_filter('the_guid', 'allscented_norm_legacy_guid');
add_filter('get_the_guid', 'allscented_norm_legacy_guid');
function allscented_norm_legacy_guid($guid) {
    if (!is_string($guid) || preg_match(as_legacy_ip_host_pattern(), $guid) !== 1) {
        return $guid;
    }
    $normalized = preg_replace(as_legacy_ip_host_pattern(), 'https://allscented.com', $guid);
    return is_string($normalized) ? $normalized : $guid;
}

/**
 * v1.10.21: English /shop/ title fallback.
 * Rank Math keeps priority when it supplies a title; this only fills the gap.
 */
add_filter('pre_get_document_title', 'allscented_shop_document_title', 99);
function allscented_shop_document_title($title) {
    if (!function_exists('is_shop') || !is_shop()) {
        return $title;
    }
    if (class_exists('RankMath') && trim((string) $title) !== '') {
        return $title;
    }
    return 'Shop - Allscented';
}

add_filter('woocommerce_page_title', 'allscented_shop_page_title');
function allscented_shop_page_title($page_title) {
    if (function_exists('is_shop') && is_shop()) {
        return 'Shop';
    }
    return $page_title;
}

/**
 * v1.10.21: Homepage description and Open Graph fallback.
 * Buffers wp_head only on the front page so Rank Math output is not duplicated.
 */
add_action('wp_head', 'allscented_homepage_meta_start', 0);
add_action('wp_head', 'allscented_homepage_meta_finish', 999);
function allscented_homepage_meta_start() {
    if (is_admin() || !is_front_page()) {
        return;
    }
    $GLOBALS['allscented_homepage_meta_buffer'] = ob_start();
}

function allscented_homepage_meta_finish() {
    if (empty($GLOBALS['allscented_homepage_meta_buffer'])) {
        return;
    }
    $head_output = ob_get_clean();
    unset($GLOBALS['allscented_homepage_meta_buffer']);
    if (!is_string($head_output)) {
        return;
    }

    $has_standard_description = (bool) preg_match(
        '#<meta\b[^>]*(?:name|property)\s*=\s*["\']description["\'][^>]*>#i',
        $head_output
    );
    $has_og_description = (bool) preg_match(
        '#<meta\b[^>]*property\s*=\s*["\']og:description["\'][^>]*>#i',
        $head_output
    );

    $description = 'Allscented handcrafts fragrance candles and AI-personalized scents from memory and mood. Sensory intelligence, ritual, and hand-finished aroma for home.';

    if (!$has_standard_description) {
        printf('<meta name="description" content="%s">' . "\n", esc_attr($description));
    }
    if (!$has_og_description) {
        printf('<meta property="og:description" content="%s">' . "\n", esc_attr($description));
    }

    echo $head_output;
}

/**
 * v1.10.15 security hardening.
 * These are theme-side fallbacks; the Nginx security-headers config can layer on top.
 */
add_action('send_headers', function () {
    if (is_admin() || headers_sent()) {
        return;
    }

    $allscented_security_headers = array(
        'X-Content-Type-Options' => 'nosniff',
        'X-Frame-Options' => 'SAMEORIGIN',
        'Referrer-Policy' => 'strict-origin-when-cross-origin',
        'Permissions-Policy' => 'camera=(), microphone=(), geolocation=()',
    );

    foreach ($allscented_security_headers as $header_name => $header_value) {
        $already_sent = false;
        foreach (headers_list() as $sent_header) {
            if (stripos($sent_header, $header_name . ':') === 0) {
                $already_sent = true;
                break;
            }
        }
        if (!$already_sent) {
            header($header_name . ': ' . $header_value);
        }
    }
});

add_filter('rest_endpoints', function ($endpoints) {
    foreach (array_keys($endpoints) as $route) {
        if (strpos($route, '/wp/v2/users') === 0) {
            unset($endpoints[$route]);
        }
    }
    return $endpoints;
});

add_action('template_redirect', function () {
    if (!is_admin() && isset($_GET['author'])) {
        global $wp_query;
        $wp_query->set_404();
        status_header(404);
        nocache_headers();
    }
}, 1);

add_filter('xmlrpc_enabled', '__return_false');
remove_action('wp_head', 'wp_generator');
add_filter('the_generator', '__return_empty_string');

/**
 * Allscented 运费规则：订单满 $79 免运费，否则统一收取 $10。
 * 需在 WooCommerce → 设置 → 配送 中创建配送区，并添加「统一运费」和「免运费」两种方式。
 * 此代码会覆盖费率：满 $79 时统一运费归零并启用免运费；未满时统一运费 $10、移除免运费。
 */
add_filter('woocommerce_package_rates', function ($rates, $package) {
    $subtotal = 0;
    foreach ($package['contents'] as $item) {
        $subtotal += (float) $item['line_subtotal'];
    }
    $free = $subtotal >= 79;
    foreach ($rates as $rate_id => $rate) {
        if ($rate->method_id === 'free_shipping') {
            if (!$free) { unset($rates[$rate_id]); }
        } elseif ($rate->method_id === 'flat_rate') {
            $rates[$rate_id]->cost = $free ? 0 : 10;
            if (!empty($rates[$rate_id]->taxes)) { $rates[$rate_id]->taxes = array(); }
        }
    }
    return $rates;
}, 100, 2);
