<?php
use PHPUnit\Framework\TestCase;

final class EnglishInterfaceTest extends TestCase {
    public function test_admin_interface_has_no_known_polish_labels(): void {
        $files = [
            __DIR__ . '/../assets/js/admin.js',
            __DIR__ . '/../assets/js/admin-components.js',
            __DIR__ . '/../includes/class-security.php',
        ];
        $patterns = [
            '/Adres testowy/u',
            '/Strona \$\{page\} z/u',
            '/Odbiorcy:/u',
            '/aktywnych/u',
            '/Aktualny status/u',
            '/kod HTTP/u',
            '/ostatno/u',
            '/Dziennik zmian/u',
            '/Monitor zduplikowany/u',
            '/Zablokowano/u',
            '/prywatny lub zarezerwowany/u',
            '/pasek statusu/u',
            '/Access denod/u',
            '/kod statusu/u',
            '/Harmonogram/u',
            '/Potwierdzam/u',
        ];
        foreach ($files as $file) {
            $content = file_get_contents($file);
            $this->assertIsString($content);
            foreach ($patterns as $pattern) {
                $this->assertDoesNotMatchRegularExpression($pattern, $content, basename($file) . ' contains a Polish UI/security string matching ' . $pattern);
            }
        }
    }
}
