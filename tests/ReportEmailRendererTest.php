<?php
use PHPUnit\Framework\TestCase;

final class ReportEmailRendererTest extends TestCase {
    public function test_monitor_check_method_labels_are_english(): void {
        $renderer = new SUM_Report_Email_Renderer();

        $this->assertSame('HTTP status code + required keyword: health + forbidden keyword: fatal', $renderer->monitor_check_method_label([
            'type' => 'http',
            'required_keyword' => 'health',
            'forbidden_keyword' => 'fatal',
        ]));
        $this->assertSame('Ping / host reachability', $renderer->monitor_check_method_label(['type' => 'ping']));
        $this->assertSame('TCP port check', $renderer->monitor_check_method_label(['type' => 'port']));
    }
}
