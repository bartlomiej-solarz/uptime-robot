<?php
use PHPUnit\Framework\TestCase;

final class ArchitectureRegressionTest extends TestCase {
    public function test_database_class_stays_below_monolith_threshold(): void {
        $lines = file(__DIR__ . '/../includes/class-database.php');
        $this->assertIsArray($lines);
        $this->assertLessThan(1250, count($lines), 'SUM_Database should not grow back into a 1500+ line monolith.');
    }

    public function test_rest_controller_routes_are_extracted(): void {
        $lines = file(__DIR__ . '/../includes/class-rest-api.php');
        $this->assertIsArray($lines);
        $this->assertLessThan(800, count($lines), 'SUM_REST_API should keep route registration in SUM_REST_Route_Registrar.');
    }

    public function test_extracted_repository_classes_exist(): void {
        foreach ([
            'class-database-schema.php',
            'class-settings-repository.php',
            'class-alert-log-repository.php',
            'class-audit-log-repository.php',
            'class-rest-schema.php',
            'class-rest-route-registrar.php',
            'class-report-email-renderer.php',
        ] as $file) {
            $this->assertFileExists(__DIR__ . '/../includes/' . $file);
        }
    }

    public function test_admin_components_are_split_from_main_bundle(): void {
        $mainLines = file(__DIR__ . '/../assets/js/admin.js');
        $componentFile = __DIR__ . '/../assets/js/admin-components.js';
        $this->assertIsArray($mainLines);
        $this->assertLessThan(1200, count($mainLines), 'admin.js should stay below the previous 1300+ line monolith size.');
        $this->assertFileExists($componentFile);
        $this->assertStringContainsString('window.SiteGuardComponents', (string) file_get_contents($componentFile));
    }
}
