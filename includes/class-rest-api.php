<?php
if (!defined('ABSPATH')) {
    exit;
}

class SUM_REST_API {
    private SUM_Database $database;
    private SUM_Monitor_Checker $checker;
    private SUM_Domain_Checker $domain_checker;
    private SUM_SSL_Checker $ssl_checker;
    private SUM_Reports $reports;
    private SUM_Incident_Updates $incident_updates;
    private SUM_Export $export;
    private SUM_Cron $cron;
    private SUM_Access_Policy $access;

    public function __construct(SUM_Database $database, SUM_Monitor_Checker $checker, SUM_Domain_Checker $domain_checker, SUM_SSL_Checker $ssl_checker, SUM_Reports $reports, SUM_Incident_Updates $incident_updates, SUM_Export $export, SUM_Cron $cron) {
        $this->database = $database;
        $this->checker = $checker;
        $this->domain_checker = $domain_checker;
        $this->ssl_checker = $ssl_checker;
        $this->reports = $reports;
        $this->incident_updates = $incident_updates;
        $this->export = $export;
        $this->cron = $cron;
        $this->access = new SUM_Access_Policy($database);
    }

    public function register(): void {
        add_action('rest_api_init', [$this, 'routes']);
    }

    public function routes(): void {
        SUM_REST_Route_Registrar::register($this);
    }

    public function can_view_uptime(?WP_REST_Request $request = null): bool {
        return $this->access->can_view_uptime();
    }

    public function can_view_reports(?WP_REST_Request $request = null): bool {
        return $this->access->can_view_reports();
    }

    public function can_view_monitor(?WP_REST_Request $request = null): bool {
        if (!$this->can_view_uptime($request)) {
            return false;
        }
        if (!$request) {
            return true;
        }
        $monitor_id = absint($request['id'] ?? $request['monitor_id'] ?? $request->get_param('monitor_id'));
        return $monitor_id <= 0 || $this->access->can_access_monitor_id($monitor_id);
    }

    public function can_view_incident(?WP_REST_Request $request = null): bool {
        if (!$this->can_view_uptime($request)) {
            return false;
        }
        if (!$request) {
            return true;
        }
        return $this->access->can_access_incident_id(absint($request['id']));
    }

    public function can_edit(?WP_REST_Request $request = null): bool {
        return $this->access->can_edit_monitors();
    }

    public function can_manage_settings(?WP_REST_Request $request = null): bool {
        return $this->access->can_manage_settings();
    }

    public function can_manage_reports(?WP_REST_Request $request = null): bool {
        return $this->access->can_manage_reports();
    }

    public function dashboard(): WP_REST_Response {
        return rest_ensure_response($this->access->should_scope_to_assigned_monitors() ? $this->scoped_dashboard() : $this->database->dashboard());
    }

    public function dashboard_summary(): WP_REST_Response {
        $dashboard = $this->access->should_scope_to_assigned_monitors() ? $this->scoped_dashboard() : $this->database->dashboard();
        return rest_ensure_response($dashboard['totals']);
    }

    public function expiring_domains(): WP_REST_Response {
        if (!$this->access->should_scope_to_assigned_monitors()) {
            return rest_ensure_response($this->database->expiring_domains(50));
        }
        return rest_ensure_response(array_slice(array_values(array_filter(
            $this->assigned_monitors_for_current_user(500),
            static fn($monitor) => in_array((string) ($monitor['domain_status'] ?? ''), ['WARNING', 'HIGH_WARNING', 'CRITICAL', 'EXPIRED'], true)
        )), 0, 50));
    }

    public function expiring_ssl(): WP_REST_Response {
        if (!$this->access->should_scope_to_assigned_monitors()) {
            return rest_ensure_response($this->database->expiring_ssl(50));
        }
        return rest_ensure_response(array_slice(array_values(array_filter(
            $this->assigned_monitors_for_current_user(500),
            static fn($monitor) => in_array((string) ($monitor['ssl_status'] ?? ''), ['WARNING', 'HIGH_WARNING', 'CRITICAL', 'EXPIRED'], true)
        )), 0, 50));
    }

    public function slowest_monitors(): WP_REST_Response {
        if (!$this->access->should_scope_to_assigned_monitors()) {
            return rest_ensure_response($this->database->slowest_monitors(50));
        }
        $monitors = $this->assigned_monitors_for_current_user(500);
        usort($monitors, static fn($a, $b) => ((float) ($b['last_response_time'] ?? 0)) <=> ((float) ($a['last_response_time'] ?? 0)));
        return rest_ensure_response(array_slice($monitors, 0, 50));
    }

    public function get_settings(): WP_REST_Response {
        return rest_ensure_response($this->database->get_settings());
    }

    public function save_settings(WP_REST_Request $request): WP_REST_Response {
        return (new SUM_REST_Settings($this->database))->save($request);
    }

    private function assigned_monitors_for_current_user(int $limit = 500): array {
        return $this->database->get_monitors([
            'visible_to_user_id' => get_current_user_id(),
            'limit' => max(1, min(500, absint($limit))),
            'order_by' => 'created_at',
            'order' => 'DESC',
        ]);
    }

    private function scoped_dashboard(): array {
        $monitors = $this->assigned_monitors_for_current_user(500);
        $active = 0;
        $down = 0;
        $slow = 0;
        $content_errors = 0;
        $domain_expiring = 0;
        $ssl_expiring = 0;
        $response_times = [];
        $uptime_values = [];

        foreach ($monitors as $monitor) {
            $status = strtoupper((string) ($monitor['status'] ?? ''));
            if ('PAUSED' !== $status) { $active++; }
            if ('DOWN' === $status) { $down++; }
            if ('SLOW' === $status) { $slow++; }
            if ('CONTENT_ERROR' === $status) { $content_errors++; }
            if (in_array((string) ($monitor['domain_status'] ?? ''), ['WARNING', 'HIGH_WARNING', 'CRITICAL', 'EXPIRED'], true)) { $domain_expiring++; }
            if (in_array((string) ($monitor['ssl_status'] ?? ''), ['WARNING', 'HIGH_WARNING', 'CRITICAL', 'EXPIRED'], true)) { $ssl_expiring++; }
            if (isset($monitor['last_response_time']) && null !== $monitor['last_response_time']) { $response_times[] = (float) $monitor['last_response_time']; }
            if (isset($monitor['uptime_30d'])) { $uptime_values[] = (float) $monitor['uptime_30d']; }
        }

        $slowest = $monitors;
        usort($slowest, static fn($a, $b) => ((float) ($b['last_response_time'] ?? 0)) <=> ((float) ($a['last_response_time'] ?? 0)));

        $expiring_domains = array_values(array_filter($monitors, static fn($monitor) => in_array((string) ($monitor['domain_status'] ?? ''), ['WARNING', 'HIGH_WARNING', 'CRITICAL', 'EXPIRED'], true)));
        usort($expiring_domains, static fn($a, $b) => ((int) ($a['domain_days_left'] ?? PHP_INT_MAX)) <=> ((int) ($b['domain_days_left'] ?? PHP_INT_MAX)));

        $expiring_ssl = array_values(array_filter($monitors, static fn($monitor) => in_array((string) ($monitor['ssl_status'] ?? ''), ['WARNING', 'HIGH_WARNING', 'CRITICAL', 'EXPIRED'], true)));
        usort($expiring_ssl, static fn($a, $b) => ((int) ($a['ssl_days_left'] ?? PHP_INT_MAX)) <=> ((int) ($b['ssl_days_left'] ?? PHP_INT_MAX)));

        $incident_args = $this->access->scoped_activity_args(['limit' => 8]);

        return [
            'totals' => [
                'monitors' => count($monitors),
                'active' => $active,
                'down' => $down,
                'slow' => $slow,
                'domain_expiring' => $domain_expiring,
                'ssl_expiring' => $ssl_expiring,
                'content_errors' => $content_errors,
                'avg_uptime' => $uptime_values ? round(array_sum($uptime_values) / count($uptime_values), 2) : 0,
                'avg_response_time' => $response_times ? round(array_sum($response_times) / count($response_times), 2) : 0,
            ],
            'monitors' => array_slice($monitors, 0, 8),
            'incidents' => $this->database->get_incidents($incident_args),
            'checks' => [],
            'slowest' => array_slice($slowest, 0, 8),
            'expiring_domains' => array_slice($expiring_domains, 0, 8),
            'expiring_ssl' => array_slice($expiring_ssl, 0, 8),
        ];
    }

    public function run_cron(WP_REST_Request $request): WP_REST_Response {
        $expected = (string) $this->database->get_setting('cron_token', '');
        if (!SUM_Cron_Authenticator::is_authorized($request, $expected)) {
            return $this->error('forbidden', 'Access denied.', 403);
        }

        $result = $this->cron->run();
        return rest_ensure_response([
            'success' => !empty($result['success']),
            'skipped' => !empty($result['skipped']),
            'message' => (string) ($result['message'] ?? ''),
            'checked_monitors' => (int) ($result['checked_monitors'] ?? 0),
            'checked_domains' => (int) ($result['checked_domains'] ?? 0),
            'checked_ssl' => (int) ($result['checked_ssl'] ?? 0),
            'duration_ms' => isset($result['duration_ms']) ? (float) $result['duration_ms'] : 0,
        ]);
    }

    public function get_monitors(WP_REST_Request $request): WP_REST_Response {
        $args = [
            'status' => $request->get_param('status'),
            'search' => $request->get_param('search'),
            'order_by' => $request->get_param('order_by'),
            'order' => $request->get_param('order'),
            'group_id' => absint($request->get_param('group_id')),
            'page' => max(1, absint($request->get_param('page') ?: 1)),
            'per_page' => max(1, min(500, absint($request->get_param('per_page') ?: 500))),
        ];
        if ($this->access->should_scope_to_assigned_monitors()) {
            $args['visible_to_user_id'] = get_current_user_id();
        }
        $items = $this->database->get_monitors($args);
        if ($request->get_param('meta')) {
            $total = $this->database->count_monitors($args);
            return rest_ensure_response([
                'items' => $items,
                'total' => $total,
                'page' => $args['page'],
                'per_page' => $args['per_page'],
                'total_pages' => max(1, (int) ceil($total / max(1, $args['per_page']))),
            ]);
        }
        return rest_ensure_response($items);
    }

    public function create_monitor(WP_REST_Request $request): WP_REST_Response {
        $data = SUM_Monitor_Write_Request::data($request);
        $error = SUM_Monitor_Write_Request::validate($data);
        if ($error) { return $error; }

        $id = $this->database->create_monitor($data);
        if ($id <= 0) {
            return $this->database_write_error('create');
        }
        $this->database->add_audit_log('monitor_created', 'monitor', $id, 'Monitor created.', null, ['name' => sanitize_text_field($data['name'] ?? ''), 'url' => esc_url_raw($data['url'] ?? '')]);

        // Do not run HTTP/domain/SSL checks inside the save request. Some hosts
        // block outbound sockets or RDAP/WHOIS can take many seconds, which made
        // the React modal look like it was loading forever. The monitor is saved
        // immediately and marked for the next SiteGuard cron run.
        $this->schedule_monitor_recheck($id);
        $monitor = $this->database->get_monitor($id);
        if (!$monitor) {
            return $this->error('monitor_readback_failed', 'The monitor was created but could not be read back from the database.', 500);
        }
        if (is_array($monitor)) {
            $monitor['initial_checks'] = ['scheduled' => true];
        }

        return rest_ensure_response($monitor);
    }

    public function get_monitor(WP_REST_Request $request): WP_REST_Response {
        $monitor_id = absint($request['id']);
        if (!$this->access->can_access_monitor_id($monitor_id)) { return $this->error('forbidden_monitor', 'You do not have access to this monitor.', 403); }
        $monitor = $this->database->get_monitor_details($monitor_id);
        if (!$monitor) { return $this->error('not_found', 'Monitor not found.', 404); }
        return rest_ensure_response($monitor);
    }

    public function update_monitor(WP_REST_Request $request): WP_REST_Response {
        $id = absint($request['id']);
        $before = $this->database->get_monitor($id);
        if (!$before) { return $this->error('not_found', 'Monitor not found.', 404); }

        $data = array_merge($before, SUM_Monitor_Write_Request::data($request));
        $error = SUM_Monitor_Write_Request::validate($data);
        if ($error) { return $error; }

        if (!$this->database->update_monitor($id, $data)) {
            return $this->database_write_error('update');
        }

        $after = $this->database->get_monitor($id);
        if (!$after) {
            return $this->error('monitor_readback_failed', 'The monitor was written but could not be read back from the database.', 500);
        }

        $requested_interval = absint($data['interval_minutes'] ?? 0);
        if ($requested_interval > 0 && (int) ($after['interval_minutes'] ?? 0) !== $requested_interval) {
            return $this->error('monitor_write_mismatch', 'The database did not persist the selected check interval.', 500);
        }

        $this->database->add_audit_log('monitor_updated', 'monitor', $id, 'Monitor updated.', $before, $after);

        $url_changed = $after && (string) ($before['url'] ?? '') !== (string) ($after['url'] ?? '');
        $type_changed = $after && (string) ($before['type'] ?? '') !== (string) ($after['type'] ?? '');
        $scheme_changed = $after && wp_parse_url((string) ($before['url'] ?? ''), PHP_URL_SCHEME) !== wp_parse_url((string) ($after['url'] ?? ''), PHP_URL_SCHEME);
        $content_changed = $after && (
            trim((string) ($before['required_keyword'] ?? '')) !== trim((string) ($after['required_keyword'] ?? ''))
            || trim((string) ($before['forbidden_keyword'] ?? '')) !== trim((string) ($after['forbidden_keyword'] ?? ''))
            || !empty($before['content_case_sensitive']) !== !empty($after['content_case_sensitive'])
        );

        $automatic = null;
        if ($url_changed || $type_changed || $scheme_changed || $content_changed) {
            // URL/protocol/content changes make old uptime/content/domain/SSL data stale.
            // Queue the check instead of blocking the UI while remote requests run.
            $this->schedule_monitor_recheck($id);
            $automatic = ['scheduled' => true];
            $after = $this->database->get_monitor($id);
        }

        if (is_array($after) && is_array($automatic)) {
            $after['automatic_checks'] = $automatic;
        }

        return rest_ensure_response($after);
    }

    public function delete_monitor(WP_REST_Request $request): WP_REST_Response {
        $id = absint($request['id']);
        $before = $this->database->get_monitor($id);
        if (!$before) {
            return $this->error('not_found', 'Monitor not found.', 404);
        }
        if (!$this->database->delete_monitor($id)) {
            return $this->database_write_error('delete monitor');
        }
        $this->database->add_audit_log('monitor_deleted', 'monitor', $id, 'Monitor deleted.', $before, null);
        return rest_ensure_response(['success' => true]);
    }

    private function schedule_monitor_recheck(int $monitor_id): void {
        $monitor = $this->database->get_monitor($monitor_id);
        if (!$monitor || 'PAUSED' === strtoupper((string) ($monitor['status'] ?? ''))) {
            return;
        }

        $this->database->mark_monitor_checking($monitor_id);

        SUM_Cron::schedule_soon(5);
    }

    public function check_now(WP_REST_Request $request): WP_REST_Response {
        $id = absint($request['id']);
        if (!$this->database->get_monitor($id)) { return $this->error('not_found', 'Monitor not found.', 404); }
        try {
            return rest_ensure_response($this->checker->check_monitor($id));
        } catch (Throwable $e) {
            error_log('SiteGuard check-now failed for monitor ' . $id . ': ' . $e->getMessage());
            return $this->error('check_failed', 'Manual check failed: ' . $e->getMessage(), 500);
        }
    }

    public function reset_uptime(WP_REST_Request $request): WP_REST_Response {
        $id = absint($request['id']);
        if (!$this->database->get_monitor($id)) {
            return $this->error('not_found', 'Monitor not found.', 404);
        }
        if (!$this->database->reset_monitor_uptime($id)) {
            return $this->error('reset_failed', 'Could not reset monitor uptime.', 500);
        }
        $this->database->add_audit_log('monitor_uptime_reset', 'monitor', $id, 'Monitor uptime reset.');
        $monitor = $this->database->get_monitor_details($id);
        return rest_ensure_response(['success' => true, 'monitor' => $monitor]);
    }

    public function check_domain(WP_REST_Request $request): WP_REST_Response {
        $id = absint($request['id']);
        if (!$this->database->get_monitor($id)) { return $this->error('not_found', 'Monitor not found.', 404); }
        try {
            return rest_ensure_response($this->domain_checker->check_monitor($id, true));
        } catch (Throwable $e) {
            error_log('SiteGuard domain check failed for monitor ' . $id . ': ' . $e->getMessage());
            return $this->error('domain_check_failed', 'Domain check failed: ' . $e->getMessage(), 500);
        }
    }

    public function check_ssl(WP_REST_Request $request): WP_REST_Response {
        $id = absint($request['id']);
        if (!$this->database->get_monitor($id)) { return $this->error('not_found', 'Monitor not found.', 404); }
        try {
            return rest_ensure_response($this->ssl_checker->check_monitor($id, true));
        } catch (Throwable $e) {
            error_log('SiteGuard SSL check failed for monitor ' . $id . ': ' . $e->getMessage());
            return $this->error('ssl_check_failed', 'SSL check failed: ' . $e->getMessage(), 500);
        }
    }

    public function pause(WP_REST_Request $request): WP_REST_Response {
        return $this->set_monitor_paused($request, true);
    }

    public function resume(WP_REST_Request $request): WP_REST_Response {
        return $this->set_monitor_paused($request, false);
    }

    private function set_monitor_paused(WP_REST_Request $request, bool $paused): WP_REST_Response {
        $id = absint($request['id']);
        if (!$this->database->get_monitor($id)) {
            return $this->error('not_found', 'Monitor not found.', 404);
        }
        if (!$this->database->set_monitor_paused($id, $paused)) {
            return $this->database_write_error($paused ? 'pause monitor' : 'resume monitor');
        }
        return rest_ensure_response($this->database->get_monitor($id));
    }

    public function duplicate(WP_REST_Request $request): WP_REST_Response {
        $copy = $this->database->duplicate_monitor(absint($request['id']));
        if (!$copy) { return $this->error('not_found', 'Monitor not found.', 404); }
        return rest_ensure_response($copy);
    }

    public function bulk_monitors(WP_REST_Request $request): WP_REST_Response {
        $data = $request->get_json_params();
        $action = sanitize_key((string) ($data['action'] ?? ''));
        $ids = is_array($data['ids'] ?? null) ? $data['ids'] : [];
        if (!in_array($action, ['pause', 'resume', 'delete', 'reset-uptime'], true)) {
            return $this->error('invalid_action', 'Invalid bulk action.', 400);
        }
        if ('reset-uptime' === $action) {
            $updated = 0;
            foreach ($ids as $id) {
                if ($this->database->reset_monitor_uptime(absint($id))) {
                    $updated++;
                }
            }
            return rest_ensure_response(['success' => true, 'updated' => $updated]);
        }
        return rest_ensure_response(['success' => true, 'updated' => $this->database->bulk_update_status($ids, $action)]);
    }

    public function get_monitor_domain(WP_REST_Request $request): WP_REST_Response {
        $id = absint($request['id']);
        if (!$this->access->can_access_monitor_id($id)) { return $this->error('forbidden_monitor', 'You do not have access to this monitor.', 403); }
        $monitor = $this->database->get_monitor($id);
        if (!$monitor) { return $this->error('not_found', 'Monitor not found.', 404); }
        return rest_ensure_response([
            'domain_name' => $monitor['domain_name'] ?? '',
            'domain_expires_at' => $monitor['domain_expires_at'] ?? null,
            'domain_days_left' => $monitor['domain_days_left'] ?? null,
            'domain_status' => $monitor['domain_status'] ?? 'UNKNOWN',
            'domain_last_checked_at' => $monitor['domain_last_checked_at'] ?? null,
            'domain_error_message' => $monitor['domain_error_message'] ?? '',
        ]);
    }

    public function get_monitor_ssl(WP_REST_Request $request): WP_REST_Response {
        $id = absint($request['id']);
        if (!$this->access->can_access_monitor_id($id)) { return $this->error('forbidden_monitor', 'You do not have access to this monitor.', 403); }
        $monitor = $this->database->get_monitor($id);
        if (!$monitor) { return $this->error('not_found', 'Monitor not found.', 404); }
        return rest_ensure_response([
            'ssl_expires_at' => $monitor['ssl_expires_at'] ?? null,
            'ssl_days_left' => $monitor['ssl_days_left'] ?? null,
            'ssl_status' => $monitor['ssl_status'] ?? 'UNKNOWN',
            'ssl_issuer' => $monitor['ssl_issuer'] ?? '',
            'ssl_subject' => $monitor['ssl_subject'] ?? '',
            'ssl_last_checked_at' => $monitor['ssl_last_checked_at'] ?? null,
            'ssl_error_message' => $monitor['ssl_error_message'] ?? '',
        ]);
    }

    public function get_checks(WP_REST_Request $request): WP_REST_Response {
        $limit = max(1, min(1000, absint($request->get_param('limit') ?: 200)));
        $monitor_id = absint($request['monitor_id']);
        if (!$this->access->can_access_monitor_id($monitor_id)) { return $this->error('forbidden_monitor', 'You do not have access to this monitor.', 403); }
        return rest_ensure_response($this->database->get_checks($monitor_id, $limit));
    }

    public function get_incidents(WP_REST_Request $request): WP_REST_Response {
        $monitor_id = absint($request->get_param('monitor_id'));
        if ($monitor_id && !$this->access->can_access_monitor_id($monitor_id)) { return $this->error('forbidden_monitor', 'You do not have access to this monitor.', 403); }
        $args = $this->access->scoped_activity_args([
            'monitor_id' => $monitor_id,
            'status' => sanitize_key((string) $request->get_param('status')),
            'limit' => max(1, min(500, absint($request->get_param('limit') ?: 200))),
        ]);
        return rest_ensure_response($this->database->get_incidents($args));
    }

    public function get_alerts(WP_REST_Request $request): WP_REST_Response {
        $monitor_id = absint($request->get_param('monitor_id'));
        if ($monitor_id && !$this->access->can_access_monitor_id($monitor_id)) { return $this->error('forbidden_monitor', 'You do not have access to this monitor.', 403); }
        $args = $this->access->scoped_activity_args([
            'monitor_id' => $monitor_id,
            'limit' => max(1, min(500, absint($request->get_param('limit') ?: 200))),
        ]);
        return rest_ensure_response($this->database->get_alerts($args));
    }

    public function export_checks(WP_REST_Request $request): WP_REST_Response {
        $monitor_id = absint($request['monitor_id']);
        if (!$this->access->can_access_monitor_id($monitor_id)) { return $this->error('forbidden_monitor', 'You do not have access to this monitor.', 403); }
        $response = new WP_REST_Response($this->export->checks_csv($monitor_id), 200);
        $response->header('Content-Type', 'text/csv; charset=UTF-8');
        $response->header('Content-Disposition', 'attachment; filename="siteguard-checks.csv"');
        return $response;
    }

    public function export_incidents(WP_REST_Request $request): WP_REST_Response {
        $monitor_id = absint($request->get_param('monitor_id'));
        if ($monitor_id && !$this->access->can_access_monitor_id($monitor_id)) { return $this->error('forbidden_monitor', 'You do not have access to this monitor.', 403); }
        $args = $this->access->scoped_activity_args([
            'monitor_id' => $monitor_id,
            'status' => sanitize_key((string) $request->get_param('status')),
        ]);
        $response = new WP_REST_Response($this->export->incidents_csv($args), 200);
        $response->header('Content-Type', 'text/csv; charset=UTF-8');
        $response->header('Content-Disposition', 'attachment; filename="siteguard-incidents.csv"');
        return $response;
    }

    public function get_groups(WP_REST_Request $request): WP_REST_Response {
        if ($request->get_param('lite')) {
            return rest_ensure_response($this->database->get_groups_lite());
        }
        return rest_ensure_response($this->database->get_groups());
    }

    public function get_group(WP_REST_Request $request): WP_REST_Response {
        $group = $this->database->get_group(absint($request['id']));
        if (!$group) { return $this->error('not_found', 'Group not found.', 404); }
        return rest_ensure_response($group);
    }

    public function create_group(WP_REST_Request $request): WP_REST_Response {
        $data = $request->get_json_params() ?: [];
        $name = sanitize_text_field($data['name'] ?? '');
        if ('' === $name) { return $this->error('invalid_name', 'Group name cannot be empty.', 400); }
        $id = $this->database->create_group($data);
        if ($id <= 0) {
            return $this->database_write_error('create group');
        }
        $group = $this->database->get_group($id);
        if (!$group) {
            return $this->error('group_readback_failed', 'The group was created but could not be read back from the database.', 500);
        }
        $this->database->add_audit_log('group_created', 'group', $id, 'Group created.', null, $group);
        return rest_ensure_response($group);
    }

    public function update_group(WP_REST_Request $request): WP_REST_Response {
        $id = absint($request['id']);
        if (!$this->database->get_group($id)) { return $this->error('not_found', 'Group not found.', 404); }
        $data = $request->get_json_params() ?: [];
        $name = sanitize_text_field($data['name'] ?? '');
        if ('' === $name) { return $this->error('invalid_name', 'Group name cannot be empty.', 400); }
        $before = $this->database->get_group($id);
        if (!$this->database->update_group($id, $data)) {
            return $this->database_write_error('update group');
        }
        $after = $this->database->get_group($id);
        if (!$after) {
            return $this->error('group_readback_failed', 'The group was updated but could not be read back from the database.', 500);
        }
        $this->database->add_audit_log('group_updated', 'group', $id, 'Group updated.', $before, $after);
        return rest_ensure_response($after);
    }

    public function delete_group(WP_REST_Request $request): WP_REST_Response {
        $id = absint($request['id']);
        $before = $this->database->get_group($id);
        if (!$before) {
            return $this->error('not_found', 'Group not found.', 404);
        }
        if (!$this->database->delete_group($id)) {
            return $this->database_write_error('delete group');
        }
        $this->database->add_audit_log('group_deleted', 'group', $id, 'Group deleted.', $before, null);
        return rest_ensure_response(['success' => true]);
    }

    public function get_reports(WP_REST_Request $request): WP_REST_Response {
        if ($this->access->should_scope_to_assigned_monitors()) {
            return rest_ensure_response(['items' => [], 'total' => 0, 'page' => 1, 'per_page' => 10, 'total_pages' => 1]);
        }
        $page = max(1, absint($request->get_param('page') ?: 1));
        $per_page = max(1, min(50, absint($request->get_param('per_page') ?: 10)));
        return rest_ensure_response($this->reports->list($page, $per_page));
    }

    public function get_report_schedules(): WP_REST_Response {
        if ($this->access->should_scope_to_assigned_monitors()) { return rest_ensure_response([]); }
        return rest_ensure_response($this->reports->list_schedules());
    }

    public function get_report_send_log(WP_REST_Request $request): WP_REST_Response {
        if ($this->access->should_scope_to_assigned_monitors()) {
            return rest_ensure_response(['items' => [], 'total' => 0, 'page' => 1, 'per_page' => 10, 'total_pages' => 1]);
        }
        $page = max(1, absint($request->get_param('page') ?: 1));
        $per_page = max(1, min(50, absint($request->get_param('per_page') ?: 10)));
        return rest_ensure_response($this->reports->list_send_logs_paginated($page, $per_page));
    }

    public function get_report_yearly_stats(WP_REST_Request $request): WP_REST_Response {
        if ($this->access->should_scope_to_assigned_monitors()) { return $this->error('forbidden_reports', 'You do not have access to global reports.', 403); }
        $params = $request->get_json_params() ?: [];
        $year = isset($params['year']) ? absint($params['year']) : null;
        return rest_ensure_response($this->reports->yearly_stats($params, $year));
    }

    public function get_report_schedule_job(WP_REST_Request $request): WP_REST_Response {
        if ($this->access->should_scope_to_assigned_monitors()) { return $this->error('forbidden_reports', 'You do not have access to global reports.', 403); }
        $schedule = $this->reports->get_schedule_job((string) $request['id']);
        if (!$schedule) { return $this->error('report_schedule_not_found', 'Report schedule not found.', 404); }
        return rest_ensure_response($schedule);
    }

    public function create_report_schedule(WP_REST_Request $request): WP_REST_Response {
        $result = $this->reports->save_schedule_job($request->get_json_params() ?: []);
        if (is_wp_error($result)) { return $this->error($result->get_error_code(), $result->get_error_message(), 400); }
        $this->database->add_audit_log('report_schedule_created', 'report_schedule', $result['id'] ?? '', 'Scheduled report created.');
        return rest_ensure_response($result);
    }

    public function update_report_schedule_job(WP_REST_Request $request): WP_REST_Response {
        $result = $this->reports->save_schedule_job($request->get_json_params() ?: [], (string) $request['id']);
        if (is_wp_error($result)) { return $this->error($result->get_error_code(), $result->get_error_message(), 400); }
        $this->database->add_audit_log('report_schedule_updated', 'report_schedule', (string) $request['id'], 'Scheduled report updated.');
        return rest_ensure_response($result);
    }

    public function delete_report_schedule_job(WP_REST_Request $request): WP_REST_Response {
        $result = $this->reports->delete_schedule_job((string) $request['id']);
        if (is_wp_error($result)) { return $this->error($result->get_error_code(), $result->get_error_message(), 404); }
        $this->database->add_audit_log('report_schedule_deleted', 'report_schedule', (string) $request['id'], 'Scheduled report deleted.');
        return rest_ensure_response($result);
    }

    public function send_report_schedule_now(WP_REST_Request $request): WP_REST_Response {
        $result = $this->reports->send_schedule_now((string) $request['id']);
        if (is_wp_error($result)) { return $this->error($result->get_error_code(), $result->get_error_message(), 400); }
        $this->database->add_audit_log('report_sent_manually', 'report_schedule', (string) $request['id'], 'Report sent manually.');
        return rest_ensure_response($result);
    }

    public function send_report_now(WP_REST_Request $request): WP_REST_Response {
        $result = $this->reports->send_now($request->get_json_params() ?: []);
        if (is_wp_error($result)) { return $this->error($result->get_error_code(), $result->get_error_message(), 400); }
        $this->database->add_audit_log('report_sent_manually', 'report_schedule', sanitize_key((string) (($request->get_json_params() ?: [])['id'] ?? 'manual')), 'Report sent manually.');
        return rest_ensure_response($result);
    }

    public function preview_report(WP_REST_Request $request): WP_REST_Response {
        $result = $this->reports->preview($request->get_json_params() ?: []);
        if (is_wp_error($result)) { return $this->error($result->get_error_code(), $result->get_error_message(), 400); }
        $this->database->add_audit_log('report_previewed', 'report', sanitize_key((string) (($request->get_json_params() ?: [])['id'] ?? '')), 'Report preview generated.');
        return rest_ensure_response($result);
    }

    public function test_email(WP_REST_Request $request): WP_REST_Response {
        $result = $this->reports->send_test_email($request->get_json_params() ?: []);
        if (is_wp_error($result)) { return $this->error($result->get_error_code(), $result->get_error_message(), 400); }
        $this->database->add_audit_log('email_test_sent', 'report', 'test_email', 'Sent test e-mail.', null, ['email' => sanitize_email(($request->get_json_params() ?: [])['email'] ?? ''), 'sent' => !empty($result['sent'])]);
        return rest_ensure_response($result);
    }

    public function get_audit_log(WP_REST_Request $request): WP_REST_Response {
        $page = max(1, absint($request->get_param('page') ?: 1));
        $per_page = max(1, min(100, absint($request->get_param('per_page') ?: 10)));
        return rest_ensure_response($this->database->get_audit_logs($page, $per_page));
    }

    public function get_incident_updates(WP_REST_Request $request): WP_REST_Response {
        $id = absint($request['id']);
        if (!$this->access->can_access_incident_id($id)) { return $this->error('forbidden_incident', 'You do not have access to this incident.', 403); }
        return rest_ensure_response($this->incident_updates->list($id));
    }

    public function create_incident_update(WP_REST_Request $request): WP_REST_Response {
        $id = absint($request['id']);
        if (!$this->database->get_incident($id)) { return $this->error('not_found', 'Incident not found.', 404); }
        $data = $request->get_json_params() ?: [];
        $message = trim((string) ($data['message'] ?? ''));
        if ('' === $message) { return $this->error('invalid_message', 'Update content cannot be empty.', 400); }
        return rest_ensure_response(['id' => $this->incident_updates->create($id, $data)]);
    }

    private function database_write_error(string $operation): WP_REST_Response { return $this->error('database_write_failed', 'Could not ' . $operation . ' monitor: ' . $this->database->get_last_error(), 500); }

    private function error(string $code, string $message, int $status): WP_REST_Response {
        return new WP_REST_Response(['success' => false, 'code' => $code, 'message' => $message], $status);
    }
}
