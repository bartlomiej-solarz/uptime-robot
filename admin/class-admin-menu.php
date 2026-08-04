<?php
if (!defined('ABSPATH')) {
    exit;
}

class SUM_Admin_Menu {
    public const MENU_SLUG = 'siteguard-uptime-monitor';

    /** @var array<string,string> */
    public function register(): void {
        add_action('admin_menu', [$this, 'admin_menu']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_assets']);
    }

    public function admin_menu(): void {
        add_menu_page(
            __('Uptime Monitor', 'siteguard-uptime-monitor'),
            __('Uptime Monitor', 'siteguard-uptime-monitor'),
            'siteguard_view_uptime',
            self::MENU_SLUG,
            [$this, 'render_dashboard'],
            'dashicons-shield-alt',
            58
        );

        // Keep a single WordPress admin page. All internal views are handled by React hash routing.
        add_submenu_page(
            self::MENU_SLUG,
            __('Monitoring', 'siteguard-uptime-monitor'),
            __('Monitoring', 'siteguard-uptime-monitor'),
            'siteguard_view_uptime',
            self::MENU_SLUG,
            [$this, 'render_dashboard']
        );
    }

    public function enqueue_assets(string $hook): void {
        if ('toplevel_page_' . self::MENU_SLUG !== $hook) {
            return;
        }

        $user = wp_get_current_user();
        wp_enqueue_style('sum-admin', SUM_PLUGIN_URL . 'assets/css/admin.css', [], SUM_VERSION);
        wp_enqueue_script('sum-admin-api', SUM_PLUGIN_URL . 'assets/js/admin-api.js', ['wp-api-fetch'], SUM_VERSION, true);
        wp_enqueue_script('sum-admin-formatters', SUM_PLUGIN_URL . 'assets/js/admin-formatters.js', [], SUM_VERSION, true);
        wp_enqueue_script('sum-admin-components', SUM_PLUGIN_URL . 'assets/js/admin-components.js', ['wp-element', 'sum-admin-formatters'], SUM_VERSION, true);
        wp_enqueue_script('sum-admin-monitor-form', SUM_PLUGIN_URL . 'assets/js/admin-monitor-form.js', ['wp-element', 'sum-admin-api', 'sum-admin-formatters', 'sum-admin-components'], SUM_VERSION, true);
        wp_enqueue_script('sum-admin', SUM_PLUGIN_URL . 'assets/js/admin.js', ['wp-element', 'sum-admin-api', 'sum-admin-formatters', 'sum-admin-components', 'sum-admin-monitor-form'], SUM_VERSION, true);
        wp_localize_script('sum-admin-api', 'SUM_ADMIN', [
            'root' => esc_url_raw(rest_url(SUM_REST_NAMESPACE)),
            'nonce' => wp_create_nonce('wp_rest'),
            'adminPageUrl' => admin_url('admin.php?page=' . self::MENU_SLUG),
            'pluginVersion' => SUM_VERSION,
            'currentUser' => [
                'name' => $user ? $user->display_name : __('Administrator', 'siteguard-uptime-monitor'),
                'email' => $user ? $user->user_email : '',
            ],
            'capabilities' => [
                'manageMonitors' => current_user_can('manage_options') || current_user_can('siteguard_manage_monitors'),
                'manageReports' => current_user_can('manage_options') || current_user_can('siteguard_manage_settings') || current_user_can('siteguard_manage_monitors'),
                'manageSettings' => current_user_can('manage_options') || current_user_can('siteguard_manage_settings'),
                'assignedOnly' => !current_user_can('manage_options') && !current_user_can('siteguard_manage_monitors') && current_user_can('siteguard_view_assigned_monitors'),
            ],
        ]);
    }

    public function render_dashboard(): void {
        if (!current_user_can('manage_options') && !current_user_can('siteguard_view_uptime')) {
            wp_die(esc_html__('Insufficient permissions.', 'siteguard-uptime-monitor'));
        }
        echo '<div class="wrap sum-wrap"><div id="siteguard-uptime-root"></div></div>';
    }
}
