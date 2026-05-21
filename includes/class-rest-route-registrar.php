<?php
if (!defined('ABSPATH')) {
    exit;
}

class SUM_REST_Route_Registrar {
    public static function register(SUM_REST_API $controller): void {
        register_rest_route(SUM_REST_NAMESPACE, '/dashboard', [
            'methods' => WP_REST_Server::READABLE,
            'callback' => [$controller, 'dashboard'],
            'permission_callback' => [$controller, 'can_view_uptime'],
        ]);
        register_rest_route(SUM_REST_NAMESPACE, '/dashboard/summary', [
            'methods' => WP_REST_Server::READABLE,
            'callback' => [$controller, 'dashboard_summary'],
            'permission_callback' => [$controller, 'can_view_uptime'],
        ]);
        register_rest_route(SUM_REST_NAMESPACE, '/dashboard/expiring-domains', [
            'methods' => WP_REST_Server::READABLE,
            'callback' => [$controller, 'expiring_domains'],
            'permission_callback' => [$controller, 'can_view_uptime'],
        ]);
        register_rest_route(SUM_REST_NAMESPACE, '/dashboard/expiring-ssl', [
            'methods' => WP_REST_Server::READABLE,
            'callback' => [$controller, 'expiring_ssl'],
            'permission_callback' => [$controller, 'can_view_uptime'],
        ]);
        register_rest_route(SUM_REST_NAMESPACE, '/dashboard/slowest-monitors', [
            'methods' => WP_REST_Server::READABLE,
            'callback' => [$controller, 'slowest_monitors'],
            'permission_callback' => [$controller, 'can_view_uptime'],
        ]);

        register_rest_route(SUM_REST_NAMESPACE, '/settings', [
            [
                'methods' => WP_REST_Server::READABLE,
                'callback' => [$controller, 'get_settings'],
                'permission_callback' => [$controller, 'can_manage_settings'],
            ],
            [
                'methods' => WP_REST_Server::EDITABLE,
                'callback' => [$controller, 'save_settings'],
                'permission_callback' => [$controller, 'can_manage_settings'],
                'args' => SUM_REST_Schema::settings_args(),
            ],
        ]);


        register_rest_route(SUM_REST_NAMESPACE, '/run', [
            'methods' => [WP_REST_Server::READABLE, WP_REST_Server::CREATABLE],
            'callback' => [$controller, 'run_cron'],
            'permission_callback' => '__return_true',
            'args' => [
                'token' => ['type' => 'string', 'required' => true, 'sanitize_callback' => 'sanitize_text_field'],
            ],
        ]);

        register_rest_route(SUM_REST_NAMESPACE, '/monitors', [
            [
                'methods' => WP_REST_Server::READABLE,
                'callback' => [$controller, 'get_monitors'],
                'permission_callback' => [$controller, 'can_view_uptime'],
                'args' => SUM_REST_Schema::monitor_list_args(),
            ],
            [
                'methods' => WP_REST_Server::CREATABLE,
                'callback' => [$controller, 'create_monitor'],
                'permission_callback' => [$controller, 'can_edit'],
                'args' => SUM_REST_Schema::monitor_write_args(),
            ],
        ]);

        register_rest_route(SUM_REST_NAMESPACE, '/monitors/bulk', [
            'methods' => WP_REST_Server::CREATABLE,
            'callback' => [$controller, 'bulk_monitors'],
            'permission_callback' => [$controller, 'can_edit'],
            'args' => SUM_REST_Schema::bulk_args(),
        ]);

        register_rest_route(SUM_REST_NAMESPACE, '/monitors/(?P<id>\d+)', [
            [
                'methods' => WP_REST_Server::READABLE,
                'callback' => [$controller, 'get_monitor'],
                'permission_callback' => [$controller, 'can_view_monitor'],
                'args' => SUM_REST_Schema::id_arg(),
            ],
            [
                'methods' => WP_REST_Server::EDITABLE,
                'callback' => [$controller, 'update_monitor'],
                'permission_callback' => [$controller, 'can_edit'],
                'args' => array_merge(SUM_REST_Schema::id_arg(), SUM_REST_Schema::monitor_write_args()),
            ],
            [
                'methods' => WP_REST_Server::DELETABLE,
                'callback' => [$controller, 'delete_monitor'],
                'permission_callback' => [$controller, 'can_edit'],
                'args' => SUM_REST_Schema::id_arg(),
            ],
        ]);

        foreach (['check-now', 'pause', 'resume', 'duplicate', 'reset-uptime', 'check-domain', 'check-ssl'] as $action) {
            register_rest_route(SUM_REST_NAMESPACE, '/monitors/(?P<id>\d+)/' . $action, [
                'methods' => WP_REST_Server::CREATABLE,
                'callback' => [$controller, str_replace('-', '_', $action)],
                'permission_callback' => [$controller, 'can_edit'],
                'args' => SUM_REST_Schema::id_arg(),
            ]);
        }

        register_rest_route(SUM_REST_NAMESPACE, '/monitors/(?P<id>\d+)/domain', [
            'methods' => WP_REST_Server::READABLE,
            'callback' => [$controller, 'get_monitor_domain'],
            'permission_callback' => [$controller, 'can_view_monitor'],
            'args' => SUM_REST_Schema::id_arg(),
        ]);
        register_rest_route(SUM_REST_NAMESPACE, '/monitors/(?P<id>\d+)/ssl', [
            'methods' => WP_REST_Server::READABLE,
            'callback' => [$controller, 'get_monitor_ssl'],
            'permission_callback' => [$controller, 'can_view_monitor'],
            'args' => SUM_REST_Schema::id_arg(),
        ]);

        register_rest_route(SUM_REST_NAMESPACE, '/checks/(?P<monitor_id>\d+)', [
            'methods' => WP_REST_Server::READABLE,
            'callback' => [$controller, 'get_checks'],
            'permission_callback' => [$controller, 'can_view_monitor'],
            'args' => SUM_REST_Schema::checks_args(),
        ]);

        register_rest_route(SUM_REST_NAMESPACE, '/incidents', [
            'methods' => WP_REST_Server::READABLE,
            'callback' => [$controller, 'get_incidents'],
            'permission_callback' => [$controller, 'can_view_uptime'],
            'args' => SUM_REST_Schema::list_activity_args(),
        ]);
        register_rest_route(SUM_REST_NAMESPACE, '/alerts', [
            'methods' => WP_REST_Server::READABLE,
            'callback' => [$controller, 'get_alerts'],
            'permission_callback' => [$controller, 'can_view_uptime'],
            'args' => SUM_REST_Schema::list_activity_args(),
        ]);

        register_rest_route(SUM_REST_NAMESPACE, '/export/checks/(?P<monitor_id>\d+)', [
            'methods' => WP_REST_Server::READABLE,
            'callback' => [$controller, 'export_checks'],
            'permission_callback' => [$controller, 'can_view_monitor'],
            'args' => SUM_REST_Schema::checks_args(),
        ]);
        register_rest_route(SUM_REST_NAMESPACE, '/export/incidents', [
            'methods' => WP_REST_Server::READABLE,
            'callback' => [$controller, 'export_incidents'],
            'permission_callback' => [$controller, 'can_view_uptime'],
            'args' => SUM_REST_Schema::list_activity_args(),
        ]);

        register_rest_route(SUM_REST_NAMESPACE, '/groups', [
            [ 'methods' => WP_REST_Server::READABLE, 'callback' => [$controller, 'get_groups'], 'permission_callback' => [$controller, 'can_view_uptime'], 'args' => SUM_REST_Schema::groups_list_args() ],
            [ 'methods' => WP_REST_Server::CREATABLE, 'callback' => [$controller, 'create_group'], 'permission_callback' => [$controller, 'can_edit'], 'args' => SUM_REST_Schema::group_write_args() ],
        ]);
        register_rest_route(SUM_REST_NAMESPACE, '/groups/(?P<id>\d+)', [
            [ 'methods' => WP_REST_Server::READABLE, 'callback' => [$controller, 'get_group'], 'permission_callback' => [$controller, 'can_view_uptime'], 'args' => SUM_REST_Schema::id_arg() ],
            [ 'methods' => WP_REST_Server::EDITABLE, 'callback' => [$controller, 'update_group'], 'permission_callback' => [$controller, 'can_edit'], 'args' => array_merge(SUM_REST_Schema::id_arg(), SUM_REST_Schema::group_write_args()) ],
            [ 'methods' => WP_REST_Server::DELETABLE, 'callback' => [$controller, 'delete_group'], 'permission_callback' => [$controller, 'can_edit'], 'args' => SUM_REST_Schema::id_arg() ],
        ]);
        register_rest_route(SUM_REST_NAMESPACE, '/groups/(?P<id>\d+)/monitors', [
            'methods' => WP_REST_Server::CREATABLE,
            'callback' => [$controller, 'assign_group_monitors'],
            'permission_callback' => [$controller, 'can_edit'],
            'args' => SUM_REST_Schema::group_monitors_args(),
        ]);
        register_rest_route(SUM_REST_NAMESPACE, '/groups/(?P<id>\d+)/monitors/(?P<monitor_id>\d+)', [
            'methods' => WP_REST_Server::DELETABLE,
            'callback' => [$controller, 'remove_group_monitor'],
            'permission_callback' => [$controller, 'can_edit'],
            'args' => SUM_REST_Schema::group_monitor_id_args(),
        ]);
        register_rest_route(SUM_REST_NAMESPACE, '/reports', [
            [ 'methods' => WP_REST_Server::READABLE, 'callback' => [$controller, 'get_reports'], 'permission_callback' => [$controller, 'can_view_reports'], 'args' => SUM_REST_Schema::pagination_args(50, 10) ],
            [ 'methods' => WP_REST_Server::CREATABLE, 'callback' => [$controller, 'create_report'], 'permission_callback' => [$controller, 'can_manage_reports'], 'args' => SUM_REST_Schema::report_request_args() ],
        ]);
        register_rest_route(SUM_REST_NAMESPACE, '/reports/schedule', [
            [ 'methods' => WP_REST_Server::READABLE, 'callback' => [$controller, 'get_report_schedule'], 'permission_callback' => [$controller, 'can_view_reports'] ],
            [ 'methods' => WP_REST_Server::EDITABLE, 'callback' => [$controller, 'save_report_schedule'], 'permission_callback' => [$controller, 'can_manage_reports'], 'args' => SUM_REST_Schema::report_schedule_args() ],
        ]);
        register_rest_route(SUM_REST_NAMESPACE, '/reports/schedules', [
            [ 'methods' => WP_REST_Server::READABLE, 'callback' => [$controller, 'get_report_schedules'], 'permission_callback' => [$controller, 'can_view_reports'] ],
            [ 'methods' => WP_REST_Server::CREATABLE, 'callback' => [$controller, 'create_report_schedule'], 'permission_callback' => [$controller, 'can_manage_reports'], 'args' => SUM_REST_Schema::report_schedule_args() ],
        ]);
        register_rest_route(SUM_REST_NAMESPACE, '/reports/send-log', [
            [ 'methods' => WP_REST_Server::READABLE, 'callback' => [$controller, 'get_report_send_log'], 'permission_callback' => [$controller, 'can_view_reports'], 'args' => SUM_REST_Schema::pagination_args(50, 10) ],
        ]);
        register_rest_route(SUM_REST_NAMESPACE, '/reports/yearly-stats', [
            [ 'methods' => WP_REST_Server::CREATABLE, 'callback' => [$controller, 'get_report_yearly_stats'], 'permission_callback' => [$controller, 'can_view_reports'], 'args' => ['year' => ['type' => 'integer', 'required' => false, 'sanitize_callback' => 'absint']] ],
        ]);
        register_rest_route(SUM_REST_NAMESPACE, '/reports/schedules/(?P<id>[A-Za-z0-9_-]+)', [
            [ 'methods' => WP_REST_Server::READABLE, 'callback' => [$controller, 'get_report_schedule_job'], 'permission_callback' => [$controller, 'can_view_reports'], 'args' => SUM_REST_Schema::schedule_id_arg() ],
            [ 'methods' => WP_REST_Server::EDITABLE, 'callback' => [$controller, 'update_report_schedule_job'], 'permission_callback' => [$controller, 'can_manage_reports'], 'args' => array_merge(SUM_REST_Schema::schedule_id_arg(), SUM_REST_Schema::report_schedule_args()) ],
            [ 'methods' => WP_REST_Server::DELETABLE, 'callback' => [$controller, 'delete_report_schedule_job'], 'permission_callback' => [$controller, 'can_manage_reports'], 'args' => SUM_REST_Schema::schedule_id_arg() ],
        ]);
        register_rest_route(SUM_REST_NAMESPACE, '/reports/schedules/(?P<id>[A-Za-z0-9_-]+)/send-now', [
            'methods' => WP_REST_Server::CREATABLE,
            'callback' => [$controller, 'send_report_schedule_now'],
            'permission_callback' => [$controller, 'can_manage_reports'],
            'args' => SUM_REST_Schema::schedule_id_arg(),
        ]);
        register_rest_route(SUM_REST_NAMESPACE, '/reports/send-now', [
            'methods' => WP_REST_Server::CREATABLE,
            'callback' => [$controller, 'send_report_now'],
            'permission_callback' => [$controller, 'can_manage_reports'],
            'args' => SUM_REST_Schema::report_request_args(),
        ]);
        register_rest_route(SUM_REST_NAMESPACE, '/reports/preview', [
            'methods' => WP_REST_Server::CREATABLE,
            'callback' => [$controller, 'preview_report'],
            'permission_callback' => [$controller, 'can_manage_reports'],
            'args' => SUM_REST_Schema::report_request_args(),
        ]);
        register_rest_route(SUM_REST_NAMESPACE, '/reports/test-email', [
            'methods' => WP_REST_Server::CREATABLE,
            'callback' => [$controller, 'test_email'],
            'permission_callback' => [$controller, 'can_manage_reports'],
            'args' => SUM_REST_Schema::email_arg(),
        ]);
        register_rest_route(SUM_REST_NAMESPACE, '/audit-log', [
            'methods' => WP_REST_Server::READABLE,
            'callback' => [$controller, 'get_audit_log'],
            'permission_callback' => [$controller, 'can_manage_settings'],
            'args' => SUM_REST_Schema::pagination_args(100, 10),
        ]);
        register_rest_route(SUM_REST_NAMESPACE, '/incidents/(?P<id>\d+)/updates', [
            [ 'methods' => WP_REST_Server::READABLE, 'callback' => [$controller, 'get_incident_updates'], 'permission_callback' => [$controller, 'can_view_incident'], 'args' => SUM_REST_Schema::id_arg() ],
            [ 'methods' => WP_REST_Server::CREATABLE, 'callback' => [$controller, 'create_incident_update'], 'permission_callback' => [$controller, 'can_edit'], 'args' => SUM_REST_Schema::incident_update_args() ],
        ]);

    }

    public function can_view(?WP_REST_Request $request = null): bool {
        return $controller->can_view_uptime($request);
    }

    public function can_view_uptime(?WP_REST_Request $request = null): bool {
        return $controller->access->can_view_uptime();
    }

    public function can_view_reports(?WP_REST_Request $request = null): bool {
        return $controller->access->can_view_reports();
    }

    public function can_view_monitor(?WP_REST_Request $request = null): bool {
        if (!$controller->can_view($request)) {
            return false;
        }
        if (!$request) {
            return true;
        }
        $monitor_id = absint($request['id'] ?? $request['monitor_id'] ?? $request->get_param('monitor_id'));
        return $monitor_id <= 0 || $controller->can_access_monitor_id($monitor_id);
    }

    public function can_view_incident(?WP_REST_Request $request = null): bool {
        if (!$controller->can_view($request)) {
            return false;
        }
        if (!$request) {
            return true;
        }
        return $controller->can_access_incident_id(absint($request['id']));
    }

    public function can_edit(?WP_REST_Request $request = null): bool {
        return $controller->access->can_edit_monitors();
    }

    public function can_manage_settings(?WP_REST_Request $request = null): bool {
        return $controller->access->can_manage_settings();
    }

    public function can_manage_reports(?WP_REST_Request $request = null): bool {
        return $controller->access->can_manage_reports();
    }
}
