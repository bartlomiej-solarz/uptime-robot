<?php
if (!defined('ABSPATH')) {
    exit;
}

class SUM_Audit_Log_Repository {
    private SUM_Database $database;

    public function __construct(SUM_Database $database) {
        $this->database = $database;
    }

    public function add(string $action, string $object_type = '', $object_id = '', string $description = '', $old_value = null, $new_value = null): int {
        global $wpdb;
        $user = wp_get_current_user();
        $user_id = $user && $user->exists() ? (int) $user->ID : 0;
        $user_name = $user && $user->exists() ? (string) $user->display_name : 'system';
        $wpdb->insert($this->database->table('audit_log'), [
            'event_at' => current_time('mysql'),
            'user_id' => $user_id,
            'user_name' => sanitize_text_field($user_name),
            'action' => sanitize_key($action),
            'object_type' => sanitize_key($object_type),
            'object_id' => sanitize_text_field((string) $object_id),
            'description' => sanitize_textarea_field($description),
            'old_value' => null === $old_value ? null : wp_json_encode($old_value),
            'new_value' => null === $new_value ? null : wp_json_encode($new_value),
        ], ['%s','%d','%s','%s','%s','%s','%s','%s','%s']);
        return (int) $wpdb->insert_id;
    }

    public function list(int $page = 1, int $per_page = 10): array {
        global $wpdb;
        $page = max(1, absint($page));
        $per_page = max(1, min(100, absint($per_page)));
        $offset = ($page - 1) * $per_page;
        $table = $this->database->table('audit_log');
        $total = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$table}");
        $items = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$table} ORDER BY event_at DESC, id DESC LIMIT %d OFFSET %d", $per_page, $offset), ARRAY_A) ?: [];
        foreach ($items as &$item) {
            $item['id'] = absint($item['id'] ?? 0);
            $item['user_id'] = absint($item['user_id'] ?? 0);
            $item['old_value'] = !empty($item['old_value']) ? json_decode((string) $item['old_value'], true) : null;
            $item['new_value'] = !empty($item['new_value']) ? json_decode((string) $item['new_value'], true) : null;
        }
        unset($item);
        return [
            'items' => $items,
            'total' => $total,
            'page' => $page,
            'per_page' => $per_page,
            'total_pages' => (int) ceil($total / $per_page),
        ];
    }
}
