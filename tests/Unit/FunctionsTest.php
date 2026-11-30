<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class FunctionsTest extends TestCase
{
    protected function setUp(): void
    {
        $_SESSION = [];
    }

    protected function tearDown(): void
    {
        $_SESSION = [];
    }

    public function testHtmlEscapeHelperEscapesSpecialCharacters(): void
    {
        $this->assertSame('&lt;b&gt;PawNest&lt;/b&gt;', e('<b>PawNest</b>'));
        $this->assertSame('', e(null));
        $this->assertSame('12345', e(12345));
    }

    public function testFormatCurrencyFormatsVietnameseDong(): void
    {
        $this->assertSame('0 ₫', format_currency(0));
        $this->assertSame('150.000 ₫', format_currency(150000));
        $this->assertSame('1.250.000 ₫', format_currency('1250000'));
        $this->assertSame('320.000 ₫', format_currency(320000.4));
    }

    public function testFormatDateAndDatetime(): void
    {
        $this->assertSame('', format_date(''));
        $this->assertSame('16/11/2026', format_date('2026-11-16 09:30:00'));
        $this->assertSame('09:30 16/11/2026', format_datetime('2026-11-16 09:30:00'));
        $this->assertSame('', format_datetime(''));
    }

    public function testCsrfTokenGenerationAndVerification(): void
    {
        $token = csrf_token();
        $this->assertSame(64, strlen($token));
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $token);
        $this->assertSame($token, csrf_token(), 'CSRF token should remain stable in same session.');

        $this->assertTrue(verify_csrf($token));
        $this->assertFalse(verify_csrf('tampered-token'));
        $this->assertFalse(verify_csrf(''));
        $this->assertFalse(verify_csrf(null));

        unset($_SESSION['csrf_token']);
        $this->assertFalse(verify_csrf($token));
    }
}
