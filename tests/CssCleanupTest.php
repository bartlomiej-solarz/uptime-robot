<?php
use PHPUnit\Framework\TestCase;

final class CssCleanupTest extends TestCase {
    public function test_admin_css_does_not_reintroduce_removed_legacy_selectors(): void {
        $css = file_get_contents(__DIR__ . '/../assets/css/admin.css');
        $this->assertIsString($css);

        foreach ([
            '.sg-global-pill',
            '.sg-code',
            '.sg-panel-card',
            '.sg-toolbar ',
            '.sg-status-icon',
            '.sg-no-bars',
            '.sg-stat-current-status',
            '.sg-stat-last-checked',
            '.sg-stat-uptime-24h',
            '.sg-stat-uptime-7d',
            '.sg-stat-uptime-30d',
        ] as $selector) {
            $this->assertStringNotContainsString($selector, $css, 'Removed legacy selector returned: ' . $selector);
        }
    }

    public function test_admin_css_stays_compact_after_cleanup(): void {
        $css = file_get_contents(__DIR__ . '/../assets/css/admin.css');
        $this->assertIsString($css);
        $this->assertLessThan(60000, strlen($css), 'admin.css should stay below the previous 72KB patchwork size.');
        $this->assertSame(1, substr_count($css, '!important'), 'Only the WordPress admin layout override should use !important.');
    }
}
