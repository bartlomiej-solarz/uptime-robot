<?php
if (!defined('ABSPATH')) { exit; }

class SUM_Roles {
    /** @return string[] */
    public static function capabilities(): array {
        return [
            'siteguard_view_uptime',
            'siteguard_manage_monitors',
            'siteguard_manage_settings',
            'siteguard_view_reports',
            'siteguard_view_assigned_monitors',
        ];
    }

    public static function register_roles(): void {
        $caps_view = [
            'read' => true,
            'siteguard_view_uptime' => true,
            'siteguard_view_reports' => true,
            'siteguard_view_assigned_monitors' => true,
        ];

        add_role('siteguard_viewer', 'SiteGuard Viewer', $caps_view);
        add_role('siteguard_client', 'SiteGuard Client', $caps_view);
        add_role('siteguard_manager', 'SiteGuard Manager', array_merge($caps_view, [
            'siteguard_manage_monitors' => true,
        ]));

        self::repair_admin_caps();
    }

    public static function repair_admin_caps(): void {
        $admin = get_role('administrator');
        if (!$admin) {
            return;
        }

        foreach (self::capabilities() as $cap) {
            $admin->add_cap($cap);
        }
    }
}
