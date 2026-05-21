<?php
use PHPUnit\Framework\TestCase;

final class HttpOptionsTest extends TestCase {
    public function test_sanitizes_status_codes(): void {
        $this->assertSame('200-399,403,415', SUM_HTTP_Options::sanitize_status_codes('200-399, 403; 415'));
        $this->assertSame('200-399', SUM_HTTP_Options::sanitize_status_codes(''));
        $this->assertSame('200-399', SUM_HTTP_Options::sanitize_status_codes('abc,999'));
    }

    public function test_validates_status_codes(): void {
        $this->assertTrue(SUM_HTTP_Options::validate_status_codes('200-399,403'));
        $this->assertTrue(SUM_HTTP_Options::validate_status_codes('399-200'));
        $this->assertFalse(SUM_HTTP_Options::validate_status_codes('99'));
        $this->assertFalse(SUM_HTTP_Options::validate_status_codes('600'));
    }

    public function test_accepts_status_code_from_list_or_range(): void {
        $this->assertTrue(SUM_HTTP_Options::is_status_accepted(204, '200-299'));
        $this->assertTrue(SUM_HTTP_Options::is_status_accepted(403, '200-299,403'));
        $this->assertFalse(SUM_HTTP_Options::is_status_accepted(500, '200-399'));
    }

    public function test_sanitizes_http_method(): void {
        $this->assertSame('GET', SUM_HTTP_Options::sanitize_method('POST'));
        $this->assertSame('HEAD', SUM_HTTP_Options::sanitize_method('head'));
    }
}
