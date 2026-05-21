<?php
use PHPUnit\Framework\TestCase;

final class MailSettingsTest extends TestCase {
    public function test_uses_configured_sender_when_valid(): void {
        $database = new SUM_Database([
            'mail_from_name' => "SiteGuard\nTeam",
            'mail_from_email' => 'alerts@example.org',
        ]);

        $this->assertSame('SiteGuard Team', SUM_Mail_Settings::from_name($database));
        $this->assertSame('alerts@example.org', SUM_Mail_Settings::from_email($database));
        $this->assertContains('From: SiteGuard Team <alerts@example.org>', SUM_Mail_Settings::headers($database, 'text/plain'));
    }

    public function test_falls_back_to_domain_aligned_sender(): void {
        $database = new SUM_Database([
            'mail_from_name' => '',
            'mail_from_email' => 'invalid-email',
        ]);

        $this->assertSame('Example Site', SUM_Mail_Settings::from_name($database));
        $this->assertSame('siteguard@example.org', SUM_Mail_Settings::from_email($database));
    }
}
