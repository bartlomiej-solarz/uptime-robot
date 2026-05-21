<?php
if (!defined('ABSPATH')) {
    exit;
}

class SUM_Admin_Menu {
    public const MENU_SLUG = 'siteguard-uptime-monitor';

    /** @var array<string,string> */
    private array $legacy_pages = [
        'sum-dashboard' => 'dashboard',
        'sum-monitors' => 'monitors',
        'sum-add-monitor' => 'add-monitor',
        'sum-incidents' => 'incidents',
        'sum-domains' => 'domains',
        'sum-ssl' => 'ssl',
        'sum-alerts' => 'alerts',
        'sum-content' => 'monitors',
        'sum-reports' => 'reports',
        'sum-groups' => 'groups',
        'sum-history' => 'history',
        'sum-settings' => 'settings',
    ];

    public function register(): void {
        add_action('admin_init', [$this, 'redirect_legacy_pages'], 1);
        add_action('admin_menu', [$this, 'admin_menu']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_assets']);
    }

    public function admin_menu(): void {
        // Register hidden legacy pages so old admin.php?page=sum-* links do not fail
        // WordPress capability checks before our redirect callback can run.
        foreach ($this->legacy_pages as $legacy_slug => $view) {
            add_submenu_page(
                null,
                __('Uptime Monitor', 'siteguard-uptime-monitor'),
                __('Uptime Monitor', 'siteguard-uptime-monitor'),
                'read',
                $legacy_slug,
                function () use ($view): void {
                    if (!current_user_can('manage_options') && !current_user_can('siteguard_view_uptime')) {
                        wp_die(esc_html__('Insufficient permissions.', 'siteguard-uptime-monitor'));
                    }
                    wp_safe_redirect(admin_url('admin.php?page=' . self::MENU_SLUG . '#/' . rawurlencode($view)));
                    exit;
                }
            );
        }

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

    public function redirect_legacy_pages(): void {
        if (!is_admin() || !isset($_GET['page'])) {
            return;
        }

        $page = sanitize_key((string) $_GET['page']);
        if (!isset($this->legacy_pages[$page])) {
            return;
        }

        if (!current_user_can('manage_options') && !current_user_can('siteguard_view_uptime')) {
            return;
        }

        $view = $this->legacy_pages[$page];
        wp_safe_redirect(admin_url('admin.php?page=' . self::MENU_SLUG . '#/' . rawurlencode($view)));
        exit;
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
        wp_enqueue_script('sum-admin', SUM_PLUGIN_URL . 'assets/js/admin.js', ['wp-element', 'sum-admin-api', 'sum-admin-formatters', 'sum-admin-components'], SUM_VERSION, true);
        wp_localize_script('sum-admin-api', 'SUM_ADMIN', [
            'root' => esc_url_raw(rest_url(SUM_REST_NAMESPACE)),
            'nonce' => wp_create_nonce('wp_rest'),
            'adminUrl' => admin_url('admin.php'),
            'adminPageUrl' => admin_url('admin.php?page=' . self::MENU_SLUG),
            'menuSlug' => self::MENU_SLUG,
            'homeUrl' => home_url('/'),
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
            'page' => self::MENU_SLUG,
            'defaultView' => 'dashboard',
        ]);
    }

    public function render_dashboard(): void {
        $this->render_app('dashboard');
    }

    private function render_app(string $view): void {
        if (!current_user_can('manage_options') && !current_user_can('siteguard_view_uptime')) {
            wp_die(esc_html__('Insufficient permissions.', 'siteguard-uptime-monitor'));
        }
        echo '<div class="wrap sum-wrap"><div id="siteguard-uptime-root" data-view="' . esc_attr($view) . '"></div></div>';
    }
}
