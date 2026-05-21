<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Centralized permission and assigned-monitor scoping rules for REST endpoints.
 */
class SUM_Access_Policy {
    private SUM_Database $database;

    public function __construct(SUM_Database $database) {
        $this->database = $database;
    }

    public function can_view_uptime(): bool {
        return current_user_can('manage_options')
            || current_user_can('siteguard_view_uptime')
            || current_user_can('siteguard_view_assigned_monitors');
    }

    public function can_view_reports(): bool {
        return current_user_can('manage_options')
            || current_user_can('siteguard_view_reports')
            || current_user_can('siteguard_manage_settings')
            || current_user_can('siteguard_manage_monitors');
    }

    public function can_edit_monitors(): bool {
        return current_user_can('manage_options') || current_user_can('siteguard_manage_monitors');
    }

    public function can_manage_settings(): bool {
        return current_user_can('manage_options') || current_user_can('siteguard_manage_settings');
    }

    public function can_manage_reports(): bool {
        return current_user_can('manage_options') || current_user_can('siteguard_manage_settings') || current_user_can('siteguard_manage_monitors');
    }

    public function should_scope_to_assigned_monitors(): bool {
        return !current_user_can('manage_options')
            && !current_user_can('siteguard_manage_monitors')
            && current_user_can('siteguard_view_assigned_monitors');
    }

    public function can_access_monitor_id(int $monitor_id): bool {
        if (!$this->should_scope_to_assigned_monitors()) {
            return true;
        }
        return $this->database->user_can_access_monitor($monitor_id, get_current_user_id());
    }

    public function can_access_incident_id(int $incident_id): bool {
        if (!$this->should_scope_to_assigned_monitors()) {
            return true;
        }
        $incident = $this->database->get_incident($incident_id);
        if (!$incident) {
            return false;
        }
        return $this->can_access_monitor_id(absint($incident['monitor_id'] ?? 0));
    }

    public function scoped_activity_args(array $args = []): array {
        if ($this->should_scope_to_assigned_monitors()) {
            $args['visible_to_user_id'] = get_current_user_id();
        }
        return $args;
    }
}
