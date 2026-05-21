<?php
use PHPUnit\Framework\TestCase;

final class RestSchemaTest extends TestCase {
    public function test_settings_schema_contains_production_settings(): void {
        $schema = SUM_REST_Schema::settings_args();
        foreach ([
            'default_email',
            'mail_from_name',
            'mail_from_email',
            'default_accepted_status_codes',
            'default_http_method',
            'failure_threshold',
            'retention_days',
            'alerts_retention_days',
            'regenerate_token',
        ] as $key) {
            $this->assertArrayHasKey($key, $schema);
        }
    }

    public function test_monitor_list_schema_validates_status_and_sorting(): void {
        $this->assertTrue(SUM_REST_Schema::validate_monitor_status_filter('UP'));
        $this->assertTrue(SUM_REST_Schema::validate_monitor_status_filter('domain_expiring'));
        $this->assertFalse(SUM_REST_Schema::validate_monitor_status_filter('invalid_status'));
        $this->assertTrue(SUM_REST_Schema::validate_monitor_order_by('last_checked_at'));
        $this->assertFalse(SUM_REST_Schema::validate_monitor_order_by('DROP TABLE'));
        $this->assertTrue(SUM_REST_Schema::validate_sort_order('DESC'));
        $this->assertFalse(SUM_REST_Schema::validate_sort_order('sideways'));
    }

    public function test_bulk_schema_allows_reset_uptime(): void {
        $schema = SUM_REST_Schema::bulk_args();
        $this->assertContains('reset-uptime', $schema['action']['enum']);
    }
}
