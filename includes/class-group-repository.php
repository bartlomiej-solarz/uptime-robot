<?php
if (!defined('ABSPATH')) {
    exit;
}

class SUM_Group_Repository {
    private SUM_Database $database;

    public function __construct(SUM_Database $database) {
        $this->database = $database;
    }

    public function all(): array {
        global $wpdb;
        $rows = $wpdb->get_results("SELECT * FROM {$this->database->table('groups')} ORDER BY name ASC", ARRAY_A) ?: [];
        return array_map([$this, 'format'], $rows);
    }

    public function lite(): array {
        global $wpdb;
        $groups = $this->database->table('groups');
        $monitors = $this->database->table('monitors');
        $rows = $wpdb->get_results(
            "SELECT g.id, g.name, g.slug, g.description, g.color, g.client_name, g.created_at, g.updated_at, COUNT(m.id) AS monitors_count
             FROM {$groups} g
             LEFT JOIN {$monitors} m ON m.group_id = g.id
             GROUP BY g.id, g.name, g.slug, g.description, g.color, g.client_name, g.created_at, g.updated_at
             ORDER BY g.name ASC",
            ARRAY_A
        ) ?: [];

        return array_map(static function (array $row): array {
            return [
                'id' => (int) ($row['id'] ?? 0),
                'name' => (string) ($row['name'] ?? ''),
                'slug' => (string) ($row['slug'] ?? ''),
                'description' => (string) ($row['description'] ?? ''),
                'color' => (string) ($row['color'] ?? ''),
                'client_name' => (string) ($row['client_name'] ?? ''),
                'monitors_count' => (int) ($row['monitors_count'] ?? 0),
                'created_at' => $row['created_at'] ?? null,
                'updated_at' => $row['updated_at'] ?? null,
            ];
        }, $rows);
    }

    public function find(int $id): ?array {
        global $wpdb;
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$this->database->table('groups')} WHERE id = %d",
            $id
        ), ARRAY_A);
        return $row ? $this->format($row) : null;
    }

    public function create(array $data): int {
        global $wpdb;
        $name = sanitize_text_field($data['name'] ?? '');
        if ('' === $name) {
            return 0;
        }

        $this->database->begin_transaction();
        $inserted = $wpdb->insert($this->database->table('groups'), [
            'name' => $name,
            'slug' => sanitize_title($data['slug'] ?? $name),
            'description' => sanitize_textarea_field($data['description'] ?? ''),
            'color' => sanitize_hex_color($data['color'] ?? '') ?: '',
            'client_name' => sanitize_text_field($data['client_name'] ?? ''),
            'created_at' => current_time('mysql'),
            'updated_at' => current_time('mysql'),
        ], ['%s','%s','%s','%s','%s','%s','%s']);
        if (false === $inserted) {
            $this->database->rollback_transaction();
            return 0;
        }

        $id = (int) $wpdb->insert_id;
        $monitor_ids = is_array($data['monitors'] ?? null) ? $data['monitors'] : [];
        if (!$this->apply_monitor_assignments($id, $monitor_ids)) {
            $this->database->rollback_transaction();
            return 0;
        }
        $this->database->commit_transaction();
        return $id;
    }

    public function update(int $id, array $data): bool {
        global $wpdb;
        $name = sanitize_text_field($data['name'] ?? '');
        if ($id <= 0 || '' === $name) {
            return false;
        }

        $this->database->begin_transaction();
        $updated = $wpdb->update($this->database->table('groups'), [
            'name' => $name,
            'slug' => sanitize_title($data['slug'] ?? $name),
            'description' => sanitize_textarea_field($data['description'] ?? ''),
            'color' => sanitize_hex_color($data['color'] ?? '') ?: '',
            'client_name' => sanitize_text_field($data['client_name'] ?? ''),
            'updated_at' => current_time('mysql'),
        ], ['id' => $id], ['%s','%s','%s','%s','%s','%s'], ['%d']);
        if (false === $updated) {
            $this->database->rollback_transaction();
            return false;
        }

        if (array_key_exists('monitors', $data) && is_array($data['monitors']) && !$this->apply_monitor_assignments($id, $data['monitors'])) {
            $this->database->rollback_transaction();
            return false;
        }
        $this->database->commit_transaction();
        return true;
    }

    public function delete(int $id): bool {
        global $wpdb;
        if ($id <= 0) {
            return false;
        }

        $this->database->begin_transaction();
        if (false === $wpdb->update(
            $this->database->table('monitors'),
            ['group_id' => 0],
            ['group_id' => $id],
            ['%d'],
            ['%d']
        )) {
            $this->database->rollback_transaction();
            return false;
        }
        $deleted = $wpdb->delete($this->database->table('groups'), ['id' => $id], ['%d']);
        if (false === $deleted || 0 === $deleted) {
            $this->database->rollback_transaction();
            return false;
        }
        $this->database->commit_transaction();
        return true;
    }

    public function monitor_ids(int $group_id): array {
        global $wpdb;
        if ($group_id <= 0) {
            return [];
        }
        $ids = $wpdb->get_col($wpdb->prepare(
            "SELECT id FROM {$this->database->table('monitors')} WHERE group_id = %d ORDER BY name ASC",
            $group_id
        )) ?: [];
        return array_values(array_unique(array_filter(array_map('absint', $ids))));
    }

    private function apply_monitor_assignments(int $group_id, array $monitor_ids): bool {
        global $wpdb;
        $table = $this->database->table('monitors');
        $ids = array_values(array_unique(array_filter(array_map('absint', $monitor_ids))));
        if (false === $wpdb->update($table, ['group_id' => 0], ['group_id' => $group_id], ['%d'], ['%d'])) {
            return false;
        }
        if (!$ids) {
            return true;
        }

        $placeholders = implode(',', array_fill(0, count($ids), '%d'));
        return false !== $wpdb->query($wpdb->prepare(
            "UPDATE {$table} SET group_id = %d WHERE id IN ({$placeholders})",
            $group_id,
            ...$ids
        ));
    }

    private function format(array $row): array {
        $id = (int) ($row['id'] ?? 0);
        $monitors = $this->database->get_monitors([
            'group_id' => $id,
            'page' => 1,
            'per_page' => 500,
            'order_by' => 'name',
            'order' => 'ASC',
        ]);
        $statuses = ['up' => 0, 'down' => 0, 'slow' => 0, 'paused' => 0, 'content_error' => 0];
        $uptime = [];
        $response = [];
        $domains = 0;
        $ssl = 0;
        foreach ($monitors as $monitor) {
            $status = strtolower((string) ($monitor['status'] ?? ''));
            if (isset($statuses[$status])) {
                $statuses[$status]++;
            }
            $uptime[] = (float) ($monitor['uptime_30d'] ?? 0);
            if (isset($monitor['last_response_time']) && null !== $monitor['last_response_time']) {
                $response[] = (float) $monitor['last_response_time'];
            }
            if (in_array($monitor['domain_status'] ?? '', ['WARNING','HIGH_WARNING','CRITICAL','EXPIRED'], true)) {
                $domains++;
            }
            if (in_array($monitor['ssl_status'] ?? '', ['WARNING','HIGH_WARNING','CRITICAL','EXPIRED'], true)) {
                $ssl++;
            }
        }

        return [
            'id' => $id,
            'name' => (string) ($row['name'] ?? ''),
            'slug' => (string) ($row['slug'] ?? ''),
            'description' => (string) ($row['description'] ?? ''),
            'color' => (string) ($row['color'] ?? ''),
            'client_name' => (string) ($row['client_name'] ?? ''),
            'monitors' => array_map(static fn(array $monitor): int => (int) $monitor['id'], $monitors),
            'monitors_count' => count($monitors),
            'status_summary' => $statuses,
            'avg_uptime' => $uptime ? round(array_sum($uptime) / count($uptime), 2) : 0,
            'avg_response_time' => $response ? round(array_sum($response) / count($response), 2) : 0,
            'expiring_domains_count' => $domains,
            'expiring_ssl_count' => $ssl,
            'created_at' => $row['created_at'] ?? null,
            'updated_at' => $row['updated_at'] ?? null,
        ];
    }
}
