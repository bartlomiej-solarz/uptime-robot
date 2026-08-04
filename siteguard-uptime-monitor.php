<?php
/**
 * Plugin Name: SiteGuard Uptime Monitor
 * Description: Uptime monitoring for WordPress with React admin panel, incidents, domain/SSL checks, history, e-mail alerts and client reports.
 * Version: 1.6.0
 * Author: SiteGuard
 * Requires at least: 6.0
 * Requires PHP: 8.0
 * Text Domain: siteguard-uptime-monitor
 */

if (!defined('ABSPATH')) {
    exit;
}

define('SUM_VERSION', '1.6.0');
define('SUM_DB_VERSION', '1.6.0');
define('SUM_PLUGIN_FILE', __FILE__);
define('SUM_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('SUM_PLUGIN_URL', plugin_dir_url(__FILE__));
define('SUM_REST_NAMESPACE', 'uptime-monitor/v1');

require_once SUM_PLUGIN_DIR . 'includes/class-database.php';
require_once SUM_PLUGIN_DIR . 'includes/class-database-schema.php';
require_once SUM_PLUGIN_DIR . 'includes/class-group-repository.php';
require_once SUM_PLUGIN_DIR . 'includes/class-settings-repository.php';
require_once SUM_PLUGIN_DIR . 'includes/class-alert-log-repository.php';
require_once SUM_PLUGIN_DIR . 'includes/class-audit-log-repository.php';
require_once SUM_PLUGIN_DIR . 'includes/class-security.php';
require_once SUM_PLUGIN_DIR . 'includes/class-lock-manager.php';
require_once SUM_PLUGIN_DIR . 'includes/class-http-options.php';
require_once SUM_PLUGIN_DIR . 'includes/class-monitor-normalizer.php';
require_once SUM_PLUGIN_DIR . 'includes/class-monitor-target.php';
require_once SUM_PLUGIN_DIR . 'includes/class-mail-settings.php';
require_once SUM_PLUGIN_DIR . 'includes/class-access-policy.php';
require_once SUM_PLUGIN_DIR . 'includes/class-rest-schema.php';
require_once SUM_PLUGIN_DIR . 'includes/class-rest-settings.php';
require_once SUM_PLUGIN_DIR . 'includes/class-monitor-write-request.php';
require_once SUM_PLUGIN_DIR . 'includes/class-rest-route-registrar.php';
require_once SUM_PLUGIN_DIR . 'includes/class-report-email-renderer.php';
require_once SUM_PLUGIN_DIR . 'includes/class-alerts.php';
require_once SUM_PLUGIN_DIR . 'includes/class-notifications.php';
require_once SUM_PLUGIN_DIR . 'includes/class-incidents.php';
require_once SUM_PLUGIN_DIR . 'includes/class-domain-checker.php';
require_once SUM_PLUGIN_DIR . 'includes/class-ssl-checker.php';
require_once SUM_PLUGIN_DIR . 'includes/class-content-checker.php';
require_once SUM_PLUGIN_DIR . 'includes/class-http-checker.php';
require_once SUM_PLUGIN_DIR . 'includes/class-cron-authenticator.php';
require_once SUM_PLUGIN_DIR . 'includes/class-reports.php';
require_once SUM_PLUGIN_DIR . 'includes/class-roles.php';
require_once SUM_PLUGIN_DIR . 'includes/class-incident-updates.php';
require_once SUM_PLUGIN_DIR . 'includes/class-monitor-checker.php';
require_once SUM_PLUGIN_DIR . 'includes/class-cron.php';
require_once SUM_PLUGIN_DIR . 'includes/class-export.php';
require_once SUM_PLUGIN_DIR . 'includes/class-rest-api.php';
require_once SUM_PLUGIN_DIR . 'includes/class-activator.php';
require_once SUM_PLUGIN_DIR . 'includes/class-deactivator.php';
require_once SUM_PLUGIN_DIR . 'admin/class-admin-menu.php';
require_once SUM_PLUGIN_DIR . 'includes/class-plugin.php';

register_activation_hook(__FILE__, ['SUM_Activator', 'activate']);
register_deactivation_hook(__FILE__, ['SUM_Deactivator', 'deactivate']);

add_action('plugins_loaded', function () {
    $plugin = new SUM_Plugin();
    $plugin->run();
});
