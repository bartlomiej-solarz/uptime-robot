<?php
if (!defined('ABSPATH')) {
    exit;
}

class SUM_Plugin {
    public function run(): void {
        if (class_exists('SUM_Roles')) {
            SUM_Roles::register_roles();
        }

        $database = new SUM_Database();
        (new SUM_Migrations($database))->maybe_migrate();

        $alerts = new SUM_Alerts($database);
        $notifications = new SUM_Notifications($database, $alerts);
        $incidents = new SUM_Incidents($database);
        $security = new SUM_Security();
        $domain_checker = new SUM_Domain_Checker($database, $security, $alerts);
        $ssl_checker = new SUM_SSL_Checker($database, $security, $alerts);
        $checker = new SUM_Monitor_Checker($database, $incidents, $notifications, $alerts);
        $reports = new SUM_Reports($database);
        $incident_updates = new SUM_Incident_Updates($database);
        $export = new SUM_Export($database);

        (new SUM_Cron($checker, $domain_checker, $ssl_checker, $alerts, $reports))->register();
        (new SUM_REST_API($database, $checker, $domain_checker, $ssl_checker, $reports, $incident_updates, $export))->register();
        (new SUM_Admin_Menu())->register();
    }
}
