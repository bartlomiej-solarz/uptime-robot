<?php
if (!defined('ABSPATH')) { exit; }
class SUM_Incident_Updates {
    private SUM_Database $database; public function __construct(SUM_Database $database) { $this->database = $database; }
    public function list(int $incident_id): array { global $wpdb; return $wpdb->get_results($wpdb->prepare("SELECT * FROM {$this->database->table('incident_updates')} WHERE incident_id = %d ORDER BY created_at ASC", $incident_id), ARRAY_A) ?: []; }
    public function create(int $incident_id, array $data): int { global $wpdb; $wpdb->insert($this->database->table('incident_updates'), ['incident_id'=>$incident_id, 'message'=>sanitize_textarea_field($data['message'] ?? ''), 'status'=>sanitize_key($data['status'] ?? 'investigating'), 'created_by'=>get_current_user_id(), 'created_at'=>current_time('mysql')], ['%d','%s','%s','%d','%s']); return (int) $wpdb->insert_id; }
}
