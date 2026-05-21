<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Renders monthly report emails.
 *
 * Keeping the HTML template outside SUM_Reports prevents the report service from
 * mixing scheduling, persistence and presentation concerns in one large class.
 */
class SUM_Report_Email_Renderer {
    public function render(string $title, string $from, string $to, array $rows, bool $scheduled, array $schedule = [], string $scope_label = ''): string {
        $total = count($rows);
        $avg_uptime = $total ? array_sum(array_map(static fn($r) => (float) ($r['uptime'] ?? 0), $rows)) / $total : 0;
        $total_failed = array_sum(array_map(static fn($r) => (int) ($r['failed_checks'] ?? 0), $rows));
        $total_incidents = array_sum(array_map(static fn($r) => count($r['incidents'] ?? []), $rows));
        $groups = $this->group_rows($rows);
        $site = wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES);
        $schedule_title = (string) ($schedule['title'] ?? __('Monthly report', 'siteguard-uptime-monitor'));

        $html = '<div style="font-family:Arial,sans-serif;background:#f8fafc;padding:24px;color:#0f172a">';
        $html .= '<div style="max-width:880px;margin:0 auto;background:#ffffff;border:1px solid #e2e8f0;border-radius:14px;overflow:hidden">';
        $html .= '<div style="padding:22px 24px;background:#0f172a;color:#fff"><h1 style="margin:0;font-size:22px">' . esc_html($title) . '</h1><p style="margin:8px 0 0;color:#cbd5e1">' . esc_html($site) . ' • ' . esc_html($from) . ' - ' . esc_html($to) . '</p><p style="margin:8px 0 0;color:#cbd5e1;font-size:13px">' . esc_html__('Schedule:', 'siteguard-uptime-monitor') . ' ' . esc_html($schedule_title) . ($scope_label ? ' • ' . esc_html($scope_label) : '') . '</p></div>';
        $html .= '<div style="display:grid;grid-template-columns:repeat(3,1fr);gap:12px;padding:18px 24px;background:#f1f5f9">';
        $html .= $this->metric_html(__('Average uptime', 'siteguard-uptime-monitor'), number_format_i18n($avg_uptime, 2) . '%');
        $html .= $this->metric_html(__('Failed checks', 'siteguard-uptime-monitor'), (string) $total_failed);
        $html .= $this->metric_html(__('Incidents', 'siteguard-uptime-monitor'), (string) $total_incidents);
        $html .= '</div>';

        if (!empty($groups)) {
            $html .= '<div style="padding:18px 24px 0"><h2 style="margin:0 0 10px;font-size:16px">' . esc_html__('Group summary', 'siteguard-uptime-monitor') . '</h2><table style="width:100%;border-collapse:collapse;font-size:13px"><thead><tr>';
            foreach ([__('Group', 'siteguard-uptime-monitor'), __('Monitors', 'siteguard-uptime-monitor'), __('Average uptime', 'siteguard-uptime-monitor'), __('Errors', 'siteguard-uptime-monitor'), __('Incidents', 'siteguard-uptime-monitor')] as $head) {
                $html .= '<th style="text-align:left;padding:8px;border-bottom:1px solid #e2e8f0;color:#475569">' . esc_html($head) . '</th>';
            }
            $html .= '</tr></thead><tbody>';
            foreach ($groups as $group) {
                $html .= '<tr>';
                $html .= '<td style="padding:8px;border-bottom:1px solid #f1f5f9"><strong>' . esc_html($group['name']) . '</strong></td>';
                $html .= '<td style="padding:8px;border-bottom:1px solid #f1f5f9">' . esc_html((string) $group['count']) . '</td>';
                $html .= '<td style="padding:8px;border-bottom:1px solid #f1f5f9">' . esc_html(number_format_i18n((float) $group['uptime'], 2)) . '%</td>';
                $html .= '<td style="padding:8px;border-bottom:1px solid #f1f5f9">' . esc_html((string) $group['failed_checks']) . ' / ' . esc_html((string) $group['total_checks']) . '</td>';
                $html .= '<td style="padding:8px;border-bottom:1px solid #f1f5f9">' . esc_html((string) $group['incidents']) . '</td>';
                $html .= '</tr>';
            }
            $html .= '</tbody></table></div>';
        }

        $html .= '<div style="padding:24px"><table style="width:100%;border-collapse:collapse;font-size:13px"><thead><tr>';
        foreach ([__('Monitor', 'siteguard-uptime-monitor'), __('Group', 'siteguard-uptime-monitor'), __('Check method', 'siteguard-uptime-monitor'), __('Availability', 'siteguard-uptime-monitor'), __('Avg. response time', 'siteguard-uptime-monitor'), __('Failed checks', 'siteguard-uptime-monitor'), __('Incidents', 'siteguard-uptime-monitor'), __('Status', 'siteguard-uptime-monitor')] as $head) {
            $html .= '<th style="text-align:left;padding:9px;border-bottom:1px solid #e2e8f0;color:#475569">' . esc_html($head) . '</th>';
        }
        $html .= '</tr></thead><tbody>';
        foreach ($rows as $row) {
            $monitor = $row['monitor'] ?? [];
            $status = (string) ($monitor['status'] ?? 'UNKNOWN');
            $color = in_array($status, ['DOWN', 'CONTENT_ERROR'], true) ? '#dc2626' : ($status === 'SLOW' ? '#d97706' : '#16a34a');
            $html .= '<tr>';
            $html .= '<td style="padding:9px;border-bottom:1px solid #f1f5f9"><strong>' . esc_html($monitor['name'] ?? '') . '</strong><br><span style="color:#64748b;font-size:12px">' . esc_html($monitor['url'] ?? '') . '</span></td>';
            $html .= '<td style="padding:9px;border-bottom:1px solid #f1f5f9">' . esc_html($monitor['group_name'] ?: '-') . '</td>';
            $html .= '<td style="padding:9px;border-bottom:1px solid #f1f5f9;color:#334155">' . esc_html($this->monitor_check_method_label($monitor)) . '</td>';
            $html .= '<td style="padding:9px;border-bottom:1px solid #f1f5f9">' . esc_html(number_format_i18n((float) ($row['uptime'] ?? 0), 2)) . '%</td>';
            $html .= '<td style="padding:9px;border-bottom:1px solid #f1f5f9">' . esc_html((string) round((float) ($row['avg_response'] ?? 0))) . ' ms</td>';
            $html .= '<td style="padding:9px;border-bottom:1px solid #f1f5f9">' . esc_html((string) ($row['failed_checks'] ?? 0)) . ' / ' . esc_html((string) ($row['total_checks'] ?? 0)) . '</td>';
            $html .= '<td style="padding:9px;border-bottom:1px solid #f1f5f9">' . esc_html((string) count($row['incidents'] ?? [])) . '</td>';
            $html .= '<td style="padding:9px;border-bottom:1px solid #f1f5f9;color:' . esc_attr($color) . ';font-weight:700">' . esc_html($status) . '</td>';
            $html .= '</tr>';
        }
        $html .= '</tbody></table>';
        $html .= '<p style="margin:18px 0 0;color:#64748b;font-size:12px">' . esc_html($scheduled ? __('Report sent automatically according to the schedule.', 'siteguard-uptime-monitor') : __('Report sent manually from the SiteGuard panel.', 'siteguard-uptime-monitor')) . '</p>';
        $html .= '</div></div></div>';

        return $html;
    }

    public function group_rows(array $rows): array {
        $groups = [];
        foreach ($rows as $row) {
            $monitor = $row['monitor'] ?? [];
            $group_id = (int) ($monitor['group_id'] ?? 0);
            if ($group_id <= 0) {
                continue;
            }

            $key = (string) $group_id;
            if (!isset($groups[$key])) {
                $groups[$key] = [
                    'name' => (string) ($monitor['group_name'] ?? __('Unnamed group', 'siteguard-uptime-monitor')),
                    'count' => 0,
                    'uptime_sum' => 0.0,
                    'failed_checks' => 0,
                    'total_checks' => 0,
                    'incidents' => 0,
                ];
            }
            $groups[$key]['count']++;
            $groups[$key]['uptime_sum'] += (float) ($row['uptime'] ?? 0);
            $groups[$key]['failed_checks'] += (int) ($row['failed_checks'] ?? 0);
            $groups[$key]['total_checks'] += (int) ($row['total_checks'] ?? 0);
            $groups[$key]['incidents'] += count($row['incidents'] ?? []);
        }

        foreach ($groups as &$group) {
            $group['uptime'] = $group['count'] ? round($group['uptime_sum'] / $group['count'], 2) : 0;
            unset($group['uptime_sum']);
        }
        unset($group);
        uasort($groups, static fn($a, $b) => strcasecmp((string) $a['name'], (string) $b['name']));
        return array_values($groups);
    }

    public function monitor_check_method_label(array $monitor): string {
        $type = strtolower((string) ($monitor['type'] ?? 'http'));
        $required_keyword = trim((string) ($monitor['required_keyword'] ?? ''));
        $forbidden_keyword = trim((string) ($monitor['forbidden_keyword'] ?? ''));

        if ('http' === $type) {
            $parts = [__('HTTP status code', 'siteguard-uptime-monitor')];
            if ('' !== $required_keyword) {
                $parts[] = sprintf(__('required keyword: %s', 'siteguard-uptime-monitor'), $required_keyword);
            }
            if ('' !== $forbidden_keyword) {
                $parts[] = sprintf(__('forbidden keyword: %s', 'siteguard-uptime-monitor'), $forbidden_keyword);
            }
            return implode(' + ', $parts);
        }

        if ('ping' === $type) {
            return __('Ping / host reachability', 'siteguard-uptime-monitor');
        }

        if ('port' === $type) {
            return __('TCP port check', 'siteguard-uptime-monitor');
        }

        return strtoupper($type);
    }

    private function metric_html(string $label, string $value): string {
        return '<div style="background:#fff;border:1px solid #e2e8f0;border-radius:12px;padding:14px"><div style="font-size:12px;color:#64748b">' . esc_html($label) . '</div><strong style="display:block;margin-top:6px;font-size:24px;color:#0f172a">' . esc_html($value) . '</strong></div>';
    }
}
