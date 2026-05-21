<?php
if (!defined('ABSPATH')) {
    exit;
}

class SUM_Database {
    private const DASHBOARD_CACHE_KEY = 'sum_dashboard_cache';

    public function table(string $name): string {
        global $wpdb;
        $map = [
            'monitors' => $wpdb->prefix . 'uptime_monitors',
            'checks' => $wpdb->prefix . 'uptime_checks',
            'incidents' => $wpdb->prefix . 'uptime_incidents',
            'settings' => $wpdb->prefix . 'uptime_settings',
            'alerts_log' => $wpdb->prefix . 'uptime_alerts_log',
            'reports' => $wpdb->prefix . 'uptime_reports',
            'report_send_logs' => $wpdb->prefix . 'uptime_report_send_logs',
            'groups' => $wpdb->prefix . 'uptime_groups',
            'group_monitors' => $wpdb->prefix . 'uptime_group_monitors',
            'incident_updates' => $wpdb->prefix . 'uptime_incident_updates',
            'audit_log' => $wpdb->prefix . 'uptime_audit_log',
        ];
        return $map[$name] ?? '';
    }

    public function create_tables(): void {
        SUM_Database_Schema::create($this);
    }

    public function ensure_default_options(): void {
        (new SUM_Settings_Repository($this))->ensure_defaults();
    }

    public function get_setting(string $key, ?string $default = null): ?string {
        return (new SUM_Settings_Repository($this))->get($key, $default);
    }

    public function set_setting(string $key, string $value): bool {
        return (new SUM_Settings_Repository($this))->set($key, $value);
    }

    public function get_settings(): array {
        return (new SUM_Settings_Repository($this))->all();
    }

    public function get_monitors(array $args = []): array {
        global $wpdb;
        $table = $this->table('monitors');
        $where = ['1=1'];
        $params = [];
        $status_arg = strtoupper(sanitize_text_field((string) ($args['status'] ?? '')));
        if ($status_arg && in_array($status_arg, ['UP', 'DOWN', 'SLOW', 'PAUSED', 'CHECKING', 'CONTENT_ERROR'], true)) {
            $where[] = 'status = %s';
            $params[] = $status_arg;
        } elseif ('DOMAIN_EXPIRING' === $status_arg) {
            $where[] = "domain_status IN ('WARNING','HIGH_WARNING','CRITICAL')";
        } elseif ('DOMAIN_EXPIRED' === $status_arg) {
            $where[] = "domain_status = 'EXPIRED'";
        } elseif ('SSL_EXPIRING' === $status_arg) {
            $where[] = "ssl_status IN ('WARNING','HIGH_WARNING','CRITICAL')";
        } elseif ('SSL_EXPIRED' === $status_arg) {
            $where[] = "ssl_status = 'EXPIRED'";
        }
        if (!empty($args['search'])) {
            $like = '%' . $wpdb->esc_like(sanitize_text_field((string) $args['search'])) . '%';
            $where[] = '(name LIKE %s OR url LIKE %s OR tags LIKE %s)';
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }
        if (!empty($args['group_id'])) {
            $where[] = 'group_id = %d';
            $params[] = absint($args['group_id']);
        }
        if (!empty($args['visible_to_user_id'])) {
            $where[] = 'FIND_IN_SET(%d, assigned_user_ids) > 0';
            $params[] = absint($args['visible_to_user_id']);
        }

        $allowed_order = ['name', 'status', 'last_checked_at', 'created_at', 'last_response_time', 'domain_expires_at', 'ssl_expires_at'];
        $order_by = in_array($args['order_by'] ?? '', $allowed_order, true) ? $args['order_by'] : 'created_at';
        $order = strtoupper((string) ($args['order'] ?? 'DESC')) === 'ASC' ? 'ASC' : 'DESC';
        $limit = max(1, min(500, absint($args['limit'] ?? $args['per_page'] ?? 500)));
        $page = max(1, absint($args['page'] ?? 1));
        $offset = isset($args['offset']) ? max(0, absint($args['offset'])) : (($page - 1) * $limit);
        $sql = "SELECT * FROM {$table} WHERE " . implode(' AND ', $where) . " ORDER BY {$order_by} {$order} LIMIT %d OFFSET %d";
        $params[] = $limit;
        $params[] = $offset;
        $sql = $wpdb->prepare($sql, $params);
        $rows = $wpdb->get_results($sql, ARRAY_A) ?: [];
        $stats = $this->monitor_stats_for_rows($rows);
        foreach ($rows as &$row) {
            $row = $this->format_monitor($row, $stats);
        }
        unset($row);

        if ($status_arg && !in_array($status_arg, ['UP', 'DOWN', 'SLOW', 'PAUSED', 'CHECKING', 'CONTENT_ERROR'], true)) {
            $rows = array_values(array_filter($rows, function ($row) use ($status_arg) {
                if ('DOMAIN_EXPIRING' === $status_arg) {
                    return in_array($row['domain_status'], ['WARNING', 'HIGH_WARNING', 'CRITICAL'], true);
                }
                if ('DOMAIN_EXPIRED' === $status_arg) {
                    return 'EXPIRED' === $row['domain_status'];
                }
                if ('SSL_EXPIRING' === $status_arg) {
                    return in_array($row['ssl_status'], ['WARNING', 'HIGH_WARNING', 'CRITICAL'], true);
                }
                if ('SSL_EXPIRED' === $status_arg) {
                    return 'EXPIRED' === $row['ssl_status'];
                }
                return true;
            }));
        }
        return $rows;
    }

    public function count_monitors(array $args = []): int {
        global $wpdb;
        $table = $this->table('monitors');
        $where = ['1=1'];
        $params = [];
        $status_arg = strtoupper(sanitize_text_field((string) ($args['status'] ?? '')));
        if ($status_arg && in_array($status_arg, ['UP', 'DOWN', 'SLOW', 'PAUSED', 'CHECKING', 'CONTENT_ERROR'], true)) {
            $where[] = 'status = %s';
            $params[] = $status_arg;
        } elseif ('DOMAIN_EXPIRING' === $status_arg) {
            $where[] = "domain_status IN ('WARNING','HIGH_WARNING','CRITICAL')";
        } elseif ('DOMAIN_EXPIRED' === $status_arg) {
            $where[] = "domain_status = 'EXPIRED'";
        } elseif ('SSL_EXPIRING' === $status_arg) {
            $where[] = "ssl_status IN ('WARNING','HIGH_WARNING','CRITICAL')";
        } elseif ('SSL_EXPIRED' === $status_arg) {
            $where[] = "ssl_status = 'EXPIRED'";
        }
        if (!empty($args['search'])) {
            $like = '%' . $wpdb->esc_like(sanitize_text_field((string) $args['search'])) . '%';
            $where[] = '(name LIKE %s OR url LIKE %s OR tags LIKE %s)';
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }
        if (!empty($args['group_id'])) {
            $where[] = 'group_id = %d';
            $params[] = absint($args['group_id']);
        }
        if (!empty($args['visible_to_user_id'])) {
            $where[] = 'FIND_IN_SET(%d, assigned_user_ids) > 0';
            $params[] = absint($args['visible_to_user_id']);
        }

        $sql = "SELECT COUNT(*) FROM {$table} WHERE " . implode(' AND ', $where);
        return (int) (empty($params) ? $wpdb->get_var($sql) : $wpdb->get_var($wpdb->prepare($sql, $params)));
    }

    public function user_can_access_monitor(int $monitor_id, int $user_id): bool {
        global $wpdb;
        $monitor_id = absint($monitor_id);
        $user_id = absint($user_id);
        if ($monitor_id <= 0 || $user_id <= 0) {
            return false;
        }
        $table = $this->table('monitors');
        $assigned = (string) $wpdb->get_var($wpdb->prepare("SELECT assigned_user_ids FROM {$table} WHERE id = %d", $monitor_id));
        $ids = array_filter(array_map('absint', preg_split('/[,;\s]+/', $assigned) ?: []));
        return in_array($user_id, $ids, true);
    }

    public function get_monitor(int $id): ?array {
        global $wpdb;
        $table = $this->table('monitors');
        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id = %d", $id), ARRAY_A);
        return $row ? $this->format_monitor($row) : null;
    }

    public function create_monitor(array $data): int {
        global $wpdb;
        $table = $this->table('monitors');
        $now = current_time('mysql');
        $url = sanitize_text_field((string) ($data['url'] ?? ''));
        if (in_array(sanitize_key((string) ($data['type'] ?? 'http')), ['http', 'ping'], true)) {
            $url = esc_url_raw($url);
        }
        $required_keyword = sanitize_textarea_field((string) ($data['required_keyword'] ?? ''));
        $forbidden_keyword = sanitize_textarea_field((string) ($data['forbidden_keyword'] ?? ''));
        if ('http' !== sanitize_key((string) ($data['type'] ?? 'http'))) {
            $required_keyword = '';
            $forbidden_keyword = '';
        }
        $content_check_enabled = ('' !== trim($required_keyword) || '' !== trim($forbidden_keyword)) ? 1 : 0;

        $group_id = absint($data['group_id'] ?? 0);
        $wpdb->insert($table, [
            'name' => sanitize_text_field($data['name'] ?? ''),
            'url' => $url,
            'type' => sanitize_key($data['type'] ?? 'http'),
            'interval_minutes' => absint($data['interval_minutes'] ?? 5),
            'timeout_seconds' => absint($data['timeout_seconds'] ?? 10),
            'accepted_status_codes' => SUM_HTTP_Options::sanitize_status_codes($data['accepted_status_codes'] ?? $this->get_setting('default_accepted_status_codes', SUM_HTTP_Options::DEFAULT_STATUS_CODES)),
            'http_method' => SUM_HTTP_Options::sanitize_method($data['http_method'] ?? $this->get_setting('default_http_method', 'GET')),
            'follow_redirects' => !empty($data['follow_redirects']) ? 1 : 0,
            'retry_count' => SUM_HTTP_Options::sanitize_retry_count($data['retry_count'] ?? 1),
            'retry_delay_ms' => SUM_HTTP_Options::sanitize_retry_delay_ms($data['retry_delay_ms'] ?? 250),
            'response_time_threshold_ms' => isset($data['response_time_threshold_ms']) ? absint($data['response_time_threshold_ms']) : absint($this->get_setting('default_response_threshold_ms', '3000')),
            'status' => 'CHECKING',
            'notifications_enabled' => !empty($data['notifications_enabled']) ? 1 : 0,
            'notification_email' => sanitize_email($data['notification_email'] ?? ''),
            'description' => sanitize_textarea_field($data['description'] ?? ''),
            'tags' => $this->sanitize_tags((string) ($data['tags'] ?? '')),
            'content_check_enabled' => $content_check_enabled,
            'required_keyword' => $required_keyword,
            'forbidden_keyword' => $forbidden_keyword,
            'content_case_sensitive' => !empty($data['content_case_sensitive']) ? 1 : 0,
            'content_error_mode' => sanitize_key($data['content_error_mode'] ?? 'CONTENT_ERROR'),
            'client_name' => sanitize_text_field($data['client_name'] ?? ''),
            'group_id' => $group_id,
            'assigned_user_ids' => $this->sanitize_id_list($data['assigned_user_ids'] ?? ''),
            'created_at' => $now,
            'updated_at' => $now,
        ], ['%s','%s','%s','%d','%d','%s','%s','%d','%d','%d','%d','%s','%d','%s','%s','%s','%d','%s','%s','%d','%s','%s','%d','%s','%s','%s']);
        $id = (int) $wpdb->insert_id;
        $this->clear_runtime_cache();
        return $id;
    }

    public function update_monitor(int $id, array $data): bool {
        global $wpdb;
        $table = $this->table('monitors');
        $url = sanitize_text_field((string) ($data['url'] ?? ''));
        if (in_array(sanitize_key((string) ($data['type'] ?? 'http')), ['http', 'ping'], true)) {
            $url = esc_url_raw($url);
        }
        $required_keyword = sanitize_textarea_field((string) ($data['required_keyword'] ?? ''));
        $forbidden_keyword = sanitize_textarea_field((string) ($data['forbidden_keyword'] ?? ''));
        if ('http' !== sanitize_key((string) ($data['type'] ?? 'http'))) {
            $required_keyword = '';
            $forbidden_keyword = '';
        }
        $content_check_enabled = ('' !== trim($required_keyword) || '' !== trim($forbidden_keyword)) ? 1 : 0;

        $group_id = absint($data['group_id'] ?? 0);
        $fields = [
            'name' => sanitize_text_field($data['name'] ?? ''),
            'url' => $url,
            'type' => sanitize_key($data['type'] ?? 'http'),
            'interval_minutes' => absint($data['interval_minutes'] ?? 5),
            'timeout_seconds' => absint($data['timeout_seconds'] ?? 10),
            'accepted_status_codes' => SUM_HTTP_Options::sanitize_status_codes($data['accepted_status_codes'] ?? $this->get_setting('default_accepted_status_codes', SUM_HTTP_Options::DEFAULT_STATUS_CODES)),
            'http_method' => SUM_HTTP_Options::sanitize_method($data['http_method'] ?? $this->get_setting('default_http_method', 'GET')),
            'follow_redirects' => !empty($data['follow_redirects']) ? 1 : 0,
            'retry_count' => SUM_HTTP_Options::sanitize_retry_count($data['retry_count'] ?? 1),
            'retry_delay_ms' => SUM_HTTP_Options::sanitize_retry_delay_ms($data['retry_delay_ms'] ?? 250),
            'response_time_threshold_ms' => isset($data['response_time_threshold_ms']) ? absint($data['response_time_threshold_ms']) : null,
            'notifications_enabled' => !empty($data['notifications_enabled']) ? 1 : 0,
            'notification_email' => sanitize_email($data['notification_email'] ?? ''),
            'description' => sanitize_textarea_field($data['description'] ?? ''),
            'tags' => $this->sanitize_tags((string) ($data['tags'] ?? '')),
            'content_check_enabled' => $content_check_enabled,
            'required_keyword' => $required_keyword,
            'forbidden_keyword' => $forbidden_keyword,
            'content_case_sensitive' => !empty($data['content_case_sensitive']) ? 1 : 0,
            'content_error_mode' => sanitize_key($data['content_error_mode'] ?? 'CONTENT_ERROR'),
            'client_name' => sanitize_text_field($data['client_name'] ?? ''),
            'group_id' => $group_id,
            'assigned_user_ids' => $this->sanitize_id_list($data['assigned_user_ids'] ?? ''),
            'updated_at' => current_time('mysql'),
        ];
        $updated = false !== $wpdb->update($table, $fields, ['id' => $id], ['%s','%s','%s','%d','%d','%s','%s','%d','%d','%d','%d','%d','%s','%s','%s','%d','%s','%s','%d','%s','%s','%d','%s','%s'], ['%d']);
        if ($updated) { $this->clear_runtime_cache(); }
        return $updated;
    }

    public function update_monitor_status(int $id, array $data): bool {
        global $wpdb;
        $table = $this->table('monitors');
        $updated = false !== $wpdb->update($table, [
            'status' => $this->normalize_status((string) ($data['status'] ?? 'CHECKING')),
            'last_status_code' => isset($data['status_code']) ? absint($data['status_code']) : null,
            'last_response_time' => isset($data['response_time']) ? (float) $data['response_time'] : null,
            'last_checked_at' => current_time('mysql'),
            'updated_at' => current_time('mysql'),
        ], ['id' => $id], ['%s','%d','%f','%s','%s'], ['%d']);
        if ($updated) { $this->clear_runtime_cache(); }
        return $updated;
    }

    public function update_domain_info(int $id, array $data): bool {
        global $wpdb;
        $table = $this->table('monitors');
        $updated = false !== $wpdb->update($table, [
            'domain_name' => sanitize_text_field((string) ($data['domain_name'] ?? '')),
            'domain_expires_at' => !empty($data['expires_at']) ? sanitize_text_field((string) $data['expires_at']) : null,
            'domain_days_left' => isset($data['days_left']) ? (int) $data['days_left'] : null,
            'domain_status' => $this->normalize_expiry_status((string) ($data['status'] ?? 'UNKNOWN')),
            'domain_last_checked_at' => current_time('mysql'),
            'domain_error_message' => sanitize_textarea_field((string) ($data['error_message'] ?? '')),
            'updated_at' => current_time('mysql'),
        ], ['id' => $id], ['%s','%s','%d','%s','%s','%s','%s'], ['%d']);
        if ($updated) { $this->clear_runtime_cache(); }
        return $updated;
    }

    public function update_ssl_info(int $id, array $data): bool {
        global $wpdb;
        $table = $this->table('monitors');
        $updated = false !== $wpdb->update($table, [
            'ssl_expires_at' => !empty($data['expires_at']) ? sanitize_text_field((string) $data['expires_at']) : null,
            'ssl_days_left' => isset($data['days_left']) ? (int) $data['days_left'] : null,
            'ssl_status' => $this->normalize_expiry_status((string) ($data['status'] ?? 'UNKNOWN')),
            'ssl_issuer' => sanitize_textarea_field((string) ($data['issuer'] ?? '')),
            'ssl_subject' => sanitize_textarea_field((string) ($data['subject'] ?? '')),
            'ssl_last_checked_at' => current_time('mysql'),
            'ssl_error_message' => sanitize_textarea_field((string) ($data['error_message'] ?? '')),
            'updated_at' => current_time('mysql'),
        ], ['id' => $id], ['%s','%d','%s','%s','%s','%s','%s','%s'], ['%d']);
        if ($updated) { $this->clear_runtime_cache(); }
        return $updated;
    }

    public function update_content_info(int $id, array $data): bool {
        global $wpdb;
        $updated = false !== $wpdb->update($this->table('monitors'), [
            'content_last_status' => sanitize_text_field((string) ($data['status'] ?? 'UNKNOWN')),
            'content_last_checked_at' => current_time('mysql'),
            'content_error_message' => sanitize_textarea_field((string) ($data['message'] ?? '')),
            'updated_at' => current_time('mysql'),
        ], ['id' => $id], ['%s','%s','%s','%s'], ['%d']);
        if ($updated) { $this->clear_runtime_cache(); }
        return $updated;
    }

    public function reset_monitor_uptime(int $id): bool {
        global $wpdb;
        $monitor = $this->get_monitor($id);
        if (!$monitor) {
            return false;
        }

        $now = current_time('mysql');

        // Uptime in SiteGuard is calculated from the checks table. To make the
        // monitor start from a clean 100% baseline, remove old checks and add
        // one fresh successful check. This avoids the confusing 0% state that
        // would appear when a monitor has no history at all.
        $wpdb->delete($this->table('checks'), ['monitor_id' => $id], ['%d']);

        $wpdb->insert($this->table('checks'), [
            'monitor_id' => $id,
            'status' => 'UP',
            'status_code' => 200,
            'response_time' => isset($monitor['last_response_time']) && null !== $monitor['last_response_time'] ? (float) $monitor['last_response_time'] : 0,
            'error_message' => '',
            'checked_at' => $now,
        ], ['%d','%s','%d','%f','%s','%s']);

        $incidents = $this->table('incidents');
        $open = $wpdb->get_results($wpdb->prepare("SELECT id, started_at FROM {$incidents} WHERE monitor_id = %d AND status = 'open'", $id), ARRAY_A) ?: [];
        foreach ($open as $incident) {
            $duration = max(0, strtotime($now) - strtotime((string) $incident['started_at']));
            $wpdb->update($incidents, [
                'resolved_at' => $now,
                'duration_seconds' => $duration,
                'status' => 'resolved',
            ], ['id' => (int) $incident['id']], ['%s','%d','%s'], ['%d']);
        }

        $updated = false !== $wpdb->update($this->table('monitors'), [
            'status' => 'UP',
            'last_status_code' => 200,
            'last_response_time' => isset($monitor['last_response_time']) && null !== $monitor['last_response_time'] ? (float) $monitor['last_response_time'] : 0,
            'last_checked_at' => $now,
            'content_last_status' => !empty($monitor['required_keyword']) ? 'UP' : ($monitor['content_last_status'] ?? null),
            'content_error_message' => '',
            'updated_at' => $now,
        ], ['id' => $id], ['%s','%d','%f','%s','%s','%s','%s'], ['%d']);
        if ($updated) { $this->clear_runtime_cache(); }
        return $updated;
    }

    public function delete_monitor(int $id): bool {
        global $wpdb;
        $wpdb->delete($this->table('checks'), ['monitor_id' => $id], ['%d']);
        $wpdb->delete($this->table('incidents'), ['monitor_id' => $id], ['%d']);
        $wpdb->delete($this->table('alerts_log'), ['monitor_id' => $id], ['%d']);
        $deleted = false !== $wpdb->delete($this->table('monitors'), ['id' => $id], ['%d']);
        if ($deleted) { $this->clear_runtime_cache(); }
        return $deleted;
    }

    public function duplicate_monitor(int $id): ?array {
        $monitor = $this->get_monitor($id);
        if (!$monitor) {
            return null;
        }
        $monitor['name'] = $monitor['name'] . ' - copy';
        $new_id = $this->create_monitor($monitor);
        return $this->get_monitor($new_id);
    }

    public function set_monitor_paused(int $id, bool $paused): bool {
        global $wpdb;
        $table = $this->table('monitors');
        $status = $paused ? 'PAUSED' : 'CHECKING';
        $updated = false !== $wpdb->update($table, ['status' => $status, 'updated_at' => current_time('mysql')], ['id' => $id], ['%s','%s'], ['%d']);
        if ($updated) { $this->clear_runtime_cache(); }
        return $updated;
    }

    public function mark_monitor_checking(int $id): bool {
        global $wpdb;
        $updated = false !== $wpdb->update($this->table('monitors'), [
            'status' => 'CHECKING',
            'last_checked_at' => '1970-01-01 00:00:00',
            'updated_at' => current_time('mysql'),
        ], ['id' => $id], ['%s','%s','%s'], ['%d']);
        if ($updated) { $this->clear_runtime_cache(); }
        return $updated;
    }

    public function bulk_update_status(array $ids, string $action): int {
        $count = 0;
        foreach ($ids as $id) {
            $id = absint($id);
            if ($id <= 0) {
                continue;
            }
            if ('pause' === $action && $this->set_monitor_paused($id, true)) {
                $count++;
            } elseif ('resume' === $action && $this->set_monitor_paused($id, false)) {
                $count++;
            } elseif ('delete' === $action && $this->delete_monitor($id)) {
                $count++;
            }
        }
        return $count;
    }

    public function get_due_monitors(): array {
        global $wpdb;
        $table = $this->table('monitors');
        $sql = "SELECT * FROM {$table}
            WHERE status != 'PAUSED'
            AND (
                last_checked_at IS NULL
                OR TIMESTAMPDIFF(MINUTE, last_checked_at, %s) >= interval_minutes
            )
            ORDER BY COALESCE(last_checked_at, '1970-01-01') ASC
            LIMIT 25";
        $rows = $wpdb->get_results($wpdb->prepare($sql, current_time('mysql')), ARRAY_A) ?: [];
        foreach ($rows as &$row) {
            $row = $this->format_monitor($row);
        }
        return $rows;
    }

    public function get_due_domain_monitors(): array {
        return $this->get_due_meta_monitors('domain_last_checked_at', 'domain');
    }

    public function get_due_ssl_monitors(): array {
        return $this->get_due_meta_monitors('ssl_last_checked_at', 'ssl');
    }
    private function get_due_meta_monitors(string $column, string $kind): array {
        global $wpdb;
        $table = $this->table('monitors');
        $sql = "SELECT * FROM {$table}
            WHERE status != 'PAUSED'
            AND type = 'http'
            AND ({$column} IS NULL OR TIMESTAMPDIFF(HOUR, {$column}, %s) >= %d)
            ORDER BY COALESCE({$column}, '1970-01-01') ASC
            LIMIT 10";
        $frequency = 'ssl' === $kind ? absint($this->get_setting('ssl_check_frequency_hours', '24')) : absint($this->get_setting('domain_check_frequency_hours', '24'));
        $frequency = max(6, min(168, $frequency));
        $rows = $wpdb->get_results($wpdb->prepare($sql, current_time('mysql'), $frequency), ARRAY_A) ?: [];
        $formatted = [];
        foreach ($rows as $row) {
            $row = $this->format_monitor($row);
            if ('ssl' === $kind && 'https' !== wp_parse_url((string) $row['url'], PHP_URL_SCHEME)) {
                continue;
            }
            $formatted[] = $row;
        }
        return $formatted;
    }

    public function insert_check(int $monitor_id, array $result): int {
        global $wpdb;
        $table = $this->table('checks');
        $wpdb->insert($table, [
            'monitor_id' => $monitor_id,
            'status' => $this->normalize_status((string) ($result['status'] ?? 'DOWN')),
            'status_code' => isset($result['status_code']) ? absint($result['status_code']) : null,
            'response_time' => isset($result['response_time']) ? (float) $result['response_time'] : null,
            'error_message' => sanitize_textarea_field($result['error_message'] ?? ''),
            'checked_at' => current_time('mysql'),
        ], ['%d','%s','%d','%f','%s','%s']);
        $this->clear_runtime_cache();
        return (int) $wpdb->insert_id;
    }

    public function get_checks(int $monitor_id, int $limit = 100): array {
        global $wpdb;
        $table = $this->table('checks');
        $rows = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$table} WHERE monitor_id = %d ORDER BY checked_at DESC LIMIT %d", $monitor_id, $limit), ARRAY_A) ?: [];
        return array_map([$this, 'format_check'], $rows);
    }

    public function get_incidents(array $args = []): array {
        global $wpdb;
        $incidents = $this->table('incidents');
        $monitors = $this->table('monitors');
        $where = ['1=1'];
        $params = [];
        if (!empty($args['monitor_id'])) {
            $where[] = 'i.monitor_id = %d';
            $params[] = absint($args['monitor_id']);
        }
        if (!empty($args['status'])) {
            $where[] = 'i.status = %s';
            $params[] = sanitize_key((string) $args['status']);
        }
        if (!empty($args['visible_to_user_id'])) {
            $where[] = 'FIND_IN_SET(%d, m.assigned_user_ids) > 0';
            $params[] = absint($args['visible_to_user_id']);
        }
        $limit = max(1, min(5000, absint($args['limit'] ?? 100)));
        $sql = "SELECT i.*, m.name AS monitor_name, m.url AS monitor_url
            FROM {$incidents} i
            LEFT JOIN {$monitors} m ON m.id = i.monitor_id
            WHERE " . implode(' AND ', $where) . " ORDER BY i.started_at DESC LIMIT %d";
        $params[] = $limit;
        return $wpdb->get_results($wpdb->prepare($sql, $params), ARRAY_A) ?: [];
    }

    public function get_incident(int $incident_id): ?array {
        global $wpdb;
        $incident_id = absint($incident_id);
        if ($incident_id <= 0) {
            return null;
        }
        $incidents = $this->table('incidents');
        $monitors = $this->table('monitors');
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT i.*, m.name AS monitor_name, m.url AS monitor_url FROM {$incidents} i LEFT JOIN {$monitors} m ON m.id = i.monitor_id WHERE i.id = %d",
            $incident_id
        ), ARRAY_A);
        return $row ?: null;
    }

    public function get_open_incident(int $monitor_id): ?array {
        global $wpdb;
        $table = $this->table('incidents');
        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE monitor_id = %d AND status = 'open' ORDER BY started_at DESC LIMIT 1", $monitor_id), ARRAY_A);
        return $row ?: null;
    }

    public function create_incident(int $monitor_id, string $reason): int {
        global $wpdb;
        $table = $this->table('incidents');
        $wpdb->insert($table, [
            'monitor_id' => $monitor_id,
            'started_at' => current_time('mysql'),
            'reason' => sanitize_textarea_field($reason),
            'status' => 'open',
        ], ['%d','%s','%s','%s']);
        $this->clear_runtime_cache();
        return (int) $wpdb->insert_id;
    }

    public function resolve_incident(int $incident_id): bool {
        global $wpdb;
        $table = $this->table('incidents');
        $incident = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id = %d", $incident_id), ARRAY_A);
        if (!$incident) {
            return false;
        }
        $resolved_at = current_time('mysql');
        $duration = max(0, strtotime($resolved_at) - strtotime((string) $incident['started_at']));
        $updated = false !== $wpdb->update($table, [
            'resolved_at' => $resolved_at,
            'duration_seconds' => $duration,
            'status' => 'resolved',
        ], ['id' => $incident_id], ['%s','%d','%s'], ['%d']);
        if ($updated) { $this->clear_runtime_cache(); }
        return $updated;
    }

    public function calculate_uptime(int $monitor_id, int $hours = 720): float {
        global $wpdb;
        $table = $this->table('checks');
        $since = date('Y-m-d H:i:s', current_time('timestamp') - ($hours * HOUR_IN_SECONDS));
        $total = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$table} WHERE monitor_id = %d AND checked_at >= %s", $monitor_id, $since));
        if ($total === 0) {
            return 0.0;
        }
        $up = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$table} WHERE monitor_id = %d AND checked_at >= %s AND status IN ('UP','SLOW')", $monitor_id, $since));
        return round(($up / $total) * 100, 2);
    }

    public function average_response_time(int $monitor_id, int $hours = 720): float {
        global $wpdb;
        $table = $this->table('checks');
        $since = date('Y-m-d H:i:s', current_time('timestamp') - ($hours * HOUR_IN_SECONDS));
        $avg = $wpdb->get_var($wpdb->prepare("SELECT AVG(response_time) FROM {$table} WHERE monitor_id = %d AND checked_at >= %s AND response_time IS NOT NULL", $monitor_id, $since));
        return $avg ? round((float) $avg, 2) : 0.0;
    }

    public function current_status_since(int $monitor_id, string $status, ?string $created_at = null): ?string {
        global $wpdb;
        $checks = $this->table('checks');
        $monitor_id = absint($monitor_id);
        if ($monitor_id <= 0) {
            return $created_at ?: null;
        }

        $status = strtoupper($status);
        if (in_array($status, ['DOWN', 'CONTENT_ERROR'], true)) {
            $current_condition = "status IN ('DOWN','CONTENT_ERROR')";
            $opposite_condition = "status NOT IN ('DOWN','CONTENT_ERROR')";
        } elseif (in_array($status, ['UP', 'SLOW'], true)) {
            $current_condition = "status IN ('UP','SLOW')";
            $opposite_condition = "status NOT IN ('UP','SLOW')";
        } else {
            return $created_at ?: null;
        }

        $last_opposite = $wpdb->get_var($wpdb->prepare(
            "SELECT checked_at FROM {$checks} WHERE monitor_id = %d AND {$opposite_condition} ORDER BY checked_at DESC LIMIT 1",
            $monitor_id
        ));

        if ($last_opposite) {
            $since = $wpdb->get_var($wpdb->prepare(
                "SELECT MIN(checked_at) FROM {$checks} WHERE monitor_id = %d AND checked_at > %s AND {$current_condition}",
                $monitor_id,
                $last_opposite
            ));
            return $since ?: ($created_at ?: null);
        }

        $first_current = $wpdb->get_var($wpdb->prepare(
            "SELECT MIN(checked_at) FROM {$checks} WHERE monitor_id = %d AND {$current_condition}",
            $monitor_id
        ));

        if (in_array($status, ['UP', 'SLOW'], true) && $created_at) {
            return $created_at;
        }

        return $first_current ?: ($created_at ?: null);
    }

    public function dashboard(): array {
        $cached = $this->get_cached_dashboard();
        if (null !== $cached) {
            return $cached;
        }

        global $wpdb;
        $monitors = $this->table('monitors');
        $checks = $this->table('checks');
        $total = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$monitors}");
        $active = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$monitors} WHERE status != 'PAUSED'");
        $down = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$monitors} WHERE status = 'DOWN'");
        $slow = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$monitors} WHERE status = 'SLOW'");
        $domain_expiring = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$monitors} WHERE domain_status IN ('WARNING','HIGH_WARNING','CRITICAL','EXPIRED')");
        $ssl_expiring = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$monitors} WHERE ssl_status IN ('WARNING','HIGH_WARNING','CRITICAL','EXPIRED')");
        $content_errors = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$monitors} WHERE status = 'CONTENT_ERROR' OR content_last_status = 'CONTENT_ERROR'");
        $avg_response = (float) $wpdb->get_var("SELECT AVG(response_time) FROM {$checks} WHERE response_time IS NOT NULL AND checked_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)");
        $monitor_rows = $this->get_monitors(['limit' => 10, 'order_by' => 'last_checked_at']);
        $since_30d = date('Y-m-d H:i:s', current_time('timestamp') - (720 * HOUR_IN_SECONDS));
        $checks_total = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$checks} WHERE checked_at >= %s", $since_30d));
        $checks_ok = $checks_total > 0 ? (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$checks} WHERE checked_at >= %s AND status IN ('UP','SLOW')", $since_30d)) : 0;
        $avg_uptime = $checks_total > 0 ? round(($checks_ok / $checks_total) * 100, 2) : 0;
        $dashboard = [
            'totals' => [
                'monitors' => $total,
                'active' => $active,
                'down' => $down,
                'slow' => $slow,
                'domain_expiring' => $domain_expiring,
                'ssl_expiring' => $ssl_expiring,
                'content_errors' => $content_errors,
                'avg_uptime' => $avg_uptime,
                'avg_response_time' => round($avg_response, 2),
            ],
            'monitors' => $monitor_rows,
            'incidents' => $this->get_incidents(['limit' => 8]),
            'checks' => $this->recent_checks(8),
            'slowest' => $this->slowest_monitors(8),
            'expiring_domains' => $this->expiring_domains(8),
            'expiring_ssl' => $this->expiring_ssl(8),
        ];
        $this->set_cached_dashboard($dashboard);
        return $dashboard;
    }

    public function slowest_monitors(int $limit = 10): array {
        return $this->get_monitors(['limit' => $limit, 'order_by' => 'last_response_time', 'order' => 'DESC']);
    }

    public function expiring_domains(int $limit = 10): array {
        global $wpdb;
        $table = $this->table('monitors');
        $rows = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$table} WHERE domain_status IN ('WARNING','HIGH_WARNING','CRITICAL','EXPIRED') ORDER BY domain_days_left ASC LIMIT %d", $limit), ARRAY_A) ?: [];
        return array_map([$this, 'format_monitor'], $rows);
    }

    public function expiring_ssl(int $limit = 10): array {
        global $wpdb;
        $table = $this->table('monitors');
        $rows = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$table} WHERE ssl_status IN ('WARNING','HIGH_WARNING','CRITICAL','EXPIRED') ORDER BY ssl_days_left ASC LIMIT %d", $limit), ARRAY_A) ?: [];
        return array_map([$this, 'format_monitor'], $rows);
    }

    public function recent_checks(int $limit = 20): array {
        global $wpdb;
        $checks = $this->table('checks');
        $monitors = $this->table('monitors');
        return $wpdb->get_results($wpdb->prepare("SELECT c.*, m.name AS monitor_name, m.url AS monitor_url FROM {$checks} c LEFT JOIN {$monitors} m ON m.id = c.monitor_id ORDER BY c.checked_at DESC LIMIT %d", $limit), ARRAY_A) ?: [];
    }

    public function get_monitor_details(int $id): ?array {
        $monitor = $this->get_monitor($id);
        if (!$monitor) {
            return null;
        }
        $monitor['uptime_24h'] = $this->calculate_uptime($id, 24);
        $monitor['uptime_7d'] = $this->calculate_uptime($id, 168);
        $monitor['uptime_30d'] = $this->calculate_uptime($id, 720);
        $monitor['avg_response_24h'] = $this->average_response_time($id, 24);
        $monitor['checks'] = $this->get_checks($id, 100);
        $monitor['incidents'] = $this->get_incidents(['monitor_id' => $id, 'limit' => 30]);
        $monitor['alerts'] = $this->get_alerts(['monitor_id' => $id, 'limit' => 30]);
        return $monitor;
    }

    public function cleanup_old_checks(): int {
        global $wpdb;
        $days = max(7, absint($this->get_setting('retention_days', '90')));
        $before = date('Y-m-d H:i:s', current_time('timestamp') - ($days * DAY_IN_SECONDS));
        return (int) $wpdb->query($wpdb->prepare("DELETE FROM {$this->table('checks')} WHERE checked_at < %s", $before));
    }

    public function cleanup_old_alerts(): int {
        global $wpdb;
        $days = max(30, absint($this->get_setting('alerts_retention_days', '180')));
        $before = date('Y-m-d H:i:s', current_time('timestamp') - ($days * DAY_IN_SECONDS));
        return (int) $wpdb->query($wpdb->prepare("DELETE FROM {$this->table('alerts_log')} WHERE sent_at < %s", $before));
    }

    public function insert_alert(int $monitor_id, string $type, string $level, string $message, string $sent_to, ?int $threshold = null): int {
        return (new SUM_Alert_Log_Repository($this))->insert($monitor_id, $type, $level, $message, $sent_to, $threshold);
    }

    public function alert_recently_sent(int $monitor_id, string $type, string $level, int $hours = 24): bool {
        return (new SUM_Alert_Log_Repository($this))->recently_sent($monitor_id, $type, $level, $hours);
    }

    public function get_alerts(array $args = []): array {
        return (new SUM_Alert_Log_Repository($this))->list($args);
    }

    public function get_groups(): array {
        global $wpdb;
        $groups = $wpdb->get_results("SELECT * FROM {$this->table('groups')} ORDER BY name ASC", ARRAY_A) ?: [];
        return array_map([$this, 'format_group'], $groups);
    }

    public function get_groups_lite(): array {
        global $wpdb;
        $groups = $wpdb->get_results("SELECT id, name, slug, description, color, client_name, created_at, updated_at FROM {$this->table('groups')} ORDER BY name ASC", ARRAY_A) ?: [];
        return array_map(function ($row) {
            return [
                'id' => (int) ($row['id'] ?? 0),
                'name' => (string) ($row['name'] ?? ''),
                'slug' => (string) ($row['slug'] ?? ''),
                'description' => (string) ($row['description'] ?? ''),
                'color' => (string) ($row['color'] ?? ''),
                'client_name' => (string) ($row['client_name'] ?? ''),
                'monitors_count' => count($this->get_group_monitor_ids((int) ($row['id'] ?? 0))),
                'created_at' => $row['created_at'] ?? null,
                'updated_at' => $row['updated_at'] ?? null,
            ];
        }, $groups);
    }

    private function get_group_basic(int $id): ?array {
        global $wpdb;
        $row = $wpdb->get_row($wpdb->prepare("SELECT id, name, color, client_name FROM {$this->table('groups')} WHERE id = %d", $id), ARRAY_A);
        if (!$row) {
            return null;
        }
        return [
            'id' => (int) ($row['id'] ?? 0),
            'name' => (string) ($row['name'] ?? ''),
            'color' => (string) ($row['color'] ?? ''),
            'client_name' => (string) ($row['client_name'] ?? ''),
        ];
    }

    public function get_group(int $id): ?array {
        global $wpdb;
        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$this->table('groups')} WHERE id = %d", $id), ARRAY_A);
        return $row ? $this->format_group($row) : null;
    }

    public function create_group(array $data): int {
        global $wpdb;
        $now = current_time('mysql');
        $name = sanitize_text_field($data['name'] ?? '');
        $slug = sanitize_title($data['slug'] ?? $name);
        $wpdb->insert($this->table('groups'), [
            'name' => $name,
            'slug' => $slug,
            'description' => sanitize_textarea_field($data['description'] ?? ''),
            'color' => sanitize_hex_color($data['color'] ?? '') ?: '',
            'client_name' => sanitize_text_field($data['client_name'] ?? ''),
            'created_at' => $now,
            'updated_at' => $now,
        ], ['%s','%s','%s','%s','%s','%s','%s']);
        $id = (int) $wpdb->insert_id;
        $this->sync_group_monitors($id, is_array($data['monitors'] ?? null) ? $data['monitors'] : []);
        return $id;
    }

    public function update_group(int $id, array $data): bool {
        global $wpdb;
        $name = sanitize_text_field($data['name'] ?? '');
        $ok = false !== $wpdb->update($this->table('groups'), [
            'name' => $name,
            'slug' => sanitize_title($data['slug'] ?? $name),
            'description' => sanitize_textarea_field($data['description'] ?? ''),
            'color' => sanitize_hex_color($data['color'] ?? '') ?: '',
            'client_name' => sanitize_text_field($data['client_name'] ?? ''),
            'updated_at' => current_time('mysql'),
        ], ['id' => $id], ['%s','%s','%s','%s','%s','%s'], ['%d']);
        if (array_key_exists('monitors', $data) && is_array($data['monitors'])) {
            $this->sync_group_monitors($id, $data['monitors']);
        }
        return $ok;
    }

    public function delete_group(int $id): bool {
        global $wpdb;
        $wpdb->delete($this->table('group_monitors'), ['group_id' => $id], ['%d']);
        $wpdb->update($this->table('monitors'), ['group_id' => 0], ['group_id' => $id], ['%d'], ['%d']);
        return false !== $wpdb->delete($this->table('groups'), ['id' => $id], ['%d']);
    }

    public function sync_group_monitors(int $group_id, array $monitor_ids): void {
        global $wpdb;
        $group_id = absint($group_id);
        if ($group_id <= 0) { return; }
        $monitors = $this->table('monitors');
        $ids = array_values(array_unique(array_filter(array_map('absint', $monitor_ids))));
        // Single source of truth: uptime_monitors.group_id. A monitor can belong to only one group.
        $wpdb->update($monitors, ['group_id' => 0], ['group_id' => $group_id], ['%d'], ['%d']);
        foreach ($ids as $monitor_id) {
            $wpdb->update($monitors, ['group_id' => $group_id], ['id' => $monitor_id], ['%d'], ['%d']);
        }
    }

    public function add_monitor_to_group(int $group_id, int $monitor_id): bool {
        global $wpdb;
        $group_id = absint($group_id);
        $monitor_id = absint($monitor_id);
        if ($group_id <= 0 || $monitor_id <= 0) { return false; }
        return false !== $wpdb->update($this->table('monitors'), ['group_id' => $group_id], ['id' => $monitor_id], ['%d'], ['%d']);
    }

    public function remove_monitor_from_group(int $group_id, int $monitor_id): bool {
        global $wpdb;
        $group_id = absint($group_id);
        $monitor_id = absint($monitor_id);
        if ($group_id <= 0 || $monitor_id <= 0) { return false; }
        return false !== $wpdb->update($this->table('monitors'), ['group_id' => 0], ['id' => $monitor_id, 'group_id' => $group_id], ['%d'], ['%d','%d']);
    }

    public function get_group_monitor_ids(int $group_id): array {
        global $wpdb;
        $group_id = absint($group_id);
        if ($group_id <= 0) { return []; }
        $ids = $wpdb->get_col($wpdb->prepare(
            "SELECT id FROM {$this->table('monitors')} WHERE group_id = %d ORDER BY name ASC",
            $group_id
        )) ?: [];
        return array_values(array_unique(array_filter(array_map('absint', $ids))));
    }

    private function format_group(array $row): array {
        $id = (int) $row['id'];
        $monitors = [];
        foreach ($this->get_group_monitor_ids($id) as $monitor_id) {
            $monitor = $this->get_monitor((int) $monitor_id);
            if ($monitor) { $monitors[] = $monitor; }
        }
        $statuses = ['up'=>0,'down'=>0,'slow'=>0,'paused'=>0,'content_error'=>0];
        $uptime = [];
        $response = [];
        $domains = 0;
        $ssl = 0;
        foreach ($monitors as $m) {
            $st = strtolower((string) ($m['status'] ?? ''));
            if ($st === 'up') { $statuses['up']++; }
            if ($st === 'down') { $statuses['down']++; }
            if ($st === 'slow') { $statuses['slow']++; }
            if ($st === 'paused') { $statuses['paused']++; }
            if ($st === 'content_error') { $statuses['content_error']++; }
            $uptime[] = (float) ($m['uptime_30d'] ?? 0);
            if (isset($m['last_response_time'])) { $response[] = (float) $m['last_response_time']; }
            if (in_array($m['domain_status'] ?? '', ['WARNING','HIGH_WARNING','CRITICAL','EXPIRED'], true)) { $domains++; }
            if (in_array($m['ssl_status'] ?? '', ['WARNING','HIGH_WARNING','CRITICAL','EXPIRED'], true)) { $ssl++; }
        }
        return [
            'id' => $id,
            'name' => (string) ($row['name'] ?? ''),
            'slug' => (string) ($row['slug'] ?? ''),
            'description' => (string) ($row['description'] ?? ''),
            'color' => (string) ($row['color'] ?? ''),
            'client_name' => (string) ($row['client_name'] ?? ''),
            'monitors' => array_map(static fn($m) => (int) $m['id'], $monitors),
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

    public function count_consecutive_failures(int $monitor_id): int {
        global $wpdb;
        $monitor_id = absint($monitor_id);
        if ($monitor_id <= 0) { return 0; }
        $rows = $wpdb->get_col($wpdb->prepare(
            "SELECT status FROM {$this->table('checks')} WHERE monitor_id = %d ORDER BY checked_at DESC, id DESC LIMIT 10",
            $monitor_id
        )) ?: [];
        $count = 0;
        foreach ($rows as $status) {
            if (in_array(strtoupper((string) $status), ['DOWN', 'CONTENT_ERROR'], true)) {
                $count++;
                continue;
            }
            break;
        }
        return $count;
    }

    public function add_audit_log(string $action, string $object_type = '', $object_id = '', string $description = '', $old_value = null, $new_value = null): int {
        return (new SUM_Audit_Log_Repository($this))->add($action, $object_type, $object_id, $description, $old_value, $new_value);
    }

    public function get_audit_logs(int $page = 1, int $per_page = 10): array {
        return (new SUM_Audit_Log_Repository($this))->list($page, $per_page);
    }

    public function normalize_expiry_status(string $status): string {
        return SUM_Monitor_Normalizer::normalize_expiry_status($status);
    }

    public function expiry_status_from_days(?int $days_left): string {
        return $this->expiry_status_from_days_for_kind('default', $days_left);
    }

    public function expiry_status_from_days_for_kind(string $kind, ?int $days_left): string {
        if (null === $days_left) {
            return 'UNKNOWN';
        }
        if ($days_left < 0) {
            return 'EXPIRED';
        }
        $setting_key = 'ssl' === $kind ? 'ssl_alert_thresholds' : ('domain' === $kind ? 'domain_alert_thresholds' : '');
        $thresholds = [30, 14, 7];
        if ($setting_key) {
            $raw = (string) $this->get_setting($setting_key, 'domain' === $kind ? '60,30,14,7,1' : '30,14,7,1');
            $parsed = array_values(array_filter(array_map('absint', explode(',', $raw))));
            rsort($parsed);
            if (count($parsed) >= 3) {
                $thresholds = array_slice($parsed, 0, 3);
            }
        }
        $warning = max($thresholds);
        $critical = min($thresholds);
        $high = array_values(array_diff($thresholds, [$warning, $critical]));
        $high = $high ? (int) $high[0] : 14;
        if ($days_left <= $critical) {
            return 'CRITICAL';
        }
        if ($days_left <= $high) {
            return 'HIGH_WARNING';
        }
        if ($days_left <= $warning) {
            return 'WARNING';
        }
        return 'OK';
    }

    private function monitor_stats_for_rows(array $rows): array {
        global $wpdb;
        if (empty($rows)) {
            return [];
        }
        $ids = array_values(array_unique(array_filter(array_map(static function ($row) {
            return absint($row['id'] ?? 0);
        }, $rows))));
        if (empty($ids)) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($ids), '%d'));
        $checks = $this->table('checks');
        $now = current_time('timestamp');
        $windows = [
            'uptime_24h' => 24,
            'uptime_7d' => 168,
            'uptime_30d' => 720,
        ];
        $stats = [];
        foreach ($ids as $id) {
            $stats[$id] = [
                'uptime_24h' => 0.0,
                'uptime_7d' => 0.0,
                'uptime_30d' => 0.0,
                'status_since' => null,
            ];
        }

        foreach ($windows as $key => $hours) {
            $since = date('Y-m-d H:i:s', $now - ($hours * HOUR_IN_SECONDS));
            $params = array_merge([$since], $ids);
            $sql = "SELECT monitor_id, COUNT(*) AS total, SUM(CASE WHEN status IN ('UP','SLOW') THEN 1 ELSE 0 END) AS ok_count FROM {$checks} WHERE checked_at >= %s AND monitor_id IN ({$placeholders}) GROUP BY monitor_id";
            $rows_stats = $wpdb->get_results($wpdb->prepare($sql, $params), ARRAY_A) ?: [];
            foreach ($rows_stats as $row) {
                $monitor_id = absint($row['monitor_id'] ?? 0);
                $total = max(0, (int) ($row['total'] ?? 0));
                $ok = max(0, (int) ($row['ok_count'] ?? 0));
                if ($monitor_id && $total > 0) {
                    $stats[$monitor_id][$key] = round(($ok / $total) * 100, 2);
                }
            }
        }

        foreach ($this->batch_status_since_for_rows($rows) as $monitor_id => $since) {
            if (isset($stats[$monitor_id])) {
                $stats[$monitor_id]['status_since'] = $since;
            }
        }

        return $stats;
    }

    private function batch_status_since_for_rows(array $rows): array {
        global $wpdb;
        $checks = $this->table('checks');
        $groups = [
            'up' => ['ids' => [], 'current' => "status IN ('UP','SLOW')", 'opposite' => "status NOT IN ('UP','SLOW')"],
            'down' => ['ids' => [], 'current' => "status IN ('DOWN','CONTENT_ERROR')", 'opposite' => "status NOT IN ('DOWN','CONTENT_ERROR')"],
        ];
        $fallbacks = [];
        foreach ($rows as $row) {
            $id = absint($row['id'] ?? 0);
            if (!$id) { continue; }
            $status = strtoupper((string) ($row['status'] ?? ''));
            $fallbacks[$id] = $row['created_at'] ?? null;
            if (in_array($status, ['UP', 'SLOW'], true)) {
                $groups['up']['ids'][] = $id;
            } elseif (in_array($status, ['DOWN', 'CONTENT_ERROR'], true)) {
                $groups['down']['ids'][] = $id;
            }
        }

        $result = [];
        foreach ($groups as $group_key => $group) {
            $ids = array_values(array_unique(array_filter(array_map('absint', $group['ids']))));
            if (empty($ids)) { continue; }
            $placeholders = implode(',', array_fill(0, count($ids), '%d'));
            $derived = "SELECT monitor_id, MAX(checked_at) AS last_opposite FROM {$checks} WHERE monitor_id IN ({$placeholders}) AND {$group['opposite']} GROUP BY monitor_id";
            $sql = "SELECT c.monitor_id, MIN(c.checked_at) AS since_at FROM {$checks} c INNER JOIN ({$derived}) o ON o.monitor_id = c.monitor_id WHERE c.checked_at > o.last_opposite AND {$group['current']} GROUP BY c.monitor_id";
            $rows_since = $wpdb->get_results($wpdb->prepare($sql, $ids), ARRAY_A) ?: [];
            foreach ($rows_since as $row_since) {
                $monitor_id = absint($row_since['monitor_id'] ?? 0);
                if ($monitor_id) {
                    $result[$monitor_id] = $row_since['since_at'] ?: ($fallbacks[$monitor_id] ?? null);
                }
            }

            $missing = array_values(array_diff($ids, array_keys($result)));
            if (empty($missing)) { continue; }
            if ('up' === $group_key) {
                foreach ($missing as $monitor_id) {
                    $result[$monitor_id] = $fallbacks[$monitor_id] ?? null;
                }
                continue;
            }

            $missing_placeholders = implode(',', array_fill(0, count($missing), '%d'));
            $first_sql = "SELECT monitor_id, MIN(checked_at) AS since_at FROM {$checks} WHERE monitor_id IN ({$missing_placeholders}) AND {$group['current']} GROUP BY monitor_id";
            $first_rows = $wpdb->get_results($wpdb->prepare($first_sql, $missing), ARRAY_A) ?: [];
            foreach ($first_rows as $first_row) {
                $monitor_id = absint($first_row['monitor_id'] ?? 0);
                if ($monitor_id) {
                    $result[$monitor_id] = $first_row['since_at'] ?: ($fallbacks[$monitor_id] ?? null);
                }
            }
            foreach ($missing as $monitor_id) {
                if (!array_key_exists($monitor_id, $result)) {
                    $result[$monitor_id] = $fallbacks[$monitor_id] ?? null;
                }
            }
        }
        return $result;
    }

    private function get_cached_dashboard(): ?array {
        if (!function_exists('get_transient')) {
            return null;
        }
        $cached = get_transient(self::DASHBOARD_CACHE_KEY);
        return is_array($cached) ? $cached : null;
    }

    private function set_cached_dashboard(array $dashboard): void {
        if (function_exists('set_transient')) {
            set_transient(self::DASHBOARD_CACHE_KEY, $dashboard, 30);
        }
    }

    private function clear_runtime_cache(): void {
        if (function_exists('delete_transient')) {
            delete_transient(self::DASHBOARD_CACHE_KEY);
        }
    }

    private function sanitize_tags(string $tags): string {
        $parts = array_filter(array_map('trim', explode(',', $tags)));
        $parts = array_map('sanitize_text_field', $parts);
        return implode(', ', array_slice(array_unique($parts), 0, 20));
    }

    private function sanitize_id_list($value): string {
        $items = is_array($value) ? $value : preg_split('/[,;\s]+/', (string) $value);
        $ids = array_values(array_unique(array_filter(array_map('absint', $items ?: []))));
        return implode(',', $ids);
    }

    private function format_monitor(array $row, array $stats = []): array {
        $row = SUM_Monitor_Normalizer::format_monitor_base($row);
        $id = (int) $row['id'];
        if (isset($stats[$id])) {
            $row['uptime_24h'] = $stats[$id]['uptime_24h'];
            $row['uptime_7d'] = $stats[$id]['uptime_7d'];
            $row['uptime_30d'] = $stats[$id]['uptime_30d'];
            $row['status_since'] = $stats[$id]['status_since'] ?: ($row['created_at'] ?? null);
        } else {
            $row['uptime_24h'] = $this->calculate_uptime($id, 24);
            $row['uptime_7d'] = $this->calculate_uptime($id, 168);
            $row['uptime_30d'] = $this->calculate_uptime($id, 720);
            $row['status_since'] = $this->current_status_since($id, (string) ($row['status'] ?? ''), $row['created_at'] ?? null);
        }
        $row['group_id'] = isset($row['group_id']) ? (int) $row['group_id'] : 0;
        $row['group_name'] = $row['group_name'] ?? '';
        $row['group_color'] = $row['group_color'] ?? '';
        if ($row['group_id'] && empty($row['group_name'])) {
            // Use lightweight group lookup here. Calling get_group() formats the group
            // with its monitors, which can call get_monitor() again and create a
            // recursive loop that makes /monitors look like it loads forever.
            $group = $this->get_group_basic((int) $row['group_id']);
            if ($group) {
                $row['group_name'] = $group['name'];
                $row['group_color'] = $group['color'];
                $row['client_name'] = $row['client_name'] ?: $group['client_name'];
            }
        }
        return $row;
    }

    private function format_check(array $row): array {
        return SUM_Monitor_Normalizer::format_check($row);
    }

}
