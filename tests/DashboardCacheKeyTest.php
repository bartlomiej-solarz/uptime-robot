<?php
use PHPUnit\Framework\TestCase;

final class DashboardCacheKeyTest extends TestCase {
    public function test_dashboard_cache_key_constant_is_declared(): void {
        $database_file = file_get_contents(__DIR__ . '/../includes/class-database.php');
        $this->assertIsString($database_file);
        $this->assertStringContainsString("DASHBOARD_CACHE_KEY", $database_file);
        $this->assertMatchesRegularExpression('/const\s+DASHBOARD_CACHE_KEY\s*=/', $database_file);
    }
}
