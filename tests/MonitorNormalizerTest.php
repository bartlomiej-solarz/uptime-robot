<?php
use PHPUnit\Framework\TestCase;

final class MonitorNormalizerTest extends TestCase {
    public function test_normalizes_statuses_and_check_rows(): void {
        $this->assertSame('UP', SUM_Monitor_Normalizer::normalize_status('up'));
        $this->assertSame('CHECKING', SUM_Monitor_Normalizer::normalize_status('unknown'));
        $this->assertSame('HIGH_WARNING', SUM_Monitor_Normalizer::normalize_expiry_status('high-warning'));
        $check = SUM_Monitor_Normalizer::format_check([
            'id' => '7',
            'monitor_id' => '3',
            'status_code' => '204',
            'response_time' => '123.5',
        ]);
        $this->assertSame(7, $check['id']);
        $this->assertSame(3, $check['monitor_id']);
        $this->assertSame(204, $check['status_code']);
        $this->assertSame(123.5, $check['response_time']);
    }
}
