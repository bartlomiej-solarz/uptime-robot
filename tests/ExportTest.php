<?php
use PHPUnit\Framework\TestCase;

final class ExportTest extends TestCase {
    public function test_sanitizes_csv_formula_cells(): void {
        $this->assertSame("'=SUM(A1:A2)", SUM_Export::sanitize_csv_cell('=SUM(A1:A2)'));
        $this->assertSame("'+cmd", SUM_Export::sanitize_csv_cell('+cmd'));
        $this->assertSame("'-cmd", SUM_Export::sanitize_csv_cell('-cmd'));
        $this->assertSame("'@cmd", SUM_Export::sanitize_csv_cell('@cmd'));
        $this->assertSame('normal text', SUM_Export::sanitize_csv_cell('normal text'));
    }
}
