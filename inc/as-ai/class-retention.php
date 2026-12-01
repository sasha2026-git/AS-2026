<?php
/**
 * Seven-day retention and WP-Cron cleanup.
 */

if (!defined('ABSPATH')) {
    exit;
}

final class AllScented_AI_Retention {

    const HOOK = 'allscented_ai_cleanup';

    public static function register(): void {
        add_action('init', array(__CLASS__, 'maybe_schedule'));
        add_action(self::HOOK, array(__CLASS__, 'run'));
        add_action('switch_theme', array(__CLASS__, 'unschedule'));
    }

    public static function maybe_schedule(): void {
        if (!wp_next_scheduled(self::HOOK)) {
            wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', self::HOOK);
        }
    }

    public static function unschedule(): void {
        wp_clear_scheduled_hook(self::HOOK);
    }

    public static function run(): void {
        global $wpdb;

        $sessions = AllScented_AI_Ledger::table('sessions');
        $messages = AllScented_AI_Ledger::table('messages');
        $res      = AllScented_AI_Ledger::table('reservations');
        $ledger   = AllScented_AI_Ledger::table('ledger');
        $logs     = AllScented_AI_Ledger::table('logs');
        $now      = gmdate('Y-m-d H:i:s');

        // Release stale reservations before their sessions are removed.
        $stale = $wpdb->get_col($wpdb->prepare(
            "SELECT request_id FROM {$res} WHERE status = 'reserved' AND expires_at < %s LIMIT 50",
            $now
        ));
        foreach ((array) $stale as $request_id) {
            AllScented_AI_Ledger::release((string) $request_id);
        }

        // MySQL rejects LIMIT inside an IN subquery on some versions, so pick
        // the expired batch first and delete by explicit UUID list.
        $expired = $wpdb->get_col($wpdb->prepare(
            "SELECT session_uuid FROM {$sessions} WHERE delete_at < %s LIMIT 200",
            $now
        ));
        if (is_array($expired) && $expired) {
            $placeholders = implode(',', array_fill(0, count($expired), '%s'));
            $wpdb->query($wpdb->prepare(
                "DELETE FROM {$messages} WHERE session_uuid IN ({$placeholders})",
                $expired
            ));
            // Reservations can hold the assistant reply in response_json for
            // idempotency. They must expire with the conversation, not linger
            // for the separate 30-day operational cleanup window.
            $wpdb->query($wpdb->prepare(
                "DELETE FROM {$res} WHERE session_uuid IN ({$placeholders})",
                $expired
            ));
            $wpdb->query($wpdb->prepare(
                "DELETE FROM {$ledger} WHERE scope = 'session' AND period_key IN ({$placeholders})",
                $expired
            ));
            $wpdb->query($wpdb->prepare(
                "DELETE FROM {$sessions} WHERE session_uuid IN ({$placeholders})",
                $expired
            ));
        }
        $wpdb->query($wpdb->prepare(
            "UPDATE {$sessions} SET status = 'expired' WHERE status = 'active' AND expires_at < %s",
            $now
        ));
        $wpdb->query($wpdb->prepare(
            "DELETE FROM {$res} WHERE status IN ('settled','released') AND created_at < %s LIMIT 500",
            gmdate('Y-m-d H:i:s', time() - 30 * DAY_IN_SECONDS)
        ));
        $wpdb->query($wpdb->prepare(
            "DELETE FROM {$logs} WHERE created_at < %s LIMIT 1000",
            gmdate('Y-m-d H:i:s', time() - 30 * DAY_IN_SECONDS)
        ));

        update_option('allscented_ai_last_cleanup', $now, false);
    }
}
