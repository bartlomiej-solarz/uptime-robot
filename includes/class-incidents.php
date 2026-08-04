<?php
if (!defined('ABSPATH')) {
    exit;
}

class SUM_Incidents {
    private SUM_Database $database;

    public function __construct(SUM_Database $database) {
        $this->database = $database;
    }

    public function handle_transition(array $monitor_before, array $result): array {
        $previous = strtoupper((string) ($monitor_before['status'] ?? 'CHECKING'));
        $current = strtoupper((string) ($result['status'] ?? 'DOWN'));
        $event = ['opened' => false, 'resolved' => false, 'incident_id' => null];

        $unhealthy = ['DOWN', 'CONTENT_ERROR'];
        $healthy = ['UP', 'SLOW'];

        if (in_array($current, $unhealthy, true)) {
            $open = $this->database->get_open_incident((int) $monitor_before['id']);
            if (!$open) {
                $reason = $result['error_message'] ?? ('CONTENT_ERROR' === $current ? 'Content check failed.' : 'Monitor unavailable.');
                $incident_id = $this->database->create_incident((int) $monitor_before['id'], (string) $reason);
                if ($incident_id <= 0) {
                    throw new RuntimeException('Could not create an incident for the failed monitor.');
                }
                $event['incident_id'] = $incident_id;
                $event['opened'] = true;
            }
            return $event;
        }

        if (in_array($previous, $unhealthy, true) && in_array($current, $healthy, true)) {
            $open = $this->database->get_open_incident((int) $monitor_before['id']);
            if ($open) {
                if (!$this->database->resolve_incident((int) $open['id'])) {
                    throw new RuntimeException('Could not resolve the monitor incident.');
                }
                $event['incident_id'] = (int) $open['id'];
                $event['resolved'] = true;
            }
        }

        return $event;
    }
}
