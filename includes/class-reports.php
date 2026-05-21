<?php
if (!defined('ABSPATH')) { exit; }

class SUM_Reports {
    private SUM_Database $database;

    public function __construct(SUM_Database $database) {
        $this->database = $database;
    }

    public function list(int $page = 1, int $per_page = 10): array {
        global $wpdb;
        $page = max(1, absint($page));
        $per_page = max(1, min(50, absint($per_page)));
        $offset = ($page - 1) * $per_page;
        $table = $this->database->table('reports');
        $total = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$table}");
        $items = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$table} ORDER BY created_at DESC LIMIT %d OFFSET %d", $per_page, $offset), ARRAY_A) ?: [];
        $total_pages = max(1, (int) ceil($total / $per_page));
        return [
            'items' => $items,
            'total' => $total,
            'page' => $page,
            'per_page' => $per_page,
            'total_pages' => $total_pages,
        ];
    }

    public function list_send_logs(int $limit = 100): array {
        return $this->list_send_logs_paginated(1, $limit)['items'] ?? [];
    }

    public function list_send_logs_paginated(int $page = 1, int $per_page = 10): array {
        global $wpdb;
        $page = max(1, absint($page));
        $per_page = max(1, min(50, absint($per_page)));
        $offset = ($page - 1) * $per_page;
        $table = $this->database->table('report_send_logs');
        $total = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$table}");
        $items = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$table} ORDER BY sent_at DESC, id DESC LIMIT %d OFFSET %d", $per_page, $offset), ARRAY_A) ?: [];
        $items = array_map([$this, 'format_send_log_row'], $items);
        return [
            'items' => $items,
            'total' => $total,
            'page' => $page,
            'per_page' => $per_page,
            'total_pages' => max(1, (int) ceil($total / $per_page)),
        ];
    }

    private function format_send_log_row(array $row): array {
        $recipients = json_decode((string) ($row['recipients'] ?? '[]'), true);
        if (!is_array($recipients)) { $recipients = []; }
        return [
            'id' => absint($row['id'] ?? 0),
            'sent_at' => (string) ($row['sent_at'] ?? ''),
            'sent' => !empty($row['sent']),
            'message' => (string) ($row['message'] ?? ''),
            'recipients' => array_values(array_filter(array_map('sanitize_email', $recipients))),
            'report_id' => absint($row['report_id'] ?? 0),
            'schedule_id' => (string) ($row['schedule_id'] ?? ''),
            'schedule_title' => (string) ($row['schedule_title'] ?? ''),
            'period' => (string) ($row['period'] ?? ''),
            'date_from' => (string) ($row['date_from'] ?? ''),
            'date_to' => (string) ($row['date_to'] ?? ''),
            'monitor_count' => absint($row['monitor_count'] ?? 0),
            'avg_uptime' => is_numeric($row['avg_uptime'] ?? null) ? $this->normalize_percent($row['avg_uptime']) : 0,
        ];
    }

    public function create(array $data): array {
        global $wpdb;
        $token = wp_generate_password(32, false, false);
        $now = current_time('mysql');
        $ids = $this->parse_ids($data['monitor_ids'] ?? []);
        $wpdb->insert($this->database->table('reports'), [
            'title' => sanitize_text_field($data['title'] ?? 'Uptime report'),
            'token' => $token,
            'monitor_ids' => implode(',', $ids),
            'date_from' => sanitize_text_field($data['date_from'] ?? date('Y-m-d', strtotime('-30 days'))),
            'date_to' => sanitize_text_field($data['date_to'] ?? date('Y-m-d')),
            'public_enabled' => !empty($data['public_enabled']) ? 1 : 0,
            'expires_at' => !empty($data['expires_at']) ? sanitize_text_field($data['expires_at']) : null,
            'created_at' => $now,
        ], ['%s','%s','%s','%s','%s','%d','%s','%s']);
        return ['id' => (int) $wpdb->insert_id, 'token' => $token];
    }

    public function build_summary(array $monitor_ids, string $from, string $to): array {
        $rows = [];
        foreach ($monitor_ids as $id) {
            $m = $this->database->get_monitor((int) $id);
            if (!$m) { continue; }
            $rows[] = [
                'monitor' => $m,
                'uptime' => $this->calculate_uptime_between((int) $id, $from, $to),
                'avg_response' => $this->average_response_between((int) $id, $from, $to),
                'incidents' => $this->incidents_between((int) $id, $from, $to),
                'failed_checks' => $this->failed_checks_between((int) $id, $from, $to),
                'total_checks' => $this->total_checks_between((int) $id, $from, $to),
            ];
        }
        return $rows;
    }

    public function yearly_stats(?array $data = null, ?int $year = null): array {
        $schedule = is_array($data) && !empty($data) ? $this->normalize_schedule($data, []) : $this->get_schedule();
        $year = $year ?: absint($data['year'] ?? date_i18n('Y'));
        if ($year < 2000 || $year > 2100) {
            $year = (int) date_i18n('Y');
        }
        $monitor_ids = $this->resolve_report_monitor_ids($schedule);
        $months = [];
        $annual_total_checks = 0;
        $annual_failed_checks = 0;
        $annual_incidents = 0;
        $annual_response_sum = 0.0;
        $annual_response_count = 0;
        $monthly_uptime_values = [];
        $month_names = [
            1 => __('January', 'siteguard-uptime-monitor'),
            2 => __('February', 'siteguard-uptime-monitor'),
            3 => __('March', 'siteguard-uptime-monitor'),
            4 => __('April', 'siteguard-uptime-monitor'),
            5 => __('May', 'siteguard-uptime-monitor'),
            6 => __('June', 'siteguard-uptime-monitor'),
            7 => __('July', 'siteguard-uptime-monitor'),
            8 => __('August', 'siteguard-uptime-monitor'),
            9 => __('September', 'siteguard-uptime-monitor'),
            10 => __('October', 'siteguard-uptime-monitor'),
            11 => __('November', 'siteguard-uptime-monitor'),
            12 => __('December', 'siteguard-uptime-monitor'),
        ];
        $current_year = (int) date_i18n('Y');
        $current_month = (int) date_i18n('n');

        for ($month = 1; $month <= 12; $month++) {
            $from_ts = strtotime(sprintf('%04d-%02d-01 00:00:00', $year, $month));
            $to_ts = $from_ts ? strtotime('last day of this month', $from_ts) : false;
            $from = $from_ts ? date_i18n('Y-m-d', $from_ts) : sprintf('%04d-%02d-01', $year, $month);
            $to = $to_ts ? date_i18n('Y-m-d', $to_ts) : sprintf('%04d-%02d-28', $year, $month);
            $rows = $this->build_summary($monitor_ids, $from, $to);
            $total_checks = array_sum(array_map(static fn($r) => (int) ($r['total_checks'] ?? 0), $rows));
            $failed_checks = array_sum(array_map(static fn($r) => (int) ($r['failed_checks'] ?? 0), $rows));
            $incidents = array_sum(array_map(static fn($r) => count($r['incidents'] ?? []), $rows));
            $active_rows = array_values(array_filter($rows, static fn($r) => (int) ($r['total_checks'] ?? 0) > 0));
            $uptime = null;
            $min_uptime = null;
            $avg_response = null;
            if ($active_rows) {
                $uptime_values = array_map(static fn($r) => (float) ($r['uptime'] ?? 0), $active_rows);
                $uptime = round(array_sum($uptime_values) / count($uptime_values), 2);
                $min_uptime = round(min($uptime_values), 2);
                $response_values = array_values(array_filter(array_map(static fn($r) => (float) ($r['avg_response'] ?? 0), $active_rows), static fn($v) => $v > 0));
                if ($response_values) {
                    $avg_response = round(array_sum($response_values) / count($response_values), 2);
                    $annual_response_sum += array_sum($response_values);
                    $annual_response_count += count($response_values);
                }
                $monthly_uptime_values[] = $uptime;
            }
            $annual_total_checks += $total_checks;
            $annual_failed_checks += $failed_checks;
            $annual_incidents += $incidents;
            $months[] = [
                'month' => $month,
                'label' => $month_names[$month] ?? sprintf('%02d', $month),
                'from' => $from,
                'to' => $to,
                'monitor_count' => count($monitor_ids),
                'uptime' => $uptime,
                'min_uptime' => $min_uptime,
                'avg_response' => $avg_response,
                'failed_checks' => (int) $failed_checks,
                'total_checks' => (int) $total_checks,
                'incidents' => (int) $incidents,
                'is_future' => $year > $current_year || ($year === $current_year && $month > $current_month),
            ];
        }

        $annual_uptime = $monthly_uptime_values ? round(array_sum($monthly_uptime_values) / count($monthly_uptime_values), 2) : null;
        $annual_min_uptime = $monthly_uptime_values ? round(min($monthly_uptime_values), 2) : null;
        $annual_avg_response = $annual_response_count ? round($annual_response_sum / $annual_response_count, 2) : null;

        return [
            'year' => $year,
            'title' => (string) ($schedule['title'] ?? __('Monthly report', 'siteguard-uptime-monitor')),
            'scope_label' => (string) ($this->decorate_schedule($schedule)['scope_label'] ?? ''),
            'monitor_count' => count($monitor_ids),
            'annual' => [
                'uptime' => $annual_uptime,
                'min_uptime' => $annual_min_uptime,
                'avg_response' => $annual_avg_response,
                'failed_checks' => (int) $annual_failed_checks,
                'total_checks' => (int) $annual_total_checks,
                'incidents' => (int) $annual_incidents,
            ],
            'months' => $months,
        ];
    }

    public function list_schedules(): array {
        $schedules = $this->get_stored_schedules();
        $decorated = [];
        foreach ($schedules as $schedule) {
            $decorated[] = $this->decorate_schedule($schedule);
        }
        usort($decorated, static function ($a, $b) {
            return strcasecmp((string) ($a['title'] ?? ''), (string) ($b['title'] ?? ''));
        });
        return $decorated;
    }

    public function get_schedule(): array {
        $schedules = $this->list_schedules();
        if (!empty($schedules)) {
            return $schedules[0];
        }
        return $this->decorate_schedule($this->legacy_schedule());
    }

    public function get_schedule_job(string $id): ?array {
        $id = sanitize_key($id);
        foreach ($this->list_schedules() as $schedule) {
            if ((string) ($schedule['id'] ?? '') === $id) {
                return $schedule;
            }
        }
        return null;
    }

    public function save_schedule(array $data) {
        $schedules = $this->get_stored_schedules();
        if (!empty($data['id'])) {
            return $this->save_schedule_job($data, (string) $data['id']);
        }
        $id = !empty($schedules[0]['id']) ? (string) $schedules[0]['id'] : 'default';
        $data['id'] = $id;
        $saved = $this->save_schedule_job($data, $id);
        if (!is_wp_error($saved)) {
            $this->sync_legacy_schedule_settings($saved);
        }
        return $saved;
    }

    public function save_schedule_job(array $data, ?string $id = null) {
        $schedules = $this->get_stored_schedules();
        $id = sanitize_key((string) ($id ?: ($data['id'] ?? '')));
        $now = current_time('mysql');
        $found = false;
        $result = null;

        foreach ($schedules as $index => $existing) {
            if ((string) ($existing['id'] ?? '') !== $id) {
                continue;
            }
            $found = true;
            $schedule = $this->normalize_schedule($data, $existing);
            $schedule['id'] = $id;
            $schedule['created_at'] = $existing['created_at'] ?? $now;
            $schedule['updated_at'] = $now;
            $schedule['last_sent_period'] = $existing['last_sent_period'] ?? '';
            $schedule['last_sent_at'] = $existing['last_sent_at'] ?? '';
            $validation = $this->validate_schedule($schedule);
            if (is_wp_error($validation)) { return $validation; }
            $schedules[$index] = $schedule;
            $result = $schedule;
            break;
        }

        if (!$found) {
            $schedule = $this->normalize_schedule($data, []);
            $schedule['id'] = $id ?: $this->generate_schedule_id();
            $schedule['created_at'] = $now;
            $schedule['updated_at'] = $now;
            $schedule['last_sent_period'] = '';
            $schedule['last_sent_at'] = '';
            $validation = $this->validate_schedule($schedule);
            if (is_wp_error($validation)) { return $validation; }
            $schedules[] = $schedule;
            $result = $schedule;
        }

        $this->save_stored_schedules($schedules);
        return $this->decorate_schedule($result ?: []);
    }

    public function delete_schedule_job(string $id) {
        $id = sanitize_key($id);
        $schedules = $this->get_stored_schedules();
        $before = count($schedules);
        $schedules = array_values(array_filter($schedules, static function ($schedule) use ($id) {
            return (string) ($schedule['id'] ?? '') !== $id;
        }));
        if ($before === count($schedules)) {
            return new WP_Error('report_schedule_not_found', __('Report schedule not found.', 'siteguard-uptime-monitor'));
        }
        $this->save_stored_schedules($schedules);
        return ['success' => true, 'schedules' => $this->list_schedules()];
    }

    public function send_now(?array $data = null) {
        // Manual send uses the current payload from the form. It intentionally does
        // not reload the saved schedule by ID, so changed e-mails/groups can be
        // tested without an extra “Save report” click.
        $schedule = is_array($data) && !empty($data) ? $this->normalize_schedule($data, []) : $this->get_schedule();
        $emails = $this->parse_emails((string) $schedule['emails']);
        if (empty($emails)) {
            return new WP_Error('invalid_report_emails', __('Provide at least one valid report recipient email address.', 'siteguard-uptime-monitor'));
        }
        return $this->send_monthly_report($schedule, false);
    }


    public function preview(?array $data = null) {
        [$from, $to, $period] = $this->previous_calendar_month_period(current_time('timestamp'));
        $schedule = is_array($data) && !empty($data) ? $this->normalize_schedule($data, []) : $this->get_schedule();
        $monitor_ids = $this->resolve_report_monitor_ids($schedule);
        if (empty($monitor_ids)) {
            return new WP_Error('empty_report_scope', __('Select a group/project or specific monitors for the report.', 'siteguard-uptime-monitor'));
        }
        $rows = $this->build_summary($monitor_ids, $from, $to);
        if (empty($rows)) {
            return new WP_Error('empty_report', __('No monitors available for the report.', 'siteguard-uptime-monitor'));
        }
        $schedule_title = trim((string) ($schedule['title'] ?? __('Monthly report', 'siteguard-uptime-monitor')));
        $title = sprintf(__('Monthly uptime report - %1$s - %2$s', 'siteguard-uptime-monitor'), $schedule_title, $period);
        return [
            'success' => true,
            'title' => $title,
            'period' => $period,
            'date_from' => $from,
            'date_to' => $to,
            'recipients' => $this->parse_emails((string) ($schedule['emails'] ?? '')),
            'monitor_count' => count($rows),
            'html' => $this->email_body($title, $from, $to, $rows, false, $schedule),
        ];
    }

    public function send_test_email(array $data) {
        $email = sanitize_email((string) ($data['email'] ?? ''));
        if (!is_email($email)) {
            return new WP_Error('invalid_test_email', __('Provide a valid test email address.', 'siteguard-uptime-monitor'));
        }
        $from = SUM_Mail_Settings::from_email($this->database);
        $subject = '[SiteGuard] Email delivery test';
        $body = '<div style="font-family:Arial,sans-serif"><h2>SiteGuard email delivery test</h2><p>This is a test message sent by SiteGuard Uptime Monitor.</p><p>If this message reached your inbox, wp_mail works on the WordPress side.</p></div>';
        $headers = SUM_Mail_Settings::headers($this->database, 'text/html');
        $sent = wp_mail([$email], $subject, $body, $headers);
        return [
            'success' => (bool) $sent,
            'sent' => (bool) $sent,
            'message' => $sent ? __('wp_mail returned success.', 'siteguard-uptime-monitor') : __('wp_mail returned false - check SMTP/SPF/DKIM/DMARC or mail logs.', 'siteguard-uptime-monitor'),
            'from_name' => SUM_Mail_Settings::from_name($this->database),
            'from_email' => $from,
            'reply_to' => false,
            'recipient' => $email,
        ];
    }

    public function send_schedule_now(string $id) {
        $schedule = $this->get_schedule_job($id);
        if (!$schedule) {
            return new WP_Error('report_schedule_not_found', __('Report schedule not found.', 'siteguard-uptime-monitor'));
        }
        return $this->send_monthly_report($schedule, false);
    }

    public function maybe_send_scheduled_monthly_report(): array {
        $schedules = $this->list_schedules();
        if (empty($schedules)) {
            return ['sent' => 0, 'items' => [], 'reason' => 'no_schedules'];
        }

        $now = current_time('timestamp');
        [$from, $to, $period] = $this->previous_calendar_month_period($now);
        $items = [];
        $sent_count = 0;

        foreach ($schedules as $schedule) {
            $id = (string) ($schedule['id'] ?? '');
            $title = (string) ($schedule['title'] ?? '');
            if (empty($schedule['enabled'])) {
                $items[] = ['id' => $id, 'title' => $title, 'sent' => false, 'reason' => 'disabled'];
                continue;
            }
            if (!$this->is_due_now($schedule, $now)) {
                $items[] = ['id' => $id, 'title' => $title, 'sent' => false, 'reason' => 'not_due'];
                continue;
            }
            if ((string) ($schedule['last_sent_period'] ?? '') === $period) {
                $items[] = ['id' => $id, 'title' => $title, 'sent' => false, 'reason' => 'already_sent'];
                continue;
            }

            $result = $this->send_monthly_report($schedule, true, $from, $to, $period);
            if (is_wp_error($result)) {
                $items[] = ['id' => $id, 'title' => $title, 'sent' => false, 'reason' => $result->get_error_message()];
                continue;
            }
            if (!empty($result['sent'])) {
                $sent_count++;
                $this->set_schedule_runtime_state($id, $period, current_time('mysql'));
            }
            $items[] = array_merge(['id' => $id, 'title' => $title], $result);
        }

        return ['sent' => $sent_count, 'items' => $items];
    }

    private function send_monthly_report(array $schedule, bool $mark_scheduled, ?string $from = null, ?string $to = null, ?string $period = null) {
        [$default_from, $default_to, $default_period] = $this->previous_calendar_month_period(current_time('timestamp'));
        $from = $from ?: $default_from;
        $to = $to ?: $default_to;
        $period = $period ?: $default_period;

        $emails = $this->parse_emails((string) ($schedule['emails'] ?? ''));
        if (empty($emails)) {
            return new WP_Error('invalid_report_emails', __('Provide at least one valid report recipient email address.', 'siteguard-uptime-monitor'));
        }

        $monitor_ids = $this->resolve_report_monitor_ids($schedule);
        if (empty($monitor_ids)) {
            return new WP_Error('empty_report_scope', __('Select a group/project or specific monitors for the report. Leaving the scope empty no longer means all monitors.', 'siteguard-uptime-monitor'));
        }
        $rows = $this->build_summary($monitor_ids, $from, $to);
        if (empty($rows)) {
            return new WP_Error('empty_report', __('No monitors available for the report.', 'siteguard-uptime-monitor'));
        }

        $schedule_title = trim((string) ($schedule['title'] ?? __('Monthly report', 'siteguard-uptime-monitor')));
        $title = sprintf(__('Monthly uptime report - %1$s - %2$s', 'siteguard-uptime-monitor'), $schedule_title, $period);
        $report = $this->create([
            'title' => $title,
            'monitor_ids' => $monitor_ids,
            'date_from' => $from,
            'date_to' => $to,
            'public_enabled' => 0,
        ]);

        $subject = sprintf('[SiteGuard] %s', $title);
        $body = $this->email_body($title, $from, $to, $rows, $mark_scheduled, $schedule);
        $headers = SUM_Mail_Settings::headers($this->database, 'text/html');
        $sent = wp_mail($emails, $subject, $body, $headers);
        $avg_uptime = count($rows) ? round(array_sum(array_map(static fn($r) => (float) $r['uptime'], $rows)) / count($rows), 2) : 0.0;
        $this->add_send_log([
            'sent' => (bool) $sent,
            'message' => $sent ? __('Sent successfully.', 'siteguard-uptime-monitor') : __('wp_mail returned false - check SMTP or mail logs.', 'siteguard-uptime-monitor'),
            'recipients' => $emails,
            'report_id' => $report['id'] ?? 0,
            'schedule_id' => $schedule['id'] ?? '',
            'schedule_title' => $schedule_title,
            'period' => $period,
            'date_from' => $from,
            'date_to' => $to,
            'monitor_count' => count($rows),
            'avg_uptime' => $avg_uptime,
        ]);

        return [
            'sent' => (bool) $sent,
            'recipients' => $emails,
            'report_id' => $report['id'] ?? 0,
            'schedule_id' => $schedule['id'] ?? '',
            'schedule_title' => $schedule_title,
            'period' => $period,
            'date_from' => $from,
            'date_to' => $to,
            'monitor_count' => count($rows),
            'avg_uptime' => $avg_uptime,
        ];
    }

    private function email_body(string $title, string $from, string $to, array $rows, bool $scheduled, array $schedule = []): string {
        $scope_label = (string) ($this->decorate_schedule($schedule)['scope_label'] ?? '');
        return (new SUM_Report_Email_Renderer())->render($title, $from, $to, $rows, $scheduled, $schedule, $scope_label);
    }


    private function resolve_report_monitor_ids(array $schedule): array {
        $ids = $this->parse_ids($schedule['monitor_ids'] ?? []);
        $group_ids = $this->parse_ids($schedule['group_ids'] ?? []);
        foreach ($group_ids as $group_id) {
            foreach ($this->database->get_group_monitor_ids((int) $group_id) as $monitor_id) {
                $ids[] = (int) $monitor_id;
            }
        }
        $ids = array_values(array_unique(array_filter(array_map('absint', $ids))));
        return $ids;
    }


    private function get_stored_schedules(): array {
        $raw = $this->database->get_setting('report_schedules_json', null);
        if (null === $raw) {
            return [$this->legacy_schedule()];
        }
        $decoded = json_decode((string) $raw, true);
        if (!is_array($decoded)) {
            return [$this->legacy_schedule()];
        }
        $schedules = [];
        foreach ($decoded as $item) {
            if (!is_array($item)) { continue; }
            $schedules[] = $this->normalize_schedule($item, $item);
        }
        return $schedules;
    }

    private function save_stored_schedules(array $schedules): void {
        $clean = [];
        foreach ($schedules as $schedule) {
            if (!is_array($schedule)) { continue; }
            $clean[] = $this->normalize_schedule($schedule, $schedule);
        }
        $this->database->set_setting('report_schedules_json', (string) wp_json_encode(array_values($clean)));
        if (!empty($clean[0])) {
            $this->sync_legacy_schedule_settings($clean[0]);
        }
    }

    private function legacy_schedule(): array {
        return [
            'id' => 'default',
            'title' => __('Default monthly report', 'siteguard-uptime-monitor'),
            'enabled' => '1' === $this->database->get_setting('report_schedule_enabled', '0'),
            'emails' => $this->database->get_setting('report_schedule_emails', get_option('admin_email')),
            'day' => $this->clamp_day($this->database->get_setting('report_schedule_day', '1')),
            'time' => $this->normalize_time((string) $this->database->get_setting('report_schedule_time', '09:00')),
            'monitor_ids' => $this->parse_ids($this->database->get_setting('report_schedule_monitor_ids', '')),
            'group_ids' => $this->parse_ids($this->database->get_setting('report_schedule_group_ids', '')),
            'last_sent_period' => $this->database->get_setting('report_schedule_last_period', ''),
            'last_sent_at' => $this->database->get_setting('report_schedule_last_sent_at', ''),
            'created_at' => '',
            'updated_at' => '',
        ];
    }

    private function sync_legacy_schedule_settings(array $schedule): void {
        $this->database->set_setting('report_schedule_enabled', !empty($schedule['enabled']) ? '1' : '0');
        $this->database->set_setting('report_schedule_emails', (string) ($schedule['emails'] ?? ''));
        $this->database->set_setting('report_schedule_day', (string) ($schedule['day'] ?? 1));
        $this->database->set_setting('report_schedule_time', (string) ($schedule['time'] ?? '09:00'));
        $this->database->set_setting('report_schedule_monitor_ids', implode(',', $this->parse_ids($schedule['monitor_ids'] ?? [])));
        $this->database->set_setting('report_schedule_group_ids', implode(',', $this->parse_ids($schedule['group_ids'] ?? [])));
        $this->database->set_setting('report_schedule_last_period', (string) ($schedule['last_sent_period'] ?? ''));
        $this->database->set_setting('report_schedule_last_sent_at', (string) ($schedule['last_sent_at'] ?? ''));
    }

    private function normalize_schedule(array $data, array $existing = []): array {
        $emails = is_array($data['emails'] ?? null) ? implode(',', $data['emails']) : sanitize_textarea_field((string) ($data['emails'] ?? ($existing['emails'] ?? '')));
        $parsed_emails = $this->parse_emails($emails);
        $title = sanitize_text_field((string) ($data['title'] ?? ($existing['title'] ?? '')));
        if ('' === $title) {
            $title = __('Monthly report', 'siteguard-uptime-monitor');
        }
        $monitor_ids = $this->parse_ids($data['monitor_ids'] ?? ($existing['monitor_ids'] ?? []));
        $group_ids = $this->parse_ids($data['group_ids'] ?? ($existing['group_ids'] ?? []));
        $inferred_group_ids = empty($group_ids) ? $this->infer_group_ids_from_title($title) : [];

        // Older builds saved an empty report scope as an explicit snapshot of all monitors.
        // If the report title clearly matches one existing group, repair that stale snapshot
        // so a report like "Monthly report UW" counts only the current UW group monitors.
        if (empty($group_ids) && !empty($inferred_group_ids)) {
            if (empty($monitor_ids) || $this->looks_like_all_monitors_selection($monitor_ids)) {
                $group_ids = $inferred_group_ids;
                $monitor_ids = [];
            }
        }

        return [
            'id' => sanitize_key((string) ($data['id'] ?? ($existing['id'] ?? ''))),
            'title' => $title,
            'enabled' => !empty($data['enabled'] ?? ($existing['enabled'] ?? false)),
            'emails' => implode(', ', $parsed_emails),
            'day' => $this->clamp_day($data['day'] ?? ($existing['day'] ?? 1)),
            'time' => $this->normalize_time((string) ($data['time'] ?? ($existing['time'] ?? '09:00'))),
            'monitor_ids' => $monitor_ids,
            'group_ids' => $group_ids,
            'last_sent_period' => sanitize_text_field((string) ($data['last_sent_period'] ?? ($existing['last_sent_period'] ?? ''))),
            'last_sent_at' => sanitize_text_field((string) ($data['last_sent_at'] ?? ($existing['last_sent_at'] ?? ''))),
            'created_at' => sanitize_text_field((string) ($data['created_at'] ?? ($existing['created_at'] ?? ''))),
            'updated_at' => sanitize_text_field((string) ($data['updated_at'] ?? ($existing['updated_at'] ?? ''))),
        ];
    }

    private function validate_schedule(array $schedule) {
        if ('' === trim((string) ($schedule['title'] ?? ''))) {
            return new WP_Error('invalid_report_title', __('Report name cannot be empty.', 'siteguard-uptime-monitor'));
        }
        if (!empty($schedule['enabled']) && empty($this->parse_emails((string) ($schedule['emails'] ?? '')))) {
            return new WP_Error('invalid_report_emails', __('Provide at least one valid report recipient email address.', 'siteguard-uptime-monitor'));
        }
        if (!empty($schedule['enabled']) && empty($this->resolve_report_monitor_ids($schedule))) {
            return new WP_Error('empty_report_scope', __('Select a group/project or specific monitors before enabling automatic delivery.', 'siteguard-uptime-monitor'));
        }
        return true;
    }

    private function decorate_schedule(array $schedule): array {
        $schedule = $this->normalize_schedule($schedule, $schedule);
        if (empty($schedule['id'])) {
            $schedule['id'] = $this->generate_schedule_id();
        }
        $schedule['next_run_hint'] = $this->next_run_hint($schedule);
        $schedule['selected_group_count'] = count($this->parse_ids($schedule['group_ids'] ?? []));
        $schedule['selected_monitor_count'] = count($this->parse_ids($schedule['monitor_ids'] ?? []));
        $schedule['resolved_monitor_count'] = count($this->resolve_report_monitor_ids($schedule));
        $schedule['group_monitor_count'] = $this->count_monitors_in_selected_groups($schedule);
        $schedule['scope_label'] = $this->scope_label($schedule);
        return $schedule;
    }

    private function scope_label(array $schedule): string {
        $groups = count($this->parse_ids($schedule['group_ids'] ?? []));
        $monitors = count($this->parse_ids($schedule['monitor_ids'] ?? []));
        $resolved = count($this->resolve_report_monitor_ids($schedule));
        $group_label = $this->group_count_label($groups);
        $resolved_label = $this->monitor_count_label($resolved);
        if ($groups && $monitors) {
            return sprintf(
                __('%1$s - %2$s total, including %3$s additional', 'siteguard-uptime-monitor'),
                $group_label,
                $resolved_label,
                $this->monitor_count_label($monitors)
            );
        }
        if ($groups) {
            return sprintf(__('%1$s - %2$s w raporcie', 'siteguard-uptime-monitor'), $group_label, $resolved_label);
        }
        if ($monitors) {
            return $this->monitor_count_label($monitors);
        }
        return __('No scope selected', 'siteguard-uptime-monitor');
    }

    private function infer_group_ids_from_title(string $title): array {
        $title = trim($title);
        if ('' === $title) { return []; }
        $title_lc = strtolower(remove_accents($title));
        $matches = [];
        foreach ($this->database->get_groups_lite() as $group) {
            $id = absint($group['id'] ?? 0);
            $name = trim((string) ($group['name'] ?? ''));
            if ($id <= 0 || strlen($name) < 2) { continue; }
            $name_lc = strtolower(remove_accents($name));
            $slug_lc = strtolower(sanitize_title($name));
            $quoted_name = preg_quote($name_lc, '/');
            $quoted_slug = preg_quote($slug_lc, '/');
            $matched = (bool) preg_match('/(^|[^a-z0-9])' . $quoted_name . '($|[^a-z0-9])/i', $title_lc);
            if (!$matched && '' !== $slug_lc) {
                $matched = (bool) preg_match('/(^|[^a-z0-9])' . $quoted_slug . '($|[^a-z0-9])/i', sanitize_title($title));
            }
            if ($matched) { $matches[] = $id; }
        }
        return count($matches) === 1 ? $matches : [];
    }

    private function looks_like_all_monitors_selection(array $monitor_ids): bool {
        global $wpdb;
        $selected = array_values(array_unique(array_filter(array_map('absint', $monitor_ids))));
        if (empty($selected)) { return false; }
        sort($selected, SORT_NUMERIC);

        $table = $this->database->table('monitors');
        $all = array_map('absint', (array) $wpdb->get_col("SELECT id FROM {$table} ORDER BY id ASC"));
        $all = array_values(array_unique(array_filter($all)));
        if (empty($all) || count($selected) !== count($all)) { return false; }
        sort($all, SORT_NUMERIC);

        return $selected === $all;
    }

    private function count_monitors_in_selected_groups(array $schedule): int {
        $ids = [];
        foreach ($this->parse_ids($schedule['group_ids'] ?? []) as $group_id) {
            foreach ($this->database->get_group_monitor_ids((int) $group_id) as $monitor_id) {
                $ids[] = (int) $monitor_id;
            }
        }
        return count(array_values(array_unique(array_filter($ids))));
    }

    private function monitor_count_label(int $count): string {
        if (1 === $count) {
            return __('1 monitor', 'siteguard-uptime-monitor');
        }
        return sprintf(__('%d monitors', 'siteguard-uptime-monitor'), $count);
    }

    private function group_count_label(int $count): string {
        if (1 === $count) {
            return __('1 group', 'siteguard-uptime-monitor');
        }
        return sprintf(__('%d groups', 'siteguard-uptime-monitor'), $count);
    }

    private function set_schedule_runtime_state(string $id, string $period, string $sent_at): void {
        $id = sanitize_key($id);
        $schedules = $this->get_stored_schedules();
        foreach ($schedules as &$schedule) {
            if ((string) ($schedule['id'] ?? '') === $id) {
                $schedule['last_sent_period'] = sanitize_text_field($period);
                $schedule['last_sent_at'] = sanitize_text_field($sent_at);
                $schedule['updated_at'] = current_time('mysql');
            }
        }
        unset($schedule);
        $this->save_stored_schedules($schedules);
    }

    private function normalize_percent($value): float {
        $value = is_numeric($value) ? (float) $value : 0.0;
        return round(max(0, min(100, $value)), 2);
    }

    private function add_send_log(array $entry): void {
        global $wpdb;
        $wpdb->insert($this->database->table('report_send_logs'), [
            'sent_at' => current_time('mysql'),
            'sent' => !empty($entry['sent']) ? 1 : 0,
            'message' => sanitize_text_field((string) ($entry['message'] ?? '')),
            'recipients' => wp_json_encode(array_values(array_filter(array_map('sanitize_email', (array) ($entry['recipients'] ?? []))))),
            'report_id' => absint($entry['report_id'] ?? 0),
            'schedule_id' => sanitize_key((string) ($entry['schedule_id'] ?? '')),
            'schedule_title' => sanitize_text_field((string) ($entry['schedule_title'] ?? '')),
            'period' => sanitize_text_field((string) ($entry['period'] ?? '')),
            'date_from' => sanitize_text_field((string) ($entry['date_from'] ?? '')),
            'date_to' => sanitize_text_field((string) ($entry['date_to'] ?? '')),
            'monitor_count' => absint($entry['monitor_count'] ?? 0),
            'avg_uptime' => $this->normalize_percent($entry['avg_uptime'] ?? 0),
        ], ['%s','%d','%s','%s','%d','%s','%s','%s','%s','%s','%d','%f']);
    }

    private function generate_schedule_id(): string {
        return sanitize_key('schedule-' . wp_generate_password(10, false, false));
    }

    private function parse_ids($value): array {
        $items = is_array($value) ? $value : preg_split('/[,;\s]+/', (string) $value);
        return array_values(array_unique(array_filter(array_map('absint', $items ?: []))));
    }

    private function parse_emails(string $value): array {
        $parts = preg_split('/[,;\s]+/', $value) ?: [];
        $emails = [];
        foreach ($parts as $part) {
            $email = sanitize_email(trim((string) $part));
            if ($email && is_email($email)) { $emails[] = $email; }
        }
        return array_values(array_unique($emails));
    }

    private function clamp_day($value): int {
        return max(1, min(28, absint($value)));
    }

    private function normalize_time(string $value): string {
        if (!preg_match('/^(\d{1,2}):(\d{2})$/', $value, $m)) {
            return '09:00';
        }
        $hour = max(0, min(23, (int) $m[1]));
        $minute = max(0, min(59, (int) $m[2]));
        return sprintf('%02d:%02d', $hour, $minute);
    }

    private function previous_calendar_month_period(int $timestamp): array {
        $first_current = strtotime(date_i18n('Y-m-01 00:00:00', $timestamp));
        $first_previous = strtotime('-1 month', $first_current ?: $timestamp);
        $last_previous = strtotime('-1 day', $first_current ?: $timestamp);
        return [
            date_i18n('Y-m-d', $first_previous ?: strtotime('-30 days', $timestamp)),
            date_i18n('Y-m-d', $last_previous ?: $timestamp),
            date_i18n('Y-m', $first_previous ?: $timestamp),
        ];
    }

    private function is_due_now(array $schedule, int $now): bool {
        $current_day = (int) date_i18n('j', $now);
        $last_day = (int) date_i18n('t', $now);
        $scheduled_day = min((int) ($schedule['day'] ?? 1), $last_day);
        if ($current_day !== $scheduled_day) {
            return false;
        }
        $now_minutes = ((int) date_i18n('G', $now) * 60) + (int) date_i18n('i', $now);
        [$hour, $minute] = array_map('intval', explode(':', $this->normalize_time((string) ($schedule['time'] ?? '09:00'))));
        $scheduled_minutes = ($hour * 60) + $minute;
        return $now_minutes >= $scheduled_minutes;
    }

    private function next_run_hint(array $schedule): string {
        if (empty($schedule['enabled'])) {
            return __('Disabled', 'siteguard-uptime-monitor');
        }
        $now = current_time('timestamp');
        $day = $this->clamp_day($schedule['day'] ?? 1);
        $time = $this->normalize_time((string) ($schedule['time'] ?? '09:00'));
        $year = (int) date_i18n('Y', $now);
        $month = (int) date_i18n('n', $now);
        $candidate = strtotime(sprintf('%04d-%02d-%02d %s:00', $year, $month, min($day, (int) date_i18n('t', $now)), $time));
        if (!$candidate || $candidate <= $now) {
            $next_month = strtotime('first day of next month', $now);
            $candidate = strtotime(sprintf('%s-%02d %s:00', date_i18n('Y-m', $next_month), min($day, (int) date_i18n('t', $next_month)), $time));
        }
        return $candidate ? date_i18n('Y-m-d H:i', $candidate) : '';
    }

    private function calculate_uptime_between(int $monitor_id, string $from, string $to): float {
        global $wpdb;
        $table = $this->database->table('checks');
        $from_dt = $from . ' 00:00:00';
        $to_dt = $to . ' 23:59:59';
        $total = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$table} WHERE monitor_id = %d AND checked_at BETWEEN %s AND %s", $monitor_id, $from_dt, $to_dt));
        if ($total <= 0) { return 0.0; }
        $up = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$table} WHERE monitor_id = %d AND checked_at BETWEEN %s AND %s AND status IN ('UP','SLOW')", $monitor_id, $from_dt, $to_dt));
        return round(($up / $total) * 100, 2);
    }

    private function average_response_between(int $monitor_id, string $from, string $to): float {
        global $wpdb;
        $table = $this->database->table('checks');
        $avg = $wpdb->get_var($wpdb->prepare("SELECT AVG(response_time) FROM {$table} WHERE monitor_id = %d AND checked_at BETWEEN %s AND %s AND response_time IS NOT NULL", $monitor_id, $from . ' 00:00:00', $to . ' 23:59:59'));
        return $avg ? round((float) $avg, 2) : 0.0;
    }

    private function failed_checks_between(int $monitor_id, string $from, string $to): int {
        global $wpdb;
        $table = $this->database->table('checks');
        return (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$table} WHERE monitor_id = %d AND checked_at BETWEEN %s AND %s AND status IN ('DOWN','CONTENT_ERROR')", $monitor_id, $from . ' 00:00:00', $to . ' 23:59:59'));
    }

    private function total_checks_between(int $monitor_id, string $from, string $to): int {
        global $wpdb;
        $table = $this->database->table('checks');
        return (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$table} WHERE monitor_id = %d AND checked_at BETWEEN %s AND %s", $monitor_id, $from . ' 00:00:00', $to . ' 23:59:59'));
    }

    private function incidents_between(int $monitor_id, string $from, string $to): array {
        global $wpdb;
        $table = $this->database->table('incidents');
        return $wpdb->get_results($wpdb->prepare("SELECT * FROM {$table} WHERE monitor_id = %d AND started_at BETWEEN %s AND %s ORDER BY started_at DESC", $monitor_id, $from . ' 00:00:00', $to . ' 23:59:59'), ARRAY_A) ?: [];
    }
}
