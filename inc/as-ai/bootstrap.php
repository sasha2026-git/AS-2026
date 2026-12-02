<?php
/**
 * Theme loader for the server-side advisor stack.
 *
 * Everything exposed to the browser is public persona copy, a REST nonce and
 * neutral status messages. Keys, upstream hosts and model names never leave
 * the server.
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!defined('ALLSCENTED_AI_DIR')) {
    define('ALLSCENTED_AI_DIR', __DIR__);
}
if (!defined('ALLSCENTED_AI_VERSION')) {
    define('ALLSCENTED_AI_VERSION', '1.13.0');
}

require_once ALLSCENTED_AI_DIR . '/class-config.php';
require_once ALLSCENTED_AI_DIR . '/class-text.php';
require_once ALLSCENTED_AI_DIR . '/class-redact.php';
require_once ALLSCENTED_AI_DIR . '/class-ledger.php';
require_once ALLSCENTED_AI_DIR . '/class-tarot.php';
require_once ALLSCENTED_AI_DIR . '/class-upstream.php';
require_once ALLSCENTED_AI_DIR . '/class-retention.php';
require_once ALLSCENTED_AI_DIR . '/class-rest.php';
require_once ALLSCENTED_AI_DIR . '/class-admin.php';

add_action('init', array('AllScented_AI_Ledger', 'maybe_install'), 5);
add_action('rest_api_init', array('AllScented_AI_Rest', 'register'));

AllScented_AI_Retention::register();
AllScented_AI_Admin::register();

/**
 * Remove the PHP version header and keep the advisor page out of full-page
 * caches so the REST nonce stays fresh.
 */
add_action('send_headers', function () {
    if (!headers_sent()) {
        header_remove('X-Powered-By');
    }
}, 1);

/**
 * The template check is reliable here, after the main query is resolved.
 */
add_action('template_redirect', function () {
    if (!headers_sent() && !is_admin() && function_exists('is_page_template') && is_page_template('page-ai-synthesis.php')) {
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Pragma: no-cache');
    }
}, 1);

/**
 * Load the hybrid chat UI only on the existing AI Synthesis template.
 */
add_action('wp_enqueue_scripts', 'allscented_ai_enqueue_assets', 20);
function allscented_ai_ui_strings(): array {
    return array(
        'thinking'            => __('Thinking…', 'allscented'),
        'send'                => __('Send', 'allscented'),
        'placeholder'         => __('Type a message…', 'allscented'),
        'restart'             => __('Start over', 'allscented'),
        'long'                => __('That message is a little long — could you shorten it?', 'allscented'),
        'offline'             => __('Live advisor is offline — you\'re now in guided mode.', 'allscented'),
        'guided_badge'        => __('Guided demo — not live AI', 'allscented'),
        'neutral_unavailable' => __('Live advisor is temporarily unavailable.', 'allscented'),
        'generic_error'       => __('I lost the thread for a moment. Could you send that once more?', 'allscented'),
    );
}

function allscented_ai_enqueue_assets(): void {
    if (!function_exists('is_page_template') || !is_page_template('page-ai-synthesis.php')) {
        return;
    }

    $version = wp_get_theme()->get('Version');
    wp_enqueue_style(
        'as-advisor',
        get_stylesheet_directory_uri() . '/assets/css/as-advisor.css',
        array('allscented-child'),
        $version
    );

    wp_enqueue_style(
        'as-tarot',
        get_stylesheet_directory_uri() . '/assets/css/as-tarot.css',
        array('as-advisor'),
        $version
    );

    wp_enqueue_script(
        'as-advisor',
        get_stylesheet_directory_uri() . '/assets/js/as-advisor.js',
        array('allscented-js'),
        $version,
        true
    );

    $personas = array();
    foreach (AllScented_AI_Config::personas() as $id => $persona) {
        $personas[$id] = array(
            'id'       => (string) $persona['id'],
            'name'     => (string) $persona['name'],
            'role'     => (string) $persona['role'],
            'greeting' => AllScented_AI_Config::greeting($id),
            'options'  => array_values(AllScented_AI_Config::opening_options($id)),
        );
    }

    wp_localize_script('as-advisor', 'allscentedAdvisor', array(
        'restUrl'    => esc_url_raw(rest_url(AllScented_AI_Config::REST_NAMESPACE . '/')),
        'nonce'      => wp_create_nonce('wp_rest'),
        'enabled'    => AllScented_AI_Config::enabled(),
        'personas'   => $personas,
        'maxRounds'  => AllScented_AI_Config::max_rounds(),
        'consent'    => '2026-12-01',
        'strings'    => allscented_ai_ui_strings(),
    ));
}
