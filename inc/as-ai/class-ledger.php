<?php
/**
 * Budget ledger and database schema.
 *
 * Money is stored as integer micro-USD (1 USD = 1,000,000). Reservations are
 * conditional UPDATEs, so concurrent requests cannot oversell a budget.
 */

if (!defined('ABSPATH')) {
    exit;
}

final class AllScented_AI_Ledger {

    public static function table(string $name): string {
        global $wpdb;
        return $wpdb->prefix . 'allscented_ai_' . $name;
    }

    public static function maybe_install(): void {
        if (get_option(AllScented_AI_Config::SCHEMA_OPTION) === AllScented_AI_Config::SCHEMA_VERSION) {
            return;
        }
        self::install();
    }

    public static function install(): void {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        $charset = $wpdb->get_charset_collate();
        $ledger  = self::table('ledger');
        $res     = self::table('reservations');
        $sess    = self::table('sessions');
        $msg     = self::table('messages');
        $logs    = self::table('logs');

        $sql = array();

        $sql[] = "CREATE TABLE {$ledger} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  scope varchar(16) NOT NULL,
  period_key varchar(64) NOT NULL,
  currency char(3) NOT NULL DEFAULT 'USD',
  limit_micros bigint(20) unsigned NOT NULL,
  reserved_micros bigint(20) unsigned NOT NULL DEFAULT 0,
  spent_micros bigint(20) unsigned NOT NULL DEFAULT 0,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY scope_period (scope,period_key)
) {$charset};";

        $sql[] = "CREATE TABLE {$res} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  request_id char(36) NOT NULL,
  session_uuid char(36) NOT NULL,
  kind varchar(16) NOT NULL DEFAULT 'chat',
  model varchar(48) NOT NULL DEFAULT '',
  month_key varchar(16) NOT NULL DEFAULT '',
  reserved_micros bigint(20) unsigned NOT NULL,
  settled_micros bigint(20) unsigned NOT NULL DEFAULT 0,
  status varchar(16) NOT NULL DEFAULT 'reserved',
  tokens_in int(10) unsigned NOT NULL DEFAULT 0,
  tokens_out int(10) unsigned NOT NULL DEFAULT 0,
  response_json mediumtext NULL,
  created_at datetime NOT NULL,
  expires_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY request_id (request_id),
  KEY session_status (session_uuid,status),
  KEY expires_status (expires_at,status)
) {$charset};";

        $sql[] = "CREATE TABLE {$sess} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  session_uuid char(36) NOT NULL,
  persona varchar(16) NOT NULL,
  status varchar(16) NOT NULL DEFAULT 'active',
  turn_count tinyint(3) unsigned NOT NULL DEFAULT 0,
  cost_micros bigint(20) unsigned NOT NULL DEFAULT 0,
  summary text NULL,
  summary_status varchar(16) NOT NULL DEFAULT 'pending',
  consent_version varchar(16) NOT NULL DEFAULT '',
  ip_hash char(64) NOT NULL DEFAULT '',
  ua_hash char(64) NOT NULL DEFAULT '',
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  expires_at datetime NOT NULL,
  delete_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY session_uuid (session_uuid),
  KEY delete_at_idx (delete_at),
  KEY persona_created (persona,created_at)
) {$charset};";

        $sql[] = "CREATE TABLE {$msg} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  session_uuid char(36) NOT NULL,
  role varchar(16) NOT NULL,
  content_redacted mediumtext NOT NULL,
  content_hash char(64) NOT NULL DEFAULT '',
  tokens_in int(10) unsigned NOT NULL DEFAULT 0,
  tokens_out int(10) unsigned NOT NULL DEFAULT 0,
  model varchar(48) NOT NULL DEFAULT '',
  cost_micros bigint(20) unsigned NOT NULL DEFAULT 0,
  flags varchar(255) NOT NULL DEFAULT '',
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY session_created (session_uuid,created_at)
) {$charset};";

        $sql[] = "CREATE TABLE {$logs} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  request_id char(36) NOT NULL DEFAULT '',
  session_uuid char(36) NOT NULL DEFAULT '',
  event varchar(32) NOT NULL DEFAULT '',
  model varchar(48) NOT NULL DEFAULT '',
  http_code smallint(5) unsigned NOT NULL DEFAULT 0,
  latency_ms int(10) unsigned NOT NULL DEFAULT 0,
  tokens_in int(10) unsigned NOT NULL DEFAULT 0,
  tokens_out int(10) unsigned NOT NULL DEFAULT 0,
  cost_micros bigint(20) unsigned NOT NULL DEFAULT 0,
  detail varchar(255) NOT NULL DEFAULT '',
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY request_id (request_id),
  KEY created_at (created_at)
) {$charset};";

        foreach ($sql as $statement) {
            dbDelta($statement);
        }

        update_option(AllScented_AI_Config::SCHEMA_OPTION, AllScented_AI_Config::SCHEMA_VERSION, false);
    }

    public static function ensure(string $scope, string $period_key, int $limit_micros): void {
        global $wpdb;
        $table = self::table('ledger');
        $wpdb->query($wpdb->prepare(
            "INSERT INTO {$table} (scope, period_key, currency, limit_micros, reserved_micros, spent_micros, updated_at)
             VALUES (%s, %s, 'USD', %d, 0, 0, UTC_TIMESTAMP())
             ON DUPLICATE KEY UPDATE limit_micros = VALUES(limit_micros)",
            $scope,
            $period_key,
            $limit_micros
        ));
    }

    public static function reserve_sql_template(string $ledger_table, string $scope): string {
        $scope = $scope === 'month' ? 'month' : 'session';
        return "UPDATE {$ledger_table}
             SET reserved_micros = reserved_micros + %d, updated_at = UTC_TIMESTAMP()
             WHERE scope = '{$scope}' AND period_key = %s
               AND spent_micros + reserved_micros + %d <= limit_micros";
    }

    public static function settle_sql_template(string $ledger_table, string $scope): string {
        $scope = $scope === 'month' ? 'month' : 'session';
        return "UPDATE {$ledger_table}
             SET reserved_micros = reserved_micros - %d, spent_micros = spent_micros + %d, updated_at = UTC_TIMESTAMP()
             WHERE scope = '{$scope}' AND period_key = %s AND reserved_micros >= %d";
    }

    /** @return true|WP_Error */
    public static function reserve(string $session_uuid, string $request_id, string $model, int $amount_micros) {
        global $wpdb;
        $ledger = self::table('ledger');
        $res    = self::table('reservations');
        $month  = AllScented_AI_Config::month_key();

        self::ensure('month', $month, AllScented_AI_Config::month_budget_micros());
        self::ensure('session', $session_uuid, AllScented_AI_Config::session_budget_micros());

        $wpdb->query('START TRANSACTION');

        $month_sql = self::reserve_sql_template($ledger, 'month');
        $ok_month  = $wpdb->query($wpdb->prepare($month_sql, $amount_micros, $month, $amount_micros));
        if ((int) $ok_month !== 1) {
            $wpdb->query('ROLLBACK');
            return new WP_Error('budget_month', 'Monthly budget exhausted.');
        }

        $session_sql = self::reserve_sql_template($ledger, 'session');
        $ok_session  = $wpdb->query($wpdb->prepare($session_sql, $amount_micros, $session_uuid, $amount_micros));
        if ((int) $ok_session !== 1) {
            $wpdb->query('ROLLBACK');
            return new WP_Error('budget_session', 'Session budget exhausted.');
        }

        $inserted = $wpdb->insert($res, array(
            'request_id'      => $request_id,
            'session_uuid'    => $session_uuid,
            'kind'            => 'chat',
            'model'           => $model,
            'month_key'       => $month,
            'reserved_micros' => $amount_micros,
            'status'          => 'reserved',
            'created_at'      => gmdate('Y-m-d H:i:s'),
            'expires_at'      => gmdate('Y-m-d H:i:s', time() + 600),
        ));
        if (!$inserted) {
            $wpdb->query('ROLLBACK');
            return new WP_Error('budget_reservation', 'Could not record reservation.');
        }

        $wpdb->query('COMMIT');
        return true;
    }

    public static function get_reservation(string $request_id) {
        global $wpdb;
        $res = self::table('reservations');
        return $wpdb->get_row($wpdb->prepare("SELECT * FROM {$res} WHERE request_id = %s", $request_id));
    }

    public static function settle(string $request_id, int $actual_micros, int $tokens_in, int $tokens_out, ?string $response_json = null): bool {
        global $wpdb;
        $ledger = self::table('ledger');
        $res    = self::table('reservations');

        $row = self::get_reservation($request_id);
        if (!$row || $row->status !== 'reserved') {
            return false;
        }

        $reserved = (int) $row->reserved_micros;
        $actual   = max(0, min($actual_micros, $reserved));
        $month    = (string) $row->month_key;
        $session  = (string) $row->session_uuid;

        $wpdb->query('START TRANSACTION');

        $month_sql = self::settle_sql_template($ledger, 'month');
        $wpdb->query($wpdb->prepare($month_sql, $reserved, $actual, $month, $reserved));

        $session_sql = self::settle_sql_template($ledger, 'session');
        $wpdb->query($wpdb->prepare($session_sql, $reserved, $actual, $session, $reserved));

        if ($response_json === null) {
            $wpdb->query($wpdb->prepare(
                "UPDATE {$res} SET status = 'settled', settled_micros = %d, tokens_in = %d, tokens_out = %d
                 WHERE request_id = %s AND status = 'reserved'",
                $actual,
                $tokens_in,
                $tokens_out,
                $request_id
            ));
        } else {
            $wpdb->query($wpdb->prepare(
                "UPDATE {$res} SET status = 'settled', settled_micros = %d, tokens_in = %d, tokens_out = %d, response_json = %s
                 WHERE request_id = %s AND status = 'reserved'",
                $actual,
                $tokens_in,
                $tokens_out,
                $response_json,
                $request_id
            ));
        }

        $wpdb->query('COMMIT');
        return true;
    }

    public static function release(string $request_id): bool {
        global $wpdb;
        $ledger = self::table('ledger');
        $res    = self::table('reservations');

        $row = self::get_reservation($request_id);
        if (!$row || $row->status !== 'reserved') {
            return false;
        }

        $reserved = (int) $row->reserved_micros;
        $month    = (string) $row->month_key;
        $session  = (string) $row->session_uuid;

        $wpdb->query('START TRANSACTION');

        $wpdb->query($wpdb->prepare(
            "UPDATE {$ledger} SET reserved_micros = reserved_micros - %d, updated_at = UTC_TIMESTAMP()
             WHERE scope = 'month' AND period_key = %s AND reserved_micros >= %d",
            $reserved,
            $month,
            $reserved
        ));
        $wpdb->query($wpdb->prepare(
            "UPDATE {$ledger} SET reserved_micros = reserved_micros - %d, updated_at = UTC_TIMESTAMP()
             WHERE scope = 'session' AND period_key = %s AND reserved_micros >= %d",
            $reserved,
            $session,
            $reserved
        ));
        $wpdb->query($wpdb->prepare(
            "UPDATE {$res} SET status = 'released' WHERE request_id = %s AND status = 'reserved'",
            $request_id
        ));

        $wpdb->query('COMMIT');
        return true;
    }

    public static function month_spent_micros(): int {
        global $wpdb;
        $ledger = self::table('ledger');
        $spent  = $wpdb->get_var($wpdb->prepare(
            "SELECT spent_micros FROM {$ledger} WHERE scope = 'month' AND period_key = %s",
            AllScented_AI_Config::month_key()
        ));
        return (int) $spent;
    }

    public static function session_cost_micros(string $session_uuid): int {
        global $wpdb;
        $sess = self::table('sessions');
        $cost = $wpdb->get_var($wpdb->prepare(
            "SELECT cost_micros FROM {$sess} WHERE session_uuid = %s",
            $session_uuid
        ));
        return (int) $cost;
    }

    public static function today_user_turns(): int {
        global $wpdb;
        $msg = self::table('messages');
        $n   = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$msg} WHERE role = 'user' AND created_at >= %s",
            gmdate('Y-m-d 00:00:00')
        ));
        return (int) $n;
    }

    public static function log(
        string $request_id,
        string $session_uuid,
        string $event,
        string $model,
        int $http_code,
        int $latency_ms,
        int $tokens_in,
        int $tokens_out,
        string $detail = ''
    ): void {
        global $wpdb;
        $wpdb->insert(self::table('logs'), array(
            'request_id'   => $request_id,
            'session_uuid' => $session_uuid,
            'event'        => substr($event, 0, 32),
            'model'        => substr($model, 0, 48),
            'http_code'    => max(0, $http_code),
            'latency_ms'   => max(0, $latency_ms),
            'tokens_in'    => max(0, $tokens_in),
            'tokens_out'   => max(0, $tokens_out),
            'detail'       => substr($detail, 0, 255),
            'created_at'   => gmdate('Y-m-d H:i:s'),
        ));
    }

    public static function delete_session(string $session_uuid): void {
        global $wpdb;
        $wpdb->delete(self::table('messages'), array('session_uuid' => $session_uuid));
        $wpdb->delete(self::table('reservations'), array('session_uuid' => $session_uuid));
        $wpdb->delete(self::table('ledger'), array('scope' => 'session', 'period_key' => $session_uuid));
        $wpdb->delete(self::table('sessions'), array('session_uuid' => $session_uuid));
    }
}
