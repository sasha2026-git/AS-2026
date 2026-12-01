<?php
/**
 * Read-only admin view of redacted advisor sessions, spend and daily volume.
 * Prompts and configuration are deliberately not editable here.
 */

if (!defined('ABSPATH')) {
    exit;
}

final class AllScented_AI_Admin {

    const SLUG = 'allscented-ai-sessions';

    public static function register(): void {
        add_action('admin_menu', array(__CLASS__, 'menu'));
        add_action('admin_post_allscented_ai_delete_session', array(__CLASS__, 'handle_delete'));
    }

    public static function menu(): void {
        add_menu_page(
            __('AI Advisor', 'allscented'),
            __('AI Advisor', 'allscented'),
            'manage_options',
            self::SLUG,
            array(__CLASS__, 'render'),
            'dashicons-format-chat',
            58
        );
    }

    public static function render(): void {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to view this page.', 'allscented'));
        }

        $session_uuid = isset($_GET['session']) ? sanitize_text_field((string) wp_unslash($_GET['session'])) : '';
        if ($session_uuid !== '') {
            self::render_detail($session_uuid);
            return;
        }

        self::render_list();
    }

    private static function render_list(): void {
        global $wpdb;

        $sessions = AllScented_AI_Ledger::table('sessions');
        $persona  = isset($_GET['persona']) ? sanitize_key((string) wp_unslash($_GET['persona'])) : '';
        if ($persona !== '' && !AllScented_AI_Config::persona_exists($persona)) {
            $persona = '';
        }

        $cutoff = gmdate('Y-m-d H:i:s', time() - AllScented_AI_Config::retain_days() * DAY_IN_SECONDS);
        $where  = 'created_at >= %s';
        $args   = array($cutoff);
        if ($persona !== '') {
            $where .= ' AND persona = %s';
            $args[] = $persona;
        }

        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT session_uuid, persona, status, turn_count, cost_micros, summary, created_at, delete_at
             FROM {$sessions} WHERE {$where} ORDER BY created_at DESC LIMIT 100",
            $args
        ));

        $spent    = AllScented_AI_Ledger::month_spent_micros();
        $budget   = AllScented_AI_Config::month_budget_micros();
        $turns    = AllScented_AI_Ledger::today_user_turns();
        $near_cap = $budget > 0 && $spent >= (int) floor($budget * 0.8);
        $list_url = admin_url('admin.php?page=' . self::SLUG);

        echo '<div class="wrap">';
        echo '<h1>' . esc_html__('AI Advisor', 'allscented') . '</h1>';

        if (!AllScented_AI_Config::enabled()) {
            echo '<div class="notice notice-warning inline"><p>';
            echo esc_html__('The live advisor is not configured on this site. Visitors are seeing the guided fallback, and no upstream requests are being sent.', 'allscented');
            echo '</p><p>';
            echo esc_html__('Define ALLSCENTED_AI_ENABLED, ALLSCENTED_AI_KEY and ALLSCENTED_AI_TOKEN_SECRET in wp-config.php to enable it.', 'allscented');
            echo '</p></div>';
        }

        if ($near_cap) {
            echo '<div class="notice notice-warning inline"><p>';
            echo esc_html(sprintf(
                __('This month is at %1$s of the %2$s advisor budget.', 'allscented'),
                self::usd($spent),
                self::usd($budget)
            ));
            echo '</p></div>';
        }

        echo '<div style="display:flex;gap:24px;flex-wrap:wrap;margin:18px 0 24px">';
        self::stat_box(__('This month', 'allscented'), self::usd($spent) . ' / ' . self::usd($budget));
        self::stat_box(__('User turns today', 'allscented'), (string) $turns);
        self::stat_box(__('Sessions in view', 'allscented'), (string) count((array) $rows));
        echo '</div>';

        echo '<form method="get" style="margin-bottom:14px">';
        echo '<input type="hidden" name="page" value="' . esc_attr(self::SLUG) . '">';
        echo '<label for="as-persona-filter" class="screen-reader-text">' . esc_html__('Advisor', 'allscented') . '</label>';
        echo '<select id="as-persona-filter" name="persona">';
        echo '<option value="">' . esc_html__('All advisors', 'allscented') . '</option>';
        foreach (AllScented_AI_Config::personas() as $id => $info) {
            echo '<option value="' . esc_attr($id) . '"' . selected($persona, $id, false) . '>';
            echo esc_html((string) $info['name']);
            echo '</option>';
        }
        echo '</select> ';
        submit_button(__('Filter', 'allscented'), 'secondary', '', false);
        echo '</form>';

        echo '<p class="description">';
        echo esc_html(sprintf(
            __('Redacted conversations are kept for %d days. Full prompts and raw messages are never stored.', 'allscented'),
            AllScented_AI_Config::retain_days()
        ));
        echo '</p>';

        echo '<table class="widefat striped">';
        echo '<thead><tr>';
        echo '<th>' . esc_html__('Started', 'allscented') . '</th>';
        echo '<th>' . esc_html__('Advisor', 'allscented') . '</th>';
        echo '<th>' . esc_html__('Rounds', 'allscented') . '</th>';
        echo '<th>' . esc_html__('Cost', 'allscented') . '</th>';
        echo '<th>' . esc_html__('Status', 'allscented') . '</th>';
        echo '<th>' . esc_html__('Summary', 'allscented') . '</th>';
        echo '</tr></thead><tbody>';

        if (!is_array($rows) || !$rows) {
            echo '<tr><td colspan="6">' . esc_html__('No sessions in this window.', 'allscented') . '</td></tr>';
        } else {
            foreach ($rows as $row) {
                $detail = add_query_arg('session', (string) $row->session_uuid, $list_url);
                echo '<tr>';
                echo '<td>' . esc_html((string) $row->created_at) . '</td>';
                echo '<td>' . esc_html(self::persona_name((string) $row->persona)) . '</td>';
                echo '<td>' . esc_html((string) (int) $row->turn_count) . '</td>';
                echo '<td>' . esc_html(self::usd((int) $row->cost_micros)) . '</td>';
                echo '<td>' . esc_html((string) $row->status) . '</td>';
                echo '<td><a href="' . esc_url($detail) . '">';
                echo esc_html((string) ($row->summary !== '' ? $row->summary : __('Open conversation', 'allscented')));
                echo '</a></td>';
                echo '</tr>';
            }
        }

        echo '</tbody></table>';
        echo '</div>';
    }

    private static function render_detail(string $session_uuid): void {
        global $wpdb;

        $sessions = AllScented_AI_Ledger::table('sessions');
        $messages = AllScented_AI_Ledger::table('messages');
        $sess     = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$sessions} WHERE session_uuid = %s",
            $session_uuid
        ));
        $back_url = admin_url('admin.php?page=' . self::SLUG);

        echo '<div class="wrap">';
        echo '<p><a href="' . esc_url($back_url) . '">&larr; ' . esc_html__('Back to sessions', 'allscented') . '</a></p>';
        echo '<h1>' . esc_html__('Session detail', 'allscented') . '</h1>';

        if (!$sess) {
            echo '<div class="notice notice-error"><p>' . esc_html__('That session was not found.', 'allscented') . '</p></div></div>';
            return;
        }

        $expired = strtotime((string) $sess->delete_at . ' UTC') < time();
        echo '<div style="display:flex;gap:24px;flex-wrap:wrap;margin:18px 0 24px">';
        self::stat_box(__('Advisor', 'allscented'), self::persona_name((string) $sess->persona));
        self::stat_box(__('Rounds', 'allscented'), (string) (int) $sess->turn_count);
        self::stat_box(__('Cost', 'allscented'), self::usd((int) $sess->cost_micros));
        self::stat_box(__('Delete after', 'allscented'), (string) $sess->delete_at);
        echo '</div>';

        if ($expired) {
            echo '<div class="notice notice-warning"><p>';
            echo esc_html__('This conversation is past its retention window and is no longer displayed.', 'allscented');
            echo '</p></div>';
        } else {
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT role, content_redacted, created_at, flags FROM {$messages}
                 WHERE session_uuid = %s ORDER BY id ASC",
                $session_uuid
            ));

            if (is_array($rows) && $rows) {
                foreach ($rows as $row) {
                    $is_user = (string) $row->role === 'user';
                    echo '<div style="margin:0 0 12px;padding:12px 14px;border-radius:8px;border:1px solid #dcdcde;background:'
                        . ($is_user ? '#f6f7f7' : '#fff') . '">';
                    echo '<div style="font-size:11px;text-transform:uppercase;letter-spacing:.06em;color:#646970;margin-bottom:6px">';
                    echo esc_html($is_user ? __('Visitor', 'allscented') : __('Advisor', 'allscented'));
                    echo ' · ' . esc_html((string) $row->created_at);
                    if ((string) $row->flags !== '' && (string) $row->flags !== 'none') {
                        echo ' · ' . esc_html((string) $row->flags);
                    }
                    echo '</div>';
                    echo '<div style="white-space:pre-wrap;line-height:1.5">';
                    echo esc_html((string) $row->content_redacted);
                    echo '</div></div>';
                }
            } else {
                echo '<p>' . esc_html__('No stored messages for this session.', 'allscented') . '</p>';
            }
        }

        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" style="margin-top:20px">';
        echo '<input type="hidden" name="action" value="allscented_ai_delete_session">';
        echo '<input type="hidden" name="session_uuid" value="' . esc_attr($session_uuid) . '">';
        wp_nonce_field('allscented_ai_delete_session');
        submit_button(__('Delete this session', 'allscented'), 'delete', 'submit', true);
        echo '</form>';
        echo '</div>';
    }

    public static function handle_delete(): void {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to do that.', 'allscented'));
        }
        check_admin_referer('allscented_ai_delete_session');

        $session_uuid = isset($_POST['session_uuid']) ? sanitize_text_field((string) wp_unslash($_POST['session_uuid'])) : '';
        if ($session_uuid !== '') {
            AllScented_AI_Ledger::delete_session($session_uuid);
        }

        wp_safe_redirect(admin_url('admin.php?page=' . self::SLUG));
        exit;
    }

    private static function stat_box(string $label, string $value): void {
        echo '<div style="min-width:170px;padding:14px 18px;border:1px solid #dcdcde;border-radius:8px;background:#fff">';
        echo '<div style="font-size:11px;text-transform:uppercase;letter-spacing:.06em;color:#646970;margin-bottom:6px">';
        echo esc_html($label);
        echo '</div>';
        echo '<div style="font-size:20px;font-weight:600;color:#1d2327">' . esc_html($value) . '</div>';
        echo '</div>';
    }

    private static function usd(int $micros): string {
        return '$' . number_format_i18n(max(0, $micros) / 1000000, 4);
    }

    private static function persona_name(string $persona): string {
        $all = AllScented_AI_Config::personas();
        return isset($all[$persona]['name']) ? (string) $all[$persona]['name'] : ucfirst($persona);
    }
}
