<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ValidatorTest extends TestCase
{
    public function testRequiredAcceptsNonEmptyString(): void
    {
        $this->assertTrue(Validator::required('Nguyễn Thiện Khang'));
        $this->assertTrue(Validator::required('  PawNest  '));
    }

    #[DataProvider('emptyInputProvider')]
    public function testRequiredRejectsEmptyOrNullValues(?string $input): void
    {
        $this->assertFalse(Validator::required($input));
    }

    public static function emptyInputProvider(): array
    {
        return [
            'null'       => [null],
            'empty'      => [''],
            'spaces'     => ['   '],
            'whitespace' => ["\t\n "],
        ];
    }

    #[DataProvider('validPhoneProvider')]
    public function testPhoneAcceptsValidVietnameseTenDigitNumbers(string $phone): void
    {
        $this->assertTrue(Validator::phone($phone));
    }

    public static function validPhoneProvider(): array
    {
        return [
            'standard_09'       => ['0912345678'],
            'standard_03'       => ['0357756317'],
            'with_spaces'       => ['0912 345 678'],
            'leading_trailing'  => ['  0900123456  '],
        ];
    }

    #[DataProvider('invalidPhoneProvider')]
    public function testPhoneRejectsInvalidNumbers(?string $phone): void
    {
        $this->assertFalse(Validator::phone($phone));
    }

    public static function invalidPhoneProvider(): array
    {
        return [
            'null'          => [null],
            'empty'         => [''],
            'too_short'     => ['091234567'],
            'too_long'      => ['09123456789'],
            'wrong_prefix'  => ['1912345678'],
            'plus84_prefix' => ['+84912345678'],
            'letters'       => ['09123abc78'],
        ];
    }

    public function testFutureDateAcceptsTodayAndFutureDates(): void
    {
        $this->assertTrue(Validator::futureDate(date('Y-m-d')));
        $this->assertTrue(Validator::futureDate(date('Y-m-d', strtotime('+1 day'))));
        $this->assertTrue(Validator::futureDate(date('Y-m-d', strtotime('+30 days'))));
    }

    public function testFutureDateRejectsPastInvalidAndNullDates(): void
    {
        $this->assertFalse(Validator::futureDate(date('Y-m-d', strtotime('-1 day'))));
        $this->assertFalse(Validator::futureDate('2020-01-01'));
        $this->assertFalse(Validator::futureDate(null));
        $this->assertFalse(Validator::futureDate('not-a-date'));
    }

    public function testEscapeSanitizesHtmlAndPreservesVietnamese(): void
    {
        $raw = '<script>alert("XSS & \'test\'")</script> Chó Corgi Bơ';
        $escaped = Validator::escape($raw);

        $this->assertStringNotContainsString('<script>', $escaped);
        $this->assertStringContainsString('&lt;script&gt;', $escaped);
        $this->assertStringContainsString('&amp;', $escaped);
        $this->assertStringContainsString('Chó Corgi Bơ', $escaped);
        $this->assertSame('', Validator::escape(null));
    }
}
