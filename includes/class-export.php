<?php
if (!defined('ABSPATH')) {
    exit;
}

class SUM_Export {
    private SUM_Database $database;

    public function __construct(SUM_Database $database) {
        $this->database = $database;
    }

    public function checks_csv(int $monitor_id): string {
        $rows = $this->database->get_checks($monitor_id, 5000);
        $out = fopen('php://temp', 'r+');
        fputcsv($out, ['id', 'monitor_id', 'status', 'status_code', 'response_time', 'error_message', 'checked_at']);
        foreach ($rows as $row) {
            fputcsv($out, [
                self::sanitize_csv_cell($row['id'] ?? ''),
                self::sanitize_csv_cell($row['monitor_id'] ?? ''),
                self::sanitize_csv_cell($row['status'] ?? ''),
                self::sanitize_csv_cell($row['status_code'] ?? ''),
                self::sanitize_csv_cell($row['response_time'] ?? ''),
                self::sanitize_csv_cell($row['error_message'] ?? ''),
                self::sanitize_csv_cell($row['checked_at'] ?? ''),
            ]);
        }
        rewind($out);
        return (string) stream_get_contents($out);
    }

    public function incidents_csv(array $args = []): string {
        $args['limit'] = 5000;
        $rows = $this->database->get_incidents($args);
        $out = fopen('php://temp', 'r+');
        fputcsv($out, ['id', 'monitor_id', 'monitor_name', 'started_at', 'resolved_at', 'duration_seconds', 'reason', 'status']);
        foreach ($rows as $row) {
            fputcsv($out, [
                self::sanitize_csv_cell($row['id'] ?? ''),
                self::sanitize_csv_cell($row['monitor_id'] ?? ''),
                self::sanitize_csv_cell($row['monitor_name'] ?? ''),
                self::sanitize_csv_cell($row['started_at'] ?? ''),
                self::sanitize_csv_cell($row['resolved_at'] ?? ''),
                self::sanitize_csv_cell($row['duration_seconds'] ?? ''),
                self::sanitize_csv_cell($row['reason'] ?? ''),
                self::sanitize_csv_cell($row['status'] ?? ''),
            ]);
        }
        rewind($out);
        return (string) stream_get_contents($out);
    }

    public static function sanitize_csv_cell($value): string {
        $value = (string) $value;
        if ('' !== $value && preg_match('/^[=+\-@]/', $value)) {
            return "'" . $value;
        }
        return $value;
    }
}
