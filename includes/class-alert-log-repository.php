<?php
if (!defined('ABSPATH')) {
    exit;
}

class SUM_Alert_Log_Repository {
    private SUM_Database $database;

    public function __construct(SUM_Database $database) {
        $this->database = $database;
    }

    public function insert(int $monitor_id, string $type, string $level, string $message, string $sent_to, ?int $threshold = null): int {
        global $wpdb;
        $wpdb->insert($this->database->table('alerts_log'), [
            'monitor_id' => absint($monitor_id),
            'alert_type' => sanitize_key($type),
            'alert_level' => sanitize_key($level),
            'threshold_value' => $threshold,
            'message' => sanitize_textarea_field($message),
            'sent_to' => sanitize_email($sent_to),
            'sent_at' => current_time('mysql'),
        ], ['%d','%s','%s','%d','%s','%s','%s']);
        return (int) $wpdb->insert_id;
    }

    public function recently_sent(int $monitor_id, string $type, string $level, int $hours = 24): bool {
        global $wpdb;
        $table = $this->database->table('alerts_log');
        $since = date('Y-m-d H:i:s', current_time('timestamp') - ($hours * HOUR_IN_SECONDS));
        $count = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$table} WHERE monitor_id = %d AND alert_type = %s AND alert_level = %s AND sent_at >= %s",
            absint($monitor_id),
            sanitize_key($type),
            sanitize_key($level),
            $since
        ));
        return $count > 0;
    }

    public function list(array $args = []): array {
        global $wpdb;
        $alerts = $this->database->table('alerts_log');
        $monitors = $this->database->table('monitors');
        $where = ['1=1'];
        $params = [];
        if (!empty($args['monitor_id'])) {
            $where[] = 'a.monitor_id = %d';
            $params[] = absint($args['monitor_id']);
        }
        if (!empty($args['visible_to_user_id'])) {
            $where[] = 'FIND_IN_SET(%d, m.assigned_user_ids) > 0';
            $params[] = absint($args['visible_to_user_id']);
        }
        $limit = max(1, min(5000, absint($args['limit'] ?? 100)));
        $sql = "SELECT a.*, m.name AS monitor_name, m.url AS monitor_url
            FROM {$alerts} a
            LEFT JOIN {$monitors} m ON m.id = a.monitor_id
            WHERE " . implode(' AND ', $where) . " ORDER BY a.sent_at DESC LIMIT %d";
        $params[] = $limit;
        return $wpdb->get_results($wpdb->prepare($sql, $params), ARRAY_A) ?: [];
    }
}
